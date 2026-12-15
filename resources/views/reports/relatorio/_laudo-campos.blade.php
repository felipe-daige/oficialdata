{{-- Campos de um registro no laudo da Ficha: rótulo pequeno em cima, valor embaixo, sempre no mesmo lugar. Três por
     linha; o campo largo ocupa a linha inteira. Recebe $campos: lista de [rótulo, valor, largo]. Sem travessão. --}}
@php
    $linhasCampos = [];
    $aberta = [];
    foreach ($campos as $campo) {
        if ($campo[2]) {
            if ($aberta !== []) { $linhasCampos[] = $aberta; $aberta = []; }
            $linhasCampos[] = [$campo];
        } else {
            $aberta[] = $campo;
            if (count($aberta) === 3) { $linhasCampos[] = $aberta; $aberta = []; }
        }
    }
    if ($aberta !== []) { $linhasCampos[] = $aberta; }
@endphp
@foreach($linhasCampos as $linhaCampos)
<table class="campos"><tr>
@foreach($linhaCampos as [$rotuloCampo, $valorCampo, $largoCampo])
<td style="width: {{ $largoCampo ? '100' : '33.33' }}%;"><p class="campo-k">{{ $rotuloCampo }}</p><p @class(['campo-v', 'campo-curto' => ! $largoCampo])>{{ $valorCampo }}</p></td>
@endforeach
@for($vago = count($linhaCampos); $vago < 3 && ! $linhaCampos[0][2]; $vago++)
<td style="width: 33.33%;"></td>
@endfor
</tr></table>
@endforeach
