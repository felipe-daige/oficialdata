(function () {
    'use strict';

    try {
        const chaves = JSON.parse(document.currentScript.dataset.chaves);
        const agora = Date.now();
        const umMes = 30 * 24 * 60 * 60 * 1000;
        const salva = localStorage.getItem('ficha_origem');
        if (salva) {
            try {
                const atual = JSON.parse(salva);
                const em = Date.parse(atual?.em);
                const temOrigem = chaves.some((chave) => chave !== 'landing'
                    && typeof atual?.[chave] === 'string' && atual[chave].trim() !== '');
                if (temOrigem && em <= agora && agora - em < umMes) return;
            } catch {
                // Uma entrada ilegível pode ser substituída por um primeiro toque válido.
            }
        }

        const params = new URLSearchParams(location.search);
        const origem = {};
        chaves.forEach((chave) => {
            if (chave === 'landing' || chave === 'referrer') return;
            const valor = params.get(chave)?.trim();
            if (valor) origem[chave] = valor.slice(0, 200);
        });
        if (document.referrer) {
            const referrer = new URL(document.referrer);
            const host = (url) => url.hostname.replace(/^www\./, '');
            if (['http:', 'https:'].includes(referrer.protocol) && host(referrer) !== host(location)) {
                origem.referrer = referrer.origin.slice(0, 200);
            }
        }

        if (Object.keys(origem).length === 0) return;
        origem.landing = location.pathname.slice(0, 200);
        origem.em = new Date(agora).toISOString();
        localStorage.setItem('ficha_origem', JSON.stringify(origem));
    } catch {
        // Armazenamento indisponível: a visita e os formulários seguem normalmente.
    }
})();
