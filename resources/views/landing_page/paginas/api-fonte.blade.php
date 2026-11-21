@php
    /**
     * Página de UMA fonte, no formato de contrato de integração.
     *
     * A ordem das seções segue a ordem das perguntas de quem integra: o que é e de onde vem,
     * o que eu mando, como ela se comporta quando dá errado, e o que cada código significa.
     */
    $fonte = $fonte ?? [];
    $codigos = $codigos ?? [];
    $codigosPermanentes = $codigosPermanentes ?? [];

    $moeda = fn ($v) => 'R$ '.number_format((float) $v, 2, ',', '.');
    $disponivel = ($fonte['estado'] ?? '') === 'disponivel';
@endphp

@isset($seo)
    <span hidden data-seo-title>{{ $seo['title'] ?? '' }}</span>
    <span hidden data-seo-canonical>{{ $seo['canonical'] ?? '' }}</span>
@endisset

<div class="od-api">

    <section class="od-api__hero">
        <div class="od-api__wrap">
            <p class="od-api__breadcrumb">
                <a href="/apis">Catálogo de APIs</a> &rsaquo; {{ $fonte['grupo_label'] }}
            </p>

            <div class="od-api__identidade">
                @if ($fonte['orgao_logo'])
                    <img src="{{ asset($fonte['orgao_logo']) }}" alt="" width="58" height="58" decoding="async" fetchpriority="high" data-motion-critico
                         style="background-color:{{ $fonte['orgao_logo_fundo'] ?? '#ffffff' }};padding:6px;border-radius:8px">
                @else
                    {{-- Fonte multi-origem ou derivada: placa com a sigla no lugar do brasão. Sem
                         ela o hero abria com o texto solto e a página perdia a âncora visual que
                         o card do catálogo tinha acabado de mostrar. --}}
                    <x-marca-fonte :chave="$fonte['chave']" :nome="$fonte['nome']"
                                   :cor="\App\Support\CorCategoria::de($fonte['grupo'] ?? null)"
                                   :px="58" />
                @endif
                <div>
                    <p class="od-api__eyebrow" style="margin:0 0 0.35rem;">{{ $fonte['orgao_nome'] ?: 'Origem múltipla' }}</p>
                    <h1 class="od-api__title" style="font-size:clamp(1.6rem,3.4vw,2.35rem);margin:0;">{{ $fonte['nome'] }}</h1>
                </div>
            </div>

            @if ($fonte['descricao'])
                <p class="od-api__lede">{{ $fonte['descricao'] }}</p>
            @endif

            {{--
                Site oficial do órgão. É como o cliente confere de onde o dado sai — e por isso
                aponta para `marcas.*.site`, nunca para `referencia_url` (que é a procedência do
                arquivo de LOGO, e em 12 marcas leva ao Wikimedia Commons).
            --}}
            @if ($fonte['orgao_site'])
                <p style="margin:1.1rem 0 0;">
                    <a class="od-api__site" href="{{ $fonte['orgao_site'] }}" target="_blank" rel="noopener nofollow">
                        Site oficial da fonte &nearr;
                    </a>
                </p>
            @endif

            {{--
                🔴 Aviso por FONTE, derivado. `$slugApiAberta` vem do controller e só é preenchido
                quando ESTA fonte tem endpoint aberto (`EspecificacaoApi::integravel()`).

                Antes a frase "Integração por API em construção" era fixa e valia para todas — o que
                deixou três fontes que já cobram por API anunciando o contrário, numa página pública
                e indexada. O eixo certo é por fonte porque a porta abre uma de cada vez.
            --}}
            @if (! empty($slugApiAberta))
                <p class="od-api__aviso">
                    <strong>Esta consulta já responde por API.</strong>
                    Autenticação por <code>Bearer</code>, orçamento antes da cobrança e resultado por
                    protocolo. Parâmetros, campos de resposta e códigos de erro em
                    <a href="{{ ($urlDocs ?? '').'/'.$slugApiAberta }}" style="color:#fff;text-decoration:underline;">api.oficialdata.com.br</a>.
                </p>
            @else
                <p class="od-api__aviso">
                    <strong>Integração por API em construção.</strong>
                    @if ($disponivel)
                        Esta consulta já roda hoje na plataforma, pela tela. O contrato abaixo é o que a API
                        vai expor quando abrir.
                    @else
                        Esta consulta ainda não está disponível nem pela tela: {{ \Illuminate\Support\Str::lower((string) ($fonte['motivo_manutencao'] ?: 'integração em desenvolvimento.')) }}
                    @endif
                </p>
            @endif
        </div>
    </section>

    <section class="od-api__secao">
        <div class="od-api__wrap">
            <h2 class="od-api__secao-titulo">Ficha</h2>
            <p class="od-api__secao-sub">Estado medido agora, no mesmo lugar de onde a venda decide — não numa tabela mantida à parte.</p>

            <dl class="od-api__ficha">
                <div>
                    <dt>Identificador</dt>
                    <dd><span class="od-api__mono">{{ $fonte['slug_publico'] ?? $fonte['chave'] }}</span></dd>
                </div>
                <div>
                    <dt>Preço</dt>
                    <dd>
                        {{ $moeda($fonte['preco']) }}
                        @if ($fonte['preco_a_partir_de'])
                            <span style="display:block;font-weight:500;font-size:0.875rem;color:var(--od-muted);">a partir de — o valor final depende do cartório</span>
                        @endif
                    </dd>
                </div>
                <div>
                    <dt>Aceita</dt>
                    <dd>{{ $fonte['documentos_aceitos_label'] }}</dd>
                </div>
                <div>
                    <dt>Esfera</dt>
                    <dd>{{ $fonte['esfera_label'] ?: '—' }}</dd>
                </div>
                @if ($fonte['origem'])
                    <div>
                        <dt>Procedência</dt>
                        <dd>
                            {{ $fonte['origem']['label'] }}
                            {{-- 🔴 Aqui a frase aparece em TEXTO, não só no tooltip do selo: é a página
                                 que o cartão linka, e no celular não existe hover. O selo fica para dar
                                 o mesmo sinal visual do catálogo. --}}
                            @if ($fonte['origem']['externo'])
                                <x-selo-fornecedor-externo :aviso="$fonte['origem']['aviso']" />
                                <span style="display:block;font-weight:500;font-size:0.875rem;color:var(--od-muted);margin-top:0.35rem;">{{ $fonte['origem']['aviso'] }}</span>
                            @endif
                        </dd>
                    </div>
                @endif
                <div>
                    <dt>Na plataforma</dt>
                    <dd>{{ $fonte['estado_label'] }}</dd>
                </div>
            </dl>
        </div>
    </section>

    <section class="od-api__secao">
        <div class="od-api__wrap">
            <h2 class="od-api__secao-titulo">Parâmetros</h2>
            <p class="od-api__secao-sub">
                O que a consulta exige para rodar. Parâmetro obrigatório que falta é recusado antes de
                qualquer cobrança — não vira consulta paga que volta vazia.
            </p>

            @if ($fonte['parametros'] === [])
                <p class="od-api__secao-sub">Esta fonte ainda não tem os parâmetros publicados.</p>
            @else
                <div class="od-api__rolagem">
                    <table class="od-api__tabela">
                        <thead>
                            <tr>
                                <th>Parâmetro</th>
                                <th>Obrigatório</th>
                                <th>O que é</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($fonte['parametros'] as $param)
                                <tr>
                                    <td><span class="od-api__mono">{{ $param['nome'] }}</span></td>
                                    <td>{!! $param['obrigatorio'] ? '<span class="od-api__req">Sim</span>' : 'Não' !!}</td>
                                    <td>{{ $param['descricao'] }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </div>
    </section>

    @if ($fonte['comportamento'] !== [])
        <section class="od-api__secao">
            <div class="od-api__wrap">
                <h2 class="od-api__secao-titulo">Comportamento</h2>
                <p class="od-api__secao-sub">
                    O que esta fonte faz de diferente das outras — prazo, cobrança, repetição, recusa.
                    Cada cláusula aqui saiu de um caso real que custou dinheiro; está publicada para
                    que a sua integração não pague por ele de novo.
                </p>

                <ul class="od-api__clausulas">
                    @foreach ($fonte['comportamento'] as $clausula)
                        <li class="od-api__clausula od-api__clausula--{{ $clausula['nivel'] }}">
                            <strong>{{ $clausula['rotulo'] }}</strong>
                            <span>{{ $clausula['texto'] }}</span>
                        </li>
                    @endforeach
                </ul>
            </div>
        </section>
    @endif

    @php
        // Especificidades são as ressalvas que a VITRINE já mostra ao comprador. Repetir aqui o que
        // o bloco de comportamento acima já disse deixaria a página redundante, então filtra pelo
        // rótulo — o que sobra é o que só a vitrine sabe (ex.: "Não é certidão").
        $rotulosJaDitos = collect($fonte['comportamento'])->pluck('rotulo')->all();
        $ressalvas = collect($fonte['especificidades'] ?? [])
            ->reject(fn ($e) => in_array($e['rotulo'] ?? '', $rotulosJaDitos, true))
            ->values();

        // Ressalva que é COBERTURA vem sem a lista: no catálogo logado ela é um chip que abre um
        // painel pesquisável, e aqui virava só a frase "os municípios listados", sem listar
        // nenhum. A lista é curta, então cabe no texto — chaveada pelo `modal` da especificidade,
        // que é o mesmo campo que decide o painel lá.
        $coberturaDaRessalva = [
            'cnd_municipal' => collect(\App\Services\Consultas\Cobertura\CoberturaCndMunicipal::porUf())
                ->flatMap(fn ($cidades, $uf) => array_map(fn ($c) => $c['cidade'].'/'.$uf, $cidades))
                ->all(),
        ];
    @endphp

    @if ($ressalvas->isNotEmpty())
        <section class="od-api__secao">
            <div class="od-api__wrap">
                <h2 class="od-api__secao-titulo">Antes de integrar</h2>
                <p class="od-api__secao-sub">Ressalvas sobre o que esta consulta é — e o que ela não é.</p>

                <ul class="od-api__clausulas">
                    @foreach ($ressalvas as $ressalva)
                        <li class="od-api__clausula od-api__clausula--{{ ($ressalva['nivel'] ?? 'info') === 'atencao' ? 'atencao' : 'info' }}">
                            <strong>{{ $ressalva['rotulo'] ?? '' }}</strong>
                            @php $lista = $coberturaDaRessalva[$ressalva['modal'] ?? ''] ?? []; @endphp
                            <span>{{ $ressalva['texto'] ?? '' }}
                                {{-- A lista inteira, e não uma amostra: esta é a página de
                                     referência de quem vai INTEGRAR, e "e outros 68" obriga a abrir
                                     um chamado para saber se a cidade do cliente entra. Vai em
                                     parágrafo próprio porque 73 nomes no fim da frase da ressalva
                                     escondem a ressalva. --}}
                                @if ($lista)
                                    <br><br><strong>Atende hoje</strong> ({{ count($lista) }}
                                    {{ count($lista) === 1 ? 'município' : 'municípios' }}):
                                    {{ implode(', ', $lista) }}.
                                @endif
                            </span>
                        </li>
                    @endforeach
                </ul>
            </div>
        </section>
    @endif

    <section class="od-api__secao">
        <div class="od-api__wrap">
            <h2 class="od-api__secao-titulo">Códigos de retorno</h2>
            <p class="od-api__secao-sub">
                A resposta HTTP é sempre <span class="od-api__mono">200</span>; o resultado real está no
                campo <span class="od-api__mono">code</span>. A coluna de estorno faz parte do contrato:
                nem toda falha devolve o dinheiro, e você tem direito de saber quais antes de integrar.
            </p>

            <div class="od-api__rolagem">
                <table class="od-api__tabela">
                    <thead>
                        <tr>
                            <th>Classe</th>
                            <th>Códigos</th>
                            <th>O que significa</th>
                            <th>Estorna</th>
                            <th>Retenta</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($codigos as $linha)
                            <tr>
                                <td><span class="od-api__mono">{{ $linha['classe'] }}</span></td>
                                <td>{{ implode(', ', $linha['codigos']) }}</td>
                                <td>{{ $linha['significa'] }}</td>
                                <td>{{ $linha['estorna'] }}</td>
                                <td>{{ $linha['retenta'] }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>

            @if ($codigosPermanentes !== [])
                <p class="od-api__secao-sub" style="margin-top:1.25rem;">
                    <strong>Permanentes:</strong> {{ implode(' e ', $codigosPermanentes) }} não se curam
                    sozinhos — a fonte sai do ar na hora e um humano é avisado.
                </p>
            @endif
        </div>
    </section>

    <section class="od-api__cta">
        <div class="od-api__wrap">
            <h2>Precisa desta consulta por API?</h2>
            <p>Diga qual volume você espera. A ordem de liberação segue a demanda real.</p>
            <a class="od-button od-button--primary" href="/agendar">Falar sobre integração</a>
            <p style="margin-top:1.5rem;"><a href="/apis">&lsaquo; Voltar ao catálogo</a></p>
        </div>
    </section>
</div>
