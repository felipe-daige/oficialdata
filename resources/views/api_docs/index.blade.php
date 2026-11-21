{{--
    Índice da doc pública. Vive fora do login por decisão: quem está avaliando a integração ainda
    não tem conta, e exigir cadastro para LER o contrato é o atrito que faz o avaliador desistir
    antes de descobrir o preço.

    Todo conteúdo de contrato vem da `EspecificacaoApi`, como na página de cada fonte. Aqui só há
    o texto de transporte (autenticação, envelope, ciclo do 202) — que é do envelope, não de
    nenhuma fonte, e por isso não tem spec de onde sair.
--}}
@php
    $versao = config('api.versao', 'v1');
    $base = \App\Support\Marca::urlApi();
    $moeda = fn (?float $v) => $v === null ? null : 'R$ '.number_format($v, 2, ',', '.');

    /*
     * 🔴 O menor preço da spec, e rotulado como TABELA. `precos()` aqui roda SEM `user_id` — não
     * existe usuário numa página pública — e sem contexto o resolvedor cai no tier "demais", o
     * mais caro. Publicar isso como "o preço" seria a doc contradizendo a fatura de quem assina;
     * publicar como teto ("a partir de", "assinatura reduz") é verdade em todos os tiers.
     */
    $contextoPrecos = $contextoPrecos ?? [];
    $tetoDe = function ($spec) use ($contextoPrecos) {
        $validos = array_filter($spec->precos($contextoPrecos), fn ($p) => $p !== null);

        return $validos === [] ? null : min($validos);
    };
@endphp

<link rel="stylesheet" href="{{ asset('css/api-documentacao.css') }}?v={{ filemtime(public_path('css/api-documentacao.css')) }}">
<script src="{{ asset('js/api-documentacao.js') }}?v={{ filemtime(public_path('js/api-documentacao.js')) }}" defer></script>
<div class="api-referencia" data-api-referencia>

    {{-- Referência em Inter, com catálogo inspirado na etapa de seleção de fontes. --}}
    <div class="api-ref-abertura">
        <p class="eyebrow">{{ \App\Support\Marca::nome() }} · API {{ $versao }} · Referência</p>
        <h1>API {{ \App\Support\Marca::nome() }}</h1>
    </div>

    {{-- 🔴 O ponteiro para o guia vem ANTES do transporte, e não no rodapé: quem abre esta página
         sem nunca ter integrado precisa da ordem de uso, não da lista de endpoints. Mandá-lo
         direto para a referência é o que faz o avaliador ler quatro cartões e sair sem saber por
         onde começar. --}}
    <details class="api-ref-primeiros-passos">
        <summary>Como integrar <span>Autenticação, fluxo e respostas</span></summary>
    <div class="note note--accent docs-comece">
        <span class="note-label">Comece por aqui</span>
        <p>
            <a href="{{ $urlGuia ?? \App\Support\Marca::urlApi('/guia') }}"><strong>Guia de integração da cadeia do
            registro de imóveis</strong></a> — a ordem de uso em prosa: do cadastro à primeira chamada
            paga, com <code>curl</code> de cada passo, preço por estado e os erros de leitura que
            custam dinheiro. Esta página é a referência; o guia é o caminho.
        </p>
    </div>

    {{-- ============ TRANSPORTE ============ --}}
    <div class="grid gap-4 lg:grid-cols-3 mt-8">

        <section class="border border-gray-300 rounded bg-white p-4 sm:p-5">
            <h2 class="text-sm font-semibold text-gray-900">1. Autenticação</h2>
            <p class="text-sm text-gray-600 leading-relaxed mt-2">
                <code class="font-mono bg-gray-100 rounded px-1">Authorization: Bearer &lt;token&gt;</code>, e só.
                Token na query string é recusado — a URL vive em log de proxy e no <code class="font-mono bg-gray-100 rounded px-1">Referer</code>.
            </p>
            <p class="text-sm text-gray-600 leading-relaxed mt-2">
                Cada token carrega os escopos das fontes que pode chamar
                (<code class="font-mono bg-gray-100 rounded px-1">consultas:{fonte}</code>). Emita em
                <strong>Minha conta &rsaquo; APIs &rsaquo; Tokens</strong>.
            </p>
            <p class="text-sm text-gray-600 leading-relaxed mt-2">
                Confira o token com <code class="font-mono bg-gray-100 rounded px-1">GET /{{ $versao }}/token</code>
                antes de gastar: ele diz quem você é, o que pode e até quando — sem cobrar.
            </p>
        </section>

        <section class="border border-gray-300 rounded bg-white p-4 sm:p-5">
            <h2 class="text-sm font-semibold text-gray-900">2. Ciclo de uma consulta</h2>
            <ol class="text-sm text-gray-600 leading-relaxed mt-2 space-y-1.5 list-decimal list-inside">
                <li><code class="font-mono bg-gray-100 rounded px-1">POST /{{ $versao }}/orcamento/{fonte}</code> — preço e disponibilidade do alvo. Não cobra.</li>
                <li><code class="font-mono bg-gray-100 rounded px-1">POST /{{ $versao }}/consultas/{fonte}</code> — executa e debita. Responde <strong>202</strong> com protocolo.</li>
                <li><code class="font-mono bg-gray-100 rounded px-1">GET /{{ $versao }}/consultas/{protocolo}</code> — o resultado. Não cobra e não chama a origem de novo.</li>
                <li><code class="font-mono bg-gray-100 rounded px-1">GET /{{ $versao }}/consultas/{protocolo}/documento</code> — o arquivo, quando a fonte emite um.</li>
                <li><code class="font-mono bg-gray-100 rounded px-1">POST /{{ $versao }}/consultas/{protocolo}/leitura</code> — opcional, só matrícula e inteiro teor: a IA lê o PDF e devolve os dados em JSON. Cobra à parte (R$ {{ number_format((float) config('api.leitura_matricula.preco_avulso', 2.90), 2, ',', '.') }}; R$ {{ number_format((float) config('api.leitura_matricula.preco_assinante', 1.90), 2, ',', '.') }} no Integrador); acompanhe por <code class="font-mono bg-gray-100 rounded px-1">GET</code> no mesmo endereço.</li>
            </ol>
            <p class="text-sm text-gray-600 leading-relaxed mt-2">
                Basta enviar o token e os dados no passo 2. Cada POST inicia uma nova consulta,
                mesmo com dados iguais, com protocolo e cobrança próprios.
                Recebeu o protocolo? Acompanhe por GET.
            </p>
        </section>

        <section class="border border-gray-300 rounded bg-white p-4 sm:p-5">
            <h2 class="text-sm font-semibold text-gray-900">3. O envelope</h2>
            <p class="text-sm text-gray-600 leading-relaxed mt-2">
                Toda resposta usa o mesmo envelope, <strong>inclusive as de erro</strong>.
                <code class="font-mono bg-gray-100 rounded px-1">header.billable</code> diz se aquela chamada foi
                faturada e <code class="font-mono bg-gray-100 rounded px-1">header.price</code> o que foi
                <em>debitado</em> — não o de tabela.
            </p>
            <p class="text-sm text-gray-600 leading-relaxed mt-2">
                <code class="font-mono bg-gray-100 rounded px-1">data</code> é sempre lista, mesmo com um item só.
                <code class="font-mono bg-gray-100 rounded px-1">header.request_id</code> é o número a citar no chamado.
            </p>
            <p class="text-sm text-gray-600 leading-relaxed mt-2">
                Máquina: <a href="{{ \App\Support\Marca::urlApi('/openapi.json') }}"
                   class="font-semibold text-gray-900 underline">openapi.json</a> (OpenAPI 3.1, gerado do
                mesmo catálogo que gera esta página).
            </p>
        </section>
    </div>

    </details>
    {{-- Catálogo compartilhado entre referência pública e portal, com preços do contexto. --}}
    @php
        $ordenar = function (array $lista) {
            uasort($lista, fn ($a, $b) => strcasecmp($a->nome(), $b->nome()));

            return $lista;
        };

        $disponiveis = $ordenar(array_filter($specs, fn ($s) => $s->integravel()));

        /*
         * Destaques (Felipe, 11/11/2026): a cadeia do registro de imóveis abre o catálogo, na
         * ordem de uso — achar o imóvel, ler a matrícula, certidão com fé pública. A lista sai
         * de `api.onr_taxas`, que já é quem define as três; cada spec aparece UMA vez, então o
         * que entra aqui sai de "Endpoints disponíveis".
         */
        $destaques = [];
        foreach (array_keys((array) config('api.onr_taxas', [])) as $chaveDestaque) {
            foreach ($disponiveis as $slugDestaque => $specDestaque) {
                if ($specDestaque->chaveFonte() === $chaveDestaque) {
                    $destaques[$slugDestaque] = $specDestaque;
                }
            }
        }
        $totalDisponiveis = count($disponiveis);
        $disponiveis = array_diff_key($disponiveis, $destaques);
        $previstas = $ordenar(array_filter($specs, fn ($s) => ! $s->integravel()));
    @endphp

    <div class="api-ref-catalogo">
        <nav class="api-ref-filtros" aria-label="Filtrar endpoints" hidden>
            <h2>Disponibilidade</h2>
            <button type="button" data-api-filtro="todos" aria-pressed="true">Todas as fontes <span>{{ count($specs) }}</span></button>
            <button type="button" data-api-filtro="disponivel" aria-pressed="false">Disponíveis <span>{{ $totalDisponiveis }}</span></button>
            <button type="button" data-api-filtro="prevista" aria-pressed="false">Em desenvolvimento <span>{{ count($previstas) }}</span></button>
            <a href="{{ $urlGuia ?? \App\Support\Marca::urlApi('/guia') }}">Guia de integração ↗</a>
            <a href="{{ \App\Support\Marca::urlApi('/openapi.json') }}">Especificação OpenAPI ↗</a>
        </nav>
        <div class="api-ref-resultados">
            <div class="api-ref-busca" hidden>
                <label for="api-ref-busca">Encontre uma API</label>
                <input id="api-ref-busca" type="search" placeholder="Busque por fonte, órgão ou endpoint" autocomplete="off">
                <p data-api-contagem role="status" aria-live="polite"></p>
            </div>
            <div class="api-ref-vazio" hidden>
                <h2>Nenhuma API encontrada</h2>
                <p>Tente outro nome ou veja todas as fontes.</p>
                <button type="button" data-api-limpar>Limpar filtros</button>
            </div>
    @foreach ([['Destaques', $destaques, true, true], ['Endpoints disponíveis', $disponiveis, true, false], ['Contrato publicado — porta fechada', $previstas, false, false]] as [$titulo, $grupo, $aberta, $emDestaque])
        @if ($grupo !== [])
            <section class="api-ref-grupo{{ $emDestaque ? ' api-ref-grupo--destaque' : '' }}" data-api-grupo>
                <h2 class="text-base font-semibold text-gray-900 mb-1.5">
                    {{ $titulo }} <span class="text-gray-500">({{ count($grupo) }})</span>
                </h2>

                @if ($emDestaque)
                    <p class="text-sm text-gray-600 leading-relaxed max-w-3xl mb-2">
                        Registro de imóveis de ponta a ponta: localize os imóveis de um CPF ou CNPJ,
                        leia a matrícula e peça a certidão com fé pública.
                    </p>
                @endif

                @unless ($aberta)
                    <p class="text-sm text-gray-600 leading-relaxed max-w-3xl mb-2">
                        Contrato publicado, porta ainda fechada: chamar estes caminhos hoje responde
                        <code class="font-mono bg-gray-200 rounded px-1">404</code>. Use a doc para escrever o
                        cliente antes: o endpoint é construído contra ela.
                    </p>
                @endunless

                <div class="api-ref-grade">
                    @foreach ($grupo as $slug => $spec)
                        @php
                            // Avulso e assinante lado a lado; no cartório, a TAXA da requisição
                            // (o emolumento é do cartório e sai no orçamento). 11/11/2026.
                            $par = \App\Support\Api\PrecoVitrineApi::de($spec);
                            // 🔴 O teto só é exibido sem `$par`. `precos()` precifica UF por UF
                            // (a pesquisa prévia, 27 UFs, levava ~2,6 s) — calculá-lo sempre
                            // deixava a página em ~5 s para descartar o número (16/11/2026).
                            $teto = $par === null ? $tetoDe($spec) : null;
                            /*
                             * Procedência pela chave de fonte da spec — peça compartilhada com
                             * `/apis`, para um provider novo entrar classificado nos dois
                             * catálogos ao mesmo tempo, ou em nenhum.
                             *
                             * 🔴 O alvo FIXO da spec vai junto, e o canal é `api`: a `cnd_estadual`
                             * é uma chave só com dois caminhos, e por este canal MG/RS/MT rodam em
                             * portal de SEFAZ nosso enquanto as outras UFs saem por revenda. Sem
                             * isto o cartão de Minas dizia "fornecedor externo" sobre caminho
                             * nosso — medido em 10/11/2026.
                             */
                            $procedencia = \App\Support\ProcedenciaFonte::deFonte(
                                $spec->chaveFonte(),
                                ((array) (method_exists($spec, 'alvoFixo') ? ($spec->alvoFixo() ?: []) : [])) + ['canal' => \App\Support\Consultas\MargemOnrResolver::CANAL_API],
                            );
                        @endphp
                        <a href="{{ ($baseDocumentacao ?? \App\Support\Marca::urlApi('/docs')).'/'.$slug }}"
                           class="api-ref-card{{ $emDestaque ? ' api-ref-card--destaque' : '' }}" data-api-card data-api-estado="{{ $aberta ? 'disponivel' : 'prevista' }}"
                           data-api-busca="{{ $spec->nome().' '.$spec->orgao()['nome'].' '.$spec->metodo().' '.$spec->caminho() }}">
                            {{-- Selo beta no canto superior direito (Felipe, 11/11/2026): no rodapé ele
                                 disputava a linha com os dois preços e caía para baixo no celular. --}}
                            @if ($spec->estado() === \App\Services\Api\Contracts\EspecificacaoApi::BETA)
                                <span class="api-ref-beta">Beta</span>
                            @endif
                            {{-- Marca oficial do órgão (brasão/logo, 12/11/2026); sem marca, a placa
                                 com a sigla — a mesma peça do catálogo público `/apis`. --}}
                            @php $orgaoCard = $spec->orgao(); @endphp
                            <div class="api-ref-topo">
                                @if ($orgaoCard['logo'])
                                    <span class="api-ref-logo">
                                        <img src="{{ asset(\App\Support\LogoMiniatura::caminho($orgaoCard['logo'])) }}" alt="" loading="lazy" decoding="async" width="40" height="40">
                                    </span>
                                @else
                                    <x-marca-fonte :chave="(string) $spec->chaveFonte()" :nome="$spec->nome()" :px="40" />
                                @endif
                                <span class="api-ref-orgao">{{ $orgaoCard['nome'] }}</span>
                            </div>

                            <div class="min-w-0 flex-1">
                                <div class="flex items-baseline gap-2 min-w-0">
                                    {{-- Corte de duas linhas no `<span>` interno, tooltip no de fora:
                                         elemento com `overflow:hidden` recorta o próprio `::after`. --}}
                                    <span class="api-ref-nome" data-od-tip="{{ $spec->nome() }}"><span>{{ $spec->nome() }}</span></span>
                                </div>
                                    {{--
                                        🔴 O endpoint NÃO quebra linha (10/11/2026). A 1440px a caixa
                                        tem 329px e `POST /v1/consultas/processos-tjmg-primeiro-grau`
                                        pede 395px — 13 dos 53 cartões viravam duas linhas, e a 390px,
                                        16. Em vez de cortar o fim (que é justamente o slug, a única
                                        parte que identifica a fonte), quem encolhe é o PREFIXO: ele
                                        ganha reticências e o slug fica inteiro, sempre. Em tela larga
                                        nada é cortado; o tooltip traz o caminho completo de qualquer
                                        jeito.
                                    --}}
                                    <p class="api-ref-endpoint" data-od-tip="{{ $spec->metodo() }} {{ $spec->caminho() }}">
                                    <span class="api-ref-endpoint__inicio">{{ $spec->metodo() }} {{ \Illuminate\Support\Str::beforeLast($spec->caminho(), '/') }}</span><span class="api-ref-endpoint__fim">/{{ \Illuminate\Support\Str::afterLast($spec->caminho(), '/') }}</span>
                                </p>
                            </div>

                            {{-- Procedência no canto, logo acima do rodapé. DENTRO do rodapé não
                                 cabe: preço + selo + "Ver contrato" + beta somam ~360px numa caixa
                                 de 330px, e a linha quebrava em duas (medido em 11/11/2026). --}}
                            @if ($procedencia !== null && $procedencia['externo'])
                                <x-selo-fornecedor-externo :aviso="$procedencia['aviso']" />
                            @endif

                            <div class="api-ref-card-rodape">
                                <p class="text-sm text-gray-900 tabular-nums leading-tight">
                                    @if ($par !== null)
                                        <span class="api-ref-preco">
                                            <span class="api-ref-preco__linha"><span class="api-ref-preco__rotulo">Avulso</span> {{ $moeda($par['avulso']) }}</span>
                                            <span class="api-ref-preco__linha"><span class="api-ref-preco__rotulo">Assinante</span> <strong>{{ $moeda($par['assinante']) }}</strong></span>
                                            @if ($par['emolumento'])
                                                <span class="api-ref-preco__nota">+ emolumento do cartório</span>
                                            @endif
                                        </span>
                                    @elseif ($teto !== null)
                                        {{ $moeda($teto) }}
                                    @else
                                        <span class="text-gray-500">Preço a definir</span>
                                    @endif
                                </p>
                                <span class="api-ref-abrir">Ver contrato →</span>
                            </div>
                        </a>
                    @endforeach
                </div>
            </section>
        @endif
    @endforeach
        </div>
    </div>

    <p class="text-sm text-gray-500 mt-3 max-w-3xl leading-relaxed">
        <strong>Avulso</strong> é o preço por requisição sem assinatura; <strong>Assinante</strong> é o do
        plano Integrador, e vale também durante o período de teste. Acordos vigentes prevalecem.
        Nas APIs de cartório o valor é a nossa taxa por requisição: o emolumento do cartório é
        cobrado à parte, pelo valor da UF do alvo — que varia. O número que vale é sempre o do
        <code class="font-mono bg-gray-200 rounded px-1">POST /{{ $versao }}/orcamento/{fonte}</code>,
        calculado sobre o alvo real.
    </p>
    <p class="text-sm text-gray-600 mt-3 max-w-3xl leading-relaxed">
        O orçamento explica o valor em <code>preco.motivo</code> e <code>preco.justificativa</code>,
        indica o piso mínimo e informa a situação da cota sem reservar unidades.
        <a class="underline" href="{{ ($urlGuia ?? \App\Support\Marca::urlApi('/guia')).'#orcamento' }}">Veja como interpretar preço e cota</a>.
    </p>

</div>
