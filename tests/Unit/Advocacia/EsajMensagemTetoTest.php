<?php

use App\Services\Consultas\Fontes\Advocacia\TjalEsajPrimeiroGrauFonte;
use App\Services\Consultas\Fontes\Advocacia\TjspEsajSegundoGrauFonte;

/**
 * 🔴 Relação que bateu no TETO da origem não afirma contagem — 2026-09-12.
 *
 * A auditoria provou que o `total` do 1º grau do e-SAJ é o CORTE do portal, não o acervo: Itaú e
 * INSS, sem nada em comum, devolveram o MESMO número redondo em quatro tribunais (TJAL 2.000,
 * TJCE 3.000, TJMS 500, TJSP 1.000).
 *
 * Mesmo desfecho do PJe em 2026-09-11 (`PjeMensagemLimiteTelaTest`), e pelo mesmo motivo: a
 * mensagem dizia *"2.000 processo(s) localizado(s) na origem"* — uma afirmação de contagem sobre um
 * número que é limite. O chip repetia em letra grande: *"2.000 processos"*.
 *
 * 🔴 E aqui havia uma ponta a mais que o PJe não tem: como a expansão paga foi desligada acima do
 * teto ({@see \App\Services\Consultas\Contracts\FonteTetoDeRelacao}), o cliente vê "2.000
 * encontrados", recebe 25 e **não tem botão para pedir o resto**. Sem a frase, isso se lê como
 * defeito nosso. A mensagem tem de dizer que quem limita é o tribunal.
 */
test('acima do teto a fonte declara relacao_limitada e a mensagem nao afirma contagem', function () {
    config()->set('consultas.providers.esaj.portais.tjal', [
        'url' => 'https://tjal.test',
        'cadernos' => ['primeiro-grau' => 'cpopg5'],
        'teto_relacao' => ['primeiro-grau' => 2000],
    ]);

    $fonte = new TjalEsajPrimeiroGrauFonte;
    $bloco = $fonte->normalizar(['data' => [[
        'total_encontrado' => 2000,
        'pagina_atual' => 1,
        'paginas' => 80,
        'processos' => [['numero_processo' => '0700728-77.2020.8.02.0001']],
    ]]])[$fonte->chave()];

    expect($bloco['relacao_limitada'])->toBeTrue()
        // O chip do `ResultadoDetalhePresenter` lê esta chave e sai "2000+ processos".
        ->and($bloco['total_registros'])->toBe(2000)
        // Nunca "2.000 processo(s) localizado(s)": isso afirma contagem.
        ->and($bloco['mensagem'])->not->toContain('localizado(s) na origem')
        ->and($bloco['mensagem'])->toContain('limita')
        // A ponta que o PJe não tem: dizer por que não há como pedir as páginas seguintes.
        ->and($bloco['mensagem'])->toContain('páginas');
});

test('abaixo do teto nada muda — a contagem continua sendo afirmada', function () {
    config()->set('consultas.providers.esaj.portais.tjal', [
        'url' => 'https://tjal.test',
        'cadernos' => ['primeiro-grau' => 'cpopg5'],
        'teto_relacao' => ['primeiro-grau' => 2000],
    ]);

    $fonte = new TjalEsajPrimeiroGrauFonte;
    $bloco = $fonte->normalizar(['data' => [[
        'total_encontrado' => 365,
        'pagina_atual' => 1,
        'paginas' => 15,
        'processos' => [['numero_processo' => '0700728-77.2020.8.02.0001']],
    ]]])[$fonte->chave()];

    expect($bloco['relacao_limitada'] ?? false)->toBeFalse()
        ->and($bloco['mensagem'])->toContain('365 processo(s) localizado(s) na origem');
});

test('acervo sem teto medido nunca e chamado de limitado', function () {
    // O 2º grau do TJSP oscila (441 · 475 · 483 · 493 no mesmo alvo) e não tem teto declarado.
    config()->set('consultas.providers.esaj.portais.tjsp', [
        'url' => 'https://esaj.test',
        'cadernos' => ['primeiro-grau' => 'cpopg', 'segundo-grau' => 'cposg'],
        'teto_relacao' => ['primeiro-grau' => 1000],
    ]);

    $fonte = new TjspEsajSegundoGrauFonte;
    $bloco = $fonte->normalizar(['data' => [[
        'total_encontrado' => 441,
        'pagina_atual' => 1,
        'paginas' => 18,
        'processos' => [['numero_processo' => '2163552-05.2026.8.26.0000']],
    ]]])[$fonte->chave()];

    expect($bloco['relacao_limitada'] ?? false)->toBeFalse();
});

function resultadoEsajTeto(array $dados): App\Models\ConsultaResultado
{
    $r = new App\Models\ConsultaResultado;
    $r->status = App\Models\ConsultaResultado::STATUS_SUCESSO;
    $r->resultado_dados = $dados;
    $r->id = 1912;

    return $r;
}

/**
 * 🔴 A terceira parada da spec: parser → `linha()` → RÓTULO. Consertar a mensagem sem consertar o
 * chip deixaria a afirmação de contagem exata de pé na superfície mais visível do card — foi o que
 * aconteceu no PJe até 2026-09-11, e o chip lá já lê `relacao_limitada`. Este teste prova que a
 * mesma peça serve as e-SAJ, que vivem no grupo `processual`.
 */
test('o chip diz 2000+ quando a relacao bateu no teto, e a contagem exata abaixo dele', function () {
    config()->set('advocacia.fontes_publicas_liberadas', [
        'tjal_esaj_primeiro_grau', 'tjal_esaj_segundo_grau',
    ]);

    $strip = app(App\Services\Consultas\ResultadoDetalhePresenter::class)->certidoes(resultadoEsajTeto([
        'tjal_esaj_primeiro_grau' => ['status' => 'Positiva', 'nada_consta' => false, 'total_registros' => 2000, 'relacao_limitada' => true],
        'tjal_esaj_segundo_grau' => ['status' => 'Positiva', 'nada_consta' => false, 'total_registros' => 365, 'relacao_limitada' => false],
    ]));
    $por = collect($strip)->keyBy('chave');

    expect($por['tjal_esaj_primeiro_grau']['label'])->toBe('2000+ processos')
        ->and($por['tjal_esaj_segundo_grau']['label'])->toBe('365 processos');
});
