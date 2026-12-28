<div class="min-h-screen ">
    <div class="admin-page w-full px-4 sm:px-6 lg:px-8 py-4 sm:py-8">
        <div class="mb-4 sm:mb-6" data-admin-intro>

        </div>


        @foreach(['sucesso' => '#047857', 'aviso' => '#b45309', 'erro' => '#b91c1c'] as $chave => $cor)
            @if(session($chave))
                <div class="adm-superficie rounded border adm-borda border-l-4 mb-4 p-3 text-sm adm-tinta"
                     style="border-left-color:{{ $cor }}">{{ session($chave) }}</div>
            @endif
        @endforeach

        {{-- Um cartão por provedor: quanto está parado, quanto custa liberar, e o botão. --}}
        <div class="grid gap-3 sm:grid-cols-2 mb-6">
            @foreach($provedores as $p)
                <div class="adm-superficie border adm-borda rounded p-4">
                    <div class="flex items-baseline justify-between gap-2">
                        <h2 class="text-sm font-bold adm-tinta">{{ $p['nome'] }}</h2>
                        <span class="text-sm adm-secundario">
                            saldo no portal:
                            @if($p['saldo'] === null)
                                {{-- Conta corporativa não expõe saldo, ou nunca foi consultado. Dizer
                                     "não informado" evita que o admin leia ausência de dado como caixa
                                     zerado — e mande processar a fila achando que o depósito não caiu. --}}
                                <strong class="adm-tinta">não informado</strong>
                            @else
                                <strong class="adm-tinta">R$ {{ number_format($p['saldo'], 2, ',', '.') }}</strong>
                            @endif
                            {{-- A IDADE da leitura é parte do número: saldo de 3 horas atrás não
                                 responde "o depósito caiu?", que é a única pergunta que se faz aqui. --}}
                            @if($p['saldo_em'])
                                <span class="adm-sep">,</span> <span class="adm-secundario">lido {{ $p['saldo_em']->diffForHumans() }}</span>
                            @endif
                        </span>
                    </div>

                    <p class="text-sm adm-secundario mt-2">
                        <strong>{{ $p['na_fila'] }}</strong> pedido(s) aguardando,
                        estimativa para liberar todos:
                        <strong>R$ {{ number_format($p['custo_estimado'], 2, ',', '.') }}</strong>
                    </p>

                    @if($p['saldo'] !== null && $p['na_fila'] > 0 && $p['saldo'] < $p['custo_estimado'])
                        <p class="text-sm mt-2 text-amber-700">
                            O saldo não cobre a fila inteira. Processar assim emite os primeiros e para no meio,
                            cada tentativa sem saldo custa uma chamada paga.
                        </p>
                    @endif

                    <div class="mt-3 flex flex-wrap items-center gap-2">
                        {{-- Atalho para não precisar abrir o portal do provedor só para saber se o
                             depósito caiu. Custa ~R$ 0,20 por clique (chamada `info-conta`), então é
                             ato explícito e não recarrega junto com a tela. --}}
                        <form method="POST" action="{{ route('app.admin.fila-credito.saldo', $p['chave']) }}">
                            @csrf
                            <button data-admin-button="secondary" type="submit"
                                    class="text-sm">
                                Consultar Saldo Agora
                            </button>
                        </form>

                    <form method="POST" action="{{ route('app.admin.fila-credito.processar', $p['chave']) }}">
                        @csrf
                        <button data-admin-button="primary" type="submit"
                                @disabled($p['na_fila'] === 0)
                                data-confirmar="Processar a fila? Isto protocola os pedidos e paga emolumento de verdade. Confira antes se o depósito caiu no portal."
                                class="px-3 py-1.5 text-sm font-semibold rounded {{ $p['na_fila'] === 0 ? 'bg-gray-200 adm-secundario cursor-not-allowed' : 'bg-gray-900 text-white hover:bg-gray-700' }}">
                            Processar Fila
                        </button>
                    </form>
                    </div>
                </div>
            @endforeach
        </div>

        <div class="flex flex-wrap items-baseline gap-x-3 gap-y-1 mb-2">
            <h2 class="text-sm font-bold adm-tinta">Aguardando Crédito ({{ $pendentes->count() }})</h2>
            <span class="text-sm adm-secundario">na ordem em que serão processados</span>
        </div>

        <div class="adm-superficie border adm-borda rounded overflow-x-auto mb-6">
            <table class="min-w-full text-sm">
                <thead class="adm-superficie adm-secundario">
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
                            <td class="px-3 py-2 adm-secundario">{{ $pedido->id }}</td>
                            <td class="px-3 py-2 adm-tinta">{{ $pedido->descricao ?: $pedido->operacao }}</td>
                            <td class="px-3 py-2 adm-tinta">{{ $pedido->user?->email ?? '-' }}</td>
                            <td class="px-3 py-2 adm-tinta">{{ $pedido->provedor }}</td>
                            <td class="px-3 py-2 text-right adm-tinta">R$ {{ number_format((float) $pedido->custo_estimado, 2, ',', '.') }}</td>
                            <td class="px-3 py-2 adm-secundario">{{ $pedido->created_at?->format('d/m/Y H:i') }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="6" class="px-3 py-4 text-center adm-secundario">Nada represado.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        <h2 class="text-sm font-bold adm-tinta mb-2">Processados Recentemente</h2>

        <div class="adm-superficie border adm-borda rounded overflow-x-auto">
            <table class="min-w-full text-sm">
                <thead class="adm-superficie adm-secundario">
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
                            <td class="px-3 py-2 adm-secundario">{{ $pedido->id }}</td>
                            <td class="px-3 py-2 adm-tinta">{{ $pedido->descricao ?: $pedido->operacao }}</td>
                            <td class="px-3 py-2">
                                <span class="{{ $pedido->status === 'concluido' ? 'text-emerald-700' : 'text-red-700' }}">
                                    {{ $pedido->status }}
                                </span>
                            </td>
                            <td class="px-3 py-2 adm-tinta">{{ $pedido->numero_pedido ?: '-' }}</td>
                            <td class="px-3 py-2 adm-secundario">{{ \Illuminate\Support\Str::limit($pedido->ultima_mensagem, 80) }}</td>
                            <td class="px-3 py-2 adm-secundario">{{ $pedido->processado_em?->format('d/m/Y H:i') }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="6" class="px-3 py-4 text-center adm-secundario">Nada processado ainda.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
</div>
