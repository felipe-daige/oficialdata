<?php

use App\Models\Account;
use App\Models\FranquiaConsumoRegistro;
use App\Models\SubscriptionPlan;
use App\Services\Consultas\CotaNaInvestigacao;
use App\Services\Consultas\FranquiaCota;
use App\Support\Consultas\EixoFranquia;
use App\Support\Consultas\FranquiaConsumo;
use App\Support\Planos\MatrizPlanos;
use Database\Seeders\SubscriptionPlanSeeder;

/*
 * Os planos Investigação 5, 15 e 50 renovam localizações à meia-noite de São Paulo.
 * Consultas de crédito usam a janela mensal.
 */

uses(Illuminate\Foundation\Testing\RefreshDatabase::class);

function contaInvestigacaoDiaria(string $codigo)
{
    $u = usuarioNoPlano($codigo);
    Account::firstOrCreate(['owner_user_id' => $u->id], ['nome' => 'x']);

    return $u->fresh();
}

test('os investigativos cobrem 5, 15 e 50 localizações por dia', function () {
    (new SubscriptionPlanSeeder)->run();

    $esperado = [
        'investigacao_50' => ['Investigação 5', 5],
        'investigacao_100' => ['Investigação 15', 15],
        'investigacao_ilimitado' => ['Investigação 50', 50],
    ];
    foreach ($esperado as $codigo => [$nome, $dia]) {
        $p = SubscriptionPlan::where('codigo', $codigo)->firstOrFail();
        expect($p->nome)->toBe($nome)
            ->and($p->capability('localizacao_inclusas_dia'))->toBe($dia)
            ->and($p->capability('localizacao_inclusas_mes'))->toBeNull()
            ->and($p->capability('localizacao_ilimitada'))->toBeFalse()
            ->and($p->capability('localizacao_teto_dia'))->toBeNull();
    }
});

test('a cota de localização é do dia de São Paulo: o de ontem não conta', function () {
    $u = contaInvestigacaoDiaria('investigacao_50');
    $conta = $u->ownedAccount()->first();
    $cota = app(FranquiaCota::class);

    expect($cota->limite($u, EixoFranquia::LOCALIZACAO))->toBe(5)
        ->and($cota->janelaDiaria($u, EixoFranquia::LOCALIZACAO))->toBeTrue();

    // 23h de ontem em São Paulo: já é hoje em UTC, e mesmo assim não conta.
    FranquiaConsumoRegistro::create([
        'account_id' => $conta->id, 'eixo' => EixoFranquia::LOCALIZACAO, 'unidades' => 4,
        'fonte_chave' => 'investigativa_cpf', 'alvo_chave' => 'PF:1',
        'created_at' => now('America/Sao_Paulo')->subDay()->setTime(23, 0)->utc(),
    ]);
    expect($cota->restante($u, EixoFranquia::LOCALIZACAO))->toBe(5);

    $investigacao = app(CotaNaInvestigacao::class);
    foreach (range(1, 5) as $i) {
        expect($investigacao->reservar($u, 'busca_cpf_por_nome', "nome:{$i}"))->not->toBeNull();
    }
    // A 6ª do dia sai pelo preço (com o desconto do plano), não é recusada.
    expect($investigacao->reservar($u, 'busca_cpf_por_nome', 'nome:6'))->toBeNull()
        ->and($cota->restante($u, EixoFranquia::LOCALIZACAO))->toBe(0)
        ->and($cota->usoJustoEsgotado($u))->toBeFalse();
});

test('o crédito segue mensal', function (string $codigo, int $limite) {
    $u = contaInvestigacaoDiaria($codigo);

    expect(app(FranquiaCota::class)->limite($u, EixoFranquia::CREDITO))->toBe($limite)
        ->and(app(FranquiaCota::class)->janelaDiaria($u, EixoFranquia::CREDITO))->toBeFalse();
})->with([['investigacao_50', 10], ['investigacao_100', 30], ['investigacao_ilimitado', 60]]);

test('o medidor mostra a localização do dia', function () {
    $u = contaInvestigacaoDiaria('investigacao_ilimitado');
    $conta = $u->ownedAccount()->first();
    FranquiaConsumoRegistro::create([
        'account_id' => $conta->id, 'eixo' => EixoFranquia::LOCALIZACAO, 'unidades' => 2,
        'fonte_chave' => 'investigativa_cpf', 'alvo_chave' => 'PF:1', 'created_at' => now(),
    ]);
    FranquiaConsumoRegistro::create([
        'account_id' => $conta->id, 'eixo' => EixoFranquia::LOCALIZACAO, 'unidades' => 7,
        'fonte_chave' => 'investigativa_cpf', 'alvo_chave' => 'PF:2',
        'created_at' => now('America/Sao_Paulo')->subDays(2)->utc(),
    ]);

    $f = FranquiaConsumo::paraUsuario($u->id);

    expect($f['localizacao']['limite'])->toBe(50)
        ->and($f['localizacao']['usado'])->toBe(2);

    $this->actingAs($u)->get('/app/saldo')->assertOk()
        ->assertSeeTextInOrder(['Localizações Hoje', 'Na Cota', '2/50'])
        ->assertSee('title="2 de 50 Usadas Hoje"', false)
        ->assertDontSee('localizações hoje (uso justo)', false);
});

test('vitrine e proposta mostram localização diária e crédito mensal', function () {
    (new SubscriptionPlanSeeder)->run();
    $c = MatrizPlanos::colunas(SubscriptionPlan::allActive());

    expect(MatrizPlanos::cotaCard($c['investigacao_50']))->toBe(['numero' => '5', 'por' => '/dia', 'rotulo' => 'localizações na cota', 'nota' => 'todo dia, e 10 consultas de crédito por mês. Cartório pelo preço do plano Gratuito. Na cota, pesquisa de matrículas por estado pelo CPF/CNPJ, só o emolumento do cartório.', 'data' => '5'])
        ->and(MatrizPlanos::cotaCard($c['investigacao_100'])['numero'])->toBe('15');

    // A home "Investigação" (09/12/2026) mostra só a escada; os planos Investigação moram em /precos.
    $html = $this->get('/precos')->assertOk()->getContent();
    $dom = new DOMDocument;
    @$dom->loadHTML('<?xml encoding="UTF-8">'.$html);
    $xpath = new DOMXPath($dom);
    $card = $xpath->query('//*[@data-plano-card="investigacao_50"]')->item(0);
    expect($card)->not->toBeNull();
    $texto = preg_replace('/\s+/', ' ', $card->textContent);
    expect($texto)->toContain('Investigação 5')->toContain('5/dia', 'pesquisa de matrículas por estado pelo CPF/CNPJ, só o emolumento do cartório')->not->toContain('/mês localizações');

    $proposta = view('reports.proposta-comercial', app(\App\Services\Comercial\PropostaComercialPdf::class)->dados())->render();
    $pdf = preg_replace('/\s+/', ' ', strip_tags($proposta));
    expect($pdf)->toContain('5/dia', 'pesquisa de matrículas por estado pelo CPF/CNPJ, só o emolumento do cartório')->not->toContain('localizações por mês');

    $domProposta = new DOMDocument;
    @$domProposta->loadHTML('<?xml encoding="UTF-8">'.$proposta);
    $comparativo = new DOMXPath($domProposta);
    $linhas = '//*[@id="investigacao-condicoes"]/following-sibling::table[1]/tbody/tr';
    $coluna = fn (int $n) => array_map(
        fn ($celula) => trim($celula->textContent),
        iterator_to_array($comparativo->query($linhas.'/td['.$n.']')),
    );
    expect($coluna(1))->toBe(['Investigação 5', 'Investigação 15', 'Investigação 50'])
        ->and($coluna(3))->toBe(['5/dia', '15/dia', '50/dia'])
        ->and($coluna(4))->toBe(['10', '30', '60'])
        ->and($coluna(5))->toBe(['Até 30%', 'Até 50%', 'Até 70%'])
        ->and($coluna(6))->toBe(['15%', '30%', '50%']);

    expect($xpath->query('//*[@data-plano-card="investigacao_ilimitado"]')->item(0)?->textContent)
        ->toContain('Investigação 50', '50/dia')->not->toContain('uso justo', 'Ilimitado');
    $cardPdf = $comparativo->query('//h2[normalize-space()="Investigação 50"]/following-sibling::div[@class="pc-quota"][1]')->item(0);
    expect($comparativo->evaluate('normalize-space(strong)', $cardPdf))->toBe('50')
        ->and($comparativo->evaluate('normalize-space(div)', $cardPdf))->toBe('localizações por dia')
        ->and($pdf)->not->toContain('Investigação Ilimitado', 'Uso justo de 50');

    foreach (['investigacao_50' => 10, 'investigacao_100' => 30, 'investigacao_ilimitado' => 60] as $codigo => $credito) {
        $card = $xpath->query('//*[@data-plano-card="'.$codigo.'"]')->item(0);
        expect($card?->textContent)->toContain($credito.' consultas de crédito por mês')
            ->and($pdf)->toContain($credito.' consultas de crédito incluídas por mês');
    }
});
