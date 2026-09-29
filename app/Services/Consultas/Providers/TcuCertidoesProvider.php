<?php

namespace App\Services\Consultas\Providers;

use App\Services\Consultas\Contracts\ConsultaProvider;
use App\Services\Consultas\Dto\RespostaProvider;
use App\Services\Consultas\Tcu\TcuCertidaoEmissor;
use Illuminate\Http\Client\Pool;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * TCU — API pública dos webservices de certidão, no lugar da revenda InfoSimples de
 * `certidao_tcu`, `tcu_cni_inidoneo`, `tcu_cni_inabilitado` e (desde 2026-09-29) `tcu_cnp` — e das
 * certidões de contas julgadas irregulares, que a revenda nem oferece.
 * Contrato medido AO VIVO em 2026-09-04, sem qualquer autenticação/chave:
 *
 *  - **Consolidada** (`tcu/consolidada-pj`): `GET
 *    certidoes-apf.apps.tcu.gov.br/api/rest/publico/certidoes/{cnpj}` — devolve `certidoes[]`,
 *    uma por base (TCU Inidôneos, CNIA/CNJ, CEIS, CNEP), cada uma com `situacao` em
 *    `NADA_CONSTA`/`CONSTAM_REGISTROS`. CNPJ only.
 *  - **CNI** (`tcu/cni`, diferenciado por `tipo_relacao`): `POST
 *    certidoes.apps.tcu.gov.br/api/publico/responsaveis-{inidoneos,inabilitados}`, corpo
 *    `{cnpj: "..."}` ou `{cpf: "..."}`. Devolve a LISTA de processos que batem com o documento
 *    (`[]` = nada consta).
 *
 * 🔴 **O endpoint de responsáveis NÃO valida corpo vazio/param errado**: `POST {}` devolve a lista
 * NACIONAL INTEIRA (milhares de registros), igual ao defeito já conhecido do Portal da
 * Transparência. Por isso o documento é validado (11/14 dígitos) ANTES de qualquer chamada — nunca
 * um POST sem filtro sai daqui.
 *
 * 🔴 **O DOCUMENTO OFICIAL sai do mesmo TCU, de graça** (2026-09-05). Sem ele o caminho nativo
 * entregava o veredito certo e um comprovante autorado por nós, enquanto a revenda entregava a
 * peça do órgão — quem paga certidão quer o código de controle conferível no portal do TCU. São
 * dois caminhos diferentes, um por família:
 *
 *  - **Consolidada:** MESMA URL do JSON, trocando só o header — `Accept: application/pdf` devolve
 *    o relatório "Consulta Consolidada de Pessoa Jurídica" (~15 KB, ~5,7 s). É uma segunda
 *    consulta às 4 bases, não um render do JSON — por isso sai em PARALELO com o JSON.
 *  - **CNI:** portal SEPARADO do endpoint de responsáveis, com captcha Altcha (prova de trabalho,
 *    resolvida em PHP puro — ver `Tcu\AltchaPow`) → `Tcu\TcuCertidaoEmissor`. Traz de brinde o
 *    `codigoControle` e a `dataValidade`, que o endpoint de responsáveis não tem.
 *
 * Nos dois casos a emissão é BEST-EFFORT: o veredito já está em mãos, então falhar ali devolve
 * `sucesso` sem PDF e o `ProcessarConsultaJob` cai no comprovante sintético (mesma degradação do
 * `CnjImprobidadeProvider`). Kill-switch sem deploy: `TCU_CERTIDOES_EMITIR_PDF=false`.
 *
 * Sem fallback: falha do caminho nativo vira `retry` billable:false. Origem gratuita — `billable`/
 * `price` são sempre falso/0.0 no sucesso (mesma razão do `PortalTransparenciaProvider`: são o
 * custo do PROVEDOR, e o TCU não fatura).
 */
class TcuCertidoesProvider implements ConsultaProvider
{
    public function __construct(private TcuCertidaoEmissor $emissor = new TcuCertidaoEmissor) {}

    public function nome(): string
    {
        return 'tcu_certidoes';
    }

    public function consultar(string $slug, array $params): RespostaProvider
    {
        return match ($slug) {
            'tcu/consolidada-pj' => $this->consultarConsolidada($params),
            'tcu/cni' => $this->consultarCni($params),
            'tcu/cnp' => $this->consultarPelaEmissao(TcuCertidaoEmissor::PROCESSOS, $params),
            'tcu/contas-irregulares' => $this->consultarPelaEmissao(TcuCertidaoEmissor::CONTAS_IRREGULARES, $params),
            'tcu/contas-irregulares-eleitoral' => $this->consultarPelaEmissao(TcuCertidaoEmissor::CONTAS_IRREGULARES_ELEITORAL, $params, soCpf: true),
            default => $this->retry("slug fora do mapa do TCU: {$slug}"),
        };
    }

    private function consultarConsolidada(array $params): RespostaProvider
    {
        $doc = preg_replace('/\D/', '', (string) ($params['cnpj'] ?? ''));

        if (strlen($doc) !== 14) {
            return $this->docInvalido();
        }

        $base = rtrim((string) config('consultas.providers.tcu_certidoes.base_url_certidoes'), '/');
        $timeout = (int) config('consultas.providers.tcu_certidoes.timeout', 30);
        $url = "{$base}/{$doc}";

        // JSON e PDF saem JUNTOS (2026-09-28). A origem gasta ~5,7 s em CADA um e só às vezes
        // serve o segundo do cache (0,1 s) — em série a consulta oscilava entre 5,8 e 11,4 s; em
        // paralelo fica no tempo de um. O custo é pedir o PDF à toa quando o JSON falha, e a
        // origem é gratuita.
        $emitir = (bool) config('consultas.providers.tcu_certidoes.emitir_certidao', true);

        try {
            $respostas = Http::pool(fn (Pool $pool) => array_filter([
                $pool->as('json')->timeout($timeout)->acceptJson()->get($url),
                $emitir ? $pool->as('pdf')->timeout($timeout)
                    ->withHeaders(['Accept' => 'application/pdf,application/json'])
                    ->get($url) : null,
            ]));
        } catch (\Throwable $e) {
            return $this->retry('exceção: '.$e->getMessage());
        }

        $resp = $respostas['json'] ?? null;
        if (! $resp instanceof Response) {
            return $this->retry('exceção: '.($resp instanceof \Throwable ? $resp->getMessage() : 'sem resposta'));
        }

        if (! $resp->successful()) {
            return $this->retry('HTTP '.$resp->status());
        }

        $body = $resp->json();
        if (! is_array($body) || ! is_array($body['certidoes'] ?? null)) {
            return $this->retry('corpo sem "certidoes"');
        }

        $certidoes = array_map(fn (array $c) => [
            'emissor' => $c['emissor'] ?? null,
            'descricao' => $c['descricao'] ?? null,
            // `situacao` chega `NADA_CONSTA`/`CONSTAM_REGISTROS` (snake caixa-alta); trocar `_` por
            // espaço basta para o BasesConsultadas::estadoDaBase() (que já dobra ASCII+minúsculo)
            // reconhecer "nada consta"/"consta" sem precisar de tabela de tradução.
            'resultado_consulta' => is_string($c['situacao'] ?? null) ? str_replace('_', ' ', $c['situacao']) : null,
            'observacao' => $c['observacao'] ?? null,
            'certidao_orgao_original_url' => $c['linkConsultaManual'] ?? null,
        ], $body['certidoes']);

        $data0 = [
            'certidoes' => $certidoes,
            // O relatório do próprio TCU, quando ele sai. Vira `comprovante_bytes_base64` na
            // fonte; ausente, o comprovante sintético cobre.
            'certidao_pdf_base64' => $emitir ? $this->pdfConsolidada($respostas['pdf'] ?? null) : null,
            // A origem não tem código de controle na consolidada (só nas certidões do CNI), mas
            // carimba a hora da geração — é o que o cartão do resultado tem para datar a peça.
            'data_emissao' => $this->dataDaGeracao($body['dataHoraGeracaoInMillis'] ?? null),
        ];

        return new RespostaProvider(
            'sucesso', 200, ['data' => [$data0]], null,
            billable: false, price: 0.0,
            paginas: [$this->procedencia($url, 'GET', ['cnpj' => $doc], $resp)],
        );
    }

    /**
     * O PDF oficial da consolidada — MESMA URL do JSON, só com `Accept: application/pdf`, pedido em
     * paralelo com ele por {@see consultarConsolidada()}.
     *
     * Best-effort de propósito: é uma segunda passada nas 4 bases, e o veredito já foi decidido pelo
     * JSON. Falhar aqui (resposta ruim ou exceção devolvida pelo pool) não pode derrubar consulta
     * entregue.
     */
    private function pdfConsolidada(mixed $resp): ?string
    {
        if (! $resp instanceof Response) {
            Log::warning('tcu: PDF da consolidada inalcançável', [
                'erro' => $resp instanceof \Throwable ? $resp->getMessage() : 'sem resposta',
            ]);

            return null;
        }

        $corpo = $resp->body();

        if (! $resp->successful() || ! str_starts_with($corpo, '%PDF')) {
            Log::warning('tcu: consolidada não devolveu PDF', [
                'http' => $resp->status(),
                'bytes' => strlen($corpo),
            ]);

            return null;
        }

        return base64_encode($corpo);
    }

    /** `dataHoraGeracaoInMillis` da origem em data ISO; qualquer outra coisa vira `null`. */
    private function dataDaGeracao(mixed $millis): ?string
    {
        return is_numeric($millis) && (int) $millis > 0
            ? date('Y-m-d', (int) ((int) $millis / 1000))
            : null;
    }

    private function consultarCni(array $params): RespostaProvider
    {
        $tipoRelacao = (int) ($params['tipo_relacao'] ?? 0);
        if (! in_array($tipoRelacao, [1, 2], true)) {
            return $this->retry("tipo_relacao inválido: {$params['tipo_relacao']}");
        }

        $cnpj = preg_replace('/\D/', '', (string) ($params['cnpj'] ?? ''));
        $cpf = preg_replace('/\D/', '', (string) ($params['cpf'] ?? ''));

        if (strlen($cnpj) === 14) {
            $chave = 'cnpj';
            $doc = $cnpj;
        } elseif (strlen($cpf) === 11) {
            $chave = 'cpf';
            $doc = $cpf;
        } else {
            return $this->docInvalido();
        }

        $base = rtrim((string) config('consultas.providers.tcu_certidoes.base_url_cni'), '/');
        $caminho = $tipoRelacao === 1 ? 'responsaveis-inidoneos' : 'responsaveis-inabilitados';
        $url = "{$base}/{$caminho}";
        $timeout = (int) config('consultas.providers.tcu_certidoes.timeout', 30);

        try {
            $resp = Http::timeout($timeout)->acceptJson()->asJson()->post($url, [$chave => $doc]);
        } catch (\Throwable $e) {
            return $this->retry('exceção: '.$e->getMessage());
        }

        if (! $resp->successful()) {
            return $this->retry('HTTP '.$resp->status());
        }

        $itens = $resp->json();
        if (! is_array($itens) || ! array_is_list($itens)) {
            return $this->retry('corpo não é uma lista JSON');
        }

        $processos = array_map(fn (array $i) => [
            'processo' => $i['numeroProcessoFormatado'] ?? null,
            'acordao' => $i['numeroAcordaoFormatado'] ?? null,
            // Mapeamento assumido (não confirmado num contrato oficial de campos, só por
            // semântica): "entrada no cadastro" = data do trânsito em julgado (quando a sanção
            // vira definitiva e a pessoa/empresa passa a constar); "saída do cadastro" = fim do
            // prazo de sanção. Revisar se algum dia houver um shape de referência da InfoSimples
            // para comparar campo a campo.
            'entrada_cadastro' => $this->dataBrParaIso($i['dataTransitoEmJulgado'] ?? null),
            'saida_cadastro' => $this->dataBrParaIso($i['dataFinalSancao'] ?? null),
        ], $itens);

        // Certidão OFICIAL do TCU. Roda DEPOIS do veredito, e nunca o desmente: se a emissão cair,
        // a consulta sai entregue e sem PDF (o job monta o comprovante sintético).
        $certidao = config('consultas.providers.tcu_certidoes.emitir_certidao', true)
            ? $this->emissor->emitir($tipoRelacao, $chave, $doc, $base, $timeout)
            : ['codigo' => null, 'emissao' => null, 'validade' => null, 'pdf_base64' => null];

        $data0 = [
            'conseguiu_emitir_certidao_negativa' => $itens === [],
            'nome' => $itens[0]['nome'] ?? null,
            'normalizado_cpf_cnpj' => $doc,
            'processos' => $processos,
            // Códigos e datas REAIS da certidão — o endpoint de responsáveis não os tem, então
            // sem a emissão o cartão do resultado ficava com "código" e "validade" vazios.
            'codigo_controle' => $certidao['codigo'],
            'data_emissao' => $certidao['emissao'],
            'data_validade' => $certidao['validade'],
            'certidao_pdf_base64' => $certidao['pdf_base64'],
        ];

        return new RespostaProvider(
            'sucesso', 200, ['data' => [$data0]], null,
            billable: false, price: 0.0,
            paginas: [$this->procedencia($url, 'POST', [$chave => $doc], $resp)],
        );
    }

    /**
     * Certidões que só existem pela EMISSÃO — processos (`tcu_cnp`) e contas julgadas irregulares
     * (`tcu_contas_irregulares`, e a de fins eleitorais, só CPF): não há consulta prévia que decida
     * o veredito, como a lista de responsáveis do CNI. Então, ao contrário dele, emissão que falha
     * aqui é `retry` sem cobrança — nunca `sucesso` sem certidão.
     *
     * Contas irregulares medidas ao vivo em 2026-09-29 (R$ 0, 8–12 s): `NEGATIVA` no nosso CNPJ e
     * CPF (inclusive a eleitoral) e `POSITIVA` na SISTAL, que está na lista pública do TCU.
     *
     * Medido ao vivo em 2026-09-29 (R$ 0, 7,5–9,7 s, quase tudo a prova de trabalho do Altcha):
     * `NEGATIVA` no nosso CNPJ e CPF; `POSITIVA_COM_EFEITO_NEGATIVA` na Petrobras ("consta como
     * responsável ou interessado em processos … nos quais não constam pendências", 965 processos,
     * PDF de 12 páginas com a lista — só os 100 primeiros).
     */
    private function consultarPelaEmissao(int $familia, array $params, bool $soCpf = false): RespostaProvider
    {
        $cnpj = preg_replace('/\D/', '', (string) ($params['cnpj'] ?? ''));
        $cpf = preg_replace('/\D/', '', (string) ($params['cpf'] ?? ''));

        if (strlen($cnpj) === 14 && ! $soCpf) {
            [$chave, $doc] = ['cnpj', $cnpj];
        } elseif (strlen($cpf) === 11) {
            [$chave, $doc] = ['cpf', $cpf];
        } else {
            return $this->docInvalido();
        }

        $base = rtrim((string) config('consultas.providers.tcu_certidoes.base_url_cni'), '/');
        $timeout = (int) config('consultas.providers.tcu_certidoes.timeout', 30);

        $certidao = $this->emissor->emitir($familia, $chave, $doc, $base, $timeout);

        if ($certidao['codigo'] === null || $certidao['modelo'] === null) {
            return $this->retry("emissão da certidão (família {$familia}): ".($certidao['erro'] ?? 'sem modelo'));
        }

        // Positiva mostra OS PROCESSOS (pedido do lote 795): a certidão só os traz no PDF. Só as
        // contas irregulares têm lista pública filtrável; processos (CNP) não tem.
        $processos = $certidao['modelo'] !== 'NEGATIVA' && isset(self::LISTA_RESPONSAVEIS[$familia])
            ? $this->processosDaLista($familia, $chave, $doc, $base, $timeout)
            : null;

        return new RespostaProvider(
            'sucesso', 200, ['data' => [[
                'processos' => $processos,
                'modelo_certidao' => $certidao['modelo'],
                'conseguiu_emitir_certidao_negativa' => $certidao['modelo'] === 'NEGATIVA',
                'nome' => $certidao['nome'] ?? null,
                'normalizado_cpf_cnpj' => $doc,
                'codigo_controle' => $certidao['codigo'],
                'data_emissao' => $certidao['emissao'],
                'data_validade' => $certidao['validade'],
                'certidao_pdf_base64' => $certidao['pdf_base64'],
            ]]], null,
            billable: false, price: 0.0,
        );
    }

    /** Família de certidão → lista pública de responsáveis que a sustenta (filtrável por documento). */
    private const LISTA_RESPONSAVEIS = [
        TcuCertidaoEmissor::CONTAS_IRREGULARES => 'responsaveis-contas-irregulares-com-paginacao',
        TcuCertidaoEmissor::CONTAS_IRREGULARES_ELEITORAL => 'responsaveis-fins-eleitorais-com-paginacao',
    ];

    /**
     * Os processos por trás de uma certidão positiva, lidos da lista pública do TCU filtrada pelo
     * documento (`{cnpj|cpf}` em dígitos — medido em 2026-09-29: SISTAL = 1, alvo limpo = 0). A
     * eleitoral exige `anoEleicao`, que o próprio portal publica em `/eleicoes/ultimoAno`.
     *
     * 🔴 Sem filtro a origem devolve a lista NACIONAL (47.886 registros): por isso todo item cujo
     * `numeroRegistro` não é o documento do alvo é DESCARTADO — filtro ignorado nunca vira
     * "processos do cliente". Best-effort: falhar devolve `null` e o veredito (que veio da
     * emissão) não muda.
     *
     * @return list<array<string, ?string>>|null
     */
    private function processosDaLista(int $familia, string $chave, string $doc, string $base, int $timeout): ?array
    {
        try {
            $query = ['paginaAtual' => 1, 'tamanhoPagina' => 100];

            if ($familia === TcuCertidaoEmissor::CONTAS_IRREGULARES_ELEITORAL) {
                $ano = Http::timeout($timeout)->acceptJson()->get("{$base}/eleicoes/ultimoAno")->json('ano');
                if (! is_numeric($ano)) {
                    return null;
                }
                $query['anoEleicao'] = (int) $ano;
            }

            $resp = Http::timeout($timeout)->acceptJson()->asJson()
                ->post("{$base}/".self::LISTA_RESPONSAVEIS[$familia].'?'.http_build_query($query), [$chave => $doc]);
        } catch (\Throwable $e) {
            Log::warning('tcu: lista de responsáveis inalcançável', ['erro' => $e->getMessage()]);

            return null;
        }

        $elementos = $resp->successful() ? $resp->json('elementos') : null;
        if (! is_array($elementos)) {
            Log::warning('tcu: lista de responsáveis sem elementos', ['http' => $resp->status()]);

            return null;
        }

        $doAlvo = array_filter($elementos, fn ($i) => is_array($i)
            && preg_replace('/\D/', '', (string) ($i['numeroRegistro'] ?? '')) === $doc);

        return array_values(array_map(fn (array $i) => array_filter([
            'processo' => $i['numeroProcessoFormatado'] ?? null,
            'acordao' => $i['numeroAcordaoFormatado'] ?? null,
            'data_transito_julgado' => $i['dataTransitoEmJulgado'] ?? null,
            'efeito_eleitoral_ate' => $i['dataFinalFinsEleitorais'] ?? null,
            'municipio' => $i['municipio'] ?? null,
            'uf' => $i['uf'] ?? null,
        ], fn ($v) => $v !== null), $doAlvo));
    }

    private function dataBrParaIso(?string $data): ?string
    {
        if (! is_string($data) || ! preg_match('#^(\d{2})/(\d{2})/(\d{4})$#', $data, $m)) {
            return null;
        }

        return "{$m[3]}-{$m[2]}-{$m[1]}";
    }

    /** @param  array<string,mixed>  $params */
    private function procedencia(string $url, string $metodo, array $params, Response $resp): array
    {
        $corpo = $resp->body();

        return [
            'titulo' => 'TCU — '.$url,
            'url' => $url,
            'metodo' => $metodo,
            'params' => $params,
            'http' => $resp->status(),
            'bytes' => strlen($corpo),
            'sha256' => hash('sha256', $corpo),
            'formato' => 'json',
            'corpo' => $corpo,
        ];
    }

    private function docInvalido(): RespostaProvider
    {
        return new RespostaProvider(
            'fatal', 422, ['_faltando' => 'documento'],
            'A consulta ao TCU não foi feita: o alvo veio sem CPF/CNPJ válido para esta fonte. O valor volta ao seu saldo.',
            billable: false, price: 0.0,
        );
    }

    private function retry(string $motivo): RespostaProvider
    {
        return new RespostaProvider('retry', 0, ['_motivo' => $motivo],
            'A consulta ao TCU está temporariamente indisponível. O valor não foi cobrado.',
            billable: false, price: 0.0);
    }
}
