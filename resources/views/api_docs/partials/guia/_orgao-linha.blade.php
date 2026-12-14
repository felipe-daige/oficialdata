{{-- Uma linha do catálogo: logo, órgão e as consultas dele em duas colunas. Usa $g, $comPrecos,
     $reais e $iniciais. --}}
<tr class="org-linha">
    <td class="lg">
        @if($g['logo_pdf'])<img src="{{ $g['logo_pdf'] }}" alt="">
        @else<div class="a-placa">{{ $iniciais($g['nome']) }}</div>@endif
    </td>
    <td class="org">
        <div class="s">{{ $g['sigla'] ?? $g['nome'] }}</div>
        @if($g['sigla'] !== null && $g['sigla'] !== $g['nome'])<div class="n">{{ $g['local'] }}</div>@endif
    </td>
    <td>
        <table class="a-sub">
            @foreach(array_chunk($g['apis'], 2) as $par)
                <tr>
                    @foreach($par as $api)
                        <td>
                            {{ $api['nome_curto'] }}<br><span class="slug">{{ $api['slug'] }}</span>
                            @if($comPrecos && ! $api['no_padrao'] && $api['avulso'] !== null)
                                {{-- Preço fixo (protestos) sai uma vez, com o aviso: o mesmo valor duas vezes parecia faixa (08/12/2026). --}}
                                @php $fixo = $api['atacado'] !== null && ! $api['emolumento'] && abs((float) $api['atacado'] - (float) $api['avulso']) < 0.005; @endphp
                                <div class="pr"><span class="av">{{ $api['a_partir'] ? "desde\u{00A0}" : '' }}{{ $reais($api['avulso']) }}</span>@if($fixo)<span class="em">preço fixo</span>@elseif($api['atacado'] !== null)<span class="in">{{ $reais($api['atacado']) }}</span>@endif @if($api['emolumento'])<span class="em">+ emolumento</span>@endif</div>
                            @endif
                        </td>
                    @endforeach
                    @if(count($par) === 1)<td></td>@endif
                </tr>
            @endforeach
        </table>
    </td>
</tr>
