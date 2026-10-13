<?php

namespace App\Http\Controllers\Dashboard;

use App\Http\Controllers\Concerns\RespondeAjax;
use App\Http\Controllers\Controller;
use App\Models\Account;
use App\Models\ColaboracaoAssunto;
use App\Models\ColaboracaoRegistro;
use App\Services\Arquivos\ArquivoUsuarioService;
use App\Services\Colaboracao\ColaboracaoService;
use App\Support\AccountContext;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

class MensagensEquipeController extends Controller
{
    use RespondeAjax;

    public function __construct(private ColaboracaoService $colaboracao, private ArquivoUsuarioService $arquivos) {}

    private function destino(Request $request, AccountContext $contexto): array
    {
        $dados = $request->validate(['pessoa' => ['nullable', 'integer', 'min:1']]);
        $pessoa = isset($dados['pessoa']) ? $this->colaboracao->membros($contexto)->firstWhere('user_id', (int) $dados['pessoa']) : null;
        abort_if(isset($dados['pessoa']) && (! $pessoa || $pessoa->user_id === $contexto->actor()->id), 404);
        $ids = [$contexto->actor()->id, $pessoa?->user_id];
        sort($ids, SORT_NUMERIC);

        return [$pessoa, $pessoa ? 'individual:'.implode(':', $ids) : 'geral'];
    }

    public function index(Request $request)
    {
        $contexto = app(AccountContext::class);
        [$pessoa] = $this->destino($request, $contexto);
        $dados = ['pessoa' => $pessoa, 'somenteLeitura' => $contexto->isReadOnly(),
            'abrir' => $request->has('abrir') ? $request->boolean('abrir') : $pessoa !== null];
        $view = 'autenticado.colaboracao.mensagens';

        return $this->isAjaxRequest($request) ? view($view, $dados)
            : view('autenticado.layouts.app', ['initialView' => $view] + $dados);
    }

    public function dados(Request $request)
    {
        $contexto = app(AccountContext::class);
        [$pessoa, $chave] = $this->destino($request, $contexto);
        $dados = $request->validate([
            'antes' => ['nullable', 'integer', 'min:1'], 'depois' => ['nullable', 'integer', 'min:0'],
            'contatos' => ['nullable', 'boolean'],
            'busca' => ['nullable', 'string', 'max:200'],
            'localizar' => ['nullable', 'integer', 'min:1'],
            'confirmar' => ['nullable', 'array', 'max:50'], 'confirmar.*' => ['integer', 'min:1'],
            'lidos' => ['nullable', 'array', 'max:50'], 'lidos.*' => ['integer', 'min:1'],
        ]);
        $assunto = $this->colaboracao->visiveis($contexto)->where('chat_chave', $chave)->first();
        // Busca e contexto nunca confirmam leitura nem avançam o cursor incremental.
        if ($request->has('busca')) {
            $termo = trim($dados['busca'] ?? '');
            $resultados = $assunto && $termo !== '' ? $assunto->registros()->where('tipo', 'comentario')
                ->whereRaw('strpos(lower(texto), lower(?)) > 0', [$termo])
                ->when(isset($dados['antes']), fn ($q) => $q->where('id', '<', $dados['antes']))
                ->with('autor')->orderByDesc('id')->limit(21)->get() : collect();

            return response()->json([
                'registros' => $this->apresentarLista($resultados->take(20), $contexto),
                'mais' => $resultados->count() > 20,
            ])->header('Cache-Control', 'private, no-store');
        }
        if (isset($dados['localizar'])) {
            abort_unless($assunto, 404);
            $alvo = $assunto->registros()->where('tipo', 'comentario')->findOrFail($dados['localizar']);
            $base = $assunto->registros()->where('tipo', 'comentario')->with('autor');
            $anteriores = (clone $base)->where('id', '<', $alvo->id)->orderByDesc('id')->limit(25)->get()->reverse();
            $seguintes = (clone $base)->where('id', '>=', $alvo->id)->orderBy('id')->limit(26)->get();

            return response()->json([
                'registros' => $this->apresentarLista($anteriores->concat($seguintes), $contexto),
                'alvo' => $alvo->id,
            ])->header('Cache-Control', 'private, no-store');
        }
        $registros = $assunto ? $assunto->registros()->where('tipo', 'comentario')->with('autor')
            ->when(isset($dados['antes']), fn ($q) => $q->where('id', '<', $dados['antes']))->when(isset($dados['depois']), fn ($q) => $q->where('id', '>', $dados['depois']))
            ->orderBy('id', isset($dados['depois']) ? 'asc' : 'desc')->limit(51)->get() : collect();
        $mais = $registros->count() > 50;
        $registros = $registros->take(50);
        $registros = (isset($dados['depois']) ? $registros : $registros->reverse())->values();
        // Só o histórico efetivamente mostrado é lido. Prefetch e aba oculta não enviam este cabeçalho.
        if ($assunto && $request->header('X-Mensagens-Leitura') === '1' && ! $request->headers->has('X-SPA-Prefetch')) {
            $this->colaboracao->avisos($contexto)->where('assunto_id', $assunto->id)
                ->whereIn('registro_id', $registros->pluck('id')->merge($dados['lidos'] ?? []))->whereNull('lido_em')->update(['lido_em' => now()]);
        }
        $idsConfirmar = $registros->where('autor_id', $contexto->actor()->id)->pluck('id')->merge($dados['confirmar'] ?? []);
        $confirmacoes = $assunto && $idsConfirmar->isNotEmpty() ? DB::table('colaboracao_registros as registros')
            ->leftJoin('colaboracao_avisos as avisos', 'avisos.registro_id', '=', 'registros.id')
            ->where('registros.assunto_id', $assunto->id)->where('registros.autor_id', $contexto->actor()->id)
            ->whereIn('registros.id', $idsConfirmar)
            ->selectRaw('registros.id, count(avisos.id) as total, count(avisos.lido_em) as lidos')
            ->groupBy('registros.id')->get()->map(fn ($r) => [
                'id' => $r->id, 'lida' => $r->total > 0 && (int) $r->lidos === (int) $r->total,
            ])->values() : collect();
        $resposta = [
            'confirmacoes' => $confirmacoes,
            'mais' => $mais,
            'registros' => $this->apresentarLista($registros, $contexto),
        ];
        if ($request->boolean('contatos', true)) {
            $resposta += $this->contatos($contexto, $pessoa);
        }

        return response()->json($resposta)->header('Cache-Control', 'private, no-store');
    }

    private function apresentarLista($registros, AccountContext $contexto)
    {
        $ids = $registros->map(fn ($r) => $r->dados['resposta_id'] ?? null)->filter()->unique();
        $citadas = $ids->isEmpty() ? collect() : ColaboracaoRegistro::with('autor')
            ->whereIn('assunto_id', $registros->pluck('assunto_id')->unique())
            ->where('tipo', 'comentario')->whereIn('id', $ids)->get()->keyBy('id');

        return $registros->map(function ($r) use ($citadas, $contexto) {
            $citada = $citadas->get($r->dados['resposta_id'] ?? null);
            $r->setRelation('citada', $citada?->assunto_id === $r->assunto_id ? $citada : null);

            return $this->apresentar($r, $contexto);
        })->values();
    }

    private function apresentar(ColaboracaoRegistro $registro, AccountContext $contexto): array
    {
        $citada = $registro->relationLoaded('citada') ? $registro->getRelation('citada') : (empty($registro->dados['resposta_id']) ? null : ColaboracaoRegistro::with('autor')
            ->where('assunto_id', $registro->assunto_id)->where('tipo', 'comentario')->find($registro->dados['resposta_id']));

        return [
            'citacao' => $citada ? [
                'id' => $citada->id,
                'autor' => $citada->autor ? trim($citada->autor->name.' '.$citada->autor->sobrenome) : 'Membro removido',
                'texto' => mb_substr($citada->texto, 0, 240),
            ] : null,
            'id' => $registro->id, 'propria' => $registro->autor_id === $contexto->actor()->id,
            'autor' => $registro->autor ? trim($registro->autor->name.' '.$registro->autor->sobrenome) : 'Membro removido',
            'texto' => $registro->texto, 'quando' => $registro->created_at->toIso8601String(),
            'anexos' => collect($registro->dados['anexos'] ?? [])->map(fn ($path, $indice) => [
                'nome' => basename($path), 'url' => route('app.tarefas.anexo', [$registro->assunto_id, $registro->id, $indice]),
            ])->values(),
        ];
    }

    private function contatos(AccountContext $contexto, $pessoa): array
    {
        $assuntos = $this->colaboracao->visiveis($contexto)->whereNotNull('chat_chave')
            ->with(['registros' => fn ($q) => $q->where('tipo', 'comentario')->orderByDesc('id')->limit(1)])
            ->get()->keyBy('chat_chave');
        $avisos = $this->colaboracao->avisos($contexto)->whereNull('lido_em')
            ->selectRaw('assunto_id, count(*) as total')->groupBy('assunto_id')->pluck('total', 'assunto_id');
        $contato = function ($key, $id, $nome, $geral = false) use ($assuntos, $avisos) {
            $a = $assuntos->get($key);
            $ultima = $a?->registros->first();

            return ['pessoa' => $id, 'nome' => $nome, 'geral' => $geral,
                'ultima' => $ultima ? mb_substr($ultima->texto, 0, 100) : ($geral ? 'Todos os membros ativos da equipe' : 'Comece uma conversa'),
                'quando' => $ultima?->created_at?->toIso8601String(), 'nao_lidas' => (int) ($avisos[$a?->id] ?? 0)];
        };
        $membros = $this->colaboracao->membros($contexto);
        $colegas = $membros->reject(fn ($m) => $m->user_id === $contexto->actor()->id)
            ->map(function ($m) use ($contexto, $contato) {
                $ids = [$contexto->actor()->id, $m->user_id];
                sort($ids, SORT_NUMERIC);

                return $contato('individual:'.implode(':', $ids), $m->user_id, trim($m->user->name.' '.$m->user->sobrenome));
            })->sortByDesc('quando')->values();

        return [
            'titulo' => $pessoa ? trim($pessoa->user->name.' '.$pessoa->user->sobrenome) : 'Geral da equipe',
            'subtitulo' => $pessoa ? 'Conversa individual · somente vocês dois' : $membros->count().' membros · todos os membros ativos com acesso',
            'contatos' => collect([$contato('geral', null, 'Geral da equipe', true)])->concat($colegas)->values(),
        ];
    }

    public function enviar(Request $request)
    {
        $contexto = app(AccountContext::class);
        abort_if($contexto->isReadOnly(), 403);
        [$pessoa, $chave] = $this->destino($request, $contexto);
        $dados = $request->validate([
            'texto' => ['required', 'string', 'max:10000'],
            'envio_id' => ['nullable', 'uuid'],
            'resposta_id' => ['nullable', 'integer', 'min:1'],
            'anexos' => ['nullable', 'array', 'max:3'],
            'anexos.*' => ['file', 'max:10240', 'mimes:pdf,jpg,jpeg,png,txt,csv,doc,docx,xls,xlsx'],
        ]);
        if (trim($dados['texto']) === '') {
            throw \Illuminate\Validation\ValidationException::withMessages(['texto' => 'Escreva uma mensagem.']);
        }
        // Confirma novamente antes da quota: o primeiro envio pode já ter ocupado todo o espaço disponível.
        if (! empty($dados['envio_id'])) {
            $existente = ColaboracaoRegistro::where('autor_id', $contexto->actor()->id)
                ->where('dados->envio_id', $dados['envio_id'])
                ->whereIn('assunto_id', $this->colaboracao->visiveis($contexto)->where('chat_chave', $chave)->select('id'))->first();
            if ($existente) {
                $existente->setRelation('autor', $contexto->actor());

                return response()->json(['id' => $existente->id, 'registro' => $this->apresentar($existente, $contexto)], 201)
                    ->header('Cache-Control', 'private, no-store');
            }
        }
        $paths = $request->hasFile('anexos') ? $this->arquivos->armazenar($contexto->owner(), $request->file('anexos'), $pessoa !== null) : [];
        try {
            $registro = DB::transaction(function () use ($contexto, $pessoa, $chave, $dados, $paths) {
                // Serializa o primeiro envio para evitar canais duplicados (há também UNIQUE).
                Account::whereKey($contexto->account()->id)->lockForUpdate()->firstOrFail();
                $assunto = ColaboracaoAssunto::firstOrCreate(['account_id' => $contexto->account()->id, 'chat_chave' => $chave], [
                    'tipo' => 'conversa', 'titulo' => $pessoa ? 'Conversa individual' : 'Geral da equipe',
                    'criado_por' => $contexto->actor()->id, 'chat_destinatario_id' => $pessoa?->user_id,
                ]);
                $this->colaboracao->assunto($contexto, $assunto->id);

                // Repetição após perda da resposta HTTP reutiliza a confirmação já persistida.
                if (! empty($dados['envio_id'])) {
                    $existente = $assunto->registros()->where('autor_id', $contexto->actor()->id)
                        ->where('dados->envio_id', $dados['envio_id'])->first();
                    if ($existente) {
                        return $existente;
                    }
                }

                if (! empty($dados['resposta_id']) && ! $assunto->registros()->where('tipo', 'comentario')->whereKey($dados['resposta_id'])->exists()) {
                    throw \Illuminate\Validation\ValidationException::withMessages(['resposta_id' => 'A mensagem citada não pertence a esta conversa.']);
                }

                return $this->colaboracao->registrar($contexto, $assunto, 'comentario', trim($dados['texto']), [
                    'anexos' => $paths, 'envio_id' => $dados['envio_id'] ?? null, 'resposta_id' => $dados['resposta_id'] ?? null,
                ]);
            });
        } catch (\Throwable $e) {
            Storage::disk('local')->delete($paths);
            throw $e;
        }

        if ($paths !== ($registro->dados['anexos'] ?? [])) {
            Storage::disk('local')->delete($paths);
        }

        // A confirmação usa o mesmo contrato da leitura, sem outra busca de histórico.
        $registro->setRelation('autor', $contexto->actor());

        return response()->json(['id' => $registro->id, 'registro' => $this->apresentar($registro, $contexto)], 201)
            ->header('Cache-Control', 'private, no-store');
    }
}
