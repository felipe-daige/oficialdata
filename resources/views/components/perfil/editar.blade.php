@props(['url'])
<a href="{{ $url }}" data-link
   class="auth-control inline-flex w-full items-center justify-center gap-2 whitespace-nowrap rounded font-semibold text-white transition-opacity hover:opacity-90 xl:w-auto"
   style="background-color: var(--ui-action-solido)">
    <x-perfil.icone nome="editar" />
    <span>Editar cadastro</span>
</a>
