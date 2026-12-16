<?php

use App\Models\User;
use App\Services\Monitoramento\TribunalRouter;
use App\Support\Monitoramento\TribunalCnj;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function () {
    \Illuminate\Support\Facades\Http::preventStrayRequests();
    config()->set('consultas.infosimples_ativo', true);
    config()->set('consultas.providers.infosimples.token', 'test-token');
    config()->set('advocacia.fontes_publicas_liberadas', ['tjsp_primeiro_grau', 'tjsp_segundo_grau']);

    $this->user = User::factory()->create();
});

test('busca separa ordinarias dos valores recorrentes do monitoramento', function () {
    config()->set('advocacia.fontes_publicas_liberadas', ['tjsp_esaj_primeiro_grau', 'tjsp_esaj_segundo_grau']);
    config()->set('planos.fora_da_cota_do_dia', ['tjsp_esaj_segundo_grau']);
    config()->set('advocacia.custo_maximo.tjsp_esaj_primeiro_grau', 0.03);
    $html = $this->actingAs($this->user)->get('/app/processos')->assertOk()->getContent();
    $dom = new DOMDocument;
    @$dom->loadHTML('<?xml encoding="UTF-8">'.$html);
    $xpath = new DOMXPath($dom);
    $busca = $xpath->query('//*[@id="modal-cobertura-busca-processos"]')->item(0);
    $monitoramento = $xpath->query('//*[@id="modal-cobertura-processos"]')->item(0);
    expect($busca->textContent)->toContain('Cobertura da busca', 'Ordinária', 'À parte', '1 consulta a cada 5 tribunais por documento')
        ->not->toContain('Por verificação', 'R$ 0,20');
    expect($monitoramento->textContent)->toContain('Cobertura do monitoramento', 'acompanhamento por processo', 'não inclui essas verificações recorrentes');
    expect($xpath->query('//button[@aria-controls="modal-cobertura-busca-processos"]')->length)->toBe(1);
    \Illuminate\Support\Facades\Http::assertNothingSent();
});

test('orcamento processual aplica a cota sem reservar nem executar consulta', function (bool $disponivel) {
    $user = usuarioNoPlano('essencial');
    if (! $disponivel) {
        $plan = $user->subscription->plan;
        $caps = $plan->capabilities;
        $caps['consultas_inclusas_mes'] = 0;
        $caps['consultas_inclusas_dia'] = 0;
        $plan->update(['capabilities' => $caps]);
    }
    \App\Models\Account::firstOrCreate(['owner_user_id' => $user->id], ['nome' => 'Conta teste']);
    config()->set('advocacia.fontes_publicas_liberadas', ['tjsp_esaj_primeiro_grau']);
    config()->set('planos.ordinarias', ['tjsp_esaj_primeiro_grau']);
    config()->set('advocacia.custo_maximo.tjsp_esaj_primeiro_grau', 0.03);
    $dados = ['fontes' => ['tjsp_esaj_primeiro_grau'], 'quantidade' => 1,
        'dados_pf' => [['documento' => '00000000000191', 'tipo_pessoa' => 'PJ']]];
    $antes = \App\Models\FranquiaConsumoRegistro::count();
    $r = $this->actingAs($user)->postJson('/app/consulta/nova/fontes/calcular-custo', $dados)->assertOk();
    expect($r->json('franquia_celulas_cobertas'))->toBe($disponivel ? 1 : 0)
        ->and(\App\Models\FranquiaConsumoRegistro::count())->toBe($antes);
    if ($disponivel) {
        expect((float) $r->json('custo_total_reais'))->toBe(0.0);
    } else {
        expect((float) $r->json('custo_total_reais'))->toBeGreaterThan(0);
    }
    $this->get('/app/processos')->assertOk()->assertSee($disponivel ? 'consultas disponíveis' : 'disponíveis');
    \Illuminate\Support\Facades\Http::assertNothingSent();
})->with(['disponível' => true, 'esgotada' => false]);

test('TribunalCnj nomeia os segmentos J.TR que o catalogo pode alcancar', function () {
    expect(TribunalCnj::sigla('8.26'))->toBe('TJSP')
        ->and(TribunalCnj::descricao('8.26'))->toBe('São Paulo')
        // TRTs: 22 dos 24 existem no catálogo InfoSimples e são a expansão mais provável.
        // Sem eles no mapa, a página renderizava "Tribunal 5.02" cru.
        ->and(TribunalCnj::sigla('5.02'))->toBe('TRT2')
        ->and(TribunalCnj::descricao('5.02'))->toContain('São Paulo')
        ->and(TribunalCnj::sigla('4.02'))->toBe('TRF2')
        // STJ (`pdpj_processos_stj`, 18/11/2026) saía como "3.00" na resposta da busca nacional.
        ->and(TribunalCnj::sigla('3.00'))->toBe('STJ')
        ->and(TribunalCnj::ufs('3.00'))->toBe([]);
});

test('segmento desconhecido degrada para rotulo legivel, nunca quebra', function () {
    expect(TribunalCnj::sigla('9.99'))->toBe('9.99')
        ->and(TribunalCnj::descricao('9.99'))->toBe('Tribunal não catalogado');
});

test('TribunalCnj devolve as UFs da jurisdicao para o mapa da cobertura', function () {
    expect(TribunalCnj::ufs('8.26'))->toBe(['SP'])
        ->and(TribunalCnj::ufs('8.07'))->toBe(['DF'])
        ->and(TribunalCnj::ufs('4.06'))->toBe(['MG'])
        // Desde o TRF6, MG não é mais do TRF1.
        ->and(TribunalCnj::ufs('4.01'))->toContain('BA')->not->toContain('MG')
        ->and(TribunalCnj::ufs('4.04'))->toBe(['PR', 'RS', 'SC'])
        ->and(TribunalCnj::ufs('5.02'))->toBe([])
        ->and(TribunalCnj::ufs('9.99'))->toBe([]);

    // As 27 UFs aparecem exatamente uma vez entre os estaduais e cabem todas nas 6 regiões federais.
    $estaduais = array_merge(...array_map(fn ($tr) => TribunalCnj::ufs(sprintf('8.%02d', $tr)), range(1, 27)));
    $federais = array_merge(...array_map(fn ($tr) => TribunalCnj::ufs(sprintf('4.%02d', $tr)), range(1, 6)));
    sort($estaduais);
    sort($federais);
    expect($estaduais)->toHaveCount(27)->toBe(array_values(array_unique($estaduais)))->toBe($federais);
});

test('coberturaDetalhada devolve um item por tribunal com os graus vendaveis', function () {
    $rows = app(TribunalRouter::class)->coberturaDetalhada();

    expect($rows)->toHaveCount(1);

    // Um TRIBUNAL, duas CHAMADAS: no TJSP 1º e 2º grau são acervos e cobranças separados. A tela
    // precisa dizer isso — "1" sozinho faz a cobertura parecer menor do que é.
    expect($rows[0]['segmento'])->toBe('8.26')
        ->and($rows[0]['sigla'])->toBe('TJSP')
        ->and($rows[0]['descricao'])->toBe('São Paulo')
        ->and($rows[0]['graus'])->toBe([1, 2]);
});

// A página `/app/processos/cobertura` foi apagada em 2026-09-01: virou modal na própria tela de
// monitoramento, que é onde a pergunta "vocês atendem o meu tribunal?" nasce. O que se cobra aqui
// continua o mesmo — a cobertura é declarada, com instâncias, e não promete o que não cobre.
test('o modal de cobertura mostra o tribunal e as instancias atendidas', function () {
    $this->actingAs($this->user)->get('/app/processos')
        ->assertOk()
        ->assertSee('TJSP')
        ->assertSee('São Paulo')
        ->assertSee('1ª e 2ª instância')
        // O texto do limite mudou quando a página de cobertura virou o modal `x-modal-cobertura`
        // (2026-09-01); o que o teste guarda é a promessa, não a redação antiga.
        ->assertSee('Cobertura em expansão');
});

test('fonte implementada mas nao liberada nao aparece como coberta', function () {
    // TJRJ está registrado e implementa FonteProcessual, mas está fora de
    // `fontes_publicas_liberadas` (bloqueado na origem: só sabe dizer "nada consta").
    $segmentos = array_column(app(TribunalRouter::class)->coberturaDetalhada(), 'segmento');

    expect($segmentos)->not->toContain('8.19');
});

test('cobre() e motivoNaoCobre() nunca divergem — mesma fonte de verdade', function () {
    $router = app(TribunalRouter::class);

    $numeros = [
        '0041913-62.2006.8.26.0224', // coberto
        '0000001-11.2024.8.19.0001', // TJRJ: fonte existe, não liberada
        '0000001-11.2024.8.06.0001', // TJBA: sem fonte
        '123',                       // fora do padrão CNJ
    ];

    foreach ($numeros as $n) {
        expect($router->cobre($n))->toBe($router->motivoNaoCobre($n) === null, "divergiu em {$n}");
    }
});

test('tribunal liberado mas com fonte gated devolve motivo de indisponibilidade', function () {
    config()->set('advocacia.fontes_publicas_liberadas', []);

    $router = app(TribunalRouter::class);

    expect($router->cobre('0041913-62.2006.8.26.0224'))->toBeFalse()
        ->and($router->motivoNaoCobre('0041913-62.2006.8.26.0224'))
        ->toContain('temporariamente indisponível');
});
