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
    // Rótulo opcional em caixa-alta pequena ACIMA do título (padrão do "Cotar monitoramento",
    // `public/js/monitorar-do-card.js`): usado quando o título é o OBJETO da decisão (nº do
    // processo, "2 fontes com falha") e a ação vai no rótulo.
    'rotulo' => null,
])
@php
    $externo = $escExterno === null ? (bool) $fechar : (bool) $escExterno;
    $fecharJs = $fechar ?: "modalPainel('".$id."', false)";
@endphp

@once
    {{-- Caixa e rodapé no padrão de 2026-09-29 (cantos 16px de folha / 12px, rodapé 24px no
         desktop). A faixa do cabeçalho é o `x-modal-cabecalho` — fonte única do visual. --}}
    <style>
        .mp-rico { border-radius: 16px 16px 0 0 !important; }
        .mp-rico .mp-rodape { padding-left: 16px; padding-right: 16px; }
        @media (min-width: 640px) {
            .mp-rico { border-radius: 12px !important; }
            .mp-rico .mp-rodape { padding: 14px 24px; }
        }

        /* "↓ Role para ver mais" — em TODOS os painéis (2026-09-30). Âncora `sticky` de altura zero
           no fim da área rolável: fica colada na borda de baixo enquanto há conteúdo abaixo e não
           acrescenta rolagem própria (a pílula é `absolute`, para cima dela). O degradê diz, antes
           da pílula, que o conteúdo continua. */
        .mp-rolar-ancora { position: sticky; bottom: 0; height: 0; display: flex; justify-content: center;
                           pointer-events: none; z-index: 2; }
        .mp-rolar-ancora::before { content: ''; position: absolute; left: 0; right: 0; bottom: 0; height: 36px;
                                   background: linear-gradient(to bottom, transparent, var(--ui-surface, #fff));
                                   opacity: 0; transition: opacity .15s; }
        .mp-rolar-ancora--ativo::before { opacity: 1; }
        .mp-rolar { position: absolute; bottom: 10px; pointer-events: auto; display: inline-flex; align-items: center;
                    gap: 6px; padding: 7px 14px; border-radius: 9999px; font-size: 13px; font-weight: 600; line-height: 1;
                    color: #fff; background-color: var(--ui-action); box-shadow: 0 4px 14px rgba(15, 23, 42, .28); cursor: pointer; }
        .mp-rolar[hidden] { display: none; }
    </style>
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

        /**
         * "↓ Role para ver mais" em todos os painéis — o que a janela de dados do alvo da consulta
         * já fazia sozinha (`consulta-fontes.js`), agora para a família inteira.
         *
         * Ligado UMA vez e por EVENTO, não por tela: modal com controlador próprio (processos,
         * vigilância, consulta) abre sem passar por `modalPainel`, então a abertura é percebida pela
         * troca de classe do painel; a rolagem, por listener em `document` na fase de captura (o
         * `scroll` não sobe); o conteúdo que cresce depois de aberto, por `ResizeObserver`.
         *
         * Painel que já desenha o próprio indicador (id terminado em `-rolar`, ex. `alvo-dados-rolar`)
         * fica de fora — dois avisos iguais no mesmo modal é ruído.
         */
        if (!window.__mpRolagemLigada) {
            window.__mpRolagemLigada = true;

            const atualizar = function (corpo) {
                const ancora = corpo.querySelector(':scope > .mp-rolar-ancora');
                const botao = ancora && ancora.querySelector('.mp-rolar');
                if (!botao) return;

                const painel = corpo.closest('[data-trava-scroll]');
                const proprio = painel && painel.querySelector('[id$="-rolar"]');
                const falta = corpo.scrollHeight - corpo.clientHeight - corpo.scrollTop;
                const mostrar = !proprio && falta > 12;

                botao.hidden = !mostrar;
                ancora.classList.toggle('mp-rolar-ancora--ativo', mostrar);
            };

            const observar = function (corpo) {
                if (corpo.__mpObservado || typeof ResizeObserver === 'undefined') return;
                corpo.__mpObservado = true;
                const ro = new ResizeObserver(function () { requestAnimationFrame(function () { atualizar(corpo); }); });
                ro.observe(corpo);
                Array.from(corpo.children).forEach(function (filho) { ro.observe(filho); });
            };

            const abertos = function () {
                document.querySelectorAll('[data-trava-scroll]:not(.hidden) [data-mp-corpo]').forEach(function (corpo) {
                    observar(corpo);
                    requestAnimationFrame(function () { atualizar(corpo); });
                });
            };

            document.addEventListener('scroll', function (e) {
                if (e.target && e.target.matches && e.target.matches('[data-mp-corpo]')) atualizar(e.target);
            }, true);

            document.addEventListener('click', function (e) {
                const botao = e.target && e.target.closest && e.target.closest('.mp-rolar');
                if (!botao) return;
                const corpo = botao.closest('[data-mp-corpo]');
                if (corpo) corpo.scrollBy({ top: Math.max(120, corpo.clientHeight * 0.7), behavior: 'smooth' });
            });

            new MutationObserver(function (mudancas) {
                for (const m of mudancas) {
                    if (m.target.hasAttribute && m.target.hasAttribute('data-trava-scroll')) { abertos(); return; }
                }
            }).observe(document.body, { subtree: true, attributes: true, attributeFilter: ['class'] });

            window.addEventListener('resize', abertos);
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
    <div class="mp-rico bg-white w-full flex flex-col overflow-hidden"
         style="max-width: {{ $largura }}; box-shadow: 0 20px 50px rgba(15, 23, 42, 0.28); max-height: 92vh; max-height: 92dvh">

        {{-- Faixa navy: é o mesmo cabeçalho da tela que abriu o modal, então ele lê como
             continuação da página e não como caixa de sistema. O rótulo cinza de 10px que estava
             aqui tinha o peso de qualquer legenda de dentro do próprio modal. --}}
        <x-modal-cabecalho :titulo="$titulo" :rotulo="$rotulo" :subtitulo="$subtitulo"
                           :titulo-id="$id.'-titulo'" :fechar="$fecharId ? null : $fecharJs" :fechar-id="$fecharId">
            @isset($chip)
                <x-slot:chip>{{ $chip }}</x-slot:chip>
            @endisset
        </x-modal-cabecalho>

        {{-- Única área rolável. Cabeçalho e rodapé ficam `shrink-0` para o custo e o botão nunca
             saírem da tela, por mais que o meio cresça. `padding` no slot `corpo` quando a tela
             quer desenhar as próprias faixas de ponta a ponta (a vigilância tem uma). --}}
        <div data-mp-corpo @class(['flex-1 overflow-y-auto', 'px-4 sm:px-5 py-4' => ! isset($corpo)])>
            {{ $corpo ?? $slot }}
            {{-- Indicador de rolagem (ver o script do `@once` acima): nasce escondido e o JS o acende
                 quando há conteúdo abaixo da borda. --}}
            <div class="mp-rolar-ancora" aria-hidden="true">
                <button type="button" class="mp-rolar" tabindex="-1" hidden>
                    <svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M12 5v14m-6-6 6 6 6-6"/></svg>
                    Role para ver mais
                </button>
            </div>
        </div>

        @isset($rodape)
            {{-- Zona de compromisso: o que se paga e o que executa. `safe-area-inset-bottom` porque
                 no iPhone sem botão físico a barra de gestos come a base do botão principal quando
                 a folha encosta no fim da tela. --}}
            <div class="mp-rodape shrink-0 border-t border-gray-200 bg-gray-50 px-4 sm:px-5 pt-3"
                 style="padding-bottom: calc(0.75rem + env(safe-area-inset-bottom, 0px))">
                {{ $rodape }}
            </div>
        @endisset
    </div>
</div>
