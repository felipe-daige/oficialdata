@php
    $motivosPausa = [
        'saldo' => 'Sem saldo para continuar',
        'falhas' => 'Pausado após falhas seguidas',
        'manual' => 'Pausado por você',
        \App\Models\MonitoramentoAssinatura::MOTIVO_DOWNGRADE => 'Pausado após mudança de plano',
    ];
@endphp

<section id="painel-monitorados" class="bg-white rounded border border-gray-300 overflow-hidden" aria-labelledby="titulo-carteira-monitorada">
    <div class="border-b border-gray-200 px-4 py-4 sm:px-5">
        <div class="flex flex-col gap-3 sm:flex-row sm:items-start sm:justify-between">
            <div>
                <p class="text-[11px] font-semibold uppercase tracking-widest" style="color: var(--ui-action)">Sua cobertura</p>
                <h2 id="titulo-carteira-monitorada" class="mt-1 text-base font-bold text-gray-900">Quem e o que está sendo acompanhado</h2>
                <p class="mt-1 max-w-2xl text-xs leading-relaxed text-gray-500">
                    Cada ficha mostra as consultas que repetimos, a última leitura e quando a próxima verificação acontecerá.
                </p>
            </div>
            @if($custoMes > 0)
                <div class="shrink-0 rounded border border-gray-200 px-3 py-2 text-left sm:text-right">
                    <span class="block text-[10px] uppercase tracking-wide text-gray-400">Estimativa da carteira ativa</span>
                    <span class="mt-0.5 block text-sm font-bold text-gray-900">{{ \App\Support\Dinheiro::brl($custoMes) }} <span class="text-xs font-normal text-gray-500">por mês</span></span>
                </div>
            @endif
        </div>
    </div>

    @if($assinaturas->isEmpty())
        <div class="px-5 py-10 text-center">
            <p class="text-sm font-semibold text-gray-800">Sua carteira monitorada aparecerá aqui</p>
            <p class="mx-auto mt-1 max-w-md text-xs leading-relaxed text-gray-500">Comece por uma consulta, escolha a frequência e nós mostraremos nesta tela exatamente quais fontes serão acompanhadas.</p>
            <a href="/app/consultas" data-link class="auth-control mt-4 inline-flex items-center justify-center gap-2 rounded px-4 text-sm font-medium text-white hover:opacity-90" style="background-color: var(--ui-action)">
                Escolher o primeiro monitoramento
            </a>
        </div>
    @else
        @if($assinaturas->count() >= 5)
            <div class="flex flex-wrap items-center gap-2 border-b border-gray-200 px-4 py-3 sm:px-5" data-mon-filtros>
                @php
                    $_chips = [
                        ['k' => 'todos', 'rotulo' => 'Todos', 'n' => $assinaturas->count()],
                        ['k' => 'piorou', 'rotulo' => 'Com mudança', 'n' => $nPiorou],
                        ['k' => 'ativo', 'rotulo' => 'Em dia', 'n' => $nAtivos - $nPiorou],
                        ['k' => 'pausado', 'rotulo' => 'Pausados', 'n' => $nPausados],
                    ];
                @endphp
                @foreach($_chips as $_c)
                    @continue($_c['k'] !== 'todos' && $_c['n'] === 0)
                    <button type="button" data-mon-chip="{{ $_c['k'] }}"
                        class="inline-flex min-h-10 items-center gap-1.5 rounded border px-3 text-xs font-medium transition {{ $_c['k'] === 'todos' ? 'text-blue-700' : 'border-gray-300 bg-white text-gray-600 hover:bg-gray-50' }}"
                        @if($_c['k'] === 'todos') style="background-color: var(--ui-tint-action-bg); border-color: var(--ui-tint-action-border)" @endif>
                        {{ $_c['rotulo'] }}
                        <span class="text-[10px] opacity-70">{{ $_c['n'] }}</span>
                    </button>
                @endforeach
                <div class="relative w-full sm:ml-auto sm:w-64">
                    <svg class="pointer-events-none absolute left-3 top-1/2 h-4 w-4 -translate-y-1/2 text-gray-400" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M21 21l-4.35-4.35M17 11a6 6 0 11-12 0 6 6 0 0112 0z"></path></svg>
                    <input type="search" data-mon-busca placeholder="Buscar nome ou documento" autocomplete="off"
                        class="auth-control w-full rounded border border-gray-300 pl-9 pr-3 text-sm text-gray-700 focus:border-gray-500 focus:outline-none">
                </div>
            </div>
            <p data-mon-vazio hidden class="px-5 py-10 text-center text-sm text-gray-500">Nenhum monitoramento corresponde a essa busca.</p>
        @endif

        <div class="divide-y divide-gray-200" data-mon-lista>
            @foreach($assinaturas as $a)
                @php
                    $situacao = strtolower((string) ($a['ultima']['situacao'] ?? ''));
                    $piorou = ($a['urgencia'] ?? 3) === 0;
                    $ativo = $a['status'] === 'ativo';
                    $proximaDias = $a['proxima_dias'] ?? null;
                    $filtro = $piorou ? 'piorou' : ($ativo ? 'ativo' : 'pausado');
                    $chaveBusca = mb_strtolower($a['alvo_nome'].' '.($a['alvo_doc'] ?? '').' '.implode(' ', $a['fontes'] ?? []));
                    $statusLabel = $piorou
                        ? 'Mudança encontrada'
                        : ($ativo ? (!empty($a['aguardando_ciclo']) ? 'Aguardando próximo ciclo' : 'Monitoramento em dia') : ($motivosPausa[$a['pausada_motivo'] ?? ''] ?? 'Monitoramento pausado'));
                    $statusCor = $piorou ? '#b91c1c' : ($ativo && empty($a['aguardando_ciclo']) ? '#047857' : '#b45309');
                    $statusFundo = $piorou ? '#fef2f2' : ($ativo && empty($a['aguardando_ciclo']) ? '#ecfdf5' : '#fffbeb');
                    $statusBorda = $piorou ? '#fecaca' : ($ativo && empty($a['aguardando_ciclo']) ? '#a7f3d0' : '#fde68a');
                @endphp
                <article class="px-4 py-5 sm:px-5" data-mon-item data-mon-estado="{{ $filtro }}" data-mon-chave="{{ $chaveBusca }}" data-monitoramento-ficha="{{ $a['id'] }}">
                    <div class="flex items-start justify-between gap-3">
                        <div class="min-w-0">
                            <div class="flex flex-wrap items-center gap-2">
                                <h3 class="text-sm font-bold leading-snug text-gray-900">{{ $a['alvo_nome'] }}</h3>
                                @if($a['alvo_tipo'] === 'grupo')
                                    <span class="inline-flex rounded px-1.5 py-0.5 text-[10px] font-medium text-white" style="background-color: #6366f1">Grupo</span>
                                @endif
                            </div>
                            <p class="mt-1 text-xs text-gray-500">
                                @if($a['alvo_tipo'] === 'grupo')
                                    {{ $a['membros'] }} {{ $a['membros'] === 1 ? 'membro acompanhado' : 'membros acompanhados' }}
                                @else
                                    <span class="font-mono">{{ $a['alvo_doc'] ?: 'Documento não informado' }}</span>
                                    <span class="text-gray-300"> · </span>{{ $a['alvo_tipo'] === 'cliente' ? 'Cliente' : 'Participante' }}
                                @endif
                            </p>
                        </div>
                        <div class="flex shrink-0 items-start gap-2">
                            <div class="inline-flex items-center gap-2 rounded border px-2.5 py-1.5 text-xs font-semibold" style="color: {{ $statusCor }}; background-color: {{ $statusFundo }}; border-color: {{ $statusBorda }}">
                                <span class="h-1.5 w-1.5 rounded-full" style="background-color: {{ $statusCor }}"></span>
                                <span class="hidden sm:inline">{{ $statusLabel }}</span>
                                <span class="sm:hidden">{{ $ativo && !$piorou ? 'Em dia' : $statusLabel }}</span>
                            </div>
                                <x-acoes-menu trigger="kebab" label="Gerenciar monitoramento de {{ $a['alvo_nome'] }}">
                                    @if($a['ultima'] && $a['ultima']['lote_id'])
                                        <a href="{{ route('app.consulta.lote.show', ['id' => $a['ultima']['lote_id']]) }}" data-link data-acoes-item role="menuitem" class="flex w-full items-center gap-2 whitespace-nowrap px-3 py-2 text-left text-[13px] text-gray-700 hover:bg-gray-50">Ver último resultado</a>
                                    @endif
                                    @if($ativo)
                                        <button type="button" data-acoes-item role="menuitem" onclick="painelAcao('{{ route('app.monitoramento.assinatura.pausar', ['id' => $a['id']]) }}', 'POST')" class="flex w-full items-center gap-2 whitespace-nowrap px-3 py-2 text-left text-[13px] text-gray-700 hover:bg-gray-50">Pausar acompanhamento</button>
                                    @else
                                        <button type="button" data-acoes-item role="menuitem" onclick="painelAcao('{{ route('app.monitoramento.assinatura.reativar', ['id' => $a['id']]) }}', 'POST')" class="flex w-full items-center gap-2 whitespace-nowrap px-3 py-2 text-left text-[13px] hover:bg-gray-50" style="color: var(--ui-tint-green-text)">Reativar acompanhamento</button>
                                    @endif
                                    <button type="button" data-acoes-item role="menuitem" onclick="if(confirm('Cancelar este monitoramento?')) painelAcao('{{ route('app.monitoramento.assinatura.cancelar', ['id' => $a['id']]) }}', 'DELETE')" class="flex w-full items-center gap-2 whitespace-nowrap px-3 py-2 text-left text-[13px] hover:bg-red-50" style="color: var(--ui-tint-red-text)">Cancelar monitoramento</button>
                                </x-acoes-menu>
                        </div>
                    </div>

                    <div class="mt-4 grid gap-4 xl:grid-cols-[minmax(20rem,1.7fr)_minmax(16rem,1fr)] xl:gap-6">
                        <div class="min-w-0 rounded border border-gray-200 p-3" style="background-color: var(--ui-surface-muted)">
                            <div class="flex items-center justify-between gap-3">
                                <p class="text-xs font-semibold text-gray-800">O que verificamos</p>
                                <span class="shrink-0 text-[11px] text-gray-500">{{ $a['fontes_total'] }} {{ $a['fontes_total'] === 1 ? 'item' : 'itens' }}</span>
                            </div>
                            @if(!empty($a['fontes']))
                                <ul class="mt-2 grid gap-1.5 sm:grid-cols-2" aria-label="Itens monitorados de {{ $a['alvo_nome'] }}">
                                    @foreach($a['fontes'] as $fonte)
                                        <li class="flex items-start gap-2 text-xs leading-snug text-gray-700">
                                            <svg class="mt-0.5 h-3.5 w-3.5 shrink-0" fill="none" stroke="#047857" stroke-width="2.25" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7"></path></svg>
                                            <span>{{ $fonte }}</span>
                                        </li>
                                    @endforeach
                                </ul>
                            @else
                                <p class="mt-2 text-xs text-gray-500">A cobertura deste plano não foi informada. Revise o plano antes do próximo ciclo.</p>
                            @endif
                            @if(!empty($a['fontes_pausadas']))
                                <p class="mt-3 rounded border px-2.5 py-2 text-[11px] leading-relaxed" style="color: var(--ui-tint-amber-text); background-color: var(--ui-tint-amber-bg); border-color: var(--ui-tint-amber-border)">
                                    Temporariamente fora do próximo ciclo: {{ implode(', ', $a['fontes_pausadas']) }}. Atualize a finalidade declarada para retomar.
                                </p>
                            @endif
                        </div>

                        <div class="min-w-0">
                            <dl class="grid grid-cols-2 gap-x-4 gap-y-3">
                                <div>
                                    <dt class="text-[10px] uppercase tracking-wide text-gray-400">Frequência</dt>
                                    <dd class="mt-0.5 text-xs font-semibold text-gray-800">{{ $a['frequencia_label'] }}</dd>
                                </div>
                                <div>
                                    <dt class="text-[10px] uppercase tracking-wide text-gray-400">Por verificação</dt>
                                    <dd class="mt-0.5 text-xs font-semibold text-gray-800">{{ \App\Support\Dinheiro::brl($a['custo_ciclo']) }}</dd>
                                </div>
                                <div>
                                    <dt class="text-[10px] uppercase tracking-wide text-gray-400">Última verificação</dt>
                                    <dd class="mt-0.5 text-xs text-gray-700">
                                        @if($a['ultima'])
                                            {{ $faz($a['ultima']['dias']) }} <span class="block font-mono text-[10px] text-gray-400">{{ $a['ultima']['data'] }}</span>
                                        @else
                                            Ainda não realizada
                                        @endif
                                    </dd>
                                </div>
                                <div>
                                    <dt class="text-[10px] uppercase tracking-wide text-gray-400">Próxima verificação</dt>
                                    <dd class="mt-0.5 text-xs font-semibold" @if($ativo && $proximaDias !== null && $proximaDias < 0) style="color: var(--ui-tint-amber-text)" @endif>
                                        @if($ativo && $proximaDias !== null)
                                            {{ $emDias($proximaDias) }} <span class="block font-mono text-[10px] font-normal text-gray-400">{{ $a['proxima_em'] }}</span>
                                        @else
                                            <span class="font-normal text-gray-500">Aguardando reativação</span>
                                        @endif
                                    </dd>
                                </div>
                            </dl>
                            <p class="mt-3 border-t border-gray-200 pt-3 text-[11px] leading-relaxed text-gray-500">
                                @if($piorou)
                                    Encontramos uma mudança em relação à verificação anterior. Abra o resultado para entender o que mudou.
                                @elseif(!$ativo)
                                    Enquanto estiver pausado, este alvo não será consultado e não poderá gerar novos alertas.
                                @elseif(!$a['ultima'])
                                    A primeira leitura criará a referência usada para comparar as próximas verificações.
                                @else
                                    Compararemos a próxima leitura com esta e avisaremos se algum resultado mudar.
                                @endif
                            </p>
                            @if($a['ultima'] && $a['ultima']['lote_id'])
                                <a href="{{ route('app.consulta.lote.show', ['id' => $a['ultima']['lote_id']]) }}" data-link class="auth-control mt-3 flex w-full items-center justify-center gap-2 rounded border border-gray-300 bg-white px-3 text-xs font-medium text-gray-700 hover:bg-gray-50 sm:w-fit">
                                    Ver última verificação
                                </a>
                            @endif
                        </div>
                    </div>
                </article>
            @endforeach
        </div>
    @endif
</section>
