{{-- Gaveta assistente: liberar ou retirar a Clara da conta (app.admin.usuarios.acesso-assistente), que alterna. --}}
@component('admin.partials.gaveta', ['id' => 'assistente', 'titulo' => 'Clara', 'icone' => 'balao'])
    <form class="adm-form" id="form-assistente" method="post" action="{{ route('app.admin.usuarios.acesso-assistente', $dono->id) }}">
        @csrf
        <input type="hidden" name="_gaveta" value="assistente">
        <div class="adm-estado">
            @if ($assistente_liberado)
                <span class="dd">Liberada para esta conta em {{ \App\Support\HoraBr::de($assistente_desde) }}</span>
                <span class="rt">Dono e equipe conversam. Retirar guarda as conversas, mas ninguém da conta conversa mais.</span>
            @else
                <span class="dd">Sem liberação própria</span>
                <span class="rt">Liberar deixa o dono e a equipe conversarem com a Clara, no limite diário de mensagens do plano.</span>
            @endif
        </div>
        @if ($assistente_aberto)
            <p class="adm-nota">Hoje a Clara está aberta a todas as contas. Esta liberação só passa a valer se a abertura geral for desligada.</p>
        @endif
        @include('admin.cliente.motivo', ['gaveta' => 'assistente'])
    </form>
    @slot('rodape')
        <button type="button" class="odBotao" data-fechar>Cancelar</button>
        <button type="submit" class="odBotao principal" form="form-assistente">{{ $assistente_liberado ? 'Retirar a Clara' : 'Liberar a Clara' }}</button>
    @endslot
@endcomponent
