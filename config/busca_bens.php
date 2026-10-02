<?php

return [
    /*
    |--------------------------------------------------------------------------
    | Janelas de abertura — TRÊS, e não uma
    |--------------------------------------------------------------------------
    |
    | Até 2026-08-30 havia um gate só, e ele governava investigação, acervo e dossiê juntos. Abriu
    | um, abriu os três. Na abertura ao público ficou claro que as três coisas têm prontidão
    | diferente, então cada uma passou a ter a sua chave — todas lidas por `App\Support\BuscaBens`,
    | que continua sendo a fonte ÚNICA (nenhum consumidor repete `is_admin`).
    |
    | `false` (default) = só admin; os demais recebem a vitrine "em breve" e o selo BREVE no menu.
    |
    */

    // O canvas `/app/investigacao` — a superfície operacional. ABERTO em 2026-08-30.
    'publica' => env('BUSCA_BENS_PUBLICA', false),

    // O acervo `/app/bens`. Fechado de 2026-08-30 a 2026-10-02; ABERTO em 2026-10-02 (Felipe), junto
    // com o item "Bens" na sidebar de advogado/imobiliária. A tela responde "o que já foi
    // localizado" — cliente novo, sem histórico, cai no estado vazio e o trabalho começa na
    // investigação.
    'acervo_publico' => env('BUSCA_BENS_ACERVO_PUBLICO', false),

    // O DOSSIÊ da investigação (gerar/baixar o PDF). Continua FECHADO (2026-08-30): ele cobra,
    // despacha para a fila e monta 39 páginas com imagens — é a peça mais cara e a menos rodada.
    // 🔴 O selo na tela não é o gate: as três rotas (`dossie`, `dossie.status`, `dossie.baixar`)
    // recusam no servidor, senão bastaria adivinhar a URL.
    'dossie_publico' => env('BUSCA_BENS_DOSSIE_PUBLICO', false),
];
