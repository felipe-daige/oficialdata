{{-- Logado, a tela é da área (/app/planos, 13/12/2026); visitante, do site. --}}
@extends('ficha.layout', $conta ? ['area' => 'plano'] : [])
@php
    use App\Support\Ficha\MarcaFicha;
    $atual = ($resumo['ativa'] ?? false) && ! ($resumo['cancelando'] ?? false) ? $resumo['plano']?->codigo : null;
@endphp

@section('conteudo')
    <header class="fi-faixa">
        <div class="fi-largura">
            <h1>Planos para quem confere imóvel todo mês</h1>
            <p class="fi-secao__apoio">Você paga a mensalidade e recebe mais do que isso em crédito para os relatórios. Todo pedido do assinante sai com desconto.</p>
        </div>
    </header>
    <section class="fi-secao">
        <div class="fi-largura">
            <ul class="fi-fichas fi-fichas--planos">
                @foreach ($planos as $plano)
                    <li class="fi-ficha fi-plano">
                        @include('ficha.partials.plano', ['plano' => $plano])
                        @if ($atual === $plano->codigo)
                            <p class="fi-selo">Seu plano</p>
                        @elseif ($dono)
                        @else
                            <button class="fi-botao fi-plano__botao" type="button" data-plano="{{ $plano->codigo }}" data-nome="{{ $plano->nome }}">{{ $atual ? 'Trocar para este' : 'Assinar' }}</button>
                        @endif
                    </li>
                @endforeach
            </ul>

            @if ($dono)
                <p class="fi-form__ajuda">O plano é do dono da conta, {{ $dono->email }}. Só o dono assina ou troca de plano.</p>
            @endif

            <form class="fi-form fi-plano__form" id="ficha-assinar" data-base="{{ MarcaFicha::url('/planos') }}" hidden novalidate>
                @include('ficha.partials.origem-campo')
                <h2 id="ficha-assinar-titulo">Assinar</h2>
                @if ($conta)
                    <p class="fi-form__ajuda">A assinatura fica na conta {{ $conta->email }}.</p>
                @else
                    <p class="fi-form__ajuda">Já fez um pedido? <a class="fi-link" href="{{ MarcaFicha::url('/entrar') }}">Entre na sua conta</a> antes de assinar.</p>
                    <fieldset>
                        <legend>Seus dados</legend>
                        <div class="fi-form__grade">
                            <label>Nome ou razão social<input name="comprador[nome]" data-mascara="nome" minlength="3" maxlength="120" autocomplete="name" required></label>
                            <label>E-mail<input type="email" name="comprador[email]" data-mascara="email" autocomplete="email" required></label>
                            <label>CPF ou CNPJ<input name="comprador[documento]" data-mascara="documento" required></label>
                            <label>Celular (opcional)<input type="tel" name="comprador[telefone]" data-mascara="telefone" autocomplete="tel"></label>
                        </div>
                    </fieldset>
                @endif
                <label class="fi-form__aceite"><input type="checkbox" name="aceite_termos" value="1"><span>Li e aceito os <a href="{{ MarcaFicha::urlOficialData('/termos') }}" target="_blank" rel="noopener">termos de uso</a> e a <a href="{{ MarcaFicha::urlOficialData('/privacidade') }}" target="_blank" rel="noopener">política de privacidade</a>.</span></label>
                <p class="fi-form__erro" id="ficha-erro" role="alert" hidden></p>
                <button class="fi-botao" type="submit" id="ficha-assinar-botao">Ir para o pagamento</button>
                <p class="fi-form__ajuda">O pagamento é no Asaas, por Pix, boleto ou cartão. O plano começa quando a primeira mensalidade é paga.</p>
            </form>

            <h2 class="fi-plano__regras-titulo">Como funciona</h2>
            <ul class="fi-avulsas">
                <li><strong>A taxa do cartório é à parte</strong><span>O crédito paga o relatório. A taxa do cartório sai do saldo que você depositar ou de um Pix no próprio pedido.</span></li>
                <li><strong>Sobrou crédito?</strong><span>Ele passa para o mês seguinte. O que sobrar por mais de um mês vence.</span></li>
                <li><strong>Sem fidelidade</strong><span>Cancele quando quiser em Meu plano. O plano e o crédito seguem até o fim do mês já pago.</span></li>
                <li><strong>Mensalidade</strong><span>No cartão, ela é cobrada sozinha todo mês. No Pix ou boleto, chega uma fatura por e-mail.</span></li>
            </ul>
        </div>
    </section>
@endsection

@push('scripts')
    <script src="{{ MarcaFicha::url('js/ficha-planos.js') }}?v={{ filemtime(public_path('js/ficha-planos.js')) }}" defer></script>
@endpush
