"use strict";
window.estudioConsultas = function ({
  api,
  icon,
  paths,
  esc,
  toast,
  root,
}) {
  paths.car = "M3 17V9l3-5h12l3 5v8zM3 10h18M6 14h2m8 0h2M5 17v3m14-3v3";
  function icone(chave) {
    const modelo = document.createElement("template");
    modelo.innerHTML = icon(chave);
    return modelo.content.firstElementChild;
  }
  const gaveta = window.EstudioGaveta;
  const acompanhar = window.estudioLotes(gaveta, icone);
  // Mesma chave usada por consulta-especifica.js para recuperar um envio incerto.
  const pending =
    "consulta-alvos:" +
    document.body.dataset.account +
    ":" +
    document.body.dataset.account +
    ":pedido-especifico";
  async function request(url, data) {
    const r = await fetch(url, {
      method: data ? "POST" : "GET",
      cache: "no-store",
      headers: {
        Accept: "application/json",
        "Content-Type": "application/json",
        "X-CSRF-TOKEN": document.querySelector('meta[name="csrf-token"]').content,
      },
      body: data ? JSON.stringify(data) : undefined,
    });
    const json = await r.json();
    if (json.pedido_recusado_sem_execucao && sessionStorage.getItem(pending) === data?.cotacao_token)
      sessionStorage.removeItem(pending);
    if (!r.ok || r.redirected || json.success === false) {
      const erro = Error(
        Object.values(json.errors || {}).flat()[0] ||
          json.message ||
          json.error ||
          "Não foi possível concluir o pedido.",
      );
      erro.validacao = r.status === 422;
      throw erro;
    }
    return json;
  }
  // Só as leituras desta tela compartilham requisições. Pedido e cotação usam request.
  const reads = new Map();
  function read(path, params) {
    const key = path + JSON.stringify(params || {});
    if (!reads.has(key)) reads.set(key, api(path, params).finally(() => reads.delete(key)));
    return reads.get(key);
  }
  async function show(main) {
    main.innerHTML = '<div class="blank sub" role="status">Carregando consultas…</div>';
    await window.carregarModuloEstudio(document.getElementById("consultasAssets").dataset.catalogo);
    if (!main.isConnected) return;
    main.replaceChildren();
    const shadow = main.attachShadow({ mode: "open" });
    const template = document.querySelector("#catalogTemplate");
    shadow.append(template.content.cloneNode(true));
    shadow.querySelector(".surface").classList.toggle("dark", document.body.classList.contains("dark"));
    const history = location.hash === "#consultas/historico";
    const box = shadow.querySelector(history ? "#archive" : "#list");
    async function load() {
      box.setAttribute("aria-busy", "true");
      if (history) {
        shadow.querySelector("#main").hidden = true;
        box.hidden = false;
      }
      box.textContent = history ? "Buscando consultas…" : "Carregando consultas…";
      try {
        const firstPage = history ? null : read("/consultas/fichas").then((value) => ({ value }), (error) => ({ error }));
        const response = await (history ? read("/consultas/historico", { indice: true }) : read("/consultas?modo=lista"));
        const initial = history ? response : null;
        const data = history ? { itens: [] } : response;
        if (!main.isConnected) return;
        if (history) shadow.querySelector("#main").hidden = false;
        window.estudioCatalogo({ shadow, data, initial, firstPage, api: read, request, open, toast });
        if (!history) main.dataset.catalogoPronto = "1";
      } catch (e) {
        if (!main.isConnected || e.name === "AbortError") return;
        box.innerHTML = '<div class="empty" role="alert"><p></p><button class="text">Tentar novamente</button></div>';
        box.querySelector("p").textContent = e.message;
        box.querySelector("button").onclick = load;
      } finally {
        box.removeAttribute("aria-busy");
      }
    }
    await load();
  }
  let direct, loading, openVersion = 0;
  async function open(k) {
    const workspace = root.querySelector("#workspace");
    const turn = ++openVersion;
    if (!direct) {
      const assets = document.getElementById("atalhosConsultas");
      if (!loading) {
        const styles = assets.content.querySelector("link").cloneNode();
        const ready = new Promise((resolve, reject) => {
          styles.onload = resolve;
          styles.onerror = reject;
        });
        document.head.append(styles);
        loading = Promise.all([window.carregarModuloEstudio(assets.dataset.script), ready]).then(([module]) =>
          module.criarAtalhos({ api: read, icone, esc, toast, gaveta, acompanhar, root, pending, request }),
        ).catch((error) => {
          styles.remove();
          loading = null;
          throw error;
        });
      }
      try {
        direct = await loading;
      } catch {
        if (workspace?.isConnected && turn === openVersion) toast("Não foi possível abrir a consulta. Tente novamente.");
        return;
      }
    }
    if (workspace?.isConnected && turn === openVersion) return direct(k);
  }
  // Buscas mistas aceitam nomes, números parciais e CNPJ alfanumérico.
  document.addEventListener(
    "input",
    (e) => {
      const el = e.target;
      if (
        e.isComposing ||
        !el.matches(
          "#caseSearch,#search,#findPerson,#target,#pfFind,#originFind,#leadFind,input[aria-label='Buscar no quadro']",
        )
      )
        return;
      const v = el.value,
        raw = v.replace(/[.\s/-]/g, "");
      if (!/^\d{4,14}$/.test(raw) && !(/^[A-Za-z0-9]{12}\d{2}$/.test(raw) && !v.includes(" "))) return;
      if (!root.contains(el) && ![11, 14].includes(raw.length)) return;
      if (el.id === "caseSearch" && raw.length < 11) return;
      const next = FichaMascaras.formatar("documento", v);
      if (next.replace(/[.\s/-]/g, "") !== raw.toUpperCase()) return;
      const n = v.slice(0, el.selectionStart).replace(/[.\s/-]/g, "").length;
      if (next !== v) {
        el.value = next;
        let pos = 0,
          left = n;
        while (left && pos < next.length) if (/[a-z0-9]/i.test(next[pos++])) left--;
        el.setSelectionRange(pos, pos);
      }
    },
    true,
  );
  return { show, open };
};
