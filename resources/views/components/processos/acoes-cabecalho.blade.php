@props([
    // Fontes de busca por documento habilitadas. Vazio esconde o botão do meio — e aí a cobertura
    // toma a linha inteira do celular, senão sobra uma célula vazia ao lado dela.
    'fontesBusca' => [],
    'inline' => false,
    // Quais ações a tela oferece. A vigilância não cadastra processo (ela assina PARTE), então
    // entra só com a cobertura — e a mesma fileira serve as três telas sem cópia de markup.
    'busca' => true,
    'monitorar' => true,
    // Controle de abertura da cobertura. Cada tela tem o seu (o painel e o acervo usam o toggler
    // genérico; uma tela com controlador próprio pode passar o dela).
    'coberturaAcao' => null,
])
@php
    // "Cobertura" curto só vale onde o botão DIVIDE a fileira com outro. Sozinho na linha, num
    // botão de 300px, ele lê como rótulo cortado — aí vai o nome inteiro.
    $temBusca = $busca && count($fontesBusca) > 0;
    $compacto = $temBusca || $monitorar;
    $temBuscaUnica = $temBusca || $monitorar;
@endphp

{{-- ═══ Ações do cabeçalho do produto processual ═══
     O MESMO trio nas duas portas de entrada (`/app/processos` e `/app/processos/acervo`): metade
     dos links do produto cai no acervo, e o usuário que entra por lá tem de encontrar as mesmas
     três ações, no mesmo lugar e com o mesmo rótulo. Era bloco duplicado byte a byte nas duas
     views — o tipo de cópia que só se descobre desalinhada depois que alguém mexe numa delas.

     Ordem: os dois caminhos para cadastrar refletem o que o usuário TEM em mãos — quem sabe o
     número digita; quem só tem o cliente na frente parte do CPF/CNPJ e deixa o tribunal listar.
     Sem o segundo, montar a carteira de um cliente com 30 processos era colar 30 números à mão.

     Celular: grade de duas colunas de largura total, não `flex-wrap`. Empilhados por wrap, os
     botões saíam um por linha, cada um com a largura do próprio texto e alinhados à esquerda —
     três degraus soltos dentro da faixa. A ação principal ocupa a linha inteira; as secundárias
     dividem a de cima.

     Os ids (`btn-buscar-documento`, `btn-novo-processo`) são o contrato com o JS das duas telas,
     que liga os handlers por `getElementById` — não renomear sem procurar os dois lados. --}}
@if(! $inline)
<div {{ $attributes->merge(['class' => 'w-full sm:w-auto mt-3 sm:mt-0 grid grid-cols-2 gap-2 sm:flex sm:items-center']) }}>
    {{-- Sem o botão de busca sobra uma célula vazia ao lado: aí a cobertura toma a linha. --}}
    {{-- `acao` vazia deixa o componente cair no toggler genérico dele (o painel e o acervo); uma
         tela com controlador próprio de caixas passa o dela. --}}
    @if($coberturaAcao)
        <x-botao-cobertura :acao="$coberturaAcao" :compacto="$compacto"
                           :class="$temBuscaUnica ? '' : 'col-span-2 sm:col-span-1'" />
    @else
        <x-botao-cobertura :compacto="$compacto"
                           :class="$temBuscaUnica ? '' : 'col-span-2 sm:col-span-1'" />
    @endif

    {{-- ═══ Busca ÚNICA (2026-09-30) ═══
         Um botão, um campo que reconhece número CNJ, CPF/CNPJ ou OAB (`public/js/busca-processos.js`).
         Os dois botões de antes continuam aqui, OCULTOS: o `processos.js` liga os modais por esses
         ids, e o modal único os aciona — reaproveita preço, cobertura e cobrança sem duplicar nada.
         Spec: docs/produtos/monitoramento-processos/djen-monitoramento-por-oab.md §Busca única. --}}
    @if($temBusca || $monitorar)
        <x-botao-faixa variante="principal" id="btn-buscar-processos">
            Buscar processos
        </x-botao-faixa>
    @endif
    @if($monitorar)
        <x-botao-faixa id="btn-lote-cnj" class="col-span-2 sm:col-span-1">
            Colar vários números
        </x-botao-faixa>
    @endif
    @if($temBusca)
        <x-botao-faixa id="btn-buscar-documento" class="hidden" aria-hidden="true" tabindex="-1">
            Buscar por CPF/CNPJ
        </x-botao-faixa>
    @endif
    @if($monitorar)
        <x-botao-faixa variante="principal" id="btn-novo-processo" class="hidden" aria-hidden="true" tabindex="-1">
            Buscar por número CNJ
        </x-botao-faixa>
    @endif
</div>

@endif

@if($inline)
    <div hidden aria-hidden="true">
        @if($temBusca)<button type="button" id="btn-buscar-documento" hidden tabindex="-1">Buscar por CPF/CNPJ</button>@endif
        @if($monitorar)<button type="button" id="btn-novo-processo" hidden tabindex="-1">Buscar por número CNJ</button>@endif
        @if($monitorar)<button type="button" id="btn-lote-cnj" hidden tabindex="-1">Colar vários números</button>@endif
    </div>
@endif

@if($temBuscaUnica && ! $inline)
    <x-modal-painel id="modal-buscar-processos" data-oab-liberado="{{ \App\Support\MonitoramentoOab::liberado() ? '1' : '0' }}"
                    titulo="Buscar processos"
                    subtitulo="Digite o número do processo, um CPF/CNPJ ou a OAB do advogado."
                    largura="560px">
        <div class="space-y-3">
            <label for="input-buscar-processos" class="block text-base font-semibold text-gray-900">O que você tem em mãos</label>
            {{-- `text-base` (16px): menor que isso o Safari do iPhone dá zoom ao focar. --}}
            <input type="text" id="input-buscar-processos" autocomplete="off"
                   placeholder="1000744-04.2026.8.26.0022 · 123.456.789-09 · SP 117.177"
                   class="w-full text-base border border-gray-300 rounded py-3 px-3 focus:ring-1 focus:ring-gray-400 focus:border-gray-400">
            <p id="reconhecido-buscar-processos" class="text-sm text-gray-500" aria-live="polite"></p>
            @if($monitorar)
                <button type="button" id="link-lote-cnj" class="text-sm hover:underline"
                        style="color: var(--ui-action); min-height: 44px">
                    Tem vários números? Colar uma lista
                </button>
            @endif
            <div id="bloco-oab-buscar-processos" hidden class="text-sm rounded px-3 py-2"
                 style="background-color: var(--ui-tint-action-bg)">
                Você passa a receber <strong>toda intimação publicada no DJEN</strong> para esta OAB, em qualquer
                tribunal, no mesmo dia &mdash; sem custo. A lista de processos é montada a partir das publicações
                e da busca nos tribunais.
            </div>
        </div>
        <x-slot:rodape>
            <div class="flex items-center gap-2 mt-3">
                <button type="button" onclick="window.modalPainel && window.modalPainel('modal-buscar-processos', false)"
                        class="shrink-0 inline-flex items-center justify-center rounded border border-gray-300 bg-white text-gray-600 hover:bg-gray-50 text-sm font-medium px-4"
                        style="min-height: 2.75rem">
                    Cancelar
                </button>
                <button type="button" id="btn-continuar-buscar-processos" disabled
                        class="flex-1 inline-flex items-center justify-center rounded text-white text-sm font-semibold px-4 transition-opacity hover:opacity-90 disabled:opacity-40 disabled:cursor-not-allowed"
                        style="background-color: var(--ui-action); min-height: 2.75rem">
                    Continuar
                </button>
            </div>
        </x-slot:rodape>
    </x-modal-painel>
@endif
@if($temBuscaUnica)
    <script src="/js/processos-lote-cnj.js?v={{ filemtime(public_path('js/processos-lote-cnj.js')) }}" data-spa-init="iniciarLoteCnj"></script>
    <script src="/js/busca-processos.js?v={{ filemtime(public_path('js/busca-processos.js')) }}" data-spa-init="iniciarBuscaProcessos"></script>
@endif
