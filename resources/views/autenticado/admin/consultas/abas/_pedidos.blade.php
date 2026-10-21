@use('App\Support\Dinheiro')
@use('App\Support\Documento')
@use('App\Support\HoraBr')
        @if($emAndamento->isNotEmpty())
            <div class="bg-white rounded border border-gray-300 overflow-hidden mb-4">
                <div class="bg-gray-50 px-4 py-2 border-b border-gray-200">
                    <span class="text-lg font-semibold text-gray-900">Em andamento — crédito já debitado, linhas ainda nascendo</span>
                    <div class="text-sm text-gray-500 mt-0.5">
                        O saldo sai no pedido; cada linha da trilha só aparece quando o alvo termina. Um lote de 15 alvos leva minutos com a tabela de baixo vazia.
                    </div>
                </div>
                <div class="overflow-x-auto">
                <table class="w-full text-sm tabela-cards">
                    <thead class="bg-gray-50 text-sm text-gray-500">
                        <tr>
                            <th class="px-3 py-2.5 text-left">Pedido</th>
                            <th class="px-3 py-2.5 text-left">Usuário</th>
                            <th class="px-3 py-2.5 text-left">Alvos prontos</th>
                            <th class="px-3 py-2.5 text-left">Fontes</th>
                            <th class="px-3 py-2.5 text-right">Cobrado</th>
                            <th class="px-3 py-2.5 text-left">Pedido há</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100">
                    @foreach($emAndamento as $voo)
                        @php($_lento = $voo->minutos >= 30)
                        <tr>
                            <td class="px-3 py-2 font-mono text-sm" data-label="Pedido">
                                <a href="{{ route('app.admin.consultas', ['lote' => $voo->id]) }}" class="text-gray-900 hover:underline">#{{ $voo->id }}</a>
                                <div class="text-sm text-gray-500">{{ $voo->status }}</div>
                                <div class="text-sm text-gray-500" title="Tela de onde o pedido saiu">via {{ $voo->tela }}</div>
                            </td>
                            <td class="px-3 py-2" data-label="Usuário">
                                <a href="{{ route('app.admin.consultas', ['user' => $voo->user_id]) }}" class="text-gray-900 hover:underline">{{ $voo->user_nome }}</a>
                                <div class="text-sm text-gray-500">{{ $voo->user_email }}</div>
                                <div class="text-sm text-gray-500">Conta responsável</div>
                                @foreach($voo->executores->reject(fn ($e) => (int) $e->id === (int) $voo->user_id) as $executor)
                                    <div class="text-sm text-gray-600">Executor: <a href="{{ route('app.admin.consultas', ['user' => $executor->id]) }}" class="hover:underline">{{ $executor->name }} — {{ $executor->email }}</a></div>
                                @endforeach
                            </td>
                            <td class="px-3 py-2 text-sm text-gray-700" data-label="Alvos prontos">
                                {{ $voo->concluidos }} de {{ $voo->total }}
                                <div style="height:4px;width:7rem;background-color:var(--ui-surface-strong);border-radius:9999px;margin-top:4px">
                                    <div style="height:4px;width:{{ $voo->percentual }}%;background-color:{{ $_lento ? '#b45309' : '#047857' }};border-radius:9999px"></div>
                                </div>
                            </td>
                            <td class="px-3 py-2 text-sm text-gray-600" data-label="Fontes">{{ $voo->fontes }}</td>
                            <td class="px-3 py-2 text-right text-sm text-gray-900 whitespace-nowrap" data-label="Cobrado">{{ Dinheiro::brl($voo->cobrado) }}</td>
                            <td class="px-3 py-2 text-sm whitespace-nowrap" data-label="Pedido há"
                                style="color:{{ $_lento ? 'var(--ui-tint-amber-text)' : 'var(--ui-text-muted)' }}">
                                {{ $voo->minutos }} min
                                <div class="text-sm text-gray-500">{{ $_fmt($voo->criado_em, 'd/m H:i') }}</div>
                            </td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
                </div>
            </div>
        @endif

        @include('autenticado.admin.consultas._lotes')
