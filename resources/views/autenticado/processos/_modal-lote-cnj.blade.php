{{-- Drawer "Colar vários números": cola uma lista de CNJ, confere sozinho (não cobra) e confirma
     (cobra, cria a gaveta e ativa o monitoramento). Depois de confirmar ele fecha e navega para a
     tela própria da colagem (/app/processos/listas/{id}, spec colar-varios-cnj-acompanhamento.md).

     Desde 24/10/2026 a conferência roda sozinha e cada número ganha uma etiqueta na própria lista;
     gaveta/cliente/frequência ficam recolhidos; a gaveta é uma busca entre as existentes; o número
     com erro se corrige na linha; saldo curto diz quanto falta; e a lista colada fica guardada no
     navegador. Spec: docs/produtos/monitoramento-processos/colar-varios-cnj-conferencia.md

     Incluído por `_modais` (painel, acervo, busca) e pela tela da colagem; o JS é
     `public/js/processos-lote-cnj.js` (carregado junto da busca, em `x-processos.acoes-cabecalho`).
     Os ids são contrato com ele. Sem build novo: estilos aqui, só tokens `var(--ui-*)`.
     Entradas: `#btn-lote-cnj` (acervo), `#link-lote-cnj` (painel, modal "Buscar processos" e "Colar
     outra lista" da tela da colagem) e a colagem de 2+ números no campo de busca; todas por delegação.
     Spec-mãe: docs/produtos/monitoramento-processos/colar-varios-cnj.md --}}
@php
    $loteEmpresaPropria = $clientes->firstWhere('is_empresa_propria', true);
    $loteOutrosClientes = $clientes->filter(fn ($c) => ! $c->is_empresa_propria)->values();
    // Rascunho por conta E por pessoa: dois membros no mesmo navegador não herdam a lista um do outro.
    $loteAtorId = isset($accountContext) ? $accountContext->actor()?->id : null;
    $loteRascunhoChave = auth()->id() ? auth()->id().':'.($loteAtorId ?? auth()->id()) : '';
@endphp
<style>
    #modal-lote-cnj textarea:disabled,
    #modal-lote-cnj input:disabled,
    #modal-lote-cnj select:disabled { opacity: .6; cursor: not-allowed; }
    #modal-lote-cnj .lc-mono, #modal-lote-cnj .lc-num, #modal-lote-cnj .lc-input { font-family: ui-monospace, Menlo, Consolas, monospace; }
    #modal-lote-cnj .lc-cab { display: flex; align-items: baseline; justify-content: space-between; gap: 12px; margin-bottom: 6px; }
    #modal-lote-cnj .lc-link { font: inherit; font-size: 14px; font-weight: 600; color: var(--ui-action); background: none; border: 0; padding: 6px 0; cursor: pointer; text-decoration: underline; text-underline-offset: 3px; }
    #modal-lote-cnj .lc-linhas { border: 1px solid var(--ui-border-strong); border-radius: 6px; background: var(--ui-surface); max-height: 440px; overflow-y: auto; outline: none; }
    #modal-lote-cnj .lc-linhas:focus-visible { box-shadow: 0 0 0 3px var(--ui-focus); }
    #modal-lote-cnj .lc-linha { display: flex; flex-wrap: wrap; align-items: center; column-gap: 10px; row-gap: 4px; min-height: 36px; padding: 4px 10px 4px 0; border-bottom: 1px solid var(--ui-border-soft); font-size: 14px; }
    #modal-lote-cnj .lc-linha:last-child { border-bottom: 0; }
    #modal-lote-cnj .lc-pos { width: 28px; flex: none; text-align: right; color: var(--ui-text-muted); font-size: 13px; }
    #modal-lote-cnj .lc-num { flex: 0 1 auto; min-width: 0; font-size: 13.5px; color: var(--ui-text); overflow-wrap: anywhere; }
    #modal-lote-cnj .lc-trib { flex: none; display: inline-flex; align-items: center; gap: 6px; min-width: 76px; font-size: 13px; font-weight: 700; color: var(--ui-text-soft); }
    {{-- Placa da logo: a mesma do `<x-logo-tribunal>` (fundo da marca por `--logo-fundo`, relevo no
         escuro por `data-logo-tribunal`). Marca com símbolo em lockup aparece por uma janela. --}}
    #modal-lote-cnj .lc-logo { flex: none; display: inline-flex; align-items: center; justify-content: center; border-radius: 4px; overflow: hidden; background: var(--logo-fundo, #ffffff); }
    #modal-lote-cnj .lc-logo img { display: block; object-fit: contain; }
    #modal-lote-cnj .lc-logo-janela { display: block; flex: none; overflow: hidden; }
    #modal-lote-cnj .lc-dir { margin-left: auto; display: flex; flex-wrap: wrap; justify-content: flex-end; align-items: center; gap: 6px; }
    #modal-lote-cnj .lc-acoes { flex: none; display: flex; gap: 6px; margin-left: auto; }
    #modal-lote-cnj .lc-tribs { display: flex; flex-wrap: wrap; align-items: center; gap: 6px; margin-bottom: 10px; }
    #modal-lote-cnj .lc-tribs-rotulo { font-size: 14px; font-weight: 600; color: var(--ui-text-soft); margin-right: 2px; }
    #modal-lote-cnj .lc-trib-b { display: inline-flex; align-items: center; gap: 6px; font-size: 14px; font-weight: 600; color: var(--ui-text); background: var(--ui-surface-muted); border: 1px solid var(--ui-border); border-radius: 6px; padding: 3px 9px 3px 3px; white-space: nowrap; }
    #modal-lote-cnj .lc-num--erro { text-decoration: underline wavy var(--ui-tint-red-text); text-underline-offset: 4px; }
    #modal-lote-cnj .lc-num--repetido { color: var(--ui-text-muted); text-decoration: line-through; }
    #modal-lote-cnj .lc-p { flex: none; font-size: 13px; font-weight: 600; line-height: 1.4; border-radius: 999px; padding: 2px 9px; border: 1px solid; white-space: nowrap; }
    #modal-lote-cnj .lc-curto { display: none; }
    #modal-lote-cnj .lc-motivo { flex: 1 0 100%; padding-left: 38px; font-size: 13px; line-height: 1.4; }
    #modal-lote-cnj .lc-mini { flex: none; font: inherit; font-size: 13px; font-weight: 600; color: var(--ui-action); background: var(--ui-surface); border: 1px solid var(--ui-border); border-radius: 4px; padding: 0 10px; min-height: 32px; cursor: pointer; }
    #modal-lote-cnj .lc-mini:hover { border-color: var(--ui-border-strong); }
    #modal-lote-cnj .lc-input { flex: 1 1 220px; min-width: 0; font-size: 14px; color: var(--ui-text); background: var(--ui-surface); border: 1.5px solid var(--ui-tint-red-text); border-radius: 4px; padding: 6px 10px; }
    #modal-lote-cnj .lc-barra { display: flex; gap: 2px; height: 10px; border-radius: 999px; overflow: hidden; }
    #modal-lote-cnj .lc-chips { display: flex; flex-wrap: wrap; gap: 6px; margin-top: 10px; }
    #modal-lote-cnj .lc-chip { display: inline-flex; align-items: center; gap: 6px; font: inherit; font-size: 14px; font-weight: 600; color: var(--ui-text-soft); background: var(--ui-surface); border: 1px solid var(--ui-border); border-radius: 999px; padding: 0 12px; min-height: 36px; cursor: pointer; }
    #modal-lote-cnj .lc-chip[aria-pressed="true"] { border-color: var(--ui-action); box-shadow: 0 0 0 1px var(--ui-action); color: var(--ui-text); }
    #modal-lote-cnj .lc-chip i { width: 9px; height: 9px; border-radius: 50%; display: inline-block; }
    #modal-lote-cnj .lc-opcoes { display: flex; align-items: center; gap: 14px; border: 1px solid var(--ui-border-soft); background: var(--ui-surface-muted); border-radius: 8px; padding: 10px 12px 10px 14px; }
    #modal-lote-cnj .lc-cfg { flex: 1 1 0; min-width: 0; }
    #modal-lote-cnj .lc-cfg:first-child { flex-grow: 2; }
    #modal-lote-cnj .lc-cfg small { display: block; font-size: 12px; font-weight: 600; letter-spacing: .04em; text-transform: uppercase; color: var(--ui-text-muted); }
    #modal-lote-cnj .lc-cfg span { display: block; font-size: 15px; color: var(--ui-text); white-space: nowrap; overflow: hidden; text-overflow: ellipsis; margin-top: 2px; }
    #modal-lote-cnj .lc-botao2 { flex: none; font: inherit; font-size: 14px; font-weight: 600; color: var(--ui-action); background: var(--ui-surface); border: 1px solid var(--ui-border); border-radius: 4px; padding: 0 14px; min-height: 44px; cursor: pointer; }
    #modal-lote-cnj .lc-combo { position: relative; }
    #modal-lote-cnj .lc-combo-lista { position: absolute; z-index: 5; left: 0; right: 0; top: calc(100% + 4px); background: var(--ui-surface-raised); border: 1px solid var(--ui-border); border-radius: 6px; box-shadow: 0 10px 24px var(--ui-shadow); overflow: hidden; }
    #modal-lote-cnj .lc-op { display: flex; width: 100%; justify-content: space-between; gap: 12px; font: inherit; font-size: 15px; text-align: left; color: var(--ui-text); background: none; border: 0; border-bottom: 1px solid var(--ui-border-soft); padding: 0 12px; min-height: 44px; align-items: center; cursor: pointer; }
    #modal-lote-cnj .lc-op:last-child { border-bottom: 0; }
    #modal-lote-cnj .lc-op[aria-selected="true"], #modal-lote-cnj .lc-op:hover { background: var(--ui-tint-action-bg); }
    #modal-lote-cnj .lc-op small { font-size: 13px; color: var(--ui-text-muted); white-space: nowrap; }
    #modal-lote-cnj .lc-cta { display: flex; align-items: center; justify-content: space-between; gap: 12px; }
    #modal-lote-cnj .lc-cta-valor { background: rgba(255,255,255,.18); border-radius: 4px; padding: 2px 8px; white-space: nowrap; }
    @media (max-width: 520px) {
        #modal-lote-cnj .lc-longo { display: none; }
        #modal-lote-cnj .lc-curto { display: inline; }
        #modal-lote-cnj .lc-pos { display: none; }
        #modal-lote-cnj .lc-linha { padding-left: 10px; column-gap: 8px; }
        #modal-lote-cnj .lc-num { font-size: 13px; }
        #modal-lote-cnj .lc-trib { min-width: 0; gap: 4px; font-size: 12px; }
        #modal-lote-cnj .lc-cta { justify-content: center; }
        #modal-lote-cnj .lc-cta-valor { display: none; }
        #modal-lote-cnj .lc-motivo { padding-left: 0; }
        #modal-lote-cnj .lc-opcoes { flex-wrap: wrap; row-gap: 8px; }
        #modal-lote-cnj .lc-cfg { flex-basis: 40%; }
        #modal-lote-cnj .lc-cfg:first-child { flex-basis: 100%; }
        #modal-lote-cnj .lote-cnj-rodape { flex-wrap: wrap; }
        #modal-lote-cnj #lote-cnj-confirmar { flex: 1 0 100%; order: -1; }
    }
</style>
<x-modal-painel id="modal-lote-cnj"
                data-processos-drawer="1"
                titulo="Colar vários processos"
                subtitulo="Cole a lista como estiver. Conferimos na hora, sem cobrar."
                largura="640px"
                fechar-id="btn-fechar-lote-cnj"
                :esc-externo="true"
                :fundo="false">
    {{-- Dados para o JS: gavetas da conta (busca do campo "Gaveta"), logos dos tribunais (arquivos
         locais, `App\Support\LogoTribunal`) e a chave do rascunho. --}}
    <div id="lote-cnj-dados" hidden
         data-gavetas="{{ json_encode($gavetasLote ?? [], JSON_UNESCAPED_UNICODE) }}"
         data-logos="{{ json_encode(\App\Support\LogoTribunal::mapa(), JSON_UNESCAPED_SLASHES) }}"
         data-rascunho-chave="{{ $loteRascunhoChave }}"></div>

    <div class="space-y-4">
        <div id="lote-cnj-rascunho" hidden class="rounded-lg px-4 py-3"
             style="background-color: var(--ui-tint-action-bg); border: 1px solid var(--ui-tint-action-border)">
            <p class="text-base font-semibold" style="color: var(--ui-text)">Você tem uma lista não confirmada</p>
            <p id="lote-cnj-rascunho-info" class="text-sm mt-0.5" style="color: var(--ui-tint-action-text)"></p>
            <div class="flex flex-wrap gap-2 mt-3">
                <button type="button" id="lote-cnj-rascunho-continuar"
                        class="inline-flex items-center justify-center rounded text-white text-sm font-semibold px-4"
                        style="background-color: var(--ui-action-solido); min-height: 2.75rem">Continuar a lista</button>
                <button type="button" id="lote-cnj-rascunho-descartar" class="lc-botao2">Descartar</button>
            </div>
        </div>

        <div>
            <div class="lc-cab">
                <label for="lote-cnj-texto" id="lote-cnj-rotulo" class="block text-base font-semibold text-gray-900">Números dos processos</label>
                <button type="button" id="lote-cnj-editar" class="lc-link" hidden>Editar a lista</button>
            </div>
            <textarea id="lote-cnj-texto" rows="8" autocomplete="off" spellcheck="false"
                      placeholder="Cole aqui: um número por linha, ou separados por vírgula"
                      class="w-full text-base font-mono border border-gray-300 rounded py-3 px-3 focus:ring-1 focus:ring-gray-400 focus:border-gray-400"></textarea>
            <div id="lote-cnj-linhas" class="lc-linhas" tabindex="-1" role="region" aria-labelledby="lote-cnj-rotulo" hidden></div>
            <p id="lote-cnj-contagem" class="text-sm text-gray-500 mt-1.5" aria-live="polite">0 números reconhecidos</p>
        </div>

        <p id="lote-cnj-aviso" class="text-sm rounded px-3 py-2" hidden aria-live="polite"
           style="background-color: var(--ui-tint-action-bg)"></p>

        <div id="lote-cnj-resumo"></div>

        <div id="lote-cnj-opcoes-resumo" class="lc-opcoes">
            <div class="lc-cfg"><small>Gaveta</small><span id="lote-cnj-resumo-gaveta"></span></div>
            <div class="lc-cfg"><small>Cliente</small><span id="lote-cnj-resumo-cliente">Sem cliente</span></div>
            <div class="lc-cfg"><small>Frequência</small><span id="lote-cnj-resumo-periodo">Automática</span></div>
            <button type="button" id="lote-cnj-alterar" class="lc-botao2" aria-expanded="false" aria-controls="lote-cnj-opcoes">Alterar</button>
        </div>

        <div id="lote-cnj-opcoes" class="space-y-4" hidden>
            <div>
                <label for="lote-cnj-gaveta" class="block text-base font-semibold text-gray-900 mb-1.5">Gaveta</label>
                <div class="lc-combo">
                    <input type="text" id="lote-cnj-gaveta" maxlength="120" autocomplete="off"
                           role="combobox" aria-autocomplete="list" aria-expanded="false" aria-controls="lote-cnj-gavetas"
                           aria-describedby="lote-cnj-gaveta-dica"
                           class="w-full text-base border border-gray-300 rounded py-2.5 px-3 focus:ring-1 focus:ring-gray-400 focus:border-gray-400">
                    <div id="lote-cnj-gavetas" class="lc-combo-lista" role="listbox" aria-label="Gavetas da conta" hidden></div>
                </div>
                <p id="lote-cnj-gaveta-dica" class="text-sm text-gray-500 mt-1.5" aria-live="polite"></p>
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
                <p class="text-sm text-gray-500 mt-1.5">Dá para vincular depois, pelo acervo.</p>
            </div>

            <div>
                <label for="lote-cnj-periodo" class="block text-base font-semibold text-gray-900 mb-1.5">Com que frequência verificar</label>
                <select id="lote-cnj-periodo"
                        class="w-full text-base border border-gray-300 rounded py-2.5 px-3 bg-white focus:ring-1 focus:ring-gray-400 focus:border-gray-400">
                    <option value="" data-curto="Automática">Automático — diário, afrouxando se o processo ficar parado</option>
                    @foreach(\App\Models\Processo::PERIODOS as $dias => $opt)
                        <option value="{{ $dias }}" data-curto="{{ $opt['label'] }}">{{ $opt['label'] }}{{ $opt['recomendado'] ? ' (recomendado)' : '' }}</option>
                    @endforeach
                </select>
            </div>
        </div>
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
            <button type="button" id="lote-cnj-conferir" hidden
                    class="shrink-0 inline-flex items-center justify-center rounded border border-gray-300 bg-white text-gray-900 hover:bg-gray-50 text-sm font-semibold px-4 disabled:opacity-40 disabled:cursor-not-allowed"
                    style="min-height: 2.75rem">
                Conferir de novo
            </button>
            <button type="button" id="lote-cnj-confirmar" disabled
                    class="lc-cta flex-1 rounded text-white text-base font-semibold px-4 transition-opacity hover:opacity-90 disabled:opacity-40 disabled:cursor-not-allowed"
                    style="background-color: var(--ui-action-solido); min-height: 3rem">
                Buscar e monitorar
            </button>
        </div>
        <p id="lote-cnj-prazo" class="text-sm text-gray-500 mt-2" hidden>
            <span class="lc-longo">A busca segue sozinha (até uns 30 min em listas grandes). Você acompanha numa tela própria.</span>
            <span class="lc-curto">Segue sozinha (até ~30 min); você acompanha numa tela própria.</span>
        </p>
    </x-slot:rodape>
</x-modal-painel>
