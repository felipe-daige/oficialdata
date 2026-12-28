{{-- Gaveta bloquear: bloqueia ou desbloqueia o dono (app.admin.usuarios.bloquear, que alterna). A equipe cai junto. --}}
@component('admin.partials.gaveta', ['id' => 'bloquear', 'titulo' => $dono->bloqueado_em ? 'Desbloquear conta' : 'Bloquear conta', 'icone' => 'cadeado'])
    <form class="adm-form" id="form-bloquear" method="post" action="{{ route('app.admin.usuarios.bloquear', $dono->id) }}">
        @csrf
        <input type="hidden" name="_gaveta" value="bloquear">
        @if ($dono->bloqueado_em)
            <p class="adm-nota">Bloqueada desde {{ \App\Support\HoraBr::de($dono->bloqueado_em) }}. Desbloquear devolve o acesso ao dono e à equipe.</p>
        @else
            <p class="adm-nota">Bloqueada, a conta para de entrar e de consultar: o dono e toda a equipe, na tela e na API. Saldo e dados ficam guardados.</p>
        @endif
        @include('admin.cliente.motivo', ['gaveta' => 'bloquear'])
    </form>
    @slot('rodape')
        <button type="button" class="odBotao" data-fechar>Cancelar</button>
        <button type="submit" class="odBotao principal {{ $dono->bloqueado_em ? '' : 'perigo' }}" form="form-bloquear">{{ $dono->bloqueado_em ? 'Desbloquear conta' : 'Bloquear conta' }}</button>
    @endslot
@endcomponent
