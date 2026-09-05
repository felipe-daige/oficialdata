@props([
    // Linhas de `coberturaDetalhada()`/`CoberturaVigilancia`: ['sigla', 'graus', 'descricao'].
    'tribunais' => [],
    'titulo' => 'Onde vigiamos hoje',
    // Expressão JS que abre o modal com o detalhe. O gatilho do fim da tarja é o "quero o resto",
    // não uma segunda explicação.
    'acao' => "coberturaModal('modal-cobertura', true)",
    'rotuloAcao' => 'Entenda o alcance',
    'vazio' => 'Nenhum tribunal disponível no momento.',
])

{{-- ═══ Faixa de cobertura — as siglas e o LIMITE, à vista ═══
     Duas linhas: as siglas que atendemos e a tarja âmbar do que fica de fora. O detalhe (preço por
     tribunal, o que cada grau alcança) mora no modal `x-modal-cobertura`; aqui fica o que não pode
     depender de um clique.

     Por que o limite não vai para dentro do modal: benefício visível e limite escondido atrás de um
     clique é vender silêncio — e num produto de vigilância o silêncio é o próprio sintoma que o
     cliente contratou para não ter.

     Por que faixa e não dois cards: a lista de tribunais é leitura de UMA vez, e ocupando meia tela
     ela empurrava a carteira — a parte que se usa todo dia — para baixo da dobra.

     Tamanho de LEITURA (13/14px), não 10/11px: em corpo de rodapé legal a faixa tinha o peso de
     letra miúda de contrato, e o limite — que é requisito bloqueante da feature — passava batido.
     Spec: docs/plataforma/design-system/README.md --}}
<div {{ $attributes->merge(['class' => 'mb-4 bg-white rounded border border-gray-300 overflow-hidden']) }}>
    <div class="px-4 py-3 flex flex-wrap items-center gap-x-3 gap-y-2">
        <span class="text-[10px] font-semibold text-gray-500 uppercase tracking-widest shrink-0">{{ $titulo }}</span>

        @if(empty($tribunais))
            <span class="text-sm text-gray-500">{{ $vazio }}</span>
        @else
            <span class="flex flex-wrap items-center gap-1.5 min-w-0">
                @foreach($tribunais as $item)
                    {{-- Chip do tribunal: sigla em peso, grau em normal ao lado. O mesmo desenho da
                         lista de dentro do modal — a faixa é o resumo dela, não outro objeto. --}}
                    <span class="px-2 py-1 rounded text-xs font-semibold"
                          style="background-color: var(--ui-tint-action-bg); border: 1px solid var(--ui-tint-action-border); color: var(--ui-action)"
                          title="{{ $item['descricao'] }} — {{ implode(' e ', array_map(fn ($g) => $g.'º grau', $item['graus'])) }}">
                        {{ $item['sigla'] }}
                        <span class="font-normal" style="color: #4a6f9e">{{ implode('/', array_map(fn ($g) => $g.'º', $item['graus'])) }}</span>
                    </span>
                @endforeach
            </span>
        @endif
    </div>

    {{-- Tarja âmbar do design system: é ressalva, não decoração — e não erro. --}}
    <p class="px-4 py-2.5 text-sm leading-relaxed"
       style="background-color: var(--ui-tint-amber-bg); border-top: 1px solid var(--ui-tint-amber-border); color: var(--ui-tint-amber-text)">
        {{ $slot }}
        <button type="button" onclick="{{ $acao }}" class="underline font-medium hover:opacity-70">
            {{ $rotuloAcao }}
        </button>
    </p>
</div>
