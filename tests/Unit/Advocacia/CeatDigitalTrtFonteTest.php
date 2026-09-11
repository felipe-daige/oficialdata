<?php

use App\Services\Consultas\Fontes\Advocacia\CeatDigitalTrtFonte;

/**
 * CEAT DIGITAL (acervo eletrônico/PJe do TRT) — a irmã da `ceat_trt`, que só traz o físico.
 *
 * Contrato: `docs/provedores/infosimples/README.md` §"CEAT digital do TRT2" (params `cpf` |
 * `cnpj_raiz`) + `catalogo.md` (o endpoint existe em TRT2, TRT7 e TRT10 e em mais nenhum).
 */
beforeEach(function () {
    config()->set('consultas.infosimples_ativo', true);
    config()->set('consultas.providers.infosimples.token', 'token-de-teste');
    config()->set('consultas.ceat.trts_indisponiveis', []);
    config()->set('advocacia.fontes_publicas_liberadas', ['ceat_trt_digital']);
});

it('nasce gateada: sem entrar nas liberadas, não vende', function () {
    // A mãe (`CeatTrtFonte`) é anterior ao gate e fica pronta só com o token. Herdar essa isenção
    // colocaria uma fonte nunca smokada na vitrine no primeiro deploy.
    expect((new CeatDigitalTrtFonte)->pronta())->toBeTrue();

    config()->set('advocacia.fontes_publicas_liberadas', []);
    expect((new CeatDigitalTrtFonte)->pronta())->toBeFalse();
});

it('só roteia os três TRTs que publicam o endpoint digital', function () {
    $fonte = new CeatDigitalTrtFonte;

    // TRT2 (capital), TRT7 (CE) e TRT10 (DF) têm; TRT15 (interior de SP) e TRT3 (MG) não.
    expect($fonte->slugPara(['uf' => 'SP', 'municipio' => 'São Paulo']))->toBe('tribunal/trt2/ceat-digital')
        ->and($fonte->slugPara(['uf' => 'CE']))->toBe('tribunal/trt7/ceat-digital')
        ->and($fonte->slugPara(['uf' => 'DF']))->toBe('tribunal/trt10/ceat-digital')
        ->and($fonte->trtPara(['uf' => 'SP', 'municipio' => 'Campinas']))->toBeNull()
        ->and($fonte->trtPara(['uf' => 'MG']))->toBeNull();
});

it('fora dos três, fica indisponível sem cobrar e o motivo nomeia quem responde', function () {
    $fonte = new CeatDigitalTrtFonte;
    $alvo = ['uf' => 'MG', 'documento' => '60872504000123'];

    expect($fonte->aplicavelPara($alvo))->toBeFalse()
        ->and($fonte->motivoIndisponivel($alvo))->toContain('TRT2')
        ->and($fonte->motivoIndisponivel($alvo))->toContain('CNDT');
});

it('em SP sem município não chuta a região — o interior é TRT15, que não tem acervo eletrônico', function () {
    $fonte = new CeatDigitalTrtFonte;

    expect($fonte->aplicavelPara(['uf' => 'SP', 'documento' => '60872504000123']))->toBeFalse()
        ->and($fonte->motivoIndisponivel(['uf' => 'SP', 'documento' => '60872504000123']))
        ->toContain('município');
});

it('manda cnpj_raiz de 8, nunca o CNPJ de 14 — e nem nome nem cpf_solicitante', function () {
    $fonte = new CeatDigitalTrtFonte;

    $params = $fonte->params([
        'documento' => '60872504000123',
        'tipo_pessoa' => 'PJ',
        'razao_social' => 'ITAU UNIBANCO HOLDING S.A.',
        'cpf_solicitante' => '08403652178',
    ]);

    // Param a mais é o que fez o TRT23 devolver 607 BILLABLE na física.
    expect($params)->toBe(['cnpj_raiz' => '60872504']);
});

it('CNPJ alfanumérico também vira raiz de 8', function () {
    // A raiz são os 8 primeiros caracteres, com letra ou sem — `Documento::normalizar` decide.
    expect((new CeatDigitalTrtFonte)->params(['documento' => '12ABC34501DE35']))
        ->toBe(['cnpj_raiz' => '12ABC345']);
});

it('em PF o param é cpf', function () {
    expect((new CeatDigitalTrtFonte)->params(['documento' => '084.036.521-78', 'tipo_pessoa' => 'PF']))
        ->toBe(['cpf' => '08403652178']);
});

it('lê o positivo AGRUPADO POR VARA: 3 grupos com 5 processos contam 5, não 3', function () {
    // 🔴 O shape desta origem: `lista_processos` é `[{vara, processos[]}]`, e não a lista de
    // números do físico. Herdar o mapeamento da mãe gravaria objetos onde a tela espera string.
    $bloco = (new CeatDigitalTrtFonte)->normalizar(['data' => [[
        'nada_consta' => false,
        'codigo_verificacao' => 'ABC123',
        'horario_emissao' => '09/09/2026 14:30:00',
        'processos_encontrados_cpf_cnpj' => [
            'quantidade' => null,
            'total_processos' => null,
            'lista_processos' => [
                ['vara' => '1ª Vara do Trabalho de São Paulo', 'processos' => ['1000100-78.2019.5.02.0037', '1000200-11.2020.5.02.0037']],
                ['vara' => '15ª Vara do Trabalho de São Paulo', 'processos' => ['1000300-22.2021.5.02.0015']],
                ['vara' => '42ª Vara do Trabalho de São Paulo', 'processos' => ['1000400-33.2022.5.02.0042', '1000500-44.2023.5.02.0042']],
            ],
        ],
    ]]]);

    $dados = $bloco['ceat_trt_digital'] ?? $bloco;

    expect($dados['status'])->toBe('Positiva')
        ->and($dados['total_processos'])->toBe(5)
        ->and($dados['processos_cnpj_quantidade'])->toBe(5)
        ->and($dados['processos_cnpj'])->toBe([
            '1000100-78.2019.5.02.0037',
            '1000200-11.2020.5.02.0037',
            '1000300-22.2021.5.02.0015',
            '1000400-33.2022.5.02.0042',
            '1000500-44.2023.5.02.0042',
        ])
        ->and($dados['processos_por_vara'])->toHaveCount(3)
        ->and($dados['processos_por_vara'][1]['vara'])->toBe('15ª Vara do Trabalho de São Paulo')
        ->and($dados['certidao_codigo'])->toBe('ABC123')
        ->and($dados['emissao_data'])->toBe('09/09/2026');
});

it('shape MEDIDO: grupos_processos na raiz, e a contagem descreve o que a certidão lista', function () {
    // 🔴 Recorte REAL do smoke pago de 2026-09-09 (Itaú, TRT2, `200`, R$ 0,24): a origem devolveu
    // `total_processos: 57` e `quantidade: 57` sobre 57 VARAS que somam 76 processos distintos.
    // O número dela conta grupo, não ação — aceitá-lo subdeclara risco trabalhista.
    $grupos = [];
    $esperados = 0;
    foreach (range(1, 57) as $i) {
        // 19 varas com 2 processos + 38 com 1 = 76 distintos, a mesma proporção do smoke.
        $processos = $i <= 19
            ? ["100000{$i}-11.2025.5.02.0001", "100000{$i}-22.2025.5.02.0002"]
            : ["100000{$i}-33.2025.5.02.0003"];
        $esperados += count($processos);
        $grupos[] = ['vara' => "{$i}ª Vara do Trabalho de São Paulo", 'processos' => $processos];
    }

    expect($esperados)->toBe(76);

    $bloco = (new CeatDigitalTrtFonte)->normalizar(['data' => [[
        'nada_consta' => false,
        'codigo_verificacao' => '193.575.296.659',
        'normalizado_expedicao_datahora' => '09/09/2026 06:06:26',
        'total_processos' => 57,
        'grupos_processos' => $grupos,
        'processos_encontrados_cpf_cnpj' => ['quantidade' => 57, 'lista_processos' => []],
    ]]]);

    $dados = $bloco['ceat_trt_digital'] ?? $bloco;

    expect($dados['status'])->toBe('Positiva')
        ->and($dados['processos_por_vara'])->toHaveCount(57)
        ->and($dados['total_processos'])->toBe(76)
        ->and($dados['processos_cnpj_quantidade'])->toBe(76)
        ->and($dados['certidao_codigo'])->toBe('193.575.296.659')
        ->and($dados['emissao_data'])->toBe('09/09/2026');
});

it('processo repetido em duas varas conta UMA vez — inflar risco é o erro simétrico', function () {
    $bloco = (new CeatDigitalTrtFonte)->normalizar(['data' => [[
        'nada_consta' => false,
        'grupos_processos' => [
            ['vara' => '1ª Vara', 'processos' => ['1000100-78.2019.5.02.0037']],
            ['vara' => '2ª Vara (redistribuído)', 'processos' => ['1000100-78.2019.5.02.0037']],
        ],
    ]]]);

    $dados = $bloco['ceat_trt_digital'] ?? $bloco;

    expect($dados['processos_por_vara'])->toHaveCount(2)
        ->and($dados['total_processos'])->toBe(1);
});

it('lista plana não vira falso vazio — se a origem mudar para o shape do físico, o número sobrevive', function () {
    $bloco = (new CeatDigitalTrtFonte)->normalizar(['data' => [[
        'nada_consta' => false,
        'processos_encontrados_cpf_cnpj' => ['lista_processos' => ['1000100-78.2019.5.02.0037']],
    ]]]);

    $dados = $bloco['ceat_trt_digital'] ?? $bloco;

    expect($dados['processos_cnpj'])->toBe(['1000100-78.2019.5.02.0037'])
        ->and($dados['total_processos'])->toBe(1);
});

it('nada consta vira Negativa, com a lista vazia', function () {
    $bloco = (new CeatDigitalTrtFonte)->normalizar(['data' => [[
        'nada_consta' => true,
        'codigo_verificacao' => 'XYZ789',
        'processos_encontrados_cpf_cnpj' => ['lista_processos' => [], 'quantidade' => 0],
    ]]]);

    $dados = $bloco['ceat_trt_digital'] ?? $bloco;

    expect($dados['status'])->toBe('Negativa')
        ->and($dados['processos_cnpj'])->toBe([]);
});
