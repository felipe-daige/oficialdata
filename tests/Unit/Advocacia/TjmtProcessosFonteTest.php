<?php

use App\Services\Consultas\FonteRegistry;
use App\Services\Consultas\Fontes\Advocacia\TjmtProcessosFonte;
use App\Services\Consultas\ProviderResolver;
use App\Services\Consultas\Providers\ProviderObservado;
use App\Services\Monitoramento\TribunalRouter;

if (! function_exists('tjmtLiberar')) {
    function tjmtLiberar(bool $liberar = true): void
    {
        config([
            'consultas.providers.tjmt_consulta.habilitado' => true,
            'advocacia.fontes_publicas_liberadas' => $liberar ? ['tjmt_processos'] : [],
        ]);
    }
}

it('descreve a fonte do TJMT: card único, dois graus, origem gratuita, 60 por página até 166', function () {
    $f = new TjmtProcessosFonte;

    expect($f->chave())->toBe('tjmt_processos')
        ->and($f->provider())->toBe('tjmt_consulta')
        ->and($f->slug())->toBe('tjmt/consulta-processual')
        ->and($f->siglaCurta())->toBe('TJMT')
        ->and($f->tribunaisAtendidos())->toBe(['8.11'])
        ->and($f->grausAtendidos())->toBe([1, 2])
        ->and($f->custoCreditos())->toBe(0.0)
        ->and($f->aceitaPessoa())->toBe(['PF', 'PJ'])
        ->and($f->aceitaNumeroProcesso())->toBeTrue()
        ->and($f->aceitaBuscaPorDocumento())->toBeTrue()
        ->and($f->paginasPorChamada())->toBe(60)
        // Alcance da origem com páginas reais (compráveis), NÃO teto sem continuação.
        ->and($f->paginaMaximaConsultavel())->toBe(166)
        ->and($f->tetoDaRelacao())->toBeNull();
});

it('só fica pronta habilitada E liberada', function () {
    tjmtLiberar(false);
    expect((new TjmtProcessosFonte)->pronta())->toBeFalse();

    tjmtLiberar();
    expect((new TjmtProcessosFonte)->pronta())->toBeTrue();

    config(['consultas.providers.tjmt_consulta.habilitado' => false]);
    expect((new TjmtProcessosFonte)->pronta())->toBeFalse();
});

it('resolve o provider pelo motor observado usado pelos jobs', function () {
    $provider = app(ProviderResolver::class)->resolver('tjmt_consulta');

    expect($provider)->toBeInstanceOf(ProviderObservado::class)
        ->and($provider->nome())->toBe('tjmt_consulta');
});

it('o monitoramento passa a cobrir 8.11 com a fonte pronta, e só então', function () {
    app()->instance(FonteRegistry::class, new FonteRegistry([new TjmtProcessosFonte]));

    tjmtLiberar();
    expect(app(TribunalRouter::class)->cobre('1034124-04.2026.8.11.0000', 2))->toBeTrue()
        ->and(app(TribunalRouter::class)->resolver('1034124-04.2026.8.11.0000', 2))->toBeInstanceOf(TjmtProcessosFonte::class);

    tjmtLiberar(false);
    expect(app(TribunalRouter::class)->cobre('1034124-04.2026.8.11.0000', 2))->toBeFalse();
});

it('grava o grau do PROCESSO, não o primeiro grau da fonte', function () {
    $f = new TjmtProcessosFonte;

    expect($f->dadosProcessoDe(['processo' => '1034124-04.2026.8.11.0000', 'grau' => 2, 'classe' => 'AGRAVO DE INSTRUMENTO'])['grau'])->toBe(2)
        ->and($f->dadosProcessoDe(['processo' => '0001592-26.2019.8.11.0004', 'grau' => 1])['grau'])->toBe(1)
        ->and($f->dadosProcessoDe(['processo' => '0001592-26.2019.8.11.0004']))->not->toHaveKey('grau');
});

it('o card diz instância e sistema, e explica o alcance de 9.960 da consulta pública', function () {
    $raw = ['data' => [[
        'processos' => [
            ['processo' => '1043342-56.2026.8.11.0000', 'grau' => 2, 'sistema_origem' => 'PJe', 'classe' => 'AGRAVO DE INSTRUMENTO',
                'leitura_rasa' => true, 'movimentacoes_nao_servidas' => true],
            ['processo' => '0001592-26.2019.8.11.0004', 'grau' => 1, 'sistema_origem' => 'Apolo', 'situacao' => 'Arquivado',
                'ultimas_movimentacoes' => [['data' => '07/11/2023', 'movimento' => 'Arquivado definitivamente']]],
        ],
        'pagina_atual' => 1, 'paginas' => 1888, 'total_encontrado' => 113258, 'fichas_truncadas' => 0, 'resultados_restritos' => 0,
    ]]];

    $b = (new TjmtProcessosFonte)->normalizar($raw)['tjmt_processos'];

    expect($b['status'])->toBe('Positiva')
        ->and($b['total_registros'])->toBe(113258)
        ->and($b['tem_mais_paginas'])->toBeTrue()
        ->and($b['relacao_limitada'])->toBeFalse()
        ->and($b['registros'][0]['instancia'])->toBe('2º grau · PJe')
        ->and($b['registros'][1]['instancia'])->toBe('1º grau · Apolo')
        ->and($b['registros'][0]['total_movimentacoes'])->toBe('não servidas pela origem nesta consulta')
        ->and($b['registros'][1]['total_movimentacoes'])->toBe('1')
        ->and($b['mensagem'])->toContain('113.258')->toContain('9.960');
});

it('página só com processos em segredo de justiça é Indeterminado, nunca nada consta', function () {
    $raw = ['data' => [['processos' => [], 'pagina_atual' => 1, 'paginas' => 1, 'total_encontrado' => 1,
        'fichas_truncadas' => 0, 'resultados_restritos' => 1]]];

    $b = (new TjmtProcessosFonte)->normalizar($raw)['tjmt_processos'];

    expect($b['status'])->toBe('Indeterminado')
        ->and($b['nada_consta'])->toBeFalse()
        ->and($b['resultados_restritos'])->toBe(1)
        ->and($b['mensagem'])->toContain('segredo de justiça');
});

it('busca por OAB só entra quando a config a liga (prova com OAB/MT de controle)', function () {
    config(['consultas.providers.tjmt_consulta.busca_por_oab' => false]);
    expect((new TjmtProcessosFonte)->aceitaBuscaPorOab())->toBeFalse()
        ->and((new TjmtProcessosFonte)->params(['oab' => 'MT20607']))->not->toHaveKey('oab');

    config(['consultas.providers.tjmt_consulta.busca_por_oab' => true]);
    expect((new TjmtProcessosFonte)->params(['oab' => 'MT20607'])['oab'])->toBe('MT20607');
});
