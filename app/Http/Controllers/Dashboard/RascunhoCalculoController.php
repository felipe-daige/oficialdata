<?php

namespace App\Http\Controllers\Dashboard;

use App\Http\Controllers\Controller;
use App\Models\CalculoAtualizacao;
use App\Models\CalculoCustoProcesso;
use App\Services\Calculos\RascunhoCalculo;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class RascunhoCalculoController extends Controller
{
    public function __invoke(Request $request): JsonResponse
    {
        // O rascunho aceita campos incompletos. Só a conclusão passa pelo FormRequest do motor.
        abort_if(strlen($request->getContent()) > 262144, 413);
        $dados = $request->validate([
            'tipo' => ['required', 'in:atualizacao,custo'],
            'id' => ['nullable', 'integer', 'min:1'],
            'chave' => ['required', 'uuid'],
            'revisao' => ['required', 'integer', 'min:0'],
            'rascunho' => ['required', 'array:editor,etapa,dados'],
            'rascunho.editor' => ['required', 'in:sentenca,atualizacao,avancado,custo'],
            'rascunho.etapa' => ['required', 'string', 'max:30'],
            'rascunho.dados' => ['required', 'array'],
            'rascunho.dados.titulo' => ['nullable', 'string', 'max:255'],
            'rascunho.dados.numero_processo' => ['nullable', 'string', 'max:255'],
            'rascunho.dados.cliente_id' => ['nullable', 'integer', Rule::exists('clientes', 'id')->where('user_id', $request->user()->id)],
        ]);
        $editor = $dados['rascunho']['editor'];
        abort_if(($dados['tipo'] === 'custo') !== ($editor === 'custo'), 422);
        $classe = $dados['tipo'] === 'custo' ? CalculoCustoProcesso::class : CalculoAtualizacao::class;
        $modelo = DB::transaction(function () use ($request, $dados, $classe, $editor) {
            // Serializa criação/retry da mesma chave, inclusive quando o navegador perdeu a resposta.
            DB::select('select pg_advisory_xact_lock(hashtextextended(?, 0))', [
                $request->user()->id.':'.$dados['tipo'].':'.$dados['chave'],
            ]);
            $query = $classe::doUsuario($request->user()->id)->lockForUpdate();
            $modelo = ! empty($dados['id'])
                ? $query->findOrFail($dados['id'])
                : $query->where('chave_rascunho', $dados['chave'])->first();
            if ($modelo) {
                // Retry idêntico é idempotente, mas não permite uma aba antiga sobrescrever dados novos.
                if ($modelo->rascunho == $dados['rascunho']) {
                    return $modelo;
                }
                RascunhoCalculo::conferirRevisao($modelo, $request);
            } else {
                $modelo = new $classe;
                $modelo->user_id = $request->user()->id;
                $modelo->chave_rascunho = $dados['chave'];
            }
            $form = $dados['rascunho']['dados'];
            $nomes = ['sentenca' => 'Cumprimento de sentença', 'atualizacao' => 'Atualização de valor', 'avancado' => 'Atualização judicial', 'custo' => 'Custo do processo'];
            $modelo->titulo = trim($form['titulo'] ?? '') ?: $nomes[$editor].' — '.now('America/Sao_Paulo')->format('d/m/Y');
            $modelo->numero_processo = $form['numero_processo'] ?? null;
            $modelo->cliente_id = $form['cliente_id'] ?? null;
            $modelo->rascunho = $dados['rascunho'];
            $modelo->revisao = (int) $modelo->revisao + 1;
            $modelo->save();

            return $modelo;
        });

        return response()->json(['id' => $modelo->id, 'revisao' => $modelo->revisao, 'titulo' => $modelo->titulo]);
    }
}
