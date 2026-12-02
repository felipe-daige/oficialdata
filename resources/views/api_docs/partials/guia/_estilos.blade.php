{{-- Estilo dos guias de API em PDF (cartório e geral). Escala 22/14/12/10.5/9.5/9 pt, Inter. --}}
<style>
    /* Escala: 22 / 14 / 12 / 10.5 / 9.5 / 9 pt. Uma família (Inter), pesos Semi e XB para hierarquia. */
    .g-h1 { font-family:'InterXB','Inter',sans-serif; font-size:22pt; line-height:1.15; color:#0f1a29; margin:0 0 10px; }
    .g-h2 { font-family:'InterXB','Inter',sans-serif; font-size:14pt; line-height:1.2; color:#0f1a29; margin:0 0 4px; }
    .g-lead { font-size:11pt; color:#334155; line-height:1.55; margin:0 0 14px; }
    .g-p { font-size:10.5pt; color:#334155; line-height:1.5; margin:0 0 8px; }
    .g-nota { font-size:9pt; color:#5b6676; line-height:1.45; margin:6px 0 0; }
    .g-secao { margin:0 0 18px; }
    .g-regua { border-top:1.2pt solid #0f1a29; margin:0 0 10px; }

    /* Cadeia: três estações numa linha. O passo 3 leva o selo verde de fé pública. */
    .g-trilho { width:100%; border-collapse:collapse; margin:6px 0 4px; }
    .g-trilho td { vertical-align:top; padding:0; }
    .g-trilho .est { width:31%; }
    .g-trilho .lig { width:3.5%; }
    .g-trilho tr.num td { font-family:'InterXB','Inter',sans-serif; font-size:28pt; line-height:1; color:#12304f; padding-bottom:5px; }
    .g-trilho tr.num td.fe { color:#165b3a; }
    .g-trilho tr.corpo td { border-top:2pt solid #12304f; padding-top:8px; }
    .g-trilho tr.corpo td.fe { border-top-color:#165b3a; }
    .g-trilho tr.corpo td.lig { border-top:2pt solid #c3ccd6; }
    .g-est-nome { font-family:'InterXB','Inter',sans-serif; font-size:12pt; color:#0f1a29; margin:0 0 4px; }
    .g-est-txt { font-size:9.5pt; color:#334155; line-height:1.45; }
    .g-est-sai { font-size:9pt; color:#334155; line-height:1.4; margin-top:7px; padding:5px 7px; background-color:#f1f4f8; }
    .g-est-sai.fe { background-color:#e8f3ec; color:#174a31; }

    .g-ganhos { width:100%; border-collapse:collapse; }
    .g-ganhos td { padding:6px 0; border-bottom:0.5pt solid #e2e8f0; vertical-align:top; font-size:10pt; line-height:1.45; color:#334155; }
    .g-ganhos td.q { width:34%; font-family:'InterSemi','Inter',sans-serif; color:#0f1a29; padding-right:12px; }

    /* Serviço: régua lateral (verde = fé pública), nome grande, fatos em duas colunas. */
    .g-serv { border-left:3pt solid #9aa8b8; padding:2px 0 2px 12px; margin:0 0 16px; page-break-inside:avoid; }
    .g-serv.fe { border-left-color:#165b3a; }
    .g-serv-cab { width:100%; border-collapse:collapse; }
    .g-serv-cab td { vertical-align:baseline; padding:0; }
    .g-serv-nome { font-family:'InterXB','Inter',sans-serif; font-size:13pt; color:#0f1a29; }
    .g-marca { text-align:right; font-family:'InterSemi','Inter',sans-serif; font-size:9pt; color:#5b6676; white-space:nowrap; }
    .g-marca.fe { color:#165b3a; }
    .g-marca.beta { color:#9a5b00; }
    .g-serv-desc { font-size:10pt; color:#334155; line-height:1.45; margin:3px 0 6px; }
    .g-fatos { width:100%; border-collapse:collapse; }
    .g-fatos td { padding:3px 0; vertical-align:top; font-size:9.5pt; line-height:1.4; color:#334155; }
    .g-fatos td.r { width:22%; color:#5b6676; }

    /* Preço: fórmula tipográfica, painel fixo × estimativa, tabela de taxas. */
    .g-formula { width:100%; border-collapse:collapse; margin:2px 0 10px; }
    .g-formula td { vertical-align:top; padding:0; }
    .g-formula .termo { font-family:'InterXB','Inter',sans-serif; font-size:15pt; color:#0f1a29; line-height:1.2; }
    .g-formula .op { width:7%; text-align:center; font-family:'InterXB','Inter',sans-serif; font-size:15pt; color:#9aa8b8; }
    .g-formula .sub { font-size:9pt; color:#5b6676; margin-top:3px; line-height:1.35; }
    .g-fixo { width:100%; border-collapse:collapse; margin:0 0 10px; }
    .g-fixo td { width:50%; vertical-align:top; padding:7px 11px; font-size:9.5pt; line-height:1.45; color:#334155; }
    .g-fixo .t { font-family:'InterSemi','Inter',sans-serif; font-size:10.5pt; margin-bottom:3px; }
    .g-taxas { width:100%; border-collapse:collapse; margin:4px 0 6px; }
    .g-taxas th { padding:5px 8px; text-align:center; font-weight:normal; vertical-align:bottom; border-bottom:1.2pt solid #0f1a29; }
    .g-taxas th:first-child { text-align:left; padding-left:0; }
    .g-taxas th .p { font-family:'InterSemi','Inter',sans-serif; font-size:12pt; color:#0f1a29; }
    .g-taxas th .m { font-size:9pt; color:#5b6676; margin-top:2px; }
    .g-taxas th.ofer .p { color:#165b3a; }
    .g-taxas td { padding:4px 8px; border-bottom:0.5pt solid #dce3e9; text-align:center; font-size:11pt; color:#0f1a29; vertical-align:middle; }
    .g-taxas td:first-child { text-align:left; padding-left:0; font-size:10pt; color:#334155; }
    .g-taxas td .d { font-size:9pt; color:#5b6676; margin-top:1px; }
    .g-taxas td.ofer { background-color:#eef6f1; color:#165b3a; font-family:'InterSemi','Inter',sans-serif; }

    /* Cobertura por estado. */
    .g-uf td { padding:1px 5px; line-height:1.2; font-size:9.5pt; }
    .g-uf th { padding:3px 5px; }
    .g-ind { color:#a3adba; }
    .g-ok { color:#165b3a; font-family:'InterSemi','Inter',sans-serif; }

    /* Integração. */
    .g-passo { width:100%; border-collapse:collapse; }
    .g-passo td { padding:6px 0; border-bottom:0.5pt solid #e2e6ec; vertical-align:top; font-size:10pt; line-height:1.45; color:#334155; }
    .g-passo td.n { width:22px; font-family:'InterXB','Inter',sans-serif; color:#12304f; }
    .g-code { font-family:'DejaVu Sans Mono', monospace; font-size:8.5pt; color:#0f1a29; }
    .g-bloco-code { font-family:'DejaVu Sans Mono', monospace; font-size:8.5pt; line-height:1.45; color:#0f1a29; background-color:#f4f6f9; border-left:3pt solid #12304f; padding:8px 10px; margin:6px 0 8px; white-space:pre; }
    .g-lim { width:100%; border-collapse:collapse; margin-top:4px; }
    .g-lim td { padding:4px 0; border-bottom:0.5pt solid #e2e8f0; font-size:10pt; color:#334155; }
    .g-lim td.v { text-align:right; font-family:'InterSemi','Inter',sans-serif; color:#0f1a29; }

    .g-regra { width:100%; border-collapse:collapse; }
    .g-regra td { padding:5px 0; border-bottom:0.5pt solid #e2e8f0; vertical-align:top; font-size:10pt; line-height:1.4; color:#334155; }
    .g-regra td.q { width:36%; font-family:'InterSemi','Inter',sans-serif; color:#0f1a29; padding-right:12px; }

    /* Fecho: as duas formas de contratar e a faixa de contato. */
    .g-opcoes { width:100%; border-collapse:collapse; margin:4px 0 12px; page-break-inside:avoid; }
    .g-opcoes td { width:50%; vertical-align:top; padding:8px 12px; border-top:3pt solid #9aa8b8; background-color:#f6f8fa; }
    .g-opcoes td.dest { border-top-color:#165b3a; background-color:#eef6f1; }
    .g-opcoes .t { font-family:'InterSemi','Inter',sans-serif; font-size:12pt; color:#0f1a29; }
    .g-opcoes .v { font-family:'InterXB','Inter',sans-serif; font-size:15pt; color:#0f1a29; margin:2px 0 3px; }
    .g-opcoes td.dest .v { color:#165b3a; }
    .g-opcoes .x { font-size:9.5pt; color:#334155; line-height:1.45; }

    .g-final { page-break-before:always; color:#172e46; }
    .g-final .g-h2 { font-size:21pt; }
    .g-final-intro { font-size:11pt; line-height:1.5; margin:10pt 0 14pt; }
    .g-final-doc { background-color:#eef4fa; border-left:3pt solid #28678e; padding:12pt 15pt; font-size:11pt; }
    .g-final-doc p, .g-contato p { margin:4pt 0; line-height:1.45; font-size:11pt; }
    .g-final a { color:#174e73; text-decoration:underline; font-family:'InterSemi','Inter',sans-serif; }
    .g-final h3 { font-size:14pt; margin:16pt 0 5pt; font-family:'InterXB','Inter',sans-serif; }
    .g-final dl { margin:0 0 15pt; }
    .g-final dt { border-top:0.6pt solid #d2dce5; padding-top:7pt; font:11pt 'InterSemi','Inter',sans-serif; }
    .g-final dd { font-size:11pt; line-height:1.45; margin:3pt 0 7pt; color:#34485c; }
    .g-contato { background-color:#12304f; color:#fff; padding:13pt 15pt; }
    .g-contato h3 { color:#fff; margin:0; }
    .g-contato a { color:#fff; font-size:11pt; }
</style>
