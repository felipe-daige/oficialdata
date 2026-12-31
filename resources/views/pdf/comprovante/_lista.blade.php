@php
    $tituloLista = $longo ? 'Lista Completa' : match ($tipo) {
        'processo' => 'Processos por Tribunal',
        'imovel' => 'Imóveis por Cartório',
        'protesto' => 'Protestos por Cartório',
        'veiculo' => 'Veículos',
        'sociedade' => 'Participações Societárias',
        'divida' => 'Inscrições em Dívida Ativa',
        default => $total === 1 ? 'Detalhe' : 'Lista Completa',
    };
@endphp
@include('pdf._secao', ['titulo' => $tituloLista, 'icone' => 'lista'])
@foreach ($grupos as $grupo => $itens)
    <div class="{{ count($itens) <= 2 ? 'inteiro' : '' }}">
    <table class="lista">
        <thead>
        @if ($grupo !== '')
            <tr><th class="grupo" colspan="{{ 1 + count($lista['colunas']) }}">{{ $grupo }}</th></tr>
        @endif
        <tr>
            <th style="width: 28px">Nº</th>
            @foreach ($lista['colunas'] as $coluna)
                <th style="width: {{ $coluna['largura'] - 16 }}px; text-align: {{ ['dinheiro' => 'right', 'papel' => 'center', 'selo' => 'center'][$coluna['tipo']] ?? 'left' }}">{{ $coluna['rotulo'] }}</th>
            @endforeach
        </tr>
        </thead>
        <tbody>
        @foreach ($itens as $item)
            @php($detalhada = $item['extra'] || $item['aviso'])
            <tr>
                @if ($detalhada)
                    <td class="linha-detalhada" colspan="{{ 1 + count($lista['colunas']) }}">
                    <table class="campos"><tr>
                @endif
                <td class="ordem" style="width: 28px">{{ $item['n'] }}</td>
                @foreach ($lista['colunas'] as $campo => $coluna)
                    @php($valor = $item['celulas'][$campo])
                    <td style="width: {{ $coluna['largura'] - 16 }}px{{ in_array($coluna['tipo'], ['papel', 'selo'], true) ? '; text-align: center' : '' }}" class="{{ $coluna['tipo'] === 'selo' ? '' : $coluna['tipo'] }}">
                        @if ($valor !== '' && $coluna['tipo'] === 'papel')
                            @include('pdf._pilula', ['texto' => $valor])
                        @elseif ($valor !== '' && $coluna['tipo'] === 'selo')
                            @include('pdf._selo', ['estado' => $valor, 'tom' => match (\Illuminate\Support\Str::slug($valor)) {
                                'ajuizada', 'penhora', 'indisponivel', 'bloqueado', 'renajud' => 'restricao',
                                'em-cobranca', 'alienacao-fiduciaria' => 'alerta',
                                'ativo', 'ativa', 'em-andamento' => 'info',
                                'sem-restricao', 'regular' => 'ok',
                                default => 'neutro',
                            }])
                        @else
                            {{ $valor }}
                        @endif
                    </td>
                @endforeach
                @if ($detalhada)
                    </tr></table>
                    @foreach ($item['extra'] as $rotulo => $texto)
                        <div class="extensao"><span class="apoio" style="margin-right: 8px">{{ $rotulo }}</span>{{ $texto }}</div>
                    @endforeach
                    @if ($item['aviso'])
                        @include('pdf._ressalva', ['texto' => $item['aviso']])
                    @endif
                    </td>
                @endif
            </tr>
        @endforeach
        </tbody>
    </table>
    </div>
@endforeach
@foreach ($grupos as $itens)
    @foreach ($itens as $item)
        @if ($item['partes'])
            <table class="lista">
                <thead>
                    <tr><th class="grupo" colspan="2">Partes do Processo Nº {{ $item['n'] }} &nbsp; <span class="mono">{{ $item['celulas']['processo'] ?? '' }}</span></th></tr>
                    <tr><th style="width: 148px">Polo</th><th>Nome e Documento</th></tr>
                </thead>
                <tbody>
                    @foreach ($item['partes'] as $polo => $nomes)
                        @foreach ($nomes as $nome)
                            <tr><td>{{ $polo }}</td><td>{{ $nome }}</td></tr>
                        @endforeach
                    @endforeach
                </tbody>
            </table>
        @endif
    @endforeach
@endforeach
