{{--
    Ícone de um cartão de intenção da etapa 2 do cadastro (`config/cadastro.intencoes.*.icone`).

    SVG inline com `currentColor` — a cor vem do `.intencao-icone`, que tem valor próprio no tema
    escuro. Glifo unicode (◎ ◍ ⌸) foi recusado de propósito: cada sistema desenha o seu.

    @param string $icone  lupa | rede | processo | agenda
--}}
@php
    $traco = 'width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round"';
@endphp

@switch($icone)
    @case('rede')
        {{-- Rede de vínculos: um nó central ligado a três. --}}
        <svg {!! $traco !!} aria-hidden="true">
            <circle cx="12" cy="12" r="2.5"/>
            <circle cx="5" cy="5" r="2"/>
            <circle cx="19" cy="6" r="2"/>
            <circle cx="17" cy="19" r="2"/>
            <path d="M10.3 10.3 6.5 6.5M13.8 10.6 17.3 7.6M13.4 14 15.9 17.2"/>
        </svg>
        @break

    @case('processo')
        {{-- Autos: folha com linhas e uma dobra. --}}
        <svg {!! $traco !!} aria-hidden="true">
            <path d="M14 3H7a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h10a2 2 0 0 0 2-2V8z"/>
            <path d="M14 3v5h5M9 13h6M9 17h4"/>
        </svg>
        @break

    @case('agenda')
        {{-- Agenda: calendário com um dia marcado. --}}
        <svg {!! $traco !!} aria-hidden="true">
            <rect x="4" y="5" width="16" height="16" rx="2"/>
            <path d="M8 3v4M16 3v4M4 10h16"/>
            <circle cx="12" cy="15" r="1.4" fill="currentColor" stroke="none"/>
        </svg>
        @break

    @default
        {{-- lupa — consultar um documento. --}}
        <svg {!! $traco !!} aria-hidden="true">
            <circle cx="11" cy="11" r="6.5"/>
            <path d="m20 20-4.4-4.4"/>
        </svg>
@endswitch
