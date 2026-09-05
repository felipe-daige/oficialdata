<?php

use App\Models\User;
use App\Notifications\Channels\TelegramChannel;
use App\Notifications\SaldoProvedorEsgotadoAdmin;
use App\Support\Telegram\Mensagem;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;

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

// 🔴 O canal vai no MESMO job do e-mail: se ele lançar depois do e-mail sair, a fila repete o job
// e o operador recebe o e-mail duas vezes por causa de uma falha de rede no Telegram.
it('não lança quando a API falha', function () {
    Http::fake(['api.telegram.org/*' => fn () => throw new ConnectionException('sem rota')]);

    $admin = User::factory()->create(['is_admin' => true]);

    (new TelegramChannel)->send($admin, new SaldoProvedorEsgotadoAdmin('infosimples'));
})->throwsNoExceptions();

it('não lança quando a API recusa com ok:false', function () {
    Http::fake(['api.telegram.org/*' => Http::response(['ok' => false, 'error_code' => 400, 'description' => 'chat not found'])]);

    $admin = User::factory()->create(['is_admin' => true]);

    (new TelegramChannel)->send($admin, new SaldoProvedorEsgotadoAdmin('infosimples'));
})->throwsNoExceptions();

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
