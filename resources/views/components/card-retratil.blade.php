{{-- Card retrátil DS — padrão canônico de exibição de certidões/fontes (origem: detalhe-blocos,
     commit 2c6c6c5). Colapsado por padrão; o slot `badges` fica no header (status sempre à vista);
     o corpo (slot default) só abre sob demanda. Toggle por onclick inline (DS cache-robusto):
     funciona em qualquer página, sem depender de handler em JS-file.
     🔴 O HEADER QUEBRA LINHA (`flex-wrap` + piso de 200px no título). Sem o piso o título é um
     item `flex-1 min-w-0` e encolhe até sumir: com badge longo ("Fornecedor e cliente") num
     viewport de 390px ele ficava com ~110px, e "Relacionamento" — palavra única, sem ponto de
     quebra — TRANSBORDAVA por baixo do badge. Com o piso, badge e "Ver detalhes" descem para a
     segunda linha em vez de espremer o assunto do card. `break-words` cuida da palavra que ainda
     assim não couber nos 200px.

     Props: titulo, acento (hex — borda esquerda de status), id (auto).
     Slots: icone (à esquerda do título), badges (header, à direita antes do chevron), subheader (linhas sob o título).

     🔴 CONTRATO DO TOGGLE — vale aqui E nas cópias montadas em JS (`alertas/central`,
     `monitoramento/historico`), que existem só porque o conteúdo delas chega por fetch:

       · rótulo `[data-toggle-ver]` com verbo explícito: "Ver detalhes" / "Ocultar detalhes";
       · rótulo SEMPRE visível — nada de `hidden sm:inline`. No celular isso deixava a ação
         só no ícone, e o DS proíbe ação importante sem nome;
       · seta `.detalhe-chevron`, que gira 90° para dizer o ESTADO. É ela que `risk-score.js`
         e `consulta/lote` procuram; sumir com ela quebra o toggle de quem depende da classe.

     A seta foi removida daqui em 7361effd sem atualizar nada: quatro testes ficaram vermelhos
     e as cópias em JS seguiram com o vocabulário antigo ("Ver tudo"). Mexer no rótulo ou na
     seta exige mexer nas cópias e nos testes junto — é um contrato, não um detalhe da view. --}}
@props(['titulo', 'acento' => null, 'id' => null, 'truncarTitulo' => false, 'aberto' => false])
@php
    $cardId = $id ?? 'ret-'.bin2hex(random_bytes(6));
@endphp
<div {{ $attributes->merge(['class' => 'min-w-0 rounded border border-gray-300 bg-white overflow-hidden']) }}@if($acento) style="border-left: 3px solid {{ $acento }}"@endif>
    <button type="button" aria-expanded="{{ $aberto ? 'true' : 'false' }}" aria-controls="{{ $cardId }}"
            onclick="(function(b){var t=document.getElementById('{{ $cardId }}');if(!t)return;var h=t.classList.toggle('hidden');b.setAttribute('aria-expanded',h?'false':'true');var c=b.querySelector('.detalhe-chevron');if(c)c.style.transform=h?'':'rotate(90deg)';var l=b.querySelector('[data-toggle-ver]');if(l)l.textContent=h?'Ver detalhes':'Ocultar detalhes'})(this)"
            class="w-full min-h-12 flex flex-wrap items-start justify-between gap-3 gap-y-2 px-4 py-3 bg-gray-50 hover:bg-gray-100 text-left transition-colors">
        @php
            $tituloHtml = '<span data-card-titulo class="text-sm font-semibold text-gray-900 leading-snug break-words '.($truncarTitulo ? 'block truncate' : '').'"'.($truncarTitulo ? ' title="'.e($titulo).'"' : '').'>'.e($titulo).'</span>';
        @endphp
        @isset($icone)
            {{-- Ícone na LINHA do nome, e o subheader (resultado) embaixo alinhado à esquerda do
                 card, sob o ícone. Fica DENTRO do bloco de texto — nunca item próprio do cabeçalho:
                 com `flex-wrap` e o `min-w-[200px]`, em coluna estreita ele caía sozinho numa linha. --}}
            <span class="flex-1 min-w-[200px]">
                <span class="flex items-center gap-2.5 min-w-0">
                    {{ $icone }}
                    <span class="min-w-0 flex-1">{!! $tituloHtml !!}</span>
                </span>
                @isset($subheader)
                    <span class="block mt-2">{{ $subheader }}</span>
                @endisset
            </span>
        @else
        <span class="flex-1 min-w-[200px]">
            {!! $tituloHtml !!}
            @isset($subheader)
                <span class="block mt-1">{{ $subheader }}</span>
            @endisset
        </span>
        @endisset
        <span class="flex items-center gap-2.5 shrink-0 pt-0.5">
            @isset($badges){{ $badges }}@endisset
            <span class="flex items-center gap-1.5 text-gray-600">
                <span data-toggle-ver class="text-sm font-semibold whitespace-nowrap">{{ $aberto ? 'Ocultar detalhes' : 'Ver detalhes' }}</span>
                <svg class="detalhe-chevron w-4 h-4 shrink-0 transition-transform"@if($aberto) style="transform: rotate(90deg)"@endif
                     fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5l7 7-7 7"></path>
                </svg>
            </span>
        </span>
    </button>
    @isset($resumo){{ $resumo }}@endisset
    <div id="{{ $cardId }}" class="{{ $aberto ? '' : 'hidden ' }}px-4 py-4 space-y-3 border-t border-gray-200">
        {{ $slot }}
    </div>
</div>
