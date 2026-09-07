@php
    $jsVersion = @filemtime(public_path('js/consulta-lote-detalhe.js')) ?: time();
    $statusLote = $statusLote ?? \App\Models\ConsultaLote::normalizeStatus($lote->status ?? 'pendente');
    $statusMeta = $statusMeta ?? ['label' => 'Pendente', 'hex' => '#9ca3af'];
    $etapasJson = e(json_encode($etapas ?? [], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
    $resultados = $resultados ?? new \Illuminate\Pagination\LengthAwarePaginator(collect(), 0, 20, 1);
    $temResultadosNoLote = $temResultadosNoLote ?? false;
    $tipoAlvosConsultados = $temResultadosNoLote ? $lote->tipoAlvosConsultados() : 'participante';
    $rotulosAlvo = match ($tipoAlvosConsultados) {
        'cliente' => ['singular' => 'Cliente', 'plural' => 'Clientes'],
        // "CNPJ" mentia em lote misto desde que a consulta passou a aceitar CPF.
        'misto' => ['singular' => 'Documento', 'plural' => 'Documentos'],
        default => ['singular' => 'Participante', 'plural' => 'Participantes'],
    };
    $erroCriticoLote = $lote->publicErrorUi([
        'url' => request()->getPathInfo(),
    ]);
@endphp

<div
    class="min-h-screen bg-gray-100"
    id="consulta-lote-detalhe-root"
    data-status="{{ $statusLote }}"
    data-tab-id="{{ $lote->tab_id ?? '' }}"
    data-stream-url="{{ url('/app/consulta/progresso/stream') }}"
    data-status-url="{{ route('app.consulta.lote.status', ['id' => $lote->id]) }}"
    data-resultados-url="{{ route('app.consulta.lote.resultados', ['id' => $lote->id]) }}"
    data-detail-url="{{ request()->fullUrlWithoutQuery(['page_resultados', 'per_page_resultados']) }}"
    data-await-result="{{ $aguardaPersistencia ? '1' : '0' }}"
    data-etapas="{{ $etapasJson }}"
    {{-- Cronômetro conta do início do processamento ATUAL: na reconsulta o lote foi virado p/
         processando (updated_at), não da consulta original (created_at) — senão marcaria horas. --}}
    data-iniciado-em="{{ optional($statusLote === 'processando' ? $lote->updated_at : $lote->created_at)->timestamp }}"
>
    <div class="w-full px-4 sm:px-6 lg:px-8 py-4 sm:py-8">
        <div class="mb-4 sm:mb-6 flex flex-col gap-3 lg:flex-row lg:items-start lg:justify-between">
            <div>
                <a href="/app/consulta/historico" data-link class="inline-flex items-center gap-2 text-sm text-gray-600 hover:text-gray-900 hover:underline mb-3">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 19l-7-7 7-7"></path>
                    </svg>
                    Voltar para histórico
                </a>
                <h1 class="text-xl font-bold text-gray-900">Resultado da consulta</h1>
                <p class="text-sm text-gray-600 mt-1">Veja primeiro o que foi encontrado. Dados técnicos e comprovantes ficam disponíveis no resultado completo.</p>
            </div>
            <div class="flex flex-wrap items-center gap-2">
                {{-- Enquanto ainda não existe resultado navegável, preserva a saída que sempre
                     esteve no cabeçalho. No estado final ela desce para "Próximos passos" e não
                     aparece duplicada. --}}
                @if($statusLote !== 'finalizado' || $aguardaPersistencia)
                    <a href="/app/consultas" data-link
                       class="auth-control inline-flex items-center justify-center gap-2 whitespace-nowrap rounded text-white transition-opacity hover:opacity-90"
                       style="background-color: var(--ui-action)">
                        <svg class="h-4 w-4 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 5v14m-7-7h14" />
                        </svg>
                        <span>Nova consulta</span>
                    </a>
                @endif
                {{-- O badge de status só aparece enquanto o lote NÃO terminou: em lote finalizado ele
                     repetia o que a própria página já mostra (resultados + Exportar). Nos estados
                     Pendente/Processando/Erro é a única indicação no topo — não remover. --}}
                @if($statusLote !== 'finalizado')
                    <span class="whitespace-nowrap px-2 py-0.5 rounded text-sm font-semibold text-white" style="background-color: {{ $statusMeta['hex'] }}">
                        {{ $statusMeta['label'] }}
                    </span>
                @endif
            </div>
        </div>

        @if($statusLote === 'finalizado')
            {{-- Overlay de download (spinner) — compartilhado pelas opções do export --}}
            <x-download-overlay id="download-overlay-lote" texto="Gerando relatório…" />
        @endif

        {{-- Consultas que NÃO se aplicaram a parte dos alvos (matriz de aplicabilidade).
             Cinza, não âmbar: não houve falha nem dinheiro retido — a célula simplesmente não
             existia, e não foi cobrada. O âmbar abaixo é para o que ficou pendurado, que é outra
             coisa. Sem este bloco o lote parcial parecia cheio e a fonte ausente parecia furo:
             o usuário reconsultava e pagava de novo pelo que nunca seria entregue.
             docs/plataforma/camada-consultas/aplicabilidade-por-alvo.md --}}
        @if(!empty($fontesNaoAplicadas))
            <div class="rounded border border-gray-200 mb-4 px-4 py-3" style="background-color:var(--ui-surface-muted)">
                <p class="text-sm font-semibold text-gray-700">Não se aplicaram a todos os alvos — e não foram cobradas</p>
                <ul class="mt-1.5 space-y-1">
                    @foreach($fontesNaoAplicadas as $naoAplicada)
                        <li class="text-sm leading-snug text-gray-600">
                            <strong class="text-gray-800">{{ $naoAplicada['nome'] }}</strong>
                            <span class="text-gray-500">·</span>
                            {{ $naoAplicada['alvos'] }} {{ $naoAplicada['alvos'] === 1 ? 'alvo' : 'alvos' }}
                            @if($naoAplicada['detalhe'])
                                <span class="text-gray-500">·</span> {{ $naoAplicada['detalhe'] }}
                            @endif
                        </li>
                    @endforeach
                </ul>
            </div>
        @endif

        {{-- Consultas penduradas (docs/plataforma/camada-consultas/saude-fontes.md): a origem oficial não respondeu, o
             valor está retido e o sistema retesta sozinho. Sem este aviso o usuário vê a fonte
             faltando, conclui que deu errado e reconsulta — pagando por algo que já vai chegar. --}}
        @if(isset($penduradas) && $penduradas->isNotEmpty())
            <div class="rounded border mb-4 overflow-hidden" style="border-color:var(--ui-tint-amber-border)">
                <div class="px-4 py-3" style="background-color:var(--ui-tint-amber-bg)">
                    <div class="flex items-start gap-2.5">
                        <span class="w-2.5 h-2.5 rounded-full mt-1.5 shrink-0" style="background-color:#b45309"></span>
                        <div class="min-w-0">
                            <p class="text-sm font-semibold text-gray-900">
                                {{ $penduradas->count() === 1
                                    ? 'Uma consulta ainda está sendo obtida'
                                    : $penduradas->count().' consultas ainda estão sendo obtidas' }}
                            </p>
                            <p class="text-sm text-gray-700 mt-1">
                                O órgão oficial não respondeu na hora da consulta. <strong>Você não precisa
                                fazer nada:</strong> vamos tentar de novo automaticamente e avisar por e-mail
                                assim que o resultado estiver aqui. O valor ficou reservado e será
                                <strong>devolvido ao seu saldo</strong> se não conseguirmos obter o resultado.
                            </p>

                            <div class="mt-3 space-y-1.5">
                                @foreach($penduradas as $p)
                                    <div class="flex flex-wrap items-center gap-x-2 gap-y-1 text-sm">
                                        <span class="font-medium text-gray-900">
                                            {{ config("consultas.fonte_nome.{$p->fonte}", $p->fonte) }}
                                        </span>
                                        @if($p->alvo_documento)
                                            <span class="font-mono text-gray-500">{{ $p->alvo_documento }}</span>
                                        @endif
                                        <span class="text-sm font-semibold text-white px-2 py-0.5 rounded"
                                              style="background-color:#b45309">Nova tentativa</span>
                                        @if($p->proximo_reteste_em)
                                            <span class="text-gray-500">
                                                {{ $p->proximo_reteste_em->isPast()
                                                    ? 'a qualquer momento'
                                                    : $p->proximo_reteste_em->locale('pt_BR')->diffForHumans() }}
                                            </span>
                                        @endif
                                        <span class="text-gray-500">·</span>
                                        <span class="text-gray-500">
                                            tentativa {{ $p->tentativas + 1 }} de {{ count((array) config('consultas.saude.backoff_minutos', [])) }}
                                        </span>
                                    </div>
                                @endforeach
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        @endif

        @php
            // A reconsulta reusa o MESMO card de progresso do processamento inicial (padrão do
            // projeto — ver ProgressoAutomacao). Fica oculto até o JS revelar no submit do retry,
            // assim o usuário vê a barra "de verdade" sem perder os resultados já visíveis.
            $temRetryPossivel = $statusLote === 'finalizado' && ! $aguardaPersistencia && ! empty($retryPendentes['alvos'] ?? []);
        @endphp
        @if(in_array($statusLote, ['pendente', 'processando'], true) || $temRetryPossivel)
            <div id="consulta-lote-progresso-card" class="bg-white rounded border border-gray-300 overflow-hidden mb-4{{ $temRetryPossivel ? ' hidden' : '' }}">
                <div class="bg-gray-50 px-4 py-2 border-b border-gray-200 flex items-center justify-between">
                    <span class="text-base font-semibold text-gray-900">Andamento da Consulta</span>
                    <span id="consulta-lote-percent" class="text-sm text-gray-500 font-mono">0%</span>
                </div>
                <div class="p-4">
                    <div class="flex items-center justify-between gap-3 mb-2">
                        <p id="consulta-lote-mensagem" class="text-sm text-gray-700">Iniciando consulta...</p>
                    </div>
                    <div class="w-full h-1.5 rounded-full overflow-hidden" style="background-color: var(--ui-surface-strong)">
                        <div id="consulta-lote-bar" class="h-full" style="background-color: #1f2937; width: 6%; transition: width 350ms ease-out"></div>
                    </div>
                    @include('autenticado.partials.progresso-tempo', [
                        'prefixo' => 'consulta-lote',
                        'dica' => 'consultamos as fontes oficiais em tempo real — alguns órgãos podem levar alguns segundos.',
                    ])
                    <p id="consulta-lote-etapa" class="text-sm text-gray-600 mt-3 hidden"></p>
                    {{-- Aviso de origem lenta: preenchido pelo JS quando a fonte em consulta é
                         marcada em consultas.fontes_lentas. Some sozinho na próxima fonte rápida. --}}
                    <p id="consulta-lote-lento" class="hidden text-sm mt-2 rounded px-2 py-1.5 leading-snug" style="background-color:var(--ui-tint-amber-bg);color:var(--ui-tint-amber-text);"></p>
                    <div id="consulta-lote-steps" class="mt-3 flex flex-wrap gap-2">
                        @foreach(($etapas ?? []) as $etapa)
                            <div class="etapa-item inline-flex items-center gap-1 px-2.5 py-1 rounded-full bg-gray-100 text-sm font-medium text-gray-500" data-etapa="{{ $etapa['numero'] ?? '' }}">
                                <span class="etapa-icon flex items-center justify-center w-3.5 h-3.5">
                                    <svg class="w-3 h-3" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M20 12H4"></path>
                                    </svg>
                                </span>
                                <span>{{ $etapa['label'] ?? ('Etapa '.($etapa['numero'] ?? '?')) }}</span>
                            </div>
                        @endforeach
                    </div>
                    {{-- Checklist por fonte: cresce conforme cada verificação conclui (✓), com a atual
                         em spinner. Mais granular que o strip de etapas (que agrupa fontes). Montada
                         dos campos fonte_nome/indice/total do stream de progresso. --}}
                    <div id="consulta-lote-fontes" class="mt-3 space-y-1 hidden"></div>
                </div>
            </div>

            @unless($temRetryPossivel)
                <div class="bg-white rounded border border-gray-300 p-6 text-center">
                    <p class="text-sm text-gray-500">O resultado consolidado aparecerá aqui assim que o processamento terminar.</p>
                    <p class="text-sm text-gray-500 mt-1">Você pode fechar esta aba e voltar depois pelo histórico sem perder o lote.</p>
                </div>
            @endunless
        @endif

        @if($statusLote === 'erro')
            @include('autenticado.partials.system-critical-error', ['errorUi' => $erroCriticoLote])
        @endif

        @if($statusLote === 'finalizado' && $aguardaPersistencia)
            <div class="bg-white rounded border border-gray-300 p-4 border-l-4 border-l-blue-500">
                <p class="text-sm font-semibold text-gray-600">Aguardando resultado final</p>
                <p class="mt-2 text-sm text-gray-700">A consulta já foi concluída pelo provedor, mas o resultado consolidado ainda não ficou disponível. Esta página continuará verificando automaticamente.</p>
            </div>
        @endif

        @if($statusLote === 'finalizado' && ! $aguardaPersistencia)
            {{-- Envolve o resultado anterior e suas ações num
                 único wrapper: durante a reconsulta o JS esconde isto por completo e mostra só o
                 card de progresso acima — a tela de carregamento fica só o carregamento mesmo. --}}
            <div id="consulta-lote-resultado-anterior">

            @php
                $retryElegiveis = $retryPendentes['elegiveis'] ?? [];
                $retryAlvos = $retryPendentes['alvos'] ?? [];
                $retryPorFonte = (bool) ($retryPendentes['por_fonte'] ?? false);
                $retryDescontoPct = $retryPendentes['desconto_pct_efetivo'] ?? 50;
                $monLevaAlvos = false;
                $monQuery = [];

                if (($reconsultaTudo['modo'] ?? null) === 'fontes') {
                    $monAlvos = collect($reconsultaTudo['participante_ids'])->map(fn ($id) => 'participante:'.$id)
                        ->concat(collect($reconsultaTudo['cliente_ids'])->map(fn ($id) => 'cliente:'.$id));
                    $monLevaAlvos = $monAlvos->count() > 0 && $monAlvos->count() <= 50;
                    $monQuery = ['fonte' => implode(',', $reconsultaTudo['fontes']), 'frequencia' => 'mensal']
                        + ($monLevaAlvos ? ['alvo' => $monAlvos->implode(',')] : []);
                }
            @endphp

            {{-- Uma só barra para as quatro decisões pós-resultado. Antes Exportar/Nova consulta
                 ficavam no cabeçalho e Reconsultar/Monitorar numa faixa de 11px perto do resultado:
                 no desktop pareciam funções de pesos diferentes e, no celular, viravam fragmentos
                 estreitos. Aqui todos seguem o contrato auth-control (40px desktop, 44px mobile),
                 empilham em largura total e têm uma única ação primária. --}}
            <x-proximos-passos
                class="mb-4"
                descricao="Continue com este resultado ou comece uma seleção diferente."
                data-consulta-acoes
            >
                        <a href="/app/consultas" data-link
                           class="auth-control inline-flex w-full items-center justify-center gap-2 whitespace-nowrap rounded text-white transition-opacity hover:opacity-90 xl:w-auto"
                           style="background-color: var(--ui-action)">
                            <svg class="h-4 w-4 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 5v14m-7-7h14" />
                            </svg>
                            <span>Nova consulta</span>
                        </a>

                        @if(($reconsultaTudo['modo'] ?? null) === 'tela')
                            @php
                                $telaMotivo = [
                                    'indisponivel' => 'está fora do ar agora',
                                    'incompativel_tipo' => 'não atende o tipo de documento deste lote',
                                    'incompativel' => 'não atende o tipo de documento deste lote',
                                    'falta_dado' => 'precisa de dados que este lote não guardou',
                                    'sem_entrada' => 'precisa de dados que este lote não guardou',
                                    'fora_de_cobertura' => 'não cobre o município deste alvo',
                                ][$reconsultaTudo['fontes_removidas'][0]['motivo'] ?? ''] ?? 'não pode ser repetida automaticamente';
                            @endphp
                            <a href="{{ $reconsultaTudo['url'] }}" data-link
                               title="{{ implode(' · ', $reconsultaTudo['fontes_nomes']) }} — {{ $telaMotivo }}. A tela de consulta abre com a mesma seleção marcada."
                               class="auth-control inline-flex w-full items-center justify-center gap-2 whitespace-nowrap rounded border bg-white font-medium transition-colors hover:bg-gray-50 xl:w-auto"
                               style="border-color: var(--ui-tint-action-border); color: var(--ui-action)">
                                <svg class="h-4 w-4 shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                    <path d="M21 12a9 9 0 1 1-2.64-6.36" />
                                    <polyline points="21 3 21 9 15 9" />
                                </svg>
                                <span>Consultar novamente</span>
                            </a>
                        @elseif(!empty($reconsultaTudo))
                            <button type="button"
                                onclick="modalPainel('modal-reconsulta-{{ $lote->id }}', true)"
                                class="auth-control inline-flex w-full cursor-pointer items-center justify-center gap-2 whitespace-nowrap rounded border bg-white font-medium transition-colors hover:bg-gray-50 xl:w-auto"
                                style="border-color: var(--ui-tint-action-border); color: var(--ui-action)">
                                <svg class="h-4 w-4 shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                    <path d="M21 12a9 9 0 1 1-2.64-6.36" />
                                    <polyline points="21 3 21 9 15 9" />
                                </svg>
                                <span>Consultar novamente</span>
                            </button>
                        @endif

                        @if(($reconsultaTudo['modo'] ?? null) === 'fontes')
                            <a href="/app/consultas?{{ http_build_query($monQuery) }}" data-link
                               class="auth-control inline-flex w-full items-center justify-center gap-2 whitespace-nowrap rounded border font-medium transition-colors hover:opacity-90 xl:w-auto"
                               style="background-color: var(--ui-tint-action-bg); border-color: var(--ui-tint-action-border); color: var(--ui-action)">
                                <svg class="h-4 w-4 shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                    <path d="M18 8a6 6 0 1 0-12 0c0 7-3 7-3 9h18c0-2-3-2-3-9" />
                                    <path d="M10 21h4" />
                                </svg>
                                <span>{{ $monLevaAlvos ? 'Monitorar esta seleção' : 'Monitorar estas consultas' }}</span>
                            </a>
                        @endif

                        {{-- Ponte para o produto PROCESSUAL. Vizinha do "Monitorar estas consultas" e
                             deliberadamente com outro rótulo: aquele contrata monitoramento de CNPJ
                             (regularidade, certidões); este leva aos PROCESSOS que esta consulta
                             acabou de trazer para o acervo.

                             🔴 É um LINK para `/app/processos/busca/{lote}`, não uma segunda seleção
                             múltipla dentro do card. Aquela tela já sabe recortar exatamente o que
                             ESTE lote trouxe (janela `ultima_vez_visto_em` × `processado_em`) e já tem
                             o "Monitorar selecionados". Duplicar o controle aqui criaria dois lugares
                             para ligar a mesma assinatura — o defeito que já custou a troca de visão
                             da sidebar e o sino de alertas. --}}
                        @if($temProcessual)
                            <a href="{{ route('app.processos.busca', ['loteId' => $lote->id]) }}" data-link
                               title="Abre os processos que esta consulta trouxe, com seleção múltipla para monitorar."
                               class="auth-control inline-flex w-full items-center justify-center gap-2 whitespace-nowrap rounded border bg-white font-medium transition-colors hover:bg-gray-50 xl:w-auto"
                               style="border-color: var(--ui-tint-action-border); color: var(--ui-action)">
                                <svg class="h-4 w-4 shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                    <path d="M12 3v18" />
                                    <path d="M5 7h14" />
                                    <path d="M5 7 2 13h6L5 7Z" />
                                    <path d="M19 7l-3 6h6l-3-6Z" />
                                </svg>
                                <span>Monitorar processos encontrados</span>
                            </a>
                        @endif

                        {{-- Export — padrão canônico x-export-menu (mesmo das telas de BI/Clearance). --}}
                        <x-export-menu id="modal-export-lote" titulo="Exportar consulta"
                                       descricao="Resultado deste lote de consultas — mesmo conteúdo da tela."
                                       overlay="download-overlay-lote"
                                       class="w-full whitespace-nowrap xl:w-auto">
                            {{-- Modelo do relatório — RelatorioPresetRegistry (hoje: contador/advogado/
                                 imobiliária). Pré-selecionado pela visão do usuário (mesma regra da
                                 sidebar), trocável na hora do export. Só o PDF varia hoje (bloco fiscal
                                 EFD some fora de "contador"), mas todo formato já carrega o `preset` na
                                 querystring — modelo novo que precise mudar coluna de planilha não reabre
                                 esta view. --}}
                            <label class="block text-sm text-gray-500 mb-1">Modelo</label>
                            <select id="export-preset-lote" class="w-full text-sm py-2.5 px-3 border border-gray-300 rounded mb-3">
                                @foreach(\App\Support\Reports\RelatorioPresetRegistry::todos() as $presetOpcao)
                                    <option value="{{ $presetOpcao->slug }}" @selected($presetOpcao->slug === \App\Support\Reports\RelatorioPresetRegistry::padraoParaUsuario(auth()->user()))>
                                        {{ $presetOpcao->label }}{{ $presetOpcao->comFiscal ? '' : ' (sem movimentação EFD)' }}
                                    </option>
                                @endforeach
                            </select>
                            @if($lote->hasResultados())
                                <x-export-grupo label="Documento" />
                                <x-export-option format="pdf"
                                    path="/app/consulta/lote/{{ $lote->id }}/baixar" query="formato=pdf"
                                    modalId="modal-export-lote"
                                    overlay="download-overlay-lote"
                                    :extras="['export-preset-lote' => 'preset']"
                                    senha
                                    descricao="Relatório do lote com o parecer por CNPJ — pronto para enviar." />
                            @endif
                            <x-export-grupo label="Planilhas" />
                            @if($lote->hasResultados())
                                <x-export-option format="xlsx"
                                    path="/app/consulta/lote/{{ $lote->id }}/baixar" query="formato=xlsx"
                                    modalId="modal-export-lote"
                                    overlay="download-overlay-lote"
                                    :extras="['export-preset-lote' => 'preset']"
                                    descricao="Relatório completo do lote em planilha." />
                            @endif
                            <x-export-option format="csv"
                                path="/app/consulta/lote/{{ $lote->id }}/baixar" query="formato=csv"
                                modalId="modal-export-lote"
                                overlay="download-overlay-lote"
                                :extras="['export-preset-lote' => 'preset']"
                                descricao="Separador ; com BOM UTF-8 (compatível com Excel)." />
                        </x-export-menu>
            </x-proximos-passos>

            @if(!empty($analise))
                {{-- Lote à la carte cobra POR FONTE com erro; lote de plano cobra o plano por
                     CNPJ. O rótulo tem que dizer o que será cobrado — "2 CNPJ(s)" num lote de
                     fontes escondia que o preço é a soma das fontes, não do carrinho. --}}
                {{-- O resumo agregado saiu para a página abrir diretamente nos resultados. As
                     ações de RECUPERAÇÃO continuam numa faixa própria: não se misturam aos próximos
                     passos normais do resultado. --}}
                @if(!empty($retryAlvos) || !empty($retryPendentes['suporte']))
                <div class="mb-3 flex flex-wrap items-center justify-end gap-2">
                            {{-- Reconsultar (retry ilimitado) e Comunicar com o suporte COEXISTEM: o
                                 suporte aparece quando uma fonte já foi reconsultada ≥1× e ainda falha. --}}
                            @if(!empty($retryAlvos))
                                <button type="button"
                                    id="btn-abrir-retry-{{ $lote->id }}"
                                    onclick="modalPainel('modal-retry-{{ $lote->id }}', true)"
                                    class="cursor-pointer text-sm font-semibold px-3 py-1.5 rounded text-white"
                                    style="background-color: #b45309">
                                    @if($retryPorFonte)
                                        ↻ Reconsultar {{ count($retryElegiveis) }} {{ count($retryElegiveis) === 1 ? 'fonte' : 'fontes' }} com falha — {{ $retryDescontoPct }}% off
                                    @else
                                        ↻ Reconsultar {{ count($retryAlvos) }} CNPJ(s) com falha — plano {{ $retryDescontoPct }}% off
                                    @endif
                                </button>
                            @endif
                            {{-- 🔴 NÃO existe botão "ver por que falhou". Motivo de falha não se
                                 esconde atrás de um clique: ele já é renderizado no card da fonte, em
                                 caixa âmbar com a explicação e a saída (`falha_destacada`, ramo do
                                 `detalhe-blocos`). Um botão aqui abriria um modal para repetir o que
                                 está logo abaixo, na tela — e foi assim que a informação acabou dentro
                                 de um modal que nenhum botão abria (lote #354). --}}
                            @if(!empty($retryPendentes['suporte']))
                                <a href="{{ route('app.suporte.index', ['contexto' => $retryPendentes['suporte']['contexto'], 'mensagem' => $retryPendentes['suporte']['mensagem'], 'url' => route('app.consulta.lote.show', ['id' => $lote->id])]) }}"
                                    data-link
                                    class="text-sm font-semibold px-3 py-1.5 rounded text-white"
                                    style="background-color: #1f2937">
                                    Comunicar com o suporte
                                </a>
                            @endif
                </div>
                @endif

                {{-- 🔴 O modal existe para COMPRAR a reconsulta — monta só quando há o que comprar.
                     Montá-lo por causa de inelegível deixava markup sem porta na tela (nenhum botão
                     o abria) e, quando a porta foi criada, um "Confirmar reconsulta" que o backend
                     recusa com 422. Motivo de falha inelegível vive no CARD da fonte, não aqui. --}}
                @if(!empty($retryPendentes['elegiveis']))
                    <x-modal-painel id="modal-retry-{{ $lote->id }}" titulo="Reconsultar fontes com falha" largura="32rem">
                        <x-slot:corpo>
                            <form id="form-retry-{{ $lote->id }}" class="p-4 space-y-3">
                                @if($retryPorFonte)
                                    {{-- "preço atual da fonte", não "o que você pagou": o unitário é
                                         recalculado no clique (preço/kit vigentes), então prometer o
                                         valor histórico seria falso se o admin mexer na tabela. --}}
                                    <p class="text-sm text-gray-500">Reconsulta <strong>só as fontes que falharam</strong> por instabilidade, cada uma com {{ $retryDescontoPct }}% de desconto sobre o preço atual da fonte. As fontes que já vieram não são cobradas de novo.</p>
                                @else
                                    <p class="text-sm text-gray-500">Reconsulta os CNPJs com fontes que falharam por instabilidade, no plano <strong>{{ $lote->plano?->nome ?? 'da consulta' }}</strong> com {{ $retryDescontoPct }}% de desconto. Reconsultamos apenas as fontes que falharam de cada CNPJ.</p>
                                @endif
                                @foreach($retryPendentes['alvos'] ?? [] as $a)
                                    <div class="flex items-start justify-between gap-2 text-sm border border-gray-100 rounded p-2">
                                        <div class="text-gray-700">
                                            <strong>{{ $a['cnpj'] }}</strong> <span class="text-gray-500">({{ $a['razao'] }})</span>
                                            {{-- Preço por fonte na linha: no lote à la carte o total do CNPJ é
                                                 uma soma, e sem o detalhe o usuário não confere de onde veio. --}}
                                            @if($retryPorFonte && !empty($a['fontes_detalhe']))
                                                <span class="block text-sm text-gray-500 mt-0.5">
                                                    @foreach($a['fontes_detalhe'] as $fd)
                                                        {{ $fd['titulo'] }} ({{ \App\Support\Dinheiro::brl($fd['preco_creditos']) }}){{ $loop->last ? '' : ' · ' }}
                                                    @endforeach
                                                </span>
                                            @else
                                                <span class="block text-sm text-gray-500 mt-0.5">Reconsultaremos: {{ implode(', ', $a['fontes']) }}</span>
                                            @endif
                                        </div>
                                        <span class="text-amber-700 font-medium whitespace-nowrap">{{ \App\Support\Dinheiro::brl($a['valor_reais']) }}</span>
                                    </div>
                                @endforeach
                                @foreach($retryPendentes['inelegiveis'] as $i)
                                    {{-- Pendurada ≠ "tente mais tarde": o valor já está retido e o reteste
                                         automático está rodando. Cobrar de novo seria pagar 2× pelo mesmo dado. --}}
                                    @if(($i['motivo'] ?? null) === 'pendurada')
                                        <div class="flex items-start gap-2 text-sm" style="color: var(--ui-tint-amber-text)">
                                            <span class="inline-flex px-1.5 py-0.5 rounded text-white text-sm shrink-0" style="background-color: #b45309">Retestando sozinho</span>
                                            <span>{{ $i['titulo'] }} — {{ $i['cnpj'] }} <span class="text-gray-500">· sem custo, o valor está retido até entregar</span></span>
                                        </div>
                                    {{-- Repetir GASTARIA na origem (emolumento de cartório). Aqui o texto
                                         vem da própria fonte: tem que dizer que o dinheiro voltou e que
                                         não ficou pedido pela metade, senão o cliente refaz por fora. --}}
                                    @elseif(($i['motivo'] ?? null) === 'nao_idempotente')
                                        <div class="flex items-start gap-2 text-sm" style="color: var(--ui-tint-amber-text)">
                                            <span class="inline-flex px-1.5 py-0.5 rounded text-white text-sm shrink-0" style="background-color: #b45309">Não repetimos sozinho</span>
                                            <span>
                                                {{ $i['titulo'] }} — {{ $i['cnpj'] }}@if(!empty($i['motivo_detalhe'])) <span class="text-gray-500">· {{ $i['motivo_detalhe'] }}</span>@endif
                                                {{-- "Não repetimos SOZINHO" nunca quis dizer "você não pode
                                                     repetir" — o próprio texto da fonte termina em "pode
                                                     pedir de novo quando quiser". Faltava a porta: sem ela
                                                     a regra que protege o cliente de pagar 2× virava um
                                                     beco onde ele não podia fazer nada. Repetir é uma
                                                     COMPRA NOVA (preço cheio, sem desconto de retry), por
                                                     isso sai do fluxo de reconsulta e vai para o de nova
                                                     consulta. --}}
                                                {{-- Mesmo rótulo do botão do cabeçalho: é a MESMA ação (lote
                                                     novo, preço cheio). Nome diferente para o mesmo destino faz
                                                     o usuário procurar duas funções onde existe uma. --}}
                                                @if(!empty($reconsultaTudo))
                                                    <button type="button"
                                                        onclick="modalPainel('modal-retry-{{ $lote->id }}', false); modalPainel('modal-reconsulta-{{ $lote->id }}', true)"
                                                        class="cursor-pointer underline font-semibold"
                                                        style="color: var(--ui-tint-amber-text)">Consultar novamente</button>
                                                @else
                                                    <a href="{{ route('app.consulta.nova') }}" data-link class="underline font-semibold" style="color: var(--ui-tint-amber-text)">Consultar novamente</a>
                                                @endif
                                            </span>
                                        </div>
                                    {{-- "Tente mais tarde" é falso nestes dois: esperar nunca resolve.
                                         Sem o texto certo o usuário reabre o modal em looping. --}}
                                    @elseif(in_array($i['motivo'] ?? null, ['sem_entrada', 'reconsulta_inutil'], true))
                                        <div class="flex items-start gap-2 text-sm text-gray-500">
                                            <span class="inline-flex px-1.5 py-0.5 rounded text-white text-sm shrink-0" style="background-color: #6b7280">Não adianta repetir</span>
                                            <span>{{ $i['titulo'] }} — {{ $i['cnpj'] }} <span class="text-gray-500">· {{ ($i['motivo'] ?? null) === 'sem_entrada' ? 'precisa de dados extras — refaça pela tela de consulta' : 'a origem devolveria o mesmo resultado' }}</span></span>
                                        </div>
                                    @else
                                        <div class="flex items-start gap-2 text-sm text-gray-500">
                                            <span class="inline-flex px-1.5 py-0.5 rounded text-white text-sm shrink-0" style="background-color: #9ca3af">Tente mais tarde</span>
                                            <span>{{ $i['titulo'] }} — {{ $i['cnpj'] }}</span>
                                        </div>
                                    @endif
                                @endforeach
                                @php
                                    $valorRetryReais = (float) $retryPendentes['valor_total_reais'];
                                    $saldoAposReais = (float) $saldoReais - $valorRetryReais;
                                @endphp
                                {{-- 🔴 Rodapé de LEITURA quando não há nada a reconsultar. O modal
                                     passou a abrir também para explicar falha inelegível, e o rodapé
                                     de compra veio junto: "Custo R$ 0,00" e um "Confirmar reconsulta"
                                     que o backend recusa com `422 Nenhum CNPJ elegível` — botão que
                                     só sabia falhar. Sem elegível, o modal informa e a única ação é
                                     fechar; o caminho de repetir está no item, e é compra nova. --}}
                            </form>
                        </x-slot:corpo>

                        {{-- Zona de compromisso: o custo fica COLADO no botão que cobra, e o rodapé
                             não sai da tela por mais que a lista de CNPJs cresça. O `submit` alcança
                             o formulário do corpo por `form=` (são divs irmãs no esqueleto). --}}
                        <x-slot:rodape>
                            @if(empty($retryElegiveis))
                                <x-acoes-modal fechar="modalPainel('modal-retry-{{ $lote->id }}', false)"
                                               rotulo-cancelar="Fechar" class="justify-end" />
                            @else
                                <div class="text-sm text-gray-600 mb-2">
                                    Custo: <strong>{{ \App\Support\Dinheiro::brl($valorRetryReais) }}</strong> · Saldo: {{ \App\Support\Dinheiro::brl($saldoReais) }} <span class="text-gray-500">→</span> <strong style="color: {{ $saldoAposReais < 0 ? 'var(--ui-tint-red-text)' : 'var(--ui-tint-green-text)' }}">{{ \App\Support\Dinheiro::brl($saldoAposReais) }}</strong>
                                </div>
                                <x-acoes-modal fechar="modalPainel('modal-retry-{{ $lote->id }}', false)">
                                    <x-botao-modal tipo="submit" form="form-retry-{{ $lote->id }}"
                                                   style="background-color: #047857">Confirmar reconsulta</x-botao-modal>
                                </x-acoes-modal>
                            @endif
                        </x-slot:rodape>
                    </x-modal-painel>
                    <script>
                    (function () {
                        var form = document.getElementById('form-retry-{{ $lote->id }}');
                        if (!form || form.dataset.bound) return;
                        form.dataset.bound = '1';

                        var abrirBtn = document.getElementById('btn-abrir-retry-{{ $lote->id }}');

                        // Reaproveita o MESMO card "Andamento da Consulta" e o mesmo JS
                        // (consulta-lote-detalhe.js) do processamento inicial, em vez de inventar uma
                        // barra própria — assim a reconsulta mostra a barra/etapas/checklist padrão do
                        // projeto. O resultado anterior fica oculto enquanto reconsulta: a tela de
                        // carregamento deve mostrar só o carregamento (a página recarrega ao concluir).
                        function iniciarAcompanhamentoRetry(tabId) {
                            var root = document.getElementById('consulta-lote-detalhe-root');
                            var card = document.getElementById('consulta-lote-progresso-card');
                            var resultadoAnterior = document.getElementById('consulta-lote-resultado-anterior');
                            if (!root || !card || typeof window.initConsultaLoteDetalhe !== 'function') {
                                window.location.reload();
                                return;
                            }
                            if (resultadoAnterior) resultadoAnterior.classList.add('hidden');
                            card.classList.remove('hidden');
                            root.dataset.status = 'processando';
                            root.dataset.iniciadoEm = String(Math.floor(Date.now() / 1000));
                            // A reconsulta troca o tab_id do lote (novo batch) — sem atualizar aqui, o
                            // SSE fica ouvindo o canal antigo e nunca recebe o progresso real, caindo
                            // pro polling de 5 em 5s (parece "travado"/demorado pra iniciar).
                            if (tabId) root.dataset.tabId = tabId;
                            delete root.dataset.initialized;
                            window.initConsultaLoteDetalhe();
                        }

                        form.addEventListener('submit', function (ev) {
                            ev.preventDefault();
                            var btn = form.querySelector('button[type=submit]');
                            if (btn) { btn.disabled = true; btn.textContent = 'Reconsultando…'; }
                            fetch('{{ route('app.consulta.lote.retry', ['id' => $lote->id]) }}', {
                                method: 'POST',
                                headers: {
                                    'Content-Type': 'application/json',
                                    'X-CSRF-TOKEN': document.querySelector('meta[name=csrf-token]').content,
                                    'X-Requested-With': 'XMLHttpRequest'
                                },
                                body: JSON.stringify({})
                            }).then(function (r) { return r.json().then(function (j) { return { ok: r.ok, j: j }; }); })
                              .then(function (res) {
                                  if (res.ok) {
                                      modalPainel('modal-retry-{{ $lote->id }}', false);
                                      if (abrirBtn) abrirBtn.classList.add('hidden');
                                      iniciarAcompanhamentoRetry(res.j && res.j.tab_id);
                                  } else {
                                      alert((res.j && (res.j.message || res.j.error)) || 'Não foi possível reconsultar.');
                                      if (btn) { btn.disabled = false; btn.textContent = 'Confirmar reconsulta'; }
                                  }
                              }).catch(function () {
                                  alert('Falha de rede. Tente novamente.');
                                  if (btn) { btn.disabled = false; btn.textContent = 'Confirmar reconsulta'; }
                              });
                        });
                    })();
                    </script>
                @endif

                {{-- Reconsulta TOTAL ("Consultar novamente"): plano escolhível, preço integral,
                     cria LOTE NOVO via executar (histórico preservado). Só em status terminal.
                     O modo `tela` NÃO tem modal (nem preço, nem alvos elegíveis) — o botão dele é
                     um link para /app/consultas, e renderizar este bloco quebraria a view em
                     `preco_por_alvo_reais`/`participante_ids` inexistentes. --}}
                @if(!empty($reconsultaTudo) && ($reconsultaTudo['modo'] ?? null) !== 'tela')
                    <x-modal-painel id="modal-reconsulta-{{ $lote->id }}" titulo="Consultar novamente" largura="32rem">
                        <x-slot:corpo>
                            <form id="form-reconsulta-{{ $lote->id }}" class="p-4 space-y-3">
                                @if(($reconsultaTudo['modo'] ?? 'plano') === 'fontes')
                                    {{-- À la carte: refaz a MESMA seleção. Sem <select> de plano — oferecer a
                                         escada aqui fazia o lote de fontes cair no 1º item (Gratuito, R$ 0,00). --}}
                                    <p class="text-sm text-gray-500">Refaz <strong>as mesmas {{ count($reconsultaTudo['fontes']) }} {{ count($reconsultaTudo['fontes']) === 1 ? 'fonte' : 'fontes' }}</strong> deste lote em <strong>{{ $reconsultaTudo['total_alvos'] }} {{ $reconsultaTudo['total_alvos'] === 1 ? 'alvo' : 'alvos' }}</strong>, a preço integral. Cria uma <strong>nova consulta</strong> — esta permanece no histórico.</p>
                                    <div class="text-sm text-gray-600 border border-gray-100 rounded p-2 leading-relaxed">
                                        {{ implode(' · ', $reconsultaTudo['fontes_nomes']) }}
                                    </div>
                                    {{-- CONSULTADO COM — o mesmo bloco do card de resultado, pela mesma
                                         fonte única (App\Support\ParametrosConsulta).
                                         A reconsulta reaproveita em silêncio o contexto guardado do lote
                                         (matrícula, cartório, nascimento, filiação). Sem esta lista o
                                         usuário confirmava uma compra sem ver com que dados ela ia sair —
                                         e numa fonte de cartório o emolumento não estorna. É aqui o
                                         último ponto em que dá para perceber que a matrícula guardada é
                                         a errada.
                                         Some quando o lote não endereça por parâmetro nenhum (a maioria
                                         consulta só pelo CPF/CNPJ): caixa vazia não informa nada. --}}
                                    @if(!empty($reconsultaTudo['parametros']))
                                        <div class="border border-gray-100 rounded p-2">
                                            <p class="text-sm text-gray-500">Consultado com</p>
                                            <dl class="mt-1 grid grid-cols-2 gap-x-4 gap-y-1.5">
                                                @foreach($reconsultaTudo['parametros'] as $par)
                                                    <div class="min-w-0">
                                                        <dt class="text-sm text-gray-500">{{ $par['label'] }}</dt>
                                                        {{-- Valor que DIVERGE entre alvos não vira número na tela:
                                                             escrever um deles como se valesse para o lote inteiro
                                                             mentiria sobre os outros. Fica em itálico cinza, que é
                                                             como o resto do sistema marca "isto não é um dado". --}}
                                                        <dd @class(['text-sm font-medium break-words mt-0.5', 'font-mono tabular-nums text-gray-800' => !$par['varia'], 'text-gray-500 italic' => $par['varia']])>{{ $par['valor'] }}</dd>
                                                    </div>
                                                @endforeach
                                            </dl>
                                        </div>
                                    @endif
                                    @if(!empty($reconsultaTudo['fontes_removidas']))
                                        <div class="text-sm rounded px-3 py-2 leading-snug" style="background-color: var(--ui-tint-amber-bg); border: 1px solid var(--ui-tint-amber-border); color: var(--ui-tint-amber-text)">
                                            Fora desta reconsulta:
                                            @foreach($reconsultaTudo['fontes_removidas'] as $fr)
                                                {{-- Vocabulário da matriz de aplicabilidade
                                                     (App\Services\Consultas\Aplicabilidade\Matriz).
                                                     `incompativel`/`sem_entrada` são os nomes antigos, mantidos
                                                     como apelido enquanto houver lote renderizado por outra
                                                     origem. Só chega aqui a fonte que não roda em alvo NENHUM —
                                                     cobertura parcial continua sendo oferecida. --}}
                                                <strong>{{ $fr['nome'] }}</strong> ({{ [
                                                    'indisponivel' => 'fora do ar agora',
                                                    'incompativel_tipo' => 'não atende o tipo de documento deste lote',
                                                    'incompativel' => 'não atende o tipo de documento deste lote',
                                                    'falta_dado' => 'precisa de dados extras — refaça pela tela de consulta',
                                                    'sem_entrada' => 'precisa de dados extras — refaça pela tela de consulta',
                                                    'fora_de_cobertura' => 'não cobre o município deste alvo',
                                                ][$fr['motivo']] ?? $fr['motivo'] }}){{ $loop->last ? '' : ' · ' }}
                                            @endforeach
                                        </div>
                                    @endif
                                    @if($reconsultaTudo['requer_finalidade_sensivel'])
                                        {{-- Consulta nova = declaração nova (LGPD art. 11). A anterior entra só
                                             como sugestão editável; herdar aceite não é aceite. --}}
                                        <div>
                                            <label class="text-sm text-gray-500 block mb-1">Finalidade da consulta a dado sensível (mín. {{ $reconsultaTudo['finalidade_min'] }} caracteres)</label>
                                            <textarea id="finalidade-reconsulta-{{ $lote->id }}" rows="2" class="w-full text-sm py-2 px-3 border border-gray-300 rounded" placeholder="Ex.: instrução de defesa no processo nº ...">{{ $reconsultaTudo['finalidade_anterior'] }}</textarea>
                                        </div>
                                    @endif
                                    <div class="border-t border-gray-200 pt-3 text-sm text-gray-600">
                                        @if($reconsultaTudo['desconto_por_alvo_reais'] > 0)
                                            <div class="text-sm text-gray-500 mb-1">
                                                {{ \App\Support\Dinheiro::brl($reconsultaTudo['preco_bruto_por_alvo_reais']) }}/alvo
                                                @php
                                                    // A economia pode vir do kit, do desconto do plano de assinatura,
                                                    // ou dos dois. Creditar tudo ao kit (o texto anterior) passou a
                                                    // mentir quando o tier também desconta.
                                                    $origensDesconto = array_filter([
                                                        $reconsultaTudo['kit']['nome'] ?? null,
                                                        ($reconsultaTudo['desconto_plano_percentual'] ?? 0) > 0
                                                            ? 'plano '.rtrim(rtrim(number_format((float) $reconsultaTudo['desconto_plano_percentual'], 1, ',', '.'), '0'), ',').'%'
                                                            : null,
                                                    ]);
                                                @endphp
                                                <span style="color: var(--ui-tint-green-text)">− {{ \App\Support\Dinheiro::brl($reconsultaTudo['desconto_por_alvo_reais']) }} @if($origensDesconto !== []) ({{ implode(' + ', $origensDesconto) }}) @endif</span>
                                            </div>
                                        @endif
                                        {{-- "N × unitário" só quando o preço é igual em todos os alvos:
                                             fonte de preço dinâmico (emolumento por cartório) custa
                                             diferente por alvo e a multiplicação mentiria. --}}
                                        Custo: <strong>@if($reconsultaTudo['preco_uniforme']){{ $reconsultaTudo['total_alvos'] }} × {{ \App\Support\Dinheiro::brl($reconsultaTudo['preco_por_alvo_reais']) }} = @endif{{ \App\Support\Dinheiro::brl($reconsultaTudo['custo_total_reais']) }}</strong> · Saldo: {{ \App\Support\Dinheiro::brl($saldoReais) }}
                                    </div>
                                @else
                                    <p class="text-sm text-gray-500">Refaz a consulta dos <strong>{{ $reconsultaTudo['total_alvos'] }} CNPJ(s)</strong> deste lote no plano escolhido, a preço integral. Cria uma <strong>nova consulta</strong> — esta permanece no histórico.</p>
                                    <div>
                                        <label class="text-sm text-gray-500 block mb-1">Plano</label>
                                        <select id="select-reconsulta-plano-{{ $lote->id }}" class="w-full text-sm py-2.5 px-3 border border-gray-300 rounded">
                                            @foreach($reconsultaTudo['planos'] as $pl)
                                                <option value="{{ $pl['id'] }}"{{ $pl['id'] === (int) $lote->plano_id ? ' selected' : '' }} data-valor="{{ $pl['valor_unitario_reais'] }}" data-rotulo="{{ $pl['rotulo_preco'] }}">
                                                    {{ $pl['nome'] }} — {{ $pl['rotulo_preco'] }}/CNPJ
                                                </option>
                                            @endforeach
                                        </select>
                                    </div>
                                    <div class="border-t border-gray-200 pt-3 text-sm text-gray-600">
                                        Custo: <strong id="custo-reconsulta-{{ $lote->id }}"></strong> · Saldo: {{ \App\Support\Dinheiro::brl($saldoReais) }}
                                    </div>
                                @endif
                            </form>
                        </x-slot:corpo>

                        <x-slot:rodape>
                            <x-acoes-modal fechar="modalPainel('modal-reconsulta-{{ $lote->id }}', false)">
                                <x-botao-modal tipo="submit" form="form-reconsulta-{{ $lote->id }}"
                                               style="background-color: #047857">Confirmar consulta</x-botao-modal>
                            </x-acoes-modal>
                        </x-slot:rodape>
                    </x-modal-painel>
                    <script>
                    (function () {
                        var form = document.getElementById('form-reconsulta-{{ $lote->id }}');
                        if (!form || form.dataset.bound) return;
                        form.dataset.bound = '1';
                        var alvos = {!! json_encode(['participante_ids' => $reconsultaTudo['participante_ids'], 'cliente_ids' => $reconsultaTudo['cliente_ids']]) !!};
                        var totalAlvos = {{ (int) $reconsultaTudo['total_alvos'] }};
                        var modo = @json($reconsultaTudo['modo'] ?? 'plano');
                        // Cada modo posta pro SEU endpoint: fontes → executarFontes (seleção + kit),
                        // plano → executar (plano_id). Um só endpoint com os dois shapes foi
                        // exatamente o que fez o lote de fontes ser cobrado como plano Gratuito.
                        var endpoint = modo === 'fontes'
                            ? '{{ route('app.consulta.nova.fontes.executar') }}'
                            : '{{ route('app.consulta.nova.executar') }}';
                        var sel = document.getElementById('select-reconsulta-plano-{{ $lote->id }}');
                        var custoEl = document.getElementById('custo-reconsulta-{{ $lote->id }}');
                        function brl(valor) {
                            return 'R$ ' + Number(valor || 0).toLocaleString('pt-BR', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
                        }
                        // No modo fontes o custo é fixo (seleção imutável) e já vem renderizado do servidor.
                        if (sel && custoEl) {
                            var atualizaCusto = function () {
                                var opt = sel.options[sel.selectedIndex];
                                var unit = Number(opt.dataset.valor || '0');
                                custoEl.textContent = totalAlvos + ' × ' + opt.dataset.rotulo + ' = ' + brl(totalAlvos * unit);
                            };
                            sel.addEventListener('change', atualizaCusto);
                            atualizaCusto();
                        }
                        form.addEventListener('submit', function (ev) {
                            ev.preventDefault();
                            var btn = form.querySelector('button[type=submit]');
                            var tabId = (window.crypto && crypto.randomUUID) ? crypto.randomUUID() : 'rc-' + Date.now();
                            var payload = {
                                participante_ids: alvos.participante_ids,
                                cliente_ids: alvos.cliente_ids,
                                tab_id: tabId
                            };
                            if (modo === 'fontes') {
                                payload.fontes = @json($reconsultaTudo['fontes'] ?? []);
                                // Herda o cliente do lote original — sem isso a consulta refeita
                                // nasce órfã e some dos filtros/rótulo por cliente.
                                payload.cliente_id = @json($reconsultaTudo['cliente_id'] ?? null);
                                payload.dados_pf = @json($reconsultaTudo['dados_pf'] ?? []);
                                @if($reconsultaTudo['requer_finalidade_sensivel'] ?? false)
                                    var fin = document.getElementById('finalidade-reconsulta-{{ $lote->id }}');
                                    payload.finalidade_sensivel = fin ? fin.value.trim() : '';
                                    if (payload.finalidade_sensivel.length < {{ (int) ($reconsultaTudo['finalidade_min'] ?? 10) }}) {
                                        alert('Descreva a finalidade da consulta a dado sensível (mínimo {{ (int) ($reconsultaTudo['finalidade_min'] ?? 10) }} caracteres).');
                                        return;
                                    }
                                @endif
                            } else {
                                payload.plano_id = parseInt(sel.value, 10);
                            }
                            if (btn) { btn.disabled = true; btn.textContent = 'Consultando…'; }
                            fetch(endpoint, {
                                method: 'POST',
                                headers: {
                                    'Content-Type': 'application/json',
                                    'X-CSRF-TOKEN': document.querySelector('meta[name=csrf-token]').content,
                                    'X-Requested-With': 'XMLHttpRequest'
                                },
                                body: JSON.stringify(payload)
                            }).then(function (r) { return r.json().then(function (j) { return { ok: r.ok, j: j }; }); })
                              .then(function (res) {
                                  if (res.ok && res.j.redirect_url) { window.location = res.j.redirect_url; }
                                  else {
                                      alert((res.j && (res.j.message || res.j.error)) || 'Não foi possível iniciar a consulta.');
                                      if (btn) { btn.disabled = false; btn.textContent = 'Confirmar consulta'; }
                                  }
                              }).catch(function () {
                                  alert('Falha de rede. Tente novamente.');
                                  if (btn) { btn.disabled = false; btn.textContent = 'Confirmar consulta'; }
                              });
                        });
                    })();
                    </script>
                @endif
            @endif

            @if($temResultadosNoLote)
                @php
                    $autoAbrirDetalhe = $resultados->total() === 1;
                    $resultadoUnico = $autoAbrirDetalhe ? $resultados->getCollection()->first() : null;
                @endphp
                <div id="consulta-lote-resultados" class="bg-white rounded border border-gray-300 overflow-hidden">
                    @if(!empty($resultadoResumoTela))
                        @php
                            $resumoEhFalha = ($resultadoResumoTela['tipo'] ?? null) === 'falha';
                            $resumoCor = $resumoEhFalha ? '#b45309' : '#475569';
                            $resumoFundo = $resumoEhFalha ? '#fffbeb' : '#f8fafc';
                            $resumoBorda = $resumoEhFalha ? '#fcd34d' : '#cbd5e1';
                            $valorEstornadoResumo = (float) ($resultadoResumoTela['valor_estornado'] ?? 0);
                        @endphp
                        {{-- Estado terminal em linguagem de produto. "Nenhum resultado" é uma
                             resposta válida; "não concluída" é falha da fonte e precisa mostrar
                             o estorno. Misturar os dois sob "Erro" foi o defeito do lote #425. --}}
                        <div class="px-4 py-4 border-b" style="background-color: {{ $resumoFundo }}; border-color: {{ $resumoBorda }}">
                            <div class="flex items-start gap-3">
                                <span class="mt-0.5 flex h-8 w-8 shrink-0 items-center justify-center rounded-full text-white" style="background-color: {{ $resumoCor }}">
                                    @if($resumoEhFalha)
                                        <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
                                            <path stroke-linecap="round" stroke-linejoin="round" d="M12 9v4m0 4h.01M10.3 3.7 2.6 17a2 2 0 0 0 1.73 3h15.34a2 2 0 0 0 1.73-3L13.7 3.7a2 2 0 0 0-3.4 0Z" />
                                        </svg>
                                    @else
                                        <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
                                            <circle cx="11" cy="11" r="7" />
                                            <path stroke-linecap="round" d="m20 20-3.5-3.5M8.5 11h5" />
                                        </svg>
                                    @endif
                                </span>
                                <div class="min-w-0">
                                    <p class="text-sm font-semibold text-gray-900">{{ $resultadoResumoTela['titulo'] }}</p>
                                    <p class="mt-1 text-sm leading-relaxed text-gray-700">{{ $resultadoResumoTela['texto'] }}</p>
                                    @if($valorEstornadoResumo > 0)
                                        <p class="mt-2 text-sm font-semibold" style="color: var(--ui-tint-green-text)">
                                            {{ \App\Support\Dinheiro::brl($valorEstornadoResumo) }} foi devolvido ao seu saldo.
                                        </p>
                                    @elseif($resumoEhFalha)
                                        <p class="mt-2 text-sm text-gray-600">Confira o detalhe abaixo ou comunique o suporte se o valor não aparecer no saldo.</p>
                                    @endif
                                </div>
                            </div>
                        </div>
                    @endif
                    <div class="bg-gray-50 px-4 py-3 border-b border-gray-200 flex items-center justify-between gap-3 flex-wrap">
                        <div class="flex items-center gap-2 flex-wrap">
                            <span class="text-sm font-semibold text-gray-900">{{ $rotulosAlvo['plural'] }} consultados</span>
                            <span class="text-sm font-semibold text-gray-600 px-2 py-0.5 rounded" style="background-color:var(--ui-surface-strong)">{{ number_format((int) $resultados->total(), 0, ',', '.') }}</span>
                            @if($resultadoUnico)
                                <span class="whitespace-nowrap rounded px-2.5 py-1 text-sm font-semibold text-white"
                                      style="background-color: {{ $resultadoUnico['status_hex'] }}"
                                      data-status-resultado-secao>
                                    {{ $resultadoUnico['status_label'] }}
                                </span>
                            @endif
                            {{-- Herdado do "Com Sinalização" que era tile no topo: o número descreve
                                 LINHAS desta tabela, então mora no cabeçalho dela. --}}
                            @if((int) ($resumo['com_parecer'] ?? 0) > 0)
                                <span class="text-sm font-semibold text-white px-2 py-1 rounded" style="background-color:#b45309" title="Documentos com sinalização">
                                    {{ number_format((int) $resumo['com_parecer'], 0, ',', '.') }} com sinalização
                                </span>
                            @endif
                        </div>
                    </div>

                    <div class="space-y-3 p-3 sm:p-4" data-resultados-lista>
                        @foreach($resultados as $resultado)
                            @include('autenticado.consulta.partials._resultado-card', [
                                'resultado' => $resultado,
                                'indice' => $loop->index,
                                'detalheAberto' => $autoAbrirDetalhe,
                                'exibirStatusResultado' => ! $autoAbrirDetalhe,
                            ])
                        @endforeach
                    </div>
                    <div class="border-t border-gray-300 px-4 py-3 flex items-center justify-between gap-3 flex-wrap">
                        <span class="text-sm text-gray-600">
                            Mostrando {{ $resultados->firstItem() }}–{{ $resultados->lastItem() }} de {{ $resultados->total() }} {{ mb_strtolower($resultados->total() === 1 ? $rotulosAlvo['singular'] : $rotulosAlvo['plural']) }}
                        </span>
                        <div class="flex items-center gap-2">
                            @if($resultados->onFirstPage())
                                <span class="inline-flex min-h-10 items-center px-3 text-sm text-gray-500 bg-gray-100 border border-gray-200 rounded">Anterior</span>
                            @else
                                <a href="{{ $resultados->previousPageUrl() }}" data-link data-consulta-lote-pagination class="inline-flex min-h-10 items-center px-3 text-sm text-gray-700 bg-white border border-gray-300 rounded hover:bg-gray-50">Anterior</a>
                            @endif

                            <span class="text-sm text-gray-600">Página {{ $resultados->currentPage() }} de {{ $resultados->lastPage() }}</span>

                            @if($resultados->hasMorePages())
                                <a href="{{ $resultados->nextPageUrl() }}" data-link data-consulta-lote-pagination class="inline-flex min-h-10 items-center px-3 text-sm text-gray-700 bg-white border border-gray-300 rounded hover:bg-gray-50">Próxima</a>
                            @else
                                <span class="inline-flex min-h-10 items-center px-3 text-sm text-gray-500 bg-gray-100 border border-gray-200 rounded">Próxima</span>
                            @endif
                        </div>
                    </div>
                </div>
            @else
                <div class="bg-white rounded border border-gray-300 p-4 border-l-4 border-l-blue-500">
                    <p class="text-sm font-semibold text-gray-500">Sem resultados individuais</p>
                    <p class="mt-2 text-sm text-gray-700">O lote foi finalizado, mas ainda não há linhas individuais disponíveis para exibição.</p>
                </div>
            @endif
            </div>
        @endif
    </div>
</div>

<script src="/js/consulta-lote-detalhe.js?v={{ $jsVersion }}"></script>
<script>
(function() {
    const scrollKey = 'consulta-lote-detalhe-scroll-y';

    function storePaginationScroll() {
        try {
            window.sessionStorage.setItem(scrollKey, String(window.scrollY || 0));
        } catch (_) {}
    }

    /** @return {boolean} restaurou uma posição salva — o `scrollAteResultados` usa isso pra não brigar. */
    function restorePaginationScroll() {
        try {
            const raw = window.sessionStorage.getItem(scrollKey);
            if (raw === null) {
                return false;
            }

            window.sessionStorage.removeItem(scrollKey);

            const scrollY = parseInt(raw, 10);
            if (Number.isNaN(scrollY) || scrollY < 0) {
                return false;
            }

            window.requestAnimationFrame(function() {
                window.scrollTo(0, scrollY);
            });

            return true;
        } catch (_) {}

        return false;
    }

    window.storeConsultaLoteScroll = storePaginationScroll;

    /**
     * Ao abrir a página, leva o usuário até os resultados quando eles nascem abaixo da dobra.
     * Quem clicou para VER a consulta deve chegar diretamente à tabela de resultados.
     *
     * Guardas:
     * - **só rola se precisar**: com a tabela já visível, mexer no scroll é tirar o controle de
     *   quem chegou;
     * - não rola quando há posição de paginação a restaurar (senão brigaria com ela);
     * - não rola se a página abriu com âncora (#hash) ou com scroll herdado do SPA;
     * - respeita `prefers-reduced-motion`, caindo em salto instantâneo.
     *
     * @param {boolean} tinhaScrollSalvo posição de paginação restaurada nesta carga. Vem por
     *   parâmetro porque `restorePaginationScroll()` roda ANTES e REMOVE a chave do
     *   sessionStorage — ler o storage aqui dava sempre `null` e a guarda nunca disparava, então
     *   voltar de uma página da lista rolava para o topo da tabela em vez de para a linha em que
     *   o usuário estava.
     */
    function scrollAteResultados(tinhaScrollSalvo) {
        var alvo = document.getElementById('consulta-lote-resultados');
        if (! alvo || tinhaScrollSalvo || window.location.hash || (window.scrollY || 0) > 4) {
            return;
        }

        var suave = ! window.matchMedia('(prefers-reduced-motion: reduce)').matches;
        window.requestAnimationFrame(function () {
            var caixa = alvo.getBoundingClientRect();
            var alturaJanela = window.innerHeight || document.documentElement.clientHeight;

            // Já dá para ver o começo da tabela: fica quieto.
            if (caixa.top <alturaJanela - 120) { return; }

            alvo.scrollIntoView({ behavior: suave ? 'smooth' : 'auto', block: 'start' });
        });
    }

    document.querySelectorAll('[data-consulta-lote-pagination]').forEach(function(link) {
        link.addEventListener('click', storePaginationScroll);
    });

    // Toggle da ficha completa. Uma única estrutura responsiva substitui a antiga duplicação
    // desktop/mobile e mantém o texto da ação explícito, sem depender de chevron.
    if (!window.__consultaDetalheToggleBound) {
        window.__consultaDetalheToggleBound = true;
        var detalheToggleHandler = function(e) {
            var btn = e.target.closest('[data-detalhe-toggle]');
            if (!btn) return;
            var target = document.getElementById(btn.getAttribute('data-detalhe-toggle'));
            if (!target) return;
            var hidden = target.classList.toggle('hidden');
            btn.setAttribute('aria-expanded', hidden ? 'false' : 'true');
            var label = btn.querySelector('[data-detalhe-label]');
            if (label) label.textContent = hidden ? 'Ver resultado completo' : 'Ocultar resultado completo';
            // Cards de fonte só têm altura mensurável quando a linha do CNPJ está aberta.
            if (!hidden) ajustarFontesClampadas();
        };
        document.addEventListener('click', detalheToggleHandler);
        window._cleanupFunctions = window._cleanupFunctions || {};
        window._cleanupFunctions.consultaDetalheToggle = function() {
            document.removeEventListener('click', detalheToggleHandler);
            window.__consultaDetalheToggleBound = false;
        };
    }

    // "Ver tudo / Ver menos" dos cards de fonte pesados: alterna o clamp de altura (preview ~11rem
    // → altura total) sem esconder o conteúdo. Delegado no document, 1x, com cleanup (SPA-safe).
    var FONTE_CLAMP = '11rem';
    if (!window.__consultaFonteExpandBound) {
        window.__consultaFonteExpandBound = true;
        var fonteExpandHandler = function(e) {
            var btn = e.target.closest('[data-fonte-expand]');
            if (!btn) return;
            var wrap = btn.closest('[data-fonte-bloco]');
            if (!wrap) return;
            var corpo = wrap.querySelector('[data-fonte-corpo]');
            if (!corpo) return;
            var fade = wrap.querySelector('[data-fonte-fade]');
            var label = btn.querySelector('[data-fonte-expand-label]');
            var chev = btn.querySelector('.detalhe-chevron');
            var clamped = corpo.style.maxHeight !== '' && corpo.style.maxHeight !== 'none';
            if (clamped) {
                corpo.style.maxHeight = '';
                if (fade) fade.classList.add('hidden');
                if (label) label.textContent = 'Ver menos';
                if (chev) chev.style.transform = 'rotate(180deg)';
            } else {
                corpo.style.maxHeight = FONTE_CLAMP;
                if (fade) fade.classList.remove('hidden');
                if (label) label.textContent = 'Ver tudo';
                if (chev) chev.style.transform = '';
            }
        };
        document.addEventListener('click', fonteExpandHandler);
        window._cleanupFunctions = window._cleanupFunctions || {};
        window._cleanupFunctions.consultaFonteExpand = function() {
            document.removeEventListener('click', fonteExpandHandler);
            window.__consultaFonteExpandBound = false;
        };
    }

    // Guard: se o card clampado na verdade cabe no preview, remove fade + botão (nada a expandir).
    function ajustarFontesClampadas() {
        document.querySelectorAll('[data-fonte-corpo]').forEach(function(corpo) {
            if (corpo.style.maxHeight === '' || corpo.style.maxHeight === 'none') return;
            if (corpo.offsetParent === null) return; // linha do CNPJ fechada → mede 0, não mexer
            if (corpo.scrollHeight <= corpo.clientHeight + 2) {
                corpo.style.maxHeight = '';
                var wrap = corpo.closest('[data-fonte-bloco]') || corpo.parentElement;
                var fade = wrap.querySelector('[data-fonte-fade]');
                var btn = wrap.querySelector('[data-fonte-expand]');
                var footer = wrap.querySelector('[data-fonte-footer]');
                if (fade) fade.remove();
                if (btn) btn.remove();
                // Card cabe e não tem comprovante → rodapé fica vazio: remove pra não sobrar borda.
                if (footer && !footer.querySelector('a')) footer.remove();
            }
        });
    }

    /**
     * Deep-link de Meus Arquivos (`?fonte=cnd_federal`): abre o detalhe do alvo, rola até o card
     * daquela fonte e o pisca. O card já nasce expandido pelo blade; o que falta é chegar nele —
     * um lote com 12 fontes e 3 alvos entrega o arquivo no meio de um mosaico.
     *
     * A ficha agora é única e responsiva, então existe só um `data-fonte-chave` por fonte/alvo.
     */
    var fonteDestaque = @json($fonteDestaque ?? null);

    function irAteFonteDestacada() {
        if (! fonteDestaque) { return false; }

        var candidatos = Array.prototype.slice.call(
            document.querySelectorAll('[data-fonte-chave="' + fonteDestaque.replace(/[^a-z0-9_]/gi, '') + '"]')
        );
        if (! candidatos.length) { return false; }

        var card = candidatos[0];

        var caixa = card.closest('[id^="consulta-detalhe-"]');
        if (caixa && caixa.classList.contains('hidden')) {
            // Pelo botão, não pela classe: é ele que mantém chevron e aria-expanded coerentes.
            var toggle = document.querySelector('[data-detalhe-toggle="' + caixa.id + '"]');
            if (toggle) { toggle.click(); } else { caixa.classList.remove('hidden'); }
        }

        var suave = ! window.matchMedia('(prefers-reduced-motion: reduce)').matches;
        window.requestAnimationFrame(function () {
            card.scrollIntoView({ behavior: suave ? 'smooth' : 'auto', block: 'center' });
            card.style.transition = 'box-shadow .2s ease';
            card.style.boxShadow = '0 0 0 3px rgba(30, 70, 121, .35)';
            setTimeout(function () { card.style.boxShadow = ''; }, 2400);
        });

        return true;
    }

    var tinhaScrollSalvo = restorePaginationScroll();
    if (! irAteFonteDestacada()) {
        scrollAteResultados(tinhaScrollSalvo);
    }

    function tryInit(attempts) {
        if (typeof window.initConsultaLoteDetalhe === 'function') {
            window.initConsultaLoteDetalhe();
        } else if (attempts < 50) {
            setTimeout(function() { tryInit(attempts + 1); }, 100);
        }
    }

    tryInit(0);
    ajustarFontesClampadas();
})();
</script>
