<div class="min-h-screen bg-gray-100">
    <div class="admin-page w-full px-4 sm:px-6 lg:px-8 py-4 sm:py-8">
        <div class="mb-4 sm:mb-6" data-admin-intro>
            <h1 class="sr-only" data-admin-title>Admin: Notas fiscais</h1>
<x-admin.ajuda>
Notas fiscais de serviço emitidas <strong>sob pedido</strong>, uma por pagamento. Nada sai sozinho:
                escolha o pagamento, confira o tomador e emita. A nota é registrada na prefeitura de Dourados pelo
                Portal Nacional e fica guardada no Asaas.
</x-admin.ajuda>
        </div>

        @include('autenticado.admin.partials.nav', ['tab' => 'notas-fiscais'])

        @foreach(['sucesso' => '#047857', 'aviso' => '#b45309', 'erro' => '#b91c1c'] as $chave => $cor)
            @if(session($chave))
                <div class="bg-white rounded border border-gray-300 border-l-4 mb-4 p-3 text-sm text-gray-700"
                     style="border-left-color:{{ $cor }}">{{ session($chave) }}</div>
            @endif
        @endforeach

        @if($notasIndisponiveis)
            <div class="bg-white rounded border border-gray-300 border-l-4 mb-4 p-3 text-sm text-gray-700" style="border-left-color:#b45309">
                O Asaas não respondeu: notas indisponíveis agora. Os pagamentos abaixo seguem listados; recarregue em instantes.
            </div>
        @endif

        <form method="GET" action="/app/admin/notas-fiscais" class="flex flex-wrap items-center gap-2 mb-4">
            <input type="search" name="q" value="{{ $q }}" placeholder="Nome, e-mail, CPF ou CNPJ"
                   aria-label="Buscar pagamento"
                   class="auth-control w-full sm:w-80 border border-gray-300 rounded px-3 text-sm" />
            <button data-admin-button="primary" type="submit" class="text-sm">Buscar</button>
            @if($q !== '')
                <a href="/app/admin/notas-fiscais" data-link class="text-sm text-gray-600 hover:underline">Limpar</a>
            @endif
        </form>

        <div class="bg-white border border-gray-300 rounded overflow-hidden mb-6">
            <div class="px-4 py-2.5 border-b border-gray-200 bg-gray-50">
                <h2 class="text-sm font-bold text-gray-700">Pagamentos aprovados no Asaas ({{ $pagamentos->count() }})</h2>
                <p class="text-sm text-gray-500 mt-0.5">Os 100 mais recentes{{ $q !== '' ? ' que batem com a busca' : '' }}.</p>
            </div>

            @if($pagamentos->isEmpty())
                <p class="px-4 py-5 text-sm text-gray-500">Nenhum pagamento encontrado.</p>
            @else
                <div class="overflow-x-auto">
                    <table class="w-full text-sm">
                        <thead class="bg-gray-50 text-sm text-gray-500">
                            <tr>
                                <th class="px-4 py-2 text-left font-semibold">Pagamento</th>
                                <th class="px-4 py-2 text-left font-semibold">Cliente</th>
                                <th class="px-4 py-2 text-right font-semibold">Valor</th>
                                <th class="px-4 py-2 text-left font-semibold">Nota</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-100">
                            @foreach($pagamentos as $p)
                                @php
                                    $nota = $porPagamento[$p->id] ?? null;
                                    $ativa = $nota && ! in_array($nota['status'] ?? null, ['CANCELED', 'ERROR'], true);
                                @endphp
                                <tr class="hover:bg-gray-50/70">
                                    <td class="px-4 py-3 whitespace-nowrap">
                                        <p class="font-semibold text-gray-900">#{{ $p->id }}</p>
                                        <p class="text-sm text-gray-500">{{ ($p->credited_at ?? $p->created_at)->timezone('America/Sao_Paulo')->format('d/m/Y H:i') }} · {{ $p->tipo }}</p>
                                    </td>
                                    <td class="px-4 py-3">
                                        <p class="text-gray-900">{{ $p->user?->name ?? 'usuário #'.$p->user_id }}</p>
                                        <p class="text-sm text-gray-500">{{ $p->user?->email }}</p>
                                    </td>
                                    <td class="px-4 py-3 text-right whitespace-nowrap font-semibold text-gray-900">
                                        R$ {{ number_format((float) $p->valor, 2, ',', '.') }}
                                    </td>
                                    <td class="px-4 py-3">
                                        @if($ativa)
                                            @php [$rotulo, $cor] = $situacoes[$nota['status']] ?? [$nota['status'], '#6b7280']; @endphp
                                            <span class="whitespace-nowrap px-2 py-0.5 rounded text-sm font-semibold text-white" style="background-color: {{ $cor }}">{{ $rotulo }}</span>
                                            @if(! empty($nota['number']))
                                                <span class="text-sm text-gray-700 ml-1">nº {{ $nota['number'] }}</span>
                                            @endif
                                            @if(! empty($nota['pdfUrl']))
                                                <a href="{{ $nota['pdfUrl'] }}" target="_blank" rel="noopener" class="text-sm text-blue-700 hover:underline ml-1">PDF</a>
                                            @endif
                                        @elseif($notasIndisponiveis)
                                            <span class="text-sm text-gray-500">-</span>
                                        @else
                                            <a data-admin-button="primary" href="/app/admin/notas-fiscais/emitir/{{ $p->id }}" data-link class="text-sm">Emitir</a>
                                        @endif
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </div>

        <div class="bg-white border border-gray-300 rounded overflow-hidden">
            <div class="px-4 py-2.5 border-b border-gray-200 bg-gray-50">
                <h2 class="text-sm font-bold text-gray-700">Notas emitidas ({{ count($notas) }})</h2>
            </div>

            @if(empty($notas))
                <p class="px-4 py-5 text-sm text-gray-500">{{ $notasIndisponiveis ? 'Notas indisponíveis agora.' : 'Nenhuma nota emitida ainda.' }}</p>
            @else
                <div class="overflow-x-auto">
                    <table class="w-full text-sm">
                        <thead class="bg-gray-50 text-sm text-gray-500">
                            <tr>
                                <th class="px-4 py-2 text-left font-semibold">Nota</th>
                                <th class="px-4 py-2 text-left font-semibold">Situação</th>
                                <th class="px-4 py-2 text-right font-semibold">Valor</th>
                                <th class="px-4 py-2 text-left font-semibold">Arquivos</th>
                                <th class="px-4 py-2 text-right font-semibold">Ação</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-100">
                            @foreach($notas as $n)
                                @php [$rotulo, $cor] = $situacoes[$n['status'] ?? ''] ?? [$n['status'] ?? '-', '#6b7280']; @endphp
                                <tr class="hover:bg-gray-50/70">
                                    <td class="px-4 py-3 whitespace-nowrap">
                                        <p class="font-semibold text-gray-900">{{ ! empty($n['number']) ? 'nº '.$n['number'] : 'sem número' }}</p>
                                        <p class="text-sm text-gray-500">
                                            {{ ! empty($n['effectiveDate']) ? \Illuminate\Support\Carbon::parse($n['effectiveDate'])->format('d/m/Y') : '' }}
                                            · {{ $n['externalReference'] ?? $n['id'] }}
                                        </p>
                                    </td>
                                    <td class="px-4 py-3">
                                        <span class="whitespace-nowrap px-2 py-0.5 rounded text-sm font-semibold text-white" style="background-color: {{ $cor }}">{{ $rotulo }}</span>
                                        @if(! empty($n['statusDescription']))
                                            <p class="text-sm text-gray-500 mt-1">{{ $n['statusDescription'] }}</p>
                                        @endif
                                    </td>
                                    <td class="px-4 py-3 text-right whitespace-nowrap">R$ {{ number_format((float) ($n['value'] ?? 0), 2, ',', '.') }}</td>
                                    <td class="px-4 py-3 whitespace-nowrap">
                                        @if(! empty($n['pdfUrl']))
                                            <a href="{{ $n['pdfUrl'] }}" target="_blank" rel="noopener" class="text-sm text-blue-700 hover:underline">PDF</a>
                                        @endif
                                        @if(! empty($n['xmlUrl']))
                                            <a href="{{ $n['xmlUrl'] }}" target="_blank" rel="noopener" class="text-sm text-blue-700 hover:underline ml-2">XML</a>
                                        @endif
                                    </td>
                                    <td class="px-4 py-3 text-right">
                                        @if(($n['status'] ?? null) === 'AUTHORIZED')
                                            <form method="POST" action="/app/admin/notas-fiscais/{{ $n['id'] }}/cancelar"
                                                  onsubmit="return this.motivo.value.trim().length >= 5 || (alert('Escreva o motivo do cancelamento, ele fica no log.'), false)">
                                                @csrf
                                                <div class="flex items-center justify-end gap-1.5">
                                                    <input type="text" name="motivo" maxlength="200" placeholder="motivo" aria-label="Motivo do cancelamento"
                                                           class="auth-control w-40 border border-gray-300 rounded px-2 text-sm" />
                                                    <button data-admin-button="danger" type="submit" class="text-sm"
                                                            onclick="return confirm('Cancelar a nota {{ $n['number'] ?? '' }} na prefeitura? O cancelamento não se desfaz.')">
                                                        Cancelar
                                                    </button>
                                                </div>
                                            </form>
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
