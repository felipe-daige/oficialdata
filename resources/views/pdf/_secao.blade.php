<div class="secao">
    <table>
        <tr>
            <td style="width: 32px">
                <div class="icone-secao"><img src="{{ \App\Support\Reports\IconePdf::uri($icone, '#7e8b9d', '1.8') }}" width="16" height="16" style="margin-top: 4px" alt=""></div>
            </td>
            <td style="width: 650px">{{ $titulo }}@if (filled($notaSecao ?? null))<span class="apoio" style="font-weight: 400; margin-left: 8px">{{ $notaSecao }}</span>@endif</td>
        </tr>
    </table>
</div>
