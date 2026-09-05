<?php

use App\Models\CertidaoPedido;
use App\Models\ConsultaLote;
use App\Models\SaldoTransacao;
use App\Models\User;
use App\Services\Consultas\CertidaoPedidoService;

uses(\Illuminate\Foundation\Testing\RefreshDatabase::class);

/**
 * Estorno do pedido de certidão de 2 etapas (2026-07-31).
 *
 * Até esta data `falhar()` só mudava o estado. A etapa 1 cobra no fechamento do lote — ela devolve
 * `sucesso`, "certidão solicitada, em andamento" —, então quando o tribunal não emitia o cliente
 * ficava sem a certidão E sem o dinheiro. Aconteceu em produção: pedido 2 do lote 267, 6
 * conferências pagas queimadas, nada devolvido.
 *
 * É o que torna o subsistema vendável. As exceções continuam existindo (origem fora, tribunal que
 * não emite, mensagem que muda de texto); o que muda é o PIOR CASO: "espera e recebe de volta" em
 * vez de "paga e perde".
 */
function pedidoFalhavel(array $extra = []): CertidaoPedido
{
    $user = User::factory()->create(['credits' => 0]);
    $lote = ConsultaLote::create([
        'user_id' => $user->id, 'plano_id' => null, 'status' => 'concluido',
        'total_participantes' => 1, 'creditos_cobrados' => 2.00,
        'fontes_selecionadas' => ['certidao_tjms'],
    ]);

    return CertidaoPedido::create(array_merge([
        'user_id' => $user->id,
        'alvo_tipo' => 'participante',
        'alvo_documento' => '12345678901234',
        'tipo' => 'certidao_tjms',
        'slug_obter' => 'tribunal/tjms/obter-certidao',
        'estado' => CertidaoPedido::PROCESSANDO,
        'correlacao' => ['numero_pedido' => '123'],
        'consulta_lote_id' => $lote->id,
        'entrega' => CertidaoPedido::ENTREGA_PROTOCOLO,
        'solicitado_em' => now(),
    ], $extra));
}

/** `falhar()` é privado — o teste exercita pela mesma porta que o sweep usa. */
function forcarFalha(CertidaoPedido $pedido, string $erro = 'Tribunal não emitiu.'): void
{
    $svc = app(CertidaoPedidoService::class);
    $m = new ReflectionMethod($svc, 'falhar');
    $m->setAccessible(true);
    $m->invoke($svc, $pedido, $erro);
}

test('pedido que falha devolve ao saldo o preço da fonte', function () {
    config()->set('advocacia.precos.certidao_tjms', 2.00);
    $pedido = pedidoFalhavel();

    forcarFalha($pedido);

    expect($pedido->fresh()->estado)->toBe(CertidaoPedido::FALHOU)
        ->and((float) $pedido->user->fresh()->credits)->toBe(2.00);

    $tx = SaldoTransacao::where('source_type', CertidaoPedido::class)
        ->where('source_id', $pedido->getKey())->first();

    expect($tx)->not->toBeNull()
        ->and($tx->type)->toBe('consulta_refund')
        ->and((float) $tx->amount)->toBe(2.00)
        ->and($tx->description)->toContain('certidão não emitida');
});

test('estorno é idempotente — o sweep roda everyMinute e não pode pagar duas vezes', function () {
    config()->set('advocacia.precos.certidao_tjms', 2.00);
    $pedido = pedidoFalhavel();

    forcarFalha($pedido);
    forcarFalha($pedido->fresh());
    forcarFalha($pedido->fresh());

    expect((float) $pedido->user->fresh()->credits)->toBe(2.00)
        ->and(SaldoTransacao::where('source_type', CertidaoPedido::class)
            ->where('source_id', $pedido->getKey())->count())->toBe(1);
});

test('pedido sem lote não estorna — sem lote não houve cobrança', function () {
    // Creditar aqui seria inventar dinheiro: o pedido avulso não passou pelo débito do lote.
    config()->set('advocacia.precos.certidao_tjms', 2.00);
    $pedido = pedidoFalhavel(['consulta_lote_id' => null]);

    forcarFalha($pedido);

    expect((float) $pedido->user->fresh()->credits)->toBe(0.00)
        ->and(SaldoTransacao::where('source_id', $pedido->getKey())->count())->toBe(0);
});

test('o valor estornado segue o preço configurado da fonte, não um número fixo', function () {
    config()->set('advocacia.precos.certidao_tjms', 3.50);
    $pedido = pedidoFalhavel();

    forcarFalha($pedido);

    expect((float) $pedido->user->fresh()->credits)->toBe(3.50);
});

test('estorno vale para qualquer caminho de falha, inclusive teto de conferências', function () {
    // `reagendarOuFalhar()` chama `falhar()` quando `tentativas >= maxVerificacoes()`. O estorno
    // mora no `falhar()` justamente para cobrir TODO caminho de morte do pedido, não só um.
    config()->set('advocacia.precos.certidao_tjms', 2.00);
    $pedido = pedidoFalhavel(['tentativas' => 99]);

    forcarFalha($pedido, 'Tribunal não emitiu a certidão dentro da janela de verificação.');

    expect((float) $pedido->user->fresh()->credits)->toBe(2.00)
        ->and($pedido->fresh()->erro)->toContain('janela de verificação');
});
