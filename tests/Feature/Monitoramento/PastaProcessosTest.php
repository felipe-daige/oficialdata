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

test('migração interrompe sem alterar dados se as duas estruturas coexistirem', function () {
    $user = User::factory()->create();
    $pasta = ProcessoPasta::paraNome($user->id, 'Preservada', null);
    \Illuminate\Support\Facades\Schema::create('processo_gavetas', fn ($t) => $t->id());
    $migration = require database_path('migrations/2026_07_31_000003_create_processos_tables.php');
    expect(fn () => $migration->migrarNomesPastasProcessos())->toThrow(RuntimeException::class);
    expect($pasta->fresh()->nome)->toBe('Preservada')
        ->and(\Illuminate\Support\Facades\Schema::hasTable('processo_gavetas'))->toBeTrue();
});

test('migração de nomes preserva pastas itens colagens e chaves estrangeiras e pode repetir', function () {
    $user = User::factory()->create();
    $p = processoNaPastaDoUsuario($user->id);
    $pasta = ProcessoPasta::paraNome($user->id, 'Carteira preservada', 7);
    $pasta->processos()->attach($p->id);
    $colagem = \App\Models\ProcessoColagem::create(['user_id' => $user->id, 'pasta_id' => $pasta->id,
        'pasta_nome' => $pasta->nome, 'itens' => [], 'cobrado' => 12.34, 'confirmada_em' => now()]);
    $schema = \Illuminate\Support\Facades\Schema::getFacadeRoot();
    $schema->rename('processo_pastas', 'processo_gavetas');
    $schema->rename('processo_pasta_itens', 'processo_gaveta_itens');
    $schema->table('processo_gaveta_itens', fn ($t) => $t->renameColumn('pasta_id', 'gaveta_id'));
    $schema->table('processo_colagens', function ($t) {
        $t->renameColumn('pasta_id', 'gaveta_id');
        $t->renameColumn('pasta_nome', 'gaveta_nome');
    });
    $antes = DB::table('processo_gavetas')->first();
    $migration = require database_path('migrations/2026_07_31_000003_create_processos_tables.php');
    $migration->migrarNomesPastasProcessos();
    $migration->migrarNomesPastasProcessos();
    expect((array) DB::table('processo_pastas')->first())->toBe((array) $antes)
        ->and($p->fresh()->pastas()->pluck('id')->all())->toBe([$pasta->id])
        ->and($colagem->fresh()->pasta->id)->toBe($pasta->id)
        ->and((float) $colagem->fresh()->cobrado)->toBe(12.34)
        ->and($schema->hasTable('processo_gavetas'))->toBeFalse();
    $pasta->delete();
    expect($colagem->fresh()->pasta_id)->toBeNull()
        ->and($colagem->fresh()->pasta_nome)->toBe('Carteira preservada')
        ->and(DB::table('processo_pasta_itens')->count())->toBe(0)
        ->and($p->fresh()->monitorado)->toBeTrue();
});
