<?php

use App\Services\Consultas\FonteRegistry;
use App\Services\Consultas\Fontes\FonteAusente;

/**
 * 🔴 Uma fonte apagada não pode derrubar TODAS (23/11/2026). Outra sessão apagou três classes de
 * fonte às 15h33 sem reiniciar os workers; o registro é uma lista de `new Classe` montada uma vez
 * por processo, então o primeiro job depois disso caiu em "Class not found" na montagem do registro,
 * e todas as consultas falharam por 18 minutos, inclusive a pesquisa prévia de um cliente (R$ 69,58
 * debitados, lote 1167). Com a rede, a classe que sumiu vira uma `FonteAusente`, que o registro
 * descarta: aquela fonte sai como "falha interna nossa, valor devolvido" e as outras seguem.
 */
it('fonte com a classe apagada não derruba o registro: as outras seguem e a ausente fica registrada', function () {
    $registro = new FonteRegistry([
        new \App\Services\Consultas\Fontes\CadastroFonte,
        new \App\Services\Consultas\Fontes\Advocacia\FonteApagadaSemReiniciarWorkerDeTeste,
    ]);

    expect($registro->get('cadastro'))->not->toBeNull()
        ->and(collect($registro->todas())->contains(fn ($f) => $f instanceof FonteAusente))->toBeFalse()
        ->and($registro->ausentes())->toBe([\App\Services\Consultas\Fontes\Advocacia\FonteApagadaSemReiniciarWorkerDeTeste::class]);
});

it('a fonte ausente nunca fica pronta e não fornece atributo nenhum', function () {
    $ausente = new \App\Services\Consultas\Fontes\OutraFonteApagadaDeTeste;

    expect($ausente)->toBeInstanceOf(FonteAusente::class)
        ->and($ausente->pronta())->toBeFalse()
        ->and($ausente->fornece())->toBe([]);
});

it('a rede vale só para o namespace das fontes', function () {
    expect(class_exists('App\\Services\\Outro\\ClasseQueNaoExisteDeTeste'))->toBeFalse();
});
