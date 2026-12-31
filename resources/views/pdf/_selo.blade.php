@php
    $tom = $tom ?? match ($estado) {
        'Consta' => 'restricao',
        'Nada Consta' => 'ok',
        'Sem Emissão' => 'alerta',
        'Encontrado', 'Em Andamento' => 'info',
        'Não Encontrado', 'Fora do Ar' => 'neutro',
        'Oficial', 'Comercial' => 'fonte',
    };
    [$texto, $fundo, $borda] = match ($tom) {
        'restricao' => ['#a8251b', '#fce7e4', '#f1bfb8'],
        'ok' => ['#12663f', '#e3f4ea', '#b3dcc4'],
        'alerta' => ['#8a5a00', '#fff3d6', '#efd08f'],
        'info' => ['#1a4fd0', '#e8effd', '#c4d3f6'],
        'neutro' => ['#45536a', '#edf1f6', '#dce2ea'],
        'fonte' => ['#0e1a2b', '#ffffff', '#7e8b9d'],
    };
@endphp
<span class="selo" style="color: {{ $texto }}; background-color: {{ $fundo }}; border-color: {{ $borda }}">{{ \App\Support\Pdf\FrasesResultado::rotulo($estado) }}</span>
