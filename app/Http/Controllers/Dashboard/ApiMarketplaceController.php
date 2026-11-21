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
 * Endpoints disponíveis vêm de `integravel()`. Acesso e emissão de token respeitam
 * `AcessoApi` e o papel do responsável pela conta; preços usam o canal API e a conta atual.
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
        $conta = $contextoConta->account();
        $bloqueio = AcessoApi::bloqueio($conta);
        $contexto = ['user_id' => (int) $contextoConta->owner()->id];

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
                && $bloqueio === null,
            'temPlanoApi' => $bloqueio !== AcessoApi::BLOQUEIO_PLANO,
            'liberacaoPendente' => $bloqueio === AcessoApi::BLOQUEIO_LIBERACAO,
            'pedidoApiEm' => $conta?->api_pedida_em,
            'responsavelConta' => $contextoConta->isOwner(),
            'temTokensAtivos' => $contextoConta->isOwner() && $bloqueio === null
                && $conta->tokens()->where(fn ($query) => $query->whereNull('expires_at')
                    ->orWhere('expires_at', '>', now()))->exists(),
            'pilotoAte' => AcessoApi::emPiloto($conta) ? AcessoApi::piloto($conta)['ate'] : null,
            // Piloto que conta do primeiro uso e ainda não começou: não há data a mostrar, há regra.
            'pilotoDiasAposUso' => AcessoApi::emPiloto($conta) && ! AcessoApi::piloto($conta)['iniciado']
                ? AcessoApi::piloto($conta)['dias_apos_uso'] : null,
            'limitesApi' => [
                'por_token' => (int) config('api.rate_limit.por_minuto', 60),
                'por_conta' => (int) config('api.rate_limit.por_conta_minuto', 120),
                'em_voo_conta' => (int) config('api.em_voo.por_conta', 5),
                'em_voo_total' => (int) config('api.em_voo.global', 15),
            ],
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
        $contexto = ['user_id' => (int) app(AccountContext::class)->owner()->id];

        return $this->render($request, 'autenticado.apis.doc', [
            'spec' => $spec,
            'precos' => $spec->precos($contexto),
            // `cobertura()` não está na interface: é específico de fonte territorial, e obrigar toda
            // API futura a ter cobertura por UF seria contrato errado. A view checa antes de usar.
            'cobertura' => method_exists($spec, 'cobertura') ? $spec->cobertura() : null,
        ]);
    }

    /** Pedido de liberação pela tela. Só o dono; registra a intenção e avisa o admin — nada é liberado. */
    public function pedirAcesso(Request $request)
    {
        if ($naoAutenticado = $this->exigeLogin($request)) {
            return $naoAutenticado;
        }
        $contextoConta = app(AccountContext::class);
        abort_unless($contextoConta->isOwner(), 403);

        $r = app(\App\Services\Api\PedidoAcessoApi::class)->registrar($contextoConta->owner(), $contextoConta->actor(), 'tela');

        return redirect()->route('app.apis.index')->with('status', $r['mensagem']);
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
