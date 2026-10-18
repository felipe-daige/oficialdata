<?php

// tests/Feature/Whatsapp/PerfilContatoTest.php
use App\Models\User;
use App\Models\WhatsappConversa;
use App\Models\WhatsappMensagem;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;

use function Pest\Laravel\actingAs;

uses(RefreshDatabase::class);

beforeEach(function () {
    Http::preventStrayRequests();
    config([
        'services.evolution.base_url' => 'http://evolution-api:8080',
        'services.evolution.api_key' => 'test-key',
        'services.evolution.instance' => 'Instancia Teste',
        'services.evolution.webhook_secret' => 'segredo-teste',
    ]);

    $this->admin = User::factory()->create(['is_admin' => true]);
});

it('devolve nome, foto e status do contato via Evolution e persiste a foto', function () {
    Http::fake([
        '*/chat/fetchProfile/*' => Http::response([
            'wuid' => '5511999999999@s.whatsapp.net',
            'name' => 'Maria Teste',
            'numberExists' => true,
            'picture' => 'https://exemplo.com/foto.jpg',
            'status' => ['status' => 'Disponível'],
            'isBusiness' => false,
        ], 200),
    ]);

    $conversa = WhatsappConversa::create([
        'instance' => 'Instancia Teste',
        'remote_jid' => '5511999999999@s.whatsapp.net',
        'telefone_e164' => '5511999999999',
        'nome_perfil' => 'Maria Teste',
        'canal' => 'comercial',
        'status' => 'aberta',
    ]);

    actingAs($this->admin)
        ->getJson("/app/whatsapp/{$conversa->id}/perfil")
        ->assertOk()
        ->assertJson([
            'nome' => 'Maria Teste',
            'foto_url' => 'https://exemplo.com/foto.jpg',
            'status' => 'Disponível',
            'is_business' => false,
            'telefone' => '(11) 99999-9999',
        ]);

    expect($conversa->refresh()->foto_perfil_url)->toBe('https://exemplo.com/foto.jpg');
});

it('contato sem foto/nome na Evolution cai no que já está salvo', function () {
    Http::fake([
        '*/chat/findContacts/*' => Http::response([], 200),
        '*/chat/fetchProfile/*' => Http::response([
            'wuid' => '33286130807031@lid',
            'numberExists' => true,
            'picture' => null,
            'status' => ['status' => ''],
            'isBusiness' => false,
        ], 200),
    ]);

    $conversa = WhatsappConversa::create([
        'instance' => 'Instancia Teste',
        'remote_jid' => '33286130807031@lid',
        'telefone_e164' => null,
        'nome_perfil' => null,
        'canal' => 'comercial',
        'status' => 'aberta',
    ]);

    actingAs($this->admin)
        ->getJson("/app/whatsapp/{$conversa->id}/perfil")
        ->assertOk()
        ->assertJson([
            'nome' => null,
            'foto_url' => null,
            'telefone' => null,
        ]);
});

it('conta comercial traz endereço, site, e-mail, categoria e horário', function () {
    Http::fake([
        '*/chat/findContacts/*' => Http::response([], 200),
        '*/chat/fetchProfile/*' => Http::response([
            'name' => 'Thiago Ravenno',
            'numberExists' => true,
            'picture' => 'https://exemplo.com/foto.jpg',
            'status' => ['status' => ''],
            'isBusiness' => true,
        ], 200),
        '*/chat/fetchBusinessProfile/*' => Http::response([
            'isBusiness' => true,
            'description' => 'Empresário do Mercado Imobiliário | CRECI-BA 34.464',
            'address' => 'Rua Pedro de Camargo Neves, 759, Pirassununga SP',
            'website' => ['https://www.chapadahouse.com.br'],
            'email' => 'thiago@exemplo.com',
            'category' => 'Real Estate Service',
            'business_hours' => [
                'timezone' => 'America/Bahia',
                'business_config' => [
                    ['day_of_week' => 'mon', 'mode' => 'specific_hours', 'open_time' => '540', 'close_time' => '1080'],
                    ['day_of_week' => 'tue', 'mode' => 'specific_hours', 'open_time' => '540', 'close_time' => '1080'],
                ],
            ],
        ], 200),
    ]);

    $conversa = WhatsappConversa::create([
        'instance' => 'Instancia Teste',
        'remote_jid' => '233526565810372@lid',
        'canal' => 'comercial',
        'status' => 'aberta',
    ]);

    actingAs($this->admin)
        ->getJson("/app/whatsapp/{$conversa->id}/perfil")
        ->assertOk()
        ->assertJson([
            'is_business' => true,
            'comercial' => [
                'descricao' => 'Empresário do Mercado Imobiliário | CRECI-BA 34.464',
                'endereco' => 'Rua Pedro de Camargo Neves, 759, Pirassununga SP',
                'site' => 'https://www.chapadahouse.com.br',
                'email' => 'thiago@exemplo.com',
                'categoria' => 'Real Estate Service',
                'horarios' => ['Seg a Ter · 09:00 às 18:00'],
            ],
        ]);
});

it('contato comum não chama o perfil comercial', function () {
    Http::fake([
        '*/chat/fetchProfile/*' => Http::response([
            'name' => 'Pessoa Comum',
            'numberExists' => true,
            'picture' => null,
            'status' => ['status' => 'Disponível'],
            'isBusiness' => false,
        ], 200),
        '*/chat/fetchBusinessProfile/*' => Http::response(['isBusiness' => false], 200),
    ]);

    $conversa = WhatsappConversa::create([
        'instance' => 'Instancia Teste',
        'remote_jid' => '5511999998888@s.whatsapp.net',
        'telefone_e164' => '5511999998888',
        'canal' => 'comercial',
        'status' => 'aberta',
    ]);

    actingAs($this->admin)
        ->getJson("/app/whatsapp/{$conversa->id}/perfil")
        ->assertOk()
        ->assertJson([
            'nome' => 'Pessoa Comum',
            'status' => 'Disponível',
            'is_business' => false,
            'comercial' => null,
        ]);

    // Fonte é paga em latência, não em dinheiro — mas contato comum não tem perfil comercial
    // nenhum pra buscar, e a chamada só atrasaria a abertura do modal.
    Http::assertNotSent(fn ($req) => str_contains($req->url(), 'fetchBusinessProfile'));
});

it('descobre o telefone de um contato @lid pelo gêmeo da agenda e persiste', function () {
    Http::fake([
        '*/chat/fetchProfile/*' => Http::response([
            'name' => 'Thiago Ravenno',
            'numberExists' => true,
            'picture' => 'https://pps.whatsapp.net/v/t61/638469039_895589659976175_1018171866711913010_n.jpg?oh=abc',
            'status' => ['status' => ''],
            'isBusiness' => false,
        ], 200),
        '*/chat/findContacts/*' => Http::response([
            [
                'remoteJid' => '233526565810372@lid',
                'pushName' => 'Thiago Ravenno',
                'profilePicUrl' => 'https://pps.whatsapp.net/v/t61/638469039_895589659976175_1018171866711913010_n.jpg?oh=xyz',
            ],
            [
                'remoteJid' => '557598942865@s.whatsapp.net',
                'pushName' => 'Thiago Ravenno',
                'profilePicUrl' => 'https://pps.whatsapp.net/v/t61/638469039_895589659976175_1018171866711913010_n.jpg?oh=outro',
            ],
        ], 200),
    ]);

    $conversa = WhatsappConversa::create([
        'instance' => 'Instancia Teste',
        'remote_jid' => '233526565810372@lid',
        'telefone_e164' => null,
        'canal' => 'comercial',
        'status' => 'aberta',
    ]);

    actingAs($this->admin)
        ->getJson("/app/whatsapp/{$conversa->id}/perfil")
        ->assertOk()
        ->assertJson(['telefone' => '(75) 99894-2865']);

    expect($conversa->refresh()->telefone_e164)->toBe('75998942865');
});

it('não chuta telefone quando a agenda tem mais de um candidato', function () {
    Http::fake([
        '*/chat/fetchProfile/*' => Http::response([
            'name' => 'Nome Repetido',
            'numberExists' => true,
            'picture' => null,
            'status' => ['status' => ''],
            'isBusiness' => false,
        ], 200),
        '*/chat/findContacts/*' => Http::response([
            ['remoteJid' => '111111111111111@lid', 'pushName' => 'Nome Repetido', 'profilePicUrl' => null],
            ['remoteJid' => '5511911111111@s.whatsapp.net', 'pushName' => 'Nome Repetido', 'profilePicUrl' => null],
            ['remoteJid' => '5511922222222@s.whatsapp.net', 'pushName' => 'Nome Repetido', 'profilePicUrl' => null],
        ], 200),
    ]);

    $conversa = WhatsappConversa::create([
        'instance' => 'Instancia Teste',
        'remote_jid' => '111111111111111@lid',
        'telefone_e164' => null,
        'canal' => 'comercial',
        'status' => 'aberta',
    ]);

    actingAs($this->admin)
        ->getJson("/app/whatsapp/{$conversa->id}/perfil")
        ->assertOk()
        ->assertJson(['telefone' => null]);

    expect($conversa->refresh()->telefone_e164)->toBeNull();
});

it('resposta dada pelo celular fica com o dono do aparelho', function () {
    $felipe = User::factory()->create(['email' => 'dono@exemplo.com', 'is_admin' => true]);
    config(['services.evolution.dono_telefone_email' => 'dono@exemplo.com']);

    Http::fake(['*' => Http::response([], 200)]);

    $payload = [
        'event' => 'messages.upsert',
        'instance' => 'Instancia Teste',
        'data' => [
            'key' => ['id' => 'MSG-CEL', 'remoteJid' => '5511966665555@s.whatsapp.net', 'fromMe' => true],
            'message' => ['conversation' => 'respondi pelo aparelho'],
            'pushName' => 'Contato X',
        ],
    ];

    $this->postJson('/api/whatsapp/webhook/segredo-teste', $payload)->assertOk();

    $conversa = WhatsappConversa::where('remote_jid', '5511966665555@s.whatsapp.net')->first();

    expect($conversa->atribuido_a)->toBe($felipe->id);
    expect(WhatsappMensagem::where('remote_message_id', 'MSG-CEL')->value('enviada_por'))->toBe($felipe->id);
});

it('resposta pelo celular não rouba conversa que já tem dono', function () {
    $felipe = User::factory()->create(['email' => 'dono@exemplo.com', 'is_admin' => true]);
    $outroAgente = User::factory()->create(['is_admin' => true]);
    config(['services.evolution.dono_telefone_email' => 'dono@exemplo.com']);

    Http::fake(['*' => Http::response([], 200)]);

    $conversa = WhatsappConversa::create([
        'instance' => 'Instancia Teste',
        'remote_jid' => '5511955554444@s.whatsapp.net',
        'telefone_e164' => '5511955554444',
        'atribuido_a' => $outroAgente->id,
        'canal' => 'comercial',
        'status' => 'aberta',
    ]);

    $this->postJson('/api/whatsapp/webhook/segredo-teste', [
        'event' => 'messages.upsert',
        'instance' => 'Instancia Teste',
        'data' => [
            'key' => ['id' => 'MSG-CEL-2', 'remoteJid' => '5511955554444@s.whatsapp.net', 'fromMe' => true],
            'message' => ['conversation' => 'oi'],
        ],
    ])->assertOk();

    expect($conversa->refresh()->atribuido_a)->toBe($outroAgente->id);
});

it('sem dono do aparelho configurado a conversa segue sem dono', function () {
    config(['services.evolution.dono_telefone_email' => null]);

    Http::fake(['*' => Http::response([], 200)]);

    $this->postJson('/api/whatsapp/webhook/segredo-teste', [
        'event' => 'messages.upsert',
        'instance' => 'Instancia Teste',
        'data' => [
            'key' => ['id' => 'MSG-CEL-3', 'remoteJid' => '5511944443333@s.whatsapp.net', 'fromMe' => true],
            'message' => ['conversation' => 'oi'],
        ],
    ])->assertOk();

    expect(WhatsappConversa::where('remote_jid', '5511944443333@s.whatsapp.net')->value('atribuido_a'))->toBeNull();
});

it('quem não tem acesso ao whatsapp recebe 403 ao pedir o perfil', function () {
    $conversa = WhatsappConversa::create([
        'instance' => 'Instancia Teste',
        'remote_jid' => '5511999999999@s.whatsapp.net',
        'telefone_e164' => '5511999999999',
        'canal' => 'comercial',
        'status' => 'aberta',
    ]);

    $cliente = User::factory()->create(['is_admin' => false]);

    actingAs($cliente)->getJson("/app/whatsapp/{$conversa->id}/perfil")->assertForbidden();
});

it('webhook de mensagem nova enriquece nome e foto quando o pushName vem vazio', function () {
    Http::fake([
        '*/chat/fetchProfile/*' => Http::response([
            'name' => 'Contato Novo',
            'numberExists' => true,
            'picture' => 'https://exemplo.com/novo.jpg',
            'status' => ['status' => ''],
            'isBusiness' => false,
        ], 200),
    ]);

    $payload = [
        'event' => 'messages.upsert',
        'instance' => 'Instancia Teste',
        'data' => [
            'key' => ['id' => 'MSG1', 'remoteJid' => '5511988887777@s.whatsapp.net', 'fromMe' => false],
            'message' => ['conversation' => 'Oi'],
        ],
    ];

    $this->postJson('/api/whatsapp/webhook/segredo-teste', $payload)->assertOk();

    $conversa = WhatsappConversa::where('remote_jid', '5511988887777@s.whatsapp.net')->first();

    expect($conversa)->not->toBeNull();
    expect($conversa->nome_perfil)->toBe('Contato Novo');
    expect($conversa->foto_perfil_url)->toBe('https://exemplo.com/novo.jpg');
});

it('webhook não sobrescreve pushName já presente com o resultado da Evolution', function () {
    Http::fake([
        '*/chat/fetchProfile/*' => Http::response([
            'name' => 'Nome Da Evolution',
            'numberExists' => true,
            'picture' => 'https://exemplo.com/evolution.jpg',
            'status' => ['status' => ''],
            'isBusiness' => false,
        ], 200),
    ]);

    $payload = [
        'event' => 'messages.upsert',
        'instance' => 'Instancia Teste',
        'data' => [
            'key' => ['id' => 'MSG2', 'remoteJid' => '5511977776666@s.whatsapp.net', 'fromMe' => false],
            'message' => ['conversation' => 'Oi'],
            'pushName' => 'Nome Do PushName',
        ],
    ];

    $this->postJson('/api/whatsapp/webhook/segredo-teste', $payload)->assertOk();

    $conversa = WhatsappConversa::where('remote_jid', '5511977776666@s.whatsapp.net')->first();

    expect($conversa->nome_perfil)->toBe('Nome Do PushName');
    expect($conversa->foto_perfil_url)->toBe('https://exemplo.com/evolution.jpg');
});
