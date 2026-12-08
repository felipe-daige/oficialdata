@php
    /**
     * Documentação de UMA API, no formato canônico (21/11/2026, protótipo aprovado pelo Felipe).
     *
     * ══ Mesmas seções, mesma ordem, em toda API ══
     *
     * Como funciona · Requisição · Resposta · Preço · Erros · Limites · Próximos passos. O que é
     * próprio de uma API entra numa subseção fixa (Cobertura, Detalhes, Por UF), nunca numa seção
     * nova. Quem monta os dados é `PaginaEndpointApi`, a partir da `EspecificacaoApi`: esta view só
     * apresenta, porque texto de contrato escrito aqui viraria uma segunda verdade.
     *
     * ══ Três hosts, uma view ══
     *
     * `/app/apis/{slug}` (plataforma, links internos com `data-link`), `/documentacao/{slug}`
     * (portal da API) e `/docs/{slug}` (doc pública). As cores saem de tokens que cada host define:
     * `public/css/api-endpoint.css` explica o mapeamento. O guia mora no host da API, então da
     * plataforma ele abre em outra aba, sem `data-link`.
     *
     * Substituiu a página de três colunas de 2026-08-22: o painel de código grudado espremia
     * pedido e resposta, e cada API tinha um conjunto diferente de seções (passo a passo do
     * Postman só nas do registro de imóveis, texto de limites do ONR impresso até na CNDT).
     */
    $portal = request()->routeIs('portal.api.*');
    $docsPublica = request()->routeIs('api.docs.*');
    $voltarUrl = $voltarUrl ?? ($portal ? \App\Support\Api\PortalApi::url('/catalogo') : '/app/apis');
    $voltarRotulo = $voltarRotulo ?? 'Todas as APIs';
    $suporteUrl = $suporteUrl ?? ($portal ? \App\Support\Api\PortalApi::url('/suporte') : '/app/suporte');
    // A base sai de config, nunca escrita à mão: `Marca::urlApi()` é o endereço canônico (o mesmo
    // do `servers` do OpenAPI); `APP_URL` fica de reserva porque `/v1/*` também atende na raiz.
    $baseApi = \App\Support\Marca::urlApi() ?: rtrim((string) config('app.url'), '/');
    $guiaUrl = $portal ? \App\Support\Api\PortalApi::url('/documentacao/guia') : \App\Support\Marca::urlApi('/guia');
    $guiaExterno = ! $portal && ! $docsPublica;
    $interno = fn (string $url) => str_starts_with($url, '/app');

    // Doc pública mostra o avulso (quem lê ainda não assina); logado, o preço é o da conta.
    $precosDaConta = ! $docsPublica && isset($precos);
    $pagina = app(\App\Support\Api\PaginaEndpointApi::class)->montar($spec, $precos ?? $spec->precos(), $cobertura ?? null, $baseApi, $precosDaConta,
        $precosDaConta ? app(\App\Support\AccountContext::class)->owner() : null);
    $cab = $pagina['cabecalho'];
    $preco = $pagina['preco'];
@endphp

@once
    <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=IBM+Plex+Mono:wght@400;500;600&family=IBM+Plex+Serif:wght@400;500&display=swap">
    <link rel="stylesheet" href="/css/api-endpoint.css?v={{ filemtime(public_path('css/api-endpoint.css')) }}">
@endonce

<div class="epd px-3 sm:px-4 lg:px-6" data-epd>
    <div class="epd-casca">

        <aside class="epd-indice" aria-label="Nesta página">
            <nav data-epd-indice>
                <div>
                    <p class="epd-indice-t">Nesta página</p>
                    <ul>
                        @foreach ($pagina['indice'] as $item)
                            <li><a href="#{{ $item['id'] }}" data-epd-ir="{{ $item['id'] }}" @class(['is-sub' => $item['sub']])>{{ $item['rotulo'] }}</a></li>
                        @endforeach
                    </ul>
                </div>
                <div>
                    <p class="epd-indice-t">Todas as APIs</p>
                    <ul>
                        <li><a href="{{ $guiaUrl }}#auth" @if ($guiaExterno) target="_blank" rel="noopener" @endif>Autenticação</a></li>
                        <li><a href="{{ $guiaUrl }}#orcamento" @if ($guiaExterno) target="_blank" rel="noopener" @endif>Orçamento</a></li>
                        <li><a href="{{ $guiaUrl }}#webhook" @if ($guiaExterno) target="_blank" rel="noopener" @endif>Webhook</a></li>
                    </ul>
                </div>
            </nav>
        </aside>

        <main class="epd-conteudo">

            {{-- ══════ CABEÇALHO ══════ --}}
            <header class="epd-cab">
                <a href="{{ $voltarUrl }}" class="epd-voltar" @if ($interno($voltarUrl)) data-link @endif>&lsaquo; {{ $voltarRotulo }}</a>
                <p class="epd-eyebrow">
                    <span>{{ $cab['orgao']['nome'] }}</span>
                    <span class="epd-estado is-{{ $cab['estado_tom'] }}">{{ $cab['estado'] }}</span>
                    @if (! empty($cab['orgao']['site']))
                        <a href="{{ $cab['orgao']['site'] }}" target="_blank" rel="noopener nofollow">Site oficial da fonte</a>
                    @endif
                </p>
                <h1 class="epd-h1">{{ $cab['nome'] }}</h1>
                <p class="epd-resumo">{{ $cab['resumo'] }}</p>
                <div class="epd-rota">
                    <span class="epd-metodo">{{ $cab['metodo'] }}</span>
                    <code>{{ $cab['caminho'] }}</code>
                    <button type="button" class="epd-btn" data-epd-copiar="texto" data-texto="{{ $cab['url'] }}">Copiar</button>
                </div>
                <dl class="epd-fatos">
                    @foreach ($cab['fatos'] as $fato)
                        <div><dt>{{ $fato['rotulo'] }}</dt><dd>{{ $fato['valor'] }}<span>{{ $fato['nota'] }}</span></dd></div>
                    @endforeach
                </dl>
                @if ($pagina['aviso'] !== [])
                    {{-- Mesma linha de "Detalhes" (título | texto): o aviso tem o mesmo formato de nota,
                         e em parágrafo corrido ele terminava no meio de uma coluna da página. --}}
                    <div class="epd-aviso" role="note" aria-label="Antes de integrar">
                        <p class="epd-aviso-t">Antes de integrar</p>
                        <ul class="epd-linhas">
                            @foreach ($pagina['aviso'] as $nota)
                                <li class="epd-linha">
                                    <div class="epd-nome"><span class="epd-titulo">{{ $nota['titulo'] }}</span></div>
                                    <div class="epd-desc">
                                        @foreach ($nota['paragrafos'] as $paragrafo)
                                            <p>{!! $paragrafo !!}</p>
                                        @endforeach
                                    </div>
                                </li>
                            @endforeach
                        </ul>
                    </div>
                @endif
            </header>

            {{-- ══════ COMO FUNCIONA ══════ --}}
            <section class="epd-secao" id="como-funciona">
                <h2 class="epd-h2">Como funciona</h2>
                <div class="epd-lead">
                    @foreach ($pagina['descricao'] as $paragrafo)
                        <p>{!! $paragrafo !!}</p>
                    @endforeach
                </div>
                <ol class="epd-fluxo">
                    @foreach ($pagina['fluxo'] as $passo)
                        <li>
                            <div class="epd-passo"><div><b>{{ $loop->iteration }}</b>{{ $passo['rotulo'] }}</div><span @class(['epd-custo', 'is-cobra' => $passo['custo'] === 'cobra'])>{{ $passo['custo'] }}</span></div>
                            <code>{{ $passo['rota'] }}</code>
                            <p>{!! $passo['texto'] !!} <a href="#{{ $passo['ancora'] }}">Exemplo</a></p>
                        </li>
                    @endforeach
                </ol>
                <p class="epd-nota">Prefere ser avisado? O webhook de conclusão avisa quando o pedido termina; o resultado continua no GET.</p>
                @if ($pagina['cobertura_nota'])
                    <p class="epd-nota">{{ $pagina['cobertura_nota'] }}</p>
                @endif

                @if ($pagina['cobertura_tribunais'] !== null)
                    @include('autenticado.apis.partials.cobertura-tribunais', ['coberturaTribunais' => $pagina['cobertura_tribunais']])
                @endif

                @if ($pagina['detalhes'] !== [])
                    <h3 class="epd-h3" id="detalhes">Detalhes</h3>
                    <ul class="epd-linhas">
                        @foreach ($pagina['detalhes'] as $nota)
                            <li class="epd-linha">
                                <div class="epd-nome"><span class="epd-titulo">{{ $nota['titulo'] }}</span></div>
                                <div class="epd-desc">
                                    @foreach ($nota['paragrafos'] as $paragrafo)
                                        <p>{!! $paragrafo !!}</p>
                                    @endforeach
                                </div>
                            </li>
                        @endforeach
                    </ul>
                @endif
            </section>

            {{-- ══════ REQUISIÇÃO ══════ --}}
            <section class="epd-secao" id="requisicao">
                <h2 class="epd-h2">Requisição</h2>
                <div class="epd-lead"><p>Campo obrigatório ausente volta <code class="epd-c">422</code>, antes de qualquer cobrança.</p></div>

                <h3 class="epd-h3" id="cabecalhos">Cabeçalhos <small>iguais em toda API</small></h3>
                <ul class="epd-linhas">
                    @foreach ($pagina['cabecalhos_http'] as $item)
                        <li class="epd-linha">
                            <div class="epd-nome"><span class="epd-campo">{{ $item['nome'] }}</span><span class="epd-tipo">{{ $item['tipo'] }} · <span class="is-{{ $item['tom'] }}">{{ $item['regra'] }}</span></span></div>
                            <div class="epd-desc"><p>{!! $item['descricao'] !!}</p></div>
                        </li>
                    @endforeach
                </ul>

                <h3 class="epd-h3" id="corpo">Corpo</h3>
                <ul class="epd-linhas">
                    @foreach ($pagina['parametros'] as $param)
                        <li class="epd-linha">
                            <div class="epd-nome"><span class="epd-campo">{{ $param['nome'] }}</span><span class="epd-tipo">{{ $param['tipo'] }} · <span @class(['is-'.$param['tom'] => $param['tom'] !== ''])>{{ $param['regra'] }}</span></span></div>
                            <div class="epd-desc"><p>{!! $param['descricao'] !!}</p></div>
                        </li>
                    @endforeach
                </ul>

                @include('autenticado.apis.partials.doc-exemplo', ['card' => $pagina['exemplos']['pedir']])
            </section>

            {{-- ══════ RESPOSTA ══════ --}}
            <section class="epd-secao" id="resposta">
                <h2 class="epd-h2">Resposta</h2>
                <div class="epd-lead"><p>O POST devolve só o protocolo. O resultado vem no GET, em <code class="epd-c">data[0]</code>, e toda resposta traz o cabeçalho <code class="epd-c">Request-Id</code>.</p></div>

                <h3 class="epd-h3" id="acompanhar">Acompanhar <small>não cobra</small></h3>
                <div class="epd-rota">
                    <span class="epd-metodo">GET</span>
                    <code>/{{ $cab['versao'] }}/consultas/{protocolo}</code>
                    <button type="button" class="epd-btn" data-epd-copiar="texto" data-texto="{{ $pagina['acompanhar_url'] }}">Copiar</button>
                </div>
                <ul class="epd-linhas">
                    <li class="epd-linha">
                        <div class="epd-nome"><span class="epd-campo">protocolo</span><span class="epd-tipo">string · caminho · <span class="is-req">obrigatório</span></span></div>
                        <div class="epd-desc"><p>Recebido no <code class="epd-c">202</code> do POST; use o caminho de <code class="epd-c">consultar_em</code>. Enquanto processa, o GET responde <code class="epd-c">202</code> de novo.</p></div>
                    </li>
                </ul>

                <h3 class="epd-h3" id="retorno">Retorno <small><code class="epd-c">data[0]</code></small></h3>
                <div class="epd-lista-cab">
                    <p>{{ $pagina['total_campos'] }} {{ $pagina['total_campos'] === 1 ? 'campo' : 'campos' }}. Ausente na origem volta <code class="epd-c">null</code>, nunca <code class="epd-c">0</code> nem texto vazio.</p>
                    <label class="epd-filtro">
                        <input type="search" placeholder="Filtrar campo" autocomplete="off" aria-label="Filtrar campos do retorno" data-epd-filtro>
                        <span data-epd-contagem>{{ $pagina['total_campos'] }}</span>
                    </label>
                </div>
                <ul class="epd-linhas" data-epd-campos>
                    @include('autenticado.apis.partials.doc-campos', ['nos' => $pagina['campos']])
                </ul>
                <p class="epd-vazio" data-epd-vazio hidden>Nenhum campo com esse nome. Esc limpa o filtro.</p>
                <p class="epd-nota">Contrato <code class="epd-c">{{ $cab['versao'] }}</code>, informado em <code class="epd-c">header.api_version</code>. Campo novo opcional pode aparecer sem mudar a versão, e o seu parser precisa ignorar o que não conhece. Remover, renomear ou mudar o tipo de um campo é versão nova, publicada em paralelo e com prazo anunciado.</p>

                @include('autenticado.apis.partials.doc-exemplo', ['card' => $pagina['exemplos']['acompanhar']])
            </section>

            {{-- ══════ PREÇO ══════ --}}
            <section class="epd-secao" id="preco">
                <h2 class="epd-h2">Preço</h2>
                <div class="epd-lead"><p>{!! $preco['lead'] !!}</p></div>
                <div class="epd-preco-topo">
                    @foreach ($preco['topo'] as $item)
                        <div><span>{{ $item['rotulo'] }}</span><b>{{ $item['valor'] }}</b><small>{{ $item['nota'] }}</small></div>
                    @endforeach
                </div>
                @if ($preco['volume'] !== null)
                    <div class="epd-volume" data-preco-volume>
                        <h3 class="epd-h3" id="volume">{{ $preco['volume']['titulo'] }}</h3>
                        @if ($preco['volume']['conta'] !== null)
                            <p class="epd-volume__conta" data-preco-volume-conta><b>{{ $preco['volume']['conta'] }}</b></p>
                        @endif
                        <p class="epd-nota">{{ $preco['volume']['regra'] }} <a href="{{ $preco['volume']['link'] }}" target="_blank" rel="noopener">Como funciona o desconto por volume</a></p>
                    </div>
                @endif

                @if ($preco['lista'] !== [])
                    <h3 class="epd-h3" id="por-uf">Por UF <small>{{ $preco['da_conta'] ? 'preços da sua conta' : ($preco['por_referencia'] ? 'referência no avulso' : 'total no avulso') }}</small></h3>
                    <div class="epd-ufs">
                        @foreach ($preco['lista'] as $uf)
                            <div @class(['epd-uf', 'is-min' => $uf['extremo'] === 'min', 'is-max' => $uf['extremo'] === 'max', 'is-fora' => $uf['valor'] === null]) data-preco-uf="{{ $uf['uf'] }}">
                                <span>{{ $uf['uf'] }}</span>
                                <b>{{ $uf['valor'] === null ? ($preco['por_referencia'] ? 'sem referência' : 'fora da venda') : number_format($uf['valor'], 2, ',', '.') }}</b>
                            </div>
                        @endforeach
                    </div>
                @endif
                <p class="epd-nota">{!! $preco['nota'] !!}</p>

                @include('autenticado.apis.partials.doc-exemplo', ['card' => $pagina['exemplos']['orcar']])

                <details class="epd-mais">
                    <summary>Como ler o orçamento</summary>
                    @include('api_docs.partials.orcamento')
                </details>
            </section>

            {{-- ══════ ERROS ══════ --}}
            <section class="epd-secao" id="erros">
                <h2 class="epd-h2">Erros</h2>
                <div class="epd-lead"><p>Sucesso e erro usam o mesmo envelope: leia <code class="epd-c">code</code>, <code class="epd-c">code_message</code> e <code class="epd-c">errors</code>. Resultado da origem vem em <code class="epd-c">code</code> 6xx com HTTP 200; recusa na porta espelha o status HTTP. No suporte, cite o <code class="epd-c">header.request_id</code>.</p></div>
                <div class="epd-tabela">
                    <table class="epd-erros">
                        <thead><tr><th>Classe</th><th>Códigos</th><th>Cobrança</th><th>Repetir</th></tr></thead>
                        <tbody>
                            @foreach ($pagina['erros'] as $linha)
                                @if ($linha['antes_de_executar'])
                                    <tr class="is-sep"><td colspan="4">Antes de executar</td></tr>
                                @endif
                                <tr>
                                    <td><div class="epd-classe">{{ $linha['classe'] }}</div><div class="epd-sig">{{ $linha['significa'] }}</div></td>
                                    <td>
                                        <div class="epd-cods">
                                            @foreach ($linha['codigos'] as $codigo)
                                                <button type="button" data-epd-cod="{{ $codigo }}" aria-pressed="{{ $codigo === $pagina['codigos']['inicial'] ? 'true' : 'false' }}">{{ $codigo }}</button>
                                            @endforeach
                                        </div>
                                    </td>
                                    <td @class(['is-cobra' => $linha['cobra'] === 'cobra', 'is-devolve' => $linha['cobra'] === 'devolve', 'is-apagado' => $linha['cobra'] === 'não cobra'])>{{ $linha['cobra'] }}</td>
                                    <td @class(['is-apagado' => in_array($linha['repetir'], ['não', ''], true)])>{{ $linha['repetir'] }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
                <div class="epd-exemplo" data-epd-codigos>
                    @foreach ($pagina['codigos']['paineis'] as $painel)
                        <div data-epd-cod-pane="{{ $painel['codigo'] }}" @if ($painel['codigo'] !== $pagina['codigos']['inicial']) hidden @endif>
                            <div class="epd-ex-cab">
                                <div class="epd-ex-nome"><b>{{ $painel['codigo'] }}</b>{{ $painel['classe'] }}</div>
                                <button type="button" class="epd-btn" data-epd-copiar="cod">Copiar</button>
                            </div>
                            <pre><code>{!! $painel['html'] !!}</code></pre>
                            <div class="epd-ex-pe"><p>{!! $painel['legenda'] !!}</p></div>
                        </div>
                    @endforeach
                </div>
            </section>

            {{-- ══════ LIMITES ══════ --}}
            <section class="epd-secao" id="limites">
                <h2 class="epd-h2">Limites</h2>
                <dl class="epd-fatos">
                    @foreach ($pagina['limites']['numeros'] as $numero)
                        <div><dt>{{ $numero['rotulo'] }}</dt><dd>{{ $numero['valor'] }}</dd></div>
                    @endforeach
                </dl>
                @if ($pagina['limites']['observacao'])
                    <p class="epd-nota">{!! $pagina['limites']['observacao'] !!}</p>
                @endif
                <p class="epd-nota">Números medidos em produção. "Não medido" é falta de amostra, nunca estimativa.</p>
            </section>

            {{-- ══════ PRÓXIMOS PASSOS ══════ --}}
            <section class="epd-secao" id="proximos">
                <h2 class="epd-h2">Próximos passos</h2>
                <div class="epd-proximos">
                    <a href="{{ $guiaUrl }}#auth" @if ($guiaExterno) target="_blank" rel="noopener" @endif><strong>Autenticação e tokens</strong><span>Bearer, escopo e teste grátis em <code class="epd-c">GET /v1/token</code>.</span></a>
                    <a href="{{ $guiaUrl }}#orcamento" @if ($guiaExterno) target="_blank" rel="noopener" @endif><strong>Orçamento</strong><span>Motivo do preço, piso mínimo e cota.</span></a>
                    <a href="{{ $guiaUrl }}#webhook" @if ($guiaExterno) target="_blank" rel="noopener" @endif><strong>Webhook de conclusão</strong><span>Aviso assinado quando o pedido termina.</span></a>
                    <a href="{{ $guiaUrl }}#erros" @if ($guiaExterno) target="_blank" rel="noopener" @endif><strong>Erros e estornos</strong><span>O que cobra, o que volta e quando repetir.</span></a>
                    <a href="{{ \App\Support\Marca::urlApi('/openapi.json') }}" target="_blank" rel="noopener"><strong>OpenAPI e Postman</strong><span>Importe por link e teste os três passos.</span></a>
                    <a href="{{ $voltarUrl }}" @if ($interno($voltarUrl)) data-link @endif><strong>{{ $voltarRotulo }}</strong><span>As outras consultas, no mesmo formato.</span></a>
                </div>
                <p class="epd-fim">Vai integrar em volume? Conte quantos pedidos e em quais UFs. <a href="{{ $suporteUrl }}" @if ($interno($suporteUrl)) data-link @endif>Falar com a gente</a></p>
            </section>
        </main>
    </div>
</div>

<script>
    /**
     * Comportamentos da página, num script só. Roda no full-load e de novo a cada navegação SPA
     * (o `spa.js` reexecuta os `<script>` do `#app`), então tudo é idempotente e preso à raiz.
     */
    (function () {
        var raizes = document.querySelectorAll('[data-epd]');
        var raiz = raizes[raizes.length - 1];
        if (!raiz || raiz.dataset.epdLigado === '1') return;
        raiz.dataset.epdLigado = '1';

        var CHAVE_LINGUAGEM = 'od-doc-linguagem';
        var todos = function (seletor, base) { return Array.prototype.slice.call((base || raiz).querySelectorAll(seletor)); };

        // ── linguagem: uma escolha vale para todos os cards ────────────────────────────────
        function linguagem(lang) {
            todos('[data-epd-card]').forEach(function (card) {
                if (!card.querySelector('[data-pane-codigo="' + lang + '"]')) return;
                todos('[data-aba-codigo]', card).forEach(function (b) { b.setAttribute('aria-pressed', b.dataset.abaCodigo === lang ? 'true' : 'false'); });
                todos('[data-pane-codigo]', card).forEach(function (p) { p.hidden = p.dataset.paneCodigo !== lang; });
            });
        }
        try { var salva = localStorage.getItem(CHAVE_LINGUAGEM); if (salva) linguagem(salva); } catch (e) {}

        // ── copiar ─────────────────────────────────────────────────────────────────────────
        function copiar(botao, texto) {
            var rotulo = botao.textContent;
            var feito = function () { botao.textContent = 'Copiado'; setTimeout(function () { botao.textContent = rotulo; }, 1400); };
            var reserva = function () {
                var campo = document.createElement('textarea');
                campo.value = texto; campo.setAttribute('readonly', '');
                campo.style.position = 'fixed'; campo.style.opacity = '0';
                document.body.appendChild(campo); campo.select();
                try { document.execCommand('copy'); feito(); } catch (e) {}
                document.body.removeChild(campo);
            };
            if (navigator.clipboard && window.isSecureContext) navigator.clipboard.writeText(texto).then(feito, reserva);
            else reserva();
        }
        function textoVisivel(base, seletor) {
            var alvo = todos(seletor, base).filter(function (el) { return !el.hidden; })[0];
            var code = alvo && alvo.querySelector('code');
            return code ? code.textContent : '';
        }

        raiz.addEventListener('click', function (e) {
            var b = e.target.closest('button');
            if (!b || !raiz.contains(b)) return;
            var card = b.closest('[data-epd-card]');

            if (b.dataset.abaCodigo) {
                linguagem(b.dataset.abaCodigo);
                try { localStorage.setItem(CHAVE_LINGUAGEM, b.dataset.abaCodigo); } catch (err) {}
            } else if (b.dataset.epdResp && card) {
                todos('[data-epd-resp]', card).forEach(function (x) { x.setAttribute('aria-pressed', x === b ? 'true' : 'false'); });
                todos('[data-epd-resp-pane]', card).forEach(function (p) { p.hidden = p.dataset.epdRespPane !== b.dataset.epdResp; });
            } else if (b.hasAttribute('data-epd-expandir')) {
                var recorte = b.closest('[data-epd-resp-pane]').querySelector('.epd-recorte');
                var aberto = recorte.classList.toggle('is-fechado') === false;
                b.setAttribute('aria-expanded', aberto ? 'true' : 'false');
                b.textContent = aberto ? b.dataset.rotuloAberto : b.dataset.rotuloFechado;
            } else if (b.dataset.epdCod) {
                var cod = b.dataset.epdCod;
                todos('[data-epd-cod]').forEach(function (x) { x.setAttribute('aria-pressed', x.dataset.epdCod === cod ? 'true' : 'false'); });
                var caixa = raiz.querySelector('[data-epd-codigos]');
                todos('[data-epd-cod-pane]', caixa).forEach(function (p) { p.hidden = p.dataset.epdCodPane !== cod; });
                if (caixa.getBoundingClientRect().top > window.innerHeight - 140) caixa.scrollIntoView({ block: 'nearest', behavior: 'smooth' });
            } else if (b.dataset.epdCopiar === 'texto') {
                copiar(b, b.dataset.texto || '');
            } else if (b.dataset.epdCopiar === 'req' && card) {
                copiar(b, textoVisivel(card, '[data-pane-codigo]'));
            } else if (b.dataset.epdCopiar === 'resp' && card) {
                copiar(b, textoVisivel(card, '[data-epd-resp-pane]'));
            } else if (b.dataset.epdCopiar === 'cod') {
                var code = b.closest('[data-epd-cod-pane]').querySelector('code');
                copiar(b, code ? code.textContent : '');
            }
        });

        // ── filtro do retorno: abre a lista filha quando o termo casa dentro dela ───────────
        var filtro = raiz.querySelector('[data-epd-filtro]');
        var lista = raiz.querySelector('[data-epd-campos]');
        function aplicar(li, termo, paiCasa) {
            var casa = paiCasa || !termo || (li.dataset.busca || '').indexOf(termo) !== -1;
            var detalhes = li.querySelector(':scope > .epd-desc > details');
            if (!detalhes) { li.hidden = !casa; return casa ? 1 : 0; }
            var n = 0;
            Array.prototype.forEach.call(detalhes.querySelector('.epd-linhas').children, function (f) { n += aplicar(f, termo, casa); });
            li.hidden = !casa && n === 0;
            if (termo && n > 0 && !casa) detalhes.open = true;
            return n;
        }
        function filtrar() {
            var termo = (filtro.value || '').trim().toLowerCase();
            var total = 0;
            Array.prototype.forEach.call(lista.children, function (li) { total += aplicar(li, termo, false); });
            raiz.querySelector('[data-epd-contagem]').textContent = String(total);
            raiz.querySelector('[data-epd-vazio]').hidden = total !== 0;
        }
        if (filtro && lista) {
            filtro.addEventListener('input', filtrar);
            filtro.addEventListener('keydown', function (e) { if (e.key === 'Escape') { filtro.value = ''; filtrar(); } });
        }

        // ── índice: marca a seção em leitura ──────────────────────────────────────────────
        var links = {};
        todos('[data-epd-ir]').forEach(function (a) { links[a.dataset.epdIr] = a; });
        var ordem = Object.keys(links);
        if ('IntersectionObserver' in window && ordem.length) {
            var visiveis = {};
            var observador = new IntersectionObserver(function (entradas) {
                entradas.forEach(function (en) { visiveis[en.target.id] = en.isIntersecting; });
                var atual = null;
                for (var i = 0; i < ordem.length; i++) { if (visiveis[ordem[i]]) { atual = ordem[i]; break; } }
                if (!atual) return;
                ordem.forEach(function (id) { links[id].classList.toggle('is-ativo', id === atual); });
            }, { rootMargin: '-88px 0px -55% 0px', threshold: 0 });
            ordem.forEach(function (id) { var alvo = document.getElementById(id); if (alvo) observador.observe(alvo); });
            window._cleanupFunctions = window._cleanupFunctions || {};
            window._cleanupFunctions.apiDocIndice = function () { observador.disconnect(); };
        }
    })();
</script>
