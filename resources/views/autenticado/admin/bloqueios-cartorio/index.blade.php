<div class="min-h-screen bg-gray-100">
    <div class="admin-page w-full px-4 sm:px-6 lg:px-8 py-4 sm:py-8">
        <div class="mb-4 sm:mb-6">
            <h1 class="text-lg sm:text-xl font-bold text-gray-900 uppercase tracking-wide">Admin — Bloqueios de cartório</h1>
            <p class="text-xs text-gray-500 mt-0.5">
                Imóveis que <strong>não podem ser vendidos agora</strong>: o cartório recusa um segundo pedido da mesma
                matrícula enquanto o anterior está vigente, e a recusa é <strong>cobrada pela origem sem entregar
                documento</strong>. Como intermediamos com uma conta única, o bloqueio vale para a plataforma inteira —
                o pedido anterior pode ser de outro cliente.
            </p>
        </div>

        @include('autenticado.admin.partials.nav', ['tab' => 'bloqueios-cartorio'])

        @foreach(['sucesso' => '#047857', 'aviso' => '#b45309', 'erro' => '#b91c1c'] as $chave => $cor)
            @if(session($chave))
                <div class="bg-white rounded border border-gray-300 border-l-4 mb-4 p-3 text-sm text-gray-700"
                     style="border-left-color:{{ $cor }}">{{ session($chave) }}</div>
            @endif
        @endforeach

        {{-- A janela é o número mais importante da tela E o menos confiável: nunca foi medida contra
             o portal. Dizer isso aqui é o que impede o operador de tratar "libera em" como promessa
             do cartório. --}}
        <div class="bg-white border border-gray-300 rounded border-l-4 p-3 mb-4" style="border-left-color:var(--ui-tint-amber-text)">
            <p class="text-xs text-gray-700">
                Janela em uso: <strong>{{ $janela }} dias</strong> a partir do pedido
                (<code class="text-[11px]">CONSULTAS_REGISTRADORES_JANELA_BLOQUEIO_DIAS</code>).
                <strong>Este prazo é uma estimativa</strong>, não uma regra publicada pelo ONR: ele acompanha a validade
                do link do documento. Se o cartório liberar antes, estamos recusando venda legítima — use
                <em>Liberar</em>. Se liberar depois, a venda passa e volta recusada, com estorno automático para o
                cliente e a chamada paga por nós.
            </p>
        </div>

        <div class="bg-white border border-gray-300 rounded overflow-hidden mb-6">
            <div class="px-4 py-2.5 border-b border-gray-200 bg-gray-50">
                <h2 class="text-xs font-bold text-gray-700 uppercase tracking-wide">
                    Bloqueando agora ({{ $vigentes->count() }})
                </h2>
            </div>

            @if($vigentes->isEmpty())
                <p class="px-4 py-5 text-sm text-gray-500">Nenhum imóvel bloqueado — todas as matrículas estão liberadas para venda.</p>
            @else
                <div class="overflow-x-auto">
                    <table class="w-full text-sm">
                        <thead class="bg-gray-50 text-[10px] uppercase tracking-wide text-gray-500">
                            <tr>
                                <th class="px-4 py-2 text-left font-semibold">Imóvel</th>
                                <th class="px-4 py-2 text-left font-semibold">Origem</th>
                                <th class="px-4 py-2 text-left font-semibold">Pedido</th>
                                <th class="px-4 py-2 text-left font-semibold">Desde</th>
                                <th class="px-4 py-2 text-left font-semibold">Libera em</th>
                                <th class="px-4 py-2 text-right font-semibold">Ação</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-100">
                            @foreach($vigentes as $b)
                                <tr class="hover:bg-gray-50/70">
                                    <td class="px-4 py-3">
                                        <p class="font-semibold text-gray-900">Matrícula {{ $b['matricula'] }}</p>
                                        <p class="text-xs text-gray-500">{{ $b['cartorio'] }}º RI de {{ $b['municipio'] }}/{{ $b['uf'] }}</p>
                                    </td>
                                    <td class="px-4 py-3">
                                        {{-- Protocolo pagou emolumento e tem documento; recusa não pagou nada. A
                                             distinção decide se há PDF para o suporte localizar. --}}
                                        <span class="whitespace-nowrap px-2 py-0.5 rounded text-[10px] font-bold uppercase tracking-wide text-white"
                                              style="background-color: {{ $b['origem'] === 'protocolo' ? '#0f766e' : '#b45309' }}">
                                            {{ $b['origem_label'] }}
                                        </span>
                                        <p class="text-xs text-gray-500 mt-1">{{ $b['user'] }}</p>
                                    </td>
                                    <td class="px-4 py-3">
                                        <p class="text-xs font-mono text-gray-700">{{ $b['numero_pedido'] ?? '—' }}</p>
                                        @if($b['lote_id'])
                                            <a href="/app/consulta/lote/{{ $b['lote_id'] }}" data-link
                                               class="text-[11px] text-gray-500 hover:text-gray-900 hover:underline">lote #{{ $b['lote_id'] }}</a>
                                        @endif
                                        @if($b['arquivo_path'])
                                            <p class="text-[11px] text-gray-400 mt-0.5" title="{{ $b['arquivo_path'] }}">PDF arquivado</p>
                                        @endif
                                    </td>
                                    <td class="px-4 py-3 text-xs text-gray-600 whitespace-nowrap">{{ $b['observado_em'] }}</td>
                                    <td class="px-4 py-3 text-xs whitespace-nowrap">
                                        <span class="text-gray-900 font-semibold">{{ $b['libera_em'] }}</span>
                                        <span class="text-gray-500">({{ $b['dias_restantes'] }}d)</span>
                                    </td>
                                    <td class="px-4 py-3 text-right">
                                        <form method="POST" action="{{ route('app.admin.bloqueios-cartorio.liberar', $b['id']) }}"
                                              onsubmit="return this.motivo.value.trim().length >= 5 || (alert('Escreva o motivo — ele fica no log e explica uma cobrança futura.'), false)">
                                            @csrf
                                            <div class="flex items-center justify-end gap-1.5">
                                                <input type="text" name="motivo" maxlength="200" placeholder="motivo"
                                                       class="auth-control w-40 border border-gray-300 rounded px-2 text-xs" />
                                                <button type="submit"
                                                        onclick="return confirm('Liberar a matrícula {{ $b['matricula'] }} para nova venda?\n\nSe o cartório ainda considerar o pedido anterior vigente, a próxima tentativa volta recusada — o cliente é estornado, mas a chamada é paga por nós.')"
                                                        class="px-2.5 py-1 text-xs font-semibold rounded bg-gray-900 text-white hover:bg-gray-700">
                                                    Liberar
                                                </button>
                                            </div>
                                        </form>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </div>

        @if($expirados->isNotEmpty())
            <div class="bg-white border border-gray-300 rounded overflow-hidden">
                <div class="px-4 py-2.5 border-b border-gray-200 bg-gray-50">
                    <h2 class="text-xs font-bold text-gray-700 uppercase tracking-wide">Já liberados pelo tempo</h2>
                    {{-- Não bloqueiam mais nada; ficam porque explicam "por que ontem eu não conseguia"
                         sem exigir consulta ao banco. --}}
                    <p class="text-[11px] text-gray-500 mt-0.5">Histórico recente — não impedem venda.</p>
                </div>
                <div class="overflow-x-auto">
                    <table class="w-full text-sm">
                        <tbody class="divide-y divide-gray-100">
                            @foreach($expirados as $b)
                                <tr class="text-gray-500">
                                    <td class="px-4 py-2 text-xs">
                                        Matrícula {{ $b['matricula'] }} · {{ $b['cartorio'] }}º RI de {{ $b['municipio'] }}/{{ $b['uf'] }}
                                    </td>
                                    <td class="px-4 py-2 text-xs">{{ $b['origem_label'] }}</td>
                                    <td class="px-4 py-2 text-xs font-mono">{{ $b['numero_pedido'] ?? '—' }}</td>
                                    <td class="px-4 py-2 text-xs whitespace-nowrap">{{ $b['observado_em'] }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </div>
        @endif
    </div>
</div>
