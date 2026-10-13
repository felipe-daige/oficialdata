<?php

namespace App\Services\Consultas\Providers;

use App\Services\Captcha\RecaptchaV2Cascata;
use App\Services\Consultas\CnjImprobidade\CnjCertidaoEmissor;
use App\Services\Consultas\CnjImprobidade\CnjImprobidadeSessao;
use App\Services\Consultas\CnjImprobidade\CnjResultadoParser;
use App\Services\Consultas\Contracts\ConsultaProvider;
use App\Services\Consultas\Dto\ImprobidadeClasse;
use App\Services\Consultas\Dto\ImprobidadeResultadoV1;
use App\Services\Consultas\Dto\RespostaProvider;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Log;

/**
 * CNJ — Cadastro de Improbidade Administrativa e Inelegibilidade, direto de
 * `www.cnj.jus.br/improbidade_adm/consultar_requerido.php`, no lugar da revenda InfoSimples.
 *
 * ## Caminho (medido — Fase 0, `docs/provedores/cnj/cnj-improbidade.md` §T8)
 *
 * HTTP puro + jar de cookies (molde `EprocProvider`) + solver reCAPTCHA v2 (2Captcha). O portal é
 * PHP legado com sajax: cada `?rs=<func>&rsargs[]=...` devolve `+:var res = <valor>; res;`, e o
 * corpo vem em ISO-8859-1 — convertido para UTF-8 ANTES de entregar a `desembrulhar()`/`analisar()`,
 * que assumem UTF-8.
 *
 *  1. `CnjImprobidadeSessao::abrir()` — GET da landing, guarda o jar.
 *  2. `RecaptchaV2Cascata::resolver()` — token do reCAPTCHA v2 checkbox, 2Captcha com teto curto
 *     e CapSolver cortando a cauda (a fila humana do 2Captcha já prendeu o worker por 77 s).
 *  3. `?rs=verificarCamposPesquisa` — a origem valida o token; corpo desembrulhado ≠ `ok` (objeto
 *     de erro, `msgmErro`) → caminho nativo indisponível.
 *  4. `?rs=pesquisarRequeridoGetTabela` — a relação; `CnjResultadoParser::analisar()` classifica.
 *     INDETERMINADO (origem respondeu fora do envelope / objeto de erro) → indisponível.
 *  5. Veredito NEGATIVA/POSITIVA → `CnjCertidaoEmissor::emitir()` arquiva a Certidão OFICIAL.
 *     🔴 Falha SÓ na emissão = SUCESSO degradado (veredito entregue, `certidao_codigo` null, sem
 *     estorno) — nunca `fatal`.
 *
 * A saída imita o `data[0]` da InfoSimples (`ImprobidadeResultadoV1::paraProvider()`), então a
 * `ImprobidadeFonte` reidrata sem mudar. Diferencial frente à revenda: a certidão com fé pública.
 *
 * ## Classificação de falha
 *
 *  - Documento inválido (len != 11 e != 14) → `fatal` billable:false: defeito NOSSO (o alvo chegou
 *    sem CPF/CNPJ), que estorna. NUNCA `erro_participante` — essa é a única classe que não devolve o valor.
 *  - Landing fora do ar, token recusado, INDETERMINADO → `indisponivelOuFallback()`: compõe a
 *    revenda InfoSimples quando `consultas.improbidade_fallback_infosimples` (default `true`), senão
 *    `retry` billable:false. Nunca vira veredito.
 *
 * Recon e contrato: `docs/provedores/cnj/cnj-improbidade.md`.
 */
class CnjImprobidadeProvider implements ConsultaProvider
{
    public function __construct(
        private CnjImprobidadeSessao $sessao = new CnjImprobidadeSessao,
        private CnjResultadoParser $parser = new CnjResultadoParser,
        private ?RecaptchaV2Cascata $solver = null,
        private ?CnjCertidaoEmissor $emissor = null,
        private ?InfoSimplesProvider $fallback = null,
    ) {}

    public function nome(): string
    {
        return 'cnj_improbidade';
    }

    /**
     * @param  array{documento?:string, cnpj?:string, cpf?:string}  $params
     */
    public function consultar(string $slug, array $params): RespostaProvider
    {
        $doc = preg_replace('/\D/', '', (string) ($params['documento'] ?? $params['cnpj'] ?? $params['cpf'] ?? ''));

        if (strlen($doc) !== 11 && strlen($doc) !== 14) {
            return new RespostaProvider('fatal', 422, ['_faltando' => 'documento'],
                'A consulta de improbidade não foi feita: o alvo veio sem CPF/CNPJ válido. O valor volta ao seu saldo.',
                billable: false, price: 0.0);
        }

        $tipoPessoa = strlen($doc) === 14 ? 'J' : 'F';

        $cfg = config('consultas.providers.cnj_improbidade');
        $pageUrl = rtrim((string) $cfg['base_url'], '/').'/consultar_requerido.php';

        try {
            $sessao = $this->sessao->abrir();
        } catch (\Throwable $e) {
            return $this->indisponivelOuFallback($slug, $params, 'landing do CNJ fora do ar: '.$e->getMessage());
        }

        $token = $this->solver()->resolver((string) $cfg['recaptcha_sitekey'], $pageUrl);

        if ($token === null) {
            return $this->indisponivelOuFallback($slug, $params, 'reCAPTCHA v2 não resolvido');
        }

        try {
            $cliente = $this->sessao->cliente($sessao['jar'])->withHeaders(['X-Requested-With' => 'XMLHttpRequest']);

            $rVerif = $cliente->get($pageUrl, [
                'rs' => 'verificarCamposPesquisa',
                'rsargs' => ['', '', '', $doc, '', $tipoPessoa, $token],
            ]);
        } catch (\Throwable $e) {
            return $this->indisponivelOuFallback($slug, $params, 'verificarCamposPesquisa falhou: '.$e->getMessage());
        }

        $ok = $this->sessao->desembrulhar(mb_convert_encoding($rVerif->body(), 'UTF-8', 'ISO-8859-1'));

        if (trim($ok) !== 'ok') {
            return $this->indisponivelOuFallback($slug, $params, 'token recusado pela origem: '.mb_substr(trim($ok), 0, 120));
        }

        try {
            $rTab = $cliente->get($pageUrl, [
                'rs' => 'pesquisarRequeridoGetTabela',
                'rsargs' => ['', '', '', $doc, '', $tipoPessoa, 'I', '0', 'POSICAO_INICIAL_PAGINACAO_PHP0', 'QUANTIDADE_REGISTROS_PAGINACAO15'],
            ]);
        } catch (\Throwable $e) {
            return $this->indisponivelOuFallback($slug, $params, 'pesquisarRequeridoGetTabela falhou: '.$e->getMessage());
        }

        // 🔴 ISO-8859-1 → UTF-8 ANTES do parser (o `CnjResultadoParser` assume UTF-8).
        $veredito = $this->parser->analisar(mb_convert_encoding($rTab->body(), 'UTF-8', 'ISO-8859-1'));

        if ($veredito['classe'] === ImprobidadeClasse::INDETERMINADO) {
            return $this->indisponivelOuFallback($slug, $params, $veredito['mensagem']);
        }

        // Certidão OFICIAL. Falha aqui = SUCESSO degradado (veredito já entregue, sem estorno).
        $cert = ['codigo' => null, 'arquivo' => null, 'erro' => 'não solicitada'];

        if (in_array($veredito['classe'], [ImprobidadeClasse::NEGATIVA, ImprobidadeClasse::POSITIVA], true)) {
            $cert = $this->emissor()->emitir($sessao['jar'], $doc, $tipoPessoa, $veredito['classe']);

            if ($cert['erro'] !== null) {
                Log::warning('cnj improbidade: veredito ok, certidão não emitida', ['motivo' => $cert['erro']]);
            }
        }

        $dto = ImprobidadeResultadoV1::de(
            classe: $veredito['classe'],
            totalRegistros: $veredito['total'],
            registros: $veredito['registros'],
            certidaoClasse: $cert['codigo'] !== null ? $veredito['classe'] : null,
            certidaoCodigo: $cert['codigo'],
            emissaoData: $cert['codigo'] !== null ? Carbon::now()->format('Y-m-d') : null,
            mensagem: $veredito['mensagem'],
            arquivoComprovante: $cert['arquivo'],
            providerEfetivo: 'cnj',
        );

        return new RespostaProvider(
            'sucesso', 200, ['data' => [$dto->paraProvider()]], null,
            billable: true,
            price: (float) config('consultas.providers.cnj_improbidade.custo_captcha', 0.015),
        );
    }

    /**
     * Caminho nativo falhou: compõe a revenda InfoSimples quando ligada, senão `retry` sem cobrar.
     *
     * @param  array<string,mixed>  $params
     */
    private function indisponivelOuFallback(string $slug, array $params, string $motivo): RespostaProvider
    {
        Log::warning('cnj improbidade: caminho nativo falhou', ['motivo' => $motivo]);

        if (config('consultas.improbidade_fallback_infosimples', true)) {
            $r = $this->fallback()->consultar($slug, $params);
            $raw = $r->raw;

            if (isset($raw['data'][0]) && is_array($raw['data'][0])) {
                $raw['data'][0]['_provider_efetivo'] = 'infosimples';
                $raw['data'][0]['_certidao_oficial'] = false;
            }

            return new RespostaProvider($r->status, $r->httpCode, $raw, $r->mensagem, billable: $r->billable, price: $r->price);
        }

        return new RespostaProvider('retry', 0, ['_motivo' => $motivo],
            'A consulta de improbidade no CNJ está temporariamente indisponível. O valor não foi cobrado.',
            billable: false, price: 0.0);
    }

    private function solver(): RecaptchaV2Cascata
    {
        return $this->solver ??= app(RecaptchaV2Cascata::class);
    }

    private function emissor(): CnjCertidaoEmissor
    {
        return $this->emissor ??= new CnjCertidaoEmissor($this->sessao);
    }

    private function fallback(): InfoSimplesProvider
    {
        return $this->fallback ??= app(InfoSimplesProvider::class);
    }
}
