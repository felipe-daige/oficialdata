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

<div class="w-full px-3 sm:px-4 lg:px-6 py-6 sm:py-10">

    {{-- Abertura na mesma linguagem do guia: tarja, serifada, medida de leitura e a faixa de
         fatos. As três páginas do host abrem igual, então quem chega por qualquer uma delas
         reconhece as outras duas como o mesmo documento. --}}
    <div class="docs-abre">
        <p class="eyebrow">{{ \App\Support\Marca::nome() }} · API {{ $versao }} · Referência</p>
        <h1>Documentação da API</h1>
        <p class="lede">
            Consultas em fontes oficiais por integração. Cada fonte tem dois endpoints: um que diz o
            <strong>preço do alvo real sem executar e sem cobrar</strong>, e outro que executa e debita.
            O resultado sai por protocolo, não pela conexão aberta.
        </p>

        <dl class="facts">
            <div class="fact"><dt>Base URL</dt><dd class="mono">{{ parse_url($base, PHP_URL_HOST) }}</dd></div>
            <div class="fact"><dt>Autenticação</dt><dd>Bearer, escopo por fonte</dd></div>
            <div class="fact"><dt>Envelope</dt><dd>Igual em erro e sucesso</dd></div>
            <div class="fact"><dt>Formato</dt><dd>JSON · OpenAPI 3.1</dd></div>
        </dl>
    </div>

    {{-- 🔴 O ponteiro para o guia vem ANTES do transporte, e não no rodapé: quem abre esta página
         sem nunca ter integrado precisa da ordem de uso, não da lista de endpoints. Mandá-lo
         direto para a referência é o que faz o avaliador ler quatro cartões e sair sem saber por
         onde começar. --}}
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

    {{--
        ============ FONTES ============

        Lista, não grade de cartões — a mesma decisão de `autenticado/apis/index.blade.php`, e pelo
        mesmo motivo: com dezesseis itens o cartão repete dezesseis vezes a mesma moldura e obriga a
        rolar para comparar dois preços que nunca caem na mesma fileira. Aqui a comparação é ler
        para baixo, com os números alinhados à direita.

        As duas telas mostram o MESMO catálogo. Divergirem no formato seria o integrador ver uma
        coisa antes de logar e outra depois.
    --}}
    @php
        $ordenar = function (array $lista) {
            uasort($lista, fn ($a, $b) => strcasecmp($a->nome(), $b->nome()));

            return $lista;
        };

        $disponiveis = $ordenar(array_filter($specs, fn ($s) => $s->integravel()));
        $previstas = $ordenar(array_filter($specs, fn ($s) => ! $s->integravel()));
    @endphp

    @foreach ([['Endpoints disponíveis', $disponiveis, true], ['Contrato publicado — porta fechada', $previstas, false]] as [$titulo, $grupo, $aberta])
        @if ($grupo !== [])
            <section class="mt-8">
                <h2 class="text-base font-semibold text-gray-900 mb-1.5">
                    {{ $titulo }} <span class="text-gray-500">({{ count($grupo) }})</span>
                </h2>

                @unless ($aberta)
                    <p class="text-sm text-gray-600 leading-relaxed max-w-3xl mb-2">
                        Contrato publicado, porta ainda fechada: chamar estes caminhos hoje responde
                        <code class="font-mono bg-gray-200 rounded px-1">404</code>. Use a doc para escrever o
                        cliente antes: o endpoint é construído contra ela.
                    </p>
                @endunless

                <div class="border border-gray-300 rounded bg-white divide-y divide-gray-200 overflow-hidden">
                    @foreach ($grupo as $slug => $spec)
                        @php $teto = $tetoDe($spec); @endphp
                        <a href="{{ ($baseDocumentacao ?? \App\Support\Marca::urlApi('/docs')).'/'.$slug }}"
                           class="flex items-start gap-3 px-3 sm:px-4 py-2.5 hover:bg-gray-50 transition-colors">

                            <div class="min-w-0 flex-1">
                                <div class="flex items-baseline gap-2 min-w-0">
                                    <span class="text-sm font-semibold text-gray-900 truncate">{{ $spec->nome() }}</span>
                                    <span class="text-sm text-gray-500 truncate hidden sm:inline">{{ $spec->orgao()['nome'] }}</span>
                                </div>
                                    <p class="text-sm font-mono text-gray-500 truncate mt-0.5">
                                    {{ $spec->metodo() }} {{ $spec->caminho() }}
                                </p>
                            </div>

                            <div class="shrink-0 text-right">
                                <p class="text-sm text-gray-900 tabular-nums leading-tight">
                                    @if ($teto !== null)
                                        {{ $moeda($teto) }}
                                    @else
                                        <span class="text-gray-500">Preço a definir</span>
                                    @endif
                                </p>
                                @if ($spec->estado() === \App\Services\Api\Contracts\EspecificacaoApi::BETA)
                                    <p class="text-sm text-gray-500 leading-tight mt-0.5">beta</p>
                                @endif
                            </div>
                        </a>
                    @endforeach
                </div>
            </section>
        @endif
    @endforeach

    <p class="text-sm text-gray-500 mt-3 max-w-3xl leading-relaxed">
        @if($contextoPrecos !== [])
            Preços da sua conta. Fontes de repasse
        @else
            Preço de tabela, sem assinatura. Planos reduzem o valor por consulta, e fonte de repasse
        @endif
        (cartório) cobra o emolumento da UF do alvo — que varia. O número que vale é sempre o do
        <code class="font-mono bg-gray-200 rounded px-1">POST /{{ $versao }}/orcamento/{fonte}</code>,
        calculado sobre o alvo real.
    </p>
    <p class="text-sm text-gray-600 mt-3 max-w-3xl leading-relaxed">
        O orçamento explica o valor em <code>preco.motivo</code> e <code>preco.justificativa</code>,
        indica o piso mínimo e informa a situação da cota sem reservar unidades.
        <a class="underline" href="{{ ($urlGuia ?? \App\Support\Marca::urlApi('/guia')).'#orcamento' }}">Veja como interpretar preço e cota</a>.
    </p>

</div>
