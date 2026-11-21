@php
    /**
     * Catálogo de integração. Tudo o que decide "existe / disponível / quanto custa" já veio
     * resolvido do CatalogoApiService — que por sua vez lê do MESMO gate que a venda usa. Esta
     * view não recalcula nada: só apresenta.
     */
    $grupos = $grupos ?? [];
    $resumo = $resumo ?? ['total' => 0, 'disponiveis' => 0, 'orgaos' => 0, 'integraveis' => 0];
    $codigos = $codigos ?? [];
    $codigosPermanentes = $codigosPermanentes ?? [];
    $tipoPessoa = $tipoPessoa ?? null;

    $moeda = fn ($v) => 'R$ '.number_format((float) $v, 2, ',', '.');


    $esferas = collect($grupos)->flatMap(fn ($g) => $g['fontes'])
        ->pluck('esfera_label', 'esfera')->filter()->unique()->sort()->all();
@endphp

@isset($seo)
    <span hidden data-seo-title>{{ $seo['title'] ?? '' }}</span>
    <span hidden data-seo-canonical>{{ $seo['canonical'] ?? '' }}</span>
@endisset

<div class="od-api">

    <section class="od-api__hero">
        <div class="od-api__wrap">
            <p class="od-api__eyebrow">Catálogo de integração</p>
            <h1 class="od-api__title">APIs de consulta a fontes oficiais</h1>
            <p class="od-api__lede">
                Cada consulta que o OficialData executa, descrita como contrato: de que órgão o dado vem,
                o que você manda, como ela se comporta quando a origem demora ou recusa, quanto custa e
                o que cada código de retorno significa.
            </p>

            <div style="display:flex;flex-wrap:wrap;align-items:center;gap:16px;margin-top:24px;">
                <a class="btn-cta" href="{{ $urlDocs }}">Acessar portal da API <span aria-hidden="true">→</span></a>
                <a href="{{ route('app.apis.tokens') }}" style="display:inline-flex;align-items:center;justify-content:center;min-height:44px;padding:10px 16px;border:1px solid #cddcf1;border-radius:6px;font-size:14px;font-weight:600;color:#ffffff;text-decoration:underline;text-underline-offset:4px;">Criar token</a>
                <span style="font-size:14px;color:#cddcf1;">Documentação, endpoints e exemplos de integração</span>
            </div>

            <div class="od-api__numeros">
                <div class="od-api__numero">
                    <strong>{{ $resumo['total'] }}</strong>
                    <span>consultas no catálogo</span>
                </div>
                <div class="od-api__numero">
                    <strong>{{ $resumo['disponiveis'] }}</strong>
                    <span>disponíveis hoje na plataforma</span>
                </div>
                <div class="od-api__numero">
                    <strong>{{ $resumo['orgaos'] }}</strong>
                    <span>órgãos de origem</span>
                </div>
            </div>

            {{--
                🔴 O aviso de estágio é obrigatório, fica ACIMA da lista e é DERIVADO.

                Até 2026-08-31 esta frase era fixa: "A API está em construção... o que ainda não
                existe é a porta de integração". Era verdade quando foi escrita e virou mentira em
                28/08, quando três fontes ganharam endpoint que cobra. Numa página pública e
                indexada, isso é dizer ao prospecto que o produto não existe enquanto ele fatura —
                o espelho do defeito que a frase original queria evitar (anunciar porta que não
                existe). Contar o catálogo resolve os dois lados de uma vez.

                A contagem vem de `EspecificacaoApi::integravel()`, nunca do `api_estado` do
                catálogo público: aquele diz que a fonte está PRONTA para virar API; este diz que
                a rota existe.
            --}}
            @if (($apisAbertas ?? 0) === 0)
                <p class="od-api__aviso">
                    <strong>A API está em construção.</strong>
                    Todas as consultas abaixo já rodam hoje dentro da plataforma, pela tela. O que ainda não
                    existe é a porta de integração — e este catálogo é exatamente o contrato que ela vai
                    expor. Se você quer integrar, <a href="/agendar" style="color:#fff;">fale com a gente</a>:
                    a ordem de liberação segue quem pediu.
                </p>
            @else
                <p class="od-api__aviso">
                    <strong>{{ $apisAbertas }} {{ $apisAbertas === 1 ? 'consulta já responde' : 'consultas já respondem' }} por API.</strong>
                    Autenticação por <code>Bearer</code>, orçamento antes da cobrança e resultado por
                    protocolo — a documentação está em
                    <a href="{{ $urlDocs ?? '' }}" style="color:#fff;text-decoration:underline;">api.oficialdata.com.br</a>.
                    As demais consultas deste catálogo rodam hoje pela tela e ainda não têm porta de
                    integração; se você precisa de uma delas,
                    <a href="/agendar" style="color:#fff;">fale com a gente</a> — a ordem de liberação
                    segue quem pediu.
                </p>
            @endif
        </div>
    </section>

    <div class="od-api__controles">
        <div class="od-api__wrap od-api__controles-inner">
            <input
                type="search"
                class="od-api__busca"
                placeholder="Buscar por consulta ou órgão…"
                aria-label="Buscar no catálogo de APIs"
                data-api-busca
            >

            <div class="od-api__filtros" role="group" aria-label="Filtrar por esfera">
                <button type="button" class="od-api__filtro" aria-pressed="true" data-api-filtro="esfera" data-valor="">Todas</button>
                @foreach ($esferas as $chave => $label)
                    <button type="button" class="od-api__filtro" aria-pressed="false" data-api-filtro="esfera" data-valor="{{ $chave }}">{{ $label }}</button>
                @endforeach
            </div>

            <div class="od-api__filtros" role="group" aria-label="Filtrar por tipo de documento">
                <a class="od-api__filtro" href="/apis" aria-pressed="{{ $tipoPessoa === null ? 'true' : 'false' }}">CPF e CNPJ</a>
                <a class="od-api__filtro" href="/apis?pessoa=pf" aria-pressed="{{ $tipoPessoa === 'PF' ? 'true' : 'false' }}">Só CPF</a>
                <a class="od-api__filtro" href="/apis?pessoa=pj" aria-pressed="{{ $tipoPessoa === 'PJ' ? 'true' : 'false' }}">Só CNPJ</a>
            </div>
        </div>
    </div>

    <div class="od-api__wrap">
        @foreach ($grupos as $chaveGrupo => $grupo)
            <section class="od-api__grupo" data-api-grupo>
                <h2 class="od-api__grupo-titulo">{{ $grupo['label'] }}</h2>
                <p class="od-api__grupo-conta">{{ count($grupo['fontes']) }} {{ count($grupo['fontes']) === 1 ? 'consulta' : 'consultas' }}</p>

                <div class="od-api__grid">
                    @foreach ($grupo['fontes'] as $fonte)
                        @php
                            // Índice de busca no servidor: o filtro do cliente compara contra esta
                            // string, então acento e caixa não mudam o resultado.
                            // A COBERTURA entra no índice quando é lista CURTA: quem digita
                            // "Piumhi" procura a fonte que atende Piumhi, e o município não está
                            // no nome nem na descrição. Cobertura grande fica de fora — 71 nomes
                            // por card engordariam a página para responder o que a página da
                            // fonte já responde. Mesma regra do `data-busca` do catálogo logado.
                            $cobertura = match ($fonte['chave']) {
                                'cnd_municipal' => collect(\App\Services\Consultas\Cobertura\CoberturaCndMunicipal::porUf())
                                    ->flatten(1)->pluck('cidade')->implode(' '),
                                default => '',
                            };
                            $indice = \Illuminate\Support\Str::of(
                                $fonte['nome'].' '.$fonte['orgao_nome'].' '.$fonte['descricao'].' '.$fonte['chave'].' '.$cobertura
                            )->ascii()->lower();
                            $criticos = collect($fonte['comportamento'])->take(2);
                        @endphp

                        <a
                            class="od-api-card"
                            href="/apis/{{ $fonte['slug_publico'] ?? $fonte['chave'] }}"
                            data-api-fonte
                            data-esfera="{{ $fonte['esfera'] }}"
                            data-indice="{{ $indice }}"
                        >
                            <div class="od-api-card__topo">
                                @if ($fonte['orgao_logo'])
                                    <img class="od-api-card__logo" src="{{ asset($fonte['orgao_logo']) }}" alt="" loading="lazy" decoding="async" width="38" height="38"
                                         style="background-color:{{ $fonte['orgao_logo_fundo'] ?? '#ffffff' }};padding:4px">
                                @else
                                    {{-- Sem brasão: a placa com a sigla da fonte, a mesma peça que o
                                         catálogo logado desenha. --}}
                                    <x-marca-fonte :chave="$fonte['chave']" :nome="$fonte['nome']"
                                                   :cor="\App\Support\CorCategoria::de($fonte['grupo'] ?? null)"
                                                   :px="38" />
                                @endif
                                <div style="min-width:0;">
                                    <p class="od-api-card__orgao">{{ $fonte['orgao_nome'] ?: 'Origem múltipla' }}</p>
                                    {{-- O `<span>` interno carrega o corte de duas linhas; o tooltip fica no
                                         `<p>`, que não corta nada — ver o bloco de procedência no CSS. --}}
                                    <p class="od-api-card__nome" data-od-tip="{{ $fonte['nome'] }}"><span>{{ $fonte['nome'] }}</span></p>
                                </div>
                            </div>

                            @if ($fonte['descricao'])
                                <p class="od-api-card__desc">{{ $fonte['descricao'] }}</p>
                            @endif

                            <div class="od-api__chips">
                                <span class="od-api__chip">{{ $fonte['documentos_aceitos_label'] }}</span>
                                @foreach ($criticos as $clausula)
                                    {{--
                                        O nível vem do serviço e é respeitado como está. Colapsar
                                        `info` em `atencao` pintava de amarelo cláusula que é boa
                                        notícia — "Bloqueio estornado" aparecia com cara de risco.
                                    --}}
                                    <span class="od-api__chip od-api__chip--{{ $clausula['nivel'] }}">{{ $clausula['rotulo'] }}</span>
                                @endforeach
                            </div>

                            <div class="od-api-card__rodape">
                                <span class="od-api-card__preco">
                                    {{ $moeda($fonte['preco']) }}
                                    @if ($fonte['preco_a_partir_de'])
                                        <small>a partir de — varia por cartório</small>
                                    @else
                                        <small>por consulta</small>
                                    @endif
                                </span>
                                {{-- Canto do rodapé: procedência em cima, estado embaixo. Fora do
                                     fluxo do título de propósito — na linha do órgão o selo roubava
                                     largura e o nome da consulta passava a cortar em "Cadastro e
                                     situação do…"; e fora da fileira de chips porque chip ali é
                                     COMPORTAMENTO da fonte, outro eixo. --}}
                                <span class="od-api-card__canto">
                                    @if (($fonte['origem']['externo'] ?? false))
                                        <x-selo-fornecedor-externo :aviso="$fonte['origem']['aviso']" />
                                    @endif
                                    <span class="od-api__chip {{ $fonte['estado'] === 'disponivel' ? 'od-api__chip--ok' : '' }}">
                                        {{ $fonte['estado_label'] }}
                                    </span>
                                </span>
                            </div>
                        </a>
                    @endforeach
                </div>
            </section>
        @endforeach

        <p class="od-api__vazio" data-api-vazio hidden>Nenhuma consulta encontrada para esta busca.</p>
    </div>

    <section class="od-api__secao">
        <div class="od-api__wrap">
            <h2 class="od-api__secao-titulo">Códigos de retorno</h2>
            <p class="od-api__secao-sub">
                O mesmo mapa que o motor usa para classificar em produção. A resposta HTTP é sempre
                <span class="od-api__mono">200</span> — o resultado real está no campo
                <span class="od-api__mono">code</span> do corpo. A coluna que costuma faltar em catálogo
                de API é a do dinheiro: aqui ela vem junto.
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
                    sozinhos — a fonte sai do ar na hora e um humano é avisado, em vez de a chamada
                    entrar numa escada de retentativa que nunca vai dar certo.
                </p>
            @endif
        </div>
    </section>

    <section class="od-api__cta">
        <div class="od-api__wrap">
            <h2>Quer integrar alguma destas?</h2>
            <p>
                Conte qual consulta e qual volume. A ordem de liberação da API segue a demanda real —
                e quem pede antes ajuda a definir o formato do contrato.
            </p>
            <a class="od-button od-button--primary" href="/agendar">Falar sobre integração</a>
        </div>
    </section>
</div>

<script>
(function () {
    // Busca e filtro no cliente. Progressivos de propósito: sem JS a lista inteira já está na
    // tela e continua navegável — o catálogo é conteúdo, não aplicação.
    //
    // 🔴 Ancora por `querySelector`, nunca por `document.currentScript`: o `spa.js` reinjeta os
    // scripts inline da página nova (`executarScripts`), e num script recriado dessa forma
    // `currentScript` é null — o boot morreria com TypeError só na navegação por SPA, que é
    // justamente o caminho que ninguém testa recarregando a página.
    var escopo = document.querySelector('.od-api');
    if (!escopo) { return; }

    var busca = escopo.querySelector('[data-api-busca]');
    var cards = Array.prototype.slice.call(escopo.querySelectorAll('[data-api-fonte]'));
    var grupos = Array.prototype.slice.call(escopo.querySelectorAll('[data-api-grupo]'));
    var vazio = escopo.querySelector('[data-api-vazio]');
    var botoes = Array.prototype.slice.call(escopo.querySelectorAll('[data-api-filtro="esfera"]'));
    var esferaAtiva = '';

    function normalizar(texto) {
        return (texto || '')
            .toLowerCase()
            .normalize('NFD')
            .replace(/[\u0300-\u036f]/g, '');
    }

    function aplicar() {
        var termo = normalizar(busca ? busca.value.trim() : '');
        var visiveis = 0;

        cards.forEach(function (card) {
            var casaTermo = termo === '' || (card.dataset.indice || '').indexOf(termo) !== -1;
            var casaEsfera = esferaAtiva === '' || card.dataset.esfera === esferaAtiva;
            var mostrar = casaTermo && casaEsfera;
            card.hidden = !mostrar;
            if (mostrar) { visiveis++; }
        });

        // Grupo sem card visível some junto com o título — senão a página fica cheia de
        // cabeçalho de seção vazia, que parece resultado e não é.
        grupos.forEach(function (grupo) {
            var algum = grupo.querySelector('[data-api-fonte]:not([hidden])');
            grupo.hidden = !algum;
        });

        if (vazio) { vazio.hidden = visiveis !== 0; }
    }

    if (busca) { busca.addEventListener('input', aplicar); }

    botoes.forEach(function (botao) {
        botao.addEventListener('click', function () {
            esferaAtiva = botao.dataset.valor || '';
            botoes.forEach(function (b) {
                b.setAttribute('aria-pressed', b === botao ? 'true' : 'false');
            });
            aplicar();
        });
    });
})();
</script>
