import { aviso, esc, icone, montar, nome, passosAcompanhamento, pedir, reais } from "./estudio-alvo-ui.js";

const cta = document.getElementById("add");
const rota = "/monitoramento";
const ritmos = { diario: "Diário", semanal: "Semanal", quinzenal: "Quinzenal", mensal: "Mensal" };
const destaques = ["cadastro", "protestos", "pgfn_devedores", "cndt", "cadin_nacional", "cnd_federal", "cnd_estadual", "crf_fgts", "tcu_contas_irregulares"];
const carteira = () => window.estudioCarteiraMonitoramento;
const cotar = dados => pedir(rota + "/cotar", dados);

function adicionar(valor = "") {
  return window.EstudioAlvos.abrir({ origem: "acompanhar", foco: cta, valor,
    aoAcompanhar: async pessoa => escolher(await cotar(pessoa), cta) });
}

function escolher(inicial, origem, mensagem = "") {
  const { alvo, assinatura_id, fontes_total } = inicial;
  const alvoTexto = nome(alvo.nome) || (alvo.tipo === "PF" ? "Pessoa" : "Empresa");
  const identificacao = (alvo.tipo === "PF" ? "CPF " : "CNPJ ") + alvo.formatado;
  const ordem = chave => (destaques.indexOf(chave) + 1 || destaques.length + 1);
  const fontes = inicial.fontes.slice().sort((a, b) => ordem(a.chave) - ordem(b.chave));
  const visiveis = new Set([...fontes.slice(0, 7).map(f => f.chave), ...inicial.selecionadas]);
  const selecionadas = new Set(inicial.selecionadas);
  let frequencia = inicial.frequencia;
  let orcamento = inicial, versao = 0, timer, inteira = false, finalidade = "", salvando = false;
  let ui;

  function montarEscolha() {
    ui = montar({ titulo: "O Que Acompanhar", apoio: "Acompanhar", arte: "bell", origem });
    passosAcompanhamento(ui, 1);
    ui.corpo.classList.add("monEscolher");
    ui.corpo.innerHTML = `<div class="monAlvo">
      <span class="ic">${icone(alvo.tipo === "PF" ? "pessoa" : "empresa")}</span>
      <span><b title="${esc(alvoTexto)}">${esc(alvoTexto)}</b><small>${esc(identificacao)}</small></span>
      <button type="button" class="monLink" data-trocar>Trocar</button>
    </div>
    <section aria-labelledby="monRotuloRitmos">
      <h3 id="monRotuloRitmos">De Quanto em Quanto Tempo</h3>
      <div class="monRitmos" role="group" aria-labelledby="monRotuloRitmos">
        ${Object.entries(ritmos).map(([chave, rotulo]) => `<button type="button" data-ritmo="${chave}">${rotulo}</button>`).join("")}
      </div>
    </section>
    <div data-recusa></div>
    <section aria-labelledby="monRotuloFontes">
      <h3 id="monRotuloFontes">O Que Acompanhar</h3>
      <p>Preço por mês em cada item.</p>
      <div class="monOferta"><div data-fontes></div>
        <button type="button" class="monLink" data-todas aria-expanded="false">${icone("list")}Ver as ${fontes_total} Fontes</button>
      </div>
    </section>
    ${alvo.exige_finalidade ? `<label class="monFinalidade">Motivo do Acompanhamento
      <textarea id="monFinalidade" rows="2" maxlength="2000" data-sem-contador data-sem-atalhos placeholder="Descreva a finalidade do uso do CPF"></textarea>
      </label>` : ""}`;
    ui.$("[data-trocar]").onclick = () => adicionar();
    const motivo = ui.$("#monFinalidade");
    if (motivo) {
      motivo.value = finalidade;
      motivo.oninput = () => { finalidade = motivo.value; };
    }
    ui.corpo.addEventListener("click", e => {
      const ritmo = e.target.closest("[data-ritmo]");
      if (ritmo && frequencia !== ritmo.dataset.ritmo) {
        frequencia = ritmo.dataset.ritmo;
        atualizarPreco();
      }
    });
    ui.$("[data-fontes]").onchange = e => {
      if (!e.target.matches("input[data-chave]")) return;
      const { chave } = e.target.dataset;
      if (e.target.checked) selecionadas.add(chave);
      else selecionadas.delete(chave);
      atualizarPreco();
    };
    ui.$("[data-todas]").onclick = () => {
      inteira = !inteira;
      listar();
    };
    listar();
    rodape();
  }

  function listar() {
    const lista = ui.$("[data-fontes]");
    lista.innerHTML = fontes.filter(f => inteira || visiveis.has(f.chave) || selecionadas.has(f.chave)).map(f => `
      <label class="monOpcao" data-fonte="${esc(f.chave)}">
        <input type="checkbox" aria-label="${esc(f.nome)}" data-chave="${esc(f.chave)}" ${selecionadas.has(f.chave) ? "checked" : ""}>
        <span class="ic">${icone(f.icone)}</span>
        <span class="monOpcaoTexto"><b title="${esc(f.nome)}">${esc(f.nome)}</b>
          <small title="${esc(f.descricao)}">${esc(f.descricao)}</small></span>
        <strong data-preco-fonte></strong>
      </label>`).join("") || "<p>Nenhuma Fonte Disponível</p>";
    const todas = ui.$("[data-todas]");
    todas.hidden = !fontes.some(f => !visiveis.has(f.chave));
    todas.setAttribute("aria-expanded", String(inteira));
    todas.innerHTML = icone("list") + (inteira ? "Ver Menos Fontes" : "Ver as " + fontes_total + " Fontes");
    mostrarValores();
  }

  function mostrarValores() {
    for (const b of ui.corpo.querySelectorAll("[data-ritmo]")) {
      b.setAttribute("aria-pressed", String(b.dataset.ritmo === frequencia));
    }
    for (const linha of ui.corpo.querySelectorAll("[data-fonte]")) {
      const f = fontes.find(f => f.chave === linha.dataset.fonte);
      const valor = orcamento?.precos[f.chave] ?? f.precos[frequencia];
      linha.querySelector("[data-preco-fonte]").textContent = valor == null ? "Indisponível" : valor === 0 ? "Grátis" : reais(valor);
    }
  }

  function recusa(mensagem, barradas = []) {
    const area = ui.$("[data-recusa]");
    area.innerHTML = mensagem ? aviso(mensagem) : "";
    const fontes = Object.values(barradas);
    if (fontes.length) {
      area.insertAdjacentHTML("beforeend", `<ul class="monRecusas">${fontes.map(f =>
        `<li><b>${esc(f.nome)}</b><span>${esc(f.motivo_label)}</span></li>`).join("")}</ul>`);
    }
    if (mensagem) area.scrollIntoView({ block: "nearest" });
  }

  function pedido() {
    return { id: alvo.id, documento: alvo.documento, nome: alvo.nome, assinatura_id,
      frequencia, fontes: [...selecionadas] };
  }

  function atualizarPreco(mensagem = "") {
    const seq = ++versao;
    clearTimeout(timer);
    orcamento = null;
    recusa(mensagem);
    mostrarValores();
    rodape();
    const tela = ui;
    timer = setTimeout(async () => {
      try {
        const resultado = await cotar(pedido());
        if (seq !== versao || !tela.vigente()) return;
        orcamento = resultado;
        if (resultado.fontes_barradas.length) recusa("Revise as fontes selecionadas.", resultado.fontes_barradas);
        mostrarValores();
        rodape();
      } catch (erro) {
        if (seq !== versao || !tela.vigente()) return;
        recusa(erro.message, erro.fontes);
        const tentar = document.createElement("button");
        tentar.type = "button";
        tentar.className = "monLink";
        tentar.textContent = "Recalcular Preço";
        tentar.onclick = () => atualizarPreco();
        ui.$("[data-recusa]").append(tentar);
      }
    }, 140);
  }

  function rodape() {
    const q = orcamento;
    const disponivel = q ? Math.max(0, q.limite - q.usado) : 0;
    const sobra = "Sobram " + reais(Math.max(0, disponivel - (q?.excesso ? 0 : q?.pedido ?? 0)));
    const excesso = q?.excesso > 0;
    const texto = !selecionadas.size ? "Marque o Que Acompanhar" : q === null ? "Calculando Preço…"
      : assinatura_id ? "Salvar Mudanças" : "Acompanhar, " + reais(q.total) + " por Mês";
    const principal = ui.pe(texto, !salvando && q && !excesso && !q.fontes_barradas.length && selecionadas.size ? confirmar : null);
    if (q && selecionadas.size) principal.insertAdjacentHTML("afterbegin", icone(assinatura_id ? "check" : "bell"));
    let secundaria;
    if (excesso) {
      secundaria = document.createElement("button");
      secundaria.type = "button";
      secundaria.textContent = "Alterar Limite";
      secundaria.onclick = () => carteira().alterarLimite(origem, mudou => {
        montarEscolha();
        atualizarPreco();
        if (mudou) carteira().atualizar().catch(erro => ui.erro(erro.message));
      });
    }
    ui.g.pe(window.rodapePrecoEstudio({
      campos: [
        { rotulo: "Limite do Mês", valor: !q ? "A Confirmar" : q.limite <= 0 ? "Sem Limite" : sobra,
          cota: q?.limite > 0 ? { limite: q.limite, livres: disponivel, ocupado: q.usado, uso: q.pedido,
            descricao: "Este pedido usa " + reais(q.pedido) + " do limite do mês" } : null },
        { rotulo: "Frequência", valor: ritmos[frequencia] },
      ],
      aviso: excesso ? { titulo: "Passa " + reais(q.excesso) + " do limite do mês", detalhe: sobra } : null,
      principal, secundaria,
    }));
  }

  async function confirmar() {
    if (salvando || !orcamento) return;
    const minimo = Number(document.querySelector('meta[name="finalidade-min"]').content);
    if (alvo.exige_finalidade && finalidade.trim().length < minimo) {
      ui.$("#monFinalidade").focus();
      recusa("Informe o motivo do acompanhamento com pelo menos " + minimo + " caracteres.");
      return;
    }
    salvando = true;
    recusa("");
    const tela = ui;
    try {
      const resultado = await pedir(rota + "/assinatura", { ...pedido(), finalidade, preco_confirmado: orcamento.total });
      const atualizar = carteira().atualizar();
      if (tela.vigente()) pronto(resultado, alvoTexto, identificacao, origem, atualizar);
      else await atualizar;
    } catch (erro) {
      if (!tela.vigente()) return;
      if (erro.codigo === "assinatura_mudou") {
        const atual = await cotar({ id: alvo.id, documento: alvo.documento }).catch(() => null);
        if (!tela.vigente()) return;
        if (atual) escolher(atual, origem, erro.message);
        else recusa(erro.message);
      } else if (erro.status === 409) atualizarPreco(erro.message);
      else recusa(erro.message, erro.fontes);
    } finally {
      salvando = false;
    }
  }

  montarEscolha();
  if (inicial.fontes_barradas.length || mensagem) recusa(mensagem || "Revise as fontes selecionadas.", inicial.fontes_barradas);
}

function pronto(resultado, alvo, identificacao, origem, atualizar) {
  const ui = montar({ titulo: "Acompanhar Pessoa ou Empresa", apoio: "Acompanhar", arte: "bell", origem });
  passosAcompanhamento(ui, 2);
  ui.corpo.classList.add("monPronto");
  ui.corpo.innerHTML = `<header>
    <span class="ic">${icone("check")}</span>
    <h3>${resultado.mudou ? "Acompanhamento Mudado" : "Acompanhamento Ativo"}</h3>
    <p title="${esc(alvo)}">${esc(alvo)}</p><small>${esc(identificacao)}</small>
  </header>
  <dl>${[
    ["calendar", "Primeira Verificação", resultado.primeira],
    ["clock", "Próximas", resultado.proximas],
    ["list", "O Que Verificamos", resultado.fontes],
    ["wallet", "Por Mês", reais(resultado.total)],
  ].map(([simbolo, rotulo, valor]) => `<div><span class="ic">${icone(simbolo)}</span>
    <div><dt>${rotulo}</dt>${[valor].flat().map(v => `<dd title="${esc(v)}">${esc(v)}</dd>`).join("")}</div></div>`).join("")}</dl>`;
  async function mostrar() {
    try {
      await atualizar;
    } catch {
      await carteira().atualizar();
    }
    if (ui.vigente()) carteira().ver(resultado.id);
  }
  atualizar.catch(erro => { if (ui.vigente()) ui.erro(erro.message); });
  ui.pe("Ver na Lista", mostrar);
}

cta.onclick = () => adicionar();
window.EstudioAcompanhamento = {
  async editar(documento, origem) {
    const gaveta = window.EstudioGaveta.el;
    const botao = gaveta.querySelector("[data-mudar-acompanhamento]");
    botao.disabled = true;
    try {
      const inicial = await cotar({ documento });
      if (gaveta.open && botao.isConnected) escolher(inicial, origem);
    } catch (erro) {
      if (botao.isConnected) gaveta.querySelector(".monPe [role=alert]").textContent = erro.message;
    } finally {
      botao.disabled = false;
    }
  },
};

// A ficha já escolheu a Pessoa. O fragmento não envia o documento na navegação.
const ficha = location.hash.match(/^#acompanhar\/(\d+)$/);
if (ficha) {
  history.replaceState(history.state, "", location.pathname + location.search);
  cotar({ id: Number(ficha[1]) }).then(inicial => escolher(inicial, cta))
    .catch(erro => adicionar().erro(erro.message));
}
