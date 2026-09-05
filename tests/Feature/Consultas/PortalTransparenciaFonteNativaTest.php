<?php

use App\Services\Consultas\Fontes\Advocacia\CeisFonte;
use App\Services\Consultas\Fontes\Advocacia\CepimFonte;
use App\Services\Consultas\Fontes\Advocacia\CnepFonte;
use App\Services\Consultas\Fontes\Advocacia\LenienciaFonte;
use App\Services\Consultas\PortalTransparencia\PortalTransparenciaTradutor;

beforeEach(function () {
    config([
        'consultas.ceis_provider' => 'portal_transparencia',
        'consultas.cnep_provider' => 'portal_transparencia',
        'consultas.providers.portal_transparencia.api_key' => 'k',
        'consultas.providers.portal_transparencia.max_registros' => 2000,
        'consultas.fontes.ceis' => 1.00,
        'consultas.fontes.cnep' => 1.00,
    ]);
});

/** Envelope como o PortalTransparenciaTradutor entrega para CEIS/CNEP. */
function envelopeCeisNativo(int $qtd, bool $completa = true): array
{
    $reg = [
        'nome_informado' => 'ALVO LTDA',
        'cadastro_receita' => 'ALVO RECEITA LTDA',
        'sancao' => ['tipo' => 'Suspensão', 'inicio_data' => '2025-10-08', 'processo' => '2025/115'],
        'orgao_sancionador' => ['nome' => 'ÓRGÃO X', 'uf' => 'SP'],
    ];

    return [
        'data' => array_fill(0, $qtd, $reg),
        'data_count' => $qtd,
        'nome' => 'ALVO RECEITA LTDA',
        '_relacao_completa' => $completa,
    ];
}

it('provider() segue o flip', function () {
    expect((new CeisFonte)->provider())->toBe('portal_transparencia');
    config(['consultas.ceis_provider' => 'infosimples']);
    expect((new CeisFonte)->provider())->toBe('infosimples');
});

it('pronta() no ramo nativo depende só da chave da API', function () {
    expect((new CeisFonte)->pronta())->toBeTrue();
    config(['consultas.providers.portal_transparencia.api_key' => '']);
    expect((new CeisFonte)->pronta())->toBeFalse();
});

it('normalizar() traduz o envelope nativo em Positiva com a sanção achatada', function () {
    $bloco = (new CeisFonte)->normalizar(envelopeCeisNativo(3), 'sucesso')['ceis'];

    expect($bloco['status'])->toBe('Positiva');
    expect($bloco['total_registros'])->toBe(3);
    expect($bloco['relacao_completa'])->toBeTrue();
    expect($bloco['nome'])->toBe('ALVO RECEITA LTDA');
    expect($bloco['registros'][0]['tipo'])->toBe('Suspensão');
    expect($bloco['registros'][0]['orgao_sancionador'])->toBe('ÓRGÃO X');
    expect($bloco['registros'][0]['data_inicio'])->toBe('2025-10-08');
});

it('no teto max_registros a relação se declara incompleta', function () {
    config(['consultas.providers.portal_transparencia.max_registros' => 20]);
    $bloco = (new CeisFonte)->normalizar(envelopeCeisNativo(20, completa: false), 'sucesso')['ceis'];

    expect($bloco['relacao_completa'])->toBeFalse();
    expect($bloco['mensagem'])->toContain('pelo menos 20');
});

it('nada consta (nao_encontrado) vira Negativa', function () {
    $bloco = (new CeisFonte)->normalizar(['data' => [], 'data_count' => 0], 'nao_encontrado')['ceis'];
    expect($bloco['status'])->toBe('Negativa');
    expect($bloco['nada_consta'])->toBeTrue();
});

it('200 sem a relação não absolve (INDETERMINADO)', function () {
    $bloco = (new CeisFonte)->normalizar(['data_count' => 0], 'sucesso')['ceis'];
    expect($bloco['status'])->toBe('INDETERMINADO');
});

it('manifesto() bem-formado', function () {
    $m = (new CnepFonte)->manifesto();
    expect($m->chave)->toBe('cnep');
    expect($m->orgao)->toContain('CGU');
    expect($m->jurisdicao)->toBe(['BR']);
    expect($m->entradaDto)->toBe(\App\Services\Consultas\Dto\SancaoCguConsultaV1::class);
    expect($m->saidaDto)->toBe(\App\Services\Consultas\Dto\SancaoCguV1::class);
    expect(collect($m->codigos)->pluck('codigo'))->toContain(200, 613, 606);
    expect(file_exists(base_path($m->exemplo)))->toBeTrue();
});

it('CEPIM nativo: envelope chato vira Positiva com motivo/orgao_superior/convenio', function () {
    config([
        'consultas.cepim_provider' => 'portal_transparencia',
        'consultas.providers.portal_transparencia.api_key' => 'k',
        'advocacia.fontes_publicas_liberadas' => ['cepim'],
    ]);

    $env = [
        'data' => [[
            'nome_informado' => 'INSTITUTO X',
            'motivo' => 'NAO APRESENTACAO DE DOCUMENTACAO',
            'orgao_superior' => 'Ministério do Meio Ambiente',
            'convenio' => 'CV FNMA 019/2005',
            'convenio_objeto' => 'IMPLANTACAO DE PROCESSO',
        ]],
        'data_count' => 1,
        'nome' => 'INSTITUTO X RECEITA',
        '_relacao_completa' => true,
    ];

    $bloco = (new CepimFonte)->normalizar($env, 'sucesso')['cepim'];
    expect($bloco['status'])->toBe('Positiva');
    expect($bloco['total_registros'])->toBe(1);
    expect($bloco['nome'])->toBe('INSTITUTO X RECEITA');
    expect($bloco['registros'][0])->toMatchArray([
        'nome_informado' => 'INSTITUTO X',
        'motivo' => 'NAO APRESENTACAO DE DOCUMENTACAO',
        'orgao_superior' => 'Ministério do Meio Ambiente',
        'convenio' => 'CV FNMA 019/2005',
        'convenio_objeto' => 'IMPLANTACAO DE PROCESSO',
    ]);
});

it('CEPIM nativo: pronta() ainda exige validadaParaPublico()', function () {
    config([
        'consultas.cepim_provider' => 'portal_transparencia',
        'consultas.providers.portal_transparencia.api_key' => 'k',
        'advocacia.fontes_publicas_liberadas' => [],
    ]);
    expect((new CepimFonte)->pronta())->toBeFalse();

    config(['advocacia.fontes_publicas_liberadas' => ['cepim']]);
    expect((new CepimFonte)->pronta())->toBeTrue();
});

it('leniência nativa: 1 acordo = 1 registro com órgão responsável e empresas', function () {
    config([
        'consultas.leniencia_provider' => 'portal_transparencia',
        'consultas.providers.portal_transparencia.api_key' => 'k',
        'advocacia.fontes_publicas_liberadas' => ['leniencia'],
    ]);

    $env = [
        'data' => [[
            'orgao_responsavel' => 'Tribunal de Justiça de Minas Gerais',
            'situacao' => 'Em Execução',
            'data_inicio' => '2022-11-09',
            'data_termino' => '2044-10-01',
            'empresas' => 'NOVONOR S.A; OEC S.A.',
        ]],
        'data_count' => 1,
        'nome' => 'NOVONOR S.A',
        '_relacao_completa' => true,
    ];

    $bloco = (new LenienciaFonte)->normalizar($env, 'sucesso')['leniencia'];
    expect($bloco['status'])->toBe('Positiva');
    expect($bloco['nome'])->toBe('NOVONOR S.A');
    expect($bloco['registros'][0]['orgao_responsavel'])->toBe('Tribunal de Justiça de Minas Gerais');
    expect($bloco['registros'][0]['empresas'])->toBe('NOVONOR S.A; OEC S.A.');
});

it('CEPIM/leniência nativo: nada consta vira Negativa', function () {
    config([
        'consultas.cepim_provider' => 'portal_transparencia',
        'consultas.providers.portal_transparencia.api_key' => 'k',
        'advocacia.fontes_publicas_liberadas' => ['cepim'],
    ]);
    $bloco = (new CepimFonte)->normalizar(['data' => [], 'data_count' => 0], 'nao_encontrado')['cepim'];
    expect($bloco['status'])->toBe('Negativa');
});

it('seam: fixture real do CEIS → tradutor → CeisFonte::normalizar produz o card com os campos da sanção', function () {
    config([
        'consultas.ceis_provider' => 'portal_transparencia',
        'consultas.providers.portal_transparencia.api_key' => 'k',
        'consultas.providers.portal_transparencia.max_registros' => 2000,
    ]);
    $itens = json_decode(file_get_contents(base_path('tests/Fixtures/Consultas/portal-transparencia/ceis-positivo.json')), true);
    $env = (new PortalTransparenciaTradutor)->paraEnvelope('portal-transparencia/ceis', $itens, '26427482000154');

    $bloco = (new \App\Services\Consultas\Fontes\Advocacia\CeisFonte)->normalizar($env, 'sucesso')['ceis'];

    expect($bloco['status'])->toBe('Positiva');
    expect($bloco['total_registros'])->toBe(15);
    expect($bloco['registros'])->toHaveCount(15); // was capped at 20 before C1 — 15 ≤ 20 anyway, but keep
    // the sanction fields the card renders must survive tradutor → camposResumo → resumirRegistro:
    $r0 = $bloco['registros'][0];
    expect($r0['tipo'])->toBe($itens[0]['tipoSancao']['descricaoPortal']);
    expect($r0['orgao_sancionador'])->toBe($itens[0]['orgaoSancionador']['nome']);
    expect($r0['data_inicio'])->toBe('2025-10-08');
    expect($r0['nome_informado'])->toBe($itens[0]['sancionado']['nome']);
    expect($bloco['nome'])->toBe($itens[0]['pessoa']['razaoSocialReceita']);
});

it('seam: fixture real do CEPIM → tradutor → CepimFonte::normalizar produz o card com motivo/orgao_superior/convenio', function () {
    config([
        'consultas.cepim_provider' => 'portal_transparencia',
        'consultas.providers.portal_transparencia.api_key' => 'k',
        'consultas.providers.portal_transparencia.max_registros' => 2000,
        'advocacia.fontes_publicas_liberadas' => ['cepim'],
    ]);
    $itens = json_decode(file_get_contents(base_path('tests/Fixtures/Consultas/portal-transparencia/cepim-positivo.json')), true);
    $env = (new PortalTransparenciaTradutor)->paraEnvelope('portal-transparencia/cepim', $itens, '01002877000184');

    $bloco = (new \App\Services\Consultas\Fontes\Advocacia\CepimFonte)->normalizar($env, 'sucesso')['cepim'];

    expect($bloco['status'])->toBe('Positiva');
    expect($bloco['total_registros'])->toBe(2);
    $r0 = $bloco['registros'][0];
    expect($r0['motivo'])->toBe($itens[0]['motivo']);
    expect($r0['orgao_superior'])->toBe($itens[0]['orgaoSuperior']['nome']);
    expect($r0['convenio'])->toBe($itens[0]['convenio']['numero']);
    expect($r0['convenio_objeto'])->toBe($itens[0]['convenio']['objeto']);
    expect($bloco['nome'])->toBe($itens[0]['pessoaJuridica']['razaoSocialReceita']);
});
