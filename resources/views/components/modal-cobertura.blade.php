@props([
    // Id do elemento: quem já tem JS próprio (a vigilância) passa o dele para não perder o
    // controle que já existe; quem não tem usa o toggler genérico daqui.
    'id' => 'modal-cobertura',
    // A lista NÃO tem default de conveniência: os produtos cobrem conjuntos DIFERENTES
    // (`coberturaDetalhada()` = tudo que se vende; `coberturaPorDocumento()` = só quem aceita
    // CPF/CNPJ). Um default silencioso faria uma das telas anunciar a cobertura da outra.
    'tribunais' => [],
    'titulo' => 'Cobertura e limites',
    'subtitulo' => null,
    // Nome do plano do comprador. Só aparece quando as linhas trazem `precos`: o preço da lista é
    // o DELE (escada por plano), e sem dizer qual plano está precificado a coluna lê como preço de
    // tabela — que é justamente o que ela não é.
    'plano' => null,
    // Unidade da cobrança na LEGENDA da lista. O monitoramento cobra por varredura ("verificação");
    // um produto de assinatura passa a dele. Fica em prop porque a legenda mora ao lado dos números
    // e não pode dizer a unidade de outro produto.
    'unidadePreco' => 'verificação',
    // Expressão JS de fechamento, para a tela que coordena outras caixas junto. Sem ela vale o
    // `coberturaModal(id, false)` daqui (a vigilância usa o padrão desde 2026-10-16).
    'fechar' => null,
    'z' => 50,
    // 'padrao' | 'denso'. O denso é o mesmo conteúdo com MENOS moldura: sem os dois cards do topo
    // (o slot `resumo` diz o mesmo em uma linha), sem o quadro em volta da lista, o limite como
    // bloco âmbar compacto, e sem a barra do botão Fechar (a faixa tem o X, e Esc
    // e o clique no fundo já fechavam). Para a tela cujo usuário abre o modal para CONSULTAR a
    // lista, não para ler a explicação.
    'variante' => 'padrao',
    // A busca lista fontes/graus; o monitoramento agrupa por tribunal. Não misturar contagens.
    'itemSingular' => 'tribunal',
    'itemPlural' => 'tribunais',
    'rotuloColuna' => null,
])
@php
    $cobertos = collect($tribunais)->sort(fn ($a, $b) => strnatcasecmp($a['sigla'], $b['sigla']))->values();
    $denso = $variante === 'denso';
    $externo = (bool) $fechar;
    $fecharJs = $fechar ?: "coberturaModal('".$id."', false)";
    // Preço é OPCIONAL no componente: quem anota (`PrecoMonitoramento::anotarCobertura`) é o
    // monitoramento, cobrado por varredura. A vigilância de partes usa a mesma lista com cobrança
    // MENSAL por parte — herdar aqui um "R$ 0,30 por verificação" seria preço de outro produto.
    $temPreco = $cobertos->contains(fn ($item) => ($item['precos'] ?? []) !== []);
@endphp

@once
    <script>
        /**
         * Abre/fecha um modal de cobertura para quem NÃO traz o próprio controle.
         *
         * Centraliza sobre a ÁREA DE CONTEÚDO, não sobre a janela: a sidebar ocupa 256px à
         * esquerda no desktop, então "centro da viewport" cai visivelmente torto. No mobile ela é
         * `fixed` e sai do fluxo — aí o deslocamento tem que ser zero.
         *
         * Trava o scroll do corpo enquanto está aberto: sem isso a roda do mouse rolava a página
         * ATRÁS do modal, e a tela reaparecia em outro ponto ao fechar. A vigilância já fazia isso
         * no `vigilanciaCaixa`; as três telas agora se comportam igual.
         */
        window.coberturaModal = function (id, abrir) {
            const caixa = document.getElementById(id);

            if (!caixa) return;

            if (abrir) caixa.__coberturaFoco = document.activeElement;
            caixa.classList.toggle('hidden', !abrir);
            caixa.classList.toggle('flex', abrir);

            if (abrir) {
                const sidebar = document.querySelector('.sidebar');
                const desloca = sidebar && getComputedStyle(sidebar).position === 'sticky' ? sidebar.offsetWidth : 0;
                caixa.style.paddingLeft = desloca ? desloca + 'px' : '';
                (caixa.querySelector('input[type="search"]') || caixa.querySelector('button'))?.focus();
            } else if (caixa.__coberturaFoco?.isConnected && caixa.__coberturaFoco.getClientRects().length) {
                caixa.__coberturaFoco.focus();
            }

            // Só devolve o scroll quando NENHUM modal continua aberto — nem outro deste tipo, nem
            // o modal HOSPEDEIRO que abriu este (a busca por CPF/CNPJ marca-se com
            // `data-trava-scroll`). Sem contar o hospedeiro, fechar a cobertura destravava a
            // página com o modal de baixo ainda na frente, e ela rolava atrás dele.
            const aberto = document.querySelector('[data-cobertura-modal]:not(.hidden), [data-trava-scroll]:not(.hidden)') !== null;
            document.body.style.overflow = aberto ? 'hidden' : '';
        };

        // Esc fecha. Listener em `document` (a tecla não chega ao modal) com flag GLOBAL: o SPA
        // reinjeta a view sem recarregar a página e cada visita empilharia mais um handler.
        // Quem trouxe controle próprio (`data-cobertura-externo`) fica de fora: a tela dele tem o
        // seu Esc, que coordena os OUTROS modais da página junto.
        if (!window.__coberturaEscLigado) {
            window.__coberturaEscLigado = true;
            document.addEventListener('keydown', function (e) {
                if (e.key === 'Tab') {
                    const caixa = document.querySelector('[data-cobertura-modal]:not([data-cobertura-externo]):not(.hidden)');
                    if (!caixa) return;
                    const controles = [...caixa.querySelectorAll('button, input, a[href], [tabindex="0"]')].filter(el => !el.disabled && el.getClientRects().length);
                    const primeiro = controles[0], ultimo = controles[controles.length - 1];
                    if ((e.shiftKey && document.activeElement === primeiro) || (!e.shiftKey && document.activeElement === ultimo) || !caixa.contains(document.activeElement)) {
                        e.preventDefault();
                        (e.shiftKey ? ultimo : primeiro)?.focus();
                    }
                    return;
                }
                if (e.key !== 'Escape') return;

                document.querySelectorAll('[data-cobertura-modal]:not([data-cobertura-externo]):not(.hidden)').forEach(function (caixa) {
                    window.coberturaModal(caixa.id, false);
                    // Marca o EVENTO: este modal costuma abrir por dentro de outro (a busca por
                    // CPF/CNPJ), e o Esc do modal de baixo escuta o mesmo `document`. Sem a marca,
                    // um Esc fechava os dois de uma vez e levava junto o documento já digitado.
                    // A marca funciona em qualquer ordem de listener — quem roda depois vê.
                    e.__coberturaFechou = true;
                });
            });
        }
    </script>
@endonce

{{-- ═══════════════════════════════════════════════════════════════════════════════════════════
     Modal de cobertura — ESQUELETO CANÔNICO das três telas (painel, acervo e vigilância)

     A pergunta é sempre a mesma ("vocês atendem o meu tribunal, quanto custa e o que NÃO cobre?"),
     então a resposta tem sempre a mesma forma e a mesma ordem:

        1. faixa navy com título e assunto        (§Faixa NAVY do design system)
        2. O QUE FAZEMOS   — slot `promessa`
        3. COMO COBRAMOS   — slot `cobranca`  (opcional)
        4. TRIBUNAIS COBERTOS — a lista, desenhada aqui (contagem, instâncias, preço)
        5. O QUE NÃO COBRIMOS — slot `limite`, sempre em âmbar
        6. nota fina        — slot `nota`

     O que muda entre as telas é só o CONTEÚDO desses slots e a lista recebida. Ordem, chrome e
     rótulos vivem aqui: quando a estrutura era livre por tela, o limite aparecia no meio numa e no
     fim na outra, e o preço às vezes não aparecia.

     O slot padrão (sem nome) ainda é aceito e cai depois da lista — compatibilidade para uma
     chamada nova que precise de um bloco fora do esqueleto; o normal é usar os nomeados.
     ═══════════════════════════════════════════════════════════════════════════════════════════ --}}
@if($denso)
@php
    // Por justiça, na ordem em que o cliente procura. A sigla decide (a busca por documento também
    // passa por aqui e nem toda linha traz o segmento J.TR).
    $ordemGrupos = ['Justiça Estadual', 'Justiça Federal', 'Justiça do Trabalho', 'Outros tribunais'];
    $grupos = $cobertos->groupBy(fn (array $item) => match (true) {
        str_starts_with(strtoupper((string) $item['sigla']), 'TRT') => 'Justiça do Trabalho',
        str_starts_with(strtoupper((string) $item['sigla']), 'TRF') => 'Justiça Federal',
        str_starts_with(strtoupper((string) $item['sigla']), 'TJ') => 'Justiça Estadual',
        default => 'Outros tribunais',
    })->sortBy(fn ($itens, string $grupo) => array_search($grupo, $ordemGrupos, true));
    // Filtro por sistema: quantas linhas cada sistema alcança, na ordem de `orgaos.sistemas`.
    $porSistema = [];
    foreach ($cobertos as $item) {
        foreach (collect($item['sistemas'] ?? [])->pluck('codigo')->unique() as $codigo) {
            $porSistema[$codigo] = ($porSistema[$codigo] ?? 0) + 1;
        }
    }
    $ordemSistemas = array_flip(array_keys((array) config('orgaos.sistemas', [])));
    uksort($porSistema, fn ($a, $b) => ($ordemSistemas[$a] ?? 99) <=> ($ordemSistemas[$b] ?? 99));
    $rotuloValor = $rotuloColuna ?? ($temPreco ? 'Valor' : '');
@endphp
@once
<style>
    .cobertura-painel { --cob-colunas: minmax(0, 1fr) minmax(0, 1.3fr) 130px; width: min(1040px, 100%); max-height: 94dvh; display: flex; flex-direction: column; overflow: hidden; border-radius: 12px; background: var(--ui-surface); color: var(--ui-text); box-shadow: 0 24px 64px #0f172a40; }
    /* Faixa nos números do cabeçalho canônico (`x-modal-cabecalho`): 18/20px, X 44px, cantos 12/16. */
    .cobertura-topo { padding: 18px 24px; display: flex; align-items: flex-start; gap: 24px; background: var(--ui-action-solido); color: white; }
    .cobertura-topo h2 { font-size: 20px; line-height: 1.3; font-weight: 700; }
    .cobertura-topo p { margin-top: 4px; font-size: 14px; line-height: 1.5; color: #bfd4ec; }
    .cobertura-fechar { margin-left: auto; width: 44px; height: 44px; display: grid; place-items: center; flex-shrink: 0; border: 1px solid rgba(255,255,255,.3); border-radius: 8px; }
    .cobertura-fechar:hover { background: rgba(255,255,255,.1); }
    .cobertura-layout { min-height: 0; display: grid; grid-template-columns: 250px minmax(0, 1fr); overflow-y: auto; }
    .cobertura-contexto { padding: 18px 22px; background: var(--ui-surface-muted); border-right: 1px solid var(--ui-border); }
    .cobertura-total { display: flex; align-items: center; gap: 12px; margin-bottom: 16px; color: var(--ui-action); }
    .cobertura-total strong { font-size: 36px; line-height: 1; font-weight: 700; letter-spacing: -2px; }
    .cobertura-total span { font-size: 14px; line-height: 1.4; }
    .cobertura-contexto h3 { font-size: 16px; font-weight: 600; margin-bottom: 8px; }
    .cobertura-explicacao { font-size: 14px; line-height: 1.45; color: var(--ui-text-soft); }
    .cobertura-aviso { margin-top: 16px; padding-top: 14px; border-top: 1px solid var(--ui-tint-amber-border); }
    .cobertura-aviso h3 { color: var(--ui-tint-amber-text); }
    .cobertura-aviso p + p { margin-top: 8px; }
    .cobertura-catalogo { padding: 20px 24px 24px; min-width: 0; }
    .cobertura-busca { display: flex; align-items: center; gap: 10px; padding: 0 14px; border: 1px solid var(--ui-border); border-radius: 6px; background: var(--ui-surface); }
    .cobertura-busca:focus-within { outline: 2px solid var(--ui-action); outline-offset: 2px; }
    .cobertura-busca input { width: 100%; min-width: 0; height: 46px; border: 0; outline: 0; box-shadow: none; background: transparent; color: var(--ui-text); font-size: 16px; }
    .cobertura-busca input:focus { outline: none !important; box-shadow: none !important; }
    .cobertura-cobranca { padding: 12px 14px; margin-bottom: 16px; border: 1px solid var(--ui-border); border-radius: 6px; background: var(--ui-surface-muted); color: var(--ui-text-soft); font-size: 14px; line-height: 1.5; }
    /* Filtro por sistema: o mesmo logo que aparece na linha, para o olho ligar um ao outro. */
    .cobertura-filtros { display: flex; flex-wrap: wrap; gap: 8px; margin-top: 12px; }
    .cobertura-filtro { display: inline-flex; align-items: center; gap: 6px; min-height: 36px; padding: 3px 12px 3px 3px; border: 1px solid var(--ui-border); border-radius: 999px; background: var(--ui-surface); color: var(--ui-text); font-size: 14px; font-weight: 600; white-space: nowrap; }
    .cobertura-filtro--texto { padding-left: 12px; }
    .cobertura-filtro:hover { border-color: var(--ui-action); }
    .cobertura-filtro[aria-pressed="true"] { border-color: var(--ui-action); background: var(--ui-tint-action-bg); color: var(--ui-action); }
    .cobertura-filtro__logo { display: inline-flex; align-items: center; height: 28px; padding: 3px 7px; border-radius: 999px; background: var(--logo-fundo); }
    .cobertura-filtro__logo img { display: block; height: 20px; width: auto; }
    .cobertura-filtro__n { color: var(--ui-text-soft); font-weight: 500; }
    .cobertura-filtro[aria-pressed="true"] .cobertura-filtro__n { color: inherit; }
    .cobertura-meta { display: flex; flex-wrap: wrap; justify-content: space-between; gap: 8px; margin: 14px 0 0; color: var(--ui-text-soft); font-size: 14px; line-height: 1.5; }
    .cobertura-grupo { margin-top: 4px; }
    .cobertura-grupo[hidden] { display: none; }
    /* Cabeçalho do grupo é também o das colunas, e gruda no topo da rolagem do catálogo. */
    .cobertura-grupo__topo { position: sticky; top: 0; z-index: 1; display: grid; grid-template-columns: var(--cob-colunas); gap: 16px; align-items: end; padding: 14px 0 8px; border-bottom: 1px solid var(--ui-border); background: var(--ui-surface); color: var(--ui-text-soft); font-size: 14px; font-weight: 600; }
    .cobertura-grupo__topo > span:last-child { text-align: right; }
    .cobertura-grupo__titulo { display: flex; align-items: baseline; gap: 8px; color: var(--ui-text); font-size: 16px; font-weight: 700; }
    .cobertura-grupo__titulo span { color: var(--ui-text-soft); font-size: 14px; font-weight: 500; }
    .cobertura-lista { display: block; margin: 0; padding: 0; list-style: none; }
    .cobertura-tribunal { display: grid; grid-template-columns: var(--cob-colunas); gap: 8px 16px; align-items: center; padding: 12px 0; border-bottom: 1px solid var(--ui-border-soft, var(--ui-border)); }
    .cobertura-tribunal > div { min-width: 0; }
    .cobertura-tribunal[hidden] { display: none; }
    .cobertura-identidade { display: flex; align-items: center; gap: 8px; }
    .cobertura-identidade > div { min-width: 0; }
    .cobertura-sigla { font-size: 16px; font-weight: 600; }
    .cobertura-descricao { font-size: 14px; color: var(--ui-text-soft); line-height: 1.45; margin-top: 2px; overflow-wrap: anywhere; }
    .cobertura-sistemas { display: flex; flex-wrap: wrap; gap: 6px; }
    .cobertura-instancias { font-size: 14px; line-height: 1.5; color: var(--ui-text-soft); }
    .cobertura-sistemas .cobertura-instancias { flex-basis: 100%; }
    .cobertura-preco { font-size: 14px; font-weight: 600; color: var(--ui-action); display: flex; flex-direction: column; gap: 4px; text-align: right; }
    .cobertura-rodape { flex-shrink: 0; border-top: 1px solid var(--ui-border); padding: 12px 24px; display: flex; align-items: center; justify-content: space-between; gap: 16px; font-size: 14px; color: var(--ui-text-soft); }
    .cobertura-rodape button { padding: 10px 18px; border: 1px solid var(--ui-border); border-radius: 6px; color: var(--ui-text); font-weight: 600; }
    .cobertura-painel button:focus-visible { outline: 2px solid currentColor; outline-offset: 3px; }
    /* O contexto usa texto enxuto na coluna original; somente o catálogo tem rolagem própria. */
    @media (min-width: 640px) {
        .cobertura-layout { grid-template-rows: minmax(0, 1fr); overflow: hidden; }
        .cobertura-contexto { overflow-y: auto; overscroll-behavior-y: contain; }
        .cobertura-catalogo { min-height: 0; overflow-y: auto; overscroll-behavior-y: contain; scrollbar-gutter: stable; }
    }
    /* Abaixo de 900px a linha vira cartão: tribunal e valor no topo, selos dos sistemas embaixo. */
    @media (max-width: 899px) {
        .cobertura-grupo__topo { grid-template-columns: minmax(0, 1fr); }
        .cobertura-grupo__topo > span:not(.cobertura-grupo__titulo) { display: none; }
        .cobertura-tribunal { grid-template-columns: minmax(0, 1fr) auto; grid-template-areas: "id valor" "sis sis"; }
        .cobertura-identidade { grid-area: id; }
        .cobertura-sistemas { grid-area: sis; padding-left: 48px; }
        .cobertura-preco { grid-area: valor; max-width: 130px; }
        .cobertura-catalogo { padding: 16px; }
    }
    @media (min-width: 640px) and (max-height: 740px) {
        .cobertura-contexto { padding: 12px 18px; }
        .cobertura-total { margin-bottom: 10px; }
        .cobertura-total strong { font-size: 28px; }
        .cobertura-aviso { margin-top: 10px; padding-top: 10px; }
        .cobertura-topo { padding: 12px 20px; }
        .cobertura-rodape { padding: 8px 20px; }
    }
    @media (max-width: 639px) {
        .cobertura-painel { max-height: 94dvh; border-radius: 16px 16px 0 0; }
        .cobertura-topo { padding: 16px; gap: 12px; }
        .cobertura-topo h2 { font-size: 18px; }
        .cobertura-layout { display: flex; flex-direction: column; }
        .cobertura-catalogo { padding: 16px; order: 0; }
        .cobertura-contexto { padding: 20px 16px; order: 1; border-right: 0; border-top: 1px solid var(--ui-border); }
        .cobertura-total { margin-bottom: 20px; }
        /* Filtros numa faixa só, com rolagem lateral própria: quatro linhas de pílulas empurravam a lista. */
        .cobertura-filtros { flex-wrap: nowrap; overflow-x: auto; margin-inline: -16px; padding: 0 16px 4px; scrollbar-width: none; }
        .cobertura-filtros::-webkit-scrollbar { display: none; }
        .cobertura-filtro { flex-shrink: 0; }
        .cobertura-sistemas { padding-left: 0; }
        .cobertura-rodape { padding: 12px 16px; }
    }
</style>
<script>
    /** Busca por texto e filtro por sistema juntos; grupo sem linha visível some com o título. */
    window.filtrarCobertura = function (origem) {
        const modal = origem.closest('[data-cobertura-modal]');
        if (origem.dataset.filtroSistema !== undefined) {
            modal.dataset.sistema = origem.dataset.filtroSistema;
            modal.querySelectorAll('[data-filtro-sistema]').forEach(b => b.setAttribute('aria-pressed', String(b === origem)));
        }
        const normalizar = valor => valor.normalize('NFD').replace(/[̀-ͯ]/g, '').toLocaleLowerCase('pt-BR');
        const campo = modal.querySelector('input[type="search"]');
        const termos = normalizar(campo ? campo.value : '').trim().split(/\s+/).filter(Boolean);
        const sistema = modal.dataset.sistema || '';
        let total = 0;
        modal.querySelectorAll('[data-cobertura-grupo]').forEach(grupo => {
            let doGrupo = 0;
            grupo.querySelectorAll('[data-tribunal]').forEach(item => {
                const ok = termos.every(termo => normalizar(item.dataset.tribunal).includes(termo))
                    && (sistema === '' || (item.dataset.sistemas || '').split(' ').includes(sistema));
                item.hidden = !ok;
                if (ok) doGrupo++;
            });
            grupo.hidden = doGrupo === 0;
            grupo.querySelector('[data-grupo-total]').textContent = doGrupo;
            total += doGrupo;
        });
        modal.querySelector('[data-cobertura-resultados]').textContent = total + ' ' + (total === 1 ? modal.dataset.itemSingular : modal.dataset.itemPlural);
        modal.querySelector('[data-cobertura-vazio]').hidden = total !== 0;
    };
</script>
@endonce
<div id="{{ $id }}" data-cobertura-modal @if($externo) data-cobertura-externo @endif
     data-item-singular="{{ $itemSingular }}" data-item-plural="{{ $itemPlural }}" data-sistema=""
     class="hidden fixed inset-0 justify-center items-end sm:items-center sm:p-4"
     style="z-index: {{ (int) $z }}; background-color: rgba(17, 24, 39, 0.55)"
     onclick="if (event.target === event.currentTarget) { {{ $fecharJs }} }"
     role="dialog" aria-modal="true" aria-labelledby="{{ $id }}-titulo">
    <div class="cobertura-painel">
        <header class="cobertura-topo">
            <div>
                <h2 id="{{ $id }}-titulo">{{ $titulo }}</h2>
                <p>{{ $subtitulo ?: 'Encontre seu tribunal e veja em qual sistema ele é consultado.' }}</p>
            </div>
            <button type="button" class="cobertura-fechar" onclick="{{ $fecharJs }}" aria-label="Fechar cobertura">
                <svg width="20" height="20" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" d="m6 6 12 12M18 6 6 18"/></svg>
            </button>
        </header>
        <div class="cobertura-layout" data-mp-corpo>
            <aside class="cobertura-contexto">
                <div class="cobertura-total"><strong>{{ $cobertos->count() }}</strong><span>{{ $cobertos->count() === 1 ? $itemSingular.' disponível' : $itemPlural.' disponíveis' }}<br>neste serviço</span></div>
                @isset($resumo)
                    <h3>Como funciona</h3>
                    <div class="cobertura-explicacao">{{ $resumo }}</div>
                @endisset
                @isset($limite)
                    <section class="cobertura-aviso">
                        <h3>Limites da cobertura</h3>
                        <div class="cobertura-explicacao">{{ $limite }}</div>
                    </section>
                @endisset
                @isset($nota)<div class="cobertura-explicacao" style="margin-top: 20px">{{ $nota }}</div>@endisset
            </aside>
            <section class="cobertura-catalogo" data-mp-corpo aria-label="Tribunais cobertos">
                @isset($cobranca)<div class="cobertura-cobranca">{{ $cobranca }}</div>@endisset
                <label class="cobertura-busca">
                    <svg width="20" height="20" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24" aria-hidden="true"><circle cx="10.5" cy="10.5" r="6.5"/><path stroke-linecap="round" d="m16 16 4 4"/></svg>
                    <input type="search" placeholder="Buscar tribunal, estado ou sistema" aria-label="Buscar tribunal, estado ou sistema" oninput="filtrarCobertura(this)">
                </label>
                @if(count($porSistema) > 1)
                    <div class="cobertura-filtros" role="group" aria-label="Filtrar por sistema do tribunal">
                        <button type="button" class="cobertura-filtro cobertura-filtro--texto" data-filtro-sistema="" aria-pressed="true" onclick="filtrarCobertura(this)">
                            Todos <span class="cobertura-filtro__n">{{ $cobertos->count() }}</span>
                        </button>
                        @foreach($porSistema as $codigo => $quantos)
                            @php $sistema = \App\Support\Monitoramento\SistemaProcessual::info($codigo); @endphp
                            @continue(! $sistema)
                            <button type="button" @class(['cobertura-filtro', 'cobertura-filtro--texto' => ! $sistema['logo']])
                                    data-filtro-sistema="{{ $codigo }}" aria-pressed="false" onclick="filtrarCobertura(this)"
                                    title="{{ $sistema['nome'] }}">
                                @if($sistema['logo'])
                                    <span class="cobertura-filtro__logo" data-logo-sistema aria-hidden="true" style="--logo-fundo: {{ $sistema['fundo'] }}"><img src="{{ asset($sistema['logo']) }}" alt="" height="20" @if($sistema['largura']) width="{{ $sistema['largura'] }}" @endif decoding="async"></span>
                                @endif
                                {{ $sistema['rotulo'] }} <span class="cobertura-filtro__n">{{ $quantos }}</span>
                            </button>
                        @endforeach
                    </div>
                @endif
                <div class="cobertura-meta">
                    <span data-cobertura-resultados role="status" aria-live="polite">{{ $cobertos->count() }} {{ $cobertos->count() === 1 ? $itemSingular : $itemPlural }}</span>
                    @if($temPreco)<span>Por {{ $unidadePreco }}@if($plano) · Plano {{ $plano }}@endif</span>@endif
                </div>
                @foreach($grupos as $grupo => $itens)
                    <section class="cobertura-grupo" data-cobertura-grupo aria-label="{{ $grupo }}">
                        <div class="cobertura-grupo__topo">
                            <span class="cobertura-grupo__titulo">{{ $grupo }} <span data-grupo-total>{{ $itens->count() }}</span></span>
                            <span aria-hidden="true">Sistema e instâncias</span>
                            <span aria-hidden="true">{{ $rotuloValor }}</span>
                        </div>
                        <ul class="cobertura-lista">
                            @foreach($itens as $item)
                                @php
                                    $sistemasDoItem = collect($item['sistemas'] ?? [])
                                        ->filter(fn ($s) => \App\Support\Monitoramento\SistemaProcessual::info($s['codigo']) !== null)->values();
                                    $precos = $item['precos'] ?? [];
                                    $distintos = array_values(array_unique(array_map(fn ($p) => round((float) $p, 2), $precos)));
                                    $busca = $item['sigla'].' '.$item['descricao'].' '.$sistemasDoItem
                                        ->map(fn ($s) => \App\Support\Monitoramento\SistemaProcessual::rotulo($s['codigo']))->implode(' ')
                                        .' '.implode(' ', $item['outras'] ?? []);
                                @endphp
                                <li class="cobertura-tribunal" data-tribunal="{{ $busca }}" data-sistemas="{{ $sistemasDoItem->pluck('codigo')->unique()->implode(' ') }}">
                                    <div class="cobertura-identidade">
                                        <x-logo-tribunal :sigla="$item['sigla']" />
                                        <div>
                                            <div class="cobertura-sigla">{{ $item['sigla'] }}</div>
                                            <div class="cobertura-descricao">{{ $item['descricao'] }}</div>
                                        </div>
                                    </div>
                                    <div class="cobertura-sistemas">
                                        @foreach($sistemasDoItem as $s)
                                            <x-sistema-processual :codigo="$s['codigo']"
                                                :detalhe="collect([\App\Support\Monitoramento\TribunalCnj::instancias($s['graus']), $s['nota'] ?? null])->filter()->implode(' · ')" />
                                        @endforeach
                                        {{-- Fonte sem sistema processual (ex.: descoberta por certidão) ou lista sem sistema. --}}
                                        @foreach($item['outras'] ?? [] as $outra)
                                            <span class="cobertura-instancias">{{ $outra }}</span>
                                        @endforeach
                                        @if($sistemasDoItem->isEmpty() && empty($item['outras']))
                                            <span class="cobertura-instancias">{{ \App\Support\Monitoramento\TribunalCnj::instancias($item['graus'] ?? []) }}</span>
                                        @endif
                                    </div>
                                    <div class="cobertura-preco">
                                        @if(isset($item['classificacao']))
                                            {{ $item['classificacao'] }}
                                        @elseif($precos !== [])
                                            @if(count($distintos) === 1)
                                                <span>{{ $distintos[0] <= 0 ? 'Incluído' : \App\Support\Dinheiro::brl($distintos[0]) }}</span>
                                            @else
                                                @foreach($precos as $grau => $preco)<span>{{ $grau }}ª {{ $preco <= 0 ? 'incluída' : \App\Support\Dinheiro::brl($preco) }}</span>@endforeach
                                            @endif
                                        @endif
                                    </div>
                                </li>
                            @endforeach
                        </ul>
                    </section>
                @endforeach
                <p data-cobertura-vazio @if($cobertos->isNotEmpty()) hidden @endif class="cobertura-explicacao" style="padding: 24px 0">Nada encontrado. Tente outra sigla, estado ou sistema.</p>
                {{ $slot }}
            </section>
        </div>
        <footer class="cobertura-rodape"><span>Consulte o alcance antes de contratar.</span><button type="button" onclick="{{ $fecharJs }}">Entendi</button></footer>
    </div>
</div>

@else
<div id="{{ $id }}" data-cobertura-modal @if($externo) data-cobertura-externo @endif
     @class(['hidden fixed inset-0 justify-center', 'items-center p-4' => ! $denso,
             'items-end sm:items-center p-0 sm:p-4' => $denso])
     style="z-index: {{ (int) $z }}; background-color: rgba(17, 24, 39, 0.55)"
     onclick="if (event.target === event.currentTarget) { {{ $fecharJs }} }"
     role="dialog" aria-modal="true" aria-labelledby="{{ $id }}-titulo">
    {{-- No celular a caixa encosta no rodapé e ocupa a largura inteira: com margem dos quatro
         lados sobravam 358px para uma lista de duas colunas de dado, e o polegar alcança o topo
         flutuante pior do que a base. Do `sm` para cima volta a ser modal centralizado. --}}
    <div @class(['w-full flex flex-col overflow-hidden', 'max-w-2xl bg-gray-100 rounded' => ! $denso,
                 'max-w-3xl bg-white rounded-t sm:rounded' => $denso])
         style="box-shadow: 0 20px 50px rgba(15, 23, 42, 0.28); max-height: {{ $denso ? '85vh' : '90vh' }}">

        {{-- Faixa navy: é o mesmo cabeçalho das telas que abrem este modal, então ele lê como
             continuação da página e não como caixa de sistema. Antes era header branco sobre corpo
             branco — o título tinha o mesmo peso de qualquer rótulo de dentro. --}}
        <div @class(['flex items-start justify-between gap-4 shrink-0 px-5', 'py-3.5' => ! $denso, 'py-4' => $denso])
             style="background-color: var(--ui-action)">
            <div class="min-w-0">
                <h2 id="{{ $id }}-titulo" @class(['font-bold text-white leading-tight', 'text-sm sm:text-base' => ! $denso, 'text-lg' => $denso])>
                    {{ $titulo }}
                </h2>
                @if($subtitulo)
                    <p class="text-sm leading-relaxed mt-0.5" style="color: #bfd4ec">{{ $subtitulo }}</p>
                @endif
            </div>
            <button type="button" onclick="{{ $fecharJs }}" aria-label="Fechar"
                    class="shrink-0 w-8 h-8 inline-flex items-center justify-center rounded transition-opacity hover:opacity-70"
                    style="color: #bfd4ec; margin: -0.15rem -0.35rem 0 0">
                <svg class="w-5 h-5" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24" aria-hidden="true">
                    <path stroke-linecap="round" d="M6 6l12 12M18 6L6 18"/>
                </svg>
            </button>
        </div>

        <div data-mp-corpo @class(['flex-1 overflow-y-auto', 'px-4 py-4 space-y-3' => ! $denso, 'px-5 py-4 space-y-4' => $denso])>

            {{-- ── 1 e 2. O que fazemos · Como cobramos ─────────────────────────────────────
                 Lado a lado a partir de `sm`: empilhados, os dois blocos de texto empurravam o
                 bloco âmbar (o LIMITE) para fora da altura do modal, e o limite é justamente o que
                 não pode depender de rolagem. Em mobile a coluna única volta. --}}
            {{-- Denso: uma linha antes da lista, no lugar dos dois cards. A legenda do preço é
                 gerada aqui (e não pelo chamador) para continuar dizendo a unidade e o plano REAIS
                 mesmo quando o texto do `resumo` mudar. --}}
            @if($denso)
                @if(isset($resumo) || $temPreco)
                    <p class="text-sm text-gray-600 leading-relaxed">
                        @isset($resumo){{ $resumo }}@endisset
                        @if($temPreco)
                            Valores por <strong class="text-gray-700">{{ $unidadePreco }}</strong>@if($plano) no plano
                            <strong class="text-gray-700">{{ $plano }}</strong>@endif.
                        @endif
                    </p>
                @endif
            @elseif(isset($promessa) || isset($cobranca))
                <div class="grid grid-cols-1 @if(isset($promessa) && isset($cobranca)) sm:grid-cols-2 @endif gap-3">
                    {{-- `h-full` + corpo em `flex-1`: os dois cards fecham na MESMA altura mesmo
                         com textos de tamanhos diferentes. Sem isso um deles termina no meio da
                         linha do outro e a dupla lê como duas caixas soltas. --}}
                    @isset($promessa)
                        <div class="bg-white rounded border border-gray-300 overflow-hidden h-full flex flex-col">
                            <div class="bg-gray-50 px-4 py-2 border-b border-gray-200">
                                <span class="text-base font-semibold text-gray-900">O que fazemos</span>
                            </div>
                            <div class="px-4 py-3 space-y-2.5 flex-1">{{ $promessa }}</div>
                        </div>
                    @endisset

                    @isset($cobranca)
                        <div class="bg-white rounded border border-gray-300 overflow-hidden h-full flex flex-col">
                            <div class="bg-gray-50 px-4 py-2 border-b border-gray-200">
                                <span class="text-base font-semibold text-gray-900">Como cobramos</span>
                            </div>
                            <div class="px-4 py-3 space-y-2.5 flex-1">{{ $cobranca }}</div>
                        </div>
                    @endisset
                </div>
            @endif

            {{-- ── 3. Tribunais cobertos ────────────────────────────────────────────────────── --}}
            <div @class(['bg-white rounded border border-gray-300 overflow-hidden' => ! $denso])>
                @unless($denso)
                <div class="bg-gray-50 px-4 py-2 border-b border-gray-200 flex items-center justify-between gap-2">
                    <span class="text-base font-semibold text-gray-900">Tribunais cobertos</span>
                    <span class="text-sm font-semibold text-gray-500 bg-gray-200 px-2 py-0.5 rounded shrink-0">
                        {{ $cobertos->count() }} {{ $cobertos->count() === 1 ? 'tribunal' : 'tribunais' }}
                    </span>
                </div>
                @endunless

                {{-- A legenda do preço fica FORA das linhas: repetir a unidade em 12 linhas
                     empurraria a sigla do tribunal (que é o que se procura aqui) para o canto.
                     No denso ela já saiu na linha de contexto, acima. --}}
                @if($temPreco && ! $denso)
                    <p class="text-sm text-gray-500 leading-relaxed px-4 pt-2.5">
                        Valores por <strong class="text-gray-700">{{ $unidadePreco }}</strong>@if($plano) no plano
                        <strong class="text-gray-700">{{ $plano }}</strong>@endif.
                    </p>
                @endif

                @if($denso && $cobertos->isNotEmpty())
                    <div class="flex flex-wrap items-center justify-between gap-2 pb-3 border-b border-gray-200">
                        <span class="text-base font-semibold text-gray-900">Tribunais cobertos</span>
                        <span class="text-sm font-medium rounded px-2 py-1 whitespace-nowrap"
                              style="background-color: var(--ui-tint-action-bg); color: var(--ui-action)">
                            {{ $cobertos->count() }} {{ $cobertos->count() === 1 ? 'tribunal' : 'tribunais' }}
                        </span>
                    </div>
                @endif

                @if($cobertos->isEmpty())
                    <p @class(['text-sm text-gray-500', 'px-4 py-3' => ! $denso])>Nenhum tribunal disponível no momento.</p>
                @else
                    {{-- Duas colunas a partir de `sm`: são ~12 tribunais, e em coluna única a lista
                         sozinha passava da altura do modal — o limite (o bloco âmbar logo abaixo)
                         ficava atrás de uma rolagem que ninguém precisava fazer.
                         Grade com `gap: 1px` sobre fundo cinza é o divisor do design system: uma
                         linha só entre as células, sem borda dupla no encontro das colunas. --}}
                    <div @class(['px-4 pt-2.5 pb-4' => ! $denso])>
                    <ul @class([
                            'grid grid-cols-1 sm:grid-cols-2',
                            'border border-gray-200 rounded overflow-hidden' => ! $denso,
                            'gap-x-8' => $denso,
                        ])
                        @if(! $denso) style="gap: 1px; background-color: var(--ui-surface-strong)" @endif>
                        @foreach($cobertos as $item)
                            @php
                                // Instâncias importam: um tribunal pode valer duas consultas distintas
                                // (no TJSP, 1º e 2º grau são acervos separados). Sem isto, a contagem
                                // por tribunal faz a cobertura parecer menor do que é.
                                $instancias = \App\Support\Monitoramento\TribunalCnj::instancias($item['graus'] ?? []);
                                $precos = $item['precos'] ?? [];
                                $distintos = array_values(array_unique(array_map(
                                    fn ($p) => round((float) $p, 2),
                                    $precos,
                                )));
                            @endphp
                            {{-- Divisor só HORIZONTAL no enxuto: a linha vertical entre as colunas
                                 não separava nada que o espaço já não separasse, e fechava a lista
                                 num quadro de planilha. --}}
                            <li @class(['bg-white px-3 py-1.5' => ! $denso, 'py-3 border-b border-gray-100' => $denso])>
                                <div class="flex items-baseline justify-between gap-2">
                                    <span class="inline-flex items-center gap-2 text-base text-gray-900 font-semibold shrink-0"><x-logo-tribunal :sigla="$item['sigla']" />{{ $item['sigla'] }}</span>
                                    @if($precos !== [])
                                        {{-- Um preço por GRAU quando eles divergem, e não a média nem o
                                             menor: no mesmo tribunal um grau pode ser robô próprio (escada
                                             por plano) e o outro a gêmea paga. Mostrar um número só faria a
                                             tela prometer o barato e a fatura cobrar o caro. --}}
                                        {{-- Preço é dado SECUNDÁRIO da linha: em azul negrito ele
                                             disputava a leitura com a sigla, que é o que se procura. --}}
                                        <span class="shrink-0 text-sm font-semibold tabular-nums text-right" style="color: var(--ui-action)">
                                            @if(count($distintos) === 1)
                                                {{ $distintos[0] <= 0 ? 'Incluído' : \App\Support\Dinheiro::brl($distintos[0]) }}
                                            @else
                                                @foreach($precos as $grau => $preco)
                                                    <span class="whitespace-nowrap">{{ $grau }}ª {{ $preco <= 0 ? 'incluída' : \App\Support\Dinheiro::brl($preco) }}</span>@if(! $loop->last)<span class="text-gray-300"> · </span>@endif
                                                @endforeach
                                            @endif
                                        </span>
                                    @endif
                                </div>
                                <div class="text-sm leading-relaxed mt-0.5 text-gray-500">
                                    {{ $item['descricao'] }}@if($instancias !== '')<span class="text-gray-300"> · </span>{{ $instancias }}@endif
                                </div>
                            </li>
                        @endforeach

                        {{-- Contagem ímpar em duas colunas deixa a última célula vazia, e o fundo
                             cinza da grade aparece como um buraco no canto do quadro. A célula
                             branca fecha o retângulo. --}}
                        @if(! $denso && $cobertos->count() % 2 === 1)
                            <li class="bg-white hidden sm:block" aria-hidden="true"></li>
                        @endif
                    </ul>
                    </div>
                @endif
            </div>

            {{-- ── 4. O que NÃO cobrimos ────────────────────────────────────────────────────── --}}
            @isset($limite)
                @if($denso)
                    {{-- A ressalva usa o mesmo âmbar na borda e no fundo, com respiro para leitura. --}}
                    <div class="flex items-start gap-3 rounded px-4 py-3"
                         style="border: 1px solid var(--ui-tint-amber-border); background-color: var(--ui-tint-amber-bg)">
                        <svg class="w-3.5 h-3.5 shrink-0 mt-0.5" fill="none" stroke="currentColor" stroke-width="2"
                             viewBox="0 0 24 24" aria-hidden="true" style="color: var(--ui-tint-amber-text)">
                            <path stroke-linecap="round" d="M12 9v4m0 4h.01M10.3 3.9 1.8 18a2 2 0 0 0 1.7 3h17a2 2 0 0 0 1.7-3L13.7 3.9a2 2 0 0 0-3.4 0Z"/>
                        </svg>
                        <div class="text-sm leading-relaxed space-y-1 pr-2" style="color: var(--ui-tint-amber-text)">{{ $limite }}</div>
                    </div>
                @else
                {{-- Âmbar e sempre depois da lista: o limite é o que o cliente descobre tarde se a
                     tela não disser, e ele só faz sentido depois de ver a lista que ele limita. --}}
                <div class="rounded overflow-hidden" style="border: 1px solid var(--ui-tint-amber-border)">
                    <div class="px-4 py-2 border-b flex items-center gap-2"
                         style="background-color: var(--ui-tint-amber-bg); border-color: var(--ui-tint-amber-border)">
                        <svg class="w-3.5 h-3.5 shrink-0" fill="none" stroke="currentColor" stroke-width="2"
                             viewBox="0 0 24 24" aria-hidden="true" style="color: var(--ui-tint-amber-text)">
                            <path stroke-linecap="round" d="M12 9v4m0 4h.01M10.3 3.9 1.8 18a2 2 0 0 0 1.7 3h17a2 2 0 0 0 1.7-3L13.7 3.9a2 2 0 0 0-3.4 0Z"/>
                        </svg>
                        <span class="text-base font-semibold" style="color: var(--ui-tint-amber-text)">
                            O que não cobrimos
                        </span>
                    </div>
                    <div class="px-4 py-3 space-y-2.5" style="background-color: var(--ui-tint-amber-bg); color: var(--ui-tint-amber-text)">{{ $limite }}</div>
                </div>
                @endif
            @endisset

            {{-- Bloco livre, para o que não couber no esqueleto. Vazio nas três telas de hoje. --}}
            {{ $slot }}

            {{-- ── 5. Nota fina ─────────────────────────────────────────────────────────────── --}}
            @isset($nota)
                <p class="text-sm text-gray-500 leading-relaxed px-1">{{ $nota }}</p>
            @endisset
        </div>

        @unless($denso)
        <div class="border-t border-gray-300 px-4 py-3 flex justify-end shrink-0 bg-white">
            <button type="button" onclick="{{ $fecharJs }}"
                    class="auth-control inline-flex items-center rounded font-medium border border-gray-300 text-gray-700 hover:bg-gray-50">
                Fechar
            </button>
        </div>
        @endunless
    </div>
</div>

@endif
