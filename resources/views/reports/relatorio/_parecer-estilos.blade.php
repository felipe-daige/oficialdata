@use('App\Support\Reports\ParecerPdf')
{!! ParecerPdf::fontesCss() !!}
/* Miolo: 26mm em cima (cabeçalho), 20mm nas laterais, 22mm embaixo (rodapé). A capa não tem margem. */
@page { size: A4 portrait; margin: 26mm 20mm 22mm 20mm; }
@page :first { margin: 0; }
* { box-sizing: border-box; }
table, tr, td, th, div, p, h1, h2, h3, ul, li { margin: 0; padding: 0; }
body { font-family: 'Inter', 'DejaVu Sans', sans-serif; font-size: 10pt; line-height: 1.45; color: #0f1a29; }
.mono { font-family: 'DejaVu Sans Mono', monospace; }
.nw { white-space: nowrap; }
.r { text-align: right; }
.mut { color: #5f6b7c; }
.semi { font-family: 'InterSemi', 'Inter', sans-serif; }
table { border-collapse: collapse; width: 100%; }

/* A capa é o partial compartilhado `reports.partials._capa-parecer`. */
/* ── Cabeçalho e rodapé do miolo (filhos diretos do body: só assim repetem) ── */
.hd { position: fixed; top: -17mm; left: 0; width: 100%; height: 10mm; border-bottom: 0.6pt solid #e2e6ec; }
.hd td { vertical-align: middle; font-size: 8pt; color: #7a8597; }
.hd img { width: 6mm; height: 6mm; vertical-align: -1.6mm; margin-right: 1.8mm; }
.hd .marca { font-family: 'InterXB'; font-size: 9.5pt; color: #0f1a29; }
.ft { position: fixed; bottom: -10mm; left: 0; width: 100%; border-top: 0.6pt solid #e2e6ec; padding-top: 2mm; font-size: 8pt; color: #6b7585; }
.ft b { font-family: 'InterSemi'; font-weight: normal; color: #0f1a29; }

/* ── Seções ── */
.sec { width: auto; margin: 0 0 4mm; page-break-after: avoid; }
.sec td { vertical-align: middle; }
.sec-n-td { width: 12mm; }
.sec-n { font-family: 'DejaVu Sans Mono', monospace; font-size: 8.5pt; color: #8a6a00; background-color: #fdf3c9; padding: 0.6mm 1.8mm; }
.sec-t { font-family: 'InterXB'; font-size: 19pt; letter-spacing: -0.5pt; }
.bloco { margin-bottom: 10mm; }
.sub { font-family: 'InterSemi'; font-size: 7.5pt; letter-spacing: 1.4pt; color: #5f6b7c; margin: 6mm 0 2mm; page-break-after: avoid; }
.txt { font-size: 10pt; line-height: 1.6; color: #253246; margin-bottom: 3mm; }
.nota { font-size: 8.5pt; color: #5f6b7c; margin-top: 2mm; }
.aviso { font-size: 8.5pt; color: #6b4300; background-color: #fff7e6; border-left: 2pt solid #e0a64a; padding: 2mm 3mm; margin: 2mm 0 3mm; page-break-inside: avoid; }

/* Régua e números do sumário */
.regua td { height: 3mm; background-color: #e6eaf0; }
.regua td.on { background-color: {{ $corResumo ?? $semaforo['hex'] }}; }
.regua td.gap { width: 1.5mm; background-color: #ffffff; }
.regua-l td { font-size: 7.5pt; color: #7a8597; padding-top: 1.2mm; }
.kpi { margin: 7mm 0 4mm; border-top: 1.2pt solid #0f1a29; border-bottom: 0.6pt solid #e2e6ec; }
.kpi td { width: 25%; vertical-align: top; padding: 4mm 3mm 4mm 0; }
.kpi td + td { padding-left: 4mm; border-left: 0.6pt solid #e2e6ec; }
.kpi .v { font-family: 'InterXB'; font-size: 22pt; line-height: 1; letter-spacing: -0.8pt; }
.kpi .v .de { font-family: 'Inter'; font-size: 11pt; color: #9aa4b2; letter-spacing: 0; }
.kpi .k { font-size: 8pt; color: #5f6b7c; margin-top: 1.6mm; line-height: 1.3; }
.apt td { padding: 2.2mm 0; border-bottom: 0.5pt solid #eceff3; vertical-align: top; font-size: 9.5pt; }
.apt .dot { width: 6mm; }
.apt .dot span { display: inline-block; width: 2.4mm; height: 2.4mm; border-radius: 1.2mm; margin-top: 1mm; }
.apt .ref { width: 16mm; text-align: right; font-family: 'DejaVu Sans Mono', monospace; font-size: 7.5pt; color: #8a6a00; }

/* Tabelas do miolo: linha nunca é cortada entre páginas; cabeçalho repete */
.t { table-layout: fixed; }
.t th { text-align: left; font-family: 'InterSemi'; font-weight: normal; font-size: 7pt; letter-spacing: 1pt; color: #5f6b7c; padding: 0 2mm 1.8mm 0; border-bottom: 1pt solid #0f1a29; }
.t td { padding: 2.2mm 2mm 2.2mm 0; border-bottom: 0.5pt solid #e8ebf0; vertical-align: top; font-size: 9pt; }
.t tr { page-break-inside: avoid; }
.t .det { font-size: 8pt; color: #5f6b7c; margin-top: 0.6mm; line-height: 1.35; }
.t .grp td { font-family: 'InterSemi'; font-size: 7.5pt; letter-spacing: 1.2pt; color: #0f1a29; padding-top: 5mm; border-bottom: 1pt solid #0f1a29; }
.ident td { width: 50%; vertical-align: top; padding: 0 5mm 3.5mm 0; }
.ident .k { font-size: 7.5pt; color: #5f6b7c; }
.ident .v { font-family: 'InterSemi'; font-size: 10pt; }

/* Chips com contorno: legíveis em impressão preto e branco */
.chip { display: inline-block; font-family: 'InterSemi'; font-size: 7.5pt; padding: 0.5mm 2.2mm; border-radius: 3mm; border: 0.7pt solid; white-space: nowrap; }
.c-ok { color: #04674a; border-color: #8fcfb6; background-color: #ecf8f3; }
.c-warn { color: #8a4b00; border-color: #eabf78; background-color: #fff6e5; }
.c-bad { color: #a11d16; border-color: #eba59f; background-color: #fdeeed; }
.c-unk { color: #4b5565; border-color: #c8ced8; background-color: #f4f6f8; }
.c-and { color: #1f4f86; border-color: #aac2e2; background-color: #eef4fb; }

/* Processos */
.trib td { background-color: #f3f5f8; padding: 3mm 3.5mm; border-left: 2.2pt solid {{ ParecerPdf::NAVY }}; vertical-align: bottom; }
.trib .nm { font-family: 'InterXB'; font-size: 11pt; }
.trib .tot { font-family: 'InterXB'; font-size: 18pt; line-height: 1; }
.proc td { padding-top: 1.6mm; padding-bottom: 1.6mm; }
.proc .det { font-size: 7.6pt; }
.socios td { padding-top: 1.3mm; padding-bottom: 1.3mm; }
.proc .n { font-family: 'DejaVu Sans Mono', monospace; font-size: 7.6pt; white-space: nowrap; }
.proc .vl { text-align: right; white-space: nowrap; font-family: 'InterSemi'; font-size: 8.5pt; padding-right: 0; }

.privada { border: 0.8pt dashed #9aa4b2; padding: 4mm; }
.tag-privada { display: inline-block; background-color: #4b5563; color: #fff; font-family: 'InterSemi'; font-size: 7.5pt; padding: 0.5mm 2mm; }

/* Fecho de autenticidade, espelha a capa */
.fecho { margin-top: 8mm; background-color: {{ ParecerPdf::NAVY }}; background-image: url("{{ ParecerPdf::gradeDataUri() }}"); background-repeat: repeat; page-break-inside: avoid; }
.fecho td { padding: 6mm; vertical-align: middle; color: #fff; }
.fecho img { width: 28mm; height: 28mm; background-color: #fff; padding: 1.5mm; }
.fecho .k { font-family: 'InterSemi'; font-size: 7pt; letter-spacing: 1.4pt; color: {{ ParecerPdf::AMBAR }}; }
.fecho .t1 { font-family: 'InterXB'; font-size: 13pt; margin: 1.5mm 0; }
.fecho .t2 { font-size: 8.5pt; color: #c9d6e6; }
.fecho .h { font-family: 'DejaVu Sans Mono', monospace; font-size: 8pt; color: #fff; margin-top: 2mm; }
