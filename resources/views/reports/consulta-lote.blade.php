@extends('reports.layout')

@section('titulo', 'Relatório de consulta · #'.$lote->id)
@section('rodape_hash', \App\Support\PdfReport::hashDocumento('lote', $lote->id, optional($lote->updated_at)->timestamp))
@section('rodape_doc_tipo', 'lote')

@section('cabecalho')
    @include('reports.consulta-lote._cabecalho')
@endsection

@section('meta')
    <div>{{ $compra_label }}</div>
    <div>Lote #{{ $lote->id }}</div>
@endsection

@push('estilos')
<style>
    .muted { color: #6b7280; }
    .badge { white-space: nowrap; }
    .panorama-bloco { margin-bottom: 8px; page-break-inside: avoid; }
    .table th {
        background: #f9fafb;
        border-bottom: 1.5px solid #1f2937;
        padding: 6px 5px;
        text-align: left;
        font-size: 7.5px;
        color: #6b7280;
        text-transform: uppercase;
        letter-spacing: .08em;
    }
    .table td {
        border-bottom: 1px solid #f3f4f6;
        padding: 5px;
        vertical-align: top;
        font-size: 8px;
        color: #374151;
    }
    .table tbody tr:nth-child(even) td { background: #fbfbfc; }
    .right { text-align: right; }
    .center { text-align: center; }
    .small { font-size: 7px; }
    /* ── Resumo do lote — kv horizontal ──────────────────────── */
    .lote-kv { width: 100%; border-collapse: collapse; }
    .lote-kv td { border: none; padding: 2px 6px; font-size: 8px; vertical-align: top; }
    .lote-kv .k { color: #9ca3af; text-transform: uppercase; font-size: 7px; }
    .lote-kv .v { color: #111827; font-weight: bold; }
    /* ── Detalhamento por CNPJ ───────────────────────────────── */
    .cnpj-block { margin-bottom: 12px; page-break-inside: avoid; }
    .cnpj-head { background: #1f2937; color: #fff; padding: 5px 8px; }
    .cnpj-head .doc { font-family: DejaVu Sans Mono, monospace; font-size: 10px; font-weight: bold; }
    .cnpj-head .nome { font-size: 9px; color: #e5e7eb; }
    .cnpj-resumo {
        padding: 5px 8px; font-size: 8px; color: #374151;
        background: #f9fafb; border: 1px solid #e5e7eb; border-top: none;
    }
    .cards { width: 100%; border-collapse: separate; border-spacing: 6px 6px; table-layout: fixed; }
    .cards > tbody > tr > td { width: 50%; vertical-align: top; padding: 0; border: none; word-wrap: break-word; }
    .card { border: 1px solid #e5e7eb; border-top: 2px solid #1f2937; }
    .card-head { background: #f9fafb; border-bottom: 1px solid #e5e7eb; padding: 4px 6px; }
    .card-head td { border: none; padding: 0; }
    .card-title { font-size: 8px; font-weight: bold; color: #6b7280; text-transform: uppercase; letter-spacing: .06em; }
    .card-body { padding: 5px 6px; }
    .kv { width: 100%; border-collapse: collapse; }
    .kv td { padding: 1px 3px; font-size: 8px; vertical-align: top; border: none; }
    .kv .k { color: #9ca3af; text-transform: uppercase; font-size: 7px; width: 40%; }
    .kv .v { color: #374151; }
    .list-title { font-size: 7px; color: #9ca3af; text-transform: uppercase; letter-spacing: .06em; margin-top: 5px; }
    .list-item { font-size: 8px; color: #374151; line-height: 1.3; }
    .msg { font-size: 7px; color: #6b7280; font-style: italic; border-left: 2px solid #e5e7eb; padding-left: 5px; margin-top: 5px; }
    .comprovante { margin-top: 6px; font-size: 8px; }
    .comprovante a { color: #1d4ed8; text-decoration: underline; font-weight: bold; }
    /* Composição editorial própria da consulta; compatível com o dompdf. */
    body { font-size: 10px; line-height: 1.55; }
    .secao { margin-bottom: 20px; }
    .secao-header { background: #eef2f6; color: #14294a; border-bottom: 1px solid #cbd5e1; padding: 8px 10px; font-size: 10px; letter-spacing: .04em; page-break-after: avoid; }
    .secao-header .meta { color: #475569; }
    .secao-body { padding: 10px 0; }
    .card-title { font-size: 10px; color: #14294a; text-transform: none; letter-spacing: 0; }
    .kv { table-layout: fixed; }
    .kv td { padding: 5px 3px; font-size: 9px; word-wrap: break-word; }
    .kv .k { font-size: 8px; color: #64748b; }
    .badge { white-space: normal; font-size: 8px; }
    .list-title { font-size: 9px; color: #475569; margin-top: 10px; page-break-after: avoid; }
    .list-item, .msg, .comprovante { font-size: 9px; line-height: 1.55; word-wrap: break-word; }
    .msg { padding: 7px 9px; margin-top: 8px; background: #f8fafc; }
    .table th { font-size: 8px; padding: 7px 5px; }
    .table td { font-size: 9px; padding: 6px 5px; }
    .consulta-capa { padding: 22px 16px 16px; }
    .capa-eyebrow { color: #64748b; font-size: 9px; text-transform: uppercase; letter-spacing: .14em; }
    .capa-titulo { font-size: 30px; line-height: 1.2; color: #14294a; margin: 16px 0 24px; }
    .capa-assunto { font-size: 17px; color: #111827; line-height: 1.4; word-wrap: break-word; }
    .capa-documento { font-size: 11px; color: #64748b; margin-top: 8px; }
    .capa-meta { margin-top: 24px; table-layout: fixed; }
    .capa-meta td { padding: 9px 10px 9px 0; border-top: 1px solid #e2e8f0; vertical-align: top; word-wrap: break-word; }
    .capa-label { color: #64748b; font-size: 8px; text-transform: uppercase; margin-bottom: 4px; }
    .capa-valor { font-size: 11px; color: #14294a; }
    .capa-nota { margin-top: 18px; padding-top: 12px; border-top: 2px solid #14294a; color: #64748b; font-size: 9px; }
    .capa-escopo { margin-top: 18px; }
    .capa-escopo-titulo { font-size: 12px; color: #14294a; font-weight: bold; margin-bottom: 8px; page-break-after: avoid; }
    .capa-escopo-grupo { padding: 6px 0; page-break-inside: avoid; }
    .capa-tema { font-size: 10px; font-weight: bold; color: #334155; }
    .capa-fontes { font-size: 9px; color: #475569; word-wrap: break-word; }
    .capa-subtexto, .capa-restrito { font-size: 8px; color: #64748b; margin-top: 6px; }
    .documento-abertura { page-break-inside: avoid; margin-bottom: 20px; }
    .documento-identidade { font-size: 10px; color: #334155; }
    .documento-uf { color: #64748b; margin-left: 5px; }
    .documento-cadastro { margin-top: 8px; font-size: 9px; color: #334155; }
    .documento-dado { display: inline-block; margin-right: 16px; }
    .documento-label { color: #64748b; margin-right: 4px; }
    .documento-numero { font-size: 9px; color: #64748b; letter-spacing: .08em; text-transform: uppercase; }
    .documento-nome { font-size: 20px; color: #14294a; line-height: 1.3; margin: 6px 0; word-wrap: break-word; }
    .lote-kv { table-layout: fixed; }
    .lote-kv td { padding: 7px 6px; font-size: 10px; word-wrap: break-word; }
    .lote-kv .k { font-size: 8px; color: #64748b; width: 19%; }
    .resultado-fonte { margin-bottom: 22px; border-bottom: 1px solid #cbd5e1; padding-bottom: 12px; }
    .resultado-abertura { background: #f1f5f9; border-left: 5px solid; padding: 12px 14px; page-break-inside: avoid; page-break-after: avoid; }
    .resultado-fonte-nome { font-size: 11px; font-weight: bold; color: #334155; word-wrap: break-word; }
    .resultado-indice { color: #64748b; font-size: 9px; margin-right: 7px; }
    .resultado-rotulo { color: #64748b; font-size: 8px; margin-top: 9px; text-transform: uppercase; letter-spacing: .06em; }
    .resultado-veredito { font-size: 19px; line-height: 1.3; font-weight: bold; color: #14294a; word-wrap: break-word; }
    .resultado-mensagem { padding: 10px 14px; color: #334155; font-size: 10px; word-wrap: break-word; }
    .resultado-campos { table-layout: fixed; width: 100%; }
    .resultado-campos td { width: 50%; padding: 9px 14px; vertical-align: top; border-bottom: 1px solid #e2e8f0; word-wrap: break-word; }
    .resultado-campo-label { font-size: 8px; color: #64748b; margin-bottom: 3px; page-break-after: avoid; }
    .resultado-campo-valor { font-size: 11px; color: #172033; line-height: 1.5; white-space: pre-line; word-wrap: break-word; }
    .resultado-campo-longo { padding: 9px 14px; border-bottom: 1px solid #e2e8f0; }
    .resultado-ressalva, .resultado-nota { margin: 10px 0; padding: 9px 14px; background: #f8fafc; border-left: 2px solid #cbd5e1; font-size: 9px; color: #475569; word-wrap: break-word; }
    .resultado-legenda { font-size: 9px; font-weight: bold; page-break-after: avoid; }
    .resultado-lista-titulo { font-size: 10px; font-weight: bold; color: #334155; padding: 12px 14px 5px; page-break-after: avoid; }
    .resultado-lista-item { padding: 6px 14px; border-bottom: 1px solid #e2e8f0; font-size: 10px; word-wrap: break-word; }
    .resultado-comprovante { padding: 10px 14px 0; page-break-inside: avoid; }
    .resultado-comprovante a { color: #1d4ed8; font-size: 10px; font-weight: bold; text-decoration: underline; }
</style>
@endpush

@section('conteudo')
    @include('reports.consulta-lote._capa', ['compraLabel' => $compra_label, 'lote' => $lote, 'resumo' => $resumo, 'gerado_em' => $gerado_em, 'emitente' => $emitente ?? 'OficialData', 'preset' => $preset])

    @if(!empty($detalhes) && $detalhes->count())
        @foreach($detalhes as $d)
            @include('reports.consulta-lote._cnpj', ['d' => $d, 'comFiscal' => $preset->comFiscal])
        @endforeach
    @else
        <div class="msg">Nenhum resultado disponível para este lote.</div>
    @endif
    @include('reports.consulta-lote._comprovantes')
@endsection
