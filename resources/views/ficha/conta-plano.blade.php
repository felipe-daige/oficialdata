@extends('ficha.layout')
@php
    use App\Support\Ficha\MarcaFicha;
    $brl = fn (float $v) => 'R$ '.number_format($v, 2, ',', '.');
    $data = fn ($d) => $d?->timezone('America/Sao_Paulo')->format('d/m/Y');
    $plano = $resumo['plano'];
@endphp

@section('conteudo')
    <header class="fi-faixa">
        <div class="fi-largura">
            <div class="fi-conta__topo">
                <h1>Meu plano</h1>
                <form method="POST" action="{{ MarcaFicha::url('/sair') }}">@csrf<button class="fi-link fi-conta__sair" type="submit">Sair</button></form>
            </div>
            <p class="fi-produto__pergunta">{{ auth()->user()->email }}</p>
            @include('ficha.partials.abas-conta', ['aba' => 'plano'])
        </div>
    </header>
    <section class="fi-secao">
        <div class="fi-largura fi-largura--texto">
            @if (session('status'))<p class="fi-form__aviso" role="status">{{ session('status') }}</p>@endif
            @if ($dono)
                <p>O plano é do dono da conta, {{ $dono->email }}. Os seus pedidos usam o crédito e o saldo da conta. Assinar, trocar e cancelar o plano fica com o dono.</p>
            @endif

            @if ($plano && $resumo['ativa'])
                <dl class="fi-preco">
                    <div><dt>Plano</dt><dd>{{ $plano->nome }}, {{ $brl($plano->preco_mensal_centavos / 100) }} por mês</dd></div>
                    @if ($resumo['renova_em'])
                        <div><dt>{{ $resumo['cancelando'] ? 'O plano termina em' : 'Próxima mensalidade' }}</dt><dd>{{ $data($resumo['renova_em']) }}</dd></div>
                    @endif
                </dl>
            @elseif (! $dono)
                <p>Você não tem plano ativo. <a class="fi-link" href="{{ MarcaFicha::url('/planos') }}">Ver os planos</a></p>
            @endif

            <dl class="fi-preco">
                <div><dt>Crédito do plano</dt><dd>{{ $brl($resumo['credito']) }}</dd></div>
                @if ($resumo['credito_vence'])
                    <div><dt>O crédito vence em</dt><dd>{{ $data($resumo['credito_vence']) }}</dd></div>
                @endif
                <div><dt>Saldo da conta</dt><dd>{{ $brl($resumo['saldo']) }}</dd></div>
            </dl>
            <p class="fi-form__ajuda">O crédito paga os relatórios, já com o desconto do plano. A taxa do cartório sai do saldo da conta ou de um Pix no pedido.</p>

            @if ($plano && $resumo['ativa'] && ! $resumo['cancelando'] && ! $dono)
                <p><a class="fi-link" href="{{ MarcaFicha::url('/planos') }}">Trocar de plano</a></p>
                <details class="fi-plano__cancelar">
                    <summary>Cancelar a assinatura</summary>
                    <p>Nada mais é cobrado. O plano e o crédito seguem até {{ $data($resumo['renova_em']) ?? 'o fim do mês já pago' }}.</p>
                    <form method="POST" action="{{ MarcaFicha::url('/conta/plano/cancelar') }}">
                        @csrf
                        <button class="fi-botao fi-botao--discreto" type="submit">Confirmar o cancelamento</button>
                    </form>
                </details>
            @endif
        </div>
    </section>
@endsection
