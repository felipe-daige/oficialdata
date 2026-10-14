<?php

use App\Models\Alerta;
use App\Models\User;
use App\Notifications\Channels\WhatsappChannel;
use App\Notifications\MonitoramentoDigestNotification;
use App\Services\AlertaCentralService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;

uses(RefreshDatabase::class);

function rdRenovada(User $user, int $i, string $status = 'Negativa'): Alerta
{
    return app(AlertaCentralService::class)->registrarAlertaMonitoramento([
        'user_id' => $user->id, 'tipo' => 'certidao_renovada',
        'severidade' => $status === 'Positiva' ? 'alta' : 'baixa',
        'titulo' => "Certidão {$i} de ACME renovada", 'descricao' => 'x',
        'dedup_extra' => "t{$i}",
        'detalhes_extra' => ['certidao_status' => $status, 'valida_ate' => '12/04/2027', 'arquivo_url' => "https://x/{$i}.pdf"],
    ]);
}

it('cinco renovações no dia = um e-mail e um WhatsApp', function () {
    Notification::fake();
    $user = User::factory()->create(['alertas_monitoramento' => true, 'alertas_monitoramento_cadencia' => 'semanal']);
    foreach (range(1, 4) as $i) {
        rdRenovada($user, $i);
    }
    rdRenovada($user, 5, 'Positiva');

    $this->artisan('monitoramento:digest')->assertSuccessful();

    Notification::assertSentToTimes($user, MonitoramentoDigestNotification::class, 1);
    Notification::assertSentTo($user, MonitoramentoDigestNotification::class,
        fn ($n, array $canais) => in_array(WhatsappChannel::class, $canais, true));
    expect(Alerta::whereNull('notificado_em')->count())->toBe(0);
});

it('o e-mail abre com as renovações, positiva primeiro, e o assunto fala delas', function () {
    $user = User::factory()->create();
    $alertas = [rdRenovada($user, 1), rdRenovada($user, 2, 'Positiva')];

    $mail = (new MonitoramentoDigestNotification($alertas))->toMail($user);
    $html = (string) $mail->render();

    expect($mail->subject)->toBe('2 certidões renovadas hoje')
        ->and($html)->toContain('Certidões renovadas')
        ->and(strpos($html, 'Certidão 2 de ACME'))->toBeLessThan(strpos($html, 'Certidão 1 de ACME'))
        ->and($html)->toContain('https://x/1.pdf')
        ->and($html)->not->toContain('Risco baixo');
});

it('o WhatsApp é uma mensagem curta, sem emoji, com a contagem e o apontamento', function () {
    $user = User::factory()->create(['name' => 'Maria Souza']);
    $n = new MonitoramentoDigestNotification([rdRenovada($user, 1), rdRenovada($user, 2, 'Positiva')]);

    $aviso = $n->toWhatsapp($user);

    expect($aviso->texto)->toContain('Olá, Maria.')
        ->and($aviso->texto)->toContain('2 certidões renovadas hoje, 1 com apontamento')
        ->and($aviso->texto)->toContain('/app/consultas/vencimentos')
        ->and(preg_match('/[\x{1F300}-\x{1FAFF}]/u', $aviso->texto))->toBe(0);
});

it('resumo sem renovação não vai para o WhatsApp', function () {
    $user = User::factory()->create();
    $outro = app(AlertaCentralService::class)->registrarAlertaMonitoramento([
        'user_id' => $user->id, 'tipo' => 'monitoramento_fonte_melhorou', 'severidade' => 'baixa',
        'titulo' => 'Protesto voltou ao normal', 'descricao' => 'x',
    ]);

    expect((new MonitoramentoDigestNotification([$outro]))->via($user))->toBe(['mail']);
});
