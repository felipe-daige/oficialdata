<?php

use App\Models\CertidaoPedido;
use App\Models\ConsultaLote;
use App\Models\ConsultaResultado;
use App\Models\User;
use App\Services\Consultas\CertidaoPedidoService;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;

/**
 * Lote 801 (2026-09-29): as cíveis do eproc de uma empresa com processos ficaram "Em andamento" por
 * horas — o TJSP declara até 5 dias úteis — e o card só dizia "você será avisado". O cliente não
 * sabia se alguém estava olhando nem até quando esperar. A cada conferência sem PDF, o card passa a
 * dizer quando é a próxima e até quando o tribunal tem para emitir.
 */
uses(Illuminate\Foundation\Testing\DatabaseTransactions::class);

beforeEach(function () {
    config()->set('consultas.providers.eproc_certidoes.portais.tjsp', 'https://certidoes.tjsp.jus.br');
    config()->set('consultas.providers.eproc_certidoes.pausa_ms', 0);
    config()->set('advocacia.fontes_publicas_liberadas', ['certidao_tjsp', 'certidao_tjsp_direta']);
});

it('🟢 conferência sem PDF escreve no card a próxima conferência e o prazo do TJSP', function () {
    // Terça, 29/09/2026, 07:12 em São Paulo — o horário real do lote 801.
    $this->travelTo(Carbon::parse('2026-09-29 10:12:00', 'UTC'));
    // Certidão ainda não emitida: o portal devolve o formulário de download (HTML), não o PDF.
    Http::fake(fn () => Http::response('<html><form action="/certidao/download"></form></html>', 200));

    $user = User::factory()->create();
    $cid = \DB::table('clientes')->insertGetId([
        'user_id' => $user->id, 'documento' => '07298800000180', 'nome' => 'ATVOS',
        'razao_social' => 'ATVOS', 'created_at' => now(), 'updated_at' => now(),
    ]);
    $lote = ConsultaLote::create(['user_id' => $user->id, 'status' => 'concluido', 'total_participantes' => 1]);
    $resultado = ConsultaResultado::create([
        'consulta_lote_id' => $lote->id, 'cliente_id' => $cid, 'status' => 'sucesso',
        'resultado_dados' => ['certidao_tjsp_direta' => [
            'status' => 'Em andamento', 'certidao_codigo' => '2678940', 'mensagem' => 'Certidão solicitada.',
        ]],
    ]);
    $pedido = CertidaoPedido::create([
        'user_id' => $user->id, 'cliente_id' => $cid, 'alvo_tipo' => 'cliente',
        'alvo_documento' => '07298800000180', 'tipo' => 'certidao_tjsp_direta',
        'slug_obter' => 'eproc-certidoes/tjsp/obter', 'estado' => CertidaoPedido::SOLICITADA,
        'correlacao' => ['numero_pedido' => '2678940'], 'consulta_lote_id' => $lote->id,
        'solicitado_em' => now(), 'tentativas' => 0, 'proxima_verificacao_em' => now()->subMinute(),
    ]);

    app(CertidaoPedidoService::class)->verificar($pedido->fresh());

    $proxima = $pedido->fresh()->proxima_verificacao_em->copy()->setTimezone('America/Sao_Paulo');
    $bloco = $resultado->fresh()->resultado_dados['certidao_tjsp_direta'];

    expect($bloco['status'])->toBe('Em andamento')
        ->and($bloco['certidao_codigo'])->toBe('2678940')
        // 5 dias úteis EXCLUINDO o dia do pedido: qua 30, qui 01, sex 02, seg 05, ter 06. Curto e
        // objetivo — é o que o cliente lê de relance no card.
        ->and($bloco['mensagem'])->toBe('Aguardando o TJSP — prazo até 06/10. Próxima conferência: hoje às '.$proxima->format('H:i').'.')
        ->and($bloco['proxima_conferencia_em'])->toBe($pedido->fresh()->proxima_verificacao_em->toIso8601String());
});
