<?php

use App\Services\Consultas\FonteRegistry;
use App\Services\Consultas\Fontes\Advocacia\Trf1PjePrimeiroGrauFonte;
use App\Services\Consultas\Fontes\Advocacia\Trf1PjeSegundoGrauFonte;
use App\Services\Consultas\ProviderResolver;
use App\Services\Consultas\Providers\ProviderObservado;
use App\Services\Monitoramento\TribunalRouter;

if (! function_exists('trf1Liberar')) {
    function trf1Liberar(bool $liberar = true): void
    {
        config(['consultas.providers.trf1_pje.habilitado' => true,
            'advocacia.fontes_publicas_liberadas' => $liberar ? ['trf1_pje_primeiro_grau', 'trf1_pje_segundo_grau'] : []]);
    }
}

it('descreve a fonte do TRF1 de 1º grau: origem gratuita, sem teto declarado', function () {
    $f = new Trf1PjePrimeiroGrauFonte;

    expect($f->chave())->toBe('trf1_pje_primeiro_grau')->and($f->provider())->toBe('trf1_pje')
        ->and($f->slug())->toBe('trf1-pje/primeiro-grau')->and($f->siglaCurta())->toBe('TRF1')
        ->and($f->origemPorExtenso())->toBe('O Tribunal Regional Federal da 1ª Região (TRF1)')
        ->and($f->tribunaisAtendidos())->toBe(['4.01'])->and($f->grausAtendidos())->toBe([1])
        ->and($f->custoCreditos())->toBe(0.0)->and($f->aceitaPessoa())->toBe(['PF', 'PJ'])
        ->and($f->aceitaNumeroProcesso())->toBeTrue()->and($f->aceitaBuscaPorDocumento())->toBeTrue()
        ->and($f->aceitaBuscaPorOab())->toBeFalse()->and($f->tetoDaRelacao())->toBeNull();
});

it('só fica pronta habilitada E liberada', function () {
    trf1Liberar(false);
    expect((new Trf1PjePrimeiroGrauFonte)->pronta())->toBeFalse();
    trf1Liberar();
    expect((new Trf1PjePrimeiroGrauFonte)->pronta())->toBeTrue();
    config(['consultas.providers.trf1_pje.habilitado' => false]);
    expect((new Trf1PjePrimeiroGrauFonte)->pronta())->toBeFalse();
});

it('resolve o provider pelo motor observado', function () {
    $p = app(ProviderResolver::class)->resolver('trf1_pje');

    expect($p)->toBeInstanceOf(ProviderObservado::class)->and($p->nome())->toBe('trf1_pje');
});

it('o monitoramento cobre 4.01 nos dois graus com a fonte pronta, e só então', function () {
    app()->instance(FonteRegistry::class, new FonteRegistry([new Trf1PjePrimeiroGrauFonte, new Trf1PjeSegundoGrauFonte]));
    trf1Liberar();
    $router = app(TribunalRouter::class);

    expect($router->cobre('1080004-50.2025.4.01.3400', 1))->toBeTrue()
        ->and($router->resolver('1004895-11.2026.4.01.0000', 2))->toBeInstanceOf(Trf1PjeSegundoGrauFonte::class);

    trf1Liberar(false);
    expect(app(TribunalRouter::class)->cobre('1080004-50.2025.4.01.3400', 1))->toBeFalse();
});

it('grava o grau do PROCESSO e as movimentações com hora na data certa', function () {
    $f = new Trf1PjePrimeiroGrauFonte;

    expect($f->dadosProcessoDe(['processo' => '1004895-11.2026.4.01.0000', 'grau' => 2])['grau'])->toBe(2)
        ->and($f->dadosProcessoDe(['processo' => '1080004-50.2025.4.01.3400']))->not->toHaveKey('grau');
    $movs = $f->movimentacoesDe(['ultimas_movimentacoes' => [
        ['data' => '01/10/2026 13:34:22', 'movimento' => 'Juntada'], ['data' => '14/10/2026 11:51:42', 'movimento' => 'Conclusos'],
    ]]);
    expect(array_column($movs, 'data'))->toBe(['2026-10-14', '2026-10-01']);
});

it('aplicável com número ou CPF/CNPJ; vigilância repassa autuacao_desde só na busca por parte', function () {
    $f = new Trf1PjePrimeiroGrauFonte;

    expect($f->aplicavelPara(['cnpj' => '03467321000199']))->toBeTrue()
        ->and($f->aplicavelPara(['processo' => '10800045020254013400']))->toBeTrue()
        ->and($f->aplicavelPara(['nome' => 'FULANO']))->toBeFalse()
        ->and($f->params(['cnpj' => '03467321000199', 'autuacao_desde' => '2026-09-28'])['autuacao_desde'])->toBe('2026-09-28')
        ->and($f->params(['processo' => '10800045020254013400', 'autuacao_desde' => '2026-09-28']))->not->toHaveKey('autuacao_desde');
});

it('o card diz a instância e declara a relação parcial com os períodos não verificados', function () {
    $f = new Trf1PjePrimeiroGrauFonte;
    $bloco = $f->normalizar(['data' => [[
        'processos' => [['processo' => '0007700-04.2015.4.01.3600', 'grau' => 2, 'classe' => 'APELAÇÃO CÍVEL',
            'ultimas_movimentacoes' => [['data' => '14/10/2026 11:51:42', 'movimento' => 'Conclusos']], 'movimentacoes_nao_servidas' => true]],
        'pagina_atual' => 1, 'paginas' => 1, 'total_encontrado' => 1, 'relacao_truncada' => true,
        'periodos_pendentes' => [['grau' => 1, 'de' => '1960-01-01', 'ate' => '1999-12-31']],
    ]]])['trf1_pje_primeiro_grau'];

    expect($bloco['status'])->toBe('Positiva')->and($bloco['registros'][0]['instancia'])->toBe('2º grau')
        ->and($bloco['registros'][0]['ultima_movimentacao'])->toStartWith('2026-10-14')
        ->and($bloco['mensagem'])->toContain('Relação parcial', '300 processos')
        ->and($bloco['relacao_parcial'])->toBeTrue()
        ->and($bloco['mensagem'])->toContain('01/01/1960 a 31/12/1999 no 1º grau')
        ->and($bloco['mensagem'])->not->toContain('; ')
        // O aviso fica no fim do card, depois de toda a relação: o "278+" do topo é o que se vê.
        ->and($bloco['relacao_limitada'])->toBeTrue()
        ->and($f->colunasComprovante())->toHaveKey('instancia');

    $inteira = $f->normalizar(['data' => [['processos' => [['processo' => '0007700-04.2015.4.01.3600', 'grau' => 2]],
        'pagina_atual' => 1, 'paginas' => 1, 'total_encontrado' => 1, 'periodos_pendentes' => []]]])['trf1_pje_primeiro_grau'];
    expect($inteira['relacao_parcial'])->toBeFalse()->and($inteira['relacao_limitada'])->toBeFalse()->and($inteira['mensagem'])->not->toContain('Relação parcial');
});

it('vazio é Negativa e retry não vira bloco', function () {
    $f = new Trf1PjePrimeiroGrauFonte;

    expect($f->normalizar([], 'nao_encontrado')['trf1_pje_primeiro_grau']['status'])->toBe('Negativa')
        ->and($f->normalizar([], 'retry'))->toBe([]);
});

it('está na vitrine processual, na escada da família, na cota ordinária e com a marca do TRF1', function () {
    expect(config('advocacia.grupos.processual.fontes'))->toContain('trf1_pje_primeiro_grau')
        ->and(config('advocacia.catalogo_fontes.trf1_pje_primeiro_grau.uf_escopo'))->toBe(['AC', 'AM', 'AP', 'BA', 'DF', 'GO', 'MA', 'MT', 'PA', 'PI', 'RO', 'RR', 'TO'])
        ->and(config('advocacia.esferas.trf1_pje_primeiro_grau'))->toBe('federal')
        ->and(config('advocacia.precos_por_plano.trf1_pje_primeiro_grau.essencial'))->toBe(0.60)
        ->and(config('planos.ordinarias'))->toContain('trf1_pje_primeiro_grau')
        ->and(config('orgaos.por_fonte.trf1_pje_primeiro_grau'))->toBe('trf1')
        ->and(config('orgaos.marcas.trf1.nome'))->toBe('Tribunal Regional Federal da 1ª Região (TRF1)')
        ->and(app(FonteRegistry::class)->get('trf1_pje_primeiro_grau'))->toBeInstanceOf(Trf1PjePrimeiroGrauFonte::class);
});

it('explica o teto de uma janela do PJe do TRF1 nas duas APIs', function () {
    $linhas = collect(config('api_tribunais.processos'))->where('tribunal', 'trf1');
    expect($linhas)->toHaveCount(2);
    foreach ($linhas as $linha) {
        expect($linha['notas'][0]['paragrafos'][0])->toContain('300 processos', 'relacao_parcial');
    }
});
