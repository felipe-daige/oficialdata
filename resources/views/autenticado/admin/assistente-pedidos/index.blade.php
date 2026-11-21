{{-- Corpus de pedidos do assistente. Ver AssistentePedidosController. O texto já vem mascarado (CPF/CNPJ). --}}
<div class="min-h-screen bg-gray-100">
    <div class="admin-page w-full px-4 sm:px-6 lg:px-8 py-4 sm:py-8">
        <div class="mb-4 sm:mb-6" data-admin-intro>
            <h1 class="sr-only" data-admin-title>Admin — Pedidos do assistente</h1>
<x-admin.ajuda>
O que as pessoas pedem ao assistente, agrupado por intenção, com quem pediu. Por padrão só contam clientes: o que a equipe (admin) digita testando fica de fora, a menos que você marque "Incluir equipe". "Lacuna" é onde ele não resolveu sozinho; é aí que falta uma solução pronta. Documentos aparecem mascarados e os pedidos são apagados após {{ (int) config('assistente.pedidos_retencao_dias', 180) }} dias.
</x-admin.ajuda>
        </div>

        @include('autenticado.admin.partials.nav', ['tab' => 'assistente-pedidos'])

        <div class="flex flex-wrap items-center gap-2 mb-4 text-sm text-gray-600">
            <span>{{ $total }} {{ $total === 1 ? 'pedido' : 'pedidos' }} de {{ $pessoas }} {{ $pessoas === 1 ? 'pessoa' : 'pessoas' }} nos últimos {{ $dias }} dias</span>
            <span class="text-gray-300">·</span>
            @foreach($janelas as $j)
                <a href="{{ route('app.admin.assistente.pedidos', array_filter(['dias' => $j, 'equipe' => $equipe ? 1 : null])) }}" data-link data-no-active
                   class="px-2 py-1 rounded border {{ $j === $dias ? 'border-gray-400 text-gray-900 font-semibold' : 'border-gray-300 text-gray-600' }}">{{ $j }} dias</a>
            @endforeach
            <span class="text-gray-300">·</span>
            <a href="{{ route('app.admin.assistente.pedidos', array_filter(['dias' => $dias, 'equipe' => $equipe ? null : 1])) }}" data-link data-no-active data-filtro-equipe
               class="px-2 py-1 rounded border {{ $equipe ? 'border-gray-400 text-gray-900 font-semibold' : 'border-gray-300 text-gray-600' }}">{{ $equipe ? 'Equipe incluída' : 'Incluir equipe' }}</a>
        </div>

        <section class="bg-white rounded border border-gray-300 p-4 mb-4">
            <h2 class="text-sm font-semibold text-gray-900 mb-2">Lacunas mais frequentes</h2>
            @forelse($lacunas as $l)
                <p class="text-sm text-gray-700 flex justify-between gap-4 py-1 border-b border-gray-100 last:border-0">
                    <span class="break-all">{{ $l['lacuna'] }}</span><strong class="shrink-0">{{ $l['total'] }}</strong>
                </p>
            @empty
                <p class="text-sm text-gray-500">Nenhuma lacuna registrada no período.</p>
            @endforelse
        </section>

        @forelse($grupos as $g)
            <section class="bg-white rounded border border-gray-300 mb-4">
                <header class="flex flex-wrap items-baseline gap-x-4 gap-y-1 px-4 py-3 border-b border-gray-200">
                    <h2 class="text-base font-semibold text-gray-900 break-all">{{ $g['intencao'] }}</h2>
                    <span class="text-sm text-gray-600">{{ $g['total'] }} {{ $g['total'] === 1 ? 'pedido' : 'pedidos' }}</span>
                    <span class="text-sm text-gray-600">{{ $g['conversao'] }}% resolvidos</span>
                    <span class="text-sm text-gray-600">{{ $g['desistencias'] }} sem resposta</span>
                </header>
                <ul class="divide-y divide-gray-100">
                    @foreach($g['pedidos'] as $p)
                        <li class="px-4 py-3">
                            <p class="text-sm text-gray-900 whitespace-pre-line break-words">{{ $p->texto_mascarado }}</p>
                            <p class="mt-1 text-sm text-gray-500 flex flex-wrap gap-x-3 gap-y-1">
                                <span class="text-gray-700" data-pedido-autor>{{ $p->ator?->name ?? 'Usuário removido' }}@if($p->ator) · {{ $p->ator->email }}@endif @if($p->ator?->is_admin)<span class="px-1.5 rounded border border-gray-300">equipe</span>@endif</span>
                                <span>{{ $p->created_at?->setTimezone('America/Sao_Paulo')->format('d/m/Y H:i') }}</span>
                                <a href="{{ route('app.admin.assistente.conversas.show', $p->conversa_id) }}" data-link data-no-active class="underline">ver conversa</a>
                                <span>{{ $p->converteu ? 'resolvido' : ($p->desistiu ? 'sem resposta' : 'não resolvido') }}</span>
                                @foreach((array) $p->lacunas as $lacuna)
                                    <span class="px-1.5 rounded border border-gray-300 text-gray-700 break-all">{{ $lacuna }}</span>
                                @endforeach
                            </p>
                        </li>
                    @endforeach
                </ul>
                @if($g['total'] > $g['pedidos']->count())
                    <p class="px-4 py-2 text-sm text-gray-500 border-t border-gray-100">Mostrando os {{ $g['pedidos']->count() }} mais recentes de {{ $g['total'] }}.</p>
                @endif
            </section>
        @empty
            <p class="bg-white rounded border border-gray-300 p-4 text-sm text-gray-500">Nenhum pedido registrado no período.</p>
        @endforelse
    </div>
</div>
