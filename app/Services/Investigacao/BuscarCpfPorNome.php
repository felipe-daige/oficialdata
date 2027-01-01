<?php

namespace App\Services\Investigacao;

use App\Models\IdentidadeDeclarada;
use App\Models\Investigacao;
use App\Models\User;
use App\Services\Advocacia\CatalogoFontesAvulsas;
use App\Services\PrivCpfDataService;
use App\Services\Rfb\NomeCanonico;
use App\Services\Rfb\ParticipacaoSocietaria;
use App\Services\SaldoService;
use App\Services\Telegram\SkynetService;
use App\Support\Cpf;
use App\Support\DataBr;
use App\Support\Telegram\ComandoSkynet;
use App\Support\Telegram\RespostaSkynet;
use Illuminate\Support\Facades\Cache;
use RuntimeException;
use Throwable;

/**
 * Resolve um CPF pesquisando o nome completo no bot.
 *
 * Serve aos DOIS pontos de entrada, e a diferença entre eles é uma máscara:
 *
 * 1. **Nó mascarado** (`$mascara` preenchida): a Receita publicou seis dígitos, e o retorno é
 *    filtrado por eles. Sobrando um único candidato, ele é confirmado sem perguntar.
 * 2. **Raiz que nasceu só com o nome** (`$mascara` nula): não há dígito nenhum para filtrar. Todos
 *    os homônimos voltam para o usuário escolher, e **nada é confirmado sozinho** — sem máscara, a
 *    máquina não tem como desempatar, e escolher por ele seria apontar um CPF no escuro.
 *
 * A busca é uma etapa precificada e deliberadamente separada da confirmação: esta classe devolve
 * candidatos, e é o endpoint de identidade — que rederiva o nó e confere o que dá para conferir —
 * quem decide qual CPF passa a representar a pessoa na investigação. O preço vem do catálogo;
 * no Corporativo a fonte Skynet é inclusa e passa por este fluxo a R$ 0,00.
 */
class BuscarCpfPorNome
{
    public function __construct(
        private readonly SkynetService $skynet,
        private readonly SaldoService $saldo,
        private readonly GrafoService $grafo,
        private readonly PrivCpfDataService $identidadesPf,
        private readonly CatalogoFontesAvulsas $catalogo,
        private readonly \App\Services\Consultas\CotaNaInvestigacao $cota,
    ) {}

    /**
     * 🔴 **Candidato ÚNICO é confirmado sozinho, sem perguntar.** Todo candidato que chega aqui já
     * passou pelos dois filtros — nome canônico idêntico e máscara publicada pela Receita batendo
     * dígito a dígito. Sobrando um só, não há escolha a fazer: pedir "confirme este CPF" seria
     * pedir ao usuário que repita uma conferência que a máquina acabou de fazer com mais rigor do
     * que ele faria no olho. A pergunta volta a existir quando sobra mais de um, que é quando ela
     * carrega decisão de verdade.
     *
     * @return array{preco: float, total_origem: int, candidatos: list<array<string, string|null>>,
     *               confirmado: array<string, string|null>|null}
     */
    public function executar(
        User $user,
        Investigacao $investigacao,
        string $nome,
        ?string $mascara,
        string $idempotencia,
        ?float $precoConfirmado = null,
    ): array {
        $preco = round($this->catalogo->precoDe(
            'busca_cpf_por_nome',
            [],
            $user->accountOwner()->id,
        ), 2);
        $chave = 'investigacao:buscar-cpf:'.hash('sha256', implode('|', [
            $user->accountOwner()->id,
            $investigacao->id,
            $idempotencia,
        ]));

        if (is_array($anterior = Cache::get($chave))) {
            return $this->paraOAtor($anterior, $user);
        }

        $lock = Cache::lock($chave.':lock', (int) config('telegram.skynet.timeout', 90) + 30);

        if (! $lock->get()) {
            throw new RuntimeException('Esta busca já está em andamento. Aguarde a resposta antes de tentar novamente.');
        }

        try {
            if (is_array($anterior = Cache::get($chave))) {
                return $this->paraOAtor($anterior, $user);
            }

            // Cota do plano primeiro (spec 2026-10-14): dentro dela a busca sai a R$ 0. Só disputa a
            // cota o que custa — fonte já grátis não queima unidade (mesma regra do lote).
            if (! \App\Support\FonteSensivel::liberadaPara(\App\Support\FonteSensivel::ator() ?? $user, 'busca_cpf_por_nome')) {
                throw new RuntimeException('Consulta restrita. Fale com a nossa equipe para liberar na sua conta.');
            }

            $reservaCota = $this->cota->reservarConfirmada($user, 'busca_cpf_por_nome', 'nome:'.hash('sha256', mb_strtolower(trim($nome))), $preco, $precoConfirmado);
            if ($reservaCota !== null) {
                $preco = 0.0;
            }

            if ($preco > 0 && ! $this->saldo->deduct(
                $user,
                $preco,
                'consulta_lote',
                'Busca de CPF por nome na investigação #'.$investigacao->id,
                $investigacao,
            )) {
                throw new RuntimeException($this->saldo->motivoIndisponibilidade($user, $preco)
                    ?? 'Não foi possível descontar o saldo desta consulta.');
            }

            try {
                $resposta = $this->skynet->consultar(
                    ComandoSkynet::Nome,
                    $nome,
                    $investigacao->finalidadeDeclarada(),
                    (int) config('telegram.skynet.timeout', 90),
                );

                if (! $resposta['respondeu']) {
                    throw new RuntimeException('O bot não respondeu dentro do prazo.');
                }

                // 🔴 Respondeu não é o mesmo que respondeu A BUSCA. Aviso de limite do plano,
                // sessão recusada ou formato mudado voltam como texto qualquer, e sem este portão
                // o usuário pagava para ver "nenhum CPF bateu" — uma resposta que a origem
                // nunca deu. Cai no estorno abaixo, como qualquer consulta não concluída.
                if (! RespostaSkynet::reconhecida('/nome', $resposta['texto'])) {
                    throw new RuntimeException(
                        'A origem respondeu fora do formato conhecido e a busca não pôde ser lida. '
                        .'Nada foi cobrado, tente de novo em alguns minutos.'
                    );
                }
            } catch (Throwable $e) {
                $this->cota->estornar($reservaCota);
                // O cliente não assume o risco da ponte: recusa, indisponibilidade e silêncio
                // devolvem o valor cobrado. Não há retry automático porque a mensagem pode ter saído.
                if ($preco > 0) {
                    $this->saldo->add(
                        $user,
                        $preco,
                        'consulta_refund',
                        'Estorno da busca de CPF por nome: consulta não concluída',
                        $investigacao,
                    );
                }

                throw $e;
            }

            $lida = RespostaSkynet::nome($resposta['texto']);
            $nomeCanonico = NomeCanonico::normalizar($nome);
            $mascara = $mascara === null ? null : ParticipacaoSocietaria::normalizarMascara($mascara);
            $candidatos = [];

            foreach ((array) ($lida['candidatos'] ?? []) as $candidato) {
                $cpf = Cpf::digitos($candidato['cpf'] ?? null);

                // Sem máscara não há o que filtrar por dígito: sobra a conferência do nome, que é
                // a única que a origem permite. Homônimo é problema do usuário resolver na tela,
                // com nascimento e sexo à vista — não da máquina resolver por ele.
                if (! Cpf::valido($cpf)
                    || ($mascara !== null && ParticipacaoSocietaria::mascara($cpf) !== $mascara)
                    || NomeCanonico::normalizar((string) ($candidato['nome'] ?? '')) !== $nomeCanonico) {
                    continue;
                }

                $candidatos[$cpf] = [
                    'cpf' => $cpf,
                    'cpf_formatado' => Cpf::formatar($cpf),
                    'nome' => trim((string) ($candidato['nome'] ?? $nome)),
                    'nascimento' => $candidato['nascimento'] ?? null,
                    'sexo' => $candidato['sexo'] ?? null,
                ];
            }

            $candidatos = array_values($candidatos);

            $resultado = [
                'preco' => $preco,
                'total_origem' => (int) ($lida['total'] ?? count($candidatos)),
                'candidatos' => $candidatos,
                'confirmado' => null,
            ];

            // 🔴 A resposta PAGA é guardada antes de qualquer escrita derivada dela. A confirmação
            // abaixo grava em duas tabelas, e uma falha ali deixava o usuário sem resultado, sem
            // estorno (correto: o bot respondeu) e sem cache — o próximo clique, com a MESMA chave
            // de idempotência, cobrava de novo pela pergunta já respondida.
            //
            // Uma repetição do mesmo POST devolve a mesma seleção sem cobrar outra vez. Curto:
            // contém CPF completo e só precisa sobreviver à escolha na tela.
            Cache::put($chave, $resultado + ['_ator' => $user->id], now()->addMinutes(10));

            // 🔴 Confirmação automática exige máscara. Ela é o que torna o candidato único uma
            // conclusão em vez de um palpite: sem os seis dígitos, "um só resultado" quer dizer
            // apenas que a origem devolveu um só — e apontar esse CPF como sendo a pessoa seria a
            // máquina decidindo o que ela não sabe.
            if ($mascara !== null && count($candidatos) === 1) {
                $resultado['confirmado'] = $this->confirmar($user, $investigacao, $candidatos[0], $mascara, $nomeCanonico);

                Cache::put($chave, $resultado + ['_ator' => $user->id], now()->addMinutes(10));
            }

            return $resultado;
        } finally {
            $lock->release();
        }
    }

    /**
     * A resposta em cache, lida pelos olhos de quem está perguntando agora.
     *
     * 🔴 A idempotência é da CONTA (dois membros não pagam a mesma pergunta) e a identidade é
     * gravada sob o ATOR — os dois escopos estão certos, e é o encontro deles que engana. Devolver
     * `confirmado` a um colaborador que não tem a declaração faria a tela anunciar "CPF
     * confirmado" e o nó continuar mascarado ao recarregar o quadro, sem nada explicando. Ele vê a
     * lista de candidatos e confirma com um clique, que é o caminho de sempre e não cobra.
     *
     * @param  array<string, mixed>  $resultado
     * @return array<string, mixed>
     */
    private function paraOAtor(array $resultado, User $user): array
    {
        $ator = $resultado['_ator'] ?? null;
        unset($resultado['_ator']);

        if ($ator !== null && $ator !== $user->id) {
            $resultado['confirmado'] = null;
        }

        return $resultado;
    }

    /**
     * Grava a identidade do candidato único e guarda o que veio junto de graça.
     *
     * A data de nascimento é o ganho silencioso desta etapa: o `/nome` já a devolve, e é
     * exatamente o campo que a `cadastro_pf` e a CND Federal exigem depois. Sem isto o usuário
     * pagaria a busca, ganharia o CPF e ainda assim toparia com "informe a data de nascimento" na
     * fonte seguinte — tendo o dado na mão, na tela anterior.
     *
     * 🔴 A data vem em `d/m/Y` e o cadastro guarda `Y-m-d`. `Carbon::parse('10/04/1959')` leria
     * **abril como dia**; `DataBr::parse` é o único caminho de data pt-BR do projeto.
     *
     * @param  array<string, string|null>  $candidato
     * @return array<string, string|null>
     */
    private function confirmar(
        User $user,
        Investigacao $investigacao,
        array $candidato,
        string $mascara,
        string $nomeCanonico,
    ): array {
        $cpf = (string) $candidato['cpf'];

        // 🔴 O ATOR, não o dono da conta. `GrafoService` lê a declaração com
        // `IdentidadeDeclarada::doUsuario($userId)` recebendo o id de quem está na tela, e
        // `identificar` grava com o mesmo. Gravar sob o dono aqui faria a confirmação sumir do
        // canvas de um colaborador — e passaria despercebido, porque para o dono os dois ids são
        // o mesmo. (O `accountOwner` da chave de idempotência acima é outra coisa: lá o escopo
        // certo é a conta, para dois membros não pagarem a mesma busca.)
        $chave = [
            'user_id' => $user->id,
            'mascara' => $mascara,
            'nome_canonico' => $nomeCanonico,
        ];

        // Uma pessoa por (máscara, nome): confirmar apaga a declaração anterior daquele par —
        // inclusive uma recusa, porque a origem acabou de dizer que é ela. Mesma regra do
        // `InvestigacaoController::identificar`, que continua sendo o caminho quando há escolha.
        IdentidadeDeclarada::where($chave)->delete();
        IdentidadeDeclarada::create($chave + [
            'documento' => $cpf,
            'decisao' => IdentidadeDeclarada::CONFIRMADA,
            'investigacao_id' => $investigacao->id,
        ]);

        $nascimento = DataBr::parse($candidato['nascimento'] ?? null);

        $this->identidadesPf->lembrarIdentidade($cpf, [
            'nome' => $candidato['nome'] ?? null,
            'birthdate' => $nascimento?->format('Y-m-d'),
        ]);

        return [
            'cpf' => $cpf,
            'cpf_formatado' => Cpf::formatar($cpf),
            'nome' => $candidato['nome'] ?? null,
            'nascimento' => $candidato['nascimento'] ?? null,
            'nascimento_guardado' => $nascimento?->format('Y-m-d'),
            // O nó mascarado deixa de existir no grafo: quem o substitui é o nó do CPF inteiro.
            'no_id_novo' => $this->grafo->idPessoa($cpf),
        ];
    }
}
