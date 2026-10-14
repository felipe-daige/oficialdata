<?php

use App\Models\SubscriptionPlan;
use App\Support\Dinheiro;
use App\Support\Landing\DemonstracoesPublicas;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

it('apresenta seis vídeos e separa recursos disponíveis das duas prévias futuras', function () {
    (new \Database\Seeders\SubscriptionPlanSeeder)->run();
    $html = $this->get('/')->assertOk()->getContent();
    $dom = new DOMDocument;
    @$dom->loadHTML('<?xml encoding="UTF-8">'.$html);
    $xpath = new DOMXPath($dom);

    expect($xpath->query('//*[@data-demo-tab]')->length)->toBe(8)
        ->and($xpath->query('//*[@data-demo-tab]//span')->length)->toBe(0)
        ->and($xpath->query('//*[@data-demo-panel]')->length)->toBe(8)
        ->and($xpath->query('//section[@id="duvidas"]//details')->length)->toBe(3)
        ->and($xpath->query('//section[@id="duvidas"]//details[@open]')->length)->toBe(0)
        ->and($xpath->query('//*[@data-demo-panel]//video')->length)->toBe(6)
        ->and($xpath->query('//*[@data-demo-panel]//video[@preload="none"][@poster][not(@autoplay)]')->length)->toBe(6)
        ->and($xpath->query('//section')->length)->toBe(7);

    expect(array_slice(array_keys(DemonstracoesPublicas::all()), 0, 3))->toBe(['consultas', 'investigacao', 'calculos']);

    foreach (DemonstracoesPublicas::all() as $slug => $demo) {
        $panel = $xpath->query('//*[@id="demo-'.$slug.'"]')->item(0);
        expect($panel->textContent)->toContain($demo['titulo']);
        if ($demo['futura']) {
            expect($panel->textContent)->toContain('Em desenvolvimento');
            expect($xpath->query('.//video', $panel)->length)->toBe(0);
        } else {
            expect($xpath->query('.//source[@type="video/mp4"]', $panel)->length)->toBe(! empty($demo['video_mobile']) ? 2 : 1);
        }
    }
    expect($html)->toContain('data-cat-limite="9"', 'data-cat-limite-estreito="6"', 'Exemplo de rotina: delegação, etapas, tempo de execução, conversa e revisão da entrega.')
        ->not->toContain('id="operacoes"', 'od-workflow', 'od-final__panel');
});

it('publica preços e limites do banco sem vender uma assinatura pelo checkout antigo', function () {
    SubscriptionPlan::create([
        'codigo' => 'profissional', 'nome' => 'Plano de teste', 'is_active' => true,
        'preco_mensal_centavos' => 12345, 'preco_anual_centavos' => 123450,
        'assentos_inclusos' => 7, 'ordem' => 1,
        'capabilities' => ['oabs_monitoradas' => 4, 'consultas_inclusas_mes' => 31,
            'certidoes_inclusas_mes' => 52, 'processos_monitorados_inclusos' => 19,
            'armazenamento_mb' => 4096],
    ]);
    $this->get('/')->assertOk()->assertSee('Plano de teste')->assertSee(Dinheiro::brl(123.45), false)
        ->assertSee('<strong>4 OABs</strong> com processos ilimitados', false)
        ->assertSee('Consultas</strong><span>31/mês', false)
        ->assertSee('Certidões de tribunais</strong><span>52/mês', false)
        ->assertSee('Outros processos</strong><span>19 incluídos', false)
        ->assertSee('Cálculos judiciais <strong>ilimitados</strong>', false)
        ->assertSee('Arquivos</strong><span>4 GB', false)
        ->assertSee('7 usuários')->assertSee(route('signup', ['plano' => 'profissional']), false);
});

it('anuncia o saldo de teste condicionado à qualificação com valor e prazo do config', function () {
    config(['bonus_qualificacao.valor_formulario' => 10, 'bonus_qualificacao.teto_atendimento' => 67,
        'bonus_qualificacao.validade_dias' => 14]);
    $this->get('/')->assertOk()->assertSee('até '.Dinheiro::brl(77), false)
        ->assertSee('ao preencher o formulário e concluir o atendimento, válido por 14 dias');
});
