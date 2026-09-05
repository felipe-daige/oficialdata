<?php

use App\Services\Consultas\Fontes\Advocacia\CenprotSpProtestosFonte;

/**
 * CENPROT-SP. Contrato do painel colado em 2026-07-30.
 *
 * Dois riscos guiam os testes: `cartorios` é **mapa por UF** (a base de lista contaria 1 registro por
 * UF, não por cartório) e `retornou_todos_os_protestos_do_site: false` significa relação incompleta —
 * afirmar o número exato subcontaria a dívida.
 */
beforeEach(function () {
    config()->set('consultas.infosimples_ativo', true);
    config()->set('consultas.providers.infosimples.token', 'test-token');
    config()->set('advocacia.fontes_publicas_liberadas', ['cenprot_sp_protestos']);
});

/** `data[0]` do exemplo do painel. */
function cenprotData(array $extra = []): array
{
    return ['data' => [array_merge([
        'cartorios' => [
            'SP' => [[
                'codigo' => '111',
                'nome' => '1º Cartório de Protesto',
                'endereco' => 'Avenida Paulista, 807',
                'telefone' => '(11) 1111-1111',
                'comarca' => 'BARUERI',
                'quantidade' => 2,
                'valor_string' => 'R$ 15.057,99',
                'valor' => 15057.99,
                'municipio' => 'SAO PAULO / SP',
                'cidade' => 'São Paulo',
                'bairro' => 'Bela Vista',
                'protestos' => [[
                    'cpf_cnpj' => '12.345.678/9012-34',
                    'valor_string' => 'R$ 5.181,58',
                    'valor' => 5181.58,
                    'valor_cancelamento_string' => 'R$ 945,73',
                    'valor_cancelamento' => 945.73,
                    'valor_quitacao_string' => '-------',
                    'valor_quitacao' => 0.0,
                    'observacoes' => '',
                ]],
            ]],
        ],
        'protocolo_consulta' => '01234567890',
        'documento_pesquisado' => '11111111111111',
        'retornou_todos_os_protestos_do_site' => true,
        'quantidade_titulos' => 2,
    ], $extra)]];
}

test('gate: nasce em manutenção e aceita PF e PJ', function () {
    config()->set('advocacia.fontes_publicas_liberadas', []);
    expect((new CenprotSpProtestosFonte)->pronta())->toBeFalse();

    config()->set('advocacia.fontes_publicas_liberadas', ['cenprot_sp_protestos']);
    expect((new CenprotSpProtestosFonte)->pronta())->toBeTrue()
        ->and((new CenprotSpProtestosFonte)->aceitaPessoa())->toBe(['PF', 'PJ'])
        ->and((new CenprotSpProtestosFonte)->slug())->toBe('cenprot-sp/protestos');
});

test('params levam só o documento, na chave do tipo de pessoa', function () {
    expect((new CenprotSpProtestosFonte)->params(['tipo_pessoa' => 'PJ', 'documento' => '12.345.678/9012-34']))
        ->toBe(['cnpj' => '12345678901234'])
        ->and((new CenprotSpProtestosFonte)->params(['tipo_pessoa' => 'PF', 'documento' => '529.982.247-25']))
        ->toBe(['cpf' => '52998224725']);
});

test('o mapa por UF é achatado em uma linha por CARTÓRIO', function () {
    // Sem achatar, `cartorios` (1 chave "SP") contaria como 1 registro mesmo com 2 cartórios.
    $bloco = (new CenprotSpProtestosFonte)->normalizar(cenprotData([
        'cartorios' => [
            'SP' => [
                ['nome' => '1º Cartório', 'comarca' => 'BARUERI', 'quantidade' => 2, 'valor' => 100.0],
                ['nome' => '2º Cartório', 'comarca' => 'SANTOS', 'quantidade' => 1, 'valor' => 50.5],
            ],
        ],
        'quantidade_titulos' => 3,
    ]), 'sucesso')['cenprot_sp_protestos'];

    expect($bloco['total_cartorios'])->toBe(2)
        ->and($bloco['registros'][0]['uf'])->toBe('SP')
        ->and($bloco['registros'][1]['comarca'])->toBe('SANTOS')
        ->and($bloco['valor_total'])->toBe(150.5)
        // O veredito conta TÍTULOS, não cartórios.
        ->and($bloco['total_titulos'])->toBe(3)
        ->and($bloco['total_registros'])->toBe(3);
});

test('protesto vira Positiva com os valores de negociação preservados', function () {
    $bloco = (new CenprotSpProtestosFonte)->normalizar(cenprotData(), 'sucesso')['cenprot_sp_protestos'];

    expect($bloco['status'])->toBe('Positiva')
        ->and($bloco['nada_consta'])->toBeFalse()
        ->and($bloco['total_titulos'])->toBe(2)
        ->and($bloco['protocolo_consulta'])->toBe('01234567890')
        ->and($bloco['registros'][0]['telefone'])->toBe('(11) 1111-1111')
        // `valor_cancelamento`/`valor_quitacao` são o custo de limpar o protesto — é o que se negocia.
        ->and($bloco['registros'][0]['titulos'][0])->toMatchArray([
            'valor' => 5181.58,
            'valor_cancelamento' => 945.73,
        ]);
});

test('valor formatado da origem nunca vaza — só o float', function () {
    // `valor_quitacao_string` chega como "-------" e `valor_string` como "R$ 15.057,99".
    $serializado = json_encode(
        (new CenprotSpProtestosFonte)->normalizar(cenprotData(), 'sucesso'),
        JSON_UNESCAPED_UNICODE,
    );

    expect($serializado)->not->toContain('R$ 15.057,99')
        ->and($serializado)->not->toContain('-------')
        ->and($serializado)->not->toContain('valor_string');
});

test('relação incompleta não afirma o número exato', function () {
    // Dizer "constam 2" quando o site tinha mais é subcontar dívida.
    $bloco = (new CenprotSpProtestosFonte)->normalizar(cenprotData([
        'retornou_todos_os_protestos_do_site' => false,
    ]), 'sucesso')['cenprot_sp_protestos'];

    expect($bloco['relacao_completa'])->toBeFalse()
        ->and($bloco['mensagem'])->toContain('pelo menos 2')
        ->and($bloco['mensagem'])->toContain('não devolveu a relação completa');
});

test('quantidade_titulos = 0 é nada consta, mesmo sem cartório', function () {
    // Contagem da origem é resposta — inclusive zero.
    $bloco = (new CenprotSpProtestosFonte)->normalizar([
        'data' => [['quantidade_titulos' => 0]],
    ], 'sucesso')['cenprot_sp_protestos'];

    expect($bloco['status'])->toBe('Negativa')
        ->and($bloco['nada_consta'])->toBeTrue()
        ->and($bloco['mensagem'])->toContain('Nada consta nos cartórios');
});

test('a contagem da origem vence a soma local', function () {
    // A origem conhece o acervo inteiro; a nossa soma vê só os cartórios que couberam no teto.
    $bloco = (new CenprotSpProtestosFonte)->normalizar(cenprotData([
        'quantidade_titulos' => 47,
    ]), 'sucesso')['cenprot_sp_protestos'];

    expect($bloco['total_titulos'])->toBe(47);
});

test('200 sem cartorios e sem contagem fica INDETERMINADO', function () {
    // Relação ausente ≠ relação vazia: aqui a fonte é paga e absolver seria pior que não concluir.
    $bloco = (new CenprotSpProtestosFonte)->normalizar([
        'data' => [['protocolo_consulta' => '999']],
    ], 'sucesso')['cenprot_sp_protestos'];

    expect($bloco['status'])->toBe('INDETERMINADO')
        ->and($bloco['nada_consta'] ?? null)->not->toBeTrue()
        ->and($bloco['mensagem'])->toContain('sem a relação de registros');
});

test('612 é nada consta e guarda o print; 611 é INDETERMINADO', function () {
    $n = (new CenprotSpProtestosFonte)->normalizar([
        'errors' => ['Nenhum registro foi localizado com os parâmetros informados'],
        'site_receipts' => ['https://example.test/612.html'],
    ], 'nao_encontrado')['cenprot_sp_protestos'];

    $i = (new CenprotSpProtestosFonte)->normalizar([
        'errors' => ['Os dados não podem ser exibidos. Entre em contato.'],
    ], 'indeterminado')['cenprot_sp_protestos'];

    expect($n['status'])->toBe('Negativa')
        ->and($n['nada_consta'])->toBeTrue()
        ->and($n['comprovante'])->toBe('https://example.test/612.html')
        ->and($i['status'])->toBe('INDETERMINADO');
});
