<div style="position: fixed; top: -72px; left: 0; width: 100%; border-bottom: 2px solid #14294a; padding-bottom: 12px;">
    <table style="table-layout: fixed;">
        <tr>
            <td style="width: 65%; vertical-align: middle;">
                <img src="{{ \App\Support\PdfReport::simboloDataUri() }}" alt="" width="25" height="25" style="background-color: #14294a; border-radius: 5px; vertical-align: middle; padding: 3px;">
                <span style="font-family: DejaVu Sans Mono, monospace; font-size: 17px; font-weight: bold; color: #14294a; vertical-align: middle;">{{ \App\Support\Marca::nome() }}</span>
            </td>
            <td style="text-align: right; color: #64748b; font-size: 9px; vertical-align: middle;">
                <div>RELATÓRIO DE CONSULTA</div>
                <div class="mono">Lote #{{ $lote->id }}</div>
            </td>
        </tr>
    </table>
</div>
