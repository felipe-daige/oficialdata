<?php

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

uses(RefreshDatabase::class);

beforeEach(function () {
    Cache::flush();
});

// Nome próprio: helper de teste é função GLOBAL e `respostaRfb` já existe no
// `Landing/ConsultaPublicaTest`. Duas declarações iguais matam a suíte no boot, antes do
// primeiro teste — e o sintoma não aponta para nenhum dos dois arquivos.
function respostaRfbDoPrefill(array $overrides = []): array
{
    return array_merge([
        'cnpj' => '11222333000181',
        'razao_social' => 'PRADO SERVICOS LTDA',
        'nome_fantasia' => 'Prado',
        'descricao_situacao_cadastral' => 'ATIVA',
        'situacao_cadastral' => 2,
        'municipio' => 'CAMPO GRANDE',
        'uf' => 'MS',
        'cnae_fiscal' => 6920601,
        'cnae_fiscal_descricao' => 'Atividades de contabilidade',
        'qsa' => [[
            'nome_socio' => 'MARIO OTAVIO PEREIRA DE SOUZA',
            'cnpj_cpf_do_socio' => '***408627**',
            'identificador_de_socio' => 2,
            'qualificacao_socio' => 'Sócio-Administrador',
        ]],
    ], $overrides);
}

function pedirPrefill(array $payload)
{
    return test()->postJson('/cadastro/consultar-documento', $payload);
}

// ------------------------------------------------------------------ não gasta à toa

it('não chama a origem quando o dígito verificador não fecha', function () {
    Http::fake();

    $response = pedirPrefill(['documento' => '27845163000104']);

    $response->assertStatus(422);
    Http::assertNothingSent();
});

it('não chama a origem para CPF, que não tem ficha pública gratuita', function () {
    Http::fake();

    $response = pedirPrefill(['documento' => '09940862709']);

    $response->assertOk();
    expect($response->json('tipo_pessoa'))->toBe('PF')
        ->and($response->json('razao_social'))->toBeNull();
    Http::assertNothingSent();
});

// ------------------------------------------------------------------ preenchimento

it('devolve a razão social do CNPJ para preencher o campo empresa', function () {
    Http::fake(['minhareceita.org/*' => Http::response(respostaRfbDoPrefill(), 200)]);

    $response = pedirPrefill(['documento' => '11.222.333/0001-81']);

    $response->assertOk();
    expect($response->json('tipo_pessoa'))->toBe('PJ')
        ->and($response->json('razao_social'))->toBe('PRADO SERVICOS LTDA')
        ->and($response->json('situacao'))->toBe('ATIVA')
        ->and($response->json('ativa'))->toBeTrue()
        ->and($response->json('local'))->toBe('CAMPO GRANDE/MS')
        ->and($response->json('aviso'))->toBeNull();
});

it('confere de graça se o CPF do responsável consta no quadro societário', function () {
    Http::fake(['minhareceita.org/*' => Http::response(respostaRfbDoPrefill(), 200)]);

    $response = pedirPrefill([
        'documento' => '11222333000181',
        'cpf' => '099.408.627-09',
    ]);

    expect($response->json('socio_confere'))->toBeTrue();
});

it('não afirma que o CPF é sócio quando ele não bate com o quadro', function () {
    Http::fake(['minhareceita.org/*' => Http::response(respostaRfbDoPrefill(), 200)]);

    $response = pedirPrefill([
        'documento' => '11222333000181',
        'cpf' => '52998224725',
    ]);

    expect($response->json('socio_confere'))->toBeFalse();
});

// ------------------------------------------------------------------ avisa, nunca barra

it('avisa sobre situação cadastral não ativa sem bloquear o cadastro', function () {
    Http::fake(['minhareceita.org/*' => Http::response(respostaRfbDoPrefill([
        'descricao_situacao_cadastral' => 'BAIXADA',
        'situacao_cadastral' => 8,
    ]), 200)]);

    $response = pedirPrefill(['documento' => '11222333000181']);

    $response->assertOk();
    expect($response->json('ok'))->toBeTrue()
        ->and($response->json('ativa'))->toBeFalse()
        ->and($response->json('aviso'))->toContain('BAIXADA');
});

it('avisa quando a Receita não conhece o CNPJ, sem bloquear', function () {
    Http::fake(['minhareceita.org/*' => Http::response(['message' => 'not found'], 404)]);

    $response = pedirPrefill(['documento' => '11222333000181']);

    $response->assertOk();
    expect($response->json('ok'))->toBeTrue()
        ->and($response->json('status'))->toBe('nao_encontrado')
        ->and($response->json('razao_social'))->toBeNull()
        ->and($response->json('aviso'))->not->toBeNull();
});

it('fica em silêncio quando a origem está fora do ar', function () {
    Http::fake(fn () => throw new \Illuminate\Http\Client\ConnectionException('timeout'));

    $response = pedirPrefill(['documento' => '11222333000181']);

    // Origem grátis de terceiro não pode virar erro no funil de cadastro: sem aviso,
    // sem alarme, o formulário segue como se o campo nunca tivesse sido consultado.
    $response->assertOk();
    expect($response->json('status'))->toBe('indisponivel')
        ->and($response->json('aviso'))->toBeNull();
});

it('sugere a area de atuacao pelo CNAE principal', function () {
    Http::fake(['*' => Http::response(respostaRfbDoPrefill(), 200)]);

    pedirPrefill(['documento' => '11222333000181'])->assertOk()->assertJsonPath('persona_sugerida', 'contador');
});

it('nao sugere area quando o CNAE nao e de nenhuma vertical', function () {
    Http::fake(['*' => Http::response(respostaRfbDoPrefill(['cnae_fiscal' => 4711302]), 200)]);

    pedirPrefill(['documento' => '11222333000181'])->assertOk()->assertJsonPath('persona_sugerida', null);
});
