<?php

use App\Models\Alerta;
use App\Models\DjenComunicacao;
use App\Models\OabMonitorada;
use App\Models\Processo;
use App\Models\User;
use App\Services\Djen\NotificadorIntimacoesOab;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

it('um alerta por PROCESSO, alta para intimação, apontando o processo', function () {
    $u = User::factory()->create();
    $oab = OabMonitorada::create(['user_id' => $u->id, 'numero' => '117177', 'uf' => 'SP']);
    $p = Processo::create(['user_id' => $u->id, 'numero_cnj' => '10007440420268260022', 'numero_formatado' => '1000744-04.2026.8.26.0022', 'tribunal' => '8.26', 'grau' => 1, 'monitorado' => false]);
    $mk = fn ($id, $tipo) => DjenComunicacao::create(['oab_monitorada_id' => $oab->id, 'processo_id' => $p->id, 'djen_id' => $id,
        'data_disponibilizacao' => '2026-09-29', 'sigla_tribunal' => 'TJSP', 'tipo' => $tipo, 'texto' => 'x', 'status' => 'P']);

    $n = app(NotificadorIntimacoesOab::class)->notificar($oab, [$mk(1, 'Intimação'), $mk(2, 'Edital')]);

    $a = Alerta::where('user_id', $u->id)->first();
    expect($n)->toBe(1)->and(Alerta::where('user_id', $u->id)->count())->toBe(1)
        ->and($a->severidade)->toBe('alta')
        ->and($a->detalhes['processo_id'])->toBe($p->id)
        ->and($a->titulo)->toContain('1000744-04.2026.8.26.0022');
});

it('lista vazia não cria nada', function () {
    $oab = OabMonitorada::create(['user_id' => User::factory()->create()->id, 'numero' => '1', 'uf' => 'SP']);
    expect(app(NotificadorIntimacoesOab::class)->notificar($oab, []))->toBe(0);
});
