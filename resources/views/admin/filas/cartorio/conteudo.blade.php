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

        {{-- A janela é o número mais importante da tela E o menos confiável: nunca foi medida contra
             o portal. Dizer isso aqui é o que impede o operador de tratar "libera em" como promessa
             do cartório. --}}
        <div class="adm-superficie border adm-borda rounded border-l-4 p-3 mb-4" style="border-left-color:var(--ui-tint-amber-text)">
            <p class="text-sm adm-tinta">
                Janela em uso: <strong>{{ $janela }} dias</strong> a partir do pedido
                (<code class="text-sm">CONSULTAS_REGISTRADORES_JANELA_BLOQUEIO_DIAS</code>).
                <strong>Este prazo é uma estimativa</strong>, não uma regra publicada pelo ONR: ele acompanha a validade
                do link do documento. Se o cartório liberar antes, estamos recusando venda legítima, use
                <em>Liberar</em>. Se liberar depois, a venda passa e volta recusada, com estorno automático para o
                cliente e a chamada paga por nós.
            </p>
        </div>

        <div class="adm-superficie border adm-borda rounded overflow-hidden mb-6">
            <div class="px-4 py-2.5 border-b adm-borda adm-superficie">
                <h2 class="text-sm font-bold adm-tinta">
                    Bloqueando agora ({{ $vigentes->count() }})
                </h2>
            </div>

            @if($vigentes->isEmpty())
                <p class="px-4 py-5 text-sm adm-secundario">Nenhum imóvel bloqueado, todas as matrículas estão liberadas para venda.</p>
            @else
                <div class="overflow-x-auto">
                    <table class="w-full text-sm">
                        <thead class="adm-superficie text-sm adm-secundario">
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
                                <tr class="hover:adm-superficie/70">
                                    <td class="px-4 py-3">
                                        <p class="font-semibold adm-tinta">Matrícula {{ $b['matricula'] }}</p>
                                        <p class="text-sm adm-secundario">{{ $b['cartorio'] }}º RI de {{ $b['municipio'] }}/{{ $b['uf'] }}</p>
                                    </td>
                                    <td class="px-4 py-3">
                                        {{-- Protocolo pagou emolumento e tem documento; recusa não pagou nada. A
                                             distinção decide se há PDF para o suporte localizar. --}}
                                        <span class="whitespace-nowrap px-2 py-0.5 rounded text-sm font-semibold text-white"
                                              style="background-color: {{ $b['origem'] === 'protocolo' ? '#0f766e' : '#b45309' }}">
                                            {{ $b['origem_label'] }}
                                        </span>
                                        <p class="text-sm adm-secundario mt-1">{{ $b['user'] }}</p>
                                    </td>
                                    <td class="px-4 py-3">
                                        <p class="text-sm font-mono adm-tinta">{{ $b['numero_pedido'] ?? '-' }}</p>
                                        @if($b['lote_id'])
                                            <a href="/app/consulta/lote/{{ $b['lote_id'] }}"
                                               class="text-sm adm-secundario hover:adm-tinta hover:underline">lote #{{ $b['lote_id'] }}</a>
                                        @endif
                                        @if($b['arquivo_path'])
                                            <p class="text-sm adm-secundario mt-0.5" title="{{ $b['arquivo_path'] }}">PDF arquivado</p>
                                        @endif
                                    </td>
                                    <td class="px-4 py-3 text-sm adm-secundario whitespace-nowrap">{{ $b['observado_em'] }}</td>
                                    <td class="px-4 py-3 text-sm whitespace-nowrap">
                                        <span class="adm-tinta font-semibold">{{ $b['libera_em'] }}</span>
                                        <span class="adm-secundario">({{ $b['dias_restantes'] }}d)</span>
                                    </td>
                                    <td class="px-4 py-3 text-right">
                                        <form method="POST" action="{{ route('app.admin.bloqueios-cartorio.liberar', $b['id']) }}"
                                              onsubmit="return this.motivo.value.trim().length >= 5 || (alert('Escreva o motivo, ele fica no log e explica uma cobrança futura.'), false)">
                                            @csrf
                                            <div class="flex items-center justify-end gap-1.5">
                                                <input type="text" name="motivo" maxlength="200" placeholder="motivo"
                                                       class="auth-control w-40 border adm-borda rounded px-2 text-sm" />
                                                <button data-admin-button="primary" type="submit"
                                                        onclick="return confirm('Liberar a matrícula {{ $b['matricula'] }} para nova venda?\n\nSe o cartório ainda considerar o pedido anterior vigente, a próxima tentativa volta recusada: o cliente é estornado, mas a chamada é paga por nós.')"
                                                        class="text-sm">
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
            <div class="adm-superficie border adm-borda rounded overflow-hidden">
                <div class="px-4 py-2.5 border-b adm-borda adm-superficie">
                    <h2 class="text-sm font-bold adm-tinta">Já liberados pelo tempo</h2>
                    {{-- Não bloqueiam mais nada; ficam porque explicam "por que ontem eu não conseguia"
                         sem exigir consulta ao banco. --}}
                    <p class="text-sm adm-secundario mt-0.5">Histórico recente, não impedem venda.</p>
                </div>
                <div class="overflow-x-auto">
                    <table class="w-full text-sm">
                        <tbody class="divide-y divide-gray-100">
                            @foreach($expirados as $b)
                                <tr class="adm-secundario">
                                    <td class="px-4 py-2 text-sm">
                                        Matrícula {{ $b['matricula'] }} · {{ $b['cartorio'] }}º RI de {{ $b['municipio'] }}/{{ $b['uf'] }}
                                    </td>
                                    <td class="px-4 py-2 text-sm">{{ $b['origem_label'] }}</td>
                                    <td class="px-4 py-2 text-sm font-mono">{{ $b['numero_pedido'] ?? '-' }}</td>
                                    <td class="px-4 py-2 text-sm whitespace-nowrap">{{ $b['observado_em'] }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </div>
        @endif
    </div>
</div>
