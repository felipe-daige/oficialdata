@props([
    /* Prefixo de TODOS os ids. Um cartão por prefixo permite dois na mesma página (raro, mas o
       drawer da investigação abre sobre o canvas que já tem um). */
    'prefixo' => 'progresso',
    /* Modo denso: o drawer tem 320 px. O JS colapsa os chips num `+N` e o contador perde o `~40s`. */
    'denso' => false,
    'titulo' => 'Processando…',
    'detalhe' => 'Pode deixar esta página aberta — ela se atualiza sozinha.',
    'estado' => 'Em andamento',
    /* Mapa `chave => valor` emitido como `data-{chave}`, só para as entradas não vazias. Atributo
       condicional NÃO pode ser `@if` dentro da tag de um componente — diretiva na lista de
       atributos impede o Blade de compilar a tag, que vai para a página como texto literal. */
    'dados' => [],
])
{{--
    Cartão de espera ÚNICO — a resposta a "já chegou?" em todo destino assíncrono do produto.

    Desenho em UMA cópia. O comportamento mora em `public/js/progresso-card.js` (carregado pelo
    LAYOUT) e escreve nos ids derivados do `prefixo`. Quem cria o cartão em runtime (drawer da
    investigação, reconsulta do lote) NÃO monta markup: clona o `<template>` — ver `ProgressoCard.montar`.

    Fronteira: este cartão mede um JOB com unidades contáveis que o usuário pagou (10 s a minutos).
    Re-render do que já está na tela é `<x-status-carregando>`; onde o USUÁRIO está num formulário é
    `consulta/partials/_trilha-etapas.blade.php`. Aplicar a peça errada é o defeito mais provável aqui.

    Spec: docs/plataforma/design-system/progresso-card.md
--}}
<div id="{{ $prefixo }}-card"
     data-progresso-card
     data-prefixo="{{ $prefixo }}"
     @if($denso) data-denso="1" @endif
     @foreach($dados as $chave => $valor) data-{{ $chave }}="{{ $valor }}" @endforeach
     {{-- `merge()`, nunca dois `class="..."` soltos: com a classe estática solta E `$attributes`
          escrevendo a dela por cima, o HTML nasce com DOIS atributos `class` no mesmo elemento e o
          navegador só lê o primeiro — quem passa `:class="hidden"` (a própria casca deste cartão)
          via `<x-progresso-card>` teria o cartão VISÍVEL mesmo fechado, porque o `hidden` do
          segundo `class` nunca chegava a valer. --}}
     {{ $attributes->merge(['class' => 'border border-gray-300 rounded overflow-hidden mb-4']) }}>

    {{-- A tarja diz o ESTADO, e o estado muda: âmbar enquanto roda, verde no desfecho bom. Tarja
         cravada em "Em andamento" fazia a espera concluída anunciar trabalho em curso logo acima do
         texto que dizia que tinha acabado. Fundo por token inline — `bg-*` da v4 compila oklch. --}}
    <div id="{{ $prefixo }}-tarja"
         class="px-4 py-2 border-b border-gray-200 flex items-center justify-between gap-3"
         style="background-color: var(--ui-tint-amber-bg)">
        <span id="{{ $prefixo }}-estado" class="text-base font-semibold"
              style="color: var(--ui-tint-amber-text)">{{ $estado }}</span>
        {{-- `6 de 17 · restam 40s`. A POSIÇÃO sem o RITMO deixa o usuário sem noção de quando acaba —
             com 17 unidades em fila é a diferença entre esperar e fechar a aba. Apagado por
             `display` porque desfecho não tem posição. --}}
        <span id="{{ $prefixo }}-contador" class="text-sm font-semibold tabular-nums"
              style="display: none; color: var(--ui-tint-amber-text)"></span>
    </div>

    <div class="bg-white px-4 py-3">
        <div class="flex items-start justify-between gap-3">
            <div class="flex items-start gap-3 min-w-0">
                {{-- ⚠️ Quem esconde este spinner é `style.display` no JS, NUNCA a classe `hidden`:
                     no CSS compilado `.hidden` vem antes de `.inline-block` com a mesma
                     especificidade, `inline-block` vence, e o anel continuava girando depois de
                     pronto — o usuário dava F5 achando que a tela travou.
                     Cores da borda inline: `border-t-gray-700` não existe no CSS compilado, e sem o
                     segmento escuro o spinner vira um anel cinza parado. --}}
                <span id="{{ $prefixo }}-spinner"
                      class="mt-0.5 inline-block h-3.5 w-3.5 shrink-0 rounded-full border-2 animate-spin"
                      style="border-color: var(--ui-border); border-top-color: var(--ui-text-soft)"></span>
                <div class="min-w-0">
                    <p id="{{ $prefixo }}-titulo" class="text-sm font-semibold text-gray-900">{{ $titulo }}</p>
                    <p id="{{ $prefixo }}-detalhe" class="text-sm text-gray-500 mt-0.5">{{ $detalhe }}</p>
                    {{-- Lista para o que não cabe numa frase: o que ficou de fora e por quê. Num
                         alert() isso fechava sem deixar rastro — e sair da tela achando que tudo
                         entrou é pior que a própria falha. --}}
                    <ul id="{{ $prefixo }}-linhas" class="mt-1.5 space-y-0.5" style="display: none"></ul>
                </div>
            </div>
            {{-- Percentual na MESMA linha do título: número solto embaixo da barra obriga a varrer a
                 vista para baixo justamente quando ele muda. --}}
            <span id="{{ $prefixo }}-pct" class="text-sm font-semibold text-gray-700 tabular-nums shrink-0 mt-0.5"
                  style="display: none"></span>
        </div>

        {{-- A barra é o `<x-progresso>`, a peça normativa do design system (`movimento.md`): ela usa
             `transform: scaleX` de propósito, porque estas barras atualizam a cada tique de poll e
             animar largura reflui a página inteira. Nasce indeterminada — percentual só quando
             existe de verdade; barra que anda sozinha até 90% e trava ensina que o número mente. --}}
        <div id="{{ $prefixo }}-medida" class="mt-3">
            <x-progresso id="{{ $prefixo }}-barra" :valor="null" />
            {{-- Chips de SIGLA (`TJSP-2`, `TRF1-PJE`), nome por extenso no title/aria-label. 17
                 nomes por extenso davam seis fileiras de texto quase idêntico, mais altas que o
                 resto do cartão, com a unidade da vez indistinguível das outras. --}}
            <div id="{{ $prefixo }}-chips" class="flex items-center gap-1 flex-wrap mt-2.5"
                 style="display: none"></div>
        </div>

        {{-- Rodapé: o que já apareceu enquanto se espera, e os links do desfecho. Só existe quando
             tem o que dizer — linha divisória sobre espaço vazio lê como defeito de render. --}}
        <div id="{{ $prefixo }}-rodape"
             class="items-center justify-between gap-3 flex-wrap mt-3 pt-2.5 border-t border-gray-100"
             style="display: none">
            {{-- "+3 processos encontrados até agora": o único sinal de que a espera está PRODUZINDO
                 algo. Sem ele, 17 unidades em fila são 17 chips mudando de cor e nada mais. --}}
            <span id="{{ $prefixo }}-achados" class="text-sm text-gray-600"></span>
            <div id="{{ $prefixo }}-acoes" class="flex items-center gap-3"></div>
        </div>
    </div>
</div>
