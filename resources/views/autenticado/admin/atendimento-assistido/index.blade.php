{{-- Fila do ATENDIMENTO ASSISTIDO. É a única tela que sabe que a fonte é manual — o cliente vê
     a mesma coisa que vê em qualquer outra fonte. Ver AdminAtendimentoAssistidoController. --}}
<div class="min-h-screen bg-gray-100">
    <div class="admin-page w-full px-4 sm:px-6 lg:px-8 py-4 sm:py-8">
        <div class="mb-4 sm:mb-6">
            <h1 class="text-xl sm:text-2xl font-bold text-gray-900">Admin — Atendimento assistido</h1>
            <p class="text-sm text-gray-500 mt-0.5">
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

        @include('autenticado.admin.atendimento-assistido._orcamentos-tjgo', ['orcamentosTjgo' => $orcamentosTjgo ?? collect()])
        <h2 class="text-sm font-bold text-gray-900 mb-2">Na fila ({{ $abertos->count() }})</h2>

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
                        @php
                            // 🔴 QUEM PEDIU e SOBRE QUEM. A fila mostrava só o documento do alvo, e
                            // faltavam as duas pontas que decidem o trabalho: o CLIENTE que está
                            // esperando (é a quem o operador liga quando a origem pede algo a mais,
                            // e é o nome que dá prioridade a uma linha) e o NOME do alvo — número
                            // de 14 dígitos não diz de quem é a certidão que se vai pedir.
                            $alvoNome = trim((string) ($pedido->participante->razao_social
                                ?? $pedido->cliente->razao_social ?? ''));
                            $quem = $pedido->user;
                        @endphp

                        @php
                            // 🔴 O PRIMEIRO campo do operador é o SUJEITO da consulta — o que se
                            // digita na origem. Na UNAI é o imóvel, não o CNPJ do consulente; no
                            // óbito é o nome do falecido. O card liderava com `alvo_documento` e
                            // mandava procurar o sujeito no rodapé: destaque num número que não
                            // pesquisa nada naquele portal. Ver `FonteAtendimentoAssistido`.
                            $campos = (array) ($pedido->alvo_contexto['operador'] ?? []);
                            $sujeitoRotulo = array_key_first($campos);
                            $sujeitoValor = $sujeitoRotulo !== null ? $campos[$sujeitoRotulo] : null;
                        @endphp

                        @if($sujeitoValor !== null)
                            <p class="text-sm mt-1">
                                <span class="text-gray-500">Investigar na origem —</span>
                                <span class="text-gray-500">{{ $sujeitoRotulo }}:</span>
                                <strong class="font-mono text-base text-gray-900">{{ $sujeitoValor }}</strong>
                            </p>
                        @endif

                        <p class="text-sm text-gray-600 mt-0.5">
                            {{-- Em NOME de quem o pedido é feito. É contexto do requerimento, não a
                                 chave de busca — por isso vem depois do sujeito. --}}
                            Em nome de
                            @if($alvoNome !== '')
                                <strong class="text-gray-800">{{ $alvoNome }}</strong>
                            @endif
                            <span class="font-mono">{{ $pedido->alvo_documento }}</span>
                        </p>

                        @if($quem)
                            <p class="text-sm text-gray-600 mt-0.5">
                                Pedido por <strong class="text-gray-800">{{ trim($quem->name.' '.$quem->sobrenome) }}</strong>
                                @if(! empty($quem->empresa))
                                    · {{ $quem->empresa }}
                                @endif
                                {{-- `mailto:` e não `data-link`: rota externa no interceptor do SPA
                                     vira reload e joga o operador para fora da fila. --}}
                                · <a href="mailto:{{ $quem->email }}" class="underline" style="color:var(--ui-action)">{{ $quem->email }}</a>
                            </p>
                        @endif

                        @if(! empty($correlacao['email_envio']))
                            <p class="text-sm text-gray-500 mt-0.5">
                                {{-- Caixa do PEDIDO, não do cliente: é para cá que a origem manda o
                                     PDF, e é ela que o robô lê para casar o documento sozinho. --}}
                                E-mail do pedido (onde a origem responde)
                                <span class="font-mono">{{ $correlacao['email_envio'] }}</span>
                            </p>
                        @endif
                        <p class="text-sm text-gray-500 mt-0.5">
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
                        <span class="text-sm font-semibold px-2 py-0.5 rounded text-white" style="background-color:#b45309">PRAZO ESTOURANDO</span>
                    @endif
                </div>

                @php $r = $roteiro($pedido->tipo); @endphp

                {{-- 🔴 ONDE ENTRAR e COM O QUÊ. Sem este painel a fila mostrava o CPF/CNPJ do
                     consulente e mais nada — e a UNAI e a SVMA são emitidas sobre o IMÓVEL, pelo
                     SQL, que ficava só no lote. Quem fosse protocolar caçava o dado fora da tela.
                     Tudo aqui vem da FONTE (`FonteAtendimentoAssistido`), nunca de lista no blade. --}}
                @if($r || $campos !== [])
                    <div class="mt-3 rounded border border-gray-200 p-3" style="background-color:var(--ui-tint-blue-bg, #f8fafc)">
                        @if($r)
                            <p class="text-sm font-semibold text-gray-700">Onde protocolar</p>
                            <p class="text-sm text-gray-600 mt-0.5">{{ $r['balcao'] }}</p>
                            {{-- Portal de terceiro: `target="_blank"` + `rel="noopener"` e SEM
                                 `data-link` — rota externa no interceptor do SPA vira reload. --}}
                            <a href="{{ $r['portal'] }}" target="_blank" rel="noopener"
                               class="inline-block mt-1.5 text-sm font-semibold underline" style="color:var(--ui-action)">
                                Abrir o portal ↗
                            </a>
                        @endif

                        @if($campos !== [])
                            <p class="text-sm font-semibold text-gray-700 mt-3">O que preencher lá
                                <span class="font-normal text-gray-500">(o primeiro já está em destaque acima)</span>
                            </p>
                            <dl class="mt-1 grid gap-x-4 gap-y-1 sm:grid-cols-2">
                                @foreach($campos as $rotulo => $valor)
                                    <div class="flex gap-2 text-sm">
                                        <dt class="text-gray-500 flex-shrink-0">{{ $rotulo }}:</dt>
                                        <dd class="font-mono text-gray-900 break-all">{{ $valor }}</dd>
                                    </div>
                                @endforeach
                            </dl>
                        @endif

                        @if($r && $r['passos'] !== [])
                            <details class="mt-3">
                                {{-- Colapsado com cara de linha clicável: quem já sabe o caminho não
                                     precisa reler seis passos a cada pedido da fila. --}}
                                <summary class="text-sm font-semibold text-gray-700 cursor-pointer">
                                    Passo a passo ({{ count($r['passos']) }})
                                </summary>
                                <ol class="mt-1.5 ml-4 list-decimal text-sm text-gray-600 leading-snug">
                                    @foreach($r['passos'] as $passo)
                                        <li class="mb-1">{{ $passo }}</li>
                                    @endforeach
                                </ol>
                            </details>
                        @endif
                    </div>
                @endif

                <div class="mt-3 grid gap-3 lg:grid-cols-2">
                    {{-- 1. Protocolar: começa o prazo, não o encerra. --}}
                    <form method="POST" action="{{ route('app.admin.atendimento-assistido.protocolar', $pedido) }}" enctype="multipart/form-data" class="border border-gray-200 rounded p-2">
                        @csrf
                        <p class="text-sm font-semibold text-gray-700 mb-2">1 · Registrar protocolo</p>
                        @if(isset($pedido->correlacao['aprovado_em']))
                            @php $pagamentoTjgo = $pedido->correlacao['pagamento'] ?? []; @endphp
                            <p class="text-sm text-gray-600">Registre somente o pagamento já realizado, correspondente às custas aprovadas: {{ \App\Support\Dinheiro::brl($pedido->correlacao['orcamento']['custas_centavos'] / 100) }}.</p>
                            <label class="block text-sm text-gray-600 mt-2">Número da guia<input name="guia" required maxlength="120" value="{{ $pagamentoTjgo['guia'] ?? '' }}" class="w-full text-sm border border-gray-300 rounded px-2 py-1.5"></label>
                            <label class="block text-sm text-gray-600 mt-2">Valor pago (R$)<input name="valor_pago" required type="number" min="0.01" step="0.01" value="{{ isset($pagamentoTjgo['valor_centavos']) ? number_format($pagamentoTjgo['valor_centavos'] / 100, 2, '.', '') : '' }}" class="w-full text-sm border border-gray-300 rounded px-2 py-1.5"></label>
                            <label class="block text-sm text-gray-600 mt-2">Data do pagamento<input name="pago_em" required type="date" value="{{ isset($pagamentoTjgo['pago_em']) ? substr($pagamentoTjgo['pago_em'], 0, 10) : '' }}" class="w-full text-sm border border-gray-300 rounded px-2 py-1.5"></label>
                            @if($pagamentoTjgo === [])
                                <label class="block text-sm text-gray-600 mt-2">Comprovante bancário (PDF, até 10 MB)<input name="comprovante_pagamento" type="file" accept="application/pdf" required class="w-full text-sm border border-gray-300 rounded px-2 py-1.5"></label>
                            @else
                                <p class="text-sm text-gray-600 mt-2"><a href="{{ route('app.admin.atendimento-assistido.comprovante-tjgo', $pedido) }}" target="_blank" rel="noopener" class="underline">Comprovante de pagamento arquivado</a>. Não efetue novo pagamento.</p>
                            @endif
                        @endif

                        {{-- 🔴 Rótulo GENÉRICO: dizia "Nº do processo no SEI", que é do IEF/MG, e
                             aparecia igual no pedido da UNAI (SP156) e no do cartório. Cada balcão
                             chama o número de um jeito, e o nome do balcão logo acima já situa. --}}
                        <label class="block text-sm text-gray-600 mb-0.5" for="protocolo-{{ $pedido->id }}">Nº do protocolo na origem</label>
                        <input id="protocolo-{{ $pedido->id }}" type="text" name="protocolo" required maxlength="120"
                               placeholder="o número que a origem devolveu" value="{{ $protocolo }}"
                               class="w-full text-sm border border-gray-300 rounded px-2 py-1.5">

                        <label class="block text-sm text-gray-600 mt-2 mb-0.5" for="obs-{{ $pedido->id }}">Observação <span class="text-gray-500">(opcional)</span></label>
                        <input id="obs-{{ $pedido->id }}" type="text" name="observacao" maxlength="500"
                               placeholder="unidade do IEF, pendência…"
                               class="w-full text-sm border border-gray-300 rounded px-2 py-1.5">

                        <button type="submit" class="mt-3 text-sm font-semibold text-white px-3 py-1.5 rounded cursor-pointer" style="background-color:var(--ui-action)">Salvar protocolo</button>
                        <p class="mt-1.5 text-sm text-gray-500 leading-snug">Registrar não encerra o pedido — o prazo começa aqui.</p>
                    </form>

                    @include('autenticado.admin.atendimento-assistido._entregar', ['pedido' => $pedido])
                </div>

                {{-- 🔴 "Quem precisa saber e entrar em ação". O aviso automático já saiu na compra;
                     este é para cutucar a PESSOA certa — quem está de plantão, quem conhece aquele
                     balcão. Sem ele a fila avisa "a equipe" e ninguém em particular se sente dono,
                     que é como pedido pago dorme no fim de semana. --}}
                @if($assistentes->isNotEmpty())
                    <details class="mt-3">
                        <summary class="text-sm font-semibold text-gray-700 cursor-pointer">Avisar alguém sobre este pedido</summary>

                        <form method="POST" action="{{ route('app.admin.atendimento-assistido.avisar', $pedido) }}" class="mt-2 border border-gray-200 rounded p-2">
                            @csrf
                            <p class="text-sm text-gray-500 mb-2 leading-snug">
                                Manda o roteiro completo por e-mail — portal, o que preencher e o passo a passo.
                            </p>

                            <div class="grid gap-1 sm:grid-cols-2">
                                @foreach($assistentes as $a)
                                    <label class="flex items-center gap-2 text-sm text-gray-700">
                                        <input type="checkbox" name="destinatarios[]" value="{{ $a->id }}"
                                               @checked($a->alertas_operacionais)>
                                        <span>{{ trim($a->name.' '.$a->sobrenome) }}
                                            @unless($a->alertas_operacionais)
                                                <span class="text-gray-500">(não recebe os automáticos)</span>
                                            @endunless
                                        </span>
                                    </label>
                                @endforeach
                            </div>

                            <button type="submit" class="mt-3 text-sm font-semibold px-3 py-1.5 rounded border border-gray-300 bg-white text-gray-700 cursor-pointer hover:bg-gray-50">
                                Enviar aviso
                            </button>
                        </form>
                    </details>
                @endif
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
            <h2 class="text-sm font-bold text-gray-900 mt-6 mb-1">Prazo vencido — ainda dá para entregar ({{ $expirados->count() }})</h2>
            <p class="text-sm text-gray-500 mb-2">
                O valor já voltou ao saldo do cliente e <strong>não há nova cobrança</strong>. Se o documento chegou,
                entregue: ele foi pago e é dele.
            </p>

            @foreach($expirados as $pedido)
                @php $correlacao = (array) ($pedido->correlacao ?? []); @endphp
                <div class="bg-white border border-gray-300 border-l-4 rounded mb-3 p-3" style="border-left-color:var(--ui-tint-amber-text)">
                    <p class="text-sm font-semibold text-gray-900">#{{ $pedido->id }} · {{ $nomeFonte($pedido->tipo) }}</p>
                    <p class="text-sm text-gray-600 mt-0.5">
                        Alvo <span class="font-mono">{{ $pedido->alvo_documento }}</span>
                        @if(! empty($correlacao['protocolo']))
                            · protocolo <span class="font-mono">{{ $correlacao['protocolo'] }}</span>
                        @endif
                        @if(! empty($correlacao['email_envio']))
                            · e-mail do pedido <span class="font-mono">{{ $correlacao['email_envio'] }}</span>
                        @endif
                    </p>
                    <p class="text-sm text-gray-500 mt-0.5">
                        Encerrado em {{ \App\Support\HoraBr::de($pedido->concluido_em) }} · {{ $pedido->erro }}
                    </p>

                    <div class="mt-3">
                        @include('autenticado.admin.atendimento-assistido._entregar', ['pedido' => $pedido, 'passo' => ''])
                    </div>
                </div>
            @endforeach
        @endif

        @if($concluidos->isNotEmpty())
            <h2 class="text-sm font-bold text-gray-900 mt-6 mb-2">Encerrados recentes</h2>
            <div class="bg-white border border-gray-300 rounded divide-y divide-gray-200">
                @foreach($concluidos as $pedido)
                    <div class="px-3 py-2 text-sm text-gray-700 flex flex-wrap justify-between gap-2">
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
