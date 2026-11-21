<?php

use App\Services\Advocacia\CatalogoFontesAvulsas;
use App\Services\Advocacia\CatalogoPerguntas;
use App\Support\Planos\EscadaPlanos;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(fn () => $this->seed(\Database\Seeders\ConsultaPerguntaSeeder::class));

it('deriva certidão por tribunal e matéria, cobrindo o grupo judicial inteiro', function () {
    $catalogo = app(CatalogoPerguntas::class);
    $chaves = array_column($catalogo->todas('PF'), 'chave');

    expect($chaves)->toContain('certidoes_tjgo_civel', 'certidoes_tjgo_criminal');

    foreach ((array) config('advocacia.grupos.judicial.fontes') as $f) {
        expect($catalogo->perguntasDaFonte($f))->not->toBeEmpty("fonte {$f} sem pergunta");
    }
});

it('separa 1º e 2º grau dentro da mesma pergunta de matéria', function () {
    $p = app(CatalogoPerguntas::class)->de('certidoes_tjgo_civel');

    expect($p->fontes)->toContain('certidao_tjgo_civel_1g_pf', 'certidao_tjgo_civel_2g_pf');
});

it('segue a regra de uf das processos_* e deixa tribunal federal ou superior sem uf', function () {
    $c = app(CatalogoPerguntas::class);

    expect($c->de('certidoes_tjgo_civel')->uf)->toBe('GO')
        ->and($c->de('certidoes_tjdft_civel')->uf)->toBe('DF')
        ->and($c->de('certidoes_stj_geral')->uf)->toBeNull()
        ->and($c->de('certidoes_trf3_criminal')->uf)->toBeNull();
});

it('casa a matéria pelo nome da chave e deixa o resto em outras', function () {
    $c = app(CatalogoPerguntas::class);

    expect($c->de('certidoes_tjto_falencia')->fontes)->toContain('certidao_tjto_falencia_1g')
        ->and($c->de('certidoes_tjsp_falencia')->fontes)->toContain('certidao_tjsp_falencias')
        ->and($c->de('certidoes_trf6_eleitoral')->fontes)->toContain('certidao_trf6_eleitoral')
        ->and($c->de('certidoes_tjgo_outras')->fontes)->toContain('certidao_tjgo_licitacao');
});

it('só marca por padrão fonte ordinária e disponível', function () {
    $catalogo = app(CatalogoPerguntas::class);
    $disp = array_flip(app(CatalogoFontesAvulsas::class)->chavesDisponiveis());

    foreach ($catalogo->todas() as $p) {
        if (! str_starts_with($p->chave, 'certidoes_')) {
            continue;
        }
        foreach ($p->padrao as $f) {
            expect(EscadaPlanos::ordinaria($f) && isset($disp[$f]))->toBeTrue("{$f} em {$p->chave}");
        }
    }
});

it('reconhece as matérias novas pela chave da fonte', function () {
    $c = app(CatalogoPerguntas::class);

    expect($c->de('certidoes_tjto_execucao_fiscal')->fontes)->toContain('certidao_tjto_execucao_fiscal_1g')
        ->and($c->de('certidoes_tjrs_execucao_fiscal')->fontes)->toContain('certidao_tjrs_execucao_fiscal')
        ->and($c->de('certidoes_tjsp_execucao_penal')->fontes)->toContain('certidao_tjsp_execucao_penal')
        ->and($c->de('certidoes_tjba_familia_sucessoes')->fontes)->toContain('certidao_tjba_inventario', 'certidao_tjba_interdicao')
        ->and($c->de('certidoes_tjto_familia_sucessoes')->fontes)->toContain('certidao_tjto_tutela_curatela_1g')
        ->and($c->de('certidoes_trt_trabalhista')->fontes)->toContain('ceat_trt', 'ceat_trt_digital')
        ->and($c->de('certidoes_mpt_trabalhista')->fontes)->toContain('certidao_mpt');
});

it('certidão única do órgão vira geral, com texto que diz isso', function () {
    $c = app(CatalogoPerguntas::class);

    foreach (['stj', 'trf', 'mpf', 'tjsc', 'tjsp', 'tjes'] as $t) {
        $p = $c->de("certidoes_{$t}_geral");
        expect($p)->not->toBeNull("certidoes_{$t}_geral")
            ->and($p->texto)->toStartWith('Há certidão do ')->toContain('contra este alvo');
    }
    expect($c->de('certidoes_tjsp_geral')->fontes)->toBe(['certidao_tjsp']);
});

it('lista exata do que ainda cai em outras, para a próxima mudança de catálogo ficar visível', function () {
    $outras = [];
    foreach (app(CatalogoPerguntas::class)->todas() as $p) {
        if (str_starts_with($p->chave, 'certidoes_') && str_ends_with($p->chave, '_outras')) {
            $outras = array_merge($outras, $p->fontes);
        }
    }
    sort($outras);

    expect($outras)->toBe([
        'certidao_tjgo_autoria_pf',
        'certidao_tjgo_autoria_pj',
        'certidao_tjgo_licitacao',
        'certidao_tjgo_manual_1g_pf',
        'certidao_tjgo_manual_2g_pf',
        'certidao_tjgo_manual_2g_pj',
        'certidao_tjgo_narrativa_digital',
        'certidao_tjgo_narrativa_fisica',
        'certidao_tjgo_pratica_forense',
    ]);
});

it('mapeia execução genérica, fazendária e especial', function () {
    $c = app(CatalogoPerguntas::class);

    expect($c->de('certidoes_tjgo_execucao')->fontes)->toContain('certidao_tjgo_execucao')
        ->and($c->de('certidoes_tjrs_execucao')->fontes)->toBe(['certidao_tjrs_execucao_patrimonial'])
        ->and($c->de('certidoes_tjrj_execucao_fiscal')->fontes)->toBe(['certidao_tjrj_fazendaria'])
        ->and($c->de('certidoes_tjdft_juizado')->fontes)->toBe(['certidao_tjdft_especial']);
});

it('matéria vence rito: juizado cível e criminal ficam em cível e criminal', function () {
    $c = app(CatalogoPerguntas::class);

    expect($c->de('certidoes_tjba_civel')->fontes)->toContain('certidao_tjba_juizado_civel')
        ->and($c->de('certidoes_tjba_criminal')->fontes)->toContain('certidao_tjba_juizado_criminal')
        ->and($c->de('certidoes_tjba_juizado'))->toBeNull();
});
