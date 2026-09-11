@php
    // Os pedidos que dá para casar são POR ITEM (mesmo órgão do PDF — `compativeisCom`), não uma
    // lista global: com a lista inteira, um PDF do CJF fechava pedido de certidão florestal.
    $temAlgumPedido = $pedidosPorItem->contains(fn ($p) => $p->isNotEmpty());
@endphp
<div class="min-h-screen bg-gray-100">
    <div class="admin-page w-full px-4 sm:px-6 lg:px-8 py-4 sm:py-8">
        <div class="mb-4 sm:mb-6">
            <h1 class="text-xl sm:text-2xl font-bold text-gray-900">Admin — Certidões por e-mail</h1>
            <p class="text-sm text-gray-500 mt-0.5">
                Certidão de TRF/CJF chega <strong>só por e-mail</strong>, horas depois do pedido pago. Quando o robô não
                consegue dizer de qual pedido é aquele PDF, ele para aqui em vez de chutar — é o que impede um documento
                já cobrado de morrer na caixa de entrada.
            </p>
        </div>

        @include('autenticado.admin.partials.nav', ['tab' => 'certidoes-quarentena'])

        @if(session('ok'))
            <div class="bg-white rounded border border-gray-300 border-l-4 mb-4 p-3 text-sm text-gray-700" style="border-left-color:var(--ui-tint-green-text)">{{ session('ok') }}</div>
        @endif

        <div class="flex flex-wrap items-baseline gap-x-3 gap-y-1 mb-2">
            <h2 class="text-sm font-bold text-gray-900">Aguardando revisão ({{ $pendentes->count() }})</h2>
            <span class="text-sm text-gray-500">e-mails com PDF anexo — os únicos que dá para casar com um pedido</span>
        </div>

        @if(! $temAlgumPedido && $pendentes->isNotEmpty())
            <div class="bg-white border border-gray-300 border-l-4 rounded mb-3 p-3 text-sm text-gray-700" style="border-left-color:var(--ui-tint-amber-text)">
                Não há pedido aberto do mesmo órgão destes PDFs. Eles não têm com o que casar — confira e descarte,
                ou verifique se o pedido foi encerrado por prazo antes do e-mail chegar.
            </div>
        @endif

        @forelse($pendentes as $item)
            @php($cor = $item->motivo === \App\Models\CertidaoEmailQuarentena::MOTIVO_REMETENTE ? '#b91c1c' : '#b45309')
            <div class="bg-white border border-gray-300 border-l-4 rounded overflow-hidden mb-3" style="border-left-color: {{ $cor }}">
                <div class="p-4">
                    <div class="flex flex-wrap items-center gap-2 mb-2">
                        <span class="whitespace-nowrap px-2 py-0.5 rounded text-sm font-semibold text-white" style="background-color:{{ $cor }}">{{ $motivos[$item->motivo] ?? $item->motivo }}</span>
                        <span class="text-sm text-gray-500">{{ optional($item->recebido_em)->format('d/m/Y H:i') }}</span>
                    </div>
                    @php($id = $identidades[$item->id] ?? ['titular' => '', 'codigo' => '', 'classe' => null])
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-x-6 gap-y-1 text-sm text-gray-700">
                        {{-- Titular e código saem de DENTRO do PDF: o assunto e o remetente do CJF
                             são idênticos em toda linha, então sem isto o operador baixava o anexo
                             só para saber de quem era. --}}
                        <div><span class="text-gray-500 text-sm">Titular no documento</span><br>
                            <span class="font-semibold">{{ $id['titular'] ?: '— não legível no PDF' }}</span>
                            @if($id['classe'])<span class="text-gray-500"> · {{ $id['classe'] === 'criminal' ? 'criminal' : 'cível' }}</span>@endif
                        </div>
                        <div><span class="text-gray-500 text-sm">Código de validação</span><br>
                            <span class="font-mono">{{ $id['codigo'] ?: '—' }}</span>
                        </div>
                        <div><span class="text-gray-500 text-sm">Remetente</span><br>{{ $item->remetente ?: '—' }}</div>
                        <div><span class="text-gray-500 text-sm">Assunto</span><br>{{ $item->assunto_legivel ?: '—' }}</div>
                    </div>
                    @if($item->resumo)
                        <p class="mt-2 text-sm text-gray-500 leading-snug">{{ \Illuminate\Support\Str::limit($item->resumo, 300) }}</p>
                    @endif

                    <div class="mt-3 flex flex-wrap items-center gap-2">
                        <a href="/app/admin/certidoes-quarentena/{{ $item->id }}/anexo" target="_blank" rel="noopener"
                           class="inline-flex items-center gap-1 px-3 py-1.5 rounded border border-gray-300 text-sm font-semibold text-gray-700 hover:bg-gray-50">Ver PDF anexo</a>

                        @php($pedidosDoItem = $pedidosPorItem[$item->id] ?? collect())
                        @if($pedidosDoItem->isNotEmpty())
                            <form method="POST" action="/app/admin/certidoes-quarentena/{{ $item->id }}/casar" class="inline-flex flex-wrap items-center gap-2">
                                @csrf
                                <select name="pedido_id" required class="rounded border border-gray-300 px-2 py-1.5 text-sm">
                                    <option value="">Casar com pedido…</option>
                                    @foreach($pedidosDoItem as $pd)
                                        <option value="{{ $pd->id }}">#{{ $pd->id }} · {{ $pd->tipo }} · {{ $pd->alvo_documento }} · user {{ $pd->user_id }}</option>
                                    @endforeach
                                </select>
                                <select name="status" required class="rounded border border-gray-300 px-2 py-1.5 text-sm">
                                    <option value="Negativa">Negativa (nada consta)</option>
                                    <option value="Positiva">Positiva (constam feitos)</option>
                                </select>
                                <button type="submit" class="px-3 py-1.5 rounded bg-gray-900 text-white text-sm font-semibold hover:bg-gray-700 cursor-pointer">Casar</button>
                            </form>
                        @else
                            <span class="text-sm text-gray-500">Nenhum pedido aberto deste órgão — só dá para descartar.</span>
                        @endif

                        <form method="POST" action="/app/admin/certidoes-quarentena/{{ $item->id }}/descartar" class="inline"
                              onsubmit="return confirm('Descartar este e-mail da quarentena?')">
                            @csrf
                            <button type="submit" class="px-3 py-1.5 rounded border border-gray-300 text-sm text-gray-600 hover:bg-gray-50 cursor-pointer">Descartar</button>
                        </form>
                    </div>
                </div>
            </div>
        @empty
            <div class="bg-white border border-gray-300 rounded p-6 text-center text-sm text-gray-500">
                Nenhum PDF esperando revisão. Tudo que chegou casou sozinho com o pedido.
            </div>
        @endforelse

        @if($semAnexo->isNotEmpty())
            {{-- Legado: linhas gravadas antes da regra "sem anexo não vira fila". Fechado e cinza de
                 propósito — não é trabalho pendente, é limpeza de uma vez. --}}
            <details class="mt-6 bg-white border border-gray-300 rounded overflow-hidden">
                <summary class="cursor-pointer select-none px-4 py-3 flex flex-wrap items-center justify-between gap-2 hover:bg-gray-50">
                    <span class="text-sm text-gray-700">
                        <span class="font-semibold">{{ $semAnexo->count() }} e-mail(s) antigos sem PDF anexo</span>
                        <span class="text-gray-500">— aviso intermediário do tribunal e remetente fora da allowlist; não há o que casar</span>
                    </span>
                    <span class="text-gray-500">▾</span>
                </summary>
                <div class="border-t border-gray-200">
                    <div class="px-4 py-3 bg-gray-50 border-b border-gray-200 flex flex-wrap items-center justify-between gap-2">
                        <p class="text-sm text-gray-500">
                            A ingestão não grava mais e-mail sem anexo como pendente. Estes ficaram da regra antiga.
                        </p>
                        <form method="POST" action="/app/admin/certidoes-quarentena/descartar-sem-anexo"
                              onsubmit="return confirm('Arquivar os {{ $semAnexo->count() }} e-mails sem anexo?')">
                            @csrf
                            <button type="submit" class="px-3 py-1.5 rounded bg-gray-900 text-white text-sm font-semibold hover:bg-gray-700 cursor-pointer">Arquivar todos</button>
                        </form>
                    </div>
                    <table class="w-full text-sm">
                        <thead class="bg-gray-50 text-gray-500 uppercase text-sm tracking-wide">
                            <tr><th class="text-left px-3 py-2">Recebido</th><th class="text-left px-3 py-2">Remetente</th><th class="text-left px-3 py-2">Assunto</th><th class="text-left px-3 py-2">Motivo</th></tr>
                        </thead>
                        <tbody>
                            @foreach($semAnexo as $s)
                                <tr class="border-t border-gray-100 text-gray-700">
                                    <td class="px-3 py-2 whitespace-nowrap">{{ optional($s->recebido_em)->format('d/m/Y H:i') }}</td>
                                    <td class="px-3 py-2">{{ $s->remetente ?: '—' }}</td>
                                    <td class="px-3 py-2">{{ \Illuminate\Support\Str::limit($s->assunto_legivel, 70) ?: '—' }}</td>
                                    <td class="px-3 py-2 text-gray-500">{{ $motivos[$s->motivo] ?? $s->motivo }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </details>
        @endif

        @if($resolvidos->isNotEmpty())
            <h2 class="text-sm font-bold text-gray-900 mt-6 mb-2">Resolvidos recentes</h2>
            <div class="bg-white border border-gray-300 rounded overflow-hidden">
                <table class="w-full text-sm">
                    <thead class="bg-gray-50 text-gray-500 uppercase text-sm tracking-wide">
                        <tr><th class="text-left px-3 py-2">Resolvido</th><th class="text-left px-3 py-2">Remetente</th><th class="text-left px-3 py-2">Assunto</th><th class="text-left px-3 py-2">Pedido</th></tr>
                    </thead>
                    <tbody>
                        @foreach($resolvidos as $r)
                            <tr class="border-t border-gray-100 text-gray-700">
                                <td class="px-3 py-2 whitespace-nowrap">{{ optional($r->resolvido_em)->format('d/m/Y H:i') }}</td>
                                <td class="px-3 py-2">{{ $r->remetente ?: '—' }}</td>
                                <td class="px-3 py-2">{{ \Illuminate\Support\Str::limit($r->assunto_legivel, 60) ?: '—' }}</td>
                                <td class="px-3 py-2">
                                    @if($r->resolvido_pedido_id)
                                        #{{ $r->resolvido_pedido_id }}
                                    @elseif($r->motivo === \App\Models\CertidaoEmailQuarentena::MOTIVO_SEM_ANEXO)
                                        <span class="text-gray-500">arquivado sem anexo</span>
                                    @else
                                        <span class="text-gray-500">descartado</span>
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
