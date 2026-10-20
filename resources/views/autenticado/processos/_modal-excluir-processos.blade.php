{{-- Modal: excluir um ou mais processos do acervo (2026-10-20).

     Um partial para as duas portas — barra de seleção do acervo e ficha do processo —, sem
     variável nenhuma: o `processos.js` preenche identidade e o aviso de monitoramento a partir do
     botão clicado. Ver `ExcluirProcessos` (dormência com `excluido_em`, nunca `delete`).

     Clique no fundo desligado, como no "Parar de monitorar": sair sem responder é a saída ambígua
     entre "cancelei" e "cliquei fora sem querer". --}}
<x-modal-painel id="modal-excluir-processos"
                titulo="Excluir do acervo"
                subtitulo="Some do acervo, da agenda de prazos e do painel."
                largura="32rem"
                fechar-id="btn-fechar-excluir"
                :esc-externo="true"
                :fundo="false">

        <div class="space-y-3">
            <div class="border border-gray-200 rounded px-3 py-2 bg-gray-50">
                <p class="font-mono text-sm font-bold text-gray-900 break-all" id="excluir-identidade">…</p>
                <p class="text-sm text-gray-600 mt-0.5" id="excluir-detalhe"></p>
            </div>

            {{-- Só na ficha de um processo monitorado: excluir desliga o monitoramento junto, e é o
                 único efeito com dinheiro e prazo envolvidos. --}}
            <div id="excluir-monitorado" class="hidden rounded px-3 py-2 text-sm leading-relaxed"
                 style="background-color: var(--ui-tint-amber-bg); border: 1px solid var(--ui-tint-amber-border); color: var(--ui-tint-amber-text)">
                <p class="font-semibold text-sm">O monitoramento para agora</p>
                <p class="mt-1">
                    Não consultamos mais este processo no tribunal. Movimentação nova &mdash;
                    inclusive a que <strong>abre prazo</strong> &mdash; deixa de ser detectada, e a
                    cobrança deste processo para.
                </p>
            </div>

            <div class="rounded px-3 py-2 text-sm leading-relaxed border border-gray-200 text-gray-600">
                <p class="font-semibold text-sm text-gray-600">Não volta sozinho</p>
                <p class="mt-1">
                    Novas buscas pelo CPF/CNPJ, pela OAB ou pela vigilância não trazem de volta o
                    que você excluiu. Para recuperar, monitore pelo número do processo: o histórico
                    já coletado volta junto.
                </p>
            </div>
        </div>

    <x-slot:rodape>
        <div class="flex items-center gap-2">
            <button type="button" id="btn-confirmar-excluir"
                    class="shrink-0 inline-flex items-center justify-center rounded text-sm font-semibold px-4 disabled:opacity-40 disabled:cursor-not-allowed"
                    style="min-height: 2.75rem; background-color: var(--ui-tint-red-bg); border: 1px solid var(--ui-tint-red-border); color: var(--ui-tint-red-text)">
                Excluir
            </button>
            <button type="button" id="btn-cancelar-excluir"
                    class="flex-1 inline-flex items-center justify-center rounded text-white text-sm font-semibold px-4 transition-opacity hover:opacity-90"
                    style="background-color: var(--ui-action); min-height: 2.75rem">
                Manter no acervo
            </button>
        </div>
        <p id="excluir-erro" role="alert" class="text-sm mt-2" style="color: var(--ui-tint-red-text)"></p>
    </x-slot:rodape>
</x-modal-painel>
