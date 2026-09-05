@props([
    // 'principal' — navy sólido, ocupa o resto da linha. É o que executa (e o que cobra).
    // 'saida'     — contorno cinza, encolhe. Cancelar/Fechar.
    // 'perigo'    — vermelho sólido, ocupa a linha. Só quando destruir É o objetivo da tela.
    // 'perigo-saida' — contorno vermelho que ENCOLHE. O padrão das confirmações de exclusão: o
    //               peso visual fica no botão que preserva (a navy sólida ao lado), porque o
    //               clique acidental que apaga histórico não tem desfazer.
    'variante' => 'principal',
    'tipo' => 'button',
    'href' => null,
])

{{-- ═══ Botão do RODAPÉ do modal ═══
     A altura é 2.75rem nos dois: o par anterior media 34px e ficava colado no canto direito — no
     celular o polegar acertava o fundo do modal antes do botão. A principal cresce (`flex-1`) e a
     saída encolhe, porque num modal a decisão que interessa é uma só.

     ⚠️ Altura em `style`, não em `h-11`/`min-h-*`: são utilitárias que o Tailwind v4 só emite se já
     existiam no source no build, e classe ausente falha em SILÊNCIO — o botão volta aos 34px. --}}
@php
    $base = 'inline-flex items-center justify-center rounded text-sm px-4 transition-opacity hover:opacity-90 disabled:opacity-40 disabled:cursor-not-allowed';

    [$classe, $estilo] = match ($variante) {
        'saida' => ['shrink-0 border border-gray-300 bg-white text-gray-600 hover:bg-gray-50 font-medium '.$base, ''],
        'perigo' => ['flex-1 text-white font-semibold '.$base, 'background-color: #b91c1c'],
        'perigo-saida' => ['shrink-0 bg-white font-medium '.$base, 'border: 1px solid #b91c1c; color: #b91c1c'],
        default => ['flex-1 text-white font-semibold '.$base, 'background-color: #1e4679'],
    };

    $estilo = trim($estilo.'; min-height: 2.75rem; '.(string) $attributes->get('style'), '; ');
    $atributos = $attributes->except('style');
@endphp

@if($href)
    <a href="{{ $href }}" data-link {{ $atributos->merge(['class' => $classe]) }} style="{{ $estilo }}">{{ $slot }}</a>
@else
    <button type="{{ $tipo }}" {{ $atributos->merge(['class' => $classe]) }} style="{{ $estilo }}">{{ $slot }}</button>
@endif
