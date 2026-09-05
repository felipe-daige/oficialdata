<?php

use App\BI\Queries\FluxoMensalQuery;
use App\Models\User;

// Isolação: cria User/registros no beforeEach; sem trait, o estado vazava para outros testes
// na suíte completa (Pest.php não aplica RefreshDatabase global em Unit/*).
uses(\Illuminate\Foundation\Testing\RefreshDatabase::class);

beforeEach(function () {
    $this->user = User::factory()->create();
});

afterEach(function () {
    $this->user->forceDelete();
});

it('retorna sempre 12 meses', function () {
    $filtros = [
        'user_id' => $this->user->id,
        'data_inicio_iso' => now()->subMonths(11)->startOfMonth()->format('Y-m-d'),
        'data_fim_iso' => now()->endOfMonth()->format('Y-m-d'),
    ];

    $resultado = (new FluxoMensalQuery($filtros))->execute();

    expect($resultado)->toHaveCount(12);
})->skip('App\\BI\\Queries não implementado — backlog');

it('cada mês tem as chaves mes, label, entradas, saidas, saldo', function () {
    $filtros = [
        'user_id' => $this->user->id,
        'data_inicio_iso' => now()->subMonths(11)->startOfMonth()->format('Y-m-d'),
        'data_fim_iso' => now()->endOfMonth()->format('Y-m-d'),
    ];

    $resultado = (new FluxoMensalQuery($filtros))->execute();

    expect($resultado[0])->toHaveKeys(['mes', 'label', 'entradas', 'saidas', 'saldo']);
})->skip('App\\BI\\Queries não implementado — backlog');

it('meses sem dados retornam zeros', function () {
    $filtros = [
        'user_id' => $this->user->id,
        'data_inicio_iso' => now()->subMonths(11)->startOfMonth()->format('Y-m-d'),
        'data_fim_iso' => now()->endOfMonth()->format('Y-m-d'),
    ];

    $resultado = (new FluxoMensalQuery($filtros))->execute();

    foreach ($resultado as $mes) {
        expect((float) $mes['entradas'])->toBe(0.0);
        expect((float) $mes['saidas'])->toBe(0.0);
    }
})->skip('App\\BI\\Queries não implementado — backlog');

it('meses são ordenados do mais antigo ao mais recente', function () {
    $filtros = [
        'user_id' => $this->user->id,
        'data_inicio_iso' => now()->subMonths(11)->startOfMonth()->format('Y-m-d'),
        'data_fim_iso' => now()->endOfMonth()->format('Y-m-d'),
    ];

    $resultado = (new FluxoMensalQuery($filtros))->execute();

    $meses = array_column($resultado, 'mes');
    $sorted = $meses;
    sort($sorted);
    expect($meses)->toBe($sorted);
})->skip('App\\BI\\Queries não implementado — backlog');
