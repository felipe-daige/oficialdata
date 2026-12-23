import { reconhecer } from "./estudio-alvo.js";
import { instalarBusca } from "./estudio-busca-alvo.js";
import { colarVarios } from "./estudio-adicionar-lote.js";
import {
  abrirFicha, aviso, avisarInclusao, base, casoAtual, esc, formatar, icone, iniciais, montar, nome, pedir, permitirDesfazer,
  reais, tipos,
} from "./estudio-alvo-ui.js";
import { abrirConsulta, imovelParaRelatorio, processo } from "./estudio-alvo-consultas.js";
import { abrirGuardado, listarGuardados } from "./estudio-alvo-guardar.js";

// Gaveta única de Adicionar (Felipe, 23/12/2026): Novo Caso, Buscar, Adicionar Alvo e No Caso
// abrem esta mesma tela. O dado que falta é preenchido sozinho quando sai sem custo e, quando
// custa, vira um botão com o preço. Nada desconta do saldo sem clique.
const origens = {
  novo: ["Novo Caso", "Comece por uma Pessoa ou Alvo"],
  buscar: ["Buscar", "Ache ou Adicione"],
  alvo: ["Adicionar Alvo", "Pessoa, Empresa, Veículo ou Contato"],
  caso: ["Adicionar ao Caso", ""],
};
const grade = [["cpf", "CPF"], ["cnpj", "CNPJ"], ["placa", "Placa"], ["telefone", "Telefone"], ["email", "E-mail"], ["nome", "Só o Nome"]];
const definicoes = {
  cpf: { cria: "Criar Ficha", pronto: "Ficha Criada", campos: [["nome", "Nome", "Digite, se souber", "pessoa"], ["nasc", "Nascimento", "dd/mm/aaaa", "calendar"]] },
  cnpj: { cria: "Criar Ficha", pronto: "Ficha Criada", campos: [["razao", "Razão Social", "", "empresa"], ["sit", "Situação", "", "escudo"], ["abertura", "Abertura", "", "calendar"]] },
  nome: { cria: "Criar Ficha", pronto: "Ficha Criada", campos: [["cpf", "CPF", "000.000.000-00", "identidade"], ["nasc", "Nascimento", "dd/mm/aaaa, ajuda a achar", "calendar"]] },
  placa: {
    cria: "Guardar Veículo", pronto: "Veículo Guardado", ver: "Ver o Veículo",
    campos: [["modelo", "Modelo", "Digite, se souber", "carro"], ["dono", "Dono", "Nome ou CPF, se souber", "pessoa"]],
    consulta: [1, "confirmacao_veicular", "Descobrir Dono e Modelo", "Abre a consulta do veículo"],
  },
  telefone: {
    cria: "Guardar Telefone", pronto: "Telefone Guardado", ver: "Ver o Telefone",
    campos: [["titular", "Titular", "Nome ou CPF, se souber", "pessoa"]],
    consulta: [2, "titular_telefone", "Descobrir o Titular", "Abre a consulta do titular"],
  },
  email: { cria: "Guardar E-mail", pronto: "E-mail Guardado", ver: "Ver o E-mail", campos: [["titular", "Titular", "Nome ou CPF, se souber", "pessoa"]] },
};
const documento = tipo => tipo === "cpf" || tipo === "cnpj";
const alterou = () => window.estudioAcervo?.alvos?.alterou();
const chaveUnica = () => crypto.randomUUID?.() || Date.now().toString(36) + "-" + Math.random().toString(36).slice(2, 14);
const dataBr = valor => /^\d{4}-\d{2}-\d{2}/.test(valor || "") ? valor.slice(0, 10).split("-").reverse().join("/") : valor || "";
const plural = (n, um, varios) => n === 1 ? "1 " + um : n + " " + varios;
function idade(valor) {
  const [d, m, a] = dataBr(valor).split("/").map(Number);
  if (!a) return "";
  const hoje = new Date();
  const anos = hoje.getFullYear() - a - (hoje.getMonth() + 1 < m || (hoje.getMonth() + 1 === m && hoje.getDate() < d) ? 1 : 0);
  return anos > 0 && anos < 130 ? anos + " anos" : "";
}

// O último motivo que a pessoa usou, lembrado entre uma gaveta e outra.
let ultimoMotivo;
function motivos() {
  try {
    return JSON.parse(document.getElementById("motivo-atalhos-dados")?.textContent || "{}");
  } catch {
    return {};
  }
}
const minimo = () => Number(document.body.dataset.minimo || motivos().min ||
  document.querySelector('meta[name="finalidade-min"]')?.content) || 10;

function abrir({
  valor = "", tipo, caso = casoAtual(), achado, nome: sugestao = "", origem, foco, aoUsar, voltar, gaveta, abrirCaso, copiar = false,
  focarNome = false,
} = {}) {
  if (aoUsar && tipo === "imovel") {
    const ui = montar({ titulo: "Adicionar Imóvel", arte: "imovel", origem: foco || origem, gaveta });
    return imovelParaRelatorio(ui, ui.corpo, valor, ui.vigente, aoUsar);
  }
  const modo = aoUsar ? "alvo" : origens[origem] ? (origem === "caso" && !caso ? "alvo" : origem) : caso ? "caso" : "alvo";
  // Buscar de dentro de um caso já deixa o caso escolhido no seletor.
  const casoDaTela = modo === "buscar" && caso ? caso : null;
  if (modo !== "caso") caso = null;
  const dadosMotivo = motivos();
  ultimoMotivo ??= dadosMotivo.usado || dadosMotivo.ultimo || "";
  const estado = {
    escolhido: tipo, destino: modo === "novo" ? "novo" : casoDaTela ? String(casoDaTela.id) : "sem", casos: null,
    motivo: ultimoMotivo, motivoInicial: ultimoMotivo, motivoAberto: false, gasto: 0,
  };
  let atual = {}, versao = 0, timer;
  const ui = montar({
    titulo: tituloTopo(), apoio: apoioTopo(), arte: tipo && tipos[tipo] ? tipo : "cpf",
    origem: typeof origem === "object" ? origem : foco, voltar, gaveta,
  });
  const { corpo, $, g } = ui;
  const particulas = window.EstudioParticulas;
  corpo.innerHTML = `${particulas ? `<div class="alvoIlus"><canvas role="img"
      aria-label="As partículas acompanham o que você digita e mostram o tipo reconhecido"></canvas></div>` : ""}
    <div class="alvoUnica" data-conteudo>
      <label class="rot" for="alvoValor">${aoUsar ? "CPF, CNPJ ou Nome" : "CPF, CNPJ, Nome, Placa ou Telefone"}</label>
      <div class="campo"><span class="tico" data-tico></span>
        <input id="alvoValor" type="text" autocomplete="off" maxlength="255" spellcheck="false" autocorrect="off"
          placeholder="Cole ou digite aqui">
        <button type="button" class="colar" data-colar hidden>${icone("colar")}Colar</button>
        <button type="button" class="limpar" data-limpar aria-label="Limpar" hidden>${icone("cross")}</button></div>
      <p class="rec" data-rec aria-live="polite"></p>
      <div data-resto></div>
    </div>`;
  const entrada = $("#alvoValor");
  const resto = $("[data-resto]");
  const ilus = $(".alvoIlus");
  let anim = null;
  const pararAnim = () => {
    anim?.parar();
    anim = null;
  };
  if (particulas) {
    try {
      anim = particulas.montar(ilus.querySelector("canvas"));
    } catch {
      ilus.remove();
    }
    // Fechar, ou trocar a tela da gaveta, desliga o desenho.
    g.el.addEventListener("gaveta:fechada", pararAnim, { once: true });
    const observador = new MutationObserver(() => {
      if (ui.tela.isConnected) return;
      pararAnim();
      observador.disconnect();
    });
    observador.observe(g.el, { childList: true, subtree: true });
  }
  entrada.value = valor || (!tipo && sugestao) || "";

  function tituloTopo() {
    return (atual.tipo || estado.escolhido) === "processo" && modo !== "novo" ? "Adicionar Processo" : origens[modo][0];
  }
  function apoioTopo() {
    if (achado) return "Achado em " + nome(achado);
    if (modo === "caso") return nome(caso.nome) || "Caso " + caso.id;
    return origens[modo][1];
  }
  const vigente = v => ui.vigente() && v === versao;
  const def = () => definicoes[atual.tipo];
  const motivoValido = () => estado.motivo.trim().length >= minimo();
  const cpfDoNome = () => {
    if (atual.tipo !== "nome") return null;
    if (atual.escolhido) return atual.escolhido.documento;
    const digitado = reconhecer(atual.dig.cpf || "");
    return digitado.tipo === "cpf" || digitado.ambiguo ? digitado.valor.replace(/\D/g, "") : null;
  };
  const abreCaso = () => !aoUsar && estado.destino === "novo";
  const casoEscolhido = () => modo === "caso" ? caso :
    estado.casos?.find(c => String(c.id) === estado.destino) || null;
  const nomeFicha = () => atual.d.nome || atual.d.razao || atual.dig.nome?.trim() ||
    (atual.tipo === "nome" ? nome(atual.alvo.valor) : "");

  function sinal(modoAnim, extra = {}) {
    if (!anim) return;
    ilus.classList.toggle("compacta", modoAnim !== "idle");
    try {
      anim.sinal({ modo: modoAnim, tipo: atual.tipo, ...extra });
    } catch {
      pararAnim();
    }
  }

  // Cada valor novo zera o que foi achado para o anterior.
  function reconhecerEntrada() {
    const texto = entrada.value.trim();
    let alvo = texto ? reconhecer(texto) : { vazio: true };
    if (alvo.ambiguo && ["cpf", "telefone"].includes(estado.escolhido))
      alvo = alvo.candidatos.find(c => c.tipo === estado.escolhido) || alvo;
    if (aoUsar && alvo.tipo && !["cpf", "cnpj", "nome"].includes(alvo.tipo))
      alvo = { erro: "Informe um CPF, CNPJ ou nome para o relatório." };
    const chave = alvo.ambiguo ? "?" + alvo.valor : alvo.tipo ? alvo.tipo + ":" + alvo.valor : "~" + texto;
    if (chave === atual.chave) return;
    versao++;
    clearTimeout(timer);
    atual = { chave, alvo, tipo: alvo.tipo, texto, d: {}, orig: {}, dig: {}, previa: null };
    if (alvo.tipo === "cpf" && sugestao && !/^[\d\s./-]+$/.test(sugestao)) atual.dig.nome = nome(sugestao);
    if (["cpf", "cnpj", "nome"].includes(alvo.tipo)) timer = setTimeout(previa, 250, versao);
  }

  async function previa(v) {
    try {
      const r = await pedir("/alvos/previa", { valor: atual.alvo.valor, tipo: atual.tipo === "cpf" ? "cpf" : undefined });
      if (!vigente(v)) return;
      atual.previa = r;
      const e = r.empresa;
      if (e) {
        Object.assign(atual.d, { razao: e.razao_social || "", sit: nome(e.situacao_cadastral), abertura: dataBr(e.data_inicio_atividade) });
        for (const k of ["razao", "sit", "abertura"]) if (atual.d[k]) atual.orig[k] = "Receita Federal";
      }
    } catch {
      if (!vigente(v)) return;
      atual.previa = { falhou: true };
    }
    pintar();
    automatica();
    // Nova Pessoa já vem com o CPF: o cursor vai para o nome, se ninguém o pôs em outro lugar.
    const campoNome = $('[data-campo="nome"]');
    if (focarNome && campoNome && !atual.focou && !document.activeElement?.matches?.("[data-campo]")) {
      atual.focou = true;
      campoNome.focus();
    }
  }

  // Decisão do Felipe: sozinho só quando não toca o saldo.
  function automatica() {
    const id = atual.previa?.identidade;
    if (atual.tipo !== "cpf" || !id?.disponivel || !id.automatica || atual.tentou || atual.busca || atual.d.nome || !motivoValido()) return;
    atual.tentou = true;
    descobrirIdentidade(0);
  }

  async function descobrirIdentidade(preco) {
    const v = versao;
    atual.busca = preco ? "clique" : "auto";
    atual.erroBusca = "";
    pintar();
    try {
      const r = await pedir("/app/investigacao/identidade", {
        documento: atual.alvo.valor, finalidade: estado.motivo.trim(), idempotency_key: chaveUnica(), preco_confirmado: preco,
      });
      if (!vigente(v)) return;
      const origem = r.do_cache ? "Já Conhecido" : "Busca de Identidade";
      atual.d = { ...atual.d, nome: r.nome || atual.d.nome, nasc: dataBr(r.nascimento) || atual.d.nasc, mae: r.mae || "" };
      for (const k of ["nome", "nasc", "mae"]) if (atual.d[k]) atual.orig[k] = origem;
      atual.achou = r.do_cache ? "conhecido" : Number(r.preco) > 0 ? "pago" : "cota";
      estado.gasto += Number(r.preco) || 0;
      if (Number(r.preco) > 0) window.consumoEstudio?.recarregar?.();
      ultimoMotivo = estado.motivo.trim();
    } catch (e) {
      if (!vigente(v)) return;
      // A cota acabou entre a prévia e a busca: nada foi cobrado, e o preço passa a aparecer no botão.
      if (e.campos?.preco_confirmado) {
        atual.busca = null;
        previa(v);
        return;
      }
      atual.erroBusca = e.message;
    } finally {
      if (vigente(v) && atual.busca) {
        atual.busca = null;
        pintar();
      }
    }
  }

  async function descobrirNome() {
    const v = versao;
    const oferta = atual.previa.busca;
    atual.busca = "clique";
    atual.erroBusca = "";
    pintar();
    try {
      const r = await pedir("/app/consultas/alvos/descobrir-nome", {
        nome: atual.alvo.valor, finalidade: estado.motivo.trim(), preco_confirmado: Number(oferta.preco), idempotencia: chaveUnica(),
      });
      if (!vigente(v)) return;
      estado.gasto += Number(r.preco) || 0;
      if (Number(r.preco) > 0) window.consumoEstudio?.recarregar?.();
      ultimoMotivo = estado.motivo.trim();
      atual.token = r.selecao_token;
      atual.buscouNome = true;
      const nasc = dataBr(atual.dig.nasc?.trim());
      const todos = r.candidatos || [];
      const lista = nasc && todos.some(c => dataBr(c.nascimento) === nasc) ? todos.filter(c => dataBr(c.nascimento) === nasc) : todos;
      atual.busca = null;
      if (!lista.length) atual.erroBusca = "A busca não achou ninguém com este nome exato. Confira a grafia ou digite o CPF.";
      else if (lista.length === 1) return escolher(lista[0]);
      else atual.cand = lista;
    } catch (e) {
      if (!vigente(v)) return;
      // Preço mudou desde a prévia: nada foi cobrado, e o botão volta com o preço novo.
      if (e.campos?.preco_confirmado) {
        atual.busca = null;
        previa(v);
        return;
      }
      atual.erroBusca = e.message;
    } finally {
      if (vigente(v)) {
        atual.busca = null;
        pintar();
      }
    }
  }

  // O homônimo escolhido dá o NOME COMPLETO à ficha; o servidor confere pela seleção guardada.
  function escolher(c) {
    atual.escolhido = c;
    atual.cand = null;
    atual.d = { ...atual.d, nome: c.nome, cpf: c.documento_formatado || formatar({ tipo: "cpf", valor: c.documento }), nasc: dataBr(c.nascimento) };
    for (const k of ["nome", "cpf", "nasc"]) if (atual.d[k]) atual.orig[k] = "Busca pelo Nome";
    pintar();
  }

  function rec() {
    const r = $("[data-rec]");
    const { alvo, tipo } = atual;
    let texto = "O tipo é reconhecido sozinho.", classe = "";
    if (atual.previa?.existente) [texto, classe] = ["Reconhecido: " + tipos[tipo][3] + " que já está nas suas Pessoas", "ok"];
    else if (tipo) [texto, classe] = ["Reconhecido: " + (tipo === "telefone" && alvo.subtipo ? nome(alvo.subtipo) : tipo === "nome" ? "Nome" : tipos[tipo][3]), "ok"];
    else if (alvo.ambiguo) texto = "Este número vale como CPF e como celular.";
    else if (!alvo.vazio) {
      const digitos = atual.texto.replace(/\D/g, "");
      const numeros = /^[\d\s().\/-]+$/.test(atual.texto);
      const falta = numeros && digitos.length < 11 ? [11 - digitos.length, "CPF"] :
        numeros && digitos.length > 11 && digitos.length < 14 ? [14 - digitos.length, "CNPJ"] : null;
      if (falta) texto = (falta[0] === 1 ? "Falta 1 Número" : "Faltam " + falta[0] + " Números") + " para o " + falta[1];
      else if (/\d/.test(atual.texto) || atual.texto.includes("@")) [texto, classe] = [alvo.erro, "erro"];
      else texto = "Ainda não reconheci. Para nome, digite nome e sobrenome.";
    } else if (estado.escolhido && tipos[estado.escolhido])
      texto = estado.escolhido === "nome" ? "Digite o nome e o sobrenome." :
        (estado.escolhido === "placa" ? "Digite a " : "Digite o ") + tipos[estado.escolhido][3] + ".";
    r.className = "rec " + classe;
    entrada.setAttribute("aria-invalid", classe === "erro" ? "true" : "false");
    r.innerHTML = (classe === "ok" ? icone("check") : "") + `<span>${esc(texto)}</span>`;
  }

  function campoTopo() {
    const vazio = !entrada.value.trim();
    const tipoVisto = atual.tipo || (atual.alvo.ambiguo ? "cpf" : null);
    const tico = $("[data-tico]");
    tico.className = "tico" + (tipoVisto ? " on" : "");
    tico.innerHTML = icone(atual.previa?.existente ? "identidade" : tipoVisto ? tipos[tipoVisto][2] : "busca");
    $("[data-colar]").hidden = !vazio || !navigator.clipboard?.readText;
    $("[data-limpar]").hidden = vazio;
    const pedido = vazio && tipos[estado.escolhido] ? estado.escolhido : null;
    entrada.placeholder = pedido ? tipos[pedido][1] : "Cole ou digite aqui";
    entrada.inputMode = ["cpf", "cnpj"].includes(pedido) ? "numeric" : pedido === "telefone" ? "tel" : pedido === "email" ? "email" : "text";
    topo(tituloTopo(), atual.tipo && tipos[atual.tipo] ? atual.tipo : "cpf", apoioTopo());
  }
  // O título é anunciado a cada troca: só muda quando muda de fato.
  let topoAtual = "";
  function topo(...partes) {
    const chave = partes.join("|");
    if (chave === topoAtual) return;
    topoAtual = chave;
    ui.cabecalho(...partes);
  }

  function ocupado(k) {
    if (atual.tipo === "cnpj") return !atual.previa;
    return !!atual.busca && (atual.tipo === "cpf" ? ["nome", "nasc"] : ["cpf", "nasc"]).includes(k);
  }

  function linhaDado(k, rotulo, dica, simbolo) {
    const v = atual.d[k];
    const conteudo = v ? `<b class="num sobe">${esc(["nome", "razao", "mae"].includes(k) ? nome(v) : v)}</b><em class="sobe">${esc(atual.orig[k] || "")}, agora</em>` :
      ocupado(k) ? '<span class="sk" role="img" aria-label="Buscando"></span>' :
        atual.tipo === "cnpj" ? '<b class="falta">A Receita completa ao criar</b>' :
          `<input class="inp" data-campo="${k}" aria-label="${esc(rotulo)}" placeholder="${esc(dica)}" autocomplete="off"
            ${k === "nasc" ? 'inputmode="numeric" maxlength="10"' : k === "cpf" ? 'inputmode="numeric" maxlength="14"' : 'maxlength="120"'}
            value="${esc(atual.dig[k] || "")}">`;
    return `<div class="dado"><span class="ic cinza">${icone(simbolo)}</span><span class="tx"><small>${esc(rotulo)}</small>${conteudo}</span></div>`;
  }

  function faltam() {
    if (atual.tipo === "cnpj") return 0;
    return def().campos.filter(([k]) => !atual.d[k] && !(atual.dig[k] || "").trim()).length;
  }

  function cartaoMotivo() {
    const texto = estado.motivo.trim();
    const valido = motivoValido();
    const atalho = (motivos().atalhos || []).find(a => a.texto.trim().toLowerCase() === texto.toLowerCase());
    return `<div class="motivo${valido ? "" : " vazio"}"><span class="ic cinza">${icone("balanca")}</span>
        <span class="tx"><small>Motivo da Consulta</small><b>${esc(valido ? atalho?.rotulo || texto : "Escolha o Motivo")}</b>
        <em>${valido ? texto === estado.motivoInicial.trim() ? "O último que você usou" : "Escolhido agora" : "Pedido antes de buscar dados da pessoa"}</em></span>
        <button type="button" class="lnk" data-motivo aria-expanded="${estado.motivoAberto}" aria-controls="motivoGaveta">${valido ? "Trocar" : "Escolher"}</button></div>
      <div class="motivoCampo" ${estado.motivoAberto ? "" : "hidden"}><label class="rot" for="motivoGaveta">Para que você precisa destes dados?</label>
        <textarea id="motivoGaveta" class="inp" name="finalidade" rows="2" maxlength="2000" data-finalidade-min="${minimo()}"
          placeholder="Ex. Localizar a parte contrária para citação">${esc(estado.motivo)}</textarea></div>`;
  }

  function botaoAtalho(titulo, apoio, preco, cota) {
    const buscando = !!atual.busca;
    return `<button type="button" class="atalho" data-atalho ${buscando ? "disabled" : ""}>
      <span class="ic">${buscando ? '<span class="gira" aria-hidden="true"></span>' : icone("brilho")}</span>
      <span class="tx"><b>${esc(titulo)}</b><small>${esc(buscando ? "Buscando agora" : apoio)}</small></span>
      <span class="preco num${cota ? " cota" : ""}">${cota ? "Na Cota" : esc(reais(preco))}</span></button>`;
  }

  // O atalho só aparece onde a busca existe para a conta e ainda falta o dado.
  function atalho() {
    const { tipo, previa: p } = atual;
    if (tipo === "cpf") {
      const id = p?.identidade;
      if (!id?.disponivel || atual.d.nome) return "";
      // Busca sem custo com motivo pronto não pede clique: ela já roda sozinha.
      if (id.automatica && motivoValido() && (!atual.tentou || atual.busca || !atual.erroBusca)) return "";
      return botaoAtalho("Descobrir Nome e Nascimento", id.automatica ? "Sem custo para você" : "Só desconta com o seu clique",
        id.preco, id.automatica && id.na_cota) + (motivoValido() ? "" : '<p class="apoio dica">O motivo é pedido antes de buscar.</p>');
    }
    if (tipo === "nome") {
      const b = p?.busca;
      if (!b?.disponivel || atual.cand || atual.escolhido || atual.buscouNome) return "";
      return botaoAtalho("Descobrir CPF pelo Nome", "Mostra quem tem este nome", b.preco, b.na_cota && Number(b.preco) <= 0) +
        '<p class="apoio dica">O nascimento ajuda a achar a pessoa certa.</p>';
    }
    const consulta = def()?.consulta;
    if (!consulta || !atual.consulta) return "";
    const { valor, cota } = atual.consulta;
    return botaoAtalho(consulta[2], consulta[3], valor, cota && !cota.cheia);
  }

  // Preço da consulta direta de placa e telefone, para o botão Descobrir.
  async function ofertaConsulta(v) {
    try {
      const dados = await pedir("/consultas?modo=atalhos");
      const fonte = dados?.itens?.find(i => i.chave === def().consulta[1] && i.disponivel && i.estado !== "manutencao");
      if (!vigente(v) || !fonte) return;
      atual.consulta = { valor: fonte.valor, cota: fonte.cota };
      pintar();
    } catch {
      // Sem a consulta, o alvo continua podendo ser guardado.
    }
  }

  async function carregarCasos() {
    if (estado.casos) return;
    estado.casos = [];
    try {
      const { casos } = await pedir("/lista?" + new URLSearchParams({ modo: "casos", q: "", page: 1 }));
      estado.casos = casos || [];
      if (casoDaTela && !estado.casos.some(c => c.id === casoDaTela.id)) estado.casos.unshift(casoDaTela);
      if (ui.vigente() && $("#casoDestino")) pintar();
    } catch {
      // Sem a lista, ainda dá para abrir um caso novo ou seguir sem caso.
    }
  }

  function seletorCaso() {
    if (!["buscar", "alvo"].includes(modo) || aoUsar) return "";
    carregarCasos();
    const opcoes = [["sem", "Sem Caso por Agora"], ["novo", "Abrir um Caso Novo"],
      ...(estado.casos || []).map(c => [String(c.id), nome(c.nome) || "Caso " + c.id])];
    return `<label class="rot topo" for="casoDestino">Caso</label>
      <select id="casoDestino" class="sel">${opcoes.map(([v, r]) =>
        `<option value="${esc(v)}"${v === estado.destino ? " selected" : ""}>${esc(r)}</option>`).join("")}</select>`;
  }

  function jaCadastrado(p) {
    return `<div class="para"><span class="ic ok">${icone(p.documento.length === 11 ? "pessoa" : "empresa")}</span>
        <span class="tx"><small>Já Está nas Suas Pessoas</small><b>${esc(nome(p.nome) || formatar(atual.alvo))}</b></span></div>
      <div class="dados">
        <div class="dado"><span class="ic cinza">${icone("identidade")}</span><span class="tx"><small>${tipos[atual.tipo][3]}</small>
          <b class="num">${esc(formatar(atual.alvo))}</b></span></div>
        <div class="dado"><span class="ic cinza">${icone("folder")}</span><span class="tx"><small>Casos</small>
          <b>${p.casos ? "Em " + plural(p.casos, "Caso", "Casos") : "Em Nenhum Caso"}</b></span></div>
      </div>
      <p class="apoio nota">Nada é criado de novo. A mesma ficha entra onde você estiver.</p>
      ${modo === "novo" && atual.tipo === "cpf" ? cartaoMotivo() : ""}`;
  }

  function vazio() {
    return `<p class="rot topo">Ou Comece Pelo Tipo</p>
      <div class="tipos3">${grade.filter(([t]) => !aoUsar || ["cpf", "cnpj", "nome"].includes(t)).map(([t, r]) =>
        `<button type="button" class="tipo" data-tipo="${t}" aria-pressed="${estado.escolhido === t}">
          <span class="tq">${icone(tipos[t][2])}</span>${esc(r)}</button>`).join("")}</div>
      ${aoUsar ? "" : `<button type="button" class="linha" data-varios><span class="ic cinza">${icone("list")}</span>
        <span class="tx"><b>Colar Vários de Uma Vez</b><small>Uma lista ou uma planilha</small></span>${icone("arrow")}</button>`}`;
  }

  function duvida() {
    return `<p class="rot topo">Este Número É o Quê?</p><div class="tipos3 dois">${atual.alvo.candidatos.map(c =>
      `<button type="button" class="tipo" data-tipo="${c.tipo}"><span class="tq">${icone(tipos[c.tipo][2])}</span>${tipos[c.tipo][3]}</button>`).join("")}</div>`;
  }

  function formulario() {
    const { tipo } = atual;
    const d = def();
    const girando = (tipo === "cnpj" && !atual.previa) || atual.busca === "auto";
    const auto = tipo === "cnpj" ? (!atual.previa ? "Buscando na Receita Federal" : atual.d.razao ? "Preenchido sozinho, Receita Federal, grátis" : "") :
      tipo === "cpf" && atual.busca === "auto" ? "Buscando nome e nascimento" :
        tipo === "cpf" && atual.achou ? { conhecido: "Preenchido sozinho, já conhecido", cota: "Preenchido sozinho, sem custo", pago: "Preenchido pela busca" }[atual.achou] : "";
    const campos = tipo === "cnpj" && atual.previa && !atual.d.razao ? d.campos.slice(0, 1) : d.campos;
    const linhas = campos.map(c => linhaDado(...c));
    if (tipo === "cpf" && atual.d.mae) linhas.push(linhaDado("mae", "Mãe", "", "users"));
    if (tipo === "nome" && atual.escolhido) linhas.unshift(linhaDado("nome", "Nome Completo", "", "pessoa"));
    const cand = atual.cand || [];
    return `${tipo === "cnpj" ? "" : cartaoMotivo()}
      <h3>Dados Básicos da Ficha</h3>
      ${auto ? `<p class="auto${girando ? "" : " ok"}">${girando ? '<span class="gira" aria-hidden="true"></span>' : icone("check")}<span>${esc(auto)}</span></p>` :
        '<p class="apoio">Preencha o que souber. O resto, descubra.</p>'}
      ${atalho()}
      ${atual.erroBusca ? aviso(atual.erroBusca, "atencao") : ""}
      ${cand.length ? `<p class="rot topo">${cand.length} Pessoas com Este Nome. Qual É?</p>
        <div class="dados lista">${cand.map((c, i) => `<div class="cand"><span class="ini" aria-hidden="true">${esc(iniciais(c.nome))}</span>
          <span class="tx"><b title="${esc(nome(c.nome))}">${esc(nome(c.nome))}</b><small class="num">CPF ${esc(c.documento_formatado || formatar({ tipo: "cpf", valor: c.documento }))}</small>
          ${idade(c.nascimento) ? `<small>${idade(c.nascimento)}</small>` : ""}</span>
          <button type="button" class="bs" data-escolher="${i}">É Esta</button></div>`).join("")}</div>` : ""}
      <div class="dados">${linhas.join("")}</div>
      ${seletorCaso()}`;
  }

  function pintar() {
    if (!ui.vigente()) return;
    reconhecerEntrada();
    rec();
    campoTopo();
    ui.erro();
    const { tipo, alvo } = atual;
    const existente = atual.previa?.existente;
    if (tipo === "processo" && !aoUsar) {
      if (atual.processo) return;
      atual.processo = true;
      resto.innerHTML = '<div class="alvoDetalhes"></div>';
      sinal("tipo");
      const v = versao;
      const iniciar = processo(ui, alvo, resto.firstElementChild, () => vigente(v));
      iniciar?.().catch(e => { if (vigente(v)) ui.erro(e.message); });
      return;
    }
    // Repintar não tira o cursor de quem está digitando num dado.
    const ativo = resto.contains(document.activeElement) ? document.activeElement : null;
    const seletor = ativo?.dataset.campo ? `[data-campo="${ativo.dataset.campo}"]` : ativo?.id ? "#" + ativo.id : null;
    const posicao = ativo?.selectionStart;
    resto.innerHTML = alvo.vazio ? vazio() : alvo.ambiguo ? duvida() : existente ? jaCadastrado(existente) : def() ? formulario() : "";
    const novo = seletor && resto.querySelector(seletor);
    if (novo) {
      novo.focus({ preventScroll: true });
      if (posicao != null) novo.setSelectionRange?.(posicao, posicao);
    }
    if (def()?.consulta && !atual.pediuConsulta && !existente) {
      atual.pediuConsulta = true;
      ofertaConsulta(versao);
    }
    rodape();
    if (alvo.vazio) sinal("idle");
    else if (existente) sinal("ja");
    else if (!tipo) sinal("digitando", { texto: atual.texto });
    else if (atual.cand) sinal("cand", { idades: atual.cand.map(c => idade(c.nascimento)) });
    else if (atual.busca || (tipo === "cnpj" && !atual.previa)) sinal("busca");
    else if (atual.d.nome || atual.d.razao || (tipo === "nome" && atual.escolhido)) sinal("achou", { nome: nome(nomeFicha()) });
    else sinal("tipo");
  }

  function textoBotao() {
    const { tipo } = atual;
    if (atual.previa?.existente) {
      if (aoUsar) return "Usar no Relatório";
      return modo === "novo" ? "Abrir Caso com Esta Ficha" : modo === "caso" ? "Pôr no Caso" : "Abrir a Ficha";
    }
    if (!def()) return "Digite ou Cole o Dado";
    if (aoUsar) return tipo === "nome" && !cpfDoNome() ? "Descubra ou Digite o CPF" : "Usar no Relatório";
    const semCpf = tipo === "nome" && !cpfDoNome();
    const sufixo = abreCaso() ? " e Abrir Caso" : casoEscolhido() ? " no Caso" : "";
    return (semCpf ? "Guardar Só o Nome" : def().cria) + sufixo;
  }

  function rodape() {
    const existente = atual.previa?.existente;
    const parado = !(existente || def()) || !!atual.busca || !!atual.cand || (documento(atual.tipo) && !atual.previa) ||
      (aoUsar && atual.tipo === "nome" && !cpfDoNome());
    const principal = ui.pe(textoBotao(), parado ? null : existente ? () => usarExistente(existente) : criar,
      existente && ["novo", "caso"].includes(modo) && !aoUsar ? secundario("Abrir Ficha", () => abrirFicha(existente.id)) : undefined);
    const caixa = document.createElement("div");
    caixa.className = "alvoRodape";
    if (def() && !existente) {
      const n = faltam();
      caixa.innerHTML = `<div class="alvoCels"><div><small>Ficha</small><b>${n ? n === 1 ? "Falta 1 Dado" : "Faltam " + n + " Dados" : "Pronta para Criar"}</b></div>
        <div><small>Gasto Agora</small><b class="num">${reais(estado.gasto)}</b></div></div>`;
    }
    caixa.append(principal.closest(".alvoAcoes") || principal);
    g.pe(caixa);
  }

  function secundario(texto, acao) {
    const b = document.createElement("button");
    b.type = "button";
    b.className = "alvoSecundario";
    b.textContent = texto;
    b.onclick = acao;
    return b;
  }

  function exigirMotivo() {
    if (motivoValido()) return;
    estado.motivoAberto = true;
    pintar();
    $("#motivoGaveta")?.focus();
    throw Error(`Escreva o motivo da consulta, com pelo menos ${minimo()} caracteres.`);
  }

  async function usarExistente(p) {
    const ficha = { id: p.id, documento: p.documento, nome: p.nome };
    if (aoUsar) {
      ui.g.dispensar();
      return aoUsar({ ...atual.alvo, ...ficha, documento_formatado: formatar(atual.alvo), origem: tipos[atual.tipo][0] });
    }
    if (modo === "caso") {
      await pedir("/caso/" + caso.id + "/pessoas", { pessoa: p.id });
      alterou();
      avisarInclusao(ficha, caso, false);
      return pronto({ tipo: atual.tipo, id: p.id, documento: p.documento, nome: p.nome, caso });
    }
    if (modo === "novo") {
      if (atual.tipo === "cpf") exigirMotivo();
      const dadosCaso = await pedir("/novo", { documento: p.documento, finalidade: estado.motivo.trim() || undefined });
      alterou();
      return irParaCaso(dadosCaso, p.documento);
    }
    abrirFicha(p.id);
  }

  async function criar() {
    const { tipo, alvo } = atual;
    const motivo = estado.motivo.trim();
    const doc = documento(tipo) ? alvo.valor : cpfDoNome();
    if (doc) {
      const tipoDoc = doc.length === 11 ? "cpf" : "cnpj";
      if (abreCaso() && tipoDoc === "cpf") exigirMotivo();
      const nomeDado = nomeFicha();
      const r = await pedir("/alvos", {
        valor: doc, tipo: tipoDoc, nome: nomeDado || undefined,
        nascimento: !atual.d.nasc && atual.dig.nasc?.trim() ? atual.dig.nasc.trim() : undefined,
        selecao_token: atual.escolhido ? atual.token : undefined, caso_id: casoEscolhido()?.id,
      });
      alterou();
      const ficha = { id: r.id, documento: doc, nome: nomeDado };
      if (aoUsar) {
        ui.g.dispensar();
        return aoUsar({ tipo: tipoDoc, valor: doc, ...ficha, documento_formatado: formatar({ tipo: tipoDoc, valor: doc }), origem: tipos[tipoDoc][0] });
      }
      let destino = casoEscolhido(), dadosCaso = null;
      if (r.criada || destino) avisarInclusao(ficha, destino, !!r.criada);
      if (abreCaso()) {
        dadosCaso = await pedir("/novo", { documento: doc, nome_pessoa: nomeDado || undefined, finalidade: motivo || undefined });
        destino = { id: dadosCaso.id, nome: dadosCaso.nome, novo: !dadosCaso.reaberto };
        alterou();
      }
      return pronto({ tipo: tipoDoc, id: r.id, desfazer: r.desfazer, documento: doc, nome: nomeDado, caso: destino, dadosCaso });
    }
    exigirMotivo();
    const apelido = def().campos.filter(([k]) => k !== "cpf" && k !== "nasc").map(([k]) => (atual.dig[k] || "").trim())
      .filter(Boolean).join(", ").slice(0, 120) || undefined;
    let salvo, dadosCaso = null, destino = casoEscolhido();
    if (abreCaso()) {
      dadosCaso = await pedir("/novo", { tipo, valor: alvo.valor, apelido, finalidade: motivo });
      destino = { id: dadosCaso.id, nome: dadosCaso.nome, novo: !dadosCaso.reaberto };
    } else {
      salvo = await pedir("/alvos/guardados", { tipo, valor: alvo.valor, apelido, caso_id: destino?.id, finalidade: motivo });
    }
    ultimoMotivo = motivo;
    alterou();
    document.dispatchEvent(new CustomEvent("estudio:outros-alvos", { detail: { casos: [destino?.id].filter(Boolean) } }));
    pronto({ tipo, semDocumento: true, salvo, nome: tipo === "nome" ? nome(alvo.valor) : "", caso: destino, dadosCaso });
  }

  function irParaCaso(dadosCaso, doc) {
    ui.g.fechar();
    if (abrirCaso) return abrirCaso(dadosCaso, doc);
    if (location.pathname === base) location.hash = "#resumo/" + Number(dadosCaso.id);
    else location.href = base + "#resumo/" + Number(dadosCaso.id);
  }

  function pronto(r) {
    versao++;
    clearTimeout(timer);
    const d = definicoes[r.tipo];
    const titulo = r.semDocumento && r.tipo === "nome" ? "Nome Guardado" : d.pronto;
    const sub = r.tipo === "nome" ? "Sem CPF por agora" : r.semDocumento ? tipos[r.tipo][3] + " " + formatar(atual.alvo) :
      tipos[r.tipo][3] + " " + formatar({ tipo: r.tipo, valor: r.documento });
    const casoTexto = r.caso ? (r.caso.novo ? "Caso Novo, Já Aberto" : "Caso " + (nome(r.caso.nome) || r.caso.id)) : "";
    const lugares = r.semDocumento ? [["list", "Pessoas, Outros Alvos"]] : [["users", "Pessoas"], ["busca", "Busca do Início"]];
    if (casoTexto) lugares.push(["folder", casoTexto]);
    const principalNome = nome(r.nome);
    $("[data-conteudo]").innerHTML = `<div class="centro"><h3>${esc(titulo)}</h3>
        <p class="nomeP">${esc(principalNome || sub)}</p>${principalNome ? `<p class="apoio num">${esc(sub)}</p>` : ""}</div>
      <p class="rot topo">Já Aparece Em</p>
      <div class="ondeAparece">${lugares.map(([i, t], n) => `<div class="onde" style="animation-delay:${250 + n * 180}ms">
        <span class="ic cinza">${icone(i)}</span><span class="tx">${esc(t)}</span><span class="ok">${icone("check")}</span></div>`).join("")}</div>
      <div class="depois"><button type="button" class="lnk" data-outro>Adicionar Outro</button>
        ${(r.desfazer || r.salvo?.desfazer) && !r.dadosCaso ? '<button type="button" class="lnk" data-desfazer>Desfazer</button>' : ""}</div>`;
    topo(tituloTopo(), r.tipo, apoioTopo());
    sinal("pronto", { nome: principalNome });
    $("[data-outro]").onclick = () => abrir({ caso, origem: modo, gaveta, abrirCaso, voltar });
    if (r.desfazer && !r.dadosCaso) {
      permitirDesfazer(ui, r, "/alvos", () => {
        alterou();
        document.dispatchEvent(new CustomEvent("estudio:alvo-desfeito", {
          detail: { pessoa: { id: r.id, documento: r.documento, nome: r.nome }, caso: r.caso },
        }));
      }, "A ficha foi retirada das suas Pessoas.");
    } else if (r.salvo?.desfazer && !r.dadosCaso) {
      permitirDesfazer(ui, r.salvo, "/alvos/guardados", () => {
        alterou();
        document.dispatchEvent(new CustomEvent("estudio:outros-alvos", { detail: { casos: [r.caso?.id].filter(Boolean) } }));
      }, "O alvo foi retirado de Outros Alvos.");
    }
    const principal = r.dadosCaso && modo !== "caso" ? ui.pe("Abrir o Caso", () => irParaCaso(r.dadosCaso, r.documento)) :
      r.semDocumento ? ui.pe(r.tipo === "nome" ? "Ver o Nome Guardado" : d.ver, () => abrirGuardado(r.salvo, { caso: r.caso })) :
        ui.pe("Abrir a Ficha", () => abrirFicha(r.id));
    if (r.semDocumento) return;
    // Completar Ficha abre a gaveta de objetivos da ficha nova (#766).
    const caixa = document.createElement("div");
    caixa.className = "alvoAcoes";
    caixa.append(secundario("Completar Ficha", () => {
      const acoes = window.estudioAcervo?.alvos;
      if (!acoes) {
        location.href = base + "#perfil/" + Number(r.id);
        return;
      }
      acoes.consultarPessoa({ pessoaId: r.id, casoId: r.caso?.id, completar: true });
    }), principal);
    g.pe(caixa);
  }

  // Digitar no valor reconhece de novo. Digitar num dado só conta o que falta.
  entrada.oninput = e => {
    if (e.isComposing) return;
    pintar();
    // O que foi colado ganha a máscara na hora. Digitado, só o CNPJ completo: 10 ou 11 números ainda
    // podem virar telefone, CPF ou o começo de um CNPJ, e o resto ganha a máscara ao sair do campo.
    const colado = e.inputType === "insertFromPaste" && ["cpf", "cnpj", "telefone"].includes(atual.tipo);
    const fim = entrada.selectionStart === entrada.value.length;
    if (fim && (colado || (atual.tipo === "cnpj" && e.inputType?.startsWith("insert")))) {
      const formatado = formatar(atual.alvo);
      if (formatado !== entrada.value) entrada.value = formatado;
    }
  };
  entrada.oncompositionend = pintar;
  entrada.onblur = () => {
    if (atual.tipo && !["nome", "processo"].includes(atual.tipo)) entrada.value = formatar(atual.alvo);
  };
  entrada.onkeydown = e => {
    if (e.key !== "Enter" || e.isComposing) return;
    e.preventDefault();
    const botao = g.el.querySelector(".pe .alvoPrincipal");
    if (botao && !botao.disabled) botao.click();
  };
  const varios = texto => colarVarios({ caso }, () => abrir({ caso, origem: modo, gaveta, abrirCaso, voltar }), texto);
  entrada.onpaste = e => {
    if (aoUsar) return;
    const texto = e.clipboardData?.getData("text/plain").trim();
    if (!texto || !/[\r\n;,\t]/.test(texto)) return;
    e.preventDefault();
    varios(texto);
  };
  $("[data-colar]").onclick = async () => {
    try {
      const texto = (await navigator.clipboard.readText()).trim();
      if (/[\r\n;,\t]/.test(texto) && !aoUsar) return varios(texto);
      entrada.value = texto;
      pintar();
    } catch {
      // Sem permissão para ler a área de transferência, o campo continua aceitando o Ctrl V.
    }
    entrada.focus();
  };
  $("[data-limpar]").onclick = () => {
    entrada.value = "";
    pintar();
    entrada.focus();
  };
  resto.onclick = e => {
    const botao = e.target.closest("button");
    if (!botao || ui.tela.inert) return;
    if (botao.dataset.tipo) {
      estado.escolhido = botao.dataset.tipo;
      atual.chave = null;
      pintar();
      entrada.focus();
    } else if (botao.matches("[data-varios]")) varios();
    else if (botao.matches("[data-motivo]")) {
      estado.motivoAberto = !estado.motivoAberto;
      pintar();
      if (estado.motivoAberto) $("#motivoGaveta")?.focus();
    } else if (botao.dataset.escolher) escolher(atual.cand[Number(botao.dataset.escolher)]);
    else if (botao.matches("[data-atalho]")) {
      try {
        exigirMotivo();
      } catch (erro) {
        return ui.erro(erro.message);
      }
      if (atual.tipo === "cpf") descobrirIdentidade(Number(atual.previa.identidade.preco) || 0);
      else if (atual.tipo === "nome") descobrirNome();
      else abrirConsulta(def().consulta[0], botao, { valor: atual.alvo.valor });
    }
  };
  resto.onkeydown = e => {
    if (e.key !== "Enter" || e.isComposing || !e.target.dataset.campo) return;
    e.preventDefault();
    const botao = g.el.querySelector(".pe .alvoPrincipal");
    if (botao && !botao.disabled) botao.click();
  };
  resto.oninput = e => {
    const campo = e.target;
    if (campo.id === "motivoGaveta") {
      estado.motivo = campo.value;
      if (motivoValido()) ultimoMotivo = campo.value.trim();
      return;
    }
    if (!campo.dataset.campo) return;
    if (campo.dataset.campo === "nasc" && e.inputType !== "deleteContentBackward") {
      const n = campo.value.replace(/\D/g, "").slice(0, 8);
      campo.value = n.replace(/^(\d{2})(\d)/, "$1/$2").replace(/^(\d{2}\/\d{2})(\d)/, "$1/$2");
    }
    atual.dig[campo.dataset.campo] = campo.value;
    rodape();
  };
  resto.onchange = e => {
    if (e.target.id === "casoDestino") {
      estado.destino = e.target.value;
      return rodape();
    }
    if (e.target.id !== "motivoGaveta") return;
    // Só troca o texto do cartão: repintar aqui engoliria o clique que tirou o foco do campo.
    const cartao = $(".motivo");
    if (cartao && motivoValido()) {
      const atalhoUsado = (motivos().atalhos || []).find(a => a.texto.trim().toLowerCase() === estado.motivo.trim().toLowerCase());
      cartao.classList.remove("vazio");
      cartao.querySelector("b").textContent = atalhoUsado?.rotulo || estado.motivo.trim();
      cartao.querySelector("em").textContent = "Escolhido agora";
      cartao.querySelector("[data-motivo]").textContent = "Trocar";
    }
    if (atual.tipo === "cpf" && atual.previa) automatica();
  };
  pintar();
  // O valor que chega pronto já aparece com a máscara.
  if (atual.tipo && !["nome", "processo"].includes(atual.tipo)) entrada.value = formatar(atual.alvo);
  if (copiar) {
    entrada.focus();
    entrada.select();
  } else if (!entrada.value && (tipo || !matchMedia("(max-width:760px)").matches)) entrada.focus({ preventScroll: true });
  return ui;
}

function botaoAchado(valorDoc, rotulo, achado) {
  const alvo = reconhecer(valorDoc || "");
  if (!documento(alvo.tipo)) return "";
  const n = rotulo && !/^[\d\s./-]+$/.test(rotulo) ? rotulo : "";
  return `<button type="button" class="alvoAchado" data-achado="${esc(achado)}"
    data-valor="${esc(formatar(alvo))}" data-rotulo="${esc(n)}" aria-haspopup="dialog">
    ${icone("plus")}Adicionar Como Alvo</button>`;
}

function abrirAchado(botao) {
  const { valor, rotulo, achado } = botao.dataset;
  abrir({ valor, nome: rotulo, achado, foco: botao });
}

window.EstudioAlvos = { abrir, listarGuardados, reconhecer, botaoAchado, abrirAchado };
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
    if (perfil && ["localizar", "bens", "dividas", "vinculos", "processos", "certidoes"].includes(perfil[2])) {
      history.replaceState(null, "", "#perfil/" + perfil[1]);
      acoes?.consultarPessoa({ pessoaId: Number(perfil[1]), familia: perfil[2] });
    }
  }, { once: true });
}
