<?php

use App\Models\Processo;
use App\Models\ProcessoGaveta;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;

uses(RefreshDatabase::class);

/** Processo monitorado de teste (número TJSP do ParteObrigatoriaTest, só dígitos). */
function processoParaGaveta(int $userId): Processo
{
    return Processo::create([
        'user_id' => $userId, 'numero_cnj' => '10083157920198260019', 'tribunal' => '8.26',
        'grau' => 1, 'fonte_chave' => 'tjsp_primeiro_grau', 'monitorado' => true,
    ]);
}

test('paraNome cria uma vez e reaproveita a gaveta pelo nome aparado', function () {
    $user = User::factory()->create();
    $a = ProcessoGaveta::paraNome($user->id, '  Carteira out/26 ', 7);
    $b = ProcessoGaveta::paraNome($user->id, 'Carteira out/26', 99);

    expect($b->id)->toBe($a->id)->and($a->nome)->toBe('Carteira out/26')->and($b->criado_por)->toBe(7);
});

test('excluir a gaveta não exclui o processo nem desliga o monitoramento', function () {
    $user = User::factory()->create();
    $p = processoParaGaveta($user->id);
    $gaveta = ProcessoGaveta::paraNome($user->id, 'A', null);
    $gaveta->processos()->attach($p->id);

    $gaveta->delete();

    expect(Processo::find($p->id))->not->toBeNull()->and($p->fresh()->monitorado)->toBeTrue();
    expect(DB::table('processo_gaveta_itens')->count())->toBe(0);
});

test('um processo pode estar em duas gavetas', function () {
    $user = User::factory()->create();
    $p = processoParaGaveta($user->id);
    ProcessoGaveta::paraNome($user->id, 'A', null)->processos()->attach($p->id);
    ProcessoGaveta::paraNome($user->id, 'B', null)->processos()->attach($p->id);

    expect($p->gavetas()->pluck('nome')->sort()->values()->all())->toBe(['A', 'B']);
});
