<?php

use App\Models\User;
use App\Services\Whatsapp\EvolutionWhatsappService;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

function evolutionFalsaTela(): object
{
    $fake = new class extends EvolutionWhatsappService
    {
        public array $textos = [];

        public function __construct() {}

        public function enviarTexto(string $numero, string $texto): array
        {
            $this->textos[] = $texto;

            return ['ok' => true];
        }
    };
    app()->instance(EvolutionWhatsappService::class, $fake);

    return $fake;
}

function usuarioTravado(array $extra = []): User
{
    $user = User::factory()->celularNaoConfirmado()->create(['telefone' => '67999998888']);
    $user->forceFill(array_merge(['exige_celular_em' => now()], $extra))->save();

    return $user->fresh();
}

test('usuario sem exigencia navega normal', function () {
    $user = User::factory()->create();

    $this->actingAs($user)->get('/app/perfil')->assertOk();
});

test('exigido e nao confirmado redireciona para a verificacao', function () {
    $this->actingAs(usuarioTravado())->get('/app/perfil')
        ->assertRedirect('/app/verificar-contato?voltar='.urlencode('/app/perfil'));
});

test('ajax recebe 409 com redirect', function () {
    $this->actingAs(usuarioTravado())
        ->getJson('/app/perfil', ['X-Requested-With' => 'XMLHttpRequest'])
        ->assertStatus(409)
        ->assertJsonPath('redirect', '/app/verificar-contato');
});

test('tela de verificacao abre para o travado', function () {
    $this->actingAs(usuarioTravado())->get('/app/verificar-contato')
        ->assertOk()
        ->assertSee('Confirme seu celular');
});

test('rotas liberadas nao redirecionam', function () {
    $user = usuarioTravado();

    $this->actingAs($user)->postJson('/app/perfil/email/reenviar')->assertStatus(422); // e-mail já verificado, mas passou da trava
    $this->actingAs($user)->post('/logout')->assertRedirect();
});

test('impersonacao passa', function () {
    $this->actingAs(usuarioTravado())
        ->withSession(['impersonator_id' => 1])
        ->get('/app/perfil')
        ->assertOk();
});

test('fluxo completo libera', function () {
    $fake = evolutionFalsaTela();
    $user = usuarioTravado();

    $this->actingAs($user)->post('/app/verificar-contato/enviar')->assertRedirect();
    preg_match('/\b(\d{6})\b/', $fake->textos[0], $m);

    $this->actingAs($user)->post('/app/verificar-contato/conferir', ['codigo' => $m[1], 'voltar' => '/app/perfil'])
        ->assertRedirect('/app/perfil');

    $this->actingAs($user->fresh())->get('/app/perfil')->assertOk();
});

test('codigo errado volta com erro', function () {
    evolutionFalsaTela();
    $user = usuarioTravado();
    $this->actingAs($user)->post('/app/verificar-contato/enviar');

    $this->actingAs($user)->post('/app/verificar-contato/conferir', ['codigo' => 'abcdef'])
        ->assertSessionHasErrors('codigo');
});

test('suspeito confirmado no celular ainda trava ate email', function () {
    $user = User::factory()->unverified()->create(['telefone' => '67999998888']);
    $user->forceFill(['suspeita_em' => now(), 'telefone_verificado_em' => now()])->save();

    $this->actingAs($user->fresh())->get('/app/perfil')->assertRedirect();
    $this->actingAs($user->fresh())->get('/app/verificar-contato')->assertSee('Confirme seu e-mail');
});

test('trocar telefone zera a verificacao', function () {
    $user = User::factory()->create(['telefone' => '67999998888']);
    $user->forceFill(['telefone_verificado_em' => now()])->save();

    $this->actingAs($user)->patchJson('/app/perfil', ['name' => 'X', 'telefone' => '(67) 98888-7777'])->assertOk();

    expect($user->fresh()->telefone_verificado_em)->toBeNull();
});

test('mesmo telefone em outra mascara nao zera', function () {
    $user = User::factory()->create(['telefone' => '67999998888']);
    $user->forceFill(['telefone_verificado_em' => now()])->save();

    $this->actingAs($user)->patchJson('/app/perfil', ['name' => 'X', 'telefone' => '(67) 99999-8888'])->assertOk();

    expect($user->fresh()->telefone_verificado_em)->not->toBeNull();
});

test('trocar numero na tela exige celular e zera', function () {
    $user = usuarioTravado(['telefone_verificado_em' => null]);

    $this->actingAs($user)->post('/app/verificar-contato/telefone', ['telefone' => '(67) 3333-4444'])
        ->assertSessionHasErrors('telefone');
    $this->actingAs($user)->post('/app/verificar-contato/telefone', ['telefone' => '(67) 98888-7777'])
        ->assertRedirect();

    expect($user->fresh()->telefone)->toBe('67988887777');
});

test('voltar externo e ignorado', function () {
    $fake = evolutionFalsaTela();
    $user = usuarioTravado();
    $this->actingAs($user)->post('/app/verificar-contato/enviar');
    preg_match('/\b(\d{6})\b/', $fake->textos[0], $m);

    $this->actingAs($user)->post('/app/verificar-contato/conferir', ['codigo' => $m[1], 'voltar' => 'https://malicioso.example/app/x'])
        ->assertRedirect('/app/dashboard');
});

test('membro de leitura consegue enviar o codigo', function () {
    $fake = evolutionFalsaTela();
    $dono = User::factory()->create();
    // `ensureForOwner` devolve o AccountMember; o id dele só coincide com o da conta num banco novo.
    $account = app(\App\Services\Accounts\AccountService::class)->ensureForOwner($dono)->account;
    $membro = usuarioTravado();
    \App\Models\AccountMember::create([
        'account_id' => $account->id,
        'user_id' => $membro->id,
        'papel' => 'leitura',
        'permissoes' => \App\Models\AccountMember::permissoesPadrao('leitura'),
        'entrou_em' => now(),
    ]);

    $this->actingAs($membro)->from('/app/verificar-contato')->post('/app/verificar-contato/enviar')
        ->assertRedirect('/app/verificar-contato');
    expect($fake->textos)->toHaveCount(1);
});

test('admin travado ainda alcanca o painel admin', function () {
    $admin = usuarioTravado(['is_admin' => true]);

    $this->actingAs($admin)->get("/app/admin/usuarios/{$admin->id}")->assertOk();
    $this->actingAs($admin)->get('/app/perfil')->assertRedirect();
});

test('sem numero valido e levado a informar o celular e depois segue', function () {
    $user = User::factory()->celularNaoConfirmado()->create(['telefone' => '']);

    $this->actingAs($user)->get('/app/perfil')->assertRedirect();
    $this->actingAs($user)->get('/app/verificar-contato')->assertOk()->assertSee('Informe seu celular');

    $this->actingAs($user)->post('/app/verificar-contato/telefone', ['telefone' => '(67) 98888-7777'])->assertRedirect();
    $this->actingAs($user->fresh())->get('/app/perfil')->assertOk();
});

test('enviar e conferir respondem json para o modal', function () {
    $fake = evolutionFalsaTela();
    $user = User::factory()->celularNaoConfirmado()->create(['telefone' => '67999998888']);

    $this->actingAs($user)->postJson('/app/verificar-contato/enviar')
        ->assertOk()->assertJsonPath('success', true)->assertJsonPath('reenvio_em', 60);
    preg_match('/\b(\d{6})\b/', $fake->textos[0], $m);

    $this->actingAs($user)->postJson('/app/verificar-contato/conferir', ['codigo' => $m[1] === '000000' ? '111111' : '000000'])
        ->assertStatus(422)->assertJsonPath('success', false);
    $this->actingAs($user)->postJson('/app/verificar-contato/conferir', ['codigo' => $m[1]])
        ->assertOk()->assertJsonPath('success', true);

    expect($user->fresh()->telefone_verificado_em)->not->toBeNull();
});

test('envio recusado responde json com a mensagem', function () {
    evolutionFalsaTela();
    $user = User::factory()->celularNaoConfirmado()->create(['telefone' => '67999998888']);
    $this->actingAs($user)->postJson('/app/verificar-contato/enviar')->assertOk();

    $this->actingAs($user)->postJson('/app/verificar-contato/enviar')
        ->assertStatus(422)->assertJsonPath('success', false);
});

test('aviso com prazo aparece para quem nao confirmou', function () {
    config(['verificacao_celular.prazo' => '2026-12-05']);
    $user = User::factory()->celularNaoConfirmado()->create(['telefone' => '67999998888']);

    $this->actingAs($user)->get('/app/perfil')
        ->assertOk()
        ->assertSee('Confirme seu WhatsApp até 05/12/2026')
        ->assertSee('data-abrir-confirmar-whatsapp', false)
        ->assertSee('id="modal-confirmar-whatsapp"', false);
});

test('aviso some para quem confirmou', function () {
    $this->actingAs(User::factory()->create())->get('/app/perfil')
        ->assertOk()
        ->assertDontSee('Confirme seu WhatsApp até')
        ->assertDontSee('id="modal-confirmar-whatsapp"', false);
});

test('telefone so com digitos e aceito e salvo como digitos', function () {
    $user = User::factory()->celularNaoConfirmado()->create(['telefone' => '']);

    $this->actingAs($user)->post('/app/verificar-contato/telefone', ['telefone' => '67988887777'])->assertSessionHasNoErrors();

    expect($user->fresh()->telefone)->toBe('67988887777');
});

test('tela usa as caixas de codigo e a mascara de telefone', function () {
    $user = User::factory()->celularNaoConfirmado()->create(['telefone' => '']);

    $this->actingAs($user)->get('/app/verificar-contato')
        ->assertSee('js/verificacao-contato.js', false)
        ->assertSee('data-mascara-telefone', false);
});

test('perfil grava telefone so com digitos', function () {
    $user = User::factory()->create();

    $this->actingAs($user)->patchJson('/app/perfil', ['name' => 'X', 'telefone' => '(67) 98888-7777'])->assertOk();

    expect($user->fresh()->telefone)->toBe('67988887777');
});

test('telefone do perfil usa a mascara', function () {
    $this->actingAs(User::factory()->create())->get('/app/perfil')
        ->assertOk()
        ->assertSee('id="perfil-telefone"', false)
        ->assertSee('data-mascara-telefone', false)
        ->assertSee('js/verificacao-contato.js', false);
});

test('perfil tem bloco do whatsapp com selo', function () {
    $this->actingAs(User::factory()->create(['telefone' => '67999998888']))->get('/app/perfil')
        ->assertSee('data-whatsapp-selo', false)
        ->assertSee('Confirmado')
        ->assertSee('(67) 99999-8888');

    $this->actingAs(User::factory()->celularNaoConfirmado()->create(['telefone' => '67999998888']))->get('/app/perfil')
        ->assertSee('Não confirmado')
        ->assertSee('Confirmar WhatsApp');
});
