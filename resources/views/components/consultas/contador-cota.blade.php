{{-- Contador da cota no lugar do preço (Felipe, 16/12/2026). Dados: `App\Support\Consultas\ContadorCota`.
     Gêmeo no chat: `linhaFonte` em public/js/assistente.js. Mudou o texto aqui, mude lá. --}}
@props(['cota'])
@php
    $valor = \App\Support\Dinheiro::brl((float) $cota['valor']);
    $diaria = (bool) $cota['diaria'];
    $especial = ! $diaria && ($cota['eixo'] ?? null) === \App\Support\Consultas\EixoFranquia::ESPECIAIS;
    $nomeCota = $diaria ? 'Cota do dia' : ($especial ? 'Cota especial' : 'Cota do plano');
    $titulo = $nomeCota.($cota['cheia'] ? ' usada' : '');
    $periodo = $diaria ? 'hoje' : (($cota['trial'] ?? false) ? 'no teste' : 'neste ciclo');
    if ($cota['teto_trial'] ?? false) {
        $titulo = 'Limite do teste';
    }
    $texto = ($cota['teto_trial'] ?? false)
        ? 'Você chegou ao limite de consultas especiais do teste. Cada consulta a mais custa '.$valor.'. Na assinatura, são '.$cota['limite'].' especiais por mês.'
        : ($cota['cheia']
        ? ($diaria
            ? 'As '.$cota['limite'].' consultas de hoje já foram usadas. Até a meia-noite, cada consulta custa '.$valor.'.'
            : 'As '.$cota['limite'].' consultas '.($especial ? 'especiais ' : '').$periodo.' já foram usadas. Cada consulta a mais custa '.$valor.'.')
        : 'Você usou '.$cota['usado'].' de '.$cota['limite'].' consultas '.($especial ? 'especiais ' : '').$periodo.'.'
            .($diaria ? ' A cota volta à meia-noite.' : (($cota['trial'] ?? false) ? '' : ' A cota volta em '.$cota['volta_em'].'.'))
            .' Quando acabar, cada consulta custa '.$valor.'.');
    $insuficiente = $cota['cheia'] && ! ($cota['teto_trial'] ?? false) && ($cota['restante'] ?? 0) > 0;
    if ($insuficiente) {
        $titulo = 'Cota insuficiente para esta fonte';
        $texto = 'Disponíveis: '.$cota['restante'].' de '.$cota['limite'].'. Esta consulta será cobrada por '.$valor.'.';
    }
    $extras = array_filter([
        $cota['por_bloco'] ? 'Até '.\App\Services\Consultas\FranquiaCota::tribunaisPorConsulta().' tribunais do mesmo documento contam 1 consulta.' : null,
        ($cota['peso'] ?? 1) > 1 ? 'Esta consulta exige '.$cota['peso'].' unidades por alvo.' : null,
    ]);
@endphp
<span class="fonte-opt-contador cursor-default" style="display:inline-flex;flex-wrap:wrap;align-items:baseline;gap:0 6px;white-space:nowrap"
      data-tip-titulo="{{ $titulo }}" data-tip="{{ trim($texto.' '.implode(' ', $extras)) }}">
    @if($cota['teto_trial'] ?? false)
        <span class="text-sm font-semibold text-gray-500">Limite do teste</span>
        <span class="text-sm text-gray-500" aria-hidden="true">•</span>
        <strong class="text-[15px] font-bold text-gray-900">{{ $valor }}</strong>
        <span class="sr-only">por consulta: as especiais do teste acabaram</span>
    @elseif($cota['cheia'])
        <span class="text-[15px] font-semibold text-gray-500" style="white-space:normal">{{ $cota['usado'] }}/{{ $cota['limite'] }} {{ $especial ? 'especiais' : 'usadas' }}@if($insuficiente) · exige {{ $cota['peso'] }}@endif</span>
        <span class="text-sm text-gray-500" aria-hidden="true">•</span>
        <strong class="text-[15px] font-bold text-gray-900">{{ $valor }}</strong>
        <span class="sr-only">{{ $insuficiente ? 'por consulta, cota insuficiente para esta fonte' : 'por consulta, a '.mb_strtolower($nomeCota).' acabou' }}</span>
    @else
        <strong class="text-[15px] font-bold" style="color:var(--ui-tint-green-text)">{{ $cota['usado'] }}/{{ $cota['limite'] }}</strong>
        <span class="text-sm text-gray-500" style="white-space:normal">{{ $especial ? 'especiais usadas' : 'usadas' }} {{ $cota['quando'] ?? ($diaria ? 'hoje' : 'no mês') }}</span>
    @endif
</span>
