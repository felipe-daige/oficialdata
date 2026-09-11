{{-- Linha de relacionamento/contraparte (flex, mobile-safe — não é <td>).
     Nome trunca à esquerda (min-w-0); valores ficam visíveis à direita (shrink-0).
     Espera: $rel, $papelTexto (cor de TEXTO por papel — ver relacionamento-fiscal), $papelLabel. --}}
@php($relNome = $rel['nome'] ?? $rel['empresa_nome'] ?? '—')
@php($relPropria = $rel['is_propria'] ?? $rel['is_empresa_propria'] ?? false)
@php($relEntrada = (float) ($rel['valor_entrada'] ?? 0))
@php($relSaida = (float) ($rel['valor_saida'] ?? 0))
<div class="flex items-start justify-between gap-3 px-3 py-2 text-sm">
    <div class="min-w-0">
        <p class="text-gray-800 truncate" title="{{ $relNome }}">{{ $relNome }}@if($relPropria) <span class="text-gray-500">(própria)</span>@endif</p>
        <p class="font-semibold leading-tight" style="color: {{ $papelTexto[$rel['papel']] ?? 'var(--ui-text-soft)' }}">{{ $papelLabel[$rel['papel']] ?? '—' }}</p>
    </div>
    <div class="shrink-0 text-right font-mono tabular-nums text-gray-900">
        <p>R$&nbsp;{{ number_format($relEntrada + $relSaida, 2, ',', '.') }}</p>
        @if($relEntrada > 0)<p class="text-sm leading-tight font-normal" style="color: var(--ui-tint-action-text)">↓ entrada R$&nbsp;{{ number_format($relEntrada, 2, ',', '.') }}</p>@endif
        @if($relSaida > 0)<p class="text-sm leading-tight font-normal" style="color: var(--ui-tint-green-text)">↑ saída R$&nbsp;{{ number_format($relSaida, 2, ',', '.') }}</p>@endif
    </div>
</div>
