<?php

use App\Models\User;
use App\Services\Participantes\ParticipanteListagemBuilder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;

uses(RefreshDatabase::class);

function novoParticipanteListagem(int $userId, array $attrs = []): int
{
    return DB::table('participantes')->insertGetId(array_merge([
        'cliente_id' => donoTeste($userId),
        'user_id' => $userId, 'razao_social' => 'FORNECEDOR X', 'documento' => '19131243000197',
        'uf' => 'SP', 'situacao_cadastral' => 'ATIVA', 'regime_tributario' => 'Simples Nacional',
        'created_at' => now(), 'updated_at' => now(),
    ], $attrs));
}

beforeEach(function () {
    $this->user = User::factory()->create();
    $this->builder = app(ParticipanteListagemBuilder::class);
});

it('retorna null para seleção vazia', function () {
    expect($this->builder->montar($this->user->id, []))->toBeNull();
});

// Relação fiscal, notas e volume movimentado saíram com a área fiscal (10/12/2026).
it('monta linhas com cadastral e regularidade, sem colunas fiscais', function () {
    $p = novoParticipanteListagem($this->user->id, ['razao_social' => 'ACME FORNECEDOR']);

    $out = $this->builder->montar($this->user->id, [$p]);

    expect($out['total'])->toBe(1)
        ->and($out['participantes'][0]['nome'])->toBe('ACME FORNECEDOR')
        ->and($out['participantes'][0]['regularidade'])->toBe('Não consultado')
        ->and($out['participantes'][0])->not->toHaveKeys(['relacao', 'movimentado', 'notas'])
        ->and($out)->not->toHaveKey('total_movimentado');
});

it('não vaza participante de outro usuário', function () {
    $outro = User::factory()->create();
    $alheio = novoParticipanteListagem($outro->id, ['documento' => '99888777000166']);

    expect($this->builder->montar($this->user->id, [$alheio]))->toBeNull();
});
