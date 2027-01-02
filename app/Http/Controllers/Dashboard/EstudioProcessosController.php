<?php

namespace App\Http\Controllers\Dashboard;

use App\Models\Processo;
use App\Models\ProcessoPasta;
use App\Services\Investigacao\ProcessosDaPessoa;
use App\Services\Monitoramento\Estudio\AgendaEstudio;
use App\Services\Monitoramento\Estudio\AtosEstudio;
use App\Services\Monitoramento\Estudio\CalculosEstudio;
use App\Services\Monitoramento\Estudio\CarteiraEstudio;
use App\Services\Monitoramento\Estudio\ListasEstudio;
use App\Support\AccountContext;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class EstudioProcessosController
{
    private const ATO = ['nullable', 'string', 'regex:/^[md]:[0-9]{1,20}$/D'];

    private const DATA = ['date_format:Y-m-d', 'after_or_equal:2000-01-01', 'before_or_equal:2099-12-31'];

    public function __construct(private CarteiraEstudio $carteira, private AtosEstudio $atos) {}

    private function contexto(): AccountContext
    {
        abort_unless(CarteiraEstudio::permitido(), 403);

        return app(AccountContext::class);
    }

    private function conta(): int
    {
        return $this->contexto()->owner()->id;
    }

    private function processo(int $id): int
    {
        $conta = $this->conta();
        abort_unless(Processo::where('user_id', $conta)->whereNull('excluido_em')->whereKey($id)->exists(), 404);

        return $conta;
    }

    private function responsavel(int $id): int
    {
        abort_unless($this->carteira->equipe($this->contexto())->has($id), 422, 'Responsável indisponível nesta equipe.');

        return $id;
    }

    public function index()
    {
        $ctx = $this->contexto();

        return \App\Support\Monitoramento\LeituraProcessos::durante(fn () => response()->view('autenticado.processos.estudio', [
            'dados' => $this->carteira->montar($ctx),
        ])->header('Cache-Control', 'private, no-store'));
    }

    // Preenchimento único. Cotação e confirmação continuam no fluxo de busca por parte.
    public function busca(Request $request)
    {
        $conta = $this->conta();
        $dados = $request->validate(['termo' => ['required', 'string', 'max:90']]);

        return redirect()->route('app.processos.index')->with('estudio_busca_'.$conta, $dados['termo']);
    }

    private function resposta(array $dados)
    {
        return response()->json($dados, options: JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)
            ->header('Cache-Control', 'private, no-store');
    }

    public function resumo()
    {
        return $this->resposta($this->carteira->montar($this->contexto()));
    }

    private const PAGINA = ['integer', 'min:1', 'max:100000'];

    private const FILTROS = [
        'q' => ['nullable', 'string', 'max:200'],
        'origin' => ['nullable', 'string', 'max:600'],
        'court' => ['nullable', 'string', 'max:120'],
        'lawyer' => ['nullable', 'string', 'max:300'],
        'client' => ['nullable', 'string', 'max:600'],
    ];

    public function carteira(Request $request, ListasEstudio $listas)
    {
        $ctx = $this->contexto();
        $dados = $request->validate([
            ...self::FILTROS, 'pagina' => self::PAGINA, 'tamanho' => ['integer', 'between:1,100'],
            'pasta' => ['integer', 'min:-1'], 'fora' => ['integer', 'min:1'],
            // Pessoa da carteira (`ListasEstudio::pessoaDoFiltro` confere a conta) ou "Sem Pessoa".
            'pessoa' => ['nullable', 'string', 'regex:/^(?:(?:cliente|participante):[1-9][0-9]{0,17}|nenhuma)$/D'],
            'status' => ['in:Monitorado,Na carteira,Pausado'], 'ordem' => ['in:latest,client'],
            'tipoBusca' => ['in:Parte,OAB,CPF ou CNPJ,CNJ'], 'origem' => ['in:OAB,CPF,CNPJ,Nome,CNJ'],
            'favoritos' => ['boolean'], 'meta' => ['boolean'], 'seletor' => ['boolean'],
        ]);

        return $this->resposta($listas->carteira($ctx, $dados));
    }

    public function filtros(ListasEstudio $listas)
    {
        $filtros = $listas->opcoes($this->conta());
        $filtros['sources'] = $filtros['sources']->where('total', '>', 0)
            ->map(fn ($f) => array_intersect_key($f, array_flip(['key', 'name', 'type', 'docSuffix', 'coverage'])))->values();

        return $this->resposta($filtros);
    }

    public function fontes(Request $request, ListasEstudio $listas)
    {
        $conta = $this->conta();
        $dados = $request->validate(['tipo' => ['in:oab,people'], 'pagina' => self::PAGINA]);

        return $this->resposta($listas->fontes($conta, $dados['tipo'] ?? 'oab', $dados['pagina'] ?? 1));
    }

    public function calculos(Request $request, CalculosEstudio $calculos)
    {
        $conta = $this->conta();
        $dados = $request->validate([
            'q' => self::FILTROS['q'], 'pagina' => self::PAGINA,
            'situacao' => ['in:todos,processo,rascunho'], 'processo' => ['nullable', 'integer', 'min:1'],
        ]);

        return $this->resposta($calculos->listar($conta, $request->user()->id, $dados));
    }

    public function calculoNovo(Request $request, CalculosEstudio $calculos)
    {
        $conta = $this->conta();
        $dados = $request->validate([
            'fluxo' => ['required', 'in:sentenca,atualizacao'], 'processo' => ['nullable', 'integer', 'min:1'],
        ]);

        return $this->resposta($calculos->novo($conta, $request->user()->id, $dados['fluxo'], $dados['processo'] ?? null));
    }

    public function calculo(Request $request, int $id, CalculosEstudio $calculos)
    {
        return $this->resposta($calculos->abrir($this->conta(), $request->user()->id, $id));
    }

    public function agenda(Request $request, AgendaEstudio $agenda)
    {
        $conta = $this->conta();
        $dados = $request->validate([
            'dia' => self::DATA, 'modo' => ['in:resumo,month,week,list'],
            'tipo' => ['integer', 'between:0,3'], 'responsavel' => ['integer', 'min:1'],
            'situacao' => ['in:open,done'], 'pagina' => self::PAGINA, 'semana' => self::PAGINA,
            'tamanho' => ['integer', 'between:1,100'],
        ]);
        $lista = $agenda->pagina($conta, $dados);

        return $this->resposta($lista + ['cases' => $this->carteira->cabecalhos($conta, collect($lista['tasks'])->pluck('process')->all())]);
    }

    public function compromisso(int $processo, string $id, AgendaEstudio $agenda)
    {
        return $this->resposta($agenda->obter($this->processo($processo), $processo, $id));
    }

    public function gaveta(int $processo, ProcessosDaPessoa $processos, AgendaEstudio $agenda)
    {
        $ctx = $this->contexto();
        $conta = $ctx->owner()->id;
        $item = $processos->daCarteira($conta, $processo, $this->carteira);
        $proximo = $agenda->proximoDoProcesso($conta, $processo);
        $designado = DB::table('processo_estudio_marcas')->where('processo_id', $processo)
            ->where('alvo', 'processo')->value('responsavel_id');
        $responsavel = null;
        if ($idResponsavel = $proximo['owner'] ?? $designado) {
            $equipe = $this->carteira->equipe($ctx);
            $responsavel = $equipe->get($idResponsavel) ?? ($designado ? $equipe->get($designado) : null);
        }
        $anotacao = DB::table('processo_estudio_anotacoes')->where('processo_id', $processo)
            ->orderByDesc('fixada')->orderByRaw('updated_at desc nulls last')->orderByDesc('id')->value('texto');

        return $this->resposta(['item' => $item, 'acompanhamento' => [
            'prazo' => $proximo ? ['titulo' => $proximo['title'], 'data' => $proximo['date'], 'hora' => $proximo['time'] ?: null] : null,
            'responsavel' => $responsavel,
            'anotacao' => $anotacao,
            'novidades' => (int) ($this->atos->pendentes($conta, [$processo])[$processo] ?? 0),
        ]]);
    }

    public function detalhes(Request $request, int $processo, AgendaEstudio $agenda, ListasEstudio $listas, CalculosEstudio $calculos)
    {
        $conta = $this->processo($processo);
        $v = $request->validate(['notas' => self::PAGINA, 'tarefas' => self::PAGINA, 'ato' => self::ATO]);
        $ato = $v['ato'] ?? null;
        $selecionado = $ato ? $this->atos->obter($conta, $processo, $ato) : null;
        $notas = DB::table('processo_estudio_anotacoes')->where('processo_id', $processo)
            ->when($ato, fn ($q) => $q->where('ato', $ato))
            ->orderByDesc('fixada')->orderByDesc('id')
            ->paginate(20, ['id', 'processo_id', 'ato', 'texto', 'fixada', 'updated_at'], 'notas', $v['notas'] ?? 1);
        $modelo = Processo::with('vinculos.ligado:id,user_id,monitorado')->findOrFail($processo);
        $dados = [
            // A chave só aparece onde resolve: a origem mostra só parte dos atos e aceita chave.
            'chave' => [
                'aceita' => $modelo->historicoTruncado() && \Illuminate\Support\Str::contains($modelo->fonte_chave ?? '', ['eproc', 'esaj']),
                'tem' => filled($modelo->eproc_chave),
            ],
            'ligados' => $modelo->vinculos->map(fn ($v) => [
                'id' => $v->ligado?->user_id === $conta ? $v->ligado->id : null, 'numero' => $v->numeroFormatado(),
                'texto' => implode(', ', array_filter([$v->rotulo(), $v->classe, $v->motivo])), 'monitorado' => (bool) $v->ligado?->monitorado,
            ]),
            'acompanhamento' => ['periodo' => (string) Processo::periodoValido($modelo->frequencia_escolhida)],
            'calculoTotal' => $calculos->contar($conta, $request->user()->id, $processo),
            'notes' => $notas->getCollection()->map($this->nota(...)),
            'notePages' => $notas->lastPage(), 'noteTotal' => $notas->total(),
        ] + $agenda->doProcesso($conta, $processo, $v['tarefas'] ?? 1, $ato);
        if ($selecionado) {
            $dados['event'] = $selecionado;
            $dados['previous'] = $this->atos->anterior($conta, $processo, $selecionado['date']);
        } else {
            $dados += $this->carteira->pagina($conta, [$processo]) + ['folders' => $listas->pastas($conta)];
        }

        return $this->resposta($dados);
    }

    private function nota(object $n): array
    {
        return [
            'id' => $n->id, 'process' => $n->processo_id, 'ref' => $n->ato, 'text' => $n->texto,
            'pinned' => $n->fixada, 'date' => \Carbon\Carbon::parse($n->updated_at)->tz(CarteiraEstudio::FUSO)->toDateString(),
        ];
    }

    public function atos(Request $request, ListasEstudio $listas, AgendaEstudio $agenda)
    {
        $ctx = $this->contexto();
        $conta = $ctx->owner()->id;
        $v = $request->validate([
            ...self::FILTROS,
            'processo' => ['nullable', 'required_with:ato', 'integer', 'min:1'],
            'ato' => self::ATO, 'pagina' => self::PAGINA,
            'filtro' => ['in:todas,pendentes,favoritos,notas'], 'channel' => ['in:DJEN,Tribunais'],
            'range' => ['in:Hoje,Últimos 7 dias,Últimos 30 dias'], 'antigos' => ['boolean'], 'contexto' => ['boolean'],
        ]);
        $processo = isset($v['processo']) ? (int) $v['processo'] : null;
        if ($processo) {
            $this->processo($processo);
        }
        if (isset($v['ato'])) {
            return $this->resposta($this->atos->obter($conta, $processo, $v['ato']));
        }
        $opcoes = $processo ? [
            'termo' => CarteiraEstudio::normalizar($v['q'] ?? ''), 'canal' => $v['channel'] ?? null,
            'antigos' => $v['antigos'] ?? false,
        ] : $listas->filtrosAtos($ctx, $v);
        $dados = $this->atos->pagina($conta, $processo, $v['pagina'] ?? 1, $v['filtro'] ?? 'todas', $opcoes);
        if ($request->boolean('contexto')) {
            $dados['tasks'] = $agenda->dosAtos($dados['items']);
            if ($processo) {
                $refs = $dados['items']->pluck('ref');
                $notas = DB::table('processo_estudio_anotacoes')->where('processo_id', $processo)
                    ->whereIn('ato', $refs)->select('id', 'processo_id', 'ato', 'texto', 'fixada', 'updated_at')
                    ->selectRaw('row_number() over (partition by ato order by fixada desc, id desc) as ordem');
                $dados['notes'] = DB::query()->fromSub($notas, 'n')->where('ordem', '<=', 3)
                    ->orderBy('ordem')->get()->map($this->nota(...));
            } else {
                $ids = $dados['items']->pluck('process')->unique()->all();
                $dados += $this->carteira->pagina($conta, $ids, false, $this->atos->pendentes($conta, $ids));
            }
        }

        return $this->resposta($dados);
    }

    public function marcar(Request $request, int $processo)
    {
        $conta = $this->processo($processo);
        $v = $request->validate([
            'ato' => self::ATO,
            'favorito' => ['sometimes', 'boolean'],
            'lido' => ['sometimes', 'boolean'],
            'responsavel_id' => ['sometimes', 'integer', 'min:1'],
        ]);
        if (isset($v['ato'])) {
            $this->atos->obter($conta, $processo, $v['ato']);
            abort_if(isset($v['responsavel_id']), 422);
        } else {
            abort_if(isset($v['lido']), 422);
        }
        if (isset($v['responsavel_id'])) {
            $this->responsavel($v['responsavel_id']);
        }
        $mudancas = array_intersect_key($v, array_flip(['favorito', 'lido', 'responsavel_id']));
        abort_unless($mudancas, 422);
        // Uma leitura simultânea não sobrescreve o favorito nem o responsável.
        DB::table('processo_estudio_marcas')->upsert([[
            'processo_id' => $processo, 'alvo' => $v['ato'] ?? 'processo',
            'created_at' => now(), 'updated_at' => now(), ...$mudancas,
        ]], ['processo_id', 'alvo'], [...array_keys($mudancas), 'updated_at']);

        return response()->noContent();
    }

    public function anotar(Request $request, int $processo)
    {
        $conta = $this->processo($processo);
        $v = $request->validate([
            'id' => ['nullable', 'integer', 'min:1'], 'ato' => self::ATO,
            'texto' => ['required', 'string', 'max:3000'], 'fixada' => ['required', 'boolean'],
        ]);
        $dados = ['texto' => $v['texto'], 'fixada' => $v['fixada'], 'updated_at' => now()];
        $q = DB::table('processo_estudio_anotacoes');
        if ($id = $v['id'] ?? null) {
            abort_unless($q->where('processo_id', $processo)->where('id', $id)->update($dados), 404);
        } else {
            if (isset($v['ato'])) {
                $this->atos->obter($conta, $processo, $v['ato']);
            }
            $id = $q->insertGetId($dados + ['processo_id' => $processo, 'ato' => $v['ato'] ?? null, 'created_at' => now()]);
        }

        return response()->json(['id' => (int) $id, 'date' => now(CarteiraEstudio::FUSO)->toDateString()]);
    }

    public function excluirAnotacao(int $processo, int $id)
    {
        $this->processo($processo);
        abort_unless(DB::table('processo_estudio_anotacoes')->where('processo_id', $processo)->where('id', $id)->delete(), 404);

        return response()->noContent();
    }

    public function agendar(Request $request, int $processo)
    {
        $conta = $this->processo($processo);
        $v = $request->validate([
            'id' => ['nullable', 'integer', 'min:1'], 'ato' => self::ATO,
            'titulo' => ['required', 'string', 'max:110'], 'observacoes' => ['nullable', 'string', 'max:1200'],
            'tipo' => ['required', 'integer', 'between:0,3'], 'responsavel_id' => ['required', 'integer'],
            'data' => ['required', ...self::DATA], 'hora' => ['required', 'date_format:H:i'],
        ]);
        $dados = [
            'titulo' => $v['titulo'], 'observacoes' => $v['observacoes'] ?? null,
            'tipo' => CarteiraEstudio::TIPOS[$v['tipo']], 'responsavel_id' => $this->responsavel($v['responsavel_id']),
            'data' => $v['data'], 'hora' => $v['hora'], 'updated_at' => now(),
        ];
        $q = DB::table('processo_estudio_compromissos');
        if ($id = $v['id'] ?? null) {
            abort_unless($q->where('processo_id', $processo)->where('id', $id)->update($dados), 404);
        } else {
            if (isset($v['ato'])) {
                $this->atos->obter($conta, $processo, $v['ato']);
            }
            $id = $q->insertGetId($dados + ['processo_id' => $processo, 'ato' => $v['ato'] ?? null, 'created_at' => now()]);
        }

        return response()->json(['id' => (int) $id]);
    }

    public function atualizar(Request $request, int $processo, int $id)
    {
        $this->processo($processo);
        $v = $request->validate(['data' => ['sometimes', ...self::DATA], 'concluido' => ['sometimes', 'boolean']]);
        abort_unless($v, 422);
        abort_unless(DB::table('processo_estudio_compromissos')->where('processo_id', $processo)->where('id', $id)
            ->update($v + ['updated_at' => now()]), 404);

        return response()->noContent();
    }

    public function pasta(Request $request)
    {
        $conta = $this->conta();
        $v = $request->validate([
            'id' => ['nullable', 'integer', 'min:1'], 'nome' => ['required', 'string', 'max:120'],
            'cor' => ['required', 'integer', 'between:0,4'], ...$this->regrasMovimento(),
        ]);
        try {
            return DB::transaction(function () use ($conta, $v) {
                $pasta = isset($v['id'])
                    ? ProcessoPasta::where('user_id', $conta)->lockForUpdate()->findOrFail($v['id'])
                    : new ProcessoPasta(['user_id' => $conta, 'criado_por' => $conta]);
                $pasta->nome = $v['nome'];
                $pasta->cor = $v['cor'];
                $pasta->save();
                if (! empty($v['processos'])) {
                    $this->realocar($conta, $v['processos'], $pasta->id, $v['de'] ?? null);
                }

                return response()->json(['id' => $pasta->id, 'name' => $pasta->nome, 'color' => (int) $pasta->cor]);
            });
        } catch (UniqueConstraintViolationException $e) {
            throw ValidationException::withMessages(['nome' => 'Já existe uma pasta com esse nome.']);
        }
    }

    public function excluirPasta(int $id)
    {
        ProcessoPasta::where('user_id', $this->conta())->findOrFail($id)->delete();

        return response()->noContent();
    }

    private function regrasMovimento(): array
    {
        return [
            'processos' => ['array', 'max:1000'],
            'processos.*' => ['integer', 'min:1', 'distinct'],
            'de' => ['nullable', 'integer', 'min:1'],
        ];
    }

    public function mover(Request $request)
    {
        $conta = $this->conta();
        $v = $request->validate([
            ...$this->regrasMovimento(),
            'processos' => ['required', 'array', 'min:1', 'max:1000'],
            'para' => ['present', 'nullable', 'integer', 'min:1'],
        ]);
        DB::transaction(fn () => $this->realocar($conta, $v['processos'], $v['para'], $v['de'] ?? null));

        return response()->noContent();
    }

    /** "Sem Pasta" é a única ação explícita que remove todos os vínculos. */
    private function realocar(int $conta, array $ids, ?int $para, ?int $de): void
    {
        $pastas = ProcessoPasta::where('user_id', $conta);
        $envolvidas = array_unique(array_filter([$de, $para]));
        abort_unless((clone $pastas)->whereKey($envolvidas)->orderBy('id')->lockForUpdate()->get()->count() === count($envolvidas), 404);
        $processos = Processo::where('user_id', $conta)->whereNull('excluido_em')->whereKey($ids)->orderBy('id')->lockForUpdate()->get(['id']);
        abort_unless($processos->count() === count($ids), 404);
        $itens = DB::table('processo_pasta_itens')->whereIn('processo_id', $ids);
        if (! $para) {
            $itens->whereIn('pasta_id', $pastas->select('id'))->delete();

            return;
        }

        if ($de === $para) {
            $de = null;
        }
        if ($de) {
            $itens->where('pasta_id', $de)->delete();
        } else {
            // Em Todos, mover só troca a pasta de quem tem exatamente uma.
            $unicos = (clone $itens)->whereIn('pasta_id', $pastas->select('id'))
                ->groupBy('processo_id')->havingRaw('count(*) = 1')->pluck('processo_id');
            $itens->whereIn('processo_id', $unicos)->whereIn('pasta_id', $pastas->select('id'))->delete();
        }
        DB::table('processo_pasta_itens')->insertOrIgnore(array_map(fn ($id) => [
            'pasta_id' => $para, 'processo_id' => $id, 'created_at' => now(),
        ], $ids));
    }
}
