export const base = "/app/investigacao/estudio";
export const esc = texto => String(texto ?? "").replace(/[&<>"']/g, c => ({
  "&": "&amp;", "<": "&lt;", ">": "&gt;", '"': "&quot;", "'": "&#39;",
})[c]);
export const icone = chave => window.iconeEstudio(chave === "alerta" ? "atencao" : chave);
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
// Os motivos da gaveta de Consultas, com os mesmos símbolos.
const motivosConsulta = [["Cobrança de Dívida", "dividas"], ["Localizar Parte de Processo", "localizar"],
  ["Análise de Risco", "integridade"], ["Outro", "papel"]];

// O corpo da etapa Justificar. `aoMudar` recebe o motivo a cada toque ou letra; em Outro, o texto escrito.
export function escolherMotivo(caixa, { motivo = "", pergunta = "Para que é esta consulta?", minimo = 10, motivos = motivosConsulta, aoMudar }) {
  const pronto = motivos.some(([m]) => m === motivo && m !== "Outro");
  caixa.innerHTML = `<h3 id="perguntaMotivo">${esc(pergunta)}</h3>
    <div class="motivosConsulta" role="group" aria-labelledby="perguntaMotivo">${motivos.map(([m, simbolo]) =>
      `<button type="button" class="odOpcao" data-motivo="${esc(m)}" aria-pressed="${pronto ? m === motivo : !!motivo && m === "Outro"}">
        <span class="odOpcaoIcone">${categoriasEstudio.icone(simbolo)}</span><span><b>${esc(m)}</b></span></button>`).join("")}</div>
    <div class="motivoOutro" ${motivo && !pronto ? "" : "hidden"}><label class="rot" for="motivoOutro">Motivo da Consulta</label>
      <textarea id="motivoOutro" class="inp" name="finalidade" rows="2" maxlength="2000" data-finalidade-min="${minimo}"
        placeholder="Explique por que precisa destes dados">${esc(pronto ? "" : motivo)}</textarea></div>`;
  const outro = caixa.querySelector(".motivoOutro"), campo = outro.querySelector("textarea");
  const botoes = [...caixa.querySelectorAll("[data-motivo]")];
  for (const botao of botoes) botao.onclick = () => {
    botoes.forEach(b => b.setAttribute("aria-pressed", String(b === botao)));
    outro.hidden = botao.dataset.motivo !== "Outro";
    if (!outro.hidden) campo.focus();
    aoMudar(outro.hidden ? botao.dataset.motivo : campo.value.trim());
  };
  campo.oninput = () => aoMudar(campo.value.trim());
}

// Quem acabou de responder vê o motivo bater na linha dele.
export const baterMotivo = tela => movimentoEstudio.carimbar(tela.querySelector(".motivoCaso > .odCategoria"));

// O motivo já respondido, numa linha com Trocar.
export function linhaMotivo(motivo, rotulo = "Motivo da Consulta") {
  return `<div class="motivoCaso">${categoriasEstudio.icone("balanca")}<span class="pessoaDados"><span class="apoio">${esc(rotulo)}</span>
    <b class="motivoCurto" title="${esc(motivo)}">${esc(motivo)}</b></span><button type="button" class="odLink acaoFicha" data-trocar-motivo>Trocar</button></div>`;
}

// O consumo vai no selo da plataforma, com as usadas da cota (public/js/consulta-cota.js).
export function seloCota(cota) {
  const c = cota || window.cotaEstudio();
  return window.seloConsumo(c ? { ...c, tipo: "cota" } : { tipo: "cota" });
}

// Quem não sabe o dado pede para a gente achar. O texto diz que é uma busca, não um campo a preencher.
// Conta sem a busca vê o mesmo bloco, com o WhatsApp no lugar.
export const preencher = {
  nome: ["Não Sabe o CPF?", "Achamos CPF e nascimento pelo nome."],
  cpf: ["Só Tem o CPF?", "Achamos nome e nascimento pelo CPF."],
  cnpj: ["Só Tem o CNPJ?", "Achamos a razão social na Receita."],
};
// O que a ficha já tem e o que falta, sempre à vista: [["CPF", true], ["Nome", false]].
export const oQueFalta = dados => `<div class="fbTem" role="group" aria-label="Dados da Ficha">${dados.map(([rotulo, tem]) =>
  `<span class="odChip ${tem ? "ok" : "atencao"}">${window.iconeEstudio(tem ? "check" : "atencao")}${tem ? rotulo : "Falta " + rotulo}</span>`).join("")}</div>`;
export function blocoBusca(tipo, oferta, buscando) {
  const [titulo, apoio] = preencher[tipo];
  const restrita = oferta.estado === "restrita";
  const selo = oferta.receita ? window.seloConsumo({ tipo: "gratis" }, { curto: true }) : restrita ? `<span class="chipR">${window.iconeEstudio("cadeado")}Restrita</span>`
    : oferta.na_cota && Number(oferta.preco) <= 0 ? seloCota() : window.seloConsumo({ tipo: "pago", valor: Number(oferta.preco) || 0 });
  return `<section class="buscaFicha${restrita ? " fechada" : ""}">
    <div class="topoB"><b>${titulo}</b>${selo}<small>${apoio}</small></div>
    ${restrita ? `<a class="agir zap" href="${esc(oferta.pedir_acesso_url)}" target="_blank" rel="noopener" aria-label="Pedir Acesso pelo WhatsApp">${window.iconeWhatsapp}<span>Pedir Acesso<i> pelo WhatsApp</i></span></a>`
      : `<button type="button" class="agir" data-atalho ${buscando ? "disabled" : ""}>${buscando ? '<span class="gira" aria-hidden="true"></span>' : icone("consultar")}<span>${buscando ? "Buscando Agora" : "Encontrar Dados"}</span></button>`}
  </section>`;
}

export const chaveUnica = () => crypto.randomUUID?.() || Date.now().toString(36) + "-" + Math.random().toString(36).slice(2, 14);
export const dataBr = valor => /^\d{4}-\d{2}-\d{2}/.test(valor || "") ? valor.slice(0, 10).split("-").reverse().join("/") : valor || "";
export function idade(valor) {
  const [d, m, a] = dataBr(valor).split("/").map(Number);
  if (!a) return "";
  const hoje = new Date();
  const anos = hoje.getFullYear() - a - (hoje.getMonth() + 1 < m || (hoje.getMonth() + 1 === m && hoje.getDate() < d) ? 1 : 0);
  return anos > 0 && anos < 130 ? anos + " anos" : "";
}

// As pessoas que a busca pelo nome devolveu. `data-escolher` traz a posição de quem foi tocado.
export function listaCandidatos(cand) {
  return `<p class="rot topo">${cand.length === 1 ? "1 Pessoa com Este Nome. É Ela?" : cand.length + " Pessoas com Este Nome. Qual É?"}</p>
    <div class="dados lista">${cand.map((c, i) => `<div class="cand">${identidadeEstudio.letras(c.nome, c.tipo_pessoa)}
      <span class="tx"><b title="${esc(nome(c.nome))}">${esc(nome(c.nome))}</b><small class="num">CPF ${esc(c.documento_formatado || formatar({ tipo: "cpf", valor: c.documento }))}</small>
      ${c.nascimento ? `<small class="num">${esc([dataBr(c.nascimento), idade(c.nascimento)].filter(Boolean).join(", "))}</small>` : ""}</span>
      <button type="button" class="odBotao" data-escolher="${i}" aria-label="Escolher ${esc(nome(c.nome))}, CPF ${esc(c.documento_formatado || formatar({ tipo: "cpf", valor: c.documento }))}">Escolher</button></div>`).join("")}</div>`;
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
// Só o campo do topo encolhe a gaveta, para o botão ficar acima do teclado. Nos campos do meio o iPhone
// já rola até eles sozinho, e os dois ajustes juntos deixavam a gaveta presa pela metade.
let tecladoEspera;
function ajustarAltura(evento) {
  const area = window.visualViewport;
  const painel = window.EstudioGaveta?.el;
  if (!area || !painel?.open || !painel.querySelector(".alvoTela")) return;
  const campo = document.activeElement;
  if (!painel.contains(campo) || !campo.matches("#alvoValor, #alvoTexto")) {
    painel.classList.remove("alvoCompacto");
    painel.style.removeProperty("--altura-alvo");
    painel.style.removeProperty("--teclado-alvo");
    return;
  }
  painel.classList.toggle("alvoCompacto", area.height <= 440);
  painel.style.setProperty("--altura-alvo", area.height + "px");
  painel.style.setProperty("--teclado-alvo", Math.max(0, innerHeight - area.height - area.offsetTop) + "px");
  if (evento?.type === "resize") campo.scrollIntoView({ block: "nearest" });
}
// O toque que tira o foco termina antes de a gaveta mudar de tamanho.
function conferirAltura() {
  clearTimeout(tecladoEspera);
  tecladoEspera = setTimeout(ajustarAltura, 150);
}
document.addEventListener("focusin", conferirAltura);
document.addEventListener("focusout", conferirAltura);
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
    g.el.querySelector(".selo").innerHTML = categoriasEstudio.icone(arte);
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
  const id = Number(location.hash.match(/^#caso\/(\d+)/)?.[1]);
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
    pedir("/caso/" + caso.id).then(dados => {
      if (atual() && caso === estado.caso) {
        caso.nome = dados.nome;
        g.apoio(apoio());
        if (!destino.querySelector("input")) mostrar();
      }
    }).catch(() => {}); // O ID do caso continua visível se o nome estiver indisponível.
  }
}
