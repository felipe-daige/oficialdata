<?php

namespace App\Http\Controllers\Dashboard;

use App\Http\Controllers\Concerns\RespondeAjax;
use App\Http\Controllers\Controller;
use App\Models\SubscriptionPlan;
use App\Models\User;
use App\Services\Admin\AdminAcaoService;
use App\Services\Admin\AdminUsuariosService;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Console admin — usuários, atividade derivada e operações de suporte.
 * Gate: middleware EnsureAdmin na rota.
 */
class AdminUsuariosController extends Controller
{
    use RespondeAjax;

    private const AUTH_LAYOUT_VIEW = 'autenticado.layouts.app';

    public function __construct(
        private AdminUsuariosService $usuarios,
        private AdminAcaoService $acoes,
    ) {}

    public function index(Request $request)
    {
        $request->validate(['consultas_min' => 'nullable|integer|min:0', 'consultas_max' => 'nullable|integer|min:0', 'q' => 'nullable|string|max:120', 'ordenar' => 'nullable|string', 'status' => 'nullable|string', 'plano' => 'nullable|integer', 'page' => 'nullable|integer|min:1', 'conta' => 'nullable|integer|min:1', 'pessoa' => 'nullable|integer|min:1']);
        $view = 'autenticado.admin.console.contas';
        $contas = app(\App\Services\Admin\ConsoleContas::class);
        $usuariosPg = $this->usuarios->lista(
            ['q' => $request->input('q'), 'ordenar' => $request->input('ordenar'), 'status' => $request->input('status'), 'plano' => $request->input('plano')],
            20,
            (int) $request->input('page', 1),
        );
        $data = [
            'aba' => $request->input('aba') === 'pessoas' ? 'pessoas' : 'contas',
            'contas' => $contas->lista($request->query()),
            'resumo' => $contas->resumo(),
            'contexto' => $request->integer('pessoa') > 0 ? $contas->pessoa($request->integer('pessoa'))
                : ($request->integer('conta') > 0 ? $contas->conta($request->integer('conta')) : null),
            'usuarios' => $usuariosPg,
            'planos' => SubscriptionPlan::orderBy('ordem')->get(),
            'q' => (string) $request->input('q', ''),
            'ordenar' => (string) $request->input('ordenar', 'created_at'),
        ];

        if ($this->isAjaxRequest($request)) {
            return response(view($view, $data)->render())->header('Content-Type', 'text/html');
        }

        return view(self::AUTH_LAYOUT_VIEW, array_merge(['initialView' => $view], $data));
    }

    public function create(Request $request)
    {
        $view = 'autenticado.admin.usuarios.create';
        $data = $this->formData();

        if ($this->isAjaxRequest($request)) {
            return response(view($view, $data)->render())->header('Content-Type', 'text/html');
        }

        return view(self::AUTH_LAYOUT_VIEW, array_merge(['initialView' => $view], $data));
    }

    public function store(Request $request)
    {
        $dados = $this->validarUsuario($request);

        $usuario = $this->acoes->criarUsuario($request->user(), $dados, $dados['motivo']);

        return redirect()->route('app.admin.usuarios.show', $usuario->id)
            ->with('status', 'Usuário criado.');
    }

    public function show(Request $request, int $id)
    {
        $view = 'autenticado.admin.usuarios.show';
        $usuario = User::findOrFail($id);
        $data = [
            'usuario' => $usuario,
            'assento' => \App\Support\VinculoAssento::doUsuario($usuario),
            'kpis' => $this->usuarios->kpis($id),
            'detalheAdmin' => $this->usuarios->detalhe($usuario),
            // Conta da qual este usuário é DONO. É nela que mora a liberação do acesso à API
            // (`accounts.api_liberada_em`) — membro sem conta própria não tem o que liberar.
            'contaApi' => $usuario->ownedAccount()->first(),
            'assinatura' => $this->usuarios->assinaturaAtiva($id),
            'assinaturaAtual' => $this->usuarios->assinaturaAtual($id),
            'planos' => SubscriptionPlan::orderBy('ordem')->get(),
            'sessao' => $this->usuarios->ultimaSessao($id),
            'timeline' => $this->usuarios->timeline($id),
            'trilhaAdmin' => \App\Models\AdminActionLog::with('admin')
                ->where('target_user_id', $id)->orderByDesc('created_at')->limit(50)->get(),
        ];

        if ($this->isAjaxRequest($request)) {
            return response(view($view, $data)->render())->header('Content-Type', 'text/html');
        }

        return view(self::AUTH_LAYOUT_VIEW, array_merge(['initialView' => $view], $data));
    }

    public function edit(Request $request, int $id)
    {
        $view = 'autenticado.admin.usuarios.edit';
        $usuario = User::findOrFail($id);
        $data = array_merge($this->formData($usuario), [
            'usuario' => $usuario,
        ]);

        if ($this->isAjaxRequest($request)) {
            return response(view($view, $data)->render())->header('Content-Type', 'text/html');
        }

        return view(self::AUTH_LAYOUT_VIEW, array_merge(['initialView' => $view], $data));
    }

    public function update(Request $request, int $id)
    {
        $usuario = User::findOrFail($id);
        $dados = $this->validarUsuario($request, $usuario);

        try {
            $this->acoes->atualizarUsuario($request->user(), $usuario, $dados, $dados['motivo']);
        } catch (\InvalidArgumentException $e) {
            return back()->withErrors(['motivo' => $e->getMessage()])->withInput();
        }

        return redirect()->route('app.admin.usuarios.show', $usuario->id)
            ->with('status', 'Usuário atualizado.');
    }

    public function destroy(Request $request, int $id)
    {
        $dados = $request->validate([
            'motivo' => ['required', 'string', 'min:3', 'max:500'],
            'confirmacao' => ['required', 'in:ANONIMIZAR'],
        ]);
        $usuario = User::findOrFail($id);

        try {
            $this->acoes->anonimizarUsuario($request->user(), $usuario, $dados['motivo']);
        } catch (\InvalidArgumentException $e) {
            return back()->withErrors(['confirmacao' => $e->getMessage()]);
        }

        return redirect()->route('app.admin.usuarios.show', $usuario->id)
            ->with('status', 'Usuário anonimizado e acesso bloqueado.');
    }

    /**
     * @return array<string, mixed>
     */
    private function formData(?User $usuario = null): array
    {
        return [
            'usuario' => $usuario,
            // Serviço, não config: com o vocabulário sobreposto no painel do cadastro, o select
            // montado a partir do código não teria a faixa que o titular respondeu — o navegador
            // pré-selecionava "Não informado" e o próximo save do admin apagava a resposta.
            'faturamentos' => app(\App\Services\Cadastro\CadastroOpcoesService::class)->faturamentos(),
            'volumes' => app(\App\Services\Cadastro\CadastroOpcoesService::class)->volumes(),
            'desafios' => config('cadastro.desafios', []),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function validarUsuario(Request $request, ?User $usuario = null): array
    {
        $id = $usuario?->id;
        $passwordRules = $usuario ? ['nullable', 'string', 'min:8'] : ['required', 'string', 'min:8'];

        return $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'sobrenome' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255', Rule::unique('users', 'email')->ignore($id)],
            'telefone' => ['required', 'string', 'max:20', new \App\Rules\TelefoneBr],
            'password' => $passwordRules,
            'empresa' => ['nullable', 'string', 'max:255'],
            'cargo' => ['nullable', 'string', 'max:255'],
            'cnpj' => ['nullable', 'string', 'max:18'],
            'cpf' => ['nullable', 'string', 'max:14', new \App\Rules\CpfValido],
            'faturamento_anual' => ['nullable', 'string', 'max:80'],
            'volume_consultas_mes' => ['nullable', 'string', 'max:20'],
            'desafio_principal' => ['nullable', 'string', 'max:80'],
            'desafio_secundario' => ['nullable', 'string', 'max:80'],
            'credits' => [$usuario ? 'nullable' : 'required', 'numeric', 'min:0'],
            'email_verified' => ['nullable', 'boolean'],
            'marketing_opt_in' => ['nullable', 'boolean'],
            'is_admin' => ['nullable', 'boolean'],
            'bloqueado' => ['nullable', 'boolean'],
            'alertas_operacionais' => ['nullable', 'boolean'],
            'alertas_monitoramento' => ['nullable', 'boolean'],
            'resumo_periodico' => ['nullable', 'boolean'],
            'avisos_admin_email' => ['nullable', 'boolean'],
            'force_terms_reaccept' => ['nullable', 'boolean'],
            'motivo' => ['required', 'string', 'min:3', 'max:500'],
        ]);
    }
}
