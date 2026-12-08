@php
    $docInicial = old('documento', $tomador['documento'] ?? '');
    $end = old('endereco', []);
@endphp
<div class="min-h-screen bg-gray-100">
    <div class="admin-page w-full max-w-3xl px-4 sm:px-6 lg:px-8 py-4 sm:py-8">
        <div class="mb-4 sm:mb-6" data-admin-intro>
            <h1 class="sr-only" data-admin-title>Admin: Emitir nota fiscal</h1>
<x-admin.ajuda>
Nota fiscal do pagamento <strong>#{{ $pagamento->id }}</strong>, de {{ $pagamento->user?->name ?? 'usuário #'.$pagamento->user_id }}:
                R$ {{ number_format((float) $pagamento->valor, 2, ',', '.') }} em
                {{ ($pagamento->credited_at ?? $pagamento->created_at)->timezone('America/Sao_Paulo')->format('d/m/Y') }}.
                Confira o tomador antes de emitir: nota com CNPJ errado só se cancela na prefeitura.
</x-admin.ajuda>
        </div>

        @include('autenticado.admin.partials.nav', ['tab' => 'notas-fiscais'])

        <p class="mb-4"><a href="/app/admin/notas-fiscais" data-link class="text-sm text-gray-600 hover:underline">Voltar para notas fiscais</a></p>

        @foreach(['erro' => '#b91c1c'] as $chave => $cor)
            @if(session($chave))
                <div class="bg-white rounded border border-gray-300 border-l-4 mb-4 p-3 text-sm text-gray-700" style="border-left-color:{{ $cor }}">{{ session($chave) }}</div>
            @endif
        @endforeach
        @if($aviso)
            <div class="bg-white rounded border border-gray-300 border-l-4 mb-4 p-3 text-sm text-gray-700" style="border-left-color:#b45309">{{ $aviso }}</div>
        @endif
        @if($errors->any())
            <div class="bg-white rounded border border-gray-300 border-l-4 mb-4 p-3 text-sm text-gray-700" style="border-left-color:#b91c1c">
                @foreach($errors->all() as $erro)<p>{{ $erro }}</p>@endforeach
            </div>
        @endif

        @if($notaAtiva)
            <div class="bg-white rounded border border-gray-300 border-l-4 mb-4 p-3 text-sm text-gray-700" style="border-left-color:#b45309">
                Este pagamento já tem a nota {{ ! empty($notaAtiva['number']) ? 'nº '.$notaAtiva['number'] : $notaAtiva['id'] }}.
                Para emitir outra, cancele a atual na lista de notas.
            </div>
        @else
            <form method="POST" action="/app/admin/notas-fiscais/emitir/{{ $pagamento->id }}" class="bg-white border border-gray-300 rounded p-4 space-y-4"
                  onsubmit="if (!confirm('Emitir a nota de R$ ' + this.valor.value + ' para ' + this.nome.value + '? Ela vai para a prefeitura na hora.')) return false; this.querySelector('button[type=submit]').disabled = true; return true;">
                @csrf

                <fieldset class="space-y-3">
                    <legend class="text-sm font-bold text-gray-700">Tomador</legend>
                    <div class="flex flex-wrap items-end gap-2">
                        <label class="block">
                            <span class="block text-sm text-gray-600 mb-1">CPF ou CNPJ</span>
                            <input type="text" name="documento" id="nfse-documento" required maxlength="20"
                                   value="{{ \App\Support\Documento::formatar($docInicial) ?? $docInicial }}"
                                   class="auth-control w-56 border border-gray-300 rounded px-3 text-sm" />
                        </label>
                        <button type="button" data-admin-button="secondary" class="text-sm" onclick="nfseConferir()">Conferir na Receita</button>
                    </div>
                    <div id="nfse-conferencia" class="text-sm text-gray-700" aria-live="polite"></div>
                    <label class="block">
                        <span class="block text-sm text-gray-600 mb-1">Nome ou razão social</span>
                        <input type="text" name="nome" id="nfse-nome" required maxlength="150" value="{{ old('nome', $tomador['nome'] ?? '') }}"
                               class="auth-control w-full border border-gray-300 rounded px-3 text-sm" />
                    </label>
                    <label class="block">
                        <span class="block text-sm text-gray-600 mb-1">E-mail</span>
                        <input type="email" name="email" maxlength="150" value="{{ old('email', $tomador['email'] ?? '') }}"
                               class="auth-control w-full border border-gray-300 rounded px-3 text-sm" />
                    </label>
                    <div class="grid grid-cols-1 sm:grid-cols-6 gap-2">
                        @foreach([['logradouro', 'Logradouro', 'sm:col-span-4'], ['numero', 'Número', 'sm:col-span-2'], ['complemento', 'Complemento', 'sm:col-span-3'], ['bairro', 'Bairro', 'sm:col-span-3'], ['cep', 'CEP', 'sm:col-span-2']] as [$campo, $rotulo, $col])
                            <label class="block {{ $col }}">
                                <span class="block text-sm text-gray-600 mb-1">{{ $rotulo }}</span>
                                <input type="text" name="endereco[{{ $campo }}]" id="nfse-end-{{ $campo }}" maxlength="150" value="{{ $end[$campo] ?? '' }}"
                                       class="auth-control w-full border border-gray-300 rounded px-3 text-sm" />
                            </label>
                        @endforeach
                    </div>
                    <p class="text-sm text-gray-500">Endereço só é usado quando o tomador ainda não existe no Asaas.</p>
                </fieldset>

                <fieldset class="space-y-3">
                    <legend class="text-sm font-bold text-gray-700">Nota</legend>
                    <label class="block">
                        <span class="block text-sm text-gray-600 mb-1">Valor (até R$ {{ number_format((float) $pagamento->valor, 2, ',', '.') }})</span>
                        <input type="number" name="valor" required step="0.01" min="0.01" max="{{ (float) $pagamento->valor }}"
                               value="{{ old('valor', (float) $pagamento->valor) }}"
                               class="auth-control w-40 border border-gray-300 rounded px-3 text-sm" />
                    </label>
                    <label class="block">
                        <span class="block text-sm text-gray-600 mb-1">Descrição do serviço</span>
                        <textarea name="descricao" required maxlength="2000" rows="3"
                                  class="w-full border border-gray-300 rounded text-sm px-3 py-2 focus:ring-1 focus:ring-gray-400 focus:border-gray-400">{{ old('descricao', config('nfse.descricao_padrao')) }}</textarea>
                    </label>
                    <label class="block">
                        <span class="block text-sm text-gray-600 mb-1">Observação</span>
                        <textarea name="observacoes" maxlength="1000" rows="2"
                                  class="w-full border border-gray-300 rounded text-sm px-3 py-2 focus:ring-1 focus:ring-gray-400 focus:border-gray-400">{{ old('observacoes', $observacaoPadrao) }}</textarea>
                    </label>
                </fieldset>

                <div class="rounded border border-gray-200 bg-gray-50 p-3 text-sm text-gray-700">
                    <p class="font-semibold mb-1">Dados fiscais (fixos em config/nfse.php)</p>
                    <p>Serviço {{ config('nfse.servico.codigo') }}: {{ config('nfse.servico.nome') }}</p>
                    <p>NBS {{ config('nfse.servico.nbs') }} · ISS {{ config('nfse.tributos.iss') }}% não retido · PIS {{ number_format(config('nfse.tributos.operationPis'), 2, ',', '.') }}% · COFINS {{ number_format(config('nfse.tributos.operationCofins'), 2, ',', '.') }}% · sem retenções federais</p>
                </div>

                <div class="flex justify-end">
                    <button data-admin-button="primary" type="submit" class="text-sm">Emitir nota</button>
                </div>
            </form>

            <script>
                window.nfseConferir = async function () {
                    const doc = document.getElementById('nfse-documento');
                    const saida = document.getElementById('nfse-conferencia');
                    if (!doc || !saida) return;
                    saida.textContent = 'Conferindo...';
                    try {
                        const resp = await fetch('/app/admin/notas-fiscais/conferir', {
                            method: 'POST',
                            headers: {
                                'Content-Type': 'application/json',
                                'Accept': 'application/json',
                                'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.content || '',
                                'X-Requested-With': 'XMLHttpRequest',
                            },
                            body: JSON.stringify({ documento: doc.value }),
                        });
                        const r = await resp.json();
                        saida.replaceChildren();
                        const linha = (texto, cor) => {
                            const p = document.createElement('p');
                            p.textContent = texto;
                            if (cor) p.style.color = cor;
                            saida.appendChild(p);
                        };
                        if (!r.valido) { linha(r.aviso || 'Documento inválido.', '#b91c1c'); return; }
                        if (r.tipo === 'cpf') { linha('CPF válido. Não há consulta pública de CPF: confira o nome.'); return; }
                        if (r.razao_social) linha(r.razao_social + (r.situacao ? ' · ' + r.situacao : ''), r.ativa === false ? '#b91c1c' : '#047857');
                        if (r.aviso) linha(r.aviso, '#b45309');
                        if (r.ativa && r.razao_social) {
                            document.getElementById('nfse-nome').value = r.razao_social;
                            const e = r.endereco || {};
                            for (const campo of ['logradouro', 'numero', 'complemento', 'bairro', 'cep']) {
                                const el = document.getElementById('nfse-end-' + campo);
                                if (el && e[campo]) el.value = e[campo];
                            }
                        }
                        if (r.matriz_sugerida) {
                            const b = document.createElement('button');
                            b.type = 'button';
                            b.className = 'text-sm underline mt-1';
                            b.textContent = 'Usar a matriz (' + r.matriz_sugerida + ')';
                            b.onclick = () => { doc.value = r.matriz_sugerida; window.nfseConferir(); };
                            saida.appendChild(b);
                        }
                    } catch (e) {
                        saida.textContent = 'Não deu para conferir agora. Confira o documento antes de emitir.';
                    }
                };
            </script>
        @endif
    </div>
</div>
