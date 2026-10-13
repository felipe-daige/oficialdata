{{-- Lockup do cabeçalho corrido: símbolo na caixa navy, nome e título do documento — a MESMA peça
     em `reports.layout` e `reports.relatorio.layout`. Texto solto ao lado de `<img>` alinha pela
     linha de base no dompdf e o nome caía abaixo do centro do símbolo; por isso símbolo e texto
     moram em células próprias. O símbolo tem dimensões e margens explícitas para neutralizar
     `.hd img`; o `padding-bottom` do texto compensa a descendente da Inter. Sem
     `line-height` fixo: no dompdf ele quebra o título para a linha de baixo. --}}
<table style="border-collapse:collapse; width:auto;">
    <tr>
        <td style="border:none; padding:0; width:22px; vertical-align:middle;">
            <div style="position:relative; width:22px; height:22px; background-color:#061122; border-radius:5px;">
                <img src="{{ \App\Support\PdfReport::simboloDataUri() }}" alt="" width="17" height="17" style="position:absolute; left:2.5px; top:2.5px; width:17px; height:17px; margin:0; vertical-align:top;">
            </div>
        </td>
        <td style="border:none; padding:0 0 4px 7px; vertical-align:middle; white-space:nowrap;"><span style="font-family:'InterXB', sans-serif; font-size:10.5pt; color:#0f1a29;">{{ \App\Support\Marca::nome() }}</span><span style="font-size:8.5pt; color:#7a8597;">&nbsp;&nbsp;&nbsp;{{ \Illuminate\Support\Str::limit($titulo, 48) }}</span></td>
    </tr>
</table>
