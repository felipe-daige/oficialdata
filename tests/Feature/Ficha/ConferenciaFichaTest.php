<?php

use App\Support\Documento\Conferencia;
use Illuminate\Support\Facades\Http;

/* O QR do PDF da Ficha (Felipe, 16/12/2026): confere no endereço dela, perguntando à OficialData, que assina. */

beforeEach(function () {
    Http::preventStrayRequests();
    $this->h = 'https://fichadoimovel.com.br';
    $this->codigo = Conferencia::codigo('rel', '48E52573148D');
});

it('a OficialData responde à Ficha em JSON, sem nada sobre o consultado', function () {
    $this->getJson('/v/'.$this->codigo)->assertOk()->assertExactJson(['valido' => true, 'tipo' => 'rel', 'hash' => '48E52573148D', 'emitido_em' => now()->format('Y-m-d')]);
    $this->getJson('/v/rel-48E52573148D-20261216-0000000000')->assertOk()->assertExactJson(['valido' => false]);
});

it('a página da Ficha confere o código na OficialData e guarda a resposta', function () {
    config(['app.papel' => 'ficha', 'app.ficha_motor.url' => 'https://motor.teste']);
    Http::fake(['motor.teste/v/*' => Http::response(['valido' => true, 'tipo' => 'rel', 'hash' => '48E52573148D', 'emitido_em' => '2026-12-16'])]);

    $this->get($this->h.'/v/'.$this->codigo)->assertOk()->assertSee('Documento conferido')->assertSee('16/12/2026')->assertSee($this->codigo)
        ->assertHeader('X-Robots-Tag', 'noindex, nofollow')->assertDontSee('—');
    $this->get($this->h.'/v/'.$this->codigo)->assertOk();
    Http::assertSentCount(1);
});

it('código que não confere é dito; OficialData fora não vira documento falso', function () {
    config(['app.papel' => 'ficha', 'app.ficha_motor.url' => 'https://motor.teste']);
    Http::fake(['motor.teste/v/*' => Http::sequence()->push(['valido' => false])->push('', 500)]);

    $this->get($this->h.'/v/qualquer-coisa')->assertOk()->assertSee('Este código não confere');
    Http::assertNothingSent();
    $this->get($this->h.'/v/rel-48E52573148D-20261216-0000000000')->assertOk()->assertSee('Este código não confere');
    $this->get($this->h.'/v/rel-48E52573148D-20261216-1111111111')->assertStatus(503)->assertSee('Não conseguimos conferir agora')->assertDontSee('não confere');
});
