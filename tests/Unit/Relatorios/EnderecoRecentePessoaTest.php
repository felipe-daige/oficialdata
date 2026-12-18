<?php

use App\Services\Relatorios\EnderecoRecentePessoa;

uses(Tests\TestCase::class);

/* Consulta avulsa "Endereço mais recente" da Ficha (17/12/2026): o bloco da Quod em campos para a API, o PDF e a tela. */

function blocoQuod(array $registros = [], array $s = []): array
{
    return $s + ['status' => 'Positiva', 'nada_consta' => false, 'nome' => 'MARIA DA SILVA', 'registros' => $registros, 'total_registros' => count($registros)];
}

function endQuod(string $contato, ?string $visto = null, string $tipo = 'Endereço'): array
{
    return array_filter(['tipo' => $tipo, 'contato' => $contato, 'visto_em' => $visto]);
}

beforeEach(fn () => $this->travelTo('2026-12-17 12:00:00'));

it('escolhe pela data, não pela ordem da lista, e separa os campos', function () {
    $r = app(EnderecoRecentePessoa::class)->montar(blocoQuod([
        endQuod('RUA VELHA, 1 - CENTRO - CAMPINAS/SP - CEP 13010-000', '02/03/2024'),
        endQuod('RUA DAS FLORES, 120 - AP 31 - JARDIM PAULISTA - SAO PAULO/SP - CEP 01409-000', '12/11/2026'),
        endQuod('AV BRASIL, 900 - CENTRO - SANTOS/SP - CEP 11010-000', '20/10/2026'),
        endQuod('(11) 98888-7777', '01/02/2025', 'Telefone'),
        endQuod('(11) 3333-4444', '10/11/2026', 'Telefone'),
        endQuod('(11) 2222-1111', null, 'Telefone'),
    ]), '11144477735', 'Maria da Silva');

    expect($r['situacao'])->toBe('achou')
        ->and($r['principal'])->toMatchArray(['rua' => 'Rua das Flores, 120', 'complemento' => 'Ap 31', 'bairro' => 'Jardim Paulista', 'cidade' => 'Sao Paulo/SP', 'cep' => '01409-000', 'visto_em' => '12/11/2026'])
        // Só o que a base viu até 90 dias antes; o de 2024 conta no total.
        ->and(array_column($r['outros'], 'visto_em'))->toBe(['20/10/2026'])
        ->and($r['total'])->toBe(3)->and($r['antigo'])->toBeFalse()
        ->and(array_column($r['telefones'], 'numero'))->toBe(['(11) 3333-4444', '(11) 98888-7777', '(11) 2222-1111'])
        ->and($r['telefones'][2]['visto_em'])->toBeNull()
        ->and($r['nome_confere'])->toBeTrue()->and($r['falecido'])->toBeFalse();
});

it('data com mais de 12 meses é antiga', function () {
    $r = app(EnderecoRecentePessoa::class)->montar(blocoQuod([endQuod('RUA A, 1 - CENTRO - CAMPINAS/SP - CEP 13010-000', '16/12/2025')]), '11144477735', 'MARIA DA SILVA');

    expect($r['situacao'])->toBe('achou')->and($r['antigo'])->toBeTrue();
});

it('sem data nenhuma não elege o mais recente e lista o que há', function () {
    $r = app(EnderecoRecentePessoa::class)->montar(blocoQuod([endQuod('RUA A, 1 - CENTRO - CAMPINAS/SP - CEP 13010-000'), endQuod('RUA B, 2 - CENTRO - CAMPINAS/SP - CEP 13010-001')]), '11144477735', 'MARIA DA SILVA');

    expect($r['situacao'])->toBe('sem_data')->and($r['principal'])->toBeNull()->and($r['outros'])->toHaveCount(2);
});

it('separa cadastro sem endereço de documento sem cadastro', function () {
    $s = app(EnderecoRecentePessoa::class);

    expect($s->montar(blocoQuod([endQuod('(11) 98888-7777', '01/02/2025', 'Telefone')]), '11144477735', 'MARIA')['situacao'])->toBe('sem_endereco')
        ->and($s->montar(['status' => 'Negativa', 'nada_consta' => true, 'registros' => []], '11144477735', 'MARIA')['situacao'])->toBe('sem_cadastro')
        ->and($s->montar(['status' => 'Negativa', 'registros' => []], '11144477735', 'MARIA')['nome_confere'])->toBeNull();
});

it('nome diferente na base avisa sem levar o outro nome, e titular falecido aparece', function () {
    $r = app(EnderecoRecentePessoa::class)->montar(blocoQuod([endQuod('RUA A, 1 - CENTRO - CAMPINAS/SP - CEP 13010-000', '12/11/2026')], ['nome' => 'JOAQUIM PEREIRA LOPES', 'situacao_origem' => 'Titular falecido']), '11144477735', 'Maria da Silva');

    expect($r['nome_confere'])->toBeFalse()->and($r['falecido'])->toBeTrue()->and(json_encode($r))->not->toContain('JOAQUIM')->not->toContain('Joaquim');
});

it('empresa sem o LTDA é a mesma; sobrenome a mais é outra pessoa', function () {
    $s = app(EnderecoRecentePessoa::class);

    expect($s->montar(blocoQuod([], ['nome' => 'ACME COMERCIO LTDA ME']), '11222333000181', 'Acme Comércio')['nome_confere'])->toBeTrue()
        ->and($s->montar(blocoQuod([], ['nome' => 'JOSE DA SILVA JUNIOR']), '11144477735', 'José da Silva')['nome_confere'])->toBeFalse();
});

it('endereço que não se separa em campos sai inteiro', function () {
    $r = app(EnderecoRecentePessoa::class)->montar(blocoQuod([endQuod('SITIO BOA VISTA ZONA RURAL', '12/11/2026')]), '11144477735', 'MARIA DA SILVA');

    expect($r['principal']['rua'])->toBe('Sitio Boa Vista Zona Rural')->and($r['principal']['cidade'])->toBeNull();
});
