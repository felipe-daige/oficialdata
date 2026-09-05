<?php

use App\Models\AccountActivityLog;
use App\Models\AccountMember;
use App\Models\SaldoTransacao;
use App\Services\Accounts\CotaMembroService;
use App\Services\SaldoService;
use App\Support\AccountContext;
use App\Support\TrilhaConta;
use Database\Seeders\SubscriptionPlanSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed(SubscriptionPlanSeeder::class);
    Cache::flush();
});

/** Liga o contexto de conta como se o colaborador estivesse numa requisição. */
function atuandoComo(App\Models\User $ator, App\Models\User $owner, AccountMember $membro): void
{
    app()->instance(AccountContext::class, new AccountContext(
        $ator, $owner, $membro->account()->first(), $membro
    ));
}

it('sem teto, o membro gasta o caixa da conta como sempre', function () {
    [$owner, $colaborador, $membro] = contaComColaborador();
    atuandoComo($colaborador, $owner, $membro);

    expect(app(SaldoService::class)->deduct($owner, 120.00, 'consulta_lote', 'Consulta'))->toBeTrue()
        ->and(round($owner->fresh()->credits, 2))->toBe(380.00);
});

it('o teto barra o débito mesmo com caixa cheio, e diz por quê', function () {
    [$owner, $colaborador, $membro] = contaComColaborador();
    atuandoComo($colaborador, $owner, $membro);

    app(CotaMembroService::class)->definir($membro, 50.00, $owner);
    $membro->refresh();
    atuandoComo($colaborador, $owner, $membro);

    $saldo = app(SaldoService::class);

    expect($saldo->deduct($owner, 120.00, 'consulta_lote', 'Consulta'))->toBeFalse()
        // O caixa não foi tocado: quem acabou foi a cota, não o dinheiro.
        ->and(round($owner->fresh()->credits, 2))->toBe(500.00)
        ->and($saldo->motivoIndisponibilidade($owner, 120.00))->toContain('limite de gasto');

    expect(AccountActivityLog::where('acao', TrilhaConta::COTA_ESTOUROU)->count())->toBe(1);
});

it('consumo é derivado do ledger e o estorno devolve cota sozinho', function () {
    [$owner, $colaborador, $membro] = contaComColaborador();
    atuandoComo($colaborador, $owner, $membro);
    app(CotaMembroService::class)->definir($membro, 200.00, $owner);
    $membro->refresh();
    atuandoComo($colaborador, $owner, $membro);

    $saldo = app(SaldoService::class);
    $origem = App\Models\Cliente::create([
        'user_id' => $owner->id, 'tipo_pessoa' => 'PJ', 'documento' => '00000000000191',
        'razao_social' => 'Origem do débito', 'is_empresa_propria' => true,
    ]);

    expect($saldo->deduct($owner, 80.00, 'consulta_lote', 'Consulta', $origem))->toBeTrue();

    $cotas = app(CotaMembroService::class);
    expect($cotas->consumido($membro->fresh()))->toBe(80.00)
        ->and($cotas->disponivel($membro->fresh()))->toBe(120.00);

    // Estorno no worker: SEM contexto de conta, exatamente como acontece no FecharLoteService.
    app()->forgetInstance(AccountContext::class);
    $saldo->add($owner, 30.00, 'consulta_refund', 'Fonte indisponível', $origem);

    // O crédito herdou o ator do débito de mesma origem, então a cota voltou junto.
    expect(SaldoTransacao::where('type', 'consulta_refund')->value('actor_user_id'))->toBe($colaborador->id)
        ->and($cotas->consumido($membro->fresh()))->toBe(50.00)
        ->and($cotas->disponivel($membro->fresh()))->toBe(150.00);
});

it('o dono nunca é barrado pelo próprio caixa', function () {
    [$owner] = contaComColaborador();
    $membershipDono = $owner->accountMembership()->first();
    atuandoComo($owner, $owner, $membershipDono);

    // Mesmo com uma cota gravada à força, o dono passa: `membroAtual()` devolve null para ele.
    $membershipDono->forceFill(['cota_reais' => 1.00, 'cota_definida_em' => now()])->save();

    expect(app(SaldoService::class)->deduct($owner, 100.00, 'consulta_lote', 'Consulta'))->toBeTrue();
});

it('somente o dono define teto de gasto', function () {
    [$owner, $colaborador, $membro] = contaComColaborador();

    // Administrador gere ACESSO, não caixa.
    $admin = App\Models\User::factory()->create();
    AccountMember::create([
        'account_id' => $membro->account_id,
        'user_id' => $admin->id,
        'papel' => AccountMember::PAPEL_ADMIN,
        'permissoes' => AccountMember::permissoesPadrao(AccountMember::PAPEL_ADMIN),
        'entrou_em' => now(),
    ]);

    $this->actingAs($admin)
        ->patch('/app/equipe/membros/'.$membro->id.'/cota', ['cota_reais' => 100])
        ->assertForbidden();

    $this->actingAs($owner)
        ->patch('/app/equipe/membros/'.$membro->id.'/cota', ['cota_reais' => 100])
        ->assertRedirect();

    expect((float) $membro->fresh()->cota_reais)->toBe(100.00);
});

it('recusa teto abaixo do que a pessoa já consumiu', function () {
    [$owner, $colaborador, $membro] = contaComColaborador();
    atuandoComo($colaborador, $owner, $membro);
    app(CotaMembroService::class)->definir($membro, 200.00, $owner);
    $membro->refresh();
    atuandoComo($colaborador, $owner, $membro);
    app(SaldoService::class)->deduct($owner, 90.00, 'consulta_lote', 'Consulta');

    app()->forgetInstance(AccountContext::class);

    $this->actingAs($owner)
        ->patch('/app/equipe/membros/'.$membro->id.'/cota', ['cota_reais' => 50])
        ->assertSessionHasErrors('cota_reais');

    expect((float) $membro->fresh()->cota_reais)->toBe(200.00);
});

it('remover o teto zera o marco para o gasto do período livre não voltar', function () {
    [$owner, $colaborador, $membro] = contaComColaborador();
    atuandoComo($colaborador, $owner, $membro);
    app(CotaMembroService::class)->definir($membro, 200.00, $owner);
    $membro->refresh();
    atuandoComo($colaborador, $owner, $membro);
    app(SaldoService::class)->deduct($owner, 90.00, 'consulta_lote', 'Consulta');

    app()->forgetInstance(AccountContext::class);
    $this->actingAs($owner)
        ->patch('/app/equipe/membros/'.$membro->id.'/cota', ['sem_teto' => 1])
        ->assertRedirect();

    $membro->refresh();
    expect($membro->cota_reais)->toBeNull()
        ->and($membro->cota_definida_em)->toBeNull()
        ->and(app(CotaMembroService::class)->disponivel($membro))->toBeNull();

    // Repasse novo começa do zero — o que foi gasto sem teto não vira dívida da cota nova.
    // `travel` porque `credit_transactions.created_at` tem precisão de SEGUNDO: sem avançar o
    // relógio, o débito de um instante atrás cai dentro do marco recém-criado.
    $this->travel(5)->seconds();
    app(CotaMembroService::class)->definir($membro, 100.00, $owner);
    $membro->refresh();
    expect(app(CotaMembroService::class)->consumido($membro))->toBe(0.00);
});
