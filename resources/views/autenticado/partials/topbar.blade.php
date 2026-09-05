{{-- Topbar da área logada (2026-08-17).

     Faixa fixa acima do conteúdo com DUAS funções que a sidebar não cumpria:
     1. dizer ONDE a pessoa está (trilha `Home > Grupo > Tela`) — a sidebar diz para onde ir,
        não onde você chegou, e no rail ela nem mostra o rótulo do item ativo;
     2. reunir o que é global e carrega estado — saldo, alertas, novidades — num lugar só.

     O sino de alertas MIGROU da faixa da marca da sidebar para cá. Dois sinos para o mesmo
     contador é a armadilha que já tirou a troca de visão do menu do usuário: o segundo controle
     diverge do primeiro na primeira mudança. docs/plataforma/topbar.md

     A trilha é recalculada no cliente após navegação SPA (`public/js/topbar.js`), porque o swap
     troca só o `#app` e esta faixa sobrevive. Fonte dos rótulos: App\Support\Breadcrumb, que lê
     o mesmo catálogo do Ctrl+K. --}}
<header class="topbar" data-topbar>
    <nav class="topbar__trilha" aria-label="Você está em" data-topbar-trilha>
        @foreach($topbarTrilha ?? [] as $__i => $__crumb)
            @if($__i > 0)
                <span class="topbar__trilha-sep" aria-hidden="true">›</span>
            @endif

            @if($__crumb['href'])
                <a href="{{ $__crumb['href'] }}" data-link data-no-active class="topbar__trilha-link">{{ $__crumb['rotulo'] }}</a>
            @elseif($loop->last)
                <span class="topbar__trilha-atual" aria-current="page">{{ $__crumb['rotulo'] }}</span>
            @else
                {{-- Crumb do meio sem rota (caminho que não casou o registro): texto normal, não
                     negrito — o negrito é o que diz "você está aqui", e dois negritos não dizem. --}}
                <span class="topbar__trilha-texto">{{ $__crumb['rotulo'] }}</span>
            @endif
        @endforeach
    </nav>

    @include('autenticado.partials.topbar-acoes')
</header>
