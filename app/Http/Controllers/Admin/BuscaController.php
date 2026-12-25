<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Account;
use App\Models\User;
use App\Services\Admin\ConsoleOperacao;
use App\Support\Admin\MenuAdmin;
use Illuminate\Http\Request;

class BuscaController extends Controller
{
    public function __invoke(Request $request, ConsoleOperacao $fila)
    {
        $dados = $request->validate(['q' => 'nullable|string|max:120']);
        $q = trim((string) ($dados['q'] ?? ''));
        $resultados = [];
        foreach (MenuAdmin::destinos() as $href => $label) {
            if ($q === '' || mb_stripos($label, $q) !== false) {
                $resultados[] = compact('href', 'label') + ['grupo' => 'Telas'];
            }
        }
        $resultados = array_slice($resultados, 0, 12);
        if (mb_strlen($q) >= 2) {
            $like = '%'.addcslashes($q, '%_\\').'%';
            foreach (Account::where('nome', 'ilike', $like)->orWhereRaw('id::text = ?', [$q])->orderBy('id')->limit(6)->get(['id', 'nome', 'owner_user_id']) as $a) {
                $resultados[] = ['label' => $a->nome, 'href' => route('app.admin.cliente', $a->owner_user_id), 'grupo' => 'Contas'];
            }
            foreach (User::where('name', 'ilike', $like)->orWhere('email', 'ilike', $like)->orWhereRaw('id::text = ?', [$q])->orderBy('id')->limit(6)->get(['id', 'name', 'sobrenome']) as $u) {
                $resultados[] = ['label' => trim($u->name.' '.$u->sobrenome), 'href' => route('app.admin.cliente', $u->id), 'grupo' => 'Pessoas'];
            }
            foreach ($fila->query(['q' => ltrim($q, '#')])->orderBy('recebido')->limit(6)->get() as $i) {
                $resultados[] = ['label' => '#'.$i->id.' '.$i->titulo, 'href' => url(ConsoleOperacao::TIPOS[$i->tipo][1]), 'grupo' => 'Pedidos'];
            }
        }

        return response()->json(['resultados' => $resultados])->header('Cache-Control', 'no-store');
    }
}
