@php
    $cores = match ($pedido->status) {
        \App\Models\FichaPedido::ATENCAO => ['#FBEDD1', '#693900'],
        \App\Models\FichaPedido::EM_PRODUCAO => ['#E2F1FA', '#234757'],
        \App\Models\FichaPedido::PRONTO => ['#DAF3E1', '#164F31'],
        \App\Models\FichaPedido::EXPIRADO => ['#FBE3E0', '#79231D'],
        default => ['#EAF3EC', '#304738'],
    };
@endphp
<span class="a-admin-selo" style="background-color: {{ $cores[0] }}; color: {{ $cores[1] }}">{{ \App\Services\Ficha\AdminPedidosFicha::SITUACOES[$pedido->status] ?? $pedido->status }}</span>
