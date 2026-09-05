// Sistema de Toast Global
//
// Movimento: entra deslizando 16px da direita com blur (materialização), sai só com fade e 8px.
// A assimetria é proposital — a entrada anuncia um resultado que a pessoa está esperando; a
// saída é automática, por timeout, e ela nem está olhando. Dar à saída o mesmo peso da entrada
// faz o canto da tela piscar a cada operação salva.
//
// Os estados moram em `motion.css` (`.motion-toast`). Aqui só se decide quando cada um vale.

const TOAST_SAIDA_MS = 200; // precisa cobrir --motion-saida (140ms) + folga de agendamento

function toastMovimentoReduzido() {
    return Boolean(window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches);
}

function showToast(message, type = 'info', duration = 5000) {
    const container = document.getElementById('toast-container');
    if (!container) return;

    const toast = document.createElement('div');
    const toastId = 'toast-' + Date.now() + '-' + Math.random().toString(36).slice(2, 7);

    // Cores baseadas no tipo
    const colors = {
        success: 'bg-green-500 text-white',
        error: 'bg-red-500 text-white',
        warning: 'bg-yellow-500 text-black',
        info: 'bg-blue-500 text-white'
    };

    // Ícones baseados no tipo
    const icons = {
        success: '✓',
        error: '✕',
        warning: '⚠',
        info: 'ℹ'
    };

    toast.id = toastId;
    toast.className = `motion-toast ${colors[type] || colors.info} px-6 py-4 rounded-lg shadow-lg flex items-center gap-3`;

    // `role`/`aria-live` por tipo: erro interrompe a leitura em curso, o resto espera a pausa.
    toast.setAttribute('role', type === 'error' ? 'alert' : 'status');
    toast.setAttribute('aria-live', type === 'error' ? 'assertive' : 'polite');

    toast.innerHTML = `
        <span class="text-lg font-bold" aria-hidden="true">${icons[type] || icons.info}</span>
        <span class="flex-1">${message}</span>
        <button onclick="closeToast('${toastId}')" aria-label="Fechar aviso"
                class="motion-pressiona text-current opacity-70 hover:opacity-100 text-xl font-bold">&times;</button>
    `;

    container.appendChild(toast);

    // Dois quadros: o primeiro pinta o estado de repouso (deslocado, transparente), o segundo
    // dispara a transição. Num só, o navegador funde as duas escritas e o toast surge pronto —
    // era o que o `setTimeout(100)` da versão anterior tentava resolver por tentativa e erro.
    requestAnimationFrame(() => requestAnimationFrame(() => {
        toast.setAttribute('data-motion-aberto', '1');
    }));

    if (duration > 0) {
        const timer = setTimeout(() => closeToast(toastId), duration);
        toast.dataset.timer = String(timer);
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
