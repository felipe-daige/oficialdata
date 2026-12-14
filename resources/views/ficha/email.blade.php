@php use App\Support\Ficha\MarcaFicha; use App\Support\Marca; @endphp
<!DOCTYPE html>
<html lang="pt-BR">
<body style="margin:0;background:#EAF3EC;font-family:Manrope,Arial,sans-serif;color:#10422E;">
    <table role="presentation" width="100%" cellpadding="0" cellspacing="0"><tr><td align="center" style="padding:32px 16px;">
        <table role="presentation" width="560" cellpadding="0" cellspacing="0" style="max-width:560px;width:100%;background:#FFFFFF;border:1px solid #DADFDB;border-top:6px solid #10422E;">
            <tr><td style="padding:28px;">
                <p style="margin:0 0 20px;font-weight:700;font-size:17px;">{{ MarcaFicha::NOME }}</p>
                <h1 style="margin:0 0 12px;font-size:24px;line-height:1.2;">{{ $titulo }}</h1>
                <p style="margin:0 0 24px;font-size:16px;line-height:1.6;color:#5E6963;">{{ $texto }}</p>
                @if (! empty($linhas))
                    <table width="100%" cellpadding="0" cellspacing="0" style="margin:0 0 24px;color:#10422E;font-size:16px;">
                        @foreach ($linhas as $rotulo => $valor)
                            <tr>
                                <th scope="row" align="left" style="padding:8px 12px 8px 0;border-bottom:1px solid #DADFDB;">{{ $rotulo }}</th>
                                <td align="right" style="padding:8px 0;border-bottom:1px solid #DADFDB;">{{ $valor }}</td>
                            </tr>
                        @endforeach
                    </table>
                @endif
                <a href="{{ $url }}" style="display:inline-block;padding:13px 22px;background:#10422E;color:#FFFFFF;text-decoration:none;font-weight:600;">{{ $botao }}</a>
                <p style="margin:24px 0 0;font-size:14px;color:#5E6963;word-break:break-all;">{{ $url }}</p>
            </td></tr>
            <tr><td style="padding:16px 28px;border-top:1px solid #DADFDB;font-size:14px;color:#5E6963;">{{ MarcaFicha::ASSINATURA }}. CNPJ {{ Marca::cnpj() }}.</td></tr>
        </table>
    </td></tr></table>
</body>
</html>
