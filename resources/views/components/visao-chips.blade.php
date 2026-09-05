@props(['atual' => 'contador', 'variante' => 'sidebar', 'recarrega' => false])

{{-- Seletor de visão (contador / advogado / imobiliária). FONTE ÚNICA do controle — renderizado na
     faixa fixa da sidebar e no header do dashboard.

     Antes vivia dentro do <details> do rodapé da sidebar: trocar de visão custava lembrar que
     existia + expandir + clicar, para uma preferência que reorganiza o menu inteiro. Em 2026-08-08
     virou faixa fixa; em 2026-08-12 ela passou a decidir também qual PAINEL o dashboard monta, e
     por isso ganhou uma segunda posição — quem está olhando o painel tem o controle na tela, sem
     precisar mirar a sidebar.

     Duas posições, um componente e um endpoint. Duplicar o markup seria a forma garantida de as
     duas divergirem na primeira visão acrescentada; `aplicarVisao` no layout.js já pinta TODOS os
     `[data-sidebar-visao]` da página, então as duas faixas ficam em sincronia sem esforço extra.

     É um <form> de verdade com 3 submits: sem JS ele posta e recarrega (comportamento antigo);
     com JS o layout.js intercepta, posta via fetch e reabre/colapsa FISCAL e DIREITO sem perder a
     tela aberta.

     `data-secoes` leva o empacotamento de CADA visão junto do chip (User::secoesAbertasPara, a
     mesma fonte da resposta do POST). É o que deixa a troca instantânea: o JS pinta o chip e mexe
     nas seções no clique e só depois confirma com o servidor. Sem isso ele tinha de esperar o
     roundtrip pra saber o que abrir, e a faixa parecia travada a cada clique.

     `recarrega`: o conteúdo desta tela depende da visão (é o caso do dashboard), então além de
     repintar o menu o JS re-navega para a rota atual. Sem a flag — a faixa da sidebar em qualquer
     outra tela — a troca não recarrega nada, que é o comportamento correto: perder filtros e
     scroll de uma tela que não muda com a visão seria regressão.
     docs/plataforma/sidebar.md --}}
@php
    $ehHeader = $variante === 'header';

    // Ícone de cada visão. Na faixa da sidebar RETRAÍDA ele é o único conteúdo (em 40px úteis não
    // cabe nem o rótulo curto — "Advogado" virava "Adv…" — e a inicial sozinha, C/A/I, não diz
    // nada a quem abriu o produto hoje). No header do dashboard ele acompanha o rótulo, e o
    // trabalho dele é outro: um símbolo à esquerda do texto é o que separa BOTÃO de legenda à
    // primeira olhada — sem ele os três chips liam como "Contador · Advogado · Imobiliária", uma
    // linha de rótulos do painel. Mapa por slug com fallback: visão nova aparece sem ícone (e sem
    // quebrar) até ganhar o seu. O `title`/`aria-label` do botão segue nomeando a visão inteira.
    $__visaoIcones = [
        // Calculadora — o contador fecha apuração.
        'contador' => 'M9 7h6m0 10v-3m-3 3h.01M9 17h.01M9 14h.01M12 14h.01M15 11h.01M12 11h.01M9 11h.01M7 21h10a2 2 0 002-2V5a2 2 0 00-2-2H7a2 2 0 00-2 2v14a2 2 0 002 2z',
        // Balança.
        'advogado' => 'M3 6l3 1m0 0l-3 9a5.002 5.002 0 006.001 0M6 7l3 9M6 7l6-2m6 2l3-1m-3 1l-3 9a5.002 5.002 0 006.001 0M18 7l3 9m-3-9l-6-2m0-2v2m0 16V5m0 16H9m3 0h3',
        // Prédio.
        'imobiliaria' => 'M19 21V5a2 2 0 00-2-2H7a2 2 0 00-2 2v16m14 0h2m-2 0h-5m-9 0H3m2 0h5M9 7h1m-1 4h1m4-4h1m-1 4h1m-5 10v-5a1 1 0 011-1h2a1 1 0 011 1v5m-4 0h4',
    ];
@endphp
<form method="POST" action="{{ route('app.visao.salvar') }}"
      class="{{ $ehHeader ? 'visao-trilho' : 'sidebar__visao' }}"
      data-sidebar-visao @if($recarrega) data-visao-recarrega @endif aria-label="Visão da navegação">
    @csrf
    @foreach(\App\Models\User::VISOES_LABEL as $__v => $__vLabel)
        @php
            $__ativa = $atual === $__v;
            // O header mostra o rótulo por extenso dentro de um <span> próprio (o `truncate` mora
            // nele, e não no botão, senão o corte comeria o ícone antes do texto); a sidebar usa
            // o rótulo curto, sem <span>, porque lá quem some no rail é o texto inteiro.
            $__rotulo = $ehHeader
                ? '<span class="visao-chip__rotulo">'.e($__vLabel).'</span>'
                : e(\App\Models\User::VISOES_LABEL_CURTA[$__v] ?? $__vLabel);
        @endphp
        <button type="submit" name="visao" value="{{ $__v }}" data-visao="{{ $__v }}"
                class="{{ $ehHeader ? 'visao-chip' : 'sidebar__visao-btn' }} @if($__ativa) {{ $ehHeader ? 'visao-chip--ativa' : 'sidebar__visao-btn--ativa' }} @endif"
                aria-pressed="{{ $__ativa ? 'true' : 'false' }}"
                title="Visão {{ $__vLabel }}"
                data-secoes="{{ json_encode(\App\Models\User::secoesAbertasPara($__v)) }}"
        >@if(isset($__visaoIcones[$__v]))<svg class="{{ $ehHeader ? 'visao-chip__icone' : 'sidebar__visao-icone' }}" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="{{ $__visaoIcones[$__v] }}"></path></svg>@endif{!! $__rotulo !!}</button>
    @endforeach
</form>
