<?php

use App\Models\AccountMember;
use App\Models\AccountSubscription;
use App\Models\Processo;
use App\Models\SubscriptionPlan;
use App\Models\User;
use App\Services\Accounts\AccountService;
use App\Services\Consultas\Dto\ResultadoFonte;
use App\Services\Consultas\Persistencia\PersistenciaCnpj;
use App\Support\Planos\PlanoDaConta;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;

uses(RefreshDatabase::class);

/**
 * Felipe, 23/10/2026: "seria bom exibir o plano do usuário" na trilha. O plano é da CONTA — o
 * membro herda o do dono —, resolvido pela mesma regra da lista de usuários do admin.
 */
beforeEach(function () {
    $this->seed([\Database\Seeders\SubscriptionPlanSeeder::class]);
    $this->admin = User::factory()->create(['is_admin' => true]);
});

function tpAssinar(User $user, string $codigo): string
{
    AccountSubscription::create([
        'user_id' => $user->id,
        'subscription_plan_id' => SubscriptionPlan::where('codigo', $codigo)->value('id'),
        'status' => 'ativa', 'ciclo' => 'mensal', 'iniciada_em' => now()->subDays(3), 'renova_em' => now()->addDays(27),
    ]);

    return (string) SubscriptionPlan::where('codigo', $codigo)->value('nome');
}

function tpLoteCom(): array
{
    [$loteId, $participanteId, $userId] = montarLoteParticipante();
    (new PersistenciaCnpj)->gravar($loteId, 'participante', $participanteId, new ResultadoFonte(
        chave: 'cnd_federal', dados: ['cnd_federal' => ['status' => 'REGULAR'], 'consultas_realizadas' => ['cnd_federal']],
        status: 'sucesso', custoCreditos: 0.40, billable: true, codigo: 200,
    ));

    return [$loteId, User::findOrFail($userId)];
}

function tpQuem(string $html, string $marcador): string
{
    preg_match('/'.$marcador.'.*?data-col="quem"[^>]*>(.*?)<\/td>/s', $html, $m);

    return trim(preg_replace('/\s+/', ' ', strip_tags($m[1] ?? '')));
}

test('cada pedido mostra o plano da conta: pago, gratuito e trial', function () {
    [$pago, $donoPago] = tpLoteCom();
    $nomePlano = tpAssinar($donoPago, 'escritorio');
    [$gratis] = tpLoteCom();
    [$emTrial, $donoTrial] = tpLoteCom();
    $donoTrial->update(['trial_used' => true, 'trial_started_at' => now()->subDay(), 'trial_expires_at' => now()->addDays(6)]);

    $html = $this->actingAs($this->admin)->get('/app/admin/consultas?gaveta=trilha')->assertOk()->getContent();

    expect(tpQuem($html, 'data-consulta-lote="'.$pago.'"'))->toContain($nomePlano)
        ->and(tpQuem($html, 'data-consulta-lote="'.$gratis.'"'))->toContain('Gratuito')
        ->and(tpQuem($html, 'data-consulta-lote="'.$emTrial.'"'))->toContain('trial');
});

test('o membro herda o plano do dono, sem consulta por linha', function () {
    $dono = User::factory()->create();
    $conta = app(AccountService::class)->ensureForOwner($dono)->account;
    $nomePlano = tpAssinar($dono, 'profissional');
    $membro = User::factory()->create();
    AccountMember::create(['account_id' => $conta->id, 'user_id' => $membro->id, 'papel' => 'operador']);
    $sozinho = User::factory()->create();

    DB::enableQueryLog();
    $planos = PlanoDaConta::deUsuarios([$dono->id, $membro->id, $sozinho->id, null, $dono->id]);
    $consultas = count(DB::getQueryLog());
    DB::disableQueryLog();

    expect($planos[$dono->id]['nome'])->toBe($nomePlano)
        ->and($planos[$membro->id]['nome'])->toBe($nomePlano)
        ->and($planos[$sozinho->id]['nome'])->toBe('Gratuito')
        ->and($planos[$dono->id]['trial'])->toBeFalse()
        ->and($planos[$dono->id]['expira_rotulo'])->toBe('renova')
        ->and($planos)->toHaveCount(3)
        ->and($consultas)->toBeLessThan(15);
});

test('a aba de processos também mostra o plano da conta', function () {
    $dono = User::factory()->create();
    $nomePlano = tpAssinar($dono, 'essencial');
    $processo = Processo::create(['user_id' => $dono->id, 'numero_cnj' => '00000010020258260100', 'tribunal' => '8.26',
        'monitorado' => true, 'monitorado_desde' => now()]);

    $html = $this->actingAs($this->admin)->get('/app/admin/consultas?gaveta=trilha&aba=processos')->assertOk()->getContent();

    expect(tpQuem($html, 'data-monitoramento-alvo="processo:'.$processo->id.'"'))->toContain($nomePlano);
});
