<?php

use App\Models\SubscriptionPlan;
use App\Services\Consultas\StatusIntegracoesService;
use App\Support\Dinheiro;
use App\Support\Landing\HomeAoVivo;
use App\Support\Landing\ResumoFontesPublicas;
use Database\Seeders\SubscriptionPlanSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;

uses(RefreshDatabase::class);

beforeEach(fn () => Http::preventStrayRequests());

it('apresenta a D2 com oito fontes respondidas, três apontamentos, mesa e catálogo real', function () {
    (new SubscriptionPlanSeeder)->run();
    $html = $this->get('/')->assertOk()->getContent();
    $dom = new DOMDocument;
    @$dom->loadHTML('<?xml encoding="UTF-8">'.$html);
    $xpath = new DOMXPath($dom);
    expect($xpath->query('//*[@data-live]//ol/li')->length)->toBe(8)
        ->and($xpath->query('//*[@data-live]//li[@data-tom="pos"]')->length)->toBe(3)
        ->and($xpath->query('//*[@data-live]//li[@data-tom="falha"]')->length)->toBe(0)
        ->and($xpath->query('//section[@id="duvidas"]//details')->length)->toBe(5)
        ->and($xpath->query('//*[@data-passo]')->length)->toBe(4)
        ->and($xpath->query('//*[@data-demo-panel]')->length)->toBe(0)
        ->and($xpath->query('//form[@method="GET"]//input[@name="cnpj"]')->length)->toBe(1);
    $catalogo = array_column(ResumoFontesPublicas::catalogoPublico(), null, 'chave');
    $total = 0;
    foreach ($xpath->query('//*[@data-live]//ol/li') as $fonte) {
        $preco = $catalogo[$fonte->getAttribute('data-chave')]['preco'];
        expect((float) $fonte->getAttribute('data-preco'))->toBe($preco);
        $total += $preco;
    }
    expect($html)->toContain(Dinheiro::brl($total), 'id="consultar"', 'id="modal-catalogo"', 'Demonstração', 'mesa-analise-', 'comprovante')
        ->and($xpath->query('//*[@class="who__item"]/h3')->item(0)->textContent)->toBe('Advocacia')
        ->and($xpath->query('//*[@class="who__item"]/h3')->item(1)->textContent)->toBe('Imobiliárias')
        ->and($xpath->query('//*[@class="who__item"]/h3')->item(2)->textContent)->toBe('Contabilidade');
    $dados = json_decode($xpath->query('//*[@id="catalogo-dados"]')->item(0)->textContent, true);
    expect($dados)->toHaveCount(count($catalogo));
});

it('deriva preço total e preço de cada fonte do catálogo recebido sem valores congelados', function () {
    $catalogo = ResumoFontesPublicas::catalogoPublico();
    foreach ($catalogo as &$fonte) {
        $fonte['preco'] = 12.34;
    }
    unset($fonte);
    $dados = HomeAoVivo::dados($catalogo, collect());
    expect(array_column($dados['fontes'], 'preco'))->toBe(array_fill(0, 8, 12.34))
        ->and($dados['total_label'])->toBe(Dinheiro::brl(98.72));
});

it('publica nome, preço, cota e destino do plano do banco', function () {
    SubscriptionPlan::create([
        'codigo' => 'profissional', 'nome' => 'Plano de teste', 'is_active' => true,
        'preco_mensal_centavos' => 12345, 'preco_anual_centavos' => 123450,
        'assentos_inclusos' => 7, 'ordem' => 1,
        'capabilities' => ['consultas_inclusas_mes' => 31],
    ]);
    $this->get('/')->assertOk()->assertSee('Plano de teste')->assertSee(Dinheiro::brl(123.45), false)
        ->assertSee('<strong>31</strong> consultas por mês', false)
        ->assertSee(route('signup', ['plano' => 'profissional']), false);
});

it('usa o trial vigente, preserva o rodapé e não inventa disponibilidade quando status falha', function () {
    config(['trial.validade_dias' => 13]);
    app()->bind(StatusIntegracoesService::class, fn () => throw new RuntimeException('Status de teste indisponível'));
    $this->get('/')->assertOk()->assertSee('13 dias do plano '.App\Support\TrialOferta::plano())
        ->assertSee('liberação é manual')->assertSee('não inclui bônus de saldo')
        ->assertSee('63.112.970/0001-07')->assertDontSee('integrações operando agora');
});

it('publica o status composto real com cache curto e exclui fontes em desenvolvimento', function () {
    $expected = app(StatusIntegracoesService::class)->listar()->reject(fn ($linha) => (bool) $linha->catalogo_em_desenvolvimento);
    $dados = HomeAoVivo::dados(ResumoFontesPublicas::catalogoPublico(), collect());
    expect($dados['status'])->toBe([
        'total' => $expected->count(),
        'operacionais' => $expected->where('status', App\Models\IntegracaoStatus::STATUS_OPERACIONAL)->count(),
    ]);
    app()->bind(StatusIntegracoesService::class, fn () => throw new RuntimeException('Não deve executar: status em cache'));
    expect(HomeAoVivo::dados([], collect())['status'])->toBe($dados['status']);
});
