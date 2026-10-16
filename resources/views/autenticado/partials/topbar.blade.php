{{-- Header compartilhado: plano e cotas visíveis, saldo e ações. docs/plataforma/topbar.md --}}
<x-layout.header class="topbar" data-topbar>
    <div class="topbar__contexto">
        @include('autenticado.partials.topbar-plano-conteudo', ['planoNome' => $topbarPlano ?? 'Gratuito'])
    </div>
    @include('autenticado.partials.topbar-troca-espaco')
    @include('autenticado.partials.topbar-acoes')
</x-layout.header>
<div class="topbar__aviso-cadastro">
    @include('autenticado.partials.aviso-cadastro')
</div>
