@php use App\Support\Ficha\MarcaFicha; use App\Support\Marca; @endphp
<!DOCTYPE html>
<html lang="pt-BR">
<body style="margin:0;background:#F3F6FA;font-family:Inter,Arial,sans-serif;color:#1B2A41;">
    <table role="presentation" width="100%" cellpadding="0" cellspacing="0"><tr><td align="center" style="padding:32px 16px;">
        <table role="presentation" width="560" cellpadding="0" cellspacing="0" style="max-width:560px;width:100%;background:#FFFFFF;border:1px solid #D5DFEA;border-top:6px solid #1B2A41;">
            <tr><td style="padding:28px;">
                <p style="margin:0 0 20px;font-weight:700;font-size:17px;">{{ MarcaFicha::NOME }}</p>
                <h1 style="margin:0 0 12px;font-size:24px;line-height:1.2;">{{ $titulo }}</h1>
                <p style="margin:0 0 24px;font-size:16px;line-height:1.6;color:#44546B;">{{ $texto }}</p>
                <a href="{{ $url }}" style="display:inline-block;padding:13px 22px;background:#1B2A41;color:#FFFFFF;text-decoration:none;font-weight:600;">{{ $botao }}</a>
                <p style="margin:24px 0 0;font-size:14px;color:#44546B;word-break:break-all;">{{ $url }}</p>
            </td></tr>
            <tr><td style="padding:16px 28px;border-top:1px solid #D5DFEA;font-size:14px;color:#44546B;">{{ MarcaFicha::ASSINATURA }}. CNPJ {{ Marca::cnpj() }}.</td></tr>
        </table>
    </td></tr></table>
</body>
</html>
