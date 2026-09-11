<?php

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\get;

uses(RefreshDatabase::class);

/**
 * A mesma URL devolve DOIS documentos: a página inteira (navegação) e o fragmento do
 * SPA (`X-Requested-With`/`Accept: json`). O cache HTTP do navegador guarda por URL —
 * sem `no-store` o fragmento fica armazenado sob o endereço da página e a restauração
 * de aba (que não revalida) pinta o fragmento cru como documento: sem `<head>`, sem
 * `@vite`, sem sidebar. Era o "site que abre só com HTML" depois de reiniciar o PC.
 */
it('marca a resposta parcial do SPA como no-store', function () {
    $resposta = get('/precos', ['X-Requested-With' => 'XMLHttpRequest']);

    $resposta->assertOk();
    expect($resposta->getContent())->not->toContain('<html');
    expect($resposta->headers->get('Cache-Control'))->toContain('no-store');
});

it('marca a resposta JSON como no-store', function () {
    $resposta = get('/precos', ['Accept' => 'application/json']);

    expect($resposta->headers->get('Cache-Control'))->toContain('no-store');
});

it('deixa a página inteira armazenável para revalidação', function () {
    $resposta = get('/precos');

    $resposta->assertOk();
    expect($resposta->getContent())->toContain('<html');
    expect($resposta->headers->get('Cache-Control'))->not->toContain('no-store');
});

it('marca o fragmento de rota autenticada como no-store', function () {
    $user = User::factory()->create();

    $resposta = actingAs($user)->get('/app/dashboard', ['X-Requested-With' => 'XMLHttpRequest']);

    $resposta->assertOk();
    expect($resposta->getContent())->not->toContain('<html');
    expect($resposta->headers->get('Cache-Control'))->toContain('no-store');
});
