(function () {
    'use strict';

    const ATRASO_MS = 150;
    const DEMORA_MS = 10000;
    const paginas = {
        '/app/relatorios': 'relatorios',
        '/app/consultas': 'consultas',
        '/app/certidoes': 'consultas',
        '/app/pedidos': 'pedidos',
        '/app/plano': 'plano',
    };
    const menu = '.a-nav a, .a-nav-cel a, .a-perfil-link';
    let inicio;
    let demora;
    let original;

    function qual(caminho) {
        // O pedido aberto ocupa a janela toda, sem o menu: desenhar a área no lugar dele mentiria.
        if (/^\/app\/pedido\//.test(caminho)) return null;
        if (!caminho.startsWith('/app/') || caminho === '/app/sair') return null;
        return paginas[caminho] || 'generico';
    }

    function destino(evento, link, atual) {
        if (evento.button !== 0 || evento.ctrlKey || evento.metaKey || evento.shiftKey || evento.altKey || evento.defaultPrevented) return null;
        if ((link.target && link.target.toLowerCase() !== '_self') || link.download || link.semEsqueleto) return null;

        const de = new URL(atual);
        const para = new URL(link.href, de);
        if (para.origin !== de.origin || !qual(para.pathname)) return null;
        if (para.pathname === de.pathname && para.search === de.search) return null;
        return para.href;
    }

    // O pedido de cada consulta segue em /app/certidoes/{slug}/pedir, mas no menu ele é de Consultas.
    function secao(caminho, caminhos) {
        caminho = caminho.replace(/^\/app\/certidoes(?=\/|$)/, '/app/consultas');
        return caminhos.reduce((melhor, candidato) => {
            const casa = caminho === candidato || caminho.startsWith(candidato + '/');
            return casa && (!melhor || candidato.length > melhor.length) ? candidato : melhor;
        }, null);
    }

    function clonar(chave) {
        return document.querySelector('template[data-esqueleto="' + CSS.escape(chave) + '"]')?.content.cloneNode(true) || null;
    }

    function mostrar(chave, url, limite = Date.now() + DEMORA_MS) {
        const main = document.querySelector('.a-main');
        const tela = main?.querySelector('.a-tela');
        const desenho = clonar(chave);
        if (!tela || !desenho) return false;

        const links = Array.from(document.querySelectorAll(menu));
        if (!original) {
            const filhos = Array.from(tela.childNodes);
            const atuais = links.map(link => [link, link.getAttribute('aria-current')]);
            original = { tela, main, filhos, atuais, busy: main.getAttribute('aria-busy') };
        }

        const status = document.createElement('p');
        status.className = 'a-sr';
        status.setAttribute('role', 'status');
        status.textContent = 'Carregando';
        tela.replaceChildren(desenho, status);
        main.setAttribute('aria-busy', 'true');

        const caminho = new URL(url, location.href).pathname;
        const ativo = secao(caminho, links.map(link => link.pathname));
        links.forEach(link => {
            if (link.pathname === ativo) link.setAttribute('aria-current', 'page');
            else link.removeAttribute('aria-current');
        });
        window.scrollTo(0, 0);

        clearTimeout(demora);
        demora = setTimeout(() => {
            const aviso = document.createElement('p');
            aviso.className = 'a-aviso esq-demora';
            aviso.textContent = 'Está demorando mais que o normal. ';
            const tentar = document.createElement('a');
            tentar.href = url;
            tentar.setAttribute('data-sem-esqueleto', '');
            tentar.textContent = 'Tentar de novo';
            aviso.append(tentar);
            tela.firstElementChild.after(aviso);
        }, Math.max(0, limite - Date.now()));
        return true;
    }

    function restaurar() {
        clearTimeout(inicio);
        clearTimeout(demora);
        if (!original) return;

        const { tela, main, filhos, atuais, busy } = original;
        tela.replaceChildren(...filhos);
        if (busy === null) main.removeAttribute('aria-busy');
        else main.setAttribute('aria-busy', busy);
        atuais.forEach(([link, atual]) => {
            if (atual === null) link.removeAttribute('aria-current');
            else link.setAttribute('aria-current', atual);
        });
        original = null;
    }

    window.FichaEsqueleto = { ATRASO_MS, DEMORA_MS, qual, destino, secao, clonar, mostrar, restaurar };

    // O window recebe o clique depois dos ouvintes da gaveta e do fichário.
    window.addEventListener('click', evento => {
        const anchor = evento.target.closest?.('a[href]');
        if (!anchor) return;

        const url = destino(evento, {
            href: anchor.href,
            target: anchor.target,
            download: anchor.hasAttribute('download'),
            semEsqueleto: Boolean(anchor.closest('[data-sem-esqueleto]')),
        }, location.href);
        if (!url) return;

        const limite = Date.now() + DEMORA_MS;
        clearTimeout(inicio);
        clearTimeout(demora);
        inicio = setTimeout(() => mostrar(qual(new URL(url).pathname), url, limite), ATRASO_MS);
    });

    window.addEventListener('pageshow', evento => {
        if (evento.persisted) restaurar();
    });
})();
