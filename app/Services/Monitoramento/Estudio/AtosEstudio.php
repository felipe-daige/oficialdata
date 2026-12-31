<?php

namespace App\Services\Monitoramento\Estudio;

use App\Models\Processo;
use App\Models\ProcessoMovimentacao;
use App\Support\Monitoramento\TribunalCnj;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * O mesmo recorte serve à caixa, à última movimentação, à trilha e à validação
 * das escritas. Nunca serializar o processo ou o texto integral de uma carteira.
 */
class AtosEstudio
{
    private const TAMANHO = 100;

    private function base(int $conta, ?int $processo = null, bool $integra = false, ?array $ids = null): Builder
    {
        $processos = Processo::where('user_id', $conta)->whereNull('excluido_em')
            ->when($processo, fn ($q) => $q->whereKey($processo))
            ->when($ids !== null, fn ($q) => $q->whereIntegerInRaw('id', $ids))
            ->select(['id', 'tribunal', 'visto_em', 'monitorado', 'primeira_vez_em', 'monitorado_ate']);

        $mov = ProcessoMovimentacao::query()
            ->joinSub($processos, 'processos', 'processos.id', 'processo_movimentacoes.processo_id')
            // Mesma trava de LinhaDoTempoProcesso::travadas. A leitura de carona
            // não torna o teor acessível, nem por URL direta nem via busca.
            ->where(fn ($q) => $q->where('processos.monitorado', true)
                ->orWhere('tier', ProcessoMovimentacao::TIER_RUIDO)
                ->orWhereNull('detectada_em')->orWhereNull('primeira_vez_em')
                ->orWhereNot(fn ($q) => $q->foraDaCobertura()))
            ->selectRaw("processo_id, 'm:' || processo_movimentacoes.id AS ref, processo_movimentacoes.id as ordem, data, tribunal AS fonte,
                NULL::text AS titulo, NOT historica AND tier IS DISTINCT FROM 'RUIDO' AS caixa,
                (historica OR (visto_em IS NOT NULL AND detectada_em <= visto_em)) IS TRUE AS visto")
            ->selectRaw($integra ? 'texto AS resumo, teor AS corpo' : 'left(texto, 340) AS resumo, null::text AS corpo');

        // Uma mesma publicação pode chegar por duas inscrições. Sua identidade é
        // o número do DJEN dentro do processo, não a primeira OAB ainda ativa.
        $djen = DB::table('djen_comunicacoes as d')
            ->joinSub($processos, 'p', 'p.id', 'd.processo_id')
            ->join('oabs_monitoradas as o', 'o.id', 'd.oab_monitorada_id')
            ->where('o.user_id', $conta)
            ->selectRaw("distinct on (d.processo_id, d.djen_id) d.processo_id, 'd:' || d.djen_id AS ref, d.djen_id as ordem,
                d.data_disponibilizacao AS data, 'DJEN' AS fonte,
                CASE WHEN d.cancelada_em IS NOT NULL OR d.status = 'C'
                    THEN 'Publicação cancelada' ELSE coalesce(nullif(d.tipo, ''), 'Publicação do DJEN') END AS titulo,
                true AS caixa, (d.created_at <= p.visto_em) IS TRUE AS visto")
            ->selectRaw($integra ? 'd.texto AS resumo, d.motivo_cancelamento AS corpo' : 'left(d.texto, 340) AS resumo, null::text AS corpo')
            ->orderBy('d.processo_id')->orderBy('d.djen_id')->orderByRaw('(d.cancelada_em IS NOT NULL) desc')
            ->orderByDesc('d.id');

        return DB::query()->fromSub($mov->toBase()->unionAll($djen), 'ato')
            ->leftJoin('processo_estudio_marcas as marca', fn ($join) => $join
                ->on('marca.processo_id', 'ato.processo_id')->on('marca.alvo', 'ato.ref'));
    }

    private function campos(Builder $q): Builder
    {
        return $q->addSelect('ato.*')->selectRaw('coalesce(marca.lido, ato.visto) AS lido, coalesce(marca.favorito, false) AS favorito');
    }

    /** Último ato por processo, inclusive o histórico. A lista de processos não depende da página da caixa. */
    public function ultimos(int $conta, ?array $ids = null): Collection
    {
        $q = $this->base($conta, ids: $ids)->distinct('ato.processo_id')->orderBy('ato.processo_id');

        return $this->campos($q)
            ->selectRaw('count(*) filter (where caixa and not coalesce(marca.lido, ato.visto)) over (partition by ato.processo_id) as pendentes')
            ->orderByDesc('data')->orderByDesc('ordem')->orderByDesc('ref')->get()->keyBy('processo_id')
            ->map(fn ($linha) => $this->formatar($linha) + ['unread' => (int) $linha->pendentes]);
    }

    /** O filtro ou a página da caixa não deve alterar o total do processo. */
    public function pendentes(int $conta, array $ids): array
    {
        if (! $ids) {
            return [];
        }

        return $this->base($conta, ids: $ids)->where('caixa', true)
            ->whereRaw('not coalesce(marca.lido, ato.visto)')
            ->selectRaw('ato.processo_id, count(*) as quantidade')->groupBy('ato.processo_id')
            ->pluck('quantidade', 'processo_id')->all();
    }

    /** A visão geral usa somente os cinco primeiros pendentes ou, na falta deles, os cinco mais recentes. */
    public function resumo(int $conta): array
    {
        $linhas = $this->ordenar($this->campos($this->base($conta))
            ->where('caixa', true)
            ->selectRaw('count(*) filter (where not coalesce(marca.lido, ato.visto)) over () as pendentes')
            ->orderBy('lido'))->limit(5)->get();
        $pendentes = (int) ($linhas->first()->pendentes ?? 0);

        return [
            'unread' => $pendentes,
            'items' => $linhas->take($pendentes ?: 5)->map(fn ($row) => array_intersect_key(
                $this->formatar($row), array_flip(['process', 'ref', 'date', 'source', 'title', 'feed', 'read', 'star'])
            )),
        ];
    }

    /** Datas visíveis para a ordenação global. Não expõe texto nem antecipa a leitura dos cartões. */
    public function datas(int $conta): Builder
    {
        return $this->base($conta)->selectRaw('ato.processo_id, max(ato.data) as data')->groupBy('ato.processo_id');
    }

    private function ordenar(Builder $q, bool $antigos = false): Builder
    {
        $ordem = $antigos ? 'asc' : 'desc';

        return $q->orderBy('data', $ordem)->orderBy('ordem', $ordem)->orderBy('ref', $ordem)->orderBy('ato.processo_id', $ordem);
    }

    public function pagina(int $conta, ?int $processo = null, int $pagina = 1, string $filtro = 'todas', array $opcoes = []): array
    {
        $q = $this->ordenar($this->campos($this->base($conta, $processo, ids: $opcoes['ids'] ?? null))
            ->when(! $processo, fn ($q) => $q->where('caixa', true))
            ->when($filtro === 'pendentes', fn ($q) => $q->whereRaw('NOT coalesce(marca.lido, ato.visto)'))
            ->when($filtro === 'notas', fn ($q) => $q->whereExists(DB::table('processo_estudio_anotacoes as n')
                ->whereColumn('n.processo_id', 'ato.processo_id')->whereColumn('n.ato', 'ato.ref')))
            ->when($filtro === 'favoritos', fn ($q) => $q->where('marca.favorito', true))
            ->when(isset($opcoes['dias']), fn ($q) => $q->where('data', '>=', now(CarteiraEstudio::FUSO)->subDays($opcoes['dias'])->toDateString()))
            ->when($opcoes['canal'] ?? null, fn ($q, $canal) => $canal === 'DJEN'
                ? $q->where('fonte', 'DJEN')
                : $q->where(fn ($b) => $b->whereNull('fonte')->orWhere('fonte', '!=', 'DJEN'))), $opcoes['antigos'] ?? false);
        $termo = $opcoes['termo'] ?? '';
        if ($termo !== '') {
            // O filtro precisa ver o mesmo texto sem HTML e as mesmas siglas da tela.
            // Percorre só as prévias permitidas e retém no máximo uma página.
            $notas = $processo ? DB::table('processo_estudio_anotacoes')
                ->where('processo_id', $processo)->whereNotNull('ato')
                ->selectRaw("ato, string_agg(texto, ' ' order by id) as texto")->groupBy('ato')->pluck('texto', 'ato') : [];
            $items = [];
            $total = 0;
            $inicio = ($pagina - 1) * self::TAMANHO;
            foreach ($q->cursor() as $linha) {
                $ato = $this->formatar($linha);
                $texto = $ato['title'].$ato['summary'].($opcoes['nomes'][$ato['process']] ?? '').$ato['source']
                    .($opcoes['origens'][$ato['process']] ?? '').($notas[$ato['ref']] ?? '');
                if (! str_contains(CarteiraEstudio::normalizar($texto), $termo)) {
                    continue;
                }
                if ($total++ >= $inicio && count($items) < self::TAMANHO) {
                    $items[] = $ato;
                }
            }

            return ['items' => collect($items), 'total' => $total, 'pages' => max(1, (int) ceil($total / self::TAMANHO)),
                'more' => $total > $inicio + self::TAMANHO];
        }

        $lista = $q->paginate(self::TAMANHO, ['*'], 'pagina', $pagina);

        return [
            'items' => $lista->getCollection()->map($this->formatar(...)),
            'more' => $lista->hasMorePages(),
            'pages' => $lista->lastPage(),
            'total' => $lista->total(),
        ];
    }

    public function obter(int $conta, int $processo, string $ref): array
    {
        $ato = $this->campos($this->base($conta, $processo, true))->where('ref', $ref)->first();
        abort_unless($ato, 404);

        return $this->formatar($ato);
    }

    /** O ato anterior pode estar fora da página da caixa ou da própria caixa. */
    public function anterior(int $conta, int $processo, string $dia): ?array
    {
        $anterior = $this->ordenar($this->campos($this->base($conta, $processo))
            ->where('data', '<', $dia))->first();

        return $anterior ? $this->formatar($anterior) : null;
    }

    private function texto(?string $valor): string
    {
        $texto = preg_replace('~<(?:br\s*/?|/p)>~i', "\n", (string) $valor);

        return trim(html_entity_decode(strip_tags($texto), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
    }

    private function formatar(object $row): array
    {
        $texto = $this->texto($row->resumo);
        $titulo = $row->titulo ?: Str::limit(Str::before($texto, "\n"), 85);

        return [
            'process' => (int) $row->processo_id, 'ref' => $row->ref, 'date' => $row->data,
            'source' => TribunalCnj::sigla($row->fonte ?: 'Tribunal'), 'feed' => (bool) $row->caixa,
            'title' => $titulo ?: 'Movimentação', 'summary' => $texto,
            'body' => $this->texto($row->corpo),
            'read' => (bool) $row->lido, 'star' => (bool) $row->favorito,
        ];
    }
}
