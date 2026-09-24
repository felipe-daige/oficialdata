@php
    $indicesComuns = ['ipca', 'inpc', 'igpm', 'ipcae', 'selic'];
    $indices = collect(\App\Services\Correcao\CatalogoIndices::todos())
        ->map(fn ($i, $slug) => \App\Services\Correcao\CatalogoIndices::rotulo($slug))->all();
    $titulos = ['sentenca' => 'Cumprimento de sentença', 'atualizacao' => 'Atualizar um valor'];
@endphp

<div class="min-h-screen bg-gray-100">
<div class="w-full max-w-2xl mx-auto px-4 sm:px-6 py-6 sm:py-10"
     id="calc-assistente"
     data-fluxo="{{ $fluxo }}"
     data-usuario="{{ auth()->id() }}"
     data-salvo="{{ $salvo['id'] ?? '' }}"
     data-url-previa="{{ route('app.atualizacao-judicial.previa') }}"
     data-url-pdf="{{ route('app.atualizacao-judicial.exportar.pdf') }}"
     data-url-excel="{{ route('app.atualizacao-judicial.exportar.excel') }}"
     data-url-processos="{{ route('app.atualizacao-judicial.processos') }}">

    <script type="application/json" id="assistente-dados">{!! json_encode([
        'salvo' => $salvo, 'sugestoes' => $sugestoes, 'descricoes' => $descricoes,
        // Dia em São Paulo: o Laravel roda em UTC e, depois das 21h, "hoje" viraria amanhã
        // (um dia a mais de juros no padrão da data do cálculo).
        'hoje' => now('America/Sao_Paulo')->toDateString(),
    ], JSON_UNESCAPED_UNICODE | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_TAG) !!}</script>

    <div class="flex items-center justify-between mb-2">
        <a href="/app/calculos" data-link class="text-sm text-gray-500 hover:text-gray-800">← Cálculos</a>
        <span data-el="progresso" class="text-sm text-gray-500"></span>
    </div>
    <h1 class="text-xl sm:text-2xl font-bold text-gray-900 mb-3">{{ $titulos[$fluxo] }}</h1>
    <div class="h-1 bg-gray-200 rounded mb-4"><div data-el="barra" class="h-1 rounded" style="background-color:#1f2937;width:0"></div></div>

    {{-- Trilha de respostas: chips clicáveis que voltam à etapa. --}}
    <div data-el="chips" class="flex flex-wrap gap-1.5 mb-4"></div>

    <div id="assistente-erro" class="hidden mb-3 rounded border px-3 py-2 text-sm"
         style="background-color: var(--ui-tint-red-bg); border-color: var(--ui-tint-red-border); color: var(--ui-tint-red-text);"></div>

    @if($fluxo === 'sentenca')
        {{-- 1. Processo --}}
        <section data-etapa="processo" class="hidden bg-white rounded border border-gray-300 p-5 space-y-3">
            <h2 class="text-lg font-semibold text-gray-900">É de um processo do seu acervo?</h2>
            <p class="text-sm text-gray-500">Puxamos número, partes e cliente do processo.</p>
            <input type="search" data-r="busca_processo" placeholder="Número do processo ou nome da parte"
                   class="auth-control w-full px-3 border border-gray-300 rounded text-sm">
            <div data-el="resultados-processo" class="space-y-1"></div>
            <button type="button" data-acao="avulso" class="text-sm text-gray-600 underline">Não, é um cálculo avulso</button>
        </section>

        {{-- 2. Contra quem --}}
        <section data-etapa="reu" class="hidden bg-white rounded border border-gray-300 p-5 space-y-3">
            <h2 class="text-lg font-semibold text-gray-900">Contra quem é a condenação?</h2>
            <p class="text-sm text-gray-500">Isso define as regras legais de correção e juros.</p>
            @foreach(['particular' => ['Particular', 'Pessoa física ou empresa'], 'fazenda' => ['Fazenda Pública', 'União, estado, município, autarquia']] as $v => [$rot, $nota])
                <label class="flex items-start gap-3 border border-gray-300 rounded px-3 py-3 cursor-pointer hover:bg-gray-50">
                    <input type="radio" name="reu" value="{{ $v }}" data-r="reu" class="mt-1">
                    <span><span class="block font-medium text-gray-900">{{ $rot }}</span><span class="block text-sm text-gray-500">{{ $nota }}</span></span>
                </label>
            @endforeach
        </section>

        {{-- 3. Valor --}}
        <section data-etapa="valor" class="hidden bg-white rounded border border-gray-300 p-5 space-y-3">
            <h2 class="text-lg font-semibold text-gray-900">Qual o valor da condenação e desde quando ele corrige?</h2>
            <div class="grid grid-cols-1 sm:grid-cols-3 gap-2">
                @foreach(['dano_moral' => 'Dano moral', 'dano_material' => 'Dano material', 'outro' => 'Contrato ou outro'] as $v => $rot)
                    <label class="flex items-center gap-2 border border-gray-300 rounded px-3 py-2 cursor-pointer hover:bg-gray-50">
                        <input type="radio" name="caso" value="{{ $v }}" data-r="caso"> <span class="text-sm">{{ $rot }}</span>
                    </label>
                @endforeach
            </div>
            <p data-el="ajuda-caso" class="text-sm text-gray-500"
               data-dano_moral="Dano moral corrige desde a data da sentença que o fixou (Súm. 362 STJ)."
               data-dano_material="Dano material corrige desde a data do prejuízo (Súm. 43 STJ)."
               data-outro="Contrato corrige desde o vencimento; nos demais casos, a data que a sentença indicar.">Escolha o tipo para ver de quando corrige.</p>
            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                <label class="block"><span class="block text-sm font-semibold text-gray-600 mb-1">Valor</span>
                    <input type="text" inputmode="numeric" data-r="valor_cents" data-moeda placeholder="0,00" class="auth-control w-full px-3 border border-gray-300 rounded text-sm text-right font-mono"></label>
                <label class="block"><span class="block text-sm font-semibold text-gray-600 mb-1">Corrige desde</span>
                    <input type="date" data-r="data_base" class="auth-control w-full px-3 border border-gray-300 rounded text-sm"></label>
            </div>
            <p data-el="sugestao-valor" class="hidden text-sm text-gray-500"></p>
        </section>

        {{-- 4. Juros --}}
        <section data-etapa="juros" class="hidden bg-white rounded border border-gray-300 p-5 space-y-3">
            <h2 class="text-lg font-semibold text-gray-900">Desde quando correm os juros?</h2>
            <p class="text-sm text-gray-500">Contratual: da citação (art. 405 CC). Extracontratual: do evento danoso (Súm. 54 STJ).</p>
            @foreach(['citacao' => 'Da citação', 'evento' => 'Do evento danoso', 'outra' => 'Outra data'] as $v => $rot)
                <label class="flex items-center gap-2 border border-gray-300 rounded px-3 py-2 cursor-pointer hover:bg-gray-50">
                    <input type="radio" name="juros_desde" value="{{ $v }}" data-r="juros_desde"> <span class="text-sm">{{ $rot }}</span>
                </label>
            @endforeach
            <input type="date" data-r="data_juros" class="auth-control w-full sm:w-1/2 px-3 border border-gray-300 rounded text-sm">
        </section>

        {{-- 5. Índice --}}
        <section data-etapa="indice" class="hidden bg-white rounded border border-gray-300 p-5 space-y-3">
            <h2 class="text-lg font-semibold text-gray-900">A sentença fixou índice e juros próprios?</h2>
            <label class="flex items-start gap-3 border border-gray-300 rounded px-3 py-3 cursor-pointer hover:bg-gray-50">
                <input type="radio" name="sentenca_fixou" value="0" data-r="sentenca_fixou" class="mt-1">
                <span><span class="block font-medium text-gray-900">Não, usar o padrão legal <span class="text-sm font-normal text-gray-500">(recomendado)</span></span>
                    <span class="block text-sm text-gray-500" data-el="descricao-padrao"
                          data-particular="{{ $descricoes['particular'] }}" data-fazenda="{{ $descricoes['fazenda'] }}">{{ $descricoes['particular'] }}</span></span>
            </label>
            <label class="flex items-start gap-3 border border-gray-300 rounded px-3 py-3 cursor-pointer hover:bg-gray-50">
                <input type="radio" name="sentenca_fixou" value="1" data-r="sentenca_fixou" class="mt-1">
                <span class="block font-medium text-gray-900">Sim, a sentença fixou</span>
            </label>
            <div data-el="bloco-fixou" class="hidden grid grid-cols-1 sm:grid-cols-2 gap-3 pl-1">
                <label class="block"><span class="block text-sm font-semibold text-gray-600 mb-1">Índice</span>
                    <select data-r="indice" class="auth-control w-full border border-gray-300 rounded text-sm">
                        @foreach($indicesComuns as $slug)<option value="{{ $slug }}">{{ $indices[$slug] }}</option>@endforeach
                        <optgroup label="Outros">
                            @foreach($indices as $slug => $rot)@if(!in_array($slug, $indicesComuns, true) && $slug !== 'taxa_legal')<option value="{{ $slug }}">{{ $rot }}</option>@endif @endforeach
                        </optgroup>
                    </select></label>
                <label class="block"><span class="block text-sm font-semibold text-gray-600 mb-1">Juros (% ao mês)</span>
                    <input type="text" inputmode="decimal" data-r="juros_taxa_mensal" placeholder="1" class="auth-control w-full px-3 border border-gray-300 rounded text-sm"></label>
                <label class="sm:col-span-2 flex items-start gap-2 text-sm text-gray-700">
                    <input type="checkbox" data-r="virada_legal" checked class="mt-0.5">
                    <span data-el="texto-virada" data-particular="Aplicar a Lei 14.905 a partir de 30/08/2024 (IPCA + Taxa Legal)" data-fazenda="Aplicar a EC 113 a partir de 09/12/2021 (SELIC)"></span>
                </label>
            </div>
        </section>

        {{-- 6. Intimação --}}
        <section data-etapa="intimacao" class="hidden bg-white rounded border border-gray-300 p-5 space-y-3">
            <h2 class="text-lg font-semibold text-gray-900">O réu foi intimado para pagar e não pagou em 15 dias?</h2>
            <p class="text-sm text-gray-500">Se sim, somamos multa de 10% e honorários de 10% (art. 523, §1º, do CPC).</p>
            @foreach(['1' => 'Sim', '0' => 'Não'] as $v => $rot)
                <label class="flex items-center gap-2 border border-gray-300 rounded px-3 py-2 cursor-pointer hover:bg-gray-50">
                    <input type="radio" name="intimado_523" value="{{ $v }}" data-r="intimado_523"> <span class="text-sm">{{ $rot }}</span>
                </label>
            @endforeach
            <label data-el="bloco-intimacao" class="hidden block"><span class="block text-sm font-semibold text-gray-600 mb-1">Data da intimação</span>
                <input type="date" data-r="data_intimacao" class="auth-control w-full sm:w-1/2 px-3 border border-gray-300 rounded text-sm"></label>
        </section>

        {{-- 7. Sucumbência --}}
        <section data-etapa="sucumbencia" class="hidden bg-white rounded border border-gray-300 p-5 space-y-3">
            <h2 class="text-lg font-semibold text-gray-900">A sentença fixou honorários de sucumbência?</h2>
            @foreach(['percentual' => 'Sim, em porcentagem', 'fixo' => 'Sim, valor fixo', 'nao' => 'Não'] as $v => $rot)
                <label class="flex items-center gap-2 border border-gray-300 rounded px-3 py-2 cursor-pointer hover:bg-gray-50">
                    <input type="radio" name="sucumbencia" value="{{ $v }}" data-r="sucumbencia"> <span class="text-sm">{{ $rot }}</span>
                </label>
            @endforeach
            <input type="text" inputmode="decimal" data-r="sucumbencia_pct" placeholder="10" data-quando="percentual" class="hidden auth-control w-full sm:w-1/3 px-3 border border-gray-300 rounded text-sm">
            <input type="text" inputmode="numeric" data-r="sucumbencia_fixo_cents" data-moeda placeholder="0,00" data-quando="fixo" class="hidden auth-control w-full sm:w-1/3 px-3 border border-gray-300 rounded text-sm text-right font-mono">
        </section>
    @else
        <section data-etapa="valor" class="hidden bg-white rounded border border-gray-300 p-5 space-y-3">
            <h2 class="text-lg font-semibold text-gray-900">Qual o valor e de quando ele é?</h2>
            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                <input type="text" inputmode="numeric" data-r="valor_cents" data-moeda placeholder="0,00" class="auth-control w-full px-3 border border-gray-300 rounded text-sm text-right font-mono">
                <input type="date" data-r="data_base" class="auth-control w-full px-3 border border-gray-300 rounded text-sm">
            </div>
        </section>
        <section data-etapa="ate" class="hidden bg-white rounded border border-gray-300 p-5 space-y-3">
            <h2 class="text-lg font-semibold text-gray-900">Atualizar até quando?</h2>
            <input type="date" data-r="data_calculo" class="auth-control w-full sm:w-1/2 px-3 border border-gray-300 rounded text-sm">
        </section>
        <section data-etapa="indice_simples" class="hidden bg-white rounded border border-gray-300 p-5 space-y-3">
            <h2 class="text-lg font-semibold text-gray-900">Por qual índice?</h2>
            <p class="text-sm text-gray-500">Na dúvida, use o IPCA — é o índice oficial de inflação do IBGE.</p>
            <select data-r="indice" class="auth-control w-full border border-gray-300 rounded text-sm">
                @foreach($indicesComuns as $slug)<option value="{{ $slug }}">{{ $indices[$slug] }}</option>@endforeach
                <optgroup label="Outros">
                    @foreach($indices as $slug => $rot)@if(!in_array($slug, $indicesComuns, true) && $slug !== 'taxa_legal')<option value="{{ $slug }}">{{ $rot }}</option>@endif @endforeach
                </optgroup>
            </select>
        </section>
        <section data-etapa="juros_simples" class="hidden bg-white rounded border border-gray-300 p-5 space-y-3">
            <h2 class="text-lg font-semibold text-gray-900">Com juros?</h2>
            @foreach(['nao' => 'Não, só correção', 'mensal' => 'Sim, % ao mês'] as $v => $rot)
                <label class="flex items-center gap-2 border border-gray-300 rounded px-3 py-2 cursor-pointer hover:bg-gray-50">
                    <input type="radio" name="juros" value="{{ $v }}" data-r="juros"> <span class="text-sm">{{ $rot }}</span>
                </label>
            @endforeach
            <div data-el="bloco-juros" class="hidden grid grid-cols-1 sm:grid-cols-2 gap-3">
                <input type="text" inputmode="decimal" data-r="juros_taxa_mensal" placeholder="1" class="auth-control w-full px-3 border border-gray-300 rounded text-sm">
                <input type="date" data-r="data_juros" class="auth-control w-full px-3 border border-gray-300 rounded text-sm">
            </div>
        </section>
    @endif

    {{-- Resultado: o número grande primeiro; memória técnica recolhida (completa no PDF). --}}
    <section data-etapa="resultado" class="hidden space-y-4">
        <div class="bg-white rounded border border-gray-300 p-5">
            <div class="flex items-start justify-between gap-3">
                <input type="text" data-m="titulo" maxlength="255" aria-label="Título do cálculo"
                       class="flex-1 text-base font-semibold text-gray-900 border-0 border-b border-transparent hover:border-gray-300 focus:border-gray-500 focus:ring-0 px-0">
                <button type="button" data-ir="{{ $fluxo === 'sentenca' ? 'reu' : 'valor' }}" class="text-sm text-gray-600 underline whitespace-nowrap">Editar respostas</button>
            </div>
            <p class="text-sm text-gray-500 mt-4">Total devido em <input type="date" data-r="data_calculo" class="auth-control inline-block w-auto px-2 border border-gray-300 rounded text-sm"></p>
            <p data-el="total" class="text-3xl sm:text-4xl font-bold text-gray-900 font-mono mt-1">—</p>
            <p data-el="calculando" class="hidden text-sm text-gray-500 mt-1">calculando…</p>

            <dl data-el="decomposicao" class="mt-5 space-y-1.5 text-sm"></dl>
            <div data-el="ressalvas" class="hidden mt-4 space-y-1"></div>

            <div class="flex flex-wrap gap-2 mt-5">
                <button type="button" data-acao="pdf" class="auth-control px-4 bg-white border border-gray-300 text-gray-700 rounded text-sm hover:bg-gray-50">Baixar PDF</button>
                <button type="button" data-acao="excel" class="auth-control px-4 bg-white border border-gray-300 text-gray-700 rounded text-sm hover:bg-gray-50">Excel</button>
                <button type="button" data-acao="salvar" class="auth-control px-5 bg-gray-800 text-white rounded text-sm font-medium hover:bg-gray-700">Salvar</button>
            </div>
        </div>

        {{-- Dados que só vão para o documento — recolhidos para não poluir; vêm do processo quando há. --}}
        <details class="bg-white rounded border border-gray-300">
            <summary class="px-5 py-3 text-sm font-medium text-gray-700 cursor-pointer">Dados do processo no documento (opcional)</summary>
            <div class="px-5 pb-4 grid grid-cols-1 sm:grid-cols-2 gap-3">
                <input type="text" data-m="parte_autora" maxlength="255" placeholder="Parte autora" class="auth-control w-full px-2 border border-gray-300 rounded text-sm">
                <input type="text" data-m="parte_re" maxlength="255" placeholder="Parte ré" class="auth-control w-full px-2 border border-gray-300 rounded text-sm">
                <input type="text" data-m="numero_processo" maxlength="255" placeholder="Número do processo" class="auth-control w-full px-2 border border-gray-300 rounded text-sm font-mono">
                <select data-m="cliente_id" class="auth-control w-full border border-gray-300 rounded text-sm">
                    <option value="">Sem cliente</option>
                    @foreach($clientes as $cli)<option value="{{ $cli['id'] }}">{{ $cli['nome'] }}</option>@endforeach
                </select>
            </div>
        </details>

        <details class="bg-white rounded border border-gray-300">
            <summary class="px-5 py-3 text-sm font-medium text-gray-700 cursor-pointer">Como chegamos nesse número</summary>
            <div class="px-5 pb-4 text-sm text-gray-600 space-y-2">
                <p data-el="regime"></p>
                <div data-el="memoria"></div>
                <p class="text-gray-500">A memória completa, com os números-índice de cada mês e as fontes, sai no PDF.</p>
            </div>
        </details>

        <p class="text-sm text-gray-500">
            Precisa de algo que as perguntas não cobrem (vários valores, pagamentos parciais, fases à mão)?
            <a href="#" data-acao="avancado" class="underline text-gray-700">Editar em detalhe</a>
        </p>
    </section>

    <div data-el="navegacao" class="flex items-center justify-between mt-4">
        <button type="button" data-acao="voltar" class="auth-control px-4 bg-white border border-gray-300 text-gray-700 rounded text-sm hover:bg-gray-50">Voltar</button>
        <button type="button" data-acao="continuar" class="auth-control px-5 bg-gray-800 text-white rounded text-sm font-medium hover:bg-gray-700 disabled:opacity-50" disabled>Continuar</button>
    </div>
</div>
</div>

<script src="/js/calculo-assistente.js?v={{ filemtime(public_path('js/calculo-assistente.js')) }}"></script>
