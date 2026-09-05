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
     data-salvo="{{ $calculo?->id ?? '' }}"
     data-url-previa="{{ route('app.custo-processo.previa') }}"
     data-url-pdf="{{ route('app.custo-processo.exportar.pdf') }}"
     data-url-excel="{{ route('app.custo-processo.exportar.excel') }}">

    {{-- Estado inicial em <script type="application/json">: `@json` com array
         aninhado dentro de atributo Blade já gerou PHP inválido neste repo. --}}
    <script type="application/json" id="custo-estado">{!! json_encode($estado, JSON_UNESCAPED_UNICODE | JSON_HEX_APOS | JSON_HEX_QUOT) !!}</script>
    <script type="application/json" id="custo-memoria">{!! json_encode($memoria, JSON_UNESCAPED_UNICODE | JSON_HEX_APOS | JSON_HEX_QUOT) !!}</script>
    <script type="application/json" id="custo-catalogo">{!! json_encode($catalogo, JSON_UNESCAPED_UNICODE | JSON_HEX_APOS | JSON_HEX_QUOT) !!}</script>

    <div class="flex flex-wrap items-end justify-between gap-3 mb-4">
        <div>
            <h1 class="text-lg sm:text-xl font-bold text-gray-900 uppercase tracking-wide">
                {{ $calculo ? 'Custo de processo' : 'Novo cálculo de custo de processo' }}
            </h1>
            <p class="text-xs text-gray-500">
                O total é recalculado ao vivo. Salvar é opcional — use para reabrir e reexportar depois.
            </p>
        </div>
        <div class="flex items-center gap-2">
            {{-- Volta para a listagem única, não para o prefixo desta calculadora:
                 aquele virou redirect e custaria um salto extra. --}}
            <a href="/app/calculos" data-link
               class="auth-control inline-flex items-center px-3 bg-white border border-gray-300 text-gray-600 hover:bg-gray-50 rounded text-sm">
                Voltar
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
            <button type="button" data-acao="salvar"
                    class="auth-control inline-flex items-center px-4 bg-gray-800 text-white hover:bg-gray-700 rounded text-sm font-medium">
                {{ $calculo ? 'Salvar alterações' : 'Salvar cálculo' }}
            </button>
        </div>
    </div>

    @if(session('success'))
        <div class="mb-4 rounded border px-4 py-2 text-sm"
             style="background-color: var(--ui-tint-green-bg); border-color: var(--ui-tint-green-border); color: var(--ui-tint-green-text);">{{ session('success') }}</div>
    @endif

    <div id="custo-erros" class="mb-4 hidden rounded border px-4 py-2 text-sm"
         style="background-color: var(--ui-tint-red-bg); border-color: var(--ui-tint-red-border); color: var(--ui-tint-red-text);"></div>

    {{-- "Como funciona" vive na CALCULADORA, não na listagem: é aqui que a
         pessoa está fazendo a conta e precisa conferir a regra. Cada calculadora
         tem o seu — este bloco descreve só o custo de processo. --}}
    @include('autenticado.custo-processo.partials.como-funciona')

    <div class="grid grid-cols-1 lg:grid-cols-3 gap-4 items-start">

        {{-- ─────────────── FORMULÁRIO ─────────────── --}}
        <div class="lg:col-span-2 space-y-4">

            {{-- Identificação --}}
            <section class="bg-white rounded border border-gray-300 overflow-hidden">
                <div class="bg-gray-50 px-4 py-2 border-b border-gray-200">
                    <span class="text-[10px] font-semibold text-gray-500 uppercase tracking-widest">Identificação</span>
                </div>
                <div class="p-4 grid grid-cols-1 sm:grid-cols-2 gap-3">
                    <div class="sm:col-span-2">
                        <label class="block text-[10px] font-semibold text-gray-400 uppercase tracking-wide mb-1">Título</label>
                        <input type="text" data-campo="titulo" maxlength="255"
                               placeholder="Ex.: Reclamatória trabalhista — Cliente X"
                               class="auth-control w-full px-2 border border-gray-300 rounded text-sm focus:ring-1 focus:ring-gray-400 focus:border-gray-400">
                    </div>
                    <div>
                        <label class="block text-[10px] font-semibold text-gray-400 uppercase tracking-wide mb-1">Número do processo (opcional)</label>
                        <input type="text" data-campo="numero_processo" maxlength="255"
                               class="auth-control w-full px-2 border border-gray-300 rounded text-sm font-mono focus:ring-1 focus:ring-gray-400 focus:border-gray-400">
                    </div>
                    <div>
                        <label class="block text-[10px] font-semibold text-gray-400 uppercase tracking-wide mb-1">Cliente (opcional)</label>
                        <select data-campo="cliente_id"
                                class="auth-control w-full border border-gray-300 rounded text-sm focus:ring-1 focus:ring-gray-400 focus:border-gray-400">
                            <option value="">— Sem vínculo —</option>
                            @foreach($clientes as $cli)
                                <option value="{{ $cli['id'] }}">{{ $cli['nome'] }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="sm:col-span-2">
                        <label class="block text-[10px] font-semibold text-gray-400 uppercase tracking-wide mb-1">Descrição (opcional)</label>
                        <textarea data-campo="descricao" rows="2"
                                  placeholder="Tipo de ação, comarca, o que está em jogo."
                                  class="auth-control w-full px-2 py-1.5 border border-gray-300 rounded text-sm focus:ring-1 focus:ring-gray-400 focus:border-gray-400"></textarea>
                    </div>
                </div>
            </section>

            {{-- Período --}}
            <section class="bg-white rounded border border-gray-300 overflow-hidden">
                <div class="bg-gray-50 px-4 py-2 border-b border-gray-200">
                    <span class="text-[10px] font-semibold text-gray-500 uppercase tracking-widest">Período</span>
                </div>
                <div class="p-4">
                    <p class="text-[11px] text-gray-500 mb-3">
                        Os dois multiplicadores ficam à vista porque são <b>premissa, não regra</b>: são eles que
                        convertem horas por dia ou por semana em horas no mês. Se sua banca conta diferente, troque.
                    </p>
                    <div class="grid grid-cols-1 sm:grid-cols-3 gap-3">
                        <div>
                            <label class="block text-[10px] font-semibold text-gray-400 uppercase tracking-wide mb-1">Duração do processo (meses)</label>
                            <input type="number" min="1" max="{{ MotorCustoProcesso::DURACAO_MAXIMA_MESES }}" step="1" data-campo="duracao_meses"
                                   class="auth-control w-full px-2 border border-gray-300 rounded text-sm text-right font-mono focus:ring-1 focus:ring-gray-400 focus:border-gray-400">
                        </div>
                        <div>
                            <label class="block text-[10px] font-semibold text-gray-400 uppercase tracking-wide mb-1">Dias úteis por mês</label>
                            <input type="number" min="1" max="31" step="1" data-campo="dias_uteis_mes"
                                   class="auth-control w-full px-2 border border-gray-300 rounded text-sm text-right font-mono focus:ring-1 focus:ring-gray-400 focus:border-gray-400">
                        </div>
                        <div>
                            <label class="block text-[10px] font-semibold text-gray-400 uppercase tracking-wide mb-1">Semanas por mês</label>
                            <input type="text" inputmode="decimal" data-campo="semanas_mes"
                                   class="auth-control w-full px-2 border border-gray-300 rounded text-sm text-right font-mono focus:ring-1 focus:ring-gray-400 focus:border-gray-400">
                        </div>
                    </div>
                </div>
            </section>

            {{-- Catálogo de linhas sugeridas --}}
            <section class="bg-white rounded border border-gray-300 overflow-hidden">
                <div class="bg-gray-50 px-4 py-2 border-b border-gray-200">
                    <span class="text-[10px] font-semibold text-gray-500 uppercase tracking-widest">Catálogo de custos</span>
                </div>
                <div class="p-4 space-y-2">
                    <p class="text-[11px] text-gray-500">
                        Clique para adicionar a linha já com o formato certo. <b>Nenhuma vem com valor</b> — quanto
                        custa cada coisa só você sabe.
                    </p>
                    @foreach($catalogo as $slug => $grupo)
                        <details class="border border-gray-200 rounded">
                            <summary class="cursor-pointer px-3 py-2 text-xs font-semibold text-gray-700 hover:bg-gray-50 list-none flex items-center justify-between">
                                <span>{{ $grupo['rotulo'] }}</span>
                                <span class="text-[10px] font-normal text-gray-400">{{ count($grupo['itens']) }}</span>
                            </summary>
                            <div class="px-3 pb-3 pt-1 border-t border-gray-100">
                                <p class="text-[11px] text-gray-500 mb-2">{{ $grupo['nota'] }}</p>
                                <div class="flex flex-wrap gap-1.5">
                                    @foreach($grupo['itens'] as $i => $item)
                                        <button type="button"
                                                data-acao="add-catalogo"
                                                data-categoria="{{ $slug }}"
                                                data-indice="{{ $i }}"
                                                class="text-[11px] text-gray-600 border border-gray-300 rounded px-2 py-1 hover:bg-gray-50 hover:border-gray-800">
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
            <section class="bg-white rounded border border-gray-300 overflow-hidden">
                <div class="bg-gray-50 px-4 py-2 border-b border-gray-200 flex items-center justify-between">
                    <span class="text-[10px] font-semibold text-gray-500 uppercase tracking-widest">Linhas de custo</span>
                    <button type="button" data-acao="add-item"
                            class="text-xs text-gray-600 border border-gray-300 rounded px-2 py-1 hover:bg-gray-50">+ Linha em branco</button>
                </div>
                <div class="p-4">
                    <div data-lista="itens" class="space-y-2"></div>
                    <p data-el="itens-vazio" class="text-xs text-gray-400 text-center py-8">
                        Nenhuma linha ainda. Use o catálogo acima ou adicione uma linha em branco.
                    </p>
                </div>
            </section>

            {{-- Observações --}}
            <section class="bg-white rounded border border-gray-300 overflow-hidden">
                <div class="bg-gray-50 px-4 py-2 border-b border-gray-200">
                    <span class="text-[10px] font-semibold text-gray-500 uppercase tracking-widest">Observações</span>
                </div>
                <div class="p-4">
                    <textarea data-campo="observacoes" rows="3"
                              placeholder="Premissas que você assumiu, o que ficou de fora, o que muda se o processo virar recurso."
                              class="auth-control w-full px-2 py-1.5 border border-gray-300 rounded text-sm focus:ring-1 focus:ring-gray-400 focus:border-gray-400"></textarea>
                </div>
            </section>
        </div>

        {{-- ─────────────── RESUMO ─────────────── --}}
        <aside class="lg:sticky lg:top-4 space-y-4">
            <section class="bg-white rounded border border-gray-300 overflow-hidden">
                <div class="bg-gray-50 px-4 py-2 border-b border-gray-200 flex items-center justify-between">
                    <span class="text-[10px] font-semibold text-gray-500 uppercase tracking-widest">Custo estimado</span>
                    <span data-el="calculando" class="hidden text-[10px] text-gray-400">calculando…</span>
                </div>

                <div data-el="avisos" class="hidden px-4 py-2 border-b border-gray-200 space-y-1"></div>

                <div class="p-4">
                    <span class="block text-[10px] font-semibold text-gray-400 uppercase tracking-wide">Custo total no período</span>
                    <span data-el="total" class="block text-2xl font-bold text-gray-900 font-mono">R$&nbsp;0,00</span>
                    <span data-el="periodo" class="block text-[11px] text-gray-500 mt-0.5"></span>

                    <dl data-el="totais" class="space-y-1.5 text-sm mt-4 pt-3 border-t border-gray-200"></dl>
                </div>

                <div class="px-4 py-3 border-t border-gray-200 flex items-center gap-2">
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

            <section class="bg-white rounded border border-gray-300 overflow-hidden">
                <div class="bg-gray-50 px-4 py-2 border-b border-gray-200">
                    <span class="text-[10px] font-semibold text-gray-500 uppercase tracking-widest">Por categoria</span>
                </div>
                <div data-el="categorias" class="p-4 space-y-2"></div>
            </section>

            <section class="bg-white rounded border border-gray-300 overflow-hidden">
                <div class="bg-gray-50 px-4 py-2 border-b border-gray-200">
                    <span class="text-[10px] font-semibold text-gray-500 uppercase tracking-widest">Fluxo mensal</span>
                </div>
                <div class="max-h-72 overflow-y-auto">
                    <table class="min-w-full text-xs">
                        <thead>
                            <tr class="border-b border-gray-300">
                                <th class="px-3 py-2 text-left text-[10px] font-semibold text-gray-400 uppercase tracking-wide bg-gray-50">Mês</th>
                                <th class="px-3 py-2 text-right text-[10px] font-semibold text-gray-400 uppercase tracking-wide bg-gray-50">No mês</th>
                                <th class="px-3 py-2 text-right text-[10px] font-semibold text-gray-400 uppercase tracking-wide bg-gray-50">Acumulado</th>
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

            <div class="flex items-start gap-2">
                <select data-i="categoria" aria-label="Categoria"
                        class="border border-gray-300 rounded text-xs py-1 w-32 shrink-0">
                    @foreach($categorias as $valor => $rotulo)
                        <option value="{{ $valor }}">{{ $rotulo }}</option>
                    @endforeach
                </select>
                <input type="text" data-i="descricao" maxlength="255" placeholder="Descrição do custo" aria-label="Descrição"
                       class="auth-control flex-1 min-w-0 px-2 border border-gray-300 rounded text-sm focus:ring-1 focus:ring-gray-400 focus:border-gray-400">
                <span data-i="total" class="text-sm font-semibold text-gray-900 font-mono whitespace-nowrap pt-1.5">R$&nbsp;0,00</span>
                <button type="button" data-acao="del-item" class="text-gray-400 hover:text-red-600 pt-1" aria-label="Remover linha">✕</button>
            </div>

            <div class="grid grid-cols-2 sm:grid-cols-5 gap-2">
                <div>
                    <label class="block text-[10px] text-gray-400 uppercase tracking-wide mb-1">Tipo</label>
                    <select data-i="tipo" class="w-full border border-gray-300 rounded text-xs py-1">
                        @foreach($tipos as $valor => $rotulo)
                            <option value="{{ $valor }}">{{ $rotulo }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label data-i="rotulo-quantidade" class="block text-[10px] text-gray-400 uppercase tracking-wide mb-1">Qtd.</label>
                    <input type="text" inputmode="decimal" data-i="quantidade"
                           class="w-full border border-gray-300 rounded text-xs py-1 px-1.5 text-right font-mono">
                </div>
                <div data-i="wrap-horas">
                    <label class="block text-[10px] text-gray-400 uppercase tracking-wide mb-1">Horas</label>
                    <input type="text" inputmode="decimal" data-i="horas"
                           class="w-full border border-gray-300 rounded text-xs py-1 px-1.5 text-right font-mono">
                </div>
                <div data-i="wrap-frequencia">
                    <label class="block text-[10px] text-gray-400 uppercase tracking-wide mb-1">Frequência</label>
                    <select data-i="frequencia" class="w-full border border-gray-300 rounded text-xs py-1">
                        @foreach($frequencias as $valor => $rotulo)
                            <option value="{{ $valor }}">{{ ucfirst($rotulo) }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label data-i="rotulo-valor" class="block text-[10px] text-gray-400 uppercase tracking-wide mb-1">Valor</label>
                    <input type="text" inputmode="numeric" data-i="valor_unit" placeholder="0,00"
                           class="w-full border border-gray-300 rounded text-xs py-1 px-1.5 text-right font-mono">
                </div>
            </div>

            <div class="grid grid-cols-2 sm:grid-cols-4 gap-2 items-end">
                <div>
                    <label class="block text-[10px] text-gray-400 uppercase tracking-wide mb-1">Mês de início</label>
                    <input type="number" min="1" step="1" data-i="mes_inicio"
                           class="w-full border border-gray-300 rounded text-xs py-1 px-1.5 text-right font-mono">
                </div>
                <div data-i="wrap-meses">
                    <label class="block text-[10px] text-gray-400 uppercase tracking-wide mb-1">Duração (meses)</label>
                    <input type="number" min="1" step="1" data-i="meses" placeholder="até o fim"
                           class="w-full border border-gray-300 rounded text-xs py-1 px-1.5 text-right font-mono">
                </div>
                <div>
                    <label class="block text-[10px] text-gray-400 uppercase tracking-wide mb-1">Alocação %</label>
                    <input type="text" inputmode="decimal" data-i="alocacao_pct"
                           class="w-full border border-gray-300 rounded text-xs py-1 px-1.5 text-right font-mono">
                </div>
                <label class="flex items-center gap-1.5 text-xs text-gray-600 pb-1">
                    <input type="checkbox" data-i="reembolsavel"> Reembolsável
                </label>
            </div>

            {{-- Memória da linha: a multiplicação por extenso, do próprio motor.
                 É o que permite conferir sem refazer a conta. --}}
            <div data-i="detalhe" class="text-[11px] text-gray-500 font-mono"></div>
        </div>
    </template>
</div>
</div>

<script src="/js/custo-processo.js?v={{ @filemtime(public_path('js/custo-processo.js')) ?: 1 }}"></script>
