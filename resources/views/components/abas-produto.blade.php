@props(['familia', 'atual', 'secundaria' => null])
<div class="px-4 sm:px-6 lg:px-8 pt-4" data-abas-produto="{{ $familia }}">
    <x-abas-pagina :familia="$familia" :atual="$atual" :cabecalho="false" />
    @if($secundaria)
        <x-abas-pagina :familia="$atual" :atual="$secundaria" :titulo="ucfirst($atual)" :cabecalho="false" class="mt-3" />
    @endif
</div>
