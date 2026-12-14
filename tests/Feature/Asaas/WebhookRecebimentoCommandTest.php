<?php

use Illuminate\Support\Facades\Http;

uses(Illuminate\Foundation\Testing\RefreshDatabase::class);

/* A conta do Asaas é a mesma das duas marcas: cada uma cadastra o SEU aviso, sem mexer no da outra. */

beforeEach(function () {
    Http::preventStrayRequests();
    config(['services.asaas.recebimento_ambiente' => 'producao', 'services.asaas.api_key' => 'x', 'services.asaas.webhook_token' => str_repeat('t', 40)]);
    Http::fake([
        '*/v3/webhooks' => Http::sequence()
            ->push(['data' => [['id' => 'wh_od', 'name' => 'oficialdata-recebimento', 'url' => 'https://oficialdata.com.br/api/asaas/webhook', 'enabled' => true]]])
            ->push(['id' => 'wh_novo']),
        '*/v3/webhooks/*' => Http::response(['id' => 'wh_od']),
    ]);
});

it('no papel ficha cria um aviso próprio, com outro nome, e não toca no da OficialData', function () {
    // Mesmo com o endereço da instalação apontando para a OficialData (config errada), o aviso é o da Ficha.
    config(['app.papel' => 'ficha', 'app.ficha_url' => 'https://fichadoimovel.com.br', 'app.url' => 'https://oficialdata.com.br']);
    $this->artisan('asaas:webhook-recebimento --aplicar')->assertSuccessful();

    Http::assertSent(fn ($r) => $r->method() === 'POST' && str_ends_with($r->url(), '/v3/webhooks')
        && $r['name'] === 'ficha-recebimento' && $r['url'] === 'https://fichadoimovel.com.br/api/asaas/webhook');
    Http::assertNotSent(fn ($r) => $r->method() === 'PUT');
});

it('no papel ficha sem o endereço da Ficha recusa, sem chamar o Asaas', function () {
    config(['app.papel' => 'ficha', 'app.ficha_url' => '']);
    $this->artisan('asaas:webhook-recebimento --aplicar')->assertFailed();
    Http::assertNothingSent();
});

it('no papel oficialdata atualiza o aviso de sempre', function () {
    $this->artisan('asaas:webhook-recebimento --aplicar')->assertSuccessful();

    Http::assertSent(fn ($r) => $r->method() === 'PUT' && str_ends_with($r->url(), '/v3/webhooks/wh_od') && $r['name'] === 'oficialdata-recebimento');
});
