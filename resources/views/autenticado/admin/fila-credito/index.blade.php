<div class="min-h-screen bg-gray-100">
    <div class="admin-page w-full px-4 sm:px-6 lg:px-8 py-4 sm:py-8">
        <div class="mb-4 sm:mb-6">
            <h1 class="text-lg sm:text-xl font-bold text-gray-900 uppercase tracking-wide">Admin — Fila de crédito</h1>
            <p class="text-xs text-gray-500 mt-0.5">
                Pedidos de clientes que <strong>não foram protocolados porque a nossa conta no provedor ficou sem
                crédito</strong>. Nada aqui falhou: os pedidos estão de pé e o cliente já foi avisado de que a emissão
                está pendente. O processamento é manual porque a etapa que falta — depositar no portal — não é código.
            </p>
        </div>

        @include('autenticado.admin.partials.nav', ['tab' => 'fila-credito'])

        @foreach(['sucesso' => '#047857', 'aviso' => '#b45309', 'erro' => '#b91c1c'] as $chave => $cor)
            @if(session($chave))
                <div class="bg-white rounded border border-gray-300 border-l-4 mb-4 p-3 text-sm text-gray-700"
                     style="border-left-color:{{ $cor }}">{{ session($chave) }}</div>
            @endif
        @endforeach

        {{-- Um cartão por provedor: quanto está parado, quanto custa liberar, e o botão. --}}
        <div class="grid gap-3 sm:grid-cols-2 mb-6">
            @foreach($provedores as $p)
                <div class="bg-white border border-gray-300 rounded p-4">
                    <div class="flex items-baseline justify-between gap-2">
                        <h2 class="text-sm font-bold text-gray-900 uppercase tracking-wide">{{ $p['nome'] }}</h2>
                        <span class="text-[11px] text-gray-500">
                            saldo no portal:
                            @if($p['saldo'] === null)
                                {{-- Conta corporativa não expõe saldo, ou nunca foi consultado. Dizer
                                     "não informado" evita que o admin leia ausência de dado como caixa
                                     zerado — e mande processar a fila achando que o depósito não caiu. --}}
                                <strong class="text-gray-700">não informado</strong>
                            @else
                                <strong class="text-gray-900">R$ {{ number_format($p['saldo'], 2, ',', '.') }}</strong>
                            @endif
                            {{-- A IDADE da leitura é parte do número: saldo de 3 horas atrás não
                                 responde "o depósito caiu?", que é a única pergunta que se faz aqui. --}}
                            @if($p['saldo_em'])
                                <span class="text-gray-400">· lido {{ $p['saldo_em']->diffForHumans() }}</span>
                            @endif
                        </span>
                    </div>

                    <p class="text-xs text-gray-600 mt-2">
                        <strong>{{ $p['na_fila'] }}</strong> pedido(s) aguardando ·
                        estimativa para liberar todos:
                        <strong>R$ {{ number_format($p['custo_estimado'], 2, ',', '.') }}</strong>
                    </p>

                    @if($p['saldo'] !== null && $p['na_fila'] > 0 && $p['saldo'] < $p['custo_estimado'])
                        <p class="text-[11px] mt-2 text-amber-700">
                            O saldo não cobre a fila inteira. Processar assim emite os primeiros e para no meio —
                            cada tentativa sem saldo custa uma chamada paga.
                        </p>
                    @endif

                    <div class="mt-3 flex flex-wrap items-center gap-2">
                        {{-- Atalho para não precisar abrir o portal do provedor só para saber se o
                             depósito caiu. Custa ~R$ 0,20 por clique (chamada `info-conta`), então é
                             ato explícito e não recarrega junto com a tela. --}}
                        <form method="POST" action="{{ route('app.admin.fila-credito.saldo', $p['chave']) }}">
                            @csrf
                            <button type="submit"
                                    class="px-3 py-1.5 text-xs font-semibold rounded border border-gray-300 text-gray-700 hover:bg-gray-50">
                                Consultar saldo agora
                            </button>
                        </form>

                    <form method="POST" action="{{ route('app.admin.fila-credito.processar', $p['chave']) }}">
                        @csrf
                        <button type="submit"
                                @disabled($p['na_fila'] === 0)
                                onclick="return confirm('Isto protocola os pedidos e paga emolumento de verdade. Confirmou que o depósito caiu no portal?')"
                                class="px-3 py-1.5 text-xs font-semibold rounded {{ $p['na_fila'] === 0 ? 'bg-gray-200 text-gray-400 cursor-not-allowed' : 'bg-gray-900 text-white hover:bg-gray-700' }}">
                            Processar fila
                        </button>
                    </form>
                    </div>
                </div>
            @endforeach
        </div>

        <div class="flex flex-wrap items-baseline gap-x-3 gap-y-1 mb-2">
            <h2 class="text-sm font-bold text-gray-900 uppercase tracking-wide">Aguardando crédito ({{ $pendentes->count() }})</h2>
            <span class="text-[11px] text-gray-500">na ordem em que serão processados</span>
        </div>

        <div class="bg-white border border-gray-300 rounded overflow-x-auto mb-6">
            <table class="min-w-full text-xs">
                <thead class="bg-gray-50 text-gray-600">
                    <tr>
                        <th class="text-left px-3 py-2 font-semibold">#</th>
                        <th class="text-left px-3 py-2 font-semibold">Documento</th>
                        <th class="text-left px-3 py-2 font-semibold">Cliente</th>
                        <th class="text-left px-3 py-2 font-semibold">Provedor</th>
                        <th class="text-right px-3 py-2 font-semibold">Custo est.</th>
                        <th class="text-left px-3 py-2 font-semibold">Desde</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-200">
                    @forelse($pendentes as $pedido)
                        <tr>
                            <td class="px-3 py-2 text-gray-500">{{ $pedido->id }}</td>
                            <td class="px-3 py-2 text-gray-900">{{ $pedido->descricao ?: $pedido->operacao }}</td>
                            <td class="px-3 py-2 text-gray-700">{{ $pedido->user?->email ?? '—' }}</td>
                            <td class="px-3 py-2 text-gray-700">{{ $pedido->provedor }}</td>
                            <td class="px-3 py-2 text-right text-gray-700">R$ {{ number_format((float) $pedido->custo_estimado, 2, ',', '.') }}</td>
                            <td class="px-3 py-2 text-gray-500">{{ $pedido->created_at?->format('d/m/Y H:i') }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="6" class="px-3 py-4 text-center text-gray-500">Nada represado.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        <h2 class="text-sm font-bold text-gray-900 uppercase tracking-wide mb-2">Processados recentemente</h2>

        <div class="bg-white border border-gray-300 rounded overflow-x-auto">
            <table class="min-w-full text-xs">
                <thead class="bg-gray-50 text-gray-600">
                    <tr>
                        <th class="text-left px-3 py-2 font-semibold">#</th>
                        <th class="text-left px-3 py-2 font-semibold">Documento</th>
                        <th class="text-left px-3 py-2 font-semibold">Status</th>
                        <th class="text-left px-3 py-2 font-semibold">Protocolo</th>
                        <th class="text-left px-3 py-2 font-semibold">Mensagem</th>
                        <th class="text-left px-3 py-2 font-semibold">Quando</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-200">
                    @forelse($recentes as $pedido)
                        <tr>
                            <td class="px-3 py-2 text-gray-500">{{ $pedido->id }}</td>
                            <td class="px-3 py-2 text-gray-900">{{ $pedido->descricao ?: $pedido->operacao }}</td>
                            <td class="px-3 py-2">
                                <span class="{{ $pedido->status === 'concluido' ? 'text-emerald-700' : 'text-red-700' }}">
                                    {{ $pedido->status }}
                                </span>
                            </td>
                            <td class="px-3 py-2 text-gray-700">{{ $pedido->numero_pedido ?: '—' }}</td>
                            <td class="px-3 py-2 text-gray-500">{{ \Illuminate\Support\Str::limit($pedido->ultima_mensagem, 80) }}</td>
                            <td class="px-3 py-2 text-gray-500">{{ $pedido->processado_em?->format('d/m/Y H:i') }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="6" class="px-3 py-4 text-center text-gray-500">Nada processado ainda.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
</div>
