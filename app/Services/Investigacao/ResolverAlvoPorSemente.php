<?php

namespace App\Services\Investigacao;

use App\Models\Investigacao;
use App\Models\User;
use App\Services\Advocacia\CatalogoFontesAvulsas;
use App\Services\PrivCpfDataService;
use App\Services\SaldoService;
use App\Services\Telegram\SkynetService;
use App\Support\Cnpj;
use App\Support\Cpf;
use App\Support\DataBr;
use App\Support\Documento;
use App\Support\Telegram\ComandoSkynet;
use App\Support\Telegram\RespostaSkynet;
use Illuminate\Support\Facades\Cache;
use RuntimeException;
use Throwable;

/**
 * Descobre o DOCUMENTO de uma diligência que nasceu de um e-mail, de um telefone ou de uma placa.
 *
 * É a gêmea da {@see BuscarCpfPorNome}, e por dentro faz a mesma coisa: cobra (quando há o que
 * cobrar), pergunta ao bot, estorna o que não concluiu e devolve candidatos. O que muda é a
 * SEMENTE e — o que importa de verdade — a **força do indício de cada uma**, que decide se o
 * candidato único pode ser promovido sozinho:
 *
 * | Semente | O que a origem afirma | Promove sozinha? |
 * |---|---|---|
 * | `placa` | registro do Detran, que nomeia UM proprietário | **sim** |
 * | `telefone` | titular do cadastro da linha, com endereço | **sim** |
 * | `email` | associação sem método declarado | **NUNCA** |
 *
 * 🔴 **A recusa do e-mail não é cautela de praxe: é medição.** No smoke de 2026-08-27 um endereço
 * pessoal conhecido devolveu uma pessoa que não é a titular dele, e um segundo endereço devolveu
 * duas. A base liga endereço a cadastro por caminhos que ela não declara — formulário preenchido
 * por terceiro, endereço reaproveitado, dado velho. Promover o resultado único faria a máquina
 * apontar um CPF que a origem nunca apontou, e o quadro inteiro passaria a ser montado em cima
 * dele. A mesma lógica que impede `BuscarCpfPorNome` de confirmar sem máscara.
 *
 * 🔴 **Sem retry automático, como toda fonte da ponte.** A origem é uma conta de USUÁRIO no
 * Telegram e a mensagem é at-most-once: silêncio pode ter consumido a consulta do plano do outro
 * lado. O valor volta ao saldo e refazer é clique humano.
 *
 * Contrato e fixtures: `tests/Fixtures/Skynet/{email,telefone,placa}.txt`.
 */
class ResolverAlvoPorSemente
{
    /**
     * A fonte do catálogo que vende cada semente — é dela que sai o PREÇO.
     *
     * 🔴 **Nunca ler `config('telegram.skynet.precos.*')` direto aqui.** O número de tabela é o
     * último degrau de `CatalogoFontesAvulsas::precoDe()`, e acima dele estão a escada por plano,
     * o override do admin e a **inclusão no plano, que devolve R$ 0,00**. Preço muda, e a
     * intenção declarada é que estas fontes possam ficar de graça: quem lê a tabela crua
     * continuaria cobrando depois de o produto decidir não cobrar mais.
     */
    private const FONTE_DA_SEMENTE = [
        Investigacao::ALVO_EMAIL => 'titular_email',
        Investigacao::ALVO_TELEFONE => 'titular_telefone',
        Investigacao::ALVO_PLACA => 'confirmacao_veicular',
    ];

    public function __construct(
        private readonly SkynetService $skynet,
        private readonly SaldoService $saldo,
        private readonly CatalogoFontesAvulsas $catalogo,
        private readonly PrivCpfDataService $identidadesPf,
        private readonly \App\Services\Consultas\CotaNaInvestigacao $cota,
        private readonly VeiculoDaSemente $veiculos,
    ) {}

    /** O comando do bot que resolve cada semente. */
    public function comandoDe(string $alvoTipo): ComandoSkynet
    {
        return match ($alvoTipo) {
            Investigacao::ALVO_EMAIL => ComandoSkynet::Email,
            Investigacao::ALVO_TELEFONE => ComandoSkynet::Telefone,
            Investigacao::ALVO_PLACA => ComandoSkynet::Placa,
            default => throw new RuntimeException('Tipo de alvo sem comando de resolução: '.$alvoTipo),
        };
    }

    /**
     * Quanto sai do saldo para resolver esta semente, com a escada de plano do comprador.
     *
     * ⚠️ **R$ 0,00 é um resultado LEGÍTIMO**, não um erro de cotação: é o que a fonte inclusa no
     * plano devolve. Quem chama trata zero como "grátis", nunca como "não deu para cotar" — e a
     * tela escreve "abrir e procurar" em vez de um preço.
     */
    public function precoDe(string $alvoTipo, ?int $userId = null): float
    {
        $chave = $this->chaveFonteDe($alvoTipo);

        return round($this->catalogo->precoDe($chave, [], $userId), 2);
    }

    /** Chave canônica do catálogo que vende a resolução desta semente. */
    public function chaveFonteDe(string $alvoTipo): string
    {
        return self::FONTE_DA_SEMENTE[$alvoTipo]
            ?? throw new RuntimeException('Tipo de alvo sem fonte de preço: '.$alvoTipo);
    }

    /** Ponte de pé E o comando daquela semente ligado. Sem os dois, a tela não oferece o caminho. */
    public function ligada(string $alvoTipo): bool
    {
        return (bool) config('telegram.ponte.ativa') && $this->comandoDe($alvoTipo)->ativo();
    }

    /**
     * 🔴 **Só a PLACA e o TELEFONE promovem o candidato único.** Ver a tabela da classe: o e-mail
     * devolve associação, não titularidade, e um nome sozinho ali é lido como fato justamente
     * quando é mais frágil.
     */
    public function promoveSozinha(string $alvoTipo, ?array $candidato = null): bool
    {
        if (! in_array($alvoTipo, [Investigacao::ALVO_PLACA, Investigacao::ALVO_TELEFONE], true)) {
            return false;
        }

        return $this->motivoParaConfirmar($alvoTipo, $candidato) === null;
    }

    /**
     * Por que o candidato único ainda precisa do aval de quem sabe do caso — ou `null`.
     *
     * 🔴 **Placa cujo dono registrado é EMPRESA não vira alvo sozinha.** Locadora, frota,
     * financeira e arrendadora aparecem no registro do Detran no lugar de quem dirige, e o
     * investigador que anotou a placa na portaria quase nunca procura a Localiza. Promover abriria
     * a rede inteira da locadora — sócios, filiais, dezenas de bens — em cima de uma pergunta que
     * era sobre uma pessoa. O dado não está errado: o carro É da empresa. Quem decide se ela é o
     * alvo é o usuário, e a tela mostra o nome antes de ele escolher.
     *
     * Telefone de empresa segue promovendo: a linha comercial responde "de quem é este número"
     * sem intermediário, e o CNPJ É a resposta.
     */
    public function motivoParaConfirmar(string $alvoTipo, ?array $candidato): ?string
    {
        if ($alvoTipo === Investigacao::ALVO_PLACA && ($candidato['tipo_pessoa'] ?? null) === 'PJ') {
            return 'O veículo está registrado em nome de uma empresa. Locadora, frota e financeira '
                .'aparecem no lugar de quem usa o carro, confirme se é ela que você quer investigar.';
        }

        return null;
    }

    /**
     * @return array{preco: float, candidatos: list<array<string, mixed>>, total_origem: int,
     *               contexto: array<string, mixed>}
     */
    public function executar(User $user, Investigacao $investigacao, string $idempotencia, ?float $precoConfirmado = null): array
    {
        $tipo = (string) $investigacao->alvo_tipo;
        $comando = $this->comandoDe($tipo);
        $semente = $investigacao->sementeDoAlvo();

        if ($semente === null) {
            throw new RuntimeException('Esta investigação não guardou a semente que a abriu.');
        }

        $preco = $this->precoDe($tipo, $user->accountOwner()->id);
        $chave = 'investigacao:resolver-semente:'.hash('sha256', implode('|', [
            $user->accountOwner()->id,
            $investigacao->id,
            $idempotencia,
        ]));

        if (is_array($anterior = Cache::get($chave))) {
            return $anterior;
        }

        $lock = Cache::lock($chave.':lock', (int) config('telegram.skynet.timeout', 90) + 30);

        if (! $lock->get()) {
            throw new RuntimeException('Esta busca já está em andamento. Aguarde a resposta antes de tentar novamente.');
        }

        try {
            if (is_array($anterior = Cache::get($chave))) {
                return $anterior;
            }

            if (! \App\Support\FonteSensivel::liberadaPara(\App\Support\FonteSensivel::ator() ?? $user, $this->chaveFonteDe($tipo))) {
                throw new RuntimeException('Consulta restrita. Fale com a nossa equipe para liberar na sua conta.');
            }

            // Grátis passa direto: `deduct()` já devolveria `true` para zero, mas o caminho
            // explícito é o que impede uma mensagem de "saldo insuficiente" numa busca que não
            // custa nada — e é ele que sobrevive à fonte virar inclusa no plano.
            // Cota do plano primeiro (spec 2026-10-14): dentro dela a busca sai a R$ 0. Só disputa a
            // cota o que custa — fonte já grátis não queima unidade (mesma regra do lote).
            $reservaCota = $this->cota->reservarConfirmada($user, $this->chaveFonteDe($tipo), $tipo.':'.$semente, $preco, $precoConfirmado);
            if ($reservaCota !== null) {
                $preco = 0.0;
            }

            if ($preco > 0 && ! $this->saldo->deduct(
                $user,
                $preco,
                'consulta_lote',
                'Resolução de alvo por '.mb_strtolower((string) $investigacao->rotuloDaSemente()).' na investigação #'.$investigacao->id,
                $investigacao,
            )) {
                throw new RuntimeException($this->saldo->motivoIndisponibilidade($user, $preco)
                    ?? 'Não foi possível descontar o saldo desta consulta.');
            }

            try {
                $resposta = $this->skynet->consultar(
                    $comando,
                    $semente,
                    $investigacao->finalidadeDeclarada(),
                    (int) config('telegram.skynet.timeout', 90),
                );

                if (! $resposta['respondeu']) {
                    throw new RuntimeException('O bot não respondeu dentro do prazo.');
                }

                // Respondeu não é o mesmo que respondeu A BUSCA: aviso de limite de plano, sessão
                // recusada ou formato mudado voltam como texto qualquer. Sem este portão o usuário
                // pagaria para ver "nada encontrado" — uma resposta que a origem nunca deu.
                if (! RespostaSkynet::reconhecida($comando->comando(), $resposta['texto'])) {
                    throw new RuntimeException(
                        'A origem respondeu fora do formato conhecido e a busca não pôde ser lida. '
                        .'Nada foi cobrado, tente de novo em alguns minutos.'
                    );
                }
            } catch (Throwable $e) {
                $this->cota->estornar($reservaCota);
                // O cliente não assume o risco da ponte. `add()` ignora zero sozinho, e o
                // condicional deixa explícito que busca grátis não gera lançamento de estorno.
                if ($preco > 0) {
                    $this->saldo->add(
                        $user,
                        $preco,
                        'consulta_refund',
                        'Estorno da resolução de alvo: consulta não concluída',
                        $investigacao,
                    );
                }

                throw $e;
            }

            $resultado = $this->ler($tipo, $resposta['texto']) + ['preco' => $preco];

            // A resposta PAGA é guardada antes de qualquer escrita derivada dela: uma falha na
            // promoção não pode deixar o usuário sem resultado, sem estorno (correto — o bot
            // respondeu) e sem cache, com o próximo clique cobrando a mesma pergunta de novo.
            Cache::put($chave, $resultado, now()->addMinutes(10));

            // O carro que a placa revelou é patrimônio do dono, e já foi pago: fica guardado para
            // a promoção gravá-lo no acervo (`/app/bens`) — ver `VeiculoDaSemente`. Falhar aqui
            // não pode custar a resposta que o usuário comprou.
            if ($tipo === Investigacao::ALVO_PLACA && $resultado['candidatos'] !== []) {
                try {
                    $this->veiculos->guardar($investigacao, (string) $resposta['texto']);
                } catch (Throwable $e) {
                    report($e);
                }
            }

            // A identidade que veio junto de graça é guardada mesmo quando o usuário ainda vai
            // escolher: nome e nascimento são exatamente o que `cadastro_pf` e a CND Federal
            // exigem na fonte seguinte. Sem isto, ele paga a busca, ganha o CPF e ainda topa com
            // "informe a data de nascimento" uma tela adiante, tendo o dado na mão.
            foreach ($resultado['candidatos'] as $candidato) {
                if (strlen((string) $candidato['documento']) !== 11) {
                    continue;
                }

                $this->identidadesPf->lembrarIdentidade((string) $candidato['documento'], [
                    'nome' => $candidato['nome'] ?? null,
                    'birthdate' => DataBr::parse($candidato['nascimento'] ?? null)?->format('Y-m-d'),
                ]);
            }

            return $resultado;
        } finally {
            $lock->release();
        }
    }

    /**
     * @return array{candidatos: list<array<string, mixed>>, total_origem: int, contexto: array<string, mixed>}
     */
    private function ler(string $tipo, string $texto): array
    {
        return match ($tipo) {
            Investigacao::ALVO_EMAIL => $this->lerEmail($texto),
            Investigacao::ALVO_TELEFONE => $this->lerTelefone($texto),
            Investigacao::ALVO_PLACA => $this->lerPlaca($texto),
            default => throw new RuntimeException('Tipo de alvo sem leitura: '.$tipo),
        };
    }

    /** @return array{candidatos: list<array<string, mixed>>, total_origem: int, contexto: array<string, mixed>} */
    private function lerEmail(string $texto): array
    {
        $lida = RespostaSkynet::email($texto);
        $candidatos = [];

        foreach ((array) ($lida['candidatos'] ?? []) as $c) {
            $candidato = $this->candidato($c['cpf'] ?? null, $c['nome'] ?? null, $c['nascimento'] ?? null, $c['sexo'] ?? null);

            if ($candidato !== null) {
                $candidatos[$candidato['documento']] = $candidato;
            }
        }

        $candidatos = array_values($candidatos);

        return [
            'candidatos' => $candidatos,
            'total_origem' => max((int) ($lida['total'] ?? 0), count($candidatos)),
            'contexto' => [],
        ];
    }

    /**
     * O telefone devolve UM titular — e o endereço dele, que é o que torna esta semente vendável.
     *
     * O endereço viaja em `contexto` e não vira candidato: ele não identifica ninguém sozinho, e
     * quem o consome é a tela, para mostrar de quem é a linha antes de o usuário decidir.
     *
     * @return array{candidatos: list<array<string, mixed>>, total_origem: int, contexto: array<string, mixed>}
     */
    private function lerTelefone(string $texto): array
    {
        $lida = RespostaSkynet::telefone($texto);
        $candidato = $this->candidato($lida['documento'] ?? null, $lida['nome'] ?? null, null, null);

        return [
            'candidatos' => $candidato === null ? [] : [$candidato],
            'total_origem' => $candidato === null ? 0 : 1,
            'contexto' => array_filter([
                'telefone' => $lida['telefone'] ?? null,
                'logradouro' => $lida['logradouro'] ?? null,
                'numero' => $lida['numero'] ?? null,
                'bairro' => $lida['bairro'] ?? null,
                'municipio' => $lida['municipio'] ?? null,
                'uf' => $lida['uf'] ?? null,
                'cep' => $lida['cep'] ?? null,
            ], fn ($v) => $v !== null && $v !== ''),
        ];
    }

    /**
     * A placa devolve PROPRIETÁRIO e POSSUIDOR — e eles nem sempre são a mesma pessoa.
     *
     * 🔴 **Divergiram, são dois candidatos e o usuário escolhe.** Leasing, alienação fiduciária e
     * consórcio põem o banco como proprietário e quem dirige como possuidor; escolher um dos dois
     * pela máquina apontaria o alvo errado em metade dos casos — e o errado é justamente o que o
     * investigador procura. Iguais, é um candidato só e a promoção é automática.
     *
     * 🔴 **`DOC. FATURADO` fica FORA, sempre.** É o CNPJ da concessionária que emitiu a nota de
     * venda, não um dono: no fixture medido ele é uma revenda de Dourados. Oferecê-lo como alvo
     * abriria uma diligência contra a loja que vendeu o carro.
     *
     * @return array{candidatos: list<array<string, mixed>>, total_origem: int, contexto: array<string, mixed>}
     */
    private function lerPlaca(string $texto): array
    {
        $lida = RespostaSkynet::placa($texto);
        $candidatos = [];

        foreach (['proprietario' => 'Proprietário', 'possuidor' => 'Possuidor'] as $chave => $papel) {
            $pessoa = (array) ($lida[$chave] ?? []);
            $candidato = $this->candidato($pessoa['documento'] ?? null, $pessoa['nome'] ?? null, null, null);

            if ($candidato === null) {
                continue;
            }

            // Mesma pessoa nos dois blocos (o caso comum) é UM candidato com os dois papéis, não
            // duas linhas idênticas para o usuário desempatar.
            if (isset($candidatos[$candidato['documento']])) {
                $candidatos[$candidato['documento']]['papel'] .= ' e '.mb_strtolower($papel);

                continue;
            }

            $candidatos[$candidato['documento']] = $candidato + ['papel' => $papel];
        }

        $candidatos = array_values($candidatos);

        return [
            'candidatos' => $candidatos,
            'total_origem' => count($candidatos),
            'contexto' => array_filter([
                'placa' => $lida['placa'] ?? null,
                'marca_modelo' => $lida['marca_modelo'] ?? null,
                'ano_modelo' => $lida['ano_modelo'] ?? null,
                'cor' => $lida['cor'] ?? null,
                'chassi' => $lida['chassi'] ?? null,
                'renavam' => $lida['renavam'] ?? null,
                'situacao' => $lida['situacao'] ?? null,
                'municipio' => $lida['municipio'] ?? null,
                'uf' => $lida['uf'] ?? null,
                // Data-TETO da posse atual, nunca data de venda: o CRV também é reemitido em 2ª
                // via e em mudança de município. O nome do campo carrega essa ressalva junto.
                'emissao_ultimo_crv' => $lida['emissao_ultimo_crv'] ?? null,
                'restricoes' => $lida['restricoes'] ?? null,
            ], fn ($v) => $v !== null && $v !== '' && $v !== []),
        ];
    }

    /**
     * Um candidato válido, ou `null`.
     *
     * A origem manda PF e PJ na MESMA chave (`CPF/CNPJ`) em todos os três comandos, então o tipo
     * sai do tamanho. CPF com dígito verificador inválido é ruído de parse: oferecê-lo faria o
     * usuário gastar a fonte seguinte num documento que não existe.
     *
     * @return array<string, mixed>|null
     */
    private function candidato(?string $bruto, ?string $nome, ?string $nascimento, ?string $sexo): ?array
    {
        $documento = Documento::normalizar((string) $bruto) ?? '';
        $pj = strlen($documento) === 14;

        if (! ($pj ? Cnpj::valido($documento) : Cpf::valido($documento))) {
            return null;
        }

        return [
            'documento' => $documento,
            'documento_formatado' => $pj ? Cnpj::formatar($documento) : Cpf::formatar($documento),
            'tipo_pessoa' => $pj ? 'PJ' : 'PF',
            'nome' => trim((string) $nome) ?: null,
            'nascimento' => $nascimento,
            'nascimento_iso' => DataBr::parse($nascimento)?->format('Y-m-d'),
            'sexo' => $sexo,
        ];
    }
}
