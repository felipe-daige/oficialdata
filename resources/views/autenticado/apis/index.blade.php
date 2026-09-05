@php
    /**
     * Marketplace das APIs próprias. Nada de contrato mora aqui — tudo vem da `EspecificacaoApi`.
     *
     * ══ Lista, não vitrine de cartões (2026-08-31) ══
     *
     * Era uma grade de cartões com logo do órgão, selo colorido de estado e uma régua de três
     * métricas por cartão. Com uma API aquilo era vitrine; com dezesseis virou ruído — a mesma
     * informação repetida dezesseis vezes em caixas de 368px, e o integrador rolando a tela para
     * comparar preço entre dois itens que nunca ficam na mesma fileira.
     *
     * Agora é uma LISTA densa: uma linha por API, preço e tempo alinhados à direita em coluna, e o
     * caminho do endpoint em mono. Comparar virou ler para baixo. Sem logo, sem selo colorido, sem
     * borda por item — o que separa é `divide-y`.
     *
     * 🔴 **A separação é por `integravel()`, não por `estado()`.** São eixos diferentes e o cliente
     * só tem UMA pergunta aqui: dá para chamar hoje? `estado()` é promessa de publicação;
     * `integravel()` é se a rota existe. Agrupar pelo primeiro colocava na mesma seção uma API que
     * responde e uma que devolve 404.
     */
    $specs = $specs ?? [];
    $precosPorSlug = $precosPorSlug ?? [];

    $ordenar = function (array $lista) {
        uasort($lista, fn ($a, $b) => strcasecmp($a->nome(), $b->nome()));

        return $lista;
    };

    $abertas = $ordenar(array_filter($specs, fn ($s) => $s->integravel()));
    $previstas = $ordenar(array_filter($specs, fn ($s) => ! $s->integravel()));

    $total = count($specs);
    $qtdAbertas = count($abertas);

    $orgaos = [];
    foreach ($specs as $spec) {
        $orgaos[$spec->orgao()['nome']] = true;
    }
    $orgaos = array_keys($orgaos);
    sort($orgaos);

    /*
     * Limiares de aparecer. Filtro visível sobre 3 linhas é ruído; sobre 16 é a única forma de
     * achar uma. Os chips de estado saíram: o que eles filtravam virou o título da seção.
     */
    $mostraBusca = $total >= 6;
    $mostraOrgao = count($orgaos) >= 3;
    $temToolbar = $mostraBusca || $mostraOrgao;

    $urlDocs = \App\Support\Marca::urlApi('/docs');

    /*
     * Uma linha da lista. Fechada num closure para que a seção aberta e a prevista não sejam duas
     * cópias que divergem — foi assim que o cartão acumulou dois jeitos de imprimir preço.
     */
    $linha = function ($spec) use ($precosPorSlug) {
        // Preço DESTA conta, vindo do controller. Recalcular aqui sem `user_id` devolveria o tier
        // "demais" (o mais caro) para quem paga menos.
        $precos = array_filter($precosPorSlug[$spec->slug()] ?? [], fn ($p) => $p !== null);
        $limites = $spec->limites();
        // "a partir de" só quando o preço VARIA por UF. Em API de preço único a frase é falsa.
        $variaPorUf = count($precos) > 1;

        return [
            'orgao' => $spec->orgao()['nome'],
            'precos' => $precos,
            'variaPorUf' => $variaPorUf,
            'p50' => $limites['latencia_p50_s'],
            // Jurisdição única responde a pergunta que traz o integrador ("atende onde eu preciso?").
            // Um traço faria a linha parecer incompleta.
            'jurisdicao' => $variaPorUf
                ? count($precos).' UFs'
                : ($precos === [] ? null : (array_key_first($precos) === 'BR' ? 'Nacional' : array_key_first($precos))),
            'busca' => mb_strtolower(implode(' ', [
                $spec->nome(), $spec->orgao()['nome'], $spec->resumo(), $spec->caminho(), $spec->slug(),
            ])),
        ];
    };
@endphp

<div class="min-h-screen bg-gray-100">
    <div class="w-full px-3 sm:px-4 lg:px-6 py-4 sm:py-6" id="apis-marketplace">

        <div class="mb-4 flex flex-col sm:flex-row sm:items-start sm:justify-between gap-3">
            <div class="min-w-0">
                <h1 class="text-lg sm:text-xl font-bold text-gray-900 uppercase tracking-wide">APIs</h1>
                <p class="text-xs text-gray-500 mt-0.5 max-w-3xl leading-relaxed">
                    Nossas integrações próprias, documentadas como contrato. Consulta revendida de parceiro não entra aqui.
                </p>
            </div>
            <div class="flex items-center gap-2 shrink-0 self-start">
                {{-- A doc pública vive em outro host (`api.oficialdata.com.br`) e é o endereço que o
                     cliente manda para o time de integração dele — que não tem login aqui. Link
                     externo de verdade: sem `data-link`, com `target`. --}}
                <a href="{{ $urlDocs }}" target="_blank" rel="noopener"
                   class="inline-flex items-center gap-1.5 border border-gray-300 rounded px-3 py-2 text-xs font-semibold text-gray-700 bg-white hover:border-gray-500 transition">
                    Doc pública
                </a>
                @if($podeGerenciarTokens ?? false)
                    <a href="{{ route('app.apis.tokens') }}" data-link
                       class="inline-flex items-center gap-2 border rounded px-3 py-2 text-xs font-semibold hover:shadow-sm transition"
                       style="background-color: var(--ui-surface); border-color: var(--ui-action); color: var(--ui-action);">
                        Meus tokens
                    </a>
                @elseif($liberacaoPendente ?? false)
                    {{-- Plano em dia, liberação da operação pendente. Mandar para /app/planos aqui
                         faria o cliente tentar comprar o que ele já comprou. --}}
                    <a href="{{ route('app.suporte.index') }}" data-link
                       class="inline-flex items-center gap-2 border rounded px-3 py-2 text-xs font-semibold hover:shadow-sm transition"
                       style="background-color: var(--ui-surface); border-color: var(--ui-tint-amber-border); color: var(--ui-tint-amber-text);">
                        Pedir acesso à API
                    </a>
                @elseif(! ($temPlanoApi ?? false))
                    <a href="{{ route('app.planos') }}" data-link
                       class="inline-flex items-center gap-2 border rounded px-3 py-2 text-xs font-semibold hover:shadow-sm transition"
                       style="background-color: var(--ui-surface); border-color: var(--ui-action); color: var(--ui-action);">
                        API no Essencial
                    </a>
                @endif
            </div>
        </div>

        {{--
            🔴 Estado do produto DERIVADO, nunca escrito à mão.

            Até 2026-08-31 havia aqui uma faixa amarela fixa dizendo "Ainda não é possível consultar
            por estas APIs". Era verdade quando foi escrita e virou mentira em 28/08, quando três
            fontes ganharam endpoint que cobra — a tela desestimulava um produto que já vendia. Frase
            fixa sobre estado é frase que envelhece sozinha; esta conta linhas do catálogo.
        --}}
        @if ($qtdAbertas === 0)
            <p class="text-xs text-gray-600 leading-relaxed max-w-3xl mb-4">
                Nenhuma fonte tem endpoint aberto ainda. A autenticação já está no ar — dá para
                @if($podeGerenciarTokens ?? false)
                    <a href="{{ route('app.apis.tokens') }}" data-link class="font-semibold underline">emitir um token</a>
                @elseif($liberacaoPendente ?? false)
                    emitir tokens assim que a sua conta for liberada
                @else
                    emitir tokens a partir do plano Essencial
                @endif
                e validá-lo em <code class="font-mono">GET /v1/token</code>, sem custo.
            </p>
        @else
            <p class="text-xs text-gray-600 leading-relaxed max-w-3xl mb-4">
                <span class="font-semibold text-gray-900">{{ $qtdAbertas }} de {{ $total }}</span>
                com endpoint aberto e cobrando. As demais são contrato publicado com a porta ainda
                fechada — chamá-las hoje responde <code class="font-mono">404</code>. A documentação
                existe antes do endpoint de propósito: é a especificação contra a qual ele é construído.
            </p>
        @endif

        @if ($temToolbar)
            {{-- Filtro 100% no cliente: a lista inteira já veio renderizada, e ida ao servidor para
                 esconder linha é latência sem informação nova. --}}
            <div class="flex flex-col sm:flex-row sm:items-center gap-2 mb-3">
                @if ($mostraBusca)
                    <input type="search" id="apis-busca" autocomplete="off"
                           placeholder="Buscar por nome, órgão ou caminho…" aria-label="Buscar API"
                           class="w-full sm:w-80 text-[13px] border border-gray-300 rounded bg-white py-2 px-3 focus:ring-1 focus:ring-gray-400 focus:border-gray-400">
                @endif

                @if ($mostraOrgao)
                    <select id="apis-orgao" aria-label="Filtrar por órgão"
                            class="w-full sm:w-64 text-[13px] border border-gray-300 rounded bg-white py-2 px-3 focus:ring-1 focus:ring-gray-400 focus:border-gray-400">
                        <option value="">Todos os órgãos</option>
                        @foreach ($orgaos as $nomeOrgao)
                            <option value="{{ $nomeOrgao }}">{{ $nomeOrgao }}</option>
                        @endforeach
                    </select>
                @endif

                <span id="apis-contador" class="text-[11px] text-gray-500 sm:ml-auto shrink-0">{{ $total }} de {{ $total }}</span>
            </div>
        @endif

        @foreach ([['abertas', 'Disponíveis', $abertas], ['previstas', 'Contrato publicado — porta fechada', $previstas]] as [$id, $titulo, $grupo])
            @if ($grupo !== [])
                <section data-secao="{{ $id }}" class="mb-4 sm:mb-6">
                    <h2 class="text-[10px] font-semibold text-gray-500 uppercase tracking-widest mb-1.5">
                        {{ $titulo }} <span class="text-gray-400">({{ count($grupo) }})</span>
                    </h2>

                    <div class="border border-gray-300 rounded bg-white divide-y divide-gray-200 overflow-hidden">
                        @foreach ($grupo as $spec)
                            @php $d = $linha($spec); @endphp

                            {{-- `data-link`: a rota é `/app/*` e a linha é o caminho para a doc interna.
                                 Sem ele a sidebar entrava pelo SPA e a linha saía por recarga inteira. --}}
                            <a href="/app/apis/{{ $spec->slug() }}" data-link
                               data-api-linha data-orgao="{{ $d['orgao'] }}" data-busca="{{ $d['busca'] }}"
                               class="flex items-start gap-3 px-3 sm:px-4 py-2.5 hover:bg-gray-50 transition-colors">

                                <div class="min-w-0 flex-1">
                                    <div class="flex items-baseline gap-2 min-w-0">
                                        <span class="text-sm font-semibold text-gray-900 truncate">{{ $spec->nome() }}</span>
                                        <span class="text-[11px] text-gray-500 truncate hidden sm:inline">{{ $d['orgao'] }}</span>
                                    </div>
                                    <p class="text-[11px] font-mono text-gray-500 truncate mt-0.5">
                                        {{ $spec->metodo() }} {{ $spec->caminho() }}
                                    </p>
                                </div>

                                {{-- Bloco de números à direita, `tabular-nums` para os preços alinharem
                                     na vertical — é a comparação que a grade de cartões não permitia.
                                     `shrink-0` + `text-right` seguram a coluna a 390px. --}}
                                <div class="shrink-0 text-right">
                                    <p class="text-sm text-gray-900 tabular-nums leading-tight">
                                        @if ($d['precos'] !== [])
                                            R$ {{ number_format(min($d['precos']), 2, ',', '.') }}
                                        @else
                                            <span class="text-gray-400">—</span>
                                        @endif
                                    </p>
                                    <p class="text-[11px] text-gray-500 leading-tight mt-0.5">
                                        @if ($d['variaPorUf'])a partir de · @endif
                                        {{ $d['jurisdicao'] ?? '—' }}
                                        @if ($d['p50']) · {{ $d['p50'] }}s @endif
                                    </p>
                                </div>
                            </a>
                        @endforeach
                    </div>
                </section>
            @endif
        @endforeach

        {{-- Estado vazio da BUSCA (o do catálogo sem nenhuma API não existe: a lista é código). --}}
        <div id="apis-vazio" class="hidden border border-gray-300 rounded bg-white p-6 text-center">
            <p class="text-sm text-gray-600">Nenhuma API encontrada para esse filtro.</p>
            <button type="button" id="apis-limpar" class="text-xs font-semibold underline mt-2" style="color: var(--ui-tint-action-text);">Limpar filtros</button>
        </div>

    </div>
</div>

<script>
/*
 * Filtro do marketplace: busca + órgão, no cliente.
 *
 * O `spa.js` reexecuta os <script> da view a cada navegação e o miolo é reconstruído por
 * innerHTML — daí a marca no próprio nó: sem ela, voltar para a tela empilharia listeners no
 * mesmo elemento. E se a toolbar não foi renderizada (lista curta), não há nada a ligar.
 */
(function () {
    const raiz = document.getElementById('apis-marketplace');
    if (!raiz || raiz.dataset.filtroLigado === '1') return;

    const linhas = Array.from(raiz.querySelectorAll('[data-api-linha]'));
    const secoes = Array.from(raiz.querySelectorAll('[data-secao]'));
    const busca = raiz.querySelector('#apis-busca');
    const orgao = raiz.querySelector('#apis-orgao');
    const contador = raiz.querySelector('#apis-contador');
    const vazio = raiz.querySelector('#apis-vazio');
    const limpar = raiz.querySelector('#apis-limpar');
    if (!busca && !orgao) return;

    raiz.dataset.filtroLigado = '1';

    const aplicar = () => {
        const termo = (busca?.value || '').trim().toLowerCase();
        const alvoOrgao = orgao?.value || '';
        let visiveis = 0;

        linhas.forEach((linha) => {
            const passa = (termo === '' || linha.dataset.busca.includes(termo))
                && (alvoOrgao === '' || linha.dataset.orgao === alvoOrgao);
            linha.classList.toggle('hidden', !passa);
            if (passa) visiveis++;
        });

        // Seção sem nenhuma linha visível some inteira — título e moldura de uma lista vazia
        // parecem erro de carregamento.
        secoes.forEach((secao) => {
            const restou = secao.querySelectorAll('[data-api-linha]:not(.hidden)').length;
            secao.classList.toggle('hidden', restou === 0);
        });

        if (contador) contador.textContent = visiveis + ' de ' + linhas.length;
        if (vazio) vazio.classList.toggle('hidden', visiveis > 0);
    };

    busca?.addEventListener('input', aplicar);
    orgao?.addEventListener('change', aplicar);
    limpar?.addEventListener('click', () => {
        if (busca) busca.value = '';
        if (orgao) orgao.value = '';
        aplicar();
    });

    aplicar();
})();
</script>
