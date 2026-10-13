<?php

use App\Support\MensagemPublica;

it('neutraliza nomes e links registrais sem perder a orientação do erro', function () {
    foreach (['ONR', 'RI Digital/ONR', 'RI Digital / ONR', 'rpa_onr', 'onr_mapa_registro', 'https://www.registradores.onr.org.br/erro?id=2'] as $origem) {
        $mensagem = MensagemPublica::neutralizar('Falha no '.$origem.'. Nenhum emolumento foi gasto.');
        expect($mensagem)->not->toMatch('/onr|ridigital|registradores/i')
            ->toContain('Nenhum emolumento foi gasto.');
    }
});

it('neutraliza erros da API preservando códigos, dados e provas', function () {
    $prova = 'https://www.registradores.onr.org.br/documento.pdf';
    $resposta = \App\Support\Api\RespostaApi::envelope(615, 'ONR indisponível', [['protocolo' => 'VM123']], ['Erro no RI Digital'], siteReceipts: [$prova]);
    expect($resposta['code'])->toBe(615)
        ->and($resposta['code_message'])->not->toContain('ONR')
        ->and($resposta['errors'][0])->not->toContain('RI Digital')
        ->and($resposta['data'])->toBe([['protocolo' => 'VM123']])
        ->and($resposta['site_receipts'])->toBe([$prova]);
});

it('remove a referência parentética ao provedor terceirizado', function () {
    expect(MensagemPublica::neutralizar('CND Municipal não disponível para DOURADOS/MS no provedor (InfoSimples).'))
        ->toBe('CND Municipal não disponível para DOURADOS/MS no provedor.');

    expect(MensagemPublica::neutralizar('CND Estadual não disponível para a UF MS no provedor (InfoSimples).'))
        ->toBe('CND Estadual não disponível para a UF MS no provedor.');
});

it('remove "via InfoSimples"', function () {
    expect(MensagemPublica::neutralizar('Dados consultados via InfoSimples com sucesso.'))
        ->toBe('Dados consultados com sucesso.');
});

it('substitui menção solta por "provedor"', function () {
    expect(MensagemPublica::neutralizar('Falha no InfoSimples ao consultar.'))
        ->toBe('Falha no provedor ao consultar.');
});

it('é case-insensitive e não deixa espaços duplos', function () {
    expect(MensagemPublica::neutralizar('Erro (infosimples)  ao  processar.'))
        ->toBe('Erro ao processar.');
});

it('passa adiante mensagens sem o provedor e trata null', function () {
    expect(MensagemPublica::neutralizar('CND Federal indisponível no momento.'))
        ->toBe('CND Federal indisponível no momento.');
    expect(MensagemPublica::neutralizar(null))->toBeNull();
    expect(MensagemPublica::neutralizar(''))->toBe('');
});
