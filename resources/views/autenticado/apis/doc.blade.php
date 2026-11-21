@php
    /**
     * Documentação de UMA API. Todo conteúdo vem da `EspecificacaoApi` — esta view só apresenta.
     * Texto de contrato escrito aqui viraria uma segunda verdade, e é a segunda verdade que
     * diverge.
     *
     * ══ Layout de três colunas (2026-08-22) ══
     *
     * Índice · prosa · código. O código deixou de ser um bloco no meio do texto e virou painel
     * grudado à direita, porque quem integra lê a descrição do parâmetro OLHANDO o exemplo — com o
     * `curl` 3.000px acima, cada parâmetro custava uma rolagem de ida e volta.
     *
     * A coluna do meio fica em ~530px a 1440px, que é medida de leitura, não estreiteza: as tabelas
     * de parâmetro e de campo viraram LISTA justamente porque uma tabela de quatro colunas nessa
     * largura só sabe rolar de lado. O que continua sendo tabela (códigos de erro) e o que é grade
     * (preço por UF) desceram para a faixa de largura cheia, abaixo do painel.
     */
    $tjgo = $spec->slug() === 'processos-tjgo';
    $orgao = $spec->orgao();
    $limites = $spec->limites();
    // 🔴 Vem do controller COM o `user_id`, nunca de `$spec->precos()` sem contexto: desde
    // 2026-08-21 a margem do ONR é por tier de assinatura, e recalcular aqui devolveria o tier
    // "demais" (o mais caro) para um cliente que paga menos — a doc contradizendo a fatura.
    $precos = $precos ?? $spec->precos();
    $precosValidos = array_filter($precos, fn ($p) => $p !== null);
    $semPreco = array_keys(array_diff_key($precos, $precosValidos));
    // Um preço só (jurisdição `BR`, ou uma UF): nada a comparar entre estados. A grade de dispersão
    // e o texto de emolumento são do repasse de cartório (2026-10-20, CAR a R$ 2,99 publicava
    // "varia por UF" e "Mais barata BR / Mais cara BR, 1,0×").
    $precoUnico = count($precosValidos) === 1;
    /*
     * ══ A seção de preço é a MESMA nas três APIs do registro de imóveis (13/11/2026) ══
     *
     * Matrícula e inteiro teor publicam `BR` em `precos()` (o piso nacional, que é o que o card
     * anuncia), e por isso caíam na seção "Preço", de um número só, enquanto a pesquisa prévia
     * tinha "Preço por UF". A spec que sabe dar referência por estado
     * (`precosReferenciaPorUf()`, fora da interface como `cobertura()`) alimenta a mesma grade.
     * O cabeçalho da página continua lendo `$precosValidos` — o piso não muda.
     */
    $referenciaUf = $spec->integravel() && method_exists($spec, 'precosReferenciaPorUf') ? $spec->precosReferenciaPorUf() : [];
    $porReferencia = array_filter($referenciaUf, fn ($p) => $p !== null) !== [];
    $precosTabela = $porReferencia ? array_filter($referenciaUf, fn ($p) => $p !== null) : $precosValidos;
    $semPrecoTabela = $porReferencia ? array_keys(array_diff_key($referenciaUf, $precosTabela)) : $semPreco;
    $tabelaUnica = count($precosTabela) === 1;
    // Passo a passo no Postman: as três do registro de imóveis, que são pedido + acompanhamento.
    $comPassoAPasso = $spec->integravel() && in_array($spec->chaveFonte(), ['pesquisa_previa_bens', 'registradores_matricula', 'registradores_certidao'], true);
    // Avulso e assinante lado a lado (11/11/2026). No cartório é a TAXA da requisição: o
    // emolumento é do cartório, e somá-lo ao número de destaque fazia a página anunciar "R$ 54"
    // como o nosso preço. `null` = fonte que não cabe no par; a página segue com o preço de tabela.
    $par = \App\Support\Api\PrecoVitrineApi::de($spec);
    $reais = fn (float $v) => 'R$ '.number_format($v, 2, ',', '.');
    $cobertura = $cobertura ?? null;

    /*
     * Esta view serve DOIS hosts. Na área logada os links são internos (`/app/...`, com `data-link`
     * para o spa.js); na doc pública de `api.oficialdata.com.br` o mesmo `/app/apis` cairia num
     * 404 do `RestringeHostApi`, porque lá só responde o que é API.
     *
     * O padrão é o comportamento de sempre — quem não passa nada continua na área logada.
     */
    $voltarUrl = $voltarUrl ?? (request()->routeIs('portal.api.*') ? \App\Support\Api\PortalApi::url('/catalogo') : '/app/apis');
    $voltarRotulo = $voltarRotulo ?? 'Todas as APIs';
    $suporteUrl = $suporteUrl ?? (request()->routeIs('portal.api.*') ? \App\Support\Api\PortalApi::url('/suporte') : '/app/suporte');

    $json = fn (array $v) => json_encode($v, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

    /*
     * Coloração de sintaxe, no servidor. Sem biblioteca e sem `innerHTML`: o JSON é escapado com
     * `ENT_NOQUOTES` ANTES de qualquer marcação — `&`, `<` e `>` viram entidade, as aspas ficam
     * literais (estamos dentro de `<pre>`, não de atributo) e por isso o regex enxerga uma string
     * JSON como `"…"` de verdade.
     *
     * A alternância é ordenada: a string inteira casa antes dos dígitos que existam dentro dela, e
     * o `(\s*:)` opcional é o que separa CHAVE de valor sem precisar de um parser.
     */
    $realce = function (string $bruto, bool $numeros = true): string {
        $seguro = htmlspecialchars($bruto, ENT_NOQUOTES, 'UTF-8');

        // Fora do JSON só as strings são coloridas: no `curl`, `\d+` acertaria o `1` de `/v1/` e
        // pintaria um pedaço do caminho como se fosse valor.
        $padrao = $numeros
            ? '/("(?:[^"\\\\]|\\\\.)*")(\s*:)?|\b(true|false|null)\b|(-?\d+(?:\.\d+)?)/u'
            : '/("(?:[^"\\\\]|\\\\.)*")(\s*:)?/u';

        return preg_replace_callback(
            $padrao,
            function (array $m) {
                if (($m[1] ?? '') !== '') {
                    $chave = ($m[2] ?? '') !== '';

                    return '<span style="color: '.($chave ? 'var(--api-sintaxe-chave, #93c5fd)' : 'var(--api-sintaxe-str, #a7f3d0)').'">'.$m[1].'</span>'.($m[2] ?? '');
                }

                if (($m[3] ?? '') !== '') {
                    return '<span style="color: var(--api-sintaxe-bool, #c4b5fd)">'.$m[3].'</span>';
                }

                return '<span style="color: var(--api-sintaxe-num, #fcd34d)">'.$m[4].'</span>';
            },
            $seguro,
        ) ?? $seguro;
    };

    /*
     * Paleta das notas. Cada nível é: faixa lateral · chip · rótulo do chip.
     *
     * 🔴 O corpo do texto NÃO entra na cor. Até 2026-08-21 a nota inteira era uma caixa tingida com
     * o texto na mesma matiz (vermelho sobre vermelho), e três notas críticas seguidas viravam um
     * muro que ninguém lia — o destaque some quando tudo é destaque. Agora o cartão é branco, e o
     * nível se anuncia pela faixa de 3px e pelo chip. Cores inline por regra do DS (Tailwind v4
     * compila cor para `oklch()`); o âmbar é o token `#b45309`.
     *
     * 🔴 **Cada cor sai como `var(--api-*, #hex)`, e o `#hex` é o valor do DANFE.** Esta view serve
     * DOIS hosts (ver o bloco de `$voltarUrl`): na área logada nenhum `--api-*` existe, o fallback
     * vence e nada muda; na doc pública `api_docs/partials/estilo.blade.php` declara os tokens e a
     * mesma peça sai na paleta daquele documento — clara ou escura, conforme o tema do visitante.
     * Sem isto, o tema escuro imprimia chip claro e caixa creme (`#fffbeb`) com o texto já repintado
     * para o cinza-claro do documento: cinza sobre creme, ilegível de verdade. Cor NOVA aqui nasce
     * pelo mesmo par — hex do DANFE no fallback, token declarado lá.
     */
    $tomNota = [
        'critico' => ['var(--api-critico-faixa, #b91c1c)', 'Custa dinheiro se você ignorar'],
        'atencao' => ['var(--api-atencao-faixa, #b45309)', 'Vale saber antes de integrar'],
        'info' => ['var(--api-info-faixa, #1e4679)', 'Contexto'],
    ];

    /*
     * ══ O nível é GRUPO, não crachá (2026-09-01) ══
     *
     * Cada cartão trazia um selo "CRÍTICO" preenchido, e como quase todo item de uma spec bem
     * escrita é crítico, o resultado era a mesma palavra gritada seis vezes seguidas em vermelho —
     * de novo o muro que a nota lavada tinha resolvido em 2026-08-21, só que na cor do selo. O
     * nível agora se anuncia UMA vez, no título do grupo, e cada cartão fica com a faixa de 3px.
     *
     * Os rótulos dizem a CONSEQUÊNCIA em vez do jargão de severidade: quem lê a doc não está
     * classificando risco, está decidindo o que precisa ler antes de gastar. Por isso também some o
     * placar do cabeçalho — ele existia para dar o tamanho da pilha, e o título de cada grupo já
     * traz a contagem no lugar certo.
     *
     * A ordem DENTRO do grupo é a da spec: os itens se referem uns aos outros ("por isso a chave de
     * idempotência"), e reordenar dentro do nível quebraria a linha de raciocínio.
     */
    $notas = $spec->notas();

    $gruposNotas = [];
    foreach (array_keys($tomNota) as $nivel) {
        $doNivel = array_values(array_filter($notas, fn (array $n) => ($n['nivel'] ?? 'info') === $nivel));

        if ($doNivel !== []) {
            $gruposNotas[$nivel] = $doNivel;
        }
    }

    // Nível que a spec inventou e o mapa não conhece cai em `info` — some do grupo dele seria
    // perder o item, e o cartão sem faixa continua legível.
    $conhecidos = array_keys($tomNota);
    $orfas = array_values(array_filter($notas, fn (array $n) => ! in_array($n['nivel'] ?? 'info', $conhecidos, true)));
    if ($orfas !== []) {
        $gruposNotas['info'] = array_merge($gruposNotas['info'] ?? [], $orfas);
    }

    $selosEstado = [
        \App\Services\Api\Contracts\EspecificacaoApi::DISPONIVEL => ['Disponível', 'var(--api-ok-bg, #ecfdf5)', 'var(--api-ok-ink, #047857)', 'var(--api-ok-borda, #a7f3d0)'],
        \App\Services\Api\Contracts\EspecificacaoApi::BETA => ['Beta', 'var(--api-atencao-bg, #fffbeb)', 'var(--api-atencao-ink, #b45309)', 'var(--api-atencao-borda, #fde68a)'],
        \App\Services\Api\Contracts\EspecificacaoApi::EM_CONSTRUCAO => ['Em construção', 'var(--api-neutro-bg, #f1f5f9)', 'var(--api-neutro-ink, #475569)', 'var(--api-neutro-borda, #cbd5e1)'],
    ];
    [$estadoLabel, $estadoFundo, $estadoTexto, $estadoBorda] =
        $selosEstado[$spec->estado()] ?? $selosEstado[\App\Services\Api\Contracts\EspecificacaoApi::EM_CONSTRUCAO];

    $codigos = app(\App\Services\Publico\CatalogoApiService::class);

    /*
     * ══ Campos da resposta, em blocos ══
     *
     * A spec entrega a lista PLANA de propósito (ver o docblock de `camposResposta()`): notação de
     * ponto num array simples. Quem transforma isso em árvore é a apresentação — agrupar aqui não
     * acrescenta verdade nenhuma ao contrato, só deixa de esconder a que já está no `caminho`.
     *
     * Um campo cujo caminho é PREFIXO de outros (`imoveis[]`, `cobertura`) descreve o bloco: vira
     * cabeçalho do grupo em vez de linha solta no meio dos campos de raiz.
     */
    $camposBrutos = $spec->camposResposta();

    $prefixos = [];
    foreach ($camposBrutos as $campo) {
        if (($corte = strrpos($campo['caminho'], '.')) !== false) {
            $prefixos[substr($campo['caminho'], 0, $corte)] = true;
        }
    }

    $gruposCampos = [];
    foreach ($camposBrutos as $campo) {
        $caminho = $campo['caminho'];

        if (isset($prefixos[$caminho])) {
            $gruposCampos[$caminho] ??= ['tipo' => null, 'descricao' => null, 'campos' => []];
            $gruposCampos[$caminho]['tipo'] = $campo['tipo'];
            $gruposCampos[$caminho]['descricao'] = $campo['descricao'];

            continue;
        }

        $corte = strrpos($caminho, '.');
        $grupo = $corte === false ? '' : substr($caminho, 0, $corte);
        $gruposCampos[$grupo] ??= ['tipo' => null, 'descricao' => null, 'campos' => []];
        $gruposCampos[$grupo]['campos'][] = $campo + [
            'prefixo' => $corte === false ? '' : substr($caminho, 0, $corte + 1),
            'folha' => $corte === false ? $caminho : substr($caminho, $corte + 1),
        ];
    }

    // `data[]` é o nome real do bloco raiz na resposta — não um rótulo editorial inventado aqui.
    $rotuloGrupo = fn (string $chave) => $chave === '' ? 'data[]' : $chave;

    // Conta LINHAS, não entradas da spec: `imoveis[]` e `cobertura` viraram cabeçalho de bloco, e
    // somá-los aqui faria o contador do filtro (que só enxerga linha) discordar do título assim que
    // alguém digitasse e apagasse — foi o que aconteceu na primeira versão (28 virava 26).
    $totalCampos = array_sum(array_map(fn ($grupo) => count($grupo['campos']), $gruposCampos));

    // Mapa + tabela de tribunais: só a spec que sabe onde pesquisa (busca nacional, 12/11/2026).
    $coberturaTribunais = method_exists($spec, 'coberturaTribunais') ? $spec->coberturaTribunais() : null;

    // Índice lateral: derivado das seções que realmente existem nesta spec, não fixo.
    $secoes = array_values(array_filter([
        ['id' => 'visao-geral', 'rotulo' => 'Visão geral'],
        $coberturaTribunais !== null ? ['id' => 'cobertura', 'rotulo' => 'Cobertura'] : null,
        $comPassoAPasso ? ['id' => 'passo-a-passo', 'rotulo' => 'Testar no Postman'] : null,
        ['id' => 'antes-de-comecar', 'rotulo' => 'Antes de começar'],
        ['id' => 'requisicao', 'rotulo' => 'Requisição'],
        ['id' => 'resposta', 'rotulo' => 'Resposta'],
        ['id' => 'erros', 'rotulo' => 'Códigos de erro'],
        $precosTabela !== [] ? ['id' => 'precos', 'rotulo' => $tabelaUnica ? 'Preço' : 'Preço por UF'] : null,
        $spec->integravel() ? ['id' => 'orcamento', 'rotulo' => 'Orçamento'] : null,
        ['id' => 'limites', 'rotulo' => 'Limites e desempenho'],
        ['id' => 'versionamento', 'rotulo' => 'Versionamento'],
    ]));

    $respostaJson = $json($spec->exemploResposta());
    /*
     * 🔴 A base sai de config, NUNCA escrita à mão.
     *
     * Histórico curto e útil: esta linha publicou `https://api.oficialdata.com.br` cru até
     * 2026-08-31, quando o host resolvia (mesmo IP) mas NÃO tinha certificado — `curl` colado
     * desta página morria no handshake TLS, antes do `401` que provaria que a credencial estava
     * errada, e o integrador depurava o token dele por causa de um endereço nosso. A correção
     * daquele dia foi cair em `APP_URL`, que atendia porque `/v1/*` também mora na raiz.
     *
     * Ainda em 2026-08-31 o subdomínio ganhou router no Traefik e certificado do Let's Encrypt
     * (`docker-compose.yml`, router `od-api`), então a condição que a correção esperava — "se um
     * dia o subdomínio ganhar vhost e certificado, o valor muda numa config própria" — se cumpriu:
     * a config própria é `API_URL` / `Marca::urlApi()`.
     *
     * A ordem importa. `Marca::urlApi()` primeiro porque é o endereço CANÔNICO da API: é o que o
     * `servers` do OpenAPI declara e o que a doc pública mostra, e um `curl` que ensina a raiz
     * enquanto o OpenAPI ensina o subdomínio é a divergência que esta view existe para não ter.
     * `APP_URL` continua como reserva porque `/v1/*` segue atendendo na raiz (dois tokens em
     * campo foram emitidos antes do subdomínio) e porque em ambiente sem `API_URL` é o único
     * endereço que responde.
     */
    $baseApi = \App\Support\Marca::urlApi() ?: rtrim((string) config('app.url'), '/');

    $curl = 'curl -X '.$spec->metodo().' '.$baseApi.$spec->caminho()." \\\n"
        .'  -H "Authorization: Bearer SEU_TOKEN" \\'."\n"
        .'  -H "Content-Type: application/json" \\'."\n"
        ."  -d '".$json($spec->exemploRequisicao())."'";

    $exemplosIntegracao = $spec->integravel()
        ? app(\App\Services\Api\ExemplosConsultaApi::class)->para($spec, $baseApi)
        : ['curl' => ['rotulo' => 'Requisição', 'codigo' => $curl]];

    $codigo = [
        'curl' => $curl,
        'curlHtml' => $realce($curl, false),
        'respostaJson' => $respostaJson,
        'respostaHtml' => $realce($respostaJson),
        'exemplosIntegracao' => $exemplosIntegracao,
        'integravel' => $spec->integravel(),
    ];

    // Cabeçalho de tabela: uma classe só. Sobrou uma tabela (códigos de erro), mas o token continua
    // aqui porque é o contrato do thead do DS, não uma variável de conveniência local.
    $th = 'text-left text-sm font-semibold text-gray-600 px-3 py-2 border-b border-gray-200';

    // Cabeçalho de seção: o mesmo par título+legenda em oito blocos. Divergiu uma vez.
    $tituloSecao = 'text-sm font-bold text-gray-900';
    $legendaSecao = 'text-sm text-gray-500 mt-0.5 leading-relaxed';
@endphp

<div class="min-h-screen bg-gray-100">
    <div class="w-full px-3 sm:px-4 lg:px-6 py-4 sm:py-6">

        {{-- A topbar já mostra a trilha completa. Aqui basta a volta — repetir a trilha inteira era
             a mesma informação duas vezes a 40px de distância. --}}
        <a href="{{ $voltarUrl }}" data-link
           class="inline-flex items-center gap-1 text-sm font-semibold text-gray-500 hover:text-gray-900 mb-3 transition-colors">
            <span aria-hidden="true">&lsaquo;</span> {{ $voltarRotulo }}
        </a>

        {{-- ============ CABEÇALHO DO ENDPOINT ============ --}}
        <header class="border border-gray-300 rounded bg-white overflow-hidden mb-4 sm:mb-6">
            <div class="p-4 sm:p-6">
                <div class="flex items-start gap-3 sm:gap-4">
                    @if ($orgao['logo'])
                        <span class="w-12 h-12 sm:w-14 sm:h-14 shrink-0 flex items-center justify-center border border-gray-200 rounded bg-white p-2">
                            <img src="{{ asset($orgao['logo']) }}" alt="" loading="lazy" decoding="async" class="max-w-full max-h-full object-contain">
                        </span>
                    @endif
                    <div class="min-w-0 flex-1">
                        <p class="text-sm text-gray-500 leading-tight">{{ $orgao['nome'] }}</p>
                        <h1 class="text-xl sm:text-2xl font-bold text-gray-900 leading-snug tracking-tight">{{ $spec->nome() }}</h1>
                        <p class="text-sm text-gray-600 leading-relaxed mt-1 max-w-2xl">{{ $spec->resumo() }}</p>
                        @if ($orgao['site'])
                            <a href="{{ $orgao['site'] }}" target="_blank" rel="noopener nofollow"
                               class="inline-block text-sm text-blue-700 hover:underline mt-1.5">Site oficial da fonte &nearr;</a>
                        @endif
                    </div>
                    <span class="text-sm font-semibold px-2 py-0.5 rounded-full border shrink-0"
                          style="background-color: {{ $estadoFundo }}; color: {{ $estadoTexto }}; border-color: {{ $estadoBorda }}">{{ $estadoLabel }}</span>
                </div>

                {{-- Barra do endpoint. O verbo, o caminho e a versão são UMA informação só e
                     estavam em três caixinhas soltas; juntos leem como a linha que se copia
                     para o cliente HTTP — e o botão copia exatamente ela. --}}
                <div class="flex items-center gap-2 rounded mt-4 px-3 py-2 overflow-x-auto" style="background-color: var(--api-codigo-bg, #0f172a)">
                    <span class="text-sm font-mono font-bold px-1.5 py-0.5 rounded shrink-0"
                          style="background-color: var(--api-acao, var(--ui-action)); color: var(--api-acao-ink, #ffffff)">{{ $spec->metodo() }}</span>
                    <code class="text-sm sm:text-sm font-mono text-slate-100 whitespace-nowrap">{{ $spec->caminho() }}</code>
                    <span class="text-sm font-mono text-slate-400 border border-slate-600 rounded px-1.5 py-0.5 shrink-0">{{ $spec->versao() }}</span>
                    <button type="button" class="ml-auto shrink-0 text-sm font-semibold text-slate-300 hover:text-white border border-slate-600 hover:border-slate-400 rounded px-2 py-1 transition-colors"
                            data-copiar="{{ $spec->caminho() }}">Copiar</button>
                </div>
            </div>

            {{-- Faixa de números do cabeçalho: cobertura, tempo e piso de preço na MESMA linha.
                 São as quatro perguntas que se faz antes de ler contrato nenhum ("cobre o meu
                 estado? demora? custa quanto?"), e cada uma morava numa seção diferente. --}}
            <div class="border-t border-gray-200 bg-gray-50">
                <div class="grid grid-cols-2 sm:grid-cols-4 divide-x divide-y sm:divide-y-0 divide-gray-200">
                    @if ($cobertura)
                        <div class="p-3 sm:p-4">
                            <p class="text-base font-semibold text-gray-900">UFs vendáveis</p>
                            <p class="text-lg font-bold text-gray-900 mt-0.5">{{ $cobertura['ufs_vendaveis'] }}<span class="text-sm font-normal text-gray-500">/{{ $cobertura['ufs'] }}</span></p>
                        </div>
                        <div class="p-3 sm:p-4">
                            <p class="text-base font-semibold text-gray-900">Cartórios</p>
                            <p class="text-lg font-bold text-gray-900 mt-0.5">{{ number_format($cobertura['cartorios'], 0, ',', '.') }}</p>
                            <p class="text-sm text-gray-500">{{ $cobertura['indisponiveis'] }} indisponíveis</p>
                        </div>
                    @endif
                    <div class="p-3 sm:p-4">
                        <p class="text-base font-semibold text-gray-900">Tempo típico</p>
                        <p class="text-lg font-bold text-gray-900 mt-0.5">{{ $limites['latencia_p50_s'] ? $limites['latencia_p50_s'].'s' : 'não medido' }}</p>
                    </div>
                    @if ($par !== null)
                    <div class="p-3 sm:p-4">
                        <p class="text-base font-semibold text-gray-900">{{ $par['emolumento'] ? 'Taxa por requisição' : 'Preço por requisição' }}</p>
                        <p class="text-lg font-bold text-gray-900 mt-0.5">{{ $reais($par['avulso']) }}</p>
                        <p class="text-sm text-gray-500">
                            avulso · assinante <span class="font-semibold text-gray-900">{{ $reais($par['assinante']) }}</span>@if ($par['emolumento']) · emolumento do cartório à parte @endif
                        </p>
                    </div>
                    @else
                    <div class="p-3 sm:p-4">
                        <p class="text-base font-semibold text-gray-900">{{ $precosValidos === [] ? 'Preço a definir' : ($precoUnico ? 'Preço' : 'A partir de') }}</p>
                        <p class="text-lg font-bold text-gray-900 mt-0.5">
                            {{ $precosValidos !== [] ? 'R$ '.number_format(min($precosValidos), 2, ',', '.') : '—' }}
                        </p>
                        @if ($precosValidos !== [])
                            <p class="text-sm text-gray-500">{{ $precoUnico ? 'por consulta' : 'por consulta, varia por UF' }}</p>
                        @endif
                    </div>
                    @endif
                </div>
                @if ($cobertura)
                    <p class="text-sm text-gray-500 px-3 sm:px-4 py-2 border-t border-gray-200">
                        Cobertura medida na origem em
                        {{ $cobertura['medida_em'] ? \Illuminate\Support\Carbon::parse($cobertura['medida_em'])->format('d/m/Y') : '—' }}.
                        Cartório indisponível na medição entra na contagem.
                    </p>
                @endif
            </div>
        </header>

        <div class="grid grid-cols-1 lg:grid-cols-[190px_minmax(0,1fr)] gap-4 lg:gap-6">

            {{--
                Índice. DUAS formas, e a diferença é só CSS.

                No desktop é a coluna fixa (`lg:sticky`, `top: 72px` porque a topbar é `sticky
                top-0` com 56px — folga menor entrega a seção por baixo dela). Sem moldura: um card
                branco de 190px sobre uma coluna de 8.000px vira retângulo vazio pendurado no topo —
                era o defeito mais visível da versão anterior. A moldura só existe no celular, onde
                a faixa de chips precisa de fundo para se separar do conteúdo.

                No celular a mesma lista vira UMA faixa rolável de chips. Empilhada ela media ~600px
                e engolia a primeira tela inteira antes do título da API. Nada é escondido: os mesmos
                destinos continuam ali, deitados.
            --}}
            <nav class="lg:sticky lg:top-[72px] lg:self-start border border-gray-200 rounded bg-white p-2 lg:border-0 lg:bg-transparent lg:p-0"
                 aria-label="Seções da documentação" data-indice-doc>
                <p class="hidden lg:block text-base font-semibold text-gray-900 mb-2 px-2">Nesta página</p>
                <ul class="flex gap-1.5 overflow-x-auto lg:block lg:gap-0 lg:space-y-0.5 lg:overflow-visible">
                    @foreach ($secoes as $secao)
                        <li class="shrink-0 lg:shrink">
                            <a href="#{{ $secao['id'] }}"
                               data-indice-item="{{ $secao['id'] }}"
                               class="block whitespace-nowrap text-sm text-gray-600 hover:text-gray-900 hover:bg-gray-100 rounded border border-gray-200 lg:border-0 lg:border-l-2 lg:border-gray-200 lg:rounded-none px-2 py-1.5 transition-colors">{{ $secao['rotulo'] }}</a>
                        </li>
                    @endforeach
                </ul>
            </nav>

            <div class="min-w-0">

                {{-- ══════ FAIXA 1: prosa à esquerda, código grudado à direita ══════ --}}
                <div class="xl:grid xl:grid-cols-[minmax(0,1fr)_minmax(330px,380px)] xl:gap-5 xl:items-start">

                    <div class="min-w-0 space-y-4 sm:space-y-6">

                        {{-- ============ VISÃO GERAL ============ --}}
                        <section id="visao-geral" class="border border-gray-300 rounded bg-white scroll-mt-[72px]">
                            <div class="bg-gray-50 border-b border-gray-200 px-4 sm:px-5 py-3 rounded-t">
                                <h2 class="{{ $tituloSecao }}">Visão geral</h2>
                            </div>
                            <div class="p-4 sm:p-5 space-y-3">
                                @foreach ($spec->descricao() as $paragrafo)
                                    <p class="text-sm text-gray-700 leading-relaxed">{!! \App\Support\TextoDoc::formatar($paragrafo) !!}</p>
                                @endforeach
                            </div>
                        </section>

                        @if ($comPassoAPasso)
                            @include('api_docs.partials.pesquisa-previa-passo-a-passo')
                        @endif

                        @if ($coberturaTribunais !== null)
                            @include('autenticado.apis.partials.cobertura-tribunais')
                        @endif

                        {{-- ============ ANTES DE COMEÇAR (as notas) ============ --}}
                        <section id="antes-de-comecar" class="scroll-mt-[72px]">
                            <h2 class="{{ $tituloSecao }}">Antes de começar</h2>
                            <p class="text-sm text-gray-500 mb-4 mt-0.5 leading-relaxed">
                                Cobrança, idempotência e leitura do resultado. Leia antes da primeira chamada.
                            </p>

                            <div class="space-y-5">
                                @foreach ($gruposNotas as $nivel => $doNivel)
                                    {{-- `$rotuloNivel`, não `$rotuloGrupo`: aquele nome já é o closure que
                                         rotula bloco de campo mais abaixo, e sobrescrevê-lo aqui derrubava a
                                         página inteira em 500 ("Call to undefined function"). --}}
                                    @php [$faixa, $rotuloNivel] = $tomNota[$nivel]; @endphp
                                    <div>
                                        {{-- O título do grupo carrega a cor da faixa dos cartões dele: é o que
                                             liga os 3px da lateral ao que eles significam, sem repetir a palavra
                                             em cada cartão. --}}
                                        <p class="flex items-baseline gap-2 mb-2">
                                            <span class="text-base font-semibold"
                                                  style="color: {{ $faixa }}">{{ $rotuloNivel }}</span>
                                            <span class="text-sm text-gray-500">{{ count($doNivel) }}</span>
                                        </p>

                                        <div class="space-y-2.5">
                                            @foreach ($doNivel as $nota)
                                                <div class="border border-gray-200 rounded bg-white px-4 py-3.5"
                                                     style="box-shadow: inset 3px 0 0 {{ $faixa }}">
                                                    <p class="text-sm font-semibold text-gray-900">{{ $nota['titulo'] }}</p>
                                                    @foreach ($nota['paragrafos'] as $paragrafo)
                                                        <p class="text-sm text-gray-600 leading-relaxed mt-2">{!! \App\Support\TextoDoc::formatar($paragrafo) !!}</p>
                                                    @endforeach
                                                </div>
                                            @endforeach
                                        </div>
                                    </div>
                                @endforeach
                            </div>
                        </section>

                        {{-- ============ REQUISIÇÃO ============
                             Lista, não tabela. Quatro colunas ("Campo · Tipo · Obrig. · Descrição")
                             numa coluna de ~530px só sabiam rolar de lado; empilhado, o nome ganha o
                             peso, tipo e obrigatoriedade ficam na mesma linha do nome e a descrição
                             usa a largura inteira. --}}
                        <section id="requisicao" class="border border-gray-300 rounded bg-white scroll-mt-[72px]">
                            <div class="bg-gray-50 border-b border-gray-200 px-4 sm:px-5 py-3 rounded-t">
                                <h2 class="{{ $tituloSecao }}">Requisição</h2>
                                <p class="{{ $legendaSecao }}">
                                    Autentique com token no cabeçalho. Parâmetro obrigatório ausente é recusado com
                                    <code class="font-mono bg-white border border-gray-200 px-1 rounded">422</code>, antes de qualquer cobrança.
                                </p>
                            </div>

                            <div class="divide-y divide-gray-100">
                                @foreach ($spec->parametros() as $param)
                                    @php $alerta = \App\Support\TextoDoc::temAlerta($param['descricao']); @endphp
                                    <div class="px-4 sm:px-5 py-3"
                                         @if ($alerta) style="background-color: var(--api-atencao-bg, var(--ui-tint-amber-bg)); box-shadow: inset 3px 0 0 var(--api-atencao-faixa, #b45309)" @endif>
                                        <div class="flex flex-wrap items-baseline gap-x-2 gap-y-1">
                                            <code class="text-sm font-mono font-semibold text-blue-800 bg-blue-50 px-1.5 py-0.5 rounded-[4px]">{{ $param['nome'] }}</code>
                                            <span class="text-sm font-mono text-gray-500">{{ $param['tipo'] }}</span>
                                            @if ($param['obrigatorio'])
                                                <span class="text-base font-semibold" style="color: var(--api-critico-ink, var(--ui-tint-red-text))">obrigatório</span>
                                            @else
                                                <span class="text-base font-semibold text-gray-900">opcional</span>
                                            @endif
                                        </div>
                                        <p class="text-sm text-gray-600 leading-relaxed mt-1.5">{!! \App\Support\TextoDoc::formatar($param['descricao']) !!}</p>
                                    </div>
                                @endforeach
                            </div>
                        </section>

                        {{-- No tablet e no celular o painel de código entra AQUI, no fluxo: é o ponto
                             em que ele deixaria de ser visível se esperasse o fim da página. A partir
                             de `xl` some, e quem manda é a cópia grudada da coluna da direita. --}}
                        <div class="xl:hidden">
                            @include('autenticado.apis.partials.painel-codigo', $codigo + ['grudado' => false, 'assincrona' => $spec->integravel()])
                        </div>

                        {{-- ============ RESPOSTA: os campos ============
                             A peça mais consultada da página e a mais longa. Cada bloco tem faixa
                             própria, a folha do nome tem o peso e o prefixo fica cinza; o filtro
                             resolve "onde está `leitura_parcial`" sem rolar a página inteira. --}}
                        <section id="resposta" class="border border-gray-300 rounded bg-white scroll-mt-[72px]">
                            <div class="bg-gray-50 border-b border-gray-200 px-4 sm:px-5 py-3 rounded-t">
                                <div class="flex flex-wrap items-start justify-between gap-3">
                                    <div class="min-w-0">
                                        <h2 class="{{ $tituloSecao }}">Resposta</h2>
                                        <p class="{{ $legendaSecao }}">
                                            Dentro de <code class="font-mono bg-white border border-gray-200 px-1 rounded">data[]</code>:
                                            {{ $totalCampos }} campos em {{ count($gruposCampos) }} blocos.
                                        </p>
                                    </div>
                                    <div class="flex items-center gap-2 shrink-0">
                                        <input type="search" data-campos-filtro placeholder="Filtrar campo…"
                                               aria-label="Filtrar campos da resposta"
                                               class="w-32 sm:w-44 border border-gray-300 rounded text-sm px-2 py-1.5 focus:ring-1 focus:ring-gray-400 focus:border-gray-400">
                                        <span class="text-sm font-semibold text-gray-500 bg-gray-200 px-2 py-0.5 rounded whitespace-nowrap" data-campos-contagem>{{ $totalCampos }}</span>
                                    </div>
                                </div>

                                <p class="text-sm leading-relaxed rounded border px-2.5 py-2 mt-3"
                                   style="background-color: var(--api-atencao-bg, var(--ui-tint-amber-bg)); border-color: var(--api-atencao-borda, var(--ui-tint-amber-border)); color: var(--api-atencao-texto, var(--ui-tint-amber-text))">
                                    <span class="font-semibold">Campo que a origem não informou volta <code class="font-mono bg-white/70 px-1 rounded">null</code></span> —
                                    nunca <code class="font-mono bg-white/70 px-1 rounded">0</code> nem string vazia. Trate
                                    <code class="font-mono bg-white/70 px-1 rounded">null</code> como dado ausente, não como zero.
                                </p>
                            </div>

                            @foreach ($gruposCampos as $chaveGrupo => $grupo)
                                @php $idGrupo = 'bloco-'.\Illuminate\Support\Str::slug($rotuloGrupo($chaveGrupo) ?: 'raiz'); @endphp
                                <div data-campos-grupo>
                                    <div class="px-4 sm:px-5 py-2.5 border-b border-gray-200" style="background-color: var(--api-grupo-bg, var(--ui-surface-muted))">
                                        <div class="flex items-start justify-between gap-3">
                                            <div class="min-w-0">
                                                <span class="flex flex-wrap items-baseline gap-x-2">
                                                    <code id="{{ $idGrupo }}" class="text-sm font-mono font-bold text-gray-900 scroll-mt-[72px]">{{ $rotuloGrupo($chaveGrupo) }}</code>
                                                    <span class="text-base font-semibold text-gray-900">{{ $grupo['tipo'] ?? 'object' }}</span>
                                                </span>
                                                @if ($grupo['descricao'])
                                                    <p class="text-sm text-gray-600 leading-relaxed mt-1">{!! \App\Support\TextoDoc::formatar($grupo['descricao']) !!}</p>
                                                @endif
                                            </div>
                                            <span class="shrink-0 text-sm font-semibold text-gray-500 whitespace-nowrap" data-campos-grupo-contagem>{{ count($grupo['campos']) }} campos</span>
                                        </div>
                                    </div>

                                    <div class="divide-y divide-gray-100">
                                        @foreach ($grupo['campos'] as $campo)
                                            @php
                                                $alerta = \App\Support\TextoDoc::temAlerta($campo['descricao']);
                                                $ancora = 'campo-'.\Illuminate\Support\Str::slug(str_replace(['.', '[]'], ['-', ''], $campo['caminho']));
                                                $busca = \Illuminate\Support\Str::lower($campo['caminho'].' '.$campo['tipo'].' '.str_replace(['`', '🔴'], '', $campo['descricao']));
                                            @endphp
                                            <div id="{{ $ancora }}" class="group px-4 sm:px-5 py-3 scroll-mt-[72px] hover:bg-gray-50 transition-colors"
                                                 data-campos-linha data-busca="{{ $busca }}"
                                                 @if ($alerta) style="background-color: var(--api-atencao-bg, var(--ui-tint-amber-bg)); box-shadow: inset 3px 0 0 var(--api-atencao-faixa, #b45309)" @endif>
                                                <div class="flex flex-wrap items-baseline gap-x-2 gap-y-1">
                                                    {{-- `rounded-[4px]` e não `rounded`: a regra de raio canônico do DS
                                                         eleva `rounded` para 8px em qualquer `<a>` que embrulhe inline,
                                                         e uma pílula de 8px num chip de 20px de altura vira cápsula.
                                                         Chip de código é estrutura. --}}
                                                    <a href="#{{ $ancora }}"
                                                       class="text-sm font-mono bg-blue-50 px-1.5 py-0.5 rounded-[4px] hover:ring-1 hover:ring-blue-300">{{--
                                                        --}}@if ($campo['prefixo'] !== '')<span class="text-blue-800/45">{{ $campo['prefixo'] }}</span>@endif{{--
                                                        Sem quebra de linha entre os dois <span>: o espaço em branco
                                                        do Blade viraria um espaço renderizado e o caminho sairia
                                                        como `imoveis[]. cartorio`, que não é um caminho válido.
                                                        --}}<span class="font-semibold text-blue-800">{{ $campo['folha'] }}</span></a>
                                                    <span class="text-sm font-mono text-gray-500">{{ $campo['tipo'] }}</span>
                                                    @if ($campo['nulo'] ?? false)
                                                        <span class="text-sm font-mono px-1 py-0.5 rounded"
                                                              style="background-color: var(--api-neutro-bg, var(--ui-surface-strong)); color: var(--api-neutro-ink-suave, var(--ui-text-muted))">null</span>
                                                    @endif
                                                    <button type="button" aria-label="Copiar caminho do campo"
                                                            class="opacity-0 group-hover:opacity-100 focus:opacity-100 text-sm font-semibold text-gray-500 hover:text-gray-700 border border-gray-200 rounded px-1 transition-opacity"
                                                            data-copiar="{{ $campo['caminho'] }}">copiar</button>
                                                </div>
                                                <p class="text-sm text-gray-600 leading-relaxed mt-1.5">{!! \App\Support\TextoDoc::formatar($campo['descricao']) !!}</p>
                                            </div>
                                        @endforeach
                                    </div>
                                </div>
                            @endforeach

                            <p data-campos-vazio style="display: none" class="px-4 py-8 text-center text-sm text-gray-500">
                                Nenhum campo casa com esse filtro.
                            </p>
                        </section>
                    </div>

                    {{-- Coluna do código, grudada. `self-start` é o que faz o `sticky` valer: sem
                         ele o item de grade estica até a altura da linha e não sobra o que rolar. --}}
                    <aside class="hidden xl:block xl:sticky xl:top-[72px] xl:self-start">
                        @include('autenticado.apis.partials.painel-codigo', $codigo + ['grudado' => true, 'assincrona' => $spec->integravel()])
                    </aside>
                </div>

                {{-- ══════ FAIXA 2: largura cheia ══════
                     Tabela de erro e grade de preço por UF são dado tabular largo — espremê-las na
                     coluna de leitura só produziria rolagem lateral. --}}
                <div class="space-y-4 sm:space-y-6 mt-4 sm:mt-6">

                    {{-- ============ ERROS ============ --}}
                    <section id="erros" class="border border-gray-300 rounded bg-white scroll-mt-[72px] overflow-hidden">
                        <div class="bg-gray-50 border-b border-gray-200 px-4 sm:px-5 py-3">
                            <h2 class="{{ $tituloSecao }}">Códigos de erro</h2>
                            <p class="{{ $legendaSecao }} max-w-3xl">
                                O mesmo mapa que o motor usa em produção. Leia as colunas Estorna e Retenta antes de
                                integrar: nem toda falha devolve o dinheiro.
                            </p>
                        </div>

                        <div class="overflow-x-auto">
                            <table class="w-full min-w-[600px] text-sm border-collapse">
                                <thead>
                                    <tr>
                                        <th class="{{ $th }}">Classe</th>
                                        <th class="{{ $th }}">Códigos</th>
                                        <th class="{{ $th }}">Significa</th>
                                        <th class="{{ $th }}">Estorna</th>
                                        <th class="{{ $th }}">Retenta</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    @foreach ($codigos->codigos() as $linha)
                                        <tr class="align-top hover:bg-gray-50 transition-colors">
                                            <td class="px-3 py-2.5 border-b border-gray-100"><code class="text-sm font-mono font-semibold text-gray-700 bg-gray-100 px-1.5 py-0.5 rounded whitespace-nowrap">{{ $linha['classe'] }}</code></td>
                                            <td class="px-3 py-2.5 border-b border-gray-100">
                                                <span class="flex flex-wrap gap-1">
                                                    @foreach ($linha['codigos'] as $codigo)
                                                        <span class="text-sm font-mono text-gray-600 bg-gray-100 border border-gray-200 rounded px-1">{{ $codigo }}</span>
                                                    @endforeach
                                                </span>
                                            </td>
                                            <td class="px-3 py-2.5 border-b border-gray-100 text-gray-700 leading-relaxed">{{ $linha['significa'] }}</td>
                                            {{-- Só ESTORNA é colorido. Vermelho ali quer dizer "esta falha
                                                 fica com o seu dinheiro", que é o alerta que a própria
                                                 seção destaca. Pintar RETENTA na mesma escala diria que
                                                 `fatal` "não retenta" é ruim — não é: é a decisão certa
                                                 para um defeito que não se cura sozinho. --}}
                                            <td class="px-3 py-2.5 border-b border-gray-100 whitespace-nowrap">
                                                @if ($linha['estorna'] === 'Não')
                                                    <span class="text-sm font-semibold px-1.5 py-0.5 rounded"
                                                          style="background-color: var(--api-critico-chip-bg, var(--ui-tint-red-bg)); color: var(--api-critico-chip-ink, var(--ui-tint-red-text))">Não</span>
                                                @elseif ($linha['estorna'] === 'Sim')
                                                    <span class="text-sm font-semibold px-1.5 py-0.5 rounded"
                                                          style="background-color: var(--api-ok-bg, var(--ui-tint-green-bg)); color: var(--api-ok-ink, var(--ui-tint-green-text))">Sim</span>
                                                @else
                                                    <span class="text-sm text-gray-500">{{ $linha['estorna'] }}</span>
                                                @endif
                                            </td>
                                            <td class="px-3 py-2.5 border-b border-gray-100 whitespace-nowrap">
                                                @if ($linha['retenta'] === '—')
                                                    <span class="text-sm text-gray-500">—</span>
                                                @else
                                                    <span class="text-sm font-semibold px-1.5 py-0.5 rounded"
                                                          style="background-color: var(--api-neutro-bg, var(--ui-surface-strong)); color: var(--api-neutro-ink, var(--ui-text-soft))">{{ $linha['retenta'] }}</span>
                                                @endif
                                            </td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>

                        <div class="px-4 sm:px-5 py-4 border-t border-gray-200">
                            <div class="border border-gray-200 rounded p-3" style="box-shadow: inset 3px 0 0 var(--api-critico-faixa, #b91c1c)">
                                <p class="text-sm text-gray-800 leading-relaxed max-w-4xl">
                                    <span class="font-semibold">Estorno:</span>
                                    <code class="font-mono bg-gray-100 px-1 rounded">erro_participante</code> é a única
                                    classe que <span class="font-semibold">não</span> devolve o dinheiro — nela a origem
                                    respondeu recusando os dados do pedido. Corrija o alvo antes de repetir.
                                    <code class="font-mono bg-gray-100 px-1 rounded">fatal</code> é falha nossa e sempre estorna.
                                </p>
                            </div>

                            @if ($codigos->codigosPermanentes() !== [])
                                <p class="text-sm text-gray-500 mt-3 max-w-4xl">
                                    <span class="font-semibold text-gray-700">Permanentes:</span>
                                    não retente {{ implode(' e ', $codigos->codigosPermanentes()) }}. A fonte sai do ar na
                                    hora e a nossa equipe é avisada.
                                </p>
                            @endif
                        </div>
                    </section>

                    {{-- ============ PREÇOS ============ --}}
                    @if ($tabelaUnica)
                        <section id="precos" class="border border-gray-300 rounded bg-white scroll-mt-[72px] overflow-hidden">
                            <div class="bg-gray-50 border-b border-gray-200 px-4 sm:px-5 py-3">
                                <h2 class="{{ $tituloSecao }}">Preço</h2>
                                <p class="{{ $legendaSecao }} max-w-3xl">
                                    {{ $tjgo ? 'Preço por página consultada. Confira o orçamento em' : 'Preço único por consulta pelo canal API. Confira o orçamento em' }}
                                    <code class="font-mono bg-white border border-gray-200 px-1 rounded">POST /{{ $spec->versao() }}/orcamento/{{ $spec->slug() }}</code>
                                    antes de disparar em lote.
                                </p>
                            </div>
                            @if ($par !== null)
                                <div class="grid grid-cols-2 divide-x divide-gray-200 border-b border-gray-200 bg-white">
                                    <div class="p-3 sm:p-4">
                                        <p class="text-base font-semibold text-gray-900">Avulso</p>
                                        <p class="text-2xl font-bold text-gray-900 font-mono mt-0.5">{{ $reais($par['avulso']) }}</p>
                                        <p class="text-sm text-gray-500">por requisição, sem assinatura</p>
                                    </div>
                                    <div class="p-3 sm:p-4">
                                        <p class="text-base font-semibold text-gray-900">Assinante</p>
                                        <p class="text-2xl font-bold text-gray-900 font-mono mt-0.5">{{ $reais($par['assinante']) }}</p>
                                        <p class="text-sm text-gray-500">plano Integrador, e durante o período de teste</p>
                                    </div>
                                </div>
                                @if ($par['emolumento'])
                                    <p class="text-sm text-gray-600 px-4 sm:px-5 py-3 border-b border-gray-200 leading-relaxed max-w-3xl">
                                        Esta é a nossa taxa por requisição. O <span class="font-semibold">emolumento do cartório</span>
                                        é cobrado à parte, pelo valor que o cartório fixa, e aparece separado no orçamento.
                                    </p>
                                @endif
                            @endif
                            <div class="p-4 sm:p-5">
                                @if ($par === null)
                                    <p class="text-2xl font-bold text-gray-900 font-mono">R$ {{ number_format(reset($precosValidos), 2, ',', '.') }}</p>
                                    <p class="text-sm text-gray-500 mt-0.5">{{ $tjgo ? 'por página' : 'por consulta' }}</p>
                                @elseif ($par['emolumento'])
                                    <p class="text-sm text-gray-600 leading-relaxed max-w-3xl">
                                        Exemplo de total no avulso, já com o emolumento:
                                        <span class="font-semibold text-gray-900 font-mono">R$ {{ number_format(reset($precosValidos), 2, ',', '.') }}</span>.
                                        O emolumento muda conforme o cartório; o orçamento calcula sobre o pedido real.
                                    </p>
                                @endif
                                <p class="text-sm text-blue-800 bg-blue-50 border border-blue-200 rounded p-2.5 mt-3 leading-relaxed max-w-3xl">
                                    Acordos vigentes prevalecem. O valor exato da sua conta é o que o orçamento devolve.
                                </p>
                            </div>
                        </section>
                    @elseif ($precosTabela !== [])
                        @php
                            $menorPreco = min($precosTabela);
                            $maiorPreco = max($precosTabela);
                            $ufMenor = array_search($menorPreco, $precosTabela, true);
                            $ufMaior = array_search($maiorPreco, $precosTabela, true);

                            $ordenados = array_values($precosTabela);
                            sort($ordenados);
                            $meio = intdiv(count($ordenados), 2);
                            $mediana = count($ordenados) % 2
                                ? $ordenados[$meio]
                                : ($ordenados[$meio - 1] + $ordenados[$meio]) / 2;
                        @endphp
                        <section id="precos" class="border border-gray-300 rounded bg-white scroll-mt-[72px] overflow-hidden">
                            <div class="bg-gray-50 border-b border-gray-200 px-4 sm:px-5 py-3">
                                <h2 class="{{ $tituloSecao }}">Preço por UF</h2>
                                <p class="{{ $legendaSecao }} max-w-3xl">
                                    {{ $tjgo ? 'Preço por página consultada. Confira o orçamento em' : 'Emolumento de cartório, fixado por lei estadual. Orce em' }}
                                    <code class="font-mono bg-white border border-gray-200 px-1 rounded">POST /{{ $spec->versao() }}/orcamento/{{ $spec->slug() }}</code>
                                    antes de disparar em lote.
                                </p>
                            </div>

                            {{-- A dispersão É o dado comercial desta seção, e num grid de 26 células
                                 iguais ela não aparece. Os três números do topo dizem em uma linha o
                                 que a grade leva 26 células para insinuar. --}}
                            @if ($par !== null)
                                <div class="grid grid-cols-2 divide-x divide-gray-200 border-b border-gray-200 bg-white">
                                    <div class="p-3 sm:p-4">
                                        <p class="text-base font-semibold text-gray-900">Avulso</p>
                                        <p class="text-2xl font-bold text-gray-900 font-mono mt-0.5">{{ $reais($par['avulso']) }}</p>
                                        <p class="text-sm text-gray-500">por requisição, sem assinatura</p>
                                    </div>
                                    <div class="p-3 sm:p-4">
                                        <p class="text-base font-semibold text-gray-900">Assinante</p>
                                        <p class="text-2xl font-bold text-gray-900 font-mono mt-0.5">{{ $reais($par['assinante']) }}</p>
                                        <p class="text-sm text-gray-500">plano Integrador, e durante o período de teste</p>
                                    </div>
                                </div>
                                @if ($par['emolumento'])
                                    <p class="text-sm text-gray-600 px-4 sm:px-5 py-3 border-b border-gray-200 leading-relaxed max-w-3xl">
                                        Esta é a nossa taxa por requisição. O <span class="font-semibold">emolumento do cartório</span>
                                        é cobrado à parte, pelo valor que o cartório fixa, e aparece separado no orçamento.
                                    </p>
                                @endif
                            @endif
                            <div class="grid grid-cols-3 divide-x divide-gray-200 border-b border-gray-200 bg-gray-50">
                                <div class="p-3 sm:p-4">
                                    <p class="text-base font-semibold text-gray-900">Mais barata</p>
                                    <p class="text-lg font-bold mt-0.5" style="color: var(--api-ok-ink, var(--ui-tint-green-text))">R$ {{ number_format($menorPreco, 2, ',', '.') }}</p>
                                    <p class="text-sm text-gray-500">{{ $ufMenor }}</p>
                                </div>
                                <div class="p-3 sm:p-4">
                                    <p class="text-base font-semibold text-gray-900">Mediana</p>
                                    <p class="text-lg font-bold text-gray-900 mt-0.5">R$ {{ number_format($mediana, 2, ',', '.') }}</p>
                                    <p class="text-sm text-gray-500">{{ count($precosTabela) }} {{ $porReferencia ? 'UFs com referência' : 'UFs vendáveis' }}</p>
                                </div>
                                <div class="p-3 sm:p-4">
                                    <p class="text-base font-semibold text-gray-900">Mais cara</p>
                                    <p class="text-lg font-bold mt-0.5" style="color: var(--api-critico-ink, var(--ui-tint-red-text))">R$ {{ number_format($maiorPreco, 2, ',', '.') }}</p>
                                    <p class="text-sm text-gray-500">{{ $ufMaior }} — {{ number_format($maiorPreco / $menorPreco, 1, ',', '.') }}× a mais barata</p>
                                </div>
                            </div>

                            <div class="p-4 sm:p-5">
                                {{-- A margem sobre o repasse varia por TIER de assinatura, então o valor
                                     abaixo é o desta conta. Sem dizer isso, quem troca de plano acha que a
                                     doc estava errada. --}}
                                <p class="text-sm text-blue-800 bg-blue-50 border border-blue-200 rounded p-2.5 mb-3 leading-relaxed max-w-3xl">
                                    @if ($porReferencia && $par !== null)
                                        Total de referência por UF <span class="font-semibold">no avulso</span>: o menor emolumento medido na UF, execução aplicável e a taxa de {{ $reais($par['avulso']) }}.
                                        O emolumento muda conforme o município e o cartório; o orçamento calcula sobre o imóvel do pedido.
                                        Para o assinante, o total de cada UF cai {{ $reais($par['avulso'] - $par['assinante']) }}. Acordos vigentes prevalecem.
                                    @elseif ($par !== null && $par['emolumento'])
                                        Total por UF <span class="font-semibold">no avulso</span>: emolumento do cartório, execução aplicável e a taxa de {{ $reais($par['avulso']) }}.
                                        Para o assinante, o total de cada UF cai {{ $reais($par['avulso'] - $par['assinante']) }}. Acordos vigentes prevalecem.
                                    @else
                                    Estes são <span class="font-semibold">os preços da sua conta</span>:
                                    {{ $tjgo ? 'consulta processual por página pelo canal API.' : 'emolumento do cartório, execução aplicável e taxa de serviço do canal API.' }} Acordos vigentes prevalecem.
                                    @endif
                                </p>

                                <div class="grid grid-cols-3 sm:grid-cols-5 lg:grid-cols-7 xl:grid-cols-9 gap-2">
                                    @foreach ($precosTabela as $uf => $preco)
                                        @php
                                            $extremo = $preco === $menorPreco ? 'menor' : ($preco === $maiorPreco ? 'maior' : null);
                                            $corBarra = $extremo === 'maior'
                                                ? 'var(--api-critico-ink, #b91c1c)'
                                                : ($extremo === 'menor' ? 'var(--api-ok-ink, #047857)' : 'var(--api-neutro-barra, #94a3b8)');
                                        @endphp
                                        <div class="border rounded px-2 pt-1.5 pb-1 {{ $extremo ? '' : 'border-gray-200' }}"
                                             @if ($extremo === 'menor') style="border-color: var(--api-ok-borda, var(--ui-tint-green-border)); background-color: var(--api-ok-bg-suave, var(--ui-tint-green-bg))"
                                             @elseif ($extremo === 'maior') style="border-color: var(--api-critico-borda, var(--ui-tint-red-border)); background-color: var(--api-critico-bg-suave, var(--ui-tint-red-bg))" @endif>
                                            <p class="text-sm font-semibold text-gray-500">{{ $uf }}</p>
                                            <p class="text-sm font-semibold text-gray-900 font-mono">{{ number_format($preco, 2, ',', '.') }}</p>
                                            {{-- A barra é a dispersão desenhada: com 16× entre extremos, ler
                                                 26 números soltos não constrói a escala que um traço constrói
                                                 de imediato. Proporcional ao maior preço. --}}
                                            <span class="block h-[3px] rounded-full bg-gray-200 mt-1" aria-hidden="true">
                                                <span class="block h-full rounded-full"
                                                      style="width: {{ max(3, round($preco / $maiorPreco * 100)) }}%; background-color: {{ $corBarra }}"></span>
                                            </span>
                                        </div>
                                    @endforeach
                                </div>

                                @if ($porReferencia && $semPrecoTabela !== [])
                                    <p class="text-sm leading-relaxed rounded border p-3 mt-3 max-w-3xl"
                                       style="background-color: var(--api-atencao-bg, var(--ui-tint-amber-bg)); border-color: var(--api-atencao-borda, var(--ui-tint-amber-border)); color: var(--api-atencao-texto, var(--ui-tint-amber-text))">
                                        <span class="font-semibold">Sem referência: {{ implode(', ', $semPrecoTabela) }}.</span>
                                        Ainda não há emolumento medido nessas UFs. O orçamento do imóvel informa o preço e a disponibilidade, sem cobrar.
                                    </p>
                                @elseif ($semPreco !== [])
                                    <p class="text-sm leading-relaxed rounded border p-3 mt-3 max-w-3xl"
                                       style="background-color: var(--api-atencao-bg, var(--ui-tint-amber-bg)); border-color: var(--api-atencao-borda, var(--ui-tint-amber-border)); color: var(--api-atencao-texto, var(--ui-tint-amber-text))">
                                        <span class="font-semibold">Fora da venda: {{ implode(', ', $semPreco) }}.</span>
                                        A origem devolve emolumento R$ 0,00 — preço desconhecido, não gratuito. O
                                        orçamento responde <code class="font-mono bg-white/70 px-1 rounded">disponivel: false</code>
                                        nessas UFs; não dispare o POST.
                                    </p>
                                @endif
                            </div>
                        </section>
                    @endif

                    {{-- ============ LIMITES ============ --}}
                    @if ($spec->integravel())
                        <section id="orcamento" class="border border-gray-300 rounded bg-white scroll-mt-[72px] overflow-hidden">
                            <div class="bg-gray-50 border-b border-gray-200 px-4 sm:px-5 py-3">
                                <h2 class="{{ $tituloSecao }}">Como interpretar o orçamento</h2>
                                <p class="{{ $legendaSecao }}">Motivo do preço, piso mínimo e situação da cota.</p>
                            </div>
                            <div class="p-4 sm:p-5">
                                @include('api_docs.partials.orcamento')
                            </div>
                        </section>
                    @endif

                    <section id="limites" class="border border-gray-300 rounded bg-white scroll-mt-[72px] overflow-hidden">
                        <div class="bg-gray-50 border-b border-gray-200 px-4 sm:px-5 py-3">
                            <h2 class="{{ $tituloSecao }}">Limites e desempenho</h2>
                            <p class="{{ $legendaSecao }} max-w-3xl">
                                Números medidos em produção. "Não medido" é falta de amostra — nenhum valor aqui é
                                estimativa.
                            </p>
                        </div>

                        <div class="grid grid-cols-2 sm:grid-cols-4 divide-x divide-y sm:divide-y-0 divide-gray-200 border-b border-gray-200">
                            <div class="p-3 sm:p-4">
                                <p class="text-base font-semibold text-gray-900">Tempo típico</p>
                                <p class="text-lg font-bold text-gray-900 mt-0.5">{{ $limites['latencia_p50_s'] ? $limites['latencia_p50_s'].'s' : 'não medido' }}</p>
                            </div>
                            <div class="p-3 sm:p-4">
                                <p class="text-base font-semibold text-gray-900">p95</p>
                                <p class="text-lg font-bold text-gray-500 mt-0.5">{{ $limites['latencia_p95_s'] ? $limites['latencia_p95_s'].'s' : 'não medido' }}</p>
                            </div>
                            <div class="p-3 sm:p-4">
                                <p class="text-base font-semibold text-gray-900">Teto por hora</p>
                                <p class="text-lg font-bold text-gray-900 mt-0.5">{{ $limites['teto_hora'] ?? '—' }}</p>
                            </div>
                            <div class="p-3 sm:p-4">
                                <p class="text-base font-semibold text-gray-900">Timeout máximo</p>
                                <p class="text-lg font-bold text-gray-900 mt-0.5">{{ $limites['timeout_maximo_s'] ? $limites['timeout_maximo_s'].'s' : '—' }}</p>
                            </div>
                        </div>

                        <div class="p-4 sm:p-5 grid gap-3 lg:grid-cols-2">
                            <p class="text-sm text-gray-700 leading-relaxed">
                                <span class="font-semibold">De onde vem o tempo:</span> cerca de 85% dos
                                ~{{ $limites['latencia_p50_s'] }}s típicos é a origem varrendo os cartórios. Dimensione
                                o seu timeout por esse número e não conte com redução.
                            </p>
                            <p class="text-sm text-gray-700 leading-relaxed">
                                @if($tjgo)
                                <span class="font-semibold">Sobre o volume:</span> cada chamada consulta uma página. A vazão do TJGO ainda não foi medida; respeite a paginação e use idempotência para evitar cobranças repetidas.
                                @else
                                <span class="font-semibold">Sobre o teto:</span> a origem exige sessão única por conta,
                                então os pedidos são serializados. É limite técnico, não cota comercial: acima dele a
                                fila cresce e paralelizar do seu lado não acelera. Para volume maior, combine antes.
                                @endif
                            </p>
                        </div>
                    </section>

                    {{-- ============ VERSIONAMENTO ============ --}}
                    <section id="versionamento" class="border border-gray-300 rounded bg-white scroll-mt-[72px] overflow-hidden">
                        <div class="bg-gray-50 border-b border-gray-200 px-4 sm:px-5 py-3">
                            <h2 class="{{ $tituloSecao }}">Versionamento</h2>
                        </div>
                        <div class="p-4 sm:p-5">
                            <p class="text-sm text-gray-700 leading-relaxed max-w-3xl">
                                O contrato de resposta é <code class="font-mono bg-gray-100 px-1 rounded">{{ $spec->versao() }}</code>,
                                e a versão viaja em <code class="font-mono bg-gray-100 px-1 rounded">header.api_version</code>
                                em toda resposta.
                            </p>
                            <ul class="text-sm text-gray-700 leading-relaxed mt-2 space-y-1 list-disc pl-5 max-w-3xl">
                                <li><span class="font-semibold">Campo novo opcional</span> pode entrar a qualquer momento e não muda a versão. Seu parser precisa ignorar campo que não conhece.</li>
                                <li><span class="font-semibold">Remover campo, renomear campo ou mudar tipo</span> é versão nova, publicada em paralelo, com prazo de desligamento anunciado da anterior.</li>
                                <li>Nunca alteramos o significado de um campo existente mantendo o nome. Se o significado muda, o nome muda junto.</li>
                            </ul>
                        </div>
                    </section>

                    <div class="border border-gray-300 rounded bg-white p-4 sm:p-5 sm:flex sm:items-center sm:justify-between sm:gap-6">
                        <div class="min-w-0">
                            <p class="text-sm font-semibold text-gray-900">Vai integrar?</p>
                            <p class="text-sm text-gray-600 leading-relaxed mt-1 max-w-2xl">
                                Diga o volume que você espera e em quais UFs. A ordem de liberação segue a demanda.
                            </p>
                        </div>
                        <a href="{{ $suporteUrl }}" data-link
                           class="inline-block shrink-0 text-sm font-semibold rounded px-4 py-2.5 mt-3 sm:mt-0 hover:opacity-90 transition-opacity"
                           style="background-color: var(--api-acao, var(--ui-action)); color: var(--api-acao-ink, #ffffff)">Falar com a gente &rarr;</a>
                    </div>
                </div>

            </div>
        </div>
    </div>
</div>

<script>
    /**
     * Quatro comportamentos pequenos desta página, num script só. Roda no full-load e de novo a cada
     * navegação SPA (o `spa.js` reexecuta os `<script>` inline do `#app`), então tudo aqui é
     * idempotente: consulta o DOM atual e não guarda estado entre execuções.
     */
    (function () {
        const raiz = document.getElementById('resposta');

        // ── 1. Copiar (endpoint, curl, JSON, caminho de campo) ────────────────────────────────
        document.querySelectorAll('[data-copiar]').forEach(function (botao) {
            if (botao.dataset.copiarLigado === '1') return;
            botao.dataset.copiarLigado = '1';

            botao.addEventListener('click', function () {
                const texto = botao.getAttribute('data-copiar') || '';
                const rotulo = botao.textContent;

                const feito = function () {
                    botao.textContent = 'copiado';
                    setTimeout(function () { botao.textContent = rotulo; }, 1400);
                };

                if (navigator.clipboard && window.isSecureContext) {
                    navigator.clipboard.writeText(texto).then(feito).catch(function () {});
                    return;
                }

                // Fallback para contexto sem Clipboard API (http local).
                const campo = document.createElement('textarea');
                campo.value = texto;
                campo.setAttribute('readonly', '');
                campo.style.position = 'fixed';
                campo.style.opacity = '0';
                document.body.appendChild(campo);
                campo.select();
                try { document.execCommand('copy'); feito(); } catch (e) { /* sem clipboard */ }
                document.body.removeChild(campo);
            });
        });

        // ── 2. Painel de código: abas ─────────────────────────────────────────────────────────
        // Existem DOIS painéis no DOM (o grudado e o do fluxo estreito), e cada um guarda a própria
        // aba: são exclusivos por breakpoint, então sincronizá-los seria estado inventado.
        document.querySelectorAll('[data-painel-codigo]').forEach(function (painel) {
            const abas = Array.prototype.slice.call(painel.querySelectorAll('[data-aba-codigo]'));
            const copiar = painel.querySelector('[data-copiar-ativo]');
            if (abas.length === 0) return;

            const trocar = function (nome) {
                abas.forEach(function (aba) {
                    const ativo = aba.getAttribute('data-aba-codigo') === nome;
                    aba.classList.toggle('text-slate-400', !ativo);
                    aba.classList.toggle('hover:text-slate-200', !ativo);
                    /* Cor por `style`: a de ação do DS é `#1e4679` e não existe como utilitário.
                       O token deixa o host da doc pública repintar sem tocar na área logada — e o
                       par fundo+texto anda JUNTO: com o `text-white` de antes, a aba ativa ficava
                       branco sobre teal claro no tema escuro. */
                    aba.style.backgroundColor = ativo ? 'var(--api-acao, var(--ui-action))' : 'transparent';
                    aba.style.color = ativo ? 'var(--api-acao-ink, #ffffff)' : '';
                    aba.setAttribute('aria-pressed', ativo ? 'true' : 'false');
                });

                painel.querySelectorAll('[data-pane-codigo]').forEach(function (pane) {
                    pane.style.display = pane.getAttribute('data-pane-codigo') === nome ? '' : 'none';
                });

                // O botão de copiar é UM só e copia o que está à vista. O handler acima lê o
                // atributo no clique, então basta reescrevê-lo aqui.
                const visivel = painel.querySelector('[data-pane-codigo="' + nome + '"] code');
                if (copiar && visivel) copiar.setAttribute('data-copiar', visivel.textContent);
            };

            if (painel.dataset.abasLigadas !== '1') {
                painel.dataset.abasLigadas = '1';
                abas.forEach(function (aba) {
                    aba.addEventListener('click', function () { trocar(aba.getAttribute('data-aba-codigo')); });
                });
            }

            trocar(abas[0].getAttribute('data-aba-codigo'));
        });

        // ── 3. Filtro dos campos da resposta ──────────────────────────────────────────────────
        // Esconde por `style.display` e não pelo atributo `hidden`: o `[hidden]` do preflight do
        // Tailwind vem dentro de `:where()` (especificidade 0) e qualquer utilitário o vence.
        if (raiz) {
            const filtro = raiz.querySelector('[data-campos-filtro]');
            const contagem = raiz.querySelector('[data-campos-contagem]');
            const vazio = raiz.querySelector('[data-campos-vazio]');
            const grupos = Array.prototype.slice.call(raiz.querySelectorAll('[data-campos-grupo]'));

            const aplicar = function () {
                const termo = (filtro.value || '').trim().toLowerCase();
                let visiveis = 0;

                grupos.forEach(function (grupo) {
                    let noGrupo = 0;

                    grupo.querySelectorAll('[data-campos-linha]').forEach(function (linha) {
                        const casa = termo === '' || (linha.getAttribute('data-busca') || '').indexOf(termo) !== -1;
                        linha.style.display = casa ? '' : 'none';
                        if (casa) noGrupo++;
                    });

                    grupo.style.display = noGrupo === 0 ? 'none' : '';
                    visiveis += noGrupo;
                });

                if (contagem) contagem.textContent = String(visiveis);
                if (vazio) vazio.style.display = visiveis === 0 ? '' : 'none';
            };

            if (filtro && filtro.dataset.filtroLigado !== '1') {
                filtro.dataset.filtroLigado = '1';
                filtro.addEventListener('input', aplicar);
                // A busca do navegador (Ctrl+F) não acha o que o filtro escondeu; limpar com Esc é
                // o caminho de volta esperado num campo `type="search"`.
                filtro.addEventListener('keydown', function (e) {
                    if (e.key === 'Escape') { filtro.value = ''; aplicar(); }
                });
            }
            if (vazio) vazio.style.display = 'none';
        }

        // ── 4. Índice lateral: marca a seção em leitura ───────────────────────────────────────
        const indice = document.querySelector('[data-indice-doc]');
        if (indice && 'IntersectionObserver' in window) {
            const itens = {};
            indice.querySelectorAll('[data-indice-item]').forEach(function (a) {
                itens[a.getAttribute('data-indice-item')] = a;
            });

            const marcar = function (id) {
                Object.keys(itens).forEach(function (chave) {
                    const ativo = chave === id;
                    const a = itens[chave];
                    a.classList.toggle('text-gray-900', ativo);
                    a.classList.toggle('font-semibold', ativo);
                    a.classList.toggle('bg-gray-100', ativo);
                    // Só a cor, por `style`: a borda esquerda é cinza na classe, e uma cor inline
                    // vence o utilitário nos dois breakpoints sem precisar de par de classes
                    // diferente para o chip do celular e o item da coluna.
                    a.style.borderLeftColor = ativo ? 'var(--api-acao, #1e4679)' : '';
                });
            };

            const visiveis = new Set();
            const observador = new IntersectionObserver(function (entradas) {
                entradas.forEach(function (entrada) {
                    if (entrada.isIntersecting) visiveis.add(entrada.target.id);
                    else visiveis.delete(entrada.target.id);
                });

                // A primeira seção AINDA visível na ordem do documento é a que se está lendo —
                // pegar a última que entrou faria o índice pular ao rolar para cima.
                const ordem = Object.keys(itens);
                for (let i = 0; i <ordem.length; i++) {
                    if (visiveis.has(ordem[i])) { marcar(ordem[i]); return; }
                }
            }, { rootMargin: '-72px 0px -55% 0px', threshold: 0 });

            Object.keys(itens).forEach(function (id) {
                const secao = document.getElementById(id);
                if (secao) observador.observe(secao);
            });
        }
    })();
</script>
