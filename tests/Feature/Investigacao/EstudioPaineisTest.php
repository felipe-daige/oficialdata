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

it('reúne comprovantes da mesma consulta e encontra cada fonte no Estúdio', function () {
    $lote = \App\Models\ConsultaLote::create([
        'user_id' => $this->admin->id,
        'plano_id' => MonitoramentoPlano::firstOrFail()->id,
        'status' => \App\Models\ConsultaLote::STATUS_CONCLUIDO,
        'total_participantes' => 1,
        'creditos_cobrados' => 0,
        'tab_id' => 'tab-documentos',
    ]);
    $dados = [];
    foreach (['confirmacao_veicular' => 'Veículo ABC1D23', 'cnd_federal' => 'Certidão federal'] as $fonte => $nome) {
        $path = "comprovantes/{$this->admin->id}/2026/12/{$nome}__01ABC.pdf";
        Storage::disk('local')->put($path, '%PDF-teste');
        $dados[$fonte] = ['status_consulta' => 'SUCESSO', 'comprovante_arquivo' => $path];
    }
    $participante = Participante::create(['cliente_id' => donoTeste($this->admin->id), 'user_id' => $this->admin->id, 'documento' => '11222333000181', 'razao_social' => 'Horizonte Logística Ltda', 'uf' => 'SP']);
    \App\Models\ConsultaResultado::create([
        'participante_id' => $participante->id,
        'consulta_lote_id' => $lote->id,
        'status' => \App\Models\ConsultaResultado::STATUS_SUCESSO,
        'consultado_em' => now(),
        'resultado_dados' => $dados,
    ]);

    foreach (['', 'ABC1D23', 'certidao', 'proprietario', "Consulta #{$lote->id}"] as $termo) {
        $this->get('/app/arquivos?estudio=1&origem=comprovante&q='.urlencode($termo))
            ->assertOk()->assertViewHas('arquivos', fn ($lista) => $lista->total() === 1)
            ->assertSee('2 comprovantes')->assertSee('Proprietário do veículo (placa)')
            ->assertSee('Receita Federal do Brasil')->assertSee(\App\Support\LogoMiniatura::caminho('images/orgaos/receita-federal.svg'))
            ->assertSee('Horizonte Logística Ltda')->assertSee('11.222.333/0001-81')
            ->assertSee('Fonte privada')->assertSee('PLACA')->assertSee('Modificado em')
            ->assertSee('Veículo ABC1D23')->assertSee('Certidão federal');
    }
});

it('preserva filtros e limita a página aos itens disponíveis no Estúdio', function () {
    foreach (range(1, 21) as $i) {
        Storage::disk('local')->put("arquivos/{$this->admin->id}/2026/12/01ABC/contrato-$i.pdf", '%PDF');
    }
    $this->get('/app/arquivos?estudio=1&origem=upload&q=contrato&page=222')
        ->assertOk()->assertViewHas('arquivos', fn ($lista) => $lista->currentPage() === 2 && $lista->count() === 1)
        ->assertSee('Página anterior')->assertSee('estudio=1&origem=upload&q=contrato&page=1');
});
