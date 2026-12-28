{{--
    Gaveta clara: as conversas com a Clara na janela, com a busca e os filtros de
    /app/admin/assistente/conversas. A lista mostra só título e números: abrir a conversa
    (?conversa=) é o que grava a leitura na trilha.
--}}
@php
    $reaisClara = fn ($valor, int $casas = 4) => $valor === null ? '-' : 'R$ '.number_format((float) $valor, $casas, ',', '.');
    $numClara = fn ($valor) => number_format((int) $valor, 0, ',', '.');
    $filtroClara = fn (array $troca) => route('app.admin.sistema', array_filter(array_merge([
        'gaveta' => 'clara', 'dias' => $clara['dias'], 'busca' => $clara['busca'], 'equipe' => $clara['equipe'] ? 1 : null,
    ], $troca), 'filled'));
@endphp
@component('admin.partials.gaveta', ['id' => 'clara', 'parametros' => ['dias', 'busca', 'equipe', 'page'], 'titulo' => 'Uso da Clara', 'icone' => 'balao', 'larga' => true])
    <p class="adm-nota">Por padrão só contam clientes. Abrir uma conversa grava a leitura na Auditoria.</p>
    <nav class="adm-filtros odPilulas" aria-label="Período e equipe">
        @foreach ($clara['janelas'] as $janela)
            <a class="odPilula" href="{{ $filtroClara(['dias' => $janela]) }}" @if ($janela === $clara['dias']) aria-current="true" @endif>{{ $janela }} dias</a>
        @endforeach
        <a class="odPilula" href="{{ $filtroClara(['equipe' => $clara['equipe'] ? null : 1]) }}" @if ($clara['equipe']) aria-current="true" @endif>{{ $clara['equipe'] ? 'Equipe incluída' : 'Incluir equipe' }}</a>
    </nav>
    <form class="adm-form" method="get" action="{{ route('app.admin.sistema') }}">
        <input type="hidden" name="gaveta" value="clara">
        <input type="hidden" name="dias" value="{{ $clara['dias'] }}">
        @if ($clara['equipe'])
            <input type="hidden" name="equipe" value="1">
        @endif
        <div class="adm-campos">
            <label>Buscar conversa
                <input type="search" name="busca" value="{{ $clara['busca'] }}" placeholder="Pessoa, e-mail ou título">
            </label>
            <button class="odBotao principal" type="submit">Buscar</button>
        </div>
    </form>
    <section class="bloco adm-resumo">
        <div class="nums">
            <div><span class="rt">Conversas</span><span class="big">{{ $numClara($clara['totais']['conversas']) }}</span></div>
            <div><span class="rt">Pessoas</span><span class="big">{{ $numClara($clara['totais']['pessoas']) }}</span></div>
            <div><span class="rt">Turnos</span><span class="big">{{ $numClara($clara['totais']['turnos']) }}</span></div>
            <div><span class="rt">Incompletos</span><span class="big">{{ $numClara($clara['totais']['incompletas']) }}</span><span class="rt">{{ $clara['totais']['pct_incompletas'] }}% dos turnos</span></div>
            <div><span class="rt">Tokens</span><span class="big">{{ $numClara($clara['totais']['tokens']) }}</span></div>
            <div><span class="rt">Custo estimado</span><span class="big">{{ $reaisClara($clara['totais']['custo'], 2) }}</span></div>
        </div>
    </section>
    <section class="bloco">
        @forelse ($clara['conversas'] as $itemConversa)
            <a class="ln ln-botao" href="{{ route('app.admin.sistema', ['conversa' => $itemConversa->id]) }}">
                <span class="tx">
                    <span class="dd">{{ $itemConversa->titulo ?: 'Conversa sem título' }}{{ $itemConversa->arquivada_em ? ', arquivada' : '' }}</span>
                    <span class="rt">{{ implode(', ', array_filter([
                        $itemConversa->ator_nome,
                        $itemConversa->ator_email,
                        (int) $itemConversa->ator_id !== (int) $itemConversa->user_id ? 'conta de '.$itemConversa->dono_nome : null,
                    ])) }}</span>
                    <span class="rt">{{ implode(', ', array_filter([
                        \App\Support\HoraBr::de($itemConversa->ultima),
                        (int) $itemConversa->turnos.' '.((int) $itemConversa->turnos === 1 ? 'turno' : 'turnos'),
                        (int) $itemConversa->incompletas > 0 ? (int) $itemConversa->incompletas.' '.((int) $itemConversa->incompletas === 1 ? 'incompleto' : 'incompletos') : null,
                        $itemConversa->custo === null ? 'custo não medido' : $numClara($itemConversa->tokens).' tokens',
                        $itemConversa->custo === null ? null : $reaisClara($itemConversa->custo),
                    ])) }}</span>
                </span>
                @include('admin.partials.icone', ['nome' => 'seta', 'tamanho' => 18])
            </a>
        @empty
            <p class="vazio">Nenhuma conversa no período{{ $clara['busca'] !== '' ? ' para essa busca' : '' }}.</p>
        @endforelse
        @include('admin.partials.paginacao', ['lista' => $clara['conversas']])
    </section>
    @slot('rodape')
        <a class="odBotao" href="{{ route('app.admin.sistema', array_filter(['gaveta' => 'clara-pedidos', 'dias' => $clara['dias'], 'equipe' => $clara['equipe'] ? 1 : null])) }}">Pedidos e lacunas</a>
    @endslot
@endcomponent
