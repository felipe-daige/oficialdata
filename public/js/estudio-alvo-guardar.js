import { aviso, esc, formatar, icone, montar, nome, pedir, permitirDesfazer, seletorCaso, tipos } from "./estudio-alvo-ui.js";
import { consultar } from "./estudio-alvo-consultas.js";

const rota = "/alvos/guardados";
const casoDoAlvo = alvo => alvo.caso_id ? { id: alvo.caso_id, nome: alvo.caso_nome } : null;
function atualizar(...casos) {
  window.estudioAcervo?.alvos?.alterou();
  document.dispatchEvent(new CustomEvent("estudio:outros-alvos", { detail: { casos: casos.filter(Boolean) } }));
}

// Os painéis avulsos e Processos usam a mesma gaveta, sem carregar o catálogo.
const motivos = () => window.estudioAcervo?.alvos?.motivos ||
  ["Cobrança de Dívida", "Localizar Parte de Processo", "Análise de Risco", "Outro"];

export function cadastroAvulso(ui, estado, destino, entrada) {
  const { tipo } = estado.alvo;
  const registro = document.createElement("div");
  registro.className = "alvoRegistro";
  registro.innerHTML = `<label>Apelido <span>(opcional)</span>
      <input class="alvoInput" data-apelido autocomplete="off" maxlength="120" placeholder="Como você identifica este alvo?"></label>
    <div class="alvoMotivo" ${estado.caso ? "hidden" : ""}>
      <strong id="motivoAlvo">Por que você quer adicionar este alvo?</strong>
      <div class="mt" role="group" aria-labelledby="motivoAlvo">
        ${motivos().map(m => `<button type="button" aria-pressed="false">${esc(m)}</button>`).join("")}
      </div>
    </div>`;
  destino.append(registro);
  const motivo = registro.querySelector(".alvoMotivo");
  const apelido = registro.querySelector("[data-apelido]");
  const adicionar = ui.pe("Adicionar", guardar);
  let finalidade;
  let completo = tipo !== "imovel";
  function validar(pronto = completo) {
    completo = pronto;
    adicionar.disabled = !completo || (!motivo.hidden && !finalidade);
    adicionar.setAttribute("aria-disabled", String(adicionar.disabled));
  }
  motivo.onclick = e => {
    const escolhido = e.target.closest("button");
    if (!escolhido) return;
    finalidade = escolhido.textContent;
    motivo.querySelectorAll("button").forEach(b => b.ariaPressed = String(b === escolhido));
    ui.erro();
    validar();
  };
  validar();
  async function guardar() {
    const dados = {
      tipo, valor: tipo === "imovel" ? entrada : entrada.valor, apelido: apelido.value.trim() || undefined,
      caso_id: estado.caso?.id, finalidade,
    };
    let salvo;
    try {
      salvo = await pedir(rota, dados);
    } catch (e) {
      // Casos antigos podem estar sem finalidade. Nunca presumir um motivo.
      if (e.campos?.finalidade) {
        motivo.hidden = false;
        validar();
      }
      throw e;
    }
    if (salvo.criado) atualizar(salvo.caso_id);
    if (ui.vigente()) abrirGuardado(salvo, { retorno: true, caso: estado.caso });
  }
  return { adicionar, validar };
}

export function abrirGuardado(alvo, { retorno = false, caso, origem } = {}) {
  const { tipo, id, apelido, caso_id } = alvo;
  const original = casoDoAlvo(alvo);
  const vinculo = { caso: !alvo.criado && caso ? caso : original };
  const titulo = retorno ? (alvo.criado ? "Alvo Adicionado" : "Alvo Já Adicionado") : tipos[tipo][0];
  const ui = montar({ titulo, arte: tipo, origem });
  const valor = esc(formatar(alvo));
  const local = original ? "No Caso " + (nome(original.nome) || original.id) : "Em Pessoas, Outros Alvos";
  ui.corpo.innerHTML = `<div class="${retorno ? "alvoSalvo" : "alvoBloco alvoLinha"}">
      ${retorno ? icone("certo") : `<span class="alvoIcone">${icone(tipos[tipo][2])}</span>`}
      <div class="alvoInfoGuardado">
        <small>${tipos[tipo][3]}</small><h4>${valor}</h4>
        ${apelido ? `<small>Apelido</small><strong>${esc(apelido)}</strong>` : ""}
        ${retorno ? `<p>${esc(local)}</p>` : ""}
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
export function listarGuardados(caixa, pagina, { busca, caso } = {}) {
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
    mais.disabled = true;
    try {
      const p = await pedir(rota + "?" + params);
      if (!lista.isConnected) return;
      incluir(p);
      ultimo.nextElementSibling?.querySelector("button").focus({ preventScroll: true });
    } catch {
      mais.textContent = "Tentar Novamente";
    } finally {
      mais.disabled = false;
    }
  };
}
