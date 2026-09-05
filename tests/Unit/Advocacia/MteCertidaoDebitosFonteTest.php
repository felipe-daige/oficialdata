<?php

use App\Services\Consultas\Fontes\Advocacia\MteCertidaoDebitosFonte;

beforeEach(function () {
    config()->set('consultas.infosimples_ativo', true);
    config()->set('consultas.providers.infosimples.token', 'test-token');
    config()->set('advocacia.fontes_publicas_liberadas', []);
    config()->set('consultas.govbr.login_cpf', '52998224725');
    config()->set('consultas.govbr.login_senha', 'segredo');
});

/** Monta a resposta de sucesso no shape real observado no smoke de 2026-07-28. */
function respostaMte(array $extra = []): array
{
    return ['data' => [array_merge([
        'cnpj' => '02.558.157/0001-62',
        'normalizado_cnpj' => '02558157000162',
        'codigo_autenticidade' => 'PC7YJ9V28U',
        'emissao_datahora' => '28/07/2026 02:56:29',
        'site_receipt' => 'https://exemplo/certidao.pdf',
    ], $extra)]];
}

test('mensagem POSITIVA vence a flag conseguiu_emitir_certidao_negativa', function () {
    // Regressão do smoke real: a origem devolveu a flag `true` E `mensagem: POSITIVA` juntas.
    // Antes da correção o veredito saía "Negativa" — atestado de regularidade para quem tem débito.
    $bloco = (new MteCertidaoDebitosFonte)->normalizar(respostaMte([
        'conseguiu_emitir_certidao_negativa' => true,
        'mensagem' => 'POSITIVA',
    ]))['mte_certidao_debitos'];

    expect($bloco['status'])->toBe('Positiva')
        ->and($bloco['conseguiu_emitir'])->toBeTrue()
        ->and($bloco['certidao_codigo'])->toBe('PC7YJ9V28U');
});

test('mensagem NEGATIVA confirma regularidade', function () {
    $bloco = (new MteCertidaoDebitosFonte)->normalizar(respostaMte([
        'conseguiu_emitir_certidao_negativa' => true,
        'mensagem' => 'NEGATIVA',
    ]))['mte_certidao_debitos'];

    expect($bloco['status'])->toBe('Negativa');
});

test('positiva com efeitos de negativa nao vira positiva pura', function () {
    $bloco = (new MteCertidaoDebitosFonte)->normalizar(respostaMte([
        'conseguiu_emitir_certidao_negativa' => false,
        'mensagem' => 'POSITIVA COM EFEITOS DE NEGATIVA',
    ]))['mte_certidao_debitos'];

    expect($bloco['status'])->toBe('Positiva com efeitos de negativa');
});

test('mensagem ilegivel nao deixa afirmar regularidade', function () {
    $bloco = (new MteCertidaoDebitosFonte)->normalizar(respostaMte([
        'conseguiu_emitir_certidao_negativa' => true,
        'mensagem' => 'Documento gerado pelo sistema',
    ]))['mte_certidao_debitos'];

    expect($bloco['status'])->toBe('INDETERMINADO');
});

test('sem mensagem cai na regra da base', function () {
    $positiva = (new MteCertidaoDebitosFonte)->normalizar(respostaMte([
        'conseguiu_emitir_certidao_negativa' => false,
    ]))['mte_certidao_debitos'];

    $negativa = (new MteCertidaoDebitosFonte)->normalizar(respostaMte([
        'conseguiu_emitir_certidao_negativa' => true,
    ]))['mte_certidao_debitos'];

    expect($positiva['status'])->toBe('Positiva')
        ->and($negativa['status'])->toBe('Negativa');
});
