<?php

use Illuminate\Support\Facades\Http;

/**
 * `portal-transparencia:smoke` — comando de recon do provider nativo da CGU. Chama o
 * {@see App\Services\Consultas\Providers\PortalTransparenciaProvider} real e imprime o envelope
 * traduzido; NÃO cobra saldo e NÃO persiste (só delega ao provider).
 *
 * O que se prende aqui:
 *  1. Envelope impresso sem persistir — `[]` na origem → `status: nao_encontrado`, exit 0.
 *  2. Slug fora do mapa da CGU → erro + exit 1, sem chamar a origem.
 *  3. Documento sem 11/14 dígitos → erro + exit 1, sem chamar a origem.
 */
beforeEach(function () {
    config([
        'consultas.providers.portal_transparencia.base_url' => 'https://api.portaldatransparencia.gov.br/api-de-dados',
        'consultas.providers.portal_transparencia.api_key' => 'k',
        'consultas.providers.portal_transparencia.pausa_ms' => 0,
        'consultas.fontes.ceis' => 1.00,
    ]);
});

it('portal-transparencia:smoke imprime o envelope sem persistir', function () {
    Http::fake(['*' => Http::response([], 200)]);

    $this->artisan('portal-transparencia:smoke', ['slug' => 'ceis', 'documento' => '26427482000154'])
        ->expectsOutputToContain('status: nao_encontrado')
        ->assertExitCode(0);
});

it('portal-transparencia:smoke recusa slug fora do mapa da CGU', function () {
    Http::fake(['*' => Http::response([], 200)]);

    $this->artisan('portal-transparencia:smoke', ['slug' => 'cnj-improbidade', 'documento' => '26427482000154'])
        ->assertExitCode(1);

    Http::assertNothingSent();
});

it('portal-transparencia:smoke recusa documento sem 11/14 dígitos', function () {
    Http::fake(['*' => Http::response([], 200)]);

    $this->artisan('portal-transparencia:smoke', ['slug' => 'ceis', 'documento' => '123'])
        ->assertExitCode(1);

    Http::assertNothingSent();
});

it('sai com código 1 quando o provider devolve retry (porta de go-live)', function () {
    config([
        'consultas.providers.portal_transparencia.base_url' => 'https://api.portaldatransparencia.gov.br/api-de-dados',
        'consultas.providers.portal_transparencia.api_key' => '', // força retry
    ]);
    Http::fake();
    $this->artisan('portal-transparencia:smoke', ['slug' => 'ceis', 'documento' => '26427482000154'])
        ->assertExitCode(1);
});
