@php
    // Cor por grupo: verde = entra na conta, cinza = nosso, âmbar = precisa de decisão. O hex é
    // inline por regra dura do DS (Tailwind v4 compila cor para oklch() e não pinta em todo browser).
    $estilos = [
        'cliente' => ['cor' => '#047857', 'nota' => 'Somente assinaturas vigentes com pagamento confirmado.'],
        'interna' => ['cor' => '#6b7280', 'nota' => 'Nossa própria operação usando o produto — não é receita.'],
        'vencida' => ['cor' => '#b45309', 'nota' => 'Prazo terminou e o status continua ativa: nada rebaixa plano pago sozinho.'],
        'sem_pagamento' => ['cor' => '#b45309', 'nota' => 'Fora do MRR. Valor contratado não comprova recebimento.'],
    ];
@endphp

<x-modal-painel id="modal-auditoria-mrr" titulo="MRR — de onde vem cada real" largura="48rem">
    <x-slot:subtitulo>{{ $fmtR($mrr['total']) }} de {{ $mrr['contagem_pagante'] }} cliente(s) com mensalidade · {{ $mrr['contagem'] }} cliente(s) em {{ $mrr['contagem_geral'] }} assinatura(s) ativa(s)</x-slot:subtitulo>

    <x-slot:corpo>
        <div class="border-b border-gray-200 px-4 sm:px-5 py-3" style="background-color: #f8fafc">
            <p class="text-sm font-semibold text-gray-600">Como este número é apurado</p>
            <ul class="mt-1.5 space-y-1 text-sm text-gray-600 leading-relaxed">
                <li>• Soma o <strong>valor do último pagamento aprovado de assinatura vigente</strong>, vinculado à mesma conta e plano. Pagamento anual entra dividido por 12.</li>
                <li>• Mensalidade de tabela ou de acordo sem pagamento não entra. Recarga avulsa não comprova assinatura paga.</li>
                <li>• <strong>Fora da soma:</strong> admins, contas internas, trials, cortesias, cobranças pendentes, estornadas e assinaturas vencidas.</li>
                <li>• <strong>Add-on não entra:</strong> assento e espaço extra são debitados do saldo pré-pago, e esse dinheiro já aparece em “Receita aprovada”.</li>
                <li>• É uma <strong>fotografia de agora</strong>: o filtro de período da página não afeta este card.</li>
            </ul>
        </div>

        @foreach($mrr['grupos'] as $classe => $grupo)
            @continue(empty($grupo['linhas']))
            @php $estilo = $estilos[$classe] ?? ['cor' => '#6b7280', 'nota' => '']; @endphp

            <div class="flex items-center justify-between gap-3 px-4 sm:px-5 py-2 border-b border-gray-200" style="background-color: #f1f5f9">
                <div class="min-w-0">
                    <span class="inline-flex items-center px-2 py-0.5 rounded text-sm font-bold text-white" style="background-color: {{ $estilo['cor'] }}">
                        {{ $grupo['rotulo'] }}
                    </span>
                    <span class="ml-2 text-sm text-gray-500">{{ $estilo['nota'] }}</span>
                </div>
                <p class="shrink-0 text-sm font-bold" style="color: {{ $estilo['cor'] }}">
                    {{ $fmtR($grupo['total']) }}
                    <span class="font-normal text-gray-500">· {{ count($grupo['linhas']) }}</span>
                </p>
            </div>

            @foreach($grupo['linhas'] as $linha)
                <div class="px-4 sm:px-5 py-2.5 border-b border-gray-100 flex items-start justify-between gap-3">
                    <div class="min-w-0">
                        <p class="text-sm font-semibold text-gray-900 truncate">
                            <a href="{{ route('app.admin.usuarios.show', $linha['user_id']) }}" data-link class="hover:underline">{{ $linha['nome'] }}</a>
                            <span class="font-normal text-gray-500">· {{ $linha['email'] }}</span>
                        </p>
                        <p class="text-sm text-gray-500 mt-0.5">
                            {{ $linha['plano'] }} · {{ $linha['ciclo'] }} ·
                            {{ match($linha['origem']) { 'pagamento' => 'valor do pagamento aprovado', 'acordo' => 'valor contratado, sujeito a pagamento', default => 'preço de tabela, sujeito a pagamento' } }}
                        </p>
                        @if($linha['motivo'])
                            <p class="text-sm mt-0.5 font-semibold" style="color: {{ $estilo['cor'] }}">{{ $linha['motivo'] }}</p>
                        @endif
                        @foreach($linha['sinais'] as $sinal)
                            <p class="text-sm text-gray-500 mt-0.5">⚠ {{ $sinal }}</p>
                        @endforeach
                    </div>
                    <p class="shrink-0 text-sm font-bold text-gray-900">{{ $fmtR($linha['valor']) }}</p>
                </div>
            @endforeach
        @endforeach

        @if($mrr['contagem_geral'] === 0)
            <p class="px-4 sm:px-5 py-6 text-sm text-gray-500">Nenhuma assinatura ativa.</p>
        @endif
    </x-slot:corpo>

    <x-slot:rodape>
        <div class="flex flex-wrap items-center justify-between gap-2">
            <p class="text-sm text-gray-600">
                Somado no card: <strong class="text-gray-900">{{ $fmtR($mrr['total']) }}</strong>
                · {{ $mrr['contagem_geral'] - $mrr['contagem'] }} assinatura(s) fora da soma
            </p>
            <button type="button" onclick="window.modalPainel('modal-auditoria-mrr', false)"
                    class="px-3 py-1.5 rounded text-sm font-semibold text-white" style="background-color: var(--ui-action)">Fechar</button>
        </div>
    </x-slot:rodape>
</x-modal-painel>
