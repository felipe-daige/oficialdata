<?php

namespace App\Services\Api;

use App\Models\CertidaoPedido;
use App\Models\ConsultaLote;
use App\Models\SaldoTransacao;
use App\Models\User;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;

/** Histórico de pedidos, sem contar polling, orçamento ou replay como outra consulta. */
final class ChamadasPortalApi
{
    private function pedidos(User $dono): Builder
    {
        return ConsultaLote::query()->where('user_id', $dono->id)->where('origem', ConsultaLote::ORIGEM_API);
    }

    public function resumo(User $dono): array
    {
        $pedidos = $this->pedidos($dono)->where('created_at', '>=', now()->subDays(30));
        $total = (clone $pedidos)->count();
        $bruto = (float) (clone $pedidos)->sum('creditos_cobrados');
        $estorno = (float) SaldoTransacao::query()->where('user_id', $dono->id)
            ->where('source_type', ConsultaLote::class)->where('type', 'consulta_refund')
            ->whereIn('source_id', (clone $pedidos)->select('id'))->sum('amount');

        return ['consultas' => $total, 'gasto_bruto' => $bruto, 'estornado' => $estorno,
            'gasto_liquido' => max(0, round($bruto - $estorno, 2)), 'dias' => 30];
    }

    public function listar(User $dono, array $filtros): LengthAwarePaginator
    {
        $query = $this->pedidos($dono)
            ->when($filtros['de'] ?? null, fn ($q, $de) => $q->where('created_at', '>=', \Carbon\Carbon::parse($de, 'America/Sao_Paulo')->startOfDay()->utc()))
            ->when($filtros['ate'] ?? null, fn ($q, $ate) => $q->where('created_at', '<', \Carbon\Carbon::parse($ate, 'America/Sao_Paulo')->startOfDay()->addDay()->utc()))
            ->when($filtros['estado'] ?? null, function (Builder $q, string $estado) use ($dono) {
                $abertos = CertidaoPedido::query()->where('user_id', $dono->id)
                    ->whereIn('estado', CertidaoPedido::ABERTOS)->whereNotNull('consulta_lote_id')->select('consulta_lote_id');
                if ($estado === 'em_emissao') {
                    $q->whereIn('id', $abertos);
                } elseif ($estado === 'concluido') {
                    $q->whereIn('status', ConsultaLote::successfulStatuses())->whereNotIn('id', $abertos);
                } else {
                    $q->where('status', $estado);
                }
            })
            ->when($filtros['protocolo'] ?? null, fn ($q, $id) => $q->where('id', $id));
        $catalogo = app(CatalogoApisProprias::class);
        if ($slug = ($filtros['api'] ?? null)) {
            $query->whereJsonContains('fontes_selecionadas', $catalogo->porSlug($slug)?->chaveFonte() ?? '__inexistente__');
        }
        $pagina = $query->orderByDesc('id')->paginate(20)->withQueryString();
        $ids = $pagina->getCollection()->pluck('id');
        $estornos = SaldoTransacao::query()->where('user_id', $dono->id)
            ->where('source_type', ConsultaLote::class)->where('type', 'consulta_refund')->whereIn('source_id', $ids)
            ->selectRaw('source_id, SUM(amount) AS total')->groupBy('source_id')->pluck('total', 'source_id');
        $emEmissao = CertidaoPedido::query()->where('user_id', $dono->id)->whereIn('consulta_lote_id', $ids)
            ->whereIn('estado', CertidaoPedido::ABERTOS)->pluck('consulta_lote_id')->all();
        $nomes = [];
        foreach ($catalogo->todas() as $spec) {
            $nomes[$spec->chaveFonte() ?? ''] = $spec->nome();
        }
        $pagina->through(fn ($lote) => ['protocolo' => $lote->id,
            'nome' => $nomes[((array) $lote->fontes_selecionadas)[0] ?? ''] ?? 'Consulta',
            'estado' => in_array($lote->id, $emEmissao, true) ? 'Em emissão' : ConsultaLote::statusLabel($lote->status),
            'bruto' => (float) $lote->creditos_cobrados,
            'estornado' => (float) ($estornos[$lote->id] ?? 0),
            'preco' => max(0, round((float) $lote->creditos_cobrados - (float) ($estornos[$lote->id] ?? 0), 2)),
            'em' => $lote->created_at]);

        return $pagina;
    }
}
