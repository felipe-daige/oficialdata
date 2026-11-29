{{-- Estilos do Guia das APIs (abertura com logos, catálogo por órgão), além de `_estilos`. Usado pelo
     guia e pela Parte 2 da proposta comercial. --}}
<style>
    /* Mosaico de origens: as marcas oficiais são o elemento forte da abertura. */
    .a-origens { width:100%; border-collapse:collapse; margin:6px 0 4px; }
    .a-origens td { width:10%; text-align:center; vertical-align:top; padding:4px 1px 3px; border-bottom:0.5pt solid #e7ebf0; }
    .a-origens img { width:27px; height:27px; }
    .a-origens .s { font-family:'InterSemi','Inter',sans-serif; font-size:7.5pt; color:#334155; margin-top:3px; line-height:1.15; }

    /* O que você ganha: grade de três colunas, título e frase. */
    .a-ganhos { width:100%; border-collapse:collapse; margin-top:2px; }
    .a-ganhos td { width:33.3%; vertical-align:top; padding:6px 12px 7px 0; border-bottom:0.5pt solid #e2e8f0; font-size:9pt; line-height:1.4; color:#334155; }
    .a-ganhos td.fim { padding-right:0; }
    .a-ganhos .t { font-family:'InterSemi','Inter',sans-serif; font-size:10pt; color:#0f1a29; margin-bottom:1px; }

    /* Áreas: número grande e rótulo, em uma faixa (índice do catálogo). */
    .a-mapa { width:100%; border-collapse:collapse; margin:4px 0 2px; }
    .a-mapa td { width:25%; vertical-align:top; padding:8px 10px 9px 0; border-top:2pt solid #12304f; }
    .a-mapa td.cart { border-top-color:#165b3a; }
    .a-mapa .n { font-family:'InterXB','Inter',sans-serif; font-size:20pt; line-height:1; color:#12304f; }
    .a-mapa td.cart .n { color:#165b3a; }
    .a-mapa .l { font-size:9pt; color:#334155; line-height:1.35; margin-top:4px; }

    /* Catálogo: uma linha por órgão (logo, nome, consultas em duas colunas). */
    .a-cat { width:100%; border-collapse:collapse; }
    .a-area-cab { width:100%; border-collapse:collapse; border-bottom:1.6pt solid #12304f; }
    .a-area-cab.cart { border-bottom-color:#165b3a; }
    .a-area-cab td { padding:6px 0 4px; vertical-align:baseline; }
    .a-area-cab .t { font-family:'InterXB','Inter',sans-serif; font-size:14pt; color:#0f1a29; }
    .a-area-cab .c { text-align:right; font-size:9pt; color:#5b6676; white-space:nowrap; }
    .a-area-preco { font-size:9pt; color:#5b6676; padding:4px 0 2px; }
    .a-area-preco .v { font-family:'InterSemi','Inter',sans-serif; color:#0f1a29; }
    .a-area-preco .i { font-family:'InterSemi','Inter',sans-serif; color:#165b3a; }
    .a-cat tr.org-linha { page-break-inside:avoid; }
    .a-cat tr.org-linha > td { vertical-align:top; padding:8px 0 6px; border-bottom:0.5pt solid #dfe5ec; }
    .a-cat td.lg { width:34px; padding-right:8px; }
    .a-cat td.lg img { width:30px; height:30px; }
    .a-placa { width:30px; height:30px; line-height:30px; text-align:center; background-color:#e7edf4; color:#12304f; font-family:'InterXB','Inter',sans-serif; font-size:8pt; }
    .a-cat td.org { width:22%; padding-right:14px; }
    .a-cat td.org .s { font-family:'InterXB','Inter',sans-serif; font-size:10.5pt; color:#0f1a29; line-height:1.15; }
    .a-cat td.org .n { font-size:8pt; color:#5b6676; line-height:1.3; margin-top:2px; }
    .a-sub { width:100%; border-collapse:collapse; }
    .a-sub td { width:50%; vertical-align:top; padding:0 8px 5px 0; font-size:9pt; line-height:1.3; color:#0f1a29; }
    .a-sub .slug { font-family:'DejaVu Sans Mono', monospace; font-size:7pt; color:#7a8595; }
    .a-sub .pr { font-size:8.5pt; margin-top:1px; }
    .a-sub .av { color:#0f1a29; font-family:'InterSemi','Inter',sans-serif; }
    .a-sub .in { color:#165b3a; font-family:'InterSemi','Inter',sans-serif; padding-left:6px; }
    .a-sub .em { font-size:8pt; color:#9a5b00; padding-left:4px; }

    .a-faixas td.qt { color:#5b6676; font-size:10pt; }
</style>
