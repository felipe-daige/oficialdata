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
                <p class="text-base font-semibold" style="color: var(--ui-action)">Sua cobertura</p>
                <h2 id="titulo-carteira-monitorada" class="mt-1 text-base font-bold text-gray-900">Quem e o que está sendo acompanhado</h2>
                <p class="mt-1 max-w-2xl text-sm leading-relaxed text-gray-500">
                    Cada ficha mostra as consultas que repetimos, a última leitura e quando a próxima verificação acontecerá.
                </p>
            </div>
            @if($custoMes > 0)
                <div class="shrink-0 rounded border border-gray-200 px-3 py-2 text-left sm:text-right">
                    <span class="block text-sm text-gray-500">Estimativa da carteira ativa</span>
                    <span class="mt-0.5 block text-sm font-bold text-gray-900"><span data-carteira-custo-mes>{{ \App\Support\Dinheiro::brl($custoMes) }}</span> <span class="text-sm font-normal text-gray-500">por mês</span></span>
                </div>
            @endif
        </div>
    </div>

    @if($fichas->isEmpty())
        <div class="px-5 py-10 text-center">
            <p class="text-sm font-semibold text-gray-800">Sua carteira monitorada aparecerá aqui</p>
            <p class="mx-auto mt-1 max-w-md text-sm leading-relaxed text-gray-500">Comece por uma consulta, escolha a frequência e nós mostraremos nesta tela exatamente quais fontes serão acompanhadas.</p>
            <a href="/app/consultas" data-link class="auth-control mt-4 inline-flex items-center justify-center gap-2 rounded px-4 text-sm font-medium text-white hover:opacity-90" style="background-color: var(--ui-action)">
                Escolher o primeiro monitoramento
            </a>
        </div>
    @else
        @if($fichas->count() >= 5)
            <div class="flex flex-wrap items-center gap-2 border-b border-gray-200 px-4 py-3 sm:px-5" data-mon-filtros>
                @php
                    $_chips = [
                        ['k' => 'todos', 'rotulo' => 'Todos', 'n' => $fichas->count()],
                        ['k' => 'piorou', 'rotulo' => 'Com mudança', 'n' => $nPiorou],
                        ['k' => 'ativo', 'rotulo' => 'Em dia', 'n' => $nAtivos - $nPiorou],
                        ['k' => 'pausado', 'rotulo' => 'Pausados', 'n' => $nPausados],
                    ];
                @endphp
                @foreach($_chips as $_c)
                    @continue($_c['k'] !== 'todos' && $_c['n'] === 0)
                    <button type="button" data-mon-chip="{{ $_c['k'] }}"
                        class="inline-flex min-h-10 items-center gap-1.5 rounded border px-3 text-sm font-medium transition {{ $_c['k'] === 'todos' ? 'text-blue-700' : 'border-gray-300 bg-white text-gray-600 hover:bg-gray-50' }}"
                        @if($_c['k'] === 'todos') style="background-color: var(--ui-tint-action-bg); border-color: var(--ui-tint-action-border)" @endif>
                        {{ $_c['rotulo'] }}
                        <span class="text-sm opacity-70">{{ $_c['n'] }}</span>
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
            @foreach($fichas as $a)
                @php
                    // Renovações de certidão do mesmo alvo: uma ficha, uma linha por certidão.
                    $renovacoes = $a['renovacoes'] ?? null;
                    $nRen = $renovacoes ? count($renovacoes) : 0;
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
                    // O seletor só oferece o que o gate do backend aceitaria. Mostrar "Diária"
                    // numa assinatura cujo plano trava em 7 dias seria vender um 403: a escolha
                    // pareceria disponível até o clique.
                    $freqMinDias = max(1, (int) ($a['frequencia_min_dias'] ?? 1));
                    $opcoesFrequencia = array_filter(
                        \App\Support\FrequenciaMonitoramento::ROTULO_CADENCIA,
                        fn (string $chave) => \App\Support\FrequenciaMonitoramento::DIAS[$chave] >= $freqMinDias,
                        ARRAY_FILTER_USE_KEY,
                    );
                    // Renovação de certidão segue a validade do documento, não uma frequência.
                    $podeTrocarFrequencia = ($a['modo'] ?? 'frequencia') !== 'vencimento' && count($opcoesFrequencia) > 1;
                @endphp
                <article class="px-4 py-5 sm:px-5" data-mon-item data-mon-estado="{{ $filtro }}" data-mon-chave="{{ $chaveBusca }}"
                         data-monitoramento-ficha="{{ $a['id'] }}" data-mon-ativo="{{ $ativo ? '1' : '0' }}" data-mon-custo-mes="{{ $a['custo_mes'] }}"
                         data-freq-url="{{ route('app.monitoramento.assinatura.frequencia', ['id' => $a['id']]) }}" data-freq-atual="{{ $a['frequencia'] }}">
                    <div class="flex items-start justify-between gap-3">
                        <div class="min-w-0">
                            <div class="flex flex-wrap items-center gap-2">
                                <h3 class="text-sm font-bold leading-snug text-gray-900">{{ $a['alvo_nome'] }}</h3>
                                @if($a['alvo_tipo'] === 'grupo')
                                    <span class="inline-flex rounded px-1.5 py-0.5 text-sm font-medium text-white" style="background-color: #6366f1">Grupo</span>
                                @endif
                            </div>
                            <p class="mt-1 text-sm text-gray-500">
                                @if($a['alvo_tipo'] === 'grupo')
                                    {{ $a['membros'] }} {{ $a['membros'] === 1 ? 'membro acompanhado' : 'membros acompanhados' }}
                                @else
                                    <span class="font-mono">{{ $a['alvo_doc'] ?: 'Documento não informado' }}</span>
                                    <span class="text-gray-300"> · </span>{{ $a['alvo_tipo'] === 'cliente' ? 'Cliente' : 'Participante' }}
                                @endif
                            </p>
                        </div>
                        <div class="flex shrink-0 items-start gap-2">
                            <div class="inline-flex items-center gap-2 rounded border px-2.5 py-1.5 text-sm font-semibold" style="color: {{ $statusCor }}; background-color: {{ $statusFundo }}; border-color: {{ $statusBorda }}">
                                <span class="h-1.5 w-1.5 rounded-full" style="background-color: {{ $statusCor }}"></span>
                                <span class="hidden sm:inline">{{ $statusLabel }}</span>
                                <span class="sm:hidden">{{ $ativo && !$piorou ? 'Em dia' : $statusLabel }}</span>
                            </div>
                                <x-acoes-menu trigger="kebab" label="Gerenciar monitoramento de {{ $a['alvo_nome'] }}">
                                    @if($renovacoes)
                                        @php
                                            $_rotas = fn (string $rota, ?string $status = null) => collect($renovacoes)
                                                ->when($status, fn ($c) => $c->where('status', $status))
                                                ->map(fn ($r) => route($rota, ['id' => $r['id']]))->values()->all();
                                            $_todas = $nRen > 1 ? ' todas' : '';
                                        @endphp
                                        @if(collect($renovacoes)->contains('status', 'ativo'))
                                            <button type="button" data-acoes-item role="menuitem" onclick='painelAcaoVarias(@json($_rotas('app.monitoramento.assinatura.pausar', 'ativo')), "POST")' class="flex w-full cursor-pointer items-center gap-2 whitespace-nowrap px-3 py-2 text-left text-sm text-gray-700 hover:bg-gray-50">Pausar{{ $_todas }}</button>
                                        @endif
                                        @if(collect($renovacoes)->contains('status', 'pausado'))
                                            <button type="button" data-acoes-item role="menuitem" onclick='painelAcaoVarias(@json($_rotas('app.monitoramento.assinatura.reativar', 'pausado')), "POST")' class="flex w-full cursor-pointer items-center gap-2 whitespace-nowrap px-3 py-2 text-left text-sm hover:bg-gray-50" style="color: var(--ui-tint-green-text)">Reativar{{ $_todas }}</button>
                                        @endif
                                        <button type="button" data-acoes-item role="menuitem" data-confirmar-acao="Desligar" data-confirmar="{{ $nRen > 1 ? "Desligar a renovação das {$nRen} certidões?" : 'Desligar a renovação desta certidão?' }}" onclick='painelAcaoVarias(@json($_rotas('app.monitoramento.assinatura.cancelar')), "DELETE")' class="flex w-full cursor-pointer items-center gap-2 whitespace-nowrap px-3 py-2 text-left text-sm hover:bg-red-50" style="color: var(--ui-tint-red-text)">Desligar{{ $_todas }}</button>
                                    @else
                                    @if($a['ultima'] && $a['ultima']['lote_id'])
                                        <a href="{{ route('app.consulta.lote.show', ['id' => $a['ultima']['lote_id']]) }}" data-link data-acoes-item role="menuitem" class="flex w-full items-center gap-2 whitespace-nowrap px-3 py-2 text-left text-sm text-gray-700 hover:bg-gray-50">Ver último resultado</a>
                                    @endif
                                    {{-- Mesmo `data-freq-editar` do controle da ficha: são dois CAMINHOS até o
                                         mesmo editor, não dois controles com estado (o que já proibiu a troca
                                         de visão em dois lugares e o sino em dois lugares). Quem procura a ação
                                         no ⋮, com as outras três, encontra; quem lê a ficha muda ali mesmo. --}}
                                    @if($podeTrocarFrequencia)
                                        <button type="button" data-acoes-item role="menuitem" data-freq-editar class="flex w-full cursor-pointer items-center gap-2 whitespace-nowrap px-3 py-2 text-left text-sm text-gray-700 hover:bg-gray-50">Alterar frequência</button>
                                    @endif
                                    @if($ativo)
                                        <button type="button" data-acoes-item role="menuitem" onclick="painelAcao('{{ route('app.monitoramento.assinatura.pausar', ['id' => $a['id']]) }}', 'POST')" class="flex w-full cursor-pointer items-center gap-2 whitespace-nowrap px-3 py-2 text-left text-sm text-gray-700 hover:bg-gray-50">Pausar acompanhamento</button>
                                    @else
                                        <button type="button" data-acoes-item role="menuitem" onclick="painelAcao('{{ route('app.monitoramento.assinatura.reativar', ['id' => $a['id']]) }}', 'POST')" class="flex w-full cursor-pointer items-center gap-2 whitespace-nowrap px-3 py-2 text-left text-sm hover:bg-gray-50" style="color: var(--ui-tint-green-text)">Reativar acompanhamento</button>
                                    @endif
                                    <button type="button" data-acoes-item role="menuitem" data-confirmar="Cancelar este monitoramento?" onclick="painelAcao('{{ route('app.monitoramento.assinatura.cancelar', ['id' => $a['id']]) }}', 'DELETE')" class="flex w-full cursor-pointer items-center gap-2 whitespace-nowrap px-3 py-2 text-left text-sm hover:bg-red-50" style="color: var(--ui-tint-red-text)">Cancelar monitoramento</button>
                                    @endif
                                </x-acoes-menu>
                        </div>
                    </div>

                    @if($renovacoes)
                        @php
                            $pausaRenovacao = [
                                'saldo' => 'Pausada: faltou saldo',
                                'falhas' => 'Pausada após falhas seguidas',
                                'manual' => 'Pausada por você',
                                \App\Models\MonitoramentoAssinatura::MOTIVO_DOWNGRADE => 'Pausada após mudança de plano',
                            ];
                        @endphp
                        <div class="mt-4 rounded border border-gray-200" style="background-color: var(--ui-surface-muted)">
                            <div class="flex items-center justify-between gap-3 border-b border-gray-200 px-3 py-2.5">
                                <p class="text-sm font-semibold text-gray-800">Certidões que renovamos</p>
                                <span class="shrink-0 text-sm text-gray-500">{{ $nRen }} {{ $nRen === 1 ? 'certidão' : 'certidões' }}</span>
                            </div>
                            <ul class="divide-y divide-gray-200" aria-label="Certidões renovadas de {{ $a['alvo_nome'] }}">
                                @foreach($renovacoes as $r)
                                    @php
                                        $rAtiva = $r['status'] === 'ativo';
                                        $rDias = $r['proxima_dias'] ?? null;
                                    @endphp
                                    <li class="flex items-start gap-2 px-3 py-3" data-renovacao-item="{{ $r['id'] }}">
                                        <div class="min-w-0 flex-1 sm:flex sm:items-start sm:justify-between sm:gap-4">
                                            <div class="min-w-0">
                                                <p class="text-sm font-semibold text-gray-900">{{ $r['renovacao']['fonte'] }}</p>
                                                <p class="mt-0.5 text-sm text-gray-600">{{ $r['renovacao']['acao_label'] }}@if($r['renovacao']['situacao'])<span class="text-gray-500"> · {{ $r['renovacao']['situacao'] }}</span>@endif</p>
                                            </div>
                                            <div class="mt-1.5 shrink-0 text-sm sm:mt-0 sm:text-right">
                                                @if($rAtiva && $rDias !== null)
                                                    <p class="font-semibold text-gray-800" @if($rDias < 0) style="color: var(--ui-tint-amber-text)" @endif>{{ $emDias($rDias) }} <span class="font-mono font-normal text-gray-500">{{ $r['proxima_em'] }}</span></p>
                                                @else
                                                    <p class="font-semibold" style="color: var(--ui-tint-amber-text)">{{ $pausaRenovacao[$r['pausada_motivo'] ?? ''] ?? 'Pausada' }}</p>
                                                @endif
                                                <p class="text-gray-500">{{ \App\Support\Dinheiro::brl($r['custo_ciclo']) }} por consulta</p>
                                            </div>
                                        </div>
                                        <x-acoes-menu trigger="kebab" label="Gerenciar a renovação de {{ $r['renovacao']['fonte'] }}">
                                            @if($r['ultima'] && $r['ultima']['lote_id'])
                                                <a href="{{ route('app.consulta.lote.show', ['id' => $r['ultima']['lote_id']]) }}" data-link data-acoes-item role="menuitem" class="flex w-full items-center gap-2 whitespace-nowrap px-3 py-2 text-left text-sm text-gray-700 hover:bg-gray-50">Ver último resultado</a>
                                            @endif
                                            @if($rAtiva)
                                                <button type="button" data-acoes-item role="menuitem" onclick="painelAcao('{{ route('app.monitoramento.assinatura.pausar', ['id' => $r['id']]) }}', 'POST')" class="flex w-full cursor-pointer items-center gap-2 whitespace-nowrap px-3 py-2 text-left text-sm text-gray-700 hover:bg-gray-50">Pausar</button>
                                            @else
                                                <button type="button" data-acoes-item role="menuitem" onclick="painelAcao('{{ route('app.monitoramento.assinatura.reativar', ['id' => $r['id']]) }}', 'POST')" class="flex w-full cursor-pointer items-center gap-2 whitespace-nowrap px-3 py-2 text-left text-sm hover:bg-gray-50" style="color: var(--ui-tint-green-text)">Reativar</button>
                                            @endif
                                            <button type="button" data-acoes-item role="menuitem" data-confirmar="Desligar a renovação desta certidão?" onclick="painelAcao('{{ route('app.monitoramento.assinatura.cancelar', ['id' => $r['id']]) }}', 'DELETE')" class="flex w-full cursor-pointer items-center gap-2 whitespace-nowrap px-3 py-2 text-left text-sm hover:bg-red-50" style="color: var(--ui-tint-red-text)">Desligar</button>
                                        </x-acoes-menu>
                                    </li>
                                @endforeach
                            </ul>
                        </div>
                        <p class="mt-3 text-sm leading-relaxed text-gray-500">Cobramos cada consulta só quando ela roda. Os avisos chegam num resumo às 18h, por e-mail e WhatsApp.</p>
                    @else
                    <div class="mt-4 grid gap-4 xl:grid-cols-[minmax(20rem,1.7fr)_minmax(16rem,1fr)] xl:gap-6">
                        <div class="min-w-0 rounded border border-gray-200 p-3" style="background-color: var(--ui-surface-muted)">
                            <div class="flex items-center justify-between gap-3">
                                <p class="text-sm font-semibold text-gray-800">O que verificamos</p>
                                <span class="shrink-0 text-sm text-gray-500">{{ $a['fontes_total'] }} {{ $a['fontes_total'] === 1 ? 'item' : 'itens' }}</span>
                            </div>
                            @if(!empty($a['fontes']))
                                <ul class="mt-2 grid gap-1.5 sm:grid-cols-2" aria-label="Itens monitorados de {{ $a['alvo_nome'] }}">
                                    @foreach($a['fontes'] as $fonte)
                                        <li class="flex items-start gap-2 text-sm leading-snug text-gray-700">
                                            <svg class="mt-0.5 h-3.5 w-3.5 shrink-0" fill="none" stroke="#047857" stroke-width="2.25" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7"></path></svg>
                                            <span>{{ $fonte }}</span>
                                        </li>
                                    @endforeach
                                </ul>
                            @else
                                <p class="mt-2 text-sm text-gray-500">A cobertura deste plano não foi informada. Revise o plano antes do próximo ciclo.</p>
                            @endif
                            @if(!empty($a['fontes_pausadas']))
                                <p class="mt-3 rounded border px-2.5 py-2 text-sm leading-relaxed" style="color: var(--ui-tint-amber-text); background-color: var(--ui-tint-amber-bg); border-color: var(--ui-tint-amber-border)">
                                    Temporariamente fora do próximo ciclo: {{ implode(', ', $a['fontes_pausadas']) }}. Atualize a finalidade declarada para retomar.
                                </p>
                            @endif
                        </div>

                        <div class="min-w-0">
                            <dl class="grid grid-cols-2 gap-x-4 gap-y-3">
                                <div>
                                    <dt class="text-sm text-gray-500" id="freq-rotulo-{{ $a['id'] }}">Frequência</dt>
                                    {{-- Editável AQUI, e não atrás do menu ⋮: a cadência é o único número desta
                                         ficha que o usuário muda de ideia sobre depois de contratar, e ela já é
                                         lida neste ponto da tela. Trocar sem sair do lugar também é o que impede
                                         o caminho "cancelar e contratar de novo", que cobraria um ciclo inteiro
                                         na hora e apagaria a base de comparação do diff. --}}
                                    <dd class="mt-0.5" data-freq-campo>
                                        <div data-freq-leitura>
                                            @if($podeTrocarFrequencia)
                                                {{-- 🔴 O estado de repouso tem de ter CARA de editável, não uma
                                                     palavra sublinhada ao lado de um texto qualquer: "Mensal
                                                     Alterar" lia-se como duas coisas soltas, e num campo de `<dl>`
                                                     entre três irmãos que são só texto ninguém procura ação. A
                                                     borda e o chevron dizem, parados, o que vira ao clicar — é o
                                                     mesmo controle antes e depois (memory
                                                     `feedback-colapsado-precisa-affordance`).
                                                     `cursor-pointer` explícito: Tailwind v4 não o dá a `<button>`. --}}
                                                <button type="button" data-freq-editar
                                                    class="group inline-flex max-w-full cursor-pointer items-center gap-2 rounded border border-gray-300 bg-white py-1.5 pl-2.5 pr-2 text-left transition-colors hover:border-gray-400 hover:bg-gray-50 focus:outline-none focus:ring-2 focus:ring-gray-400"
                                                    aria-label="Alterar a frequência de {{ $a['alvo_nome'] }}: hoje {{ $a['frequencia_label'] }}">
                                                    <span class="truncate text-sm font-semibold text-gray-800" data-freq-valor>{{ $a['frequencia_label'] }}</span>
                                                    <span class="ml-auto inline-flex shrink-0 items-center gap-1 text-sm font-medium text-gray-400 transition-colors group-hover:text-gray-900">
                                                        Alterar
                                                        <svg class="h-3.5 w-3.5" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true"><path fill-rule="evenodd" d="M5.23 7.21a.75.75 0 011.06.02L10 11.085l3.71-3.855a.75.75 0 111.08 1.04l-4.25 4.41a.75.75 0 01-1.08 0L5.21 8.27a.75.75 0 01.02-1.06z" clip-rule="evenodd" /></svg>
                                                    </span>
                                                </button>
                                            @else
                                                <span class="text-sm font-semibold text-gray-800" data-freq-valor>{{ $a['frequencia_label'] }}</span>
                                            @endif
                                        </div>
                                        @if($podeTrocarFrequencia)
                                            <div class="mt-1.5" data-freq-edicao hidden>
                                                <select data-freq-select aria-labelledby="freq-rotulo-{{ $a['id'] }}"
                                                    class="auth-control w-full rounded border border-gray-300 px-2 text-sm text-gray-800 focus:border-gray-500 focus:outline-none">
                                                    @foreach($opcoesFrequencia as $chave => $rotulo)
                                                        <option value="{{ $chave }}" @selected($chave === $a['frequencia'])>{{ $rotulo }}</option>
                                                    @endforeach
                                                </select>
                                                <div class="mt-1.5 flex flex-wrap items-center gap-2">
                                                    <button type="button" data-freq-salvar
                                                        class="auth-control inline-flex cursor-pointer items-center justify-center rounded px-3 text-sm font-medium text-white hover:opacity-90 disabled:cursor-wait"
                                                        style="background-color: var(--ui-action)">Salvar</button>
                                                    <button type="button" data-freq-cancelar
                                                        class="auth-control inline-flex cursor-pointer items-center justify-center rounded border border-gray-300 bg-white px-3 text-sm font-medium text-gray-700 hover:bg-gray-50">Cancelar</button>
                                                </div>
                                                <p data-freq-erro hidden role="alert" class="mt-1.5 rounded border px-2 py-1.5 text-sm leading-relaxed"
                                                   style="color: var(--ui-tint-red-text); background-color: var(--ui-tint-red-bg); border-color: var(--ui-tint-red-border)"></p>
                                            </div>
                                        @else
                                            {{-- Uma opção só não vira <select>: um seletor com um item é um controle
                                                 que promete escolha e não tem nenhuma. Diz por que, em vez disso. --}}
                                            <p class="mt-0.5 text-sm leading-relaxed text-gray-500">
                                                É o intervalo mais curto que este monitoramento permite.
                                            </p>
                                        @endif
                                    </dd>
                                </div>
                                <div>
                                    <dt class="text-sm text-gray-500">Por verificação</dt>
                                    <dd class="mt-0.5 text-sm font-semibold text-gray-800">{{ \App\Support\Dinheiro::brl($a['custo_ciclo']) }}</dd>
                                </div>
                                <div>
                                    <dt class="text-sm text-gray-500">Última verificação</dt>
                                    <dd class="mt-0.5 text-sm text-gray-700">
                                        @if($a['ultima'])
                                            {{ $faz($a['ultima']['dias']) }} <span class="block font-mono text-sm text-gray-500">{{ $a['ultima']['data'] }}</span>
                                        @else
                                            Ainda não realizada
                                        @endif
                                    </dd>
                                </div>
                                <div>
                                    <dt class="text-sm text-gray-500">Próxima verificação</dt>
                                    <dd class="mt-0.5 text-sm font-semibold" data-proxima-campo @if($ativo && $proximaDias !== null && $proximaDias < 0) style="color: var(--ui-tint-amber-text)" @endif>
                                        @if($ativo && $proximaDias !== null)
                                            <span data-proxima-relativa>{{ $emDias($proximaDias) }}</span> <span class="block font-mono text-sm font-normal text-gray-500" data-proxima-data>{{ $a['proxima_em'] }}</span>
                                        @else
                                            <span class="font-normal text-gray-500">Aguardando reativação</span>
                                        @endif
                                    </dd>
                                </div>
                            </dl>
                            <p class="mt-3 border-t border-gray-200 pt-3 text-sm leading-relaxed text-gray-500">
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
                                <a href="{{ route('app.consulta.lote.show', ['id' => $a['ultima']['lote_id']]) }}" data-link class="auth-control mt-3 flex w-full items-center justify-center gap-2 rounded border border-gray-300 bg-white px-3 text-sm font-medium text-gray-700 hover:bg-gray-50 sm:w-fit">
                                    Ver última verificação
                                </a>
                            @endif
                        </div>
                    </div>
                    @endif
                </article>
            @endforeach
        </div>
    @endif
</section>

{{-- Troca de cadência sem sair da ficha. Delegação num listener só: a lista pode ter dezenas de
     monitorados, e um handler por botão é o que faz a tela engasgar ao abrir. Reaproveita o
     `painelPost` do miolo do painel (CSRF + mensagem de erro do backend) — a SPA re-executa os
     dois blocos na mesma troca de tela, e o handler só o chama dentro do clique. --}}
<script>
(function () {
    var secao = document.getElementById('painel-monitorados');
    if (!secao) return;

    function brl(reais) {
        return 'R$ ' + (Math.round(reais * 100) / 100).toLocaleString('pt-BR', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
    }

    // A estimativa do cabeçalho é a soma das fichas ATIVAS. Somar o DOM em vez de pedir o total
    // ao servidor mantém uma origem só por número: cada ficha traz o seu, calculado no PHP.
    function repintarEstimativa() {
        var alvo = secao.querySelector('[data-carteira-custo-mes]');
        if (!alvo) return;
        var total = 0;
        secao.querySelectorAll('[data-monitoramento-ficha]').forEach(function (ficha) {
            if (ficha.getAttribute('data-mon-ativo') === '1') {
                total += parseFloat(ficha.getAttribute('data-mon-custo-mes')) || 0;
            }
        });
        alvo.textContent = brl(total);
    }

    function modo(ficha, editando) {
        var leitura = ficha.querySelector('[data-freq-leitura]');
        var edicao = ficha.querySelector('[data-freq-edicao]');
        if (!leitura || !edicao) return;
        leitura.hidden = editando;
        edicao.hidden = !editando;
        var erro = edicao.querySelector('[data-freq-erro]');
        if (erro) { erro.hidden = true; erro.textContent = ''; }
        if (editando) {
            // O ⋮ fica no topo da ficha e o campo, na coluna da direita: aberto de lá, o editor
            // podia nascer fora da vista e o clique parecer não ter feito nada.
            edicao.scrollIntoView({ block: 'nearest' });
            edicao.querySelector('[data-freq-select]').focus();
        }
    }

    secao.addEventListener('click', function (ev) {
        var ficha = ev.target.closest('[data-monitoramento-ficha]');
        if (!ficha) return;

        if (ev.target.closest('[data-freq-editar]')) { modo(ficha, true); return; }

        if (ev.target.closest('[data-freq-cancelar]')) {
            // Volta o select ao valor vigente: sair da edição sem salvar não pode deixar a
            // próxima abertura mostrando a escolha que o usuário descartou.
            ficha.querySelector('[data-freq-select]').value = ficha.getAttribute('data-freq-atual') || ficha.querySelector('[data-freq-select]').value;
            modo(ficha, false);
            return;
        }

        var salvar = ev.target.closest('[data-freq-salvar]');
        if (!salvar) return;

        var select = ficha.querySelector('[data-freq-select]');
        var erro = ficha.querySelector('[data-freq-erro]');
        salvar.disabled = true;
        salvar.textContent = 'Salvando…';
        if (erro) { erro.hidden = true; }

        painelPost(ficha.getAttribute('data-freq-url'), 'PATCH', { frequencia: select.value })
            .then(function (j) {
                ficha.setAttribute('data-freq-atual', j.frequencia);
                ficha.setAttribute('data-mon-custo-mes', j.custo_mes);
                ficha.querySelector('[data-freq-valor]').textContent = j.frequencia_label;

                var relativa = ficha.querySelector('[data-proxima-relativa]');
                var data = ficha.querySelector('[data-proxima-data]');
                // Só a ficha ATIVA tem esses alvos: a pausada exibe "Aguardando reativação", e o
                // reagendamento dela acontece na reativação, não aqui.
                if (relativa && j.proxima_label) { relativa.textContent = j.proxima_label; }
                if (data && j.proxima_em) { data.textContent = j.proxima_em; }
                var campo = ficha.querySelector('[data-proxima-campo]');
                if (campo) { campo.style.color = (j.proxima_dias !== null && j.proxima_dias < 0) ? 'var(--ui-tint-amber-text)' : ''; }

                repintarEstimativa();
                modo(ficha, false);
            })
            .catch(function (e) {
                if (erro) { erro.textContent = e.message || 'Não foi possível trocar a frequência.'; erro.hidden = false; }
            })
            .then(function () {
                salvar.disabled = false;
                salvar.textContent = 'Salvar';
            });
    });
})();
</script>
