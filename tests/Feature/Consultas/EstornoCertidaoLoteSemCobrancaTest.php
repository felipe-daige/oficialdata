<?php

use App\Models\CertidaoPedido;
use App\Models\ConsultaLote;
use App\Models\SaldoTransacao;
use App\Models\User;
use App\Services\Consultas\CertidaoPedidoService;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

/*
 * Certidão de duas etapas que falha depois do protocolo devolve o que o LOTE cobrou. O lote a R$ 0
 * (relatório, que devolve pelo próprio pedido, e documento de parceiro isento) não cobrou nada: o preço
 * guardado no pedido é o do cartório, e creditá-lo seria dinheiro que ninguém pagou.
 */

function certidaoQueFalha(string $origem, float $cobrado): array
{
    $user = User::factory()->create(['credits' => 0]);
    $lote = ConsultaLote::create(['user_id' => $user->id, 'status' => ConsultaLote::STATUS_CONCLUIDO, 'total_participantes' => 1,
        'creditos_cobrados' => $cobrado, 'origem' => $origem, 'fontes_selecionadas' => ['registradores_certidao']]);
    $pedido = CertidaoPedido::create(['user_id' => $user->id, 'alvo_tipo' => 'cliente', 'alvo_documento' => '52998224725', 'tipo' => 'registradores_certidao',
        'entrega' => CertidaoPedido::ENTREGA_EMAIL, 'estado' => CertidaoPedido::SOLICITADA, 'tentativas' => 0, 'consulta_lote_id' => $lote->id,
        'alvo_contexto' => ['preco' => ['emolumento' => 77.0, 'total' => 117.38]], 'correlacao' => ['numero_pedido' => 'P26120100001D'],
        'solicitado_em' => now()->subDays(10), 'proxima_verificacao_em' => now()->subMinute()]);

    app(CertidaoPedidoService::class)->verificar($pedido);

    return [$user->fresh(), $pedido->fresh()];
}

it('lote a R$ 0 de relatório ou de parceiro não credita o preço da certidão que falhou', function (string $origem) {
    [$user, $pedido] = certidaoQueFalha($origem, 0.0);

    expect($pedido->estado)->toBe(CertidaoPedido::FALHOU)
        ->and(SaldoTransacao::where('type', 'consulta_refund')->count())->toBe(0)
        ->and((float) $user->credits)->toBe(0.0);
})->with([ConsultaLote::ORIGEM_RELATORIO, ConsultaLote::ORIGEM_PARCEIRO]);

it('lote que cobrou continua devolvendo o valor da certidão que falhou', function () {
    [$user, $pedido] = certidaoQueFalha('web', 117.38);

    expect($pedido->estado)->toBe(CertidaoPedido::FALHOU)->and((float) $user->credits)->toBe(117.38);
});
