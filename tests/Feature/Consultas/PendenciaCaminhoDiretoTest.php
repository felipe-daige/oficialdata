<?php

use App\Models\Cliente;
use App\Models\ConsultaLote;
use App\Models\ConsultaPendencia;
use App\Models\User;
use App\Services\Consultas\Saude\EntregaPendencia;
use App\Services\Consultas\Saude\PendenciaService;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

/**
 * A pendência é do PRODUTO, não do caminho que rodou.
 *
 * 🔴 No lote 573 (2026-09-04) a CND Federal ficou com DUAS pendências: a #21 (`cnd_federal`, do
 * provedor, código 615) e a #23 (`cnd_federal_direta`, aberta quando o reteste saiu pelo robô e
 * ele não emitiu). A #21 entregou às 21:19 e encerrou; a #23 continuou viva, retestando no nó de
 * RPA uma certidão que o cliente já tinha — e nunca encerraria, porque `entregou()` só olhava a
 * própria chave.
 *
 * `pendurar()` é idempotente por (lote, alvo, FONTE), e a fonte gravada era a que EXECUTOU. Como o
 * `CaminhoDiretoResolver` pode trocar o caminho a cada tentativa, o mesmo produto abria uma
 * pendência por porta.
 */
beforeEach(function () {
    $this->user = User::factory()->create();

    $this->cliente = Cliente::create([
        'user_id' => $this->user->id,
        'documento' => '97551165000193',
        'razao_social' => 'ALVO TESTE LTDA',
    ]);

    $this->lote = ConsultaLote::create([
        'user_id' => $this->user->id,
        'status' => ConsultaLote::STATUS_CONCLUIDO,
        'total_participantes' => 1,
        'fontes_selecionadas' => ['cnd_federal'],
        'processado_em' => now(),
    ]);
});

function pendurarFonte(string $fonte): ConsultaPendencia
{
    return app(PendenciaService::class)->pendurar(
        userId: test()->user->id,
        loteId: test()->lote->id,
        fonte: $fonte,
        alvoTipo: 'cliente',
        alvoId: test()->cliente->id,
        alvoDocumento: '97551165000193',
        valorRetido: 0.40,
        codigo: 0,
        mensagem: 'a origem não concluiu',
    );
}

it('pendura o caminho direto sob a chave VENDIDA', function () {
    $pendencia = pendurarFonte('cnd_federal_direta');

    expect($pendencia->fonte)->toBe('cnd_federal');
});

it('os dois caminhos do mesmo produto compartilham UMA pendência', function () {
    pendurarFonte('cnd_federal');
    pendurarFonte('cnd_federal_direta');

    expect(ConsultaPendencia::where('referencia_id', test()->lote->id)->count())->toBe(1);
});

it('não reabre pela via direta uma pendência já entregue pela vendida', function () {
    $pendencia = pendurarFonte('cnd_federal');
    app(PendenciaService::class)->marcarEntregue($pendencia);

    pendurarFonte('cnd_federal_direta');

    expect(ConsultaPendencia::where('referencia_id', test()->lote->id)->count())->toBe(1)
        ->and($pendencia->fresh()->status)->toBe(ConsultaPendencia::STATUS_ENTREGUE);
});

it('a entrega por QUALQUER caminho do par encerra a pendência', function () {
    // O estado exato do lote 573: o robô ficou em `retry` no mapa de erros, a fonte paga entregou.
    $dados = [
        '_fontes_erro' => ['cnd_federal_direta' => ['codigo' => 0, 'status' => 'retry']],
        '_fontes_meta' => [
            'cnd_federal_direta' => ['status' => 'retry'],
            'cnd_federal' => ['status' => 'sucesso'],
        ],
    ];

    expect(EntregaPendencia::entregou($dados, 'cnd_federal'))->toBeTrue();
});

it('falha do robô não conta como entrega da chave vendida', function () {
    // Sem esta leitura do PAR, a pendência gravada como `cnd_federal` não encontraria erro nem meta
    // na própria chave e seria declarada entregue — o e-mail "Resultado disponível" sairia sobre
    // uma certidão que a Receita nunca emitiu.
    $dados = [
        '_fontes_erro' => ['cnd_federal_direta' => ['codigo' => 0, 'status' => 'retry']],
        '_fontes_meta' => ['cnd_federal_direta' => ['status' => 'retry']],
    ];

    expect(EntregaPendencia::entregou($dados, 'cnd_federal'))->toBeFalse();
});

it('fonte sem caminho direto continua lendo só a própria chave', function () {
    $comErro = ['_fontes_erro' => ['cndt' => ['codigo' => 615]], '_fontes_meta' => ['cndt' => ['status' => 'retry']]];
    $entregue = ['_fontes_meta' => ['cndt' => ['status' => 'sucesso']]];

    expect(EntregaPendencia::entregou($comErro, 'cndt'))->toBeFalse()
        ->and(EntregaPendencia::entregou($entregue, 'cndt'))->toBeTrue();
});
