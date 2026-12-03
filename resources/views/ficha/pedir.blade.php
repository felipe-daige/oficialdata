{{--
    Nova ficha. Logado: dentro da área, com crédito e saldo no recibo. Sem conta: no site, com os
    dados do comprador. O recibo começa como estimativa (preço de vitrine) e vira valor exato depois
    da cotação, que consulta o cartório. Quem cobra é sempre o servidor (ficha-compra.js).
--}}
@extends('ficha.layout', $conta ? ['area' => 'nova'] : ['estiloArea' => true])
@php
    use App\Support\Ficha\MarcaFicha;
    use App\Support\Ficha\PrecosVitrine;
    use App\Support\Marca;
    $slug = $produto['slug'];
    $tipos = [['posso-comprar', 'Posso comprar?', 'Antes de dar o sinal'], ['pronto-para-anunciar', 'Pronto para anunciar', 'Antes de pôr à venda'], ['imoveis-da-pessoa', 'Quais imóveis essa pessoa tem?', 'Por CPF ou CNPJ']];
    // Só um estado vindo da vitrine vale para a matrícula; dois ou mais é endereço montado à mão.
    $ufInicial = count($ufsEscolhidas) === 1 ? $ufsEscolhidas[0] : '';
    $recibo = ['base' => $preco['base'], 'ufs' => $preco['ufs'], 'desconto' => $desconto, 'bens' => $bens, 'conta' => (bool) $conta, 'credito' => $credito, 'saldo' => $saldo];
@endphp

@section('conteudo')
    @unless ($conta)<div class="a a--site"><div class="a-tela">@endunless
    <form class="a-nova" id="ficha-form" data-cotar="{{ MarcaFicha::url('/produtos/'.$slug.'/cotar') }}" data-pagar="{{ MarcaFicha::url('/produtos/'.$slug.'/pagar') }}" data-recibo="{{ json_encode($recibo) }}" novalidate>
        <div>
            <div class="a-cab"><div><h1>Nova ficha</h1>@unless ($conta)<p>O preço exato aparece antes de você pagar.</p>@endunless</div></div>
            <nav class="a-tipos" aria-label="Qual ficha">
                @foreach ($tipos as [$s, $nome, $texto])
                    <a href="{{ MarcaFicha::url('/produtos/'.$s.'/pedir') }}" @if ($s === $slug) aria-current="page" @endif><strong>{{ $nome }}</strong><span>{{ $texto }}</span></a>
                @endforeach
            </nav>

            @if (! $bens)
                <section class="a-bloco">
                    <h2>O imóvel</h2>
                    <p>Os números estão na matrícula. O vendedor ou a imobiliária tem uma cópia.</p>
                    <div class="a-aovivo">
                        <div>
                            <label class="a-campo">Número da matrícula<input name="imovel[matricula]" inputmode="numeric" data-doc="mat" required></label>
                            <label class="a-campo">Número do cartório<input name="imovel[cartorio]" inputmode="numeric" placeholder="Ex.: 2" data-doc="cart" required></label>
                            <label class="a-campo">Cidade do cartório<input name="imovel[municipio]" data-doc="cid" required></label>
                            <label class="a-campo">Estado<select name="imovel[uf]" data-doc="uf" required><option value="">Escolha</option>@foreach ($ufs as $uf)<option @selected($uf === $ufInicial)>{{ $uf }}</option>@endforeach</select></label>
                        </div>
                        <figure class="a-doc" aria-hidden="true">
                            <div class="a-datilo">
                                <p><span data-doc-alvo="cart" data-vazio="__º">__º</span> REGISTRO DE IMÓVEIS</p>
                                <p>DE <span data-doc-alvo="cid" data-vazio="__________">__________</span>, <span data-doc-alvo="uf" data-vazio="__">{{ $ufInicial ?: '__' }}</span></p>
                                <p class="a-doc__livro">LIVRO 2, REGISTRO GERAL</p>
                                <p>MATRÍCULA <span data-doc-alvo="mat" data-vazio="________">________</span></p>
                                <p class="a-doc__corpo">IMÓVEL: um apartamento, no andar tal do edifício tal, situado na rua...</p>
                            </div>
                            <figcaption>O topo da matrícula costuma ser assim. O campo que você preenche acende aqui.</figcaption>
                        </figure>
                    </div>
                </section>
                <section class="a-bloco">
                    <h2>{{ $rotuloPessoa }}</h2>
                    <div class="a-grade">
                        <label class="a-campo">Nome completo<input name="vendedor[nome]" required></label>
                        <label class="a-campo">CPF ou CNPJ<input name="vendedor[documento]" required></label>
                        <label class="a-campo">Nascimento, se pessoa física<input type="date" name="vendedor[nascimento]"></label>
                    </div>
                </section>
                <details class="a-bloco a-bloco--fecha">
                    <summary><h2>Incluir o IPTU</h2><span>Opcional, não muda o preço</span></summary>
                    <div class="a-grade">
                        <label class="a-campo">Cidade atendida<select name="iptu_prefeitura"><option value="">Não incluir</option>@foreach ($cidadesIptu as $c)<option value="{{ $c['valor'] }}">{{ $c['rotulo'] ?? $c['label'] ?? $c['valor'] }}</option>@endforeach</select></label>
                        <label class="a-campo">Inscrição do imóvel, como no carnê<input name="iptu_inscricao"></label>
                    </div>
                </details>
            @else
                <section class="a-bloco">
                    <h2>Quem você procura</h2>
                    <div class="a-grade">
                        <label class="a-campo">Nome completo<input name="pessoa[nome]" required></label>
                        <label class="a-campo">CPF ou CNPJ<input name="pessoa[documento]" required></label>
                    </div>
                    <label class="a-campo">Para que vai usar<textarea name="pessoa[finalidade]" rows="2" minlength="{{ $finalidadeMin }}" required placeholder="Ex.: inventário, partilha no divórcio, cobrança de uma dívida"></textarea></label>
                </section>
                <section class="a-bloco">
                    <h2>Em quais estados</h2>
                    <p>Cada valor já soma a busca e a taxa do cartório.</p>
                    <div class="a-ufs">
                        @foreach (($preco['ufs'] !== [] ? array_keys($preco['ufs']) : $ufs) as $uf)
                            <label><input type="checkbox" name="ufs[]" value="{{ $uf }}" @checked(in_array($uf, $ufsEscolhidas, true))><strong>{{ $uf }}</strong>@isset($preco['ufs'][$uf]){{ PrecosVitrine::brl($preco['ufs'][$uf]['busca'] + $preco['ufs'][$uf]['taxa']) }}@endisset</label>
                        @endforeach
                    </div>
                </section>
            @endif

            @unless ($conta)
                <section class="a-bloco" data-pos-cotacao hidden>
                    <h2>Seus dados</h2>
                    <p>Para mandar o Pix e avisar quando a ficha ficar pronta.</p>
                    <div class="a-grade">
                        <label class="a-campo">Seu nome<input name="comprador[nome]" autocomplete="name" required></label>
                        <label class="a-campo">Seu e-mail<input type="email" name="comprador[email]" autocomplete="email" required></label>
                        <label class="a-campo">Seu CPF ou CNPJ<input name="comprador[documento]" required></label>
                    </div>
                </section>
            @endunless
        </div>

        <aside class="a-recibo" aria-live="polite">
            <p class="a-recibo__topo"><strong>Resumo</strong><span id="recibo-situacao">Estimativa</span></p>
            <dl id="recibo-linhas"></dl>
            <p class="a-erro" id="ficha-erro" role="alert" hidden></p>
            <div id="ficha-pagamento" data-pos-cotacao hidden>
                @unless ($bens)
                    <label class="a-aceite"><input type="checkbox" name="aceite_interesse" value="1"><span>{{ $textoInteresse }}</span></label>
                @endunless
                <label class="a-aceite"><input type="checkbox" name="aceite_termos" value="1"><span>Li e aceito os <a href="{{ Marca::url('/termos') }}" target="_blank" rel="noopener">termos de uso</a> e a <a href="{{ Marca::url('/privacidade') }}" target="_blank" rel="noopener">política de privacidade</a>.</span></label>
            </div>
            <button class="a-btn a-btn--cheio" type="button" id="ficha-cotar">Ver o valor exato</button>
            <button class="a-btn a-btn--cheio" type="submit" id="ficha-pagar" hidden>{{ $conta ? 'Pedir a ficha' : 'Gerar o Pix' }}</button>
            <p class="a-fina" id="recibo-nota">O valor exato vem do cartório antes de você pagar.</p>
        </aside>
    </form>
    @unless ($conta)</div></div>@endunless
@endsection

@push('scripts')
    <script src="{{ MarcaFicha::url('js/ficha-compra.js') }}?v={{ filemtime(public_path('js/ficha-compra.js')) }}" defer></script>
@endpush
