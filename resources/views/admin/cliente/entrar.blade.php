{{-- Gaveta entrar: entrar como o dono em modo de leitura (app.admin.usuarios.impersonar), com motivo. --}}
@component('admin.partials.gaveta', ['id' => 'entrar', 'titulo' => 'Entrar como Cliente', 'icone' => 'equipe'])
    <form class="adm-form" id="form-entrar" method="post" action="{{ route('app.admin.usuarios.impersonar', $dono->id) }}">
        @csrf
        <input type="hidden" name="_gaveta" value="entrar">
        <p class="adm-nota">Você entra na conta de {{ $nome }} como {{ trim($dono->name) ?: $dono->email }}, em modo de leitura. A entrada fica na trilha do admin; para voltar, saia da impersonação no topo da tela.</p>
        @include('admin.cliente.motivo', ['gaveta' => 'entrar'])
    </form>
    @slot('rodape')
        <button type="button" class="odBotao" data-fechar>Cancelar</button>
        <button type="submit" class="odBotao principal" form="form-entrar">Entrar como Cliente</button>
    @endslot
@endcomponent
