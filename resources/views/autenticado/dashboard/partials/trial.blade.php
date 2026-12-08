{{-- Faixa de trial do dashboard.

     Refeita em 2026-08-12. A anterior empilhava duas barras de 3px ("Tempo 12/14d" e "Saldo
     R$/R$") num grid improvisado e, quando o trial acabava, virava um parágrafo solto SEM botão —
     o único momento em que a conversão importa era o único sem call to action.

     O que a versão atual assume:
       · uma métrica lidera (dias restantes), o resto é apoio — duas barras concorrendo entre si
         não dizem qual acabou primeiro, que é a única pergunta do bloco;
       · a barra desenhada é a do SALDO, porque é ela que trava a próxima consulta. O tempo vira
         texto ("expira em"), que é como o usuário raciocina sobre prazo;
       · os dois estados (ativo e encerrado) terminam no mesmo lugar: um botão.

     Atenção ao redigir: o texto NUNCA promete que o saldo promocional sobrevive ao vencimento —
     ele não sobrevive. Ver App\Services\SaldoService. --}}
@php
    $trialOn = $trialResumo['is_active'] ?? false;
    $tExp = $trialResumo['expires_at'] ?? null;
    $tDiasRest = (int) ($trialResumo['days_remaining'] ?? 0);
    $tGranted = (float) ($trialResumo['granted'] ?? 0);
    $tRem = (float) ($trialResumo['remaining'] ?? 0);
    $tCredPct = $tGranted > 0 ? max(2, min(100, (int) round($tRem / $tGranted * 100))) : 0;
    // Saldo acabando é o aviso que muda o comportamento; o vermelho fica reservado pra ele.
    $trialManual = \App\Support\TrialOferta::ehManual(auth()->user()->accountOwner()->trial_source);
    $tAcabando = $trialOn && ($trialManual ? $tDiasRest <= 1 : $tCredPct <= 20);
    $tHex = ! $trialOn ? '#b45309' : ($tAcabando ? '#b91c1c' : '#1e4679');
@endphp

<div data-trial-banner class="bg-white rounded border border-gray-300 overflow-hidden mb-4 sm:mb-6">
    <div class="bg-gray-50 px-4 py-2 border-b border-gray-200 flex items-center gap-2">
        <span class="w-1.5 h-1.5 rounded-full shrink-0" style="background-color:{{ $tHex }};"></span>
        <span class="text-base font-semibold text-gray-900">
            {{ $trialOn ? 'Período de teste' : 'Teste encerrado' }}
        </span>
    </div>

    <div class="px-4 py-4 flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between sm:gap-6">
        @if($trialOn)
            <div class="min-w-0 flex-1 flex flex-col gap-3 sm:flex-row sm:items-center sm:gap-8">
                <div class="shrink-0">
                    <p class="text-2xl font-bold leading-none" style="color:{{ $tHex }};">
                        {{ $tDiasRest }}<span class="ml-1 text-sm font-semibold text-gray-500">{{ $tDiasRest === 1 ? 'dia' : 'dias' }}</span>
                    </p>
                    <p class="text-sm text-gray-500 mt-1.5">Expira em {{ optional($tExp)->format('d/m/Y') }}</p>
                </div>

                @if($trialManual)
                    @php $trialFonte = auth()->user()->accountOwner()->trial_source; @endphp
                    @if ($trialFonte === \App\Support\TrialOferta::MANUAL_INTEGRADOR)
                        <p class="text-base text-gray-700">Benefícios do plano {{ \App\Support\TrialOferta::planoNomeDe($trialFonte) }} até a data indicada: acesso à API, preço de assinante por requisição e taxa reduzida de cartório. O emolumento do cartório é cobrado à parte.</p>
                    @else
                        <p class="text-base text-gray-700">Benefícios do plano {{ \App\Support\TrialOferta::planoNomeDe($trialFonte) }} até a data indicada. {{ \App\Support\Planos\EscadaPlanos::cotaDiaria() ? 'Certidões usam a mesma cota de consultas do dia; consultas além da cota, fontes de terceiros e cartórios são cobrados à parte.' : 'Certidões usam a cota de ordinárias; extraordinárias e cartórios são cobrados à parte.' }}</p>
                    @endif
                @else
                <div class="min-w-0 flex-1 max-w-sm">
                    <div class="flex items-baseline justify-between gap-3">
                        <span class="text-sm font-semibold text-gray-900">@brl(($tRem))</span>
                        <span class="text-sm text-gray-500">de @brl(($tGranted)) em saldo de teste</span>
                    </div>
                    <div class="mt-2 rounded-full overflow-hidden" style="height:4px;background-color:var(--ui-surface-strong);">
                        <div style="height:100%;width:{{ $tCredPct }}%;background-color:{{ $tHex }};"></div>
                    </div>
                    @if($tAcabando)
                        <p class="mt-2 text-sm font-medium" style="color:var(--ui-tint-red-text);">Saldo de teste quase no fim.</p>
                    @endif
                </div>
                @endif
            </div>
        @else
            <div class="min-w-0 flex-1">
                <p class="text-sm font-semibold text-gray-900">Seu período de teste terminou</p>
                <p class="text-sm text-gray-500 mt-1">
                    Encerrado em {{ optional($tExp)->format('d/m/Y') }}. Adicione saldo para voltar às consultas pagas, crédito comprado não expira.
                </p>
            </div>
        @endif

        <a href="/app/planos" data-link
           class="shrink-0 inline-flex items-center justify-center min-h-[40px] px-4 py-2 rounded text-sm font-semibold text-white hover:opacity-90 transition-opacity"
           style="background-color:{{ $tHex }};">
            {{ $trialOn ? 'Ver planos' : 'Adicionar saldo' }}
        </a>
    </div>
</div>
