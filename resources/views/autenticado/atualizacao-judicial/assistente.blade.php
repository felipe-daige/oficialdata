@php
    $indicesComuns = ['ipca', 'inpc', 'igpm', 'ipcae', 'selic'];
    $indices = collect(\App\Services\Correcao\CatalogoIndices::todos())
        ->map(fn ($i, $slug) => \App\Services\Correcao\CatalogoIndices::rotulo($slug))->all();
    $titulos = ['sentenca' => 'Cumprimento de sentença', 'atualizacao' => 'Atualizar um valor'];
@endphp

<div class="min-h-screen bg-gray-100">
<div class="ca-container"
     id="calc-assistente"
     data-fluxo="{{ $fluxo }}"
     data-usuario="{{ auth()->id() }}"
     data-revisao="{{ $salvo['revisao'] ?? 0 }}"
     data-rascunho="{{ !empty($salvo['rascunho']) ? '1' : '0' }}"
     data-salvo="{{ $salvo['id'] ?? '' }}"
     data-url-previa="{{ route('app.atualizacao-judicial.previa') }}"
     data-url-pdf="{{ route('app.atualizacao-judicial.exportar.pdf') }}"
     data-url-excel="{{ route('app.atualizacao-judicial.exportar.excel') }}">

    @if(!empty($processoVinculado))
        <p class="ca-ajuda" style="margin-bottom:1rem">
            <a href="{{ route('app.processos.show', $processoVinculado['id']) }}" data-link data-calculo-retorno
               style="display:inline-flex;align-items:center;min-height:44px;color:var(--ui-action)">Voltar ao processo {{ $processoVinculado['numero'] }}</a>
        </p>
    @endif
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
        #calc-assistente .ca-card { background:var(--ui-surface); border:1px solid var(--ui-border); border-radius:4px; padding:clamp(1.25rem, 3vw, 2rem); }
        #calc-assistente .ca-bloco + .ca-bloco { border-top:1px solid var(--ui-border-soft); margin-top:1.75rem; padding-top:1.75rem; }
        #calc-assistente .ca-rotulo { display:block; font-size:.875rem; font-weight:600; color:var(--ui-text-muted); margin-bottom:.375rem; }
        #calc-assistente .ca-ajuda { font-size:.875rem; color:var(--ui-text-muted); line-height:1.4; }
        #calc-assistente .ca-opcoes { display:grid; gap:.75rem; }
        @media (min-width:640px) { #calc-assistente .ca-opcoes-2 { grid-template-columns:repeat(2,1fr); } #calc-assistente .ca-opcoes-3 { grid-template-columns:repeat(3,1fr); } }
        #calc-assistente .ca-opcao { display:flex; align-items:flex-start; gap:.625rem; border:1px solid var(--ui-border); border-radius:4px; padding:1rem; min-height:56px; cursor:pointer; background:var(--ui-surface); transition:border-color .12s, box-shadow .12s; }
        #calc-assistente .ca-opcao:hover { border-color:var(--ui-border-strong); }
        #calc-assistente .ca-opcao:has(input:checked) { border-color:var(--ui-action); box-shadow:inset 0 0 0 1px var(--ui-action); background:var(--ui-tint-action-bg); }
        #calc-assistente .ca-opcao input { margin-top:.2rem; accent-color:var(--ui-action-solido); }
        #calc-assistente .ca-opcao-titulo { display:block; font-size:1rem; font-weight:600; color:var(--ui-text); }
        #calc-assistente .ca-opcao-nota { display:block; font-size:.875rem; color:var(--ui-text-muted); margin-top:.0625rem; }
        #calc-assistente .ca-virada { grid-column:1 / -1; min-width:0; border:2px solid var(--ui-action); border-radius:4px; padding:1rem; margin-top:.75rem; }
        #calc-assistente .ca-virada > p { margin:.5rem 0 1rem; font-size:1rem; font-weight:600; color:var(--ui-text); }
        #calc-assistente .ca-extra { border:1px solid var(--ui-border-soft); border-radius:4px; padding:1rem; background:var(--ui-surface-muted); }
        #calc-assistente.ca-container { width:100%; max-width:900px; margin:0 auto; padding:2rem 1.5rem 3rem; }
        #calc-assistente .ca-cabecalho { padding:1.5rem; margin-bottom:1.5rem; border-radius:4px; background:#1e293b; color:#fff; }
        #calc-assistente .ca-cabecalho h1 { font-size:clamp(1.25rem, 3vw, 1.5rem); font-weight:700; line-height:1.3; }
        #calc-assistente .ca-cabecalho p { margin-top:.5rem; font-size:.875rem; line-height:1.6; color:#e2e8f0; }
        #calc-assistente .ca-progresso { display:flex; justify-content:space-between; gap:1rem; margin-bottom:.75rem; font-size:.875rem; color:var(--ui-text-muted); }
        #calc-assistente .ca-progresso strong { color:var(--ui-text); font-weight:600; }
        #calc-assistente .ca-passos { display:grid; grid-template-columns:repeat(var(--ca-etapas, 4), minmax(0, 1fr)); gap:.75rem; margin-bottom:1.5rem; }
        #calc-assistente .ca-passo { display:flex; flex-direction:column; gap:.375rem; text-align:left; min-width:0; padding:.625rem 0; background:none; border:0; cursor:default; }
        #calc-assistente .ca-passo[data-ir] { cursor:pointer; }
        #calc-assistente .ca-passo-barra { height:4px; border-radius:2px; background:var(--ui-border); margin-bottom:.25rem; }
        #calc-assistente .ca-passo--feito .ca-passo-barra { background:var(--ui-action); }
        #calc-assistente .ca-passo--atual .ca-passo-barra { background:var(--ui-action-solido); }
        #calc-assistente .ca-passo-nome { font-size:.875rem; font-weight:600; color:var(--ui-text-muted); line-height:1.5; }
        #calc-assistente .ca-passo--atual .ca-passo-nome, #calc-assistente .ca-passo--feito .ca-passo-nome { color:var(--ui-text); }
        #calc-assistente .ca-passo-curto { display:none; }
        #calc-assistente .ca-passo-resumo { font-size:.875rem; color:var(--ui-text-muted); overflow-wrap:anywhere; line-height:1.5; }
        #calc-assistente .ca-passo[data-ir]:hover .ca-passo-nome { text-decoration:underline; }
        #calc-assistente .auth-control { min-height:44px; font-size:1rem; }
        #calc-assistente input, #calc-assistente select { max-width:100%; min-width:0; }
        #calc-assistente .ca-card, #calc-assistente .ca-bloco, #calc-assistente label { min-width:0; }
        #calc-assistente input[type="date"] { display:block; box-sizing:border-box; height:44px; min-height:44px; }
        #calc-assistente input[type="date"]::-webkit-date-and-time-value { min-height:1.5em; text-align:left; }
        #calc-assistente input[type="date"]::-webkit-datetime-edit { min-width:0; padding:0; }
        #calc-assistente h2 { margin-bottom:1rem; }
        #calc-assistente :is(button, a, input, select, summary):focus-visible { outline:3px solid var(--ui-focus); outline-offset:3px; }
        #calc-assistente .ca-opcao:focus-within { outline:3px solid var(--ui-focus); outline-offset:2px; }
        #calc-assistente .ca-navegacao { display:flex; flex-wrap:wrap; align-items:center; justify-content:space-between; gap:1rem; padding:1.25rem 0; }
        #calc-assistente .ca-navegacao-acoes { display:flex; align-items:center; gap:.75rem; margin-left:auto; }
        #calc-assistente .ca-primario { background:var(--ui-action-solido); color:#fff; min-width:148px; }
        #calc-assistente .ca-primario:disabled { opacity:.5; cursor:not-allowed; }
        @media (min-width:640px) {
            #calc-assistente.ca-container { padding-top:1rem; }
            #calc-assistente .ca-cabecalho { display:flex; align-items:center; gap:1.25rem; padding:1rem 1.25rem; margin-bottom:.75rem; }
            #calc-assistente .ca-cabecalho h1 { flex:none; font-size:1.25rem; }
            #calc-assistente .ca-cabecalho p { margin:0; line-height:1.4; }
            #calc-assistente .ca-progresso { margin-bottom:.25rem; }
            #calc-assistente .ca-passos { gap:.625rem; margin-bottom:.5rem; }
            #calc-assistente .ca-passo { gap:.125rem; padding:.25rem 0; }
            #calc-assistente .ca-passo-barra { margin-bottom:.125rem; }
            #calc-assistente .ca-passo-resumo { white-space:nowrap; overflow:hidden; text-overflow:ellipsis; }
            #calc-assistente .ca-navegacao--inferior { position:sticky; bottom:0; z-index:21; padding:.5rem 1rem; background:var(--ui-surface); border:1px solid var(--ui-border-soft); box-shadow:0 -4px 16px #00000012; }
            #calc-assistente .ca-navegacao--inferior [data-el="orientacao"] { display:none; }
            #calc-assistente[data-etapa="resultado"] .ca-navegacao--inferior { position:static; }
        }
        @media (max-width:639px) {
            #calc-assistente.ca-container { padding:1rem 1rem 2rem; }
            #calc-assistente .ca-cabecalho { padding:.875rem 1rem; margin-bottom:.875rem; }
            #calc-assistente .ca-cabecalho h1 { font-size:1.125rem; }
            #calc-assistente .ca-cabecalho p { display:none; }
            #calc-assistente input[type="date"] { width:100%; max-width:100%; min-width:0; appearance:none; -webkit-appearance:none; }
            #calc-assistente .ca-progresso { margin-bottom:.25rem; }
            #calc-assistente .ca-passo { min-width:0; min-height:44px; gap:.25rem; padding:.375rem 0; }
            #calc-assistente .ca-passo-nome { white-space:nowrap; }
            #calc-assistente .ca-passo-numero { display:block; }
            #calc-assistente .ca-passo-longo { display:none; }
            #calc-assistente .ca-passo-curto { display:inline; }
            #calc-assistente .ca-passo-resumo { display:none; }
            #calc-assistente .ca-passos { grid-template-columns:repeat(var(--ca-etapas, 4), minmax(0,1fr)); gap:.375rem; margin-bottom:.75rem; }
            #calc-assistente[data-fluxo="sentenca"] .ca-passos { grid-template-columns:.8fr .8fr 1.1fr 1.3fr; }
            #calc-assistente .ca-navegacao-acoes { width:100%; justify-content:space-between; }
        }
        #calc-assistente .ca-valor-inicial { display:block; max-width:24rem; padding:1rem; border:1px solid var(--ui-border-soft); border-radius:4px; background:var(--ui-surface-muted); }
        #calc-assistente .ca-valor-inicial input { min-height:56px; font-size:1.5rem; font-weight:600; }
        /* Resultado */
        #calc-assistente input[data-m="titulo"][aria-invalid="true"] { border-color:#b91c1c; box-shadow:0 0 0 1px #b91c1c; }
        #calc-assistente .ca-salvar { position:sticky; bottom:0; z-index:20; background:var(--ui-surface); border:1px solid var(--ui-border-strong); border-radius:4px; padding:1rem; padding-bottom:max(1rem, env(safe-area-inset-bottom)); box-shadow:0 -4px 16px #00000012; }
        #calc-assistente .ca-res-hero { padding:1.25rem; background:var(--ui-surface-muted); border:1px solid var(--ui-border-soft); border-radius:4px; }
        #calc-assistente .ca-barra { display:flex; height:8px; border-radius:4px; overflow:hidden; margin-top:1.25rem; background:var(--ui-border-soft); gap:2px; }
        #calc-assistente .ca-barra:empty { display:none; }
        #calc-assistente .ca-seg-1 { background:var(--ui-border-strong); }
        #calc-assistente .ca-seg-2 { background:var(--ui-text-muted); }
        #calc-assistente .ca-seg-3 { background:var(--ui-text-soft); }
        #calc-assistente .ca-seg-4 { background:var(--ui-text); }
        #calc-assistente .ca-seg-5 { background:var(--ui-action-solido); }
        #calc-assistente .ca-verba { display:grid; grid-template-columns:repeat(2, minmax(0,1fr)); gap:.75rem; align-items:start; padding:1rem; border:1px solid var(--ui-border-soft); border-radius:4px; background:var(--ui-surface-muted); }
        #calc-assistente .ca-verba-cabeca { grid-column:1 / -1; display:flex; justify-content:space-between; align-items:center; gap:.5rem; }
        #calc-assistente .ca-verba-cabeca strong { font-size:.875rem; color:var(--ui-text-muted); }
        #calc-assistente .ca-verba-descricao { grid-column:1 / -1; }
        #calc-assistente .ca-valores-grupo { display:grid; gap:.75rem; }
        #calc-assistente .ca-valores-grupo + .ca-valores-grupo { border-top:1px solid var(--ui-border-soft); margin-top:1rem; padding-top:1rem; }
        #calc-assistente .ca-valores-grupo h3 { font-size:1rem; font-weight:600; color:var(--ui-text); }
        #calc-assistente .ca-valores-grupo > button { justify-self:start; text-align:left; }
        #calc-assistente .ca-verba-valor { grid-column:1 / -1; max-width:20rem; width:100%; }
                @media (max-width:639px) { #calc-assistente .ca-verba { grid-template-columns:1fr; } }
        #calc-assistente .ca-link { color:var(--ui-action); font-size:.875rem; font-weight:600; min-height:44px; padding:0 .25rem; }
        #calc-assistente .ca-link:hover { text-decoration:underline; }
        #calc-assistente .ca-decomp { margin-top:1rem; font-size:.875rem; }
        #calc-assistente .ca-linha { display:flex; align-items:baseline; justify-content:space-between; gap:1rem; padding:.75rem 0; color:var(--ui-text-soft); }
        #calc-assistente .ca-linha dt { display:flex; align-items:baseline; gap:.5rem; min-width:0; }
        #calc-assistente .ca-linha dd { font-family:ui-monospace, SFMono-Regular, Menlo, monospace; white-space:nowrap; color:var(--ui-text); }
        #calc-assistente .ca-linha-nota { display:block; font-size:.875rem; color:var(--ui-text-muted); }
        #calc-assistente .ca-ponto { flex-shrink:0; width:8px; height:8px; border-radius:2px; position:relative; top:-1px; }
        #calc-assistente .ca-linha--sub { border-top:1px solid var(--ui-border-soft); font-weight:600; color:var(--ui-text); }
        #calc-assistente .ca-linha--total { border-top:2px solid var(--ui-text); margin-top:.25rem; padding-top:.6rem; font-weight:700; font-size:1rem; color:var(--ui-text); }
        #calc-assistente .ca-grupo { font-size:.875rem; font-weight:600; color:var(--ui-text-muted); padding-top:.75rem; }
        #calc-assistente .ca-premissas { display:grid; grid-template-columns:minmax(7rem, 10rem) 1fr auto; column-gap:1rem; font-size:.875rem; }
        #calc-assistente .ca-premissas > * { padding:.5rem 0; border-top:1px solid var(--ui-border-soft); }
        #calc-assistente .ca-premissas > :nth-child(-n+3) { border-top:0; padding-top:0; }
        #calc-assistente .ca-premissas dt { color:var(--ui-text-muted); }
        #calc-assistente .ca-premissas dd { color:var(--ui-text); min-width:0; }
        #calc-assistente .ca-premissas button { font-size:.875rem; color:var(--ui-text-muted); text-decoration:underline; background:none; border:0; padding-left:0; padding-right:0; cursor:pointer; justify-self:end; }
        #calc-assistente .ca-premissas button:hover { color:var(--ui-text); }
        @media (max-width:639px) { #calc-assistente .ca-premissas { grid-template-columns:1fr auto; } #calc-assistente .ca-premissas dt { grid-column:1 / -1; border-top:1px solid var(--ui-border-soft); padding-bottom:0; } #calc-assistente .ca-premissas dd, #calc-assistente .ca-premissas button { border-top:0; padding-top:.125rem; } #calc-assistente .ca-premissas > :first-child { border-top:0; } }
        #calc-assistente .ca-det summary { cursor:pointer; font-size:.875rem; font-weight:600; color:var(--ui-text); }
        #calc-assistente .ca-trechos { width:100%; font-size:.875rem; border-collapse:collapse; margin-top:.375rem; }
        #calc-assistente .ca-trechos th { text-align:left; font-family:inherit; font-weight:600; color:var(--ui-text-muted); padding:.25rem .5rem .25rem 0; border-bottom:1px solid var(--ui-border-soft); }
        #calc-assistente .ca-trechos td { padding:.25rem .5rem .25rem 0; color:var(--ui-text-soft); border-bottom:1px solid var(--ui-border-soft); }
        #calc-assistente .ca-trechos .num { text-align:right; font-family:ui-monospace, SFMono-Regular, Menlo, monospace; }
        #calc-assistente .ca-trechos th.num { font-family:inherit; }
        #calc-assistente [data-el="memoria"] { overflow-x:auto; }
        #calc-assistente [data-el="total"] { font-size:clamp(1.5rem, 5vw, 2.25rem); overflow-wrap:anywhere; }
        @media (max-width:639px) {
            #calc-assistente .ca-linha { flex-wrap:wrap; gap:.25rem; }
            #calc-assistente .ca-linha dt { width:100%; }
            #calc-assistente .ca-linha dd { margin-left:auto; }
        }
    </style>

    <header class="ca-cabecalho">
        <h1>{{ $titulos[$fluxo] }}</h1>
        <p>{{ $fluxo === 'sentenca' ? 'Informe os dados da sentença e confira o demonstrativo do débito ao final.' : 'Informe o valor e o período para calcular a correção e os juros.' }}</p>
    </header>
    <div class="ca-progresso" aria-live="polite">
        <strong data-el="etapa-atual"></strong>
        <span data-el="etapa-contagem"></span>
    </div>

    {{-- Passos: nome + resumo da resposta; os já respondidos voltam por clique. --}}
    <nav data-el="passos" class="ca-passos" aria-label="Etapas"></nav>

    @include('autenticado.calculos._autosave')

    <div id="assistente-erro" role="alert" class="hidden mb-3 rounded border px-3 py-2 text-sm"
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

        {{-- 2. Verbas do título: lista livre. O usuário DESCREVE cada verba (sugestões só no datalist) e
             informa as datas; opção fechada só onde muda a regra (natureza e situação). Cada linha vira
             um lançamento no AssistenteSentenca::verbas(). Desenhada pelo JS. --}}
        <section data-etapa="condenacao" class="hidden ca-card">
            <div class="ca-bloco space-y-3">
                <h2 class="text-lg font-semibold text-gray-900">Quais valores você quer cobrar?</h2>
                <p class="ca-ajuda">Informe o valor da condenação e as datas de início da correção e dos juros. Se houver mais de um valor, adicione abaixo.</p>
                <div data-el="lista-verbas" class="space-y-3"></div>
                <datalist id="sugestoes-verbas">@foreach(\App\Services\Correcao\AssistenteSentenca::SUGESTOES_VERBAS as $sug)<option value="{{ $sug }}"></option>@endforeach</datalist>
                <p data-el="sugestao-valor" class="hidden ca-ajuda"></p>
            </div>
        </section>

        {{-- 3. Índice e juros --}}
        <section data-etapa="correcao" class="hidden ca-card space-y-3">
            <h2 class="text-lg font-semibold text-gray-900">Como aplicar a correção e os juros?</h2>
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
                <fieldset class="ca-virada">
                    <legend class="ca-opcao-titulo">Mudança de correção e juros durante o período</legend>
                    <p class="ca-ajuda" data-el="texto-virada" data-particular="Aplicar a Lei 14.905 a partir de 30/08/2024 (IPCA + Taxa Legal)" data-fazenda="Aplicar a EC 113 a partir de 09/12/2021 (SELIC)"></p>
                    <div class="ca-opcoes ca-opcoes-2">
                        <label class="ca-opcao">
                            <input type="radio" name="virada_legal" data-r="virada_legal" value="1">
                            <span><span class="ca-opcao-titulo">Sim, aplicar a mudança</span><span class="ca-opcao-nota">Usar os índices da sentença até a mudança e a regra indicada acima a partir dessa data.</span></span>
                        </label>
                        <label class="ca-opcao">
                            <input type="radio" name="virada_legal" data-r="virada_legal" value="0">
                            <span><span class="ca-opcao-titulo">Não, manter os da sentença</span><span class="ca-opcao-nota">Usar o índice e a taxa informados até o final do cálculo.</span></span>
                        </label>
                    </div>
                </fieldset>
            </div>
        </section>

        {{-- 4. Honorários (+ art. 523, opcional e recolhido: é o caso menos comum). Custas são verbas da
             etapa 2; aqui só a base do 523, quando houver custas. --}}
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
                    <input type="text" inputmode="decimal" data-r="sucumbencia_fixo_cents" data-moeda placeholder="0,00" class="auth-control w-full sm:w-1/3 px-3 border border-gray-300 rounded text-sm text-right font-mono"></label>
            </div>
            <div data-el="bloco-custas-523" class="hidden ca-bloco space-y-2">
                <span class="ca-opcao-titulo">Base de cálculo da multa e dos honorários do art. 523, §1º, do CPC</span>
                <div class="ca-opcoes ca-opcoes-2">
                    <label class="ca-opcao">
                        <input type="radio" name="custas_base_523" value="1" data-r="custas_base_523">
                        <span><span class="ca-opcao-titulo">Condenação + custas <span class="font-normal text-gray-500">· recomendado</span></span><span class="ca-opcao-nota">Débito acrescido de custas (art. 523, caput, do CPC; STJ, REsp 1.757.033).</span></span>
                    </label>
                    <label class="ca-opcao">
                        <input type="radio" name="custas_base_523" value="0" data-r="custas_base_523">
                        <span><span class="ca-opcao-titulo">Somente a condenação</span><span class="ca-opcao-nota">Custas e despesas somadas ao débito, fora da base da multa e dos honorários.</span></span>
                    </label>
                </div>
                <p class="ca-ajuda">Aparece porque há custas e despesas entre as verbas. Aplica-se apenas se não houver pagamento voluntário no prazo.</p>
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
        <section data-etapa="valor" class="hidden ca-card">
            <div class="ca-bloco space-y-3">
                <h2 class="text-lg font-semibold text-gray-900">Qual valor você quer atualizar?</h2>
                <label class="ca-valor-inicial"><span class="ca-rotulo">Valor original (R$)</span>
                    <input type="text" inputmode="decimal" data-r="valor_cents" data-moeda placeholder="0,00" aria-describedby="ca-valor-ajuda" class="auth-control w-full px-3 border border-gray-300 rounded font-mono"></label>
                <p id="ca-valor-ajuda" class="ca-ajuda">Informe o valor antes da correção e dos juros.</p>
                @if(!empty($processoVinculado))
                    <p class="ca-ajuda">O valor sugerido é o valor da causa na distribuição. Confira a base e as datas antes de calcular.</p>
                @endif
            </div>
            <div class="ca-bloco space-y-3">
                <h3 class="text-base font-semibold text-gray-900">Período da atualização</h3>
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                    <label class="block"><span class="ca-rotulo">Data do valor original</span>
                        <input type="date" data-r="data_base" aria-describedby="ca-periodo-ajuda" class="auth-control w-full px-3 border border-gray-300 rounded text-sm"></label>
                    <label data-el="data-final-unica" class="block"><span class="ca-rotulo">Atualizar até</span>
                        <input type="date" data-r="data_calculo" aria-describedby="ca-periodo-ajuda" class="auth-control w-full px-3 border border-gray-300 rounded text-sm"></label>
                </div>
                <p id="ca-periodo-ajuda" class="ca-ajuda">A data final começa em hoje. Altere se precisar calcular para outra data.</p>
            </div>
            <div class="ca-bloco space-y-3">
                <h3 class="text-base font-semibold text-gray-900">Como será o pagamento?</h3>
                <div class="ca-opcoes ca-opcoes-2">
                    @foreach(['unico' => ['Valor único', 'Atualizar até uma única data.'], 'parcelado' => ['Em parcelas', 'Dividir o valor e atualizar cada parcela até o vencimento.']] as $v => [$rot, $nota])
                        <label class="ca-opcao"><input type="radio" name="pagamento" value="{{ $v }}" data-r="pagamento"><span><span class="ca-opcao-titulo">{{ $rot }}</span><span class="ca-opcao-nota">{{ $nota }}</span></span></label>
                    @endforeach
                </div>
                <div data-el="bloco-parcelas" class="hidden ca-extra grid grid-cols-1 sm:grid-cols-2 gap-3">
                    <label class="block"><span class="ca-rotulo">Quantidade de parcelas</span><input type="number" data-r="quantidade_parcelas" min="2" max="100" step="1" inputmode="numeric" placeholder="Ex.: 5" class="auth-control w-full px-3 border border-gray-300 rounded text-sm"></label>
                    <label data-el="primeiro-vencimento-mensal" class="block"><span class="ca-rotulo">Primeiro vencimento</span><input type="date" data-r="primeiro_vencimento" class="auth-control w-full px-3 border border-gray-300 rounded text-sm"></label>
                    <label class="sm:col-span-2 flex items-center gap-3 text-sm text-gray-900" style="min-height:44px"><input type="checkbox" data-r="personalizar_vencimentos"><span>Escolher o vencimento de cada parcela</span></label>
                    <div data-el="vencimentos-personalizados" class="hidden sm:col-span-2 space-y-3">
                        <p class="ca-ajuda">Altere as datas abaixo, em ordem de vencimento. Cada parcela terá correção e juros calculados até a sua data.</p>
                        <div data-el="campos-vencimentos" class="grid grid-cols-1 sm:grid-cols-2 gap-3"></div>
                    </div>
                    <p data-el="ajuda-vencimentos-mensais" class="ca-ajuda sm:col-span-2">Vencimentos no mesmo dia dos meses seguintes. Se o mês não tiver esse dia, usamos seu último dia. O valor original é dividido; correção e juros simples são calculados até cada vencimento, por isso as parcelas podem ter valores diferentes.</p>
                </div>
            </div>
        </section>

        {{-- 2. Índice e juros --}}
        <section data-etapa="indices" class="hidden ca-card">
            <div class="ca-bloco space-y-2">
                <h2 class="text-lg font-semibold text-gray-900">Como atualizar esse valor?</h2>
                <label class="block"><span class="ca-rotulo">Índice de correção</span>
                    <select data-r="indice" class="auth-control w-full sm:w-2/3 border border-gray-300 rounded text-sm">
                        <option value="nenhum">Sem correção monetária</option>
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
                    @foreach(['nao' => ['Sem juros', 'Aplicar somente a correção monetária.'], 'mensal' => ['Com juros ao mês', 'Adicionar uma taxa mensal a partir da data informada.']] as $v => [$rot, $nota])
                        <label class="ca-opcao">
                            <input type="radio" name="juros" value="{{ $v }}" data-r="juros">
                            <span><span class="ca-opcao-titulo">{{ $rot }}</span><span class="ca-opcao-nota">{{ $nota }}</span></span>
                        </label>
                    @endforeach
                </div>
                <div data-el="bloco-juros" class="hidden ca-extra grid grid-cols-1 sm:grid-cols-2 gap-3">
                    <label class="block"><span class="ca-rotulo">Taxa (% ao mês)</span>
                        <input type="text" inputmode="decimal" data-r="juros_taxa_mensal" placeholder="1" class="auth-control w-full px-3 border border-gray-300 rounded text-sm"></label>
                    <label class="block"><span class="ca-rotulo">Juros a partir de</span>
                        <label data-el="bloco-juros-outra" class="hidden block">
                    <span class="ca-rotulo">O que marca o início dos juros? (opcional)</span>
                    <input type="text" data-r="juros_outra" maxlength="100" placeholder="Ex.: Vencimento da obrigação" class="auth-control w-full px-3 border border-gray-300 rounded text-sm">
                    <span class="ca-ajuda">Essa descrição aparecerá no resultado, no PDF e no Excel.</span>
                </label>
                <input type="date" data-r="data_juros" class="auth-control w-full px-3 border border-gray-300 rounded text-sm"></label>
                </div>
            </div>
        </section>
    @endif

    <style>
        #calc-assistente[data-pagamento="parcelado"] .ca-salvar { position:static; }
        #calc-assistente [data-el="periodo-resultado"].hidden { display:none !important; }
        #calc-assistente .ca-parcela { display:flex; flex-wrap:wrap; justify-content:space-between; gap:.5rem; padding:.85rem 0; border-bottom:1px solid var(--ui-border); color:var(--ui-text); font-size:1rem; }
        #calc-assistente .ca-parcela small { display:block; font-size:14px; color:var(--ui-muted); }
    </style>
    {{-- Resultado: total primeiro, depois de onde ele vem e o que foi considerado. A memória
         técnica fica recolhida (completa no PDF). --}}
    <section data-etapa="resultado" class="hidden space-y-4">
        {{-- Voltar sempre à mão: o resultado é longo, e a barra de baixo fica fora da tela. --}}
        <button type="button" data-acao="voltar" class="text-sm text-gray-600 hover:text-gray-900 underline">&larr; Voltar para as respostas</button>
        <div class="ca-card ca-res">
            <p data-el="identificacao" class="hidden text-sm text-gray-500 break-words mb-3"></p>

            <div class="ca-res-hero">
                <span data-el="rotulo-total" class="ca-rotulo">{{ $fluxo === 'sentenca' ? 'Total do débito' : 'Valor atualizado' }}</span>
                <p data-el="total" class="text-3xl sm:text-4xl font-bold text-gray-900 font-mono leading-tight">-</p>
                <div class="flex flex-wrap items-center gap-x-2 gap-y-1 mt-2 text-sm text-gray-600">
                    <label data-el="periodo-resultado" class="inline-flex items-center gap-2">atualizado até
                        <input type="date" data-el="data-resultado" data-r="data_calculo" aria-label="Data do cálculo" class="auth-control inline-block w-auto px-2 border border-gray-300 rounded text-sm"></label>
                    <span data-el="calculando" class="hidden text-gray-500">calculando…</span>
                </div>
                <p data-el="defasado" class="hidden ca-ajuda mt-1"></p>
            </div>

            <div data-el="barra" class="ca-barra" aria-hidden="true"></div>
            <dl data-el="decomposicao" class="ca-decomp"></dl>
            <div data-el="ressalvas" class="hidden mt-4 space-y-1"></div>


        </div>

            <section data-el="parcelas-resultado" class="hidden ca-card">
            <h2 class="text-lg font-semibold text-gray-900">Parcelas e vencimentos</h2>
            <p class="ca-ajuda">Juros simples, proporcionais aos dias decorridos (mês de 30 dias), sobre cada parte do valor original.</p>
            <div data-el="lista-parcelas"></div>
        </section>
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
            <p class="ca-ajuda mt-3">Preencha apenas se quiser identificar as partes e o processo no documento.</p>
            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3 mt-3">
                <label class="block"><span class="ca-rotulo">Parte autora</span>
                    <input type="text" data-m="parte_autora" maxlength="255" placeholder="Opcional" class="auth-control w-full px-3 border border-gray-300 rounded text-sm"></label>
                <label class="block"><span class="ca-rotulo">Parte ré</span>
                    <input type="text" data-m="parte_re" maxlength="255" placeholder="Opcional" class="auth-control w-full px-3 border border-gray-300 rounded text-sm"></label>
                <label class="block"><span class="ca-rotulo">Número do processo</span>
                    <input type="text" data-m="numero_processo" maxlength="255" placeholder="Opcional" class="auth-control w-full px-3 border border-gray-300 rounded text-sm font-mono"></label>
                <label class="block"><span class="ca-rotulo">Cliente</span>
                    <select data-m="cliente_id" class="auth-control w-full border border-gray-300 rounded text-sm">
                        <option value="">Sem cliente</option>
                        @foreach($clientes as $cli)<option value="{{ $cli['id'] }}">{{ $cli['nome'] }}</option>@endforeach
                    </select></label>
            </div>
        </details>
        @endif

        <details class="ca-card ca-det">
            <summary>Memória de cálculo</summary>
            <div class="mt-3 text-sm text-gray-700 space-y-3">
                <p data-el="regime" class="ca-ajuda"></p>
                <div data-el="memoria" class="space-y-3"></div>
                <p class="ca-ajuda">{{ $fluxo === 'sentenca' ? 'O PDF traz o demonstrativo discriminado, com os números-índice mês a mês e as fontes oficiais, apto a instruir o requerimento de cumprimento (art. 524 CPC).' : 'O PDF traz o valor original, a correção, os juros e os índices utilizados, com as fontes oficiais.' }}</p>
            </div>
        </details>


            {{-- Nome OBRIGATÓRIO, digitado pelo usuário (2026-09-25): o título sugerido virava
                 nome sem ninguém ver, e a listagem de /app/calculos enchia de "Cumprimento de
                 sentença — 25/09/2026". A sugestão fica só no placeholder. --}}
            <div class="ca-salvar">
                <label for="ca-nome" class="block text-sm font-semibold text-gray-700 mb-1">Nome do cálculo (opcional)</label>
                <div class="flex flex-wrap items-center gap-2">
                    <input type="text" id="ca-nome" data-m="titulo" maxlength="255"
                           class="auth-control flex-1 px-2 border border-gray-300 rounded text-sm" style="min-width:0; flex-basis:16rem">
                    <button type="button" data-acao="salvar" class="ca-primario auth-control px-5 rounded text-sm font-medium disabled:opacity-50">Salvar agora</button>
                </div>
                <p data-el="titulo-erro" class="hidden text-sm mt-1" style="color:#b91c1c">Você pode dar um nome ao cálculo.</p>
                <p class="ca-ajuda mt-1">Salvo, ele aparece em <a href="/app/calculos" data-link class="underline">Cálculos</a>.</p>
                @if(!empty($processoVinculado))
                    <a href="{{ route('app.processos.show', $processoVinculado['id']) }}" data-link data-calculo-retorno data-calculo-concluir
                       class="auth-control inline-flex items-center mt-3 underline" style="color:var(--ui-action)">Concluir e voltar ao processo</a>
                @endif
                <div class="flex flex-wrap items-center gap-2 mt-3">
                    <button type="button" data-acao="pdf" data-modelo-pdf="simples" title="Identificação, resumo dos valores e total devido" class="auth-control px-4 bg-white border border-gray-300 text-gray-700 rounded text-sm hover:bg-gray-50 disabled:opacity-50">PDF simples</button>
                    <button type="button" data-acao="pdf" data-modelo-pdf="completo" title="Inclui lançamentos, índices e fatores de correção" class="auth-control px-4 bg-white border border-gray-300 text-gray-700 rounded text-sm hover:bg-gray-50 disabled:opacity-50">PDF completo</button>
                    <button type="button" data-acao="excel" class="auth-control px-4 bg-white border border-gray-300 text-gray-700 rounded text-sm hover:bg-gray-50 disabled:opacity-50">Planilha Excel</button>
                </div>
                @if(!empty($bensPenhora))
                    <label class="flex items-center gap-3 text-sm mt-2" style="min-height:44px;color:var(--ui-text)">
                        <input type="checkbox" data-incluir-bens checked style="accent-color:var(--ui-text)">
                        <span>Incluir Bens à Penhora no PDF</span>
                    </label>
                @endif
            </div>
    </section>

    <div data-el="navegacao" class="ca-navegacao ca-navegacao--inferior">
        <p data-el="orientacao" class="ca-ajuda"></p>
        <div class="ca-navegacao-acoes">
        <button type="button" data-acao="voltar" class="auth-control px-4 bg-white border border-gray-300 text-gray-700 rounded text-sm hover:bg-gray-50">Voltar</button>
        <button type="button" data-acao="continuar" class="ca-primario auth-control px-5 rounded text-sm font-medium disabled:opacity-50" disabled>Continuar</button>
        </div>
    </div>
</div>
</div>

<script src="/js/calculo-autosave.js?v={{ filemtime(public_path('js/calculo-autosave.js')) }}"></script>
<script src="/js/calculo-assistente.js?v={{ filemtime(public_path('js/calculo-assistente.js')) }}"></script>
