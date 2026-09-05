{{-- Fila do ATENDIMENTO ASSISTIDO. É a única tela que sabe que a fonte é manual — o cliente vê
     a mesma coisa que vê em qualquer outra fonte. Ver AdminAtendimentoAssistidoController. --}}
<div class="min-h-screen bg-gray-100">
    <div class="admin-page w-full px-4 sm:px-6 lg:px-8 py-4 sm:py-8">
        <div class="mb-4 sm:mb-6">
            <h1 class="text-lg sm:text-xl font-bold text-gray-900 uppercase tracking-wide">Admin — Atendimento assistido</h1>
            <p class="text-xs text-gray-500 mt-0.5">
                Pedidos já <strong>pagos</strong> de fontes cuja origem não tem porta automática — o requerimento é
                protocolado por nós. Cada linha é um cliente esperando: protocole, registre o número e, quando o
                documento chegar, entregue por aqui. Se a origem mandar o PDF para o e-mail do pedido, o robô entrega
                sozinho e a linha some.
            </p>
        </div>

        @include('autenticado.admin.partials.nav', ['tab' => 'atendimento-assistido'])

        @if(session('status'))
            <div class="bg-white rounded border border-gray-300 border-l-4 mb-4 p-3 text-sm text-gray-700" style="border-left-color:var(--ui-tint-green-text)">{{ session('status') }}</div>
        @endif
        @if($errors->any())
            <div class="bg-white rounded border border-gray-300 border-l-4 mb-4 p-3 text-sm text-gray-700" style="border-left-color:var(--ui-tint-red-text)">{{ $errors->first() }}</div>
        @endif

        <h2 class="text-sm font-bold text-gray-900 uppercase tracking-wide mb-2">Na fila ({{ $abertos->count() }})</h2>

        @forelse($abertos as $pedido)
            @php
                $correlacao = (array) ($pedido->correlacao ?? []);
                $protocolo = trim((string) ($correlacao['protocolo'] ?? ''));
                // Dias CORRIDOS desde o pedido: é o relógio do cliente, e o que diz se esta linha
                // virou urgência. O prazo do IEF é de 30 dias. `(int)` porque `diffInDays` devolve
                // FLOAT — um pedido feito há minutos imprimia "5.68E-5 dia(s)" na fila.
                $dias = (int) ($pedido->solicitado_em?->diffInDays(now()) ?? 0);
                // 🔴 O aviso olha a DEADLINE do pedido, não a idade dele. O relógio reinicia quando
                // o operador protocola (o prazo do órgão conta do requerimento), então "25 dias de
                // vida" deixou de significar "5 dias para vencer" — um pedido protocolado tarde
                // ficaria carimbado de urgente com um mês inteiro pela frente, e o carimbo que
                // aparece sempre não é aviso, é ruído.
                $prazo = $pedido->proxima_verificacao_em;
                $restam = $prazo !== null ? (int) ceil(now()->diffInDays($prazo, false)) : null;
                $atrasado = $restam !== null && $restam <= 5;
            @endphp
            <div class="bg-white border border-gray-300 border-l-4 rounded mb-3 p-3" style="border-left-color: {{ $atrasado ? 'var(--ui-tint-amber-text)' : ($protocolo !== '' ? 'var(--ui-tint-green-text)' : 'var(--ui-text-muted)') }}">
                <div class="flex flex-wrap items-baseline justify-between gap-2">
                    <div class="min-w-0">
                        <p class="text-sm font-semibold text-gray-900">
                            #{{ $pedido->id }} · {{ $nomeFonte($pedido->tipo) }}
                        </p>
                        <p class="text-[12px] text-gray-600 mt-0.5">
                            Alvo <span class="font-mono">{{ $pedido->alvo_documento }}</span>
                            @if(! empty($correlacao['email_envio']))
                                · e-mail do pedido <span class="font-mono">{{ $correlacao['email_envio'] }}</span>
                            @endif
                        </p>
                        <p class="text-[11px] text-gray-500 mt-0.5">
                            Pedido em {{ \App\Support\HoraBr::de($pedido->solicitado_em) }}
                            · há {{ $dias }} dia(s)
                            @if($restam !== null)
                                · {{ $restam >= 0 ? "vence em {$restam} dia(s)" : 'PRAZO VENCIDO' }}
                            @endif
                            @if($protocolo !== '')
                                · protocolo <span class="font-mono">{{ $protocolo }}</span>
                            @else
                                · <strong>ainda não protocolado</strong>
                            @endif
                        </p>
                    </div>
                    @if($atrasado)
                        <span class="text-[11px] font-semibold px-2 py-0.5 rounded text-white" style="background-color:#b45309">PRAZO ESTOURANDO</span>
                    @endif
                </div>

                <div class="mt-3 grid gap-3 lg:grid-cols-2">
                    {{-- 1. Protocolar: começa o prazo, não o encerra. --}}
                    <form method="POST" action="{{ route('app.admin.atendimento-assistido.protocolar', $pedido) }}" class="border border-gray-200 rounded p-2">
                        @csrf
                        <p class="text-[11px] font-semibold text-gray-700 uppercase tracking-wide mb-2">1 · Registrar protocolo</p>

                        <label class="block text-[11px] text-gray-600 mb-0.5" for="protocolo-{{ $pedido->id }}">Nº do processo no SEI</label>
                        <input id="protocolo-{{ $pedido->id }}" type="text" name="protocolo" required maxlength="120"
                               placeholder="ex.: 2090.01.0001234/2026-11" value="{{ $protocolo }}"
                               class="w-full text-sm border border-gray-300 rounded px-2 py-1.5">

                        <label class="block text-[11px] text-gray-600 mt-2 mb-0.5" for="obs-{{ $pedido->id }}">Observação <span class="text-gray-400">(opcional)</span></label>
                        <input id="obs-{{ $pedido->id }}" type="text" name="observacao" maxlength="500"
                               placeholder="unidade do IEF, pendência…"
                               class="w-full text-sm border border-gray-300 rounded px-2 py-1.5">

                        <button type="submit" class="mt-3 text-xs font-semibold text-white px-3 py-1.5 rounded cursor-pointer" style="background-color:var(--ui-action)">Salvar protocolo</button>
                        <p class="mt-1.5 text-[10px] text-gray-500 leading-snug">Registrar não encerra o pedido — o prazo começa aqui.</p>
                    </form>

                    @include('autenticado.admin.atendimento-assistido._entregar', ['pedido' => $pedido])
                </div>
            </div>
        @empty
            <div class="bg-white border border-gray-300 rounded p-4 text-sm text-gray-600">
                Nenhum pedido na fila. Quando um cliente comprar uma fonte de atendimento assistido, ela aparece aqui.
            </div>
        @endforelse

        {{-- 🔴 Documento de origem humana chega quando chega. O prazo estourar não apaga o pedido:
             o cliente já foi estornado (e o card dele já diz isso), mas o requerimento continua no
             órgão e a DAE já foi paga. Entregar aqui NÃO recobra — só põe o documento na mão de
             quem pagou por ele. --}}
        @if($expirados->isNotEmpty())
            <h2 class="text-sm font-bold text-gray-900 uppercase tracking-wide mt-6 mb-1">Prazo vencido — ainda dá para entregar ({{ $expirados->count() }})</h2>
            <p class="text-[11px] text-gray-500 mb-2">
                O valor já voltou ao saldo do cliente e <strong>não há nova cobrança</strong>. Se o documento chegou,
                entregue: ele foi pago e é dele.
            </p>

            @foreach($expirados as $pedido)
                @php $correlacao = (array) ($pedido->correlacao ?? []); @endphp
                <div class="bg-white border border-gray-300 border-l-4 rounded mb-3 p-3" style="border-left-color:var(--ui-tint-amber-text)">
                    <p class="text-sm font-semibold text-gray-900">#{{ $pedido->id }} · {{ $nomeFonte($pedido->tipo) }}</p>
                    <p class="text-[12px] text-gray-600 mt-0.5">
                        Alvo <span class="font-mono">{{ $pedido->alvo_documento }}</span>
                        @if(! empty($correlacao['protocolo']))
                            · protocolo <span class="font-mono">{{ $correlacao['protocolo'] }}</span>
                        @endif
                        @if(! empty($correlacao['email_envio']))
                            · e-mail do pedido <span class="font-mono">{{ $correlacao['email_envio'] }}</span>
                        @endif
                    </p>
                    <p class="text-[11px] text-gray-500 mt-0.5">
                        Encerrado em {{ \App\Support\HoraBr::de($pedido->concluido_em) }} · {{ $pedido->erro }}
                    </p>

                    <div class="mt-3">
                        @include('autenticado.admin.atendimento-assistido._entregar', ['pedido' => $pedido, 'passo' => ''])
                    </div>
                </div>
            @endforeach
        @endif

        @if($concluidos->isNotEmpty())
            <h2 class="text-sm font-bold text-gray-900 uppercase tracking-wide mt-6 mb-2">Encerrados recentes</h2>
            <div class="bg-white border border-gray-300 rounded divide-y divide-gray-200">
                @foreach($concluidos as $pedido)
                    <div class="px-3 py-2 text-[12px] text-gray-700 flex flex-wrap justify-between gap-2">
                        <span>#{{ $pedido->id }} · {{ $nomeFonte($pedido->tipo) }} · <span class="font-mono">{{ $pedido->alvo_documento }}</span></span>
                        <span class="{{ $pedido->estado === 'falhou' ? 'text-red-700' : 'text-emerald-700' }}">
                            {{ $pedido->estado === 'falhou' ? 'falhou/estornado' : ($pedido->status_certidao ?: 'entregue') }}
                            · {{ \App\Support\HoraBr::de($pedido->concluido_em) }}
                        </span>
                    </div>
                @endforeach
            </div>
        @endif
    </div>
</div>
