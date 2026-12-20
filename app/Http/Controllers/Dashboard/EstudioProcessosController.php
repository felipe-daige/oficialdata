<?php

namespace App\Http\Controllers\Dashboard;

use App\Models\Processo;
use App\Models\ProcessoPasta;
use App\Services\Monitoramento\Estudio\AtosEstudio;
use App\Services\Monitoramento\Estudio\CarteiraEstudio;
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
        return response()->view('autenticado.processos.estudio', [
            'dados' => $this->carteira->montar($this->contexto()),
        ])->header('Cache-Control', 'private, no-store');
    }

    // Preenchimento único. Cotação e confirmação continuam no fluxo de busca por parte.
    public function busca(Request $request)
    {
        $conta = $this->conta();
        $dados = $request->validate(['termo' => ['required', 'string', 'max:90']]);

        return redirect()->route('app.processos.index')->with('estudio_busca_'.$conta, $dados['termo']);
    }

    public function atos(Request $request)
    {
        $conta = $this->conta();
        $v = $request->validate([
            'processo' => ['nullable', 'required_with:ato', 'integer', 'min:1'],
            'ato' => self::ATO, 'pagina' => ['integer', 'min:1', 'max:100000'],
            'filtro' => ['in:todas,pendentes,favoritos'],
        ]);
        $processo = $v['processo'] ?? null;
        if ($processo) {
            $this->processo($processo);
        }
        $dados = isset($v['ato'])
            ? $this->atos->obter($conta, $processo, $v['ato'])
            : $this->atos->pagina($conta, $processo, $v['pagina'] ?? 1, $v['filtro'] ?? 'todas');

        return response()->json($dados)->header('Cache-Control', 'private, no-store');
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

    /** "Avulsos" é a única ação explícita que remove todos os vínculos. */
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
