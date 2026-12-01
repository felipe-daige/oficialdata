<?php

/*
 * Migração de assinatura viva para a Vigilância (gate derivado do monitoramento, tarefa 7).
 * Nenhum teste aqui chama provedor: Bus e Http são falsificados e o comando só classifica,
 * cria a linha da Vigilância e muda o estado da assinatura.
 */

use App\Jobs\VarrerVigilanciasParteJob;
use App\Models\Cliente;
use App\Models\MonitoramentoAssinatura;
use App\Models\MonitoramentoConsulta;
use App\Models\User;
use App\Models\VigilanciaParte;
use App\Services\Advocacia\CatalogoFontesAvulsas;
use App\Services\Consultas\Contracts\FontePrecoDinamico;
use App\Services\Consultas\FonteRegistry;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Http;

use function Pest\Laravel\artisan;

uses(RefreshDatabase::class);

beforeEach(function () {
    Http::preventStrayRequests();
    Bus::fake([VarrerVigilanciasParteJob::class]);
    config(['monitoramento_processos.vigilancia_parte.habilitada' => true]);
});

function migCliente(User $user, string $doc = '11222333000181'): Cliente
{
    return Cliente::create([
        'user_id' => $user->id, 'documento' => $doc, 'tipo_pessoa' => 'PJ',
        'razao_social' => 'BIM', 'ativo' => true, 'is_empresa_propria' => false,
    ]);
}

function migAssinatura(User $user, ?Cliente $cliente, array $fontes, int $dias = 7): MonitoramentoAssinatura
{
    return MonitoramentoAssinatura::create([
        'user_id' => $user->id, 'cliente_id' => $cliente?->id, 'fontes' => $fontes,
        'modo' => MonitoramentoAssinatura::MODO_FREQUENCIA, 'status' => 'ativo',
        'frequencia_dias' => $dias, 'proxima_execucao_em' => now()->addDay(),
    ]);
}

it('migra assinatura de fonte unica processual criando a vigilancia equivalente', function () {
    $user = User::factory()->create();
    $cliente = migCliente($user);
    $a = migAssinatura($user, $cliente, ['tjmg_eproc_primeiro_grau']);

    artisan("monitoramento:migrar-para-vigilancia {$a->id} --enviar")->assertSuccessful();

    expect($a->fresh()->isAtiva())->toBeFalse()
        ->and($a->fresh()->status)->toBe('cancelado');
    $this->assertDatabaseHas('vigilancias_parte', [
        'user_id' => $user->id, 'cliente_id' => $cliente->id, 'tribunal' => '8.13', 'grau' => 1,
        'frequencia_dias' => 7, 'status' => VigilanciaParte::STATUS_ATIVA,
    ]);
});

it('selecao mista migra so a fonte barrada e mantem as outras rodando', function () {
    $user = User::factory()->create();
    $a = migAssinatura($user, migCliente($user), ['tjmg_eproc_primeiro_grau', 'cndt'], 30);
    $custoAntes = $a->custoCiclo();

    artisan("monitoramento:migrar-para-vigilancia {$a->id} --enviar")->assertSuccessful();

    $a->refresh();
    expect($a->isAtiva())->toBeTrue()
        ->and($a->fontesSelecionadas())->toBe(['cndt'])
        ->and($a->custoCiclo())->toBeLessThan($custoAntes);
    $this->assertDatabaseHas('vigilancias_parte', ['user_id' => $user->id, 'tribunal' => '8.13', 'grau' => 1, 'frequencia_dias' => 30]);
});

it('e seco por padrao e nao toca em nada', function () {
    $user = User::factory()->create();
    $a = migAssinatura($user, migCliente($user), ['tjmg_eproc_primeiro_grau']);

    artisan("monitoramento:migrar-para-vigilancia {$a->id}")
        ->expectsOutputToContain('SECO')
        ->expectsOutputToContain('8.13')
        ->expectsOutputToContain('verificação paga imediatamente')
        ->assertSuccessful();

    expect($a->fresh()->isAtiva())->toBeTrue()
        ->and($a->fresh()->fontesSelecionadas())->toBe(['tjmg_eproc_primeiro_grau']);
    $this->assertDatabaseCount('vigilancias_parte', 0);
    Bus::assertNothingDispatched();
});

it('preserva o historico de consultas da assinatura', function () {
    $user = User::factory()->create();
    $a = migAssinatura($user, migCliente($user), ['tjmg_eproc_primeiro_grau']);
    foreach ([1, 2] as $i) {
        MonitoramentoConsulta::create([
            'user_id' => $user->id, 'cliente_id' => $a->cliente_id, 'assinatura_id' => $a->id,
            'tipo' => 'assinatura', 'status' => 'sucesso', 'executado_em' => now()->subDays($i),
        ]);
    }
    expect($a->consultas()->count())->toBe(2);

    artisan("monitoramento:migrar-para-vigilancia {$a->id} --enviar")->assertSuccessful();

    expect(MonitoramentoAssinatura::find($a->id))->not->toBeNull()
        ->and($a->consultas()->count())->toBe(2);
});

it('repasse nao tem vigilancia: encerra a assinatura e avisa que a consulta e sob demanda', function () {
    $registry = app(FonteRegistry::class);
    $catalogo = app(CatalogoFontesAvulsas::class);
    $repasse = collect($catalogo->chavesDisponiveis('PJ'))
        ->first(fn ($c) => $registry->get($c) instanceof FontePrecoDinamico);
    expect($repasse)->not->toBeNull();

    $user = User::factory()->create();
    $a = migAssinatura($user, migCliente($user), [$repasse]);

    artisan("monitoramento:migrar-para-vigilancia {$a->id} --enviar")
        ->expectsOutputToContain('sob demanda')
        ->assertSuccessful();

    expect($a->fresh()->isAtiva())->toBeFalse();
    $this->assertDatabaseCount('vigilancias_parte', 0);
});

it('nao mexe em assinatura sem fonte barrada', function () {
    $user = User::factory()->create();
    $a = migAssinatura($user, migCliente($user), ['cndt']);

    artisan("monitoramento:migrar-para-vigilancia {$a->id} --enviar")->assertSuccessful();

    expect($a->fresh()->isAtiva())->toBeTrue()
        ->and($a->fresh()->fontesSelecionadas())->toBe(['cndt']);
    $this->assertDatabaseCount('vigilancias_parte', 0);
});

it('recusa assinatura inexistente', function () {
    artisan('monitoramento:migrar-para-vigilancia 999999')->assertFailed();
});

it('recusa assinatura pausada e nao cria Vigilancia', function () {
    $user = User::factory()->create();
    $a = migAssinatura($user, migCliente($user), ['tjmg_eproc_primeiro_grau']);
    $a->pausar('saldo');

    artisan("monitoramento:migrar-para-vigilancia {$a->id} --enviar")
        ->expectsOutputToContain('pausa')
        ->assertFailed();

    expect($a->fresh()->status)->toBe('pausado');
    $this->assertDatabaseCount('vigilancias_parte', 0);
});

it('mista cuja unica sobra e sensivel sem finalidade encerra, nao deixa ciclo vazio', function () {
    // Sensível de PJ disponível no CI: a `cndt` marcada como sensível, com a InfoSimples ligada.
    config(['advocacia.fontes_sensiveis.cndt' => true, 'consultas.infosimples_ativo' => true,
        'consultas.providers.infosimples.token' => 'token-de-teste']);
    $catalogo = app(CatalogoFontesAvulsas::class);
    $sensivel = collect($catalogo->chavesSensiveis())
        ->first(fn ($c) => $catalogo->motivoNaoMonitoravel($c, 'PJ') === 'sensivel');
    expect($sensivel)->not->toBeNull();

    $user = User::factory()->create();
    $a = migAssinatura($user, migCliente($user), ['tjmg_eproc_primeiro_grau', $sensivel]);
    expect($a->fontesDoCiclo())->toBe(['tjmg_eproc_primeiro_grau']);

    artisan("monitoramento:migrar-para-vigilancia {$a->id} --enviar")->assertSuccessful();

    expect($a->fresh()->status)->toBe('cancelado');
    $this->assertDatabaseHas('vigilancias_parte', ['user_id' => $user->id, 'tribunal' => '8.13']);
});
