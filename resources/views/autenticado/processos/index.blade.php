<x-abas-produto familia="processos" atual="monitorados" />
@php
    /**
     * Painel do monitoramento processual.
     *
     * A busca central abre a tela. Abaixo dela, preservar os sinais que EXIGEM AÇÃO: prazo correndo,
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
    // "mês" no Gratuito (mensalidade por processo, 2026-10-08); "verificação" nos demais.
    $unidadeVarredura = $unidadeVarredura ?? app(\App\Services\Monitoramento\PrecoMonitoramento::class)->unidadeDe(auth()->user());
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
    <div class="w-full px-4 sm:px-6 lg:px-8 py-4 sm:py-8 processos-painel" id="processos-page">


    <section class="processos-entrada" aria-labelledby="processos-titulo">
        <p class="processos-sobretitulo">PROCESSOS</p>
        <h1 id="processos-titulo">Qual processo você quer encontrar?</h1>
        <div class="processos-busca" data-oab-liberado="{{ \App\Support\MonitoramentoOab::liberado() ? '1' : '0' }}">
            <label class="sr-only" for="input-buscar-processos">CPF, CNPJ, CNJ ou OAB</label>
            <div class="processos-busca__campo">
                <svg viewBox="0 0 24 24" width="22" height="22" fill="none" stroke="currentColor" stroke-width="1.7" aria-hidden="true"><circle cx="10.5" cy="10.5" r="6.5"/><path d="m16 16 5 5"/></svg>
                <input id="input-buscar-processos" type="text" autocomplete="off" placeholder="CPF, CNPJ, CNJ ou OAB" aria-describedby="reconhecido-buscar-processos">
            </div>
            <button type="button" id="btn-continuar-buscar-processos" disabled>Continuar</button>
        </div>
        <p id="reconhecido-buscar-processos" class="processos-busca__ajuda" aria-live="polite">Identificamos o tipo de busca automaticamente.</p>
        <button type="button" id="link-lote-cnj" class="text-sm hover:underline"
                style="color: var(--ui-action); min-height: 44px">
            Tem vários números? Colar uma lista
        </button>
        <p id="bloco-oab-buscar-processos" hidden>Revise os estados e tribunais para acompanhar sua OAB.</p>
        <button type="button" class="processos-cobertura" aria-haspopup="dialog" aria-controls="modal-cobertura-busca-processos" onclick="coberturaModal('modal-cobertura-busca-processos', true)">
            <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" aria-hidden="true"><circle cx="12" cy="12" r="9"/><path d="M3 12h18M12 3a18 18 0 0 1 0 18 18 18 0 0 1 0-18Z"/></svg>
            Ver tribunais e cobertura
            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="m9 5 7 7-7 7"/></svg>
        </button>
        <x-processos.acoes-cabecalho :fontes-busca="$fontesBusca" :inline="true" />
    </section>

    <nav class="processos-atalhos" aria-label="Acessos de processos">
        @foreach([
            ['Meu acervo', 'Processos já consultados', route('app.processos.acervo'), 'M3 7h7l2-3h9v16H3z'],
            ['Monitoramentos', 'Acompanhe seus processos', '#processos-monitoramentos', 'M6 17V10a6 6 0 0 1 12 0v7l2 2H4z M10 22h4'],
            ['Prazos', 'Veja o que precisa de atenção', route('app.prazos'), 'M4 5h16v16H4z M8 2v6 M16 2v6 M4 11h16'],
            ['Buscas recentes', 'Retome uma consulta', '#processos-recentes', 'M3 11a9 9 0 1 1 2 7 M3 4v7h7 M12 7v6l4 2'],
        ] as [$tituloAtalho, $descricaoAtalho, $destinoAtalho, $iconeAtalho])
            <a href="{{ $destinoAtalho }}" @if(! str_starts_with($destinoAtalho, '#')) data-link @else data-processos-ancora @endif>
                <svg viewBox="0 0 24 24" width="28" height="28" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linejoin="round" aria-hidden="true"><path d="{{ $iconeAtalho }}"/></svg>
                <strong>{{ $tituloAtalho }}</strong><span>{{ $descricaoAtalho }}</span>
            </a>
        @endforeach
    </nav>
    <div class="processos-resumo">{{ $totaisTopo['monitorados'] }} {{ $totaisTopo['monitorados'] === 1 ? 'monitorado' : 'monitorados' }} · {{ $totaisTopo['nao_vistas'] }} {{ $totaisTopo['nao_vistas'] === 1 ? 'movimentação não vista' : 'movimentações não vistas' }}</div>
    @if($saldoCurto)
        <p class="mb-4 text-base" style="color: var(--ui-tint-amber-text)">
            O saldo não cobre o próximo mês estimado de monitoramento.
            <a href="{{ url('/app/saldo') }}" data-link class="font-semibold underline">Adicionar saldo</a>
        </p>
    @endif

    {{-- ═══ BLOCO 1: o que precisa de você ═══
         O sinal de atenção é um FILETE na borda esquerda, não uma moldura âmbar em volta de tudo.
         A moldura envolvia também a oferta comercial e a nota de rodapé — partes que não são
         alerta —, e o creme #fffbeb sobre o cinza da página lê como post-it colado no card em vez
         de urgência. Filete é o mesmo recurso que a linha do acervo já usa, e deixa o quente livre
         para o que varia: o estado de cada prazo.

         Cada sub-bloco só aparece se tiver conteúdo — moldura de alarme vazia ensina a ignorar. --}}
    <div class="processos-atencao border border-gray-300 rounded overflow-hidden mb-4 {{ $temAcao ? 'border-l-4' : '' }}"
         @if($temAcao) style="border-left-color: var(--ui-tint-amber-text)" @endif>
        @if($pausados > 0 || $agenda['itens']->isNotEmpty() || $naoVistas->isNotEmpty())
        <div class="bg-gray-50 px-4 py-2 border-b border-gray-200 flex items-center justify-between gap-2">
            <span class="text-base font-semibold"
                  style="color: {{ $temAcao ? 'var(--ui-tint-amber-text)' : 'var(--ui-text-muted)' }}">
                Precisa de atenção
            </span>
        </div>
        @endif

        @if(! $temAcao)
            <div class="bg-white px-4 py-3">
                <p class="text-base font-semibold text-gray-900">Nada exige sua atenção agora</p>

            </div>
        @endif

        {{-- ── Pausa: primeiro de todos ─────────────────────────────────────────────────
             Processo pausado continua na lista com cara de coberto, e o tribunal não está sendo
             relido. Silêncio indistinguível de "nada aconteceu" é o defeito mais caro do produto,
             por isso é vermelho crítico e não âmbar. --}}
        @if($pausados > 0)
            <div class="bg-white px-4 py-3 border-b border-gray-200 flex items-start justify-between gap-3 flex-wrap">
                <div class="min-w-0">
                    <p class="text-base font-semibold" style="color: var(--ui-tint-red-text)">
                        {{ $pausados }} {{ $pausados === 1 ? 'processo monitorado está PAUSADO' : 'processos monitorados estão PAUSADOS' }}
                    </p>
                    <p class="text-base text-gray-600 mt-0.5">
                        Novas movimentações não serão recebidas durante a pausa.
                    </p>
                </div>
                <a href="{{ route('app.processos.acervo', ['filtro' => 'monitorados', 'modo' => 'lista']) }}" data-link
                   class="shrink-0 inline-flex items-center rounded text-white text-base font-semibold px-4 py-2 hover:opacity-90"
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
                    <span class="text-base font-bold text-gray-600">
                        Prazos em aberto
                    </span>
                    <a href="{{ route('app.prazos') }}" data-link
                       class="text-base text-gray-500 hover:text-gray-900 hover:underline">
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
                            <span class="shrink-0 text-base font-bold" style="color: {{ $cor }}">
                                {{ $audiencia ? 'Audiência' : $quando }}
                            </span>
                            <span class="shrink-0 text-base font-mono text-gray-500">
                                {{ $item['data']->format('d/m/Y') }}
                            </span>

                            {{-- Navy: é o alvo de clique da linha, e em preto não se distinguia do
                                 texto morto ao lado. Design system usa #1e4679 para o que se aciona. --}}
                            <a href="{{ route('app.processos.show', $item['processo_id']) }}" data-link
                               class="text-base font-semibold hover:underline" style="color: var(--ui-action)">
                                {{ $item['parte'] }}
                            </a>

                            {{-- Só o que MUDA de linha para linha. Em prazo, `acao` é sempre "Prazo
                                 começa a correr" (o selo já disse) e o que varia é a via da
                                 intimação — DJE ou decurso da leitura no portal —, que é o que
                                 explica a data. Em audiência é o contrário: o tipo dela é o dado. --}}
                            <span class="text-base text-gray-500 min-w-0 line-clamp-1">
                                {{ $audiencia
                                    ? trim(implode(' · ', array_filter([$item['acao'] ?? null, $item['detalhe'] ?? null])))
                                    : ($item['detalhe'] ?? '') }}
                            </span>

                            <span class="ml-auto shrink-0 font-mono text-base text-gray-500">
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
            <details class="bg-white border-b border-gray-200" open>
                <summary class="px-4 py-3 cursor-pointer text-base font-semibold text-gray-600">
                    Movimentações que você ainda não viu ({{ $totaisTopo['nao_vistas'] }})
                </summary>
                <a href="{{ route('app.processos.acervo', ['filtro' => 'movimentados', 'modo' => 'lista']) }}" data-link
                   class="block px-4 pb-2 text-base text-gray-600 hover:underline">Ver no acervo &rarr;</a>
                <ul class="divide-y divide-gray-100">
                    @foreach($naoVistas as $mov)
                        <li class="px-4 py-2 flex items-baseline gap-2.5 flex-wrap">
                            <span class="shrink-0 text-base font-mono text-gray-500">
                                {{ $mov->data?->format('d/m/Y') }}
                            </span>
                            {{-- O ponto diz o tipo sem gastar um badge — mesmas cores da linha do
                                 tempo, resolvidas pela mesma fonte. --}}
                            <span class="shrink-0 rounded-full self-center" aria-hidden="true"
                                  style="width:5px;height:5px;background-color: {{ \App\Services\Monitoramento\LinhaDoTempoProcesso::GRUPOS[match($mov->tier ?? '') { 'CRITICO' => 'prazo', 'RUIDO' => 'interno', default => 'andamento' }]['cor'] }}"></span>

                            @php $semParte = ! $mov->processo?->nomeDaParte(); @endphp
                            <a href="{{ route('app.processos.show', $mov->processo_id) }}" data-link
                               class="text-base font-semibold hover:underline shrink-0 {{ $semParte ? 'text-gray-400 italic font-normal' : '' }}"
                               @if(! $semParte) style="color: var(--ui-action)" @endif>
                                {{ $mov->processo?->nomeDaParte() ?: 'Sem cliente vinculado' }}
                            </a>

                            {{-- O TEOR, não o `rotulo`: o rótulo é a chave de classificação
                                 (minúscula, sem acento, cortada em 150) e não foi feito para ser
                                 lido — é o mesmo motivo pelo qual a agenda não o usa. --}}
                            <span class="text-base text-gray-600 min-w-0 line-clamp-1" title="{{ $mov->texto }}">
                                {{ $mov->texto }}
                            </span>

                            <span class="ml-auto shrink-0 font-mono text-base text-gray-500">
                                {{ $mov->processo?->numero_formatado ?: $mov->processo?->numero_cnj }}
                            </span>
                        </li>
                    @endforeach
                </ul>
            </details>
        @endif

        @if($travados > 0)
            <a href="{{ route('app.processos.acervo', ['filtro' => 'travados', 'modo' => 'lista']) }}"
               data-link data-marcar-travados
               class="bg-white px-4 py-3 flex items-center justify-between gap-3 flex-wrap hover:bg-gray-50 focus-visible:outline focus-visible:outline-2">
                <span class="text-base text-gray-600">
                    {{ $travados }} {{ $travados === 1 ? 'processo com novidades fora do monitoramento' : 'processos com novidades fora do monitoramento' }}
                </span>
                <span class="text-base font-semibold" style="color: var(--ui-action)">
                    Ver no acervo &rarr;
                </span>
            </a>
        @endif
    </div>


    {{-- ═══ BLOCO 2: a carteira paga ═══
         Usa o MESMO partial da lista do acervo: o painel mostra um recorte daquela lista, e markup
         próprio faria o badge de prazo, o contador de novidade e o cadeado divergirem entre as duas
         telas. Teto fixo (`ProcessosController::MONITORADOS_NO_PAINEL`) — quem tem carteira maior
         vai para o acervo, que é a tela com filtro, ordenação e paginação. --}}
    <div id="processos-monitoramentos" tabindex="-1" class="border border-gray-300 rounded overflow-hidden mb-4">
        <div class="bg-gray-50 px-4 py-2 border-b border-gray-200 flex items-center justify-between gap-2">
            <span class="text-base font-semibold" style="color: var(--ui-action)">
                Em monitoramento
            </span>
            <span class="text-base font-semibold text-gray-600 px-2 py-0.5 rounded" style="background-color: var(--ui-surface-strong)">
                {{ $totaisTopo['monitorados'] }}
            </span>
        </div>

        @if($monitorados->isEmpty())
            <div class="bg-white px-4 py-10 text-center">
                <p class="text-base font-semibold text-gray-900">
                    {{ $totalAcervo === 0 ? 'Nenhum processo ainda' : 'Nenhum processo em monitoramento' }}
                </p>
                <p class="text-base text-gray-500 mt-1 max-w-md mx-auto leading-relaxed">
                    @if($totalAcervo === 0)
                        Busque pelo número CNJ ou CPF/CNPJ para começar.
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
                'densidade' => 'compacto',
                'areasDisponiveis' => [],
                // O bloco já se chama "Em monitoramento" — repetir o selo verde em cada cartão
                // é dizer a mesma coisa 6 vezes.
                'ocultarMonitorado' => true,
                'leituraFoco' => true,
            ])

            @if($totaisTopo['monitorados'] > $monitorados->count())
                {{-- Mesmo cinza da bandeja de cartões acima: um rodapé mais claro logo depois
                     dela leria como outro bloco, e ele é o fim DESTA lista. --}}
                <div class="px-4 pb-3 pt-1 text-center" style="background-color: var(--ui-canvas)">
                    <a href="{{ route('app.processos.acervo', ['filtro' => 'monitorados', 'modo' => 'lista']) }}" data-link
                       class="text-base text-gray-600 hover:text-gray-900 hover:underline">
                        Ver os {{ $totaisTopo['monitorados'] }} monitorados no acervo &rarr;
                    </a>
                </div>
            @endif
        @endif
    </div>

    <section id="processos-recentes" class="processos-recentes" tabindex="-1" aria-labelledby="processos-recentes-titulo">
        <h2 id="processos-recentes-titulo">Buscas recentes</h2>
        @forelse(($buscasRecentes ?? collect()) as $recente)
            <a href="{{ route('app.processos.busca', $recente->id) }}" data-link>
                <span><strong>{{ $recente->titulo_busca }}</strong><span>{{ count($recente->fontes_selecionadas ?? []) }} fontes/graus · {{ $recente->created_at->format('d/m/Y H:i') }}</span></span>
                <span>{{ in_array($recente->status, ['pendente', 'processando'], true) ? 'Em andamento' : ($recente->status === 'erro' ? 'Consultar desfecho' : 'Ver resultados') }} →</span>
            </a>
        @empty
            <p>Suas consultas processuais aparecerão aqui para você retomar.</p>
        @endforelse
    </section>


    <details class="border border-gray-300 rounded bg-white text-base text-gray-600">
        <summary class="px-4 py-3 cursor-pointer font-semibold">Custos e saldo</summary>
        <div class="px-4 pb-4 space-y-2">
            <p>Monitoramento nos últimos 30 dias: <strong>{{ \App\Support\Dinheiro::brl($gastoMonitoramento30 ?? 0) }}</strong></p>
            @if($totaisTopo['monitorados'] > 0)
                <p>Estimativa no ritmo atual: {{ \App\Support\Dinheiro::brl($mensalEstimado ?? 0) }}/mês.</p>
            @endif
            <p>Saldo disponível: {{ \App\Support\Dinheiro::brl($saldo) }}.</p>
            <button type="button" onclick="coberturaModal('modal-cobertura-processos', true)" class="underline hover:text-gray-900">
                Ver preço por tribunal
            </button>
        </div>
    </details>
</div>

@include('autenticado.processos._modais')
{{-- ⚠️ Este modal ficou SEM GATILHO nesta tela: "Parar de monitorar" saiu das linhas e
     passou a viver só na tela do processo, onde a decisão é tomada com o número na frente e o
     modal explica o que se perde. O include fica porque `processos.js` ainda liga o handler por
     delegação — e um `data-desmonitorar` que volte a existir aqui continuaria funcionando em vez
     de cair no `confirm()` nativo. Remover o include seria trocar um diálogo explicativo por um
     "OK/Cancelar" na primeira vez que alguém reintroduzisse o botão. --}}
@include('autenticado.processos._modal-parar-monitoramento')
@include('autenticado.processos._modal-confirmar-monitoramento')
</div>

{{-- A reinicialização em navegação SPA vem do mapa `_spaScriptInitializers` em
     resources/js/spa.js (`/js/processos.js` → `initProcessosPage`), não de script inline: aquele
     mapa é uma const de módulo, e empurrar para um `window._spaScriptInitializers` criava um array
     paralelo que o SPA nunca lê. --}}
{{-- `?v=` com o mtime: /js/ não passa pelo Vite e o navegador servia a versão antiga do
     cache depois do deploy. O spa.js normaliza o src pelo PATHNAME, então a query não
     mexe na chave de `_spaScriptInitializers`. --}}
<script src="{{ asset('js/processos.js') }}?v={{ filemtime(public_path('js/processos.js')) }}"></script>
