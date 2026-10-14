<x-abas-produto familia="consultas" atual="vencimentos" />

{{-- Aba Vencimentos: toda certidão já consultada, a mais recente por alvo e tipo (a tabela
     `certidoes` já guarda só ela), pelo vencimento. Liga/desliga a renovação automática.
     docs/produtos/consulta-cnpj/monitoramento-continuo/renovacao-certidoes.md --}}
<div class="mx-auto max-w-6xl px-4 py-6 sm:px-6" id="vencimentos-certidoes">
    <header class="mb-5">
        <h1 class="text-2xl font-bold text-gray-900">Vencimentos</h1>
        <p class="mt-1 text-base text-gray-600">As certidões que você já consultou, pela data em que vencem. Ligue a renovação automática e nós emitimos de novo antes do vencimento, em dia útil.</p>
    </header>

    <form method="GET" action="{{ route('app.consulta.vencimentos') }}" class="mb-4 flex flex-wrap items-center gap-2">
        @foreach(['todas' => 'Todas', '15' => 'Vencem em 15 dias', 'vencidas' => 'Vencidas', 'renovando' => 'Com renovação ligada'] as $valor => $rotulo)
            <a href="{{ route('app.consulta.vencimentos', array_filter(['filtro' => $valor === 'todas' ? null : $valor, 'q' => $busca ?: null])) }}" data-link data-no-active
               class="inline-flex min-h-[44px] items-center rounded border px-3 py-2 text-sm font-medium {{ $filtro === $valor ? 'border-gray-900 bg-gray-900 text-white' : 'border-gray-300 bg-white text-gray-700 hover:bg-gray-50' }}">{{ $rotulo }}</a>
        @endforeach
        @if($filtro !== 'todas')
            <input type="hidden" name="filtro" value="{{ $filtro }}">
        @endif
        <input type="search" name="q" value="{{ $busca }}" placeholder="Buscar por nome ou documento" aria-label="Buscar por nome ou documento"
               class="auth-control w-full rounded border border-gray-300 bg-white px-3 py-2 text-base text-gray-900 sm:ml-auto sm:w-auto sm:min-w-[16rem]">
    </form>

    @if($linhas->isEmpty())
        <p class="rounded border border-gray-200 bg-white px-4 py-8 text-center text-base text-gray-600">Nenhuma certidão neste filtro.</p>
    @else
        <div class="overflow-x-auto rounded border border-gray-200 bg-white">
            <table class="min-w-full text-left">
                <thead class="border-b border-gray-200 bg-gray-50 text-sm font-semibold text-gray-600">
                    <tr>
                        <th class="px-4 py-3">Alvo</th>
                        <th class="px-3 py-3">Certidão</th>
                        <th class="px-3 py-3">Situação</th>
                        <th class="px-3 py-3">Válida até</th>
                        <th class="px-3 py-3">Renovação automática</th>
                        <th class="px-3 py-3"><span class="sr-only">PDF</span></th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100">
                    @foreach($linhas as $linha)
                        @php
                            $c = $linha['certidao'];
                            $badge = \App\Support\CertidaoBadge::classificar($c->status);
                            $dias = $linha['dias'];
                            $prazo = match (true) {
                                $dias < 0 => $dias === -1 ? 'venceu ontem' : 'venceu há '.(-$dias).' dias',
                                $dias === 0 => 'vence hoje',
                                $dias === 1 => 'vence amanhã',
                                default => 'em '.$dias.' dias',
                            };
                        @endphp
                        <tr data-renovacao-linha="{{ $c->id }}">
                            <td class="px-4 py-3">
                                <span class="block text-base font-semibold text-gray-900">{{ $linha['alvo'] }}</span>
                                <span class="block whitespace-nowrap text-sm text-gray-500">{{ \App\Support\Documento::formatar($c->alvo_documento) ?? $c->alvo_documento }}</span>
                            </td>
                            <td class="px-3 py-3 text-base text-gray-800">{{ \App\Support\NomeFonte::de($c->tipo) }}</td>
                            <td class="px-3 py-3">
                                <span class="inline-flex rounded px-2 py-0.5 text-sm font-semibold text-white" style="background-color: {{ $badge['hex'] }}">{{ $badge['label'] }}</span>
                            </td>
                            <td class="px-3 py-3">
                                <span class="block whitespace-nowrap text-base text-gray-900">{{ $c->valida_ate->format('d/m/Y') }}</span>
                                <span class="block text-sm {{ $dias < 0 ? 'font-semibold' : 'text-gray-500' }}" @if($dias < 0) style="color: var(--ui-tint-red-text)" @endif>{{ $prazo }}</span>
                            </td>
                            <td class="px-3 py-3" data-renovacao-celula>
                                @include('autenticado.consulta.partials._renovacao-controle', ['estado' => $linha['estado']])
                            </td>
                            <td class="px-3 py-3 text-right">
                                @if($linha['pdf'])
                                    <a href="{{ $linha['pdf'] }}" target="_blank" rel="noopener" class="text-sm font-medium text-gray-700 underline">PDF</a>
                                @endif
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        <div class="mt-4">{{ $certidoes->links() }}</div>
    @endif
</div>
