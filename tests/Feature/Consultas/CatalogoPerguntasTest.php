<?php

use App\Models\ConsultaPergunta;
use App\Services\Advocacia\CatalogoPerguntas;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

it('deriva uma pergunta por tribunal a partir das fontes processuais', function () {
    $perguntas = app(CatalogoPerguntas::class)->todas('PJ');
    $chaves = array_column($perguntas, 'chave');

    expect($chaves)->toContain('processos_tjba')
        ->and(collect($perguntas)->firstWhere('chave', 'processos_tjba')->fontes)
        ->toContain('tjba_saj_primeiro_grau', 'tjba_pje_primeiro_grau', 'tjba_projudi_primeiro_grau', 'tjba_eproc_primeiro_grau');
});

it('monta as duas perguntas de integridade a partir da config composta', function () {
    $perguntas = app(CatalogoPerguntas::class)->todas('PJ');
    $sancoes = collect($perguntas)->firstWhere('chave', 'sancoes_impedimentos');

    expect($sancoes->fontes)->toHaveCount(16)
        ->and($sancoes->padrao)->toBe(array_values(array_filter(
            $sancoes->fontes,
            fn ($f) => \App\Support\Planos\EscadaPlanos::ordinaria($f),
        )))   // 12 em produção, 7 na suíte (phpunit.xml força 5 para a InfoSimples)
        ->and(collect($perguntas)->firstWhere('chave', 'risco_internacional')->fontes)
        ->toEqual(['ofac_sancoes', 'onu_sancoes', 'icij_offshore_leaks']);
});

it('toda fonte da fase 1 pertence a pelo menos uma pergunta', function () {
    $perguntas = app(CatalogoPerguntas::class)->todas();
    $fontes = array_merge(
        (array) config('advocacia.grupos.processual.fontes'),
        (array) config('advocacia.grupos.integridade.fontes'),
    );

    foreach ($fontes as $f) {
        $n = count(array_filter($perguntas, fn ($p) => in_array($f, $p->fontes, true)));
        expect($n)->toBeGreaterThanOrEqual(1, "fonte {$f} em {$n} perguntas");
    }
});

it('toda fonte processual cai em exatamente um processos_*', function () {
    $perguntas = app(CatalogoPerguntas::class)->todas();
    $compostas = [];
    foreach ((array) config('advocacia.perguntas_compostas', []) as $def) {
        $compostas = array_merge($compostas, (array) ($def['fontes'] ?? []));
    }

    foreach ((array) config('advocacia.grupos.processual.fontes') as $f) {
        if (in_array($f, $compostas, true)) {
            continue;
        }
        $n = count(array_filter($perguntas, fn ($p) => str_starts_with($p->chave, 'processos_') && in_array($f, $p->fontes, true)));
        expect($n)->toBe(1, "fonte processual {$f} em {$n} processos_*");
    }
});

it('nenhuma fonte fora do padrao e ordinaria, e padrao esta contido em fontes', function () {
    $disp = array_flip(app(\App\Services\Advocacia\CatalogoFontesAvulsas::class)->chavesDisponiveis());
    foreach (app(CatalogoPerguntas::class)->todas() as $p) {
        expect(array_diff($p->padrao, $p->fontes))->toBe([], "{$p->chave}: padrao fora de fontes");
        foreach (array_diff($p->fontes, $p->padrao) as $f) {
            // Certidões de tribunal só marcam por padrão o que está disponível (promessa falsa na tela).
            expect(\App\Support\Planos\EscadaPlanos::ordinaria($f) && ! (str_starts_with($p->chave, 'certidoes_') && ! isset($disp[$f])))->toBeFalse("{$p->chave}: {$f} e ordinaria e ficou fora do padrao");
        }
    }
});

it('tjdft usa a UF real DF', function () {
    expect(app(CatalogoPerguntas::class)->de('processos_tjdft')->uf)->toBe('DF');
});

it('devolve todas as perguntas de uma fonte compartilhada', function () {
    $this->seed(\Database\Seeders\ConsultaPerguntaSeeder::class);

    expect(app(CatalogoPerguntas::class)->perguntasDaFonte('cadastro_quod'))
        ->toContain('quem_e', 'como_paga');
});

it('une perguntas derivadas de tribunal e perguntas do banco', function () {
    $this->seed(\Database\Seeders\ConsultaPerguntaSeeder::class);
    $chaves = array_column(app(CatalogoPerguntas::class)->todas('PF'), 'chave');

    expect($chaves)->toContain('processos_tjsp')->and($chaves)->toContain('quem_e');
});

it('não cobra duas vezes a fonte que está em duas perguntas marcadas', function () {
    $this->seed(\Database\Seeders\ConsultaPerguntaSeeder::class);
    $catalogo = app(CatalogoPerguntas::class);
    $fontes = array_merge($catalogo->de('quem_e')->fontes, $catalogo->de('como_paga')->fontes);

    expect(array_count_values($fontes)['cadastro_quod'])->toBe(2)
        ->and(array_count_values(array_unique($fontes))['cadastro_quod'])->toBe(1);
});

it('daFonte continua devolvendo a primeira pergunta da fonte', function () {
    $this->seed(\Database\Seeders\ConsultaPerguntaSeeder::class);
    $catalogo = app(CatalogoPerguntas::class);

    expect($catalogo->daFonte('cadastro_quod'))->toBe('quem_e');
});

it('o banco vence a pergunta derivada em colisão de chave', function () {
    ConsultaPergunta::create([
        'chave' => 'processos_tjba', 'rotulo' => 'Corrigida', 'texto' => 'Texto corrigido?', 'eixo' => 'processos',
        'fontes' => ['tjba_saj_primeiro_grau'], 'padrao' => [], 'cobertura' => 'nacional', 'ordem' => 1, 'ativo' => true,
    ]);
    $catalogo = app(CatalogoPerguntas::class);
    $doTjba = array_filter($catalogo->todas(), fn ($p) => $p->chave === 'processos_tjba');

    expect($doTjba)->toHaveCount(1)
        ->and($catalogo->de('processos_tjba')->rotulo)->toBe('Corrigida');
});

it('pergunta inativa no banco não entra', function () {
    ConsultaPergunta::create([
        'chave' => 'inativa_x', 'rotulo' => 'X', 'texto' => 'X?', 'eixo' => 'identidade',
        'fontes' => ['cadastro_quod'], 'padrao' => [], 'cobertura' => 'nacional', 'ordem' => 1, 'ativo' => false,
    ]);

    expect(app(CatalogoPerguntas::class)->de('inativa_x'))->toBeNull();
});

it('pergunta que declara não entregar permanece na lista mesmo sem fonte visível', function () {
    foreach (['sem_entrega', 'fora_do_catalogo'] as $i => $cobertura) {
        ConsultaPergunta::create([
            'chave' => "nao_entrega_{$i}", 'rotulo' => 'N', 'texto' => 'N?', 'eixo' => 'identidade',
            'fontes' => [], 'padrao' => [], 'cobertura' => $cobertura, 'resposta' => 'Não entregamos.',
            'uf' => $i === 0 ? 'SP' : null, 'tipo_pessoa' => $i === 0 ? 'PF' : null, 'ordem' => 1, 'ativo' => true,
        ]);
    }
    ConsultaPergunta::create([
        'chave' => 'com_fonte_invisivel', 'rotulo' => 'C', 'texto' => 'C?', 'eixo' => 'identidade',
        'fontes' => ['fonte_que_nao_existe'], 'padrao' => [], 'cobertura' => 'nacional', 'ordem' => 1, 'ativo' => true,
    ]);

    $chaves = array_column(app(CatalogoPerguntas::class)->todas('PF'), 'chave');
    $p = app(CatalogoPerguntas::class)->de('nao_entrega_1');
    $comUf = app(CatalogoPerguntas::class)->de('nao_entrega_0');

    expect($chaves)->toContain('nao_entrega_0', 'nao_entrega_1')
        ->and($chaves)->not->toContain('com_fonte_invisivel')
        ->and($p->cobertura)->toBe('fora_do_catalogo')
        ->and($p->resposta)->toBe('Não entregamos.')
        ->and($comUf->uf)->toBe('SP');

    // 🔴 O filtro de TIPO vence a regra de não entregar (`nao_entrega_0` é PF): era aqui que
    // `todas()` e `semEntrega()` discordavam sobre o mesmo alvo, porque só a segunda filtrava.
    $pj = array_column(app(CatalogoPerguntas::class)->todas('PJ'), 'chave');
    expect($pj)->not->toContain('nao_entrega_0')
        ->and($pj)->toContain('nao_entrega_1')
        ->and(array_column(app(CatalogoPerguntas::class)->semEntrega('PJ'), 'chave'))->not->toContain('nao_entrega_0');
});

it('filtra pergunta do banco pelo tipo de pessoa do alvo', function () {
    foreach ([['so_pf', 'PF'], ['so_pj', 'PJ'], ['ambos', null]] as [$chave, $tp]) {
        ConsultaPergunta::create([
            'chave' => $chave, 'rotulo' => $chave, 'texto' => '?', 'eixo' => 'identidade', 'tipo_pessoa' => $tp,
            'fontes' => ['cadastro_quod'], 'padrao' => [], 'cobertura' => 'nacional', 'ordem' => 1, 'ativo' => true,
        ]);
    }
    $catalogo = app(CatalogoPerguntas::class);
    $pj = array_column($catalogo->todas('PJ'), 'chave');
    $pf = array_column($catalogo->todas('PF'), 'chave');

    expect($pj)->toContain('so_pj', 'ambos')->and($pj)->not->toContain('so_pf')
        ->and($pf)->toContain('so_pf', 'ambos')->and($pf)->not->toContain('so_pj');
});
