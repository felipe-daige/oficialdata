{{-- Barra de distribuição (regular/atenção/indeterminado/dados/falha/neutro) de uma fonte da
     Análise da Consulta. Espera $f (com total/regular/atencao/indeterminado/dados/falha/neutro).
     `dados` = fonte cadastral (JUCESP, ANVISA, AVCB, CCM): teal neutro, nunca verde — verde
     afirmaria regularidade que uma ficha societária não atesta. --}}
@php($tot = max(1, (int) ($f['total'] ?? 0)))
<div class="flex h-2.5 w-full rounded-full overflow-hidden" style="background-color: var(--ui-canvas)">
    @if((int) ($f['regular'] ?? 0) > 0)<div style="width: {{ round(($f['regular'] / $tot) * 100, 2) }}%; background-color: #047857" title="Regular: {{ (int) $f['regular'] }}"></div>@endif
    @if((int) ($f['dados'] ?? 0) > 0)<div style="width: {{ round(($f['dados'] / $tot) * 100, 2) }}%; background-color: #0f766e" title="Consultada (dado cadastral, sem veredito): {{ (int) $f['dados'] }}"></div>@endif
    {{-- Pago e ainda na fila da origem. Âmbar e nunca teal: teal aqui pintava a barra inteira de
         "consultada" sobre um documento que ainda não existe. --}}
    @if((int) ($f['aguardando'] ?? 0) > 0)<div style="width: {{ round(($f['aguardando'] / $tot) * 100, 2) }}%; background-color: #f59e0b" title="Em emissão no cartório (pago, ainda na fila): {{ (int) $f['aguardando'] }}"></div>@endif
    @if((int) ($f['atencao'] ?? 0) > 0)<div style="width: {{ round(($f['atencao'] / $tot) * 100, 2) }}%; background-color: #dc2626" title="Atenção: {{ (int) $f['atencao'] }}"></div>@endif
    @if((int) ($f['indeterminado'] ?? 0) > 0)<div style="width: {{ round(($f['indeterminado'] / $tot) * 100, 2) }}%; background-color: #b45309" title="Indeterminado: {{ (int) $f['indeterminado'] }}"></div>@endif
    @if((int) ($f['falha'] ?? 0) > 0)<div style="width: {{ round(($f['falha'] / $tot) * 100, 2) }}%; background-color: #b45309" title="Falha de consulta: {{ (int) $f['falha'] }}"></div>@endif
    @if((int) ($f['neutro'] ?? 0) > 0)<div style="width: {{ round(($f['neutro'] / $tot) * 100, 2) }}%; background-color: #9ca3af" title="Não consultado: {{ (int) $f['neutro'] }}"></div>@endif
</div>
