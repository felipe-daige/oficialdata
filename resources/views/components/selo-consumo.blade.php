{{-- Selo de consumo (24/12/2026): a mesma pílula de `seloConsumo` e `seloCota` (public/js/consulta-cota.js),
     com o mesmo HTML. Mostra as usadas sobre o total da cota da própria linha, com o número do servidor.

     cota: um eixo de FranquiaConsumo ou um ContadorCota (usado, limite, diaria, trial, cheia, valor).
     tipo: cota (padrão com cota), cartorio, gratis, ilimitado ou pago (com valor e a-partir).
     palavra: troca o rótulo ("Consultas" no topo) e fica mesmo com a cota no fim. curto: sem o "Ilimitado" e sem o período.
     periodo: o período depois do contador ("18/75 Hoje"); false onde não cabe e na cota que é estoque (processos monitorados),
     e aí ele fica só na dica. dica: false quando quem
     envolve o selo já tem a própria dica (o `title` nativo abriria por cima dela).
     Com a cota cheia e um valor, o preço que a linha passa a pagar vem ao lado. --}}
@props(['cota' => null, 'tipo' => null, 'valor' => null, 'aPartir' => false, 'palavra' => null, 'curto' => false, 'semPreco' => false, 'dica' => true, 'periodo' => true])
@php
    $tipo ??= $cota === null ? ($valor === null ? 'ilimitado' : 'pago') : (($cota['cartorio'] ?? false) ? 'cartorio' : 'cota');
    $numero = static fn ($n) => number_format((float) $n, 0, ',', '.');
    $limite = (int) ($cota['limite'] ?? 0);
    $usado = (int) ($cota['usado'] ?? max(0, $limite - (int) ($cota['restante'] ?? $cota['livres'] ?? $limite)));
    $teste = (bool) (($cota['trial'] ?? false) || ($cota['teste'] ?? false));
    $quando = ($cota['diaria'] ?? false) || $tipo === 'gratis' ? 'Hoje' : ($teste ? 'no Teste' : 'no Mês');
    $contador = false;
    $classe = '';
    $icone = 'ok';
    $apoio = '';
    $titulo = '';
    if ($tipo === 'pago') {
        $classe = ' seloPago'.($aPartir ? ' seloLongo' : '');
        $icone = 'moeda';
        $rotulo = ($aPartir ? 'A Partir de ' : '').\App\Support\Dinheiro::brl((float) $valor);
    } elseif ($tipo === 'ilimitado' || ($tipo === 'gratis' && $limite <= 0)) {
        $classe = ' seloIlimitado';
        $icone = 'infinito';
        $rotulo = 'Grátis';
        $apoio = $curto ? '' : 'Ilimitado';
        $titulo = 'Grátis, Sem Limite';
    } elseif ($limite <= 0) {
        $rotulo = $palavra ?? ($tipo === 'cartorio' ? 'Cartório' : 'Na Cota');
    } else {
        $titulo = $numero($usado).' de '.$numero($limite).($tipo === 'cartorio' ? ' Atos Usados ' : ' Usadas ').$quando;
        // O peso e o bloco de tribunais mudam a conta: vão na dica.
        $bloco = (int) ($cota['tribunais_por_consulta'] ?? (($cota['por_bloco'] ?? false) ? ($cota['tamanho_bloco'] ?? 0) : 0));
        $titulo .= (($cota['peso'] ?? 1) > 1 ? '. Conta '.$numero($cota['peso']).' por Alvo' : '')
            .($bloco > 1 ? '. Até '.$numero($bloco).' Tribunais por Consulta' : '');
        $tetoTrial = (bool) ($cota['teto_trial'] ?? false);
        if ($tetoTrial || $usado >= $limite || (($cota['cheia'] ?? false) && $tipo !== 'gratis')) {
            $classe = ' seloAcabou';
            $icone = 'relogio';
            // Com o nome do eixo (topo), o nome fica e o cinza diz que acabou.
            $rotulo = match (true) {
                $palavra !== null => $palavra,
                $tipo === 'gratis' => $curto ? 'Volta Amanhã' : 'Grátis Volta Amanhã',
                $tetoTrial => 'Limite do Teste',
                $usado < $limite => 'Cota Insuficiente',
                $curto => 'Cota Acabou',
                default => 'Cota '.(($cota['diaria'] ?? false) ? 'do Dia' : ($teste ? 'do Teste' : 'do Mês')).' Acabou',
            };
            $contador = $palavra !== null || ($usado < $limite && ! $tetoTrial);
            $apoio = $contador ? $numero($usado).'/'.$numero($limite) : '';
        } else {
            $classe = $usado * 5 >= $limite * 4 ? ' seloFim' : '';
            $icone = 'anel';
            $rotulo = $palavra ?? match ($tipo) { 'gratis' => 'Grátis', 'cartorio' => 'Cartório', default => 'Na Cota' };
            $apoio = $numero($usado).'/'.$numero($limite);
            $contador = true;
        }
    }
    // O texto completo vai na dica e no nome acessível, como em `seloConsumo`.
    $nome = $titulo === '' ? '' : ' role="img" aria-label="'.e($rotulo.', '.$titulo).'"'.($dica ? ' title="'.e($titulo).'"' : '');
    $fim = $contador && $periodo && ! $curto ? '<span class="seloPeriodo">'.e($quando).'</span>' : '';
    $parte = $limite > 0 ? max(0, min(100, (int) round(100 * $usado / $limite))) : 0;
    $preco = ! $semPreco && $cota !== null && in_array($tipo, ['cota', 'cartorio'], true) && $limite > 0
        && (($cota['cheia'] ?? false) || ($cota['teto_trial'] ?? false)) && isset($cota['valor']);
@endphp
@if ($preco)<span class="seloPar">@endif<span {{ $attributes->merge(['class' => 'seloConsumo'.$classe]) }}{!! $nome !!}>@if ($icone === 'anel')<svg class="seloAnel" width="18" height="18" viewBox="0 0 20 20" aria-hidden="true"><circle cx="10" cy="10" r="7"/><circle cx="10" cy="10" r="7" pathLength="100" stroke-dasharray="{{ $parte }} 100" transform="rotate(-90 10 10)"/></svg>@elseif ($icone === 'infinito')<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M12 12c-2-2.67-4-4-6-4a4 4 0 1 0 0 8c2 0 4-1.33 6-4Zm0 0c2 2.67 4 4 6 4a4 4 0 0 0 0-8c-2 0-4 1.33-6 4Z"/></svg>@elseif ($icone === 'relogio')<svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/></svg>@elseif ($icone === 'moeda')<svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="8" cy="8" r="6"/><path d="M18.09 10.37A6 6 0 1 1 10.34 18"/><path d="M7 6h1v4"/><path d="m16.71 13.88.7.71-2.82 2.82"/></svg>@else<svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="12" cy="12" r="9"/><path d="m8.5 12 2.5 2.5 4.5-5"/></svg>@endif<span class="seloPalavra">{{ $rotulo }}</span>@if ($apoio)<span class="seloDivisor"></span><span class="seloApoio">{{ $apoio }}</span>{!! $fim !!}@endif</span>@if ($preco)<x-selo-consumo tipo="pago" :valor="$cota['valor']" :a-partir="(bool) ($cota['cartorio'] ?? false)" /></span>@endif
