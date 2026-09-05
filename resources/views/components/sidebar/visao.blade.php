@props(['atual' => 'contador'])

{{-- A faixa da sidebar é uma POSIÇÃO do seletor, não uma implementação dele: o markup mudou-se
     para `x-visao-chips` em 2026-08-12, quando o header do dashboard passou a mostrar o mesmo
     controle. Este arquivo permanece só para não obrigar a sidebar a conhecer a variante. --}}
<x-visao-chips :atual="$atual" variante="sidebar" />
