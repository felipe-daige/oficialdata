<?php

namespace App\Http\Controllers\Dashboard;

use App\Http\Controllers\Concerns\RespondeAjax;
use App\Http\Controllers\Controller;
use App\Models\Account;
use App\Models\AdminActionLog;
use App\Models\User;
use App\Services\Admin\ConsoleContas;
use App\Services\Admin\ConsoleOperacao;
use App\Support\AdminNav;
use Illuminate\Http\Request;

class AdminConsoleController extends Controller
{
    use RespondeAjax;

    private function tela(Request $request, string $view, array $data)
    {
        return $this->isAjaxRequest($request) ? response(view($view, $data)->render())->header('Content-Type', 'text/html')
            : view('autenticado.layouts.app', ['initialView' => $view] + $data);
    }

    public function operacao(Request $request, ConsoleOperacao $fila)
    {
        $request->validate(['q' => 'nullable|string|max:120', 'fila' => 'nullable|string', 'ordenar' => 'nullable|string', 'item' => 'nullable|string|max:80', 'page' => 'nullable|integer|min:1']);

        return $this->tela($request, 'autenticado.admin.console.operacao', $fila->painel($request->query()));
    }

    public function contexto(Request $request, string $tipo, int $id, ConsoleContas $contas)
    {
        abort_unless(in_array($tipo, ['conta', 'pessoa'], true), 404);

        return response(view('autenticado.admin.console.contexto', ['contexto' => $contas->{$tipo}($id)])->render())->header('Content-Type', 'text/html');
    }

    public function sistema(Request $request, \App\Services\Admin\AdminArmazenamentoService $storage, \App\Services\Mapas\ConsumoMapasService $mapas)
    {
        return $this->tela($request, 'autenticado.admin.console.sistema', [
            'disco' => $storage->medirDisco(), 'custo' => $mapas->custoDoMes(), 'teto' => $mapas->teto(),
            'atividades' => AdminActionLog::with(['admin', 'alvo'])->latest('created_at')->limit(8)->get(),
            'recurso' => in_array($request->query('recurso'), ['armazenamento', 'mapas', 'bases-locais', 'auditoria']) ? $request->query('recurso') : 'armazenamento',
        ]);
    }

    /** Contrato JSON {resultados:[{label,href,grupo}]}; no máximo seis itens por categoria. */
    public function busca(Request $request, ConsoleOperacao $fila)
    {
        $dados = $request->validate(['q' => 'nullable|string|max:120']);
        $q = trim((string) ($dados['q'] ?? ''));
        $resultados = [];
        foreach (AdminNav::gruposPara(app(\App\Support\AccountContext::class)->actor()) as $grupo) {
            foreach ([$grupo['href'] => $grupo['rotulo']] + collect($grupo['filhos'])->mapWithKeys(fn ($f) => [$f[1] => $f[0]])->all() as $href => $label) {
                if ($q === '' || mb_stripos($label, $q) !== false) {
                    $resultados[] = compact('href', 'label') + ['grupo' => 'Telas'];
                }
            }
        }
        $resultados = array_slice($resultados, 0, 12);
        if (mb_strlen($q) >= 2) {
            $like = '%'.addcslashes($q, '%_\\').'%';
            foreach (Account::where('nome', 'ilike', $like)->orWhereRaw('id::text = ?', [$q])->orderBy('id')->limit(6)->get(['id', 'nome']) as $a) {
                $resultados[] = ['label' => $a->nome, 'href' => '/app/admin/usuarios?conta='.$a->id, 'grupo' => 'Contas'];
            }
            foreach (User::where('name', 'ilike', $like)->orWhere('email', 'ilike', $like)->orWhereRaw('id::text = ?', [$q])->orderBy('id')->limit(6)->get(['id', 'name', 'sobrenome']) as $u) {
                $resultados[] = ['label' => trim($u->name.' '.$u->sobrenome), 'href' => '/app/admin/usuarios?aba=pessoas&pessoa='.$u->id, 'grupo' => 'Pessoas'];
            }
            foreach ($fila->query(['q' => ltrim($q, '#')])->orderBy('recebido')->limit(6)->get() as $i) {
                $resultados[] = ['label' => '#'.$i->id.' '.$i->titulo, 'href' => '/app/admin/operacao?item='.$i->tipo.':'.$i->id, 'grupo' => 'Pedidos'];
            }
        }

        return response()->json(['resultados' => $resultados])->header('Cache-Control', 'no-store');
    }
}
