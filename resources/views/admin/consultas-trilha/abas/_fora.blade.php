@use('App\Support\Dinheiro')
@use('App\Support\Documento')
@use('App\Support\HoraBr')
        {{-- Toda chamada a fornecedor, uma linha por chamada, com quem pediu (20/10/2026). Parte do
             ledger `provedor_custos`, não do pedido: aparece também o que não virou lote nem
             verificação — canário, smoke, agente na linha de comando e o gasto no ONR sem dono. --}}
            <section class="adm-superficie rounded border adm-borda overflow-hidden mb-6" aria-labelledby="trilha-execucoes-titulo" data-trilha-execucoes>
                <div class="adm-superficie px-4 py-2 border-b adm-borda">
                    <h2 id="trilha-execucoes-titulo" class="text-lg font-semibold adm-tinta">Fora de pedido: chamadas a fornecedor sem pedido nem monitoramento</h2>
                    <div class="text-sm adm-secundario mt-0.5">
                        Investigação, canário, smoke, testes e linha de comando: o que nenhuma outra aba mostra. Chamada sem lote nem conta aparece como <strong style="color:var(--ui-tint-red-text)">sem cliente</strong>.
                    </div>
                </div>
                <div class="overflow-x-auto">
                <table class="w-full text-sm tabela-cards">
                    <thead class="adm-superficie text-sm adm-secundario">
                        <tr>
                            <th class="px-3 py-2.5 text-left">Quando</th>
                            <th class="px-3 py-2.5 text-left">Quem pediu</th>
                            <th class="px-3 py-2.5 text-left">Canal</th>
                            <th class="px-3 py-2.5 text-left">Fonte</th>
                            <th class="px-3 py-2.5 text-left">Retorno</th>
                            <th class="px-3 py-2.5 text-right">Custo</th>
                            <th class="px-3 py-2.5 text-right">Cobrado</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100">
                    @forelse($execucoes as $ex)
                        <tr data-execucao="{{ $ex->id }}" data-categoria="{{ $ex->categoria }}"
                            @if($ex->categoria === 'sem_cliente') style="background-color:var(--ui-tint-red-bg)" @endif>
                            <td class="px-3 py-2 align-top adm-tinta whitespace-nowrap" data-label="Quando">{{ $_fmt($ex->created_at, 'd/m/Y H:i:s') }}</td>
                            <td class="px-3 py-2 align-top" data-label="Quem pediu">
                                @if($ex->quem_id !== null && ($ex->ator_id ?? null) !== null)
                                    {{-- Quem da conta estava agindo quando a chamada saiu (log de atividade, um ator só). --}}
                                    @include('admin.consultas-trilha._quem', ['ator' => (object) ['id' => $ex->ator_id, 'nome' => $ex->ator_nome, 'email' => $ex->ator_email, 'membro' => $ex->ator_membro],
                                        'dono' => (object) ['id' => $ex->quem_id, 'nome' => $ex->quem_nome, 'email' => $ex->quem_email], 'semAutor' => null, 'aba' => 'fora'])
                                @elseif($ex->quem_id !== null)
                                    <a href="{{ route('app.admin.consultas', ['gaveta' => 'trilha'] + ['user' => $ex->quem_id]) }}" class="adm-tinta hover:underline">{{ $ex->quem_nome }}</a>
                                    <div class="text-sm adm-secundario">{{ $ex->quem_email }}@if($ex->categoria === 'interno') · interno @endif</div>
                                    @if($_planoFora = ($planos ?? [])[$ex->quem_id] ?? null)
                                        <div class="text-sm adm-secundario">@include('admin.consultas-trilha._plano', ['plano' => $_planoFora])</div>
                                    @endif
                                @elseif($ex->categoria === 'sem_cliente')
                                    <span class="inline-block px-2 py-0.5 rounded text-sm font-semibold" style="color:var(--ui-tint-red-text);background-color:var(--ui-tint-red-bg);border:1px solid var(--ui-tint-red-text)">SEM CLIENTE</span>
                                @elseif($ex->categoria === 'sem_conta')
                                    <span class="inline-block px-2 py-0.5 rounded text-sm font-semibold" style="color:var(--ui-tint-amber-text);background-color:var(--ui-tint-amber-bg)">conta não registrada</span>
                                @else
                                    {{-- Titular é a própria OficialData: canário, smoke, linha de comando, suíte de testes. --}}
                                    <span class="adm-tinta">OficialData</span>
                                    <div class="text-sm adm-secundario">interno</div>
                                @endif
                            </td>
                            <td class="px-3 py-2 align-top adm-tinta" data-label="Canal">
                                {{ $ex->canal }}
                                @if($ex->consulta_lote_id)
                                    <div class="text-sm"><a href="{{ route('app.admin.consultas', ['lote' => $ex->consulta_lote_id]) }}" class="hover:underline" style="color:var(--ui-tint-action-text)">lote #{{ $ex->consulta_lote_id }}</a></div>
                                @endif
                            </td>
                            <td class="px-3 py-2 align-top adm-tinta" data-label="Fonte">
                                {{ $ex->fonte_nome }}
                                <div class="text-sm adm-secundario break-all">{{ $ex->provedor }} · {{ $ex->slug }}</div>
                            </td>
                            <td class="px-3 py-2 align-top adm-tinta whitespace-nowrap" data-label="Retorno">{{ $ex->status ?? '-' }}@if(filled($ex->code)) · {{ $ex->code }}@endif</td>
                            <td class="px-3 py-2 align-top text-right tabular-nums whitespace-nowrap {{ $ex->custo_reais > 0 ? 'font-semibold adm-tinta' : 'adm-secundario' }}" data-label="Custo">{{ Dinheiro::brl($ex->custo_reais) }}</td>
                            <td class="px-3 py-2 align-top text-right tabular-nums whitespace-nowrap adm-tinta" data-label="Cobrado">{{ $ex->preco_cliente_reais !== null ? Dinheiro::brl($ex->preco_cliente_reais) : '-' }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="7" class="px-3 py-6 text-center adm-secundario text-sm">Nenhuma chamada a fornecedor com estes filtros.</td></tr>
                    @endforelse
                    </tbody>
                </table>
                </div>
            </section>
            <div class="mb-6 -mt-4">{{ $execucoes->links() }}</div>
