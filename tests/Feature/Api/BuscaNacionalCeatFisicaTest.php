<?php

use App\Models\ConsultaLote;
use App\Models\User;
use App\Services\Advocacia\CatalogoFontesAvulsas;
use App\Services\Api\BuscaNacional\FatiasBuscaNacional;
use App\Services\Api\BuscaNacional\ProjecaoBuscaNacional;
use App\Services\Api\EspecificacaoBuscaProcessualNacional;
use App\Services\Consultas\FonteRegistry;
use App\Services\Consultas\Fontes\Advocacia\CeatDigitalTrtNacionalFonte;
use App\Services\Consultas\Fontes\Advocacia\CeatTrtNacionalFonte;
use App\Services\Consultas\PjeCertidoes\CeatPjeDocumento;
use App\Services\Monitoramento\ComposicaoVarreduraJudicial;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

/**
 * CEAT "física" dentro da busca processual nacional (Felipe, 16/11/2026: "comece pela CEAT física").
 * Só os TRTs cuja CEAT oficial NÃO é o app do PJe — nos outros a física é o mesmo documento da
 * Digital, que a busca já consulta. Spec: docs/plataforma/api/busca-processual-nacional.md §11.
 */
const DOC_CEAT_FISICA = '19131243000197';

function ceatFisicaLigada(): void
{
    config([
        'api.busca_nacional.ceat_fisica' => true,
        'services.twocaptcha.key' => 'chave-de-teste',
        'advocacia.fontes_publicas_liberadas' => array_values(array_unique([
            ...(array) config('advocacia.fontes_publicas_liberadas', []), 'ceat_trt_direta',
        ])),
    ]);
}

it('registra uma chave por TRT de acervo próprio, nenhuma onde a física é o app do PJe', function () {
    $chaves = CeatTrtNacionalFonte::chaves();

    expect($chaves)->toBe(array_map(fn (int $n) => 'ceat_trt_nacional_trt'.$n, CeatTrtNacionalFonte::TRTS));
    foreach ([4, 6, 9, 10, 12, 13, 14, 16, 17, 19, 20, 23, 24] as $pje) {
        expect(in_array($pje, CeatTrtNacionalFonte::TRTS, true))->toBeFalse("TRT{$pje} duplicaria a Digital");
    }
    foreach (CeatTrtNacionalFonte::TRTS as $trt) {
        $fonte = app(FonteRegistry::class)->get('ceat_trt_nacional_trt'.$trt);
        expect($fonte)->toBeInstanceOf(CeatTrtNacionalFonte::class)
            ->and($fonte->trt())->toBe($trt)
            ->and($fonte->segmentoCnj())->toBe('5.'.str_pad((string) $trt, 2, '0', STR_PAD_LEFT))
            ->and($fonte->provider())->toBe('ceat_direta');
    }
});

it('fica fora do catálogo avulso e da composição da tela', function () {
    ceatFisicaLigada();
    $catalogo = app(CatalogoFontesAvulsas::class)->chavesDisponiveis();
    expect(array_intersect($catalogo, CeatTrtNacionalFonte::chaves()))->toBe([]);

    foreach (['PJ', 'PF'] as $tipo) {
        $fontes = app(ComposicaoVarreduraJudicial::class)->paraPessoa($tipo, 0)['fontes'];
        expect(array_intersect($fontes, CeatTrtNacionalFonte::chaves()))->toBe([]);
    }
});

it('o plano só leva a física com a chave ligada e o gate da direta de pé, depois da Digital', function () {
    $spec = app(EspecificacaoBuscaProcessualNacional::class);

    config(['api.busca_nacional.ceat_fisica' => false]);
    expect(array_intersect($spec->fontesPara('PJ', 0), CeatTrtNacionalFonte::chaves()))->toBe([]);

    ceatFisicaLigada();
    config(['egresso.sobrepor' => '*=direto', 'consultas.providers.ceat_legado.ativos' => [3]]);
    $plano = $spec->fontesPara('PJ', 0);
    $comCaminho = array_values(array_filter(CeatTrtNacionalFonte::chaves(), fn ($c) => app(FonteRegistry::class)->get($c)->temCaminhoProprio()));
    expect(array_values(array_intersect($plano, CeatTrtNacionalFonte::chaves())))->toBe($comCaminho)
        ->and($comCaminho)->toContain('ceat_trt_nacional_trt3')
        // Sem caminho próprio (só revenda) o TRT nem entra no plano nem na doc.
        ->and($plano)->not->toContain('ceat_trt_nacional_trt1');
    $digitais = array_keys(array_intersect($plano, CeatDigitalTrtNacionalFonte::chaves()));
    if ($digitais !== []) {
        expect(max($digitais))->toBeLessThan(min(array_keys(array_intersect($plano, CeatTrtNacionalFonte::chaves()))));
    }

    config(['api.busca_nacional.fontes_fora' => ['ceat_trt_nacional_trt3']]);
    expect($spec->fontesPara('PJ', 0))->not->toContain('ceat_trt_nacional_trt3')->toContain('ceat_trt_nacional_trt2');

    config(['advocacia.fontes_publicas_liberadas' => array_values(array_diff(
        (array) config('advocacia.fontes_publicas_liberadas'), ['ceat_trt_direta'],
    ))]);
    expect(array_intersect($spec->fontesPara('PJ', 0), CeatTrtNacionalFonte::chaves()))->toBe([]);
});

it('aplica só onde o TRT tem caminho nosso; TRT2 exige o nome do alvo', function () {
    ceatFisicaLigada();
    config(['egresso.sobrepor' => '*=direto']);
    $alvo = ['documento' => DOC_CEAT_FISICA, 'tipo_pessoa' => 'PJ', 'canal' => 'api'];
    $registry = app(FonteRegistry::class);

    expect($registry->get('ceat_trt_nacional_trt3')->aplicavelPara($alvo))->toBeTrue()
        ->and($registry->get('ceat_trt_nacional_trt2')->aplicavelPara($alvo))->toBeFalse()
        ->and($registry->get('ceat_trt_nacional_trt2')->aplicavelPara($alvo + ['razao_social' => 'EMPRESA LTDA']))->toBeTrue();

    // Sem caminho direto (TRT1 com o legado desligado) não roda: a revenda paga nunca entra na busca.
    config(['consultas.providers.ceat_legado.ativos' => [3]]);
    expect($registry->get('ceat_trt_nacional_trt1')->aplicavelPara($alvo))->toBeFalse();

    // O requerente do TRT18 é injetado no job (`SolicitanteConta`), não no aceite.
    config(['consultas.providers.ceat_rpa.trts' => [7, 18]]);
    expect($registry->get('ceat_trt_nacional_trt18')->params($alvo)['trt'])->toBe(18);
});

it('os params fixam o TRT da região, não o da jurisdição do alvo', function () {
    $params = app(FonteRegistry::class)->get('ceat_trt_nacional_trt15')
        ->params(['documento' => DOC_CEAT_FISICA, 'uf' => 'MG', 'razao_social' => 'X']);

    expect($params['trt'])->toBe(15)->and($params['documento'])->toBe(DOC_CEAT_FISICA)->and($params['nome'])->toBe('X');
});

it('positiva vira registros, sem os achados só pelo nome', function () {
    $fonte = app(FonteRegistry::class)->get('ceat_trt_nacional_trt2');
    $bloco = $fonte->normalizar(['data' => [[
        'veredito' => CeatPjeDocumento::POSITIVA, 'documento_certidao' => '19131243', 'documento_consultado' => '19131243',
        'trt' => 2, 'total_processos' => 2,
        'processos_por_vara' => [
            ['vara' => '5ª Vara do Trabalho de São Paulo', 'processos' => ['0001234-56.1999.5.02.0005']],
            ['vara' => 'Só pelo nome (possível homônimo)', 'processos' => ['0009999-00.2001.5.02.0001']],
        ],
    ]]])['ceat_trt_nacional_trt2'];

    expect($bloco['status'])->toBe('Positiva')
        ->and($bloco['registros'])->toBe([['processo' => '0001234-56.1999.5.02.0005', 'vara' => '5ª Vara do Trabalho de São Paulo']])
        ->and($bloco['total_registros'])->toBe(2)
        ->and($bloco['tem_mais_paginas'])->toBeFalse();
});

it('as fatias põem a física em pedaços próprios, depois da Digital', function () {
    config(['api.busca_nacional.ceat_fisica_por_fatia' => 2]);
    $fatias = FatiasBuscaNacional::de(['tjsp_esaj_primeiro_grau', ...CeatDigitalTrtNacionalFonte::chaves(), ...CeatTrtNacionalFonte::chaves()]);
    $fisica = array_values(array_filter($fatias, fn ($f) => str_starts_with($f[0], 'ceat_trt_nacional_')));

    expect(array_merge(...$fisica))->toBe(CeatTrtNacionalFonte::chaves());
    foreach ($fisica as $pedaco) {
        expect(count($pedaco))->toBeLessThanOrEqual(2);
    }
});

it('a projeção nomeia o TRT e deixa o grau nulo', function () {
    $owner = User::factory()->create();
    $lote = ConsultaLote::create([
        'user_id' => $owner->id, 'status' => ConsultaLote::STATUS_CONCLUIDO, 'total_participantes' => 1,
        'creditos_cobrados' => 3.90, 'tab_id' => 't', 'fontes_selecionadas' => ['ceat_trt_nacional_trt3'],
        'origem' => ConsultaLote::ORIGEM_API,
        'resultado_resumo' => ['api_slug' => 'busca-processual-nacional', 'busca_nacional' => [
            'documento' => DOC_CEAT_FISICA, 'fontes' => ['ceat_trt_nacional_trt3'],
            'precos' => ['ceat_trt_nacional_trt3' => 0.10],
        ]],
    ]);
    $saida = app(ProjecaoBuscaNacional::class)->projetar($lote, [
        'ceat_trt_nacional_trt3' => ['status' => 'Positiva', 'total_registros' => 1, 'relacao_limitada' => false,
            'registros' => [['processo' => '0000123-45.1998.5.03.0001', 'vara' => '1ª Vara do Trabalho de BH']]],
    ], now());

    expect($saida['tribunais'][0]['tribunal'])->toBe('TRT3')
        ->and($saida['tribunais'][0]['grau'])->toBeNull()
        ->and($saida['tribunais'][0]['estado'])->toBe('positiva');
});

it('a cobertura marca a física na linha do TRT e soma uma pesquisa por região', function () {
    ceatFisicaLigada();
    config(['api.busca_nacional.ceat_digital' => false]);

    $cob = app(\App\Services\Api\BuscaNacional\CoberturaBuscaNacional::class)->montar();
    $trt3 = collect($cob['linhas'])->first(fn ($l) => $l['tribunal'] === 'TRT3');

    expect($trt3)->not->toBeNull()
        ->and($trt3['esfera'])->toBe('trabalhista')
        ->and($trt3['PJ'])->toBe(\App\Services\Api\BuscaNacional\CoberturaBuscaNacional::ROTULO_CEAT_FISICA);

    config(['api.busca_nacional.ceat_fisica' => false]);
    $sem = app(\App\Services\Api\BuscaNacional\CoberturaBuscaNacional::class)->montar();
    expect($cob['tipos']['PJ']['pesquisas'] - $sem['tipos']['PJ']['pesquisas'])
        ->toBe(count(array_filter(CeatTrtNacionalFonte::chaves(), fn ($c) => app(FonteRegistry::class)->get($c)->temCaminhoProprio())));
});

// 20/11/2026 (Felipe: "97 tribunais? o Brasil não tem só 92?"): 97 eram PESQUISAS. A cobertura passa
// a contar também tribunais diferentes — a CEAT digital e a física do mesmo TRT são um tribunal só.
it('a cobertura conta cada tribunal uma vez, separado das pesquisas', function () {
    ceatFisicaLigada();
    config([
        'api.busca_nacional.ceat_digital' => true,
        'advocacia.fontes_publicas_liberadas' => array_values(array_unique([
            ...(array) config('advocacia.fontes_publicas_liberadas', []), 'ceat_trt_digital_direta',
        ])),
        'consultas.providers.pje_certidoes.trts' => range(1, 24),
        'consultas.providers.pje_certidoes.trts_residencial' => [1, 2, 4, 5, 7, 12, 13, 14, 17, 19, 21, 22],
    ]);
    $fisicas = count(array_filter(CeatTrtNacionalFonte::chaves(), fn ($c) => app(FonteRegistry::class)->get($c)->temCaminhoProprio()));

    $com = app(\App\Services\Api\BuscaNacional\CoberturaBuscaNacional::class)->montar();
    config(['api.busca_nacional.ceat_digital' => false, 'api.busca_nacional.ceat_fisica' => false]);
    $sem = app(\App\Services\Api\BuscaNacional\CoberturaBuscaNacional::class)->montar();

    expect($fisicas)->toBeGreaterThan(0)
        ->and($com['tipos']['PJ']['pesquisas'] - $sem['tipos']['PJ']['pesquisas'])->toBe(24 + $fisicas)
        ->and($com['tipos']['PJ']['tribunais'] - $sem['tipos']['PJ']['tribunais'])->toBe(24)
        ->and($com['tipos']['PJ']['tribunais'])->toBeLessThanOrEqual($com['tipos']['PJ']['pesquisas']);
});

it('a especificação explica a física só quando ela está ligada', function () {
    $titulos = fn () => array_column(app(EspecificacaoBuscaProcessualNacional::class)->notas(), 'titulo');

    config(['api.busca_nacional.ceat_fisica' => false]);
    expect($titulos())->not->toContain('Acervo trabalhista antigo pela CEAT');

    config(['api.busca_nacional.ceat_fisica' => true]);
    expect($titulos())->toContain('Acervo trabalhista antigo pela CEAT');
});
