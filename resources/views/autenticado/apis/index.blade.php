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
        $jurisdicoes = array_keys($precos !== [] ? $precos : ($precosPorSlug[$spec->slug()] ?? []));
        $limites = $spec->limites();
        $variaPorUf = count($precos) > 1;
        $precoDesde = $variaPorUf || $spec instanceof \App\Services\Api\EspecificacaoRiDigital;

        return [
            'orgao' => $spec->orgao()['nome'],
            'precos' => $precos,
            'variaPorUf' => $variaPorUf,
            'precoDesde' => $precoDesde,
            // Fechada: preço que valeria se abrisse hoje (02/12/2026). Nunca junto de um preço real.
            'previsto' => $precos === [] ? \App\Support\Api\PrecoVitrineApi::previsto($spec) : null,
            'p50' => $limites['latencia_p50_s'],
            // Jurisdição única responde a pergunta que traz o integrador ("atende onde eu preciso?").
            // Um traço faria a linha parecer incompleta.
            'jurisdicao' => count($jurisdicoes) > 1
                ? count($jurisdicoes).' UFs'
                : (($jurisdicoes[0] ?? null) === 'BR' ? 'Nacional' : ($jurisdicoes[0] ?? null)),
            'busca' => mb_strtolower(implode(' ', [
                $spec->nome(), $spec->orgao()['nome'], $spec->resumo(), $spec->caminho(), $spec->slug(),
            ])),
        ];
    };
@endphp

<style>
#apis-marketplace .api-actions { display: flex; flex-wrap: wrap; gap: 8px; }
#apis-marketplace .api-action { display: inline-flex; align-items: center; justify-content: center; min-height: 44px; padding: 10px 16px; border: 1px solid var(--ui-border); border-radius: 6px; font-size: 14px; font-weight: 600; text-decoration: none; background: var(--ui-surface); color: var(--ui-text); }
#apis-marketplace .api-action:hover { border-color: var(--ui-action); background: var(--ui-surface-muted); }
#apis-marketplace .api-action-primary { background: var(--ui-action-solido, #1e4679); border-color: var(--ui-action-solido, #1e4679); color: #fff; }
#apis-marketplace .api-action-primary:hover { background: var(--ui-action-hover, #285990); color: #fff; }
#apis-marketplace a:focus-visible, #apis-marketplace input:focus-visible, #apis-marketplace select:focus-visible { outline: 2px solid var(--ui-focus, #1e4679); outline-offset: 3px; }
#apis-marketplace .api-start { border: 1px solid var(--ui-border); border-radius: 8px; background: var(--ui-surface); padding: 20px; margin-bottom: 20px; }
#apis-marketplace .api-start p { line-height: 1.6; }
#apis-marketplace .api-limits { display: flex; flex-wrap: wrap; gap: 12px 28px; padding-top: 16px; margin-top: 16px; border-top: 1px solid var(--ui-border-soft); color: var(--ui-text-muted); font-size: 14px; }
#apis-marketplace .api-limits strong { color: var(--ui-text); }
#apis-marketplace .api-list-title { color: var(--ui-text); font-size: 16px; overflow-wrap: anywhere; }
#apis-marketplace .api-preco-col { max-width: 50%; }
@media (max-width: 639px) { #apis-marketplace .api-start { padding: 16px; } #apis-marketplace .api-actions { width: 100%; } #apis-marketplace .api-actions .api-action { flex: 1 1 auto; } }
</style>

<div class="min-h-screen bg-gray-100">
    <div class="w-full px-3 sm:px-4 lg:px-6 py-4 sm:py-6" id="apis-marketplace">

        <div class="mb-4 flex flex-col sm:flex-row sm:items-start sm:justify-between gap-3">
            <div class="min-w-0">
                <h1 class="text-xl sm:text-2xl font-bold text-gray-900">APIs</h1>
                <p class="text-sm text-gray-500 mt-0.5 max-w-3xl leading-relaxed">
                    Preços da sua conta, documentação e credenciais para integrar seu sistema.
                </p>
            </div>
            <div class="api-actions self-start">
                {{-- A doc pública vive em outro host (`api.oficialdata.com.br`) e é o endereço que o
                     cliente manda para o time de integração dele — que não tem login aqui. Link
                     externo de verdade: sem `data-link`, com `target`. --}}
                @if($podeGerenciarTokens ?? false)
                    <a href="{{ \App\Support\Api\PortalApi::rota('app.apis.tokens') }}" data-link
                       class="api-action api-action-primary" data-api-token-cta>
                        {{ ($temTokensAtivos ?? false) ? 'Gerenciar tokens' : 'Criar token' }}
                    </a>
                @elseif(($responsavelConta ?? false) && ($liberacaoPendente ?? false))
                    {{-- Desde 2026-10-16 a única porta é a liberação manual: não há plano nem
                         depósito a pedir, só a operação a acionar. --}}
                    <a href="{{ \App\Support\Api\PortalApi::rota('app.suporte.index') }}" data-link
                       class="api-action api-action-primary">
                        Pedir acesso à API
                    </a>
                @endif
                <a href="{{ $urlDocs }}" target="_blank" rel="noopener" class="api-action">Documentação</a>
            </div>
        </div>

        <div class="api-start" data-api-acesso>
            @if ($podeGerenciarTokens ?? false)
                <h2 class="text-base font-semibold text-gray-900">{{ ($temTokensAtivos ?? false) ? 'Sua conta está pronta para integrar' : 'Comece criando seu token' }}</h2>
                <p class="text-base text-gray-700 mt-2">{{ ($temTokensAtivos ?? false) ? 'Gerencie suas credenciais e confira o contrato da API que vai usar.' : 'Dê um nome à integração e selecione as APIs que ela poderá consultar. O token é exibido uma única vez: copie e guarde com segurança.' }}</p>
            @elseif (! ($responsavelConta ?? true))
                <h2 class="text-base font-semibold text-gray-900">Peça o token ao responsável pela conta</h2>
                <p class="text-base text-gray-700 mt-2">Você pode consultar preços e documentação. A criação e a gestão das credenciais ficam com o responsável pela conta.</p>
            @else
                <h2 class="text-base font-semibold text-gray-900">{{ ($pedidoApiEm ?? null) ? 'Pedido de liberação registrado' : 'Peça a liberação da sua conta' }}</h2>
                <p class="text-base text-gray-700 mt-2">
                    A API não exige plano nem depósito mínimo: o saldo é pré-pago e cada conta é liberada
                    pela nossa equipe. Depois disso, é só criar o token e integrar.
                </p>
                @if (session('status'))
                    <p class="text-sm mt-3" style="color: var(--ui-tint-green-text);">{{ session('status') }}</p>
                @endif
                @if ($pedidoApiEm ?? null)
                    <p class="text-sm text-gray-600 mt-3">Pedido feito em {{ \App\Support\HoraBr::de($pedidoApiEm) }}. A operação libera a conta manualmente e avisa você; depois é só criar o token.</p>
                @else
                    <form method="POST" action="{{ route('app.apis.acesso') }}" class="mt-3">
                        @csrf
                        <button type="submit" class="api-action" style="background: var(--ui-action-solido); color: #fff; border-color: transparent;">Pedir liberação da conta</button>
                    </form>
                @endif
            @endif
            @if ($pilotoAte ?? null)
                <p class="text-sm mt-3" style="color: var(--ui-tint-green-text);"><strong>Piloto ativo até {{ \App\Support\DataBr::formatar($pilotoAte) }}.</strong> Os preços abaixo já consideram a condição vigente da sua conta.</p>
            @elseif ($pilotoDiasAposUso ?? null)
                <p class="text-sm mt-3" style="color: var(--ui-tint-green-text);"><strong>Piloto ativo: {{ $pilotoDiasAposUso }} dias a partir da primeira consulta paga pela API.</strong> Os preços abaixo já consideram a condição vigente da sua conta.</p>
            @endif
            <p class="text-sm text-gray-600 mt-3">Criar token, consultar o orçamento e acompanhar o protocolo não consomem saldo. Cada consulta custa a partir de R$ 0,30; quem assina usa primeiro as consultas do plano, sem pagar. Documentos de cartório não usam a cota: pagam o emolumento mais a taxa do seu plano, {{ \App\Support\Consultas\PrecoOnr::textoTaxasNaCota() }}.</p>
            @if (! empty($limitesApi))
                <div class="api-limits" aria-label="Limites da API">
                    <span><strong>{{ $limitesApi['por_token'] }}</strong> requisições/min por token</span>
                    <span><strong>{{ $limitesApi['por_conta'] }}</strong> requisições/min por conta</span>
                    <span><strong>{{ $limitesApi['em_voo_conta'] }}</strong> consultas em andamento por conta · <strong>{{ $limitesApi['em_voo_total'] }}</strong> no total</span>
                </div>
            @endif
        </div>

        {{--
            🔴 Estado do produto DERIVADO, nunca escrito à mão.

            Até 2026-08-31 havia aqui uma faixa amarela fixa dizendo "Ainda não é possível consultar
            por estas APIs". Era verdade quando foi escrita e virou mentira em 28/08, quando três
            fontes ganharam endpoint que cobra — a tela desestimulava um produto que já vendia. Frase
            fixa sobre estado é frase que envelhece sozinha; esta conta linhas do catálogo.
        --}}
        @if ($qtdAbertas === 0)
            <p class="text-sm text-gray-600 leading-relaxed max-w-3xl mb-4">
                Nenhuma fonte tem endpoint aberto ainda. A autenticação já está no ar, dá para
                @if($podeGerenciarTokens ?? false)
                    <a href="{{ \App\Support\Api\PortalApi::rota('app.apis.tokens') }}" data-link class="font-semibold underline">emitir um token</a>
                @elseif($liberacaoPendente ?? false)
                    emitir tokens assim que a sua conta for liberada
                @else
                    pedir a liberação da conta (botão acima)
                @endif
                e validá-lo em <code class="font-mono">GET /v1/token</code>, sem custo.
            </p>
        @else
            <p class="text-sm text-gray-600 leading-relaxed max-w-3xl mb-4">
                <span class="font-semibold text-gray-900">{{ $qtdAbertas }} de {{ $total }}</span>
                APIs com integração disponível. Confira requisitos, preço e disponibilidade no orçamento antes de executar.
            </p>
        @endif

        <p class="text-sm text-gray-600 mb-4">Preços do canal API para sua conta. Em documentos de imóveis, o valor é <strong>a partir de</strong> e varia por município e cartório. O orçamento do pedido informa o total, sem cobrar.</p>

        @if ($temToolbar)
            {{-- Filtro 100% no cliente: a lista inteira já veio renderizada, e ida ao servidor para
                 esconder linha é latência sem informação nova. --}}
            <div class="flex flex-col sm:flex-row sm:items-center gap-2 mb-3">
                @if ($mostraBusca)
                    <input type="search" id="apis-busca" autocomplete="off"
                           placeholder="Buscar por nome, órgão ou caminho…" aria-label="Buscar API"
                           class="w-full sm:w-80 text-sm border border-gray-300 rounded bg-white py-2 px-3 focus:ring-1 focus:ring-gray-400 focus:border-gray-400">
                @endif

                @if ($mostraOrgao)
                    <select id="apis-orgao" aria-label="Filtrar por órgão"
                            class="w-full sm:w-64 text-sm border border-gray-300 rounded bg-white py-2 px-3 focus:ring-1 focus:ring-gray-400 focus:border-gray-400">
                        <option value="">Todos os órgãos</option>
                        @foreach ($orgaos as $nomeOrgao)
                            <option value="{{ $nomeOrgao }}">{{ $nomeOrgao }}</option>
                        @endforeach
                    </select>
                @endif

                <span id="apis-contador" class="text-sm text-gray-500 sm:ml-auto shrink-0">{{ $total }} de {{ $total }}</span>
            </div>
        @endif

        @foreach ([['abertas', 'Disponíveis para integração', $abertas], ['previstas', 'Em preparação', $previstas]] as [$id, $titulo, $grupo])
            @if ($grupo !== [])
                <section data-secao="{{ $id }}" class="mb-4 sm:mb-6">
                    <h2 class="text-base font-semibold text-gray-900 mb-1.5">
                        {{ $titulo }} <span class="text-gray-500">({{ count($grupo) }})</span>
                    </h2>

                    <div class="border border-gray-300 rounded bg-white divide-y divide-gray-200 overflow-hidden">
                        @foreach ($grupo as $spec)
                            @php $d = $linha($spec); @endphp

                            {{-- `data-link`: a rota é `/app/*` e a linha é o caminho para a doc interna.
                                 Sem ele a sidebar entrava pelo SPA e a linha saía por recarga inteira. --}}
                            <a href="{{ request()->routeIs('portal.api.*') ? \App\Support\Api\PortalApi::rota('app.apis.doc', $spec->slug()) : '/app/apis/'.$spec->slug() }}" data-link
                               data-api-linha data-orgao="{{ $d['orgao'] }}" data-busca="{{ $d['busca'] }}"
                               class="flex items-start gap-3 px-3 sm:px-4 py-2.5 hover:bg-gray-50 transition-colors">

                                <div class="min-w-0 flex-1">
                                    <div class="flex items-baseline gap-2 min-w-0">
                                        <span class="api-list-title font-semibold">{{ $spec->nome() }}</span>
                                        <span class="text-sm text-gray-500 truncate hidden sm:inline">{{ $d['orgao'] }}</span>
                                    </div>
                                    <p class="text-sm font-mono text-gray-500 truncate mt-0.5">
                                        {{ $spec->metodo() }} {{ $spec->caminho() }}
                                    </p>
                                </div>

                                {{-- Bloco de números à direita, `tabular-nums` para os preços alinharem
                                     na vertical — é a comparação que a grade de cartões não permitia.
                                     `shrink-0` + `text-right` seguram a coluna a 390px. --}}
                                <div class="shrink-0 text-right api-preco-col">
                                    <p class="text-sm text-gray-900 tabular-nums leading-tight">
                                        @if ($d['precos'] !== [])
                                            R$ {{ number_format(min($d['precos']), 2, ',', '.') }}
                                        @elseif ($d['previsto'] !== null)
                                            R$ {{ number_format($d['previsto']['avulso'], 2, ',', '.') }}
                                        @else
                                            <span class="text-gray-500">Preço a definir</span>
                                        @endif
                                    </p>
                                    <p class="text-sm text-gray-500 leading-tight mt-0.5">
                                            @if ($d['previsto'] !== null)
                                                {{ 'previsto'.($d['previsto']['escada'] !== null ? " · até R$\u{00A0}".number_format($d['previsto']['atacado'], 2, ',', '.').' por volume' : '').($d['previsto']['emolumento'] ? ' + emolumento' : '').' · ' }}
                                            @elseif ($d['precoDesde'])
                                                a partir de ·
                                            @endif
                                        {{ $d['jurisdicao'] ?? '-' }}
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
            <button type="button" id="apis-limpar" class="text-sm font-semibold underline mt-2" style="color: var(--ui-tint-action-text);">Limpar filtros</button>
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
