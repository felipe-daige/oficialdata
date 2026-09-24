<?php

use App\Models\IntegracaoStatus;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;

/**
 * `integracoes:sincronizar` (agendado a cada 5 min): fonte registrada sem linha em
 * `integracao_statuses` fica invisível ao breaker. Até 2026-09-24 a linha só nascia quando alguém
 * lembrava de rodar o seeder — `tjgo_projudi_processos` ficou cega assim.
 */
uses(RefreshDatabase::class);

it('cria a linha da fonte registrada que não tem, sem tocar no status do operador', function () {
    IntegracaoStatus::create([
        'chave' => 'cnd_federal', 'nome' => 'CND Federal', 'grupo' => IntegracaoStatus::GRUPO_CONSULTAS,
        'ordem' => 1, 'status' => IntegracaoStatus::STATUS_MANUTENCAO, 'origem' => IntegracaoStatus::ORIGEM_MANUAL,
        'mensagem' => 'fora pelo operador',
    ]);

    $this->artisan('integracoes:sincronizar')->assertSuccessful();

    expect(IntegracaoStatus::where('chave', 'tjgo_projudi_processos')->exists())->toBeTrue();
    $cnd = IntegracaoStatus::where('chave', 'cnd_federal')->first();
    expect($cnd->status)->toBe(IntegracaoStatus::STATUS_MANUTENCAO)
        ->and($cnd->origem)->toBe(IntegracaoStatus::ORIGEM_MANUAL)
        ->and($cnd->mensagem)->toBe('fora pelo operador');
});

it('passada sem mudança não regrava linha nem derruba o cache de saúde', function () {
    $this->artisan('integracoes:sincronizar')->assertSuccessful();
    Cache::put(IntegracaoStatus::CACHE_KEY_ESTADOS, ['sentinela' => true], 600);
    $antes = IntegracaoStatus::max('updated_at');

    $this->artisan('integracoes:sincronizar')->assertSuccessful();

    expect(Cache::get(IntegracaoStatus::CACHE_KEY_ESTADOS))->toBe(['sentinela' => true])
        ->and(IntegracaoStatus::max('updated_at'))->toBe($antes);
});
