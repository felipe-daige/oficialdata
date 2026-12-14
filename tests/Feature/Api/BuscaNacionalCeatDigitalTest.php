<?php

use App\Models\ConsultaLote;
use App\Models\User;
use App\Services\Advocacia\CatalogoFontesAvulsas;
use App\Services\Api\BuscaNacional\FatiasBuscaNacional;
use App\Services\Api\BuscaNacional\ProjecaoBuscaNacional;
use App\Services\Api\EspecificacaoBuscaProcessualNacional;
use App\Services\Consultas\Aplicabilidade\AplicabilidadeMatriz;
use App\Services\Consultas\Aplicabilidade\Matriz;
use App\Services\Consultas\Aplicabilidade\Modo;
use App\Services\Consultas\Contracts\FonteProcessual;
use App\Services\Consultas\FonteRegistry;
use App\Services\Consultas\Fontes\Advocacia\CeatDigitalTrtNacionalFonte;
use App\Services\Consultas\PjeCertidoes\CeatPjeDocumento;
use App\Services\Monitoramento\ComposicaoVarreduraJudicial;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

/**
 * CEAT Digital dos 24 TRTs dentro da busca processual nacional (Felipe, 13/11/2026). A Justiça do
 * Trabalho não tem busca processual por documento sem login; a certidão é a porta que lista as ações
 * do CPF/CNPJ. Spec: docs/plataforma/api/busca-processual-nacional.md §10.
 */
const DOC_CEAT_NACIONAL = '19131243000197';

function ceatNacionalLigada(): void
{
    config([
        'api.busca_nacional.ceat_digital' => true,
        'services.twocaptcha.key' => 'chave-de-teste',
        'advocacia.fontes_publicas_liberadas' => array_values(array_unique([
            ...(array) config('advocacia.fontes_publicas_liberadas', []), 'ceat_trt_digital_direta',
        ])),
        'consultas.providers.pje_certidoes.trts' => range(1, 24),
        // Sem residencial: só as regiões que saem direto têm egresso de pé.
        'consultas.providers.pje_certidoes.trts_residencial' => [1, 2, 4, 5, 7, 12, 13, 14, 17, 19, 21, 22],
    ]);
}

it('registra uma CEAT por região, fora da consulta processual e do catálogo avulso', function () {
    $registry = app(FonteRegistry::class);

    expect(CeatDigitalTrtNacionalFonte::chaves())->toHaveCount(24);
    foreach (CeatDigitalTrtNacionalFonte::chaves() as $i => $chave) {
        $fonte = $registry->get($chave);
        expect($fonte)->toBeInstanceOf(CeatDigitalTrtNacionalFonte::class)
            ->and($fonte)->not->toBeInstanceOf(FonteProcessual::class)
            ->and($fonte->trt())->toBe($i + 1);
    }

    ceatNacionalLigada();
    $catalogo = app(CatalogoFontesAvulsas::class)->chavesDisponiveis();
    expect(array_intersect($catalogo, CeatDigitalTrtNacionalFonte::chaves()))->toBe([]);
});

it('a composição da tela e do dossiê não ganha a CEAT', function () {
    ceatNacionalLigada();

    foreach (['PJ', 'PF'] as $tipo) {
        $fontes = app(ComposicaoVarreduraJudicial::class)->paraPessoa($tipo, 0)['fontes'];
        expect(array_intersect($fontes, CeatDigitalTrtNacionalFonte::chaves()))->toBe([]);
    }
});

it('o TRT é o da instância, nunca o da jurisdição do alvo', function () {
    $fonte = app(FonteRegistry::class)->get('ceat_trt_digital_nacional_trt15');

    expect($fonte->params(['documento' => '19.131.243/0001-97', 'uf' => 'RS']))
        ->toBe(['documento' => DOC_CEAT_NACIONAL, 'trt' => 15]);
});

it('a busca acrescenta as 24 regiões depois da composição, só com a chave ligada', function () {
    $dono = User::factory()->create();
    $spec = app(EspecificacaoBuscaProcessualNacional::class);

    config(['api.busca_nacional.ceat_digital' => false]);
    expect(array_intersect($spec->fontesPara('PJ', $dono->id), CeatDigitalTrtNacionalFonte::chaves()))->toBe([]);

    ceatNacionalLigada();
    foreach (['PJ', 'PF'] as $tipo) {
        $composicao = array_values(array_diff(
            app(ComposicaoVarreduraJudicial::class)->paraPessoa($tipo, $dono->id)['fontes'],
            (array) config('api.busca_nacional.fontes_fora'),
        ));
        expect($spec->fontesPara($tipo, $dono->id))->toBe([...$composicao, ...CeatDigitalTrtNacionalFonte::chaves()]);
    }
});

it('sem o gate da direta nenhuma região entra; fontes_fora tira uma região', function () {
    ceatNacionalLigada();
    $spec = app(EspecificacaoBuscaProcessualNacional::class);

    config(['api.busca_nacional.fontes_fora' => ['ceat_trt_digital_nacional_trt9']]);
    expect($spec->fontesPara('PJ', 0))->not->toContain('ceat_trt_digital_nacional_trt9')
        ->and($spec->fontesPara('PJ', 0))->toContain('ceat_trt_digital_nacional_trt10');

    config(['advocacia.fontes_publicas_liberadas' => array_values(array_diff(
        (array) config('advocacia.fontes_publicas_liberadas'), ['ceat_trt_digital_direta'],
    ))]);
    expect(array_intersect($spec->fontesPara('PJ', 0), CeatDigitalTrtNacionalFonte::chaves()))->toBe([]);
});

it('a matriz aceita a região sem catálogo e recusa a que está sem egresso, sem cobrar', function () {
    ceatNacionalLigada();
    config(['proxy_residencial.ativo' => false, 'rpa.proxy_residencial.ativo' => false]);
    $alvo = ['documento' => DOC_CEAT_NACIONAL, 'tipo_pessoa' => 'PJ', 'canal' => 'api'];

    $matriz = app(AplicabilidadeMatriz::class)->montar(
        ['ceat_trt_digital_nacional_trt3', 'ceat_trt_digital_nacional_trt2'], [$alvo], Modo::EXECUCAO,
    );
    $aplicaveis = $matriz->fontesDe($alvo);
    $exclusoes = $matriz->exclusoesDe($alvo);

    expect($aplicaveis)->toContain('ceat_trt_digital_nacional_trt3');
    if (! \App\Support\Egresso\Egresso::pronto('trt2_pje_certidoes')) {
        expect($exclusoes)->toHaveKey('ceat_trt_digital_nacional_trt2')
            ->and($exclusoes['ceat_trt_digital_nacional_trt2']['motivo'])->toBe(Matriz::INDISPONIVEL);
    } else {
        expect($aplicaveis)->toContain('ceat_trt_digital_nacional_trt2');
    }
});

it('positiva vira registros com número e vara; total e relação limitada vêm da certidão', function () {
    $fonte = app(FonteRegistry::class)->get('ceat_trt_digital_nacional_trt3');
    $porVara = [];
    for ($v = 1; $v <= 3; $v++) {
        $porVara[] = ['vara' => "{$v}ª Vara do Trabalho de Belo Horizonte", 'processos' => array_map(
            fn ($i) => sprintf('%07d-11.2024.5.03.%04d', $v * 1000 + $i, $v), range(1, 40),
        )];
    }

    $bloco = $fonte->normalizar(['data' => [[
        'veredito' => CeatPjeDocumento::POSITIVA, 'documento_certidao' => '19131243', 'documento_consultado' => '19131243',
        'trt' => 3, 'processos_por_vara' => $porVara, 'certidao_codigo' => 'ABC',
    ]]])['ceat_trt_digital_nacional_trt3'];

    expect($bloco['status'])->toBe('Positiva')
        ->and($bloco['total_registros'])->toBe(120)
        // Lote 1170: o TRT1 certificou 167 e a busca mostrava 100; a certidão inteira já está no bloco.
        ->and($bloco['registros'])->toHaveCount(120)
        ->and($bloco['registros'][0])->toBe(['processo' => '0001001-11.2024.5.03.0001', 'vara' => '1ª Vara do Trabalho de Belo Horizonte'])
        ->and($bloco['relacao_limitada'])->toBeFalse()
        ->and($bloco['tem_mais_paginas'])->toBeFalse();
});

it('acima do teto de registros a lista é cortada e a relação sai limitada, com o total da certidão', function () {
    $fonte = app(FonteRegistry::class)->get('ceat_trt_digital_nacional_trt3');
    $n = CeatDigitalTrtNacionalFonte::MAX_REGISTROS + 5;
    $bloco = $fonte->normalizar(['data' => [[
        'veredito' => CeatPjeDocumento::POSITIVA, 'documento_certidao' => '19131243', 'documento_consultado' => '19131243',
        'trt' => 3, 'certidao_codigo' => 'ABC', 'processos_por_vara' => [['vara' => '1ª Vara do Trabalho de Belo Horizonte',
            'processos' => array_map(fn ($i) => sprintf('%07d-11.2024.5.03.0001', $i), range(1, $n))]],
    ]]])['ceat_trt_digital_nacional_trt3'];

    expect($bloco['total_registros'])->toBe($n)
        ->and($bloco['registros'])->toHaveCount(CeatDigitalTrtNacionalFonte::MAX_REGISTROS)
        ->and($bloco['relacao_limitada'])->toBeTrue();
});

// Lote 1170 (24/11/2026): a certidão do TRT4 tem 1 ação e, à parte, a consulta ao BNDT (nacional) com 52. Saía 53.
it('a seção BNDT da certidão não é ação daquele TRT', function () {
    $bloco = app(FonteRegistry::class)->get('ceat_trt_digital_nacional_trt4')->normalizar(['data' => [[
        'veredito' => CeatPjeDocumento::POSITIVA, 'documento_certidao' => '19131243', 'documento_consultado' => '19131243',
        'trt' => 4, 'certidao_codigo' => 'ABC', 'processos_por_vara' => [
            ['vara' => '2ª Vara do Trabalho de Sapucaia do Sul', 'processos' => ['0000001-11.2015.5.04.0292']],
            ['vara' => 'BNDT', 'processos' => ['0000002-11.2014.5.05.0661', '0000002-11.2014.5.05.0661', '0000003-11.2013.5.02.0252']],
        ]]]])['ceat_trt_digital_nacional_trt4'];

    expect($bloco['total_registros'])->toBe(1)
        ->and($bloco['total_processos'])->toBe(1)
        ->and(array_column($bloco['registros'], 'processo'))->toBe(['0000001-11.2015.5.04.0292'])
        ->and(array_column($bloco['processos_por_vara'], 'vara'))->toBe(['2ª Vara do Trabalho de Sapucaia do Sul'])
        ->and($bloco['bndt'])->toBe(['0000002-11.2014.5.05.0661', '0000003-11.2013.5.02.0252'])
        ->and($bloco['mensagem'])->toContain('certificou 1 ação trabalhista')->toContain('BNDT')->toContain('2 processos')
        ->and($bloco['relacao_limitada'])->toBeFalse();
});

it('certidão negativa com BNDT segue negativa e diz o que consta no cadastro', function () {
    $bloco = app(FonteRegistry::class)->get('ceat_trt_digital_nacional_trt6')->normalizar(['data' => [[
        'veredito' => CeatPjeDocumento::NEGATIVA, 'documento_certidao' => '19131243', 'documento_consultado' => '19131243',
        'trt' => 6, 'certidao_codigo' => 'ABC', 'processos_por_vara' => [['vara' => 'BNDT', 'processos' => ['0000002-11.2014.5.05.0661']]],
    ]]])['ceat_trt_digital_nacional_trt6'];

    expect($bloco['status'])->toBe('Negativa')->and($bloco['total_processos'])->toBe(0)->and($bloco['registros'])->toBe([])
        ->and($bloco['bndt'])->toBe(['0000002-11.2014.5.05.0661'])
        ->and($bloco['mensagem'])->toContain('não constam ações trabalhistas')->toContain('consta 1 processo')->not->toContain('certificou 0');
});

it('negativa vira zero registros; certidão de outro documento é indeterminada', function () {
    $fonte = app(FonteRegistry::class)->get('ceat_trt_digital_nacional_trt10');
    $base = ['documento_certidao' => '19131243', 'documento_consultado' => '19131243', 'trt' => 10];

    $negativa = $fonte->normalizar(['data' => [[...$base, 'veredito' => CeatPjeDocumento::NEGATIVA]]])['ceat_trt_digital_nacional_trt10'];
    expect($negativa['status'])->toBe('Negativa')->and($negativa['registros'])->toBe([])->and($negativa['total_registros'])->toBe(0);

    $outro = $fonte->normalizar(['data' => [[...$base, 'veredito' => CeatPjeDocumento::POSITIVA, 'documento_certidao' => '99999999']]])['ceat_trt_digital_nacional_trt10'];
    expect($outro['status'])->toBe('INDETERMINADO')->and($outro)->not->toHaveKey('registros');
});

it('as fatias põem a CEAT em pedaços de 8, depois dos tribunais', function () {
    $fatias = FatiasBuscaNacional::de(['tjsp_esaj_primeiro_grau', ...CeatDigitalTrtNacionalFonte::chaves()]);

    expect($fatias)->toHaveCount(4)
        ->and($fatias[0])->toBe(['tjsp_esaj_primeiro_grau'])
        ->and($fatias[1])->toHaveCount(8)
        ->and(array_merge(...array_slice($fatias, 1)))->toBe(CeatDigitalTrtNacionalFonte::chaves());
});

it('a projeção nomeia o TRT, deixa o grau nulo e lista os processos', function () {
    $owner = User::factory()->create();
    $lote = ConsultaLote::create([
        'user_id' => $owner->id, 'status' => ConsultaLote::STATUS_CONCLUIDO, 'total_participantes' => 1,
        'creditos_cobrados' => 3.90, 'tab_id' => 't', 'fontes_selecionadas' => ['ceat_trt_digital_nacional_trt3'],
        'origem' => ConsultaLote::ORIGEM_API,
        'resultado_resumo' => ['api_slug' => 'busca-processual-nacional', 'busca_nacional' => [
            'documento' => DOC_CEAT_NACIONAL, 'fontes' => ['ceat_trt_digital_nacional_trt3', 'ceat_trt_digital_nacional_trt10'],
            'precos' => ['ceat_trt_digital_nacional_trt3' => 0.10, 'ceat_trt_digital_nacional_trt10' => 0.10],
        ]],
    ]);
    $dados = [
        'ceat_trt_digital_nacional_trt3' => ['status' => 'Positiva', 'total_registros' => 2, 'relacao_limitada' => false,
            'registros' => [['processo' => '0010001-11.2024.5.03.0001', 'vara' => '1ª Vara do Trabalho de BH']],
            'mensagem' => 'O Tribunal Regional do Trabalho da 3ª Região certificou 2 ações trabalhistas.'],
        'ceat_trt_digital_nacional_trt10' => ['status' => 'Negativa', 'total_registros' => 0, 'registros' => []],
    ];

    $saida = app(ProjecaoBuscaNacional::class)->projetar($lote, $dados, now());
    $trt3 = $saida['tribunais'][0];

    expect($trt3['tribunal'])->toBe('TRT3')
        ->and($trt3['grau'])->toBeNull()
        ->and($trt3['estado'])->toBe('positiva')
        ->and($trt3['registros'][0]['processo'])->toBe('0010001-11.2024.5.03.0001')
        ->and($trt3['registros'][0]['orgao'])->toBe('1ª Vara do Trabalho de BH')
        ->and($saida['tribunais'][1]['tribunal'])->toBe('TRT10')
        ->and($saida['tribunais'][1]['estado'])->toBe('negativa')
        ->and($saida['resumo']['tribunais_com_processo'])->toBe(1)
        ->and($saida['resumo']['total_processos'])->toBe(2);
});

it('a cobertura da documentação lista os TRTs na tabela sem pintar o mapa', function () {
    ceatNacionalLigada();
    \Illuminate\Support\Facades\Cache::flush();

    $cob = app(\App\Services\Api\BuscaNacional\CoberturaBuscaNacional::class)->montar();
    $trts = collect($cob['linhas'])->where('esfera', 'trabalhista');

    expect($trts->pluck('tribunal')->unique()->count())->toBe(24)
        ->and($trts->where('uf', 'SP')->pluck('tribunal')->sort()->values()->all())->toBe(['TRT15', 'TRT2'])
        ->and($trts->where('uf', 'PA')->pluck('tribunal')->all())->toBe(['TRT8'])
        ->and($trts->first()['PJ'])->toBe(\App\Services\Api\BuscaNacional\CoberturaBuscaNacional::ROTULO_CEAT)
        ->and(in_array('trabalhista', $cob['tipos']['PJ']['ufs'], true))->toBeFalse();

    config(['api.busca_nacional.ceat_digital' => false]);
    $sem = app(\App\Services\Api\BuscaNacional\CoberturaBuscaNacional::class)->montar();
    expect(collect($sem['linhas'])->where('esfera', 'trabalhista'))->toBeEmpty()
        ->and($cob['tipos']['PJ']['pesquisas'] - $sem['tipos']['PJ']['pesquisas'])->toBe(24);
});

it('a especificação explica a CEAT só quando ela está ligada', function () {
    $titulos = fn () => array_column(app(EspecificacaoBuscaProcessualNacional::class)->notas(), 'titulo');

    config(['api.busca_nacional.ceat_digital' => false]);
    expect($titulos())->not->toContain('Justiça do Trabalho pela CEAT Digital');

    config(['api.busca_nacional.ceat_digital' => true]);
    expect($titulos())->toContain('Justiça do Trabalho pela CEAT Digital');
});

it('a página pública traz a legenda da Justiça do Trabalho sem pintar estado de TRT', function () {
    ceatNacionalLigada();
    \Illuminate\Support\Facades\Cache::flush();

    $html = $this->get('https://api.oficialdata.com.br/docs/busca-processual-nacional')->assertOk()->getContent();
    expect($html)->toContain('data-cobertura-trabalho')
        ->toContain('Justiça do Trabalho (TRT) pesquisada')
        ->toMatch('/data-cobertura-rotulo="MG"[^>]*>(?:(?!<\/g>).)*<circle class="cob-mapa__trt"/s')
        ->toMatch('/data-cobertura-rotulo="SP"[^>]*>(?:(?!<\/g>).)*<circle class="cob-mapa__trt"/s')
        ->toMatch('/<td[^>]*>\s*TRT15\s*<\/td>/')
        ->not->toContain('data-estado="trabalhista"');

    config(['api.busca_nacional.ceat_digital' => false]);
    \Illuminate\Support\Facades\Cache::flush();
    expect($this->get('https://api.oficialdata.com.br/docs/busca-processual-nacional')->getContent())
        ->not->toContain('data-cobertura-trabalho');
})->skip('Legenda da Justiça do Trabalho no mapa (`data-cobertura-trabalho`, `cob-mapa__trt`) ainda não existe: teste entrou como WIP em 21/11/2026 (06e71a00), antes da tela.');
