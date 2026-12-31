<?php

use App\Models\Account;
use App\Models\FranquiaConsumoRegistro;
use App\Models\Processo;
use App\Models\User;
use App\Services\Consultas\FranquiaCota;
use App\Support\Consultas\EixoFranquia;
use App\Support\Consultas\FranquiaConsumo;
use App\Support\Consultas\PesoConsulta;
use Database\Seeders\SubscriptionPlanSeeder;
use Illuminate\Support\Facades\DB;

uses(Illuminate\Foundation\Testing\RefreshDatabase::class);

beforeEach(fn () => (new SubscriptionPlanSeeder)->run());

/** Usuário do tier de topo, já com conta criada — `User::factory()` não cria uma. */
function assinanteComContaFranquia(string $codigo = 'enterprise'): User
{
    $user = usuarioNoPlano($codigo);
    Account::create(['owner_user_id' => $user->id, 'nome' => 'Conta '.$user->id]);

    return $user->fresh();
}

function contaDaFranquia(User $user): int
{
    return $user->accountOwner()->ownedAccount->id;
}

/**
 * Uma linha no LEDGER da franquia (`franquia_consumos`) — é o que o medidor soma desde 2026-09-30.
 * `$unidades` é explícito (não derivado de `PesoConsulta::de()`) porque o peso real de uma fonte
 * muda com o custo do provedor, e esse teste não deve quebrar toda vez que o custo remedir.
 */
function gravarChamadaInclusaFranquia(User $user, string $fonte, int $unidades = 1, ?\Carbon\CarbonInterface $quando = null): void
{
    FranquiaConsumoRegistro::create([
        'account_id' => contaDaFranquia($user),
        'eixo' => EixoFranquia::de($fonte) ?? EixoFranquia::CONSULTAS,
        'unidades' => $unidades,
        'fonte_chave' => $fonte,
        'alvo_chave' => 'PJ:1',
        'created_at' => $quando ?? now(),
    ]);
}

function criarProcessosMonitoradosFranquia(User $user, int $quantos): void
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

test('o medidor agrupa os seis eixos sem misturar conta, estorno, dia de São Paulo ou ciclo', function (string $plano) {
    $this->travelTo(now()->setDate(2026, 12, 20)->setTime(14, 0));
    $user = assinanteComContaFranquia($plano);
    $user->subscription->update(['renova_em' => now()->addDays(20)]);
    $user->refresh();
    $conta = contaDaFranquia($user);
    $outra = contaDaFranquia(assinanteComContaFranquia($plano));
    $hoje = FranquiaCota::inicioDoDia();
    $ciclo = FranquiaCota::inicioDoCiclo($user);
    expect($ciclo->lt($hoje))->toBeTrue();
    $cota = app(FranquiaCota::class);
    $eixos = [EixoFranquia::CONSULTAS, EixoFranquia::CARTORIO, EixoFranquia::CERTIDOES,
        EixoFranquia::PROTESTO_DIVIDA, EixoFranquia::LOCALIZACAO, EixoFranquia::CREDITO];
    foreach ($eixos as $i => $eixo) {
        $linha = ['eixo' => $eixo, 'fonte_chave' => 'sintetica', 'alvo_chave' => 'PJ:1'];
        foreach ([$ciclo->copy()->subSecond(), $ciclo, $hoje->copy()->subSecond(), $hoje] as $quando) {
            FranquiaConsumoRegistro::create($linha + ['account_id' => $conta, 'created_at' => $quando, 'unidades' => $i + 1]);
        }
        FranquiaConsumoRegistro::create($linha + ['account_id' => $outra, 'unidades' => 12]);
        FranquiaConsumoRegistro::create($linha + ['account_id' => $conta, 'estornado_em' => now(), 'unidades' => 12]);
    }

    DB::enableQueryLog();
    $medidor = FranquiaConsumo::paraUsuario($user->id);
    $leituras = collect(DB::getQueryLog())->pluck('query')
        ->filter(fn ($sql) => str_contains($sql, 'franquia_consumos'));
    DB::disableQueryLog();
    expect($leituras->count())->toBeLessThanOrEqual(2);
    expect($leituras->filter(fn ($sql) => str_contains($sql, 'group by')))->toHaveCount(1);
    foreach ($eixos as $i => $eixo) {
        $diaria = $cota->janelaDiaria($user, $eixo);
        expect($medidor[$eixo]['usado'])->toBe(($diaria ? 1 : 3) * ($i + 1))
            ->toBe($cota->usado($conta, $eixo, $diaria ? $hoje : $ciclo));
    }
})->with(['essencial', 'enterprise']);

test('o medidor soma as unidades de duas linhas do ledger, pelo eixo certo', function () {
    $user = assinanteComContaFranquia();

    // `crf_fgts` e `sintegra` caem no eixo `consultas` (confirmado em
    // `FranquiaCotaTest::'fonte comum cai no eixo consultas com o peso da fonte'`); `$unidades` é
    // explícito, não derivado de `PesoConsulta::de()` — ver docblock do helper.
    gravarChamadaInclusaFranquia($user, 'crf_fgts', unidades: 3);
    gravarChamadaInclusaFranquia($user, 'sintegra', unidades: 7);

    expect(FranquiaConsumo::paraUsuario($user->id)['consultas']['usado'])->toBe(10);
});

/**
 * 🔴 As três regras de "o que conta como inclusa" (venda não consome, preço nulo não conta, a
 * varredura de monitoramento não decrementa) MORARAM aqui enquanto o medidor lia `provedor_custos`
 * e filtrava por `preco_cliente_reais`/`origem`. Depois desta task elas são decisão do lado que
 * ESCREVE o ledger (`FranquiaCota::alocar()`/`reservar()`, chamado só por
 * `ExecutarLoteAvulsoService` em célula coberta) — o medidor só soma o que já está gravado, sem
 * filtro nenhum. Cobertura equivalente: `FranquiaCotaTest.php` ("alocar cobre até o limite de cada
 * eixo", "reservar com a cota esgotada não grava", "sem capability não há cota") e
 * `EstornoCotaFranquiaTest.php`. A varredura de monitoramento nunca chama `FranquiaCota` — é
 * invariante de código (`VarrerProcessosMonitoradosCommand`), não filtro de dado; não há ledger
 * para o medidor ignorar.
 *
 * O teste abaixo cobre a integração ponta a ponta que SUBSTITUI as três: só a célula que a reserva
 * de fato gravou aparece no medidor, e a rejeitada pela cota não aparece.
 */
test('só a célula que a reserva GRAVOU no ledger aparece no medidor', function () {
    $user = assinanteComContaFranquia('essencial');
    $plano = $user->subscription->plan;
    // Escada de ordinárias (09/10/2026): a certidão sai do balde único das consultas.
    $plano->update(['capabilities' => array_merge((array) $plano->capabilities, ['consultas_inclusas_mes' => 1, 'consultas_inclusas_dia' => 1])]);
    $user = $user->fresh();

    // Certidão pesa 1 SEMPRE (`EixoFranquia::unidades()` não depende do custo do provedor — só a
    // certidão evita a fragilidade de fixar peso de uma fonte comum). Cota de 1: a primeira célula
    // cabe e é GRAVADA; `reservar()` reconfere sob lock e recusa a segunda, sem escrever nada.
    $gravadas = app(FranquiaCota::class)->reservar($user, 0, [
        ['alvo' => 'PJ:1', 'fonte' => 'certidao_stj'],
        ['alvo' => 'PJ:2', 'fonte' => 'certidao_stj'],
    ]);

    expect($gravadas)->toBe(1)
        ->and(FranquiaConsumo::paraUsuario($user->id)['consultas']['usado'])->toBe(1);
});

test('o ciclo e o da assinatura, nao o mes do calendario', function () {
    $user = assinanteComContaFranquia();
    $assinatura = $user->accountOwner()->subscription;
    // Renova dia 20 de cada mês: o ciclo vigente começou no dia 20 passado.
    $assinatura->update(['renova_em' => now()->addDays(10), 'iniciada_em' => now()->subMonths(6)]);

    gravarChamadaInclusaFranquia($user, 'crf_fgts', unidades: 3, quando: now()->subDays(35)); // ciclo anterior
    gravarChamadaInclusaFranquia($user, 'crf_fgts', unidades: 3, quando: now()->subDays(5));  // ciclo vigente

    // Só a chamada de 5 dias atrás está dentro do ciclo vigente — a de 35 dias cai fora.
    expect(FranquiaConsumo::paraUsuario($user->id)['consultas']['usado'])->toBe(3);
});

test('plano sem franquia devolve limite nulo e nunca "dentro"', function () {
    $user = assinanteComContaFranquia('corporativo');
    $user->subscription->plan->update(['capabilities' => []]);

    $franquia = FranquiaConsumo::paraUsuario($user->id);

    expect($franquia['consultas']['limite'])->toBeNull()
        ->and($franquia['consultas']['dentro'])->toBeFalse()
        ->and($franquia['processos']['limite'])->toBeNull()
        ->and($franquia['processos']['dentro'])->toBeFalse();
});

test('usuario desconhecido nao tem franquia', function () {
    $franquia = FranquiaConsumo::paraUsuario(null);

    expect($franquia['consultas']['dentro'])->toBeFalse()
        ->and($franquia['consultas']['limite'])->toBeNull();
});

test('franquia de processos conta os monitorados, nao as varreduras', function () {
    $user = assinanteComContaFranquia();

    criarProcessosMonitoradosFranquia($user, 3);
    Processo::create([
        'user_id' => $user->id, 'numero_cnj' => '99999999999999999999', 'monitorado' => false,
    ]);

    $franquia = FranquiaConsumo::paraUsuario($user->id);

    expect($franquia['processos']['usado'])->toBe(3)
        ->and($franquia['processos']['limite'])->toBe(100)
        ->and($franquia['processos']['dentro'])->toBeTrue();
});

test('franquia estourada deixa de estar "dentro"', function () {
    $user = assinanteComContaFranquia();

    criarProcessosMonitoradosFranquia($user, 100);

    $franquia = FranquiaConsumo::paraUsuario($user->id);

    expect($franquia['processos']['usado'])->toBe(100)
        ->and($franquia['processos']['dentro'])->toBeFalse()
        ->and($franquia['processos']['pct'])->toBe(100.0);
});

test('o medidor de consultas lê o ledger da franquia, não o de custo', function () {
    $user = usuarioNoPlano('essencial');
    $plano = $user->subscription->plan;
    $plano->update(['capabilities' => array_merge((array) $plano->capabilities, ['consultas_inclusas_mes' => 10, 'certidoes_inclusas_mes' => 5])]);
    $conta = \App\Models\Account::firstOrCreate(['owner_user_id' => $user->id], ['nome' => 'C']);

    \App\Models\FranquiaConsumoRegistro::create(['account_id' => $conta->id, 'eixo' => 'consultas', 'unidades' => 3, 'fonte_chave' => 'sintegra', 'alvo_chave' => 'PJ:1', 'created_at' => now()]);
    \App\Models\FranquiaConsumoRegistro::create(['account_id' => $conta->id, 'eixo' => 'certidoes', 'unidades' => 1, 'fonte_chave' => 'certidao_stj', 'alvo_chave' => 'PJ:1', 'created_at' => now()]);

    $f = \App\Support\Consultas\FranquiaConsumo::paraUsuario($user->id);

    expect($f['consultas']['usado'])->toBe(3)
        ->and($f['consultas']['limite'])->toBe(10)
        ->and($f['certidoes']['usado'])->toBe(1)
        ->and($f['certidoes']['limite'])->toBe(5);
});

test('certidão de robô não mostra rótulo de peso; certidão cara pesa como consulta (F5)', function () {
    // Decisão F5 (2026-09-30): o eixo de certidões (1 por célula) é só da certidão BARATA (custo
    // conhecido ≤ R$ 0,05). `certidao_tjsc` tem ciclo de R$ 0,66 (pedido + 2 conferências) e por
    // isso pesa como consulta — 7 — e o card avisa ANTES do clique. Certidão de robô (custo 0)
    // segue 1 e muda.
    config()->set('consultas.fonte_etapa.certidao_tjsc', 'certidoes_judiciais');
    config()->set('advocacia.custo_provedor_ciclo.certidao_tjsc', 0.66);
    config()->set('consultas.fonte_etapa.certidao_stj', 'certidoes_judiciais');
    config()->set('advocacia.custo_provedor.certidao_stj', 0.0);
    // Peso por custo só fora da escada de ordinárias: plano legado de topo. Na escada (09/10/2026)
    // toda chamada vale 1 (`EixoFranquia::unidades`), conferido no fim.
    $user = usuarioNoPlano('enterprise');

    $fontes = collect(app(\App\Services\Advocacia\CatalogoFontesAvulsas::class)->grupos('PJ', $user->id))
        ->flatMap(fn ($g) => $g['fontes'] ?? []);
    $cara = $fontes->firstWhere('chave', 'certidao_tjsc');
    $robo = $fontes->firstWhere('chave', 'certidao_stj');

    expect($cara)->not->toBeNull('certidao_tjsc não apareceu no catálogo PJ')
        ->and($cara['peso'])->toBe(7)
        ->and($cara['peso_label'])->toBe('Consome 7 consultas da franquia')
        ->and($robo)->not->toBeNull('certidao_stj não apareceu no catálogo PJ')
        ->and($robo['peso'])->toBe(1)
        ->and($robo['peso_label'] ?? null)->toBeNull();

    $escada = collect(app(\App\Services\Advocacia\CatalogoFontesAvulsas::class)->grupos('PJ', usuarioNoPlano('essencial')->id))
        ->flatMap(fn ($g) => $g['fontes'] ?? []);
    expect($escada->firstWhere('chave', 'certidao_tjsc')['peso'])->toBe(1)
        ->and($escada->firstWhere('chave', 'certidao_tjsc')['peso_label'] ?? null)->toBeNull();
});

test('renova_em de ciclo iniciado dia 31 não transborda para o mês seguinte', function () {
    // O ciclo anda com `addMonthNoOverflow`; o "renova em" exibido precisa andar igual, senão o
    // ciclo de 31/jan anuncia 03/mar enquanto a cota renova de fato em 28/fev.
    \Carbon\Carbon::setTestNow('2027-02-10 12:00:00');
    $user = assinanteComContaFranquia();
    $user->accountOwner()->subscription->update(['renova_em' => '2027-01-31 00:00:00', 'iniciada_em' => '2026-12-31 00:00:00']);

    $renova = FranquiaConsumo::paraUsuario($user->id)['renova_em'];

    \Carbon\Carbon::setTestNow();
    expect($renova->toDateString())->toBe('2027-02-28');
});
