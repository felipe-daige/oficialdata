@php
    /**
     * Painel do monitoramento processual.
     *
     * A tela abre pelo que EXIGE AÇÃO, na ordem em que a informação apodrece: prazo correndo,
     * movimentação não lida, processo que movimentou sem assinatura. Depois vem a carteira paga e,
     * só no fim, o comércio (faixa de preço e porta do acervo).
     *
     * **Reformulada em 2026-08-10.** Antes eram 4 tiles, a faixa de preço e um botão para o acervo:
     * ~350px de conteúdo numa tela de 1400px, sem UM processo à vista. Repetia o acervo em números
     * ("82 conhecidos, 3 em monitoramento" aparecia duas vezes) e calava sobre os três sinais
     * acima, que só existiam na outra tela — inclusive o mais caro deles, o prazo.
     *
     * Continua NÃO sendo o acervo: teto fixo por bloco, sem filtro e sem paginação. "Onde está o
     * processo do cliente X" é a pergunta de `/app/processos/acervo`, que tem busca e ordenação.
     */
    $totaisTopo = $totaisTopo ?? ['monitorados' => 0, 'nao_vistas' => 0, 'travados' => 0];
    $travados = (int) ($totaisTopo['travados'] ?? 0);
    $clientes = $clientes ?? collect();
    $precoVarredura = $precoVarredura ?? \App\Models\Processo::PRECO_VARREDURA;
    $saldo = $saldo ?? 0;
    $fontesBusca = $fontesBusca ?? [];
    $totalAcervo = $totalAcervo ?? 0;
    $partesComNovidade = $partesComNovidade ?? 0;
    $monitorados = $monitorados ?? collect();
    $ultimas = $ultimas ?? collect();
    $prazos = $prazos ?? collect();
    $agenda = $agenda ?? ['itens' => collect(), 'total' => 0, 'descobertos' => 0];
    $naoVistas = $naoVistas ?? collect();
    $gruposTravados = $gruposTravados ?? [];
    $pausados = (int) ($pausados ?? 0);

    $hoje = now()->startOfDay();

    // O bloco de ação só existe se houver ação. Sem isto a tela abriria com uma moldura âmbar
    // vazia — alarme sem conteúdo é o que ensina o usuário a ignorar a cor.
    $temAcao = $pausados > 0
        || $agenda['itens']->isNotEmpty()
        || $naoVistas->isNotEmpty()
        || $travados > 0;

    // Saldo abaixo de um mês de carteira não é curiosidade contábil: quando ele zera o
    // monitoramento PAUSA, e pausa em produto de prazo é o risco jurídico do negócio.
    // A régua é o mensal ESTIMADO (ritmo atual), não a carteira × preço cheio: com preço por
    // verificação, carteira grande e dormente gasta uma fração do que a multiplicação sugeriria, e
    // alarmar aí seria pedir recarga que o cliente não precisa.
    $saldoCurto = ($mensalEstimado ?? 0) > 0 && $saldo < ($mensalEstimado ?? 0);
@endphp

<div class="min-h-screen bg-gray-100">
<div class="w-full px-4 sm:px-6 lg:px-8 py-4 sm:py-8" id="processos-page">

    {{-- ── HEADER ────────────────────────────────────────────────────────────────────────
         Faixa NAVY (#1e4679), a mesma âncora do cabeçalho da tela do processo. A versão anterior
         era título preto solto sobre o cinza da página: nada dizia onde a seção começava, e a
         tela inteira lia como uma pilha de caixas brancas de mesmo peso.
         Spec: docs/plataforma/design-system/README.md --}}
    <div class="rounded overflow-hidden mb-4">
        <div class="px-4 py-3 flex items-start justify-between gap-3 flex-wrap"
             style="background-color: var(--ui-action)">
            <div>
                <h1 class="text-lg sm:text-xl font-bold text-white uppercase tracking-wide">
                    Monitoramento Processual
                </h1>
                {{-- A cobertura saiu daqui para o botão da direita (componente `botao-cobertura`): link no meio
                     do subtítulo é o lugar onde o acervo NÃO conseguia repetir o mesmo gatilho, e a
                     pergunta é a mesma nas duas telas. --}}
                <p class="text-xs mt-0.5" style="color: #bfd4ec">
                    Verificamos todo dia e avisamos quando houver movimentação.
                </p>
            </div>

            <x-processos.acoes-cabecalho :fontes-busca="$fontesBusca" />
        </div>
    </div>

    {{-- ═══ Resumo: uma GRADE de números, não uma linha de texto ═══
         Os mesmos cinco números de antes. Eram uma linha `flex-wrap` separada por pipes: em
         qualquer largura que não coubesse tudo (390px sempre, 1440px com carteira de valor longo),
         a linha quebrava e o pipe ficava pendurado no fim da linha anterior, sem coluna que
         alinhasse nada. Pior, valor e rótulo tinham o mesmo tamanho e o mesmo peso corrido, então
         não havia o que varrer: para comparar dois números era preciso LER a frase inteira.

         Agora cada número é uma célula: valor grande em cima, rótulo embaixo, e a terceira linha
         guarda o que qualifica o número (o preço por tribunal, a projeção do mês, o alerta de
         saldo). Sem pipe — a divisória é a borda da célula, que continua servindo quando a grade
         quebra em 2 colunas no celular. `tabular-nums` para os valores alinharem na vertical.

         Continua sendo contexto, não assunto: fundo levemente azulado (#f7fafd), altura contida, e
         nenhuma célula compete com a fila de trabalho logo abaixo. --}}
    {{-- ⚠️ A divisória é `gap: 1px` sobre um fundo cinza, não `divide-x`: numa grade que quebra,
         `divide-x` põe borda esquerda na primeira célula de cada linha nova — um filete colado na
         borda do container. Com gap, a linha aparece exatamente onde duas células se encostam, em
         qualquer número de colunas. --}}
    <div class="border border-gray-300 rounded overflow-hidden mb-3 grid grid-cols-2 sm:grid-cols-3 lg:grid-cols-5"
         style="gap: 1px; background-color: var(--ui-surface-strong)">

        {{-- ── Monitorados ─────────────────────────────────────────────────────────────
             ⚠️ Desde a escada por fonte (2026-09-02) NÃO existe um preço unitário para imprimir
             aqui: `porVarreduraDe()` sem fonte não sabe em que tribunal a varredura vai cair, e no
             Corporativo o tribunal de robô próprio sai de graça. Quem tem o número tribunal a
             tribunal é a cobertura — por isso a terceira linha manda para lá em vez de fingir
             preço único. --}}
        <div class="px-3 py-2" style="background-color: var(--ui-surface-muted)">
            <div class="text-base font-bold tabular-nums leading-none" style="color: var(--ui-action)">{{ $totaisTopo['monitorados'] }}</div>
            <div class="text-[11px] text-gray-600 mt-0.5 leading-tight">monitorados</div>
            <button type="button" onclick="coberturaModal('modal-cobertura-processos', true)"
                    class="text-[10px] text-gray-400 underline hover:text-gray-600 mt-0.5 leading-tight">
                preço por tribunal
            </button>
        </div>

        {{-- ── Quanto o monitoramento está custando ────────────────────────────────────
             O gasto vem da trilha de crédito (`credit_transactions`), a mesma fonte da fatura, e
             responde "quanto eu ESTOU pagando" — pergunta que nem o preço unitário nem a projeção
             respondiam. A projeção fica na linha de baixo, em cinza: "≈" e "no ritmo atual" não
             são modéstia, é que a cadência adaptativa muda sozinha e um mensal fechado seria a
             tela desmentida pela própria fatura. Carteira nova ainda não gastou: aí o valor é
             R$ 0,00 e é a projeção que informa. --}}
        <div class="px-3 py-2" style="background-color: var(--ui-surface-muted)">
            <div class="text-base font-bold tabular-nums leading-none" style="color: var(--ui-action)">{{ \App\Support\Dinheiro::brl($gastoMonitoramento30 ?? 0) }}</div>
            <div class="text-[11px] text-gray-600 mt-0.5 leading-tight">monitoramento · 30 dias</div>
            @if($totaisTopo['monitorados'] > 0)
                <div class="text-[10px] text-gray-400 mt-0.5 leading-tight">≈ {{ \App\Support\Dinheiro::brl($mensalEstimado ?? 0) }}/mês no ritmo atual</div>
            @endif
        </div>

        {{-- ── Não vistas ──────────────────────────────────────────────────────────────
             Quantas PARTES na linha de baixo, e não quantos processos: 12 movimentações
             concentradas num cliente e 12 espalhadas por 12 clientes são dias de trabalho
             diferentes. --}}
        <div class="px-3 py-2" style="background-color: var(--ui-surface-muted)">
            <div class="text-base font-bold tabular-nums leading-none"
                 style="color: {{ $totaisTopo['nao_vistas'] > 0 ? 'var(--ui-tint-amber-text)' : 'var(--ui-action)' }}">
                {{ $totaisTopo['nao_vistas'] }}
            </div>
            <div class="text-[11px] text-gray-600 mt-0.5 leading-tight">não vistas</div>
            @if($partesComNovidade > 0)
                <div class="text-[10px] text-gray-400 mt-0.5 leading-tight">em {{ $partesComNovidade }} {{ $partesComNovidade === 1 ? 'parte' : 'partes' }}</div>
            @endif
        </div>

        {{-- ── Saldo ───────────────────────────────────────────────────────────────────
             O alerta diz a CONSEQUÊNCIA, não o estado: "saldo baixo" não conta o que se perde, e o
             que se perde aqui é o monitoramento pausando em produto de prazo. --}}
        <div class="px-3 py-2" style="background-color: var(--ui-surface-muted)">
            <div class="text-base font-bold tabular-nums leading-none"
                 style="color: {{ $saldoCurto ? 'var(--ui-tint-amber-text)' : 'var(--ui-action)' }}">{{ \App\Support\Dinheiro::brl($saldo) }}</div>
            <div class="text-[11px] text-gray-600 mt-0.5 leading-tight">de saldo</div>
            @if($saldoCurto)
                <div class="text-[10px] mt-0.5 leading-tight" style="color: var(--ui-tint-amber-text)">não cobre o próximo mês</div>
            @endif
        </div>

        {{-- ── Acervo ──────────────────────────────────────────────────────────────────
             Última célula e a única navegável: esta tela não é o acervo (teto fixo por bloco, sem
             filtro e sem paginação), então a porta fica no fim da faixa. No celular a grade é de 2
             colunas e sobraria meia linha vazia — ela ocupa a linha inteira. --}}
        <a href="{{ route('app.processos.acervo') }}" data-link
           class="px-3 py-2 block col-span-2 sm:col-span-1 hover:bg-white transition-colors"
           style="background-color: var(--ui-surface-muted)">
            <div class="text-base font-bold tabular-nums leading-none" style="color: var(--ui-action)">{{ $totalAcervo }}</div>
            <div class="text-[11px] text-gray-600 mt-0.5 leading-tight">no acervo</div>
            <div class="text-[10px] text-gray-400 mt-0.5 underline leading-tight">ver todos</div>
        </a>
    </div>

    {{-- ═══ BLOCO 1: o que precisa de você ═══
         O sinal de atenção é um FILETE na borda esquerda, não uma moldura âmbar em volta de tudo.
         A moldura envolvia também a oferta comercial e a nota de rodapé — partes que não são
         alerta —, e o creme #fffbeb sobre o cinza da página lê como post-it colado no card em vez
         de urgência. Filete é o mesmo recurso que a linha do acervo já usa, e deixa o quente livre
         para o que varia: o estado de cada prazo.

         Cada sub-bloco só aparece se tiver conteúdo — moldura de alarme vazia ensina a ignorar. --}}
    <div class="border border-gray-300 rounded overflow-hidden mb-4 {{ $temAcao ? 'border-l-4' : '' }}"
         @if($temAcao) style="border-left-color: var(--ui-tint-amber-text)" @endif>
        <div class="bg-gray-50 px-4 py-2 border-b border-gray-200 flex items-center justify-between gap-2">
            <span class="text-[10px] font-semibold uppercase tracking-widest"
                  style="color: {{ $temAcao ? 'var(--ui-tint-amber-text)' : 'var(--ui-text-muted)' }}">
                Precisa de você
            </span>
        </div>

        @if(! $temAcao)
            <div class="bg-white px-4 py-8 text-center">
                <p class="text-sm font-semibold text-gray-900">Nada exige sua atenção agora</p>
                <p class="text-xs text-gray-500 mt-1">
                    Nenhum prazo em curso, nenhuma movimentação por ler e nenhum processo
                    movimentado fora do monitoramento.
                </p>
            </div>
        @endif

        {{-- ── Pausa: primeiro de todos ─────────────────────────────────────────────────
             Processo pausado continua na lista com cara de coberto, e o tribunal não está sendo
             relido. Silêncio indistinguível de "nada aconteceu" é o defeito mais caro do produto,
             por isso é vermelho crítico e não âmbar. --}}
        @if($pausados > 0)
            <div class="bg-white px-4 py-3 border-b border-gray-200 flex items-start justify-between gap-3 flex-wrap">
                <div class="min-w-0">
                    <p class="text-sm font-semibold" style="color: var(--ui-tint-red-text)">
                        {{ $pausados }} {{ $pausados === 1 ? 'processo monitorado está PAUSADO' : 'processos monitorados estão PAUSADOS' }}
                    </p>
                    <p class="text-xs text-gray-600 mt-0.5">
                        Enquanto a pausa durar, o tribunal não é relido e movimentação nova não
                        chega — nem por e-mail, nem nesta tela.
                    </p>
                </div>
                <a href="{{ route('app.processos.acervo', ['filtro' => 'monitorados', 'modo' => 'lista']) }}" data-link
                   class="shrink-0 inline-flex items-center rounded text-white text-sm font-semibold px-4 py-2 hover:opacity-90"
                   style="background-color: #b91c1c">
                    Ver quais
                </a>
            </div>
        @endif

        {{-- ── Prazos ───────────────────────────────────────────────────────────────────
             Só de processo COBERTO. Em processo sem assinatura a data do prazo é exatamente o que
             a trava comercial esconde (mesma regra de `_linha-processo`); esses entram no bloco da
             oferta, logo abaixo, e continuam visíveis com ressalva na agenda completa. --}}
        @if($agenda['itens']->isNotEmpty())
            <div class="bg-white border-b border-gray-200">
                <div class="px-4 py-2 flex items-center justify-between gap-2 border-b border-gray-100">
                    {{-- "Prazos em aberto", e não "Prazos e audiências": este é o recorte da
                         carteira COBERTA, não a agenda inteira — repetir o rótulo do item de menu
                         que leva a `/app/prazos` faria os dois prometerem o mesmo conteúdo.

                         Cinza como o rótulo do bloco irmão ("Movimentações que você ainda não
                         viu"): eles são lidos na mesma varredura, e um título âmbar sobre linhas
                         que JÁ carregam vermelho/âmbar empilhava três quentes na mesma altura. --}}
                    <span class="text-[11px] font-bold uppercase tracking-wide text-gray-600">
                        Prazos em aberto
                    </span>
                    <a href="{{ route('app.prazos') }}" data-link
                       class="text-[11px] text-gray-500 hover:text-gray-900 hover:underline">
                        Agenda completa{{ $agenda['total'] > $agenda['itens']->count() ? ' ('.$agenda['total'].')' : '' }} &rarr;
                    </a>
                </div>

                {{-- Linha COMPACTA, não o `_prazo-linha` da agenda: lá cada item ocupa ~90px (coluna
                     de data, selo, parte, número com botão de cópia e ressalva), o que aqui viraria
                     500px de uma tela que ainda tem outros três blocos. Mesma fonte de dados
                     (`AgendaPrazos`), densidade diferente — como o modo compacto do acervo. --}}
                <ul class="divide-y divide-gray-100">
                    @foreach($agenda['itens'] as $item)
                        @php
                            $emCurso = (bool) ($item['em_curso'] ?? false);
                            $dias = (int) ($item['dias'] ?? 0);
                            $audiencia = ($item['tipo'] ?? '') === 'audiencia';

                            /**
                             * Rótulo e cor vêm do controller via `PrazoRelativo` — a MESMA fonte
                             * que a linha do acervo usa. Audiência mantém o roxo próprio: ela é
                             * data marcada pelo tribunal, não contagem que corre.
                             */
                            $cor = $audiencia ? $item['cor'] : ($item['cor'] ?? '#b45309');
                            $quando = $item['rotulo'] ?? '';
                        @endphp
                        {{-- `data-prazo-painel` não é enfeite de teste: é o único jeito de contar
                             as linhas deste bloco sem casar contra texto que também vive em
                             `title=` de outras partes da tela (foi o que fez a primeira asserção
                             de deduplicação medir 3 onde havia 1).

                             O estado é dito pela COR DO TEXTO da distância, não por um filete na
                             linha: o card já tem a barra âmbar na mesma borda, e duas barras
                             verticais coladas viram ruído em vez de sinal. (A primeira tentativa
                             usou `border-l-[3px]` e não pintou nada — classe arbitrária inédita
                             não sai no CSS buildado, e falha em silêncio.) --}}
                        <li class="px-4 py-2.5 flex items-baseline gap-2.5 flex-wrap"
                            data-prazo-painel="{{ $item['processo_id'] }}">
                            {{-- A distância vem primeiro e colorida — é a leitura de um relance.
                                 A data completa fica ao lado, em mono: "há 5 dias" responde a
                                 urgência, "05/08/2026" é o que o advogado confere e conta. --}}
                            <span class="shrink-0 text-[12px] font-bold" style="color: {{ $cor }}">
                                {{ $audiencia ? 'Audiência' : $quando }}
                            </span>
                            <span class="shrink-0 text-[11px] font-mono text-gray-500">
                                {{ $item['data']->format('d/m/Y') }}
                            </span>

                            {{-- Navy: é o alvo de clique da linha, e em preto não se distinguia do
                                 texto morto ao lado. Design system usa #1e4679 para o que se aciona. --}}
                            <a href="{{ route('app.processos.show', $item['processo_id']) }}" data-link
                               class="text-[13px] font-semibold hover:underline" style="color: var(--ui-action)">
                                {{ $item['parte'] }}
                            </a>

                            {{-- Só o que MUDA de linha para linha. Em prazo, `acao` é sempre "Prazo
                                 começa a correr" (o selo já disse) e o que varia é a via da
                                 intimação — DJE ou decurso da leitura no portal —, que é o que
                                 explica a data. Em audiência é o contrário: o tipo dela é o dado. --}}
                            <span class="text-[12px] text-gray-500 min-w-0 line-clamp-1">
                                {{ $audiencia
                                    ? trim(implode(' · ', array_filter([$item['acao'] ?? null, $item['detalhe'] ?? null])))
                                    : ($item['detalhe'] ?? '') }}
                            </span>

                            <span class="ml-auto shrink-0 font-mono text-[11px] text-gray-400">
                                {{ $item['processo'] }}
                            </span>
                        </li>
                    @endforeach
                </ul>
            </div>
        @endif

        {{-- ── Movimentações não lidas ─────────────────────────────────────────────────
             Só de processo monitorado: em processo sem assinatura o teor está travado, e imprimi-lo
             aqui anularia a trava que o acervo e a linha do tempo sustentam. --}}
        @if($naoVistas->isNotEmpty())
            <div class="bg-white border-b border-gray-200">
                <div class="px-4 py-2 flex items-center justify-between gap-2 border-b border-gray-100">
                    <span class="text-[11px] font-bold uppercase tracking-wide text-gray-600">
                        Movimentações que você ainda não viu
                    </span>
                    <a href="{{ route('app.processos.acervo', ['filtro' => 'movimentados', 'modo' => 'lista']) }}" data-link
                       class="text-[11px] text-gray-500 hover:text-gray-900 hover:underline">
                        Ver no acervo &rarr;
                    </a>
                </div>

                <ul class="divide-y divide-gray-100">
                    @foreach($naoVistas as $mov)
                        <li class="px-4 py-2 flex items-baseline gap-2.5">
                            <span class="shrink-0 text-[10px] font-mono text-gray-400">
                                {{ $mov->data?->format('d/m/Y') }}
                            </span>
                            {{-- O ponto diz o tipo sem gastar um badge — mesmas cores da linha do
                                 tempo, resolvidas pela mesma fonte. --}}
                            <span class="shrink-0 rounded-full self-center" aria-hidden="true"
                                  style="width:5px;height:5px;background-color: {{ \App\Services\Monitoramento\LinhaDoTempoProcesso::GRUPOS[match($mov->tier ?? '') { 'CRITICO' => 'prazo', 'RUIDO' => 'interno', default => 'andamento' }]['cor'] }}"></span>

                            @php $semParte = ! $mov->processo?->nomeDaParte(); @endphp
                            <a href="{{ route('app.processos.show', $mov->processo_id) }}" data-link
                               class="text-[13px] font-semibold hover:underline shrink-0 {{ $semParte ? 'text-gray-400 italic font-normal' : '' }}"
                               @if(! $semParte) style="color: var(--ui-action)" @endif>
                                {{ $mov->processo?->nomeDaParte() ?: 'Sem cliente vinculado' }}
                            </a>

                            {{-- O TEOR, não o `rotulo`: o rótulo é a chave de classificação
                                 (minúscula, sem acento, cortada em 150) e não foi feito para ser
                                 lido — é o mesmo motivo pelo qual a agenda não o usa. --}}
                            <span class="text-[12px] text-gray-600 min-w-0 line-clamp-1" title="{{ $mov->texto }}">
                                {{ $mov->texto }}
                            </span>

                            <span class="ml-auto shrink-0 font-mono text-[11px] text-gray-400">
                                {{ $mov->processo?->numero_formatado ?: $mov->processo?->numero_cnj }}
                            </span>
                        </li>
                    @endforeach
                </ul>
            </div>
        @endif

        {{-- ── Oferta: movimentou e ninguém está acompanhando ───────────────────────────
             O mesmo conjunto que o banner do acervo mostra (`somenteTravados`), aqui com a quebra
             POR PARTE: o total sozinho ("3 processos") não diz se é um cliente ou três, e é isso
             que decide se o advogado assina agora ou depois. O botão não assina nada — leva ao
             recorte com a seleção pré-marcada, e o total só aparece na barra do rodapé do acervo,
             onde ele desmarca antes de confirmar. --}}
        @if($travados > 0)
            <div class="bg-white px-4 py-3 border-b border-gray-200">
                <div class="flex items-start justify-between gap-3 flex-wrap">
                    <div class="min-w-0">
                        <p class="text-sm font-semibold text-gray-900">
                            {{ $travados.($travados === 1 ? ' processo movimentou' : ' processos movimentaram').' e você não está acompanhando' }}
                        </p>
                        <p class="text-xs text-gray-600 mt-0.5">
                            Movimentação nova depois da descoberta. Assine para ver o que aconteceu e
                            ser avisado das próximas — {{ \App\Support\Dinheiro::brl($precoVarredura) }} por verificação.
                        </p>
                    </div>

                    <a href="{{ route('app.processos.acervo', ['filtro' => 'travados', 'modo' => 'lista']) }}"
                       data-link data-marcar-travados
                       class="shrink-0 inline-flex items-center rounded text-white text-sm font-semibold px-4 py-2 hover:opacity-90"
                       style="background-color: #b45309">
                        Ver e selecionar {{ $travados === 1 ? 'o processo' : 'os '.$travados }}
                    </a>
                </div>

                @if(count($gruposTravados) > 0)
                    {{-- ── QUEBRA POR PARTE ──────────────────────────────────────────────────────
                         🔴 Estes chips eram `bg-white` com borda `#fde68a` DENTRO de um bloco
                         branco: caixa branca sobre branca, separada por um fio pálido que sumia, e
                         o número do lado solto parecia erro de digitação em vez de contagem.

                         Agora são pílulas âmbar de verdade — o mesmo tom do bloco que as contém,
                         que é onde o produto sinaliza atenção. O nome carrega o peso e a contagem
                         vira um selo sólido: dois papéis distintos, em vez de dois textos colados.

                         ⚠️ Frase antes dos chips: sem ela, uma fileira de nomes logo abaixo de "1
                         processo movimentou" parecia lista de processos, não recorte por cliente. --}}
                    <p class="text-[11px] text-gray-500 mt-2.5 mb-1.5">
                        {{ count($gruposTravados) === 1 ? 'A parte envolvida' : 'As partes envolvidas' }} &mdash;
                        clique para filtrar o acervo
                    </p>
                    <div class="flex items-center gap-1.5 flex-wrap">
                        @foreach($gruposTravados as $grupo)
                            <a href="{{ route('app.processos.acervo', array_filter(['filtro' => 'travados', 'modo' => 'lista', 'alvo' => $grupo['chave']])) }}"
                               data-link
                               class="inline-flex items-center gap-2 pl-2.5 pr-1.5 py-1 rounded-full text-[11px] transition-opacity hover:opacity-80"
                               style="background-color: var(--ui-tint-amber-bg); border: 1px solid var(--ui-tint-red-border); color: var(--ui-tint-amber-text)"
                               title="Ver os processos de {{ $grupo['nome'] }} que movimentaram sem monitoramento">
                                <span class="font-semibold truncate" style="max-width: 220px">{{ $grupo['nome'] }}</span>
                                <span class="inline-flex items-center justify-center rounded-full font-bold text-white"
                                      style="min-width:17px;height:17px;padding:0 4px;background-color:#b45309;font-size:10px">
                                    {{ $grupo['travados'] }}
                                </span>
                            </a>
                        @endforeach
                    </div>
                @endif
            </div>
        @endif

        {{-- Prazo de processo descoberto e não assinado existe e o produto não finge o contrário —
             mas ele NÃO vira chamariz aqui, porque a data é o que a assinatura vende. Uma linha
             discreta com o caminho para a agenda, que já mostra esses itens com a ressalva de
             cobertura. --}}
        @if($agenda['descobertos'] > 0)
            <div class="bg-white px-4 py-2 border-b border-gray-200">
                <p class="text-[11px] text-gray-500">
                    Há {{ $agenda['descobertos'] }}
                    {{ $agenda['descobertos'] === 1 ? 'compromisso' : 'compromissos' }} em processos
                    fora do monitoramento — como ninguém relê o tribunal neles, a agenda deles está
                    congelada na data em que foram buscados.
                    <a href="{{ route('app.prazos') }}" data-link class="text-gray-600 hover:text-gray-900 hover:underline">Ver na agenda</a>
                </p>
            </div>
        @endif
    </div>

    {{-- ═══ BLOCO 2: a carteira paga ═══
         Usa o MESMO partial da lista do acervo: o painel mostra um recorte daquela lista, e markup
         próprio faria o badge de prazo, o contador de novidade e o cadeado divergirem entre as duas
         telas. Teto fixo (`ProcessosController::MONITORADOS_NO_PAINEL`) — quem tem carteira maior
         vai para o acervo, que é a tela com filtro, ordenação e paginação. --}}
    <div class="border border-gray-300 rounded overflow-hidden mb-4">
        <div class="bg-gray-50 px-4 py-2 border-b border-gray-200 flex items-center justify-between gap-2">
            <span class="text-[10px] font-semibold uppercase tracking-widest" style="color: var(--ui-action)">
                Em monitoramento
            </span>
            <span class="text-[10px] font-semibold text-gray-400 bg-gray-200 px-2 py-0.5 rounded">
                {{ $totaisTopo['monitorados'] }}
            </span>
        </div>

        @if($monitorados->isEmpty())
            <div class="bg-white px-4 py-10 text-center">
                <p class="text-sm font-semibold text-gray-900">
                    {{ $totalAcervo === 0 ? 'Nenhum processo ainda' : 'Nenhum processo em monitoramento' }}
                </p>
                <p class="text-xs text-gray-500 mt-1 max-w-md mx-auto leading-relaxed">
                    @if($totalAcervo === 0)
                        Cole o número CNJ de um processo para começar a monitorá-lo, ou busque pelo
                        CPF/CNPJ da parte para o tribunal listar o que existe. Verificamos todo dia e
                        avisamos por e-mail quando houver movimentação.
                    @else
                        Você tem {{ $totalAcervo }} {{ $totalAcervo === 1 ? 'processo conhecido' : 'processos conhecidos' }},
                        mas nenhum está sendo relido no tribunal — movimentação nova não chega.
                        Escolha no acervo quais acompanhar.
                    @endif
                </p>
                @if($totalAcervo > 0)
                    <a href="{{ route('app.processos.acervo') }}" data-link
                       class="auth-control mt-3 inline-flex items-center rounded text-white font-medium hover:opacity-90"
                       style="background-color: var(--ui-action)">
                        Abrir o acervo
                    </a>
                @endif
            </div>
        @else
            @include('autenticado.processos._lista-processos', [
                'processos' => $monitorados,
                'ultimas' => $ultimas,
                'prazos' => $prazos,
                'verificadoRef' => $verificadoRef ?? null,
                'densidade' => $densidade ?? 'detalhado',
                'areasDisponiveis' => [],
                // O bloco já se chama "Em monitoramento" — repetir o selo verde em cada cartão
                // é dizer a mesma coisa 6 vezes.
                'ocultarMonitorado' => true,
            ])

            @if($totaisTopo['monitorados'] > $monitorados->count())
                {{-- Mesmo cinza da bandeja de cartões acima: um rodapé mais claro logo depois
                     dela leria como outro bloco, e ele é o fim DESTA lista. --}}
                <div class="px-4 pb-3 pt-1 text-center" style="background-color: var(--ui-canvas)">
                    <a href="{{ route('app.processos.acervo', ['filtro' => 'monitorados', 'modo' => 'lista']) }}" data-link
                       class="text-[12px] text-gray-600 hover:text-gray-900 hover:underline">
                        Ver os {{ $totaisTopo['monitorados'] }} monitorados no acervo &rarr;
                    </a>
                </div>
            @endif
        @endif
    </div>

    {{-- ═══ BLOCO 3: comércio e porta do acervo ═══
         Desceu para o rodapé de propósito: no topo disputava atenção com prazo correndo, e nada
         aqui é mais urgente que perder um prazo.

         A faixa de VOLUME que ocupava este espaço morreu em 2026-08-18 junto com a mensalidade —
         o preço é R$ 0,60 por verificação para qualquer carteira. Não recriar o incentivo de
         "faltam N processos para o preço cair": não existe preço para onde cair. --}}
    <div class="border border-gray-300 rounded bg-white p-4 flex items-center justify-between gap-3 flex-wrap">
        <div class="min-w-0">
            @if($totaisTopo['monitorados'] > 0)
                <p class="text-sm text-gray-700">
                    Você paga por verificação: <strong>{{ \App\Support\Dinheiro::brl($precoVarredura) }}</strong>
                    cada vez que lemos um processo no tribunal. Processo parado é verificado com menos
                    frequência, e a conta cai junto — sem você mexer em nada.
                </p>
            @else
                <p class="text-sm text-gray-700">
                    Tudo que já conhecemos do seu escritório — monitorado ou não — fica no acervo,
                    com busca por número, por classe e por cliente.
                </p>
            @endif
        </div>

        <a href="{{ route('app.processos.acervo') }}" data-link
           class="shrink-0 filtro-acao text-white hover:opacity-90 rounded text-sm font-medium px-4 py-2"
           style="background-color: var(--ui-action)">
            Abrir o acervo ({{ $totalAcervo }})
        </a>
    </div>
</div>

@include('autenticado.processos._modais')
{{-- ⚠️ Este modal ficou SEM GATILHO nesta tela: "Parar de monitorar" saiu das linhas e
     passou a viver só na tela do processo, onde a decisão é tomada com o número na frente e o
     modal explica o que se perde. O include fica porque `processos.js` ainda liga o handler por
     delegação — e um `data-desmonitorar` que volte a existir aqui continuaria funcionando em vez
     de cair no `confirm()` nativo. Remover o include seria trocar um diálogo explicativo por um
     "OK/Cancelar" na primeira vez que alguém reintroduzisse o botão. --}}
@include('autenticado.processos._modal-parar-monitoramento')
</div>

{{-- A reinicialização em navegação SPA vem do mapa `_spaScriptInitializers` em
     resources/js/spa.js (`/js/processos.js` → `initProcessosPage`), não de script inline: aquele
     mapa é uma const de módulo, e empurrar para um `window._spaScriptInitializers` criava um array
     paralelo que o SPA nunca lê. --}}
{{-- `?v=` com o mtime: /js/ não passa pelo Vite e o navegador servia a versão antiga do
     cache depois do deploy. O spa.js normaliza o src pelo PATHNAME, então a query não
     mexe na chave de `_spaScriptInitializers`. --}}
<script src="{{ asset('js/processos.js') }}?v={{ filemtime(public_path('js/processos.js')) }}"></script>
