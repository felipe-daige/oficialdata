<x-abas-pagina familia="historico" atual="vencimentos" :cabecalho="false" class="px-4 pt-4 sm:px-6" />

{{-- Aba Vencimentos: toda certidão já consultada, a mais recente por alvo e tipo (a tabela
     `certidoes` já guarda só ela), pelo vencimento. Liga/desliga a renovação automática.
     docs/produtos/consulta-cnpj/monitoramento-continuo/renovacao-certidoes.md --}}
<div class="mx-auto max-w-6xl px-4 py-6 sm:px-6" id="vencimentos-certidoes">
    <header class="mb-5">
        <h1 class="text-2xl font-bold text-gray-900">Vencimentos</h1>
        <p class="mt-1 text-base text-gray-600">Suas certidões, por vencimento. A renovação segue o prazo de cada órgão, em dia útil. Com apontamento, consultamos a cada {{ (int) config('certidoes.renovacao.acompanhamento_dias', 30) }} dias até regularizar.</p>
    </header>

    <form method="GET" action="{{ route('app.consulta.vencimentos') }}" class="mb-4 flex flex-wrap items-center gap-2">
        @foreach(['todas' => 'Todas', '15' => 'Vencem em 15 dias', 'vencidas' => 'Vencidas', 'renovando' => 'Com renovação ligada'] as $valor => $rotulo)
            <a href="{{ route('app.consulta.vencimentos', array_filter(['filtro' => $valor === 'todas' ? null : $valor, 'q' => $busca ?: null])) }}" data-link data-no-active
               class="inline-flex min-h-11 items-center rounded border px-3 py-2 text-sm font-medium {{ $filtro === $valor ? 'border-gray-900 bg-gray-900 text-white' : 'border-gray-300 bg-white text-gray-700 hover:bg-gray-50' }}">{{ $rotulo }}</a>
        @endforeach
        @if($filtro !== 'todas')
            <input type="hidden" name="filtro" value="{{ $filtro }}">
        @endif
        <input type="search" name="q" value="{{ $busca }}" placeholder="Buscar por nome ou documento" aria-label="Buscar por nome ou documento"
               class="auth-control w-full rounded border border-gray-300 bg-white px-3 py-2 text-base text-gray-900 sm:ml-auto sm:w-auto sm:w-72">
    </form>

    @php
        // Badge e prazo uma vez só: a tabela (tela larga) e os cartões (celular) mostram o mesmo.
        $linhas = $linhas->map(function (array $linha) {
            $dias = $linha['dias'];
            $linha['badge'] = \App\Support\CertidaoBadge::classificar($linha['certidao']->status);
            // Sem validade só chega aqui com apontamento: não vence, acompanha até regularizar.
            $linha['prazo'] = match (true) {
                $dias === null => 'com apontamento',
                $dias < 0 => $dias === -1 ? 'venceu ontem' : 'venceu há '.(-$dias).' dias',
                $dias === 0 => 'vence hoje',
                $dias === 1 => 'vence amanhã',
                default => 'em '.$dias.' dias',
            };

            return $linha;
        });
    @endphp
    @if($linhas->isEmpty())
        <p class="rounded border border-gray-200 bg-white px-4 py-8 text-center text-base text-gray-600">Nenhuma certidão neste filtro.</p>
    @else
        {{-- Celular: cartão por certidão. Na tabela, rolar de lado afastava o botão do nome do
             alvo e da certidão — quem tocava não sabia o que estava renovando. --}}
        <ul class="space-y-3 sm:hidden" data-vencimentos-cartoes>
            @foreach($linhas as $linha)
                @php $c = $linha['certidao']; @endphp
                <li class="rounded border border-gray-200 bg-white p-4" data-renovacao-linha="{{ $c->id }}">
                    <span class="block text-base font-semibold text-gray-900">{{ $linha['alvo'] }}</span>
                    <span class="block whitespace-nowrap text-sm text-gray-500">{{ \App\Support\Documento::formatar($c->alvo_documento) ?? $c->alvo_documento }}</span>
                    <span class="mt-2 block text-base text-gray-800">{{ \App\Support\NomeFonte::de($c->tipo) }}</span>
                    <div class="mt-2 flex flex-wrap items-center gap-x-3 gap-y-1">
                        <span class="inline-flex rounded px-2 py-0.5 text-sm font-semibold text-white" style="background-color: {{ $linha['badge']['hex'] }}">{{ $linha['badge']['label'] }}</span>
                        @php $vencida = $linha['dias'] !== null && $linha['dias'] < 0; @endphp
                        <span class="inline-flex items-baseline gap-2 whitespace-nowrap" data-vencimento-prazo>
                            <span class="text-sm text-gray-900" aria-label="{{ $c->valida_ate ? 'Válida até '.$c->valida_ate->format('d/m/Y') : 'Sem validade' }}">{{ $c->valida_ate ? $c->valida_ate->format('d/m/Y') : 'sem validade' }}</span>
                            <span class="text-sm {{ $vencida ? 'font-semibold' : 'text-gray-500' }}" @if($vencida) style="color: var(--ui-tint-red-text)" @endif>{{ $linha['prazo'] }}</span>
                        </span>
                    </div>
                    <div class="mt-3 flex flex-wrap items-center justify-between gap-3">
                        @include('autenticado.consulta.partials._renovacao-controle', ['estado' => $linha['estado'], 'compacto' => true])
                        @if($linha['pdf'])
                            <a href="{{ $linha['pdf'] }}" target="_blank" rel="noopener" class="text-sm font-medium text-gray-700 underline">PDF</a>
                        @endif
                    </div>
                </li>
            @endforeach
        </ul>

        <div class="hidden overflow-x-auto rounded border border-gray-200 bg-white sm:block">
            <table class="min-w-full text-left">
                <thead class="border-b border-gray-200 bg-gray-50 text-sm font-semibold text-gray-600">
                    <tr>
                        <th class="px-4 py-3">Alvo</th>
                        <th class="px-3 py-3">Certidão</th>
                        <th class="text-center px-3 py-3">Situação</th>
                        <th class="px-3 py-3">Válida até</th>
                        <th class="px-3 py-3">Renovação automática</th>
                        <th class="px-3 py-3"><span class="sr-only">PDF</span></th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100">
                    @foreach($linhas as $linha)
                        @php
                            $c = $linha['certidao'];
                            $badge = $linha['badge'];
                            $dias = $linha['dias'];
                            $prazo = $linha['prazo'];
                        @endphp
                        <tr data-renovacao-linha="{{ $c->id }}">
                            <td class="px-4 py-3">
                                <span class="block text-base font-semibold text-gray-900">{{ $linha['alvo'] }}</span>
                                <span class="block whitespace-nowrap text-sm text-gray-500">{{ \App\Support\Documento::formatar($c->alvo_documento) ?? $c->alvo_documento }}</span>
                            </td>
                            <td class="px-3 py-3 text-base text-gray-800">{{ \App\Support\NomeFonte::de($c->tipo) }}</td>
                            <td class="text-center px-3 py-3">
                                <span class="inline-flex rounded px-2 py-0.5 text-sm font-semibold text-white" style="background-color: {{ $badge['hex'] }}">{{ $badge['label'] }}</span>
                            </td>
                            <td class="px-3 py-3">
                                @php $vencida = $dias !== null && $dias < 0; @endphp
                                <span class="inline-flex items-baseline gap-2 whitespace-nowrap" data-vencimento-prazo>
                                    <span class="text-base text-gray-900">{{ $c->valida_ate ? $c->valida_ate->format('d/m/Y') : 'sem validade' }}</span>
                                    <span class="text-sm {{ $vencida ? 'font-semibold' : 'text-gray-500' }}" @if($vencida) style="color: var(--ui-tint-red-text)" @endif>{{ $prazo }}</span>
                                </span>
                            </td>
                            <td class="px-3 py-3" data-renovacao-celula>
                                @include('autenticado.consulta.partials._renovacao-controle', ['estado' => $linha['estado'], 'compacto' => true])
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
