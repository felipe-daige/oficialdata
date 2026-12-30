<?php

use App\Models\ColaboracaoAssunto;
use App\Models\User;
use App\Notifications\AccountInvitationNotification;
use App\Services\Accounts\AccountService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;

uses(RefreshDatabase::class);

beforeEach(function () {
    Http::preventStrayRequests();
    $this->seed(\Database\Seeders\SubscriptionPlanSeeder::class);
    [$this->dono, $this->colega, $this->membro] = contaComColaborador(['tarefas' => true, 'consultas' => true, 'clientes' => true]);
    $this->dono->forceFill(['is_admin' => true])->save();
    $this->actingAs($this->dono);
});

it('cria pela gaveta com a pessoa ligada, edita, comenta e conclui direto', function () {
    $pessoa = DB::table('pessoas')->insertGetId(['user_id' => $this->dono->id, 'documento' => '52998224725', 'tipo' => 'PF', 'nome' => 'Marina Prado', 'created_at' => now(), 'updated_at' => now()]);
    $this->getJson('/app/tarefas/estudio?origem_tipo=pessoa&origem_id='.$pessoa)->assertOk()
        ->assertJsonPath('origem.titulo', 'Marina Prado')->assertJsonPath('origem.url', '/app/investigacao/estudio#perfil/'.$pessoa)
        ->assertJsonPath('eu', $this->dono->id)->assertJsonCount(2, 'membros');
    expect(ColaboracaoAssunto::count())->toBe(0);
    $id = $this->postJson('/app/tarefas', ['tipo' => 'tarefa', 'titulo' => 'Pedir a certidão', 'responsavel_id' => $this->colega->id,
        'prioridade' => 'normal', 'origem_tipo' => 'pessoa', 'origem_id' => $pessoa])->assertCreated()->json('id');

    $url = '/app/tarefas/'.$id;
    $t = $this->getJson('/app/tarefas/estudio/'.$id)->assertOk()->assertJsonPath('pode_gerir', true)->json();
    expect($t['transicoes'])->toContain('concluida');
    $t = $this->patchJson($url, ['titulo' => 'Pedir a certidão nova', 'responsavel_id' => $this->colega->id, 'prioridade' => 'normal', 'versao' => $t['versao'], 'estudio' => true])
        ->assertOk()->assertJsonPath('tarefa.titulo', 'Pedir a certidão nova')->json('tarefa');
    $t = $this->postJson($url.'/comentarios', ['texto' => 'Cartório avisado', 'versao' => $t['versao'], 'estudio' => true])
        ->assertOk()->assertJsonPath('tarefa.registros.0.texto', 'Cartório avisado')->json('tarefa');
    $this->postJson($url.'/status', ['status' => 'concluida', 'versao' => $t['versao']])->assertForbidden();
    $this->postJson($url.'/status', ['status' => 'concluida', 'versao' => $t['versao'], 'estudio' => true])->assertOk()->assertJsonPath('tarefa.status', 'concluida');
    $this->get('/app/tarefas?estudio=1&aba=concluidas')->assertOk()->assertSee('Pedir a certidão nova');
    $this->get('/app/tarefas?estudio=1&aba=equipe')->assertOk()->assertDontSee('Pedir a certidão nova');

    $fora = User::factory()->create(['is_admin' => true]);
    app(AccountService::class)->ensureForOwner($fora);
    $this->actingAs($fora)->getJson('/app/tarefas/estudio/'.$id)->assertNotFound();
    $this->getJson('/app/tarefas/estudio?origem_tipo=pessoa&origem_id='.$pessoa)->assertNotFound();
});

it('cuida da equipe pela gaveta: acesso, limite, convite e remoção', function () {
    Notification::fake();
    $pessoa = '/app/perfil/equipe/membro/'.$this->membro->id.'?estudio=1';
    $this->getJson($pessoa)->assertOk()->assertJsonPath('papel', 'operador')->assertJsonPath('pode_gerir', true)
        ->assertJsonPath('permissoes.tarefas', true)->assertJsonPath('permissoes.processos', false)->assertJsonPath('limite.teto', null);
    $base = '/app/equipe/membros/'.$this->membro->id;
    $this->patchJson($base, ['papel' => 'operador', 'permissoes' => ['processos' => true, 'tarefas' => false]])->assertOk()->assertJsonStructure(['mensagem']);
    $this->patchJson($base.'/cota', ['cota_reais' => '150.00'])->assertOk();
    $this->getJson($pessoa)->assertJsonPath('permissoes.processos', true)->assertJsonPath('permissoes.tarefas', false)->assertJsonPath('limite.teto', 150);

    $this->postJson('/app/equipe/convites', ['email' => $this->colega->email, 'papel' => 'operador'])->assertUnprocessable()->assertJsonValidationErrors('email');
    $this->postJson('/app/equipe/convites', ['email' => 'nova@example.org', 'papel' => 'leitura'])->assertOk();
    Notification::assertSentOnDemand(AccountInvitationNotification::class);
    $convite = DB::table('account_invitations')->where('email', 'nova@example.org')->value('id');
    $this->get('/app/perfil/equipe?estudio=1')->assertOk()->assertSee('data-cancelar-convite="'.$convite.'"', false);
    $this->deleteJson('/app/equipe/convites/'.$convite)->assertOk();

    $fora = User::factory()->create(['is_admin' => true]);
    app(AccountService::class)->ensureForOwner($fora);
    $this->actingAs($fora)->getJson($pessoa)->assertNotFound();
    $this->deleteJson($base)->assertNotFound();
    $this->actingAs($this->dono)->deleteJson($base)->assertOk();
    $this->assertDatabaseMissing('account_members', ['id' => $this->membro->id]);
});
