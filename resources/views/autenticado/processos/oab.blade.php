@php
    /**
     * Monitoramento por OAB — docs/produtos/monitoramento-processos/djen-monitoramento-por-oab.md §F3.
     *
     * A promessa é "nenhuma intimação perdida", NUNCA "todos os seus processos": a busca por OAB
     * nos tribunais não garante a carteira inteira (teto de 1.000, procurador de PJ fora da lista,
     * tribunal sem busca por OAB). A frase de promessa e a cobertura por estado são conteúdo.
     */
    $oabs = $oabs ?? collect();
    $intimacoes = $intimacoes ?? collect();
    $carteira = $carteira ?? collect();
    $cobertura = $cobertura ?? [];
    $ufs = $ufs ?? [];
@endphp

<div class="min-h-screen bg-gray-100">
<div class="w-full px-4 sm:px-6 lg:px-8 py-4 sm:py-8">

    <div class="rounded overflow-hidden mb-4">
        <div class="px-4 py-3" style="background-color: var(--ui-action)">
            <h1 class="text-lg sm:text-xl font-bold text-white">Monitoramento por OAB</h1>
            <p class="text-sm max-w-3xl mt-0.5" style="color: #bfd4ec">
                Toda intimação publicada no DJEN para as OABs abaixo, em qualquer tribunal, no mesmo dia.
                A lista de processos mostra o que encontramos &mdash; não garante todos.
            </p>
        </div>
    </div>

    {{-- ═══ Adicionar OAB ═══ --}}
    <div class="bg-white rounded border border-gray-300 p-4 mb-4">
        <label for="oab-nova" class="block text-sm font-semibold text-gray-900 mb-1">Adicionar OAB</label>
        <div class="flex flex-wrap gap-2 items-center">
            <input id="oab-nova" type="text" placeholder="SP 117.177" autocomplete="off"
                   class="border border-gray-300 rounded px-3 py-2 text-sm w-48"
                   onkeydown="if(event.key==='Enter'){event.preventDefault();oabAdicionar();}">
            <button type="button" onclick="oabAdicionar()" class="px-4 py-2 rounded text-sm font-semibold text-white"
                    style="background-color: var(--ui-action)">Adicionar</button>
            <span id="oab-erro" class="text-sm" style="color:#b91c1c"></span>
        </div>
        <p class="text-xs text-gray-500 mt-2">
            Pode ser a sua, a da equipe ou a de outro advogado. Cadastre também as inscrições suplementares.
            O histórico do DJEN é carregado em segundo plano &mdash; numa OAB grande, leva alguns minutos.
        </p>
    </div>

    {{-- ═══ Minhas OABs ═══ --}}
    <div class="bg-white rounded border border-gray-300 overflow-hidden mb-4">
        <div class="bg-gray-50 px-4 py-2 border-b border-gray-200 flex items-center justify-between">
            <span class="text-base font-semibold text-gray-900">Minhas OABs</span>
            <span class="text-sm font-semibold text-gray-500 bg-gray-200 px-2 py-0.5 rounded">{{ $oabs->count() }}</span>
        </div>
        @forelse($oabs as $o)
            <div class="px-4 py-3 border-b border-gray-100" data-oab="{{ $o->id }}">
                <div class="flex flex-wrap items-start justify-between gap-2">
                    <div>
                        <div class="text-base font-bold text-gray-900">{{ $o->uf }} {{ $o->numero }}</div>
                        <div class="text-sm text-gray-600">{{ $o->titular_nome ?? 'buscando o titular no DJEN…' }}</div>
                        <div class="text-xs text-gray-500 mt-0.5">
                            {{ $o->processos_count }} processos ·
                            {{ $o->backfill_concluido_em ? 'histórico carregado' : 'carregando histórico…' }}
                            @if($o->ultima_varredura_em) · última varredura {{ $o->ultima_varredura_em->timezone('America/Sao_Paulo')->format('d/m H:i') }} @endif
                        </div>
                    </div>
                    <button type="button" onclick="oabRemover({{ $o->id }})" class="text-sm text-gray-500 hover:text-red-700">Remover</button>
                </div>
                <div class="mt-2">
                    <div class="text-xs font-semibold text-gray-700 mb-1">
                        Estados onde buscar a carteira nos tribunais
                        @if(!empty($o->estados_sugeridos)) <span class="font-normal text-gray-500">&mdash; sugeridos pelas suas intimações</span> @endif
                    </div>
                    <div class="flex flex-wrap gap-1">
                        @foreach($ufs as $uf)
                            @php
                                $marcado = in_array($uf, $o->estados ?? [], true);
                                $sugerido = in_array($uf, $o->estados_sugeridos ?? [], true);
                            @endphp
                            <label class="inline-flex items-center gap-1 text-xs px-1.5 py-0.5 rounded border border-gray-200"
                                   style="background-color: {{ $sugerido ? '#e0f2fe' : '#ffffff' }}">
                                <input type="checkbox" value="{{ $uf }}" @checked($marcado) class="oab-estado-{{ $o->id }}"> {{ $uf }}
                            </label>
                        @endforeach
                    </div>
                    <button type="button" onclick="oabSalvarEstados({{ $o->id }})" class="mt-2 px-3 py-1 rounded text-xs font-semibold text-white"
                            style="background-color: var(--ui-action)">Salvar estados e buscar carteira</button>
                </div>
            </div>
        @empty
            <div class="px-4 py-10 text-center text-sm text-gray-500">Nenhuma OAB cadastrada ainda.</div>
        @endforelse
    </div>

    @if(!empty($cobertura))
        {{-- ═══ Cobertura por estado — lida da lista MEDIDA (`aceitaBuscaPorOab`), nunca de texto à mão ═══ --}}
        <div class="bg-white rounded border border-gray-300 p-4 mb-4">
            <div class="text-sm font-semibold text-gray-900 mb-2">Cobertura da carteira por estado</div>
            <div class="flex flex-wrap gap-2">
                @foreach($cobertura as $uf => $nivel)
                    <span class="text-xs px-2 py-1 rounded" style="background-color: {{ $nivel === 'completa' ? '#dcfce7' : '#fef3c7' }}">
                        {{ $uf }} · {{ $nivel === 'completa' ? 'carteira pelo tribunal' : 'só intimações' }}
                    </span>
                @endforeach
                <span class="text-xs px-2 py-1 rounded" style="background-color: #fee2e2">STF · fora do DJEN</span>
            </div>
            <p class="text-xs text-gray-500 mt-2">
                Intimações chegam de todos os tribunais do país. "Só intimações" quer dizer que, nesse estado, o
                processo aparece quando tiver a primeira publicação.
            </p>
        </div>
    @endif

    <div class="grid grid-cols-1 lg:grid-cols-2 gap-4 items-start">

        {{-- ═══ Intimações ═══ --}}
        <div class="bg-white rounded border border-gray-300 overflow-hidden">
            <div class="bg-gray-50 px-4 py-2 border-b border-gray-200 text-base font-semibold text-gray-900">Intimações e publicações</div>
            @forelse($intimacoes as $c)
                <div class="px-4 py-3 border-b border-gray-100 text-sm {{ $c->status === 'C' ? 'opacity-60' : '' }}">
                    <div class="flex flex-wrap items-center gap-2">
                        <span class="font-semibold text-gray-900">{{ $c->data_disponibilizacao?->format('d/m/Y') }}</span>
                        <span class="text-xs px-1.5 py-0.5 rounded" style="background-color: {{ $c->tipo === 'Intimação' ? '#fee2e2' : '#e5e7eb' }}">{{ $c->tipo }}</span>
                        <span class="text-xs text-gray-600">{{ $c->sigla_tribunal }}</span>
                        @if($c->status === 'C')
                            <span class="text-xs px-1.5 py-0.5 rounded" style="background-color:#e5e7eb">cancelada{{ $c->motivo_cancelamento ? ': '.$c->motivo_cancelamento : '' }}</span>
                        @endif
                    </div>
                    <div class="text-xs text-gray-600 mt-0.5">{{ $c->orgao }}</div>
                    @if($c->processo)
                        <a href="/app/processos/{{ $c->processo_id }}" data-link class="text-sm font-mono" style="color: var(--ui-action)">{{ $c->processo->numero_formatado }}</a>
                    @endif
                    <p class="text-sm text-gray-800 mt-1 {{ $c->status === 'C' ? 'line-through' : '' }}">{{ \Illuminate\Support\Str::limit($c->texto, 300) }}</p>
                    <div class="text-xs text-gray-500 mt-1">
                        Prazo: a conferir
                        @if($c->link) · <a href="{{ $c->link }}" target="_blank" rel="noopener" class="underline">ver no tribunal</a> @endif
                    </div>
                </div>
            @empty
                <div class="px-4 py-10 text-center text-sm text-gray-500">Nenhuma publicação ainda.</div>
            @endforelse
        </div>

        {{-- ═══ Carteira ═══ --}}
        <div class="bg-white rounded border border-gray-300 overflow-hidden">
            <div class="bg-gray-50 px-4 py-2 border-b border-gray-200 flex items-center justify-between">
                <span class="text-base font-semibold text-gray-900">Processos encontrados</span>
                <span class="text-sm font-semibold text-gray-500 bg-gray-200 px-2 py-0.5 rounded">{{ $carteira->count() }}</span>
            </div>
            @forelse($carteira as $p)
                <div class="px-4 py-2 border-b border-gray-100 flex flex-wrap items-center justify-between gap-2 text-sm">
                    <div>
                        <a href="/app/processos/{{ $p->id }}" data-link class="font-mono" style="color: var(--ui-action)">{{ $p->numero_formatado }}</a>
                        <span class="text-xs text-gray-600 ml-1">{{ $p->tribunal ? \App\Support\Monitoramento\TribunalCnj::sigla($p->tribunal) : '' }}{{ $p->grau ? ' · '.$p->grau.'º grau' : '' }}</span>
                    </div>
                    @if($p->monitorado)
                        <span class="text-xs px-1.5 py-0.5 rounded" style="background-color:#dcfce7">acompanhado</span>
                    @else
                        <a href="/app/processos/{{ $p->id }}" data-link class="text-xs font-semibold" style="color: var(--ui-action)">Acompanhar completo</a>
                    @endif
                </div>
            @empty
                <div class="px-4 py-10 text-center text-sm text-gray-500">Nenhum processo ainda.</div>
            @endforelse
        </div>
    </div>
</div>
</div>

<script>
    (function () {
        const token = () => document.querySelector('meta[name="csrf-token"]')?.content || '';
        const recarregar = () => typeof window.navigateTo === 'function' ? window.navigateTo('/app/oab') : location.reload();
        const enviar = (metodo, url, corpo) => fetch(url, {
            method: metodo,
            headers: { 'X-CSRF-TOKEN': token(), 'Accept': 'application/json', 'Content-Type': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
            body: corpo ? JSON.stringify(corpo) : undefined,
        }).then(r => r.json().then(j => ({ ok: r.ok, j })));

        window.oabAdicionar = function () {
            const campo = document.getElementById('oab-nova');
            const erro = document.getElementById('oab-erro');
            erro.textContent = '';
            enviar('POST', '/app/oab', { oab: campo.value }).then(({ ok, j }) => {
                if (ok && j.ok) { recarregar(); } else { erro.textContent = j.erro || 'Não foi possível adicionar.'; }
            }).catch(() => { erro.textContent = 'Falha de conexão. Tente de novo.'; });
        };

        window.oabSalvarEstados = function (id) {
            const estados = Array.from(document.querySelectorAll('.oab-estado-' + id + ':checked')).map(c => c.value);
            enviar('PATCH', '/app/oab/' + id + '/estados', { estados }).then(recarregar);
        };

        window.oabRemover = function (id) {
            if (!confirm('Parar de acompanhar esta OAB? Os processos encontrados continuam no seu acervo.')) return;
            enviar('DELETE', '/app/oab/' + id).then(recarregar);
        };
    })();
</script>
