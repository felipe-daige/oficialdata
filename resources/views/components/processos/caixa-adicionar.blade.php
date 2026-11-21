@props([
    // Fontes de busca por CPF/CNPJ habilitadas (mesmo dado do `x-processos.acoes-cabecalho`).
    'fontesBusca' => [],
])

{{-- ═══ Caixa única "Adicionar processos" (27/10/2026) ═══
     A mesma no painel (`/app/processos`) e no acervo: uma caixa e um botão, no lugar dos botões
     Monitorar parte / Cobertura / Buscar processos / Colar vários números (pedido do Felipe: "uma
     caixa só, sem esse monte de opção e botão"). O `busca-processos.js` reconhece o que entrou:
     número CNJ e CPF/CNPJ abrem os fluxos de sempre, OAB vai para o acompanhamento, lista colada
     abre o lote e número PROAD (15 dígitos) vai para a consulta administrativa do TJGO.

     Os ids são o contrato com o JS (`busca-processos.js`, `processos-lote-cnj.js`): só pode haver
     UMA caixa por tela. Os botões ocultos que o `processos.js` usa para abrir os modais vêm do
     `acoes-cabecalho` em modo inline, junto com os scripts.
     Spec: docs/produtos/monitoramento-processos/djen-monitoramento-por-oab.md §Busca única --}}
<link rel="stylesheet" href="{{ asset('css/processos-caixa.css') }}?v={{ filemtime(public_path('css/processos-caixa.css')) }}">
<section {{ $attributes->merge(['class' => 'processos-caixa']) }} aria-label="Adicionar processos" data-caixa-adicionar>
    <label class="processos-caixa__rotulo" for="input-buscar-processos">Adicionar processos</label>
    <div class="processos-busca" data-oab-liberado="{{ \App\Support\MonitoramentoOab::liberado() ? '1' : '0' }}">
        <div class="processos-busca__campo">
            <svg viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><circle cx="10.5" cy="10.5" r="6.5"/><path d="m16 16 5 5"/></svg>
            <input id="input-buscar-processos" type="text" autocomplete="off"
                   placeholder="Número do processo, CPF/CNPJ, OAB — ou cole vários números"
                   aria-describedby="reconhecido-buscar-processos">
        </div>
        <button type="button" id="btn-continuar-buscar-processos" data-rotulo="Buscar" disabled>Buscar</button>
    </div>
    <div class="processos-caixa__ajuda">
        <p id="reconhecido-buscar-processos" aria-live="polite"
           data-vazio="Reconhecemos o tipo sozinhos. Também aceita o número PROAD do TJGO.">Reconhecemos o tipo sozinhos. Também aceita o número PROAD do TJGO.</p>
        <button type="button" class="processos-caixa__cobertura" aria-haspopup="dialog" aria-controls="modal-cobertura-busca-processos"
                onclick="coberturaModal('modal-cobertura-busca-processos', true)">Clique para ver a cobertura</button>
    </div>
    <p id="bloco-oab-buscar-processos" class="processos-caixa__oab" hidden>Você passa a receber toda intimação publicada no DJEN para esta OAB, sem custo.</p>
    <x-processos.acoes-cabecalho :fontes-busca="$fontesBusca" :inline="true" />
</section>
