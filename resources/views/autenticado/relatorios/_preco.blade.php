@php
    $descontoPreco = max(0, min(100, (float) ($descontoRelatoriosPct ?? 0)));
    $valorPreco = round($precoOriginal * (1 - $descontoPreco / 100), 2);
    $formatarPreco = fn (float $valor) => 'R$ '.number_format($valor, 2, ',', '.');
@endphp
@if($descontoPreco > 0)
    <div class="rel-preco-valores">
        <s class="rel-preco-original" aria-label="Preço original">{{ $formatarPreco($precoOriginal) }}</s>
        <strong aria-label="Preço com desconto do seu plano">{{ $formatarPreco($valorPreco) }}</strong>
    </div>
    <span class="rel-preco-desconto">{{ number_format($descontoPreco, 0, ',', '.') }}% de desconto · preço inicial</span>
@else
    <strong>{{ $formatarPreco($precoOriginal) }}</strong>
@endif
