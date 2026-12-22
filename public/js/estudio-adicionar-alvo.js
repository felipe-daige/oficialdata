import { reconhecer } from "./estudio-alvo.js";
import { instalarBusca } from "./estudio-busca-alvo.js";
import { colarVarios } from "./estudio-adicionar-lote.js";
import { ilustracoes } from "./estudio-alvo-ilustracoes.js";
import {
  abrirFicha, avisarInclusao, avisarLote, aviso, base, casoAtual, encontrar, esc, formatar, icone, iniciais,
  montar, nome, pedir, pessoas, seletorCaso, tipos, usarNoRelatorio,
} from "./estudio-alvo-ui.js";
import { consultar, imovelParaRelatorio, processo } from "./estudio-alvo-consultas.js";

const gratis = `<p class="alvoGratis">${icone("escudo")}Grátis. O motivo só é pedido na hora de consultar.</p>`;
const objetivos = {
  localizar: ["Localizar", "nome"], bens: ["Buscar Bens", "placa"], dividas: ["Ver Dívidas", "dividas"],
  vinculos: ["Ver Vínculos", "vinculos"], processos: ["Processos", "processo"], certidoes: ["Certidões", "certidoes"],
};
const apoio = estado => estado.caso ? "Caso " + (nome(estado.caso.nome) || estado.caso.id) : "";
const alterou = () => window.estudioAcervo?.alvos?.alterou();
const pessoa = tipo => tipo === "cpf" || tipo === "cnpj";
const titulo = tipo => !tipo ? "Adicionar Alvo" :
  (pessoa(tipo) || tipo === "processo" ? "Adicionar " : tipo === "email" ? "Identificar " : "Consultar ") + tipos[tipo][0];

function abertura(aoUsar) {
  const opcoes = Object.entries(tipos).filter(([tipo]) => !aoUsar || pessoa(tipo));
  return `<div class="alvoIntro"><div><h3>O que você vai adicionar?</h3>
      <p>Escolha o tipo. O campo certo aparece em seguida.</p></div>
    <div class="alvoTipos">${opcoes.map(([chave, [rotulo, exemplo, simbolo]]) =>
      `<button type="button" data-tipo="${chave}"><span class="alvoIcone">${icone(simbolo)}</span>
        <span><strong>${rotulo}</strong><small>${exemplo}</small></span></button>`).join("")}</div>
    <label for="alvoValor">Já tem o número? Cole aqui que o tipo é reconhecido.</label></div>`;
}

function parcial(texto, escolhido) {
  const chave = texto.replace(/[. /()-]/g, "");
  const tipo = escolhido || (texto.includes("/") ? "cnpj" :
    /^\d+$/.test(chave) ? chave.length > 14 ? "processo" : chave.length > 11 ? "cnpj" : "cpf" :
    /^[a-z]{3}\d/i.test(chave) ? "placa" : "");
  const tamanho = { cpf: 11, cnpj: 14, processo: 20, telefone: 10, placa: 7 }[tipo];
  if (!tamanho || chave.length >= tamanho || !(/^(cnpj|placa)$/.test(tipo) ? /^[a-z\d]+$/i : /^\d+$/).test(chave))
    return null;
  const falta = tamanho - chave.length;
  const unidade = tipo === "cnpj" || tipo === "placa" ? "Caractere" : "Número";
  const contador = falta === 1 ? "Falta 1 " + unidade : "Faltam " + falta + " " + unidade + "s";
  return { tipo, html: `<div class="alvoBloco alvoParcial"><div class="alvoPontos" aria-hidden="true">${
    Array.from({ length: tamanho }, (_, i) => i < chave.length ? '<i class="cheio"></i>' : "<i></i>").join("")
  }</div><div><h3>${contador}</h3><p>Complete o campo para conferir ${tipo === "placa" ? "a" : "o"} ${tipos[tipo][3]}.</p></div></div>` };
}

function duvida(item) {
  return `<div><h3>Este número é o quê?</h3><p>Ele vale como CPF e como celular.</p></div>
    <div class="alvoTipos alvoDuvida">${item.candidatos.map(c =>
      `<button type="button" data-tipo="${c.tipo}"><span class="alvoIcone">${icone(tipos[c.tipo][2])}</span>
        <strong>${tipos[c.tipo][3]}</strong><span>${esc(formatar(c))}</span></button>`).join("")}</div>
    <p class="alvoGratis">${icone("escudo")}A escolha só é necessária quando os dois valem.</p>`;
}

function previa(estado, alvo) {
  const pf = alvo.tipo === "cpf";
  return `${pf ? `<label for="alvoNome">Como ela se chama?</label>
      <div class="alvoCampo"><input id="alvoNome" type="text" maxlength="120" autocomplete="off"
        placeholder="Nome da pessoa" value="${esc(estado.nome)}"><span>Opcional</span></div>` : ""}
    <div class="alvoPrevia">
      <div class="alvoLinha"><span class="alvoAvatar">${icone(pf ? "pessoa" : "empresa")}</span>
        <div><h4></h4><p>${tipos[alvo.tipo][3]} ${esc(formatar(alvo))}</p>
          <span class="alvoTag">${tipos[alvo.tipo][3]} Válido</span></div></div>
      ${pf ? `<div class="alvoItens">${[["pin", "Endereços"], ["telefone", "Telefones"], ["home", "Bens"]]
        .map(([id, label]) => `<div>${icone(id)}<strong>${label}</strong><small>Ao Consultar</small></div>`).join("")}</div>` : ""}
    </div>
    <p>${pf ? "A ficha nasce agora. O nome oficial e o resto chegam na primeira consulta." :
      "Ao adicionar, buscamos a razão social e os sócios na Receita." + (estado.aoUsar ? "" : " Você escolhe quais empresas trazer para suas Pessoas.")}</p>
    ${estado.aoUsar ? `<p class="alvoGratis">${icone("escudo")}Cadastro grátis. A cobrança só acontece em “Pagar e gerar relatório”.</p>` :
      '<div data-caso-alvo></div>' + gratis}`;
}

function ficha(estado, p) {
  return { id: p.id, documento: estado.alvo.valor, nome: p.nome || estado.nome.trim() };
}

function acaoFicha(ui, estado, p) {
  if (!estado.aoUsar) return ui.pe("Abrir a Ficha", () => abrirFicha(p.id));
  const alvo = {
    ...estado.alvo, ...ficha(estado, p), documento_formatado: formatar(estado.alvo), origem: tipos[estado.alvo.tipo][0],
  };
  return usarNoRelatorio(ui, estado.aoUsar, alvo);
}

function existente(ui, estado, p, destino, ligada = false) {
  const rotulo = nome(p.nome) || formatar(estado.alvo);
  destino.innerHTML = `<div class="alvoBloco alvoLinha"><span class="alvoMini">${esc(iniciais(rotulo))}</span>
      <div><small>Já Está nas Suas Pessoas</small><h4>${esc(rotulo)}</h4>
      <p>${esc(formatar(estado.alvo))}</p></div></div>
    ${estado.aoUsar ? "" : ligada ? aviso("Ficha ligada ao caso.", "sucesso") :
      '<div data-caso-alvo></div><button type="button" class="alvoSecundario" data-ligar></button>'}`;
  acaoFicha(ui, estado, p);
  if (ligada || estado.aoUsar) return;
  const botao = ui.$("[data-ligar]");
  const seletor = ui.$("[data-caso-alvo]");
  function atualizar() {
    botao.innerHTML = icone("link") + "Ligar ao Caso" + (estado.caso ? " " + esc(nome(estado.caso.nome)) : "");
    botao.onclick = () => {
      if (!estado.caso) return seletor.querySelector("button").click();
      ui.executar(async () => {
        await pedir("/caso/" + estado.caso.id + "/pessoas", { pessoa: p.id });
        alterou();
        avisarInclusao(ficha(estado, p), estado.caso, false);
        if (ui.vigente()) existente(ui, estado, p, destino, true);
      }, botao);
    };
  }
  seletorCaso(ui, estado, seletor, atualizar);
  atualizar();
}

async function gravar(ui, estado) {
  const { valor, tipo } = estado.alvo;
  const r = await pedir("/alvos", {
    valor, tipo, nome: tipo === "cpf" ? estado.nome.trim() || undefined : undefined,
    caso_id: estado.caso?.id,
  });
  alterou();
  if (r.criada || estado.caso) avisarInclusao(ficha(estado, r), estado.caso, !!r.criada);
  if (!ui.vigente()) return;
  if (!r.criada) return existente(ui, estado, r, ui.$(".alvoDetalhes"), !!estado.caso);
  depois(estado, r);
}

function cadastro(ui, estado, destino, vigente) {
  const { alvo } = estado;
  const pf = alvo.tipo === "cpf";
  destino.innerHTML = previa(estado, alvo);
  const campo = ui.$("#alvoNome");
  const avatar = ui.$(".alvoAvatar");
  const botao = ui.pe("Conferindo…", () => gravar(ui, estado));
  botao.disabled = true;
  function identificar() {
    if (campo) estado.nome = campo.value;
    const n = nome(estado.nome);
    if (n) avatar.textContent = iniciais(n);
    else avatar.innerHTML = icone(pf ? "pessoa" : "empresa");
    ui.$("h4").textContent = n || tipos[alvo.tipo][0];
    if (!botao.disabled) botao.textContent = "Adicionar " + (pf && n ? n.split(" ")[0] : tipos[alvo.tipo][0]);
  }
  identificar();
  if (campo) {
    campo.oninput = identificar;
    campo.onkeydown = e => { if (e.key === "Enter" && !e.isComposing) botao.click(); };
  }
  if (!estado.aoUsar) seletorCaso(ui, estado, ui.$("[data-caso-alvo]"));
  return async () => {
    const encontrada = encontrar(await pessoas(alvo.valor), alvo.valor);
    if (!vigente()) return;
    if (encontrada) return existente(ui, estado, encontrada, destino);
    botao.disabled = false;
    identificar();
    if (estado.direto) {
      estado.direto = false;
      await ui.executar(() => gravar(ui, estado), botao);
    }
  };
}

// O QSA pode trazer CPFs parciais. Mesmo um CPF completo não entra no lote
// de empresas. O servidor valida novamente cada CNPJ antes de gravar.
function empresa(ui, estado, r) {
  const socios = r.socios || [];
  const documentos = new Set();
  const linhas = socios.map(s => {
    const alvo = reconhecer(s.documento_ou_mascara || "");
    const completo = s.tipo === "PJ" && alvo.tipo === "cnpj" && alvo.valor !== estado.alvo.valor;
    if (completo) documentos.add(alvo.valor);
    return `<div class="alvoSocio"><span class="alvoMini">${esc(iniciais(s.nome))}</span>
      <div><strong>${esc(nome(s.nome))}</strong><small><span>${s.tipo === "PJ" ? "CNPJ" : "CPF"} </span>${esc(completo ? formatar(alvo) : s.documento_ou_mascara || "Não informado")}</small></div>
      <span class="alvoTag ${completo ? "" : "neutra"}">${completo ? "Completo" : "Em Parte"}</span></div>`;
  });
  ui.$("[data-empresa]").innerHTML = `${r.aviso ? aviso(r.aviso, "atencao") : ""}
    <div class="alvoBloco"><div class="alvoLinha"><span class="alvoIcone">${icone("empresa")}</span>
      <div><h4>${esc(nome(estado.nome) || "Empresa")}</h4><p>CNPJ ${esc(formatar(estado.alvo))}</p></div></div>
      ${socios.length ? `<div class="alvoSocios"><strong>Sócios na Receita</strong>${linhas.join("")}
        <small>O CPF em parte fica apenas nesta lista. Só empresas com CNPJ completo ganham ficha.</small></div>`
        : r.aviso ? "" : "<p>A Receita não informou sócios.</p>"}</div>
    ${documentos.size && !estado.aoUsar ? `<button type="button" class="alvoSecundario" data-socios>${icone("users")}Trazer os Sócios</button>` : ""}`;
  const trazer = ui.$("[data-socios]");
  if (trazer) trazer.onclick = () => ui.executar(async () => {
    const lote = await pedir("/alvos/lote", { texto: [...documentos].join("\n"), caso_id: estado.caso?.id });
    avisarLote(lote, estado.caso);
    if (!ui.vigente()) return;
    const resultado = document.createElement("div");
    const novas = lote.novos.length, existentes = lote.existentes.length;
    const frases = [];
    if (novas) frases.push(novas === 1 ? "1 Ficha Nova de Empresa" : `${novas} Fichas Novas de Empresa`);
    if (existentes) frases.push(existentes === 1 ? "1 Ficha de Empresa Já Existia" : `${existentes} Fichas de Empresa Já Existiam`);
    resultado.innerHTML = aviso(frases.join("\n"), "sucesso");
    trazer.replaceWith(resultado);
  }, trazer);
  return pedir("/ficha/" + r.id).then(({ p }) => {
    if (!ui.vigente() || !p?.nome) return;
    estado.nome = p.nome;
    ui.$("[data-empresa] h4").textContent = nome(p.nome);
    ui.$("[data-nome]").textContent = nome(p.nome);
  }).catch(() => {
    if (ui.vigente()) ui.erro("A empresa foi adicionada. Abra a ficha para conferir a razão social.");
  });
}

async function depois(estado, r) {
  const pf = estado.alvo.tipo === "cpf";
  const n = nome(estado.nome);
  const rotulo = pf ? n.split(" ")[0] || "Pessoa" : "Empresa";
  const ui = montar({ titulo: rotulo + " Adicionada", apoio: apoio(estado), arte: estado.alvo.tipo });
  ui.corpo.innerHTML = `<div class="alvoSalvo">${icone("certo")}
      <div><h4 data-nome>${esc(n || formatar(estado.alvo))}</h4>
        <p>Nas suas Pessoas${estado.caso ? " e no " + esc(apoio(estado)) : ""}</p></div>
      <button type="button" class="alvoLink" data-desfazer>Desfazer</button></div>
    ${pf ? "" : '<div data-empresa></div>'}`;
  permitirDesfazer(ui, estado, r);
  const dadosEmpresa = !pf && empresa(ui, estado, r);
  if (estado.aoUsar) {
    if (dadosEmpresa) {
      ui.pe("Conferindo a Empresa…");
      await dadosEmpresa;
      if (!ui.vigente()) return;
    }
    return acaoFicha(ui, estado, r);
  }
  acaoFicha(ui, estado, r);
  const chaves = pf ? Object.keys(objetivos) : ["vinculos", "dividas", "processos", "certidoes"];
  ui.corpo.insertAdjacentHTML("beforeend", `<div><h3>O que quer saber dela?</h3><p>Escolha uma consulta para esta ${pf ? "pessoa" : "empresa"}.</p></div>
    <div class="alvoObjetivos ${pf ? "" : "pj"}">${chaves.map(k =>
      `<button type="button" data-objetivo="${k}">${ilustracoes[objetivos[k][1]]}
        ${!pf && k === "vinculos" ? "Sócios" : objetivos[k][0]}</button>`).join("")}</div>`);
  ui.$(".alvoObjetivos").onclick = e => {
    const familia = e.target.closest("button")?.dataset.objetivo;
    if (!familia) return;
    const acoes = window.estudioAcervo?.alvos;
    if (!acoes) {
      location.href = base + "#perfil/" + Number(r.id) + "/" + familia;
      return;
    }
    acoes.consultarPessoa({ pessoaId: r.id, casoId: estado.caso?.id, familia, fonte: !pf && familia === "vinculos" ? "cadastro" : undefined });
  };
}

function permitirDesfazer(ui, estado, r) {
  const desfazer = ui.$("[data-desfazer]");
  const limite = Number(r.desfazer?.split(".")[0]) * 1000 - Date.now();
  if (!r.desfazer || limite <= 0) return desfazer.remove();
  const prazo = setTimeout(() => desfazer.remove(), Math.min(limite || 900000, 900000));
  ui.g.el.addEventListener("gaveta:fechada", () => clearTimeout(prazo), { once: true });
  desfazer.onclick = () => ui.executar(async () => {
    try {
      await pedir("/alvos/" + r.id, { desfazer: r.desfazer }, "DELETE");
    } catch (e) {
      if ([422, 409].includes(e.status)) desfazer.remove();
      throw e;
    }
    alterou();
    document.dispatchEvent(new CustomEvent("estudio:alvo-desfeito", {
      detail: { pessoa: ficha(estado, r), caso: estado.caso },
    }));
    if (!ui.vigente()) return;
    const fim = montar({ titulo: "Cadastro Desfeito", arte: estado.alvo.tipo });
    fim.corpo.innerHTML = aviso("A ficha foi retirada das suas Pessoas.", "sucesso");
    fim.pe("Fechar", fim.g.fechar);
  }, desfazer);
}

function abrir({ valor = "", tipo, caso = casoAtual(), achado, nome: sugestao = "", origem, direto = false, focarNome = false, copiar = false, aoUsar, voltar: voltarOrigem } = {}) {
  if (aoUsar && tipo === "imovel") {
    const ui = montar({ titulo: "Adicionar Imóvel", arte: "imovel", origem });
    return imovelParaRelatorio(ui, ui.corpo, valor, ui.vigente, aoUsar);
  }
  const estado = { caso: aoUsar ? null : caso, nome: sugestao || "", direto: !aoUsar && direto, aoUsar };
  const ui = montar({ titulo: titulo(tipo), apoio: apoio(estado), arte: tipo || "cpf", origem });
  const { corpo, $, g, pe } = ui;
  corpo.innerHTML = `${abertura(aoUsar)}
    <div class="alvoContexto"></div>
    <div class="alvoCampo"><span data-simbolo></span>
      <input id="alvoValor" type="text" aria-label="Número ou Nome" autocomplete="off" maxlength="255"
        spellcheck="false" autocorrect="off" placeholder="CPF, placa, telefone, processo…">
      <span class="alvoTag" data-selo hidden></span></div>
    <div class="alvoDetalhes"></div>`;
  const entrada = $("#alvoValor");
  const destino = $(".alvoDetalhes");
  const contexto = $(".alvoContexto");
  const selo = $("[data-selo]");
  const campo = $(".alvoCampo");
  const intro = $(".alvoIntro");
  const voltar = g.el.querySelector('[data-a="back"]');
  let versao = 0, timer;
  let escolhido = tipo;
  entrada.value = valor;
  function reiniciar() {
    escolhido = null;
    entrada.value = "";
    mudou();
    entrada.focus();
  }
  function mudou() {
    estado.nome = "";
    estado.direto = false;
    achado = null;
    copiar = false;
    renderizar();
  }
  function identificar(chave, texto, classe = "") {
    $("[data-simbolo]").innerHTML = icone(tipos[chave]?.[2] || "busca");
    selo.hidden = !texto;
    selo.className = "alvoTag " + classe;
    selo.innerHTML = (classe || !texto ? "" : icone("certo")) + esc(texto);
    entrada.setAttribute("aria-invalid", String(classe === "invalida"));
    entrada.setAttribute("aria-label", tipos[chave]?.[3] || "Número ou Nome");
    campo.classList.toggle("invalida", classe === "invalida");
  }
  function renderizar() {
    clearTimeout(timer);
    const atual = ++versao;
    const vigente = () => ui.vigente() && atual === versao;
    const texto = entrada.value.trim();
    let alvo = reconhecer(texto);
    if (aoUsar && alvo.ambiguo) alvo = alvo.candidatos.find(c => c.tipo === "cpf");
    if (aoUsar && alvo.tipo && !pessoa(alvo.tipo)) alvo = { erro: "Informe um CPF ou CNPJ para o relatório." };
    if (alvo.ambiguo && escolhido) alvo = alvo.candidatos.find(c => c.tipo === escolhido) || alvo;
    if (escolhido === "cpf" && alvo.tipo === "telefone" && /^\d{11}$/.test(texto))
      alvo = reconhecer(formatar({ tipo: "cpf", valor: texto }));
    const manual = escolhido === "imovel";
    const tipo = manual ? "imovel" : alvo.tipo || escolhido;
    const vazio = !texto && !tipo;
    intro.hidden = !vazio;
    campo.hidden = manual;
    destino.replaceChildren();
    ui.erro();
    pe();
    const anterior = escolhido || achado ? reiniciar : voltarOrigem;
    voltar.hidden = !anterior;
    voltar.onclick = () => { if (!ui.tela.inert) anterior?.(); };
    ui.cabecalho(titulo(tipo), tipo || "cpf", apoio(estado));
    entrada.placeholder = tipos[tipo]?.[1] || (aoUsar ? "CPF ou CNPJ" : "CPF, placa, telefone, processo…");
    entrada.inputMode = ["cpf", "processo"].includes(escolhido) ? "numeric" : escolhido === "telefone" ? "tel" : "text";
    contexto.innerHTML = aoUsar && sugestao && !texto ? `<p>Busca por <strong>${esc(sugestao)}</strong></p>` :
      achado ? `<div class="alvoOrigem">${icone("rede")}
      <div><small>Achado em</small><strong>${esc(nome(achado))}</strong></div></div>` :
      copiar ? "<h3>Selecione e copie o número.</h3>" :
      escolhido === "processo" ? "<h3>Qual o número do processo?</h3>" :
        !vazio && !tipo ? "<h3>O que você quer investigar?</h3>" : "";
    identificar(tipo);
    if (vazio) {
      if (aoUsar) return pe("Escolha o Tipo");
      destino.innerHTML = `<button type="button" class="alvoVarios" data-varios>
        <span class="alvoIcone">${icone("list")}</span><span><strong>Colar Vários de Uma Vez</strong>
        <small>Uma lista ou uma planilha</small></span>${icone("arrow")}</button>`;
      pe("Escolha o Tipo");
      return;
    }
    if (alvo.ambiguo) {
      destino.innerHTML = duvida(alvo);
      pe("Escolha o Tipo");
      return;
    }
    if (escolhido && !manual && alvo.tipo && alvo.tipo !== escolhido) {
      // Um CPF incompleto pode passar por um fixo. O mesmo ocorre enquanto
      // se digitam os primeiros 11 números de um CNPJ ou CNJ.
      const incompleto = parcial(texto, escolhido);
      if (incompleto) {
        ui.cabecalho(titulo(escolhido), escolhido, apoio(estado));
        identificar(escolhido, tipos[escolhido][3] + "?", "neutra");
        destino.innerHTML = incompleto.html;
        pe(titulo(escolhido));
        return;
      }
    }
    if (manual) alvo = { tipo: "imovel", valor: "" };
    if (alvo.erro) {
      const parcialidade = texto && parcial(texto, escolhido);
      const estimado = parcialidade?.tipo || escolhido || Object.keys(tipos).find(k =>
        alvo.erro.toLowerCase().includes(tipos[k][3].toLowerCase()));
      if (texto) {
        identificar(estimado, estimado ? tipos[estimado][3] + (parcialidade ? "?" : "") : "",
          parcialidade ? "neutra" : "invalida");
        destino.innerHTML = parcialidade?.html || aviso(alvo.erro);
      } else {
        destino.innerHTML = `<p class="alvoDica">${esc(tipos[tipo][1])}</p>`;
      }
      if (tipo !== "email") pe(tipo ? titulo(tipo) : "Adicionar");
      return;
    }
    estado.alvo = alvo;
    if (aoUsar) estado.nome = tipo === "cpf" ? sugestao : "";
    if (!manual && !entrada.matches(":focus") && tipo !== "nome") entrada.value = formatar(alvo);
    identificar(tipo, alvo.subtipo ? nome(alvo.subtipo) : tipos[tipo][3]);
    const iniciar = pessoa(tipo) ? cadastro(ui, estado, destino, vigente) :
      tipo === "processo" ? processo(ui, alvo, destino, vigente) : consultar(ui, alvo, destino, vigente);
    if (!iniciar) return;
    async function conferir() {
      if (!vigente()) return;
      try {
        await iniciar();
      } catch (e) {
        if (!vigente()) return;
        ui.erro(e.message);
        pe("Tentar Novamente", renderizar);
      }
    }
    timer = setTimeout(conferir, estado.direto || manual ? 0 : 220);
  }
  const varios = texto => colarVarios(estado, () => abrir({ caso: estado.caso }), texto);
  entrada.onpaste = e => {
    if (aoUsar) return;
    const texto = e.clipboardData?.getData("text/plain").trim();
    if (!texto || !/[\r\n;,\t]/.test(texto)) return;
    e.preventDefault();
    varios(texto);
  };
  corpo.onclick = e => {
    if (e.target.closest("[data-varios]")) return varios();
    const botao = e.target.closest("[data-tipo]");
    if (!botao) return;
    escolhido = botao.dataset.tipo;
    renderizar();
    if (!campo.hidden) entrada.focus();
  };
  entrada.oninput = e => { if (!e.isComposing) mudou(); };
  entrada.oncompositionend = mudou;
  entrada.onblur = () => {
    const atual = reconhecer(entrada.value);
    if (atual.tipo && atual.tipo === estado.alvo?.tipo && atual.tipo !== "nome") entrada.value = formatar(atual);
  };
  renderizar();
  if (copiar) {
    entrada.focus();
    entrada.select();
  } else if (focarNome && $("#alvoNome")) $("#alvoNome").focus();
  else if (!valor && !campo.hidden && (tipo || !matchMedia("(max-width:760px)").matches))
    entrada.focus({ preventScroll: true });
}

function botaoAchado(documento, rotulo, achado) {
  const alvo = reconhecer(documento || "");
  if (!pessoa(alvo.tipo)) return "";
  const n = rotulo && !/^[\d\s./-]+$/.test(rotulo) ? rotulo : "";
  return `<button type="button" class="alvoAchado" data-achado="${esc(achado)}"
    data-valor="${esc(formatar(alvo))}" data-rotulo="${esc(n)}" aria-haspopup="dialog">
    ${icone("plus")}Adicionar Como Alvo</button>`;
}

function abrirAchado(botao) {
  const { valor, rotulo, achado } = botao.dataset;
  abrir({ valor, nome: rotulo, achado, origem: botao });
}

window.EstudioAlvos = { abrir, reconhecer, botaoAchado, abrirAchado };
instalarBusca(abrir);

// O mesmo cabeçalho serve também Processos e os painéis do Estúdio.
// Atravessar de página só pode abrir o formulário, nunca executar uma consulta.
if (location.pathname === base) {
  const pedido = history.state?.atalhoEstudio;
  if (pedido) history.replaceState(null, "");
  const perfil = location.hash.match(/^#perfil\/(\d+)\/([a-z]+)$/);
  if (pedido || perfil) window.addEventListener("DOMContentLoaded", () => {
    const acoes = window.estudioAcervo?.alvos;
    if (pedido && [0, 1, 2, 3].includes(pedido.indice)) acoes?.direta(pedido.indice, null, pedido.entrada);
    if (perfil && Object.hasOwn(objetivos, perfil[2])) {
      history.replaceState(null, "", "#perfil/" + perfil[1]);
      acoes?.consultarPessoa({ pessoaId: Number(perfil[1]), familia: perfil[2] });
    }
  }, { once: true });
}
