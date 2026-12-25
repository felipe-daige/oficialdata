{{--
    Retorno das ações no topo de toda tela do admin: o status de sucesso e os erros que o back()
    devolve. Os erros saem todos, também os que voltam sem old input (aí a gaveta não reabre e o
    aviso é o único sinal de que a alteração não foi aplicada).
--}}
@if (session('status'))
    <p class="adm-aviso ok" role="status">{{ session('status') }}</p>
@endif
@if (isset($errors) && $errors->any())
    <div class="adm-aviso rs" id="adm-erros" role="alert">
        <p>A alteração não foi aplicada.</p>
        <ul>
            @foreach ($errors->all() as $erro)
                <li>{{ $erro }}</li>
            @endforeach
        </ul>
    </div>
@endif
