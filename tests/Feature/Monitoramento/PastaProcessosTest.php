<?php

use App\Models\Processo;
use App\Models\ProcessoPasta;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;

uses(RefreshDatabase::class);

/** Processo monitorado de teste (número TJSP do ParteObrigatoriaTest, só dígitos). */
function processoNaPastaDoUsuario(int $userId): Processo
{
    return Processo::create([
        'user_id' => $userId, 'numero_cnj' => '10083157920198260019', 'tribunal' => '8.26',
        'grau' => 1, 'fonte_chave' => 'tjsp_primeiro_grau', 'monitorado' => true,
    ]);
}

test('paraNome cria uma vez e reaproveita a pasta pelo nome aparado', function () {
    $user = User::factory()->create();
    $a = ProcessoPasta::paraNome($user->id, '  Carteira out/26 ', 7);
    $b = ProcessoPasta::paraNome($user->id, 'Carteira out/26', 99);

    expect($b->id)->toBe($a->id)->and($a->nome)->toBe('Carteira out/26')->and($b->criado_por)->toBe(7);
});

test('excluir a pasta não exclui o processo nem desliga o monitoramento', function () {
    $user = User::factory()->create();
    $p = processoNaPastaDoUsuario($user->id);
    $pasta = ProcessoPasta::paraNome($user->id, 'A', null);
    $pasta->processos()->attach($p->id);

    $pasta->delete();

    expect(Processo::find($p->id))->not->toBeNull()->and($p->fresh()->monitorado)->toBeTrue();
    expect(DB::table('processo_pasta_itens')->count())->toBe(0);
});

test('um processo pode estar em duas pastas', function () {
    $user = User::factory()->create();
    $p = processoNaPastaDoUsuario($user->id);
    ProcessoPasta::paraNome($user->id, 'A', null)->processos()->attach($p->id);
    ProcessoPasta::paraNome($user->id, 'B', null)->processos()->attach($p->id);

    expect($p->pastas()->pluck('nome')->sort()->values()->all())->toBe(['A', 'B']);
});

test('a colagem guarda o nome e o valor cobrado mesmo depois de excluir a pasta', function () {
    $user = User::factory()->create();
    $p = processoNaPastaDoUsuario($user->id);
    $pasta = ProcessoPasta::paraNome($user->id, 'Carteira preservada', 7);
    $pasta->processos()->attach($p->id);
    $colagem = \App\Models\ProcessoColagem::create(['user_id' => $user->id, 'pasta_id' => $pasta->id,
        'pasta_nome' => $pasta->nome, 'itens' => [], 'cobrado' => 12.34, 'confirmada_em' => now()]);

    expect($p->fresh()->pastas()->pluck('id')->all())->toBe([$pasta->id])
        ->and($colagem->fresh()->pasta->id)->toBe($pasta->id);

    $pasta->delete();
    expect($colagem->fresh()->pasta_id)->toBeNull()
        ->and($colagem->fresh()->pasta_nome)->toBe('Carteira preservada')
        ->and((float) $colagem->fresh()->cobrado)->toBe(12.34)
        ->and(DB::table('processo_pasta_itens')->count())->toBe(0)
        ->and($p->fresh()->monitorado)->toBeTrue();
});
