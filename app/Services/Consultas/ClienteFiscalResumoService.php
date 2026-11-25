<?php

namespace App\Services\Consultas;

use App\Services\Clientes\MovimentoClienteUnificadoQuery;
use App\Services\Consultas\Fiscal\AgregacaoFiscalHelpers;
use App\Services\Consultas\Fiscal\TopMovimentacaoQuery;
use App\Support\Cfop;
use Illuminate\Support\Facades\DB;

/**
 * Panorama fiscal do LEDGER PRÓPRIO de um cliente (empresa do contador), a partir
 * das notas EFD onde cliente_id = X. entrada = compra da empresa; saida = venda.
 * Emite o shape único compartilhado com ParticipanteFiscalResumoService.
 */
class ClienteFiscalResumoService
{
    use AgregacaoFiscalHelpers;

    public function __construct(private TopMovimentacaoQuery $top) {}

    /**
     * @param  array<int, int>  $clienteIds
     * @param  bool  $todosRelacionamentos  true = relacionamentos sem o teto do panorama
     *                                      (todas as contrapartes, maior→menor volume).
     * @return array<int, array<string, mixed>> keyed por cliente_id
     */
    public function paraClientes(int $userId, array $clienteIds, bool $todosRelacionamentos = false): array
    {
        $ids = array_values(array_unique(array_filter($clienteIds)));
        if ($ids === []) {
            return [];
        }

        // Volume do ledger próprio do cliente — EFD (fiscal) + XML deduplicado por chave (EFD
        // vence). Fonte única compartilhada com a grade /app/clientes e o dossiê; um cliente
        // só-XML antes ficava fora do panorama por só somar efd_notas.
        $agregado = MovimentoClienteUnificadoQuery::agregadoPorCliente($userId, $ids);
        if ($agregado === []) {
            return [];
        }

        // Contrapartes/CFOPs/produtos agora são source-agnostic (EFD C190/participante + XML
        // dedup por chave, EFD vence) — um cliente só-XML enxerga enriquecimento em vez de card
        // vazio. top-notas segue EFD-only (lista das maiores notas escrituradas; XML fora por ora).
        $contraRows = DB::table('efd_notas as n')
            ->join('participantes as p', 'p.id', '=', 'n.participante_id')
            ->where('n.user_id', $userId)
            ->where('n.origem_arquivo', 'fiscal')
            ->where('n.cancelada', false)
            ->whereIn('n.cliente_id', $ids)
            ->whereNotNull('n.participante_id')
            ->groupBy('n.cliente_id', 'n.participante_id', 'p.razao_social', 'n.tipo_operacao')
            ->selectRaw('n.cliente_id, n.participante_id, p.razao_social,
                n.tipo_operacao, COALESCE(SUM(n.valor_total), 0) as valor')
            ->get();

        // Contrapartes do XML (notas cuja chave NÃO está no EFD fiscal — a gêmea escriturada já
        // conta pelo $contraRows). Contraparte = participante do lado NÃO-dono; tipo_nota diz o
        // lado do dono (0=entrada/dono é dest → contraparte emit; 1=saída/dono é emit → dest).
        $xmlContraSub = MovimentoClienteUnificadoQuery::semGemeaEfd(DB::table('xml_notas as xn'), $userId, 'xn')
            ->where('xn.user_id', $userId)
            ->whereIn('xn.cliente_id', $ids)
            ->selectRaw("xn.cliente_id,
                CASE WHEN xn.tipo_nota = 0 THEN xn.emit_participante_id ELSE xn.dest_participante_id END as participante_id,
                CASE WHEN xn.tipo_nota = 0 THEN 'entrada' ELSE 'saida' END as tipo_operacao,
                xn.valor_total as valor");
        $xmlContra = DB::query()->fromSub($xmlContraSub, 'x')
            ->join('participantes as p', 'p.id', '=', 'x.participante_id')
            ->whereNotNull('x.participante_id')
            ->groupBy('x.cliente_id', 'x.participante_id', 'p.razao_social', 'x.tipo_operacao')
            ->selectRaw('x.cliente_id, x.participante_id, p.razao_social, x.tipo_operacao,
                COALESCE(SUM(x.valor), 0) as valor')
            ->get();
        $contraRows = $contraRows->concat($xmlContra);

        $cfops = $this->cfopsUnificados($userId, $ids, $this->panoramaMaximo());
        $produtos = MovimentoClienteUnificadoQuery::produtosPorCliente($userId, $ids, $this->panoramaMaximo());
        $notas = $this->top->notas($userId, 'cliente_id', $ids, $this->panoramaMaximo());

        $acc = [];
        foreach ($agregado as $cid => $a) {
            $acc[$cid] = [
                'total_comprado' => $a['comprado'], 'total_vendido' => $a['vendido'],
                'qtd_entrada' => $a['qtd_entrada'], 'qtd_saida' => $a['qtd_saida'],
                'primeira_nota' => $a['primeira'], 'ultima_nota' => $a['ultima'],
            ];
        }

        $contra = [];
        foreach ($contraRows as $r) {
            $cid = (int) $r->cliente_id;
            $pid = (int) $r->participante_id;
            $contra[$cid][$pid] ??= [
                'nome' => $r->razao_social ?? '-', 'is_propria' => false,
                'valor_entrada' => 0.0, 'valor_saida' => 0.0,
            ];
            if ($r->tipo_operacao === 'entrada') {
                $contra[$cid][$pid]['valor_entrada'] += (float) $r->valor;
            } else {
                $contra[$cid][$pid]['valor_saida'] += (float) $r->valor;
            }
        }

        $out = [];
        foreach ($acc as $cid => $a) {
            $rels = collect($contra[$cid] ?? [])
                ->map(fn (array $e) => [
                    'nome' => $e['nome'],
                    'is_propria' => false,
                    'papel' => $this->papelDe($e['valor_entrada'] > 0, $e['valor_saida'] > 0),
                    'valor_entrada' => round($e['valor_entrada'], 2),
                    'valor_saida' => round($e['valor_saida'], 2),
                ])
                ->sortByDesc(fn ($e) => $e['valor_entrada'] + $e['valor_saida'])
                ->when(! $todosRelacionamentos, fn ($col) => $col->take($this->panoramaMaximo()))
                ->values()
                ->all();

            $out[$cid] = [
                'perspectiva' => 'cliente',
                'papel' => null,
                'total_comprado' => round($a['total_comprado'], 2),
                'total_vendido' => round($a['total_vendido'], 2),
                'qtd_entrada' => $a['qtd_entrada'],
                'qtd_saida' => $a['qtd_saida'],
                'qtd_notas' => $a['qtd_entrada'] + $a['qtd_saida'],
                'primeira_nota' => $a['primeira_nota'],
                'ultima_nota' => $a['ultima_nota'],
                'top_cfops' => $cfops[$cid] ?? [],
                'top_produtos' => $produtos[$cid] ?? [],
                'top_notas_entrada' => $notas[$cid]['entrada'] ?? [],
                'top_notas_saida' => $notas[$cid]['saida'] ?? [],
                'relacionamentos' => $rels,
                'relacionamentos_titulo' => 'Principais contrapartes',
                'empresas_count' => count($contra[$cid] ?? []),
            ];
        }

        return $out;
    }

    /**
     * Top CFOPs por cliente, batched, unificando EFD (C190) + itens XML das notas cuja chave
     * NÃO está no EFD fiscal (dedup "EFD vence"). Espelha a base da dossiê, versão whereIn(ids).
     *
     * @param  array<int,int>  $ids
     * @return array<int, array<int, array{cfop:int, descricao:string, qtd:int, valor:float}>>
     */
    private function cfopsUnificados(int $userId, array $ids, int $limite): array
    {
        return MovimentoClienteUnificadoQuery::baseCfop($userId, $ids)
            ->groupBy('cliente_id', 'cfop')
            ->selectRaw('cliente_id, cfop, COUNT(*) as qtd, COALESCE(SUM(valor),0) as valor')
            ->get()
            ->groupBy('cliente_id')
            ->map(fn ($g) => $g->sortByDesc('valor')->take($limite)
                ->map(fn ($r) => [
                    'cfop' => (int) $r->cfop,
                    'descricao' => Cfop::descricao((string) $r->cfop),
                    'qtd' => (int) $r->qtd,
                    'valor' => round((float) $r->valor, 2),
                ])->values()->all())
            ->all();
    }
}
