{{--
    Nova ficha. Logado: dentro da área, com crédito e saldo no recibo. Sem conta: no site, com os
    dados do comprador. O recibo começa como estimativa (preço de vitrine) e vira valor exato depois
    da cotação, que consulta o cartório. Quem cobra é sempre o servidor (ficha-compra.js).
--}}
@extends('ficha.layout', $conta ? ['area' => 'nova'] : ['estiloArea' => true])
@php
    use App\Support\Ficha\MarcaFicha;
    use App\Support\Ficha\PrecosVitrine;
    $painel = $conta && request()->boolean('painel');
    $slug = $produto['slug'];
    // Os relatórios à venda, na ordem do catálogo (ProdutosFicha): relatório novo entra aqui sozinho.
    $tipos = array_values(array_map(fn ($p) => [$p['slug'], $p['nome'], $p['curto']],
        array_filter(\App\Support\Ficha\ProdutosFicha::todos(), fn ($p) => $p['disponivel'])));
    // Só um estado vindo da vitrine vale para a matrícula; dois ou mais é endereço montado à mão.
    $ufInicial = count($ufsEscolhidas) === 1 ? $ufsEscolhidas[0] : '';
    $recibo = ['base' => $preco['base'], 'ufs' => $preco['ufs'], 'desconto' => $desconto, 'bens' => $bens, 'conta' => (bool) $conta, 'credito' => $credito, 'saldo' => $saldo]
        + ($locacao ? ['locacao' => true, 'fiador' => $preco['fiador']] : [])
        + ($escritura ? ['kit' => true, 'extra' => $preco['extra'], 'rotulo' => 'Kit da escritura', 'pedir' => 'Pedir o kit'] : [])
        + ($vigia ? ['kit' => true, 'extra' => $preco['extra'], 'rotulo' => 'Vigia até a escritura', 'pedir' => 'Pedir o vigia',
            'rotuloCartorio' => 'Matrícula no início e na véspera'] : []);
    // Kit: só um estado aceso vale como escolha inicial; os acesos viram atalhos ao lado do mapa.
    $acesas = array_keys(array_filter($mapaEscritura, fn ($u) => (bool) ($u['acesa'] ?? false)));
    $ufKit = in_array($ufInicial, $acesas, true) ? $ufInicial : '';
    // Vigia: o mesmo mapa do kit, com o que é acompanhado em cada estado aceso.
    $vigiaVem = ['Matrícula no início e na véspera da escritura', 'Processos no Tribunal de Justiça e na Justiça Federal', 'Protestos em todo o país'];
    $mapaVigiaTela = array_map(fn ($u) => ['acesa' => (bool) ($u['acesa'] ?? false), 'vem' => ($u['acesa'] ?? false) ? $vigiaVem : [], 'nao_vem_agora' => []], $mapaVigia ?? []);
    $acesasVigia = array_keys(array_filter($mapaVigiaTela, fn ($u) => $u['acesa']));
    $ufVigia = in_array($ufInicial, $acesasVigia, true) ? $ufInicial : '';
@endphp

@section('conteudo')
    @if ($painel)
        <div class="a pedido-incorporado">
    @elseif ($conta)
        <header class="a-cab"><h1>Nova ficha</h1></header>
    @else
        <div class="a a--site"><div class="a-tela">
    @endif
    <form class="a-nova" id="ficha-form" data-cotar="{{ MarcaFicha::url('/produtos/'.$slug.'/cotar') }}" data-pagar="{{ MarcaFicha::url('/produtos/'.$slug.'/pagar') }}" data-recibo="{{ json_encode($recibo) }}" novalidate>
        @include('ficha.partials.origem-campo')
        <div>
            @unless ($conta)
                <header class="a-cab"><div><h1>Nova ficha</h1><p>O preço exato aparece antes de você pagar.</p></div></header>
            @endunless
            <nav class="a-tipos" aria-label="Qual ficha">
                @foreach ($tipos as [$s, $nome, $texto])
                    <a href="{{ MarcaFicha::url(($conta ? '/app/relatorios/' : '/produtos/').$s.'/pedir') }}{{ $painel ? '?painel=1' : '' }}" @if ($s === $slug) aria-current="page" @endif><strong>{{ $nome }}</strong><span>{{ $texto }}</span></a>
                @endforeach
            </nav>

            @if ($locacao)
                <section class="a-bloco">
                    <h2>O inquilino</h2>
                    <div class="a-grade">
                        <label class="a-campo">Nome completo<input name="pessoa[nome]" data-mascara="nome" autocomplete="off" required></label>
                        <label class="a-campo">CPF ou CNPJ<input name="pessoa[documento]" data-mascara="documento" autocomplete="off" required></label>
                        <label class="a-campo">Estado do imóvel alugado<select name="uf" required><option value="">Escolha</option>@foreach ($ufs as $uf)<option @selected($uf === $ufInicial)>{{ $uf }}</option>@endforeach</select></label>
                        <label class="a-campo">Aluguel mensal, em reais<input name="aluguel" data-mascara="moeda" inputmode="decimal" placeholder="Ex.: 2.500,00" required></label>
                    </div>
                </section>
                <details class="a-bloco a-bloco--fecha" id="ficha-fiador">
                    <summary><h2>Fiador (opcional)</h2><span>+ {{ PrecosVitrine::brl($preco['fiador']) }} e o emolumento</span></summary>
                    <p>Conferimos o fiador como o inquilino e lemos a matrícula do imóvel que ele oferece como garantia. Se ele for casado, dizemos se o cônjuge precisa assinar a fiança, e consultamos o cônjuge e os outros donos do imóvel.</p>
                    <div class="a-grade">
                        <label class="a-campo">Nome completo<input name="fiador[nome]" data-mascara="nome" autocomplete="off"></label>
                        <label class="a-campo">CPF ou CNPJ<input name="fiador[documento]" data-mascara="documento" autocomplete="off"></label>
                        <label class="a-campo">Nascimento, se pessoa física<input type="date" name="fiador[nascimento]" min="1900-01-01" max="{{ now('America/Sao_Paulo')->subDay()->toDateString() }}"></label>
                    </div>
                    <h3>O imóvel do fiador</h3>
                    <div class="a-grade">
                        @include('ficha.partials.imovel-campos', ['prefixo' => 'fiador[imovel]', 'ufInicial' => ''])
                    </div>
                </details>
            @elseif ($vigia)
                <section class="a-bloco">
                    <h2>Em qual estado fica o imóvel</h2>
                    <p>Nos estados acesos acompanhamos a matrícula, os processos e os protestos. Os outros acendem quando passarmos a consultar os tribunais de lá.</p>
                    <div class="a-kit-mapa">
                        @include('ficha.partials.mapa-escritura', ['mapa' => $mapaVigiaTela, 'ufInicial' => $ufVigia])
                        <div class="a-kit-uf" aria-live="polite">
                            @if ($acesasVigia !== [])
                                <div class="a-ufs a-kit-ufs" role="group" aria-label="Estados atendidos hoje">
                                    @foreach ($acesasVigia as $uf)<button type="button" data-kit-escolher="{{ $uf }}" aria-pressed="{{ $uf === $ufVigia ? 'true' : 'false' }}"><strong>{{ $uf }}</strong></button>@endforeach
                                </div>
                            @else
                                <p class="a-fina">Nenhum estado aceso agora. Volte em breve.</p>
                            @endif
                            <p class="a-fina" data-kit-vazio @if ($ufVigia !== '') hidden @endif>Escolha um estado aceso para ver o que acompanhamos.</p>
                            <div class="a-kit-uf__lista" data-kit-lista @if ($ufVigia === '') hidden @endif>
                                <h3 data-kit-titulo>{{ $ufVigia !== '' ? 'Imóvel em '.$ufVigia : '' }}</h3>
                                <p class="a-kit-uf__rot">Acompanhamos</p>
                                <ul class="a-kit-uf__vem" data-kit-vem>@foreach ($mapaVigiaTela[$ufVigia]['vem'] ?? [] as $item)<li>{{ $item }}</li>@endforeach</ul>
                                <p class="a-kit-uf__rot" data-kit-nao-rot hidden>Ainda não</p>
                                <ul class="a-kit-uf__nao" data-kit-nao></ul>
                            </div>
                        </div>
                    </div>
                    <input type="hidden" name="imovel[uf]" value="{{ $ufVigia }}">
                </section>
                <section class="a-bloco">
                    <h2>O imóvel</h2>
                    <p>Os números estão na matrícula. O vendedor ou a imobiliária tem uma cópia.</p>
                    <div class="a-grade">
                        @include('ficha.partials.imovel-campos', ['prefixo' => 'imovel', 'semUf' => true])
                    </div>
                </section>
                <section class="a-bloco" data-kit-vendedores data-max="4">
                    <h2>Quem está vendendo</h2>
                    <p>Casado ou em união estável? Inclua o cônjuge como outro vendedor. Acompanhamos cada um pelo CPF ou CNPJ.</p>
                    <div data-kit-lista-vendedores>
                        <fieldset class="a-vendedor" data-vendedor>
                            <legend>Vendedor <span data-n>1</span></legend>
                            <div class="a-grade">
                                <label class="a-campo">Nome completo<input name="vendedores[0][nome]" data-mascara="nome" autocomplete="off" required></label>
                                <label class="a-campo">CPF ou CNPJ<input name="vendedores[0][documento]" data-mascara="documento" autocomplete="off" required></label>
                            </div>
                            <button type="button" class="a-link" data-remover hidden>Remover este vendedor</button>
                        </fieldset>
                    </div>
                    <button type="button" class="a-btn a-btn--linha" data-kit-mais>+ Outro vendedor, {{ PrecosVitrine::brl($preco['extra']) }}</button>
                </section>
                <section class="a-bloco">
                    <h2>A escritura</h2>
                    <p>Acompanhamos até a data marcada, por até 60 dias. Na véspera conferimos a matrícula de novo e mandamos o relatório final.</p>
                    <div class="a-grade">
                        <label class="a-campo">Data da escritura<input type="date" name="escritura_em" min="{{ $limitesVigia['min']->format('Y-m-d') }}" max="{{ $limitesVigia['max']->format('Y-m-d') }}" required></label>
                        <label class="a-campo">Celular para o aviso no WhatsApp, opcional<input type="tel" name="aviso[telefone]" data-mascara="telefone" autocomplete="tel" inputmode="tel" value="{{ $conta?->telefone }}"></label>
                    </div>
                    <p class="a-fina">O aviso chega do WhatsApp da OficialData, a empresa responsável pela Ficha do Imóvel. Por e-mail, chega sempre.</p>
                </section>
            @elseif ($escritura)
                <section class="a-bloco">
                    <h2>Em qual estado fica o imóvel</h2>
                    <p>Nos estados acesos o kit sai completo. Os outros acendem quando passarmos a emitir os documentos de lá.</p>
                    <div class="a-kit-mapa">
                        @include('ficha.partials.mapa-escritura', ['mapa' => $mapaEscritura, 'ufInicial' => $ufKit])
                        <div class="a-kit-uf" aria-live="polite">
                            @if ($acesas !== [])
                                <div class="a-ufs a-kit-ufs" role="group" aria-label="Estados atendidos hoje">
                                    @foreach ($acesas as $uf)<button type="button" data-kit-escolher="{{ $uf }}" aria-pressed="{{ $uf === $ufKit ? 'true' : 'false' }}"><strong>{{ $uf }}</strong></button>@endforeach
                                </div>
                            @else
                                <p class="a-fina">Nenhum estado aceso agora. Volte em breve.</p>
                            @endif
                            <p class="a-fina" data-kit-vazio @if ($ufKit !== '') hidden @endif>Escolha um estado aceso para ver o que vem no kit.</p>
                            <div class="a-kit-uf__lista" data-kit-lista @if ($ufKit === '') hidden @endif>
                                <h3 data-kit-titulo>{{ $ufKit !== '' ? 'Imóvel em '.$ufKit : '' }}</h3>
                                <p class="a-kit-uf__rot">Vem no kit</p>
                                <ul class="a-kit-uf__vem" data-kit-vem>@foreach ($mapaEscritura[$ufKit]['vem'] ?? [] as $item)<li>{{ $item }}</li>@endforeach</ul>
                                <p class="a-kit-uf__rot" data-kit-nao-rot>Ainda não vem</p>
                                <ul class="a-kit-uf__nao" data-kit-nao>@foreach ($mapaEscritura[$ufKit]['nao_vem_agora'] ?? [] as $item)<li>{{ $item }}</li>@endforeach</ul>
                            </div>
                        </div>
                    </div>
                    <input type="hidden" name="imovel[uf]" value="{{ $ufKit }}">
                </section>
                <section class="a-bloco">
                    <h2>O imóvel</h2>
                    <p>Os números estão na matrícula. O vendedor ou a imobiliária tem uma cópia.</p>
                    <div class="a-grade">
                        @include('ficha.partials.imovel-campos', ['prefixo' => 'imovel', 'semUf' => true])
                    </div>
                </section>
                <section class="a-bloco" data-kit-vendedores data-max="4">
                    <h2>Quem está vendendo</h2>
                    <p>Casado ou em união estável? Inclua o cônjuge como outro vendedor. As certidões saem no nome e no CPF de cada um.</p>
                    <div data-kit-lista-vendedores>
                        <fieldset class="a-vendedor" data-vendedor>
                            <legend>Vendedor <span data-n>1</span></legend>
                            <div class="a-grade">
                                <label class="a-campo">Nome completo<input name="vendedores[0][nome]" data-mascara="nome" autocomplete="off" required></label>
                                <label class="a-campo">CPF ou CNPJ<input name="vendedores[0][documento]" data-mascara="documento" autocomplete="off" required></label>
                                <label class="a-campo">Nascimento, se pessoa física<input type="date" name="vendedores[0][nascimento]" min="1900-01-01" max="{{ now('America/Sao_Paulo')->subDay()->toDateString() }}"></label>
                                <label class="a-campo">Mora em outro estado?<select name="vendedores[0][uf]"><option value="">Não</option>@foreach ($ufs as $uf)<option>{{ $uf }}</option>@endforeach</select></label>
                            </div>
                            <button type="button" class="a-link" data-remover hidden>Remover este vendedor</button>
                        </fieldset>
                    </div>
                    <button type="button" class="a-btn a-btn--linha" data-kit-mais>+ Outro vendedor, {{ PrecosVitrine::brl($preco['extra']) }}</button>
                </section>
                <details class="a-bloco a-bloco--fecha">
                    <summary><h2>Incluir o IPTU</h2><span>Opcional, não muda o preço</span></summary>
                    <div class="a-grade">
                        <label class="a-campo">Cidade atendida<select name="iptu_prefeitura"><option value="">Não incluir</option>@foreach ($cidadesIptu as $c)<option value="{{ $c['valor'] }}">{{ $c['rotulo'] ?? $c['label'] ?? $c['valor'] }}</option>@endforeach</select></label>
                        <label class="a-campo">Inscrição do imóvel, como no carnê<input name="iptu_inscricao"></label>
                    </div>
                </details>
            @elseif (! $bens)
                <section class="a-bloco">
                    <h2>O imóvel</h2>
                    <p>Os números estão na matrícula. O vendedor ou a imobiliária tem uma cópia.</p>
                    <div class="a-aovivo">
                        <div>
                            @include('ficha.partials.imovel-campos', ['prefixo' => 'imovel', 'aovivo' => true])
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
                    @if ($daPessoa ?? null)@include('ficha.partials.pessoa-escolhida', ['campo' => 'vendedor'])@endif
                    <div class="a-grade">
                        @unless ($daPessoa ?? null)
                            <label class="a-campo">Nome completo<input name="vendedor[nome]" data-mascara="nome" required></label>
                            <label class="a-campo">CPF ou CNPJ<input name="vendedor[documento]" data-mascara="documento" required></label>
                        @endunless
                        <label class="a-campo">Nascimento, se pessoa física<input type="date" name="vendedor[nascimento]" value="{{ $daPessoa['nascimento'] ?? '' }}" min="1900-01-01" max="{{ now('America/Sao_Paulo')->subDay()->toDateString() }}"></label>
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
                        <label class="a-campo">Nome completo<input name="pessoa[nome]" data-mascara="nome" required></label>
                        <label class="a-campo">CPF ou CNPJ<input name="pessoa[documento]" data-mascara="documento" required></label>
                    </div>
                    <label class="a-campo">Motivo do pedido<textarea name="pessoa[finalidade]" rows="2" minlength="{{ $finalidadeMin }}" required placeholder="Escreva ou use um atalho abaixo"></textarea></label>
                </section>
                <section class="a-bloco">
                    <h2>Em quais estados</h2>
                    <p>Cada valor já soma a busca e o emolumento do cartório.</p>
                    <div class="a-ufs">
                        @foreach (($preco['ufs'] !== [] ? array_keys($preco['ufs']) : $ufs) as $uf)
                            <label><input type="checkbox" name="ufs[]" value="{{ $uf }}" @checked(in_array($uf, $ufsEscolhidas, true))><strong>{{ $uf }}</strong>@isset($preco['ufs'][$uf]){{ PrecosVitrine::brl($preco['ufs'][$uf]['busca'] + $preco['ufs'][$uf]['taxa']) }}@endisset</label>
                        @endforeach
                    </div>
                </section>
            @endif
        </div>

        <aside class="a-recibo">
            <p class="a-recibo__topo"><strong>Resumo</strong><span id="recibo-situacao">Estimativa</span></p>
            <dl id="recibo-linhas" aria-live="polite"></dl>
            <p class="a-erro" id="ficha-erro" role="alert" hidden></p>
            <div class="a-recibo__pagar" id="ficha-pagamento" data-pos-cotacao hidden>
                @unless ($conta)
                    <p class="a-fina">Seus dados, para mandar o Pix e avisar quando a ficha ficar pronta.</p>
                    <label class="a-campo">Seu nome<input name="comprador[nome]" data-mascara="nome" minlength="3" maxlength="120" autocomplete="name" required></label>
                    <label class="a-campo">Seu e-mail<input type="email" name="comprador[email]" data-mascara="email" autocomplete="email" required></label>
                    <label class="a-campo">Seu CPF ou CNPJ<input name="comprador[documento]" data-mascara="documento" required></label>
                @endunless
                @unless ($bens)
                    <label class="a-aceite"><input type="checkbox" name="aceite_interesse" value="1"><span>{{ $textoInteresse }}</span></label>
                @endunless
                <label class="a-aceite"><input type="checkbox" name="aceite_termos" value="1"><span>Li e aceito os <a href="{{ MarcaFicha::urlOficialData('/termos') }}" target="_blank" rel="noopener">termos de uso</a> e a <a href="{{ MarcaFicha::urlOficialData('/privacidade') }}" target="_blank" rel="noopener">política de privacidade</a>.</span></label>
            </div>
            <button class="a-btn a-btn--cheio" type="button" id="ficha-cotar">Ver o valor exato</button>
            <button class="a-btn a-btn--cheio" type="submit" id="ficha-pagar" hidden>{{ $conta ? 'Pedir a ficha' : 'Gerar o Pix' }}</button>
            <p class="a-fina" id="recibo-nota">O valor exato vem do cartório antes de você pagar.</p>
        </aside>
    </form>
    @if ($painel)</div>@endif
    @unless ($conta)</div></div>@endunless
@endsection

@push('scripts')
    <script src="{{ MarcaFicha::url('js/ficha-compra.js') }}?v={{ filemtime(public_path('js/ficha-compra.js')) }}" defer></script>
@endpush
