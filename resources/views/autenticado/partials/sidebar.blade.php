<div class="sidebar__overlay" id="sidebar-overlay"></div>

@php
    // Visão da navegação é preferência PESSOAL, então lê do ator — dentro de /app o
    // ResolveAccountContext troca auth()->user() pelo OWNER, e usar isso aqui faria a
    // escolha de um colaborador sumir (ou vazar para o menu de outra pessoa).
    $__visaoUser = $actorUser ?? auth()->user();

    // Visão filtra somente o menu; rotas e PaletteRegistry continuam independentes.
    $__visaoAtual = $__visaoUser?->visaoNavegacao() ?? 'contador';
    $__secoesVisiveis = \App\Models\User::secoesAbertasPara($__visaoAtual);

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
{{-- O console não leva atalho para o chat da Clara (pedido de 18/11/2026): o admin vê o USO dela no grupo
     "Clara · uso"; conversar continua pela sidebar do produto e pelo Ctrl+K. --}}
@if(in_array($__chapeu, ['admin', 'marketing'], true))
    {{-- Árvore canônica, filtrada pelas permissões do ator em qualquer tela do console. --}}
    @php
        $__consoleGrupos = \App\Support\AdminNav::gruposPara($__visaoUser);
        $__adminFilas = collect($__visaoUser?->is_admin ? app(\App\Services\Admin\FilaOperacionalService::class)->filas() : [])->keyBy('chave');
        $__adminContagens = $__adminFilas->map(fn ($f) => $f['quantidade'])->all();
        $__adminContagens['mensageria'] = isset($__consoleGrupos['mensageria']) ? \App\Models\WhatsappConversa::where('nao_lidas', '>', 0)->count() : 0;
        // Sessões do RPA que precisam de ação (painel /app/admin/sessoes). Cache curto: o painel lê arquivos e o vigia.
        $__adminContagens['sessoes'] = $__visaoUser?->is_admin ? \Illuminate\Support\Facades\Cache::remember('admin:sessoes:acoes', 60, fn () => count(app(\App\Services\Rpa\PainelSessoes::class)->montar()['acoes'])) : 0;
        $__adminGrupoAtivo = \App\Support\AdminNav::grupoDoCaminho(request()->path());
        $__adminIcones = [
            'marketing' => 'M11 5.882V19.24a1.76 1.76 0 01-3.417.592l-2.147-6.15M18 13a3 3 0 100-6M5.436 13.683A4.001 4.001 0 017 6h1.832c4.1 0 7.625-1.234 9.168-3v14c-1.543-1.766-5.067-3-9.168-3H7a3.988 3.988 0 01-1.564-.317z',
            'funil' => 'M3 4h18l-7 8v6l-4 2v-8L3 4z',
            // Painel.
            'visao' => 'M4 5a1 1 0 011-1h14a1 1 0 011 1v2a1 1 0 01-1 1H5a1 1 0 01-1-1V5zM4 13a1 1 0 011-1h6a1 1 0 011 1v6a1 1 0 01-1 1H5a1 1 0 01-1-1v-6zM16 13a1 1 0 011-1h2a1 1 0 011 1v6a1 1 0 01-1 1h-2a1 1 0 01-1-1v-6z',
            // Chave — sessões e logins do RPA.
            'sessoes' => 'M15 7a2 2 0 012 2m4 0a6 6 0 01-7.743 5.743L11 17H9v2H7v2H4a1 1 0 01-1-1v-2.586a1 1 0 01.293-.707l5.964-5.964A6 6 0 1121 9z',
            // Prancheta — a trilha de consultas.
            'trilha-consultas' => 'M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2m-6 9h6m-6-4h6',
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
            // Brilho da Clara — uso do assistente.
            'assistente' => 'M12 2.5 13.9 8 19.5 9.9 13.9 11.8 12 17.3 10.1 11.8 4.5 9.9 10.1 8zM18 15l.9 2.6 2.6.9-2.6.9L18 22l-.9-2.6-2.6-.9 2.6-.9z',
            // Balão de chat.
            'mensageria' => 'M8 12h.01M12 12h.01M16 12h.01M21 12c0 4.418-4.03 8-9 8-1.487 0-2.89-.32-4.13-.888L3 20l1.09-3.267C3.4 15.55 3 13.86 3 12c0-4.418 4.03-8 9-8s9 3.582 9 8z',
        ];
    @endphp
    <x-sidebar.section title="CONSOLE">
        @if($__chapeu === 'admin' && $__visaoUser?->is_admin)
            <x-sidebar.group title="Nesta tela" data-admin-local-nav>
                <x-slot:icon>
                    <svg width="20" height="20" class="sidebar__item-icon" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                        <path stroke-linecap="round" stroke-width="1.8" d="M4 6h16M4 12h12M4 18h8"/>
                    </svg>
                </x-slot:icon>
                <input type="search" data-admin-local-search aria-label="Buscar nesta tela" placeholder="Buscar nesta tela" class="admin-local-search">
                <div data-admin-local-results></div>
            </x-sidebar.group>
        @endif
        @foreach($__consoleGrupos as $__gChave => $__g)
            @php
                $__gChaves = $__g['filhos'] === [] ? [$__gChave] : array_keys($__g['filhos']);
                $__gBadge = collect($__gChaves)->sum(fn ($c) => $__adminContagens[$c] ?? 0);
            @endphp
            @if(count($__g['filhos']) > 1)
                <x-sidebar.group :title="$__g['rotulo']" :badge="$__gBadge" :open="$__adminGrupoAtivo === $__gChave">
                    <x-slot:icon>
                        <svg width="20" height="20" class="sidebar__item-icon" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="{{ $__adminIcones[$__gChave] }}"></path>
                        </svg>
                    </x-slot:icon>
                    @foreach($__g['filhos'] as $__folha => [$__rotulo, $__href])
                        <x-sidebar.group-item :href="$__href" :data-nav-shortcut="str_starts_with($__folha, 'atalho-') ? 'true' : null">{{ $__rotulo }}</x-sidebar.group-item>
                    @endforeach
                </x-sidebar.group>
            @else
                <x-sidebar.item :href="$__g['href']"
                                :data-active-paths="implode(',', \App\Support\AdminNav::caminhosDoGrupo($__gChave))"
                                :badge="$__gBadge ?: null"
                                :badge-label="'Itens na fila de '.$__g['rotulo']"
                                @class(['sidebar__item--active' => $__adminGrupoAtivo === $__gChave])>
                    <x-slot:icon>
                        <svg width="20" height="20" class="sidebar__item-icon" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="{{ $__adminIcones[$__gChave] }}"></path>
                        </svg>
                    </x-slot:icon>
                    {{ $__g['rotulo'] }}
                </x-sidebar.item>
            @endif
        @endforeach

        {{-- Saída explícita. Sem ela a única forma de voltar ao produto era a logo (que não se
             anuncia como botão de voltar) ou o menu do usuário lá embaixo — e quem entrou no
             console ficava sem porta de saída visível. Separado por uma borda: é ação de SAIR
             daqui, não mais um destino da lista. --}}
        <x-sidebar.item :href="$__voltarProduto" style="margin-top:10px; padding-top:12px; border-top:1px solid var(--sb-cor-borda)">
            <x-slot:icon>
                <svg width="20" height="20" class="sidebar__item-icon" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M11 17l-5-5m0 0l5-5m-5 5h12"></path>
                </svg>
            </x-slot:icon>
            Voltar ao painel
        </x-sidebar.item>
    </x-sidebar.section>
@else
    {{-- Acessos diários + ferramentas do vertical + organização da carteira. --}}
    <div class="sidebar__primary">
        @if($__permite('painel'))
        <x-sidebar.item href="/app/dashboard">
            <x-slot:icon>
                <svg width="20" height="20" class="sidebar__item-icon" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 5a1 1 0 011-1h14a1 1 0 011 1v2a1 1 0 01-1 1H5a1 1 0 01-1-1V5zM4 13a1 1 0 011-1h6a1 1 0 011 1v6a1 1 0 01-1 1H5a1 1 0 01-1-1v-6zM16 13a1 1 0 011-1h2a1 1 0 011 1v6a1 1 0 01-1 1h-2a1 1 0 01-1-1v-6z"></path>
                </svg>
            </x-slot:icon>
            Início
        </x-sidebar.item>
        @endif
        @php
            $__assistenteLiberado = \App\Services\Assistente\AcessoAssistente::permitido(request());
        @endphp
        <x-sidebar.item :href="$__assistenteLiberado ? '/app/assistente' : '/app/assistente/conhecer'"
                        :pill="$__assistenteLiberado ? null : 'Em breve'" pill-tom="breve">
            <x-slot:icon><svg width="20" height="20" class="sidebar__item-icon" fill="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path d="M12 2.5 13.9 8 19.5 9.9 13.9 11.8 12 17.3 10.1 11.8 4.5 9.9 10.1 8zM18 15l.9 2.6 2.6.9-2.6.9L18 22l-.9-2.6-2.6-.9 2.6-.9z"/></svg></x-slot:icon>
            Clara · IA
        </x-sidebar.item>
        @if($__permite('consultas'))
        <x-sidebar.item :href="\App\Support\ConsultaPorAlvo::entrada()" data-active-paths="/app/consulta,/app/consultas,/app/monitoramento">
            <x-slot:icon><svg width="20" height="20" class="sidebar__item-icon" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-width="1.8" stroke-linecap="round" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"/></svg></x-slot:icon>
            Consultas
        </x-sidebar.item>
        @endif
        {{-- Investigação fica no topo comum, fora dos blocos de visão: advogado, imobiliária e
             contador usam o canvas (Felipe, 2026-10-02). Mesmo gate da rota: módulo `consultas`
             (ModuloRotas) + janela `BuscaBens::liberadaPara` do ator. --}}
        @if($__permite('consultas') && \App\Support\BuscaBens::liberadaPara($__visaoUser))
        <x-sidebar.item href="/app/investigacao">
            <x-slot:icon><svg width="20" height="20" class="sidebar__item-icon" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" d="M12 5a2 2 0 100 4 2 2 0 000-4zM5 15a2 2 0 100 4 2 2 0 000-4zm14 0a2 2 0 100 4 2 2 0 000-4zM11 8.5l-5 7m7-7l5 7M7 17h10"/></svg></x-slot:icon>
            Investigação
        </x-sidebar.item>
        @endif
        {{-- Relatórios (R1, 2026-10-07): topo comum, todas as visões. Quem ainda não pode pedir vê o
             selo "Em breve" e a tela com os cards; o gate de verdade é o do controller. --}}
        @if($__permite('consultas'))
        <x-sidebar.item href="/app/relatorios" :pill="\App\Services\Relatorios\RelatorioPedidoService::liberadoPara($__visaoUser) ? null : 'Em breve'" pill-tom="breve">
            <x-slot:icon><svg width="20" height="20" class="sidebar__item-icon" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" d="M9 17v-2m3 2v-4m3 4v-6M7 3h7l5 5v11a2 2 0 01-2 2H7a2 2 0 01-2-2V5a2 2 0 012-2zM14 3v5h5"/></svg></x-slot:icon>
            Relatórios
        </x-sidebar.item>
        @endif
        {{-- Bens = acervo do que as investigações localizaram (penhora, due diligence de imóvel,
             fiador). Só advogado e imobiliária: para o contador é uso marginal e segue no Ctrl+K
             (Felipe, 2026-10-02). Gate do acervo, não do canvas — enquanto a janela pública está
             fechada só admin vê, e o item aparece sozinho quando ela abrir. --}}
        @if($__permite('consultas') && \App\Support\BuscaBens::acervoLiberadoPara($__visaoUser))
        <div data-sidebar-visoes="advogado imobiliaria" @if($__visaoAtual === 'contador') hidden @endif>
            <x-sidebar.item href="/app/bens">
                <x-slot:icon><svg width="20" height="20" class="sidebar__item-icon" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" d="M3 11l9-7 9 7M5 9.5V20h14V9.5M10 20v-5h4v5"/></svg></x-slot:icon>
                Bens
            </x-sidebar.item>
        </div>
        @endif

        @if($__permite('processos'))
        <div class="sidebar__block" role="group" aria-label="Jurídico" data-sidebar-visoes="advogado imobiliaria" @if($__visaoAtual === 'contador') hidden @endif>
            <div class="sidebar__block-heading">Jurídico</div>
            <x-sidebar.item href="/app/processos">
            <x-slot:icon>
                <svg width="20" height="20" class="sidebar__item-icon" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2m-6 9l2 2 4-4"></path>
                </svg>
            </x-slot:icon>
            Processos
        </x-sidebar.item>
<x-sidebar.item href="/app/prazos" >
            <x-slot:icon>
                <svg width="20" height="20" class="sidebar__item-icon" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" d="M8 3v4m8-4v4M4 10h16M5 5h14a1 1 0 011 1v14H4V6a1 1 0 011-1zm3 9h3m-3 3h6"/></svg>
            </x-slot:icon>
            Prazos
        </x-sidebar.item>
<x-sidebar.item href="/app/vigilancia" >
            <x-slot:icon>
                <svg width="20" height="20" class="sidebar__item-icon" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" d="M2 12s3.5-7 10-7 10 7 10 7-3.5 7-10 7S2 12 2 12zm13 0a3 3 0 11-6 0 3 3 0 016 0z"/></svg>
            </x-slot:icon>
            Vigilância
        </x-sidebar.item>
        {{-- Radar de distribuição: mesmo gate da tela e da aba (`liberadoPara` do ATOR) — hoje só admin. --}}
        @if(\App\Services\Monitoramento\RadarDistribuicaoService::liberadoPara($__visaoUser))
<x-sidebar.item href="/app/processos/radar">
            <x-slot:icon>
                <svg width="20" height="20" class="sidebar__item-icon" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" d="M12 12l6-6M20.5 12A8.5 8.5 0 1112 3.5M16.5 12A4.5 4.5 0 1112 7.5"/><circle cx="12" cy="12" r="1.2" fill="currentColor" stroke="none"/></svg>
            </x-slot:icon>
            Radar
        </x-sidebar.item>
        @endif
            <div data-visao-secao="direito" @if(! $__secoesVisiveis['direito']) hidden @endif>
                <x-sidebar.item href="/app/oab" :pill="\App\Support\MonitoramentoOab::janelaPublica() ? null : 'Breve'" pill-tom="breve">
            <x-slot:icon>
                <svg width="20" height="20" class="sidebar__item-icon" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M4 6h16M4 12h10M4 18h7m9-3l-3 3-2-2"></path>
                </svg>
            </x-slot:icon>
            OAB
        </x-sidebar.item>
<x-sidebar.item href="/app/calculos"
                        data-active-paths="/app/atualizacao-judicial,/app/custo-processo,/app/calculo-judicial">
            <x-slot:icon>
                <svg width="20" height="20" class="sidebar__item-icon" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M12 4v16M5 8h14M7 8l-3 6h6L7 8zm10 0l-3 6h6l-3-6z"></path>
                </svg>
            </x-slot:icon>
            Cálculos
        </x-sidebar.item>
            </div>
        </div>
        @endif

        @php
            $__abasFiscais = \App\Support\AbasConta::para('fiscal');
            $__iconesFiscais = [
                'notas' => 'M6 3h12v18l-3-2-3 2-3-2-3 2V3zm3 4h6m-6 4h6m-6 4h3',
                'importacao' => 'M12 16V4m0 0L8 8m4-4l4 4M5 14v5h14v-5',
                'clearance' => 'M7 3h7l4 4v14H7V3zm7 0v5h5M9.5 14l2 2 4-4',
                'inteligencia' => 'M4 5v14h16M7 15l4-5 3 3 5-7',
            ];
            $__caminhosFiscais = [
                'notas' => '/app/notas,/app/catalogo',
                'importacao' => '/app/importacao',
                'clearance' => '/app/clearance',
                'inteligencia' => '/app/bi,/app/resumo-fiscal,/app/score-risco',
            ];
        @endphp
        @if($__abasFiscais !== [])
        <div class="sidebar__block" role="group" aria-label="Fiscal" data-visao-secao="fiscal" @if(! $__secoesVisiveis['fiscal']) hidden @endif>
            <div class="sidebar__block-heading">Fiscal</div>
            @foreach($__abasFiscais as $__abaFiscal)
                <x-sidebar.item :href="$__abaFiscal['href']" :data-active-paths="$__caminhosFiscais[$__abaFiscal['id']]">
                    <x-slot:icon><svg width="20" height="20" class="sidebar__item-icon" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" d="{{ $__iconesFiscais[$__abaFiscal['id']] }}"/></svg></x-slot:icon>
                    {{ $__abaFiscal['id'] === 'notas' ? 'Notas fiscais' : $__abaFiscal['label'] }}
                </x-sidebar.item>
            @endforeach
        </div>
        @endif

        @if($__permite('clientes') || $__permite('documentos') || $__permite('tarefas') || $__gereConta)
        <div class="sidebar__block" role="group" aria-label="Organização">
            <div class="sidebar__block-heading">Organização</div>
        @if($__permite('tarefas'))
        <x-sidebar.item href="/app/mensagens">
            <x-slot:icon><svg width="20" height="20" class="sidebar__item-icon" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" d="M21 11.5a8.4 8.4 0 0 1-.9 3.8 8.5 8.5 0 0 1-7.6 4.7 8.4 8.4 0 0 1-3.8-.9L3 21l1.9-5.7a8.4 8.4 0 0 1-.9-3.8 8.5 8.5 0 0 1 4.7-7.6 8.4 8.4 0 0 1 3.8-.9H13a8.5 8.5 0 0 1 8 8v.5Z"/></svg></x-slot:icon>
            Mensagens
        </x-sidebar.item>
        <x-sidebar.item href="/app/tarefas">
            <x-slot:icon><svg width="20" height="20" class="sidebar__item-icon" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" d="m4 6 2 2 4-4m3 2h7M4 12l2 2 4-4m3 2h7M4 18l2 2 4-4m3 2h7"/></svg></x-slot:icon>
            Tarefas
        </x-sidebar.item>
        @endif
        @if($__gereConta)
        <x-sidebar.item href="/app/perfil/equipe">
            <x-slot:icon><svg width="20" height="20" class="sidebar__item-icon" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2m20 0v-2a4 4 0 0 0-3-3.87M9 11a4 4 0 1 0 0-8 4 4 0 0 0 0 8m8-7.87a4 4 0 0 1 0 7.75"/></svg></x-slot:icon>
            Equipe
        </x-sidebar.item>
        @endif
            @if($__permite('clientes'))
            <x-sidebar.item href="/app/clientes">
            <x-slot:icon>
                <svg width="20" height="20" class="sidebar__item-icon" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M3 5h18v14H3V5zm6.5 5a2 2 0 11-4 0 2 2 0 014 0zM5 16c.4-1.7 1.2-2.5 2.5-2.5S9.6 14.3 10 16m3-7h5m-5 4h5"></path>
                </svg>
            </x-slot:icon>
            Clientes
        </x-sidebar.item>
<x-sidebar.item href="/app/participantes" >
            <x-slot:icon>
                <svg width="20" height="20" class="sidebar__item-icon" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" d="M17 20h5v-2a3 3 0 00-5.356-1.857M7 20H2v-2a3 3 0 015.356-1.857M7 20v-2a5 5 0 0110 0v2H7zm8-13a3 3 0 11-6 0 3 3 0 016 0zm6 1a2 2 0 11-4 0 2 2 0 014 0zM7 8a2 2 0 11-4 0 2 2 0 014 0z"/></svg>
            </x-slot:icon>
            Participantes
        </x-sidebar.item>
            @endif
            @if($__permite('documentos'))
            <x-sidebar.item href="/app/arquivos">
            <x-slot:icon>
                <svg width="20" height="20" class="sidebar__item-icon" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 7a2 2 0 012-2h4l2 2h8a2 2 0 012 2v8a2 2 0 01-2 2H5a2 2 0 01-2-2V7z"></path>
                </svg>
            </x-slot:icon>
            Arquivos
        </x-sidebar.item>
            @endif
        </div>
        @endif
    </div>

@endif

    <x-slot:footer>
        @php
            $__actor = $actorUser ?? auth()->user();
            $__u = isset($accountContext) ? $accountContext->owner() : auth()->user();
            // Fonte única: User::hasActiveTrial() (prazo independente do saldo restante)
            $__trialOn = $__u && \App\Support\Planos\NomePlano::emTrial($__u);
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
                    <span class="sidebar__trial-valor">{{ \App\Support\TrialOferta::ehManual($__u->trial_source) ? \App\Support\TrialOferta::planoNomeDe($__u->trial_source) : \App\Support\Dinheiro::brl($__creditos) }}</span>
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
            <details class="group/user-details sidebar__user-panel">
                <summary class="sidebar__user-trigger select-none" aria-label="Abrir opções da conta">
                    {{-- Iniciais do ATOR, mesma peça do hero de /app/perfil e do avatar da topbar
                         (`App\Support\AvatarUsuario` é a fonte única). --}}
                    <x-avatar-usuario :user="$__actor" tamanho="sm" class="sidebar__user-avatar" />
                    @php
                        $__saldoBrl = round(($__u?->credits ?? 0), 2);
                        $__planoAtual = $__u ? app(\App\Services\Entitlements\EntitlementService::class)->planFor($__u) : null;
                        $__planoNome = $__u ? \App\Support\Planos\NomePlano::de($__u, $__planoAtual) : 'Gratuito';
                    @endphp
                    <span class="sidebar__user-copy min-w-0 flex-1">
                        <span class="sidebar__user-name">{{ $__actor?->name ?? 'Usuário' }}</span>
                        {{-- Plano + saldo no lugar do rótulo estático "Conta" — não ocupa espaço extra --}}
                        <span class="sidebar__user-role" title="Plano atual e saldo disponível">
                            <span>{{ $__planoNome }}</span>
                            <span aria-hidden="true">·</span>
                            <span data-sidebar-saldo class="sidebar__user-saldo">@brl($__saldoBrl)</span>
                        </span>
                    </span>
                    {{-- Sem `transition-transform duration-200` aqui: utility de transição mora em `@layer utilities` e apaga a `transition` que o rail declara em `components` (camada vence especificidade), e a seta voltava a aparecer no INSTANTE do hover, dentro do rail de 64px. A rotação e o giro de 200ms passaram para `.sidebar__user-trigger .sidebar__group-arrow` no app.css. --}}
                    <svg width="14" height="14" class="sidebar__group-arrow" aria-hidden="true" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <circle cx="5" cy="12" r="1" fill="currentColor"></circle><circle cx="12" cy="12" r="1" fill="currentColor"></circle><circle cx="19" cy="12" r="1" fill="currentColor"></circle>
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
                    @if($__gereConta)
                    <x-sidebar.item :conta="true" data-sidebar-user-link class="sidebar__user-menu-item" href="/app/minha-empresa">
            <x-slot:icon>
                <svg width="20" height="20" class="sidebar__item-icon" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 21V5a2 2 0 00-2-2H7a2 2 0 00-2 2v16m14 0h2m-2 0h-5m-9 0H3m2 0h5M9 7h1m-1 4h1m4-4h1m-1 4h1m-5 10v-5a1 1 0 011-1h2a1 1 0 011 1v5m-4 0h4"></path>
                </svg>
            </x-slot:icon>
            Minha empresa
        </x-sidebar.item>
                    @endif
                    <x-sidebar.item :conta="true" data-sidebar-user-link class="sidebar__user-menu-item" href="/app/status" :badge="(\App\Models\IntegracaoStatus::problemasCount() ?: null)" badge-label="Integrações com problema">
            <x-slot:icon>
                <svg width="20" height="20" class="sidebar__item-icon" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 12h14M5 12a2 2 0 01-2-2V6a2 2 0 012-2h14a2 2 0 012 2v4a2 2 0 01-2 2M5 12a2 2 0 00-2 2v4a2 2 0 002 2h14a2 2 0 002-2v-4a2 2 0 00-2-2m-2-4h.01M17 16h.01"></path>
                </svg>
            </x-slot:icon>
            Status
        </x-sidebar.item>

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

                    @if($__visaoUser?->podeAcessarMarketing())
                        <div class="sidebar__user-menu-divider"></div>
                        <a href="{{ $__visaoUser->is_admin ? '/app/admin' : '/app/marketing' }}" data-link data-sidebar-user-link
                           data-active-paths="/app/admin,/app/marketing,/app/whatsapp" class="sidebar__user-menu-item">
                            <svg class="sidebar__user-menu-item-icon" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 12l2-2m0 0l7-7 7 7M5 10v10a1 1 0 001 1h3m10-11l2 2m-2-2v10a1 1 0 01-1 1h-3m-6 0a1 1 0 001-1v-4a1 1 0 011-1h2a1 1 0 011 1v4a1 1 0 001 1m-6 0h6"></path>
                            </svg>
                            <span class="sidebar__item-label">{{ $__visaoUser->is_admin ? 'Admin' : 'Console' }}</span>
                        </a>
                    @endif
                    <div class="sidebar__user-menu-divider"></div>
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
            </details>


        </div>
    </x-slot:footer>
</x-sidebar.layout>
