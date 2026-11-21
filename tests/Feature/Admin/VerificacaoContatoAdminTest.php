<?php

use App\Models\AdminActionLog;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->admin = User::factory()->create(['is_admin' => true]);
});

test('exigir e dispensar celular gravam coluna e trilha', function () {
    $alvo = User::factory()->create();

    $this->actingAs($this->admin)->post("/app/admin/usuarios/{$alvo->id}/exigir-celular", ['motivo' => 'piloto'])->assertRedirect();
    expect($alvo->fresh()->exige_celular_em)->not->toBeNull();

    $this->actingAs($this->admin)->post("/app/admin/usuarios/{$alvo->id}/exigir-celular", ['motivo' => 'fim'])->assertRedirect();
    expect($alvo->fresh()->exige_celular_em)->toBeNull();

    expect(AdminActionLog::where('target_user_id', $alvo->id)->pluck('acao')->all())
        ->toBe(['celular_exigir', 'celular_dispensar']);
});

test('admin pode exigir celular da propria conta para o piloto', function () {
    $this->actingAs($this->admin)->post("/app/admin/usuarios/{$this->admin->id}/exigir-celular", ['motivo' => 'piloto'])->assertRedirect();

    expect($this->admin->fresh()->exige_celular_em)->not->toBeNull();
});

test('marcar e remover suspeita', function () {
    $alvo = User::factory()->create();

    $this->actingAs($this->admin)->post("/app/admin/usuarios/{$alvo->id}/suspeita", ['motivo' => 'cartão recusado 3x']);
    $alvo->refresh();
    expect($alvo->suspeita_em)->not->toBeNull()
        ->and($alvo->suspeita_motivo)->toBe('cartão recusado 3x')
        ->and($alvo->suspeita_por)->toBe($this->admin->id);

    $this->actingAs($this->admin)->post("/app/admin/usuarios/{$alvo->id}/suspeita", ['motivo' => 'conferido']);
    $alvo->refresh();
    expect($alvo->suspeita_em)->toBeNull()->and($alvo->suspeita_motivo)->toBeNull();

    expect(AdminActionLog::where('target_user_id', $alvo->id)->pluck('acao')->all())
        ->toBe(['suspeita_marcar', 'suspeita_remover']);
});

test('confirmar celular manualmente', function () {
    $alvo = User::factory()->celularNaoConfirmado()->create();

    $this->actingAs($this->admin)->post("/app/admin/usuarios/{$alvo->id}/confirmar-celular", ['motivo' => 'confirmado por ligação'])->assertRedirect();

    expect($alvo->fresh()->telefone_verificado_em)->not->toBeNull()
        ->and(AdminActionLog::where('target_user_id', $alvo->id)->value('acao'))->toBe('celular_confirmar_manual');
});

test('motivo e obrigatorio', function () {
    $alvo = User::factory()->create();

    $this->actingAs($this->admin)->post("/app/admin/usuarios/{$alvo->id}/suspeita", ['motivo' => ''])->assertSessionHasErrors('motivo');
});

test('nao admin recebe 403', function () {
    $comum = User::factory()->create();
    $alvo = User::factory()->create();

    $this->actingAs($comum)->post("/app/admin/usuarios/{$alvo->id}/suspeita", ['motivo' => 'xxx'])->assertForbidden();
});

test('mesmo numero em outra conta aparece na ficha e nao bloqueia', function () {
    $a = User::factory()->create(['telefone' => '67999998888', 'name' => 'Ana']);
    $b = User::factory()->create(['telefone' => '(67) 99999-8888', 'name' => 'Bruno']);
    $a->forceFill(['telefone_verificado_em' => now(), 'exige_celular_em' => now()])->save();
    $b->forceFill(['telefone_verificado_em' => now(), 'exige_celular_em' => now()])->save();

    $this->actingAs($this->admin)->get("/app/admin/usuarios/{$a->id}")
        ->assertOk()
        ->assertSee('Também confirmado em')
        ->assertSee($b->email);

    $this->actingAs($a->fresh())->get('/app/perfil')->assertOk();
    $this->actingAs($b->fresh())->get('/app/perfil')->assertOk();
});

test('ficha mostra o selo do whatsapp no topo e na conta', function () {
    $ok = User::factory()->create(['telefone' => '67999998888']);
    $nao = User::factory()->celularNaoConfirmado()->create(['telefone' => '67988887777']);
    $suspeito = User::factory()->celularNaoConfirmado()->create();
    $suspeito->forceFill(['suspeita_em' => now(), 'suspeita_motivo' => 'teste'])->save();

    $this->actingAs($this->admin)->get("/app/admin/usuarios/{$ok->id}")
        ->assertSee('WhatsApp confirmado')->assertSee('data-selo-whatsapp', false);
    $this->actingAs($this->admin)->get("/app/admin/usuarios/{$nao->id}")
        ->assertSee('WhatsApp não confirmado');
    $this->actingAs($this->admin)->get("/app/admin/usuarios/{$suspeito->id}")
        ->assertSee('Suspeita');
});
