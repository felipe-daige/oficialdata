// Checagem de Empresa no Estúdio: a gaveta de Relatórios e a tela do lote.
// O preço, a cobrança e o lote são do KYC de empresa (/app/consultas/kyc-empresa).
import { reconhecer } from "./estudio-alvo.js";
import { esc, icone, montar, pedir } from "./estudio-alvo-ui.js";
import { planilha } from "./estudio-adicionar-lote.js";

const KYC = "/app/consultas/kyc-empresa";
const PARTES = ["dividas", "cobrancas", "trabalhista", "processos"];
const MAXIMO = 1000;
// Nomes buscados na Receita só para as linhas à vista: a prévia grátis tem limite por minuto.
const VISIVEIS = 6;
const caminhos = {
  checagem: "M20 13c0 5-3.5 7.5-7.66 8.95a1 1 0 0 1-.67-.01C7.5 20.5 4 18 4 13V6a1 1 0 0 1 1-1c2 0 4.5-1.2 6.24-2.72a1.17 1.17 0 0 1 1.52 0C14.51 3.81 17 5 19 5a1 1 0 0 1 1 1zM9 12l2 2 4-4",
  cadastro: "M6 22V4a2 2 0 0 1 2-2h8a2 2 0 0 1 2 2v18ZM6 12H4a2 2 0 0 0-2 2v6a2 2 0 0 0 2 2h2M18 9h2a2 2 0 0 1 2 2v9a2 2 0 0 1-2 2h-2M10 6h4M10 10h4M10 14h4",
  dividas: "M3 22h18M6 18v-7M10 18v-7M14 18v-7M18 18v-7M12 2l8 5H4Z",
  cobrancas: "M4 2v20l2-1 2 1 2-1 2 1 2-1 2 1 2-1 2 1V2l-2 1-2-1-2 1-2-1-2 1-2-1-2 1ZM16 8h-6a2 2 0 1 0 0 4h4a2 2 0 1 1 0 4H8M12 17.5v-11",
  trabalhista: "M16 20V4a2 2 0 0 0-2-2h-4a2 2 0 0 0-2 2v16M4 6h16a2 2 0 0 1 2 2v10a2 2 0 0 1-2 2H4a2 2 0 0 1-2-2V8a2 2 0 0 1 2-2",
  processos: "m16 16 3-8 3 8c-.87.65-1.92 1-3 1s-2.13-.35-3-1ZM2 16l3-8 3 8c-.87.65-1.92 1-3 1s-2.13-.35-3-1ZM7 21h10M12 3v18M3 7h2c2 0 5-1 7-2 2 1 5 2 7 2h2",
  planilha: "M15 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V7ZM14 2v4a2 2 0 0 0 2 2h4M8 13h2M14 13h2M8 17h2M14 17h2",
};
const svg = chave => `<svg viewBox="0 0 24 24" aria-hidden="true"><path d="${caminhos[chave]}"/></svg>`;
const inclui = tribunais => [
  ["cadastro", "Cadastro na Receita Federal"],
  ["dividas", "Dívida Ativa da União"],
  ["cobrancas", "Cobranças e Negativações"],
  ["trabalhista", "Débito Trabalhista"],
  ["processos", "Processos em " + tribunais + " Tribunais"],
];
const cnpjFormatado = valor => valor.replace(/^(.{2})(.{3})(.{3})(.{4})(\d{2})$/, "$1.$2.$3/$4-$5");
const plural = (n, um, varios) => n + " " + (n === 1 ? um : varios);

// CNPJs de um texto colado, digitado ou de planilha. Palavra sem número (o nome ao lado) fica de fora;
// o que tem número e não é CNPJ volta para o campo, para corrigir.
function extrair(texto) {
  const validos = [], invalidos = [];
  for (const parte of texto.split(/[\r\n;,\t ]+/)) {
    if (!/\d/.test(parte)) continue;
    const item = reconhecer(parte);
    if (item.tipo === "cnpj") validos.push(item.valor);
    else invalidos.push(parte);
  }
  return { validos, invalidos };
}

function abrirChecagem(origem) {
  const ui = montar({ titulo: "Checagem de Empresa", apoio: "Relatório Pronto", arte: "cnpj", origem });
  const selo = ui.g.el.querySelector(".selo");
  selo.classList.add("seloAlvo");
  selo.innerHTML = svg("checagem");
  ui.corpo.classList.add("chkGaveta");
  ui.corpo.innerHTML = `
    <div class="chkFaixa">${icone("clock")}<span><strong>Pronto em Até 5 Minutos ou o Valor Volta</strong>
      <span>O que faltar sai como Não Consultado</span></span></div>
    <div class="chkGrupo">
      <label class="chkRotulo" for="chkCnpj">Um CNPJ ou Uma Lista</label>
      <div class="chkEntrada">
        <span class="chkCampo">${icone("busca")}<input id="chkCnpj" type="text" autocomplete="off" spellcheck="false"
          placeholder="Cole ou digite os CNPJs" aria-describedby="chkReconhecidas"></span>
        <button type="button" class="chkMini cheio" data-colar>Colar</button>
        <button type="button" class="chkMini" data-planilha>Planilha</button>
        <input type="file" accept=".csv,.txt,text/csv,text/plain" hidden data-arquivo>
      </div>
      <p class="chkReconhecidas" id="chkReconhecidas" role="status"></p>
      <ul class="chkEmpresas" aria-label="Empresas da Checagem"></ul>
      <p class="chkMais" hidden></p>
      <p class="chkForaDoAr" role="status" hidden></p>
    </div>
    <div class="chkGrupo">
      <p class="chkRotulo">O Que Checar</p>
      <ul class="chkInclui">${inclui(origem.dataset.tribunais || 38).map(([chave, rotulo]) =>
        `<li><span class="relIco cinza">${svg(chave)}</span><span>${rotulo}</span></li>`).join("")}</ul>
    </div>`;
  const campo = ui.$("#chkCnpj");
  const lista = ui.$(".chkEmpresas");
  const empresas = new Map();
  const botao = document.createElement("button");
  botao.type = "button";
  botao.className = "alvoPrincipal";
  let cotacao = null, valida = false, pedido = 0, espera, tabId;

  function rodape(impedimento) {
    const n = empresas.size;
    if (!valida && !impedimento && n) impedimento = "Calculando o Valor";
    botao.disabled = false;
    ui.g.pe(window.rodapePedidoEstudio({
      botao, acao: "Checar " + plural(n, "Empresa", "Empresas"), quantidade: n ? 1 : 0,
      // Enquanto recalcula, a estimativa pelo último preço por CNPJ; o botão só libera com o valor novo.
      custo: cotacao ? Math.round((valida ? cotacao.total : cotacao.por_cnpj * n) * 100) : undefined, prazo: "Até 5 Min",
      impedimento: n ? impedimento : "Cole ao Menos um CNPJ",
    }));
    botao.onclick = () => ui.executar(confirmar, botao);
  }

  async function cotar() {
    const meu = ++pedido;
    valida = false;
    ui.$(".chkForaDoAr").hidden = true;
    if (!empresas.size) return rodape();
    rodape("Calculando o Valor");
    try {
      const r = await pedir(KYC + "/cotar", { cnpjs: [...empresas.keys()].join("\n"), partes: PARTES });
      if (meu !== pedido || !ui.vigente()) return;
      cotacao = r;
      valida = true;
      // Um pedido por valor mostrado: o segundo clique acha o mesmo lote no servidor.
      tabId = crypto.randomUUID();
      const fora = [...r.indisponiveis, ...r.parciais];
      ui.$(".chkForaDoAr").hidden = !fora.length;
      ui.$(".chkForaDoAr").textContent = fora.length ? "Fora do ar agora, sem cobrança: " + fora.join(", ") + "." : "";
      rodape();
    } catch (e) {
      if (meu !== pedido || !ui.vigente()) return;
      ui.erro(e.message);
      rodape("Confira a Lista");
    }
  }

  async function confirmar() {
    try {
      const r = await pedir(KYC + "/executar", {
        cnpjs: [...empresas.keys()].join("\n"), partes: PARTES, tab_id: tabId, total_confirmado: cotacao.total,
      });
      location.href = r.redirect_url;
    } catch (e) {
      // O valor mudou desde a cotação: mostra o novo antes de cobrar.
      if (e.campos?.cotacao) cotar();
      throw e;
    }
  }

  async function nomear() {
    const faltam = [...empresas].slice(0, VISIVEIS).filter(([, e]) => e.nome === undefined);
    for (const [cnpj, empresa] of faltam) {
      empresa.nome = null;
      try {
        const r = await pedir("/alvos/previa", { valor: cnpj });
        const nome = r.existente?.nome || r.empresa?.razao_social || "";
        empresa.nome = window.tituloEstudio ? window.tituloEstudio(nome) : nome;
      } catch {
        empresa.nome = false;
      }
      if (!ui.vigente()) return;
      desenhar();
    }
  }

  function desenhar() {
    const itens = [...empresas];
    lista.innerHTML = itens.slice(0, VISIVEIS).map(([cnpj, { nome }]) => `<li>
      <span class="relIco cinza">${svg("cadastro")}</span>
      <span class="chkQuem"><span class="chkNome" title="${esc(nome || "")}">${esc(nome ||
        (nome === "" ? "Não Achada na Receita" : nome === false ? "Nome Confirmado ao Checar" : "Buscando o Nome"))}</span>
        <span class="rot">${cnpjFormatado(cnpj)}</span></span>
      <button type="button" class="chkTirar" data-tirar="${cnpj}" aria-label="Tirar ${cnpjFormatado(cnpj)} da Lista">${icone("cross")}</button>
    </li>`).join("");
    const mais = ui.$(".chkMais");
    mais.hidden = itens.length <= VISIVEIS;
    mais.textContent = "E Mais " + plural(itens.length - VISIVEIS, "Empresa", "Empresas");
    const vistos = itens.slice(0, VISIVEIS).map(([, e]) => e.nome);
    const achados = vistos.filter(Boolean).length;
    const texto = ui.$(".chkReconhecidas");
    texto.classList.toggle("ok", itens.length > 0 && achados === itens.length);
    texto.innerHTML = !itens.length ? "" : achados === itens.length
      ? icone("check") + plural(achados, "CNPJ Reconhecido", "CNPJs Reconhecidos") + " pela Receita Federal"
      : plural(itens.length, "CNPJ na Lista", "CNPJs na Lista");
  }

  function adicionar(texto) {
    ui.erro();
    const { validos, invalidos } = extrair(texto);
    let cheio = false;
    for (const cnpj of validos) {
      if (empresas.size >= MAXIMO && !empresas.has(cnpj)) cheio = true;
      else if (!empresas.has(cnpj)) empresas.set(cnpj, {});
    }
    campo.value = invalidos.join(" ");
    if (invalidos.length) {
      ui.erro("Confira " + invalidos.slice(0, 3).join(", ") + (invalidos.length > 3 ? " e mais " + (invalidos.length - 3) : "")
        + ". Só entra CNPJ completo, com os dois dígitos finais.");
    } else if (cheio) ui.erro("São no máximo " + MAXIMO + " CNPJs por vez. Divida a lista.");
    if (validos.length) mudou();
  }

  function mudou() {
    desenhar();
    nomear();
    clearTimeout(espera);
    espera = setTimeout(cotar, 250);
    rodape("Calculando o Valor");
  }

  campo.addEventListener("paste", e => {
    const texto = e.clipboardData?.getData("text") || "";
    if (!/[\r\n;,\t]/.test(texto.trim()) && extrair(texto).validos.length !== 1) return;
    e.preventDefault();
    adicionar(campo.value + " " + texto);
  });
  campo.addEventListener("keydown", e => {
    if (e.key === "Enter" && campo.value.trim()) {
      e.preventDefault();
      adicionar(campo.value);
    }
  });
  // Digitado, entra quando o CNPJ fecha os 14 caracteres.
  campo.addEventListener("input", () => {
    const { validos, invalidos } = extrair(campo.value);
    if (validos.length && !invalidos.length) adicionar(campo.value);
  });
  ui.$("[data-colar]").onclick = async () => {
    try {
      adicionar(await navigator.clipboard.readText());
    } catch {
      ui.erro("O navegador não liberou a área de transferência. Cole no campo com Ctrl+V.");
      campo.focus();
    }
  };
  const arquivo = ui.$("[data-arquivo]");
  ui.$("[data-planilha]").onclick = () => arquivo.click();
  arquivo.onchange = async () => {
    const file = arquivo.files[0];
    arquivo.value = "";
    if (!file) return;
    try {
      if (!/\.(csv|txt)$/i.test(file.name)) throw Error("Escolha um arquivo CSV ou TXT.");
      const bytes = await file.arrayBuffer();
      let texto = new TextDecoder().decode(bytes);
      if (texto.includes("\uFFFD")) texto = new TextDecoder("windows-1252").decode(bytes);
      if (!ui.vigente()) return;
      texto = /\.csv$/i.test(file.name) ? planilha(texto) : texto;
      if (!extrair(texto).validos.length) throw Error("Nenhum CNPJ no arquivo. Escolha outra lista.");
      adicionar(texto);
    } catch (e) {
      if (ui.vigente()) ui.erro(e.message);
    }
  };
  lista.addEventListener("click", e => {
    const tirar = e.target.closest("[data-tirar]");
    if (!tirar) return;
    const posicao = [...lista.querySelectorAll("[data-tirar]")].indexOf(tirar);
    empresas.delete(tirar.dataset.tirar);
    mudou();
    const botoes = lista.querySelectorAll("[data-tirar]");
    (botoes[Math.min(posicao, botoes.length - 1)] || campo).focus();
  });
  rodape();
  campo.focus();
}

function prepararRelatorios() {
  document.addEventListener("click", e => {
    const gatilho = e.target.closest("[data-checagem]");
    if (!gatilho || e.ctrlKey || e.metaKey || e.shiftKey || e.button) return;
    e.preventDefault();
    abrirChecagem(gatilho);
  });
  // A tela antiga do KYC e o atalho de Consultas chegam aqui com a gaveta aberta.
  if (location.hash === "#checagem" && document.querySelector("[data-checagem]")) {
    history.replaceState(null, "", location.pathname + location.search);
    abrirChecagem(document.querySelector("[data-checagem]"));
  }
}

function prepararLote(conteudo) {
  let relogio;
  const atual = () => document.querySelector(".chkConteudo");

  async function atualizar(url) {
    clearTimeout(relogio);
    try {
      const r = await fetch(url, { headers: { Accept: "text/html" }, cache: "no-store" });
      const novo = r.ok && new DOMParser().parseFromString(await r.text(), "text/html").querySelector(".chkConteudo");
      if (!novo) return;
      const antigo = atual();
      const rolagem = antigo.querySelector(".chkLista")?.scrollTop;
      const foco = document.activeElement?.closest("[data-empresa]")?.dataset.empresa;
      const aviso = antigo.querySelector(".chkAviso");
      novo.querySelector(".chkAviso").replaceWith(aviso);
      antigo.replaceWith(novo);
      window.prepararPainelEstudio?.(novo);
      const listaNova = novo.querySelector(".chkLista");
      if (listaNova && rolagem) listaNova.scrollTop = rolagem;
      if (foco) novo.querySelector(`[data-empresa="${CSS.escape(foco)}"]`)?.focus({ preventScroll: true });
    } finally {
      agendar();
    }
  }
  function agendar() {
    clearTimeout(relogio);
    if (Number(atual().dataset.checando) > 0) relogio = setTimeout(() => atualizar(location.href), 6000);
  }

  async function baixar(link) {
    if (link.getAttribute("aria-busy")) return;
    const aviso = atual().querySelector(".chkAviso");
    link.setAttribute("aria-busy", "true");
    try {
      for (;;) {
        const r = await fetch(link.href, { cache: "no-store" });
        if (r.status === 202) {
          aviso.hidden = false;
          aviso.textContent = "O laudo está sendo montado. Ele baixa sozinho quando ficar pronto e também fica em Documentos.";
          await pronto(atual().dataset.situacao);
          continue;
        }
        if (!r.ok) throw Error("Não foi possível baixar o laudo. Tente de novo em instantes.");
        const nome = /filename="?([^";]+)"?/.exec(r.headers.get("Content-Disposition") || "")?.[1] || "laudo.pdf";
        const a = Object.assign(document.createElement("a"), { href: URL.createObjectURL(await r.blob()), download: nome });
        document.body.append(a);
        a.click();
        a.remove();
        setTimeout(() => URL.revokeObjectURL(a.href), 30000);
        aviso.hidden = true;
        return;
      }
    } catch (e) {
      aviso.hidden = false;
      aviso.textContent = e.message;
    } finally {
      link.removeAttribute("aria-busy");
    }
  }
  async function pronto(url) {
    for (;;) {
      await new Promise(fim => setTimeout(fim, 4000));
      const r = await fetch(url, { headers: { Accept: "application/json" }, cache: "no-store" }).then(x => x.json());
      if (r.status === "pronto") return;
      if (r.status !== "gerando") throw Error("A montagem do laudo parou. Tente de novo.");
    }
  }

  document.addEventListener("click", e => {
    if (e.ctrlKey || e.metaKey || e.shiftKey || e.button) return;
    const item = e.target.closest(".chkItem");
    const laudo = e.target.closest("[data-laudo]");
    if (item) {
      e.preventDefault();
      history.replaceState(null, "", item.href);
      atualizar(item.href).then(() => {
        if (matchMedia("(max-width: 900px)").matches) atual().querySelector(".chkDetalhe")?.scrollIntoView({ block: "start" });
      });
    } else if (laudo) {
      e.preventDefault();
      baixar(laudo);
    }
  });
  agendar();
}

const lote = document.querySelector(".chkConteudo");
if (lote) prepararLote(lote);
else prepararRelatorios();
