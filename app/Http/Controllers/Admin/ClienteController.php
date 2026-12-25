<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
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
            return redirect()->route('app.admin.cliente', $vinculo->account->owner_user_id)->withFragment('equipe');
        }

        return view('admin.cliente', [
            'aba' => 'clientes',
            'planos' => SubscriptionPlan::orderBy('ordem')->orderBy('id')->get(['id', 'codigo', 'nome']),
            ...$ficha->dados($user),
        ]);
    }
}
