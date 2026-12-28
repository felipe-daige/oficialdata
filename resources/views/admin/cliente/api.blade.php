{{-- Gaveta api: liberar ou retirar a API pública da conta (app.admin.usuarios.acesso-api), que alterna. --}}
@component('admin.partials.gaveta', ['id' => 'api', 'titulo' => 'Acesso à API', 'icone' => 'chave'])
    <form class="adm-form" id="form-api" method="post" action="{{ route('app.admin.usuarios.acesso-api', $dono->id) }}">
        @csrf
        <input type="hidden" name="_gaveta" value="api">
        <div class="adm-estado">
            @if ($api['liberada'])
                <span class="dd">Liberada em {{ \App\Support\HoraBr::de($api['desde']) }}</span>
                <span class="rt">Retirar deixa os {{ $api['tokens'] }} tokens da conta dormentes, sem apagá-los. Liberar de novo os acorda.</span>
            @elseif ($api['pedida_em'])
                <span class="dd">Pedida pelo cliente em {{ \App\Support\HoraBr::de($api['pedida_em']) }}</span>
                <span class="rt">Veio do chat ou da tela de APIs. Liberar atende o pedido; nada foi aberto sozinho.</span>
            @else
                <span class="dd">Fechada</span>
                <span class="rt">A liberação é a única porta da API: com ela a conta usa a API com ou sem plano; sem ela, a API responde 403 sem cobrar.</span>
            @endif
        </div>
        @include('admin.cliente.motivo', ['gaveta' => 'api'])
    </form>
    @slot('rodape')
        <button type="button" class="odBotao" data-fechar>Cancelar</button>
        <button type="submit" class="odBotao principal" form="form-api">{{ $api['liberada'] ? 'Retirar acesso à API' : 'Liberar acesso à API' }}</button>
    @endslot
@endcomponent
