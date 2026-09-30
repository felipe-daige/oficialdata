{{-- Dashboard — shell das TRÊS visões.

     Até 2026-08-12 esta view era o cockpit fiscal inteiro, e quem entrava como advogado ou como
     imobiliária caía num painel de volume de EFD que não respondia nenhuma pergunta sua. A visão
     já existia (User::VISOES, gravada em `dashboard_prefs['visao']`) mas só colapsava seções da
     sidebar; agora ela decide também QUAL PAINEL o dashboard monta.

     O que fica aqui é o que não pertence a persona nenhuma: título, seletor de visão e trial. Cada
     painel é um partial próprio, montado por um serviço próprio (o controller chama só o da visão
     ativa — o cockpit fiscal é caro demais para rodar para quem não vai vê-lo).

     O seletor é o MESMO componente da faixa da sidebar, com o mesmo POST /app/visao. Dois
     controles para o mesmo estado divergem na primeira mudança; um componente em dois lugares,
     não. docs/plataforma/sidebar.md --}}
@php
    $subtitulo = [
        'contador' => 'Painel operacional da carteira fiscal',
        'advogado' => 'Painel processual — prazos, movimentações e vigilância',
        'imobiliaria' => 'Painel de negócio — matrículas, bens e regularidade das partes',
    ][$visao] ?? 'Painel operacional';
@endphp

<div id="dashboard-shell" class="min-h-screen bg-gray-100">
    {{-- Largura TOTAL do shell: com a sidebar retrátil, o espaço que ela devolve ao recolher
         tem que virar conteúdo, não margem morta. O respiro fica no padding. --}}
    <div class="w-full px-4 sm:px-6 lg:px-8 py-4 sm:py-8">
        <div class="mb-4 sm:mb-6 flex flex-col gap-3 lg:flex-row lg:items-start lg:justify-between">
            <div class="min-w-0">
                <h1 class="text-xl sm:text-2xl font-bold text-gray-900">Dashboard</h1>
                <p class="text-sm text-gray-500 mt-1">{{ $subtitulo }}</p>
            </div>
            {{-- O alternador de tema morava aqui do lado, brigando por espaço com os TRÊS chips
                 no celular (390px) — já apertados sozinhos. Mudou pra topbar (ver
                 autenticado/partials/topbar-acoes.blade.php), que existe em toda tela. --}}
            <div class="min-w-0 lg:shrink-0">
                <p class="text-sm font-semibold text-gray-600 mb-1">Visão</p>
                <x-visao-chips :atual="$visao" variante="header" recarrega />
            </div>
        </div>

        @if($bonusConvite ?? false)
            @include('autenticado.dashboard.partials.bonus-convite')
        @endif

        @if(($trialResumo['is_active'] ?? false) || ($trialResumo['is_expired'] ?? false))
            @include('autenticado.dashboard.partials.trial')
        @endif

        @switch($visao)
            @case('advogado')
                @include('autenticado.dashboard.partials.painel-advogado')
                @break
            @case('imobiliaria')
                @include('autenticado.dashboard.partials.painel-imobiliaria')
                @break
            @default
                @include('autenticado.dashboard.partials.painel-contador')
        @endswitch

        @if($isUsuarioNovo)
            @include('autenticado.dashboard.partials.primeiros-passos')
        @endif
    </div>
</div>

{{-- dashboard.js no SHELL e não no painel do contador: o spa.js procura `window.initDashboard` em
     toda visita a /app/dashboard (mapa `funcoesEspecificas`), e nas visões sem cockpit a função
     ficaria indefinida — 15 tentativas de 200ms e um console.warn por navegação. Carregado aqui,
     ele existe sempre e sai pelo `if (!root) return` quando não há cockpit na tela.

     Versionado por mtime: sem ?v= o browser servia cópia velha em cache (max-age=3600) e o gráfico
     ficava em branco depois de uma edição. --}}
<script src="/js/dashboard.js?v={{ filemtime(public_path('js/dashboard.js')) }}"></script>
