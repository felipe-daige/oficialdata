@extends('ficha.layout')
@php use App\Support\Ficha\MarcaFicha; use App\Support\Marca; @endphp

@section('conteudo')
    <header class="fi-faixa">
        <div class="fi-largura">
            <p class="fi-trilha"><a href="{{ MarcaFicha::url('/produtos/'.$produto['slug']) }}">{{ $produto['nome'] }}</a> / Pedir</p>
            <h1>Pedir a busca de bens</h1>
            <p class="fi-produto__pergunta">O preço aparece antes de você pagar. Cada estado escolhido é uma pesquisa nos cartórios dele.</p>
        </div>
    </header>
    <section class="fi-secao">
        <div class="fi-largura fi-largura--texto">
            <form class="fi-form" id="ficha-form" data-cotar="{{ MarcaFicha::url('/produtos/'.$produto['slug'].'/cotar') }}" data-pagar="{{ MarcaFicha::url('/produtos/'.$produto['slug'].'/pagar') }}" novalidate>
                <fieldset>
                    <legend>Quem você quer pesquisar</legend>
                    <div class="fi-form__grade">
                        <label>Nome completo<input name="pessoa[nome]" required></label>
                        <label>CPF ou CNPJ<input name="pessoa[documento]" required></label>
                    </div>
                    <label style="margin-top:1rem">Para que você vai usar<textarea name="pessoa[finalidade]" rows="2" minlength="{{ $finalidadeMin }}" required placeholder="Ex.: inventário do meu pai, partilha no divórcio, cobrança de uma dívida"></textarea></label>
                </fieldset>
                <fieldset>
                    <legend>Em quais estados</legend>
                    <p class="fi-form__ajuda">A pesquisa olha os cartórios de cada estado marcado. O valor ao lado é o da pesquisa naquele estado, já com a taxa do cartório.</p>
                    <div class="fi-ufs">
                        @foreach (($precosUf !== [] ? array_keys($precosUf) : $ufs) as $uf)
                            <label class="fi-uf"><input type="checkbox" name="ufs[]" value="{{ $uf }}" @checked(in_array($uf, $ufsEscolhidas, true))><span>{{ $uf }}</span>@isset($precosUf[$uf])<small>R$ {{ number_format((float) (is_array($precosUf[$uf]) ? ($precosUf[$uf]['total'] ?? 0) : $precosUf[$uf]), 2, ',', '.') }}</small>@endisset</label>
                        @endforeach
                    </div>
                </fieldset>
                <p class="fi-form__erro" id="ficha-erro" role="alert" hidden></p>
                <button class="fi-botao" type="button" id="ficha-cotar">Ver o preço</button>

                <div id="ficha-pagamento" hidden>
                    <dl class="fi-preco" aria-live="polite">
                        <div><dt>Relatório</dt><dd id="preco-nosso"></dd></div>
                        <div><dt>Taxa do cartório</dt><dd id="preco-cartorio"></dd></div>
                        <div class="fi-preco__total"><dt>Total</dt><dd id="preco-total"></dd></div>
                        @if ($conta)
                            <div id="preco-pix-linha" hidden><dt>A pagar no Pix</dt><dd id="preco-pix"></dd></div>
                        @endif
                    </dl>
                    @if ($conta)
                        {{-- Logado: o crédito do plano paga o relatório; o cartório sai do saldo ou do Pix. --}}
                        <p class="fi-form__ajuda" id="preco-conta">Pago com o crédito do plano e o saldo da conta {{ $conta->email }}.</p>
                        <p class="fi-form__ajuda" id="preco-falta" hidden>O crédito do plano paga o relatório, e o Pix cobre o que falta. A taxa do cartório nunca sai do crédito.</p>
                    @else
                        <fieldset>
                            <legend>Seus dados</legend>
                            <div class="fi-form__grade">
                                <label>Seu nome<input name="comprador[nome]" autocomplete="name" required></label>
                                <label>Seu e-mail<input type="email" name="comprador[email]" autocomplete="email" required></label>
                                <label>Seu CPF ou CNPJ<input name="comprador[documento]" required></label>
                            </div>
                        </fieldset>
                    @endif
                    <label class="fi-form__aceite"><input type="checkbox" name="aceite_termos" value="1"><span>Li e aceito os <a href="{{ Marca::url('/termos') }}" target="_blank" rel="noopener">termos de uso</a> e a <a href="{{ Marca::url('/privacidade') }}" target="_blank" rel="noopener">política de privacidade</a>.</span></label>
                    <button class="fi-botao" type="submit" id="ficha-pagar">{{ $conta ? 'Pedir o relatório' : 'Gerar o Pix' }}</button>
                </div>
            </form>
        </div>
    </section>
@endsection

@push('scripts')
    <script src="{{ MarcaFicha::url('js/ficha-compra.js') }}?v={{ filemtime(public_path('js/ficha-compra.js')) }}" defer></script>
@endpush
