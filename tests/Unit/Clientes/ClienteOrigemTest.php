<?php

use App\Models\Cliente;
use App\Models\User;
use App\Support\ClienteOrigem;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

// As importações SPED/XML saíram com a área fiscal (10/12/2026): a origem continua rotulada,
// mas sem link, porque o resultado da importação não existe mais.
it('rotula a origem SPED e XML sem link e mantém cadastro manual', function () {
    $user = User::factory()->create();
    $novo = fn (string $doc, ?string $origem) => Cliente::create([
        'user_id' => $user->id, 'documento' => $doc, 'tipo_pessoa' => 'PJ',
        'razao_social' => 'Cliente '.$doc, 'origem_tipo' => $origem,
    ]);

    expect(ClienteOrigem::dados($novo('12345678000195', 'SPED_EFD_FISCAL')))->toMatchArray(['label' => 'EFD', 'url' => null])
        ->and(ClienteOrigem::dados($novo('12345678000196', 'NFE')))->toMatchArray(['label' => 'XML NF-e', 'url' => null])
        ->and(ClienteOrigem::dados($novo('12345678000197', 'MANUAL')))->toMatchArray(['label' => 'Manual', 'url' => null]);
});

it('a empresa própria é identificada pela flag, não por uma string que ninguém grava', function () {
    $user = User::factory()->create();

    // `EnsureEmpresaPropriaExists` cria a empresa própria setando apenas `is_empresa_propria`;
    // nunca escreve `origem_tipo = 'PROPRIO'`. Ver docs/plataforma/identidade/README.md §F5.
    $empresa = Cliente::create([
        'user_id' => $user->id,
        'tipo_pessoa' => 'PJ',
        'documento' => '63112970000107',
        'razao_social' => 'Minha empresa',
        'is_empresa_propria' => true,
        'origem_tipo' => 'SPED_EFD_FISCAL',
    ]);

    expect(ClienteOrigem::dados($empresa))->toMatchArray([
        'label' => 'Empresa própria',
        'arquivo' => null,
        'url' => null,
    ]);
});
