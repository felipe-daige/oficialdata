<?php

use App\Services\Consultas\Fontes\Advocacia\AmbientalDocumentoFonte;
use App\Services\Consultas\Providers\GeoPublicoProvider;
use App\Services\Relatorios\LeitorResultados;
use App\Services\Relatorios\MontarRelatorioImovel;
use Tests\TestCase;

uses(TestCase::class);

/** O detalhe de uma fonte que respondeu com sucesso. */
function detalheDe(string $chave, array $bloco): ?array
{
    return app(LeitorResultados::class)->detalhe([$chave => $bloco, '_fontes_meta' => [$chave => ['status' => 'sucesso']]], $chave);
}

test('certidão manda código, número e datas em ISO, nos dois formatos da origem', function () {
    expect(detalheDe('cndt', ['status' => 'Negativa', 'certidao_codigo' => '12345678/2026', 'emissao_data' => '20/12/2026', 'data_validade' => '18/06/2027']))
        ->toBe(['codigo' => '12345678/2026', 'emissao' => '2026-12-20', 'validade' => '2027-06-18'])
        ->and(detalheDe('certidao_trf3_direta', ['status' => 'Negativa', 'certidao_codigo' => '2026/1', 'codigo_verificacao' => 'abc1', 'emissao_data' => '2026-12-20 10:00:00', 'data_validade' => null]))
        ->toBe(['codigo' => 'abc1', 'numero' => '2026/1', 'emissao' => '2026-12-20'])
        ->and(detalheDe('cndt', ['status' => 'Negativa', 'data_validade' => '31/02/2027']))->toBeNull()
        ->and(detalheDe('cndt', ['status' => 'Negativa']))->toBeNull();
});

test('dívida manda o valor em número e cada item', function () {
    expect(detalheDe('pgfn_devedores', ['status' => 'Positiva', 'nada_consta' => false, 'total_registros' => 1, 'total_divida' => 1500.5,
        'registros' => [['descricao' => 'FGTS', 'total' => 1500.5]]]))
        ->toBe(['valor' => 1500.5, 'itens' => [['nome' => 'FGTS', 'valor' => 1500.5]]])
        ->and(detalheDe('cadin_nacional', ['status' => 'Positiva', 'nada_consta' => false, 'total_registros' => 1, 'valor_total' => 'R$ 1.234,56', 'valor_total_numero' => 1234.56,
            'registros' => [['origem' => 'FGTS', 'valor' => 'R$ 1.234,56', 'data_informacao' => '01/02/2026']]]))
        ->toBe(['valor' => 1234.56, 'total' => 1, 'itens' => [['nome' => 'FGTS', 'data' => '2026-02-01', 'valor' => 1234.56]]]);
});

test('sanção, embargo e parcela saem sem nome de terceiro, com teto de itens', function () {
    $sancao = ['tipo' => 'Suspensão', 'orgao_sancionador' => 'Órgão X', 'processo' => '1', 'data_inicio' => '01/02/2026', 'nome_informado' => 'FULANO', 'fundamentacao_legal' => 'Lei 8666, art. 87'];
    $ceis = detalheDe('ceis', ['status' => 'Positiva', 'nada_consta' => false, 'total_registros' => 125, 'registros' => array_fill(0, 125, $sancao)]);
    $sigef = detalheDe('sigef_parcelas', ['status' => 'Positiva', 'nada_consta' => false, 'total_registros' => 1,
        'parcelas' => [['nome' => 'Fazenda Exemplo', 'codigo_parcela' => 'p1', 'matricula' => '10', 'area_ha' => 12.5, 'detentor' => ['nome' => 'FULANO']]]]);
    $bases = fn (?array $icmbio) => (new ReflectionMethod(AmbientalDocumentoFonte::class, 'mapearSucesso'))->invoke(app(AmbientalDocumentoFonte::class), ['bases' => [
        'ibama_embargos' => [['num_tad' => '9', 'data' => '2025-03-01', 'qtd_area_embargada' => 4, 'nome_imovel' => 'FULANO']], 'ibama_autos' => [], 'icmbio_embargos' => $icmbio]]);
    $ambiental = detalheDe('ambiental_documento', $bases(null));

    expect($ceis['total'])->toBe(125)->and($ceis['itens'])->toHaveCount(100)
        ->and($ceis['itens'][0])->toBe(['tipo' => 'Suspensão', 'orgao' => 'Órgão X', 'numero' => '1', 'data' => '2026-02-01', 'fundamento' => 'Lei 8666, art. 87'])
        ->and($sigef)->toBe(['total' => 1, 'itens' => [['nome' => 'Fazenda Exemplo', 'numero' => 'p1', 'matricula' => '10', 'area_ha' => 12.5]]])
        ->and($ambiental)->toBe(['total' => 1, 'incompleto' => true, 'itens' => [['tipo' => 'embargo', 'orgao' => 'Ibama', 'numero' => '9', 'data' => '2025-03-01', 'area_ha' => 4.0]]])
        ->and(json_encode([$ceis, $sigef, $ambiental]))->not->toContain('FULANO')
        ->and(detalheDe('ceis', ['status' => 'Negativa', 'nada_consta' => true, 'total_registros' => 0, 'registros' => []]))->toBeNull();
});

test('listas de sanção e de trabalho escravo mandam cada registro, sem o nome escrito na lista', function (string $chave, array $registro, array $item) {
    expect(detalheDe($chave, ['status' => 'Positiva', 'nada_consta' => false, 'total_registros' => 1, 'registros' => [$registro]]))
        ->toBe(['total' => 1, 'itens' => [$item]]);
})->with([
    'OFAC' => ['ofac_sancoes', ['name' => 'FULANO', 'type' => 'Individual', 'program' => 'SDGT', 'list' => 'SDN'], ['tipo' => 'Individual', 'lista' => 'SDN', 'programa' => 'SDGT']],
    'ONU' => ['onu_sancoes', ['first_name' => 'FULANO', 'un_list_type' => 'Al-Qaida', 'reference_number' => 'QDi.1', 'listed_on' => '2010-05-01'], ['lista' => 'Al-Qaida', 'numero' => 'QDi.1', 'data' => '2010-05-01']],
    'trabalho escravo' => ['sit_trabalho_escravo', ['nome' => 'FULANO', 'estabelecimento' => 'Fazenda Exemplo', 'uf' => 'MG', 'ano_acao' => 2023, 'trabalhadores_envolvidos' => 4, 'inclusao_data' => '05/04/2024'],
        ['nome' => 'Fazenda Exemplo', 'uf' => 'MG', 'ano' => '2023', 'trabalhadores' => '4', 'data' => '2024-04-05']],
]);

test('consulta ambiental tem veredito: com embargo é positiva, sem nada é negativa, sem resposta é indeterminada', function () {
    $situacao = function (mixed $linhas) {
        $bloco = (new ReflectionMethod(AmbientalDocumentoFonte::class, 'mapearSucesso'))->invoke(app(AmbientalDocumentoFonte::class), ['bases' => array_fill_keys(GeoPublicoProvider::BASES, $linhas)]);

        return app(LeitorResultados::class)->situacao(['ambiental_documento' => $bloco, '_fontes_meta' => ['ambiental_documento' => ['status' => 'sucesso']]], 'ambiental_documento');
    };

    expect($situacao([['data' => '2025-03-01']]))->toBe('positiva')->and($situacao([]))->toBe('negativa')->and($situacao(null))->toBe('indeterminada');
});

test('o cartão da pessoa leva o detalhe, e relatório antigo sai com null', function () {
    $linhas = app(MontarRelatorioImovel::class)->linhas(['' => ['cndt']], ['cndt' => ['status' => 'Negativa', 'data_validade' => '18/06/2027'], '_fontes_meta' => ['cndt' => ['status' => 'sucesso']]]);
    $fontes = fn (array $l) => MontarRelatorioImovel::cartao(['papel' => 'pessoa', 'linhas' => $l], 'informado', null)['fontes'][0]['detalhe'];

    expect($fontes($linhas))->toBe(['validade' => '2027-06-18'])
        ->and($fontes([array_diff_key($linhas['cndt'], ['detalhe' => 1])]))->toBeNull();
});
