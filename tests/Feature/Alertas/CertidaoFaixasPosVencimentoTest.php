<?php

use App\Models\Alerta;
use App\Models\Certidao;
use App\Models\User;
use App\Services\AlertaCentralService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;

uses(Illuminate\Foundation\Testing\RefreshDatabase::class);

/**
 * Lembretes DEPOIS do vencimento e a escada por usuário (`/app/perfil/configuracoes`).
 *
 * Antes disto a certidão vencia, saía UM aviso e o assunto morria: a faixa era a string fixa
 * `vencida`, então o hash não mudava mais, o upsert atualizava a linha no lugar e `notificado_em`
 * seguia preenchido. Quem não re-emitiu no dia nunca mais era cobrado — e certidão vencida só
 * atrapalha depois, quando alguém pede o documento.
 */
function certidaoComPrazo(User $user, int $pid, int $diasParaVencer, string $tipo = 'certidao_stj'): Certidao
{
    return Certidao::create([
        'user_id' => $user->id, 'participante_id' => $pid, 'alvo_tipo' => 'participante',
        'alvo_documento' => '19131243000197', 'tipo' => $tipo, 'status' => 'Negativa',
        'orgao' => 'Superior Tribunal de Justiça (STJ)',
        'emitida_em' => now()->subDays(80),
        'valida_ate' => now()->addDays($diasParaVencer)->startOfDay(),
        'validade_origem' => 'resposta',
    ]);
}

function alvoDe(User $user): int
{
    return DB::table('participantes')->insertGetId([
        'cliente_id' => donoTeste($user->id),
        'user_id' => $user->id, 'documento' => '19131243000197', 'razao_social' => 'ALVO SA',
        'uf' => 'SP', 'created_at' => now(), 'updated_at' => now(),
    ]);
}

it('cada faixa pos-vencimento gera alerta NOVO e resolve a anterior', function () {
    Notification::fake();
    $user = User::factory()->create();
    $pid = alvoDe($user);
    $cert = certidaoComPrazo($user, $pid, -1);   // venceu ontem → faixa pos1

    app(AlertaCentralService::class)->recalcular($user->id);

    $primeiro = Alerta::where('user_id', $user->id)->where('tipo', 'certidao_vencendo')->where('status', 'ativo')->sole();
    expect($primeiro->titulo)->toContain('venceu ontem');

    // Passaram 7 dias sem re-emitir: cruza para a faixa pos7 → hash novo → e-mail novo.
    $cert->update(['valida_ate' => now()->subDays(7)->startOfDay()]);
    app(AlertaCentralService::class)->recalcular($user->id);

    $ativos = Alerta::where('user_id', $user->id)->where('tipo', 'certidao_vencendo')->where('status', 'ativo')->get();
    expect($ativos)->toHaveCount(1)
        ->and($ativos->first()->id)->not->toBe($primeiro->id)
        ->and($ativos->first()->titulo)->toContain('venceu há 7 dias')
        ->and($primeiro->fresh()->status)->toBe('resolvido');
});

it('vencida ha 3 dias fica na faixa pos1 — nao vira um e-mail por dia', function () {
    Notification::fake();
    $user = User::factory()->create();
    $pid = alvoDe($user);
    $cert = certidaoComPrazo($user, $pid, -1);

    app(AlertaCentralService::class)->recalcular($user->id);
    $primeiro = Alerta::where('user_id', $user->id)->where('tipo', 'certidao_vencendo')->sole();

    // +2 dias: ainda dentro da faixa pos1 (a próxima só abre aos 7).
    $cert->update(['valida_ate' => now()->subDays(3)->startOfDay()]);
    app(AlertaCentralService::class)->recalcular($user->id);

    $ativos = Alerta::where('user_id', $user->id)->where('tipo', 'certidao_vencendo')->where('status', 'ativo')->get();
    expect($ativos)->toHaveCount(1)
        ->and($ativos->first()->id)->toBe($primeiro->id);   // MESMA linha: nenhum e-mail novo
});

it('escada "nao lembrar depois" silencia assim que vence, mas mantem o aviso do dia', function () {
    Notification::fake();
    $user = User::factory()->create(['alertas_certidao_pos_vencimento' => '']);
    $pid = alvoDe($user);
    $cert = certidaoComPrazo($user, $pid, 0);   // vence HOJE → ainda é faixa de "antes"

    app(AlertaCentralService::class)->recalcular($user->id);
    expect(Alerta::where('user_id', $user->id)->where('tipo', 'certidao_vencendo')->where('status', 'ativo')->count())->toBe(1);

    $cert->update(['valida_ate' => now()->subDay()->startOfDay()]);
    app(AlertaCentralService::class)->recalcular($user->id);

    expect(Alerta::where('user_id', $user->id)->where('tipo', 'certidao_vencendo')->where('status', 'ativo')->count())->toBe(0);
});

it('a antecedencia do usuario manda: escada "so no dia" nao alerta faltando 10 dias', function () {
    Notification::fake();
    $user = User::factory()->create(['alertas_certidao_antecedencia' => '1']);
    $pid = alvoDe($user);
    $cert = certidaoComPrazo($user, $pid, 10);

    app(AlertaCentralService::class)->recalcular($user->id);
    expect(Alerta::where('user_id', $user->id)->where('tipo', 'certidao_vencendo')->count())->toBe(0);

    $cert->update(['valida_ate' => now()->startOfDay()]);
    app(AlertaCentralService::class)->recalcular($user->id);
    expect(Alerta::where('user_id', $user->id)->where('tipo', 'certidao_vencendo')->where('status', 'ativo')->count())->toBe(1);
});

it('coluna NULL usa o default do produto (o config continua sendo a alavanca)', function () {
    Notification::fake();
    config()->set('certidoes.alerta_faixas', [30, 15, 7, 1]);
    $user = User::factory()->create();
    expect($user->alertas_certidao_antecedencia)->toBeNull()
        ->and($user->faixasCertidaoAntes())->toBe([30, 15, 7, 1]);

    $pid = alvoDe($user);
    certidaoComPrazo($user, $pid, 20);   // fora de 15, dentro de 30

    app(AlertaCentralService::class)->recalcular($user->id);
    expect(Alerta::where('user_id', $user->id)->where('tipo', 'certidao_vencendo')->count())->toBe(1);
});

it('escada fora do catalogo degrada para o default, nunca para silencio', function () {
    $user = User::factory()->create([
        'alertas_certidao_antecedencia' => '999,abc',
        'alertas_certidao_pos_vencimento' => 'lixo',
    ]);

    expect($user->faixasCertidaoAntes())->toBe([15, 7, 1])
        ->and($user->faixasCertidaoPosVencimento())->toBe([1, 7, 15]);
});

it('as faixas fiscais (participante_scores) seguem a MESMA preferencia', function () {
    Notification::fake();
    $user = User::factory()->create(['alertas_certidao_antecedencia' => '1']);
    $pid = alvoDe($user);

    \App\Models\ParticipanteScore::create([
        'user_id' => $user->id,
        'participante_id' => $pid,
        'score_fgts' => 0,
        'dados_consultados' => ['crf_fgts' => ['status' => 'REGULAR', 'data_validade' => now()->addDays(10)->format('d/m/Y')]],
    ]);

    // Escada "só no dia": faltando 10 dias não há aviso — nem pelo detector fiscal.
    app(AlertaCentralService::class)->recalcular($user->id);
    expect(Alerta::where('user_id', $user->id)->where('tipo', 'certidao_vencendo')->count())->toBe(0);
});
