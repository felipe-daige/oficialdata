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

function rdPausa(User $user): Alerta
{
    return app(AlertaCentralService::class)->registrarAlertaMonitoramento([
        'user_id' => $user->id, 'tipo' => 'certidao_renovacao_pausada', 'severidade' => 'alta',
        'titulo' => 'Não renovamos CND Federal de ACME', 'descricao' => 'Faltou saldo.',
        'dedup_extra' => 'p1', 'detalhes_extra' => ['valida_ate' => '23/11/2026'],
    ]);
}

it('dia só com pausa não diz "renovada" no assunto nem no WhatsApp', function () {
    $user = User::factory()->create(['name' => 'Maria Souza']);
    $n = new MonitoramentoDigestNotification([rdPausa($user)]);

    expect($n->toMail($user)->subject)->toBe('1 renovação de certidão não foi feita')
        ->and($n->toWhatsapp($user)->texto)->toContain('1 renovação de certidão não foi feita hoje')
        ->and($n->toWhatsapp($user)->texto)->not->toContain('renovada');
});

it('renovação e pausa no mesmo dia aparecem separadas', function () {
    $user = User::factory()->create(['name' => 'Maria Souza']);
    $n = new MonitoramentoDigestNotification([rdRenovada($user, 1), rdPausa($user)]);

    expect($n->toMail($user)->subject)->toBe('1 certidão renovada e 1 renovação não feita hoje')
        ->and($n->toWhatsapp($user)->texto)->toContain('1 certidão renovada hoje. 1 renovação de certidão não foi feita');
});

it('CRF "Irregular" conta como apontamento no WhatsApp', function () {
    $user = User::factory()->create(['name' => 'Maria Souza']);
    $n = new MonitoramentoDigestNotification([rdRenovada($user, 1, 'Irregular')]);

    expect($n->toWhatsapp($user)->texto)->toContain('1 certidão renovada hoje, 1 com apontamento');
});

function rdEvento(User $user, int $i, string $evento, string $status, string $titulo): Alerta
{
    return app(AlertaCentralService::class)->registrarAlertaMonitoramento([
        'user_id' => $user->id, 'tipo' => 'certidao_renovada',
        'severidade' => $status === 'Positiva' ? 'alta' : 'baixa',
        'titulo' => $titulo, 'descricao' => 'x', 'dedup_extra' => "e{$i}",
        'detalhes_extra' => ['certidao_status' => $status, 'evento' => $evento, 'valida_ate' => '12/04/2027'],
    ]);
}

function rdPausaEmissao(User $user): Alerta
{
    return app(AlertaCentralService::class)->registrarAlertaMonitoramento([
        'user_id' => $user->id, 'tipo' => 'certidao_renovacao_pausada', 'severidade' => 'alta',
        'titulo' => 'Paramos de tentar emitir a CND Federal de ACME', 'descricao' => 'x',
        'dedup_extra' => 'pe1', 'detalhes_extra' => ['certidao_id' => null, 'evento' => 'nao_emitida'],
    ]);
}

it('acompanhamento não é contado como renovação no assunto, no selo nem no WhatsApp', function () {
    $user = User::factory()->create(['name' => 'Maria Souza']);
    $n = new MonitoramentoDigestNotification([
        rdEvento($user, 1, 'renovada', 'Negativa', 'TJMS de ACME renovada'),
        rdEvento($user, 2, 'apontamento', 'Positiva', 'CNDT de ACME segue com apontamento'),
        rdEvento($user, 3, 'apontamento', 'Positiva', 'CND Estadual de ACME segue com apontamento'),
        rdPausaEmissao($user),
    ]);
    $mail = $n->toMail($user);
    $html = (string) $mail->render();

    expect($mail->subject)->toBe('1 certidão renovada, 2 seguem com apontamento e 1 não emitida hoje')
        ->and($html)->toContain('Segue com apontamento')
        ->and($html)->toContain('Não emitida')
        ->and($html)->not->toContain('Renovada · com apontamento')
        ->and($html)->not->toContain('Não renovada')
        ->and($n->toWhatsapp($user)->texto)->toContain('1 certidão renovada, 2 seguem com apontamento e 1 não emitida hoje');
});

it('selo de cada evento', function (string $evento, string $status, string $selo) {
    $user = User::factory()->create();
    $html = (string) (new MonitoramentoDigestNotification([rdEvento($user, 1, $evento, $status, 'Certidão de ACME')]))->toMail($user)->render();

    expect($html)->toContain($selo);
})->with([
    'emitida' => ['emitida', 'Negativa', 'Emitida · Negativa'],
    'regularizada' => ['regularizada', 'Negativa', 'Regularizada · Negativa'],
    'passou a ter' => ['apontamento_novo', 'Positiva', 'Renovada · com apontamento'],
]);

it('dia só com emissão encerrada: o assunto diz o que parou', function () {
    $user = User::factory()->create();

    expect((new MonitoramentoDigestNotification([rdPausaEmissao($user)]))->toMail($user)->subject)
        ->toBe('Paramos de tentar emitir 1 certidão');
});
