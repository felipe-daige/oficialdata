<?php

use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

/**
 * A promessa pública tem de bater com o que acontece. Desde 2026-09-08 o saldo só entra depois de
 * confirmar o e-mail — landing que promete "crie a conta com R$ 20" sem dizer isso entrega uma
 * tela de R$ 0,00 a quem acabou de acreditar nela.
 */
dataset('paginas que prometem o trial', [
    'cadastro' => '/cadastro',
    'soluções' => '/solucoes',
    'advogados' => '/solucoes/advogados',
    'contadores' => '/solucoes/contadores',
    'imobiliárias' => '/solucoes/imobiliarias',
    'preços' => '/precos',
]);

it('diz que o saldo depende de confirmar o e-mail', function (string $url) {
    $this->get($url)
        ->assertOk()
        ->assertSee('ao confirmar seu e-mail', false);
})->with('paginas que prometem o trial');

it('nunca escreve o valor do trial à mão', function (string $url) {
    // O número sai do config via `TrialOferta`; se alguém voltar a digitá-lo, uma mudança de
    // `TRIAL_SALDO_REAIS` deixaria a página mentindo — foi assim que o CLAUDE.md passou meses
    // dizendo 60 dias enquanto a produção rodava 30.
    config(['trial.saldo_reais' => 77.0]);

    // Assertivo pela AUSÊNCIA do valor antigo: só afirmar que "77,00" aparece não pega nada,
    // porque estas páginas imprimem o valor do config em vários outros pontos — o teste passava
    // com a frase antiga hardcoded ao lado. O que denuncia o número digitado é ele sobreviver
    // a uma troca de config.
    $this->get($url)->assertOk()->assertDontSee('20,00', false);
})->with('paginas que prometem o trial');
