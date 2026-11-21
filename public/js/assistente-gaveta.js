// Init nomeado pelo mesmo motivo do `assistente.js`: o SPA religa pelo `data-spa-init` do <script>.
window.initAssistenteGaveta = () => {
    // Gaveta de conversas. Arquivo próprio de propósito: o `assistente.js` cuida do turno ao vivo (SSE,
    // etapas, prévia) e nada aqui depende dele. Abrir conversa é link `data-link` — o SPA troca o `#app`
    // e a tela inteira renasce, então a gaveta não precisa saber nada do estado da conversa.
    const root = document.querySelector('[data-assistente]');
    if (!root || root.dataset.gavetaReady) return;
    root.dataset.gavetaReady = '1';

    const gaveta = root.querySelector('[data-gaveta]');
    const veu = root.querySelector('[data-gaveta-veu]');
    const abrirBtn = root.querySelector('[data-gaveta-abrir]');
    const lista = root.querySelector('[data-lista]');
    const estado = root.querySelector('[data-lista-estado]');
    const mais = root.querySelector('[data-mais]');
    const busca = root.querySelector('[data-busca]');
    const modal = document.getElementById('assistente-excluir');
    if (!gaveta || !lista) return;

    const el = (tag, text, cls) => { const n = document.createElement(tag); if (text != null) n.textContent = text; if (cls) n.className = cls; return n; };
    const token = () => document.querySelector('meta[name="csrf-token"]')?.content || '';
    // `let`: o + e o primeiro pedido trocam a conversa aberta sem o SPA repintar a tela (evento abaixo).
    let conversaAtual = Number(root.dataset.conversaId || 0);
    // `carregada` = a lista na tela é a do servidor, inteira e sem busca. Só nela se pinta conversa nova
    // localmente; numa gaveta nunca aberta, uma linha solta esconderia o resto, e abrir já busca a lista.
    let cursor = null, carregando = false, carregada = false, termo = '', alvoExcluir = null;

    async function pedir(path, opcoes = {}) {
        const r = await fetch('/app/assistente/' + path, {
            credentials: 'same-origin',
            headers: { Accept: 'application/json', 'Content-Type': 'application/json', 'X-CSRF-TOKEN': token() },
            ...opcoes,
        });
        const corpo = await r.json().catch(() => ({}));
        if (!r.ok) throw new Error(corpo.message || 'Não foi possível concluir. Tente de novo.');
        return corpo;
    }

    // Grupos por data, na janela de São Paulo: a pessoa lê "hoje" pelo relógio dela, não pelo UTC do servidor.
    const DIA = 86400000;
    const diaSp = (d) => new Date(d.toLocaleDateString('en-CA', { timeZone: 'America/Sao_Paulo' }) + 'T00:00:00');
    function grupoDe(iso) {
        const data = new Date(iso);
        if (Number.isNaN(data.getTime())) return 'Antigas';
        const dias = Math.round((diaSp(new Date()) - diaSp(data)) / DIA);
        if (dias <= 0) return 'Hoje';
        if (dias <= 7) return 'Últimos 7 dias';
        return data.toLocaleDateString('pt-BR', { month: 'long', year: 'numeric', timeZone: 'America/Sao_Paulo' })
            .replace(/^./, (c) => c.toUpperCase());
    }

    const SP = 'America/Sao_Paulo';
    const hora = (d) => d.toLocaleTimeString('pt-BR', { hour: '2-digit', minute: '2-digit', timeZone: SP });

    /**
     * Linha de apoio do item: quando foi a última atividade, no relógio de São Paulo. `atualizada_em` é ISO
     * com fuso, então `new Date` lê certo — ao contrário do `Y-M-D` puro, que o JS leria como UTC e imprimiria
     * um dia a menos aqui (a mesma armadilha documentada no `assistente.js`).
     */
    function apoioDe(iso) {
        const data = new Date(iso);
        if (Number.isNaN(data.getTime())) return '';
        const diasAtras = Math.round((diaSp(new Date()) - diaSp(data)) / DIA);
        if (diasAtras <= 0) return hora(data);
        if (diasAtras === 1) return 'Ontem, ' + hora(data);
        if (diasAtras <= 7) {
            const semana = data.toLocaleDateString('pt-BR', { weekday: 'long', timeZone: SP }).replace('-feira', '');
            return semana.replace(/^./, (c) => c.toUpperCase()) + ', ' + hora(data);
        }
        const mesmoAno = data.toLocaleDateString('en-CA', { timeZone: SP }).slice(0, 4)
            === new Date().toLocaleDateString('en-CA', { timeZone: SP }).slice(0, 4);
        return data.toLocaleDateString('pt-BR', mesmoAno
            ? { day: 'numeric', month: 'short', timeZone: SP }
            : { day: 'numeric', month: 'short', year: 'numeric', timeZone: SP }).replace('.', '');
    }

    function linha(item) {
        const box = el('div', null, 'assistente__item' + (item.id === conversaAtual ? ' assistente__item--ativo' : ''));
        box.dataset.id = item.id;
        const linha1 = el('div', null, 'assistente__item-linha');
        const texto = el('div', null, 'assistente__item-texto');
        const link = el('a', item.titulo, 'assistente__item-link');
        link.href = '/app/assistente?conversa=' + item.id;
        link.dataset.link = '';
        link.dataset.noActive = '';
        if (item.id === conversaAtual) link.setAttribute('aria-current', 'page');
        const apoio = el('small', apoioDe(item.atualizada_em), 'assistente__item-apoio');
        texto.append(link, apoio);
        linha1.append(texto);

        const acoes = el('div', null, 'assistente__item-acoes');
        const menu = el('button', '⋯', 'assistente__item-mais');
        menu.type = 'button';
        menu.setAttribute('aria-label', 'Ações da conversa ' + item.titulo);
        menu.setAttribute('aria-expanded', 'false');
        const caixa = el('div', null, 'assistente__item-menu');
        caixa.hidden = true;

        const renomear = el('button', 'Renomear', 'assistente__item-acao');
        renomear.type = 'button';
        renomear.addEventListener('click', () => renomearItem(box, item));

        const excluir = el('button', 'Excluir', 'assistente__item-acao');
        excluir.type = 'button';
        excluir.addEventListener('click', () => {
            alvoExcluir = item;
            modal?.querySelector('[data-excluir-nome]')?.replaceChildren(document.createTextNode(item.titulo));
            modal?.classList.remove('hidden');
            caixa.hidden = true;
            menu.setAttribute('aria-expanded', 'false');
        });

        caixa.append(renomear, excluir);
        menu.addEventListener('click', () => {
            const abrindo = caixa.hidden;
            fecharMenus();
            caixa.hidden = !abrindo;
            menu.setAttribute('aria-expanded', abrindo ? 'true' : 'false');
        });
        acoes.append(menu);
        linha1.append(acoes);
        // O menu é um BLOCO abaixo do título, não uma camada flutuante: dentro de `.assistente__rolo`
        // (`overflow-y:auto`, que clipa nos dois eixos) o menu do último item nascia fora da área visível,
        // e Renomear/Excluir ficavam inalcançáveis justamente na conversa mais antiga da página.
        box.append(linha1, caixa);
        return box;
    }

    const caixaDoItem = (box) => box.querySelector('.assistente__item-menu');

    function renomearItem(box, item) {
        const link = box.querySelector('.assistente__item-link');
        const apoio = box.querySelector('.assistente__item-apoio');
        const campo = el('input', null, 'assistente__item-campo');
        campo.type = 'text';
        campo.value = item.titulo;
        campo.maxLength = 120;
        campo.setAttribute('aria-label', 'Novo nome da conversa');
        caixaDoItem(box).hidden = true;
        if (apoio) apoio.hidden = true;
        link.replaceWith(campo);
        campo.focus();
        campo.select();

        const encerrar = (titulo) => {
            item.titulo = titulo;
            campo.replaceWith(link);
            link.textContent = titulo;
            if (apoio) apoio.hidden = false;
        };
        const salvar = async () => {
            const novo = campo.value.trim();
            if (!novo || novo === item.titulo) { encerrar(item.titulo); return; }
            try {
                const r = await pedir('conversas/' + item.id + '/titulo', { method: 'POST', body: JSON.stringify({ titulo: novo }) });
                encerrar(r.titulo);
                if (item.id === conversaAtual) root.querySelector('[data-titulo-atual]')?.replaceChildren(document.createTextNode(r.titulo));
            } catch (e) { encerrar(item.titulo); estado.textContent = e.message; }
        };
        campo.addEventListener('blur', salvar, { once: true });
        campo.addEventListener('keydown', (ev) => {
            if (ev.key === 'Enter') { ev.preventDefault(); campo.blur(); }
            if (ev.key === 'Escape') { ev.preventDefault(); campo.removeEventListener('blur', salvar); encerrar(item.titulo); }
        });
    }

    function grupos() {
        return Array.from(lista.querySelectorAll('[data-grupo]')).reduce((acc, n) => { acc[n.dataset.grupo] = n; return acc; }, {});
    }

    async function carregar(reiniciar = false) {
        if (carregando) return;
        carregando = true;
        if (reiniciar) { cursor = null; carregada = false; lista.replaceChildren(); }
        estado.textContent = 'Carregando…';
        try {
            const params = new URLSearchParams();
            if (termo) params.set('busca', termo);
            if (cursor) params.set('cursor', cursor);
            const r = await pedir('conversas' + (params.toString() ? '?' + params : ''));
            const abertos = grupos();
            r.itens.forEach((item) => {
                const nome = grupoDe(item.atualizada_em);
                if (!abertos[nome]) {
                    const titulo = el('p', nome, 'assistente__grupo');
                    titulo.dataset.grupo = nome;
                    lista.append(titulo);
                    abertos[nome] = titulo;
                }
                lista.append(linha(item));
            });
            cursor = r.proxima_pagina;
            carregada = !termo;
            mais.hidden = !cursor;
            estado.textContent = lista.querySelector('.assistente__item')
                ? '' : (termo ? 'Nenhuma conversa com esse nome.' : 'Suas conversas aparecem aqui depois do primeiro pedido.');
        } catch (e) {
            estado.textContent = e.message;
        } finally {
            carregando = false;
        }
    }

    function marcarAberta(id) {
        conversaAtual = id || 0;
        lista.querySelectorAll('.assistente__item').forEach((box) => {
            const sim = Number(box.dataset.id) === conversaAtual;
            box.classList.toggle('assistente__item--ativo', sim);
            const link = box.querySelector('.assistente__item-link');
            if (sim) link?.setAttribute('aria-current', 'page'); else link?.removeAttribute('aria-current');
        });
    }

    /**
     * Conversa que acabou de receber pedido vai para o TOPO, como o servidor a ordenaria (`updated_at`):
     * sai do lugar antigo (e leva o título de grupo que ficou vazio) e entra sob o grupo de hoje.
     */
    function noTopo(item) {
        if (!carregada || !item.titulo) return;
        const velho = lista.querySelector('.assistente__item[data-id="' + item.id + '"]');
        if (velho) {
            let titulo = velho.previousElementSibling;
            while (titulo && !titulo.dataset.grupo) titulo = titulo.previousElementSibling;
            velho.remove();
            const seguinte = titulo?.nextElementSibling;
            if (titulo && (!seguinte || seguinte.dataset.grupo)) titulo.remove();
        }
        const nome = grupoDe(item.atualizada_em);
        // A lista vem ordenada da mais recente: o grupo de hoje, quando existe, já é o primeiro.
        let titulo = grupos()[nome];
        if (!titulo) {
            titulo = el('p', nome, 'assistente__grupo');
            titulo.dataset.grupo = nome;
            lista.prepend(titulo);
        }
        titulo.after(linha(item));
        estado.textContent = '';
    }

    const porConversa = (ev) => {
        const d = ev.detail || {};
        const id = Number(d.id || 0);
        marcarAberta(id);
        if (id) noTopo({ id, titulo: String(d.titulo || ''), atualizada_em: d.atualizada_em || new Date().toISOString() });
    };
    root.addEventListener('assistente:conversa', porConversa);

    const abertaClass = 'assistente--gaveta-aberta';
    const aberta = () => root.classList.contains(abertaClass);

    function abrir(mostrar) {
        // Classe, não `hidden`: `[hidden]{display:none!important}` do Tailwind v4 venceria o CSS da gaveta.
        root.classList.toggle(abertaClass, mostrar);
        abrirBtn?.setAttribute('aria-expanded', mostrar ? 'true' : 'false');
        if (mostrar) {
            if (!lista.querySelector('.assistente__item')) carregar(true);
            // Foco na própria gaveta, NUNCA no campo de busca: focar o input abre o teclado do celular e
            // a pessoa cai digitando só por ter aberto a lista. Quem quer buscar toca na busca.
            gaveta.focus({ preventScroll: true });
        } else {
            abrirBtn?.focus();
        }
    }

    // Gaveta RETRATIL no desktop. No celular ela ja abre e fecha por cima do chat; no desktop era faixa
    // permanente, sem como sair dela. O estado e uma CLASSE na secao (nunca `hidden` no `aside`: o
    // preflight do Tailwind v4 marca `[hidden]{display:none!important}` e venceria o CSS da gaveta) e
    // fica no `localStorage`, porque cada navegacao do SPA repinta a tela inteira.
    const recolhidaClass = 'assistente--gaveta-recolhida';
    const chaveRecolhida = 'assistente:gaveta-recolhida';
    const recolhida = () => root.classList.contains(recolhidaClass);
    const recolherBtn = root.querySelector('[data-gaveta-recolher]');

    function recolher(sim, mover = true) {
        root.classList.toggle(recolhidaClass, sim);
        try { localStorage.setItem(chaveRecolhida, sim ? '1' : '0'); } catch (e) { /* modo privado: vale so a visita */ }
        abrirBtn?.setAttribute('aria-expanded', sim ? 'false' : 'true');
        recolherBtn?.setAttribute('aria-expanded', sim ? 'false' : 'true');
        // A lista so e buscada quando a gaveta aparece: recolhida ela nem existe na tela.
        if (!sim && !lista.querySelector('.assistente__item')) carregar(true);
        // O foco segue o controle que ficou visivel — o outro acabou de sair da tela.
        if (mover) (sim ? abrirBtn : recolherBtn)?.focus({ preventScroll: true });
    }

    try { if (localStorage.getItem(chaveRecolhida) === '1') root.classList.add(recolhidaClass); } catch (e) { /* ignora */ }
    recolherBtn?.addEventListener('click', () => recolher(true));

    function fecharMenus() {
        root.querySelectorAll('.assistente__item-menu').forEach((m) => { m.hidden = true; });
        root.querySelectorAll('.assistente__item-mais').forEach((b) => b.setAttribute('aria-expanded', 'false'));
    }
    const porEsc = (ev) => {
        if (ev.key !== 'Escape') return;
        // Esc dentro do campo de renomear é do campo (cancela a edição); fechar a gaveta junto tiraria
        // a lista da frente de quem só desistiu do nome.
        if (ev.target instanceof Element && ev.target.classList.contains('assistente__item-campo')) return;
        if (root.querySelector('.assistente__item-menu:not([hidden])')) { fecharMenus(); return; }
        if (aberta() && modal?.classList.contains('hidden') !== false) abrir(false);
    };
    // Clique fora fecha o ⋯ aberto: sem isto ele só sumia quando outro ⋯ era clicado.
    const porCliqueFora = (ev) => { if (!ev.target.closest('.assistente__item-acoes, .assistente__item-menu')) fecharMenus(); };

    const FOCAVEIS = 'a[href], button:not([disabled]), input:not([disabled]), [tabindex]:not([tabindex="-1"])';
    const focaveisDaGaveta = () => Array.from(gaveta.querySelectorAll(FOCAVEIS))
        .filter((e) => e.offsetParent !== null || e === document.activeElement);

    /**
     * Foco preso, só quando a gaveta está POR CIMA (celular). No desktop ela é uma faixa fixa ao lado do
     * conteúdo, não um diálogo: prender o Tab ali impediria de chegar à conversa pelo teclado.
     * Com o modal de excluir aberto o Tab é dele, não nosso.
     */
    const porTab = (ev) => {
        if (ev.key !== 'Tab' || !aberta() || largo.matches) return;
        if (modal && !modal.classList.contains('hidden')) return;
        const focaveis = focaveisDaGaveta();
        if (focaveis.length === 0) return;
        const primeiro = focaveis[0];
        const ultimo = focaveis[focaveis.length - 1];
        const atual = document.activeElement;
        if (!gaveta.contains(atual)) { ev.preventDefault(); (ev.shiftKey ? ultimo : primeiro).focus(); return; }
        if (ev.shiftKey && atual === primeiro) { ev.preventDefault(); ultimo.focus(); }
        else if (!ev.shiftKey && atual === ultimo) { ev.preventDefault(); primeiro.focus(); }
    };

    document.addEventListener('keydown', porEsc);
    document.addEventListener('keydown', porTab);
    document.addEventListener('click', porCliqueFora);

    // O mesmo ☰ com gestos diferentes por largura: no celular abre a gaveta por cima do chat; no desktop
    // ele so aparece com a gaveta recolhida, e o clique devolve a coluna.
    abrirBtn?.addEventListener('click', () => {
        if (largo.matches) { recolher(false); return; }
        abrir(!aberta());
    });
    root.querySelector('[data-gaveta-fechar]')?.addEventListener('click', () => abrir(false));
    // Menu lateral do app. No celular/tablet a topbar está escondida e o hambúrguer dela também, então
    // este é o único caminho até a sidebar de dentro do chat. `openSidebarDrawer` é do `layout.js`; o
    // clique no botão escondido é o fallback para a página servida antes desse deploy.
    root.querySelector('[data-abrir-menu-app]')?.addEventListener('click', () => {
        abrir(false);
        if (typeof window.openSidebarDrawer === 'function') window.openSidebarDrawer();
        else document.getElementById('sidebar-open-btn')?.click();
    });
    veu?.addEventListener('click', () => abrir(false));
    mais?.addEventListener('click', () => carregar(false));
    // "Nova conversa" da gaveta é o mesmo gesto do + da barra: quem reinicia é o assistente.js.
    root.querySelector('[data-nova]')?.addEventListener('click', () => {
        abrir(false);
        root.querySelector('[data-reiniciar]')?.click();
    });

    let debounce = null;
    busca?.addEventListener('input', () => {
        clearTimeout(debounce);
        debounce = setTimeout(() => { termo = busca.value.trim(); carregar(true); }, 250);
    });

    modal?.querySelector('[data-excluir-confirmar]')?.addEventListener('click', async () => {
        if (!alvoExcluir) return;
        const item = alvoExcluir;
        alvoExcluir = null;
        modal.classList.add('hidden');
        try {
            await pedir('conversas/' + item.id + '/arquivar', { method: 'POST' });
            lista.querySelector('[data-id="' + item.id + '"]')?.remove();
            // Arquivar a conversa aberta deixa a tela sem conversa: recarregar traz uma vazia.
            if (item.id === conversaAtual) { window.location.href = '/app/assistente'; return; }
            if (!lista.querySelector('.assistente__item')) carregar(true);
        } catch (e) {
            estado.textContent = e.message;
        }
    });

    // No desktop a gaveta é fixa e nasce visível pelo CSS, sem passar por `abrir()`: a lista tem de
    // carregar sozinha, senão a faixa aparece vazia para quem está em tela larga.
    const largo = window.matchMedia('(min-width: 1024px)');
    const porLargura = (ev) => { if (ev.matches && !recolhida() && !lista.querySelector('.assistente__item')) carregar(true); };
    if (largo.matches && !recolhida()) carregar(true);
    largo.addEventListener('change', porLargura);

    window._cleanupFunctions = window._cleanupFunctions || {};
    window._cleanupFunctions.assistenteGaveta = () => {
        clearTimeout(debounce);
        root.removeEventListener('assistente:conversa', porConversa);
        document.removeEventListener('keydown', porEsc);
        document.removeEventListener('keydown', porTab);
        document.removeEventListener('click', porCliqueFora);
        largo.removeEventListener('change', porLargura);
    };
};
if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', window.initAssistenteGaveta);
} else {
    window.initAssistenteGaveta();
}
