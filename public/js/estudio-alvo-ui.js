import { ilustracoes } from "./estudio-alvo-ilustracoes.js";

export const base = "/app/investigacao/estudio";
export const esc = texto => String(texto ?? "").replace(/[&<>"']/g, c => ({
  "&": "&amp;", "<": "&lt;", ">": "&gt;", '"': "&quot;", "'": "&#39;",
})[c]);
export const icone = chave => window.iconeEstudio(chave, {
  carro: "M3 17V9l3-5h12l3 5v8zM3 10h18M6 14h2m8 0h2M5 17v3m14-3v3",
  escudo: "M12 2 4 6v6q0 7 8 10 8-3 8-10V6ZM9 12l2 2 4-4",
  certo: "M21 12a9 9 0 1 1-18 0 9 9 0 0 1 18 0ZM8 12l3 3 5-6",
  alerta: "M12 3 2 21h20ZM12 10v4m0 3v.1",
  colar: "M9 2h6v4H9zM16 4h2a2 2 0 0 1 2 2v14a2 2 0 0 1-2 2H6a2 2 0 0 1-2-2V6a2 2 0 0 1 2-2h2",
  balanca: "M12 3v18M7 21h10M3 7h18M6 7l-3 7a3 3 0 0 0 6 0Zm12 0-3 7a3 3 0 0 0 6 0Z",
});
export const tipos = {
  cpf: ["Pessoa", "000.000.000-00", "identidade", "CPF"],
  cnpj: ["Empresa", "00.000.000/0000-00", "empresa", "CNPJ"],
  placa: ["Veículo", "ABC1D23", "carro", "Placa"],
  telefone: ["Telefone", "(11) 90000-0000", "telefone", "Telefone"],
  email: ["E-mail", "nome@empresa.com", "email", "E-mail"],
  processo: ["Processo", "Número CNJ", "processo", "CNJ"],
  imovel: ["Imóvel", "Matrícula e cartório", "home", "Matrícula"],
  nome: ["Nome", "Nome completo", "pessoa", "Nome"],
};
export const nome = (valor, tipo) => window.nomeEstudio(valor, tipo);
export const iniciais = valor => nome(valor).split(/\s+/).slice(0, 2).map(p => p[0]).join("").toUpperCase();
export const reais = globalThis.moedaEstudio.formatarReais;

export function formatar({ tipo, valor }) {
  switch (tipo) {
    case "cpf": return valor.replace(/^(\d{3})(\d{3})(\d{3})(\d{2})$/, "$1.$2.$3-$4");
    case "cnpj": return valor.replace(/^(.{2})(.{3})(.{3})(.{4})(\d{2})$/, "$1.$2.$3/$4-$5");
    case "telefone": return valor.replace(/^(\d\d)(\d{4,5})(\d{4})$/, "($1) $2-$3");
    case "processo": return valor.replace(/^(\d{7})(\d\d)(\d{4})(\d)(\d\d)(\d{4})$/, "$1-$2.$3.$4.$5.$6");
    case "placa": return valor.replace(/^([A-Z]{3})(\d{4})$/, "$1-$2");
    case "imovel": return `${valor.valor}, ${valor.cartorio}º RI de ${valor.municipio}, ${valor.uf}`;
    case "nome": return nome(valor);
    default: return valor;
  }
}

export async function pedir(caminho, dados, metodo = dados ? "POST" : "GET") {
  const url = caminho.startsWith("/app/") ? caminho : base + caminho;
  const resposta = await fetch(url, {
    method: metodo, cache: "no-store",
    headers: {
      Accept: "application/json", "Content-Type": "application/json",
      "X-CSRF-TOKEN": document.querySelector('meta[name="csrf-token"]').content,
    },
    body: dados ? JSON.stringify(dados) : undefined,
  });
  if (resposta.status === 204) return;
  const json = await resposta.json().catch(() => null);
  if (!resposta.ok || resposta.redirected || !json || json.success === false) {
    const doServidor = Object.values(json?.errors || {}).flat()[0] || json?.mensagem || json?.message || json?.erro || json?.error;
    // No limite de pedidos, só o texto genérico do framework é trocado.
    const limite = resposta.status === 429 && (!doServidor || doServidor === "Too Many Attempts.");
    const erro = Error(limite ? "Muitos pedidos seguidos. Espere um minuto e tente de novo." : doServidor || "Não foi possível concluir. Confira a conexão e tente novamente.");
    erro.status = resposta.status;
    erro.codigo = json?.codigo;
    erro.campos = json?.errors;
    erro.preco = json?.preco;
    erro.fontes = json?.fontes_barradas;
    throw erro;
  }
  return json;
}

// A busca no seletor não sincroniza o acervo nem consulta provedores.
export async function pessoas(q) {
  const dados = await pedir("/lista?" + new URLSearchParams({ modo: "seletor", q, page: 1 }));
  return dados.pessoas || [];
}
export const encontrar = (lista, valor) => lista.find(
  p => String(p.documento || "").replace(/[.\s/-]/g, "").toUpperCase() === valor,
);
export function passosAcompanhamento(ui, etapa) {
  const passos = ["Adicionar", "Escolher", "Pronto"];
  const lista = document.createElement("ol");
  lista.className = "monPassos";
  lista.setAttribute("aria-label", "Etapas do Acompanhamento");
  lista.innerHTML = passos.map((passo, i) => `<li ${i === etapa ? 'aria-current="step"' : i < etapa ? 'data-feito' : ''}>${passo}</li>`).join("");
  ui.g.el.querySelector(".corpo").before(lista);
}

export function abrirFicha(id) {
  window.EstudioGaveta.fechar();
  location.href = base + "#perfil/" + Number(id);
}

export function aviso(texto, classe = "problema") {
  return `<div class="alvoAviso ${classe}" role="${classe === "problema" ? "alert" : "status"}">${icone(classe === "sucesso" ? "certo" : "alerta")}<span>${esc(texto)}</span></div>`;
}

// No celular o teclado pode redimensionar só a área visível. A página
// continua bloqueada atrás do diálogo, e apenas o corpo da gaveta rola.
function ajustarAltura(evento) {
  const area = window.visualViewport;
  const painel = window.EstudioGaveta?.el;
  if (!area || !painel?.open || !painel.querySelector(".alvoTela")) return;
  painel.classList.toggle("alvoCompacto", area.height <= 440);
  painel.style.setProperty("--altura-alvo", area.height + "px");
  painel.style.setProperty("--teclado-alvo", Math.max(0, innerHeight - area.height - area.offsetTop) + "px");
  if (evento?.type === "resize" && painel.contains(document.activeElement) && document.activeElement.matches("input,textarea"))
    document.activeElement.scrollIntoView({ block: "nearest" });
}
window.visualViewport?.addEventListener("resize", ajustarAltura);
window.visualViewport?.addEventListener("scroll", ajustarAltura);

export function montar({ titulo, apoio, arte = "cpf", voltar, origem, gaveta }) {
  const g = gaveta || window.EstudioGaveta;
  const tela = document.createElement("div");
  tela.className = "alvoTela";
  const corpo = document.createElement("div");
  corpo.className = "alvoCampos";
  const erros = document.createElement("div");
  erros.className = "alvoErros";
  tela.append(corpo, erros);
  const vigente = () => tela.isConnected && g.el.open && !g.el.classList.contains("sai");
  const $ = seletor => tela.querySelector(seletor);
  function cabecalho(titulo, arte, apoio) {
    g.el.querySelector("h2").textContent = titulo;
    const selo = g.el.querySelector(".selo");
    const simples = ["placa", "telefone", "email", "nome", "imovel"].includes(arte);
    selo.classList.toggle("seloAlvo", simples);
    selo.innerHTML = simples ? icone(tipos[arte][2]) : ilustracoes[arte] || icone(arte);
    g.apoio(apoio);
  }
  function erro(mensagem) {
    erros.innerHTML = mensagem ? aviso(mensagem) : "";
    if (mensagem) erros.scrollIntoView({ block: "nearest" });
  }
  // Só o clique executa a ação. Trava inclusive os campos que participaram
  // do orçamento e não devolve a resposta a uma tela que já foi substituída.
  async function executar(acao, gatilho) {
    if (!vigente() || tela.inert) return;
    erro();
    tela.inert = true;
    gatilho.disabled = true;
    gatilho.setAttribute("aria-busy", "true");
    try {
      await acao(gatilho);
    } catch (e) {
      if (vigente()) erro(e.message);
    } finally {
      tela.inert = false;
      gatilho.removeAttribute("aria-busy");
      gatilho.disabled = gatilho.getAttribute("aria-disabled") === "true";
    }
  }
  function pe(texto, acao, secundario) {
    if (!texto) return g.pe(null);
    const btn = document.createElement("button");
    btn.type = "button";
    btn.className = "alvoPrincipal";
    btn.textContent = texto;
    btn.disabled = !acao;
    if (acao) btn.onclick = () => executar(acao, btn);
    if (secundario) {
      const acoes = document.createElement("div");
      acoes.className = "alvoAcoes";
      secundario.className = "alvoSecundario";
      acoes.append(secundario, btn);
      g.pe(acoes);
    } else g.pe(btn);
    return btn;
  }
  g.abrir({ tamanho: "medio", titulo, apoio, corpo: tela, voltar, origem });
  cabecalho(titulo, arte, apoio);
  ajustarAltura();
  g.el.querySelector("h2").setAttribute("aria-live", "polite");
  return { g, tela, corpo, $, vigente, pe, erro, cabecalho, executar };
}

export function permitirDesfazer(ui, r, rota, aoDesfazer, mensagem) {
  const desfazer = ui.$("[data-desfazer]");
  const limite = Number(r.desfazer?.split(".")[0]) * 1000 - Date.now();
  if (!r.desfazer || limite <= 0) return desfazer.remove();
  const prazo = setTimeout(() => desfazer.remove(), Math.min(limite || 900000, 900000));
  ui.g.el.addEventListener("gaveta:fechada", () => clearTimeout(prazo), { once: true });
  desfazer.onclick = () => ui.executar(async () => {
    try {
      await pedir(rota + "/" + r.id, { desfazer: r.desfazer }, "DELETE");
    } catch (e) {
      if ([422, 409].includes(e.status)) desfazer.remove();
      throw e;
    }
    aoDesfazer();
    if (!ui.vigente()) return;
    const fim = montar({ titulo: "Cadastro Desfeito", arte: r.tipo });
    fim.corpo.innerHTML = aviso(mensagem, "sucesso");
    fim.pe("Fechar", fim.g.fechar);
  }, desfazer);
}

export function casoAtual() {
  const id = Number(location.hash.match(/^#(?:caso|resumo)\/(\d+)/)?.[1]);
  if (!id) return null;
  const elemento = document.querySelector(`[data-caso-atual="${id}"]`);
  return { id, nome: elemento?.dataset.casoNome };
}

// Publicar apenas os dados da ficha, sem repassar a assinatura de Desfazer.
export function avisarInclusao(pessoa, caso, criada) {
  document.dispatchEvent(new CustomEvent("estudio:alvo-adicionado", {
    detail: { pessoa, caso, criada, ligada: !!caso },
  }));
}

export function avisarLote(lote, caso) {
  window.estudioAcervo?.alvos?.alterou();
  for (const grupo of ["novos", "existentes"]) {
    for (const { id, valor, nome } of lote[grupo]) {
      if (caso || grupo === "novos") avisarInclusao({ id, documento: valor, nome }, caso, grupo === "novos");
    }
  }
}

export function usarNoRelatorio(ui, aoUsar, alvo) {
  return ui.pe("Usar no Relatório", () => {
    ui.g.dispensar();
    aoUsar(alvo);
  });
}

export function seletorCaso(ui, estado, destino, aoTrocar) {
  const { g, vigente } = ui;
  const apoio = () => estado.caso ? "Caso " + (nome(estado.caso.nome) || estado.caso.id) : "";
  const atual = () => vigente() && destino.isConnected;
  function mostrar() {
    const rotulo = apoio();
    g.apoio(rotulo);
    destino.innerHTML = `<div class="alvoCaso">${icone("folder")}<span>${rotulo
      ? `Entra no <strong>${esc(rotulo)}</strong>` : "Sem Caso"}</span>
      <button type="button" class="alvoLink">${rotulo ? "Trocar" : "Escolher Caso"}</button></div>`;
    destino.querySelector("button").onclick = selecionar;
  }
  function selecionar() {
    destino.innerHTML = `<div class="alvoOpcoes">
      <label>Escolher Caso<input class="alvoInput" type="search" placeholder="Buscar caso" autocomplete="off"></label>
      <div class="alvoLista" aria-live="polite"></div>
      <button type="button" class="alvoLink">Cancelar</button></div>`;
    const campo = destino.querySelector("input");
    const lista = destino.querySelector(".alvoLista");
    destino.querySelector("button").onclick = mostrar;
    campo.focus();
    let timer, vez = 0;
    async function buscar(seq, page = 1) {
      try {
        const params = new URLSearchParams({ modo: "casos", q: campo.value.trim(), page });
        const { casos, paginas } = await pedir("/lista?" + params);
        if (!atual() || !campo.isConnected || seq !== vez) return;
        const opcoes = [null, ...casos];
        lista.innerHTML = opcoes.map((c, i) => `<button type="button" data-caso="${i}">${icone("folder")}
          ${esc(c ? nome(c.nome) : "Sem Caso")}${c?.id === estado.caso?.id ? icone("check") : ""}</button>`).join("");
        if (page > 1) lista.innerHTML += '<button type="button" data-pagina="-1">Anteriores</button>';
        if (page < paginas) lista.innerHTML += '<button type="button" data-pagina="1">Próximos</button>';
        lista.onclick = e => {
          const botao = e.target.closest("button");
          if (!botao) return;
          if (botao.dataset.pagina) return buscar(++vez, page + Number(botao.dataset.pagina));
          estado.caso = opcoes[botao.dataset.caso];
          mostrar();
          aoTrocar?.();
        };
      } catch (e) {
        if (atual() && seq === vez) lista.innerHTML = aviso(e.message);
      }
    }
    campo.oninput = () => {
      clearTimeout(timer);
      lista.textContent = "Buscando…";
      const seq = ++vez;
      timer = setTimeout(() => buscar(seq), 200);
    };
    buscar(++vez);
  }
  mostrar();
  if (estado.caso && !estado.caso.nome) {
    const caso = estado.caso;
    pedir("/resumo/" + caso.id).then(dados => {
      if (atual() && caso === estado.caso) {
        caso.nome = dados.nome;
        g.apoio(apoio());
        if (!destino.querySelector("input")) mostrar();
      }
    }).catch(() => {}); // O ID do caso continua visível se o resumo estiver indisponível.
  }
}
