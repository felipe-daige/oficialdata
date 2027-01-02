import { mascarar, reconhecer } from "./estudio-alvo.js";
import { instalarBusca } from "./estudio-busca-alvo.js";
import { colarVarios } from "./estudio-adicionar-lote.js";
import {
  abrirFicha, aviso, avisarInclusao, base, blocoBusca, casoAtual, chaveUnica, dataBr, baterMotivo, esc, escolherMotivo, formatar, icone, idade, linhaMotivo,
  listaCandidatos, montar, nome, pedir, permitirDesfazer, pessoas, preencher, reais, seloCota, tipos,
} from "./estudio-alvo-ui.js";
import { abrirConsulta, imovelParaRelatorio, processo, ufs } from "./estudio-alvo-consultas.js";
import { abrirGuardado, listarGuardados } from "./estudio-alvo-guardar.js";
import { abrirFichaNome, paginaFichaNome } from "./estudio-ficha-nome.js";

// Gaveta única de Adicionar (Felipe, 23/12/2026): Novo Caso, Buscar, Adicionar Alvo e No Caso
// abrem esta mesma tela. O dado que falta é preenchido sozinho quando sai sem custo e, quando
// custa, vira um botão com o preço. Nada desconta do saldo sem clique.
const origens = {
  novo: ["Novo Caso", "Comece por uma Pessoa ou Alvo"],
  buscar: ["Buscar", "Ache ou Adicione"],
  alvo: ["Adicionar Alvo", "Comece por Qualquer Dado"],
  acompanhar: ["Quem Acompanhar", "Acompanhar"],
  caso: ["Adicionar ao Caso", ""],
};
// Duas linhas: o que identifica (CPF, CNPJ, Placa, Imóvel) e o que só aponta para alguém.
const grade = [["cpf", "CPF"], ["cnpj", "CNPJ"], ["placa", "Placa"], ["imovel", "Imóvel"], ["telefone", "Telefone"], ["email", "E-mail"], ["nome", "Só o Nome"]];
const rotuloEntrada = "CPF, CNPJ, Nome, Placa ou Telefone";
// O imóvel só existe dentro do registro: a matrícula sozinha não basta, e o caso não nasce dele.
const camposImovel = { imUf: "uf", imCidade: "municipio", imCartorio: "cartorio" };
const definicoes = {
  cpf: { cria: "Criar Ficha", pronto: "Ficha Criada", campos: [["nome", "Nome", "Digite, se souber", "nome"], ["nasc", "Nascimento", "dd/mm/aaaa", "calendar"]] },
  cnpj: { cria: "Criar Ficha", pronto: "Ficha Criada", campos: [["razao", "Razão Social", "", "empresa"], ["sit", "Situação", "", "escudo"], ["abertura", "Abertura", "", "calendar"]] },
  nome: { cria: "Criar Ficha", pronto: "Ficha Criada", campos: [["cpf", "CPF", "000.000.000-00", "identidade"], ["nasc", "Nascimento", "dd/mm/aaaa, ajuda a achar", "calendar"]] },
  placa: {
    cria: "Guardar Veículo", pronto: "Veículo Guardado", ver: "Ver o Veículo",
    campos: [["modelo", "Modelo", "Digite, se souber", "carro"], ["dono", "Dono", "Nome ou CPF, se souber", "nome"]],
    consulta: [1, "confirmacao_veicular", "Descobrir Dono e Modelo", "Abre a consulta do veículo"],
  },
  telefone: {
    cria: "Guardar Telefone", pronto: "Telefone Guardado", ver: "Ver o Telefone",
    campos: [["titular", "Titular", "Nome ou CPF, se souber", "nome"]],
    consulta: [2, "titular_telefone", "Descobrir o Titular", "Abre a consulta do titular"],
  },
  email: {
    cria: "Guardar E-mail", pronto: "E-mail Guardado", ver: "Ver o E-mail",
    campos: [["titular", "Titular", "Nome ou CPF, se souber", "nome"]],
    consulta: [5, "titular_email", "Descobrir o Titular", "Abre a consulta do e-mail"],
  },
  imovel: { cria: "Guardar Imóvel", pronto: "Imóvel Guardado", ver: "Ver o Imóvel", campos: [["apelido", "Apelido", "Como você chama, se quiser", "note"]] },
};
// Quem pede motivo passa por três etapas. CNPJ e processo ficam numa tela só.
const etapas = ["Quem", "Justificar", "Conferir"];
const documento = tipo => tipo === "cpf" || tipo === "cnpj";
const vinculado = { cpf: "esta pessoa", nome: "esta pessoa", cnpj: "esta empresa", placa: "este veículo", telefone: "este telefone",
  email: "este e-mail", imovel: "este imóvel" };
// O que ganha máscara no campo. Nome, processo e matrícula ficam como foram digitados.
const mascarado = tipo => !!tipo && !["nome", "processo", "imovel"].includes(tipo);
const docSocio = ({ documento: d }) => /^\*{3}\d{6}\*{2}$/.test(d || "") ? "CPF " + d.replace(/^(\*{3})(\d{3})(\d{3})(\*{2})$/, "$1.$2.$3-$4") :
  d ? "CNPJ " + formatar({ tipo: "cnpj", valor: d }) : "";
const alterou = () => window.estudioAcervo?.alvos?.alterou();
const plural = (n, um, varios) => n === 1 ? "1 " + um : n + " " + varios;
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
  valor = "", tipo, caso = casoAtual(), achado, nome: sugestao = "", origem, foco, aoUsar, usar = "Usar no Relatório", pedeMotivo, usarVarios, soPessoa, voltar, gaveta, abrirCaso, copiar = false,
  aoAcompanhar,
} = {}) {
  if (aoUsar && tipo === "imovel") {
    const ui = montar({ titulo: "Adicionar Imóvel", arte: "imovel", origem: foco || origem, gaveta });
    return imovelParaRelatorio(ui, ui.corpo, valor, ui.vigente, aoUsar);
  }
  const acompanhando = typeof aoAcompanhar === "function";
  // O que segue igual em Adicionar Outro e na volta de Colar Vários.
  const comum = { gaveta, abrirCaso, voltar, aoUsar, usar, pedeMotivo, usarVarios };
  const modo = acompanhando ? "acompanhar" : aoUsar ? "alvo" : origens[origem] ? (origem === "caso" && !caso ? "alvo" : origem) : caso ? "caso" : "alvo";
  // Buscar de dentro de um caso já deixa o caso escolhido no seletor.
  const casoDaTela = modo === "buscar" && caso ? caso : null;
  if (modo !== "caso") caso = null;
  // No Caso, o caso da tela vem escolhido e pode ser trocado por outro ou por um caso novo.
  const casoInicial = modo === "caso" ? caso : casoDaTela;
  const dadosMotivo = motivos();
  ultimoMotivo ??= dadosMotivo.usado || dadosMotivo.ultimo || "";
  const estado = {
    escolhido: tipo, destino: modo === "novo" ? "novo" : casoInicial ? String(casoInicial.id) : "sem", casos: null, trocarCaso: false, vincular: !!casoInicial,
    motivo: ultimoMotivo, etapa: "quem", justificou: false, depois: null, gasto: 0,
    imovel: { uf: "", municipio: "", cartorio: "", municipios: null, cartorios: null, carregando: "", erro: "", seq: 0 },
  };
  let atual = {}, versao = 0, timer;
  const ui = montar({
    titulo: tituloTopo(), apoio: apoioTopo(), arte: acompanhando ? "bell" : tipo && tipos[tipo] ? tipo : "cpf",
    origem: typeof origem === "object" ? origem : foco, voltar, gaveta,
  });
  const { corpo, $, g } = ui;
  const particulas = !acompanhando && window.EstudioParticulas;
  if (acompanhando) g.etapasDe(["Adicionar", "Escolher", "Pronto"], 0);
  corpo.innerHTML = `${particulas ? `<div class="alvoIlus"><canvas role="img"
      aria-label="As partículas acompanham o que você digita e mostram o tipo reconhecido"></canvas></div>` : ""}
    <div class="alvoUnica" data-conteudo>
      <div data-entrada><label class="rot" for="alvoValor">${soPessoa || acompanhando ? "CPF, CNPJ ou Nome" : rotuloEntrada}</label>
      <div class="campo campoGrande"><span class="tico" data-tico></span>
        <input id="alvoValor" type="text" autocomplete="off" maxlength="255" spellcheck="false" autocorrect="off"
          placeholder="Cole ou digite aqui">
        <button type="button" class="colar" data-colar hidden>${icone("colar")}Colar</button>
        <button type="button" class="limpar" data-limpar aria-label="Limpar" hidden>${icone("cross")}</button></div>
      <p class="rec" data-rec aria-live="polite"></p></div>
      <div data-resto></div>
    </div>`;
  const entrada = $("#alvoValor");
  const resto = $("[data-resto]");
  const ilus = $(".alvoIlus");
  if (acompanhando) resto.classList.add("monPessoas");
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
    if (["justificar", "conferir"].includes(estado.etapa))
      return "Para " + (atual.tipo === "imovel" ? "Matrícula " + atual.alvo.valor : formatar(atual.alvo));
    if (achado) return "Achado em " + nome(achado);
    if (modo === "caso") {
      const c = casoEscolhido();
      return c ? nome(c.nome) || "Caso " + c.id : "Num Caso Novo";
    }
    return soPessoa ? "Pessoa ou Empresa" : origens[modo][1];
  }
  function casoEscolhido() {
    if (aoUsar || !/^\d+$/.test(estado.destino)) return null;
    return (estado.casos || []).find(c => String(c.id) === estado.destino) ||
      (casoInicial && String(casoInicial.id) === estado.destino ? casoInicial : null);
  }
  const vigente = v => ui.vigente() && v === versao;
  // Só pessoa e empresa voltam escolhidas a quem abriu. O resto fica guardado, como em qualquer lugar.
  const devolve = () => !!aoUsar && (documento(atual.tipo) || atual.tipo === "nome");
  const def = () => definicoes[atual.tipo];
  const comEtapas = () => !acompanhando && !!def() && atual.tipo !== "cnpj" && !atual.previa?.existente && estado.etapa !== "pronto";
  const comPrevia = () => ["cpf", "cnpj", "nome"].includes(atual.tipo) || ["placa", "telefone"].includes(atual.tipo);
  const motivoValido = () => estado.motivo.trim().length >= minimo();
  const cpfDoNome = () => {
    if (atual.tipo !== "nome") return null;
    if (atual.escolhido) return atual.escolhido.documento;
    const digitado = reconhecer(atual.dig.cpf || "");
    return digitado.tipo === "cpf" || digitado.ambiguo ? digitado.valor.replace(/\D/g, "") : null;
  };
  // Marcou o vínculo e ainda não disse a qual caso.
  const faltaCaso = () => !aoUsar && ["buscar", "alvo"].includes(modo) && estado.vincular && estado.destino === "sem";
  const abreCaso = () => !aoUsar && estado.destino === "novo" && atual.tipo !== "imovel";
  // Aviso de caso repetido: o mesmo documento, placa ou telefone já tem um caso aberto na conta.
  // Nunca bloqueia. Criar Mesmo Assim segue o caminho de sempre e avisa o servidor para não reabrir.
  const casoRepetido = () => abreCaso() && !atual.repetido ? atual.previa?.caso_aberto : null;
  // Só o nome não diz quem é: a ficha com o mesmo nome aparece antes, e o homônimo segue com um clique.
  const mesmoNome = () => atual.tipo === "nome" && !aoUsar && !abreCaso() && !atual.outra && atual.previa?.mesmo_nome?.length ? atual.previa.mesmo_nome : null;
  // Saiu do caso da tela: o pronto oferece abrir o caso escolhido.
  const outroCaso = r => modo === "caso" && !!r.caso && String(r.caso.id) !== String(caso.id);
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
    // Com o Imóvel escolhido, o número digitado é a matrícula. Nome, e-mail ou placa ainda se reconhecem.
    const matricula = texto.replace(/\s+/g, "");
    let alvo = !texto ? { vazio: true } :
      estado.escolhido === "imovel" && /^\d[\dA-Za-z.\/-]{0,39}$/.test(matricula) && /[1-9]/.test(matricula) ?
        { tipo: "imovel", valor: matricula } : reconhecer(texto);
    if (alvo.ambiguo && ["cpf", "telefone"].includes(estado.escolhido))
      alvo = alvo.candidatos.find(c => c.tipo === estado.escolhido) || alvo;
    if (soPessoa && alvo.tipo && !["cpf", "cnpj", "nome"].includes(alvo.tipo))
      alvo = { erro: "Informe um CPF, CNPJ ou nome." };
    if (aoUsar && alvo.tipo === "processo") alvo = { erro: "Informe um CPF, CNPJ, nome, placa, telefone ou e-mail." };
    if (acompanhando && alvo.ambiguo) alvo = alvo.candidatos.find(c => c.tipo === "cpf") || alvo;
    if (acompanhando && alvo.tipo && !["cpf", "cnpj", "nome"].includes(alvo.tipo))
      alvo = { erro: "Informe um CPF, CNPJ ou nome das suas Pessoas." };
    const chave = alvo.ambiguo ? "?" + alvo.valor : alvo.tipo ? alvo.tipo + ":" + alvo.valor : "~" + texto;
    if (chave === atual.chave) return;
    versao++;
    clearTimeout(timer);
    atual = { chave, alvo, tipo: alvo.tipo, texto, d: {}, orig: {}, dig: {}, previa: null };
    if (alvo.tipo === "cpf" && sugestao && !/^[\d\s./-]+$/.test(sugestao)) atual.dig.nome = nome(sugestao);
    if (acompanhando) {
      timer = setTimeout(buscarPessoas, texto ? 220 : 0, versao, texto);
      return;
    }
    if (comPrevia()) timer = setTimeout(previa, 250, versao);
  }

  // A barra só é refeita quando muda. Ficha que já existe não tem o que conferir: justifica e conclui.
  let trilhoAtual = "";
  function trilho() {
    const nomes = comEtapas() ? etapas : estado.etapa === "justificar" ? etapas.slice(0, 2) : [];
    const n = ["quem", "justificar", "conferir"].indexOf(estado.etapa);
    const chave = nomes.length + "," + n;
    if (chave === trilhoAtual) return;
    trilhoAtual = chave;
    if (nomes.length) g.etapasDe(nomes, n);
    else g.etapa(null);
  }

  // `depois` é o que o Continuar de Justificar conclui. Sem ele, segue para Conferir.
  function ir(etapa, depois = null) {
    if (mascarado(atual.tipo)) entrada.value = formatar(atual.alvo);
    g.el.querySelector("h2").focus({ preventScroll: true });
    estado.etapa = etapa;
    estado.depois = depois;
    if (etapa === "justificar") estado.justificou = true;
    if (etapa === "quem") atual.repetido = false;
    g.voltarPara(etapa === "quem" ? voltar : () => ir(etapa === "conferir" && estado.justificou ? "justificar" : "quem"));
    resto.replaceChildren();
    pintar();
    g.el.querySelector(".corpo").scrollTop = 0;
    automatica();
  }

  // Sai de Quem. A ficha ou o caso que já existe só se sabe com a prévia: o clique espera por ela.
  function continuar() {
    atual.avancar = comPrevia() && !atual.previa;
    if (atual.avancar || mesmoNome()) return rodape();
    ir(motivoValido() ? "conferir" : "justificar");
  }

  function concluirMotivo() {
    ultimoMotivo = estado.motivo.trim();
    if (estado.depois) return estado.depois();
    ir("conferir");
    baterMotivo(resto);
  }

  async function buscarPessoas(v, texto) {
    try {
      const fichas = await pessoas(texto);
      if (!vigente(v)) return;
      atual.pessoas = fichas.filter(p => documento(reconhecer(p.documento).tipo) || reconhecer(p.documento).ambiguo);
      atual.previa = { existente: atual.pessoas.find(p => p.documento === atual.alvo.valor) };
    } catch (err) {
      if (vigente(v)) atual.erroPessoas = err.message;
    }
    if (vigente(v)) pintar();
  }

  function seletorPessoas() {
    const lista = atual.pessoas || [];
    const mensagem = atual.erroPessoas || (!atual.pessoas ? "Buscando…" :
      atual.texto ? "Nenhuma Pessoa Encontrada" : "Nenhuma Pessoa Recente");
    return `<p class="rot topo">Nas Suas Pessoas</p><div class="monPessoasLista">
      ${lista.length ? lista.map((p, i) => {
        const tipo = p.documento.length === 11 ? "cpf" : "cnpj";
        const doc = tipos[tipo][3] + " " + formatar({ tipo, valor: p.documento });
        return `<button type="button" class="linha" data-pessoa-acompanhar="${i}">
          <span class="ic cinza">${categoriasEstudio.icone(tipo === "cpf" ? "pessoa" : "empresa")}</span>
          <span class="tx"><b>${esc(nome(p.nome, p.documento || atual.tipo) || doc)}</b><small>${esc(doc)}</small></span>${icone("arrow")}</button>`;
      }).join("") : `<p role="status">${esc(mensagem)}</p>`}
      </div>`;
  }

  async function previa(v) {
    try {
      const r = await pedir("/alvos/previa", { valor: atual.alvo.valor, tipo: ["cpf", "telefone"].includes(atual.tipo) ? atual.tipo : undefined });
      if (!vigente(v)) return;
      atual.previa = r;
      // A ida à origem conta nas grátis do dia: a barra lateral passa a mostrar o número novo.
      if (r.gratis) window.consumoEstudio?.atualizar({ gratis: r.gratis.ilimitado ? null : { livres: r.gratis.restantes, limite: r.gratis.limite } });
      const e = r.empresa;
      if (e) {
        Object.assign(atual.d, { razao: e.razao_social || "", sit: nome(e.situacao_cadastral), abertura: dataBr(e.data_inicio_atividade) });
        for (const k of ["razao", "sit", "abertura"]) if (atual.d[k]) atual.orig[k] = "Receita Federal";
      }
    } catch {
      if (!vigente(v)) return;
      atual.previa = { falhou: true };
    }
    const avancar = atual.avancar;
    atual.avancar = false;
    pintar();
    if (avancar && comEtapas() && !casoRepetido() && !mesmoNome()) continuar();
    else automatica();
  }

  // Decisão do Felipe: sozinho só quando não toca o saldo.
  function automatica() {
    const id = atual.previa?.identidade;
    if (estado.etapa !== "conferir" || atual.tipo !== "cpf" || !id?.disponivel || !id.automatica || atual.tentou || atual.busca || atual.d.nome) return;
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
      const falta = estado.escolhido === "telefone" ? null : numeros && estado.escolhido === "cnpj" && digitos.length < 14 ? [14 - digitos.length, "CNPJ"] :
        numeros && digitos.length < 11 ? [11 - digitos.length, "CPF"] :
        numeros && digitos.length > 11 && digitos.length < 14 ? [14 - digitos.length, "CNPJ"] : null;
      if (falta) texto = (falta[0] === 1 ? "Falta 1 Número" : "Faltam " + falta[0] + " Números") + " para o " + falta[1];
      else if (estado.escolhido === "telefone" && digitos.length < 10) texto = "Digite o DDD e o número.";
      else if (/\d/.test(atual.texto) || atual.texto.includes("@")) [texto, classe] = [alvo.erro, "erro"];
      else texto = "Ainda não reconheci. Para nome, digite nome e sobrenome.";
    } else if (estado.escolhido && tipos[estado.escolhido])
      texto = estado.escolhido === "nome" ? "Digite o nome e o sobrenome." :
        (["placa", "imovel"].includes(estado.escolhido) ? "Digite a " : "Digite o ") + tipos[estado.escolhido][3] + ".";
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
    entrada.placeholder = pedido === "imovel" ? "Número da Matrícula" : pedido ? tipos[pedido][1] : "Cole ou digite aqui";
    const rotulo = $('label[for="alvoValor"]');
    const textoRotulo = aoUsar || acompanhando ? rotulo.textContent :
      estado.escolhido === "imovel" && (vazio || atual.tipo === "imovel") ? "Matrícula do Imóvel" : rotuloEntrada;
    if (rotulo.textContent !== textoRotulo) rotulo.textContent = textoRotulo;
    // O teclado do tipo escolhido continua durante a digitação.
    entrada.inputMode = { cpf: "numeric", cnpj: "numeric", telefone: "tel", email: "email" }[estado.escolhido] || "text";
    topo(tituloTopo(), acompanhando ? "bell" : atual.tipo && tipos[atual.tipo] ? atual.tipo : "cpf", apoioTopo());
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
    const conteudo = v ? `<b class="num sobe">${esc(["nome", "razao", "mae"].includes(k) ? nome(v, k === "razao" ? "PJ" : "PF") : v)}</b><em class="sobe">${esc(atual.orig[k] || "")}, agora</em>` :
      ocupado(k) ? '<span class="sk" role="img" aria-label="Buscando"></span>' :
        atual.tipo === "cnpj" ? `<b class="falta">${atual.previa?.gratis?.mensagem ? "A Busca Grátis Volta Amanhã" : "A Receita completa ao criar"}</b>` :
          `<input class="inp" data-campo="${k}" aria-label="${esc(rotulo)}" placeholder="${esc(dica)}" autocomplete="off"
            ${k === "nasc" ? 'inputmode="numeric" maxlength="10"' : k === "cpf" ? 'inputmode="numeric" maxlength="14"' : 'maxlength="120"'}
            value="${esc(atual.dig[k] || "")}">`;
    return `<div class="dado"><span class="ic cinza">${categoriasEstudio.icone(simbolo)}</span><span class="tx"><small>${esc(rotulo)}</small>${conteudo}</span></div>`;
  }

  function faltam() {
    if (atual.tipo === "cnpj") return 0;
    if (atual.tipo === "imovel") return Object.values(camposImovel).filter(k => !estado.imovel[k]).length;
    return def().campos.filter(([k]) => !atual.d[k] && !(atual.dig[k] || "").trim()).length;
  }

  function botaoAtalho(titulo, apoio, preco, cota) {
    const buscando = !!atual.busca;
    const selo = cota ? seloCota(typeof cota === "object" ? cota : null)
      : window.seloConsumo({ tipo: "pago", valor: Number(preco) || 0 });
    return `<button type="button" class="atalho" data-atalho ${buscando ? "disabled" : ""}>
      <span class="ic">${buscando ? '<span class="gira" aria-hidden="true"></span>' : icone("brilho")}</span>
      <span class="tx"><b>${esc(titulo)}</b><small>${esc(buscando ? "Buscando agora" : apoio)}</small></span>
      <span class="preco">${selo}</span></button>`;
  }
  // As grátis do dia que a prévia do CNPJ devolve, contadas no servidor.
  function seloGratis() {
    const g = atual.previa?.gratis;
    if (!g) return "";
    return window.seloConsumo(g.ilimitado ? { tipo: "ilimitado" } : { tipo: "gratis", usado: g.limite - g.restantes, limite: g.limite });
  }

  // O atalho só aparece onde a busca existe para a conta e ainda falta o dado.
  function atalho() {
    const { tipo, previa: p } = atual;
    if (tipo === "cpf") {
      const id = p?.identidade;
      if (atual.d.nome) return "";
      if (id?.estado === "restrita") return blocoBusca(tipo, id, !!atual.busca);
      if (!id?.disponivel) return "";
      // Busca sem custo não pede clique: ela já roda sozinha.
      if (id.automatica && (!atual.tentou || atual.busca || !atual.erroBusca)) return "";
      return blocoBusca(tipo, id, !!atual.busca);
    }
    if (tipo === "nome") {
      const b = p?.busca;
      if (atual.cand || atual.escolhido || atual.buscouNome) return "";
      return b?.estado === "restrita" || b?.disponivel ? blocoBusca(tipo, b, !!atual.busca) : "";
    }
    const consulta = def()?.consulta;
    if (!consulta || !atual.consulta) return "";
    if (atual.consulta.estado === "restrita") return window.acessoRestrito(atual.consulta, consulta[2]);
    const { valor, cota } = atual.consulta;
    return botaoAtalho(consulta[2], consulta[3], valor, cota && !cota.cheia ? cota : null);
  }

  // Preço da consulta direta de placa e telefone, para o botão Descobrir.
  async function ofertaConsulta(v) {
    try {
      const dados = await pedir("/consultas?modo=atalhos");
      const fonte = dados?.itens?.find(i => i.chave === def().consulta[1] && (i.disponivel || i.estado === "restrita"));
      if (!vigente(v) || !fonte) return;
      atual.consulta = fonte;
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
      // Justificar não mostra caso, e o pronto já substituiu o formulário.
      if (!ui.vigente() || estado.etapa === "pronto" || estado.etapa === "justificar") return;
      // A lista chega depois de Trocar: o seletor redesenhado continua com o foco.
      const focado = document.activeElement?.id === "casoDestino";
      pintar();
      if (focado) $("#casoDestino")?.focus({ preventScroll: true });
    } catch {
      // Sem a lista, o alvo segue sem caso. No Caso, o caso da tela continua escolhido.
    }
  }

  // No Caso, começa fechado numa linha com o caso da tela: quem abriu de dentro de um caso quer o alvo em
  // algum caso. Em Buscar e Adicionar Alvo o vínculo é opcional (Felipe, 31/12/2026): sem nenhum caso na
  // conta nada aparece, e com casos uma caixa de marcar abre o seletor. Caso novo nasce em Novo Caso.
  function seletorCaso() {
    if (!["buscar", "alvo", "caso"].includes(modo) || aoUsar) return "";
    // O caso nasce de documento ou de alvo do caso; o imóvel entra num caso que já existe.
    const podeAbrir = atual.tipo !== "imovel";
    if (!podeAbrir && estado.destino === "novo") estado.destino = modo === "caso" ? String(caso.id) : "sem";
    carregarCasos();
    if (modo === "caso" && !estado.trocarCaso) {
      const c = casoEscolhido();
      return `<p class="rot topo">Caso</p>
        <button type="button" class="linha casoLinha" data-trocar-caso>
          <span class="ic">${categoriasEstudio.icone("folder")}</span><span class="tx"><b>${esc(c ? nome(c.nome) || "Caso " + c.id : "Abrir um Caso Novo")}</b>
          <small>${c ? "O alvo entra neste caso" : "O caso nasce com o alvo"}</small></span><span class="lnk">Trocar</span></button>`;
    }
    const lista = [...(estado.casos || [])];
    if (casoInicial && !lista.some(c => String(c.id) === String(casoInicial.id))) lista.unshift(casoInicial);
    const nomes = lista.map(c => [String(c.id), nome(c.nome) || "Caso " + c.id]);
    const seletor = opcoes => `<select id="casoDestino" class="sel">${opcoes.map(([v, r]) =>
      `<option value="${esc(v)}"${v === estado.destino ? " selected" : ""}>${esc(r)}</option>`).join("")}</select>`;
    if (modo === "caso") return `<label class="rot topo" for="casoDestino">Caso</label>
      ${seletor([...(podeAbrir ? [["novo", "Abrir um Caso Novo"]] : []), ...nomes])}`;
    if (!lista.length) return "";
    return `<label class="vincularCaso"><input type="checkbox" class="odMarca" id="vincularCaso"${estado.vincular ? " checked" : ""}>
        <span>Vincular ${vinculado[atual.tipo]} a um caso existente</span></label>
      ${estado.vincular ? `<label class="rot topo" for="casoDestino">Caso</label>
        ${seletor([...(estado.destino === "sem" ? [["sem", "Escolha o Caso"]] : []), ...nomes])}` : ""}`;
  }

  // Estado, cidade e cartório vêm da mesma lista que a consulta da matrícula usa. Nada é cotado aqui.
  function escolherLocal(k, valor) {
    const l = estado.imovel;
    l[k] = valor;
    l.erro = "";
    if (k === "uf") Object.assign(l, { municipio: "", cartorio: "", municipios: null, cartorios: null });
    if (k === "municipio") Object.assign(l, { cartorio: "", cartorios: null });
    if (k === "uf" && valor) return carregarLocal("municipios");
    if (k === "municipio" && valor) return carregarLocal("cartorios");
    l.seq++;
    l.carregando = "";
    pintar();
  }

  async function carregarLocal(parte) {
    const l = estado.imovel;
    const seq = ++l.seq;
    l.carregando = parte;
    pintar();
    try {
      const params = new URLSearchParams({ uf: l.uf, fonte: "registradores_matricula" });
      if (parte === "cartorios") params.set("municipio", l.municipio);
      const dados = await pedir("/app/consulta/nova/fontes/" + parte + "-cartorio?" + params);
      if (seq !== l.seq) return;
      if (!dados?.[parte]?.length) throw Error("Não há cartório de imóveis para esta escolha. Confira o estado e a cidade.");
      l[parte] = dados[parte];
      // Cidade com um cartório só já vem com ele escolhido.
      if (parte === "cartorios" && l.cartorios.length === 1) l.cartorio = String(l.cartorios[0].numero);
    } catch (e) {
      if (seq !== l.seq) return;
      l.erro = e.message;
    }
    l.carregando = "";
    if (!ui.vigente()) return;
    // Quem escolheu e esperou segue para o próximo campo.
    const seguir = document.activeElement?.id === (parte === "municipios" ? "imUf" : "imCidade");
    pintar();
    const proximo = $(parte === "municipios" ? "#imCidade" : l.cartorio ? '[data-campo="apelido"]' : "#imCartorio");
    if (seguir && proximo && !proximo.disabled) proximo.focus({ preventScroll: true });
  }

  function avisoRepetido(c) {
    const primeiro = atual.tipo === "cpf" && nome(c.pessoa || "").split(" ")[0];
    const quem = primeiro || { cpf: "Este CPF", cnpj: "Esta empresa", placa: "Este veículo", telefone: "Este telefone" }[atual.tipo];
    const achado = c.ultimo_achado;
    return `<div class="alvoRepetido">${aviso(quem + " já tem um caso aberto", "atencao")}
      <div class="dados">
        <div class="dado"><span class="ic cinza">${categoriasEstudio.icone("folder")}</span><span class="tx"><small>Caso</small>
          <b>${esc(nome(c.nome) || "Caso " + Number(c.id))}</b></span></div>
        <div class="dado"><span class="ic cinza">${categoriasEstudio.icone("doc")}</span><span class="tx"><small>Último Achado</small>
          <b${achado ? "" : ' class="falta"'}>${esc(achado?.valor || "Nenhum Achado")}</b></span></div>
      </div></div>`;
  }

  function abrirRepetido(c) {
    ui.g.fechar();
    if (location.pathname === base) location.hash = "#caso/" + Number(c.id);
    else location.href = base + "#caso/" + Number(c.id);
  }

  function jaCadastrado(p) {
    // Com o aviso de caso repetido, a ficha aparece só pelo nome: o aviso já diz onde ela está.
    const repetido = casoRepetido();
    return `<div class="para"><span class="ic ok">${categoriasEstudio.icone(p.documento.length === 11 ? "pessoa" : "empresa")}</span>
        <span class="tx"><small>Já Está nas Suas Pessoas</small><b>${esc(nome(p.nome, p.documento || atual.tipo) || formatar(atual.alvo))}</b></span></div>
      ${repetido ? "" : `<div class="dados">
        <div class="dado"><span class="ic cinza">${categoriasEstudio.icone("identidade")}</span><span class="tx"><small>${tipos[atual.tipo][3]}</small>
          <b class="num">${esc(formatar(atual.alvo))}</b></span></div>
        <div class="dado"><span class="ic cinza">${categoriasEstudio.icone("folder")}</span><span class="tx"><small>Casos</small>
          <b>${p.casos ? "Em " + plural(p.casos, "Caso", "Casos") : "Em Nenhum Caso"}</b></span></div>
      </div>
      <p class="apoio nota">Nada é criado de novo. A mesma ficha entra onde você estiver.</p>`}
      ${(modo === "novo" || abreCaso()) && atual.tipo === "cpf" && motivoValido() ? linhaMotivo(estado.motivo.trim()) : ""}
      ${modo === "caso" ? seletorCaso() : ""}`;
  }

  function avisoMesmoNome(fichas) {
    const onde = f => (f.documento ? "CPF " + formatar({ tipo: "cpf", valor: f.documento }) : "Sem CPF") + (f.caso_nome ? ", no caso " + nome(f.caso_nome) : "");
    const nota = '<p class="apoio nota">Pode ser a mesma pessoa ou um homônimo.</p>';
    if (fichas.length === 1) return `<div class="para"><span class="ic ok">${categoriasEstudio.icone("identidade")}</span>
        <span class="tx"><small>Já Existe uma Ficha com Este Nome</small><b>${esc(nome(fichas[0].nome))}</b><small class="num">${esc(onde(fichas[0]))}</small></span></div>${nota}`;
    return `<p class="rot topo">${fichas.length} Fichas com Este Nome</p><div class="dados lista">${fichas.map((f, i) =>
      `<div class="cand">${identidadeEstudio.letras(f.nome, "PF")}<span class="tx"><b>${esc(nome(f.nome))}</b><small class="num">${esc(onde(f))}</small></span>
        <button type="button" class="odBotao" data-mesmo="${i}">Ver Ficha</button></div>`).join("")}</div>${nota}`;
  }
  const verMesmoNome = f => f.alvo ? abrirFichaNome({ id: f.alvo, valor: f.nome }) : verFicha(f);

  function vazio() {
    // O Novo Caso não nasce de um imóvel: ali a grade fica com as seis de antes.
    const lista = grade.filter(([t]) => soPessoa ? ["cpf", "cnpj", "nome"].includes(t) : t !== "imovel" || modo !== "novo");
    return `<p class="rot topo">Ou Comece Pelo Tipo</p>
      <div class="tipos3${lista.length === 7 ? " sete" : ""}">${lista.map(([t, r]) =>
        `<button type="button" class="tipo" data-tipo="${t}" aria-pressed="${estado.escolhido === t}">
          <span class="tq">${icone(tipos[t][2])}</span>${esc(r)}</button>`).join("")}</div>
      ${soPessoa ? "" : `<button type="button" class="linha" data-varios><span class="ic cinza">${categoriasEstudio.icone("list")}</span>
        <span class="tx"><b>Colar Vários de Uma Vez</b><small>Uma lista ou uma planilha</small></span>${icone("arrow")}</button>`}`;
  }

  function duvida() {
    return `<p class="rot topo">Este Número É o Quê?</p><div class="tipos3 dois">${atual.alvo.candidatos.map(c =>
      `<button type="button" class="tipo" data-tipo="${c.tipo}"><span class="tq">${icone(tipos[c.tipo][2])}</span>${tipos[c.tipo][3]}</button>`).join("")}</div>`;
  }

  // Os sócios da mesma ficha pública da prévia. A ficha da empresa já os mostra sozinha, sem custo.
  function blocoSocios() {
    const s = atual.previa?.socios;
    if (aoUsar || atual.tipo !== "cnpj" || !s?.total) return "";
    const vistos = atual.todosSocios ? s.itens : s.itens.slice(0, 3);
    const mais = s.itens.length - vistos.length;
    return `<p class="rot topo">${plural(s.total, "Sócio", "Sócios")} na Receita Federal</p>
      <div class="dados lista socios">${vistos.map(x => `<div class="cand">${identidadeEstudio.letras(x.nome, x.tipo_pessoa)}
        <span class="tx"><b title="${esc(nome(x.nome, x.documento || x.cnpj))}">${esc(nome(x.nome, x.documento || x.cnpj))}</b>${x.qualificacao ? `<small>${esc(x.qualificacao)}</small>` : ""}
        ${docSocio(x) ? `<small class="num">${esc(docSocio(x))}</small>` : ""}</span></div>`).join("")}
        ${mais > 0 ? `<button type="button" class="maisSocios" data-mais-socios>${icone("plus")}Ver Mais ${mais}</button>` : ""}</div>
      <p class="auto junto"><span>Vêm Junto para a Ficha</span>${seloGratis()}</p>`;
  }

  function formImovel() {
    const l = estado.imovel;
    const opcoes = (lista, vazio, atualV, rotulo = x => x, valor = x => x) => `<option value="">${esc(vazio)}</option>` +
      (lista || []).map(x => `<option value="${esc(valor(x))}"${String(valor(x)) === String(atualV) ? " selected" : ""}>${esc(rotulo(x))}</option>`).join("");
    const lista = (id, rotulo, simbolo, html, desligado) => `<div class="dado"><span class="ic cinza">${categoriasEstudio.icone(simbolo)}</span>
      <span class="tx"><small>${rotulo}</small><select id="${id}" class="inp" aria-label="${rotulo}"${desligado ? " disabled" : ""}>${html}</select></span></div>`;
    const carregando = parte => l.carregando === parte ? "Carregando" : "";
    return `<h3>Onde Está Registrado</h3>
      <p class="apoio">Cada cartório tem a sua numeração.</p>
      ${l.erro ? aviso(l.erro, "atencao") : ""}
      <div class="dados">
        ${lista("imUf", "Estado", "flag", opcoes(ufs, "Escolha o Estado", l.uf))}
        ${lista("imCidade", "Cidade", "pin", opcoes(l.municipios, carregando("municipios") || (l.uf ? "Escolha a Cidade" : "Escolha o Estado Antes"),
          l.municipio, nome), !l.municipios)}
        ${lista("imCartorio", "Cartório", "registro", opcoes(l.cartorios, carregando("cartorios") || (l.municipio ? "Escolha o Cartório" : "Escolha a Cidade Antes"),
          l.cartorio, c => c.rotulo, c => c.numero), !l.cartorios)}
        ${linhaDado(...def().campos[0])}
      </div>
      ${avisoGuardado()}
      ${seletorCaso()}`;
  }

  function avisoGuardado() {
    return aoUsar && !devolve() ? aviso("Fica guardado nas suas Pessoas. Para usar aqui, informe o CPF ou o CNPJ de alguém.") : "";
  }

  function formulario() {
    const { tipo } = atual;
    if (tipo === "imovel") return formImovel();
    const d = def();
    const girando = (tipo === "cnpj" && !atual.previa) || atual.busca === "auto";
    const auto = tipo === "cnpj" ? (!atual.previa ? "Buscando na Receita Federal" : atual.d.razao ? "Preenchido pela Receita Federal" : "") :
      tipo === "cpf" && atual.busca === "auto" ? "Buscando nome e nascimento" :
        tipo === "cpf" && atual.achou ? { conhecido: "Preenchido sozinho, já conhecido", cota: "Preenchido sozinho", pago: "Preenchido pela busca" }[atual.achou] : "";
    // O selo fica na linha que diz de onde veio o dado: na dos sócios quando há sócios.
    const seloAuto = tipo === "cnpj" && atual.d.razao && !atual.previa?.socios?.total ? seloGratis()
      : tipo === "cpf" && atual.achou === "cota" ? seloCota() : "";
    const esgotou = tipo === "cnpj" && atual.previa?.gratis?.mensagem;
    const campos = tipo === "cnpj" && atual.previa && !atual.d.razao ? d.campos.slice(0, 1) : d.campos;
    const linhas = campos.map(c => linhaDado(...c));
    if (tipo === "cpf" && atual.d.mae) linhas.push(linhaDado("mae", "Mãe", "", "users"));
    if (tipo === "nome" && atual.escolhido) linhas.unshift(linhaDado("nome", "Nome Completo", "", "nome"));
    const cand = atual.cand || [];
    const bloco = preencher[tipo] ? atalho() : "";
    return `${bloco}
      <h3>Dados Básicos da Ficha</h3>
      ${auto ? `<p class="auto${girando ? "" : " ok"}">${girando ? '<span class="gira" aria-hidden="true"></span>' : icone("check")}<span>${esc(auto)}</span>${seloAuto}</p>` :
        esgotou ? `${aviso(esgotou, "atencao")}<div class="faixaConsumo">${window.seloConsumo({ tipo: "gratis", usado: atual.previa.gratis.limite, limite: atual.previa.gratis.limite })}<a href="/app/planos?estudio=1">Assinar para Ilimitado</a></div>` :
        `<p class="apoio">${bloco ? "Ou digite você mesmo." : atual.buscouNome ? "Preencha o que souber." : "Preencha o que souber. O resto, descubra."}</p>`}
      ${bloco ? "" : atalho()}
      ${atual.erroBusca ? aviso(atual.erroBusca, "atencao") : ""}
      ${cand.length ? listaCandidatos(cand) : ""}
      <div class="dados">${linhas.join("")}</div>
      ${avisoGuardado()}
      ${blocoSocios()}
      ${seletorCaso()}`;
  }

  function pintar() {
    if (!ui.vigente()) return;
    reconhecerEntrada();
    rec();
    campoTopo();
    $("[data-entrada]").hidden = estado.etapa !== "quem";
    if (ilus) ilus.hidden = estado.etapa === "justificar";
    ui.erro();
    if (acompanhando) {
      resto.innerHTML = seletorPessoas();
      const p = atual.previa?.existente;
      ui.pe(documento(atual.tipo) ? "Continuar" : "Escolha uma Pessoa ou Digite o Documento",
        documento(atual.tipo) ? () => aoAcompanhar(p || { documento: atual.alvo.valor }) : null);
      return;
    }
    trilho();
    // Resposta que chega durante a escolha não apaga o que a pessoa escreve em Outro.
    if (estado.etapa === "justificar") {
      if (!$(".motivosConsulta")) escolherMotivo(resto, { motivo: estado.motivo.trim(), minimo: minimo(), aoMudar: motivo => {
        estado.motivo = motivo;
        ui.erro();
        rodape();
      } });
      return rodape();
    }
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
    const repetido = !alvo.vazio && !alvo.ambiguo && casoRepetido();
    resto.innerHTML = (repetido ? avisoRepetido(repetido) : "") +
      (alvo.vazio ? vazio() : alvo.ambiguo ? duvida() : existente ? jaCadastrado(existente) :
        estado.etapa === "quem" && mesmoNome() ? avisoMesmoNome(mesmoNome()) :
        estado.etapa === "conferir" ? linhaMotivo(estado.motivo.trim()) + formulario() : def() && !comEtapas() ? formulario() : "");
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
    else if (atual.d.nome || atual.d.razao || (tipo === "nome" && atual.escolhido)) sinal("achou", { nome: nome(nomeFicha(), tipo) });
    else sinal("tipo");
  }

  function textoBotao() {
    const { tipo } = atual;
    if (atual.previa?.existente) {
      if (aoUsar) return usar;
      return modo === "novo" || (modo === "caso" && abreCaso()) ? "Abrir Caso com Esta Ficha" : modo === "caso" ? "Pôr no Caso" : "Ver Ficha";
    }
    if (comEtapas() && estado.etapa === "quem") return "Continuar";
    if (!def()) return "Digite ou Cole o Dado";
    if (faltaCaso()) return "Escolha o Caso";
    if (devolve()) return tipo === "nome" && !cpfDoNome() ? "Descubra ou Digite o CPF" : usar;
    const semCpf = tipo === "nome" && !cpfDoNome();
    const sufixo = abreCaso() ? " e Abrir Caso" : casoEscolhido() ? " no Caso" : "";
    return (semCpf ? "Criar Ficha sem CPF" : def().cria) + sufixo;
  }

  function rodape() {
    if (estado.etapa === "justificar") return ui.pe("Continuar", motivoValido() ? concluirMotivo : null);
    const existente = atual.previa?.existente;
    const quem = comEtapas() && estado.etapa === "quem";
    const parado = quem ? !!atual.avancar : !(existente || def()) || !!atual.busca || !!atual.cand || (documento(atual.tipo) && !atual.previa) ||
      (aoUsar && atual.tipo === "nome" && !cpfDoNome()) || (atual.tipo === "imovel" && faltam() > 0) ||
      (!existente && faltaCaso());
    const seguir = existente ? () => usarExistente(existente) : quem ? async () => continuar() : criar;
    const repetido = casoRepetido();
    const iguais = quem && mesmoNome();
    let principal;
    if (atual.cand) principal = ui.pe("Nenhuma Destas", async () => {
      // Nada é buscado de novo: a lista sai e o CPF pode ser digitado, ou a ficha nasce sem ele.
      atual.cand = null;
      pintar();
    });
    else if (iguais) {
      const outra = () => {
        atual.outra = true;
        continuar();
      };
      principal = iguais.length > 1 ? ui.pe("É Outra Pessoa", async () => outra())
        : ui.pe("Ver Ficha", async () => verMesmoNome(iguais[0]), secundario("É Outra Pessoa", outra));
    } else if (repetido) {
      const mesmoAssim = secundario("Criar Mesmo Assim", () => ui.executar(() => {
        atual.repetido = true;
        return seguir().catch(e => {
          atual.repetido = false;
          throw e;
        });
      }, mesmoAssim));
      mesmoAssim.disabled = parado;
      mesmoAssim.dataset.repetido = "";
      principal = ui.pe("Abrir Caso", () => abrirRepetido(repetido), mesmoAssim);
    } else principal = ui.pe(textoBotao(), parado ? null : seguir,
      existente && ["novo", "caso"].includes(modo) && !aoUsar ? secundario("Ver Ficha", () => verFicha(existente)) : undefined);
    const caixa = document.createElement("div");
    caixa.className = "alvoRodape";
    if (def() && !existente && !quem) {
      const n = faltam();
      const imovel = atual.tipo === "imovel";
      caixa.innerHTML = `<div class="alvoCels"><div><small>${imovel ? "Imóvel" : "Ficha"}</small>
          <b>${n ? n === 1 ? "Falta 1 Dado" : "Faltam " + n + " Dados" : imovel ? "Pronto para Guardar" : "Pronta para Criar"}</b></div>
        <div><small>Gasto Agora</small><b class="num">${reais(estado.gasto)}</b></div></div>`;
      // Só a prévia do CNPJ gasta das grátis do dia. O número vem do servidor, já com a criação.
      const g = atual.tipo === "cnpj" ? atual.previa?.gratis : null;
      if (g && !g.ilimitado) {
        const usado = Math.min(g.limite, g.limite - Math.max(0, g.sobram));
        caixa.prepend(window.barraConsumoEstudio({ rotulo: "Grátis Depois Desta", usado, limite: g.limite,
          valor: usado.toLocaleString("pt-BR") + " de " + g.limite.toLocaleString("pt-BR") + " Usadas" }));
      }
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

  // Sem o motivo, a ação espera Justificar e o Continuar de lá a conclui.
  function exigirMotivo(depois) {
    if (motivoValido()) return true;
    ir("justificar", depois);
    return false;
  }

  // Na própria gaveta. Fora do Estúdio, a ficha é outra página.
  function verFicha(p, casoId) {
    if (location.pathname !== base) return abrirFicha(p.id);
    document.dispatchEvent(new CustomEvent("estudio:ver-ficha", {
      detail: { id: p.id, nome: nome(p.nome, p.documento) || formatar({ tipo: p.documento.length === 11 ? "cpf" : "cnpj", valor: p.documento }), documento: p.documento, casoId },
    }));
  }

  async function usarExistente(p) {
    const ficha = { id: p.id, documento: p.documento, nome: p.nome };
    if (aoUsar) {
      if (pedeMotivo && atual.tipo === "cpf" && !exigirMotivo(() => usarExistente(p))) return;
      ui.g.dispensar();
      return aoUsar({ ...atual.alvo, ...ficha, finalidade: estado.motivo.trim(), documento_formatado: formatar(atual.alvo), origem: tipos[atual.tipo][0] });
    }
    if (modo === "caso" && abreCaso()) {
      if (atual.tipo === "cpf" && !exigirMotivo(() => usarExistente(p))) return;
      const dadosCaso = await pedir("/novo", { documento: p.documento, finalidade: estado.motivo.trim() || undefined, repetido: atual.repetido || undefined });
      alterou();
      return pronto({ tipo: atual.tipo, id: p.id, documento: p.documento, nome: p.nome, dadosCaso,
        caso: { id: dadosCaso.id, nome: dadosCaso.nome, novo: !dadosCaso.reaberto } });
    }
    if (modo === "caso") {
      const destino = casoEscolhido();
      await pedir("/caso/" + destino.id + "/pessoas", { pessoa: p.id });
      alterou();
      avisarInclusao(ficha, destino, false);
      return pronto({ tipo: atual.tipo, id: p.id, documento: p.documento, nome: p.nome, caso: destino });
    }
    if (modo === "novo") {
      if (atual.tipo === "cpf" && !exigirMotivo(() => usarExistente(p))) return;
      const dadosCaso = await pedir("/novo", { documento: p.documento, finalidade: estado.motivo.trim() || undefined, repetido: atual.repetido || undefined });
      alterou();
      return irParaCaso(dadosCaso, p.documento);
    }
    verFicha(p);
  }

  async function criar() {
    const { tipo, alvo } = atual;
    const motivo = estado.motivo.trim();
    const doc = documento(tipo) ? alvo.valor : cpfDoNome();
    if (doc) {
      const tipoDoc = doc.length === 11 ? "cpf" : "cnpj";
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
        return aoUsar({ tipo: tipoDoc, valor: doc, ...ficha, finalidade: motivo, documento_formatado: formatar({ tipo: tipoDoc, valor: doc }), origem: tipos[tipoDoc][0] });
      }
      let destino = casoEscolhido(), dadosCaso = null;
      if (r.criada || destino) avisarInclusao(ficha, destino, !!r.criada);
      if (abreCaso()) {
        dadosCaso = await pedir("/novo", { documento: doc, nome_pessoa: nomeDado || undefined, finalidade: motivo || undefined,
          repetido: atual.repetido || undefined });
        destino = { id: dadosCaso.id, nome: dadosCaso.nome, novo: !dadosCaso.reaberto };
        alterou();
      }
      const socios = Array.isArray(r.socios) && r.socios.length ? r.socios.length : atual.previa?.socios?.total || 0;
      return pronto({ tipo: tipoDoc, id: r.id, desfazer: r.desfazer, documento: doc, nome: nomeDado, caso: destino, dadosCaso, socios });
    }
    // Do nome, o que se guarda à parte é o nascimento digitado: ele entra na ficha quando o CPF chegar.
    const apelido = tipo === "nome" ? atual.dig.nasc?.trim() || undefined : def().campos.filter(([k]) => k !== "cpf" && k !== "nasc").map(([k]) => (atual.dig[k] || "").trim())
      .filter(Boolean).join(", ").slice(0, 120) || undefined;
    let salvo, dadosCaso = null, destino = casoEscolhido();
    if (abreCaso()) {
      dadosCaso = await pedir("/novo", { tipo, valor: alvo.valor, apelido, finalidade: motivo, repetido: atual.repetido || undefined });
      destino = { id: dadosCaso.id, nome: dadosCaso.nome, novo: !dadosCaso.reaberto };
    } else {
      const l = estado.imovel;
      const valor = tipo === "imovel" ? { uf: l.uf, municipio: l.municipio, cartorio: Number(l.cartorio), valor: alvo.valor } : alvo.valor;
      salvo = await pedir("/alvos/guardados", { tipo, valor, apelido, caso_id: destino?.id, finalidade: motivo, outra: atual.outra });
    }
    alterou();
    document.dispatchEvent(new CustomEvent("estudio:outros-alvos", { detail: { casos: [destino?.id].filter(Boolean) } }));
    pronto({ tipo, semDocumento: true, salvo, nome: tipo === "nome" ? nome(alvo.valor) : "", caso: destino, dadosCaso });
  }

  function irParaCaso(dadosCaso, doc) {
    ui.g.fechar();
    if (abrirCaso) return abrirCaso(dadosCaso, doc);
    if (location.pathname === base) location.hash = "#caso/" + Number(dadosCaso.id);
    else location.href = base + "#caso/" + Number(dadosCaso.id);
  }

  function pronto(r) {
    versao++;
    clearTimeout(timer);
    estado.etapa = "pronto";
    trilho();
    g.voltarPara(voltar);
    if (ilus) ilus.hidden = false;
    const d = definicoes[r.tipo];
    const titulo = r.tipo === "nome" && r.salvo?.criado === false ? "Já Está nas Suas Pessoas" : d.pronto;
    // O imóvel guardado volta do servidor com estado, cidade e cartório já normalizados.
    const imovel = r.tipo === "imovel" ? r.salvo?.valor || {} : null;
    const sub = imovel ? `${imovel.cartorio}º RI de ${nome(imovel.municipio)}, ${imovel.uf}` :
      r.tipo === "nome" ? "Sem CPF" : r.semDocumento ? tipos[r.tipo][3] + " " + formatar(atual.alvo) :
        tipos[r.tipo][3] + " " + formatar({ tipo: r.tipo, valor: r.documento });
    const casoTexto = r.caso ? (r.caso.novo ? "Caso Novo, Já Aberto" : "Caso " + (nome(r.caso.nome) || r.caso.id)) : "";
    const lugares = r.tipo === "nome" ? [["users", "Pessoas"]] : r.semDocumento ? [["list", "Pessoas, Outros Alvos"]] : [["users", "Pessoas"], ["busca", "Busca do Início"]];
    if (r.socios) lugares.push(["rede", plural(r.socios, "Sócio", "Sócios") + " na Ficha"]);
    if (casoTexto) lugares.push(["folder", casoTexto]);
    if (modo === "caso" && r.caso) {
      // O topo passa a nomear o caso onde o alvo entrou, inclusive o caso que acabou de nascer.
      if (!(estado.casos || []).some(c => String(c.id) === String(r.caso.id))) estado.casos = [...(estado.casos || []), r.caso];
      estado.destino = String(r.caso.id);
    }
    const principalNome = imovel ? "Matrícula " + imovel.valor : nome(r.nome, r.tipo);
    $("[data-conteudo]").innerHTML = `<div class="centro"><h3>${esc(titulo)}</h3>
        <p class="nomeP">${esc(principalNome || sub)}</p>${principalNome ? `<p class="apoio num">${esc(sub)}</p>` : ""}</div>
      <p class="rot topo">Já Aparece Em</p>
      <div class="ondeAparece">${lugares.map(([i, t], n) => `<div class="onde" style="animation-delay:${250 + n * 180}ms">
        <span class="ic cinza">${categoriasEstudio.icone(i)}</span><span class="tx">${esc(t)}</span><span class="ok">${icone("check")}</span></div>`).join("")}</div>
      <div class="depois"><button type="button" class="lnk" data-outro>Adicionar Outro</button>
        ${(r.desfazer || r.salvo?.desfazer) && !r.dadosCaso ? '<button type="button" class="lnk" data-desfazer>Desfazer</button>' : ""}</div>`;
    topo(tituloTopo(), r.tipo, apoioTopo());
    sinal("pronto", { nome: principalNome });
    $("[data-outro]").onclick = () => abrir({ caso: modo === "caso" ? r.caso || caso : caso, origem: modo, ...comum });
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
      }, r.tipo === "nome" ? "A ficha foi retirada das suas Pessoas." : "O alvo foi retirado de Outros Alvos.");
    }
    g.el.querySelector("h2").focus({ preventScroll: true });
    const abrirOCaso = () => irParaCaso(r.dadosCaso || r.caso, r.documento);
    const temCaso = (r.dadosCaso && modo !== "caso") || outroCaso(r);
    // Só com o CPF a ficha abre pedindo o básico, e o botão já diz isso.
    if (!r.semDocumento) ui.pe(r.tipo === "cpf" && !r.nome && !temCaso ? "Preencher Nome e Nascimento" : "Ver Ficha", () => verFicha(r, r.caso?.id), temCaso ? secundario("Abrir o Caso", abrirOCaso) : undefined);
    else if (temCaso) ui.pe("Abrir o Caso", abrirOCaso);
    else ui.pe(r.tipo === "nome" ? "Ver Ficha" : d.ver, () => abrirGuardado(r.salvo, { caso: r.caso }));
  }

  // Digitar no valor reconhece de novo. Digitar num dado só conta o que falta.
  entrada.oninput = e => {
    if (e.isComposing) return;
    const fim = entrada.selectionStart === entrada.value.length;
    const digitou = fim && !e.inputType?.startsWith("delete");
    // Com o tipo escolhido na grade, a máscara entra a cada tecla. Apagar não a refaz.
    if (digitou) {
      const comMascara = mascarar(estado.escolhido, entrada.value);
      if (comMascara !== entrada.value) entrada.value = comMascara;
    }
    pintar();
    // O que foi colado ganha a máscara na hora. Digitado, só o CNPJ completo: 10 ou 11 números ainda
    // podem virar telefone, CPF ou o começo de um CNPJ, e o resto ganha a máscara ao sair do campo.
    const colado = e.inputType === "insertFromPaste" && ["cpf", "cnpj", "telefone"].includes(atual.tipo);
    if (fim && (colado || (atual.tipo === "cnpj" && e.inputType?.startsWith("insert")))) {
      const formatado = formatar(atual.alvo);
      if (formatado !== entrada.value) entrada.value = formatado;
    }
  };
  entrada.oncompositionend = pintar;
  entrada.onblur = () => {
    if (mascarado(atual.tipo)) entrada.value = formatar(atual.alvo);
  };
  entrada.onkeydown = e => {
    if (e.key !== "Enter" || e.isComposing) return;
    e.preventDefault();
    const botao = g.el.querySelector(".pe .alvoPrincipal");
    if (botao && !botao.disabled) botao.click();
  };
  const varios = texto => colarVarios({ caso, usar: usarVarios, concluir: aoUsar && voltar }, () => abrir({ caso, origem: modo, ...comum }), texto);
  entrada.onpaste = e => {
    if (soPessoa || acompanhando) return;
    const texto = e.clipboardData?.getData("text/plain").trim();
    if (!texto || !/[\r\n;,\t]/.test(texto)) return;
    e.preventDefault();
    varios(texto);
  };
  $("[data-colar]").onclick = async () => {
    try {
      const texto = (await navigator.clipboard.readText()).trim();
      if (/[\r\n;,\t]/.test(texto) && !soPessoa && !acompanhando) return varios(texto);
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
    if (botao.hasAttribute("data-pessoa-acompanhar")) {
      const p = atual.pessoas[Number(botao.dataset.pessoaAcompanhar)];
      if (p) ui.executar(() => aoAcompanhar(p), botao);
      return;
    }
    if (botao.dataset.tipo) {
      estado.escolhido = botao.dataset.tipo;
      atual.chave = null;
      pintar();
      entrada.focus();
    } else if (botao.matches("[data-varios]")) varios();
    else if (botao.matches("[data-trocar-caso]")) {
      estado.trocarCaso = true;
      pintar();
      $("#casoDestino")?.focus();
    } else if (botao.matches("[data-mais-socios]")) {
      atual.todosSocios = true;
      pintar();
    }
    else if (botao.matches("[data-trocar-motivo]")) ir("justificar", estado.etapa === "quem" ? () => ir("quem") : null);
    else if (botao.dataset.mesmo) verMesmoNome(mesmoNome()[Number(botao.dataset.mesmo)]);
    else if (botao.dataset.escolher) escolher(atual.cand[Number(botao.dataset.escolher)]);
    else if (botao.matches("[data-atalho]")) {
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
    if (!campo.dataset.campo) return;
    if (campo.dataset.campo === "nasc" && e.inputType !== "deleteContentBackward") {
      const n = campo.value.replace(/\D/g, "").slice(0, 8);
      campo.value = n.replace(/^(\d{2})(\d)/, "$1/$2").replace(/^(\d{2}\/\d{2})(\d)/, "$1/$2");
    }
    if (campo.dataset.campo === "cpf" && !e.inputType?.startsWith("delete") && campo.selectionStart === campo.value.length)
      campo.value = mascarar("cpf", campo.value);
    atual.dig[campo.dataset.campo] = campo.value;
    rodape();
  };
  resto.onchange = e => {
    if (e.target.id === "vincularCaso") {
      estado.vincular = e.target.checked;
      const casos = estado.casos || [];
      // Com um caso só não há o que escolher.
      estado.destino = !estado.vincular ? "sem" : casoInicial ? String(casoInicial.id) : casos.length === 1 ? String(casos[0].id) : "sem";
      pintar();
      if (estado.vincular) $("#casoDestino")?.focus({ preventScroll: true });
      $("#casoDestino")?.scrollIntoView({ block: "nearest" });
      return;
    }
    if (e.target.id === "casoDestino") {
      estado.destino = e.target.value;
      // O topo, o botão e o motivo acompanham o caso escolhido.
      return pintar();
    }
    if (camposImovel[e.target.id]) escolherLocal(camposImovel[e.target.id], e.target.value);
  };
  pintar();
  // O valor que chega pronto já aparece com a máscara.
  if (mascarado(atual.tipo)) entrada.value = formatar(atual.alvo);
  // O alvo que já vem pronto começa em Justificar, ou em Conferir com o motivo lembrado.
  if (comEtapas() && !copiar) continuar();
  if (copiar) {
    entrada.focus();
    entrada.select();
  } else if (!entrada.value && (tipo || !matchMedia("(max-width: 760px)").matches)) entrada.focus({ preventScroll: true });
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

window.EstudioAlvos = { abrir, colarVarios, abrirFichaNome, paginaFichaNome, listarGuardados, reconhecer, botaoAchado, abrirAchado };
instalarBusca(abrir);

// O mesmo cabeçalho serve também Processos e os painéis do Estúdio.
// Atravessar de página só pode abrir o formulário, nunca executar uma consulta.
if (location.pathname === base) {
  const pedido = history.state?.atalhoEstudio;
  if (pedido) history.replaceState(null, "");
  const perfil = location.hash.match(/^#perfil\/(\d+)\/([a-z]+)$/);
  if (pedido || perfil) window.addEventListener("DOMContentLoaded", () => {
    const acoes = window.estudioAcervo?.alvos;
    if (pedido && [0, 1, 2, 3, 5].includes(pedido.indice)) acoes?.direta(pedido.indice, null, pedido.entrada);
    if (perfil && ["localizar", "bens", "dividas", "vinculos", "processos", "certidoes"].includes(perfil[2])) {
      history.replaceState(null, "", "#perfil/" + perfil[1]);
      acoes?.consultarPessoa({ pessoaId: Number(perfil[1]), familia: perfil[2] });
    }
  }, { once: true });
}
