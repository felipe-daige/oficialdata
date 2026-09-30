<?php

use App\Models\Account;
use App\Models\User;
use App\Support\Consultas\PesoConsulta;
use Database\Seeders\SubscriptionPlanSeeder;

uses(Illuminate\Foundation\Testing\RefreshDatabase::class);

/**
 * A franquia na TELA (D14 — 2026-09-14).
 *
 * 🔴 Sempre visível, não só perto do limite: se o primeiro sinal for a cobrança voltando, a
 * franquia vira pegadinha. E a 4% de uso o medidor não é ruído — é o argumento de venda se
 * repetindo.
 *
 * ⚠️ Nenhum medidor é denominado em REAIS, de propósito: um valor em R$ na tela deixaria o cliente
 * dividir gasto por consultas e descobrir nosso custo unitário de provedor.
 */
beforeEach(fn () => (new SubscriptionPlanSeeder)->run());

function assinanteNaTela(string $codigo = 'enterprise'): User
{
    $user = usuarioNoPlano($codigo);
    Account::create(['owner_user_id' => $user->id, 'nome' => 'Conta '.$user->id]);

    return $user->fresh();
}

test('/app/saldo mostra os dois medidores da franquia', function () {
    $this->actingAs(assinanteNaTela())->get('/app/saldo')
        ->assertOk()
        ->assertSee('Incluído no seu plano')
        ->assertSee('de 3.000 consultas')
        ->assertSee('de 100 processos');
});

test('🔴 o medidor NUNCA mostra o nosso custo em reais', function () {
    // Dividir um gasto em R$ pelo número de consultas revelaria quanto pagamos por chamada.
    $html = $this->actingAs(assinanteNaTela())->get('/app/saldo')->assertOk()->getContent();

    $bloco = substr($html, strpos($html, 'Incluído no seu plano'), 1200);

    expect($bloco)->not->toContain('R$');
});

test('plano sem franquia nao renderiza medidor nenhum', function () {
    $this->actingAs(assinanteNaTela('corporativo'))->get('/app/saldo')
        ->assertOk()
        ->assertDontSee('Incluído no seu plano');
});

test('a nota de rodape explica o peso antes de o cliente gastar', function () {
    $this->actingAs(assinanteNaTela())->get('/app/saldo')
        ->assertOk()
        ->assertSee('fontes que custam mais caro na origem aparecem marcadas antes do clique e contam mais');
});

test('o card da fonte anuncia o peso quando ele passa de 1', function () {
    // 🔴 Certidão que consome 3 sem avisar é a mesma pegadinha que a franquia veio evitar, só que
    // com outro nome. O peso tem de estar no card, ANTES do clique.
    $user = assinanteNaTela();

    $grupos = app(\App\Services\Advocacia\CatalogoFontesAvulsas::class)->grupos(null, $user->id);

    // Procura QUALQUER card de peso > 1 em vez de fixar uma chave: o catálogo publicado varia por
    // gate de lançamento, e um teste preso a uma fonte específica quebra quando ela sai da
    // prateleira — sem que a regra do peso tenha mudado.
    $cara = collect($grupos)->pluck('fontes')->flatten(1)->first(fn ($c) => ($c['peso'] ?? 1) > 1);

    expect($cara)->not->toBeNull('nenhuma fonte de peso > 1 no catálogo publicado')
        ->and($cara['peso'])->toBeGreaterThan(1)
        ->and($cara['peso_label'])->toContain((string) $cara['peso'])
        ->and(PesoConsulta::de($cara['chave']))->toBe($cara['peso']);
});

test('/app/saldo mostra o 3º medidor de certidões quando o plano declara a cota (Step 5, render-test)', function () {
    // Nenhum plano do seeder declara `certidoes_inclusas_mes` ainda (escada 2026-10 segue em
    // construção) — sem isso o terceiro medidor nunca apareceria na tela nenhuma, então este teste
    // concede a capability direto no plano, como o brief da Task 6 pediu para "conferir na tela"
    // sem navegador disponível neste ambiente.
    $user = assinanteNaTela('essencial');
    $plano = $user->subscription->plan;
    $plano->update(['capabilities' => array_merge((array) $plano->capabilities, [
        'certidoes_inclusas_mes' => 5,
    ])]);

    $this->actingAs($user->fresh())->get('/app/saldo')
        ->assertOk()
        ->assertSee('Incluído no seu plano')
        ->assertSee('de 5 certidões de tribunais');
});

test('fonte de peso 1 nao polui o card com rotulo de peso', function () {
    // 🔴 Base R$ 0,10 (2026-09-30): `crf_fgts` (R$ 0,26) deixou de ser peso 1 — virou peso 3, como
    // qualquer fonte com custo acima de R$ 0,10. Fixar a chave quebraria a cada remedição de custo
    // sem a regra do peso ter mudado; procura QUALQUER card de peso 1, mesmo padrão do teste acima.
    $user = assinanteNaTela();

    $grupos = app(\App\Services\Advocacia\CatalogoFontesAvulsas::class)->grupos(null, $user->id);
    $simples = collect($grupos)->pluck('fontes')->flatten(1)->first(fn ($c) => ($c['peso'] ?? 1) === 1);

    expect($simples)->not->toBeNull('nenhuma fonte de peso 1 no catálogo publicado')
        ->and($simples['peso'])->toBe(1)
        ->and($simples['peso_label'])->toBeNull();
});
