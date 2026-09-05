// public/js/status-carregando.js
// Padrão DS de feedback de carregamento para telas que recarregam via AJAX:
// spinner no pill <x-status-carregando> + escurecimento das regiões que realmente
// recarregam. Carregado pelo layout autenticado, disponível em toda tela.
//
// Uso:
//   const ui = window.StatusCarregando.criar(root);              // alvos: [data-carregando]
//   const ui = window.StatusCarregando.criar(root, '.bi-tab-content'); // alvos por seletor
//   ui.iniciar();                 // spinner + dim
//   ui.sucesso();                 // "Atualizado", some sozinho em 1400ms
//   ui.erro('Não foi possível');  // vermelho, fica na tela
//
// MODO SILENCIOSO — `criar(root, seletor, { silencioso: true })`
//
//   Tela onde o recarregamento é gesto de ALTA FREQUÊNCIA (mexer num filtro do BI dispara um
//   ciclo inteiro; são dezenas por sessão). Nela o pill é ruído, e por dois motivos distintos:
//
//   1. "Atualizando…" duplica um sinal que já existe. As regiões que recarregam já escurecem e
//      desfocam, e é isso que a pessoa está olhando. O pill anuncia num canto o que já está
//      acontecendo no meio da tela.
//   2. "Atualizado" é pior: anuncia sucesso de uma coisa que a pessoa acabou de VER acontecer.
//      Confirmação de algo evidente é a definição de movimento decorativo — e some sozinho em
//      1400ms, então também pisca.
//
//   O que o modo silencioso NÃO cala é o erro. Falha não tem sinal ambiente: sem o pill, um
//   filtro que não carregou fica indistinguível de um filtro sem resultado.
//   ui.status(texto, tipo) / ui.carregando(bool)  // primitivas, p/ controle fino (abort)
//
// Se o layout em cache ainda não trouxe este arquivo, as telas usam um shim no-op —
// nunca deixar a ausência dele quebrar a tela.
(function () {
    'use strict';

    // Estado de "recarregando" e movimento do pill agora vêm do sistema de movimento
    // (`motion.css`): `data-motion-ocupado` nas regiões, `.motion-pill` no próprio pill. Antes
    // isto era `style.opacity` inline com `ease-out` nativo e sem porta de movimento reduzido —
    // o único ponto do produto que escurecia tela ignorando a preferência da pessoa.

    function criar(root, seletorAlvos, opcoes) {
        const escopo = root && root.querySelector ? root : document;
        const alvos = seletorAlvos || '[data-carregando]';
        const silencioso = Boolean(opcoes && opcoes.silencioso);
        let timer = null;

        const pill = () => escopo.querySelector('[data-status-carregando]');

        // tipo: 'loading' (spinner girando) | 'success' (some sozinho) | 'error' | undefined
        function status(texto, tipo) {
            const el = pill();
            if (!el) return;
            const spinner = el.querySelector('[data-status-spinner]');
            const alvoTexto = el.querySelector('[data-status-texto]') || el;
            clearTimeout(timer);
            if (!texto) {
                // Sai desmaiando antes de sumir do fluxo. `hidden` imediato cortaria a transição
                // pela metade — e o pill de sucesso desaparecendo em corte lê como falha.
                el.removeAttribute('data-motion-aberto');
                const fechar = () => {
                    if (el.hasAttribute('data-motion-aberto')) return; // reabriu no meio da saída
                    el.classList.add('hidden');
                    el.style.display = '';
                    alvoTexto.textContent = '';
                    if (spinner) spinner.classList.add('hidden');
                };
                if (el.classList.contains('motion-pill')) setTimeout(fechar, 160);
                else fechar();
                return;
            }
            alvoTexto.textContent = texto;
            el.classList.add('motion-pill');
            el.classList.remove('hidden');
            el.style.display = 'inline-flex';
            el.style.color = tipo === 'error' ? 'var(--ui-tint-red-text)' : '';
            if (spinner) spinner.classList.toggle('hidden', tipo !== 'loading');

            // Dois quadros antes de abrir: no mesmo quadro do `display`, o navegador funde as
            // escritas e o pill nasce pronto, sem transição.
            requestAnimationFrame(() => requestAnimationFrame(() => {
                if (!el.classList.contains('hidden')) el.setAttribute('data-motion-aberto', '1');
            }));
            if (tipo === 'success') {
                timer = setTimeout(() => status(''), 1400);
            }
        }

        function carregando(ativo) {
            escopo.querySelectorAll(alvos).forEach((el) => {
                if (window.Motion) {
                    window.Motion.ocupado(el, ativo);
                    return;
                }

                // Fallback para casca que não carrega o runtime de movimento.
                el.style.opacity = ativo ? '0.55' : '';
                el.style.pointerEvents = ativo ? 'none' : '';
                if (ativo) el.setAttribute('aria-busy', 'true');
                else el.removeAttribute('aria-busy');
            });
        }

        return {
            status,
            carregando,
            iniciar(texto) {
                // No modo silencioso o escurecimento das regiões É o sinal de carregamento.
                if (!silencioso) status(texto || 'Atualizando...', 'loading');
                carregando(true);
            },
            sucesso(texto) {
                carregando(false);
                // O dado na tela é a confirmação; um "Atualizado" por cima é ruído.
                if (!silencioso) status(texto || 'Atualizado', 'success');
            },
            erro(texto) {
                carregando(false);
                status(texto || 'Não foi possível atualizar', 'error');
            },
            limpar() {
                carregando(false);
                status('');
            },
        };
    }

    // Shim: mesma API, sem efeito. Telas chamam StatusCarregando.criar() sem checar.
    function shim() {
        const noop = () => {};
        return { status: noop, carregando: noop, iniciar: noop, sucesso: noop, erro: noop, limpar: noop };
    }

    window.StatusCarregando = { criar, shim };
})();
