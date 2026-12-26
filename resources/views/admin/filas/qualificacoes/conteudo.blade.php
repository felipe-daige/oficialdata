{{-- Fila do BÔNUS DE QUALIFICAÇÃO. Ver AdminQualificacoesController e docs/produtos/bonus-qualificacao.md. --}}
<div class="min-h-screen ">
    <div class="admin-page w-full px-4 sm:px-6 lg:px-8 py-4 sm:py-8">
        <div class="mb-4 sm:mb-6" data-admin-intro>

        </div>


        @if(session('status'))
            <div class="adm-superficie rounded border adm-borda border-l-4 mb-4 p-3 text-sm adm-tinta" style="border-left-color:var(--ui-tint-green-text)">{{ session('status') }}</div>
        @endif
        @if($errors->any())
            <div class="adm-superficie rounded border adm-borda border-l-4 mb-4 p-3 text-sm adm-tinta" style="border-left-color:var(--ui-tint-red-text)">{{ $errors->first() }}</div>
        @endif

        <div class="flex flex-wrap gap-2 mb-4 text-sm">
            @foreach($filtros as $f)
                <a data-admin-button="secondary" href="{{ route('app.admin.index', ['fila' => 'qualificacoes', 'detalhes' => 1, 'status' => $f]) }}"
                   class="px-3 py-1 rounded border adm-borda {{ $status === $f ? 'font-semibold adm-tinta adm-superficie' : 'adm-secundario' }}">{{ $f }}</a>
            @endforeach
        </div>

        <div class="adm-form" data-selected="{{ request('pedido') ? 'true' : 'false' }}">
            <section class="bloco adm-item adm-form"><h2>Pedidos de trial · {{ $pendentes }} aguardando triagem</h2>
                <form method="get" class="adm-form"><input type="hidden" name="fila" value="qualificacoes"><input type="hidden" name="detalhes" value="1"><input type="hidden" name="status" value="{{ $status }}"><label>Buscar solicitante<input name="q" value="{{ request('q') }}"></label><button data-admin-button="secondary" class="ac-btn">Buscar</button></form>
                @forelse($linhas as $linha)
                    <a class="ln" href="{{ request()->fullUrlWithQuery(['pedido' => $linha->id]) }}" aria-current="{{ request('pedido') == $linha->id ? 'true' : 'false' }}"><strong>{{ $linha->user?->name }} {{ $linha->user?->sobrenome }}</strong><p>{{ $linha->user?->empresa ?? 'Empresa não informada' }}</p><small>#{{ $linha->id }} · {{ $linha->status }} · {{ \App\Support\HoraBr::de($linha->created_at) }}</small></a>
                @empty<p class="ac-empty">Nada nesta fila.</p>@endforelse
                {{ $linhas->links() }}
            </section>
        @forelse(collect([$selecionada])->filter() as $q)
            @php
                $u = $q->user;
                $r = (array) $q->respostas;
                // Resposta múltipla vira lista; envios antigos guardam string solta. Os dois leem igual.
                $rot = fn (string $campo) => collect((array) ($r[$campo] ?? []))
                    ->map(fn ($v) => $perguntas[$campo]['opcoes'][$v] ?? $v)->join(', ');
                $fone = preg_replace('/\D/', '', (string) $u?->telefone);
                $wa = $fone !== '' ? 'https://wa.me/55'.$fone.'?text='.rawurlencode('Olá, '.$u->name.'! Aqui é da OficialData, recebemos suas respostas sobre o trial.') : null;
                $dups = $duplicados($q);
                // Envios anteriores a 2026-09-30: grade dia × turno, sem horário exato.
                $dispLegado = collect($r['disponibilidade'] ?? [])->map(function ($s) use ($legado) {
                    [$d, $t] = explode('_', (string) $s, 2) + [1 => ''];

                    return ($legado['dias'][$d] ?? $d).' '.($legado['turnos'][$t] ?? $t);
                })->join(', ');
                $sugerida = isset($r['reuniao_sugerida'])
                    ? \Carbon\CarbonImmutable::createFromFormat('Y-m-d H:i', $r['reuniao_sugerida'], \App\Support\HoraBr::FUSO)
                    : null;
                $valorReuniao = $q->reuniao_em
                    ? \App\Support\HoraBr::de($q->reuniao_em, 'Y-m-d\\TH:i')
                    : $sugerida?->format('Y-m-d\\TH:i');
                $aberto = $q->status === 'respondido' || in_array($q->status, ['reuniao', 'whatsapp'], true);
            @endphp
            <aside id="pedido-{{ $q->id }}" class="adm-form ac-card" style="border-left:3px solid var(--ui-action)">
                <a data-admin-button="secondary" class="ac-btn" href="{{ request()->fullUrlWithQuery(['pedido'=>null]) }}">← Voltar à lista</a>
                @if($q->account_id)<p class="ac-note">Conta #{{ $q->account_id }} · solicitante #{{ $q->user_id }}</p>@endif
                @if($u)<div class="ac-actions"><a data-admin-button="secondary" class="ac-btn" href="{{ route('app.admin.cliente', $u) }}">Abrir ficha da conta</a><a data-admin-button="secondary" class="ac-btn" href="/app/admin/consultas?user={{ $u->id }}&escopo=conta">Ver histórico da conta</a></div>@endif
                <div class="flex flex-wrap items-baseline justify-between gap-2">
                    <p class="text-sm font-semibold adm-tinta">#{{ $q->id }} · {{ $u?->name }} {{ $u?->sobrenome }} · {{ $u?->empresa }}</p>
                    <span class="px-2 py-0.5 rounded text-sm font-semibold text-white" style="background-color:#374151">{{ $q->status }}</span>
                </div>
                <p class="text-sm adm-secundario break-words">{{ $u?->email }} · {{ $u?->telefone }} · {{ \App\Support\HoraBr::de($q->created_at) }}</p>

                <p class="text-sm mt-2">
                    <span class="adm-secundario">Conversa:</span>
                    @if($q->reuniao_em)
                        <strong>marcada {{ \App\Support\HoraBr::de($q->reuniao_em) }}</strong>
                    @elseif($sugerida)
                        sugeriu {{ $sugerida->format('d/m/Y H:i') }}
                    @elseif($dispLegado !== '')
                        disponível {{ $dispLegado }}
                    @else
,
                    @endif
                    @if(($r['canal_preferido'] ?? null)) · prefere {{ mb_strtolower($rot('canal_preferido')) }} @endif
                </p>

                <dl class="grid sm:grid-cols-2 gap-x-4 gap-y-1 text-sm mt-2">
                    @foreach($perguntas as $campo => $p)
                        @continue(! array_key_exists($campo, $r) || $campo === 'canal_preferido')
                        <dt class="adm-secundario">{{ $p['pergunta'] }}</dt>
                        <dd class="mb-1 sm:mb-0">{{ $rot($campo) }}</dd>
                    @endforeach
                    <dt class="adm-secundario">Site/Instagram</dt>
                    <dd class="break-words">{{ ($r['site_ou_instagram'] ?? '') !== '' ? $r['site_ou_instagram'] : '-' }}</dd>
                    <dt class="adm-secundario">Cadastro</dt>
                    <dd>{{ $u?->persona }} · {{ $u?->objetivo_inicial }} · {{ $u?->volume_consultas_mes }}</dd>
                </dl>
                <p class="text-sm mt-2"><span class="adm-secundario">Quer resolver:</span> {{ $r['resolver_agora'] ?? '' }}</p>

                @if($dups->isNotEmpty())
                    <p class="text-sm mt-2" style="color:var(--ui-tint-amber-text)">
                        Mesmo telefone/CPF/documento: {{ $dups->map(fn ($d) => $d->email.($d->trial_used ? ' (teve trial)' : ''))->join(', ') }}
                    </p>
                @endif
                @if($wa)
                    <a href="{{ $wa }}" target="_blank" rel="noopener" class="text-sm underline mt-2 inline-block">Abrir WhatsApp</a>
                @endif

                @if($aberto)
                    <form method="POST" action="/app/admin/qualificacoes/{{ $q->id }}/triar" class="flex flex-wrap gap-2 items-end mt-3">
                        @csrf
                        <label class="text-sm adm-secundario">Reunião em (Brasília)
                            <input type="datetime-local" name="reuniao_em" value="{{ $valorReuniao }}" class="block border adm-borda rounded px-2 py-1 text-sm">
                        </label>
                        <input type="text" name="observacao" maxlength="1000" placeholder="Observação (opcional)" class="border adm-borda rounded px-2 py-1 text-sm">
                        <button data-admin-button="secondary" name="status" value="reuniao" class="text-sm cursor-pointer">{{ $q->status === 'reuniao' ? 'Remarcar reunião' : 'Marcar reunião' }}</button>
                        <button data-admin-button="secondary" name="status" value="whatsapp" class="text-sm cursor-pointer">WhatsApp</button>
                        @if($q->status === 'respondido')
                            <button data-admin-button="danger" name="status" value="negado" class="text-sm cursor-pointer">Negar</button>
                        @endif
                    </form>
                @endif
                @if(in_array($q->status, ['respondido', 'reuniao', 'whatsapp'], true))
                    {{-- Um botão por trial concedível (o de Integrador saiu em 07/12/2026). --}}
                    <div class="flex flex-wrap gap-2 items-center mt-2">
                        @foreach (\App\Support\TrialOferta::concessiveis() as $tipoTrial => $ofertaTrial)
                            @php $nomeTrial = \App\Support\TrialOferta::planoNomeDe($tipoTrial); @endphp
                            <form method="POST" action="/app/admin/qualificacoes/{{ $q->id }}/concluir" data-confirmar="Aprovar o trial do plano {{ $nomeTrial }} por {{ $ofertaTrial['dias'] }} dias, sem conceder saldo?">
                                @csrf
                                <input type="hidden" name="tipo" value="{{ $tipoTrial }}">
                                <button data-admin-button="{{ $loop->first ? 'primary' : 'secondary' }}" class="{{ $loop->first ? 'btn-cta' : 'text-sm cursor-pointer' }}">Aprovar trial {{ $nomeTrial }} · {{ $ofertaTrial['dias'] }} dias</button>
                            </form>
                        @endforeach
                    </div>
                @endif
                @if($q->observacao_admin)
                    <p class="text-sm adm-secundario mt-2">Obs.: {{ $q->observacao_admin }}</p>
                @endif
                @if($q->valor_atendimento !== null)
                    <p class="text-sm adm-secundario mt-1">Trial aprovado em {{ \App\Support\HoraBr::de($q->concluido_em, 'd/m/Y') }}</p>
                @endif
            </aside>
        @empty
            <aside class="bloco"><p>Selecione uma solicitação para revisar as respostas e o contexto.</p></aside>
        @endforelse
        </div>
    </div>
</div>
