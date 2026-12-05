<?php

use App\Models\SubscriptionPlan;
use App\Services\Consultas\StatusIntegracoesService;
use App\Support\Dinheiro;
use App\Support\Landing\ResumoFontesPublicas;
use Database\Seeders\SubscriptionPlanSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;

uses(RefreshDatabase::class);

beforeEach(fn () => Http::preventStrayRequests());

it('apresenta a órbita com cadastro, mesa e catálogo real', function () {
    (new SubscriptionPlanSeeder)->run();
    $html = $this->get('/')->assertOk()->getContent();
    $dom = new DOMDocument;
    @$dom->loadHTML('<?xml encoding="UTF-8">'.$html);
    $xpath = new DOMXPath($dom);
    expect($xpath->query('//*[@data-home-orbita]//button[@data-nome]')->length)->toBe(6)
        ->and($xpath->query('//*[@data-home-orbita]//a[@id="cta"]')->item(0)->getAttribute('href'))->toBe(route('signup'))
        ->and($xpath->query('//*[@data-home-orbita]//*[@id="pausar"]')->length)->toBe(0)
        ->and($xpath->query('//section[@id="duvidas"]//details')->length)->toBe(5)
        ->and($xpath->query('//*[@data-demo-aba]')->length)->toBe(0)
        ->and($xpath->query('//*[@id="ferramentas"]//li/a')->length)->toBe(8)
        ->and($xpath->query('//*[@data-demo-panel]')->length)->toBe(0)
        ->and($xpath->query('//form[@method="GET"]//input[@name="cnpj"]')->length)->toBe(2);
    $secoes = [];
    foreach ($xpath->query('//*[@data-home-live]/section[position() <= 5]') as $secao) {
        $secoes[] = $xpath->query('.//h2', $secao)->item(0)->textContent;
    }
    expect($secoes)->toBe([
        'Você poderá consultar',
        'Para quem a OficialData foi feita?',
        'Ferramentas para o dia a dia',
        'Faça sua consulta',
        'Comece grátis. Assine quando a rotina pedir.',
    ]);
    $catalogo = array_column(ResumoFontesPublicas::catalogoPublico(), null, 'chave');
    expect($html)->toContain('id="consultar"', 'id="modal-catalogo"', 'comprovante')
        ->toContain('Sua próxima análise', 'começa aqui.', 'Consultas pagas têm preço informado antes da contratação.')
        ->not->toContain('Conceito visual', 'data-live-achados', 'home-ao-vivo-motion')
        ->and($xpath->query('//li[@class="publico"]//h3')->length)->toBe(6)
        ->and(trim($xpath->query('//li[@class="publico"]//h3')->item(0)->textContent))->toBe('Advogados e escritórios')
        ->and(trim($xpath->query('//li[@class="publico"]//h3')->item(1)->textContent))->toBe('Imobiliárias, construtoras e agro')
        ->and(trim($xpath->query('//li[@class="publico"]//h3')->item(5)->textContent))->toBe('Contadores')
        ->and($xpath->query('//li[@class="publico"]//img[contains(@src, "/images/landing/home/para-quem/")]')->length)->toBe(6)
        ->and($xpath->query('//li[@class="publico"]//a[@data-termo-catalogo]')->length)->toBe(1);
    $vitrine = $xpath->query('//*[@id="consultar"]//*[@id="fontes-home"]')->item(0);
    expect($vitrine)->not->toBeNull()
        ->and($xpath->query('.//a[@data-abrir="modal-catalogo" and contains(., "Ver fontes e preços")]', $vitrine)->item(0)->getAttribute('href'))
        ->toBe(route('solucoes.ferramenta', ['ferramenta' => 'consultas']).'#catalogo');

    $cards = $xpath->query('.//*[@data-cat2-destaques]/a', $vitrine);
    expect($cards->length)->toBe(3);
    foreach (['cadastro', 'certidao_tjsp', 'registradores_certidao'] as $i => $chave) {
        $fonte = $catalogo[$chave];
        $card = $cards->item($i);
        expect($card->getAttribute('href'))->toBe(route('signup').'?origem=catalogo&fonte='.$chave)
            ->and($card->textContent)->toContain($fonte['nome'], Dinheiro::brl($fonte['preco']))
            ->and($card->hasAttribute('data-cat-item'))->toBeFalse();
    }

    $dados = json_decode($xpath->query('//*[@id="catalogo-dados"]')->item(0)->textContent, true);
    expect($dados)->toHaveCount(count($catalogo));
    foreach (['consultas', 'investigacao', 'monitoramento', 'calculadoras', 'relatorios', 'escritorio', 'fiscal'] as $ferramenta) {
        expect($html)->toContain(route('solucoes.ferramenta', ['ferramenta' => $ferramenta]));
    }
    expect($xpath->query('//*[contains(concat(" ", normalize-space(@class), " "), " od-fecho ")]//a')->length)->toBe(1)
        ->and($xpath->query('//*[@id="demo-consultar"]//form')->length)->toBe(1);
});

it('publica nome, preço, cota e destino do plano do banco', function () {
    SubscriptionPlan::create([
        'codigo' => 'profissional', 'nome' => 'Plano de teste', 'is_active' => true,
        'preco_mensal_centavos' => 12345, 'preco_anual_centavos' => 123450,
        'assentos_inclusos' => 7, 'ordem' => 1,
        'capabilities' => ['consultas_inclusas_mes' => 31],
    ]);
    $this->get('/')->assertOk()->assertSee('Plano de teste')->assertSee(Dinheiro::brl(123.45), false)
        ->assertSee('<strong>31</strong><span>/mês</span>', false)
        ->assertSee(route('signup', ['plano' => 'profissional']), false);
});

it('usa o trial vigente, preserva o rodapé e não inventa disponibilidade quando status falha', function () {
    config(['trial.validade_dias' => 13]);
    app()->bind(StatusIntegracoesService::class, fn () => throw new RuntimeException('Status de teste indisponível'));
    $this->get('/')->assertOk()->assertSee('13 dias do plano '.App\Support\TrialOferta::plano())
        ->assertSee('liberação é manual')->assertSee('não inclui bônus de saldo')
        ->assertSee('63.112.970/0001-07')->assertDontSee('integrações operando agora');
});
