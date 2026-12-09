<?php

use App\Models\SubscriptionPlan;
use App\Services\Consultas\StatusIntegracoesService;
use App\Support\Dinheiro;
use Database\Seeders\SubscriptionPlanSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;

uses(RefreshDatabase::class);

beforeEach(fn () => Http::preventStrayRequests());

it('apresenta as seções da home de investigação na ordem', function () {
    // Home "Investigação" (09/12/2026): topo, seis categorias, consulta, como funciona, públicos,
    // planos, API, perguntas e fechamento. Saíram órbita, ferramentas, demonstração e catálogo aberto.
    (new SubscriptionPlanSeeder)->run();
    $html = $this->get('/')->assertOk()->getContent();
    $dom = new DOMDocument;
    @$dom->loadHTML('<?xml encoding="UTF-8">'.$html);
    $xpath = new DOMXPath($dom);

    $titulos = [];
    foreach ($xpath->query('//*[@data-home-live]/section') as $secao) {
        $titulo = $xpath->query('.//h1|.//h2', $secao)->item(0);
        $titulos[] = trim(preg_replace('/\s+/u', ' ', $titulo->textContent));
    }
    expect($titulos)->toBe([
        'Investigue antes de decidir.',
        'O que você descobre',
        'Faça uma consulta agora',
        'Como funciona',
        'Para quem precisa decidir',
        'Comece grátis. Assine quando consultar todo dia.',
        'Leve as consultas para o seu sistema.',
        'Perguntas frequentes',
        'Comece pela primeira consulta.',
    ]);
    expect($html)->toContain('id="modal-catalogo"')
        ->not->toContain('data-home-orbita', 'id="ferramentas"', 'id="demo-consultar"', 'id="catalogo-dados"', 'data-planos-abas');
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
