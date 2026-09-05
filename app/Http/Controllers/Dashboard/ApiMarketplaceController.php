<?php

namespace App\Http\Controllers\Dashboard;

use App\Http\Controllers\Concerns\RespondeAjax;
use App\Http\Controllers\Controller;
use App\Services\Api\CatalogoApisProprias;
use App\Services\Entitlements\EntitlementService;
use App\Support\AccountContext;
use App\Support\AcessoApi;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/**
 * Marketplace das APIs próprias, na área logada (`/app/apis`).
 *
 * 🔴 **A porta existe; a consulta ainda não.** Desde 2026-08-21 a Fase 1 do padrão está no ar:
 * `Authorization: Bearer` com escopo por fonte, emissão em `/app/apis/tokens` e introspecção em
 * `GET /v1/token`. O que NÃO existe é endpoint de consulta — nenhuma fonte é chamável por API.
 * Esta tela nasceu ANTES do endpoint de propósito: o contrato documentado é a especificação
 * contra a qual a API vai ser construída, e escrever a doc depois é como ela passa a divergir
 * do código.
 *
 * Cada spec (`EspecificacaoApi`) é a fonte única — página do marketplace, página de doc e, quando
 * existir, o OpenAPI saem dela. Nenhum texto de contrato mora no Blade.
 *
 * Marketplace ≠ catálogo público `/apis`. O público mostra as 88 consultas do catálogo, revendidas
 * inclusive, como vitrine. Aqui só entra o que é NOSSO ponta a ponta.
 */
class ApiMarketplaceController extends Controller
{
    use RespondeAjax;

    private const AUTH_LAYOUT_VIEW = 'autenticado.layouts.app';

    public function __construct(
        private readonly CatalogoApisProprias $catalogo,
        private readonly EntitlementService $entitlements,
    ) {}

    public function index(Request $request)
    {
        if ($naoAutenticado = $this->exigeLogin($request)) {
            return $naoAutenticado;
        }

        $contextoConta = app(AccountContext::class);
        $contexto = ['user_id' => (int) Auth::id()];

        return $this->render($request, 'autenticado.apis.index', [
            'specs' => $this->catalogo->todas(),
            // Mesmo motivo do `show()`: o "a partir de" do card é o preço DESTE cliente.
            'precosPorSlug' => array_map(
                fn ($spec) => $spec->precos($contexto),
                $this->catalogo->todas(),
            ),
            // 🔴 Três estados, não dois. Quem tem plano mas ainda não foi liberado precisa de
            // uma frase DIFERENTE de quem não assinou: mandá-lo para /app/planos faria o cliente
            // do Corporativo tentar comprar o que já comprou.
            'podeGerenciarTokens' => $contextoConta->isOwner()
                && AcessoApi::liberado($contextoConta->account()),
            'temPlanoApi' => AcessoApi::bloqueio($contextoConta->account()) !== AcessoApi::BLOQUEIO_PLANO,
            'liberacaoPendente' => AcessoApi::bloqueio($contextoConta->account()) === AcessoApi::BLOQUEIO_LIBERACAO,
        ]);
    }

    /** Doc de uma API. Slug desconhecido é 404 — não existe "quase publicada". */
    public function show(Request $request, string $slug)
    {
        if ($naoAutenticado = $this->exigeLogin($request)) {
            return $naoAutenticado;
        }

        $spec = $this->catalogo->porSlug($slug);
        if ($spec === null) {
            abort(404);
        }

        // 🔴 QUEM está olhando decide o preço. Desde 2026-08-21 a margem do ONR é por tier de
        // assinatura (`MargemOnrResolver`), e `precos()` sem `user_id` cai no tier "demais" — 25%,
        // o mais caro. Numa página da área logada nós sabemos exatamente quem é: publicar o preço
        // do tier errado é a doc contradizendo a fatura.
        $contexto = ['user_id' => (int) Auth::id()];

        return $this->render($request, 'autenticado.apis.doc', [
            'spec' => $spec,
            'precos' => $spec->precos($contexto),
            // `cobertura()` não está na interface: é específico de fonte territorial, e obrigar toda
            // API futura a ter cobertura por UF seria contrato errado. A view checa antes de usar.
            'cobertura' => method_exists($spec, 'cobertura') ? $spec->cobertura() : null,
        ]);
    }

    private function exigeLogin(Request $request)
    {
        if (Auth::check()) {
            return null;
        }

        return $this->isAjaxRequest($request)
            ? response('Não autenticado', 401)
            : redirect()->route('login');
    }

    /** @param array<string, mixed> $data */
    private function render(Request $request, string $view, array $data)
    {
        // No AJAX o `spa.js` troca só o miolo: devolver o layout duplicaria sidebar e topbar.
        if ($this->isAjaxRequest($request)) {
            return response(view($view, $data)->render())->header('Content-Type', 'text/html');
        }

        return view(self::AUTH_LAYOUT_VIEW, array_merge(['initialView' => $view], $data));
    }
}
