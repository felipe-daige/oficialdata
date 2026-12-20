@props(['variante' => 'painel', 'contexto' => null, 'usuario' => null])

@php
    // Todas as superfícies leem a mesma contagem usada pela cobrança.
    $usuarioCota = $usuario ?? auth()->user();
    $franquia = \App\Support\Consultas\FranquiaConsumo::paraUsuario($usuarioCota->id);

    $ordinarias = \App\Support\Planos\EscadaPlanos::ativa($usuarioCota);
    // Cota diária (08/12/2026): o medidor é do dia e o texto não fala em "ordinárias".
    $diaria = (bool) ($franquia['consultas']['diaria'] ?? false);
    $especiais = $franquia['especiais'];
    $eixos = array_values(array_filter([
        $franquia['consultas']['limite'] !== null ? $franquia['consultas'] + ['chave' => 'consultas'] + ($diaria ? [
            'rotulo' => 'consultas hoje (inclui certidões)', 'sufixo' => 'hoje', 'rotulo_estudio' => 'Consultas',
            'cabecalho' => ['consultas livres hoje', 'livres hoje'],
        ] : [
            'rotulo' => $ordinarias ? 'consultas ordinárias (inclui certidões)' : 'consultas', 'sufixo' => 'no ciclo', 'rotulo_estudio' => 'Consultas',
            'cabecalho' => $ordinarias ? ['consultas ordinárias livres', 'ordinárias livres'] : null,
        ]) : null,
        ($franquia['cartorio']['limite'] ?? null) !== null ? $franquia['cartorio'] + [
            'chave' => 'cartorio',
            'rotulo' => 'atos de cartório sem taxa hoje', 'sufixo' => 'hoje', 'rotulo_estudio' => 'Cartório sem taxa',
        ] : null,
        $franquia['localizacao']['limite'] !== null ? $franquia['localizacao'] + [
            'chave' => 'localizacao',
            'rotulo' => app(\App\Services\Entitlements\EntitlementService::class)->localizacaoIlimitada($usuarioCota) ? 'localizações hoje (uso justo)' : (($franquia['localizacao']['diaria'] ?? false) ? 'localizações hoje' : 'localizações'),
            'sufixo' => ($franquia['localizacao']['diaria'] ?? false) ? 'hoje' : 'no ciclo',
        ] : null,
        $franquia['credito']['limite'] !== null ? $franquia['credito'] + [
            'chave' => 'credito',
            'rotulo' => 'consultas de crédito', 'sufixo' => 'no ciclo',
        ] : null,
        ! $ordinarias && $franquia['certidoes']['limite'] !== null ? $franquia['certidoes'] + [
            'chave' => 'certidoes',
            'rotulo' => 'certidões de tribunais', 'sufixo' => 'no ciclo',
        ] : null,
        ! $ordinarias && $franquia['protesto_divida']['limite'] !== null ? $franquia['protesto_divida'] + [
            'chave' => 'protesto_divida',
            'rotulo' => 'pesquisas de protesto e dívida ativa', 'sufixo' => 'no ciclo',
        ] : null,
        ! $ordinarias && $franquia['processos']['limite'] !== null ? $franquia['processos'] + [
            'chave' => 'processos',
            'rotulo' => 'vagas para processos', 'sufixo' => 'monitorados',
        ] : null,
        $especiais !== null ? $especiais + [
            'chave' => 'especiais', 'rotulo_estudio' => 'Especiais',
            'rotulo' => $especiais['teste'] ? 'consultas especiais no teste' : 'consultas especiais no mês',
            'sufixo' => $especiais['teste'] ? 'no teste' : 'no mês',
            'cabecalho' => $especiais['teste'] ? ['especiais livres no teste', 'especiais no teste'] : ['especiais livres no mês', 'especiais no mês'],
        ] : null,
    ]));
    $eixosResumo = array_values(array_filter($eixos, fn ($e) => $contexto === null
        || ($contexto === 'processos' ? $e['rotulo'] === 'vagas para processos' : $e['rotulo'] !== 'vagas para processos')));

    // 🔴 Cor de fundo SEMPRE inline: Tailwind v4 compila classe de cor para `oklch()`, que não
    // renderiza em todos os browsers. Regra dura do design system deste projeto.
    $cor = fn (float $pct) => $pct >= 100 ? '#b91c1c' : ($pct >= 80 ? '#b45309' : '#1e4679');
@endphp

@if ($eixos !== [] || in_array($variante, ['resumo', 'header', 'estudio']))
    @if ($variante === 'estudio')
        @php
            $consulta = $franquia['consultas'];
            $livres = static fn (array $e) => $e['livres'] ?? max(0, $e['limite'] - $e['usado']);
            $percentualLivre = static fn (array $e) => $e['limite'] > 0 ? min(100, 100 * $livres($e) / $e['limite']) : 0;
            $percentualConsultas = $percentualLivre($consulta);
            $numero = static fn ($n) => number_format($n, 0, ',', '.');
        @endphp
        <svg class="studioMeter" viewBox="0 0 32 32" aria-hidden="true">
            <circle cx="16" cy="16" r="13" />
            @if ($percentualConsultas > 0)
                <circle cx="16" cy="16" r="13" pathLength="100" stroke-dasharray="{{ $percentualConsultas }} 100" transform="rotate(-90 16 16)" />
            @endif
            <path d="M10 20v-4m6 4v-9m6 9v-6" />
        </svg>
        @forelse (collect($eixosResumo)->groupBy('sufixo') as $periodo => $cotas)
            @foreach ($cotas as $e)
                <span data-franquia="{{ $e['chave'] }}" @class(['studioQuota', 'studioQuotaLow' => $percentualLivre($e) <= 20]) title="{{ ucfirst($e['rotulo']) }}">
                    <span>{{ $e['rotulo_estudio'] ?? ucfirst($e['rotulo']) }}</span>
                    <span class="studioAmount"><b>{{ $numero($livres($e)) }}</b> de {{ $numero($e['limite']) }}</span>
                    <span class="studioTrack" aria-hidden="true"><span style="width: {{ $percentualLivre($e) }}%"></span></span>
                </span>
            @endforeach
            @if ($periodo === 'hoje')
                <span class="studioHint">
                    <svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/></svg>
                    {{ $cotas->contains('dentro', true) ? 'Disponíveis até meia-noite' : 'Renovação à meia-noite' }}
                </span>
            @elseif ($periodo === 'no mês' || $periodo === 'no teste')
                <span class="studioHint">
                    <svg viewBox="0 0 24 24" aria-hidden="true"><rect x="3" y="5" width="18" height="16" rx="2"/><path d="M7 3v4m10-4v4M3 10h18"/></svg>
                    {{ $periodo === 'no mês' ? 'Renovação mensal' : ($especiais['livres'] > 0 ? 'Durante o teste' : 'Limite do teste atingido') }}
                </span>
            @elseif ($periodo === 'no ciclo')
                <span class="studioHint">Disponíveis neste ciclo</span>
            @endif
        @empty
            <span class="studioHint">Ver saldo e condições</span>
        @endforelse
    @elseif ($variante === 'header')
        <div class="topbar__plano-cotas">
            @forelse ($eixosResumo as $e)
                @php $restante = $e['livres'] ?? max(0, $e['limite'] - $e['usado']); @endphp
                <span class="topbar__plano-cota" data-franquia="{{ $e['chave'] }}" title="{{ ucfirst($e['rotulo']) }} disponíveis">
                    <strong style="color: {{ $restante <= 0 ? 'var(--ui-tint-red-text)' : ($e['pct'] >= 80 ? 'var(--ui-tint-amber-text)' : 'var(--ui-action)') }}">{{ number_format($restante, 0, ',', '.') }}/{{ number_format($e['limite'], 0, ',', '.') }}</strong>
                    {{-- Só o eixo de consultas é "ordinárias": localização e crédito têm rótulo próprio. --}}
                    @if(! empty($e['cabecalho']))
                        <span class="topbar__plano-cota-completa">{{ $e['cabecalho'][0] }}</span><span class="topbar__plano-cota-curta">{{ $e['cabecalho'][1] }}</span>
                    @else
                        {{ $e['rotulo'].' livres' }}
                    @endif
                </span>
            @empty
                <span>Sem cotas mensais</span>
            @endforelse
        </div>
    @elseif ($variante === 'resumo')
        <section class="flex flex-wrap items-center gap-x-5 gap-y-2 rounded border border-gray-300 border-l-4 bg-white px-4 py-2.5" style="border-left-color: var(--ui-action)" aria-label="Seu plano">
            <h2 class="text-sm font-semibold text-gray-900">Seu plano</h2>
            @if ($eixosResumo !== [])
                <div class="flex flex-wrap items-center gap-x-5 gap-y-1 text-sm text-gray-700">
                    @foreach ($eixosResumo as $e)
                        @php
                            $restante = $e['livres'] ?? max(0, $e['limite'] - $e['usado']);
                            $corEixo = $restante <= 0 ? 'var(--ui-tint-red-text)' : ($e['pct'] >= 80 ? 'var(--ui-tint-amber-text)' : 'var(--ui-action)');
                        @endphp
                        <span class="inline-flex items-baseline gap-1.5" aria-label="{{ ucfirst($e['rotulo']) }}: {{ number_format($restante, 0, ',', '.') }} de {{ number_format($e['limite'], 0, ',', '.') }} disponíveis">
                            <span>{{ $contexto === 'processos' ? 'Vagas' : ucfirst($e['rotulo']) }}</span>
                            <strong class="tabular-nums" style="color: {{ $corEixo }}">{{ number_format($restante, 0, ',', '.') }}/{{ number_format($e['limite'], 0, ',', '.') }}</strong>
                            <span class="text-gray-500">livres</span>
                        </span>
                    @endforeach
                </div>
            @else
                <span class="text-sm text-gray-600">{{ $contexto === 'processos' ? 'Sem vagas incluídas' : 'Sem cotas mensais' }}</span>
            @endif
            <a href="{{ route('app.saldo') }}" data-link class="ml-auto text-sm font-semibold whitespace-nowrap hover:underline" style="color: var(--ui-action)">Ver detalhes <span aria-hidden="true">→</span></a>
        </section>
    @elseif ($variante === 'chip')
        @php $c = $eixos[0]; $restante = $c['livres'] ?? max(0, $c['limite'] - $c['usado']); @endphp
        <span class="inline-flex items-center gap-2 rounded-full px-3 py-1 text-xs font-medium text-white"
              style="background-color: {{ $cor($c['pct']) }}"
              title="Renova em {{ $franquia['renova_em']?->format('d/m/Y') }}">
            {{ number_format($restante, 0, ',', '.') }} {{ $c['rotulo'] }} inclusas restantes
        </span>
    @else
        <section class="rounded-lg border border-gray-200 bg-white p-4" aria-label="Consumo incluído no plano">
            <div class="flex flex-wrap items-center justify-between gap-x-4 gap-y-1">
                <h3 class="text-base font-semibold text-gray-900">Incluído no seu plano</h3>
                @if ($franquia['renova_em'])
                    <span class="text-sm text-gray-600">
                        Renova em {{ $franquia['renova_em']->format('d/m/Y') }}
                    </span>
                @endif
            </div>

            <div class="mt-3 grid gap-2 {{ count($eixos) >= 3 ? 'lg:grid-cols-3' : (count($eixos) === 2 ? 'md:grid-cols-2' : '') }}">
                @foreach ($eixos as $e)
                    @php
                        $restante = $e['livres'] ?? max(0, $e['limite'] - $e['usado']);
                        $corEixo = $restante <= 0 ? 'var(--ui-tint-red-text)' : ($e['pct'] >= 80 ? 'var(--ui-tint-amber-text)' : 'var(--ui-action)');
                    @endphp
                    <div class="rounded border border-gray-200 bg-gray-50 px-3 py-2">
                        <div class="flex flex-wrap items-baseline justify-between gap-x-3 gap-y-0.5">
                            <span class="text-sm font-semibold text-gray-700">{{ ucfirst($e['rotulo']) }}</span>
                            <span class="text-sm tabular-nums" style="color: {{ $corEixo }}">
                                @if ($e['teto_trial'] ?? false)
                                    Limite do teste atingido
                                @else
                                    <strong>{{ number_format($restante, 0, ',', '.') }}</strong> de {{ number_format($e['limite'], 0, ',', '.') }} restantes
                                @endif
                            </span>
                        </div>
                        <div class="mt-2 h-2 w-full overflow-hidden rounded-full" style="background-color: var(--ui-surface-strong)" role="progressbar" aria-label="{{ ucfirst($e['rotulo']) }} utilizadas" aria-valuemin="0" aria-valuemax="{{ $e['limite'] }}" aria-valuenow="{{ min($e['usado'], $e['limite']) }}">
                            <div class="h-full rounded-full" style="width: {{ min(100, max(0, $e['pct'])) }}%; background-color: {{ $corEixo }}"></div>
                        </div>
                    </div>
                @endforeach
            </div>

            <details class="mt-3 text-sm text-gray-600">
                <summary class="cursor-pointer">
                    @if($diaria)
                        As cotas diárias renovam à meia-noite. O saldo cobre os excedentes.
                    @else
                    O excedente é cobrado do saldo pelo preço do seu plano.
                    @endif
                    <span class="font-semibold" style="color: var(--ui-action)">Entenda as cotas</span>
                </summary>
                @if($diaria)
                    <p class="mt-2 leading-relaxed">Consultas e certidões elegíveis compartilham a cota diária e usam uma unidade por fonte e alvo. @if ($especiais)As especiais usam uma cota separada {{ $especiais['teste'] ? 'durante o teste' : 'por ciclo mensal' }}. @endif O valor de cada excedente aparece antes da confirmação.</p>
                    @if ($franquia['cartorio']['limite'] !== null)
                        <p class="mt-2 leading-relaxed">A cota de cartório dispensa a taxa do serviço. Os emolumentos continuam devidos.</p>
                    @endif
                @elseif($ordinarias)
                    <p class="mt-2 leading-relaxed">Consultas e certidões ordinárias usam a mesma cota: uma unidade por fonte e alvo. Extraordinárias e cartórios são cobrados à parte, com preço antes de confirmar.</p>
                @else
                <p class="mt-2 leading-relaxed">Fontes mais caras podem consumir mais de uma consulta. Certidões de tribunais elegíveis têm cota própria e contam uma cada, assim como as pesquisas de protesto (resumo) e de dívida ativa (CADIN). Processos são vagas de monitoramento, não varreduras.</p>
                @endif
            </details>
        </section>
    @endif
@endif
@if ($eixos === [] && ! in_array($variante, ['chip', 'resumo', 'header', 'estudio']))
    <div class="rounded border border-gray-300 bg-white px-4 py-3 text-sm text-gray-700">
        Seu plano não define cotas mensais de consultas e certidões.
        <a href="{{ route('app.saldo') }}" data-link class="font-semibold underline" style="color: var(--ui-action)">Ver condições e saldo</a>
    </div>
@endif
