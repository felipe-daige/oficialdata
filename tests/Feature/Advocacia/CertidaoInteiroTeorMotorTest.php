<?php

use App\Models\CertidaoPedido;
use App\Models\ConsultaLote;
use App\Models\ConsultaResultado;
use App\Models\User;
use App\Services\Consultas\CertidaoPedidoService;
use Illuminate\Support\Facades\Http;

/**
 * O caminho da certidão de inteiro teor ATRAVÉS DO MOTOR — não a fonte isolada.
 *
 * 🔴 O que este arquivo protege vale R$ 76,98 por pedido. Durante as ~4 h úteis de fila do cartório,
 * `certid/download` responde `612` com "O pedido ainda está com o status 'Em Aberto'". O `612` é
 * classificado como `nao_encontrado`, e `CertidaoPedidoService::conferir()` trata não-sucesso como
 * falha DETERMINÍSTICA: chama `falhar()` e encerra. Aplicado à certidão isso significa encerrar como
 * falha um documento que está sendo emitido, estornar o cliente com o emolumento já gasto e NÃO
 * estornável pelo cartório, e descartar o `numero_pedido` — que é irrecuperável, porque não existe
 * `certid/lista` e o `certid/download` exige o protocolo.
 *
 * Medido em produção em 2026-08-12 no pedido `P26080439871D`.
 */
uses(Illuminate\Foundation\Testing\DatabaseTransactions::class);

beforeEach(function () {
    Http::preventStrayRequests();
    config()->set('consultas.registradores.direta.protocolo.certidao', false);
    config()->set('consultas.registradores.certidao_prazo_inicial_minutos', 30);
    $this->travelTo(\Carbon\CarbonImmutable::parse('2026-10-19 10:00', 'America/Sao_Paulo'));
    config()->set('consultas.infosimples_ativo', true);
    config()->set('consultas.providers.infosimples.token', 'test-token');
    config()->set('consultas.registradores.login', 'conta@oficialdata.com.br');
    config()->set('consultas.registradores.senha', 'segredo');
});

/** Nome único: Pest carrega todos os arquivos no mesmo processo e helper repetido mata a suíte. */
function pedidoCertidaoInteiroTeor(User $user): CertidaoPedido
{
    $clienteId = \DB::table('clientes')->insertGetId([
        'user_id' => $user->id, 'documento' => '97551165000193', 'nome' => 'HIDRATOP',
        'razao_social' => 'HIDRATOP', 'created_at' => now(), 'updated_at' => now(),
    ]);

    $lote = ConsultaLote::create([
        'user_id' => $user->id, 'status' => 'concluido', 'total_participantes' => 1,
    ]);

    ConsultaResultado::create([
        'consulta_lote_id' => $lote->id, 'participante_id' => null, 'cliente_id' => $clienteId,
        'status' => 'sucesso', 'resultado_dados' => ['registradores_certidao' => ['status' => 'Em andamento']],
    ]);

    return CertidaoPedido::create([
        'user_id' => $user->id, 'cliente_id' => $clienteId, 'alvo_tipo' => 'cliente',
        'alvo_documento' => '97551165000193', 'tipo' => 'registradores_certidao',
        'slug_obter' => 'registradores/certid/download', 'estado' => CertidaoPedido::SOLICITADA,
        'correlacao' => ['numero_pedido' => 'P26080439871D'],
        'alvo_contexto' => [
            'matricula' => '10000', 'cartorio' => '1',
            'municipio' => 'Taquaritinga', 'uf' => 'SP',
        ],
        'consulta_lote_id' => $lote->id, 'solicitado_em' => now(),
    ]);
}

it('NÃO falha o pedido enquanto o cartório responde "Em Aberto"', function () {
    $pedido = pedidoCertidaoInteiroTeor(User::factory()->create());

    // A resposta literal medida em produção, 8 min depois de protocolar.
    Http::fake(fn () => Http::response([
        'code' => 612,
        'code_message' => 'A consulta não retornou dados no site ou aplicativo de origem no qual a automação foi executada.',
        'errors' => ["O pedido ainda está com o status 'Em Aberto'."],
        'data' => [],
    ], 200));

    app(CertidaoPedidoService::class)->verificar($pedido->fresh());

    $pedido->refresh();

    // 🔴 O desfecho errado aqui é FALHOU: o cliente seria estornado e o documento pago, perdido.
    expect($pedido->estado)->not->toBe(CertidaoPedido::FALHOU)
        ->and($pedido->estado)->toBe(CertidaoPedido::PROCESSANDO)
        ->and($pedido->estaAberto())->toBeTrue()
        // O protocolo tem que sobreviver: é a única chave para o documento, e a API não tem rota
        // que liste os pedidos de certidão para reencontrá-lo.
        ->and($pedido->correlacao['numero_pedido'])->toBe('P26080439871D');
});

it('reagenda a próxima conferência em vez de pollar de minuto em minuto', function () {
    $pedido = pedidoCertidaoInteiroTeor(User::factory()->create());

    Http::fake(fn () => Http::response([
        'code' => 612, 'code_message' => 'sem dados',
        'errors' => ["O pedido ainda está com o status 'Em Aberto'."], 'data' => [],
    ], 200));

    app(CertidaoPedidoService::class)->verificar($pedido->fresh());

    $pedido->refresh();

    // A cadência é a configurada para a revenda e respeita o expediente, sem herdar a direta 30s.
    expect($pedido->proxima_verificacao_em)->not->toBeNull()
        ->and($pedido->proxima_verificacao_em->equalTo(now()->addMinutes(30)))->toBeTrue();
});

it('arquiva o PDF quando a certidão fica pronta', function () {
    $pedido = pedidoCertidaoInteiroTeor(User::factory()->create());

    Http::fake(function ($request) {
        if (str_contains($request->url(), 'registradores/certid/download')) {
            // Forma real do `200`: só `informacoes_conta` + `site_receipt`. NÃO há campo de
            // documento — o PDF é o próprio site_receipt.
            return Http::response(['code' => 200, 'code_message' => 'ok', 'errors' => [], 'data' => [[
                'informacoes_conta' => ['creditos' => 'R$ 76,86'],
                'site_receipt' => 'https://storage/certidao.pdf',
            ]]], 200);
        }

        // A certidão VERDADEIRA traz o link do validador do ONR; PDF sem ele é retido como
        // provisório (pedido #85 — ver CertidaoDocumentoProvisorioTest).
        return Http::response(pdfComValidador('JEYHQ-AM7UC-JC75G-9VYYL'), 200, ['Content-Type' => 'application/pdf']);
    });

    app(CertidaoPedidoService::class)->verificar($pedido->fresh());

    $pedido->refresh();

    // A URL expira em ~7 dias: guardar o link em vez dos bytes entrega documento morto que já
    // custou emolumento não estornável.
    expect($pedido->estado)->toBe(CertidaoPedido::BAIXADA)
        ->and($pedido->arquivo_path)->not->toBeNull()
        ->and($pedido->concluido_em)->not->toBeNull();
});

it('falha de verdade quando o erro NÃO é "Em Aberto"', function () {
    $pedido = pedidoCertidaoInteiroTeor(User::factory()->create());

    // Ausência real: aqui insistir é queimar R$ 0,20 por conferência para sempre.
    Http::fake(fn () => Http::response([
        'code' => 612, 'code_message' => 'sem dados',
        'errors' => ['Pedido não localizado no site do Registradores.'], 'data' => [],
    ], 200));

    app(CertidaoPedidoService::class)->verificar($pedido->fresh());

    expect($pedido->fresh()->estado)->toBe(CertidaoPedido::FALHOU);
});
