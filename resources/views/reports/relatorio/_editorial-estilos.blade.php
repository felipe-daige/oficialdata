<style>
@page :first { margin: 26mm 20mm 22mm 20mm; }
body { font-size: 11pt; color: #142135; }
p, .txt { font-size: 11pt; line-height: 1.45; margin-bottom: 2.5mm; orphans: 2; widows: 2; }
a { color: #215386; }
.hd .r { font-size: 9pt !important; }
.ft { font-size: 9pt; padding-right: 16mm; }
.sec { margin: 4mm 0 2mm; }
.sec-t { font-size: 14pt; letter-spacing: -0.3pt; }
.sec-n { font-size: 9pt; color: #745800; background-color: #fcf2c9; }
.sec-n-td { width: 10mm; }
h3 { font-size: 12pt; margin: 4mm 0 2mm; }
.bloco { margin-bottom: 3mm; }
.sub { font-size: 10pt; letter-spacing: 0.3pt; margin: 4mm 0 2mm; }
.table, .t { margin: 2mm 0 4mm; }
.table th, .t th { font-size: 10pt; letter-spacing: 0; padding-bottom: 2mm; }
.table td, .t td, .apt td { font-size: 10pt; padding: 1.5mm 2mm 1.5mm 0; line-height: 1.4; word-wrap: break-word; }
.table thead, .t thead { display: table-header-group; page-break-inside: avoid; page-break-after: avoid; }
.nota, .det, .t .det, .proc .det, .ident .k, .aviso, .tag-privada { font-size: 9pt; line-height: 1.4; }
.table .mono, .proc .n, .proc .vl { font-size:10pt; }
.proc .n, .table .mono { white-space: nowrap; }
.ident .v { font-size: 11pt; }
.t .grp { page-break-after: avoid; }
.t .grp td { padding-top: 3mm; font-size: 10pt; letter-spacing: 0; }
.abertura { border-top: 3pt solid #bf9b54; background-color: #0b1b30; color: #ffffff; padding: 5mm; margin-bottom: 4mm; page-break-inside: avoid; }
.abertura .edicao { font-family: 'InterSemi'; font-size: 9pt; letter-spacing: 1pt; color: #dfc78f; margin-bottom: 2mm; }
.abertura h1 { font-family: 'InterXB'; font-weight: normal; font-size: 18pt; line-height: 1.2; margin: 0 0 3mm; color: #ffffff; }
.abertura .documento { font-size: 11pt; color: #ffffff; }
.abertura .metadados { font-size: 9pt; color: #c5d0df; margin: 2mm 0 0; }
.indicadores-editoriais { width: 100%; table-layout: fixed; margin: 4mm 0; page-break-inside: avoid; }
.indicadores-editoriais td { vertical-align: top; border-left: 0.5pt solid #d7dfe8; padding: 0 3mm; }
.indicadores-editoriais td:first-child { border: 0; padding-left: 0; }
.indicadores-editoriais td:last-child { padding-right: 0; }
.indicador-valor { height: 13mm; font-family: 'InterSemi'; font-size: 27pt; line-height: 1.2; color: #0b1b30; white-space: nowrap; }
.indicador-valor.indicador-longo { font-size: 18pt; }
.indicadores-editoriais p { font-size: 10pt; margin: 1.5mm 0; }
.indicador-etiqueta { display: inline-block; font-size: 9pt; padding: 1mm 2mm; border-radius: 3pt; }
.valor-monetario { white-space: nowrap; }
.badge, .chip { font-size: 9pt; padding: 1mm 2mm; border-radius: 3pt; vertical-align: middle; line-height: 1.2; }
.resultado-editorial { margin: 2mm 0 3mm; page-break-inside: avoid; }
.resultado-editorial .nome-fonte { display: inline-block; vertical-align: middle; margin-right: 2mm; }
.box { background-color: #f3f5f8; padding: 3mm; margin: 3mm 0; }
.box h3 { font-size: 12pt; }
.fecho-editorial { border-top: 1pt solid #061122; margin-top: 4mm; page-break-inside: avoid; table-layout: fixed; }
.fecho-editorial td { padding-top: 3mm; vertical-align: middle; }
.fecho-editorial strong { font-family: 'InterSemi'; font-weight: normal; font-size: 11pt; }
.fecho-editorial a { font-size: 9pt; color: #526175; text-decoration: none; word-wrap: break-word; }
.fecho-editorial img { display: block; margin-left: auto; }
.sec-resultado { width: 100%; }
.sec-resultado .resultado-selo { text-align: right; width: 37%; }
.sec-resultado .sec-t { font-size: 14pt; }
.sintese-editorial { margin: 2mm 0 3mm; }
.sintese-editorial p { margin-bottom: 2mm; }
.metodologia-editorial .txt, .metodologia-editorial p { font-size: 9pt; line-height: 1.45; }
.t thead tr, .table thead tr { page-break-after: avoid; }
.t tbody tr:first-child, .table tbody tr:first-child { page-break-before: avoid; }

.grupo-curto { page-break-inside: avoid; }
.credito-status { padding: 5mm; margin: 3mm 0; page-break-inside: avoid; }
.credito-status .credito-status-titulo { font-family: 'InterSemi'; font-size: 22pt; line-height: 1.2; margin: 0 0 2mm; }
.credito-status .credito-status-detalhe { font-size: 11pt; margin: 0; }
.table td, .t td { vertical-align: middle; }
.tabela-conferencia .badge { margin: 0; }
.tabela-conferencia .nota { margin: 1mm 0 0; }
.linha-status { page-break-inside: avoid; }
.linha-status-texto { display: inline-block; vertical-align: middle; margin-right: 3mm; line-height: 1.2; }
.linha-status .badge { display: inline-block; vertical-align: middle; }
.credito-status .credito-status-data { font-size: 9pt; margin: 2mm 0 0; }
.achado-principal { border-left: 4pt solid #b45309; background-color: #fff4df; padding: 4mm; margin: 3mm 0; page-break-inside: avoid; }
.achado-principal h3 { font-size: 17pt; line-height: 1.25; margin: 2mm 0; }
.achado-principal .achado-valor { font-family: 'InterSemi'; font-size: 25pt; margin: 2mm 0; white-space: nowrap; }
.achado-principal .achado-etiqueta { font-size: 9pt; color: #76581b; }
.achado-principal p { margin: 2mm 0; }
</style>
