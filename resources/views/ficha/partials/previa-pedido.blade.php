{{-- Um único caso fictício. A prévia não consulta a conta nem emite documentos. --}}
@php
    use App\Support\Ficha\OrgaosFicha;

    $abas = [
        'matricula' => ['livro', 'Matrícula', 'explicada'],
        'certidoes' => ['documento', 'Certidões', ''],
        'pessoas' => ['perfil', 'Pessoas', 'envolvidas'],
    ];
    $pessoas = [
        'jose' => ['José da Silva', 'JS', 'Proprietário e vendedor'],
        'ana' => ['Ana da Silva', 'AS', 'Cônjuge do vendedor'],
    ];
    $orgaos = [
        'tst' => ['Trabalhista', 'Justiça do Trabalho', OrgaosFicha::logos(['tst'])],
        'tjms' => ['Cível estadual', 'TJMS', OrgaosFicha::logos(['tjms'])],
        'cjf' => ['Justiça Federal', 'CJF', OrgaosFicha::logos(['cjf'])],
    ];
    $certidoes = [
        ['jose', 'tjms', true, 'A certidão aponta uma ação de cobrança contra José. Confira o valor e a situação atual do processo.'],
        ['ana', 'cjf', true, 'A Justiça Federal registra uma execução fiscal contra Ana. Confira se a cobrança continua em andamento.'],
        ['jose', 'tst', false, 'José não consta no Banco Nacional de Devedores Trabalhistas na data da emissão.'],
        ['jose', 'cjf', false, 'A certidão não aponta ações contra José na Justiça Federal na data da emissão.'],
        ['ana', 'tst', false, 'Ana não consta no Banco Nacional de Devedores Trabalhistas na data da emissão.'],
        ['ana', 'tjms', false, 'A certidão não aponta ações cíveis contra Ana na comarca consultada.'],
    ];
    $positivas = count(array_filter(array_column($certidoes, 2)));
    $atos = [
        ['chave', '2015', 'José comprou a casa', 'R.3'],
        ['documento', '2015', 'Hipoteca registrada', 'R.4'],
        ['certo', '2023', 'Hipoteca cancelada', 'AV.5'],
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
                    <div class="fi-previa__situacao">
                        @include('ficha.partials.icone', ['nome' => 'certo-circulo'])
                        <div><h3>Sem ônus ativos</h3><p>A hipoteca foi cancelada em 2023.</p></div>
                    </div>
                    <div class="fi-previa__titular">
                        <h3>Quem pode vender?</h3>
                        <p>José da Silva <small>Proprietário atual</small></p>
                    </div>
                    <ol class="fi-previa__atos" aria-label="Histórico da matrícula">
                        @foreach ($atos as [$icone, $ano, $ato, $registro])
                            <li>
                                <span>@include('ficha.partials.icone', ['nome' => $icone])</span>
                                <time>{{ $ano }}</time>
                                <strong>{{ $ato }}</strong>
                                <small>{{ $registro }}</small>
                            </li>
                        @endforeach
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
                    <h3>{{ count($certidoes) }} certidões verificadas</h3>
                    <div class="fi-previa__totais">
                        <span class="fi-previa__selo fi-previa__selo--positiva">@include('ficha.partials.icone', ['nome' => 'alerta']) {{ $positivas }} positivas</span>
                        <span class="fi-previa__selo">@include('ficha.partials.icone', ['nome' => 'certo']) {{ count($certidoes) - $positivas }} negativas</span>
                    </div>
                    <p>Abra as certidões positivas para ver o que foi encontrado e o que conferir.</p>
                </div>
                <div class="fi-previa__papel">
                    <div class="fi-previa__filtro" role="radiogroup" aria-label="Ver certidões de">
                        @foreach ($pessoas as $id => [$nome])
                            <label>
                                <input class="fi-sr" type="radio" name="previa-titular" value="{{ $id }}" @checked($loop->first)>
                                <span>{{ $nome }}</span>
                            </label>
                        @endforeach
                    </div>
                    @foreach ($certidoes as [$titular, $marca, $positiva, $texto])
                        @php [$tipo, $orgao, $logos] = $orgaos[$marca]; @endphp
                        <details class="fi-previa__certidao" data-titular="{{ $titular }}" name="previa-certidao-{{ $titular }}" @if ($positiva) open @endif>
                            <summary>
                                @include('ficha.partials.orgaos', ['logos' => $logos, 'tam' => 'm'])
                                <span>{{ $tipo }}<small>{{ $orgao }}</small></span>
                                <span @class(['fi-previa__selo', 'fi-previa__selo--positiva' => $positiva])>@include('ficha.partials.icone', ['nome' => $positiva ? 'alerta' : 'certo']) {{ $positiva ? 'Positiva' : 'Negativa' }}</span>
                            </summary>
                            <div>
                                <p>{{ $texto }}</p>
                                <small>@include('ficha.partials.icone', ['nome' => 'relogio']) Emitida em <time datetime="2026-12-18">18/12/2026</time></small>
                            </div>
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
                    @foreach ($pessoas as $id => [$nome, $iniciais, $papel])
                        <div class="fi-previa__pessoa">
                            <div class="fi-previa__identidade">
                                <b aria-hidden="true">{{ $iniciais }}</b>
                                <div><h3>{{ $nome }}</h3><small>{{ $papel }}</small></div>
                            </div>
                            @foreach ($certidoes as [$titular, $marca, $positiva])
                                @if ($titular === $id)
                                    @php [$tipo, $orgao, $logos] = $orgaos[$marca]; @endphp
                                    <p>
                                        @include('ficha.partials.orgaos', ['logos' => $logos, 'tam' => 'p', 'descrever' => true])
                                        <strong>{{ $tipo }}</strong>
                                        <span @class(['fi-previa__selo', 'fi-previa__selo--positiva' => $positiva])>@include('ficha.partials.icone', ['nome' => $positiva ? 'alerta' : 'certo']) {{ $positiva ? 'Positiva' : 'Negativa' }}</span>
                                    </p>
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
