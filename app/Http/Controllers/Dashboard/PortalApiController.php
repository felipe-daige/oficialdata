<?php

namespace App\Http\Controllers\Dashboard;

use App\Http\Controllers\Api\DocsController;
use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\Api\CatalogoApisProprias;
use App\Services\Api\ChamadasPortalApi;
use App\Services\Api\SessaoPortalApi;
use App\Support\AccountContext;
use App\Support\Api\PortalApi;
use App\Support\Consultas\FranquiaConsumo;
use App\Support\Marca;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class PortalApiController extends Controller
{
    public function __construct(private readonly SessaoPortalApi $sessoes) {}

    public function entrar(Request $request)
    {
        $estado = Str::random(64);
        $request->session()->put('portal_api.estado', $estado);

        return redirect(Marca::url('/app/api/conectar').'?'.http_build_query([
            'estado' => $estado, 'destino' => PortalApi::destino((string) $request->query('destino', '/')),
        ]))->header('Cache-Control', 'no-store');
    }

    /** Já atravessou os gates de login, senha inicial, termos e conta da plataforma. */
    public function autorizar(Request $request)
    {
        abort_if($request->session()->has('impersonator_id'), 403, 'A troca de espaço não está disponível durante impersonação.');
        $dados = $request->validate(['estado' => ['required', 'regex:/^[a-zA-Z0-9]{64}$/D'], 'destino' => ['nullable', 'string', 'max:500']]);
        $token = $this->sessoes->emitir(app(AccountContext::class)->actor(), $dados['estado'],
            $request->session()->getId(), PortalApi::destino($dados['destino'] ?? '/'));

        // O segredo fica no corpo: não entra em URL, histórico ou Referer.
        return response()->view('api_portal.conectar', ['token' => $token, 'estado' => $dados['estado']])
            ->header('Cache-Control', 'no-store')->header('Referrer-Policy', 'no-referrer');
    }

    public function conectar(Request $request)
    {
        $dados = $request->validate(['token' => ['required', 'string', 'size:64'], 'estado' => ['required', 'string', 'size:64']]);
        $estado = $request->session()->pull('portal_api.estado');
        if (! is_string($estado) || ! hash_equals($estado, $dados['estado'])) {
            return redirect(PortalApi::url('/entrar'))->withErrors(['entrada' => 'Recomece a entrada no portal.']);
        }
        $passagem = $this->sessoes->consumir($dados['token'], $estado);
        if ($passagem === null) {
            return redirect(PortalApi::url('/entrar'))->withErrors(['entrada' => 'A entrada expirou. Recomece pelo portal.']);
        }
        $ator = User::find($passagem['ator']);
        abort_unless($ator !== null && $ator->bloqueado_em === null && $ator->anonimizado_em === null
            && hash_equals($passagem['senha_hash'], hash('sha256', $ator->getAuthPassword()))
            && $this->sessoes->origemAtiva($passagem['sessao'], $ator->id), 403);
        Auth::guard('web')->login($ator);
        $request->session()->regenerate();
        $request->session()->put('portal_api.origem', $passagem['sessao']);
        $request->session()->put('portal_api.senha_hash', $passagem['senha_hash']);

        return redirect(PortalApi::url(PortalApi::destino($passagem['destino'])))->header('Cache-Control', 'no-store');
    }

    public function sair(Request $request)
    {
        $this->sessoes->encerrarOrigem($request->session()->get('portal_api.origem'), app(AccountContext::class)->actor()->id);
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect(Marca::url('/login'));
    }

    public function espacos()
    {
        return $this->pagina('espacos');
    }

    public function escolher(Request $request)
    {
        $dados = $request->validate(['espaco' => ['required', Rule::in(['api', 'plataforma'])]]);
        $contexto = app(AccountContext::class);
        PortalApi::escolher($contexto->actor(), $dados['espaco']);
        $destino = $contexto->rotaInicialDoProduto();

        return response()->view('api_portal.transicao', [
            'espaco' => $dados['espaco'],
            'destino' => $dados['espaco'] === 'api' ? PortalApi::url('/entrar') : Marca::url($destino),
        ])->header('Cache-Control', 'no-store')->header('Referrer-Policy', 'no-referrer');
    }

    public function index(ChamadasPortalApi $chamadas)
    {
        $contexto = app(AccountContext::class);

        return $this->pagina('inicio', [
            'consumoApi' => $chamadas->resumo($contexto->owner()),
            'cotaApi' => FranquiaConsumo::paraUsuario($contexto->owner()->id),
            'saldoApi' => (float) $contexto->owner()->credits,
        ]);
    }

    public function chamadas(Request $request, ChamadasPortalApi $chamadas, CatalogoApisProprias $catalogo)
    {
        $filtros = $request->validate([
            'de' => ['nullable', 'date_format:Y-m-d'], 'ate' => ['nullable', 'date_format:Y-m-d'],
            'api' => ['nullable', Rule::in(array_keys($catalogo->todas()))],
            'estado' => ['nullable', Rule::in(['pendente', 'processando', 'concluido', 'erro', 'em_emissao'])],
            'protocolo' => ['nullable', 'integer', 'min:1', 'max:2147483647'],
        ]);
        if (! empty($filtros['de']) && ! empty($filtros['ate'])) {
            $request->validate(['ate' => ['after_or_equal:de']]);
        }

        return $this->pagina('chamadas', ['chamadas' => $chamadas->listar(app(AccountContext::class)->owner(), $filtros),
            'specs' => $catalogo->todas(), 'filtros' => $filtros]);
    }

    public function saldo(Request $request, DashboardController $controller)
    {
        abort_unless(app(AccountContext::class)->isOwner(), 403, 'Só o responsável pela conta acessa o financeiro.');

        return $this->envolver($controller->saldo($request));
    }

    public function checkout(Request $request, string $pacote, DashboardController $controller)
    {
        $resposta = $controller->checkout($request, $pacote);

        return $resposta instanceof \Illuminate\Http\RedirectResponse
            ? $resposta->setTargetUrl(PortalApi::url('/saldo')) : $this->envolver($resposta);
    }

    public function webhook()
    {
        abort_unless(app(AccountContext::class)->actor()->is_admin, 403);

        return $this->pagina('webhook');
    }

    /** Reutiliza dados e partials existentes; muda apenas a casca. */
    public function catalogo(Request $request, ApiMarketplaceController $controller)
    {
        return $this->envolver($controller->index($request));
    }

    public function doc(Request $request, string $slug, ApiMarketplaceController $controller)
    {
        return $this->envolver($controller->show($request, $slug));
    }

    public function documentacao(CatalogoApisProprias $catalogo): View
    {
        return $this->pagina('documentacao', [
            'documentacaoView' => 'api_docs.index',
            'specs' => $catalogo->todas(),
            'contextoPrecos' => ['user_id' => (int) app(AccountContext::class)->owner()->id],
            'urlGuia' => PortalApi::url('/documentacao/guia'),
            'baseDocumentacao' => PortalApi::url('/documentacao'),
        ]);
    }

    public function guia(DocsController $controller): View
    {
        return $this->pagina('documentacao', [
            'documentacaoView' => 'api_docs.guia',
        ] + $controller->guia()->getData());
    }

    public function documentacaoFonte(Request $request, string $slug, ApiMarketplaceController $controller)
    {
        $resposta = $controller->show($request, $slug);

        if ($resposta instanceof View) {
            return $this->pagina('documentacao', [
                'documentacaoView' => 'autenticado.apis.doc',
                'voltarUrl' => PortalApi::url('/documentacao'),
                'voltarRotulo' => 'Documentação',
            ] + $resposta->getData());
        }

        return $resposta;
    }

    public function tokens(Request $request, ApiTokenController $controller)
    {
        if (! \App\Support\AcessoApi::liberado(app(AccountContext::class)->account())) {
            return $this->pagina('bloqueio');
        }

        return $this->envolver($controller->index($request));
    }

    public function salvarToken(Request $request, ApiTokenController $controller)
    {
        return $controller->store($request)->setTargetUrl(PortalApi::url('/tokens'));
    }

    public function revogarToken(Request $request, int $token, ApiTokenController $controller)
    {
        return $controller->destroy($request, $token)->setTargetUrl(PortalApi::url('/tokens'));
    }

    public function suporte(Request $request, SupportController $controller)
    {
        return $this->envolver($controller->index($request));
    }

    public function enviarSuporte(Request $request, SupportController $controller)
    {
        $resposta = $controller->store($request);

        return $resposta instanceof \Illuminate\Http\RedirectResponse ? $resposta->setTargetUrl(PortalApi::url('/suporte')) : $resposta;
    }

    private function envolver(mixed $resposta): mixed
    {
        return $resposta instanceof View
            ? view('api_portal.layout', $resposta->getData() + ['initialView' => $resposta->name()]) : $resposta;
    }

    private function pagina(string $view, array $dados = []): View
    {
        return view('api_portal.layout', ['initialView' => 'api_portal.'.$view] + $dados);
    }
}
