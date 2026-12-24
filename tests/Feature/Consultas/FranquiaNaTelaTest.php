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
    // Selo de consumo (24/12/2026): as usadas sobre o total, com o texto inteiro na dica.
    $this->actingAs(assinanteNaTela())->get('/app/saldo')
        ->assertOk()
        ->assertSee('Incluído no Seu Plano')
        ->assertSeeTextInOrder(['Consultas no Ciclo', 'Na Cota', '0/3.000', 'Vagas para Processos', 'Na Cota', '0/100'])
        ->assertSee('title="0 de 3.000 Usadas no Mês"', false);

    // O painel não repete o período do rótulo, e vaga para processos é estoque, sem período.
    $this->actingAs(assinanteNaTela())->blade('<x-franquia-consumo variante="painel" />')->assertDontSee('seloPeriodo', false);
    $this->blade('<x-franquia-consumo variante="header" contexto="processos" />')
        ->assertSeeTextInOrder(['Vagas', '0/100'])->assertDontSee('seloPeriodo', false);
});

test('🔴 o medidor NUNCA mostra o nosso custo em reais', function () {
    // Dividir um gasto em R$ pelo número de consultas revelaria quanto pagamos por chamada.
    $html = $this->actingAs(assinanteNaTela())->get('/app/saldo')->assertOk()->getContent();

    $bloco = substr($html, strpos($html, 'Incluído no Seu Plano'), 1200);

    expect($bloco)->not->toContain('R$');
});

test('plano sem franquia nao renderiza medidor nenhum', function () {
    // O Comercial ganhou cota na escada de 14/10/2026; quem não tem franquia é o Gratuito.
    $this->actingAs(assinanteNaTela('free'))->get('/app/saldo')
        ->assertOk()
        ->assertDontSee('Incluído no Seu Plano');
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
        ->assertSeeTextInOrder(['Consultas Hoje', 'Na Cota', '0/10'])
        ->assertSee('title="0 de 10 Usadas Hoje"', false)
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

    $user->forceFill(['credits' => 128.70])->save();
    $sidebar = $this->actingAs($user)->blade('<x-estudio.sidebar />');
    $livres = max(0, 175 - $consultas) + max(0, 8 - $atos) + 150;
    // Cada tipo leva o selo de consumo: as usadas sobre o total, ou "Cota do Dia Acabou" no fim.
    $selo = fn (int $usadas, int $limite) => $usadas >= $limite ? 'Cota do Dia Acabou' : $usadas.'/'.$limite;
    $sidebar->assertSeeTextInOrder([
        'Plano Comercial', 'Livres no Plano', $livres.' de 333', 'Saldo', 'R$ 128,70',
        'Ver por Tipo'.($alertas ? ', '.$alertas.' no Fim' : ''),
        'Consultas Hoje', $selo($consultas, 175),
        'Cartório Hoje', $selo($atos, 8),
        'Especiais no Mês', '0/150', 'Ver Plano e Saldo',
    ])->assertSeeInOrder(['class="studioRing"', 'aria-expanded="false"', 'id="studioDetails"', 'data-franquia="consultas"', 'data-franquia="cartorio"', 'data-franquia="especiais"'], false)
        ->assertDontSee('studioMeter', false);

    expect(substr_count((string) $sidebar, 'studioTrack'))->toBe(1)
        ->and(substr_count((string) $sidebar, 'class="seloConsumo'))->toBe(3)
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
    $selo = $livres ? (150 - $livres).'/150' : 'Cota do Mês Acabou';
    $sidebar->assertSeeTextInOrder([
        ($livres + 183).' de 333', '0/175', '0/8', 'Especiais no Mês', $selo,
    ])->assertSee('studioBalance', false);

    // No topo o selo leva o nome do eixo, mesmo no fim, e o cinza diz que acabou. Só o eixo do mês
    // mostra o período; o do dia fica na dica, para os três caberem antes do Espaço API.
    $topo = $this->blade('<x-franquia-consumo variante="header" contexto="consultas" />')
        ->assertSeeTextInOrder(['Consultas', '0/175', 'Cartório', '0/8', 'Especiais', (150 - $livres).'/150', 'no Mês'])
        ->assertSee('data-palavra="Especiais"', false)
        ->assertSee('title="0 de 175 Usadas Hoje"', false);
    expect(substr_count((string) $topo, 'class="seloPeriodo"'))->toBe(1);
    $this->blade('<x-franquia-consumo variante="painel" />')
        ->assertSeeTextInOrder(['Especiais no Mês', $selo]);
    expect(substr_count((string) $sidebar, 'studioQuotaLow'))->toBe($alertas);
})->with([
    'consumo em outro dia' => [30, 120, 0],
    'aviso aos 80%' => [120, 30, 1],
    'esgotada' => [150, 0, 1],
]);

test('a barra do Estúdio mantém o período do plano e omite cotas não contratadas', function ($plano, $linhas, $cotas) {
    $sidebar = $this->actingAs(assinanteNaTela($plano))->blade('<x-estudio.sidebar />');
    $sidebar->assertSeeTextInOrder($linhas)->assertDontSeeText('Cartório na Cota');

    expect(substr_count((string) $sidebar, 'data-franquia='))->toBe($cotas);
    if ($cotas === 0) {
        $sidebar->assertDontSeeText('Livres')->assertDontSeeText('Ver por Tipo')->assertDontSee('studioRing', false);
    }
})->with([
    'consultas diárias e especiais mensais' => ['essencial', ['Livres no Plano', '20 de 20', 'Consultas Hoje', '0/10', 'Especiais no Mês', '0/10'], 2],
    'consultas mensais e vagas para processos' => ['enterprise', ['Livres no Plano', '3.100 de 3.100', 'Consultas no Ciclo', '0/3.000', 'Vagas para Processos', '0/100'], 2],
    'localização diária e crédito mensal' => ['investigacao_ilimitado', ['Plano Investigação 50', 'Livres no Plano', '110 de 110', 'Localizações Hoje', '0/50', 'Crédito no Ciclo', '0/60'], 2],
    'sem franquia' => ['free', ['Plano Gratuito', 'Saldo', 'R$'], 0],
]);

test('exemplo do painel de consumo no Estúdio com tipos de períodos diferentes', function () {
    // Números de demonstração para exercício visual, sem depender dos limites comerciais.
    $eixos = collect([
        ['consultas', 'Consultas Hoje', 'hoje', 8, 8],
        ['cartorio', 'Cartório Hoje', 'hoje', 8, 8],
        ['localizacao', 'Localizações Hoje', 'hoje', 8, 8],
        ['credito', 'Crédito no Ciclo', 'no ciclo', 5, 6],
        ['especiais', 'Especiais no Mês', 'no mês', 9, 10],
    ])->map(fn ($linha) => array_combine(['chave', 'rotulo_estudio', 'sufixo', 'livres', 'limite'], $linha)
        + ['diaria' => $linha[2] === 'hoje'])->all();
    $painel = $this->blade('<x-estudio.consumo :eixos="$eixos" plano="Escritório" :saldo="128.70" />', compact('eixos'));
    $painel->assertSeeTextInOrder(['Plano Escritório', 'Livres no Plano', '38 de 40', 'Saldo R$ 128,70', 'Ver por Tipo'])
        ->assertSee('aria-label="Plano Escritório, 38 de 40 livres no plano, saldo R$ 128,70"', false);
    if (getenv('ESTUDIO_CONSUMO')) {
        echo "\nESTUDIO_CONSUMO ".json_encode((string) $painel)."\n";
    }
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
