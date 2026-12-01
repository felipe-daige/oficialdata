<?php

use Illuminate\Support\Facades\Http;

// Este arquivo grava no banco (usuário, chamada de fonte, custo de provedor) e não tinha
// transação: a linha sobrevivia ao teste e aparecia nos testes seguintes da mesma rodada.
uses(Illuminate\Foundation\Testing\DatabaseTransactions::class);

/**
 * `consulta:conferir-tribunal` — o kit da conferência humana descrita em
 * `docs/verticais/advocacia/conferencia-tribunais.md`.
 *
 * O comando roda a fonte pelo caminho REAL e imprime o que o cliente veria, junto da receita para
 * um humano repetir a MESMA busca no portal. Sem a receita, divergência é ambígua: não se sabe se
 * o leitor errou ou se a busca foi outra.
 *
 * 🔴 A trava de custo é a asserção mais importante daqui. Uma sonda que chama fonte paga fora do
 * lote é despesa invisível — não passa por saldo, por lote nem por `provedor_custos`. Mesma
 * disciplina do `esaj:smoke`.
 */
beforeEach(function () {
    config()->set('advocacia.fontes_publicas_liberadas', ['tjsp_esaj_primeiro_grau']);
    config()->set('consultas.providers.esaj.portais.tjsp', ['url' => 'https://esaj.test']);
    config()->set('consultas.providers.esaj.pausa_ms', 0);
    config()->set('consultas.providers.esaj.max_fichas', 2);
});

it('recusa fonte que cobra do provedor, sem --permitir-paga', function () {
    $this->artisan('consulta:conferir-tribunal', ['fonte' => 'tjsp_primeiro_grau', '--cnpj' => '02558157000162'])
        ->expectsOutputToContain('cobra do provedor')
        ->assertExitCode(1);
});

it('recusa fonte que nao existe no registro', function () {
    $this->artisan('consulta:conferir-tribunal', ['fonte' => 'tj_inexistente', '--cnpj' => '02558157000162'])
        ->assertExitCode(1);
});

it('imprime a RECEITA MANUAL para o humano repetir a mesma busca no portal', function () {
    Http::fake(['esaj.test/*' => Http::response(file_get_contents(base_path('tests/Fixtures/Esaj/tjsp_cpopg_relacao').'.html'))]);

    $this->artisan('consulta:conferir-tribunal', ['fonte' => 'tjsp_esaj_primeiro_grau', '--cnpj' => '02558157000162'])
        ->expectsOutputToContain('esaj.test/cpopg/open.do')
        ->expectsOutputToContain('Documento da Parte')
        ->assertExitCode(0);
});

it('confronta o total da ORIGEM com o que foi entregue — a pergunta da cobertura', function () {
    Http::fake(['esaj.test/*' => Http::response(file_get_contents(base_path('tests/Fixtures/Esaj/tjsp_cpopg_relacao').'.html'))]);

    $this->artisan('consulta:conferir-tribunal', ['fonte' => 'tjsp_esaj_primeiro_grau', '--cnpj' => '02558157000162'])
        ->expectsOutputToContain('origem declara')
        ->assertExitCode(0);
});

/**
 * 🔴 Achado pelo próprio kit, na primeira replicação (2026-09-10): o TJSP devolveu `retry` — falha
 * TÉCNICA — e o comando imprimiu "SEM REGISTROS", que se lê como nada consta.
 *
 * É a mesma família de defeito que o protocolo existe para caçar: afirmar ausência de processo com
 * base numa consulta que não completou. Num instrumento de conferência isso é pior que em qualquer
 * outro lugar — ele passaria a produzir vereditos falsos sobre as fontes que audita.
 */
it('nao apresenta falha tecnica como nada consta', function () {
    Http::fake(['esaj.test/*' => Http::response('', 500)]);

    $this->artisan('consulta:conferir-tribunal', ['fonte' => 'tjsp_esaj_primeiro_grau', '--cnpj' => '02558157000162'])
        ->expectsOutputToContain('NÃO COMPLETOU')
        ->doesntExpectOutputToContain('SEM REGISTROS')
        ->assertExitCode(1);
});
