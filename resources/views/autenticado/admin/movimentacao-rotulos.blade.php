{{-- Admin — triagem dos rótulos de movimentação processual.
     docs/produtos/monitoramento-processos/filtro-movimentacoes.md --}}
@php
    $rotulos = $rotulos ?? collect();
    $pendentes = $pendentes ?? 0;
    $tiers = $tiers ?? [];

    // Cores inline: Tailwind v4 compila cor para oklch() e badge não renderiza em todo browser.
    $badge = [
        'CRITICO' => ['#b45309', 'Crítico'],
        'RELEVANTE' => ['#1d4ed8', 'Relevante'],
        'RUIDO' => ['#6b7280', 'Ruído'],
    ];

    // O exemplo serve para RECONHECER o tipo de ato, não para identificar a parte. Desde
    // 2026-08-15 ele já é gravado mascarado (`MovimentacaoRotulo::mascararDocumentos`); isto aqui
    // é a mesma regra, aplicada de novo na leitura para cobrir linha antiga que tenha escapado.
    $semDocumentos = fn (?string $t) => \App\Models\MovimentacaoRotulo::mascararDocumentos($t);
@endphp

<div class="min-h-screen bg-gray-100">
    <div class="admin-page w-full px-4 sm:px-6 lg:px-8 py-4 sm:py-8" id="rotulos-page">

        <div class="mb-4 sm:mb-6">
            <h1 class="text-lg sm:text-xl font-bold text-gray-900 uppercase tracking-wide">
                Admin — Rótulos de Movimentação
            </h1>
            <p class="text-xs text-gray-500 mt-0.5">
                Define o que vira alerta no monitoramento de processos. Rótulo desconhecido notifica
                por padrão e espera classificação aqui — nunca fica em silêncio.
            </p>
        </div>

        @include('autenticado.admin.partials.nav', ['tab' => 'movimentacao-rotulos'])

        {{-- Explicação do mecanismo. Sem ela, o operador não sabe o que está decidindo: a tela
             mostra frases soltas de tribunal e três níveis sem contexto. --}}
        <div class="bg-white rounded border border-gray-300 overflow-hidden mb-4">
            <div class="bg-gray-50 px-3 py-2 text-[11px] font-bold uppercase tracking-wide text-gray-600">
                Como funciona
            </div>

            <div class="p-3 sm:p-4 text-[13px] text-gray-700 space-y-3">
                <p>
                    Toda movimentação que chega de um tribunal é classificada em um de três níveis.
                    O nível decide <strong>se e como o cliente é avisado</strong>:
                </p>

                <div class="grid gap-2 sm:grid-cols-3">
                    <div class="rounded border border-gray-200 p-2.5">
                        <span class="inline-flex items-center rounded px-1.5 py-0.5 text-[9px] font-bold uppercase tracking-wide text-white"
                              style="background-color:#b45309">Crítico</span>
                        <p class="mt-1.5 text-[12px] text-gray-600">
                            Gera prazo ou encerra fase — publicação, decisão, despacho, sentença,
                            trânsito em julgado. <strong>E-mail no mesmo dia.</strong>
                        </p>
                    </div>

                    <div class="rounded border border-gray-200 p-2.5">
                        <span class="inline-flex items-center rounded px-1.5 py-0.5 text-[9px] font-bold uppercase tracking-wide text-white"
                              style="background-color:#1d4ed8">Relevante</span>
                        <p class="mt-1.5 text-[12px] text-gray-600">
                            Informa sem exigir ação imediata — petição juntada, conclusos,
                            arquivamento provisório. <strong>Entra no resumo</strong>, não acorda.
                        </p>
                    </div>

                    <div class="rounded border border-gray-200 p-2.5">
                        <span class="inline-flex items-center rounded px-1.5 py-0.5 text-[9px] font-bold uppercase tracking-wide text-white"
                              style="background-color:#6b7280">Ruído</span>
                        <p class="mt-1.5 text-[12px] text-gray-600">
                            Burocracia interna do cartório — redistribuição, remessa, alteração de
                            feriado. <strong>Nunca notifica</strong>; fica só na timeline.
                        </p>
                    </div>
                </div>

                <p>
                    <strong>Por que esta fila existe:</strong> cada tribunal escreve as
                    movimentações do seu jeito. O sistema já conhece o vocabulário do TJSP, mas
                    tribunal novo traz frases inéditas. Quando isso acontece, a frase é tratada
                    como <strong>Relevante</strong> e o cliente <em>é avisado</em> — errar avisando
                    demais é recuperável, errar calando custa um prazo. A frase então aparece aqui
                    para você dar o nível certo.
                </p>

                <p class="text-[12px] text-gray-500">
                    A decisão vale imediatamente e também <strong>corrige as movimentações
                    anteriores</strong> que usaram aquela frase. Nada disso exige publicação de
                    código.
                </p>
            </div>
        </div>

        @if($pendentes > 0)
            <div class="bg-white rounded border border-gray-300 border-l-4 mb-4 p-3 text-sm text-gray-700"
                 style="border-left-color: var(--ui-tint-amber-text)">
                <strong>{{ $pendentes }}</strong>
                {{ $pendentes === 1 ? 'frase aguarda' : 'frases aguardam' }} classificação.
                Enquanto isso {{ $pendentes === 1 ? 'ela notifica' : 'elas notificam' }} como Relevante.
            </div>
        @endif

        @if($rotulos->isEmpty())
            <div class="bg-white rounded border border-gray-300 p-8 text-center">
                <p class="text-sm font-semibold text-gray-900">Nada na fila</p>
                <p class="text-xs text-gray-500 mt-1 max-w-lg mx-auto">
                    Frases aparecem aqui quando uma movimentação não casa com nenhum padrão
                    conhecido — normalmente ao ligar um tribunal novo.
                </p>
            </div>
        @else
            <div class="bg-white rounded border border-gray-300 overflow-hidden mb-4">
                <div class="bg-gray-50 px-3 py-2 text-[11px] font-bold uppercase tracking-wide text-gray-600">
                    Fila de classificação
                </div>

                <table class="w-full text-[13px] tabela-cards">
                    <thead class="bg-gray-50 text-[10px] uppercase tracking-wide text-gray-500">
                        <tr>
                            <th class="text-left px-3 py-2">Frase da movimentação</th>
                            <th class="text-right px-3 py-2 w-24">Ocorrências</th>
                            <th class="text-left px-3 py-2 w-28">Situação</th>
                            <th class="text-left px-3 py-2 w-72">Nível</th>
                        </tr>
                    </thead>

                    <tbody class="divide-y divide-gray-100">
                        @foreach($rotulos as $r)
                            <tr class="hover:bg-gray-50" data-rotulo-linha="{{ $r->rotulo }}">
                                <td class="px-3 py-2.5 max-w-md" data-label="Frase">
                                    <span class="font-semibold text-gray-900 break-words">{{ $r->rotulo }}</span>
                                    @if($r->exemplo_texto)
                                        {{-- O exemplo é o que permite decidir: a frase-rótulo
                                             sozinha raramente diz se o ato gera prazo. --}}
                                        <span class="block text-[11px] text-gray-500 mt-0.5 break-words">
                                            {{ \Illuminate\Support\Str::limit($semDocumentos($r->exemplo_texto), 200) }}
                                        </span>
                                    @endif
                                </td>

                                <td class="px-3 py-2.5 text-right text-gray-700" data-label="Ocorrências">
                                    {{ $r->visto_count }}
                                    @if($r->primeiro_visto_em)
                                        <span class="block text-[10px] text-gray-400">
                                            desde {{ $r->primeiro_visto_em->format('d/m/Y') }}
                                        </span>
                                    @endif
                                </td>

                                <td class="px-3 py-2.5" data-label="Situação">
                                    @if($r->origem === 'desconhecido')
                                        <span class="inline-flex items-center rounded px-1.5 py-0.5 text-[9px] font-bold uppercase tracking-wide text-white"
                                              style="background-color:#b45309">Aguardando</span>
                                        <span class="mt-1 block text-[10px] text-gray-500">Notificando como Relevante</span>
                                    @else
                                        <span class="inline-flex items-center rounded px-1.5 py-0.5 text-[9px] font-bold uppercase tracking-wide text-white"
                                              style="background-color:#047857">Classificada</span>
                                        <span class="mt-1 block text-[10px] text-gray-500">Decisão do operador</span>
                                    @endif
                                </td>

                                <td class="px-3 py-2.5" data-label="Nível">
                                    <div class="flex items-center gap-2 flex-wrap">
                                        <span class="inline-flex items-center rounded px-1.5 py-0.5 text-[9px] font-bold uppercase tracking-wide text-white"
                                              style="background-color: {{ $badge[$r->tier][0] ?? '#6b7280' }}">
                                            {{ $badge[$r->tier][1] ?? $r->tier }}
                                        </span>

                                        <select data-classificar="{{ $r->rotulo }}"
                                                class="px-2 py-1 text-[12px] border border-gray-300 rounded bg-white">
                                            @foreach($tiers as $valor => $label)
                                                <option value="{{ $valor }}" @selected($r->tier === $valor)>{{ $label }}</option>
                                            @endforeach
                                        </select>

                                        @if($r->origem === 'triagem')
                                            <button type="button" data-resetar="{{ $r->rotulo }}"
                                                    class="text-[11px] text-gray-500 hover:text-gray-800 underline">
                                                Voltar ao padrão
                                            </button>
                                        @endif

                                        <span data-feedback class="text-[11px] font-semibold hidden"
                                              style="color:var(--ui-tint-green-text)"></span>
                                    </div>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>

            <p class="text-[11px] text-gray-500">
                Mostrando até 300 frases, as pendentes primeiro. "Voltar ao padrão" descarta sua
                decisão e devolve a frase à classificação automática do sistema.
            </p>
        @endif
    </div>
</div>

<script>
    (function () {
        var page = document.getElementById('rotulos-page');
        if (!page || page.dataset.bound === '1') return;
        page.dataset.bound = '1';

        function csrf() {
            return document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';
        }

        function post(url, body) {
            return fetch(url, {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': csrf(),
                    'X-Requested-With': 'XMLHttpRequest',
                    Accept: 'application/json',
                },
                body: JSON.stringify(body),
            }).then(function (r) { return r.json(); });
        }

        var CORES = { CRITICO: '#b45309', RELEVANTE: '#1d4ed8', RUIDO: '#6b7280' };
        var NOMES = { CRITICO: 'Crítico', RELEVANTE: 'Relevante', RUIDO: 'Ruído' };

        function pintarBadge(linha, tier) {
            var b = linha.querySelector('td[data-label="Nível"] span');
            if (!b) return;
            b.style.backgroundColor = CORES[tier] || '#6b7280';
            b.textContent = NOMES[tier] || tier;
        }

        function feedback(linha, texto) {
            var el = linha.querySelector('[data-feedback]');
            if (!el) return;
            el.textContent = texto;
            el.classList.remove('hidden');
            setTimeout(function () { el.classList.add('hidden'); }, 4000);
        }

        page.addEventListener('change', function (e) {
            var sel = e.target.closest('[data-classificar]');
            if (!sel) return;

            var linha = sel.closest('[data-rotulo-linha]');
            post('/app/admin/movimentacao-rotulos/classificar', {
                rotulo: sel.dataset.classificar,
                tier: sel.value,
            }).then(function (d) {
                if (!d.ok) return;
                pintarBadge(linha, sel.value);
                feedback(linha, d.reclassificadas > 0
                    ? 'Salvo · ' + d.reclassificadas + ' movimentaç' + (d.reclassificadas === 1 ? 'ão corrigida' : 'ões corrigidas')
                    : 'Salvo');
            });
        });

        page.addEventListener('click', function (e) {
            var btn = e.target.closest('[data-resetar]');
            if (!btn) return;

            var linha = btn.closest('[data-rotulo-linha]');
            post('/app/admin/movimentacao-rotulos/resetar', { rotulo: btn.dataset.resetar })
                .then(function (d) {
                    if (!d.ok) return;
                    var sel = linha.querySelector('[data-classificar]');
                    if (sel) sel.value = d.tier;
                    pintarBadge(linha, d.tier);
                    feedback(linha, 'Voltou ao padrão');
                });
        });
    })();
</script>
