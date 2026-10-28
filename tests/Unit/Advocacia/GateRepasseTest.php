<?php

use App\Services\Advocacia\CatalogoFontesAvulsas;
use App\Support\Monitoramento\RenovacaoCertidao;

// Classifica, nunca executa: nenhum teste aqui chama provedor.
require_once __DIR__.'/Apoio/catalogoComDisponiveis.php';

const DISPONIVEIS_DO_GATE = ['cetesb_cnd', 'certidao_florestal_mg', 'certidao_obito', 'obito_registro', 'cndt', 'crf_fgts', 'ceis'];

it('barra as 4 fontes de repasse na frequencia', function (string $chave) {
    expect(catalogoComDisponiveis(DISPONIVEIS_DO_GATE)->motivoNaoMonitoravel($chave, null, false, 'frequencia'))
        ->toBe('repasse');
})->with(['cetesb_cnd', 'certidao_florestal_mg', 'certidao_obito', 'obito_registro']);

it('barra repasse TAMBEM no modo vencimento', function (string $chave) {
    expect(catalogoComDisponiveis(DISPONIVEIS_DO_GATE)->motivoNaoMonitoravel($chave, null, false, 'vencimento'))
        ->toBe('repasse');
})->with(['certidao_florestal_mg', 'cetesb_cnd']);

it('repasse vence a regra de certidao na precedencia', function () {
    // certidao_florestal_mg e FontePrecoDinamico E renovavel (validade default 120 dias).
    expect(RenovacaoCertidao::fonteEmiteCertidao('certidao_florestal_mg'))->toBeTrue()
        ->and(catalogoComDisponiveis(DISPONIVEIS_DO_GATE)->motivoNaoMonitoravel('certidao_florestal_mg', null, false, 'vencimento'))
        ->toBe('repasse');
});

it('repasse vence requer_dados', function () {
    // Precedencia: o repasse e dito antes de qualquer pedido de dado do alvo.
    expect(catalogoComDisponiveis(DISPONIVEIS_DO_GATE)->motivoNaoMonitoravel('certidao_obito', null, false, 'frequencia'))
        ->toBe('repasse');
});

it('nao barra fonte de preco fixo', function (string $chave) {
    expect(catalogoComDisponiveis(DISPONIVEIS_DO_GATE)->motivoNaoMonitoravel($chave, 'PJ'))->not->toBe('repasse');
})->with(['cndt', 'crf_fgts', 'ceis']);

it('tem rotulo para o motivo repasse', function () {
    expect(CatalogoFontesAvulsas::MOTIVO_NAO_MONITORAVEL_LABEL['repasse'])
        ->toBe('Paga emolumento de cartório a cada ciclo. Faça a consulta quando precisar.');
});
