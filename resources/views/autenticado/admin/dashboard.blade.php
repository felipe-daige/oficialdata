@php
    $fmtR = fn ($valor) => 'R$ '.number_format((float) $valor, 2, ',', '.');
    $fmtN = fn ($valor) => number_format((float) $valor, 0, ',', '.');
    $periodos = ['30' => '30 dias', '90' => '90 dias', '365' => '12 meses', 'tudo' => 'Todo o histórico'];
    $periodoLabel = $periodos[$m['periodo']] ?? '30 dias';
    $precos = app(\App\Services\PricingCatalogService::class);
    $saldoUsuarios = ($m['creditos']['saldo_base']);
    $saldoVendido = ($m['creditos']['vendidos']);
    $saldoConsumido = ($m['creditos']['consumidos']);
    $disco = $operacao['disco'];
    $filasAbertas = collect($filas)->where('quantidade', '>', 0);
    $totalAlertas = $filasAbertas->count() + ($disco['status'] === 'saudavel' ? 0 : 1);
    // Vermelho só quando o que está aberto bloqueia alguém; senão âmbar. O selo tem de concordar
    // com a cor dos pontos abaixo dele, senão vira decoração.
    $temBloqueio = $filasAbertas->where('bloqueante', true)->isNotEmpty() || $disco['status'] !== 'saudavel';
    $corAlerta = $totalAlertas === 0 ? '#047857' : ($temBloqueio ? '#b91c1c' : '#b45309');
    // Subtítulo do card de MRR: diz quantos pagam E quanto ficou de fora, para o número menor não
    // parecer queda de receita. O que saiu continua visível — no modal, com nome e motivo.
    $mrrFora = $auditoria['mrr']['total_geral'] - $auditoria['mrr']['total'];
    $auditoriaResumoMrr = $auditoria['mrr']['contagem_pagante'] === $auditoria['mrr']['contagem']
        ? $fmtN($auditoria['mrr']['contagem']).' cliente(s) com mensalidade'
        // Cliente em cortesia administrativa conta como cliente e não como mensalidade: dizer
        // "3 pagantes" com dois a R$ 0 é o mesmo vício do número antigo, de escala menor.
        : $fmtN($auditoria['mrr']['contagem_pagante']).' de '.$fmtN($auditoria['mrr']['contagem']).' cliente(s) com mensalidade';
    $auditoriaResumoMrr .= $mrrFora > 0 ? ' · '.$fmtR($mrrFora).' interno/vencido fora' : '';
    $ultimaCompra = $m['receita']['ultima_compra_em']
        ? \Carbon\Carbon::parse($m['receita']['ultima_compra_em'])->format('d/m/Y H:i')
        : 'nenhuma compra aprovada';
@endphp

<div class="min-h-screen bg-gray-100">
    {{-- Largura TOTAL do shell: com a sidebar retrátil, o espaço que ela devolve ao recolher
         tem que virar conteúdo, não margem morta. O respiro fica no padding. --}}
    <div class="admin-page w-full px-4 sm:px-6 lg:px-8 py-4 sm:py-8">
        <div class="mb-4 sm:mb-6 flex flex-col sm:flex-row sm:items-start sm:justify-between gap-2">
            <div>
                <h1 class="text-xl sm:text-2xl font-bold text-gray-900">Admin — Visão Geral</h1>
                <p class="text-sm text-gray-500 mt-0.5">Indicadores essenciais do negócio e pontos que precisam de atenção.</p>
            </div>
            <span class="text-sm text-gray-500 whitespace-nowrap">Atualizado em {{ \App\Support\HoraBr::agora() }}</span>
        </div>

        @include('autenticado.admin.partials.nav', ['tab' => 'visao'])

        <form method="GET" class="bg-white rounded border border-gray-300 overflow-hidden mb-4" data-mobile-filters>
            <div class="bg-gray-50 px-4 py-2 border-b border-gray-200">
                <p class="text-lg font-semibold text-gray-900">Período de análise</p>
            </div>
            <div class="p-3 flex flex-col min-[420px]:flex-row min-[420px]:items-center gap-3">
                <label for="admin-periodo" class="text-sm text-gray-600 min-[420px]:mr-auto">Novos usuários, receita aprovada e uso do produto</label>
                <select id="admin-periodo" name="periodo" onchange="this.form.submit()" class="auth-control w-full min-[420px]:w-52 text-sm px-3 border border-gray-300 rounded bg-white focus:border-gray-400 focus:ring-1 focus:ring-gray-400">
                    @foreach($periodos as $codigo => $label)
                        <option value="{{ $codigo }}" @selected($m['periodo'] === $codigo)>{{ $label }}</option>
                    @endforeach
                </select>
            </div>
        </form>

        <section class="bg-white rounded border border-gray-300 overflow-hidden mb-4" aria-labelledby="resumo-negocio-titulo">
            <div class="bg-gray-50 px-4 py-2 border-b border-gray-200 flex items-center justify-between gap-3">
                <h2 id="resumo-negocio-titulo" class="text-lg font-semibold text-gray-900">Resumo do negócio</h2>
                <span class="text-sm text-gray-500">{{ $periodoLabel }}</span>
            </div>
            {{-- Os dois cards de dinheiro abrem auditoria (4º item da tupla = id do modal). O número
                 grande de um KPI comercial precisa dizer de ONDE veio: o MRR já foi confundido com
                 receita real porque somava concessão de admin e conta de demonstração como cliente
                 pagante. Abre por `onclick` inline — regra dura do DS, nada de listener em JS-file,
                 que o nginx serve com 1h de cache. --}}
            <div class="grid grid-cols-2 lg:grid-cols-4">
                @foreach([
                    ['Usuários', $fmtN($m['crescimento']['total_usuarios']), $fmtN($m['crescimento']['novos']).' novos no período · '.$fmtN($m['crescimento']['ativos']).' ativos em 30d', null],
                    ['Receita aprovada', $fmtR($m['receita']['aprovada_periodo']), $fmtR($m['receita']['aprovada_total']).' acumulados', 'modal-auditoria-receita'],
                    ['MRR de clientes', $fmtR($m['receita']['mrr']), $auditoriaResumoMrr, 'modal-auditoria-mrr'],
                    ['Saldo dos usuários', $fmtR($saldoUsuarios), $fmtR($saldoVendido).' vendidos · '.$fmtR($saldoConsumido).' consumidos', null],
                ] as [$rotulo, $valor, $detalhe, $modalId])
                    <{{ $modalId ? 'button' : 'div' }}
                        @if($modalId)
                            type="button" onclick="window.modalPainel('{{ $modalId }}', true)"
                            aria-haspopup="dialog" title="Ver de onde vem este número"
                        @endif
                        @class([
                            'p-3 sm:p-4 min-w-0',
                            'text-left w-full transition-colors hover:bg-gray-50' => $modalId,
                            'border-l border-gray-200' => $loop->index % 2 === 1,
                            'border-t border-gray-200' => $loop->index >= 2,
                            'lg:border-l lg:border-gray-200' => ! $loop->first,
                            'lg:border-t-0' => $loop->index >= 2,
                        ])>
                        <p class="text-sm font-semibold text-gray-600">
                            {{ $rotulo }}
                            @if($modalId)
                                {{-- Affordance explícita: sem ela o card não se anuncia clicável. --}}
                                {{-- Alinhamento por estilo inline: `-mt-0.5` não está no CSS compilado, e classe Tailwind
                                     ausente falha em silêncio (o ícone ficaria desalinhado sem erro nenhum). --}}
                                <svg class="inline-block w-3.5 h-3.5 text-gray-400" style="vertical-align: -2px" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true">
                                    <circle cx="12" cy="12" r="9"/><path stroke-linecap="round" d="M12 16v-4M12 8.5h.01"/>
                                </svg>
                            @endif
                        </p>
                        <p class="text-lg sm:text-xl font-bold text-gray-900 mt-0.5 truncate">{{ $valor }}</p>
                        <p class="text-sm text-gray-500 mt-0.5 leading-snug">{{ $detalhe }}</p>
                    </{{ $modalId ? 'button' : 'div' }}>
                @endforeach
            </div>
        </section>

        <section class="bg-white rounded border border-gray-300 overflow-hidden mb-4" aria-labelledby="fila-titulo">
            <div class="bg-gray-50 px-4 py-2 border-b border-gray-200 flex items-center justify-between gap-3">
                <h2 id="fila-titulo" class="text-lg font-semibold text-gray-900">Precisa de você agora</h2>
                <span class="inline-flex whitespace-nowrap px-2 py-0.5 rounded text-sm font-semibold text-white" style="background-color:{{ $corAlerta }}">
                    {{ $totalAlertas > 0 ? $totalAlertas.' ponto(s) de atenção' : 'Tudo em ordem' }}
                </span>
            </div>

            {{-- Uma linha por fila, na ordem do custo de deixar parado. Fila zerada continua na
                 lista, em verde: sumir quando zera esconde a informação de que ela foi checada. --}}
            <ul class="divide-y divide-gray-200">
                @foreach($filas as $f)
                    @php
                        $aberta = $f['quantidade'] > 0;
                        $cor = ! $aberta ? '#047857' : ($f['bloqueante'] ? '#b91c1c' : '#b45309');
                    @endphp
                    <li>
                        <a href="{{ $f['rota'] }}" data-link class="flex items-center gap-3 px-4 py-3 hover:bg-gray-50">
                            <span class="w-2.5 h-2.5 rounded-full shrink-0" style="background-color:{{ $cor }}"></span>
                            <span class="min-w-0 flex-1">
                                <span class="block text-sm font-semibold text-gray-900">{{ $f['rotulo'] }}</span>
                                <span class="block text-sm text-gray-500 leading-snug">{{ $f['detalhe'] }}</span>
                            </span>
                            <span class="text-lg font-bold tabular-nums shrink-0" style="color:{{ $cor }}">{{ $fmtN($f['quantidade']) }}</span>
                            <span class="text-gray-300 shrink-0" aria-hidden="true">›</span>
                        </a>
                    </li>
                @endforeach

                <li>
                    <a href="{{ route('app.admin.armazenamento.index') }}" data-link class="flex items-center gap-3 px-4 py-3 hover:bg-gray-50">
                        <span class="w-2.5 h-2.5 rounded-full shrink-0" style="background-color:{{ $disco['status_cor'] }}"></span>
                        <span class="min-w-0 flex-1">
                            <span class="block text-sm font-semibold text-gray-900">Disco da VPS — {{ $disco['status_label'] }}</span>
                            <span class="block text-sm text-gray-500 leading-snug">
                                @if($disco['disponivel'])
                                    {{ number_format((float) $disco['percentual'], 1, ',', '.') }}% ocupado · {{ $disco['usado_formatado'] }} de {{ $disco['total_formatado'] }}
                                @else
                                    a capacidade física não pôde ser lida
                                @endif
                            </span>
                        </span>
                        <span class="text-sm font-bold text-gray-900 shrink-0">{{ $disco['livre_formatado'] }} livres</span>
                        <span class="text-gray-300 shrink-0" aria-hidden="true">›</span>
                    </a>
                </li>

                @php
                    // Gasto de infra que não passa pelo saldo do cliente: sem teto ele não tem
                    // freio nenhum, e é essa a condição que merece âmbar — não o valor em si.
                    $_mapas = $operacao['mapas'] ?? ['custo' => 0.0, 'teto' => 0.0, 'atingido' => false];
                    $_mapasPct = ($_mapas['teto'] ?? 0) > 0
                        ? min(100, round($_mapas['custo'] / $_mapas['teto'] * 100, 1))
                        : null;
                    $_mapasCor = $_mapas['atingido'] ? '#991b1b'
                        : ($_mapasPct === null ? '#b45309' : ($_mapasPct >= 70 ? '#b45309' : '#166534'));
                @endphp
                <li>
                    <a href="{{ route('app.admin.mapas.index') }}" data-link class="flex items-center gap-3 px-4 py-3 hover:bg-gray-50">
                        <span class="w-2.5 h-2.5 rounded-full shrink-0" style="background-color:{{ $_mapasCor }}"></span>
                        <span class="min-w-0 flex-1">
                            <span class="block text-sm font-semibold text-gray-900">
                                Google Maps — {{ $_mapas['atingido'] ? 'teto atingido' : ($_mapasPct === null ? 'sem teto definido' : 'dentro do teto') }}
                            </span>
                            <span class="block text-sm text-gray-500 leading-snug">
                                @if($_mapas['atingido'])
                                    a prévia de endereço parou de emitir imagem
                                @elseif($_mapasPct === null)
                                    gasto sem freio — defina um teto mensal
                                @else
                                    {{ $_mapasPct }}% de R$ {{ number_format($_mapas['teto'], 2, ',', '.') }} no mês
                                @endif
                            </span>
                        </span>
                        <span class="text-sm font-bold text-gray-900 shrink-0">R$ {{ number_format($_mapas['custo'], 2, ',', '.') }}</span>
                        <span class="text-gray-300 shrink-0" aria-hidden="true">›</span>
                    </a>
                </li>
            </ul>

            @if(($operacao['integracoes_auto_fora'] ?? 0) > 0)
                {{-- Só o que a linha acima NÃO diz: quantas o BREAKER fechou sozinho. Separa "a
                     origem caiu agora" de "alguém desligou de propósito" — são reações diferentes.
                     Repetir aqui a contagem de problemas já criou contradição na tela, porque
                     `problemasCount()` não aplica o overlay de pausa por env. --}}
                <div class="border-t border-gray-200 px-4 py-2.5 text-sm text-gray-500">
                    {{ $fmtN($operacao['integracoes_auto_fora']) }} fechada(s) pela detecção automática — a origem caiu e a venda já está bloqueada.
                </div>
            @endif
        </section>

        <div class="grid grid-cols-1 lg:grid-cols-2 gap-4">
            <section class="bg-white rounded border border-gray-300 overflow-hidden" aria-labelledby="comercial-titulo">
                <div class="bg-gray-50 px-4 py-2 border-b border-gray-200 flex items-center justify-between gap-3">
                    <h2 id="comercial-titulo" class="text-lg font-semibold text-gray-900">Comercial e conversão</h2>
                    <a href="{{ route('app.admin.usuarios.index') }}" data-link class="text-sm text-gray-500 hover:text-gray-900 hover:underline">Ver usuários</a>
                </div>
                <div class="grid grid-cols-2">
                    @foreach([
                        ['Trials em curso', $fmtN($m['trial']['em_curso']), 'fotografia atual'],
                        ['Convertidos', $fmtN($m['trial']['convertidos']), 'compra confirmada'],
                        ['Conversão do trial', number_format((float) $m['trial']['taxa_conversao'], 1, ',', '.').'%', $fmtN($m['trial']['total']).' trials usados'],
                        ['Assinaturas ativas', $fmtN($m['receita']['assinaturas_ativas']), $fmtN($m['receita']['recargas_ativas']).' recarga(s) ativa(s)'],
                    ] as [$rotulo, $valor, $detalhe])
                        <div @class([
                            'p-3 sm:p-4',
                            'border-l border-gray-200' => $loop->index % 2 === 1,
                            'border-t border-gray-200' => $loop->index >= 2,
                        ])>
                            <p class="text-sm font-semibold text-gray-600">{{ $rotulo }}</p>
                            <p class="text-lg font-bold text-gray-900 mt-0.5">{{ $valor }}</p>
                            <p class="text-sm text-gray-500">{{ $detalhe }}</p>
                        </div>
                    @endforeach
                </div>
                <div class="border-t border-gray-200 px-4 py-2.5 text-sm text-gray-500">
                    {{ $fmtN($m['trial']['expirados']) }} trial(s) expirado(s) · última compra: {{ $ultimaCompra }}
                </div>
            </section>

            <section class="bg-white rounded border border-gray-300 overflow-hidden" aria-labelledby="uso-produto-titulo">
                <div class="bg-gray-50 px-4 py-2 border-b border-gray-200 flex items-center justify-between gap-3">
                    <h2 id="uso-produto-titulo" class="text-lg font-semibold text-gray-900">Uso do produto</h2>
                    <span class="text-sm text-gray-500">{{ $periodoLabel }}</span>
                </div>
                <div class="grid grid-cols-2">
                    @foreach([
                        ['Consultas CNPJ', $fmtN($m['uso']['consultas']), 'lotes iniciados'],
                        ['Importações', $fmtN($m['uso']['importacoes']), 'EFD + XML'],
                        ['Clearance', $fmtN($m['uso']['clearance']), 'NF-e + CT-e'],
                        ['Monitoramentos', $fmtN($m['uso']['monitoramentos_ativos']), 'ativos agora'],
                    ] as [$rotulo, $valor, $detalhe])
                        <div @class([
                            'p-3 sm:p-4',
                            'border-l border-gray-200' => $loop->index % 2 === 1,
                            'border-t border-gray-200' => $loop->index >= 2,
                        ])>
                            <p class="text-sm font-semibold text-gray-600">{{ $rotulo }}</p>
                            <p class="text-lg font-bold text-gray-900 mt-0.5">{{ $valor }}</p>
                            <p class="text-sm text-gray-500">{{ $detalhe }}</p>
                        </div>
                    @endforeach
                </div>
                <div class="border-t border-gray-200 px-4 py-2.5 text-sm text-gray-500">
                    Saldo acumulado: {{ $fmtR($saldoVendido) }} vendido · {{ $fmtR($saldoConsumido) }} consumido
                </div>
            </section>
        </div>
    </div>
</div>

{{-- Auditoria dos dois cards de dinheiro. Renderizada na própria página (sem rota, sem fetch):
     são poucas linhas, e assim a explicação do número chega junto com o número — não depende de
     uma segunda requisição nem de JS-file, que o nginx serve com 1h de cache. --}}
@include('autenticado.admin.partials.auditoria-mrr', ['mrr' => $auditoria['mrr'], 'fmtR' => $fmtR])
@include('autenticado.admin.partials.auditoria-receita', ['receita' => $auditoria['receita'], 'fmtR' => $fmtR])
