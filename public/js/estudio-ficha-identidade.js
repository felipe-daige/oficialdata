import { aviso, blocoBusca, chaveUnica, dataBr, esc, escolherMotivo, icone, pedir } from "./estudio-alvo-ui.js";

// A ficha criada só com o CPF pede o nome e o nascimento antes de tudo. A busca preenche os campos e a
// pessoa confere antes de salvar. Sem a busca aberta para a conta, digitar vem primeiro.
const mascaraData = valor => valor.replace(/\D/g, "").slice(0, 8).replace(/^(\d{2})(\d)/, "$1/$2").replace(/^(\d{2}\/\d{2})(\d)/, "$1/$2");
const textos = { "nome,nascimento": "Nome e Nascimento", nome: "Nome", nascimento: "Nascimento" };

function motivoUsado() {
  try {
    const m = JSON.parse(document.getElementById("motivo-atalhos-dados")?.textContent || "{}");
    return m.usado || m.ultimo || "";
  } catch {
    return "";
  }
}

export async function completarBasico(raiz, { id, documento, falta, consultar, aoSalvar }) {
  const rota = `/alvos/${Number(id)}/identidade`;
  const minimo = Number(document.querySelector('meta[name="finalidade-min"]')?.content) || 10;
  const e = { nome: "", nasc: "", motivo: motivoUsado(), etapa: "", busca: null, buscando: false, gravando: false, achou: false, erro: "" };
  async function carregar() {
    const r = await pedir(rota);
    // A ficha pode já mostrar o dado por uma consulta que o cadastro ainda não tem.
    falta = falta.filter(k => r.falta.includes(k));
    e.busca = r.busca;
  }
  try {
    await carregar();
  } catch {
    // Sem a oferta, digitar continua valendo.
  }
  if (!raiz.isConnected || !falta.length) return;
  raiz.hidden = false;
  raiz.className = "alvoTela fbCaixa";

  function pintar(foco) {
    if (!raiz.isConnected) return;
    if (e.etapa === "motivo") {
      raiz.innerHTML = '<div class="alvoUnica"><div data-motivos></div><div class="fbAcoes"><button type="button" class="odBotao" data-cancelar>Voltar</button><button type="button" class="odBotao principal" data-seguir>Continuar</button></div></div>';
      const seguir = raiz.querySelector("[data-seguir]");
      const conferir = () => { seguir.disabled = e.motivo.trim().length < minimo; };
      escolherMotivo(raiz.querySelector("[data-motivos]"), { motivo: e.motivo, minimo, aoMudar: m => { e.motivo = m; conferir(); } });
      conferir();
      return;
    }
    const aberta = e.busca?.disponivel, bloco = !e.achou && (aberta || e.busca?.estado === "restrita") ? blocoBusca("cpf", e.busca, e.buscando) : "";
    const campo = (chave, rotulo, extra) => falta.includes(chave) ? `<label class="${chave}">${rotulo}<input class="inp" autocomplete="off" ${extra}></label>` : "";
    raiz.innerHTML = `<div class="alvoUnica fichaNome"><h3>Comece por Aqui</h3>
      <p class="apoio">${e.achou ? "Confira e salve na ficha." : falta.length > 1 ? "Com nome e nascimento, mais consultas funcionam." : "Com este dado, mais consultas funcionam."}</p>
      ${aberta ? bloco : ""}
      <form class="fnCpf fnBasico" novalidate><b>${e.achou ? icone("check") + "Encontrado" : aberta ? "Ou Digite" : "Preencha " + textos[falta.join()]}</b>
        <div>${campo("nome", "Nome Completo", `id="fbNome" maxlength="120" autocapitalize="words" placeholder="Nome e sobrenome" value="${esc(e.nome)}"`)}
        ${campo("nascimento", "Nascimento", `id="fbNasc" inputmode="numeric" maxlength="10" placeholder="dd/mm/aaaa" value="${esc(e.nasc)}"`)}
        <button class="odBotao${aberta && !e.achou ? "" : " principal"}">${e.gravando ? "Salvando" : "Salvar"}</button></div></form>
      ${aberta ? "" : bloco}${e.erro ? aviso(e.erro) : ""}</div>`;
    raiz.querySelectorAll("button, input").forEach(c => c.disabled ||= e.buscando || e.gravando);
    if (foco) raiz.querySelector(foco)?.focus({ preventScroll: true });
  }
  async function buscar() {
    // O Quod roda como consulta comum, com motivo, preço e resultado na gaveta dela.
    if (e.busca.fonte) return consultar(e.busca.fonte);
    if (e.motivo.trim().length < minimo) {
      e.etapa = "motivo";
      return pintar();
    }
    Object.assign(e, { etapa: "", buscando: true, erro: "" });
    pintar();
    try {
      const r = await pedir("/app/investigacao/identidade", {
        documento, finalidade: e.motivo.trim(), idempotency_key: chaveUnica(), preco_confirmado: Number(e.busca.preco) || 0,
      });
      if (Number(r.preco) > 0) window.consumoEstudio?.recarregar?.();
      Object.assign(e, { nome: r.nome || e.nome, nasc: dataBr(r.nascimento) || e.nasc, achou: true });
    } catch (erro) {
      e.erro = erro.message;
      // O preço mudou desde a abertura: nada foi cobrado, e o botão volta com o preço novo.
      if (erro.campos?.preco_confirmado) await carregar().catch(() => {});
    }
    e.buscando = false;
    pintar();
  }
  raiz.oninput = ({ target }) => {
    if (target.id === "fbNome") e.nome = target.value;
    if (target.id === "fbNasc") e.nasc = target.value = mascaraData(target.value);
  };
  raiz.onsubmit = async evento => {
    evento.preventDefault();
    if (e.gravando) return;
    const nome = e.nome.trim(), nascimento = e.nasc.trim();
    if (!nome && !nascimento) {
      e.erro = "Digite o nome ou o nascimento.";
      return pintar(falta[0] === "nome" ? "#fbNome" : "#fbNasc");
    }
    Object.assign(e, { gravando: true, erro: "" });
    pintar();
    try {
      const pessoa = await pedir(rota, { nome: nome || undefined, nascimento: nascimento || undefined }, "PATCH");
      window.estudioAcervo?.alvos?.alterou();
      window.avisoEstudio?.("Ficha Atualizada");
      if (raiz.isConnected) aoSalvar(pessoa);
    } catch (erro) {
      Object.assign(e, { gravando: false, erro: erro.message });
      pintar(erro.campos?.nascimento ? "#fbNasc" : "#fbNome");
    }
  };
  // A gaveta da ficha também ouve os cliques. Os daqui terminam aqui, menos os links.
  raiz.onclick = evento => {
    const botao = evento.target.closest("button");
    if (!botao) return;
    evento.stopPropagation();
    if ("atalho" in botao.dataset || "seguir" in botao.dataset) buscar();
    if ("cancelar" in botao.dataset) {
      e.etapa = "";
      pintar();
    }
  };
  pintar();
}
