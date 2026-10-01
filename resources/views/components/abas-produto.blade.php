@props(['familia', 'atual', 'secundaria' => null])
@php
    // Fiscal tem portas próprias na sidebar; a página só precisa das abas do seu assunto.
    $familiaDaPagina = $familia === 'fiscal' && $secundaria ? $atual : $familia;
    $abaDaPagina = $familia === 'fiscal' && $secundaria ? $secundaria : $atual;
@endphp
<div class="px-4 sm:px-6 lg:px-8 pt-4" data-abas-produto="{{ $familiaDaPagina }}">
    <x-abas-pagina :familia="$familiaDaPagina" :atual="$abaDaPagina" :cabecalho="false" />
</div>
