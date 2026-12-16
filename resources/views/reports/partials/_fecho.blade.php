{{-- Fecho de autenticidade: QR + endereço de conferência, UMA vez, ao fim do conteúdo. Morava no
     rodapé de cada página (1/5 da folha); saiu de lá no padrão parecer de 2026-10-07. Espelha o
     fecho do R1 (`reports/relatorio/essencial`). Incluído pelo `reports.layout` quando a view
     declara `rodape_hash`.

     Quiet zone de 4 módulos é exigência da norma do QR, e o lado precisa de área física: com
     menos de 1px por módulo nenhum celular lê. --}}
<table class="pdf-autenticidade" style="width:100%; margin-top:18px; page-break-inside:avoid; @if(($marcaPdf ?? null)?->ficha) background-color:{{ $marcaPdf->caixa }};@else background-color:#061122; background-image:url('{{ \App\Support\Reports\ParecerPdf::gradeDataUri() }}'); background-repeat:repeat;@endif">
    <tr>
        <td style="width:92px; padding:14px 0 14px 14px; vertical-align:middle;">
            <img src="{{ \App\Support\QrCode::pngDataUri($conferenciaUrl, 4, 4, ($marcaPdf ?? null)?->ficha ? \App\Support\Ficha\MarcaFicha::TINTA : null) }}" alt="" width="78" height="78" style="background-color:#ffffff;">
        </td>
        <td style="padding:14px; vertical-align:middle; color:#ffffff;">
            <div style="font-family:'InterSemi', sans-serif; font-size:9pt; letter-spacing:1.4pt; color:#f8d85a;">AUTENTICIDADE</div>
            <div style="font-family:'InterXB', sans-serif; font-size:12pt; margin:2px 0;">Confira este documento</div>
            <div style="font-size:9pt; color:#c9d6e6;">Aponte a câmera para o código ou acesse o endereço abaixo.</div>
            <div style="font-family:'DejaVu Sans Mono', monospace; font-size:9pt; color:#ffffff; margin-top:4px;">{{ preg_replace('#^https?://#', '', $conferenciaUrl) }}</div>
        </td>
    </tr>
</table>
