@php
    use App\Support\Reports\IconePdf;

    // O cabeçalho das colunas sai em dois lugares: na página 1, depois do título da seção, e no alto das seguintes.
    $antes = array_intersect_key($colunas, array_flip(['hora', 'quem']));
    $depois = array_intersect_key($colunas, array_flip(['valor', 'origem']));
    $celula = static fn (string $tag, string $coluna, string $texto = '', string $classe = '') => '<'.$tag.' style="width: '
        .round($larguras[$coluna] * 100 / 682, 3).'%"'.($classe !== '' ? ' class="'.$classe.'"' : '').'>'.e($texto).'</'.$tag.'>';
    $cabecalhoColunas = '<tr class="colunas">';
    $regua = '';
    foreach ([...array_keys($antes), 'icone', 'acao', ...array_keys($depois)] as $coluna) {
        $rotuloColuna = $coluna === 'acao' ? ($colunas['acao'] ?? 'O Que Aconteceu') : ($colunas[$coluna] ?? '');
        $cabecalhoColunas .= $celula('th', $coluna, $rotuloColuna, ['valor' => 'direita', 'icone' => 'ic'][$coluna] ?? '');
        $regua .= $celula('td', $coluna);
    }
    $cabecalhoColunas .= '</tr>';
    $icone = static fn (string $nome, bool $alerta = false) => IconePdf::uri($nome, $alerta ? '#8a5a00' : '#7e8b9d', '1.8');
@endphp
<div class="repetido">
    @include('pdf._topo', ['paginaAtual' => 2])
    @if ($grupos)
        <table class="lista" data-cabecalho-lista>{!! $cabecalhoColunas !!}</table>
    @endif
</div>
@if ($primeiro)
<div class="primeiro-topo">@include('pdf._topo', ['paginaAtual' => 1])</div>

<table class="quadro">
    <tr>
        @foreach ($recorte as $rotuloRecorte => $valorRecorte)
            <td>@include('pdf._ficha', ['rotulo' => $rotuloRecorte, 'valor' => $valorRecorte, 'mono' => in_array($rotuloRecorte, $identificadores, true)])</td>
        @endforeach
    </tr>
</table>

<div class="resumo inteiro">
    <table>
        <tr>
            <td style="{{ $porTipo ? 'width: 216px; padding-right: 24px' : '' }}">
                <div class="apoio">{{ $rotuloTotal }}</div>
                <div class="total">{{ $totalImpresso }}</div>
                @if (filled($complemento))
                    <div class="complemento">{{ $complemento }}</div>
                @endif
            </td>
            @if ($porTipo)
                <td class="tipos">
                    <div class="apoio" style="margin-bottom: 4px">Por Tipo</div>
                    <table>
                        @foreach ($porTipo as $tipoResumo)
                            <tr>
                                <td style="width: 22px"><img src="{{ $icone($tipoResumo['icone']) }}" width="14" height="14" style="margin-top: 2px" alt=""></td>
                                <td style="width: 140px">{{ $tipoResumo['rotulo'] }}</td>
                                <td style="padding-top: 8px"><div class="barra"><div style="width: {{ max(2, (int) round(140 * $tipoResumo['n'] / $maiorTipo)) }}px"></div></div></td>
                                <td class="quantia">{{ number_format($tipoResumo['n'], 0, ',', '.') }}</td>
                            </tr>
                        @endforeach
                    </table>
                </td>
            @endif
        </tr>
    </table>
</div>

@foreach ($avisos as $aviso)
    @include('pdf._ressalva', $aviso)
@endforeach

@if ($atencao)
    @include('pdf._secao', ['titulo' => 'Pedem Atenção', 'icone' => 'alerta', 'notaSecao' => $atencao['nota']])
    <table class="lista">
        @php($quando = isset($colunas['hora']) ? 136 : 96)
        <tr class="colunas">
            <th style="width: {{ round($quando * 100 / 682, 3) }}%">{{ isset($colunas['hora']) ? 'Data e Hora' : 'Data' }}</th>
            @isset($colunas['quem'])
                {!! $celula('th', 'quem', $colunas['quem']) !!}
            @endisset
            {!! $celula('th', 'icone', '', 'ic') !!}
            <th style="width: {{ round(($larguras['acao'] + ($larguras['hora'] ?? 0) + ($larguras['valor'] ?? 0) - $quando) * 100 / 682, 3) }}%">{{ $colunas['acao'] ?? 'O Que Aconteceu' }}</th>
            @isset($colunas['origem'])
                {!! $celula('th', 'origem', $colunas['origem']) !!}
            @endisset
        </tr>
        @foreach ($atencao['linhas'] as $linhaAtencao)
            <tr>
                <td class="hora">{{ $linhaAtencao['quando'] }}</td>
                @isset($colunas['quem'])
                    <td>{{ $linhaAtencao['quem'] ?? '' }}</td>
                @endisset
                <td class="ic"><img src="{{ $icone($linhaAtencao['icone'] ?? 'alerta') }}" width="14" height="14" alt=""></td>
                <td>
                    <div class="acao">{{ $linhaAtencao['acao'] }}</div>
                    @if (filled($linhaAtencao['descricao'] ?? null))
                        <div class="descricao">{!! $linhaAtencao['descricao'] !!}</div>
                    @endif
                </td>
                @isset($colunas['origem'])
                    <td class="origem">{{ ($linhaAtencao['origem'] ?? '') ?: '-' }}</td>
                @endisset
            </tr>
        @endforeach
    </table>
@endif

@include('pdf._secao', ['titulo' => 'Registros', 'icone' => 'lista', 'notaSecao' => 'Do Mais Recente ao Mais Antigo'])
@if ($grupos)
    <table class="lista colunas">{!! $cabecalhoColunas !!}</table>
@else
    <div class="vazio">{{ $vazio }}</div>
@endif
@endif
@if ($grupos)
    @php($largura = count($antes) + 2 + count($depois))
    @foreach ($grupos as $grupo)
        {{-- Tabela de largura fixa: as colunas saem da primeira linha (a régua, sem altura), não da medida de cada célula. --}}
        <table class="lista" data-lista>
            <thead>
                <tr class="regua">{!! $regua !!}</tr>
                <tr class="faixa"><th colspan="{{ $largura }}" data-continua="{{ $grupo['chave'] }}"><span class="conta">{{ $grupo['n'] }}</span>{{ $grupo['rotulo'] }}</th></tr>
            </thead>
            <tbody>
                @foreach ($grupo['linhas'] as $linha)
<tr class="{{ $linha['classe'] }}">@foreach ($linha['antes'] as [$classeCelula, $textoCelula])<td class="{{ $classeCelula }}">{{ $textoCelula }}</td>@endforeach<td class="ic">@if ($linha['icone'] !== '')<img src="{{ $icone($linha['icone'], $linha['alerta']) }}" width="14" height="14" alt="">@endif</td><td><div class="acao">{{ $linha['acao'] }}</div>@if ($linha['descricao'] !== '')<div class="descricao">{!! $linha['descricao'] !!}</div>@endif</td>@foreach ($linha['depois'] as [$classeCelula, $textoCelula])<td class="{{ $classeCelula }}">{{ $textoCelula }}</td>@endforeach</tr>
                    @foreach ($linha['detalhes'] as $extra)
<tr class="detalhe{{ $loop->last ? '' : ' meio' }}"><td colspan="{{ count($antes) + 1 }}"></td><td colspan="{{ $largura - count($antes) - 1 }}" class="descricao">{!! $extra !!}</td></tr>
                    @endforeach
                @endforeach
            </tbody>
        </table>
    @endforeach
@endif

@if ($ultimo)
@if ($fim)
    <div class="final">@include('pdf._ressalva', ['rotuloRessalva' => 'Fim do Recorte.', 'texto' => $fim])</div>
@endif
@if (filled($nota))
    <div class="final apoio nota">{{ $nota }}</div>
@endif

@foreach ($secoes as $secao)
    @include('pdf._secao', ['titulo' => $secao['titulo'], 'icone' => $secao['icone'] ?? 'lista', 'notaSecao' => $secao['nota'] ?? null])
    @foreach ($secao['itens'] as $itemSecao)
        <div class="item-secao inteiro"><strong>{{ $itemSecao['rotulo'] }}</strong>@if (filled($itemSecao['texto'] ?? null))<span class="apoio" style="margin-left: 8px">{{ $itemSecao['texto'] }}</span>@endif</div>
    @endforeach
@endforeach

@include('pdf._procedencia', $prova)
@endif
