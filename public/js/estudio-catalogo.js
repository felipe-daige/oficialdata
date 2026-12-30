"use strict";
window.estudioCatalogo = function ({
  shadow,
  formatos = {},
  data,
  fichas,
  initial,
  firstPage,
  preparar,
  api,
  resolverPessoas,
  contextoPedido,
  open,
  toast,
  consultarPessoa,
  buscarFamilia,
  // Sem o mapa, nenhuma fonte tem tela de família (Prévia em texto, pedido no resumo).
  familiaDoCatalogo = () => undefined,
}) {
  const { barra, caixa, linha, repetir, aguardar } = esqueletoEstudio;
  const $ = (id) => shadow.getElementById(id),
    esc = (s) =>
      String(s)
        .replaceAll("&", "&amp;")
        .replaceAll("<", "&lt;")
        .replaceAll(">", "&gt;")
        .replaceAll('"', "&quot;"),
    formatarCentavos = moedaEstudio.formatarCentavos,
    norm = (s) =>
      s
        .normalize("NFD")
        .replace(/[\u0300-\u036f]/g, "")
        .toLowerCase()
        .trim();
  const I = window.iconeEstudio,
    btn = (a, t, c = "text", extra = "") =>
      '<button data-a="' + a + '" class="' + c + '" ' + extra + ">" + t + "</button>",
    mini = (a, k, t, c = "") => btn(a, I(k), c, 'aria-label="' + t + '" title="' + t + '"');
  // A ordem visual é estável mesmo quando o catálogo da conta muda de posição.
  const highlights = [
    "cadastro_quod",
    "pesquisa_previa_bens",
    "participacao_societaria",
    "protestos",
    "tjsp_esaj_primeiro_grau",
    "cndt",
    "credito_score_pf",
    "pgfn_devedores",
    "crf_fgts",
    "cadastro",
  ];
  const names = [
    "Endereços e telefones",
    "Imóveis por CPF ou CNPJ",
    "Empresas e sócios",
    "Protestos",
    "Processos em São Paulo",
    "Certidão trabalhista",
    "Score de crédito e negativações, CPF",
    "Dívida ativa da União",
    "Regularidade do FGTS",
    "Cadastro da empresa",
  ];
  const agencies = ["Quod", "ONR", "Receita Federal", "CENPROT", "TJSP", "TST"];
  const logos = ["quod-estudio.png", "onr.svg", "receita-federal.svg", "cenprot.png", "tjsp.png", "tst.png"];
  function normalizeSource(x) {
    const h = highlights.indexOf(x.chave);
    return {
      h,
      k: x.chave,
      n: x.nome,
      g: categoriasEstudio.titulo(x.chave === "credito_completo" ? "credito" : categoriasEstudio.daFonte(x.chave)),
      assunto: x.grupo,
      s: x.estado,
      o: agencies[h] || x.marca.nome || x.grupo,
      org: x.marca.nome || agencies[h] || x.grupo,
      l: logos[h] ? "/images/orgaos/" + logos[h] : x.marca.logo,
      d: x.descricao || "",
      e: x.esfera || "Outras",
      v: x.valor == null ? null : Math.round(Number(x.valor) * 100),
      flex: x.minimo,
      cota: x.cota,
      oferta: x.preco,
      t: x.tipos || [],
      pf: x.pf || [],
      r: x.requisitos || [],
    };
  }
  const chaveCompleta = "credito_completo";
  const fontesCredito = ["credito_completo", "credito_score_pf", "credito_score_pj", "serasa", "quod_restritivo_acoes", "renda_presumida", "protestos"];
  const descricoesCredito = {
    credito_completo: "Dívidas e Score, sem Repetir",
    credito_score_pf: "Boa Vista", credito_score_pj: "Boa Vista", serasa: "Dívidas, score e motivo",
    quod_restritivo_acoes: "Dívidas e cobranças", renda_presumida: "Só Pessoa Física", protestos: "Cartórios do Brasil",
  };
  const completa = data.itens.some(x => x.chave === "serasa" && x.estado === "disponivel");
  const ofertas = completa ? [{
    chave: chaveCompleta, nome: "Crédito Completo", grupo: "Crédito e restrições", marca: {},
    estado: "disponivel", tipos: ["PF", "PJ"], descricao: descricoesCredito[chaveCompleta],
  }, ...data.itens] : data.itens;
  const db = ofertas.map(x => normalizeSource(completa && fontesCredito.includes(x.chave)
    ? { ...x, descricao: descricoesCredito[x.chave] } : x))
    .sort((x, y) => (x.h < 0 ? 100 : x.h) - (y.h < 0 ? 100 : y.h));
  const describe = (x) => [
    tituloEstudio(completa && basesCreditoEstudio.score(x.k) ? (x.k === "serasa" ? "Serasa" : "Score de Crédito")
      : x.k === "quod_restritivo_acoes" ? "Quod" : names[x.h] || x.n).replace(/\s*[·—]\s*|\s+•\s+/g, ", "),
    x.d,
    x.o,
    x.v,
    x.g,
    x.t.length === 1 ? x.t[0] : "",
    x.k === "cadastro_quod"
      ? "localização contato celular telefone"
      : x.k === "pesquisa_previa_bens"
        ? "patrimônio casa apartamento bens"
        : "",
  ];
  const services = db.map(describe);
  const people = [],
    known = new Map(),
    index = new Map(db.map((x, i) => [x.k, i]));
  let page = 1,
    peoplePages = 1,
    pagePeople = new Set(),
    lookupType = "",
    lookup = "",
    sequence = 0,
    delay;
  function incorporate(payload) {
    peoplePages = payload.paginas || 1;
    pagePeople = new Set(payload.pessoas.map(p => p.documento));
    for (const p of payload.pessoas) {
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
      if (!known.has(j)) known.set(j, new Map());
      const results = known.get(j);
      for (const item of p.historico) {
        const i = index.get(item.chave);
        if (i === undefined || results.has(i)) continue;
        const date = item.data ? new Date(item.data) : null;
        results.set(i, {
          i,
          j,
          summary: item.resumo || services[i][0],
          selo: item.selo,
          when: date ? dataEstudio.dia(item.data) : "Salvo",
          date: date?.getTime() || 0,
          detail: [],
          url: item.detalhes,
          proof: item.comprovante,
        });
      }
    }
  }
  if (fichas) incorporate(fichas);
  const recent = people.map((_, i) => i);
  let visiblePeople = recent;
  function fichasPendentes() {
    if (formatos.fichas === 0) return vazioEstudio.espera();
    return repetir(formatos.fichas ?? 30, i =>
      `<div class="personRow" aria-hidden="true">${linha(caixa(40, 40, "50%") +
        `<span class="es-texto">${barra(128 + i % 3 * 18)}${barra(105)}${barra(132)}</span>` + caixa(20), "es-pessoa")}</div>`);
  }
  function recentPeople(promise) {
    const version = sequence;
    const list = $("people");
    const pedido = promise ? promise.then(({ value, error }) => {
      if (error) throw error;
      return value;
    }) : api("/consultas/fichas");
    return aguardar(list, pedido, {
      nome: "Fichas", desenhar: fichasPendentes, atual: () => version === sequence,
      pronto(value) {
        incorporate(value);
        formatos.fichas = value.pessoas.length;
        recent.push(...people.flatMap((p, i) => pagePeople.has(p[3]) ? [i] : []));
        visiblePeople = [...new Set([...who, ...recent])];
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
          const result = await api("/consultas/fichas?" + new URLSearchParams({ q: term, page: next, tipo }));
          if (!input.isConnected || input.value.trim() !== term || ticket !== sequence) return;
          lookup = term;
          lookupType = tipo;
          page = next;
          incorporate(result);
          if (!term && !tipo && next === 1) {
            formatos.fichas = result.pessoas.length;
            recent.splice(0, recent.length, ...people.flatMap((p, i) => pagePeople.has(p[3]) ? [i] : []));
            visiblePeople = [...new Set([...who, ...recent])];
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
  function specialForm(i) {
    if (d.open) d.close();
    open(i);
  }
  let cat = 1,
    sel = [],
    who = [],
    draft = [],
    // Consulta que nenhuma ficha escolhida aceita: entra só se a troca de ficha a atender.
    aguardando = null,
    d = $("drawer");
  const flip = (arr, id) => (arr.includes(id) ? arr.filter((v) => v !== id) : [...arr, id]),
    fits = (i, j) => !services[i][5] || services[i][5] === people[j][2];
  function calc() {
    let rows = [],
      skip = [];
    for (const j of who) for (const i of sel) (fits(i, j) ? rows : skip).push([i, j]);
    const cells = who.length ? rows : sel.map((i) => [i, 0]);
    const estimate = window.estimarCotaConsultas(cells.map(([i, j]) => ({
      alvo: j, valor: db[i].v, cota: db[i].cota,
    })));
    const lines = new Map(cells.map(([i, j], n) => [i + ":" + j, estimate.linhas[n]]));
    const variable = cells.some(([i]) => db[i].flex);
    // Total zero: os selos dizem a cota de cada eixo já com a escolha, ou grátis. O cartório na
    // cota espera o registro.
    const cost = !cells.length ? "A Confirmar" : estimate.aCotar ? "Sob Consulta"
      : !estimate.total && !variable ? window.selosEscolhaEstudio(cells.map(([i]) => db[i].cota), estimate.porEixo) || window.seloFonteEstudio({ valor: 0 })
      : (variable ? "A Partir de " : "") + formatarCentavos(estimate.total);
    return { rows, skip, cost, lines, ...estimate };
  }
  const mark = (i) => db[i].k === chaveCompleta ? categoriasEstudio.icone("credito")
    : '<span class="mark ' +
    (["Quod", "CENPROT"].includes(db[i].o) ? "" : "square") +
    '">' +
    (db[i].l
      ? '<img loading="lazy" alt="' + esc(db[i].o) + '" title="' + esc(db[i].org) + '" src="' + esc(db[i].l) + '">'
      : I("file")) +
    "</span>";
  function offer(x) {
    return x.cota?.rotulo || (x.oferta ? moedaEstudio.semQuebra(x.oferta.replace(/^A partir de /i, "A Partir de ")) : null) || (x.v === null
      ? "Sob consulta"
      : x.v ? (x.flex ? "A Partir de " : "") + formatarCentavos(x.v) : "Grátis");
  }
  // O consumo vai no selo da plataforma, com a cota da própria linha (estudio-consumo.js).
  function price(i, line) {
    const x = db[i];
    if (x.s !== "disponivel") return '<span class="state">' + esc(statusText[x.s] || "Indisponível") + "</span>";
    const coberta = line ? line.coberta : !!(x.cota && !x.cota.cheia);
    const valor = line ? (line.preco == null ? null : line.preco / 100) : x.v == null ? null : x.v / 100;
    return window.seloFonteEstudio({ chave: x.k, cota: x.cota }, { coberta, valor, minimo: x.flex }) || "Sob Consulta";
  }
  const catalogPrice = i => price(i);
  const ava = (j) => identidadeEstudio.letras(/^(Sem nome|Novo Documento)$/.test(people[j][0]) ? "" : people[j][0], people[j][2]);
  const identity = (j) =>
    ava(j) +
    '<span class="grow"><b>' +
    esc(people[j][0]) +
    "</b><small>" +
    esc(people[j][1]) +
    "</small></span>";
  const hints = [
    "Contatos de uma pessoa, com datas",
    "Matrículas localizadas por estado",
    "Participações e quadro societário",
    "Títulos protestados em cartórios",
    "Ações de 1º grau em São Paulo",
    "Certidão de débitos trabalhistas",
    "Pontuação e restrições de crédito",
    "Inscrições e valores federais",
    "Certificado de regularidade",
    "Situação cadastral e sede",
  ];
  const saved = (j, i) => {
    const rows = known.get(j);
    if (i === undefined) return rows ? [...rows.values()] : [];
    const result = rows?.get(i);
    return result ? [result] : [];
  };
  const same = (j, i) => saved(j, i)[0];
  function relevantResult(j, selection) {
    const all = saved(j);
    for (const i of selection) {
      const result = all.find((r) => r.i === i);
      if (result) return result;
    }
    return all[0];
  }
  const peekBody = r =>
    (r.selo ? seloResultado(r.selo) : "<span>" + esc(r.summary) + "</span>") + "<small>" + r.when + "</small>" + I("right");
  function hint(j, origin) {
    const r = relevantResult(j, sel);
    if (!r) return '<span class="peek emptyPeek">' + I("clock") + "Sem resultado recente</span>";
    return btn(
      "peek:" + j + ":" + origin,
      peekBody(r),
      "peek",
    );
  }
  let restoreQuery = "";
  const statusText = {
    disponivel: "Disponível",
    indisponivel: "Indisponível",
    orcamento: "Orçamento",
    manutencao: "Manutenção",
    em_breve: "Em breve",
  };
  const groups = categoriasEstudio.ordem.map(categoriasEstudio.titulo).filter((g) => db.some((x) => x.g === g));
  const groupNames = ["Destaques", "Todas", ...groups];
  const accepted = (x) => (x.t.length === 1 ? (x.t[0] === "PF" ? "CPF" : "CNPJ") : "CPF e CNPJ");
  const wordsFor = (x, i) =>
    norm(
      [x.n, x.g, x.assunto, x.k.replaceAll("_", " "), x.o, x.org, x.e, services[i][0], services[i][6], accepted(x)].join(
        " ",
      ),
    );
  const keywords = db.map(wordsFor);
  // Uma entrada direta no histórico recebe só as marcas da página. A primeira
  // busca textual usa exatamente os mesmos termos e apelidos da vitrine.
  let indexed = !initial;
  function addSources(items) {
    for (const item of items) {
      const x = normalizeSource(item);
      const i = index.get(x.k) ?? db.length;
      index.set(x.k, i);
      db[i] = x;
      services[i] = describe(x);
      keywords[i] = wordsFor(x, i);
    }
  }
  const extra = db.map((x) => norm(x.d));
  // Ordene apenas os índices visuais. O pedido e as prévias usam os índices originais.
  const byName = new Intl.Collator("pt-BR", { sensitivity: "base", numeric: true });
  const featured = i => db[i].h >= 0 && db[i].h < 6;
  const ordemCredito = i => fontesCredito.indexOf(db[i].k);
  const byAvailability = (a, b) => {
    if (completa && cat > 1 && ordemCredito(a) >= 0 && ordemCredito(b) >= 0)
      return ordemCredito(a) - ordemCredito(b);
    return window.ordemFonteConsulta(db[a].s) - window.ordemFonteConsulta(db[b].s);
  };
  const catalog = db.map((_, i) => i).sort((a, b) => {
    if (featured(a) || featured(b)) return Number(featured(b)) - Number(featured(a));
    return byName.compare(services[a][0], services[b][0]);
  });
  const spKeys = [
    "registradores_matricula",
    "confirmacao_veicular",
    "titular_telefone",
    "busca_cpf_por_nome",
    "registradores_certidao",
  ];
  let state = "",
    type = "",
    scope = "";
  function clearFilter() {
    cat = 1;
    state = type = scope = "";
    $("search").value = "";
  }
  function getList(group = cat, st = state, tp = type, sc = scope) {
    const words = norm($("search").value).split(/\s+/).filter(Boolean);
    if (!words.length && !st && !tp && !sc && group <= 1)
      return (group === 0 ? catalog.filter(featured) : catalog.slice()).sort(byAvailability);
    const matches = [], descriptions = [];
    catalog.forEach((i) => {
      const x = db[i];
      if (group > 1 && groupNames[group] !== x.g &&
          !(completa && x.k === "protestos" && groupNames[group] === categoriasEstudio.titulo("credito"))) return;
      if ((tp && !x.t.includes(tp)) || (sc && x.e !== sc)) return;
      if (
        st === "gratis"
          ? x.s !== "disponivel" || x.v !== 0
          : st === "saved"
            ? !who.some((j) => saved(j, i).length)
            : st && x.s !== st
      )
        return;
      if (words.every((w) => keywords[i].includes(w))) matches.push(i);
      else if (words.every((w) => keywords[i].includes(w) || extra[i].includes(w))) descriptions.push(i);
    });
    // A ordenação estável prioriza disponibilidade, mesmo se só a descrição casar com a busca.
    return matches.concat(descriptions).sort(byAvailability);
  }
  function serviceAction(i, on, prior) {
    const x = db[i], available = x.s === "disponivel";
    const verb = on ? "Retirar " : !available ? "Detalhes de " : prior ? "Consultar Novamente, " : "Adicionar ";
    return {
      label: verb + services[i][0] + ", " + x.o + ", " + (available ? offer(x) : statusText[x.s] || "Indisponível"),
      icon: on ? "check" : !available || spKeys.includes(x.k) ? "right" : "plus",
    };
  }
  function serviceRow(i) {
    const x = db[i],
      s = services[i],
      on = sel.includes(i),
      allowed = !who.length || who.some((j) => fits(i, j)),
      found = who.filter((j) => saved(j, i).length);
    const last = found.length ? saved(found[0], i)[0] : null;
    if (completa && fontesCredito.includes(x.k) && !last) {
      const conjunto = x.k === chaveCompleta;
      const texto = mark(i) + '<span class="grow name"><b>' + esc(s[0]) + '</b><small>' + esc(x.d) + '</small></span>' +
        (conjunto ? '<span class="odBotao principal creditoConsultar">Consultar</span>' : '') + '<span class="add">' + I("right") + '</span>';
      return '<div class="svc svcCredito' + (conjunto ? ' svcCreditoCompleto' : '') + '">' +
        btn("s:" + i, texto, "service", 'aria-label="' + esc("Consultar " + s[0]) + '"') +
        (conjunto ? '' : btn("info:" + i, I("eye") + '<span>Prévia</span>', "detailsIcon", 'aria-label="Prévia de ' + esc(s[0]) + '"')) +
        '</div>';
    }
    const sub =
      !allowed && x.s === "disponivel"
        ? '<span class="warn">Somente ' + accepted(x) + ", escolha outra ficha</span>"
        : x.h >= 0 && x.h < 6
          ? esc(x.o) + ", " + hints[x.h]
          : esc(x.o) + ", " + accepted(x);
    const previous = last
      ? btn(
          "past:" + i,
          I("clock") +
            "<span>" +
            (found.length === 1 ? last.when + (last.uf ? ", " + last.uf : "") : found.length + " fichas") +
            "</span><b>Ver Resultado" +
            (found.length > 1 ? "s" : "") +
            "</b>" +
            I("right"),
          "pastLink",
        )
      : "";
    const can = x.s === "disponivel",
      action = serviceAction(i, on, last);
    return (
      '<div class="svc ' +
      (last ? "prior" : "") +
      '">' +
      btn(
        "s:" + i,
        mark(i) +
          '<span class="grow name"><b>' +
          esc(s[0]) +
          "</b><small>" +
          (last ? "&nbsp;" : sub) +
          '</small></span><span class="price">' +
          catalogPrice(i) +
          '</span><span class="add">' +
          I(action.icon) +
          "</span>",
        "service " + (on ? "selected" : "") + (last ? " hasPast" : "") + (!can ? " unavailable" : ""),
        'aria-pressed="' + on + '" aria-label="' + esc(action.label) + '"',
      ) +
      previous +
      btn(
        "info:" + i,
        I("eye") + "<span>Prévia</span>",
        "detailsIcon",
        'aria-label="Prévia de ' + esc(s[0]) + '"',
      ) +
      "</div>"
    );
  }
  function renderList(keepPosition = false) {
    let list = getList(),
      q = $("search").value,
      has = state || type || scope,
      normal = !q && !has && cat <= 1;
    inlineFilters(normal, has);
    let title = cat > 1 ? groupNames[cat] : q ? "Resultados" : "Todas as consultas";
    let tags = [
      type === "PF" ? "CPF" : type ? "CNPJ" : "",
      statusText[state] || { gratis: "Grátis", saved: "Já consultadas" }[state] || "",
      scope,
    ].filter(Boolean);
    $("caption").innerHTML = normal
      ? ""
      : '<div class="between matches"><div><b>' +
        esc(title) +
        " (" +
        list.length +
        ")</b>" +
        (tags.length ? "<small>" + tags.join(", ") + "</small>" : "") +
        "</div>" +
        btn("catalog", "Limpar") +
        "</div>";
    const scroll = keepPosition ? $("list").scrollTop : 0;
    $("list").innerHTML =
      list.map(serviceRow).join("") ||
      vazioEstudio({ icone: "busca", titulo: "Nenhuma Consulta Encontrada", frase: "Tente outro nome ou outra categoria.",
        botao: btn("catalog", "Limpar Filtros", "odBotao") });
    $("list").scrollTop = scroll;
  }
  const fields = {
    birthdate: "data de nascimento",
    nome_mae: "nome da mãe",
    nome_pai: "nome do pai",
    nome: "nome",
    uf: "estado",
    rg: "RG",
    nome_busca: "nome completo",
    genero: "gênero",
    orgao_expedidor: "órgão expedidor",
    imovel_matricula: "matrícula",
    imovel_uf: "estado do imóvel",
    imovel_municipio: "município",
    imovel_cartorio: "cartório",
    uf_rg: "UF do RG",
    uf_nascimento: "UF de nascimento",
  };
  function intercept(i) {
    const x = db[i],
      idx = spKeys.indexOf(x.k);
    if (x.k === chaveCompleta) {
      // Quem vem de Combinações troca de painel, não empilha.
      if (d.open) gaveta.fechar();
      if (who.length === 1) consultarPessoa?.({ pessoaId: people[who[0]][4], familia: "credito" });
      else buscarFamilia?.("credito", "", null, { creditoCompleto: true });
      return true;
    }
    if (x.s !== "disponivel") {
      info(i);
      return true;
    }
    if (idx >= 0) {
      specialForm(idx);
      return true;
    }
    return false;
  }

  function atalhos() {
    $("more").innerHTML = btn("kits", I("layers") + "Combinações");
    quick();
    $("lens").innerHTML = I("lens");
    $("whoIcon").innerHTML = I("user");
  }
  function setup() {
    atalhos();
    $("search").placeholder = "Buscar em " + db.length + " consultas";
    $("search").oninput = () => {
      cat = 1;
      renderList();
    };
    $("q").oninput = (e) => {
      $("people").scrollTop = 0;
      searchInput(e.target);
      renderPeople();
    };
    render();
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
      (action === "draft" ? recordPreview(j, action) : hint(j, action)) +
      (people[j][4] ? btn("ficha:" + j, "Ver Ficha" + I("right"), "verFicha", 'aria-haspopup="dialog" aria-label="Ver ficha de ' + esc(people[j][0]) + '"') : "") +
      "</div>"
    );
  }
  function showSelectedPeople() {
    visiblePeople = [...new Set([...who, ...recent])];
    $("q").value = "";
    $("people").scrollTop = 0;
  }
  function renderPeople() {
    const value = $("q").value;
    const list = $("people");
    const rows = value ? matches(value) : visiblePeople;
    $("who").textContent = who.length ? "Quem será consultado?" : "Quem você quer consultar?";
    list.innerHTML = rows.map(j => '<div class="personRow">' + person(j, who, "p") + "</div>").join("") ||
      vazioEstudio(value ? { icone: "busca", titulo: "Nenhuma Ficha Encontrada", frase: "Veja as fichas disponíveis.",
        botao: btn("resetPeople", "Limpar Filtros", "odBotao") } :
        { icone: "identidade", titulo: "Nenhuma Ficha Ainda", frase: "Use um CPF ou CNPJ para começar.",
          botao: btn("adddoc", "Usar CPF ou CNPJ", "odBotao principal") });
    $("pickLinks").innerHTML =
      btn("people", who.length ? "Editar Seleção" : "Ver todos " + I("right")) +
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
  function render() {
    if (!who.length && state === "saved") state = "";
    renderList(true);
    renderPeople();
    renderTarget();
    renderTotals();
  }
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
      ) + (selected === 1 ? hint(who[0], "p") : "");
  }

  // Marcar uma fonte não altera a lista filtrada. Preserve foco, rolagem e imagens.
  function setSelection(next) {
    const previous = sel;
    sel = next;
    for (const button of $("list").querySelectorAll(".service")) {
      const i = Number(button.dataset.a.split(":")[1]);
      const on = sel.includes(i);
      if (button.classList.contains("selected") === on) continue;
      const action = serviceAction(i, on, button.classList.contains("hasPast"));
      button.classList.toggle("selected", on);
      button.setAttribute("aria-pressed", String(on));
      button.setAttribute("aria-label", action.label);
      button.querySelector(".add").innerHTML = I(action.icon);
    }
    for (const peek of shadow.querySelectorAll("#people button.peek, #target button.peek")) {
      const j = Number(peek.dataset.a.split(":")[1]);
      if (relevantResult(j, previous) !== relevantResult(j, sel)) peek.outerHTML = hint(j, "p");
    }
    renderTotals();
  }
  function renderTotals() {
    const { rows, skip, cost, unidades } = calc(),
      text = sel.length ? sel.length + (sel.length === 1 ? " serviço" : " serviços") : "Escolha uma consulta",
      selected = who.length,
      ready = sel.length && selected && rows.length,
      step = !sel.length ? "catalog" : !selected ? "people" : !rows.length ? "people" : "review",
      label = !sel.length
        ? "Escolher Consultas"
        : !selected
          ? "Escolher Ficha"
          : !rows.length
            ? "Trocar Pessoa"
            : "Escolher Consultas";
    $("bottom").innerHTML =
      '<div class="between">' +
      (sel.length
        ? btn("chosen", text + " " + I("down"), "blue")
        : '<span class="muted">Total Estimado</span>') +
      '<span class="amount">' +
      cost +
      "</span></div>" +
      btn(
        step,
        label + I("next"),
        "odBotao principal full",
        !sel.length ? "disabled" : "",
      ) +
      '<div class="mini">' +
      (skip.length
        ? '<span class="warn">' +
          rows.length +
          (rows.length === 1 ? " consulta, " : " consultas, ") +
          skip.length +
          (skip.length === 1 ? " item fora do total" : " itens fora do total") +
          "</span>"
        : !selected && sel.length
          ? "Estimativa por ficha compatível"
          : ready
            ? rows.length +
              (rows.length === 1 ? " consulta para " : " consultas para ") +
              selected +
              (selected === 1 ? " ficha" : " fichas")
            : I("lock") + "Você confere antes de confirmar") +
      (unidades ? ", " + unidades + (unidades === 1 ? " unidade do plano" : " unidades do plano") : "") +
      "</div>";
    $("cart").innerHTML =
      btn(
        "chosen",
        '<span style="text-align:left"><small>' +
          (ready
            ? rows.length + (rows.length === 1 ? " consulta" : " consultas")
            : sel.length
              ? text
              : "Nenhuma consulta") +
          "</small><b>" +
          cost +
          "</b></span>" +
          I("up"),
        "",
      ) + (!sel.length
        ? btn("people", (selected ? "Editar Fichas" : "Escolher Ficha") + I("users"), "odBotao principal")
        : btn(step, label + I("next"), "odBotao principal"));
  }
  const sign = (k) => '<span class="sign">' + I(k) + "</span>";
  const situacoesHistorico = [["tudo", "Tudo"], ["andamento", "Em Andamento"], ["prontas", "Prontas"], ["sem_resposta", "Sem Resposta"]];
  // A primeira pintura usa os controles reais, antes de ligar os eventos
  // e a gaveta. Os dois painéis recebem as leituras em paralelo.
  if (preparar) {
    if (initial) {
      controlesHistorico();
      for (const el of $("archive").querySelectorAll(".odPilulas, .archiveControls")) el.inert = true;
      return () => { $("recent").innerHTML = historicoPendente(); };
    }
    atalhos();
    inlineFilters(true, false);
    renderTarget();
    renderPeople();
    renderTotals();
    $("list").replaceChildren();
    $("people").replaceChildren();
    const total = $("filters").querySelector("span");
    total.textContent = "";
    for (const el of shadow.querySelectorAll("button, select, input")) el.inert = true;
    return () => {
      total.innerHTML = barra(24);
      $("people").innerHTML = fichasPendentes();
      return repetir(7, i => {
        const dica = agencies[i] ? agencies[i] + ", " + hints[i] : "";
        const titulo = barra([185, 164, 143, 94, 177, 146, 158][i], 13);
        return linha(
          caixa(40) + `<span class="es-texto" data-dica="${esc(dica)}">${titulo}${barra(125 + i % 3 * 34)}</span>` +
          `<span class="es-preco">${caixa(100, 32, "999px")}</span>` + caixa(32, 32, "50%") + caixa(56, 14), "es-servico");
      });
    };
  }
  for (const el of shadow.querySelectorAll("[inert]")) el.inert = false;
  peopleSize.observe($("people"));
  shadow.addEventListener("paginar", (event) => {
    const target = event.target;
    if (target.closest("#matches")) {
      searchPeople($("look"), event.detail);
    } else if (target.closest("#archiveEnd")) {
      loadHistory(event.detail);
    }
  });
  const qty = (n, one, many) => n + " " + (n === 1 ? one : many);
  const notice = (icon, t, c = "") =>
    '<div class="note ' + c + '">' + I(icon) + "<span>" + t + "</span></div>";
  const fact = (k, t) => '<div class="fact"><span>' + k + "</span><b>" + t + "</b></div>";
  const personCard = (j) => '<div class="identity">' + identity(j) + "</div>";
  const backBtn = (a, t) => btn(a, I("back") + t, "backBtn");
  // A prévia usa o estimador do carrinho. Só a revisão pode contratar.
  function rodapeCatalogo(acao, texto, selecao, secundaria) {
    const { total, aCotar, porEixo, linhas } = selecao;
    const fonte = selecao.fontes.find(x => porEixo[x.cota?.eixo] > 0) || selecao.fontes.find(x => x.cota);
    const cota = fonte?.cota;
    const botao = fragmento(btn(acao, texto, "")).firstElementChild;
    const uso = porEixo[cota?.eixo] || 0;
    return rodapePedidoEstudio({
      botao, acao: texto, secundaria, previa: true, cota, uso,
      nota: "", consumo: window.consumoDepoisEstudio({ cota, uso }),
      custo: aCotar || !linhas.length || selecao.fontes.some((x, i) => x.flex && !linhas[i].coberta) ? null : total,
    });
  }
  function rodapeFonte(i, acao, texto, secundaria) {
    const fonte = db[i];
    const estimativa = window.estimarCotaConsultas([{ alvo: 0, valor: fonte.v, cota: fonte.cota }]);
    return rodapeCatalogo(acao, texto, { ...estimativa, fontes: [fonte] }, secundaria);
  }
  const sourceLine = (i, subtitle, end = "", label = "") =>
    '<div class="source">' +
    mark(i) +
    '<div class="grow"><b>' +
    esc(label || services[i][0]) +
    "</b><small>" +
    esc(subtitle) +
    "</small></div>" +
    end +
    "</div>";
  const navRow = (a, ico, title, sub, more = "") =>
    btn(
      a,
      ico +
        '<span class="grow"><b>' +
        title +
        "</b><small>" +
        sub +
        "</small>" +
        more +
        "</span>" +
        I("right"),
      "menuitem",
    );
  function apoioFichas(fichas) {
    if (!fichas.length) return "";
    if (fichas.length > 1) return "Para " + fichas.length + " fichas";
    const [nome, documento] = people[fichas[0]];
    return "Para " + (!nome || nome === "Sem nome" || nome === "Novo Documento" ? documento : nome);
  }
  const panels = {
    "Filtrar consultas": ["filter", "Catálogo, " + db.length + " consultas"],
    "Adicionar documentos": ["clip", "Pessoas e Empresas"],
    "Consultas escolhidas": ["layers", "Seu Pedido"],
    "Escolher Consultas": ["ticket", "Confirmar pedido"],
    Combinações: ["layers", "Consultas"],
    Histórico: ["clock", "Seu Acervo"],
    "Busca direta": ["lens", "Consultas"],
    "Resultado de exemplo": ["done", "Pedido simulado"],
  };
  let pickType = "",
    restoreScroll = 0;
  const gaveta = EstudioGaveta.criar(d);
  function fragmento(html) {
    const tpl = document.createElement("template");
    tpl.innerHTML = html;
    return tpl.content;
  }
  function drawer(title, body, foot = "", options = {}) {
    const [defaultIcon, context] = panels[title] || ["file", "Consultas"];
    const { symbol = defaultIcon, hint = context, back = "", key = "" } = options;
    remember(key);
    d.dataset.view = key;
    gaveta.abrir({
      titulo: tituloEstudio(fragmento(title).textContent),
      apoio: hint === "Consultas" ? apoioFichas(who) : fragmento(hint).textContent,
      selo: symbol.startsWith("<") ? fragmento(symbol) : symbol,
      corpo: fragmento(back + body + '<div id="announce" class="sr" aria-live="polite"></div>'),
      pe: typeof foot === "string" ? (foot ? fragmento(foot) : null) : foot,
      voltar: trail.length ? goBack : null,
    });
  }
  function recordPreview(j, action) {
    const r = relevantResult(j, sel);
    if (!r) return '<span class="peek emptyPeek">' + I("clock") + "Sem resultado recente</span>";
    return btn(
      "peek:" + j + ":" + action,
      mark(r.i) + peekBody(r),
      "peek",
    );
  }
  function pick(reset = true) {
    if (reset) {
      draft = [...who];
      pickType = "";
      aguardando = null;
    }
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
        icone: "busca", titulo: "Nenhuma Ficha Encontrada", frase: "Veja as fichas disponíveis.",
        botao: btn("resetPeople", "Limpar Filtros", "odBotao"),
      } : {
        icone: "identidade", titulo: "Nenhuma Ficha Ainda", frase: "Use um CPF ou CNPJ para começar.",
        botao: btn("adddoc", "Adicionar por Documento", "odBotao principal"),
      });
    $("matches").insertAdjacentHTML("beforeend", paginacaoEstudio(page, peoplePages));
    $("apply").textContent = draft.length
      ? "Usar " + qty(draft.length, "ficha", "fichas")
      : who.length
        ? "Limpar Seleção"
        : "Selecione uma Ficha";
    $("apply").disabled = !draft.length && !who.length;
    $("announce").textContent = qty(draft.length, "ficha selecionada", "fichas selecionadas");
  }
  function batchPanel() {
    const fromPick = !!$("look");
    const value = ($("look") || $("q")).value;
    if (!fromPick) {
      draft = [...who];
      pickType = "";
      aguardando = null;
    } else restoreQuery = value;
    drawer(
      "Colar documentos",
      '<p>Use um CPF ou CNPJ por linha. Também aceitamos listas separadas por vírgula.</p><textarea rows="7" id="docs" aria-label="Documentos" placeholder="Cole os documentos aqui">' +
        esc(value) +
        '</textarea><div id="error" class="err" role="alert"></div>' +
        notice("info", "Documentos repetidos entram uma vez. Até 50 documentos por pedido."),
      btn("parse", "Conferir lista " + I("next"), "odBotao principal full"),
      {
        symbol: "clip",
        hint: "Pessoas e Empresas",
        back: fromPick ? backBtn("backPick", "Voltar às Fichas") : "",
      },
    );
  }
  function openPast(j, origin, i) {
    if (origin === "draft") restoreQuery = $("look").value;
    restoreScroll = d.open ? d.querySelector(".dbody").scrollTop : 0;
    const persons = j < 0 ? who.filter((x) => saved(x, i).length) : [j],
      one = persons.length === 1 ? persons[0] : null;
    const back =
      origin === "review"
        ? backBtn("backReview", "Voltar à Seleção")
        : origin === "draft"
          ? backBtn("backPick", "Voltar às Fichas")
          : "";
    const cards = persons
      .map(
        (x) =>
          (one === null ? personCard(x) : "") +
          saved(x, i)
            .map((r, n) => {
              return (
                '<section class="resultRow">' +
                sourceLine(r.i, services[r.i][2] + ", " + r.when) +
                "<h3>" +
                esc(r.summary) +
                "</h3>" +
                links(r) +
                "</section>"
              );
            })
            .join(""),
      )
      .join("");
    let foot = btn("close", "Voltar ao Pedido", "odBotao full");
    if (origin === "draft") foot = btn("backPick", "Voltar à Seleção", "odBotao principal full");
    if (origin === "review") foot = btn("backReview", "Voltar à Seleção", "odBotao principal full");
    if (origin === "list" && who.length === 1 && db[i].s === "disponivel" && !spKeys.includes(db[i].k)) {
      const manter = fragmento(btn("reuse:" + i,
        sel.includes(i) ? "Retirar Nova Consulta do Pedido" : "Manter Resultado Salvo", "")).firstElementChild;
      foot = rodapeFonte(i, "repeat:" + i,
        sel.includes(i) ? "Continuar com a Nova Consulta" : "Consultar Novamente", manter);
    }
    drawer(
      one === null ? "Resultados salvos" : esc(people[one][0]),
      notice("clock", "Resultado salvo na ficha. Abrir é grátis.", "paid") + cards,
      foot,
      {
        hint: one === null ? "Histórico" : esc(people[one][1]),
        symbol: one === null ? "clock" : ava(one),
        back: origin === "draft" || origin === "review" ? "" : back,
        key: "past",
      },
    );
  }
  function info(i) {
    const x = db[i],
      available = x.s === "disponivel",
      req = [...new Set([...x.r, ...x.pf])].map((k) => tituloEstudio(fields[k] || k.replaceAll("_", " ")));
    const heading = esc(services[i][0]);
    const source = available ? '<span class="pill">' + I("check") + "Disponível</span>" : "";
    const benefits = [
      "Veja endereços e telefones associados ao CPF ou CNPJ e quando a Quod registrou cada contato.",
      "Encontre as matrículas associadas ao CPF ou CNPJ no estado escolhido. A pesquisa prévia não inclui a certidão do imóvel.",
      "Confira as empresas vinculadas à pessoa ou o quadro de sócios da empresa.",
      "Confira se há títulos protestados e veja as datas dos registros encontrados.",
      "Localize processos em que a pessoa ou empresa aparece no primeiro grau do e-SAJ de São Paulo.",
      "Emita a Certidão Negativa de Débitos Trabalhistas (CNDT) para um CPF ou CNPJ.",
    ];
    const matchesPrevious = who.filter((j) => saved(j, i).length);
    let body =
      '<div class="serviceIntro"><div class="caption"><b>O que você recebe</b>' +
      source +
      '</div><p class="intro">' +
      esc(benefits[x.h] || x.d || x.n) +
      "</p></div>";
    if (!available)
      body += notice(
        "info",
        x.s === "orcamento"
          ? "O valor depende de um orçamento."
          : "Esta consulta está indisponível para sua conta no momento.",
      );
    else if (x.flex)
      body += notice(
        "info",
        "O valor pode mudar conforme os dados da pesquisa. Confira a cotação antes de confirmar.",
      );
    if (matchesPrevious.length)
      body += navRow(
        "past:" + i,
        sign("clock"),
        "Ver Resultado Salvo",
        qty(matchesPrevious.length, "ficha com resultado", "fichas com resultados") + ", Grátis",
      );
    body +=
      '<div data-preview></div><div class="facts">' +
      fact("Fonte", esc(x.org)) +
      fact("Categoria", esc(x.g)) +
      fact("Tipo de Documento", accepted(x)) +
      (req.length ? fact("Pode pedir", esc(req.join(", "))) : "") +
      "</div>";
    let foot = btn("close", "Voltar ao Catálogo", "odBotao full");
    if (available && sel.includes(i)) {
      const retirar = fragmento(btn("fromInfo:" + i, "Retirar do Pedido", "")).firstElementChild;
      foot = rodapeFonte(i, "close", "Manter no Pedido", retirar);
    } else if (available) {
      foot = rodapeFonte(i, "fromInfo:" + i, spKeys.includes(x.k) ? "Informar Dados" : "Adicionar ao Pedido");
    }
    drawer(heading, body, foot, {
      symbol: x.l
        ? mark(i)
        : categoriasEstudio.icone(categoriasEstudio.daFonte(x.k)),
      hint: available ? esc(x.o) : statusText[x.s],
      key: "info",
    });
    previa(i);
  }
  // A Prévia é a tela real de resultado com dados fictícios. É opcional: falha de rede,
  // fonte sem exemplo ou exemplo que não monta a tela da família não impedem o pedido.
  async function previa(i, retry = false) {
    const box = d.querySelector("[data-preview]");
    if (!box) return;
    if (!window.estudioExemplos) {
      const url = document.getElementById("consultasAssets")?.dataset.exemplos;
      if (!url) return box.remove();
      try {
        await import(retry ? url + "&retry=" + Date.now() : url);
      } catch {
        if (!box.isConnected) return;
        box.innerHTML = '<button class="text" type="button">Tentar Carregar a Prévia de Novo</button>';
        box.firstElementChild.onclick = () => {
          box.replaceChildren();
          previa(i, true);
        };
        return;
      }
    }
    if (!box.isConnected) return;
    const tela = telaPrevia(i);
    if (!tela) return box.remove();
    const secao = document.createElement("section");
    secao.className = "previaResultado";
    secao.setAttribute("aria-label", "Prévia do Resultado, Exemplo Fictício");
    secao.innerHTML = '<div class="faixaPrevia">' + I("eye") + "<span>Prévia do Resultado</span><span>Exemplo Fictício</span></div>";
    secao.append(tela);
    // Exemplo não abre PDF, não navega e não pede nada.
    for (const a of secao.querySelectorAll("a")) a.removeAttribute("href");
    for (const b of secao.querySelectorAll("button")) b.disabled = true;
    secao.addEventListener("click", (e) => { e.preventDefault(); e.stopPropagation(); }, true);
    box.replaceWith(secao);
  }
  // Os pedidos da carteira usam o motor normal de Fontes.
  // A rota de cotacao_token é exclusiva dos atalhos de uma fonte específica.
  async function escolherPedido() {
    const { rows, skip } = calc();
    const fichas = [...who], fontes = [...sel];
    if (skip.length || !rows.length || fichas.length > 50 ||
      fontes.some(i => db[i].k === "busca_processual_nacional")) return requisitos();
    const botoes = [...shadow.querySelectorAll('[data-a="review"]')];
    const vigente = () => botoes[0]?.isConnected && !d.open && location.hash === "#consultas";
    if (botoes.some(b => b.getAttribute("aria-busy") === "true")) return;
    botoes.forEach(b => b.setAttribute("aria-busy", "true"));
    try {
      const campos = (i, pf) => pf ? [...db[i].r, ...db[i].pf] : db[i].r;
      const temPf = fichas.some(j => people[j][2] === "PF");
      const extras = new Set(fontes.flatMap(i => campos(i, temPf)));
      if (extras.size) {
        await window.carregarModuloEstudio(document.getElementById("consultasAssets").dataset.campos);
        if (!vigente()) return;
        for (const chave of extras) {
          const campo = CamposConsulta.definicaoDe(chave);
          if (!campo || (campo.controle === "lista" && chave !== "imovel_prefeitura")) return requisitos();
        }
      }
      const docs = fichas.map(j => people[j][3]);
      const previa = await resolve(docs);
      if (!vigente()) return;
      const alvos = [...previa.encontrados, ...previa.nao_encontrados];
      const encontrados = fichas.map(j => ({
        ...alvos.find(a => a.documento === people[j][3]), pessoa_id: people[j][4],
      }));
      if (encontrados.some(a => !a.documento)) throw Error("Confira os documentos selecionados.");
      const processos = fontes.every(i => /process|judicia/i.test(db[i].g + " " + db[i].n));
      const contexto = contextoPedido(fontes.map(i => ({
        chave: db[i].k, nome: processos ? db[i].n : services[i][0], descricao: db[i].org, marca: { logo: db[i].l },
        requisitos: db[i].r, pf: db[i].pf,
        valor: db[i].v == null ? null : db[i].v / 100, minimo: db[i].flex, cota: db[i].cota,
      })), encontrados);
      // Fontes de uma família só abrem a tela dela, a mesma da Prévia.
      const familias = new Set(fontes.flatMap(i => fichas.map(j => familiaDoCatalogo(db[i].k, people[j][2]))));
      const familia = familias.size === 1 ? [...familias][0] : undefined;
      const anteriores = rows.filter(([i, j]) => same(j, i));
      const alvosHtml = fichas.map((j, pos) => `<div class="alvo">
        ${fichas.length > 1 ? "<b>" + esc(people[j][0]) + "</b>" : ""}
        <span class="apoio">${people[j][2] === "PF" ? "CPF" : "CNPJ"} ${esc(people[j][1])}</span>
        <div data-campos="${pos}"></div>
        ${anteriores.filter(([, alvo]) => alvo === j).map(([i]) => {
          const r = same(j, i);
          return `<details><summary>Resultado Salvo de ${esc(services[i][0])}</summary>
            <p>${esc(r.summary)}</p>${links(r)}</details>`;
        }).join("")}</div>`).join("");
      open({
        ...contexto, alvosHtml, familia, pessoaId: fichas.length === 1 ? people[fichas[0]][4] : undefined,
        titulo: processos ? "Processos" : contexto.itens.length === 1 ? contexto.itens[0].nome : "Consultas",
        simbolo: processos ? "processo" : "busca",
        apoio: apoioFichas(fichas),
        nota: anteriores.length ? "Consultas marcadas com resultado salvo serão feitas de novo." : "Você só paga pelas consultas que marcar.",
      });
    } catch (e) {
      if (botoes[0]?.isConnected) toast(e.message, { estado: "falhou" });
    } finally {
      botoes.forEach(b => b.removeAttribute("aria-busy"));
    }
  }

  // Listas especiais e seleção parcial conservam o formulário completo.
  function requisitos() {
    const selecao = calc();
    const { rows, skip, lines, unidades, porEixo } = selecao;
    let body =
      '<div class="summaryLine"><b>' +
      qty(who.length, "ficha", "fichas") +
      "</b>" +
      btn("close", I("edit") + "Editar Pedido") +
      "</div>";
    if (skip.length)
      body += notice(
        "alert",
        skip
          .map(
            ([i, j]) =>
              esc(people[j][0]) +
              ", " +
              esc(services[i][0]) +
              " exige " +
              accepted(db[i]) +
              ". Fora do total.",
          )
          .join("<br>"),
        "warn",
      );

    if (unidades) body += notice("info", "Uso estimado do plano, " +
      Object.entries(porEixo).map(([eixo, n]) => window.unidadesCotaTexto(eixo, n)).join(", "));
    body += who
      .map((j) => {
        const entries = rows.filter((a) => a[1] === j);
        if (!entries.length) return "";
        return (
          '<section class="itemBody">' +
          personCard(j) +
          entries
            .map(([i]) => {
              const r = same(j, i);
              return (
                '<div class="entry">' +
                sourceLine(i, services[i][2], rows.length > 1 ? '<div class="price">' + price(i, lines.get(i + ":" + j)) + "</div>" : "") +
                (r
                  ? btn(
                      "reviewPast:" + j + ":" + i,
                      I("clock") +
                        "Ver Resultado de " +
                        r.when.toLowerCase().replace(/^há /, "") +
                        (r.when.startsWith("Há") ? " atrás" : "") +
                        I("right"),
                      "savedReview",
                    )
                  : "") +
                "</div>"
              );
            })
            .join("") +
          "</section>"
        );
      })
      .join("");
    const repeats = rows.filter(([i, j]) => same(j, i)).length;
    if (repeats)
      body += notice(
        "info",
        repeats === 1
          ? "Uma consulta já tem resultado salvo. Se confirmar, ela será feita de novo."
          : repeats + " consultas já têm resultados salvos. Se confirmar, elas serão feitas de novo.",
      );
    body += '<p id="nextMessage">Confira os requisitos e o valor final na próxima tela.</p>';
    const foot = rodapeCatalogo("confirm", rows.length > 1 ? "Completar as " + rows.length : "Completar em Consultas", {
      ...selecao, fontes: rows.map(([i]) => db[i]),
    });
    drawer("Completar Dados", body, foot, { symbol: "ticket", hint: "Consultas", key: "review" });
  }
  function filterPanel() {
    function select(id, title, arr, value) {
      return (
        '<label for="' +
        id +
        '">' +
        title +
        '</label><select id="' +
        id +
        '">' +
        arr
          .map(
            ([k, t]) =>
              '<option value="' + esc(k) + '" ' + (k == value ? "selected" : "") + ">" + esc(t) + "</option>",
          )
          .join("") +
        "</select>"
      );
    }
    const docs = [
      ["", "Todos"],
      ["PF", "CPF"],
      ["PJ", "CNPJ"],
    ];
    let content =
      '<div class="caption">Tipo de Documento</div><div class="segment odPilulas">' +
      docs.map(([v, t]) => btn("docType:" + v, t, "odPilula", 'aria-pressed="' + (type === v) + '"')).join("") +
      '</div><input type="hidden" id="kind" value="' +
      type +
      '">';
    content +=
      select(
        "group",
        "Categoria",
        groupNames
          .map((g, i) => [
            i,
            i === 1 ? "Todas as categorias" : g + " (" + db.filter((x) => x.g === g).length + ")",
          ])
          .slice(1),
        cat || 1,
      ) +
      select(
        "state",
        "Disponibilidade",
        [
          ["", "Qualquer situação"],
          ["disponivel", "Disponíveis"],
          ["gratis", "Grátis"],
          ...(who.length ? [["saved", "Já consultadas para a seleção"]] : []),
          ["orcamento", "Sob orçamento"],
          ["manutencao", "Em manutenção"],
          ["indisponivel", "Indisponíveis"],
          ["em_breve", "Em breve"],
        ],
        state,
      ) +
      select(
        "scope",
        "Origem",
        [["", "Todas as origens"], ...[...new Set(db.map((x) => x.e))].map((x) => [x, x])],
        scope,
      );
    drawer(
      "Filtrar consultas",
      content,
      btn("applyFilters", "Aplicar Filtros", "odBotao principal full", 'id="applyFilters"') +
        btn("resetFilters", "Limpar Filtros", "text full"),
    );
    const update = () => {
      let n = getList(+$("group").value, $("state").value, $("kind").value, $("scope").value).length;
      $("applyFilters").textContent = n ? "Ver " + qty(n, "consulta", "consultas") : "Nenhum resultado";
      $("applyFilters").disabled = !n;
    };
    for (const id of ["group", "kind", "state", "scope"]) $(id).onchange = update;
    update();
  }
  // O Crédito Completo abre a escolha das bases, em vez de somar itens ao pedido.
  function linhaCompleta() {
    if (!completa) return "";
    const bases = ["credito_score_pf", "serasa", "quod_restritivo_acoes", "protestos"].filter(k => index.has(k) || (k === "credito_score_pf" && index.has("credito_score_pj")));
    return navRow("s:" + index.get(chaveCompleta), categoriasEstudio.icone("credito"), "Crédito Completo",
      bases.map(k => basesCreditoEstudio.nomes[basesCreditoEstudio.base(k)]).join(", "),
      '<div class="brandStack">' + bases.map(k => mark(index.get(k) ?? index.get("credito_score_pj"))).join("") + "</div>");
  }
  function combinations() {
    drawer(
      "Combinações",
      !kits.length && !completa
        ? "<p>Nenhuma combinação disponível no momento.</p>"
        : "<p>Escolha um grupo. Você pode retirar ou incluir consultas antes de confirmar.</p>" +
            linhaCompleta() +
            kits
              .map(([name, k, ids], i) =>
                navRow(
                  "kit:" + i,
                  sign(k),
                  name,
                  ids.map((x) => esc(services[x][0])).join(", "),
                  '<div class="brandStack">' + ids.map(mark).join("") + "</div>",
                ),
              )
              .join(""),
    );
  }
  function resolve(docs) {
    return resolverPessoas(docs.map(documento => ({
      documento, id: people.find(p => p[3] === documento)?.[4],
    })));
  }
  async function parse() {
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
    if (docs.length > 50) {
      $("error").textContent = "Use até 50 documentos por pedido.";
      return;
    }
    const button = d.querySelector('[data-a="parse"]');
    button.disabled = true;
    try {
      const r = await resolve(docs);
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
      pickType = "";
      pick(false);
    } catch (e) {
      if ($("error")) $("error").textContent = e.message;
    } finally {
      button.disabled = false;
    }
  }
  // O formulário completo resolve requisitos adicionais e cadastros ausentes.
  async function finish() {
    const button = d.querySelector('[data-a="confirm"]');
    const message = $("nextMessage");
    button.disabled = true;
    try {
      const docs = [...new Set(calc().rows.map(([, j]) => people[j][3]))];
      if (!docs.length || docs.length > 50) throw Error("Escolha de 1 a 50 fichas compatíveis.");
      const r = await resolve(docs);
      if (!button.isConnected || !d.open) return;
      const query = new URLSearchParams({ fonte: [...new Set(calc().rows.map(([i]) => db[i].k))].join(",") });
      if (r.encontrados.length === docs.length)
        query.set("alvo", r.encontrados.map((x) => x.tipo + ":" + x.id).join(","));
      else if (docs.length === 1 && !r.invalidos.length) query.set("documento", docs[0]);
      else {
        message.textContent =
          "Há documentos fora da carteira. Cadastre-os antes de continuar em lote ou consulte uma ficha por vez.";
        const a = document.createElement("a");
        a.href = "/app/consultas";
        a.target = "_blank";
        a.rel = "noopener";
        a.textContent = "Abrir Cadastro";
        message.append(a);
        return;
      }
      location.assign("/app/consultas?" + query);
    } catch (e) {
      message.textContent = e.message;
    } finally {
      button.disabled = false;
    }
  }
  function links(r) {
    const id = people[r.j][4];
    return (
      '<div class="actions"><a href="' +
      esc(r.url) +
      '">' +
      I("file") +
      "Resultado</a>" +
      (r.proof
        ? '<a target="_blank" rel="noopener" href="' + esc(r.proof) + '">' + I("clip") + "Comprovante</a>"
        : "") +
      (id ? '<a href="#perfil/' + Number(id) + '">' + identidadeEstudio.icone(people[r.j][2]) + "Ficha</a>" : "") +
      "</div>"
    );
  }
  function selectedList() {
    return sel
      .map(
        (i) =>
          '<div class="flex detail">' +
          mark(i) +
          '<div class="grow"><b>' +
          esc(services[i][0]) +
          "</b><small>" +
          esc(services[i][2]) +
          ", " +
          (services[i][5] === "PF" ? "CPF" : services[i][5] === "PJ" ? "CNPJ" : "CPF e CNPJ") +
          "</small></div>" +
          (sel.length > 1 ? price(i) : "") +
          mini("remove:" + i, "x", "Retirar " + esc(services[i][0]), "round") +
          "</div>",
      )
      .join("");
  }
  function chosen() {
    let foot = btn("close", "Voltar ao Catálogo", "odBotao principal full");
    if (sel.length) {
      const selecao = calc();
      const { rows } = selecao;
      const fontes = who.length ? rows.map(([i]) => db[i]) : sel.map(i => db[i]);
      const abrir = rows.length ? "reviewChosen" : "people";
      const acao = !who.length ? "Escolher Ficha" : !rows.length ? "Trocar Pessoa" :
        rows.length > 1 ? "Revisar as " + rows.length : "Revisar Pedido";
      const voltar = fragmento(btn("close", "Voltar ao Catálogo", "")).firstElementChild;
      foot = rodapeCatalogo(abrir, acao, { ...selecao, fontes }, voltar);
    }
    drawer(
      "Consultas escolhidas",
      sel.length
        ? '<p>Valores de referência por ficha compatível.</p><div class="group">' +
            selectedList() +
            "</div>" +
            btn("clear", "Limpar consultas")
        : "<p>Use o botão + ao lado de uma consulta para incluí-la.</p>",
      foot,
      { key: "chosen" },
    );
  }
  function dispatch(a, origem) {
    let [key, v] = a.split(":"),
      i = Number(v);
    switch (key) {
      case "cats":
        filterPanel();
        break;
      case "group":
        clearFilter();
        cat = i;
        renderList();
        break;
      case "applyFilters":
        cat = +$("group").value;
        state = $("state").value;
        type = $("kind").value;
        scope = $("scope").value;
        gaveta.fechar();
        renderList();
        break;
      case "resetFilters":
        $("group").value = "1";
        $("state").value = "";
        $("scope").value = "";
        dispatch("docType:");
        break;
      case "info":
        info(i);
        break;
      case "fromInfo":
        if (!spKeys.includes(db[i].k)) d.close();
        dispatch("s:" + i);
        break;
      case "ficha":
        document.dispatchEvent(new CustomEvent("estudio:ver-ficha", {
          detail: { id: people[i][4], nome: people[i][0], documento: people[i][3], origem },
        }));
        break;
      case "peek":
        openPast(i, a.split(":")[2]);
        break;
      case "past":
        openPast(-1, "list", i);
        break;
      case "reviewPast":
        openPast(i, "review", Number(a.split(":")[2]));
        break;
      case "backReview":
        if (trail.length) {
          goBack();
          break;
        }
        requisitos();
        d.querySelector(".dbody").scrollTop = restoreScroll;
        break;
      case "backPick":
        if (trail.length) {
          goBack();
          break;
        }
        pick(false);
        $("look").value = restoreQuery;
        drawMatches();
        d.querySelector(".dbody").scrollTop = restoreScroll;
        break;
      case "reuse":
        setSelection(sel.filter((k) => k !== i));
        gaveta.fechar();
        break;
      case "repeat":
        if (!sel.includes(i)) setSelection([...sel, i]);
        gaveta.fechar();
        break;

      case "creditoBase": {
        const base = a.split(":")[2];
        const chave = basesCreditoEstudio.fontes[base];
        if (chave) consultarPessoa?.({ pessoaId: i, familia: "credito", fonte: chave });
        break;
      }
      case "s":
        if (!sel.includes(i) && intercept(i)) break;
        // Não marca o que nenhuma ficha escolhida aceita: sobraria marcada ao retirar a outra.
        if (!sel.includes(i) && who.length && !who.some((j) => fits(i, j))) {
          pick();
          aguardando = i;
          $("pickNotice").hidden = false;
          $("pickNotice").innerHTML =
            '<span class="warn">' +
            esc(services[i][0]) +
            ", selecione " +
            (services[i][5] === "PF" ? "uma pessoa com CPF" : "uma empresa com CNPJ") +
            " para este serviço.</span>";
          break;
        }
        setSelection(flip(sel, i));
        break;
      case "p":
        who = flip(who, i);
        if ($("q").value) showSelectedPeople();
        render();
        $("people").querySelector(`[data-a="p:${i}"]`)?.focus({ preventScroll: true });
        break;
      case "catalog":
        clearFilter();
        renderList();
        window.scrollTo(0, 0);
        break;
      case "people":
        pick();
        break;
      case "draft":
        $("look").blur();
        draft = flip(draft, i);
        drawMatches();
        d.querySelector('[data-a="draft:' + i + '"]')?.focus({ preventScroll: true });
        break;
      case "pickType":
        pickType = v;
        searchPeople($("look"));
        d.querySelector(".dbody").scrollTop = 0;
        d.querySelectorAll(".segment button").forEach((b) =>
          b.setAttribute("aria-pressed", b.dataset.a === a),
        );
        drawMatches();
        break;
      case "docType":
        $("kind").value = v;
        d.querySelectorAll(".segment button").forEach((b) =>
          b.setAttribute("aria-pressed", b.dataset.a === a),
        );
        $("kind").onchange();
        break;
      case "apply":
        who = [...draft];
        if (aguardando !== null && !sel.includes(aguardando) && who.some((j) => fits(aguardando, j)))
          sel = [...sel, aguardando];
        aguardando = null;
        showSelectedPeople();
        render();
        gaveta.fechar();
        break;
      case "batch":
      case "adddoc":
        restoreScroll = d.open ? d.querySelector(".dbody").scrollTop : 0;
        batchPanel();
        break;
      case "parse":
        pickType = "";
        parse();
        break;
      case "chosen":
        chosen();
        break;
      case "remove":
        setSelection(sel.filter((x) => x !== i));
        chosen();
        break;
      case "clear":
        setSelection([]);
        gaveta.fechar();
        break;
      case "close":
        gaveta.fechar();
        break;
      case "reviewChosen":
        gaveta.dispensar();
        escolherPedido();
        break;
      case "review":
        escolherPedido();
        break;
      case "confirm":
        finish();
        break;
      case "kits":
        combinations();
        break;
      case "kit":
        setSelection([...new Set([...sel, ...kits[i][2]])]);
        chosen();
        break;
      case "special":
        specialForm(i);
        break;
      case "home":
        location.hash = "consultas";
        break;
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
        break;
      case "retryPeople":
        recentPeople();
        break;
      case "older":
        loadHistory(failedPage);
        break;
      case "proofOnly":
        $("proofOnly").setAttribute("aria-pressed", String($("proofOnly").getAttribute("aria-pressed") !== "true"));
        refreshHistory();
        break;
      case "oldState":
        for (const b of $("archive").querySelectorAll("[data-situacao]")) b.setAttribute("aria-pressed", String(b.dataset.situacao === v));
        refreshHistory();
        break;
      case "resetHistory":
        for (const b of $("archive").querySelectorAll("[data-situacao]")) b.setAttribute("aria-pressed", String(b.dataset.situacao === "tudo"));
        $("findOld").value = "";
        $("oldDays").value = "0";
        $("proofOnly").setAttribute("aria-pressed", "false");
        refreshHistory();
        break;
      case "free":
        state = state === "gratis" ? "" : "gratis";
        renderList();
        break;
      case "back":
        goBack();
        break;
    }
  }
  $("q").onkeydown = (e) => {
    if (e.key === "Enter") {
      let a = matches($("q").value);
      if (a.length === 1) dispatch("p:" + a[0]);
      else dispatch(a.length ? "people" : "adddoc");
    }
  };
  shadow.addEventListener("click", (e) => {
    let b = e.target.closest("[data-a]");
    if (b) {
      dispatch(b.dataset.a, b);
      if (/^(s|draft|p):/.test(b.dataset.a)) pulse(b.dataset.a);
    }
  });
  const trail = [];
  function remember(key) {
    if (!d.open) {
      trail.length = 0;
      return;
    }
    if (d.dataset.view === "chosen" && key === "chosen") {
      trail.length = 0;
      return;
    }
    trail.push({
      nodes: [...d.childNodes],
      view: d.dataset.view,
      y: d.querySelector(".dbody").scrollTop,
      focus: shadow.activeElement,
    });
  }
  function goBack() {
    const old = trail.pop();
    if (!old) {
      gaveta.fechar();
      return;
    }
    d.replaceChildren(...old.nodes);
    animarVolta();
    d.dataset.view = old.view;
    d.querySelector(".dbody").scrollTop = old.y;
    (old.focus?.closest("button,input,select") || $("drawerTitle")).focus({ preventScroll: true });
  }

  d.addEventListener("gaveta:fechada", () => { trail.length = 0; });
  const kitDefs = [
    ["Localizar uma Pessoa", "user", [0, 2]],
    ["Buscar patrimônio", "home", [1, 2]],
    ["Verificar dívidas", "ticket", [3, 7]],
    ["Avaliar um Fornecedor", "building", [9, 3, 5]],
    ["Preparar uma cobrança em SP", "scales", [0, 3, 4]],
    ["Conferir uma Empresa", "folder", [9, 2, 7]],
    ["Checar sanções e débitos trabalhistas", "file", [10, 5]],
    ["Investigar marcas e participações", "layers", [11, 2]],
  ];
  const kitKeys = [...highlights, "certidao_tcu", "inpi_marcas_titular"];
  const kits = kitDefs
    .map(([label, icon, ids]) => [label, icon, ids.map((n) => index.get(kitKeys[n]))])
    .filter(([, , ids]) => ids.every((i) => db[i]?.s === "disponivel"));
  function telaPrevia(i) {
    const x = db[i], exemplo = window.estudioExemplos?.[x.k];
    if (!exemplo) return null;
    if (exemplo.dados) {
      // A primeira ficha escolhida que a fonte aceita; sem nenhuma, o primeiro tipo da fonte.
      const aceitos = x.t.length ? x.t : ["PF"];
      const tipo = who.map((j) => people[j][2]).find((t) => aceitos.includes(t)) || aceitos[0];
      const familia = familiaDoCatalogo(x.k, tipo);
      if (!familia || !window.EstudioTela) return null;
      const conteudo = tipo === "PJ" && exemplo.pj ? exemplo.pj : exemplo.dados;
      // O exemplo traz só o que a fonte respondeu. O envelope de lote concluído vem do catálogo.
      const fonte = { nome: x.n, chave: x.k, executada: x.k, marca: { nome: x.org, logo: x.l }, estado: "recebida",
        texto: "Resposta Recebida", tom: "ok", respondida: true };
      // `previa` avisa a tela para não pedir nada (miniatura, PDF, leitura).
      const dados = { previa: true, final: true, situacao: "Consulta Concluída", tom: "ok", quantidade: "", mensagem: "", orientacao: "",
        fontes: [fonte], ...conteudo, detalhe: { contatos: [], processos: [], certidoes: [], dividas: [], ...conteudo.detalhe,
          resumo: { consultado_em: "2026-12-21T14:30:00Z", sem_resultados: [], falhas: [], inconclusivos: [], tribunais: [],
            ...conteudo.detalhe?.resumo } } };
      const { el } = EstudioTela.montar("resultado:" + familia, dados, EstudioTela.Resultado);
      return el.querySelector(".resultadoFamilia") ? el : null;
    }
    // Formato antigo ({ title, facts, note }) até as entradas serem reescritas.
    const titulo = exemplo.titulo ?? exemplo.title, nota = exemplo.nota ?? exemplo.note;
    const campos = exemplo.campos ?? (exemplo.facts || []).map(([k, v]) => [tituloEstudio(k), v]);
    if (!titulo || !campos.length) return null;
    return fragmento(
      '<article class="cartaoResultado cartaoPrevia"><h3>' + esc(titulo) + "</h3><dl>" +
      campos.map(([k, v]) => "<div><dt>" + esc(k) + "</dt><dd>" + esc(v) + "</dd></div>").join("") +
      "</dl>" + (nota ? "<p>" + I("info") + "<span>" + esc(nota) + "</span></p>" : "") + "</article>",
    ).firstElementChild;
  }

  const zone = "America/Sao_Paulo";
  const dayFormat = new Intl.DateTimeFormat("pt-BR", { timeZone: zone, day: "2-digit", month: "long", year: "numeric" });
  const hourFormat = new Intl.DateTimeFormat("pt-BR", { timeZone: zone, hour: "2-digit", minute: "2-digit" });
  let ultimoHistorico = "";
  let archiveVersion = 0, archiveTimer, archivePage = 1, failedPage = 1, catalogY = 0;
  const situacaoHistorico = () => $("archive").querySelector("[data-situacao][aria-pressed=true]").dataset.situacao;
  function controlesHistorico() {
    $("archive").innerHTML =
      '<div class="odPilulas" role="group" aria-label="Situação">' + situacoesHistorico.map(([chave, nome]) =>
        btn("oldState:" + chave, nome + ' <span class="num"></span>', "odPilula", 'data-situacao="' + chave + '" aria-pressed="' + (chave === "tudo") + '"')).join("") + "</div>" +
      '<div class="archiveControls"><div class="field">' + I("lens") +
      '<input type="search" maxlength="120" id="findOld" aria-label="Buscar por nome, CPF, CNPJ, fonte ou pedido" placeholder="Nome, CPF, CNPJ, Fonte ou Pedido"></div>' +
      '<div class="archiveOptions"><select id="oldDays" aria-label="Período">' +
      '<option value="0">Todo o período</option><option value="1">Hoje</option>' +
      '<option value="7">Últimos 7 dias</option><option value="30">Últimos 30 dias</option><option value="90">Últimos 90 dias</option></select>' +
      btn("proofOnly", I("clip") + "Comprovantes", "", 'id="proofOnly" aria-pressed="false"') +
      '</div></div><div id="recent"></div><div id="archiveEnd" role="status"></div>';
  }
  function historicoPendente() {
    const anteriores = formatos.historico;
    const fim = $("archiveEnd");
    if (!fim.querySelector("od-paginacao")) {
      fim.innerHTML = formatos.paginado
        ? `<div class="es-paginacao" aria-hidden="true">${caixa(156, matchMedia("(pointer:coarse)").matches ? 40 : 30)}</div>`
        : "";
    }
    if (anteriores?.length === 0) return vazioEstudio.espera();
    const dia = `<h2 class="archiveDay" aria-hidden="true">${barra("12em")}</h2>`;
    return repetir(anteriores?.length ?? 25, i => {
      const anterior = anteriores?.[i];
      return (!i || anterior?.dia ? dia : "") + `<div class="historyEntry es-historico" aria-hidden="true">
        <div class="archiveIdentity"><div><b>${barra(152 + i % 3 * 20)}</b><small>${barra(131)}</small></div>${caixa(64, 32)}</div>
        <div class="archiveMeta">${barra(66)}${barra(52)}${barra(96)}</div>
        ${repetir(anterior?.fontes.length ?? 1, j =>
          `<div class="archiveSource"><div class="archiveResult">${caixa(46)}
          <div class="grow"><b>${barra(165)}</b><small>${barra(122)}</small></div></div>
          ${anterior?.fontes[j] ? `<span class="archiveProof">${barra(114)}</span>` : ""}</div>`)}
        ${anterior?.mais ? `<div class="es-mais">${barra(138)}</div>` : ""}
      </div>`;
    });
  }
  function historyPage(active) {
    if ($("main").hidden === active) return;
    if (active) catalogY = window.scrollY;
    $("main").hidden = active;
    $("archive").hidden = !active;
    window.scrollTo(0, active ? 0 : catalogY);
    if (!active) {
      clearTimeout(archiveTimer);
      archiveVersion++;
      return;
    }
    controlesHistorico();
    $("findOld").oninput = () => refreshHistory(320);
    $("oldDays").onchange = () => refreshHistory();
    if (initial) loadHistory(1);
    else refreshHistory();
  }

  function refreshHistory(wait = 0) {
    clearTimeout(archiveTimer);
    archiveVersion++;
    archivePage = 1;
    $("recent").setAttribute("aria-busy", "true");
    archiveTimer = setTimeout(loadHistory, wait);
  }
  async function loadHistory(next = archivePage) {
    if (!shadow.host.isConnected || $("archive").hidden || location.hash !== "#consultas/historico") return;
    const version = ++archiveVersion;
    const q = $("findOld").value.trim();
    const atual = () => version === archiveVersion && !$("archive").hidden;
    async function buscar() {
      if (q && !indexed) {
        const { itens } = await api("/consultas?modo=indice");
        if (!shadow.host.isConnected || version !== archiveVersion) return;
        addSources(itens);
        indexed = true;
      }
      const words = norm(q).split(/\s+/);
      const fontes = q ? db.filter((x, i) => words.every(w => keywords[i].includes(w))).map(x => x.k) : [];
      const params = { q, fontes, dias: Number($("oldDays").value),
        comprovantes: $("proofOnly").getAttribute("aria-pressed") === "true", page: next };
      if (situacaoHistorico() !== "tudo") params.estado = situacaoHistorico();
      if (!indexed) params.indice = true;
      const result = initial || await api("/consultas/historico", params);
      initial = null;
      return { result, params };
    }
    const lista = $("recent");
    try {
      const resposta = await aguardar(lista, buscar(), {
        nome: "Histórico", atual, desenhar: historicoPendente, pronto: value => value,
      });
      if (!resposta || !atual() || !lista.isConnected) return;
      const { result, params } = resposta;
      if (result.indice) addSources(result.indice);
      const pedidos = result.pedidos || [];
      const andamento = pedidos.filter(p => p.estado === "andamento");
      // Os sem resposta entram no dia deles, entre os que já têm resultado.
      const entradas = [...result.itens, ...pedidos.filter(p => p.estado !== "andamento")]
        .sort((a, b) => new Date(b.data || 0) - new Date(a.data || 0));
      if (result.contagens) {
        const total = { ...result.contagens, tudo: Object.values(result.contagens).reduce((a, b) => a + b, 0) };
        for (const [chave] of situacoesHistorico) $("archive").querySelector(`[data-situacao=${chave}] .num`).textContent = total[chave];
      }
      const formato = [];
      let html = andamento.length ? '<div class="odItens" data-em-andamento>' + andamento.map(pedidoHistorico).join("") + "</div>" : "", archiveDay = "";
      for (const entry of entradas) {
        const date = entry.data ? new Date(entry.data) : null;
        const day = date ? dayFormat.format(date) : "Sem data";
        if (entry.fontes) formato.push({
          dia: day !== archiveDay, fontes: entry.fontes.slice(0, 3).map(f => !!f.comprovante), mais: entry.fontes.length > 3,
        });
        if (day !== archiveDay) {
          archiveDay = day;
          const today = day === dayFormat.format(new Date());
          html += '<h2 class="archiveDay">' + (today ? "Hoje, " : "") + day + "</h2>";
        }
        html += entry.fontes ? historyEntry(entry, date) : '<div class="odItens">' + pedidoHistorico(entry) + "</div>";
      }
      formatos.historico = formato;
      formatos.paginado = result.paginas > 1;
      ultimoHistorico = html;
      lista.innerHTML = html;
      if (archivePage !== next) $("archive").scrollIntoView({ block: "start" });
      archivePage = next;
      $("archiveEnd").innerHTML = result.paginas > 1
        ? (html ? "" : "<p>Sem correspondências nesta página.</p>") + paginacaoEstudio(next, result.paginas)
        : html ? "" : vazioEstudio(q || params.dias || params.comprovantes || params.estado ? {
          icone: "busca", titulo: "Nenhuma Consulta Encontrada", frase: "Tente outro nome ou período.",
          botao: btn("resetHistory", "Limpar Filtros", "odBotao"),
        } : {
          icone: "certidoes", titulo: "Nenhum Resultado Salvo Ainda", frase: "Os resultados das suas consultas aparecem aqui.",
          botao: btn("home", "Voltar às Consultas", "odBotao principal"),
        });
    } catch (error) {
      if (version !== archiveVersion || !shadow.host.isConnected || error.name === "AbortError") return;
      failedPage = next;
      lista.innerHTML = ultimoHistorico;
      $("archiveEnd").innerHTML = vazioEstudio({ icone: "falha", titulo: "Não Foi Possível Carregar o Histórico",
        frase: "Confira sua conexão e tente de novo.", botao: btn("older", "Tentar de Novo", "odBotao principal") });
    }
  }

  function pedidoHistorico(p) {
    const doc = p.documento || "";
    const nome = p.alvos > 1 ? p.alvos + " Pessoas e Empresas" : p.nome && p.nome !== doc ? nomeEstudio(p.nome, doc)
      : /^(?:\d{11}|[A-Z0-9]{12}\d{2})$/.test(doc) ? FichaMascaras.formatar("documento", doc) : "Consulta Avulsa";
    const titulo = p.titulo + (p.outras ? " e Mais " + p.outras : "");
    const andando = p.estado === "andamento";
    return '<article class="odItem" data-pedido="' + Number(p.lote) + '">' + categoriasEstudio.icone(categoriasEstudio.daFonte(p.chave || "receita_federal")) +
      '<div class="odItemTexto"><b>' + esc(titulo) + "</b><small>" + esc(nome) + ", " + dataEstudio.quando(p.data) + ", pedido " + Number(p.lote) +
      '</small></div><span class="odChip ' + (andando ? "atencao" : "") + '">' + (andando ? "Em Andamento" : "Sem Resposta") + "</span>" +
      '<a class="odBotao" href="' + esc(p.pedido) + '" aria-label="' + (andando ? "Acompanhar " : "Abrir ") + esc(titulo) + '">' +
      (andando ? "Acompanhar" : "Abrir") + "</a></article>";
  }
  function historyEntry(entry, date) {
    const doc = entry.documento || "";
    const formatted = /^(?:\d{11}|[A-Z0-9]{12}\d{2})$/.test(doc)
      ? (doc.length === 11 ? "CPF " : "CNPJ ") + FichaMascaras.formatar("documento", doc) : "";
    const name = entry.nome && entry.nome !== doc ? nomeEstudio(entry.nome, doc) : formatted ? "Ficha sem nome" : "Consulta avulsa";
    const count = (entry.total > entry.fontes.length ? entry.fontes.length + " de " : "") + qty(entry.total, "fonte", "fontes");
    const time = date ? '<time datetime="' + date.toISOString() + '">' + I("clock") + hourFormat.format(date) + '</time>' : "";
    if (entry.credito_reunido) return historyCredito(entry, name, date);
    const extra = entry.fontes.slice(3);
    const rest = extra.length
      ? '<details class="archiveMore"><summary><span>Ver mais ' + qty(extra.length, "fonte", "fontes") +
        '</span><span>Recolher fontes</span>' + I("down") + '</summary>' + extra.map(r => historySource(r)).join("") + '</details>'
      : "";
    return '<article class="historyEntry"><div class="archiveIdentity"><div><b>' + esc(name) + '</b>' +
      (formatted ? '<small>' + esc(formatted) + '</small>' : "") + '</div>' +
      (entry.ficha ? '<a href="#perfil/' + Number(entry.ficha) + '" target="_blank" rel="noopener" aria-label="Abrir ficha de ' +
        esc(name) + '">' + identidadeEstudio.icone(identidadeEstudio.tipo("", doc)) + 'Ficha</a>' : '') +
      '</div><div class="archiveMeta"><span class="' + (entry.total > 1 ? 'multi' : '') + '">' + I("layers") + count + '</span>' +
      time + '<a href="' + esc(entry.pedido) + '" target="_blank" rel="noopener">Pedido #' + Number(entry.lote) + I("right") + '</a></div>' +
      entry.fontes.slice(0, 3).map((r, i) => historySource(r, i === 0)).join("") + rest + "</article>";
  }
  function historyCredito(entry, name, date) {
    const r = entry.credito_reunido;
    const falhou = r.bases.some(b => b.consultada && !b.respondeu);
    const valor = r.total > 0 ? formatarCentavos(Math.round(r.total * 100))
      : r.quantidade ? qty(r.quantidade, "Registro", "Registros") : falhou ? "Resultado Incompleto" : r.nada ? "Nada Consta" : "Consta";
    const bases = r.bases.map(b => {
      const f = entry.fontes.find(f => basesCreditoEstudio.base(f.chave) === b.chave);
      const resumo = b.consultada ? !b.respondeu ? "Sem Resposta" : [
        b.quantidade == null ? "Resposta Recebida" : qty(b.quantidade, "Registro", "Registros"),
        b.score && "Score " + b.score.valor,
      ].filter(Boolean).join(", ") : "Ainda não consultada";
      const acao = b.consultada ? seloValor(!b.respondeu || b.quantidade > 0 ? "at" : "ok",
        !b.respondeu ? "Sem Resposta" : b.quantidade > 0 ? "Consta" : "Nada Consta")
        : entry.ficha ? btn("creditoBase:" + entry.ficha + ":" + b.chave, "Consultar", "odLink") : "";
      const corpo = basesCreditoEstudio.logo(b.chave) + '<span class="grow"><b>' + esc(b.nome) + '</b><small>' + esc(resumo) + '</small></span>' + acao;
      return f ? '<a class="archiveResult creditoSubitem" href="' + esc(f.detalhes) + '" target="_blank" rel="noopener">' + corpo + '</a>'
        : '<div class="archiveResult creditoSubitem">' + corpo + '</div>';
    }).join("");
    const outros = entry.fontes.filter(f => !basesCreditoEstudio.base(f.chave) || f.chave === "protestos");
    return '<article class="historyEntry historyCredito">' + categoriasEstudio.linha({
      chave: "credito-" + Number(entry.id), desenho: categoriasEstudio.icone("credito"),
      nome: '<b>Crédito Completo</b><small>' + esc(name + (date ? ", " + date.toLocaleDateString("pt-BR") : "")) + '</small>',
      resumo: seloValor(r.nada && !falhou ? "ok" : "at", valor),
      corpo: bases + '<a class="odLink creditoVerResultado" href="#resultado/' + Number(entry.lote) + '">Ver Resultado Completo</a>',
    }) + outros.map(f => historySource(f)).join("") + '</article>';
  }
  function historySource(r, principal = false) {
    const i = index.get(r.chave);
    const title = r.nome_historico || (i === undefined ? tituloEstudio(r.chave.replaceAll("_", " ")) : services[i][0]);
    const brand = i === undefined ? sign("file") : mark(i);
    // O detalhe só aparece quando diz mais do que o selo.
    const dito = r.selo ? [r.selo.numero, r.selo.texto].filter(Boolean).join(" ").toLowerCase() : "";
    const resumo = r.resumo || "Ver Resultado";
    const credito = basesCreditoEstudio.score(r.chave) && r.resumo;
    const selo = credito && r.selo?.estado === "at" ? seloValor("at", resumo) : r.selo ? seloResultado(r.selo) : "";
    const detalhe = credito && r.selo?.estado === "at" ? "" : r.selo && (resumo.toLowerCase().startsWith(dito) || /^(ver resultado|nada consta|(consulta )?(positiv|negativ)[ao])$/i.test(resumo)) ? "" : resumo;
    const classe = principal && r.detalhes ? "archiveResult archivePrimary" : "archiveResult";
    return '<div class="archiveSource"><a class="' + classe + '" href="' + esc(r.detalhes) +
      '" target="_blank" rel="noopener" aria-label="Abrir resultado de ' + esc(title) + '">' + brand +
      '<span class="grow"><b>' + esc(title) + '</b>' + (detalhe ? '<small>' + esc(detalhe) + '</small>' : "") +
      '</span>' + selo + I("right") + '</a>' +
      (r.comprovante ? '<a class="archiveProof" target="_blank" rel="noopener" href="' + esc(r.comprovante) +
        '" aria-label="Comprovante de ' + esc(title) + '">' + I("clip") + 'Comprovante</a>' : "") + '</div>';
  }
  function quick() {
    $("shortcuts").innerHTML =
      "<span>Buscar por</span>" +
      ["Matrícula", "Placa", "Telefone", "Nome"]
        .map((n, i) => btn("special:" + i, I(["home", "car", "phone", "user"][i]) + n))
        .join("");
  }
  function inlineFilters(normal, has) {
    $("filters").innerHTML =
      btn("group:1", "Todas <span>" + db.length + "</span>", "odPilula", 'aria-pressed="' + (normal && cat === 1) + '"') +
      btn("group:0", "Destaques", "odPilula", 'aria-pressed="' + (normal && cat === 0) + '"') +
      '<select id="byGroup" aria-label="Categoria"><option value="1">Categoria</option>' +
      groups
        .map(
          (x, i) =>
            '<option value="' +
            (i + 2) +
            '" ' +
            (cat === i + 2 ? "selected" : "") +
            ">" +
            esc(x) +
            "</option>",
        )
        .join("") +
      "</select>" +
      btn("free", "Grátis", "odPilula", 'aria-pressed="' + (state === "gratis") + '"') +
      btn("cats", I("filter") + "Filtros", "openFilters odBotao", 'aria-label="' + (has ? "Filtros Ativos" : "Filtros") + '"');
    $("byGroup").onchange = (e) => {
      cat = +e.target.value;
      renderList();
    };
  }
  function animarVolta() {
    if (matchMedia("(prefers-reduced-motion: reduce)").matches) return;
    d.querySelector(".dbody").animate(
      [
        { opacity: 0.35, transform: "translateX(-20px)" },
        { opacity: 1, transform: "none" },
      ],
      { duration: 215, easing: "cubic-bezier(.2,.75,.25,1)" },
    );
  }
  function bounce(b) {
    if (b && !matchMedia("(prefers-reduced-motion: reduce)").matches)
      b.animate([{ transform: "scale(.85)" }, { transform: "scale(1.1)" }, { transform: "none" }], 230);
  }
  function pulse(a) {
    bounce(shadow.querySelector('[data-a="' + a + '"] .add,[data-a="' + a + '"] .check'));
  }

  if (!initial) {
    setup();
    if (firstPage) recentPeople(firstPage);
  }
  shadow.addEventListener("click", e => {
    const botao = e.target.closest(".historyCredito .odCatAbre");
    if (botao) categoriasEstudio.abrir(botao.closest(".odCat"), botao.getAttribute("aria-expanded") !== "true");
  });
  const syncHistory = () => historyPage(location.hash === "#consultas/historico");
  shadow.host.addEventListener("estudio:historico", syncHistory);
  shadow.host.addEventListener("estudio:cotas", ({ detail }) => {
    for (const item of detail.itens) {
      const x = db[index.get(item.chave)];
      if (!x) continue;
      x.cota = item.cota;
      x.oferta = item.preco;
      x.v = item.valor == null ? null : Math.round(item.valor * 100);
      x.s = item.estado;
    }
    renderList(true);
    renderTotals();
  });
  syncHistory();
};
