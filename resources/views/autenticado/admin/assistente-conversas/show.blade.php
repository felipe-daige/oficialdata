{{-- Transcrição de uma conversa do assistente (admin). Texto SEM máscara: a abertura já foi gravada na trilha. --}}
@php
    $reais = fn ($v) => $v === null ? 'não medido' : 'R$ '.number_format((float) $v, 4, ',', '.');
    $num = fn ($v) => number_format((int) $v, 0, ',', '.');
    $hora = fn ($d) => $d ? \Illuminate\Support\Carbon::parse($d)->setTimezone('America/Sao_Paulo')->format('d/m/Y H:i:s') : '';
    $json = function ($v) use ($payloadMax) {
        $t = json_encode($v, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        return mb_strlen($t) > $payloadMax ? mb_substr($t, 0, $payloadMax)."\n… (cortado)" : $t;
    };
@endphp
<div class="min-h-screen bg-gray-100">
    <div class="admin-page w-full px-4 sm:px-6 lg:px-8 py-4 sm:py-8">
        <div class="mb-4 sm:mb-6" data-admin-intro>
            <h1 class="sr-only" data-admin-title>Admin — Conversa do assistente</h1>
<x-admin.ajuda>
A conversa como a pessoa viu: o que ela escreveu, o que a Clara respondeu e os dados dos cartões. Documentos aparecem sem máscara. Esta leitura foi registrada na Auditoria.
</x-admin.ajuda>
        </div>

        @include('autenticado.admin.partials.nav', ['tab' => 'assistente-conversas'])

        <p class="mb-3 text-sm">
            <a href="{{ route('app.admin.assistente.conversas') }}" data-link data-no-active class="text-gray-700 underline">← Todas as conversas</a>
        </p>

        <section class="bg-white rounded border border-gray-300 p-4 mb-4">
            <h2 class="text-base font-semibold text-gray-900 break-words">{{ $conversa->titulo ?: 'Conversa sem título' }}</h2>
            <p class="mt-1 text-sm text-gray-700 break-words">
                {{ $ator?->name ?? 'Usuário removido' }} <span class="text-gray-500">· {{ $ator?->email }} · id {{ $conversa->ator_id }}</span>
                @if((int) $conversa->ator_id !== (int) $conversa->user_id)
                    <span class="text-gray-500">· conta de {{ $dono?->name }} (id {{ $conversa->user_id }})</span>
                @endif
                @if($ator)
                    · <a href="{{ route('app.admin.usuarios.show', $ator->id) }}" data-link data-no-active class="underline">ficha</a>
                @endif
            </p>
            <p class="mt-1 text-sm text-gray-600 flex flex-wrap gap-x-3 gap-y-1">
                <span>Aberta em {{ $hora($conversa->created_at) }}</span>
                <span>{{ $resumo['turnos'] }} {{ $resumo['turnos'] === 1 ? 'turno' : 'turnos' }}</span>
                <span>{{ $resumo['incompletas'] }} incompletos</span>
                @if($resumo['custo'] !== null)<span>{{ $num($resumo['tokens']) }} tokens</span>@endif
                <span>{{ $reais($resumo['custo']) }}@if($resumo['custo'] !== null && $resumo['sem_medicao'] > 0) ({{ $resumo['sem_medicao'] }} sem medição)@endif</span>
                @if($conversa->arquivada_em)
                    <span class="px-1.5 rounded border border-gray-300 text-gray-700">Arquivada pela pessoa em {{ $hora($conversa->arquivada_em) }}</span>
                @endif
            </p>
        </section>

        <ol class="space-y-3">
            @forelse($mensagens as $m)
                @if($m->papel === 'usuario')
                    <li class="bg-white rounded border border-gray-300 p-4">
                        <p class="text-sm font-semibold text-gray-900">Pessoa <span class="font-normal text-gray-500">· {{ $hora($m->created_at) }}</span></p>
                        <p class="mt-1 text-base text-gray-900 whitespace-pre-line break-words">{{ $m->texto }}</p>
                    </li>
                @elseif($m->papel === 'assistente')
                    @php $cartoes = is_array($m->payload) ? $m->payload : []; @endphp
                    <li class="bg-gray-50 rounded border border-gray-300 p-4 sm:ml-4">
                        <p class="text-sm font-semibold text-gray-900">Clara <span class="font-normal text-gray-500">· {{ $hora($m->created_at) }}</span>
                            @if($m->incompleta)
                                <span class="ml-1 px-1.5 rounded border border-gray-400 text-gray-900">incompleta</span>
                            @endif
                        </p>
                        <p class="mt-1 text-base text-gray-900 whitespace-pre-line break-words">{{ $m->texto }}</p>
                        @if($cartoes !== [])
                            <p class="mt-2 text-sm text-gray-600 flex flex-wrap gap-1">
                                @foreach($cartoes as $r)
                                    <span class="px-1.5 rounded border border-gray-300 text-gray-700 break-all">{{ $r['ferramenta'] ?? 'cartão' }}@if(($r['status'] ?? 'ok') !== 'ok') · {{ $r['status'] }}@endif</span>
                                @endforeach
                            </p>
                        @endif
                        <p class="mt-2 text-sm text-gray-500 flex flex-wrap gap-x-3 gap-y-1">
                            @if($m->tokens_entrada !== null)
                                <span>{{ $num($m->tokens_entrada) }} entrada · {{ $num($m->tokens_saida) }} saída</span>
                                <span>{{ $reais($m->custo_reais) }}</span>
                                @if($m->rodadas)<span>{{ $m->rodadas }} {{ (int) $m->rodadas === 1 ? 'rodada' : 'rodadas' }}</span>@endif
                                @if($m->duracao_ms !== null)<span>{{ number_format($m->duracao_ms / 1000, 1, ',', '.') }} s</span>@endif
                                @if($m->modelo)<span>{{ $m->modelo }}</span>@endif
                            @else
                                <span>custo não medido</span>
                            @endif
                        </p>
                        @if($cartoes !== [])
                            <details class="mt-2">
                                <summary class="cursor-pointer text-sm text-gray-700 underline">Dados dos cartões</summary>
                                <pre class="mt-2 p-3 rounded border border-gray-300 bg-white text-sm text-gray-800 overflow-x-auto max-h-96">{{ $json($cartoes) }}</pre>
                            </details>
                        @endif
                    </li>
                @else
                    <li class="rounded border border-dashed border-gray-300 px-4 py-2 sm:ml-4">
                        <details>
                            <summary class="cursor-pointer text-sm text-gray-600">{{ $m->texto ?: $m->papel }} <span class="text-gray-500">· {{ $hora($m->created_at) }}</span></summary>
                            <pre class="mt-2 p-3 rounded border border-gray-300 bg-white text-sm text-gray-800 overflow-x-auto max-h-96">{{ $json($m->payload) }}</pre>
                        </details>
                    </li>
                @endif
            @empty
                <li class="bg-white rounded border border-gray-300 p-4 text-sm text-gray-500">Conversa sem mensagens.</li>
            @endforelse
        </ol>
    </div>
</div>
