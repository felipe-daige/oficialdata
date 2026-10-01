<?php

namespace App\Services\Consultas\Providers;

use App\Services\Captcha\CapSolver;
use App\Services\Captcha\TwoCaptcha;
use App\Services\Consultas\Contracts\ConsultaProvider;
use App\Services\Consultas\Dto\RespostaProvider;
use App\Services\Consultas\PjeCertidoes\CeatLegadoDocumento;
use App\Support\Documento;
use App\Support\Egresso\Egresso;
use GuzzleHttp\Cookie\CookieJar;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

/**
 * CEAT pelo sistema LEGADO "feitosTrabalhistas" (JSF/PrimeFaces) — o que alcança o acervo FÍSICO nos
 * TRTs que ainda o mantêm. Medido em 2026-09-28 (`docs/plataforma/camada-consultas/ceat-trt-direta.md`),
 * por HTTP puro, sem navegador:
 *
 *   1) GET  aba1.emissao.htm                                    -> ViewState + action do form
 *   2) POST ajax  source=form:tipoPessoa   (F|J)                -> troca CPF por CNPJ
 *   3) POST ajax  source=form:inputCPF|inputCNPJ                 -> o servidor vincula o documento
 *   4) captcha: IMAGEM (`/seam/resource/captcha`, TRT3) ou reCAPTCHA ENTERPRISE caixa visível
 *      (`data-action`, TRT1 — CapSolver pela MESMA sessão residencial da consulta, senão reprova)
 *   5) POST form:botaoConsultar                                 -> PDF (`attachment`)
 *
 * Os dois TRTs rodam versões diferentes do mesmo sistema (PrimeFaces 4 e 7) — o fluxo é igual, o
 * que muda é o captcha, declarado por portal em `consultas.providers.ceat_legado.portais`.
 *
 * 🔴 **O acervo muda por TRT, e a certidão diz qual:** a do TRT1 é "EM MEIO FÍSICO (válido somente
 * se acompanhada da referente às em meio eletrônico)"; a do TRT3 pesquisa físico (SIAP1/SIAP2) E
 * PJe. O portal declara `acervo`, que vai no resultado.
 */
class CeatLegadoProvider implements ConsultaProvider
{
    private const UA = 'Mozilla/5.0 (X11; Linux x86_64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/140.0.0.0 Safari/537.36';

    private const CAMINHO = '/certidao/feitosTrabalhistas/aba1.emissao.htm';

    public function __construct(
        private ?TwoCaptcha $solverImagem = null,
        private ?CapSolver $capsolver = null,
    ) {}

    public function nome(): string
    {
        return 'ceat_legado';
    }

    /** @return array<int, array{base: string, captcha: string, acervo: string}> */
    /**
     * Portais LIGADOS. `ativos` tira um portal da rota sem apagar a configuração dele: fora daqui o
     * TRT não tem estratégia legada e a CEAT física volta à revenda. Sem a chave, valem todos.
     */
    public static function portais(): array
    {
        $portais = (array) config('consultas.providers.ceat_legado.portais', []);
        $ativos = config('consultas.providers.ceat_legado.ativos');

        if (! is_array($ativos)) {
            return $portais;
        }

        return array_intersect_key($portais, array_flip(array_map('intval', $ativos)));
    }

    public static function ponto(int $trt): string
    {
        return "trt{$trt}_ceat_legado";
    }

    public function consultar(string $slug, array $params): RespostaProvider
    {
        $documento = Documento::normalizar((string) ($params['documento'] ?? ''));
        $trt = (int) ($params['trt'] ?? 0);
        $portal = self::portais()[$trt] ?? null;

        if (! Documento::valido($documento) || ! is_array($portal)) {
            return $this->resposta('fatal', 'Pedido de CEAT sem CPF/CNPJ válido ou para um TRT sem sistema legado. Nada foi cobrado.', 0.0);
        }

        $pf = strlen($documento) === 11;
        $campo = $pf ? 'form:inputCPF' : 'form:inputCNPJ';
        $formatado = (string) Documento::formatar($documento);
        $base = rtrim((string) $portal['base'], '/');
        $pagina = $base.self::CAMINHO;
        $saida = Egresso::para(self::ponto($trt), 'ceatleg'.$trt.Str::random(8));
        $jar = new CookieJar;
        $http = fn (array $h = []) => $saida->aplicar(Http::timeout((int) config('consultas.providers.ceat_legado.timeout', 150))
            ->withOptions(['cookies' => $jar])
            ->withHeaders(['User-Agent' => self::UA, 'Accept-Language' => 'pt-BR,pt;q=0.9', 'Referer' => $pagina] + $h));

        // ── 1 · o formulário ─────────────────────────────────────────────────────────────────────
        $abertura = $this->chamar(fn () => $http()->get($pagina));
        $html = (string) $abertura?->body();

        if (! preg_match('/name="javax\.faces\.ViewState"[^>]*value="([^"]+)"/', $html, $vs)
            || ! preg_match('/<form id="form"[^>]*action="([^"]+)"/', $html, $ac)) {
            return $this->resposta('retry', "O TRT{$trt} não abriu o formulário da certidão.", 0.0);
        }

        $viewState = $vs[1];
        $action = $base.html_entity_decode($ac[1]);
        $ajax = fn (string $fonte, array $campos) => $this->chamar(fn () => $http(['Faces-Request' => 'partial/ajax', 'X-Requested-With' => 'XMLHttpRequest'])
            ->asForm()->post($action, [
                'javax.faces.partial.ajax' => 'true', 'javax.faces.source' => $fonte,
                'javax.faces.partial.execute' => $fonte, 'javax.faces.partial.render' => '@form',
                'javax.faces.behavior.event' => 'change', 'javax.faces.partial.event' => 'change',
                'form' => 'form', 'javax.faces.ViewState' => $viewState,
            ] + $campos));

        // ── 2–3 · tipo de pessoa e documento (o servidor guarda no estado da view) ───────────────
        $ajax('form:tipoPessoa', ['form:tipoPessoa' => $pf ? 'F' : 'J']);
        $vinculo = $ajax($campo, ['form:tipoPessoa' => $pf ? 'F' : 'J', $campo => $formatado]);
        $parcial = (string) $vinculo?->body();
        $nomeReceita = preg_match('/nomeReceitaC(?:PF|NPJ)"[^>]*value="([^"]*)"/', $parcial, $n) ? html_entity_decode($n[1]) : '';

        // ── 4 · o captcha ────────────────────────────────────────────────────────────────────────
        $campos = [
            'form' => 'form', 'form:tipoPessoa' => $pf ? 'F' : 'J', $campo => $formatado,
            'form:nomeConsulta' => '', 'form:botaoConsultar' => '', 'javax.faces.ViewState' => $viewState,
        ];
        $campos[$pf ? 'form:nomeReceitaCPF' : 'form:nomeReceitaCNPJ'] = $nomeReceita;

        $custo = 0.0;
        if ($portal['captcha'] === 'imagem') {
            $src = preg_match('#id="form:imagemCaptcha" src="([^"]+)"#', $parcial.$html, $m) ? html_entity_decode($m[1]) : null;
            $imagem = $src !== null ? $this->chamar(fn () => $http()->get($base.preg_replace('/;jsessionid=[^?]*/', '', $src))) : null;

            if ($imagem === null || ! $imagem->successful() || $imagem->body() === '') {
                return $this->resposta('retry', "O TRT{$trt} não entregou o código de confirmação.", 0.0);
            }

            $resposta = $this->solverImagem()->resolverImagem(base64_encode($imagem->body()), ['case' => false]);
            if ($resposta === null) {
                return $this->resposta('retry', 'Não foi possível resolver o código de confirmação do TRT.', 0.0);
            }

            $campos['form:verifyCaptcha_'] = strtolower($resposta);
            $custo = (float) config('consultas.providers.ceat_legado.custo_captcha_imagem', 0.015);
        } elseif ($portal['captcha'] === 'recaptcha_enterprise') {
            if (! preg_match('/data-sitekey="([^"]+)" data-action="([^"]+)"/', $html, $sk) || $saida->campos() === null) {
                return $this->resposta('retry', "O TRT{$trt} não publicou o captcha esperado.", 0.0);
            }

            $token = $this->capsolver()->resolverRecaptchaV2Enterprise($sk[1], $pagina, $sk[2], $saida->campos(), invisivel: false);
            if ($token === null || $token === '') {
                return $this->resposta('retry', 'O captcha do TRT não foi resolvido agora. Nada foi cobrado.', 0.0);
            }

            $campos['g-recaptcha-response'] = $token;
            $custo = (float) config('consultas.providers.ceat_legado.custo_captcha_recaptcha', 0.02);
        }

        // ── 5 · a emissão ────────────────────────────────────────────────────────────────────────
        $envio = $this->chamar(fn () => $http()->asForm()->post($action, $campos));

        if ($envio === null || ! str_contains((string) $envio->header('Content-Type'), 'pdf')) {
            $recado = preg_match_all('/ui-messages-[a-z]+-(?:summary|detail)">([^<]+)/', (string) $envio?->body(), $m) ? implode(' ', array_unique($m[1])) : '';
            Log::info('ceat-legado: sem PDF', ['trt' => $trt, 'http' => $envio?->status(), 'recado' => mb_substr($recado, 0, 200)]);

            return $this->resposta('retry', $recado !== '' ? "O TRT{$trt} recusou o pedido: {$recado}" : "O TRT{$trt} não emitiu a certidão agora.", $custo);
        }

        $pdf = $envio->body();
        $doc = CeatLegadoDocumento::dePdf($pdf);

        if (! $doc->ehCertidao()) {
            return $this->resposta('retry', "O TRT{$trt} devolveu um documento que não pôde ser lido.", $custo);
        }

        return $this->resposta('sucesso', null, $custo, [
            'veredito' => $doc->veredito(),
            'certidao_codigo' => $doc->codigo(),
            'certidao_numero' => $doc->numero(),
            'emissao_data' => $doc->emissao(),
            'data_validade' => $doc->validade(),
            'trt' => $doc->trt() ?? $trt,
            'acervo' => (string) $portal['acervo'],
            'documento_certidao' => $doc->documento(),
            'documento_consultado' => $documento,
            // Total = os achados PELO DOCUMENTO (o declarado, quando a certidão diz). Os da busca por
            // nome vão num grupo à parte, rotulado — possível homônimo, nunca somado ao risco do alvo.
            'total_declarado' => $doc->totalDeclarado() ?? count($doc->processosPeloDocumento()),
            'processos_por_nome' => count($doc->processosPeloNome()),
            'processos_por_vara' => array_values(array_filter([
                ['vara' => 'Encontrados pelo documento', 'processos' => $doc->processosPeloDocumento()],
                ['vara' => 'Encontrados só pelo nome (pode ser homônimo)', 'processos' => $doc->processosPeloNome()],
            ], fn (array $g) => $g['processos'] !== [])),
            'comprovante_bytes_base64' => base64_encode($pdf),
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

    private function solverImagem(): TwoCaptcha
    {
        return $this->solverImagem ??= app(TwoCaptcha::class);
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
