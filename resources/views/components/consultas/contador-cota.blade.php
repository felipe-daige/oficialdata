{{-- Dica detalhada do catálogo para o selo de ContadorCota. --}}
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
<span class="fonte-opt-contador cursor-default"
      data-tip-titulo="{{ $titulo }}" data-tip="{{ trim($texto.' '.implode(' ', $extras)) }}">
    <x-consultas.selo-cota :cota="$cota" :titulo="false" />
</span>
