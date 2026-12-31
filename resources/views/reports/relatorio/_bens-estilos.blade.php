<style>
@page :first { margin: 26mm 20mm 22mm 20mm; }
body { font-size: 11pt; color: #142135; }
p { line-height: 1.45; margin-bottom: 2.5mm; orphans: 2; widows: 2; }
a { color: #215386; text-decoration: underline; }
.hd .r { font-size: 9pt !important; }
.ft { font-size: 9pt; padding-right: 16mm; }
.sec { margin: 4mm 0 2mm; }
.sec-t { font-size: 14pt; letter-spacing: -0.3pt; }
.sec-n { font-size: 9pt; color: #745800; background-color: #fcf2c9; }
.sec-n-td { width: 10mm; }
h3 { font-size: 12pt; margin: 5mm 0 2mm; }
.table { margin: 2mm 0 4mm; }
.table th { font-size: 10pt; padding-bottom: 2mm; }
.table td { font-size: 10pt; padding: 1.5mm 2mm 1.5mm 0; line-height: 1.4; }
.table thead { display: table-header-group; page-break-inside: avoid; page-break-after: avoid; }
.matriculas thead tr { page-break-after: avoid; }
.nota { font-size: 9pt; color: #526175; line-height: 1.4; }
.abertura { border-top: 3pt solid #bf9b54; background-color: #0b1b30; color: #ffffff; padding: 4mm 5mm; margin-bottom: 4mm; page-break-inside: avoid; }
.abertura .edicao { font-family: 'InterSemi'; font-size: 9pt; letter-spacing: 1.2pt; color: #dfc78f; margin-bottom: 2mm; }
.abertura h1 { font-family: 'InterXB'; font-weight: normal; font-size: 18pt; line-height: 1.2; margin: 0 0 3mm; }
.abertura .documento { font-size: 11pt; }
.abertura .metadados { font-size: 9pt; color: #c5d0df; margin: 3mm 0 0; }
.abertura .nota { color: #c5d0df; }
.abertura h1, .abertura .documento { color: #ffffff; }
.resultado-titulo { font-family: 'InterSemi'; font-size: 12pt; margin: 0 0 3mm; }
.resumo-bens { margin-bottom: 2mm; }
.resumo-bens th:first-child { width: 54%; }
.resumo-bens .numero { font-family: 'InterSemi'; font-size: 13pt; }
.indicadores-bens { width: 100%; table-layout: fixed; margin: 3mm 0; border-collapse: collapse; page-break-inside: avoid; }
.indicadores-bens td { width: 33.33%; vertical-align: top; border-left: 0.5pt solid #d7dfe8; padding: 0 4mm; }
.indicadores-bens td:first-child { border: 0; padding-left: 0; }
.indicador-numero { font-family: 'InterSemi'; font-size: 30pt; line-height: 1.1; color: #0b1b30; }
.indicadores-bens p { font-size: 10pt; margin: 1mm 0 2mm; }
.indicador-badge { display: inline-block; font-family: 'InterSemi'; font-size: 9pt; border-radius: 3pt; padding: 1.5mm 2mm; }
.sintese { border-left: 2pt solid #c59b35; padding: 1mm 0 1mm 3mm; margin: 3mm 0; }
.sintese p { font-size: 10pt; margin-bottom: 1.5mm; }
.sintese p:last-child { margin: 0; }
.cadastro-dados td:first-child { width: 32%; color: #526175; }
.matriculas .grupo-registro { background-color: #f2f5f8; padding: 2mm; color: #142135; border: 0; font-size: 10pt; }
.matriculas .grupo-registro p { font-family: 'Inter'; font-size: 9pt; line-height: 1.4; margin: 1mm 0 0; }
.matriculas .nota { margin-top: 1mm; }
.matriculas a { font-size: 9pt; white-space: nowrap; }
.bem-card { border-top: 1pt solid #b9c5d3; padding: 3mm 0; margin: 3mm 0; page-break-inside: avoid; }
.bem-card h3 { font-family: 'InterSemi'; font-size: 13pt; margin: 0 0 2mm; }
.bem-card p { margin-bottom: 2mm; }
.bem-dados { margin: 2mm 0; }
.bem-dados td { vertical-align: top; font-size: 10pt; padding: 1mm 0; }
.bem-dados .campo { width: 32%; color: #526175; font-size: 9pt; padding-right: 3mm; }
.bem-procedencia { border-top: 0.5pt solid #e2e6ec; padding-top: 2mm; margin-top: 2mm; }
.bem-procedencia p, .aviso-patrimonial { font-size: 9pt; color: #526175; line-height: 1.4; }
.bem-procedencia p { margin-bottom: 1mm; }
.bem-acao { margin-top: 2mm; }
.bem-acao p { font-size: 9pt; }
.empresa-bens-cabecalho { page-break-after: avoid; }
.inicio-cobertura { page-break-inside: avoid; page-break-after: avoid; }
.limites { border-top: 0.5pt solid #cbd4de; padding-top: 3mm; margin-top: 4mm; }
.limites p { font-size: 9pt; color: #526175; }
.fecho-bens { border-top: 1pt solid #061122; margin-top: 4mm; page-break-inside: avoid; table-layout: fixed; }
.fecho-bens td { padding-top: 3mm; vertical-align: middle; }
.fecho-bens strong { font-family: 'InterSemi'; font-weight: normal; font-size: 11pt; }
.fecho-bens a { font-size: 9pt; color: #526175; text-decoration: none; word-wrap: break-word; }
.fecho-bens .qr { width: 24mm; text-align: right; }
.fecho-bens img { display: block; margin-left: auto; }
.endereco-bens { border-top: 1pt solid #bf9b54; padding: 2mm 0; margin: 2mm 0; page-break-inside: avoid; }
.endereco-bens .endereco-origem { font-family: 'InterSemi'; color: #766038; font-size: 9pt; letter-spacing: 0.7pt; text-transform: uppercase; margin: 0 0 2mm; }
.endereco-bens h3 { font-family: 'InterSemi'; font-size: 12pt; line-height: 1.3; margin: 0 0 3mm; }
.imagens-bens { width: 100%; table-layout: fixed; border-collapse: collapse; margin: 3mm 0 1mm; }
.imagens-bens td { vertical-align: top; padding: 0 2mm 0 0; }
.imagens-bens td:last-child { padding-right: 0; }
.imagens-bens img { width: 100%; height: auto; }
.imagens-bens p { font-size: 9pt; color: #526175; margin: 1.5mm 0 0; }
.endereco-bens .endereco-fonte { font-size: 9pt; color: #526175; margin: 2mm 0 0; }
.resultado-badge { display: inline-block; font-size: 9pt; padding: 1mm 2mm; border-radius: 3pt; }
.abertura-compacta { padding: 4mm 5mm; margin-bottom: 3mm; }
.abertura-compacta h1 { font-size: 17pt; margin-bottom: 2mm; }
.abertura-compacta .edicao { margin-bottom: 2mm; }
.abertura-compacta .metadados { margin-top: 1mm; }
.endereco-composicao { width: 100%; table-layout: fixed; border-collapse: collapse; }
.endereco-composicao td { vertical-align: top; }
.endereco-composicao .endereco-texto { padding-right: 5mm; }
.imagens-bens { margin: 0; }
.imagens-bens td { padding: 0; }
.fontes-empresa { width: 100%; border-collapse: collapse; margin: 1mm 0; }
.fontes-empresa tr { page-break-inside: avoid; }
.fontes-empresa td { border: 0; padding: 1mm 0; vertical-align: middle; }
.fontes-empresa .fonte-empresa-selo { width: 45mm; text-align: center; }
.fontes-empresa .resultado-badge { display: inline-block; line-height: 1.2; }
</style>
