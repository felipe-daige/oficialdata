{{-- Conversas do assistente (admin). Ver AssistenteConversasController. A lista mostra só título e números; a transcrição grava trilha. --}}
@php
    $reais = fn ($v, $casas = 4) => $v === null ? '—' : 'R$ '.number_format((float) $v, $casas, ',', '.');
    $num = fn ($v) => number_format((int) $v, 0, ',', '.');
@endphp
<div class="min-h-screen bg-gray-100">
    <div class="admin-page w-full px-4 sm:px-6 lg:px-8 py-4 sm:py-8">
        <div class="mb-4 sm:mb-6" data-admin-intro>
            <h1 class="sr-only" data-admin-title>Admin — Conversas do assistente</h1>
<x-admin.ajuda>
Cada conversa com a Clara: quem falou (por padrão só clientes; "Incluir equipe" soma os testes dos admins), quantos turnos, quantos ficaram incompletos e quanto custou em tokens. Abra uma conversa para ler pergunta e resposta como a pessoa viu; cada abertura fica registrada na Auditoria. O custo é uma estimativa pela tabela do modelo (medido desde 18/11/2026); turnos anteriores aparecem como "não medido".
</x-admin.ajuda>
        </div>

        @include('autenticado.admin.partials.nav', ['tab' => 'assistente-conversas'])

        <form method="GET" action="{{ route('app.admin.assistente.conversas') }}" class="flex flex-wrap items-center gap-2 mb-4 text-sm text-gray-600">
            @foreach($janelas as $j)
                <a href="{{ route('app.admin.assistente.conversas', array_filter(['dias' => $j, 'busca' => $busca, 'equipe' => $equipe ? 1 : null])) }}" data-link data-no-active
                   class="px-2 py-1 rounded border {{ $j === $dias ? 'border-gray-400 text-gray-900 font-semibold' : 'border-gray-300 text-gray-600' }}">{{ $j }} dias</a>
            @endforeach
            <a href="{{ route('app.admin.assistente.conversas', array_filter(['dias' => $dias, 'busca' => $busca, 'equipe' => $equipe ? null : 1])) }}" data-link data-no-active data-filtro-equipe
               class="px-2 py-1 rounded border {{ $equipe ? 'border-gray-400 text-gray-900 font-semibold' : 'border-gray-300 text-gray-600' }}">{{ $equipe ? 'Equipe incluída' : 'Incluir equipe' }}</a>
            <input type="hidden" name="dias" value="{{ $dias }}">
            @if($equipe)<input type="hidden" name="equipe" value="1">@endif
            <div class="flex w-full sm:w-auto gap-2">
                <label for="busca-conversas" class="sr-only">Buscar por pessoa, e-mail ou título</label>
                <input id="busca-conversas" type="search" name="busca" value="{{ $busca }}" placeholder="Pessoa, e-mail ou título"
                       class="min-w-0 flex-1 sm:w-72 px-3 py-1.5 rounded border border-gray-300 bg-white text-gray-900">
                <button type="submit" class="px-3 py-1.5 rounded border border-gray-400 text-gray-900 font-semibold">Buscar</button>
            </div>
        </form>

        <section class="grid grid-cols-2 sm:grid-cols-3 lg:grid-cols-6 gap-2 mb-4">
            @foreach([
                ['Conversas', $num($totais['conversas'])],
                ['Pessoas', $num($totais['pessoas'])],
                ['Turnos', $num($totais['turnos'])],
                ['Incompletos', $num($totais['incompletas']).' ('.$totais['pct_incompletas'].'%)'],
                ['Tokens', $num($totais['tokens'])],
                ['Custo estimado', $reais($totais['custo'], 2)],
            ] as [$rotulo, $valor])
                <div class="bg-white rounded border border-gray-300 px-3 py-2">
                    <p class="text-sm text-gray-500">{{ $rotulo }}</p>
                    <p class="text-base font-semibold text-gray-900">{{ $valor }}</p>
                </div>
            @endforeach
        </section>

        <section class="bg-white rounded border border-gray-300">
            <ul class="divide-y divide-gray-100">
                @forelse($conversas as $c)
                    <li>
                        <a href="{{ route('app.admin.assistente.conversas.show', $c->id) }}" data-link data-no-active
                           class="block px-4 py-3 hover:bg-gray-50 focus:outline-none focus:ring-2">
                            <div class="flex flex-wrap items-baseline justify-between gap-x-4 gap-y-1">
                                <p class="text-base font-semibold text-gray-900 break-words min-w-0">
                                    {{ $c->titulo ?: 'Conversa sem título' }}
                                    @if($c->arquivada_em)
                                        <span class="ml-1 px-1.5 rounded border border-gray-300 text-sm font-normal text-gray-600">arquivada</span>
                                    @endif
                                </p>
                                <span class="text-sm text-gray-500 shrink-0">{{ \Illuminate\Support\Carbon::parse($c->ultima)->setTimezone('America/Sao_Paulo')->format('d/m/Y H:i') }}</span>
                            </div>
                            <p class="mt-0.5 text-sm text-gray-700 break-words">
                                {{ $c->ator_nome }} <span class="text-gray-500">· {{ $c->ator_email }}</span>
                                @if((int) $c->ator_id !== (int) $c->user_id)
                                    <span class="text-gray-500">· conta de {{ $c->dono_nome }}</span>
                                @endif
                            </p>
                            <p class="mt-1 text-sm text-gray-600 flex flex-wrap gap-x-3 gap-y-1">
                                <span>{{ (int) $c->turnos }} {{ (int) $c->turnos === 1 ? 'turno' : 'turnos' }}</span>
                                @if((int) $c->incompletas > 0)
                                    <span class="text-gray-900 font-semibold">{{ (int) $c->incompletas }} {{ (int) $c->incompletas === 1 ? 'incompleto' : 'incompletos' }}</span>
                                @endif
                                @if($c->custo === null)
                                    <span>custo não medido</span>
                                @else
                                    <span>{{ $num($c->tokens) }} tokens</span>
                                    <span>{{ $reais($c->custo) }}</span>
                                @endif
                                @if($c->custo !== null && (int) $c->sem_medicao > 0)
                                    <span class="text-gray-500">({{ (int) $c->sem_medicao }} sem medição)</span>
                                @endif
                            </p>
                        </a>
                    </li>
                @empty
                    <li class="px-4 py-4 text-sm text-gray-500">Nenhuma conversa no período{{ $busca !== '' ? ' para essa busca' : '' }}.</li>
                @endforelse
            </ul>
        </section>
        <div class="mt-4">{{ $conversas->links() }}</div>
    </div>
</div>
