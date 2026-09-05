<?php

use App\Services\Consultas\Fontes\Advocacia\TceSpApenadosFonte;

/**
 * TCE-SP Certidão de Apenados. Contrato do painel colado em 2026-07-29, sem chamada externa.
 *
 * O ponto sensível é o cruzamento do `nada_consta` NATIVO com a relação: a origem tem uma flag
 * própria, e tratar flag como veredito foi o bug do `MteCertidaoDebitosFonte`.
 */
beforeEach(function () {
    config()->set('consultas.infosimples_ativo', true);
    config()->set('consultas.providers.infosimples.token', 'test-token');
    config()->set('advocacia.fontes_publicas_liberadas', []);
    config()->set('advocacia.fontes_pf_liberadas', []);
});

/** `data[0]` do exemplo do painel, tipo 1 (impedimento de licitação). */
function apenadosData(array $extra = []): array
{
    return ['data' => [array_merge([
        'data_hora_documento_certificado_digitalmente' => '29/07/2026 21h28',
        'titulo' => 'CERTIDÃO DE APENADOS',
        'mensagem' => 'Exemplo de mensagem',
    ], $extra)]];
}

test('nasce em manutenção e o gate destrava', function () {
    expect((new TceSpApenadosFonte)->pronta())->toBeFalse();

    config()->set('advocacia.fontes_publicas_liberadas', ['tce_sp_apenados']);

    expect((new TceSpApenadosFonte)->pronta())->toBeTrue()
        ->and((new TceSpApenadosFonte)->chave())->toBe('tce_sp_apenados')
        ->and((new TceSpApenadosFonte)->slug())->toBe('tce/sp/certidao-apenados');
});

/**
 * O default é **2**, não 1: o endpoint vivo inverte o que o painel documenta. Com `tipo_certidao=1`
 * o TCE-SP emite a certidão de REPASSE, e uma empresa impedida de licitar sai como "nada consta" —
 * falso negativo numa fonte paga. Provado por 2 smokes em 2026-07-30 (ver `config/advocacia.php`).
 * Este teste é o guard: baixar o default para 1 volta a fazer a pergunta errada.
 */
test('params levam o documento mais o tipo_certidao, default 2 (licitação)', function () {
    expect((new TceSpApenadosFonte)->params(['tipo_pessoa' => 'PJ', 'documento' => '12.345.678/9012-34']))
        ->toBe(['cnpj' => '12345678901234', 'tipo_certidao' => '2']);

    config()->set('advocacia.tce_sp.tipo_certidao', '1');

    expect((new TceSpApenadosFonte)->params(['tipo_pessoa' => 'PJ', 'documento' => '12345678901234']))
        ->toBe(['cnpj' => '12345678901234', 'tipo_certidao' => '1']);
});

test('registro na chave impedimentos_repasse conta como apontamento', function () {
    // A origem entrega o impedimento de LICITAÇÃO dentro de `impedimentos_repasse` quando
    // `tipo_certidao=2` (a chave segue a mesma inversão do param). Ler só a chave "certa" faria a
    // fonte absolver quem está impedido.
    $bloco = (new TceSpApenadosFonte)->normalizar([
        'code' => 200,
        'data' => [[
            'nada_consta' => false,
            'impedimentos_licitacao_contrato_chamamento_celebracao' => [],
            'impedimentos_repasse' => [[
                'orgao_apenador' => 'PREFEITURA MUNICIPAL DE BERNARDINO DE CAMPOS',
                'tipo_apenacao' => 'Art. 156, inciso III da Lei 14.133/21 - impedimento de licitar/contratar.',
                'data_inicio' => '06/10/2025',
                'data_termino' => '06/10/2028',
            ]],
        ]],
        'header' => ['requested_at' => '2026-07-30T04:41:00Z'],
    ])['tce_sp_apenados'];

    expect($bloco['status'])->toBe('Positiva')
        ->and($bloco['nada_consta'])->toBeFalse()
        ->and($bloco['total_registros'])->toBe(1);
});

test('PF só é vendida depois de liberada — o param aceita, o produto não', function () {
    expect((new TceSpApenadosFonte)->aceitaPessoa())->toBe(['PJ']);

    config()->set('advocacia.fontes_pf_liberadas', ['tce_sp_apenados']);

    expect((new TceSpApenadosFonte)->aceitaPessoa())->toBe(['PF', 'PJ']);
});

test('impedimento de licitação vira Positiva com os campos do registro', function () {
    $resultado = (new TceSpApenadosFonte)->normalizar(apenadosData([
        'nada_consta' => false,
        'impedimentos_licitacao_contrato_chamamento_celebracao' => [[
            'nome_beneficiario' => 'ACME LTDA',
            'cnpj_cpf' => '12.345.678/9012-34',
            'processo' => '1111111-11.1111.1.11.1111',
            'orgao_apenador' => 'Prefeitura de Santos',
            'data_publicacao_sentenca' => '10/02/2024',
            'data_transito_julgado' => '03/08/2024',
        ]],
    ]), 'sucesso')['tce_sp_apenados'];

    expect($resultado['status'])->toBe('Positiva')
        ->and($resultado['nada_consta'])->toBeFalse()
        ->and($resultado['total_registros'])->toBe(1)
        ->and($resultado['titulo'])->toBe('CERTIDÃO DE APENADOS')
        ->and($resultado['emissao_data'])->toBe('29/07/2026 21h28')
        ->and($resultado['registros'][0])->toMatchArray([
            'nome_beneficiario' => 'ACME LTDA',
            'orgao_apenador' => 'Prefeitura de Santos',
            'data_transito_julgado' => '03/08/2024',
        ]);
});

test('impedimento de repasse (tipo 2) é lido pela mesma classe', function () {
    // Uma chamada atende um tipo; ler as duas chaves cobre qualquer tipo sem chamada extra.
    $resultado = (new TceSpApenadosFonte)->normalizar(apenadosData([
        'nada_consta' => false,
        'impedimentos_repasse' => [[
            'orgao_apenador' => 'Câmara de Campinas',
            'processo' => '2222222-22.2222.2.22.2222',
            'tipo_apenacao' => 'Impedimento de repasse',
            'data_inicio' => '08/05/2018',
            'data_termino' => '08/05/2026',
        ]],
    ]), 'sucesso')['tce_sp_apenados'];

    expect($resultado['status'])->toBe('Positiva')
        ->and($resultado['registros'][0]['tipo_apenacao'])->toBe('Impedimento de repasse');
});

test('nada_consta true com relação vazia é Negativa', function () {
    $resultado = (new TceSpApenadosFonte)->normalizar(apenadosData([
        'nada_consta' => true,
        'impedimentos_licitacao_contrato_chamamento_celebracao' => [],
        'impedimentos_repasse' => [],
    ]), 'sucesso')['tce_sp_apenados'];

    expect($resultado['status'])->toBe('Negativa')
        ->and($resultado['nada_consta'])->toBeTrue()
        ->and($resultado['total_registros'])->toBe(0);
});

test('nada_consta true SEM a relação continua sendo resposta — a flag é o sinal desta origem', function () {
    // `chavesSinalRelacao()` inclui `nada_consta`: a presença da flag prova que o bloco foi
    // respondido, então não há o que indeterminar mesmo sem o array.
    $resultado = (new TceSpApenadosFonte)->normalizar(apenadosData(['nada_consta' => true]), 'sucesso')['tce_sp_apenados'];

    expect($resultado['status'])->toBe('Negativa')
        ->and($resultado['nada_consta'])->toBeTrue();
});

test('nada_consta FALSE sem nenhum apontamento fica INDETERMINADO', function () {
    // A origem afirma que consta e não mostra o quê: não dá para acusar sem o apontamento nem
    // certificar limpo contra a própria flag. Lição do MteCertidaoDebitos (flag ≠ veredito).
    $resultado = (new TceSpApenadosFonte)->normalizar(apenadosData([
        'nada_consta' => false,
        'impedimentos_licitacao_contrato_chamamento_celebracao' => [],
    ]), 'sucesso')['tce_sp_apenados'];

    expect($resultado['status'])->toBe('INDETERMINADO')
        ->and($resultado['nada_consta'] ?? null)->not->toBeTrue()
        ->and($resultado['mensagem'])->toContain('não devolveu a relação');
});

test('200 sem flag e sem relação fica INDETERMINADO, nunca Negativa', function () {
    $resultado = (new TceSpApenadosFonte)->normalizar(apenadosData(), 'sucesso')['tce_sp_apenados'];

    expect($resultado['status'])->toBe('INDETERMINADO')
        ->and($resultado['mensagem'])->toContain('sem a relação de registros');
});

test('item presente vence a flag: nada_consta true com apontamento é Positiva', function () {
    // Contradição da origem — o apontamento existe, e a flag não o apaga.
    $resultado = (new TceSpApenadosFonte)->normalizar(apenadosData([
        'nada_consta' => true,
        'impedimentos_repasse' => [['orgao_apenador' => 'TCE-SP', 'tipo_apenacao' => 'Impedimento']],
    ]), 'sucesso')['tce_sp_apenados'];

    expect($resultado['status'])->toBe('Positiva')
        ->and($resultado['total_registros'])->toBe(1);
});

test('611 é INDETERMINADO e 612 é nada consta, com o print preservado', function () {
    $i = (new TceSpApenadosFonte)->normalizar([
        'errors' => ['Os dados não podem ser exibidos. Entre em contato.'],
        'site_receipts' => ['https://example.test/611.html'],
    ], 'indeterminado')['tce_sp_apenados'];

    $n = (new TceSpApenadosFonte)->normalizar([
        'errors' => ['Nenhum registro foi localizado com os parâmetros informados'],
        'site_receipts' => ['https://example.test/612.html'],
    ], 'nao_encontrado')['tce_sp_apenados'];

    expect($i['status'])->toBe('INDETERMINADO')
        ->and($i['comprovante'])->toBe('https://example.test/611.html')
        ->and($n['status'])->toBe('Negativa')
        ->and($n['nada_consta'])->toBeTrue()
        ->and($n['comprovante'])->toBe('https://example.test/612.html');
});
