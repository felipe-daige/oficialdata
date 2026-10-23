{{-- Drawer "Colar vários números": cola uma lista de CNJ, confere (não cobra), confirma (cobra, cria
     a gaveta e ativa o monitoramento) e acompanha a busca número a número.

     Incluído por `_modais`, que painel e acervo renderizam; o JS é `public/js/processos-lote-cnj.js`
     (carregado junto da busca, em `x-processos.acoes-cabecalho`). Os ids são contrato com ele.
     Só classes que o CSS já compila e tokens `var(--ui-*)`: sem build novo.
     Também é renderizado em `busca.blade.php` (via `_modais`), que não tem entrada para ele: lá o
     drawer existe mas nada o abre. Entradas: `#btn-lote-cnj` (acervo), `#link-lote-cnj` (painel e
     modal "Buscar processos") e a colagem de 2+ números no campo de busca; todas por delegação.
     Spec: docs/produtos/monitoramento-processos/colar-varios-cnj.md --}}
@php
    $loteEmpresaPropria = $clientes->firstWhere('is_empresa_propria', true);
    $loteOutrosClientes = $clientes->filter(fn ($c) => ! $c->is_empresa_propria)->values();
@endphp
{{-- Celular: o rótulo longo do Confirmar ("Buscar e monitorar N processos · R$ X") quebrava em 4 linhas
     numa célula de 130px; passa a ocupar a linha inteira acima de Fechar/Conferir.
     Campos travados (lista em conferência ou já ativada) parecem travados: no claro, o input
     desabilitado ficava igual ao editável (validação visual de 2026-10-23). --}}
<style>
    #modal-lote-cnj textarea:disabled,
    #modal-lote-cnj input:disabled,
    #modal-lote-cnj select:disabled { opacity: .6; cursor: not-allowed; }
    @media (max-width: 520px) {
        #modal-lote-cnj .lote-cnj-rodape { flex-wrap: wrap; }
        #modal-lote-cnj #lote-cnj-confirmar,
        #modal-lote-cnj #lote-cnj-abrir-gaveta { flex: 1 0 100%; order: -1; }
        #modal-lote-cnj #lote-cnj-confirmar:not([hidden]),
        #modal-lote-cnj #lote-cnj-abrir-gaveta:not([hidden]) { display: inline-flex; }
    }
</style>
<x-modal-painel id="modal-lote-cnj"
                data-processos-drawer="1"
                titulo="Colar vários processos"
                subtitulo="Cole a lista como estiver; nós identificamos o tribunal de cada número."
                largura="640px"
                fechar-id="btn-fechar-lote-cnj"
                :esc-externo="true"
                :fundo="false">
    <div class="space-y-4">
        <div>
            <label for="lote-cnj-texto" class="block text-base font-semibold text-gray-900 mb-1.5">Números dos processos</label>
            <textarea id="lote-cnj-texto" rows="8" autocomplete="off" spellcheck="false"
                      placeholder="Um número por linha, ou separados por vírgula"
                      class="w-full text-base font-mono border border-gray-300 rounded py-3 px-3 focus:ring-1 focus:ring-gray-400 focus:border-gray-400"></textarea>
            <p id="lote-cnj-contagem" class="text-sm text-gray-500 mt-1.5" aria-live="polite">0 números reconhecidos</p>
        </div>

        <div>
            <label for="lote-cnj-gaveta" class="block text-base font-semibold text-gray-900 mb-1.5">Nome da gaveta</label>
            <input type="text" id="lote-cnj-gaveta" maxlength="120" autocomplete="off"
                   class="w-full text-base border border-gray-300 rounded py-2.5 px-3 focus:ring-1 focus:ring-gray-400 focus:border-gray-400">
        </div>

        <div>
            <label for="lote-cnj-cliente" class="block text-base font-semibold text-gray-900 mb-1.5">Cliente (opcional)</label>
            <select id="lote-cnj-cliente"
                    class="w-full text-base border border-gray-300 rounded py-2.5 px-3 bg-white focus:ring-1 focus:ring-gray-400 focus:border-gray-400">
                <option value="" selected>Sem cliente</option>
                @if($loteEmpresaPropria)
                    <optgroup label="Minha empresa">
                        <option value="{{ $loteEmpresaPropria->id }}">
                            {{ $loteEmpresaPropria->nomeExibicao() ?: ($loteEmpresaPropria->documento_formatado ?: 'Minha empresa') }}
                        </option>
                    </optgroup>
                @endif
                @if($loteOutrosClientes->isNotEmpty())
                    <optgroup label="Clientes">
                        @foreach($loteOutrosClientes as $c)
                            <option value="{{ $c->id }}">{{ $c->nomeExibicao() ?: ($c->documento_formatado ?: 'Cliente #'.$c->id) }}</option>
                        @endforeach
                    </optgroup>
                @endif
            </select>
        </div>

        <div>
            <label for="lote-cnj-periodo" class="block text-base font-semibold text-gray-900 mb-1.5">Com que frequência verificar</label>
            <select id="lote-cnj-periodo"
                    class="w-full text-base border border-gray-300 rounded py-2.5 px-3 bg-white focus:ring-1 focus:ring-gray-400 focus:border-gray-400">
                <option value="">Automático — diário, afrouxando se o processo ficar parado</option>
                @foreach(\App\Models\Processo::PERIODOS as $dias => $opt)
                    <option value="{{ $dias }}">{{ $opt['label'] }}{{ $opt['recomendado'] ? ' (recomendado)' : '' }}</option>
                @endforeach
            </select>
        </div>

        <p id="lote-cnj-aviso" class="text-sm rounded px-3 py-2" hidden aria-live="polite"
           style="background-color: var(--ui-tint-action-bg)"></p>

        <div id="lote-cnj-resumo"></div>
        <div id="lote-cnj-progresso" aria-live="polite"></div>
    </div>

    <x-slot:rodape>
        {{-- `data-pode-recarregar`: a mesma regra da sidebar/topbar para mostrar o saldo e o
             "Recarregar" (só o dono; sem contexto de conta, fluxo legado, conta como dono). Membro
             sem saldo não recebe um link que não pode usar. --}}
        <div id="lote-cnj-custo" class="text-base" aria-live="polite"
             data-pode-recarregar="{{ (! isset($accountContext) || $accountContext->isOwner()) ? '1' : '0' }}"></div>
        <div class="lote-cnj-rodape flex items-center gap-2 mt-3">
            <button type="button" id="btn-cancelar-lote-cnj"
                    onclick="window.modalPainel && window.modalPainel('modal-lote-cnj', false)"
                    class="shrink-0 inline-flex items-center justify-center rounded border border-gray-300 bg-white text-gray-600 hover:bg-gray-50 text-sm font-medium px-4"
                    style="min-height: 2.75rem">
                Fechar
            </button>
            <button type="button" id="lote-cnj-conferir"
                    class="flex-1 inline-flex items-center justify-center rounded border border-gray-300 bg-white text-gray-900 hover:bg-gray-50 text-sm font-semibold px-4 disabled:opacity-40 disabled:cursor-not-allowed"
                    style="min-height: 2.75rem">
                Conferir lista
            </button>
            <button type="button" id="lote-cnj-confirmar" hidden disabled
                    class="flex-1 inline-flex items-center justify-center rounded text-white text-sm font-semibold px-4 transition-opacity hover:opacity-90 disabled:opacity-40 disabled:cursor-not-allowed"
                    style="background-color: var(--ui-action-solido); min-height: 2.75rem">
                Buscar e monitorar
            </button>
            <button type="button" id="lote-cnj-abrir-gaveta" hidden
                    class="flex-1 inline-flex items-center justify-center rounded text-white text-sm font-semibold px-4 transition-opacity hover:opacity-90"
                    style="background-color: var(--ui-action-solido); min-height: 2.75rem">
                Abrir a gaveta
            </button>
        </div>
    </x-slot:rodape>
</x-modal-painel>
