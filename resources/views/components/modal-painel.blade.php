@props([
    'id',
    'titulo',
    'subtitulo' => null,
    // Largura máxima da caixa em CSS (`max-width`), não em classe: `sm:max-w-xl` e afins não estão
    // todos no CSS compilado, e classe ausente falha em silêncio — a caixa iria a largura cheia.
    'largura' => '36rem',
    'z' => 50,
    // Expressão JS de fechamento. Quem tem controlador próprio passa o dele (a vigilância devolve
    // o scroll e coordena três caixas); quem não tem herda o `modalPainel(id, false)` daqui.
    'fechar' => null,
    // Id do botão X, para as telas cujo JS liga o handler por `getElementById` em vez de `onclick`.
    // Com ele o X não recebe onclick nenhum — quem fecha é o script da tela.
    'fecharId' => null,
    // Quem trata o Esc. Por padrão é o componente, EXCETO quando a tela trouxe controlador próprio
    // (`fechar`), que costuma coordenar mais de uma caixa. `:esc-externo="true"` tira o Esc daqui
    // também para quem só nomeia o X (`fecharId`) mas tem o próprio handler de tecla — é o caso das
    // telas de processos, cujo Esc fecha o modal de cima da pilha e devolve o scroll junto.
    'escExterno' => null,
    // Clique no fundo fecha. Desligado em modal de confirmação, onde sair sem responder é a saída
    // ambígua entre "cancelei" e "cliquei fora sem querer".
    'fundo' => true,
])
@php
    $externo = $escExterno === null ? (bool) $fechar : (bool) $escExterno;
    $fecharJs = $fechar ?: "modalPainel('".$id."', false)";
@endphp

@once
    <script>
        /**
         * Abre/fecha um painel-modal para quem NÃO traz o próprio controlador.
         *
         * Faz as três coisas que cada tela vinha refazendo (e esquecendo uma de cada vez):
         *
         *  1. trava o scroll do corpo — sem isso a roda do mouse rola a PÁGINA atrás do modal e a
         *     tela reaparece em outro ponto ao fechar;
         *  2. centraliza sobre a ÁREA DE CONTEÚDO — a sidebar ocupa 256px à esquerda no desktop,
         *     então "centro da viewport" cai visivelmente torto (no celular ela é `fixed`, sai do
         *     fluxo, e o deslocamento tem de ser zero);
         *  3. só devolve o scroll quando NENHUM outro painel continua aberto — os modais desta
         *     família se abrem por dentro uns dos outros (cobertura sobre busca).
         */
        window.modalPainel = function (id, abrir) {
            const caixa = document.getElementById(id);

            if (!caixa) return;

            caixa.classList.toggle('hidden', !abrir);
            caixa.classList.toggle('flex', abrir);

            if (abrir) {
                const sidebar = document.querySelector('.sidebar');
                const desloca = sidebar && getComputedStyle(sidebar).position === 'sticky' ? sidebar.offsetWidth : 0;
                caixa.style.paddingLeft = desloca ? desloca + 'px' : '';
            }

            window.modalPainelScroll();
        };

        /** Devolve (ou mantém) a trava do corpo conforme o que ainda está aberto na pilha. */
        window.modalPainelScroll = function () {
            const aberto = document.querySelector('[data-trava-scroll]:not(.hidden), [data-cobertura-modal]:not(.hidden)') !== null;

            document.body.style.overflow = aberto ? 'hidden' : '';
        };

        // Esc fecha o painel MAIS ALTO da pilha, e só ele: com dois abertos (a cobertura sobre a
        // busca por CPF/CNPJ), fechar os dois de uma vez levava junto o documento já digitado.
        // Listener em `document` (a tecla não chega ao modal) com flag GLOBAL: o SPA reinjeta a
        // view sem recarregar a página e cada visita empilharia mais um handler.
        // Quem trouxe controlador próprio (`data-painel-externo`) fica de fora — a tela dele tem o
        // seu Esc, que coordena os outros modais da página junto.
        if (!window.__modalPainelEscLigado) {
            window.__modalPainelEscLigado = true;
            document.addEventListener('keydown', function (e) {
                if (e.key !== 'Escape') return;

                const abertos = Array.from(
                    document.querySelectorAll('[data-trava-scroll]:not([data-painel-externo]):not(.hidden)')
                );

                if (!abertos.length) return;

                // O de maior `z-index` é o que está por cima; empate resolve pelo último no DOM.
                const topo = abertos.reduce(function (alto, caixa) {
                    return (+getComputedStyle(caixa).zIndex || 0) >= (+getComputedStyle(alto).zIndex || 0) ? caixa : alto;
                });

                window.modalPainel(topo.id, false);
                e.__painelFechou = true;
            });
        }
    </script>
@endonce

{{-- ═══════════════════════════════════════════════════════════════════════════════════════════
     Painel-modal — ESQUELETO CANÔNICO dos modais da área autenticada.

     Todo modal que pede uma decisão tem a mesma anatomia, e ela não é negociável por tela:

        1. faixa navy com título (e subtítulo)   — mesma faixa do cabeçalho da página
        2. corpo ROLÁVEL                          — a única parte que cresce
        3. rodapé fixo com o compromisso e as ações

     O que isso conserta, medido em 2026-09-02 nos modais de /app/processos: sem altura máxima nem
     área rolável, o conteúdo passava da viewport do celular e o rodapé — onde ficam o custo e o
     botão que executa — saía da tela sem jeito de alcançar. O modal ficava sem saída no 390px.

     No celular a caixa é uma FOLHA: encosta na base, ocupa a largura inteira e arredonda só o
     topo. Com margem dos quatro lados sobravam 358px de conteúdo, e o polegar alcança a base
     melhor do que o topo flutuante. Do `sm` para cima volta a ser modal centralizado.
     ═══════════════════════════════════════════════════════════════════════════════════════════ --}}
{{-- Atributos extras (o `data-aba` da vigilância, um `onclick` de fundo próprio) passam pelo
     bag; `class` fica de fora porque o esqueleto é o mesmo em toda tela. --}}
<div id="{{ $id }}" data-trava-scroll @if($externo) data-painel-externo @endif
     {{ $attributes->except(['class']) }}
     class="hidden fixed inset-0 items-end sm:items-center justify-center p-0 sm:p-4"
     style="z-index: {{ (int) $z }}; background-color: rgba(17, 24, 39, 0.55)"
     @if($fundo) onclick="if (event.target === event.currentTarget) { {{ $fecharJs }} }" @endif
     role="dialog" aria-modal="true" aria-labelledby="{{ $id }}-titulo">
    {{-- `dvh` depois de `vh`: no Safari a barra de endereço entra na conta do `vh` e o rodapé com o
         botão principal fica atrás dela. --}}
    <div class="bg-white w-full flex flex-col overflow-hidden rounded-t sm:rounded"
         style="max-width: {{ $largura }}; box-shadow: 0 20px 50px rgba(15, 23, 42, 0.28); max-height: 92vh; max-height: 92dvh">

        {{-- Faixa navy: é o mesmo cabeçalho da tela que abriu o modal, então ele lê como
             continuação da página e não como caixa de sistema. O rótulo cinza de 10px que estava
             aqui tinha o peso de qualquer legenda de dentro do próprio modal. --}}
        <div class="flex items-start justify-between gap-3 shrink-0 px-4 sm:px-5 py-3"
             style="background-color: var(--ui-action)">
            <div class="min-w-0">
                <h2 id="{{ $id }}-titulo" class="text-sm font-bold text-white uppercase tracking-wide leading-tight">
                    {{ $titulo }}
                    {{-- Chip do cabeçalho (contagem, "Beta"): SÓLIDO e nunca translúcido — em
                         rgba(255,255,255,.16) sobre o navy ele fica em ~2:1 de contraste e some. --}}
                    {{ $chip ?? '' }}
                </h2>
                @if($subtitulo)
                    <p class="text-xs leading-snug mt-0.5" style="color: #bfd4ec">{{ $subtitulo }}</p>
                @endif
            </div>
            {{-- 40px de alvo: o `&times;` de 20px no canto era o pior alvo de toque da tela
                 justamente para a ação de desistir. --}}
            <button type="button" @if($fecharId) id="{{ $fecharId }}" @else onclick="{{ $fecharJs }}" @endif
                    aria-label="Fechar"
                    class="shrink-0 w-10 h-10 -mr-2 -mt-1 inline-flex items-center justify-center rounded transition-opacity hover:opacity-70"
                    style="color: #bfd4ec">
                <svg class="w-5 h-5" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24" aria-hidden="true">
                    <path stroke-linecap="round" d="M6 6l12 12M18 6L6 18"/>
                </svg>
            </button>
        </div>

        {{-- Única área rolável. Cabeçalho e rodapé ficam `shrink-0` para o custo e o botão nunca
             saírem da tela, por mais que o meio cresça. `padding` no slot `corpo` quando a tela
             quer desenhar as próprias faixas de ponta a ponta (a vigilância tem uma). --}}
        <div @class(['flex-1 overflow-y-auto', 'px-4 sm:px-5 py-4' => ! isset($corpo)])>
            {{ $corpo ?? $slot }}
        </div>

        @isset($rodape)
            {{-- Zona de compromisso: o que se paga e o que executa. `safe-area-inset-bottom` porque
                 no iPhone sem botão físico a barra de gestos come a base do botão principal quando
                 a folha encosta no fim da tela. --}}
            <div class="shrink-0 border-t border-gray-200 bg-gray-50 px-4 sm:px-5 pt-3"
                 style="padding-bottom: calc(0.75rem + env(safe-area-inset-bottom, 0px))">
                {{ $rodape }}
            </div>
        @endisset
    </div>
</div>
