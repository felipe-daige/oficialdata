@php
    /**
     * Busca de Bens — vitrine para quem ainda não está na janela de abertura.
     *
     * A tela real (carteira, dossiê, cobertura, ofertas) é `index.blade.php`/`alvo.blade.php` e hoje
     * só responde para admin (`App\Support\BuscaBens`). Aqui NÃO há preço nem botão de compra: a
     * única porta que cobra é o painel à la carte, e anunciar valor de um produto que não abriu é
     * exatamente o tipo de promessa que o resto deste produto existe para não fazer.
     *
     * Spec: docs/produtos/busca-de-bens/README.md
     */
@endphp

<div class="min-h-screen bg-gray-100">
<div class="w-full px-4 sm:px-6 lg:px-8 py-4 sm:py-6">

    <div class="flex flex-wrap items-center gap-3 mb-4">
        <h1 class="text-lg sm:text-xl font-bold text-gray-900 uppercase tracking-wide">Busca de bens</h1>
        <span class="whitespace-nowrap px-2 py-0.5 rounded text-[9px] font-bold uppercase tracking-wide text-white" style="background-color: #6b7280">Em breve</span>
    </div>

    <div class="bg-white border border-gray-200 rounded shadow-sm">
        <div class="px-4 sm:px-6 py-5 border-b border-gray-200">
            <p class="text-sm text-gray-700 max-w-3xl">
                O levantamento patrimonial de um CPF ou CNPJ está em preparação e ainda não foi
                liberado para a sua conta. Quando abrir, ele responde
                <strong>o que dá para rastrear em base oficial</strong> no nome do alvo — e diz,
                na mesma tela, onde procurou e onde <em>não</em> tem como procurar.
            </p>
        </div>

        <div class="px-4 sm:px-6 py-5 grid grid-cols-1 md:grid-cols-2 gap-6">
            <div>
                <h2 class="text-xs font-bold uppercase tracking-wide text-gray-500 mb-3">O que vai rastrear</h2>
                <ul class="space-y-2 text-sm text-gray-700">
                    <li class="flex gap-2"><span style="color:var(--ui-tint-green-text)">•</span> Imóveis urbanos — pesquisa por CPF/CNPJ no ONR, com prova pela matrícula ou certidão de inteiro teor</li>
                    <li class="flex gap-2"><span style="color:var(--ui-tint-green-text)">•</span> Imóveis da União — terreno de marinha, aforamento e ocupação (SPU)</li>
                    <li class="flex gap-2"><span style="color:var(--ui-tint-green-text)">•</span> Imóveis rurais certificados pelo INCRA (SIGEF)</li>
                    <li class="flex gap-2"><span style="color:var(--ui-tint-green-text)">•</span> Marcas registradas ou em exame no INPI, por titular</li>
                    <li class="flex gap-2"><span style="color:var(--ui-tint-green-text)">•</span> Valores a receber no Banco Central</li>
                </ul>
            </div>
            <div>
                {{-- A coluna do que NÃO cobre não é rodapé defensivo: veículo e conta bancária são
                     exatamente o que o mercado assume que um levantamento de bens traz. Dizer isso
                     antes evita a leitura errada que, num processo de execução, vira decisão errada. --}}
                <h2 class="text-xs font-bold uppercase tracking-wide text-gray-500 mb-3">O que fica fora</h2>
                <ul class="space-y-2 text-sm text-gray-700">
                    <li class="flex gap-2"><span style="color:var(--ui-tint-amber-text)">•</span> Veículos — não há base pública consultável por CPF/CNPJ</li>
                    <li class="flex gap-2"><span style="color:var(--ui-tint-amber-text)">•</span> Contas e aplicações bancárias — sigilo, só por ordem judicial</li>
                    <li class="flex gap-2"><span style="color:var(--ui-tint-amber-text)">•</span> Registros anteriores a 1976 e cartórios indisponíveis ou com acervo incompleto — a ausência exige ressalva</li>
                </ul>
            </div>
        </div>

        <div class="px-4 sm:px-6 py-4 border-t border-gray-200 bg-gray-50 flex flex-wrap items-center justify-between gap-3">
            <p class="text-xs text-gray-500">
                Enquanto isso, as consultas de certidões e situação cadastral seguem disponíveis no painel.
            </p>
            <a href="/app/consultas" data-link
               class="inline-flex items-center justify-center min-h-[40px] px-4 py-2 rounded text-xs font-semibold text-white"
               style="background-color: var(--ui-action)">Ir para consultas</a>
        </div>
    </div>

</div>
</div>
