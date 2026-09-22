<?php

// tests/Feature/Whatsapp/MidiaTest.php
use App\Models\User;
use App\Models\WhatsappConversa;
use App\Models\WhatsappMensagem;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;

use function Pest\Laravel\actingAs;

uses(RefreshDatabase::class);

beforeEach(function () {
    config([
        'services.evolution.base_url' => 'http://evolution-api:8080',
        'services.evolution.api_key' => 'test-key',
        'services.evolution.instance' => 'Instancia Teste',
    ]);

    $this->admin = User::factory()->create(['is_admin' => true]);

    $this->conversa = WhatsappConversa::create([
        'instance' => 'Instancia Teste',
        'remote_jid' => '5511999999999@s.whatsapp.net',
        'telefone_e164' => '5511999999999',
        'canal' => 'comercial',
        'status' => 'aberta',
        'nao_lidas' => 0,
    ]);
});

function mensagemDeMidia(WhatsappConversa $conversa, string $tipo, array $bloco, array $extra = []): WhatsappMensagem
{
    $chave = ['image' => 'imageMessage', 'audio' => 'audioMessage', 'document' => 'documentMessage'][$tipo];

    return WhatsappMensagem::create(array_merge([
        'whatsapp_conversa_id' => $conversa->id,
        'remote_message_id' => 'MSG-'.strtoupper($tipo),
        'direcao' => 'recebida',
        'from_me' => false,
        'tipo' => $tipo,
        'payload' => ['key' => ['id' => 'MSG-'.strtoupper($tipo)], 'message' => [$chave => $bloco]],
    ], $extra));
}

it('entrega o binário em streaming, sem escrever nada no disco do servidor', function () {
    Http::fake([
        '*/chat/getBase64FromMediaMessage/*' => Http::response([
            'mediaType' => 'audioMessage',
            'fileName' => 'MSG-AUDIO.oga',
            'mimetype' => 'audio/ogg; codecs=opus',
            'base64' => base64_encode('os-bytes-do-audio'),
        ], 200),
    ]);

    $m = mensagemDeMidia($this->conversa, 'audio', ['mimetype' => 'audio/ogg; codecs=opus', 'seconds' => 7]);

    $resposta = actingAs($this->admin)->get("/app/whatsapp/{$this->conversa->id}/midia/{$m->id}");

    $resposta->assertOk()
        ->assertHeader('Content-Type', 'audio/ogg; codecs=opus');

    expect($resposta->streamedContent())->toBe('os-bytes-do-audio');
    expect($resposta->headers->get('Content-Disposition'))->toStartWith('inline');
});

it('documento desce como anexo, com o nome real do arquivo', function () {
    Http::fake([
        '*/chat/getBase64FromMediaMessage/*' => Http::response([
            'mimetype' => 'application/pdf',
            'base64' => base64_encode('%PDF-1.7'),
        ], 200),
    ]);

    $m = mensagemDeMidia($this->conversa, 'document', [
        'fileName' => 'Contrato Social.pdf',
        'mimetype' => 'application/pdf',
    ]);

    $resposta = actingAs($this->admin)->get("/app/whatsapp/{$this->conversa->id}/midia/{$m->id}");

    $resposta->assertOk();
    expect($resposta->headers->get('Content-Disposition'))
        ->toStartWith('attachment')
        ->toContain('Contrato Social.pdf');
});

it('mensagem de outra conversa dá 404, mesmo o id existindo', function () {
    Http::fake();

    $outra = WhatsappConversa::create([
        'instance' => 'Instancia Teste',
        'remote_jid' => '5511888888888@s.whatsapp.net',
        'canal' => 'comercial',
        'status' => 'aberta',
        'nao_lidas' => 0,
    ]);

    $m = mensagemDeMidia($this->conversa, 'audio', ['mimetype' => 'audio/ogg']);

    actingAs($this->admin)->get("/app/whatsapp/{$outra->id}/midia/{$m->id}")->assertNotFound();

    Http::assertNothingSent();
});

it('mensagem de texto não tem binário pra servir', function () {
    Http::fake();

    $m = WhatsappMensagem::create([
        'whatsapp_conversa_id' => $this->conversa->id,
        'remote_message_id' => 'MSG-TEXTO',
        'direcao' => 'recebida',
        'from_me' => false,
        'tipo' => 'text',
        'corpo' => 'oi',
        'payload' => ['message' => ['conversation' => 'oi']],
    ]);

    actingAs($this->admin)->get("/app/whatsapp/{$this->conversa->id}/midia/{$m->id}")->assertNotFound();

    Http::assertNothingSent();
});

it('origem sem o binário devolve 502, não uma resposta vazia que o player engoliria', function () {
    Http::fake(['*/chat/getBase64FromMediaMessage/*' => Http::response(['message' => 'not found'], 404)]);

    $m = mensagemDeMidia($this->conversa, 'audio', ['mimetype' => 'audio/ogg']);

    actingAs($this->admin)->get("/app/whatsapp/{$this->conversa->id}/midia/{$m->id}")->assertStatus(502);
});

it('quem não tem acesso ao whatsapp não baixa mídia', function () {
    Http::fake();

    $m = mensagemDeMidia($this->conversa, 'audio', ['mimetype' => 'audio/ogg']);

    actingAs(User::factory()->create(['is_admin' => false]))
        ->get("/app/whatsapp/{$this->conversa->id}/midia/{$m->id}")
        ->assertForbidden();

    Http::assertNothingSent();
});

it('a thread entrega os metadados da mídia junto da mensagem', function () {
    $jpeg = base64_encode('miniatura');

    mensagemDeMidia($this->conversa, 'image', [
        'mimetype' => 'image/jpeg',
        'fileLength' => '204800',
        'jpegThumbnail' => $jpeg,
        'caption' => 'olha',
    ]);

    $resposta = actingAs($this->admin)->getJson("/app/whatsapp/{$this->conversa->id}/mensagens");

    $resposta->assertOk()
        ->assertJsonPath('mensagens.0.midia.nome', 'image.jpg')
        ->assertJsonPath('mensagens.0.midia.miniatura', 'data:image/jpeg;base64,'.$jpeg)
        ->assertJsonPath('mensagens.0.midia.tamanho', 204800);

    expect($resposta->json('mensagens.0.midia.url'))->toContain('/midia/');
});

it('envia arquivo anexado como mídia e grava a bolha com o tipo certo', function () {
    Http::fake(['*/message/sendMedia/*' => Http::response(['key' => ['id' => 'ENVIADA-1']], 201)]);

    $resposta = actingAs($this->admin)->post("/app/whatsapp/{$this->conversa->id}/enviar", [
        'arquivo' => UploadedFile::fake()->createWithContent('planilha.pdf', '%PDF-1.7 conteudo'),
        'corpo' => 'segue o contrato',
    ]);

    $resposta->assertOk()->assertJsonPath('mensagem.tipo', 'document');

    Http::assertSent(function ($request) {
        return str_contains($request->url(), '/message/sendMedia/')
            && $request['mediatype'] === 'document'
            && $request['fileName'] === 'planilha.pdf'
            && $request['caption'] === 'segue o contrato'
            && $request['media'] !== '';
    });

    expect(WhatsappMensagem::where('remote_message_id', 'ENVIADA-1')->exists())->toBeTrue();
});

it('áudio anexado sai pelo endpoint de voz, que é o que vira bolha de áudio no WhatsApp', function () {
    Http::fake(['*/message/sendWhatsAppAudio/*' => Http::response(['key' => ['id' => 'ENVIADA-2']], 201)]);

    actingAs($this->admin)->post("/app/whatsapp/{$this->conversa->id}/enviar", [
        'arquivo' => UploadedFile::fake()->createWithContent('recado.ogg', "OggS\x00bytes-de-audio"),
    ])->assertOk()->assertJsonPath('mensagem.tipo', 'audio');

    Http::assertSent(fn ($request) => str_contains($request->url(), '/message/sendWhatsAppAudio/')
        && $request['audio'] !== '');
});

it('arquivo vazio é recusado antes de chamar a origem', function () {
    Http::fake();

    actingAs($this->admin)->postJson("/app/whatsapp/{$this->conversa->id}/enviar", [
        'arquivo' => UploadedFile::fake()->createWithContent('vazio.pdf', ''),
    ])->assertStatus(422);

    Http::assertNothingSent();
});

it('envio sem texto e sem arquivo é recusado', function () {
    Http::fake();

    actingAs($this->admin)->postJson("/app/whatsapp/{$this->conversa->id}/enviar", [])
        ->assertStatus(422);

    Http::assertNothingSent();
});

it('texto puro continua indo pelo sendText, sem regressão', function () {
    Http::fake(['*/message/sendText/*' => Http::response(['key' => ['id' => 'ENVIADA-3']], 201)]);

    actingAs($this->admin)->postJson("/app/whatsapp/{$this->conversa->id}/enviar", ['corpo' => 'oi'])
        ->assertOk()->assertJsonPath('mensagem.tipo', 'text');

    Http::assertSent(fn ($request) => str_contains($request->url(), '/message/sendText/'));
});
