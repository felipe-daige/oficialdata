<?php

use App\Models\MonitoramentoAssinatura;
use App\Models\MonitoramentoPlano;
use App\Models\Participante;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;

uses(RefreshDatabase::class);

beforeEach(function () {
    Storage::fake('local');
    $this->seed(Database\Seeders\SubscriptionPlanSeeder::class);
    $this->admin = User::factory()->create(['is_admin' => true]);
    $this->actingAs($this->admin);
});

it('mantém os painéis no piloto administrativo', function ($rota) {
    $this->actingAs(User::factory()->create())->get($rota.'?estudio=1')->assertForbidden();
})->with(['/app/arquivos', '/app/monitoramento']);

it('lista e filtra documentos somente da conta', function () {
    $outro = User::factory()->create();
    Storage::disk('local')->put("arquivos/{$this->admin->id}/2026/07/01ABC/contrato.pdf", '%PDF-user');
    Storage::disk('local')->put("arquivos/{$outro->id}/2026/07/01XYZ/segredo.pdf", '%PDF-outro');
    $this->get('/app/arquivos?estudio=1')->assertOk()->assertSee('estudio-paineis.js')
        ->assertSee('contrato.pdf')->assertDontSee('segredo.pdf')
        ->assertSee('Baixar contrato.pdf')->assertDontSee('Limpar filtros');
    $this->get('/app/arquivos?estudio=1&q=ausente')->assertOk()
        ->assertSee('Nenhum documento encontrado')->assertSee('Limpar filtros')
        ->assertSee('href="?estudio=1"', false);
    $this->get('/app/arquivos?estudio=1&origem=relatorio')->assertOk()->assertDontSee('contrato.pdf');
});

it('mostra a carteira e permite controlar a assinatura do titular', function () {
    $user = User::factory()->trialAtivo()->create(['is_admin' => true]);
    $this->actingAs($user);
    $participante = Participante::create(['cliente_id' => donoTeste($user->id), 'user_id' => $user->id, 'documento' => '11222333000181', 'razao_social' => 'Horizonte Logística Ltda', 'uf' => 'SP']);
    $assinatura = MonitoramentoAssinatura::create(['user_id' => $user->id, 'participante_id' => $participante->id, 'plano_id' => MonitoramentoPlano::porCodigo('licitacao')->id, 'status' => 'ativo', 'frequencia_dias' => 30]);
    $response = $this->get('/app/monitoramento?estudio=1');
    $response->assertOk()->assertSee('Limpar filtros')->assertSee('data-icon="pause"', false)
        ->assertSee('Horizonte Logística Ltda')->assertSee('Receita Federal do Brasil')->assertSee('Salvar frequência')->assertSee('data-cost=', false)
        ->assertSee('Pausar monitoramento')->assertSee('estudio-paineis.js');
    $this->postJson(route('app.monitoramento.assinatura.pausar', $assinatura->id))->assertOk();
    $this->get('/app/monitoramento?estudio=1')->assertOk()->assertSee('Retomar monitoramento');
});
