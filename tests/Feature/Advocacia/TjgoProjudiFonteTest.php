<?php

use App\Services\Consultas\Fontes\Advocacia\TjgoProjudiProcessosFonte;

it('descreve a fonte do Projudi do TJGO de forma coerente', function () {
    $f = new TjgoProjudiProcessosFonte;
    expect($f->chave())->toBe('tjgo_projudi_processos');
    expect($f->provider())->toBe('projudi_tjgo');
    expect($f->slug())->toBe('projudi_tjgo/tjgo');
    expect($f->tribunaisAtendidos())->toBe(['8.09']);
    // A origem não marca instância por linha — a busca é única para os dois graus.
    expect($f->grausAtendidos())->toBe([1, 2]);
    expect($f->aceitaPessoa())->toBe(['PF', 'PJ']);
    expect($f->custoCreditos())->toBeGreaterThan(0.0); // captcha por consulta
});

it('NUNCA fica pronta sem a saída residencial — o Turnstile exige proxy', function () {
    config([
        'consultas.providers.projudi_tjgo.habilitado' => true,
        'advocacia.fontes_publicas_liberadas' => ['tjgo_projudi_processos'],
        'rpa.proxy_residencial.ativo' => false,
    ]);

    expect((new TjgoProjudiProcessosFonte)->pronta())->toBeFalse();

    config(['rpa.proxy_residencial.ativo' => true]);
    expect((new TjgoProjudiProcessosFonte)->pronta())->toBeTrue();

    // Liberada mas gate de deploy desligado → não vende.
    config(['consultas.providers.projudi_tjgo.habilitado' => false]);
    expect((new TjgoProjudiProcessosFonte)->pronta())->toBeFalse();
});

it('resolve o Projudi TJGO pelo motor observado usado pelos jobs', function () {
    $provider = app(\App\Services\Consultas\ProviderResolver::class)->resolver('projudi_tjgo');

    expect($provider)->toBeInstanceOf(\App\Services\Consultas\Providers\ProviderObservado::class);
    expect($provider->nome())->toBe('projudi_tjgo');
});

it('grava o grau que a FICHA declarou, e nenhum quando só a relação foi lida', function () {
    $f = new TjgoProjudiProcessosFonte;

    $daCamara = $f->dadosProcessoDe([
        'processo' => '5389361-43.2013.8.09.0144',
        'grau' => 2,
        'vara' => '10ª Câmara Cível',
        'julgado_segundo_grau' => false,
        'fase_processual' => 'Conhecimento',
        'recursos' => [['classe' => 'Apelação Cível', 'orgao' => '10ª Câmara Cível']],
        'data_distribuicao' => '22/10/2013 09:42:44',
        'distribuicao' => '2013-10-22 09:42:44',
    ]);

    expect($daCamara['grau'])->toBe(2)
        ->and($daCamara['distribuicao_em'])->toBe('2013-10-22 09:42:00')
        ->and($daCamara['extras']['julgado_segundo_grau'])->toBeFalse()
        ->and($daCamara['extras']['recursos'][0]['orgao'])->toBe('10ª Câmara Cível')
        ->and($daCamara['extras']['fase_processual'])->toBe('Conhecimento');

    // 🔴 Antes o trait gravava `grausAtendidos()[0]` = 1 em TODO processo do TJGO, inclusive no
    // que está na Câmara. Sem ficha, a relação não prova instância nenhuma.
    expect($f->dadosProcessoDe(['processo' => '5119738-92.2012.8.09.0051']))->not->toHaveKey('grau');
});

it('mostra a instância de cada processo no card', function () {
    $f = new TjgoProjudiProcessosFonte;

    $bloco = $f->normalizar(['data' => [[
        'processos' => [
            ['processo' => '5389361-43.2013.8.09.0144', 'grau' => 2, 'vara' => '10ª Câmara Cível'],
            ['processo' => '5389361-43.2013.8.09.0145', 'grau' => 1, 'julgado_segundo_grau' => true],
            ['processo' => '5389361-43.2013.8.09.0146', 'grau' => 1, 'julgado_segundo_grau' => false,
                'recursos' => [['classe' => 'Apelação Cível', 'orgao' => '3ª Câmara Cível', 'distribuido_em' => '01/09/2026']]],
            ['processo' => '5119738-92.2012.8.09.0051', 'leitura_rasa' => true],
        ],
        'pagina_atual' => 1,
        'paginas' => 1,
    ]]]);

    $linhas = $bloco['tjgo_projudi_processos']['registros'];

    expect($linhas[0]['instancia'])->toBe('2º grau — 10ª Câmara Cível')
        ->and($linhas[1]['instancia'])->toBe('1º grau · já julgado no 2º grau')
        ->and($linhas[2]['instancia'])->toBe('1º grau · recurso (Apelação Cível) distribuído em 01/09/2026 — 3ª Câmara Cível')
        ->and($linhas[3])->not->toHaveKey('instancia')
        ->and($f->colunasComprovante())->toHaveKey('instancia');

    // Chave sem rótulo no presenter é descartada em silêncio no card (mesma checagem, por fonte, da
    // conferência do TJSP 2º grau: o mapa é array local de método privado, sem API para perguntar).
    expect(file_get_contents(base_path('app/Services/Consultas/ResultadoDetalhePresenter.php')))
        ->toContain("'instancia' => 'Instância'");
});

it('mostra o juiz no 1º grau e o RELATOR no 2º, e grava o magistrado no acervo', function () {
    $f = new TjgoProjudiProcessosFonte;

    $bloco = $f->normalizar(['data' => [[
        'processos' => [
            ['processo' => '7007850-55.2010.8.09.0051', 'grau' => 1, 'juiz' => 'Vinícius Caldas da Gama e Abreu'],
            ['processo' => '7085858-12.2011.8.09.0051', 'grau' => 2, 'vara' => '3ª Câmara Cível',
                'relator' => 'Sebastião José de Assis Neto substituindo SERGIO BRITO TEIXEIRA E SILVA'],
        ],
        'pagina_atual' => 1,
        'paginas' => 1,
    ]]]);

    [$primeiro, $segundo] = $bloco['tjgo_projudi_processos']['registros'];

    expect($primeiro['juiz'])->toBe('Vinícius Caldas da Gama e Abreu')
        ->and($primeiro)->not->toHaveKey('relator')
        ->and($segundo['relator'])->toBe('Sebastião José de Assis Neto substituindo SERGIO BRITO TEIXEIRA E SILVA')
        ->and($segundo)->not->toHaveKey('juiz')
        ->and($f->colunasComprovante())->toHaveKeys(['juiz', 'relator'])
        // A coluna do acervo é uma só (`juiz`), como nas outras fontes de 2º grau.
        ->and($f->dadosProcessoDe(['processo' => '7085858-12.2011.8.09.0051', 'grau' => 2, 'relator' => 'X'])['juiz'])->toBe('X');
});

it('diz que a relação CONTINUA no tribunal, com 15 por página — não "15 processos localizados"', function () {
    $f = new TjgoProjudiProcessosFonte;

    $bloco = $f->normalizar(['data' => [[
        'processos' => [['processo' => '5119738-92.2012.8.09.0051']],
        'pagina_atual' => 1,
        'paginas' => 1946,
    ]]])['tjgo_projudi_processos'];

    expect($f->paginasPorChamada())->toBe(15)
        ->and($bloco['tem_mais_paginas'])->toBeTrue()
        ->and($bloco['mensagem'])->toContain('1.946 páginas');
});

it('encaminha e aplica os quatro critérios de busca pelo caminho da fonte', function () {
    $f = new TjgoProjudiProcessosFonte;
    foreach ([
        ['processo' => '5119738-92.2012.8.09.0051'],
        ['documento' => '000.000.000-00'],
        ['nome_parte' => 'PARTE PÚBLICA'],
        ['oab' => 'GO47081A'],
    ] as $alvo) {
        expect($f->aplicavelPara($alvo))->toBeTrue();
    }
    expect($f->params(['processo' => '5119738-92.2012.8.09.0051'])['processo'])->toBe('5119738-92.2012.8.09.0051')
        ->and($f->params(['documento' => '000.000.000-00'])['documento'])->toBe('00000000000')
        ->and($f->params(['nome' => 'PARTE PÚBLICA'])['nome_parte'])->toBe('PARTE PÚBLICA')
        ->and($f->params(['oab' => 'GO47081A'])['oab'])->toBe('GO47081A')
        ->and($f->aceitaBuscaPorOab())->toBeTrue()
        ->and($f->aplicavelPara([]))->toBeFalse();
});

it('repassa o contexto de carteira somente para a busca OAB', function () {
    $f = new TjgoProjudiProcessosFonte;
    expect($f->params(['oab' => 'GO27024S', 'carteira_oab' => true])['carteira_oab'])->toBeTrue()
        ->and($f->params(['oab' => 'GO27024S']))->not->toHaveKey('carteira_oab')
        ->and($f->params(['documento' => '00000000000191', 'carteira_oab' => true]))->not->toHaveKey('carteira_oab');
});

it('leva o critério explícito de arquivados ao provider sem alterar a carteira padrão', function () {
    $fonte = new TjgoProjudiProcessosFonte;
    $base = ['oab' => 'GO47081A', 'pagina' => 2, 'carteira_oab' => true];
    $padrao = $fonte->params($base);
    $arquivados = $fonte->params($base + ['status_processo' => 'arquivado']);
    expect($padrao)->not->toHaveKey('status_processo')
        ->and($arquivados)->toBe($padrao + ['status_processo' => 'arquivado'])
        ->and($arquivados['carteira_oab'])->toBeTrue()
        ->and($arquivados['pagina'])->toBe(2);
});
