{{-- Busca nacional: o que foi pedido e não tem registro nenhum. Sem esta lista o buraco não existia na
     tela, porque a linha da trilha nasce do resultado gravado (`TrilhaBuscaNacional`). --}}
@if($lote->nacional && ! $lote->nacional->recortado && $lote->nacional->faltando !== [])
    @php($_tomFalta = $lote->nacional->aberto ? 'amber' : 'red')
    <details class="trilha-grupo" data-trilha-grupo="nao_consultada" open>
        <summary class="trilha-grupo__cab">
            <span class="whitespace-nowrap px-2 py-0.5 rounded text-sm font-semibold" style="color:var(--ui-tint-{{ $_tomFalta }}-text);background-color:var(--ui-tint-{{ $_tomFalta }}-bg)">{{ $lote->nacional->aberto ? 'Na Fila' : 'Não Consultadas' }}</span>
            <span class="trilha-grupo__conta">
                {{ count($lote->nacional->faltando) }} {{ count($lote->nacional->faltando) === 1 ? 'fonte' : 'fontes' }}
                @if($lote->nacional->interrompida)<span class="adm-sep">,</span> busca interrompida: um bloco esgotou as tentativas na fila e o resto foi cancelado @elseif(! $lote->nacional->aberto)<span class="adm-sep">,</span> pedidas e sem nenhum registro de execução @endif

            </span>
        </summary>
        <ul class="trilha-nao-consultadas">
            @foreach($lote->nacional->faltando as $_nome)
                <li>{{ $_nome }}</li>
            @endforeach
        </ul>
    </details>
@endif
