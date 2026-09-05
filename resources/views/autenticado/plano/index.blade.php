{{--
    /app/faixa-comercial — "Consumo e faixa".

    A pergunta desta tela é UMA: para onde foi o meu saldo, e que desconto ele encontra. Recarga
    não mora aqui (é /app/saldo, e o chip de saldo da topbar é a porta) — o que existia de vitrine
    duplicada saiu para a tela não competir consigo mesma.

    🔴 Todo número de dinheiro vem do ledger via `ExtratoConsumoService`. Não reintroduzir
    `creditos_cobrados` do lote: é bruto de abertura, ignora estorno e desconhece 4 produtos.
--}}
@php
    $__periodos = [
        ['chave' => 'mes', 'label' => 'Este mês'],
        ['chave' => '6m', 'label' => 'Últimos 6 meses'],
        ['chave' => 'tudo', 'label' => 'Todo o histórico'],
    ];
    $__periodoAtual = $periodo['chave'];
    $__acao = '#1e4679';
@endphp

<div class="min-h-screen bg-gray-100">
    {{-- Largura TOTAL do shell: com a sidebar retrátil, o espaço que ela devolve ao recolher
         tem que virar conteúdo, não margem morta. O respiro fica no padding. --}}
    <div class="w-full px-4 sm:px-6 lg:px-8 py-4 sm:py-8 space-y-6">

        <x-abas-pagina familia="financeiro" atual="consumo"
            descricao="Para onde o seu saldo foi, produto por produto, e a faixa de desconto que o seu plano e o seu volume alcançam." />

        @if(($trialResumo['is_active'] ?? false) || ($trialResumo['is_expired'] ?? false))
            <div class="bg-white rounded border border-gray-300 p-4 border-l-4" style="border-left-color: {{ ($trialResumo['is_active'] ?? false) ? 'var(--ui-tint-action-text)' : 'var(--ui-tint-amber-text)' }}">
                <p class="text-[10px] font-semibold text-gray-400 uppercase tracking-wide">Saldo promocional</p>
                @if($trialResumo['is_active'] ?? false)
                    <p class="mt-2 text-sm text-gray-700">
                        Você recebeu @brl((($trialResumo['granted'] ?? 0))) em saldo grátis.
                        Restam @brl((($trialResumo['remaining'] ?? 0))) até {{ optional($trialResumo['expires_at'])->format('d/m/Y H:i') }}.
                    </p>
                @else
                    <p class="mt-2 text-sm text-gray-700">
                        O trial expirou em {{ optional($trialResumo['expires_at'])->format('d/m/Y H:i') }}.
                        Saldo pago continua válido normalmente.
                    </p>
                @endif
            </div>
        @endif

        {{-- Período: link de verdade (deep link + voltar do SPA), não toggle de display. --}}
        <div class="bg-white rounded border border-gray-300 px-4 py-3 flex flex-wrap items-center gap-2">
            <span class="text-[10px] font-semibold text-gray-400 uppercase tracking-wide mr-1">Período</span>
            @foreach($__periodos as $__p)
                @php $__ativo = $__periodoAtual === $__p['chave']; @endphp
                <a href="/app/faixa-comercial?periodo={{ $__p['chave'] }}" data-link data-no-active
                   @if($__ativo) aria-current="page" @endif
                   class="inline-flex items-center px-3 py-1.5 rounded text-[12px] font-semibold border transition-colors {{ $__ativo ? 'text-white' : 'text-gray-600 hover:bg-gray-50' }}"
                   style="{{ $__ativo ? 'background-color: '.$__acao.'; border-color: '.$__acao : 'border-color: var(--ui-border)' }}">{{ $__p['label'] }}</a>
            @endforeach
            @if(! in_array($__periodoAtual, ['mes', '6m', 'tudo'], true))
                <span class="inline-flex items-center px-3 py-1.5 rounded text-[12px] font-semibold text-white" style="background-color: {{ $__acao }}">{{ $periodo['label'] }}</span>
                <a href="/app/faixa-comercial?periodo=6m" data-link data-no-active class="text-[11px] text-gray-500 hover:text-gray-900 hover:underline">limpar</a>
            @endif
        </div>

        <div class="bg-white rounded border border-gray-300 overflow-hidden">
            <div class="grid grid-cols-2 lg:grid-cols-4 divide-x divide-y lg:divide-y-0 divide-gray-200">
                <div class="p-4 sm:p-6">
                    <p class="text-[10px] font-semibold text-gray-400 uppercase tracking-wide mb-1">Saldo atual</p>
                    <p class="text-lg sm:text-xl font-bold text-gray-900">@brl(($saldoAtual))</p>
                    <p class="text-[11px] text-gray-500 mt-1">disponível para consultas</p>
                </div>
                <div class="p-4 sm:p-6">
                    <p class="text-[10px] font-semibold text-gray-400 uppercase tracking-wide mb-1">Consumido no período</p>
                    <p class="text-lg sm:text-xl font-bold text-gray-900">@brl(($resumo['consumo']))</p>
                    <p class="text-[11px] text-gray-500 mt-1">{{ strtolower($periodo['label']) }}, já sem os estornos</p>
                </div>
                <div class="p-4 sm:p-6">
                    <p class="text-[10px] font-semibold text-gray-400 uppercase tracking-wide mb-1">Devolvido em estorno</p>
                    <p class="text-lg sm:text-xl font-bold" style="color: {{ $resumo['estornado'] > 0 ? 'var(--ui-tint-green-text)' : 'var(--ui-text)' }}">@brl(($resumo['estornado']))</p>
                    <p class="text-[11px] text-gray-500 mt-1">fonte que falhou não fica paga</p>
                </div>
                <div class="p-4 sm:p-6">
                    <p class="text-[10px] font-semibold text-gray-400 uppercase tracking-wide mb-1">Consultas cobradas</p>
                    <p class="text-lg sm:text-xl font-bold text-gray-900">{{ number_format($resumo['consultas'], 0, ',', '.') }}</p>
                    <p class="text-[11px] text-gray-500 mt-1">
                        @if($resumo['consultas'] > 0)
                            @brl(($resumo['custo_medio'])) por consulta, em média
                        @else
                            nenhuma consulta paga no período
                        @endif
                    </p>
                </div>
            </div>
        </div>

        <div class="grid grid-cols-1 lg:grid-cols-3 gap-6 items-start">
            <div class="lg:col-span-2 space-y-6">

                {{-- Rateio: a resposta da página. Estorno abate o grupo que o gerou, senão a soma
                     das barras não bate com o KPI de consumo. --}}
                <div class="bg-white rounded border border-gray-300 overflow-hidden">
                    <div class="bg-gray-50 px-4 py-2 border-b border-gray-200 flex items-center justify-between gap-3">
                        <span class="text-[10px] font-semibold text-gray-500 uppercase tracking-widest">Para onde foi o saldo</span>
                        <span class="text-[11px] text-gray-500">{{ $periodo['label'] }}</span>
                    </div>
                    @if(count($porProduto) > 0)
                        <div class="p-4 sm:p-6 space-y-4">
                            @foreach($porProduto as $__grupo)
                                <div>
                                    <div class="flex items-end justify-between gap-3 mb-1.5">
                                        <div class="min-w-0">
                                            <p class="text-sm font-semibold text-gray-900 truncate">{{ $__grupo['label'] }}</p>
                                            <p class="text-[11px] text-gray-500">
                                                {{ $__grupo['lancamentos'] }} {{ $__grupo['lancamentos'] === 1 ? 'cobrança' : 'cobranças' }}
                                                @if($__grupo['estorno'] > 0)
                                                    · @brl(($__grupo['estorno'])) estornados
                                                @endif
                                            </p>
                                        </div>
                                        <div class="text-right shrink-0">
                                            <p class="text-sm font-bold text-gray-900">@brl(($__grupo['liquido']))</p>
                                            <p class="text-[11px] text-gray-400">{{ number_format($__grupo['pct'], 1, ',', '.') }}%</p>
                                        </div>
                                    </div>
                                    <div class="bg-gray-100 rounded-full h-2.5 overflow-hidden">
                                        <div class="h-2.5 rounded-full" style="width: {{ $__grupo['pct'] }}%; background-color: {{ $__grupo['hex'] }}"></div>
                                    </div>
                                </div>
                            @endforeach
                        </div>
                    @else
                        <div class="p-6 text-center text-sm text-gray-500 space-y-2">
                            <p>Nenhum consumo no período.</p>
                            <a href="/app/consultas" data-link class="text-xs text-gray-600 hover:text-gray-900 hover:underline">Fazer uma consulta</a>
                        </div>
                    @endif
                </div>

                {{-- Régua mensal em R$ COM centavos: a versão anterior truncava para inteiro e um
                     mês inteiro de consultas de R$ 0,75 aparecia como "nenhum consumo". --}}
                <div class="bg-white rounded border border-gray-300 overflow-hidden">
                    <div class="bg-gray-50 px-4 py-2 border-b border-gray-200 flex items-center justify-between gap-3">
                        <span class="text-[10px] font-semibold text-gray-500 uppercase tracking-widest">Consumo mês a mês</span>
                        <span class="text-[11px] text-gray-500">clique no mês para filtrar</span>
                    </div>
                    <div class="p-4 sm:p-6 space-y-2">
                        @foreach($consumoMensal as $__mes)
                            <a href="/app/faixa-comercial?periodo={{ $__mes['chave'] }}" data-link data-no-active
                               class="flex items-center gap-3 rounded px-2 py-1 -mx-2 hover:bg-gray-50 transition-colors {{ $__periodoAtual === $__mes['chave'] ? 'bg-gray-50' : '' }}">
                                <span class="text-[11px] text-gray-500 w-14 text-right font-mono shrink-0">{{ $__mes['label'] }}</span>
                                <span class="flex-1 bg-gray-100 rounded-full h-5 overflow-hidden">
                                    <span class="block h-5 rounded-full" style="width: {{ $__mes['pct'] }}%; background-color: {{ $__periodoAtual === $__mes['chave'] ? $__acao : '#94a3b8' }}"></span>
                                </span>
                                <span class="text-[11px] text-gray-600 font-mono w-20 text-right shrink-0">@brl(($__mes['valor']))</span>
                            </a>
                        @endforeach
                    </div>
                </div>

                {{-- Extrato: 1 linha por lançamento do ledger, com link para a origem quando ela
                     tem tela. Entrada de saldo (recarga, plano, trial) vive em /app/saldo. --}}
                <div class="bg-white rounded border border-gray-300 overflow-hidden">
                    <div class="bg-gray-50 px-4 py-2 border-b border-gray-200 flex items-center justify-between gap-3">
                        <span class="text-[10px] font-semibold text-gray-500 uppercase tracking-widest">Lançamentos do período</span>
                        <span class="text-[11px] text-gray-500">
                            @if($extrato['total'] > $extrato['exibindo'])
                                {{ $extrato['exibindo'] }} de {{ number_format($extrato['total'], 0, ',', '.') }} lançamentos
                            @else
                                {{ number_format($extrato['total'], 0, ',', '.') }} {{ $extrato['total'] === 1 ? 'lançamento' : 'lançamentos' }}
                            @endif
                        </span>
                    </div>
                    @if($extrato['exibindo'] > 0)
                        <div class="overflow-x-auto">
                            <table class="min-w-full tabela-cards">
                                <thead>
                                    <tr class="border-b border-gray-300">
                                        <th class="px-3 py-2.5 text-left text-[10px] font-semibold text-gray-400 uppercase tracking-wide bg-gray-50">Data</th>
                                        <th class="px-3 py-2.5 text-left text-[10px] font-semibold text-gray-400 uppercase tracking-wide bg-gray-50">Lançamento</th>
                                        <th class="px-3 py-2.5 text-left text-[10px] font-semibold text-gray-400 uppercase tracking-wide bg-gray-50">Descrição</th>
                                        <th class="px-3 py-2.5 text-right text-[10px] font-semibold text-gray-400 uppercase tracking-wide bg-gray-50">Valor (R$)</th>
                                        <th class="px-3 py-2.5 text-right text-[10px] font-semibold text-gray-400 uppercase tracking-wide bg-gray-50">Saldo após</th>
                                    </tr>
                                </thead>
                                <tbody class="divide-y divide-gray-100">
                                    @foreach($extrato['linhas'] as $__linha)
                                        <tr class="hover:bg-gray-50/50 transition-colors">
                                            <td class="px-3 py-2.5 text-sm text-gray-700 whitespace-nowrap">{{ $__linha['data']->format('d/m/Y H:i') }}</td>
                                            <td class="px-3 py-2.5 text-sm" data-label="Lançamento">
                                                <span class="whitespace-nowrap inline-flex items-center px-2 py-0.5 rounded text-[10px] font-bold uppercase tracking-wide text-white" style="background-color: {{ $__linha['hex'] }}">{{ $__linha['label'] }}</span>
                                            </td>
                                            <td class="px-3 py-2.5 text-sm text-gray-600" data-label="Descrição">
                                                @if($__linha['href'])
                                                    <a href="{{ $__linha['href'] }}" data-link class="text-gray-700 hover:text-gray-900 hover:underline">{{ $__linha['descricao'] }}</a>
                                                @else
                                                    {{ $__linha['descricao'] }}
                                                @endif
                                            </td>
                                            <td class="px-3 py-2.5 text-sm font-semibold text-right whitespace-nowrap" data-label="Valor (R$)"
                                                style="color: {{ $__linha['valor'] < 0 ? 'var(--ui-tint-red-text)' : 'var(--ui-tint-green-text)' }}">
                                                {{ $__linha['valor'] < 0 ? '−' : '+' }}@brl((abs($__linha['valor'])))
                                            </td>
                                            <td class="px-3 py-2.5 text-sm text-gray-500 text-right whitespace-nowrap" data-label="Saldo após">
                                                {{ $__linha['saldo_apos'] === null ? '—' : \App\Support\Dinheiro::brl($__linha['saldo_apos']) }}
                                            </td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                        <div class="px-4 py-3 border-t border-gray-200 flex flex-wrap items-center justify-between gap-2">
                            <span class="text-[11px] text-gray-500">
                                @if($extrato['total'] > $extrato['exibindo'])
                                    Mostrando os {{ $extrato['exibindo'] }} lançamentos mais recentes do período.
                                @else
                                    Fim do período.
                                @endif
                            </span>
                            <span class="flex items-center gap-3">
                                @if($periodo['chave'] !== 'tudo')
                                    <a href="/app/faixa-comercial?periodo=tudo" data-link class="text-xs text-gray-600 hover:text-gray-900 hover:underline">Todo o histórico</a>
                                @endif
                                <a href="/app/saldo" data-link class="text-xs text-gray-600 hover:text-gray-900 hover:underline">Ver recargas</a>
                            </span>
                        </div>
                    @else
                        <div class="p-6 text-center text-sm text-gray-500 space-y-2">
                            <p>Nenhum lançamento no período.</p>
                            <a href="/app/faixa-comercial?periodo=tudo" data-link class="text-xs text-gray-600 hover:text-gray-900 hover:underline">Ver todo o histórico</a>
                        </div>
                    @endif
                </div>
            </div>

            <div class="space-y-6">

                {{-- Faixa 1: desconto do tier sobre preço por uso. A economia é estimada sobre o
                     consumo elegível — fonte de repasse não recebe desconto e viaja no mesmo lote. --}}
                <div class="bg-white rounded border border-gray-300 overflow-hidden">
                    <div class="bg-gray-50 px-4 py-2 border-b border-gray-200">
                        <span class="text-[10px] font-semibold text-gray-500 uppercase tracking-widest">Faixa de desconto do plano</span>
                    </div>
                    <div class="p-4 space-y-3">
                        <div class="flex items-end justify-between gap-3">
                            <div class="min-w-0">
                                <p class="text-sm font-semibold text-gray-900 truncate">{{ $faixaPlano['plano'] }}</p>
                                <p class="text-[11px] text-gray-500">desconto sobre o preço por uso</p>
                            </div>
                            <p class="text-xl font-bold shrink-0" style="color: {{ $faixaPlano['desconto_pct'] > 0 ? 'var(--ui-tint-green-text)' : 'var(--ui-text-muted)' }}">
                                {{ rtrim(rtrim(number_format($faixaPlano['desconto_pct'], 1, ',', '.'), '0'), ',') }}%
                            </p>
                        </div>

                        @if($faixaPlano['desconto_pct'] > 0 && $faixaPlano['economia'] > 0)
                            <p class="text-[13px] text-gray-700">
                                No período isso poupou cerca de <strong>@brl(($faixaPlano['economia']))</strong>
                                sobre @brl(($faixaPlano['elegivel'])) de consumo elegível.
                            </p>
                        @elseif($faixaPlano['desconto_pct'] <= 0)
                            <p class="text-[13px] text-gray-700">
                                Seu plano não dá desconto por uso em consultas avulsas. Monitoramento
                                processual e vigilância têm preço fixo próprio por plano, à parte deste
                                desconto.
                            </p>
                        @endif

                        @if($faixaPlano['proximo'])
                            <div class="rounded px-3 py-2.5 text-[13px]" style="background-color: var(--ui-tint-action-bg); color: var(--ui-tint-action-text)">
                                Com o plano <strong>{{ $faixaPlano['proximo']['plano'] }}</strong>
                                ({{ rtrim(rtrim(number_format($faixaPlano['proximo']['desconto_pct'], 1, ',', '.'), '0'), ',') }}% de desconto)
                                o mesmo consumo teria custado <strong>@brl(($faixaPlano['proximo']['economia_extra']))</strong> a menos.
                            </div>
                            <a href="/app/planos" data-link
                               class="w-full inline-flex items-center justify-center px-4 py-2.5 text-[13px] font-semibold text-white rounded hover:opacity-90 transition-opacity"
                               style="background-color: {{ $__acao }}">Comparar planos</a>
                        @endif

                        <p class="text-[11px] text-gray-400">
                            Estimativa: o valor gravado já vem com o desconto, e emolumento de cartório
                            repassado (matrícula, inteiro teor) nunca recebe desconto.
                        </p>
                    </div>
                </div>

                {{-- Consumo do monitoramento processual. Só aparece com carteira ativa — falar de
                     preço para quem não monitora nada é ruído.

                     ⚠️ Isto NÃO é mais uma "faixa": a escada de volume (R$ 15 → R$ 12 conforme a
                     carteira crescia) morreu em 2026-08-18, quando o preço virou R$ 0,60 por
                     verificação, igual para qualquer carteira. Não recriar o incentivo de "faltam
                     N processos para o preço cair" — não há preço para onde cair. --}}
                @if($faixaMonitoramento)
                    <div class="bg-white rounded border border-gray-300 overflow-hidden">
                        <div class="bg-gray-50 px-4 py-2 border-b border-gray-200">
                            <span class="text-[10px] font-semibold text-gray-500 uppercase tracking-widest">Monitoramento processual</span>
                        </div>
                        <div class="p-4 space-y-3">
                            <div class="flex items-end justify-between gap-3">
                                <div>
                                    <p class="text-sm font-semibold text-gray-900">{{ $faixaMonitoramento['quantidade'] }} {{ $faixaMonitoramento['quantidade'] === 1 ? 'processo' : 'processos' }}</p>
                                    <p class="text-[11px] text-gray-500">@brl(($faixaMonitoramento['unitario'])) por verificação</p>
                                </div>
                                {{-- "≈" e "no ritmo atual" não são modéstia: a cadência adaptativa
                                     muda quantas verificações acontecem, então este número desce
                                     sozinho quando a carteira dorme. --}}
                                <p class="text-lg font-bold text-gray-900 shrink-0">≈ @brl(($faixaMonitoramento['mensal_estimado']))<span class="text-[11px] font-normal text-gray-500">/mês</span></p>
                            </div>
                            <div class="rounded px-3 py-2.5 text-[13px]" style="background-color: var(--ui-surface-muted); color: var(--ui-text-soft)">
                                A estimativa segue o ritmo de verificação de hoje. Processo parado é
                                verificado com menos frequência e custa menos, sem você mexer em nada.
                            </div>
                            <a href="/app/processos" data-link class="text-xs text-gray-600 hover:text-gray-900 hover:underline">Ver carteira monitorada</a>
                        </div>
                    </div>
                @endif

                {{-- Recarga tem UMA porta (/app/saldo). Aqui fica o atalho, não uma segunda vitrine. --}}
                <div class="bg-white rounded border border-gray-300 overflow-hidden">
                    <div class="bg-gray-50 px-4 py-2 border-b border-gray-200">
                        <span class="text-[10px] font-semibold text-gray-500 uppercase tracking-widest">Saldo</span>
                    </div>
                    <div class="p-4 space-y-3">
                        <p class="text-sm text-gray-700">
                            Você tem <strong>@brl(($saldoAtual))</strong> disponíveis.
                            @if($resumo['consumo'] > 0 && $periodo['chave'] === 'mes')
                                No ritmo deste mês, o saldo cobre cerca de
                                {{ max(1, (int) floor($saldoAtual / max(0.01, $resumo['consumo']))) }} {{ ((int) floor($saldoAtual / max(0.01, $resumo['consumo']))) === 1 ? 'mês' : 'meses' }}.
                            @endif
                        </p>
                        <a href="/app/saldo" data-link
                           class="w-full inline-flex items-center justify-center px-4 py-2.5 text-[13px] font-semibold text-white rounded hover:opacity-90 transition-opacity"
                           style="background-color: {{ $__acao }}">Recarregar saldo</a>
                    </div>
                </div>
            </div>
        </div>

    </div>
</div>
