<?php

namespace App\Services\Consultas\Providers;

use App\Services\Captcha\CapSolver;
use App\Services\Consultas\Contracts\ConsultaProvider;
use App\Services\Consultas\Dto\RespostaProvider;
use App\Services\Consultas\PjeCertidoes\CeatTrt21Documento;
use App\Support\Documento;
use App\Support\Egresso\Egresso;
use GuzzleHttp\Cookie\CookieJar;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

/**
 * CEAT do TRT21 (RN) no sistema próprio `apps.trt21.jus.br/certidao-web` — físico (SAP1/SAP2) + PJe.
 * Medido em 2026-09-28:
 *
 *   - o host inteiro está atrás do **AWS WAF com captcha** (`405` "Human Verification"). O cookie
 *     `aws-waf-token` sai do CapSolver (`AntiAwsWafTask`) pela MESMA sessão residencial da consulta;
 *     ~1 em 2 tokens não abre (o nó de saída muda de região) — por isso até 3 voltas;
 *   - o app (AngularJS) tem reCAPTCHA v3 no código, mas DESLIGADO (`service/config/captcha` →
 *     `captchaEnabled: false`), e a emissão é um GET só:
 *     `service/certidao/portipo/{CPF|CNPJ}?documento=…&tipoNome=R` → PDF.
 */
class CeatTrt21Provider implements ConsultaProvider
{
    private const UA = 'Mozilla/5.0 (X11; Linux x86_64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/140.0.0.0 Safari/537.36';

    public const PONTO = 'trt21_ceat';

    public function __construct(private ?CapSolver $capsolver = null) {}

    public function nome(): string
    {
        return 'ceat_trt21';
    }

    public function consultar(string $slug, array $params): RespostaProvider
    {
        $documento = Documento::normalizar((string) ($params['documento'] ?? ''));

        if (! Documento::valido($documento)) {
            return $this->resposta('fatal', 'Pedido de CEAT ao TRT21 sem CPF/CNPJ válido. Nada foi cobrado.', 0.0);
        }

        $base = rtrim((string) config('consultas.providers.ceat_trt21.base', 'https://apps.trt21.jus.br/certidao-web'), '/').'/';
        $custo = 0.0;

        for ($volta = 1; $volta <= 3; $volta++) {
            $saida = Egresso::para(self::PONTO, 'ceat21'.Str::random(8));
            $campos = $saida->campos();

            if ($saida->recusa() || $campos === null) {
                return $this->resposta('retry', 'A saída residencial do TRT21 está desligada. Nada foi cobrado.', 0.0);
            }

            $token = $this->capsolver()->resolverAwsWaf($base, $campos);
            $custo += (float) config('consultas.providers.ceat_trt21.custo_waf', 0.012);

            if ($token === null || $token === '') {
                continue;
            }

            $resposta = $this->chamar(fn () => $saida->aplicar(Http::timeout((int) config('consultas.providers.ceat_trt21.timeout', 150))
                ->withOptions(['cookies' => CookieJar::fromArray(['aws-waf-token' => $token], (string) parse_url($base, PHP_URL_HOST))])
                ->withHeaders(['User-Agent' => self::UA, 'Accept-Language' => 'pt-BR,pt;q=0.9', 'Referer' => $base]))
                ->get($base.'service/certidao/portipo/'.(strlen($documento) === 11 ? 'CPF' : 'CNPJ'), [
                    'documento' => $documento, 'arquivados' => '', 'g-recaptcha-response' => '',
                    'dataInicial' => '', 'dataFinal' => '', 'tipoNome' => 'R',
                ]));

            if ($resposta === null || in_array($resposta->status(), [202, 405], true)) {
                continue; // token não abriu — outro nó, outro token
            }

            if (! str_contains((string) $resposta->header('Content-Type'), 'pdf')) {
                Log::info('ceat-trt21: resposta sem PDF', ['http' => $resposta->status(), 'amostra' => mb_substr(strip_tags($resposta->body()), 0, 200)]);

                return $this->resposta('retry', 'O TRT21 não emitiu a certidão agora.', $custo);
            }

            $doc = CeatTrt21Documento::dePdf($resposta->body());

            if (! $doc->ehCertidao()) {
                return $this->resposta('retry', 'O TRT21 devolveu um documento que não pôde ser lido.', $custo);
            }

            return $this->resposta('sucesso', null, $custo, [
                'veredito' => $doc->veredito(),
                'certidao_codigo' => $doc->codigo(),
                'certidao_numero' => $doc->numero(),
                'emissao_data' => $doc->emissao(),
                'data_validade' => $doc->validade(),
                'trt' => 21,
                'acervo' => 'fisico_eletronico',
                'documento_certidao' => $doc->documento(),
                'documento_consultado' => $documento,
                'total_declarado' => $doc->totalDeclarado(),
                'processos_por_vara' => ($lista = $doc->processos()) !== [] ? [['vara' => '', 'processos' => $lista]] : [],
                'comprovante_bytes_base64' => base64_encode($resposta->body()),
            ]);
        }

        return $this->resposta('retry', 'O TRT21 não liberou a verificação anti-robô agora. Nada foi cobrado.', $custo);
    }

    /** @param  callable(): Response  $chamada */
    private function chamar(callable $chamada): ?Response
    {
        try {
            return $chamada();
        } catch (\Throwable) {
            return null;
        }
    }

    private function capsolver(): CapSolver
    {
        return $this->capsolver ??= app(CapSolver::class);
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
