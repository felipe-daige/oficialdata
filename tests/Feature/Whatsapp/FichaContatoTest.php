<?php

// tests/Feature/Whatsapp/FichaContatoTest.php
use App\Models\Cliente;
use App\Models\User;
use App\Models\WhatsappConversa;
use Illuminate\Foundation\Testing\RefreshDatabase;

use function Pest\Laravel\actingAs;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->admin = User::factory()->create(['is_admin' => true]);

    $this->conversa = WhatsappConversa::create([
        'instance' => 'Instancia Teste',
        'remote_jid' => '33286130807031@lid',
        'telefone_e164' => null,
        'nome_perfil' => null,
        'canal' => 'comercial',
        'status' => 'aberta',
    ]);
});

it('grava apelido, notas e telefone informados à mão', function () {
    actingAs($this->admin)
        ->patchJson("/app/whatsapp/{$this->conversa->id}/ficha", [
            'apelido' => 'Lead do anúncio',
            'notas' => "Pediu proposta dia 17.\nRetornar segunda.",
            'telefone' => '(67) 99984-4366',
        ])
        ->assertOk()
        ->assertJson([
            'apelido' => 'Lead do anúncio',
            'telefone' => '(67) 99984-4366',
            'rotulo' => 'Lead do anúncio',
        ]);

    $this->conversa->refresh();

    expect($this->conversa->apelido)->toBe('Lead do anúncio');
    expect($this->conversa->notas)->toBe("Pediu proposta dia 17.\nRetornar segunda.");
    // Guardado canônico, como o webhook grava — é o que o ResolvedorContato compara.
    expect($this->conversa->telefone_e164)->toBe('67999844366');
});

it('telefone informado à mão vincula a conversa ao cadastro existente', function () {
    $cliente = Cliente::create([
        'user_id' => $this->admin->id,
        'documento' => '11444777000161',
        'tipo_pessoa' => 'PJ',
        'razao_social' => 'CLIENTE COM TELEFONE LTDA',
        'telefone' => '(67) 99984-4366',
        'ativo' => true,
        'is_empresa_propria' => false,
    ]);

    actingAs($this->admin)
        ->patchJson("/app/whatsapp/{$this->conversa->id}/ficha", ['telefone' => '67999844366'])
        ->assertOk();

    expect($this->conversa->refresh()->cliente_id)->toBe($cliente->id);
});

it('recusa telefone sem forma de telefone brasileiro', function () {
    actingAs($this->admin)
        ->patchJson("/app/whatsapp/{$this->conversa->id}/ficha", ['telefone' => '123'])
        ->assertStatus(422)
        ->assertJsonValidationErrors('telefone');

    expect($this->conversa->refresh()->telefone_e164)->toBeNull();
});

it('apagar o apelido devolve o rótulo ao telefone', function () {
    $this->conversa->update(['apelido' => 'Apelido antigo', 'telefone_e164' => '67999844366']);

    actingAs($this->admin)
        ->patchJson("/app/whatsapp/{$this->conversa->id}/ficha", ['apelido' => ''])
        ->assertOk()
        ->assertJson(['apelido' => null, 'rotulo' => '(67) 99984-4366']);

    expect($this->conversa->refresh()->apelido)->toBeNull();
});

it('link do cadastro aponta para a URI singular e some quando é de outro tenant', function () {
    $dono = $this->admin;
    $outro = User::factory()->create(['is_admin' => true]);

    $cliente = Cliente::create([
        'user_id' => $dono->id,
        'documento' => '11444777000161',
        'tipo_pessoa' => 'PJ',
        'razao_social' => 'CADASTRO DO DONO LTDA',
        'ativo' => true,
        'is_empresa_propria' => false,
    ]);

    $this->conversa->update(['cliente_id' => $cliente->id]);

    // `/app/clientes/{id}` (plural) NÃO existe — era o 404 do botão "Ver cadastro".
    expect($this->conversa->cadastroVisivelPara($dono->id))->toBe([
        'url' => "/app/cliente/{$cliente->id}",
        'nome' => 'CADASTRO DO DONO LTDA',
    ]);

    // O inbox cruza tenants, a ficha não: para quem não é dono, link nenhum em vez de 404.
    expect($this->conversa->cadastroVisivelPara($outro->id))->toBeNull();
});

it('quem não tem acesso ao whatsapp não edita a ficha', function () {
    $cliente = User::factory()->create(['is_admin' => false]);

    actingAs($cliente)
        ->patchJson("/app/whatsapp/{$this->conversa->id}/ficha", ['apelido' => 'X'])
        ->assertForbidden();

    expect($this->conversa->refresh()->apelido)->toBeNull();
});

it('apelido aparece na lista no lugar do nome do perfil', function () {
    $this->conversa->update(['nome_perfil' => 'Nome do WhatsApp', 'apelido' => 'Como eu chamo']);

    $html = actingAs($this->admin)
        ->getJson('/app/whatsapp/lista')
        ->assertOk()
        ->json('html');

    expect($html)->toContain('Como eu chamo');
    expect($html)->not->toContain('Nome do WhatsApp');
});
