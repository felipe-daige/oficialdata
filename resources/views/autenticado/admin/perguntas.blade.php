{{-- Admin — Perguntas de negócio e pautas por intenção (catálogo por pergunta, fase 2) --}}
<div class="min-h-screen bg-gray-100">
    <div class="admin-page w-full px-4 sm:px-6 lg:px-8 py-4 sm:py-8">

        <div class="mb-4 sm:mb-6 flex flex-col gap-3 sm:flex-row sm:items-start sm:justify-between" data-admin-intro>
            <div>
                <h1 class="sr-only" data-admin-title>Admin — Perguntas e pautas</h1>
<x-admin.ajuda>
Perguntas de negócio ("tem como pagar?") apontam para as fontes que as respondem; pautas por intenção são listas ordenadas de perguntas. As {{ $totalUniverso }} perguntas do universo incluem as derivadas do catálogo (processos e certidões por tribunal), que não aparecem na tabela abaixo: para corrigir o texto de uma delas, crie uma pergunta com a MESMA chave — a do banco vence a derivada, sem deploy.
</x-admin.ajuda>
            </div>
            <div class="flex gap-2 flex-shrink-0">
                <a data-admin-button="primary" href="/app/admin/perguntas/novo" data-link class="inline-flex items-center justify-center gap-1.5 text-sm transition">Nova pergunta</a>
                <a data-admin-button="primary" href="/app/admin/perguntas/pautas/nova" data-link class="inline-flex items-center justify-center gap-1.5 text-sm transition">Nova pauta</a>
            </div>
        </div>

        @include('autenticado.admin.partials.nav', ['tab' => 'perguntas'])

        @if(session('status'))
            <div class="bg-white rounded border border-gray-300 border-l-4 mb-4 p-3 text-sm text-gray-700" style="border-left-color: var(--ui-tint-green-text)">
                {{ session('status') }}
            </div>
        @endif

        <h2 class="text-base font-bold text-gray-900 mb-2">Pautas</h2>
        <div class="bg-white rounded border border-gray-300 overflow-hidden mb-6">
            <table class="w-full text-sm tabela-cards">
                <thead class="bg-gray-50 text-sm text-gray-500">
                    <tr>
                        <th class="text-left px-3 py-2">Pauta</th>
                        <th class="text-right px-3 py-2">Perguntas</th>
                        <th class="text-center px-3 py-2">Pessoa</th>
                        <th class="text-center px-3 py-2">Ativa</th>
                        <th class="px-3 py-2"></th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100">
                    @forelse($pautas as $p)
                        <tr class="hover:bg-gray-50">
                            <td class="px-3 py-2.5" data-label="Pauta">
                                <span class="font-semibold text-gray-900">{{ $p->rotulo }}</span>
                                <span class="block text-sm text-gray-500">{{ $p->chave }}</span>
                            </td>
                            <td class="px-3 py-2.5 text-right text-gray-700" data-label="Perguntas">{{ $p->perguntas_count }}</td>
                            <td class="px-3 py-2.5 text-center text-gray-700" data-label="Pessoa">{{ $p->tipo_pessoa ?? 'Todas' }}</td>
                            <td class="px-3 py-2.5 text-center" data-label="Ativa">
                                <span class="inline-flex items-center rounded px-2 py-0.5 text-sm font-semibold text-white" style="background-color: {{ $p->ativo ? '#047857' : '#6b7280' }}">{{ $p->ativo ? 'Sim' : 'Não' }}</span>
                            </td>
                            <td class="px-3 py-2.5 text-right" data-label="">
                                <a href="/app/admin/perguntas/pautas/{{ $p->id }}/editar" data-link class="text-sm font-medium text-gray-700 underline hover:text-gray-900">Editar</a>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="5" class="px-3 py-6 text-center text-sm text-gray-500">Nenhuma pauta cadastrada.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        <h2 class="text-base font-bold text-gray-900 mb-2">Perguntas gravadas no banco</h2>
        <div class="bg-white rounded border border-gray-300 overflow-hidden">
            <table class="w-full text-sm tabela-cards">
                <thead class="bg-gray-50 text-sm text-gray-500">
                    <tr>
                        <th class="text-left px-3 py-2">Pergunta</th>
                        <th class="text-left px-3 py-2">Eixo</th>
                        <th class="text-left px-3 py-2">Cobertura</th>
                        <th class="text-right px-3 py-2">Fontes</th>
                        <th class="text-right px-3 py-2">Padrão</th>
                        <th class="text-center px-3 py-2">Ativa</th>
                        <th class="px-3 py-2"></th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100">
                    @forelse($perguntas as $q)
                        <tr class="hover:bg-gray-50">
                            <td class="px-3 py-2.5" data-label="Pergunta">
                                <span class="font-semibold text-gray-900">{{ $q->rotulo }}</span>
                                <span class="block text-sm text-gray-500">{{ $q->chave }}</span>
                            </td>
                            <td class="px-3 py-2.5 text-gray-700" data-label="Eixo">{{ $q->eixo }}</td>
                            <td class="px-3 py-2.5" data-label="Cobertura">
                                @php($_cor = ['nacional' => '#047857', 'por_uf' => '#1d4ed8', 'sem_entrega' => '#b45309', 'fora_do_catalogo' => '#6b7280'][$q->cobertura] ?? '#6b7280')
                                <span class="inline-flex items-center rounded px-2 py-0.5 text-sm font-semibold text-white" style="background-color: {{ $_cor }}">{{ $q->cobertura }}</span>
                            </td>
                            <td class="px-3 py-2.5 text-right text-gray-700" data-label="Fontes">{{ count((array) $q->fontes) }}</td>
                            <td class="px-3 py-2.5 text-right text-gray-700" data-label="Padrão">{{ count((array) $q->padrao) }}</td>
                            <td class="px-3 py-2.5 text-center" data-label="Ativa">
                                <span class="inline-flex items-center rounded px-2 py-0.5 text-sm font-semibold text-white" style="background-color: {{ $q->ativo ? '#047857' : '#6b7280' }}">{{ $q->ativo ? 'Sim' : 'Não' }}</span>
                            </td>
                            <td class="px-3 py-2.5 text-right" data-label="">
                                <a href="/app/admin/perguntas/{{ $q->id }}/editar" data-link class="text-sm font-medium text-gray-700 underline hover:text-gray-900">Editar</a>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="7" class="px-3 py-6 text-center text-sm text-gray-500">Nenhuma pergunta no banco.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        <h2 class="text-base font-bold text-gray-900 mt-6 mb-1">Derivadas do catálogo (sem linha no banco)</h2>
        <p class="text-sm text-gray-500 mb-2">Somente leitura. {{ count($derivadas) }} perguntas montadas a partir dos tribunais e das compostas. "Corrigir esta" abre o formulário já preenchido; ao salvar, a linha do banco sobrescreve a derivada.</p>
        <input type="search" id="filtro-derivadas" placeholder="Buscar por rótulo, chave ou texto" aria-label="Buscar pergunta derivada" autocomplete="off"
               class="mb-2 w-full sm:w-1/3 border border-gray-300 rounded text-sm px-3 py-2 focus:ring-1 focus:ring-gray-400 focus:border-gray-400"
               oninput="var q=this.value.toLowerCase();document.querySelectorAll('#tabela-derivadas tbody tr[data-busca]').forEach(function(r){r.style.display=(q!==''&&r.dataset.busca.indexOf(q)<0)?'none':''})">
        <div class="bg-white rounded border border-gray-300 overflow-hidden">
            <table class="w-full text-sm tabela-cards" id="tabela-derivadas">
                <thead class="bg-gray-50 text-sm text-gray-500">
                    <tr>
                        <th class="text-left px-3 py-2">Pergunta</th>
                        <th class="text-left px-3 py-2">Texto</th>
                        <th class="text-right px-3 py-2">Fontes</th>
                        <th class="px-3 py-2"></th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100">
                    @foreach($derivadas as $d)
                        <tr class="hover:bg-gray-50" data-busca="{{ mb_strtolower($d->rotulo.' '.$d->chave.' '.$d->texto) }}">
                            <td class="px-3 py-2.5" data-label="Pergunta">
                                <span class="font-semibold text-gray-900">{{ $d->rotulo }}</span>
                                <span class="block text-sm text-gray-500">{{ $d->chave }}</span>
                            </td>
                            <td class="px-3 py-2.5 text-gray-700" data-label="Texto">{{ $d->texto }}</td>
                            <td class="px-3 py-2.5 text-right text-gray-700" data-label="Fontes">{{ count($d->fontes) }}</td>
                            <td class="px-3 py-2.5 text-right" data-label="">
                                <a href="/app/admin/perguntas/novo?corrigir={{ urlencode($d->chave) }}" data-link class="text-sm font-medium text-gray-700 underline hover:text-gray-900">Corrigir esta</a>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </div>
</div>
