<?php

use App\Models\User;
use App\Services\Advocacia\CatalogoFontesAvulsas;
use App\Services\Investigacao\FontesInvestigacaoCompleta;

// O resolvedor usa `config()`; precisa do container do framework, mas não do banco (`make()`).
uses(Tests\TestCase::class);

/**
 * Catálogo stub: o resolvedor NÃO reimplementa a disponibilidade da fonte (tipo de pessoa, 1º
 * depósito, pausa) — isso é contrato de `CatalogoFontesAvulsas::grupos()`, testado alhures. Aqui o
 * que se prova é a LÓGICA PRÓPRIA do resolvedor: interseção com a allowlist (fail-closed), descarte
 * do não-`selecionavel`, e o formato de saída.
 */
function catalogoStub(array $fontes): CatalogoFontesAvulsas
{
    $mock = Mockery::mock(CatalogoFontesAvulsas::class);
    $mock->shouldReceive('grupos')->andReturn([
        ['fontes' => $fontes],
    ]);

    return $mock;
}

it('devolve só chaves da allowlist que estão selecionáveis', function () {
    config()->set('investigacao.raio_x_fontes.PF', ['investigativa_cpf', 'cadastro_quod', 'serasa']);
    $user = User::factory()->make(['id' => 1]);

    $svc = new FontesInvestigacaoCompleta(catalogoStub([
        ['chave' => 'investigativa_cpf', 'nome' => 'Contatos e parentes', 'preco' => 0.0, 'incluso_no_plano' => true, 'sensivel' => false, 'selecionavel' => true],
        ['chave' => 'cadastro_quod', 'nome' => 'Cadastro Quod', 'preco' => 0.59, 'incluso_no_plano' => false, 'sensivel' => true, 'selecionavel' => false], // bloqueada (1º depósito)
        ['chave' => 'serasa', 'nome' => 'Serasa', 'preco' => 4.0, 'incluso_no_plano' => false, 'sensivel' => true, 'selecionavel' => true],
        ['chave' => 'historico_veicular', 'nome' => 'Veículos', 'preco' => 1.5, 'incluso_no_plano' => false, 'sensivel' => false, 'selecionavel' => true], // fora da allowlist
    ]));

    $chaves = collect($svc->para($user, 'PF'))->pluck('chave')->all();

    expect($chaves)->toContain('investigativa_cpf')
        ->and($chaves)->toContain('serasa')
        ->and($chaves)->not->toContain('cadastro_quod')     // não-selecionável sai
        ->and($chaves)->not->toContain('historico_veicular'); // fora da allowlist nunca entra
});

it('devolve o formato de plano esperado por fonte', function () {
    config()->set('investigacao.raio_x_fontes.PF', ['investigativa_cpf']);
    $user = User::factory()->make(['id' => 1]);

    $svc = new FontesInvestigacaoCompleta(catalogoStub([
        ['chave' => 'investigativa_cpf', 'nome' => 'Contatos e parentes', 'preco' => 0.0, 'incluso_no_plano' => true, 'sensivel' => false, 'selecionavel' => true],
    ]));

    expect($svc->para($user, 'PF'))->toBe([
        ['chave' => 'investigativa_cpf', 'titulo' => 'Contatos e parentes', 'preco' => 0.0, 'cota' => null, 'incluso_no_plano' => true, 'sensivel' => false],
    ]);
});

it('é fail-closed: sem allowlist configurada, não dispara nada', function () {
    config()->set('investigacao.raio_x_fontes', []);
    $user = User::factory()->make(['id' => 1]);

    $svc = new FontesInvestigacaoCompleta(catalogoStub([
        ['chave' => 'investigativa_cpf', 'nome' => 'x', 'preco' => 0.0, 'incluso_no_plano' => true, 'sensivel' => false, 'selecionavel' => true],
    ]));

    expect($svc->para($user, 'PF'))->toBe([]);
});

/**
 * `opcionais()` = extras blast-safe que o usuário pode MARCAR para complementar o raio-x. Regra:
 * selecionável, FORA da allowlist base, sem requisito além do documento (`requisitos_pf`/
 * `requisitos_alvo` vazios), sem cartório/emolumento (`preco_a_partir_de`) e sem orçamento
 * (`preco_sob_consulta`). O mesmo formato de saída do `para()`.
 */
it('opcionais: segue a allowlist curada ORDENADA, aplicando o filtro blast-safe', function () {
    // Curadoria: a ordem e a inclusão vêm de raio_x_opcionais; o filtro blast-safe ainda vale.
    config()->set('investigacao.raio_x_opcionais.PF', ['protestos', 'processos_cpf', 'bens_uf', 'matricula', 'bloqueada']);
    $user = User::factory()->make(['id' => 1]);

    $svc = new FontesInvestigacaoCompleta(catalogoStub([
        ['chave' => 'processos_cpf', 'nome' => 'Processos judiciais', 'preco' => 2.0, 'incluso_no_plano' => false, 'sensivel' => false, 'selecionavel' => true, 'requisitos_pf' => [], 'requisitos_alvo' => [], 'preco_a_partir_de' => false, 'preco_sob_consulta' => false],
        ['chave' => 'protestos', 'nome' => 'Protestos', 'preco' => 4.0, 'cota' => ['eixo' => 'especiais', 'restante' => 3], 'incluso_no_plano' => false, 'sensivel' => false, 'selecionavel' => true, 'requisitos_pf' => [], 'requisitos_alvo' => [], 'preco_a_partir_de' => false, 'preco_sob_consulta' => false],
        ['chave' => 'bloqueada', 'nome' => 'Bloqueada', 'preco' => 1.0, 'incluso_no_plano' => false, 'sensivel' => false, 'selecionavel' => false, 'requisitos_pf' => [], 'requisitos_alvo' => [], 'preco_a_partir_de' => false, 'preco_sob_consulta' => false],
        ['chave' => 'bens_uf', 'nome' => 'Pesquisa de bens', 'preco' => 3.0, 'incluso_no_plano' => false, 'sensivel' => false, 'selecionavel' => true, 'requisitos_pf' => [], 'requisitos_alvo' => ['uf'], 'preco_a_partir_de' => false, 'preco_sob_consulta' => false],
        ['chave' => 'matricula', 'nome' => 'Matrícula', 'preco' => 31.0, 'incluso_no_plano' => false, 'sensivel' => false, 'selecionavel' => true, 'requisitos_pf' => [], 'requisitos_alvo' => [], 'preco_a_partir_de' => true, 'preco_sob_consulta' => false],
    ]));

    $opcionais = $svc->opcionais($user, 'PF');
    $chaves = collect($opcionais)->pluck('chave')->all();

    // Ordem = allowlist (protestos antes de processos_cpf); bens_uf (requisito), matricula (emolumento)
    // e bloqueada (não selecionável) caem fora.
    expect($chaves)->toBe(['protestos', 'processos_cpf'])
        ->and($opcionais[0])->toBe([
            'chave' => 'protestos', 'titulo' => 'Protestos', 'preco' => 4.0, 'cota' => ['eixo' => 'especiais', 'restante' => 3], 'incluso_no_plano' => false, 'sensivel' => false,
        ]);
});

it('opcionais: fail-closed — sem allowlist curada, lista vazia', function () {
    config()->set('investigacao.raio_x_opcionais', []);
    $user = User::factory()->make(['id' => 1]);

    $svc = new FontesInvestigacaoCompleta(catalogoStub([
        ['chave' => 'processos_cpf', 'nome' => 'Processos', 'preco' => 2.0, 'incluso_no_plano' => false, 'sensivel' => false, 'selecionavel' => true, 'requisitos_pf' => [], 'requisitos_alvo' => [], 'preco_a_partir_de' => false, 'preco_sob_consulta' => false],
    ]));

    expect($svc->opcionais($user, 'PF'))->toBe([]);
});
