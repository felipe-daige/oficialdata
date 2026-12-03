{{-- Admin da Ficha (só no papel ficha): os pedidos de todas as contas, com quem pediu e o que pede atenção. --}}
@extends('ficha.layout', ['area' => 'admin'])
@php
    use App\Models\FichaPedido;
    use App\Support\Ficha\AreaFicha;
    use App\Support\Ficha\MarcaFicha;
    use App\Support\Ficha\ProdutosFicha;
    $atencao = $pedidos->where('status', FichaPedido::ATENCAO)->count();
@endphp

@section('conteudo')
    <div class="a-cab"><h1>Todos os pedidos</h1></div>
    <p class="a-fina">{{ $pedidos->count() }} {{ $pedidos->count() === 1 ? 'pedido' : 'pedidos' }}, os mais novos primeiro. {{ $atencao === 0 ? 'Nenhum pede atenção.' : $atencao.' '.($atencao === 1 ? 'pede' : 'pedem').' atenção.' }}</p>
    @if ($pedidos->isEmpty())
        <p class="a-nada">Nenhum pedido ainda.</p>
    @else
        <div class="a-rola">
            <table class="a-tabela a-tabela--admin">
                <thead><tr><th scope="col">Pedido</th><th scope="col">O quê</th><th scope="col">Situação</th><th scope="col">Quem</th><th scope="col">Valor</th></tr></thead>
                <tbody>
                    @foreach ($pedidos as $p)
                        <tr @if ($p->status === FichaPedido::ATENCAO) data-sel="true" @endif>
                            <td><a href="{{ MarcaFicha::url('/pedidos/'.$p->token) }}">{{ $p->id }}</a><br>{{ $p->created_at?->timezone(AreaFicha::FUSO)->format('d/m H:i') }}</td>
                            <td><strong>{{ $p->descricao() }}</strong><br>{{ ProdutosFicha::buscar($p->produto)['nome'] ?? '' }}</td>
                            <td>{{ FichaPedido::ROTULOS[$p->status] ?? $p->status }}@if ($p->motivo_atencao)<br>{{ $p->motivo_atencao }}@endif</td>
                            <td>{{ ($p->autor ?? $p->user)?->email }}</td>
                            <td>{{ AreaFicha::brl((float) $p->valor) }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @endif
@endsection
