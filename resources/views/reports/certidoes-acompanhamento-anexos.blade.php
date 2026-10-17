<!doctype html>
<html lang="pt-BR">
<head>
    <meta charset="utf-8">
    <title>Comprovantes de certidões</title>
    <style>
        @page { margin: 22mm 18mm; }
        body { font-family: DejaVu Sans, sans-serif; color: #172b45; font-size: 11pt; line-height: 1.5; }
        h1 { font-size: 20pt; margin: 0 0 6mm; }
        p { margin: 0 0 7mm; }
        table { width: 100%; border-collapse: collapse; font-size: 10pt; }
        th, td { padding: 4mm 2mm; text-align: left; border-bottom: 1px solid #d3d9e2; vertical-align: top; }
        th { background-color: #f1f5f9; }
        tr { page-break-inside: avoid; }
        .nota { margin-top: 8mm; font-size: 9pt; color: #475569; }
    </style>
</head>
<body>
    <p>OficialData · Acompanhamento</p>
    <h1>Comprovantes de certidões</h1>
    <p>Documentos consultados, na ordem abaixo.</p>
    <table>
        <thead><tr><th>Ordem</th><th>Empresa ou pessoa</th><th>Certidão</th><th>Resultado</th></tr></thead>
        <tbody>
        @foreach ($documentos as $doc)
            <tr><td>{{ $loop->iteration }}</td><td>{{ $doc['alvo'] }}</td><td>{{ $doc['fonte'] }}</td><td>{{ $doc['status'] }}</td></tr>
        @endforeach
        </tbody>
    </table>
    <p class="nota">Este pacote reúne cópias dos comprovantes arquivados. Os arquivos originais permanecem em Meus Arquivos para conferência de autenticidade e assinatura. O resultado vale para a data da consulta e o alcance de cada fonte.</p>
</body>
</html>
