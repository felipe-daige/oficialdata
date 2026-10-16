<?php

use App\Models\User;
use App\Notifications\Channels\TelegramChannel;
use App\Notifications\SaldoProvedorEsgotadoAdmin;
use App\Support\Telegram\Mensagem;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;

uses(\Illuminate\Foundation\Testing\RefreshDatabase::class);

beforeEach(function () {
    config()->set('telegram.bot.token', 'token-de-teste');
    config()->set('telegram.bot.chat_id', '999');
    config()->set('telegram.bot.operador_user_id', null);
});

it('roteia só para admin', function () {
    $admin = User::factory()->create(['is_admin' => true]);
    $comum = User::factory()->create(['is_admin' => false]);

    expect($admin->routeNotificationForTelegram())->toBe('999');
    expect($comum->routeNotificationForTelegram())->toBeNull();
});

// A trava que impede o aviso de chegar em dobro no bolso do operador quando nasce um 2º admin.
it('com operador fixado, só ele roteia', function () {
    $operador = User::factory()->create(['is_admin' => true]);
    $outro = User::factory()->create(['is_admin' => true]);

    config()->set('telegram.bot.operador_user_id', (string) $operador->id);

    expect($operador->routeNotificationForTelegram())->toBe('999');
    expect($outro->routeNotificationForTelegram())->toBeNull();
});

it('sem chat_id configurado, ninguém roteia', function () {
    config()->set('telegram.bot.chat_id', '');

    expect(User::factory()->create(['is_admin' => true])->routeNotificationForTelegram())->toBeNull();
});

it('entrega no chat com parse_mode HTML', function () {
    Http::fake(['api.telegram.org/*' => Http::response(['ok' => true])]);

    $admin = User::factory()->create(['is_admin' => true]);

    (new TelegramChannel)->send($admin, new SaldoProvedorEsgotadoAdmin('infosimples', 3, 12.5));

    Http::assertSent(function ($req) {
        return str_contains($req->url(), '/bottoken-de-teste/sendMessage')
            && $req['chat_id'] === '999'
            && $req['parse_mode'] === 'HTML'
            && str_contains($req['text'], 'InfoSimples');
    });
});

// Laravel enfileira um job por canal: falha Telegram precisa permanecer retentável.
it('notificação enfileirada falha para permitir retry quando a API cai', function () {
    Http::fake(['api.telegram.org/*' => fn () => throw new ConnectionException('sem rota')]);

    $admin = User::factory()->create(['is_admin' => true]);

    (new TelegramChannel)->send($admin, new SaldoProvedorEsgotadoAdmin('infosimples'));
})->throws(RuntimeException::class);

it('notificação enfileirada falha para permitir retry quando a API recusa', function () {
    Http::fake(['api.telegram.org/*' => Http::response(['ok' => false, 'error_code' => 400, 'description' => 'chat not found'])]);

    $admin = User::factory()->create(['is_admin' => true]);

    (new TelegramChannel)->send($admin, new SaldoProvedorEsgotadoAdmin('infosimples'));
})->throws(RuntimeException::class);

it('não chama a API sem token', function () {
    Http::fake();
    config()->set('telegram.bot.token', '');

    (new TelegramChannel)->send(User::factory()->create(['is_admin' => true]), new SaldoProvedorEsgotadoAdmin('infosimples'));

    Http::assertNothingSent();
});

it('o aviso segue por mail e telegram', function () {
    Notification::fake();
    Http::fake(['api.telegram.org/*' => Http::response(['ok' => true])]);

    $admin = User::factory()->create(['is_admin' => true]);
    $admin->notify(new SaldoProvedorEsgotadoAdmin('infosimples'));

    Notification::assertSentTo($admin, SaldoProvedorEsgotadoAdmin::class, function ($n, $canais) {
        return in_array('mail', $canais, true) && in_array(TelegramChannel::class, $canais, true);
    });
});

// Evidência de origem externa entra crua na mensagem; um `<` solto faz a API recusar a mensagem
// INTEIRA com `can't parse entities` — e o aviso simplesmente não chega.
it('escapa marcação HTML dos valores', function () {
    $texto = Mensagem::make('Título <b>cru</b>', 'Etiqueta')
        ->linha('erro: <div> & "aspas"')
        ->ficha(['Evidência' => '<script>', 'Vazio' => null])
        ->render();

    expect($texto)->toContain('&lt;script&gt;')
        ->toContain('&lt;div&gt; &amp; "aspas"')
        ->toContain('Título &lt;b&gt;cru&lt;/b&gt;')
        ->not->toContain('Vazio');
});

it('trunca no limite da API', function () {
    $texto = Mensagem::make('t')->linha(str_repeat('a', 6000))->render();

    expect(mb_strlen($texto))->toBe(Mensagem::LIMITE)
        ->and($texto)->toEndWith('…');
});

it('retry do job Telegram não repete o job de e-mail', function () {
    \Illuminate\Support\Facades\Queue::fake();
    Http::preventStrayRequests();
    Http::fakeSequence()->push(['ok' => false, 'error_code' => 503], 503)->push(['ok' => true]);
    $mail = Mockery::mock();
    $mail->shouldReceive('send')->once();
    $manager = app(\Illuminate\Notifications\ChannelManager::class);
    $manager->extend('mail', fn () => $mail);
    $admin = User::factory()->create(['is_admin' => true]);
    $admin->notify(new \App\Notifications\JuntaSessaoCaiuAdmin(['http_datajud_tjsp'], 'falha_publica'));
    $jobs = \Illuminate\Support\Facades\Queue::pushed(\Illuminate\Notifications\SendQueuedNotifications::class);
    expect($jobs)->toHaveCount(2);
    $jobs->first(fn ($j) => $j->channels === ['mail'])->handle($manager);
    $telegram = $jobs->first(fn ($j) => $j->channels === [TelegramChannel::class]);
    $falhou = false;
    try {
        $telegram->handle($manager);
    } catch (RuntimeException) {
        $falhou = true;
    }
    expect($falhou)->toBeTrue();
    $telegram->handle($manager);
    Http::assertSentCount(2);
});

it('notificação síncrona sem fila preserva o e-mail diante de falha do push', function () {
    Http::preventStrayRequests();
    $tentativas = 0;
    Http::fake(function () use (&$tentativas) {
        $tentativas++;
        throw new ConnectionException('falha simulada');
    });
    $notification = new class extends \Illuminate\Notifications\Notification
    {
        public function toTelegram(object $notifiable): Mensagem
        {
            return Mensagem::make('simulado');
        }
    };
    (new TelegramChannel)->send(User::factory()->create(['is_admin' => true]), $notification);
    expect($tentativas)->toBe(1);
});

it('falha de transporte não publica token, URL nem mensagem no log ou failed_jobs', function () {
    \Illuminate\Support\Facades\Log::spy();
    Http::preventStrayRequests();
    Http::fake(fn () => throw new ConnectionException('https://api.telegram.org/bottoken-de-teste/sendMessage?text=conteudo-privado'));
    try {
        (new TelegramChannel)->send(User::factory()->create(['is_admin' => true]), new SaldoProvedorEsgotadoAdmin('infosimples'));
        $this->fail('A fila precisa receber falha retentável.');
    } catch (RuntimeException $e) {
        expect($e->getMessage())->not->toContain('token-de-teste', 'api.telegram.org', 'conteudo-privado')
            ->and($e->getPrevious())->toBeNull();
    }
    \Illuminate\Support\Facades\Log::shouldHaveReceived('warning')->once()->with('telegram: sendMessage falhou', Mockery::on(function ($contexto) {
        $json = json_encode($contexto);

        return ! str_contains($json, 'token-de-teste') && ! str_contains($json, 'conteudo-privado')
            && isset($contexto['falha_tipo']);
    }));
});

it('job de aviso operacional respeita três tentativas com backoff sem outra fila', function () {
    $notification = new \App\Notifications\JuntaSessaoCaiuAdmin(['http_datajud_tjsp'], 'falha_publica');
    $job = new \Illuminate\Notifications\SendQueuedNotifications(new User, $notification, [TelegramChannel::class]);
    expect($job->tries)->toBe(3)->and($job->backoff())->toBe([60, 300])->and($job->queue)->toBeNull();
});

it('aceitação é registrada sem corpo, token ou destino pessoal', function () {
    \Illuminate\Support\Facades\Log::spy();
    Http::fake(['*' => Http::response(['ok' => true])]);
    $notification = new SaldoProvedorEsgotadoAdmin('infosimples');
    $notification->id = 'id-simulado';
    (new TelegramChannel)->send(User::factory()->create(['is_admin' => true]), $notification);
    \Illuminate\Support\Facades\Log::shouldHaveReceived('info')->once()->with('telegram: sendMessage aceito', [
        'notificacao' => SaldoProvedorEsgotadoAdmin::class, 'id_notificacao' => 'id-simulado', 'status' => 200,
    ]);
});
