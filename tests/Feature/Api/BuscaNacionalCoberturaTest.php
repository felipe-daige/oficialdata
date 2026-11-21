<?php

use App\Services\Api\BuscaNacional\CoberturaBuscaNacional;
use App\Services\Monitoramento\ComposicaoVarreduraJudicial;

/**
 * Mapa de cobertura da busca nacional na documentação (12/11/2026). O dado sai da MESMA composição
 * que o aceite usa, menos `api.busca_nacional.fontes_fora` — a página não pode prometer tribunal
 * que a busca não roda. Spec: docs/plataforma/api/busca-processual-nacional.md.
 */
function coberturaFake(array $porTipo): void
{
    $composicao = Mockery::mock(ComposicaoVarreduraJudicial::class);
    foreach ($porTipo as $tipo => $linhas) {
        $composicao->shouldReceive('paraPessoa')->with($tipo, Mockery::any(), Mockery::any())->andReturn([
            'fontes' => array_column($linhas, 'chave'),
            'cobertura' => $linhas,
            'pendencias' => [],
        ]);
    }
    app()->instance(ComposicaoVarreduraJudicial::class, $composicao);
}

beforeEach(function () {
    config()->set('api.busca_nacional.fontes_fora', ['tjpr_projudi_primeiro_grau']);
    coberturaFake([
        'PJ' => [
            ['chave' => 'tjsp_esaj_primeiro_grau', 'tribunais' => ['8.26'], 'graus' => [1]],
            ['chave' => 'tjsp_esaj_segundo_grau', 'tribunais' => ['8.26'], 'graus' => [2]],
            ['chave' => 'trf4_processos_primeiro_grau', 'tribunais' => ['4.04'], 'graus' => [1]],
            ['chave' => 'tjpr_projudi_primeiro_grau', 'tribunais' => ['8.16'], 'graus' => [1]],
        ],
        'PF' => [
            ['chave' => 'tjsp_esaj_primeiro_grau', 'tribunais' => ['8.26'], 'graus' => [1]],
            ['chave' => 'tjpr_projudi_primeiro_grau', 'tribunais' => ['8.16'], 'graus' => [1]],
        ],
    ]);
});

it('pinta cada UF por tipo de documento: estadual, só federal ou nada', function () {
    $c = app(CoberturaBuscaNacional::class)->montar();

    expect($c['tipos']['PJ']['ufs'])->toBe(['PR' => 'federal', 'RS' => 'federal', 'SC' => 'federal', 'SP' => 'estadual'])
        ->and($c['tipos']['PF']['ufs'])->toBe(['SP' => 'estadual'])
        ->and($c['tipos']['PJ']['pesquisas'])->toBe(3)
        ->and($c['tipos']['PJ']['estados'])->toBe(4)
        ->and($c['tipos']['PF']['pesquisas'])->toBe(1)
        ->and($c['tipos']['PF']['estados'])->toBe(1);
});

it('lista UF × tribunal com os graus de cada documento e marca o tribunal tirado da busca', function () {
    $linhas = collect(app(CoberturaBuscaNacional::class)->montar()['linhas'])
        ->keyBy(fn ($l) => $l['uf'].'/'.$l['tribunal']);

    expect($linhas->keys()->all())->toBe(['PR/TJPR', 'PR/TRF4', 'RS/TRF4', 'SC/TRF4', 'SP/TJSP'])
        ->and($linhas['SP/TJSP'])->toMatchArray(['estado' => 'São Paulo', 'PJ' => '1º e 2º grau', 'PF' => '1º grau', 'fora' => false])
        ->and($linhas['PR/TRF4'])->toMatchArray(['PJ' => '1º grau', 'PF' => null, 'fora' => false])
        ->and($linhas['PR/TJPR'])->toMatchArray(['PJ' => null, 'PF' => null, 'fora' => true]);
});

it('tribunal com um sistema fora e outro rodando não é marcado como fora', function () {
    config()->set('api.busca_nacional.fontes_fora', ['tjba_projudi_primeiro_grau']);
    coberturaFake([
        'PJ' => [
            ['chave' => 'tjba_saj_primeiro_grau', 'tribunais' => ['8.05'], 'graus' => [1]],
            ['chave' => 'tjba_projudi_primeiro_grau', 'tribunais' => ['8.05'], 'graus' => [1]],
        ],
        'PF' => [],
    ]);

    $linha = app(CoberturaBuscaNacional::class)->montar()['linhas'][0];

    expect($linha)->toMatchArray(['uf' => 'BA', 'tribunal' => 'TJBA', 'PJ' => '1º grau', 'fora' => false]);
});

it('a página pública da busca mostra mapa, tabela e o item no índice', function () {
    $html = $this->get('https://api.oficialdata.com.br/docs/busca-processual-nacional')->assertOk()->getContent();

    expect($html)->toContain('id="cobertura"')
        ->toContain('href="#cobertura"')
        // 20/11/2026: o MESMO mapa do catálogo de consultas (quadrado por UF + painel por estado),
        // pintado no servidor — sem JS o mapa já diz a verdade.
        ->toContain('data-cobnac-uf="SP"')
        ->toContain('data-cobnac-painel="SP"')
        ->toContain('/css/cobertura-nacional-modal.css')
        // Seletor CNPJ | CPF do mapa (20/11/2026), começando no CNPJ.
        ->toContain('data-cobnac-ver="PJ"')
        ->toContain('data-cobnac-tipo-botao="PF"')
        // Na própria doc não há link "ver lista completa" apontando para ela mesma.
        ->not->toContain('Ver lista completa de tribunais')
        ->not->toContain('data-cobertura-tipo')
        ->toContain('Temporariamente fora')
        // Lista agrupada por estado (20/11/2026): grupo do estado + tribunal com o chip da justiça.
        ->toContain('data-cobl-uf="SP"')
        ->toMatch('/data-esfera="estadual"[^>]*>TJ<\/span>\s*TJSP/');
});

it('outra API não ganha a seção de cobertura de tribunais', function () {
    $html = $this->get('https://api.oficialdata.com.br/docs/cndt')->assertOk()->getContent();

    expect($html)->not->toContain('data-cobnac')
        ->not->toContain('href="#cobertura"');
});

it('conta pesquisas por fonte, como a lista `tribunais` da resposta, não por grau', function () {
    config()->set('api.busca_nacional.fontes_fora', []);
    coberturaFake([
        'PJ' => [
            ['chave' => 'tjgo_projudi_processos', 'tribunais' => ['8.09'], 'graus' => [1, 2]],
            ['chave' => 'tjsp_esaj_primeiro_grau', 'tribunais' => ['8.26'], 'graus' => [1]],
        ],
        'PF' => [],
    ]);

    $tipos = app(CoberturaBuscaNacional::class)->montar()['tipos'];

    expect($tipos['PJ']['pesquisas'])->toBe(2)
        ->and($tipos['PJ']['estados'])->toBe(2)
        ->and($tipos['PF']['pesquisas'])->toBe(0);
});

// 16/11/2026: o TRF2 1º grau é UMA seção por fonte (JFRJ), mas o segmento `4.02` cobre RJ e ES. Sem o
// escopo do catálogo, o mapa prometia ES por CNPJ — que a busca não pesquisa.
it('fonte com uf_escopo no catálogo só pinta as UFs que de fato pesquisa', function () {
    config()->set('advocacia.catalogo_fontes.trf2_eproc_rj_primeiro_grau.uf_escopo', ['RJ']);
    coberturaFake([
        'PJ' => [['chave' => 'trf2_eproc_rj_primeiro_grau', 'tribunais' => ['4.02'], 'graus' => [1]]],
        'PF' => [],
    ]);

    $c = app(CoberturaBuscaNacional::class)->montar();

    expect($c['tipos']['PJ']['ufs'])->toBe(['RJ' => 'federal'])
        ->and(array_column($c['linhas'], 'uf'))->toBe(['RJ']);
});
