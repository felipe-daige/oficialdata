@use('App\Support\Dinheiro')
{{-- Onde o dinheiro do pedido foi: as fontes mais caras e o resto somado (`GruposDeFontes::ondeCustou`). --}}
@if($_onde)
    <div class="trilha-onde-custou">
        <span class="trilha-onde-custou__rotulo">Onde custou</span>
        @foreach($_onde->itens as $_item)
            @php([$_cor, $_fundo] = $_tom($_item->status))
            <span class="trilha-onde-custou__item">
                <strong class="tabular-nums">{{ Dinheiro::brl($_item->custo) }}</strong> ({{ $_item->pct }}%) {{ $_item->nome }}@if(($_item->chamadas ?? 0) > 1) · {{ $_item->chamadas }} chamadas @endif

                <span class="whitespace-nowrap px-1.5 py-0.5 rounded text-sm font-semibold" style="color:{{ $_cor }};background-color:{{ $_fundo }}">{{ $_rotulo[$_item->status] ?? ($_item->status ?: 'sem registro') }}</span>
            </span>
        @endforeach
        @if($_onde->outras > 0)
            <span class="trilha-onde-custou__item"><strong class="tabular-nums">{{ Dinheiro::brl($_onde->outras_custo) }}</strong> em {{ $_onde->outras }} {{ $_onde->outras === 1 ? 'outra fonte' : 'outras fontes' }}</span>
        @endif
    </div>
@endif
