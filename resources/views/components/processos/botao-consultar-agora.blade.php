{{-- "Consultar agora": lê o processo no tribunal UMA vez, ao lado do "Monitorar" (2026-09-30).
     Mesmo motor da consulta única da OAB (`POST /app/processos/{id}/consultar` →
     `ConsultaUnicaProcesso`): cobra uma verificação, estorna se o tribunal não responder, e o cartão
     de espera da tela acompanha. No processo monitorado vira "Verificar agora" — adianta a leitura
     sem esperar o ciclo. Tribunal não atendido: o botão fica, desabilitado, com o motivo e o portal.

     Botão de CONTORNO sobre o navy: o "Monitorar" (sólido branco) continua sendo a ação principal. --}}
@props(['processo'])
@php
    $router = app(\App\Services\Monitoramento\TribunalRouter::class);
    $motivoNaoCobre = $router->motivoNaoCobre($processo->numero_cnj, $processo->grau);
    $precos = app(\App\Services\Monitoramento\PrecoMonitoramento::class);
    $valorConsulta = $motivoNaoCobre === null
        ? $precos->porVarreduraDe(auth()->user(), $precos->chaveFonteDe($processo->numero_cnj, $processo->grau))
        : null;
    $rotuloConsulta = $processo->monitorado ? 'Verificar agora' : 'Consultar agora';
    $portalOficial = $motivoNaoCobre !== null
        ? \App\Support\Monitoramento\PortalProcessualOficial::url($processo->numero_cnj, (int) ($processo->grau ?? 1))
        : null;
@endphp
@if($motivoNaoCobre === null && \App\Services\Monitoramento\ConsultaUnicaProcesso::emAndamento($processo))
    {{-- Leitura em curso (deste botão ou do agendador): clicar de novo só acompanharia a mesma espera.
         Sai desabilitado; o `processos.js` reabilita quando a espera termina sem recarregar a tela
         (tribunal fora do ar) — com sucesso a tela recarrega e volta ao botão normal. --}}
    <button type="button" data-consultar-agora="{{ $processo->id }}" data-em-andamento
            data-rotulo="{{ $rotuloConsulta }} · {{ $valorConsulta == 0 ? 'grátis' : 'R$ '.number_format($valorConsulta, 2, ',', '.') }}"
            disabled aria-disabled="true"
            onclick="window.consultarProcessoAgora && window.consultarProcessoAgora(this)"
            title="Já estamos lendo este processo no tribunal. O botão volta quando a consulta terminar."
            class="flex-1 sm:flex-none inline-flex items-center justify-center gap-2 px-3 py-2 sm:py-1.5 rounded text-sm font-semibold cursor-wait disabled:opacity-60"
            style="background-color: transparent; color: #ffffff; border: 1px solid rgba(255,255,255,0.55)">
        <svg class="animate-spin" width="14" height="14" viewBox="0 0 24 24" fill="none" aria-hidden="true"><circle cx="12" cy="12" r="9" stroke="currentColor" stroke-opacity=".3" stroke-width="3"/><path d="M21 12a9 9 0 0 0-9-9" stroke="currentColor" stroke-width="3" stroke-linecap="round"/></svg>
        <span>Consultando o tribunal…</span>
    </button>
@elseif($motivoNaoCobre === null)
    <button type="button" data-consultar-agora="{{ $processo->id }}"
            onclick="window.consultarProcessoAgora && window.consultarProcessoAgora(this)"
            title="Lê a ficha e as movimentações no tribunal agora. Se o tribunal não responder, o valor volta ao saldo."
            class="flex-1 sm:flex-none text-center px-3 py-2 sm:py-1.5 rounded text-sm font-semibold transition-opacity hover:opacity-90 disabled:opacity-50"
            style="background-color: transparent; color: #ffffff; border: 1px solid rgba(255,255,255,0.55)">
        {{ $rotuloConsulta }} · {{ $valorConsulta == 0 ? 'grátis' : 'R$ '.number_format($valorConsulta, 2, ',', '.') }}
    </button>
@else
    <span class="flex-1 sm:flex-none inline-flex items-center gap-2 flex-wrap">
        <button type="button" disabled aria-disabled="true" title="{{ $motivoNaoCobre }}"
                class="px-3 py-1.5 rounded text-sm font-semibold cursor-not-allowed"
                style="background-color: transparent; color: rgba(255,255,255,0.6); border: 1px dashed rgba(255,255,255,0.4)">
            {{ $rotuloConsulta }} · indisponível
        </button>
        @if($portalOficial)
            <a href="{{ $portalOficial }}" target="_blank" rel="noopener noreferrer"
               class="text-sm hover:underline" style="color: #bfd4ec">Portal do tribunal</a>
        @endif
    </span>
@endif
