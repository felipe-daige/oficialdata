{{-- Contador da cota no lugar do preço (Felipe, 16/12/2026). Dados: `App\Support\Consultas\ContadorCota`.
     Gêmeo no chat: `linhaFonte` em public/js/assistente.js. Mudou o texto aqui, mude lá. --}}
@props(['cota'])
@php
    $valor = \App\Support\Dinheiro::brl((float) $cota['valor']);
    $diaria = (bool) $cota['diaria'];
    $titulo = ($diaria ? 'Cota do dia' : 'Cota do plano').($cota['cheia'] ? ' usada' : '');
    $texto = $cota['cheia']
        ? ($diaria
            ? 'As '.$cota['limite'].' consultas de hoje já foram usadas. Até a meia-noite, cada consulta custa '.$valor.'.'
            : 'As '.$cota['limite'].' consultas do ciclo já foram usadas. Até '.$cota['volta_em'].', cada consulta custa '.$valor.'.')
        : 'Você usou '.$cota['usado'].' de '.$cota['limite'].' consultas '.($diaria ? 'hoje. A cota volta à meia-noite.' : 'neste ciclo. A cota volta em '.$cota['volta_em'].'.')
            .' Quando acabar, cada consulta custa '.$valor.'.';
    $extras = array_filter([
        $cota['por_bloco'] ? 'Até '.\App\Services\Consultas\FranquiaCota::tribunaisPorConsulta().' tribunais do mesmo documento contam 1 consulta.' : null,
        ($cota['peso'] ?? 1) > 1 ? 'Esta consulta usa '.$cota['peso'].' da cota por alvo.' : null,
    ]);
@endphp
<span class="fonte-opt-contador cursor-default" style="display:inline-flex;flex-wrap:wrap;align-items:baseline;gap:0 6px;white-space:nowrap"
      data-tip-titulo="{{ $titulo }}" data-tip="{{ trim($texto.' '.implode(' ', $extras)) }}">
    @if($cota['cheia'])
        <span class="text-[15px] font-semibold text-gray-500">{{ $cota['usado'] }}/{{ $cota['limite'] }}</span>
        <span class="text-sm text-gray-500" aria-hidden="true">•</span>
        <strong class="text-[15px] font-bold text-gray-900">{{ $valor }}</strong>
        <span class="sr-only">por consulta: a cota {{ $diaria ? 'de hoje' : 'do ciclo' }} acabou</span>
    @else
        <strong class="text-[15px] font-bold" style="color:var(--ui-tint-green-text)">{{ $cota['usado'] }}/{{ $cota['limite'] }}</strong>
        <span class="text-sm text-gray-500">{{ $diaria ? 'hoje' : 'no mês' }}</span>
        <span class="sr-only">consultas da cota já usadas</span>
    @endif
</span>
