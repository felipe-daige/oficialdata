<?php

namespace App\Services\Investigacao;

use App\Models\User;
use App\Services\Advocacia\CatalogoFontesAvulsas;
use App\Services\Consultas\Exceptions\SaldoInsuficiente;
use App\Services\Consultas\NomeOficialNaFicha;
use App\Services\Consultas\PreconsultaCpfStore;
use App\Services\PrivCpfDataService;
use App\Services\SaldoService;
use App\Services\Telegram\SkynetService;
use App\Support\BuscaBens;
use App\Support\ConsultaPorAlvo;
use App\Support\Cpf;
use App\Support\DataBr;
use App\Support\Telegram\ComandoSkynet;
use App\Support\Telegram\RespostaSkynet;
use Illuminate\Support\Facades\Cache;
use RuntimeException;
use Throwable;

/**
 * Descobre NOME e DATA DE NASCIMENTO a partir de um CPF inteiro, antes de a investigação existir.
 *
 * 🔴 **Por que isto não é uma `Fonte` do catálogo.** A `InvestigativaCpfFonte` faz a mesma chamada
 * (`/cpf3`), mas o executor canônico precifica CONTRA um alvo — um `Cliente` ou `Participante` já
 * cadastrado. Aqui o alvo ainda não existe: é justamente o nome dele que está faltando para
 * cadastrá-lo. Chamar a fonte exigiria criar o cadastro anônimo primeiro, que é exatamente o que a
 * abertura passou a recusar. É o mesmo motivo pelo qual este caminho resolve preço e cobrança
 * diretamente, inclusive a inclusão no plano Corporativo.
 *
 * **Não cadastra ninguém.** Devolve os campos para a tela preencher; quem grava é o POST de
 * abertura, com o usuário tendo visto o que veio. O único efeito durável é o perfil PF
 * (`priv_cpf_cadastro`), para uma segunda tentativa não cobrar de novo pelo mesmo dado.
 */
class DescobrirIdentidadePorCpf
{
    public function __construct(
        private readonly SkynetService $skynet,
        private readonly SaldoService $saldo,
        private readonly PrivCpfDataService $identidadesPf,
        private readonly CatalogoFontesAvulsas $catalogo,
        private readonly PreconsultaCpfStore $preconsultas,
        private readonly NomeOficialNaFicha $nomes,
        private readonly \App\Services\Consultas\CotaNaInvestigacao $cota,
    ) {}

    /** Mesma porta da busca pelo nome. A restrição por conta (FonteSensivel) segue valendo à parte. */
    public static function aberta(): bool
    {
        return BuscaBens::liberada() || ConsultaPorAlvo::liberada();
    }

    /** A ponte do bot e o comando `/cpf3` ligados. Desligada, nenhuma tela oferece a busca. */
    public static function ligada(): bool
    {
        return (bool) config('telegram.ponte.ativa') && (bool) config('telegram.skynet.comandos.cpf');
    }

    /**
     * Prévia sem efeito, para a tela decidir ANTES de buscar: não reserva cota, não debita e não
     * chama a origem. `automatica` diz que a busca sai sem tocar o saldo (identidade já conhecida,
     * plano que inclui a fonte ou cota do dia). Fora disso a tela mostra o preço e espera o clique.
     *
     * @return array{conhecida: bool, automatica: bool, preco: float, na_cota: bool}
     */
    public function previa(User $user, string $cpf): array
    {
        $cpf = Cpf::digitos($cpf);
        if (Cpf::valido($cpf) && $this->resultadoConhecido($cpf) !== null) {
            return ['conhecida' => true, 'automatica' => true, 'preco' => 0.0, 'na_cota' => false];
        }

        $dono = $user->accountOwner();
        if (\App\Support\FonteSensivel::restrita('investigativa_cpf')) {
            $grupos = $this->catalogo->gruposPorChave($dono->id, ['investigativa_cpf']);
            $fonte = collect($grupos)->pluck('fontes')->flatten(1)->first();

            return ['disponivel' => false] + array_intersect_key($fonte ?? [], array_flip(['estado', 'pedir_acesso_url']));
        }
        $oferta = $this->cota->oferta($dono, 'investigativa_cpf', round($this->catalogo->precoDe('investigativa_cpf', [], $dono->id), 2));
        $preco = round((float) $oferta['preco'], 2);

        return ['conhecida' => false, 'automatica' => $preco <= 0, 'preco' => $preco, 'na_cota' => (bool) $oferta['na_cota']];
    }

    /**
     * @return array{preco: float, cpf: string, nome: ?string, nascimento: ?string, sexo: ?string,
     *               mae: ?string, pai?: ?string, do_cache: bool, preconsulta_token?: string}
     */
    public function executar(
        User $user,
        string $cpf,
        string $finalidade,
        string $idempotencia,
        ?string $tabId = null,
        ?float $precoConfirmado = null,
    ): array {
        $cpf = Cpf::digitos($cpf);

        if (! Cpf::valido($cpf)) {
            throw new RuntimeException('Informe um CPF válido.');
        }

        $preco = round($this->catalogo->precoDe(
            'investigativa_cpf',
            [],
            $user->accountOwner()->id,
        ), 2);

        $ownerId = (int) $user->accountOwner()->id;
        $chave = 'investigacao:identidade-cpf:'.hash('sha256', implode('|', [
            $ownerId,
            $cpf,
            $idempotencia,
            $tabId ?? 'sem-preconsulta',
        ]));

        // 🔴 O retry da MESMA chave vem antes do atalho do perfil, e a ordem importa: o perfil
        // durável guarda nome, nascimento e filiação, mas não o sexo. Consultado primeiro, ele
        // faria um retry HTTP devolver uma resposta MENOR que a original — a tela perderia um
        // campo que o usuário já tinha visto, sem nada explicando.
        if (is_array($anterior = Cache::get($chave))) {
            return $anterior;
        }

        // O que já se sabe não se compra de novo. O perfil PF é durável e escopado por CPF: quem
        // pagou uma vez pela identidade não paga na segunda tentativa de abrir o mesmo quadro,
        // nem que ela venha com uma chave de idempotência nova.
        if (($resultadoConhecido = $this->resultadoConhecido($cpf)) !== null) {
            return $resultadoConhecido;
        }

        // A resposta idempotente continua presa à chave HTTP, mas a trava de execução precisa ser
        // NATURAL: conta + CPF. Duas abas usam chaves diferentes; travar pela idempotência deixava
        // ambas debitar e chamar a origem antes de uma delas gravar o perfil durável.
        $chaveLock = 'investigacao:identidade-cpf:lock:'.hash('sha256', "{$ownerId}|{$cpf}");
        $lock = Cache::lock($chaveLock, (int) config('telegram.skynet.timeout', 90) + 30);

        if (! $lock->get()) {
            throw new RuntimeException('Esta busca já está em andamento. Aguarde a resposta antes de tentar novamente.');
        }

        try {
            if (is_array($anterior = Cache::get($chave))) {
                return $anterior;
            }

            // Outra aba pode ter concluído entre a leitura anterior e a aquisição da trava.
            // Reconsultar o perfil aqui fecha a janela de dupla cobrança sem depender do browser.
            if (($resultadoConhecido = $this->resultadoConhecido($cpf)) !== null) {
                return $resultadoConhecido;
            }

            if (! \App\Support\FonteSensivel::liberadaPara(\App\Support\FonteSensivel::ator() ?? $user, 'investigativa_cpf')) {
                throw new RuntimeException('Consulta restrita. Fale com a nossa equipe para liberar na sua conta.');
            }

            // Cota do plano primeiro (spec 2026-10-14): dentro dela a busca sai a R$ 0. Só disputa a
            // cota o que custa — fonte já grátis não queima unidade (mesma regra do lote).
            $reservaCota = $this->cota->reservarConfirmada($user, 'investigativa_cpf', $cpf, $preco, $precoConfirmado);
            if ($reservaCota !== null) {
                $preco = 0.0;
            }

            if ($preco > 0 && ! $this->saldo->deduct(
                $user,
                $preco,
                'consulta_lote',
                'Descoberta de identidade por CPF na abertura de investigação',
            )) {
                throw new SaldoInsuficiente($preco, (float) $this->saldo->getBalance($user), $this->saldo->motivoIndisponibilidade($user, $preco)
                    ?? 'Não foi possível descontar o saldo desta consulta.');
            }

            try {
                $resposta = $this->skynet->consultar(
                    ComandoSkynet::Cpf,
                    $cpf,
                    $finalidade,
                    (int) config('telegram.skynet.timeout', 90),
                );

                if (! $resposta['respondeu']) {
                    throw new RuntimeException('O bot não respondeu dentro do prazo.');
                }
                if (! RespostaSkynet::reconhecida('/cpf3', (string) ($resposta['texto'] ?? ''))) {
                    throw new RuntimeException('A origem não devolveu uma ficha reconhecida. Tente novamente mais tarde.');
                }
                $lida = RespostaSkynet::cpf($resposta['texto']);
                // A origem usa d/m/Y; o perfil persiste Y-m-d.
                $nascimento = DataBr::parse($lida['nascimento'] ?? null)?->format('Y-m-d');
                $nome = trim((string) ($lida['nome'] ?? '')) ?: null;
                if ($nome === null) {
                    throw new RuntimeException('A origem não devolveu o nome deste CPF. Informe o nome manualmente.');
                }
            } catch (Throwable $e) {
                $this->cota->estornar($reservaCota);
                // O cliente não assume o risco da ponte: recusa, indisponibilidade e silêncio
                // devolvem o valor. Sem retry automático — a mensagem pode ter saído.
                if ($preco > 0) {
                    $this->saldo->add(
                        $user,
                        $preco,
                        'consulta_refund',
                        'Estorno da descoberta de identidade por CPF: consulta não concluída',
                    );
                }

                throw $e;
            }

            $this->identidadesPf->lembrarIdentidade($cpf, [
                'nome' => $nome,
                'birthdate' => $nascimento,
                'nome_mae' => $lida['mae'] ?? null,
                'nome_pai' => $lida['pai'] ?? null,
            ]);

            // Ficha da conta com o nome ABREVIADO ("Gabriel") ganha o nome por extenso. Nome
            // diferente fica: o bot não tem fé pública para dizer quem a pessoa é.
            $this->nomes->completar($ownerId, $cpf, $nome);

            $resultado = [
                'preco' => $preco,
                'cpf' => $cpf,
                'nome' => $nome,
                'nascimento' => $nascimento,
                'sexo' => $lida['sexo'] ?? null,
                'mae' => $lida['mae'] ?? null,
                'pai' => $lida['pai'] ?? null,
                'do_cache' => false,
            ];

            if ($tabId !== null) {
                $resultado['preconsulta_token'] = $this->preconsultas->criar(
                    $user,
                    $cpf,
                    $tabId,
                    ['texto' => (string) ($resposta['texto'] ?? ''), 'estruturado' => $lida],
                );
            }

            // Repetir o mesmo POST devolve o mesmo resultado sem cobrar outra vez.
            Cache::put($chave, $resultado, now()->addMinutes(10));

            return $resultado;
        } finally {
            $lock->release();
        }
    }

    /**
     * @return array{preco: float, cpf: string, nome: string, nascimento: ?string, sexo: null,
     *               mae: ?string, pai?: ?string, do_cache: true}|null
     */
    private function resultadoConhecido(string $cpf): ?array
    {
        // Nome solto ("Gabriel") não é identidade: sem este corte, um nome digitado às pressas
        // pulava a descoberta e voltava como "já conhecido" (bug de 2026-09-24).
        $nome = (string) $this->identidadesPf->nomeConfiavel($cpf);

        if ($nome === '') {
            return null;
        }

        $conhecida = $this->identidadesPf->identidadeConhecida($cpf);

        return array_filter([
            'preco' => 0.0,
            'cpf' => $cpf,
            'nome' => $nome,
            'nascimento' => $conhecida['birthdate'] ?? null,
            'sexo' => null,
            'mae' => $conhecida['nome_mae'] ?? null,
            'pai' => $conhecida['nome_pai'] ?? null,
            'do_cache' => true,
        ], fn ($valor, $chave) => $chave !== 'pai' || $valor !== null, ARRAY_FILTER_USE_BOTH);
    }
}
