@use('App\Support\Dinheiro')
@use('App\Support\Documento')
@use('App\Support\HoraBr')
        @if($emAndamento->isNotEmpty())
            {{-- Em andamento numa faixa (redesenho de 21/10/2026): o saldo sai no pedido e cada linha da
                 lista só nasce quando o alvo termina — sem isto a tela negaria um pedido que existe. --}}
            <section class="trilha-em-andamento" aria-label="Pedidos em andamento" data-trilha-em-andamento>
                <strong class="trilha-em-andamento__titulo">Em andamento agora</strong>
                <ul class="trilha-em-andamento__lista">
                    @foreach($emAndamento as $voo)
                        <li data-em-andamento="{{ $voo->id }}">
                            <a href="{{ route('app.admin.consultas', ['lote' => $voo->id]) }}" data-no-active class="font-mono hover:underline">#{{ $voo->id }}</a>
                            @if($voo->produto)<span class="adm-sep">,</span> <strong>{{ $voo->produto }}</strong>@endif

                            <span class="adm-sep">,</span> {{ $voo->concluidos }} de {{ $voo->total }} alvos, {{ $voo->fontes }} {{ $voo->fontes === 1 ? 'fonte' : 'fontes' }}
                            <span class="adm-sep">,</span> <a href="{{ route('app.admin.consultas', ['gaveta' => 'trilha'] + ['user' => $voo->user_id]) }}" data-no-active class="hover:underline" title="{{ $voo->user_email }}">{{ $voo->user_nome }}</a>
                            <span class="adm-sep">,</span> {{ Dinheiro::brl($voo->cobrado) }} cobrado
                            <span class="adm-sep">,</span> <span @if($voo->minutos >= 30) style="color:var(--ui-tint-amber-text)" @endif title="Pedido em {{ $_fmt($voo->criado_em, 'd/m H:i') }}">há {{ $voo->minutos }} min</span>
                        </li>
                    @endforeach
                </ul>
            </section>
        @endif

        @include('admin.consultas-trilha._lotes')
