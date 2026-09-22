<?php

// tests/Feature/Whatsapp/ConfigurarWebhookTest.php
use App\Services\Whatsapp\EvolutionWhatsappService;
use Illuminate\Support\Facades\Http;

beforeEach(function () {
    config([
        'app.url' => 'https://oficialdata.com.br',
        'services.evolution.base_url' => 'http://evolution-api:8080',
        'services.evolution.api_key' => 'test-key',
        'services.evolution.instance' => 'Instancia Teste',
        'services.evolution.webhook_secret' => 'segredo-teste',
        'services.evolution.webhook_base_url' => 'http://oficialdata-app-1',
    ]);
});

it('registra o webhook no endereço INTERNO do app, não no domínio público', function () {
    Http::fake(['*/webhook/set/*' => Http::response(['webhook' => ['enabled' => true]], 200)]);

    (new EvolutionWhatsappService)->configurarWebhook();

    Http::assertSent(function ($request) {
        return $request['webhook']['url'] === 'http://oficialdata-app-1/api/whatsapp/webhook/segredo-teste';
    });
});

it('cai no app.url quando o endereço interno não está configurado', function () {
    config(['services.evolution.webhook_base_url' => null]);

    Http::fake(['*/webhook/set/*' => Http::response(['webhook' => ['enabled' => true]], 200)]);

    (new EvolutionWhatsappService)->configurarWebhook();

    Http::assertSent(function ($request) {
        return $request['webhook']['url'] === 'https://oficialdata.com.br/api/whatsapp/webhook/segredo-teste';
    });
});
