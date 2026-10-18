{{-- Header compartilhado: plano e cotas visíveis, saldo e ações. docs/plataforma/topbar.md --}}
<x-layout.header class="topbar" data-topbar>
    <div class="topbar__contexto">
        @if(($actorUser ?? auth()->user())?->is_admin && request()->is('app/admin*','app/marketing*','app/whatsapp*'))
            <button type="button" class="ac-search" onclick="window.dispatchEvent(new CustomEvent('admin:buscar'))">Buscar conta, pessoa, pedido ou tela… <kbd>Ctrl K</kbd></button>
        @elseif(request()->is('app/marketing*', 'app/whatsapp*'))
            <span class="topbar__plano-nome">Relacionamento com clientes</span>
        @else
            @include('autenticado.partials.topbar-plano-conteudo', ['planoNome' => $topbarPlano ?? 'Gratuito'])
        @endif
    </div>
    @include('autenticado.partials.topbar-troca-espaco')
    @include('autenticado.partials.topbar-acoes')
</x-layout.header>
<div class="topbar__aviso-cadastro">
    @include('autenticado.partials.aviso-cadastro')
</div>
