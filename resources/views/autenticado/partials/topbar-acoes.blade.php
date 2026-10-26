{{-- Bloco de ações da topbar: saldo, tour, novidades, alertas e atalho do perfil.

     Vive num partial próprio porque aparece em DOIS lugares — a topbar do desktop e a faixa
     mobile do `layouts/app` (onde a trilha não cabe). Duplicar o markup era garantir que o
     mobile ficasse sem a novidade seguinte. `$compacto` some com o texto, nunca com o botão:
     sumir com o sino no celular é esconder o alerta de quem só usa celular. --}}
@php
    $__compacto = $compacto ?? false;
    $__espacoApi = $espacoApi ?? false;
@endphp

@once
    {{-- 🔴 Painel do foguete no celular (2026-09-30). No desktop ele é `absolute right-0` do botão,
         que fica na ponta da barra. Na faixa mobile o foguete tem sino, tema e avatar à direita, e
         o painel de 320px alinhado ao botão começava em x = -98px no 390px: metade do texto saía
         da tela. Aqui ele se solta do botão e ocupa a largura da tela com 12px de margem, logo
         abaixo da faixa (44px de botão + 2×12px de padding + 1px de borda = 69px). Mora no partial
         (e não no app.css) para não depender de `npm run build`. --}}
    <style>
        .topbar__acoes--compacto .topbar__painel {
            position: fixed; top: 4.5rem; left: .75rem; right: .75rem;
            width: auto; max-width: none; margin-top: 0;
        }
        .topbar__acoes--compacto .topbar__painel-corpo {
            max-height: calc(100vh - 9rem); max-height: calc(100dvh - 9rem);
        }
        .topbar__contexto { display: grid; gap: 4px; flex: 1; min-width: 0; padding: 8px 0; }
        .topbar__icone.topbar__whatsapp { width: auto; min-width: 44px; min-height: 44px; gap: 8px; padding: 0 12px; text-decoration: none; font-size: 14px; font-weight: 600; }
        .topbar__acoes--compacto .topbar__icone.topbar__whatsapp { width: 44px; padding: 0; }
        .topbar__acoes--compacto .topbar__whatsapp span { display: none; }
        .topbar__plano-resumo { display: flex; flex-wrap: wrap; align-items: baseline; gap: 4px 12px; font-size: 14px; color: var(--ui-text-soft); }
        .topbar__plano-nome { color: var(--ui-text); font-weight: 600; }
        .topbar__plano-cotas { display: flex; flex-wrap: wrap; gap: 4px 12px; }
        .topbar__plano-cota-curta { display: none; }
        @media (max-width: 380px) { .topbar__plano-cota-completa { display: none; } .topbar__plano-cota-curta { display: inline; } }
        .topbar__plano-cota strong { color: var(--ui-action); font-variant-numeric: tabular-nums; }
        /* Faixa móvel em UMA linha (2026-10-26): as ações dividem a linha com o menu. Em 320 px
           elas não cabem e quebram para a segunda linha (`flex-wrap`). O tour "em breve" sai do
           celular (`.topbar__icone--em-breve` some no app.css); no desktop continua. */
        .topbar__acoes--compacto { flex: 1 1 auto; width: auto; min-width: 0; justify-content: space-between; gap: 4px; }
        .mobile-auth-topbar__inner { flex-wrap: wrap; }
        .mobile-auth-topbar__inner .mobile-auth-topbar__brand { flex: 0 0 44px; }
        .mobile-auth-topbar__inner .mobile-auth-topbar__brand-text { display: none; }
        @media (max-width: 479px) { .mobile-auth-topbar__inner .mobile-auth-topbar__brand { display: none; } }
        @media (min-width: 480px) { .topbar__acoes--compacto { justify-content: flex-end; gap: 8px; } }
        @media (max-width: 767px) {
            .admin-console-shell .mobile-auth-topbar__inner:has([data-admin-whatsapp]) { flex-wrap: wrap; }
            .admin-console-shell .mobile-auth-topbar__inner > .topbar__acoes:has([data-admin-whatsapp]) { flex-basis: 100%; width: 100%; justify-content: space-between; }
            .topbar__plano-cotas { gap: 2px 8px; }
            .topbar__acoes--compacto .topbar__painel { top: 4.75rem; max-height: calc(100dvh - var(--topbar-painel-top, 4.75rem) - 12px); overflow-y: auto; }
        }
    </style>
@endonce

<div class="topbar__acoes {{ $__compacto ? 'topbar__acoes--compacto' : '' }}" data-topbar-acoes>
    @if(! $__espacoApi && ($actorUser ?? auth()->user())?->is_admin && ($actorUser ?? auth()->user())->podeAcessarWhatsapp())
        <a href="{{ route('app.whatsapp.index') }}" data-link data-no-active class="topbar__icone topbar__whatsapp" data-admin-whatsapp
           title="Abrir WhatsApp" aria-label="Abrir WhatsApp">
            <svg fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M21 11.5a8.4 8.4 0 0 1-.9 3.8A8.5 8.5 0 0 1 12.5 20a8.4 8.4 0 0 1-3.8-.9L3 21l1.9-5.7A8.4 8.4 0 0 1 4 11.5 8.5 8.5 0 0 1 8.7 3.9a8.4 8.4 0 0 1 3.8-.9H13a8.5 8.5 0 0 1 8 8v.5Z"/>
            </svg>
            <span>WhatsApp</span>
        </a>
    @endif
    {{-- Saldo: leitura para todo mundo (é da conta, compartilhado), recarga só para o dono —
         mesma regra do EnforceAccountAccess, que barra /app/saldo para colaborador. --}}
    <div class="topbar__saldo" title="Plano {{ $topbarPlano ?? 'Gratuito' }} · saldo disponível">
        <svg class="topbar__saldo-icone" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M4 7.5A2.5 2.5 0 016.5 5H18a2 2 0 012 2v11a2 2 0 01-2 2H6a2 2 0 01-2-2V7.5zm0 0A2.5 2.5 0 006.5 10H20m-4 3h4v4h-4a2 2 0 010-4z"></path>
        </svg>
        <span class="topbar__saldo-rotulo">Saldo</span>
        <span class="topbar__saldo-valor" data-topbar-saldo>@brl($topbarSaldo ?? 0)</span>

        @if($topbarEhDono ?? true)
            {{-- `data-no-active` em todo link daqui: o `setActiveLink` do layout.js pinta
                 qualquer `[data-link]` genérico de `text-gray-600` (e de `text-blue-500` quando
                 casa a rota). Sem o atributo, o rótulo branco do botão azul nascia cinza —
                 ilegível sobre #1e4679, medido no headless antes de entregar. --}}
            <a href="{{ $__espacoApi ? \App\Support\Api\PortalApi::url('/saldo') : '/app/saldo' }}" data-link data-no-active class="topbar__recarregar" title="Adicionar saldo">
                <svg class="topbar__recarregar-icone" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.2" d="M12 5v14M5 12h14"></path>
                </svg>
                <span class="topbar__recarregar-rotulo">Recarregar</span>
            </a>
            @if(! $__espacoApi && ($topbarBonus ?? false))
                {{-- Convite do bônus de qualificação: só dono elegível e com saldo zerado. --}}
                <a href="/app/ganhe-saldo" data-link data-no-active data-topbar-bonus class="topbar__bonus" title="Responda o formulário para solicitar o trial">
                    Solicitar trial
                </a>
            @endif
        @endif
    </div>

    @if($__espacoApi)
        @include('api_portal.partials.topbar-links')
    @else
    {{-- Tour guiado: o botão nasce antes do tour de propósito, para o lugar dele na barra já
         estar definido quando a trilha guiada existir. Enquanto isso ele se anuncia como EM BREVE
         (2026-08-18) — apagado, com o selo no canto e `aria-disabled` — em vez de parecer uma
         ação pronta que só decepciona depois do clique. Continua clicável de propósito: quem
         clica recebe `#modal-tour-breve` (em `layouts/app`), que diz que a função está em
         desenvolvimento e leva ao suporte. --}}
    <button type="button" class="topbar__icone topbar__icone--em-breve" data-topbar-tour
            aria-disabled="true" aria-haspopup="dialog"
            title="Tour guiado da plataforma — em desenvolvimento" aria-label="Tour guiado da plataforma — em desenvolvimento">
        <span class="topbar__selo-em-breve" aria-hidden="true">breve</span>
        <svg fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M8.228 9c.549-1.165 2.03-2 3.772-2 2.21 0 4 1.343 4 3 0 1.4-1.278 2.575-3.006 2.907-.542.104-.994.54-.994 1.093m0 3h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"></path>
        </svg>
    </button>

    {{-- Novidades. O painel é preenchido por fetch ao abrir (`/app/novidades`): a topbar
         sobrevive à navegação SPA, então markup renderizado no full load envelheceria na tela. --}}
    <div class="topbar__pop" data-topbar-novidades>
        <button type="button" class="topbar__icone" data-topbar-novidades-btn
                aria-expanded="false" aria-haspopup="dialog"
                title="Novidades do produto" aria-label="Novidades do produto">
            <svg fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.6" d="M15.59 14.37a6 6 0 01-5.84 7.38v-4.8m5.84-2.58a14.98 14.98 0 006.16-12.12A14.98 14.98 0 009.63 8.41m5.96 5.96a14.93 14.93 0 01-5.84 2.58m-.12-8.54a6 6 0 00-7.38 5.84h4.8m2.58-5.84a14.93 14.93 0 00-2.58 5.84m2.7 2.7c-.1.02-.21.04-.31.06a15.09 15.09 0 01-2.45-2.45c.02-.1.04-.2.06-.31m-2.24 2.39a4.49 4.49 0 00-1.76 4.31 4.49 4.49 0 004.31-1.76M16.5 9a1.5 1.5 0 11-3 0 1.5 1.5 0 013 0z"></path>
            </svg>
            <span class="topbar__badge" data-topbar-novidades-badge style="background-color: #1e4679;"
                  @if(($topbarNovidades ?? 0) < 1) hidden @endif>{{ ($topbarNovidades ?? 0) > 99 ? '99+' : ($topbarNovidades ?? 0) }}</span>
        </button>

        <div class="topbar__painel" data-topbar-novidades-painel role="dialog" aria-label="Novidades do produto" hidden>
            <div class="topbar__painel-topo">
                <span class="topbar__painel-titulo">Novidades</span>
                <span class="topbar__painel-hint">O que mudou por aqui</span>
            </div>
            <div class="topbar__painel-corpo" data-topbar-novidades-lista>
                <p class="topbar__painel-vazio">Carregando…</p>
            </div>
        </div>
    </div>

    @if($topbarVerColaboracao ?? false)
        <a href="/app/tarefas?aba=avisos" data-link data-no-active class="topbar__icone" data-colaboracao-avisos title="Avisos da equipe" aria-label="Avisos da equipe">
            <svg class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" aria-hidden="true"><path d="M4 4h16v12H9l-5 4V4Z" stroke-width="1.8" stroke-linejoin="round"/><path d="M8 8h8M8 12h5" stroke-width="1.8" stroke-linecap="round"/></svg>
            <span class="topbar__badge" data-colaboracao-badge style="background-color:#1e4679" @if(($topbarColaboracao ?? 0) === 0) hidden @endif>{{ ($topbarColaboracao ?? 0) > 99 ? '99+' : ($topbarColaboracao ?? 0) }}</span>
        </a>
    @endif
    @if($topbarVerAlertas ?? true)
        <a href="/app/alertas" data-link data-no-active class="topbar__icone" data-topbar-alertas
           title="{{ ($topbarAlertas ?? 0) > 0 ? $topbarAlertas.' alerta(s) ativo(s)' : 'Alertas' }}"
           aria-label="{{ ($topbarAlertas ?? 0) > 0 ? 'Alertas — '.$topbarAlertas.' ativos' : 'Alertas' }}">
            <svg fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M15 17h5l-1.405-1.405A2.032 2.032 0 0118 14.158V11a6.002 6.002 0 00-4-5.659V5a2 2 0 10-4 0v.341C7.67 6.165 6 8.388 6 11v3.159c0 .538-.214 1.055-.595 1.436L4 17h5m6 0v1a3 3 0 11-6 0v-1m6 0H9"></path>
            </svg>
            @if(($topbarAlertas ?? 0) > 0)
                <span class="topbar__badge" style="background-color: #b45309;" aria-hidden="true">{{ $topbarAlertas > 99 ? '99+' : $topbarAlertas }}</span>
            @endif
        </a>
    @endif

    @endif

    {{-- Tema: vivia numa faixa própria acima dos chips de Visão no dashboard, e nessa faixa ele
         brigava por espaço com os TRÊS chips no celular (390px), que já saíam apertados sozinhos.
         A topbar é o lugar que já existe em toda tela — dashboard, prazos, investigação... — sem
         precisar abrir a sidebar. Disponível para todos os usuários, via components/theme-toggle.blade.php. --}}
    <x-theme-toggle />

    {{-- Avatar = iniciais do ATOR, a mesma peça do hero de /app/perfil e do rodapé da sidebar
         (`x-avatar-usuario` + `App\Support\AvatarUsuario`). O boneco genérico não dizia de quem
         era a sessão — e numa conta com equipe é exatamente isso que o canto precisa dizer. --}}
    <a href="{{ $__espacoApi ? \App\Support\Marca::url('/app/perfil') : '/app/perfil' }}" @if($__espacoApi) target="_blank" rel="noopener" @endif data-link data-no-active class="topbar__perfil" title="{{ $topbarNome ?? 'Perfil' }} — abrir perfil"
       aria-label="Perfil de {{ $topbarNome ?? 'usuário' }}">
        <x-avatar-usuario :user="$topbarAtor ?? null" tamanho="md" />
    </a>
</div>
