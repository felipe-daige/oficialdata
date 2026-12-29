// Conhecer Empresa e Conhecer Pessoa: os filtros de Relatórios e a gaveta do pedido, em três etapas.
// O preço, as fontes e a cobrança são do servidor (/app/relatorios); aqui ficam só as escolhas.
import { documentoValido } from "./estudio-alvo.js";
import { esc, formatar, icone, montar, pedir, reais } from "./estudio-alvo-ui.js";

const dados = JSON.parse(document.getElementById("conhecerDados").textContent);
const PEDIDOS = "/app/relatorios";
// Cada relação: rótulo, pergunta curta e sigla. A arte tem a chave dela.
const RELACOES = {
  cliente: ["Cliente", "Posso Aceitar?", "KYC"],
  fornecedor: ["Fornecedor", "Posso Contratar?", "KYS"],
  parceiro: ["Parceiro", "Posso Fechar?", "KYP"],
  devedor: ["Devedor", "Vale a Pena Cobrar?", ""],
};
const PESSOAS = {
  PJ: { titulo: "Conhecer Empresa", quem: "Quem É Esta Empresa para Você?", tipo: "cnpj", rotulo: "CNPJ", tamanho: 14,
    exemplo: "00.000.000/0000-00", arte: "empresa-partes", credito: ["Incluir Crédito", "Nota de crédito da empresa."] },
  PF: { titulo: "Conhecer Pessoa", quem: "Quem É Esta Pessoa para Você?", tipo: "cpf", rotulo: "CPF", tamanho: 11,
    exemplo: "000.000.000-00", arte: "pessoa-partes", credito: ["Incluir Crédito e Renda", "Nota de crédito e renda estimada."] },
};
// O exemplo da figura, na ordem das perguntas: o que a linha responde e o tom da parte.
const EXEMPLOS = {
  PJ: [["Sim, Há 10 Anos"], ["Ricardo e Beatriz"], ["Falta 1 Resposta", "sem"], ["Sim, 2 Vezes", "conferir"], ["Nada Consta"], ["1 Nome a Confirmar", "conferir"]],
  PF: [["Sim"], ["Sim, 2"], ["Sim, R$ 1.240", "conferir"], ["Nada Consta"], ["Nada Consta"], ["Nada Consta"]],
};
// Topo, lado claro, lado escuro e janela de cada parte da figura. Sem tom, vale o azul do desenho.
const TONS = { conferir: ["#ffdb7a", "#f7b51f", "#cf8a06", "#fff8e3"], sem: ["#5a6d8c", "#41526e", "#314058", "#22304a"] };
const MOTIVOS = [["Cadastro Novo", "M15 21v-2a5 5 0 0 0-5-5H7a5 5 0 0 0-5 5v2M12.500 7a4 4 0 1 1-8 0 4 4 0 0 1 8 0M19 8v6M22 11h-6"],
  ["Prevenção à Lavagem de Dinheiro", "M12 3 4 6v6c0 4.800 3.300 7.500 8 9 4.700-1.500 8-4.200 8-9V6ZM9 12l2 2 4-4"],
  ["Revisão de Cadastro", "M20 11a8 8 0 0 0-14.300-4L3 10M3 4v6h6M4 13a8 8 0 0 0 14.300 4L21 14M21 20v-6h-6"]];
const RESPOSTAS = [["Nada Contra", "#dfe9ff", "#1a4fd0", "m5 12.500 4.500 4.500L19 7.500"], ["Pontos de Atenção", "#ffc62e", "#0e1a2b", "M12 7v6.500M12 17.500h.01"],
  ["Restrição Encontrada", "#e5493c", "#fff", "M12 7v6.500M12 17.500h.01"], ["Falta Resposta", "#41526e", "#fff", "m4 4 16 16M8.500 5.600A9 9 0 0 1 21 12M5.500 8.500a9 9 0 0 0 10 11.800"]];
const LOGOS = ["mini/receita-federal.webp", "mini/pgfn.webp", "tcu.png", "mini/justica-trabalho.webp", "mini/ofac.webp"];
const OLHO = "M2.500 12c4-8 15-8 19 0-4 8-15 8-19 0ZM12 9a3 3 0 1 0 0 6 3 3 0 0 0 0-6";
const CERTO = "m5 12.500 4.500 4.500L19 7.500";

const svg = d => `<svg viewBox="0 0 24 24" aria-hidden="true"><path d="${d}"/></svg>`;
const arte = nome => `<svg class="conArte alvoArte" data-arte="${nome}" aria-hidden="true"><use href="${dados.cenas}#${nome}"/></svg>`;
const logo = arquivo => `<span class="conLogo"><img src="/images/orgaos/${arquivo}" alt="" width="18" height="18" decoding="async"></span>`;
const curto = valor => reais(valor).replace(",00", "");
const minimo = Number(document.querySelector('meta[name="finalidade-min"]')?.content) || 10;

const cores = (pessoa, comExemplo) => comExemplo ? EXEMPLOS[pessoa].flatMap(([, tom], i) =>
    tom ? "tlrn".split("").map((lado, j) => `--p${i}-${lado}:${TONS[tom][j]}`) : []).join(";") : "";
function linhas(pessoa, comExemplo) {
  return dados.perguntas[pessoa].map((pergunta, i) => {
    const [resposta, tom = "ok"] = EXEMPLOS[pessoa][i];
    return `<li style="--linha:${i}" class="${comExemplo ? tom : ""}">${pergunta}${comExemplo ? `<span>${resposta}</span>` : ""}</li>`;
  }).join("");
}
const figura = (pessoa, comExemplo) => `<div class="conCena conFigura" style="${cores(pessoa, comExemplo)}">${arte(PESSOAS[pessoa].arte)}<ol>${linhas(pessoa, comExemplo)}</ol></div>`;

function quadro(relacao) {
  return `<section class="conQuadro"><h3>${dados.relacoes[relacao]}</h3><p>A resposta será uma destas:</p>
    <ul>${RESPOSTAS.map(([nome, fundo, cor, d]) => `<li><span style="background:${fundo};color:${cor}">${svg(d)}</span>${nome}</li>`).join("")}</ul></section>`;
}

function abrirPedido(origem, pessoa, relacao = "cliente") {
  const p = PESSOAS[pessoa];
  const preco = dados.precos[pessoa];
  const ui = montar({ titulo: p.titulo, apoio: "Etapa 1, Escolher", origem });
  ui.tela.classList.add("conGaveta");
  const etapas = document.createElement("ol");
  etapas.className = "conEtapas";
  etapas.setAttribute("aria-label", "Etapas do Pedido");
  etapas.innerHTML = ["Escolher", "Conferir", "Justificar"].map(nome => `<li><span class="es-leitor">${nome}</span></li>`).join("");
  ui.g.el.querySelector(".corpo").before(etapas);

  // Tudo o que a pessoa escolheu. As etapas são redesenhadas daqui, então voltar não perde nada.
  const e = { relacao, documento: "", valor: "", uf: "", ufTocada: false, nome: "", credito: false, exemplo: false,
    motivo: MOTIVOS[0][0], outro: "", oferta: null };
  let vez = 0;

  const corpoPedido = extra => ({ tipo: "conhecer", relacao: e.relacao, documento: e.documento, credito: e.credito,
    ufs: e.uf ? [e.uf] : [], ...extra });
  const total = () => e.oferta?.preco.total ?? preco.preco + (e.credito ? preco.credito : 0);

  function rodape(acao, seguir, voltar) {
    const botao = Object.assign(document.createElement("button"), { type: "button", textContent: acao });
    botao.onclick = () => ui.executar(seguir, botao);
    let secundaria;
    if (voltar) {
      secundaria = Object.assign(document.createElement("button"), { type: "button", textContent: "Voltar", className: "odBotao" });
      secundaria.onclick = () => { if (!ui.tela.inert) voltar(); };
    }
    const pe = window.rodapePrecoEstudio({ campos: [{ rotulo: "Preço" + (e.credito ? ", com Crédito" : ""), valor: curto(total()) }], principal: botao, secundaria });
    secundaria?.classList.remove("odLink");
    pe.classList.add("conPe");
    pe.id = "conPe";
    ui.g.pe(pe);
    return botao;
  }

  function etapa(n, titulo, focar = true) {
    vez++;
    ui.erro();
    ui.g.el.querySelector("h2").textContent = titulo;
    ui.g.apoio(`Etapa ${n}, ${["Escolher", "Conferir", "Justificar"][n - 1]}`);
    [...etapas.children].forEach((item, i) => {
      item.classList.toggle("feito", i < n);
      if (i === n - 1) item.setAttribute("aria-current", "step");
      else item.removeAttribute("aria-current");
    });
    ui.g.el.querySelector(".corpo").scrollTop = 0;
    if (focar) ui.g.el.querySelector("h2").focus({ preventScroll: true });
  }

  // O erro fica no campo que o causou, e o foco vai para ele.
  function errar(campo, mensagem) {
    const lugar = ui.$(`#${campo}Erro`);
    lugar.textContent = mensagem || "";
    ui.$("#" + campo).toggleAttribute("aria-invalid", !!mensagem);
    if (!mensagem) return;
    ui.$("#" + campo).setAttribute("aria-invalid", "true");
    ui.$("#" + campo).focus();
  }

  function escolher(focar) {
    etapa(1, p.titulo, focar);
    ui.corpo.innerHTML = `<fieldset><legend><h3>${p.quem}</h3></legend><div class="conRelacoes">${Object.entries(RELACOES).map(([chave, [nome, pergunta, sigla]]) =>
      `<label><input type="radio" name="conRelacao" value="${chave}" ${chave === e.relacao ? "checked" : ""}>
        <span class="conCena">${arte(chave)}</span>${sigla ? `<span class="conSigla">${sigla}</span>` : ""}<span class="conMarca">${svg(CERTO)}</span>
        <span class="conNome"><b>${nome}</b><span>${pergunta}</span></span></label>`).join("")}</div></fieldset>
      <div class="conCampos">
        <div class="conCampo"><label for="conDocumento">${p.rotulo}</label><input id="conDocumento" type="text" autocomplete="off" spellcheck="false"
          ${pessoa === "PF" ? 'inputmode="numeric"' : ""} placeholder="${p.exemplo}" value="${esc(e.valor)}" aria-describedby="conDocumentoErro">
          <p class="conErro" id="conDocumentoErro" role="alert"></p></div>
        <div class="conCampo"><label for="conUf">Estado</label><select id="conUf" aria-describedby="conUfErro"><option value="">Escolha</option>
          ${Object.entries(dados.ufs).map(([uf, nome]) => `<option value="${uf}" ${uf === e.uf ? "selected" : ""}>${nome}</option>`).join("")}</select>
          <p class="conErro" id="conUfErro" role="alert"></p></div>
      </div>
      <div class="conAchado" role="status" hidden></div>`;
    const campo = ui.$("#conDocumento"), uf = ui.$("#conUf");
    ui.corpo.querySelectorAll('[name="conRelacao"]').forEach(radio => { radio.onchange = () => { e.relacao = radio.value; }; });
    uf.onchange = () => {
      e.uf = uf.value;
      e.ufTocada = true;
      errar("conUf");
    };
    campo.oninput = () => ler(campo);
    campo.onkeydown = evento => {
      if (evento.key !== "Enter") return;
      evento.preventDefault();
      ui.g.el.querySelector(".conPe .precoPrincipal").click();
    };
    achado();
    rodape("Continuar", seguir);
  }

  function achado() {
    const caixa = ui.$(".conAchado");
    if (!caixa) return;
    caixa.hidden = !e.nome;
    caixa.innerHTML = e.nome ? `<span class="conIniciais" aria-hidden="true">${esc(identidadeEstudio.iniciais(e.nome, p.tipo))}</span><b>${esc(e.nome)}</b>
      <span class="conEncontrada">${svg(CERTO)}Encontrada</span>` : "";
  }

  function ler(campo) {
    const limpo = campo.value.replace(/[^\da-z]/gi, "").toUpperCase();
    if (limpo.length === p.tamanho && documentoValido(limpo)) campo.value = formatar({ tipo: p.tipo, valor: limpo });
    e.valor = campo.value;
    errar("conDocumento");
    if (limpo === e.documento) return;
    e.documento = limpo;
    e.nome = "";
    e.oferta = null;
    if (!e.ufTocada) e.uf = ui.$("#conUf").value = "";
    achado();
    if (limpo.length === p.tamanho && documentoValido(limpo)) identificar();
  }

  // O nome aparece sem custo: a empresa vem do orçamento, com o estado da sede; a pessoa, da própria carteira.
  async function identificar() {
    const minha = ++vez;
    try {
      if (pessoa === "PF") {
        const r = await pedir("/alvos/previa", { valor: e.documento, tipo: "cpf" });
        if (minha !== vez || !ui.vigente()) return;
        e.nome = r.existente?.nome ? window.nomeEstudio(r.existente.nome, e.documento) : "";
      } else {
        const r = await pedir(PEDIDOS + "/orcamento", corpoPedido({ ufs: e.ufTocada && e.uf ? [e.uf] : [], credito: false }));
        if (minha !== vez || !ui.vigente()) return;
        identificada(r);
      }
      achado();
    } catch (erro) {
      if (minha !== vez || !ui.vigente()) return;
      if (/Receita Federal não conhece/.test(erro.message)) errar("conDocumento", erro.message);
    }
  }

  function identificada(r) {
    e.nome = r.identificacao.nome ? window.nomeEstudio(r.identificacao.nome, e.documento) : e.nome;
    if (!e.ufTocada && r.identificacao.uf) {
      e.uf = r.ufs[0];
      const uf = ui.$("#conUf");
      if (uf) uf.value = e.uf;
      if (uf) errar("conUf");
    }
  }

  async function seguir() {
    // O campo volta a aceitar foco antes de mostrar o erro nele.
    const recusar = (campo, mensagem) => { ui.tela.inert = false; errar(campo, mensagem); };
    if (e.documento.length !== p.tamanho || !documentoValido(e.documento)) {
      return recusar("conDocumento", e.documento.length === p.tamanho || !e.documento
        ? (e.documento ? `${p.rotulo} inválido. Confira os dígitos.` : `Digite o ${p.rotulo}.`)
        : `O ${p.rotulo} tem ${p.tamanho} dígitos. Confira o número.`);
    }
    if (pessoa === "PF" && !e.uf) return recusar("conUf", "Escolha o estado para buscar os processos.");
    vez++;
    try {
      e.oferta = await pedir(PEDIDOS + "/orcamento", corpoPedido());
    } catch (erro) {
      if (!ui.vigente()) return;
      if (e.credito && /[Cc]rédito|depósito/.test(erro.message)) {
        // O crédito saiu do ar entre uma etapa e outra: segue sem ele, e a etapa 2 diz por quê.
        e.credito = false;
        return seguir();
      }
      if (erro.status === 422) return recusar(/estado/.test(erro.message) ? "conUf" : "conDocumento", erro.message);
      throw erro;
    }
    if (!ui.vigente()) return;
    identificada(e.oferta);
    e.uf = e.oferta.ufs[0];
    conferir();
  }

  function conferir() {
    const { credito, fontes } = e.oferta;
    const [incluir, oque] = p.credito;
    etapa(2, "O Que Você Vai Receber");
    ui.corpo.innerHTML = `${quadro(e.relacao)}
      <section><div class="conTopo"><h3>6 Perguntas Respondidas</h3>
        <button type="button" class="odBotao" data-ver>${svg(OLHO)}<span></span></button></div><div data-figura>${figura(pessoa, e.exemplo)}</div></section>
      <section class="conPdf"><div class="conFolhas" aria-hidden="true"><i>${logo(LOGOS[3])}</i><i>${logo(LOGOS[0])}</i></div>
        <div><h3>PDF com Comprovantes</h3><p>Com os comprovantes que os órgãos emitem.</p>
        <div class="conLogos">${LOGOS.map(logo).join("")}<b data-fontes>${Number(fontes)} Fontes</b></div></div></section>
      <button type="button" class="conCredito" role="switch"><span><b>${incluir}${preco.credito ? ", + " + curto(preco.credito) : ""}</b>
        <span data-credito></span></span><span class="conChave"></span></button>`;
    const chave = ui.$(".conCredito"), ver = ui.$("[data-ver]");
    const desenhar = () => {
      ver.lastElementChild.textContent = e.exemplo ? "Esconder Exemplo" : "Ver Exemplo";
      // O desenho fica no lugar: só as cores e as respostas mudam, sem piscar.
      ui.$(".conFigura").style.cssText = cores(pessoa, e.exemplo);
      ui.$(".conFigura ol").innerHTML = linhas(pessoa, e.exemplo);
    };
    ver.onclick = () => { e.exemplo = !e.exemplo; desenhar(); };
    desenhar();
    let espera = null;
    const mostrar = motivo => {
      const fora = motivo || (credito.disponivel && preco.credito ? null : credito.motivo || "Crédito indisponível agora.");
      chave.setAttribute("aria-checked", String(e.credito));
      chave.toggleAttribute("aria-disabled", !!fora);
      if (fora) chave.setAttribute("aria-disabled", "true");
      ui.$("[data-credito]").textContent = fora || oque;
      ui.$("[data-fontes]").textContent = e.oferta.fontes + " Fontes";
      rodape("Continuar", async () => {
        await espera;
        if (ui.vigente()) justificar();
      }, () => escolher());
      return fora;
    };
    let fora = mostrar();
    const cotacoes = { [e.credito]: e.oferta };
    chave.onclick = () => {
      if (fora) return;
      e.credito = !e.credito;
      const pedida = e.credito;
      // O preço muda na hora; o do servidor confirma em seguida e é o que vale.
      e.oferta = cotacoes[pedida] || { ...e.oferta, preco: { total: e.oferta.preco.total + (pedida ? preco.credito : -preco.credito) } };
      mostrar();
      espera = null;
      if (cotacoes[pedida]) return;
      const minha = vez;
      const orcamento = pedir(PEDIDOS + "/orcamento", corpoPedido()).then(r => {
        // A resposta atrasada fica guardada, mas só vale se ainda for a da escolha atual.
        cotacoes[pedida] = r;
        if (minha !== vez || !ui.vigente() || e.credito !== pedida) return;
        e.oferta = r;
        mostrar();
      }, erro => {
        if (espera === orcamento) espera = null;
        if (minha !== vez || !ui.vigente() || e.credito !== pedida || cotacoes[pedida]) return;
        e.credito = !pedida;
        e.oferta = cotacoes[!pedida];
        if (erro.status === 422) fora = mostrar(erro.message);
        else {
          mostrar();
          ui.erro(erro.message);
        }
        throw erro;
      });
      espera = orcamento;
      espera.catch(() => {});
    };
  }

  function justificar() {
    etapa(3, "Por Que Está Consultando?");
    ui.corpo.innerHTML = `<div class="conMotivos" role="radiogroup" aria-label="Motivo da Consulta">${MOTIVOS.map(([motivo, d]) =>
      `<label><input type="radio" name="conMotivo" value="${motivo}" ${!e.outro && motivo === e.motivo ? "checked" : ""}>${svg(d)}${motivo}</label>`).join("")}</div>
      <div class="conCampo"><label for="conOutro">Outro Motivo</label><textarea id="conOutro" maxlength="2000" data-finalidade data-sem-contador data-sem-atalhos
        placeholder="Escreva com suas palavras" aria-describedby="conOutroErro">${esc(e.outro)}</textarea><p class="conErro" id="conOutroErro" role="alert"></p></div>
      <p class="rot">O motivo fica registrado no relatório.</p>`;
    const campo = ui.$("#conOutro");
    const radios = [...ui.corpo.querySelectorAll('[name="conMotivo"]')];
    radios.forEach(radio => {
      radio.onchange = () => {
        e.motivo = radio.value;
        e.outro = campo.value = "";
        errar("conOutro");
      };
    });
    // Escrever um motivo próprio solta o pronto; apagar o texto devolve o que estava marcado.
    campo.oninput = () => {
      e.outro = campo.value.trim() ? campo.value : "";
      radios.forEach(radio => { radio.checked = !e.outro && radio.value === e.motivo; });
      errar("conOutro");
    };
    rodapeFinal();
  }

  function rodapeFinal() {
    const saldo = document.body.dataset.saldo;
    if (saldo && Number(saldo) < total()) {
      const botao = Object.assign(document.createElement("button"), { type: "button" });
      const voltar = Object.assign(document.createElement("button"), { type: "button", textContent: "Voltar" });
      voltar.onclick = conferir;
      return ui.g.pe(window.rodapePedidoEstudio({ botao, custo: Math.round(total() * 100), secundaria: voltar }));
    }
    rodape("Consultar", consultar, conferir);
  }

  async function consultar() {
    const motivo = e.outro.trim() || e.motivo;
    if (motivo.length < minimo) {
      ui.tela.inert = false;
      return errar("conOutro", `Conte um pouco mais: são pelo menos ${minimo} letras.`);
    }
    let r;
    try {
      r = await pedir(PEDIDOS, corpoPedido({ finalidade: motivo, nome: e.nome || undefined, preco_confirmado: total() }));
    } catch (erro) {
      if (ui.vigente() && erro.preco) {
        // Nada foi cobrado: o rodapé passa a mostrar o preço novo e espera outra confirmação.
        e.oferta = { ...e.oferta, preco: erro.preco };
        rodapeFinal();
        ui.g.el.querySelector(".precoPrincipal").focus({ preventScroll: true });
      }
      if (ui.vigente() && /^Saldo insuficiente/.test(erro.message)) {
        const link = Object.assign(document.createElement("a"), { href: "/app/saldo", textContent: "Recarregar o Saldo" });
        ui.g.pe(window.rodapePrecoEstudio({ campos: [{ rotulo: "Preço", valor: curto(total()) }], principal: link }));
      }
      throw erro;
    }
    if (!ui.vigente()) return naLista(r);
    if (r.ja_aberto) return aberto(r);
    location.href = r.resultado_url;
    // Pedido feito: a gaveta segue travada até a tela do resultado chegar.
    await new Promise(() => {});
  }

  // Fechou a gaveta durante o envio: ninguém sai da página, e a lista ganha o pedido.
  async function naLista(r) {
    window.avisoEstudio(r.ja_aberto ? "Este pedido já estava aberto. Nada foi cobrado agora." : "Pedido feito. Ele está em Meus Pedidos.",
      { acao: { rotulo: "Abrir", executar: () => { location.href = r.resultado_url; } } });
    const resposta = await fetch(location.href, { cache: "no-store" }).catch(() => null);
    if (!resposta?.ok) return;
    const nova = new DOMParser().parseFromString(await resposta.text(), "text/html");
    const lista = nova.querySelector(".relPedidos");
    if (!lista) return;
    window.iconeEstudio.aplicar(lista);
    document.querySelector(".relPedidos").replaceWith(lista);
    document.getElementById("meusPedidos").replaceWith(nova.getElementById("meusPedidos"));
    window.consumoEstudio?.atualizar({ saldo: nova.querySelector(".studioPlan")?.dataset.saldo });
  }

  function aberto(r) {
    etapas.remove();
    ui.g.el.querySelector("h2").textContent = "Pedido em Andamento";
    ui.g.apoio(e.nome || e.valor);
    ui.corpo.innerHTML = `<section class="conQuadro" role="status"><h3>${esc(r.ja_aberto.pergunta)}</h3>
      <p>Já existe um pedido aberto deste ${p.rotulo}, com esta pergunta. Nada foi cobrado agora.</p></section>
      <dl class="conPedido"><div><dt>Estado</dt><dd>${esc(r.ja_aberto.estado)}</dd></div>
        <div><dt>Crédito</dt><dd>${r.ja_aberto.credito ? "Incluído" : "Não Incluído"}</dd></div></dl>`;
    const link = Object.assign(document.createElement("a"), { href: r.resultado_url, textContent: "Abrir o Pedido" });
    ui.g.pe(window.rodapePrecoEstudio({ principal: link }));
    link.focus();
  }

  escolher(false);
  ui.$("#conDocumento").focus({ preventScroll: true });
}

function abrirExemplo(origem, pessoa) {
  const ui = montar({ titulo: "Exemplo de Resposta", apoio: "Dados Fictícios", origem });
  ui.tela.classList.add("conGaveta");
  ui.corpo.innerHTML = `${quadro("cliente")}<section><h3>6 Perguntas Respondidas</h3>${figura(pessoa, true)}</section>`;
  const botao = Object.assign(document.createElement("button"), { type: "button", textContent: PESSOAS[pessoa].titulo });
  botao.onclick = () => abrirPedido(origem, pessoa);
  ui.g.pe(window.rodapePrecoEstudio({ principal: botao }));
}

const filtros = [...document.querySelectorAll("[data-filtro]")];
const filtro = () => filtros.find(b => b.getAttribute("aria-pressed") === "true").dataset.filtro;
document.addEventListener("click", evento => {
  const alvo = seletor => evento.target.closest(seletor);
  const pilula = alvo("[data-filtro]"), pedido = alvo("[data-conhecer]"), exemplo = alvo("[data-exemplo]");
  if (pilula) {
    filtros.forEach(b => b.setAttribute("aria-pressed", String(b === pilula)));
    for (const item of document.querySelectorAll("[data-para]")) {
      item.hidden = !!pilula.dataset.filtro && !item.dataset.para.split(" ").includes(pilula.dataset.filtro);
    }
  } else if (pedido) {
    // Cobrar Devedor vale para os dois: segue o filtro escolhido.
    const devedor = pedido.dataset.relacao === "devedor";
    abrirPedido(pedido, devedor && filtro() === "pessoa" ? "PF" : pedido.dataset.conhecer, pedido.dataset.relacao);
  } else if (exemplo) abrirExemplo(exemplo, filtro() === "pessoa" ? "PF" : "PJ");
});
