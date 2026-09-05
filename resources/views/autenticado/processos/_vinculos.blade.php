@php
    /**
     * Processos ligados (apensos) + aviso de cobertura falsa.
     *
     * Monitorar o principal e não o apenso é o defeito que este bloco existe para expor: o usuário
     * paga achando que está coberto, a decisão sai no apenso e o alerta nunca chega. A fonte conta
     * o vínculo de graça — era só não descartar.
     *
     * Spec: docs/verticais/advocacia/feats/apensos-e-processos-ligados.md
     */
    $vinculos = $processo->vinculos;
    $descobertos = $processo->apensosDescobertos();
@endphp

@if($vinculos->isNotEmpty())
    <div class="bg-white rounded border border-gray-300 overflow-hidden">
        <div class="bg-gray-50 px-4 py-2 border-b border-gray-200 flex items-center justify-between gap-2">
            <span class="text-[10px] font-semibold text-gray-500 uppercase tracking-widest">Processos ligados</span>
            <span class="text-[10px] font-semibold text-gray-500 bg-gray-200 px-2 py-0.5 rounded">
                {{ $vinculos->count() }}
            </span>
        </div>

        {{-- O aviso vem ANTES da lista: é a informação acionável, e enterrá-la embaixo dos cards
             faria dela nota de rodapé de um risco que custa prazo. --}}
        @if($descobertos->isNotEmpty())
            <div class="px-4 py-2.5 text-[12px] leading-relaxed border-b"
                 style="background-color: var(--ui-tint-amber-bg); border-color: var(--ui-tint-amber-border); color: var(--ui-tint-amber-text)">
                {{-- Frase inteira numa linha só: quebrar o texto no meio insere newline no HTML e
                     o que o usuário lê deixa de ser uma string contínua (quebrou teste de
                     conteúdo e quebraria qualquer busca em página). --}}
                <strong>{{ $descobertos->count() }} {{ $descobertos->count() === 1 ? 'apenso está' : 'apensos estão' }} fora do monitoramento.</strong>
                Movimentação que sair {{ $descobertos->count() === 1 ? 'nele' : 'neles' }} não gera alerta — o tribunal trata os autos em conjunto, nós cobramos por processo.
            </div>
        @endif

        <div class="divide-y divide-gray-100">
            @foreach($vinculos as $vinculo)
                @php
                    $ligado = $vinculo->ligado;
                    // Tribunal fora da cobertura não pode ser oferecido como monitorável: prometer
                    // e falhar é pior que dizer que não atendemos.
                    $coberto = $vinculo->tribunal() === $processo->tribunal;
                @endphp
                <div class="px-4 py-2.5">
                    <div class="flex items-start justify-between gap-2 flex-wrap">
                        <div class="min-w-0">
                            <p class="text-[10px] uppercase tracking-wide text-gray-400 font-semibold">
                                {{ $vinculo->rotulo() }}
                            </p>

                            @if($ligado)
                                <a href="{{ route('app.processos.show', $ligado->id) }}" data-link
                                   class="font-mono text-[13px] font-semibold text-gray-900 hover:underline break-all">
                                    {{ $vinculo->numeroFormatado() }}
                                </a>
                            @else
                                <span class="font-mono text-[13px] font-semibold text-gray-900 break-all">
                                    {{ $vinculo->numeroFormatado() }}
                                </span>
                            @endif

                            @if($vinculo->classe)
                                <p class="text-[12px] text-gray-600 mt-0.5 leading-snug">{{ $vinculo->classe }}</p>
                            @endif
                            @if($vinculo->motivo)
                                <p class="text-[11px] text-gray-500 mt-0.5 leading-snug">{{ $vinculo->motivo }}</p>
                            @endif
                            @if($vinculo->vinculado_em)
                                <p class="text-[11px] text-gray-400 mt-0.5">
                                    Apensado em {{ $vinculo->vinculado_em->format('d/m/Y') }}
                                </p>
                            @endif
                        </div>

                        <div class="shrink-0">
                            @if($ligado?->monitorado)
                                <span class="px-2 py-0.5 rounded text-[10px] font-bold uppercase tracking-wide text-white"
                                      style="background-color: #047857">Monitorado</span>
                            @elseif(! $coberto)
                                <span class="text-[11px] text-gray-400">Tribunal não atendido</span>
                            @else
                                {{-- Mesmo `data-monitorar` da listagem: um caminho de cobrança só. --}}
                                <button type="button" data-monitorar="{{ $vinculo->numero_cnj }}"
                                        class="px-3 py-1.5 rounded text-xs font-medium text-white transition-opacity hover:opacity-90"
                                        style="background-color: var(--ui-action)">
                                    Monitorar também
                                </button>
                            @endif
                        </div>
                    </div>
                </div>
            @endforeach
        </div>
    </div>
@endif
