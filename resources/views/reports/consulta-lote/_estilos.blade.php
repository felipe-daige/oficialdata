{{-- Estilos do relatório de consulta (quadro de fontes, cartões de resultado, listas). Também
     usados pelo dossiê, que mostra as mesmas fontes com o mesmo desenho. --}}
<style>
    .muted { color: #6b7280; }
    .badge { white-space: nowrap; }
    .panorama-bloco { margin-bottom: 8px; page-break-inside: avoid; }
    .table th {
        background: #f9fafb;
        border-bottom: 1.5px solid #1f2937;
        padding: 6px 5px;
        text-align: left;
        font-size:10pt;
        color: #6b7280;
        text-transform: none;
        letter-spacing: 0;
    }
    .table td {
        border-bottom: 1px solid #f3f4f6;
        padding: 5px;
        vertical-align: top;
        font-size:10pt;
        color: #374151;
    }
    .table tbody tr:nth-child(even) td { background: #fbfbfc; }
    .right { text-align: right; }
    .center { text-align: center; }
    .small { font-size:9pt; }
    /* ── Resumo do lote — kv horizontal ──────────────────────── */
    .lote-kv { width: 100%; border-collapse: collapse; }
    .lote-kv td { border: none; padding: 2px 6px; font-size:10pt; vertical-align: top; }
    .lote-kv .k { color: #475569; text-transform: none; font-size:9pt; }
    .lote-kv .v { color: #111827; font-weight: bold; }
    /* ── Detalhamento por CNPJ ───────────────────────────────── */
    .cnpj-block { margin-bottom: 12px; page-break-inside: avoid; }
    .cnpj-head { background: #1f2937; color: #fff; padding: 5px 8px; }
    .cnpj-head .doc { font-family: DejaVu Sans Mono, monospace; font-size:11pt; font-weight: bold; }
    .cnpj-head .nome { font-size:11pt; color: #e5e7eb; }
    .cnpj-resumo {
        padding: 5px 8px; font-size:10pt; color: #374151;
        background: #f9fafb; border: 1px solid #e5e7eb; border-top: none;
    }
    .cards { width: 100%; border-collapse: separate; border-spacing: 6px 6px; table-layout: fixed; }
    .cards > tbody > tr > td { width: 50%; vertical-align: top; padding: 0; border: none; word-wrap: break-word; }
    .card { border: 1px solid #e5e7eb; border-top: 2px solid #1f2937; }
    .card-head { background: #f9fafb; border-bottom: 1px solid #e5e7eb; padding: 4px 6px; }
    .card-head td { border: none; padding: 0; }
    .card-title { font-size:10pt; font-weight: bold; color: #6b7280; text-transform: none; letter-spacing: 0; }
    .card-body { padding: 5px 6px; }
    .kv { width: 100%; border-collapse: collapse; }
    .kv td { padding: 1px 3px; font-size:10pt; vertical-align: top; border: none; }
    .kv .k { color: #475569; text-transform: none; font-size:9pt; width: 40%; }
    .kv .v { color: #374151; }
    .list-title { font-size:9pt; color: #475569; text-transform: none; letter-spacing: 0; margin-top: 5px; }
    .list-item { font-size:10pt; color: #374151; line-height: 1.3; }
    .msg { font-size:9pt; color: #6b7280; font-style: italic; border-left: 2px solid #e5e7eb; padding-left: 5px; margin-top: 5px; }
    .comprovante { margin-top: 6px; font-size:10pt; }
    .comprovante a { color: #1d4ed8; text-decoration: underline; font-weight: bold; }
    /* Composição editorial própria da consulta; compatível com o dompdf. */
    body { font-size:11pt; line-height: 1.55; }
    .secao { margin-bottom: 20px; }
    /* .secao-header vem do layout (padrão parecer, 2026-10-07). */
    .secao-body { padding: 10px 0; }
    .card-title { font-size:11pt; color: #14294a; text-transform: none; letter-spacing: 0; }
    .kv { table-layout: fixed; }
    .kv td { padding: 5px 3px; font-size:11pt; word-wrap: break-word; }
    .kv .k { font-size:10pt; color: #64748b; }
    .badge { white-space: normal; font-size:10pt; }
    .list-title { font-size:11pt; color: #475569; margin-top: 10px; page-break-after: avoid; }
    .list-item, .msg, .comprovante { font-size:11pt; line-height: 1.55; word-wrap: break-word; }
    .msg { padding: 7px 9px; margin-top: 8px; background: #f8fafc; }
    .table th { font-size:10pt; padding: 7px 5px; }
    .table td { font-size:11pt; padding: 6px 5px; }
    .consulta-capa { padding: 8px 16px; }
    .capa-eyebrow { color: #64748b; font-size:11pt; text-transform: none; letter-spacing: 0; }
    .capa-titulo { font-size: 20pt; line-height: 1.2; color: #14294a; margin: 16px 0 24px; text-align: center; white-space: nowrap; }
    .capa-assunto { font-size: 17px; color: #111827; line-height: 1.4; word-wrap: break-word; }
    .capa-documento { font-size:11pt; color: #64748b; margin-top: 8px; }
    .capa-meta { margin-top: 16px; table-layout: fixed; }
    .capa-meta td { padding: 6px 10px 6px 0; border-top: 1px solid #e2e8f0; vertical-align: top; word-wrap: break-word; }
    .capa-label { color: #64748b; font-size:10pt; text-transform: none; margin-bottom: 4px; }
    .capa-valor { font-size:11pt; color: #14294a; }
    .capa-nota { margin-top: 10px; padding-top: 8px; border-top: 2px solid #14294a; color: #64748b; font-size:11pt; }
    .capa-escopo { margin-top: 10px; }
    .capa-escopo-titulo { font-size:12pt; color: #14294a; font-weight: bold; margin-bottom: 8px; page-break-after: avoid; }
    .capa-escopo-grupo { padding: 3px 0; page-break-inside: avoid; }
    .capa-tema { font-size:11pt; font-weight: bold; color: #334155; }
    .capa-fontes { font-size:11pt; color: #475569; word-wrap: break-word; }
    .capa-subtexto, .capa-restrito { font-size:10pt; color: #64748b; margin-top: 6px; }
    .documento-abertura { page-break-inside: avoid; margin-bottom: 20px; }
    .documento-identidade { font-size:11pt; color: #334155; }
    .documento-uf { color: #64748b; margin-left: 5px; }
    .documento-cadastro { margin-top: 8px; font-size:11pt; color: #334155; }
    .documento-dado { display: inline-block; margin-right: 16px; }
    .documento-label { color: #64748b; margin-right: 4px; }
    .documento-numero { font-size:11pt; color: #64748b; letter-spacing: 0; text-transform: none; }
    .documento-nome { font-size: 20px; color: #14294a; line-height: 1.3; margin: 6px 0; word-wrap: break-word; }
    .lote-kv { table-layout: fixed; }
    .lote-kv td { padding: 7px 6px; font-size:11pt; word-wrap: break-word; }
    .lote-kv .k { font-size:10pt; color: #64748b; width: 19%; }
    .resultado-fonte { margin-bottom: 22px; border-bottom: 1px solid #cbd5e1; padding-bottom: 12px; }
    .resultado-abertura { background: #f1f5f9; border-left: 5px solid; padding: 12px 14px; page-break-inside: avoid; page-break-after: avoid; }
    .resultado-fonte-nome { font-size:11pt; font-weight: bold; color: #334155; word-wrap: break-word; }
    .resultado-indice { color: #64748b; font-size:11pt; margin-right: 7px; }
    .resultado-rotulo { color: #64748b; font-size:10pt; margin-top: 9px; text-transform: none; letter-spacing: 0; }
    .resultado-veredito { font-size: 19px; line-height: 1.3; font-weight: bold; color: #14294a; word-wrap: break-word; }
    .resultado-mensagem { padding: 10px 14px; color: #334155; font-size:11pt; word-wrap: break-word; }
    .resultado-campos { table-layout: fixed; width: 100%; }
    .resultado-campos td { width: 50%; padding: 9px 14px; vertical-align: top; border-bottom: 1px solid #e2e8f0; word-wrap: break-word; }
    .resultado-campo-label { font-size:10pt; color: #64748b; margin-bottom: 3px; page-break-after: avoid; }
    .resultado-campo-valor { font-size:11pt; color: #172033; line-height: 1.5; white-space: pre-line; word-wrap: break-word; }
    .resultado-campo-longo { padding: 9px 14px; border-bottom: 1px solid #e2e8f0; }
    .resultado-ressalva, .resultado-nota { margin: 10px 0; padding: 9px 14px; background: #f8fafc; border-left: 2px solid #cbd5e1; font-size:11pt; color: #475569; word-wrap: break-word; }
    .resultado-legenda { font-size:11pt; font-weight: bold; page-break-after: avoid; }
    .resultado-lista-titulo { font-size:11pt; font-weight: bold; color: #334155; padding: 12px 14px 5px; page-break-after: avoid; }
    .resultado-lista-item { padding: 6px 14px; border-bottom: 1px solid #e2e8f0; font-size:11pt; word-wrap: break-word; }
    .resultado-comprovante { padding: 10px 14px 0; page-break-inside: avoid; }
    .resultado-comprovante a { color: #1d4ed8; font-size:11pt; font-weight: bold; text-decoration: underline; }
    .evidencia-subtitulo { font-size:10pt; font-weight:normal; margin-top:5px; color:#475569; word-wrap:break-word; }
    .evidencia-imagem { margin-bottom:10px; page-break-inside:avoid; }
    .evidencia-foto { display:block; max-width:100%; max-height:300px; margin:0 auto; border:1px solid #e5e7eb; }
    /* ── Relatório por quadro de fontes (13/11/2026) ─────────────── */
    .documento-abertura { border-top: 2.5pt solid #061122; border-bottom: 0.5pt solid #cbd5e1; padding: 10px 0 9px; margin-bottom: 14px; }
    .doc-ident { width: 100%; table-layout: fixed; }
    .doc-ident td { vertical-align: top; border: none; }
    .doc-ident-quem { width: 62%; padding-right: 12px; }
    .doc-ident-registro { width: 38%; border-left: 0.5pt solid #cbd5e1 !important; padding-left: 12px; }
    .doc-ident-tipo { font-family: 'InterSemi', 'Inter', sans-serif; font-size: 8.5pt; letter-spacing: 1.1pt; color: #526175; }
    .doc-ident-nome { font-size: 16pt; line-height: 1.2; margin: 3px 0 4px; word-wrap: break-word; }
    .doc-ident-doc { font-family: 'InterSemi', 'Inter', sans-serif; font-size: 11pt; color: #0f1a29; }
    .doc-ident-kv { width: 100%; }
    .doc-ident-kv td { padding: 1.5px 0; font-size: 9.5pt; }
    .doc-ident-kv .k { width: 38%; color: #5f6b7c; }
    .doc-ident-kv .v { font-family: 'InterSemi', 'Inter', sans-serif; color: #0f1a29; word-wrap: break-word; }
    .doc-ident-campos { margin-top: 8px; font-size: 10pt; color: #0f1a29; }
    .doc-ident-campo { margin-right: 18px; }
    .doc-ident-campo .k { color: #5f6b7c; }
    .quadro-kpis { width: 100%; table-layout: fixed; margin-bottom: 12px; page-break-inside: avoid; }
    .quadro-kpis td { width: 33.33%; padding: 2px 12px; border-right: 0.5pt solid #cbd5e1; vertical-align: top; }
    .quadro-kpis td.ultimo { border-right: none; }
    .quadro-kpi-v { font-family: 'InterXB', 'Inter', sans-serif; font-size: 24pt; line-height: 1.1; color: #0f1a29; }
    .quadro-kpi-k { font-size: 10pt; color: #5f6b7c; }
    /* Sem `page-break-inside: avoid` no bloco: com 9 apontamentos ele não cabia no resto da folha
       e ia inteiro para a seguinte, deixando os três números sozinhos (lote 997). */
    .quadro-destaque { border-left: 3pt solid; padding: 9px 12px; margin-bottom: 10px; }
    .quadro-destaque-linha { page-break-inside: avoid; }
    .quadro-destaque-titulo { page-break-after: avoid; font-family: 'InterSemi', 'Inter', sans-serif; font-size: 9pt; letter-spacing: 1pt; text-transform: uppercase; margin-bottom: 3px; }
    .quadro-destaque-linha { font-size: 11pt; color: #0f1a29; padding: 2px 0; word-wrap: break-word; }
    .quadro-destaque-motivo { font-size: 10pt; color: #475569; }
    .quadro-fontes { width: 100%; table-layout: fixed; margin-top: 2px; }
    .quadro-fontes thead { display: table-header-group; }
    .quadro-fontes tr { page-break-inside: avoid; }
    .quadro-fontes th { font-family: 'InterSemi', 'Inter', sans-serif; font-weight: normal; font-size: 9pt; color: #5f6b7c; text-align: left; padding: 5px 8px; border-bottom: 0.5pt solid #cbd5e1; }
    .quadro-fontes td { font-size: 10.5pt; color: #0f1a29; padding: 5px 8px; border-bottom: 0.5pt solid #e2e6ec; vertical-align: top; word-wrap: break-word; line-height: 1.35; }
    .quadro-complemento { color: #5f6b7c; font-size: 10pt; }
    .quadro-marca { font-size: 7pt; color: #5f6b7c; margin-left: 1px; }
    .quadro-notas { font-size: 9pt; line-height: 1.5; color: #475569; margin: -6px 0 18px; }
    .quadro-notas-titulo { font-family: 'InterSemi', 'Inter', sans-serif; color: #334155; margin-bottom: 2px; }
    .quadro-nota-comum { margin-top: 6px; padding-top: 6px; border-top: 0.5pt solid #e2e6ec; }
    .busca-achado { border-left: 3pt solid; background-color: #f3f5f8; padding: 9px 12px; margin-bottom: 12px; page-break-inside: avoid; }
    .busca-achado-k { font-family: 'InterSemi', 'Inter', sans-serif; font-size: 8.5pt; letter-spacing: 1.1pt; color: #526175; }
    .busca-achado-v { font-family: 'InterXB', 'Inter', sans-serif; font-size: 15pt; line-height: 1.25; color: #0f1a29; word-wrap: break-word; }
    .resultado-campos td { padding: 5px 14px; }
    .resultado-campo-label { font-size: 9pt; margin-bottom: 0; }
    .resultado-campo-valor { line-height: 1.35; }
    .resultado-mensagem { padding: 8px 14px; line-height: 1.45; }
    .doc-ident-solicitante { font-size: 10pt; color: #5f6b7c; }
    .resultado-lista-qtd { font-family: 'Inter', sans-serif; font-size: 9pt; color: #5f6b7c; margin-left: 4px; }
    .lista-tabela { width: 100%; margin: 0 0 6px; }
    .lista-tabela thead { display: table-header-group; }
    .lista-tabela tr { page-break-inside: avoid; }
    .lista-tabela th { font-family: 'InterSemi', 'Inter', sans-serif; font-weight: normal; font-size: 9pt; color: #5f6b7c; text-align: left; padding: 4px 14px; border-bottom: 0.5pt solid #cbd5e1; }
    .lista-tabela td { font-size: 10.5pt; color: #0f1a29; padding: 6px 14px; border-bottom: 0.5pt solid #e2e6ec; vertical-align: top; word-wrap: break-word; line-height: 1.35; }
    .lista-ficha { margin: 0 0 8px; padding: 0 0 6px; border-bottom: 0.5pt solid #cbd5e1; }
    .lista-ficha-topo { padding: 6px 14px 3px; font-size: 11pt; color: #0f1a29; page-break-after: avoid; word-wrap: break-word; }
    .lista-ficha-ordem { font-size: 9pt; color: #5f6b7c; margin-right: 4px; }
    .lista-ficha-k { font-size: 9pt; color: #5f6b7c; }
    .lista-ficha-campos { width: 100%; table-layout: fixed; }
    .lista-ficha-campos td { width: 33.33%; padding: 3px 14px; vertical-align: top; border: none; word-wrap: break-word; }
    .lista-ficha-longo { padding: 3px 14px; }
    .lista-ficha .k { font-size: 8.5pt; color: #5f6b7c; line-height: 1.3; }
    .lista-ficha .v { font-size: 10pt; color: #0f1a29; line-height: 1.4; word-wrap: break-word; }
    .resultado-fonte { margin-bottom: 10px; padding-bottom: 6px; }
    .pdf-autenticidade { margin-top: 10px !important; }
    .secao-busca { margin-bottom: 4px; }
    .secao-busca .secao-body { padding-bottom: 0; }
    .secao-busca .resultado-fonte { margin-bottom: 4px; padding-bottom: 0; border-bottom: none; }
    .secao-busca .resultado-nota { margin-bottom: 4px; }
    .resultado-abertura { padding: 8px 12px; border-left-width: 3pt; }
    .resultado-topo { width: 100%; table-layout: fixed; }
    .resultado-topo td { border: none; vertical-align: top; }
    .resultado-topo td.resultado-veredito { width: 34%; text-align: right; font-family: 'InterSemi', 'Inter', sans-serif; font-size: 11pt; font-weight: normal; line-height: 1.4; }
</style>
