{{-- Pares rótulo => valor em grade de três; valor longo ocupa linha inteira. --}}
@php
    $paresCurtos = [];
    $paresLongos = [];
    foreach ($pares as $rotuloPar => $valorPar) {
        $valorPar = trim((string) $valorPar) !== '' ? (string) $valorPar : '—';
        if (mb_strlen($valorPar) > 44 || str_contains($valorPar, "\n")) { $paresLongos[$rotuloPar] = $valorPar; } else { $paresCurtos[$rotuloPar] = $valorPar; }
    }
@endphp
@if($paresCurtos)
    <table class="evidencia-campos">
        @foreach(array_chunk($paresCurtos, 3, true) as $trio)
            <tr>
                @foreach($trio as $rotuloPar => $valorPar)
                    <td>@include('reports.consulta-evidencia._campo', ['item' => ['rotulo' => $rotuloPar, 'valor' => $valorPar]])</td>
                @endforeach
                @for($vazioPar = count($trio); $vazioPar < 3; $vazioPar++)<td></td>@endfor
            </tr>
        @endforeach
    </table>
@endif
@foreach($paresLongos as $rotuloPar => $valorPar)
    <div class="evidencia-campo-longo">@include('reports.consulta-evidencia._campo', ['item' => ['rotulo' => $rotuloPar, 'valor' => $valorPar]])</div>
@endforeach
