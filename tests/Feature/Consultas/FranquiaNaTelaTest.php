<?php

use App\Models\Account;
use App\Models\FranquiaConsumoRegistro;
use App\Models\User;
use App\Support\Consultas\EixoFranquia;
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
        ->assertSeeText('3.000 de 3.000 restantes')
        ->assertSee('Vagas para processos')
        ->assertSeeText('100 de 100 restantes');
});

test('🔴 o medidor NUNCA mostra o nosso custo em reais', function () {
    // Dividir um gasto em R$ pelo número de consultas revelaria quanto pagamos por chamada.
    $html = $this->actingAs(assinanteNaTela())->get('/app/saldo')->assertOk()->getContent();

    $bloco = substr($html, strpos($html, 'Incluído no seu plano'), 1200);

    expect($bloco)->not->toContain('R$');
});

test('plano sem franquia nao renderiza medidor nenhum', function () {
    // O Comercial ganhou cota na escada de 14/10/2026; quem não tem franquia é o Gratuito.
    $this->actingAs(assinanteNaTela('free'))->get('/app/saldo')
        ->assertOk()
        ->assertDontSee('Incluído no seu plano');
});

test('a nota de rodape explica o peso antes de o cliente gastar', function () {
    $this->actingAs(assinanteNaTela())->get('/app/saldo')
        ->assertOk()
        ->assertSee('Fontes mais caras podem consumir mais de uma consulta.');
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

test('na escada o medidor é um só, do dia, com as certidões dentro', function () {
    // Desde 09/10/2026 certidão não tem cota própria: um medidor, uma unidade por fonte e alvo. Desde
    // 08/12/2026 a cota é do dia (10 no Essencial) e o texto não fala em "ordinárias".
    $this->actingAs(assinanteNaTela('essencial'))->get('/app/saldo')
        ->assertOk()
        ->assertSee('Consultas hoje (inclui certidões)')
        ->assertSeeText('10 de 10 restantes')
        ->assertDontSee('rdinárias')
        ->assertSee('uma unidade por fonte e alvo')
        ->assertDontSee('certidões de tribunais');
});

test('a barra do Estúdio mostra o que resta de cada cota diária do Comercial', function ($consultas, $atos, $alertas) {
    $user = assinanteNaTela('corporativo');
    foreach ([EixoFranquia::CONSULTAS => $consultas, EixoFranquia::CARTORIO => $atos] as $eixo => $usadas) {
        if ($usadas > 0) {
            FranquiaConsumoRegistro::create([
                'account_id' => $user->ownedAccount->id,
                'eixo' => $eixo,
                'unidades' => $usadas,
                'fonte_chave' => 'teste',
                'alvo_chave' => 'PJ:1',
                'created_at' => now(),
            ]);
        }
    }

    $sidebar = $this->actingAs($user)->blade('<x-estudio.sidebar />');
    $sidebar->assertSeeTextInOrder([
        'Plano Comercial', 'Livres',
        'Consultas hoje', max(0, 175 - $consultas).' de 175',
        'Cartório sem taxa hoje', max(0, 8 - $atos).' de 8',
        'Especiais no mês', '150 de 150',
    ])->assertSeeInOrder(['href="/app/saldo"', 'data-franquia="consultas"', 'data-franquia="cartorio"', 'data-franquia="especiais"'], false)
        ->assertDontSee('studioTrack', false)
        ->assertDontSeeText('meia-noite');

    expect(substr_count((string) $sidebar, 'Renovação à meia-noite'))->toBe(2)
        ->and(substr_count((string) $sidebar, 'studioQuotaLow'))->toBe($alertas);
})->with([
    'sem consumo' => [0, 0, 0],
    'parcial' => [70, 5, 0],
    'aviso aos 80% de uso' => [140, 0, 1],
    'uma cota esgotada' => [175, 7, 2],
    'sem saldo negativo' => [176, 8, 2],
]);

test('as especiais do Estúdio consideram o ciclo da conta e os estornos, sem afetar as cotas do dia', function ($usadas, $livres, $alertas) {
    $user = assinanteNaTela('corporativo');
    $user->subscription->update(['iniciada_em' => now()->subDays(10), 'renova_em' => now()->addDays(20)]);
    foreach ([[$usadas, 3, null], [8, 2, now()], [20, 35, null]] as [$unidades, $dias, $estorno]) {
        FranquiaConsumoRegistro::create([
            'account_id' => $user->ownedAccount->id,
            'eixo' => EixoFranquia::ESPECIAIS,
            'unidades' => $unidades,
            'fonte_chave' => 'investigativa_cpf',
            'alvo_chave' => 'PF:'.$dias,
            'created_at' => now()->subDays($dias),
            'estornado_em' => $estorno,
        ]);
    }

    $sidebar = $this->actingAs($user)->blade('<x-estudio.sidebar />');
    $sidebar->assertSeeTextInOrder([
        '175 de 175', '8 de 8', 'Especiais no mês', $livres.' de 150',
    ])->assertSee('Consultas especiais no mês · Renovação mensal')
        ->assertDontSeeText('R$');

    $this->blade('<x-franquia-consumo variante="header" contexto="consultas" />')
        ->assertSeeTextInOrder([$livres.'/150', 'especiais livres no mês']);
    $this->blade('<x-franquia-consumo variante="painel" />')
        ->assertSeeTextInOrder(['Consultas especiais no mês', $livres.' de 150 restantes']);
    expect(substr_count((string) $sidebar, 'studioQuotaLow'))->toBe($alertas);
})->with([
    'consumo em outro dia' => [30, 120, 0],
    'aviso aos 80%' => [120, 30, 1],
    'esgotada' => [150, 0, 1],
]);

test('a barra do Estúdio mantém o período do plano e omite cotas não contratadas', function ($plano, $linhas, $cotas) {
    $sidebar = $this->actingAs(assinanteNaTela($plano))->blade('<x-estudio.sidebar />');
    $sidebar->assertSeeTextInOrder($linhas)->assertDontSeeText('Cartório sem taxa');

    expect(substr_count((string) $sidebar, 'data-franquia='))->toBe($cotas);
    if ($cotas === 0) {
        $sidebar->assertDontSeeText('Livres');
    }
})->with([
    'consultas diárias e especiais mensais' => ['essencial', ['Livres', 'Consultas hoje', '10 de 10', 'Especiais no mês', '10 de 10'], 2],
    'consultas mensais e vagas para processos' => ['enterprise', ['Livres', 'Consultas no ciclo', '3.000 de 3.000', 'Vagas para processos', '100 de 100'], 2],
    'localização diária e crédito mensal' => ['investigacao_ilimitado', ['Plano Investigação 50', 'Livres', 'Localizações hoje', '50 de 50', 'Crédito no ciclo', '60 de 60'], 2],
    'sem franquia' => ['free', ['Ver saldo e condições'], 0],
]);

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
