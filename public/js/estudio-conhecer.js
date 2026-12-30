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
  PJ: { titulo: "Conhecer Empresa", quem: "Quem É Esta Empresa para Você?", tipo: "cnpj", rotulo: "CNPJ",
    arte: "empresa-partes", credito: ["Incluir Crédito", "Nota de crédito da empresa."] },
  PF: { titulo: "Conhecer Pessoa", quem: "Quem É Esta Pessoa para Você?", tipo: "cpf", rotulo: "CPF",
    arte: "pessoa-partes", credito: ["Incluir Crédito e Renda", "Nota de crédito e renda estimada."] },
};
// O exemplo da figura, na ordem das perguntas: o que a linha responde e o tom da parte.
const EXEMPLOS = {
  PJ: [["Sim, Há 10 Anos"], ["Ricardo e Beatriz"], ["Falta 1 Resposta", "sem"], ["Sim, 2 Vezes", "conferir"], ["Nada Consta"], ["1 Nome a Confirmar", "conferir"]],
  PF: [["Sim"], ["Sim, 2"], ["Sim, R$ 1.240", "conferir"], ["Nada Consta"], ["Nada Consta"], ["Nada Consta"]],
};
// Topo, lado claro, lado escuro e janela de cada parte da figura. Sem tom, vale o azul do desenho.
const TONS = { conferir: ["#ffdb7a", "#f7b51f", "#cf8a06", "#fff8e3"], sem: ["#5a6d8c", "#41526e", "#314058", "#22304a"] };
const MOTIVOS = [["Cadastro Novo", "pessoa"], ["Prevenção à Lavagem de Dinheiro", "checagem"], ["Revisão de Cadastro", "renovar"]];
const RESPOSTAS = [["Nada Contra", "#dfe9ff", "#1a4fd0", "check"], ["Pontos de Atenção", "#ffc62e", "#0e1a2b", "conferir"],
  ["Restrição Encontrada", "#c9362a", "#fff", "fechar"], ["Falta Resposta", "#41526e", "#fff", "semResposta"]];
const LOGOS = ["mini/receita-federal.webp", "mini/pgfn.webp", "tcu.png", "mini/justica-trabalho.webp", "mini/ofac.webp"];

const arte = nome => `<svg class="conArte alvoArte" data-arte="${nome}" aria-hidden="true"><use href="${dados.cenas}#${nome}"/></svg>`;
const logo = arquivo => `<span class="conLogo"><img src="/images/orgaos/${arquivo}" alt="" width="18" height="18" decoding="async"></span>`;
const quantos = n => n + (n === 1 ? " Relatório" : " Relatórios");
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
    <ul>${RESPOSTAS.map(([nome, fundo, cor, d]) => `<li><span style="background:${fundo};color:${cor}">${icone(d)}</span>${nome}</li>`).join("")}</ul></section>`;
}

// `fichas`: as escolhidas na lista. Sem nenhuma, a pessoa digita o CPF ou CNPJ. Duas ou mais viram um pedido só,
// com um relatório para cada, e o servidor cobra a soma de uma vez.
function abrirPedido(origem, { relacao = "cliente", fichas = [] } = {}) {
  let pessoa = fichas[0]?.tipo || "PJ";
  const digitar = !fichas.length;
  const varias = () => fichas.length > 1;
  const tiposDe = lista => [...new Set(lista.map(f => f.tipo))];
  const titulo = () => varias() ? `Conhecer ${fichas.length} Fichas` : digitar && !e.documento ? "Conhecer" : PESSOAS[pessoa].titulo;
  const ui = montar({ titulo: "Conhecer", apoio: "Etapa 1, Escolher", origem });
  ui.tela.classList.add("conGaveta");
  const etapas = document.createElement("ol");
  etapas.className = "conEtapas";
  etapas.setAttribute("aria-label", "Etapas do Pedido");
  etapas.innerHTML = ["Escolher", "Conferir", "Justificar"].map(nome => `<li><span class="es-leitor">${nome}</span></li>`).join("");
  ui.g.el.querySelector(".corpo").before(etapas);

  // Tudo o que a pessoa escolheu. As etapas são redesenhadas daqui, então voltar não perde nada.
  const e = { relacao, documento: "", valor: "", nome: "", credito: false, exemplo: false,
    motivo: MOTIVOS[0][0], outro: "", oferta: null, grupo: "", escolha: "" };
  let vez = 0;
  function umaFicha() {
    const [ficha] = fichas;
    if (varias() || !ficha) return;
    pessoa = ficha.tipo;
    Object.assign(e, { documento: ficha.documento, valor: ficha.formatado, nome: ficha.nome });
  }
  umaFicha();

  const creditoCompleto = Boolean(dados.precos.PF.credito_completo || dados.precos.PJ.credito_completo);
  const opcaoCredito = (ativo = e.credito) => creditoCompleto ? { credito_completo: ativo } : { credito: ativo };
  const corpoPedido = extra => ({ tipo: "conhecer", relacao: e.relacao, documento: e.documento, ...opcaoCredito(), ...extra });
  // As que entram na conta: antes de o servidor responder, todas.
  const pagas = () => !varias() ? [{ tipo: pessoa }] : e.oferta?.itens.filter(i => !i.erro && !i.aberto) || fichas;
  const adicional = () => pagas().reduce((soma, f) => soma + (dados.precos[f.tipo].credito || 0), 0);
  const total = () => e.oferta?.preco.total ?? pagas().reduce((soma, f) => soma + dados.precos[f.tipo].preco, 0) + (e.credito ? adicional() : 0);
  async function cotar() {
    if (!varias()) return pedir(PEDIDOS + "/orcamento", corpoPedido());
    const r = await pedir(PEDIDOS + "/varios/orcamento", { relacao: e.relacao, ...opcaoCredito(), documentos: fichas.map(f => f.documento) });
    return { ...r, preco: { total: r.total, credito_completo: r.credito_completo } };
  }

  function rodape(acao, seguir, voltar) {
    const botao = Object.assign(document.createElement("button"), { type: "button", textContent: acao });
    if (pagas().length) botao.onclick = () => ui.executar(seguir, botao);
    else botao.disabled = true;
    let secundaria;
    if (voltar) {
      secundaria = Object.assign(document.createElement("button"), { type: "button", textContent: "Voltar", className: "odBotao" });
      secundaria.onclick = () => { if (!ui.tela.inert) voltar(); };
    }
    const campos = [{ rotulo: (varias() ? quantos(pagas().length) : "Preço") + (e.credito && !creditoCompleto ? ", com Crédito" : ""), valor: curto(total()) }];
    if (creditoCompleto && e.credito) {
      const acrescimo = e.oferta?.preco.credito_completo ?? adicional();
      campos.unshift({ rotulo: "Crédito Completo", valor: curto(acrescimo) });
      campos[1].rotulo = "Total";
    }
    const pe = window.rodapePrecoEstudio({ campos, principal: botao, secundaria });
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
    etapa(1, titulo(), focar);
    ui.corpo.innerHTML = `${digitar ? "" : `<ul class="conEscolhidas">${fichas.map(f => linhaFicha(f, PESSOAS[f.tipo].titulo,
      `<button type="button" class="conTirar" data-tirar="${f.documento}" aria-label="Retirar ${esc(f.nome || f.formatado)}">${icone("fechar")}</button>`)).join("")}</ul>`}
      <fieldset><legend><h3>${varias() ? "Quem São para Você?" : digitar && !e.documento ? "Quem É para Você?" : PESSOAS[pessoa].quem}</h3></legend><div class="conRelacoes">${Object.entries(RELACOES).map(([chave, [nome, pergunta, sigla]]) =>
      `<label><input type="radio" name="conRelacao" value="${chave}" ${chave === e.relacao ? "checked" : ""}>
        <span class="conCena">${arte(chave)}</span>${sigla ? `<span class="conSigla">${sigla}</span>` : ""}<span class="conMarca">${icone("check")}</span>
        <span class="conNome"><b>${nome}</b><span>${pergunta}</span></span></label>`).join("")}</div></fieldset>
      ${digitar ? `<div class="conCampos">
        <div class="conCampo"><label for="conDocumento">CPF ou CNPJ</label><input id="conDocumento" type="text" autocomplete="off" spellcheck="false"
          placeholder="000.000.000-00" value="${esc(e.valor)}" aria-describedby="conDocumentoErro">
          <p class="conErro" id="conDocumentoErro" role="alert"></p></div>
      </div>
      <div class="conAchado" role="status" hidden></div>` : ""}`;
    ui.corpo.querySelectorAll('[name="conRelacao"]').forEach(radio => { radio.onchange = () => { e.relacao = radio.value; }; });
    ui.corpo.querySelectorAll("[data-tirar]").forEach(botao => { botao.onclick = () => tirar(botao.dataset.tirar); });
    const campo = ui.$("#conDocumento");
    if (campo) {
      campo.oninput = () => ler(campo);
      campo.onkeydown = evento => {
        if (evento.key !== "Enter") return;
        evento.preventDefault();
        ui.g.el.querySelector(".conPe .precoPrincipal").click();
      };
      achado();
    }
    rodape("Continuar", seguir);
  }

  function linhaFicha(f, apoio, fim) {
    return `<li>${identidadeEstudio.letras(f.nome, f.tipo)}<span class="conQuem"><b>${esc(f.nome || f.formatado)}</b><span>${esc(apoio)}</span></span>${fim}</li>`;
  }

  function tirar(documento) {
    const lugar = fichas.findIndex(f => f.documento === documento);
    fichas = fichas.filter(f => f.documento !== documento);
    lista.retirar(documento);
    if (!fichas.length) return ui.g.fechar();
    e.oferta = null;
    umaFicha();
    escolher(false);
    [...ui.corpo.querySelectorAll("[data-tirar]")][Math.min(lugar, fichas.length - 1)].focus();
  }

  function achado(buscando = false) {
    const caixa = ui.$(".conAchado");
    if (!caixa) return;
    caixa.hidden = !e.nome && !buscando;
    caixa.innerHTML = buscando ? `<span class="es-leitor">Procurando a empresa</span>${esqueletoEstudio.caixa(44, 44, "50%")}<b>${esqueletoEstudio.barra("70%", 16)}</b>` : e.nome ? `<span class="conIniciais" aria-hidden="true">${esc(identidadeEstudio.iniciais(e.nome, PESSOAS[pessoa].tipo))}</span><b>${esc(e.nome)}</b>
      <span class="conEncontrada">${icone("check")}Encontrada</span>` : "";
  }

  const tamanhos = { 11: "PF", 14: "PJ" };
  function ler(campo) {
    const limpo = campo.value.replace(/[^\da-z]/gi, "").toUpperCase();
    const completo = !!tamanhos[limpo.length] && documentoValido(limpo);
    if (completo) pessoa = tamanhos[limpo.length];
    if (completo) campo.value = formatar({ tipo: PESSOAS[pessoa].tipo, valor: limpo });
    e.valor = campo.value;
    errar("conDocumento");
    if (limpo === e.documento) return;
    e.documento = limpo;
    e.nome = "";
    e.oferta = null;
    achado();
    if (completo) identificar();
  }

  // O nome aparece sem custo: a empresa vem do orçamento; a pessoa, da própria carteira.
  async function identificar() {
    const minha = ++vez;
    // O nome da pessoa quase nunca está na carteira: só a empresa mostra que está sendo procurada.
    achado(pessoa === "PJ");
    try {
      if (pessoa === "PF") {
        const r = await pedir("/alvos/previa", { valor: e.documento, tipo: "cpf" });
        if (minha !== vez || !ui.vigente()) return;
        e.nome = r.existente?.nome ? window.nomeEstudio(r.existente.nome, e.documento) : "";
      } else {
        const r = await pedir(PEDIDOS + "/orcamento", corpoPedido(opcaoCredito(false)));
        if (minha !== vez || !ui.vigente()) return;
        identificada(r);
      }
      achado();
    } catch (erro) {
      if (minha !== vez || !ui.vigente()) return;
      achado();
      if (/Receita Federal não conhece/.test(erro.message)) errar("conDocumento", erro.message);
    }
  }

  function identificada(r) {
    e.nome = r.identificacao.nome ? window.nomeEstudio(r.identificacao.nome, e.documento) : e.nome;
  }

  async function seguir() {
    // O campo volta a aceitar foco antes de mostrar o erro nele.
    const recusar = (campo, mensagem) => { ui.tela.inert = false; errar(campo, mensagem); };
    if (digitar && (!tamanhos[e.documento.length] || !documentoValido(e.documento))) {
      return recusar("conDocumento", !e.documento ? "Digite o CPF ou CNPJ."
        : tamanhos[e.documento.length] ? `${PESSOAS[tamanhos[e.documento.length]].rotulo} inválido. Confira os dígitos.` : "O CPF tem 11 dígitos e o CNPJ tem 14. Confira o número.");
    }
    vez++;
    try {
      e.oferta = await cotar();
    } catch (erro) {
      if (!ui.vigente()) return;
      if (e.credito && /[Cc]rédito|depósito/.test(erro.message)) {
        // O crédito saiu do ar entre uma etapa e outra: segue sem ele, e a etapa 2 diz por quê.
        e.credito = false;
        return seguir();
      }
      if (digitar && erro.status === 422) return recusar("conDocumento", erro.message);
      throw erro;
    }
    if (!ui.vigente()) return;
    if (!varias()) identificada(e.oferta);
    conferir();
  }

  function conferir() {
    const { credito } = e.oferta;
    const tipos = tiposDe(pagas());
    // Empresas e pessoas juntas: as pílulas trocam a figura e as fontes.
    let vendo = tipos.includes(e.vendo) ? e.vendo : tipos[0] || pessoa;
    const [incluir, oque] = creditoCompleto ? ["Incluir Crédito Completo", "Boa Vista, Serasa e Quod, sem Repetir"] : tipos.length > 1 ? ["Incluir Crédito", "Nota de crédito de todos e renda das pessoas."] : PESSOAS[vendo].credito;
    const fora = !varias() ? [] : e.oferta.itens.filter(i => i.erro || i.aberto);
    const fontesDe = () => (varias() ? e.oferta.fontes[vendo] : e.oferta.fontes) || 0;
    etapa(2, "O Que Você Vai Receber");
    ui.corpo.innerHTML = `${fora.length ? `<section class="conFora"><h3>Fora Deste Pedido</h3><ul class="conEscolhidas">${fora.map(i => {
      const ficha = fichas.find(f => f.documento === i.documento);
      return linhaFicha(ficha, i.aberto ? "Já Tem Pedido Aberto" : i.erro, i.aberto ? `<a href="${esc(i.aberto.resultado_url)}">Abrir</a>` : "");
    }).join("")}</ul></section>` : ""}${tipos.length ? quadro(e.relacao) : ""}
      ${tipos.length > 1 ? `<div class="odPilulas" role="group" aria-label="Ver o Relatório de">${[["PJ", "Empresas"], ["PF", "Pessoas"]].map(([tipo, nome]) =>
        `<button type="button" class="odPilula" data-vendo="${tipo}" aria-pressed="${tipo === vendo}">${nome}</button>`).join("")}</div>` : ""}
      ${tipos.length ? `<section><div class="conTopo"><h3>6 Perguntas Respondidas</h3>
        <button type="button" class="odBotao" data-ver>${icone("olho")}<span></span></button></div><div data-figura>${figura(vendo, e.exemplo)}</div></section>
      <section class="conPdf"><div class="conFolhas" aria-hidden="true"><i>${logo(LOGOS[3])}</i><i>${logo(LOGOS[0])}</i></div>
        <div><h3>PDF com Comprovantes</h3><p>Com os comprovantes que os órgãos emitem.</p>
        <div class="conLogos">${LOGOS.map(logo).join("")}<b data-fontes></b></div></div></section>
      <p class="rot">${varias() ? "Procuramos processos no Brasil todo. Os relatórios saem aos poucos, e avisamos por e-mail quando todos terminarem."
        : "Procuramos processos no Brasil todo. Costuma levar até uma hora, e avisamos por e-mail quando ficar pronto."}</p>
      <button type="button" class="conCredito" role="switch"><span><b>${incluir}${dados.precos[vendo].credito ? `, <span class="conMais">+ ${curto(dados.precos[vendo].credito)}${varias() ? " em Cada" : ""}</span>` : ""}</b>
        <span data-credito></span></span><span class="conChave"></span></button>
      ${dados.creditoRestrito?.estado === "restrita" ? `<div class="conCredito odLinhaRestrita">
        <b>Incluir Crédito Completo</b>${window.acessoRestrito(dados.creditoRestrito, "Crédito Completo")}</div>` : ""}` : ""}`;
    if (!tipos.length) return rodape("Continuar", null, () => escolher());
    const chave = ui.$("button.conCredito"), ver = ui.$("[data-ver]");
    const desenhar = () => {
      ver.lastElementChild.textContent = e.exemplo ? "Esconder Exemplo" : "Ver Exemplo";
      // O desenho fica no lugar: só as cores e as respostas mudam, sem piscar.
      ui.$(".conFigura").style.cssText = cores(vendo, e.exemplo);
      ui.$(".conFigura ol").innerHTML = linhas(vendo, e.exemplo);
    };
    ui.corpo.querySelectorAll("[data-vendo]").forEach(pilula => {
      pilula.onclick = () => {
        e.vendo = vendo = pilula.dataset.vendo;
        ui.corpo.querySelectorAll("[data-vendo]").forEach(b => b.setAttribute("aria-pressed", String(b === pilula)));
        ui.$("[data-figura]").innerHTML = figura(vendo, e.exemplo);
        ui.$("[data-fontes]").textContent = fontesDe() + " Fontes";
      };
    });
    ver.onclick = () => { e.exemplo = !e.exemplo; desenhar(); };
    desenhar();
    let espera = null;
    const mostrar = motivo => {
      const impede = motivo || ((creditoCompleto ? tipos.every(t => dados.precos[t].credito != null) : credito.disponivel && adicional()) ? null : (creditoCompleto ? null : credito.motivo) || "Crédito Indisponível Agora.");
      chave.setAttribute("aria-checked", String(e.credito));
      chave.toggleAttribute("aria-disabled", !!impede);
      if (impede) chave.setAttribute("aria-disabled", "true");
      ui.$("[data-credito]").textContent = impede || oque;
      ui.$("[data-fontes]").textContent = fontesDe() + " Fontes";
      rodape("Continuar", async () => {
        await espera;
        if (ui.vigente()) justificar();
      }, () => escolher());
      return impede;
    };
    let impedido = mostrar();
    const cotacoes = { [e.credito]: e.oferta };
    chave.onclick = () => {
      if (impedido) return;
      e.credito = !e.credito;
      const pedida = e.credito;
      // O preço muda na hora; o do servidor confirma em seguida e é o que vale.
      e.oferta = cotacoes[pedida] || { ...e.oferta, preco: { total: e.oferta.preco.total + (pedida ? adicional() : -adicional()) } };
      mostrar();
      espera = null;
      if (cotacoes[pedida]) return;
      const minha = vez;
      const orcamento = cotar().then(r => {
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
        if (erro.status === 422) impedido = mostrar(erro.message);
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
      `<label><input type="radio" name="conMotivo" value="${motivo}" ${!e.outro && motivo === e.motivo ? "checked" : ""}>${icone(d)}${motivo}</label>`).join("")}</div>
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
    rodape(varias() ? `Pedir ${quantos(pagas().length)}` : "Consultar", consultar, conferir);
  }

  async function consultar() {
    const motivo = e.outro.trim() || e.motivo;
    if (motivo.length < minimo) {
      ui.tela.inert = false;
      return errar("conOutro", `Conte um pouco mais: são pelo menos ${minimo} letras.`);
    }
    let r;
    try {
      if (varias()) return await pedirVarias(motivo);
      r = await pedir(PEDIDOS, corpoPedido({ finalidade: motivo, nome: e.nome || undefined, preco_confirmado: total() }));
    } catch (erro) {
      if (ui.vigente() && erro.preco) {
        // Nada foi cobrado: o rodapé passa a mostrar o preço novo e espera outra confirmação.
        e.oferta = { ...e.oferta, preco: { ...e.oferta.preco, ...erro.preco } };
        rodapeFinal();
        ui.g.el.querySelector(".precoPrincipal").focus({ preventScroll: true });
      }
      if (ui.vigente() && /^Saldo insuficiente/.test(erro.message)) {
        const link = Object.assign(document.createElement("a"), { href: "/app/investigacao/estudio#conta/saldo/depositar", textContent: "Recarregar o Saldo" });
        ui.g.pe(window.rodapePrecoEstudio({ campos: [{ rotulo: "Preço", valor: curto(total()) }], principal: link }));
      }
      throw erro;
    }
    if (!ui.vigente()) return naLista(r.ja_aberto ? "Este pedido já estava aberto. Nada foi cobrado agora." : "Pedido feito. Ele está em Meus Pedidos.",
      { rotulo: "Abrir", executar: () => { location.href = r.resultado_url; } });
    if (r.ja_aberto) return aberto(r);
    location.href = r.resultado_url;
    // Pedido feito: a gaveta segue travada até a tela do resultado chegar.
    await new Promise(() => {});
  }

  // O mesmo pedido enviado de novo leva o mesmo `grupo`, e o servidor não cobra duas vezes.
  async function pedirVarias(motivo) {
    const alvos = pagas().map(i => ({ documento: i.documento, nome: i.nome || fichas.find(f => f.documento === i.documento).nome || undefined }));
    const escolha = JSON.stringify([alvos.map(a => a.documento), e.relacao, e.credito]);
    if (escolha !== e.escolha) Object.assign(e, { escolha, grupo: crypto.randomUUID() });
    const r = await pedir(PEDIDOS + "/varios", { relacao: e.relacao, ...opcaoCredito(), finalidade: motivo, grupo: e.grupo, total_confirmado: total(), alvos });
    if (ui.vigente()) ui.g.fechar();
    lista.limpar();
    lista.carregar();
    const n = r.pedidos.length;
    await naLista(n === 1 ? "1 relatório pedido. Avisamos por e-mail quando terminar." : `${n} relatórios pedidos. Avisamos por e-mail quando todos terminarem.`);
  }

  // Ninguém sai da página, e Meus Pedidos ganha o que foi pedido.
  async function naLista(mensagem, acao) {
    window.avisoEstudio(mensagem, { acao });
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
      <p>Já existe um pedido aberto deste ${PESSOAS[pessoa].rotulo}, com esta pergunta. Nada foi cobrado agora.</p></section>
      <dl class="conPedido"><div><dt>Crédito</dt><dd>${r.ja_aberto.credito ? "Incluído" : "Não Incluído"}</dd></div></dl>`;
    const link = Object.assign(document.createElement("a"), { href: r.resultado_url, textContent: "Abrir o Pedido" });
    ui.g.pe(window.rodapePrecoEstudio({ principal: link }));
    link.focus();
  }

  escolher(false);
  (ui.$("#conDocumento") || ui.g.el.querySelector("h2")).focus({ preventScroll: true });
}

function abrirExemplo(origem, pessoa) {
  const ui = montar({ titulo: "Exemplo de Resposta", apoio: "Dados Fictícios", origem });
  ui.tela.classList.add("conGaveta");
  ui.corpo.innerHTML = `${quadro("cliente")}<section><h3>6 Perguntas Respondidas</h3>${figura(pessoa, true)}</section>`;
  const botao = Object.assign(document.createElement("button"), { type: "button", textContent: "Fechar" });
  botao.onclick = () => ui.g.fechar();
  ui.g.pe(window.rodapePrecoEstudio({ principal: botao }));
}

// A lista de fichas é a de Consultas, sobre a mesma marcação e a mesma folha. Aqui ela só soma os relatórios.
const lugar = document.getElementById("conFichas");
const shadow = lugar.attachShadow({ mode: "open" });
shadow.append(document.getElementById("conFichasTemplate").content);
const noLugar = id => shadow.getElementById(id);
const tema = () => shadow.querySelector(".surface").classList.toggle("dark", document.body.classList.contains("dark"));
new MutationObserver(tema).observe(document.body, { attributeFilter: ["class"] });
tema();

const cartoes = [...document.querySelectorAll("[data-conhecer]")];
const marcado = tipo => cartoes.some(c => c.dataset.conhecer === tipo && c.getAttribute("aria-pressed") === "true");
const relatorios = new Map();
const lista = window.fichasEstudio({
  shadow,
  api: caminho => pedir(caminho),
  resolverPessoas: pessoas => pedir("/consultas/alvos", { previa: true, pessoas: pessoas.map(({ id, documento }) => ({ id: id || undefined, documento })) }),
  toast: window.avisoEstudio,
  parametros: { relatorios: 1 },
  aoIncorporar: p => relatorios.set(p.documento, p.relatorio),
  apoio(j) {
    const r = relatorios.get(lista.people[j][3]);
    return `<span class="peek emptyPeek">${icone("clock")}<span>${!r ? "Sem Relatório Ainda" : r.aberto ? "Relatório em Andamento" : "Relatório de " + dataEstudio.quando(r.quando, true)}</span></span>`;
  },
  aoMudar: somar,
  verFicha: ({ id }) => window.open(`/app/investigacao/estudio#perfil/${Number(id)}`, "_blank", "noopener"),
});
const compativeis = () => lista.escolhidas().filter(f => marcado(f.tipo));

function somar() {
  const { btn } = lista.html;
  const fichas = compativeis(), faltam = lista.escolhidas().filter(f => !marcado(f.tipo));
  const quantidade = fichas.length ? quantos(fichas.length) : lista.who.length ? "Nenhum Relatório" : "Nenhuma Ficha";
  const valor = curto(fichas.reduce((soma, f) => soma + dados.precos[f.tipo].preco, 0));
  const aviso = faltam.length ? `<div class="faltaRelatorio"><span>${faltam.length} ${faltam.length === 1 ? "Ficha" : "Fichas"} sem ${[...new Set(faltam.map(f => PESSOAS[f.tipo].titulo))].join(" e ")}</span>${btn("incluir", "Incluir")}</div>` : "";
  const conferir = extra => btn("conferir", "Conferir Pedido" + icone("next"), "odBotao principal " + extra, fichas.length ? 'aria-haspopup="dialog"' : "disabled");
  noLugar("bottom").innerHTML = `${aviso}<div class="between"><span class="muted">${quantidade}</span><span class="amount">${valor}</span></div>${conferir("full")}`;
  noLugar("falta").innerHTML = aviso;
  noLugar("cart").innerHTML = `<span><small>${quantidade}</small><b>${valor}</b></span>` + (lista.who.length ? conferir("") : btn("people", "Escolher Fichas", "odBotao principal", 'aria-haspopup="dialog"'));
}
function marcar(cartao, sim) {
  cartao.setAttribute("aria-pressed", String(sim));
  somar();
}

noLugar("whoIcon").innerHTML = icone("lens");
lista.ligar();
lista.render();
lista.carregar();
shadow.addEventListener("click", evento => {
  const botao = evento.target.closest("[data-a]");
  if (!botao || lista.agir(botao.dataset.a, botao)) return botao && /^(p|draft):/.test(botao.dataset.a) && lista.pulse(botao.dataset.a);
  if (botao.dataset.a === "conferir") abrirPedido(botao, { fichas: compativeis() });
  if (botao.dataset.a === "incluir") {
    for (const cartao of cartoes) if (lista.escolhidas().some(f => f.tipo === cartao.dataset.conhecer)) marcar(cartao, true);
    shadow.querySelector('#bottom [data-a="conferir"]').focus();
  }
});
document.addEventListener("click", evento => {
  const alvo = seletor => evento.target.closest(seletor);
  const cartao = alvo("[data-conhecer]"), situacao = alvo("[data-relacao]"), exemplo = alvo("[data-exemplo]");
  if (cartao) marcar(cartao, cartao.getAttribute("aria-pressed") !== "true");
  else if (situacao) abrirPedido(situacao, { relacao: situacao.dataset.relacao, fichas: compativeis() });
  else if (exemplo) abrirExemplo(exemplo, marcado("PJ") || !marcado("PF") ? "PJ" : "PF");
});
