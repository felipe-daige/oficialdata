<?php

use App\Models\Account;
use App\Models\FranquiaConsumoRegistro;
use App\Services\Consultas\CotaNaInvestigacao;
use App\Services\Consultas\Exceptions\UsoJustoAtingido;
use App\Services\Consultas\FranquiaCota;
use App\Services\SaldoService;
use App\Support\Consultas\EixoFranquia;

uses(Illuminate\Foundation\Testing\RefreshDatabase::class);

function contaCanvas(string $codigo)
{
    $u = usuarioNoPlano($codigo);
    Account::firstOrCreate(['owner_user_id' => $u->id], ['nome' => 'x']);

    return $u->fresh();
}

test('investigativo: reserva da cota e estorno devolvem a unidade', function () {
    $u = contaCanvas('investigacao_50');
    $cota = app(CotaNaInvestigacao::class);

    $id = $cota->reservar($u, 'busca_cpf_por_nome', 'nome:abc');
    expect($id)->not->toBeNull()
        ->and(app(FranquiaCota::class)->restante($u, EixoFranquia::LOCALIZACAO))->toBe(4);

    $cota->estornar($id);
    // Investigação 5: 5 localizações por dia desde 08/12/2026.
    expect(app(FranquiaCota::class)->restante($u, EixoFranquia::LOCALIZACAO))->toBe(5);
});

test('jurídico com cota diária: localização gasta a cota especial, não a do dia', function () {
    // Cota diária (08/12/2026): 10 localizações por dia no plano de R$ 49 dariam 300 por mês, acima
    // do Investigação. Localização saiu da cota da escada (`EixoFranquia::de`, `$diaria`).
    $u = contaCanvas('essencial');
    // Desde 16/12/2026 ela entra na cota especial por mês (10 no Essencial).
    expect(app(CotaNaInvestigacao::class)->reservar($u, 'investigativa_cpf', '12345678909'))->not->toBeNull()
        ->and(FranquiaConsumoRegistro::where('eixo', EixoFranquia::ESPECIAIS)->count())->toBe(1)
        ->and(FranquiaConsumoRegistro::where('eixo', EixoFranquia::CONSULTAS)->count())->toBe(0);
});

test('Gratuito não tem cota: reserva devolve null e paga o preço', function () {
    expect(app(CotaNaInvestigacao::class)->reservar(contaCanvas('free'), 'investigativa_cpf', '12345678909'))->toBeNull();
});

test('Ilimitado sem unidade no dia: recusa antes de qualquer débito', function () {
    $u = contaCanvas('investigacao_ilimitado');
    for ($i = 0; $i < 50; $i++) {
        app(FranquiaCota::class)->reservarUma($u, 'investigativa_cpf', 'cpf'.$i);
    }
    $saldoAntes = app(SaldoService::class)->getBalance($u);

    expect(fn () => app(CotaNaInvestigacao::class)->reservar($u, 'titular_telefone', 'tel:1'))->toThrow(UsoJustoAtingido::class)
        ->and(app(SaldoService::class)->getBalance($u))->toBe($saldoAntes);
});

test('porta real: falha da ponte depois da reserva devolve a cota e não mexe no saldo', function () {
    // Mesmo arranjo de tests/Feature/Investigacao/BuscaCpfSkynetTest.php (helpers Pest são
    // GLOBAIS: nome próprio aqui para não colidir com `contextoBuscaCpf`).
    Illuminate\Support\Facades\Cache::flush();
    config()->set('telegram.ponte.ativa', true);
    config()->set('telegram.skynet.comandos.nome', true);
    $u = App\Models\User::factory()->create(['is_admin' => true, 'credits' => 10.00]);
    (new Database\Seeders\SubscriptionPlanSeeder)->run();
    App\Models\AccountSubscription::create(['user_id' => $u->id, 'subscription_plan_id' => App\Models\SubscriptionPlan::where('codigo', 'investigacao_50')->value('id'), 'status' => 'ativa', 'ciclo' => 'mensal']);
    Account::firstOrCreate(['owner_user_id' => $u->id], ['nome' => 'x']);
    $inv = App\Models\Investigacao::create([
        'user_id' => $u->id, 'nome' => 'Pessoa Teste', 'alvo_tipo' => App\Models\Investigacao::ALVO_CPF_MASCARADO,
        'alvo_documento' => '***982247**', 'alvo_nome' => 'PESSOA TESTE', 'alvo_nome_canonico' => 'PESSOA TESTE',
        'finalidade_lgpd' => 'Localização patrimonial para cumprimento de sentença.',
    ]);
    $no = ['id' => 'masc_1234567890abcdef', 'estado' => App\Services\Investigacao\GrafoService::NO_INCOMPLETO, 'mascara' => '***982247**', 'rotulo' => 'PESSOA TESTE'];
    app()->instance(App\Services\Investigacao\GrafoService::class, Mockery::mock(App\Services\Investigacao\GrafoService::class, function ($m) use ($no) {
        $m->shouldReceive('derivarInvestigacao')->andReturn(['raiz' => '***982247**', 'nos' => [$no], 'arestas' => [], 'truncado' => false]);
        $m->shouldReceive('idPessoa')->andReturnUsing(fn (string $cpf) => 'pes_'.$cpf);
    }));
    app()->instance(App\Services\Telegram\SkynetService::class, Mockery::mock(App\Services\Telegram\SkynetService::class, function ($m) {
        $m->shouldReceive('consultar')->once()->andThrow(new RuntimeException('Ponte indisponível.'));
    }));

    $this->actingAs($u)->postJson("/app/investigacao/{$inv->id}/buscar-cpf", [
        'no_id' => $no['id'], 'idempotency_key' => 'ffffffff-bbbb-4ccc-8ddd-eeeeeeeeeeee',
    ])->assertStatus(503);

    expect((float) $u->fresh()->credits)->toBe(10.0)
        ->and(App\Models\SaldoTransacao::where('type', 'consulta_lote')->count())->toBe(0)
        ->and(FranquiaConsumoRegistro::whereNotNull('estornado_em')->count())->toBe(1)
        ->and(app(FranquiaCota::class)->restante($u, EixoFranquia::LOCALIZACAO))->toBe(5);
});

test('descoberta de identidade sem ficha válida devolve a cota e preserva o saldo', function (string $texto) {
    Illuminate\Support\Facades\Cache::flush();
    config(['telegram.ponte.ativa' => true, 'telegram.skynet.comandos.cpf' => true]);
    $u = contaCanvas('investigacao_50');
    $u->forceFill(['is_admin' => true, 'credits' => 10])->save();
    app()->instance(App\Services\Telegram\SkynetService::class, Mockery::mock(App\Services\Telegram\SkynetService::class, function ($m) use ($texto) {
        $m->shouldReceive('consultar')->once()->andReturn(['respondeu' => true, 'texto' => $texto]);
    }));
    $this->actingAs($u)->postJson('/app/investigacao/identidade', [
        'documento' => '52998224725', 'finalidade' => 'Localização patrimonial para cumprimento de sentença.',
        'idempotency_key' => 'ffffffff-bbbb-4ccc-8ddd-eeeeeeeeeeee',
    ])->assertStatus(503);
    expect((float) $u->fresh()->credits)->toBe(10.0)
        ->and(App\Models\SaldoTransacao::where('type', 'consulta_lote')->count())->toBe(0)
        ->and(FranquiaConsumoRegistro::whereNotNull('estornado_em')->count())->toBe(1)
        ->and(app(FranquiaCota::class)->restante($u, EixoFranquia::LOCALIZACAO))->toBe(5);
})->with(['Limite de consultas atingido. Tente mais tarde.', "• CPF: 52998224725\n• SEXO: F"]);

test('a tela sabe quando a próxima busca sai pela cota', function () {
    $cota = app(CotaNaInvestigacao::class);
    expect($cota->cabe(contaCanvas('investigacao_50'), 'titular_email'))->toBeTrue()
        ->and($cota->cabe(contaCanvas('free'), 'titular_email'))->toBeFalse();
});

test('a tela de investigação mostra a busca por nome como incluída enquanto há cota', function () {
    config()->set('telegram.ponte.ativa', true);
    config()->set('telegram.skynet.comandos.nome', true);
    $u = contaCanvas('investigacao_50');
    $u->forceFill(['is_admin' => true])->save();

    $html = $this->actingAs($u)->get('/app/investigacao')->assertOk()->getContent();
    expect($html)->toContain('data-alvo-nome-busca-preco="0.00"');
});
