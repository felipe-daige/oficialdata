<?php

use App\Support\Monitoramento\AgendaRenovacao;
use App\Support\Monitoramento\RenovacaoCertidao;

it('aceita as 7 certidoes de duas etapas como renovaveis', function (string $chave) {
    expect(RenovacaoCertidao::fonteEmiteCertidao($chave))->toBeTrue();
})->with([
    'certidao_tjsp', 'certidao_tjsp_civel_2grau', 'certidao_tjsp_criminal_eproc',
    'certidao_tjrj_civel', 'certidao_tjrj_falencia', 'certidao_tjrj_criminal',
    'certidao_tjrj_fazendaria',
]);

it('da a janela assincrona de 8 dias uteis as de duas etapas, nao os 3 da instantanea', function () {
    $assincrona = app(AgendaRenovacao::class)->antecedenciaDiasUteis('certidao_tjsp');
    $instantanea = app(AgendaRenovacao::class)->antecedenciaDiasUteis('cndt');

    expect($assincrona)->toBe(8)->and($instantanea)->toBe(3);
});

it('nao passa a aceitar fonte que nao emite documento com vigencia', function (string $chave) {
    expect(RenovacaoCertidao::fonteEmiteCertidao($chave))->toBeFalse();
})->with(['tjmg_eproc_primeiro_grau', 'ceis', 'participacao_societaria']);
