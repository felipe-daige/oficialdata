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

    private function base(int $conta, ?int $processo = null, bool $integra = false): Builder
    {
        $processos = Processo::where('user_id', $conta)->whereNull('excluido_em')
            ->when($processo, fn ($q) => $q->whereKey($processo))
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
    public function ultimos(int $conta): Collection
    {
        $q = $this->base($conta)->distinct('ato.processo_id')->orderBy('ato.processo_id');

        return $this->campos($q)
            ->selectRaw('count(*) filter (where caixa and not coalesce(marca.lido, ato.visto)) over (partition by ato.processo_id) as pendentes')
            ->orderByDesc('data')->orderByDesc('ordem')->orderByDesc('ref')->get()->keyBy('processo_id')
            ->map(fn ($linha) => $this->formatar($linha) + ['unread' => (int) $linha->pendentes]);
    }

    public function pagina(int $conta, ?int $processo = null, int $pagina = 1, string $filtro = 'todas'): array
    {
        $q = $this->campos($this->base($conta, $processo))
            ->when(! $processo, fn ($q) => $q->where('caixa', true))
            ->when($filtro === 'pendentes', fn ($q) => $q->whereRaw('NOT coalesce(marca.lido, ato.visto)'))
            ->when($filtro === 'favoritos', fn ($q) => $q->where('marca.favorito', true))
            ->orderByDesc('data')->orderByDesc('ordem')->orderByDesc('ref')->orderByDesc('ato.processo_id')
            ->paginate(self::TAMANHO, ['*'], 'pagina', $pagina);

        return [
            'items' => $q->getCollection()->map($this->formatar(...)),
            'more' => $q->hasMorePages(),
            'pages' => $q->lastPage(),
        ];
    }

    public function obter(int $conta, int $processo, string $ref): array
    {
        $ato = $this->campos($this->base($conta, $processo, true))->where('ref', $ref)->first();
        abort_unless($ato, 404);

        return $this->formatar($ato);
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
