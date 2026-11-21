(function () {
    'use strict';
    // Estado apenas desta aba. A navegação e o histórico pertencem ao SPA compartilhado.
    const destinos = new Map();
    let ativo = null;

    function initComunicacao() {
        const pagina = document.querySelector('[data-comunicacao-tab]');
        if (!pagina || ativo === pagina) return;
        window._cleanupFunctions?.comunicacao?.();
        ativo = pagina;
        const tab = pagina.dataset.comunicacaoTab;
        const links = pagina.querySelectorAll('[data-comunicacao-destino]');
        const destinoAtual = [...links].find(link => link.dataset.comunicacaoDestino === tab);
        const caminho = destinoAtual ? new URL(destinoAtual.href).pathname : null;

        function lembrar() {
            if (location.pathname === caminho) destinos.set(tab, location.pathname + location.search);
        }
        lembrar();
        function filtrar(event) {
            const form = event.target;
            if (!(form instanceof HTMLFormElement) || form.method.toLowerCase() !== 'get' || !window.navigateTo) return;
            const url = new URL(form.action, location.origin);
            if (url.origin !== location.origin || url.pathname !== '/app/marketing') return;
            event.preventDefault();
            url.search = new URLSearchParams(new FormData(form)).toString();
            window.navigateTo(url.pathname + url.search);
        }
        pagina.addEventListener('submit', filtrar);
        links.forEach(link => {
            const salvo = destinos.get(link.dataset.comunicacaoDestino);
            if (salvo && new URL(salvo, location.origin).pathname === new URL(link.href).pathname) {
                link.href = salvo;
            }
        });

        // A altura do inbox acompanha o cabeçalho real, inclusive quando as abas quebram linha.
        const inbox = pagina.querySelector('#wa-app');
        function ajustarInbox() {
            if (inbox?.isConnected) {
                const topo = inbox.getBoundingClientRect().top + window.scrollY;
                inbox.style.setProperty('--comunicacao-inbox-height', Math.max(480, window.innerHeight - topo - 24) + 'px');
            }
        }
        const observer = new ResizeObserver(ajustarInbox);
        observer.observe(pagina.querySelector('.comunicacao-toolbar'));
        window.addEventListener('resize', ajustarInbox);
        document.addEventListener('spa:navegou', lembrar);
        ajustarInbox();
        window._cleanupFunctions = window._cleanupFunctions || {};
        window._cleanupFunctions.comunicacao = () => {
            lembrar();
            pagina.removeEventListener('submit', filtrar);
            observer.disconnect();
            window.removeEventListener('resize', ajustarInbox);
            document.removeEventListener('spa:navegou', lembrar);
            if (ativo === pagina) ativo = null;
        };
    }
    window.initComunicacao = initComunicacao;
    document.addEventListener('spa:navegou', initComunicacao);
    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', initComunicacao, {once: true});
    else initComunicacao();
})();
