{{-- ═══════════════════════════════════════════════════════════════════════════════════════════
     "↓ Role para ver mais" — indicador de rolagem de TODOS os modais do sistema (2026-09-30).

     Contrato: marcar a área rolável do modal com `data-mp-corpo`. Só isso. O script abaixo injeta
     a pílula + degradê, mede e acende quando há conteúdo abaixo da borda. Vale para Blade
     (`x-modal-painel`, `x-modal-cobertura`, leitor legal, admin) e para modal montado em JS
     (`monitorar-do-card.js`), porque é ligado UMA vez e reage a eventos, não a telas.

     🔴 O indicador mora FORA da área rolável, como irmão absoluto dela, com `top` = borda de baixo
     da área. A primeira versão era uma âncora `sticky` DENTRO do corpo: o `padding` do corpo
     afastava a âncora da borda, e o degradê parava 16px acima do rodapé, com conteúdo aparecendo
     entre os dois. De fora, a borda é a do próprio corpo — encosta no rodapé em qualquer padding,
     e a largura é `clientWidth` (sem cobrir a barra de rolagem).

     Rodapé fixo dentro da área rolável (total + botões em `position: sticky`) leva
     `data-mp-rodape`: a pílula e o degradê sobem para a borda de cima dele, nunca por baixo do card.

     Incluído no layout autenticado e no `x-modal-painel` (para a view injetada pelo SPA e para
     página fora do layout). O `@once` + a trava em `window` garantem um só listener.
     ═══════════════════════════════════════════════════════════════════════════════════════════ --}}
@once
    <style>
        .mp-rolar-ancora { position: absolute; height: 0; margin: 0 !important; display: flex; justify-content: center;
                           pointer-events: none; z-index: 3; }
        .mp-rolar-ancora::before { content: ''; position: absolute; left: 0; right: 0; bottom: 0; height: 40px;
                                   background: linear-gradient(to bottom, rgba(255, 255, 255, 0), var(--ui-surface, #fff));
                                   opacity: 0; transition: opacity .15s; }
        .mp-rolar-ancora--ativo::before { opacity: 1; }
        .mp-rolar { position: absolute; bottom: 10px; pointer-events: auto; display: inline-flex; align-items: center;
                    gap: 6px; padding: 7px 14px; border-radius: 9999px; font-size: 13px; font-weight: 600; line-height: 1;
                    white-space: nowrap; color: #fff; background-color: var(--ui-action, #1e3a5f);
                    box-shadow: 0 4px 14px rgba(15, 23, 42, .28); cursor: pointer; }
        .mp-rolar[hidden] { display: none; }
    </style>
    <script>
        (function () {
            if (window.__mpRolagemLigada) return;
            window.__mpRolagemLigada = true;

            const PILULA = '<button type="button" class="mp-rolar" tabindex="-1" hidden>'
                + '<svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3" aria-hidden="true">'
                + '<path stroke-linecap="round" stroke-linejoin="round" d="M12 5v14m-6-6 6 6 6-6"/></svg>Role para ver mais</button>';

            const rolavel = function (el) {
                const oy = getComputedStyle(el).overflowY;
                return oy === 'auto' || oy === 'scroll';
            };

            const ro = typeof ResizeObserver !== 'undefined'
                ? new ResizeObserver(function (entradas) {
                    entradas.forEach(function (e) {
                        const corpo = e.target.closest('[data-mp-corpo]');
                        if (corpo) requestAnimationFrame(function () { atualizar(corpo); });
                    });
                })
                : null;

            // Cria a âncora como irmã da área rolável. O pai vira `relative` só se estava estático —
            // é o que ancora o `top` calculado abaixo (offsetParent da área = o pai).
            const garantir = function (corpo) {
                if (corpo.__mpAncora && corpo.__mpAncora.isConnected && corpo.__mpAncora.previousElementSibling === corpo) {
                    return corpo.__mpAncora;
                }
                const pai = corpo.parentElement;
                if (!pai) return null;
                if (getComputedStyle(pai).position === 'static') pai.style.position = 'relative';

                const ancora = document.createElement('div');
                ancora.className = 'mp-rolar-ancora';
                ancora.setAttribute('aria-hidden', 'true');
                ancora.innerHTML = PILULA;
                corpo.insertAdjacentElement('afterend', ancora);
                corpo.__mpAncora = ancora;

                if (ro) {
                    ro.observe(corpo);
                    Array.from(corpo.children).forEach(function (filho) { ro.observe(filho); });
                }

                return ancora;
            };

            // Só escreve o que mudou: a escrita dispara o MutationObserver abaixo.
            const definir = function (el, prop, valor) { if (el.style[prop] !== valor) el.style[prop] = valor; };

            const atualizar = function (corpo) {
                if (!corpo.isConnected || !corpo.getClientRects().length) return;

                const ancora = garantir(corpo);
                const botao = ancora && ancora.querySelector('.mp-rolar');
                if (!botao) return;

                const falta = corpo.scrollHeight - corpo.clientHeight - corpo.scrollTop;
                const mostrar = rolavel(corpo) && corpo.clientHeight > 0 && falta > 12;

                if (mostrar) {
                    // Rodapé fixo (`sticky`) DENTRO da área rolável, marcado com `data-mp-rodape`: a
                    // pílula sobe para cima dele. Na borda do corpo ela caía sobre os botões do rodapé.
                    let recuo = 0;
                    const rodape = corpo.querySelector('[data-mp-rodape]');
                    if (rodape && rodape.getClientRects().length) {
                        const bordaCorpo = corpo.getBoundingClientRect().top + corpo.clientTop + corpo.clientHeight;
                        recuo = Math.max(0, bordaCorpo - rodape.getBoundingClientRect().top);
                    }
                    definir(ancora, 'top', (corpo.offsetTop + corpo.clientTop + corpo.clientHeight - recuo) + 'px');
                    definir(ancora, 'left', (corpo.offsetLeft + corpo.clientLeft) + 'px');
                    definir(ancora, 'width', corpo.clientWidth + 'px');
                }
                if (botao.hidden === mostrar) botao.hidden = !mostrar;
                if (ancora.classList.contains('mp-rolar-ancora--ativo') !== mostrar) {
                    ancora.classList.toggle('mp-rolar-ancora--ativo', mostrar);
                }
            };

            let agendado = false;
            const varrer = function () {
                if (agendado) return;
                agendado = true;
                requestAnimationFrame(function () {
                    agendado = false;
                    document.querySelectorAll('[data-mp-corpo]').forEach(atualizar);
                });
            };
            window.mpRolagemAtualizar = varrer;

            document.addEventListener('scroll', function (e) {
                if (e.target && e.target.matches && e.target.matches('[data-mp-corpo]')) atualizar(e.target);
            }, true);

            document.addEventListener('click', function (e) {
                const botao = e.target && e.target.closest && e.target.closest('.mp-rolar');
                if (!botao) return;
                const ancora = botao.parentElement;
                const corpo = ancora && ancora.previousElementSibling;
                if (corpo && corpo.hasAttribute('data-mp-corpo')) {
                    corpo.scrollBy({ top: Math.max(120, corpo.clientHeight * 0.7), behavior: 'smooth' });
                }
            });

            // Abertura de modal = troca de classe/estilo/`hidden` (Blade) ou nó novo (modal em JS).
            // Mudança dentro da própria âncora é ignorada, senão o observador acorda a si mesmo.
            // 🔴 Só acorda quando a mudança toca um corpo de modal: no próprio corpo, dentro dele, num
            // ancestral (o modal que abre) ou num nó novo que traz um (09/12/2026). Antes, qualquer
            // troca de classe na página agendava a varredura, e cada varredura força layout: na etapa
            // de fontes da consulta (330 cards marcados por JS) eram ~0,6 s de tela travada na carga.
            const tocaCorpo = function (no) {
                return !!(no && no.nodeType === 1
                    && (no.closest('[data-mp-corpo]') || no.querySelector('[data-mp-corpo]')));
            };
            const ligar = function () {
                new MutationObserver(function (mudancas) {
                    for (const m of mudancas) {
                        const alvo = m.target.nodeType === 1 ? m.target : m.target.parentElement;
                        if (alvo && alvo.closest && alvo.closest('.mp-rolar-ancora')) continue;
                        if (!tocaCorpo(alvo) && !Array.from(m.addedNodes).some(tocaCorpo)) continue;
                        varrer();
                        return;
                    }
                }).observe(document.body, {
                    subtree: true, childList: true, attributes: true, attributeFilter: ['class', 'style', 'hidden', 'open'],
                });
                varrer();
            };

            if (document.body) ligar(); else document.addEventListener('DOMContentLoaded', ligar);
            window.addEventListener('resize', varrer);
        })();
    </script>
@endonce
