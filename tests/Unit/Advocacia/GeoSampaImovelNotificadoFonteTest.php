<?php

use App\Services\Consultas\Fontes\Advocacia\GeoSampaImovelNotificadoFonte;
use App\Services\Consultas\Fontes\Advocacia\GeoSampaTcaFonte;
use App\Services\Consultas\Fontes\Advocacia\GeoSampaVegetacaoSignificativaFonte;

/**
 * As três camadas achadas varrendo o WFS em 2026-09-09 — nenhuma delas está na planilha do cliente.
 *
 * O que estes testes protegem não é o casamento espacial (isso é do provider e foi provado contra a
 * origem viva), e sim as decisões que um refactor desfaz sem perceber:
 *
 *   1. **zero nunca é veredito** — "não consta" é do DADO municipal, e o texto não pode sugerir
 *      certidão nem regularidade;
 *   2. **o IPTU progressivo tem frase própria** — notificado COM progressivo é dinheiro saindo
 *      todo ano, e some no meio de um resumo genérico;
 *   3. **o TCA quitado não é passivo** — sem separar recebimento definitivo do resto, um
 *      compromisso cumprido viraria pendência inventada;
 *   4. **sem SQL não chama e não cobra**.
 */
beforeEach(function () {
    config()->set('advocacia.fontes_publicas_liberadas', [
        'geosampa_imovel_notificado', 'geosampa_tca', 'geosampa_vegetacao_significativa',
    ]);
});

it('🔴 sem SQL as três ficam indisponíveis — não chamam a origem e não cobram', function () {
    foreach ([new GeoSampaImovelNotificadoFonte, new GeoSampaTcaFonte, new GeoSampaVegetacaoSignificativaFonte] as $fonte) {
        expect($fonte->aplicavelPara(['documento' => '63112970000107']))->toBeFalse()
            ->and($fonte->params([]))->toBe([])
            // O motivo nomeia o campo com as palavras que estão em cima do input.
            ->and($fonte->motivoIndisponivel([]))->toContain('SQL');
    }
});

it('só aceita SQL de 11 dígitos, com ou sem máscara', function () {
    $fonte = new GeoSampaImovelNotificadoFonte;

    expect($fonte->params(['sql' => '005.082.0042-0']))->toBe(['sql' => '00508200420'])
        ->and($fonte->params(['sql' => '0050820042']))->toBe([]);
});

it('🔴 o IPTU progressivo já aplicado ganha frase própria no resumo', function () {
    // Controle real da origem (005.082.0042, Av. da Liberdade 338), smoke de 2026-09-09.
    $bloco = (new GeoSampaImovelNotificadoFonte)->normalizar([
        'sql' => '0050820042',
        'total_incidencias' => 1,
        'incidencias' => [[
            'dc_tipologia' => 'NAO EDIFICADO',
            'dc_situacao_imovel_notificado' => 'Monitoramento',
            'in_iptu_progressivo' => 'Sim',
            'tx_area_atuacao' => 'MEM',
        ]],
    ])['geosampa_imovel_notificado'];

    expect($bloco['registros'][0]['iptu_progressivo'])->toBe('Sim')
        ->and($bloco['mensagem'])->toContain('JÁ APLICADO')
        // O que o comprador precisa entender: a conta sobe sozinha e pode acabar em desapropriação.
        ->and($bloco['mensagem'])->toContain('títulos da dívida pública')
        ->and($bloco['mensagem'])->toContain('acompanha o imóvel');
});

it('notificado SEM progressivo descreve o risco futuro, não o presente', function () {
    $bloco = (new GeoSampaImovelNotificadoFonte)->normalizar([
        'total_incidencias' => 1,
        'incidencias' => [['dc_tipologia' => 'NAO UTILIZADO', 'in_iptu_progressivo' => 'Não']],
    ])['geosampa_imovel_notificado'];

    expect($bloco['mensagem'])->not->toContain('JÁ APLICADO')
        ->and($bloco['mensagem'])->toContain('abre prazo');
});

it('🔴 zero é resposta do DADO municipal, nunca certidão nem "negativa"', function () {
    foreach ([
        new GeoSampaImovelNotificadoFonte,
        new GeoSampaTcaFonte,
        new GeoSampaVegetacaoSignificativaFonte,
    ] as $fonte) {
        $bloco = $fonte->normalizar(['sql' => '0050820042'], 'nao_encontrado')[$fonte->chave()];

        expect($bloco['status_consulta'])->toBe('NAO_ENCONTRADO')
            ->and($bloco['incide'])->toBeFalse()
            // Vocabulário de certidão num casamento de camada é a família de erro do `certidao_tcu`.
            ->and($bloco['mensagem'])->not->toContain('Negativa')
            ->and($bloco['mensagem'])->toContain('não substitui');
    }
});

it('🔴 TCA com recebimento definitivo é compromisso CUMPRIDO, não passivo', function () {
    $bloco = (new GeoSampaTcaFonte)->normalizar([
        'total_incidencias' => 1,
        'incidencias' => [[
            'cd_tca' => '325/2015',
            'nm_interessado' => 'R J V D EMPREENDIMENTOS LTDA',
            'dt_publicacao_certificado_recebimento_definitivo' => '2024-08-13Z',
        ]],
    ])['geosampa_tca'];

    expect($bloco['registros'][0]['recebimento_definitivo'])->toBe('13/08/2024')
        ->and($bloco['mensagem'])->toContain('compromisso cumprido')
        ->and($bloco['mensagem'])->not->toContain('em aberto');
});

it('🔴 TCA sem recebimento definitivo avisa que a obrigação acompanha o imóvel', function () {
    $bloco = (new GeoSampaTcaFonte)->normalizar([
        'total_incidencias' => 1,
        'incidencias' => [['cd_tca' => '10/2023', 'qt_plantio_externo' => 0]],
    ])['geosampa_tca'];

    expect($bloco['mensagem'])->toContain('sem certificado de recebimento definitivo')
        ->and($bloco['mensagem'])->toContain('acompanha o imóvel')
        // Zero é DADO ("não plantou nenhuma"), não ausência — não pode sumir da linha.
        ->and($bloco['registros'][0]['plantio_externo'])->toBe('0');
});

it('🔴 a vegetação diz de QUAL levantamento veio — e que não é vistoria', function () {
    // Controle real (248.230.0012, Tv Tropicana 160), smoke de 2026-09-09.
    $bloco = (new GeoSampaVegetacaoSignificativaFonte)->normalizar([
        'total_incidencias' => 1,
        'incidencias' => [[
            'tx_arquivo' => 'Lotes Fiscais - Vegetacao de 1988',
            'dt_atualizacao' => '2025-11-04Z',
        ]],
    ])['geosampa_vegetacao_significativa'];

    // Um mapeamento de 1988 sobre lote hoje edificado é contexto, não retrato — e o parecer precisa
    // poder dizer isso, então a procedência vai na LINHA, não só no texto.
    expect($bloco['registros'][0]['levantamento'])->toBe('Lotes Fiscais - Vegetacao de 1988')
        ->and($bloco['registros'][0]['atualizado_em'])->toBe('04/11/2025')
        ->and($bloco['mensagem'])->toContain('não de vistoria atual');
});

it('ausência no mapa de vegetação NÃO autoriza supressão', function () {
    $bloco = (new GeoSampaVegetacaoSignificativaFonte)->normalizar([], 'nao_encontrado')['geosampa_vegetacao_significativa'];

    // O inverso do falso "nada consta": aqui o silêncio da base não pode virar licença.
    expect($bloco['mensagem'])->toContain('não autoriza supressão');
});

it('🔴 as três são fonte de DADO — sem veredito, e por isso fora da régua de regularidade', function () {
    $semVeredito = \App\Support\FonteSemVeredito::CHAVES;
    $reflexao = new ReflectionClass(\App\Services\Consultas\ResultadoDetalhePresenter::class);

    foreach (['geosampa_imovel_notificado', 'geosampa_tca', 'geosampa_vegetacao_significativa'] as $chave) {
        expect($semVeredito)->toContain($chave)
            // Aparece no strip (senão a consulta paga fica invisível)…
            ->and($reflexao->getConstant('ORDEM'))->toContain($chave)
            // …mas nunca na régua de regularidade do alvo.
            ->and($reflexao->getConstant('CERTIDOES_BADGE'))->not->toContain($chave);
    }
});

it('🔴 o TCA nunca afirma "incide" — a verificação dele é por envoltória', function () {
    // O índice espacial da camada não responde a polígono contra polígono (medido: `DWITHIN` com o
    // polígono do lote dá 0 até a 50 m, `BBOX` da envoltória dá 5 no MESMO lote). A envoltória
    // contém o lote, então erra só para MAIS — e o texto tem de errar para o mesmo lado.
    $bloco = (new GeoSampaTcaFonte)->normalizar([
        'total_incidencias' => 1,
        'incidencias' => [['cd_tca' => '038/2023', 'nm_interessado' => 'RP6 EMPREENDIMENTO SPE LTDA']],
    ])['geosampa_tca'];

    expect($bloco['mensagem'])->toContain('pode incidir')
        ->and($bloco['mensagem'])->toContain('ÁREA ENVOLTÓRIA')
        ->and($bloco['mensagem'])->toContain('confirmada na SVMA')
        // Afirmar incidência sobre lote que só encosta na caixa seria inventar passivo.
        ->and($bloco['mensagem'])->not->toContain('Termo de Compromisso Ambiental incide');
});

it('as três respeitam o gate de liberação', function () {
    config()->set('advocacia.fontes_publicas_liberadas', ['geosampa_imovel_notificado']);

    expect((new GeoSampaImovelNotificadoFonte)->pronta())->toBeTrue()
        ->and((new GeoSampaTcaFonte)->pronta())->toBeFalse()
        ->and((new GeoSampaVegetacaoSignificativaFonte)->pronta())->toBeFalse();
});
