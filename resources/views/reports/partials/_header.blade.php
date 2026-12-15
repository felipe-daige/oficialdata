{{-- Cabeçalho corrido dos PDFs (padrão parecer, 2026-10-07 — o mesmo do R1,
     `reports/relatorio/essencial`): caixa navy da marca com o símbolo branco, nome em Inter
     ExtraBold, título do documento ao lado e hairline clara embaixo. Substituiu o lockup em
     DejaVu Mono com régua escura dupla.

     A caixa é o `.brand-lockup__mark` da web redesenhado nos limites do dompdf: o símbolo é
     512×512 com margem transparente embutida, então basta largura e altura iguais — sem
     `object-fit`, que o dompdf ignora. --}}
<div style="position:fixed; top:{{ 6 - ($margemSuperior ?? 96) }}px; left:0; width:100%;">
    <table style="width:100%; border-collapse:collapse; table-layout:fixed;">
        <tr>
            <td style="width:62%; vertical-align:middle; border:none; padding:0 12px 7px 0;">
                @include('reports.partials._marca-cabecalho', ['titulo' => trim($__env->yieldContent('titulo', 'Relatório'))])
            </td>
            <td style="width:38%; vertical-align:middle; text-align:right; border:none; color:#526175; font-size:9pt; line-height:1.3; padding:0 0 7px; word-wrap:break-word;">
                @if(!empty($pdfExecutivo))
                    <div style="display:inline-block; background-color:#061122; color:#f8d85a; padding:1px 7px; border-radius:3px; font-family:'InterSemi', sans-serif; font-size:9pt; margin-bottom:2px;">Relatório Executivo</div>
                @endif
                @if(($marcaPdf ?? null)?->cliente)<div><span style="font-size:8pt;">Conferido pela</span> <img src="{{ $marcaPdf->simbolo }}" alt="{{ $marcaPdf->nome }}" width="66" height="16" style="width:66px; height:16px; vertical-align:middle;"></div>@endif
                @yield('meta')
                <div>gerado em {{ \App\Support\HoraBr::agora() }}</div>
            </td>
        </tr>
    </table>
    <div style="height:0.6pt; background-color:#e2e6ec;"></div>
</div>
