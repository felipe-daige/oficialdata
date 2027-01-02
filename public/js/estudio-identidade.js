"use strict";

// Uma única representação de PF/PJ nas fichas, miniaturas e nos painéis do Estúdio.
globalThis.identidadeEstudio = (() => {
    const desenhos = {
        PF: "M16 7a4 4 0 1 1-8 0 4 4 0 1 1 8 0M4 21a8 7 0 0 1 16 0",
        PJ: "M3 21h18M5 21V3h10v18m0-12h4v12M8 7h1m2 0h1M8 11h1m2 0h1M8 15h1m2 0h1",
    };
    // Apenas apresentação. Um documento completo prevalece sobre o tipo de um nó
    // provisório. Nunca deduzir pelo nome, por um sufixo ou por um número de processo.
    function tipo(indicacao, documento) {
        const doc = String(documento ?? "").trim();
        if (/^\d{3}\.?\d{3}\.?\d{3}-?\d{2}$/.test(doc)) return "PF";
        if (/^[A-Z0-9]{2}\.?[A-Z0-9]{3}\.?[A-Z0-9]{3}\/?[A-Z0-9]{4}-?\d{2}$/i.test(doc)) return "PJ";
        const chave = String(indicacao ?? "").trim().toUpperCase();
        if (["PF", "CPF", "PESSOA", "OAB"].includes(chave)) return "PF";
        if (["PJ", "CNPJ", "EMPRESA"].includes(chave)) return "PJ";
        return "";
    }

    function icone(indicacao) {
        const id = tipo(indicacao);
        return id ? `<svg data-icone-ficha="${id}" viewBox="0 0 24 24" aria-hidden="true"><path d="${desenhos[id]}"/></svg>` : "";
    }

    function avatar(indicacao, classe = "avatar") {
        const id = tipo(indicacao);
        if (!id) return "";
        // A classe da tela controla somente a posição.
        const layout = /^[a-z][\w-]*$/i.test(classe) ? classe : "avatar";
        return `<span class="${layout} odAvatar" data-avatar="${id}" aria-hidden="true">${icone(id)}</span>`;
    }

    // Pessoa: primeiro e último nome. Empresa: as duas primeiras palavras, porque a última costuma ser LTDA.
    function iniciais(nome, indicacao = "PF") {
        const palavras = (String(nome ?? "").match(/\p{L}+/gu) || []).filter((p, i) => !i || !/^(da|das|de|do|dos|e)$/i.test(p));
        const duas = tipo(indicacao) === "PJ" ? palavras.slice(0, 2) : [palavras[0], ...palavras.slice(1).slice(-1)];
        return duas.map(p => p?.[0] ?? "").join("").toUpperCase();
    }

    // O avatar com as iniciais. Sem nome, fica o ícone do tipo.
    function letras(nome, indicacao = "PF", classe = "") {
        const id = tipo(indicacao) || "PF";
        const texto = iniciais(nome, id);
        return `<span class="odAvatar${classe && " " + classe}" data-avatar="${id}" aria-hidden="true">${texto || icone(id)}</span>`;
    }

    // O traço solto, para desenhos que montam o próprio <svg> (a arte do Início).
    const desenho = (indicacao) => desenhos[tipo(indicacao)] || "";

    return { tipo, icone, avatar, iniciais, letras, desenho };
})();

// Os movimentos do Estúdio, um de cada, iguais em toda tela. Mostram o que acabou de acontecer e nunca
// seguram o estado: a escolha, o preço e o texto já mudaram quando o desenho começa. Com menos movimento
// pedido no aparelho, nenhum deles roda.
globalThis.movimentoEstudio = (() => {
    const calmo = () => matchMedia("(prefers-reduced-motion: reduce)").matches;
    const visivel = el => el?.isConnected && el.getClientRects().length > 0;
    const PECAS = ".odLogo, .marcaFonte, .mark, .institution, .odAvatar, .odCategoria";

    // O popover põe a peça por cima da gaveta, que é um dialog.
    function soltar(peca, { x, y, width, height }) {
        Object.assign(peca.style, { left: x + "px", top: y + "px", width: width + "px", height: height + "px" });
        peca.classList.add("odSolta");
        peca.setAttribute("aria-hidden", "true");
        peca.popover = "manual";
        document.body.append(peca);
        peca.showPopover();
        return peca;
    }
    // A cópia leva o estilo pronto, porque sai da folha da tela e até do shadow onde nasceu.
    function copiar(el) {
        const copia = el.cloneNode(true), pares = [[el, copia]];
        el.querySelectorAll("*").forEach((no, i) => pares.push([no, copia.querySelectorAll("*")[i]]));
        for (const [de, para] of pares) {
            const estilo = getComputedStyle(de);
            for (const nome of estilo) para.style.setProperty(nome, estilo.getPropertyValue(nome));
            para.removeAttribute("id");
        }
        return copia;
    }
    // Tira a foto antes de a lista se redesenhar; a peça só aparece quando voa.
    const fotografar = el => visivel(el) && !calmo() ? { lugar: el.getBoundingClientRect(), copia: copiar(el) } : null;
    const daLinha = origem => {
        const linha = origem.closest("label, .op, .service, .person, .fqLinha") || origem.parentElement;
        return [...linha?.querySelectorAll(PECAS) ?? []].find(visivel);
    };
    const pulsar = el => el.animate([{ scale: 1 }, { scale: 1.05 }, { scale: 1 }], { duration: 260 });

    function voarPeca(peca, lugar, destino, { atraso = 0, final = .3, pouso = pulsar } = {}) {
        setTimeout(() => {
            const alvo = typeof destino === "function" ? destino() : destino;
            if (!visivel(alvo)) return;
            const para = alvo.getBoundingClientRect();
            const dx = para.x + para.width / 2 - lugar.x - lugar.width / 2, dy = para.y + para.height / 2 - lugar.y - lugar.height / 2;
            soltar(peca, lugar).animate([
                { transform: "none" },
                { transform: `translate(${dx * .35}px, ${dy * .35 - 60}px) scale(1.15)`, offset: .4 },
                { transform: `translate(${dx}px, ${dy}px) scale(${final})`, opacity: .6 },
            ], { duration: 520, easing: "cubic-bezier(.45, .05, .55, .95)" }).onfinish = () => {
                peca.remove();
                if (alvo.isConnected) pouso(alvo);
            };
        }, atraso);
    }

    /**
     * O que foi marcado voa para onde a escolha é somada. Uma só leva a logo ou o avatar da linha;
     * um grupo solta até seis pingos da marca, em sequência.
     */
    function voar(origem, destino, quantos = 1) {
        if (!visivel(origem) || !destino || quantos < 1 || calmo()) return;
        const foto = quantos === 1 && fotografar(daLinha(origem));
        if (foto) return voarPeca(foto.copia, foto.lugar, destino);
        const de = origem.getBoundingClientRect();
        for (let n = 0; n < Math.min(quantos, 6); n++) {
            const pingo = document.createElement("i");
            pingo.className = "odPingo";
            const x = de.x + de.width / 2 - 8 + (n && (n % 2 ? 5 : -5));
            voarPeca(pingo, { x, y: de.y + de.height / 2 - 8, width: 16, height: 16 }, destino, { atraso: n * 75, final: .7 });
        }
    }

    // A lista que se redesenha ao marcar perde a transição do círculo; aqui ele gira no elemento novo.
    function girar(marca, atraso = 0) {
        if (!visivel(marca) || calmo()) return;
        const ligada = marca.matches(':checked, [aria-pressed="true"] > *');
        marca.animate(ligada ? [{ transform: "none", backgroundColor: "transparent", backgroundImage: "none" }, {}]
            : [{ transform: "rotate(360deg)", backgroundColor: "var(--acao)" }, { transform: "none" }],
        { duration: 300, delay: atraso, fill: "backwards", easing: "cubic-bezier(.2, 1.7, .4, 1)" });
    }
    // Marcar várias de uma vez: uma bola depois da outra, sem passar de meio segundo no total.
    const onda = marcas => {
        const lista = [...marcas].filter(visivel);
        lista.forEach((marca, n) => girar(marca, n * Math.min(45, 500 / lista.length)));
    };

    // O preço corre do valor anterior ao novo. O texto de verdade já é o final: o que corre é um desenho por cima.
    const REAIS = /R\$\s?[\d.]+(?:,\d{2})?/;
    const numero = texto => Number(texto.replace(/[^\d,]/g, "").replace(",", "."));
    const anteriores = new WeakMap();
    function correr(caixa, chave = caixa) {
        const nos = document.createTreeWalker(caixa, NodeFilter.SHOW_TEXT);
        let no;
        while ((no = nos.nextNode()) && !(REAIS.test(no.data) && visivel(no.parentElement)));
        const valor = no ? numero(no.data.match(REAIS)[0]) : 0, antes = anteriores.get(chave);
        if (no || antes === undefined) anteriores.set(chave, valor);
        if (!no || antes === undefined || antes === valor || calmo()) return;
        const texto = document.createElement("span"), inicio = performance.now();
        const partes = no.data, centavos = /,\d{2}/.test(partes.match(REAIS)[0]) ? 2 : 0;
        texto.className = "odCorrendo";
        // Mudou de novo no meio da corrida: o desenho anterior sai antes.
        if (no.parentElement.matches(".odCorrendo")) no.parentElement.replaceWith(no);
        texto.style.setProperty("--cor", getComputedStyle(no.parentElement).color);
        no.replaceWith(texto);
        texto.append(no);
        (function passo(agora) {
            const t = Math.min(1, Math.max(0, (agora - inicio) / 380));
            if (t === 1 || !texto.isConnected) return texto.replaceWith(no);
            const atual = antes + (valor - antes) * (1 - (1 - t) ** 3);
            texto.dataset.valor = partes.replace(REAIS, () => "R$\u00a0" + atual.toLocaleString("pt-BR", { minimumFractionDigits: centavos, maximumFractionDigits: centavos }));
            requestAnimationFrame(passo);
        })(inicio);
    }

    // O motivo bate no pedido como um carimbo, e a folha sente a batida. O lugar dele já está reservado.
    function carimbar(carimbo, motivo) {
        if (!carimbo) return;
        if (motivo !== undefined) {
            const texto = motivo || "Falta o Motivo", igual = carimbo.textContent === texto;
            carimbo.textContent = texto;
            carimbo.classList.toggle("vazio", !motivo);
            if (igual || !motivo) return;
        }
        if (!visivel(carimbo)) return;
        // No celular o rodapé cobre o fim da lista: o motivo batido sempre fica à vista.
        // O rodapé cresce quando o valor chega, então a tela acompanha por alguns segundos.
        const lugar = carimbo.parentElement, corpo = lugar.closest(".corpo");
        const mostrar = () => lugar.scrollIntoView({ block: "nearest", behavior: calmo() ? "auto" : "smooth" });
        if (corpo) {
            const medida = new ResizeObserver(mostrar);
            medida.observe(corpo);
            setTimeout(() => medida.disconnect(), 3000);
        } else mostrar();
        if (calmo()) return;
        carimbo.animate([{ scale: 2.4, opacity: 0 }, { scale: .94, opacity: 1, offset: .7 }, { scale: 1 }],
            { duration: 340, delay: 120, fill: "backwards", easing: "cubic-bezier(.5, 0, .8, .4)" });
        carimbo.parentElement.animate([{ translate: "0" }, { translate: "0 3px" }, { translate: "0" }], { duration: 160, delay: 360 });
    }

    /**
     * As fotos entram na pasta: ela abre a tampa, recebe uma por uma e fecha. `destino` é buscado na hora,
     * porque a tela pode ter se redesenhado.
     */
    function guardar(fotos, destino) {
        const lista = fotos.filter(Boolean).slice(0, 6), pasta = destino();
        if (!lista.length || !visivel(pasta) || calmo()) return;
        const duracao = 520 + lista.length * 90;
        pasta.animate([{ transform: "none" }, { transform: "perspective(160px) rotateX(-42deg)", offset: .25 },
            { transform: "perspective(160px) rotateX(-42deg)", offset: .8 }, { transform: "none" }], { duration: duracao + 160 });
        lista.forEach(({ copia, lugar }, n) => voarPeca(copia, lugar, destino, {
            atraso: n * 90, final: .2, pouso: alvo => alvo.animate([{ scale: 1 }, { scale: 1.14 }, { scale: 1 }], { duration: 220 }),
        }));
    }
    // Quem ficou sobe para o lugar novo em vez de pular. `medir` dá [chave, elemento] antes e depois.
    function reacomodar(medir) {
        const antes = new Map(calmo() ? [] : [...medir()].map(([chave, el]) => [chave, el.getBoundingClientRect().top]));
        return () => {
            for (const [chave, el] of medir()) {
                const y = antes.get(chave) - el.getBoundingClientRect().top;
                if (y) el.animate([{ transform: `translateY(${y}px)` }, { transform: "none" }], { duration: 280, easing: "cubic-bezier(.2, .8, .2, 1)" });
            }
        };
    }

    // O radar acende uma vez quando algo passa a ser acompanhado.
    function acender(el) {
        if (!visivel(el) || calmo()) return;
        const lugar = el.getBoundingClientRect(), { borderRadius } = getComputedStyle(el);
        for (const atraso of [0, 260]) {
            const anel = soltar(Object.assign(document.createElement("i"), { className: "odRadar" }), lugar);
            anel.style.borderRadius = borderRadius;
            anel.animate([{ transform: "none", opacity: .9 }, { transform: "scale(2.3)", opacity: 0 }],
                { duration: 900, delay: atraso, fill: "backwards", easing: "ease-out" }).onfinish = () => anel.remove();
        }
    }

    // Quem chega voando só aparece no grupo quando pousa.
    const nascer = el => visivel(el) && !calmo() &&
        el.animate([{ scale: 0 }, { scale: 1.15, offset: .7 }, { scale: 1 }], { duration: 240, delay: 480, fill: "backwards" });

    return { visivel, nascer, voar, girar, onda, correr, carimbar, fotografar, guardar, reacomodar, acender };
})();

// Data de documento e prova é inteira (26/12/2026). Lista usa Hoje, Ontem ou dia e mês com a hora.
globalThis.dataEstudio = (() => {
    const zona = { timeZone: "America/Sao_Paulo" };
    const soDia = valor => /^\d{4}-\d{2}-\d{2}$/.test(valor);
    // Um dia sem hora não pode voltar para a véspera por causa do fuso.
    const ler = valor => new Date(soDia(valor) ? valor + "T12:00:00-03:00" : valor);
    const dia = valor => valor ? ler(valor).toLocaleDateString("pt-BR", zona) : "";
    const hora = valor => ler(valor).toLocaleTimeString("pt-BR", { ...zona, hour: "2-digit", minute: "2-digit" });

    // A forma curta perde a hora e, em outro ano, o dia.
    function quando(valor, curta = false) {
        if (!valor || Number.isNaN(ler(valor).getTime())) return "";
        const data = dia(valor), agora = Date.now();
        const fim = curta || soDia(valor) ? "" : " às " + hora(valor);
        if (data === dia(agora)) return "Hoje" + fim;
        if (data === dia(agora - 864e5)) return "Ontem" + fim;
        const [d, m, a] = data.split("/");
        if (a === dia(agora).slice(-4)) return `${d}/${m}${fim}`;
        return curta ? `${m}/${a}` : data;
    }
    return { dia, quando };
})();

// As nove categorias, na ordem em que aparecem em todo o Estúdio, com o único desenho de cada uma.
// O bloco e o relevo são de .odCategoria (estudio-base.css). A regra chave → categoria é do servidor.
globalThis.categoriasEstudio = (() => {
  const LISTA = {
    identidade: ["Identidade", '<rect x="3" y="5" width="18" height="14" rx="2.5"/><path d="M5.8 16c.6-2.4 4.8-2.4 5.4 0M14.5 10.5H18M14.5 14H18"/><circle class="pingo" cx="8.5" cy="10.2" r="2"/>'],
    localizar: ["Contatos", '<path d="M12 21c-4.7-4.6-7-7.7-7-11a7 7 0 0 1 14 0c0 3.3-2.3 6.4-7 11Z"/><circle class="pingo" cx="12" cy="10" r="2.4"/>'],
    vinculos: ["Vínculos", '<path d="M12 8.5v3.700M6.500 15v-1.300a1.500 1.500 0 0 1 1.500-1.500h8a1.500 1.500 0 0 1 1.500 1.500V15"/><rect x="3.500" y="15" width="6" height="6" rx="1.600"/><rect x="14.500" y="15" width="6" height="6" rx="1.600"/><circle class="pingo" cx="12" cy="5.6" r="3"/>'],
    bens: ["Bens", '<path d="m3.5 11.5 8.5-7.5 8.5 7.5M5.5 10v10h13V10"/><path class="pingo" d="M9.7 20v-4.2a2.3 2.3 0 0 1 4.6 0V20Z"/>'],
    dividas: ["Dívidas e Protestos", '<rect x="3" y="6" width="18" height="12" rx="2.5"/><path d="M6.5 12h.01M17.5 12h.01"/><circle class="pingo" cx="12" cy="12" r="2.5"/>'],
    credito: ["Crédito e Renda", '<path d="M4 17.5a8.5 8.5 0 1 1 16 0M13.3 14.3 16 10.5"/><circle class="pingo" cx="12" cy="16.2" r="2.4"/>'],
    processos: ["Processos", '<path d="M12 7.5V20M8 20h8M5 9.5h14M5 9.5 2.5 15h5ZM19 9.5 16.5 15h5Z"/><circle class="pingo" cx="12" cy="5" r="2.3"/>'],
    certidoes: ["Certidões", '<path d="M11 21H7a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h7l5 5v3M14 3v5h5M8.5 12h4M8.5 16h2"/><circle class="pingo" cx="16.8" cy="17" r="3"/>'],
    integridade: ["Integridade", '<path d="m12 3 8 3v6c0 4.8-3.3 7.5-8 9-4.7-1.5-8-4.2-8-9V6ZM12 11.6v4.6"/><circle class="pingo" cx="12" cy="8.5" r="1.35"/>'],
  };
  const ordem = Object.keys(LISTA);
  Object.assign(LISTA, {
    matricula: ["Matrícula", '<path d="M4.500 18.700V5A2.500 2.500 0 0 1 7 2.500h12.500v19H7a2.700 2.700 0 0 1 0-5.500h12.500"/><path class="pingo" d="M12.200 5 7.900 8.900h1.300V13h6V8.900h1.300Z"/>'],
    iptu: ["IPTU", '<path d="m2.500 11 8-7 8 7M4.500 9.500V20H11"/><circle class="pingo" cx="17" cy="17" r="4"/>'],
    cib: ["Cadastro na Receita", '<path d="M3 9.500 12 4l9 5.500ZM5.500 12.500v5M10 12.500v5M14 12.500v5M18.500 12.500v5M3 20.500h18"/><circle class="pingo" cx="12" cy="7.5" r="1.5"/>'],
    mapa: ["Mapa da Propriedade", '<path d="M20.500 15v3.500L15 21l-6-2.500L3 21V7l6-2.500 1.500.6M9 4.500v14M15 14.500V21"/><path d="M17 12.500c-2.400-2.300-3.500-3.900-3.500-5.500a3.500 3.500 0 0 1 7 0c0 1.600-1.100 3.200-3.500 5.500Z"/><circle class="pingo" cx="17" cy="7" r="1.5"/>'],
    car: ["Cadastro Ambiental", '<path d="M5 19c-3-9 3-15 15-15 .5 11-5 17.500-13 14.500M4 21.500c1.500-5 4.500-8.500 9-10.500"/><circle class="pingo" cx="18.5" cy="19" r="2.5"/>'],
    ccir: ["CCIR", '<path d="M11.500 17H5a2 2 0 0 1-2-2V6a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2v4M7 8.500h9M7 12.500h4M14.800 17.500V22l2.200-1.300 2.200 1.300v-4.500"/><circle class="pingo" cx="17" cy="15" r="3"/>'],
    sigef: ["Sigef", '<path d="M6.300 7 15.700 4.800M18.300 6.800l1.200 6.900M17.600 17.200 13 19.500M9.300 18.700 5.300 9.500"/><circle cx="4.500" cy="7.500" r="2"/><circle cx="18" cy="4.700" r="2"/><circle cx="19.800" cy="15.800" r="2"/><circle class="pingo" cx="11" cy="20" r="2.6"/>'],
    predio: ["Apartamento", '<path d="M5.500 21V5a2 2 0 0 1 2-2h9a2 2 0 0 1 2 2v16M3 21h18M9.500 7.500h.01M14.500 7.500h.01M9.500 11.500h.01M14.500 11.500h.01"/><path class="pingo" d="M10 21v-3.500a2 2 0 0 1 4 0V21Z"/>'],
    sitio: ["Rural", '<path d="M4 20.500V11l2-4.500L12 3.500l6 3L20 11v9.500ZM8 20.500V14h8v6.500M8 14l8 6.500M16 14l-8 6.500"/><circle class="pingo" cx="12" cy="9.2" r="1.9"/>'],
    cadeado: ["Cadeado", '<rect x="4.5" y="10.5" width="15" height="10.5" rx="2.5"/><path d="M8 10.5V7a4 4 0 0 1 8 0v3.5"/><circle class="pingo" cx="12" cy="15.8" r="2.2"/>'],
    chave: ["Chave", '<path d="m11 13 8.500-8.500M16 8l3 3"/><circle cx="8" cy="16" r="4.500"/><circle class="pingo" cx="8" cy="16" r="1.8"/>'],
    valor: ["Valor", '<path d="M4 4v14.5a1.5 1.5 0 0 0 1.5 1.5H20M8 15.5l3.5-4 3 2.5 3-5"/><circle class="pingo" cx="18" cy="6.5" r="2.4"/>'],
    agenda: ["Agenda", '<rect x="3.500" y="5" width="17" height="15.500" rx="2.500"/><path d="M3.500 10h17M8 3v4M16 3v4"/><circle class="pingo" cx="15.5" cy="15.2" r="2.4"/>'],
    busca: ["Busca", '<circle cx="10.5" cy="10.5" r="6.8"/><path d="m15.6 15.6 5 5"/><circle class="pingo" cx="10.5" cy="10.5" r="2.4"/>'],
    falha: ["Falha", '<path d="M12 4 2.8 19.5h18.4Z"/><path d="M12 10v4.2"/><circle class="pingo" cx="12" cy="16.9" r="1.3"/>'],
    tarefa: ["Tarefa", '<rect x="4" y="4" width="16" height="16" rx="3"/><path d="m8 12.3 2.8 2.7L16 9.5"/><circle class="pingo" cx="19" cy="5" r="2.6"/>'],
  });
  Object.assign(LISTA, {
    caso: ["Caso", '<path d="M3 18V6.5A1.5 1.5 0 0 1 4.500 5H9l2.500 3h8A1.500 1.500 0 0 1 21 9.500V18a1.500 1.500 0 0 1-1.500 1.500h-15A1.500 1.500 0 0 1 3 18Z"/><circle class="pingo" cx="12" cy="13.6" r="2.3"/>'],
    papel: ["Papel", '<path d="M4 20l1.200-4.800L15.500 5l3.600 3.600L8.800 18.800Z"/><circle class="pingo" cx="17.800" cy="6.200" r="2.500"/>'],
    leitura: ["Leitura", '<path d="M2.500 12S6 5.500 12 5.500 21.500 12 21.500 12 18 18.500 12 18.500 2.500 12 2.500 12Z"/><circle class="pingo" cx="12" cy="12" r="2.800"/>'],
    convite: ["Convite", '<rect x="3" y="5.500" width="18" height="13" rx="2.500"/><path d="m4 7.500 8 6 8-6"/><circle class="pingo" cx="19.500" cy="6" r="2.500"/>'],
    baixar: ["Baixar", '<path d="M12 9v7m-3.500-3.500L12 16l3.500-3.500M5 20h14"/><circle class="pingo" cx="12" cy="5" r="2"/>'],
    dados: ["Seus Dados", '<path d="m12 3 8 3v6c0 4.800-3.300 7.500-8 9-4.700-1.500-8-4.200-8-9V6Z"/><circle class="pingo" cx="12" cy="11.500" r="2.500"/>'],
  });
  Object.assign(LISTA, {
    aviso: ["Aviso", '<path d="M18 10.500a6 6 0 0 0-12 0c0 5-2.500 6-2.500 6h17s-2.500-1-2.500-6M10 20q2 1.500 4 0"/><circle class="pingo" cx="17.5" cy="5.5" r="2.6"/>'],
    equipe: ["Equipe", '<circle cx="8.500" cy="9" r="3.500"/><path d="M2.500 19.500c.8-5.200 11.200-5.200 12 0M17 13.500c2.500.3 4 1.900 4.500 4.500"/><circle class="pingo" cx="17" cy="8" r="2.6"/>'],
    empresa: ["Empresa", '<path d="M4 21V5.500A1.500 1.500 0 0 1 5.500 4h8A1.500 1.500 0 0 1 15 5.500V21M15 10h3.500a1.500 1.500 0 0 1 1.500 1.500V21M2.500 21h19M8 8.500h3M8 12.500h3"/><path class="pingo" d="M7.700 21v-3a1.800 1.800 0 0 1 3.600 0v3Z"/>'],
    carro: ["Veículo", '<path d="M3.500 17v-5L6 6.500h12l2.500 5.500v5ZM3.500 12h17M6.500 17v2.500M17.500 17v2.500M7 14.500h.01"/><circle class="pingo" cx="16.8" cy="14.5" r="1.6"/>'],
    telefone: ["Telefone", '<path d="M4.500 4H8l2 5-2.500 1.700q1.800 4 5.800 5.800L15 14l5 2v3q-.8 2-4.500 1.500Q5 18.500 3.300 8 3 4.800 4.500 4Z"/><circle class="pingo" cx="17" cy="7" r="2.8"/>'],
    relogio: ["Prazo", '<circle cx="12" cy="12" r="8.500"/><path d="M12 7v5l3.500 2.200"/><circle class="pingo" cx="12" cy="12" r="2"/>'],
    plano: ["Plano", '<path d="m12 3.500 2.600 5.300 5.900.900-4.300 4.100 1 5.900-5.200-2.800-5.200 2.800 1-5.900-4.300-4.100 5.900-.900Z"/><circle class="pingo" cx="18.8" cy="5" r="2.5"/>'],
    lista: ["Lista", '<path d="M10 6.500h10M10 12h10M10 17.500h10M4.800 12h.01M4.800 17.500h.01"/><circle class="pingo" cx="4.8" cy="6.5" r="2.3"/>'],
    adicionar: ["Adicionar", '<rect x="4" y="4" width="16" height="16" rx="4"/><path d="M12 8.500v7M8.500 12h7"/><circle class="pingo" cx="19" cy="5" r="2.6"/>'],
    saldo: ["Saldo", '<path d="M17 8V5H6.500a2.500 2.500 0 0 0 0 5M4 7.500V17a2.500 2.500 0 0 0 2.500 2.500H20V8H6.500"/><circle class="pingo" cx="16" cy="13.8" r="2.2"/>'],
    calculo: ["Cálculo", '<rect x="5" y="3" width="14" height="18" rx="2.500"/><path d="M8.500 7.500h7M8.700 12h.01M12 12h.01M8.700 16.500h.01M12 16.500h.01"/><circle class="pingo" cx="15.5" cy="14.5" r="2"/>'],
    enviar: ["Enviar", '<path d="M12 16.500V9m-3.500 3.500L12 9l3.500 3.500M5 20h14"/><circle class="pingo" cx="12" cy="5" r="2"/>'],
    aparelho: ["Aparelho", '<rect x="3" y="4.500" width="18" height="12" rx="2.500"/><path d="M12 16.500V20M8 20.500h8"/><circle class="pingo" cx="12" cy="10.5" r="2.2"/>'],
    nome: ["Nome", '<path d="M4 20.500c0-4.200 3.200-6.500 8-6.500s8 2.300 8 6.500Z"/><circle class="pingo" cx="12" cy="7.200" r="3.800"/>'],
    alvo: ["Alvo", '<circle cx="12" cy="12" r="8.500"/><circle cx="12" cy="12" r="4.800"/><circle class="pingo" cx="12" cy="12" r="2"/>'],
  });
  // Nomes que as telas e o servidor já usam para o mesmo assunto.
  const apelidos = {
    bell: "aviso", mudou: "aviso", users: "equipe", pessoas: "equipe", pessoa: "identidade", user: "identidade", cpf: "identidade",
    cnpj: "empresa", building: "empresa", cadastro: "empresa", placa: "carro", phone: "telefone", email: "convite", inbox: "convite", mailOpen: "convite",
    imovel: "bens", home: "bens", casa: "bens", pin: "localizar", alfinete: "localizar", rural: "sitio", mapaRural: "mapa", map: "mapa", folha: "car",
    processo: "processos", balanca: "processos", scales: "processos", court: "processos", trabalhista: "processos", maleta: "processos",
    rede: "vinculos", tree: "vinculos", link: "vinculos", layers: "lista", camadas: "lista", list: "lista", rows: "lista", filter: "lista", organizar: "lista",
    dinheiro: "dividas", cobrancas: "dividas", recibo: "saldo", ticket: "saldo", wallet: "saldo", carteira: "saldo", cartao: "saldo", moeda: "saldo", score: "credito",
    escudo: "integridade", shield: "integridade", checagem: "integridade", livro: "matricula", book: "matricula", banco: "cib", cartorio: "matricula",
    doc: "certidoes", documento: "certidoes", file: "certidoes", ficha: "certidoes", report: "certidoes", certificate: "certidoes", certificado: "certidoes",
    clip: "certidoes", comprovante: "certidoes", planilha: "certidoes", folder: "caso", pasta: "caso", arquivo: "caso", note: "papel", lapis: "papel", registro: "papel",
    clock: "relogio", ampulheta: "relogio", calendar: "agenda", calendario: "agenda", calendarPlus: "agenda", lens: "busca", previa: "busca", brilho: "busca",
    flag: "tarefa", bandeira: "tarefa", check: "tarefa", done: "tarefa", feito: "tarefa", certo: "tarefa", plus: "adicionar", mais: "adicionar",
    calc: "calculo", upload: "enviar", download: "baixar", eye: "leitura", olho: "leitura", lock: "cadeado", alerta: "falha", alert: "falha", atencao: "falha",
    suporte: "convite", help: "convite", lampada: "alvo", pulso: "valor", timeline: "agenda",
  };
  let mapa;
  function daFonte(chave, semRegra = "certidoes") {
    try { mapa ||= JSON.parse(document.getElementById("consultasAssets").dataset.categorias); } catch { mapa = {}; }
    if (Object.hasOwn(mapa, chave)) return mapa[chave];
    const familia = globalThis.familiasEstudio.daFonte(chave);
    return Object.hasOwn(LISTA, familia) ? familia : semRegra;
  }
  const icone = chave => `<span class="odCategoria" aria-hidden="true"><svg class="odCategoriaTraco" viewBox="0 0 24 24">${(LISTA[Object.hasOwn(LISTA, chave) ? chave : apelidos[chave]] || LISTA.identidade)[1]}</svg></span>`;
  // A linha que abre no lugar, com o estilo de .odCat (estudio-base.css). Ao lado do nome vai o resumo,
  // em texto ou selo. A ação fica fora do botão que abre: um botão não pode conter outro.
  // Nome e ícone podem vir prontos, para quem usa a linha como molde.
  const linha = ({ chave, classe = "", nome = LISTA[chave]?.[0], desenho = LISTA[chave] && icone(chave), resumo = "", acao = "", corpo = "",
    aberta = false, atributos = "" }) =>
    `<section class="odCat ${classe}" data-categoria="${chave}" ${atributos || (aberta ? "data-aberta" : "")}>
      <h2 class="odCatCab"><button type="button" class="odCatAbre" aria-expanded="${aberta}" aria-controls="odCat-${chave}">
        ${desenho}<span class="odCatNome">${nome}</span>${resumo}${globalThis.iconeEstudio("arrow")}</button>${acao}</h2>
      <div class="odCatCorpo" id="odCat-${chave}"><div>${corpo}</div></div></section>`;
  function abrir(secao, aberta) {
    secao.toggleAttribute("data-aberta", aberta);
    secao.querySelector(".odCatAbre").setAttribute("aria-expanded", String(aberta));
  }
  return { ordem, titulo: chave => LISTA[chave][0], icone, daFonte, linha, abrir };
})();

// As telas Blade e as listas desenhadas no navegador usam o mesmo conteúdo.
globalThis.vazioEstudio = (() => {
    const esc = valor => String(valor ?? "").replace(/[&<>"]/g, c => ({
        "&": "&amp;", "<": "&lt;", ">": "&gt;", '"': "&quot;",
    })[c]);

    function conteudo(icone, titulo, frase, botao) {
        return categoriasEstudio.icone(icone) + `<b>${esc(titulo)}</b>` + (frase ? `<p>${esc(frase)}</p>` : "") + botao;
    }

    // Sem frase, a tela vazia fica curta e cabe dentro de um cartão ou de uma escolha.
    function montar({ icone, titulo, frase = "", botao = "", cartao = false, id = "", oculto = false }) {
        return `<div class="odVazio${cartao ? " cartao" : ""}${frase ? "" : " curta"}"${id ? ` id="${esc(id)}"` : ""}${oculto ? " hidden" : ""}
            ${icone === "falha" ? 'role="alert"' : ""}>${conteudo(icone, titulo, frase, botao)}</div>`;
    }

    montar.espera = (comBotao = true, cartao = false, curta = false) => {
        const { barra, caixa } = esqueletoEstudio;
        return `<div class="odVazio${cartao ? " cartao" : ""}${curta ? " curta" : ""}" aria-hidden="true">${caixa(40, 38, 11)}
            <b>${barra(172, 16)}</b>${curta ? "" : `<p>${barra(220, 14)}</p>`}${comBotao ? `<span class="odVazioAcao">${caixa(132, 44, 12)}</span>` : ""}</div>`;
    };

    if (globalThis.customElements) customElements.define("od-vazio", class extends HTMLElement {
        connectedCallback() {
            const botao = [...this.children].map(el => el.outerHTML).join("");
            if (this.querySelector(".odCategoria")) return;
            const { icone, titulo, frase } = this.dataset;
            if (icone === "falha") this.setAttribute("role", "alert");
            this.innerHTML = conteudo(icone, titulo, frase, botao);
        }
    });

    return montar;
})();

// Preços e saldos partilham a apresentação. A unidade faz parte do nome de entrada.
globalThis.moedaEstudio = (() => {
    const brl = new Intl.NumberFormat("pt-BR", { style: "currency", currency: "BRL" });
    const semQuebra = texto => String(texto).replace(/R\$[ \u00a0\u202f]+(?=\d)/g, "R$\u00a0");
    const formatarReais = reais => semQuebra(brl.format(Number(reais)));
    const formatarCentavos = centavos => formatarReais(centavos / 100);
    return { formatarReais, formatarCentavos, semQuebra };
})();

// O selo único de resultado. O servidor decide estado, número e palavra (SeloResultado.php).
globalThis.seloResultado = (() => {
    const tracos = {
        check: "m5 12.5 4.5 4.5L19 7.5",
        olho: "M12 7.5V13M12 16.5h.01M12 3a9 9 0 1 0 0 18 9 9 0 0 0 0-18Z",
        telefone: "M4 3h4l2 5-3 2q2 5 7 7l2-3 5 2v4q-1 2-5 1Q3 17 3 5Z",
        casa: "M3 11l9-8 9 8v10h-7v-7h-4v7H3Z",
        pessoas: "M15 21v-2a6 5 0 0 0-12 0v2M13 7a4 4 0 1 1-8 0 4 4 0 0 1 8 0M17 4a4 4 0 0 1 0 7M21 21v-2a6 5 0 0 0-4-5",
        predio: "M4 21V3h10v18M14 9h6v12M2 21h20M8 7h2M8 11h2M8 15h2",
        balanca: "M12 3v18M7 21h10M4 7h16M7 7l-3 7a3 3 0 0 0 6 0ZM17 7l-3 7a3 3 0 0 0 6 0Z",
        nao: "M4 12a8 8 0 0 1 14-5l2 2M20 4v5h-5M20 12a8 8 0 0 1-14 5l-2-2M4 20v-5h5",
        vai: "M12 3a9 9 0 1 0 9 9",
        mais: "M12 5v14M5 12h14",
        pausa: "M9 6v12M15 6v12",
    };
    const padrao = { ok: "check", achou: "check", at: "olho", rs: "olho", nao: "nao", vai: "vai", falta: "mais", pausada: "pausa" };
    const esc = valor => String(valor ?? "").replace(/[&<>"]/g, c => `&#${c.charCodeAt(0)};`);
    // A mesma resposta tem sempre a mesma palavra, cor e ícone, mesmo que a tela peça outra cor. O prazo fica no texto ao lado.
    const respostas = [
        [/^(nada consta|(consulta |certidão )?negativa)$/i, "ok", "Nada Consta"],
        [/^(positiva com )?efeitos? de negativa$/i, "ok", "Efeito de Negativa"],
        [/^(consulta |certidão )?positiva$/i, "at", "Positiva"],
        [/^sem resposta$/i, "nao", "Sem Resposta"],
        [/^em emissão$/i, "vai", "Em Emissão"],
        [/^não consultado$/i, "falta", "Não Consultado"],
    ];
    return ({ estado, texto, numero, icone }) => {
        const fixa = !numero && estado !== "rs" && respostas.find(([palavra]) => palavra.test(String(texto ?? "").trim()));
        if (fixa) [, estado, texto] = fixa;
        if (fixa) icone = "";
        const tom = padrao[estado] ? estado : "nao";
        return `<span class="odSelo" data-estado="${tom}"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="${tracos[icone] || tracos[padrao[tom]]}"/></svg>`
            + `<span>${[numero && `<b>${esc(numero)}</b>`, esc(texto)].filter(Boolean).join(" ")}</span></span>`;
    };
})();
// A consulta que não dá para pedir agora tem um selo só, em toda tela: fora do ar na origem ou em manutenção nossa.
globalThis.fontePausada = estado => ["indisponivel", "manutencao"].includes(estado);
globalThis.seloPausada = () => seloResultado({ estado: "pausada", texto: "Pausada" })
    .replace("<span ", '<span title="Esta consulta está pausada no momento" ');
// O mesmo selo a partir do valor pronto: "3 Negativas" e "R$ 4.320,00" separam o número do texto.
globalThis.seloValor = (estado, valor) => {
    const [, numero, texto] = String(valor).match(/^([\d.]+\+?|R\$\s?[\d.,]+(?: mil| mi| bi)?)(?:\s+(.+))?$/) || [, "", valor];
    return seloResultado({ estado, numero, texto: texto || "" });
};
