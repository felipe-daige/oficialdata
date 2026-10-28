<?php

use App\Models\MonitoramentoAssinatura;
use App\Services\Consultas\ResultadoDetalhePresenter;

// Classifica, nunca executa: nenhum teste aqui chama provedor.
require_once __DIR__.'/Apoio/catalogoComDisponiveis.php';

const DISPONIVEIS_DO_MUDA = ['ccc_ie', 'participacao_societaria', 'inpi_marcas_titular', 'siam_processos', 'cetesb_areas_contaminadas', 'cndt'];

it('barra a fonte sem veredito e sem contagem', function () {
    expect(catalogoComDisponiveis(DISPONIVEIS_DO_MUDA)->motivoNaoMonitoravel('ccc_ie', null, false, MonitoramentoAssinatura::MODO_FREQUENCIA))
        ->toBe('muda');
});

it('NAO barra fonte sem veredito que tem contagem — essa o diff passa a comparar', function (string $chave) {
    expect(catalogoComDisponiveis(DISPONIVEIS_DO_MUDA)->motivoNaoMonitoravel($chave, null, false, MonitoramentoAssinatura::MODO_FREQUENCIA))
        ->not->toBe('muda');
})->with(['participacao_societaria', 'inpi_marcas_titular', 'siam_processos', 'cetesb_areas_contaminadas']);

it('muda nao se aplica ao modo vencimento', function () {
    expect(catalogoComDisponiveis(DISPONIVEIS_DO_MUDA)->motivoNaoMonitoravel('ccc_ie', null, false, MonitoramentoAssinatura::MODO_VENCIMENTO))
        ->not->toBe('muda');
});

it('o presenter expoe os mapas de que o gate deriva', function () {
    expect(ResultadoDetalhePresenter::chavesSemVeredito())->toContain('ccc_ie')
        ->and(ResultadoDetalhePresenter::chavesComContagem())->toContain('siam_processos', 'participacao_societaria')
        ->and(ResultadoDetalhePresenter::chavesComContagem())->not->toContain('ccc_ie');
});
