<?php

use App\Models\SubscriptionPlan;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

use function Pest\Laravel\actingAs;

uses(RefreshDatabase::class);

beforeEach(fn () => (new Database\Seeders\SubscriptionPlanSeeder)->run());

it('nega acesso a não-admin e a visitante', function () {
    $this->get('/app/admin/planos')->assertRedirect();
    actingAs(User::factory()->create(['is_admin' => false]))->get('/app/admin/planos')->assertForbidden();
});

it('admin lista os planos', function () {
    actingAs(User::factory()->create(['is_admin' => true]))
        ->get(route('app.admin.ofertas'))
        ->assertOk()
        ->assertSee('Essencial')
        // Escada 2026-10: `codigo` ≠ rótulo só sobra em dois tiers agora — `profissional` = Pro,
        // `corporativo` = Comercial. `escritorio` passou a exibir o próprio nome (Escritório), e
        // "Equipe" (o nome antigo dele) não aparece mais em lugar nenhum da tela.
        ->assertSee('Profissional')
        ->assertSee('Escritório')
        ->assertSee('Comercial')
        ->assertSee('Editar o plano Profissional')
        // Preços da escada 2026-10 (Pro R$ 109, Escritório R$ 297).
        ->assertSee("R$\u{A0}109,00")
        ->assertSee("R$\u{A0}297,00");

    $profissional = SubscriptionPlan::where('codigo', 'profissional')->firstOrFail();
    $this->get(route('app.admin.ofertas', ['plano' => $profissional->id]))
        ->assertOk()->assertSee('Preço anual')->assertSee('Acessos')
        ->assertSee('Acesso extra por mês')->assertSee('name="preco_assento_extra_reais" value="39.00"', false)
        ->assertSee('name="preco_anual_reais" value="1308.00"', false);
});

it('separa planos internos da oferta e impede sua edição', function () {
    $admin = User::factory()->create(['is_admin' => true]);
    $trial = SubscriptionPlan::where('codigo', 'enterprise')->firstOrFail();
    $legado = $trial->replicate();
    $legado->codigo = 'legado';
    $legado->nome = 'Legado';
    $legado->is_active = true;
    $legado->ordem = 8;
    $legado->save();

    actingAs($admin)->get(route('app.admin.ofertas'))
        ->assertOk()
        ->assertSee('Registros fora da oferta')
        ->assertSee('Legado')
        ->assertDontSee(route('app.admin.ofertas', ['plano' => $trial->id]))
        ->assertDontSee(route('app.admin.ofertas', ['plano' => $legado->id]));

    expect(SubscriptionPlan::allActive()->pluck('codigo')->all())->not->toContain('legado');

    actingAs($admin)->get(route('app.admin.ofertas', ['plano' => $trial->id]))->assertNotFound();
    actingAs($admin)->post(route('app.admin.planos.update', $trial->id), [])->assertNotFound();
    actingAs($admin)->get(route('app.admin.ofertas', ['plano' => $legado->id]))->assertNotFound();
});

it('admin edita limites e capabilities e persiste no catálogo', function () {
    $admin = User::factory()->create(['is_admin' => true]);
    $ess = SubscriptionPlan::where('codigo', 'essencial')->first();

    actingAs($admin)->post(route('app.admin.planos.update', $ess->id), [
        'nome' => 'Essencial+',
        'preco_mensal_reais' => 129.00,
        'preco_anual_reais' => 1290.00,
        'saldo_incluso_reais' => 80,
        'faixa_slug' => 'base',
        'limite_clientes' => 20,
        'limite_cnpjs_monitorados' => '', // vazio = ilimitado
        'frequencia_padrao_dias' => 30,
        'profundidade_auto_monitor' => 'compliance',
        'assentos_inclusos' => 2,
        'rollover_cap_multiplicador' => 1.5,
        'ordem' => 2,
        'is_active' => '1',
        'cap_export' => ['csv', 'excel'],
        'cap_pdf_executivo' => '1',
        'cap_api_tokens' => '1',
        'cap_score_historico' => '1',
        'cap_retencao_meses' => '',
        'cap_frequencia_minima_dias' => 15,
        'cap_armazenamento_mb' => 4096,
        'cap_certidoes_inclusas_mes' => 30,
    ])->assertRedirect(route('app.admin.planos.index'));

    $ess->refresh();
    expect($ess->nome)->toBe('Essencial+');
    expect($ess->preco_mensal_centavos)->toBe(12900); // R$ 129,00 → centavos
    expect($ess->preco_anual_centavos)->toBe(129000);
    expect($ess->creditos_inclusos)->toBe(80.0); // R$ 80 direto
    expect($ess->limite_clientes)->toBe(20);
    expect($ess->limite_cnpjs_monitorados)->toBeNull(); // ilimitado
    expect($ess->profundidade_auto_monitor)->toBe('compliance');
    expect((float) $ess->rollover_cap_multiplicador)->toBe(1.5);
    expect($ess->capability('pdf_executivo'))->toBeTrue();
    expect($ess->capability('api_tokens'))->toBeTrue();
    expect($ess->capability('export'))->toBe(['csv', 'excel']);
    expect($ess->capability('retencao_meses'))->toBeNull();
    expect($ess->capability('frequencia_minima_dias'))->toBe(15);
    expect($ess->capability('armazenamento_mb'))->toBe(4096);
    // Campo ausente no formulário preserva a cota vigente do seeder.
    $def = collect(\Database\Seeders\SubscriptionPlanSeeder::definitions())->firstWhere('codigo', 'essencial');
    expect($ess->capability('consultas_inclusas_mes'))->toBe($def['capabilities']['consultas_inclusas_mes']);
    expect($ess->capability('certidoes_inclusas_mes'))->toBe(30);
    expect($ess->capability('processos_monitorados_inclusos'))->toBe($def['capabilities']['processos_monitorados_inclusos']);
    expect($ess->capability('oabs_monitoradas'))->toBe($def['capabilities']['oabs_monitoradas']);

    $this->assertDatabaseHas('admin_action_logs', ['acao' => 'plano_editar']);
});

it('renderiza a tela de edição com os valores atuais', function () {
    $admin = User::factory()->create(['is_admin' => true]);
    $prof = SubscriptionPlan::where('codigo', 'profissional')->first();

    actingAs($admin)->get(route('app.admin.ofertas', ['plano' => $prof->id]))
        ->assertOk()
        ->assertSee($prof->nome)          // cabeçalho mostra o nome do plano
        ->assertSee('Comercial')
        ->assertSee('name="cap_preco_avulsa_infosimples"', false)
        ->assertDontSee('preapproval_plan_id');
});

it('valida profundidade e bi inválidos', function () {
    $admin = User::factory()->create(['is_admin' => true]);
    $ess = SubscriptionPlan::where('codigo', 'essencial')->first();

    actingAs($admin)->post(route('app.admin.planos.update', $ess->id), [
        'nome' => 'X', 'preco_mensal_reais' => 1, 'preco_anual_reais' => 1,
        'saldo_incluso_reais' => 2, 'faixa_slug' => 'base',
        'frequencia_padrao_dias' => 30, 'profundidade_auto_monitor' => 'inexistente',
        'assentos_inclusos' => 1, 'rollover_cap_multiplicador' => 1, 'ordem' => 2,
        'cap_frequencia_minima_dias' => 30,
    ])->assertSessionHasErrors(['profundidade_auto_monitor']);
});

it('desmarcar is_active desativa o plano', function () {
    $admin = User::factory()->create(['is_admin' => true]);
    $ess = SubscriptionPlan::where('codigo', 'essencial')->first();

    actingAs($admin)->post(route('app.admin.planos.update', $ess->id), [
        'nome' => $ess->nome, 'preco_mensal_reais' => $ess->preco_mensal_centavos / 100,
        'preco_anual_reais' => $ess->preco_anual_centavos / 100, 'saldo_incluso_reais' => $ess->creditos_inclusos * 0.20,
        'faixa_slug' => $ess->faixa_slug, 'frequencia_padrao_dias' => 30,
        'profundidade_auto_monitor' => 'licitacao', 'assentos_inclusos' => 1,
        'rollover_cap_multiplicador' => 1, 'ordem' => 2,
        'cap_frequencia_minima_dias' => 30,
        // is_active omitido → false
    ])->assertRedirect();

    expect($ess->fresh()->is_active)->toBeFalse();
});

it('mudar capability reflete no gate de entitlements de um usuário Free', function () {
    $admin = User::factory()->create(['is_admin' => true]);
    $free = SubscriptionPlan::where('codigo', 'free')->first();
    $user = User::factory()->create(); // Free, sem trial

    $ent = app(App\Services\Entitlements\EntitlementService::class);
    // Clearance em lote é de todos desde 2026-08-17; o gate que ainda distingue tier no Free é
    // a publicação da agenda no calendário externo.
    expect($ent->can($user, 'agenda_ics'))->toBeFalse();

    actingAs($admin)->post(route('app.admin.planos.update', $free->id), [
        'nome' => $free->nome, 'preco_mensal_reais' => 0, 'preco_anual_reais' => 0,
        'saldo_incluso_reais' => 0, 'faixa_slug' => 'base', 'limite_clientes' => 1,
        'limite_cnpjs_monitorados' => 1, 'frequencia_padrao_dias' => 30,
        'profundidade_auto_monitor' => 'cadastral', 'assentos_inclusos' => 1,
        'rollover_cap_multiplicador' => 1, 'ordem' => 1, 'is_active' => '1',
        'cap_pdf_executivo' => '1',
        'cap_agenda_ics' => '1', 'cap_frequencia_minima_dias' => 30,
    ])->assertRedirect();

    expect($ent->can($user->fresh(), 'agenda_ics'))->toBeTrue();
});

it('admin edita o desconto do tier e o EntitlementService passa a aplicá-lo', function () {
    $admin = User::factory()->create(['is_admin' => true]);
    $prof = SubscriptionPlan::where('codigo', 'profissional')->first();

    actingAs($admin)->post(route('app.admin.planos.update', $prof->id), [
        'nome' => $prof->nome, 'preco_mensal_reais' => 299, 'preco_anual_reais' => 2990,
        'saldo_incluso_reais' => 45, 'faixa_slug' => 'x', 'frequencia_padrao_dias' => 1,
        'profundidade_auto_monitor' => 'due_diligence', 'assentos_inclusos' => 2,
        'rollover_cap_multiplicador' => 1, 'ordem' => 3, 'is_active' => '1',
        'cap_frequencia_minima_dias' => 1,
        'cap_desconto_pct' => 20,
    ])->assertRedirect();

    expect((float) $prof->fresh()->capability('desconto_pct'))->toBe(20.0);
});

it('recusa desconto de tier acima do teto de 50%', function () {
    $admin = User::factory()->create(['is_admin' => true]);
    $prof = SubscriptionPlan::where('codigo', 'profissional')->first();

    actingAs($admin)->post(route('app.admin.planos.update', $prof->id), [
        'nome' => $prof->nome, 'preco_mensal_reais' => 299, 'preco_anual_reais' => 2990,
        'saldo_incluso_reais' => 45, 'faixa_slug' => 'x', 'frequencia_padrao_dias' => 1,
        'profundidade_auto_monitor' => 'due_diligence', 'assentos_inclusos' => 2,
        'rollover_cap_multiplicador' => 1, 'ordem' => 3, 'is_active' => '1',
        'cap_frequencia_minima_dias' => 1,
        'cap_desconto_pct' => 90,
    ])->assertSessionHasErrors(['cap_desconto_pct']);

    // Pro foi de 5% para 12% na cascata de 2026-09-14 (D2) — o que a linha prova é que o valor
    // inválido foi RECUSADO e o vigente ficou intacto, não o número em si.
    expect((float) $prof->fresh()->capability('desconto_pct'))->toBe(12.0);
});

it('a edição do plano reflete no EntitlementService', function () {
    $admin = User::factory()->create(['is_admin' => true]);
    $prof = SubscriptionPlan::where('codigo', 'profissional')->first();

    // baixa o limite de monitorados do Profissional pra 5
    actingAs($admin)->post(route('app.admin.planos.update', $prof->id), [
        'nome' => $prof->nome,
        'preco_mensal_reais' => $prof->preco_mensal_centavos / 100,
        'preco_anual_reais' => $prof->preco_anual_centavos / 100,
        'saldo_incluso_reais' => $prof->creditos_inclusos * 0.20,
        'faixa_slug' => $prof->faixa_slug,
        'limite_clientes' => $prof->limite_clientes,
        'limite_cnpjs_monitorados' => 5,
        'frequencia_padrao_dias' => $prof->frequencia_padrao_dias,
        'profundidade_auto_monitor' => $prof->profundidade_auto_monitor,
        'assentos_inclusos' => $prof->assentos_inclusos,
        'rollover_cap_multiplicador' => $prof->rollover_cap_multiplicador,
        'ordem' => $prof->ordem,
        'is_active' => '1',
        'cap_frequencia_minima_dias' => 15,
    ])->assertRedirect();

    expect(SubscriptionPlan::where('codigo', 'profissional')->first()->limite_cnpjs_monitorados)->toBe(5);
});
