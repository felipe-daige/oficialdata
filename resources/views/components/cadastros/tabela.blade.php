@props(['identidade', 'fiscal', 'contexto', 'tbodyId'])
<style>
    .cadastros-tabela td[data-label]::before { text-transform: none; letter-spacing: normal; color: var(--ui-text-secondary, #4b5563); }
    .cadastros-tabela td { overflow-wrap: anywhere; }
</style>
<table class="w-full tabela-cards cadastros-tabela" data-cadastro-tabela>
    <thead>
        <tr class="border-b border-gray-300">
            <th class="w-10 px-3 py-2.5 text-left bg-gray-50">{{ $selecao }}</th>
            <th class="px-4 py-3 text-left text-sm font-semibold text-gray-600 bg-gray-50">{{ $identidade }}</th>
            @if($fiscal)
                <th class="px-4 py-3 text-right text-sm font-semibold text-gray-600 bg-gray-50">Movimentação</th>
                <th class="hidden lg:table-cell px-4 py-3 text-left text-sm font-semibold text-gray-600 bg-gray-50">Regime</th>
            @else
                <th class="px-4 py-3 text-left text-sm font-semibold text-gray-600 bg-gray-50">Contato</th>
                <th class="px-4 py-3 text-left text-sm font-semibold text-gray-600 bg-gray-50">Localização</th>
            @endif
            <th class="px-4 py-3 text-left text-sm font-semibold text-gray-600 bg-gray-50">Consultas</th>
            @if($fiscal)
                <th class="px-4 py-3 text-center text-sm font-semibold text-gray-600 bg-gray-50">{{ $contexto }}</th>
            @endif
            <th class="w-20 px-4 py-3 text-right text-sm font-semibold text-gray-600 bg-gray-50">Ações</th>
        </tr>
    </thead>
    <tbody class="divide-y divide-gray-100" id="{{ $tbodyId }}">{{ $slot }}</tbody>
</table>
