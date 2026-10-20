<?php

use App\Jobs\EnviarWebhookApiJob;
use App\Models\Account;
use App\Models\ConsultaLote;
use App\Models\ConsultaResultado;
use App\Models\PesquisaPreviaPedido;
use App\Models\User;
use App\Notifications\PesquisaPreviaProntaNotification;
use App\Services\Api\WebhookApiService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;

/**
 * Resultado que chega DEPOIS do estorno ainda é entregue — e o estorno não se repete.
 *
 * Lote 889 (2026-10-08): o ONR respondeu, mas o download levou mais que o prazo de devolução. O
 * cliente foi estornado e leu "se a resposta chegar depois, ela aparece aqui" — só que a entrega
 * olhava apenas cards `EM_EMISSAO`, e o card estornado vira `INDISPONIVEL`. O emolumento já estava
 * pago; entregar sem custo é o que a mensagem prometeu.
 */
uses(Illuminate\Foundation\Testing\RefreshDatabase::class);

beforeEach(function () {
    config()->set('rpa.token', 'tok');
    config()->set('rpa.ativo', true);
    config()->set('rpa.base_url', 'http://rpa:3000');
    config()->set('rpa.onr.prazo_devolucao_minutos', 60);
    Notification::fake();
    Queue::fake([EnviarWebhookApiJob::class]);
});

/** @return array{0: PesquisaPreviaPedido, 1: int, 2: User} pedido vencido com card esperando */
function pedidoVencidoComCard(?string $origem = null): array
{
    [$loteId, $participanteId, $userId] = montarLoteParticipante();
    DB::table('consulta_lotes')->where('id', $loteId)->update(['origem' => $origem]);
    $user = User::find($userId);

    $pedido = PesquisaPreviaPedido::create([
        'user_id' => $user->id, 'conta' => 'principal', 'documento' => '33000167000101', 'uf' => 'SP',
        'valor_orcado' => 7.62, 'estado' => PesquisaPreviaPedido::PAGO, 'protocolo' => 'PB261000034475',
        'pago_em' => now()->subHours(2), 'pesquisa_slug' => '8410979f-7779-4836-82bf-4b1d50e3464b',
        'idempotency_key' => 'k-'.$loteId,
    ]);

    ConsultaResultado::create([
        'consulta_lote_id' => $loteId, 'participante_id' => $participanteId, 'status' => 'sucesso',
        'resultado_dados' => ['pesquisa_previa_bens' => [
            'status_consulta' => 'EM_EMISSAO', 'pedido_id' => $pedido->id, 'preco_cobrado' => 9.14,
        ]],
    ]);

    return [$pedido, $loteId, $user];
}

function origemAindaProcessando(): void
{
    Http::swap(new Illuminate\Http\Client\Factory);
    Http::fake(['rpa:3000/onr/pnb/resultado' => Http::response(['estado' => 'SUCESSO', 'status' => 'Processando'], 200)]);
}

function origemRespondeu(): void
{
    Http::swap(new Illuminate\Http\Client\Factory);
    Http::fake(['rpa:3000/onr/pnb/resultado' => Http::response([
        'estado' => 'SUCESSO', 'status' => 'Respondido',
        'resultado' => ['total_itens' => 1, 'cpf_cnpj_pesquisado' => '33000167000101', 'itens' => [
            ['uf' => 'SP', 'cartorio' => '1º RI SP', 'matricula' => '12345', 'gerou_ocorrencias' => true],
        ]],
    ], 200)]);
}

function blocoPrevioDoLote(int $loteId): array
{
    return (array) (ConsultaResultado::where('consulta_lote_id', $loteId)->sole()->resultado_dados['pesquisa_previa_bens'] ?? []);
}

function estornosDoLote(User $user): int
{
    return DB::table('credit_transactions')->where('user_id', $user->id)->where('type', 'consulta_refund')->count();
}

it('resultado que chega depois do estorno é entregue sem estornar de novo', function () {
    [$pedido, $loteId, $user] = pedidoVencidoComCard();

    origemAindaProcessando();
    test()->artisan('rpa:pesquisa-previa-entregar')->assertSuccessful();
    expect(blocoPrevioDoLote($loteId)['status_consulta'])->toBe('INDISPONIVEL')
        ->and(estornosDoLote($user))->toBe(1);

    test()->travel(31)->minutes();
    origemRespondeu();
    test()->artisan('rpa:pesquisa-previa-entregar')->assertSuccessful();

    $bloco = blocoPrevioDoLote($loteId);
    expect($bloco['status_consulta'])->toBe('SUCESSO')
        ->and($bloco['entregue_apos_devolucao'] ?? null)->toBeTrue()
        ->and($bloco['imoveis'][0]['matricula'])->toBe('12345')
        ->and(estornosDoLote($user))->toBe(1);
});

it('card já estornado e ainda sem resultado não estorna nem avisa de novo', function () {
    [$pedido, $loteId, $user] = pedidoVencidoComCard();

    origemAindaProcessando();
    test()->artisan('rpa:pesquisa-previa-entregar')->assertSuccessful();
    test()->travel(31)->minutes();
    test()->artisan('rpa:pesquisa-previa-entregar')->assertSuccessful();

    expect(estornosDoLote($user))->toBe(1);
    Notification::assertSentToTimes($user, PesquisaPreviaProntaNotification::class, 1);
});

it('desiste de buscar o resultado de um card estornado há mais tempo que a janela', function () {
    config()->set('rpa.onr.entrega_pos_devolucao_dias', 7);
    [$pedido, $loteId] = pedidoVencidoComCard();
    origemAindaProcessando();
    test()->artisan('rpa:pesquisa-previa-entregar')->assertSuccessful();

    $linha = ConsultaResultado::where('consulta_lote_id', $loteId)->sole();
    $dados = $linha->resultado_dados;
    $dados['pesquisa_previa_bens']['devolvido_em'] = now()->subDays(8)->toIso8601String();
    $linha->update(['resultado_dados' => $dados]);

    origemRespondeu();
    test()->artisan('rpa:pesquisa-previa-entregar')->assertSuccessful();

    expect(blocoPrevioDoLote($loteId)['status_consulta'])->toBe('INDISPONIVEL');
});

it('a mensagem do estorno não culpa o ONR', function () {
    [, $loteId] = pedidoVencidoComCard();
    origemAindaProcessando();
    test()->artisan('rpa:pesquisa-previa-entregar')->assertSuccessful();

    expect(blocoPrevioDoLote($loteId)['mensagem'])->not->toContain('O ONR não devolveu');
});

it('pedido da API avisa o webhook no estorno e na entrega tardia', function () {
    [, $loteId, $user] = pedidoVencidoComCard(ConsultaLote::ORIGEM_API);
    Account::where('owner_user_id', $user->id)->first()?->update(['webhook_url' => 'https://cliente.test/hook', 'webhook_segredo' => 's3gredo'])
        ?? Account::create(['owner_user_id' => $user->id, 'nome' => 'Conta', 'webhook_url' => 'https://cliente.test/hook', 'webhook_segredo' => 's3gredo']);

    // O webhook está desligado desde 16/10/2026 (docs/plataforma/api/README.md § Webhook) e
    // `WebhookApiService::ativo()` é falso em teste: o job nunca sai. O que se prende aqui é o
    // ponto de disparo — estorno e entrega tardia chamam o serviço —, que volta a valer quando o
    // webhook for religado.
    $webhook = $this->spy(WebhookApiService::class);

    origemAindaProcessando();
    test()->artisan('rpa:pesquisa-previa-entregar')->assertSuccessful();
    $webhook->shouldHaveReceived('notificarConclusao')->once()->with(Mockery::on(fn ($lote) => $lote?->id === $loteId));

    test()->travel(31)->minutes();
    origemRespondeu();
    test()->artisan('rpa:pesquisa-previa-entregar')->assertSuccessful();
    $webhook->shouldHaveReceived('notificarConclusao')->twice();
    Queue::assertNotPushed(EnviarWebhookApiJob::class);
});

it('o histórico de pedidos entregues não esconde o pedido novo da varredura', function () {
    // 30 pedidos já entregues: ficam RESPONDIDO para sempre, com o card em SUCESSO.
    foreach (range(1, 30) as $i) {
        [$antigo, $loteAntigo] = pedidoVencidoComCard();
        $antigo->update(['estado' => PesquisaPreviaPedido::RESPONDIDO]);
        $linha = ConsultaResultado::where('consulta_lote_id', $loteAntigo)->sole();
        $linha->update(['resultado_dados' => ['pesquisa_previa_bens' => ['status_consulta' => 'SUCESSO', 'pedido_id' => $antigo->id]]]);
    }

    [$novo, $loteNovo] = pedidoVencidoComCard();
    $novo->update(['pago_em' => now()]);
    origemRespondeu();

    test()->artisan('rpa:pesquisa-previa-entregar')->assertSuccessful();

    expect(blocoPrevioDoLote($loteNovo)['status_consulta'])->toBe('SUCESSO');
});

it('o e-mail do resultado tardio diz que ele chegou depois do estorno', function () {
    $mail = (new PesquisaPreviaProntaNotification('PB1', '33000167000101', 'SP', 889, true, [
        'ocorrencia' => false, 'total_registros' => 0, 'imoveis' => [], 'entregue_apos_devolucao' => true,
    ]))->toMail(User::factory()->create());

    expect(collect($mail->introLines)->map(fn ($l) => (string) $l)->implode("\n"))->toContain('depois do estorno');
});
