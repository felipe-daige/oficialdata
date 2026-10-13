<?php

// tests/Feature/Whatsapp/EnvioFalhaTest.php
//
// 🔴 O painel mentia. `WhatsappController::enviar()` não olhava a resposta da Evolution: falha
// caía em `$resposta['key']['id'] ?? Str::uuid()`, gravava a bolha com `status_entrega = enviada`
// e devolvia 200. Quem atendia via a mensagem na tela sem que nada tivesse saído — pior que um
// erro, porque ninguém reenvia o que parece entregue. Achado no log de produção de 2026-09-24
// (`POST /app/whatsapp/7/enviar` -> 200, com `falha ao enviar texto` status 400 na mesma linha).
use App\Models\User;
use App\Models\WhatsappConversa;
use App\Models\WhatsappMensagem;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;

use function Pest\Laravel\actingAs;

uses(RefreshDatabase::class);

beforeEach(function () {
    config([
        'services.evolution.base_url' => 'http://evolution-api:8080',
        'services.evolution.instance' => 'Instancia Teste',
        'services.evolution.api_key' => 'chave-de-teste',
    ]);

    $this->marketing = User::factory()->create(['perfil' => User::PERFIL_MARKETING, 'is_admin' => false]);

    $this->conversa = WhatsappConversa::create([
        'instance' => 'Instancia Teste',
        'remote_jid' => '556791234567@s.whatsapp.net',
        'telefone_e164' => '67991234567',
        'canal' => 'comercial',
        'status' => 'aberta',
        'nao_lidas' => 0,
        'ultima_mensagem_preview' => 'Combinado, obrigado',
        'ultima_mensagem_em' => now()->subHour(),
    ]);
});

/** O corpo exato que a Evolution devolveu na produção quando o número não existe. */
function respostaNumeroInexistente(): array
{
    return [
        'status' => 400,
        'error' => 'Bad Request',
        'response' => ['message' => [['jid' => '67991234567@s.whatsapp.net', 'exists' => false, 'number' => '67991234567']]],
    ];
}

it('não grava bolha quando a Evolution recusa o envio', function () {
    Http::fake(['*/message/sendText/*' => Http::response(respostaNumeroInexistente(), 400)]);

    actingAs($this->marketing)
        ->postJson("/app/whatsapp/{$this->conversa->id}/enviar", ['corpo' => 'Oi, tudo bem?'])
        ->assertStatus(422);

    expect(WhatsappMensagem::count())->toBe(0);
});

it('não mexe no resumo da conversa quando o envio falha', function () {
    // A lista mostraria "Oi, tudo bem?" como última mensagem de uma conversa onde nada saiu, e
    // subiria a conversa para o topo por uma atividade que não existiu.
    Http::fake(['*/message/sendText/*' => Http::response(respostaNumeroInexistente(), 400)]);

    actingAs($this->marketing)
        ->postJson("/app/whatsapp/{$this->conversa->id}/enviar", ['corpo' => 'Oi, tudo bem?'])
        ->assertStatus(422);

    expect($this->conversa->fresh()->ultima_mensagem_preview)->toBe('Combinado, obrigado');
});

it('diz que o número não tem WhatsApp em vez de um erro genérico', function () {
    // `exists:false` é a resposta mais comum e tem conserto do lado de quem lê: conferir o número.
    // "Erro ao enviar" mandaria a pessoa tentar de novo para sempre.
    Http::fake(['*/message/sendText/*' => Http::response(respostaNumeroInexistente(), 400)]);

    actingAs($this->marketing)
        ->postJson("/app/whatsapp/{$this->conversa->id}/enviar", ['corpo' => 'Oi'])
        ->assertStatus(422)
        ->assertJsonPath('errors.corpo.0', 'Este número não tem WhatsApp.');
});

it('não grava bolha quando a origem responde 200 sem confirmar a mensagem', function () {
    // Mesma invariante do `iniciarComLead`: sem `key.id` não há o que casar com o eco do webhook,
    // e a bolha ficaria órfã com um uuid inventado por nós no lugar do id da origem.
    Http::fake(['*/message/sendText/*' => Http::response(['status' => 'PENDING'], 200)]);

    actingAs($this->marketing)
        ->postJson("/app/whatsapp/{$this->conversa->id}/enviar", ['corpo' => 'Oi'])
        ->assertStatus(422);

    expect(WhatsappMensagem::count())->toBe(0);
});

it('envio confirmado continua gravando a bolha com o id da origem', function () {
    // A guarda do caminho feliz: a correção não pode transformar sucesso em erro.
    Http::fake([
        '*/message/sendText/*' => Http::response(
            ['key' => ['remoteJid' => '556791234567@s.whatsapp.net', 'id' => 'MSG-REAL-1']], 200
        ),
    ]);

    actingAs($this->marketing)
        ->postJson("/app/whatsapp/{$this->conversa->id}/enviar", ['corpo' => 'Oi'])
        ->assertOk();

    $mensagem = WhatsappMensagem::first();
    expect($mensagem->remote_message_id)->toBe('MSG-REAL-1');
    expect($mensagem->corpo)->toBe('Oi');
    expect($this->conversa->fresh()->ultima_mensagem_preview)->toBe('Oi');
});
