<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="UTF-8">
    <link rel="stylesheet" href="{{ asset('css/aviso-cadastro.css') }}?v={{ filemtime(public_path('css/aviso-cadastro.css')) }}">
    <script src="{{ asset('js/mascaras-formulario.js') }}?v={{ filemtime(public_path('js/mascaras-formulario.js')) }}" defer></script>
    {{-- Campo "Motivo da consulta" (finalidade LGPD): contador do mínimo (26/11/2026) e atalhos (15/12/2026) em todo
         campo de motivo, delegado como as máscaras. A meta leva o mínimo do servidor para o campo que não declara o seu. --}}
    <meta name="finalidade-min" content="{{ (int) config('advocacia.sensivel.finalidade_min', 10) }}">
    @include('partials.motivo-atalhos')
    <link rel="stylesheet" href="{{ asset('css/finalidade-contador.css') }}?v={{ filemtime(public_path('css/finalidade-contador.css')) }}">
    <script src="{{ asset('js/finalidade-contador.js') }}?v={{ filemtime(public_path('js/finalidade-contador.js')) }}" defer></script>
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    @include('partials.theme-head')
    @include('partials.tracking-base')
    <title>{{ \App\Support\Marca::nome() }} | Plataforma operacional</title>
    <meta name="description" content="Consultas, investigação, processos, cálculos, relatórios e organização do escritório.">
    <meta name="robots" content="noindex,nofollow">
    
    <!-- Favicon -->
    <link rel="icon" type="image/png" href="{{ asset('binary_files/logo/oficialdata-icon-256.png') }}">

    <!-- Open Graph (WhatsApp, Facebook) -->
    <meta property="og:type" content="website">
    <meta property="og:title" content="{{ \App\Support\Marca::nome() }} | Plataforma operacional">
    <meta property="og:description" content="Consultas, investigação, processos, cálculos, relatórios e organização do escritório.">
    <meta property="og:image" content="{{ asset('images/og/oficialdata-plataforma-20261018-hq.png') }}">
    <meta property="og:image:width" content="2400">
    <meta property="og:image:height" content="1260">

    <!-- Twitter Card (X) -->
    <meta name="twitter:card" content="summary_large_image">
    <meta name="twitter:title" content="{{ \App\Support\Marca::nome() }} | Plataforma operacional">
    <meta name="twitter:description" content="Consultas, investigação, processos, cálculos, relatórios e organização do escritório.">
    <meta name="twitter:image" content="{{ asset('images/og/oficialdata-plataforma-20261018-hq.png') }}">

    {{-- Estado da sidebar ANTES da primeira pintura: sem isso a página nasce com 256px de menu
         e encolhe para 64px quando o CSS assume — um pulo do conteúdo inteiro a cada navegação
         com full load. Sem JS nenhuma classe entra e a sidebar fica expandida, como sempre foi.
         Lia uma chave legada de preferência até 2026-08-16, quando o botão de fixar saiu: sem
         interruptor a preferência não tem como ser desfeita, e quem tivesse 'fixa' gravado
         ficaria preso na sidebar fixa para sempre. Rail passa a ser o único modo do desktop. --}}
    <script>
        (function () {
            document.documentElement.classList.add('sidebar-rail');
        })();
    </script>

    {{-- Portão do sistema de movimento. Inline e antes do CSS: os estados de repouso
         (`[data-motion-reveal]` nasce em `opacity: 0`) só valem sob `html.motion-js`, e
         escrever a classe depois faria o conteúdo aparecer e sumir. Sem JS nada fica invisível. --}}
    <script>document.documentElement.classList.add('motion-js');</script>

    @vite(['resources/css/app.css', 'resources/js/spa.js'])
    <link rel="stylesheet" href="{{ asset('css/consulta-cota.css') }}?v={{ filemtime(public_path('css/consulta-cota.css')) }}">
    @include('partials.layout-canonico')
    {{-- Swiper saiu daqui em 2026-10-27: o bundle do jsdelivr (~170 KB + CSS) era síncrono no head
         de TODA rota autenticada para um único `new Swiper` (`consulta-lote.js`, modal de planos)
         cujo markup `#swiper-planos-lote` não existe em view nenhuma — código morto pagando banda
         e uma conexão externa em cada tela. Carrossel novo carrega a biblioteca sob demanda, como
         o ApexCharts faz em `carregarBiblioteca()` (`public/js/layout.js`).
         Medições: docs/plataforma/carregamento.md --}}
    <script src="{{ asset('js/layout.js') }}?v={{ filemtime(public_path('js/layout.js')) }}"></script>
    <script src="{{ asset('js/toast.js') }}?v={{ filemtime(public_path('js/toast.js')) }}"></script>
    {{-- Spinner + dim padrão das telas que recarregam via AJAX (componente status-carregando).
         Mora aqui porque no SPA o script inline da view roda antes de um <script src> da própria
         view carregar — a mesma razão do `progresso-card.js` logo abaixo. --}}
    <script src="{{ asset('js/status-carregando.js') }}?v={{ filemtime(public_path('js/status-carregando.js')) }}"></script>
    {{-- Rede Oficial canônica de Processos: dependência síncrona também para entradas via SPA. --}}
    <link rel="stylesheet" href="{{ asset('css/rede-oficial.css') }}?v={{ filemtime(public_path('css/rede-oficial.css')) }}">
    <link rel="stylesheet" href="{{ asset('css/processos-acompanhamento.css') }}?v={{ filemtime(public_path('css/processos-acompanhamento.css')) }}">
    <script src="{{ asset('js/processos-acompanhamento.js') }}?v={{ filemtime(public_path('js/processos-acompanhamento.js')) }}"></script>
    {{-- Cartão de espera único (`<x-progresso-card>`): o comportamento dos 10 destinos assíncronos.
         No LAYOUT pelo mesmo motivo do `status-carregando.js` acima — é dependência de script de
         view, e a navegação SPA anexa `<script src>` como tag async.
         Spec: docs/plataforma/design-system/progresso-card.md --}}
    <script src="{{ asset('js/progresso-card.js') }}?v={{ filemtime(public_path('js/progresso-card.js')) }}"></script>
    {{-- Botão "Monitorar" dos processos listados nos cards de consulta. No LAYOUT porque o card
         chega também por HTML via AJAX (perfil, clearance, nota EFD), onde script de view não roda.
         Spec: docs/produtos/monitoramento-processos/monitorar-a-partir-do-card.md --}}
    <script src="{{ asset('js/monitorar-do-card.js') }}?v={{ filemtime(public_path('js/monitorar-do-card.js')) }}"></script>
    @if(\App\Support\Monitoramento\RenovacaoCertidao::liberada())
        {{-- Renovação automática de certidão: modal e liga/desliga, global pelo mesmo motivo do
             monitorar-do-card.js. docs/produtos/consulta-cnpj/monitoramento-continuo/renovacao-certidoes.md --}}
        <script src="{{ asset('js/renovacao-certidao.js') }}?v={{ filemtime(public_path('js/renovacao-certidao.js')) }}"></script>
    @endif
    {{-- Leitura da matrícula por IA: botão e polling do card. No LAYOUT pelo mesmo motivo do
         `monitorar-do-card.js` — o card chega por HTML via AJAX. docs/produtos/leitura-matricula.md --}}
    @if (\App\Support\ConviteFicha::habilitado())
        <link rel="stylesheet" href="{{ asset('css/convite-ficha.css') }}?v={{ filemtime(public_path('css/convite-ficha.css')) }}">
        <script src="{{ asset('js/convite-ficha.js') }}?v={{ filemtime(public_path('js/convite-ficha.js')) }}" data-conta="{{ auth()->id() }}" defer></script>
    @endif
    <script src="{{ asset('js/leitura-matricula.js') }}?v={{ filemtime(public_path('js/leitura-matricula.js')) }}"></script>
    {{-- Registro único dos parâmetros que uma fonte pode exigir (rótulo, tipo, máscara, janela
         das datas). Consumido pela etapa 2 de `/app/consultas` e pela fase 2 do drawer do canvas
         de investigação — por isso mora no layout, antes dos dois scripts de view. --}}
    <script src="{{ asset('js/campos-consulta.js') }}?v={{ filemtime(public_path('js/campos-consulta.js')) }}"></script>
    {{-- Catálogo de consultas (filtro, paginação, chips, "selecionar todas"). Mora AQUI e não na
         view porque `consulta-fontes.js` depende dele: no SPA o `executarScripts` anexa
         `<script src>` como tag async, e a ordem entre dois scripts de view não é determinística.
         Serviu a duas telas até a F2 de 2026-08-17 fundir a vitrine do monitoramento na etapa 3
         de `/app/consultas`. --}}
    <script src="{{ asset('js/catalogo-fontes.js') }}?v={{ filemtime(public_path('js/catalogo-fontes.js')) }}"></script>
    {{-- Contadores e estimativa do pedido usados em Consultas, Investigação, Relatórios e Clara. --}}
    <script src="{{ asset('js/consulta-cota.js') }}?v={{ filemtime(public_path('js/consulta-cota.js')) }}"></script>
    {{-- Trilha de etapas do partial `_trilha-etapas` — mesma razão do catálogo acima: é
         dependência do script de view que dirige a trilha. --}}
    <script src="{{ asset('js/trilha-etapas.js') }}?v={{ filemtime(public_path('js/trilha-etapas.js')) }}"></script>
    {{-- Zona/domínio do imóvel declarados pelo usuário (parcial `bens._classificacao`). Mora no
         layout porque serve DUAS telas e uma delas injeta o parcial por JS: o drawer do nó no
         canvas de investigação. Handler preso ao load da view não alcançaria o drawer, e o botão
         ficaria mudo — a falha pior, porque o usuário acha que gravou. --}}
    <script src="{{ asset('js/bem-classificacao.js') }}?v={{ filemtime(public_path('js/bem-classificacao.js')) }}"></script>
    <script src="{{ asset('js/bem-associacao.js') }}?v={{ filemtime(public_path('js/bem-associacao.js')) }}"></script>
    {{-- Arquivo enviando, sendo lido ou baixando (15/12/2026): a folha animada e o campo de arquivo, os mesmos da Ficha.
         Moram no layout porque o SPA troca só o #app: as telas que montam o formulário no JavaScript (e-Protocolo,
         certidões do imóvel) e a janela de download (resources/js/downloads.js) usam os modelos do fim do <body>. --}}
    <link rel="stylesheet" href="{{ asset('css/arquivo-andamento.css') }}?v={{ filemtime(public_path('css/arquivo-andamento.css')) }}">
    <script src="{{ asset('js/campo-arquivo.js') }}?v={{ filemtime(public_path('js/campo-arquivo.js')) }}" defer></script>
    {{-- Leaflet saiu daqui em 2026-10-27: CSS + JS (~160 KB) síncronos no head de toda rota
         autenticada, sem UM consumidor no código (`L.map`, `L.tileLayer`, `L.marker`, `window.L`
         não aparecem em app/, resources/ nem public/). Mapa novo carrega por
         `carregarBiblioteca()`, no bloco que o desenha — nunca no layout.
         Medições: docs/plataforma/carregamento.md --}}
</head>
<body class="{{ $themeClass ?? 'bg-surface text-slate-900 font-sans antialiased' }} {{ request()->is('app/admin*', 'app/marketing*', 'app/whatsapp*') ? 'admin-console-shell' : '' }}">
    {{-- Progresso de navegação. Cobre o clique que resolve antes do esqueleto aparecer. --}}
    <div id="motion-progresso" class="motion-progresso" aria-hidden="true"></div>
    @include('autenticado.layouts.partials.impersonacao-banner')
    <div class="min-h-screen flex">
        @include('autenticado.partials.sidebar')

        <div class="layout-shell flex-1 min-w-0 flex flex-col">
            {{-- Dentro da coluna de conteúdo: fora dela a sidebar fixa cobre o começo do aviso. --}}
            @include('autenticado.layouts.partials.confirmar-whatsapp')
            @include('autenticado.partials.topbar-mobile')

            @include('autenticado.partials.topbar')

            <!-- Toast Container -->
            <div id="toast-container" class="fixed top-4 right-4 z-50 space-y-2"></div>

            <!-- Main Content Area -->
            <main id="app" class="auth-ui flex-1">
                @if(isset($initialView))
                    @includeWhen(session()->has('aviso_fiscal'), 'autenticado.partials.aviso-fiscal')
                    @include($initialView)
                @endif
            </main>

        </div>
    </div>

    {{-- ═══ Tour guiado — a caixa do "em desenvolvimento" (2026-09-02) ═══
         Mora no layout, e não em `topbar-acoes`, por dois motivos: a `.topbar` é `sticky z-30` e
         prenderia o `fixed` do modal no próprio contexto de empilhamento (ele abriria ATRÁS da
         sidebar mobile, que é `z-50`); e o partial das ações entra DUAS vezes na página (faixa
         mobile + topbar do desktop), então o id sairia duplicado. O clique no botão da topbar
         chega aqui pela delegação em `public/js/topbar.js`.

         Não é só um aviso: quem clica no tour está pedindo para ser ensinado, então a caixa já
         entrega o caminho até o suporte — WhatsApp direto, com o texto pronto. --}}
    <x-modal-painel id="modal-tour-breve" titulo="Tour guiado"
                    subtitulo="Função em desenvolvimento" largura="30rem" :z="60">
        <p class="text-sm text-gray-700 leading-relaxed">
            O tour guiado da plataforma ainda está em desenvolvimento. Se precisar de
            <strong>treinamento</strong> ou quiser <strong>tirar dúvidas</strong>, fale com o
            suporte, a gente acompanha você na tela que precisar.
        </p>
        <p class="text-sm text-gray-500 leading-relaxed mt-3">
            Enquanto isso, <kbd class="px-2 py-0.5 rounded border border-gray-300 bg-gray-50 font-sans text-sm text-gray-700">Ctrl</kbd>
            + <kbd class="px-2 py-0.5 rounded border border-gray-300 bg-gray-50 font-sans text-sm text-gray-700">K</kbd>
            abre qualquer tela pelo nome.
        </p>

        <x-slot:rodape>
            {{-- Celular: os dois botões empilham com a ação principal EM CIMA (`flex-col-reverse`),
                 que é onde o polegar chega primeiro na folha encostada na base. --}}
            <div class="flex flex-col-reverse sm:flex-row sm:justify-end gap-2">
                {{-- Chamado por escrito: mesmo formulário de /app/suporte, já com o contexto
                     preenchido para o atendimento não precisar perguntar de onde veio. --}}
                <a href="/app/suporte?contexto={{ rawurlencode('Tour guiado') }}" data-link data-no-active
                   onclick="modalPainel('modal-tour-breve', false)"
                   class="inline-flex items-center justify-center rounded border border-gray-300 bg-white text-gray-600 hover:bg-gray-50 text-sm font-medium px-4"
                   style="min-height: 2.75rem">
                    Abrir chamado
                </a>
                {{-- Alvo principal: o WhatsApp da EMPRESA, com a mensagem pronta. Treinamento não
                     é defeito da plataforma, então não é o canal de suporte técnico
                     (`config('support.whatsapp_url')`) — é o comercial. --}}
                <a href="{{ config('support.comercial_whatsapp_url') }}?text={{ rawurlencode('Olá! Cliquei no tour guiado da plataforma e queria treinamento / tirar dúvidas.') }}"
                   target="_blank" rel="noopener"
                   onclick="modalPainel('modal-tour-breve', false)"
                   class="inline-flex items-center justify-center rounded text-white text-sm font-semibold px-4 transition-opacity hover:opacity-90"
                   style="background-color: var(--ui-action); min-height: 2.75rem">
                    {{ config('support.comercial_label') }}
                </a>
            </div>
        </x-slot:rodape>
    </x-modal-painel>

    <script>
        window.systemSupportConfig = @json([
            'whatsappUrl' => config('support.whatsapp_url'),
            'contactLabel' => config('support.contact_label'),
        ]);
    </script>
    <script>window.paletteRegistry = @json(\App\Support\PaletteRegistry::build(auth()->user()));</script>
    {{-- Rótulo de cada destino para a trilha da topbar recalcular depois da navegação SPA (o
         swap troca só o `#app`; a faixa sobrevive). Mesmo catálogo do Ctrl+K acima. --}}
    <script>
        window.topbarRegistro = @json(\App\Support\Breadcrumb::registro());
        window.topbarHome = @json(isset($accountContext) ? $accountContext->rotaInicial() : '/app/dashboard');
        @if(auth()->user()?->is_admin)
            {{-- Telas do console para a trilha do SPA nomear a tela do admin sem uma segunda
                 cópia da árvore no JS. Fonte: App\Support\AdminNav. --}}
            window.topbarConsole = @json(\App\Support\AdminNav::telasParaTrilha());
        @endif
    </script>
    <x-modal-painel id="modal-colaboracao" titulo="Criar tarefa" largura="46rem" fechar="fecharColaboracao()" fundo="confirma" :z="80">
        <div id="colaboracao-modal-corpo" aria-live="polite"></div>
        <x-slot:rodape>
            <div class="colab colab-modal-footer colab-actions">
                <button type="button" class="colab-btn" onclick="fecharColaboracao()">Cancelar</button>
                <button type="button" class="colab-btn colab-btn-primary" id="colaboracao-modal-salvar">Criar tarefa</button>
            </div>
        </x-slot:rodape>
    </x-modal-painel>
    <link rel="stylesheet" href="{{ asset('css/colaboracao.css') }}?v={{ filemtime(public_path('css/colaboracao.css')) }}">
    <script src="{{ asset('js/mensagens-equipe.js') }}?v={{ filemtime(public_path('js/mensagens-equipe.js')) }}"></script>
    <script src="{{ asset('js/colaboracao.js') }}?v={{ filemtime(public_path('js/colaboracao.js')) }}"></script>
    <script src="{{ asset('js/topbar.js') }}?v={{ filemtime(public_path('js/topbar.js')) }}"></script>
    <script src="{{ asset('js/analista-eventos.js') }}?v={{ filemtime(public_path('js/analista-eventos.js')) }}" defer></script>
    {{-- Tour guiado: no LAYOUT porque o tour atravessa telas pela navegação SPA (Alvos → Fontes)
         e o script de view morreria na troca. Os já vistos são do ATOR (App\Support\ToursGuiados).
         docs/plataforma/tour-guiado.md --}}
    <link rel="stylesheet" href="{{ asset('css/tour-guiado.css') }}?v={{ filemtime(public_path('css/tour-guiado.css')) }}">
    <script>window.toursVistos = @json(\App\Support\ToursGuiados::vistosPor(\App\Support\ToursGuiados::ator()));</script>
    <script src="{{ asset('js/tour-guiado.js') }}?v={{ filemtime(public_path('js/tour-guiado.js')) }}"></script>
    <script src="{{ asset('js/command-palette.js') }}?v={{ filemtime(public_path('js/command-palette.js')) }}"></script>
    <link rel="stylesheet" href="{{ asset('css/admin-console.css') }}?v={{ filemtime(public_path('css/admin-console.css')) }}">
    <script>window.adminBuscaUrl = @json(($actorUser ?? auth()->user())?->is_admin ? '/app/admin/busca' : null);</script>
    <script src="{{ asset('js/admin-console.js') }}?v={{ filemtime(public_path('js/admin-console.js')) }}"></script>
    <script src="{{ asset('js/error-inline.js') }}?v={{ filemtime(public_path('js/error-inline.js')) }}"></script>
    <script src="{{ asset('js/mobile-filters.js') }}?v={{ is_file(public_path('js/mobile-filters.js')) ? filemtime(public_path('js/mobile-filters.js')) : 1 }}"></script>
    <link rel="stylesheet" href="{{ asset('css/filtros-auto.css') }}?v={{ filemtime(public_path('css/filtros-auto.css')) }}">
    <script src="{{ asset('js/filtros-auto.js') }}?v={{ filemtime(public_path('js/filtros-auto.js')) }}"></script>
    {{-- "↓ Role para ver mais" de todo modal com `data-mp-corpo` (Blade ou montado em JS). --}}
    <x-modal-rolagem />
    {{-- Modelos lidos pelo JavaScript (fora do #app, que o SPA troca). --}}
    <template data-arquivo-andamento-modelo><x-arquivo-andamento modo="baixar" :tamanho="44" /></template>
    <template data-campo-arquivo-modelo><x-campo-arquivo /></template>
    @include('partials.tracking-events')
</body>
</html>
