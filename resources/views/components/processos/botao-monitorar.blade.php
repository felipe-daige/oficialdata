@props(['numero', 'grau' => null, 'rotulo' => 'Monitorar', 'inverso' => false, 'curto' => false])
@php
    $precos = app(\App\Services\Monitoramento\PrecoMonitoramento::class);
    // Preço do MONITORAMENTO (mensal no Gratuito, por verificação nos demais), não o da consulta única.
    $valor = $precos->precoMonitoramentoDe(auth()->user(), $precos->chaveFonteDe($numero, $grau));
    $unidade = $precos->unidadeDe(auth()->user());
@endphp
{{-- `curto`: linha da tabela do acervo; a unidade sai do texto e fica no `title`. --}}
<button type="button" data-monitorar="{{ $numero }}"
        @if($curto && $valor != 0) title="R$ {{ number_format($valor, 2, ',', '.') }} por {{ $unidade }}" @endif
        class="px-3 py-1.5 rounded text-sm font-semibold transition-opacity hover:opacity-90 disabled:opacity-40"
        style="background-color: {{ $inverso ? 'var(--ui-surface)' : 'var(--ui-action-solido)' }}; color: {{ $inverso ? 'var(--ui-action)' : '#ffffff' }}">
    {{ $valor == 0 ? 'Monitorar grátis' : $rotulo.' · R$ '.number_format($valor, 2, ',', '.').($curto ? '' : '/'.$unidade) }}
</button>
