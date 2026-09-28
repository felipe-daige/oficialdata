<?php

namespace App\Services\Consultas\Providers;

use App\Services\Captcha\TwoCaptcha;
use App\Services\Consultas\Contracts\ConsultaProvider;
use App\Services\Consultas\Dto\RespostaProvider;
use App\Services\Consultas\PjeCertidoes\CeatTrt15Documento;
use App\Support\Documento;
use App\Support\Egresso\Egresso;
use GuzzleHttp\Cookie\CookieJar;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

/**
 * CEAT do TRT15 (interior de SP) no sistema próprio `ceat.trt15.jus.br` (JSF + RichFaces/Seam),
 * que pesquisa os acervos FÍSICO e ELETRÔNICO. Medido em 2026-09-28, por HTTP:
 *
 *   1) GET  /ceat/certidaoAction.seam                     -> sessão
 *   2) POST (A4J) doctoPesquisa                           -> o servidor vincula o documento
 *   3) GET  /ceat/seam/resource/captcha                   -> CONTA de somar em imagem ("13+18=")
 *   4) POST certidaoActionEmitir                          -> "Certidão gerada com o código …"
 *   5) POST certidaoActionImprimir                        -> PDF
 *
 * 🔴 **POST na URL LIMPA.** O `action` do form traz `;jsessionid=…`, mas o cookie da sessão vem com
 * um prefixo do balanceador (`a55dbd…~<id>`): postar no action devolve `302` para a raiz e a
 * sessão some em silêncio. 🔴 O captcha é uma CONTA: o OCR às vezes devolve o resultado, às vezes a
 * expressão — as duas formas são aceitas aqui. Barra o IPv4 da VPS: sai pelo residencial.
 */
class CeatTrt15Provider implements ConsultaProvider
{
    private const UA = 'Mozilla/5.0 (X11; Linux x86_64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/140.0.0.0 Safari/537.36';

    public const PONTO = 'trt15_ceat_fisico';

    public function __construct(private ?TwoCaptcha $solver = null) {}

    public function nome(): string
    {
        return 'ceat_trt15';
    }

    /** "13+18=" → "31"; um número puro passa como veio; o resto é null. */
    public static function respostaDaConta(?string $ocr): ?string
    {
        $ocr = trim((string) $ocr);

        if (preg_match('/^(\d+)\s*([+\-x*])\s*(\d+)/', $ocr, $m)) {
            return (string) match ($m[2]) {
                '+' => (int) $m[1] + (int) $m[3],
                '-' => (int) $m[1] - (int) $m[3],
                default => (int) $m[1] * (int) $m[3],
            };
        }

        return preg_match('/^\d{1,4}$/', $ocr) ? $ocr : null;
    }

    public function consultar(string $slug, array $params): RespostaProvider
    {
        $documento = Documento::normalizar((string) ($params['documento'] ?? ''));

        if (! Documento::valido($documento)) {
            return $this->resposta('fatal', 'Pedido de CEAT ao TRT15 sem CPF/CNPJ válido. Nada foi cobrado.', 0.0);
        }

        $base = rtrim((string) config('consultas.providers.ceat_trt15.base', 'https://ceat.trt15.jus.br'), '/');
        $pagina = $base.'/ceat/certidaoAction.seam';
        $formatado = (string) Documento::formatar($documento);
        $saida = Egresso::para(self::PONTO, 'ceat15'.Str::random(8));
        $jar = new CookieJar;
        $http = fn () => $saida->aplicar(Http::timeout((int) config('consultas.providers.ceat_trt15.timeout', 150))
            ->withOptions(['cookies' => $jar])
            ->withHeaders(['User-Agent' => self::UA, 'Accept-Language' => 'pt-BR,pt;q=0.9', 'Referer' => $pagina]));

        $html = (string) $this->chamar(fn () => $http()->get($pagina))?->body();

        if (! preg_match('/name="javax\.faces\.ViewState"[^>]*value="([^"]+)"/', $html, $vs)
            || ! preg_match('#<img src="(/ceat/seam/resource/captcha[^"]+)"#', $html, $cap)) {
            return $this->resposta('retry', 'O TRT15 não abriu o formulário da certidão.', 0.0);
        }

        $campos = [
            'certidaoActionForm' => 'certidaoActionForm',
            'certidaoActionForm:decTipoPesquisa:radiotipopesquisa' => 'D',
            'certidaoActionForm:j_id23:doctoPesquisa' => $formatado,
            'certidaoActionForm:j_id33:nomePesquisa' => '',
            'javax.faces.ViewState' => $vs[1],
        ];

        $this->chamar(fn () => $http()->asForm()->post($pagina, $campos + [
            'AJAXREQUEST' => '_viewRoot',
            'certidaoActionForm:j_id51:verifyCaptcha' => '',
            'certidaoActionForm:j_id23:tratadocto' => 'certidaoActionForm:j_id23:tratadocto',
            'ajaxSingle' => 'certidaoActionForm:j_id23:doctoPesquisa',
            'AJAX:EVENTS_COUNT' => '1',
        ]));

        $imagem = $this->chamar(fn () => $http()->get($base.preg_replace('/;jsessionid=[^?]*/', '', html_entity_decode($cap[1]))));
        $resposta = $imagem?->successful() ? self::respostaDaConta($this->solver()->resolverImagem(base64_encode($imagem->body()), ['case' => false])) : null;

        if ($resposta === null) {
            return $this->resposta('retry', 'Não foi possível resolver o código de confirmação do TRT15.', 0.0);
        }

        $custo = (float) config('consultas.providers.ceat_trt15.custo_captcha', 0.015);
        $gerada = (string) $this->chamar(fn () => $http()->asForm()->post($pagina, $campos + [
            'certidaoActionForm:j_id51:verifyCaptcha' => $resposta,
            'certidaoActionForm:certidaoActionEmitir' => 'Emitir Certidão',
        ]))?->body();

        if (! str_contains($gerada, 'certidaoActionImprimir') || ! preg_match('/name="javax\.faces\.ViewState"[^>]*value="([^"]+)"/', $gerada, $vs2)) {
            Log::info('ceat-trt15: certidão não gerada (captcha ou sessão)', ['amostra' => mb_substr(trim(strip_tags($gerada)), 0, 160)]);

            return $this->resposta('retry', 'O TRT15 não gerou a certidão desta vez. Nada foi cobrado.', $custo);
        }

        $pdf = $this->chamar(fn () => $http()->asForm()->post($pagina, [
            'certidaoActionForm' => 'certidaoActionForm',
            'certidaoActionForm:certidaoActionImprimir' => 'Imprimir Certidão',
            'javax.faces.ViewState' => $vs2[1],
        ]));

        if ($pdf === null || ! str_contains((string) $pdf->header('Content-Type'), 'pdf')) {
            return $this->resposta('retry', 'O TRT15 gerou a certidão, mas não a entregou agora.', $custo);
        }

        $doc = CeatTrt15Documento::dePdf($pdf->body());

        if (! $doc->ehCertidao()) {
            return $this->resposta('retry', 'O TRT15 devolveu um documento que não pôde ser lido.', $custo);
        }

        $validade = $doc->validade();

        return $this->resposta('sucesso', null, $custo, [
            'veredito' => $doc->veredito(),
            'certidao_codigo' => $doc->codigo(),
            'certidao_numero' => $doc->numero(),
            // A certidão imprime a validade (30 dias), não a data de emissão.
            'emissao_data' => $validade !== null ? \Carbon\CarbonImmutable::createFromFormat('d/m/Y', $validade)->subDays(30)->format('d/m/Y') : null,
            'data_validade' => $validade,
            'trt' => 15,
            'acervo' => 'fisico_eletronico',
            'documento_certidao' => $doc->documento(),
            'documento_consultado' => $documento,
            'processos_por_vara' => ($lista = $doc->processos()) !== [] ? [['vara' => '', 'processos' => $lista]] : [],
            'comprovante_bytes_base64' => base64_encode($pdf->body()),
        ]);
    }

    /** @param  callable(): Response  $chamada */
    private function chamar(callable $chamada): ?Response
    {
        for ($tentativa = 1; $tentativa <= 2; $tentativa++) {
            try {
                return $chamada();
            } catch (\Illuminate\Http\Client\ConnectionException) {
                continue;
            } catch (\Throwable) {
                return null;
            }
        }

        return null;
    }

    private function solver(): TwoCaptcha
    {
        return $this->solver ??= app(TwoCaptcha::class);
    }

    /** @param  array<string, mixed>  $dados */
    private function resposta(string $status, ?string $mensagem, float $price, array $dados = []): RespostaProvider
    {
        return new RespostaProvider(
            $status,
            $status === 'sucesso' ? 200 : 0,
            $dados !== [] ? ['data' => [$dados]] : ['errors' => $mensagem !== null ? [$mensagem] : [], 'data' => []],
            $mensagem,
            billable: false,
            price: $price,
            origemRespondeu: $status === 'sucesso' ? true : null,
        );
    }
}
