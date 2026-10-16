<style>
    /* Mesmo papel claro/Inter/navy dos pareceres; sem capa extra para uma consulta pontual. */
    body { font-size:11pt; line-height:1.42; }
    .pp-cabecalho { position:fixed; left:0; width:100%; }
    .pp-cabecalho-linha { table-layout:fixed; border-collapse:collapse; }
    .pp-cabecalho-linha td { vertical-align:middle; padding:4px 0; border:0; }
    .pp-cabecalho-marca { width:28%; white-space:nowrap; }
    .pp-cabecalho-simbolo { display:inline-block; position:relative; width:32px; height:32px; background-color:#0b1b30; border-radius:7px; vertical-align:middle; }
    .pp-cabecalho-simbolo img { position:absolute; top:4px; left:4px; }
    .pp-cabecalho-nome { font-family:'InterXB'; font-size:13pt; color:#0b1b30; vertical-align:middle; margin-left:6px; }
    .pp-cabecalho-linha .pp-cabecalho-titulo { width:39%; padding-left:14px; }
    .pp-cabecalho-titulo p { font-family:'InterXB'; font-size:16pt; line-height:1.2; color:#0b1b30; }
    .pp-cabecalho-titulo span { font-size:9pt; color:#526175; }
    .pp-cabecalho-protocolo { width:33%; text-align:right; }
    .pp-cabecalho-rotulo { font-size:9pt; color:#526175; }
    .pp-cabecalho-codigo { font-family:'InterSemi'; font-size:10pt; line-height:1.3; color:#0b1b30; word-wrap:break-word; }
    .pp-cabecalho-data { font-size:9pt; color:#526175; margin-top:2px; }
    .pp-cabecalho-regua { height:1.4pt; background-color:#0b1b30; border-left:32mm solid #bf9b54; }
    .pp-rodape-regua { height:1.4pt; background-color:#0b1b30; border-left:32mm solid #bf9b54; }
    .pp-rodape-linha { table-layout:fixed; }
    .pp-rodape-linha td { vertical-align:top; padding-top:6px; line-height:1.25; font-size:9pt; color:#526175; }
    .pp-rodape-marca { width:53%; }
    .pp-rodape-marca p { font-family:'InterXB'; font-size:10pt; color:#0b1b30; }
    .pp-rodape-marca span { font-size:9pt; }
    .pp-rodape-documento { width:33%; }
    .pp-rodape-documento span { font-family:'DejaVu Sans Mono', monospace; font-size:9pt; color:#0b1b30; }
    .pp-rodape-pagina { width:14%; text-align:right; }
    .pp-rodape-pagina span { display:block; height:12px; }
    .pp-abertura { background-color:#0b1b30; border-top:3pt solid #bf9b54; padding:5mm; margin-bottom:5mm; page-break-inside:avoid; }
    .pp-abertura .pp-edicao { color:#dfc78f; font-family:'InterSemi'; font-size:9pt; margin-bottom:2mm; }
    .pp-abertura h1 { color:#fff; font-size:21pt; line-height:1.18; margin:0 0 2mm; overflow-wrap:anywhere; }
    .pp-abertura .pp-documento { color:#fff; font-size:11pt; }
    .pp-abertura .pp-documento span { color:#fff; }
    .pp-abertura .pp-meta { color:#d0d9e5; font-size:9pt; margin-top:2mm; }
    .pp-resultado { border-left:3pt solid #047857; background-color:#f3f5f8; padding:3.5mm 4mm; margin-bottom:4mm; page-break-inside:avoid; }
    .pp-rotulo { font-size:9pt; color:#475569; margin-bottom:1mm; }
    .pp-resultado h2 { font-size:20pt; line-height:1.15; margin-bottom:2mm; }
    .pp-leitura { font-size:10pt; color:#334155; }
    .pp-pendente { margin-top:2mm; font-size:10pt; color:#854d0e; }
    .pp-indicadores { table-layout:fixed; margin-bottom:5mm; page-break-inside:avoid; }
    .pp-indicadores td { width:33.33%; padding:0 3mm; border-left:0.5pt solid #d7dfe8; vertical-align:top; }
    .pp-indicadores td:first-child { padding-left:0; border-left:0; }
    .pp-indicadores p { font-size:9pt; color:#475569; }
    .pp-indicadores .pp-numero { font-family:'InterSemi'; font-size:25pt; line-height:1.2; color:#0b1b30; margin-bottom:1mm; }
    .pp-matriculas { table-layout:fixed; }
    .pp-matriculas thead { display:table-header-group; }
    .pp-matriculas th { background-color:#edf1f6; color:#334155; font-family:'InterSemi'; font-weight:normal; font-size:10pt; text-align:left; padding:2mm; }
    .pp-matriculas td { vertical-align:top; overflow-wrap:anywhere; word-wrap:break-word; padding:2.5mm 2mm; line-height:1.4; }
    .pp-matricula-numero { font-family:'InterSemi'; color:#0b1b30; }
    .pp-ficha .ident-v { overflow-wrap:anywhere; word-wrap:break-word; }
    .ident td { line-height:1.25; padding-top:2px; padding-bottom:3px; }
    .ident-v { font-size:10pt; }
    .pp-nota { font-size:9pt; line-height:1.3; color:#475569; margin-top:2mm; }
    .pp-metodologia { page-break-inside:avoid; }
    .pp-metodologia p { font-size:9pt; line-height:1.3; margin-bottom:2mm; }
    .pp-fecho-nota { border-top:0.5pt solid #d7dfe8; padding-top:2mm; font-size:9pt; line-height:1.3; color:#475569; page-break-inside:avoid; page-break-after:avoid; }
    .pdf-autenticidade { margin-top:10px !important; }
    .pdf-autenticidade td { padding:8px !important; }
    .secao { margin-bottom:3mm; }
    .secao-header { font-size:13pt; page-break-after:avoid; }
    .secao-body { padding:2mm 0; }
    .table td { font-size:10pt; padding:1.8mm 2mm; }
    .pp-matriculas tr { page-break-inside:avoid; }
</style>
