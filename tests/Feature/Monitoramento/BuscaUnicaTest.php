<?php

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

/**
 * Botão único "Buscar processos" (2026-09-30): um campo que reconhece número CNJ, CPF/CNPJ ou OAB
 * e segue para o fluxo que já existe. Os dois botões antigos ficam no DOM, OCULTOS — o
 * `processos.js` liga os modais por eles, e o modal único os aciona.
 */
beforeEach(function () {
    config()->set('advocacia.fontes_publicas_liberadas', ['tjsp_esaj_primeiro_grau', 'tjsp_esaj_segundo_grau']);
    config()->set('consultas.providers.esaj.portais.tjsp', ['url' => 'https://esaj.test']);
    $this->user = User::factory()->create();
});

test('a busca usa entrada inline no painel e no acervo', function (string $url) {
    $html = $this->actingAs($this->user)->get($url)->assertOk()->getContent();

    // Painel (25/10/2026) e acervo (27/10/2026): uma caixa só no topo, sem o botão que abria o modal.
    expect($html)->toContain('id="input-buscar-processos"')
        ->not->toContain('id="modal-buscar-processos"')
        ->not->toContain('id="btn-buscar-processos"');
    expect($html)->toContain('id="input-buscar-processos"')
        ->toContain('/js/busca-processos.js');

    // Os antigos seguem no DOM (o processos.js depende deles), mas escondidos.
    foreach (['btn-novo-processo', 'btn-buscar-documento'] as $id) {
        $pos = strpos($html, 'id="'.$id.'"');
        expect($pos)->not->toBeFalse();
        $tag = substr($html, strrpos(substr($html, 0, $pos), '<'), 400);
        expect($tag)->toContain('hidden');
    }
})->with(['/app/processos', '/app/processos/acervo']);

test('o topo do acervo e uma caixa e um botao, sem a fileira de botoes de antes', function () {
    $html = $this->actingAs($this->user)->get('/app/processos/acervo')->assertOk()->getContent();
    $inicio = strpos($html, 'acervo-hibrido__topo');
    expect($inicio)->not->toBeFalse();
    $topo = substr($html, $inicio, strpos($html, '</section>', $inicio) - $inicio);

    expect($topo)->toContain('id="input-buscar-processos"')
        ->toContain('data-rotulo="Buscar"')
        ->toContain('PROAD')
        ->toContain('Cobertura')
        // Monitorar parte, Colar vários números e Buscar processos saíram do topo.
        ->not->toContain('data-monitorar-parte')
        ->not->toContain('id="link-lote-cnj"')
        ->not->toContain('acervo-hibrido__acoes');
});
