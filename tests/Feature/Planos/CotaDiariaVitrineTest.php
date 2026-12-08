<?php

use App\Models\SubscriptionPlan;
use App\Support\Planos\MatrizPlanos;
use Database\Seeders\SubscriptionPlanSeeder;

/*
 * Vitrine com a cota diária (Felipe, 08/12/2026): o plano vende "N consultas por dia", o excedente
 * fixo e os atos de cartório sem taxa; "ordinária" e "extraordinária" somem do texto ao cliente.
 * Spec: docs/superpowers/specs/2026-12-08-planos-cota-diaria-design.md
 */

uses(\Illuminate\Foundation\Testing\RefreshDatabase::class);

function colunasDiarias(): array
{
    config(['planos.cota_diaria.ativa' => true]);
    (new SubscriptionPlanSeeder)->run();

    return MatrizPlanos::colunas(SubscriptionPlan::allActive());
}

/** Todo texto que o card e a matriz mostram de uma coluna. */
function textoDaColuna(array $coluna): string
{
    $frases = array_map(fn ($i) => implode('', MatrizPlanos::fraseItem($i[0], (string) $i[1])), MatrizPlanos::itensCard($coluna));
    $cota = MatrizPlanos::cotaCard($coluna) ?? [];

    return implode(' ', [...$frases, ...array_values($cota), ...$coluna['resumo']]);
}

test('o card do Profissional vende 25 consultas por dia e R$ 0,50 além da cota', function () {
    $col = colunasDiarias()['profissional'];
    $cota = MatrizPlanos::cotaCard($col);

    expect($cota['numero'])->toBe('25')
        ->and($cota['por'])->toBe('/dia')
        ->and(textoDaColuna($col))->toContain('R$ 0,50')
        ->and($col['valores']['franquia_consultas'])->toBe('25/dia');
});

test('Escritório e Comercial mostram os atos de cartório sem taxa; Essencial não', function () {
    $cols = colunasDiarias();

    expect(textoDaColuna($cols['escritorio']))->toContain('3 atos de cartório')
        ->and(textoDaColuna($cols['corporativo']))->toContain('8 atos de cartório')
        ->and(textoDaColuna($cols['essencial']))->not->toContain('atos de cartório')
        ->and($cols['escritorio']['valores']['cartorio_dia'])->toBe('3/dia')
        ->and($cols['essencial']['valores']['cartorio_dia'])->toBeFalse();
});

test('nenhum texto de card, matriz ou resumo fala em ordinária ou extraordinária', function () {
    $cols = colunasDiarias();
    $textos = collect($cols)->map(fn ($c) => textoDaColuna($c))->implode(' ')
        .' '.collect(MatrizPlanos::grupos())->flatten()->filter()->implode(' ');

    expect(preg_match('/ordin[aá]ria/iu', $textos))->toBe(0);
});

test('o Comercial custa R$ 599 na vitrine', function () {
    expect(colunasDiarias()['corporativo']['preco_mes'])->toEqual(599);
});

test('a página de preços mostra consultas por dia e o Empresarial sob consulta', function () {
    colunasDiarias();
    $html = $this->get('/precos')->assertOk()->getContent();

    expect($html)->toContain('consultas gratuitas')
        ->and($html)->toContain('/dia')
        ->and($html)->toContain('Sob consulta')
        ->and(preg_match('/ordin[aá]ria/iu', strip_tags($html)))->toBe(0);
});

test('sem a flag a vitrine segue mensal', function () {
    config(['planos.cota_diaria.ativa' => false]);
    (new SubscriptionPlanSeeder)->run();
    $col = MatrizPlanos::colunas(SubscriptionPlan::allActive())['profissional'];

    expect(MatrizPlanos::cotaCard($col)['por'])->toBe('/mês')
        ->and($col['valores']['franquia_consultas'])->toBe('35/mês');
});

test('o medidor de cota da tela conta o DIA, igual à cobrança, e mostra o cartório do Escritório', function () {
    config(['planos.cota_diaria.ativa' => true]);
    $user = usuarioNoPlano('escritorio');
    \App\Models\Account::firstOrCreate(['owner_user_id' => $user->id], ['nome' => 'Conta '.$user->id]);
    $user = $user->fresh();
    $conta = $user->accountOwner()->ownedAccount;
    foreach ([[now(), 3], [now('America/Sao_Paulo')->startOfDay()->subMinute()->utc(), 5]] as [$quando, $n]) {
        for ($i = 0; $i < $n; $i++) {
            \App\Models\FranquiaConsumoRegistro::create(['account_id' => $conta->id, 'eixo' => 'consultas', 'unidades' => 1, 'fonte_chave' => 'tjsp_esaj_primeiro_grau', 'alvo_chave' => 'a'.$quando->timestamp.$i, 'created_at' => $quando]);
        }
    }
    $f = \App\Support\Consultas\FranquiaConsumo::paraUsuario($user->id);

    expect($f['consultas']['usado'])->toBe(3)
        ->and($f['consultas']['limite'])->toBe(75)
        ->and($f['consultas']['diaria'])->toBeTrue()
        ->and($f['cartorio']['limite'])->toBe(3)
        ->and($f['cartorio']['usado'])->toBe(0);
});

test('home, dúvidas e a tela de planos logada não falam em ordinária com a flag', function () {
    colunasDiarias();
    $user = usuarioNoPlano('profissional');
    $texto = fn (string $html) => preg_replace('/\s+/', ' ', strip_tags(preg_replace('#<(script|style)[^>]*>.*?</\1>#s', '', $html)));

    foreach (['/', '/duvidas'] as $url) {
        $html = $texto($this->get($url)->assertOk()->getContent());
        expect(preg_match('/ordin[aá]ri/iu', $html))->toBe(0, $url)
            ->and(str_contains($html, 'cota mensal'))->toBeFalse($url);
    }
    expect(preg_match('/ordin[aá]ri/iu', $texto($this->actingAs($user)->get('/app/planos')->assertOk()->getContent())))->toBe(0, '/app/planos');
});

test('o card diário mantém os relatórios incluídos do plano', function () {
    $cols = colunasDiarias();
    $caps = (array) $cols['corporativo']['plano']->capabilities;

    expect((int) ($caps['relatorios_essencial_inclusos_mes'] ?? 0))->toBeGreaterThan(0)
        ->and(textoDaColuna($cols['corporativo']))->toContain('Relatório Essencial');
});
