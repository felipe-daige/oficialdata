@extends('ficha.layout')

@php
    use App\Models\FichaPedido;
    use App\Services\Ficha\AdminPedidosFicha;
    use App\Support\Ficha\AreaFicha;
@endphp

@section('conteudo')
    <header class="a-cab">
        <h1>Hoje, {{ $agora->locale('pt_BR')->translatedFormat('l d/m') }}</h1>
        <span class="a-fina">Atualizado às {{ $agora->format('H:i') }}</span>
    </header>
    @if ($produtosFora !== [])
        <p class="a-admin-caixa a-admin-retorno a-admin-erros" role="alert">
            {{ implode(', ', $produtosFora) }} com fonte fora: pedidos podem atrasar.
            <a class="a-link" href="{{ route('ficha.admin.fontes') }}">Ver fontes</a>
        </p>
    @endif
    <dl class="a-admin-indicadores">
        <div class="a-admin-caixa">
            <dt>Vendas</dt><dd><strong>{{ AreaFicha::brl($vendas) }}</strong> <span>{{ $vendidos }} {{ $vendidos === 1 ? 'pedido' : 'pedidos' }}</span></dd>
        </div>
        <div class="a-admin-caixa">
            <dt>Pix</dt><dd><strong>{{ $pixGerados }} {{ $pixGerados === 1 ? 'gerado' : 'gerados' }}</strong> <span>{{ $pixPagos }} {{ $pixPagos === 1 ? 'pago' : 'pagos' }}</span></dd>
        </div>
        <div class="a-admin-caixa">
            <dt>Em produção</dt><dd><strong>{{ $emProducao }}</strong> <span>agora</span></dd>
        </div>
        <div class="a-admin-caixa">
            <dt>Contas novas</dt><dd><strong>{{ $contasNovas }}</strong> <span>hoje</span></dd>
        </div>
    </dl>

    <section class="a-admin-bloco" aria-labelledby="fila">
        <h2 id="fila">Precisa de você <span class="a-fina">({{ $fila->total() }})</span></h2>
        @if ($fila->isEmpty())
            <p class="a-admin-caixa a-admin-vazio">
                @include('ficha.partials.icone', ['nome' => 'certo-circulo']) {{ $fila->total() ? 'Nenhuma pendência nesta página.' : 'Nada esperando você.' }}
            </p>
        @else
            <ul class="a-admin-fila a-admin-caixa">
                @foreach ($fila as $p)
                    @php
                        $aviso = app(AdminPedidosFicha::class)->pendencia($p, $agora);
                        $momento = match ($p->status) {
                            FichaPedido::ATENCAO, FichaPedido::PRONTO => $p->updated_at,
                            FichaPedido::EXPIRADO => $p->pagamento?->credited_at,
                            default => $p->pago_em ?? $p->created_at,
                        };
                    @endphp
                    <li>
                        <div>
                            <strong>#{{ $p->id }} · {{ AdminPedidosFicha::produto($p->produto) }}</strong>
                            <span class="a-fina">{{ $p->user?->email }}</span>
                        </div>
                        <div>
                            <strong>{{ $aviso }}</strong>
                            @if ($p->status === FichaPedido::ATENCAO && $p->motivo_atencao)
                                <p class="a-fina">{{ \Illuminate\Support\Str::limit(AdminPedidosFicha::mascarar($p->motivo_atencao), 137) }}</p>
                            @endif
                            @if ($momento)
                                <time class="a-fina" datetime="{{ $momento->toIso8601String() }}">{{ $momento->timezone(AdminPedidosFicha::FUSO)->format('d/m H:i') }}</time>
                            @endif
                        </div>
                        <a class="a-link" href="{{ route('ficha.admin.pedido', $p) }}" aria-label="Abrir pedido #{{ $p->id }}">Abrir</a>
                    </li>
                @endforeach
            </ul>
        @endif
        @include('ficha.admin.paginacao', ['paginador' => $fila, 'rotulo' => 'Páginas de pendências'])
    </section>

    <section class="a-admin-bloco" aria-labelledby="esperando">
        <h2 id="esperando">Esperando o cliente <span class="a-fina">({{ $esperando->total() }})</span></h2>
        @if ($esperando->isEmpty())
            <p class="a-admin-caixa a-admin-vazio">Nenhum pedido {{ $esperando->total() ? 'nesta página.' : 'esperando o cliente.' }}</p>
        @else
            <ul class="a-admin-fila a-admin-caixa">
                @foreach ($esperando as $p)
                    @php
                        $orcado = $p->status === FichaPedido::ORCADO;
                        $desde = $orcado ? $p->updated_at : ($p->pagamento?->created_at ?? $p->created_at);
                    @endphp
                    <li>
                        <div>
                            <strong>#{{ $p->id }} · {{ AdminPedidosFicha::produto($p->produto) }}</strong>
                            <span class="a-fina">{{ $p->user?->email }}</span>
                        </div>
                        <div>
                            <strong>{{ $orcado ? 'Orçamento enviado, sem aprovação' : 'Pix aberto' }}</strong>
                            <p class="a-fina">{{ $desde?->locale('pt_BR')->diffForHumans($agora, \Carbon\CarbonInterface::DIFF_RELATIVE_TO_NOW, short: true) }}</p>
                        </div>
                        <a class="a-link" href="{{ route('ficha.admin.pedido', $p) }}" aria-label="Abrir pedido #{{ $p->id }}">Abrir</a>
                    </li>
                @endforeach
            </ul>
        @endif
        @include('ficha.admin.paginacao', ['paginador' => $esperando, 'rotulo' => 'Páginas de pedidos esperando o cliente'])
    </section>
@endsection
