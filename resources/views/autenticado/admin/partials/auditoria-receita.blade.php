<x-modal-painel id="modal-auditoria-receita" titulo="Receita aprovada — pagamento por pagamento" largura="48rem">
    <x-slot:subtitulo>{{ $fmtR($receita['total']) }} em {{ $receita['contagem'] }} pagamento(s) no período · {{ $fmtR($receita['total_geral']) }} acumulados</x-slot:subtitulo>

    <x-slot:corpo>
        <div class="border-b border-gray-200 px-4 sm:px-5 py-3" style="background-color: #f8fafc">
            <p class="text-sm font-semibold text-gray-600">Como este número é apurado</p>
            <ul class="mt-1.5 space-y-1 text-sm text-gray-600 leading-relaxed">
                <li>• Soma pagamentos de clientes no Mercado Pago e Asaas com status <code>approved</code> — dinheiro <strong>confirmado</strong>. Admins ficam fora.</li>
                <li>• Respeita o <strong>filtro de período</strong> da página; o acumulado ignora o recorte.</li>
                <li>• Pagamento recusado, cancelado ou pendente não entra em momento nenhum.</li>
                <li>• Inclui recargas e assinaturas pagas. Cobrança apenas gerada, bônus e concessões manuais não entram.</li>
            </ul>
        </div>

        @forelse($receita['linhas'] as $linha)
            <div class="px-4 sm:px-5 py-2.5 border-b border-gray-100 flex items-start justify-between gap-3">
                <div class="min-w-0">
                    <p class="text-sm font-semibold text-gray-900 truncate">
                        @if($linha['user_id'])
                            <a href="{{ route('app.admin.usuarios.show', $linha['user_id']) }}" data-link class="hover:underline">{{ $linha['nome'] }}</a>
                        @else
                            {{ $linha['nome'] }}
                        @endif
                        <span class="font-normal text-gray-500">· {{ $linha['email'] }}</span>
                    </p>
                    <p class="text-sm text-gray-500 mt-0.5">
                        {{ $linha['data']?->format('d/m/Y H:i') ?? '—' }} ·
                        {{ $linha['tipo'] }} · {{ $linha['pacote'] }} · {{ $linha['metodo'] }}
                    </p>
                    {{-- O id do Mercado Pago é o que permite conferir a cobrança no painel deles: é
                         ele, e não o nosso id, que fecha a auditoria com o extrato. --}}
                    <p class="text-sm text-gray-400 mt-0.5">MP {{ $linha['mp_payment_id'] ?? '—' }}</p>
                </div>
                <p class="shrink-0 text-sm font-bold" style="color: #047857">{{ $fmtR($linha['valor']) }}</p>
            </div>
        @empty
            <p class="px-4 sm:px-5 py-6 text-sm text-gray-500">Nenhum pagamento aprovado no período selecionado.</p>
        @endforelse
    </x-slot:corpo>

    <x-slot:rodape>
        <div class="flex flex-wrap items-center justify-between gap-2">
            <p class="text-sm text-gray-600">
                No período: <strong class="text-gray-900">{{ $fmtR($receita['total']) }}</strong>
                · Acumulado: {{ $fmtR($receita['total_geral']) }}
            </p>
            <button type="button" onclick="window.modalPainel('modal-auditoria-receita', false)"
                    class="px-3 py-1.5 rounded text-sm font-semibold text-white" style="background-color: var(--ui-action)">Fechar</button>
        </div>
    </x-slot:rodape>
</x-modal-painel>
