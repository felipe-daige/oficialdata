<?php

use App\Models\User;
use App\Support\AdminNav;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;

uses(RefreshDatabase::class);

it('exporta para o SPA os mesmos destinos usados pelo servidor', function () {
    foreach (AdminNav::grupos() as $chave => $grupo) {
        foreach (AdminNav::caminhosDoGrupo($chave) as $caminho) {
            expect(AdminNav::grupoDoCaminho($caminho))->toBe($chave);
        }
    }
    expect(AdminNav::caminhosDoGrupo('trilha-consultas'))->toContain('/app/admin/consultas');
    expect(AdminNav::caminhosDoGrupo('inexistente'))->toBe([]);
});

it('a trilha de consultas tem item proprio e caminho ativo na sidebar', function () {
    $admin = User::factory()->create(['is_admin' => true]);
    $html = $this->actingAs($admin)->get('/app/admin/consultas/trilha')->assertOk()->getContent();
    preg_match('/<aside\b.*?<\/aside>/s', $html, $sidebar);

    expect($sidebar[0])->toMatch('/data-active-paths="[^"]*\/app\/admin\/consultas[^"]*"/');
});

it('aposenta as rotas e o destino da ferramenta temporária TJGO', function () {
    expect(Route::has('app.admin.tjgo'))->toBeFalse()
        ->and(Route::has('app.admin.tjgo.consultar'))->toBeFalse()
        ->and(AdminNav::grupos()['fontes']['filhos'])->not->toHaveKey('tjgo-teste');
});
