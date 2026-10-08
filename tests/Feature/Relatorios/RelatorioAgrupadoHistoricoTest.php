<?php

use App\Models\ConsultaLote;
use App\Models\RelatorioPedido;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

use function Pest\Laravel\actingAs;

uses(RefreshDatabase::class);

/**
 * Um relatório abre um lote por etapa (identificação, certidões, processos, páginas extras). No
 * histórico isso virava 3 a 6 linhas soltas para UMA compra. Agora o pedido ocupa uma linha só —
 * a do primeiro lote — e as etapas ficam num retrátil dentro dela.
 */
function relHistLote(User $user, ?string $origem = null, ?string $tabId = null): ConsultaLote
{
    return ConsultaLote::create([
        'user_id' => $user->id,
        'plano_id' => null,
        'fontes_selecionadas' => ['cnd_federal'],
        'status' => ConsultaLote::STATUS_FINALIZADO,
        'total_participantes' => 1,
        'creditos_cobrados' => 0,
        'tab_id' => $tabId ?? 'tab-'.uniqid(),
        'origem' => $origem,
    ]);
}

function relHistPedido(User $user, array $lotes): RelatorioPedido
{
    return RelatorioPedido::create([
        'user_id' => $user->id, 'documento' => '00000000000191', 'tipo_pessoa' => 'PJ', 'ufs' => ['DF'],
        'finalidade' => 'Análise de risco.', 'status' => RelatorioPedido::STATUS_PRONTO,
        'etapa' => RelatorioPedido::ETAPA_MONTAGEM, 'preco_cobrado' => 39, 'semaforo' => 'amarelo',
        'dados_identificacao' => ['nome' => 'BANCO DO BRASIL SA'], 'lotes' => $lotes, 'arquivo_path' => 'arquivos/'.$user->id.'/rel.pdf',
    ]);
}

it('um relatório ocupa uma linha só no histórico, com as etapas no retrátil', function () {
    $user = User::factory()->create();
    $avulsa = relHistLote($user);

    $ident = relHistLote($user, ConsultaLote::ORIGEM_RELATORIO);
    $cert1 = relHistLote($user, ConsultaLote::ORIGEM_RELATORIO);
    $cert2 = relHistLote($user, ConsultaLote::ORIGEM_RELATORIO);
    $proc = relHistLote($user, ConsultaLote::ORIGEM_RELATORIO);
    $exp = relHistLote($user, ConsultaLote::ORIGEM_RELATORIO);

    $pedido = relHistPedido($user, [
        'identificacao' => [$ident->id],
        'principal' => [$cert1->id, $cert2->id],
        'processos' => [$proc->id],
        'expansao' => [$exp->id],
    ]);

    $resp = actingAs($user)->get('/app/consulta/historico')->assertOk();
    $ids = collect($resp->viewData('lotes')->items())->pluck('id');

    expect($ids->all())->toEqualCanonicalizing([$avulsa->id, $ident->id]);

    $grupo = $resp->viewData('relatoriosHistorico')[$ident->id];
    expect($grupo['pedido']['id'])->toBe($pedido->id)
        ->and(array_column($grupo['etapas'], 'lote_id'))->toBe([$ident->id, $cert1->id, $cert2->id, $proc->id, $exp->id])
        ->and(array_column($grupo['etapas'], 'rotulo'))->toBe(['Identificação', 'Certidões', 'Certidões', 'Processos', 'Páginas extras']);

    $resp->assertSee('BANCO DO BRASIL SA')
        ->assertSee('5 consultas')
        ->assertSee(route('app.relatorios.baixar', ['id' => $pedido->id]), false)
        ->assertSee('/app/consulta/lote/'.$cert2->id, false);
});

it('relatório de outro usuário não vira linha nem esconde lote alheio', function () {
    $user = User::factory()->create();
    $outro = User::factory()->create();

    $meu = relHistLote($user, ConsultaLote::ORIGEM_RELATORIO);
    $deleA = relHistLote($outro, ConsultaLote::ORIGEM_RELATORIO);
    $deleB = relHistLote($outro, ConsultaLote::ORIGEM_RELATORIO);
    relHistPedido($outro, ['identificacao' => [$deleA->id], 'principal' => [$deleB->id]]);

    // Lote de relatório sem pedido conhecido (pedido apagado) continua visível, como consulta comum.
    $ids = collect(actingAs($user)->get('/app/consulta/historico')->assertOk()->viewData('lotes')->items())->pluck('id');

    expect($ids->all())->toBe([$meu->id]);
});
