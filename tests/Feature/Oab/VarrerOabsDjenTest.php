<?php

use App\Models\Alerta;
use App\Models\OabMonitorada;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;

uses(RefreshDatabase::class);

it('varre só OAB com histórico carregado e alerta a intimação nova', function () {
    config()->set('djen.pausa_ms', 0);
    Http::fake(['comunicaapi.pje.jus.br/*' => Http::response(['count' => 1, 'items' => [[
        'id' => 77, 'data_disponibilizacao' => '2026-09-29', 'siglaTribunal' => 'TJSP', 'tipoComunicacao' => 'Intimação',
        'nomeOrgao' => 'Vara', 'texto' => 'Intimação', 'numero_processo' => '10007440420268260022',
        'numeroprocessocommascara' => '1000744-04.2026.8.26.0022', 'status' => 'P', 'destinatarioadvogados' => [],
    ]]])]);
    $pronta = OabMonitorada::create(['user_id' => User::factory()->create()->id, 'numero' => '117177', 'uf' => 'SP', 'backfill_concluido_em' => now()]);
    OabMonitorada::create(['user_id' => User::factory()->create()->id, 'numero' => '1', 'uf' => 'SP']);

    $this->artisan('oab:varrer-djen')->assertSuccessful();

    expect(Alerta::where('user_id', $pronta->user_id)->where('tipo', 'oab_intimacao')->count())->toBe(1);
    Http::assertSentCount(1);
});
