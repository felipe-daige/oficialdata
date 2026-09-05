<?php

use App\Jobs\EnviarWebhookApiJob;
use App\Models\ConsultaLote;
use App\Models\User;
use App\Services\Accounts\AccountService;
use App\Services\Api\WebhookApiService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Http;

uses(RefreshDatabase::class);

/**
 * Webhook de conclusão da API (§4.4).
 *
 * 🔴 O que estes testes guardam é o que separa um aviso útil de um vazamento: só dispara para lote
 * de API, o corpo não carrega resultado, a assinatura cobre corpo E timestamp, e falha de entrega
 * nunca vira falha da consulta — que já foi paga.
 */
function contaComWebhook(string $url = 'https://parceiro.exemplo/webhooks/oficialdata'): array
{
    $owner = User::factory()->create(['empresa' => 'Parceiro']);
    assinarPlanoTeste($owner);
    $conta = app(AccountService::class)->ensureForOwner($owner)->account;
    liberarApiTeste($owner);
    $conta->refresh();
    $conta->update(['webhook_url' => $url, 'webhook_segredo' => WebhookApiService::gerarSegredo()]);

    return [$conta->fresh(), $owner];
}

function loteDe(User $owner, ?string $origem, string $status = ConsultaLote::STATUS_CONCLUIDO): ConsultaLote
{
    return ConsultaLote::create([
        'user_id' => $owner->id,
        'status' => $status,
        'origem' => $origem,
        'fontes_selecionadas' => ['registradores_certidao'],
        'total_participantes' => 1,
        'creditos_cobrados' => 96.83,
        'processado_em' => now(),
    ]);
}

it('avisa o parceiro quando o lote veio da API', function () {
    Bus::fake();
    [, $owner] = contaComWebhook();

    app(WebhookApiService::class)->notificarConclusao(loteDe($owner, ConsultaLote::ORIGEM_API));

    Bus::assertDispatched(EnviarWebhookApiJob::class);
});

it('NÃO avisa por consulta feita na tela, mesmo com a mesma fonte', function () {
    Bus::fake();
    [, $owner] = contaComWebhook();

    // 🔴 A razão de `consulta_lotes.origem` existir: sem ela, o ERP do parceiro reagiria a um
    // clique que uma pessoa deu no navegador.
    app(WebhookApiService::class)->notificarConclusao(loteDe($owner, null));

    Bus::assertNothingDispatched();
});

it('não avisa quem não configurou webhook, e não quebra', function () {
    Bus::fake();
    $owner = User::factory()->create();
    app(AccountService::class)->ensureForOwner($owner);
    liberarApiTeste($owner);

    app(WebhookApiService::class)->notificarConclusao(loteDe($owner, ConsultaLote::ORIGEM_API));
    // Lote sumido entre o fechamento e o aviso: log, nunca exceção sobre dinheiro já commitado.
    app(WebhookApiService::class)->notificarConclusao(null);

    Bus::assertNothingDispatched();
});

it('o corpo diz onde buscar e NUNCA carrega o resultado', function () {
    Bus::fake();
    [, $owner] = contaComWebhook();
    $lote = loteDe($owner, ConsultaLote::ORIGEM_API);

    app(WebhookApiService::class)->notificarConclusao($lote);

    Bus::assertDispatched(EnviarWebhookApiJob::class, function (EnviarWebhookApiJob $job) use ($lote) {
        $payload = (fn () => $this->payload)->call($job);

        expect($payload['evento'])->toBe('consulta.concluida');
        expect($payload['protocolo'])->toBe((string) $lote->id);
        expect($payload['consulta'])->toBe('certidao-inteiro-teor');
        expect($payload['consultar_em'])->toEndWith("/v1/consultas/{$lote->id}");
        expect($payload['documento_em'])->toEndWith("/v1/consultas/{$lote->id}/documento");

        // 🔴 Aviso, não entrega. Resultado no corpo obrigaria o cliente a confiar no que chegou
        // pela rede sem poder reconferir, e uma entrega falha perderia o dado.
        expect($payload)->not->toHaveKey('resultado');
        expect($payload)->not->toHaveKey('data');
        expect($payload)->not->toHaveKey('documento_url');

        return true;
    });
});

it('assina o corpo E o timestamp, com o segredo da conta', function () {
    Http::fake(['*' => Http::response('', 200)]);
    $segredo = WebhookApiService::gerarSegredo();

    (new EnviarWebhookApiJob('https://parceiro.exemplo/hook', $segredo, ['evento' => 'consulta.concluida', 'protocolo' => '42']))
        ->handle();

    Http::assertSent(function ($request) use ($segredo) {
        $corpo = $request->body();
        $timestamp = $request->header(config('api.webhook.header_timestamp'))[0] ?? '';
        $assinatura = $request->header(config('api.webhook.header_assinatura'))[0] ?? '';

        expect($timestamp)->not->toBe('');

        // 🔴 O timestamp entra na assinatura. Assinar só o corpo deixaria um POST válido capturado
        // ser reenviado para sempre — o cliente não teria como distinguir o aviso de agora do de
        // três semanas atrás.
        expect($assinatura)->toBe(hash_hmac('sha256', $timestamp.'.'.$corpo, $segredo));

        // E a assinatura tem de bater com o JSON EXATO que saiu, não com uma segunda serialização.
        expect($assinatura)->not->toBe(hash_hmac('sha256', $timestamp.'.'.json_encode(['x' => 1]), $segredo));

        return true;
    });
});

it('desiste de 4xx que não é 408/429 — é contrato, não indisponibilidade', function () {
    Http::fake(['*' => Http::response('nao existe', 404)]);

    $job = new EnviarWebhookApiJob('https://parceiro.exemplo/errado', 'whsec_x', ['evento' => 'consulta.concluida']);

    // Não relança e não pede retry: insistir contra um 404 não conserta a URL errada do cliente e
    // atrasa os avisos que vêm atrás na fila.
    $job->handle();

    Http::assertSentCount(1);
});

it('o segredo do webhook não sai numa serialização da conta', function () {
    [$conta] = contaComWebhook();

    // 🔴 Ele é gravado em CLARO (é com ele que assinamos), então a proteção tem de ser o `$hidden`:
    // um `toArray()` numa resposta ou num log entregaria a chave de assinatura.
    expect($conta->toArray())->not->toHaveKey('webhook_segredo');
    expect(json_decode(json_encode($conta), true))->not->toHaveKey('webhook_segredo');
});

it('só o dono configura, e o endereço precisa ser https', function () {
    [$conta, $owner] = contaComWebhook();

    $this->actingAs($owner)
        ->post(route('app.apis.webhook'), ['webhook_url' => 'http://sem-tls.exemplo/hook'])
        ->assertSessionHasErrors('webhook_url');

    // Desligar leva o segredo junto: endereço vazio com segredo guardado é credencial viva sem
    // nada que a use.
    $this->actingAs($owner)->post(route('app.apis.webhook'), ['webhook_url' => '']);

    $conta->refresh();
    expect($conta->webhook_url)->toBeNull();
    expect($conta->webhook_segredo)->toBeNull();
});
