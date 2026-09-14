<?php

use App\Services\Consultas\Providers\EsajProvider;
use Illuminate\Support\Facades\Http;

/**
 * 🔴 "Não foi possível executar esta operação. Tente novamente mais tarde." é a ORIGEM dizendo não —
 * não é o layout dela mudando.
 *
 * Medido em 2026-09-13, madrugada: depois de uma hora de medições nossas, o 2º grau do TJSP passou a
 * responder `200` com esse banner no lugar da relação. O leitor não reconhece a página, e o desfecho
 * caía em "formato não reconhecido" — que o canário lê como FORMA QUEBRADA e que tira a fonte da
 * venda na PRIMEIRA corrida. Uma indisponibilidade temporária virava veredito de defeito nosso.
 *
 * Os dois casos são `retry` para o cliente; o que muda é a MENSAGEM (que ele lê) e a classe da falha
 * (que decide se a fonte sai da venda agora ou só depois de insistir).
 */
beforeEach(function () {
    config()->set('consultas.providers.esaj.portais.tjsp', [
        'url' => 'https://esaj.test',
        'cadernos' => ['segundo-grau' => 'cposg'],
    ]);
    config()->set('consultas.providers.esaj.pausa_ms', 0);
});

function paginaOcupada(): string
{
    return '<html><head><title>Portal de Serviços e-SAJ</title></head><body>'
        .'<div class="aviso">Atenção &nbsp; Não foi possível executar esta operação. Tente novamente mais tarde.</div>'
        .'<form id="formConsulta"><input name="dePesquisa"/></form></body></html>';
}

it('a origem ocupada vira retry com mensagem PRÓPRIA, não "formato não reconhecido"', function () {
    Http::fake(['*' => Http::response(paginaOcupada())]);

    $resposta = (new EsajProvider)->consultar('esaj/tjsp/segundo-grau', ['documento' => '29979036000140']);

    expect($resposta->status)->toBe('retry')
        ->and($resposta->mensagem)->toBe(EsajProvider::ORIGEM_OCUPADA);
});

it('página desconhecida de verdade continua sendo "formato não reconhecido"', function () {
    Http::fake(['*' => Http::response('<html><body><h1>Portal renovado</h1></body></html>')]);

    $resposta = (new EsajProvider)->consultar('esaj/tjsp/segundo-grau', ['documento' => '29979036000140']);

    expect($resposta->status)->toBe('retry')
        ->and($resposta->mensagem)->not->toBe(EsajProvider::ORIGEM_OCUPADA);
});
