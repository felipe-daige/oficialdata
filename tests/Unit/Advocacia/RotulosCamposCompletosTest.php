<?php

/**
 * Todo campo exigido de um alvo precisa de NOME PRÓPRIO na mensagem de indisponibilidade.
 *
 * 🔴 Este teste é citado no `config/advocacia.php` desde sempre — e não existia. O buraco apareceu
 * em 2026-09-21, quando as 11 certidões do TJRS passaram a exigir `orgao_expedidor` e a mensagem
 * saiu com a chave crua: *"O requerimento do TJRS exige a razão social ou o nome completo, RG (sem
 * dígito), orgao_expedidor, Nome da mãe, Nascimento"*. "orgao_expedidor" não aparece em tela
 * nenhuma; o usuário lê o erro e não sabe qual caixa preencher.
 */
it('todo requisito de alvo e de PF tem rótulo humano', function () {
    $rotulos = (array) config('advocacia.rotulos_campos', []);

    $requisitos = collect((array) config('advocacia.requisitos_alvo', []))
        ->merge((array) config('advocacia.requisitos_pf', []))
        ->flatten()
        ->unique()
        ->values();

    $semRotulo = $requisitos
        ->reject(fn (string $campo): bool => trim((string) ($rotulos[$campo] ?? '')) !== '')
        ->values()
        ->all();

    expect($semRotulo)->toBe([], 'Campos exigidos sem rótulo em `advocacia.rotulos_campos` — a '
        .'mensagem de indisponibilidade devolveria a chave crua: '.implode(', ', $semRotulo));
});

it('nenhum rótulo é a própria chave — isso não ajudaria ninguém', function () {
    $iguais = collect((array) config('advocacia.rotulos_campos', []))
        ->filter(fn ($rotulo, $campo) => (string) $rotulo === (string) $campo)
        ->keys()
        ->all();

    expect($iguais)->toBe([]);
});
