<?php

// tests/Feature/Marketing/DisparoRotasTest.php
//
// As duas portas do mutirão e o envio direto da ficha (que tira o vai-e-vem até a aba WhatsApp).
use App\Jobs\EnviarBoasVindasLeadJob;
use App\Models\ContatoMarketing;
use App\Models\User;
use App\Models\WhatsappConversa;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;

use function Pest\Laravel\actingAs;

uses(RefreshDatabase::class);

beforeEach(function () {
    config([
        'services.evolution.base_url' => 'http://evolution-api:8080',
        'services.evolution.instance' => 'Instancia Teste',
        'services.evolution.api_key' => 'chave-de-teste',
        'marketing.disparo.teto_lote' => 50,
    ]);

    $this->marketing = User::factory()->create(['perfil' => User::PERFIL_MARKETING, 'is_admin' => false]);

    $this->lead = User::factory()->create([
        'is_admin' => false,
        'perfil' => User::PERFIL_CLIENTE,
        'name' => 'Joana',
        'sobrenome' => 'Prado',
        'telefone' => '(67) 99123-4567',
    ]);
});

it('a prévia mostra quem recebe, com o texto de cada um', function () {
    // Confirmação com nome e texto na tela é o que impede disparar às cegas — e, num lote, o
    // erro que ninguém vê é o caro.
    $resposta = actingAs($this->marketing)
        ->postJson('/app/marketing/disparo/previa', ['leads' => [$this->lead->id]])
        ->assertOk();

    expect($resposta->json('enviaveis'))->toHaveCount(1);
    expect($resposta->json('enviaveis.0.nome'))->toBe('Joana Prado');
    expect($resposta->json('enviaveis.0.texto'))->toContain('Joana');
    expect($resposta->json('pulados'))->toBe([]);
});

it('a prévia diz quem fica de fora e por quê', function () {
    $semTelefone = User::factory()->create([
        'is_admin' => false, 'perfil' => User::PERFIL_CLIENTE, 'name' => 'Sem', 'telefone' => '',
    ]);

    $resposta = actingAs($this->marketing)
        ->postJson('/app/marketing/disparo/previa', ['leads' => [$this->lead->id, $semTelefone->id]])
        ->assertOk();

    expect($resposta->json('enviaveis'))->toHaveCount(1);
    expect($resposta->json('pulados.0.motivo'))->toBe('sem telefone');
});

it('a prévia não envia nada', function () {
    Queue::fake();
    Http::fake();

    actingAs($this->marketing)->postJson('/app/marketing/disparo/previa', ['leads' => [$this->lead->id]]);

    Queue::assertNothingPushed();
    Http::assertNothingSent();
});

it('disparar agenda os envios e devolve a conta', function () {
    Queue::fake();

    $resposta = actingAs($this->marketing)
        ->postJson('/app/marketing/disparo', ['leads' => [$this->lead->id]])
        ->assertOk();

    Queue::assertPushed(EnviarBoasVindasLeadJob::class, 1);
    expect($resposta->json('agendados'))->toBe(1);
});

it('quem não é do marketing não dispara lote nenhum', function () {
    // A fronteira é a mesma do painel: `EnsureMarketing`. Sem ela, qualquer conta logada mandaria
    // mensagem pelo número da empresa.
    Queue::fake();

    $qualquer = User::factory()->create(['is_admin' => false, 'perfil' => User::PERFIL_CLIENTE]);

    actingAs($qualquer)
        ->postJson('/app/marketing/disparo', ['leads' => [$this->lead->id]])
        ->assertForbidden();

    Queue::assertNothingPushed();
});

it('recusa lote sem nenhum lead', function () {
    Queue::fake();

    actingAs($this->marketing)
        ->postJson('/app/marketing/disparo', ['leads' => []])
        ->assertStatus(422);

    Queue::assertNothingPushed();
});

it('a ficha manda a boas-vindas sem sair do marketing', function () {
    // Parte 1 do pedido: hoje o botão leva para a aba WhatsApp e volta. Com resposta JSON, a
    // ficha envia no lugar e a fila anda para o próximo.
    Http::fake([
        '*/message/sendText/*' => Http::response(['key' => ['remoteJid' => '911223344@lid', 'id' => 'M-F1']], 200),
    ]);

    $resposta = actingAs($this->marketing)
        ->postJson("/app/whatsapp/lead/{$this->lead->id}/iniciar", ['corpo' => 'Olá, Joana!'])
        ->assertOk();

    expect($resposta->json('conversa_id'))->toBe(WhatsappConversa::first()->id);
    expect(ContatoMarketing::where('user_id', $this->lead->id)->count())->toBe(1);
});

it('a ficha avisa em JSON quando a pessoa já foi abordada, sem reenviar', function () {
    Http::fake([
        '*/message/sendText/*' => Http::response(['key' => ['remoteJid' => '911223344@lid', 'id' => 'M-F1']], 200),
    ]);

    actingAs($this->marketing)->postJson("/app/whatsapp/lead/{$this->lead->id}/iniciar", ['corpo' => 'Primeira']);

    $segunda = actingAs($this->marketing)
        ->postJson("/app/whatsapp/lead/{$this->lead->id}/iniciar", ['corpo' => 'Segunda'])
        ->assertOk();

    expect($segunda->json('ja_existia'))->toBeTrue();
    Http::assertSentCount(1);
});
