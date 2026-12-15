{{--
    O que pedir, na área (desenho de 10/12/2026, o mesmo dos cartões do início): as fichas de antes do negócio em
    cartões, com o que cada uma confere em ícones, preço e Pedir; as de depois do sinal numa linha; bens por CPF
    como link; e as certidões avulsas mais pedidas em ícones. A lista é o catálogo (ProdutosFicha::catalogoArea):
    ficha nova aparece aqui sozinha, e o portão de cada uma decide entre Pedir e "Em breve".
--}}
@php
    use App\Support\Ficha\DocumentosFicha;
    use App\Support\Ficha\DocumentosFichaPagina;
    use App\Support\Ficha\EscolhaFicha;
    use App\Support\Ficha\MarcaFicha;
    use App\Support\Ficha\ProdutosFicha;
    $catalogo = collect(ProdutosFicha::catalogoArea())->keyBy('slug');
    $opcoes = EscolhaFicha::opcoes();
    $antes = $catalogo->filter(fn (array $r) => ($opcoes[$r['slug']]['grupo'] ?? null) === 'antes');
    $depois = $catalogo->filter(fn (array $r) => ($opcoes[$r['slug']]['grupo'] ?? null) === 'depois');
    $bens = $catalogo->get(EscolhaFicha::BENS);
    // "R$ 129 + cartório" vira o número grande e o que vem depois dele.
    $preco = fn (?string $p) => preg_match('/^(R\$\s?[\d.,]+)\s*(.*)$/u', (string) $p, $m) ? [$m[1], $m[2]] : [(string) $p, ''];
    $avulsas = array_filter(['matricula', 'leitura-matricula', 'inteiro-teor', 'certidao-onus', 'pesquisa-previa', 'pesquisa-nacional', 'certidao-iptu'], fn (string $s) => (DocumentosFicha::buscar($s)['disponivel'] ?? false));
    // Consultas avulsas de pessoa (11/12/2026): só as que têm preço nas opções da API.
    $daPessoa = array_values(array_filter(DocumentosFichaPagina::GRUPOS['Consultas da pessoa'], fn (string $s) => DocumentosFicha::vende(DocumentosFicha::buscar($s))));
@endphp
<div class="a-catalogo">
    <ul class="a-cartoes" aria-label="Fichas">
        @foreach ($antes as $r)
            @php([$valor, $apoio] = $preco($r['preco']))
            <li class="a-cartao">
                <p class="a-cartao__cab"><span class="a-cartao__icone">@include('ficha.partials.icone', ['nome' => $r['icone']])</span>{{ $opcoes[$r['slug']]['rotulo'] }}</p>
                <div class="a-cartao__corpo">
                    <h3>{{ $r['nome'] }}</h3>
                    <ul class="a-cartao__confere" aria-label="O que a ficha confere">
                        @foreach ($opcoes[$r['slug']]['confere'] as [$icone, $rotulo])
                            <li>@include('ficha.partials.icone', ['nome' => $icone]){{ $rotulo }}</li>
                        @endforeach
                    </ul>
                    @include('ficha.partials.consultas-pessoa', ['slug' => $r['slug'], 'compacto' => true])
                    @include('ficha.partials.orgaos-faixa', ['slug' => $r['slug']])
                    <div class="a-cartao__pe">
                        @if ($r['disponivel'])
                            <p class="a-cartao__preco"><strong>{{ $valor }}</strong><span>{{ $apoio }}</span></p>
                            {{-- O topo da gaveta lê o nome, o texto e o primeiro ícone do link (js/ficha-painel.js). --}}
                            <a class="a-btn" href="{{ $r['url'] }}" data-relatorio><span class="a-sr">@include('ficha.partials.icone', ['nome' => $r['icone']])<strong>{{ $r['nome'] }}</strong><span>{{ $r['texto'] }}</span></span>Pedir @include('ficha.partials.icone', ['nome' => 'seta'])</a>
                        @else
                            <p class="a-cartao__preco"><span class="a-breve">Em breve</span></p>
                        @endif
                    </div>
                </div>
            </li>
        @endforeach
    </ul>
    <div class="a-depois">
        @if ($depois->isNotEmpty())
            <p class="a-rotulo a-rotulo--suave">Depois do sinal</p>
            <ul class="a-depois__lista">
                @foreach ($depois as $r)
                    <li><a @if ($r['disponivel']) href="{{ $r['url'] }}" data-relatorio @else aria-disabled="true" @endif>@include('ficha.partials.icone', ['nome' => $r['icone']])<strong>{{ $r['nome'] }}</strong>@if ($r['disponivel'])<span class="a-depois__preco">{{ $r['preco'] }}</span>@else<span class="a-breve">Em breve</span>@endif</a></li>
                @endforeach
            </ul>
        @endif
        @if ($bens)
            <a class="a-depois__bens" @if ($bens['disponivel']) href="{{ $bens['url'] }}" data-relatorio @else aria-disabled="true" @endif>
                <span class="a-depois__icone">@include('ficha.partials.icone', ['nome' => 'lupa'])</span>
                <span><strong>{{ $bens['nome'] }}</strong><span>{{ $bens['disponivel'] ? $bens['preco'] : 'Em breve' }}</span></span>
                @include('ficha.partials.icone', ['nome' => 'seta'])
            </a>
        @endif
    </div>
    @if ($avulsas !== [])
        <section class="a-avulsas" aria-labelledby="a-avulsas-titulo">
            <div class="a-avulsas__cab"><p class="a-rotulo" id="a-avulsas-titulo">Certidões avulsas</p><a class="a-link" href="{{ MarcaFicha::url('/app/certidoes') }}">Ver todas</a></div>
            <ul>
                @foreach ($avulsas as $slug)
                    <li><a href="{{ MarcaFicha::url('/app/certidoes/'.$slug.'/pedir') }}" data-relatorio>@if (($logosDoc = \App\Support\Ficha\OrgaosFicha::doDocumento($slug)) !== [])@include('ficha.partials.orgaos', ['logos' => $logosDoc, 'tam' => 'm', 'max' => 1])@else<span class="a-avulsas__icone">@include('ficha.partials.icone', ['nome' => DocumentosFichaPagina::ICONES[$slug]])</span>@endif<strong>{{ DocumentosFichaPagina::ROTULOS[$slug] }}</strong></a></li>
                @endforeach
            </ul>
        </section>
    @endif
    @if ($daPessoa !== [])
        <section class="a-avulsas" aria-labelledby="a-pessoa-titulo">
            <div class="a-avulsas__cab"><p class="a-rotulo" id="a-pessoa-titulo">Consultas da pessoa</p><a class="a-link" href="{{ MarcaFicha::url('/app/certidoes?aba=consulta') }}">Ver todas</a></div>
            <ul>
                @foreach ($daPessoa as $slug)
                    <li><a href="{{ MarcaFicha::url('/app/certidoes/'.$slug.'/pedir') }}" data-relatorio>@if (($logosDoc = \App\Support\Ficha\OrgaosFicha::doDocumento($slug)) !== [])@include('ficha.partials.orgaos', ['logos' => $logosDoc, 'tam' => 'm', 'max' => 1])@else<span class="a-avulsas__icone">@include('ficha.partials.icone', ['nome' => DocumentosFichaPagina::ICONES[$slug]])</span>@endif<strong>{{ DocumentosFichaPagina::ROTULOS[$slug] }}</strong></a></li>
                @endforeach
            </ul>
        </section>
    @endif
</div>
