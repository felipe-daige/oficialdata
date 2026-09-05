{{-- Lockup da marca no PDF = a MESMA peça da web (`resources/views/components/brand-lockup.blade.php`
     + `.brand-lockup*` em `resources/css/app.css`), redesenhada nos limites do dompdf:

     caixa navy #14294a arredondada · símbolo BRANCO transparente dentro · nome em mono escuro.

     Antes daqui o PDF usava `oficialdata-icon-512.png` (o tile navy fechado) colado num wordmark
     DejaVu Sans #1e4679 — duas divergências do canônico: a web nunca mostra o tile (ela põe o
     símbolo branco dentro de uma caixa arredondada) e o nome dela é MONO #0b1728, não sans #1e4679.
     O #1e4679 sobrevive só como cor do selo "Relatório Executivo" e da régua dupla. --}}
<div style="position:fixed; top:-90px; left:0; width:100%;">
    <table style="width:100%; border-collapse:collapse;">
        <tr>
            <td style="width:146px; vertical-align:middle; border:none; white-space:nowrap;">
                <table style="border-collapse:collapse;">
                    <tr>
                        {{-- A caixa: mesmo navy e mesmo raio proporcional do `.brand-lockup__mark`.
                             O símbolo é 512×512 com margem transparente embutida, então basta
                             largura e altura iguais — sem `object-fit`, que o dompdf ignora. --}}
                        <td style="border:none; padding:0; width:28px; height:28px; background-color:#14294a; border-radius:7px; text-align:center; vertical-align:middle;">
                            <img src="{{ \App\Support\PdfReport::simboloDataUri() }}" alt="" width="23" height="23" style="vertical-align:middle;">
                        </td>
                        <td style="border:none; padding:0 0 0 8px; vertical-align:middle;">
                            {{-- Nome: DejaVu Sans Mono é a família mono nativa do dompdf e o par mais
                                 próximo do `--font-mono` da web. Tracking negativo como no lockup. --}}
                            {{-- Sem tagline, como o lockup do app (`layouts/app.blade.php` passa só
                                 `size`). A única tagline do produto é a do rodapé da landing, e é
                                 outra frase — escrever uma terceira aqui inventaria copy de marca. --}}
                            <div style="font-family:'DejaVu Sans Mono', monospace; font-size:14px; font-weight:bold; color:#0b1728; letter-spacing:-0.5px; line-height:1.1;">{{ \App\Support\Marca::nome() }}</div>
                        </td>
                    </tr>
                </table>
            </td>
            <td style="vertical-align:middle; border:none;">
                <span style="font-size:13px; font-weight:bold; color:#1f2937; text-transform:uppercase; letter-spacing:.04em;">@yield('titulo', 'Relatório')</span>
            </td>
            <td style="vertical-align:middle; text-align:right; border:none; color:#6b7280; font-size:7px; line-height:1.15;">
                @if(!empty($pdfExecutivo))
                    <div style="display:inline-block; background:#1e4679; color:#fff; padding:1px 7px; border-radius:3px; font-size:7px; font-weight:bold; text-transform:uppercase; letter-spacing:.1em; margin-bottom:2px;">Relatório Executivo</div>
                @endif
                @yield('meta')
                <div>gerado em {{ \App\Support\HoraBr::agora() }}</div>
            </td>
        </tr>
    </table>
    {{-- Régua: dupla e mais grossa quando o catálogo habilita o PDF executivo. --}}
    <div style="height:{{ !empty($pdfExecutivo) ? '2.5px' : '1.5px' }}; background:#1f2937; margin-top:5px;"></div>
    @if(!empty($pdfExecutivo))
        <div style="height:1px; background:#1e4679; margin-top:1.5px;"></div>
    @endif
</div>
