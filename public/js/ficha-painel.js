/* Ficha do Imóvel: a gaveta dos pedidos, em certidões e em relatórios.
 * Certidões: no computador o resumo fica ao lado da lista e a gaveta abre só o formulário; no celular a gaveta
 * mostra o resumo e, em "Solicitar", o formulário. Relatórios: a gaveta abre direto o formulário.
 * Cada passo entra no histórico do navegador: o voltar do celular desfaz um passo, o X fecha a gaveta inteira.
 * Movimento: a gaveta entra deslizando e sai mais rápido; com movimento reduzido ela só aparece e some. */
(() => {
    const painel = document.querySelector('[data-form-painel]');
    if (!painel || !painel.showModal) return;
    const links = Array.from(document.querySelectorAll('.a-docs a, [data-relatorio]'));
    const detalhe = document.querySelector('[data-doc-detalhe]');
    const corpo = painel.querySelector('[data-painel-corpo]');
    const topo = painel.querySelector('.pedido-painel__topo');
    const titulo = painel.querySelector('h2');
    const apoio = painel.querySelector('[data-painel-apoio]');
    const selo = painel.querySelector('[data-painel-selo]');
    const fechar = painel.querySelector('[data-painel-fechar]');
    const anterior = painel.querySelector('[data-painel-voltar]');
    const desktop = window.matchMedia('(min-width: 1000px)');
    const folha = window.matchMedia('(max-width: 760px)');
    const calmo = window.matchMedia('(prefers-reduced-motion: reduce)');
    const SAIDA_MS = 240; // a duração de gaveta-sai no ficha-area.css, com folga

    const caminho = link => new URL(link.href).pathname;
    // O "Nova ficha" do menu leva ao mesmo endereço de um item do catálogo, mas sem nome: o topo usa o do item.
    // Botão sem nome visível (a página da pessoa) traz o nome em data-titulo e o apoio em data-apoio.
    const temNome = item => item.dataset.titulo || item.querySelector('strong');
    const itemDe = link => temNome(link) ? link
        : links.find(item => temNome(item) && caminho(item) === caminho(link)) || link;
    const nomeDe = link => itemDe(link).dataset.titulo || itemDe(link).querySelector('strong')?.textContent.trim() || 'Novo relatório';

    // O topo: selo com o ícone do item, o nome e para que serve.
    function cabecalho(link) {
        const item = itemDe(link);
        titulo.textContent = nomeDe(item);
        apoio.textContent = item.dataset.apoio ?? ((item.querySelector('.a-doc-tile__curto') || item.querySelector('strong + span'))?.textContent.trim() || '');
        apoio.hidden = !apoio.textContent;
        // O ícone do documento (data-selo), não o primeiro que aparecer: o do prazo é um relógio.
        const icone = item.querySelector('[data-selo] .fi-icone') || item.querySelector('.fi-icone');
        selo.replaceChildren(...(icone ? [icone.cloneNode(true)] : []));
    }

    // Computador, certidões: o resumo ao lado da lista. O "Solicitar" dele abre a gaveta já no formulário.
    function selecionar(link) {
        const resumo = document.getElementById(link.dataset.resumo);
        detalhe.replaceChildren(resumo.content.cloneNode(true));
        links.forEach(item => item.removeAttribute('aria-current'));
        link.setAttribute('aria-current', 'true');
        detalhe.querySelector('[data-solicitar]').addEventListener('click', () => {
            history.pushState({ pedido: link.href, formulario: true }, '');
            sincronizar();
        });
        ligarAtalho(detalhe, outro => { selecionar(outro); focarTitulo(detalhe.querySelector('.a-doc-nome')); });
    }

    // Depois do atalho, quem usa teclado continua no documento novo, e não no começo da página.
    function focarTitulo(el, opcoes) {
        if (!el) return;
        el.tabIndex = -1;
        el.focus(opcoes);
    }

    // "Só quer ler? Matrícula": troca o resumo pelo do documento parecido, sem sair da tela.
    function ligarAtalho(raiz, ir) {
        const atalho = raiz.querySelector('[data-atalho]');
        const outro = atalho && links.find(item => item.dataset.resumo === atalho.dataset.atalho);
        if (!outro) return;
        atalho.addEventListener('click', event => {
            if (event.ctrlKey || event.metaKey || event.shiftKey || event.altKey) return;
            event.preventDefault();
            ir(outro);
        });
    }

    // Resumo dentro da gaveta (celular): o texto rola e o botão de solicitar fica preso no pé.
    function passoResumo(link) {
        const passo = document.createElement('div');
        passo.className = 'pedido-painel__passo';
        passo.append(document.getElementById(link.dataset.resumo).content.cloneNode(true));
        const botao = passo.querySelector('[data-solicitar]');
        const pe = document.createElement('div');
        pe.className = 'pedido-painel__pe';
        pe.append(botao);
        passo.append(pe);
        botao.addEventListener('click', () => {
            history.pushState({ pedido: link.href, formulario: true, resumo: true }, '');
            sincronizar();
        });
        // Na gaveta, o atalho troca o resumo no mesmo passo do histórico: o voltar continua fechando a gaveta.
        ligarAtalho(passo, outro => {
            history.replaceState({ pedido: outro.href }, '');
            sincronizar();
            focarTitulo(titulo, { preventScroll: true });
        });
        return passo;
    }

    // Formulário: a página do pedido num iframe. Enquanto ela carrega, um esqueleto ocupa o lugar dos campos.
    function passoFormulario(link) {
        const passo = document.createElement('div');
        passo.className = 'pedido-painel__passo pedido-painel__form';
        const esqueleto = document.createElement('div');
        esqueleto.className = 'pedido-painel__esqueleto';
        esqueleto.setAttribute('aria-hidden', 'true');
        for (const forma of ['titulo', 'linha', 'linha-curta', 'rotulo', 'campo', 'rotulo', 'campo', 'caixa']) {
            const s = document.createElement('span');
            s.className = 'e-' + forma;
            esqueleto.append(s);
        }
        const aviso = document.createElement('p');
        aviso.className = 'a-sr';
        aviso.setAttribute('role', 'status');
        aviso.textContent = 'Abrindo o formulário';
        // Rede lenta ou página que não abre: em vez do esqueleto para sempre, o caminho da página inteira.
        const demora = document.createElement('p');
        demora.className = 'pedido-painel__demora';
        demora.append('O formulário está demorando a abrir. ');
        const inteira = document.createElement('a');
        inteira.className = 'a-link';
        inteira.href = link.href;
        inteira.textContent = 'Abrir em página inteira';
        demora.append(inteira);
        const relogio = setTimeout(() => { if (!('pronto' in passo.dataset)) passo.dataset.demorou = ''; }, 12000);
        const frame = document.createElement('iframe');
        frame.title = nomeDe(link);
        const destino = new URL(link.href);
        destino.searchParams.set('painel', '1');
        frame.src = destino;
        frame.addEventListener('load', () => {
            clearTimeout(relogio);
            delete passo.dataset.demorou;
            passo.dataset.pronto = '';
            aviso.textContent = '';
            try {
                // Trocar de relatório pelas pílulas de dentro do formulário troca também o topo da gaveta.
                const aqui = frame.contentWindow.location.pathname;
                const par = links.find(item => temNome(item) && caminho(item) === aqui);
                if (par) { cabecalho(par); frame.title = nomeDe(par); }
                // E o esqueleto volta enquanto a página seguinte carrega.
                frame.contentWindow.addEventListener('pagehide', () => { delete passo.dataset.pronto; });
            } catch (_) { /* outra origem: segue sem sincronizar o topo */ }
        });
        passo.append(esqueleto, aviso, demora, frame);
        return passo;
    }

    let saida = 0;
    function abrir() {
        saida++; // cancela uma saída em andamento
        delete painel.dataset.saindo;
        painel.style.removeProperty('--arrasto');
        if (!painel.open) painel.showModal();
    }
    function limpar() {
        corpo.replaceChildren();
        delete painel.dataset.link;
        delete painel.dataset.passo;
        painel.style.removeProperty('--arrasto');
        links.forEach(link => link.removeAttribute('aria-expanded'));
    }
    function recolher() {
        const vez = ++saida;
        const terminar = () => {
            if (vez !== saida) return; // reaberta antes de terminar de sair
            delete painel.dataset.saindo;
            if (painel.open) painel.close();
            limpar();
        };
        if (!painel.open || calmo.matches) return terminar();
        painel.dataset.saindo = '';
        setTimeout(terminar, SAIDA_MS);
    }

    // Mostra na gaveta o que o histórico pede: nada, o resumo ou o formulário de um item.
    function sincronizar() {
        const estado = history.state;
        const link = estado?.pedido && links.find(item => item.href === estado.pedido);
        if (!link) return recolher();
        const formulario = Boolean(estado.formulario) || !link.dataset.resumo;
        // Computador, certidões: o resumo mora ao lado da lista, não na gaveta.
        if (!formulario && detalhe && desktop.matches) { recolher(); selecionar(link); return; }
        const passo = formulario ? 'formulario' : 'resumo';
        const aberta = painel.open && !('saindo' in painel.dataset);
        if (aberta && painel.dataset.link === link.href && painel.dataset.passo === passo) return;
        const mesmoItem = aberta && painel.dataset.link === link.href;
        cabecalho(link);
        const novo = formulario ? passoFormulario(link) : passoResumo(link);
        // Do resumo ao formulário a página anda para a frente; voltando, para trás.
        if (mesmoItem && !calmo.matches) novo.dataset.direcao = formulario ? 'frente' : 'tras';
        corpo.replaceChildren(novo);
        painel.dataset.link = link.href;
        painel.dataset.passo = passo;
        anterior.hidden = !(formulario && estado.resumo);
        links.forEach(item => item.removeAttribute('aria-expanded'));
        link.setAttribute('aria-expanded', 'true');
        abrir();
        if (mesmoItem) (formulario ? fechar : novo.querySelector('[data-solicitar]'))?.focus({ preventScroll: true });
    }

    function ligar(link) {
        link.addEventListener('click', event => {
            if (event.ctrlKey || event.metaKey || event.shiftKey || event.altKey) return;
            event.preventDefault();
            if (detalhe && desktop.matches) { selecionar(link); return; }
            history.pushState({ pedido: link.href }, '');
            sincronizar();
        });
    }
    links.forEach(ligar);
    // Página que troca o conteúdo sozinha (js/ficha-pessoa.js) liga os botões novos por aqui.
    window.FichaPainel = {
        ligar(raiz) {
            raiz.querySelectorAll('[data-relatorio]').forEach(link => { links.push(link); ligar(link); });
        }
    };

    // O X fecha tudo: do formulário aberto a partir do resumo, são dois passos atrás.
    const fecharTudo = () => history.go(history.state?.formulario && history.state?.resumo ? -2 : -1);
    fechar.addEventListener('click', fecharTudo);
    anterior.addEventListener('click', () => history.back());
    painel.addEventListener('cancel', event => { event.preventDefault(); fecharTudo(); });
    window.addEventListener('popstate', sincronizar);

    // Celular: arrastar o topo da folha para baixo fecha a gaveta (90 px, ou um puxão rápido);
    // arrasto curto devolve a folha ao lugar.
    let arrasto = null;
    topo.addEventListener('pointerdown', event => {
        if (!folha.matches || event.button !== 0 || event.target.closest('button')) return;
        arrasto = { y: event.clientY, dy: 0, velocidade: 0, ultimo: event.clientY, quando: event.timeStamp };
        topo.setPointerCapture(event.pointerId);
        painel.dataset.arrastando = '';
    });
    topo.addEventListener('pointermove', event => {
        if (!arrasto) return;
        arrasto.dy = Math.max(0, event.clientY - arrasto.y);
        arrasto.velocidade = (event.clientY - arrasto.ultimo) / Math.max(1, event.timeStamp - arrasto.quando);
        arrasto.ultimo = event.clientY;
        arrasto.quando = event.timeStamp;
        painel.style.setProperty('--arrasto', arrasto.dy + 'px');
    });
    const soltar = () => {
        if (!arrasto) return;
        const longe = arrasto.dy > 90 || (arrasto.dy > 30 && arrasto.velocidade > 0.5);
        arrasto = null;
        delete painel.dataset.arrastando;
        if (longe) fecharTudo(); else painel.style.removeProperty('--arrasto');
    };
    topo.addEventListener('pointerup', soltar);
    topo.addEventListener('pointercancel', soltar);

    // Aberta noutra aba (?aba=), o resumo começa no primeiro item dela; na do imóvel, no inteiro teor.
    const abaAberta = document.querySelector('input[name="a-docs-grupo"]:checked');
    const daAba = abaAberta && abaAberta.value !== 'imovel' ? document.querySelector('[data-docs-grupo="' + abaAberta.value + '"] .a-docs a') : null;
    if (detalhe && links.length) selecionar(daAba || links.find(link => link.dataset.resumo === 'resumo-inteiro-teor') || links[0]);
    // Troca de aba (computador): o resumo ao lado passa ao primeiro item da aba escolhida.
    document.querySelectorAll('input[name="a-docs-grupo"]').forEach(aba => aba.addEventListener('change', () => {
        const primeiro = document.querySelector('[data-docs-grupo="' + aba.value + '"] .a-docs a');
        if (detalhe && desktop.matches && primeiro) selecionar(primeiro);
    }));
    sincronizar();
})();
