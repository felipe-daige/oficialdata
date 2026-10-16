<?php

use App\Jobs\ProcessarConsultaJob;
use App\Models\ProvedorPedidoRepresado;
use App\Models\User;
use App\Notifications\SaldoProvedorEsgotadoAdmin;
use App\Services\Consultas\Cartorio\CotacaoRiDigital;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;

/**
 * "Sem saldo" chega MUDO — e mesmo assim o pedido tem que ir para a fila de crédito, não para o lixo.
 *
 * 🔴 Medido em 2026-08-13, portal em R$ 14,88 contra emolumento de R$ 76,98:
 *
 *     code 600 · code_message "Um erro inesperado ocorreu e será analisado."
 *     errors: []   data: []   billable: false   elapsed 8,6s
 *
 * Nenhuma palavra sobre saldo. E a falta de crédito derruba a tentativa ANTES de qualquer
 * validação: repetindo com a matrícula 21916 — que existe e estava com pedido vigente, ou seja,
 * deveria dar a recusa de duplicidade `620` — veio o mesmo `600`.
 *
 * Foi exatamente isso no lote 302 (faltavam R$ 0,12): três `600` em 54 s, pedido encerrado como
 * falha genérica, cliente estornado e o admin sem saber que precisava depositar. A fila de crédito
 * já existia; ninguém a acionava, porque casar por mensagem não funciona quando não há mensagem.
 *
 * A resposta passa a vir do saldo real (`info-conta`, R$ 0,20, sem emolumento), consultado só no
 * caminho de falha.
 */
uses(\Illuminate\Foundation\Testing\RefreshDatabase::class);

beforeEach(function () {
    Cache::flush();
    config()->set('consultas.infosimples_ativo', true);
    config()->set('consultas.providers.infosimples.base_url', 'https://api.infosimples.com/api/v2/consultas');
    config()->set('consultas.providers.infosimples.token', 'tok');
    config()->set('consultas.registradores.login', 'conta@exemplo.com');
    config()->set('consultas.registradores.senha', 'segredo');
    config()->set('advocacia.fontes_publicas_liberadas', ['registradores_certidao']);

    $this->mock(CotacaoRiDigital::class)
        ->shouldReceive('emolumento')->andReturn(76.98)
        ->shouldReceive('prazoTexto')->andReturn('4 HORA(S) ÚTIL(EIS)')
        ->shouldReceive('municipios')->andReturn(['Taquaritinga']);
});

/** O `600` mudo do pedido + o `info-conta` dizendo quanto há de verdade no portal. */
function fakePedidoMudoComSaldo(float $saldo): void
{
    Http::fake([
        'api.infosimples.com/*/registradores/info-conta*' => Http::response([
            'code' => 200,
            'header' => ['billable' => true, 'price' => '0.2'],
            'errors' => null,
            'data' => [['creditos' => 'R$ '.number_format($saldo, 2, ',', '.'), 'normalizado_creditos' => $saldo]],
        ], 200),
        'api.infosimples.com/*' => Http::response([
            'code' => 600,
            'code_message' => 'Um erro inesperado ocorreu e será analisado.',
            'header' => ['billable' => false, 'price' => '0.0', 'requested_at' => now()->toIso8601String()],
            'errors' => [],
            'data' => [],
        ], 200),
    ]);
}

function pedirCertidao(): array
{
    [$loteId, $participanteId, $userId] = montarLoteParticipante();

    ProcessarConsultaJob::dispatchSync(
        loteId: $loteId, alvoTipo: 'participante', alvoId: $participanteId, userId: $userId,
        tabId: 'tab-test', consultasIncluidas: ['registradores_certidao'],
        alvo: [
            'cnpj' => '19131243000197', 'documento' => '19131243000197',
            'imovel_matricula' => '30000', 'imovel_cartorio' => '1',
            'imovel_municipio' => 'Taquaritinga', 'imovel_uf' => 'SP',
        ],
        etapas: ['Preparando consulta', 'Certidão de inteiro teor'],
    );

    return [$loteId, $userId];
}

it('represa o pedido quando o 600 mudo é falta de caixa nosso', function () {
    fakePedidoMudoComSaldo(14.88);   // o saldo real medido no portal

    [$loteId] = pedirCertidao();

    $represado = ProvedorPedidoRepresado::where('referencia_tipo', 'consulta_lote')->where('referencia_id', $loteId)->first();

    expect($represado)->not->toBeNull()
        ->and($represado->provedor)->toBe(ProvedorPedidoRepresado::PROVEDOR_RI_DIGITAL)
        ->and((float) $represado->custo_estimado)->toBeGreaterThan(0.0);
});

it('avisa o admin por e-mail — é a única pessoa que resolve falta de caixa', function () {
    Notification::fake();
    fakePedidoMudoComSaldo(14.88);

    $admin = User::factory()->create(['is_admin' => true]);

    pedirCertidao();

    Notification::assertSentTo($admin, SaldoProvedorEsgotadoAdmin::class);
});

it('🔴 NÃO represa quando há saldo — falha muda também é falha de verdade', function () {
    // Um `600` com caixa suficiente é outra coisa (origem instável, matrícula inexistente). Represar
    // por engano deixaria o pedido esperando um depósito que ninguém precisa fazer, e o cliente sem
    // documento e sem estorno.
    fakePedidoMudoComSaldo(500.00);

    [$loteId] = pedirCertidao();

    expect(ProvedorPedidoRepresado::where('referencia_tipo', 'consulta_lote')->where('referencia_id', $loteId)->count())->toBe(0);
});

it('não confunde "não sei o saldo" com "sem saldo"', function () {
    // Conta corporativa não expõe crédito: `info-conta` responde sem `normalizado_creditos`.
    Http::fake([
        'api.infosimples.com/*/registradores/info-conta*' => Http::response([
            'code' => 200,
            'header' => ['billable' => true, 'price' => '0.2'],
            'errors' => null,
            'data' => [['creditos' => null, 'normalizado_creditos' => null]],
        ], 200),
        'api.infosimples.com/*' => Http::response([
            'code' => 600,
            'code_message' => 'Um erro inesperado ocorreu e será analisado.',
            'header' => ['billable' => false, 'price' => '0.0'],
            'errors' => [],
            'data' => [],
        ], 200),
    ]);

    [$loteId] = pedirCertidao();

    expect(ProvedorPedidoRepresado::where('referencia_tipo', 'consulta_lote')->where('referencia_id', $loteId)->count())->toBe(0);
});

/**
 * 2026-10-16: toda matrícula pelo caminho PRÓPRIO que falhava gastava R$ 0,20 no `info-conta` da
 * REVENDA (8 vezes em 2 dias) — o saldo de outra conta. O pedido próprio confere o caixa da conta PJ
 * antes do clique (`CaixaOnr`, `SEM_SALDO` do nó); a sonda paga não diz nada sobre ele.
 */
it('falha do caminho próprio não sonda o saldo pago da revenda', function () {
    config()->set('consultas.registradores.direta.protocolo.matricula', true);
    $this->mock(App\Services\Consultas\Cartorio\MatriculaOnrPedidoService::class)
        ->shouldReceive('pedir')->andReturn(new App\Services\Consultas\Dto\RespostaProvider(
            'fatal', 0, ['errors' => ['O desafio do ONR não foi resolvido.'], 'data' => []], 'O desafio do ONR não foi resolvido.',
            billable: false, price: 0.0,
        ));
    fakePedidoMudoComSaldo(1.00);
    [$loteId, $participanteId, $userId] = montarLoteParticipante();

    ProcessarConsultaJob::dispatchSync(
        loteId: $loteId, alvoTipo: 'participante', alvoId: $participanteId, userId: $userId,
        tabId: 'tab-test', consultasIncluidas: ['registradores_matricula'],
        alvo: [
            'cnpj' => '19131243000197', 'documento' => '19131243000197', 'imovel_matricula' => '2791',
            'imovel_cartorio' => '1', 'imovel_municipio' => 'Aiuruoca', 'imovel_uf' => 'MG', 'imovel_finalidade' => '2',
        ],
        etapas: ['Preparando consulta', 'Visualização da matrícula'],
    );

    Http::assertNotSent(fn ($r) => str_contains($r->url(), 'info-conta'));
    expect(ProvedorPedidoRepresado::where('referencia_id', $loteId)->exists())->toBeFalse();
});
