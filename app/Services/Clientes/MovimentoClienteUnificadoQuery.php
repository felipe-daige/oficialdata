<?php

namespace App\Services\Clientes;

use App\Services\Catalogo\NotaItemUnificadoService;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * FONTE ÚNICA de "movimentação por cliente" em todo o sistema: unifica EFD (origem
 * fiscal, não cancelada) + XML deduplicado por chave (EFD vence — a NF-e importada via
 * XML e depois escriturada no SPED não dobra). Consumida pela grade `/app/clientes`
 * (DashboardController::clientes), pelo panorama (ClienteFiscalResumoService), pelo
 * dossiê (ClienteMovimentacaoService), pela listagem PDF (ClienteListagemBuilder) e pelo
 * seletor de alvos da consulta (ConsultaController::getClientes). Antes, cada superfície
 * agregava só `efd_notas.cliente_id` e um cliente só-XML aparecia "sem movimentação".
 *
 * Convenção canônica (a mesma da grade, não reinventar):
 *  - `cliente_id` = DONO da nota (coluna simples, escrita por XmlNotaImporter/DefinirClienteXmlService).
 *  - A perspectiva entrada/saída é a do DONO. No XML, `tipo_nota` é reescrito para o dono
 *    (emit → saída, dest → entrada), então `tipo_nota = 0 ⇒ entrada`, senão saída.
 *  - NÃO unir XML por `emit_cliente_id`/`dest_cliente_id`: divergiria do dono canônico e
 *    dobraria em operação interna (nota entre dois clientes do próprio usuário).
 *  - Dedup: XML só entra quando a chave não existe no EFD fiscal não cancelado do usuário
 *    (mesma regra da grade). NFS-e sem chave (chave nula) nunca casa → entra pelo XML.
 */
final class MovimentoClienteUnificadoQuery
{
    /**
     * Linhas unificadas: `cliente_id`, `tipo_operacao` ('entrada'|'saida'), `valor_total`,
     * `data_emissao`. Base para SUM/COUNT/MIN/MAX no cliente que o chamador precisar.
     */
    public static function base(int $userId): Builder
    {
        return DB::table('efd_notas')
            ->where('user_id', $userId)
            ->where('origem_arquivo', 'fiscal')
            ->where('cancelada', false)
            ->selectRaw('cliente_id, tipo_operacao, valor_total, data_emissao')
            ->unionAll(
                self::semGemeaEfd(DB::table('xml_notas as x'), $userId, 'x')
                    ->where('x.user_id', $userId)
                    ->selectRaw("x.cliente_id, CASE WHEN x.tipo_nota = 0 THEN 'entrada' ELSE 'saida' END as tipo_operacao, x.valor_total, x.data_emissao")
            );
    }

    /**
     * PREDICADO CANÔNICO de dedup "EFD vence na chave": aplica em uma query sobre `xml_notas`
     * (aliás `$xmlAlias`) o filtro que mantém só as notas XML cuja `chave_acesso` NÃO tem gêmea
     * no EFD da `$origem` informada, não cancelada, do mesmo usuário. É a ÚNICA definição desta
     * regra — todas as superfícies (movimento, CFOP/CST, impostos) a reusam para não divergir.
     * `$origem`: 'fiscal' (ICMS/CFOP/movimento) ou 'contribuicoes' (PIS/COFINS). Notas XML com
     * `chave_acesso` NULL nunca casam a gêmea → entram (movimento real de NFS-e sem chave é
     * legítimo; NÃO filtrar por whereNotNull, senão o movimento perderia essas notas). O
     * duplo-count teórico exigiria a MESMA nota null-chave nas duas fontes; as vias de detalhe
     * fiscal (baseCfop/xmlItensSemGemea) leem `xml_notas_itens`, hoje só NF-e (chave presente),
     * então não têm gatilho. Revisitar se a ingestão de itens NFS-e/CT-e for adicionada.
     */
    public static function semGemeaEfd(Builder $xmlQuery, int $userId, string $xmlAlias = 'x', string $origem = 'fiscal'): Builder
    {
        return $xmlQuery
            ->whereNotExists(fn ($sub) => $sub->select(DB::raw(1))
                ->from('efd_notas as e')
                ->whereColumn('e.chave_acesso', "{$xmlAlias}.chave_acesso")
                ->where('e.user_id', $userId)
                ->where('e.origem_arquivo', $origem)
                ->where('e.cancelada', false));
    }

    /**
     * Base source-agnostic de CFOP/CST/valor por cliente: C190 do EFD (fonte canônica de CFOP no
     * EFD) + itens XML (`xml_notas_itens`) das notas sem gêmea EFD fiscal. Uma linha por
     * ocorrência; colunas `cliente_id, cfop (text), cst (text), valor`. Escopo por lista de
     * clientes (um id só = lista de 1). FONTE ÚNICA de CFOP/CST do dossiê E do panorama.
     * NÃO usar para imposto — no EFD o valor de imposto está no C190, no XML no item (eixos
     * diferentes); use xmlItensSemGemea() no eixo certo.
     *
     * @param  array<int,int|string>  $clienteIds
     */
    public static function baseCfop(int $userId, array $clienteIds): Builder
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $clienteIds))));

        $efd = DB::table('efd_notas_consolidados as c')
            ->join('efd_notas as n', 'n.id', '=', 'c.efd_nota_id')
            ->where('n.user_id', $userId)
            ->where('n.origem_arquivo', 'fiscal')
            ->where('n.cancelada', false)
            ->whereIn('n.cliente_id', $ids)
            ->whereNotNull('c.cfop')
            ->selectRaw('n.cliente_id, c.cfop::text as cfop, c.cst_icms as cst, c.valor_operacao as valor');

        $xml = self::semGemeaEfd(
            DB::table('xml_notas_itens as xi')->join('xml_notas as xn', 'xn.id', '=', 'xi.xml_nota_id'),
            $userId,
            'xn'
        )
            ->where('xi.user_id', $userId)
            ->whereIn('xn.cliente_id', $ids)
            ->whereNotNull('xi.cfop')->where('xi.cfop', '<>', '')
            ->selectRaw('xn.cliente_id, xi.cfop::text as cfop, xi.cst_icms as cst, xi.valor_total as valor');

        return DB::query()->fromSub($efd->unionAll($xml), 'm');
    }

    /**
     * Itens XML (`xml_notas_itens`) de um cliente cuja nota NÃO tem gêmea no EFD da `$origem`
     * (dedup no eixo do imposto): 'fiscal' para ICMS (fonte C190), 'contribuicoes' para
     * PIS/COFINS. Devolve o Builder pronto para o chamador somar valor_icms/valor_pis/etc.
     */
    public static function xmlItensSemGemea(int $userId, int $clienteId, string $origem): Builder
    {
        return self::semGemeaEfd(
            DB::table('xml_notas_itens as xi')->join('xml_notas as xn', 'xn.id', '=', 'xi.xml_nota_id'),
            $userId,
            'xn',
            $origem
        )
            ->where('xi.user_id', $userId)
            ->where('xn.cliente_id', $clienteId);
    }

    /**
     * Top produtos (itens) source-agnostic por cliente via a camada canônica
     * NotaItemUnificadoService (dedup por chave, EFD vence — a mesma de /app/bi/catalogo-itens),
     * uma chamada por cliente (N pequeno: clientes de um lote). Keyed por cliente_id.
     *
     * @param  array<int,int|string>  $clienteIds
     * @return array<int, array<int, array{cod_item:string, descricao:string, ncm:?string, valor:float, qtd:int}>>
     */
    public static function produtosPorCliente(int $userId, array $clienteIds, ?int $limite = 10): array
    {
        $svc = app(NotaItemUnificadoService::class);
        $out = [];
        foreach (array_unique(array_map('intval', $clienteIds)) as $id) {
            $out[$id] = self::mapProdutos($svc->itensAgregados($userId, ['cliente_id' => $id, 'fonte' => 'ambas']), $limite);
        }

        return $out;
    }

    /**
     * Top produtos source-agnostic de TODO o acervo do usuário (portfólio, sem escopo de
     * cliente) — versão user-wide para o export de catálogo. Lista plana ordenada por valor.
     *
     * @return array<int, array{cod_item:string, descricao:string, ncm:?string, valor:float, qtd:int}>
     */
    public static function produtosPortfolio(int $userId, ?int $limite = 15): array
    {
        return self::mapProdutos(
            app(NotaItemUnificadoService::class)->itensAgregados($userId, ['fonte' => 'ambas']),
            $limite
        );
    }

    /**
     * Projeção canônica de item (cod_item/descricao/ncm/valor/qtd) — shape único consumido pelo
     * dossiê, panorama e export. Uma cópia só para as três superfícies não divergirem.
     *
     * @param  \Illuminate\Support\Collection<int,array<string,mixed>>  $itens
     * @return array<int, array{cod_item:string, descricao:string, ncm:?string, valor:float, qtd:int}>
     */
    private static function mapProdutos($itens, ?int $limite): array
    {
        return ($limite !== null ? $itens->take($limite) : $itens)
            ->map(fn ($i) => [
                'cod_item' => (string) $i['codigo_item'],
                'descricao' => (string) ($i['descricao'] ?: $i['codigo_item']),
                'ncm' => ($i['ncm'] ?? null) ?: null,
                'valor' => round((float) $i['valor_total'], 2),
                'qtd' => (int) $i['ocorrencias'],
            ])
            ->values()
            ->all();
    }

    /**
     * Agregado por cliente (uma passada). Só devolve clientes COM movimentação; clientes
     * sem nota (EFD nem XML) ficam ausentes do retorno.
     *
     * @param  array<int,int|string>  $clienteIds
     * @return array<int,array{comprado:float,vendido:float,qtd_entrada:int,qtd_saida:int,qtd_notas:int,primeira:?string,ultima:?string}>
     */
    public static function agregadoPorCliente(int $userId, array $clienteIds): array
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $clienteIds))));
        if ($ids === []) {
            return [];
        }

        $rows = DB::query()->fromSub(self::base($userId), 'n')
            ->whereIn('cliente_id', $ids)
            ->groupBy('cliente_id', 'tipo_operacao')
            ->selectRaw('cliente_id, tipo_operacao, COUNT(*) as qtd, COALESCE(SUM(valor_total),0) as valor,
                MIN(data_emissao) as primeira, MAX(data_emissao) as ultima')
            ->get();

        $out = [];
        foreach ($rows as $r) {
            $cid = (int) $r->cliente_id;
            $out[$cid] ??= [
                'comprado' => 0.0, 'vendido' => 0.0,
                'qtd_entrada' => 0, 'qtd_saida' => 0, 'qtd_notas' => 0,
                'primeira' => null, 'ultima' => null,
            ];
            if ($r->tipo_operacao === 'entrada') {
                $out[$cid]['comprado'] += (float) $r->valor;
                $out[$cid]['qtd_entrada'] += (int) $r->qtd;
            } else {
                $out[$cid]['vendido'] += (float) $r->valor;
                $out[$cid]['qtd_saida'] += (int) $r->qtd;
            }
            $out[$cid]['qtd_notas'] += (int) $r->qtd;
            $out[$cid]['primeira'] = self::menorData($out[$cid]['primeira'], $r->primeira);
            $out[$cid]['ultima'] = self::maiorData($out[$cid]['ultima'], $r->ultima);
        }

        return $out;
    }

    /**
     * Total movimentado de UM cliente (qtd de notas + valor, entrada+saída), opcionalmente a partir
     * de `$desde` (YYYY-MM-DD) para janelas como "últimos 12 meses". Mesma base canônica do agregado.
     *
     * @return array{qtd:int, valor:float}
     */
    public static function totalCliente(int $userId, int $clienteId, ?string $desde = null): array
    {
        $q = DB::query()->fromSub(self::base($userId), 'n')->where('cliente_id', $clienteId);
        if ($desde !== null) {
            $q->where('data_emissao', '>=', $desde);
        }
        $row = $q->selectRaw('COUNT(*) as qtd, COALESCE(SUM(valor_total),0) as valor')->first();

        return ['qtd' => (int) ($row->qtd ?? 0), 'valor' => (float) ($row->valor ?? 0)];
    }

    private static function menorData(?string $atual, ?string $nova): ?string
    {
        $nova = $nova ? substr((string) $nova, 0, 10) : null;
        if ($nova === null) {
            return $atual;
        }

        return $atual === null || $nova < $atual ? $nova : $atual;
    }

    private static function maiorData(?string $atual, ?string $nova): ?string
    {
        $nova = $nova ? substr((string) $nova, 0, 10) : null;
        if ($nova === null) {
            return $atual;
        }

        return $atual === null || $nova > $atual ? $nova : $atual;
    }
}
