{{--
    Pedido de documento avulso (matrícula, inteiro teor, pesquisa prévia). Mesma casca e mesmo recibo da nova
    ficha (ficha-compra.js): estimativa pela taxa e pelo cartório do estado, valor exato pela cotação.
--}}
@extends('ficha.layout', $conta ? ['area' => 'documentos'] : ['estiloArea' => true])
@php
    use App\Support\Ficha\DocumentosFicha;
    use App\Support\Ficha\MarcaFicha;
    $pessoa = $doc['campos'] === 'pessoa';
    $certidao = $doc['campos'] === 'certidao';
    $qualificada = $doc['campos'] === 'qualificada';
    // Certidão por tipo e pesquisa qualificada: sem estimativa do cartório (o robô cota os cartórios escolhidos).
    $recibo = ['base' => $estimativa['base'], 'ufs' => $estimativa['ufs'], 'execucao' => $estimativa['execucao'], 'desconto' => $desconto, 'bens' => false,
        'conta' => (bool) $conta, 'credito' => $credito, 'saldo' => $saldo, 'rotulo' => 'Documento', 'pedir' => 'Pedir o documento',
        'campoUf' => $pessoa || $qualificada ? 'uf' : ($certidao ? 'certidao[uf]' : 'imovel[uf]'), 'semEstimativa' => $certidao || $qualificada || $orcamento,
        'orcamento' => $orcamento, 'textoCartorio' => $orcamento ? 'O cartório informa o valor' : ($qualificada ? 'Cotado nos cartórios escolhidos' : null),
        'rotuloCartorio' => $qualificada ? 'Valor dos cartórios' : null];
    $pagar = $orcamento ? '/documentos/'.$doc['slug'].'/orcamento' : '/documentos/'.$doc['slug'].'/pagar';
    // A navegação mostra a mesma família: os documentos da matrícula ou as certidões por tipo.
    $aVenda = array_filter(DocumentosFicha::todos(), fn ($d) => $d['disponivel'] && ($d['campos'] === 'certidao') === $certidao);
@endphp

@section('conteudo')
    @if ($conta)
        <header class="a-cab"><h1>Documento avulso</h1></header>
    @else
        <div class="a a--site"><div class="a-tela">
    @endif
    <form class="a-nova" id="ficha-form" data-cotar="{{ MarcaFicha::url('/documentos/'.$doc['slug'].'/cotar') }}" data-pagar="{{ MarcaFicha::url($pagar) }}" @if ($orcamento) data-orcamento="1" @endif data-recibo="{{ json_encode($recibo) }}" novalidate>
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

            @if ($certidao)
                <section class="a-bloco" id="ficha-certidao" data-cartorios="{{ MarcaFicha::url('/documentos/cartorios/') }}" data-catalogo="{{ json_encode($catalogo) }}">
                    <h2>O cartório</h2>
                    <p>A certidão sai do cartório de registro de imóveis da cidade do imóvel.</p>
                    <div class="a-grade">
                        <label class="a-campo">Estado<select name="certidao[uf]" required><option value="">Escolha</option>@foreach ($ufsCartorio as $uf)<option @selected($uf === $ufInicial)>{{ $uf }}</option>@endforeach</select></label>
                        <label class="a-campo">Cidade<select name="certidao[municipio]" required disabled><option value="">Escolha o estado primeiro</option></select></label>
                        <label class="a-campo">Cartório<select name="certidao[cartorio]" required disabled><option value="">Escolha a cidade primeiro</option></select></label>
                    </div>
                </section>
                <section class="a-bloco">
                    <h2>A certidão</h2>
                    <div class="a-grade">
                        @if (count($catalogo) === 1)
                            <input type="hidden" name="certidao[chave]" value="{{ array_key_first($catalogo) }}">
                        @else
                            <label class="a-campo">Qual certidão<select name="certidao[chave]" required><option value="">Escolha</option>@foreach ($catalogo as $chave => $c)<option value="{{ $chave }}">{{ $c['nome'] }}</option>@endforeach</select></label>
                        @endif
                        <label class="a-campo">Como pedir<select name="certidao[pedido_por]" required>@if (count($catalogo) === 1)@foreach (reset($catalogo)['pedidos'] as $pp => $pedido)<option value="{{ $pp }}">{{ $pedido['rotulo'] }}</option>@endforeach @else<option value="">Escolha a certidão primeiro</option>@endif</select></label>
                        <label class="a-campo">Para que é a certidão<select name="certidao[finalidade]">
                            <option value="2" selected>Conferir a situação jurídica do imóvel</option>
                            <option value="1">Avaliação de crédito</option>
                            <option value="3">Processo na Justiça</option>
                            <option value="4">Sou dono ou tenho direito sobre o imóvel</option>
                            <option value="5">Prefiro não dizer</option>
                        </select></label>
                    </div>
                    <div class="a-grade" id="certidao-campos">
                        @if (count($catalogo) === 1)
                            @foreach (reset(reset($catalogo)['pedidos'])['campos'] as $campo)
                                <label class="a-campo">{{ $campo['rotulo'] }}<input name="certidao[campos][{{ $campo['campo'] }}]" @if ($campo['obrigatorio']) required @endif></label>
                            @endforeach
                        @endif
                    </div>
                    <input type="hidden" name="cotacao" value="">
                </section>
            @elseif ($qualificada)
                <section class="a-bloco">
                    <h2>Quem você procura</h2>
                    <div class="a-grade">
                        <label class="a-campo">Nome completo<input name="pessoa[nome]" required></label>
                        <label class="a-campo">CPF ou CNPJ<input name="pessoa[documento]" required></label>
                    </div>
                    <label class="a-campo">Para que vai usar<textarea name="pessoa[finalidade]" rows="2" minlength="{{ $finalidadeMin }}" required placeholder="Ex.: inventário, partilha no divórcio, cobrança de uma dívida"></textarea></label>
                </section>
                <section class="a-bloco" id="ficha-qualificada" data-cartorios="{{ MarcaFicha::url('/documentos/cartorios/') }}">
                    <h2>Os cartórios</h2>
                    <p>Cada cartório de registro de imóveis confirma se há imóvel no nome da pessoa. Até 30 cartórios por pedido; cada um cobra a sua parte.</p>
                    <div class="a-grade">
                        <label class="a-campo">Estado<select name="uf" required><option value="">Escolha</option>@foreach ($ufsCartorio as $uf)<option @selected($uf === $ufInicial)>{{ $uf }}</option>@endforeach</select></label>
                        <label class="a-campo">Cidade<select name="qualificada[municipio]" required disabled><option value="">Escolha o estado primeiro</option></select></label>
                    </div>
                    <div id="qualificada-cartorios" hidden>
                        <p class="a-cartorios__topo"><strong>Quais cartórios</strong><button class="a-link" type="button" id="qualificada-todos">Marcar todos</button></p>
                        <div class="a-cartorios" id="qualificada-lista"></div>
                    </div>
                </section>
            @elseif (! $pessoa)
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
                    <p class="a-fina">{{ $orcamento ? 'Seus dados, para avisar quando o cartório informar o valor.' : 'Seus dados, para mandar o Pix e avisar quando o documento ficar pronto.' }}</p>
                    <label class="a-campo">Seu nome<input name="comprador[nome]" autocomplete="name" required></label>
                    <label class="a-campo">Seu e-mail<input type="email" name="comprador[email]" autocomplete="email" required></label>
                    <label class="a-campo">Seu CPF ou CNPJ<input name="comprador[documento]" required></label>
                @endunless
                @if ($pedeSolicitante)
                    <p class="a-fina">O cartório registra quem pede o documento.</p>
                    <label class="a-campo">Seu nome<input name="solicitante[nome]" autocomplete="name" required></label>
                    <label class="a-campo">Seu CPF ou CNPJ<input name="solicitante[documento]" required></label>
                @endif
                <label class="a-aceite"><input type="checkbox" name="aceite_termos" value="1"><span>Li e aceito os <a href="{{ MarcaFicha::urlOficialData('/termos') }}" target="_blank" rel="noopener">termos de uso</a> e a <a href="{{ MarcaFicha::urlOficialData('/privacidade') }}" target="_blank" rel="noopener">política de privacidade</a>.</span></label>
            </div>
            <button class="a-btn a-btn--cheio" type="button" id="ficha-cotar">Ver o valor exato</button>
            <button class="a-btn a-btn--cheio" type="submit" id="ficha-pagar" hidden>{{ $orcamento ? 'Pedir o orçamento (grátis)' : ($conta ? 'Pedir o documento' : 'Gerar o Pix') }}</button>
            <p class="a-fina" id="recibo-nota">{{ $orcamento ? 'O cartório informa o valor em até 3 dias úteis. Nada é cobrado antes da sua aprovação.' : 'O valor exato vem do cartório antes de você pagar.' }}</p>
        </aside>
    </form>
    @unless ($conta)</div></div>@endunless
@endsection

@push('scripts')
    <script src="{{ MarcaFicha::url('js/ficha-compra.js') }}?v={{ filemtime(public_path('js/ficha-compra.js')) }}" defer></script>
    @if ($certidao)
        <script src="{{ MarcaFicha::url('js/ficha-certidao.js') }}?v={{ filemtime(public_path('js/ficha-certidao.js')) }}" defer></script>
    @endif
    @if ($qualificada)
        <script src="{{ MarcaFicha::url('js/ficha-qualificada.js') }}?v={{ filemtime(public_path('js/ficha-qualificada.js')) }}" defer></script>
    @endif
@endpush
