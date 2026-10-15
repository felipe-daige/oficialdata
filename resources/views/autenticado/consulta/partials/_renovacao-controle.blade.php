{{-- Estado da renovação automática de UMA certidão: botão (com a data em que rodaria), faixa
     "ligada" ou "pausada", ou o motivo de não poder. Usado na aba Vencimentos, no card de resultado
     e devolvido pronto pelos endpoints de ligar/desligar — um desenho só, sem cópia no JS.
     Ações por onclick inline: o card chega por AJAX. Cores pelos tokens do tema (claro e escuro).

     `ref` identifica o controle: o id da certidão, ou "resultado:chave" quando a origem não emitiu
     e ainda não há certidão (acompanhar até emitir). `compacto` (aba Vencimentos, célula de
     tabela) troca a faixa de destaque pelo botão de linha. --}}
@php
    $estado = $estado ?? null;
    $compacto = (bool) ($compacto ?? false);
    // Com apontamento o produto é outro na boca do cliente: acompanhar até regularizar.
    $acompanha = (bool) ($estado['acompanhamento'] ?? false);
    // A origem não emitiu: acompanhar até EMITIR.
    $emissao = (bool) ($estado['emissao'] ?? false);
    $ref = (string) ($estado['ref'] ?? ($estado['certidao_id'] ?? ''));
    $refJs = \Illuminate\Support\Js::from($ref);
    $intervalo = (int) config('certidoes.renovacao.acompanhamento_dias', 30);
    $rotuloBotao = $emissao ? 'Acompanhar até emitir' : ($acompanha ? 'Acompanhar até regularizar' : 'Renovar automaticamente');
    $rotuloPrevista = $emissao ? 'Primeira tentativa em' : ($acompanha ? 'Consultaria em' : 'Renovaria em');
@endphp
@if($estado)
    <div data-renovacao-controle="{{ $ref }}" @if($compacto) data-compacto="1" @endif>
        @if($estado['ativa'])
            <div class="inline-flex max-w-full items-start gap-2 rounded border px-3 py-2 text-sm leading-snug"
                 style="border-color: var(--ui-tint-green-border); background-color: var(--ui-tint-green-bg); color: var(--ui-tint-green-text)">
                <svg class="mt-0.5 h-4 w-4 shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.25" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M20 6 9 17l-5-5"/></svg>
                <span>
                    <span class="block whitespace-nowrap font-semibold">{{ $acompanha ? 'Acompanhamento ligado' : 'Renovação automática ligada' }}</span>
                    <span class="block">
                        {{ $emissao ? 'próxima tentativa em' : ($acompanha ? 'próxima consulta em' : 'próxima em') }} {{ $estado['proxima'] }} ·
                        <button type="button" class="font-medium underline"
                                onclick="window.renovacaoCertidao && window.renovacaoCertidao.desligar(this, {{ (int) $estado['assinatura_id'] }}, {{ $refJs }})">Desligar</button>
                    </span>
                </span>
            </div>
        @elseif($estado['pausada'])
            <div class="inline-flex max-w-full items-start gap-2 rounded border px-3 py-2 text-sm leading-snug"
                 style="border-color: var(--ui-tint-amber-border); background-color: var(--ui-tint-amber-bg); color: var(--ui-tint-amber-text)">
                <svg class="mt-0.5 h-4 w-4 shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.25" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 9v4"/><path d="M12 17h.01"/><path d="M10.3 3.9 1.8 18a2 2 0 0 0 1.7 3h17a2 2 0 0 0 1.7-3L13.7 3.9a2 2 0 0 0-3.4 0Z"/></svg>
                <span>
                    <span class="block font-semibold">{{ $acompanha ? 'Acompanhamento pausado' : 'Renovação pausada' }}: {{ $estado['pausa_motivo'] ?? 'pausada' }}</span>
                    <button type="button"
                            class="mt-1.5 inline-flex min-h-10 items-center gap-1.5 rounded border px-3 py-1.5 text-sm font-semibold hover:underline"
                            style="border-color: var(--ui-tint-action-border); background-color: var(--ui-tint-action-bg); color: var(--ui-action)"
                            onclick="window.renovacaoCertidao && window.renovacaoCertidao.abrir(this, {{ $refJs }})">
                        <svg class="h-4 w-4 shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M21 12a9 9 0 1 1-2.64-6.36"/><path d="M21 3v6h-6"/></svg>
                        Religar
                    </button>
                </span>
            </div>
        @elseif($estado['elegivel'] && $acompanha && ! $compacto)
            {{-- Pedido do Felipe (2026-10-15): acompanhar tem que ser ÓBVIO de clicar. Faixa com a
                 frase do que acontece e botão SÓLIDO, largura total no celular — não o botão
                 claro de linha, que no meio do card passava por detalhe. Empilhado SEMPRE: na
                 mesa de análise a coluna do card é estreita até no desktop, e lado a lado
                 espremia a frase em uma palavra por linha. --}}
            <div data-renovacao-destaque
                 class="flex flex-col gap-3 rounded-lg border-2 p-4"
                 style="border-color: var(--ui-tint-action-border); background-color: var(--ui-tint-action-bg)">
                <div class="min-w-0">
                    <p class="text-base font-semibold text-gray-900">{{ $emissao ? 'A origem não emitiu esta certidão' : 'Esta certidão tem apontamento' }}</p>
                    <p class="mt-0.5 text-sm text-gray-600">
                        {{ $emissao
                            ? "Tentamos emitir de novo a cada {$intervalo} dias e avisamos quando sair."
                            : "Consultamos de novo a cada {$intervalo} dias e avisamos quando regularizar." }}
                    </p>
                </div>
                <div>
                    <button type="button"
                            class="inline-flex min-h-11 w-full items-center justify-center gap-2 rounded-md px-4 py-2 text-base font-semibold text-white hover:opacity-90 sm:w-auto"
                            style="background-color: var(--ui-action-solido, #1e4679)"
                            onclick="window.renovacaoCertidao && window.renovacaoCertidao.abrir(this, {{ $refJs }})">
                        <svg class="h-5 w-5 shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M21 12a9 9 0 1 1-2.64-6.36"/><path d="M21 3v6h-6"/></svg>
                        {{ $rotuloBotao }}
                    </button>
                    @if(!empty($estado['prevista']))
                        <span class="mt-1 block text-center text-sm text-gray-600 sm:text-left">{{ $rotuloPrevista }} {{ $estado['prevista'] }}</span>
                    @endif
                </div>
            </div>
        @elseif($estado['elegivel'])
            <button type="button"
                    class="inline-flex min-h-10 items-center gap-1.5 whitespace-nowrap rounded border px-3 py-1.5 text-sm font-semibold hover:underline"
                    style="border-color: var(--ui-tint-action-border); background-color: var(--ui-tint-action-bg); color: var(--ui-action)"
                    onclick="window.renovacaoCertidao && window.renovacaoCertidao.abrir(this, {{ $refJs }})">
                <svg class="h-4 w-4 shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M21 12a9 9 0 1 1-2.64-6.36"/><path d="M21 3v6h-6"/></svg>
                {{ $rotuloBotao }}
            </button>
            @if(!empty($estado['prevista']))
                <span class="mt-1 block text-sm text-gray-500">{{ $rotuloPrevista }} {{ $estado['prevista'] }}</span>
            @endif
        @else
            <span class="block max-w-xs text-sm text-gray-500">{{ $estado['motivo'] }}</span>
        @endif
    </div>
@endif
