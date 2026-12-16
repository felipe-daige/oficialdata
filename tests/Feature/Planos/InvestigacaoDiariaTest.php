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
 * Investigação na lógica diária (08/12/2026). Os dois planos de franquia mensal (50 e 100 por mês)
 * passam a 5 e 15 localizações POR DIA, que zeram à meia-noite de São Paulo; além do dia, o preço
 * da fonte com o desconto do plano, como antes no fim do mês. O Ilimitado já era diário (uso justo
 * de 50 por dia) e não muda. Crédito segue mensal (10/30/60): cada consulta de crédito custa de verdade.
 */

uses(Illuminate\Foundation\Testing\RefreshDatabase::class);

function contaInvestigacaoDiaria(string $codigo)
{
    $u = usuarioNoPlano($codigo);
    Account::firstOrCreate(['owner_user_id' => $u->id], ['nome' => 'x']);

    return $u->fresh();
}

test('os investigativos de franquia passam a 5 e 15 localizações por dia', function () {
    (new SubscriptionPlanSeeder)->run();

    $esperado = [
        'investigacao_50' => ['Investigação 5', 5],
        'investigacao_100' => ['Investigação 15', 15],
    ];
    foreach ($esperado as $codigo => [$nome, $dia]) {
        $p = SubscriptionPlan::where('codigo', $codigo)->firstOrFail();
        expect($p->nome)->toBe($nome)
            ->and($p->capability('localizacao_inclusas_dia'))->toBe($dia)
            ->and($p->capability('localizacao_inclusas_mes'))->toBeNull()
            ->and($p->capability('localizacao_ilimitada'))->toBeFalse();
    }
    $ilimitado = SubscriptionPlan::where('codigo', 'investigacao_ilimitado')->firstOrFail();
    expect($ilimitado->capability('localizacao_ilimitada'))->toBeTrue()
        ->and($ilimitado->capability('localizacao_teto_dia'))->toBe(50)
        ->and($ilimitado->capability('localizacao_inclusas_dia'))->toBeNull();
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
    $u = contaInvestigacaoDiaria('investigacao_100');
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

    expect($f['localizacao']['limite'])->toBe(15)
        ->and($f['localizacao']['usado'])->toBe(2);

    $this->actingAs($u)->get('/app/saldo')->assertOk()
        ->assertSeeText('13 de 15 restantes')
        ->assertSee('localizações hoje', false);
});

test('vitrine e proposta mostram localização diária e crédito mensal', function () {
    (new SubscriptionPlanSeeder)->run();
    $c = MatrizPlanos::colunas(SubscriptionPlan::allActive());

    expect(MatrizPlanos::cotaCard($c['investigacao_50']))->toBe(['numero' => '5', 'por' => '/dia', 'rotulo' => 'localizações na cota', 'nota' => 'todo dia, e 10 consultas de crédito por mês. Na cota, pesquisa de matrículas pelo CPF/CNPJ, só o emolumento do cartório.', 'data' => '5'])
        ->and(MatrizPlanos::cotaCard($c['investigacao_100'])['numero'])->toBe('15');

    // A home "Investigação" (09/12/2026) mostra só a escada; os planos Investigação moram em /precos.
    $html = $this->get('/precos')->assertOk()->getContent();
    $dom = new DOMDocument;
    @$dom->loadHTML('<?xml encoding="UTF-8">'.$html);
    $xpath = new DOMXPath($dom);
    $card = $xpath->query('//*[@data-plano-card="investigacao_50"]')->item(0);
    expect($card)->not->toBeNull();
    $texto = preg_replace('/\s+/', ' ', $card->textContent);
    expect($texto)->toContain('Investigação 5')->toContain('5/dia', 'pesquisa de matrículas pelo CPF/CNPJ, só o emolumento do cartório')->not->toContain('/mês localizações');

    $proposta = view('reports.proposta-comercial', app(\App\Services\Comercial\PropostaComercialPdf::class)->dados())->render();
    $pdf = preg_replace('/\s+/', ' ', strip_tags($proposta));
    expect($pdf)->toContain('5/dia', 'pesquisa de matrículas pelo CPF/CNPJ, só o emolumento do cartório')->not->toContain('localizações por mês');

    $domProposta = new DOMDocument;
    @$domProposta->loadHTML('<?xml encoding="UTF-8">'.$proposta);
    $comparativo = new DOMXPath($domProposta);
    $linhas = '//*[@id="investigacao-condicoes"]/following-sibling::table[1]/tbody/tr';
    $coluna = fn (int $n) => array_map(
        fn ($celula) => trim($celula->textContent),
        iterator_to_array($comparativo->query($linhas.'/td['.$n.']')),
    );
    expect($coluna(4))->toBe(['10', '30', '60'])
        ->and($coluna(5))->toBe(['Até 30%', 'Até 50%', 'Até 70%'])
        ->and($coluna(6))->toBe(['15%', '30%', '50%']);

    foreach (['investigacao_50' => 10, 'investigacao_100' => 30, 'investigacao_ilimitado' => 60] as $codigo => $credito) {
        $card = $xpath->query('//*[@data-plano-card="'.$codigo.'"]')->item(0);
        expect($card?->textContent)->toContain($credito.' consultas de crédito por mês')
            ->and($pdf)->toContain($credito.' consultas de crédito incluídas por mês');
    }
});
