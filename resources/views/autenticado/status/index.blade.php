@php
    use App\Models\IntegracaoStatus;

    // Pior status decide a cor do bloco de atenção: indisponível > instável > manutenção.
    $gravidade = [
        IntegracaoStatus::STATUS_FORA => 3,
        IntegracaoStatus::STATUS_DEGRADADO => 2,
        IntegracaoStatus::STATUS_MANUTENCAO => 1,
    ];
    $pior = $problemas->sortByDesc(fn ($i) => $gravidade[$i->status] ?? 0)->first();
    $corAtencao = $pior ? $pior->cor_hex : '#047857';

    $legenda = IntegracaoStatus::statusLabels();
    $legendaCores = [
        IntegracaoStatus::STATUS_OPERACIONAL => '#047857',
        IntegracaoStatus::STATUS_DEGRADADO => '#b45309',
        IntegracaoStatus::STATUS_FORA => '#dc2626',
        IntegracaoStatus::STATUS_MANUTENCAO => '#2563eb',
    ];

    $blocos = $familias->push($plataforma);
    $blocosDesenvolvimento = $familiasDesenvolvimento;
    $previsaoVisivel = fn ($item) => $item->status !== IntegracaoStatus::STATUS_OPERACIONAL
        && $item->previsao_disponibilidade_em !== null
        && $item->previsao_disponibilidade_em->greaterThanOrEqualTo(today());

    // Os KPIs SÃO a legenda (cor + rótulo + contagem) e o filtro — caixa separada para "o que a cor
    // significa" seria o mesmo controle duplicado. Contagem sobre o catálogo inteiro.
    $porStatus = collect($blocos)
        ->flatMap(fn ($b) => $b['itens'])
        ->groupBy('status')
        ->map->count();

    $percentual = $totalIntegracoes > 0 ? round($operacionais / $totalIntegracoes * 100) : 100;

    // Cobertura PARCIAL não é incidente: a integração está de pé e mesmo assim não atende a sede do
    // usuário. A tabela de status só sabe dizer no ar / fora do ar, então a fonte cujo alcance é
    // geográfico ganha aqui a mesma lista que a vitrine mostra antes de pagar (painel incluído no
    // fim desta view) — é nesta tela que a pergunta "está operacional, por que a minha não roda?"
    // aparece. Mapa por chave de integração, que é a mesma chave de fonte.
    $ceatCobertura = \App\Services\Consultas\Fontes\Advocacia\CeatTrtFonte::coberturaPorTrt();
    $ceatResumo = \App\Services\Consultas\Fontes\Advocacia\CeatTrtFonte::resumoCobertura();
    $ceatUfsForaDoAr = collect($ceatCobertura)
        ->where('estado', 'fora_do_ar')
        ->flatMap(fn ($d) => array_column($d['ufs'], 'sigla'))
        ->sort()
        ->values();

    $onrResumo = \App\Services\Consultas\Cartorio\CoberturaOnr::resumo();
    $onrNumero = fn (int $n) => number_format($n, 0, ',', '.');

    $paineisCobertura = [
        'registradores_matricula' => [
            'fn' => 'abrirCoberturaOnr',
            'arg' => 'matricula',
            'rotulo' => 'Ver municípios cobertos',
            'nota' => 'Sai em '.$onrNumero($onrResumo['matricula']['municipios']).' municípios — só onde o '
                .'cartório está integrado ao ONR. A certidão de inteiro teor alcança '
                .$onrNumero($onrResumo['so_certidao']).' municípios a mais, em '
                .$onrResumo['ufs_divergentes'].' UFs.',
        ],
        'registradores_certidao' => [
            'fn' => 'abrirCoberturaOnr',
            'arg' => 'certidao',
            'rotulo' => 'Ver municípios cobertos',
            'nota' => 'Sai em '.$onrNumero($onrResumo['certidao']['municipios']).' municípios — só onde o '
                .'cartório está integrado ao ONR. O município que vale é o do CARTÓRIO onde a matrícula '
                .'está registrada, que pode não ser o do imóvel.',
        ],
        'ceat_trt' => [
            'fn' => 'abrirCoberturaCeat',
            'rotulo' => 'Ver TRT por estado',
            'nota' => trim(
                ($ceatUfsForaDoAr->isNotEmpty()
                    ? 'Sem CEAT agora em '.$ceatUfsForaDoAr->implode(', ').': a origem '
                        .(count($ceatResumo['trts_fora_do_ar']) === 1 ? 'desse TRT' : 'desses TRTs')
                        .' não está respondendo — a consulta fica indisponível e não é cobrada. '
                    : '')
                .'O Piauí (TRT22) nunca emite CEAT, e São Paulo se divide por município entre TRT2 e TRT15.'
            ),
        ],
    ];
@endphp
<div class="min-h-screen bg-gray-100">
    {{-- Largura TOTAL do shell: com a sidebar retrátil, o espaço que ela devolve ao recolher
         tem que virar conteúdo, não margem morta. O respiro fica no padding. --}}
    <div class="w-full px-4 sm:px-6 lg:px-8 py-4 sm:py-8">
        <div class="flex flex-col sm:flex-row sm:items-end sm:justify-between gap-2 mb-4">
            <div>
                <h1 class="text-lg sm:text-xl font-bold text-gray-900 uppercase tracking-wide">Status dos serviços</h1>
                <p class="mt-1 text-xs text-gray-500 max-w-3xl">
                    Disponibilidade das fontes oficiais consultadas pela plataforma. Quando um órgão sai do ar,
                    a consulta correspondente é suspensa automaticamente — você não é cobrado por ela.
                </p>
            </div>
            @if($ultimaAtualizacao)
                <span class="text-[10px] text-gray-500 uppercase tracking-wide whitespace-nowrap shrink-0">
                    Atualizado {{ $ultimaAtualizacao->locale('pt_BR')->diffForHumans() }}
                </span>
            @endif
        </div>

        {{-- Resumo: um bloco só, KPIs em colunas divididas (padrão Resumo Fiscal). Quatro cards
             soltos e um banner colorido de página inteira eram outro dialeto visual. --}}
        <div class="bg-white rounded border border-gray-300 overflow-hidden mb-4">
            <div class="bg-gray-50 px-4 py-2 border-b border-gray-200 flex items-center justify-between gap-3">
                <span class="text-[10px] font-semibold text-gray-500 uppercase tracking-widest">Disponibilidade</span>
                <span class="text-[10px] font-semibold text-gray-400 uppercase tracking-wide tabular-nums">
                    {{ $operacionais }} de {{ $totalIntegracoes }} serviços disponíveis · {{ $percentual }}%
                </span>
            </div>
            {{-- A barra mede o que está NO AR, então é verde mesmo havendo incidente: pintá-la com
                 a cor do pior status fazia "95% disponível" aparecer como faixa vermelha. --}}
            <div class="h-1" style="background-color: var(--ui-surface-strong)">
                <div class="h-full" style="background-color: #047857; width: {{ $percentual }}%"></div>
            </div>
            {{-- KPI = filtro. Clicar no ativo desliga; sem contagem, o botão fica desabilitado. --}}
            <div class="grid grid-cols-2 lg:grid-cols-4 divide-x divide-y lg:divide-y-0 divide-gray-200" id="status-kpis">
                @foreach($legenda as $valor => $rotulo)
                    @php($qtd = (int) ($porStatus[$valor] ?? 0))
                    <button type="button"
                            class="status-kpi px-4 py-3 text-left transition hover:bg-gray-50 disabled:opacity-40"
                            data-status="{{ $valor }}" @disabled($qtd === 0)>
                        <span class="flex items-center gap-1.5">
                            <span class="w-2 h-2 rounded-full shrink-0" style="background-color: {{ $legendaCores[$valor] }}"></span>
                            <span class="text-[10px] font-semibold text-gray-400 uppercase tracking-wide truncate">{{ $rotulo }}</span>
                        </span>
                        <span class="block text-lg font-bold text-gray-900 tabular-nums leading-tight mt-0.5">{{ $qtd }}</span>
                    </button>
                @endforeach
            </div>
        </div>

        @if($problemas->isNotEmpty())
            {{-- Incidentes ativos em bloco próprio (padrão de alerta do design system: branco com
                 borda lateral colorida). É o que resolve a visita com pressa — e é por isso que a
                 tabela abaixo pode nascer toda recolhida, sem esconder nada de urgente. --}}
            <div class="bg-white rounded border border-gray-300 border-l-4 overflow-hidden mb-4"
                 style="border-left-color: {{ $corAtencao }}">
                <div class="bg-gray-50 px-4 py-2 border-b border-gray-200 flex items-center justify-between gap-3">
                    <span class="text-[10px] font-semibold text-gray-500 uppercase tracking-widest">
                        {{ $problemas->count() === 1 ? '1 integração precisa de atenção' : $problemas->count().' integrações precisam de atenção' }}
                    </span>
                    <span class="text-[10px] font-semibold text-gray-400 uppercase tracking-wide">Consulta suspensa não é cobrada</span>
                </div>
                <div class="divide-y divide-gray-100">
                    @foreach($problemas->sortByDesc(fn ($i) => $gravidade[$i->status] ?? 0) as $p)
                        <div class="px-4 py-2 flex flex-col sm:flex-row sm:items-baseline gap-1.5 sm:gap-3">
                            <span class="shrink-0 sm:w-72 text-sm font-semibold text-gray-900">{{ $p->nome }}</span>
                            <span class="shrink-0 px-2 py-0.5 rounded text-[10px] font-bold uppercase tracking-wide text-white self-start"
                                  style="background-color: {{ $p->cor_hex }}">{{ $p->label }}</span>
                            <span class="flex-1 min-w-0 text-xs text-gray-600">
                                @if($p->status === IntegracaoStatus::STATUS_FORA)
                                    Consulta suspensa enquanto a origem não responde — não é cobrada.
                                @elseif($p->status === IntegracaoStatus::STATUS_DEGRADADO)
                                    A origem está respondendo de forma intermitente; a consulta pode demorar mais.
                                @elseif($p->mensagem)
                                    {{ $p->mensagem }}
                                @endif
                                @if($previsaoVisivel($p))
                                    <span class="block font-medium text-gray-700">Previsão de disponibilidade: {{ $p->previsao_disponibilidade_em->format('d/m/Y') }}.</span>
                                @endif
                            </span>
                            @if($p->detectado_em)
                                <span class="shrink-0 text-[10px] text-gray-400 uppercase tracking-wide">
                                    desde {{ $p->detectado_em->locale('pt_BR')->diffForHumans() }}
                                </span>
                            @endif
                        </div>
                    @endforeach
                </div>
            </div>
        @endif

        {{-- Roadmap não é incidente. As fontes futuras continuam visíveis e nominais numa aba
             própria, mas ficam fora do percentual de disponibilidade e do bloco de atenção. --}}
        <div class="bg-white rounded border border-gray-300 mb-2 flex overflow-hidden" role="tablist" aria-label="Visões do status">
            <button type="button" role="tab" aria-selected="true" data-status-tab="disponiveis"
                    class="status-tab flex-1 sm:flex-none px-4 py-2.5 text-sm font-semibold border-r border-gray-200">
                Serviços publicados <span class="ml-1 text-[10px] font-semibold text-gray-400">{{ $totalIntegracoes }}</span>
            </button>
            <button type="button" role="tab" aria-selected="false" data-status-tab="desenvolvimento"
                    class="status-tab flex-1 sm:flex-none px-4 py-2.5 text-sm font-semibold">
                Em desenvolvimento <span class="ml-1 text-[10px] font-semibold text-gray-400">{{ $totalEmDesenvolvimento }}</span>
            </button>
        </div>

        {{-- Busca client-side: com ~90 fontes, procurar uma específica é o caso comum. Fica grudada
             no topo porque o resultado do filtro está abaixo da dobra o tempo todo. --}}
        <div class="sticky top-0 z-10 bg-gray-100 pt-1 pb-2">
            <div class="flex flex-col sm:flex-row gap-2">
                <input type="search" id="status-busca" placeholder="Buscar integração (ex.: CND, TJSP, FGTS)…"
                       autocomplete="off"
                       class="auth-control flex-1 bg-white border border-gray-300 rounded text-sm px-3 focus:ring-1 focus:ring-gray-400 focus:border-gray-400" />
                <button type="button" id="status-toggle-tudo"
                        class="auth-control bg-white border border-gray-300 text-gray-600 hover:bg-gray-50 rounded px-3 text-sm font-medium whitespace-nowrap">
                    Expandir tudo
                </button>
            </div>
            <p id="status-busca-resumo" class="text-[10px] text-gray-500 uppercase tracking-wide mt-1.5" hidden></p>
        </div>

        {{-- Catálogo: UMA tabela, não uma grade de cards. A grade deixava buraco entre colunas de
             alturas diferentes e trocava alinhamento por proximidade; em tabela, nome, status e
             "desde quando" ficam na mesma coluna nas 91 linhas. --}}
        <div class="status-painel" data-status-panel="disponiveis">
        <div class="bg-white rounded border border-gray-300 overflow-hidden">
            <div class="bg-gray-50 px-4 py-2 border-b border-gray-200 flex items-center justify-between gap-3">
                <span class="text-[10px] font-semibold text-gray-500 uppercase tracking-widest">Catálogo de fontes</span>
                <span class="text-[10px] font-semibold text-gray-400 bg-gray-200 px-2 py-0.5 rounded tabular-nums">{{ $totalIntegracoes }}</span>
            </div>

            <div class="overflow-x-auto">
                <table class="status-tabela w-full tabela-cards" id="status-tabela">
                    <thead>
                        <tr class="border-b border-gray-300">
                            <th class="px-3 py-2.5 text-left text-[10px] font-semibold text-gray-400 uppercase tracking-wide bg-gray-50">Fonte</th>
                            <th class="px-3 py-2.5 text-left text-[10px] font-semibold text-gray-400 uppercase tracking-wide bg-gray-50 w-52">Status</th>
                            <th class="px-3 py-2.5 text-left text-[10px] font-semibold text-gray-400 uppercase tracking-wide bg-gray-50 w-40">Desde</th>
                            <th class="px-3 py-2.5 text-left text-[10px] font-semibold text-gray-400 uppercase tracking-wide bg-gray-50">Observação</th>
                        </tr>
                    </thead>

                    @foreach($blocos as $bloco)
                        @continue($bloco['total'] === 0)
                        @php($tudoOk = $bloco['operacionais'] === $bloco['total'])
                        {{-- Grupo recolhido por padrão: o que é urgente já está no bloco de atenção
                             acima, então abrir 91 linhas de saída só empurra a busca pra fora da tela.
                             A linha do grupo mostra contagem e uma prévia dos nomes — fechado precisa
                             ter cara de linha clicável e dizer o que tem dentro. --}}
                        <tbody class="status-grupo divide-y divide-gray-100"
                               data-familia="{{ $bloco['chave'] }}" data-aberto="0">
                            <tr class="status-grupo-linha cursor-pointer select-none border-b border-gray-200"
                                style="background-color: var(--ui-surface-muted)" tabindex="0" role="button" aria-expanded="false">
                                <td class="px-3 py-2" colspan="4">
                                    <span class="flex items-center justify-between gap-3">
                                        <span class="flex items-center gap-2 min-w-0">
                                            <svg class="status-chevron w-3.5 h-3.5 text-gray-400 shrink-0 transition" fill="none" stroke="currentColor" stroke-width="2.5" viewBox="0 0 24 24">
                                                <path stroke-linecap="round" stroke-linejoin="round" d="M8.25 4.5l7.5 7.5-7.5 7.5"/>
                                            </svg>
                                            <span class="w-2 h-2 rounded-full shrink-0" style="background-color: {{ $tudoOk ? '#047857' : $bloco['itens']->sortByDesc(fn ($i) => $gravidade[$i->status] ?? 0)->first()->cor_hex }}"></span>
                                            <span class="text-[10px] font-semibold text-gray-500 uppercase tracking-widest truncate">{{ $bloco['titulo'] }}</span>
                                            <span class="status-hint text-[11px] text-gray-400 truncate hidden sm:inline">
                                                {{ $bloco['itens']->take(3)->pluck('nome')->join(' · ') }}{{ $bloco['total'] > 3 ? ' · +'.($bloco['total'] - 3) : '' }}
                                            </span>
                                        </span>
                                        {{-- Sob filtro o JS troca por "N de TOTAL": manter 12/13 num grupo
                                             exibindo 2 linhas faz o cabeçalho contradizer o corpo. --}}
                                        <span class="status-contagem text-[10px] font-semibold {{ $tudoOk ? 'text-gray-400' : 'text-gray-700' }} uppercase tracking-wide tabular-nums whitespace-nowrap"
                                              data-padrao="{{ $bloco['operacionais'] }}/{{ $bloco['total'] }} ok"
                                              data-total="{{ $bloco['total'] }}">
                                            {{ $bloco['operacionais'] }}/{{ $bloco['total'] }} ok
                                        </span>
                                    </span>
                                </td>
                            </tr>

                            @foreach($bloco['itens'] as $i)
                                @php($ok = $i->status === IntegracaoStatus::STATUS_OPERACIONAL)
                                <tr class="status-linha hover:bg-gray-50/50 transition-colors"
                                    data-nome="{{ mb_strtolower($i->nome) }} {{ $i->chave }}"
                                    data-status="{{ $i->status }}">
                                    <td class="px-3 py-2 text-sm {{ $ok ? 'text-gray-700' : 'font-semibold text-gray-900' }}">{{ $i->nome }}</td>
                                    <td class="px-3 py-2" data-label="Status">
                                        {{-- Operacional é ponto + texto cinza; só quem está fora ganha selo
                                             preenchido. 89 selos verdes idênticos escondiam os poucos que
                                             importam — o destaque tem de ser da exceção. --}}
                                        @if($ok)
                                            <span class="inline-flex items-center gap-1.5 text-xs text-gray-500">
                                                <span class="w-2 h-2 rounded-full shrink-0" style="background-color: {{ $i->cor_hex }}"></span>
                                                {{ $i->label }}
                                            </span>
                                        @else
                                            <span class="inline-block whitespace-nowrap px-2 py-0.5 rounded text-[10px] font-bold uppercase tracking-wide text-white"
                                                  style="background-color: {{ $i->cor_hex }}">{{ $i->label }}</span>
                                        @endif
                                    </td>
                                    {{-- Célula vazia, não "—", quando está tudo certo: 89 travessões
                                         empilhados viram uma coluna de ruído. O travessão fica só onde
                                         o dado é esperado e falta (fonte com problema sem detecção).
                                         Sem conteúdo, a célula também perde o `data-label` e some no
                                         mobile — senão cada card ganhava "DESDE"/"OBSERVAÇÃO" em branco. --}}
                                    @php($temDesde = $i->detectado_em !== null || ! $ok)
                                    <td class="px-3 py-2 text-xs text-gray-500 {{ $temDesde ? '' : 'status-celula-vazia' }}"
                                        @if($temDesde) data-label="Desde" @endif>
                                        @if($i->detectado_em)
                                            {{ $i->detectado_em->locale('pt_BR')->diffForHumans() }}
                                        @elseif(! $ok)
                                            <span class="text-gray-400">—</span>
                                        @endif
                                    </td>
                                    @php($painelCobertura = $paineisCobertura[$i->chave] ?? null)
                                    @php($temObs = $i->mensagem !== null || ! $ok || $painelCobertura !== null)
                                    <td class="px-3 py-2 text-xs text-gray-600 {{ $temObs ? '' : 'status-celula-vazia' }}"
                                        @if($temObs) data-label="Observação" @endif>
                                        @if($i->mensagem)
                                            <span class="block whitespace-pre-line">{{ $i->mensagem }}</span>
                                        @endif
                                        @if($previsaoVisivel($i))
                                            <span class="block font-medium text-gray-700">Previsão de disponibilidade: {{ $i->previsao_disponibilidade_em->format('d/m/Y') }}.</span>
                                        @endif
                                        {{-- Cobertura parcial: o estado da linha é "operacional" e continua
                                             correto — quem não é atendido é a UF da sede, não a integração.
                                             O botão abre o mesmo painel pesquisável da vitrine. --}}
                                        @if($painelCobertura)
                                            <span class="block">{{ $painelCobertura['nota'] }}</span>
                                            <button type="button"
                                                    onclick="window.{{ $painelCobertura['fn'] }}&&window.{{ $painelCobertura['fn'] }}({{ isset($painelCobertura['arg']) ? "'".$painelCobertura['arg']."'" : '' }})"
                                                    class="mt-1 inline-flex items-center gap-1 rounded border px-1.5 py-0.5 text-[10px] font-semibold hover:bg-gray-100"
                                                    style="background-color:var(--ui-surface-muted);color:var(--ui-text-soft);border-color:var(--ui-border-soft);text-decoration:underline dotted;text-underline-offset:2px">{{ $painelCobertura['rotulo'] }}</button>
                                        @endif
                                        {{-- Explica o que o sistema faz por conta própria: sem isso o usuário
                                             acha que precisa tentar de novo (e pagar de novo). --}}
                                        @if($i->status === IntegracaoStatus::STATUS_FORA)
                                            <span class="block">Consulta suspensa enquanto a origem não responde — não é cobrada.</span>
                                        @elseif($i->status === IntegracaoStatus::STATUS_DEGRADADO)
                                            <span class="block">A origem está respondendo de forma intermitente; a consulta pode demorar mais.</span>
                                        @endif
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    @endforeach

                    <tbody id="status-vazio" data-status-vazio hidden>
                        <tr>
                            <td class="px-3 py-6 text-center text-sm text-gray-500" colspan="4">Nenhuma integração encontrada.</td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </div>
        </div>

        <div class="status-painel" data-status-panel="desenvolvimento" hidden>
            <div class="bg-white rounded border border-gray-300 overflow-hidden">
                <div class="bg-gray-50 px-4 py-2 border-b border-gray-200 flex flex-wrap items-center justify-between gap-2">
                    <div>
                        <span class="block text-[10px] font-semibold text-gray-500 uppercase tracking-widest">Fontes em desenvolvimento</span>
                        <span class="block text-[11px] text-gray-500 mt-0.5">Integrações que estamos implementando e ficarão disponíveis em breve.</span>
                    </div>
                    <span class="text-[10px] font-semibold text-gray-400 bg-gray-200 px-2 py-0.5 rounded tabular-nums">{{ $totalEmDesenvolvimento }}</span>
                </div>

                <div class="overflow-x-auto">
                    <table class="status-tabela w-full tabela-cards" id="status-tabela-desenvolvimento">
                        <thead>
                            <tr class="border-b border-gray-300">
                                <th class="px-3 py-2.5 text-left text-[10px] font-semibold text-gray-400 uppercase tracking-wide bg-gray-50">Fonte</th>
                                <th class="px-3 py-2.5 text-left text-[10px] font-semibold text-gray-400 uppercase tracking-wide bg-gray-50 w-52">Etapa</th>
                                <th class="px-3 py-2.5 text-left text-[10px] font-semibold text-gray-400 uppercase tracking-wide bg-gray-50">Observação</th>
                            </tr>
                        </thead>

                        @foreach($blocosDesenvolvimento as $bloco)
                            @continue($bloco['total'] === 0)
                            <tbody class="status-grupo divide-y divide-gray-100"
                                   data-familia="desenvolvimento-{{ $bloco['chave'] }}" data-aberto="0">
                                <tr class="status-grupo-linha cursor-pointer select-none border-b border-gray-200"
                                    style="background-color:var(--ui-surface-muted)" tabindex="0" role="button" aria-expanded="false">
                                    <td class="px-3 py-2" colspan="3">
                                        <span class="flex items-center justify-between gap-3">
                                            <span class="flex items-center gap-2 min-w-0">
                                                <svg class="status-chevron w-3.5 h-3.5 text-gray-400 shrink-0 transition" fill="none" stroke="currentColor" stroke-width="2.5" viewBox="0 0 24 24">
                                                    <path stroke-linecap="round" stroke-linejoin="round" d="M8.25 4.5l7.5 7.5-7.5 7.5"/>
                                                </svg>
                                                <span class="w-2 h-2 rounded-full shrink-0" style="background-color:#64748b"></span>
                                                <span class="text-[10px] font-semibold text-gray-500 uppercase tracking-widest truncate">{{ $bloco['titulo'] }}</span>
                                                <span class="status-hint text-[11px] text-gray-400 truncate hidden sm:inline">
                                                    {{ $bloco['itens']->take(3)->pluck('nome')->join(' · ') }}{{ $bloco['total'] > 3 ? ' · +'.($bloco['total'] - 3) : '' }}
                                                </span>
                                            </span>
                                            <span class="status-contagem text-[10px] font-semibold text-gray-400 uppercase tracking-wide tabular-nums whitespace-nowrap"
                                                  data-padrao="{{ $bloco['total'] }} {{ $bloco['total'] === 1 ? 'fonte' : 'fontes' }}"
                                                  data-total="{{ $bloco['total'] }}">
                                                {{ $bloco['total'] }} {{ $bloco['total'] === 1 ? 'fonte' : 'fontes' }}
                                            </span>
                                        </span>
                                    </td>
                                </tr>

                                @foreach($bloco['itens'] as $i)
                                    <tr class="status-linha hover:bg-gray-50/50 transition-colors"
                                        data-nome="{{ mb_strtolower($i->nome) }} {{ $i->chave }}"
                                        data-status="desenvolvimento">
                                        <td class="px-3 py-2 text-sm text-gray-700">{{ $i->nome }}</td>
                                        <td class="px-3 py-2" data-label="Etapa">
                                            <span class="inline-flex items-center gap-1.5 text-xs text-gray-500">
                                                <span class="w-2 h-2 rounded-full shrink-0" style="background-color:#64748b"></span>
                                                Em desenvolvimento
                                            </span>
                                        </td>
                                        <td class="px-3 py-2 text-xs text-gray-600" data-label="Observação">
                                            @if($i->mensagem)
                                                <span class="block whitespace-pre-line">{{ $i->mensagem }}</span>
                                            @endif
                                            @if($previsaoVisivel($i))
                                                <span class="block font-medium text-gray-700">Previsão de disponibilidade: {{ $i->previsao_disponibilidade_em->format('d/m/Y') }}.</span>
                                            @endif
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        @endforeach

                        <tbody data-status-vazio hidden>
                            <tr><td class="px-3 py-6 text-center text-sm text-gray-500" colspan="3">Nenhuma integração encontrada.</td></tr>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>
</div>

{{-- Painel de cobertura da CEAT — o MESMO da vitrine (`/app/consultas`), incluído aqui porque a
     pergunta "por que a minha consulta não roda se está operacional?" nasce nesta tela. Ele se
     registra sozinho em `window.abrirCoberturaCeat`, que é o que o botão da linha chama. --}}
@include('autenticado.partials.cobertura-ceat')
@include('autenticado.partials.cobertura-onr')

<style>
    /* Recolher/expandir é atributo no <tbody>: sem isso cada linha precisaria de style próprio, e
       o `display:block` do `.tabela-cards` (mobile) venceria o `hidden`. */
    .status-tabela tbody[data-aberto="0"] tr.status-linha { display: none !important; }
    .status-tabela tbody[data-aberto="1"] .status-chevron { transform: rotate(90deg); }
    /* Prévia dos nomes só faz sentido fechado — aberto, os nomes estão logo abaixo. */
    .status-tabela tbody[data-aberto="1"] .status-hint { display: none; }
    .status-tabela .status-grupo-linha:hover { background-color: var(--ui-canvas) !important; }
    /* No card mobile, célula sem dado não vira linha em branco (o .tabela-cards empilha td a td). */
    @media (max-width: 767px) {
        .status-tabela td.status-celula-vazia { display: none; }
    }
    /* KPI ativo do filtro: anel escuro, sem depender de classe Tailwind gerada em runtime. */
    .status-kpi[aria-pressed="true"] { outline: 2px solid var(--ui-action); outline-offset: -2px; }
    .status-tab { color: var(--ui-text-muted); background-color: var(--ui-surface-muted); border-bottom: 2px solid transparent; }
    .status-tab[aria-selected="true"] { color: var(--ui-action); background-color: var(--ui-surface); border-bottom-color: #1e4679; }
</style>

<script>
    // Abas, busca, KPI e recolhimento por família. IIFE, e não
    // `window._spaScriptInitializers`: scripts inline são recriados pelo SPA a cada navegação.
    (function () {
        var campo = document.getElementById('status-busca');
        if (!campo) return;

        var kpis = Array.prototype.slice.call(document.querySelectorAll('.status-kpi'));
        var tabs = Array.prototype.slice.call(document.querySelectorAll('[data-status-tab]'));
        var paineis = Array.prototype.slice.call(document.querySelectorAll('[data-status-panel]'));
        var todosGrupos = Array.prototype.slice.call(document.querySelectorAll('.status-tabela tbody.status-grupo'));
        var resumo = document.getElementById('status-busca-resumo');
        var botaoTudo = document.getElementById('status-toggle-tudo');
        var statusAtivo = '';
        var abaAtiva = 'disponiveis';

        function painelAtual() {
            return document.querySelector('[data-status-panel="' + abaAtiva + '"]');
        }

        function gruposAtuais() {
            var painel = painelAtual();
            return painel ? Array.prototype.slice.call(painel.querySelectorAll('tbody.status-grupo')) : [];
        }

        function abrir(grupo, aberto) {
            grupo.dataset.aberto = aberto ? '1' : '0';
            var linha = grupo.querySelector('.status-grupo-linha');
            if (linha) linha.setAttribute('aria-expanded', String(aberto));
        }

        function aplicar() {
            var termo = campo.value.trim().toLowerCase();
            var filtroStatus = abaAtiva === 'disponiveis' ? statusAtivo : '';
            var filtrando = termo !== '' || filtroStatus !== '';
            var achou = 0;
            var painel = painelAtual();
            var grupos = gruposAtuais();
            var vazio = painel ? painel.querySelector('[data-status-vazio]') : null;

            grupos.forEach(function (grupo) {
                var visiveis = 0;

                grupo.querySelectorAll('tr.status-linha').forEach(function (linha) {
                    var bate = (termo === '' || (linha.dataset.nome || '').indexOf(termo) !== -1)
                        && (filtroStatus === '' || linha.dataset.status === filtroStatus);
                    // `hidden` perde para o display de tabela (e para o `display:block` do
                    // .tabela-cards no mobile) — esconder pelo style é o único jeito confiável.
                    linha.style.display = bate ? '' : 'none';
                    if (bate) visiveis++;
                });

                var contagem = grupo.querySelector('.status-contagem');
                if (contagem) {
                    contagem.textContent = filtrando
                        ? visiveis + ' de ' + contagem.dataset.total
                        : contagem.dataset.padrao;
                }

                grupo.style.display = visiveis > 0 ? '' : 'none';
                // Filtrando, abre o grupo que tem resultado; sem filtro, tudo volta a recolher —
                // o estado natural desta tela é o índice de famílias, não 91 linhas.
                abrir(grupo, filtrando ? visiveis > 0 : false);
                achou += visiveis;
            });

            if (vazio) vazio.hidden = achou > 0;
            resumo.hidden = !filtrando;
            resumo.textContent = achou + (achou === 1 ? ' integração encontrada' : ' integrações encontradas');
            sincronizarBotaoTudo();
        }

        function sincronizarBotaoTudo() {
            var grupos = gruposAtuais();
            var visiveis = grupos.filter(function (g) { return g.style.display !== 'none'; });
            var todosAbertos = visiveis.length > 0 && visiveis.every(function (g) { return g.dataset.aberto === '1'; });
            botaoTudo.textContent = todosAbertos ? 'Recolher tudo' : 'Expandir tudo';
        }

        function selecionarAba(aba) {
            abaAtiva = aba;
            paineis.forEach(function (painel) {
                painel.hidden = painel.dataset.statusPanel !== aba;
            });
            tabs.forEach(function (tab) {
                tab.setAttribute('aria-selected', String(tab.dataset.statusTab === aba));
            });

            if (aba === 'desenvolvimento') {
                statusAtivo = '';
                kpis.forEach(function (k) { k.setAttribute('aria-pressed', 'false'); });
                campo.placeholder = 'Buscar fonte em desenvolvimento…';
            } else {
                campo.placeholder = 'Buscar integração (ex.: CND, TJSP, FGTS)…';
            }

            aplicar();
        }

        campo.addEventListener('input', aplicar);

        tabs.forEach(function (tab) {
            tab.addEventListener('click', function () { selecionarAba(tab.dataset.statusTab); });
        });

        kpis.forEach(function (kpi) {
            kpi.setAttribute('aria-pressed', 'false');
            kpi.addEventListener('click', function () {
                // Clicar no KPI ativo desliga o filtro: é o mesmo controle, não precisa de "limpar".
                selecionarAba('disponiveis');
                statusAtivo = statusAtivo === kpi.dataset.status ? '' : kpi.dataset.status;
                kpis.forEach(function (k) {
                    k.setAttribute('aria-pressed', String(k.dataset.status === statusAtivo));
                });
                aplicar();
            });
        });

        todosGrupos.forEach(function (grupo) {
            var linha = grupo.querySelector('.status-grupo-linha');
            if (!linha) return;

            function alternar() {
                abrir(grupo, grupo.dataset.aberto !== '1');
                sincronizarBotaoTudo();
            }

            linha.addEventListener('click', alternar);
            linha.addEventListener('keydown', function (e) {
                if (e.key === 'Enter' || e.key === ' ') {
                    e.preventDefault();
                    alternar();
                }
            });
        });

        botaoTudo.addEventListener('click', function () {
            var expandir = botaoTudo.textContent.trim() === 'Expandir tudo';
            gruposAtuais().forEach(function (g) {
                if (g.style.display !== 'none') abrir(g, expandir);
            });
            sincronizarBotaoTudo();
        });

        selecionarAba('disponiveis');
    })();
</script>
