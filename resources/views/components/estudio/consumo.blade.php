@props(['eixos', 'plano', 'saldo', 'gratis' => null])

@php
    $numero = static fn ($n) => number_format($n, 0, ',', '.');
    $reais = 'R$ '.number_format($saldo, 2, ',', '.');
    $linhas = collect($eixos)->map(static function ($e) {
        // No teste o teto de custo pode esgotar as especiais antes do limite de unidades.
        $livres = $e['livres'] ?? max(0, $e['limite'] - $e['usado']);

        return $e + [
            'livres' => $livres,
            'baixa' => $livres * 5 <= $e['limite'],
        ];
    });
    $limite = $linhas->sum('limite');
    $total = $linhas->sum('livres');
    $baixas = $linhas->where('baixa', true)->count();
    $consulta = $linhas->firstWhere('chave', 'consultas');
    $periodo = ($consulta['diaria'] ?? false) ? 'de Hoje' : 'do Ciclo';
    $descricao = 'Plano '.$plano.', '.($limite ? $numero($total).' de '.$numero($limite).' livres no plano, ' : '')
        .'saldo '.$reais.($baixas ? ', '.$baixas.' no fim' : '');
@endphp

{{-- As grátis do dia vão nos dados do medidor: sem os atributos, a conta não tem limite. --}}
<section @class(['studioPlan', 'studioPlanLow' => $baixas]) data-saldo="{{ $saldo }}"
         @if ($gratis) data-gratis-livres="{{ $gratis['livres'] }}" data-gratis-limite="{{ $gratis['limite'] }}" @endif
         data-consumo="/app/investigacao/estudio/consultas?modo=consumo" aria-label="Consumo do Plano">
    <a class="studioPlanLink" href="/app/investigacao/estudio#conta/saldo" aria-label="{{ $descricao }}">
        @if ($limite)
            <svg class="studioRing" width="42" height="42" viewBox="0 0 44 44" aria-hidden="true">
                <circle cx="22" cy="22" r="19" />
                <circle class="studioRingValue" cx="22" cy="22" r="19" pathLength="100"
                        stroke-dasharray="{{ min(100, 100 * $total / $limite) }} 100" transform="rotate(-90 22 22)" />
                <text x="22" y="22" text-anchor="middle" dominant-baseline="central">{{ $numero($total) }}</text>
            </svg>
        @else
            <svg class="studioWallet" width="20" height="20" viewBox="0 0 24 24" aria-hidden="true"><path d="M19 8V5a1 1 0 0 0-1-1H5a2 2 0 0 0 0 4h15a1 1 0 0 1 1 1v10a1 1 0 0 1-1 1H5a2 2 0 0 1-2-2V6m18 6h-4a2 2 0 0 0 0 4h4"/></svg>
        @endif
        <span class="studioPlanName">Plano {{ $plano }}</span>
        <svg class="studioPlanArrow" width="17" height="17" viewBox="0 0 24 24" aria-hidden="true"><path d="m9 18 6-6-6-6"/></svg>
    </a>
    <div class="studioSummary">
        @if ($limite)
            <span class="studioAvailable">Livres no Plano</span>
            <div class="studioTotal"><b>{{ $numero($total) }}</b> de <span>{{ $numero($limite) }}</span></div>
            <div class="studioTrack" aria-hidden="true"><i style="width: {{ min(100, 100 * $total / $limite) }}%"></i></div>
            @if ($consulta)
                <div class="studioLimit" role="status" @if (!$consulta['baixa']) hidden @endif>
                    <span>Consultas {{ $periodo }} {{ $consulta['livres'] ? 'no Fim' : 'Acabaram' }}</span>
                </div>
            @endif
        @endif
        <div class="studioBalance">Saldo <b>{{ $reais }}</b></div>
    </div>
    @if ($limite)
        <button type="button" id="studioTypes" aria-expanded="false" aria-controls="studioDetails">
            <span>Ver por Tipo{{ $baixas ? ', '.$baixas.' no Fim' : '' }}</span>
            <svg viewBox="0 0 24 24" aria-hidden="true"><path d="m18 15-6-6-6 6"/></svg>
        </button>
        <section id="studioDetails" aria-label="Cotas por Tipo" hidden>
            @foreach ($linhas as $e)
                {{-- O selo da plataforma com as usadas sobre o total. O número é o mesmo da leitura
                     depois do pedido (estudio-consumo.js): usadas = total menos livres. O rótulo
                     já diz o período, e o selo não o repete. --}}
                <div @class(['studioQuota', 'studioQuotaLow' => $e['baixa']]) data-franquia="{{ $e['chave'] }}"
                     data-livres="{{ $e['livres'] }}" data-limite="{{ $e['limite'] }}" @if ($e['sufixo'] === 'hoje') data-diaria @endif @if ($e['sufixo'] === 'no teste') data-teste @endif>
                    <span class="studioQuotaLabel">{{ $e['rotulo_estudio'] }}</span>
                    <x-selo-consumo tipo="cota" :cota="['usado' => $e['limite'] - $e['livres'], 'limite' => $e['limite'], 'diaria' => $e['sufixo'] === 'hoje', 'teste' => $e['sufixo'] === 'no teste']" :periodo="false" />
                </div>
            @endforeach
            <a href="/app/investigacao/estudio#conta/saldo">Ver Plano e Saldo
                <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M5 12h14m-7-7 7 7-7 7"/></svg>
            </a>
        </section>
    @endif
</section>
