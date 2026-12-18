@if ($pedido['reconsultar'] ?? null)
    <a class="pp-acao pp-reconsultar" href="{{ $pedido['reconsultar'] }}" data-relatorio data-titulo="{{ $pedido['produto'] }}" aria-label="Reconsultar {{ $pedido['produto'] }}">@include('ficha.partials.icone', ['nome' => 'lupa']) Reconsultar</a>
@endif
