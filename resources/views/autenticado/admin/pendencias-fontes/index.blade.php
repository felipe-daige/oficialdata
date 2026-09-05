@php
    use App\Models\ConsultaPendencia;
    use App\Support\Dinheiro;
@endphp
<div class="min-h-screen bg-gray-100">
    <div class="admin-page w-full px-4 sm:px-6 lg:px-8 py-4 sm:py-8">
        <div class="mb-4 sm:mb-6">
            <h1 class="text-lg sm:text-xl font-bold text-gray-900 uppercase tracking-wide">Admin — Consultas penduradas</h1>
            <p class="text-xs text-gray-500 mt-0.5">
                Consultas que a origem não entregou e o provedor não faturou. O valor fica retido
                enquanto o sistema retesta; entrega confirma a cobrança, desistência estorna.
            </p>
        </div>

        @include('autenticado.admin.partials.nav', ['tab' => 'pendencias-fontes'])

        @if(session('ok'))
            <div class="mb-4 rounded bg-emerald-50 border border-emerald-200 text-emerald-800 text-sm px-3 py-2">{{ session('ok') }}</div>
        @endif

        {{-- Dinheiro de cliente parado é o primeiro número da tela, não um detalhe da tabela. --}}
        <div class="bg-white rounded border border-gray-300 overflow-hidden mb-4">
            <div class="bg-gray-50 px-4 py-2 border-b border-gray-200">
                <span class="text-[10px] font-semibold text-gray-500 uppercase tracking-widest">Panorama</span>
            </div>
            <div class="grid grid-cols-2 lg:grid-cols-4 divide-x divide-gray-200">
                <div class="px-4 py-3">
                    <div class="text-[10px] font-semibold text-gray-400 uppercase tracking-wide">Valor retido</div>
                    <div class="text-lg font-bold text-gray-900">{{ Dinheiro::brl($resumo['total_retido']) }}</div>
                    <div class="text-[11px] text-gray-500">dinheiro de cliente parado</div>
                </div>
                <div class="px-4 py-3">
                    <div class="text-[10px] font-semibold text-gray-400 uppercase tracking-wide">Aguardando</div>
                    <div class="text-lg font-bold text-gray-900">{{ $resumo['aguardando'] }}</div>
                </div>
                <div class="px-4 py-3">
                    <div class="text-[10px] font-semibold text-gray-400 uppercase tracking-wide">Fontes afetadas</div>
                    <div class="text-lg font-bold text-gray-900">{{ $resumo['fontes_afetadas'] }}</div>
                </div>
                <div class="px-4 py-3">
                    <div class="text-[10px] font-semibold text-gray-400 uppercase tracking-wide">Perto do teto</div>
                    <div class="text-lg font-bold text-gray-900">{{ $resumo['perto_do_teto'] }}</div>
                    <div class="text-[11px] text-gray-500">viram estorno em até 6h</div>
                </div>
            </div>
        </div>

        <form method="GET" action="{{ route('app.admin.pendencias-fontes.index') }}" class="flex flex-wrap items-end gap-3 mb-4">
            <label class="block" style="flex:0 0 12rem">
                <span class="text-[10px] font-semibold text-gray-400 uppercase tracking-wide">Status</span>
                <select name="status" style="height:2.25rem;border:1px solid var(--ui-border)" class="mt-1 w-full rounded text-sm">
                    @foreach(array_merge(['todas' => 'Todas'], $statusLabels) as $valor => $rotulo)
                        <option value="{{ $valor }}" @selected($filtroStatus === $valor)>{{ $rotulo }}</option>
                    @endforeach
                </select>
            </label>
            <label class="block" style="flex:0 0 14rem">
                <span class="text-[10px] font-semibold text-gray-400 uppercase tracking-wide">Fonte</span>
                <select name="fonte" style="height:2.25rem;border:1px solid var(--ui-border)" class="mt-1 w-full rounded text-sm">
                    <option value="">Todas</option>
                    @foreach($fontesComPendencia as $f)
                        <option value="{{ $f }}" @selected($filtroFonte === $f)>{{ config("consultas.fonte_nome.{$f}", $f) }}</option>
                    @endforeach
                </select>
            </label>
            <button class="text-white text-sm px-5 rounded hover:opacity-90 cursor-pointer"
                    style="background-color:#111827;height:2.25rem">Filtrar</button>
        </form>

        @if($filtroFonte !== '' && $resumo['aguardando'] > 0)
            {{-- Origem que morre de vez deixa dezenas de pendências; tratar uma a uma não é opção. --}}
            <div class="bg-white rounded border border-gray-300 p-3 mb-4 flex flex-wrap items-center gap-3">
                <span class="text-[12px] text-gray-600">Ação em massa para <strong>{{ config("consultas.fonte_nome.{$filtroFonte}", $filtroFonte) }}</strong>:</span>
                <form method="POST" action="{{ route('app.admin.pendencias-fontes.massa') }}">
                    @csrf
                    <input type="hidden" name="fonte" value="{{ $filtroFonte }}" />
                    <input type="hidden" name="acao" value="retestar" />
                    <button class="text-[12px] font-semibold px-3 py-1.5 rounded border border-gray-300 text-gray-700 hover:bg-gray-50 cursor-pointer">
                        Retestar todas agora
                    </button>
                </form>
                <form method="POST" action="{{ route('app.admin.pendencias-fontes.massa') }}"
                      onsubmit="return confirm('Estornar TODAS as pendências desta fonte? O valor retido volta para o saldo dos clientes e a consulta não será mais retentada.');">
                    @csrf
                    <input type="hidden" name="fonte" value="{{ $filtroFonte }}" />
                    <input type="hidden" name="acao" value="estornar" />
                    <button class="text-[12px] font-semibold px-3 py-1.5 rounded text-white cursor-pointer"
                            style="background-color:#b45309">Estornar todas</button>
                </form>
            </div>
        @endif

        <div class="bg-white rounded border border-gray-300 overflow-hidden">
            <div class="bg-gray-50 px-4 py-2 border-b border-gray-200 flex items-center justify-between">
                <span class="text-[10px] font-semibold text-gray-500 uppercase tracking-widest">Fila</span>
                <span class="text-[10px] font-semibold text-gray-400 bg-gray-200 px-2 py-0.5 rounded">{{ $pendencias->count() }}</span>
            </div>

            @if($pendencias->isEmpty())
                <p class="px-4 py-6 text-sm text-gray-500">Nenhuma pendência com este filtro.</p>
            @else
                <div class="overflow-x-auto">
                    <table class="w-full text-[12px]">
                        <thead>
                        <tr class="text-gray-400 text-[10px] uppercase tracking-wide border-b border-gray-200">
                            <th class="text-left font-semibold px-4 py-2">Fonte</th>
                            <th class="text-left font-semibold px-4 py-2">Alvo</th>
                            <th class="text-left font-semibold px-4 py-2">Cliente</th>
                            <th class="text-left font-semibold px-4 py-2">Tentativa</th>
                            <th class="text-left font-semibold px-4 py-2">Próximo reteste</th>
                            <th class="text-left font-semibold px-4 py-2">Retido</th>
                            <th class="text-left font-semibold px-4 py-2">Status</th>
                            <th class="text-left font-semibold px-4 py-2">Ações</th>
                        </tr>
                        </thead>
                        <tbody>
                        @foreach($pendencias as $p)
                            @php
                                $perto = $p->expira_em && $p->expira_em->diffInHours(now(), true) >= 0
                                    && $p->expira_em->isBefore(now()->addHours(6));
                            @endphp
                            <tr class="border-b border-gray-100">
                                <td class="px-4 py-2">
                                    <span class="font-medium text-gray-900">{{ config("consultas.fonte_nome.{$p->fonte}", $p->fonte) }}</span>
                                    @if($p->ultimo_codigo)
                                        <span class="text-gray-400 font-mono ml-1">{{ $p->ultimo_codigo }}</span>
                                    @endif
                                </td>
                                <td class="px-4 py-2 font-mono text-gray-600">{{ $p->alvo_documento ?? '—' }}</td>
                                <td class="px-4 py-2 text-gray-600">{{ $p->user?->name ?? '—' }}</td>
                                <td class="px-4 py-2 text-gray-600">{{ $p->tentativas }} de 8</td>
                                <td class="px-4 py-2 text-gray-600">
                                    {{ $p->proximo_reteste_em?->locale('pt_BR')->diffForHumans() ?? '—' }}
                                    @if($perto && ! $p->encerrada())
                                        <span class="ml-1 text-[10px] font-semibold text-white px-2 py-0.5 rounded"
                                              style="background-color:#b45309">expira em breve</span>
                                    @endif
                                </td>
                                <td class="px-4 py-2 font-semibold text-gray-900">{{ Dinheiro::brl((float) $p->valor_retido) }}</td>
                                <td class="px-4 py-2">
                                    <span class="text-[10px] font-semibold text-white px-2 py-0.5 rounded"
                                          style="background-color: {{ match($p->status) {
                                              ConsultaPendencia::STATUS_AGUARDANDO => '#b45309',
                                              ConsultaPendencia::STATUS_ENTREGUE => '#047857',
                                              ConsultaPendencia::STATUS_ESTORNADA => '#dc2626',
                                              default => '#6b7280',
                                          } }}">
                                        {{ $statusLabels[$p->status] ?? $p->status }}
                                    </span>
                                </td>
                                <td class="px-4 py-2">
                                    @if($p->encerrada())
                                        <span class="text-gray-400">{{ $p->encerrada_em?->format('d/m H:i') }}</span>
                                    @else
                                        <div class="flex flex-wrap gap-1.5">
                                            <form method="POST" action="{{ route('app.admin.pendencias-fontes.retestar', $p) }}">
                                                @csrf
                                                <button class="text-[11px] font-semibold px-2 py-1 rounded border border-gray-300 text-gray-700 hover:bg-gray-50 cursor-pointer">Retestar</button>
                                            </form>
                                            <form method="POST" action="{{ route('app.admin.pendencias-fontes.liberar', $p) }}"
                                                  onsubmit="return confirm('Encerrar SEM estornar? A cobrança será mantida.');">
                                                @csrf
                                                <button class="text-[11px] font-semibold px-2 py-1 rounded border border-gray-300 text-gray-700 hover:bg-gray-50 cursor-pointer">Liberar</button>
                                            </form>
                                            <form method="POST" action="{{ route('app.admin.pendencias-fontes.estornar', $p) }}"
                                                  onsubmit="return confirm('Devolver {{ Dinheiro::brl((float) $p->valor_retido) }} ao saldo do cliente? A consulta não será mais retentada.');">
                                                @csrf
                                                <button class="text-[11px] font-semibold px-2 py-1 rounded text-white cursor-pointer"
                                                        style="background-color:#b45309">Estornar</button>
                                            </form>
                                        </div>
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </div>
    </div>
</div>
