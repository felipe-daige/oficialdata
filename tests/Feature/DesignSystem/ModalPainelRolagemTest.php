<?php

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Blade;

uses(RefreshDatabase::class);

/**
 * Indicador "↓ Role para ver mais" em TODOS os modais (2026-09-30, pedido do Felipe: "em todos os
 * modais, aquilo que fez na tela de consultas"). Mora no `x-modal-rolagem`, ligado pelo atributo
 * `data-mp-corpo` na área rolável — Blade ou modal montado em JS.
 *
 * 🔴 O indicador é injetado FORA da área rolável (irmão absoluto, `top` = borda de baixo). A 1ª
 * versão era `sticky` dentro do corpo e o `padding` do corpo o descolava 16px do rodapé.
 */
it('todo painel-modal marca a área rolável e carrega o indicador', function () {
    $html = Blade::render('<x-modal-painel id="m-teste" titulo="Teste"><p>conteúdo</p></x-modal-painel>');

    expect($html)->toContain('data-mp-corpo')
        ->toContain('Role para ver mais')
        ->toContain('window.__mpRolagemLigada');
});

it('o indicador não fica mais DENTRO da área rolável (era o que o descolava do rodapé)', function () {
    $html = Blade::render('<x-modal-painel id="m-teste2" titulo="Teste"><x-slot:corpo><div>faixa</div></x-slot:corpo></x-modal-painel>');

    expect($html)->toContain('data-mp-corpo')
        ->not->toContain('<div class="mp-rolar-ancora"')
        ->not->toContain('position: sticky; bottom: 0');
});

it('o comportamento é ligado uma vez só', function () {
    $html = Blade::render('<x-modal-painel id="a" titulo="A">x</x-modal-painel><x-modal-painel id="b" titulo="B">y</x-modal-painel><x-modal-rolagem />');

    expect(substr_count($html, 'window.__mpRolagemLigada = true'))->toBe(1);
});

it('os modais fora do x-modal-painel também marcam a área rolável', function (string $arquivo) {
    expect(file_get_contents(base_path($arquivo)))->toContain('data-mp-corpo');
})->with([
    'resources/views/components/modal-cobertura.blade.php',
    'resources/views/components/legal-leitor.blade.php',
    'resources/views/admin/partials/gaveta.blade.php',
    'resources/views/autenticado/investigacao/index.blade.php',
    'resources/views/autenticado/investigacao/canvas.blade.php',
    'public/js/monitorar-do-card.js',
]);

it('a gaveta de pessoa mantém a confirmação de bloqueio e a anonimização na área rolável', function () {
    $admin = \App\Models\User::factory()->create(['is_admin' => true]);
    $alvo = \App\Models\User::factory()->create(['is_admin' => false]);
    $html = $this->actingAs($admin)->get(route('app.admin.cliente', $alvo))->assertOk()->getContent();

    preg_match('/<dialog\b[^>]*id="pessoa-'.$alvo->id.'".*?<\/dialog>/s', $html, $gaveta);
    preg_match('/<dialog\b[^>]*id="anonimizar-'.$alvo->id.'".*?<\/dialog>/s', $html, $anonimizar);
    expect($html)->toContain('window.__mpRolagemLigada = true')
        ->and($gaveta[0])
        ->toContain('class="adm-gaveta-corpo" data-mp-corpo', 'data-confirmar=', 'data-abrir="anonimizar-'.$alvo->id.'"')
        ->and($anonimizar[0])
        ->toContain('class="adm-gaveta-corpo" data-mp-corpo', 'data-confirmar=', 'value="DELETE"',
            route('app.admin.usuarios.destroy', $alvo), 'pattern="ANONIMIZAR"', 'name="motivo"');
});

it('a consulta não desenha mais um aviso próprio de rolagem', function () {
    expect(file_get_contents(resource_path('views/autenticado/consulta/fontes.blade.php')))->not->toContain('alvo-dados-rolar')
        ->and(file_get_contents(public_path('js/consulta-fontes.js')))->not->toContain('alvo-dados-rolar');
});
