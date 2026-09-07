@php
    /**
     * Uma linha do acervo. Compartilhada pela lista plana e pelo grupo expandido de um cliente.
     *
     * Três zonas: CABEÇALHO (identidade + estado + ação), TÍTULO (do que se trata) e CONTEXTO
     * (foro/vara/parte em uma linha de texto). Rodapé = última movimentação.
     *
     * **A faixa rotulada de 6 colunas foi removida em 2026-08-06.** Ela dava nome a cada dado e
     * alinhava tudo numa grade, mas 4 das 6 colunas não distinguiam nada no acervo real: `tribunal`
     * tinha UM valor distinto em 82 processos (100% `8.26`), `área` 98% `Cível`, `verificado em`
     * repetia o mesmo timestamp em toda linha (a varredura roda em lote) e `movimentações` era um
     * número sem função decisória — ninguém escolhe processo por ter 5 ou 9. Custavam ~35% da altura
     * da linha para dizer o que era igual em tudo, e com ~200px × 25 a página tinha 5.000px de
     * rolagem. Rótulo só se paga quando o valor varia.
     *
     * O que sobreviveu virou uma linha de texto (foro · vara · parte) e o PRAZO subiu para o
     * cabeçalho — era a informação mais cara do produto morando na zona de menor atenção.
     *
     * Espera: $p (Processo, com nao_vistas_count/travadas_count), $ultima (movimentação|null).
     * Opcional:
     *  - $ocultarParte — dentro do grupo de um cliente a parte repetiria o mesmo nome em todas as
     *    linhas, virando ruído em vez de dado.
     *  - $prazo (Carbon|null) — prazo mais recente do processo, resolvido em lote pelo controller.
     *  - $verificadoRef (Carbon|null) — varredura de referência da página; a data só aparece na
     *    linha quando ESTE processo divergir dela.
     *  - $compacto (bool) — densidade escolhida pelo usuário, lembrada na sessão.
     *  - $mostrarArea (bool) — só quando o acervo tem mais de uma área; senão é coluna morta.
     */
    $ocultarParte = $ocultarParte ?? false;
    $compacto = $compacto ?? false;
    $mostrarArea = $mostrarArea ?? false;
    $mostrarGrau = $mostrarGrau ?? false;
    $prazo = $prazo ?? null;
    $verificadoRef = $verificadoRef ?? null;

    /**
     * Novidade TRAVADA: chegou depois da descoberta num processo sem assinatura. `travadas_count`
     * é contado para toda linha (a subquery não sabe de comércio), então o corte por `monitorado`
     * mora aqui — em processo pago não existe nada travado, por definição.
     */
    $travadas = $p->monitorado ? 0 : (int) ($p->travadas_count ?? 0);

    // Precedência participante > cliente mora no modelo (`Processo::nomeDaParte`), não aqui: o
    // painel nomeia a mesma parte na fila de movimentações não vistas, e duas cópias do mesmo
    // `instanceof` divergem.
    $nomeParte = $p->nomeDaParte();
    $foro = trim(collect([$p->foro, $p->vara])->filter()->implode(' · '));

    /**
     * Linha de contexto: o que resta da faixa rotulada, agora como texto corrido. Área entra só
     * quando o acervo tem mais de uma — é a dimensão do filtro, e sem ela filtrar por "Criminal"
     * devolvia um resultado que não se podia conferir na tela.
     */
    $contexto = collect([$mostrarArea ? $p->area : null, $foro, $ocultarParte ? null : $nomeParte])
        ->map(fn ($v) => trim((string) $v))
        ->filter()
        ->implode('  ·  ');

    /**
     * QUEM vira a manchete; o número CNJ desce para metadado (2026-09-01).
     *
     * A linha começava pelo `numero_formatado` em mono, e o nome da parte era o último item de uma
     * linha cinza de 12px. Ninguém reconhece um processo por "1004821-37.2026.8.26.0100" — o
     * advogado pensa "o da Metalúrgica Boreal". Com 6 cartões na tela, seis números quase idênticos
     * (mesmo tribunal, mesmo ano) davam uma lista que só se lê caractere a caractere.
     *
     * O número não sumiu: continua na linha de metadados e continua sendo o que o Ctrl+F acha.
     * Dentro do grupo de um cliente o nome repetiria em toda linha (`$ocultarParte`), então ali a
     * manchete volta a ser a classe — que é o que distingue uma linha da outra naquele contexto.
     */
    $temParte = ! $ocultarParte && $nomeParte !== '';
    $titulo = $temParte ? $nomeParte : ($p->classe ?: 'Processo sem classe informada');
    $subtitulo = $temParte
        ? trim(($p->classe ?: 'Classe não informada').($p->assunto ? ' · '.$p->assunto : ''))
        : trim((string) $p->assunto);
    /**
     * O contexto (área · foro · vara) fica SEPARADO do número, e é ele que vai no `title`.
     *
     * O atributo é a sonda de dois testes: um prova que a ÁREA está na linha e não só no `<select>`
     * do filtro, o outro que a densidade compacta funde o contexto e dispensa o tooltip. Enfiar o
     * CNJ no início do `title` quebrava os dois — e um tooltip de número de largura fixa não serve
     * para nada, porque quem trunca é o foro.
     *
     * O nome da parte sai daqui quando virou manchete: repetido nos dois lugares seria ruído.
     */
    $metaContexto = collect([
            $mostrarArea ? $p->area : null,
            $foro,
            $temParte ? null : ($ocultarParte ? null : $nomeParte),
        ])->map(fn ($v) => trim((string) $v))->filter()->implode('  ·  ');

    // Dentro de "Em monitoramento" o selo verde repete o nome do bloco em todo cartão. No acervo,
    // onde convivem monitorado e não monitorado, ele continua distinguindo.
    $ocultarMonitorado = $ocultarMonitorado ?? false;

    /**
     * Estado do prazo. CORRENDO (vermelho) quando já começou, EM (âmbar) quando é futuro.
     *
     * Duas condições para aparecer, e as duas importam:
     *
     *  - **processo não travado.** A data do prazo é exatamente o que a trava esconde; imprimi-la
     *    aqui entregaria de graça a informação mais valiosa do cartão de oferta.
     *  - **dentro da janela em que o prazo pode estar VIVO.** `max(prazo_inicio_em)` devolve o mais
     *    recente conhecido, que pode ser de meses atrás — e prazo processual dura 5 a 15 dias. No
     *    render de verificação havia "PRAZO DESDE 08/06" em vermelho gritante no dia 06/08: alarme
     *    sobre algo encerrado há dois meses, que é exatamente a fadiga que faz o usuário parar de
     *    ler os badges vermelhos que importam.
     *
     * A janela é `AgendaPrazos::DIAS_ATRAS`, a MESMA que a agenda usa para decidir até quando um
     * prazo ainda pode estar em curso. Número próprio aqui faria as duas telas discordarem sobre o
     * que está correndo (memory feedback-fonte-unica-entre-features).
     */
    $janela = now()->subDays(\App\Services\Monitoramento\AgendaPrazos::DIAS_ATRAS)->startOfDay();
    $mostrarPrazo = $prazo !== null
        && $travadas === 0
        && $prazo->copy()->startOfDay()->greaterThanOrEqualTo($janela);

    /**
     * Rótulo e cor do prazo pela fonte única (`App\Support\PrazoRelativo`) — a MESMA que o bloco
     * "Prazos em aberto" do painel usa. Esta linha aparece DENTRO daquele painel, e cada uma com
     * sua gramática produzia o mesmo prazo dito de dois jeitos na mesma tela: "há 7 dias" em cima e
     * "PRAZO DESDE 03/08/2026" logo abaixo.
     *
     * A distância substituiu a data no selo pelo motivo de sempre: `PRAZO DESDE` era constante em
     * toda linha com prazo, e rótulo só se paga quando o valor varia. A data continua visível, ao
     * lado e em mono — é o que o advogado confere e conta.
     */
    $prazoRel = $mostrarPrazo ? \App\Support\PrazoRelativo::de($prazo) : null;

    // Só divergência é notícia: a varredura roda em lote, então a data igual à da página não
    // informa nada e ocupava uma coluna em toda linha.
    $verificadoDiverge = $verificadoRef !== null
        && $p->ultima_verificacao_em?->toDateString() !== $verificadoRef->toDateString();
@endphp

<div class="px-4 py-3">
    <div class="flex items-start gap-2.5">
        {{-- Espaço da caixa é reservado SEMPRE, com ou sem caixa: só o não monitorado é
             selecionável (marcar o que já está ligado sugeriria recobrança), e sem o vão os
             números do acervo ficavam com a margem esquerda serrilhada, linha sim linha não. --}}
        <span class="shrink-0 mt-1" style="width:13px; display:inline-block">
            @if(! $p->monitorado)
                <input type="checkbox" class="cursor-pointer block"
                       style="width:13px; height:13px"
                       data-selecionar-processo="{{ $p->numero_cnj }}"
                       data-parte-tipo="{{ $p->participante_id ? 'participante' : ($p->cliente_id ? 'cliente' : '') }}"
                       data-parte-id="{{ $p->participante_id ?: ($p->cliente_id ?: '') }}"
                       {{-- Quantas novidades este processo tem escondidas. É por aqui que o atalho
                            "selecionar os que movimentaram" acha quem marcar, sem refazer a
                            regra no JS nem pedir outra request. --}}
                       data-travadas="{{ $travadas }}"
                       aria-label="Selecionar {{ $p->numero_formatado ?: $p->numero_cnj }}">
            @endif
        </span>

        <div class="min-w-0 flex-1">
            {{-- ── Cabeçalho: identidade, estado e a ação daquela linha ───────────────── --}}
            <div class="flex items-start justify-between gap-3">
                <div class="min-w-0 flex-1">
                    {{-- A manchete é QUEM (ou, dentro do grupo, do que se trata) — ver o bloco @php.
                         Ela também é o alvo de clique: o CNJ em 12px seria um alvo pior que o nome. --}}
                    {{-- Navy, não preto: é link para o processo, e o design system usa #1e4679
                         como cor do que o usuário aciona. Em preto, a manchete não se distinguia
                         do texto morto da linha e nada dizia que ali se clica. --}}
                    <a href="{{ route('app.processos.show', $p->id) }}" data-link
                       class="block text-[15px] font-semibold hover:underline leading-snug break-words"
                       style="color: var(--ui-action)">
                        {{ $titulo }}
                    </a>

                    <div class="flex items-center gap-2 flex-wrap mt-1.5">
                    {{-- PRAZO PRIMEIRO, antes de qualquer outro badge: é a informação mais cara do
                         produto e vivia no rodapé cinza, a zona de menor atenção da linha. No acervo
                         medido, 60 de 82 processos têm prazo — e um deles anunciava "Prazo a partir
                         de 05/08" quando já era dia 06, ou seja, prazo correndo sussurrando.
                         Vermelho crítico (#b91c1c) quando já começou, âmbar (#b45309) quando é
                         futuro: a diferença entre "corre contra você agora" e "se prepare". --}}
                    @if($prazoRel)
                        <span class="px-2 py-0.5 rounded text-[10px] font-bold uppercase tracking-wide text-white"
                              style="background-color: {{ $prazoRel['cor'] }}"
                              title="{{ $prazoRel['em_curso'] ? 'Prazo em curso' : 'Prazo ainda não começou' }}">
                            {{-- Rótulo numa expressão só: em duas linhas de blade o HTML herda o
                                 newline da indentação no meio da frase, e o texto deixa de existir
                                 contíguo — atrapalha leitor de tela e some do Ctrl+F. --}}
                            {{ 'Prazo '.$prazoRel['rotulo'] }}
                        </span>
                        {{-- A data fora do selo: dentro dele ela empurrava o badge para o dobro da
                             largura e ainda competia com o número CNJ ao lado, que é o outro dado
                             em mono da mesma linha. --}}
                        <span class="font-mono text-[11px] text-gray-500">{{ $prazo->format('d/m/Y') }}</span>
                    @endif

                    {{-- O selo "Monitorado" saiu daqui para o canto direito, onde antes vivia o
                         "Parar de monitorar" — ver o bloco de ações. Mantê-lo nos dois lugares
                         diria a mesma coisa duas vezes na mesma linha. --}}

                    {{-- TRAVADA vem no lugar de "N novas", nunca junto: num processo sem assinatura
                         os dois contariam o MESMO fato com palavras diferentes ("3 novas" ao lado de
                         "3 travadas" parece defeito). O cadeado é o estado que importa aqui — ele
                         não zera quando o usuário abre a tela, só quando ele assina.
                         Vermelho da trava (#b91c1c), o mesmo da linha do tempo: é a mesma fronteira
                         dita em dois lugares. Cor inline por regra do design system. --}}
                    @if($travadas > 0)
                        {{-- Cadeado em SVG, não emoji: no render de verificação o `🔒` saiu como
                             tofu (□) por falta de fonte de emoji, e o badge que deveria explicar a
                             trava virava um quadrado sem sentido. SVG não depende de fonte. --}}
                        <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded text-[10px] font-bold uppercase tracking-wide text-white"
                              style="background-color: #b91c1c"
                              title="Este processo movimentou depois que o encontramos. Assine o monitoramento para ver.">
                            <svg viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"
                                 style="width:9px;height:9px">
                                <path d="M12 1a5 5 0 0 0-5 5v3H6a2 2 0 0 0-2 2v9a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2v-9a2 2 0 0 0-2-2h-1V6a5 5 0 0 0-5-5Zm-3 8V6a3 3 0 1 1 6 0v3H9Z"/>
                            </svg>
                            {{ $travadas }} nova{{ $travadas > 1 ? 's' : '' }}
                        </span>
                    @elseif(($p->nao_vistas_count ?? 0) > 0)
                        {{-- Contador de novidade: é o que transforma a listagem em fila de trabalho
                             em vez de catálogo. Conta desde a última vez que o usuário ABRIU o
                             processo — não desde o último aviso do robô, que já tinha acontecido
                             quando o e-mail chegava. --}}
                        <span class="px-2 py-0.5 rounded text-[10px] font-bold uppercase tracking-wide text-white"
                              style="background-color: #b45309">
                            {{ $p->nao_vistas_count }} nova{{ $p->nao_vistas_count > 1 ? 's' : '' }}
                        </span>
                    @endif

                    {{-- Badge PRÓPRIO para alteração cadastral, e não somado ao de cima: mudança de
                         vara ou de parte não é "movimentação nova", e o teal do grupo Alterações é
                         o mesmo da linha do tempo — quem clica aqui já sabe o que vai procurar lá.
                         Cor inline por regra do design system (Tailwind v4 compila para oklch).
                         Em processo travado ele não aparece: o `de → para` está escondido, e anunciar
                         que os dados mudaram sem poder mostrar o quê é a mesma fuga de valor. --}}
                    @if($travadas === 0 && ($p->alteracoes_novas_count ?? 0) > 0)
                        <span class="px-2 py-0.5 rounded text-[10px] font-bold uppercase tracking-wide text-white"
                              style="background-color: #0f766e">
                            Dados alterados
                        </span>
                    @endif

                    {{-- Pausa silenciosa em produto de prazo é o risco jurídico do negócio: o
                         badge é obrigatório, não decoração. --}}
                    @if($p->monitoramento_pausado_motivo === 'saldo')
                        <span class="px-2 py-0.5 rounded text-[10px] font-bold uppercase tracking-wide text-white"
                              style="background-color: #b45309">PAUSADO — sem saldo</span>
                    @elseif($p->monitoramento_pausado_motivo === 'cobertura')
                        <span class="px-2 py-0.5 rounded text-[10px] font-bold uppercase tracking-wide text-white"
                              style="background-color: #9ca3af">Tribunal indisponível</span>
                    @endif
                    </div>
                </div>

                <div class="shrink-0">
                    {{-- ── O CANTO NOBRE MOSTRA ESTADO, NÃO DESTRUIÇÃO ──────────────────────────
                         🔴 Aqui ficava "Parar de monitorar" em toda linha monitorada, e a versão
                         anterior deste comentário admitia o problema ("é destrutivo e ocupava a
                         mesma posição de destaque do botão de assinar") mas resolveu só apagando a
                         cor — mantendo a POSIÇÃO. Numa carteira monitorada, a ação mais repetida da
                         tela passava a ser a de desligar o produto, e o canto que deveria confirmar
                         "está coberto" oferecia o contrário.

                         Agora esse canto mostra o ESTADO (selo "Monitorado", com ponto verde), e o
                         desligar vive na tela do processo — onde o modal explica o que se perde,
                         quanto já foi pago e o que acontece com o prazo. Ação destrutiva atrás de
                         um clique de contexto é regra, não zelo: ela é irreversível para o mês já
                         cobrado.

                         ⚠️ O selo some quando `$ocultarMonitorado` (bloco "Em monitoramento" da
                         home): ali TODA linha é monitorada, e repetir o selo 25 vezes seria ruído
                         que não distingue nada. --}}
                    @if(! $p->monitorado)
                        <button type="button" data-monitorar="{{ $p->numero_cnj }}"
                                class="px-3 py-1.5 rounded text-xs font-medium text-white hover:opacity-90 transition-opacity"
                                style="background-color: var(--ui-action)">
                            Monitorar
                        </button>
                    @elseif(! $ocultarMonitorado)
                        <span class="inline-flex items-center gap-1.5 px-2 py-0.5 rounded text-[10px] font-bold uppercase tracking-wide"
                              style="background-color: var(--ui-tint-green-bg); color: var(--ui-tint-green-text); border: 1px solid var(--ui-tint-green-border)">
                            <span class="rounded-full" aria-hidden="true"
                                  style="width:6px;height:6px;background-color:#10b981"></span>
                            Monitorado
                        </span>
                    @endif
                </div>
            </div>

            {{-- ── Título: do que trata o processo ────────────────────────────────────── --}}
            {{-- No COMPACTO classe e contexto viram uma linha só, truncada: a densidade existe para
                 carteira grande, onde o usuário varre números e badges e abre o que interessa. --}}
            {{-- ⚠️ `line-clamp-1` nos DOIS modos, não só no compacto.
                 O assunto do eproc vem como lista de termos ("Acidente de trânsito, Indenização por
                 dano moral, Responsabilidade civil, DIREITO CIVIL") e ocupava duas linhas em
                 `text-sm`, empurrando o fato mais recente para fora do primeiro olhar. A classe
                 processual, que é o que identifica o feito, é a primeira parte da frase e continua
                 visível; o resto vive no `title` e na tela do processo. --}}
            @if($subtitulo !== '')
                <p class="text-base text-gray-700 mt-1 leading-snug line-clamp-1" title="{{ $subtitulo }}">
                    {{ $subtitulo }}
                </p>
            @endif

            {{-- Metadados: número CNJ, área e foro/vara. O CNJ é a IDENTIDADE da linha — o que o
                 usuário copia para o tribunal e o que o Ctrl+F acha —, então vai em 16px como a
                 identificação em Bens; foro e vara ficam em 14px, que é apoio. (Este bloco dizia
                 "mono e 12px": o piso de legibilidade de 14px aposentou esse número.) --}}
            {{-- O CNJ um tom mais escuro que o resto da linha: é o único item daqui que o
                 usuário COPIA para o tribunal, e em cinza-500 ele tinha o mesmo peso do nome da
                 vara, que só se lê. --}}
            <p class="text-base text-gray-500 mt-1 leading-snug line-clamp-1"
               @if(! $compacto && $metaContexto !== '') title="{{ $metaContexto }}" @endif>
                {{-- GRAU antes do número, e só quando a lista mistura as duas instâncias
                     (`$mostrarGrau`, calculado em `_lista-processos`). É a primeira coisa que o
                     advogado precisa saber para ler o resto da linha: no 2º grau "vara" é câmara e
                     "juiz" é relator, e sem esta marca as duas instâncias do mesmo tribunal viram
                     uma lista indistinguível — os dois são `8.26`.

                     Cinza, não colorido: o vermelho e o âmbar desta linha são de PRAZO, e um selo
                     de cor competindo com eles roubaria a atenção do que é urgente. --}}
                @if($mostrarGrau && $p->grau)
                    <span class="inline-block px-1.5 py-0.5 rounded text-sm font-semibold align-middle"
                          style="background-color: #f3f4f6; color: #4b5563">{{ (int) $p->grau }}º grau</span><span class="text-gray-300"> · </span>@endif<span class="text-base font-mono font-medium text-gray-900">{{ $p->numero_formatado ?: $p->numero_cnj }}</span>@if($metaContexto !== '')<span class="text-gray-300"> · </span>{{ $metaContexto }}@endif
                {{-- ⚠️ VALOR DA CAUSA no FIM da linha, não no começo.
                     Ele é o que dimensiona o caso — separa a execução de R$ 1.000 do inventário de
                     R$ 10.000 sem abrir nada —, mas quem identifica o processo é o número, e quem
                     o localiza é a vara. Pôr o dinheiro antes deles daria à cifra o papel de
                     manchete que ela não tem numa fila de trabalho ordenada por prazo.

                     🔴 Só aparece quando existe: `valor_acao` é nulo em processo cuja origem não
                     publica a causa (o e-SAJ omite em várias classes criminais), e "R$ 0,00" ali
                     seria afirmar que o feito não vale nada — diferente de "não informado". --}}
                @if($p->valor_acao !== null && (float) $p->valor_acao > 0)
                    <span class="text-gray-300"> · </span><span class="font-medium text-gray-600">{{ \App\Support\Dinheiro::brl((float) $p->valor_acao) }}</span>
                @endif
            </p>

            {{-- ── Contexto: onde tramita e de quem é, numa linha de texto ──────────────
                 Substituiu a faixa rotulada de 6 colunas (ver o cabeçalho deste arquivo): rótulo em
                 cima do valor só se paga quando o valor VARIA, e 4 das 6 eram constantes no acervo
                 real. Uma linha diz o mesmo em 20px em vez de 70px. --}}
            {{-- A data da varredura só quando DIVERGE da página: processo que ficou de fora do
                 último lote é notícia (pode ser pausa ou tribunal fora do ar); os outros 24 com o
                 mesmo timestamp não são. --}}
            @if($verificadoDiverge && ! $compacto)
                <p class="text-[10px] text-gray-400 mt-0.5 font-mono">
                    Verificado em {{ $p->ultima_verificacao_em?->format('d/m/Y H:i') ?? '—' }}
                </p>
            @endif

            {{-- Lacuna DECLARADA: buraco conhecido é melhor que série contínua fingida.
                 A fonte devolve só as 5 últimas e não há consulta profunda.
                 Sobrevive ao compacto: risco de prazo perdido não é detalhe de densidade. --}}
            @if($p->possivel_lacuna && $p->lacuna_de && $p->lacuna_ate)
                <div class="mt-2 px-2.5 py-1.5 rounded text-[11px] leading-relaxed"
                     style="background-color: var(--ui-tint-amber-bg); border: 1px solid var(--ui-tint-amber-border); color: var(--ui-tint-amber-text)">
                    Pode ter havido movimentação entre
                    <strong>{{ $p->lacuna_de->format('d/m/Y') }}</strong> e
                    <strong>{{ $p->lacuna_ate->format('d/m/Y') }}</strong>
                    que não conseguimos listar — esta fonte devolve apenas as 5 últimas.
                </div>
            @endif
        </div>
    </div>

    {{-- Faixa cinza sangrando até as bordas da linha: marca a última movimentação como rodapé
         DAQUELE processo, não como item solto da lista. Os `-mx-4/-mb-3` cancelam o padding da
         linha. O rótulo existe porque sem ele o texto parecia uma segunda descrição do processo. --}}
    @if($travadas > 0)
        {{-- O rodapé é o lugar MAIS visível da linha, e ele imprimia o teor da última movimentação
             — que num processo travado é justamente a movimentação escondida. Renderizar `$ultima`
             aqui anulava a trava inteira: o cadeado no cabeçalho e o texto do ato dois centímetros
             abaixo. Por isso a oferta OCUPA o lugar, em vez de ser acrescentada a ele.
             Fundo âmbar claro (#fffbeb) com borda âmbar: convite, não erro. --}}
        {{-- Só o TEXTO, sem botão: a linha já tem o "Monitorar" no canto direito (pré-existente, e
             é o mesmo `data-monitorar`). Duas chamadas para a mesma ação na mesma linha viram ruído
             e fazem o usuário procurar a diferença entre elas — no render de verificação era o
             defeito mais visível da tela. Aqui explica-se o POR QUÊ; o botão de cima age. --}}
        <div class="mt-2.5 -mx-4 -mb-3 px-4 py-2 border-t"
             style="border-color: var(--ui-tint-amber-border); background-color: var(--ui-tint-amber-bg)">
            <p class="text-[13px] text-gray-700 leading-snug">
                <span class="font-semibold">Este processo movimentou depois que o encontramos.</span>
                Assine o monitoramento para ver o que aconteceu e ser avisado das próximas.
            </p>
        </div>
    @elseif($ultima)
        {{-- Uma LINHA, nos dois modos de densidade. Era uma faixa cinza com rótulo
             "ÚLTIMA MOVIMENTAÇÃO" e fundo próprio, e isso fazia cada processo parecer DOIS itens da
             lista: em 25 linhas a tela tinha 50 blocos visuais. O parentesco com o processo acima
             fica óbvio pela ausência de separador, e o ponto colorido diz o tipo sem gastar um badge.

             O badge de prazo que vinha aqui pelo `_movimentacao-item` SAIU: o prazo subiu para o
             cabeçalho, e mantê-lo nos dois lugares imprimia "Prazo desde 05/08/2026" duas vezes na
             mesma linha. --}}
        {{-- É por ISTO que o usuário abre a tela: "o que aconteceu no processo?". Estava em 11px
             cinza-500, o menor corpo do cartão, abaixo de um número CNJ em negrito. Subiu para 13px
             e cor de texto — o ponto colorido continua dizendo o tipo sem gastar um badge. --}}
        {{-- ⚠️ Cor calculada INLINE, e não num bloco de PHP embutido.

             🔴 O Blade extrai blocos de PHP embutido com um regex NÃO-GULOSO e ANTES de compilar
             os comentários — então a diretiva de abertura citada dentro de um comentário deste
             arquivo (linha ~159) é enxergada como código de verdade. Abrir um bloco novo aqui
             embaixo fazia a diretiva de FECHAMENTO casar com aquela abertura falsa, e o compilador
             engolia todo o miolo do arquivo: 500 com "unexpected token endif". Enquanto ninguém
             escrever a diretiva de fechamento depois daquele comentário, ele é inerte — e é por
             isso que este bloco calcula a cor na própria expressão. --}}
        {{-- ── O QUE ACONTECEU ───────────────────────────────────────────────────────────────
             É a resposta que o usuário veio buscar, e ela flutuava: uma linha solta no rodapé, com
             a data em cinza-400 e um ponto de 6px como único sinal de tipo. Ao lado de três outras
             linhas de texto do mesmo peso, nada dizia qual era o FATO e quais eram os metadados.

             Agora vira um bloco citado: filete de 2px na cor do tier, fundo levemente tingido e a
             data em selo próprio. Continua sendo UMA linha de altura — o problema que o histórico
             deste arquivo registra (faixa rotulada que fazia cada processo parecer dois itens) não
             volta, porque não há rótulo, nem fundo sangrando, nem separador acima. --}}
        <div class="mt-2.5 ml-[23px] rounded-r pl-2.5 pr-2 py-1.5 flex items-center gap-2"
             style="border-left: 2px solid {{ \App\Services\Monitoramento\LinhaDoTempoProcesso::GRUPOS[match($ultima->tier ?? '') { 'CRITICO' => 'prazo', 'RUIDO' => 'interno', default => 'andamento' }]['cor'] }}; background-color: var(--ui-surface-muted)">
            <span class="shrink-0 text-[10px] font-mono font-semibold px-1.5 py-0.5 rounded"
                  style="background-color: var(--ui-surface); border: 1px solid var(--ui-border-soft); color: var(--ui-text-muted)">
                {{ $ultima->data->format('d/m/Y') }}
            </span>
            <span class="text-[13px] text-gray-700 line-clamp-1" title="{{ $ultima->texto }}">{{ $ultima->texto }}</span>
        </div>
    @endif
</div>
