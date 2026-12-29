@use('App\Support\Dinheiro')
{{-- Onde o dinheiro do pedido foi: as fontes mais caras e o resto somado (`GruposDeFontes::ondeCustou`). --}}
@if($_onde)
    <div class="trilha-onde-custou">
        <span class="trilha-onde-custou__rotulo">Onde custou</span>
        @foreach($_onde->itens as $_item)
            <span class="trilha-onde-custou__item">
                <strong class="tabular-nums">{{ Dinheiro::brl($_item->custo) }}</strong> ({{ $_item->pct }}%) {{ $_item->nome }}@if(($_item->chamadas ?? 0) > 1), {{ $_item->chamadas }} chamadas @endif

                <x-estudio.selo admin :estado="$_estado($_item->status)" :texto="$_rotulo[$_item->status] ?? ($_item->status ?: 'Sem Registro')" />
            </span>
        @endforeach
        @if($_onde->outras > 0)
            <span class="trilha-onde-custou__item"><strong class="tabular-nums">{{ Dinheiro::brl($_onde->outras_custo) }}</strong> em {{ $_onde->outras }} {{ $_onde->outras === 1 ? 'outra fonte' : 'outras fontes' }}</span>
        @endif
    </div>
@endif
