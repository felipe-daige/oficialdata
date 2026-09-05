@php
    /**
     * Acervo patrimonial da conta.
     *
     * Buscar, expandir a rede e contratar fontes acontece em Investigação. Esta tela é somente a
     * projeção transversal do que já foi localizado, agrupada por alvo.
     *
     * 🔴 O ALVO É ACORDEÃO, o bem continua sendo LINHA (2026-08-26). São duas decisões distintas e
     * as duas seguem valendo:
     *
     *  - **Dentro do alvo, tabela — nunca vitrine de cards.** A busca urbana devolve uma matrícula
     *    por linha do mesmo cartório: em card, 19 achados viram 19 caixas repetindo o nome do RI e
     *    a mesma frase de ressalva — o usuário rola muito e não compara nada. Em tabela, cartório e
     *    ressalva viram coluna e a comparação (que matrícula, onde, com que força de prova)
     *    acontece na vertical.
     *  - **Entre alvos, acordeão.** O cabeçalho do alvo e os bens dele eram os dois brancos, na
     *    mesma margem e com a mesma altura de texto: com 4 alvos abertos ao mesmo tempo não havia
     *    como saber se a linha seguinte era mais um bem daquele alvo ou já o próximo. Agora o
     *    cabeçalho é uma FAIXA (cinza, nome em corpo maior, iniciais à esquerda, seta) e o corpo é
     *    um bloco recuado com trilho vertical e a tabela branca dentro — o mesmo desenho do acervo
     *    de processos por cliente (`processos/_grupos-clientes`), que resolveu exatamente isto.
     *
     * Nada é escondido do HTML: linha além da prévia e grupo fechado continuam renderizados (só
     * ocultos por style), então filtro, Ctrl+F do browser e os testes de conteúdo enxergam tudo.
     *
     * Pelo mesmo motivo de sempre não há KPI no topo: "21 bens / 3 alvos" é o próprio corpo da
     * tabela contado, e ladrilho de número não decide nada aqui.
     */
    use App\Support\Bem;

    $alvos = $alvos ?? [];
    $totalBens = $totalBens ?? 0;
    $documentosRegistrais = $documentosRegistrais ?? [];

    usort($alvos, fn ($a, $b) => ($b['ultima_busca']?->timestamp ?? 0) <=> ($a['ultima_busca']?->timestamp ?? 0));

    // Quantas linhas cada alvo mostra ao abrir. A busca urbana devolve dezenas de matrículas do
    // mesmo cartório: sem teto, um único alvo aberto empurra os outros para fora da tela e o acervo
    // volta a ser rolagem em vez de comparação.
    $previa = 5;

    // Acordeão de UM galho não é acordeão: com um alvo só, fechar por padrão entregaria uma tela
    // sem nenhum achado à vista e um clique obrigatório para ver o que já foi pago.
    $abrirPorPadrao = count($alvos) === 1;

    $chaveMatricula = fn ($valor) => mb_strtoupper(preg_replace('/[^\pL\pN]/u', '', (string) $valor) ?? '');
    $documentosDoBem = function ($alvo, $bem) use ($documentosRegistrais, $chaveMatricula) {
        $alvoChave = $alvo['alvo_tipo'].':'.$alvo['documento'];
        $matricula = $bem->registro()['matricula'] ?? null;

        return $documentosRegistrais[$alvoChave]['matriculas'][$chaveMatricula($matricula)] ?? [];
    };

    // Tipos presentes de fato — filtro que oferece classe sem nenhum achado é filtro que devolve
    // tela vazia por escolha legítima do usuário.
    $tiposPresentes = [];
    foreach ($alvos as $alvo) {
        foreach ($alvo['bens'] as $bem) {
            $tiposPresentes[$bem->tipo] = Bem::rotuloTipo($bem->tipo);
        }
    }
    asort($tiposPresentes);
@endphp

{{-- Grade da faixa do alvo. Vive num bloco `style` local (e não em utilities) porque
     `grid-template-columns` com trilhos declarados não existe como classe no CSS compilado, e
     classe nova exige `npm run build` — [[project-tailwind-classe-nova-exige-build]]. As larguras
     são o contrato: enquanto forem fixas, trocar "Buscar imóveis" por "Relatório da busca" não
     move nada em volta. --}}
<style>
    /* ── Faixa do alvo ───────────────────────────────────────────────────────────────────────
       Três larguras, e a escolha entre elas é a largura da LINHA, não gosto:

       - **>= 1280px** — os cinco trilhos cabem folgados.
       - **1150–1279px** — mesmos trilhos, apertados. Com os valores largos a coluna elástica
         caía para ~190px e "MARCOS CARDOSO TALARICO" virava "MARCOS CA…" enquanto os selos
         seguiam com folga: espremer o NOME para preservar um chip de 10px é a troca errada.
       - **< 1150px** — os trilhos não cabem de jeito nenhum e a mesma marcação vira `flex-wrap`.

       ⚠️ O corte é por VIEWPORT e a linha também depende da sidebar (256px expandida, 64px no
       rail), então os limites acima são calculados para o caso PIOR (sidebar expandida). No rail
       sobra folga — nunca falta.

       ⚠️ Na conta da coluna elástica NÃO esquecer os ~74px que a seta, o bloco de iniciais e os
       dois vãos comem antes da primeira letra: foi o erro que fez a primeira versão cortar em
       1024px e entregar "MARCOS C…" com os selos folgados ao lado. */
    /* Fundo e hover moram AQUI, não num `style` inline no elemento: a faixa inteira é o alvo de
       clique, então quem tem de acender no hover é ela — e inline venceria a regra de hover.
       Hex literal, não utility de cor: Tailwind v4 compila cor para `oklch()`. */
    .bens-alvo-faixa {
        background-color: var(--ui-canvas);
        cursor: pointer;
        display: grid;
        /* identidade (elástica) · selo a confirmar · contagem · evidência da busca · dossiê */
        grid-template-columns: minmax(0, 1fr) 8.5rem 5.5rem 9.5rem 7.5rem;
        align-items: center;
        column-gap: 0.75rem;
        padding-right: 1rem;
    }

    /* `#e8eaed` e não `gray-200` (#e5e7eb): o bloco de iniciais é #e5e7eb, e com o mesmo tom no
       hover a âncora de varredura sumia justo quando o ponteiro estava em cima dela. */
    .bens-alvo-faixa:hover { background-color: var(--ui-surface-muted); }
    /* Dentro da faixa, quem tem destino próprio mantém o cursor de link/ação. */
    .bens-alvo-faixa a { cursor: pointer; }

    /* Coluna declarada em CADA célula: o selo "possíveis imóveis" só existe em alguns alvos, e sem
       isto o auto-placement puxaria a contagem para a coluna vaga — a linha sem selo ficava com
       tudo deslocado uma casa à esquerda. */
    .bens-alvo-id { grid-column: 1; align-self: stretch; }
    .bens-alvo-selo { grid-column: 2; justify-self: end; }
    .bens-alvo-contagem { grid-column: 3; justify-self: end; }
    .bens-alvo-acao { grid-column: 4; }
    .bens-alvo-dossie { grid-column: 5; }

    /* Controle ocupa a coluna inteira: é o que faz as duas bordas de cada botão baterem entre as
       linhas, independentemente de quantos caracteres tem o rótulo. */
    .bens-alvo-acao > *,
    .bens-alvo-dossie > * { width: 100%; }

    @media (max-width: 1279px) {
        .bens-alvo-faixa {
            grid-template-columns: minmax(0, 1fr) 7.5rem 5rem 8.5rem 7rem;
            column-gap: 0.5rem;
        }
    }

    /* Abaixo de 1150px os cinco trilhos não cabem sem comer o nome. Vira `flex-wrap` com a MESMA
       marcação: identidade na linha inteira (sangrando até as bordas, por isso as margens
       negativas), selos e ações descendo juntos — e não cinco linhas empilhadas. O dossiê fica
       ancorado na direita para a coluna de ação principal continuar previsível. */
    @media (max-width: 1149px) {
        .bens-alvo-faixa {
            display: flex;
            flex-wrap: wrap;
            align-items: center;
            gap: 0.5rem;
            padding: 0 1rem 0.75rem;
        }
        .bens-alvo-id { flex: 1 1 100%; margin-left: -1rem; margin-right: -1rem; }
        .bens-alvo-acao > *,
        .bens-alvo-dossie > * { width: auto; }
        .bens-alvo-dossie { margin-left: auto; }
    }
</style>

<div class="min-h-screen bg-gray-100">
<div class="w-full px-4 sm:px-6 lg:px-8 py-4 sm:py-6">

    <div class="flex flex-wrap items-start justify-between gap-4 mb-4">
        <div class="max-w-2xl">
            <p class="text-[10px] font-semibold text-gray-400 uppercase tracking-widest mb-1">Acervo</p>
            <h1 class="text-lg sm:text-xl font-bold text-gray-900 uppercase tracking-wide">Patrimônio localizado</h1>
            <p class="text-xs text-gray-500 mt-1">
                Bens e participações encontrados nas suas investigações, reunidos por pessoa ou empresa.
                Para pesquisar, ampliar vínculos ou consultar uma nova fonte, use o canvas.
            </p>
        </div>

        <a href="/app/investigacao" data-link
           class="inline-flex min-h-[38px] items-center justify-center gap-2 rounded px-4 py-2 text-xs font-semibold text-white"
           style="background-color: var(--ui-action)">
            <svg class="h-4 w-4" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                <circle cx="6" cy="6" r="2.5" stroke-width="1.8"></circle>
                <circle cx="18" cy="7" r="2.5" stroke-width="1.8"></circle>
                <circle cx="12" cy="18" r="2.5" stroke-width="1.8"></circle>
                <path stroke-linecap="round" stroke-width="1.8" d="M8 7.2 15.6 6.6M7.2 8.2l3.6 7.6M16.8 9.1l-3.4 6.7"></path>
            </svg>
            Nova investigação
        </a>
    </div>

    <section class="overflow-hidden rounded border border-gray-300 bg-white" aria-labelledby="bens-acervo-titulo">
        <div class="flex flex-wrap items-center justify-between gap-3 border-b border-gray-200 bg-gray-50 px-4 py-2.5">
            <div class="flex items-center gap-2">
                <h2 id="bens-acervo-titulo" class="text-[10px] font-semibold text-gray-500 uppercase tracking-widest">
                    Bens e participações
                </h2>
                @if(count($alvos) > 0)
                    <span class="rounded bg-gray-200 px-2 py-0.5 text-[10px] font-semibold text-gray-500 tabular-nums">
                        {{ number_format($totalBens, 0, ',', '.') }} em {{ count($alvos) }} {{ count($alvos) === 1 ? 'alvo' : 'alvos' }}
                    </span>
                @endif
            </div>

            @if(count($alvos) > 0)
                <div class="flex flex-wrap items-center gap-2">
                    @if(count($tiposPresentes) > 1)
                        <label class="block">
                            <span class="sr-only">Filtrar por tipo de bem</span>
                            <select id="bensTipo" class="auth-control rounded border border-gray-300 py-1.5 pl-2 pr-7 text-[12px]"
                                    onchange="bensFiltrar()">
                                <option value="">Todos os tipos</option>
                                @foreach($tiposPresentes as $tipo => $rotulo)
                                    <option value="{{ $tipo }}">{{ $rotulo }}</option>
                                @endforeach
                            </select>
                        </label>
                    @endif

                    {{-- `sm:w-72`, não `sm:w-64`: o mesmo bloco canônico que fixa o padding fixa também
                         `font-size: 0.875rem` no `.auth-control` — o campo NÃO renderiza no
                         `text-[12px]` que a marcação pede, e em 16rem o placeholder saía cortado
                         em "…matríc". Alargar mantém o campo no tamanho canônico (o mesmo do
                         select ao lado) em vez de encolher a letra só aqui. --}}
                    <label class="relative block w-full sm:w-72">
                        <span class="sr-only">Filtrar por nome, documento ou matrícula</span>
                        <svg class="pointer-events-none absolute left-2.5 top-1/2 h-4 w-4 -translate-y-1/2 text-gray-400"
                             fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                            <circle cx="11" cy="11" r="7" stroke-width="1.8"></circle>
                            <path stroke-linecap="round" stroke-width="1.8" d="m16.5 16.5 4 4"></path>
                        </svg>
                        {{-- 🔴 `padding-left` INLINE, e não `pl-8`: `.auth-ui .auth-control` declara
                             `padding-left: 1rem` com dois seletores de classe e vence a utility de
                             um só — o texto começava em 16px, debaixo da lupa (10px + 16px de
                             largura), e placeholder e ícone saíam sobrepostos. Inline é o único
                             nível que ganha do bloco canônico sem reescrevê-lo para todas as telas. --}}
                        <input type="search" id="bensFiltro" placeholder="Nome, documento ou matrícula"
                               class="auth-control w-full rounded border border-gray-300 py-1.5 pr-3 text-[12px]"
                               style="padding-left: 2.25rem"
                               oninput="bensFiltrar()">
                    </label>
                </div>
            @endif
        </div>

        @if(count($alvos) === 0)
            <div class="px-4 py-12 text-center">
                <div class="mx-auto flex h-10 w-10 items-center justify-center rounded-full"
                     style="background-color: var(--ui-tint-action-bg); color: var(--ui-action)">
                    <svg class="h-5 w-5" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M3 21h18M5 21V9l7-5 7 5v12M9 21v-6h6v6"></path>
                    </svg>
                </div>
                <p class="mt-3 text-sm font-semibold text-gray-800">Nenhum patrimônio localizado ainda</p>
                <p class="mx-auto mt-1 max-w-md text-xs text-gray-500">
                    Abra uma investigação e consulte as fontes aplicáveis ao alvo. Os achados entram neste acervo automaticamente.
                </p>
                <a href="/app/investigacao" data-link class="mt-4 inline-flex text-xs font-semibold hover:underline" style="color: var(--ui-action)">
                    Abrir primeira investigação →
                </a>
            </div>
        @else
            <div id="bensAcervo">
                @foreach($alvos as $alvo)
                    @php
                        $documento = $alvo['documento'];
                        $documentoFormatado = strlen($documento) === 11
                            ? \App\Support\Cpf::formatar($documento)
                            : \App\Support\Cnpj::formatar($documento);
                        $buscaAlvo = mb_strtolower($alvo['nome'].' '.$documento.' '.$documentoFormatado);
                        // 🔴 Ordem = o que a tela AFIRMA, nunca a ordem do banco. Com prévia de
                        // 5 linhas, quem cai em 15º está atrás de um clique — e o que já está
                        // resolvido tem de estar em cima, com o "a confirmar" embaixo.
                        //
                        // 1. VÍNCULO CONHECIDO primeiro. Este é o eixo que o usuário lê na
                        //    coluna: "Sócio" é um vínculo que a fonte afirmou; "A confirmar" é
                        //    a matrícula que a Pesquisa Prévia ligou ao documento sem dizer a
                        //    que título. Ordenar só por `confianca` não separa os dois — os
                        //    dois são INDICIO —, e as 18 matrículas a confirmar da Lúcia
                        //    empurravam a ÚNICA sociedade dela para o fim da lista, visível só
                        //    depois de expandir.
                        // 2. Confiança (CONFIRMADO > cadastro oficial > indício > autodeclarado)
                        //    decide entre dois vínculos conhecidos.
                        // 3. Documento registral EM MÃOS desempata dentro do mesmo nível: o PDF
                        //    já foi pago e abre agora.
                        // 4. Tipo e número da matrícula só para a lista não dançar entre loads.
                        //
                        // Chave composta numa closure só: `sortBy([...])` com lista de closures
                        // não encadeia critério, e a lista saía na ordem do banco.
                        $aConfirmar = fn ($bem) => ($bem->fonte === 'pesquisa_previa_bens' && $bem->confianca === Bem::CONFIANCA_INDICIO)
                            || $bem->vinculo === Bem::VINCULO_INDETERMINADO;

                        $bensDoAlvo = collect($alvo['bens'])
                            ->sortBy(fn ($bem) => sprintf(
                                '%d|%d|%d|%s|%012d',
                                $aConfirmar($bem) ? 1 : 0,
                                9 - Bem::forca($bem->confianca),
                                $documentosDoBem($alvo, $bem) === [] ? 1 : 0,
                                Bem::rotuloTipo($bem->tipo),
                                (int) preg_replace('/\D/', '', (string) ($bem->registro()['matricula'] ?? '0')),
                            ))
                            ->values();
                        $alvoChave = $alvo['alvo_tipo'].':'.$documento;
                        $relatorios = $documentosRegistrais[$alvoChave]['relatorios'] ?? [];

                        /**
                         * 🔴 O SLOT DO RELATÓRIO NUNCA FICA VAZIO (2026-08-26).
                         *
                         * "Relatório da busca" só existe para quem já rodou a Pesquisa Nacional de
                         * Bens; nos outros alvos a coluna sumia e a linha ficava com um buraco que
                         * não explicava nada — quem nunca procurou imóvel em cartório não tinha, desta
                         * tela, caminho nenhum até a única porta que acha imóvel por CPF/CNPJ.
                         * Agora o slot tem sempre um controle: o relatório quando existe, o aviso
                         * de emissão enquanto a origem prepara o PDF, e o atalho de busca quando
                         * não há nenhum dos dois.
                         *
                         * ⚠️ O atalho NÃO promete que ninguém procurou. A prévia roda por ESTADO —
                         * quem pesquisou em MS continua sem resposta sobre SP —, então "Buscar
                         * imóveis" é sempre uma ação legítima, e é por isso que o rótulo fala da
                         * ação e não da ausência.
                         */
                        $relatoriosProntos = collect($relatorios)->where('disponivel', true)->values();
                        $relatorioEmEmissao = $relatoriosProntos->isEmpty()
                            && collect($relatorios)->contains(fn ($r) => (bool) ($r['em_emissao'] ?? false));
                        /**
                         * O atalho aponta para o painel "Ampliar a busca" DO DOSSIÊ, não direto
                         * para `/app/consultas`. Duas razões, as duas medidas:
                         *
                         *  - **A prévia é por ESTADO e a UF não pode vir escolhida.** Link direto
                         *    com `documento` + `fonte` abre o checkout já na etapa 3 (o escopo
                         *    territorial não trava etapa — só `requisitosAlvo` trava), e o
                         *    "Executar consulta" ali é recusado sem cobrar com "informe a UF do
                         *    alvo". Botão que não executa é pior que botão ausente. Mandar a UF
                         *    resolveria — e é exatamente o que não se pode fazer: emolumento pago
                         *    no ONR não estorna, e o imóvel pode estar fora do estado onde a
                         *    pessoa mora.
                         *  - **Só o dossiê sabe o que já foi pago.** O botão único de kit foi
                         *    removido em 2026-08-25 por revender as fontes já compradas; um atalho
                         *    de índice para `?kit=busca-de-bens` reintroduziria o mesmo defeito.
                         *
                         * O painel de destino é a fonte única do preço por UF e do que sobrou por
                         * comprar; de lá o botão dele monta o `/app/consultas?...&uf=XX`.
                         */
                        $hrefBuscarImoveis = '/app/bens/'.$alvo['alvo_tipo'].'/'.$alvo['alvo_id'].'#bensAmpliar';
                        // Quantos achados do alvo ainda dependem do documento registral. Fica no
                        // cabeçalho do grupo porque é o número que decide o próximo gasto — não
                        // é KPI de topo, é qualificação da linha que vem logo abaixo.
                        $possiveis = collect($alvo['bens'])
                            ->filter(fn ($bem) => $bem->fonte === 'pesquisa_previa_bens' && $bem->confianca === Bem::CONFIANCA_INDICIO)
                            ->count();
                        $excedente = max(0, $bensDoAlvo->count() - $previa);
                        $grupoId = 'alvo-'.$alvo['alvo_tipo'].'-'.$alvo['alvo_id'];
                        // Iniciais: âncora de varredura, a mesma peça do acervo de processos por
                        // cliente. Nome de uma palavra só rende duas letras — a regra vive em
                        // `App\Support\Iniciais` para as duas telas não divergirem.
                        $iniciais = \App\Support\Iniciais::de($alvo['nome']);
                    @endphp

                    {{-- Borda de separação entre ALVOS mais forte que a de dentro do alvo: é a
                         fronteira que se perdia quando cabeçalho e linhas eram os dois brancos.
                         Cor inline porque `divide-gray-300` não existe no CSS compilado. --}}
                    <div class="bens-grupo" data-busca="{{ $buscaAlvo }}" data-previa="{{ $previa }}"
                         data-previa-aberta="0" data-aberto="{{ $abrirPorPadrao ? '1' : '0' }}"
                         @class(['border-t' => ! $loop->first]) @style(['border-color:#d1d5db' => ! $loop->first])>

                        {{-- ── Faixa do alvo ────────────────────────────────────────────────
                             Cinza (#f3f4f6), o MESMO do corpo: juntos formam um bloco só, e o que
                             é branco lá dentro é achado. As ações ficam FORA do botão — `<a>`
                             dentro de `<button>` é HTML inválido, e clicar em "Abrir dossiê" não
                             pode, de quebra, abrir o acordeão. --}}
                        {{-- ── Faixa do alvo: GRADE de colunas fixas ────────────────────────
                             Era um `flex` com `margin-left:auto` empurrando tudo para a direita, e
                             por isso NADA se alinhava entre as linhas: o selo "18 possíveis imóveis"
                             empurrava a contagem, "Relatório da busca" (18 caracteres) e "Buscar
                             imóveis" (14) começavam em x diferentes, e cada linha nascia com um
                             recorte próprio conforme o tamanho do texto que caiu nela.

                             Agora cada papel tem COLUNA PRÓPRIA e largura declarada, e cada célula
                             fixa a sua com `grid-column` — assim a coluna do selo que falta não
                             desloca as de baixo (sem isso o auto-placement puxaria a contagem para a
                             coluna vaga). O que varia é só o conteúdo dentro do seu trilho.

                             Abaixo de 900px a mesma marcação vira `flex-wrap`: a identidade ocupa a
                             linha inteira e selos + ações descem juntos, sem virar cinco linhas. --}}
                        {{-- A FAIXA INTEIRA abre e fecha, não só o bloco do nome: alvo de clique
                             pequeno numa lista é atrito, e aqui a metade direita da faixa era área
                             morta. Quem tem destino próprio (relatório, dossiê) continua com o seu
                             clique — o handler devolve o evento para eles. O `<button>` segue
                             existindo por baixo: ele é o controle de teclado e o dono do
                             `aria-expanded`; a faixa é só a área de mouse. --}}
                        <div class="bens-alvo-faixa" onclick="bensCliqueNaFaixa(event, this)">
                            <button type="button"
                                    class="bens-alvo-id min-w-0 cursor-pointer px-4 py-3 text-left"
                                    aria-expanded="{{ $abrirPorPadrao ? 'true' : 'false' }}" aria-controls="{{ $grupoId }}"
                                    onclick="bensAlternarAlvo(this)">
                                <div class="flex min-w-0 items-center gap-2.5">
                                    {{-- Seta de 14px num alvo de 20px: é o único sinal de que a
                                         faixa ABRE. Rotaciona 90° na abertura, pelo JS. --}}
                                    <span class="shrink-0 inline-flex items-center justify-center text-gray-500"
                                          style="width:20px;height:20px;transition:transform .15s ease{{ $abrirPorPadrao ? ';transform:rotate(90deg)' : '' }}"
                                          data-alvo-seta>
                                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"
                                             stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"
                                             style="width:14px;height:14px">
                                            <path d="m9 18 6-6-6-6"/>
                                        </svg>
                                    </span>

                                    <span class="shrink-0 inline-flex items-center justify-center rounded font-bold"
                                          style="width:34px;height:34px;background-color:var(--ui-surface-strong);color:var(--ui-text-soft);font-size:12px"
                                          aria-hidden="true">{{ $iniciais }}</span>

                                    <div class="min-w-0">
                                        {{-- Nome em corpo maior que a matrícula: o alvo é o TÍTULO
                                             do grupo, e em text-[13px] ele pesava igual às linhas
                                             de dentro. --}}
                                        {{-- `title` nas duas linhas: a coluna é elástica e nome longo
                                             trunca de propósito (a alternativa era espremer os selos
                                             ou quebrar a altura da faixa) — o texto inteiro fica a
                                             um hover, e continua no DOM para o Ctrl+F. --}}
                                        <p class="truncate text-base font-bold leading-tight text-gray-900"
                                           title="{{ $alvo['nome'] }}">{{ $alvo['nome'] }}</p>
                                        <p class="mt-0.5 truncate text-xs text-gray-500 tabular-nums"
                                           title="{{ $documentoFormatado }}{{ $alvo['ultima_busca'] ? ' · atualizado em '.$alvo['ultima_busca']->format('d/m/Y') : '' }}">
                                            <span class="font-mono">{{ $documentoFormatado }}</span>
                                            @if($alvo['ultima_busca'])
                                                <span class="text-gray-400"> · </span>atualizado em {{ $alvo['ultima_busca']->format('d/m/Y') }}
                                            @endif
                                        </p>
                                    </div>
                                </div>
                            </button>

                            {{-- Coluna do "a confirmar". Só existe quando há o que confirmar — e é
                                 justamente por isso que ela declara `grid-column`. --}}
                            @if($possiveis > 0)
                                <div class="bens-alvo-selo">
                                    <span class="whitespace-nowrap rounded px-2 py-0.5 text-[10px] font-semibold"
                                          style="background-color: var(--ui-tint-amber-bg); border: 1px solid var(--ui-tint-red-border); color: var(--ui-tint-red-text)">
                                        {{ $possiveis }} {{ $possiveis === 1 ? 'possível imóvel' : 'possíveis imóveis' }}
                                    </span>
                                </div>
                            @endif

                            <div class="bens-alvo-contagem">
                                {{-- Fundo inline, e não `bg-gray-100`: a faixa do alvo JÁ é #f3f4f6,
                                     então o cinza-100 do badge desaparecia nela e sobrava um número
                                     solto. (Cor de badge por classe Tailwind também é proibida pelo
                                     design system — v4 compila para oklch.) --}}
                                <span class="whitespace-nowrap rounded px-2 py-0.5 text-[10px] font-semibold text-gray-600"
                                      style="background-color: var(--ui-surface-strong)">
                                    {{ $alvo['total'].' achado'.($alvo['total'] === 1 ? '' : 's') }}
                                </span>
                            </div>

                            {{-- Coluna da EVIDÊNCIA da busca de imóveis: um controle, sempre. Os três
                                 estados ocupam a mesma largura, então a coluna do dossiê ao lado não
                                 anda conforme o rótulo que coube nesta. --}}
                            <div class="bens-alvo-acao">
                                @if($relatoriosProntos->isNotEmpty())
                                    @foreach($relatoriosProntos as $relatorio)
                                        {{-- Sem `data-link`: comprovante é ARQUIVO, e o SPA
                                             injetaria o binário dentro do `#app`
                                             ([[feedback-spa-datalink-download]]). --}}
                                        <a href="{{ $relatorio['preview_url'] }}" target="_blank" rel="noopener"
                                           class="inline-flex items-center justify-center rounded border border-gray-300 bg-white px-2.5 py-1 text-[11px] font-semibold text-gray-700 hover:bg-gray-100">
                                            Relatório da busca
                                        </a>
                                    @endforeach
                                @elseif($relatorioEmEmissao)
                                    {{-- Selo, não botão: a busca já foi paga e não há arquivo para
                                         abrir ainda. Oferecer "Buscar imóveis" aqui revenderia o que
                                         está em produção neste instante. --}}
                                    <span class="inline-flex items-center justify-center rounded px-2.5 py-1 text-[11px] font-semibold"
                                          style="background-color: var(--ui-tint-amber-bg); color: var(--ui-tint-amber-text)"
                                          title="A Pesquisa Nacional de Bens deste alvo já foi paga; a origem ainda está preparando o relatório.">
                                        Relatório em emissão
                                    </span>
                                @else
                                    {{-- Abre o dossiê já no painel de busca (`#bensAmpliar`), onde o
                                         ESTADO se escolhe com o emolumento de cada um à vista. --}}
                                    <a href="{{ $hrefBuscarImoveis }}" data-link data-no-active
                                       class="inline-flex items-center justify-center rounded border bg-white px-2.5 py-1 text-[11px] font-semibold hover:bg-blue-50"
                                       style="border-color: var(--ui-tint-action-border); color: var(--ui-action)"
                                       title="Pesquisa Nacional de Bens — a única porta que acha imóvel com matrícula, urbano ou rural, a partir do CPF/CNPJ. Roda por estado: abre o painel de busca deste alvo para você escolher a UF e ver o emolumento.">
                                        Buscar imóveis
                                    </a>
                                @endif
                            </div>

                            <div class="bens-alvo-dossie">
                                {{-- `data-no-active` obrigatório no link colorido: o `setActiveLink`
                                     do `layout.js` acrescenta `text-gray-600` a todo `[data-link]`
                                     que não seja `btn-*`, e o rótulo branco nasce disputando com
                                     cinza — o mesmo defeito que a topbar já documenta. --}}
                                <a href="/app/bens/{{ $alvo['alvo_tipo'] }}/{{ $alvo['alvo_id'] }}" data-link data-no-active
                                   class="inline-flex items-center justify-center rounded px-2.5 py-1 text-[11px] font-semibold text-white"
                                   style="background-color: var(--ui-action)">
                                    Abrir dossiê →
                                </a>
                            </div>
                        </div>

                        {{-- ── Corpo do alvo ────────────────────────────────────────────────
                             Bloco recuado com trilho vertical, igual ao acervo de processos: é o
                             que responde "esta linha ainda é do mesmo alvo?" sem ler uma palavra.
                             Dentro do bloco a TABELA continua — matrícula, cartório e ressalva
                             precisam comparar na vertical, e card não compara. --}}
                        <div id="{{ $grupoId }}" class="border-t border-gray-300 {{ $abrirPorPadrao ? '' : 'hidden' }}"
                             style="background-color: var(--ui-canvas)" data-alvo-corpo>
                            <div class="relative py-3 pr-3" style="padding-left: 2.75rem">
                                <span aria-hidden="true" class="absolute"
                                      style="left:1.65rem;top:0.75rem;bottom:0.75rem;width:2px;background-color:var(--ui-tint-action-bg);border-radius:2px"></span>

                                <div class="overflow-hidden rounded border border-gray-200 bg-white">
                                    <div class="overflow-x-auto">
                                        <table class="tabela-cards w-full">
                                            <colgroup>
                                                <col style="width: 26%"><col style="width: 34%"><col style="width: 12%"><col style="width: 13%"><col style="width: 15%">
                                            </colgroup>
                                            <thead>
                                                <tr class="border-b border-gray-200">
                                                    <th class="bg-gray-50 px-3 py-2 text-left text-[10px] font-semibold uppercase tracking-wide text-gray-400">Bem</th>
                                                    <th class="bg-gray-50 px-3 py-2 text-left text-[10px] font-semibold uppercase tracking-wide text-gray-400">Onde está registrado</th>
                                                    <th class="bg-gray-50 px-3 py-2 text-left text-[10px] font-semibold uppercase tracking-wide text-gray-400">Vínculo</th>
                                                    <th class="bg-gray-50 px-3 py-2 text-left text-[10px] font-semibold uppercase tracking-wide text-gray-400">Evidência</th>
                                                    <th class="bg-gray-50 px-3 py-2 text-left text-[10px] font-semibold uppercase tracking-wide text-gray-400">Documento</th>
                                                </tr>
                                            </thead>

                                            <tbody class="divide-y divide-gray-100">
                                                @foreach($bensDoAlvo as $bem)
                                                    @php
                                                        $documentosBem = $documentosDoBem($alvo, $bem);
                                                        $possivelImovel = $bem->fonte === 'pesquisa_previa_bens' && $bem->confianca === Bem::CONFIANCA_INDICIO;
                                                        $registro = $bem->registro();
                                                        $identificacao = ($registro['matricula'] ?? null)
                                                            ? 'Matrícula '.$registro['matricula']
                                                            : $bem->titulo();
                                                        $onde = $registro['cartorio'] ?? null;
                                                        if ($onde === null && $bem->descricao && $bem->descricao !== $bem->titulo()) {
                                                            $onde = $bem->descricao;
                                                        }
                                                        // UF sozinha embaixo do cartório é ruído: o nome do RI já diz a praça.
                                                        // Só entra quando há município, ou quando não há cartório nenhum.
                                                        $praca = $bem->municipio || ! $onde
                                                            ? trim(implode(' · ', array_filter([$bem->municipio, $bem->uf])))
                                                            : '';
                                                        $medida = $bem->medidaFormatada();
                                                        $buscaLinha = mb_strtolower($buscaAlvo.' '.$identificacao.' '.$bem->titulo().' '.$bem->descricao.' '.$onde.' '.$praca);
                                                    @endphp
                                                    <tr class="bens-linha transition-colors hover:bg-gray-50/50"
                                                        data-busca="{{ $buscaLinha }}" data-tipo="{{ $bem->tipo }}"
                                                        @if($loop->index >= $previa) style="display: none" @endif>
                                                        <td class="px-3 py-2 align-top">
                                                            <p class="text-[10px] font-semibold uppercase tracking-widest text-gray-400">{{ Bem::rotuloTipo($bem->tipo) }}</p>
                                                            <p class="mt-0.5 break-words text-[13px] font-semibold text-gray-900">{{ $identificacao }}</p>
                                                            @if($medida)
                                                                <p class="mt-0.5 text-[11px] text-gray-500 tabular-nums">{{ $medida }}</p>
                                                            @endif
                                                        </td>

                                                        <td class="px-3 py-2 align-top" data-label="Onde está registrado">
                                                            <p class="text-[12px] leading-snug text-gray-700">{{ $onde ?: '—' }}</p>
                                                            @if($praca !== '')
                                                                <p class="mt-0.5 text-[11px] text-gray-400">{{ $praca }}</p>
                                                            @endif
                                                        </td>

                                                        <td class="px-3 py-2 align-top" data-label="Vínculo">
                                                            <span class="cursor-help whitespace-nowrap text-[12px] leading-snug text-gray-700"
                                                                  title="{{ $possivelImovel ? 'O CPF/CNPJ aparece nesta matrícula; a titularidade atual precisa ser confirmada no documento registral.' : Bem::explicacaoVinculo($bem->vinculo) }}">
                                                                {{ $possivelImovel ? 'A confirmar' : Bem::rotuloVinculo($bem->vinculo) }}
                                                            </span>
                                                        </td>

                                                        <td class="px-3 py-2 align-top" data-label="Evidência">
                                                            @if($possivelImovel)
                                                                <span class="inline-block cursor-help whitespace-nowrap rounded px-2 py-0.5 text-[10px] font-semibold"
                                                                      style="background-color: var(--ui-tint-amber-bg); border: 1px solid var(--ui-tint-red-border); color: var(--ui-tint-red-text)"
                                                                      title="A busca ligou a matrícula ao documento, mas não confirmou a que título. Confirmar exige pesquisa qualificada ou a matrícula.">
                                                                    Possível imóvel
                                                                </span>
                                                            @else
                                                                <span class="inline-block cursor-help whitespace-nowrap rounded px-2 py-0.5 text-[10px] font-semibold text-white"
                                                                      style="background-color: {{ Bem::corConfianca($bem->confianca) }}"
                                                                      title="{{ Bem::explicacaoConfianca($bem->confianca) }}">
                                                                    {{ $bem->rotuloConfianca() }}
                                                                </span>
                                                            @endif
                                                        </td>

                                                        <td class="px-3 py-2 align-top" data-label="Documento">
                                                            @if($documentosBem === [])
                                                                <span class="text-[11px] text-gray-400">—</span>
                                                            @else
                                                                <div class="space-y-1.5">
                                                                    @foreach($documentosBem as $documentoRegistral)
                                                                        <div class="flex flex-wrap items-center gap-1.5">
                                                                            <span class="whitespace-nowrap text-[11px]" style="color: var(--ui-tint-green-text)"
                                                                                  title="{{ $documentoRegistral['fe_publica'] ? 'Documento oficial com fé pública' : 'Consulta visual do registro' }}">
                                                                                {{ $documentoRegistral['titulo'] }}
                                                                            </span>
                                                                            @if($documentoRegistral['disponivel'])
                                                                                <a href="{{ $documentoRegistral['preview_url'] }}" target="_blank" rel="noopener"
                                                                                   class="rounded px-2 py-0.5 text-[10px] font-semibold text-white" style="background-color: #166534">Abrir</a>
                                                                                <a href="{{ $documentoRegistral['download_url'] }}"
                                                                                   class="rounded border px-2 py-0.5 text-[10px] font-semibold" style="border-color: var(--ui-tint-green-border); color: var(--ui-tint-green-text)">Baixar</a>
                                                                            @else
                                                                                <span class="rounded px-1.5 py-0.5 text-[10px] font-semibold"
                                                                                      style="background-color: var(--ui-tint-amber-bg); color: var(--ui-tint-amber-text)">Em emissão</span>
                                                                            @endif
                                                                        </div>
                                                                    @endforeach
                                                                </div>
                                                            @endif
                                                        </td>
                                                    </tr>
                                                @endforeach

                                                {{-- Colapsado precisa de affordance: a faixa ocupa a largura toda, tem
                                                     fundo, chevron e diz QUANTO falta — chevron sozinho não anuncia
                                                     que há conteúdo atrás ([[feedback-colapsado-precisa-affordance]]).
                                                     O rótulo alterna no JS a partir dos data-* para não haver duas
                                                     verdades sobre o número. --}}
                                                @if($excedente > 0)
                                                    <tr class="bens-mais">
                                                        <td colspan="5" class="p-0">
                                                            <button type="button" onclick="bensAlternarPrevia(this)"
                                                                    class="flex w-full cursor-pointer items-center justify-center gap-1.5 bg-gray-50 px-3 py-2 text-[11px] font-semibold text-gray-600 hover:bg-gray-100"
                                                                    data-rotulo-mais="Ver os outros {{ $excedente }} {{ $excedente === 1 ? 'achado' : 'achados' }}"
                                                                    data-rotulo-menos="Mostrar só os {{ $previa }} primeiros"
                                                                    aria-expanded="false">
                                                                <span class="bens-mais-texto">Ver os outros {{ $excedente }} {{ $excedente === 1 ? 'achado' : 'achados' }}</span>
                                                                <svg class="bens-mais-seta h-3.5 w-3.5 transition-transform" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                                                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="m6 9 6 6 6-6"></path>
                                                                </svg>
                                                            </button>
                                                        </td>
                                                    </tr>
                                                @endif
                                            </tbody>
                                        </table>
                                    </div>
                                </div>

                                {{-- Fim explícito do alvo: com 19 linhas abertas, a borda inferior
                                     sozinha chega longe demais do nome para ainda significar algo. --}}
                                <div class="mt-2.5 flex flex-wrap items-center justify-between gap-2 text-[11px] text-gray-500"
                                     data-alvo-fim>
                                    <span>
                                        {{-- Numa interpolação só, e com o singular escrito por
                                             extenso: "Fim dos 1 achado" é o preço de montar a
                                             frase por concatenação de plural. --}}
                                        {{ $alvo['total'] === 1 ? 'Fim do único achado de ' : 'Fim dos '.$alvo['total'].' achados de ' }}<span class="font-semibold text-gray-600">{{ $alvo['nome'] }}</span>
                                    </span>
                                    <a href="/app/bens/{{ $alvo['alvo_tipo'] }}/{{ $alvo['alvo_id'] }}" data-link
                                       class="text-gray-600 hover:text-gray-900 hover:underline">
                                        Abrir o dossiê deste alvo
                                    </a>
                                </div>
                            </div>
                        </div>
                    </div>
                @endforeach

                <div id="bensVazio" hidden class="px-4 py-8 text-center text-[12px] text-gray-500">
                    Nenhum bem corresponde ao filtro.
                </div>
            </div>

            <p class="border-t border-gray-200 px-4 py-2.5 text-[11px] leading-snug text-gray-500">
                <strong class="font-semibold text-gray-600">Como ler:</strong>
                a coluna <em>Evidência</em> diz quanto o achado vale como prova — “Possível imóvel” é a matrícula
                ligada ao documento sem confirmação de titularidade. Quem confirma dono é a matrícula ou a certidão,
                pedidas no dossiê do alvo.
            </p>
        @endif
    </section>

</div>
</div>

<script>
    // Um único ponto decide a visibilidade de cada linha: acordeão do alvo, prévia de 5 e filtro se
    // sobrepõem. Enquanto isso morava em dois lugares, expandir um grupo e depois filtrar deixava
    // linha escondida que casava com a busca — resultado ausente sem nada dizer que foi cortado.
    function bensFiltrar() {
        var campo = document.getElementById('bensFiltro');
        var seletor = document.getElementById('bensTipo');
        var busca = (campo ? campo.value : '').toLowerCase().trim();
        var tipo = seletor ? seletor.value : '';
        var filtrando = busca !== '' || tipo !== '';
        var visiveis = 0;

        document.querySelectorAll('#bensAcervo .bens-grupo').forEach(function (grupo) {
            var previa = parseInt(grupo.dataset.previa || '0', 10);
            var previaAberta = grupo.dataset.previaAberta === '1';
            var casaram = 0;

            grupo.querySelectorAll('.bens-linha').forEach(function (linha) {
                var casaBusca = busca === '' || (linha.dataset.busca || '').indexOf(busca) !== -1;
                var casaTipo = tipo === '' || linha.dataset.tipo === tipo;
                var casa = casaBusca && casaTipo;

                if (casa) { casaram++; }

                // Filtro vence a prévia: quem procura "45723" tem de ver a linha mesmo que ela
                // esteja na 14ª posição do grupo.
                var dentroDaPrevia = filtrando || previaAberta || casaram <= previa;

                linha.style.display = (casa && dentroDaPrevia) ? '' : 'none';
            });

            var faixa = grupo.querySelector('.bens-mais');
            if (faixa) {
                // Filtrando não há o que expandir — tudo que casou já está na tela.
                faixa.style.display = (! filtrando && casaram > previa) ? '' : 'none';
            }

            // Grupo sem linha visível some inteiro — cabeçalho de alvo sozinho anuncia achado
            // que o filtro acabou de esconder.
            grupo.style.display = casaram > 0 ? '' : 'none';

            // "Fim dos 19 achados" embaixo de UMA linha filtrada afirma um total que a tela não
            // está mostrando. O rodapé existe para fechar o grupo INTEIRO; filtrando não há grupo
            // inteiro na tela.
            var fim = grupo.querySelector('[data-alvo-fim]');
            if (fim) { fim.style.display = filtrando ? 'none' : ''; }

            // Filtrar ABRE o alvo que casou: deixar o acordeão fechado sobre uma linha encontrada
            // é o mesmo resultado ausente que a regra acima evita, com o alvo no lugar da linha.
            // Sem filtro o estado volta a ser o que o usuário escolheu.
            bensPintarAlvo(grupo, filtrando ? casaram > 0 : grupo.dataset.aberto === '1');

            visiveis += casaram;
        });

        var vazio = document.getElementById('bensVazio');
        if (vazio) {
            vazio.hidden = visiveis !== 0;
        }
    }

    // Só desenha o estado; quem DECIDE é `bensAlternarAlvo` (clique) ou `bensFiltrar` (busca).
    function bensPintarAlvo(grupo, aberto) {
        var corpo = grupo.querySelector('[data-alvo-corpo]');
        var botao = grupo.querySelector('[aria-controls]');
        var seta = grupo.querySelector('[data-alvo-seta]');

        if (corpo) { corpo.classList.toggle('hidden', ! aberto); }
        if (botao) { botao.setAttribute('aria-expanded', aberto ? 'true' : 'false'); }
        if (seta) { seta.style.transform = aberto ? 'rotate(90deg)' : ''; }
    }

    /**
     * Clique em qualquer lugar da faixa cinza do alvo.
     *
     * Devolve o evento para quem tem ação própria (`<a>`, `<button>`, campo) — inclusive para o
     * botão da identidade, que já alterna sozinho, senão o mesmo clique alternaria duas vezes e a
     * faixa nunca abriria.
     *
     * Seleção de texto também sai: arrastar sobre o CPF para copiar terminava em `click`, e o
     * acordeão fechava no meio da cópia.
     */
    function bensCliqueNaFaixa(evento, faixa) {
        var alvo = evento.target;
        if (alvo && alvo.closest && alvo.closest('a, button, input, select, textarea, label, [role="button"]')) {
            return;
        }

        var selecao = window.getSelection && window.getSelection();
        if (selecao && String(selecao) !== '') { return; }

        var botao = faixa.querySelector('.bens-alvo-id');
        if (botao) { bensAlternarAlvo(botao); }
    }

    function bensAlternarAlvo(botao) {
        var grupo = botao.closest('.bens-grupo');
        if (! grupo) { return; }

        var abrindo = grupo.dataset.aberto !== '1';
        grupo.dataset.aberto = abrindo ? '1' : '0';
        bensPintarAlvo(grupo, abrindo);

        // Fechar com o alvo já rolado deixaria o usuário no meio do alvo seguinte.
        if (! abrindo) {
            grupo.scrollIntoView({ block: 'nearest' });
        }
    }

    function bensAlternarPrevia(botao) {
        var grupo = botao.closest('.bens-grupo');
        if (! grupo) { return; }

        var abrindo = grupo.dataset.previaAberta !== '1';
        grupo.dataset.previaAberta = abrindo ? '1' : '0';
        botao.setAttribute('aria-expanded', abrindo ? 'true' : 'false');

        var texto = botao.querySelector('.bens-mais-texto');
        if (texto) {
            texto.textContent = abrindo
                ? (botao.dataset.rotuloMenos || 'Mostrar menos')
                : (botao.dataset.rotuloMais || 'Ver mais');
        }

        var seta = botao.querySelector('.bens-mais-seta');
        if (seta) { seta.style.transform = abrindo ? 'rotate(180deg)' : ''; }

        bensFiltrar();

        if (! abrindo) {
            botao.scrollIntoView({ block: 'nearest' });
        }
    }
</script>
