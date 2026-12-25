{{--
    Erros de validação dentro da gaveta que voltou com erro: o aviso do topo da página fica atrás do
    fundo da gaveta aberta. Recebe $gaveta (o id da gaveta).
--}}
@if ($errors->any() && old('_gaveta') === $gaveta)
    <div class="adm-aviso rs" role="alert">
        <p>A alteração não foi aplicada.</p>
        <ul>
            @foreach ($errors->all() as $erro)
                <li>{{ $erro }}</li>
            @endforeach
        </ul>
    </div>
@endif
