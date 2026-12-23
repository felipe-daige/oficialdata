@php
    use App\Support\Documento\Conferencia;
    use App\Support\HoraBr;
    use App\Support\Pdf\QrPontos;

    if (! preg_match('/\A[0-9a-f]{64}\z/i', $sha256)) {
        throw new InvalidArgumentException('A impressão digital deve ter 64 dígitos hexadecimais.');
    }
    $url = Conferencia::url($tipo ?? 'doc', $hashDocumento ?? substr($sha256, 0, 12), $emitidoEm);
    // A exportação passa os próprios campos. Os demais tipos dizem quando e o que a fonte respondeu.
    $camposProcedencia ??= ['Consultado em' => HoraBr::de($consultadoEm, 'd/m/Y \à\s H:i') ?? 'Não informado', 'Resposta da Fonte' => $resposta];
    $prefixo = substr($url, 0, strrpos($url, '/') + 1);
    [$tipoCodigo, $hash, $data, $assinatura] = explode('-', substr($url, strlen($prefixo)));
@endphp
<div class="procedencia inteiro">
    <table>
        <tr>
            <td style="width: 375px; padding-right: 24px">
                <div class="apoio" style="font-weight: 600">
                    <img src="{{ \App\Support\Reports\IconePdf::uri('documento', '#7e8b9d', '1.8') }}" alt="" width="16" height="16" style="vertical-align: middle; margin-right: 8px">Procedência
                </div>
                @foreach (array_chunk($camposProcedencia, 2, true) as $parProcedencia)
                    <div class="linha">
                        <table>
                            <tr>
                                @foreach ($parProcedencia as $rotuloCampo => $valorCampo)
                                    <td style="width: 50%; padding-{{ $loop->first ? 'right' : 'left' }}: 8px">
                                        @include('pdf._ficha', ['rotulo' => $rotuloCampo, 'valor' => $valorCampo])
                                    </td>
                                @endforeach
                            </tr>
                        </table>
                    </div>
                @endforeach
                @if (filled($endereco ?? null))
                    <div class="linha endereco">
                        @include('pdf._ficha', ['rotulo' => $rotuloEndereco ?? 'Endereço Consultado', 'valor' => $endereco, 'mono' => true])
                    </div>
                @endif
                @if (filled($solicitante ?? null))
                    <div class="linha">
                        @include('pdf._ficha', ['rotulo' => 'Solicitado por', 'valor' => $solicitante])
                    </div>
                @endif
                <div class="linha apoio">{{ $rotuloSha ?? 'Impressão Digital da Resposta'.(($shaNormalizado ?? false) ? ' Normalizada' : '') }} (SHA-256)</div>
                @foreach (str_split($sha256, 32) as $metade)
                    <div class="sha mono">{{ $metade }}</div>
                @endforeach
            </td>
            <td class="conferencia">
                <div><img width="120" height="120" src="data:image/svg+xml;base64,{{ base64_encode(QrPontos::svg($url)) }}" alt="Código QR para conferir este documento"></div>
                <div style="margin: 8px 0; font-weight: 700">Confira este Documento</div>
                @foreach ([$prefixo, "$tipoCodigo-$hash-", "$data-$assinatura"] as $trecho)
                    <div><a href="{{ $url }}" class="mono">{{ $trecho }}</a></div>
                @endforeach
            </td>
        </tr>
    </table>
</div>
