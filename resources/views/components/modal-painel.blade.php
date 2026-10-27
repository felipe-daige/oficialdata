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
    // Como o clique no FUNDO se comporta (decisão de 2026-10-27, pedido do Felipe):
    //   true        — fecha, igual ao X e ao Esc. É o padrão, inclusive em confirmação destrutiva:
    //                 o fundo nunca CONFIRMA nada, ele desiste, e desistir é a saída segura.
    //   'confirma'  — pede um segundo clique. Só para formulário com dado já digitado (documento,
    //                 senha, lista colada), onde fechar não é desistir, é apagar trabalho.
    //   false       — ignora o clique. Sobrou para o painel que traz `onclick` PRÓPRIO no bag
    //                 (os de cobertura, que precisam de `stopPropagation` por abrirem sobre outro
    //                 modal). Não usar para prender o usuário na caixa.
    'fundo' => true,
    // Rótulo opcional em caixa-alta pequena ACIMA do título (padrão do "Cotar monitoramento",
    // `public/js/monitorar-do-card.js`): usado quando o título é o OBJETO da decisão (nº do
    // processo, "2 fontes com falha") e a ação vai no rótulo.
    'rotulo' => null,
])
@php
    $externo = $escExterno === null ? (bool) $fechar : (bool) $escExterno;
    // Sem controlador próprio mas COM `fecharId`, quem sabe fechar é o botão da tela: o X carrega
    // aquele id e o JS da tela já pendurou nele a limpeza (devolver scroll, zerar estado). Chamar
    // `modalPainel()` cru pelo fundo pularia essa limpeza — então o fundo e o Esc CLICAM no X.
    $fecharJs = $fechar
        ?: ($fecharId ? "document.getElementById('".$fecharId."').click()" : "modalPainel('".$id."', false)");
    $fundoModo = $fundo === 'confirma' ? 'confirma' : ($fundo ? 'fecha' : 'preso');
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
            window.modalPainelFundoDesarmar(caixa);

            if (abrir) {
                const sidebar = document.querySelector('.sidebar');
                const desloca = sidebar && getComputedStyle(sidebar).position === 'sticky' ? sidebar.offsetWidth : 0;
                caixa.style.paddingLeft = desloca ? desloca + 'px' : '';
            }

            window.modalPainelScroll();
        };

        /**
         * Clique no fundo de um painel `fundo="confirma"`: o PRIMEIRO só avisa, o segundo fecha.
         *
         * Vale apenas para formulário com dado já digitado, onde fechar apaga trabalho. Devolve
         * `true` quando o chamador pode fechar. Sem o aviso no DOM (painel montado antes desta
         * versão) devolve `true` na hora — o fundo fecha, que é o padrão.
         */
        window.modalPainelFundoArmado = function (caixa) {
            const aviso = caixa.querySelector('[data-mp-aviso-fundo]');

            if (!aviso || caixa.dataset.fundoArmado === '1') return true;

            caixa.dataset.fundoArmado = '1';
            aviso.hidden = false;
            clearTimeout(caixa.__mpFundoTimer);
            // Some sozinho: o aviso que fica de pé vira moldura do modal e para de ser aviso.
            caixa.__mpFundoTimer = setTimeout(function () { window.modalPainelFundoDesarmar(caixa); }, 6000);

            return false;
        };

        /** Volta ao estado "um clique ainda não basta" — ao abrir, ao fechar e a cada clique DENTRO. */
        window.modalPainelFundoDesarmar = function (caixa) {
            if (!caixa || caixa.dataset.fundoArmado !== '1') return;

            clearTimeout(caixa.__mpFundoTimer);
            caixa.dataset.fundoArmado = '';

            const aviso = caixa.querySelector('[data-mp-aviso-fundo]');
            if (aviso) aviso.hidden = true;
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

{{-- Indicador "↓ Role para ver mais" de todos os modais (mora no componente próprio). --}}
<x-modal-rolagem />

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
     @if($fundoModo === 'fecha')
         onclick="if (event.target === event.currentTarget) { {{ $fecharJs }} }"
     @elseif($fundoModo === 'confirma')
         {{-- Clique DENTRO desarma: quem voltou a mexer no formulário não está mais saindo. --}}
         onclick="if (event.target !== event.currentTarget) { window.modalPainelFundoDesarmar(this) } else if (window.modalPainelFundoArmado(this)) { {{ $fecharJs }} }"
     @endif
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
        </div>

        @if($fundoModo === 'confirma')
            {{-- Faixa do segundo clique. `hidden` ATRIBUTO (não a classe `hidden`, que perde para
                 utilitária de display no CSS buildado) e `role="status"` para o leitor de tela
                 anunciar sem roubar o foco de onde o usuário estava digitando. --}}
            <p data-mp-aviso-fundo hidden role="status"
               class="shrink-0 border-t border-gray-200 px-4 sm:px-5 py-2 text-sm leading-relaxed"
               style="background-color: var(--ui-tint-amber-bg); color: var(--ui-tint-amber-text)">
                Fechar agora descarta o que você preencheu. Clique fora de novo para sair.
            </p>
        @endif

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
