<?php

use App\Models\Participante;
use App\Models\ParticipanteScore;
use App\Models\User;
use App\Notifications\AlertaDigestNotification;
use App\Notifications\AlertaImediatoNotification;
use App\Services\AlertaCentralService;
use Illuminate\Support\Facades\Notification;

uses(Illuminate\Foundation\Testing\RefreshDatabase::class);

beforeEach(function () {
    Notification::fake();
    $this->service = app(AlertaCentralService::class);
});

/**
 * Participante com CND Estadual positiva: gera exatamente um alerta `certidao_positiva` (alta).
 * Até 10/12/2026 o cenário usava participante irregular com nota EFD; a área fiscal saiu.
 */
function participanteComCertidaoPositiva(User $user, string $doc, string $razao): Participante
{
    $p = Participante::create([
        'cliente_id' => donoTeste($user->id),
        'user_id' => $user->id,
        'documento' => $doc,
        'razao_social' => $razao,
        'situacao_cadastral' => 'ATIVA',
    ]);

    ParticipanteScore::create([
        'user_id' => $user->id, 'participante_id' => $p->id,
        'score_cadastral' => 0, 'score_cnd_federal' => 0, 'score_cnd_estadual' => 70,
        'score_fgts' => 0, 'score_trabalhista' => 0, 'score_total' => 15, 'classificacao' => 'alto',
        'dados_consultados' => ['cnd_estadual' => ['status' => 'Positiva']],
    ]);

    return $p;
}

function cenarioBase(): User
{
    return User::factory()->create(['alertas_operacionais' => true, 'alertas_monitoramento' => true]);
}

it('recalcular com VÁRIOS alertas alta manda 1 digest, não N imediatos', function () {
    $user = cenarioBase();

    participanteComCertidaoPositiva($user, '99887766000155', 'Positiva Um');
    participanteComCertidaoPositiva($user, '88776655000144', 'Positiva Dois');
    participanteComCertidaoPositiva($user, '77665544000133', 'Positiva Tres');

    $this->service->recalcular($user->id);

    Notification::assertSentToTimes($user, AlertaDigestNotification::class, 1);
    Notification::assertNotSentTo($user, AlertaImediatoNotification::class);
});

it('recalcular com UM único alerta manda o imediato rico, não digest', function () {
    $user = cenarioBase();

    participanteComCertidaoPositiva($user, '55443322000122', 'Positiva Unica');

    $this->service->recalcular($user->id);

    Notification::assertSentToTimes($user, AlertaImediatoNotification::class, 1);
    Notification::assertNotSentTo($user, AlertaDigestNotification::class);
});

it('re-executar recalcular não reenvia (notificado_em já marcado)', function () {
    $user = cenarioBase();

    participanteComCertidaoPositiva($user, '99887766000155', 'Positiva Um');
    participanteComCertidaoPositiva($user, '88776655000144', 'Positiva Dois');

    $this->service->recalcular($user->id);
    $this->service->recalcular($user->id); // 2ª varredura: nada novo

    Notification::assertSentToTimes($user, AlertaDigestNotification::class, 1);
});

it('toggle operacional desligado não manda digest', function () {
    $user = cenarioBase();
    $user->update(['alertas_operacionais' => false]);

    participanteComCertidaoPositiva($user, '99887766000155', 'Positiva Um');
    participanteComCertidaoPositiva($user, '88776655000144', 'Positiva Dois');

    $this->service->recalcular($user->id);

    Notification::assertNothingSentTo($user);
});

it('monitoramento 1-a-1 (fora do recalcular) continua imediato', function () {
    $user = User::factory()->create(['alertas_monitoramento' => true]);

    $this->service->registrarAlertaMonitoramento([
        'user_id' => $user->id,
        'tipo' => 'cnpj_situacao_irregular',
        'severidade' => 'alta',
        'titulo' => 'CNPJ ficou irregular',
        'descricao' => 'Mudou para SUSPENSA.',
    ]);

    Notification::assertSentToTimes($user, AlertaImediatoNotification::class, 1);
    Notification::assertNotSentTo($user, AlertaDigestNotification::class);
});
