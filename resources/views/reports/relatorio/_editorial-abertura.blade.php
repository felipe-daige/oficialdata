<div class="abertura">
    <p class="edicao">{{ $edicao }}</p>
    <h1>{{ $nomeAbertura }}</h1>
    <p class="documento">{{ $documentoAbertura }}</p>
    <p class="metadados">{{ $emitidoEm }} · {{ $abrangenciaAbertura }} · Pedido #{{ ($marcaPdf ?? null)?->pedido ?? $pedido->id }}</p>
</div>
