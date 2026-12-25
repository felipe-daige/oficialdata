{{--
    Um pedido de trial na gaveta de Hoje: quem pediu, as respostas numa linha e as duas ações, que
    postam nas rotas de sempre (qualificacoes.concluir e qualificacoes.triar) e voltam para Hoje.
    Recebe $q (TrialQualificacao com user e account), $ofertas (tipo => nome, dias) e $gaveta (id).
--}}
@php
    $u = $q->user;
    $r = (array) $q->respostas;
    // Resposta múltipla vira lista; envios antigos guardam string solta. Os dois leem igual.
    $resumo = collect((array) config('bonus_qualificacao.perguntas'))
        ->filter(fn ($p, $campo) => filled($r[$campo] ?? null))
        ->map(fn ($p, $campo) => collect((array) $r[$campo])->map(fn ($v) => $p['opcoes'][$v] ?? $v)->join(', '))
        ->join(' · ');
    $sugerida = isset($r['reuniao_sugerida'])
        ? \Carbon\CarbonImmutable::createFromFormat('Y-m-d H:i', $r['reuniao_sugerida'], \App\Support\HoraBr::FUSO)
        : null;
    $reuniao = $q->reuniao_em ? \App\Support\HoraBr::de($q->reuniao_em, 'Y-m-d\TH:i') : $sugerida?->format('Y-m-d\TH:i');
    [$situacao, $corSituacao] = match ($q->status) {
        \App\Models\TrialQualificacao::REUNIAO => ['Reunião '.\App\Support\HoraBr::de($q->reuniao_em, 'd/m').' às '.\App\Support\HoraBr::de($q->reuniao_em, 'H:i'), 'az'],
        \App\Models\TrialQualificacao::WHATSAPP => ['Em conversa pelo WhatsApp', 'az'],
        default => ['Respondido', 'at'],
    };
@endphp
<article class="bloco adm-pedido" id="trial-{{ $q->id }}">
    <div class="ln">
        <span class="ic">@include('admin.partials.icone', ['nome' => 'predio', 'tamanho' => 20])</span>
        <div class="tx">
            <span class="dd">{{ $q->account?->nome ?: trim($u?->name.' '.$u?->sobrenome) }}</span>
            <span class="rt">{{ trim($u?->name.' '.$u?->sobrenome) }} · {{ $u?->email }}@if ($u?->telefone) · {{ $u->telefone }}@endif · pediu em {{ \App\Support\HoraBr::de($q->created_at, 'd/m') }}</span>
        </div>
        <span class="chip {{ $corSituacao }}">{{ $situacao }}</span>
    </div>
    <div class="adm-pedido-corpo">
        @if ($resumo !== '')
            <p>{{ $resumo }}</p>
        @endif
        @if (filled($r['resolver_agora'] ?? null))
            <p class="rt">Quer resolver: {{ $r['resolver_agora'] }}</p>
        @endif

        <div class="adm-acoes">
            @foreach ($ofertas as $tipo => $oferta)
                <form method="post" action="{{ route('app.admin.qualificacoes.concluir', $q) }}">
                    @csrf
                    <input type="hidden" name="_gaveta" value="{{ $gaveta }}">
                    <input type="hidden" name="tipo" value="{{ $tipo }}">
                    <button type="submit" class="{{ $loop->first ? 'bp' : 'ac' }}">Aprovar trial {{ $oferta['nome'] }}, {{ $oferta['dias'] }} dias</button>
                </form>
            @endforeach
        </div>

        <form class="adm-campos" method="post" action="{{ route('app.admin.qualificacoes.triar', $q) }}">
            @csrf
            <input type="hidden" name="_gaveta" value="{{ $gaveta }}">
            <label>Atendimento
                <select name="status">
                    <option value="{{ \App\Models\TrialQualificacao::WHATSAPP }}" @selected($q->status === \App\Models\TrialQualificacao::WHATSAPP)>Conversar pelo WhatsApp</option>
                    <option value="{{ \App\Models\TrialQualificacao::REUNIAO }}" @selected($q->status === \App\Models\TrialQualificacao::REUNIAO)>{{ $q->status === \App\Models\TrialQualificacao::REUNIAO ? 'Remarcar a reunião' : 'Marcar reunião' }}</option>
                    @if ($q->status === \App\Models\TrialQualificacao::RESPONDIDO)
                        <option value="{{ \App\Models\TrialQualificacao::NEGADO }}">Negar o pedido</option>
                    @endif
                </select>
            </label>
            <label>Reunião em (Brasília)
                <input type="datetime-local" name="reuniao_em" value="{{ $reuniao }}">
            </label>
            <label class="adm-campo-largo">Observação, opcional
                <input type="text" name="observacao" maxlength="1000" value="{{ $q->observacao_admin }}">
            </label>
            <button type="submit" class="ac">Marcar atendimento</button>
        </form>
    </div>
</article>
