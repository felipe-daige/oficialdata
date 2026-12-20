{{-- Mesmo selo de consulta-cota.js. O catálogo já tem uma dica própria com as regras da fonte. --}}
@props(['cota', 'titulo' => true])
@if(! isset($cota['usado'], $cota['quando'], $cota['cheia'], $cota['rotulo'])
    || ($cota['limite'] ?? 0) <= 0 || ($cota['cheia'] && ! isset($cota['valor'])))
    {{ $cota['rotulo'] ?? $cota['curto'] ?? '' }}
@else
    @php
        $cheia = $cota['cheia'];
        $teste = $cota['teto_trial'] ?? false;
        $cartorio = $cota['cartorio'] ?? false;
        $peso = $cota['peso'] ?? 1;
        $restante = $cota['restante'] ?? 0;
        $percentual = min(100, max(0, 100 * $cota['usado'] / $cota['limite']));
        $preco = $cheia ? \App\Support\Dinheiro::brl($cota['valor']) : null;
        $nota = match (true) {
            $cheia && $cartorio => 'A partir de '.$preco,
            $cheia && ! $teste && $restante > 0 && $restante < $peso => 'Exige '.$peso.' · '.$preco,
            $cheia => $preco,
            $cartorio => 'Só emolumentos',
            $peso > 1 => $peso.' por alvo',
            default => null,
        };
    @endphp
    <span class="od-cota" role="img" aria-label="{{ $cota['rotulo'] }}" @if($titulo) title="{{ $cota['rotulo'] }}" @endif>
        <span class="quotaBadge{{ $cheia ? ' fullQuota' : '' }}" @unless($teste) data-uso @endunless
              style="background-color: {{ $cheia ? '#f59e0b1a' : '#10b9811a' }}; --uso-cota: {{ $percentual }}%">
            @if($teste)
                Limite do teste
            @else
                <strong>{{ $cota['usado'] }}/{{ $cota['limite'] }}</strong> {{ $cota['quando'] }}
            @endif
        </span>
        @if($nota)
            <span class="quotaNote">{{ $nota }}</span>
        @endif
    </span>
@endif
