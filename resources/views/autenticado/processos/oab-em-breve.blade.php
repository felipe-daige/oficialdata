@php
    /**
     * Monitoramento por OAB — vitrine para quem ainda não está na janela de abertura.
     *
     * A tela real é `oab.blade.php` e hoje só responde para admin (`App\Support\MonitoramentoOab`).
     * Aqui não há formulário nem preço: anunciar o que ainda não abriu é promessa, e a recusa de
     * verdade mora no servidor (403 nas escritas).
     *
     * Spec: docs/produtos/monitoramento-processos/djen-monitoramento-por-oab.md §F3.
     */
@endphp

<div class="min-h-screen bg-gray-100">
<div class="w-full px-4 sm:px-6 lg:px-8 py-4 sm:py-6">

    <div class="flex flex-wrap items-center gap-3 mb-4">
        <h1 class="text-xl sm:text-2xl font-bold text-gray-900">Monitoramento por OAB</h1>
        <span class="whitespace-nowrap px-2 py-0.5 rounded text-sm font-semibold text-white" style="background-color: #6b7280">Em breve</span>
    </div>

    <div class="bg-white border border-gray-200 rounded shadow-sm">
        <div class="px-4 sm:px-6 py-5 border-b border-gray-200">
            <p class="text-sm text-gray-700 max-w-3xl">
                O acompanhamento pela OAB do advogado está em preparação e ainda não foi liberado para a sua
                conta. Quando abrir, você informa as OABs do escritório e recebe
                <strong>toda intimação publicada para elas no Diário de Justiça Eletrônico Nacional</strong>,
                em qualquer tribunal do país, no mesmo dia &mdash; e a lista dos processos em que elas aparecem.
            </p>
        </div>
        <div class="px-4 sm:px-6 py-4 text-sm text-gray-600">
            Enquanto isso, o acompanhamento de processos pelo número e a busca por CPF/CNPJ continuam em
            <a href="/app/processos" data-link class="font-semibold" style="color: var(--ui-action)">Monitoramento processual</a>.
        </div>
    </div>
</div>
</div>
