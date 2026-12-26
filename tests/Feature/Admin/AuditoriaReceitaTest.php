<?php

use App\Models\User;
use App\Services\Admin\AuditoriaReceitaService;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

function pagarAuditoria(User $user, float $valor): void
{
    $sub = $user->subscription;
    \App\Models\MercadoPagoPayment::create(['user_id' => $user->id, 'account_subscription_id' => $sub->id,
        'tipo' => 'subscription', 'status' => 'approved', 'valor' => $valor, 'creditos' => 0,
        'pacote' => $sub->plan->codigo, 'idempotency_key' => (string) \Illuminate\Support\Str::uuid()]);
}

beforeEach(function () {
    // `Marca::dominio()` deriva de `app.url`, e o container de teste monta o `.env` de prod só
    // para boot. Fixar aqui deixa a regra de "conta interna" independente do ambiente.
    config()->set('app.url', 'https://oficialdata.com.br');
});

it('tira conta admin e conta do domínio próprio do MRR, mas as mostra classificadas', function () {
    $cliente = User::factory()->create(['email' => 'cliente@empresa.com.br']);
    assinarPlanoTeste($cliente, 'enterprise');
    pagarAuditoria($cliente, 3000);

    $admin = User::factory()->create(['email' => 'operador@gmail.com', 'is_admin' => true]);
    assinarPlanoTeste($admin, 'enterprise');

    $interna = User::factory()->create(['email' => 'demo.video@oficialdata.com.br']);
    assinarPlanoTeste($interna, 'escritorio');

    $mrr = app(AuditoriaReceitaService::class)->mrr();

    expect($mrr['total'])->toBe(3000.00)
        ->and($mrr['contagem'])->toBe(1)
        ->and($mrr['total_geral'])->toBe(3000.00)
        ->and($mrr['contagem_geral'])->toBe(3);

    expect($mrr['grupos']['cliente']['linhas'])->toHaveCount(1)
        ->and($mrr['grupos']['cliente']['linhas'][0]['email'])->toBe('cliente@empresa.com.br');

    $internas = collect($mrr['grupos']['interna']['linhas'])->pluck('email')->all();

    expect($internas)->toEqualCanonicalizing(['operador@gmail.com', 'demo.video@oficialdata.com.br'])
        ->and($mrr['grupos']['interna']['total'])->toBe(0.00);
});

it('mensaliza o ciclo anual dividindo por 12', function () {
    $cliente = User::factory()->create(['email' => 'anual@empresa.com.br']);
    assinarPlanoTeste($cliente, 'essencial');
    $cliente->subscription()->update(['ciclo' => 'anual']);
    pagarAuditoria($cliente, 990);

    $mrr = app(AuditoriaReceitaService::class)->mrr();

    // R$ 990,00/ano ÷ 12 — e não os R$ 99,00 da coluna mensal.
    expect($mrr['total'])->toBe(82.50)
        ->and($mrr['grupos']['cliente']['linhas'][0]['origem'])->toBe('pagamento');
});

it('no plano personalizado usa a mensalidade do acordo, não a coluna do plano', function () {
    $cliente = User::factory()->create(['email' => 'acordo@empresa.com.br']);
    (new \Database\Seeders\PlanoPersonalizadoSeeder)->run();
    assinarPlanoTeste($cliente, 'personalizado');
    $cliente->subscription()->update([
        'acordo_personalizado' => [
            'rotulo' => 'Brasil Salomão',
            'mensalidade_centavos' => 80000,
            'cobranca' => 'administrativa',
            'termina_em' => null,
        ],
    ]);

    pagarAuditoria($cliente, 800);
    $mrr = app(AuditoriaReceitaService::class)->mrr();
    $linha = $mrr['grupos']['cliente']['linhas'][0];

    // A linha `personalizado` do catálogo tem preco_mensal_centavos = 0: sem ler o acordo, um
    // cliente negociado desaparece do MRR.
    expect($mrr['total'])->toBe(800.00)
        ->and($linha['origem'])->toBe('pagamento')
        ->and($linha['plano'])->toBe('Brasil Salomão');
});

it('sinaliza acordo sem mensalidade informada em vez de somar zero calado', function () {
    $cliente = User::factory()->create(['email' => 'semvalor@empresa.com.br']);
    (new \Database\Seeders\PlanoPersonalizadoSeeder)->run();
    assinarPlanoTeste($cliente, 'personalizado');
    $cliente->subscription()->update([
        'acordo_personalizado' => ['rotulo' => 'Sem valor', 'mensalidade_centavos' => null, 'termina_em' => null],
    ]);

    $linha = app(AuditoriaReceitaService::class)->mrr()['grupos']['sem_pagamento']['linhas'][0];

    expect($linha['valor'])->toBe(0.0)
        ->and($linha['sinais'])->toContain('Mensalidade não informada no acordo');
});

it('tira do MRR a assinatura paga com renova_em no passado, e diz desde quando', function () {
    $cliente = User::factory()->create(['email' => 'vencida@empresa.com.br']);
    assinarPlanoTeste($cliente, 'escritorio');
    $cliente->subscription()->update(['renova_em' => now()->subDays(4)]);

    $mrr = app(AuditoriaReceitaService::class)->mrr();

    // Nada expira plano pago sozinho: sem este corte a assinatura vencida soma no MRR para sempre.
    expect($mrr['total'])->toBe(0.0)
        ->and($mrr['contagem'])->toBe(0)
        ->and($mrr['grupos']['vencida']['total'])->toBe(297.00)
        ->and($mrr['grupos']['vencida']['linhas'][0]['motivo'])->toContain('Venceu em');
});

it('tira do MRR o acordo personalizado cujo termina_em já passou', function () {
    $cliente = User::factory()->create(['email' => 'acordovencido@empresa.com.br']);
    (new \Database\Seeders\PlanoPersonalizadoSeeder)->run();
    assinarPlanoTeste($cliente, 'personalizado');
    // O personalizado tem `renova_em` forçado a null (AdminAcaoService): quem marca o fim é o acordo.
    $cliente->subscription()->update([
        'renova_em' => null,
        'acordo_personalizado' => [
            'rotulo' => 'Acordo curto',
            'mensalidade_centavos' => 50000,
            'termina_em' => now()->subDay()->toIso8601String(),
        ],
    ]);

    $mrr = app(AuditoriaReceitaService::class)->mrr();

    expect($mrr['total'])->toBe(0.0)
        ->and($mrr['grupos']['vencida']['total'])->toBe(500.00);
});

it('conta interna vencida é contada como interna, nunca nas duas', function () {
    $admin = User::factory()->create(['email' => 'op@gmail.com', 'is_admin' => true]);
    assinarPlanoTeste($admin, 'escritorio');
    $admin->subscription()->update(['renova_em' => now()->subMonth()]);

    $mrr = app(AuditoriaReceitaService::class)->mrr();

    expect($mrr['grupos']['interna']['linhas'])->toHaveCount(1)
        ->and($mrr['grupos']['vencida']['linhas'])->toHaveCount(0)
        ->and($mrr['total_geral'])->toBe(0.00);
});

it('mantém no MRR a assinatura cujo renova_em ainda está no futuro', function () {
    $cliente = User::factory()->create(['email' => 'emdia@empresa.com.br']);
    assinarPlanoTeste($cliente, 'escritorio');
    $cliente->subscription()->update(['renova_em' => now()->addDays(10)]);
    pagarAuditoria($cliente, 297);

    expect(app(AuditoriaReceitaService::class)->mrr()['total'])->toBe(297.00);
});

it('não soma add-on no MRR — ele é debitado do saldo, e já foi contado como recarga', function () {
    $cliente = User::factory()->create(['email' => 'comaddon@empresa.com.br']);
    assinarPlanoTeste($cliente, 'escritorio');
    $cliente->subscription()->update(['assentos_extras' => 2, 'espaco_extra_pacotes' => 3]);
    pagarAuditoria($cliente, 297);

    $mrr = app(AuditoriaReceitaService::class)->mrr();
    $linha = $mrr['grupos']['cliente']['linhas'][0];

    // Assento a R$ 39 e pacote a R$ 19,90 sairiam do saldo pré-pago (AddonService), cujo pix já
    // aparece em "Receita aprovada": somar aqui contaria o mesmo real duas vezes no mesmo painel.
    expect($mrr['total'])->toBe(297.00)
        ->and($linha['sinais'])->toContain('2 assento(s) extra: cobrado do saldo, fora do MRR')
        ->and($linha['sinais'])->toContain('3 pacote(s) de espaço: cobrado do saldo, fora do MRR');
});

it('detalha a receita aprovada do período e separa o acumulado', function () {
    $pagante = User::factory()->create(['name' => 'Aline', 'email' => 'aline@empresa.com.br']);

    \Illuminate\Support\Facades\DB::table('mercado_pago_payments')->insert([
        [
            'user_id' => $pagante->id, 'pacote' => 'custom', 'status' => 'approved', 'valor' => 200.00,
            'creditos' => 200, 'idempotency_key' => 'idem-dentro', 'tipo' => 'avulso',
            'payment_method' => 'pix', 'mp_payment_id' => '176006909819',
            'created_at' => now()->subDays(3), 'updated_at' => now(),
        ],
        [
            'user_id' => $pagante->id, 'pacote' => 'custom', 'status' => 'approved', 'valor' => 100.00,
            'creditos' => 100, 'idempotency_key' => 'idem-fora', 'tipo' => 'avulso',
            'payment_method' => 'pix', 'mp_payment_id' => '177091244430',
            'created_at' => now()->subDays(90), 'updated_at' => now(),
        ],
        [
            'user_id' => $pagante->id, 'pacote' => 'custom', 'status' => 'cancelled', 'valor' => 999.00,
            'creditos' => 999, 'idempotency_key' => 'idem-cancelado', 'tipo' => 'avulso',
            'payment_method' => 'pix', 'mp_payment_id' => '9',
            'created_at' => now()->subDay(), 'updated_at' => now(),
        ],
    ]);

    $r = app(AuditoriaReceitaService::class)->receitaAprovada(now()->subDays(30)->toDateTimeString());

    expect($r['total'])->toBe(200.00)
        ->and($r['total_geral'])->toBe(300.00)
        ->and($r['linhas'])->toHaveCount(1);

    $linha = $r['linhas'][0];

    expect($linha['valor'])->toBe(200.00)
        ->and($linha['nome'])->toBe('Aline')
        ->and($linha['mp_payment_id'])->toBe('176006909819')
        ->and($linha['metodo'])->toBe('pix')
        ->and($linha['tipo'])->toBe('avulso');
});

it('sem recorte de período a receita aprovada lista tudo', function () {
    $pagante = User::factory()->create();

    \Illuminate\Support\Facades\DB::table('mercado_pago_payments')->insert([
        'user_id' => $pagante->id, 'pacote' => 'custom', 'status' => 'approved', 'valor' => 50.00,
        'creditos' => 50, 'idempotency_key' => 'idem-antiga', 'tipo' => 'avulso',
        'created_at' => now()->subDays(400), 'updated_at' => now(),
    ]);

    $r = app(AuditoriaReceitaService::class)->receitaAprovada(null);

    expect($r['total'])->toBe(50.00)->and($r['linhas'])->toHaveCount(1);
});

it('Dinheiro mostra a auditoria do MRR e da receita com as linhas que somam os totais', function () {
    $admin = User::factory()->create(['email' => 'op@gmail.com', 'is_admin' => true]);
    assinarPlanoTeste($admin, 'enterprise');

    $cliente = User::factory()->create(['name' => 'Lange Conti', 'email' => 'fabiana@lange.com.br']);
    assinarPlanoTeste($cliente, 'enterprise');
    pagarAuditoria($cliente, 3000);

    $vencida = User::factory()->create(['name' => 'Demo Antiga', 'email' => 'demo@empresa.com.br']);
    assinarPlanoTeste($vencida, 'escritorio');
    $vencida->subscription()->update(['renova_em' => now()->subDays(4)]);

    \Illuminate\Support\Facades\DB::table('mercado_pago_payments')->insert([
        'user_id' => $cliente->id, 'pacote' => 'custom', 'status' => 'approved', 'valor' => 200.00,
        'creditos' => 200, 'idempotency_key' => 'idem-http', 'tipo' => 'avulso',
        'payment_method' => 'pix', 'mp_payment_id' => '176006909819',
        'created_at' => now()->subDay(), 'updated_at' => now(),
    ]);

    $html = \Pest\Laravel\actingAs($admin)->get(route('app.admin.dinheiro', ['gaveta' => 'receita']))->assertOk()->getContent();

    // O card grande passa a valer só o cliente; a conta de operador e a vencida ficam visíveis,
    // mas fora da soma — é a diferença entre auditar e esconder.
    expect($html)
        ->toContain('MRR confirmado')
        ->toContain('Auditoria de receita')
        ->toContain('Clientes pagantes')
        ->toContain('Contas internas')
        ->toContain('Vencidas')
        ->toContain('Lange Conti')
        ->toContain('Conta de operador (is_admin)')
        ->toContain('Sem cobrança recorrente vinculada a gateway')
        ->toContain('176006909819');
});

it('não-admin não alcança a auditoria', function () {
    $u = User::factory()->create(['is_admin' => false]);

    \Pest\Laravel\actingAs($u)->get('/app/admin/central')->assertStatus(403);
});

it('separa cliente COM mensalidade de cliente em cortesia administrativa', function () {
    $pagante = User::factory()->create(['email' => 'paga@empresa.com.br']);
    assinarPlanoTeste($pagante, 'enterprise');
    pagarAuditoria($pagante, 3000);

    $cortesia = User::factory()->create(['email' => 'cortesia@empresa.com.br']);
    (new \Database\Seeders\PlanoPersonalizadoSeeder)->run();
    assinarPlanoTeste($cortesia, 'personalizado');
    $cortesia->subscription()->update([
        'acordo_personalizado' => [
            'rotulo' => 'Acordo cortesia',
            'mensalidade_centavos' => 0,
            'cobranca' => 'administrativa',
            'termina_em' => now()->addMonth()->toIso8601String(),
        ],
    ]);

    $mrr = app(AuditoriaReceitaService::class)->mrr();

    // Os dois são clientes, mas só um entra em "quantos pagam": chamar 2 de pagantes enquanto um
    // custa R$ 0 era exatamente o tipo de número redondo que motivou esta auditoria.
    expect($mrr['contagem'])->toBe(1)
        ->and($mrr['contagem_pagante'])->toBe(1)
        ->and($mrr['total'])->toBe(3000.00);

    $linhaCortesia = collect($mrr['grupos']['sem_pagamento']['linhas'])->firstWhere('email', 'cortesia@empresa.com.br');

    expect($linhaCortesia['sinais'])->toContain('Acordo sem mensalidade (cortesia administrativa)');
});
