{{-- Atalhos do painel. O conjunto vem FIXO por visão (DashboardController::ATALHOS_POR_VISAO),
     não de preferência do usuário: o painel "Personalizar" saiu em 2026-08-12 porque a visão já
     resolve por default o que ele pedia que cada um configurasse à mão.

     Visual (2026-08-21): eram quatro retângulos vazios de borda cinza-300 e texto cinza-700 — ao
     lado dos KPIs liam como campo desabilitado, não como ação. Agora cada atalho é um cartão com
     ícone e o primeiro da visão é o botão primário navy (`#1e4679`, cor de AÇÃO do design system,
     docs/plataforma/design-system/README.md). O ícone vem do rótulo, não de configuração: o
     conjunto é fixo, e mapa no controller só para desenho seria estado a mais para manter. --}}
@php
    // Marcação INTERNA do <svg> por rótulo (viewBox 24, traço, sem fill). Rótulo que não estiver
    // aqui cai na seta — atalho novo entra sem ícone, nunca sem cartão.
    $iconesAtalho = [
        'Nova consulta' => '<circle cx="11" cy="11" r="6.5"/><path d="m16 16 4.5 4.5"/>',
        'Importar EFD' => '<path d="M12 15V4m0 0L8 8m4-4 4 4"/><path d="M4 15v3a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2v-3"/>',
        'Verificar notas' => '<path d="M6 3h8l4 4v14a1 1 0 0 1-1 1H6a1 1 0 0 1-1-1V4a1 1 0 0 1 1-1Z"/><path d="M14 3v4h4"/><path d="m9 14 2 2 4-4"/>',
        'BI Fiscal' => '<path d="M4 20V10m5 10V4m5 16v-7m5 7V7"/>',
        'Monitorar processo' => '<path d="M12 4v16"/><path d="M7 20h10"/><path d="M4.5 8h15"/><path d="M7.5 8 5 13a2.5 2.5 0 0 0 5 0L7.5 8Z"/><path d="M16.5 8 14 13a2.5 2.5 0 0 0 5 0L16.5 8Z"/>',
        'Prazos e audiências' => '<rect x="3.5" y="5" width="17" height="15" rx="2"/><path d="M8 3v4M16 3v4M3.5 10h17"/>',
        'Vigilância de partes' => '<path d="M2.5 12S6 5.5 12 5.5 21.5 12 21.5 12 18 18.5 12 18.5 2.5 12 2.5 12Z"/><circle cx="12" cy="12" r="2.75"/>',
        'Cálculos judiciais' => '<rect x="5" y="3" width="14" height="18" rx="2"/><path d="M8.5 7h7M8.5 11h.01M12 11h.01M15.5 11h.01M8.5 14.5h.01M12 14.5h.01M15.5 14.5h.01M8.5 18h.01M12 18h3.5"/>',
        'Matrícula do imóvel' => '<path d="M4 10.5 12 4l8 6.5"/><path d="M6 9.5V20h12V9.5"/><path d="M10 20v-5h4v5"/>',
        'Busca de bens' => '<circle cx="10.5" cy="10.5" r="6"/><path d="m15 15 5 5"/><path d="M12.2 8.6h-2.4a1.3 1.3 0 0 0 0 2.6h1.4a1.3 1.3 0 0 1 0 2.6H8.8"/>',
        'Certidões das partes' => '<path d="M6 3h8l4 4v14a1 1 0 0 1-1 1H6a1 1 0 0 1-1-1V4a1 1 0 0 1 1-1Z"/><path d="M14 3v4h4"/><path d="M8.5 12h7M8.5 16h4.5"/>',
        'Clientes' => '<circle cx="9" cy="8.5" r="3.25"/><path d="M3.5 19.5a5.5 5.5 0 0 1 11 0"/><path d="M16 6.2a3.25 3.25 0 0 1 0 6.1"/><path d="M17.5 14.5a5.5 5.5 0 0 1 3 4.9"/>',
    ];
    $iconePadrao = '<path d="M5 12h14M13 6l6 6-6 6"/>';
@endphp
{{-- Hover/estado navy e tamanho do cartão moram aqui, não em utility: cor de hover e tile de ícone
     seriam classes NOVAS do Tailwind, e classe nova só nasce em `npm run build` — o CSS buildado
     não a teria. Mesmo motivo do bloco em `consulta/fontes.blade.php`. --}}
<style>
    .atalho {
        display: flex; align-items: center; gap: 12px;
        min-height: 58px; padding: 10px 12px;
        border: 1px solid var(--ui-border); border-radius: 4px;
        background-color: var(--ui-surface); color: var(--ui-text);
        transition: border-color .15s ease, background-color .15s ease, box-shadow .15s ease;
    }
    .atalho:hover { border-color: var(--ui-action); background-color: var(--ui-tint-action-bg); box-shadow: 0 1px 3px rgba(30, 70, 121, .14); }
    .atalho:focus-visible { outline: 2px solid var(--ui-action); outline-offset: 2px; }
    .atalho-icone {
        display: flex; align-items: center; justify-content: center;
        width: 32px; height: 32px; flex-shrink: 0;
        border-radius: 6px; background-color: var(--ui-tint-action-bg); color: var(--ui-action);
        transition: background-color .15s ease, color .15s ease;
    }
    .atalho-icone svg { width: 18px; height: 18px; }
    .atalho:hover .atalho-icone { background-color: var(--ui-action); color: #fff; }
    .atalho-seta { flex-shrink: 0; width: 14px; height: 14px; color: var(--ui-text-faint); transition: color .15s ease; }
    .atalho:hover .atalho-seta { color: var(--ui-action); }
    /* Primeiro atalho da visão = ação principal daquela persona; é o único sólido. */
    .atalho-primario { background-color: var(--ui-action); border-color: var(--ui-action); color: #fff; }
    .atalho-primario:hover { background-color: var(--ui-action-hover); border-color: var(--ui-action); }
    .atalho-primario .atalho-icone { background-color: rgba(255, 255, 255, .18); color: #fff; }
    .atalho-primario:hover .atalho-icone { background-color: rgba(255, 255, 255, .26); color: #fff; }
    .atalho-primario .atalho-seta, .atalho-primario:hover .atalho-seta { color: rgba(255, 255, 255, .75); }
    @media (max-width: 639px) {
        /* Duas colunas em 390px: rótulo de duas palavras não pode empurrar o ícone. */
        .atalho { gap: 10px; padding: 10px; min-height: 60px; }
        /* Nome do atalho é a AÇÃO que o card oferece — conteúdo, não legenda. 16px. */
        .atalho-rotulo { font-size: 16px; }
    }
</style>
<div class="bg-white rounded border border-gray-300 overflow-hidden mb-4 sm:mb-6">
    <div class="bg-gray-50 px-4 py-2 border-b border-gray-200">
        <span class="text-base font-semibold text-gray-900">Atalhos</span>
    </div>
    <div class="p-4">
        <div class="grid grid-cols-2 sm:grid-cols-4 gap-2 sm:gap-3">
            @foreach($atalhos as $label => $url)
                <a href="{{ $url }}" data-link class="atalho{{ $loop->first ? ' atalho-primario' : '' }}">
                    <span class="atalho-icone">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                            {!! $iconesAtalho[$label] ?? $iconePadrao !!}
                        </svg>
                    </span>
                    <span class="atalho-rotulo min-w-0 text-base font-semibold leading-tight">{{ $label }}</span>
                    <svg class="atalho-seta hidden sm:block" style="margin-left:auto" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                        <path d="m9 6 6 6-6 6"/>
                    </svg>
                </a>
            @endforeach
        </div>
    </div>
</div>
