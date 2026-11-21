@include('reports.consulta-lote._estilos')
<style>
    .grid2 { width:100%; border-collapse:separate; border-spacing:8px 0; }
    .grid2 > tbody > tr > td { width:50%; vertical-align:top; }
    .kpi { width:100%; border-collapse:collapse; }
    .kpi td { border:1px solid #e5e7eb; padding:6px 8px; }
    .kpi .lbl { font-size:9pt; color:#475569; text-transform: none; letter-spacing: 0; }
    .kpi .val { font-size:13pt; font-weight:bold; color:#111827; }
    .tab { width:100%; border-collapse:collapse; }
    .tab th { background:#f9fafb; border-bottom:1.5px solid #1f2937; padding:4px 5px; text-align:left; font-size:10pt; color:#6b7280; text-transform: none; letter-spacing: 0; }
    .tab td { border-bottom:1px solid #f3f4f6; padding:4px 5px; font-size:10pt; color:#374151; }
    .tab tbody tr:nth-child(even) td { background:#fbfbfc; }
    .tab .right { text-align:right; }
    .card { border:1px solid #e5e7eb; border-top:2px solid #1f2937; margin-bottom:8px; }
    .card-h { background:#f9fafb; border-bottom:1px solid #e5e7eb; padding:4px 6px; font-size:10pt; font-weight:bold; color:#475569; text-transform:none; page-break-after:avoid; }
    .card-b { padding:5px 6px; }
    .kv td { padding:1px 3px; font-size:10pt; border:none; }
    .kv .k { color:#475569; text-transform: none; font-size:9pt; width:40%; }
    {{-- .ident (ficha de identificação) mora em reports/layout.blade.php — compartilhada por todos os PDFs. --}}
    .score-bar { background:#f3f4f6; height:14px; width:100%; }
    .comprovante a { color:#1d4ed8; font-size:10pt; }
</style>
