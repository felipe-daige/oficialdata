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
    vinculos: ["Vínculos", '<path d="M10.6 8.2 7 15.4M13.4 8.2l3.6 7.2M8.5 18h7"/><circle cx="6" cy="18" r="2.5"/><circle cx="18" cy="18" r="2.5"/><circle class="pingo" cx="12" cy="5.6" r="2.6"/>'],
    bens: ["Bens", '<path d="m3.5 11.5 8.5-7.5 8.5 7.5M5.5 10v10h13V10"/><path class="pingo" d="M9.7 20v-4.2a2.3 2.3 0 0 1 4.6 0V20Z"/>'],
    dividas: ["Dívidas e Protestos", '<rect x="3" y="6" width="18" height="12" rx="2.5"/><path d="M6.5 12h.01M17.5 12h.01"/><circle class="pingo" cx="12" cy="12" r="2.5"/>'],
    credito: ["Crédito e Renda", '<path d="M4 17.5a8.5 8.5 0 1 1 16 0M13.3 14.3 16 10.5"/><circle class="pingo" cx="12" cy="16.2" r="2.4"/>'],
    processos: ["Processos", '<path d="M12 7.5V20M8 20h8M5 9.5h14M5 9.5 2.5 15h5ZM19 9.5 16.5 15h5Z"/><circle class="pingo" cx="12" cy="5" r="2.3"/>'],
    certidoes: ["Certidões", '<path d="M11 21H7a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h7l5 5v3M14 3v5h5M8.5 12h4M8.5 16h2"/><circle class="pingo" cx="16.8" cy="17" r="3"/>'],
    integridade: ["Integridade", '<path d="m12 3 8 3v6c0 4.8-3.3 7.5-8 9-4.7-1.5-8-4.2-8-9V6ZM12 11.6v4.6"/><circle class="pingo" cx="12" cy="8.5" r="1.35"/>'],
  };
  const ordem = Object.keys(LISTA);
  Object.assign(LISTA, {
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
  let mapa;
  function daFonte(chave, semRegra = "certidoes") {
    try { mapa ||= JSON.parse(document.getElementById("consultasAssets").dataset.categorias); } catch { mapa = {}; }
    if (Object.hasOwn(mapa, chave)) return mapa[chave];
    const familia = globalThis.familiasEstudio.daFonte(chave);
    return Object.hasOwn(LISTA, familia) ? familia : semRegra;
  }
  const icone = chave => `<span class="odCategoria" aria-hidden="true"><svg class="odCategoriaTraco" viewBox="0 0 24 24">${(LISTA[chave] ?? LISTA.identidade)[1]}</svg></span>`;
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
    };
    const padrao = { ok: "check", achou: "check", at: "olho", rs: "olho", nao: "nao", vai: "vai", falta: "mais" };
    const esc = valor => String(valor ?? "").replace(/[&<>"]/g, c => `&#${c.charCodeAt(0)};`);
    return ({ estado, texto, numero, icone }) => {
        const tom = padrao[estado] ? estado : "nao";
        return `<span class="odSelo" data-estado="${tom}"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="${tracos[icone] || tracos[padrao[tom]]}"/></svg>`
            + `<span>${[numero && `<b>${esc(numero)}</b>`, esc(texto)].filter(Boolean).join(" ")}</span></span>`;
    };
})();
// O mesmo selo a partir do valor pronto: "3 Negativas" e "R$ 4.320,00" separam o número do texto.
globalThis.seloValor = (estado, valor) => {
    const [, numero, texto] = String(valor).match(/^([\d.]+\+?|R\$\s?[\d.,]+(?: mil| mi| bi)?)(?:\s+(.+))?$/) || [, "", valor];
    return seloResultado({ estado, numero, texto: texto || "" });
};
