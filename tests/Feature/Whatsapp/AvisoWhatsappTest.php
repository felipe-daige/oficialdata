<?php

// tests/Feature/Whatsapp/AvisoWhatsappTest.php
//
// Aviso de certidão pronta no WhatsApp do cliente, em paralelo ao e-mail (2026-10-08, lote 888).
use App\Jobs\EnviarAvisoWhatsappJob;
use App\Models\User;
use App\Models\WhatsappConversa;
use App\Models\WhatsappMensagem;
use App\Notifications\CertidaoProntaNotification;
use App\Notifications\Channels\WhatsappChannel;
use App\Services\Whatsapp\AvisoWhatsappService;
use App\Services\Whatsapp\EnvioWhatsappException;
use App\Support\Whatsapp\AvisoWhatsapp;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;

use function Pest\Laravel\actingAs;

uses(RefreshDatabase::class);

it('falha ao enfileirar libera a deduplicação para nova tentativa', function () {
    $user = User::factory()->create(['telefone' => '67999710175', 'whatsapp_avisos' => true]);
    $n = avisoCertidao();
    \Illuminate\Support\Facades\Bus::shouldReceive('dispatch')->once()->andThrow(new RuntimeException('Fila fora do ar'));
    (new WhatsappChannel)->send($user, $n);
    expect(Cache::has(WhatsappChannel::chaveDedup($n->toWhatsapp($user))))->toBeFalse();
});

it('falha definitiva libera deduplicação do WhatsApp', function () {
    $aviso = new AvisoWhatsapp('teste-falha', 'Certidão pronta');
    Cache::put(WhatsappChannel::chaveDedup($aviso), true, 600);
    (new EnviarAvisoWhatsappJob(1, '67999710175', $aviso))->failed(new RuntimeException('Evolution fora do ar'));
    expect(Cache::has(WhatsappChannel::chaveDedup($aviso)))->toBeFalse();
});

beforeEach(function () {
    config([
        'services.evolution.base_url' => 'http://evolution-api:8080',
        'services.evolution.instance' => 'Instancia Teste',
        'services.evolution.api_key' => 'chave-de-teste',
        'services.evolution.avisos_ativo' => true,
    ]);
    Cache::flush();
});

function avisoCertidao(?string $arquivo = null): CertidaoProntaNotification
{
    return new CertidaoProntaNotification(
        'registradores_certidao', '01540022838', 'Emitida', $arquivo, null, 888,
        ['razao_social' => 'LUCIA TESTE'], '2026-10-08T14:35:58+00:00', '2026-10-08T15:06:30+00:00',
    );
}

function avisoOrigemAceita(bool $existe = true): void
{
    Http::fake([
        '*/chat/whatsappNumbers/*' => Http::response([['exists' => $existe, 'jid' => '5567999710175@s.whatsapp.net']], 200),
        '*/message/sendMedia/*' => Http::response(['key' => ['remoteJid' => '5567999710175@s.whatsapp.net', 'id' => 'AV-PDF']], 200),
        '*/message/sendText/*' => Http::response(['key' => ['remoteJid' => '5567999710175@s.whatsapp.net', 'id' => 'AV-TXT']], 200),
    ]);
}

it('a certidão pronta sai por e-mail E pelo WhatsApp', function () {
    $via = avisoCertidao()->via(User::factory()->make());

    expect($via)->toContain('mail')->toContain(WhatsappChannel::class);
});

it('o canal enfileira o envio para quem tem celular e não desligou', function () {
    Queue::fake();
    $user = User::factory()->create(['telefone' => '(67) 99971-0175', 'name' => 'Lucia']);

    (new WhatsappChannel)->send($user->fresh(), avisoCertidao());

    Queue::assertPushed(EnviarAvisoWhatsappJob::class, fn ($job) => $job->userId === $user->id
        && $job->telefone === '67999710175'
        && str_contains($job->aviso->texto, 'Olá, Lucia.'));
});

it('não enfileira quando o cliente desligou, o canal está desligado ou o telefone é fixo', function () {
    Queue::fake();

    $desligou = User::factory()->create(['telefone' => '67999710175', 'whatsapp_avisos' => false]);
    (new WhatsappChannel)->send($desligou, avisoCertidao());

    $fixo = User::factory()->create(['telefone' => '6733334444']);
    (new WhatsappChannel)->send($fixo->fresh(), avisoCertidao());

    config(['services.evolution.avisos_ativo' => false]);
    $ok = User::factory()->create(['telefone' => '67999710175']);
    (new WhatsappChannel)->send($ok->fresh(), avisoCertidao());

    Queue::assertNothingPushed();
});

it('o mesmo aviso não sai duas vezes', function () {
    Queue::fake();
    $user = User::factory()->create(['telefone' => '67999710175'])->fresh();

    (new WhatsappChannel)->send($user, avisoCertidao('comprovantes/1/a.pdf'));
    (new WhatsappChannel)->send($user, avisoCertidao('comprovantes/1/a.pdf'));

    Queue::assertPushed(EnviarAvisoWhatsappJob::class, 1);
});

it('manda o PDF como documento e registra a conversa no inbox', function () {
    Storage::fake('local');
    Storage::disk('local')->put('comprovantes/1/cert.pdf', '%PDF-1.4 teste');
    avisoOrigemAceita();
    $user = User::factory()->create(['telefone' => '67999710175', 'name' => 'Lucia']);

    $aviso = avisoCertidao('comprovantes/1/cert.pdf')->toWhatsapp($user);
    app(AvisoWhatsappService::class)->enviar($user, '67999710175', $aviso);

    Http::assertSent(fn ($r) => str_contains($r->url(), '/message/sendMedia/')
        && $r['mediatype'] === 'document'
        && $r['mimetype'] === 'application/pdf'
        && base64_decode($r['media']) === '%PDF-1.4 teste'
        && str_contains($r['caption'], 'Sua certidão ficou pronta'));

    $conversa = WhatsappConversa::sole();
    $mensagem = WhatsappMensagem::sole();
    expect($conversa->remote_jid)->toBe('5567999710175@s.whatsapp.net')
        ->and($conversa->telefone_e164)->toBe('67999710175')
        ->and($mensagem->remote_message_id)->toBe('AV-PDF')
        ->and($mensagem->tipo)->toBe('document')
        ->and($mensagem->enviada_por)->toBeNull();
});

it('sem PDF, manda só o texto com o link do resultado', function () {
    avisoOrigemAceita();
    $user = User::factory()->create(['telefone' => '67999710175']);

    app(AvisoWhatsappService::class)->enviar($user, '67999710175', avisoCertidao()->toWhatsapp($user));

    Http::assertSent(fn ($r) => str_contains($r->url(), '/message/sendText/')
        && str_contains($r['text'], '/app/consulta/lote/888'));
    Http::assertNotSent(fn ($r) => str_contains($r->url(), '/message/sendMedia/'));
});

it('número sem WhatsApp é pulado, sem envio e sem erro', function () {
    avisoOrigemAceita(existe: false);
    $user = User::factory()->create(['telefone' => '67999710175']);

    $r = app(AvisoWhatsappService::class)->enviar($user, '67999710175', avisoCertidao()->toWhatsapp($user));

    expect($r)->toBeNull()->and(WhatsappConversa::count())->toBe(0);
    Http::assertNotSent(fn ($req) => str_contains($req->url(), '/message/'));
});

it('falha da Evolution vira exceção para o job tentar de novo', function () {
    Http::fake([
        '*/chat/whatsappNumbers/*' => Http::response([['exists' => true]], 200),
        '*/message/sendText/*' => Http::response('fora', 500),
    ]);
    $user = User::factory()->create(['telefone' => '67999710175']);

    expect(fn () => app(AvisoWhatsappService::class)->enviar($user, '67999710175', new AvisoWhatsapp('k', 'oi')))
        ->toThrow(EnvioWhatsappException::class);
    expect((new EnviarAvisoWhatsappJob(1, 'x', new AvisoWhatsapp('k', 'oi')))->tries)->toBe(3);
});

it('o cliente desliga os avisos em /app/configuracoes', function () {
    $user = User::factory()->create();
    expect($user->fresh()->whatsapp_avisos)->toBeTrue();

    actingAs($user)
        ->patchJson('/app/configuracoes/notificacoes', ['campo' => 'whatsapp_avisos', 'valor' => false])
        ->assertOk();

    expect($user->fresh()->whatsapp_avisos)->toBeFalse();
});
