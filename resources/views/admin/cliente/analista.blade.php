@component('admin.partials.gaveta', ['id' => 'analista', 'parametros' => ['parecer'], 'titulo' => 'Analista de Uso', 'icone' => 'doc', 'larga' => true])
{{-- Fila do ANALISTA DE USO. Ver AdminAnalistaController e docs/plataforma/analista-de-uso.md. --}}
<div class="min-h-screen ">
    <div class="admin-page w-full px-4 sm:px-6 lg:px-8 py-4 sm:py-8">
        <div class="mb-4 sm:mb-6" data-admin-intro>

<x-admin.ajuda>
Pareceres do analista esperando a sua decisão, agrupados por estado. Nada é enviado ao cliente: ao aprovar, o texto fica pronto na ficha para você mandar à mão.
</x-admin.ajuda>
        </div>


        @if(session('status'))
            <div class="adm-superficie rounded border adm-borda border-l-4 mb-4 p-3 text-sm adm-tinta" style="border-left-color:var(--ui-tint-green-text)">{{ session('status') }}</div>
        @endif
        @if($errors->any())
            <div class="adm-superficie rounded border adm-borda border-l-4 mb-4 p-3 text-sm adm-tinta" style="border-left-color:var(--ui-tint-red-text)">{{ $errors->first() }}</div>
        @endif

        <p class="text-sm adm-secundario mb-4">
            {{ $total }} aguardando decisão, aprovações hoje {{ $aprovadosHoje }} de {{ $tetoDia }},
            orçamento da campanha gasto R$ {{ number_format($concedido, 2, ',', '.') }} de R$ {{ number_format($tetoCampanha, 2, ',', '.') }}, ainda não usado pelos clientes R$ {{ number_format($emAberto, 2, ',', '.') }}
        </p>

        <section class="bloco adm-item">
            <h2 class="text-sm font-semibold adm-tinta">Resultado da Campanha</h2>
            <p class="text-sm adm-secundario">
                @if($medicao['n'] > 0)
                    {{ $medicao['n'] }} {{ $medicao['n'] === 1 ? 'crédito medido' : 'créditos medidos' }}: R$ {{ number_format($medicao['gasto'], 2, ',', '.') }} gastos em 14 dias de R$ {{ number_format($medicao['creditado'], 2, ',', '.') }} concedidos.
                @else
                    Nenhum crédito medido ainda (analista:medir roda às 07:40).
                @endif
            </p>
            <p class="text-sm adm-secundario">A janela medida é a dos 14 primeiros dias; o crédito vale 30. Quem gastou depois do dia 14 aparece aqui como se não tivesse gasto.</p>
        </section>

        <section class="bloco adm-item">
            <h2 class="text-sm font-semibold adm-tinta">Desistência no Preço, por Fonte (30 Dias)</h2>
            @forelse($desistenciaPorFonte as $d)
                <p class="text-sm adm-secundario"><strong>{{ $d['fonte'] }}</strong>, {{ $d['sessoes'] }} {{ $d['sessoes'] === 1 ? 'sessão' : 'sessões' }}, {{ $d['pessoas'] }} {{ $d['pessoas'] === 1 ? 'pessoa' : 'pessoas' }}</p>
            @empty
                <p class="vazio">Nenhuma desistência no preço nos últimos 30 dias.</p>
            @endforelse
        </section>

        <div class="adm-form">
            @foreach($grupos as $estado => $linhas)
                <section class="bloco adm-item">
                    <h2 class="flex items-center gap-2">
                        <span class="px-2 py-0.5 rounded text-sm font-semibold text-white" style="background-color:{{ $cores[$estado] }}">{{ $rotulos[$estado] }}</span>
                        <span class="text-sm adm-secundario">{{ $linhas->count() }} com parecer, {{ $pessoasPorEstado[$estado] ?? 0 }} no estado</span>
                    </h2>
                    @forelse($linhas as $p)
                        <a class="ln" href="{{ route('app.admin.cliente', ['user' => $p->user_id, 'parecer' => $p->user_id]) }}">
                            <strong>{{ $p->user?->name }}</strong>
                            <p class="break-words">{{ $p->user?->email }}</p>
                            <small>
                                prioridade {{ (int) $p->prioridade_estado }}, proposta: {{ $p->acao_proposta }}@if($p->acao_proposta === \App\Models\ParecerUso::ACAO_CREDITO && $p->valor_proposto > 0) de R$ {{ number_format($p->valor_proposto, 2, ',', '.') }}@endif
                                <span class="adm-sep">,</span> no estado desde {{ \App\Support\HoraBr::de(\Carbon\CarbonImmutable::parse($p->estado_desde), 'd/m/Y') }}
                            </small>
                        </a>
                    @empty
                        <p class="vazio">
                            @if(($pessoasPorEstado[$estado] ?? 0) > 0)
                                {{ $pessoasPorEstado[$estado] }} {{ $pessoasPorEstado[$estado] === 1 ? 'pessoa neste estado ainda espera' : 'pessoas neste estado ainda esperam' }} o analista escrever. Ele escreve até 10 por dia, às 07:30 (analista:parecer --limite=10).
                            @else
                                Ninguém neste estado.
                            @endif
                        </p>
                    @endforelse
                </section>
            @endforeach
        </div>
    </div>
</div>

@endcomponent
