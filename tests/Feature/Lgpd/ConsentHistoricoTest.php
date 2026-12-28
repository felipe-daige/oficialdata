<?php

use App\Models\ConsentLog;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

use function Pest\Laravel\actingAs;

uses(RefreshDatabase::class);

it('mostra o histórico de consentimentos no centro de privacidade', function () {
    $user = User::factory()->create();
    ConsentLog::create([
        'user_id' => $user->id,
        'tipo' => 'marketing',
        'acao' => 'revogacao',
        'valor' => false,
        'created_at' => now(),
    ]);

    actingAs($user)->get('/app/perfil/privacidade')
        ->assertOk()
        ->assertSee('Histórico de consentimentos')
        ->assertSee('Revogação');
});

it('mostra a seção de histórico com estado vazio explicado quando não há eventos', function () {
    // A seção sumia por completo quando a trilha estava vazia, e o titular ficava sem saber se
    // não havia eventos ou se o produto não registra nada. Some o silêncio, fica a explicação.
    $user = User::factory()->create();

    actingAs($user)->get('/app/perfil/privacidade')
        ->assertOk()
        ->assertSee('Histórico de consentimentos')
        ->assertSee('Nenhum evento registrado ainda');
});

it('inclui a trilha de consentimento no export DSAR', function () {
    $user = User::factory()->create();
    ConsentLog::create([
        'user_id' => $user->id,
        'tipo' => 'termos',
        'acao' => 'aceite',
        'versao' => '1.0',
        'created_at' => now(),
    ]);

    $response = actingAs($user)->get('/app/privacidade/exportar')->assertOk();
    $payload = json_decode($response->getContent(), true);

    expect($payload)->toHaveKey('trilha_consentimento');
    expect(collect($payload['trilha_consentimento'])->pluck('tipo'))->toContain('termos');
});

it('inclui no export só os atendimentos do Suporte abertos pelo titular', function () {
    $user = User::factory()->create();
    $outro = User::factory()->create();
    foreach ([[$user, 'Meu pedido'], [$outro, 'Pedido alheio']] as [$autor, $assunto]) {
        $item = \App\Models\SuporteAtendimento::create(['user_id' => $autor->id, 'titular_id' => $user->id,
            'categoria' => 'duvida', 'assunto' => $assunto, 'status' => 'respondemos']);
        $item->mensagens()->create(['autor_id' => $autor->id, 'texto' => 'Pergunta', 'anexo' => 'privado/caminho.pdf', 'anexo_nome' => 'print.pdf']);
        $item->mensagens()->create(['equipe' => true, 'texto' => 'Resposta']);
    }

    $resposta = actingAs($user)->get('/app/privacidade/exportar')->assertOk()->assertDontSee('caminho.pdf');
    expect($resposta->json('atendimentos_suporte'))->toHaveCount(1)
        ->and($resposta->json('atendimentos_suporte.0.assunto'))->toBe('Meu pedido')
        ->and($resposta->json('atendimentos_suporte.0.mensagens.*.autor'))->toBe(['Titular', 'Equipe OficialData'])
        ->and($resposta->json('atendimentos_suporte.0.mensagens.0.anexo'))->toBe('print.pdf');
});
