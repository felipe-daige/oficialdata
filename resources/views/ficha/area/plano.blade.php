@extends('ficha.layout', ['area' => 'plano'])
@php
    use App\Support\Ficha\AreaFicha;
    use App\Support\Ficha\MarcaFicha;
    $brl = fn (float $v) => AreaFicha::brl($v);
    $data = fn ($d) => $d?->timezone(AreaFicha::FUSO)->format('d/m/Y');
    $resumo = $p['resumo'];
    $plano = $p['plano'];
    $dar = array_filter([$p['comprar'] > 0 ? $p['comprar'].' Posso comprar?' : null, $p['anunciar'] > 0 ? $p['anunciar'].' Pronto para anunciar' : null]);
@endphp

@section('conteudo')
    <div class="a-cab"><h1>Plano e crédito</h1></div>
    @if (session('status'))<p class="a-aviso" role="status">{{ session('status') }}</p>@endif
    @if ($dono)
        <p class="a-aviso">O plano é do dono da conta, {{ $dono->email }}. Os seus pedidos usam o crédito e o saldo da conta. Assinar, trocar e cancelar o plano fica com o dono.</p>
    @endif

    <div class="a-plano-resumo">
        <section class="a-credito-mes">
            <h2>@include('ficha.partials.icone', ['nome' => 'cartao']) Crédito do plano</h2>
            <p class="a-quantia">{{ $brl($resumo['credito']) }}</p>
            @if ($dar !== [])
                <p>Dá para @foreach ($dar as $t)@unless ($loop->first) ou @endunless<mark>{{ $t }}</mark>@endforeach.</p>
            @elseif ($plano && $resumo['credito'] <= 0)
                <p>O crédito do mês acabou. Seus pedidos continuam com o desconto do plano.</p>
            @elseif (! $plano && $resumo['credito'] <= 0)
                <p>Sem assinatura, você paga cada ficha no pedido.</p>
            @endif
            @if ($resumo['credito'] > 0 && $resumo['credito_vence'])
                <p class="a-fina">@if ($p['inicioRegua'])O mês começou com {{ $brl($p['inicioRegua']) }}. @endif O que restar vence em {{ $data($resumo['credito_vence']) }}.</p>
            @endif
        </section>
        <section>
            <h2>@include('ficha.partials.icone', ['nome' => 'dinheiro']) Saldo da conta</h2>
            <p class="a-quantia">{{ $brl($resumo['saldo']) }}</p>
            <p>O saldo pode pagar a taxa do cartório. Se faltar, a diferença é paga por Pix no pedido.</p>
        </section>
    </div>

    @if ($p['pedacos']->isNotEmpty())
        <section class="a-regua">
            <h2>Uso do crédito neste mês</h2>
            <div class="a-regua__barra" role="group" aria-label="Como o crédito do mês foi usado">
                @foreach ($p['pedacos'] as $m)
                    <button type="button" style="flex-grow: {{ -$m['credito'] }}" aria-pressed="false" data-mov="{{ $m['id'] }}"><strong>{{ $m['curto'] ?? $m['oque'] }}</strong><span>{{ $brl(-$m['credito']) }}</span></button>
                @endforeach
                @if ($resumo['credito'] > 0)<p style="flex-grow: {{ $resumo['credito'] }}"><strong>Restam</strong><span>{{ $brl($resumo['credito']) }}</span></p>@endif
            </div>
        </section>
    @endif

    <div class="a-extrato-plano">
        <section class="a-extrato">
            <h2>Extrato da conta</h2>
            @if ($p['movimentos']->isEmpty())
                <p class="a-extrato__vazio">@include('ficha.partials.icone', ['nome' => 'lista'])Nenhum movimento ainda.</p>
            @else
                <div class="a-rola">
                    <table class="a-tabela">
                        <thead><tr><th scope="col">Data</th><th scope="col">Descrição</th><th scope="col">Crédito</th><th scope="col">Saldo</th></tr></thead>
                        <tbody>
                            @foreach ($p['movimentos'] as $m)
                                <tr data-mov="{{ $m['id'] }}" data-sel="false"><td>{{ $m['data'] }}</td><td>{{ $m['oque'] }}</td><td>{{ AreaFicha::sinal($m['credito']) }}</td><td>{{ AreaFicha::sinal($m['saldo']) }}</td></tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </section>

        @if ($plano || ! $dono)
            <section class="a-plano">
                @if ($plano)
                    <div class="a-plano__cartao">
                        <h2>Plano {{ $plano->nome }}</h2>
                        <dl class="a-valores">
                            <div><dt>Mensalidade</dt><dd>{{ $brl($plano->preco_mensal_centavos / 100) }}</dd></div>
                            <div><dt>Crédito por mês</dt><dd>{{ $brl((float) $plano->creditos_inclusos) }}</dd></div>
                            @if ($resumo['renova_em'])
                                <div><dt>{{ $resumo['cancelando'] ? 'O plano termina em' : 'Próxima mensalidade' }}</dt><dd>{{ $data($resumo['renova_em']) }}</dd></div>
                            @endif
                            <div><dt>Desconto em todo pedido</dt><dd>{{ $p['desconto'] }}%</dd></div>
                            <div><dt>Usuários</dt><dd>{{ (int) $plano->assentos_inclusos }}</dd></div>
                        </dl>
                        @unless ($dono)
                            @unless ($resumo['cancelando'])
                                <a class="a-btn a-btn--linha" href="{{ MarcaFicha::url('/').'#planos' }}">Trocar de plano</a>
                                <details class="a-mais">
                                    <summary>Cancelar a assinatura</summary>
                                    <p>Nada mais é cobrado. O plano e o crédito seguem até {{ $data($resumo['renova_em']) ?? 'o fim do mês já pago' }}.</p>
                                    <form method="POST" action="{{ MarcaFicha::url('/app/plano/cancelar') }}">@csrf<button class="a-btn a-btn--linha" type="submit">Confirmar o cancelamento</button></form>
                                </details>
                            @endunless
                        @endunless
                    </div>
                @else
                    <div class="a-plano__cartao">
                        <h2>Sem plano</h2>
                        <p class="a-fina">Com um plano, você recebe crédito todo mês e desconto em todo pedido.</p>
                        <a class="a-btn" href="{{ MarcaFicha::url('/').'#planos' }}">Ver os planos</a>
                    </div>
                @endif
            </section>
        @endif
    </div>
@endsection

@push('scripts')
    <script src="{{ MarcaFicha::url('js/ficha-area.js') }}?v={{ filemtime(public_path('js/ficha-area.js')) }}" defer></script>
@endpush
