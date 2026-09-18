<div class="sidebar__overlay" id="sidebar-overlay"></div>

@php
    // Gate bi_completo: itens gateados ganham pill de cadeado pro Free — a tela abre
    // em paywall (blur + card explicativo), então o link continua real.
    $__biCompleto = auth()->check()
        && app(\App\Services\Entitlements\EntitlementService::class)->permits(auth()->user(), 'bi_completo');

    // Visão da navegação é preferência PESSOAL, então lê do ator — dentro de /app o
    // ResolveAccountContext troca auth()->user() pelo OWNER, e usar isso aqui faria a
    // escolha de um colaborador sumir (ou vazar para o menu de outra pessoa).
    $__visaoUser = $actorUser ?? auth()->user();

    // A visão é SUBTRATIVA: os blocos especializados FISCAL e DIREITO alternam qual nasce aberto,
    // sem duplicar a árvore nem esconder rota. CONSULTAS permanece universal para todas as visões.
    // Colapsar ≠ gate: um clique, deep link ou Ctrl+K continua abrindo o produto.
    // docs/plataforma/sidebar.md
    $__visaoAtual = $__visaoUser?->visaoNavegacao() ?? 'contador';
    $__fiscalColapsavel = (bool) $__visaoUser?->fiscalColapsado();
    $__direitoColapsado = (bool) $__visaoUser?->direitoColapsado();
    $__emRotaFiscal = request()->is('app/notas*')
        || request()->is('app/catalogo*')
        || request()->is('app/importacao/*')
        || request()->is('app/clearance*')
        || request()->is('app/bi/*')
        || request()->is('app/resumo-fiscal*')
        || request()->is('app/score-fiscal*');
    $__emRotaDireito = request()->is('app/processos*')
        || request()->is('app/prazos*')
        || request()->is('app/vigilancia*')
        || request()->is('app/calculos*')
        || request()->is('app/atualizacao-judicial*')
        || request()->is('app/custo-processo*');

    // Permissão de módulo da conta multiusuário: o que o EnforceAccountAccess bloqueia com 403
    // SOME do menu. Item visível que devolve erro é pior que item ausente — o membro fica
    // batendo numa porta que nunca abre. Mesmo gate do PaletteRegistry (Ctrl+K).
    // Sem contexto (fluxo legado antes do provisionamento) o menu aparece inteiro, como antes.
    $__permite = fn (string $modulo) => ! isset($accountContext) || $accountContext->permits($modulo);
    $__gereConta = ! isset($accountContext) || $accountContext->canManageTeam();
    $__ehDono = ! isset($accountContext) || $accountContext->isOwner();

    // CHAPÉU: o trabalho que a pessoa veio fazer, derivado da ROTA — não há seletor. Dentro do
    // console a sidebar é o console; dentro do painel de marketing ela é aquele painel; no resto é
    // o menu do produto. Lido do ATOR e não do dono da conta, como a visão: quem está dirigindo
    // durante uma impersonação é quem decide o que o menu monta.
    $__chapeu = $__visaoUser ? $__visaoUser->chapeuParaCaminho(request()->path()) : 'cliente';

    // Saída do console e do painel de marketing. `rotaInicialDoProduto()` e não `rotaInicial()`:
    // para quem tem perfil de marketing a rota inicial É /app/marketing, e o botão devolveria a
    // pessoa exatamente para onde ela está.
    $__voltarProduto = isset($accountContext) ? $accountContext->rotaInicialDoProduto() : '/app/dashboard';
@endphp

{{-- A faixa de VISÃO só existe no chapéu Cliente: advogado/contador/imobiliária empacotam o menu
     DO PRODUTO, e no console admin ou no painel de marketing não há o que elas reorganizem. --}}
<x-sidebar.layout :visao="$__chapeu === 'cliente' ? $__visaoAtual : null">
@if($__chapeu === 'marketing')
    {{-- CHAPÉU MARKETING — a sidebar é o painel dele e nada mais. Os módulos de cliente não somem
         por permissão (ele continua tendo a própria conta): somem porque não são o trabalho de
         quem entrou com este chapéu. Um clique no chip Cliente traz tudo de volta. --}}
    <x-sidebar.section title="MARKETING">
        <x-sidebar.item href="/app/marketing">
            <x-slot:icon>
                <svg class="sidebar__item-icon" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11 5.882V19.24a1.76 1.76 0 01-3.417.592l-2.147-6.15M18 13a3 3 0 100-6M5.436 13.683A4.001 4.001 0 017 6h1.832c4.1 0 7.625-1.234 9.168-3v14c-1.543-1.766-5.067-3-9.168-3H7a3.988 3.988 0 01-1.564-.317z"></path>
                </svg>
            </x-slot:icon>
            Clientes novos
        </x-sidebar.item>

        <x-sidebar.item href="/app/marketing/funil">
            <x-slot:icon>
                <svg class="sidebar__item-icon" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 4h18l-7 8v6l-4 2v-8L3 4z"></path>
                </svg>
            </x-slot:icon>
            Funil
        </x-sidebar.item>

        {{-- Saída explícita. Sem ela a única forma de voltar ao produto era a logo (que não se
             anuncia como botão de voltar) ou o menu do usuário lá embaixo — e quem entrou no
             console ficava sem porta de saída visível. Separado por uma borda: é ação de SAIR
             daqui, não mais um destino da lista. --}}
        <x-sidebar.item :href="$__voltarProduto" style="margin-top:10px; padding-top:12px; border-top:1px solid var(--sb-cor-borda)">
            <x-slot:icon>
                <svg class="sidebar__item-icon" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M11 17l-5-5m0 0l5-5m-5 5h12"></path>
                </svg>
            </x-slot:icon>
            Voltar ao painel
        </x-sidebar.item>
    </x-sidebar.section>
@elseif($__chapeu === 'admin')
    {{-- CHAPÉU ADMIN — o console na sidebar, um item por GRUPO. Os grupos vêm de
         App\Support\AdminNav, a MESMA fonte das abas dentro da página
         (admin/partials/nav.blade.php): duas listas divergiriam na primeira tela nova.

         Um item por grupo, e não a árvore inteira de 17 telas, por duas razões: o 2º nível já
         existe dentro da página (e repetido aqui seriam dois controles para o mesmo estado), e
         no rail de 64px quem representa o item é o ÍCONE — 17 linhas sem ícone virariam 17
         faixas em branco. O badge é a mesma fila operacional das abas, somada por grupo. --}}
    @php
        $__adminFilas = collect(app(\App\Services\Admin\FilaOperacionalService::class)->filas())->keyBy('chave');
        $__adminContagens = $__adminFilas->map(fn ($f) => $f['quantidade'])->all();
        $__adminGrupoAtivo = \App\Support\AdminNav::grupoDoCaminho(request()->path());
        $__adminIcones = [
            // Painel.
            'visao' => 'M4 5a1 1 0 011-1h14a1 1 0 011 1v2a1 1 0 01-1 1H5a1 1 0 01-1-1V5zM4 13a1 1 0 011-1h6a1 1 0 011 1v6a1 1 0 01-1 1H5a1 1 0 01-1-1v-6zM16 13a1 1 0 011-1h2a1 1 0 011 1v6a1 1 0 01-1 1h-2a1 1 0 01-1-1v-6z',
            // Pessoas.
            'usuarios' => 'M17 20h5v-2a3 3 0 00-5.356-1.857M17 20H7m10 0v-2c0-.656-.126-1.283-.356-1.857M7 20H2v-2a3 3 0 015.356-1.857M7 20v-2c0-.656.126-1.283.356-1.857m0 0a5.002 5.002 0 019.288 0M15 7a3 3 0 11-6 0 3 3 0 016 0zm6 3a2 2 0 11-4 0 2 2 0 014 0zM7 10a2 2 0 11-4 0 2 2 0 014 0z',
            // Banco de dados — as origens.
            'fontes' => 'M4 7v10c0 2.21 3.582 4 8 4s8-1.79 8-4V7M4 7c0 2.21 3.582 4 8 4s8-1.79 8-4M4 7c0-2.21 3.582-4 8-4s8 1.79 8 4m0 5c0 2.21-3.582 4-8 4s-8-1.79-8-4',
            // Etiqueta de preço.
            'comercial' => 'M7 7h.01M7 3h5c.512 0 1.024.195 1.414.586l7 7a2 2 0 010 2.828l-7 7a2 2 0 01-2.828 0l-7-7A2 2 0 013 10V5a2 2 0 012-2z',
            // Caixa de entrada — as filas.
            'operacao' => 'M20 13V6a2 2 0 00-2-2H6a2 2 0 00-2 2v7m16 0v5a2 2 0 01-2 2H6a2 2 0 01-2-2v-5m16 0h-2.586a1 1 0 00-.707.293l-2.414 2.414a1 1 0 01-.707.293h-3.172a1 1 0 01-.707-.293l-2.414-2.414A1 1 0 006.586 13H4',
            // Servidor.
            'sistema' => 'M5 12V7a2 2 0 012-2h10a2 2 0 012 2v5M5 12h14M5 12a2 2 0 00-2 2v3a2 2 0 002 2h14a2 2 0 002-2v-3a2 2 0 00-2-2m-12 4h.01M7 8h.01',
        ];
    @endphp
    <x-sidebar.section title="CONSOLE">
        @foreach(\App\Support\AdminNav::grupos() as $__gChave => $__g)
            @php
                $__gChaves = $__g['filhos'] === [] ? [$__gChave] : array_keys($__g['filhos']);
                $__gBadge = collect($__gChaves)->sum(fn ($c) => $__adminContagens[$c] ?? 0);
            @endphp
            <x-sidebar.item :href="$__g['href']"
                            :badge="$__gBadge ?: null"
                            :badge-label="'Itens na fila de '.$__g['rotulo']"
                            @class(['sidebar__item--active' => $__adminGrupoAtivo === $__gChave])>
                <x-slot:icon>
                    <svg class="sidebar__item-icon" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="{{ $__adminIcones[$__gChave] }}"></path>
                    </svg>
                </x-slot:icon>
                {{ $__g['rotulo'] }}
            </x-sidebar.item>
        @endforeach

        {{-- Saída explícita. Sem ela a única forma de voltar ao produto era a logo (que não se
             anuncia como botão de voltar) ou o menu do usuário lá embaixo — e quem entrou no
             console ficava sem porta de saída visível. Separado por uma borda: é ação de SAIR
             daqui, não mais um destino da lista. --}}
        <x-sidebar.item :href="$__voltarProduto" style="margin-top:10px; padding-top:12px; border-top:1px solid var(--sb-cor-borda)">
            <x-slot:icon>
                <svg class="sidebar__item-icon" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M11 17l-5-5m0 0l5-5m-5 5h12"></path>
                </svg>
            </x-slot:icon>
            Voltar ao painel
        </x-sidebar.item>
    </x-sidebar.section>
@else
    {{-- PAINEL --}}
    <x-sidebar.section title="PAINEL">
        @if($__permite('painel'))
        <x-sidebar.item href="/app/dashboard">
            <x-slot:icon>
                <svg class="sidebar__item-icon" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 5a1 1 0 011-1h14a1 1 0 011 1v2a1 1 0 01-1 1H5a1 1 0 01-1-1V5zM4 13a1 1 0 011-1h6a1 1 0 011 1v6a1 1 0 01-1 1H5a1 1 0 01-1-1v-6zM16 13a1 1 0 011-1h2a1 1 0 011 1v6a1 1 0 01-1 1h-2a1 1 0 01-1-1v-6z"></path>
                </svg>
            </x-slot:icon>
            Dashboard
        </x-sidebar.item>
        @endif

        {{-- Alertas não fica mais aqui: desde 2026-08-17 é o sino da topbar (topbar-acoes). --}}
        @if($__permite('documentos'))
        <x-sidebar.item href="/app/arquivos">
            <x-slot:icon>
                <svg class="sidebar__item-icon" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 7a2 2 0 012-2h4l2 2h8a2 2 0 012 2v8a2 2 0 01-2 2H5a2 2 0 01-2-2V7z"></path>
                </svg>
            </x-slot:icon>
            Meus Arquivos
        </x-sidebar.item>
        @endif

        {{-- Status dos serviços é informativo e não tem módulo: fica para todo mundo, e é o
             que impede a seção PAINEL de nascer vazia num acesso muito restrito. --}}
        <x-sidebar.item href="/app/status" :badge="(\App\Models\IntegracaoStatus::problemasCount() ?: null)" badge-label="Integrações com problema">
            <x-slot:icon>
                <svg class="sidebar__item-icon" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 12h14M5 12a2 2 0 01-2-2V6a2 2 0 012-2h14a2 2 0 012 2v4a2 2 0 01-2 2M5 12a2 2 0 00-2 2v4a2 2 0 002 2h14a2 2 0 002-2v-4a2 2 0 00-2-2m-2-4h.01M17 16h.01"></path>
                </svg>
            </x-slot:icon>
            Status dos serviços
        </x-sidebar.item>
    </x-sidebar.section>

    {{-- CONSULTAS é transversal: consulta avulsa atende CPF/PJ conforme a fonte; monitoramento
         recorrente ainda é um produto de CNPJ. Fiscal e Direito ficam nos blocos especializados. --}}
    @if($__permite('consultas'))
    <x-sidebar.section title="CONSULTAS">
        {{-- O histórico é a segunda metade do MESMO produto: fazer a consulta e voltar no que já
             foi consultado (comprovante, resultado por fonte, reconsulta). Até 2026-09-07 ele só
             existia no cabeçalho de `/app/consultas` e no Ctrl+K; virou linha própria naquele dia
             e, em 2026-09-09 (pedido do usuário), virou ATALHO no fim da linha da Consulta — duas
             metades de um produto não pedem duas linhas de menu, e cada linha do nav custa
             rolagem para as 34 que existem.

             O endereço canônico é `/app/consulta/historico` (singular). `/app/consultas/historico`
             existe como redirect legado e NÃO pode ser usado aqui: ele casa por prefixo com
             `/app/consultas` e o atalho acenderia junto do painel.

             `data-active-paths="/app/consulta"` no ITEM acende a linha em qualquer tela do produto
             — histórico e detalhe do lote incluídos (`/app/consulta/lote/{id}` era, antes de
             2026-09-07, a única tela de consulta sem nada aceso). Não casa com `/app/consultas`
             por acidente: o match exige igualdade ou prefixo com barra. Qual das duas metades está
             aberta é o atalho que diz, com o seu próprio `data-active-paths`.

             O atalho NÃO existe no rail fechado (64px não têm onde pôr um segundo alvo): ali
             sobram o painel, o Ctrl+K e o link do cabeçalho de `/app/consultas`. Por isso ele leva
             `title` + `aria-label` — ícone de 15px sem rótulo não se explica sozinho. --}}
        <x-sidebar.item href="/app/consultas" data-active-paths="/app/consulta">
            <x-slot:icon>
                <svg class="sidebar__item-icon" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"></path>
                </svg>
            </x-slot:icon>
            Consulta
            <x-slot:atalho>
                {{-- `data-no-active` é obrigatório: sem ele o `setActiveLink` trata o atalho como
                     link genérico de conteúdo e escreve `text-gray-600` por cima da cor dele
                     (mesmo motivo pelo qual todo link da topbar leva o atributo). Quem pinta o
                     estado deste alvo é `[data-sidebar-atalho]`, no mesmo passo do nav. --}}
                <a href="/app/consulta/historico"
                   data-link
                   data-no-active
                   data-sidebar-atalho
                   data-active-paths="/app/consulta/historico,/app/consulta/lote"
                   class="sidebar__item-atalho"
                   title="Histórico de consultas"
                   aria-label="Histórico de consultas">
                    <svg class="sidebar__item-atalho-icone" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M6 6a8.5 8.5 0 1 1-2.4 6.9"></path>
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M3.2 3.9 6 6l-2.1 2.8"></path>
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M12 7.8V12l3.1 1.9"></path>
                    </svg>
                </a>
            </x-slot:atalho>
        </x-sidebar.item>

        {{-- Item único: painel, histórico e freio de consumo são alcançados a partir daqui. O
             rótulo permanece CNPJ até o fluxo recorrente de PF estar completo ponta a ponta.

             O destino é o PAINEL, que desde 2026-08-17 mora em `/app/monitoramento` — a tela abre
             pelo que exige ação (piorou · certidão vencendo · pausado), não por uma vitrine de
             catálogo. O endereço não muda desde a virada anterior; o que mudou foi quem responde
             por ele. O ativo segue certo em todas: `matchesSidebarPath` casa por prefixo, então
             `/historico` e `/contratar` acendem este mesmo item. --}}
        <x-sidebar.item href="/app/monitoramento">
            <x-slot:icon>
                <svg class="sidebar__item-icon" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"></path>
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z"></path>
                </svg>
            </x-slot:icon>
            Monitoramento
        </x-sidebar.item>

        {{-- Investigação é a superfície operacional: abre o caso, amplia a rede e leva ao checkout
             canônico. Vem antes do acervo na navegação porque é onde o trabalho começa.

             🔴 O selo LÊ O GATE, não é fixo. Ele anuncia o estado do PRODUTO — por isso aparecia
             para todos, admin incluído, enquanto a janela estava fechada. Hardcodado, ele continuaria
             dizendo "Breve" no dia seguinte à abertura (2026-08-30), que é mentir para o cliente
             sobre uma tela que já abre e já cobra. Fonte única: `App\Support\BuscaBens`. --}}
        <x-sidebar.item href="/app/investigacao" :pill="\App\Support\BuscaBens::janelaPublica() ? null : 'Breve'" pill-tom="breve">
            <x-slot:icon>
                <svg class="sidebar__item-icon" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                    <circle cx="6" cy="6" r="2.5" stroke-width="1.8"></circle>
                    <circle cx="18" cy="7" r="2.5" stroke-width="1.8"></circle>
                    <circle cx="12" cy="18" r="2.5" stroke-width="1.8"></circle>
                    <path stroke-linecap="round" stroke-width="1.8" d="M8 7.2 15.6 6.6M7.2 8.2l3.6 7.6M16.8 9.1l-3.4 6.7"></path>
                </svg>
            </x-slot:icon>
            Investigação
        </x-sidebar.item>

        {{-- O acervo patrimonial reúne os bens já encontrados em investigações de execução e due
             diligence. Buscar e ampliar relações acontece no canvas; esta entrada responde apenas
             "o que já foi localizado na conta". Quem já acessa a tela real não recebe um selo
             contraditório; "Breve" fica somente para quem ainda cai na vitrine. --}}
        <x-sidebar.item href="/app/bens" :pill="\App\Support\BuscaBens::acervoLiberado() ? null : 'Breve'" pill-tom="breve">
            <x-slot:icon>
                <svg class="sidebar__item-icon" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M3 21h18M5 21V9l7-5 7 5v12M9 21v-6h6v6"></path>
                </svg>
            </x-slot:icon>
            Patrimônio
        </x-sidebar.item>
    </x-sidebar.section>
    @endif

    {{-- DIREITO é irmão de FISCAL, não um submenu escondido dentro de CONSULTAS. Os três fluxos
         processuais principais ficam diretos; ferramentas auxiliares dividem uma única linha
         expansível para a seção aberta não voltar a dominar a altura da sidebar. --}}
    @if($__permite('processos'))
    <x-sidebar.section title="DIREITO" :collapsible="true"
                       :open="! $__direitoColapsado || $__emRotaDireito"
                       :auto-open="$__direitoColapsado && $__emRotaDireito"
                       hint="Processos · Acervo · Vigilância · Prazos"
                       data-visao-secao="direito">
        <x-sidebar.item href="/app/processos">
            <x-slot:icon>
                <svg class="sidebar__item-icon" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2m-6 9l2 2 4-4"></path>
                </svg>
            </x-slot:icon>
            Monitoramento processual
        </x-sidebar.item>

        <x-sidebar.item href="/app/processos/acervo">
            <x-slot:icon>
                <svg class="sidebar__item-icon" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M3 7a2 2 0 012-2h4l2 2h8a2 2 0 012 2v8a2 2 0 01-2 2H5a2 2 0 01-2-2V7z"></path>
                </svg>
            </x-slot:icon>
            Acervo de processos
        </x-sidebar.item>

        {{-- Vigilância fica DEPOIS do acervo (2026-09-16). Ela já esteve colada no monitoramento,
             pela ideia de que os dois se leem em par — um acompanha o processo que você conhece, o
             outro descobre o que você não conhece. Só que a ordem da seção segue o percurso de
             quem trabalha, não a simetria dos conceitos: monitorar e consultar o acervo é o que se
             faz todo dia, e a vigilância é a assinatura que se liga uma vez e roda sozinha. Ela
             continua rasa e visível — o que a enterrava era o `<details>` "Ferramentas jurídicas",
             extinto em 2026-09-01, não a posição na lista. --}}
        <x-sidebar.item href="/app/vigilancia">
            <x-slot:icon>
                <svg class="sidebar__item-icon" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M5.6 5.6a9 9 0 000 12.8m2.9-9.9a5 5 0 000 7m9.9-9.9a9 9 0 010 12.8m-2.9-9.9a5 5 0 010 7"></path>
                    <circle cx="12" cy="12" r="1.6" fill="currentColor" stroke="none"></circle>
                </svg>
            </x-slot:icon>
            Vigilância de partes
        </x-sidebar.item>

        <x-sidebar.item href="/app/prazos">
            <x-slot:icon>
                <svg class="sidebar__item-icon" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M7 3v3m10-3v3M4 9h16M5 5h14a1 1 0 011 1v14H4V6a1 1 0 011-1zm3 8h3m2 0h3m-8 4h3"></path>
                </svg>
            </x-slot:icon>
            Prazos e audiências
        </x-sidebar.item>

        {{-- Cálculos saiu de "Ferramentas jurídicas" em 2026-09-01 e o grupo deixou de existir:
             com "Tribunais atendidos" virando modal nas telas de monitoramento e vigilância, ele
             ficaria com um item só — e `<details>` de um item é um clique cobrado para nada.
             DIREITO passou a ter 5 itens rasos e nenhum submenu. --}}
        <x-sidebar.item href="/app/calculos"
                        data-active-paths="/app/atualizacao-judicial,/app/custo-processo,/app/calculo-judicial">
            <x-slot:icon>
                <svg class="sidebar__item-icon" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M12 4v16M5 8h14M7 8l-3 6h6L7 8zm10 0l-3 6h6l-3-6z"></path>
                </svg>
            </x-slot:icon>
            Cálculos judiciais
        </x-sidebar.item>
    </x-sidebar.section>
    @endif

    {{-- FISCAL — fusão de DOCUMENTOS + INTELIGÊNCIA (um título e um gap a menos = −56px).
         Colapsada nas visões sem prioridade fiscal; continua acessível e autoabre por rota. --}}
    {{-- `consultas` entra no gate da seção por causa do Score Fiscal, que vive em Inteligência
         Fiscal mas responde por `app.risk.*`. Sem ele, quem só tem consultas PODIA abrir o score
         e mesmo assim não o via — a invariante aqui é "visível ⟺ permitido", nos dois sentidos. --}}
    @if($__permite('documentos') || $__permite('relatorios') || $__permite('consultas'))
    {{-- FISCAL é SEMPRE <details>, como DIREITO já era (2026-08-08). Antes ela virava um <div>
         fixo na visão contador, e com o seletor no topo isso obrigaria o JS a trocar o TIPO do
         elemento a cada clique — reconstruir a seção em vez de alternar um atributo. Agora a
         visão mexe só no `open`, que é o que ela sempre significou. Efeito colateral bem-vindo:
         o contador também pode recolher FISCAL quando estiver trabalhando fora dela. --}}
    <x-sidebar.section title="FISCAL" :collapsible="true"
                       :open="! $__fiscalColapsavel || $__emRotaFiscal"
                       :auto-open="$__fiscalColapsavel && $__emRotaFiscal"
                       hint="Notas · EFD/XML · Clearance · BI"
                       data-visao-secao="fiscal">
        @if($__permite('documentos'))
        <x-sidebar.group title="Notas Fiscais" :open="request()->is('app/notas*') || request()->is('app/catalogo*')">
            <x-slot:icon>
                <svg class="sidebar__item-icon" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M6 3h12v18l-3-2-3 2-3-2-3 2V3zm3 4h6m-6 4h6m-6 4h3"></path>
                </svg>
            </x-slot:icon>

            <x-sidebar.group-item href="/app/notas">Listagem</x-sidebar.group-item>
            <x-sidebar.group-item href="/app/notas/dashboard">Dashboard</x-sidebar.group-item>
            {{-- /app/catalogo é rota do módulo `relatorios` (app.catalogo.*), apesar de morar
                 no grupo de notas — sem este gate o item aparecia e devolvia 403. --}}
            @if($__permite('relatorios'))
                <x-sidebar.group-item href="/app/catalogo">Catálogo</x-sidebar.group-item>
            @endif
        </x-sidebar.group>

        <x-sidebar.group title="Importação" :open="request()->is('app/importacao/*')">
            <x-slot:icon>
                <svg class="sidebar__item-icon" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M12 16V4m0 0L8 8m4-4l4 4M5 14v5h14v-5"></path>
                </svg>
            </x-slot:icon>

            <x-sidebar.group-item href="/app/importacao/efd">EFD</x-sidebar.group-item>
            <x-sidebar.group-item href="/app/importacao/xml">XML</x-sidebar.group-item>
            <x-sidebar.group-item href="/app/importacao/historico">Histórico</x-sidebar.group-item>
        </x-sidebar.group>

        <x-sidebar.group title="Clearance NF-e" :open="request()->is('app/clearance*')">
            <x-slot:icon>
                <svg class="sidebar__item-icon" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M7 3h7l4 4v14H7V3zm7 0v5h5M9.5 14l2 2 4-4"></path>
                </svg>
            </x-slot:icon>

            <x-sidebar.group-item href="/app/clearance/dashboard">Dashboard</x-sidebar.group-item>
            <x-sidebar.group-item href="/app/clearance/notas">Verificar Notas</x-sidebar.group-item>
            @if(config('clearance.busca_avulsa.habilitada'))
                <x-sidebar.group-item href="/app/clearance/buscar">Buscar Notas</x-sidebar.group-item>
            @endif
        </x-sidebar.group>
        @endif

        {{-- Inteligência reúne BI, resumo e Score Fiscal. O score não é consulta avulsa nem
             monitoramento recorrente, então não compete mais por significado em CONSULTAS. --}}
        @if($__permite('relatorios') || $__permite('consultas'))
        <x-sidebar.group title="Inteligência Fiscal" :open="request()->is('app/bi/*') || request()->is('app/resumo-fiscal*') || request()->is('app/score-fiscal*')">
            <x-slot:icon>
                <svg class="sidebar__item-icon" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M4 5v14h16M7 15l4-5 3 3 5-7"></path>
                </svg>
            </x-slot:icon>

            @if($__permite('relatorios'))
                <x-sidebar.group-item href="/app/bi/dashboard">Dashboard BI</x-sidebar.group-item>
            @endif
            {{-- Score Fiscal responde por app.risk.*, que é módulo `consultas` — não `relatorios`. --}}
            @if($__permite('consultas'))
                <x-sidebar.group-item href="/app/score-fiscal">Score Fiscal</x-sidebar.group-item>
            @endif
            @if($__permite('relatorios'))
                <x-sidebar.group-item href="/app/bi/catalogo-itens" pill="Novo" pill-until="2026-07-31" :lock="! $__biCompleto">Catálogo de Itens</x-sidebar.group-item>
                <x-sidebar.group-item href="/app/bi/cruzamentos" pill="Novo" pill-until="2026-07-31" :lock="! $__biCompleto">Cruzamentos</x-sidebar.group-item>
                <x-sidebar.group-item href="/app/resumo-fiscal">Resumo Fiscal</x-sidebar.group-item>
            @endif
        </x-sidebar.group>
        @endif
    </x-sidebar.section>
    @endif

    {{-- CADASTROS --}}
    @if($__permite('clientes') || $__gereConta)
    <x-sidebar.section title="CADASTROS">
        {{-- /app/minha-empresa exige gestão da conta (EnforceAccountAccess), não o módulo clientes. --}}
        @if($__gereConta)
        <x-sidebar.item href="/app/minha-empresa">
            <x-slot:icon>
                <svg class="sidebar__item-icon" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 21V5a2 2 0 00-2-2H7a2 2 0 00-2 2v16m14 0h2m-2 0h-5m-9 0H3m2 0h5M9 7h1m-1 4h1m4-4h1m-1 4h1m-5 10v-5a1 1 0 011-1h2a1 1 0 011 1v5m-4 0h4"></path>
                </svg>
            </x-slot:icon>
            Empresa
        </x-sidebar.item>
        @endif

        @if($__permite('clientes'))
        <x-sidebar.item href="/app/clientes">
            <x-slot:icon>
                <svg class="sidebar__item-icon" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M3 5h18v14H3V5zm6.5 5a2 2 0 11-4 0 2 2 0 014 0zM5 16c.4-1.7 1.2-2.5 2.5-2.5S9.6 14.3 10 16m3-7h5m-5 4h5"></path>
                </svg>
            </x-slot:icon>

            Clientes
        </x-sidebar.item>

        <x-sidebar.item href="/app/participantes">
            <x-slot:icon>
                <svg class="sidebar__item-icon" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 20h5v-2a3 3 0 00-5.356-1.857M17 20H7m10 0v-2c0-.656-.126-1.283-.356-1.857M7 20H2v-2a3 3 0 015.356-1.857M7 20v-2c0-.656.126-1.283.356-1.857m0 0a5.002 5.002 0 019.288 0M15 7a3 3 0 11-6 0 3 3 0 016 0zm6 3a2 2 0 11-4 0 2 2 0 014 0zM7 10a2 2 0 11-4 0 2 2 0 014 0z"></path>
                </svg>
            </x-slot:icon>

            Participantes
        </x-sidebar.item>
        @endif
    </x-sidebar.section>
    @endif

    {{-- API é a ÚLTIMA seção e fica sozinha: é a mesma capacidade das outras servida por outra
         porta — quem integra não navega, e quem navega não integra. Ficava dentro de CONSULTAS até
         2026-08-25; separada, ela para de disputar atenção com o produto do dia a dia e ganha a
         divisória de seção (`.sidebar__section + .sidebar__section`) só para si.

         Gate igual ao de CONSULTAS (`consultas`), porque o escopo emissível DERIVA do catálogo de
         fontes — sem consultas não há o que servir por token.

         🔴 O selo "Breve" SAIU em 2026-08-31: até ali não havia endpoint de consulta publicado, e
         hoje há três (as do registro de imóveis), respondendo em produção e cobrando. A sidebar
         anuncia o estado do PRODUTO — mantê-lo faria a plataforma desmentir a própria porta, que é
         o inverso do que o selo existe para evitar. Se um dia todas as APIs voltarem a ser card, o
         selo volta com elas. --}}
    @if($__permite('consultas'))
    <x-sidebar.section title="API">
        <x-sidebar.item href="/app/apis">
            <x-slot:icon>
                <svg class="sidebar__item-icon" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M9 8l-5 4 5 4m6-8l5 4-5 4"></path>
                </svg>
            </x-slot:icon>
            APIs
        </x-sidebar.item>
    </x-sidebar.section>
    @endif

@endif

    <x-slot:footer>
        @php
            $__actor = $actorUser ?? auth()->user();
            $__u = isset($accountContext) ? $accountContext->owner() : auth()->user();
            // Fonte única: User::hasActiveTrial() (prazo independente do saldo restante)
            $__trialOn = $__u && $__u->hasActiveTrial();
        @endphp
        @if($__trialOn && $__ehDono)
            @php
                $__dias = max(0, (int) ceil(now()->diffInDays($__u->trial_expires_at)));
                $__diasTotal = max(1, (int) config('trial.validade_dias'));
                $__pct = max(4, min(100, (int) round($__dias / $__diasTotal * 100)));
                $__creditos = (int) $__u->trial_credits_remaining;
            @endphp
            {{-- Cores em `.sidebar__trial*` (app.css), junto do resto da paleta navy: escritas
                 aqui elas ficavam de fora quando o painel mudou de fundo.
                 `data-no-active` porque este link NÃO é `[data-sidebar-link]` — sem ele o
                 `setActiveLink` do layout.js pinta o cartão inteiro de `text-gray-600`. --}}
            <a href="/app/planos" data-link data-no-active data-trial-widget class="sidebar__trial">
                <div class="flex items-center justify-between gap-2">
                    <span class="sidebar__trial-rotulo">Trial</span>
                    <span class="sidebar__trial-valor">@brl(($__creditos))</span>
                </div>
                <div class="sidebar__trial-barra">
                    <div class="sidebar__trial-barra-preenchida" style="width:{{ $__pct }}%;"></div>
                </div>
                <div class="mt-2 flex items-center justify-between gap-2 text-sm">
                    <span class="sidebar__trial-dias">{{ $__dias }} {{ $__dias === 1 ? 'dia restante' : 'dias restantes' }}</span>
                    <span class="sidebar__trial-cta">Ver planos</span>
                </div>
            </a>
        @endif
        <div class="sidebar__user">
            <details class="group/user-details sidebar__user-panel flex flex-col-reverse marker:content-none [&::-webkit-details-marker]:hidden">
                <summary class="sidebar__user-trigger outline-none select-none">
                    {{-- Iniciais do ATOR, mesma peça do hero de /app/perfil e do avatar da topbar
                         (`App\Support\AvatarUsuario` é a fonte única). --}}
                    <x-avatar-usuario :user="$__actor" tamanho="sm" class="sidebar__user-avatar" />
                    @php
                        $__saldoBrl = round(($__u?->credits ?? 0), 2);
                        $__planoAtual = $__u ? app(\App\Services\Entitlements\EntitlementService::class)->planFor($__u) : null;
                        $__planoNome = $__trialOn ? 'Trial' : ($__planoAtual?->nome ?? 'Gratuito');
                    @endphp
                    <span class="min-w-0 flex-1">
                        <span class="sidebar__user-name">{{ $__actor?->name ?? 'Usuário' }}</span>
                        {{-- Plano + saldo no lugar do rótulo estático "Conta" — não ocupa espaço extra --}}
                        <span class="sidebar__user-role" title="Plano atual e saldo disponível">
                            <span>{{ $__planoNome }}</span>
                            <span aria-hidden="true">·</span>
                            <span data-sidebar-saldo class="sidebar__user-saldo">@brl($__saldoBrl)</span>
                        </span>
                    </span>
                    {{-- Sem `transition-transform duration-200` aqui: utility de transição mora em `@layer utilities` e apaga a `transition` que o rail declara em `components` (camada vence especificidade), e a seta voltava a aparecer no INSTANTE do hover, dentro do rail de 64px. A rotação e o giro de 200ms passaram para `.sidebar__user-trigger .sidebar__group-arrow` no app.css. --}}
                    <svg class="sidebar__group-arrow group-open/user-details:rotate-180" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 15l7-7 7 7"></path>
                    </svg>
                </summary>

                {{-- Um destino por ASSUNTO, não uma linha por tela. As telas de Conta (perfil,
                     equipe, privacidade, notificações) viraram abas de /app/perfil, e as de
                     Financeiro (saldo, consumo, planos) viraram abas de /app/saldo — o menu escolhe
                     o assunto, a aba escolhe a tela. Aba nova entra em `App\Support\AbasConta`,
                     nunca de volta aqui.

                     Financeiro VOLTOU ao menu em 2026-08-18: o chip da topbar continua sendo a
                     porta rápida, mas ele mostra saldo e recarga — quem procura assinatura, extrato
                     ou consumo procura junto com "Minha conta", e o rodapé é onde o assunto conta
                     mora. Não é um segundo CONTROLE (o chip não tem estado próprio), é um segundo
                     caminho para a mesma rota — diferente da troca de visão, que era estado
                     duplicado. Gate `$__ehDono`: cobrança é do dono
                     (`EnforceAccountAccess::isBillingRoute`), e item que devolve 403 é pior que
                     item ausente. --}}
                <div class="sidebar__user-menu group-open/user-details:block hidden">
                    <a href="/app/perfil" data-link data-sidebar-user-link class="sidebar__user-menu-item">
                        <svg class="sidebar__user-menu-item-icon" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M16 7a4 4 0 11-8 0 4 4 0 018 0zM12 14a7 7 0 00-7 7h14a7 7 0 00-7-7z"></path>
                        </svg>
                        <span class="sidebar__item-label">Minha conta</span>
                    </a>

                    @if($__ehDono)
                        {{-- Mesmo ícone (carteira) do chip de saldo da topbar: os dois abrem
                             /app/saldo, então desenhar dois glifos diferentes para o mesmo destino
                             faria o usuário achar que são coisas distintas. --}}
                        <a href="/app/saldo" data-link data-sidebar-user-link
                           data-active-paths="/app/faixa-comercial,/app/planos"
                           class="sidebar__user-menu-item">
                            <svg class="sidebar__user-menu-item-icon" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M4 7.5A2.5 2.5 0 016.5 5H18a2 2 0 012 2v11a2 2 0 01-2 2H6a2 2 0 01-2-2V7.5zm0 0A2.5 2.5 0 006.5 10H20m-4 3h4v4h-4a2 2 0 010-4z"></path>
                            </svg>
                            <span class="sidebar__item-label">Assinatura e saldo</span>
                        </a>
                    @endif

                    {{-- A Visão da navegação saiu daqui em 2026-08-08: virou faixa segmentada fixa
                         abaixo da logo (x-sidebar.visao). Ela reorganiza o menu inteiro, então
                         cobrar "expandir o menu do usuário" para trocar era o inverso do que a
                         frequência de uso pede. Não recriar o bloco aqui — dois controles pro
                         mesmo estado voltam a divergir. docs/plataforma/sidebar.md --}}

                    <a href="/app/suporte" data-link data-sidebar-user-link class="sidebar__user-menu-item">
                        <svg class="sidebar__user-menu-item-icon" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M4 13v-2a8 8 0 0116 0v2M4 13h3v6H6a2 2 0 01-2-2v-4zm16 0h-3v6h1a2 2 0 002-2v-4zm-3 6c0 1.1-.9 2-2 2h-3"></path>
                        </svg>
                        <span class="sidebar__item-label">Suporte</span>
                    </a>

                    @if(auth()->user()?->podeAcessarMarketing())
                        <div class="sidebar__user-menu-divider"></div>
                        <a href="/app/marketing" data-link data-sidebar-user-link class="sidebar__user-menu-item">
                            <svg class="sidebar__user-menu-item-icon" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11 5.882V19.24a1.76 1.76 0 01-3.417.592l-2.147-6.15M18 13a3 3 0 100-6M5.436 13.683A4.001 4.001 0 017 6h1.832c4.1 0 7.625-1.234 9.168-3v14c-1.543-1.766-5.067-3-9.168-3H7a3.988 3.988 0 01-1.564-.317z"></path>
                            </svg>
                            <span class="sidebar__item-label">Marketing</span>
                        </a>
                    @endif

                    @if(auth()->user()?->is_admin)
                        <div class="sidebar__user-menu-divider"></div>
                        <a href="/app/admin" data-link data-sidebar-user-link class="sidebar__user-menu-item">
                            <svg class="sidebar__user-menu-item-icon" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 12l2-2m0 0l7-7 7 7M5 10v10a1 1 0 001 1h3m10-11l2 2m-2-2v10a1 1 0 01-1 1h-3m-6 0a1 1 0 001-1v-4a1 1 0 011-1h2a1 1 0 011 1v4a1 1 0 001 1m-6 0h6"></path>
                            </svg>
                            <span class="sidebar__item-label">Admin</span>
                        </a>
                    @endif
                </div>
            </details>

            <div class="sidebar__logout">
                <form action="{{ route('logout') }}" method="POST" id="logout-form-header">
                    @csrf
                    <button type="submit" class="sidebar__logout-btn">
                        <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 16l4-4m0 0l-4-4m4 4H7m6 4v1a3 3 0 01-3 3H6a3 3 0 01-3-3V7a3 3 0 013-3h4a3 3 0 013 3v1"></path>
                        </svg>
                        <span class="sidebar__logout-label">Sair</span>
                    </button>
                </form>
            </div>
        </div>
    </x-slot:footer>
</x-sidebar.layout>
