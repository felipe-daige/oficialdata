@props(['numero', 'grau' => null, 'rotulo' => 'Monitorar', 'inverso' => false, 'curto' => false])
@php
    $precos = app(\App\Services\Monitoramento\PrecoMonitoramento::class);
    // Preço do MONITORAMENTO, não o da consulta única: por processo/MÊS em toda a escada desde
    // 2026-10-31 (era mensal só no Gratuito). R$ 0 quando o processo cabe na cota do plano.
    $valor = $precos->precoMonitoramentoDe(auth()->user(), $precos->chaveFonteDe($numero, $grau));
    $unidade = $precos->unidadeDe(auth()->user());

    // Contador da cota no próprio botão (Felipe, 2026-10-31): a decisão de monitorar é tomada aqui,
    // e "grátis" sem dizer quantas vagas sobraram esconde o momento em que o próximo passa a pagar.
    //
    // 🔴 `FranquiaConsumo` memoiza por request (`LeituraProcessos`) e TODO uso deste componente está
    // em rota `/app/processos*`, que é o escopo daquele memo — por isso a linha da tabela do acervo
    // não dispara uma contagem de processos por botão renderizado.
    $cota = \App\Support\Consultas\FranquiaConsumo::paraUsuario(auth()->id())['processos'];
    // `limite` nulo = plano sem cota declarada (Gratuito). Ausência não vira contador de zero.
    $restam = $cota['limite'] === null ? null : max(0, (int) $cota['limite'] - (int) $cota['usado']);
    $preco = 'R$ '.number_format($valor, 2, ',', '.');

    $texto = match (true) {
        $valor == 0 && $restam !== null => 'Monitorar grátis · '.$restam.' de '.$cota['limite'],
        $valor == 0 => 'Monitorar grátis',
        $restam === 0 => $rotulo.' · '.$preco.'/'.$unidade.' · cota cheia',
        default => $rotulo.' · '.$preco.'/'.$unidade,
    };

    // `curto`: linha da tabela do acervo, onde não cabe a frase inteira — preço, unidade e cota vão
    // para o `title`, e o rótulo fica com a vaga, que é a informação que muda a decisão.
    $textoCurto = $valor == 0
        ? ($restam !== null ? 'Monitorar grátis ('.$restam.')' : 'Monitorar grátis')
        : $rotulo;
    $titulo = match (true) {
        $valor == 0 && $restam !== null => 'Incluso no plano · restam '.$restam.' de '.$cota['limite'].' processos',
        $valor == 0 => 'Incluso no plano',
        $restam === 0 => $preco.' por '.$unidade.' · cota de '.$cota['limite'].' processos cheia',
        default => $preco.' por '.$unidade,
    };
@endphp
<button type="button" data-monitorar="{{ $numero }}"
        title="{{ $titulo }}"
        class="px-3 py-1.5 rounded text-sm font-semibold transition-opacity hover:opacity-90 disabled:opacity-40"
        style="background-color: {{ $inverso ? 'var(--ui-surface)' : 'var(--ui-action-solido)' }}; color: {{ $inverso ? 'var(--ui-action)' : '#ffffff' }}">
    {{ $curto ? $textoCurto : $texto }}
</button>
