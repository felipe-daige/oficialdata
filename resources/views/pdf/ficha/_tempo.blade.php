@php
    use App\Support\Uf;

    $t = $f['tempo'];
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
    $corUf = fn (int $n) => match (true) {
        $n <= 0 => '#ffffff', $n === 1 => '#9cb4f0', $n <= 5 => '#6f91e6', $n <= 20 => '#416dda', default => '#1a4fd0',
    };
    $marcas = ['ativo' => '#7e8b9d', 'alerta' => '#8a5a00', 'grave' => '#a8251b'];
@endphp

@include('pdf._secao', ['titulo' => 'Linha do Tempo', 'icone' => 'historico',
    'notaSecao' => $t ? ($t['barras'] ? 'Quantidade por Ano, de ' : 'De ').$t['inicio'].' a '.$t['fim'] : null])
@if (! $t)
    <div class="apoio">Nenhum fato com data nas fontes consultadas.</div>
@else
    @php
        $anos = range($t['inicio'], $t['fim']);
        $largura = 546 / count($anos);
        $x = fn (int $ano) => (max($t['inicio'], min($t['fim'], $ano)) - $t['inicio']) * $largura;
        $passo = ! $t['barras'] && count($anos) > 8 ? 2 : 1;
    @endphp
    <table class="eixo inteiro">
        <tr>
            <td style="width: 136px"></td>
            @foreach ($anos as $ano)
                <td style="width: {{ $largura }}px">@if (($t['fim'] - $ano) % $passo === 0){{ $t['barras'] && ! $loop->first && ! $loop->last ? substr((string) $ano, 2) : $ano }}@endif</td>
            @endforeach
        </tr>
    </table>
    @foreach ($t['raias'] as $raia)
        @php
            $altura = $raia['tipo'] === 'faixas' ? max(40, 16 + count($raia['itens']) * 30 + ($raia['mais'] ? 16 : 0)) : ($t['barras'] ? 52 : 44);
            $maximoAno = $raia['tipo'] === 'pontos' && $raia['itens'] ? max(array_map('count', $raia['itens'])) : 0;
            $rotulado = false;
        @endphp
        <table class="raia inteiro" style="border-top: {{ $loop->first ? '1px solid #dce2ea' : '0' }}">
            <tr>
                <td class="rotulo">
                    <img src="{{ $icone($raia['icone']) }}" width="14" height="14" class="icone" style="margin-right: 8px" alt="">{{ $raia['titulo'] }}
                    @if ($t['barras'] && $raia['total'])
                        <div class="apoio" style="font-weight: 400; margin: 4px 0 0 22px">{{ number_format($raia['total'], 0, ',', '.') }} {{ $raia['tipo'] === 'faixas' ? 'Registrados' : 'Registros' }}</div>
                    @endif
                </td>
                <td style="width: 546px">
                    <div class="plano" style="height: {{ $altura }}px">
                        @foreach ($anos as $ano)
                            @if (($t['fim'] - $ano) % $passo === 0)
                                <div class="grade" style="left: {{ $x($ano) + $largura / 2 }}px; height: {{ $altura }}px"></div>
                            @endif
                        @endforeach
                        @if ($raia['tipo'] === 'faixas')
                            @forelse ($raia['itens'] as $faixa)
                                @php
                                    $esquerda = $x($faixa['inicio']);
                                    $vigente = $faixa['fim'] >= $t['fim'];
                                @endphp
                                <div class="barra" style="left: {{ $esquerda }}px; top: {{ 12 + $loop->index * 30 }}px; width: {{ max(6, $x($faixa['fim']) + $largura - $esquerda - 4) }}px; {{ $vigente && $loop->first && $raia['titulo'] === 'Endereços' ? 'background-color: #1a4fd0' : '' }}"></div>
                                <div class="legenda" style="left: {{ min($esquerda, 380) }}px; top: {{ 22 + $loop->index * 30 }}px">{{ \Illuminate\Support\Str::limit($faixa['rotulo'], 48, '') }}{{ $vigente && $loop->first && $raia['titulo'] === 'Endereços' ? ', Atual' : '' }}</div>
                            @empty
                                <div class="legenda" style="left: 0; top: 13px">Sem data nas fontes consultadas</div>
                            @endforelse
                            @if ($raia['mais'])
                                <div class="legenda" style="left: 0; top: {{ 14 + count($raia['itens']) * 30 }}px">E Mais {{ $raia['mais'] }}</div>
                            @endif
                        @elseif ($t['barras'])
                            @foreach ($raia['itens'] as $ano => $marcasAno)
                                @php($alturaBarra = max(3, (int) round(count($marcasAno) / max(1, $maximoAno) * 28)))
                                <div class="coluna" style="left: {{ $x($ano) + 4 }}px; width: {{ max(4, $largura - 8) }}px; top: {{ 44 - $alturaBarra }}px; height: {{ $alturaBarra }}px"></div>
                                @if (count($marcasAno) === $maximoAno && ! $rotulado)
                                    @php($rotulado = true)
                                    <div class="legenda" style="left: {{ $x($ano) }}px; width: {{ $largura }}px; text-align: center; top: {{ 28 - $alturaBarra }}px; font-weight: 700; color: #0e1a2b">{{ number_format($maximoAno, 0, ',', '.') }}</div>
                                @endif
                            @endforeach
                        @else
                            @foreach ($raia['itens'] as $ano => $marcasAno)
                                {{-- Até três por ano, o mais grave primeiro. A quantidade inteira fica no comprovante. --}}
                                @php($exibidas = array_slice($marcasAno, 0, 3))
                                @foreach ($exibidas as $marca)
                                    @php($esquerdaPonto = $x($ano) + $largura / 2 - 5 + ($loop->index - (count($exibidas) - 1) / 2) * 12)
                                    <div class="ponto" style="left: {{ $esquerdaPonto }}px; top: 22px; {{ $marca === 'arquivado' ? 'border: 2px solid #7e8b9d; width: 6px; height: 6px; background-color: #ffffff' : 'background-color: '.$marcas[$marca] }}"></div>
                                    @if (! $rotulado && ($marca === 'grave' || ($marca === 'alerta' && $raia['titulo'] === 'Imóveis')))
                                        @php($rotulado = true)
                                        <div class="legenda" style="left: {{ min(476, max(0, $esquerdaPonto - 30)) }}px; width: 70px; text-align: center; top: 4px; font-weight: 700; color: #0e1a2b">{{ $raia['titulo'] === 'Imóveis' ? 'Penhora' : 'Ajuizada' }}</div>
                                    @endif
                                @endforeach
                            @endforeach
                        @endif
                    </div>
                </td>
            </tr>
        </table>
    @endforeach
    @unless ($t['barras'])
        <table class="inteiro" style="margin-top: 8px; width: auto">
            <tr>
                @foreach (['Ativo ou Registrado' => 'background-color: #7e8b9d', 'Arquivado' => 'border: 2px solid #7e8b9d; width: 6px; height: 6px', 'Penhora ou Em Cobrança' => 'background-color: #8a5a00', 'Ajuizada' => 'background-color: #a8251b'] as $legenda => $estiloLegenda)
                    <td style="width: 16px; vertical-align: middle"><div style="width: 10px; height: 10px; border-radius: 5px; {{ $estiloLegenda }}"></div></td>
                    <td class="apoio" style="padding-right: 16px; white-space: nowrap; vertical-align: middle">{{ $legenda }}</td>
                @endforeach
            </tr>
        </table>
    @endunless
    <div class="faixa inteiro" style="margin-top: 16px">
        <table>
            <tr>
                <td style="font-weight: 700; vertical-align: middle">Desde {{ $t['desde'] }}</td>
                @forelse ($t['recentes'] as [$quantidade, $rotuloRecente])
                    <td style="width: 150px; text-align: right; vertical-align: middle; white-space: nowrap"><span style="font-size: 20px; font-weight: 700">{{ number_format($quantidade, 0, ',', '.') }}</span> <span class="apoio" style="font-size: 13px">{{ $rotuloRecente }}</span></td>
                @empty
                    <td class="apoio" style="text-align: right; vertical-align: middle">Nenhuma dívida, processo ou penhora com data recente.</td>
                @endforelse
            </tr>
        </table>
    </div>
@endif

@include('pdf._secao', ['titulo' => 'Onde Aparece', 'icone' => 'mapa', 'notaSecao' => $f['mapas']['resumo']])
<table class="mapas inteiro">
    <tr>
        @foreach ($f['mapas']['lista'] as $mapa)
            <td class="cartao">
                <table>
                    <tr>
                        <td style="font-weight: 700; vertical-align: middle"><img src="{{ $icone($mapa['icone']) }}" width="14" height="14" class="icone" style="margin-right: 8px" alt="">{{ $mapa['titulo'] }}</td>
                        <td style="text-align: right; font-size: 20px; font-weight: 700; vertical-align: middle">{{ number_format(array_sum($mapa['ufs']), 0, ',', '.') }}</td>
                    </tr>
                </table>
                <table class="mini" style="width: 180px; margin: 12px auto 0">
                    @foreach ($grade as $fileira)
                        <tr>
                            @foreach ($fileira as $uf)
                                <td>@if ($uf)<div style="background-color: {{ $corUf($mapa['ufs'][$uf] ?? 0) }}; border-color: {{ ($mapa['ufs'][$uf] ?? 0) > 0 ? $corUf($mapa['ufs'][$uf]) : '#dce2ea' }}"></div>@endif</td>
                            @endforeach
                        </tr>
                    @endforeach
                </table>
                <div style="border-top: 1px solid #dce2ea; margin-top: 12px; padding-top: 8px">
                    @forelse (array_slice($mapa['ufs'], 0, 2, true) as $uf => $quantidadeUf)
                        <table><tr><td style="font-size: 13px">{{ Uf::nome($uf) }}</td><td style="text-align: right; font-size: 13px; font-weight: 600">{{ number_format($quantidadeUf, 0, ',', '.') }}</td></tr></table>
                    @empty
                        <div class="apoio">Nenhum Estado Informado</div>
                    @endforelse
                </div>
            </td>
            @unless ($loop->last)
                <td style="width: 17px"></td>
            @endunless
        @endforeach
    </tr>
</table>
<table class="inteiro" style="margin-top: 8px; width: auto">
    <tr>
        @foreach (['Nenhum' => 0, '1' => 1, '2 a 5' => 2, '6 a 20' => 6, '21 ou Mais' => 21] as $faixaUf => $amostra)
            <td style="width: 18px; vertical-align: middle"><div style="width: 12px; height: 12px; border-radius: 3px; border: 1px solid {{ $amostra ? $corUf($amostra) : '#dce2ea' }}; background-color: {{ $corUf($amostra) }}"></div></td>
            <td class="apoio" style="padding-right: 16px; white-space: nowrap; vertical-align: middle">{{ $faixaUf }}</td>
        @endforeach
    </tr>
</table>
