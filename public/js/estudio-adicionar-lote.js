import { reconhecer, reconhecerLista } from "./estudio-alvo.js";
import { abrirFicha, avisarLote, aviso, esc, formatar, icone, montar, nome, pedir, seletorCaso, tipos } from "./estudio-alvo-ui.js";

const limite = "Envie até 500 linhas e 500 alvos por vez. Divida a lista e tente de novo.";
const grupos = [
  ["novos", "Novos", "certo"], ["existentes", "Já Existem", "clock"],
  ["invalidos", "Com Problema", "alerta"], ["sem_cadastro", "Sem Cadastro", "indisponivel"],
];
const titulo = "Adicionar Vários";
const apoio = estado => estado.caso ? "Caso " + (nome(estado.caso.nome) || estado.caso.id) : "";

// Leia apenas as colunas de documentos de uma planilha, sem enviar o arquivo.
// Aspas duplas podem proteger vírgulas, delimitadores e quebras de linha.
export function planilha(conteudo) {
  const texto = conteudo.replace(/^\uFEFF/, "").trim().replace(/\r\n?/g, "\n");
  const primeira = texto.split("\n", 1)[0].replace(/"(?:[^"]|"")*"/g, "");
  const separador = primeira.includes("\t") ? "\t" : primeira.includes(";") ? ";" : ",";
  const linhas = [];
  let linha = [], campo = "", aspas = false;
  for (let i = 0; i <= texto.length; i++) {
    const c = texto[i] ?? "\n";
    if (c === '"') {
      if (aspas && texto[i + 1] === '"') {
        campo += '"';
        i++;
      } else aspas = !aspas;
    } else if (!aspas && (c === separador || c === "\n")) {
      linha.push(campo.trim());
      campo = "";
      if (c === "\n") {
        linhas.push(linha);
        if (linhas.length > 501) throw Error(limite);
        linha = [];
      }
    } else campo += c;
  }
  if (aspas) throw Error("Confira as aspas da planilha. Uma das células ficou aberta.");
  const colunas = [];
  linhas[0].forEach((rotulo, i) => {
    const chave = rotulo.toLowerCase().replace(/[^a-z]/g, "");
    if (/^(?:cpf|cnpj|cpfcnpj|cnpjcpf|documentos?|doc|numerododocumento)$/.test(chave)) colunas.push(i);
  });
  if (colunas.length) linhas.shift();
  else if (linhas[0].length > 1) {
    const indices = new Set();
    for (const linha of linhas) linha.forEach((valor, i) => {
      const item = reconhecer(valor);
      if (item.ambiguo || ["cpf", "cnpj"].includes(item.tipo)) indices.add(i);
    });
    colunas.push(...indices);
  }
  if (linhas.length > 500) throw Error(limite);
  return linhas.map(linha => (colunas.length ? colunas.map(i => linha[i] || "") : linha)
    .map(celula => celula.replace(/[\n\t;,]+/g, " ")).join("\t")).join("\n");
}

function contar(texto) {
  if (texto.length > 150000) throw Error("A lista passa de 150 mil caracteres. Divida e envie em partes.");
  const linhas = texto.split(/\r\n?|\n/).length;
  const total = texto.split(/[\r\n;,\t]+/).filter(Boolean).length;
  if (linhas > 500 || total > 500) throw Error(limite);
  const unicos = reconhecerLista(texto, { lote: true }).length;
  return { total, unicos, unidade: total > linhas ? "Itens" : total === 1 ? "Linha" : "Linhas" };
}

export function colarVarios(estado, voltar, inicial = "", corrigir = "") {
  const ui = montar({ titulo, apoio: apoio(estado), voltar });
  ui.corpo.innerHTML = `<div><h3><label for="alvoTexto">Cole a lista</label></h3>
      <p>Um por linha. Pode misturar CPF e CNPJ.</p></div>
    <textarea id="alvoTexto" class="alvoInput" rows="6" autocomplete="off" spellcheck="false"
      placeholder="CPF ou CNPJ, até ${estado.usar?.limite || 500} por vez" aria-describedby="alvoContagem"></textarea>
    <small id="alvoContagem" role="status"></small>
    <input type="file" id="alvoArquivo" accept=".csv,.txt,text/csv,text/plain" hidden>
    <button class="alvoVarios" type="button" data-arquivo><span class="alvoIcone">${categoriasEstudio.icone("doc")}</span>
      <span><strong>Ou Suba uma Planilha</strong>
        <small>CSV ou TXT. A coluna do documento é achada sozinha.</small></span>${icone("arrow")}</button>`;
  const campo = ui.$("#alvoTexto");
  const arquivo = ui.$("#alvoArquivo");
  const contagem = ui.$("#alvoContagem");
  const conferir = ui.pe("Conferir Lista", async () => {
    const texto = campo.value.trim();
    const dados = await pedir("/alvos/lote/conferir", { texto });
    if (ui.vigente()) resumo(estado, voltar, texto, dados);
  });
  function atualizar() {
    ui.erro();
    contagem.textContent = "";
    conferir.textContent = "Conferir Lista";
    conferir.disabled = true;
    try {
      const { total, unicos, unidade } = contar(campo.value.trim());
      if (!unicos) return;
      if (total !== unicos) contagem.textContent = "Sem repetições, " + unicos + (unicos === 1 ? " alvo." : " alvos.");
      conferir.disabled = false;
      conferir.textContent = `Conferir ${total} ${unidade}`;
    } catch (e) {
      ui.erro(e.message);
    }
  }
  campo.value = inicial;
  campo.oninput = atualizar;
  ui.$("[data-arquivo]").onclick = () => arquivo.click();
  arquivo.onchange = async () => {
    const file = arquivo.files[0];
    if (!file) return;
    arquivo.value = "";
    campo.disabled = conferir.disabled = true;
    ui.$("[data-arquivo]").disabled = true;
    try {
      if (!/\.(csv|txt)$/i.test(file.name)) throw Error("Escolha um arquivo CSV ou TXT.");
      const bytes = await file.arrayBuffer();
      let texto = new TextDecoder().decode(bytes);
      if (texto.includes("\uFFFD")) texto = new TextDecoder("windows-1252").decode(bytes);
      if (!ui.vigente()) return;
      campo.value = /\.csv$/i.test(file.name) ? planilha(texto) : texto;
      atualizar();
      if (!campo.value.trim()) throw Error("O arquivo está vazio. Escolha outra lista.");
    } catch (e) {
      if (!ui.vigente()) return;
      campo.value = "";
      atualizar();
      ui.erro(e.message);
    } finally {
      if (ui.vigente()) {
        campo.disabled = false;
        ui.$("[data-arquivo]").disabled = false;
      }
    }
  };
  atualizar();
  campo.focus({ preventScroll: true });
  const pos = corrigir && campo.value.indexOf(corrigir);
  if (corrigir && pos >= 0) campo.setSelectionRange(pos, pos + corrigir.length);
}

function grupo([chave, label, simbolo], itens, salvo) {
  const aberto = chave === "invalidos" && itens.length > 0 && !salvo;
  return `<details data-grupo="${chave}" ${aberto ? "open" : ""}>
    <summary><span class="alvoIcone">${icone(simbolo)}</span>
      <span><small>${label}</small><strong>${itens.length}</strong></span>
      <span class="alvoLink">${itens.length ? "Ver" : ""}</span></summary>
    <ul>${itens.map(item => `<li><div><small>${esc(tipos[item.tipo]?.[3] || "Entrada")}</small>
        <strong>${esc(formatar(item))}</strong>
        ${item.motivo ? `<p>${esc(item.motivo)}</p>` : ""}
        ${item.aviso ? '<span class="alvoTag neutra">Também Vale Como Celular</span>' : ""}</div>
        ${salvo && item.id ? `<button type="button" class="alvoLink" data-ficha="${Number(item.id)}">Abrir a Ficha</button>` : ""}
      </li>`).join("") || "<li>Nenhum item neste grupo.</li>"}</ul></details>`;
}

function resumo(estado, voltar, texto, dados, salvo = false) {
  const corrigir = () => colarVarios(estado, voltar, texto, dados.invalidos[0]?.valor);
  const ui = montar({ titulo: salvo ? "Lista Adicionada" : titulo, apoio: apoio(estado),
    voltar: salvo ? null : () => { if (!ui.tela.inert) corrigir(); } });
  const quantidade = grupos.reduce((soma, [chave]) => soma + dados[chave].length, 0);
  const novos = dados.novos.length;
  const existentes = dados.existentes.length;
  const duplos = [...dados.novos, ...dados.existentes].filter(item => item.aviso);
  // Quem abriu a lista para escolher recebe as fichas, novas e já existentes, até o limite do pedido.
  const { usar } = estado, prontas = novos + existentes, demais = usar && prontas > usar.limite;
  const resultado = (novos === 1 ? "Uma ficha criada." : novos + " fichas criadas.") +
    (estado.caso ? " Fichas novas e existentes ligadas ao caso." : "");
  ui.corpo.innerHTML = `${salvo ? aviso(resultado, "sucesso")
      : `<h3>${quantidade} ${quantidade === 1 ? "alvo conferido" : "alvos conferidos"}</h3>`}
    <div class="alvoResumo">${grupos.map(g => grupo(g, dados[g[0]], salvo)).join("")}</div>
    ${duplos.length ? aviso("Também Vale Como Celular. " + (duplos.length === 1 ? formatar(duplos[0]) + " entra como CPF." :
      duplos.length + " números entram como CPF."), "atencao") : ""}
    ${dados.sem_cadastro.length ? "<small>Somente CPF e CNPJ entram nas suas Pessoas.</small>" : ""}
    ${demais ? aviso(`São ${prontas} fichas, e cada pedido leva até ${usar.limite}. Corrija a lista.`, "atencao") : ""}
    ${salvo ? "" : `<button type="button" class="alvoLink" data-corrigir>Corrigir Lista</button>
      <div data-caso-alvo></div><p class="alvoGratis">${icone("escudo")}Grátis. O motivo só é pedido na hora de consultar.</p>`}`;
  if (salvo) {
    ui.corpo.onclick = e => {
      const id = e.target.closest("[data-ficha]")?.dataset.ficha;
      if (id) abrirFicha(id);
    };
    ui.pe("Concluir", estado.concluir || ui.g.fechar);
    return;
  }
  ui.$("[data-corrigir]").onclick = corrigir;
  function atualizar() {
    const ligar = estado.caso && existentes;
    const textoBotao = novos ? "Adicionar " + novos : ligar ? "Ligar ao Caso" : "Adicionar";
    ui.pe(textoBotao, novos || ligar ? async () => {
      const resultado = await pedir("/alvos/lote", { texto, caso_id: estado.caso?.id });
      avisarLote(resultado, estado.caso);
      if (ui.vigente()) resumo(estado, voltar, texto, resultado, true);
    } : null);
  }
  if (usar) {
    ui.pe(prontas === 1 ? "Usar 1 Ficha" : `Usar ${prontas} Fichas`, prontas && !demais ? async () => {
      const resultado = await pedir("/alvos/lote", { texto });
      avisarLote(resultado);
      if (!ui.vigente()) return;
      ui.g.dispensar();
      usar.aoUsar([...resultado.novos, ...resultado.existentes].map(({ id, valor }) => ({ id, documento: valor })));
    } : null);
    return;
  }
  seletorCaso(ui, estado, ui.$("[data-caso-alvo]"), atualizar);
  atualizar();
}
