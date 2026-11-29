{{-- Cabeçalho do padrão sem a hora de geração (material comercial). Parâmetro: $tituloGuia. --}}
<div style="position:fixed; top:-90px; left:0; width:100%;">
    <table style="width:100%; border-collapse:collapse; table-layout:fixed;">
        <tr>
            <td style="vertical-align:middle; border:none; padding:0 0 7px 0;">
                @include('reports.partials._marca-cabecalho', ['titulo' => $tituloGuia])
            </td>
        </tr>
    </table>
    <div style="height:0.6pt; background-color:#e2e6ec;"></div>
</div>
