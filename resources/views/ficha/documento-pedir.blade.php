{{--
    Pedido de documento avulso (matrícula, inteiro teor, pesquisa prévia). Mesma casca e mesmo recibo da nova
    ficha (ficha-compra.js): estimativa pela taxa e pelo cartório do estado, valor exato pela cotação.
--}}
@extends('ficha.layout', $conta ? ['area' => 'nova'] : ['estiloArea' => true])
@php
    use App\Support\Ficha\DocumentosFicha;
    use App\Support\Ficha\MarcaFicha;
    use App\Support\Marca;
    $pessoa = $doc['campos'] === 'pessoa';
    $recibo = ['base' => $estimativa['base'], 'ufs' => $estimativa['ufs'], 'execucao' => $estimativa['execucao'], 'desconto' => $desconto, 'bens' => false,
        'conta' => (bool) $conta, 'credito' => $credito, 'saldo' => $saldo, 'rotulo' => 'Documento', 'campoUf' => $pessoa ? 'uf' : 'imovel[uf]', 'pedir' => 'Pedir o documento'];
    $aVenda = array_filter(DocumentosFicha::todos(), fn ($d) => $d['disponivel']);
@endphp

@section('conteudo')
    @if ($conta)
        <header class="a-cab"><h1>Documento avulso</h1></header>
    @else
        <div class="a a--site"><div class="a-tela">
    @endif
    <form class="a-nova" id="ficha-form" data-cotar="{{ MarcaFicha::url('/documentos/'.$doc['slug'].'/cotar') }}" data-pagar="{{ MarcaFicha::url('/documentos/'.$doc['slug'].'/pagar') }}" data-recibo="{{ json_encode($recibo) }}" novalidate>
        <div>
            @unless ($conta)
                <header class="a-cab"><div><h1>Documento avulso</h1><p>O preço exato aparece antes de você pagar.</p></div></header>
            @endunless
            <nav class="a-tipos" aria-label="Qual documento">
                @foreach ($aVenda as $d)
                    <a href="{{ MarcaFicha::url('/documentos/'.$d['slug'].'/pedir') }}" @if ($d['slug'] === $doc['slug']) aria-current="page" @endif><strong>{{ $d['nome'] }}</strong><span>{{ $d['prazo'] }}</span></a>
                @endforeach
            </nav>

            <section class="a-bloco">
                <h2>{{ $doc['nome'] }}</h2>
                <p>{{ $doc['descricao'] }}</p>
            </section>

            @if (! $pessoa)
                <section class="a-bloco">
                    <h2>O imóvel</h2>
                    <p>Os números estão na matrícula. O dono ou a imobiliária tem uma cópia.</p>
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
            @else
                <section class="a-bloco">
                    <h2>Quem você procura</h2>
                    <div class="a-grade">
                        <label class="a-campo">Nome completo<input name="pessoa[nome]" required></label>
                        <label class="a-campo">CPF ou CNPJ<input name="pessoa[documento]" required></label>
                        <label class="a-campo">Estado<select name="uf" required><option value="">Escolha</option>@foreach (array_keys($estimativa['ufs']) as $uf)<option @selected($uf === $ufInicial)>{{ $uf }}</option>@endforeach</select></label>
                    </div>
                    <label class="a-campo">Para que vai usar<textarea name="pessoa[finalidade]" rows="2" minlength="{{ $finalidadeMin }}" required placeholder="Ex.: inventário, partilha no divórcio, cobrança de uma dívida"></textarea></label>
                </section>
            @endif
        </div>

        <aside class="a-recibo">
            <p class="a-recibo__topo"><strong>Resumo</strong><span id="recibo-situacao">Estimativa</span></p>
            <dl id="recibo-linhas" aria-live="polite"></dl>
            <p class="a-erro" id="ficha-erro" role="alert" hidden></p>
            <div class="a-recibo__pagar" id="ficha-pagamento" data-pos-cotacao hidden>
                @unless ($conta)
                    <p class="a-fina">Seus dados, para mandar o Pix e avisar quando o documento ficar pronto.</p>
                    <label class="a-campo">Seu nome<input name="comprador[nome]" autocomplete="name" required></label>
                    <label class="a-campo">Seu e-mail<input type="email" name="comprador[email]" autocomplete="email" required></label>
                    <label class="a-campo">Seu CPF ou CNPJ<input name="comprador[documento]" required></label>
                @endunless
                @if ($pedeSolicitante)
                    <p class="a-fina">O cartório registra quem pede o documento.</p>
                    <label class="a-campo">Seu nome<input name="solicitante[nome]" autocomplete="name" required></label>
                    <label class="a-campo">Seu CPF ou CNPJ<input name="solicitante[documento]" required></label>
                @endif
                <label class="a-aceite"><input type="checkbox" name="aceite_termos" value="1"><span>Li e aceito os <a href="{{ Marca::url('/termos') }}" target="_blank" rel="noopener">termos de uso</a> e a <a href="{{ Marca::url('/privacidade') }}" target="_blank" rel="noopener">política de privacidade</a>.</span></label>
            </div>
            <button class="a-btn a-btn--cheio" type="button" id="ficha-cotar">Ver o valor exato</button>
            <button class="a-btn a-btn--cheio" type="submit" id="ficha-pagar" hidden>{{ $conta ? 'Pedir o documento' : 'Gerar o Pix' }}</button>
            <p class="a-fina" id="recibo-nota">O valor exato vem do cartório antes de você pagar.</p>
        </aside>
    </form>
    @unless ($conta)</div></div>@endunless
@endsection

@push('scripts')
    <script src="{{ MarcaFicha::url('js/ficha-compra.js') }}?v={{ filemtime(public_path('js/ficha-compra.js')) }}" defer></script>
@endpush
