<?php

use App\Models\ConsultaLote;
use App\Models\ConsultaResultado;
use App\Models\PesquisaPreviaPedido;
use App\Models\User;
use App\Notifications\PesquisaPreviaProntaNotification;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;

/**
 * O aviso da Pesquisa Prévia diz POR ONDE o pedido entrou: API ou consulta na plataforma.
 *
 * Origem (2026-10-08, lote 889): o 1º pedido real pela API foi devolvido e o e-mail não dizia que
 * era da API, nem o protocolo que o integrador acompanha. Quem integra casa o aviso com o próprio
 * sistema por esse protocolo; quem usa a tela não tem protocolo de API nenhum.
 */
uses(Illuminate\Foundation\Testing\RefreshDatabase::class);

beforeEach(function () {
    config()->set('rpa.token', 'tok');
    config()->set('rpa.ativo', true);
    config()->set('rpa.base_url', 'http://rpa:3000');
    config()->set('rpa.onr.prazo_devolucao_minutos', 60);
    Http::fake();
    Notification::fake();
});

/** Pedido vencido, sem slug (não consulta a origem), com o card esperando — o caminho da devolução. */
function devolverPedidoDoLote(?string $origem): array
{
    [$loteId, $participanteId, $userId] = montarLoteParticipante();
    DB::table('consulta_lotes')->where('id', $loteId)->update(['origem' => $origem]);
    $user = User::find($userId);

    $pedido = PesquisaPreviaPedido::create([
        'user_id' => $user->id, 'conta' => 'principal', 'documento' => '33000167000101', 'uf' => 'SP',
        'valor_orcado' => 7.62, 'estado' => PesquisaPreviaPedido::PAGO, 'protocolo' => 'PB261000034475',
        'pago_em' => now()->subHours(2), 'pesquisa_slug' => null,
        'idempotency_key' => 'k-'.$loteId,
    ]);

    ConsultaResultado::create([
        'consulta_lote_id' => $loteId, 'participante_id' => $participanteId, 'status' => 'sucesso',
        'resultado_dados' => ['pesquisa_previa_bens' => [
            'status_consulta' => 'EM_EMISSAO', 'pedido_id' => $pedido->id, 'preco_cobrado' => 9.14,
        ]],
    ]);

    test()->artisan('rpa:pesquisa-previa-entregar')->assertSuccessful();

    $enviada = null;
    Notification::assertSentTo($user, PesquisaPreviaProntaNotification::class, function ($n) use (&$enviada) {
        $enviada = $n;

        return true;
    });

    $mail = $enviada->toMail($user);

    return [$mail, collect($mail->introLines)->map(fn ($l) => (string) $l)->implode("\n"), $loteId];
}

it('devolução de pedido feito pela API diz que foi pela API e traz o protocolo da API', function () {
    [$mail, $html, $loteId] = devolverPedidoDoLote(ConsultaLote::ORIGEM_API);

    expect($mail->subject)->toContain('pela API')
        ->and($html)->toContain('Pedido feito por')
        ->and($html)->toContain('API')
        ->and($html)->toContain('Protocolo da API')
        ->and($html)->toContain((string) $loteId);
});

it('devolução de consulta da plataforma diz que foi consulta e não fala em API', function () {
    [$mail, $html] = devolverPedidoDoLote(null);

    expect($mail->subject)->not->toContain('API')
        ->and($html)->toContain('Pedido feito por')
        ->and($html)->toContain('Consulta na plataforma')
        ->and($html)->not->toContain('API');
});

it('a devolução não culpa o ONR por um resultado que não entregamos', function () {
    [$mail] = devolverPedidoDoLote(ConsultaLote::ORIGEM_API);

    expect($mail->greeting)->not->toContain('ONR não respondeu');
});

it('resultado pronto de pedido da API diz o canal e não fala em tela de processamento', function () {
    $user = User::factory()->create();

    $mail = (new PesquisaPreviaProntaNotification('PB1', '33000167000101', 'SP', 889, true, [
        'ocorrencia' => false, 'total_registros' => 0, 'imoveis' => [],
    ], ConsultaLote::ORIGEM_API))->toMail($user);
    $html = collect($mail->introLines)->map(fn ($l) => (string) $l)->implode("\n");

    expect($mail->subject)->toContain('pela API')
        ->and($html)->toContain('Protocolo da API')
        ->and($html)->toContain('889')
        ->and($html)->not->toContain('tela de processamento');
});

/**
 * O card de acompanhamento é lido pela tela E pela API (`errors[]`/`mensagem` do protocolo). Lote
 * 889: dizia "protocolado e pago" com o pagamento sem confirmação, falava em "tela" para um
 * integrador e trazia emoji — texto que o cliente lê vai sem emoji.
 */
it('a mensagem do pedido em acompanhamento serve aos dois canais', function () {
    $bloco = (new App\Services\Consultas\Fontes\Advocacia\PesquisaPreviaBensFonte)
        ->normalizar(['_em_emissao' => true, 'protocolo' => 'PB261000034475', 'pedido_id' => 17], 'sucesso')['pesquisa_previa_bens'];

    expect($bloco['mensagem'])->toContain('PB261000034475')
        ->and($bloco['mensagem'])->not->toContain('pago')
        ->and($bloco['mensagem'])->not->toContain('tela')
        ->and($bloco['mensagem'])->not->toMatch('/[\x{1F300}-\x{1FAFF}]/u');
});
