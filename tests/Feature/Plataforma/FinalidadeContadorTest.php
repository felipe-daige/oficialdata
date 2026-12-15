<?php

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;

use function Pest\Laravel\actingAs;

/*
 * Pedido do Felipe (26/11/2026): o contador do mínimo da finalidade (LGPD) em todas as telas. O comportamento é
 * um script global (`public/js/finalidade-contador.js`, provado em `tests/Frontend/finalidade-contador.test.mjs`);
 * aqui, que toda tela logada o carrega com o mínimo do servidor, e o campo que fica de fora. Atalhos: `MotivoAtalhosTest`.
 */

uses(DatabaseTransactions::class);

it('toda tela logada carrega o contador com o mínimo do servidor', function () {
    config(['advocacia.sensivel.finalidade_min' => 12]);

    actingAs(User::factory()->create(['is_admin' => true]))->get('/app/dashboard')->assertOk()
        ->assertSee('js/finalidade-contador.js', false)
        ->assertSee('css/finalidade-contador.css', false)
        ->assertSee('<meta name="finalidade-min" content="12">', false);
});

it('o campo da Investigação usa o contador padrão, sem o próprio de antes', function () {
    $html = actingAs(User::factory()->create(['is_admin' => true]))->get('/app/investigacao')->assertOk()->getContent();

    expect(preg_match('/<textarea id="inv-alvo-nome-finalidade"[^>]*data-sem-contador/s', $html))->toBe(0)
        ->and($html)->not->toContain('data-finalidade-contador');
});

it('a certidão assistida do TJGO, onde o campo descreve o pedido, fica sem contador e sem atalhos', function () {
    $view = file_get_contents(resource_path('views/autenticado/consulta/tjgo-assistidas.blade.php'));

    expect(preg_match('/<textarea name="finalidade"[^>]*data-sem-contador data-sem-atalhos/s', $view))->toBe(1);
});

it('os campos de finalidade da Clara declaram o mínimo para o contador', function () {
    $js = file_get_contents(public_path('js/assistente.js'));

    expect(substr_count($js, 'dataset.finalidadeMin'))->toBeGreaterThanOrEqual(2);
});
