@extends('ficha.layout')
@php use App\Support\Ficha\MarcaFicha; use App\Support\Marca; @endphp

@section('conteudo')
    <header class="fi-faixa">
        <div class="fi-largura">
            <p class="fi-trilha"><a href="{{ MarcaFicha::url('/produtos/'.$produto['slug']) }}">{{ $produto['nome'] }}</a> / Pedir</p>
            <h1>Pedir o relatório</h1>
            <p class="fi-produto__pergunta">O preço aparece antes de você pagar.</p>
        </div>
    </header>
    <section class="fi-secao">
        <div class="fi-largura fi-largura--texto">
            <form class="fi-form" id="ficha-form" data-cotar="{{ MarcaFicha::url('/produtos/'.$produto['slug'].'/cotar') }}" data-pagar="{{ MarcaFicha::url('/produtos/'.$produto['slug'].'/pagar') }}" novalidate>
                <fieldset>
                    <legend>O imóvel</legend>
                    <p class="fi-form__ajuda">Esses números estão na matrícula do imóvel. O vendedor ou a imobiliária tem uma cópia.</p>
                    <div class="fi-form__grade">
                        <label>Número da matrícula<input name="imovel[matricula]" inputmode="numeric" required></label>
                        <label>Número do cartório<input name="imovel[cartorio]" inputmode="numeric" placeholder="Ex.: 2" required></label>
                        <label>Cidade do cartório<input name="imovel[municipio]" required></label>
                        <label>Estado<select name="imovel[uf]" required><option value="">Escolha</option>@foreach ($ufs as $uf)<option>{{ $uf }}</option>@endforeach</select></label>
                    </div>
                </fieldset>
                <fieldset>
                    <legend>IPTU (opcional)</legend>
                    <p class="fi-form__ajuda">Sem esses dados, o relatório sai sem a parte do IPTU. O preço não muda.</p>
                    <div class="fi-form__grade">
                        <label>Cidade atendida<select name="iptu_prefeitura"><option value="">Não incluir</option>@foreach ($cidadesIptu as $c)<option value="{{ $c['valor'] }}">{{ $c['rotulo'] ?? $c['label'] ?? $c['valor'] }}</option>@endforeach</select></label>
                        <label>Inscrição do imóvel, como no carnê<input name="iptu_inscricao"></label>
                    </div>
                </fieldset>
                <fieldset>
                    <legend>{{ $rotuloPessoa }}</legend>
                    <div class="fi-form__grade">
                        <label>Nome completo<input name="vendedor[nome]" required></label>
                        <label>CPF ou CNPJ<input name="vendedor[documento]" required></label>
                        <label>Nascimento (obrigatório para pessoa física)<input type="date" name="vendedor[nascimento]"></label>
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
                    <label class="fi-form__aceite"><input type="checkbox" name="aceite_interesse" value="1"><span>Tenho interesse real na compra deste imóvel e vou usar o relatório só para isso.</span></label>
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
