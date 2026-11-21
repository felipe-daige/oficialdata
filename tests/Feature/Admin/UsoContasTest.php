<?php

use App\Models\User;
use App\Services\Accounts\AccountService;
use App\Services\Admin\UsoContas;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;

uses(RefreshDatabase::class);

it('separa origens e tipos de monitoramento sem somar quadros ao total e inclui a equipe', function () {
    $owner = User::factory()->create();
    $other = User::factory()->create();
    $member = User::factory()->create();
    $account = app(AccountService::class)->ensureForOwner($owner)->account;
    $account->members()->create(['user_id' => $member->id, 'papel' => 'operador']);
    foreach (['api', 'investigacao', 'consultas', null, 'origem_futura'] as $origem) {
        DB::table('consulta_lotes')->insert(['user_id' => $owner->id, 'origem' => $origem, 'status' => 'erro', 'total_participantes' => 1, 'created_at' => now()]);
    }
    foreach ([[$owner->id, 'oab', 'sem_novidade', now()], [$member->id, 'processo', 'novidade', now()],
        [$member->id, 'parte', 'sem_novidade', now()], [$owner->id, 'oab', 'nao_executada', now()],
        [$other->id, 'oab', 'sem_novidade', now()], [$owner->id, 'oab', 'sem_novidade', now()->subDays(31)]] as [$user, $tipo, $desfecho, $em]) {
        DB::table('monitoramento_execucoes')->insert(['user_id' => $user, 'tipo' => $tipo, 'alvo_id' => 1, 'alvo_rotulo' => 'Teste', 'desfecho' => $desfecho, 'created_at' => $em]);
    }
    DB::table('investigacoes')->insert(['user_id' => $member->id, 'nome' => 'Quadro da equipe', 'alvo_documento' => '12345678901', 'created_at' => now()]);
    $uso = app(UsoContas::class)->porTitulares([$owner->id])[$owner->id];
    expect($uso['total'])->toBe(8)
        ->and($uso['consultas']['API'])->toBe(1)
        ->and($uso['consultas']['Investigação'])->toBe(1)
        ->and($uso['consultas']['Origem não registrada'])->toBe(1)
        ->and($uso['consultas']['origem_futura'])->toBe(1)
        ->and($uso['verificacoes'])->toBe(['Varreduras de OAB' => 1, 'Verificações de processos' => 1, 'Vigilância de partes' => 1])
        ->and($uso['criados']['Investigações criadas'])->toBe(1)
        ->and(app(UsoContas::class)->porTitulares([]))->toBe([]);
});
