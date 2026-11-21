{{-- Bônus de qualificação (docs/produtos/bonus-qualificacao.md). Formulário para o dono elegível;
     depois do envio a página vira acompanhamento do atendimento. Perguntas, opções e horários vêm
     de config/bonus_qualificacao.php — não escrever pergunta aqui. --}}
@php
    $diasSemana = ['domingo', 'segunda', 'terça', 'quarta', 'quinta', 'sexta', 'sábado'];
    $quando = function ($instante) use ($diasSemana) {
        if ($instante === null) {
            return null;
        }
        $c = \Carbon\CarbonImmutable::instance($instante)->setTimezone(\App\Support\HoraBr::FUSO);

        return $diasSemana[$c->dayOfWeek].', '.$c->format('d/m').' às '.$c->format('H:i');
    };
    $areasCondicionais = collect($perguntas ?? [])->pluck('se')->filter()->unique();
@endphp
<style>
    .bq { max-width: 48rem; }
    .bq-cartao { background: var(--ui-surface); border: 1px solid var(--ui-border); border-radius: 6px; }
    .bq-extrato { display: grid; grid-template-columns: 1fr auto; row-gap: .5rem; column-gap: 1rem; font-variant-numeric: tabular-nums; }
    .bq-extrato dt { color: var(--ui-text-muted); font-size: .875rem; }
    .bq-extrato dd { color: var(--ui-text); font-size: .9375rem; font-weight: 600; text-align: right; white-space: nowrap; }
    .bq-extrato .bq-total { border-top: 1px solid var(--ui-border); padding-top: .625rem; margin-top: .125rem; }
    .bq-extrato dd.bq-total { font-size: 1.5rem; line-height: 1.1; color: var(--ui-tint-green-text); }
    .bq-extrato .bq-pendente { color: var(--ui-text-faint); font-weight: 500; }
    .bq-secao-num { display: inline-flex; align-items: center; justify-content: center; width: 1.75rem; height: 1.75rem; flex: 0 0 auto;
        border-radius: 999px; background: var(--ui-action-solido, var(--ui-action)); color: #fff; font-size: .875rem; font-weight: 700; }
    .bq-opcoes { display: grid; grid-template-columns: repeat(auto-fill, minmax(min(100%, 12rem), 1fr)); gap: .5rem; }
    .bq-opcao { display: flex; align-items: center; gap: .625rem; min-height: 44px; padding: .5rem .75rem; cursor: pointer;
        border: 1px solid var(--ui-border); border-radius: 6px; background: var(--ui-surface); color: var(--ui-text); font-size: .875rem; line-height: 1.3; }
    .bq-opcao input { accent-color: var(--ui-action); width: 1.05rem; height: 1.05rem; flex: 0 0 auto; margin: 0; }
    .bq-opcao:hover { border-color: var(--ui-border-strong); }
    .bq-opcao:has(input:checked) { border-color: var(--ui-action); background: var(--ui-tint-action-bg); color: var(--ui-tint-action-text); font-weight: 600; }
    .bq-opcao:has(input:focus-visible) { outline: 2px solid var(--ui-focus); outline-offset: 2px; }
    .bq-campo { width: 100%; min-height: 44px; border: 1px solid var(--ui-border); border-radius: 6px; padding: .5rem .75rem;
        background: var(--ui-surface); color: var(--ui-text); font-size: 1rem; }
    .bq-campo:focus-visible { outline: 2px solid var(--ui-focus); outline-offset: 1px; }
    .bq-legenda { font-size: .9375rem; font-weight: 600; color: var(--ui-text); }
    .bq-dica { font-size: .875rem; color: var(--ui-text-muted); font-weight: 400; }
    .bq-dica-multi { display: block; }
    @@media (min-width: 640px) { .bq-dica-multi { display: inline; margin-left: .25rem; } }
    .bq-erro { font-size: .875rem; margin-top: .375rem; color: var(--ui-tint-red-text); }
    /* Pergunta de área só aparece quando a área está marcada. O servidor faz a mesma conta. */
    .bq-form [data-se] { display: none; }
    @foreach($areasCondicionais as $area)
    .bq-form:has(input[name="area_atuacao[]"][value="{{ $area }}"]:checked) [data-se="{{ $area }}"] { display: block; }
    @endforeach
    .bq-aviso { border: 1px solid var(--ui-tint-amber-border); border-left: 4px solid var(--ui-tint-amber-text); background: var(--ui-tint-amber-bg); border-radius: 6px; }
</style>

<div class="min-h-screen bg-gray-100">
    <div class="w-full px-4 sm:px-6 lg:px-8 py-4 sm:py-8 space-y-5">

        <x-abas-pagina familia="financeiro" atual="bonus"
            :descricao="'Solicite um trial de '.config('trial.validade_dias').' dias do plano '.\App\Support\TrialOferta::plano().'. A liberação depende da aprovação do administrador.'" />

        @if(session('success'))
            <div class="bq bg-white rounded border border-gray-300 border-l-4 p-3 text-sm text-gray-700" style="border-left-color:var(--ui-tint-green-text)">{{ session('success') }}</div>
        @endif

        @php
            $avisoEmolumento = '<div class="bq-aviso p-3 text-sm">'
                .'<p class="font-semibold" style="color:var(--ui-text)">Serviços cobrados à parte</p>'
                .'<p class="mt-1" style="color:var(--ui-text-soft)">Pesquisa prévia de imóveis, visualização de matrícula, certidão de inteiro teor e consulta de protestos (Cenprot) só são liberadas depois do primeiro depósito de saldo na conta.</p>'
                .'</div>';
        @endphp

        @if($qualificacao)
            @php
                $estado = match ($qualificacao->status) {
                    'respondido' => ['Em análise', '#1d4ed8', 'Recebemos suas respostas. Aguarde a aprovação manual do administrador.'],
                    'reuniao' => ['Conversa marcada', '#6d28d9', null],
                    'whatsapp' => ['Atendimento pelo WhatsApp', '#047857', 'Vamos te chamar pelo WhatsApp.'],
                    'concluido' => \App\Support\TrialOferta::ehManual($qualificacao->user->trial_source)
                        ? ['Trial aprovado', '#047857', 'O administrador aprovou seu trial.']
                        : ['Atendimento concluído', '#047857', 'Seu atendimento foi concluído.'],
                    default => ['Analisado', '#374151', 'Seu pedido foi analisado. Você pode continuar no Gratuito ou contratar um plano.'],
                };
                $sugerida = data_get($qualificacao->respostas, 'reuniao_sugerida');
                $sugeridaEm = $sugerida ? \Carbon\CarbonImmutable::createFromFormat('Y-m-d H:i', $sugerida, \App\Support\HoraBr::FUSO) : null;
                $canal = $perguntas['canal_preferido']['opcoes'][data_get($qualificacao->respostas, 'canal_preferido')] ?? null;
            @endphp
            <div class="bq bq-cartao p-4 sm:p-6 space-y-4">
                <span class="inline-block px-2 py-0.5 rounded text-sm font-semibold text-white" style="background-color: {{ $estado[1] }}">{{ $estado[0] }}</span>

                @if($qualificacao->status === 'reuniao' && $qualificacao->reuniao_em)
                    <div>
                        <p class="text-sm" style="color:var(--ui-text-muted)">Sua conversa com a gente</p>
                        <p class="text-xl font-semibold mt-1" style="color:var(--ui-text)">{{ ucfirst($quando($qualificacao->reuniao_em)) }}</p>
                        @if($canal)
                            <p class="text-sm mt-1" style="color:var(--ui-text-soft)">{{ $canal }}. Se precisar mudar, fale com o suporte.</p>
                        @endif
                    </div>
                @else
                    <p style="color:var(--ui-text)">{{ $estado[2] ?? 'Vamos confirmar o horário da conversa.' }}</p>
                    @if($qualificacao->status === 'respondido' && $sugeridaEm)
                        <p class="text-sm" style="color:var(--ui-text-soft)">Você sugeriu {{ $quando($sugeridaEm) }}{{ $canal ? ', por '.mb_strtolower($canal) : '' }}.</p>
                    @endif
                @endif

                @if($qualificacao->concluido_em && \App\Support\TrialOferta::ehManual($qualificacao->user->trial_source))
                    <p class="text-base" style="color:var(--ui-text)">Trial do plano {{ \App\Support\TrialOferta::planoNomeDe($qualificacao->user->trial_source) }}: {{ \App\Support\HoraBr::de($qualificacao->user->trial_started_at, 'd/m/Y H:i') }} até {{ \App\Support\HoraBr::de($qualificacao->user->trial_expires_at, 'd/m/Y H:i') }}. Sem bônus de saldo.</p>
                @endif

                {!! $avisoEmolumento !!}

                <a href="/app/dashboard" data-link class="btn-cta inline-block w-full sm:w-auto text-center">Acessar a plataforma</a>
            </div>
        @elseif(! $elegivel)
            <div class="bq bq-cartao p-4 sm:p-6" style="color:var(--ui-text)">
                Esta conta já utilizou o trial ou já possui um pedido registrado. Para continuar consultando,
                <a href="/app/saldo" data-link class="underline">adicione saldo</a> ou
                <a href="/app/planos" data-link class="underline">veja os planos</a>.
            </div>
        @elseif(! $emailConfirmado)
            <div class="bq bq-cartao p-4 sm:p-6" style="color:var(--ui-text)">
                Confirme seu e-mail para liberar o formulário. Você pode reenviar a confirmação em
                <a href="/app/perfil" data-link class="underline">Minha conta</a>.
            </div>
        @elseif(! $celularConfirmado)
            <div class="bq bq-cartao p-4 sm:p-6" style="color:var(--ui-text)">
                Confirme seu WhatsApp para liberar o formulário.
                <a href="/app/verificar-contato?opcional=1&amp;voltar=/app/ganhe-saldo" data-abrir-confirmar-whatsapp class="underline font-semibold">Confirmar WhatsApp</a>.
            </div>
        @else
            <div class="bq bq-cartao p-4 sm:p-6">
                <h2 class="text-lg sm:text-xl font-semibold" style="color:var(--ui-text)">Solicite {{ config('trial.validade_dias') }} dias do plano {{ \App\Support\TrialOferta::plano() }}</h2>
                <p class="text-base mt-2" style="color:var(--ui-text-muted)">Responda o formulário. O administrador analisa seu pedido e decide a liberação. O prazo começa na aprovação; não há bônus de saldo.</p>
                <div class="mt-4">{!! $avisoEmolumento !!}</div>
            </div>

            <form data-bonus-formulario method="POST" action="/app/ganhe-saldo" class="bq bq-form space-y-5">
                @csrf
                @foreach($secoes as $secao => $tituloSecao)
                    <section class="bq-cartao p-4 sm:p-6 space-y-6" aria-labelledby="bq-secao-{{ $secao }}">
                        <h3 id="bq-secao-{{ $secao }}" class="flex items-center gap-3 text-base font-semibold" style="color:var(--ui-text)">
                            <span class="bq-secao-num">{{ $loop->iteration }}</span>{{ $tituloSecao }}
                        </h3>

                        @foreach($perguntas as $campo => $p)
                            @continue($p['secao'] !== $secao)
                            @php
                                $multipla = ! empty($p['multipla']);
                                $marcados = array_map('strval', (array) old($campo, []));
                            @endphp
                            <fieldset @isset($p['se']) data-se="{{ $p['se'] }}" @endisset>
                                <legend class="bq-legenda mb-2">
                                    {{ $p['pergunta'] }}
                                    @if($multipla)<span class="bq-dica bq-dica-multi">Pode marcar mais de uma.</span>@endif
                                </legend>
                                <div class="bq-opcoes">
                                    @foreach($p['opcoes'] as $valor => $rotulo)
                                        <label class="bq-opcao">
                                            <input type="{{ $multipla ? 'checkbox' : 'radio' }}" name="{{ $campo }}{{ $multipla ? '[]' : '' }}" value="{{ $valor }}"
                                                @checked(in_array((string) $valor, $marcados, true))>
                                            <span>{{ $rotulo }}</span>
                                        </label>
                                    @endforeach
                                </div>
                                @error($campo)<p class="bq-erro">{{ $message }}</p>@enderror
                            </fieldset>
                        @endforeach

                        @if($secao === 'voce')
                            <label class="block">
                                <span class="bq-legenda">Site ou Instagram <span class="bq-dica">(opcional)</span></span>
                                <input type="text" name="site_ou_instagram" maxlength="200" value="{{ old('site_ou_instagram') }}" class="bq-campo mt-2" autocomplete="url">
                            </label>
                        @elseif($secao === 'consultas')
                            <label class="block">
                                <span class="bq-legenda">O que você quer resolver agora?</span>
                                <span class="bq-dica block">Um caso real ajuda a gente a preparar a conversa. Ex.: certidões de 30 clientes todo mês.</span>
                                <textarea name="resolver_agora" maxlength="1000" rows="3" class="bq-campo mt-2">{{ old('resolver_agora') }}</textarea>
                                @error('resolver_agora')<p class="bq-erro">{{ $message }}</p>@enderror
                            </label>
                        @elseif($secao === 'conversa')
                            <fieldset>
                                <legend class="bq-legenda">Sugira um horário para a conversa</legend>
                                <p class="bq-dica mb-2">De segunda a sexta. A gente confirma o horário nesta página.</p>
                                <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                                    <label class="block">
                                        <span class="bq-dica">Dia</span>
                                        <input type="date" name="reuniao_data" value="{{ old('reuniao_data') }}" min="{{ $janelaReuniao[0] }}" max="{{ $janelaReuniao[1] }}" class="bq-campo mt-1">
                                        @error('reuniao_data')<p class="bq-erro">{{ $message }}</p>@enderror
                                    </label>
                                    <label class="block">
                                        <span class="bq-dica">Hora (Brasília)</span>
                                        <select name="reuniao_hora" class="bq-campo mt-1">
                                            <option value="">Escolha</option>
                                            @foreach($horarios as $h)
                                                <option value="{{ $h }}" @selected(old('reuniao_hora') === $h)>{{ $h }}</option>
                                            @endforeach
                                        </select>
                                        @error('reuniao_hora')<p class="bq-erro">{{ $message }}</p>@enderror
                                    </label>
                                </div>
                            </fieldset>
                        @endif
                    </section>
                @endforeach

                @error('bonus')<p class="bq-erro">{{ $message }}</p>@enderror
                <button type="submit" class="btn-cta w-full sm:w-auto">Enviar pedido de trial</button>
            </form>
        @endif
    </div>
</div>
