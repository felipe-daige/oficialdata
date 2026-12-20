<?php

namespace App\Http\Controllers\Dashboard;

use App\Http\Controllers\Concerns\RespondeAjax;
use App\Http\Controllers\Controller;
use App\Models\ColaboracaoAssunto;
use App\Services\Arquivos\ArquivoUsuarioService;
use App\Services\Colaboracao\ColaboracaoService;
use App\Services\Colaboracao\ProdutividadeTarefa;
use App\Support\AccountContext;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class ColaboracaoController extends Controller
{
    use RespondeAjax;

    public function __construct(private ColaboracaoService $colaboracao, private ArquivoUsuarioService $arquivos, private ProdutividadeTarefa $produtividade) {}

    public function index(Request $request)
    {
        $contexto = app(AccountContext::class);
        $filtros = $request->validate([
            'aba' => ['nullable', Rule::in(['minhas', 'equipe', 'conversas', 'avisos'])],
            'status' => ['nullable', Rule::in(array_merge(['abertas', 'atrasadas', 'todas'], array_keys(ColaboracaoAssunto::STATUS)))],
            'origem_tipo' => ['nullable', Rule::in(array_keys(ColaboracaoService::ORIGENS))],
            'origem_id' => ['nullable', 'required_with:origem_tipo', 'integer', 'min:1'],
            'responsavel' => ['nullable', 'integer'], 'busca' => ['nullable', 'string', 'max:150'],
        ]);
        $aba = $filtros['aba'] ?? 'minhas';
        $status = $filtros['status'] ?? 'abertas';
        $base = $this->colaboracao->visiveis($contexto);
        $origem = $this->colaboracao->origem($contexto, $filtros['origem_tipo'] ?? null, $filtros['origem_id'] ?? null);
        if ($origem) {
            $base->where('origem_tipo', $origem['tipo'])->where('origem_id', $origem['id']);
        }
        $estudio = $request->boolean('estudio');
        if ($estudio) {
            app(EstudioController::class)->conta();
            abort_unless(in_array($aba, ['minhas', 'equipe'], true), 404);
        }
        $query = $estudio
            ? (clone $base)->select(['id', 'tipo', 'responsavel_id', 'titulo', 'status', 'prazo'])->with('responsavel:id,name')
            : (clone $base)->with(['responsavel', 'criador']);
        if ($aba === 'avisos') {
            $query->whereIn('id', $this->colaboracao->avisos($contexto)->whereNull('lido_em')->select('assunto_id'));
        } elseif ($aba === 'conversas') {
            $query->where('tipo', 'conversa');
        } else {
            $query->where('tipo', 'tarefa');
            if ($aba === 'minhas') {
                $query->where('responsavel_id', $contexto->actor()->id);
            }
            if ($status === 'abertas' || $status === 'atrasadas') {
                $query->whereNotIn('status', ['concluida', 'cancelada']);
                if ($status === 'atrasadas') {
                    $query->where('prazo', '<', today('America/Sao_Paulo')->toDateString());
                }
            } elseif ($status !== 'todas') {
                $query->where('status', $status);
            }
            if (! empty($filtros['responsavel']) && $aba === 'equipe') {
                $query->where('responsavel_id', $filtros['responsavel']);
            }
        }
        if (! empty($filtros['busca'])) {
            $query->where('titulo', 'ilike', '%'.str_replace(['%', '_'], ['\\%', '\\_'], $filtros['busca']).'%');
        }
        $tarefas = (clone $base)->where('tipo', 'tarefa');
        $resumo = (array) $tarefas->whereNotIn('status', ['concluida', 'cancelada'])
            ->toBase()->selectRaw("count(*) as abertas,
                count(*) filter (where responsavel_id = ?) as minhas,
                count(*) filter (where prazo < ?) as atrasadas,
                count(*) filter (where status = 'em_revisao') as revisao",
                [$contexto->actor()->id, today('America/Sao_Paulo')->toDateString()])->first();

        // Só reutilizar um total se os filtros da página forem os mesmos do indicador.
        $total = null;
        if ($estudio && empty($filtros['busca']) && ($aba === 'minhas' || empty($filtros['responsavel']))) {
            $total = match (true) {
                $status === 'abertas' => $resumo[$aba === 'minhas' ? 'minhas' : 'abertas'],
                $aba === 'equipe' && $status === 'atrasadas' => $resumo['atrasadas'],
                default => null,
            };
        }
        $assuntos = $query->orderByDesc('updated_at')->orderByDesc('id')->paginate(20, total: $total)->withQueryString();
        if ($estudio) {
            return response()->view('autenticado.investigacao.tarefas', compact('assuntos', 'aba', 'status', 'resumo', 'filtros'))
                ->header('Cache-Control', 'private, no-store');
        }

        return $this->pagina($request, 'index', [
            'assuntos' => $assuntos,
            'aba' => $aba, 'status' => $status, 'resumo' => $resumo, 'origem' => $origem, 'filtros' => $filtros,
            'membros' => $this->colaboracao->membros($contexto),
            'avisos' => $this->colaboracao->avisos($contexto)->whereNull('lido_em')->count(),
            'novaModalUrl' => $request->attributes->get('novaModalUrl'),
        ]);
    }

    public function create(Request $request)
    {
        $contexto = app(AccountContext::class);
        abort_if($contexto->isReadOnly(), 403);
        $dados = $request->validate([
            'tipo' => ['nullable', Rule::in(['tarefa', 'conversa'])],
            'origem_tipo' => ['nullable', Rule::in(array_keys(ColaboracaoService::ORIGENS))],
            'origem_id' => ['nullable', 'required_with:origem_tipo', 'integer', 'min:1'],
        ]);
        $tipo = $dados['tipo'] ?? 'tarefa';
        $origem = $this->colaboracao->origem($contexto, $dados['origem_tipo'] ?? null, $dados['origem_id'] ?? null);
        // Reabrir a conversa do resultado é leitura. Nunca criar tarefa ou conversa no GET.
        if ($tipo === 'conversa' && $origem) {
            $existente = $this->colaboracao->visiveis($contexto)->where('tipo', 'conversa')
                ->where('origem_tipo', $origem['tipo'])->where('origem_id', $origem['id'])->first();
            if ($existente) {
                if ($request->headers->has('X-Colaboracao-Modal')) {
                    return response()->json(['url' => route('app.tarefas.show', $existente->id)]);
                }

                return redirect()->route('app.tarefas.show', $existente->id);
            }
        }

        if (! $request->headers->has('X-Colaboracao-Modal')) {
            $request->attributes->set('novaModalUrl', $request->getRequestUri());

            return $this->index($request);
        }

        return view('autenticado.colaboracao.form', [
            'tipo' => $tipo, 'origem' => $origem,
            'membros' => $this->colaboracao->membros($contexto, $origem['modulo'] ?? null, $origem['tipo'] ?? null),
        ]);
    }

    public function store(Request $request)
    {
        $contexto = app(AccountContext::class);
        $dados = $request->validate([
            'tipo' => ['required', Rule::in(['tarefa', 'conversa'])],
            'titulo' => ['required', 'string', 'max:200'], 'descricao' => ['nullable', 'string', 'max:10000'],
            'origem_tipo' => ['nullable', Rule::in(array_keys(ColaboracaoService::ORIGENS))],
            'origem_id' => ['nullable', 'required_with:origem_tipo', 'integer', 'min:1'],
            'responsavel_id' => ['nullable', 'required_if:tipo,tarefa', 'integer'],
            'prazo' => ['nullable', 'date_format:Y-m-d'], 'prioridade' => ['nullable', Rule::in(array_keys(ColaboracaoAssunto::PRIORIDADES))],
            'mencoes' => ['nullable', 'array', 'max:50'], 'mencoes.*' => ['integer', 'distinct'],
        ]);
        $origem = $this->colaboracao->origem($contexto, $dados['origem_tipo'] ?? null, $dados['origem_id'] ?? null);
        $this->colaboracao->validarPessoas($contexto, $dados['mencoes'] ?? [], $origem['modulo'] ?? null, $origem['tipo'] ?? null);
        if ($dados['tipo'] === 'tarefa') {
            $this->colaboracao->validarPessoas($contexto, [$dados['responsavel_id']], $origem['modulo'] ?? null, $origem['tipo'] ?? null, true);
        }
        $assunto = DB::transaction(function () use ($contexto, $dados, $origem) {
            $assunto = ColaboracaoAssunto::create([
                'account_id' => $contexto->account()->id, 'criado_por' => $contexto->actor()->id,
                'tipo' => $dados['tipo'], 'titulo' => $dados['titulo'], 'descricao' => $dados['descricao'] ?? null,
                'origem_tipo' => $origem['tipo'] ?? null, 'origem_id' => $origem['id'] ?? null, 'origem_modulo' => $origem['modulo'] ?? null,
                'responsavel_id' => $dados['tipo'] === 'tarefa' ? $dados['responsavel_id'] : null,
                'prazo' => $dados['tipo'] === 'tarefa' ? ($dados['prazo'] ?? null) : null,
                'prioridade' => $dados['tipo'] === 'tarefa' ? ($dados['prioridade'] ?? 'normal') : 'normal',
            ]);
            $this->colaboracao->registrar($contexto, $assunto, 'criacao', $dados['tipo'] === 'tarefa' ? 'Criou a tarefa.' : 'Iniciou a conversa.', [], $dados['mencoes'] ?? []);

            return $assunto;
        });

        $mensagem = $assunto->tipo === 'tarefa' ? 'Tarefa criada.' : 'Conversa iniciada.';
        if ($request->expectsJson()) {
            return response()->json(['url' => route('app.tarefas.show', $assunto->id), 'mensagem' => $mensagem, 'tipo' => $assunto->tipo], 201);
        }

        return redirect()->route('app.tarefas.show', $assunto->id)->with('success', $mensagem);
    }

    public function show(Request $request, int $id)
    {
        $contexto = app(AccountContext::class);
        $assunto = $this->colaboracao->assunto($contexto, $id)->load(['criador', 'responsavel']);
        if ($assunto->chat_chave) {
            return redirect('/app/mensagens?'.http_build_query(['pessoa' => $assunto->chat_chave === 'geral' ? null : ($assunto->criado_por === $contexto->actor()->id ? $assunto->chat_destinatario_id : $assunto->criado_por), 'abrir' => 1]));
        }
        if (! $request->headers->has('X-SPA-Prefetch')) {
            $this->colaboracao->avisos($contexto)->where('assunto_id', $id)->whereNull('lido_em')->update(['lido_em' => now()]);
        }
        $origem = null;
        if ($assunto->origem_tipo) {
            try {
                $origem = $this->colaboracao->origem($contexto, $assunto->origem_tipo, $assunto->origem_id);
            } catch (\Illuminate\Database\Eloquent\ModelNotFoundException) {
                // O histórico da entrega permanece quando a conta apaga o cadastro de origem.
            }
        }

        return $this->pagina($request, 'show', [
            'assunto' => $assunto, 'origem' => $origem,
            'registros' => $assunto->registros()->with('autor')->orderByDesc('id')->paginate(30),
            'versao' => (int) $assunto->registros()->max('id'),
            'membros' => $this->colaboracao->membros($contexto, $assunto->origem_modulo, $assunto->origem_tipo),
            'podeGerir' => $this->colaboracao->podeGerir($contexto, $assunto),
            'transicoes' => $this->colaboracao->transicoes($contexto, $assunto),
            'produtividade' => $assunto->tipo === 'tarefa' ? $this->produtividade->estado($assunto) : [],
            'podeExecutar' => $this->produtividade->podeExecutar($contexto, $assunto),
        ]);
    }

    public function update(Request $request, int $id)
    {
        $contexto = app(AccountContext::class);
        $dados = $request->validate([
            'titulo' => ['required', 'string', 'max:200'], 'descricao' => ['nullable', 'string', 'max:10000'],
            'responsavel_id' => ['nullable', 'integer'], 'prazo' => ['nullable', 'date_format:Y-m-d'],
            'prioridade' => ['required', Rule::in(array_keys(ColaboracaoAssunto::PRIORIDADES))],
            'versao' => ['required', 'integer'],
        ]);
        DB::transaction(function () use ($contexto, $dados, $id) {
            $assunto = $this->colaboracao->visiveis($contexto)->lockForUpdate()->findOrFail($id);
            abort_if($assunto->chat_chave !== null, 403);
            abort_unless($this->colaboracao->podeGerir($contexto, $assunto), 403);
            $this->verificarVersao($assunto, $dados['versao']);
            if ($assunto->tipo === 'tarefa') {
                if (empty($dados['responsavel_id'])) {
                    throw ValidationException::withMessages(['responsavel_id' => 'Escolha o responsável.']);
                }
                $this->colaboracao->validarPessoas($contexto, [$dados['responsavel_id']], $assunto->origem_modulo, $assunto->origem_tipo, true);
            } else {
                unset($dados['responsavel_id'], $dados['prazo'], $dados['prioridade']);
            }
            unset($dados['versao']);
            $antes = $assunto->only(array_keys($dados));
            $assunto->fill($dados);
            if ($assunto->isDirty()) {
                if ($assunto->isDirty('responsavel_id')) {
                    $this->produtividade->pausar($contexto, $assunto);
                }
                $alteracoes = $assunto->getDirty();
                $assunto->save();
                $this->colaboracao->registrar($contexto, $assunto, 'alteracao', 'Atualizou os dados.', ['antes' => $antes, 'depois' => $alteracoes]);
            }
        });

        if ($request->expectsJson()) {
            return response()->json(['url' => route('app.tarefas.show', $id), 'mensagem' => 'Dados salvos.', 'html' => $this->show($request, $id)->render()]);
        }

        return redirect()->route('app.tarefas.show', $id)->with('success', 'Dados salvos.');
    }

    public function status(Request $request, int $id)
    {
        $contexto = app(AccountContext::class);
        $dados = $request->validate([
            'status' => ['required', Rule::in(array_keys(ColaboracaoAssunto::STATUS))],
            'texto' => ['nullable', 'string', 'max:10000'], 'versao' => ['required', 'integer'],
        ]);
        DB::transaction(function () use ($contexto, $dados, $id) {
            $assunto = $this->colaboracao->visiveis($contexto)->lockForUpdate()->findOrFail($id);
            $this->verificarVersao($assunto, $dados['versao']);
            abort_unless(in_array($dados['status'], $this->colaboracao->transicoes($contexto, $assunto), true), 403);
            if (($dados['status'] === 'em_revisao' || ($assunto->status === 'em_revisao' && $dados['status'] === 'em_andamento')) && trim($dados['texto'] ?? '') === '') {
                throw ValidationException::withMessages(['texto' => 'Descreva a entrega ou o ajuste solicitado.']);
            }
            $antes = $assunto->status;
            if ($dados['status'] === 'em_revisao' && collect($this->produtividade->estado($assunto)['etapas'])->contains(fn ($etapa) => ! $etapa['concluida'])) {
                throw ValidationException::withMessages(['etapas' => 'Conclua as etapas antes de entregar para revisão.']);
            }
            if ($dados['status'] !== 'em_andamento' || $antes === 'em_revisao') {
                $this->produtividade->pausar($contexto, $assunto);
            }
            $assunto->update(['status' => $dados['status'], 'concluido_em' => $dados['status'] === 'concluida' ? now() : null]);
            $this->colaboracao->registrar($contexto, $assunto, 'status', ColaboracaoAssunto::STATUS[$dados['status']].(! empty($dados['texto']) ? ': '.$dados['texto'] : '.'), ['antes' => $antes, 'depois' => $dados['status']]);
            if ($antes === 'pendente' && $dados['status'] === 'em_andamento') {
                $this->produtividade->iniciar($contexto, $assunto);
            }
        });

        if ($request->expectsJson()) {
            return response()->json(['url' => route('app.tarefas.show', $id), 'mensagem' => 'Andamento atualizado.', 'html' => $this->show($request, $id)->render()]);
        }

        return redirect()->route('app.tarefas.show', $id)->with('success', 'Andamento atualizado.');
    }

    public function comentar(Request $request, int $id)
    {
        $contexto = app(AccountContext::class);
        $assunto = $this->colaboracao->assunto($contexto, $id);
        abort_if($assunto->chat_chave !== null, 403);
        $dados = $request->validate([
            'texto' => ['required', 'string', 'max:10000'], 'mencoes' => ['nullable', 'array', 'max:50'], 'mencoes.*' => ['integer', 'distinct'],
            'anexos' => ['nullable', 'array', 'max:3'], 'anexos.*' => ['file', 'max:10240', 'mimes:pdf,jpg,jpeg,png,txt,csv,doc,docx,xls,xlsx'],
        ]);
        $this->colaboracao->validarPessoas($contexto, $dados['mencoes'] ?? [], $assunto->origem_modulo, $assunto->origem_tipo);
        $paths = $request->hasFile('anexos') ? $this->arquivos->armazenar($contexto->owner(), $request->file('anexos')) : [];
        try {
            DB::transaction(function () use ($contexto, $dados, $id, $paths) {
                $assunto = $this->colaboracao->visiveis($contexto)->lockForUpdate()->findOrFail($id);
                $nomes = $this->colaboracao->membros($contexto, $assunto->origem_modulo, $assunto->origem_tipo)
                    ->whereIn('user_id', $dados['mencoes'] ?? [])->map(fn ($m) => $m->user->name)->values()->all();
                $this->colaboracao->registrar($contexto, $assunto, 'comentario', $dados['texto'], ['mencoes' => $nomes, 'anexos' => $paths], $dados['mencoes'] ?? []);
            });
        } catch (\Throwable $e) {
            Storage::disk('local')->delete($paths);
            throw $e;
        }

        if ($request->expectsJson()) {
            return response()->json(['url' => route('app.tarefas.show', $id), 'mensagem' => 'Comentário enviado.', 'html' => $this->show($request, $id)->render()]);
        }

        return redirect()->route('app.tarefas.show', $id)->with('success', 'Comentário enviado.');
    }

    public function produtividade(Request $request, int $id)
    {
        $contexto = app(AccountContext::class);
        $dados = $request->validate([
            'acao' => ['required', Rule::in(['planejar', 'marcar', 'iniciar', 'pausar'])],
            'versao' => ['required', 'integer'],
            'etapas' => ['nullable', 'string', 'max:10000'],
            'estimativa_minutos' => ['nullable', 'integer', 'min:1', 'max:10080'],
            'etapa_id' => ['required_if:acao,marcar', 'uuid'],
        ]);
        DB::transaction(function () use ($contexto, $dados, $id) {
            $assunto = $this->colaboracao->visiveis($contexto)->lockForUpdate()->findOrFail($id);
            abort_unless($this->produtividade->podeExecutar($contexto, $assunto), 403);
            $this->verificarVersao($assunto, $dados['versao']);
            if ($dados['acao'] === 'planejar') {
                abort_unless($this->colaboracao->podeGerir($contexto, $assunto), 403);
                abort_unless(in_array($assunto->status, ['pendente', 'em_andamento'], true), 403);
                $this->produtividade->planejar($contexto, $assunto, $dados['etapas'] ?? '', $dados['estimativa_minutos'] ?? null);
            } else {
                abort_unless($assunto->status === 'em_andamento', 403);
                match ($dados['acao']) {
                    'marcar' => $this->produtividade->marcar($contexto, $assunto, $dados['etapa_id']),
                    'iniciar' => $this->produtividade->iniciar($contexto, $assunto),
                    'pausar' => $this->produtividade->pausar($contexto, $assunto),
                };
            }
        });

        if ($request->expectsJson()) {
            return response()->json(['mensagem' => 'Trabalho atualizado.', 'html' => $this->show($request, $id)->render()]);
        }

        return redirect()->route('app.tarefas.show', $id)->with('success', 'Trabalho atualizado.');
    }

    public function anexo(int $id, int $registro, int $indice)
    {
        $contexto = app(AccountContext::class);
        $assunto = $this->colaboracao->assunto($contexto, $id);
        $linha = $assunto->registros()->findOrFail($registro);
        $path = $linha->dados['anexos'][$indice] ?? null;
        abort_unless(is_string($path) && str_starts_with($path, 'arquivos/'.$contexto->owner()->id.'/') && ! str_contains($path, '..'), 404);
        abort_unless(Storage::disk('local')->exists($path), 404, 'Este arquivo foi removido de Meus Arquivos.');

        return Storage::disk('local')->download($path, basename($path), ['X-Content-Type-Options' => 'nosniff']);
    }

    public function resumo()
    {
        $contexto = app(AccountContext::class);

        return response()->json(['nao_lidos' => $this->colaboracao->avisos($contexto)->whereNull('lido_em')->count()]);
    }

    private function verificarVersao(ColaboracaoAssunto $assunto, int $versao): void
    {
        if ((int) $assunto->registros()->max('id') !== $versao) {
            throw ValidationException::withMessages(['versao' => 'Este assunto recebeu uma atualização. Reabra a página antes de alterar.']);
        }
    }

    private function pagina(Request $request, string $nome, array $dados)
    {
        $view = 'autenticado.colaboracao.'.$nome;

        return $this->isAjaxRequest($request) ? view($view, $dados)
            : view('autenticado.layouts.app', ['initialView' => $view] + $dados);
    }
}
