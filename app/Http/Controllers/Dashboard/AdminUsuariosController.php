<?php

namespace App\Http\Controllers\Dashboard;

use App\Http\Controllers\Concerns\RespondeAjax;
use App\Http\Controllers\Controller;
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

    public function __construct(
        private AdminUsuariosService $usuarios,
        private AdminAcaoService $acoes,
    ) {}

    public function store(Request $request)
    {
        $dados = $this->validarUsuario($request);

        $usuario = $this->acoes->criarUsuario($request->user(), $dados, $dados['motivo']);

        return redirect()->route('app.admin.usuarios.show', $usuario->id)
            ->with('status', 'Usuário criado.');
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
    public function formData(?User $usuario = null): array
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
