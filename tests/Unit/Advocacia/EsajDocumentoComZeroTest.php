<?php

use App\Services\Consultas\Fontes\Advocacia\TjspEsajSegundoGrauFonte;
use App\Services\Consultas\Providers\EsajProvider;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

/**
 * 🔴 O 2º grau de TJSP, TJAL e TJMS NÃO ACHA parte por documento começado em zero.
 *
 * Medido em 2026-09-11 com 9 CNPJs iniciados em zero (Banco do Brasil, Telefônica, TIM, Ambev, B3,
 * PagSeguro, Gol, Azul, Banco Pan): todos voltam "Não existem informações" em ~0,1 s, em qualquer
 * grafia — só dígitos, com máscara, sem os zeros, com a raiz. Os 9 controles sem zero à esquerda
 * respondem normalmente (Localiza 303, Magalu 220, Itaú 460, INSS 495…), e a busca pelo NOME das
 * mesmas partes devolve centenas de processos. No 1º grau o mesmo documento funciona.
 *
 * 🔴 **Isso produzia "nada consta" FALSO para 34% do nosso cadastro** — e foi o que respondeu
 * "vazio" nas conferências #1 (TJAL) e #2 (TJSP), nas duas com o `02558157000162`.
 *
 * O guard não crava a lista de tribunais: pergunta ao portal com um alvo de CONTROLE que tem acervo
 * conhecido. Portal cego devolve INDETERMINADO; portal são segue dizendo "nada consta" quando é
 * verdade — e volta sozinho no dia em que o tribunal consertar.
 */
beforeEach(function () {
    Cache::flush();
    config()->set('advocacia.fontes_publicas_liberadas', ['tjsp_esaj_segundo_grau']);
    config()->set('consultas.providers.esaj.portais.tjsp', ['url' => 'https://esaj.test', 'cadernos' => ['segundo-grau' => 'cposg']]);
    config()->set('consultas.providers.esaj.pausa_ms', 0);
});

function blocoDoSegundoGrau(string $documento): array
{
    $fonte = new TjspEsajSegundoGrauFonte;
    $resposta = (new EsajProvider)->consultar('esaj/tjsp/segundo-grau', ['documento' => $documento]);

    return $fonte->normalizar($resposta->raw, $resposta->status)[$fonte->chave()];
}

test('documento com zero a esquerda em portal cego vira INDETERMINADO, nunca nada consta', function () {
    Http::fake(['esaj.test/*' => Http::response(file_get_contents(base_path('tests/Fixtures/Esaj/tjsp_cposg_sem_resultado.html')))]);

    $bloco = blocoDoSegundoGrau('02558157000162');

    expect($bloco['status'])->toBe('INDETERMINADO')
        ->and($bloco['nada_consta'] ?? false)->toBeFalse()
        ->and($bloco['mensagem'])->toContain('zero');
});

test('documento sem zero a esquerda continua podendo dizer nada consta', function () {
    Http::fake(['esaj.test/*' => Http::response(file_get_contents(base_path('tests/Fixtures/Esaj/tjsp_cposg_sem_resultado.html')))]);

    $bloco = blocoDoSegundoGrau('60701190000104');

    expect($bloco['status'])->toBe('Negativa')
        ->and($bloco['nada_consta'])->toBeTrue();
});

test('se o portal ACHA o alvo de controle, o vazio do zero a esquerda e honesto', function () {
    Http::fake(function ($request) {
        return str_contains(urldecode($request->url()), 'dePesquisa=00000000000191')
            ? Http::response(file_get_contents(base_path('tests/Fixtures/Esaj/tjsp_cposg_relacao_documento.html')))
            : Http::response(file_get_contents(base_path('tests/Fixtures/Esaj/tjsp_cposg_sem_resultado.html')));
    });

    expect(blocoDoSegundoGrau('02558157000162')['status'])->toBe('Negativa');
});

test('o 1o grau nao paga o pedagio do controle — o defeito e do 2o grau', function () {
    config()->set('consultas.providers.esaj.portais.tjsp', ['url' => 'https://esaj.test']);
    Http::fake(['esaj.test/*' => Http::response(file_get_contents(base_path('tests/Fixtures/Esaj/tjsp_cpopg_sem_resultado.html')))]);

    $fonte = new App\Services\Consultas\Fontes\Advocacia\TjspEsajPrimeiroGrauFonte;
    $resposta = (new EsajProvider)->consultar('esaj/tjsp/primeiro-grau', ['documento' => '02558157000162']);

    expect($fonte->normalizar($resposta->raw, $resposta->status)[$fonte->chave()]['status'])->toBe('Negativa');
    Http::assertSentCount(1);
});
