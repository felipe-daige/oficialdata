import {
  aviso, base, blocoBusca, chaveUnica, dataBr, esc, icone, listaCandidatos, montar, nome, oQueFalta, pedir, permitirDesfazer,
} from "./estudio-alvo-ui.js";
import { casoDoAlvo, painelCaso, rota } from "./estudio-alvo-guardar.js";

// Ficha só com o nome. Enquanto falta o CPF nada mais pode ser consultado, então a Identidade vem
// primeiro. Confirmado o CPF, ela vira a ficha da pessoa. A mesma área serve à gaveta e à página.
export const seloSemCpf = () => window.seloResultado({ estado: "at", texto: "Sem CPF" });
const mascara = valor => valor.replace(/\D/g, "").slice(0, 11)
  .replace(/^(\d{3})(\d)/, "$1.$2").replace(/^(\d{3}\.\d{3})(\d)/, "$1.$2").replace(/^(\d{3}\.\d{3}\.\d{3})(\d)/, "$1-$2");
const mascaraData = valor => valor.replace(/\D/g, "").slice(0, 8).replace(/^(\d{2})(\d)/, "$1/$2").replace(/^(\d{2}\/\d{2})(\d)/, "$1/$2");
const etiquetas = ficha => `${seloSemCpf()}${ficha.caso_id
  ? `<a class="fnCaso" href="${base}#resumo/${Number(ficha.caso_id)}">${icone("folder")}<span>${esc(nome(ficha.caso_nome) || "Caso " + ficha.caso_id)}</span></a>` : ""}`;
const faltas = () => `<div class="dados fnFaltas">${categoriasEstudio.ordem.filter(c => c !== "identidade").map(c =>
  `<div class="dado">${categoriasEstudio.icone(c)}<b>${categoriasEstudio.titulo(c)}</b><span class="chipR">${window.iconeEstudio("cadeado")}Falta o CPF</span></div>`).join("")}</div>`;

// A busca pelo nome e o CPF digitado. `aoEscolha` avisa quando há pessoas para escolher.
function identidade(raiz, ficha, { vigente, pronta, recarregar, aoEscolha = () => {} }) {
  const e = { buscando: false, gravando: false, erro: "", cand: null, token: null, cpf: "",
    // O nascimento digitado ao criar já vem preenchido.
    nasc: /^\d{2}\/\d{2}\/\d{4}$/.test(ficha.apelido || "") ? ficha.apelido : "" };
  const nenhuma = () => {
    e.cand = null;
    pintar();
  };
  function pintar(foco) {
    const oferta = ficha.busca;
    const podeBuscar = oferta?.disponivel || oferta?.estado === "restrita";
    raiz.innerHTML = e.cand ? listaCandidatos(e.cand) + '<p class="apoio nota">Ao escolher, o CPF e o nascimento entram na ficha.</p>'
      : `${oQueFalta([["Nome", true], ["CPF", false], ["Nascimento", !!e.nasc]])}${podeBuscar ? blocoBusca("nome", oferta, e.buscando) : ""}
        <form class="fnCpf" novalidate><b>${podeBuscar ? "Já Sabe o CPF?" : "Informe o CPF"}</b>
          <div><label>CPF<input class="inp" id="fnCpf" inputmode="numeric" autocomplete="off" maxlength="14" placeholder="000.000.000-00" value="${esc(e.cpf)}"></label>
          <label>Nascimento, se souber<input class="inp" id="fnNasc" inputmode="numeric" autocomplete="off" maxlength="10" placeholder="dd/mm/aaaa" value="${esc(e.nasc)}"></label>
          <button class="odBotao">Confirmar</button></div></form>`;
    if (e.erro) raiz.insertAdjacentHTML("beforeend", aviso(e.erro));
    raiz.querySelectorAll("button, input").forEach(c => c.disabled ||= e.buscando || e.gravando);
    aoEscolha(e.cand && !e.gravando ? nenhuma : null, !!e.cand);
    if (foco) raiz.querySelector(foco)?.focus({ preventScroll: true });
  }
  async function confirmar(cpf, token) {
    if (e.gravando) return;
    e.gravando = true;
    e.erro = "";
    let foco = "#fnCpf";
    pintar();
    try {
      const pessoa = await pedir(`${rota}/${ficha.id}/cpf`, { cpf, ...(token ? { selecao_token: token } : e.nasc && { nascimento: e.nasc }) });
      window.estudioAcervo?.alvos?.alterou();
      document.dispatchEvent(new CustomEvent("estudio:outros-alvos", { detail: { casos: [pessoa.caso_id].filter(Boolean) } }));
      window.avisoEstudio?.(pessoa.criada ? "CPF Confirmado" : "Este CPF já tinha ficha. As duas viraram uma.");
      if (vigente()) pronta(pessoa);
    } catch (erro) {
      e.erro = erro.message;
      if (erro.campos?.nascimento) foco = "#fnNasc";
    }
    e.gravando = false;
    if (vigente()) pintar(e.erro && !e.cand ? foco : "");
  }
  async function buscar() {
    e.buscando = true;
    e.erro = "";
    pintar();
    try {
      const r = await pedir("/app/consultas/alvos/descobrir-nome", {
        nome: ficha.valor, finalidade: ficha.finalidade, preco_confirmado: Number(ficha.busca.preco), idempotencia: chaveUnica(),
      });
      if (Number(r.preco) > 0) window.consumoEstudio?.recarregar?.();
      const todos = r.candidatos || [];
      // O nascimento separa os homônimos.
      const nasc = e.nasc;
      const iguais = nasc ? todos.filter(c => dataBr(c.nascimento) === nasc) : [];
      const achados = iguais.length ? iguais : todos;
      e.token = r.selecao_token;
      e.cand = achados.length ? achados : null;
      if (!e.cand) e.erro = "A busca não achou ninguém com este nome exato. Digite o CPF, se souber.";
    } catch (erro) {
      // O preço mudou desde a abertura: nada foi cobrado, e o botão volta com o preço novo.
      if (erro.campos?.preco_confirmado && vigente()) return recarregar();
      e.erro = erro.message;
    }
    e.buscando = false;
    if (vigente()) pintar();
  }
  raiz.oninput = ({ target }) => {
    if (target.id === "fnCpf") e.cpf = target.value = mascara(target.value);
    if (target.id === "fnNasc") e.nasc = target.value = mascaraData(target.value);
  };
  raiz.onsubmit = evento => {
    evento.preventDefault();
    if (e.cpf.length === 14) return confirmar(e.cpf);
    e.erro = "Digite os 11 números do CPF.";
    pintar("#fnCpf");
  };
  raiz.onclick = ({ target }) => {
    const botao = target.closest("button");
    if (!botao) return;
    if ("atalho" in botao.dataset) buscar();
    else if (botao.dataset.escolher) confirmar(e.cand[Number(botao.dataset.escolher)].documento, e.token);
  };
  pintar();
}

const abrirPessoa = pessoa => {
  if (location.pathname !== base) return location.assign(base + "#perfil/" + Number(pessoa.id));
  document.dispatchEvent(new CustomEvent("estudio:ver-ficha", {
    detail: { id: pessoa.id, nome: nome(pessoa.nome), documento: pessoa.documento, casoId: pessoa.caso_id },
  }));
};

// Com `aoConfirmar`, a pessoa volta a quem abriu assim que o CPF chega.
export function abrirFichaNome(alvo, { origem, caso, voltar, aoConfirmar } = {}) {
  const ui = montar({ titulo: nome(alvo.valor), apoio: "Ficha", arte: "identidade", origem, voltar });
  const pronta = aoConfirmar ? pessoa => {
    ui.g.dispensar();
    aoConfirmar(pessoa);
  } : abrirPessoa;
  ui.g.el.querySelector(".selo").innerHTML = identidadeEstudio.letras(alvo.valor, "PF");
  ui.corpo.innerHTML = window.esqueletoEstudio?.naGaveta("Ficha") || "";
  const completa = document.createElement("button");
  completa.type = "button";
  completa.textContent = "Ficha Completa";
  completa.onclick = () => {
    window.EstudioGaveta.fechar();
    location.href = base + "#nome/" + Number(alvo.id);
  };
  const rodape = () => ui.pe("Completar Ficha", null, completa);
  rodape();
  async function carregar() {
    try {
      const ficha = await pedir(`${rota}/${Number(alvo.id)}`);
      if (!ui.vigente()) return;
      if (ficha.pessoa_id) return location.assign(base + "#perfil/" + Number(ficha.pessoa_id));
      ui.corpo.innerHTML = `<div class="alvoUnica fichaNome"><div class="fnEtiquetas">${etiquetas(ficha)}
          ${alvo.desfazer ? '<button type="button" class="alvoLink" data-desfazer>Desfazer</button>' : ""}</div>
        <h3>Identidade</h3><div data-identidade></div>
        <div data-resto><h3>Falta Consultar</h3>${faltas()}<h3>Caso</h3><div data-caso></div></div></div>`;
      if (alvo.desfazer) permitirDesfazer(ui, alvo, rota, () => {
        window.estudioAcervo?.alvos?.alterou();
        document.dispatchEvent(new CustomEvent("estudio:outros-alvos", { detail: { casos: [ficha.caso_id].filter(Boolean) } }));
      }, "A ficha foi retirada das suas Pessoas.");
      painelCaso(ui, ficha, ui.$("[data-caso]"), { caso: !alvo.criado && caso ? caso : casoDoAlvo(ficha), reabrir: novo => abrirFichaNome(novo, { voltar, aoConfirmar }) });
      ui.g.apoio("Ficha");
      identidade(ui.$("[data-identidade]"), ficha, {
        vigente: ui.vigente, pronta, recarregar: carregar,
        aoEscolha(nenhuma, escolhendo) {
          ui.$("[data-resto]").hidden = escolhendo;
          if (escolhendo) ui.pe("Nenhuma Destas", nenhuma && (async () => nenhuma()));
          else rodape();
        },
      });
    } catch (erro) {
      if (!ui.vigente()) return;
      ui.corpo.replaceChildren();
      ui.erro(erro.message);
      ui.pe("Tentar de Novo", carregar);
    }
  }
  carregar();
  return ui;
}

// A mesma aparência da ficha pronta, sem as abas que só existem depois do CPF.
export async function paginaFichaNome(area, id, atual) {
  const { barra, caixa, aguardar } = window.esqueletoEstudio;
  const molde = (ficha, avatar, titulo, selo) => `<div id="pfV4" class="fnPagina${ficha ? "" : " es-ficha"}"><div class="vMain">
    <div class="pfCabecalho"><article class="vHero"><div class="vFlex">
      <span class="vAvatar odAvatar grande" data-avatar="PF" aria-hidden="true">${avatar}</span>
      <div class="pfIdentity"><div class="pfName"><h1>${titulo}</h1></div><div class="fnEtiquetas">${selo}</div></div>
      <div class="pfActions"><button type="button" class="odBotao principal" disabled>${icone("plus")}Completar Ficha</button></div></div></article></div>
    <div class="fnMesa"><section class="pfCartao"><header><h2>Identidade</h2></header>
      <div class="alvoTela"><div class="alvoUnica fichaNome" data-identidade>${ficha ? "" : caixa("100%", 96, 16) + caixa("100%", 106, 16)}</div></div></section>
    <section class="pfCartao"><header><h2>Falta Consultar</h2></header><div class="alvoTela"><div class="alvoUnica fichaNome">${faltas()}</div></div></section></div></div></div>`;
  const carregar = () => aguardar(area, pedir(`${rota}/${Number(id)}`), {
    nome: "Ficha", atual, desenhar: () => molde(null, "", barra("10em"), caixa(92, 28, 8)),
    pronto(ficha) {
      if (ficha.pessoa_id) return location.replace("#perfil/" + Number(ficha.pessoa_id));
      area.innerHTML = molde(ficha, esc(identidadeEstudio.iniciais(ficha.valor, "PF")), esc(nome(ficha.valor)), etiquetas(ficha));
      const raiz = area.querySelector("[data-identidade]");
      const nota = document.createElement("button");
      nota.type = "button";
      nota.className = "odBotao fnNenhuma";
      nota.textContent = "Nenhuma Destas";
      identidade(raiz, ficha, {
        vigente: () => atual() && raiz.isConnected, recarregar: carregar,
        pronta: pessoa => location.replace("#perfil/" + Number(pessoa.id)),
        aoEscolha(nenhuma, escolhendo) {
          if (!escolhendo) return;
          nota.onclick = nenhuma;
          nota.disabled = !nenhuma;
          raiz.append(nota);
        },
      });
    },
    erro(erro) {
      const sumiu = erro.status === 404;
      area.innerHTML = window.vazioEstudio({ icone: "falha", titulo: sumiu ? "Ficha Não Encontrada" : "Não Foi Possível Carregar",
        frase: sumiu ? "Ela pode ter sido retirada das suas Pessoas." : erro.message,
        botao: sumiu ? '<a class="odBotao principal" href="#pessoas">Ver Pessoas</a>' : '<button type="button" class="odBotao principal" data-retry>Tentar de Novo</button>' });
      area.querySelector("[data-retry]")?.addEventListener("click", carregar);
    },
  });
  return carregar();
}
