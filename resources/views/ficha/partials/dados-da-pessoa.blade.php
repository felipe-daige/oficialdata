@foreach ($p['blocos'] as $bloco)
    <section class="pp-secao pp-complemento">
        <h2>{{ $bloco['titulo'] }}</h2>
        @foreach ($bloco['resultados'] as $resultado)
            @php $laudo = $resultado['laudo']; @endphp
            <article class="a-painel-conta">
                @if ($resultado['nome'] !== $bloco['titulo'])
                    <h3>{{ $resultado['nome'] }}</h3>
                @endif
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
                        @foreach (array_slice($laudo['empresas'], 0, 5) as $empresa)
                            @php $campos = array_column($empresa['campos'], 'valor', 'rotulo'); @endphp
                            <div class="pp-empresa">
                                <div>
                                    <h4>{{ $empresa['nome'] }}</h4>
                                    <p>{{ $campos['CNPJ'] }}</p>
                                    <p>{{ implode(' · ', array_filter([$campos['Qualificação'] ?? null, $campos['Situação da empresa'] ?? null])) }}</p>
                                </div>
                                @if ($empresa['criar'])
                                    <form method="POST" action="{{ $empresa['criar'] }}">@csrf<button class="a-btn a-btn--leve" type="submit">Criar ficha</button></form>
                                @endif
                            </div>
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
                        <p class="a-fina">{{ $laudo['limite'] }}</p>
                    @endif
                    @php $total = count($laudo['empresas'] ?? []); @endphp
                    <a class="a-link" href="{{ $resultado['url'] }}">{{ $total > 5 ? "Ver todas as $total empresas" : 'Abrir Resultado' }}</a>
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
