{{-- Convite para a fonte que completa a busca de endereço (17/12/2026): a localização chama o
     bureau (endereço com data) e o bureau chama a localização (mais endereços e contatos). Só
     pré-marca a consulta; o preço aparece na tela antes de confirmar. --}}
<div class="flex flex-wrap items-center justify-between gap-3 rounded border px-3 py-2.5" data-convite-fonte="{{ $convite['fonte'] }}"
     style="border-color: var(--ui-tint-action-border); background-color: var(--ui-tint-action-bg)">
    <div class="min-w-0 flex-1" style="min-width: 14rem">
        <p class="text-sm font-semibold text-gray-900">{{ $convite['titulo'] }}</p>
        <p class="mt-0.5 text-sm text-gray-700">{{ $convite['texto'] }}</p>
    </div>
    <a href="{{ $convite['url'] }}" data-link
       class="inline-flex min-h-10 items-center rounded border bg-white px-3 py-1.5 text-sm font-semibold hover:underline"
       style="border-color: var(--ui-tint-action-border); color: var(--ui-action)">
        {{ $convite['rotulo'] }}
    </a>
</div>
