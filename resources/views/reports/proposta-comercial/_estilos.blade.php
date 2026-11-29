{{-- Estilos da Parte 1 da proposta comercial (planos em cards, tabelas e caixas), herdados do antigo
     portfólio comercial. --}}
<style>
    .port-page { page-break-before:always; }
    .port-kicker { font-family:'InterSemi'; font-size:9pt; color:#8b691b; margin-bottom:7px; letter-spacing:1px; }
    .port-title { font-size:25pt; line-height:1.13; margin-bottom:13px; }
    .port-lead { font-size:11pt; color:#526175; margin-bottom:18px; line-height:1.5; }
    .port-h { font-size:14pt; margin:18px 0 7px; page-break-after:avoid; }
    .port-p { margin:8px 0 12px; font-size:11pt; }
    .port-note { font-size:9pt; color:#526175; line-height:1.45; margin:9px 0; }
    .port-box { background-color:#f3f5f8; border-left:2.5pt solid #061122; padding:13px 15px; margin:14px 0; page-break-inside:avoid; }
    .port-gold { background-color:#fcf7e8; border-color:#c49724; }
    .port-box h3 { font-size:13pt; margin-bottom:6px; }
    .port-table { table-layout:fixed; }
    .port-table td { font-size:10pt; padding:8px 6px; vertical-align:top; line-height:1.35; }
    .port-table th { font-size:9pt; padding:7px 6px; line-height:1.3; }
    .port-table .port-money { white-space:nowrap; font-family:'InterSemi'; }
    .port-stat { table-layout:fixed; border-top:1pt solid #061122; border-bottom:.5pt solid #dce2e8; margin:16px 0; }
    .port-stat td { padding:12px 10px; vertical-align:top; width:33.3%; }
    .port-stat .n { font-family:'InterXB'; font-size:25pt; color:#061122; }
    .port-stat .l { font-size:9pt; color:#526175; }
    .port-index td { padding:6px 0; border-bottom:.5pt solid #e2e6ec; font-size:10pt; }
    .port-index a { color:#0f1a29; text-decoration:none; }
    .port-index .page { width:10%; text-align:right; font-family:'InterSemi'; color:#8b691b; }
    /* 9pt (piso de apoio em PDF): com 32+ páginas o sumário de 10pt transbordava e a trava de paginação parava a geração (2026-10-21). */
    .port-index-pages td { padding:0; font-size:9pt; line-height:1.12; }
    .port-index-pages .page { width:8%; }
    .port-group { font-family:'InterXB'; font-size:12pt; padding:13px 0 5px; border-bottom:1pt solid #061122; margin-bottom:5px; page-break-after:avoid; }
    .port-sources td { padding:5px 5px; vertical-align:middle; }
    .port-sources thead { page-break-after:avoid; }
    .port-sources .port-group-cell { padding:0; background-color:#ffffff; }
    .port-sources .port-group { margin:0 0 5px; }
    .port-sources .sigla { font-family:'InterSemi'; color:#526175; font-size:9pt; line-height:1.2; }
    .port-sources .alvo { font-size:9pt; color:#526175; }
    .port-sources .status { font-size:9pt; color:#526175; }
    .port-private { font-size:9pt; color:#7b5d21; }
    .port-code { font-family:'DejaVu Sans Mono'; font-size:9pt; }
    .port-uf td { padding:2px 6px; line-height:1.12; }
    .port-compact td { padding:5px 6px; }
    .port-sources img { width:22px; height:22px; }
    .port-steps p { padding:8px 0; border-bottom:.5pt solid #e2e6ec; font-size:10pt; }
    .pc-grid { width:100%; table-layout:fixed; border-collapse:separate; border-spacing:0; margin:3px -6px 6px; }
    .pc-slot { width:50%; padding:0 7px 14px; vertical-align:top; border:0; }
    .pc-card { padding:13px; border:0.8pt solid #d8dfe7; border-radius:9px; background-color:#ffffff; page-break-inside:avoid; line-height:1.25; }
    .pc-featured { border:1.2pt solid #c49724; background-color:#fcf8ec; }
    .pc-eyebrow { font-family:'InterSemi'; font-size:9pt; color:#785a17; letter-spacing:.6px; margin-bottom:5px; }
    .pc-name { font-size:17pt; line-height:1.15; margin-bottom:6px; }
    .pc-price { font-family:'InterXB'; font-size:26pt; color:#061122; line-height:1.1; }
    .pc-price span { font-family:'Inter'; font-size:10pt; color:#526175; }
    .pc-quota { border-top:.5pt solid #d8dfe7; margin-top:8px; padding-top:7px; margin-bottom:7px; }
    .pc-quota strong { font-family:'InterXB'; font-size:22pt; line-height:1.1; }
    .pc-quota div { display:inline; font-size:10pt; color:#526175; padding-left:5px; }
    .pc-benefits { list-style:none; margin:0; padding:0; }
    .pc-benefits li { font-size:11pt; line-height:1.2; margin-bottom:3px; padding-left:7px; border-left:1.3pt solid #c49724; }
    .pc-foot { font-size:9pt; line-height:1.3; color:#526175; border-top:.5pt solid #d8dfe7; margin-top:7px; padding-top:5px; }
    .pc-wide { height:auto; min-height:0; }
    .pc-wide-table { width:100%; table-layout:fixed; }
    .pc-wide-table td { border:0; padding:0; vertical-align:top; }
    .pc-wide-table .pc-wide-info { width:49%; padding-right:18px; }
    .pc-wide-table .pc-wide-benefits { width:51%; padding-top:6px; }
    .pc-saving { background-color:#eaf1f8; color:#17385e; padding:8px; margin:9px 0; font-size:10pt; line-height:1.35; }
    .pc-saving strong { font-family:'InterXB'; font-size:15pt; }
    .pc-discounts { width:100%; table-layout:fixed; margin:9px 0; border-collapse:collapse; }
    .pc-discounts td { border:0; vertical-align:top; padding:5px 5px 5px 0; }
    .pc-discount-number { font-family:'InterXB'; font-size:27pt; line-height:1.1; color:#17385e; }
    .pc-discount-label { font-size:10pt; line-height:1.25; color:#33475d; }
    .partner-price { font-family:'InterXB'; font-size:29pt; line-height:1.1; color:#061122; }
    .partner-price span { font-family:'Inter'; font-size:10pt; color:#526175; }
    .partner-caption { font-size:10pt; line-height:1.35; color:#526175; margin-top:5px; }
    .partner-economy { background-color:#17385e; color:#ffffff; padding:13px 15px; margin:12px 0; }
    .partner-economy .partner-caption { color:#e2edf8; }
    .partner-economy-value { font-family:'InterXB'; font-size:29pt; line-height:1.15; }
    .partner-summary { width:100%; table-layout:fixed; border-collapse:separate; border-spacing:10px 0; margin:14px -10px; }
    .partner-summary > tbody > tr > td { width:50%; padding:12px; vertical-align:top; border:.8pt solid #d8dfe7; background-color:#f8fafc; }
    .partner-summary h2 { font-size:17pt; line-height:1.2; margin:3px 0 8px; }
    .partner-summary p { font-size:11pt; line-height:1.35; margin:8px 0; }
    .partner-summary .partner-major { font-family:'InterXB'; font-size:26pt; color:#17385e; line-height:1.15; }
</style>
