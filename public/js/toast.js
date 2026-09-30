// Sistema de Toast Global
//
// Visual (2026-09-30): cartão na cor da superfície, com ícone num círculo suave na cor do tipo e
// uma barra fina que mostra o tempo que falta — no lugar da caixa chapada azul/verde/vermelha com
// símbolo de texto, que usava cor Tailwind de fundo (proibido no design system: `oklch()` não
// renderiza em todo navegador). O estilo vem DESTE arquivo (`injetarEstiloToast`), não de um CSS
// do layout: o toast.js é carregado por mais de um layout e todos têm de ganhar o mesmo visual,
// sem depender de alguém lembrar de linkar uma folha nova.
//
// Movimento: entra deslizando 16px da direita com blur (materialização), sai só com fade e 8px.
// A assimetria é proposital — a entrada anuncia um resultado que a pessoa está esperando; a
// saída é automática, por timeout, e ela nem está olhando. Dar à saída o mesmo peso da entrada
// faz o canto da tela piscar a cada operação salva.
//
// Os estados de movimento moram em `motion.css` (`.motion-toast`). Aqui só se decide quando cada
// um vale. Mouse em cima PAUSA o tempo (e a barra): quem está lendo não perde o aviso no meio.

const TOAST_SAIDA_MS = 200; // precisa cobrir --motion-saida (140ms) + folga de agendamento

const TOAST_ICONES = {
    success: '<path stroke-linecap="round" stroke-linejoin="round" d="M5 12.5l4.5 4.5L19 7.5"/>',
    error: '<path stroke-linecap="round" stroke-linejoin="round" d="M12 8v5m0 3.5h.01M10.3 3.9L2.6 17.3A2 2 0 004.3 20h15.4a2 2 0 001.7-2.7L13.7 3.9a2 2 0 00-3.4 0z"/>',
    warning: '<path stroke-linecap="round" stroke-linejoin="round" d="M12 8v5m0 3.5h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/>',
    info: '<path stroke-linecap="round" stroke-linejoin="round" d="M12 11v5m0-8.5h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/>'
};

function injetarEstiloToast() {
    if (document.getElementById('od-toast-estilo')) return;
    const estilo = document.createElement('style');
    estilo.id = 'od-toast-estilo';
    estilo.textContent = `
#toast-container.od-toast-pilha {
    position: fixed; top: 72px; right: 20px; left: auto; z-index: 90;
    display: flex; flex-direction: column; align-items: flex-end; gap: 10px;
    width: min(400px, calc(100vw - 32px)); pointer-events: none;
}
#toast-container.od-toast-pilha > .od-toast { margin: 0; }
.od-toast, .od-toast * { box-sizing: border-box; }
.od-toast {
    --od-toast-cor: #2563eb; --od-toast-suave: rgba(37, 99, 235, .12);
    position: relative; overflow: hidden; pointer-events: auto; width: 100%;
    display: flex; align-items: flex-start; gap: 12px;
    padding: 14px 12px 16px 14px;
    background: var(--ui-surface, #fff); color: var(--ui-text, #0f172a);
    border: 1px solid var(--ui-border, #e2e8f0); border-radius: 14px;
    box-shadow: 0 1px 2px rgba(15, 23, 42, .06), 0 12px 32px -8px rgba(15, 23, 42, .22);
    font-size: 14px; line-height: 1.45;
}
.od-toast--success { --od-toast-cor: #16a34a; --od-toast-suave: rgba(22, 163, 74, .13); }
.od-toast--error   { --od-toast-cor: #dc2626; --od-toast-suave: rgba(220, 38, 38, .12); }
.od-toast--warning { --od-toast-cor: #d97706; --od-toast-suave: rgba(217, 119, 6, .14); }
.od-toast__icone {
    flex-shrink: 0; width: 32px; height: 32px; border-radius: 999px;
    display: grid; place-items: center;
    background: var(--od-toast-suave); color: var(--od-toast-cor);
}
.od-toast__icone svg { width: 18px; height: 18px; }
.od-toast__msg { flex: 1; min-width: 0; margin: 0; padding-top: 5px; font-weight: 500; overflow-wrap: anywhere; }
.od-toast__msg a { color: var(--od-toast-cor); font-weight: 600; text-decoration: underline; }
.od-toast__fechar {
    flex-shrink: 0; width: 28px; height: 28px; margin: 2px 0 0; border: 0; border-radius: 8px;
    display: grid; place-items: center; cursor: pointer;
    background: transparent; color: var(--ui-text-muted, #64748b);
}
.od-toast__fechar:hover { background: var(--ui-surface-muted, #f1f5f9); color: var(--ui-text, #0f172a); }
.od-toast__fechar:focus-visible { outline: 2px solid var(--od-toast-cor); outline-offset: 1px; }
.od-toast__fechar svg { width: 14px; height: 14px; }
.od-toast__tempo {
    position: absolute; left: 0; right: 0; bottom: 0; height: 3px;
    background: var(--od-toast-cor); opacity: .55; transform-origin: left center;
    animation: od-toast-tempo linear forwards;
}
.od-toast:hover .od-toast__tempo, .od-toast:focus-within .od-toast__tempo { animation-play-state: paused; }
@keyframes od-toast-tempo { from { transform: scaleX(1); } to { transform: scaleX(0); } }
@media (max-width: 640px) {
    #toast-container.od-toast-pilha { top: 64px; right: 16px; left: 16px; width: auto; align-items: stretch; }
}
@media (prefers-reduced-motion: reduce) { .od-toast__tempo { animation: none; opacity: 0; } }
`;
    document.head.appendChild(estilo);
}

function toastMovimentoReduzido() {
    return Boolean(window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches);
}

function showToast(message, type = 'info', duration = 5000) {
    const container = document.getElementById('toast-container');
    if (!container) return;

    injetarEstiloToast();
    container.classList.add('od-toast-pilha');

    const tipo = TOAST_ICONES[type] ? type : 'info';
    const toast = document.createElement('div');
    const toastId = 'toast-' + Date.now() + '-' + Math.random().toString(36).slice(2, 7);

    toast.id = toastId;
    toast.className = `motion-toast od-toast od-toast--${tipo}`;

    // `role`/`aria-live` por tipo: erro interrompe a leitura em curso, o resto espera a pausa.
    toast.setAttribute('role', tipo === 'error' ? 'alert' : 'status');
    toast.setAttribute('aria-live', tipo === 'error' ? 'assertive' : 'polite');

    toast.innerHTML = `
        <span class="od-toast__icone" aria-hidden="true">
            <svg fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">${TOAST_ICONES[tipo]}</svg>
        </span>
        <p class="od-toast__msg">${message}</p>
        <button type="button" onclick="closeToast('${toastId}')" aria-label="Fechar aviso" class="od-toast__fechar motion-pressiona">
            <svg fill="none" stroke="currentColor" stroke-width="2.2" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" d="M6 6l12 12M18 6L6 18"/></svg>
        </button>
        ${duration > 0 ? `<span class="od-toast__tempo" aria-hidden="true" style="animation-duration:${duration}ms"></span>` : ''}
    `;

    container.appendChild(toast);

    // Dois quadros: o primeiro pinta o estado de repouso (deslocado, transparente), o segundo
    // dispara a transição. Num só, o navegador funde as duas escritas e o toast surge pronto —
    // era o que o `setTimeout(100)` da versão anterior tentava resolver por tentativa e erro.
    requestAnimationFrame(() => requestAnimationFrame(() => {
        toast.setAttribute('data-motion-aberto', '1');
    }));

    if (duration > 0) {
        // Relógio que PAUSA com o mouse em cima (a barra pausa junto, pelo CSS).
        let restante = duration;
        let inicio = Date.now();
        const agendar = () => {
            inicio = Date.now();
            toast.dataset.timer = String(setTimeout(() => closeToast(toastId), restante));
        };
        toast.addEventListener('mouseenter', () => {
            clearTimeout(Number(toast.dataset.timer));
            restante = Math.max(restante - (Date.now() - inicio), 400);
        });
        toast.addEventListener('mouseleave', () => {
            if (toast.dataset.saindo !== '1') agendar();
        });
        agendar();
    }

    return toastId;
}

function closeToast(toastId) {
    const toast = document.getElementById(toastId);
    if (!toast || toast.dataset.saindo === '1') return;

    toast.dataset.saindo = '1';
    if (toast.dataset.timer) clearTimeout(Number(toast.dataset.timer));

    if (toastMovimentoReduzido()) {
        toast.remove();
        return;
    }

    toast.removeAttribute('data-motion-aberto');
    toast.setAttribute('data-motion-saindo', '1');
    setTimeout(() => toast.remove(), TOAST_SAIDA_MS);
}

// Função para limpar todos os toasts
function clearAllToasts() {
    const container = document.getElementById('toast-container');
    if (!container) return;

    // Um a um, para cada um sair com a própria transição. Zerar o `innerHTML` faz a pilha
    // inteira desaparecer no mesmo quadro, que lê como falha de renderização.
    Array.from(container.children).forEach((toast) => {
        if (toast.id) closeToast(toast.id);
        else toast.remove();
    });
}
