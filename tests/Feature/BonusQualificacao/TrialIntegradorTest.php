<?php

use App\Models\SubscriptionPlan;
use App\Models\User;
use App\Services\Comercial\BonusQualificacaoService;
use App\Support\AcessoApi;
use App\Support\Api\FaixaPrecoApi;
use App\Support\Consultas\PrecoOnr;
use App\Support\Planos\EscadaPlanos;
use App\Support\TrialOferta;
use Database\Seeders\SubscriptionPlanSeeder;

/*
 * Trial de integrador (Felipe, 11/11/2026): quem vem integrar por API recebe o plano Integrador
 * por 15 dias, e não o Comercial de 7. O trial precisa valer em todo lugar que pergunta "qual é
 * o plano desta conta" — taxa de cartório, preço por requisição e porta da API.
 */

uses(\Illuminate\Foundation\Testing\RefreshDatabase::class);

beforeEach(function () {
    \Illuminate\Support\Facades\Queue::fake();
    $this->seed(SubscriptionPlanSeeder::class);
    config()->set('api.liberacao_manual', true);
});

function pedidoDeTrialIntegrador(): array
{
    $dono = User::factory()->create(['credits' => 0, 'email_verified_at' => now()]);
    $admin = User::factory()->create(['is_admin' => true]);
    $q = app(BonusQualificacaoService::class)->enviar($dono, [
        'ferramenta_atual' => 'jusbrasil', 'gasto_mensal' => '100_500',
        'tamanho_operacao' => '11_50', 'usuarios' => '2_5',
        'consultas_prioritarias' => ['certidoes', 'processos'],
        'decisor' => 'eu', 'prazo_decisao' => 'este_mes', 'como_conheceu' => 'google',
        'site_ou_instagram' => '@escritorio', 'resolver_agora' => 'Integrar certidão de inteiro teor por API.',
        'disponibilidade' => ['seg_manha', 'qua_tarde'],
    ]);

    return [$dono->fresh(), $admin, $q];
}

// 07/12/2026 (Felipe): o Integrador saiu da venda e o teste dele saiu da concessão. Quem já tinha o
// trial segue com ele até vencer (o leitor de `trial_source` continua aceitando o valor antigo).
it('o trial de integrador saiu da concessão', function () {
    [$dono, $admin, $q] = pedidoDeTrialIntegrador();

    expect(array_keys(TrialOferta::concessiveis()))->toBe([TrialOferta::MANUAL_COMERCIAL])
        ->and(fn () => app(BonusQualificacaoService::class)->concluir($q, $admin, 0, null, TrialOferta::MANUAL_INTEGRADOR))
        ->toThrow(\App\Services\Comercial\BonusQualificacaoRecusado::class)
        ->and($dono->fresh()->trial_source)->toBeNull();
});

it('o trial de integrador já concedido segue com a taxa de cartório e o preço de assinante, e abre a porta', function () {
    // CNDT pelo robô próprio, como em produção: o default do código é a revenda.
    config(['consultas.cndt_provider' => 'rpa_cndt']);
    [$dono, $admin, $q] = pedidoDeTrialIntegrador();
    $antes = FaixaPrecoApi::de('cndt', $dono->id);

    // Concedido antes de 07/12/2026: gravado direto, como estava no banco.
    $dono->forceFill(['trial_used' => true, 'trial_started_at' => now(), 'trial_expires_at' => now()->addDays(15),
        'trial_source' => TrialOferta::MANUAL_INTEGRADOR])->save();
    $dono->refresh();

    expect(PrecoOnr::condicao('registradores_certidao', ['canal' => 'api', 'user_id' => $dono->id])['taxa'] ?? null)
        ->toBe((float) config('planos.integradores.integrador.taxas.registradores_certidao'))
        ->and($antes)->toBe((float) config('api.faixa_propria_avulsa'))
        ->and(FaixaPrecoApi::de('cndt', $dono->id))->toBe((float) config('api.faixa_propria'))
        ->and(AcessoApi::liberado($dono->ownedAccount()->first()))->toBeTrue();
});

it('o trial padrão continua sendo o manual comercial, de 3 dias', function () {
    [$dono, $admin, $q] = pedidoDeTrialIntegrador();

    app(BonusQualificacaoService::class)->concluir($q, $admin);
    $dono->refresh();

    expect($dono->trial_source)->toBe(TrialOferta::MANUAL_COMERCIAL)
        ->and(round($dono->trial_started_at->diffInDays($dono->trial_expires_at)))->toBe(3.0)
        ->and(EscadaPlanos::caps($dono)['categoria'] ?? null)->not->toBe(SubscriptionPlan::CATEGORIA_INTEGRADOR);
});

it('recusa tipo de trial desconhecido', function () {
    [$dono, $admin, $q] = pedidoDeTrialIntegrador();

    expect(fn () => app(BonusQualificacaoService::class)->concluir($q, $admin, 0, null, 'trial_inventado'))
        ->toThrow(\App\Services\Comercial\BonusQualificacaoRecusado::class);
});
