@php
    $grade = [
        ['', 'RR', '', 'AP', '', '', '', '', ''],
        ['AM', 'PA', '', '', 'MA', 'CE', 'RN', '', ''],
        ['AC', 'RO', '', 'TO', 'PI', 'PE', 'PB', '', ''],
        ['', '', 'MT', 'GO', 'BA', 'SE', 'AL', '', ''],
        ['', '', 'MS', 'DF', 'MG', 'ES', '', '', ''],
        ['', '', '', 'PR', 'SP', 'RJ', '', '', ''],
        ['', '', '', 'SC', '', '', '', '', ''],
        ['', '', '', 'RS', '', '', '', '', ''],
    ];
@endphp
<div class="inteiro">
    @include('pdf._secao', ['titulo' => 'Onde Pesquisamos', 'icone' => 'mapa'])
    <table>
        <tr>
            <td style="width: 304px">
                <table class="grade-uf">
                    @foreach ($grade as $fileira)
                        <tr>
                            @foreach ($fileira as $uf)
                                <td>
                                    @if ($uf)
                                        @php
                                            $n = $mapa[$uf] ?? -1;
                                            $fundo = match (true) {
                                                $n < 0 => '#edf1f6', $n === 0 => '#ffffff', $n === 1 => '#9cb4f0',
                                                $n <= 5 => '#6f91e6', $n <= 20 => '#416dda', default => '#1a4fd0',
                                            };
                                        @endphp
                                        <div style="background-color: {{ $fundo }}; color: {{ $n > 5 ? '#ffffff' : '#0e1a2b' }}; border: 1px solid {{ $n === 0 ? '#1a4fd0' : $fundo }}">{{ $uf }}</div>
                                    @endif
                                </td>
                            @endforeach
                        </tr>
                    @endforeach
                </table>
            </td>
            <td>
                <div class="subtitulo">{{ count($mapa) }} Estados</div>
                @foreach (array_chunk($mapa, 3, true) as $linha)
                    <table>
                        <tr>
                            @foreach ($linha as $uf => $n)
                                <td style="padding: 4px 0; width: 33%"><strong>{{ $uf }}</strong> <span class="mono">{{ $n }}</span></td>
                            @endforeach
                        </tr>
                    </table>
                @endforeach
                <div class="apoio" style="margin-top: 12px">Em azul, estados com registros. O contorno indica busca sem registro. Em cinza, estados sem cobertura informada.</div>
            </td>
        </tr>
    </table>
</div>
