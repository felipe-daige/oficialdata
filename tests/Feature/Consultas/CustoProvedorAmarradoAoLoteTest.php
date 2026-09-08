<?php

use App\Jobs\ProcessarConsultaJob;
use App\Services\Consultas\Dto\RespostaProvider;
use App\Services\Provedores\RegistroCustoProvedor;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;

uses(RefreshDatabase::class);

/**
 * O ledger `provedor_custos` precisa saber de QUAL pedido cada real saiu.
 *
 * 🔴 `RegistroCustoProvedor::contexto()` existia desde que o ledger nasceu e ninguém o chamava: em
 * 08/09/2026 as 920 linhas em produção tinham `consulta_lote_id` nulo — 100%. A falha era muda, e
 * cara: sem o vínculo, a trilha do operador não conseguia dizer o que UM pedido custou e mostrava
 * `Fonte::custoCreditos()` (preço de TABELA) na coluna "custo provedor". O lote 570 anunciava
 * R$ 2,00 de custo sobre R$ 0,24 faturados, e margem de −R$ 1,56 numa operação de margem zero.
 */
function jobDoLote(int $loteId): ProcessarConsultaJob
{
    return new ProcessarConsultaJob(
        loteId: $loteId, alvoTipo: 'participante', alvoId: 1, userId: 1,
        tabId: 'tab-x', consultasIncluidas: [], alvo: [], etapas: [],
    );
}

it('amarra o custo do provedor ao lote que o gastou', function () {
    [$loteId] = montarLoteParticipante();
    $job = jobDoLote($loteId);

    // O middleware é o que roda em volta do `handle()` na fila.
    $job->middleware()[0]($job, function () {
        app(RegistroCustoProvedor::class)->registrar(
            'infosimples', 'tribunal/tjrj/processo-eproc', 'tjrj_eproc_processos',
            new RespostaProvider(status: 'nao_encontrado', httpCode: 612, raw: [], billable: true, price: 0.24),
        );
    });

    $linha = DB::table('provedor_custos')->first();

    expect((int) $linha->consulta_lote_id)->toBe($loteId)
        ->and($linha->origem)->toBe('consulta')
        ->and((float) $linha->custo_reais)->toBe(0.24);
});

/**
 * 🔴 O registro é SINGLETON num worker de processo longo. Sem limpar o contexto, o pedido seguinte
 * herdaria o lote deste — atribuir gasto ao pedido errado é pior que não atribuir. E a limpeza tem
 * de sobreviver ao job que estoura, senão a marca cola em tudo que vier depois da falha.
 */
it('larga o lote mesmo quando o job estoura', function () {
    [$loteId] = montarLoteParticipante();
    $job = jobDoLote($loteId);

    try {
        $job->middleware()[0]($job, function () {
            throw new RuntimeException('a fonte caiu no meio');
        });
    } catch (RuntimeException) {
        // O que importa é o que sobrou no registro.
    }

    app(RegistroCustoProvedor::class)->registrar(
        'infosimples', 'x/y', 'cnd_federal',
        new RespostaProvider(status: 'sucesso', httpCode: 200, raw: [], billable: true, price: 0.26),
    );

    expect(DB::table('provedor_custos')->value('consulta_lote_id'))->toBeNull();
});
