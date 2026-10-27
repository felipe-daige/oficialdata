@php
    use App\Services\CustoProcesso\MotorCustoProcesso;

    $categorias = MotorCustoProcesso::CATEGORIA_LABEL;
    $tipos = MotorCustoProcesso::TIPO_LABEL;
    $frequencias = MotorCustoProcesso::FREQUENCIA_LABEL;
@endphp

<div class="min-h-screen bg-gray-100">
{{-- Largura TOTAL do shell: com a sidebar retrátil, o espaço que ela devolve ao recolher
     tem que virar conteúdo, não margem morta. O respiro fica no padding. --}}
<div class="w-full px-4 sm:px-6 lg:px-8 py-4 sm:py-8"
     id="custo-processo"
     data-revisao="{{ $calculo?->revisao ?? 0 }}"
     data-rascunho="{{ $calculo?->rascunho ? '1' : '0' }}"
     data-etapa-salva="{{ $calculo?->rascunho['etapa'] ?? '' }}"
     data-usuario="{{ auth()->id() }}"
     data-salvo="{{ $calculo?->id ?? '' }}"
     data-url-previa="{{ route('app.custo-processo.previa') }}"
     data-url-pdf="{{ route('app.custo-processo.exportar.pdf') }}"
     data-url-excel="{{ route('app.custo-processo.exportar.excel') }}">

    {{-- Estado inicial em <script type="application/json">: `@json` com array
         aninhado dentro de atributo Blade já gerou PHP inválido neste repo. --}}
    @include('autenticado.calculos._autosave')
    <script type="application/json" id="custo-estado">{!! json_encode($estado, JSON_UNESCAPED_UNICODE | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_TAG) !!}</script>
    <script type="application/json" id="custo-memoria">{!! json_encode($memoria, JSON_UNESCAPED_UNICODE | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_TAG) !!}</script>
    <script type="application/json" id="custo-catalogo">{!! json_encode($catalogo, JSON_UNESCAPED_UNICODE | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_TAG) !!}</script>

    <div class="cp-cabecalho flex flex-wrap items-end justify-between gap-3 mb-4">
        <div>
            <h1 class="text-xl sm:text-2xl font-bold text-gray-900">
                Custo de processo
            </h1>
            <p class="text-sm text-gray-500">
                Estime quanto o escritório vai gastar: defina o período, inclua os custos e confira o resultado.
            </p>
        </div>
        <div class="flex items-center gap-2">
            {{-- Volta para a listagem única, não para o prefixo desta calculadora:
                 aquele virou redirect e custaria um salto extra. --}}
            <a href="{{ !empty($processoVinculado) ? route('app.processos.show', $processoVinculado->id) : route('app.calculos.index') }}" data-link data-calculo-retorno
               class="auth-control inline-flex items-center px-3 bg-white border border-gray-300 text-gray-600 hover:bg-gray-50 rounded text-sm">
                {{ !empty($processoVinculado) ? 'Voltar ao processo' : 'Voltar' }}
            </a>
            @if($calculo)
                <form method="POST" action="{{ route('app.custo-processo.destroy', $calculo->id) }}"
                      onsubmit="return confirm('Excluir este cálculo de custo?')">
                    @csrf
                    @method('DELETE')
                    <button type="submit"
                            class="auth-control inline-flex items-center px-3 bg-white border border-gray-300 rounded text-sm hover:bg-gray-50"
                            style="color: var(--ui-tint-red-text);">Excluir</button>
                </form>
            @endif

        </div>
    </div>

    @if(session('success'))
        <div class="mb-4 rounded border px-4 py-2 text-sm"
             style="background-color: var(--ui-tint-green-bg); border-color: var(--ui-tint-green-border); color: var(--ui-tint-green-text);">{{ session('success') }}</div>
    @endif

    <div id="custo-erros" role="alert" class="mb-4 hidden rounded border px-4 py-2 text-sm"
         style="background-color: var(--ui-tint-red-bg); border-color: var(--ui-tint-red-border); color: var(--ui-tint-red-text);"></div>

    <style>
        #custo-processo { max-width:1440px; margin:auto; }
        #custo-processo [hidden] { display:none !important; }
        #custo-processo .cp-cabecalho { background:#1e293b; padding:1.5rem; border-radius:4px; }
        #custo-processo .cp-cabecalho h1 { color:#fff; }
        #custo-processo .cp-cabecalho p { color:#e2e8f0; margin-top:.5rem; max-width:650px; line-height:1.6; }
        #custo-processo .cp-passos { display:grid; grid-template-columns:repeat(3,minmax(0,1fr)); gap:1rem; margin:1.5rem 0; }
        #custo-processo .cp-passos button { text-align:left; border-top:4px solid var(--ui-border); padding:.75rem 0; color:var(--ui-text-muted); font-size:14px; min-height:44px; }
        #custo-processo .cp-passos button[aria-current="step"] { border-color:var(--ui-action); color:var(--ui-text); }
        #custo-processo .cp-passos strong, #custo-processo .cp-passos span { display:block; }
        #custo-processo .cp-passos span { margin-top:.25rem; }
        #custo-processo .cp-intro { margin-bottom:1.25rem; }
        #custo-processo .cp-intro h2 { font-size:1.25rem; font-weight:700; color:var(--ui-text); }
        #custo-processo .cp-intro p, #custo-processo .cp-ajuda { font-size:14px; line-height:1.6; color:var(--ui-text-muted); margin-top:.5rem; }
        #custo-processo .cp-dica { padding:1rem; background:var(--ui-surface-muted); border:1px solid var(--ui-border); border-radius:4px; }
        #custo-processo .cp-nav { display:flex; justify-content:space-between; gap:1rem; margin-top:1.25rem; padding:1rem 0; }
        #custo-processo .cp-primario { background:var(--ui-action-solido); color:#fff; padding:.75rem 1.25rem; border-radius:4px; font-weight:600; }
        #custo-processo :is(input,select,button,summary) { min-height:44px; }
        #custo-processo :is(input,select,textarea,button,a,summary):focus-visible { outline:3px solid var(--ui-focus); outline-offset:3px; }
        #custo-processo [data-item] { padding:1rem; background:var(--ui-surface); }
        #custo-processo [data-i="detalhe"] { border-top:1px solid var(--ui-border); padding-top:.75rem; line-height:1.6; }
        #custo-processo .cp-item-topo { display:flex; flex-wrap:wrap; align-items:center; gap:.5rem; }
        #custo-processo .cp-item-topo [data-i="descricao"] { flex:1 1 200px; }
        #custo-processo aside { min-width:0; }
        @media(min-width:640px) {
            #custo-processo { padding-top:1rem; }
            #custo-processo .cp-cabecalho { padding:1rem 1.25rem; margin-bottom:.75rem; }
            #custo-processo .cp-cabecalho p { margin-top:.25rem; line-height:1.4; }
            #custo-processo .cp-passos { gap:.75rem; margin:.75rem 0 .5rem; }
            #custo-processo .cp-passos button { padding:.375rem 0; }
            #custo-processo .cp-passos span { margin-top:0; }
            #custo-processo .cp-intro { margin-bottom:.75rem; }
            #custo-processo .cp-nav--inferior { position:sticky; bottom:0; z-index:21; margin-top:1rem; padding:.5rem 1rem; background:var(--ui-surface); border:1px solid var(--ui-border-soft); box-shadow:0 -4px 16px #00000012; }
        }
        @media(max-width:639px) {
            #custo-processo .cp-passos { gap:.5rem; margin:.75rem 0; }
            #custo-processo .cp-passos button { padding:.5rem 0; }
            #custo-processo .cp-passos span, #custo-processo .cp-cabecalho p { display:none; }
            #custo-processo .cp-cabecalho { padding:.875rem 1rem; margin-bottom:.75rem; gap:.5rem; }
            #custo-processo .cp-cabecalho h1 { font-size:1.125rem; }
            #custo-processo .cp-intro { margin-bottom:.875rem; }
        }
    </style>
    <nav class="cp-passos" aria-label="Etapas do cálculo">
        <button type="button" data-passo="1" aria-current="step"><strong>1. Período</strong><span>Identifique o caso e a duração</span></button>
        <button type="button" data-passo="2"><strong>2. Custos</strong><span>Equipe, despesas e reembolsos</span></button>
        <button type="button" data-passo="3"><strong>3. Revisão</strong><span>Confira ou exporte</span></button>
    </nav>
    <div class="cp-intro" tabindex="-1" data-etapa-titulo>
        <p data-etapa-contador aria-live="polite">Etapa 1 de 3</p>
        <h2 data-etapa-heading>Por quanto tempo você vai atuar?</h2>
        <p data-etapa-descricao>Identifique o cálculo e estime a duração. Você poderá ajustar tudo depois.</p>
    </div>



    <div class="grid grid-cols-1 lg:grid-cols-3 gap-4 items-start">

        {{-- ─────────────── FORMULÁRIO ─────────────── --}}
        <div class="lg:col-span-2 space-y-4">

            {{-- Identificação --}}
            <section data-etapa="1" class="bg-white rounded border border-gray-300 overflow-hidden">
                <div class="bg-gray-50 px-4 py-2 border-b border-gray-200">
                    <span class="text-base font-semibold text-gray-900">Identificação</span>
                </div>
                <div class="p-4 grid grid-cols-1 sm:grid-cols-2 gap-3">
                    <div class="sm:col-span-2">
                        <label class="block text-sm font-semibold text-gray-600 mb-1">Nome do cálculo (opcional)</label>
                        <input type="text" data-campo="titulo" maxlength="255"
                               placeholder="Ex.: Reclamatória trabalhista — Cliente X"
                               class="auth-control w-full px-2 border border-gray-300 rounded text-sm focus:ring-1 focus:ring-gray-400 focus:border-gray-400">
                    </div>
                    <div>
                        <label class="block text-sm font-semibold text-gray-600 mb-1">Número do processo (opcional)</label>
                        <input type="text" data-campo="numero_processo" maxlength="255"
                               class="auth-control w-full px-2 border border-gray-300 rounded text-sm font-mono focus:ring-1 focus:ring-gray-400 focus:border-gray-400">
                    </div>
                    <div>
                        <label class="block text-sm font-semibold text-gray-600 mb-1">Cliente (opcional)</label>
                        <select data-campo="cliente_id"
                                class="auth-control w-full border border-gray-300 rounded text-sm focus:ring-1 focus:ring-gray-400 focus:border-gray-400">
                            <option value="">— Sem vínculo —</option>
                            @foreach($clientes as $cli)
                                <option value="{{ $cli['id'] }}">{{ $cli['nome'] }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="sm:col-span-2">
                        <label class="block text-sm font-semibold text-gray-600 mb-1">Descrição (opcional)</label>
                        <textarea data-campo="descricao" rows="2"
                                  placeholder="Tipo de ação, comarca, o que está em jogo."
                                  class="auth-control w-full px-2 py-1.5 border border-gray-300 rounded text-sm focus:ring-1 focus:ring-gray-400 focus:border-gray-400"></textarea>
                    </div>
                </div>
            </section>

            {{-- Período --}}
            <section data-etapa="1" class="bg-white rounded border border-gray-300 overflow-hidden">
                <div class="bg-gray-50 px-4 py-2 border-b border-gray-200">
                    <span class="text-base font-semibold text-gray-900">Período</span>
                </div>
                <div class="p-4">
                    <p class="text-sm text-gray-500 mb-3">
                        Comece pela duração estimada do trabalho. Dias úteis e semanas por mês só afetam custos
                        por hora com frequência diária ou semanal; ajuste conforme a rotina do escritório.
                    </p>
                    <div class="grid grid-cols-1 sm:grid-cols-3 gap-3">
                        <div>
                            <label class="block text-sm font-semibold text-gray-600 mb-1">Duração do processo (meses)</label>
                            <input type="number" min="1" max="{{ MotorCustoProcesso::DURACAO_MAXIMA_MESES }}" step="1" data-campo="duracao_meses"
                                   class="auth-control w-full px-2 border border-gray-300 rounded text-sm text-right font-mono focus:ring-1 focus:ring-gray-400 focus:border-gray-400">
                        </div>
                        <div>
                            <label class="block text-sm font-semibold text-gray-600 mb-1">Dias úteis por mês</label>
                            <input type="number" min="1" max="31" step="1" data-campo="dias_uteis_mes"
                                   class="auth-control w-full px-2 border border-gray-300 rounded text-sm text-right font-mono focus:ring-1 focus:ring-gray-400 focus:border-gray-400">
                        </div>
                        <div>
                            <label class="block text-sm font-semibold text-gray-600 mb-1">Semanas por mês</label>
                            <input type="text" inputmode="decimal" data-campo="semanas_mes"
                                   class="auth-control w-full px-2 border border-gray-300 rounded text-sm text-right font-mono focus:ring-1 focus:ring-gray-400 focus:border-gray-400">
                        </div>
                    </div>
                </div>
            </section>

            {{-- Catálogo de linhas sugeridas --}}
            <section data-etapa="2" hidden class="bg-white rounded border border-gray-300 overflow-hidden">
                <div class="bg-gray-50 px-4 py-2 border-b border-gray-200">
                    <span class="text-base font-semibold text-gray-900">Catálogo de custos</span>
                </div>
                <div class="p-4 space-y-2">
                    <p class="text-sm text-gray-500">
                        Clique para adicionar a linha já com o formato certo. <b>Nenhuma vem com valor</b> — quanto
                        custa cada coisa só você sabe.
                    </p>
                    @foreach($catalogo as $slug => $grupo)
                        <details class="border border-gray-200 rounded">
                            <summary class="cursor-pointer px-3 py-2 text-sm font-semibold text-gray-700 hover:bg-gray-50 list-none flex items-center justify-between">
                                <span>{{ $grupo['rotulo'] }}</span>
                                <span class="text-sm font-normal text-gray-500">{{ count($grupo['itens']) }}</span>
                            </summary>
                            <div class="px-3 pb-3 pt-1 border-t border-gray-100">
                                <p class="text-sm text-gray-500 mb-2">{{ $grupo['nota'] }}</p>
                                <div class="flex flex-wrap gap-1.5">
                                    @foreach($grupo['itens'] as $i => $item)
                                        <button type="button"
                                                data-acao="add-catalogo"
                                                data-categoria="{{ $slug }}"
                                                data-indice="{{ $i }}"
                                                class="text-sm text-gray-600 border border-gray-300 rounded px-2 py-1 hover:bg-gray-50 hover:border-gray-800">
                                            + {{ $item['descricao'] }}
                                        </button>
                                    @endforeach
                                </div>
                            </div>
                        </details>
                    @endforeach
                </div>
            </section>

            {{-- Linhas de custo --}}
            <section data-etapa="2" hidden class="bg-white rounded border border-gray-300 overflow-hidden">
                <div class="bg-gray-50 px-4 py-2 border-b border-gray-200 flex items-center justify-between">
                    <span class="text-base font-semibold text-gray-900">Linhas de custo</span>
                    <button type="button" data-acao="add-item"
                            class="text-sm text-gray-600 border border-gray-300 rounded px-2 py-1 hover:bg-gray-50">+ Linha em branco</button>
                </div>
                <div class="p-4">
                    <div data-lista="itens" class="space-y-2"></div>
                    <p data-el="itens-vazio" class="text-sm text-gray-500 text-center py-8">
                        Nenhuma linha ainda. Use o catálogo acima ou adicione uma linha em branco.
                    </p>
                </div>
            </section>

            <section data-etapa="3" hidden class="cp-dica">
                <h2 class="text-base font-semibold text-gray-900">Entenda o resultado</h2>
                <p class="cp-ajuda"><strong>Custo total:</strong> tudo que será gasto no período, incluindo despesas reembolsáveis.</p>
                <p class="cp-ajuda"><strong>Custo líquido:</strong> total menos o que você marcou como reembolsável pelo cliente.</p>
                <p class="cp-ajuda"><strong>Média mensal:</strong> uma referência de planejamento. Veja no fluxo mensal quando cada custo acontece.</p>
                <button type="button" data-passo="2" class="auth-control mt-3 text-sm underline">Revisar os itens de custo</button>
            </section>
            {{-- Observações --}}
            <section data-etapa="3" hidden class="bg-white rounded border border-gray-300 overflow-hidden">
                <div class="bg-gray-50 px-4 py-2 border-b border-gray-200">
                    <span class="text-base font-semibold text-gray-900">Observações</span>
                </div>
                <div class="p-4">
                    <textarea data-campo="observacoes" rows="3"
                              placeholder="Premissas que você assumiu, o que ficou de fora, o que muda se o processo virar recurso."
                              class="auth-control w-full px-2 py-1.5 border border-gray-300 rounded text-sm focus:ring-1 focus:ring-gray-400 focus:border-gray-400"></textarea>
                </div>
            </section>
            <section data-etapa="3" hidden>
                @include('autenticado.custo-processo.partials.como-funciona')
            </section>
            <div class="cp-nav cp-nav--inferior">
                <button type="button" data-acao="anterior" hidden class="auth-control px-4 border border-gray-300 rounded text-sm">Voltar uma etapa</button>
                <button type="button" data-acao="proximo" class="cp-primario">Continuar para custos →</button>
                <button type="button" data-acao="salvar" hidden class="cp-primario">Salvar agora</button>
            </div>
        </div>

        {{-- ─────────────── RESUMO ─────────────── --}}
        <aside class="lg:sticky lg:top-4 space-y-4">
            <section class="bg-white rounded border border-gray-300 overflow-hidden">
                <div class="bg-gray-50 px-4 py-2 border-b border-gray-200 flex items-center justify-between">
                    <span class="text-base font-semibold text-gray-900">Custo estimado</span>
                    <span data-el="calculando" class="hidden text-sm text-gray-500">calculando…</span>
                </div>

                <div data-el="avisos" class="hidden px-4 py-2 border-b border-gray-200 space-y-1"></div>

                <div class="p-4">
                    <span class="block text-sm font-semibold text-gray-600">Custo total no período</span>
                    <span data-el="total" class="block text-2xl font-bold text-gray-900 font-mono">R$&nbsp;0,00</span>
                    <span data-el="periodo" class="block text-sm text-gray-500 mt-0.5"></span>

                    <dl data-el="totais" class="space-y-1.5 text-sm mt-4 pt-3 border-t border-gray-200"></dl>
                </div>

                <div data-etapa="3" hidden class="px-4 py-3 border-t border-gray-200 flex items-center gap-2">
                    <button type="button" data-acao="exportar-pdf"
                            class="auth-control flex-1 inline-flex items-center justify-center px-3 bg-white border border-gray-300 text-gray-600 hover:bg-gray-50 rounded text-sm">
                        PDF
                    </button>
                    <button type="button" data-acao="exportar-excel"
                            class="auth-control flex-1 inline-flex items-center justify-center px-3 bg-white border border-gray-300 text-gray-600 hover:bg-gray-50 rounded text-sm">
                        Excel
                    </button>
                </div>
            </section>

            <section data-etapa="3" hidden class="bg-white rounded border border-gray-300 overflow-hidden">
                <div class="bg-gray-50 px-4 py-2 border-b border-gray-200">
                    <span class="text-base font-semibold text-gray-900">Por categoria</span>
                </div>
                <div data-el="categorias" class="p-4 space-y-2"></div>
            </section>

            <section data-etapa="3" hidden class="bg-white rounded border border-gray-300 overflow-hidden">
                <div class="bg-gray-50 px-4 py-2 border-b border-gray-200">
                    <span class="text-base font-semibold text-gray-900">Fluxo mensal</span>
                </div>
                <div class="max-h-72 overflow-y-auto">
                    <table class="min-w-full text-sm">
                        <thead>
                            <tr class="border-b border-gray-300">
                                <th class="px-3 py-2 text-left text-sm font-semibold text-gray-600 bg-gray-50">Mês</th>
                                <th class="px-3 py-2 text-right text-sm font-semibold text-gray-600 bg-gray-50">No mês</th>
                                <th class="px-3 py-2 text-right text-sm font-semibold text-gray-600 bg-gray-50">Acumulado</th>
                            </tr>
                        </thead>
                        <tbody data-el="fluxo" class="divide-y divide-gray-100"></tbody>
                    </table>
                </div>
            </section>
        </aside>
    </div>

    {{-- Template da linha de custo (fora do fluxo; o JS clona).
         Card em vez de <tr>: são 11 campos por linha e uma tabela com 11 colunas
         não cabe em nenhum viewport sem virar rolagem horizontal ilegível. --}}
    <template id="tpl-item">
        <div data-item class="border border-gray-300 rounded p-3 space-y-2">

            <div class="cp-item-topo">
                <select data-i="categoria" aria-label="Categoria"
                        class="border border-gray-300 rounded text-sm py-1 w-32 shrink-0">
                    @foreach($categorias as $valor => $rotulo)
                        <option value="{{ $valor }}">{{ $rotulo }}</option>
                    @endforeach
                </select>
                <input type="text" data-i="descricao" maxlength="255" placeholder="Descrição do custo" aria-label="Descrição"
                       class="auth-control flex-1 min-w-0 px-2 border border-gray-300 rounded text-sm focus:ring-1 focus:ring-gray-400 focus:border-gray-400">
                <span data-i="total" class="text-sm font-semibold text-gray-900 font-mono whitespace-nowrap pt-1.5">R$&nbsp;0,00</span>
                <button type="button" data-acao="del-item" class="text-gray-500 hover:text-red-600 pt-1" aria-label="Remover linha">✕</button>
            </div>

            <div class="grid grid-cols-2 sm:grid-cols-5 gap-2">
                <div>
                    <label class="block text-sm text-gray-500 mb-1">Tipo</label>
                    <select data-i="tipo" class="w-full border border-gray-300 rounded text-sm py-1">
                        @foreach($tipos as $valor => $rotulo)
                            <option value="{{ $valor }}">{{ $rotulo }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label data-i="rotulo-quantidade" class="block text-sm text-gray-500 mb-1">Qtd.</label>
                    <input type="text" inputmode="decimal" data-i="quantidade"
                           class="w-full border border-gray-300 rounded text-sm py-1 px-1.5 text-right font-mono">
                </div>
                <div data-i="wrap-horas">
                    <label class="block text-sm text-gray-500 mb-1">Horas</label>
                    <input type="text" inputmode="decimal" data-i="horas"
                           class="w-full border border-gray-300 rounded text-sm py-1 px-1.5 text-right font-mono">
                </div>
                <div data-i="wrap-frequencia">
                    <label class="block text-sm text-gray-500 mb-1">Frequência</label>
                    <select data-i="frequencia" class="w-full border border-gray-300 rounded text-sm py-1">
                        @foreach($frequencias as $valor => $rotulo)
                            <option value="{{ $valor }}">{{ ucfirst($rotulo) }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label data-i="rotulo-valor" class="block text-sm text-gray-500 mb-1">Valor</label>
                    <input type="text" inputmode="numeric" data-i="valor_unit" placeholder="0,00"
                           class="w-full border border-gray-300 rounded text-sm py-1 px-1.5 text-right font-mono">
                </div>
            </div>

            <p class="cp-ajuda" data-i="ajuda-tipo"></p>
            <details class="cp-dica">
                <summary class="text-sm font-semibold text-gray-700 cursor-pointer">Período deste item, participação e reembolso</summary>
                <p class="cp-ajuda">Use 100% se todo o custo pertence a este processo. Marque reembolso apenas quando o cliente devolver essa despesa.</p>
            <div class="grid grid-cols-2 sm:grid-cols-4 gap-2 items-end">
                <div>
                    <label class="block text-sm text-gray-500 mb-1">Mês de início</label>
                    <input type="number" min="1" step="1" data-i="mes_inicio"
                           class="w-full border border-gray-300 rounded text-sm py-1 px-1.5 text-right font-mono">
                </div>
                <div data-i="wrap-meses">
                    <label class="block text-sm text-gray-500 mb-1">Duração (meses)</label>
                    <input type="number" min="1" step="1" data-i="meses" placeholder="até o fim"
                           class="w-full border border-gray-300 rounded text-sm py-1 px-1.5 text-right font-mono">
                </div>
                <div>
                    <label class="block text-sm text-gray-500 mb-1">Parcela deste processo (%)</label>
                    <input type="text" inputmode="decimal" data-i="alocacao_pct"
                           class="w-full border border-gray-300 rounded text-sm py-1 px-1.5 text-right font-mono">
                </div>
                <label class="flex items-center gap-1.5 text-sm text-gray-600 pb-1">
                    <input type="checkbox" data-i="reembolsavel"> Reembolsável
                </label>
            </div>

            </details>

            {{-- Memória da linha: a multiplicação por extenso, do próprio motor.
                 É o que permite conferir sem refazer a conta. --}}
            <div data-i="detalhe" class="text-sm text-gray-500 font-mono"></div>
        </div>
    </template>
</div>
</div>

<script src="/js/calculo-autosave.js?v={{ filemtime(public_path('js/calculo-autosave.js')) }}"></script>
<script src="/js/custo-processo.js?v={{ @filemtime(public_path('js/custo-processo.js')) ?: 1 }}"></script>
