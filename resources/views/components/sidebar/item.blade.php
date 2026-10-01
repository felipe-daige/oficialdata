@props(['href', 'conta' => false, 'icon' => null, 'atalho' => null, 'badge' => null, 'badgeLabel' => null, 'pill' => null, 'pillUntil' => null, 'pillTom' => 'novo', 'lock' => false])

@php
    $pillVisivel = ! $lock && $pill && (! $pillUntil || now()->lte(\Illuminate\Support\Carbon::parse($pillUntil)->endOfDay()));
    // Dois tons, mesma peça: `novo` anuncia o que ACABOU de entrar (verde), `breve` anuncia o que
    // ainda não abriu para este usuário (cinza). Cor inline por regra do design system — fundo de
    // badge em classe Tailwind compila `oklch()` e não pinta em todo browser.
    $pillCores = $pillTom === 'breve'
        ? ['bg' => '#e5e7eb', 'fg' => '#4b5563']
        : ['bg' => '#dcfce7', 'fg' => '#166534'];
    $rotulo = trim(strip_tags($slot));

    // ATALHO na própria linha: segundo destino do MESMO produto (Histórico dentro de Consulta),
    // ocupando o fim da linha em vez de uma linha nova. Não é um `<a>` dentro do `<a>` (HTML
    // inválido, e o clique cairia no destino de fora): a linha ganha um wrapper posicionado e o
    // atalho vive ao LADO do item, sobreposto à ponta direita dele. A faixa de ativo continua
    // sendo do item, então ela passa por baixo do atalho sem que ele ande de lugar.
    $temAtalho = filled(trim((string) $atalho));
@endphp

@if($temAtalho)<div class="sidebar__item-linha">@endif
<a href="{{ $href }}" data-link @if(! $conta)data-sidebar-link @endif title="{{ $lock ? $rotulo.' — recurso de plano pago' : $rotulo }}" {{ $attributes->merge(['class' => 'sidebar__item'.($temAtalho ? ' sidebar__item--com-atalho' : '')]) }}>
    @if($icon)
        {{ $icon }}
    @endif
    <span class="sidebar__item-label">{{ $slot }}</span>

    @if($badge)
        {{-- Pílula ancorada no canto superior direito do ÍCONE, igual nos dois estados da
             sidebar: não muda de forma nem de lugar quando o menu abre — ver `app.css`. Mesma
             peça que o contador da topbar (`.topbar__badge`), agora que o sino mora lá. --}}
        <span class="sidebar__item-badge-count" aria-label="{{ $badgeLabel ?? $badge }}">{{ $badge }}</span>
    @elseif($lock)
        <span style="margin-left:auto; display:inline-flex; align-items:center; justify-content:center; width:16px; height:16px; border-radius:9999px; background-color:rgba(255,255,255,0.16);" aria-label="Recurso de plano pago" data-lock-pill>
            <svg style="width:9px; height:9px; color:#dbe7f8" fill="none" stroke="currentColor" stroke-width="2.5" viewBox="0 0 24 24" aria-hidden="true">
                <path stroke-linecap="round" stroke-linejoin="round" d="M12 15v2m-6 4h12a2 2 0 002-2v-6a2 2 0 00-2-2H6a2 2 0 00-2 2v6a2 2 0 002 2zm10-10V7a4 4 0 00-8 0v4h8z"/>
            </svg>
        </span>
    @elseif($pillVisivel)
        <span style="margin-left:auto; white-space:nowrap; font-size:14px; font-weight:600; line-height:1.2; padding:2px 8px; border-radius:9999px; background-color:{{ $pillCores['bg'] }}; color:{{ $pillCores['fg'] }}; letter-spacing:0;">{{ $pill }}</span>
    @endif
</a>
@if($temAtalho){{ $atalho }}</div>@endif
