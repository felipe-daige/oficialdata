<?php

use App\Models\AccountMember;
use App\Models\AccountSubscription;
use App\Models\ConsultaLote;
use App\Models\MonitoramentoPlano;
use App\Models\SaldoTransacao;
use App\Models\SubscriptionPlan;
use App\Models\User;
use App\Services\Accounts\AccountService;
use App\Services\PricingCatalogService;
use Database\Seeders\SubscriptionPlanSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

/*
 * Grátis com limite (24/12/2026): quem não assina tem 15 consultas grátis por dia, com ou sem
 * depósito. O dia é o de São Paulo (vira às 03:00 UTC). Assinante, acordo, teste e administrador
 * não têm limite. A recusa nunca cobra.
 */

uses(RefreshDatabase::class);

const GRATIS_PREVIA = '/app/investigacao/estudio/alvos/previa';
const GRATIS_ALVOS = '/app/investigacao/estudio/alvos';
const GRATIS_MENSAGEM = 'As 15 Consultas Grátis de Hoje Acabaram. Voltam Amanhã, ou Assine para Ilimitado.';
const GRATIS_MENSAGEM_2 = 'As 2 Consultas Grátis de Hoje Acabaram. Voltam Amanhã, ou Assine para Ilimitado.';
const GRATIS_EXECUTAR = '/app/consulta/nova/fontes/executar';

beforeEach(function () {
    Cache::flush();
    Http::preventStrayRequests();
    $this->travelTo(Carbon::parse('2026-12-24 15:00:00', 'UTC'));
});

function gratisLote(User $user, int $qtd, string $status = ConsultaLote::STATUS_CONCLUIDO): void
{
    ConsultaLote::create([
        'user_id' => $user->id,
        'plano_id' => MonitoramentoPlano::where('codigo', 'gratuito')->value('id'),
        'status' => $status,
        'total_participantes' => $qtd,
        'creditos_cobrados' => 0,
        'tab_id' => (string) Str::uuid(),
    ]);
}

/** Alvos com CNPJ válido e a CND Federal (paga) disponível, para montar o lote misto. */
function gratisAlvos(User $user, int $qtd): array
{
    config()->set('consultas.infosimples_ativo', true);
    config()->set('consultas.providers.infosimples.token', 'test-token');

    return array_map(fn (string $cnpj) => DB::table('participantes')->insertGetId([
        'cliente_id' => donoTeste($user->id), 'user_id' => $user->id, 'documento' => $cnpj,
        'razao_social' => 'PART '.$cnpj, 'uf' => 'SP', 'created_at' => now(), 'updated_at' => now(),
    ]), array_slice(['19131243000197', '11222333000181'], 0, $qtd));
}

function gratisStatus(User $user, int $novos = 0): array
{
    return app(PricingCatalogService::class)->gratuitoCapStatus($user->fresh(), $novos);
}

/** O Estúdio é só de administrador: aqui o administrador passa a contar como quem não assina. */
function gratisEstudioComLimite(): void
{
    $mock = Mockery::mock(PricingCatalogService::class, [
        app(\App\Services\Entitlements\EntitlementService::class),
        app(\App\Services\Admin\ComercialParametroService::class),
    ])->makePartial();
    $mock->shouldReceive('gratuitoCapSeAplica')->andReturn(true);
    app()->instance(PricingCatalogService::class, $mock);
}

function gratisMinhaReceita(): void
{
    config()->set('consultas.providers.minhareceita.base_url', 'https://minhareceita.org');
    Http::fake(fn ($request) => Http::response([
        'cnpj' => basename($request->url()), 'razao_social' => 'EMPRESA '.basename($request->url()),
        'situacao_cadastral' => 'ATIVA', 'qsa' => [],
    ]));
}

it('conta 15 grátis no dia de São Paulo, que vira às 03:00 UTC', function () {
    $user = User::factory()->create();
    $this->travelTo(Carbon::parse('2026-12-24 02:59:00', 'UTC'));
    gratisLote($user, 15);
    expect(gratisStatus($user, 1))->toMatchArray([
        'limite' => 15, 'usados' => 15, 'restantes' => 0, 'bloqueado' => true, 'ilimitado' => false,
        'mensagem' => GRATIS_MENSAGEM,
    ]);

    $this->travelTo(Carbon::parse('2026-12-24 03:00:00', 'UTC'));
    gratisLote($user, 2);
    gratisLote($user, 9, ConsultaLote::STATUS_ERRO);
    expect(gratisStatus($user, 3))->toMatchArray([
        'usados' => 2, 'restantes' => 13, 'sobram' => 10, 'bloqueado' => false, 'ilimitado' => false,
    ])->not->toHaveKey('mensagem');
});

it('limita o Gratuito com depósito e soma os membros na conta do dono', function () {
    $dono = User::factory()->create();
    SaldoTransacao::create(['user_id' => $dono->id, 'type' => 'purchase', 'amount' => 500, 'balance_after' => 500]);
    $membro = User::factory()->create();
    $conta = app(AccountService::class)->ensureForOwner($dono)->account_id;
    AccountMember::create(['user_id' => $membro->id, 'account_id' => $conta, 'papel' => AccountMember::PAPEL_ADMIN]);
    gratisLote($dono, 15);

    expect(gratisStatus($dono, 1)['bloqueado'])->toBeTrue()
        ->and(gratisStatus($membro, 1))->toMatchArray(['usados' => 15, 'bloqueado' => true]);
});

it('assinante e administrador não têm limite', function () {
    $this->seed(SubscriptionPlanSeeder::class);
    $admin = User::factory()->create(['is_admin' => true]);
    $assinante = User::factory()->create();
    AccountSubscription::create([
        'user_id' => $assinante->id,
        'subscription_plan_id' => SubscriptionPlan::where('codigo', 'essencial')->firstOrFail()->id,
        'status' => AccountSubscription::STATUS_ATIVA,
        'ciclo' => 'mensal',
    ]);
    gratisLote($admin, 40);
    gratisLote($assinante, 40);

    foreach ([$admin, $assinante] as $user) {
        expect(gratisStatus($user, 1))->toMatchArray(['bloqueado' => false, 'ilimitado' => true, 'usados' => 0]);
    }
});

it('a barra do Estúdio lê as grátis do dia na mesma contagem, e quem não tem limite não leva o número', function () {
    $user = User::factory()->create();
    gratisLote($user, 2);

    expect(\App\Support\Consultas\FranquiaConsumo::gratis($user))->toBe(['limite' => 15, 'livres' => 13])
        ->and(\App\Support\Consultas\FranquiaConsumo::gratis(User::factory()->create(['is_admin' => true])))->toBeNull();
});

it('recusa a 16ª grátis do dia sem cobrar e sem criar lote', function () {
    Bus::fake();
    Http::fake();
    $user = User::factory()->create(['credits' => 20.0]);
    $pid = DB::table('participantes')->insertGetId([
        'cliente_id' => donoTeste($user->id), 'user_id' => $user->id, 'documento' => '19131243000197',
        'razao_social' => 'PART', 'uf' => 'SP', 'created_at' => now(), 'updated_at' => now(),
    ]);
    gratisLote($user, 15);

    $this->actingAs($user)->postJson('/app/consulta/nova/fontes/executar', [
        'participante_ids' => [$pid], 'fontes' => ['cadastro'], 'tab_id' => 'gratis-16',
    ])->assertStatus(402)->assertJsonPath('error', GRATIS_MENSAGEM)->assertJsonPath('cap_gratuito.usados', 15);

    expect(ConsultaLote::where('tab_id', 'gratis-16')->exists())->toBeFalse()
        ->and((float) $user->fresh()->credits)->toBe(20.0)
        ->and(SaldoTransacao::where('user_id', $user->id)->count())->toBe(0);
    $this->assertDatabaseCount('credit_transactions', 0);
});

it('mostra as grátis do dia nos cards do catálogo de Consultas', function () {
    $user = User::factory()->create();
    gratisLote($user, 2);
    $fontes = collect(app(\App\Services\Advocacia\CatalogoFontesAvulsas::class)->grupos(null, $user->id))
        ->pluck('fontes')->flatten(1);
    foreach (['cadastro', 'participacao_societaria'] as $chave) {
        expect($fontes->firstWhere('chave', $chave)['cap_gratuito'])
            ->toMatchArray(['usados' => 2, 'limite' => 15, 'restantes' => 13]);
    }
    expect($fontes->firstWhere('chave', 'cnd_federal')['cap_gratuito'])->toBeNull();
    // Selo de consumo (24/12/2026): as usadas sobre o total, com o texto inteiro na dica.
    $this->actingAs($user)->get('/app/consultas')->assertOk()->assertSee('<span class="seloApoio">2/15</span>', false)
        ->assertSee('title="2 de 15 Usadas Hoje"', false);

    gratisLote($user, 13);
    $this->get('/app/consultas')->assertOk()->assertSee('Grátis Volta Amanhã');
});

it('a prévia do Estúdio conta 1 por CNPJ buscado na origem, e o cache não conta', function () {
    config()->set('trial.limite_gratuitas_dia', 2);
    gratisEstudioComLimite();
    gratisMinhaReceita();
    $this->actingAs(User::factory()->create(['is_admin' => true]));

    $this->postJson(GRATIS_PREVIA, ['valor' => '11222333000181'])->assertOk()
        ->assertJsonPath('empresa.razao_social', 'EMPRESA 11222333000181')
        ->assertJsonPath('gratis', ['limite' => 2, 'usados' => 1, 'restantes' => 1, 'sobram' => 1,
            'bloqueado' => false, 'ilimitado' => false]);
    // Do cache de 12 h: não conta.
    $this->postJson(GRATIS_PREVIA, ['valor' => '11222333000181'])->assertOk()->assertJsonPath('gratis.usados', 1);
    $this->postJson(GRATIS_PREVIA, ['valor' => '04252011000110'])->assertOk()->assertJsonPath('gratis.restantes', 0);
    Http::assertSentCount(2);

    // Acabou: a prévia não busca e avisa; a ficha ainda entra pelo que foi digitado, sem nome.
    $this->postJson(GRATIS_PREVIA, ['valor' => '19131243000197'])->assertOk()
        ->assertJsonPath('empresa', null)->assertJsonPath('gratis.mensagem', GRATIS_MENSAGEM_2);
    $this->postJson(GRATIS_ALVOS, ['valor' => '19131243000197'])->assertCreated()
        ->assertJsonPath('criada', true)->assertJsonPath('aviso', GRATIS_MENSAGEM_2);
    // O que já está no cache segue de graça, na prévia e ao criar a ficha.
    $this->postJson(GRATIS_PREVIA, ['valor' => '11222333000181'])->assertOk()
        ->assertJsonPath('empresa.razao_social', 'EMPRESA 11222333000181')->assertJsonMissingPath('gratis.mensagem');
    $this->postJson(GRATIS_ALVOS, ['valor' => '11222333000181'])->assertCreated()->assertJsonMissingPath('aviso');
    $this->assertDatabaseHas('pessoas', ['documento' => '11222333000181', 'nome' => 'EMPRESA 11222333000181']);
    $this->assertDatabaseHas('pessoas', ['documento' => '19131243000197', 'nome' => null]);
    Http::assertSentCount(2);
    $this->assertDatabaseCount('credit_transactions', 0);
});

it('criar a ficha sem a prévia no cache busca na origem e conta, uma vez por CNPJ no dia', function () {
    config()->set('trial.limite_gratuitas_dia', 5);
    gratisEstudioComLimite();
    gratisMinhaReceita();
    $admin = User::factory()->create(['is_admin' => true]);
    $this->actingAs($admin);

    $this->postJson(GRATIS_ALVOS, ['valor' => '04252011000110'])->assertCreated()->assertJsonMissingPath('aviso');
    expect(gratisStatus($admin)['usados'])->toBe(1);

    $this->postJson(GRATIS_PREVIA, ['valor' => '11222333000181'])->assertOk()->assertJsonPath('gratis.usados', 2);
    Cache::forget('consulta_cnpj_publica:v2:11222333000181');
    $this->postJson(GRATIS_ALVOS, ['valor' => '11222333000181'])->assertCreated()->assertJsonMissingPath('aviso');
    expect(gratisStatus($admin)['usados'])->toBe(2);
    Http::assertSentCount(3);
});

it('lote só pago não conta, e o lote misto conta 1 por alvo com fonte grátis', function () {
    Bus::fake();
    Http::fake();
    $user = User::factory()->create(['credits' => 100.0]);
    $alvos = gratisAlvos($user, 2);

    $this->actingAs($user)->postJson(GRATIS_EXECUTAR, [
        'participante_ids' => $alvos, 'fontes' => ['cnd_federal'], 'tab_id' => 'so-pago',
    ])->assertOk();
    expect(gratisStatus($user)['usados'])->toBe(0);

    $this->postJson(GRATIS_EXECUTAR, [
        'participante_ids' => $alvos, 'fontes' => ['cadastro', 'cnd_federal'], 'tab_id' => 'misto',
    ])->assertOk();
    $misto = ConsultaLote::where('tab_id', 'misto')->firstOrFail();
    expect($misto->creditos_cobrados)->toBeGreaterThan(0.0)
        ->and($misto->resultado_resumo['gratis_no_dia'])->toBe(2)
        ->and(gratisStatus($user)['usados'])->toBe(2);

    // O fechamento reescreve o resumo do lote e preserva a contagem do dia.
    app(\App\Services\Consultas\FecharLoteService::class)->fechar($misto->id);
    expect($misto->fresh()->resultado_resumo['gratis_no_dia'])->toBe(2)
        ->and(gratisStatus($user)['usados'])->toBe(2);
});

it('recusa a 16ª grátis num lote misto sem cobrar e sem criar lote', function () {
    Bus::fake();
    Http::fake();
    $user = User::factory()->create(['credits' => 20.0]);
    $alvo = gratisAlvos($user, 1);
    gratisLote($user, 15);

    $this->actingAs($user)->postJson(GRATIS_EXECUTAR, [
        'participante_ids' => $alvo, 'fontes' => ['cadastro', 'cnd_federal'], 'tab_id' => 'misto-16',
    ])->assertStatus(402)->assertJsonPath('error', GRATIS_MENSAGEM)->assertJsonPath('cap_gratuito.usados', 15);

    expect(ConsultaLote::where('tab_id', 'misto-16')->exists())->toBeFalse()
        ->and((float) $user->fresh()->credits)->toBe(20.0)
        ->and(SaldoTransacao::where('user_id', $user->id)->count())->toBe(0);
    $this->assertDatabaseCount('credit_transactions', 0);
});

it('assinante segue sem limite no lote misto', function () {
    Bus::fake();
    Http::fake();
    $this->seed(SubscriptionPlanSeeder::class);
    $user = User::factory()->create(['credits' => 100.0]);
    AccountSubscription::create([
        'user_id' => $user->id,
        'subscription_plan_id' => SubscriptionPlan::where('codigo', 'essencial')->firstOrFail()->id,
        'status' => AccountSubscription::STATUS_ATIVA,
        'ciclo' => 'mensal',
    ]);
    gratisLote($user, 40);

    $this->actingAs($user)->postJson(GRATIS_EXECUTAR, [
        'participante_ids' => gratisAlvos($user, 1), 'fontes' => ['cadastro', 'cnd_federal'], 'tab_id' => 'assinante-misto',
    ])->assertOk();
    expect(ConsultaLote::where('tab_id', 'assinante-misto')->firstOrFail()->resultado_resumo['gratis_no_dia'] ?? null)->toBeNull()
        ->and(gratisStatus($user))->toMatchArray(['bloqueado' => false, 'ilimitado' => true]);
});

it('a cotação do lote misto avisa a 16ª grátis antes do envio, com e sem o alvo na tela', function () {
    $user = User::factory()->create(['credits' => 100.0]);
    $alvos = gratisAlvos($user, 2);
    gratisLote($user, 14);
    $cotar = fn (array $fontes, array $extra = []) => $this->actingAs($user)->postJson('/app/consulta/nova/fontes/calcular-custo', [
        'fontes' => $fontes, 'quantidade' => 2, 'tipos_pessoa' => ['PJ'], 'tab_id' => 'cotacao-misto',
    ] + $extra)->assertOk();
    $dadosPf = ['dados_pf' => array_map(fn (int $id) => ['tipo' => 'participante', 'id' => $id], $alvos)];

    // Só pago: nada conta nas grátis.
    expect($cotar(['cnd_federal'], $dadosPf)->json('cap_gratuito'))->toBeNull();

    // Misto: os 2 alvos com fonte grátis passam das 15 (14 + 2), avisado na cotação.
    foreach ([$dadosPf, []] as $extra) {
        $resposta = $cotar(['cadastro', 'cnd_federal'], $extra);
        expect($resposta->json('custo_total_reais'))->toBeGreaterThan(0)
            ->and($resposta->json('cap_gratuito'))->toMatchArray([
                'usados' => 14, 'sobram' => 0, 'bloqueado' => true, 'mensagem' => GRATIS_MENSAGEM,
            ]);
    }

    // Com 13 usadas os 2 cabem: sem aviso, e o selo leva o número depois desta.
    ConsultaLote::query()->update(['total_participantes' => 13]);
    expect($cotar(['cadastro', 'cnd_federal'], $dadosPf)->json('cap_gratuito'))
        ->toMatchArray(['usados' => 13, 'sobram' => 0, 'bloqueado' => false]);
    expect(ConsultaLote::count())->toBe(1);
});
