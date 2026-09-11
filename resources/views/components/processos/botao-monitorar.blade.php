@props(['numero', 'grau' => null, 'rotulo' => 'Monitorar', 'inverso' => false])
@php
    $precos = app(\App\Services\Monitoramento\PrecoMonitoramento::class);
    $valor = $precos->porVarreduraDe(auth()->user(), $precos->chaveFonteDe($numero, $grau));
@endphp
<button type="button" data-monitorar="{{ $numero }}"
        class="px-3 py-1.5 rounded text-sm font-semibold transition-opacity hover:opacity-90 disabled:opacity-40"
        style="background-color: {{ $inverso ? 'var(--ui-surface)' : 'var(--ui-action)' }}; color: {{ $inverso ? 'var(--ui-action)' : '#ffffff' }}">
    {{ $valor == 0 ? 'Monitorar grátis' : $rotulo.' · R$ '.number_format($valor, 2, ',', '.').'/verificação' }}
</button>
