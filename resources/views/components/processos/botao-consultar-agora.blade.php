{{-- "Consultar agora": lê o processo no tribunal UMA vez, ao lado do "Monitorar" (2026-09-30).
     Mesmo motor da consulta única da OAB (`POST /app/processos/{id}/consultar` →
     `ConsultaUnicaProcesso`): cobra uma verificação, estorna se o tribunal não responder, e o cartão
     de espera da tela acompanha. No processo monitorado vira "Verificar agora" — adianta a leitura
     sem esperar o ciclo. Tribunal não atendido: o botão fica, desabilitado, com o motivo e o portal.

     Fundo claro desde o redesenho da ficha (2026-10-25): no processo monitorado é a ação principal
     (sólido); sem monitoramento vira contorno, porque a principal passa a ser o "Monitorar".
     Classes `pf-btn*` em public/css/processo-ficha.css — o componente só existe na ficha. --}}
@props(['processo'])
@php
    $router = app(\App\Services\Monitoramento\TribunalRouter::class);
    $motivoNaoCobre = $router->motivoNaoCobre($processo->numero_cnj, $processo->grau);
    $precos = app(\App\Services\Monitoramento\PrecoMonitoramento::class);
    $valorConsulta = $motivoNaoCobre === null
        ? $precos->porVarreduraDe(auth()->user(), $precos->chaveFonteDe($processo->numero_cnj, $processo->grau))
        : null;
    $rotuloConsulta = $processo->monitorado ? 'Verificar Agora' : 'Consultar Agora';
    $portalOficial = $motivoNaoCobre !== null
        ? \App\Support\Monitoramento\PortalProcessualOficial::url($processo->numero_cnj, (int) ($processo->grau ?? 1))
        : null;
@endphp
{{-- O preço vai no selo de consumo ao lado do botão (24/12/2026): grátis sem limite ou o valor. --}}
@if($motivoNaoCobre === null)
<span class="inline-flex flex-wrap items-center gap-2">
@endif
@if($motivoNaoCobre === null && \App\Services\Monitoramento\ConsultaUnicaProcesso::emAndamento($processo))
    {{-- Leitura em curso (deste botão ou do agendador): clicar de novo só acompanharia a mesma espera.
         Sai desabilitado; o `processos.js` reabilita quando a espera termina sem recarregar a tela
         (tribunal fora do ar) — com sucesso a tela recarrega e volta ao botão normal. --}}
    <button type="button" data-consultar-agora="{{ $processo->id }}" data-em-andamento
            data-rotulo="{{ $rotuloConsulta }}"
            disabled aria-disabled="true"
            onclick="window.consultarProcessoAgora && window.consultarProcessoAgora(this)"
            title="Já estamos lendo este processo no tribunal. O botão volta quando a consulta terminar."
            class="pf-btn pf-btn--secundario cursor-wait">
        <svg class="animate-spin" width="14" height="14" viewBox="0 0 24 24" fill="none" aria-hidden="true"><circle cx="12" cy="12" r="9" stroke="currentColor" stroke-opacity=".3" stroke-width="3"/><path d="M21 12a9 9 0 0 0-9-9" stroke="currentColor" stroke-width="3" stroke-linecap="round"/></svg>
        <span>Consultando o tribunal…</span>
    </button>
@elseif($motivoNaoCobre === null)
    <button type="button" data-consultar-agora="{{ $processo->id }}"
            onclick="window.consultarProcessoAgora && window.consultarProcessoAgora(this)"
            title="Lê a ficha e as movimentações no tribunal agora. Se o tribunal não responder, o valor volta ao saldo."
            class="pf-btn {{ $processo->monitorado ? 'pf-btn--primario' : 'pf-btn--secundario' }}">
        {{ $rotuloConsulta }}
    </button>
@else
    <span class="inline-flex items-center gap-2 flex-wrap">
        <button type="button" disabled aria-disabled="true" title="{{ $motivoNaoCobre }}"
                class="pf-btn pf-btn--indisponivel">
            {{ $rotuloConsulta }}, Indisponível
        </button>
        @if($portalOficial)
            <a href="{{ $portalOficial }}" target="_blank" rel="noopener noreferrer"
               class="text-sm font-semibold hover:underline" style="color: var(--ui-action)">Portal do Tribunal</a>
        @endif
    </span>
@endif
@if($motivoNaoCobre === null)
    @if($valorConsulta == 0)
        <x-selo-consumo tipo="ilimitado" />
    @else
        <x-selo-consumo tipo="pago" :valor="$valorConsulta" />
    @endif
</span>
@endif
