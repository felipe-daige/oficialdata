@foreach ($p['blocos'] as $bloco)
    <section class="pp-secao pp-complemento">
        <h2>{{ $bloco['titulo'] }}</h2>
        @foreach ($bloco['resultados'] as $resultado)
            @php $laudo = $resultado['laudo']; @endphp
            <article class="a-painel-conta">
                <h3>{{ $resultado['nome'] }}</h3>
                <dl>
                    <div><dt>Data da consulta</dt><dd>{{ $resultado['data'] }}</dd></div>
                    @if ($laudo)
                        <div><dt>Base</dt><dd>{{ $laudo['onde'] }}</dd></div>
                        @foreach ($laudo['quadros'] as $campo)
                            <div><dt>{{ $campo[1] }}</dt><dd>{{ $campo[3] }}</dd></div>
                        @endforeach
                    @endif
                </dl>
                @if ($laudo)
                    <p><strong>{{ $laudo['sinal']['titulo'] }}</strong> {{ $laudo['sinal']['frase'] }}</p>
                    @foreach ($laudo['pontos'] as $aviso)
                        <p><strong>{{ $aviso['titulo'] }}</strong> {{ $aviso['significa'] }} {{ $aviso['fazer'] }}</p>
                    @endforeach
                    @if (isset($laudo['empresas']))
                        <p>{{ $laudo['sinal']['rotulo'] }}</p>
                        @foreach ($laudo['empresas'] as $empresa)
                            <h4>{{ $empresa['nome'] }}</h4>
                            <p>{{ $empresa['vinculo'] }}</p>
                            <dl>
                                @foreach ($empresa['campos'] as $campo)
                                    <div><dt>{{ $campo['rotulo'] }}</dt><dd>{{ $campo['valor'] }}</dd></div>
                                @endforeach
                            </dl>
                            @if ($empresa['criar'])
                                <form method="POST" action="{{ $empresa['criar'] }}">@csrf<button class="a-btn" type="submit">Criar ficha</button></form>
                            @endif
                        @endforeach
                    @else
                        @foreach ([$laudo['tituloOutros'] => $laudo['outrosEnderecos'], 'Telefones' => $laudo['telefones'], 'E-mails' => $laudo['emails']] as $titulo => $linhas)
                            @if ($linhas)
                                <dl><div><dt>{{ $titulo }}</dt>
                                    @foreach ($linhas as [$valor, $data])
                                        <dd>{{ $valor }} @if ($data)<span class="a-fina">{{ is_numeric($data[0]) ? 'Visto em '.$data : $data }}</span>@endif</dd>
                                    @endforeach
                                </div></dl>
                            @endif
                        @endforeach
                    @endif
                    <p class="a-fina">{{ $laudo['limite'] }}</p>
                    <a class="a-link" href="{{ $resultado['url'] }}">Abrir Resultado</a>
                @else
                    <p>Consultando</p>
                    <a class="a-link" href="{{ $resultado['url'] }}">Acompanhar</a>
                @endif
            </article>
        @endforeach
        @foreach ($bloco['ofertas'] as $oferta)
            <div class="pp-oferta">
                <div><strong>{{ $oferta['nome'] }}</strong><p>{{ $oferta['preco'] }}</p></div>
                <a class="a-btn a-btn--leve" href="{{ $oferta['url'] }}" data-relatorio data-titulo="{{ $oferta['nome'] }}">Consultar</a>
            </div>
        @endforeach
    </section>
@endforeach
