<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Dashboard\AdminAcordosController;
use App\Http\Controllers\Dashboard\AdminUsuariosController;
use App\Models\AccountMember;
use App\Models\SubscriptionPlan;
use App\Models\User;
use App\Services\Admin\FichaClienteAdmin;
use Illuminate\Http\Request;

/**
 * Ficha do cliente no admin novo (docs/produtos/admin/README.md): a conta inteira numa tela, com
 * as ações em gaveta postando nas rotas que já existem (app.admin.usuarios.*).
 *
 * A chave é o usuário DONO. Membro de equipe alheia vai para a ficha do dono, na seção Equipe; quem
 * ainda não tem a linha de accounts (nunca entrou) abre a ficha mesmo assim, com conta nula.
 */
class ClienteController extends Controller
{
    public function __invoke(Request $request, User $user, FichaClienteAdmin $ficha)
    {
        // Página inteira, fora do SPA do console antigo: resposta não OK faz o spa.js recarregar.
        if ($request->ajax()) {
            return response()->noContent(409);
        }

        // Membro = vínculo com uma conta de OUTRO dono, a mesma leitura de conta atual do
        // ConsoleContas. A conta pessoal antiga de quem entrou numa equipe não conta.
        $vinculo = AccountMember::query()
            ->where('user_id', $user->id)
            ->whereHas('account', fn ($conta) => $conta->where('owner_user_id', '<>', $user->id))
            ->with('account:id,owner_user_id')
            ->first();
        if ($vinculo !== null) {
            $request->session()->reflash();

            return redirect()->route('app.admin.cliente', ['user' => $vinculo->account->owner_user_id] + $request->only(['editar', 'acordo', 'oferta', 'parecer']))->withFragment('equipe');
        }

        $edicao = null;
        if ($request->filled('editar')) {
            $id = $request->integer('editar');
            abort_unless($id === $user->id || AccountMember::where('user_id', $id)
                ->whereHas('account', fn ($conta) => $conta->where('owner_user_id', $user->id))->exists(), 404);
            $edicao = app(AdminUsuariosController::class)->formData(User::findOrFail($id));
        }

        $editorAcordo = $request->boolean('acordo') ? app(AdminAcordosController::class)->dadosEditor($request, $user) : null;

        $parecer = null;
        if ($request->filled('parecer')) {
            $pessoa = User::findOrFail($request->integer('parecer'));
            abort_unless($pessoa->accountOwner()->id === $user->id, 404);
            $parecer = app(\App\Http\Controllers\Dashboard\AdminAnalistaController::class)->dadosFicha($pessoa);
        }

        return view('admin.cliente', [
            'editorParecer' => $parecer,
            'edicaoCadastro' => $edicao,
            'editorAcordo' => $editorAcordo,
            'gavetaAberta' => $edicao ? 'editar-cadastro' : ($editorAcordo ? 'acordo' : ($parecer ? 'parecer' : null)),
            'aba' => 'clientes',
            'planos' => SubscriptionPlan::orderBy('ordem')->orderBy('id')->get(['id', 'codigo', 'nome']),
            ...$ficha->dados($user),
        ]);
    }
}
