{{-- Header compartilhado: plano e cotas visíveis, saldo e ações. docs/plataforma/topbar.md --}}
<header class="topbar" data-topbar>
    <div class="topbar__contexto">
        @include('autenticado.partials.topbar-plano-conteudo', ['planoNome' => $topbarPlano ?? 'Gratuito'])
    </div>
    @include('autenticado.partials.topbar-acoes')
    @include('autenticado.partials.aviso-cadastro')
</header>
