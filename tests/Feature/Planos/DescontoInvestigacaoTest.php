<?php

use App\Models\SubscriptionPlan;
use App\Services\Advocacia\CatalogoFontesAvulsas;
use App\Services\Comercial\PropostaComercialPdf;
use App\Services\Planos\ComparativoEconomia;
use App\Services\Relatorios\RelatorioPedidoService;
use App\Support\Consultas\PrecoOnr;
use App\Support\Landing\HomeAoVivo;
use Database\Seeders\SubscriptionPlanSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;

uses(RefreshDatabase::class);

beforeEach(fn () => Http::preventStrayRequests());

dataset('precos de investigacao', [
    'Investigação 5' => ['investigacao_50', 6.93, 2.09, 15.0, 33.15, [20.93, 20.93, 27.93, 41.93]],
    'Investigação 15' => ['investigacao_100', 4.95, 1.50, 30.0, 27.30, [14.95, 14.95, 19.95, 29.95]],
    'Investigação Ilimitado' => ['investigacao_ilimitado', 2.97, 1.00, 50.0, 19.50, [9.90, 14.90, 19.90, 29.90]],
]);

it('cobra localização e Quod pelo preço fora da cota, respeitando o piso', function (string $codigo, float $localizacao, float $quod) {
    $user = usuarioNoPlano($codigo);
    $catalogo = app(CatalogoFontesAvulsas::class);

    expect([
        $catalogo->precoDe('investigativa_cpf', [], $user->id),
        $catalogo->precoDe('cadastro_quod', [], $user->id),
        $catalogo->precificar(['cadastro_quod'], $user->id)['total'],
        app(ComparativoEconomia::class)->precoNoPlano('cadastro_quod', $user->subscription->plan),
    ])->toBe([$localizacao, $quod, $quod, $quod]);
})->with('precos de investigacao');

it('mantém o desconto e o preço do relatório Essencial', function (string $codigo, float $localizacao, float $quod, float $desconto, float $total) {
    $user = usuarioNoPlano($codigo);
    $preco = app(RelatorioPedidoService::class)->precificar($user, 'PJ', [], 'SP');

    expect([$preco['desconto_pct'], $preco['total']])->toBe([$desconto, $total]);
})->with('precos de investigacao');

it('aplica o desconto das consultas e o piso às taxas de cartório na cobrança e na tabela do plano', function (string $codigo, float $localizacao, float $quod, float $desconto, float $total, array $taxas) {
    $user = usuarioNoPlano($codigo);
    $cobranca = array_map(fn ($fonte) => PrecoOnr::condicao($fonte, ['user_id' => $user->id])['taxa'], PrecoOnr::FONTES_COM_TAXA);
    $tabela = array_map(fn ($fonte) => PrecoOnr::paraPlano($fonte, $codigo)['taxa'], PrecoOnr::FONTES_COM_TAXA);

    expect([$cobranca, $tabela])->toBe([$taxas, $taxas]);
})->with('precos de investigacao');

it('mantém o preço fora da cota na escada jurídica', function (string $codigo) {
    $user = usuarioNoPlano($codigo);

    expect(app(CatalogoFontesAvulsas::class)->precoDe('investigativa_cpf', [], $user->id))->toBe(9.90);
})->with(['essencial', 'escritorio']);

it('mostra os dois percentuais em cada plano na vitrine, nos dados da home e na proposta', function () {
    (new SubscriptionPlanSeeder)->run();
    $esperado = [
        'investigacao_50' => 'Até 30% em consultas fora da cota e taxas de cartório. 15% em relatórios.',
        'investigacao_100' => 'Até 50% em consultas fora da cota e taxas de cartório. 30% em relatórios.',
        'investigacao_ilimitado' => 'Até 70% em consultas fora da cota e taxas de cartório. 50% em relatórios.',
    ];

    $dom = new DOMDocument;
    @$dom->loadHTML('<?xml encoding="UTF-8">'.$this->get('/precos')->assertOk()->getContent());
    $xpath = new DOMXPath($dom);
    $home = HomeAoVivo::dados([], SubscriptionPlan::allActive())['categorias_planos']['investigativo']['planos'];
    $pdf = strip_tags(view('reports.proposta-comercial', app(PropostaComercialPdf::class)->dados())->render());
    $publicado = [];
    foreach ($esperado as $codigo => $frase) {
        $card = $xpath->query('//*[@data-plano-card="'.$codigo.'"]')->item(0);
        $itensHome = implode(' ', array_map(fn ($item) => implode('', $item), $home[$codigo]['itens_home']));
        $publicado[$codigo] = [
            str_contains($card?->textContent ?? '', $frase),
            str_contains($itensHome, $frase),
            str_contains($pdf, $frase),
        ];
    }

    expect($publicado)->toBe(array_fill_keys(array_keys($esperado), [true, true, true]));
});
