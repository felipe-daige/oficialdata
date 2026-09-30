{{-- Fila do BÔNUS DE QUALIFICAÇÃO. Ver AdminQualificacoesController e docs/produtos/bonus-qualificacao.md. --}}
<div class="min-h-screen bg-gray-100">
    <div class="admin-page w-full px-4 sm:px-6 lg:px-8 py-4 sm:py-8">
        <div class="mb-4 sm:mb-6">
            <h1 class="text-xl sm:text-2xl font-bold text-gray-900">Admin — Bônus de qualificação ({{ $pendentes }} aguardando triagem)</h1>
            <p class="text-sm text-gray-500 mt-0.5">
                Quem respondeu o formulário já recebeu o saldo dele. Aqui você decide se a pessoa merece uma
                reunião, um atendimento pelo WhatsApp ou fica só com o do formulário — e, depois da conversa,
                conclui liberando até @brl($teto).
            </p>
        </div>

        @include('autenticado.admin.partials.nav', ['tab' => 'qualificacoes'])

        @if(session('status'))
            <div class="bg-white rounded border border-gray-300 border-l-4 mb-4 p-3 text-sm text-gray-700" style="border-left-color:var(--ui-tint-green-text)">{{ session('status') }}</div>
        @endif
        @if($errors->any())
            <div class="bg-white rounded border border-gray-300 border-l-4 mb-4 p-3 text-sm text-gray-700" style="border-left-color:var(--ui-tint-red-text)">{{ $errors->first() }}</div>
        @endif

        <div class="flex flex-wrap gap-2 mb-4 text-sm">
            @foreach($filtros as $f)
                <a href="/app/admin/qualificacoes?status={{ $f }}" data-link
                   class="px-3 py-1 rounded border border-gray-300 {{ $status === $f ? 'font-semibold text-gray-900 bg-white' : 'text-gray-600' }}">{{ $f }}</a>
            @endforeach
        </div>

        @forelse($linhas as $q)
            @php
                $u = $q->user;
                $r = (array) $q->respostas;
                // Resposta múltipla vira lista; envios antigos guardam string solta. Os dois leem igual.
                $rot = fn (string $campo) => collect((array) ($r[$campo] ?? []))
                    ->map(fn ($v) => $perguntas[$campo]['opcoes'][$v] ?? $v)->join(', ');
                $fone = preg_replace('/\D/', '', (string) $u?->telefone);
                $wa = $fone !== '' ? 'https://wa.me/55'.$fone.'?text='.rawurlencode('Olá, '.$u->name.'! Aqui é da OficialData, recebemos suas respostas sobre o bônus de saldo.') : null;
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
            <div class="bg-white border border-gray-300 border-l-4 rounded mb-3 p-3" style="border-left-color: {{ $q->status === 'respondido' ? '#1d4ed8' : '#6b7280' }}">
                <div class="flex flex-wrap items-baseline justify-between gap-2">
                    <p class="text-sm font-semibold text-gray-900">#{{ $q->id }} · {{ $u?->name }} {{ $u?->sobrenome }} · {{ $u?->empresa }}</p>
                    <span class="px-2 py-0.5 rounded text-xs font-semibold text-white" style="background-color:#374151">{{ $q->status }}</span>
                </div>
                <p class="text-sm text-gray-600 break-words">{{ $u?->email }} · {{ $u?->telefone }} · {{ \App\Support\HoraBr::de($q->created_at) }}</p>

                <p class="text-sm mt-2">
                    <span class="text-gray-500">Conversa:</span>
                    @if($q->reuniao_em)
                        <strong>marcada {{ \App\Support\HoraBr::de($q->reuniao_em) }}</strong>
                    @elseif($sugerida)
                        sugeriu {{ $sugerida->format('d/m/Y H:i') }}
                    @elseif($dispLegado !== '')
                        disponível {{ $dispLegado }}
                    @else
                        —
                    @endif
                    @if(($r['canal_preferido'] ?? null)) · prefere {{ mb_strtolower($rot('canal_preferido')) }} @endif
                </p>

                <dl class="grid sm:grid-cols-2 gap-x-4 gap-y-1 text-sm mt-2">
                    @foreach($perguntas as $campo => $p)
                        @continue(! array_key_exists($campo, $r) || $campo === 'canal_preferido')
                        <dt class="text-gray-500">{{ $p['pergunta'] }}</dt>
                        <dd class="mb-1 sm:mb-0">{{ $rot($campo) }}</dd>
                    @endforeach
                    <dt class="text-gray-500">Site/Instagram</dt>
                    <dd class="break-words">{{ ($r['site_ou_instagram'] ?? '') !== '' ? $r['site_ou_instagram'] : '—' }}</dd>
                    <dt class="text-gray-500">Cadastro</dt>
                    <dd>{{ $u?->persona }} · {{ $u?->objetivo_inicial }} · {{ $u?->volume_consultas_mes }}</dd>
                </dl>
                <p class="text-sm mt-2"><span class="text-gray-500">Quer resolver:</span> {{ $r['resolver_agora'] ?? '' }}</p>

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
                        <label class="text-sm text-gray-600">Reunião em (Brasília)
                            <input type="datetime-local" name="reuniao_em" value="{{ $valorReuniao }}" class="block border border-gray-300 rounded px-2 py-1 text-sm">
                        </label>
                        <input type="text" name="observacao" maxlength="1000" placeholder="Observação (opcional)" class="border border-gray-300 rounded px-2 py-1 text-sm">
                        <button name="status" value="reuniao" class="border border-gray-300 rounded px-3 py-1 text-sm cursor-pointer">{{ $q->status === 'reuniao' ? 'Remarcar reunião' : 'Marcar reunião' }}</button>
                        <button name="status" value="whatsapp" class="border border-gray-300 rounded px-3 py-1 text-sm cursor-pointer">WhatsApp</button>
                        @if($q->status === 'respondido')
                            <button name="status" value="negado" class="border border-gray-300 rounded px-3 py-1 text-sm cursor-pointer">Negar</button>
                        @endif
                    </form>
                @endif
                @if(in_array($q->status, ['reuniao', 'whatsapp'], true))
                    <form method="POST" action="/app/admin/qualificacoes/{{ $q->id }}/concluir" class="flex flex-wrap gap-2 items-center mt-2">
                        @csrf
                        <label class="text-sm">Liberar R$
                            <input type="number" name="valor" step="0.01" min="0" max="{{ $teto }}" value="{{ $teto }}" class="border border-gray-300 rounded px-2 py-1 w-24 text-sm">
                        </label>
                        <button class="btn-cta">Concluir atendimento</button>
                    </form>
                @endif
                @if($q->observacao_admin)
                    <p class="text-xs text-gray-500 mt-2">Obs.: {{ $q->observacao_admin }}</p>
                @endif
                @if($q->valor_atendimento !== null)
                    <p class="text-xs text-gray-500 mt-1">Atendimento: @brl($q->valor_atendimento) em {{ \App\Support\HoraBr::de($q->concluido_em, 'd/m/Y') }}</p>
                @endif
            </div>
        @empty
            <p class="text-sm text-gray-500">Nada nesta fila.</p>
        @endforelse
    </div>
</div>
