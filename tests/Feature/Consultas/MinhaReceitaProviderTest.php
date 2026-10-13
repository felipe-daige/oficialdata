<?php

use App\Services\Consultas\Providers\MinhaReceitaProvider;
use Illuminate\Support\Facades\Http;

it('faz GET por CNPJ e classifica 200 como sucesso', function () {
    Http::fake([
        'minhareceita.org/*' => Http::response(['razao_social' => 'EMPRESA X', 'uf' => 'MS'], 200),
    ]);

    $resp = (new MinhaReceitaProvider)->consultar('', ['cnpj' => '00000000000191']);

    expect($resp->status)->toBe('sucesso');
    expect($resp->httpCode)->toBe(200);
    expect($resp->raw['razao_social'])->toBe('EMPRESA X');
    Http::assertSent(fn ($req) => str_contains($req->url(), '00000000000191'));
});

it('classifica 404 como nao_encontrado', function () {
    Http::fake(['minhareceita.org/*' => Http::response(['message' => 'não encontrado'], 404)]);
    $resp = (new MinhaReceitaProvider)->consultar('', ['cnpj' => '00000000000191']);
    expect($resp->status)->toBe('nao_encontrado');
});

it('classifica 5xx como retry', function () {
    Http::fake([
        'minhareceita.org/*' => Http::response('erro', 500),
        'publica.cnpj.ws/*' => Http::response('erro', 503),
    ]);
    $resp = (new MinhaReceitaProvider)->consultar('', ['cnpj' => '00000000000191']);
    expect($resp->status)->toBe('retry');
});

function cnpjWsMasipack(): array
{
    return [
        'razao_social' => 'MASIPACK INDUSTRIA',
        'capital_social' => '51000000.00',
        'porte' => ['id' => '05', 'descricao' => 'Demais'],
        'natureza_juridica' => ['id' => '2054', 'descricao' => 'Sociedade Anônima Fechada'],
        'socios' => [[
            'cpf_cnpj_socio' => '***892128**', 'nome' => 'MAURICIO SANCHEZ MORENO', 'tipo' => 'Pessoa Física',
            'data_entrada' => '1987-10-15', 'qualificacao_socio' => ['id' => 16, 'descricao' => 'Presidente '],
        ]],
        'simples' => null,
        'estabelecimento' => [
            'cnpj' => '58071614000144', 'tipo' => 'Matriz', 'situacao_cadastral' => 'Ativa',
            'data_inicio_atividade' => '1987-10-15', 'tipo_logradouro' => 'RUA', 'logradouro' => 'M.M.D.C',
            'numero' => '40', 'bairro' => 'PAULICEIA', 'cep' => '09690000', 'ddd1' => '11', 'telefone1' => '32463666',
            'email' => 'financeiro@masipack.com.br',
            'atividade_principal' => ['id' => '2869100', 'descricao' => 'Fabricação de máquinas'],
            'atividades_secundarias' => [['id' => '2543800', 'descricao' => 'Fabricação de ferramentas']],
            'estado' => ['sigla' => 'SP'],
            'cidade' => ['nome' => 'São Bernardo do Campo', 'ibge_id' => 3548708],
        ],
    ];
}

it('com a minhareceita em 503 cai na reserva CNPJ.ws e entrega o cadastro normalizável', function () {
    Http::fake([
        'minhareceita.org/*' => Http::response('Service Unavailable', 503),
        'publica.cnpj.ws/cnpj/58071614000144' => Http::response(cnpjWsMasipack(), 200),
    ]);

    $resp = (new MinhaReceitaProvider)->consultar('', ['cnpj' => '58071614000144']);

    expect($resp->status)->toBe('sucesso');
    expect($resp->raw['_origem_cadastro'])->toBe('cnpj.ws');

    $dados = (new \App\Services\Consultas\Fontes\CadastroFonte)->normalizar($resp->raw, 'sucesso');
    expect($dados['razao_social'])->toBe('MASIPACK INDUSTRIA');
    expect($dados['situacao_cadastral'])->toBe('ATIVA');
    expect($dados['situacao_cadastral_codigo'])->toBe(2);
    expect($dados['endereco']['uf'])->toBe('SP');
    expect($dados['endereco']['municipio'])->toBe('SAO BERNARDO DO CAMPO');
    expect($dados['cnaes'][0]['codigo'])->toBe(2869100);
    expect($dados['qsa'][0]['tipo'])->toBe('PF');
    expect($dados['matriz_filial'])->toBe('matriz');
    expect($dados['telefone_1'])->toBe('1132463666');
});

it('sem conexão com a minhareceita também usa a reserva', function () {
    Http::fake([
        'minhareceita.org/*' => fn () => throw new \Illuminate\Http\Client\ConnectionException('timeout'),
        'publica.cnpj.ws/*' => Http::response(cnpjWsMasipack(), 200),
    ]);

    expect((new MinhaReceitaProvider)->consultar('', ['cnpj' => '58071614000144'])->status)->toBe('sucesso');
});

it('reserva desligada por chamada não toca a CNPJ.ws', function () {
    Http::fake([
        'minhareceita.org/*' => Http::response('erro', 503),
        'publica.cnpj.ws/*' => Http::response(cnpjWsMasipack(), 200),
    ]);

    $resp = (new MinhaReceitaProvider)->consultar('', ['cnpj' => '58071614000144', 'reserva' => false]);

    expect($resp->status)->toBe('retry');
    Http::assertNotSent(fn ($req) => str_contains($req->url(), 'cnpj.ws'));
});

it('reserva com cota estourada (429) mantém o retry original', function () {
    Http::fake([
        'minhareceita.org/*' => Http::response('erro', 503),
        'publica.cnpj.ws/*' => Http::response(['detalhes' => 'limite'], 429),
    ]);

    expect((new MinhaReceitaProvider)->consultar('', ['cnpj' => '58071614000144'])->status)->toBe('retry');
});

it('404 da minhareceita não aciona a reserva', function () {
    Http::fake([
        'minhareceita.org/*' => Http::response(['message' => 'não encontrado'], 404),
        'publica.cnpj.ws/*' => Http::response(cnpjWsMasipack(), 200),
    ]);

    expect((new MinhaReceitaProvider)->consultar('', ['cnpj' => '58071614000144'])->status)->toBe('nao_encontrado');
    Http::assertNotSent(fn ($req) => str_contains($req->url(), 'cnpj.ws'));
});
