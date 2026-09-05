{{-- Atividade recente — comum às três visões: é o log da CONTA (importações e consultas), não de
     uma persona. Extraído do painel do contador em 2026-08-12, quando advogado e imobiliária
     ganharam painel próprio e passaram a precisar do mesmo bloco. --}}
<div class="bg-white rounded border border-gray-300 overflow-hidden">
    <div class="bg-gray-50 px-4 py-2 border-b border-gray-200">
        <span class="text-[10px] font-semibold text-gray-500 uppercase tracking-widest">Atividade recente</span>
    </div>
    <div class="divide-y divide-gray-100">
        @forelse($atividadeRecente as $atividade)
            <a href="{{ $atividade['url'] ?? '#' }}" data-link class="group flex items-center justify-between gap-3 px-4 py-3 hover:bg-gray-50/50 transition-colors">
                <span class="min-w-0 text-sm text-gray-700 truncate group-hover:text-gray-900">{{ $atividade['descricao'] }}</span>
                <span class="flex-shrink-0 flex items-center gap-1.5 text-[11px] text-gray-400">
                    {{ $atividade['data']->format('d/m H:i') }}
                    <svg class="w-3.5 h-3.5 text-gray-300 group-hover:text-gray-500" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5l7 7-7 7"></path>
                    </svg>
                </span>
            </a>
        @empty
            <div class="px-4 py-12 text-center text-sm text-gray-500">Nenhuma atividade recente</div>
        @endforelse
    </div>
</div>
