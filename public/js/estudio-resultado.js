"use strict";

// Resultado da consulta, uma pessoa por vez, na gaveta do Estúdio. O servidor já leu cada fonte
// como o PDF da ficha (ResultadoPorPessoa): aqui só se apresenta, sem reinterpretar estado nem achado.
(() => {
  const cores = { restricao: "rs", alerta: "at", andamento: "es", limpo: "ok", ok: "ok", info: "az", neutro: "cz" };
  const conectivos = /^(?:de|da|das|do|dos|e)$/i;
  const logoValido = /^\/?images\/orgaos\/(?:[\w-]+\/)*[\w.-]+\.(?:png|svg|jpe?g|webp)$/;
  // Os ícones das linhas do PDF (ResultadoFonte) no traço do Estúdio.
  const simbolos = { lista: "list", dinheiro: "wallet", relogio: "clock", balanca: "processo", pasta: "folder", casa: "home",
    mapa: "pin", alfinete: "pin", certificado: "certificate", pessoas: "users", historico: "renovar", recibo: "doc", predio: "predio" };
  const extras = {
    predio: "M4 21V3h10v18M14 9h6v12M2 21h20M8 7h2M8 11h2M8 15h2",
    info: "M21 12a9 9 0 1 1-18 0 9 9 0 1 1 18 0M12 8v5m0 3.5h.01",
    limpo: "M21 12a9 9 0 1 1-18 0 9 9 0 1 1 18 0m-12.5 0 2.5 2.5 4.5-5",
    baixo: "m6 9 6 6 6-6",
  };
  const palavras = s => String(s || "").trim().split(/\s+/).filter(Boolean);
  const normalizar = s => String(s ?? "").normalize("NFD").replace(/\p{M}/gu, "").toLowerCase().trim();
  const dia = s => /^\d{4}-\d{2}-\d{2}/.test(s || "") ? s.slice(0, 10).split("-").reverse().join("/") : s || "";
  const numero = n => Number(n).toLocaleString("pt-BR");
  const documento = p => p.documento ? (p.pj ? "CNPJ " : "CPF ") + FichaMascaras.formatar("documento", p.documento) : "";
  const nomeDe = p => p.nome || p.rotulo || documento(p) || "Alvo sem documento";
  const textoFontes = (n, aberta) => (aberta ? "Esconder " : "Ver ") +
    (n === 1 ? "a 1 fonte consultada" : "as " + numero(n) + " fontes consultadas");

  function identidade(p) {
    const nome = palavras(p.nome).filter(w => !conectivos.test(w));
    const iniciais = p.pj ? nome.slice(0, 2) : [nome[0], nome.length > 1 ? nome.at(-1) : ""];
    const ini = iniciais.map(w => (w || "")[0] || "").join("").toUpperCase();
    const curto = p.nome ? palavras(p.nome).slice(0, p.pj ? 2 : 1).join(" ") : palavras(nomeDe(p)).slice(0, 2).join(" ");
    return { chave: p.chave, nivel: p.nivel, nome: nomeDe(p), curto: curto.replace(/[,.;:]$/, ""), forma: p.pj ? "pj" : "pf",
      ini, simbolo: ini ? undefined : p.pj ? "empresa" : p.documento ? "pessoa" : "doc", documento: p.nome ? documento(p) : "" };
  }

  const reais = n => (n / 100).toLocaleString("pt-BR", { style: "currency", currency: "BRL" });
  const frases = new Intl.ListFormat("pt-BR");
  const plural = (n, um, muitos) => numero(n) + " " + (n === 1 ? um : muitos);
  const comprovanteValido = /^\/app\/consulta\/resultado\/\d+\/comprovante\/[\w-]+(?:(?::|%3A)[A-Z]{2})?$/;
  function caminhoPdf(url) {
    if (!url) return;
    try {
      const caminho = new URL(url, location.origin).pathname;
      if (comprovanteValido.test(caminho)) return caminho + "?preview=1";
    } catch { /* Comprovante indisponível. */ }
  }

  const respostaMolde = v => `<span class="rpSelo" data-tom="{{${v}.tom}}">{{${v}.rotulo}}</span>`;
  const movimento = matchMedia("(prefers-reduced-motion: reduce)");
  function contar(el, valor, formata = numero, substituir = String) {
    if (movimento.matches || !Number.isFinite(valor) || valor <= 0) return;
    const inicio = performance.now();
    el.setAttribute("aria-label", substituir(formata(valor)));
    const quadro = agora => {
      if (!el.isConnected || movimento.matches) {
        el.textContent = substituir(formata(valor));
        return;
      }
      const t = Math.max(0, Math.min(1, (agora - inicio) / 800)); // O primeiro quadro pode ser anterior ao início.
      el.textContent = substituir(formata(Math.round(valor * (1 - (1 - t) ** 3))));
      if (t < 1) requestAnimationFrame(quadro);
    };
    requestAnimationFrame(quadro);
  }

  function porFamilia(pessoa) {
    const grupos = new Map();
    for (const f of pessoa.assuntos.flatMap(a => a.fontes)) {
      const familia = (Object.hasOwn(f, "familia") ? f.familia : familiasEstudio.daFonte(f.chave.split(":")[0])) || "outras";
      if (!grupos.has(familia)) grupos.set(familia, []);
      grupos.get(familia).push(f);
    }
    return grupos;
  }

  function sinais(p) {
    const grupos = porFamilia(p);
    const atencao = new Set(p.achados.map(a => a.chave));
    const bens = new Set((p.bens || []).map(a => a.chave));
    return familiasEstudio.ordem.filter(k => k !== "outras" || grupos.has(k)).map(k => {
      const fontes = grupos.get(k);
      const situacao = !fontes ? "Não Consultada" : fontes.some(f => atencao.has(f.chave)) ? "Atenção"
        : fontes.some(f => bens.has(f.chave)) ? "Bem Encontrado"
          : fontes.some(f => EstudioTela.estadoFonte(f.estado).pendencia) ? "Resposta Pendente" : "Consultada";
      return { simbolo: familiasEstudio.simbolo(k), rotulo: familiasEstudio.titulo(k) + ", " + situacao,
        tom: situacao === "Atenção" ? "alerta" : situacao === "Bem Encontrado" ? "info" : situacao === "Não Consultada" ? "" : "neutro" };
    });
  }

  function achado(a, i) {
    const processo = a.selo === "Parte ré";
    // Na fonte com Consta, o fato pode repetir o selo. O nome da consulta diz mais.
    const titulo = a.titulo && a.titulo !== a.selo ? a.titulo : a.nome;
    return { ...a, i, titulo,
      onde: a.mais ? "" : processo || a.selo === "Ônus" || a.selo === "Encontrado" ? a.frase || a.orgao : a.orgao,
      quando: a.data && !a.mais ? (processo ? "Distribuído em " : "Consultado em ") + dia(a.data) : "" };
  }

  // Só desenhos locais e logos da pasta de órgãos. A cor do tom vai no estilo da própria peça.
  function decorar(el) {
    for (const lugar of el.querySelectorAll("[data-icone]")) {
      const nome = lugar.dataset.icone;
      if (!lugar.firstElementChild || lugar.desenho !== nome) lugar.innerHTML = window.iconeEstudio(nome, extras);
      lugar.desenho = nome;
    }
    for (const lugar of el.querySelectorAll(".rpLogo")) {
      const caminho = lugar.dataset.logo;
      if (lugar.firstElementChild && lugar.desenho === caminho) continue;
      lugar.desenho = caminho;
      if (!caminho || !logoValido.test(caminho)) {
        lugar.innerHTML = window.iconeEstudio("doc");
        continue;
      }
      const img = new Image();
      img.alt = "";
      img.onerror = () => { if (lugar.contains(img)) lugar.innerHTML = window.iconeEstudio("doc"); };
      img.src = "/" + caminho.replace(/^\//, "");
      lugar.replaceChildren(img);
    }
    for (const pdf of el.querySelectorAll("[data-pdf]")) pdf.href = caminhoPdf(pdf.dataset.pdf);
    for (const barra of el.querySelectorAll("[data-proporcao]")) barra.style.width = barra.dataset.proporcao + "%";
    for (const lugar of el.querySelectorAll("[data-tom]")) {
      const cor = cores[lugar.dataset.tom] || "cz";
      lugar.style.color = "var(--rp-" + cor + ")";
      if (lugar.matches(".rpSelo, .rpLimpo")) lugar.style.backgroundColor = `var(--rp-${cor}-fundo)`;
    }
  }

  const avatar = (v, classe = "") => `<span class="rpIni ${classe} {{${v}.forma}}" data-icone="{{${v}.simbolo}}"
    aria-hidden="true">{{${v}.ini}}</span>`;

  class TrocaPessoas extends EstudioTela.Resultado {
    static molde = `<sc-if value="{{fichas}}"><div class="rpTroca" role="group" aria-label="Pessoas da Consulta">
        <button type="button" class="rpVerLote" aria-label="Ver Todas as Pessoas"><span data-icone="list" aria-hidden="true"></span></button>
        <sc-for list="{{pessoas}}" as="x"><button type="button" class="rpFicha" data-chave="{{x.chave}}"
          aria-pressed="{{x.atual}}" title="{{x.nome}}">${avatar("x")}<span>{{x.curto}}</span>
          <span class="rpContador" data-tom="{{x.nivel}}" aria-label="{{x.rotuloContagem}}">
            <sc-if value="{{x.temAchados}}">{{x.contagem}}</sc-if>
            <sc-if value="{{x.semAchados}}"><span data-icone="check" aria-hidden="true"></span></sc-if>
            <sc-if value="{{x.pendente}}"><span data-icone="clock" aria-hidden="true"></span></sc-if>
          </span></button></sc-for>
      </div></sc-if>
      <sc-if value="{{voltar}}"><button type="button" class="rpVoltarLote rpVerLote"><span data-icone="list" aria-hidden="true"></span> Todas as Pessoas</button></sc-if>
      <sc-if value="{{lista}}"><div class="rpListaPessoas">
        <sc-if value="{{buscavel}}"><input type="search" class="rpBusca" placeholder="Nome, CPF ou CNPJ" aria-label="Buscar Pessoa por Nome ou Documento"></sc-if>
        <ul><sc-for list="{{pessoas}}" as="x"><li><button type="button" class="rpOpcao" data-chave="{{x.chave}}"
          data-nome="{{x.busca}}" data-doc="{{x.digitos}}">${avatar("x")}
          <span class="rpTexto"><b class="rpOpcaoNome">{{x.nome}}</b><span class="apoio">{{x.veredito}}</span>
            <span class="rpSinais"><sc-for list="{{x.sinais}}" as="s"><span role="img" data-icone="{{s.simbolo}}" data-tom="{{s.tom}}"
              title="{{s.rotulo}}" aria-label="{{s.rotulo}}"></span></sc-for></span></span>
          <span class="rpConta">{{x.rotuloContagem}}</span></button></li></sc-for></ul>
        <p class="apoio rpNenhuma" role="status" hidden>Nenhuma pessoa com esse nome ou documento.</p>
      </div></sc-if>`;
    aoMontar(el) {
      el.className = "rpTopo";
      decorar(el);
    }
  }
  EstudioTela.definir("resultado:pessoas", TrocaPessoas);

  const achadosMolde = (lista, classe) => `<ul class="rpLista"><sc-for list="{{${lista}}}" as="a"><li data-chave="{{a.id}}" data-novo="{{a.novo}}" data-cascata>
    <button type="button" class="rpAchado" data-fonte="{{a.chave}}" data-indice="{{a.i}}" data-tipo="${classe}">
      <span class="rpLogo" data-logo="{{a.logo}}" data-manter></span>
      <span class="rpTexto"><b>{{a.titulo}}</b><sc-if value="{{a.onde}}"><span class="apoio">{{a.onde}}</span></sc-if>
        <sc-if value="{{a.quando}}"><span class="apoio">{{a.quando}}</span></sc-if></span>
      <sc-if value="{{a.selo}}"><span class="rpSelo rpCarimbo" data-tom="{{a.tom}}">{{a.selo}}</span></sc-if>
      <span class="rpSeta" data-icone="arrow" aria-hidden="true"></span>
    </button></li></sc-for></ul>`;
  class PessoaResultado extends EstudioTela.Resultado {
    static molde = `<header class="rpCabecalho" data-cascata>${avatar("p", "maior")}
        <div><h3>{{p.nome}}</h3><sc-if value="{{p.documento}}"><p class="apoio rpDoc">{{p.documento}}</p></sc-if>
          <p class="rpVeredito">{{p.veredito}}</p>
        </div></header>
      <dl class="rpFaixas" data-cascata hidden="{{semFaixas}}">
        <div data-tom="{{dividas.tom}}" hidden="{{dividas.oculta}}"><dt>Dívidas Encontradas</dt><dd><b data-centavos="{{dividas.centavos}}">{{dividas.valor}}</b><span>{{dividas.apoio}}</span></dd></div>
        <div data-tom="{{inventario.tom}}" hidden="{{inventario.oculta}}"><dt>Bens Encontrados</dt><dd><b data-conta="{{inventario.conta}}">{{inventario.valor}}</b><span>{{inventario.apoio}}</span></dd></div>
      </dl>
      <div class="rpCobertura" data-cascata>
        <div class="rpBarra" aria-hidden="true"><i data-proporcao="{{cobertura.respondidas}}"></i><i data-proporcao="{{cobertura.andamento}}"></i><i data-proporcao="{{cobertura.faltou}}"></i></div>
        <p class="apoio">{{cobertura.texto}}</p>
      </div>
      <section class="rpAchados" aria-label="Pontos de Atenção">
        <sc-if value="{{achados.length}}"><h4>Pontos de Atenção <span class="rpConta">{{conta}}</span></h4>
          ${achadosMolde("achados", "atencao")}</sc-if>
        <sc-if value="{{limpo}}"><p class="rpLimpo" data-tom="{{limpo.tom}}"><span data-icone="{{limpo.icone}}" aria-hidden="true"></span>{{limpo.texto}}</p></sc-if>
      </section>
      <section class="rpAchados" aria-label="Bens Encontrados" hidden="{{semBens}}">
        <h4>Bens Encontrados <span class="rpConta">{{bens.length}}</span></h4>${achadosMolde("bens", "bem")}
      </section>
      <div class="rpProximo" data-manter></div>
      <section class="rpFontes">
        <button type="button" class="rpAbrirFontes" aria-expanded="{{abertas}}" aria-controls="{{idFontes}}" data-total="{{total}}">
          <span class="rpPilha" aria-hidden="true"><sc-for list="{{pilha}}" as="l"><span class="rpLogo mini" data-logo="{{l}}" data-manter></span></sc-for></span>
          <span class="rpAbrirTexto">{{ver}}</span><span class="rpSeta" data-icone="baixo" aria-hidden="true"></span>
        </button>
        <div class="rpGrupos" hidden="{{recolhidas}}"><sc-for list="{{grupos}}" as="g"><section data-chave="{{g.familia}}">
          <h4 class="rpAssunto"><span data-icone="{{g.simbolo}}" aria-hidden="true"></span>{{g.titulo}}</h4>
          <ul class="rpLista"><sc-for list="{{g.fontes}}" as="f"><li class="rpLinhaFonte" data-chave="{{f.chave}}" data-novo="{{f.nova}}">
            <button type="button" class="rpFonte" data-fonte="{{f.chave}}">
              <span class="rpLogo" data-logo="{{f.logo}}" data-manter></span>
              <span class="rpTexto"><b>{{f.nome}}</b><span class="apoio">{{f.orgao}}</span></span>
              <span class="rpFonteMeta">${respostaMolde("f.r")}<sc-if value="{{f.abaixo}}"><span class="apoio">{{f.abaixo}}</span></sc-if></span>
            </button>
            <sc-if value="{{f.pdf}}"><a class="rpPdf" data-pdf="{{f.pdf}}" target="_blank" rel="noopener" aria-label="Abrir Comprovante de {{f.nome}} em PDF">
              <span data-icone="doc" aria-hidden="true"></span></a></sc-if>
          </li></sc-for></ul></section></sc-for></div>
      </section>`;
    aoMontar(el) {
      el.classList.add("rpPessoa");
      this.el = el;
      this.decora();
    }
    decora() {
      const fontes = this.el.querySelector(".rpGrupos");
      if (fontes) fontes.id = this.dados.idFontes;
      decorar(this.el);
    }
    recebe(dados) {
      super.recebe(dados);
      this.decora();
    }
  }
  EstudioTela.definir("resultado:pessoa", PessoaResultado);

  class FolhaFonte extends EstudioTela.Resultado {
    static molde = `<header class="rpFolhaTopo"><span class="rpLogo maior" data-logo="{{f.logo}}"></span>
        <div class="rpTexto"><b>{{f.orgao}}</b><span class="rpResposta">${respostaMolde("r")}</span></div></header>
      <sc-if value="{{f.frase}}"><p>{{f.frase}}</p></sc-if>
      <sc-if value="{{campos.length}}"><dl class="rpCampos"><sc-for list="{{campos}}" as="c"><div>
        <dt><span data-icone="{{c.icone}}" aria-hidden="true"></span>{{c.rotulo}}</dt><dd>{{c.valor}}</dd>
      </div></sc-for></dl></sc-if>
      <sc-if value="{{itens.length}}"><section class="rpItens"><h4>Registros</h4>
        <ul><sc-for list="{{itens}}" as="i"><li>{{i}}</li></sc-for></ul></section></sc-if>`;
    aoMontar(el) {
      el.classList.add("rp", "rpFolha");
      decorar(el);
    }
  }
  EstudioTela.definir("resultado:fonte", FolhaFonte);

  // O próximo passo recebe as famílias que a pessoa de fato consultou, lidas das fontes do
  // próprio resultado, como o pacote do lote (estudio-pacote.js). A família só "veio vazia"
  // quando todas as suas fontes responderam sem nada; fonte fora do ar ou sem emissão impede.
  const limpas = new Set(["Não Encontrado", "Nada Consta"]);
  function resultadosDe(pessoa, d, familias) {
    const tipo = pessoa.pj ? "PJ" : "PF";
    const grupos = new Map();
    for (const f of pessoa.assuntos.flatMap(a => a.fontes)) {
      // A Base Privada entra no pacote pelos Vínculos, como em FamiliasLoteEstudio::VINCULOS.
      const familia = f.chave === "investigativa_cpf" ? "vinculos" : familias.familiaDoCatalogo(f.chave, tipo);
      if (!familia) continue;
      if (!grupos.has(familia)) grupos.set(familia, []);
      grupos.get(familia).push(f);
    }
    const cheia = lista => Array.isArray(lista) && lista.length > 0;
    const r = d.resumo || {};
    return [...grupos].map(([familia, fontes]) => {
      const chaves = fontes.map(f => f.chave);
      const textos = fontes.map(f => ({ chave: f.chave, texto: limpas.has(f.estado) ? "Nada Encontrado" : f.estado }));
      // Tribunal que falhou ou ficou inconclusivo dentro da busca de processos também impede o vazio.
      if (familia === "processos" && (cheia(r.falhas) || cheia(r.inconclusivos) || r.feitas < r.previstas))
        textos.push({ texto: "Inconclusivo" });
      const recorte = { ...r, sem_resultados: (r.sem_resultados || []).filter(v => v.familia === familia) };
      const detalhe = { ...d, resumo: recorte };
      if (familia === "localizar") {
        // Os contatos da Base Privada são dos Vínculos, e não contam na família Contatos.
        detalhe.contatos = (d.contatos || []).filter(c => !c.fonte || chaves.includes(c.fonte));
        for (const tipoContato of ["endereco", "telefone", "email"])
          recorte[tipoContato + "s"] = detalhe.contatos.filter(c => c.tipo === tipoContato).length;
      }
      return { familia, dados: { final: !fontes.some(f => f.estado === "Em Andamento"),
        erro: fontes.every(f => f.estado === "Fora do Ar"), detalhe, fontes: textos } };
    });
  }

  window.estudioResultado = function ({ gaveta, icone, api, familias, proximoPasso, abrirFonte, novaConsulta, lerStatus, toast = () => {} }) {
    const chaveValida = /^[pdr]:[0-9A-Za-z]+$/;
    let vez = 0, ativo = null, sequencia = 0;
    const temFicha = p => Number.isSafeInteger(p?.pessoa_id) && p.pessoa_id > 0;
    const fonteDe = (p, chave) => p.assuntos.flatMap(a => a.fontes).find(f => f.chave === chave);
    const pessoaDe = (estado, chave) => estado.dados.pessoas.find(p => p.chave === chave);
    gaveta.el.addEventListener("gaveta:fechada", () => {
      parar(ativo);
      ativo = null;
      vez++;
    });

    function valido(d, id) {
      return d?.lote?.id === id && typeof d.lote.manchete === "string" && Array.isArray(d.pessoas) && d.pessoas.length > 0 &&
        d.pessoas.every(p => chaveValida.test(p?.chave) && Array.isArray(p.achados) && Array.isArray(p.assuntos) &&
          p.assuntos.every(a => Array.isArray(a?.fontes)));
    }

    function elemento(tag, classe, texto) {
      const el = document.createElement(tag);
      if (classe) el.className = classe;
      if (texto) el.textContent = texto;
      if (tag === "button") el.type = "button";
      return el;
    }
    function link(texto, href, classe, simbolo) {
      const a = elemento("a", classe, texto);
      a.href = href;
      if (simbolo) a.prepend(icone(simbolo));
      return a;
    }

    async function abrir(id, opcoes = {}) {
      const minha = ++vez;
      parar(ativo);
      ativo = null;
      // Quem chamou pode já ter posto a mesma espera na gaveta.
      let espera = gaveta.el.querySelector(opcoes.manterCena ? ".corpo > *" : ".corpo > .esqueletoGaveta[aria-busy]");
      const esperar = () => gaveta.esperar({ nome: "Resultado", voltar: opcoes.voltar });
      const cena = !!espera;
      espera ||= esperar();
      const naGaveta = () => minha === vez && gaveta.vigente(espera);
      try {
        if (!Number.isSafeInteger(id) || id <= 0) throw Error("Consulta inválida");
        const dados = await api("/consultas/lote/" + id + "/resultado");
        if (!naGaveta()) return;
        // Lote ainda em andamento fica na tela de processamento de quem abriu.
        if (dados?.lote?.id === id && dados.lote.final === false && opcoes.emAndamento) return opcoes.emAndamento();
        if (!valido(dados, id)) throw Error("Resultado inválido");
        const casoId = Number.isSafeInteger(opcoes.casoId) && opcoes.casoId > 0 ? opcoes.casoId : undefined;
        const estado = { id, dados, voltar: opcoes.voltar, casoId, sugestoes: new Map(), desde: Date.now(), busca: "" };
        const pessoa = pessoaDe(estado, opcoes.pessoa) ||
          (opcoes.fonte && dados.pessoas.find(p => fonteDe(p, opcoes.fonte))) || dados.pessoas[0];
        mostrar(estado, pessoa.chave, { lote: dados.pessoas.length >= 7 && !opcoes.fonte && !opcoes.pessoa });
        if (opcoes.fonte && (abrirFonte || fonteDe(pessoa, opcoes.fonte))) tocar(estado, pessoa, opcoes.fonte);
      } catch {
        if (!naGaveta()) return;
        if (cena) espera = esperar();
        gaveta.falhar(espera, "Não foi possível abrir o resultado desta consulta.", () => abrir(id, opcoes));
      }
    }

    function mostrar(estado, chave, lembrar = {}) {
      ativo = estado;
      const raiz = elemento("div", "rp resultadoPessoas");
      const pessoa = pessoaDe(estado, chave) || estado.dados.pessoas[0];
      estado.raiz = raiz;
      estado.chave = pessoa.chave;
      estado.vista = null;
      estado.verLote = !!lembrar.lote;
      estado.topo = estado.dados.pessoas.length > 1 ? montarTopo(estado) : null;
      if (estado.topo) raiz.append(estado.topo);
      if (!estado.verLote) raiz.append(montarPessoa(estado, pessoa, lembrar.abertas));
      raiz.addEventListener("click", e => clique(estado, e));
      raiz.addEventListener("input", e => {
        if (!e.target.matches(".rpBusca")) return;
        estado.busca = e.target.value;
        filtrar(estado);
      });
      const { manchete, apoio, achados, pessoas_atencao } = estado.dados.lote;
      gaveta.abrir({ titulo: manchete, apoio, selo: icone("busca"), corpo: raiz,
        pe: rodape(estado, estado.verLote ? null : pessoa), voltar: estado.voltar });
      const n = estado.dados.pessoas.length > 1 ? pessoas_atencao : achados;
      const titulo = gaveta.el.querySelector("h2");
      if (!lembrar.foco && titulo && /^\d/.test(manchete)) contar(titulo, n, numero, valor => manchete.replace(/^[\d.]+/, valor));
      if (lembrar.rolagem) gaveta.el.querySelector(".corpo").scrollTop = lembrar.rolagem;
      if (lembrar.foco) raiz.querySelector(lembrar.foco)?.focus({ preventScroll: true });
      animar(raiz);
      acompanhar(estado);
    }

    function montarTopo(estado) {
      const { pessoas } = estado.dados;
      const itens = pessoas.map(p => {
        const n = p.contagem?.achados ?? p.achados.length;
        const pendente = !n && !!p.contagem?.sem_resposta;
        return { ...identidade(p), atual: !estado.verLote && p.chave === estado.chave,
          contagem: numero(n), veredito: p.veredito, temAchados: n > 0, semAchados: !n && !pendente, pendente,
          rotuloContagem: n ? plural(n, "Ponto", "Pontos") : pendente ? "Resposta Pendente" : "Nada de Atenção",
          sinais: estado.verLote ? sinais(p) : [],
          busca: normalizar(nomeDe(p)), digitos: String(p.documento || "").replace(/\W/g, "").toLowerCase() };
      });
      const tela = EstudioTela.montar("resultado:pessoas", { fichas: !estado.verLote && itens.length < 7,
        voltar: !estado.verLote && itens.length >= 7, lista: estado.verLote, buscavel: itens.length >= 7,
        pessoas: itens }, EstudioTela.Resultado);
      const busca = tela.el.querySelector(".rpBusca");
      if (busca) busca.value = estado.busca;
      filtrar(estado, tela.el);
      return tela.el;
    }

    function contagemCobertura(p, fontes, devolvido) {
      const andamento = p.cobertura?.andamento ?? fontes.filter(f => f.estado === "Em Andamento").length;
      const fora = p.cobertura?.fora ?? fontes.filter(f => f.estado === "Fora do Ar").length;
      const semEmissao = p.cobertura?.sem_emissao ?? fontes.filter(f => f.estado === "Sem Emissão").length;
      const total = fontes.length;
      const respondidas = p.cobertura?.respondidas ?? total - andamento - fora - semEmissao;
      const proporcao = n => total ? 100 * n / total : 0;
      const texto = [];
      texto.push(`${respondidas} de ${plural(total, "fonte respondeu", "fontes responderam")}`);
      if (andamento) texto.push(andamento + " em andamento");
      if (fora) texto.push(fora + " fora do ar");
      if (semEmissao) texto.push(semEmissao + " sem emissão");
      if (devolvido > 0) texto.push(reais(devolvido) + " devolvidos no lote");
      return { texto: texto.join(", "), respondidas: proporcao(respondidas), andamento: proporcao(andamento),
        faltou: proporcao(fora + semEmissao), prontas: respondidas, completo: total > 0 && respondidas === total };
    }

    function valoresPessoa(estado, p, abertas, novas = new Set()) {
      const fontes = p.assuntos.flatMap(a => a.fontes);
      const total = fontes.length;
      const grupos = porFamilia(p);
      const cobertura = contagemCobertura(p, fontes, estado.dados.lote.devolvido_centavos);
      const d = p.dividas || {}, b = p.inventario || {};
      const faixa = (g, nenhuma) => g.respondeu ? nenhuma : g.buscou ? "Sem Resposta" : "Sem Busca";
      const inventario = { valor: b.quantidade ? plural(b.quantidade, "Bem", "Bens") : faixa(b, "Nenhum"),
        conta: b.quantidade || undefined, tom: b.quantidade ? "info" : "neutro", apoio: frases.format(b.locais || []),
        oculta: !b.buscou && !b.quantidade };
      // Uma fonte de dívida sem resposta deixa o valor aberto: o apoio diz quantas faltam.
      const faltam = d.respondeu && d.sem_resposta ? plural(d.sem_resposta, "Fonte Sem Resposta", "Fontes Sem Resposta") : null;
      const dividas = { valor: Number.isFinite(d.centavos) ? reais(d.centavos)
        : d.quantidade ? plural(d.quantidade, "Registro", "Registros") : faixa(d, faltam ? "Nenhuma Até Agora" : "Nenhuma"),
        centavos: d.centavos ?? undefined, tom: d.quantidade ? "restricao" : "neutro",
        apoio: frases.format([...(d.origens || []), ...(faltam ? [faltam] : [])]),
        oculta: !d.buscou && !d.quantidade };
      const limpo = !p.achados.length && { tom: cobertura.completo ? "limpo" : "neutro", icone: cobertura.completo ? "limpo" : "info",
        texto: cobertura.completo ? total === 1 ? "Nada de atenção na fonte consultada" : "Nada de atenção nas " + plural(total, "fonte", "fontes")
          : "Nada de atenção em " + cobertura.prontas + " de " + plural(total, "fonte", "fontes") };
      const apresentar = (a, i) => ({ ...achado(a, i), id: a.resultado_id + ":" + a.chave + ":" + (a.ref || i),
        novo: novas.has(a.chave) ? "sim" : undefined });
      return {
        p: { ...identidade(p), veredito: p.veredito },
        conta: numero(p.contagem?.achados ?? p.achados.length), achados: p.achados.map(apresentar), bens: (p.bens || []).map(apresentar),
        semBens: !p.bens?.length, semFaixas: dividas.oculta && inventario.oculta, limpo, dividas, inventario, cobertura, abertas, recolhidas: !abertas, idFontes: estado.idFontes,
        pilha: [...new Set(fontes.map(f => f.logo || null))].slice(0, 3), total, ver: textoFontes(total, abertas),
        grupos: familiasEstudio.ordem.filter(k => grupos.has(k)).map(k => ({ familia: k, simbolo: familiasEstudio.simbolo(k),
          titulo: familiasEstudio.titulo(k), fontes: grupos.get(k).map(f => ({ ...f, r: EstudioTela.estadoFonte(f.estado),
            abaixo: f.estado === "Em Andamento" ? "Te avisamos quando chegar" : f.validade ? "Válida até " + f.validade
              : f.fato && f.fato !== f.estado && f.fato !== "Não Encontrado" ? f.fato : f.data ? "Consultado em " + dia(f.data).slice(0, 5) : "",
            pdf: caminhoPdf(f.comprovante_url) ? f.comprovante_url : undefined, nova: novas.has(f.chave) ? "sim" : undefined,
          })) })),
      };
    }

    function montarPessoa(estado, pessoa, abertas = true) {
      estado.idFontes = "rpFontes" + ++sequencia;
      const tela = EstudioTela.montar("resultado:pessoa", valoresPessoa(estado, pessoa, abertas), EstudioTela.Resultado);
      tela.el.querySelector(".rpProximo")?.append(vaga(estado, pessoa));
      estado.tela = tela;
      estado.vista = tela.el;
      estado.chave = pessoa.chave;
      return tela.el;
    }

    function animar(raiz, troca = false) {
      if (movimento.matches) return;
      raiz.classList.add(troca ? "rpTrocando" : "rpEntrando");
      for (const [i, linha] of [...raiz.querySelectorAll("[data-cascata]")].slice(0, 12).entries()) {
        linha.style.setProperty("--rp-atraso", 50 * i + "ms");
        linha.classList.add("rpCascata");
      }
      for (const el of raiz.querySelectorAll("[data-centavos]")) contar(el, Number(el.dataset.centavos), reais);
      for (const el of raiz.querySelectorAll("[data-conta]")) contar(el, Number(el.dataset.conta), n => plural(n, "Bem", "Bens"));
    }

    function trocar(estado, chave) {
      const pessoa = pessoaDe(estado, chave);
      if (!pessoa) return;
      if (estado.verLote) return mostrar(estado, chave, { foco: ".rpVerLote" });
      if (pessoa.chave === estado.chave) return;
      const anterior = estado.vista;
      anterior.replaceWith(montarPessoa(estado, pessoa));
      animar(estado.vista, true);
      gaveta.pe(rodape(estado, pessoa));
      gaveta.el.querySelector(".corpo").scrollTop = 0;
      for (const ficha of estado.topo?.querySelectorAll(".rpFicha") || []) {
        const atual = ficha.dataset.chave === estado.chave;
        ficha.setAttribute("aria-pressed", String(atual));
        if (atual) ficha.scrollIntoView({ block: "nearest", inline: "nearest" });
      }
    }

    function clique(estado, e) {
      const alvo = e.target.closest("button");
      if (!alvo || !estado.raiz.contains(alvo)) return;
      if (alvo.matches(".rpFicha, .rpOpcao")) trocar(estado, alvo.dataset.chave);
      else if (alvo.matches(".rpVerLote")) mostrar(estado, estado.chave, { lote: true, foco: ".rpBusca, .rpOpcao" });
      else if (alvo.matches(".rpAbrirFontes")) alternarFontes(estado.vista);
      else if (alvo.matches("[data-fonte]")) tocar(estado, pessoaDe(estado, estado.chave), alvo.dataset.fonte, alvo);
    }

    function filtrar(estado, topo = estado.topo) {
      const aviso = topo?.querySelector(".rpNenhuma");
      if (!aviso) return;
      const busca = normalizar(estado.busca), documento = busca.replace(/[^a-z0-9]/g, "");
      let achou = 0;
      for (const opcao of topo.querySelectorAll(".rpOpcao")) {
        const { nome = "", doc = "" } = opcao.dataset;
        const casa = !busca || nome.includes(busca) || (documento.length >= 3 && /\d/.test(documento) && doc.includes(documento));
        opcao.closest("li").hidden = !casa;
        achou += casa;
      }
      aviso.hidden = achou > 0;
    }

    function alternarFontes(vista, abrirLista) {
      const botao = vista.querySelector(".rpAbrirFontes");
      const aberta = abrirLista ?? botao.getAttribute("aria-expanded") !== "true";
      botao.setAttribute("aria-expanded", String(aberta));
      vista.querySelector(".rpGrupos").hidden = !aberta;
      botao.querySelector(".rpAbrirTexto").textContent = textoFontes(Number(botao.dataset.total), aberta);
    }

    function parar(estado) {
      if (!estado) return;
      clearTimeout(estado.timer);
      estado.leitura?.abort();
      estado.leitura = null;
    }

    function acompanhar(estado) {
      parar(estado);
      const vivo = () => ativo === estado && estado.raiz.isConnected && gaveta.el.open && !gaveta.el.classList.contains("sai");
      if (!lerStatus || !vivo() || !estado.dados.pessoas.some(p =>
        p.assuntos.some(g => g.fontes.some(f => f.estado === "Em Andamento")))) return;
      estado.timer = setTimeout(async () => {
        if (!vivo()) return;
        if (document.hidden) return acompanhar(estado);
        const leitura = estado.leitura = new AbortController();
        const sinal = AbortSignal.any([leitura.signal, AbortSignal.timeout(8000)]);
        try {
          const status = await lerStatus(estado.id, sinal);
          estado.falhas = 0;
          const fontes = status?.rede?.alvos;
          if (!vivo() || estado.leitura !== leitura || !fontes?.length) return;
          const revisao = JSON.stringify(fontes.map(a => a.fontes?.map(f => [f.chave, f.estado, f.desfecho, f.veredito, f.em])));
          if (revisao === estado.revisao) return;
          const atual = await api("/consultas/lote/" + estado.id + "/resultado");
          if (!vivo() || estado.leitura !== leitura || !valido(atual, estado.id)) return;
          const antes = pessoaDe(estado, estado.chave);
          const depois = atual.pessoas.find(p => p.chave === estado.chave);
          if (!depois) return;
          const pendentes = new Set(antes.assuntos.flatMap(a => a.fontes).filter(f => f.estado === "Em Andamento").map(f => f.chave));
          const novas = new Set(depois.assuntos.flatMap(a => a.fontes).filter(f => f.estado !== "Em Andamento"
            && pendentes.has(f.chave)).map(f => f.chave));
          // A rede pode ficar pronta um instante antes de o documento ser gravado.
          const emCurso = new Set(fontes.flatMap(a => a.fontes || []).filter(f =>
            ["aguardando_retorno", "em_emissao", "pendente", "processando"].includes(f.estado)).map(f => f.chave));
          const pendenciaNova = atual.pessoas.some(p => p.assuntos.some(a => a.fontes.some(f =>
            f.estado === "Em Andamento" && !emCurso.has(f.chave.split(":")[0]))));
          if (!pendenciaNova) estado.revisao = revisao;
          if (JSON.stringify(atual) === JSON.stringify(estado.dados)) return;
          estado.dados = atual;
          if (estado.vista) {
            const abertas = estado.vista.querySelector(".rpAbrirFontes")?.getAttribute("aria-expanded") === "true";
            estado.tela.recebe(valoresPessoa(estado, depois, abertas, novas));
          }
          if (estado.topo) {
            const foco = estado.topo.contains(document.activeElement) && document.activeElement;
            const rolagem = estado.topo.querySelector(".rpTroca")?.scrollLeft;
            const topo = montarTopo(estado);
            estado.topo.replaceWith(topo);
            estado.topo = topo;
            if (rolagem) topo.querySelector(".rpTroca").scrollLeft = rolagem;
            if (foco?.matches(".rpBusca")) topo.querySelector(".rpBusca")?.focus({ preventScroll: true });
            else if (foco?.dataset.chave) topo.querySelector('[data-chave="' + CSS.escape(foco.dataset.chave) + '"]')?.focus({ preventScroll: true });
          }
          const titulo = gaveta.el.querySelector("h2");
          titulo.textContent = atual.lote.manchete;
          titulo.removeAttribute("aria-label");
          gaveta.apoio(atual.lote.apoio);
          const pe = gaveta.el.querySelector(".pe");
          const menu = pe.querySelector(".rpMais")?.getAttribute("aria-expanded") === "true";
          const foco = pe.contains(document.activeElement) && document.activeElement;
          gaveta.pe(rodape(estado, estado.verLote ? null : depois));
          if (menu) pe.querySelector(".rpMais").click();
          if (foco) [...pe.querySelectorAll("button, a")].find(el => el.textContent === foco.textContent)?.focus({ preventScroll: true });
        } catch (erro) {
          // A última resposta confirmada continua visível. Recusa do servidor (404, 419) não se repete
          // para sempre: depois de três seguidas, a gaveta para de acompanhar. Rede lenta não conta.
          if (!["AbortError", "TimeoutError"].includes(erro?.name)) estado.falhas = (estado.falhas || 0) + 1;
        }
        finally { if (estado.leitura === leitura && vivo() && (estado.falhas || 0) < 3) acompanhar(estado); }
      }, Date.now() - estado.desde >= 120000 ? 5000 : 1500);
    }

    // Quem decide entre a tela da família e a folha da fonte é abrirFonte. Sem ele, a folha.
    // Uma fonte fora da lista (a Busca Nacional, que responde por tribunal) só tem a tela da família.
    function tocar(estado, pessoa, chave, origem) {
      const fonte = fonteDe(pessoa, chave);
      const itens = origem?.dataset.tipo === "bem" ? pessoa.bens : pessoa.achados;
      const achado = itens?.[Number(origem?.dataset.indice)];
      if (!fonte && !abrirFonte) return;
      const lembrar = {
        rolagem: gaveta.el.querySelector(".corpo")?.scrollTop || 0,
        abertas: estado.vista?.querySelector(".rpAbrirFontes")?.getAttribute("aria-expanded") === "true",
        foco: origem?.matches(".rpAchado") ? `.rpAchado[data-tipo="${origem.dataset.tipo}"][data-indice="${origem.dataset.indice}"]`
          : origem ? `.rpFonte[data-fonte="${CSS.escape(chave)}"]` : null,
      };
      const voltar = () => mostrar(estado, pessoa.chave, lembrar);
      const info = { id: estado.id, pessoa: pessoa.chave, fonte: chave, unicaPessoa: estado.dados.pessoas.length === 1, voltar,
        pj: !!pessoa.pj, pessoaId: temFicha(pessoa) ? pessoa.pessoa_id : undefined, casoId: estado.casoId,
        folha: fonte ? (outro = voltar) => folha(fonte, pessoa, outro, achado) : null };
      if (abrirFonte) abrirFonte(info);
      else info.folha();
    }

    function folha(fonte, pessoa, voltar, achado) {
      const campos = [
        achado?.onde && { icone: "pin", rotulo: "Onde", valor: achado.onde },
        achado?.ref && { icone: "doc", rotulo: "Referência", valor: achado.ref },
        achado?.quando && { icone: "clock", rotulo: "Quando", valor: dia(achado.quando) },
        fonte.data && { icone: "clock", rotulo: "Consultado em", valor: dia(fonte.data) },
        ...(fonte.linhas || []).map(l => ({ icone: simbolos[l.icone] || "doc", rotulo: l.rotulo, valor: l.valor }))].filter(Boolean);
      const tela = EstudioTela.montar("resultado:fonte", { f: fonte, r: EstudioTela.estadoFonte(fonte.estado), campos,
        itens: Array.isArray(fonte.itens) ? fonte.itens : [] }, EstudioTela.Resultado);
      const acoes = elemento("div", "rp rpAcoesFolha");
      const caminho = caminhoPdf(fonte.comprovante_url);
      if (caminho) {
        const pdf = link("Abrir Comprovante em PDF", caminho, "odBotao grande");
        pdf.target = "_blank";
        pdf.rel = "noopener";
        acoes.append(pdf);
      }
      if (temFicha(pessoa)) {
        const ficha = link("Abrir na Ficha", "#perfil/" + pessoa.pessoa_id, "odBotao principal grande");
        ficha.onclick = () => gaveta.fechar();
        acoes.append(ficha);
      }
      const retorno = elemento("button", "rpRetorno", "Voltar para " + (palavras(pessoa.nome)[0] || "o Resultado"));
      retorno.prepend(icone("back"));
      retorno.onclick = voltar;
      tela.el.prepend(retorno);
      gaveta.abrir({ titulo: fonte.nome || "Fonte Consultada", apoio: nomeDe(pessoa), selo: icone("doc"), corpo: tela.el,
        pe: acoes.childElementCount ? acoes : null, voltar });
    }

    // O PDF vem por fetch e sai como download, sem trocar a página: a gaveta continua aberta.
    // Lote grande é montado na fila (202) e erro ou limite de pedidos (429) vira aviso.
    const sobrecarga = "Muitos pedidos seguidos. Aguarde um minuto e tente novamente.";
    function baixavel(a, { inicio, falha, nome, zip = false }) {
      a.addEventListener("click", async e => {
        if (e.button || e.ctrlKey || e.metaKey || e.shiftKey || e.altKey) return;
        e.preventDefault();
        if (a.getAttribute("aria-busy") === "true") return;
        a.setAttribute("aria-busy", "true");
        toast(inicio, { estado: "andamento", origem: a });
        try {
          const r = await fetch(a.href, { cache: "no-store", headers: { Accept: "application/json, application/pdf", "X-Requested-With": "XMLHttpRequest" } });
          if (r.status === 202) {
            const aviso = new DOMParser().parseFromString(await r.text(), "text/html").querySelector("[data-aviso-download]");
            toast(aviso?.textContent.trim() || "O PDF está sendo montado. Ele fica em Meus Arquivos em alguns minutos.", { origem: a });
            return;
          }
          if (r.status === 429) return toast(sobrecarga, { estado: "falhou", origem: a, tentar: () => a.click() });
          if (r.status === 400) {
            const corpo = await r.json().catch(() => null);
            return toast(typeof corpo?.message === "string" && corpo.message ? corpo.message : falha, { estado: "falhou", origem: a, tentar: () => a.click() });
          }
          const tipo = r.headers.get("Content-Type") || "";
          if (!r.ok || !(tipo.includes("application/pdf") || (zip && tipo.includes("application/zip")))) return toast(falha, { estado: "falhou", origem: a, tentar: () => a.click() });
          const salvar = Object.assign(document.createElement("a"), {
            href: URL.createObjectURL(await r.blob()),
            download: (r.headers.get("Content-Disposition") || "").match(/filename="([^"]+)"/)?.[1] || nome,
          });
          salvar.click();
          toast(zip ? "Arquivo Pronto" : "PDF Pronto", { origem: a });
          setTimeout(() => URL.revokeObjectURL(salvar.href), 1000);
        } catch {
          toast(falha, { estado: "falhou", origem: a, tentar: () => a.click() });
        } finally {
          a.removeAttribute("aria-busy");
        }
      });
      return a;
    }

    function rodape(estado, pessoa) {
      const caixa = elemento("div", "rp rpRodape");
      const menu = elemento("div", "rpMenu");
      menu.id = "rpMenu" + ++sequencia;
      menu.hidden = true;
      if (novaConsulta && pessoa) {
        const nova = elemento("button", "", "Nova Consulta");
        nova.prepend(icone("plus"));
        nova.onclick = () => novaConsulta(pessoa);
        menu.append(nova);
      }
      if (temFicha(pessoa)) menu.append(baixavel(link("Gerar Relatório em PDF", "/app/investigacao/estudio/ficha/" + pessoa.pessoa_id + "/pdf", "", "report"), {
        inicio: "Gerando o relatório.", falha: "Não foi possível gerar o relatório. Tente novamente.", nome: "ficha.pdf" }));
      menu.append(link("Abrir Página Antiga", "/app/consulta/lote/" + estado.id + "?antiga=1", "", "expandir"));

      const botoes = elemento("div", "rpBotoes");
      const escopo = pessoa ? [pessoa] : estado.dados.pessoas;
      const n = escopo.flatMap(p => p.assuntos.flatMap(a => a.fontes)).filter(f => caminhoPdf(f.comprovante_url)).length;
      const rotulo = plural(n, "Comprovante", "Comprovantes");
      const query = pessoa && estado.dados.pessoas.length > 1 ? "?pessoa=" + encodeURIComponent(pessoa.chave) : "";
      if (n > 0) botoes.append(baixavel(link(rotulo, "/app/consulta/lote/" + estado.id + "/baixar" + query, "odBotao grande", "download"), {
        inicio: "Preparando os comprovantes.", falha: "Não foi possível baixar os comprovantes. Tente novamente.",
        nome: "resultado_lote_" + estado.id + ".pdf", zip: true }));
      else {
        const sem = elemento("button", "odBotao grande", rotulo);
        sem.disabled = true;
        botoes.append(sem);
      }
      if (temFicha(pessoa)) {
        const ficha = link("Abrir na Ficha", "#perfil/" + pessoa.pessoa_id, "odBotao principal grande");
        ficha.onclick = () => gaveta.fechar();
        botoes.append(ficha);
      }
      const mais = elemento("button", "rpMais", "Mais");
      mais.setAttribute("aria-label", "Mais ações");
      mais.setAttribute("aria-expanded", "false");
      mais.setAttribute("aria-controls", menu.id);
      mais.prepend(icone("more"));
      const alternar = aberto => {
        mais.setAttribute("aria-expanded", String(aberto));
        menu.hidden = !aberto;
      };
      mais.onclick = () => alternar(menu.hidden);
      botoes.addEventListener("click", e => { if (!mais.contains(e.target)) alternar(false); });
      menu.onclick = () => alternar(false);
      caixa.addEventListener("keydown", e => {
        if (e.key !== "Escape" || menu.hidden) return;
        e.preventDefault();
        e.stopPropagation();
        alternar(false);
        mais.focus();
      });
      botoes.append(mais);
      caixa.append(menu, botoes);
      return caixa;
    }

    // Um próximo passo por pessoa, pedido uma vez por abertura do lote. A vaga acompanha a
    // pessoa nas trocas, e o cartão que chega depois da troca espera a pessoa voltar.
    function vaga(estado, pessoa) {
      if (estado.sugestoes.has(pessoa.chave)) return estado.sugestoes.get(pessoa.chave);
      const caixa = elemento("div", "rpProximoConteudo");
      const ancora = elemento("span");
      ancora.hidden = true;
      caixa.append(ancora);
      estado.sugestoes.set(pessoa.chave, caixa);
      if (proximoPasso && familias && temFicha(pessoa)) sugerir(estado, pessoa, ancora);
      return caixa;
    }

    async function sugerir(estado, pessoa, ancora) {
      const vivo = () => ativo === estado && gaveta.el.open && !gaveta.el.classList.contains("sai");
      const doc = v => String(v || "").replace(/\W/g, "").toUpperCase();
      try {
        const detalhe = await api("/consultas/lote/" + estado.id + "/pessoa/" + pessoa.chave);
        if (!vivo() || !detalhe || typeof detalhe !== "object") return;
        await proximoPasso({
          resultados: resultadosDe(pessoa, detalhe, familias), motivo: detalhe.motivo, atual: vivo, acoes: ancora, limite: 1,
          async ficha(id = pessoa.pessoa_id) {
            if (id !== pessoa.pessoa_id) return;
            const ficha = await api("/ficha/" + id);
            if (ficha?.p?.id !== id || !ficha.p.documento) return;
            if (pessoa.documento && doc(ficha.p.documento) !== doc(pessoa.documento)) return;
            // O passo pedido daqui entra no caso de onde a consulta saiu, como no resultado do lote.
            return estado.casoId ? { ...ficha, p: { ...ficha.p, casoId: estado.casoId } } : ficha;
          },
          sair() { /* O resultado continua no lote. O Voltar da próxima tela o reabre. */ },
          voltar: () => mostrar(estado, pessoa.chave),
        });
      } catch { /* Sem o recorte confirmado, a pessoa fica sem sugestão. */ }
    }

    return { abrir, folha };
  };
})();
