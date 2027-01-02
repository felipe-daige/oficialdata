<?php

namespace App\Services\Monitoramento\Estudio;

use App\Models\Processo;
use App\Services\Monitoramento\AgendaPrazos;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/** Datas de início de prazo, audiências e lançamentos manuais da carteira visível. */
class AgendaEstudio
{
    public function __construct(private AgendaPrazos $agenda) {}

    /**
     * O banco ordena e limita antes de transferir os compromissos. O único texto de
     * uma movimentação que sai daqui é o rótulo de origem produzido por AgendaPrazos.
     */
    private function base(int $conta, ?int $processo = null, bool $detalhe = false): Builder
    {
        $ids = Processo::where('user_id', $conta)->whereNull('excluido_em')
            ->when($processo, fn ($q) => $q->whereKey($processo))->select('id');
        $manuais = DB::table('processo_estudio_compromissos')->whereIn('processo_id', $ids)
            ->selectRaw('id::text as chave, processo_id, ato, titulo, tipo, data, hora, responsavel_id, concluido, false as automatico')
            ->selectRaw($detalhe ? 'observacoes' : 'null::text as observacoes');

        // Mesma janela móvel e mesmos UIDs da agenda exportável. A data de início
        // do prazo não é uma previsão de vencimento.
        $de = now()->subDays(AgendaPrazos::DIAS_ATRAS)->startOfDay();
        $ate = now()->addDays(AgendaPrazos::DIAS_ADIANTE)->endOfDay();
        $prazos = DB::table('processo_movimentacoes')
            ->whereIn('processo_id', $ids)
            ->whereBetween('prazo_inicio_em', [$de->toDateString(), $ate->toDateString()])
            ->selectRaw("'prazo-' || id, processo_id, null::text, 'Prazo começa a correr', 'prazo',
                prazo_inicio_em, null::time, null::bigint, false, true")
            ->selectRaw($detalhe ? 'texto' : 'null::text');

        $linhas = $manuais->unionAll($prazos);
        // A interpretação das datas tolera os formatos inválidos recebidos do tribunal.
        // Só as audiências da janela entram na ordenação, sem baixar os demais extras.
        $audiencias = $this->agenda->audiencias($conta, $de, $ate, true, $processo)
            ->map(fn ($a) => [$a['uid'], $a['processo_id'], $a['acao'], $a['data']->toDateString(), $detalhe ? $a['detalhe'] : null]);
        if ($audiencias->isNotEmpty()) {
            $linhas->unionAll(DB::query()->fromRaw('jsonb_array_elements(?::jsonb) as a(item)', [$audiencias->toJson()])
                ->selectRaw("item->>0, (item->>1)::bigint, null::text, item->>2, 'audiencia',
                    (item->>3)::date, null::time, null::bigint, false, true, item->>4"));
        }

        return DB::query()->fromSub($linhas, 't');
    }

    private function filtros(Builder $q, int $conta, array $dados): Builder
    {
        if (isset($dados['tipo'])) {
            $q->where('t.tipo', CarteiraEstudio::TIPOS[$dados['tipo']]);
        }
        if (isset($dados['responsavel'])) {
            $q->leftJoin('processo_estudio_marcas as m', fn ($j) => $j
                ->on('t.processo_id', 'm.processo_id')->where('m.alvo', 'processo'))
                ->whereRaw('coalesce(t.responsavel_id, m.responsavel_id, ?) = ?', [$conta, $dados['responsavel']]);
        }
        if (isset($dados['situacao'])) {
            $q->where('t.concluido', $dados['situacao'] === 'done');
        }

        return $q;
    }

    private function item(object $t, bool $detalhe = false): array
    {
        $item = [
            'id' => $t->automatico ? $t->chave : (int) $t->chave,
            'process' => $t->processo_id, 'ref' => $t->ato, 'title' => $t->titulo,
            'kind' => array_search($t->tipo, CarteiraEstudio::TIPOS, true),
            'date' => $t->data, 'time' => substr($t->hora ?? '', 0, 5), 'owner' => $t->responsavel_id,
            'auto' => $t->automatico, 'done' => $t->concluido,
        ];
        if ($detalhe) {
            $item['details'] = str_starts_with($t->chave, 'prazo-')
                ? $this->agenda->origem((string) $t->observacoes)
                : $t->observacoes;
        }

        return $item;
    }

    public function obter(int $conta, int $processo, string $id): array
    {
        $t = $this->base($conta, $processo, true)->where('chave', $id)->first();
        abort_unless($t, 404);

        return $this->item($t, true);
    }

    /** O botão do ato aponta para o primeiro compromisso pendente, sem as observações. */
    public function dosAtos(Collection $atos): Collection
    {
        if ($atos->isEmpty()) {
            return collect();
        }
        $pares = $atos->mapWithKeys(fn ($a) => [$a['process'].'/'.$a['ref'] => true]);

        return DB::table('processo_estudio_compromissos')
            ->whereIn('processo_id', $atos->pluck('process')->unique())->whereIn('ato', $atos->pluck('ref')->unique())
            ->where('concluido', false)
            ->selectRaw('distinct on (processo_id, ato) id::text as chave, processo_id, ato, titulo, tipo, data, hora, responsavel_id, concluido, false as automatico')
            ->orderBy('processo_id')->orderBy('ato')->orderBy('data')->orderBy('hora')->orderBy('id')->get()
            ->filter(fn ($t) => isset($pares[$t->processo_id.'/'.$t->ato]))->values()
            ->map(fn ($t) => $this->item($t));
    }

    public function doProcesso(int $conta, int $processo, int $pagina, ?string $ref = null): array
    {
        $lista = $this->base($conta, $processo)
            ->when($ref, fn ($q) => $q->where('ato', $ref))
            ->where(fn ($q) => $q->where('automatico', false)->orWhere('data', '>=', now(CarteiraEstudio::FUSO)->toDateString()))
            ->selectRaw('t.*, count(*) filter (where not concluido) over () as abertos')
            ->orderBy('concluido')->orderByRaw('case when not concluido then data end, data desc, hora nulls first, chave')
            ->paginate(20, ['*'], 'pagina', $pagina);

        return ['tasks' => $lista->getCollection()->map(fn ($t) => $this->item($t)),
            'taskTotal' => $lista->total(), 'openTotal' => (int) ($lista->first()->abertos ?? 0), 'taskPages' => $lista->lastPage()];
    }

    public function proximoDoProcesso(int $conta, int $processo): ?array
    {
        $proximo = $this->base($conta, $processo)
            ->where('concluido', false)->where('data', '>=', today(CarteiraEstudio::FUSO)->toDateString())
            ->orderBy('data')->orderByRaw('hora nulls first, chave')->first();

        return $proximo ? $this->item($proximo) : null;
    }

    /** Semana da Visão geral, calendário, semana completa e lista mensal. */
    public function pagina(int $conta, array $dados = []): array
    {
        $hoje = now(CarteiraEstudio::FUSO)->toDateString();
        $dia = $dados['dia'] ?? $hoje;
        $data = Carbon::parse($dia, CarteiraEstudio::FUSO);
        $modo = $dados['modo'] ?? 'resumo';
        $pagina = $dados['pagina'] ?? 1;
        $tamanho = $dados['tamanho'] ?? 8;
        $base = $this->filtros($this->base($conta), $conta, $dados);
        $ordem = 't.data, t.hora nulls first, t.processo_id, t.chave';

        $primeiro = $modo === 'resumo' || $modo === 'week' ? $data->copy() : $data->copy()->startOfMonth();
        $ultimo = $modo === 'resumo' || $modo === 'week' ? $data->copy() : $data->copy()->endOfMonth();
        if ($modo !== 'list') {
            $primeiro->startOfWeek(Carbon::MONDAY);
            $ultimo->endOfWeek(Carbon::SUNDAY);
        }

        $intervalo = (clone $base)->whereBetween('data', [$primeiro->toDateString(), $ultimo->toDateString()]);
        if ($modo === 'list') {
            $linhas = $intervalo->orderByRaw($ordem)->paginate($tamanho, ['t.*'], 'pagina', $pagina);

            return ['tasks' => $linhas->getCollection()->map(fn ($t) => $this->item($t)),
                'total' => $linhas->total(), 'pages' => $linhas->lastPage()];
        }

        // As células precisam da contagem e das três primeiras cores. As listas
        // do dia e da semana têm paginações independentes, inclusive no celular.
        $numeradas = $intervalo->select('t.*')
            ->selectRaw("row_number() over (partition by data order by $ordem) as no_dia,
                count(*) over (partition by data) as total_dia,
                count(*) filter (where not concluido) over (partition by data) as abertos,
                row_number() over (partition by data, concluido order by $ordem) as por_estado,
                row_number() over (order by $ordem) as na_semana");
        $faixa = [($pagina - 1) * $tamanho + 1, $pagina * $tamanho];
        $semana = $dados['semana'] ?? 1;
        $faixaSemana = [($semana - 1) * 70 + 1, $semana * 70];
        $linhas = DB::query()->fromSub($numeradas, 'n')
            ->where('no_dia', '<=', 3)
            ->orWhere(fn ($q) => $q->where('data', $dia)->whereBetween('no_dia', $faixa))
            ->when($modo !== 'month', fn ($q) => $q->orWhere(fn ($q) => $q->where('concluido', false)->where('por_estado', '<=', 3)))
            ->when($modo === 'week', fn ($q) => $q->orWhereBetween('na_semana', $faixaSemana))
            ->orderBy('na_semana')->get();

        $dias = [];
        $itens = [];
        $doDia = [];
        $daSemana = [];
        foreach ($linhas as $linha) {
            $d = $linha->data;
            $item = $this->item($linha);
            $dias[$d] ??= ['total' => (int) $linha->total_dia, 'open' => (int) $linha->abertos, 'dots' => [], 'cells' => []];
            if (($modo === 'month' || ! $linha->concluido) && count($dias[$d]['dots']) < 3) {
                $dias[$d]['dots'][] = $item['kind'];
            }
            if ($modo === 'month' && $linha->no_dia <= 2) {
                $itens[$item['id']] = $item;
                $dias[$d]['cells'][] = $item['id'];
            }
            if ($d === $dia && $linha->no_dia >= $faixa[0] && $linha->no_dia <= $faixa[1]) {
                $itens[$item['id']] = $item;
                $doDia[] = $item['id'];
            }
            if ($modo === 'week' && $linha->na_semana >= $faixaSemana[0] && $linha->na_semana <= $faixaSemana[1]) {
                $itens[$item['id']] = $item;
                $daSemana[] = $item['id'];
            }
        }
        $proximos = $base->where('t.concluido', false)
            ->when($modo === 'resumo',
                fn ($q) => $q->where(fn ($q) => $q->where('automatico', false)->orWhere('data', '>=', $hoje)),
                fn ($q) => $q->where('data', '>', $dia))
            ->orderByRaw($ordem)->limit($modo === 'resumo' ? 1 : 2)->get(['t.*'])
            ->map(fn ($t) => $this->item($t))->keyBy('id');
        $total = $dias[$dia]['total'] ?? 0;

        return [
            'days' => $dias, 'tasks' => array_values($itens + $proximos->all()),
            'dayTasks' => $doDia, 'weekTasks' => $daSemana, 'next' => $proximos->keys(),
            'total' => $total, 'pages' => max(1, (int) ceil($total / $tamanho)),
            'weekPages' => max(1, (int) ceil(array_sum(array_column($dias, 'total')) / 70)),
        ];
    }
}
