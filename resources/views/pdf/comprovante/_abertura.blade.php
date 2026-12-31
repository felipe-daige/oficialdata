@php
    use App\Support\Reports\IconePdf;
    [$cor, $fundo, $borda, $icone] = match ($resultado->tom) {
        'restricao' => ['#a8251b', '#fce7e4', '#f1bfb8', 'alerta'],
        'ok' => ['#12663f', '#e3f4ea', '#b3dcc4', 'certo'],
        'alerta' => ['#8a5a00', '#fff3d6', '#efd08f', 'triangulo'],
        'info' => ['#1a4fd0', '#e8effd', '#c4d3f6', $resultado->estado === 'Em Andamento' ? 'relogio' : 'lupa-lista'],
        'neutro' => ['#45536a', '#edf1f6', '#dce2ea', $resultado->estado === 'Fora do Ar' ? 'x' : 'lupa'],
    };
@endphp
<table class="identificacao">
    <tr>
        <td style="width: 333px">
            <div class="quadro">
                <div class="apoio">
                    <img class="rotulo-icone" src="{{ IconePdf::uri($alvo['icone'], '#7e8b9d', '1.8') }}" width="16" height="16" alt="">Consultado
                </div>
                <div class="nome">{{ $alvo['nome'] }}</div>
                @if ($alvo['identificador'] !== '')
                    <div class="id mono junto">{{ $alvo['identificador'] }}</div>
                @endif
            </div>
        </td>
        <td style="width: 16px"></td>
        <td style="width: 333px">
            <div class="quadro">
                <table>
                    <tr>
                        <td class="apoio" style="vertical-align: middle"><img class="rotulo-icone" src="{{ IconePdf::uri('predio', '#7e8b9d', '1.8') }}" width="16" height="16" alt="">Fonte</td>
                        <td style="text-align: right">@include('pdf._selo', ['estado' => $fonte['selo']])</td>
                    </tr>
                </table>
                <table class="origem">
                    <tr>
                        @if ($fonte['logo'])
                            <td style="width: 44px"><img src="{{ $fonte['logo'] }}" alt="" style="height: 32px; max-width: 36px"></td>
                        @endif
                        <td>
                            <div class="nome-fonte">{{ $fonte['nome'] }}</div>
                            <div class="instituicao apoio">{{ $fonte['orgao'] }}</div>
                        </td>
                    </tr>
                </table>
            </div>
        </td>
    </tr>
</table>
@if (filled($alvo['termo'] ?? null))
    <div class="linha-lista mono junto" style="font-size: 12px">{{ $alvo['termo'] }}</div>
@endif
<div class="resultado quadro inteiro" style="border-color: {{ $borda }}; background-color: {{ $fundo }}">
    <table>
        <tr>
            <td style="width: 64px">
                <div class="circulo" style="border-color: {{ $borda }}">
                    <img src="{{ IconePdf::uri($icone, $cor, '1.8') }}" width="24" height="24" alt="" style="margin-top: 11px">
                </div>
            </td>
            <td style="padding-right: 16px">
                <div class="apoio" style="color: {{ $cor }}; font-weight: 600">Resultado @if (($rotulo = \App\Support\Pdf\FrasesResultado::rotulo($resultado->estado)) !== $resultado->fato) / {{ $rotulo }} @endif</div>
                <div class="fato" style="color: {{ $cor }}">{{ \App\Support\Reports\TextoPdf::junto($resultado->fato) }}</div>
                <div>{{ $resultado->frase }}</div>
            </td>
            @if ($resultado->linhas)
                <td class="metrica" style="border-color: {{ $borda }}">
                    <table>
                        @foreach ($resultado->linhas as $item)
                            <tr>
                                <td style="width: 24px"><img width="16" height="16" src="{{ IconePdf::uri($item['icone'], '#7e8b9d', '1.8') }}" alt=""></td>
                                <td>{{ $item['rotulo'] }}</td>
                                <td class="quantia mono">{{ $item['valor'] }}</td>
                            </tr>
                        @endforeach
                    </table>
                </td>
            @endif
        </tr>
    </table>
</div>
@if ($comercial)
    <div class="aviso-comercial">{{ \App\Support\Pdf\OrigemComprovante::AVISO }}</div>
@endif
@foreach ($avisos as $aviso)
    @include('pdf._ressalva', is_array($aviso) ? $aviso : ['texto' => $aviso])
@endforeach
@if (filled($alvo['achado'] ?? null))
    <div class="subtitulo">Vínculo Informado pela Fonte</div>
    <div>{{ $alvo['achado'] }}</div>
@endif
