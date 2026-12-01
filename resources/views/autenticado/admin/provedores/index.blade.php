@php
    /**
     * Console admin — caixa nos provedores externos.
     *
     * Regra dura do design system: cor de fundo de selo é HEX inline. Tailwind v4 compila classe
     * de cor para `oklch()` e ela não renderiza em todo browser.
     */
    $provedores = $provedores ?? [];
    $mensalidades = $mensalidades ?? [];
    $posPago = $posPago ?? [];
    $margens = $margens ?? [];
    $gastoPorDia = $gastoPorDia ?? [];
    $maioresGastos = $maioresGastos ?? [];
    $gastosPorProvedor = $gastosPorProvedor ?? [];
    $ultimosCustos = $ultimosCustos ?? [];
    $provedoresOpcoes = $provedoresOpcoes ?? [];
    $dias = $dias ?? 30;

    $brl = fn ($v) => 'R$ '.number_format((float) $v, 2, ',', '.');
    $totalGasto = array_sum(array_column($gastoPorDia, 'total'));
    // Só entra no total o que tem os DOIS lados medidos: somar receita de fonte sem custo
    // registrado inflaria a margem com dinheiro cujo custo ninguém conhece.
    $medidas = array_values(array_filter($margens, fn ($m) => $m['custo_medido']));
    $totalMargem = array_sum(array_column($medidas, 'margem'));
    $totalReceita = array_sum(array_column($medidas, 'receita'));
    $semCusto = count($margens) - count($medidas);
@endphp

<style>
    .provedor-despesas { background: var(--ui-surface) !important; color: var(--ui-text); min-width: 0; }
    .provedor-despesas h2 { font-size: 1rem; }
    .provedor-despesas p, .provedor-despesas label { color: var(--ui-text-soft) !important; }
    .provedor-despesas input, .provedor-despesas select { min-width: 0; min-height: 44px; font-size: 1rem; background: var(--ui-surface); color: var(--ui-text); border-color: var(--ui-border); }
    .provedor-despesas button { min-height: 44px; }
    .provedor-despesas button:hover { filter: brightness(1.12); }
    .provedor-despesas :is(input, select, button):focus-visible { outline: 2px solid var(--ui-action); outline-offset: 2px; }
    .provedor-despesas button:disabled { opacity: .55; cursor: not-allowed; }
    .provedor-despesas td { overflow-wrap: anywhere; }
    .provedor-despesas .text-xs { font-size: .875rem; }
    .provedor-despesas table:not(.provedor-gastos-tabela) { min-width: 640px; }
    .provedor-gastos-tabela td:nth-child(3) { white-space: nowrap; }
    @media (max-width: 639px) {
        .provedor-gastos-tabela :is(th, td):nth-child(2),
        .provedor-gastos-tabela :is(th, td):nth-child(4),
        .provedor-gastos-tabela :is(th, td):nth-child(5) { display: none; }
    }
</style>
<div class="min-h-screen bg-gray-100">
    <div class="w-full px-3 sm:px-4 lg:px-6 py-4 sm:py-6">

        <div class="mb-4 sm:mb-6 flex flex-wrap items-end justify-between gap-3" data-admin-intro>
            <div>
                <h1 class="sr-only" data-admin-title>Provedores · caixa e consumo</h1>
            </div>
            <form method="GET" class="flex items-center gap-2">
                <label for="dias" class="text-sm text-gray-600">Período</label>
                <select name="dias" id="dias" onchange="this.form.submit()"
                        class="text-sm border border-gray-300 rounded px-2 py-1.5 bg-white">
                    @foreach ([7 => '7 dias', 30 => '30 dias', 90 => '90 dias', 365 => '12 meses'] as $v => $l)
                        <option value="{{ $v }}" @selected($dias == $v)>{{ $l }}</option>
                    @endforeach
                </select>
            </form>
        </div>

        @if (session('status'))
            <div class="border rounded p-3 mb-4" style="background-color: var(--ui-tint-green-bg); border-color: var(--ui-tint-green-border);">
                <p class="text-sm" style="color: var(--ui-tint-green-text);">{{ session('status') }}</p>
            </div>
        @endif

        {{-- Saldo por provedor --}}
        <div class="grid gap-3 sm:gap-4 md:grid-cols-2 mb-4 sm:mb-6">
            @foreach ($provedores as $p)
                @php
                    $temSaldo = $p['saldo'] !== null;
                    $corBorda = $p['baixo'] ? '#fca5a5' : ($p['precisa_conferir'] ? '#fcd34d' : '#d1d5db');
                @endphp
                <div class="bg-white border rounded" style="border-color: {{ $corBorda }};">
                    <div class="px-3 sm:px-4 py-3 border-b border-gray-200 flex items-start justify-between gap-2">
                        <div>
                            <h2 class="text-sm font-bold text-gray-900">{{ $p['rotulo'] }}</h2>
                            <p class="text-sm text-gray-500 mt-0.5 font-mono">{{ $p['provedor'] }}</p>
                        </div>
                        @if ($p['origem'] === 'lido')
                            <span class="text-sm font-semibold px-1.5 py-0.5 rounded"
                                  style="color: var(--ui-tint-green-text); background-color: var(--ui-tint-green-bg);">lido no portal</span>
                        @elseif ($p['origem'] === 'derivado')
                            <span class="text-sm font-semibold px-1.5 py-0.5 rounded"
                                  style="color: var(--ui-tint-amber-text); background-color: var(--ui-tint-amber-bg);">estimado</span>
                        @else
                            <span class="text-sm font-semibold px-1.5 py-0.5 rounded"
                                  style="color: var(--ui-text-soft); background-color: var(--ui-canvas);">sem marco</span>
                        @endif
                    </div>

                    <div class="p-3 sm:p-4">
                        <div class="flex items-baseline gap-2">
                            <span class="text-2xl font-bold" style="color: {{ $p['baixo'] ? 'var(--ui-tint-red-text)' : 'var(--ui-text)' }};">
                                {{ $temSaldo ? $brl($p['saldo']) : '-' }}
                            </span>
                            @if ($p['baixo'])
                                <span class="text-sm font-semibold px-1.5 py-0.5 rounded"
                                      style="color: var(--ui-tint-red-text); background-color: var(--ui-tint-red-bg);">
                                    abaixo de {{ $brl($p['limiar']) }}
                                </span>
                            @endif
                        </div>

                        @if (! $temSaldo)
                            <p class="text-sm text-gray-500 mt-1">
                                Nunca foi conferido. Registre o saldo atual abaixo para o cálculo começar.
                            </p>
                        @elseif ($p['origem'] === 'derivado')
                            <p class="text-sm text-gray-500 mt-1">
                                Estimativa: {{ $brl($p['marco']->saldo_reais) }} conferidos
                                {{ $p['conferido_ha_dias'] === 0 ? 'hoje' : 'há '.$p['conferido_ha_dias'].' dia(s)' }},
                                menos {{ $brl($p['gasto_desde_marco']) }} gastos desde então.
                            </p>
                            @if ($p['precisa_conferir'])
                                <p class="text-sm mt-1" style="color: var(--ui-tint-amber-text);">
                                    ⚠️ A estimativa só desconta o que passou por aqui, confira no painel do provedor.
                                </p>
                            @endif
                        @endif

                        <p class="text-sm text-gray-500 mt-2">
                            Gasto no período: <span class="font-semibold text-gray-800">{{ $brl($p['gasto_periodo']) }}</span>
                        </p>

                        <div class="mt-3 pt-3 border-t border-gray-100 flex flex-wrap items-end gap-2">
                            <form method="POST" action="{{ route('app.admin.provedores.saldo') }}" class="flex flex-wrap items-end gap-2">
                                @csrf
                                <input type="hidden" name="provedor" value="{{ $p['provedor'] }}">
                                <div>
                                    <label class="block text-base font-semibold text-gray-600 mb-0.5">Saldo conferido</label>
                                    <input type="number" step="0.01" min="0" name="saldo_reais" required value="{{ old('custo_reais') }}" placeholder="0,00"
                                           class="w-28 text-sm border border-gray-300 rounded px-2 py-1.5">
                                </div>
                                <div>
                                    <label class="block text-base font-semibold text-gray-600 mb-0.5">Motivo</label>
                                    <select name="tipo" class="text-sm border border-gray-300 rounded px-2 py-1.5 bg-white">
                                        <option value="conferencia">Fui conferir</option>
                                        <option value="recarga">Recarreguei</option>
                                        <option value="ajuste">Ajuste</option>
                                    </select>
                                </div>
                                <button data-admin-button="primary" type="submit" class="text-sm cursor-pointer"
                                        >Registrar</button>
                            </form>

                            @if ($p['provedor'] === 'ridigital')
                                <form method="POST" action="{{ route('app.admin.provedores.ler-saldo') }}">
                                    @csrf
                                    <input type="hidden" name="provedor" value="{{ $p['provedor'] }}">
                                    <button data-admin-button="secondary" type="submit" class="text-sm cursor-pointer"
                                            title="Abre o portal por robô para ler o saldo real. Leva alguns segundos.">
                                        Ler no portal
                                    </button>
                                </form>
                            @endif
                        </div>
                    </div>
                </div>
            @endforeach
        </div>

        {{-- Assinaturas: outro eixo de caixa.
             O bloco acima responde "quanto ainda temos"; aqui a pergunta é "até quando podemos
             consultar". O bot do Telegram não tem saldo — tem mensalidade, e no dia em que ela
             vence ele responde um aviso de texto no lugar da ficha (lote 629, 2026-09-13). --}}
        @if ($mensalidades !== [])
            <div class="grid gap-3 sm:gap-4 md:grid-cols-2 mb-4 sm:mb-6">
                @foreach ($mensalidades as $m)
                    @php
                        $corBorda = match ($m['estado']) {
                            'vencida' => '#fca5a5',
                            'vencendo' => '#fcd34d',
                            'sem_registro' => '#d1d5db',
                            default => '#d1d5db',
                        };
                        $saldoGb = $m['saldo_gb'] ?? null;
                        [$selo, $seloFundo, $seloCor] = match (true) {
                            // Saldo lido da API da IPRoyal: o tráfego não expira, a data não conta.
                            $saldoGb !== null => match ($m['estado']) {
                                'vencida' => ['tráfego zerado', 'var(--ui-tint-red-bg)', 'var(--ui-tint-red-text)'],
                                'vencendo' => ['tráfego no fim', 'var(--ui-tint-amber-bg)', 'var(--ui-tint-amber-text)'],
                                default => ['em dia', 'var(--ui-tint-green-bg)', 'var(--ui-tint-green-text)'],
                            },
                            $m['estado'] === 'vencendo' && ($m['consumo_alto'] ?? false) && (int) $m['dias_restantes'] > (int) config("provedores.mensalidades.{$m['provedor']}.avisar_dias_antes", 5)
                                => ['GB quase no fim', 'var(--ui-tint-amber-bg)', 'var(--ui-tint-amber-text)'],
                            default => match ($m['estado']) {
                            'vencida' => ['vencida', 'var(--ui-tint-red-bg)', 'var(--ui-tint-red-text)'],
                            'vencendo' => ['vence em '.max(0, (int) $m['dias_restantes']).' dia(s)', 'var(--ui-tint-amber-bg)', 'var(--ui-tint-amber-text)'],
                            'sem_registro' => ['sem registro', 'var(--ui-canvas)', 'var(--ui-text-soft)'],
                            default => ['em dia', 'var(--ui-tint-green-bg)', 'var(--ui-tint-green-text)'],
                            },
                        };
                    @endphp
                    <div class="bg-white border rounded" style="border-color: {{ $corBorda }};">
                        <div class="px-3 sm:px-4 py-3 border-b border-gray-200 flex items-start justify-between gap-2">
                            <div>
                                <h2 class="text-sm font-bold text-gray-900">{{ $m['rotulo'] }}</h2>
                                <p class="text-sm text-gray-500 mt-0.5">Assinatura mensal · {{ count($m['fontes']) }} fonte(s)</p>
                            </div>
                            <span class="text-sm font-semibold px-1.5 py-0.5 rounded"
                                  style="color: {{ $seloCor }}; background-color: {{ $seloFundo }};">{{ $selo }}</span>
                        </div>

                        <div class="p-3 sm:p-4">
                            <div class="flex items-baseline gap-2">
                                <span class="text-2xl font-bold" style="color: {{ $m['bloqueado'] || ($saldoGb !== null && $m['estado'] === 'vencida') ? 'var(--ui-tint-red-text)' : 'var(--ui-text)' }};">
                                    @if ($saldoGb !== null)
                                        {{ number_format($saldoGb, 2, ',', '.') }} GB
                                    @else
                                        {{ $m['valido_ate'] ? $m['valido_ate']->format('d/m/Y') : '-' }}
                                    @endif
                                </span>
                                <span class="text-sm text-gray-500">{{ $m['moeda'] ? $m['moeda'].' '.number_format((float) $m['valor_reais'], 2, ',', '.') : $brl($m['valor_reais']) }}/mês</span>
                            </div>

                            @if ($m['franquia_mb'] && $saldoGb === null)
                                {{-- Plano por GB (IPRoyal residencial): quem corta é o GB acabar, não a data.
                                     Consumo medido pelo contador do egresso — aproximação para baixo. --}}
                                <p class="text-sm mt-1" style="color: {{ $m['consumo_alto'] ? 'var(--ui-tint-amber-text)' : 'var(--ui-text-soft)' }};">
                                    {{ $m['consumo_alto'] ? '⚠️ ' : '' }}Consumo desde o pagamento:
                                    <strong>{{ $m['consumo_mb'] === null ? '-' : number_format($m['consumo_mb'], 1, ',', '.').' MB' }}</strong>
                                    de {{ $m['franquia_mb'] }} MB{{ $m['consumo_mb'] !== null ? ' ('.(int) round($m['consumo_mb'] * 100 / max(1, $m['franquia_mb'])).'%)' : '' }}
                                </p>
                            @endif

                            @if ($m['bloqueado'])
                                {{-- Quem trava é a RESPOSTA do bot, não o calendário: o plano de lá pode
                                     durar algumas horas a mais que a nossa estimativa. --}}
                                <p class="text-sm mt-1 font-semibold" style="color: var(--ui-tint-red-text);">
                                    🔴 A origem recusou a consulta dizendo que o plano expirou.
                                    {{ $m['fontes_fora'] }} fonte(s) fora da venda até o pagamento ser registrado aqui.
                                </p>
                            @elseif ($saldoGb !== null)
                                {{-- Lido agora da API da IPRoyal (cache curto). Tráfego residencial não
                                     expira: o corte é o saldo zerar, e a recarga automática da conta
                                     dispara em 1 GB. --}}
                                <p class="text-sm mt-1" style="color: {{ $m['estado'] === 'vencida' ? 'var(--ui-tint-red-text)' : ($m['estado'] === 'vencendo' ? 'var(--ui-tint-amber-text)' : 'var(--ui-text-soft)') }};">
                                    @if ($m['estado'] === 'vencida')
                                        🔴 Saldo zero na IPRoyal: a saída devolve 402 até a recarga.
                                    @elseif ($m['estado'] === 'vencendo')
                                        ⚠️ Abaixo de {{ number_format((float) $m['avisar_trafego_gb'], 1, ',', '.') }} GB: a recarga automática deveria ter disparado. Confira o cartão na IPRoyal.
                                    @else
                                        Tráfego restante lido na IPRoyal. Não expira; aviso abaixo de {{ number_format((float) $m['avisar_trafego_gb'], 1, ',', '.') }} GB.
                                    @endif
                                    @if (($m['saldo_conta_usd'] ?? null) !== null)
                                        Carteira da conta: US$ {{ number_format((float) $m['saldo_conta_usd'], 2, ',', '.') }}.
                                    @endif
                                </p>
                            @elseif (($m['lido_da_api'] ?? false) && $m['estado'] !== 'vencida')
                                <p class="text-sm text-gray-500 mt-1">
                                    Validade lida do pedido na IPRoyal.
                                    {{ ($m['renovacao_automatica'] ?? false) ? 'Renovação automática ligada.' : 'Renovação automática desligada: pagar antes da data.' }}
                                </p>
                            @elseif ($m['estado'] === 'sem_registro')
                                <p class="text-sm text-gray-500 mt-1">
                                    Nenhum pagamento registrado. Sem isso não há como avisar antes do corte, e o corte
                                    para todas as fontes deste provedor de uma vez.
                                </p>
                            @elseif ($m['estado'] === 'vencida')
                                <p class="text-sm mt-1" style="color: var(--ui-tint-amber-text);">
                                    ⚠️ A data passou. As fontes continuam à venda enquanto a origem responder, ela é
                                    quem trava, não o calendário.
                                </p>
                            @else
                                <p class="text-sm text-gray-500 mt-1">
                                    Pago em {{ $m['pago_em']?->format('d/m/Y') ?? '-' }}, cobre {{ (int) config("provedores.mensalidades.{$m['provedor']}.dias", 30) }} dias.
                                </p>
                            @endif

                            <div class="mt-3 pt-3 border-t border-gray-100">
                                <form method="POST" action="{{ route('app.admin.provedores.mensalidade') }}" class="flex flex-wrap items-end gap-2">
                                    @csrf
                                    <input type="hidden" name="provedor" value="{{ $m['provedor'] }}">
                                    <div>
                                        <label class="block text-base font-semibold text-gray-600 mb-0.5">Valor pago{{ $m['moeda'] ? ' ('.$m['moeda'].')' : '' }}</label>
                                        <input type="number" step="0.01" min="0" name="valor_reais" required
                                               value="{{ number_format((float) $m['valor_reais'], 2, '.', '') }}"
                                               class="w-28 text-sm border border-gray-300 rounded px-2 py-1.5">
                                    </div>
                                    <div>
                                        <label class="block text-base font-semibold text-gray-600 mb-0.5">Pago em</label>
                                        <input type="date" name="pago_em" required max="{{ now()->toDateString() }}"
                                               value="{{ now()->toDateString() }}"
                                               class="text-sm border border-gray-300 rounded px-2 py-1.5">
                                    </div>
                                    <button data-admin-button="primary" type="submit" class="text-sm cursor-pointer"
                                            >Registrar pagamento</button>
                                </form>
                            </div>
                        </div>
                    </div>
                @endforeach
            </div>
        @endif

        {{-- Pós-pago: terceiro eixo de caixa (Sollos, 2026-10-07). Sem saldo e sem assinatura: a
             conta acumula e fecha no dia 1. O valor a pagar é o que a própria Sollos informa; o
             nosso registro fica ao lado para conferência. --}}
        @foreach ($posPago as $pp)
            @php
                $ant = $pp['anterior'];
                $atu = $pp['atual'];
                $valorAnt = $ant['origem_total'] ?? $ant['ledger_total'];
                [$selo, $seloFundo, $seloCor, $borda] = match ($ant['estado']) {
                    'a_pagar' => ['a pagar', 'var(--ui-tint-amber-bg)', 'var(--ui-tint-amber-text)', '#fcd34d'],
                    'paga' => ['paga', 'var(--ui-tint-green-bg)', 'var(--ui-tint-green-text)', '#d1d5db'],
                    default => ['sem consumo', 'var(--ui-canvas)', 'var(--ui-text-soft)', '#d1d5db'],
                };
            @endphp
            <div class="bg-white border rounded mb-4 sm:mb-6" style="border-color: {{ $borda }};">
                <div class="px-3 sm:px-4 py-3 border-b border-gray-200 flex flex-wrap items-start justify-between gap-2">
                    <div>
                        <h2 class="text-base font-bold text-gray-900">{{ $pp['rotulo'] }} · pós-pago</h2>
                        <p class="text-sm text-gray-500 mt-0.5">Fecha todo dia {{ $pp['dia_fechamento'] }}. Próximo fechamento: {{ $pp['proximo_fechamento']->format('d/m/Y') }}.</p>
                    </div>
                    <span class="text-sm font-semibold px-1.5 py-0.5 rounded" style="color: {{ $seloCor }}; background-color: {{ $seloFundo }};">{{ ucfirst($ant['rotulo']) }}: {{ $selo }}</span>
                </div>

                <div class="grid grid-cols-1 md:grid-cols-2 divide-y md:divide-y-0 md:divide-x divide-gray-200">
                    @foreach ([['Mês fechado', $ant, true], ['Mês em andamento', $atu, false]] as [$titulo, $mes, $fechado])
                        <div class="p-3 sm:p-4 min-w-0" style="overflow-wrap: anywhere;">
                            <p class="text-sm font-semibold text-gray-600">{{ $titulo }} · {{ $mes['rotulo'] }}</p>
                            <p class="text-2xl font-bold text-gray-900 mt-1">{{ $brl($mes['origem_total'] ?? $mes['ledger_total']) }}</p>
                            <p class="text-sm text-gray-500 mt-0.5">
                                @if ($mes['origem_total'] !== null)
                                    Valor da {{ $pp['rotulo'] }} · {{ (int) $mes['origem_chamadas'] }} chamada(s) cobrada(s){{ (int) ($mes['origem_nao_cobradas']['com_erro'] ?? 0) > 0 ? ' · '.(int) $mes['origem_nao_cobradas']['com_erro'].' com erro, não cobrada(s)' : '' }}.
                                    Nosso registro: {{ $brl($mes['ledger_total']) }} ({{ $mes['ledger_chamadas'] }} chamada(s) pelo sistema).
                                @else
                                    A {{ $pp['rotulo'] }} não respondeu agora, valor do nosso registro ({{ $mes['ledger_chamadas'] }} chamada(s) pelo sistema).
                                @endif
                            </p>
                            @if ($mes['origem_total'] !== null && abs($mes['origem_total'] - $mes['ledger_total']) >= 0.01)
                                <p class="text-sm mt-1" style="color: var(--ui-tint-amber-text);">
                                    Diferença de {{ $brl($mes['origem_total'] - $mes['ledger_total']) }}: chamadas feitas fora do sistema (testes, smokes) ou na virada do dia (a {{ $pp['rotulo'] }} conta o dia em UTC).
                                </p>
                            @endif
                            @if ($mes['por_consulta'] !== [])
                                <ul class="mt-2 text-sm text-gray-600 space-y-0.5">
                                    @foreach (array_slice($mes['por_consulta'], 0, 6) as $item)
                                        <li class="flex justify-between gap-3"><span class="truncate">{{ $item['nome'] }}</span><span class="whitespace-nowrap">{{ $item['quantidade'] }}× · {{ $brl($item['subtotal']) }}</span></li>
                                    @endforeach
                                </ul>
                            @endif
                            @if ($fechado && $ant['acerto'])
                                <p class="text-sm mt-2" style="color: var(--ui-tint-green-text);">
                                    Pago {{ $brl($ant['acerto']->saldo_reais) }} em {{ $ant['acerto']->referencia_em?->format('d/m/Y') }}{{ $ant['acerto']->observacao ? ' · '.$ant['acerto']->observacao : '' }}.
                                </p>
                            @endif
                        </div>
                    @endforeach
                </div>

                <div class="px-3 sm:px-4 py-3 border-t border-gray-200">
                    <form method="POST" action="{{ route('app.admin.provedores.pos-pago') }}" class="flex flex-wrap items-end gap-2">
                        @csrf
                        <input type="hidden" name="provedor" value="{{ $pp['provedor'] }}">
                        <div>
                            <label class="block text-sm font-semibold text-gray-600 mb-0.5" for="pp-comp-{{ $pp['provedor'] }}">Mês pago</label>
                            <input id="pp-comp-{{ $pp['provedor'] }}" type="month" name="competencia" required max="{{ now()->format('Y-m') }}"
                                   value="{{ $ant['competencia'] }}" class="text-sm border border-gray-300 rounded px-2 py-1.5">
                        </div>
                        <div>
                            <label class="block text-sm font-semibold text-gray-600 mb-0.5" for="pp-valor-{{ $pp['provedor'] }}">Valor pago (R$)</label>
                            <input id="pp-valor-{{ $pp['provedor'] }}" type="number" step="0.01" min="0" name="valor_reais" required
                                   value="{{ number_format((float) $valorAnt, 2, '.', '') }}" class="w-32 text-sm border border-gray-300 rounded px-2 py-1.5">
                        </div>
                        <div>
                            <label class="block text-sm font-semibold text-gray-600 mb-0.5" for="pp-data-{{ $pp['provedor'] }}">Pago em</label>
                            <input id="pp-data-{{ $pp['provedor'] }}" type="date" name="pago_em" required max="{{ now()->toDateString() }}"
                                   value="{{ now()->toDateString() }}" class="text-sm border border-gray-300 rounded px-2 py-1.5">
                        </div>
                        <div class="flex-1" style="min-width: 12rem;">
                            <label class="block text-sm font-semibold text-gray-600 mb-0.5" for="pp-obs-{{ $pp['provedor'] }}">Observação</label>
                            <input id="pp-obs-{{ $pp['provedor'] }}" type="text" name="observacao" maxlength="500" placeholder="Pix, acerto combinado, desconto…"
                                   class="w-full text-sm border border-gray-300 rounded px-2 py-1.5">
                        </div>
                        <button data-admin-button="primary" type="submit" class="text-sm cursor-pointer"
                                >Registrar pagamento</button>
                    </form>
                </div>
            </div>
        @endforeach

        {{-- Lançamento manual de custos --}}
        <div class="provedor-despesas bg-white border rounded mb-4 sm:mb-6" style="border-color: var(--ui-border, #d1d5db);">
            <div class="px-3 sm:px-4 py-3 border-b border-gray-200 flex flex-wrap items-center justify-between gap-2">
                <div>
                    <h2 class="text-sm font-bold text-gray-900">Lançar custo avulso</h2>
                    <p class="text-sm text-gray-500 mt-0.5">
                        Registre apenas gastos ainda não registrados: consumo fora da plataforma, proxies e taxas. ONR e InfoSimples descontam do saldo estimado. Recargas entram em “Registrar saldo”, acima; consultas automáticas já entram no total.
                    </p>
                </div>
                <span class="text-sm font-semibold px-2 py-0.5 rounded" style="background-color: #e0e7ff; color: #3730a3;">Despesa manual</span>
            </div>
            <div class="p-3 sm:p-4">
                <p class="text-sm mb-3" style="color: var(--ui-text-soft);">Assinaturas em reais registradas acima já entram no total. Para proxy pago em dólar, lance aqui o valor efetivamente pago em R$; o registro em US$ serve ao controle da validade.</p>
                @if ($errors->any())
                    <div role="alert" class="mb-3 p-3 border rounded" style="color: var(--ui-tint-red-text); background-color: var(--ui-tint-red-bg); border-color: var(--ui-tint-red-border);">
                        <ul>@foreach ($errors->all() as $erro)<li>{{ $erro }}</li>@endforeach</ul>
                    </div>
                @endif
                <form method="POST" action="{{ route('app.admin.provedores.custo') }}" class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-5 gap-3 items-end">
                    @csrf
                    <div>
                        <label class="block text-sm font-semibold text-gray-700 mb-1" for="custo-provedor">Provedor</label>
                        <select id="custo-provedor" name="provedor" required class="w-full text-sm border border-gray-300 rounded px-2.5 py-1.5 bg-white text-gray-900">
                            @foreach ($provedoresOpcoes as $chave => $rotulo)
                                <option value="{{ $chave }}" @selected(old('provedor') === $chave)>{{ $rotulo }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div>
                        <label class="block text-sm font-semibold text-gray-700 mb-1" for="custo-valor">Valor (R$)</label>
                        <input id="custo-valor" type="number" step="0.01" min="0.01" max="999999.99" name="custo_reais" required value="{{ old('custo_reais') }}" placeholder="0,00"
                               class="w-full text-sm border border-gray-300 rounded px-2.5 py-1.5 bg-white text-gray-900">
                    </div>
                    <div>
                        <label class="block text-sm font-semibold text-gray-700 mb-1" for="custo-data">Data do gasto</label>
                        <input id="custo-data" type="date" name="data" required max="{{ now('America/Sao_Paulo')->toDateString() }}" value="{{ old('data', now('America/Sao_Paulo')->toDateString()) }}"
                               class="w-full text-sm border border-gray-300 rounded px-2.5 py-1.5 bg-white text-gray-900">
                    </div>
                    <div>
                        <label class="block text-sm font-semibold text-gray-700 mb-1" for="custo-desc">Descrição / Motivo</label>
                        <input id="custo-desc" type="text" name="descricao" required value="{{ old('descricao') }}" maxlength="112" placeholder="Ex: Compra de proxy, taxa avulsa…"
                               class="w-full text-sm border border-gray-300 rounded px-2.5 py-1.5 bg-white text-gray-900">
                    </div>
                    <div>
                        <button data-admin-button="primary" type="submit" class="w-full text-sm cursor-pointer"
                                >
                            Lançar custo
                        </button>
                    </div>
                </form>
            </div>
        </div>

        {{-- Resumo do período --}}
        <div class="grid grid-cols-3 divide-x divide-gray-200 border border-gray-300 rounded bg-white mb-4 sm:mb-6">
            <div class="p-3 sm:p-4">
                <p class="text-base font-semibold text-gray-900">Saiu para fornecedores</p>
                <p class="text-xl font-bold text-gray-900 mt-1">{{ $brl($totalGasto) }}</p>
            </div>
            <div class="p-3 sm:p-4">
                <p class="text-base font-semibold text-gray-900">Receita atribuída</p>
                <p class="text-xl font-bold text-gray-900 mt-1">{{ $brl($totalReceita) }}</p>
            </div>
            <div class="p-3 sm:p-4">
                <p class="text-base font-semibold text-gray-900">Margem medida</p>
                <p class="text-xl font-bold mt-1" style="color: {{ $totalMargem < 0 ? 'var(--ui-tint-red-text)' : 'var(--ui-tint-green-text)' }};">
                    {{ $medidas === [] ? '-' : $brl($totalMargem) }}
                </p>
                @if ($semCusto > 0)
                    <p class="text-sm mt-0.5" style="color: var(--ui-tint-amber-text);">
                        {{ $semCusto }} fonte(s) fora da conta: custo ainda não medido
                    </p>
                @endif
            </div>
        </div>

        {{-- Quanto já foi gasto por provedor no período --}}
        <div class="provedor-despesas bg-white border border-gray-300 rounded mb-4 sm:mb-6">
            <div class="px-3 sm:px-4 py-3 border-b border-gray-200 flex flex-wrap items-center justify-between gap-2">
                <div>
                    <h2 class="text-sm font-bold text-gray-900">Quanto já foi gasto por provedor</h2>
                    <p class="text-sm text-gray-500 mt-0.5">
                        Consolidado do período ({{ $dias }} dias): consumo automático, despesas manuais e mensalidades em reais. Recargas e acertos de fatura não são somados novamente.
                    </p>
                </div>
                <span class="text-sm font-bold text-gray-900">Total: {{ $brl($totalGasto) }}</span>
            </div>

            @if ($gastosPorProvedor === [])
                <p class="p-3 sm:p-4 text-sm text-gray-500">Nenhum custo registrado no período selecionado.</p>
            @else
                <div class="overflow-x-auto">
                    <table class="provedor-gastos-tabela w-full text-sm">
                        <thead>
                            <tr class="text-left text-base text-gray-900 border-b border-gray-200">
                                <th class="px-3 sm:px-4 py-2 font-semibold">Provedor</th>
                                <th class="px-3 py-2 font-semibold text-right">Registros</th>
                                <th class="px-3 py-2 font-semibold text-right">Total gasto</th>
                                <th class="px-3 py-2 font-semibold text-right">% do total</th>
                                <th class="px-3 py-2 font-semibold text-right">Último gasto</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-100">
                            @foreach ($gastosPorProvedor as $gp)
                                <tr>
                                    <td class="px-3 sm:px-4 py-2">
                                        <span class="font-semibold text-gray-900">{{ $gp['rotulo'] }}</span>
                                        <span class="block text-sm text-gray-500 font-mono">{{ $gp['provedor'] }}</span>
                                    </td>
                                    <td class="px-3 py-2 text-right text-gray-600">{{ $gp['chamadas'] }}</td>
                                    <td class="px-3 py-2 text-right font-bold text-gray-900">{{ $brl($gp['total']) }}</td>
                                    <td class="px-3 py-2 text-right text-gray-600">
                                        <div class="flex items-center justify-end gap-2">
                                            <span>{{ number_format($gp['pct'], 1, ',', '.') }}%</span>
                                            <div class="w-16 bg-gray-200 rounded-full h-1.5 overflow-hidden hidden sm:block">
                                                <div class="h-1.5 rounded-full" style="width: {{ min(100, $gp['pct']) }}%; background-color: var(--ui-action, #1e4679);"></div>
                                            </div>
                                        </div>
                                    </td>
                                    <td class="px-3 py-2 text-right text-sm text-gray-500">
                                        {{ $gp['ultimo_gasto_em'] ? $gp['ultimo_gasto_em']->timezone('America/Sao_Paulo')->format('d/m/Y H:i') : '-' }}
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </div>

        {{-- CEAT por TRT: caminho próprio × revenda. Fonte: `CaminhosCeat::tabela()`, que lê as
             mesmas peças do `CaminhoDiretoResolver` — muda sozinho quando a env muda. --}}
        @php
            $caminhosCeat = $caminhosCeat ?? [];
            $resumoCeat = \App\Support\Consultas\CaminhosCeat::resumo($caminhosCeat);
            $seloCeat = [
                'direto' => ['bg' => '#dcfce7', 'fg' => '#166534', 'txt' => 'Caminho próprio'],
                'revenda' => ['bg' => '#fef3c7', 'fg' => '#92400e', 'txt' => 'Revenda'],
                'nenhum' => ['bg' => '#f3f4f6', 'fg' => '#4b5563', 'txt' => 'Não emite'],
            ];
        @endphp
        <div class="bg-white border border-gray-300 rounded mb-4 sm:mb-6" id="caminhos-ceat">
            <div class="px-3 sm:px-4 py-3 border-b border-gray-200">
                <h2 class="text-sm font-bold text-gray-900">CEAT por TRT: por onde sai agora</h2>
                <p class="text-sm text-gray-500 mt-0.5">
                    Física: {{ $resumoCeat['fisica_direto'] }} de {{ $resumoCeat['total'] }} pelo caminho próprio ·
                    Digital: {{ $resumoCeat['digital_direto'] }} de {{ $resumoCeat['total'] }}.
                    Revenda = InfoSimples (~R$ 0,24). O cliente vê só se o TRT atende.
                </p>
            </div>
            <div class="overflow-x-auto">
                <table class="w-full text-sm">
                    <thead>
                        <tr class="text-left text-gray-500 border-b border-gray-200">
                            <th class="px-3 sm:px-4 py-2 font-semibold">TRT</th>
                            <th class="px-3 py-2 font-semibold">UFs</th>
                            <th class="px-3 py-2 font-semibold">Física</th>
                            <th class="px-3 py-2 font-semibold">Digital</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($caminhosCeat as $l)
                            <tr class="border-b border-gray-100 align-top">
                                <td class="px-3 sm:px-4 py-2 font-semibold text-gray-900">TRT{{ $l['trt'] }}</td>
                                <td class="px-3 py-2 text-gray-600">{{ implode(', ', $l['ufs']) }}</td>
                                @foreach (['fisica', 'digital'] as $lado)
                                    @php $s = $seloCeat[$l[$lado]['caminho']] ?? $seloCeat['revenda']; @endphp
                                    <td class="px-3 py-2">
                                        <span class="text-sm font-semibold px-1.5 py-0.5 rounded"
                                              style="background-color: {{ $s['bg'] }}; color: {{ $s['fg'] }};">{{ $s['txt'] }}</span>
                                        @if (($l[$lado]['via'] ?? null) && $l[$lado]['caminho'] === 'direto')
                                            <span class="text-sm text-gray-500">· {{ $l[$lado]['via'] }}</span>
                                        @endif
                                        @if ($l[$lado]['nota'] !== '')
                                            <div class="text-sm text-gray-500 mt-0.5">{{ $l[$lado]['nota'] }}</div>
                                        @endif
                                    </td>
                                @endforeach
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>

        {{-- Margem por fonte --}}
        <div class="bg-white border border-gray-300 rounded mb-4 sm:mb-6">
            <div class="px-3 sm:px-4 py-3 border-b border-gray-200">
                <h2 class="text-sm font-bold text-gray-900">Margem por fonte</h2>
                <p class="text-sm text-gray-500 mt-0.5">
                    Pior margem primeiro. Receita de lote com várias fontes é rateada pelo preço de tabela, a coluna
                    <span class="font-semibold">rateado</span> diz quantas vezes isso aconteceu.
                    Fonte sem chamada registrada aparece como <span class="font-semibold">custo não medido</span>:
                    o registro de custo começou em <span class="font-semibold">22/08/2026</span> e venda anterior a isso
                    tem receita conhecida e custo ausente, não é margem de 100%.
                </p>
            </div>

            @if ($margens === [])
                <p class="p-3 sm:p-4 text-sm text-gray-500">
                    Nada no período. O ledger começou a gravar em 22/08/2026, consultas anteriores não têm custo registrado.
                </p>
            @else
                <div class="overflow-x-auto">
                    <table class="w-full text-sm">
                        <thead>
                            <tr class="text-left text-base text-gray-900 border-b border-gray-200">
                                <th class="px-3 sm:px-4 py-2 font-semibold">Fonte</th>
                                <th class="px-3 py-2 font-semibold text-right">Chamadas</th>
                                <th class="px-3 py-2 font-semibold text-right">Custo</th>
                                <th class="px-3 py-2 font-semibold text-right">Receita</th>
                                <th class="px-3 py-2 font-semibold text-right">Margem</th>
                                <th class="px-3 py-2 font-semibold text-right">%</th>
                                <th class="px-3 py-2 font-semibold text-right">Rateado</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-100">
                            @foreach ($margens as $m)
                                <tr>
                                    <td class="px-3 sm:px-4 py-2">
                                        <span class="font-semibold text-gray-900">{{ $m['rotulo'] }}</span>
                                        <span class="block text-sm text-gray-500 font-mono">{{ $m['fonte'] }}</span>
                                    </td>
                                    <td class="px-3 py-2 text-right text-gray-600">{{ $m['chamadas'] }}</td>
                                    <td class="px-3 py-2 text-right text-gray-600">
                                        {{ $m['custo_medido'] ? $brl($m['custo']) : '-' }}
                                    </td>
                                    <td class="px-3 py-2 text-right text-gray-600">{{ $brl($m['receita']) }}</td>
                                    <td class="px-3 py-2 text-right font-semibold"
                                        style="color: {{ $m['custo_medido'] ? ($m['margem'] < 0 ? 'var(--ui-tint-red-text)' : 'var(--ui-tint-green-text)') : 'var(--ui-tint-amber-text)' }};">
                                        @if ($m['custo_medido'])
                                            {{ $brl($m['margem']) }}
                                        @else
                                            <span class="text-sm font-normal">custo não medido</span>
                                        @endif
                                    </td>
                                    <td class="px-3 py-2 text-right text-gray-600">
                                        {{ $m['margem_pct'] === null ? '-' : number_format($m['margem_pct'], 1, ',', '.').'%' }}
                                    </td>
                                    <td class="px-3 py-2 text-right text-gray-500 text-sm">
                                        {{ $m['lotes_rateados'] > 0 ? $m['lotes_rateados'].'×' : '-' }}
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </div>

        {{-- Maiores gastos por slug --}}
        <div class="bg-white border border-gray-300 rounded">
            <div class="px-3 sm:px-4 py-3 border-b border-gray-200">
                <h2 class="text-sm font-bold text-gray-900">Onde o dinheiro foi</h2>
                <p class="text-sm text-gray-500 mt-0.5">Por slug da origem, é o nome que se leva para a conversa com o fornecedor.</p>
            </div>

            @if ($maioresGastos === [])
                <p class="p-3 sm:p-4 text-sm text-gray-500">Nenhuma chamada paga no período.</p>
            @else
                <div class="overflow-x-auto">
                    <table class="w-full text-sm">
                        <thead>
                            <tr class="text-left text-base text-gray-900 border-b border-gray-200">
                                <th class="px-3 sm:px-4 py-2 font-semibold">Slug</th>
                                <th class="px-3 py-2 font-semibold">Provedor</th>
                                <th class="px-3 py-2 font-semibold text-right">Chamadas</th>
                                <th class="px-3 py-2 font-semibold text-right">Média</th>
                                <th class="px-3 py-2 font-semibold text-right">Total</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-100">
                            @foreach ($maioresGastos as $g)
                                <tr>
                                    <td class="px-3 sm:px-4 py-2 font-mono text-sm text-gray-800">{{ $g['slug'] }}</td>
                                    <td class="px-3 py-2 text-sm text-gray-600">{{ config("provedores.rotulos.{$g['provedor']}", $g['provedor']) }}</td>
                                    <td class="px-3 py-2 text-right text-gray-600">{{ $g['chamadas'] }}</td>
                                    <td class="px-3 py-2 text-right text-gray-500 text-sm">{{ $brl($g['media']) }}</td>
                                    <td class="px-3 py-2 text-right font-semibold text-gray-900">{{ $brl($g['total']) }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </div>

        {{-- Últimos custos registrados no ledger (extrato) --}}
        <div class="provedor-despesas bg-white border border-gray-300 rounded mt-4 sm:mt-6">
            <div class="px-3 sm:px-4 py-3 border-b border-gray-200 flex flex-wrap items-center justify-between gap-2">
                <div>
                    <h2 class="text-sm font-bold text-gray-900">Últimos custos registrados (extrato)</h2>
                    <p class="text-sm text-gray-500 mt-0.5">Últimos 20 registros do período selecionado: consumo, mensalidades em reais e despesas manuais.</p>
                </div>
            </div>

            @if ($ultimosCustos === [])
                <p class="p-3 sm:p-4 text-sm text-gray-500">Nenhum custo registrado no ledger.</p>
            @else
                <div class="overflow-x-auto">
                    <table class="w-full text-sm">
                        <thead>
                            <tr class="text-left text-base text-gray-900 border-b border-gray-200">
                                <th class="px-3 sm:px-4 py-2 font-semibold">Data/Hora</th>
                                <th class="px-3 py-2 font-semibold">Provedor</th>
                                <th class="px-3 py-2 font-semibold">Descrição</th>
                                <th class="px-3 py-2 font-semibold">Tipo</th>
                                <th class="px-3 py-2 font-semibold text-right">Valor</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-100">
                            @foreach ($ultimosCustos as $uc)
                                <tr>
                                    <td class="px-3 sm:px-4 py-2 text-sm text-gray-500 whitespace-nowrap">
                                        {{ $uc['created_at']->timezone('America/Sao_Paulo')->format('d/m/Y H:i') }}
                                    </td>
                                    <td class="px-3 py-2 font-semibold text-gray-900 whitespace-nowrap">
                                        {{ $uc['rotulo'] }}
                                    </td>
                                    <td class="px-3 py-2 font-mono text-sm text-gray-700">
                                        {{ $uc['origem'] === 'manual' ? \Illuminate\Support\Str::after($uc['slug'], 'manual: ') : $uc['slug'] }}
                                    </td>
                                    <td class="px-3 py-2 whitespace-nowrap">
                                        @if ($uc['origem'] === 'manual')
                                            <span class="text-xs font-semibold px-1.5 py-0.5 rounded" style="background-color: #e0e7ff; color: #3730a3;">manual</span>
                                        @elseif ($uc['origem'] === 'mensalidade')
                                            <span class="text-sm font-semibold">Mensalidade</span>
                                        @elseif (str_contains($uc['slug'], 'emolumento'))
                                            <span class="text-xs font-semibold px-1.5 py-0.5 rounded" style="background-color: #fef3c7; color: #92400e;">emolumento</span>
                                        @else
                                            <span class="text-xs font-semibold px-1.5 py-0.5 rounded" style="background-color: #f3f4f6; color: #374151;">{{ $uc['origem'] }}</span>
                                        @endif
                                    </td>
                                    <td class="px-3 py-2 text-right font-bold text-gray-900 whitespace-nowrap">
                                        {{ $brl($uc['custo_reais']) }}
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </div>

    </div>
</div>
