{{--
    Gaveta clara-pedidos: o corpus de /app/admin/assistente/pedidos, agrupado por intenção, com as
    lacunas mais frequentes. O texto já vem mascarado (CPF e CNPJ).
--}}
@php
    $filtroPedidos = fn (array $troca) => route('app.admin.sistema', array_filter(array_merge([
        'gaveta' => 'clara-pedidos', 'dias' => $claraPedidos['dias'], 'equipe' => $claraPedidos['equipe'] ? 1 : null,
    ], $troca), 'filled'));
@endphp
@component('admin.partials.gaveta', ['id' => 'clara-pedidos', 'parametros' => ['dias', 'equipe'], 'titulo' => 'Pedidos à Clara', 'icone' => 'balao', 'larga' => true])
    <p class="adm-nota">{{ $claraPedidos['total'] }} {{ $claraPedidos['total'] === 1 ? 'pedido' : 'pedidos' }} de {{ $claraPedidos['pessoas'] }} {{ $claraPedidos['pessoas'] === 1 ? 'pessoa' : 'pessoas' }} nos últimos {{ $claraPedidos['dias'] }} dias. Lacuna é onde a Clara não tinha como atender.</p>
    <nav class="adm-filtros odPilulas" aria-label="Período e equipe">
        @foreach ($claraPedidos['janelas'] as $janela)
            <a class="odPilula" href="{{ $filtroPedidos(['dias' => $janela]) }}" @if ($janela === $claraPedidos['dias']) aria-current="true" @endif>{{ $janela }} dias</a>
        @endforeach
        <a class="odPilula" href="{{ $filtroPedidos(['equipe' => $claraPedidos['equipe'] ? null : 1]) }}" @if ($claraPedidos['equipe']) aria-current="true" @endif>{{ $claraPedidos['equipe'] ? 'Equipe incluída' : 'Incluir equipe' }}</a>
    </nav>
    <section class="bloco">
        <div class="bt"><h3>Lacunas mais frequentes</h3></div>
        @forelse ($claraPedidos['lacunas'] as $lacuna)
            <div class="ln">
                <div class="tx"><span class="sistema-texto">{{ $lacuna['lacuna'] }}</span></div>
                <strong>{{ $lacuna['total'] }}</strong>
            </div>
        @empty
            <p class="vazio">Nenhuma lacuna registrada no período.</p>
        @endforelse
    </section>
    @forelse ($claraPedidos['grupos'] as $grupo)
        <section class="bloco">
            <div class="bt">
                <h3>{{ $grupo['intencao'] }}</h3>
                <span class="rt">{{ $grupo['total'] }} {{ $grupo['total'] === 1 ? 'pedido' : 'pedidos' }}, {{ $grupo['conversao'] }}% resolvidos, {{ $grupo['desistencias'] }} sem resposta</span>
            </div>
            @foreach ($grupo['pedidos'] as $pedido)
                <div class="ln">
                    <div class="tx">
                        <p class="sistema-texto">{{ $pedido->texto_mascarado }}</p>
                        <span class="rt">{{ implode(', ', array_filter([
                            $pedido->ator?->name ?? 'Usuário removido',
                            $pedido->ator?->email,
                            $pedido->ator?->is_admin ? 'equipe' : null,
                            \App\Support\HoraBr::de($pedido->created_at),
                            $pedido->converteu ? 'resolvido' : ($pedido->desistiu ? 'sem resposta' : 'não resolvido'),
                        ])) }}</span>
                        @if ((array) $pedido->lacunas !== [])
                            <span class="rt">Lacunas: {{ implode(', ', (array) $pedido->lacunas) }}</span>
                        @endif
                    </div>
                    @if ($pedido->conversa_id)
                        <a class="odBotao" href="{{ route('app.admin.sistema', ['conversa' => $pedido->conversa_id]) }}">Ver conversa</a>
                    @endif
                </div>
            @endforeach
            @if ($grupo['total'] > $grupo['pedidos']->count())
                <p class="ln rt">Mostrando os {{ $grupo['pedidos']->count() }} mais recentes de {{ $grupo['total'] }}.</p>
            @endif
        </section>
    @empty
        <p class="vazio">Nenhum pedido registrado no período.</p>
    @endforelse
    @slot('rodape')
        <a class="odBotao" href="{{ route('app.admin.sistema', ['gaveta' => 'clara']) }}">Conversas</a>
    @endslot
@endcomponent
