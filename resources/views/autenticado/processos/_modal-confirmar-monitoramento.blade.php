<x-modal-painel id="modal-confirmar-monitoramento"
                titulo="Confirmar monitoramento"
                subtitulo="Confira o custo antes de iniciar o acompanhamento."
                tamanho="pequena">
    <div class="space-y-4">
        <p id="confirmar-monitoramento-numero" class="font-mono text-base font-semibold text-gray-900 break-all"></p>
        <div class="rounded border border-gray-200 px-4 py-3 space-y-3">
            <div class="flex items-center justify-between gap-3">
                <span class="text-sm text-gray-600">Consulta inicial</span>
                <strong id="confirmar-monitoramento-inicial" class="text-base text-gray-900"></strong>
            </div>
            <p id="confirmar-monitoramento-historico" class="text-sm text-gray-500"></p>
            <div class="flex items-center justify-between gap-3">
                <span class="text-sm text-gray-600">Cada próxima verificação</span>
                <strong id="confirmar-monitoramento-preco" class="text-base text-gray-900"></strong>
            </div>
        </div>
        <p class="text-sm text-gray-600 leading-relaxed"><strong>Frequência automática:</strong> começamos diariamente e espaçamos as verificações se o processo ficar parado. Você pode alterar a frequência na ficha.</p>
        <p class="text-sm text-gray-600 leading-relaxed">Os valores são debitados do seu saldo a cada consulta. Você pode parar de monitorar quando quiser para interromper as próximas cobranças.</p>
        <p id="confirmar-monitoramento-erro" role="alert" class="text-sm" style="color: var(--ui-tint-amber-text)"></p>
    </div>
    <x-slot:rodape>
        <div class="flex items-center justify-end gap-2 flex-wrap">
            <button type="button" id="cancelar-monitoramento" class="px-4 py-3 rounded border border-gray-300 text-sm font-semibold text-gray-600">Cancelar</button>
            <button type="button" id="confirmar-monitoramento" class="px-4 py-3 rounded text-sm font-semibold text-white disabled:opacity-40" style="background-color: var(--ui-action)">Confirmar e monitorar</button>
        </div>
    </x-slot:rodape>
</x-modal-painel>
