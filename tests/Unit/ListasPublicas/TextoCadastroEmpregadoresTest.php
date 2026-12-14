<?php

use App\Services\ListasPublicas\Importadores\TextoCadastroEmpregadores;

/**
 * Fixture: trechos REAIS do `pdftotext -layout` do cadastro de 07/12/2026, com nomes, documentos
 * e endereços trocados por fictícios do mesmo tamanho (as colunas são o que o leitor usa).
 */
beforeEach(function () {
    $this->texto = file_get_contents(__DIR__.'/../../Fixtures/ListasPublicas/cadastro-empregadores.txt');
    $this->registros = collect(TextoCadastroEmpregadores::registros($this->texto))->keyBy(fn ($r) => $r['dados']['id']);
});

it('lê a data de atualização do cabeçalho', function () {
    expect(TextoCadastroEmpregadores::dataAtualizacao($this->texto))->toBe('2026-12-07');
});

it('acha toda linha da tabela e nenhuma do cabeçalho', function () {
    expect($this->registros->keys()->all())->toBe([1, 2, 15, 34, 35, 36]);
});

it('junta nome quebrado acima e abaixo da linha do documento', function () {
    $r = $this->registros[1];

    expect($r['documento'])->toBe('11222333000181')
        ->and($r['dados'])->toMatchArray([
            'ano_acao' => '2024',
            'uf' => 'SP',
            'nome' => '11.222.333 FULANO EXEMPLO TESTADO DA FICCAO',
            'cnpj' => '11.222.333/0001-81',
            'estabelecimento' => 'ROD. DO EXEMPLO, KM 100, CENTRO, CIDADE FICTÍCIA/SP',
            'trabalhadores_envolvidos' => 2,
            'cnae' => '4399-1/03',
            'decisao_data' => '15/05/2025',
            'inclusao_data' => '06/10/2025',
            'lista_data' => '2026-12-07',
        ])
        ->and($this->registros[35]['dados']['nome'])->toBe('EXEMPLO INDUSTRIA E COMERCIO D ALIMENTOS LTDA');
});

it('junta endereço quebrado e a inclusão em vários períodos', function () {
    expect($this->registros[34]['dados']['estabelecimento'])->toBe('SÍTIO DO EXEMPLO, ROD. BR-000, KM 1, ZONA RURAL, INVENTADA/GO')
        ->and($this->registros[34]['dados']['inclusao_data'])->toBe('06/04/2026')
        ->and($this->registros[35]['dados']['inclusao_data'])->toBe('05/04/2024 a 10/05/2024, 09/04/2025')
        ->and($this->registros[35]['dados']['decisao_data'])->toBe('19/02/2025');
});

it('CPF vira `cpf`, e a inclusão por sentença leva a nota de rodapé no lugar da marca', function () {
    $r = $this->registros[15];

    expect($r['documento'])->toBe('12345678909')
        ->and($r['dados'])->toMatchArray([
            'nome' => 'CICRANO JUDICIAL',
            'cpf' => '123.456.789-09',
            'trabalhadores_envolvidos' => 5,
            'inclusao_data' => '04/11/2025',
        ])
        ->and($r['dados'])->not->toHaveKeys(['ano_acao', 'uf', 'decisao_data', 'cnpj'])
        ->and($r['dados']['observacao'])->toContain('sentença proferida no processo judicial');
});
