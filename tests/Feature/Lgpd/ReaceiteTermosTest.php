<?php

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

use function Pest\Laravel\actingAs;

uses(RefreshDatabase::class);

it('libera colaborador em dia mesmo quando o dono ainda precisa aceitar os termos', function () {
    config(['legal.terms_version' => '2.0', 'legal.privacy_version' => '2.0']);
    $owner = User::factory()->create(['terms_version' => '1.0', 'privacy_version' => '1.0']);
    $member = User::factory()->create(['terms_version' => '2.0', 'privacy_version' => '2.0']);
    $account = app(\App\Services\Accounts\AccountService::class)->ensureForOwner($owner)->account;
    \App\Models\AccountMember::create([
        'account_id' => $account->id,
        'user_id' => $member->id,
        'papel' => 'operador',
        'permissoes' => array_fill_keys(\App\Models\AccountMember::MODULOS, true),
    ]);

    actingAs($member)->get('/app/dashboard')->assertOk();
    actingAs($member)->get(route('app.reaceite.show'))->assertRedirect('/app/dashboard');
    actingAs($owner)->get('/app/dashboard')->assertRedirect(route('app.reaceite.show'));
    expect($owner->fresh()->terms_version)->toBe('1.0');
});

it('redireciona usuário com versão defasada para o re-aceite (full page)', function () {
    config(['legal.terms_version' => '2.0', 'legal.privacy_version' => '2.0']);
    $user = User::factory()->create(['terms_version' => '1.0', 'privacy_version' => '1.0']);

    actingAs($user)->get('/app/perfil/privacidade')
        ->assertRedirect(route('app.reaceite.show'));
});

it('deixa passar usuário com versões em dia', function () {
    config(['legal.terms_version' => '1.0', 'legal.privacy_version' => '1.0']);
    $user = User::factory()->create(['terms_version' => '1.0', 'privacy_version' => '1.0']);

    actingAs($user)->get('/app/perfil/privacidade')->assertOk();
});

it('não intercepta requisição AJAX do SPA mesmo com versão defasada', function () {
    config(['legal.terms_version' => '2.0', 'legal.privacy_version' => '2.0']);
    $user = User::factory()->create(['terms_version' => '1.0', 'privacy_version' => '1.0']);

    actingAs($user)->get('/app/perfil/privacidade', ['X-Requested-With' => 'XMLHttpRequest'])
        ->assertOk();
});

it('mostra o interstitial sem entrar em loop de redirect', function () {
    config(['legal.terms_version' => '2.0', 'legal.privacy_version' => '2.0']);
    $user = User::factory()->create(['terms_version' => '1.0', 'privacy_version' => '1.0']);

    actingAs($user)->get(route('app.reaceite.show'))
        ->assertOk()
        ->assertSee('Atualizamos');
});

it('aceitar atualiza versões, registra na trilha e libera o app', function () {
    config(['legal.terms_version' => '2.0', 'legal.privacy_version' => '2.0']);
    $user = User::factory()->create(['terms_version' => '1.0', 'privacy_version' => '1.0']);

    actingAs($user)->post(route('app.reaceite.aceitar'), ['documentos' => ['termos', 'privacidade']])
        ->assertRedirect('/app/dashboard');

    $user->refresh();
    expect($user->terms_version)->toBe('2.0');
    expect($user->privacy_version)->toBe('2.0');
    $this->assertDatabaseHas('consent_logs', [
        'user_id' => $user->id, 'tipo' => 'termos', 'acao' => 'aceite', 'versao' => '2.0',
    ]);
    $this->assertDatabaseHas('consent_logs', [
        'user_id' => $user->id, 'tipo' => 'privacidade', 'acao' => 'aceite', 'versao' => '2.0',
    ]);
});

it('aceitar exige confirmar a leitura de cada documento pendente', function () {
    config(['legal.terms_version' => '2.0', 'legal.privacy_version' => '2.0']);
    $user = User::factory()->create(['terms_version' => '1.0', 'privacy_version' => '1.0']);

    actingAs($user)->post(route('app.reaceite.aceitar'), [])
        ->assertSessionHasErrors('documentos');

    expect($user->fresh()->terms_version)->toBe('1.0');
});

it('recusa aceite parcial — meio aceite devolveria o titular ao interstitial', function () {
    config(['legal.terms_version' => '2.0', 'legal.privacy_version' => '2.0']);
    $user = User::factory()->create(['terms_version' => '1.0', 'privacy_version' => '1.0']);

    actingAs($user)->post(route('app.reaceite.aceitar'), ['documentos' => ['termos']])
        ->assertSessionHasErrors('documentos');

    // nada carimbado: ou aceita tudo o que está pendente, ou não aceita nada
    expect($user->fresh()->terms_version)->toBe('1.0');
});

it('o interstitial lê o documento no modal, sem mandar o titular pra rota pública', function () {
    config(['legal.terms_version' => '2.0', 'legal.privacy_version' => '2.0']);
    $user = User::factory()->create(['terms_version' => '1.0', 'privacy_version' => '1.0']);

    $html = actingAs($user)->get(route('app.reaceite.show'))->assertOk()->getContent();

    expect($html)->toContain('data-legal-abrir="termos"');
    expect($html)->toContain('data-legal-abrir="privacidade"');
    expect($html)->not->toMatch('/<a[^>]*href="'.preg_quote(route('termos'), '/').'"/');
});

it('mostra o que mudou na versão e faz do card inteiro o gatilho do leitor', function () {
    // "Atualizamos os termos" sem dizer o que mudou é pedido de assinatura em branco.
    // E o gatilho no card todo: o alvo óbvio do clique é o nome do documento, não um
    // botãozinho na ponta direita.
    config([
        'legal.terms_version' => '2.0',
        'legal.terms_novidades' => ['Cláusula de teste mudou de lugar.'],
    ]);
    $user = User::factory()->create(['terms_version' => '1.0', 'privacy_version' => config('legal.privacy_version')]);

    $html = actingAs($user)->get(route('app.reaceite.show'))->assertOk()->getContent();

    expect($html)->toContain('O que mudou');
    expect($html)->toContain('Cláusula de teste mudou de lugar.');
    expect($html)->toMatch('/data-legal-abrir="termos"[\s\S]{0,400}?role="button"/');
});

it('pede o aceite só do documento que ficou pra trás', function () {
    config(['legal.terms_version' => '2.0', 'legal.privacy_version' => '1.0']);
    $user = User::factory()->create(['terms_version' => '1.0', 'privacy_version' => '1.0']);

    $html = actingAs($user)->get(route('app.reaceite.show'))->assertOk()->getContent();

    expect($html)->toContain('data-legal-abrir="termos"');
    expect($html)->not->toContain('data-legal-abrir="privacidade"');

    actingAs($user)->post(route('app.reaceite.aceitar'), ['documentos' => ['termos']])
        ->assertRedirect('/app/dashboard');
});

it('quem já está em dia é mandado pro dashboard se cair no interstitial', function () {
    config(['legal.terms_version' => '1.0', 'legal.privacy_version' => '1.0']);
    $user = User::factory()->create(['terms_version' => '1.0', 'privacy_version' => '1.0']);

    actingAs($user)->get(route('app.reaceite.show'))->assertRedirect('/app/dashboard');
});
