{{-- Rodapé de UMA linha com o contato: o guia é repassado, e cada folha diz com quem falar.
     O "N / total" continua desenhado pelo script do `reports.partials._footer`. --}}
<div class="pdf-rodape" style="border-top:0.6pt solid #e2e6ec; padding-top:4px;">
    <table style="width:100%; border-collapse:collapse; color:#6b7585; font-size:9pt;">
        <tr>
            <td style="border:none; vertical-align:middle;">
                <span style="font-family:'InterSemi', sans-serif; color:#0f1a29;">{{ \App\Support\Marca::nome() }}</span>
                &nbsp;&nbsp;{{ $email }}&nbsp;&nbsp;{{ $base }}/guia
            </td>
            <td style="border:none; width:60px;"></td>
        </tr>
    </table>
</div>
