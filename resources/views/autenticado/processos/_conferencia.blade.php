{{-- Conferência do processo achado PELO NOME na lista de distribuição do eproc do TJSP (2026-10-02).
     A lista não traz CPF/CNPJ; a ficha traz o documento mascarado. "Provável" = o sistema não decide
     sozinho: mostra tudo lado a lado e quem decide é o usuário. Ver ConferenciaParteDistribuicao. --}}
@php($conf = ((array) $processo->extras)['conferencia'] ?? null)
@if($processo->relationLoaded('documentosDescobertos') && $processo->documentosDescobertos->isNotEmpty())
    @include('autenticado.processos._conferencia-documentos')
@elseif (is_array($conf) && in_array($conf['nivel'] ?? '', ['provavel', 'confirmado'], true))
    @php($info = (array) ($conf['informacoes'] ?? []))
    @php($provavel = ($conf['nivel'] ?? '') === 'provavel')
    <div id="conferencia-parte" class="rounded border p-4 mb-4" style="border-color: {{ $provavel ? '#f59e0b' : '#10b981' }}; background-color: {{ $provavel ? '#fffbeb' : '#ecfdf5' }};">
        <div class="flex items-center gap-2 mb-2">
            <span class="text-xs font-semibold px-2 py-0.5 rounded" style="background-color: {{ $provavel ? '#f59e0b' : '#10b981' }}; color: #ffffff;">
                {{ $provavel ? 'Confirme se é o seu cliente' : 'Cliente confirmado' }}
            </span>
            <span class="text-sm" style="color: #374151;">Achado pelo nome na lista de distribuição do eproc do TJSP.</span>
        </div>
        <p class="text-sm mb-3" style="color: #374151;">{{ $conf['motivo'] ?? '' }}</p>

        <table class="w-full text-sm mb-3">
            <thead>
                <tr style="color: #6b7280;">
                    <th class="text-left font-medium py-1 pr-4"></th>
                    <th class="text-left font-medium py-1 pr-4">No processo</th>
                    <th class="text-left font-medium py-1">No seu cadastro</th>
                </tr>
            </thead>
            <tbody style="color: #111827;">
                <tr>
                    <td class="py-1 pr-4" style="color: #6b7280;">Nome</td>
                    <td class="py-1 pr-4">{{ $info['nome_no_processo'] ?? '-' }}{{ !empty($info['polo']) ? ' ('.$info['polo'].')' : '' }}</td>
                    <td class="py-1">{{ $info['nome_do_cliente'] ?? '-' }}</td>
                </tr>
                <tr>
                    <td class="py-1 pr-4" style="color: #6b7280;">CPF/CNPJ</td>
                    <td class="py-1 pr-4">{{ $info['documento_no_processo'] ?? 'não publicado' }}</td>
                    <td class="py-1">{{ $info['documento_do_cliente'] ?? '-' }}</td>
                </tr>
                <tr>
                    <td class="py-1 pr-4" style="color: #6b7280;">Local</td>
                    <td class="py-1 pr-4">{{ $info['comarca'] ?? ($info['vara'] ?? '-') }}</td>
                    <td class="py-1">{{ $info['regiao_do_cliente'] ?? '-' }}</td>
                </tr>
            </tbody>
        </table>

        <div class="text-sm mb-3" style="color: #374151;">
            <div><span style="color: #6b7280;">Classe:</span> {{ $info['classe'] ?? '-' }}{{ !empty($info['assunto']) ? ' · '.$info['assunto'] : '' }}</div>
            @if (!empty($info['outras_partes']))
                <div><span style="color: #6b7280;">Outras partes:</span> {{ implode(' · ', $info['outras_partes']) }}</div>
            @endif
            @if (!empty($info['advogados_da_parte']))
                <div><span style="color: #6b7280;">Advogado(s) da parte:</span> {{ implode(' · ', $info['advogados_da_parte']) }}</div>
            @endif
        </div>

        @if ($provavel)
            <div class="flex gap-2">
                <button type="button" class="px-3 py-1.5 rounded text-sm font-medium" style="background-color: #10b981; color: #ffffff;"
                    onclick="confirmarClienteProcesso({{ $processo->id }}, 'sim', this)">É meu cliente</button>
                <button type="button" class="px-3 py-1.5 rounded text-sm font-medium border" style="border-color: #d1d5db; color: #374151; background-color: #ffffff;"
                    onclick="confirmarClienteProcesso({{ $processo->id }}, 'nao', this)">Não é</button>
            </div>
            <script>
                window.confirmarClienteProcesso = window.confirmarClienteProcesso || async function (id, resposta, botao) {
                    if (resposta === 'nao' && !await window.confirmarAcao('Tirar este processo do seu acervo? Ele não é do seu cliente.', 'Tirar do Acervo')) return;
                    botao.disabled = true;
                    fetch('/app/processos/' + id + '/conferencia', {
                        method: 'POST',
                        headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': document.querySelector('meta[name=csrf-token]').content },
                        body: JSON.stringify({ resposta: resposta }),
                    }).then(r => r.json()).then(d => {
                        if (d.removido) { window.location.href = '/app/processos'; } else { window.location.reload(); }
                    }).catch(() => { botao.disabled = false; alert('Não foi possível registrar agora. Tente de novo.'); });
                };
            </script>
        @endif
    </div>
@endif
