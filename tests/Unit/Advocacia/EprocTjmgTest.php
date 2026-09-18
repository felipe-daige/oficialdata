<?php

use App\Services\Consultas\Fontes\Advocacia\TjmgEprocPrimeiroGrauFonte;
use App\Services\Consultas\Fontes\Advocacia\TjmgEprocSegundoGrauFonte;
use App\Services\Consultas\Fontes\Advocacia\Trf6EprocProcessosFonte;
use App\Services\Monitoramento\TribunalRouter;

/**
 * TJMG pelo eproc — medido em 2026-09-14, do IP de produção, SEM proxy.
 *
 * Os dois graus servem o formulário padrão da família (`txtCpfCnpj`, `txtStrOAB`, `txtNumProcesso`,
 * `txtInfraCaptcha`) e o `EprocProvider` que já roda o TRF6 leu os dois sem uma linha nova:
 *
 * | | 1º grau | 2º grau |
 * |---|---|---|
 * | relação por CNPJ (CEMIG) | 1.000 — teto declarado pela origem | 1.000 — idem |
 * | ficha | 64 eventos, do 1 ao 64 | 135 eventos, do 1 ao 135 |
 * | prazo escrito no evento | 20 movimentações | 69 movimentações |
 *
 * 🔴 O teto é do PORTAL e ele o escreve: *"A pesquisa encontrou muitos processos. Serão listados
 * apenas os 1000 primeiros registros."* Não são os mais antigos — dos 1.000, 824 eram de 2023-2025.
 * Por isso a relação que bate nele se declara limitada, e não "1.000 processos".
 */
beforeEach(function () {
    config()->set('advocacia.fontes_publicas_liberadas', ['tjmg_eproc_primeiro_grau', 'tjmg_eproc_segundo_grau']);
    config()->set('advocacia.fontes_em_manutencao', []);
    config()->set('consultas.providers.eproc.portais.tjmg', [
        'primeiro-grau' => ['url' => 'https://tjmg1g.test', 'app' => 'eproc', 'via_proxy' => false, 'teto_relacao' => 1000],
        'segundo-grau' => ['url' => 'https://tjmg2g.test', 'app' => 'eproc', 'via_proxy' => false, 'teto_relacao' => 1000],
    ]);
    config()->set('consultas.providers.eproc.custo_captcha', 0.015);
});

it('o 1º grau fala com o eproc do TJMG, busca por documento e declara o custo do captcha', function () {
    $f = new TjmgEprocPrimeiroGrauFonte;

    expect($f->chave())->toBe('tjmg_eproc_primeiro_grau')
        ->and($f->provider())->toBe('eproc')
        ->and($f->slug())->toBe('eproc/tjmg/primeiro-grau')
        ->and($f->tribunaisAtendidos())->toBe(['8.13'])
        ->and($f->grausAtendidos())->toBe([1])
        ->and($f->aceitaBuscaPorDocumento())->toBeTrue()
        ->and($f->custoCreditos())->toBe(0.015)
        ->and($f->tetoDaRelacao())->toBe(1000)
        ->and($f->siglaCurta())->toBe('TJMG-1')
        ->and($f->origemPorExtenso())->toBe('O Tribunal de Justiça de Minas Gerais (TJMG)')
        ->and($f->pronta())->toBeTrue();
});

it('o 2º grau é outro host e outro acervo, com busca por documento medida', function () {
    $f = new TjmgEprocSegundoGrauFonte;

    expect($f->chave())->toBe('tjmg_eproc_segundo_grau')
        ->and($f->slug())->toBe('eproc/tjmg/segundo-grau')
        ->and($f->tribunaisAtendidos())->toBe(['8.13'])
        ->and($f->grausAtendidos())->toBe([2])
        // 1.000 processos da CEMIG por CNPJ no `eproc-consulta-publica-2g` — não é presunção.
        ->and($f->aceitaBuscaPorDocumento())->toBeTrue()
        ->and($f->tetoDaRelacao())->toBe(1000)
        ->and($f->siglaCurta())->toBe('TJMG-2')
        ->and($f->pronta())->toBeTrue();
});

it('não fica pronta sem o portal DESTE grau ou sem liberação', function () {
    config()->set('consultas.providers.eproc.portais.tjmg.segundo-grau', null);

    expect((new TjmgEprocPrimeiroGrauFonte)->pronta())->toBeTrue()
        ->and((new TjmgEprocSegundoGrauFonte)->pronta())->toBeFalse();

    config()->set('advocacia.fontes_publicas_liberadas', []);

    expect((new TjmgEprocPrimeiroGrauFonte)->pronta())->toBeFalse();
});

it('o monitoramento e a vigilância passam a cobrir Minas nos dois graus', function () {
    $router = app(TribunalRouter::class);

    expect($router->fonteDoDestino('8.13', 1)?->chave())->toBe('tjmg_eproc_primeiro_grau')
        ->and($router->fonteDoDestino('8.13', 2)?->chave())->toBe('tjmg_eproc_segundo_grau')
        ->and($router->cobreDestino('8.13', 1))->toBeTrue()
        ->and($router->cobreDestino('8.13', 2))->toBeTrue()
        ->and($router->cobreDestinoPorDocumento('8.13', 1))->toBeTrue()
        ->and($router->cobreDestinoPorDocumento('8.13', 2))->toBeTrue();
});

it('a relação que bate no teto do portal se declara limitada, e não afirma contagem', function () {
    $fonte = new TjmgEprocPrimeiroGrauFonte;

    $bloco = $fonte->normalizar(['data' => [[
        'pagina_atual' => 1,
        'paginas' => 1,
        'total_encontrado' => 1000,
        'processos' => [['processo' => '1000088-72.2024.8.13.0024']],
    ]]])[$fonte->chave()];

    expect($bloco['relacao_limitada'])->toBeTrue()
        ->and($bloco['total_registros'])->toBe(1000)
        ->and($bloco['mensagem'])->not->toContain('localizado(s) na origem')
        ->and($bloco['mensagem'])->toContain('limita');
});

it('abaixo do teto a contagem continua sendo afirmada', function () {
    $fonte = new TjmgEprocSegundoGrauFonte;

    $bloco = $fonte->normalizar(['data' => [[
        'pagina_atual' => 1,
        'paginas' => 1,
        'total_encontrado' => 61,
        'processos' => [['processo' => '2000028-23.2025.8.13.0000']],
    ]]])[$fonte->chave()];

    expect($bloco['relacao_limitada'] ?? false)->toBeFalse()
        ->and($bloco['mensagem'])->toContain('61 processo(s) localizado(s) na origem');
});

it('teto não se herda por parentesco: o TRF6 roda o mesmo eproc e segue sem teto medido', function () {
    config()->set('consultas.providers.eproc.portais.trf6.primeiro-grau', [
        'url' => 'https://trf6.test', 'app' => 'eproc', 'via_proxy' => false,
    ]);

    expect((new Trf6EprocProcessosFonte)->tetoDaRelacao())->toBeNull();
});

it('lê o COLEGIADO do 2º grau, que é o nome que o advogado reconhece', function () {
    // Medido em 2026-09-17 na ficha do `2018625-06.2026.8.13.0000`: o órgão julgador vem em código
    // de pauta (`19ª CACIV - Assento 5`) e o nome legível mora em outro campo. Quem lia só o órgão
    // mostrava a sigla interna do tribunal na ficha do cliente.
    $html = <<<'HTML'
    <dt id="lblOrgaoJulgador">Órgão Julgador: </dt><dd id="txtOrgaoJulgador" class="x">19ª CACIV - Assento 5</dd>
    <dt id="lblOrgaoColegiado">Colegiado: </dt><dd id="txtOrgaoColegiado" class="x">19ª CÂMARA CÍVEL</dd>
    <dt id="lblMagistrado">Relator(a): </dt><dd id="txtMagistrado" class="x">WAGNER WILSON FERREIRA</dd>
    HTML;

    $ficha = (new \App\Services\Consultas\Eproc\FichaParser)->ficha($html);

    expect($ficha['colegiado'])->toBe('19ª CÂMARA CÍVEL')
        ->and($ficha['vara'])->toBe('19ª CACIV - Assento 5')
        // Relator entra como juiz: é quem decide ali.
        ->and($ficha['juiz'])->toBe('WAGNER WILSON FERREIRA');

    // E chega ao acervo por `extras`, que é onde vive o que não tem coluna própria.
    $dados = (new TjmgEprocSegundoGrauFonte)->dadosProcessoDe($ficha);

    expect($dados['extras']['colegiado'])->toBe('19ª CÂMARA CÍVEL');
});
