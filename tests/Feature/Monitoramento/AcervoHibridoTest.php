<?php

use App\Jobs\VarrerVigilanciasParteJob;
use App\Models\Cliente;
use App\Models\User;
use App\Models\VigilanciaParte;
use App\Services\Monitoramento\PreviaVigilancia;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Http;

uses(RefreshDatabase::class);

beforeEach(function () {
    Http::preventStrayRequests();
    Bus::fake([VarrerVigilanciasParteJob::class]);
    config(['monitoramento_processos.vigilancia_parte.habilitada' => true,
        'consultas.infosimples_ativo' => true, 'consultas.providers.infosimples.token' => 'teste',
        'advocacia.fontes_publicas_liberadas' => ['tjsp_primeiro_grau', 'tjsp_segundo_grau']]);
    $this->user = User::factory()->create();
    $this->parte = Cliente::create(['user_id' => $this->user->id, 'nome' => 'Aurora', 'razao_social' => 'Aurora', 'documento' => '00000000000191', 'tipo_pessoa' => 'PJ']);
    $this->entrada = ['alvos' => ['cliente:'.$this->parte->id], 'destinos' => ['8.26|2'], 'frequencia_dias' => 7];
});

it('calcula revisão sem assinatura job débito ou chamada externa', function () {
    $r = $this->actingAs($this->user)->postJson('/app/vigilancia/previa-acervo', $this->entrada)->assertOk()->assertJsonPath('novas', 1);
    expect($r->json('mensal_novo'))->toBeGreaterThanOrEqual(0);
    expect(VigilanciaParte::count())->toBe(0);
    Bus::assertNothingDispatched();
    Http::assertNothingSent();
});

it('exige aceite e token pertencente ao usuário', function () {
    $r = $this->actingAs($this->user)->postJson('/app/vigilancia/previa-acervo', $this->entrada)->assertOk();
    $this->postJson('/app/vigilancia/lote', $this->entrada + ['previa_token' => $r->json('token')])->assertUnprocessable();
    $this->actingAs(User::factory()->create())->postJson('/app/vigilancia/lote', $this->entrada + ['previa_token' => $r->json('token'), 'aceite' => true])->assertConflict();
    expect(VigilanciaParte::count())->toBe(0);
});

it('recusa revisão com preço alterado sem contratar', function () {
    $service = app(PreviaVigilancia::class);
    $r = $service->emitir($this->user, $this->entrada);
    config(['monitoramento_processos.vigilancia_parte.precos.7' => 99]);
    $this->actingAs($this->user)->postJson('/app/vigilancia/lote', $this->entrada + ['previa_token' => $r['token'], 'aceite' => true])->assertConflict();
    expect(VigilanciaParte::count())->toBe(0);
    Bus::assertNothingDispatched();
});

it('exige novo aceite mesmo quando a vigilância é gratuita', function () {
    // Gratuidade pela tabela mensal (`precosLegados` zera quem tem consumo gratuito). Na cobrança
    // por verificação o zero vem do acordo de cortesia no catálogo, que este teste não monta; o
    // assunto aqui é o aceite, não a origem do zero.
    config(['monitoramento_processos.vigilancia_parte.cobranca_por_verificacao' => false]);
    $beneficios = Mockery::mock(app(\App\Services\Entitlements\EntitlementService::class));
    $beneficios->shouldReceive('consumoGratuito')->andReturn(true);
    app()->instance(\App\Services\Entitlements\EntitlementService::class, $beneficios);
    $r = $this->actingAs($this->user)->postJson('/app/vigilancia/previa-acervo', $this->entrada)
        ->assertOk()->assertJsonPath('novas', 1)->assertJsonPath('mensal_novo', 0);
    $this->postJson('/app/vigilancia/lote', $this->entrada + ['previa_token' => $r->json('token')])->assertUnprocessable();
    expect(VigilanciaParte::count())->toBe(0);
    $this->postJson('/app/vigilancia/lote', $this->entrada + ['previa_token' => $r->json('token'), 'aceite' => true])
        ->assertOk()->assertJsonPath('criadas', 1)->assertJsonPath('mensal_novo', 0);
});

it('cria somente novas e retorna recusas sem ativar movimentos', function () {
    $entrada = $this->entrada;
    $entrada['destinos'][] = '0.00|1';
    $r = $this->actingAs($this->user)->postJson('/app/vigilancia/previa-acervo', $entrada)->assertOk();
    $this->postJson('/app/vigilancia/lote', $entrada + ['previa_token' => $r->json('token'), 'aceite' => true])
        ->assertOk()->assertJsonPath('criadas', 1)->assertJsonCount(1, 'falhas');
    $this->getJson('/app/vigilancia/recibo-acervo?token='.$r->json('token'))->assertOk()->assertJsonPath('criadas', 1);
    $this->postJson('/app/vigilancia/lote', $entrada + ['previa_token' => $r->json('token'), 'aceite' => true])
        ->assertOk()->assertJsonPath('criadas', 1);
    expect(VigilanciaParte::count())->toBe(1);
    $again = $this->postJson('/app/vigilancia/previa-acervo', $this->entrada)->assertOk();
    $again->assertJsonPath('novas', 0)->assertJsonPath('linhas.0.estado', 'existente');
    expect(\App\Models\Processo::where('user_id', $this->user->id)->where('monitorado', true)->count())->toBe(0);
    Http::assertNothingSent();
});

it('revalida assinatura concorrente e mudança da seleção antes de ativar', function () {
    $r = $this->actingAs($this->user)->postJson('/app/vigilancia/previa-acervo', $this->entrada)->assertOk();
    $alterada = $this->entrada;
    $alterada['frequencia_dias'] = 1;
    $this->postJson('/app/vigilancia/lote', $alterada + ['previa_token' => $r->json('token'), 'aceite' => true])->assertConflict();
    app(\App\Services\Monitoramento\VigilanciaPartes::class)->assinar($this->user, ['tipo' => 'cliente', 'id' => $this->parte->id], '8.26', 2, 7);
    $this->postJson('/app/vigilancia/lote', $this->entrada + ['previa_token' => $r->json('token'), 'aceite' => true])->assertConflict();
    expect(VigilanciaParte::count())->toBe(1);
});

it('não revela cadastro ou recibo alheios e não aceita múltiplas partes', function () {
    $this->actingAs(User::factory()->create())->getJson('/app/vigilancia/opcoes-acervo?alvo=cliente:'.$this->parte->id)->assertNotFound();
    $r = $this->getJson('/app/vigilancia/opcoes-acervo')->assertOk();
    expect(collect($r->json('partes'))->pluck('chave'))->not->toContain('cliente:'.$this->parte->id);
    $entrada = $this->entrada;
    $entrada['alvos'][] = 'cliente:99999';
    $this->postJson('/app/vigilancia/previa-acervo', $entrada)->assertUnprocessable();
});

it('revisa a cota semanal sem reservá-la e recusa vaga consumida depois', function () {
    $this->user = usuarioNoPlano('essencial');
    \App\Models\Account::firstOrCreate(['owner_user_id' => $this->user->id], ['nome' => 'Conta teste']);
    $this->parte->update(['user_id' => $this->user->id]);
    $servico = Mockery::mock(app(\App\Services\Monitoramento\VigilanciaPartes::class));
    $servico->shouldReceive('custoCombinacao')->andReturn(0.05);
    app()->instance(\App\Services\Monitoramento\VigilanciaPartes::class, $servico);
    $r = $this->actingAs($this->user)->postJson('/app/vigilancia/previa-acervo', $this->entrada)
        ->assertOk()->assertJsonPath('incluidas', 1)->assertJsonPath('mensal_novo', 0);
    expect(VigilanciaParte::count())->toBe(0);
    VigilanciaParte::create(['user_id' => $this->user->id, 'cliente_id' => $this->parte->id,
        'tribunal' => '8.26', 'grau' => 1, 'status' => VigilanciaParte::STATUS_ATIVA,
        'frequencia_dias' => 7, 'preco_mensal' => 0, 'inclusa_plano' => true, 'paginas_por_varredura' => 1]);
    $this->postJson('/app/vigilancia/lote', $this->entrada + ['previa_token' => $r->json('token'), 'aceite' => true])->assertConflict();
    expect(VigilanciaParte::count())->toBe(1);
    Bus::assertNothingDispatched();
});
