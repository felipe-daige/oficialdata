<?php

use App\Models\Account;
use App\Models\Processo;
use App\Models\User;
use App\Services\Monitoramento\PrecoMonitoramento;
use App\Support\Consultas\CustoFonte;
use App\Support\Consultas\FranquiaConsumo;
use Database\Seeders\SubscriptionPlanSeeder;

uses(Illuminate\Foundation\Testing\RefreshDatabase::class);

/**
 * Franquia de monitoramento do topo (D15 + D16 — 2026-09-14).
 *
 * 🔴 A franquia é em PROCESSOS, não em varreduras: `VarrerProcessosMonitoradosCommand` agrupa
 * processos por chamada (mede "processos por chamada" como alavanca de margem), então contar
 * chamadas seria ambíguo por construção — e o cliente descobriria o limite na fatura, em vez de ao
 * ativar o 101º processo.
 *
 * ⚠️ Ela NÃO consome a franquia de consultas. Uma carteira de 100 processos em cadência diária
 * gera ~2.100 varreduras/mês e comeria 70% da franquia de consultas num processo de fundo que o
 * cliente não está olhando — e as consultas que ele de fato clica passariam a ser cobradas.
 */
beforeEach(fn () => (new SubscriptionPlanSeeder)->run());

function assinanteDaFranquiaProcessos(string $codigo = 'enterprise'): User
{
    $user = usuarioNoPlano($codigo);
    Account::create(['owner_user_id' => $user->id, 'nome' => 'Conta '.$user->id]);

    return $user->fresh();
}

function monitorarNaFranquia(User $user, int $quantos): void
{
    foreach (range(1, $quantos) as $i) {
        Processo::create([
            'user_id' => $user->id,
            'numero_cnj' => str_pad((string) $i, 20, '0', STR_PAD_LEFT),
            'monitorado' => true,
            'monitorado_desde' => now(),
        ]);
    }
}

test('varredura sai R$ 0,00 dentro da franquia de 100 processos', function () {
    $user = assinanteDaFranquiaProcessos();
    monitorarNaFranquia($user, 10);

    // `trt_processos` custa R$ 0,20 de provedor — sem a franquia o tier pagaria esse repasse.
    expect(app(PrecoMonitoramento::class)->porVarreduraDe($user->fresh(), 'trt_processos'))->toBe(0.0);
});

test('🔴 acima de 100 processos a varredura volta ao custo da fonte', function () {
    $user = assinanteDaFranquiaProcessos();
    monitorarNaFranquia($user, 101);

    expect(app(PrecoMonitoramento::class)->porVarreduraDe($user->fresh(), 'trt_processos'))
        ->toBe(CustoFonte::de('trt_processos'))
        ->and(CustoFonte::de('trt_processos'))->toBeGreaterThan(0.0);
});

test('fonte propria segue R$ 0,00 mesmo acima da franquia', function () {
    $user = assinanteDaFranquiaProcessos();
    monitorarNaFranquia($user, 101);

    // e-SAJ não tem provedor cobrando: o custo real é zero e cobrar seria inventar um número.
    expect(app(PrecoMonitoramento::class)->porVarreduraDe($user->fresh(), 'tjsp_esaj_primeiro_grau'))
        ->toBe(0.0);
});

test('plano SEM franquia nao ganha varredura gratis por omissao', function () {
    // Plano que paga AO CUSTO e NÃO declara franquia de processos: nunca deve cair em R$ 0,00 por
    // ausência de capability.
    //
    // 🔴 A cota é retirada aqui de propósito. O Comercial passou a incluir 100 processos em
    // 2026-10-31, então com 10 monitorados ele estaria DENTRO da cota e o teste mediria o incluso
    // (R$ 0,00) em vez do invariante — vermelho que não seria regressão.
    $user = assinanteDaFranquiaProcessos('corporativo');
    $plano = App\Models\SubscriptionPlan::where('codigo', 'corporativo')->firstOrFail();
    $plano->update(['capabilities' => array_replace(
        (array) $plano->capabilities, ['processos_monitorados_inclusos' => 0],
    )]);
    monitorarNaFranquia($user, 10);

    expect(app(PrecoMonitoramento::class)->porVarreduraDe($user->fresh(), 'trt_processos'))
        ->toBe(CustoFonte::de('trt_processos'));
});

test('a franquia de processos NAO decrementa a de consultas (D16)', function () {
    $user = assinanteDaFranquiaProcessos();
    monitorarNaFranquia($user, 100);

    $franquia = FranquiaConsumo::paraUsuario($user->id);

    expect($franquia['processos']['usado'])->toBe(100)
        ->and($franquia['consultas']['usado'])->toBe(0)
        ->and($franquia['consultas']['dentro'])->toBeTrue();
});

test('a escada por fonte continua vencendo a franquia', function () {
    // `precos_por_plano` é decisão escrita por fonte e por tier: quando existe, ela manda. A
    // franquia não pode apagar um número que alguém digitou de propósito.
    $user = assinanteDaFranquiaProcessos();
    monitorarNaFranquia($user, 10);

    $comEscada = collect((array) config('advocacia.precos_por_plano'))
        ->filter(fn ($escada) => array_key_exists('enterprise', (array) $escada))
        ->keys()
        ->first();

    expect($comEscada)->not->toBeNull()
        ->and(app(PrecoMonitoramento::class)->porVarreduraDe($user->fresh(), $comEscada))
        ->toBe(max(0.0, (float) config("advocacia.precos_por_plano.{$comEscada}.enterprise")));
});
