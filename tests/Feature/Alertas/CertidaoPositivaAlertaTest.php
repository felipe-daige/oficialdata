<?php

use App\Models\Alerta;
use App\Models\ParticipanteScore;
use App\Models\User;
use App\Services\AlertaCentralService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;

uses(RefreshDatabase::class);

/**
 * Alerta `certidao_positiva`: dispara quando um fornecedor/cliente tem certidão de
 * regularidade POSITIVA (subscore de certidão > 0 em participante_scores). Complementa
 * `fornecedor_irregular`, que só olha situação cadastral e ignora certidões.
 */
beforeEach(function () {
    $this->user = User::factory()->create();
    $this->cliente = DB::table('clientes')->insertGetId([
        'user_id' => $this->user->id, 'razao_social' => 'MINHA EMPRESA', 'documento' => '00000000000100',
        'is_empresa_propria' => true, 'created_at' => now(), 'updated_at' => now(),
    ]);
    $this->svc = app(AlertaCentralService::class);

    $this->mkParticipante = fn (string $razao, string $doc) => DB::table('participantes')->insertGetId([
        'user_id' => $this->user->id, 'cliente_id' => $this->cliente, 'razao_social' => $razao, 'documento' => $doc,
        'origem_tipo' => 'MANUAL', 'created_at' => now(), 'updated_at' => now(),
    ]);
});

it('cria alerta certidao_positiva com severidade alta para CND Estadual positiva', function () {
    $pid = ($this->mkParticipante)('BRENCO ENERGIA', '08070566001769');
    ParticipanteScore::create([
        'user_id' => $this->user->id,
        'participante_id' => $pid,
        'score_cadastral' => 0,
        'score_cnd_federal' => 0,
        'score_cnd_estadual' => 70,
        'score_fgts' => 0,
        'score_trabalhista' => 0,
        'score_total' => 15,
        'classificacao' => 'alto',
        'dados_consultados' => ['cnd_estadual' => ['status' => 'Positiva']],
    ]);

    $this->svc->recalcular($this->user->id);

    $alerta = Alerta::where('user_id', $this->user->id)->where('tipo', 'certidao_positiva')->first();

    expect($alerta)->not->toBeNull()
        ->and($alerta->severidade)->toBe('alta')
        ->and($alerta->participante_id)->toBe($pid)
        // cliente_id = cliente do participante → aparece no filtro de alertas por cliente
        // (score de participante não guarda cliente_id; sem isto o filtro excluía o alerta).
        ->and($alerta->cliente_id)->toBe($this->cliente)
        ->and($alerta->categoria)->toBe('compliance')
        ->and($alerta->descricao)->toContain('CND Estadual');
});

it('severidade = maior gravidade quando há certidões de níveis diferentes (federal alta > fgts média)', function () {
    $pid = ($this->mkParticipante)('FORNECEDOR MISTO', '11111111000111');
    ParticipanteScore::create([
        'user_id' => $this->user->id,
        'participante_id' => $pid,
        'score_cnd_federal' => 70,   // irregular → alta
        'score_cnd_estadual' => 0,
        'score_fgts' => 50,          // irregular → média
        'score_trabalhista' => 0,
        'classificacao' => 'alto',
        'dados_consultados' => ['cnd_federal' => ['status' => 'Positiva'], 'crf_fgts' => ['status' => 'IRREGULAR']],
    ]);

    $this->svc->recalcular($this->user->id);

    $alerta = Alerta::where('user_id', $this->user->id)->where('tipo', 'certidao_positiva')->first();

    expect($alerta->severidade)->toBe('alta')
        ->and($alerta->total_afetados)->toBe(2)
        ->and($alerta->descricao)->toContain('CND Federal')
        ->and($alerta->descricao)->toContain('FGTS/CRF');
});

it('não cria alerta quando todas as certidões são regulares', function () {
    $pid = ($this->mkParticipante)('FORNECEDOR OK', '22222222000122');
    ParticipanteScore::create([
        'user_id' => $this->user->id,
        'participante_id' => $pid,
        'score_cnd_federal' => 0,
        'score_cnd_estadual' => 0,
        'score_fgts' => 0,
        'score_trabalhista' => 0,
        'classificacao' => 'baixo',
        'dados_consultados' => ['cnd_estadual' => ['status' => 'Negativa']],
    ]);

    $this->svc->recalcular($this->user->id);

    expect(Alerta::where('user_id', $this->user->id)->where('tipo', 'certidao_positiva')->count())->toBe(0);
});

it('Resolvido REATIVA quando o problema ainda persiste no recalcular', function () {
    $pid = ($this->mkParticipante)('AINDA DEVE', '55555555000155');
    ParticipanteScore::create([
        'user_id' => $this->user->id, 'participante_id' => $pid,
        'score_cnd_estadual' => 70, 'classificacao' => 'alto',
        'dados_consultados' => ['cnd_estadual' => ['status' => 'Positiva']],
    ]);

    $this->svc->recalcular($this->user->id);
    $alerta = Alerta::where('tipo', 'certidao_positiva')->where('participante_id', $pid)->first();

    // Usuário marca resolvido SEM resolver de fato (certidão segue positiva).
    $alerta->update(['status' => 'resolvido', 'resolvido_em' => now()]);

    $this->svc->recalcular($this->user->id);

    // Problema persiste nos dados → reativa (não deixa esconder problema real).
    expect($alerta->fresh()->status)->toBe('ativo');
});

it('Ignorado permanece silenciado mesmo com o problema persistindo', function () {
    $pid = ($this->mkParticipante)('DISPENSADO', '66666666000166');
    ParticipanteScore::create([
        'user_id' => $this->user->id, 'participante_id' => $pid,
        'score_cnd_estadual' => 70, 'classificacao' => 'alto',
        'dados_consultados' => ['cnd_estadual' => ['status' => 'Positiva']],
    ]);

    $this->svc->recalcular($this->user->id);
    $alerta = Alerta::where('tipo', 'certidao_positiva')->where('participante_id', $pid)->first();

    $alerta->update(['status' => 'ignorado']);
    $this->svc->recalcular($this->user->id);

    // Ignorar = dispensa deliberada e permanente.
    expect($alerta->fresh()->status)->toBe('ignorado');
});

it('resolve o alerta quando a certidão deixa de ser positiva numa reconsulta', function () {
    $pid = ($this->mkParticipante)('FORNECEDOR REGULARIZOU', '33333333000133');
    $score = ParticipanteScore::create([
        'user_id' => $this->user->id,
        'participante_id' => $pid,
        'score_cnd_estadual' => 70,
        'classificacao' => 'alto',
        'dados_consultados' => ['cnd_estadual' => ['status' => 'Positiva']],
    ]);

    $this->svc->recalcular($this->user->id);
    expect(Alerta::where('tipo', 'certidao_positiva')->where('status', 'ativo')->count())->toBe(1);

    // Regularizou: subscore volta a 0 → detector não acha → auto-resolve.
    $score->update(['score_cnd_estadual' => 0, 'classificacao' => 'baixo']);
    $this->svc->recalcular($this->user->id);

    $alerta = Alerta::where('tipo', 'certidao_positiva')->first();
    expect($alerta->status)->toBe('resolvido');
});
