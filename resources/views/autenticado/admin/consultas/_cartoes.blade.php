{{-- Números da aba em cartões (redesenho de 21/10/2026). Os valores vêm prontos de
     `App\Support\Trilha\CartoesTrilha`; o tom pinta só o valor, e no apoio só o âmbar (aviso de medição). --}}
@php($_tons = ['verde' => 'var(--ui-tint-green-text)', 'vermelho' => 'var(--ui-tint-red-text)', 'ambar' => 'var(--ui-tint-amber-text)'])
<section class="trilha-cartoes" aria-label="Números da aba" data-trilha-cartoes>
    @foreach($cartoes as $_c)
        <div class="trilha-cartao" data-cartao="{{ $_c['rotulo'] }}" @if(filled($_c['titulo'] ?? null)) title="{{ $_c['titulo'] }}" @endif>
            <div class="trilha-cartao__rotulo">{{ $_c['rotulo'] }}</div>
            @if(filled($_c['href'] ?? null))
                <a href="{{ $_c['href'] }}" data-link data-no-active class="trilha-cartao__valor hover:underline" @if($_c['tom'] ?? null) style="color:{{ $_tons[$_c['tom']] }}" @endif>{{ $_c['valor'] }}</a>
            @else
                <div class="trilha-cartao__valor" @if($_c['tom'] ?? null) style="color:{{ $_tons[$_c['tom']] }}" @endif>{{ $_c['valor'] }}</div>
            @endif
            @if(filled($_c['apoio'] ?? null))
                <div class="trilha-cartao__apoio" @if(($_c['apoio_tom'] ?? null) === 'ambar') style="color:var(--ui-tint-amber-text)" @endif>{{ $_c['apoio'] }}</div>
            @endif
        </div>
    @endforeach
</section>
