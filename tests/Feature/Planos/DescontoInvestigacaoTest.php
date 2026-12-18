<?php

use App\Models\SubscriptionPlan;
use App\Services\Advocacia\CatalogoFontesAvulsas;
use App\Services\Comercial\PropostaComercialPdf;
use App\Services\Planos\ComparativoEconomia;
use App\Services\Relatorios\RelatorioPedidoService;
use App\Support\Consultas\MargemOnrResolver;
use App\Support\Consultas\PrecoOnr;
use App\Support\Landing\HomeAoVivo;
use Database\Seeders\SubscriptionPlanSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;

uses(RefreshDatabase::class);

beforeEach(fn () => Http::preventStrayRequests());

dataset('precos de investigacao', [
    'Investigação 5' => ['investigacao_50', 13.93, 6.93, 15.0, 33.15],
    'Investigação 15' => ['investigacao_100', 9.95, 4.95, 30.0, 27.30],
    'Investigação 50' => ['investigacao_ilimitado', 5.97, 2.97, 50.0, 19.50],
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

it('usa as taxas do Gratuito nos quatro atos avulsos do ONR na tela e na API', function (string $codigo) {
    $user = usuarioNoPlano($codigo);
    $api = ['canal' => MargemOnrResolver::CANAL_API];
    $taxas = [29.90, 29.90, 39.90, 59.90];

    foreach (array_combine(PrecoOnr::FONTES_COM_TAXA, $taxas) as $fonte => $taxa) {
        $alvo = ['user_id' => $user->id];
        $volume = $api + ['_posicao_volume' => [$fonte => 51]];

        expect(PrecoOnr::paraPlano($fonte, $codigo)['taxa'])->toBe($taxa)
            ->and(PrecoOnr::paraPlano($fonte, SubscriptionPlan::CODIGO_FREE)['taxa'])->toBe($taxa)
            ->and(PrecoOnr::condicao($fonte, $alvo)['taxa'])->toBe($taxa)
            ->and(PrecoOnr::condicao($fonte, $alvo + $api)['taxa'])->toBe($taxa)
            ->and(PrecoOnr::condicao($fonte, $alvo + $volume))->toBe(PrecoOnr::condicao($fonte, $volume));
    }
})->with('precos de investigacao');

it('mantém o preço fora da cota na escada jurídica', function (string $codigo) {
    $user = usuarioNoPlano($codigo);

    expect(app(CatalogoFontesAvulsas::class)->precoDe('investigativa_cpf', [], $user->id))->toBe(19.90);
})->with(['essencial', 'escritorio']);

it('mostra os dois percentuais em cada plano na vitrine, nos dados da home e na proposta', function () {
    (new SubscriptionPlanSeeder)->run();
    $esperado = [
        'investigacao_50' => 'Até 30% em consultas fora da cota. 15% em relatórios.',
        'investigacao_100' => 'Até 50% em consultas fora da cota. 30% em relatórios.',
        'investigacao_ilimitado' => 'Até 70% em consultas fora da cota. 50% em relatórios.',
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
        expect($card?->textContent)->toContain('Cartório pelo preço do plano Gratuito.')
            ->and($home[$codigo]['cota_home']['nota'])->toContain('Cartório pelo preço do plano Gratuito.');

        $publicado[$codigo] = [
            str_contains($card?->textContent ?? '', $frase),
            str_contains($itensHome, $frase),
            str_contains($pdf, $frase),
        ];
    }

    expect($publicado)->toBe(array_fill_keys(array_keys($esperado), [true, true, true]));
});
