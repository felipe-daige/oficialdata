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

  // Selo cheio para restrição, ponto de atenção e dado encontrado; os demais só com o ícone do estado.
  function resposta(f, comAchado) {
    const tom = f.tom === "restricao" ? "restricao" : comAchado ? "alerta" : f.estado === "Encontrado" ? "info" : null;
    if (tom) return { selo: f.fato, tom };
    if (f.tom === "ok") return { estado: f.fato, tom: "ok", icone: "check" };
    if (f.estado === "Em Andamento") return { estado: f.fato, tom: "andamento", icone: "clock" };
    return { estado: f.fato, tom: "neutro", icone: "info" };
  }
  const respostaMolde = v => `<sc-if value="{{${v}.selo}}"><span class="rpSelo" data-tom="{{${v}.tom}}">{{${v}.selo}}</span></sc-if>
    <sc-if value="{{${v}.estado}}"><span class="rpEstado" data-tom="{{${v}.tom}}"><span data-icone="{{${v}.icone}}"
      aria-hidden="true"></span>{{${v}.estado}}</span></sc-if>`;

  function achado(a, i) {
    const processo = a.selo === "Parte ré";
    // Na fonte com Consta, o fato pode repetir o selo. O nome da consulta diz mais.
    const titulo = a.titulo && a.titulo !== a.selo ? a.titulo : a.nome;
    return { ...a, i, titulo,
      onde: a.mais ? "" : processo || a.selo === "Ônus" ? a.frase || a.orgao : a.orgao,
      quando: a.data && !a.mais ? (processo ? "Distribuído em " : "Consultado em ") + dia(a.data) : "" };
  }

  // Só desenhos locais e logos da pasta de órgãos. A cor do tom vai no estilo da própria peça.
  function decorar(el) {
    for (const lugar of el.querySelectorAll("[data-icone]")) lugar.innerHTML = window.iconeEstudio(lugar.dataset.icone, extras);
    for (const lugar of el.querySelectorAll(".rpLogo")) {
      const caminho = lugar.dataset.logo;
      if (!caminho || !logoValido.test(caminho)) {
        lugar.innerHTML = window.iconeEstudio("doc");
        continue;
      }
      const img = new Image();
      img.alt = "";
      img.onerror = () => { lugar.innerHTML = window.iconeEstudio("doc"); };
      img.src = "/" + caminho.replace(/^\//, "");
      lugar.replaceChildren(img);
    }
    for (const lugar of el.querySelectorAll("[data-tom]")) {
      const cor = cores[lugar.dataset.tom] || "cz";
      if (lugar.matches(".rpPonto")) {
        lugar.style.backgroundColor = `var(--rp-${cor})`;
        continue;
      }
      lugar.style.color = `var(--rp-${cor})`;
      if (lugar.matches(".rpSelo, .rpLimpo")) lugar.style.backgroundColor = `var(--rp-${cor}-fundo)`;
    }
  }

  const avatar = (v, classe = "") => `<span class="rpIni ${classe} {{${v}.forma}}" data-icone="{{${v}.simbolo}}"
    aria-hidden="true">{{${v}.ini}}</span>`;

  class TrocaPessoas extends EstudioTela.Resultado {
    static molde = `<sc-if value="{{fichas}}"><div class="rpTroca" role="group" aria-label="Pessoas da consulta">
        <sc-for list="{{pessoas}}" as="x"><button type="button" class="rpFicha" data-chave="{{x.chave}}"
          aria-pressed="{{x.atual}}" title="{{x.nome}}">${avatar("x")}<span>{{x.curto}}</span>
          <span class="rpPonto" data-tom="{{x.nivel}}" aria-hidden="true"></span></button></sc-for>
      </div></sc-if>
      <sc-if value="{{lista}}"><div class="rpSeletor">
        <button type="button" class="rpAtual" aria-expanded="false">${avatar("atual")}
          <span class="rpTexto"><b>{{atual.nome}}</b><span class="apoio">{{posicao}}</span></span>
          <span class="rpPonto" data-tom="{{atual.nivel}}" aria-hidden="true"></span>
          <span class="rpSeta" data-icone="baixo" aria-hidden="true"></span></button>
        <div class="rpListaPessoas" hidden>
          <input type="search" class="rpBusca" placeholder="Nome, CPF ou CNPJ" aria-label="Buscar pessoa por nome ou documento">
          <ul><sc-for list="{{pessoas}}" as="x"><li><button type="button" class="rpOpcao" data-chave="{{x.chave}}"
            data-nome="{{x.busca}}" data-doc="{{x.digitos}}" aria-current="{{x.atual}}">${avatar("x")}
            <span class="rpTexto"><b class="rpOpcaoNome">{{x.nome}}</b>
              <sc-if value="{{x.documento}}"><span class="apoio">{{x.documento}}</span></sc-if></span>
            <span class="rpPonto" data-tom="{{x.nivel}}" aria-hidden="true"></span></button></li></sc-for></ul>
          <p class="apoio rpNenhuma" role="status" hidden>Nenhuma pessoa com esse nome ou documento.</p>
        </div>
      </div></sc-if>`;
    aoMontar(el) {
      el.className = "rpTopo";
      decorar(el);
    }
  }
  EstudioTela.definir("resultado:pessoas", TrocaPessoas);

  class PessoaResultado extends EstudioTela.Resultado {
    static molde = `<header class="rpCabecalho">${avatar("p", "maior")}
        <div><h3>{{p.nome}}</h3><sc-if value="{{p.documento}}"><p class="apoio rpDoc">{{p.documento}}</p></sc-if>
          <p class="rpVeredito" data-tom="{{p.nivel}}"><span class="rpPonto" data-tom="{{p.nivel}}" aria-hidden="true"></span>{{p.veredito}}</p>
        </div></header>
      <section class="rpAchados"><h4>O que achamos <span class="rpConta">{{conta}}</span></h4>
        <sc-if value="{{achados.length}}"><ul class="rpLista"><sc-for list="{{achados}}" as="a"><li>
          <button type="button" class="rpAchado" data-fonte="{{a.chave}}" data-indice="{{a.i}}">
            <span class="rpLogo" data-logo="{{a.logo}}"></span>
            <span class="rpTexto"><sc-if value="{{a.selo}}"><span class="rpSelo" data-tom="{{a.tom}}">{{a.selo}}</span></sc-if>
              <b>{{a.titulo}}</b><sc-if value="{{a.onde}}"><span class="apoio">{{a.onde}}</span></sc-if>
              <sc-if value="{{a.quando}}"><span class="apoio">{{a.quando}}</span></sc-if></span>
            <span class="rpSeta" data-icone="arrow" aria-hidden="true"></span>
          </button></li></sc-for></ul></sc-if>
        <sc-if value="{{limpo}}"><p class="rpLimpo" data-tom="limpo"><span data-icone="limpo"
          aria-hidden="true"></span>Nada de atenção nas fontes consultadas</p></sc-if>
      </section>
      <div class="rpProximo"></div>
      <section class="rpFontes">
        <button type="button" class="rpAbrirFontes" aria-expanded="false" data-total="{{total}}">
          <span class="rpPilha" aria-hidden="true"><sc-for list="{{pilha}}" as="l"><span class="rpLogo mini" data-logo="{{l}}"></span></sc-for></span>
          <span class="rpAbrirTexto">{{ver}}</span><span class="rpSeta" data-icone="baixo" aria-hidden="true"></span>
        </button>
        <div class="rpGrupos" hidden><sc-for list="{{assuntos}}" as="g">
          <h4 class="rpAssunto">{{g.titulo}}</h4>
          <ul class="rpLista"><sc-for list="{{g.fontes}}" as="f"><li><button type="button" class="rpFonte" data-fonte="{{f.chave}}">
            <span class="rpLogo" data-logo="{{f.logo}}"></span>
            <span class="rpTexto"><b>{{f.nome}}</b><sc-if value="{{f.orgao}}"><span class="apoio">{{f.orgao}}</span></sc-if></span>
            <span class="rpResposta">${respostaMolde("f.r")}</span>
          </button></li></sc-for></ul>
        </sc-for></div>
      </section>`;
    aoMontar(el) {
      el.classList.add("rpPessoa");
      decorar(el);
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
        // Os contatos da Base Privada são dos Vínculos, e não contam como Onde Encontrar.
        detalhe.contatos = (d.contatos || []).filter(c => !c.fonte || chaves.includes(c.fonte));
        for (const tipoContato of ["endereco", "telefone", "email"])
          recorte[tipoContato + "s"] = detalhe.contatos.filter(c => c.tipo === tipoContato).length;
      }
      return { familia, dados: { final: !fontes.some(f => f.estado === "Em Andamento"),
        erro: fontes.every(f => f.estado === "Fora do Ar"), detalhe, fontes: textos } };
    });
  }

  window.estudioResultado = function ({ gaveta, icone, api, familias, proximoPasso, abrirFonte, novaConsulta, toast = () => {} }) {
    const chaveValida = /^[pdr]:[0-9A-Za-z]+$/;
    const comprovanteValido = /^\/app\/consulta\/resultado\/\d+\/comprovante\/[\w-]+$/;
    let vez = 0, ativo = null, sequencia = 0;
    const temFicha = p => Number.isSafeInteger(p.pessoa_id) && p.pessoa_id > 0;
    const fonteDe = (p, chave) => p.assuntos.flatMap(a => a.fontes).find(f => f.chave === chave);
    const pessoaDe = (estado, chave) => estado.dados.pessoas.find(p => p.chave === chave);
    gaveta.el.addEventListener("gaveta:fechada", () => {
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
      ativo = null;
      const espera = elemento("div", "passo", "Abrindo Resultado…");
      espera.setAttribute("role", "status");
      gaveta.abrir({ titulo: "Resultado da Consulta", selo: icone("busca"), corpo: espera, voltar: opcoes.voltar });
      try {
        if (!Number.isSafeInteger(id) || id <= 0) throw Error("Consulta inválida");
        const dados = await api("/consultas/lote/" + id + "/resultado");
        if (minha !== vez || !espera.isConnected) return;
        // Lote ainda em andamento fica na tela de processamento de quem abriu.
        if (dados?.lote?.id === id && dados.lote.final === false && opcoes.emAndamento) return opcoes.emAndamento();
        if (!valido(dados, id)) throw Error("Resultado inválido");
        const casoId = Number.isSafeInteger(opcoes.casoId) && opcoes.casoId > 0 ? opcoes.casoId : undefined;
        const estado = { id, dados, voltar: opcoes.voltar, casoId, sugestoes: new Map() };
        const pessoa = pessoaDe(estado, opcoes.pessoa) ||
          (opcoes.fonte && dados.pessoas.find(p => fonteDe(p, opcoes.fonte))) || dados.pessoas[0];
        mostrar(estado, pessoa.chave);
        if (opcoes.fonte && (abrirFonte || fonteDe(pessoa, opcoes.fonte))) tocar(estado, pessoa, opcoes.fonte);
      } catch {
        if (minha !== vez || !espera.isConnected) return;
        espera.textContent = "Não foi possível abrir o resultado desta consulta.";
        const tentar = elemento("button", "grande", "Tentar Novamente");
        tentar.onclick = () => abrir(id, opcoes);
        gaveta.pe(tentar);
      }
    }

    function mostrar(estado, chave, lembrar = {}) {
      ativo = estado;
      const raiz = elemento("div", "rp resultadoPessoas");
      const pessoa = pessoaDe(estado, chave) || estado.dados.pessoas[0];
      estado.raiz = raiz;
      estado.topo = estado.dados.pessoas.length > 1 ? montarTopo(estado, pessoa.chave) : null;
      if (estado.topo) raiz.append(estado.topo);
      raiz.append(montarPessoa(estado, pessoa));
      raiz.addEventListener("click", e => clique(estado, e));
      raiz.addEventListener("input", e => filtrar(estado, e));
      raiz.addEventListener("keydown", e => {
        if (e.key !== "Escape" || !e.target.closest(".rpListaPessoas")) return;
        e.preventDefault();
        e.stopPropagation();
        alternarLista(estado, false);
      });
      const { manchete, apoio } = estado.dados.lote;
      gaveta.abrir({ titulo: manchete, apoio, selo: icone("busca"), corpo: raiz, pe: rodape(estado, pessoa), voltar: estado.voltar });
      if (lembrar.abertas) alternarFontes(estado.vista, true);
      if (lembrar.rolagem) gaveta.el.querySelector(".corpo").scrollTop = lembrar.rolagem;
      if (lembrar.foco) raiz.querySelector(lembrar.foco)?.focus({ preventScroll: true });
    }

    function montarTopo(estado, chave) {
      const { pessoas } = estado.dados;
      const lista = pessoas.length >= 7;
      const itens = pessoas.map(p => ({ ...identidade(p), atual: p.chave === chave,
        busca: normalizar([p.nome, p.rotulo].filter(Boolean).join(" ")), digitos: String(p.documento || "").replace(/\W/g, "") }));
      const indice = itens.findIndex(x => x.atual);
      const tela = EstudioTela.montar("resultado:pessoas", { fichas: !lista, lista, pessoas: itens, atual: itens[indice],
        posicao: `Pessoa ${indice + 1} de ${itens.length}` }, EstudioTela.Resultado);
      const painel = tela.el.querySelector(".rpListaPessoas");
      if (painel) {
        painel.id = "rpPessoas" + ++sequencia;
        tela.el.querySelector(".rpAtual").setAttribute("aria-controls", painel.id);
      }
      return tela.el;
    }

    function montarPessoa(estado, pessoa) {
      const fontes = pessoa.assuntos.flatMap(a => a.fontes);
      const comAchado = new Set(pessoa.achados.map(a => a.chave));
      const total = Number.isInteger(pessoa.contagem?.fontes) ? pessoa.contagem.fontes : fontes.length;
      const tela = EstudioTela.montar("resultado:pessoa", {
        p: { ...identidade(pessoa), veredito: pessoa.veredito },
        conta: numero(pessoa.contagem?.achados ?? pessoa.achados.length),
        achados: pessoa.achados.map(achado), limpo: !pessoa.achados.length,
        pilha: [...new Set(fontes.map(f => f.logo || null))].slice(0, 3), total, ver: textoFontes(total, false),
        assuntos: pessoa.assuntos.map(a => ({ titulo: a.titulo,
          fontes: a.fontes.map(f => ({ ...f, r: resposta(f, comAchado.has(f.chave)) })) })),
      }, EstudioTela.Resultado);
      const grupos = tela.el.querySelector(".rpGrupos");
      if (grupos) {
        grupos.id = "rpFontes" + ++sequencia;
        tela.el.querySelector(".rpAbrirFontes").setAttribute("aria-controls", grupos.id);
      }
      tela.el.querySelector(".rpProximo")?.replaceWith(vaga(estado, pessoa));
      estado.vista = tela.el;
      estado.chave = pessoa.chave;
      return tela.el;
    }

    function trocar(estado, chave) {
      const pessoa = pessoaDe(estado, chave);
      if (pessoa && pessoa.chave !== estado.chave) {
        const anterior = estado.vista;
        anterior.replaceWith(montarPessoa(estado, pessoa));
        gaveta.pe(rodape(estado, pessoa));
        gaveta.el.querySelector(".corpo").scrollTop = 0;
      }
      if (estado.topo?.querySelector(".rpSeletor")) {
        const topo = montarTopo(estado, estado.chave);
        estado.topo.replaceWith(topo);
        estado.topo = topo;
        topo.querySelector(".rpAtual").focus({ preventScroll: true });
        return;
      }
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
      else if (alvo.matches(".rpAtual")) alternarLista(estado);
      else if (alvo.matches(".rpAbrirFontes")) alternarFontes(estado.vista);
      else if (alvo.matches("[data-fonte]")) tocar(estado, pessoaDe(estado, estado.chave), alvo.dataset.fonte, alvo);
    }

    function alternarLista(estado, abrirLista) {
      const botao = estado.topo?.querySelector(".rpAtual");
      if (!botao) return;
      const aberta = abrirLista ?? botao.getAttribute("aria-expanded") !== "true";
      botao.setAttribute("aria-expanded", String(aberta));
      const painel = estado.topo.querySelector(".rpListaPessoas");
      painel.hidden = !aberta;
      if (aberta) painel.querySelector(".rpBusca").focus({ preventScroll: true });
      else botao.focus({ preventScroll: true });
    }

    // Nome sem acento, e o documento só pelos números: "joão" acha João, "529.982" acha 52998224725.
    function filtrar(estado, e) {
      if (!e.target.matches(".rpBusca")) return;
      const busca = normalizar(e.target.value), digitos = busca.replace(/\D/g, "");
      let achou = 0;
      for (const opcao of estado.topo.querySelectorAll(".rpOpcao")) {
        const { nome = "", doc = "" } = opcao.dataset;
        const casa = !busca || nome.includes(busca) || (digitos.length >= 3 && doc.includes(digitos));
        opcao.closest("li").hidden = !casa;
        achou += casa;
      }
      estado.topo.querySelector(".rpNenhuma").hidden = achou > 0;
    }

    function alternarFontes(vista, abrirLista) {
      const botao = vista.querySelector(".rpAbrirFontes");
      const aberta = abrirLista ?? botao.getAttribute("aria-expanded") !== "true";
      botao.setAttribute("aria-expanded", String(aberta));
      vista.querySelector(".rpGrupos").hidden = !aberta;
      botao.querySelector(".rpAbrirTexto").textContent = textoFontes(Number(botao.dataset.total), aberta);
    }

    // Quem decide entre a tela da família e a folha da fonte é abrirFonte. Sem ele, a folha.
    // Uma fonte fora da lista (a Busca Nacional, que responde por tribunal) só tem a tela da família.
    function tocar(estado, pessoa, chave, origem) {
      const fonte = fonteDe(pessoa, chave);
      if (!fonte && !abrirFonte) return;
      const lembrar = {
        rolagem: gaveta.el.querySelector(".corpo")?.scrollTop || 0,
        abertas: estado.vista?.querySelector(".rpAbrirFontes")?.getAttribute("aria-expanded") === "true",
        foco: origem?.matches(".rpAchado") ? `.rpAchado[data-indice="${origem.dataset.indice}"]`
          : origem ? `.rpFonte[data-fonte="${CSS.escape(chave)}"]` : null,
      };
      const voltar = () => mostrar(estado, pessoa.chave, lembrar);
      const info = { id: estado.id, pessoa: pessoa.chave, fonte: chave, unicaPessoa: estado.dados.pessoas.length === 1, voltar,
        pj: !!pessoa.pj, pessoaId: temFicha(pessoa) ? pessoa.pessoa_id : undefined, casoId: estado.casoId,
        folha: fonte ? (outro = voltar) => folha(fonte, pessoa, outro) : null };
      if (abrirFonte) abrirFonte(info);
      else info.folha();
    }

    function folha(fonte, pessoa, voltar) {
      const comAchado = pessoa.achados?.some(a => a.chave === fonte.chave);
      const campos = [fonte.data && { icone: "clock", rotulo: "Consultado em", valor: dia(fonte.data) },
        ...(fonte.linhas || []).map(l => ({ icone: simbolos[l.icone] || "doc", rotulo: l.rotulo, valor: l.valor }))].filter(Boolean);
      const tela = EstudioTela.montar("resultado:fonte", { f: fonte, r: resposta(fonte, comAchado), campos,
        itens: Array.isArray(fonte.itens) ? fonte.itens : [] }, EstudioTela.Resultado);
      const acoes = elemento("div", "rp rpAcoesFolha");
      const caminho = fonte.comprovante_url ? new URL(fonte.comprovante_url, location.origin).pathname : "";
      if (comprovanteValido.test(caminho)) {
        const pdf = link("Abrir comprovante em PDF", caminho + "?preview=1", "grande");
        pdf.target = "_blank";
        pdf.rel = "noopener";
        acoes.append(pdf);
      }
      if (temFicha(pessoa)) {
        const ficha = link("Ver na ficha", "#perfil/" + pessoa.pessoa_id, "grande bp");
        ficha.onclick = () => gaveta.fechar();
        acoes.append(ficha);
      }
      gaveta.abrir({ titulo: fonte.nome || "Fonte Consultada", apoio: nomeDe(pessoa), selo: icone("doc"), corpo: tela.el,
        pe: acoes.childElementCount ? acoes : null, voltar });
    }

    // O PDF vem por fetch e sai como download, sem trocar a página: a gaveta continua aberta.
    // Lote grande é montado na fila (202) e erro ou limite de pedidos (429) vira aviso.
    const sobrecarga = "Muitos pedidos seguidos. Aguarde um minuto e tente novamente.";
    function baixavel(a, { inicio, falha, nome }) {
      a.addEventListener("click", async e => {
        if (e.button || e.ctrlKey || e.metaKey || e.shiftKey || e.altKey) return;
        e.preventDefault();
        if (a.getAttribute("aria-busy") === "true") return;
        a.setAttribute("aria-busy", "true");
        toast(inicio);
        try {
          const r = await fetch(a.href, { cache: "no-store", headers: { Accept: "application/json, application/pdf", "X-Requested-With": "XMLHttpRequest" } });
          if (r.status === 202) {
            const aviso = new DOMParser().parseFromString(await r.text(), "text/html").querySelector("[data-aviso-download]");
            toast(aviso?.textContent.trim() || "O PDF está sendo montado. Ele fica em Meus Arquivos em alguns minutos.");
            return;
          }
          if (r.status === 429) return toast(sobrecarga);
          if (r.status === 400) {
            const corpo = await r.json().catch(() => null);
            return toast(typeof corpo?.message === "string" && corpo.message ? corpo.message : falha);
          }
          if (!r.ok || !(r.headers.get("Content-Type") || "").includes("application/pdf")) return toast(falha);
          const salvar = Object.assign(document.createElement("a"), {
            href: URL.createObjectURL(await r.blob()),
            download: (r.headers.get("Content-Disposition") || "").match(/filename="([^"]+)"/)?.[1] || nome,
          });
          salvar.click();
          setTimeout(() => URL.revokeObjectURL(salvar.href), 1000);
        } catch {
          toast(falha);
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
      if (temFicha(pessoa)) menu.append(baixavel(link("Gerar relatório", "/app/investigacao/estudio/ficha/" + pessoa.pessoa_id + "/pdf", "", "report"), {
        inicio: "Gerando o relatório.", falha: "Não foi possível gerar o relatório. Tente novamente.", nome: "ficha.pdf" }));
      menu.append(baixavel(link("Baixar comprovantes", "/app/consulta/lote/" + estado.id + "/baixar", "", "download"), {
        inicio: "Preparando os comprovantes.", falha: "Não foi possível baixar os comprovantes. Tente novamente.",
        nome: "resultado_lote_" + estado.id + ".pdf" }),
        link("Abrir página antiga", "/app/consulta/lote/" + estado.id + "?antiga=1", "", "expandir"));
      const botoes = elemento("div", "rpBotoes");
      if (novaConsulta) {
        const nova = elemento("button", "grande", "Nova Consulta");
        nova.onclick = () => novaConsulta(pessoa);
        botoes.append(nova);
      }
      if (temFicha(pessoa)) {
        const ficha = link("Abrir na Ficha", "#perfil/" + pessoa.pessoa_id, "grande bp");
        ficha.onclick = () => gaveta.fechar();
        botoes.append(ficha);
      }
      const mais = elemento("button", "rpMais");
      mais.setAttribute("aria-label", "Mais ações");
      mais.setAttribute("aria-expanded", "false");
      mais.setAttribute("aria-controls", menu.id);
      mais.append(icone("more"));
      const alternar = aberto => {
        mais.setAttribute("aria-expanded", String(aberto));
        menu.hidden = !aberto;
      };
      mais.onclick = () => alternar(menu.hidden);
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
      const caixa = elemento("div", "rpProximo");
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
