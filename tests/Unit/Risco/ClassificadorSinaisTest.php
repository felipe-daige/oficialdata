<?php

use App\Services\Risco\ClassificadorSinais;
use App\Services\Risco\Eixo;
use App\Services\Risco\Gravidade;
use App\Services\Risco\Sinal;

uses(Tests\TestCase::class);

function sinaisPorFonte(array $dados): \Illuminate\Support\Collection
{
    return collect(app(ClassificadorSinais::class)->sinais($dados))->keyBy(fn (Sinal $s) => $s->fonte);
}

it('lote 997: lê protestos, bureau, processos e recuperação judicial que o score antigo ignorava', function () {
    $s = sinaisPorFonte(require base_path('tests/Fixtures/Risco/lote997.php'));

    expect($s['protestos']->eixo)->toBe(Eixo::CREDITO)
        ->and($s['protestos']->gravidade)->toBe(Gravidade::CRITICO)
        ->and($s['protestos']->valor)->toBe(650667.58)
        ->and($s['protestos']->quantidade)->toBe(113);
    expect($s['credito_score_pj']->eixo)->toBe(Eixo::CREDITO)
        ->and($s['credito_score_pj']->gravidade)->toBe(Gravidade::CRITICO);
    expect($s['cnd_federal']->eixo)->toBe(Eixo::FISCAL)
        ->and($s['cnd_federal']->gravidade)->toBe(Gravidade::LIMPO);
    expect($s['cndt']->eixo)->toBe(Eixo::FISCAL)
        ->and($s['cndt']->gravidade)->toBe(Gravidade::LIMPO);
    expect($s['ceat_trt_direta']->eixo)->toBe(Eixo::JUDICIAL)
        ->and($s['ceat_trt_direta']->gravidade)->toBe(Gravidade::MODERADO);
    expect($s['certidao_mpf_direta']->eixo)->toBe(Eixo::JUDICIAL)
        ->and($s['certidao_mpf_direta']->gravidade)->toBe(Gravidade::MODERADO);
    expect($s['tjsc_eproc_primeiro_grau']->eixo)->toBe(Eixo::JUDICIAL)
        ->and(Gravidade::adversa($s['tjsc_eproc_primeiro_grau']->gravidade))->toBeTrue();
    expect($s['razao_social']->eixo)->toBe(Eixo::JUDICIAL)
        ->and($s['razao_social']->gravidade)->toBe(Gravidade::CRITICO)
        ->and(mb_strtolower($s['razao_social']->motivo))->toContain('recuperação judicial');
    expect($s['bcb_valores_receber']->gravidade)->toBe(Gravidade::A_FAVOR);
    expect($s->has('inpi_marcas_titular'))->toBeFalse()
        ->and($s->has('participacao_societaria'))->toBeFalse();
});

it('não gera sinal para metadados e escalares', function () {
    $s = sinaisPorFonte(require base_path('tests/Fixtures/Risco/lote997.php'));

    expect($s->has('_fontes_meta'))->toBeFalse()
        ->and($s->has('_alvo_contexto'))->toBeFalse()
        ->and($s->has('email'))->toBeFalse();
});

it('situação cadastral do CNPJ', function (string $situacao, string $gravidade) {
    $s = sinaisPorFonte(['situacao_cadastral' => $situacao]);

    expect($s['situacao_cadastral']->eixo)->toBe(Eixo::CADASTRAL)
        ->and($s['situacao_cadastral']->gravidade)->toBe($gravidade);
})->with([
    ['ATIVA', Gravidade::LIMPO],
    ['SUSPENSA', Gravidade::GRAVE],
    ['BAIXADA', Gravidade::CRITICO],
]);

it('situação cadastral do CPF', function (string $situacao, string $gravidade) {
    $s = sinaisPorFonte(['cadastro_pf' => ['status' => $situacao, 'situacao_cadastral' => $situacao]]);

    expect($s['cadastro_pf']->eixo)->toBe(Eixo::CADASTRAL)
        ->and($s['cadastro_pf']->gravidade)->toBe($gravidade);
})->with([
    ['REGULAR', Gravidade::LIMPO],
    ['TITULAR FALECIDO', Gravidade::CRITICO],
    ['SUSPENSA', Gravidade::GRAVE],
]);

it('protestos: gravidade por quantidade e valor', function (int $qtd, ?string $valor, string $gravidade) {
    $s = sinaisPorFonte(['protestos' => [
        'status' => 'Positiva', 'nada_consta' => false, 'total_titulos' => $qtd, 'valor_total' => $valor,
    ]]);

    expect($s['protestos']->gravidade)->toBe($gravidade);
})->with([
    [3, 'R$ 1.000,00', Gravidade::MODERADO],
    [5, 'R$ 1.000,00', Gravidade::GRAVE],
    [2, 'R$ 60.000,00', Gravidade::GRAVE],
    [50, null, Gravidade::CRITICO],
    [1, 'R$ 0,00', Gravidade::MODERADO],
    [4, 'lixo', Gravidade::MODERADO],
]);

it('bureau: gravidade por quantidade e valor', function (int $qtd, string $valor, string $gravidade) {
    $s = sinaisPorFonte(['credito_score_pj' => [
        'status' => 'Positiva', 'nada_consta' => false, 'total_registros' => $qtd, 'valor_total' => $valor,
    ]]);

    expect($s['credito_score_pj']->gravidade)->toBe($gravidade);
})->with([
    [19, 'R$ 999.999,00', Gravidade::GRAVE],
    [1, 'R$ 1.000.000,00', Gravidade::CRITICO],
]);

it('CND Federal indeterminada (611) é sem resposta, nunca adversa', function () {
    $s = sinaisPorFonte(['cnd_federal' => ['status' => 'INDETERMINADO']]);

    expect($s['cnd_federal']->eixo)->toBe(Eixo::FISCAL)
        ->and($s['cnd_federal']->gravidade)->toBe(Gravidade::SEM_RESPOSTA);
});

it('certidões fiscais positivas', function () {
    $s = sinaisPorFonte([
        'cnd_estadual' => ['status' => 'Positiva'],
        'crf_fgts' => ['status' => 'Positiva'],
    ]);

    expect($s['cnd_estadual']->gravidade)->toBe(Gravidade::GRAVE)
        ->and($s['crf_fgts']->gravidade)->toBe(Gravidade::MODERADO)
        ->and($s['crf_fgts']->eixo)->toBe(Eixo::FISCAL);
});

it('processo de falência é crítico; execução ativa no polo passivo é grave', function () {
    $falencia = sinaisPorFonte(['tjsc_eproc_primeiro_grau' => [
        'status' => 'Positiva', 'nada_consta' => false, 'total_registros' => 1,
        'registros' => [['classe' => 'Falência de Empresários, Sociedades Empresáriais', 'situacao' => 'EM ANDAMENTO', 'parte_consultada' => 'Requerido: X']],
    ]]);
    $execucao = sinaisPorFonte(['tjsc_eproc_primeiro_grau' => [
        'status' => 'Positiva', 'nada_consta' => false, 'total_registros' => 1,
        'registros' => [['classe' => 'Execução Fiscal', 'situacao' => 'EM ANDAMENTO', 'parte_consultada' => 'Executado: X']],
    ]]);

    expect($falencia['tjsc_eproc_primeiro_grau']->gravidade)->toBe(Gravidade::CRITICO)
        ->and($execucao['tjsc_eproc_primeiro_grau']->gravidade)->toBe(Gravidade::GRAVE);
});

it('integridade positiva é crítica, offshore leaks é moderado', function () {
    $s = sinaisPorFonte([
        'ceis' => ['status' => 'Positiva', 'nada_consta' => false],
        'icij_offshore_leaks' => ['status' => 'Positiva', 'nada_consta' => false],
    ]);

    expect($s['ceis']->eixo)->toBe(Eixo::INTEGRIDADE)
        ->and($s['ceis']->gravidade)->toBe(Gravidade::CRITICO)
        ->and($s['icij_offshore_leaks']->gravidade)->toBe(Gravidade::MODERADO);
});

// ---------- Fase 2: eixo Imóvel (13/11/2026) ----------

it('ônus vigentes da leitura da matrícula viram sinal do eixo imóvel', function (array $tipos, string $gravidade) {
    $s = sinaisPorFonte(['leitura_matricula' => [
        'onus_vigentes' => array_map(fn ($t) => ['tipo' => $t, 'ato' => 'R.1'], $tipos),
        'onus_cancelados' => [['tipo' => 'penhora', 'ato' => 'R.2']],
    ]]);

    expect($s['leitura_matricula']->eixo)->toBe(Eixo::IMOVEL)
        ->and($s['leitura_matricula']->gravidade)->toBe($gravidade);
})->with([
    'sem ônus vigente' => [[], Gravidade::LIMPO],
    'penhora' => [['penhora'], Gravidade::CRITICO],
    'compromisso registrado' => [['compromisso_compra_venda'], Gravidade::CRITICO],
    'hipoteca' => [['hipoteca'], Gravidade::GRAVE],
    'usufruto' => [['usufruto'], Gravidade::MODERADO],
    'pior vence' => [['servidao', 'alienacao_fiduciaria', 'indisponibilidade'], Gravidade::CRITICO],
]);

it('GeoSampa entra no eixo imóvel pelas flags da própria fonte', function (string $chave, array $bloco, string $gravidade) {
    $s = sinaisPorFonte([$chave => ['status_consulta' => 'SUCESSO'] + $bloco]);

    expect($s[$chave]->eixo)->toBe(Eixo::IMOVEL)
        ->and($s[$chave]->gravidade)->toBe($gravidade);
})->with([
    ['geosampa_tombamento', ['tombado' => true, 'em_area_envoltoria' => false], Gravidade::GRAVE],
    ['geosampa_tombamento', ['tombado' => false, 'em_area_envoltoria' => true], Gravidade::MODERADO],
    ['geosampa_tombamento', ['tombado' => false, 'em_area_envoltoria' => false], Gravidade::LIMPO],
    ['geosampa_desapropriacao', ['tem_desapropriacao' => true], Gravidade::GRAVE],
    ['geosampa_areas_contaminadas', ['tem_passivo' => true], Gravidade::GRAVE],
    ['geosampa_melhoramento_viario', ['incide' => true], Gravidade::GRAVE],
    ['geosampa_geotecnico', ['tem_restricao' => true], Gravidade::MODERADO],
    ['geosampa_imovel_notificado', ['incide' => true], Gravidade::MODERADO],
    ['geosampa_tca', ['incide' => false], Gravidade::LIMPO],
]);

it('GeoSampa fora do ar é sem resposta e metrô não é risco', function () {
    $s = sinaisPorFonte([
        'geosampa_tombamento' => ['status_consulta' => 'INDISPONIVEL'],
        'geosampa_metro_cptm' => ['status_consulta' => 'SUCESSO', 'em_area_de_influencia' => true],
    ]);

    expect($s['geosampa_tombamento']->gravidade)->toBe(Gravidade::SEM_RESPOSTA)
        ->and($s->has('geosampa_metro_cptm'))->toBeFalse();
});

it('CETESB áreas contaminadas no nome do alvo é ambiental alto; CAR segue sem veredito', function () {
    $s = sinaisPorFonte([
        'cetesb_areas_contaminadas' => ['status_consulta' => 'SUCESSO', 'total_areas' => 2],
        'car_demonstrativo' => ['dados' => ['condicao_cadastro' => 'Cancelado']],
    ]);

    expect($s['cetesb_areas_contaminadas']->eixo)->toBe(Eixo::AMBIENTAL)
        ->and($s['cetesb_areas_contaminadas']->gravidade)->toBe(Gravidade::GRAVE)
        ->and($s->has('car_demonstrativo'))->toBeFalse();
});

it('CND de obra positiva é imóvel médio', function () {
    $s = sinaisPorFonte(['cnd_obra' => ['status' => 'Positiva']]);

    expect($s['cnd_obra']->eixo)->toBe(Eixo::IMOVEL)
        ->and($s['cnd_obra']->gravidade)->toBe(Gravidade::MODERADO);
});
