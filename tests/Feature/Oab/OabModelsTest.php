<?php

// tests/Feature/Oab/OabModelsTest.php
use App\Models\DjenComunicacao;
use App\Models\OabMonitorada;
use App\Models\Processo;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

it('liga OAB, processo e comunicação', function () {
    $u = User::factory()->create();
    $oab = OabMonitorada::create(['user_id' => $u->id, 'numero' => '117177', 'uf' => 'SP', 'estados' => ['SP']]);
    $p = Processo::create(['user_id' => $u->id, 'numero_cnj' => '10007440420268260022', 'numero_formatado' => '1000744-04.2026.8.26.0022', 'tribunal' => '8.26', 'grau' => 1, 'monitorado' => false]);
    $oab->processos()->attach($p->id, ['origem' => 'djen', 'primeira_vez_em' => now()]);
    DjenComunicacao::create(['oab_monitorada_id' => $oab->id, 'processo_id' => $p->id, 'djen_id' => 999, 'data_disponibilizacao' => '2026-09-29', 'sigla_tribunal' => 'TJSP', 'tipo' => 'Intimação', 'texto' => 'x', 'status' => 'P']);

    expect($oab->fresh()->processos)->toHaveCount(1)
        ->and($oab->processos->first()->pivot->origem)->toBe('djen')
        ->and($oab->oab()->paraDjen())->toBe('SP117177')
        ->and($oab->estados)->toBe(['SP'])
        ->and(DjenComunicacao::first()->processo->id)->toBe($p->id);
});

it('não aceita a mesma OAB duas vezes na conta', function () {
    $u = User::factory()->create();
    OabMonitorada::create(['user_id' => $u->id, 'numero' => '117177', 'uf' => 'SP']);
    OabMonitorada::create(['user_id' => $u->id, 'numero' => '117177', 'uf' => 'SP']);
})->throws(\Illuminate\Database\QueryException::class);
