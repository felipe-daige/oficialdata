@use('App\Support\Dinheiro')
{{-- Os disparos de uma assinatura de certidão (redesenho de 21/10/2026): quando, quem, resultado,
     tempo, custo e cobrado; "ver fontes" abre o lote na própria aba (o link direto já cai aqui). --}}
<table class="w-full text-sm trilha-pedidos-fontes trilha-disparos">
    <thead class="text-sm text-gray-500">
        <tr>
            <th class="px-2 py-1.5 text-left">Quando</th>
            <th class="px-2 py-1.5 text-left">Quem</th>
            <th class="px-2 py-1.5 text-left">Resultado</th>
            <th class="px-2 py-1.5 text-left">Tempo</th>
            <th class="px-2 py-1.5 text-right">Custo</th>
            <th class="px-2 py-1.5 text-right">Cobrado</th>
            <th class="px-2 py-1.5"><span class="sr-only">Fontes</span></th>
        </tr>
    </thead>
    <tbody>
    @forelse($disparos as $lote)
        @php($_outros = $lote->executores->reject(fn ($e) => (int) $e->id === (int) $lote->user_id))
        @php($_tempoDisparo = \App\Support\Trilha\TempoResumido::doPedido($lote->duracao_ms, []))
        <tr data-disparo="{{ $lote->id }}">
            <td class="px-2 py-1.5 whitespace-nowrap tabular-nums text-gray-700 trilha-fcel--fonte" data-label="Quando">
                {{ $_fmt($lote->criado_em ?? $lote->ultima) }}
                <div class="text-sm text-gray-500 font-mono">#{{ $lote->id }}</div>
            </td>
            {{-- Renovação pedida à mão tem autor; a do agendador, não. --}}
            <td class="px-2 py-1.5 trilha-fcel--alvo" data-label="Quem">
                @if($_outros->isNotEmpty())
                    <div class="text-gray-900">{{ $_outros->pluck('name')->implode(', ') }}</div>
                    <div class="text-sm text-gray-500">membro · conta de {{ $lote->user_nome }}</div>
                @else
                    <div class="text-gray-900">automático</div>
                    <div class="text-sm text-gray-500">via {{ $lote->tela }}</div>
                @endif
            </td>
            <td class="px-2 py-1.5 trilha-fcel--resultado" data-label="Resultado">
                <div class="flex flex-wrap gap-1">
                    @foreach($lote->desfechos as $_status => $_quantas)
                        @php([$_cor, $_fundo] = $_tom($_status))
                        <span class="whitespace-nowrap px-1.5 py-0.5 rounded text-sm font-semibold" style="color:{{ $_cor }};background-color:{{ $_fundo }}">{{ $_quantas }} {{ $_rotulo[$_status] ?? $_status }}</span>
                    @endforeach
                </div>
            </td>
            <td class="px-2 py-1.5 whitespace-nowrap tabular-nums text-gray-900 trilha-fcel--tempo" data-label="Tempo">{{ $_tempoDisparo->texto }}</td>
            <td class="px-2 py-1.5 text-right whitespace-nowrap tabular-nums trilha-fcel--custo" data-label="Custo">{{ $lote->custo_medido ? Dinheiro::brl($lote->custo) : 'não medido' }}</td>
            <td class="px-2 py-1.5 text-right whitespace-nowrap tabular-nums trilha-fcel--cobrado" data-label="Cobrado">{{ Dinheiro::brl($lote->cobrado) }}</td>
            <td class="px-2 py-1.5 text-right whitespace-nowrap trilha-fcel--codigo">
                <a href="{{ route('app.admin.consultas.trilha', ['aba' => 'certidoes', 'lote' => $lote->id]) }}" data-link data-no-active class="text-sm hover:underline" style="color:var(--ui-tint-action-text)">ver fontes</a>
            </td>
        </tr>
    @empty
        <tr><td colspan="7" class="px-2 py-3 text-sm text-gray-500">Nenhum disparo com estes filtros.</td></tr>
    @endforelse
    </tbody>
</table>
