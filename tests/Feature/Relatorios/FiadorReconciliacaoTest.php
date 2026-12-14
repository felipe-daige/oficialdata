<?php

use App\Jobs\Relatorios\GerarRelatorioJob;
use App\Models\ConsultaResultado;
use App\Models\RelatorioPedido;
use App\Models\User;
use App\Services\Relatorios\ExecutarFiadorLocacao;
use App\Services\Relatorios\RelatorioPedidoService;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Storage;
use Tests\Support\FiadorTeste;

uses(Illuminate\Foundation\Testing\RefreshDatabase::class);

/*
 * R4 com fiador: a matrícula em dúvida tem saída (docs/produtos/relatorios/r4-inquilino.md).
 * `relatorios:reconciliar-cartorio` só lê evidência local: nunca chama provedor nem paga ato.
 */

beforeEach(function () {
    Bus::fake([GerarRelatorioJob::class]);
    Storage::fake('local');
    FiadorTeste::catalogo();
});

if (! function_exists('fiadorProvaNaoPago')) {
    /** O cartório recusou sem ato: a evidência que a reconciliação procura. */
    function fiadorProvaNaoPago($lote): void
    {
        ConsultaResultado::where('consulta_lote_id', $lote->id)->update(['resultado_dados' => [
            'registradores_matricula' => ['status_consulta' => 'INDISPONIVEL', 'mensagem' => 'Cartório recusou'],
            '_fontes_meta' => ['registradores_matricula' => ['billable' => false, 'status' => 'fatal']],
        ]]);
    }

    function fiadorEmConferencia(User $dono, $lote): RelatorioPedido
    {
        $pedido = FiadorTeste::pedidoR4($dono, ['fiador' => ['estado' => ExecutarFiadorLocacao::ESTADO_CONFERENCIA, 'iniciado_em' => now()->subHours(2)->toIso8601String()]],
            [ExecutarFiadorLocacao::LOTES_MATRICULA => [$lote->id]], RelatorioPedido::ETAPA_MONTAGEM);
        $pedido->update(['status' => RelatorioPedido::STATUS_PRONTO]);

        return $pedido->fresh();
    }
}

it('R4 que falhou com a matrícula do fiador em dúvida devolve o resto quando a reconciliação prova o não pagamento', function () {
    $dono = User::factory()->create(['is_admin' => true, 'credits' => 0]);
    $lote = FiadorTeste::loteMatricula($dono, ['status_consulta' => 'EM_EMISSAO']);
    $pedido = FiadorTeste::pedidoR4($dono, [], [ExecutarFiadorLocacao::LOTES_MATRICULA => [$lote->id]]);
    app(RelatorioPedidoService::class)->estornarTotal($pedido, 'falha interna');
    $pedido->update(['status' => RelatorioPedido::STATUS_FALHOU]);
    expect((float) $dono->fresh()->credits)->toBe(68.0);

    fiadorProvaNaoPago($lote);
    $this->artisan('relatorios:reconciliar-cartorio')->assertSuccessful();
    $this->artisan('relatorios:reconciliar-cartorio')->assertSuccessful();

    expect((float) $dono->fresh()->credits)->toBe(90.95)
        ->and($pedido->fresh()->estornado_em)->not->toBeNull();
});

it('fiador em conferência num R4 pronto: não pagamento comprovado devolve a matrícula e a leitura uma vez', function () {
    $dono = User::factory()->create(['is_admin' => true, 'credits' => 0]);
    $lote = FiadorTeste::loteMatricula($dono, ['status_consulta' => 'EM_EMISSAO']);
    $pedido = fiadorEmConferencia($dono, $lote);

    $this->artisan('relatorios:reconciliar-cartorio')->assertSuccessful();
    expect((float) $dono->fresh()->credits)->toBe(0.0);

    fiadorProvaNaoPago($lote);
    $this->artisan('relatorios:reconciliar-cartorio')->assertSuccessful();
    $this->artisan('relatorios:reconciliar-cartorio')->assertSuccessful();

    expect((float) $dono->fresh()->credits)->toBe(37.85)
        ->and(data_get($pedido->fresh()->composicao, 'fiador.reconciliacao'))->toBe('nao_pago');
});

it('fiador em conferência: a matrícula que chega depois fica para baixar e a leitura volta', function () {
    $dono = User::factory()->create(['is_admin' => true, 'credits' => 0]);
    $lote = FiadorTeste::loteMatricula($dono, pdf: true);
    $pedido = fiadorEmConferencia($dono, $lote);

    $this->artisan('relatorios:reconciliar-cartorio')->assertSuccessful();
    $this->artisan('relatorios:reconciliar-cartorio')->assertSuccessful();

    expect(data_get($pedido->fresh()->composicao, 'fiador.reconciliacao'))->toBe('documento_entregue')
        ->and((float) $dono->fresh()->credits)->toBe(14.9)
        ->and(app(RelatorioPedidoService::class)->paraTela($pedido->fresh())['matricula_url'])->not->toBeNull();
    $this->actingAs($dono)->get(route('app.relatorios.matricula', ['id' => $pedido->id]))->assertOk();
});
