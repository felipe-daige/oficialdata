<?php

use App\Services\Advocacia\CatalogoFontesAvulsas;
use App\Services\Consultas\FonteRegistry;
use App\Services\Monitoramento\TribunalRouter;

/**
 * `tjrj_eproc_processos` fora de venda — auditoria de cobertura de 2026-09-12.
 *
 * A fonte estava na vitrine a R$ 1,00, `selecionavel`, com **8 consultas de produção e 0 sucesso**.
 * O que a tira da venda não é o placar (a base é paulista, zero sucesso no RJ pode ser geografia) —
 * é que ela **não tem como ser honesta sobre cobertura**:
 *
 * - a relação por documento vem com `assunto` e `ultimo_evento` VAZIOS nos 1000 itens,
 *   `lista_partes` vazia e o drill `processo` em `null` — ou seja, nenhuma movimentação;
 * - a origem não devolve `total`, `paginas` nem `pagina_atual`, então `tem_mais_paginas` não pode
 *   ser ligado e o `1000` redondo é teto silencioso, como o do 1º grau do e-SAJ;
 * - o próprio docblock da classe pedia o gate: *"NASCE GATED … falta decidir o preço de venda e o
 *   que a tela promete sobre o teto de 1000"*. Foi liberada sem responder nenhuma das duas.
 *
 * É o irmão do `tjrj_processos`, que segue gated por só saber dizer "nada consta" — o mesmo falso
 * negativo que derrubou o `trf2_processos`.
 *
 * 🔴 A trava vale nos TRÊS canais, pela lição do PJe (ver `PjeForaDeVendaTest`): `fontes_em_manutencao`
 * barra a consulta avulsa, e `TribunalRouter::vendavel()` faz a MESMA pergunta ao catálogo para
 * monitoramento e vigilância. A fonte segue `pronta()` de propósito — o kit de conferência precisa
 * dela, e processo já monitorado não fica órfão.
 */
test('tjrj_eproc_processos esta em manutencao comercial', function () {
    expect(CatalogoFontesAvulsas::emManutencao('tjrj_eproc_processos'))->toBeTrue();
});

test('o card diz o motivo VERDADEIRO — cobertura, nao origem fora do ar', function () {
    config()->set('consultas.infosimples_ativo', true);
    config()->set('consultas.providers.infosimples.token', 'test-token');
    config()->set('advocacia.fontes_publicas_liberadas', ['tjrj_eproc_processos']);

    $itens = collect(app(CatalogoFontesAvulsas::class)->grupos())
        ->flatMap(fn (array $grupo) => $grupo['fontes'])
        ->keyBy('chave');

    expect($itens->has('tjrj_eproc_processos'))->toBeTrue('o card continua visível, como no PJe');

    $card = $itens['tjrj_eproc_processos'];
    expect($card['em_manutencao'])->toBeTrue()
        ->and($card['selecionavel'])->toBeFalse()
        // A recusa não pode mentir sobre a origem: ela responde. Quem decidiu não vender fomos nós.
        ->and($card['motivo_manutencao'])->toContain('Fora de venda')
        ->and($card['motivo_manutencao'])->not->toContain('indisponível');
});

test('segue pronta para o roteador e para o kit de conferencia', function () {
    config()->set('consultas.infosimples_ativo', true);
    config()->set('consultas.providers.infosimples.token', 'test-token');
    // 🔴 A lista é declarada AQUI de propósito. Em produção esta chave entra por
    // `ADVOCACIA_FONTES_PUBLICAS_LIBERADAS` no `.env` — uma de 54 que vivem só na env e não no
    // default do config. Ler a lista efetiva faria o teste depender do ambiente, e é justamente
    // essa dependência que deixou a fonte à venda com o docblock pedindo gate.
    config()->set('advocacia.fontes_publicas_liberadas', ['tjrj_eproc_processos']);

    // Mesma razão do PJe: tirar `pronta()` cegaria o kit e orfanaria processo já monitorado.
    // Quem barra a VENDA é `fontes_em_manutencao`, não o gate de lançamento.
    expect(app(FonteRegistry::class)->get('tjrj_eproc_processos')?->pronta())->toBeTrue();
});

test('monitoramento e vigilancia tambem nao vendem o eproc do TJRJ', function () {
    $router = app(TribunalRouter::class);

    $vendaveis = array_map(fn ($f) => $f->chave(), $router->fontesVendaveis());
    $porDocumento = array_map(fn ($f) => $f->chave(), $router->fontesPorDocumento());

    expect($vendaveis)->not->toContain('tjrj_eproc_processos')
        ->and($porDocumento)->not->toContain('tjrj_eproc_processos');
});
