<?php

use App\Services\Consultas\Fontes\Advocacia\AvcbImovelFonte;

/**
 * AVCB pelo endereço DIGITADO do imóvel (07/12/2026). Irmã da `pm_sp_licenca_bombeiros`, que lê o
 * endereço da sede vindo do cadastro: aqui a entrada é o imóvel, para PF e PJ, e o endereço da
 * Receita nunca entra — ele seria o da sede, não o do imóvel consultado.
 */
beforeEach(function () {
    config()->set('advocacia.fontes_publicas_liberadas', ['avcb_imovel']);
});

function alvoAvcbImovel(array $extra = []): array
{
    return array_merge([
        'tipo_pessoa' => 'PF',
        'documento' => '12345678909',
        'imovel_logradouro' => 'Rua Alfredo Pujol',
        'imovel_numero' => '930',
        'imovel_cidade' => 'são paulo',
    ], $extra);
}

test('AVCB do imóvel: params usam o endereço digitado do imóvel', function () {
    expect((new AvcbImovelFonte)->params(alvoAvcbImovel()))->toBe([
        'endereco' => 'Rua Alfredo Pujol',
        'municipio' => 'São Paulo',
        'numero' => '930',
    ]);
});

test('AVCB do imóvel: o endereço da Receita nunca entra', function () {
    $alvo = alvoAvcbImovel([
        'tipo_pessoa' => 'PJ',
        'documento' => '12345678000190',
        'logradouro' => 'AVENIDA PAULISTA',
        'numero_endereco' => '1313',
        'municipio' => 'CAMPINAS',
    ]);

    expect((new AvcbImovelFonte)->params($alvo))->toBe([
        'endereco' => 'Rua Alfredo Pujol',
        'municipio' => 'São Paulo',
        'numero' => '930',
    ]);
});

test('AVCB do imóvel: aceita PF e PJ', function () {
    expect((new AvcbImovelFonte)->aceitaPessoa())->toBe(['PF', 'PJ']);
});

test('AVCB do imóvel: endereço incompleto não chama', function () {
    $fonte = new AvcbImovelFonte;

    expect($fonte->aplicavelPara(alvoAvcbImovel()))->toBeTrue()
        ->and($fonte->aplicavelPara(alvoAvcbImovel(['imovel_logradouro' => ''])))->toBeFalse()
        ->and($fonte->aplicavelPara(alvoAvcbImovel(['imovel_numero' => ' '])))->toBeFalse()
        ->and($fonte->aplicavelPara(alvoAvcbImovel(['imovel_cidade' => ''])))->toBeFalse()
        // O endereço da sede não completa o do imóvel.
        ->and($fonte->aplicavelPara([
            'tipo_pessoa' => 'PJ', 'logradouro' => 'AVENIDA PAULISTA',
            'numero_endereco' => '1313', 'municipio' => 'SAO PAULO',
        ]))->toBeFalse();
});

test('AVCB do imóvel: cidade com acento ou caixa diferente resolve', function () {
    $fonte = new AvcbImovelFonte;

    expect($fonte->foraDeCobertura(alvoAvcbImovel(['imovel_cidade' => 'guarujá'])))->toBeNull()
        ->and($fonte->foraDeCobertura(alvoAvcbImovel(['imovel_cidade' => 'GUARUJA'])))->toBeNull()
        ->and($fonte->params(alvoAvcbImovel(['imovel_cidade' => 'GUARUJA']))['municipio'])->toBe('Guarujá')
        // Vazio é "falta dado", não cobertura: quem fala é a matriz de requisitos.
        ->and($fonte->foraDeCobertura(alvoAvcbImovel(['imovel_cidade' => ''])))->toBeNull();
});

test('AVCB do imóvel: cidade fora de SP fica fora de cobertura', function () {
    $fonte = new AvcbImovelFonte;

    expect($fonte->foraDeCobertura(alvoAvcbImovel(['imovel_cidade' => 'Boa Vista'])))->toContain('estado de São Paulo')
        ->and($fonte->foraDeCobertura(alvoAvcbImovel(['imovel_cidade' => 'Rio de Janeiro'])))->toContain('estado de São Paulo')
        ->and($fonte->aplicavelPara(alvoAvcbImovel(['imovel_cidade' => 'Boa Vista'])))->toBeFalse();
});

test('AVCB do imóvel: cidade não reconhecida é nomeada na recusa', function () {
    // "Embu" é "Embu das Artes" no IBGE: dizer só "fora de SP" mandaria o usuário embora.
    expect((new AvcbImovelFonte)->foraDeCobertura(alvoAvcbImovel(['imovel_cidade' => 'Embu'])))
        ->toContain('"Embu"')
        ->toContain('Confira a grafia');
});

test('AVCB do imóvel: número fora do formato é recusado antes de cobrar', function (string $numero) {
    $fonte = new AvcbImovelFonte;
    $alvo = alvoAvcbImovel(['imovel_numero' => $numero]);

    expect($fonte->recusaDefinitiva($alvo))->toContain('Número do imóvel')
        ->and($fonte->aplicavelPara($alvo))->toBeFalse();
})->with(['s/n', '930A', '1234567']);

test('AVCB do imóvel: logradouro fora do formato é recusado antes de cobrar', function (string $logradouro) {
    $fonte = new AvcbImovelFonte;
    $alvo = alvoAvcbImovel(['imovel_logradouro' => $logradouro]);

    expect($fonte->recusaDefinitiva($alvo))->toContain('Logradouro do imóvel')
        ->and($fonte->aplicavelPara($alvo))->toBeFalse();
})->with(['Rua <script>', str_repeat('a', 121)]);

test('AVCB do imóvel: endereço válido não é recusado', function () {
    expect((new AvcbImovelFonte)->recusaDefinitiva(alvoAvcbImovel(['imovel_logradouro' => 'Rua 25 de Março'])))->toBeNull()
        // Vazio é "falta dado" (a matriz nomeia o campo), não recusa de formato.
        ->and((new AvcbImovelFonte)->recusaDefinitiva(alvoAvcbImovel(['imovel_numero' => ''])))->toBeNull();
});

test('AVCB do imóvel: resultado fica sob a chave própria', function () {
    $bloco = (new AvcbImovelFonte)->normalizar(['data' => [[
        'endereco' => 'Rua Alfredo Pujol, 930',
        'municipio' => 'SAO PAULO / SP',
        'numero_licensa' => 'Nº 830671',
        'situacao' => 'AVCB Vigente',
        'tipo_licenca' => 'AVCB',
    ]]], 'sucesso');

    expect($bloco)->toHaveKey('avcb_imovel')
        ->and($bloco['avcb_imovel']['status_consulta'])->toBe('SUCESSO')
        ->and($bloco['avcb_imovel']['dados']['situacao'])->toBe('AVCB Vigente')
        ->and($bloco['avcb_imovel']['identificadores']['numero_licenca'])->toBe('830671');
});

test('AVCB do imóvel: nasce fechada', function () {
    config()->set('advocacia.fontes_publicas_liberadas', []);

    expect((new AvcbImovelFonte)->pronta())->toBeFalse();
});
