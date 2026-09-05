<?php

namespace App\Services\Consultas\Fontes\Advocacia;

use App\Services\Consultas\Contracts\FonteCodigoNoPdf;
use App\Services\Consultas\Contracts\FonteComercial;
use App\Services\Consultas\Dto\ImprobidadeConsultaV1;
use App\Services\Consultas\Dto\ImprobidadeResultadoV1;
use App\Services\Consultas\Fontes\FonteListaInfoSimples;
use App\Services\Consultas\Manifesto\ManifestoCodigo;
use App\Services\Consultas\Manifesto\ManifestoFonte;

/** CNJ — Cadastro de Improbidade Administrativa e Inelegibilidade. */
class ImprobidadeFonte extends FonteListaInfoSimples implements FonteCodigoNoPdf, FonteComercial
{
    public function chave(): string
    {
        return 'improbidade';
    }

    public function slug(): string
    {
        return 'cnj/improbidade';
    }

    /**
     * De quem a improbidade vem HOJE. Flip STAGED reversível sem deploy: `infosimples` (a revenda,
     * default) até o caminho nativo (`docs/plataforma/rpa/cnj-improbidade.md`) estar provado, então
     * `CONSULTAS_IMPROBIDADE_PROVIDER=cnj_improbidade`. `slug()` e `custoCreditos()` seguem válidos —
     * o slug InfoSimples só é usado enquanto este valor é `infosimples`.
     */
    public function provider(): string
    {
        return (string) config('consultas.improbidade_provider', 'infosimples');
    }

    /**
     * O gate segue o provider ativo — a flip de `consultas.improbidade_provider` é o interruptor
     * ÚNICO.
     *
     * - `cnj_improbidade`: basta a chave do 2Captcha (resolve o reCAPTCHA v2 do portal). A origem é
     *   pública e gratuita; o preço cobre automação + solve + arquivamento da certidão oficial.
     * - `infosimples` (default): o gate herdado (`infosimples_ativo` + token).
     */
    public function pronta(): bool
    {
        if ($this->provider() === 'cnj_improbidade') {
            return trim((string) config('services.twocaptcha.key', '')) !== '';
        }

        return parent::pronta();
    }

    /** CNJ indexa improbidade por CPF e CNPJ; PF liberada via advocacia.fontes_pf_liberadas (smoke 2026-07-23). */
    public function aceitaPessoa(): array
    {
        return $this->tiposPessoaComPfValidado();
    }

    public function custoCreditos(): float
    {
        return (float) config('consultas.fontes.improbidade', 1.00);
    }

    /**
     * 🔴 `registros` é o CONTADOR, não a relação — a relação é `registros_lista`.
     *
     * Medido no smoke pago de 2026-09-02 (CPF 592.023.436-91), `data[0]`:
     *
     *     {certidao_negativa: true, certidao_positiva: false,
     *      primeiro_registro: [], registros: 0, registros_lista: []}
     *
     * A lista antiga tinha `registros` como candidata a relação. Como ela vem inteiro (`0`),
     * `is_array()` reprovava; nenhuma das outras candidatas existe neste endpoint; e o sinal
     * default (`total`) também não. Resultado: `relacaoAusente()` disparava em TODO `200` e a
     * fonte devolvia INDETERMINADO sobre uma origem que tinha dito, com todas as letras,
     * `certidao_negativa: true`. Foram 16 consultas pagas assim, 16/16 sem veredito — a origem
     * respondeu, o cliente pagou R$ 1,00 e a tela não afirmou nada.
     */
    protected function chavesLista(): array
    {
        return ['registros_lista', 'condenacoes', 'processos', 'ocorrencias'];
    }

    /**
     * O contador e as duas flags de certidão são RESPOSTA da origem, mesmo com a relação vazia —
     * é a regra de "presença, não valor" de `relacaoAusente()`: `registros: 0` e
     * `certidao_negativa: false` são respostas legítimas de alvo limpo e de alvo com condenação.
     */
    protected function chavesSinalRelacao(): array
    {
        return ['registros', 'certidao_negativa', 'certidao_positiva'];
    }

    /** O CNJ chama de `registros` o que as outras origens chamam de `total`. */
    protected function chavesTotal(): array
    {
        return ['registros', 'total'];
    }

    /**
     * Campos documentados do item de `registros_lista` (`cpf_cnpj`, `nome`, `processo`,
     * `condenacao`).
     *
     * ⚠️ Diferente de CEIS/CNEP, o ramo POSITIVO deste endpoint ainda não foi medido: o smoke de
     * 2026-09-02 caiu em alvo limpo. Os nomes vêm da página pública da InfoSimples, não de um
     * `registros_lista` cheio — se a origem aninhar a condenação, o campo some da linha e a
     * correção é aqui. Enquanto isso o `total` sai do contador da origem, que independe do shape
     * do item, então a CONTAGEM está certa mesmo se o resumo estiver incompleto.
     */
    protected function camposResumo(): array
    {
        return ['cpf_cnpj', 'nome', 'processo', 'condenacao'];
    }

    /**
     * data[0] → bloco de `resultado_dados`.
     *
     * Ramo `cnj_improbidade`: o `data[0]` é a serialização de um {@see ImprobidadeResultadoV1}
     * (`ImprobidadeResultadoV1::paraProvider()`), no shape InfoSimples-compatível. A base
     * (`FonteListaInfoSimples`) já monta o bloco de LISTA a partir de `registros_lista` /
     * `registros` (o `paraProvider()` emite exatamente essas chaves + `certidao_negativa` /
     * `certidao_positiva`); aqui só ACRESCENTAMOS os campos de certidão (`certidao_codigo`,
     * `certidao_oficial`, `provider_efetivo`, `emissao_data` — só os não-null), sem tocar no que
     * a base já decidiu.
     *
     * Ramo `infosimples` (fallback legado por toggle): o mapeamento da base, intocado.
     */
    protected function mapearSucesso(array $data): array
    {
        $bloco = parent::mapearSucesso($data);

        if ($this->provider() === 'cnj_improbidade') {
            $dto = ImprobidadeResultadoV1::deProvider($data);

            if ($dto !== null) {
                $bloco += $dto->paraBlocoResultado();
            }
        }

        return $bloco;
    }

    /**
     * Igual à base — o contrato de saída NÃO muda (uma chave `improbidade` só). O único acréscimo é
     * `arquivo_rpa`: no ramo `cnj_improbidade` o PDF da Certidão oficial foi GRAVADO por nós no
     * volume compartilhado e o `ProcessarConsultaJob` o adota de lá (é o único ponto do fluxo com
     * `userId`). Molde: {@see \App\Services\Consultas\Fontes\CndtFonte::normalizar}.
     */
    public function normalizar(array $raw, string $status = 'sucesso'): array
    {
        $out = parent::normalizar($raw, $status);

        if ($status === 'sucesso' && $this->provider() === 'cnj_improbidade') {
            $arquivo = $raw['data'][0]['arquivo_rpa'] ?? null;

            if (is_string($arquivo) && trim($arquivo) !== '' && isset($out[$this->chave()])) {
                $out[$this->chave()]['arquivo_rpa'] = trim($arquivo);
            }
        }

        return $out;
    }

    /**
     * Onde o motor deixou o PDF da certidão, relativo a `storage/app` (começa em `rpa/`). O job
     * adota o arquivo e escreve o `arquivo_path` de verdade. `null` no ramo InfoSimples.
     */
    public function arquivoDoRpa(array $bloco): ?string
    {
        return $bloco['arquivo_rpa'] ?? null;
    }

    /**
     * Extrai o número de controle da Certidão do CNJ do PDF. O número de controle tem o formato
     * XXXX.XXXX.XXXX.XXXX (4 grupos de 4 dígitos hexadecimais em maiúsculas, separados por ponto).
     * É o mesmo padrão que {@see \App\Services\Consultas\CnjImprobidade\CnjCertidaoEmissor::codigoDoPdf}
     * extrai na emissão — replicado aqui para satisfazer {@see FonteCodigoNoPdf} (quem recebe o PDF
     * por fora consegue conferir sem depender de nós). O número pode ser validado em
     * https://www.cnj.jus.br/improbidade_adm/autenticar_certidao.php. Sem match → `null`, nunca um palpite.
     */
    public function codigoValidador(string $textoDoPdf): ?string
    {
        return preg_match('/\b([0-9A-Fa-f]{4}(?:\.[0-9A-Fa-f]{4}){3})\b/', $textoDoPdf, $m) === 1
            ? strtoupper($m[1])
            : null;
    }

    /**
     * Onde conferir a Certidão. O CNJ valida por FORMULÁRIO (`consultar_requerido.php` —
     * `cnj-improbidade.md`); não há deep link com o número na URL, então o endereço é o da página
     * de consulta e o `$codigo` é o que se digita lá.
     */
    public function urlValidador(string $codigo): string
    {
        return 'https://www.cnj.jus.br/improbidade_adm/consultar_requerido.php';
    }

    /**
     * Declaração comercial da fonte (playbook Fase 9 · `docs/plataforma/rpa/contrato-fonte-comercial.md`).
     * Vale para o ramo `cnj_improbidade`; a InfoSimples é fallback legado por toggle e antecede o
     * contrato tipado.
     *
     * Borda declarada por AUSÊNCIA: a `ImprobidadeFonte` NÃO implementa `FonteNaoIdempotente` —
     * reconsultar o CNJ é grátis na origem e o portal emite certidão nova a cada vez.
     *
     * `latencia*` fica `null` até o primeiro lote real (`CNJ_IMPROBIDADE_LATENCIA_P50_S` /
     * `_P95_S` preenchem sem deploy). Nunca estimativa: `null` é "não medido".
     */
    public function manifesto(): ManifestoFonte
    {
        return new ManifestoFonte(
            chave: $this->chave(),
            versao: 'v1',
            nomePublico: 'Certidão de Improbidade Administrativa e Inelegibilidade (CNJ)',
            orgao: 'Conselho Nacional de Justiça — CNJ',
            descricao: 'Consulta o Cadastro Nacional de Condenações Cíveis por Ato de Improbidade '
                .'Administrativa e Inelegibilidade por CPF ou CNPJ, e emite a Certidão oficial '
                .'(Negativa ou Positiva) direto do portal do CNJ.',
            jurisdicao: ['BR'],
            entradaDto: ImprobidadeConsultaV1::class,
            saidaDto: ImprobidadeResultadoV1::class,
            codigos: [
                new ManifestoCodigo(200, 'sucesso', 'veredito emitido (Negativa = nada consta; Positiva = constam N condenações)', estorna: false, retenta: false),
                new ManifestoCodigo(613, 'retry', 'reCAPTCHA não resolvido ou portal do CNJ instável', estorna: true, retenta: true),
                new ManifestoCodigo(606, 'fatal', 'alvo chegou sem CPF/CNPJ válido, ou o layout do portal mudou — defeito nosso, nunca acusa o participante', estorna: true, retenta: false),
            ],
            marcadores: [
                'certidão oficial: o PDF do CNJ (com número de validação) é gravado por nós e adotado pelo motor; nunca uma URL da origem',
                'sucesso degradado: se o veredito sai mas a emissão do PDF falha, a consulta é entregue sem estorno (certidao_codigo nulo)',
                'fallback: com CONSULTAS_IMPROBIDADE_FALLBACK on, falha técnica cai na InfoSimples (dados, sem certidão oficial), marcado provider_efetivo=infosimples',
            ],
            latenciaP50Segundos: config('consultas.providers.cnj_improbidade.latencia_p50_s'),
            latenciaP95Segundos: config('consultas.providers.cnj_improbidade.latencia_p95_s'),
            exemplo: 'tests/Fixtures/Consultas/improbidade-v1-exemplo.json',
        );
    }
}
