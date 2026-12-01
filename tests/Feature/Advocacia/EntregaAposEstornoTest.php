<?php

use App\Models\CertidaoPedido;
use App\Models\SaldoTransacao;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * O documento que chega DEPOIS de o dinheiro voltar.
 *
 * Aconteceu no pedido #8 (2026-08-13): conferência das 01h37 voltou `608` "Não foi possível
 * realizar o login", o motor tratou como falha terminal e estornou R$ 98,00 — e às 13h32 a certidão
 * foi baixada e entregue. O emolumento de R$ 76,98 já tinha saído do nosso saldo no portal.
 *
 * Decisão do sócio (2026-08-13): **entrega e não recobra**. O cliente leu "o valor voltou
 * integralmente para o seu saldo"; cobrar depois dessa frase é pior que o prejuízo. O que muda é
 * que a perda deixa de ser invisível — vira coluna consultável e log de nível `error`.
 *
 * A causa do `608` já foi corrigida (`Etapa2LoginFalhouTest`) e hoje nenhum caminho AUTOMÁTICO leva
 * um pedido estornado de volta ao `concluir()` (ingestor e quarentena filtram por `ABERTOS`). Isto
 * aqui é a rede: pedido revivido à mão — que foi como o #8 entregou — não pode entregar calado.
 */
uses(\Illuminate\Foundation\Testing\RefreshDatabase::class);

beforeEach(function () {
    // A conferência de cartório só roda no expediente da origem (`ExpedienteCartorio`): fora dele
    // o pedido é reagendado sem chamada. O CI roda de madrugada; o relógio fica num dia útil às 14h.
    $this->travelTo(\Illuminate\Support\Carbon::parse('2026-11-03 14:00', 'America/Sao_Paulo'));
    config()->set('consultas.infosimples_ativo', true);
    config()->set('consultas.providers.infosimples.base_url', 'https://api.infosimples.com/api/v2/consultas');
    config()->set('consultas.providers.infosimples.token', 'tok');
    config()->set('consultas.registradores.login', 'conta@exemplo.com');
    config()->set('consultas.registradores.senha', 'segredo');
});

function pedidoParaEntregar(array $extra = []): CertidaoPedido
{
    [$loteId, $participanteId, $userId] = montarLoteParticipante();

    return CertidaoPedido::create(array_merge([
        'user_id' => $userId,
        'participante_id' => $participanteId,
        'alvo_tipo' => 'participante',
        'alvo_documento' => '19131243000197',
        'tipo' => 'registradores_certidao',
        'slug_obter' => 'registradores/certid/download',
        'estado' => CertidaoPedido::SOLICITADA,
        'correlacao' => ['numero_pedido' => 'P26080508027D'],
        'alvo_contexto' => [
            'matricula' => '21916', 'cartorio' => '1', 'municipio' => 'Taquaritinga', 'uf' => 'SP',
            'preco' => ['emolumento' => 76.98, 'total' => 98.0],
        ],
        'tentativas' => 3,
        'consulta_lote_id' => $loteId,
        'solicitado_em' => now()->subHours(16),
        'proxima_verificacao_em' => now()->subMinute(),
    ], $extra));
}

/** A etapa 2 respondendo com o documento pronto. */
function fakeDownloadPronto(): void
{
    Http::fake([
        'api.infosimples.com/*' => Http::response([
            'code' => 200,
            'code_message' => 'A requisição foi processada com sucesso.',
            'header' => ['billable' => true, 'price' => '0.2', 'requested_at' => now()->toIso8601String()],
            'errors' => null,
            'data' => [['site_receipt' => 'https://exemplo.test/certidao.pdf']],
        ], 200),
        // Certidão verdadeira: com o link do validador. Sem ele o motor retém (pedido #85).
        'exemplo.test/*' => Http::response(pdfComValidador('GP4MD-3MDPV-HEDY6-L6XHN'), 200, ['Content-Type' => 'application/pdf']),
    ]);
}

it('entrega o documento e NÃO recobra quando o valor já tinha voltado', function () {
    $pedido = pedidoParaEntregar();

    // O estorno que a falha terminal fez antes de o pedido ser revivido à mão.
    app(\App\Services\SaldoService::class)->add(
        $pedido->user, 98.00, type: 'consulta_refund',
        description: 'Estorno de R$ 98,00 — certidão não emitida', source: $pedido,
    );

    $saldoAntes = $pedido->user->refresh()->saldo;

    fakeDownloadPronto();
    app(\App\Services\Consultas\CertidaoPedidoService::class)->verificar($pedido);

    $pedido->refresh();

    expect($pedido->estado)->toBe(CertidaoPedido::BAIXADA)
        // 🔴 Nenhum débito novo: quem leu "o valor voltou" não pode ser cobrado depois.
        ->and($pedido->user->refresh()->saldo)->toEqual($saldoAntes)
        // E a perda ficou registrada, em vez de sumir.
        ->and($pedido->entregue_apos_estorno_em)->not->toBeNull();

    // Um único estorno na trilha — a entrega não inventa lançamento nenhum.
    expect(SaldoTransacao::where('source_type', CertidaoPedido::class)
        ->where('source_id', $pedido->id)->count())->toBe(1);
});

it('diz ao cliente, no card, que o documento veio sem nova cobrança', function () {
    $pedido = pedidoParaEntregar();

    // O card do lote que a etapa 1 deixou "Em emissão" — é ele que a conclusão reescreve.
    \App\Models\ConsultaResultado::create([
        'consulta_lote_id' => $pedido->consulta_lote_id,
        'participante_id' => $pedido->participante_id,
        'status' => \App\Models\ConsultaResultado::STATUS_SUCESSO,
        'resultado_dados' => [
            'consultas_realizadas' => ['registradores_certidao'],
            'registradores_certidao' => [
                'status_consulta' => 'EM_EMISSAO',
                'mensagem' => 'Pedido protocolado.',
            ],
        ],
    ]);

    app(\App\Services\SaldoService::class)->add(
        $pedido->user, 98.00, type: 'consulta_refund',
        description: 'Estorno de R$ 98,00 — certidão não emitida', source: $pedido,
    );

    fakeDownloadPronto();
    app(\App\Services\Consultas\CertidaoPedidoService::class)->verificar($pedido);

    $dados = (array) \App\Models\ConsultaResultado::where('consulta_lote_id', $pedido->consulta_lote_id)
        ->first()->resultado_dados;

    // Sem esta frase, o cliente vê um documento que ele "não pagou" aparecer no card e escreve para
    // o suporte perguntando se vai ser cobrado.
    expect($dados['registradores_certidao']['mensagem'] ?? '')->toContain('NÃO houve nova cobrança');
});

it('a entrega normal não marca prejuízo nenhum', function () {
    $pedido = pedidoParaEntregar();

    fakeDownloadPronto();
    app(\App\Services\Consultas\CertidaoPedidoService::class)->verificar($pedido);

    expect($pedido->refresh()->entregue_apos_estorno_em)->toBeNull()
        ->and((string) $pedido->resultado_bloco)->not->toContain('nova cobrança');
});

it('🔴 grita o protocolo quando o pedido morre com o documento pago do outro lado', function () {
    // Não existe `certid/lista`: sem o número no log, o documento comprado com o NOSSO emolumento
    // é irrecuperável — nem por login humano no portal.
    Log::spy();

    $pedido = pedidoParaEntregar(['tentativas' => 99]);

    Http::fake(['api.infosimples.com/*' => Http::response([
        'code' => 612,
        'code_message' => 'A consulta não retornou resultados.',
        'header' => ['billable' => true, 'price' => '0.2'],
        'errors' => [],
        'data' => [],
    ], 200)]);

    app(\App\Services\Consultas\CertidaoPedidoService::class)->verificar($pedido);

    expect($pedido->refresh()->estado)->toBe(CertidaoPedido::FALHOU);

    Log::shouldHaveReceived('error')
        ->withArgs(fn ($mensagem, $contexto = []) => str_contains($mensagem, 'protocolo VIVO')
            && ($contexto['protocolo'] ?? null) === 'P26080508027D'
            && ($contexto['emolumento'] ?? null) === 76.98)
        ->once();
});
