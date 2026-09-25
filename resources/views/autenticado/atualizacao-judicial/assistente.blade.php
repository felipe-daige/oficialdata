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
     data-url-excel="{{ route('app.atualizacao-judicial.exportar.excel') }}">

    <script type="application/json" id="assistente-dados">{!! json_encode([
        'salvo' => $salvo, 'sugestoes' => $sugestoes, 'descricoes' => $descricoes,
        // Dia em São Paulo: o Laravel roda em UTC e, depois das 21h, "hoje" viraria amanhã
        // (um dia a mais de juros no padrão da data do cálculo).
        'hoje' => now('America/Sao_Paulo')->toDateString(),
    ], JSON_UNESCAPED_UNICODE | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_TAG) !!}</script>

    {{-- Estilo local: opções em cartão com estado marcado por :has(), stepper e rótulos. Fica aqui,
         e não em classe Tailwind nova, para não exigir rebuild do CSS. --}}
    <style>
        /* Cores só por token do tema (dark-theme.css): hex fixo aqui deixava o cartão branco no escuro. */
        #calc-assistente .ca-card { background:var(--ui-surface); border:1px solid var(--ui-border); border-radius:6px; padding:1.25rem; }
        #calc-assistente .ca-bloco + .ca-bloco { border-top:1px solid var(--ui-border-soft); margin-top:1.25rem; padding-top:1.25rem; }
        #calc-assistente .ca-rotulo { display:block; font-size:.75rem; font-weight:600; letter-spacing:.04em; text-transform:uppercase; color:var(--ui-text-muted); margin-bottom:.375rem; }
        #calc-assistente .ca-ajuda { font-size:.8125rem; color:var(--ui-text-muted); line-height:1.4; }
        #calc-assistente .ca-opcoes { display:grid; gap:.5rem; }
        @media (min-width:640px) { #calc-assistente .ca-opcoes-2 { grid-template-columns:repeat(2,1fr); } #calc-assistente .ca-opcoes-3 { grid-template-columns:repeat(3,1fr); } }
        #calc-assistente .ca-opcao { display:flex; align-items:flex-start; gap:.625rem; border:1px solid var(--ui-border); border-radius:6px; padding:.625rem .75rem; cursor:pointer; background:var(--ui-surface); transition:border-color .12s, box-shadow .12s; }
        #calc-assistente .ca-opcao:hover { border-color:var(--ui-border-strong); }
        #calc-assistente .ca-opcao:has(input:checked) { border-color:var(--ui-text); box-shadow:inset 0 0 0 1px var(--ui-text); background:var(--ui-surface-muted); }
        #calc-assistente .ca-opcao input { margin-top:.2rem; accent-color:var(--ui-text); }
        #calc-assistente .ca-opcao-titulo { display:block; font-size:.875rem; font-weight:600; color:var(--ui-text); }
        #calc-assistente .ca-opcao-nota { display:block; font-size:.8125rem; color:var(--ui-text-muted); margin-top:.0625rem; }
        #calc-assistente .ca-extra { border:1px dashed var(--ui-border); border-radius:6px; padding:.75rem; background:var(--ui-surface-muted); }
        #calc-assistente .ca-passos { display:grid; gap:.375rem; margin-bottom:1.25rem; }
        #calc-assistente .ca-passo { display:flex; flex-direction:column; gap:.25rem; text-align:left; min-width:0; padding:0; background:none; border:0; cursor:default; }
        #calc-assistente .ca-passo[data-ir] { cursor:pointer; }
        #calc-assistente .ca-passo-barra { height:3px; border-radius:2px; background:var(--ui-border-soft); }
        #calc-assistente .ca-passo--feito .ca-passo-barra, #calc-assistente .ca-passo--atual .ca-passo-barra { background:var(--ui-text); }
        #calc-assistente .ca-passo-nome { font-size:.75rem; font-weight:600; color:var(--ui-text-faint); white-space:nowrap; overflow:hidden; text-overflow:ellipsis; }
        #calc-assistente .ca-passo--atual .ca-passo-nome { color:var(--ui-text); }
        #calc-assistente .ca-passo--feito .ca-passo-nome { color:var(--ui-text-soft); }
        #calc-assistente .ca-passo-resumo { font-size:.75rem; color:var(--ui-text-muted); white-space:nowrap; overflow:hidden; text-overflow:ellipsis; min-height:1rem; }
        #calc-assistente .ca-passo[data-ir]:hover .ca-passo-resumo { color:var(--ui-text); text-decoration:underline; }
        /* Resultado */
        #calc-assistente .ca-res-titulo { border-color:transparent; }
        #calc-assistente .ca-res-titulo:hover, #calc-assistente .ca-res-titulo:focus { border-color:var(--ui-border-strong); outline:none; }
        #calc-assistente .ca-res-hero { margin-top:1.25rem; }
        #calc-assistente .ca-barra { display:flex; height:8px; border-radius:4px; overflow:hidden; margin-top:1.25rem; background:var(--ui-border-soft); gap:2px; }
        #calc-assistente .ca-barra:empty { display:none; }
        #calc-assistente .ca-seg-1 { background:var(--ui-border-strong); }
        #calc-assistente .ca-seg-2 { background:var(--ui-text-muted); }
        #calc-assistente .ca-seg-3 { background:var(--ui-text-soft); }
        #calc-assistente .ca-seg-4 { background:var(--ui-text); }
        #calc-assistente .ca-decomp { margin-top:1rem; font-size:.875rem; }
        #calc-assistente .ca-linha { display:flex; align-items:baseline; justify-content:space-between; gap:1rem; padding:.4rem 0; color:var(--ui-text-soft); }
        #calc-assistente .ca-linha dt { display:flex; align-items:baseline; gap:.5rem; min-width:0; }
        #calc-assistente .ca-linha dd { font-family:ui-monospace, SFMono-Regular, Menlo, monospace; white-space:nowrap; color:var(--ui-text); }
        #calc-assistente .ca-linha-nota { display:block; font-size:.75rem; color:var(--ui-text-muted); }
        #calc-assistente .ca-ponto { flex-shrink:0; width:8px; height:8px; border-radius:2px; position:relative; top:-1px; }
        #calc-assistente .ca-linha--sub { border-top:1px solid var(--ui-border-soft); font-weight:600; color:var(--ui-text); }
        #calc-assistente .ca-linha--total { border-top:2px solid var(--ui-text); margin-top:.25rem; padding-top:.6rem; font-weight:700; font-size:1rem; color:var(--ui-text); }
        #calc-assistente .ca-grupo { font-size:.6875rem; font-weight:600; letter-spacing:.05em; text-transform:uppercase; color:var(--ui-text-faint); padding-top:.75rem; }
        #calc-assistente .ca-premissas { display:grid; grid-template-columns:minmax(7rem, 10rem) 1fr auto; column-gap:1rem; font-size:.875rem; }
        #calc-assistente .ca-premissas > * { padding:.5rem 0; border-top:1px solid var(--ui-border-soft); }
        #calc-assistente .ca-premissas > :nth-child(-n+3) { border-top:0; padding-top:0; }
        #calc-assistente .ca-premissas dt { color:var(--ui-text-muted); }
        #calc-assistente .ca-premissas dd { color:var(--ui-text); min-width:0; }
        #calc-assistente .ca-premissas button { font-size:.8125rem; color:var(--ui-text-muted); text-decoration:underline; background:none; border:0; padding-left:0; padding-right:0; cursor:pointer; justify-self:end; }
        #calc-assistente .ca-premissas button:hover { color:var(--ui-text); }
        @media (max-width:639px) { #calc-assistente .ca-premissas { grid-template-columns:1fr auto; } #calc-assistente .ca-premissas dt { grid-column:1 / -1; border-top:1px solid var(--ui-border-soft); padding-bottom:0; } #calc-assistente .ca-premissas dd, #calc-assistente .ca-premissas button { border-top:0; padding-top:.125rem; } #calc-assistente .ca-premissas > :first-child { border-top:0; } }
        #calc-assistente .ca-det summary { cursor:pointer; font-size:.875rem; font-weight:600; color:var(--ui-text); }
        #calc-assistente .ca-trechos { width:100%; font-size:.8125rem; border-collapse:collapse; margin-top:.375rem; }
        #calc-assistente .ca-trechos th { text-align:left; font-family:inherit; font-weight:600; color:var(--ui-text-muted); padding:.25rem .5rem .25rem 0; border-bottom:1px solid var(--ui-border-soft); }
        #calc-assistente .ca-trechos td { padding:.25rem .5rem .25rem 0; color:var(--ui-text-soft); border-bottom:1px solid var(--ui-border-soft); }
        #calc-assistente .ca-trechos .num { text-align:right; font-family:ui-monospace, SFMono-Regular, Menlo, monospace; }
        #calc-assistente .ca-trechos th.num { font-family:inherit; }
    </style>

    <h1 class="text-xl sm:text-2xl font-bold text-gray-900 mb-4">{{ $titulos[$fluxo] }}</h1>

    {{-- Passos: nome + resumo da resposta; os já respondidos voltam por clique. --}}
    <nav data-el="passos" class="ca-passos" aria-label="Etapas"></nav>

    <div id="assistente-erro" class="hidden mb-3 rounded border px-3 py-2 text-sm"
         style="background-color: var(--ui-tint-red-bg); border-color: var(--ui-tint-red-border); color: var(--ui-tint-red-text);"></div>

    @if($fluxo === 'sentenca')
        {{-- 1. Partes --}}
        <section data-etapa="partes" class="hidden ca-card">
            <div class="ca-bloco space-y-3">
                <h2 class="text-lg font-semibold text-gray-900">Quem são as partes?</h2>
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                    <label class="block"><span class="ca-rotulo">Exequente</span>
                        <input type="text" data-m="parte_autora" maxlength="255" placeholder="Opcional" class="auth-control w-full px-3 border border-gray-300 rounded text-sm"></label>
                    <label class="block"><span class="ca-rotulo">Executado</span>
                        <input type="text" data-m="parte_re" maxlength="255" placeholder="Opcional" class="auth-control w-full px-3 border border-gray-300 rounded text-sm"></label>
                    <label class="block"><span class="ca-rotulo">Número do processo</span>
                        <input type="text" data-m="numero_processo" maxlength="255" placeholder="Opcional" class="auth-control w-full px-3 border border-gray-300 rounded text-sm font-mono"></label>
                    <label class="block"><span class="ca-rotulo">Cliente</span>
                        <select data-m="cliente_id" class="auth-control w-full border border-gray-300 rounded text-sm">
                            <option value="">Sem cliente</option>
                            @foreach($clientes as $cli)<option value="{{ $cli['id'] }}">{{ $cli['nome'] }}</option>@endforeach
                        </select></label>
                </div>
                <p class="ca-ajuda">Opcionais. Servem para identificar o demonstrativo no PDF.</p>
            </div>
            <div class="ca-bloco space-y-2">
                <span class="ca-rotulo">O executado é</span>
                <div class="ca-opcoes ca-opcoes-2">
                    @foreach(['particular' => ['Particular', 'Pessoa física ou jurídica de direito privado'], 'fazenda' => ['Fazenda Pública', 'União, Estados, DF, Municípios, autarquias e fundações públicas']] as $v => [$rot, $nota])
                        <label class="ca-opcao">
                            <input type="radio" name="reu" value="{{ $v }}" data-r="reu">
                            <span><span class="ca-opcao-titulo">{{ $rot }}</span><span class="ca-opcao-nota">{{ $nota }}</span></span>
                        </label>
                    @endforeach
                </div>
                <p class="ca-ajuda">Define o regime legal de correção e juros: Lei 14.905/2024 para particulares, EC 113/2021 para a Fazenda.</p>
            </div>
        </section>

        {{-- 2. Condenação: valor, data-base e início dos juros --}}
        <section data-etapa="condenacao" class="hidden ca-card">
            <div class="ca-bloco space-y-3">
                <h2 class="text-lg font-semibold text-gray-900">Qual o valor da condenação?</h2>
                <div class="ca-opcoes ca-opcoes-3">
                    @foreach(['dano_moral' => 'Dano moral', 'dano_material' => 'Dano material', 'outro' => 'Contratual ou outra'] as $v => $rot)
                        <label class="ca-opcao">
                            <input type="radio" name="caso" value="{{ $v }}" data-r="caso"> <span class="ca-opcao-titulo">{{ $rot }}</span>
                        </label>
                    @endforeach
                </div>
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                    <label class="block"><span class="ca-rotulo">Valor da condenação</span>
                        <input type="text" inputmode="numeric" data-r="valor_cents" data-moeda placeholder="0,00" class="auth-control w-full px-3 border border-gray-300 rounded text-sm text-right font-mono"></label>
                    <label class="block"><span class="ca-rotulo">Correção monetária desde</span>
                        <input type="date" data-r="data_base" class="auth-control w-full px-3 border border-gray-300 rounded text-sm"></label>
                </div>
                <p data-el="ajuda-caso" class="ca-ajuda"
                   data-dano_moral="Dano moral: desde a data do arbitramento (Súm. 362 STJ)."
                   data-dano_material="Dano material: desde o efetivo prejuízo (Súm. 43 STJ)."
                   data-outro="Obrigação contratual: desde o vencimento. Demais casos: o termo fixado no título.">Escolha a natureza da condenação para ver o termo inicial da correção.</p>
                <p data-el="sugestao-valor" class="hidden ca-ajuda"></p>
            </div>
            <div class="ca-bloco space-y-2">
                <span class="ca-rotulo">Juros de mora desde</span>
                <div class="ca-opcoes ca-opcoes-3">
                    @foreach(['citacao' => 'A citação', 'evento' => 'O evento danoso', 'outra' => 'Outra data'] as $v => $rot)
                        <label class="ca-opcao">
                            <input type="radio" name="juros_desde" value="{{ $v }}" data-r="juros_desde"> <span class="ca-opcao-titulo">{{ $rot }}</span>
                        </label>
                    @endforeach
                </div>
                <input type="date" data-r="data_juros" aria-label="Data de início dos juros" class="auth-control w-full sm:w-1/2 px-3 border border-gray-300 rounded text-sm">
                <p class="ca-ajuda">Responsabilidade contratual: da citação (art. 405 CC). Extracontratual: do evento danoso (Súm. 54 STJ).</p>
            </div>
        </section>

        {{-- 3. Índice e juros --}}
        <section data-etapa="correcao" class="hidden ca-card space-y-3">
            <h2 class="text-lg font-semibold text-gray-900">Quais índice de correção e taxa de juros?</h2>
            <div class="ca-opcoes">
                <label class="ca-opcao">
                    <input type="radio" name="sentenca_fixou" value="0" data-r="sentenca_fixou">
                    <span><span class="ca-opcao-titulo">Padrão legal <span class="font-normal text-gray-500">· recomendado</span></span>
                        <span class="ca-opcao-nota" data-el="descricao-padrao"
                              data-particular="{{ $descricoes['particular'] }}" data-fazenda="{{ $descricoes['fazenda'] }}">{{ $descricoes['particular'] }}</span></span>
                </label>
                <label class="ca-opcao">
                    <input type="radio" name="sentenca_fixou" value="1" data-r="sentenca_fixou">
                    <span><span class="ca-opcao-titulo">Os fixados no título</span><span class="ca-opcao-nota">Informe o índice e a taxa definidos na sentença ou no acórdão.</span></span>
                </label>
            </div>
            <div data-el="bloco-fixou" class="hidden ca-extra grid grid-cols-1 sm:grid-cols-2 gap-3">
                <label class="block"><span class="ca-rotulo">Índice</span>
                    <select data-r="indice" class="auth-control w-full border border-gray-300 rounded text-sm">
                        @foreach($indicesComuns as $slug)<option value="{{ $slug }}">{{ $indices[$slug] }}</option>@endforeach
                        <optgroup label="Outros">
                            @foreach($indices as $slug => $rot)@if(!in_array($slug, $indicesComuns, true) && $slug !== 'taxa_legal')<option value="{{ $slug }}">{{ $rot }}</option>@endif @endforeach
                        </optgroup>
                    </select></label>
                <label class="block"><span class="ca-rotulo">Juros (% ao mês)</span>
                    <input type="text" inputmode="decimal" data-r="juros_taxa_mensal" placeholder="1" class="auth-control w-full px-3 border border-gray-300 rounded text-sm"></label>
                <label class="sm:col-span-2 flex items-start gap-2 text-sm text-gray-700">
                    <input type="checkbox" data-r="virada_legal" checked class="mt-0.5" style="accent-color:var(--ui-text)">
                    <span data-el="texto-virada" data-particular="Aplicar a Lei 14.905 a partir de 30/08/2024 (IPCA + Taxa Legal)" data-fazenda="Aplicar a EC 113 a partir de 09/12/2021 (SELIC)"></span>
                </label>
            </div>
        </section>

        {{-- 4. Honorários (+ art. 523, opcional e recolhido: é o caso menos comum) --}}
        <section data-etapa="honorarios" class="hidden ca-card">
            <div class="ca-bloco space-y-3">
                <h2 class="text-lg font-semibold text-gray-900">A sentença fixou honorários sucumbenciais?</h2>
                <div class="ca-opcoes ca-opcoes-3">
                    @foreach(['nao' => 'Não fixou', 'percentual' => 'Percentual', 'fixo' => 'Valor fixo'] as $v => $rot)
                        <label class="ca-opcao">
                            <input type="radio" name="sucumbencia" value="{{ $v }}" data-r="sucumbencia"> <span class="ca-opcao-titulo">{{ $rot }}</span>
                        </label>
                    @endforeach
                </div>
                <label data-quando="percentual" class="hidden block"><span class="ca-rotulo">Percentual (%)</span>
                    <input type="text" inputmode="decimal" data-r="sucumbencia_pct" placeholder="10" class="auth-control w-full sm:w-1/3 px-3 border border-gray-300 rounded text-sm"></label>
                <label data-quando="fixo" class="hidden block"><span class="ca-rotulo">Valor</span>
                    <input type="text" inputmode="numeric" data-r="sucumbencia_fixo_cents" data-moeda placeholder="0,00" class="auth-control w-full sm:w-1/3 px-3 border border-gray-300 rounded text-sm text-right font-mono"></label>
            </div>
            <div class="ca-bloco space-y-2">
                <label class="flex items-start gap-2 cursor-pointer">
                    <input type="checkbox" data-r="intimado_523" class="mt-1" style="accent-color:var(--ui-text)">
                    <span><span class="block text-sm font-medium text-gray-900">Executado intimado, sem pagamento voluntário em 15 dias</span>
                        <span class="ca-ajuda block">Acresce multa de 10% e honorários advocatícios de 10% (art. 523, §1º, CPC).</span></span>
                </label>
                <label data-el="bloco-intimacao" class="hidden block pl-6"><span class="ca-rotulo">Data da intimação</span>
                    <input type="date" data-r="data_intimacao" class="auth-control w-full sm:w-1/2 px-3 border border-gray-300 rounded text-sm"></label>
            </div>
        </section>
    @else
        {{-- 1. Valor e período --}}
        <section data-etapa="valor" class="hidden ca-card space-y-3">
            <h2 class="text-lg font-semibold text-gray-900">Qual valor atualizar?</h2>
            <div class="grid grid-cols-1 sm:grid-cols-3 gap-3">
                <label class="block"><span class="ca-rotulo">Valor</span>
                    <input type="text" inputmode="numeric" data-r="valor_cents" data-moeda placeholder="0,00" class="auth-control w-full px-3 border border-gray-300 rounded text-sm text-right font-mono"></label>
                <label class="block"><span class="ca-rotulo">Data-base</span>
                    <input type="date" data-r="data_base" class="auth-control w-full px-3 border border-gray-300 rounded text-sm"></label>
                <label class="block"><span class="ca-rotulo">Atualizar até</span>
                    <input type="date" data-r="data_calculo" class="auth-control w-full px-3 border border-gray-300 rounded text-sm"></label>
            </div>
        </section>

        {{-- 2. Índice e juros --}}
        <section data-etapa="indices" class="hidden ca-card">
            <div class="ca-bloco space-y-2">
                <h2 class="text-lg font-semibold text-gray-900">Qual índice e juros?</h2>
                <label class="block"><span class="ca-rotulo">Índice de correção</span>
                    <select data-r="indice" class="auth-control w-full sm:w-2/3 border border-gray-300 rounded text-sm">
                        @foreach($indicesComuns as $slug)<option value="{{ $slug }}">{{ $indices[$slug] }}</option>@endforeach
                        <optgroup label="Outros">
                            @foreach($indices as $slug => $rot)@if(!in_array($slug, $indicesComuns, true) && $slug !== 'taxa_legal')<option value="{{ $slug }}">{{ $rot }}</option>@endif @endforeach
                        </optgroup>
                    </select></label>
                <p class="ca-ajuda">Sem índice convencionado, aplica-se o IPCA (art. 389, parágrafo único, CC, na redação da Lei 14.905/2024).</p>
            </div>
            <div class="ca-bloco space-y-2">
                <span class="ca-rotulo">Juros</span>
                <div class="ca-opcoes ca-opcoes-2">
                    @foreach(['nao' => 'Sem juros', 'mensal' => 'Com juros ao mês'] as $v => $rot)
                        <label class="ca-opcao">
                            <input type="radio" name="juros" value="{{ $v }}" data-r="juros"> <span class="ca-opcao-titulo">{{ $rot }}</span>
                        </label>
                    @endforeach
                </div>
                <div data-el="bloco-juros" class="hidden ca-extra grid grid-cols-1 sm:grid-cols-2 gap-3">
                    <label class="block"><span class="ca-rotulo">Taxa (% ao mês)</span>
                        <input type="text" inputmode="decimal" data-r="juros_taxa_mensal" placeholder="1" class="auth-control w-full px-3 border border-gray-300 rounded text-sm"></label>
                    <label class="block"><span class="ca-rotulo">Desde</span>
                        <input type="date" data-r="data_juros" class="auth-control w-full px-3 border border-gray-300 rounded text-sm"></label>
                </div>
            </div>
        </section>
    @endif

    {{-- Resultado: total primeiro, depois de onde ele vem e o que foi considerado. A memória
         técnica fica recolhida (completa no PDF). --}}
    <section data-etapa="resultado" class="hidden space-y-4">
        {{-- Voltar sempre à mão: o resultado é longo, e a barra de baixo fica fora da tela. --}}
        <button type="button" data-acao="voltar" class="text-sm text-gray-600 hover:text-gray-900 underline">&larr; Voltar para as respostas</button>
        <div class="ca-card ca-res">
            <div class="flex items-start justify-between gap-3">
                <div class="min-w-0 flex-1">
                    <input type="text" data-m="titulo" maxlength="255" aria-label="Título do cálculo" title="Clique para renomear"
                           class="ca-res-titulo w-full text-base font-semibold text-gray-900 bg-transparent border-0 border-b border-dashed px-0 py-0.5 focus:ring-0">
                    <p data-el="identificacao" class="hidden text-xs text-gray-500 mt-1 truncate"></p>
                </div>
            </div>

            <div class="ca-res-hero">
                <span class="ca-rotulo">{{ $fluxo === 'sentenca' ? 'Total do débito' : 'Valor atualizado' }}</span>
                <p data-el="total" class="text-3xl sm:text-4xl font-bold text-gray-900 font-mono leading-tight">—</p>
                <div class="flex flex-wrap items-center gap-x-2 gap-y-1 mt-2 text-sm text-gray-600">
                    <label class="inline-flex items-center gap-2">atualizado até
                        <input type="date" data-r="data_calculo" aria-label="Data do cálculo" class="auth-control inline-block w-auto px-2 border border-gray-300 rounded text-sm"></label>
                    <span data-el="calculando" class="hidden text-gray-500">calculando…</span>
                </div>
                <p data-el="defasado" class="hidden ca-ajuda mt-1"></p>
            </div>

            <div data-el="barra" class="ca-barra" aria-hidden="true"></div>
            <dl data-el="decomposicao" class="ca-decomp"></dl>
            <div data-el="ressalvas" class="hidden mt-4 space-y-1"></div>

            <div class="flex flex-wrap items-center gap-2 mt-5 pt-4" style="border-top:1px solid var(--ui-border-soft)">
                <button type="button" data-acao="salvar" class="auth-control px-5 bg-gray-800 text-white rounded text-sm font-medium hover:bg-gray-700 disabled:opacity-50">{{ empty($salvo['id']) ? 'Salvar cálculo' : 'Salvar alterações' }}</button>
                <button type="button" data-acao="pdf" class="auth-control px-4 bg-white border border-gray-300 text-gray-700 rounded text-sm hover:bg-gray-50 disabled:opacity-50">Baixar PDF</button>
                <button type="button" data-acao="excel" class="auth-control px-4 bg-white border border-gray-300 text-gray-700 rounded text-sm hover:bg-gray-50 disabled:opacity-50">Planilha Excel</button>
            </div>
        </div>

        {{-- Premissas: o que o advogado confere antes de juntar o cálculo. Cada linha volta à etapa. --}}
        <div class="ca-card">
            <h2 class="text-sm font-semibold text-gray-900 mb-3">Parâmetros do cálculo</h2>
            <dl data-el="premissas" class="ca-premissas"></dl>
        </div>

        {{-- Atualização simples não tem etapa de partes: a identificação do PDF fica aqui, recolhida.
             No cumprimento de sentença ela é a etapa 1. --}}
        @if($fluxo !== 'sentenca')
        <details class="ca-card ca-det">
            <summary>Identificação no PDF (opcional)</summary>
            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3 mt-3">
                <input type="text" data-m="parte_autora" maxlength="255" placeholder="Parte autora" class="auth-control w-full px-2 border border-gray-300 rounded text-sm">
                <input type="text" data-m="parte_re" maxlength="255" placeholder="Parte ré" class="auth-control w-full px-2 border border-gray-300 rounded text-sm">
                <input type="text" data-m="numero_processo" maxlength="255" placeholder="Número do processo" class="auth-control w-full px-2 border border-gray-300 rounded text-sm font-mono">
                <select data-m="cliente_id" class="auth-control w-full border border-gray-300 rounded text-sm">
                    <option value="">Sem cliente</option>
                    @foreach($clientes as $cli)<option value="{{ $cli['id'] }}">{{ $cli['nome'] }}</option>@endforeach
                </select>
            </div>
        </details>
        @endif

        <details class="ca-card ca-det">
            <summary>Memória de cálculo</summary>
            <div class="mt-3 text-sm text-gray-700 space-y-3">
                <p data-el="regime" class="ca-ajuda"></p>
                <div data-el="memoria" class="space-y-3"></div>
                <p class="ca-ajuda">O PDF traz o demonstrativo discriminado, com os números-índice mês a mês e as fontes oficiais, apto a instruir o requerimento de cumprimento (art. 524 CPC).</p>
            </div>
        </details>

        <p class="text-sm text-gray-500">
            Precisa lançar parcelas, abater pagamentos parciais ou definir fases de índice?
            <a href="#" data-acao="avancado" class="underline text-gray-700">Abrir no modo avançado</a>
        </p>
    </section>

    <div data-el="navegacao" class="flex items-center justify-between mt-4">
        <button type="button" data-acao="voltar" class="auth-control px-4 bg-white border border-gray-300 text-gray-700 rounded text-sm hover:bg-gray-50">Voltar</button>
        <button type="button" data-acao="continuar" class="auth-control px-5 bg-gray-800 text-white rounded text-sm font-medium hover:bg-gray-700 disabled:opacity-50" disabled>Continuar</button>
    </div>
</div>
</div>

<script src="/js/calculo-assistente.js?v={{ filemtime(public_path('js/calculo-assistente.js')) }}"></script>
