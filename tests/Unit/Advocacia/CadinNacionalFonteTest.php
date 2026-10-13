<?php

use App\Services\Consultas\Fontes\Advocacia\CadinNacionalFonte;

/**
 * CADIN Nacional pela Sollos (#52 PF / #59 PJ). Fixtures = respostas REAIS da Fase A de 2026-10-07
 * (docs/provedores/sollos/smokes.md), reduzidas e sem dado pessoal.
 */
function cadinNacionalFixture(string $nome): array
{
    return json_decode((string) file_get_contents(base_path("tests/Fixtures/Sollos/{$nome}.json")), true);
}

beforeEach(function () {
    config()->set('consultas.sollos_ativo', true);
    config()->set('consultas.providers.sollos.token', 'sk_teste');
    config()->set('advocacia.fontes_publicas_liberadas', ['cadin_nacional']);
});

test('#52 para CPF e #59 para CNPJ, com o parâmetro de cada um', function () {
    $fonte = new CadinNacionalFonte;

    expect($fonte->chave())->toBe('cadin_nacional')
        ->and($fonte->provider())->toBe('sollos')
        ->and($fonte->pronta())->toBeTrue()
        ->and($fonte->slugPara(['tipo_pessoa' => 'PF', 'documento' => '529.982.247-25']))->toBe('52')
        ->and($fonte->slugPara(['tipo_pessoa' => 'PJ', 'documento' => '06007841000107']))->toBe('59')
        ->and($fonte->params(['tipo_pessoa' => 'PJ', 'documento' => '06.007.841/0001-07']))->toBe(['cnpj' => '06007841000107'])
        ->and($fonte->custoCreditos())->toBe(0.19);
});

test('positivo: total em reais, só a origem com dívida e a inscrição lida das observações', function () {
    $b = (new CadinNacionalFonte)->normalizar(cadinNacionalFixture('cadin_59_pj_positivo'))['cadin_nacional'];

    expect($b['status'])->toBe('Positiva')
        ->and($b['nada_consta'])->toBeFalse()
        ->and($b['status_consulta'])->toBe('SUCESSO')
        ->and($b['valor_total'])->toBe('R$ 1.108.735,45')
        ->and($b['total_registros'])->toBe(1)
        ->and(array_keys($b['por_origem']))->toBe(['sida'])
        ->and($b['por_origem']['sida']['rotulo'])->toBe('Dívida ativa da União (PGFN)')
        ->and($b['por_origem']['sida']['valor'])->toBe('R$ 1.108.735,45')
        ->and($b['registros'][0]['inscricao'])->toBe('4342403846605')
        ->and($b['registros'][0]['estado_inscricao'])->toContain('SISPAR')
        ->and($b['registros'][0]['em_juizo'])->toBe('NAO')
        ->and($b['registros'][0]['situacao'])->toBe('Benefício Fiscal')
        ->and($b['registros'][0]['uf'])->toBe('AL')
        ->and($b['registros'][0]['data_informacao'])->toBe('30/09/2024')
        ->and($b['registros'][0]['valor'])->toBe('R$ 1.108.735,45')
        ->and($b['registros'][0]['origem'])->toBe('Dívida ativa da União (PGFN)')
        ->and($b['origem_base'])->not->toContain('protesto');
});

test('nada consta: Negativa, sem origem nem registro', function () {
    $b = (new CadinNacionalFonte)->normalizar(cadinNacionalFixture('cadin_52_pf_nada_consta'))['cadin_nacional'];

    expect($b['status'])->toBe('Negativa')
        ->and($b['nada_consta'])->toBeTrue()
        ->and($b['status_consulta'])->toBe('NAO_ENCONTRADO')
        ->and($b['por_origem'])->toBe([])
        ->and($b['registros'])->toBe([]);
});

test('sem divida_ativa a origem não respondeu: INDETERMINADO, nunca nada consta', function () {
    $raw = cadinNacionalFixture('cadin_59_pj_positivo');
    unset($raw['resultados']['dados']['divida_ativa']);

    $b = (new CadinNacionalFonte)->normalizar($raw)['cadin_nacional'];

    expect($b['status'])->toBe('INDETERMINADO')
        ->and($b)->not->toHaveKey('nada_consta');
});

test('observação incompleta: campo ausente é omitido, sem erro', function () {
    $raw = cadinNacionalFixture('cadin_59_pj_positivo');
    $raw['resultados']['dados']['divida_ativa']['detalhes'][0]['observacoes'] = "NUMERO_INSCRICAO:123\n";

    $r = (new CadinNacionalFonte)->normalizar($raw)['cadin_nacional']['registros'][0];

    expect($r['inscricao'])->toBe('123')
        ->and($r)->not->toHaveKey('em_juizo')
        ->and($r)->not->toHaveKey('estado_inscricao');
});

test('grava só a dívida: cadastro da resposta (nome, nascimento, razão social) não entra no bloco', function () {
    $raw = cadinNacionalFixture('cadin_52_pf_nada_consta');
    $raw['resultados']['dados']['rg'] = '1234567';
    $raw['resultados']['dados']['telefones'] = ['82999990000'];
    $raw['resultados']['dados']['endereco'] = 'RUA DAS FLORES 10';
    $json = json_encode((new CadinNacionalFonte)->normalizar($raw));
    $jsonPj = json_encode((new CadinNacionalFonte)->normalizar(cadinNacionalFixture('cadin_59_pj_positivo')));

    expect($json)->not->toContain('FULANO')->not->toContain('1980')->not->toContain('1234567')
        ->not->toContain('82999990000')->not->toContain('FLORES')
        ->and($jsonPj)->not->toContain('BRANDAO');
});
