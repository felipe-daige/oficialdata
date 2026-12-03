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

    <section class="a-regua">
        @if ($resumo['credito'] > 0)
            <p class="a-frase">Restam {{ $brl($resumo['credito']) }} de crédito.@if ($dar !== []) Dá para @foreach ($dar as $i => $t)@if ($i > 0) ou @endif<mark>{{ $t }}</mark>@endforeach.@endif</p>
        @elseif ($plano)
            <p class="a-frase">O crédito do mês acabou. Os pedidos seguem com o desconto do plano, pagos no Pix ou com o saldo.</p>
        @else
            <p class="a-frase">Você não tem plano. Cada ficha é paga no pedido.</p>
        @endif

        @if ($p['pedacos']->isNotEmpty())
            <div class="a-regua__barra" role="group" aria-label="Como o crédito do mês foi usado">
                @foreach ($p['pedacos'] as $m)
                    <button type="button" style="flex-grow: {{ -$m['credito'] }}" aria-pressed="false" data-mov="{{ $m['id'] }}"><strong>{{ $m['curto'] ?? $m['oque'] }}</strong><span>{{ $brl(-$m['credito']) }}</span></button>
                @endforeach
                @if ($resumo['credito'] > 0)<p style="flex-grow: {{ $resumo['credito'] }}"><strong>Restam</strong><span>{{ $brl($resumo['credito']) }}</span></p>@endif
            </div>
        @endif
        @if ($resumo['credito'] > 0 && $resumo['credito_vence'])
            <p class="a-fina">@if ($p['inicioRegua'])O mês começou com {{ $brl($p['inicioRegua']) }}. @endif O que restar vence em {{ $data($resumo['credito_vence']) }}.</p>
        @endif
    </section>

    <div class="a-dupla">
        <section>
            <h2>Movimentos</h2>
            @if ($p['movimentos']->isEmpty())
                <p class="a-fina">Nenhum movimento ainda.</p>
            @else
                <div class="a-rola">
                    <table class="a-tabela">
                        <thead><tr><th scope="col">Data</th><th scope="col">O quê</th><th scope="col">Crédito</th><th scope="col">Saldo</th></tr></thead>
                        <tbody>
                            @foreach ($p['movimentos'] as $m)
                                <tr data-mov="{{ $m['id'] }}" data-sel="false"><td>{{ $m['data'] }}</td><td>{{ $m['oque'] }}</td><td>{{ AreaFicha::sinal($m['credito']) }}</td><td>{{ AreaFicha::sinal($m['saldo']) }}</td></tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </section>

        <section class="a-plano">
            <div>
                <h2>Saldo da conta: {{ $brl($resumo['saldo']) }}</h2>
                <p>Paga a taxa do cartório, que nunca sai do crédito. O que faltar vai num Pix, na hora do pedido.</p>
            </div>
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
                            <a class="a-btn a-btn--linha" href="{{ MarcaFicha::url('/planos') }}">Trocar de plano</a>
                            <details class="a-mais">
                                <summary>Cancelar a assinatura</summary>
                                <p>Nada mais é cobrado. O plano e o crédito seguem até {{ $data($resumo['renova_em']) ?? 'o fim do mês já pago' }}.</p>
                                <form method="POST" action="{{ MarcaFicha::url('/conta/plano/cancelar') }}">@csrf<button class="a-btn a-btn--linha" type="submit">Confirmar o cancelamento</button></form>
                            </details>
                        @endunless
                    @endunless
                </div>
            @elseif (! $dono)
                <div class="a-plano__cartao">
                    <h2>Sem plano</h2>
                    <p class="a-fina">Com um plano, você recebe crédito todo mês e desconto em todo pedido.</p>
                    <a class="a-btn" href="{{ MarcaFicha::url('/planos') }}">Ver os planos</a>
                </div>
            @endif
        </section>
    </div>
@endsection

@push('scripts')
    <script src="{{ MarcaFicha::url('js/ficha-area.js') }}?v={{ filemtime(public_path('js/ficha-area.js')) }}" defer></script>
@endpush
