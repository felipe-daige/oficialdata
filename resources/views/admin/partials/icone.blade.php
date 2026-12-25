{{--
    Ícone de traço (24×24, traço 2) do admin. Parâmetros: nome (chave abaixo) e tamanho em px (padrão 20).
    Passe sempre o tamanho quando a view que inclui tiver uma variável com esse nome: o include herda o escopo.
    Nome desconhecido quebra a renderização de propósito: ícone sumido em silêncio passa na revisão.
    O tamanho vai inline porque o estudio-base.css fixa `svg { width: 19px }`, e CSS vence o atributo.
--}}
@php
    $tracos = [
        'relogio' => '<circle cx="12" cy="12" r="10"/><path d="M12 6v6l4 2"/>',
        'equipe' => '<circle cx="9" cy="8" r="4"/><path d="M2 21v-2a7 5 0 0 1 14 0v2M16 5a3 3 0 0 1 0 6m2 4q4 1 4 6"/>',
        'lista' => '<path d="M8 6h13M8 12h13M8 18h13M3 6h.01M3 12h.01M3 18h.01"/>',
        'carteira' => '<path d="M19 7V4a1 1 0 0 0-1-1H5a2 2 0 0 0 0 4h15a1 1 0 0 1 1 1v4h-3a2 2 0 0 0 0 4h3a1 1 0 0 0 1-1v-2a1 1 0 0 0-1-1"/><path d="M3 5v14a2 2 0 0 0 2 2h15a1 1 0 0 0 1-1v-4"/>',
        'tela' => '<rect x="2" y="4" width="20" height="13" rx="2"/><path d="M8 21h8M12 17v4"/>',
        'estrela' => '<path d="M12 2l3 7h7l-5.5 4.5 2 7.5L12 17l-6.5 4 2-7.5L2 9h7z"/>',
        'escudo' => '<path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"/>',
        'voltar' => '<path d="M19 12H5M12 19l-7-7 7-7"/>',
        'lua' => '<path d="M12 3a6 6 0 0 0 9 9 9 9 0 1 1-9-9Z"/>',
        'lupa' => '<circle cx="11" cy="11" r="7"/><path d="m21 21-4.3-4.3"/>',
        'seta' => '<path d="m9 18 6-6-6-6"/>',
        'alerta' => '<path d="M12 3 2 21h20L12 3zM12 10v5M12 18h.01"/>',
        'chave' => '<circle cx="7.5" cy="15.5" r="5.5"/><path d="m21 2-9.6 9.6M15.5 7.5l3 3L22 7l-3-3"/>',
        'balao' => '<path d="M21 15a2 2 0 0 1-2 2H7l-4 4V5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2z"/>',
        'tarefa' => '<rect x="3" y="3" width="18" height="18" rx="4"/><path d="m7 12 3 3 7-7"/>',
        'cadeado' => '<rect x="4" y="11" width="16" height="10" rx="2"/><path d="M8 11V7a4 4 0 0 1 8 0v4"/>',
        'okc' => '<circle cx="12" cy="12" r="10"/><path d="m9 12 2 2 4-4"/>',
        'mais' => '<path d="M12 5v14M5 12h14"/>',
        'menu' => '<path d="M4 6h16M4 12h16M4 18h16"/>',
        'doc' => '<path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><path d="M14 2v6h6M8 13h8M8 17h5"/>',
        'x' => '<path d="M18 6 6 18M6 6l12 12"/>',
        'whatsapp' => '<path d="M20.5 11.8a8.5 8.5 0 0 1-12.6 7.4L3.5 20.5l1.3-4.3A8.5 8.5 0 1 1 20.5 11.8Z"/>',
        'predio' => '<rect x="4" y="2" width="16" height="20" rx="2"/><path d="M9 22v-4h6v4M8 6h.01M12 6h.01M16 6h.01M8 10h.01M12 10h.01M16 10h.01"/>',
    ];
    $tamanhoIcone = (int) ($tamanho ?? 20);
@endphp
<svg class="adm-svg" width="{{ $tamanhoIcone }}" height="{{ $tamanhoIcone }}" style="width:{{ $tamanhoIcone }}px;height:{{ $tamanhoIcone }}px" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false">{!! $tracos[$nome] !!}</svg>
