<?php

use App\Models\User;
use App\Services\Clientes\ClienteListagemBuilder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;

uses(RefreshDatabase::class);

function novoClienteListagem(int $userId, array $attrs = []): int
{
    return DB::table('clientes')->insertGetId(array_merge([
        'user_id' => $userId, 'razao_social' => 'CLIENTE X', 'nome' => 'Cliente X',
        'documento' => '11222333000181', 'tipo_pessoa' => 'PJ', 'uf' => 'SP',
        'situacao_cadastral' => 'ATIVA', 'regime_tributario' => 'Simples Nacional',
        'is_empresa_propria' => false, 'ativo' => true,
        'created_at' => now(), 'updated_at' => now(),
    ], $attrs));
}

beforeEach(function () {
    $this->user = User::factory()->create();
    $this->builder = app(ClienteListagemBuilder::class);
});

it('retorna null para seleção vazia', function () {
    expect($this->builder->montar($this->user->id, []))->toBeNull();
});

// O volume movimentado em notas saiu com a área fiscal (10/12/2026).
it('monta linhas com cadastral e regularidade, sem volume fiscal', function () {
    $c = novoClienteListagem($this->user->id, ['razao_social' => 'ACME LTDA', 'documento' => '11222333000181']);

    $out = $this->builder->montar($this->user->id, [$c]);

    expect($out['total'])->toBe(1)
        ->and($out['clientes'][0]['nome'])->toBe('ACME LTDA')
        ->and($out['clientes'][0]['regularidade'])->toBe('Não consultado')
        ->and($out['clientes'][0]['ultima_consulta'])->toBeNull()
        ->and($out['clientes'][0])->not->toHaveKey('movimentado')
        ->and($out)->not->toHaveKey('total_movimentado');
});

it('não vaza cliente de outro usuário', function () {
    $outro = User::factory()->create();
    $alheio = novoClienteListagem($outro->id, ['documento' => '99888777000166']);

    expect($this->builder->montar($this->user->id, [$alheio]))->toBeNull();
});
