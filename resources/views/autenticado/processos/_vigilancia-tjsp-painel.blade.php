@php
    $escoposTjsp = [];
    foreach ($vigilanciasTjsp as $vigilanciaTjsp) {
        $escopo = app(\App\Services\Monitoramento\EstadoVigilanciaTjsp::class)->apresentar($vigilanciaTjsp);
        if ($escopo) $escoposTjsp[] = ['nome' => $vigilanciaTjsp->nomeDaParte(), 'grau' => $vigilanciaTjsp->grau, 'escopo' => $escopo];
    }
@endphp
@if($escoposTjsp !== [])
    <link rel="stylesheet" href="{{ asset('css/tjsp-vigilancia.css') }}?v={{ filemtime(public_path('css/tjsp-vigilancia.css')) }}">
    <section class="tjsp-painel" aria-label="Alcance das verificações do TJSP">
        <h2>Alcance das verificações do TJSP</h2>
        <p>Há verificações parciais ou indisponíveis. Consulte a data e os acervos de cada parte antes de interpretar a ausência de avisos.</p>
        @foreach($escoposTjsp as $itemTjsp)
            <h3>{{ $itemTjsp['nome'] }} · {{ $itemTjsp['grau'] }}º grau</h3>
            @include('autenticado.processos._vigilancia-tjsp-escopo', ['escopoTjsp' => $itemTjsp['escopo']])
        @endforeach
    </section>
@endif
