<?php

use function Pest\Laravel\get;

it('redireciona o antigo hub para a página inicial', function () {
    get('/solucoes')->assertStatus(301)->assertRedirect('/');
});

it('responde 404 em vertical fora do catálogo', function () {
    get('/solucoes/dentistas')->assertNotFound();
});

// A página de contadores vendia a área fiscal, apagada em 10/12/2026.
it('leva a antiga página de contadores e a ferramenta fiscal para a home', function () {
    get('/solucoes/contadores')->assertStatus(301)->assertRedirect('/');
    get('/solucoes/fiscal')->assertStatus(301)->assertRedirect('/');
});

it('leva a persona escolhida na landing para o formulário de cadastro', function () {
    get('/cadastro?persona=imobiliaria')
        ->assertOk()
        ->assertSee('value="imobiliaria" checked', false);

    // O cadastro atual pede uma escolha explícita; uma query inválida não pré-seleciona perfil.
    $response = get('/cadastro?persona=hacker')->assertOk();
    foreach (app(\App\Services\Cadastro\CadastroOpcoesService::class)->slugsDePersona() as $persona) {
        $response->assertDontSee('value="'.$persona.'" checked', false);
    }
});
