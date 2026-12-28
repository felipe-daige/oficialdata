{{-- Gaveta admin: dá ou tira a permissão de admin do dono (app.admin.usuarios.admin, que alterna). --}}
@component('admin.partials.gaveta', ['id' => 'admin', 'titulo' => $dono->is_admin ? 'Remover admin' : 'Tornar admin', 'icone' => 'escudo'])
    <form class="adm-form" id="form-admin" method="post" action="{{ route('app.admin.usuarios.admin', $dono->id) }}">
        @csrf
        <input type="hidden" name="_gaveta" value="admin">
        @if ($dono->is_admin)
            <p class="adm-nota">{{ $nome }} perde o acesso a este admin e volta a ser cliente comum.</p>
        @else
            <p class="adm-nota">Admin vê e altera todas as contas: saldo, planos, trial, API e as ações desta ficha. Dê só a quem trabalha na OficialData.</p>
        @endif
        @include('admin.cliente.motivo', ['gaveta' => 'admin'])
    </form>
    @slot('rodape')
        <button type="button" class="odBotao" data-fechar>Cancelar</button>
        <button type="submit" class="odBotao principal" form="form-admin">{{ $dono->is_admin ? 'Remover admin' : 'Tornar admin' }}</button>
    @endslot
@endcomponent
