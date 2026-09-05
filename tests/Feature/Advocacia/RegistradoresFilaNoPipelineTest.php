<?php

use App\Jobs\ProcessarConsultaJob;
use App\Models\ConsultaResultado;
use App\Models\ProvedorPedidoRepresado;
use Illuminate\Support\Facades\Http;

/**
 * A conexão que faltava entre as duas metades prontas: a `FilaCreditoService` era testada isolada,
 * mas **nada no caminho de produção a chamava**. Sem isto, o cliente que pedisse matrícula com o
 * nosso portal sem saldo levava erro — e refazia, gastando outra chamada paga que também falharia.
 *
 * Medição que governa estes testes (2026-08-11, `matric/pedido` com portal em R$ 0,00):
 *   code 620, billable, errors[] = ["Não há saldo suficiente...", "Não ocorreu nenhum desconto..."]
 */
uses(\Illuminate\Foundation\Testing\RefreshDatabase::class);

beforeEach(function () {
    config()->set('consultas.infosimples_ativo', true);
    config()->set('consultas.providers.infosimples.base_url', 'https://api.infosimples.com/api/v2/consultas');
    config()->set('consultas.providers.infosimples.token', 'tok');
    config()->set('consultas.registradores.login', 'conta@exemplo.com');
    config()->set('consultas.registradores.senha', 'segredo');
    config()->set('advocacia.fontes_publicas_liberadas', ['registradores_matricula']);

    // A fonte só é aplicável com o emolumento COTADO (guard contra protocolar sem saber o preço).
    // Aqui o alvo do teste é o pipeline, não a raspagem — a cascata real tem cobertura própria em
    // `CotacaoRiDigitalTest`. Sem este duplo, os testes bateriam na página pública de verdade.
    $this->mock(\App\Services\Consultas\Cartorio\CotacaoRiDigital::class)
        ->shouldReceive('emolumento')->andReturn(23.08);
});

function alvoImovelPipeline(): array
{
    return [
        'cnpj' => '19131243000197',
        'documento' => '19131243000197',
        'imovel_matricula' => '21916',
        'imovel_cartorio' => '1',
        'imovel_municipio' => 'Taquaritinga',
        'imovel_uf' => 'SP',
    ];
}

function rodarConsultaMatricula(int $loteId, int $participanteId, int $userId): void
{
    ProcessarConsultaJob::dispatchSync(
        loteId: $loteId, alvoTipo: 'participante', alvoId: $participanteId, userId: $userId,
        tabId: 'tab-test', consultasIncluidas: ['registradores_matricula'], alvo: alvoImovelPipeline(),
        etapas: ['Preparando consulta', 'Matrícula do imóvel'],
    );
}

it('represa o pedido em vez de falhar quando NOSSA conta do portal fica sem crédito', function () {
    [$loteId, $participanteId, $userId] = montarLoteParticipante();

    Http::fake(['api.infosimples.com/*' => Http::response([
        'code' => 620,
        'code_message' => 'Erro da origem',
        'header' => ['billable' => true, 'price' => 0.28],
        'errors' => [
            'Não há saldo suficiente para completar essa operação.',
            'Não ocorreu nenhum desconto de créditos da sua conta do Registradores/ONR nesta operação.',
        ],
        'data' => [],
    ], 200)]);

    rodarConsultaMatricula($loteId, $participanteId, $userId);

    $represado = ProvedorPedidoRepresado::first();
    expect($represado)->not->toBeNull()
        ->and($represado->provedor)->toBe(ProvedorPedidoRepresado::PROVEDOR_RI_DIGITAL)
        ->and($represado->status)->toBe(ProvedorPedidoRepresado::STATUS_AGUARDANDO)
        ->and($represado->operacao)->toBe('registradores/matric/pedido')
        ->and($represado->payload['matricula'])->toBe('21916')
        ->and($represado->descricao)->toContain('Taquaritinga');

    // O card não pode dizer "erro": o pedido do cliente está de pé, quem ficou sem caixa fomos nós.
    $dados = (array) ConsultaResultado::where('consulta_lote_id', $loteId)->first()->resultado_dados;
    expect($dados['registradores_matricula']['status'])->toBe('Em andamento')
        ->and($dados['registradores_matricula']['mensagem'])->toContain('Não é preciso refazer');
});

it('nunca grava credencial no payload represado — ele pode esperar dias no banco', function () {
    [$loteId, $participanteId, $userId] = montarLoteParticipante();

    Http::fake(['api.infosimples.com/*' => Http::response([
        'code' => 620, 'header' => ['billable' => true, 'price' => 0.28],
        'errors' => ['Não há saldo suficiente para completar essa operação.'],
        'data' => [],
    ], 200)]);

    rodarConsultaMatricula($loteId, $participanteId, $userId);

    $payload = ProvedorPedidoRepresado::first()->payload;
    expect($payload)->not->toHaveKey('senha')
        ->and($payload)->not->toHaveKey('email')
        ->and($payload)->not->toHaveKey('token')
        ->and(json_encode($payload))->not->toContain('segredo');
});

/**
 * `620` é o MESMO código de cartório fora do ar. Represar por código transformaria toda instabilidade
 * da origem em "aguardando depósito", e o admin perseguiria um caixa que nunca acabou.
 */
it('não represa outro erro 620 que não fala de saldo', function () {
    [$loteId, $participanteId, $userId] = montarLoteParticipante();

    Http::fake(['api.infosimples.com/*' => Http::response([
        'code' => 620, 'header' => ['billable' => true, 'price' => 0.28],
        'errors' => ['O cartório está temporariamente indisponível.'],
        'data' => [],
    ], 200)]);

    rodarConsultaMatricula($loteId, $participanteId, $userId);

    expect(ProvedorPedidoRepresado::count())->toBe(0);
});

/**
 * Sem protocolo não existe etapa 2. Criar o `CertidaoPedido` no caminho represado deixaria uma
 * máquina de estados girando atrás de um `numero_pedido` que nunca foi emitido.
 */
it('não abre pedido de 2 etapas para consulta represada', function () {
    [$loteId, $participanteId, $userId] = montarLoteParticipante();

    Http::fake(['api.infosimples.com/*' => Http::response([
        'code' => 620, 'header' => ['billable' => true, 'price' => 0.28],
        'errors' => ['Não há saldo suficiente para completar essa operação.'],
        'data' => [],
    ], 200)]);

    rodarConsultaMatricula($loteId, $participanteId, $userId);

    expect(\App\Models\CertidaoPedido::count())->toBe(0)
        ->and(ProvedorPedidoRepresado::count())->toBe(1);
});

it('protocola normalmente quando há saldo — o caminho feliz não passa pela fila', function () {
    [$loteId, $participanteId, $userId] = montarLoteParticipante();

    Http::fake(['api.infosimples.com/*' => Http::response([
        'code' => 200,
        'header' => ['billable' => true, 'price' => 0.28],
        'data' => [[
            'numero_pedido' => 'VM030132758',
            'informacoes_conta' => ['normalizado_creditos' => 1.92],
        ]],
    ], 200)]);

    rodarConsultaMatricula($loteId, $participanteId, $userId);

    expect(ProvedorPedidoRepresado::count())->toBe(0)
        ->and(\App\Models\CertidaoPedido::count())->toBe(1);
});
