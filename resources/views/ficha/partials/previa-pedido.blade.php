{{-- Um único caso fictício. A prévia não consulta a conta nem emite documentos. --}}
@php
    $abas = [
        'matricula' => ['livro', 'Matrícula', 'explicada'],
        'certidoes' => ['documento', 'Certidões', ''],
        'pessoas' => ['perfil', 'Pessoas', 'envolvidas'],
    ];
    $certidoes = [
        ['Trabalhista', 'Justiça do Trabalho', 'José da Silva', 'José não aparece no Banco Nacional de Devedores Trabalhistas na data da emissão.'],
        ['Cível estadual', 'TJMS', 'José da Silva', 'A certidão não aponta ações cíveis contra José na comarca consultada.'],
        ['Trabalhista', 'Justiça do Trabalho', 'Ana da Silva', 'Ana não aparece no Banco Nacional de Devedores Trabalhistas na data da emissão.'],
    ];
@endphp

<section class="fi-adiar fi-secao fi-secao--folha" aria-labelledby="titulo-diferenca">
    <div class="fi-largura fi-previa">
        <h2 id="titulo-diferenca">Imóvel e pessoas no mesmo pedido.</h2>
        <p class="fi-previa__apoio">Entenda quem pode vender, o que pesa sobre o imóvel e o que dizem as certidões dos envolvidos.</p>

        <div class="fi-previa__quadro">
            <div class="fi-previa__abas" role="radiogroup" aria-label="Explore o pedido de exemplo">
                @foreach ($abas as $chave => [$icone, $nome, $complemento])
                    <label>
                        <input class="fi-sr" type="radio" name="previa-pedido" value="{{ $chave }}" aria-controls="previa-{{ $chave }}" @checked($loop->first)>
                        <span>@include('ficha.partials.icone', ['nome' => $icone])<span>{{ $nome }} <span class="fi-previa__longo">{{ $complemento }}</span></span></span>
                    </label>
                @endforeach
            </div>

            <div class="fi-previa__painel" id="previa-matricula">
                <div class="fi-previa__cena">
                    <p class="fi-previa__codigo">Matrícula nº 17.902</p>
                    @include('ficha.partials.maquete-imovel', ['maquete' => 'casa'])
                    <h3>Casa no Jardim dos Ipês</h3>
                    <p>Campo Grande, MS · 180 m²</p>
                </div>
                <div class="fi-previa__papel">
                    <p class="fi-previa__selo">@include('ficha.partials.icone', ['nome' => 'certo-circulo']) Sem ônus ativos na matrícula</p>
                    <h3>Quem pode vender?</h3>
                    <p>José da Silva é o dono atual. A hipoteca de 2015 foi cancelada em 2023.</p>
                    <ol class="fi-previa__atos">
                        <li><time>2015</time> José comprou a casa <small>R.3</small></li>
                        <li><time>2015</time> Hipoteca registrada <small>R.4</small></li>
                        <li><time>2023</time> Hipoteca cancelada <small>AV.5</small></li>
                    </ol>
                    <details>
                        <summary>Ver trecho da matrícula</summary>
                        <p class="fi-datilo"><b>AV.5/17.902</b> Procede-se ao cancelamento da hipoteca registrada sob o R.4/17.902, conforme instrumento de 11/08/2023.</p>
                    </details>
                </div>
            </div>

            <div class="fi-previa__painel" id="previa-certidoes">
                <div class="fi-previa__cena">
                    <p class="fi-previa__codigo">Vendedor e cônjuge</p>
                    @include('ficha.partials.icone', ['nome' => 'certo-circulo'])
                    <h3>3 certidões negativas</h3>
                    <p>Nada consta nas consultas deste exemplo.</p>
                </div>
                <div class="fi-previa__papel">
                    <h3>O que foi verificado?</h3>
                    @foreach ($certidoes as [$tipo, $orgao, $pessoa, $texto])
                        <details name="previa-certidao" @if ($loop->first) open @endif>
                            <summary><span>{{ $tipo }} · {{ $pessoa }}<small>{{ $orgao }} · Negativa</small></span></summary>
                            <p>{{ $texto }}</p>
                            <small>Emitida em 18/12/2026</small>
                        </details>
                    @endforeach
                </div>
            </div>

            <div class="fi-previa__painel" id="previa-pessoas">
                <div class="fi-previa__cena">
                    <p class="fi-previa__codigo">Matrícula nº 17.902</p>
                    <div class="fi-previa__vinculo" aria-hidden="true"><b>JS</b>@include('ficha.partials.icone', ['nome' => 'casa'])<b>AS</b></div>
                    <h3>Quem está na negociação?</h3>
                    <p>Casa no Jardim dos Ipês · Campo Grande, MS</p>
                </div>
                <div class="fi-previa__papel">
                    @foreach (['José da Silva' => 'Proprietário e vendedor', 'Ana da Silva' => 'Cônjuge do vendedor'] as $pessoa => $papel)
                        <div class="fi-previa__pessoa">
                            <h3>{{ $pessoa }}</h3>
                            <p>{{ $papel }}</p>
                            @foreach ($certidoes as [$tipo, , $titular])
                                @if ($titular === $pessoa)
                                    <strong>@include('ficha.partials.icone', ['nome' => 'certo-circulo']) {{ $tipo }} · Nada consta</strong>
                                @endif
                            @endforeach
                        </div>
                    @endforeach
                </div>
            </div>
            <p class="fi-previa__nota">Exemplo ilustrativo, com dados inventados.</p>
        </div>

        <ul class="fi-etiquetas">
            <li>@include('ficha.partials.icone', ['nome' => 'mapa']){{ $estadosMatricula }} estados</li>
            <li>@include('ficha.partials.icone', ['nome' => 'escudo'])Outros donos e cônjuge, conferidos</li>
            <li>@include('ficha.partials.icone', ['nome' => 'documento'])Sua marca no PDF, no plano</li>
        </ul>
        <div class="fi-previa__acoes">
            <a class="fi-botao" href="#fichas">{{ $venda ? 'Puxar uma ficha' : 'Ver as fichas' }} @include('ficha.partials.icone', ['nome' => 'seta'])</a>
            <a class="fi-link" href="{{ \App\Support\Ficha\MarcaFicha::url('/documentos/leitura-matricula') }}">Já tem o PDF da matrícula? Envie e receba explicada</a>
        </div>
    </div>
</section>
