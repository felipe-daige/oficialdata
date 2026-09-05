@php
    /**
     * Canvas de investigação — vitrine para quem ainda não está na janela de abertura.
     *
     * Mesmo gate da Busca de bens (`App\Support\BuscaBens`), porque é o mesmo produto visto de
     * outro ângulo. Sem preço e sem botão de compra: a única porta que cobra é o painel à la carte.
     *
     * Spec: docs/produtos/investigacao/README.md
     */
@endphp

<div class="min-h-screen bg-gray-100">
<div class="w-full px-4 sm:px-6 lg:px-8 py-4 sm:py-6">

    <div class="flex flex-wrap items-center gap-3 mb-4">
        <h1 class="text-lg sm:text-xl font-bold text-gray-900 uppercase tracking-wide">Investigação</h1>
        <span class="whitespace-nowrap px-2 py-0.5 rounded text-[9px] font-bold uppercase tracking-wide text-white" style="background-color: #6b7280">Em breve</span>
    </div>

    <div class="bg-white border border-gray-200 rounded shadow-sm">
        <div class="px-4 sm:px-6 py-5 border-b border-gray-200">
            <p class="text-sm text-gray-700 max-w-3xl">
                Um quadro onde se joga um CPF ou CNPJ e a <strong>rede aparece desenhada</strong>:
                as empresas em que a pessoa é sócia, quem mais está no quadro societário delas, e os
                bens que já foram localizados em cada documento. De qualquer ponto da rede se pede
                uma certidão ou uma busca de bens, com o preço à vista antes do clique.
            </p>
        </div>

        <div class="px-4 sm:px-6 py-5 grid grid-cols-1 md:grid-cols-2 gap-6">
            <div>
                <h2 class="text-xs font-bold uppercase tracking-wide text-gray-500 mb-3">O que a rede mostra</h2>
                <ul class="space-y-2 text-sm text-gray-700">
                    <li class="flex gap-2"><span style="color:var(--ui-tint-green-text)">•</span> Empresas em que o CPF/CNPJ é ou foi sócio, com data de entrada</li>
                    <li class="flex gap-2"><span style="color:var(--ui-tint-green-text)">•</span> Quadro societário de cada empresa da rede</li>
                    <li class="flex gap-2"><span style="color:var(--ui-tint-green-text)">•</span> Imóveis, marcas e créditos já localizados em cada documento</li>
                    <li class="flex gap-2"><span style="color:var(--ui-tint-green-text)">•</span> O que foi indício e o que foi registro oficial, nó a nó</li>
                </ul>
            </div>
            <div>
                {{-- A limitação da máscara é conteúdo, não rodapé: é ela que explica por que um nó
                     da rede não tem botão de consulta. Ferramenta que esconde isso deixa o usuário
                     achando que o produto falhou. --}}
                <h2 class="text-xs font-bold uppercase tracking-wide text-gray-500 mb-3">O que fica fora</h2>
                <ul class="space-y-2 text-sm text-gray-700">
                    <li class="flex gap-2"><span style="color:var(--ui-tint-amber-text)">•</span> O CPF do sócio: a Receita publica mascarado (<code>***123456**</code>), então o nó aparece com nome, mas não é consultável até alguém informar o número</li>
                    <li class="flex gap-2"><span style="color:var(--ui-tint-amber-text)">•</span> Expansão automática da rede inteira — cada passo é um clique, porque cada passo pode custar</li>
                    <li class="flex gap-2"><span style="color:var(--ui-tint-amber-text)">•</span> Veículos e contas bancárias, que não têm base pública por titular</li>
                </ul>
            </div>
        </div>

        <div class="px-4 sm:px-6 py-4 border-t border-gray-200 bg-gray-50 flex flex-wrap items-center justify-between gap-3">
            <p class="text-xs text-gray-500">
                Enquanto isso, as consultas por documento seguem disponíveis no painel.
            </p>
            <a href="/app/consultas" data-link
               class="inline-flex items-center justify-center min-h-[40px] px-4 py-2 rounded text-xs font-semibold text-white"
               style="background-color: var(--ui-action)">Ir para consultas</a>
        </div>
    </div>

</div>
</div>
