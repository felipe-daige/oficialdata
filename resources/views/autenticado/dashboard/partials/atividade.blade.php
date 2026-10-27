{{-- Atividade recente — comum às três visões: é o log da CONTA (importações e consultas), não de
     uma persona. Extraído do painel do contador em 2026-08-12, quando advogado e imobiliária
     ganharam painel próprio e passaram a precisar do mesmo bloco.

     Desde 2026-10-27 o miolo é BUSCADO perto da dobra (`x-bloco-adiado`, observador em
     `motion.js` com 400px de antecedência), e não mais renderizado junto com o painel: as três
     consultas de `getAtividadeRecente()` saíram do caminho do primeiro byte de `/app/dashboard`,
     num bloco que nasce abaixo da dobra nas três visões. A moldura e o título ficam aqui para a
     tela não saltar quando as linhas chegarem.
     Medições: docs/plataforma/carregamento.md --}}
<div class="bg-white rounded border border-gray-300 overflow-hidden">
    <div class="bg-gray-50 px-4 py-2 border-b border-gray-200">
        <span class="text-base font-semibold text-gray-900">Atividade recente</span>
    </div>
    <div class="divide-y divide-gray-100">
        {{-- URL relativa: o fetch sai do mesmo host que serviu a página, sem depender do
             `APP_URL` por trás do proxy. --}}
        <x-bloco-adiado :url="route('app.dashboard.atividade', absolute: false)" forma="texto" :linhas="5" class="px-4 py-3" />
    </div>
</div>
