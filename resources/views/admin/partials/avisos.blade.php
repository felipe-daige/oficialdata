{{--
    Retorno das ações no topo de toda tela do admin: o status de sucesso e os erros que o back()
    devolve. Os erros saem todos, também os que voltam sem old input (aí a gaveta não reabre e o
    aviso é o único sinal de que a alteração não foi aplicada).
--}}
@foreach (['status' => 'ok', 'ok' => 'ok', 'sucesso' => 'ok', 'success' => 'ok', 'aviso' => 'at', 'erro' => 'rs', 'error' => 'rs'] as $chave => $tom)
    @if (session($chave))
        <p class="adm-aviso {{ $tom }}" role="{{ $tom === 'rs' ? 'alert' : 'status' }}">{{ session($chave) }}</p>
    @endif
@endforeach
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
