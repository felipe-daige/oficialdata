"use strict";
// Pessoas e Empresas: a lista de fichas da conta, a gaveta de escolher e Colar Lista. Consultas e Relatórios usam
// esta peça sobre a mesma marcação (<x-estudio.fichas>) e a mesma folha (estudio-catalogo.css). Quem a usa
// diz o que vai na linha de baixo de cada ficha e o que fazer quando a escolha muda.
window.fichasEstudio = function ({
  shadow,
  formatos = {},
  api,
  resolverPessoas,
  toast,
  // Extras da busca de fichas, para quem precisa de mais um dado por linha.
  parametros = {},
  limite = 50,
  apoio,
  aoIncorporar = () => {},
  aoMudar = () => {},
  aoAbrir = () => {},
  aoUsar = () => {},
  verFicha,
}) {
  const { barra, caixa, linha, repetir, aguardar } = esqueletoEstudio;
  const $ = (id) => shadow.getElementById(id),
    esc = (s) => String(s).replaceAll("&", "&amp;").replaceAll("<", "&lt;").replaceAll(">", "&gt;").replaceAll('"', "&quot;"),
    norm = (s) => s.normalize("NFD").replace(/[\u0300-\u036f]/g, "").toLowerCase().trim(),
    I = window.iconeEstudio,
    btn = (a, t, c = "text", extra = "") =>
      '<button data-a="' + a + '" class="' + c + '" ' + extra + ">" + t + "</button>",
    sign = (k) => '<span class="sign">' + I(k) + "</span>",
    qty = (n, one, many) => n + " " + (n === 1 ? one : many),
    notice = (icon, t, c = "") => '<div class="note ' + c + '">' + I(icon) + "<span>" + t + "</span></div>",
    flip = (arr, id) => (arr.includes(id) ? arr.filter((v) => v !== id) : [...arr, id]);
  function fragmento(html) {
    const tpl = document.createElement("template");
    tpl.innerHTML = html;
    return tpl.content;
  }

  // Cada pessoa: nome, documento com pontuação, PF ou PJ, documento e id. O índice dela não muda.
  const people = [],
    recent = [],
    d = $("drawer"),
    trail = [];
  let who = [],
    draft = [],
    pickType = "",
    visiblePeople = [],
    page = 1,
    peoplePages = 1,
    pagePeople = new Set(),
    lookupType = "",
    lookup = "",
    semFichas = false,
    sequence = 0,
    delay,
    gaveta;

  const caminho = (busca = {}) => {
    const query = new URLSearchParams({ ...busca, ...parametros }).toString();
    return "/consultas/fichas" + (query ? "?" + query : "");
  };
  function incorporar(payload) {
    peoplePages = payload.paginas || 1;
    pagePeople = new Set(payload.pessoas.map((p) => p.documento));
    payload.pessoas.forEach(juntar);
  }
  function juntar(p) {
    let j = people.findIndex((x) => x[3] === p.documento);
    if (j < 0) {
      j = people.length;
      people.push([
        nomeEstudio(p.nome, p.documento) || "Sem nome",
        FichaMascaras.formatar("documento", p.documento),
        p.documento.length === 11 ? "PF" : "PJ",
        p.documento,
        p.id,
      ]);
    }
    aoIncorporar(p, j);
  }
  const daPagina = () => people.flatMap((p, i) => (pagePeople.has(p[3]) ? [i] : []));
  const ordenar = () => { visiblePeople = [...new Set([...who, ...recent])]; };
  function iniciar(fichas) {
    incorporar(fichas);
    recent.push(...people.map((_, i) => i));
    visiblePeople = recent;
  }
  function esperando() {
    if (formatos.fichas === 0) return vazioEstudio.espera();
    return repetir(formatos.fichas ?? 30, (i) =>
      `<div class="personRow" aria-hidden="true">${linha(caixa(40, 40, "50%") +
        `<span class="es-texto">${barra(128 + i % 3 * 18)}${barra(105)}${barra(132)}</span>` + caixa(20), "es-pessoa")}</div>`);
  }
  function carregar(promise) {
    const version = sequence;
    const list = $("people");
    const pedido = promise ? promise.then(({ value, error }) => {
      if (error) throw error;
      return value;
    }) : api(caminho());
    return aguardar(list, pedido, {
      nome: "Fichas", desenhar: esperando, atual: () => version === sequence,
      pronto(value) {
        incorporar(value);
        formatos.fichas = value.pessoas.length;
        semFichas = !people.length;
        recent.splice(0, recent.length, ...new Set([...recent, ...daPagina()]));
        ordenar();
        renderPeople();
        if ($("look")) drawMatches();
      },
      erro(e) {
        if (e.name !== "AbortError") list.innerHTML = vazioEstudio({
          icone: "falha", titulo: "Não Foi Possível Carregar as Fichas", frase: "Confira sua conexão e tente de novo.",
          botao: btn("retryPeople", "Tentar de Novo", "odBotao principal"),
        });
      },
    });
  }
  // Só a resposta da busca mais recente pode atualizar a lista. Os índices das fichas já selecionadas são estáveis.
  function searchPeople(input, next = 1) {
    clearTimeout(delay);
    const term = input.value.trim();
    const tipo = input.id === "look" ? pickType : "";
    if (term === lookup && next === page && tipo === lookupType && !$("people").hasAttribute("aria-busy") && recent.length) {
      sequence++;
      return;
    }
    const ticket = ++sequence;
    $("people").setAttribute("aria-busy", "true");
    delay = setTimeout(
      async () => {
        if (!input.isConnected || ticket !== sequence) return;
        try {
          const result = await api(caminho({ q: term, page: next, tipo }));
          if (!input.isConnected || input.value.trim() !== term || ticket !== sequence) return;
          lookup = term;
          lookupType = tipo;
          page = next;
          incorporar(result);
          if (!term && !tipo && next === 1) {
            formatos.fichas = result.pessoas.length;
            recent.splice(0, recent.length, ...daPagina());
            ordenar();
          }
          render();
          if ($("look")) {
            drawMatches();
            d.querySelector(".dbody").scrollTop = 0;
          }
        } catch (err) {
          if (!input.isConnected || ticket !== sequence || err.name === "AbortError") return;
          if ($("announce")) $("announce").textContent = err.message;
          toast(err.message, { estado: "falhou" });
        } finally {
          if (ticket === sequence) $("people").removeAttribute("aria-busy");
        }
      },
      next !== page ? 0 : 240,
    );
  }
  function searchInput(el) {
    const raw = el.value.replace(/[.\s/-]/g, "");
    if (/^(?:\d{11}|[a-zA-Z0-9]{12}\d{2})$/.test(raw) && el.selectionStart === el.value.length) {
      const formatted = FichaMascaras.formatar("documento", raw);
      if (formatted.replace(/[.\s/-]/g, "") === raw.toUpperCase()) el.value = formatted;
    }
    searchPeople(el);
  }
  function matches(v) {
    let q = norm(v);
    return people
      .map((p, i) => i)
      .filter(
        (i) =>
          norm(people[i].slice(0, 4).join(" ")).includes(q) ||
          (/^[0-9.\s/-]+$/.test(q) && people[i][1].replace(/\D/g, "").includes(q.replace(/\D/g, ""))),
      );
  }

  const ava = (j) => identidadeEstudio.letras(/^(Sem nome|Novo Documento)$/.test(people[j][0]) ? "" : people[j][0], people[j][2]);
  const identity = (j) =>
    ava(j) + '<span class="grow"><b>' + esc(people[j][0]) + "</b><small>" + esc(people[j][1]) + "</small></span>";
  function person(j, arr, action) {
    let on = arr.includes(j);
    return (
      '<div class="record">' +
      btn(
        action + ":" + j,
        identity(j) + '<span class="check">' + (on ? I("check") : "") + "</span>",
        "person " + (on ? "selected" : ""),
        'aria-pressed="' + on + '"',
      ) +
      apoio(j, action) +
      (people[j][4] ? btn("ficha:" + j, "Ver Ficha" + I("right"), "verFicha", 'aria-haspopup="dialog" aria-label="Ver ficha de ' + esc(people[j][0]) + '"') : "") +
      "</div>"
    );
  }
  function showSelectedPeople() {
    ordenar();
    $("q").value = "";
    $("people").scrollTop = 0;
  }
  function renderPeople() {
    const value = $("q").value;
    const rows = value ? matches(value) : visiblePeople;
    $("who").textContent = who.length ? "Quem Será Consultado?" : "Quem Você Quer Consultar?";
    $("people").innerHTML = rows.map((j) => '<div class="personRow">' + person(j, who, "p") + "</div>").join("") ||
      vazioEstudio(value ? { icone: "busca", titulo: "Nenhuma Ficha Encontrada", frase: "Adicione quem você procura.",
        botao: btn("adddoc", "Adicionar Alvo", "odBotao principal") } :
        { icone: "identidade", titulo: "Nenhuma Ficha Ainda", frase: "Comece por uma pessoa ou empresa.",
          botao: btn("adddoc", "Adicionar Alvo", "odBotao principal") });
    $("pickLinks").innerHTML =
      btn("people", who.length ? "Editar Seleção" : "Ver Todos " + I("right")) +
      btn("batch", I("clip") + "Colar Lista");
  }
  // A altura útil já desconta busca, atalhos, total e avisos do pedido.
  const peopleSize = new ResizeObserver(([entry]) => {
    const list = entry.target;
    const height = entry.contentRect.height;
    if (!height) return;
    const minimum = parseFloat(getComputedStyle(list).getPropertyValue("--row-min"));
    const rows = Math.max(1, Math.floor(height / minimum));
    list.style.setProperty("--row-height", height / rows + "px");
  });
  function renderTarget() {
    const selected = who.length;
    const names = (selected ? who : people.slice(0, 2).map((_, j) => j))
      .slice(0, 2).map((j) => esc(people[j][0].split(" ")[0])).join(", ");
    const title = selected === 1 ? esc(people[who[0]][0]) : selected ? selected + " fichas selecionadas" : "Pessoas e Empresas";
    $("target").innerHTML =
      btn(
        "people",
        (selected === 1 ? ava(who[0]) : sign("users")) +
          '<span class="grow"><b>' + title + '</b><small>' +
          (selected === 1 ? esc(people[who[0]][1]) : names || "Buscar por nome, CPF ou CNPJ") +
          '</small></span><span class="openList">' + (selected ? "Editar" : "Ver lista") + I("right") + "</span>",
        "mobile target",
        'aria-haspopup="dialog"',
      ) + (selected === 1 ? apoio(who[0], "p") : "");
  }
  function render() {
    aoMudar();
    renderPeople();
    renderTarget();
  }

  // A gaveta guarda o que estava aberto por baixo, e Voltar devolve no mesmo ponto.
  function drawer(title, body, foot = "", { symbol = "", hint = "", key = "" } = {}) {
    if (!d.open || (d.dataset.view === "chosen" && key === "chosen")) trail.length = 0;
    else trail.push({
      nodes: [...d.childNodes],
      view: d.dataset.view,
      y: d.querySelector(".dbody").scrollTop,
      focus: shadow.activeElement,
    });
    d.dataset.view = key;
    gaveta.abrir({
      titulo: tituloEstudio(fragmento(title).textContent),
      apoio: fragmento(hint).textContent,
      selo: symbol.startsWith("<") ? fragmento(symbol) : symbol,
      corpo: fragmento(body + '<div id="announce" class="sr" aria-live="polite"></div>'),
      pe: typeof foot === "string" ? (foot ? fragmento(foot) : null) : foot,
      voltar: trail.length ? goBack : null,
    });
  }
  function goBack() {
    const old = trail.pop();
    if (!old) {
      gaveta.fechar();
      return;
    }
    d.replaceChildren(...old.nodes);
    if (!matchMedia("(prefers-reduced-motion: reduce)").matches) d.querySelector(".dbody").animate(
      [{ opacity: 0.35, transform: "translateX(-20px)" }, { opacity: 1, transform: "none" }],
      { duration: 215, easing: "cubic-bezier(.2,.75,.25,1)" },
    );
    d.dataset.view = old.view;
    d.querySelector(".dbody").scrollTop = old.y;
    (old.focus?.closest("button,input,select") || $("drawerTitle")).focus({ preventScroll: true });
  }
  function comecar() {
    draft = [...who];
    pickType = "";
    aoAbrir();
  }
  function pick(reset = true) {
    // Conta sem nenhuma ficha não tem o que escolher: vai direto a quem adicionar.
    if (semFichas) return adicionar();
    if (reset) comecar();
    const filters = [
      ["", "Todas"],
      ["PF", "Pessoas"],
      ["PJ", "Empresas"],
    ];
    drawer(
      "Pessoas e Empresas",
      '<p id="pickNotice" hidden></p><div class="pickTools"><div class="field">' +
        I("lens") +
        '<input id="look" type="search" maxlength="120" placeholder="Nome, CPF ou CNPJ" aria-label="Pesquisar fichas"></div><div class="segment odPilulas">' +
        filters
          .map(([k, t]) => btn("pickType:" + k, t, "odPilula", 'aria-pressed="' + (pickType === k) + '"'))
          .join("") +
        '</div></div><div class="caption"><span id="count"></span>' +
        btn("batch", I("clip") + "Colar Lista") +
        '</div><div id="matches"></div>',
      btn("apply", "Usar Seleção", "odBotao principal full", 'id="apply"'),
      { hint: "Escolher Fichas", symbol: "users", key: "pick" },
    );
    $("look").value = $("q").value;
    searchPeople($("look"));
    $("look").oninput = (e) => {
      searchInput(e.target);
      d.querySelector(".dbody").scrollTop = 0;
      drawMatches();
    };
    drawMatches();
  }
  function drawMatches() {
    const rows = matches($("look").value).filter((j) => pagePeople.has(people[j][3]) && (!pickType || people[j][2] === pickType));
    // Ao reabrir, as fichas já escolhidas vêm primeiro e não mudam de posição a cada toque.
    rows.sort((a, b) => Number(who.includes(b)) - Number(who.includes(a)));
    $("count").textContent = qty(rows.length, "ficha", "fichas");
    $("matches").innerHTML =
      rows.map((j) => person(j, draft, "draft")).join("") ||
      vazioEstudio(($("look").value || pickType) ? {
        icone: "busca", titulo: "Nenhuma Ficha Encontrada", frase: $("look").value ? "Adicione quem você procura." : "Veja as fichas disponíveis.",
        botao: $("look").value ? btn("adddoc", "Adicionar Alvo", "odBotao principal") : btn("resetPeople", "Limpar Filtros", "odBotao"),
      } : {
        icone: "identidade", titulo: "Nenhuma Ficha Ainda", frase: "Comece por uma pessoa ou empresa.",
        botao: btn("adddoc", "Adicionar Alvo", "odBotao principal"),
      });
    $("matches").insertAdjacentHTML("beforeend", paginacaoEstudio(page, peoplePages));
    $("apply").textContent = draft.length
      ? "Usar " + qty(draft.length, "Ficha", "Fichas")
      : who.length
        ? "Limpar Seleção"
        : "Selecione uma Ficha";
    $("apply").disabled = !draft.length && !who.length;
    $("announce").textContent = qty(draft.length, "ficha selecionada", "fichas selecionadas");
  }
  function batchPanel() {
    const fromPick = !!$("look");
    const value = ($("look") || $("q")).value;
    if (!fromPick) comecar();
    drawer(
      "Colar documentos",
      '<p>Use um CPF ou CNPJ por linha. Também aceitamos listas separadas por vírgula.</p><textarea rows="7" id="docs" aria-label="Documentos" placeholder="Cole os documentos aqui">' +
        esc(value) +
        '</textarea><div id="error" class="err" role="alert"></div>' +
        notice("info", "Documentos repetidos entram uma vez. Até " + limite + " documentos por pedido."),
      btn("parse", "Conferir lista " + I("next"), "odBotao principal full"),
      { symbol: "clip", hint: "Pessoas e Empresas" },
    );
  }
  // Pessoa nova nasce na gaveta Adicionar Alvo, a mesma do Novo Caso, e volta escolhida.
  function adicionar() {
    const daGaveta = d.open && !!$("look");
    const valor = $(daGaveta ? "look" : "q").value.trim(), foco = daGaveta ? undefined : shadow.activeElement;
    if (daGaveta) gaveta.dispensar();
    else comecar();
    window.EstudioAlvos.abrir({
      valor, usar: "Usar Esta Ficha", foco,
      voltar: daGaveta ? () => { window.EstudioGaveta.dispensar(); pick(false); } : undefined,
      aoUsar: (p) => incluir(p, daGaveta ? draft : who),
    });
  }
  async function incluir({ id, documento, nome }, escolhidas = who) {
    let j = people.findIndex((p) => p[3] === documento);
    // Ficha que já existia traz o que foi consultado antes. Sem resposta, ela entra só com o nome.
    if (j < 0) {
      const achadas = await api(caminho({ q: documento })).catch(() => null);
      const p = achadas?.pessoas.find((x) => x.documento === documento);
      juntar(p || { id, documento, nome, historico: [] });
      j = people.findIndex((x) => x[3] === documento);
    }
    people[j][4] ??= id;
    semFichas = false;
    pagePeople.add(documento);
    if (!recent.includes(j)) recent.unshift(j);
    who = escolhidas.includes(j) ? [...escolhidas] : [...alternar(escolhidas, j)];
    aoUsar();
    showSelectedPeople();
    render();
  }
  function resolver(docs) {
    return resolverPessoas(docs.map((documento) => ({
      documento, id: people.find((p) => p[3] === documento)?.[4],
    })));
  }
  async function parse() {
    pickType = "";
    const docs = [
      ...new Set(
        $("docs")
          .value.split(/[,;|\s]+/)
          .map((x) => x.replace(/[.\/-]/g, "").toUpperCase())
          .filter(Boolean),
      ),
    ];
    if (
      !docs.length ||
      docs.some((x) => !/^(\d{11}|[A-Z0-9]{12}\d{2})$/.test(x) || !FichaMascaras.documentoValido(x))
    ) {
      $("error").textContent = "Confira o formato e os dígitos de cada CPF ou CNPJ.";
      return;
    }
    // As já escolhidas contam: a lista colada soma com elas.
    if (new Set([...docs, ...draft.map((j) => people[j][3])]).size > limite) {
      $("error").textContent = "Use até " + limite + " documentos por pedido.";
      return;
    }
    const button = d.querySelector('[data-a="parse"]');
    button.disabled = true;
    try {
      const r = await resolver(docs);
      if (!button.isConnected || !d.open) return;
      if (r.invalidos.length) throw Error("Confira os documentos informados.");
      for (const doc of docs) {
        const p = r.encontrados.find((x) => x.documento === doc);
        let j = people.findIndex((x) => x[3] === doc);
        if (j < 0)
          j =
            people.push([
              nomeEstudio(p?.nome, doc) || "Novo Documento",
              FichaMascaras.formatar("documento", doc),
              doc.length === 11 ? "PF" : "PJ",
              doc,
              null,
            ]) - 1;
        if (!draft.includes(j)) draft.push(j);
      }
      $("q").value = "";
      pick(false);
    } catch (e) {
      if ($("error")) $("error").textContent = e.message;
    } finally {
      button.disabled = false;
    }
  }
  // Marca ou desmarca, sem passar do limite do pedido.
  function alternar(arr, j) {
    if (arr.includes(j) || arr.length < limite) return flip(arr, j);
    toast("Escolha até " + limite + " fichas por pedido.", { estado: "falhou" });
    return arr;
  }
  function pulse(a) {
    const b = shadow.querySelector('[data-a="' + a + '"] .add,[data-a="' + a + '"] .check');
    if (b && !matchMedia("(prefers-reduced-motion: reduce)").matches)
      b.animate([{ transform: "scale(.85)" }, { transform: "scale(1.1)" }, { transform: "none" }], 230);
  }

  // As ações da lista e da gaveta. Devolve false para o que é de quem usa a peça.
  function agir(a, origem) {
    const [k, v] = a.split(":"), i = Number(v);
    switch (k) {
      case "p":
        who = alternar(who, i);
        if ($("q").value) showSelectedPeople();
        render();
        $("people").querySelector(`[data-a="p:${i}"]`)?.focus({ preventScroll: true });
        return true;
      case "draft":
        $("look").blur();
        draft = alternar(draft, i);
        drawMatches();
        d.querySelector('[data-a="draft:' + i + '"]')?.focus({ preventScroll: true });
        return true;
      case "people":
        pick();
        return true;
      case "pickType":
        pickType = v;
        searchPeople($("look"));
        d.querySelector(".dbody").scrollTop = 0;
        d.querySelectorAll(".segment button").forEach((b) => b.setAttribute("aria-pressed", b.dataset.a === a));
        drawMatches();
        return true;
      case "apply":
        who = [...draft];
        aoUsar();
        showSelectedPeople();
        render();
        gaveta.fechar();
        return true;
      case "batch":
        batchPanel();
        return true;
      case "adddoc":
        adicionar();
        return true;
      case "parse":
        parse();
        return true;
      case "resetPeople":
        if ($("look")) {
          $("look").value = "";
          d.querySelector('[data-a="pickType:"]').click();
          $("look").focus();
        } else {
          showSelectedPeople();
          renderPeople();
          $("q").focus();
        }
        return true;
      case "retryPeople":
        carregar();
        return true;
      case "ficha": {
        const [nome, , , documento, id] = people[i];
        verFicha({ id, nome, documento, origem });
        return true;
      }
      case "close":
        gaveta.fechar();
        return true;
      // "Voltar à Seleção", na prévia aberta pelo catálogo.
      case "back":
        goBack();
        return true;
    }
    return false;
  }
  // A primeira pintura vem antes: só aqui a lista passa a responder.
  function ligar() {
    gaveta = EstudioGaveta.criar(d);
    d.addEventListener("gaveta:fechada", () => { trail.length = 0; });
    peopleSize.observe($("people"));
    shadow.addEventListener("paginar", (event) => {
      if (event.target.closest("#matches")) searchPeople($("look"), event.detail);
    });
    $("q").oninput = (e) => {
      $("people").scrollTop = 0;
      searchInput(e.target);
      renderPeople();
    };
    $("q").onkeydown = (e) => {
      if (e.key !== "Enter") return;
      const a = matches($("q").value);
      agir(a.length === 1 ? "p:" + a[0] : a.length ? "people" : "adddoc");
    };
    return gaveta;
  }

  return {
    people, trail, iniciar, carregar, esperando, ligar, agir, pulse, render, renderPeople, renderTarget, pick,
    drawer, resolver, ava, identity, incluir,
    html: { btn, esc, sign, qty, notice, fragmento, flip },
    get who() { return who; },
    escolhidas: () => who.map((j) => {
      const [nome, formatado, tipo, documento, id] = people[j];
      return { nome: nome === "Novo Documento" || nome === "Sem nome" ? "" : nome, formatado, tipo, documento, id };
    }),
    retirar(documento) {
      who = who.filter((j) => people[j][3] !== documento);
      render();
    },
    limpar() {
      who = [];
      showSelectedPeople();
      render();
    },
  };
};
