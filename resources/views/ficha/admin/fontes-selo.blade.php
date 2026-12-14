@php
    $status = isset(\App\Services\Ficha\AdminFontesFicha::ROTULOS[$status]) ? $status : 'sem_dado';
    [$fundo, $texto] = \App\Services\Ficha\AdminFontesFicha::CORES[$status];
@endphp
<span class="a-fontes-selo" style="background-color: {{ $fundo }}; color: {{ $texto }}"><span class="a-fontes-selo-ponto" style="background-color: {{ $texto }}" aria-hidden="true"></span>{{ \App\Services\Ficha\AdminFontesFicha::ROTULOS[$status] }}</span>
