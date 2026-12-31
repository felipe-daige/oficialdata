@php
    use App\Support\Reports\IconePdf;

    $icone = fn (string $nome, string $cor = '#7e8b9d') => IconePdf::uri($nome, $cor, '1.8');
    $tons = [
        'restricao' => ['#a8251b', '#fce7e4', '#f1bfb8'], 'ok' => ['#12663f', '#e3f4ea', '#b3dcc4'],
        'alerta' => ['#8a5a00', '#fff3d6', '#efd08f'], 'info' => ['#1a4fd0', '#e8effd', '#c4d3f6'],
        'neutro' => ['#45536a', '#edf1f6', '#dce2ea'],
    ];
    // Na contagem, antes de a página de cada parte existir, a remissão vale zero e ocupa o mesmo espaço.
    $paginaDaParte = fn (?string $nome) => $nome === null ? null : ($paginaDe[$nome] ?? 0);
    $paginaDoAnexo = fn (?int $deslocamento) => $deslocamento === null ? null : ($paginaDe['anexos'] ?? 0) + $deslocamento;
    $periodo = fn (?int $inicio, ?int $fim) => match (true) {
        $inicio !== null && $fim !== null && $fim > $inicio => "De {$inicio} a {$fim}",
        ($fim ?? $inicio) !== null => 'Visto em '.($fim ?? $inicio),
        default => '',
    };
@endphp
<div class="cabecalho-repetido">
    @include('pdf._topo', ['paginaAtual' => max(2, $paginaAtual)])
</div>
@if ($paginaAtual === 1)
    <div class="primeiro-topo">@include('pdf._topo')</div>
@endif
<div class="parte">
    @include('pdf.ficha._'.($parte === 'socios' ? 'patrimonio' : $parte))
</div>
