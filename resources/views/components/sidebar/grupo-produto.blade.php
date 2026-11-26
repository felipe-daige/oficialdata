{{--
    Grupo flyout de um assunto do produto (Consultas, Processos, Notas fiscais...), igual aos grupos
    do console. Substitui a faixa de abas que ficava sob a topbar (Felipe, 2026-11-26): cada tela do
    assunto passou a ser alcançada pela sidebar.

    Os filhos vêm de `AbasConta::para($familia)`, a mesma fonte que já filtrava as abas pelos módulos
    da conta, então o gate continua num lugar só. Regra do console: grupo só com mais de um filho;
    com um, vira link direto; sem nenhum, não aparece.
--}}
@props(['familia', 'titulo'])

@php
    $abas = \App\Support\AbasConta::para($familia);
    $caminhos = \App\Support\AbasConta::caminhosAtivos($familia);
    $atual = '/'.trim(request()->path(), '/');
    // Mesma regra do `matchesSidebarPath` do layout.js: igual ou prefixo por segmento. O JS refaz
    // a marcação a cada navegação SPA; aqui é só para o gatilho não nascer apagado.
    $ativo = collect($abas)->contains(function ($aba) use ($caminhos, $atual) {
        $prefixos = array_filter([
            parse_url($aba['href'], PHP_URL_PATH),
            ...explode(',', $caminhos[$aba['id']] ?? ''),
        ]);

        return collect($prefixos)->contains(fn ($p) => $atual === $p || str_starts_with($atual, $p.'/'));
    });
@endphp

@if(count($abas) > 1)
    <x-sidebar.group :title="$titulo" :open="$ativo" data-grupo-produto="{{ $familia }}">
        @isset($icon)
            <x-slot:icon>{{ $icon }}</x-slot:icon>
        @endisset
        @foreach($abas as $aba)
            <x-sidebar.group-item :href="$aba['href']" :data-active-paths="$caminhos[$aba['id']] ?? null">{{ $aba['label'] }}</x-sidebar.group-item>
        @endforeach
    </x-sidebar.group>
@elseif(count($abas) === 1)
    <x-sidebar.item :href="$abas[0]['href']" :data-active-paths="$caminhos[$abas[0]['id']] ?? null">
        @isset($icon)
            <x-slot:icon>{{ $icon }}</x-slot:icon>
        @endisset
        {{ $titulo }}
    </x-sidebar.item>
@endif
