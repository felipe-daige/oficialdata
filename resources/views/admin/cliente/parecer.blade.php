@component('admin.partials.gaveta', ['id' => 'parecer', 'parametros' => ['parecer'], 'titulo' => 'Parecer de Uso', 'icone' => 'doc', 'larga' => true])
{{-- Ficha do ANALISTA DE USO: dossiê, parecer e decisão. Ver AdminAnalistaController. --}}
@php
    $brl = fn ($v) => 'R$ '.number_format((float) $v, 2, ',', '.');
    $pendente = $parecer && $parecer->decisao === \App\Models\ParecerUso::PENDENTE;
@endphp
<div class="min-h-screen ">
    <div class="admin-page w-full px-4 sm:px-6 lg:px-8 py-4 sm:py-8">
        <div class="mb-4 sm:mb-6" data-admin-intro>

<x-admin.ajuda>
O dossiê traz só agregados e chaves de fonte, sem documentos. Aprovar não envia nada: copie o texto e mande você mesmo.
</x-admin.ajuda>
        </div>


        @if(session('status'))
            <div class="adm-superficie rounded border adm-borda border-l-4 mb-4 p-3 text-sm adm-tinta" style="border-left-color:var(--ui-tint-green-text)">{{ session('status') }}</div>
        @endif
        @if($errors->any())
            <div class="adm-superficie rounded border adm-borda border-l-4 mb-4 p-3 text-sm adm-tinta" style="border-left-color:var(--ui-tint-red-text)">{{ $errors->first() }}</div>
        @endif

        <div class="adm-form">
            <section class="bloco adm-item" style="border-left:3px solid var(--ui-action)">
                <a data-admin-button="secondary" class="ac-btn" href="{{ route('app.admin.clientes', ['gaveta' => 'analista']) }}">← Voltar à Fila</a>
                <div class="flex flex-wrap items-baseline justify-between gap-2 mt-3">
                    <p class="text-sm font-semibold adm-tinta">{{ $alvo->name }} {{ $alvo->sobrenome }}</p>
                    @if($estadoAberto)
                        <span class="px-2 py-0.5 rounded text-sm font-semibold text-white" style="background-color:{{ $cores[$estadoAberto->estado] ?? '#374151' }}">{{ $rotulos[$estadoAberto->estado] ?? $estadoAberto->estado }}</span>
                    @endif
                </div>
                <p class="text-sm adm-secundario break-words">{{ $alvo->email }}@if($alvo->telefone), {{ $alvo->telefone }}@endif, conta criada em {{ $dossie['conta_criada_em'] }}</p>
                <p class="text-sm mt-2">
                    <a href="{{ route('app.admin.cliente', $alvo) }}" class="underline">Abrir ficha da conta</a>
                    <span class="adm-sep">,</span> <a href="/app/admin/consultas?user={{ $alvo->id }}&escopo=conta" class="underline">Histórico de consultas</a>
                </p>
            </section>

            @if($parecer)
                <section class="bloco adm-item">
                    <h2>Parecer #{{ $parecer->id }}, {{ $parecer->decisao }}</h2>
                    <p class="text-sm adm-tinta whitespace-pre-line break-words">{{ $parecer->texto }}</p>
                    <p class="text-sm mt-2">
                        <span class="adm-secundario">Ação proposta:</span>
                        <strong>{{ $parecer->acao_proposta }}</strong>@if($parecer->acao_proposta === \App\Models\ParecerUso::ACAO_CREDITO && $parecer->valor_proposto > 0), {{ $brl($parecer->valor_proposto) }}@endif
                    </p>
                    @if($parecer->decidido_em)
                        <p class="text-sm adm-secundario mt-1">Decidido em {{ \App\Support\HoraBr::de($parecer->decidido_em) }}@if($parecer->creditado_em), crédito lançado @endif</p>
                    @endif

                    @if($pendente)
                        @if($creditaNesteEstado)
                            <p class="text-sm mt-2" style="color:var(--ui-tint-amber-text)">Aprovar credita {{ $brl($creditoValor) }} válidos por {{ $creditoDias }} dias, só em fontes ordinárias.</p>
                        @else
                            <p class="text-sm mt-2 adm-secundario">Neste estado a aprovação registra o contato e a decisão, sem crédito.</p>
                        @endif
                        <p class="text-sm adm-secundario">Aprovações hoje: {{ $aprovadosHoje }} de {{ $tetoDia }}.</p>

                        <form method="POST" action="/app/admin/analista/{{ $parecer->id }}/decidir" class="mt-3"
                              data-confirmar="{{ $creditaNesteEstado ? 'Confirmar a decisão? Se for uma aprovação, credita '.$brl($creditoValor).' válidos por '.$creditoDias.' dias e não há como desfazer.' : 'Confirmar a decisão sobre este parecer? Nenhum crédito será lançado.' }}">
                            @csrf
                            <label class="text-sm adm-secundario block" for="mensagem">Mensagem para Enviar (Editável)</label>
                            <textarea id="mensagem" name="mensagem" rows="6" maxlength="2000" class="block w-full border adm-borda rounded px-2 py-1 adm-superficie adm-tinta" style="font-size:16px">{{ old('mensagem', $parecer->mensagem_proposta) }}</textarea>
                            <div class="flex flex-wrap gap-2 items-center mt-2">
                                <button type="button" data-admin-button="secondary" class="text-sm cursor-pointer"
                                        onclick="navigator.clipboard.writeText(document.getElementById('mensagem').value).then(()=>{this.textContent='Copiado'})">Copiar Texto</button>
                                @if($foneWa)
                                    <a href="https://wa.me/{{ $foneWa }}" target="_blank" rel="noopener" class="text-sm underline">Abrir WhatsApp da pessoa</a>
                                @endif
                            </div>
                            <div class="flex flex-wrap gap-2 items-center mt-3">
                                <button data-admin-button="primary" class="btn-cta" name="decisao" value="aprovado">Aprovar</button>
                                <button data-admin-button="secondary" class="text-sm cursor-pointer" name="decisao" value="editado">Aprovar com a Mensagem Editada</button>
                                <button data-admin-button="danger" class="text-sm cursor-pointer" name="decisao" value="recusado">Recusar</button>
                            </div>
                        </form>
                    @elseif($parecer->mensagem_proposta)
                        <p class="text-sm adm-secundario mt-3">Mensagem</p>
                        <p class="text-sm adm-tinta whitespace-pre-line break-words border adm-borda rounded p-2 adm-superficie">{{ $parecer->mensagem_proposta }}</p>
                    @endif
                </section>
            @else
                <section class="bloco adm-item"><p class="vazio">Esta pessoa ainda não tem parecer.</p></section>
            @endif

            <section class="bloco adm-item">
                <h2>Uso e Gasto</h2>
                <dl class="grid sm:grid-cols-2 gap-x-4 gap-y-1 text-sm">
                    <dt class="adm-secundario">Saldo Atual</dt><dd>{{ $brl($dossie['saldo_atual']) }}</dd>
                    <dt class="adm-secundario">Lotes</dt><dd>{{ $dossie['lotes']['total'] }}, {{ $brl($dossie['lotes']['valor_cobrado']) }} cobrados</dd>
                    <dt class="adm-secundario">Primeiro e Último Lote</dt><dd>{{ $dossie['lotes']['primeiro_em'] ?? '-' }}, {{ $dossie['lotes']['ultimo_em'] ?? '-' }}</dd>
                    <dt class="adm-secundario">Lotes por Status</dt><dd>@forelse($dossie['lotes']['por_status'] as $s => $n){{ $s }} {{ $n }}@if(! $loop->last), @endif @empty - @endforelse</dd>
                    <dt class="adm-secundario">Fontes Escolhidas</dt><dd class="break-words">@forelse($dossie['fontes_escolhidas'] as $f => $n){{ $f }} ({{ $n }})@if(! $loop->last), @endif @empty - @endforelse</dd>
                    <dt class="adm-secundario">Pedidos de Relatório</dt><dd>{{ count($dossie['pedidos']) }}</dd>
                    <dt class="adm-secundario">Crédito de Campanha</dt><dd>concedido {{ $brl($dossie['credito_concedido']['total']) }}, restante {{ $brl($dossie['credito_concedido']['restante']) }}, expirado {{ $brl($dossie['credito_concedido']['expirado']) }}</dd>
                </dl>
            </section>

            <section class="bloco adm-item">
                <h2>Jornada</h2>
                <p class="text-sm adm-tinta mb-1">Eventos por tipo (último em {{ \App\Support\HoraBr::de($dossie['eventos']['ultimo_em']) ?? '-' }})</p>
                <p class="text-sm break-words">@forelse($dossie['eventos']['por_tipo'] as $t => $n){{ $t }} {{ $n }}@if(! $loop->last), @endif @empty Nenhum evento registrado. @endforelse</p>
                <p class="text-sm adm-tinta mt-3 mb-1">Extrato recente</p>
                @forelse($dossie['extrato']['recentes'] as $t)
                    <p class="text-sm">{{ $t['em'] }}, {{ $t['tipo'] }}, {{ $brl($t['valor']) }}</p>
                @empty
                    <p class="vazio">Sem lançamentos.</p>
                @endforelse
                <p class="text-sm adm-tinta mt-3 mb-1">Contatos já feitos</p>
                @forelse($dossie['contatos'] as $c)
                    <p class="text-sm">{{ $c['em'] }}, {{ $c['canal'] }}, {{ $c['resultado'] }}</p>
                @empty
                    <p class="vazio">Nenhum contato.</p>
                @endforelse
            </section>

            <section class="bloco adm-item">
                <h2>Estados e Pareceres Anteriores</h2>
                @foreach($estados as $e)
                    <p class="text-sm">
                        <span class="px-2 py-0.5 rounded text-sm font-semibold text-white" style="background-color:{{ $cores[$e->estado] ?? '#374151' }}">{{ $rotulos[$e->estado] ?? $e->estado }}</span>
                        desde {{ \App\Support\HoraBr::de($e->entrou_em, 'd/m/Y') }}@if($e->saiu_em) até {{ \App\Support\HoraBr::de($e->saiu_em, 'd/m/Y') }}@else (atual)@endif
                    </p>
                @endforeach
                @foreach($historicoPareceres as $h)
                    <p class="text-sm adm-secundario mt-1">Parecer #{{ $h->id }}, {{ $h->estado }}, {{ $h->decisao }}, {{ $h->acao_proposta }}</p>
                @endforeach
            </section>
        </div>
    </div>
</div>

@endcomponent
