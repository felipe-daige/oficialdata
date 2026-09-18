<?php

namespace App\Services\Consultas\Fontes\Advocacia;

use App\Services\Consultas\Contracts\FonteDuasEtapas;
use App\Services\Consultas\Contracts\FonteEtapa2FalhaTransitoria;
use App\Services\Consultas\Fontes\Concerns\FalhaTransitoriaEtapa2;
use App\Services\Consultas\Fontes\FonteCertidaoInfoSimples;
use App\Support\DataBr;
use App\Support\EmailPedidoCertidao;

/**
 * Base das 5 CERTIDÕES DE DISTRIBUIÇÃO do TJSP pela família `pedido-certidao` → `obter-certidao`.
 *   Etapa 1 `tribunal/tjsp/pedido-certidao` (esaj `abrirCadastro.do`): protocola → `numero_pedido`
 *   + `pedido_data`. Etapa 2 `tribunal/tjsp/obter-certidao` (`realizarDownload.do`): baixa o PDF.
 *
 * 🟢 **Não exige GOV.BR nem A1** — ao contrário do `certidao_tjsp` (`pedido-civel`), que roda com a
 * credencial de SISTEMA e carrega a pendência de trocá-la pelo A1 do usuário. Aqui não há param de
 * login: a pendência não existe.
 *
 * 🔴 **Não é a família do `certidao_tjsp`.** Aquela usa `obter-cert-1grau`, INDISPONÍVEL na origem
 * desde 2026-08-01: o TJSP aceita e cobra o pedido e o download nunca entrega (foi o que matou o
 * pedido 2 do lote 267). Esta etapa 2 está 100% no painel.
 *
 * Quatro armadilhas do contrato (docs/verticais/advocacia/certidoes-distribuicao-tjsp.md §2):
 *  1. `pedido_data` vai em **ISO** na etapa 2; a etapa 1 devolve `d/m/Y` na renderização.
 *  2. Os campos da etapa 2 DIVERGEM do endpoint antigo: `certidao_codigo` ≠ `numero_certidao`,
 *     `emissao_data` ≠ `data_emissao`, veredito em `conseguiu_emitir_certidao_negativa`.
 *  3. `conseguiu_emitir_certidao_negativa: false` **não é "Positiva"** — é falha de emissão →
 *     INDETERMINADO (mesma regra do `pref/sp/sao-paulo/iptu` e do `antecedentes_sp`).
 *  4. A resposta da etapa 2 **não traz `tipo_certidao` nem `instancia`**: não dá para conferir pelo
 *     payload se voltou a certidão pedida. A natureza é fixada pelo `modelo` na etapa 1 — e o
 *     primeiro smoke tem de ABRIR o PDF e conferir (foi o TJMG entregando cível por criminal).
 *
 * 🔴 **Em PF, `rg` OU `cin` é OBRIGATÓRIO — o painel diz "opcional" e MENTE.** Medido no smoke de
 * 2026-08-30 (`certidao_tjsp_execucao_penal`, R$ 0,24 gastos): sem nenhum dos dois a origem devolve
 * `606` **billable** — *"O parâmetro 'rg' não pode ser vazio caso o parâmetro 'cpf' seja
 * preenchido."*. Por isso `aplicavelPara()` barra a PF sem documento de identidade: sem a trava,
 * TODO cliente PF sem RG no cadastro pagaria por um pedido que a origem recusa. Mesma estrutura do
 * `antecedentes_sp` (RG completo × CIN).
 *
 * ⚠️ **RG preenchido com o número do CPF NÃO é processado** pela origem — por isso o valor vem do
 * cadastro e nunca é derivado do CPF. Com `cin`, o pedido sai com "DECLARA NÃO POSSUIR RG", que é a
 * via de quem não tem RG.
 */
abstract class TjspDistribuicaoFonteBase extends FonteCertidaoInfoSimples implements FonteDuasEtapas, FonteEtapa2FalhaTransitoria
{
    use FalhaTransitoriaEtapa2;

    /** Os DOIS gêneros que a origem aceita no modelo 6. */
    private const GENEROS = ['M' => 'M', 'MASCULINO' => 'M', 'F' => 'F', 'FEMININO' => 'F'];

    /**
     * E-mail gerado na etapa 1, por documento do alvo. O `email_envio` só pode ser usado 1 vez a
     * cada 30 min por endereço, então cada pedido leva o seu (`certidoes-<hash>@`, sobre o
     * catch-all) — e ele precisa chegar à `correlacao` para ser a chave de correlação da caixa.
     * A resposta ECOA os dados do pedido; o mapa é a rede de segurança para quando não ecoar.
     *
     * @var array<string, string>
     */
    private array $emailPorDocumento = [];

    /** `modelo` da origem: 1 falências · 2 inventários · 4 cível · 6 criminal · 7 execução penal. */
    abstract protected function modelo(): string;

    public function slug(): string
    {
        return 'tribunal/tjsp/pedido-certidao';
    }

    public function slugObter(array $alvo): string
    {
        return 'tribunal/tjsp/obter-certidao';
    }

    public function custoCreditos(): float
    {
        return (float) config('consultas.fontes.'.$this->chave(), 2.00);
    }

    /**
     * Gate de liberação pública. `FonteCertidaoInfoSimples` não chama `validadaParaPublico()`
     * sozinha, e fonte de 2 etapas fora do gate é pior que fonte comum: ela COBRA e só falha dias
     * depois (foi o buraco que deixou o TJMS vendável em 2026-07-31).
     */
    public function pronta(): bool
    {
        return parent::pronta() && $this->validadaParaPublico();
    }

    public function aplicavelPara(array $alvo): bool
    {
        if (! filled(config('advocacia.email_solicitante'))) {
            return false;
        }

        // 🔴 O que a FONTE declara aceitar manda aqui também, não só na vitrine. A base respondia
        // `true` para PJ sem olhar `aceitaPessoa()`, e a de inventários (modelo 54) é PF-only na
        // ORIGEM — o TJSP publica `tpPessoa: "F"` em `consultarCamposPorModeloSelecionado.do`, e
        // sucessão não existe para empresa. A vitrine já barrava (o catálogo declara `['PF']`), mas
        // qualquer caminho que não passe por ela — lote antigo, retry, API — protocolaria um pedido
        // que o tribunal não emite, e o `606` da origem é BILLABLE. Defesa no predicado que o job
        // consulta, que é o último antes do dinheiro sair.
        if (! in_array($this->ehPf($alvo) ? 'PF' : 'PJ', $this->aceitaPessoa(), true)) {
            return false;
        }

        if ($this->nomeDe($alvo) === '') {
            return false;
        }

        if (! $this->ehPf($alvo)) {
            return true;
        }

        // Cada exigência abaixo foi medida como `606` BILLABLE na origem — não é validação nossa.
        // Barrar aqui é o que troca a cobrança por um aviso gratuito.
        return $this->faltandoPf($alvo) === [];
    }

    /**
     * O que falta ao alvo PF, em português, para o pedido não voltar `606` cobrado.
     *
     * @return list<string>
     */
    protected function faltandoPf(array $alvo): array
    {
        $faltando = [];
        if ($this->identidade($alvo) === []) {
            $faltando[] = 'o RG (ou a expedição da CIN)';
        }
        if ($this->genero($alvo) === '') {
            $faltando[] = 'o gênero';
        }
        if ($this->exigeNomeMae() && $this->nomeMae($alvo) === '') {
            $faltando[] = 'o nome da mãe';
        }
        if ($this->exigeNascimento() && $this->nascimento($alvo) === '') {
            $faltando[] = 'a data de nascimento';
        }

        return $faltando;
    }

    public function motivoIndisponivel(array $alvo): string
    {
        if (! filled(config('advocacia.email_solicitante'))) {
            return 'A certidão do TJSP exige um e-mail de solicitante configurado.';
        }

        if ($this->nomeDe($alvo) === '') {
            return $this->ehPf($alvo)
                ? 'O TJSP exige o nome completo do consultado — indisponível no cadastro deste CPF.'
                : 'O TJSP exige a razão social do consultado — indisponível no cadastro deste CNPJ.';
        }

        return 'Para certidão de pessoa física o TJSP exige '.implode(' e ', $this->faltandoPf($alvo))
            .' do consultado — complete o cadastro deste CPF. Sem esse dado a origem recusa o '
            .'pedido, e a recusa é cobrada.';
    }

    public function params(array $alvo): array
    {
        // `parent::params()` decide entre `cpf` e `cnpj` pelo tipo do alvo.
        $params = parent::params($alvo) + [
            'modelo' => $this->modelo(),
            'email_envio' => $this->emailDoPedido($alvo),
        ];

        if (! $this->ehPf($alvo)) {
            return $params + ['razao_social' => $this->nomeDe($alvo)];
        }

        // 🔴 `genero` é obrigatório em TODA PF, não só no modelo 6. Medido em 2026-08-30 com o
        // modelo 7: `606` billable — *"O parâmetro 'genero' não pode ser vazio caso 'modelo' seja
        // 1, 2, 4 ou 5 para PF."* A mensagem lista modelos que não eram o enviado (e cita o `5`,
        // que o painel dá como inexistente), então a regra real é PF, não o modelo.
        $params += ['nome_completo' => $this->nomeDe($alvo), 'genero' => $this->genero($alvo)]
            + $this->identidade($alvo);

        // Filiação e nascimento vão QUANDO EXISTEM, em qualquer modelo: são campos do formulário
        // de origem e o que a origem exige por modelo já se provou mais amplo do que o painel diz
        // (o `nome_mae` é obrigatório no 6 E no 7). Mandar o dado que temos evita descobrir a
        // próxima exigência a R$ 0,24 por tentativa; o que NÃO se faz é inventar valor.
        foreach (['nome_mae' => $this->nomeMae($alvo), 'birthdate' => $this->nascimento($alvo)] as $campo => $valor) {
            if ($valor !== '') {
                $params[$campo] = $valor;
            }
        }

        return $params;
    }

    /**
     * O modelo exige a filiação materna? Medido: `606` billable nos modelos **6 e 7** sem ela.
     * Quem não exige continua mandando o dado se o cadastro o tiver (ver `params()`).
     */
    protected function exigeNomeMae(): bool
    {
        return false;
    }

    /** O modelo exige a data de nascimento? Contrato do painel: modelo 6. */
    protected function exigeNascimento(): bool
    {
        return false;
    }

    protected function nomeMae(array $alvo): string
    {
        return trim((string) ($alvo['nome_mae'] ?? ''));
    }

    protected function nascimento(array $alvo): string
    {
        return $this->dataIso(trim((string) ($alvo['birthdate'] ?? '')));
    }

    /**
     * Documento de identidade da PF: `rg` do cadastro, ou `cin` para quem não tem RG. Um ramo só —
     * mandar os dois deixaria a ORIGEM escolher, e quem decide é o que o usuário preencheu (o RG
     * tem precedência por ser o cadastro histórico). Vazio = a fonte não se aplica e não cobra.
     *
     * O número da CIN é o **CPF** — é assim que a Carteira de Identidade Nacional é numerada, e é o
     * que o `antecedentes_sp` já manda em `cin_cpf`. Mas só sai quando o usuário informou a
     * EXPEDIÇÃO da CIN (`cin_expedicao`), que é a declaração de que o alvo de fato a possui:
     * derivar o número do CPF sem essa declaração seria mandar identidade para quem talvez não a
     * tenha, e o pedido volta `606` cobrado.
     *
     * @return array<string,string>
     */
    protected function identidade(array $alvo): array
    {
        $rg = $this->digitos($alvo['rg'] ?? '');
        if ($rg !== '') {
            return ['rg' => $rg];
        }

        $cpf = $this->digitos($alvo['cpf'] ?? $alvo['documento'] ?? '');
        $temCin = trim((string) ($alvo['cin_expedicao'] ?? '')) !== '';

        return $temCin && $cpf !== '' ? ['cin' => $cpf] : [];
    }

    /** Etapa 1 aceita = pedido PROTOCOLADO, ainda não emitido. Bloco pendente âmbar. */
    protected function mapearSucesso(array $data): array
    {
        return [
            'status' => \App\Support\CertidaoBadge::STATUS_EM_ANDAMENTO,
            'certidao_codigo' => $this->texto($data['numero_pedido'] ?? null),
            'emissao_data' => null,
            'data_validade' => null,
            // O TJSP não declara prazo de emissão (§4.6 do doc do provedor) — prometer "até N dias"
            // seria inventar SLA de terceiro.
            'mensagem' => 'Certidão de distribuição solicitada ao TJSP. O tribunal não informa prazo '
                .'de emissão; você será avisado quando a certidão estiver disponível.',
        ];
    }

    /**
     * `numero_pedido` + `pedido_data` são o par que a etapa 2 exige — sem os DOIS não há como
     * baixar, e um pedido sem correlação é entrega impossível (o motor reclassifica para `fatal`
     * e estorna). `email_envio` viaja junto porque é a chave de correlação da caixa de e-mail.
     */
    public function extrairCorrelacao(array $data): array
    {
        $numero = $this->texto($data['numero_pedido'] ?? null);
        $dataPedido = $this->dataIso(
            $this->texto($data['normalized_pedido_data'] ?? null) ?: $this->texto($data['pedido_data'] ?? null)
        );

        if ($numero === '' || $dataPedido === '') {
            return [];
        }

        $correlacao = ['numero_pedido' => $numero, 'pedido_data' => $dataPedido];

        $email = $this->emailEcoado($data);
        if ($email !== '') {
            $correlacao['email_envio'] = $email;
        }

        return $correlacao;
    }

    /** Etapa 2 (sem credencial): número do pedido + documento + a data do pedido em ISO. */
    public function paramsObter(array $alvo, array $correlacao): array
    {
        $documento = $this->ehPf($alvo)
            ? ['cpf' => $this->digitos($alvo['cpf'] ?? $alvo['documento'] ?? '')]
            : ['cnpj' => $this->digitos($alvo['cnpj'] ?? $alvo['documento'] ?? '')];

        return $documento + [
            'numero_pedido' => (string) ($correlacao['numero_pedido'] ?? ''),
            'pedido_data' => $this->dataIso((string) ($correlacao['pedido_data'] ?? '')),
        ];
    }

    /**
     * 🔴 `conseguiu_emitir_certidao_negativa: false` é FALHA DE EMISSÃO, não "Positiva". Ler esse
     * `false` como "consta" acusaria o alvo de ter feitos distribuídos numa fonte paga — o erro
     * que o `certidao_tcu` cometeu em 2026-07-29. Só `true` é veredito; `false` é INDETERMINADO,
     * com a mensagem da origem preservada.
     */
    public function mapearObter(array $data): array
    {
        $codigo = $this->texto($data['certidao_codigo'] ?? null);
        $emitiu = $data['conseguiu_emitir_certidao_negativa'] ?? null;

        // Nem código nem pronunciamento = tribunal ainda não processou. Repetir depois.
        if ($codigo === '' && ! is_bool($emitiu)) {
            return ['pronta' => false, 'bloco' => []];
        }

        $indeterminada = $emitiu === false;

        return [
            'pronta' => true,
            'bloco' => [
                'status' => $indeterminada ? 'INDETERMINADO' : 'Negativa',
                'nada_consta' => ! $indeterminada,
                'certidao_codigo' => $codigo !== '' ? $codigo : null,
                // Campo da família nova: `emissao_data`, NÃO `data_emissao` do endpoint antigo.
                'emissao_data' => $data['emissao_data'] ?? null,
                'data_validade' => null, // a origem não devolve validade
                'comprovante' => $data['site_receipt'] ?? null,
                'mensagem' => $indeterminada
                    ? ($this->texto($data['mensagem'] ?? null)
                        ?: 'O TJSP não conseguiu emitir a certidão negativa para este pedido. '
                          .'O resultado é indeterminado — não afirma que constam feitos.')
                    : ($data['mensagem'] ?? null),
            ],
        ];
    }

    /** A origem leva ~19,5 s para protocolar; a 1ª conferência espera o tribunal processar. */
    public function prazoInicialMinutos(): int
    {
        return (int) config('advocacia.tjsp_distribuicao.prazo_inicial_min', 60);
    }

    /** Backoff ESCALONADO — cada conferência é chamada PAGA (R$ 0,20 na etapa 2). */
    public function intervaloVerificacaoMinutos(int $tentativa): int
    {
        $escala = (array) config('advocacia.tjsp_distribuicao.intervalos_min', [60, 240, 720, 1440]);
        $idx = max(0, min($tentativa - 1, count($escala) - 1));

        return (int) ($escala[$idx] ?? 1440);
    }

    public function maxVerificacoes(): int
    {
        return (int) config('advocacia.tjsp_distribuicao.max_verificacoes', 5);
    }

    /**
     * Endereço ÚNICO deste pedido, memorizado pelo documento do alvo: `params()` roda antes da
     * chamada e `extrairCorrelacao()` depois dela, e o endereço tem de ser o MESMO nos dois —
     * gerar de novo na leitura gravaria um endereço que o tribunal nunca viu.
     */
    protected function emailDoPedido(array $alvo): string
    {
        $doc = $this->digitos($alvo['documento'] ?? $alvo['cpf'] ?? $alvo['cnpj'] ?? '');

        return $this->emailPorDocumento[$doc] = EmailPedidoCertidao::gerar();
    }

    /**
     * O endereço que foi ao tribunal: o eco da resposta manda, e o mapa da execução é o fallback
     * para quando a origem não ecoa o campo (o contrato não garante).
     */
    private function emailEcoado(array $data): string
    {
        $ecoado = strtolower($this->texto($data['email_envio'] ?? $data['email'] ?? null));
        if ($ecoado !== '') {
            return $ecoado;
        }

        $doc = $this->digitos($data['cpf'] ?? $data['cnpj'] ?? $data['documento'] ?? '');
        if ($doc !== '' && isset($this->emailPorDocumento[$doc])) {
            return $this->emailPorDocumento[$doc];
        }

        // Execução com um único pedido em voo: o endereço é inequívoco.
        return count($this->emailPorDocumento) === 1 ? (string) reset($this->emailPorDocumento) : '';
    }

    /** `d/m/Y` vira ISO; ISO passa direto. `Carbon::parse` leria `22/12/2021` como m/d/Y. */
    protected function dataIso(string $data): string
    {
        $data = trim($data);
        if ($data === '' || preg_match('/^\d{4}-\d{2}-\d{2}$/', $data)) {
            return $data;
        }

        return DataBr::parse($data)?->format('Y-m-d') ?? '';
    }

    /**
     * O DOCUMENTO manda quando existe: o alvo da etapa 2 é remontado a partir do pedido e nem
     * sempre carrega `tipo_pessoa`. Confiar só na chave fez o CPF sair no param `cnpj` e a origem
     * recusar um pedido já pago (2026-08-30) — aqui o dado decide, e a chave é o desempate.
     */
    protected function ehPf(array $alvo): bool
    {
        $documento = $this->digitos($alvo['documento'] ?? $alvo['cpf'] ?? $alvo['cnpj'] ?? '');
        if (strlen($documento) === 11) {
            return true;
        }
        if (strlen($documento) === 14) {
            return false;
        }

        return strtoupper((string) ($alvo['tipo_pessoa'] ?? 'PJ')) === 'PF';
    }

    /** Nome (PF) ou razão social (PJ) — o formulário exige um dos dois, conforme a pessoa. */
    protected function nomeDe(array $alvo): string
    {
        return $this->ehPf($alvo)
            ? trim((string) ($alvo['nome'] ?? ''))
            : trim((string) ($alvo['razao_social'] ?? ''));
    }

    /** Gênero na grafia da origem (`M`/`F`); '' quando o cadastro não diz — nunca chuta. */
    protected function genero(array $alvo): string
    {
        $bruto = trim((string) ($alvo['genero'] ?? ''));
        if ($bruto === '') {
            return '';
        }

        $ascii = @iconv('UTF-8', 'ASCII//TRANSLIT', $bruto);
        $texto = mb_strtoupper(trim($ascii !== false ? $ascii : $bruto));

        return self::GENEROS[$texto] ?? '';
    }

    protected function digitos(mixed $valor): string
    {
        return preg_replace('/\D/', '', (string) $valor) ?? '';
    }

    protected function texto(mixed $valor): string
    {
        return is_scalar($valor) ? trim((string) $valor) : '';
    }
}
