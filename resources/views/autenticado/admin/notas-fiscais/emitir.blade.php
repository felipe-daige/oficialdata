<div class="min-h-screen bg-gray-100">
    <div class="admin-page w-full max-w-3xl px-4 sm:px-6 lg:px-8 py-4 sm:py-8">
        <div class="mb-4 sm:mb-6" data-admin-intro>
            <h1 class="sr-only" data-admin-title>Admin: Emitir nota fiscal</h1>
<x-admin.ajuda>
Nota fiscal do pagamento <strong>#{{ $pagamento->id }}</strong>, de {{ $pagamento->user?->name ?? 'usuário #'.$pagamento->user_id }}:
                R$ {{ number_format((float) $pagamento->valor, 2, ',', '.') }} em
                {{ ($pagamento->credited_at ?? $pagamento->created_at)->timezone('America/Sao_Paulo')->format('d/m/Y') }}.
                Confira o tomador antes de emitir: nota com CNPJ errado só se cancela na prefeitura.
</x-admin.ajuda>
        </div>

        @include('autenticado.admin.partials.nav', ['tab' => 'notas-fiscais'])

        <p class="mb-4"><a href="/app/admin/notas-fiscais" data-link class="text-sm text-gray-600 hover:underline">Voltar para notas fiscais</a></p>

        @foreach(['erro' => '#b91c1c'] as $chave => $cor)
            @if(session($chave))
                <div class="bg-white rounded border border-gray-300 border-l-4 mb-4 p-3 text-sm text-gray-700" style="border-left-color:{{ $cor }}">{{ session($chave) }}</div>
            @endif
        @endforeach
        @include('autenticado.admin.notas-fiscais._form-emissao')
    </div>
</div>
