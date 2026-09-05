<?php

use App\Models\ProvedorPedidoRepresado;
use App\Models\User;
use App\Notifications\EmissaoRepresadaNotification;
use App\Notifications\SaldoProvedorEsgotadoAdmin;
use App\Services\Consultas\Credito\Contracts\ExecutorRepresado;
use App\Services\Consultas\Credito\FilaCreditoService;
use App\Services\Consultas\Credito\SaldoProvedorDetector;
use App\Services\Consultas\Dto\RespostaProvider;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Notification;

uses(\Illuminate\Foundation\Testing\RefreshDatabase::class);

beforeEach(function () {
    Cache::flush();
    $this->user = User::factory()->create();
});

afterEach(function () {
    ProvedorPedidoRepresado::where('user_id', $this->user->id)->delete();
    $this->user->forceDelete();
});

/** Resposta exata medida em 2026-08-10 no `registradores/matric/pedido` com o portal em R$ 0,00. */
function respostaSemSaldo(): RespostaProvider
{
    return new RespostaProvider('erro_participante', 620, [
        'code' => 620,
        'code_message' => 'O site ou aplicativo de origem emitiu um erro que provavelmente não mudará em breve para esta consulta. Leia-o para saber mais.',
        'errors' => [
            'Não há saldo suficiente para completar essa operação.',
            'Não ocorreu nenhum desconto de créditos da sua conta do Registradores/ONR nesta operação.',
        ],
    ], 'sem saldo', true, 0.28);
}

function respostaProtocolada(string $numero): RespostaProvider
{
    return new RespostaProvider('sucesso', 200, [
        'code' => 200,
        'data' => [['numero_pedido' => $numero]],
    ], null, true, 0.28);
}

/** Executor de teste: nunca sai da máquina, devolve a fila de respostas que o teste programou. */
function executorFake(string $provedor, array $respostas, ?float $saldo = null): ExecutorRepresado
{
    return new class($provedor, $respostas, $saldo) implements ExecutorRepresado
    {
        public array $chamadas = [];

        public function __construct(
            private string $provedor,
            private array $respostas,
            private ?float $saldo,
        ) {}

        public function provedor(): string
        {
            return $this->provedor;
        }

        public function saldoDisponivel(): ?float
        {
            return $this->saldo;
        }

        public function executar(ProvedorPedidoRepresado $pedido): RespostaProvider
        {
            $this->chamadas[] = $pedido->id;

            return array_shift($this->respostas)
                ?? new RespostaProvider('fatal', 0, [], 'sem resposta programada');
        }

        public function numeroPedidoDe(RespostaProvider $resposta): ?string
        {
            $n = trim((string) ($resposta->raw['data'][0]['numero_pedido'] ?? ''));

            return $n === '' ? null : $n;
        }
    };
}

function represar(FilaCreditoService $fila, User $user, string $provedor = 'teste'): ProvedorPedidoRepresado
{
    return $fila->represar(
        provedor: $provedor,
        operacao: 'registradores/matric/pedido',
        user: $user,
        payload: ['matricula' => '123', 'senha' => 'segredo', 'email' => 'a@b.c'],
        descricao: 'Matrícula 123 — 1º RI São Paulo/SP',
        custoEstimado: 22.95,
    );
}

it('reconhece a mensagem medida de saldo insuficiente', function () {
    expect(app(SaldoProvedorDetector::class)->ficouSemCredito(respostaSemSaldo()))->toBeTrue();
});

it('não confunde outro erro 620 com falta de crédito', function () {
    $outro = new RespostaProvider('erro_participante', 620, [
        'code' => 620,
        'errors' => ['A matrícula informada não foi localizada no cartório.'],
    ], null, true, 0.28);

    expect(app(SaldoProvedorDetector::class)->ficouSemCredito($outro))->toBeFalse();
});

it('nunca guarda credencial no payload represado', function () {
    $pedido = represar(app(FilaCreditoService::class), $this->user);

    expect($pedido->payload)->toHaveKey('matricula')
        ->and($pedido->payload)->not->toHaveKey('senha')
        ->and($pedido->payload)->not->toHaveKey('email');
});

it('avisa o usuário e o admin ao represar', function () {
    Notification::fake();
    User::factory()->create(['is_admin' => true]);

    represar(app(FilaCreditoService::class), $this->user);

    Notification::assertSentTo($this->user, EmissaoRepresadaNotification::class);
    Notification::assertSentTimes(SaldoProvedorEsgotadoAdmin::class, 1);
});

it('não repete o aviso de admin dentro da janela', function () {
    Notification::fake();
    User::factory()->create(['is_admin' => true]);

    $fila = app(FilaCreditoService::class);
    represar($fila, $this->user);
    represar($fila, $this->user);

    // Fila de 2 pedidos não pode virar 2 e-mails idênticos: o próximo aviso real seria ignorado.
    Notification::assertSentTimes(SaldoProvedorEsgotadoAdmin::class, 1);
});

it('grava o protocolo e conclui quando o provedor aceita', function () {
    Notification::fake();
    $fila = app(FilaCreditoService::class);
    $fila->registrar(executorFake('teste', [respostaProtocolada('PED-9001')]));

    $pedido = represar($fila, $this->user);
    $r = $fila->processar('teste');

    expect($r['concluidos'])->toBe(1);
    expect($pedido->fresh()->status)->toBe(ProvedorPedidoRepresado::STATUS_CONCLUIDO);
    expect($pedido->fresh()->numero_pedido)->toBe('PED-9001');
});

it('para a rodada no primeiro sem-crédito em vez de queimar chamada paga por pedido', function () {
    Notification::fake();
    $fila = app(FilaCreditoService::class);
    $executor = executorFake('teste', [respostaSemSaldo(), respostaProtocolada('PED-2')]);
    $fila->registrar($executor);

    $a = represar($fila, $this->user);
    $b = represar($fila, $this->user);

    $r = $fila->processar('teste');

    // Só o primeiro foi chamado: o segundo nem chegou a custar.
    expect($executor->chamadas)->toBe([$a->id]);
    expect($r['parou_por_credito'])->toBeTrue();
    expect($r['concluidos'])->toBe(0);
    expect($a->fresh()->status)->toBe(ProvedorPedidoRepresado::STATUS_AGUARDANDO);
    expect($b->fresh()->status)->toBe(ProvedorPedidoRepresado::STATUS_AGUARDANDO);
});

it('não reprocessa pedido já protocolado — a trava contra pagar emolumento duas vezes', function () {
    Notification::fake();
    $fila = app(FilaCreditoService::class);
    $executor = executorFake('teste', [respostaProtocolada('PED-DUP')]);
    $fila->registrar($executor);

    $pedido = represar($fila, $this->user);
    $pedido->update(['numero_pedido' => 'PED-JA-PAGO']);

    $fila->processar('teste');

    expect($executor->chamadas)->toBe([]);
    expect($pedido->fresh()->numero_pedido)->toBe('PED-JA-PAGO');
});

it('marca como falhou o erro que não é de crédito, sem devolver para a fila', function () {
    Notification::fake();
    $fila = app(FilaCreditoService::class);
    $fila->registrar(executorFake('teste', [
        new RespostaProvider('erro_participante', 620, [
            'code' => 620,
            'errors' => ['A matrícula informada não foi localizada no cartório.'],
        ], null, true, 0.28),
    ]));

    $pedido = represar($fila, $this->user);
    $r = $fila->processar('teste');

    expect($r['falhas'])->toBe(1);
    expect($pedido->fresh()->status)->toBe(ProvedorPedidoRepresado::STATUS_FALHOU);
});
