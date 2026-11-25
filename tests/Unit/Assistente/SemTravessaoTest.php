<?php

use App\Services\Assistente\ConversaAssistente;

// 21/11/2026 (Felipe): travessão é marca de texto de IA; a resposta da Clara sai sem ele.
it('troca o travessao de separacao por virgula', function () {
    expect(ConversaAssistente::semTravessao('Recomendo a CND — ela sai na hora.'))
        ->toBe('Recomendo a CND, ela sai na hora.');
});

it('troca meia-risca e travessao colados por hifen', function () {
    expect(ConversaAssistente::semTravessao('Período 2020–2021 e A—B.'))
        ->toBe('Período 2020-2021 e A-B.');
});

it('texto sem travessao passa intacto', function () {
    expect(ConversaAssistente::semTravessao('Qual o estado do alvo?'))->toBe('Qual o estado do alvo?');
});
