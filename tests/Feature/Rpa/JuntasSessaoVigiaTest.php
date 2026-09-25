<?php

use App\Models\User;
use App\Notifications\JuntaSessaoCaiuAdmin;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Notification;

uses(Illuminate\Foundation\Testing\RefreshDatabase::class);

/**
 * O keep-alive das juntas (`docker/rpa/ferramentas/govbr-manter.mjs`) relata aqui a cada ciclo, e o
 * Laravel é quem acorda o operador — pelo mesmo e-mail + Telegram dos outros avisos do RPA.
 *
 * 🔴 Por que existe (2026-09-24): a sessão do gov.br morre em ~90 min; o que segura as juntas é a
 * sessão da aplicação mantida viva. Quando ela cai de vez, só um login humano pelo VNC resolve, e
 * sem aviso ninguém fica sabendo até um cliente pedir certidão e não sair.
 */
beforeEach(function () {
    Cache::flush();
    Notification::fake();
    config(['rpa.token' => 'segredo-rpa']);
});

$relatar = function (array $alvos, string $token = 'segredo-rpa') {
    return test()->withHeader('Authorization', "Bearer {$token}")
        ->postJson('/api/rpa/juntas/sessao', ['alvos' => $alvos]);
};

it('recusa relato sem o token do RPA', function () use ($relatar) {
    $relatar(['jucees' => ['estado' => 'CAIU']], 'errado')->assertStatus(401);
    config(['rpa.token' => '']);
    // Token vazio no config nunca autentica ninguém — nem quem mandar vazio.
    $relatar(['jucees' => ['estado' => 'CAIU']], '')->assertStatus(401);
    Notification::assertNothingSent();
});

it('recusa junta fora do catalogo e estado inventado', function () use ($relatar) {
    $relatar(['jucexx' => ['estado' => 'VIVO']])->assertStatus(422);
    $relatar(['jucees' => ['estado' => 'MAIS_OU_MENOS']])->assertStatus(422);
});

it('VIVO nao acorda ninguem', function () use ($relatar) {
    User::factory()->create(['is_admin' => true]);
    $relatar(['jucees' => ['estado' => 'VIVO'], 'jucemg' => ['estado' => 'VIVO', 'reentrou' => true]])->assertOk();
    Notification::assertNothingSent();
});

it('queda avisa os admins UMA vez por episodio, e volta a avisar depois de recuperar', function () use ($relatar) {
    $admin = User::factory()->create(['is_admin' => true]);
    User::factory()->create(['is_admin' => false]);

    $relatar(['jucees' => ['estado' => 'VIVO']]);
    $relatar(['jucees' => ['estado' => 'CAIU']])->assertOk();
    $relatar(['jucees' => ['estado' => 'CAIU']])->assertOk();

    Notification::assertSentTo($admin, JuntaSessaoCaiuAdmin::class, fn ($n) => $n->juntas === ['jucees'] && $n->motivo === 'caiu');
    Notification::assertSentTimes(JuntaSessaoCaiuAdmin::class, 1);

    // Recuperou (login humano novo) e caiu de novo: é outro episódio, avisa de novo.
    $relatar(['jucees' => ['estado' => 'VIVO']]);
    $relatar(['jucees' => ['estado' => 'CAIU']]);
    Notification::assertSentTimes(JuntaSessaoCaiuAdmin::class, 2);
});

it('Chrome morto conta como queda — as sessoes morreram com ele', function () use ($relatar) {
    $admin = User::factory()->create(['is_admin' => true]);
    $relatar(['jucees' => ['estado' => 'SEM_CHROME'], 'jucemg' => ['estado' => 'SEM_CHROME']]);
    Notification::assertSentTo($admin, JuntaSessaoCaiuAdmin::class, fn ($n) => $n->juntas === ['jucees', 'jucemg']);
});

it('WAF, erro de rede e leitura travada nao sao queda', function () use ($relatar) {
    User::factory()->create(['is_admin' => true]);
    $relatar(['jucees' => ['estado' => 'BLOQUEADO'], 'jucemg' => ['estado' => 'ERRO_REDE']]);
    $relatar(['jucees' => ['estado' => 'TRAVADA']]);
    Notification::assertNothingSent();
});

it('o vigia avisa quando o keep-alive para de relatar', function () use ($relatar) {
    $admin = User::factory()->create(['is_admin' => true]);
    $relatar(['jucees' => ['estado' => 'VIVO']]);

    $this->artisan('rpa:juntas-vigiar')->assertExitCode(0);
    Notification::assertNothingSent();

    $this->travel(21)->minutes();
    $this->artisan('rpa:juntas-vigiar')->assertExitCode(1);
    $this->artisan('rpa:juntas-vigiar')->assertExitCode(1);

    Notification::assertSentTo($admin, JuntaSessaoCaiuAdmin::class, fn ($n) => $n->motivo === 'silencio');
    Notification::assertSentTimes(JuntaSessaoCaiuAdmin::class, 1);
});

it('sem keep-alive ligado nunca, o vigia fica quieto', function () {
    User::factory()->create(['is_admin' => true]);
    $this->artisan('rpa:juntas-vigiar')->assertExitCode(0);
    Notification::assertNothingSent();
});

it('o aviso diz o que fazer, no e-mail e no Telegram', function () {
    $n = new JuntaSessaoCaiuAdmin(['jucees', 'jucemg'], 'caiu');
    $mail = $n->toMail(new User);
    $telegram = (string) $n->toTelegram(new User);

    expect($mail->subject)->toContain('JUCEES')->toContain('JUCEMG');
    expect(implode(' ', $mail->introLines))->toContain('login-humano-vnc.sh');
    expect($telegram)->toContain('JUCEES')->toContain('login');
});

it('o CCC entra na mesma vigilância: queda avisa o admin com o passo do atendente', function () {
    \Illuminate\Support\Facades\Notification::fake();
    $admin = \App\Models\User::factory()->create(['is_admin' => true]);

    $caidas = app(\App\Services\Rpa\JuntasSessaoVigia::class)->registrar(['ccc' => ['estado' => 'CAIU']]);

    expect($caidas)->toBe(['ccc']);
    \Illuminate\Support\Facades\Notification::assertSentTo($admin, \App\Notifications\JuntaSessaoCaiuAdmin::class,
        fn ($n) => str_contains($n->toMail($admin)->render(), 'atendente --rotulo govbr'));
});
