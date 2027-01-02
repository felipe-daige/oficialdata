// A página do Conhecer: a espera, a falha e o resultado. Tudo vem do servidor (TelaConhecer); aqui só se desenha
// e se pergunta o andamento. Todo texto do servidor passa por esc().
import { esc as escapar, icone, pedir } from "./estudio-alvo-ui.js";

const $ = (seletor, em = document) => em.querySelector(seletor);
// O valor nunca se separa do R$ no fim da linha.
const esc = texto => escapar(texto).replaceAll("R$ ", "R$\u00a0");
const todos = (seletor, em = document) => [...em.querySelectorAll(seletor)];
const tela = $("#crTela");
const celular = matchMedia("(max-width: 720px)");
let dados = JSON.parse($("#crDados").textContent);
const pj = dados.alvo.tipo_pessoa === "PJ";
const inicial = identidadeEstudio.iniciais(dados.alvo.nome, pj ? "PJ" : "PF") || (pj ? "PJ" : "PF");

const SINAIS = { ok: "check", sem: "semResposta", parar: "fechar", lupa: "busca", seta: "arrow" };
const svg = nome => icone(SINAIS[nome] || nome);
const bola = (tom, desenho = tom) => `<span class="crBola" data-tom="${tom || ""}" aria-hidden="true">${desenho ? svg(desenho) : ""}</span>`;
const DO_CODIGO = { nada: "ok", conferir: "conferir", falta: "sem", parar: "parar" };
const ESTADO = { parar: "rs", conferir: "at", neutro: "nao" };
const TOM = { restricao: "parar", alerta: "conferir", neutro: "neutro" };
const VAZIO = "Não Informado";
const nomear = (nome, tipo) => esc(window.nomeEstudio(nome, tipo));
const plural = (n, um, varios) => `${n} ${n === 1 ? um : varios}`;
const dia = valor => String(valor).replace(/^(\d{4})-(\d\d)-(\d\d)(T.*)?$/, "$3/$2/$1");
const hora = iso => new Intl.DateTimeFormat("pt-BR", { dateStyle: "short", timeStyle: "short", timeZone: "America/Sao_Paulo" }).format(new Date(iso)).replace(", ", " às ");
const falar = texto => { $("#crFala").textContent = texto; };

// ── A figura e as seis perguntas, iguais na espera e no resultado ──────────

const quadro = partes => `<div class="crQuadro" data-pessoa="${dados.alvo.tipo_pessoa}">
  <div class="crDesenho"></div>
  <div class="crLinhas" aria-hidden="true">${partes.map((_, i) => `<button type="button" tabindex="-1" class="crLinha" data-parte="${i}">
    <span class="crTexto"><small></small><b></b></span><span class="crConta"></span><span class="crSinal"></span>${svg("seta")}</button>`).join("")}</div></div>`;

function pintar(partes, clicavel) {
  const desenho = $(".crDesenho", tela);
  if (!desenho.firstChild) {
    desenho.append($("#crFigura").content.cloneNode(true));
    // O desenho vai de baixo para cima; o foco e o leitor de tela seguem as perguntas, da primeira à última.
    for (const figura of todos(".crFigura", desenho)) {
      for (const fatia of todos(".an", figura)) {
        fatia.id = `cr-${figura.dataset.figura}-${fatia.dataset.parte}`;
        fatia.setAttribute("aria-hidden", "true");
      }
      figura.insertAdjacentHTML("beforeend", partes.map((_, i) => `<g class="crFoco" data-parte="${i}"><use href="#cr-${figura.dataset.figura}-${i}" opacity="0"/></g>`).join(""));
    }
  }
  desenho.toggleAttribute("data-abre", clicavel);
  partes.forEach((p, i) => {
    const estado = p.estado || "pronta";
    const texto = p.resposta || (estado === "lendo" ? "Consultando" : "Na Fila");
    const linha = $(`.crLinha[data-parte="${i}"]`, tela);
    for (const el of [linha, ...todos(`.an[data-parte="${i}"]`, desenho)]) {
      el.dataset.estado = estado;
      el.dataset.tom = p.tom || "";
    }
    $("small", linha).textContent = p.pergunta;
    $("b", linha).textContent = texto;
    linha.toggleAttribute("data-longa", texto.length > 19);
    $(".crConta", linha).textContent = p.total ? `${p.feitas}/${p.total}` : "";
    const sinal = $(".crSinal", linha);
    if (sinal.dataset.de !== estado + p.tom) {
      sinal.dataset.de = estado + p.tom;
      sinal.innerHTML = bola(p.tom);
    }
    linha.disabled = !clicavel;
    // A fatia é o botão de quem usa teclado ou leitor de tela; a linha ao lado é o alvo do mouse.
    for (const fatia of todos(`.crFoco[data-parte="${i}"]`, desenho)) {
      fatia.setAttribute("aria-label", `${p.pergunta} ${texto}`);
      fatia.setAttribute("role", clicavel ? "button" : "img");
      if (clicavel) fatia.setAttribute("tabindex", "0");
    }
  });
}

const identidade = () => `<div class="crQuem"><span class="crIniciais" data-pessoa="${dados.alvo.tipo_pessoa}" aria-hidden="true">${esc(inicial)}</span>
  <div><p class="crNome">${esc(dados.alvo.nome || dados.alvo.documento)}</p><p class="crDoc">${esc(dados.alvo.nome ? dados.alvo.documento : dados.produto)}</p></div></div>`;

// ── A espera ───────────────────────────────────────────────────────────────

const VOLTA = 2 * Math.PI * 50;
function espera() {
  const e = dados.espera;
  if (!$(".crAnel", tela)) {
    tela.innerHTML = `<section class="crEspera">${identidade()}
      <div class="crPalco"><div class="crPassoAPasso">${quadro(e.partes)}</div>
        <div class="crLado"><div class="crAnel"><svg viewBox="0 0 118 118" aria-hidden="true"><circle cx="59" cy="59" r="50"/><circle class="crCheio" cx="59" cy="59" r="50" stroke-dasharray="${VOLTA}"/></svg>
            <p><b></b><span></span></p></div><div class="crAgora"><h2></h2><p></p></div>
          <div class="crChegou" hidden><h3>Acabou de Chegar</h3><div class="crChegouFonte"></div></div>
          <div class="crPrevia"></div><div class="crFim"></div></div></div></section>`;
  }
  pintar(e.partes, false);
  $(".crAnel b", tela).textContent = e.feitas;
  $(".crAnel span", tela).textContent = `de ${e.total}`;
  $(".crCheio", tela).style.strokeDashoffset = VOLTA * (1 - (e.total ? e.feitas / e.total : 0));
  $(".crAgora h2", tela).textContent = e.previa ? "Procurando Processos" : "Consultando";
  $(".crAgora p", tela).textContent = `${e.demora ? "Está demorando mais que o normal." : e.previa ? `${tribunaisDe(e)}.` : "Costuma levar até uma hora."} Pode sair: avisamos por e-mail quando terminar.`;
  const previa = $(".crPrevia", tela);
  if (e.previa && !previa.firstChild) {
    previa.innerHTML = `<button type="button" class="crVidro">Ver o Que Já Saiu${svg("seta")}</button>`;
    $("button", previa).onclick = () => abrirPrevia($("button", previa));
  }
  const chegou = $(".crChegou", tela);
  chegou.hidden = !e.chegou;
  if (e.chegou && chegou.dataset.chave !== e.chegou.chave) {
    chegou.dataset.chave = e.chegou.chave;
    $(".crChegouFonte", chegou).innerHTML = `<span class="odLogo"><img src="${esc(e.chegou.marca)}" alt=""></span>
      <p><small>${esc(e.chegou.nome)}</small><b>${esc(e.chegou.rotulo)}</b></p>${bola(e.chegou.visual)}`;
  }
}

// Dívidas, sanções e sócios já saíram e os tribunais ainda respondem. A prévia não muda sozinha debaixo de quem
// lê: a contagem anda, e a pessoa atualiza quando quiser.
const tribunaisDe = e => `${e.tribunais.feitas} de ${e.tribunais.total} tribunais consultados`;
let naPrevia = false;
async function abrirPrevia(botao) {
  const antes = botao.innerHTML;
  botao.disabled = true;
  botao.textContent = "Abrindo";
  try {
    const resposta = await fetch(dados.url + "?previa=1", { headers: { Accept: "application/json" }, cache: "no-store", signal: AbortSignal.timeout(25000) });
    if (!resposta.ok || resposta.redirected) throw Error();
    const nova = await resposta.json();
    if (!nova.resultado) throw Error();
    dados = nova;
    naPrevia = nova.estado === "espera";
    desenhar(true);
    agendar();
  } catch {
    window.avisoEstudio("Não foi possível abrir agora. Tente de novo.", { estado: "falhou" });
  }
  if (!botao.isConnected) return;
  botao.innerHTML = antes;
  botao.disabled = false;
}
function andamentoDaPrevia() {
  const pronto = dados.estado === "pronto";
  $(".crEmCurso b", tela).textContent = pronto ? "Relatório Pronto." : `${dados.espera.tribunais.feitas} de ${dados.espera.tribunais.total} Tribunais Consultados.`;
  $(".crEmCurso span", tela).textContent = pronto ? "Os tribunais terminaram de responder." : "Avisamos por e-mail quando terminar.";
  $(".crEmCurso button", tela).textContent = pronto ? "Ver Resultado" : "Atualizar";
  $(".crRede", tela).replaceChildren();
  barra();
  if (pronto) falar("Relatório pronto. Use o botão Ver Resultado.");
}

// O pedido terminou com a página aberta: o desenho fecha e a pessoa escolhe quando abrir.
function terminou() {
  const r = dados.resultado;
  if (!r) return desenhar(true);
  pintar(r.partes, false);
  $(".crAnel b", tela).textContent = r.totais.responderam;
  $(".crAnel span", tela).textContent = `de ${r.totais.total}`;
  $(".crCheio", tela).style.strokeDashoffset = 0;
  $(".crAgora h2", tela).textContent = "Pronto";
  $(".crAgora p", tela).textContent = r.totais.responderam === r.totais.total ? "Todas as fontes responderam." : `${plural(r.totais.total - r.totais.responderam, "fonte não respondeu", "fontes não responderam")}.`;
  $(".crPrevia", tela).replaceChildren();
  $(".crFim", tela).innerHTML = `<button type="button" class="crAmarelo">Ver Resultado${svg("seta")}</button>`;
  $(".crAmarelo", tela).onclick = () => desenhar(true);
  falar("Relatório pronto. Use o botão Ver Resultado.");
}

// Uma pergunta por vez ao servidor, só com a aba à vista. O erro de rede espera cada vez mais e pode ser refeito na hora.
let relogio, consulta, falhas = 0;
function parar() {
  clearTimeout(relogio);
  consulta?.abort();
  relogio = consulta = null;
}
function agendar(ms = 4000) {
  clearTimeout(relogio);
  relogio = null;
  if (dados.estado === "espera" && !document.hidden) relogio = setTimeout(perguntar, ms);
}
async function perguntar() {
  if (consulta) return;
  clearTimeout(relogio);
  const minha = consulta = new AbortController();
  // Resposta que não chega em 25 s é tratada como rede fora do ar.
  const limite = setTimeout(() => minha.abort(), 25000);
  let r, fim = "";
  try {
    const resposta = await fetch(dados.url, { headers: { Accept: "application/json" }, cache: "no-store", signal: minha.signal });
    fim = resposta.status === 404 ? "sumiu" : resposta.redirected || [401, 403, 419].includes(resposta.status) ? "saiu" : "";
    if (!resposta.ok || fim) throw Error();
    r = await resposta.json();
  } catch {
    if (consulta !== minha) return;
    consulta = null;
    return semRede(fim);
  } finally {
    clearTimeout(limite);
  }
  if (consulta !== minha) return;
  consulta = null;
  falhas = 0;
  if ($(".crFim [role=alert]", tela)) $(".crFim", tela).replaceChildren();
  const antes = dados.estado;
  dados = r;
  if (naPrevia && ["espera", "pronto"].includes(r.estado) && (r.estado === "pronto" || r.espera.tribunais)) andamentoDaPrevia();
  else if (r.estado === "espera" && antes === "espera") espera();
  else if (r.estado === "pronto" && antes === "espera" && $(".crAnel", tela)) terminou();
  else {
    naPrevia = false;
    desenhar(true);
  }
  agendar();
}
const FIM = {
  saiu: () => `<p role="alert">Sua sessão terminou. Entre de novo para continuar.</p><a class="crVidro" href="${esc(dados.url)}?estudio=1">Entrar de Novo</a>`,
  sumiu: () => `<p role="alert">Não encontramos este pedido.</p>${PEDIDOS}`,
};
function semRede(motivo) {
  falhas++;
  const fim = $(".crFim, .crRede", tela);
  if (!fim) return;
  fim.innerHTML = motivo ? FIM[motivo]() : `<p role="alert">Sem conexão com a página. O relatório continua sendo feito.</p><button type="button" class="crVidro">Tentar Agora</button>`;
  if (motivo) return;
  $("button", fim).onclick = perguntar;
  agendar(Math.min(30000, 4000 * 2 ** (falhas - 1)));
}
document.addEventListener("visibilitychange", () => {
  if (document.hidden) parar();
  else if (dados.estado === "espera") perguntar();
});
window.addEventListener("pagehide", parar);
// Voltou pelo histórico com a página guardada: continua de onde o pedido está.
window.addEventListener("pageshow", evento => { if (evento.persisted && dados.estado === "espera") perguntar(); });

// ── Falta a data de nascimento, falhou ou não deu para montar a tela ───────

const recado = (tom, titulo, corpo) => `<section class="crEspera">${identidade()}<div class="crPalco crRecado">${bola(tom)}<h2 tabindex="-1">${titulo}</h2>${corpo}</div></section>`;
const PEDIDOS = `<a class="crVidro" href="${esc($(".studioBack").getAttribute("href"))}">Voltar a Relatórios</a>`;

function nascimento() {
  tela.innerHTML = recado("conferir", "Falta a Data de Nascimento", `<p>${esc(dados.nascimento.aviso)} Informe a data para continuar.</p>
    <form><label for="crData">Data de Nascimento</label><input id="crData" type="date" required max="${new Date().toISOString().slice(0, 10)}" aria-describedby="crDataErro">
      <p id="crDataErro" role="alert"></p><button class="crAmarelo">Continuar</button></form>`);
  const form = $("form", tela);
  form.onsubmit = async evento => {
    evento.preventDefault();
    const botao = $("button", form);
    if (botao.disabled) return;
    botao.disabled = true;
    try {
      await pedir(dados.nascimento.url, { nascimento: $("#crData").value });
    } catch (erro) {
      // Sem erro no campo, o pedido já não espera a data: ela entrou no envio anterior, cuja resposta se perdeu.
      if (erro.status !== 422 || erro.campos) {
        $("#crDataErro").textContent = erro.status ? erro.message : "Sem conexão. Tente de novo.";
        botao.disabled = false;
        return $("#crData").focus();
      }
    }
    // A data entrou: daqui em diante a página só pergunta o andamento, mesmo que a rede caia.
    dados.estado = "espera";
    tela.innerHTML = recado("ok", "Data Recebida", `<p>Vamos continuar o relatório.</p><div class="crFim"></div>`);
    $("h2", tela).focus();
    await perguntar();
  };
}

function falhou() {
  const { motivo, devolvido, isento } = dados.falha;
  tela.innerHTML = recado("sem", "Relatório Não Concluído", `<p>${esc(motivo)}</p>
    <p><b>${devolvido ? `${esc(devolvido)} voltaram ao seu saldo.` : isento ? "Nada foi cobrado." : "O valor será devolvido ao seu saldo."}</b></p>${PEDIDOS}`);
}

function semResultado() {
  tela.innerHTML = recado("sem", "Não Foi Possível Abrir o Resultado Aqui", `<p>${dados.pdf ? "O PDF está pronto e tem tudo o que encontramos." : "Tente abrir de novo em alguns minutos."}</p>
    ${dados.pdf ? `<a class="crAmarelo" href="${esc(dados.pdf.baixar)}" download>Baixar PDF</a>` : `<a class="crAmarelo" href="${esc(dados.url)}?estudio=1">Tentar de Novo</a>`}${PEDIDOS}`);
}

// ── O resultado ────────────────────────────────────────────────────────────

const CATEGORIA = { trabalhista: "certidoes" };
const categoria = parte => window.categoriasEstudio.icone(CATEGORIA[parte] || parte || "integridade");
const FILTROS = [["processo", "Processos"], ["divida", "Dívidas"], ["sancao", "Sanções"], ["nome", "Nomes a Confirmar"], ["cadastro", "Cadastro"]];
const SELOS = { restricao: "Restrição", alerta: "Conferir", neutro: "Informativo" };
const POR_VEZ = 10;
let r, porChave, fontes, filtro, mostrados, viu;

const fonteDe = chave => fontes.get(chave);
const marca = f => f ? `<span class="odLogo"><img src="${esc(f.marca)}" alt="" loading="lazy" decoding="async"></span>` : `<span class="odLogo crSemMarca">${icone(pj ? "empresa" : "pessoa")}</span>`;
const selo = a => a.tipo === "nome" ? "Confirmar" : SELOS[a.tom];
const tomDo = a => a.tipo === "nome" ? "conferir" : TOM[a.tom];
const chip = a => seloResultado({ estado: ESTADO[tomDo(a)], texto: selo(a), icone: tomDo(a) === "neutro" ? "olho" : "" });
// O nome vem em maiúsculas da origem: só ele muda de caixa.
const detalhe = a => {
  const pesquisado = a.tipo === "nome" && a.campos.find(([c]) => c === "Nome Pesquisado")?.[1];
  return pesquisado && a.detalhe.startsWith(pesquisado) ? nomear(pesquisado) + esc(a.detalhe.slice(pesquisado.length)) : esc(a.detalhe);
};
const item = a => `<button type="button" class="crItem" data-abrir="achado:${esc(a.chave)}">${marca(fonteDe(a.fonte))}
  <span class="crTexto"><b>${esc(a.titulo)}</b><span>${detalhe(a)}</span></span>${chip(a)}${svg("seta")}</button>`;
const semNada = f => !!r.tribunais && f.parte === "processos" && f.visual === "ok";
const cartao = f => `<button type="button" class="crFonte" data-tom="${f.visual}" data-abrir="fonte:${esc(f.chave)}">${marca(f)}
  <span class="crTexto"><small>${esc(f.nome)}</small><b>${esc(f.rotulo)}</b></span>${bola(f.visual)}</button>`;
const cartoes = lista => `<div class="crFontes">${lista.map(cartao).join("")}</div>`;
// Na gaveta, lista longa abre de dez em dez.
const restos = new Map();
const mostrarMais = n => `Mostrar Mais ${Math.min(POR_VEZ, n)}`;
function paginas(lista, um, classe) {
  if (!lista.length) return "";
  const id = String(restos.size);
  if (lista.length > POR_VEZ) restos.set(id, { lista: lista.slice(POR_VEZ), um });
  return `<div class="${classe}">${lista.slice(0, POR_VEZ).map(um).join("")}</div>${lista.length > POR_VEZ
    ? `<button type="button" class="odBotao crMaisDaLista" data-mais="${id}">${mostrarMais(lista.length - POR_VEZ)}</button>` : ""}`;
}
function maisDaLista(botao) {
  const resto = restos.get(botao.dataset.mais), lista = botao.previousElementSibling, de = lista.children.length;
  lista.insertAdjacentHTML("beforeend", resto.lista.splice(0, POR_VEZ).map(resto.um).join(""));
  if (resto.lista.length) botao.textContent = mostrarMais(resto.lista.length);
  else botao.remove();
  const novo = lista.children[de];
  if (!novo.matches("button")) novo.tabIndex = -1;
  novo.focus();
}

const CONVITES = { falta: "Ver Fontes", credito: "Ver Crédito" };
function passo(t, i) {
  const parte = t.achados.length ? porChave.get(t.achados[0])?.parte : t.chave === "falta" ? r.fontes.find(f => !f.respondeu)?.parte : "dividas";
  return `<button type="button" class="crPasso" data-abrir="passo:${i}">${t.chave === "credito" ? window.categoriasEstudio.icone("credito") : categoria(parte)}
    <span class="crTexto"><b>${esc(t.titulo)}</b><span>${esc(t.texto)}</span>${t.acao ? `<span class="crAcao">${esc(t.acao)}</span>` : ""}</span>
    <span class="odBotao principal">${CONVITES[t.chave] || (t.achados.length > 1 ? `Ver os ${t.achados.length}` : "Abrir")}</span>${svg("seta")}</button>`;
}

function achados() {
  const lista = r.achados.filter(a => !filtro || a.tipo === filtro);
  $("#crLista").innerHTML = lista.slice(0, mostrados).map(item).join("");
  const mais = $("#crMais");
  mais.hidden = lista.length <= mostrados;
  mais.textContent = `Mostrar Mais ${Math.min(POR_VEZ, lista.length - mostrados)}`;
}

// ── Quem manda na empresa ──────────────────────────────────────────────────

const daPessoa = nome => r.achados.filter(a => a.tipo === "nome" && a.campos.some(([c, v]) => c === "Nome Pesquisado" && v === nome));
// Só liga o que se sabe. Empresa indireta de pedido antigo não diz de quem é sócia: ela sai à parte.
function cadeia() {
  const c = r.cadeia, raiz = { filhos: new Map() }, soltas = [];
  const descer = caminho => caminho.slice(1).reduce((no, nome) => no.filhos.get(nome) || por(no, nome, { nome, tipo: "PJ", papel: "Empresa Sócia" }), raiz);
  const por = (no, chave, dele) => no.filhos.set(chave, { filhos: new Map(), ...dele }).get(chave);
  const pelosSocios = nome => c.pessoas.map(p => [p.caminho, p.caminho.indexOf(nome)]).filter(([, i]) => i > 0).map(([caminho, i]) => caminho.slice(0, i))[0];
  c.empresas.map((e, i) => ({ ...e, i })).sort((a, b) => a.nivel - b.nivel).forEach(e => {
    const dela = { nome: e.nome, tipo: "PJ", papel: "Empresa Sócia", ref: "empresa-" + e.i };
    const caminho = e.caminho || (e.nivel > 1 ? pelosSocios(e.nome) : [dados.alvo.nome]);
    if (!caminho) return soltas.push(dela);
    const pai = descer(caminho);
    por(pai, pai.filhos.has(e.nome) ? dela.ref : e.nome, dela);
  });
  // A chave é a posição na lista: dois sócios de mesmo nome são duas pessoas.
  c.pessoas.forEach((p, i) => por(descer(p.caminho), "pessoa-" + i, { nome: p.nome, tipo: p.tipo, papel: p.qualificacao, ref: "pessoa-" + i }));
  return { raiz, soltas };
}
function cartaoDoNo({ nome, tipo, papel, ref }) {
  const conferir = daPessoa(nome)[0];
  const dentro = `<span class="crIniciais" data-pessoa="${esc(tipo)}" ${conferir ? "data-conferir" : ""} aria-hidden="true">${esc(identidadeEstudio.iniciais(nome, tipo))}</span>
      <span class="crTexto"><b>${nomear(nome, tipo)}</b><small ${conferir ? "data-conferir" : ""}>${conferir ? "Confirmar Nome" : esc(papel || "Sócio")}</small></span>`;
  return ref ? `<button type="button" class="crNo" data-abrir="pessoa:${ref}">${dentro}</button>` : `<div class="crNo">${dentro}</div>`;
}
function arvore() {
  const { raiz, soltas } = cadeia();
  let fundo = 0, folhas = 0;
  const no = (este, nivel) => {
    fundo = Math.max(fundo, nivel);
    if (!este.filhos.size) folhas++;
    return `<li>${cartaoDoNo(este)}${ramos(este.filhos, nivel + 1)}</li>`;
  };
  const ramos = (filhos, nivel) => filhos.size ? `<ul>${[...filhos.values()].map(f => no(f, nivel)).join("")}</ul>` : "";
  const galhos = ramos(raiz.filhos, 1);
  return `<div class="crArvore" ${fundo <= 2 && folhas <= 6 ? "data-deitada" : ""}><div class="crNo"><span class="crIniciais" data-pessoa="PJ" aria-hidden="true">${esc(inicial)}</span>
    <span class="crTexto"><b>${esc(dados.alvo.nome)}</b><small>Empresa Consultada</small></span></div>${galhos}</div>${soltas.length ? `<div class="crIndiretas"><h3>Também na Cadeia</h3>
    <p>Sócias indiretas. Não sabemos de qual empresa.</p><ul>${soltas.map(e => `<li>${cartaoDoNo(e)}</li>`).join("")}</ul></div>` : ""}`;
}
function vinculos() {
  if (!pj) {
    return `<h2>Empresas Desta Pessoa</h2>${r.empresas.length ? `<ul class="crEmpresas">${r.empresas.map((e, i) => `<li><button type="button" class="crItem" data-abrir="empresa:${i}">
      <span class="crIniciais" data-pessoa="PJ" aria-hidden="true">${esc(identidadeEstudio.iniciais(e.nome, "PJ"))}</span><span class="crTexto"><b>${esc(e.nome)}</b><span>${esc(e.qualificacao || e.cnpj)}</span></span>
      ${e.encerrada ? seloResultado({ estado: "nao", texto: "Encerrada", icone: "olho" }) : ""}${svg("seta")}</button></li>`).join("")}</ul>` : `<p>${esc(r.partes[1].resposta)}.</p>`}`;
  }
  const c = r.cadeia;
  if (!c || c.falhou) return `<h2>Quem Manda na Empresa</h2><p class="crAviso">A busca dos sócios não respondeu. Peça o contrato social.</p>`;
  const avisos = [!c.completa && `Falta confirmar: ${(c.motivo || "a cadeia não foi fechada").replace(/\.$/, "")}.`, c.cortada && "Há mais sócios do que os mostrados aqui.", c.aviso];
  return `<h2>Quem Manda na Empresa</h2>${c.pessoas.length || c.empresas.length ? arvore() : "<p>Não encontramos os sócios desta empresa.</p>"}
    ${avisos.filter(Boolean).map((a, i) => `<p class="${i || c.completa ? "" : "crAviso"}">${esc(a)}</p>`).join("")}`;
}

const mudancas = () => `<h2>O Que Mudou</h2>${r.linha_do_tempo.length ? `<ol class="crTempo">${r.linha_do_tempo.map(l =>
  `<li ${/processo|dívida|sanção|cargo/i.test(l.texto) ? "data-conferir" : ""}><small>${esc(l.ano)}</small><b>${esc(l.texto)}</b></li>`).join("")}</ol>` : "<p>Nenhuma mudança com data conhecida.</p>"}`;

const reais = v => v == null || v === "" ? null : /^R\$/.test(v) ? v : window.moedaEstudio.formatarReais(Number(v));
function camposDoCredito() {
  const { score: s, renda, reunido } = r.credito;
  if (reunido) {
    const protestos = reunido.protestos;
    return [
      ["Dívidas sem Repetir", reunido.quantidade ? reais(reunido.total) : (reunido.nada && reunido.bases.every(b => b.respondeu) ? "Sem Registros" : "Sem Conclusão")],
      ["Credores", reunido.credores.length || null],
      ["Protestos", protestos ? [protestos.quantidade, reais(protestos.valor)].filter(v => v != null).join(", ") : "Sem Resposta"],
      ...reunido.bases.map(b => [b.nome, !b.consultada ? "Não Consultada" : (!b.respondeu ? "Sem Resposta" : (b.score ? "Score " + b.score.valor : "Score Não Informado"))]),
      ...(reunido.parcial ? [["Cobertura", "Total Parcial"]] : []),
    ];
  }
  const respondeu = s?.score != null || ["positiva", "negativa"].includes(s?.situacao);
  return [["Score", respondeu ? s.score : "Sem Resposta"], ["Faixa", s?.score_faixa],
    ["Negativações", !respondeu ? "Sem Resposta" : s.situacao === "negativa" ? "Nenhum Registro"
      : s.situacao !== "positiva" ? null : s.registros?.length ? plural(s.registros.length, "Registro", "Registros") : "Há Registros"],
    ["Valor Total", reais(s?.valor_total)], ...(renda ? [["Renda Estimada", reais(renda.renda_presumida)], ["Renda da Família", reais(renda.renda_familiar)]] : [])];
}

const vidro = (nome, acao, desenho) => `<button type="button" class="crVidro" data-act="${acao}">${icone(desenho)}${nome}</button>`;
const nada = r => naPrevia ? "Nenhum apontamento até agora." : r.totais.responderam === r.totais.total ? "Nenhum apontamento nas fontes consultadas." : "Nenhum apontamento nas fontes que responderam. Veja abaixo quem não respondeu.";
const SECOES = [["resposta", "Resposta", "doc"], ["achados", "Achados", "busca"], ["fontes", "Fontes", "list"], ["vinculos", pj ? "Sócios" : "Empresas", pj ? "users" : "empresa"], ["mudancas", "Mudanças", "clock"]];
const SITUACOES = [["", "Todas", () => true], ["conferir", "Conferir", f => ["conferir", "parar"].includes(f.visual)], ["sem", "Sem Resposta", f => !f.respondeu], ["ok", "Certo", f => f.visual === "ok"]];

function resultado() {
  r = dados.resultado;
  // Primeiro o que pede atenção, depois quem não respondeu.
  const ordem = ["parar", "conferir", "sem", "ok"];
  r.fontes.sort((a, b) => ordem.indexOf(a.visual) - ordem.indexOf(b.visual));
  porChave = new Map(r.achados.map(a => [a.chave, a]));
  fontes = new Map(r.fontes.map(f => [f.chave, f]));
  filtro = "";
  mostrados = POR_VEZ;
  viu = !r.tarefas.length;
  const { resposta, totais } = r;
  const tom = DO_CODIGO[resposta.codigo];
  const tipos = FILTROS.map(([tipo, nome]) => [tipo, nome, r.achados.filter(a => a.tipo === tipo).length]).filter(([, , n]) => n);
  const cortes = r.fontes.filter(f => f.parte === "processos" && f.respondeu && f.motivo);
  // Dezenas de tribunais sem processo ficam recolhidos: o que pede atenção vem antes deles.
  const semProcesso = r.fontes.filter(f => semNada(f)).length, dobrados = semProcesso > 12 ? semProcesso : 0;
  tela.innerHTML = `<nav class="odAbas colunas crAbas" aria-label="Partes do Relatório">${SECOES.map(([aba, nome, desenho]) =>
      `<button type="button" class="odAba" data-aba="${aba}">${icone(desenho)}${nome}</button>`).join("")}</nav>
    <section class="crPalco" data-secao="resposta" aria-label="Resposta"><div class="crDentro"><div class="crResposta">${identidade()}
      <p class="crPergunta">${esc(r.pergunta)}</p>
      <div class="crVeredito">${bola(tom, tom === "conferir" ? "lupa" : tom)}<h2 tabindex="-1">${esc(resposta.rotulo)}</h2></div>
      <p class="crFrase">${esc(resposta.frase)}</p>
      ${naPrevia ? `<div class="crEmCurso"><p class="crNota"><b></b> <span></span></p><div class="crVidros"><button type="button" class="crVidro" data-act="atualizar"></button></div><div class="crRede"></div></div>` : `
      <div class="crVidros">${dados.pdf ? vidro("Baixar PDF", "baixar", "download") : ""}${vidro("Pôr no Caso", "caso", "folder")}</div>`}
      ${dados.pdf_expirado ? "<p class=\"crNota\">O PDF saiu do ar pelo prazo de guarda. As respostas continuam aqui.</p>" : ""}
      ${dados.devolvido ? `<p class="crNota">${esc(dados.devolvido)} voltaram ao seu saldo pelo que não foi entregue.</p>` : ""}</div>${quadro(r.partes)}</div></section>
    <div class="crDentro crCorpo">
      ${r.tarefas.length ? `<section class="crCard crPassos" id="crPassos" data-secao="resposta"><header><h2 tabindex="-1">Próximos Passos</h2><span>${r.tarefas.length}</span></header>
        <div>${r.tarefas.map(passo).join("")}</div></section>` : ""}
      ${r.credito ? `<section class="crCard" data-secao="resposta"><header><h2>${r.credito.reunido ? "Crédito Completo" : r.credito.renda ? "Crédito e Renda" : "Crédito"}</h2>${(r.credito.reunido?.dividas ?? r.credito.score?.registros)?.length ? `<button type="button" class="odBotao" data-abrir="credito:">Ver Registros</button>` : ""}</header>${ficha(camposDoCredito())}</section>` : ""}
      <section class="crCard" data-secao="achados"><header><h2>Tudo Que Encontramos</h2></header>
        ${r.achados.length ? `<div class="odPilulas" role="group" aria-label="Filtrar">${[["", "Tudo", r.achados.length], ...tipos].map(([tipo, nome, n]) =>
          `<button type="button" class="odPilula" data-filtro="${tipo}" aria-pressed="${!tipo}">${nome} ${n}</button>`).join("")}</div>
          ${cortes.map(f => `<p class="crAviso">${esc(f.nome)}: ${esc(f.motivo)}</p>`).join("")}
          <div id="crLista"></div><button type="button" class="odBotao" id="crMais"></button>` : `<p>${nada(r)}</p>`}</section>
      <section class="crCard" id="crFontes" data-secao="fontes"><header><h2 tabindex="-1">O Que Cada Fonte Respondeu</h2><span>${totais.responderam} de ${totais.total}</span></header>
        <div class="odPilulas crSoCelular" role="group" aria-label="Filtrar Fontes">${SITUACOES.map(([chave, nome, vale]) => [chave, nome, r.fontes.filter(vale).length]).filter(([, , n]) => n)
          .map(([chave, nome, n]) => `<button type="button" class="odPilula" data-situacao="${chave}" aria-pressed="${!chave}">${nome} ${n}</button>`).join("")}</div>
        ${cartoes(r.fontes)}${dobrados ? `<button type="button" class="odBotao" id="crDobra">Ver as ${dobrados} Buscas Sem Processo</button>` : ""}</section>
      ${r.tribunais?.fora.length ? `<section class="crCard" data-secao="fontes"><header><h2>O Que Esta Busca Não Alcança</h2></header><ul class="crFora">${r.tribunais.fora.map(t => `<li>${esc(t)}</li>`).join("")}</ul></section>` : ""}
      <div class="crDois"><section class="crCard" data-secao="vinculos">${vinculos()}</section><section class="crCard" data-secao="mudancas">${mudancas()}</section></div>
    </div><div class="odBarraCelular"></div>`;
  pintar(r.partes, true);
  if (dobrados) dobrar(true);
  if (naPrevia) andamentoDaPrevia();
  if (r.achados.length) achados();
  irPara("resposta");
  barra();
}

function irPara(aba) {
  todos(".crAbas [data-aba]", tela).forEach(b => b.setAttribute("aria-pressed", String(b.dataset.aba === aba)));
  // No computador as seções ficam todas à vista; data-fora só esconde no celular.
  todos("[data-secao]", tela).forEach(s => s.toggleAttribute("data-fora", s.dataset.secao !== aba));
}
function rolar(alvo) {
  alvo.scrollIntoView({ block: "start" });
  $("h2", alvo).focus({ preventScroll: true });
}
// No celular: primeiro os passos, depois o PDF.
function barra() {
  if (naPrevia) {
    $(".odBarraCelular", tela).innerHTML = `<button type="button" class="odBotao principal grande" data-act="atualizar">${dados.estado === "pronto" ? "Ver Resultado" : "Atualizar"}</button>`;
    return;
  }
  const pdf = dados.pdf && (navigator.canShare ? [{ titulo: "Compartilhar", apoio: "Envie o PDF pelo celular.", icone: "upload", acao: "compartilhar" }] : []);
  $(".odBarraCelular", tela).innerHTML = (!viu ? `<button type="button" class="odBotao principal grande" data-act="passos">Próximos Passos</button>`
    : dados.pdf ? `<button type="button" class="odBotao principal grande" data-act="baixar">Baixar PDF</button>`
      : `<button type="button" class="odBotao principal grande" data-act="caso">Pôr no Caso</button>`)
    + window.acoesEstudio.montar(dados.alvo.nome || dados.alvo.documento, [
      dados.pdf && { titulo: "Baixar PDF", apoio: "Com os comprovantes que os órgãos emitem.", icone: "download", acao: "baixar" },
      ...(pdf || []), { titulo: "Pôr no Caso", apoio: "Junte a outras consultas.", icone: "folder", acao: "caso" }]);
}

// ── Os detalhes, na gaveta ─────────────────────────────────────────────────

const DUAS = 26;
function ficha(campos) {
  return `<dl class="crCampos">${campos.map(([rotulo, valor]) => {
    const texto = valor == null || valor === "" ? VAZIO : dia(valor);
    const largo = texto.length > DUAS || /^(Número|Classe|Vara|Órgão)/.test(rotulo);
    return `<div ${largo ? "data-largo" : ""}><dt>${esc(rotulo)}</dt><dd ${texto === VAZIO ? "data-vazio" : ""}>${/^(Nome|Razão)/.test(rotulo) ? nomear(texto, pj && /Razão|Informado/.test(rotulo) ? "PJ" : "") : esc(texto)}</dd></div>`;
  }).join("")}</dl>`;
}
const faixa = (tom, titulo, texto) => `<div class="crFaixa" data-tom="${tom}">${bola(tom === "neutro" ? "" : tom, tom === "neutro" ? "" : tom)}<p><b>${esc(titulo)}</b>${texto ? `<span>${esc(texto)}</span>` : ""}</p></div>`;
const secao = (titulo, corpo) => corpo ? `<section class="crBloco"><h3>${titulo}</h3>${corpo}</section>` : "";
const itens = lista => paginas(lista, item, "crItens");
const fontesNaGaveta = lista => paginas(lista, cartao, "crFontes");
const prova = f => f?.comprovante_url ? `<a class="odBotao principal grande" href="${esc(f.comprovante_url)}" target="_blank" rel="noopener">Ver Comprovante</a>` : "";
const verFontes = `<button type="button" class="odBotao grande" data-act="fontes">Ver Todas as Fontes</button>`;

// "Exequente: Fulano; Executado: Sicrano" vira uma linha por pessoa; outro formato continua como veio.
function partesDoProcesso(texto) {
  const lados = String(texto || "").split(";").map(p => p.trim()).filter(Boolean).map(p => /^([^:]{2,40}):\s*(.+)$/s.exec(p));
  return lados.length && lados.every(Boolean) ? `<ul class="crPartes">${lados.map(([, papel, nome]) =>
    `<li><span class="crIniciais" aria-hidden="true">${esc(identidadeEstudio.iniciais(nome, /\b(ltda|eireli|epp|s\/?a|s\.a\.?)$/i.test(nome.trim()) ? "PJ" : ""))}</span><p><b>${nomear(nome)}</b><small>${esc(papel)}</small></p></li>`).join("")}</ul>` : "";
}
const EXPLICA = {
  processo: a => a.lado ? `Quem foi consultado ${a.lado === "autora" ? "abriu" : "responde a"} este processo.` : "O tribunal não diz de que lado está o nome consultado.",
  nome: a => /Cargo/.test(a.titulo) ? "Ter cargo público não é irregular. Confirme se é a mesma pessoa." : "O nome bate, mas pode ser de outra pessoa. Confirme antes.",
  divida: () => "Peça o comprovante se já foi paga ou parcelada.",
};

// O processo do tribunal abre na gaveta comum. `lista` guarda os vizinhos da tela e onde a pessoa parou.
function processo(chave, lista) {
  lista.atual ??= chave;
  const abre = (lista.chaves || []).filter(c => porChave.get(c)?.processo);
  return { ids: abre.includes(chave) ? abre : [chave], id: lista.atual, tipo: pj ? "PJ" : "PF",
    async ler(id) {
      const dado = await pedir(`${dados.gaveta_processo}?chave=${encodeURIComponent(id)}`);
      dado.item.achado = id;
      return dado;
    },
    logo: item => marca(fonteDe(porChave.get(item.achado).fonte)),
    acoes(item) {
      const a = porChave.get(item.achado), f = fonteDe(a.fonte);
      lista.atual = a.chave;
      return (f ? `<button type="button" class="fqLinha" data-abrir="fonte:${esc(f.chave)}">${svg("doc")}Ver a Fonte</button>` : "")
        + (f?.comprovante_url ? `<a class="fqLinha" href="${esc(f.comprovante_url)}" target="_blank" rel="noopener">${svg("seta")}Ver Comprovante</a>` : "");
    } };
}

const VISTAS = {
  achado(chave, lista) {
    const a = porChave.get(chave);
    if (a.processo && dados.gaveta_processo && window.processoGaveta) return { processo: processo(chave, lista) };
    const f = fonteDe(a.fonte), mapa = Object.fromEntries(a.campos);
    const partes = partesDoProcesso(mapa.Partes), movimento = mapa["Última Movimentação"];
    const fora = [partes && "Partes", movimento && "Última Movimentação"];
    return { titulo: a.titulo, apoio: f?.nome || "Cadastro", selo: marca(f), html: `${faixa(tomDo(a), a.tipo === "nome" ? "Falta Confirmar" : selo(a), EXPLICA[a.tipo]?.(a))}
      ${ficha(a.campos.filter(([c]) => !fora.includes(c)))}${secao("Quem Está no Processo", partes)}
      ${movimento ? `<div class="crCinza"><small>Última Movimentação</small><b>${esc(dia(movimento))}</b></div>` : ""}`,
    pe: (f ? `<button type="button" class="odBotao grande" data-abrir="fonte:${esc(f.chave)}">Ver a Fonte</button>` : "") + prova(f) };
  },
  fonte(chave) {
    const f = fonteDe(chave), meus = r.achados.filter(a => a.fonte === chave);
    // A lista achou um sócio e não respondeu sobre a empresa: as duas coisas são ditas.
    const soSocio = !f.respondeu && f.visual !== "sem", n = new Set(meus.map(a => a.campos.find(([c]) => c === "Nome Pesquisado")?.[1])).size;
    const texto = soSocio ? `Sem resposta sobre a empresa. ${n > 1 ? `${n} sócios têm` : "Um sócio tem"} ${chave === "pep_cgu" ? "possível cargo público" : "nome parecido"}.`
      : f.respondeu ? f.motivo : f.motivo || "A fonte não respondeu. Isso não quer dizer nada consta.";
    return { titulo: f.rotulo, apoio: f.nome, selo: marca(f), html: `${faixa(f.visual, f.rotulo, texto)}
      ${!soSocio && f.rotulo !== f.do_alvo.rotulo ? `<p>Sobre ${esc(dados.alvo.nome)}: ${esc(f.do_alvo.rotulo)}.</p>` : ""}
      ${ficha([["Consultado em", f.em ? hora(f.em) : null], ...(f.versao ? [["Versão da Lista", f.versao]] : []), ["Comprovante", f.comprovante_url ? "Disponível" : "Sem Comprovante"]])}
      ${secao("O Que Encontramos", itens(meus))}`,
    pe: (/^https:\/\//.test(f.site || "") ? `<a class="odBotao grande" href="${esc(f.site)}" target="_blank" rel="noopener noreferrer">Abrir o Site</a>` : "") + (prova(f) || (f.site ? "" : verFontes)) };
  },
  parte(i) {
    const p = r.partes[i], minhas = r.fontes.filter(f => f.parte === p.chave);
    return { titulo: p.resposta, apoio: p.pergunta, html: `${faixa(p.tom, p.resposta, p.tom === "sem" ? "Sem resposta não quer dizer nada consta." : "")}
      ${secao("O Que Encontramos", itens(r.achados.filter(a => a.parte === p.chave)))}${secao("Fontes Desta Pergunta", fontesNaGaveta(minhas))}
      ${p.chave === "vinculos" ? `<div class="crBloco">${vinculos().replace("<h2>", "<h3>").replace("</h2>", "</h3>")}</div>` : ""}`, pe: verFontes };
  },
  passo(i, lista) {
    const t = r.tarefas[i];
    if (t.achados.length === 1) return VISTAS.achado(t.achados[0], lista);
    if (t.chave === "credito") return VISTAS.credito();
    const faltam = r.fontes.filter(f => !f.respondeu);
    return { titulo: t.titulo, apoio: "Próximos Passos", html: `<p>${esc(t.texto)}.</p>${t.acao ? `<div class="crCinza"><small>O Que Fazer</small><b>${esc(t.acao)}</b></div>` : ""}
      ${t.achados.length ? itens(t.achados.map(c => porChave.get(c)).filter(Boolean)) : secao("Fontes Sem Resposta", fontesNaGaveta(faltam))
        + secao("O Que Falta Confirmar", r.resposta.motivos.filter(m => m.tom === "neutro" && !m.fontes && !fontes.has(m.chave)).map(m => `<p>${esc(m.texto)}.</p>`).join(""))}`, pe: verFontes };
  },
  pessoa(ref) {
    // Em `nomes` vêm o alvo, as pessoas e as empresas, na mesma ordem da cadeia.
    const { pessoas, empresas } = r.cadeia, i = Number(ref.split("-")[1]), empresa = ref.startsWith("empresa");
    const p = empresa ? null : pessoas[i], e = empresa ? empresas[i] : null, n = r.nomes[1 + i + (empresa ? pessoas.length : 0)], { nome } = p || e;
    const meus = daPessoa(nome), listas = Object.entries(n?.listas || {});
    return { titulo: window.nomeEstudio(nome, e || n?.tipo === "PJ" ? "PJ" : ""), apoio: n?.papel || p?.qualificacao || "Empresa Sócia", html: `${meus.length ? itens(meus) : ""}
      ${ficha([e ? ["CNPJ", e.cnpj] : ["CPF", n?.mascara || p?.mascara], ["Entrada", p?.entrada], ["Qualificação", p?.qualificacao || n?.papel]])}
      ${(p || e).caminho?.length > 1 ? `<div class="crCinza"><small>Entra Pela</small><b>${(p || e).caminho.slice(1).map(c => esc(c)).join(", ")}</b></div>` : ""}
      ${secao("Listas Procuradas pelo Nome", listas.length ? `<ul class="crListas">${listas.map(([lista, l]) => `<li>${marca(fonteDe(r.listas[lista]))}<p><small>${esc(fonteDe(r.listas[lista])?.nome || "Lista")}</small><b>${esc(l.rotulo)}</b></p>
        ${bola(l.tom === "ok" ? "ok" : l.situacao === "positiva" ? "conferir" : "sem")}</li>`).join("")}</ul>` : "")}`, pe: verFontes };
  },
  empresa(i) {
    const e = r.empresas[i];
    return { titulo: e.nome, apoio: e.encerrada ? "Empresa Encerrada" : "Empresa", html: ficha([["CNPJ", e.cnpj], ["Situação", e.situacao], ["Qualificação", e.qualificacao], ["Entrada", e.entrada]]), pe: "" };
  },
  credito() {
    const registros = r.credito.reunido?.dividas ?? r.credito.score?.registros ?? [];
    return { titulo: "Registros de Crédito", apoio: r.credito.reunido ? "Crédito Completo" : r.credito.renda ? "Crédito e Renda" : "Crédito", html: ficha(camposDoCredito()) + secao("Quem Cobra", paginas(registros, x =>
      ficha([["Credor", x.credor ?? x.informante], ["Valor", reais(x.valor)], ["Data", x.data ?? x.data_debito]]), "crCobrancas")), pe: "" };
  },
};

// Cada detalhe aberto de dentro da gaveta volta para o anterior.
const pilha = [];
function mostrar(origem) {
  const { titulo, apoio, selo, html, pe, processo } = pilha.at(-1)();
  const voltar = pilha.length > 1 ? () => { pilha.pop(); mostrar(); } : null;
  if (processo) return window.processoGaveta.abrirProcesso({ ...processo, origem, voltar });
  const corpo = Object.assign(document.createElement("div"), { className: "crGaveta", innerHTML: html });
  const rodape = Object.assign(document.createElement("div"), { className: "crPe", innerHTML: pe });
  const molde = document.createElement("template");
  molde.innerHTML = selo || "";
  window.EstudioGaveta.abrir({ tamanho: "medio", titulo, apoio, selo: molde.content.firstElementChild, corpo, pe: rodape.childElementCount ? rodape : null, origem, voltar });
}
function abrir(endereco, origem) {
  const corte = endereco.indexOf(":"), vista = endereco.slice(0, corte), valor = endereco.slice(corte + 1);
  if (!origem.closest(".gaveta")) {
    pilha.length = 0;
    restos.clear();
  }
  const lista = { chaves: todos('[data-abrir^="achado:"]', origem.parentElement).map(b => b.dataset.abrir.slice(7)) };
  pilha.push(() => VISTAS[vista](valor, lista));
  mostrar(pilha.length > 1 ? undefined : origem);
}

const arquivo = pj ? "conhecer-empresa.pdf" : "conhecer-pessoa.pdf";
async function compartilhar() {
  try {
    const resposta = await fetch(dados.pdf.baixar);
    if (!resposta.ok) throw Error();
    const files = [new File([await resposta.blob()], arquivo, { type: "application/pdf" })];
    if (!navigator.canShare({ files })) throw Error();
    await navigator.share({ files }).catch(erro => {
      // O celular pede um toque novo quando o PDF demora a chegar.
      if (erro.name === "NotAllowedError") window.avisoEstudio("O PDF está pronto para enviar.", { acao: { rotulo: "Enviar", executar: () => navigator.share({ files }).catch(() => {}) } });
      else if (erro.name !== "AbortError") throw erro;
    });
  } catch {
    window.avisoEstudio("Não foi possível compartilhar. Baixe o PDF e envie o arquivo.", { estado: "falhou" });
  }
}
const ACOES = {
  // Com o relatório pronto, o resultado final já veio na última pergunta.
  atualizar(botao) {
    if (dados.estado !== "pronto") return abrirPrevia(botao);
    naPrevia = false;
    desenhar(true);
  },
  baixar() { Object.assign(document.createElement("a"), { href: dados.pdf.baixar, download: "" }).click(); },
  compartilhar,
  caso(botao) { window.EstudioAlvos.abrir({ valor: dados.alvo.documento, nome: dados.alvo.nome, origem: "caso", foco: botao }); },
  passos() {
    irPara("resposta");
    viu = true;
    barra();
    rolar($("#crPassos"));
  },
  fontes() {
    window.EstudioGaveta.dispensar();
    irPara("fontes");
    rolar($("#crFontes"));
  },
};

document.addEventListener("click", ({ target }) => {
  const alvo = seletor => target.closest(seletor);
  const dentro = alvo("#crTela, .crGaveta, .crPe, .pgAcoes");
  if (!dentro || (dados.estado !== "pronto" && !naPrevia)) return;
  const abre = alvo("[data-abrir]"), parte = alvo(".crQuadro [data-parte]"), acao = alvo("[data-act]"), aba = alvo("[data-aba]");
  const tipo = alvo("[data-filtro]"), situacao = alvo("[data-situacao]");
  if (alvo("[data-mais]")) maisDaLista(alvo("[data-mais]"));
  else if (abre) abrir(abre.dataset.abrir, abre);
  else if (parte && r) {
    const foco = todos(`.crFoco[data-parte="${parte.dataset.parte}"]`, tela).find(f => f.checkVisibility());
    abrir("parte:" + parte.dataset.parte, parte.matches(".crLinha") ? parte : foco);
  }
  else if (acao) ACOES[acao.dataset.act]?.(acao);
  else if (aba) {
    irPara(aba.dataset.aba);
    scrollTo(0, 0);
  } else if (tipo) {
    filtro = tipo.dataset.filtro;
    mostrados = POR_VEZ;
    marcar(tipo);
    achados();
  } else if (situacao) situar(situacao);
  else if (alvo("#crDobra")) {
    dobrar(false);
    todos("#crFontes .crFonte").find((_, i) => semNada(r.fontes[i])).focus();
  } else if (alvo("#crMais")) {
    const de = mostrados;
    mostrados += POR_VEZ;
    achados();
    $("#crLista").children[de]?.focus();
  }
});
const marcar = botao => todos(".odPilula", botao.parentElement).forEach(b => b.setAttribute("aria-pressed", String(b === botao)));
function dobrar(sim) {
  todos("#crFontes .crFonte").forEach((el, i) => el.toggleAttribute("data-dobrada", sim && semNada(r.fontes[i])));
  $("#crDobra").hidden = !sim;
}
function situar(botao) {
  marcar(botao);
  if ($("#crDobra")) dobrar(!botao.dataset.situacao);
  const vale = SITUACOES.find(([chave]) => chave === botao.dataset.situacao)[2];
  todos("#crFontes .crFonte").forEach((el, i) => { el.hidden = !vale(r.fontes[i]); });
}
// O filtro das fontes só existe no celular: ao girar para a tela larga, todas voltam.
celular.addEventListener("change", () => {
  const todas = $('[data-situacao=""]', tela);
  if (todas) situar(todas);
});
document.addEventListener("keydown", evento => {
  const fatia = evento.target.closest?.('.crFoco[role="button"]');
  if (!fatia || !["Enter", " "].includes(evento.key)) return;
  evento.preventDefault();
  abrir("parte:" + fatia.dataset.parte, fatia);
});

function desenhar(focar) {
  // O esqueleto da página tem as mesmas classes da espera: sai antes, para ela não se achar já desenhada.
  if (tela.hasAttribute("aria-busy")) tela.replaceChildren();
  tela.removeAttribute("aria-busy");
  const estado = naPrevia ? "pronto" : dados.estado;
  tela.dataset.estado = estado;
  ({ espera, nascimento, falhou, pronto: dados.resultado ? resultado : semResultado })[estado]();
  if (!focar) return;
  scrollTo(0, 0);
  $("h2", tela)?.focus({ preventScroll: true });
}
desenhar();
if (dados.estado === "espera") agendar();
