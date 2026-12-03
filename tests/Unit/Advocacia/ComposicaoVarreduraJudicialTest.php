<?php

use App\Services\Advocacia\CatalogoFontesAvulsas;
use App\Services\Consultas\FonteRegistry;
use App\Services\Consultas\Fontes\Advocacia\TjspEsajPrimeiroGrauFonte;
use App\Services\Consultas\Fontes\Advocacia\Trf2ProcessosFonte;
use App\Services\Consultas\Fontes\Advocacia\TrtProcessosFonte;
use App\Services\Consultas\Fontes\Advocacia\TseProcessosFonte;
use App\Services\Monitoramento\ComposicaoVarreduraJudicial;
use App\Services\Monitoramento\ElegibilidadeVarreduraJudicial;

test('composicao cruza prova por pessoa com catalogo da conta e nao habilita fonte por numero', function () {
    config()->set('varredura_judicial.fontes.tjsp_esaj_primeiro_grau', [
        'pessoas' => ['PJ'], 'evidencia' => 'prova-teste', 'limite' => 'Acervo de teste',
    ]);
    $registry = Mockery::mock(FonteRegistry::class);
    $registry->shouldReceive('todas')->times(3)->andReturn([new TjspEsajPrimeiroGrauFonte, new TrtProcessosFonte, new Trf2ProcessosFonte, new TseProcessosFonte]);
    $catalogo = Mockery::mock(CatalogoFontesAvulsas::class);
    $catalogo->shouldReceive('chavesDisponiveis')->with('PJ', 123)->once()->andReturn(['tjsp_esaj_primeiro_grau', 'trt_processos']);
    $catalogo->shouldReceive('chavesDisponiveis')->with('PF', 123)->once()->andReturn(['tjsp_esaj_primeiro_grau']);
    $catalogo->shouldReceive('chavesDisponiveis')->with('PJ', 456)->once()->andReturn([]);
    $composicao = new ComposicaoVarreduraJudicial($registry, $catalogo, new ElegibilidadeVarreduraJudicial);

    $pj = $composicao->paraPessoa('PJ', 123);
    expect($pj['fontes'])->toBe(['tjsp_esaj_primeiro_grau'])
        ->and($pj['criminal_integral'])->toBeFalse()
        ->and($pj['pendencias'][0]['motivo'])->toBe('sem_descoberta_documental')
        ->and($pj['pendencias'][1])->toMatchArray(['chave' => 'trf2_processos', 'motivo' => 'relacao_fora_roteador'])
        ->and($pj['pendencias'][2])->toMatchArray(['chave' => 'tse_processos', 'motivo' => 'relacao_fora_roteador'])
        ->and($pj['pendencias'][2]['detalhe'])->toContain('603', 'não solicitar liberação')
        ->and($composicao->paraPessoa('PF', 123)['fontes'])->toBe([])
        ->and($composicao->paraPessoa('PJ', 456)['fontes'])->toBe([]);
});

test('PDPJ de reserva entra só onde nenhuma fonte própria cobre o tribunal (18/11/2026)', function () {
    $prova = ['pessoas' => ['PJ', 'PF'], 'evidencia' => 'prova-teste', 'limite' => 'Acervo de teste'];
    config()->set('varredura_judicial.fontes.tjsp_esaj_primeiro_grau', $prova);
    config()->set('varredura_judicial.fontes.pdpj_processos_tjsp', $prova);
    config()->set('varredura_judicial.fontes.pdpj_processos_tjac', $prova);
    $fontes = [
        new TjspEsajPrimeiroGrauFonte,
        new \App\Services\Consultas\Fontes\Advocacia\PdpjProcessosFonte('tjsp'),
        new \App\Services\Consultas\Fontes\Advocacia\PdpjProcessosFonte('tjac'),
    ];
    $registry = Mockery::mock(FonteRegistry::class);
    $registry->shouldReceive('todas')->andReturn($fontes);
    $catalogo = Mockery::mock(CatalogoFontesAvulsas::class);
    $catalogo->shouldReceive('chavesDisponiveis')->andReturn(array_map(fn ($f) => $f->chave(), $fontes));
    $composicao = new ComposicaoVarreduraJudicial($registry, $catalogo, new ElegibilidadeVarreduraJudicial);

    expect($fontes[1]->reserva())->toBeTrue()
        ->and($composicao->paraPessoa('PJ', 1)['fontes'])->toBe(['tjsp_esaj_primeiro_grau', 'pdpj_processos_tjac'])
        // Própria tirada da busca (`fontes_fora`): a reserva assume o tribunal.
        ->and($composicao->paraPessoa('PJ', 1, ['tjsp_esaj_primeiro_grau'])['fontes'])
        ->toBe(['tjsp_esaj_primeiro_grau', 'pdpj_processos_tjsp', 'pdpj_processos_tjac']);
});

test('PDPJ de reserva não vira card, mas conta como disponível para a composição', function () {
    config()->set('consultas.providers.pdpj.habilitado', true);
    $catalogo = app(CatalogoFontesAvulsas::class);
    $naVitrine = collect($catalogo->grupos())->flatMap(fn ($g) => array_column($g['fontes'], 'chave'))->all();

    expect($naVitrine)->not->toContain('pdpj_processos_tjsp')
        ->and($naVitrine)->toContain('pdpj_processos_tjes_g1', 'pdpj_processos_tjes_g2')
        ->and(collect($catalogo->grupos(null, null, true))->flatMap(fn ($g) => array_column($g['fontes'], 'chave'))->all())
        ->toContain('pdpj_processos_tjsp');
});

test('PDPJ de reserva por grau entra só no grau que a fonte própria não cobre', function () {
    $prova = ['pessoas' => ['PJ', 'PF'], 'evidencia' => 'prova-teste', 'limite' => 'Acervo de teste'];
    $propria = new class extends \App\Services\Consultas\Fontes\Advocacia\PdpjProcessosFonte
    {
        public function __construct()
        {
            parent::__construct('trf5');
        }

        public function chave(): string
        {
            return 'trf5_propria_segundo_grau';
        }

        public function reserva(): bool
        {
            return false;
        }

        public function grausAtendidos(): array
        {
            return [2];
        }
    };
    $fontes = [
        $propria,
        new \App\Services\Consultas\Fontes\Advocacia\PdpjProcessosFonte('trf5'),
        new \App\Services\Consultas\Fontes\Advocacia\PdpjProcessosFonte('trf5', 1),
        new \App\Services\Consultas\Fontes\Advocacia\PdpjProcessosFonte('trf5', 2),
    ];
    foreach ($fontes as $f) {
        config()->set('varredura_judicial.fontes.'.$f->chave(), $prova);
    }
    $registry = Mockery::mock(FonteRegistry::class);
    $registry->shouldReceive('todas')->andReturn($fontes);
    $catalogo = Mockery::mock(CatalogoFontesAvulsas::class);
    $catalogo->shouldReceive('chavesDisponiveis')->andReturn(array_map(fn ($f) => $f->chave(), $fontes));
    $composicao = new ComposicaoVarreduraJudicial($registry, $catalogo, new ElegibilidadeVarreduraJudicial);

    expect($composicao->paraPessoa('PJ', 1)['fontes'])->toBe(['trf5_propria_segundo_grau', 'pdpj_processos_trf5_g1'])
        // Sem a própria: a reserva inteira, nunca as variantes por grau junto.
        ->and($composicao->paraPessoa('PJ', 1, ['trf5_propria_segundo_grau'])['fontes'])
        ->toBe(['trf5_propria_segundo_grau', 'pdpj_processos_trf5']);
});

test('no TJMG a PDPJ combinada entra na busca nacional ao lado do eproc, sem as por grau (03/12/2026)', function () {
    $prova = ['pessoas' => ['PJ', 'PF'], 'evidencia' => 'prova-teste', 'limite' => 'Acervo de teste'];
    $fontes = [
        new \App\Services\Consultas\Fontes\Advocacia\TjmgEprocPrimeiroGrauFonte,
        new \App\Services\Consultas\Fontes\Advocacia\TjmgEprocSegundoGrauFonte,
        new \App\Services\Consultas\Fontes\Advocacia\PdpjProcessosFonte('tjmg'),
        new \App\Services\Consultas\Fontes\Advocacia\PdpjProcessosFonte('tjmg', 1),
        new \App\Services\Consultas\Fontes\Advocacia\PdpjProcessosFonte('tjmg', 2),
    ];
    foreach ($fontes as $f) {
        config()->set('varredura_judicial.fontes.'.$f->chave(), $prova);
    }
    $registry = Mockery::mock(FonteRegistry::class);
    $registry->shouldReceive('todas')->andReturn($fontes);
    $catalogo = Mockery::mock(CatalogoFontesAvulsas::class);
    $catalogo->shouldReceive('chavesDisponiveis')->andReturn(array_map(fn ($f) => $f->chave(), $fontes));
    $composicao = new ComposicaoVarreduraJudicial($registry, $catalogo, new ElegibilidadeVarreduraJudicial);

    expect($composicao->paraPessoa('PF', 1)['fontes'])->toBe(['tjmg_eproc_primeiro_grau', 'tjmg_eproc_segundo_grau', 'pdpj_processos_tjmg'])
        ->and($composicao->paraPessoa('PJ', 1, ['tjmg_eproc_segundo_grau'])['fontes'])->not->toContain('pdpj_processos_tjmg_g2');
});
