{{-- Seletor de calculadora. Incluído pelas DUAS telas de listagem (atualização
     judicial e custo de processo): o botão "Novo cálculo" nunca decide sozinho
     qual conta o usuário quer fazer — ele pergunta.

     As calculadoras são independentes: nenhum total de uma entra na outra.
     Honorários entra aqui como terceiro card quando existir; até lá o slot fica
     visível e desabilitado, para o usuário saber que está vindo em vez de
     procurar um menu que não existe.

     Uso: qualquer elemento com [data-abrir-novo-calculo] abre.
     Ver public/js/novo-calculo-modal.js. --}}
<x-modal-painel id="modal-novo-calculo" titulo="Novo cálculo" subtitulo="Qual conta você quer fazer?"
                largura="32rem" fechar="window.fecharNovoCalculo && window.fecharNovoCalculo()">
    <div class="space-y-2">
        <a href="/app/calculos/regimes-tributarios" data-link
           class="block rounded border border-gray-300 hover:border-gray-800 hover:bg-gray-50 px-3 py-3 transition-colors">
            <span class="block text-base font-semibold text-gray-900">Simulador de regimes tributários</span>
            <span class="block text-sm leading-relaxed text-gray-500 mt-1">Simulação anual de Simples, presumido e real.</span>
        </a>
        {{-- A MESMA calculadora (atualização de débito) com duas portas em etapas — o nome que o
             advogado procura. O editor completo continua em /novo sem fluxo, como "modo avançado".
             Ver docs/produtos/calculos/assistente.md. --}}
        <a href="/app/atualizacao-judicial/novo?fluxo=sentenca" data-link
           class="block rounded border border-gray-300 hover:border-gray-800 hover:bg-gray-50 px-3 py-3 transition-colors">
            <span class="block text-base font-semibold text-gray-900">Cumprimento de sentença</span>
            <span class="block text-sm leading-relaxed text-gray-500 mt-1">
                Valor da condenação com correção, juros, multa e honorários do art. 523.
            </span>
        </a>

        <a href="/app/atualizacao-judicial/novo?fluxo=atualizacao" data-link
           class="block rounded border border-gray-300 hover:border-gray-800 hover:bg-gray-50 px-3 py-3 transition-colors">
            <span class="block text-base font-semibold text-gray-900">Atualizar um valor</span>
            <span class="block text-sm leading-relaxed text-gray-500 mt-1">
                Quanto vale <strong>hoje</strong> um valor de outra data.
            </span>
        </a>

        <a href="/app/custo-processo/novo" data-link
           class="block rounded border border-gray-300 hover:border-gray-800 hover:bg-gray-50 px-3 py-3 transition-colors">
            <span class="block text-base font-semibold text-gray-900">Custo de Processo</span>
            <span class="block text-sm leading-relaxed text-gray-500 mt-1">
                Quanto <strong>você gasta</strong> para tocar o processo: equipe por hora, estrutura por mês e desembolsos.
            </span>
        </a>

        <div class="block rounded border border-dashed border-gray-300 px-3 py-3 opacity-60 cursor-not-allowed"
             aria-disabled="true">
            <span class="block text-base font-semibold text-gray-500">
                Honorários
                <span class="ml-1 align-middle inline-block px-2 py-0.5 rounded bg-gray-200 text-gray-600 text-sm font-semibold">Em breve</span>
            </span>
            <span class="block text-sm leading-relaxed text-gray-500 mt-1">
                Quanto <strong>cobrar</strong> pelo trabalho. Calculadora à parte — não consome o total das outras duas.
            </span>
        </div>
    </div>
</x-modal-painel>

<script src="/js/novo-calculo-modal.js?v={{ @filemtime(public_path('js/novo-calculo-modal.js')) ?: 1 }}"></script>
