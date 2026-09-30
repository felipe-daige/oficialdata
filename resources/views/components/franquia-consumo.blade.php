@props(['variante' => 'painel'])

@php
    // Fonte única (D13/D16): as quatro superfícies leem daqui e não recalculam — `/app/saldo`, o
    // cabeçalho do catálogo, o orçamento antes de cobrar e o alerta de 80%. Quatro cálculos
    // divergiriam, como já aconteceu com vitrine e cobrança neste projeto.
    $franquia = \App\Support\Consultas\FranquiaConsumo::paraUsuario(auth()->id());

    $eixos = array_values(array_filter([
        $franquia['consultas']['limite'] !== null ? $franquia['consultas'] + [
            'rotulo' => 'consultas', 'sufixo' => 'no ciclo',
        ] : null,
        $franquia['certidoes']['limite'] !== null ? $franquia['certidoes'] + [
            'rotulo' => 'certidões de tribunais', 'sufixo' => 'no ciclo',
        ] : null,
        $franquia['processos']['limite'] !== null ? $franquia['processos'] + [
            'rotulo' => 'processos', 'sufixo' => 'monitorados',
        ] : null,
    ]));

    // 🔴 Cor de fundo SEMPRE inline: Tailwind v4 compila classe de cor para `oklch()`, que não
    // renderiza em todos os browsers. Regra dura do design system deste projeto.
    $cor = fn (float $pct) => $pct >= 100 ? '#b91c1c' : ($pct >= 80 ? '#b45309' : '#1e4679');
@endphp

@if ($eixos !== [])
    @if ($variante === 'chip')
        @php $c = $eixos[0]; $restante = max(0, $c['limite'] - $c['usado']); @endphp
        <span class="inline-flex items-center gap-2 rounded-full px-3 py-1 text-xs font-medium text-white"
              style="background-color: {{ $cor($c['pct']) }}"
              title="Renova em {{ $franquia['renova_em']?->format('d/m/Y') }}">
            {{ number_format($restante, 0, ',', '.') }} {{ $c['rotulo'] }} inclusas restantes
        </span>
    @else
        <div class="rounded-lg border border-gray-200 bg-white p-4">
            <h3 class="text-sm font-semibold text-gray-900">Incluído no seu plano</h3>

            @foreach ($eixos as $e)
                <div class="mt-3">
                    <div class="flex justify-between text-xs text-gray-600">
                        <span>
                            <strong>{{ number_format($e['usado'], 0, ',', '.') }}</strong>
                            de {{ number_format($e['limite'], 0, ',', '.') }} {{ $e['rotulo'] }}
                        </span>
                        <span>{{ $e['sufixo'] }}</span>
                    </div>
                    <div class="mt-1 h-2 w-full rounded-full" style="background-color: #e5e7eb">
                        <div class="h-2 rounded-full"
                             style="width: {{ $e['pct'] }}%; background-color: {{ $cor($e['pct']) }}"></div>
                    </div>
                    @if ($e['pct'] >= 100)
                        <p class="mt-1 text-xs" style="color: #b91c1c">
                            Franquia encerrada neste ciclo — o excedente volta a ser cobrado pelo preço de custo.
                        </p>
                    @endif
                </div>
            @endforeach

            <p class="mt-3 text-xs text-gray-500">
                @if ($franquia['renova_em'])
                    Renova em {{ $franquia['renova_em']->format('d/m/Y') }}.
                @endif
                Cada fonte consultada conta uma consulta; fontes que custam mais caro na origem aparecem marcadas antes do clique e contam mais. Certidões de tribunais têm cota própria e contam uma cada.
            </p>
        </div>
    @endif
@endif
