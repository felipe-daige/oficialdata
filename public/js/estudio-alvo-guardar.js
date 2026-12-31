import { aviso, esc, formatar, icone, montar, nome, pedir, permitirDesfazer, seletorCaso, tipos } from "./estudio-alvo-ui.js";
import { consultar } from "./estudio-alvo-consultas.js";

const rota = "/alvos/guardados";
const casoDoAlvo = alvo => alvo.caso_id ? { id: alvo.caso_id, nome: alvo.caso_nome } : null;
function atualizar(...casos) {
  window.estudioAcervo?.alvos?.alterou();
  document.dispatchEvent(new CustomEvent("estudio:outros-alvos", { detail: { casos: casos.filter(Boolean) } }));
}

export function abrirGuardado(alvo, { caso, origem } = {}) {
  const { tipo, id, apelido, caso_id } = alvo;
  const original = casoDoAlvo(alvo);
  const vinculo = { caso: !alvo.criado && caso ? caso : original };
  const ui = montar({ titulo: tipos[tipo][0], arte: tipo, origem });
  const valor = esc(formatar(alvo));
  ui.corpo.innerHTML = `<div class="alvoBloco alvoLinha">
      <span class="alvoIcone">${categoriasEstudio.icone(tipo)}</span>
      <div class="alvoInfoGuardado">
        <small>${tipos[tipo][3]}</small><h4>${valor}</h4>
        ${apelido ? `<small>Apelido</small><strong>${esc(apelido)}</strong>` : ""}
      </div>
      ${alvo.desfazer ? '<button type="button" class="alvoLink" data-desfazer>Desfazer</button>' : ""}
    </div>
    <div data-caso-alvo></div>
    <button type="button" class="alvoSecundario" data-ligar hidden></button>
    <div class="alvoDetalhes"></div>`;
  if (alvo.desfazer) {
    permitirDesfazer(ui, alvo, rota, () => atualizar(caso_id), "O alvo foi retirado de Outros Alvos.");
  }
  const ligar = ui.$("[data-ligar]");
  function conferirVinculo() {
    const novo = vinculo.caso?.id || null;
    ligar.hidden = novo === caso_id;
    ligar.textContent = novo ? "Vincular ao Caso" : "Desvincular do Caso";
  }
  seletorCaso(ui, vinculo, ui.$("[data-caso-alvo]"), conferirVinculo);
  conferirVinculo();
  ligar.onclick = () => ui.executar(async () => {
    const novo = await pedir(rota + "/" + id + "/caso", { caso_id: vinculo.caso?.id || null }, "PATCH");
    atualizar(caso_id, novo.caso_id);
    if (!ui.vigente()) return;
    const tela = abrirGuardado(novo);
    tela.corpo.insertAdjacentHTML("afterbegin", aviso(novo.caso_id ? "Alvo vinculado ao caso." : "Alvo desvinculado do caso.", "sucesso"));
  }, ligar);
  const iniciar = consultar(ui, alvo, ui.$(".alvoDetalhes"), ui.vigente);
  iniciar?.();
  return ui;
}

// A linha abre o dado original. A ficha só aparece com identificação do dono pelo acervo.
export function listarGuardados(caixa, pagina, { busca, caso, semDono } = {}) {
  caixa.replaceChildren();
  caixa.hidden = !pagina?.itens?.length;
  if (caixa.hidden) return;
  function linha(alvo) {
    const item = document.createElement("div");
    item.className = "outroAlvo";
    const botao = document.createElement("button");
    botao.type = "button";
    botao.dataset.alvo = alvo.id;
    botao.setAttribute("aria-haspopup", "dialog");
    const dado = (rotulo, valor) => `<span class="dadoAlvo"><small>${rotulo}</small><b>${esc(valor)}</b></span>`;
    botao.innerHTML = `<span class="iconeAlvo">${icone(tipos[alvo.tipo][2])}</span>
      ${dado(tipos[alvo.tipo][3], formatar(alvo))}
      ${alvo.apelido ? dado("Apelido", alvo.apelido) : ""}
      ${!caso ? dado("Caso", alvo.caso_id ? nome(alvo.caso_nome) || "Caso " + alvo.caso_id : "Sem Caso") : ""}
      ${icone("arrow")}`;
    botao.onclick = () => abrirGuardado(alvo, { origem: botao });
    item.append(botao);
    if (alvo.pessoa_id) {
      const dono = document.createElement("a");
      dono.href = "#perfil/" + Number(alvo.pessoa_id);
      dono.textContent = "Dono: " + (nome(alvo.dono) || "Abrir Ficha");
      item.append(dono);
    }
    return item;
  }
  const lista = document.createElement("div");
  lista.className = "listaAlvos";
  const mais = document.createElement("button");
  mais.type = "button";
  mais.className = "link maisAlvos";
  mais.textContent = "Ver Mais Alvos";
  function incluir(p) {
    lista.append(...p.itens.map(linha));
    mais.textContent = "Ver Mais Alvos";
    mais.hidden = !p.mais;
  }
  incluir(pagina);
  caixa.append(lista, mais);
  mais.onclick = async () => {
    const ultimo = lista.lastElementChild;
    const params = new URLSearchParams({ antes: ultimo.firstElementChild.dataset.alvo });
    if (caso) params.set("caso_id", caso);
    if (busca) params.set("q", busca.slice(0, 100));
    else if (semDono) params.set("sem_dono", "1");
    mais.disabled = true;
    try {
      const p = await pedir(rota + "?" + params);
      if (!lista.isConnected) return;
      incluir(p);
      ultimo.nextElementSibling?.querySelector("button").focus({ preventScroll: true });
    } catch {
      mais.textContent = "Tentar de Novo";
    } finally {
      mais.disabled = false;
    }
  };
}
