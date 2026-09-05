@php
    // Fonte única dos rótulos de índice — espelha os slugs de RepositorioIndices.
    $indices = [
        'ipca' => 'IPCA', 'ipcae' => 'IPCA-E', 'inpc' => 'INPC', 'igpm' => 'IGP-M',
        'igpdi' => 'IGP-DI', 'inccdi' => 'INCC-DI', 'selic' => 'SELIC',
        'poupanca' => 'Poupança', 'tr' => 'TR', 'cdi' => 'CDI', 'tjlp' => 'TJLP',
    ];

    $regimes = [
        'taxa_legal' => ['Taxa Legal (Lei 14.905)', 'IPCA + juros SELIC−IPCA. Padrão legal desde 30/08/2024.'],
        'tema810' => ['IPCA-E + 1% a.m. (Tema 810)', 'Fazenda Pública / períodos anteriores. STF RE 870.947.'],
        'selic_pura' => ['SELIC pura', 'SELIC acumulada — correção e juros já embutidos.'],
        'personalizado' => ['Personalizado', 'Índice e juros por fase, conforme contrato ou sentença.'],
    ];

    $presetsReu = [
        'particular' => ['Particular', 'Índice da sentença + 1% a.m.; SELIC única desde 09/12/2021 (EC 113).'],
        'fazenda' => ['Fazenda Pública', 'TR → IPCA-E (Tema 810) com juros da poupança; SELIC única desde 09/12/2021.'],
    ];

    $tiposLancamento = [
        'debito' => 'Débito',
        'credito' => 'Crédito',
        'custas' => 'Custas',
        'despesas' => 'Despesas',
    ];
@endphp

<div class="min-h-screen bg-gray-100">
{{-- Largura TOTAL do shell: com a sidebar retrátil, o espaço que ela devolve ao recolher
     tem que virar conteúdo, não margem morta. O respiro fica no padding. --}}
<div class="w-full px-4 sm:px-6 lg:px-8 py-4 sm:py-8"
     id="calc-judicial"
     data-salvo="{{ $calculo?->id ?? '' }}"
     data-url-previa="{{ route('app.atualizacao-judicial.previa') }}"
     data-url-pdf="{{ route('app.atualizacao-judicial.exportar.pdf') }}"
     data-url-excel="{{ route('app.atualizacao-judicial.exportar.excel') }}">

    {{-- Estado inicial e presets em <script type="application/json">: `@json` com array
         aninhado dentro de atributo Blade já gerou PHP inválido neste repo. --}}
    <script type="application/json" id="calc-estado">{!! json_encode($estado, JSON_UNESCAPED_UNICODE | JSON_HEX_APOS | JSON_HEX_QUOT) !!}</script>
    <script type="application/json" id="calc-presets">{!! json_encode($presets, JSON_UNESCAPED_UNICODE | JSON_HEX_APOS | JSON_HEX_QUOT) !!}</script>
    <script type="application/json" id="calc-memoria">{!! json_encode($memoria, JSON_UNESCAPED_UNICODE | JSON_HEX_APOS | JSON_HEX_QUOT) !!}</script>

    <div class="flex flex-wrap items-end justify-between gap-3 mb-4">
        <div>
            <h1 class="text-lg sm:text-xl font-bold text-gray-900 uppercase tracking-wide">
                {{ $calculo ? 'Atualização de débito judicial' : 'Nova atualização de débito judicial' }}
            </h1>
            <p class="text-xs text-gray-500">
                Os valores são recalculados ao vivo. Salvar é opcional — use para reabrir e reexportar depois.
            </p>
            {{-- Caminho inverso do botão "Atualizar este valor" do processo: o cálculo aponta de
                 volta para o feito no acervo. Sem isto o vínculo é de mão única — dá para chegar
                 aqui pelo processo, mas não para voltar ao processo a partir da conta.
                 Ver docs/verticais/advocacia/feats/calculo-judicial-no-processo.md --}}
            @if(!empty($processoVinculado))
                <p class="text-xs text-gray-600 mt-1">
                    Processo no seu acervo:
                    <a href="{{ route('app.processos.show', $processoVinculado['id']) }}" data-link
                       class="font-mono font-medium text-gray-900 hover:underline">{{ $processoVinculado['numero'] }}</a>
                </p>
            @endif
        </div>
        <div class="flex items-center gap-2">
            {{-- Volta para a listagem única, não para o prefixo desta calculadora:
                 aquele virou redirect e custaria um salto extra. --}}
            <a href="/app/calculos" data-link
               class="auth-control inline-flex items-center px-3 bg-white border border-gray-300 text-gray-600 hover:bg-gray-50 rounded text-sm">
                Voltar
            </a>
            @if($calculo)
                <form method="POST" action="{{ route('app.atualizacao-judicial.destroy', $calculo->id) }}"
                      onsubmit="return confirm('Excluir este cálculo?')">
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

    <div id="calc-erros" class="mb-4 hidden rounded border px-4 py-2 text-sm"
         style="background-color: var(--ui-tint-red-bg); border-color: var(--ui-tint-red-border); color: var(--ui-tint-red-text);"></div>

    {{-- "Como funciona" vive na CALCULADORA, não na listagem: é aqui que a
         pessoa está fazendo a conta e precisa conferir a regra. Cada calculadora
         tem o seu — este bloco descreve só a atualização de débito. --}}
    @include('autenticado.atualizacao-judicial.partials.como-funciona')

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
                               placeholder="Ex.: Execução de sentença — ação de cobrança"
                               class="auth-control w-full px-2 border border-gray-300 rounded text-sm focus:ring-1 focus:ring-gray-400 focus:border-gray-400">
                    </div>
                    <div>
                        <label class="block text-[10px] font-semibold text-gray-400 uppercase tracking-wide mb-1">Parte autora</label>
                        <input type="text" data-campo="parte_autora" maxlength="255"
                               class="auth-control w-full px-2 border border-gray-300 rounded text-sm focus:ring-1 focus:ring-gray-400 focus:border-gray-400">
                    </div>
                    <div>
                        <label class="block text-[10px] font-semibold text-gray-400 uppercase tracking-wide mb-1">Parte ré</label>
                        <input type="text" data-campo="parte_re" maxlength="255"
                               class="auth-control w-full px-2 border border-gray-300 rounded text-sm focus:ring-1 focus:ring-gray-400 focus:border-gray-400">
                    </div>
                    <div>
                        <label class="block text-[10px] font-semibold text-gray-400 uppercase tracking-wide mb-1">Número do processo</label>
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
                </div>
            </section>

            {{-- Regime --}}
            <section class="bg-white rounded border border-gray-300 overflow-hidden">
                <div class="bg-gray-50 px-4 py-2 border-b border-gray-200">
                    <span class="text-[10px] font-semibold text-gray-500 uppercase tracking-widest">Regime de correção</span>
                </div>
                <div class="p-4 space-y-3">
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-2">
                        @foreach($regimes as $slug => [$rotulo, $nota])
                            <label class="flex items-start gap-2 border border-gray-300 rounded px-3 py-2 cursor-pointer hover:bg-gray-50"
                                   data-regime-opt="{{ $slug }}">
                                <input type="radio" name="regime" value="{{ $slug }}" data-campo="regime" class="mt-0.5">
                                <span>
                                    <span class="block text-sm font-medium text-gray-900">{{ $rotulo }}</span>
                                    <span class="block text-[11px] text-gray-500">{{ $nota }}</span>
                                </span>
                            </label>
                        @endforeach
                    </div>

                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-3 pt-1">
                        <div>
                            <label class="block text-[10px] font-semibold text-gray-400 uppercase tracking-wide mb-1">Corrigir até</label>
                            <input type="date" data-campo="data_correcao"
                                   class="auth-control w-full px-2 border border-gray-300 rounded text-sm focus:ring-1 focus:ring-gray-400 focus:border-gray-400">
                        </div>
                    </div>

                    {{-- Presets de sentença: preenchem a timeline de fases com os marcos legais
                         vindos do backend (PresetSentenca é a fonte única das datas). --}}
                    <div class="pt-2 border-t border-gray-200">
                        <span class="block text-[10px] font-semibold text-gray-400 uppercase tracking-wide mb-2">
                            Preencher pelas fases da sentença — contra quem é a ação?
                        </span>
                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-2">
                            @foreach($presetsReu as $chave => [$rotulo, $nota])
                                <button type="button" data-preset="{{ $chave }}"
                                        class="text-left border border-gray-300 rounded px-3 py-2 hover:bg-gray-50">
                                    <span class="block text-sm font-medium text-gray-900">{{ $rotulo }}</span>
                                    <span class="block text-[11px] text-gray-500">{{ $nota }}</span>
                                </button>
                            @endforeach
                        </div>
                    </div>

                    {{-- Timeline de fases — só faz sentido no regime personalizado. --}}
                    <div data-bloco="fases" class="hidden pt-2 border-t border-gray-200">
                        <div class="flex items-center justify-between mb-2">
                            <span class="text-[10px] font-semibold text-gray-400 uppercase tracking-wide">Fases da correção</span>
                            <button type="button" data-acao="add-fase"
                                    class="text-xs text-gray-600 border border-gray-300 rounded px-2 py-1 hover:bg-gray-50">+ Fase</button>
                        </div>
                        <p class="text-[11px] text-gray-500 mb-2">
                            A 1ª fase é aberta (vale desde a data de cada lançamento). Da 2ª em diante a data de
                            início é obrigatória e deve ser crescente.
                        </p>
                        <div data-lista="fases" class="space-y-2"></div>
                    </div>
                </div>
            </section>

            {{-- Lançamentos --}}
            <section class="bg-white rounded border border-gray-300 overflow-hidden">
                <div class="bg-gray-50 px-4 py-2 border-b border-gray-200 flex items-center justify-between">
                    <span class="text-[10px] font-semibold text-gray-500 uppercase tracking-widest">Lançamentos</span>
                    <button type="button" data-acao="add-lancamento"
                            class="text-xs text-gray-600 border border-gray-300 rounded px-2 py-1 hover:bg-gray-50">+ Lançamento</button>
                </div>
                <div class="p-4">
                    <p class="text-[11px] text-gray-500 mb-2">
                        <b>Data base</b> é de quando o valor é corrigido; <b>juros desde</b> é quando os juros passam
                        a correr (citação, evento danoso) — são independentes. Custas e despesas só corrigem, não rendem juros.
                    </p>
                    <div class="overflow-x-auto">
                        <table class="min-w-full text-sm">
                            <thead>
                                <tr class="border-b border-gray-300">
                                    <th class="px-2 py-2 text-left text-[10px] font-semibold text-gray-400 uppercase tracking-wide bg-gray-50">Tipo</th>
                                    <th class="px-2 py-2 text-left text-[10px] font-semibold text-gray-400 uppercase tracking-wide bg-gray-50">Descrição</th>
                                    <th class="px-2 py-2 text-right text-[10px] font-semibold text-gray-400 uppercase tracking-wide bg-gray-50">Valor</th>
                                    <th class="px-2 py-2 text-left text-[10px] font-semibold text-gray-400 uppercase tracking-wide bg-gray-50">Data base</th>
                                    <th class="px-2 py-2 text-left text-[10px] font-semibold text-gray-400 uppercase tracking-wide bg-gray-50">Juros desde</th>
                                    <th class="px-2 py-2 bg-gray-50"></th>
                                </tr>
                            </thead>
                            <tbody data-lista="lancamentos" class="divide-y divide-gray-100"></tbody>
                        </table>
                    </div>
                </div>
            </section>

            {{-- Multa e honorários --}}
            <section class="bg-white rounded border border-gray-300 overflow-hidden">
                <div class="bg-gray-50 px-4 py-2 border-b border-gray-200">
                    <span class="text-[10px] font-semibold text-gray-500 uppercase tracking-widest">Multa e honorários</span>
                </div>
                <div class="p-4 space-y-4">
                    <div class="grid grid-cols-1 sm:grid-cols-3 gap-3 items-end">
                        <div>
                            <label class="block text-[10px] font-semibold text-gray-400 uppercase tracking-wide mb-1">Multa (%)</label>
                            <input type="text" inputmode="decimal" data-campo="multa_pct" placeholder="0"
                                   class="auth-control w-full px-2 border border-gray-300 rounded text-sm focus:ring-1 focus:ring-gray-400 focus:border-gray-400">
                        </div>
                        <label class="flex items-center gap-2 text-sm text-gray-700 sm:col-span-2">
                            <input type="checkbox" data-campo="multa_sobre_juros">
                            Multa incide sobre o principal <b>com</b> juros
                        </label>
                    </div>

                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-4 pt-2 border-t border-gray-200">
                        {{-- Sucumbenciais e contratados são independentes: nunca um entra na base do outro. --}}
                        @foreach(['sucumbenciais' => 'Honorários sucumbenciais', 'contratados' => 'Honorários contratados'] as $verba => $rotulo)
                            <div>
                                <span class="block text-[10px] font-semibold text-gray-400 uppercase tracking-wide mb-1">{{ $rotulo }}</span>
                                <div class="flex items-center gap-2 mb-2">
                                    <label class="flex items-center gap-1 text-xs text-gray-600">
                                        <input type="radio" name="tipo_{{ $verba }}" value="percentual" data-campo="tipo_{{ $verba }}"> %
                                    </label>
                                    <label class="flex items-center gap-1 text-xs text-gray-600">
                                        <input type="radio" name="tipo_{{ $verba }}" value="fixo" data-campo="tipo_{{ $verba }}"> Valor fixo
                                    </label>
                                </div>
                                <input type="text" inputmode="decimal" data-campo="pct_{{ $verba }}" placeholder="0"
                                       data-quando-tipo="percentual" data-verba="{{ $verba }}"
                                       class="auth-control w-full px-2 border border-gray-300 rounded text-sm focus:ring-1 focus:ring-gray-400 focus:border-gray-400">
                                <input type="text" inputmode="numeric" data-moeda="{{ $verba }}_fixo_cents" placeholder="0,00"
                                       data-quando-tipo="fixo" data-verba="{{ $verba }}"
                                       class="auth-control w-full px-2 border border-gray-300 rounded text-sm text-right font-mono hidden focus:ring-1 focus:ring-gray-400 focus:border-gray-400">
                            </div>
                        @endforeach
                    </div>

                    <label class="flex items-center gap-2 text-sm text-gray-700">
                        <input type="checkbox" data-campo="honorarios_sobre_multa">
                        Honorários incidem também sobre a multa
                    </label>
                </div>
            </section>
        </div>

        {{-- ─────────────── PRÉVIA ─────────────── --}}
        <aside class="lg:sticky lg:top-4 space-y-4">
            <section class="bg-white rounded border border-gray-300 overflow-hidden">
                <div class="bg-gray-50 px-4 py-2 border-b border-gray-200 flex items-center justify-between">
                    <span class="text-[10px] font-semibold text-gray-500 uppercase tracking-widest">Memória de cálculo</span>
                    <span data-el="calculando" class="hidden text-[10px] text-gray-400">calculando…</span>
                </div>

                <div data-el="avisos" class="hidden px-4 py-2 border-b border-gray-200 space-y-1"></div>

                <div class="p-4">
                    <div data-el="regime-label" class="text-[11px] text-gray-500 mb-3"></div>

                    <dl data-el="totais" class="space-y-1.5 text-sm"></dl>

                    <div class="mt-4 pt-3 border-t border-gray-200">
                        <span class="block text-[10px] font-semibold text-gray-400 uppercase tracking-wide mb-2">Honorários</span>
                        <dl data-el="honorarios" class="space-y-1.5 text-sm"></dl>
                    </div>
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
                    <span class="text-[10px] font-semibold text-gray-500 uppercase tracking-widest">Detalhe por lançamento</span>
                </div>
                <div class="overflow-x-auto">
                    <table class="min-w-full text-xs">
                        <thead>
                            <tr class="border-b border-gray-300">
                                <th class="px-2 py-2 text-left text-[10px] font-semibold text-gray-400 uppercase tracking-wide bg-gray-50">Lançamento</th>
                                <th class="px-2 py-2 text-right text-[10px] font-semibold text-gray-400 uppercase tracking-wide bg-gray-50">Corrigido</th>
                                <th class="px-2 py-2 text-right text-[10px] font-semibold text-gray-400 uppercase tracking-wide bg-gray-50">Juros</th>
                            </tr>
                        </thead>
                        <tbody data-el="linhas" class="divide-y divide-gray-100"></tbody>
                    </table>
                </div>
            </section>
        </aside>
    </div>

    {{-- Templates das linhas dinâmicas (fora do fluxo; o JS clona). --}}
    <template id="tpl-lancamento">
        <tr>
            <td class="px-2 py-2">
                <select data-l="tipo" class="w-full border border-gray-300 rounded text-xs py-1">
                    @foreach($tiposLancamento as $v => $rot)
                        <option value="{{ $v }}">{{ $rot }}</option>
                    @endforeach
                </select>
            </td>
            <td class="px-2 py-2">
                <input type="text" data-l="descricao" maxlength="255"
                       class="auth-control w-full px-2 border border-gray-300 rounded text-sm focus:ring-1 focus:ring-gray-400 focus:border-gray-400">
            </td>
            <td class="px-2 py-2">
                <input type="text" inputmode="numeric" data-l="valor" placeholder="0,00"
                       class="auth-control w-full px-2 border border-gray-300 rounded text-sm text-right font-mono focus:ring-1 focus:ring-gray-400 focus:border-gray-400">
            </td>
            <td class="px-2 py-2">
                <input type="date" data-l="data"
                       class="auth-control w-full px-2 border border-gray-300 rounded text-sm focus:ring-1 focus:ring-gray-400 focus:border-gray-400">
            </td>
            <td class="px-2 py-2">
                <input type="date" data-l="data_inicio_juros"
                       class="auth-control w-full px-2 border border-gray-300 rounded text-sm focus:ring-1 focus:ring-gray-400 focus:border-gray-400">
            </td>
            <td class="px-2 py-2 text-right">
                <button type="button" data-acao="del-lancamento" class="text-gray-400 hover:text-red-600" aria-label="Remover lançamento">✕</button>
            </td>
        </tr>
    </template>

    <template id="tpl-fase">
        <div data-fase class="border border-gray-300 rounded p-3 space-y-2">
            <div class="flex items-center justify-between">
                <span data-f="ordem" class="text-[10px] font-semibold text-gray-400 uppercase tracking-wide"></span>
                <button type="button" data-acao="del-fase" class="text-gray-400 hover:text-red-600" aria-label="Remover fase">✕</button>
            </div>
            <div class="grid grid-cols-2 sm:grid-cols-4 gap-2">
                <div data-f="wrap-data">
                    <label class="block text-[10px] text-gray-400 uppercase tracking-wide mb-1">Início</label>
                    <input type="date" data-f="data_inicio" class="w-full border border-gray-300 rounded text-xs py-1 px-1.5">
                </div>
                <div>
                    <label class="block text-[10px] text-gray-400 uppercase tracking-wide mb-1">Índice</label>
                    <select data-f="indice" class="w-full border border-gray-300 rounded text-xs py-1">
                        @foreach($indices as $slug => $rot)
                            <option value="{{ $slug }}">{{ $rot }}</option>
                        @endforeach
                        <option value="nenhum">Sem correção</option>
                    </select>
                </div>
                <div>
                    <label class="block text-[10px] text-gray-400 uppercase tracking-wide mb-1">Juros % a.m.</label>
                    <input type="text" inputmode="decimal" data-f="juros_taxa_mensal" class="w-full border border-gray-300 rounded text-xs py-1 px-1.5">
                </div>
                <div>
                    <label class="block text-[10px] text-gray-400 uppercase tracking-wide mb-1">Juros por série</label>
                    <select data-f="juros_indice" class="w-full border border-gray-300 rounded text-xs py-1">
                        <option value="">— Taxa fixa —</option>
                        <option value="poupanca">Poupança</option>
                    </select>
                </div>
            </div>
            <label class="flex items-center gap-1.5 text-xs text-gray-600">
                <input type="checkbox" data-f="juros_composto"> Juros compostos
            </label>
            <div data-f="rotulo-legal" class="text-[11px] text-gray-500"></div>
        </div>
    </template>
</div>
</div>

<script src="/js/atualizacao-judicial.js"></script>
