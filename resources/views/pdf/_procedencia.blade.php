@php
    use App\Support\Documento\Conferencia;
    use App\Support\HoraBr;
    use App\Support\Pdf\QrPontos;

    if (! preg_match('/\A[0-9a-f]{64}\z/i', $sha256)) {
        throw new InvalidArgumentException('A impressão digital deve ter 64 dígitos hexadecimais.');
    }
    $url = Conferencia::url($tipo ?? 'doc', $hashDocumento ?? substr($sha256, 0, 12), $emitidoEm);
    // O código assinado é maior que a coluna. O destino e o QR levam a URL inteira.
    $link = parse_url($url, PHP_URL_HOST);
@endphp
<div class="procedencia inteiro">
    <table>
        <tr>
            <td style="width: 375px; padding-right: 24px">
                <div class="apoio" style="font-weight: 600">
                    <img src="{{ \App\Support\Reports\IconePdf::uri('documento', '#7e8b9d', '1.8') }}" alt="" width="16" height="16" style="vertical-align: middle; margin-right: 8px">Procedência
                </div>
                <div class="linha">
                    <table>
                        <tr>
                            <td style="width: 50%; padding-right: 8px">
                                @include('pdf._ficha', ['rotulo' => 'Consultado em', 'valor' => HoraBr::de($consultadoEm, 'd/m/Y \à\s H:i')])
                            </td>
                            <td style="width: 50%; padding-left: 8px">
                                @include('pdf._ficha', ['rotulo' => 'Resposta da Fonte', 'valor' => $resposta])
                            </td>
                        </tr>
                    </table>
                </div>
                @if (filled($endereco ?? null))
                    <div class="linha endereco">
                        @include('pdf._ficha', ['rotulo' => 'Endereço Consultado', 'valor' => $endereco, 'mono' => true])
                    </div>
                @endif
                @if (filled($solicitante ?? null))
                    <div class="linha">
                        @include('pdf._ficha', ['rotulo' => 'Solicitado por', 'valor' => $solicitante])
                    </div>
                @endif
                <div class="linha apoio">Impressão Digital da Resposta (SHA-256)</div>
                @foreach (str_split($sha256, 32) as $metade)
                    <div class="sha mono">{{ $metade }}</div>
                @endforeach
            </td>
            <td class="conferencia">
                <div><img width="120" height="120" src="data:image/svg+xml;base64,{{ base64_encode(QrPontos::svg($url)) }}" alt="Código QR para conferir este documento"></div>
                <div style="margin: 8px 0; font-weight: 700">Confira este Documento</div>
                <a href="{{ $url }}" class="mono">{{ $link }}</a>
            </td>
        </tr>
    </table>
</div>
