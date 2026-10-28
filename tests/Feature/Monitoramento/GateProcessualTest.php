<?php

use App\Models\MonitoramentoAssinatura;
use App\Services\Advocacia\CatalogoFontesAvulsas;
use App\Services\Consultas\Contracts\FonteProcessual;
use App\Services\Monitoramento\VigilanciaPartes;

// O ambiente de teste so deixa `cadastro` pronta; sem fixar a disponibilidade o gate devolveria
// `indisponivel` e a asserção de "continua monitoravel" nunca exercitaria o gate de verdade.
require_once __DIR__.'/../../Unit/Advocacia/Apoio/catalogoComDisponiveis.php';

// Classifica, nunca executa: nenhum teste aqui chama provedor.

beforeEach(function () {
    config()->set('monitoramento_processos.vigilancia_parte.habilitada', true);
});

function motivoFreq(string $chave): ?string
{
    return app(CatalogoFontesAvulsas::class)->motivoNaoMonitoravel($chave, null, false, MonitoramentoAssinatura::MODO_FREQUENCIA);
}

it('barra a processual que a Vigilancia cobre', function () {
    expect(app(VigilanciaPartes::class)->cobreFonte('tjmg_eproc_primeiro_grau'))->toBeTrue()
        ->and(motivoFreq('tjmg_eproc_primeiro_grau'))->toBe('tem_vigilancia');
});

it('PRESERVA as 3 processuais sem a interface — anti-meta nº 1', function (string $chave) {
    $catalogo = catalogoComDisponiveis(['mp_sp_inquerito_civil', 'carf_processo', 'cvm_processo_administrativo']);
    expect($catalogo->fonteDe($chave))->not->toBeInstanceOf(FonteProcessual::class)
        ->and($catalogo->motivoNaoMonitoravel($chave, null, false, MonitoramentoAssinatura::MODO_FREQUENCIA))->toBeNull();
})->with(['mp_sp_inquerito_civil', 'carf_processo', 'cvm_processo_administrativo']);

it('nao barra quando a Vigilancia esta desligada', function () {
    config()->set('monitoramento_processos.vigilancia_parte.habilitada', false);

    expect(motivoFreq('tjmg_eproc_primeiro_grau'))->not->toBe('tem_vigilancia');
});

it('tem_vigilancia vale so na frequencia', function () {
    expect(app(CatalogoFontesAvulsas::class)->motivoNaoMonitoravel('tjmg_eproc_primeiro_grau', null, false, MonitoramentoAssinatura::MODO_VENCIMENTO))
        ->not->toBe('tem_vigilancia');
});

it('tem rotulo', function () {
    expect(CatalogoFontesAvulsas::MOTIVO_NAO_MONITORAVEL_LABEL['tem_vigilancia'])
        ->toBe('Acompanhamento de processos é na Vigilância');
});

it('nao barra processual que a Vigilancia nao cobre por documento', function () {
    $catalogo = app(CatalogoFontesAvulsas::class);
    $vigilancia = app(VigilanciaPartes::class);
    $semCobertura = collect($catalogo->chavesMonitoraveis())
        ->first(fn ($c) => $catalogo->fonteDe($c) instanceof FonteProcessual && ! $vigilancia->cobreFonte($c));

    expect($semCobertura)->not->toBeNull('nenhuma FonteProcessual monitoravel fica fora da cobertura da Vigilancia: a condicionalidade nao esta sendo exercitada');
    expect(motivoFreq($semCobertura))->not->toBe('tem_vigilancia');
});
