<?php

use App\Models\Cliente;
use App\Models\EfdImportacao;
use App\Models\User;
use App\Models\XmlImportacao;
use App\Support\ClienteOrigem;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

it('aponta para o resultado da primeira importação EFD vinculada ao cliente', function () {
    $user = User::factory()->create();
    $cliente = Cliente::create([
        'user_id' => $user->id,
        'documento' => '12345678000195',
        'tipo_pessoa' => 'PJ',
        'razao_social' => 'Cliente EFD',
    ]);
    $importacao = EfdImportacao::create([
        'user_id' => $user->id,
        'cliente_id' => $cliente->id,
        'tipo_efd' => 'EFD ICMS/IPI',
        'filename' => 'sped-fiscal.txt',
    ]);

    expect(ClienteOrigem::dados($cliente))->toMatchArray([
        'label' => 'EFD ICMS/IPI',
        'arquivo' => 'sped-fiscal.txt',
        'url' => "/app/importacao/efd/{$importacao->id}",
    ]);
});

it('aponta para o resultado XML e mantém cadastro manual sem link', function () {
    $user = User::factory()->create();
    $clienteXml = Cliente::create([
        'user_id' => $user->id,
        'documento' => '12345678000196',
        'tipo_pessoa' => 'PJ',
        'razao_social' => 'Cliente XML',
        'origem_tipo' => 'NFE',
    ]);
    $importacao = XmlImportacao::create([
        'user_id' => $user->id,
        'cliente_id' => $clienteXml->id,
        'tipo_documento' => 'NFE',
        'filename' => 'lote-nfe.zip',
    ]);
    $manual = Cliente::create([
        'user_id' => $user->id,
        'documento' => '12345678000197',
        'tipo_pessoa' => 'PJ',
        'razao_social' => 'Cliente Manual',
        'origem_tipo' => 'MANUAL',
    ]);

    expect(ClienteOrigem::dados($clienteXml))->toMatchArray([
        'label' => 'XML NF-e',
        'arquivo' => 'lote-nfe.zip',
        'url' => "/app/importacao/xml/{$importacao->id}",
    ])->and(ClienteOrigem::dados($manual))->toMatchArray([
        'label' => 'Manual',
        'url' => null,
    ]);
});

it('a empresa própria é identificada pela flag, não por uma string que ninguém grava', function () {
    $user = User::factory()->create();

    // `EnsureEmpresaPropriaExists` cria a empresa própria setando apenas `is_empresa_propria`;
    // nunca escreve `origem_tipo = 'PROPRIO'`. A única entidade cujo dono é conhecido por
    // definição aparecia como origem indefinida — ver docs/plataforma/identidade/README.md §F5.
    $empresa = Cliente::create([
        'user_id' => $user->id,
        'tipo_pessoa' => 'PJ',
        'documento' => '63112970000107',
        'razao_social' => 'Minha empresa',
        'is_empresa_propria' => true,
    ]);

    expect(ClienteOrigem::dados($empresa))->toMatchArray([
        'label' => 'Empresa própria',
        'arquivo' => null,
        'url' => null,
    ]);
});

it('a flag vence a importação vinculada — a empresa própria escritura, e continua sendo própria', function () {
    $user = User::factory()->create();

    $empresa = Cliente::create([
        'user_id' => $user->id,
        'tipo_pessoa' => 'PJ',
        'documento' => '63112970000107',
        'razao_social' => 'Minha empresa',
        'is_empresa_propria' => true,
    ]);

    // O caso comum: é a própria empresa que tem SPED importado. A origem do CADASTRO continua
    // sendo "própria" — a importação não a transformou em cliente da carteira.
    EfdImportacao::create([
        'user_id' => $user->id,
        'cliente_id' => $empresa->id,
        'tipo_efd' => 'EFD ICMS/IPI',
        'filename' => 'sped.txt',
        'status' => 'concluido',
        'iniciado_em' => now(),
    ]);

    expect(ClienteOrigem::dados($empresa)['label'])->toBe('Empresa própria');
});
