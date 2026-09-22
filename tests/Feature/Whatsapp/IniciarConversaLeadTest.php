<?php

// tests/Feature/Whatsapp/IniciarConversaLeadTest.php
use App\Models\ContatoMarketing;
use App\Models\User;
use App\Models\WhatsappConversa;
use App\Models\WhatsappMensagem;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;

use function Pest\Laravel\actingAs;

uses(RefreshDatabase::class);

beforeEach(function () {
    // `base_url` explícito: sem ele o `Http::baseUrl('')` do EvolutionWhatsappService monta uma
    // URL relativa e o `Http::fake` não casa padrão nenhum.
    config([
        'services.evolution.base_url' => 'http://evolution-api:8080',
        'services.evolution.instance' => 'Instancia Teste',
        'services.evolution.api_key' => 'chave-de-teste',
    ]);

    $this->marketing = User::factory()->create(['perfil' => User::PERFIL_MARKETING, 'is_admin' => false]);

    $this->lead = User::factory()->create([
        'is_admin' => false,
        'perfil' => User::PERFIL_CLIENTE,
        'name' => 'Joana',
        'sobrenome' => 'Prado',
        'telefone' => '(67) 99984-4366',
    ]);
});

/** A Evolution responde com o jid que ELA normalizou — é ele que vira `remote_jid`. */
function respostaEvolution(string $jid = '5567999844366@s.whatsapp.net', string $id = 'MSG-1'): void
{
    Http::fake([
        '*/message/sendText/*' => Http::response(['key' => ['remoteJid' => $jid, 'id' => $id]], 200),
    ]);
}

it('envia a primeira mensagem, cria a conversa e registra o contato', function () {
    respostaEvolution();

    actingAs($this->marketing)
        ->post("/app/whatsapp/lead/{$this->lead->id}/iniciar", ['corpo' => 'Oi Joana, aqui é a equipe OficialData.'])
        ->assertRedirect();

    $conversa = WhatsappConversa::first();

    expect($conversa)->not->toBeNull();
    expect($conversa->remote_jid)->toBe('5567999844366@s.whatsapp.net');
    expect($conversa->lead_user_id)->toBe($this->lead->id);
    expect($conversa->telefone_e164)->toBe('67999844366');
    expect($conversa->atribuido_a)->toBe($this->marketing->id);
    expect((int) $conversa->nao_lidas)->toBe(0);

    $mensagem = WhatsappMensagem::first();
    expect($mensagem->corpo)->toBe('Oi Joana, aqui é a equipe OficialData.');
    expect($mensagem->direcao)->toBe('enviada');
    expect((bool) $mensagem->from_me)->toBeTrue();
    expect($mensagem->enviada_por)->toBe($this->marketing->id);

    $contato = ContatoMarketing::first();
    expect($contato->user_id)->toBe($this->lead->id);
    expect($contato->canal)->toBe('whatsapp');
    expect($contato->resultado)->toBe('pendente');
    expect($contato->autor_id)->toBe($this->marketing->id);
    expect($contato->proximo_contato_em)->toBeNull();
});

it('reusa a conversa existente em vez de abrir uma segunda para a mesma pessoa', function () {
    // Sequência de 2 respostas: mesmo jid (é ele que decide a conversa), `id` diferente — a
    // Evolution nunca repete o id de mensagem, e `whatsapp_mensagens` tem unique
    // `(whatsapp_conversa_id, remote_message_id)`; reenviar o mesmo id faria o 2º insert colidir.
    // Um segundo `Http::fake()` não SUBSTITUI o primeiro stub (o cliente resolve pelo primeiro
    // padrão que casar, então o registro mais novo nunca seria consultado) — por isso a sequência
    // num `fake()` só.
    Http::fake([
        '*/message/sendText/*' => Http::sequence()
            ->push(['key' => ['remoteJid' => '5567999844366@s.whatsapp.net', 'id' => 'MSG-1']], 200)
            ->push(['key' => ['remoteJid' => '5567999844366@s.whatsapp.net', 'id' => 'MSG-2']], 200),
    ]);

    actingAs($this->marketing)->post("/app/whatsapp/lead/{$this->lead->id}/iniciar", ['corpo' => 'Primeira']);
    actingAs($this->marketing)->post("/app/whatsapp/lead/{$this->lead->id}/iniciar", ['corpo' => 'Segunda']);

    expect(WhatsappConversa::count())->toBe(1);
    expect(WhatsappMensagem::count())->toBe(2);
});

it('não persiste nada quando o envio não é confirmado pela origem', function () {
    // Sem `key.remoteJid` não há como saber em que conversa a mensagem caiu — gravar um jid
    // montado por nós criaria uma conversa órfã que o webhook jamais casaria.
    Http::fake(['*/message/sendText/*' => Http::response(['status' => 'error'], 500)]);

    actingAs($this->marketing)
        ->post("/app/whatsapp/lead/{$this->lead->id}/iniciar", ['corpo' => 'Oi'])
        ->assertSessionHasErrors('corpo');

    expect(WhatsappConversa::count())->toBe(0);
    expect(WhatsappMensagem::count())->toBe(0);
    expect(ContatoMarketing::count())->toBe(0);
});

it('recusa lead sem telefone em forma brasileira e não chama a origem', function () {
    Http::fake();

    $semTelefone = User::factory()->create([
        'is_admin' => false,
        'perfil' => User::PERFIL_CLIENTE,
        'telefone' => '123',
    ]);

    actingAs($this->marketing)
        ->post("/app/whatsapp/lead/{$semTelefone->id}/iniciar", ['corpo' => 'Oi'])
        ->assertSessionHasErrors('corpo');

    Http::assertNothingSent();
    expect(WhatsappConversa::count())->toBe(0);
});

it('agente de whatsapp sem perfil de marketing não abre conversa com lead', function () {
    // `EnsureWhatsappAcesso` é mais largo que `EnsureMarketing`: cobre override por
    // `whatsapp_agentes`. Quem não pode ver a ficha do lead não pode abordá-lo.
    Http::fake();

    $agente = User::factory()->create(['is_admin' => false, 'perfil' => User::PERFIL_CLIENTE]);
    \App\Models\WhatsappAgente::create(['user_id' => $agente->id, 'ativo' => true]);

    actingAs($agente)
        ->post("/app/whatsapp/lead/{$this->lead->id}/iniciar", ['corpo' => 'Oi'])
        ->assertForbidden();

    Http::assertNothingSent();
});

it('responde 404 para lead que o marketing não pode ver', function () {
    Http::fake();

    $operador = User::factory()->create(['is_admin' => true]);

    actingAs($this->marketing)
        ->post("/app/whatsapp/lead/{$operador->id}/iniciar", ['corpo' => 'Oi'])
        ->assertNotFound();
});
