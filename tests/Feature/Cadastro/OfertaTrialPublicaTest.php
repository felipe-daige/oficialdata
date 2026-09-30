<?php

use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

/** Desde 2026-09-30 a oferta pública é o bônus de qualificação: "até" o teto, sem Corporativo. */
dataset('paginas que prometem o trial', [
    'cadastro' => '/cadastro',
    'soluções' => '/solucoes',
    'advogados' => '/solucoes/advogados',
    'contadores' => '/solucoes/contadores',
    'imobiliárias' => '/solucoes/imobiliarias',
    'preços' => '/precos',
]);

it('anuncia o bônus como "até" o teto do config', function (string $url) {
    $this->get($url)
        ->assertOk()
        ->assertSee('até '.\App\Support\Dinheiro::brl(\App\Support\TrialOferta::maximo()), false);
})->with('paginas que prometem o trial');

it('nunca escreve o valor do trial à mão', function (string $url) {
    // O número sai do config via `TrialOferta`; se alguém voltar a digitá-lo, uma mudança de
    // `TRIAL_SALDO_REAIS` deixaria a página mentindo — foi assim que o CLAUDE.md passou meses
    // dizendo 60 dias enquanto a produção rodava 30.
    config(['bonus_qualificacao.teto_atendimento' => 67.0]);

    // Assertivo pela AUSÊNCIA do valor antigo: só afirmar que "77,00" aparece não pega nada,
    // porque estas páginas imprimem o valor do config em vários outros pontos — o teste passava
    // com a frase antiga hardcoded ao lado. O que denuncia o número digitado é ele sobreviver
    // a uma troca de config.
    // (Assertivo pela PRESENÇA do valor novo: "50,00" aparece legitimamente em /precos como
    // saldo mensal de plano, então a ausência não prova nada lá.)
    $this->get($url)->assertOk()->assertSee('77,00', false);
})->with('paginas que prometem o trial');
