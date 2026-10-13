@php
    // Rótulo com quem publica o índice ("IPCA (IBGE)") — fonte única em CatalogoIndices.
    $indices = collect(\App\Services\Correcao\CatalogoIndices::todos())
        ->map(fn ($i, $slug) => ['rotulo' => \App\Services\Correcao\CatalogoIndices::rotulo($slug), 'nome' => $i['nome']])
        ->all();

    $regimes = [
        'taxa_legal' => ['Taxa Legal (Lei 14.905)', 'IPCA (IBGE) + juros SELIC−IPCA. Padrão legal desde 30/08/2024.'],
        'tema810' => ['IPCA-E + 1% a.m. (Tema 810)', 'IPCA-E (IBGE). Fazenda Pública / períodos anteriores. STF RE 870.947.'],
        'selic_pura' => ['SELIC pura', 'SELIC acumulada — correção e juros já embutidos.'],
        'ipca_puro' => ['IPCA (IBGE)', 'Só correção pelo IPCA direto do IBGE, sem juros.'],
        'personalizado' => ['Personalizado', 'Índice e juros por fase, conforme contrato ou sentença.'],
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
     data-revisao="{{ $calculo?->revisao ?? 0 }}"
     data-rascunho="{{ $calculo?->rascunho ? '1' : '0' }}"
     data-etapa-salva="{{ $calculo?->rascunho['etapa'] ?? '' }}"
     data-salvo="{{ $calculo?->id ?? '' }}"
     data-usuario="{{ auth()->id() }}"
     data-url-previa="{{ route('app.atualizacao-judicial.previa') }}"
     data-url-pdf="{{ route('app.atualizacao-judicial.exportar.pdf') }}"
     data-url-excel="{{ route('app.atualizacao-judicial.exportar.excel') }}">

    {{-- Estado inicial em <script type="application/json">: `@json` com array
         aninhado dentro de atributo Blade já gerou PHP inválido neste repo. --}}
    @include('autenticado.calculos._autosave')
    <script type="application/json" id="calc-estado">{!! json_encode($estado, JSON_UNESCAPED_UNICODE | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_TAG) !!}</script>
    <script type="application/json" id="calc-memoria">{!! json_encode($memoria, JSON_UNESCAPED_UNICODE | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_TAG) !!}</script>

    <div class="flex flex-wrap items-end justify-between gap-3 mb-4">
        <div>
            <h1 class="text-xl sm:text-2xl font-bold text-gray-900">
                {{ $calculo ? 'Atualização de débito judicial' : 'Nova atualização de débito judicial' }}
            </h1>
            <p class="text-sm text-gray-500">
                Preenchimento e resultado salvos automaticamente na sua conta.
            </p>
            {{-- Caminho inverso do botão "Atualizar este valor" do processo: o cálculo aponta de
                 volta para o feito no acervo. Sem isto o vínculo é de mão única — dá para chegar
                 aqui pelo processo, mas não para voltar ao processo a partir da conta.
                 Ver docs/verticais/advocacia/feats/calculo-judicial-no-processo.md --}}
            @if(!empty($processoVinculado))
                <p class="text-sm text-gray-600 mt-1">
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
                Salvar agora
            </button>
        </div>
    </div>

    @if(session('success'))
        <div class="mb-4 rounded border px-4 py-2 text-sm"
             style="background-color: var(--ui-tint-green-bg); border-color: var(--ui-tint-green-border); color: var(--ui-tint-green-text);">{{ session('success') }}</div>
    @endif

    <div id="calc-erros" class="mb-4 hidden rounded border px-4 py-2 text-sm"
         style="background-color: var(--ui-tint-red-bg); border-color: var(--ui-tint-red-border); color: var(--ui-tint-red-text);"></div>


    <div class="grid grid-cols-1 lg:grid-cols-3 gap-4 items-start">

        {{-- ─────────────── FORMULÁRIO ─────────────── --}}
        <div class="lg:col-span-2 space-y-4">

            {{-- Identificação --}}
            <section class="bg-white rounded border border-gray-300 overflow-hidden">
                <div class="bg-gray-50 px-4 py-2 border-b border-gray-200">
                    <span class="text-base font-semibold text-gray-900">Identificação</span>
                </div>
                <div class="p-4 grid grid-cols-1 sm:grid-cols-2 gap-3">
                    <div class="sm:col-span-2">
                        <label class="block text-sm font-semibold text-gray-600 mb-1">Nome do cálculo (opcional)</label>
                        <input type="text" data-campo="titulo" maxlength="255"
                               placeholder="Ex.: Execução de sentença — ação de cobrança"
                               class="auth-control w-full px-2 border border-gray-300 rounded text-sm focus:ring-1 focus:ring-gray-400 focus:border-gray-400">
                    </div>
                    <div>
                        <label class="block text-sm font-semibold text-gray-600 mb-1">Parte autora</label>
                        <input type="text" data-campo="parte_autora" maxlength="255"
                               class="auth-control w-full px-2 border border-gray-300 rounded text-sm focus:ring-1 focus:ring-gray-400 focus:border-gray-400">
                    </div>
                    <div>
                        <label class="block text-sm font-semibold text-gray-600 mb-1">Parte ré</label>
                        <input type="text" data-campo="parte_re" maxlength="255"
                               class="auth-control w-full px-2 border border-gray-300 rounded text-sm focus:ring-1 focus:ring-gray-400 focus:border-gray-400">
                    </div>
                    <div>
                        <label class="block text-sm font-semibold text-gray-600 mb-1">Número do processo</label>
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
                </div>
            </section>

            {{-- Regime --}}
            <section class="bg-white rounded border border-gray-300 overflow-hidden">
                <div class="bg-gray-50 px-4 py-2 border-b border-gray-200">
                    <span class="text-base font-semibold text-gray-900">Regime de correção</span>
                </div>
                <div class="p-4 space-y-3">
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-2">
                        @foreach($regimes as $slug => [$rotulo, $nota])
                            <label class="flex items-start gap-2 border border-gray-300 rounded px-3 py-2 cursor-pointer hover:bg-gray-50"
                                   data-regime-opt="{{ $slug }}">
                                <input type="radio" name="regime" value="{{ $slug }}" data-campo="regime" class="mt-0.5">
                                <span>
                                    <span class="block text-sm font-medium text-gray-900">{{ $rotulo }}</span>
                                    <span class="block text-sm text-gray-500">{{ $nota }}</span>
                                </span>
                            </label>
                        @endforeach
                    </div>

                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-3 pt-1">
                        <div>
                            <label class="block text-sm font-semibold text-gray-600 mb-1">Corrigir até</label>
                            <input type="date" data-campo="data_correcao"
                                   class="auth-control w-full px-2 border border-gray-300 rounded text-sm focus:ring-1 focus:ring-gray-400 focus:border-gray-400">
                        </div>
                    </div>

                    {{-- Timeline de fases — só faz sentido no regime personalizado. --}}
                    <div data-bloco="fases" class="hidden pt-2 border-t border-gray-200">
                        <div class="flex items-center justify-between mb-2">
                            <span class="text-sm font-semibold text-gray-600">Fases da correção</span>
                            <button type="button" data-acao="add-fase"
                                    class="text-sm text-gray-600 border border-gray-300 rounded px-2 py-1 hover:bg-gray-50">+ Fase</button>
                        </div>
                        <p class="text-sm text-gray-500 mb-2">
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
                    <span class="text-base font-semibold text-gray-900">Lançamentos</span>
                    <button type="button" data-acao="add-lancamento"
                            class="text-sm text-gray-600 border border-gray-300 rounded px-2 py-1 hover:bg-gray-50">+ Lançamento</button>
                </div>
                <div class="p-4">
                    <p class="text-sm text-gray-500 mb-2">
                        <b>Data base</b> é de quando o valor é corrigido; <b>juros desde</b> é quando os juros passam
                        a correr (citação, evento danoso) — são independentes. Custas e despesas só corrigem, não rendem juros.
                    </p>
                    <div class="overflow-x-auto">
                        <table class="min-w-full text-sm">
                            <thead>
                                <tr class="border-b border-gray-300">
                                    <th class="px-2 py-2 text-left text-sm font-semibold text-gray-600 bg-gray-50">Tipo</th>
                                    <th class="px-2 py-2 text-left text-sm font-semibold text-gray-600 bg-gray-50">Descrição</th>
                                    <th class="px-2 py-2 text-right text-sm font-semibold text-gray-600 bg-gray-50">Valor</th>
                                    <th class="px-2 py-2 text-left text-sm font-semibold text-gray-600 bg-gray-50">Data base</th>
                                    <th class="px-2 py-2 text-left text-sm font-semibold text-gray-600 bg-gray-50">Juros desde</th>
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
                    <span class="text-base font-semibold text-gray-900">Multa e honorários</span>
                </div>
                <div class="p-4 space-y-4">
                    <div class="grid grid-cols-1 sm:grid-cols-3 gap-3 items-end">
                        <div>
                            <label class="block text-sm font-semibold text-gray-600 mb-1">Multa (%)</label>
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
                                <span class="block text-sm font-semibold text-gray-600 mb-1">{{ $rotulo }}</span>
                                <div class="flex items-center gap-2 mb-2">
                                    <label class="flex items-center gap-1 text-sm text-gray-600">
                                        <input type="radio" name="tipo_{{ $verba }}" value="percentual" data-campo="tipo_{{ $verba }}"> %
                                    </label>
                                    <label class="flex items-center gap-1 text-sm text-gray-600">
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

                    <div class="pt-2 border-t border-gray-200 grid grid-cols-1 sm:grid-cols-3 gap-3 items-end">
                        <div>
                            <label class="block text-sm font-semibold text-gray-600 mb-1">Honorários do cumprimento (art. 523) %</label>
                            <input type="text" inputmode="decimal" data-campo="pct_cumprimento" placeholder="0"
                                   class="auth-control w-full px-2 border border-gray-300 rounded text-sm focus:ring-1 focus:ring-gray-400 focus:border-gray-400">
                        </div>
                        <p class="text-sm text-gray-500 sm:col-span-2">Sobre o principal, sem a multa e sem a sucumbência.</p>
                    </div>

                    <label class="flex items-center gap-2 text-sm text-gray-700">
                        <input type="checkbox" data-campo="honorarios_sobre_multa">
                        Honorários incidem também sobre a multa
                    </label>
                </div>
            </section>

            {{-- "Como funciona" vive na CALCULADORA, mas no fim: no topo era o primeiro bloco de
                 texto que a pessoa via antes de qualquer campo (crítica de cliente, 2026-09-24). --}}
            <div id="como-funciona">
                @include('autenticado.atualizacao-judicial.partials.como-funciona')
            </div>
        </div>

        {{-- ─────────────── PRÉVIA ─────────────── --}}
        <aside class="lg:sticky lg:top-4 space-y-4">
            <section class="bg-white rounded border border-gray-300 overflow-hidden">
                <div class="bg-gray-50 px-4 py-2 border-b border-gray-200 flex items-center justify-between">
                    <span class="text-base font-semibold text-gray-900">Memória de cálculo</span>
                    <span data-el="calculando" class="hidden text-sm text-gray-500">calculando…</span>
                </div>

                <div data-el="avisos" class="hidden px-4 py-2 border-b border-gray-200 space-y-1"></div>

                <div class="p-4">
                    <div data-el="regime-label" class="text-sm text-gray-500 mb-3"></div>

                    <dl data-el="totais" class="space-y-1.5 text-sm"></dl>

                    <div class="mt-4 pt-3 border-t border-gray-200">
                        <span class="block text-sm font-semibold text-gray-600 mb-2">Honorários</span>
                        <dl data-el="honorarios" class="space-y-1.5 text-sm"></dl>
                    </div>
                </div>

                <div class="px-4 py-3 border-t border-gray-200 flex flex-wrap items-center gap-2">
                    <button type="button" data-acao="exportar-pdf" data-modelo-pdf="simples" title="Identificação, resumo dos valores e total devido"
                            class="auth-control flex-1 inline-flex items-center justify-center px-3 bg-white border border-gray-300 text-gray-600 hover:bg-gray-50 rounded text-sm">PDF simples</button>
                    <button type="button" data-acao="exportar-pdf" data-modelo-pdf="completo" title="Inclui lançamentos, índices e fatores de correção"
                            class="auth-control flex-1 inline-flex items-center justify-center px-3 bg-white border border-gray-300 text-gray-600 hover:bg-gray-50 rounded text-sm">PDF completo</button>
                    <button type="button" data-acao="exportar-excel"
                            class="auth-control flex-1 inline-flex items-center justify-center px-3 bg-white border border-gray-300 text-gray-600 hover:bg-gray-50 rounded text-sm">
                        Excel
                    </button>
                </div>
            </section>

            <section class="bg-white rounded border border-gray-300 overflow-hidden">
                <div class="bg-gray-50 px-4 py-2 border-b border-gray-200">
                    <span class="text-base font-semibold text-gray-900">Detalhe por lançamento</span>
                </div>
                <div class="overflow-x-auto">
                    <table class="min-w-full text-sm">
                        <thead>
                            <tr class="border-b border-gray-300">
                                <th class="px-2 py-2 text-left text-sm font-semibold text-gray-600 bg-gray-50">Lançamento</th>
                                <th class="px-2 py-2 text-right text-sm font-semibold text-gray-600 bg-gray-50">Corrigido</th>
                                <th class="px-2 py-2 text-right text-sm font-semibold text-gray-600 bg-gray-50">Juros</th>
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
                {{-- `auth-control` como os inputs da linha: com `py-1` o select saía do contrato de
                     altura e ficava mais baixo que Descrição/Valor/Data ao lado. --}}
                <select data-l="tipo"
                        class="auth-control w-full px-2 border border-gray-300 rounded text-sm focus:ring-1 focus:ring-gray-400 focus:border-gray-400">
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
                <button type="button" data-acao="del-lancamento" class="text-gray-500 hover:text-red-600" aria-label="Remover lançamento">✕</button>
            </td>
        </tr>
    </template>

    <template id="tpl-fase">
        <div data-fase class="border border-gray-300 rounded p-3 space-y-2">
            <div class="flex items-center justify-between">
                <span data-f="ordem" class="text-sm font-semibold text-gray-600"></span>
                <button type="button" data-acao="del-fase" class="text-gray-500 hover:text-red-600" aria-label="Remover fase">✕</button>
            </div>
            <div class="grid grid-cols-2 sm:grid-cols-4 gap-2">
                <div data-f="wrap-data">
                    <label class="block text-sm text-gray-500 mb-1">Início</label>
                    <input type="date" data-f="data_inicio" class="w-full border border-gray-300 rounded text-sm py-1 px-1.5">
                </div>
                <div>
                    <label class="block text-sm text-gray-500 mb-1">Índice</label>
                    <select data-f="indice" class="w-full border border-gray-300 rounded text-sm py-1">
                        @foreach($indices as $slug => $ind)
                            <option value="{{ $slug }}" title="{{ $ind['nome'] }}">{{ $ind['rotulo'] }}</option>
                        @endforeach
                        <option value="nenhum">Sem correção</option>
                    </select>
                </div>
                <div>
                    <label class="block text-sm text-gray-500 mb-1">Juros % a.m.</label>
                    <input type="text" inputmode="decimal" data-f="juros_taxa_mensal" class="w-full border border-gray-300 rounded text-sm py-1 px-1.5">
                </div>
                <div>
                    <label class="block text-sm text-gray-500 mb-1">Juros por série</label>
                    <select data-f="juros_indice" class="w-full border border-gray-300 rounded text-sm py-1">
                        <option value="">— Taxa fixa —</option>
                        <option value="poupanca_juros">Poupança (BCB), só os juros</option>
                        <option value="poupanca">Poupança (BCB), rendimento inteiro</option>
                        <option value="taxa_legal">Taxa Legal (BCB)</option>
                    </select>
                </div>
            </div>
            <label class="flex items-center gap-1.5 text-sm text-gray-600">
                <input type="checkbox" data-f="juros_composto"> Juros compostos
            </label>
            <div data-f="rotulo-legal" class="text-sm text-gray-500"></div>
        </div>
    </template>
</div>
</div>

{{-- ?v= pelo mtime: sem ele o navegador segurava o JS velho depois do deploy. Carga dupla no SPA
     é inofensiva aqui — o init tem a trava `calcInit`. --}}
<script src="/js/calculo-autosave.js?v={{ filemtime(public_path('js/calculo-autosave.js')) }}"></script>
<script src="/js/atualizacao-judicial.js?v={{ filemtime(public_path('js/atualizacao-judicial.js')) }}"></script>
