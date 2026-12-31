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
@if($laudo ?? false)
/* Ficha do Imóvel: o relatório do imóvel em formato de laudo (_laudo-imovel), escrito para quem não é do direito.
   Corpo maior, linhas curtas, cores da marca no lugar do azul-marinho. */
@page { margin: 30mm 20mm 22mm 20mm; }
@page :first { margin: 30mm 20mm 22mm 20mm; }
.hd { top: -21mm; }
.hd td, .hd div { font-family: 'Inter'; }
.ft { padding-right: 0; }
body { color: #1C2A22; }
p, .txt { font-size: 11pt; line-height: 1.5; }
strong, b { font-family: 'InterSemi'; font-weight: normal; }
a { color: #10422E; }
.ponto { display: inline-block; width: 2.8mm; height: 2.8mm; border-radius: 1.4mm; margin-right: 2mm; }
.laudo-kicker { font-family: 'InterSemi'; font-size: 9pt; letter-spacing: 1.2pt; color: #56625B; margin: 0 0 1.5mm; }
.laudo-nome { font-family: 'InterXB'; font-weight: normal; font-size: 25pt; line-height: 1.1; color: #10422E; margin: 0 0 1.5mm; }
.laudo-onde { font-size: 12pt; line-height: 1.35; margin: 0 0 1mm; }
.laudo-meta { font-size: 10pt; line-height: 1.35; color: #56625B; margin: 0 0 6mm; }
.laudo-sinal { border: 0.8pt solid; border-radius: 4mm; margin: 0 0 6mm; page-break-inside: avoid; }
.laudo-sinal-t { width: 100%; }
.laudo-sinal td { vertical-align: top; }
.laudo-junto { page-break-inside: avoid; }
.laudo-sinal-icone { width: 18.5mm; padding: 5mm 0 0 5mm; }
.laudo-sinal-corpo { padding: 4.5mm 6mm 4mm 0; }
.laudo-circulo { width: 11.9mm; height: 9.4mm; padding-top: 2.6mm; border-radius: 6mm; color: #ffffff; font-family: 'DejaVu Sans'; font-weight: bold; font-size: 16pt; line-height: 1; text-align: center; }
.laudo-rotulo { font-family: 'InterSemi'; font-size: 9pt; letter-spacing: 1.4pt; line-height: 1.3; margin: 0 0 1mm; }
.laudo-titulo { font-family: 'InterXB'; font-size: 18pt; line-height: 1.2; margin: 0 0 1.5mm; }
.laudo-frase { font-size: 11pt; line-height: 1.4; margin: 0; }
.laudo-h { font-family: 'InterXB'; font-weight: normal; font-size: 14pt; color: #10422E; margin: 0 0 2mm; page-break-after: avoid; }
.laudo-h-pontos { margin-top: 5.5mm; }
.laudo-ponto-t { font-family: 'InterSemi'; font-size: 11.5pt; }
.laudo-ponto-d { font-size: 10pt; color: #56625B; }
.laudo-ponto-s { font-size: 10.5pt; margin-top: 0.6mm !important; }
.laudo-ponto-f { font-size: 10.5pt; color: #10422E; margin-top: 0.4mm !important; }
.laudo-quadros { width: 100%; table-layout: fixed; margin: 0; page-break-inside: avoid; }
.laudo-quadros td { width: 50%; vertical-align: top; padding: 0 2.5mm 2.5mm 0; }
.laudo-quadros td.ultimo { padding-right: 0; }
.quadro-pergunta { font-size: 10pt; color: #3F4A44; margin-bottom: 0.8mm !important; }
.quadro-resposta { font-family: 'InterSemi'; font-size: 11.5pt; padding-left: 4.8mm; text-indent: -4.8mm; }
.laudo-h-icone { position: relative; top: 0.6mm; margin-right: 0.6mm; }
.quadro { border: 0.7pt solid #D5DCD8; border-radius: 2.5mm; padding: 2.6mm 3.5mm; }
.quadro-t { width: 100%; }
.quadro-t td { vertical-align: top; padding: 0; }
.quadro-t td.quadro-icone { width: 7mm; padding-top: 1.65mm; }
.quadro p { margin: 0; line-height: 1.35; }
.laudo-card { border: 0.7pt solid #E1E7E3; border-radius: 3mm; margin: 0 0 3mm; page-break-inside: avoid; }
.laudo-card-t { width: 100%; }
.laudo-card td { vertical-align: top; }
.laudo-card-icone { width: 14mm; padding: 3.2mm 0 0 3.5mm; }
.laudo-bola { width: 10mm; height: 7.4mm; padding-top: 2.6mm; border-radius: 5mm; text-align: center; }
.laudo-card-corpo { padding: 3mm 4mm 3mm 1mm; }
.laudo-card-topo { width: 100%; }
.laudo-card-topo td { vertical-align: top; padding: 0; }
.laudo-card-selo { width: 30mm; text-align: center; white-space: nowrap; }
.laudo-card p { margin: 0; line-height: 1.38; }
.laudo-ponto-t { font-family: 'InterSemi'; font-size: 11.5pt; }
.laudo-ponto-d { font-size: 10pt; color: #56625B; }
.laudo-ponto-s { font-size: 10.5pt; margin-top: 1.2mm !important; }
.laudo-fazer { width: 100%; background-color: #EEF4EF; border-radius: 2mm; margin-top: 2mm; }
.laudo-fazer td { vertical-align: top; padding: 1.8mm 3mm 1.8mm 0; font-size: 10.5pt; line-height: 1.38; color: #10422E; }
.laudo-fazer td.laudo-fazer-icone { width: 7mm; padding: 4.1mm 0 0 2.8mm; }
.laudo-checklist { width: 100%; margin: 0; page-break-inside: avoid; }
.laudo-checklist td { vertical-align: top; padding: 2.6mm 0 2.4mm; border-bottom: 0.5pt solid #E6EBE8; }
.laudo-checklist p { margin: 0; line-height: 1.35; }
.ck-caixa { width: 8mm; }
.laudo-caixa { width: 3.8mm; height: 3.8mm; border: 0.9pt solid #10422E; border-radius: 0.9mm; margin-top: 1.7mm; }
.ck-item { font-family: 'InterSemi'; font-size: 11pt; }
.ck-porque { font-size: 9.5pt; color: #56625B; margin-top: 0.6mm !important; }
.ck-quem { width: 40mm; text-align: center; padding-left: 3mm !important; }
.ck-tag { display: inline-block; font-family: 'InterSemi'; font-size: 8.5pt; color: #10422E; background-color: #EEF4EF; padding: 0.7mm 2.4mm; border-radius: 3mm; }
.sec-laudo td.sec-icone { width: 8mm; vertical-align: top; padding-top: 3.7mm; }
.laudo-apoio { font-size: 10pt; line-height: 1.35; color: #56625B; margin: 0 0 2mm; }
.laudo-fonte { font-size: 9pt; line-height: 1.35; color: #56625B; margin: 1mm 0 0; }
/* Detalhes: título com fio verde, sem número; tabelas com bolinha, pílulas suaves. */
.sec-laudo { width: 100%; margin: 9mm 0 2mm; page-break-after: avoid; }
.sec-laudo td { padding-top: 0; }
.sec-laudo .sec-t { font-family: 'InterXB'; font-size: 15pt; letter-spacing: -0.2pt; color: #10422E; }
.sec-laudo .resultado-selo { text-align: right; }
.laudo-pessoa { width: 100%; margin: 0 0 1mm; }
.laudo-pessoa td { font-size: 10pt; color: #56625B; vertical-align: middle; padding: 0; }
.laudo-pessoa td.laudo-pessoa-selo { width: 34mm; text-align: center; }
.table th { color: #56625B; border-bottom: 0.8pt solid #10422E; }
.table td { font-size: 10.5pt; }
.table-resto { margin-top: -4mm; page-break-inside: avoid; }
.table td.com-ponto { padding-left: 4.8mm; text-indent: -4.8mm; }
/* O que consta sai em vermelho; o laranja fica para a dúvida (não saiu, não conferiu). Felipe, 15/12/2026. */
.consta { font-family: 'InterSemi'; color: #B91C1C; }
.atencao { font-family: 'InterSemi'; color: #78350F; }
.pilula { display: inline-block; font-family: 'InterSemi'; font-size: 9pt; padding: 0.8mm 2.6mm; border-radius: 3mm; vertical-align: middle; }
.sob { display: block; font-size: 9.5pt; color: #56625B; white-space: nowrap; }
.num { white-space: nowrap; }
.table td.num { font-size: 10pt; }
.laudo-registro { border: 0.7pt solid #E1E7E3; border-radius: 3mm; padding: 2.6mm 4mm 2.2mm; margin: 0 0 3mm; page-break-inside: avoid; }
.laudo-registro-topo { width: 100%; }
.laudo-registro-topo td { vertical-align: middle; padding: 0; font-size: 11.5pt; }
.laudo-registro-topo td.laudo-registro-selo { width: 34mm; text-align: center; }
.laudo-registro-topo td.laudo-registro-de { width: 60mm; font-size: 10pt; color: #56625B; }
.campos { width: 100%; table-layout: fixed; }
.campos td { vertical-align: top; padding: 1.6mm 3mm 0 0; }
.campos p { margin: 0; line-height: 1.3; }
.campo-k { font-size: 9pt; color: #56625B; }
.campo-v { font-size: 10.5pt; }
.campo-curto { white-space: nowrap; }
.laudo-obs { font-size: 9.5pt; line-height: 1.4; color: #56625B; margin: 1.6mm 0 0; }
.laudo-processos-t { font-family: 'InterSemi'; font-size: 10.5pt; color: #56625B; margin: 1mm 0 0.5mm; page-break-after: avoid; }
.laudo-processo { width: 100%; border-bottom: 0.5pt solid #E6EBE8; page-break-inside: avoid; }
.laudo-processo td { vertical-align: top; padding: 1.8mm 0 0; font-size: 10.5pt; line-height: 1.35; }
.laudo-processo tr.laudo-processo-sob td { padding: 0.4mm 0 1.8mm; font-size: 9.5pt; color: #56625B; }
.laudo-processo td.laudo-processo-valor { width: 50mm; text-align: right; white-space: nowrap; }
.laudo-alertas, .laudo-ficha { width: 100%; }
.laudo-alertas td, .laudo-ficha td { vertical-align: top; padding: 1.8mm 0; border-bottom: 0.5pt solid #E6EBE8; font-size: 10.5pt; line-height: 1.4; }
.laudo-alertas td.laudo-alertas-cor { width: 6mm; }
.laudo-ficha td.laudo-ficha-k { width: 32mm; color: #56625B; }
.laudo-venda { width: 100%; border-bottom: 0.5pt solid #E6EBE8; page-break-inside: avoid; }
.laudo-venda td { vertical-align: top; padding: 2mm 0; font-size: 10.5pt; line-height: 1.35; }
.laudo-venda td.laudo-venda-data { width: 32mm; }
.laudo-venda-topo, .laudo-venda-quem { width: 100%; }
.laudo-venda-topo td, .laudo-venda-quem td { padding: 0 0 0.8mm; }
.laudo-venda-topo td.laudo-venda-valor { width: 62mm; text-align: right; white-space: nowrap; }
.laudo-venda-quem td.laudo-venda-lado { width: 12mm; color: #56625B; }
.laudo-venda-quem td.laudo-venda-doc { width: 52mm; text-align: right; color: #56625B; white-space: nowrap; }
.laudo-glossario { width: 100%; }
.laudo-glossario td { vertical-align: top; padding: 1.8mm 4mm 1.8mm 0; border-bottom: 0.5pt solid #E6EBE8; font-size: 10pt; line-height: 1.4; }
.laudo-glossario td.termo { width: 30mm; font-family: 'InterSemi'; color: #10422E; }
@endif
</style>
