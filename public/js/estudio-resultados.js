"use strict";

// Os moldes recebem exclusivamente o status e o recorte do lote em acompanhamento.
(() => {
  const { definir, Processando, Resultado } = EstudioTela;
  const icon = window.iconeEstudio;
  const plural = (n, um, varios = um + "s") => n === 1 ? um : varios;
  const porExtenso = (n, um, varios) => n + " " + plural(n, um, varios);
  const dataDaConsulta = iso => Number.isFinite(Date.parse(iso))
    ? new Date(iso).toLocaleDateString("pt-BR", { timeZone: "America/Sao_Paulo" }) : "";
  const andamento = `<p class="apoio andamentoFamilia" role="status">
    <span class="spin" aria-hidden="true"></span>{{andamento}}</p>`;

  class Localizando extends Processando {
    static molde = `<div class="mapaConsulta" aria-hidden="true">
        <svg viewBox="0 0 408 216" aria-hidden="true">
          <path class="rio" d="M-10 200 C90 182 170 210 262 190 S360 172 420 182"/>
          <path class="rua" d="M-10 120 C80 110 150 140 230 124 S350 96 420 106"/>
          <path class="rua2" d="M60 -10 C80 60 60 130 100 226"/>
          <path class="rua2" d="M262 -10 C250 70 292 128 312 226"/>
          <path class="rua2" d="M-10 48 C130 70 270 36 420 56"/>
        </svg>
        <span class="onda"></span><span class="onda"></span>
      </div>
      ${andamento}
      <p class="apoio">Você pode fechar este painel. A consulta continua.</p>`;
    valores() {
      return { andamento: this.dados.mensagem === "Reconectando" ? "Reconectando" : "Consultando as fontes escolhidas" };
    }
  }

  // Uma cadeira por pesquisa. Os arcos compartilham o centro e crescem para fora.
  function plenario(total, feitas) {
    const lugares = [];
    const fileiras = Math.min(5, Math.ceil(total / 16));
    let restantes = total;
    for (let i = 0; i < fileiras; i++) {
      const raio = 44 + i * 44 / Math.max(1, fileiras - 1);
      const n = Math.round(restantes * raio / (fileiras - i) / ((raio + 88) / 2));
      restantes -= n;
      for (let j = 0; j < n; j++) {
        const angulo = Math.PI * j / Math.max(1, n - 1);
        lugares.push({ angulo, x: 100 - raio * Math.cos(angulo), y: 94 - raio * Math.sin(angulo) });
      }
    }
    return lugares.sort((a, b) => a.angulo - b.angulo).map((l, i) => ({ ...l, aceso: i < feitas }));
  }

  const ordemDasPesquisas = new WeakMap();
  const pesquisando = p => p.estado === "pesquisando";
  const terminou = p => !["fila", "pesquisando"].includes(p.estado);
  function processosAteAgora(resumo, pesquisas) {
    if (!resumo) return "";
    const { processos, feitas, previstas } = resumo;
    if (processos) {
      const limite = pesquisas.some(p => p.estado === "processo" && p.limitada === true) ? "+" : "";
      return processos.toLocaleString("pt-BR") + limite + " " + plural(processos, "Processo");
    }
    if (pesquisas.some(p => p.estado === "nada")) return "Nenhum Processo";
    return previstas > 0 && feitas === previstas ? "Sem Resposta" : "Aguardando Respostas";
  }

  class BuscaNacional extends Processando {
    static molde = `<sc-if value="{{cabecalho}}"><header class="palcoTopo topoTribunais">
        <span class="artePalco" data-arte="processo"></span>
        <div><span class="agoraLabel"><i class="pulso" aria-hidden="true"></i>{{rotulo}}</span><h3>Processos</h3></div>
      </header></sc-if>
      <section class="esperaTribunais {{modo}}" aria-busy="{{carregando}}">
        <div class="contaTribunais">
          <div class="plenario" aria-hidden="true">
            <svg viewBox="0 0 200 100"><sc-for list="{{cadeiras}}" as="c"><circle r="4" data-x="{{c.x}}" data-y="{{c.y}}" data-acesa="{{c.aceso}}"/></sc-for></svg>
            <span data-arte="processo"></span>
          </div>
          <p class="feitas"><b>{{progresso}}</b>{{unidade}}</p>
        </div>
        <div class="pilhaTribunais"><ul><sc-for list="{{linhas}}" as="t"><li data-chave="{{t.fonte}}" data-estado="{{t.estado}}">
          <span class="marcaTribunal" data-logo="{{t.logo}}" data-manter aria-hidden="true"></span>
          <b>{{t.nome}}</b><span class="seloTribunal">{{t.texto}}</span>
        </li></sc-for></ul></div>
      </section>
      <footer class="totalTribunais"><span>Até Agora</span><b>{{total}}</b></footer>
      <span class="leitorTribunais" role="status">{{anuncio}}</span>`;

    aoMontar(el) {
      this.el = el;
      this.decorar();
    }
    recebe(dados) {
      const anteriores = this.dados.detalhe?.resumo?.pesquisas;
      const atuais = dados.detalhe?.resumo?.pesquisas;
      const mover = anteriores && atuais && anteriores !== atuais && !matchMedia("(prefers-reduced-motion: reduce)").matches;
      const linhas = () => [...this.el.querySelectorAll(".pilhaTribunais li[data-chave]")];
      const posicoes = new Map(mover ? linhas().map(li => [li.dataset.chave, li.offsetTop]) : []);
      super.recebe(dados);
      this.decorar();
      if (!mover) return;
      const antes = new Set(anteriores.filter(terminou).map(p => p.fonte));
      let atraso = 0;
      for (const linha of linhas()) {
        if (["pesquisando", "espera"].includes(linha.dataset.estado)) continue;
        const topo = posicoes.get(linha.dataset.chave);
        const nova = !antes.has(linha.dataset.chave);
        const delta = topo == null ? -18 : topo - linha.offsetTop;
        if (!nova && (topo == null || !delta)) continue;
        linha.animate([{ opacity: topo == null ? 0 : 1, transform: `translateY(${delta}px)` },
          { opacity: 1, transform: "none" }], { duration: 320, delay: nova ? atraso : 0, fill: "backwards", easing: "ease-out" });
        if (nova) atraso += 65;
      }
    }
    decorar() {
      this.el.querySelector(".esperaTribunais.avulsa")?.style.setProperty("--pesquisas-previstas", this.previstasAvulsas);
      for (const logo of this.el.querySelectorAll(".marcaTribunal"))
        EstudioTela.logoOrgao(logo, icon("processo"));
      for (const c of this.el.querySelectorAll(".plenario > svg circle")) {
        c.setAttribute("cx", c.dataset.x);
        c.setAttribute("cy", c.dataset.y);
      }
    }
    valores() {
      const { detalhe, fontes, nacional, noPalco, mensagem } = this.dados;
      const r = detalhe?.resumo;
      const pesquisas = r?.pesquisas || [];
      const ativa = pesquisas.find(pesquisando);
      const respostas = pesquisas.filter(terminou);
      // A leitura, não o relógio, move a pilha. Dentro de uma leitura vale a ordem da resposta.
      const ordem = this.ordem || ordemDasPesquisas.get(pesquisas) || [];
      const porFonte = new Map(respostas.map(p => [p.fonte, p]));
      const pilha = [...respostas.filter(p => !ordem.includes(p.fonte)),
        ...ordem.map(f => porFonte.get(f)).filter(Boolean)];
      this.ordem = pilha.map(p => p.fonte);
      if (r?.pesquisas) ordemDasPesquisas.set(pesquisas, this.ordem);
      const linhas = (ativa ? [ativa, ...pilha] : pilha).slice(0, 7).map(p => {
        const nome = [p.sigla || "Tribunal", p.grau && p.grau + "º"].filter(Boolean).join(" ");
        const texto = pesquisando(p) ? "Consultando" : p.estado === "nada" ? "Nada Consta"
          : p.estado === "processo" ? p.n.toLocaleString("pt-BR") + (p.limitada ? "+" : "") + " " + plural(p.n, "Processo")
          : "Sem Resposta";
        return { ...p, nome, texto };
      });
      const previstas = r?.previstas || 0;
      // O status inicial já traz as fontes escolhidas. O detalhe preenche a caixa reservada.
      this.previstasAvulsas ??= previstas || fontes?.length || 1;
      const avulsa = !nacional && this.previstasAvulsas < 8;
      const fonteAtiva = !r && fontes?.find(f => f.ativa && f.sigla);
      if (fonteAtiva) linhas.push({ fonte: fonteAtiva.chave, nome: fonteAtiva.sigla, logo: fonteAtiva.marca?.logo,
        estado: "pesquisando", texto: "Consultando" });
      if (!linhas.length) linhas.push({ fonte: "espera", estado: "espera", nome: r ? "Aguardando Respostas" : "" });
      const progresso = previstas ? r.feitas + " de " + previstas : "";
      const total = processosAteAgora(r, pesquisas);
      const rotulo = mensagem === "Reconectando" ? mensagem : "Consultando Agora";
      return {
        cabecalho: !noPalco, rotulo, carregando: !r,
        modo: avulsa ? (this.previstasAvulsas <= 3 ? "avulsa compacta" : "avulsa") : "",
        cadeiras: !avulsa && previstas ? plenario(previstas, r.feitas) : [],
        progresso, unidade: previstas ? plural(previstas, "Tribunal", "Tribunais") : "",
        linhas, total, anuncio: mensagem === "Reconectando" || !r ? rotulo : [progresso, total].filter(Boolean).join(", "),
      };
    }
  }

  // O EstudioTela preenche o lugar com o desenho da categoria.
  const desenho = familia => `<span class="arteFamilia" data-arte="${EstudioTela.arte(familia)}"></span>`;
  const cabecalho = (simbolo, arte = icon(simbolo)) => `<header class="cabResultado">
    <span class="arteResultado">${arte}<sc-if value="{{sucesso}}"><i>${icon("check")}</i></sc-if></span>
    <div><h3>{{prefixo}}<sc-if value="{{reais}}"><span data-reais="{{valor}}">{{reais}}</span></sc-if><sc-for list="{{totais}}" as="t"><span data-total>{{t.n}}</span>{{t.rotulo}}</sc-for>{{titulo}}</h3>
      <sc-if value="{{apoio}}"><p class="apoio">{{apoio}}</p></sc-if></div>
  </header>`;
  const mostrarMais = (grupo, tipo) => `<sc-if value="{{${grupo}.mais}}">
    <button type="button" class="odLink acaoFicha abrirGrupo" data-abrir="${tipo}">
      {{${grupo}.mais}}${icon("arrow")}
    </button></sc-if>`;
  const campo = (nome, valor, classe = "") => `<sc-if value="{{${valor}}}">
      <div class="${classe}"><dt>${nome}</dt><dd>{{${valor}}}</dd></div></sc-if>`;

  class ResultadoFamilia extends Resultado {
    grupo(tipo, nome, todos) {
      const lista = this.state[tipo] ? todos : todos.slice(0, 3);
      return { nome, lista, total: todos.length, mais: lista.length < todos.length ? `Ver os ${todos.length} ${nome}` : "" };
    }
    aoMontar(el) {
      el.onclick = e => {
        const abrir = e.target.closest("[data-abrir]");
        if (abrir) {
          const tipo = abrir.dataset.abrir;
          this.setState({ [tipo]: true });
          el.querySelectorAll(`[data-grupo="${tipo}"] [data-item]`)[3]?.focus({ preventScroll: true });
        }
        const telefone = e.target.closest("[data-consultar-telefone]");
        if (telefone) {
          const valor = telefone.closest(".contato").querySelector("dd").textContent;
          window.EstudioAlvos.abrir({ valor, tipo: "telefone", achado: ["Contatos", telefone.dataset.consultarTelefone].filter(Boolean).join(", ") });
          return;
        }
        const copiar = e.target.closest("[data-copiar]");
        if (copiar) this.copiar(copiar);
      };
      const numeros = [...el.querySelectorAll("[data-total], [data-reais]")].map(no => [no, Number(no.dataset.reais ?? no.textContent)]);
      if (numeros.length) animarContagem(el, progresso => {
        for (const [no, n] of numeros) no.textContent = no.hasAttribute("data-reais")
          ? dinheiro(n * progresso) : Math.round(n * progresso);
      });
    }
  }

  function animarContagem(el, pintar) {
    const reduzir = matchMedia("(prefers-reduced-motion: reduce)");
    if (reduzir.matches) return;
    const inicio = performance.now();
    const subir = agora => {
      if (!el.isConnected) return;
      const fracao = Math.min(1, Math.max(0, (agora - inicio) / 650));
      const progresso = reduzir.matches ? 1 : 1 - (1 - fracao) ** 3;
      pintar(progresso);
      if (progresso < 1) requestAnimationFrame(subir);
    };
    pintar(0);
    requestAnimationFrame(subir);
  }

  function cidades(contatos) {
    const etapas = [];
    for (const c of [...contatos].reverse()) {
      if (!c.cidade || !c.visto_em || c.data === "Sem data") continue;
      const ano = c.visto_em.slice(0, 4);
      const anterior = etapas.at(-1);
      if (anterior?.nome === c.cidade && anterior.uf === c.uf) anterior.ate = ano;
      else etapas.push({ nome: c.cidade, uf: c.uf, de: ano, ate: ano });
    }
    if (etapas.length < 2) return [];
    return etapas.map(x => ({ ...x, anos: x.de === x.ate ? x.de : x.de + " a " + x.ate }));
  }

  const contato = (tipo, rotulo, simbolo) => `<sc-if value="{{${tipo}.total}}">
    <section class="cartaoResultado" data-grupo="${tipo}">
      <header><span class="iconeResultado">${icon(simbolo)}</span><h4>{{${tipo}.nome}}</h4>
        <span class="apoio">{{${tipo}.total}} no total</span></header>
      <sc-for list="{{${tipo}.lista}}" as="c">
        <article class="contato" data-item tabindex="-1">
          <dl>${campo(rotulo, tipo === "endereco" ? "c.rua" : "c.valor", "inteiro")}
            ${tipo === "endereco" ? campo("Complemento", "c.complemento") + campo("Bairro", "c.bairro") + campo("Cidade", "c.local") + campo("CEP", "c.cep") : ""}
            ${campo("Visto em", "c.data")}${campo("Fonte", "c.origem")}
          </dl>
          <button type="button" class="copiarContato" data-copiar="{{c.valor}}" aria-label="Copiar ${rotulo}">${icon("copiar")}</button>
          ${tipo === "telefone" ? '<button type="button" class="alvoAchado" data-consultar-telefone="{{c.origem}}">' + icon("consultar") + 'Consultar Telefone</button>' : ""}
          <small class="apoio" role="status"></small>
        </article>
      </sc-for>
      ${mostrarMais(tipo, tipo)}
    </section></sc-if>`;

  class Contatos extends ResultadoFamilia {
    static molde = `<div class="resultadoFamilia">
      ${cabecalho("pin")}
      <sc-if value="{{cidades.length}}">
        <ol class="cidadesConsulta" aria-label="Cidades por Ano">
          <sc-for list="{{cidades}}" as="c">
            <li><b>{{c.nome}}</b><span class="apoio">{{c.anos}}</span></li>
          </sc-for>
        </ol>
      </sc-if>
      <sc-for list="{{notas}}" as="f">
        <div class="notaResultado {{f.tom}}"><b>{{f.nome}}</b>
          <sc-if value="{{f.texto}}"><span>{{f.texto}}</span></sc-if><sc-if value="{{data}}"><span class="apoio">{{data}}</span></sc-if></div>
      </sc-for>
      ${contato("endereco", "Endereço", "home")}
      ${contato("telefone", "Telefone", "telefone")}
      ${contato("email", "E-mail", "email")}
    </div>`;
    valores() {
      const { detalhe, fontes, tom } = this.dados;
      const { resumo: r } = detalhe;
      const lista = detalhe.contatos.map(c => ({
        ...c,
        cidade: tituloEstudio(c.cidade),
        rua: c.rua || c.valor, local: [tituloEstudio(c.cidade), c.uf].filter(Boolean).join("/"),
        origem: c.fonte === "investigativa_cpf" ? "Base Privada" : c.fonte === "cadastro_quod" ? "Quod" : "",
        // A data civil da fonte não é a data em que o lote foi consultado.
        data: c.visto_em?.match(/^\d{4}-\d\d-\d\d/)?.[0].split("-").reverse().join("/") || "Sem data",
      })).sort((a, b) => (b.visto_em || "").localeCompare(a.visto_em || ""));
      const porTipo = (tipo, nome) => this.grupo(tipo, nome, lista.filter(c => c.tipo === tipo));
      const totais = [];
      if (r.enderecos || r.telefones) {
        totais.push({ n: r.enderecos, rotulo: " " + plural(r.enderecos, "Endereço") + " e " },
          { n: r.telefones, rotulo: " " + plural(r.telefones, "Telefone") });
      } else if (r.emails) totais.push({ n: r.emails, rotulo: " " + plural(r.emails, "E-mail") });
      const negativa = this.dados.quantidade === "Nada Consta";
      const notas = fontes.filter(f => !lista.length || f.tom === "aviso" || !f.quantidade || f.chave === "pesquisa_previa_bens")
        .map(f => ({ ...f, nome: f.chave === "cadastro_quod" ? "Quod" : f.nome, texto: negativa ? "" : f.texto }));
      return {
        sucesso: tom === "ok", totais, titulo: totais.length ? "" : negativa ? "Nada Consta" : this.dados.situacao,
        apoio: lista.some(c => c.visto_em) ? "Do Mais Recente ao Mais Antigo" : "",
        cidades: cidades(lista), data: dataDaConsulta(r.consultado_em), notas,
        endereco: porTipo("endereco", "Endereços"), telefone: porTipo("telefone", "Telefones"), email: porTipo("email", "E-mails"),
      };
    }
    async copiar(botao) {
      const linha = botao.closest(".contato");
      const status = linha.querySelector('[role="status"]');
      try {
        await navigator.clipboard.writeText(botao.dataset.copiar);
        status.textContent = "Copiado";
      } catch {
        status.textContent = "Selecione o texto e copie manualmente.";
      }
    }
  }

  function ressalva(lista, falhou) {
    if (!lista.length) return;
    const tribunais = lista.map(t => [t.sigla, t.grau && t.grau + "º Grau"].filter(Boolean).join(" "));
    return {
      titulo: porExtenso(lista.length, "consulta") + (falhou ? plural(lista.length, " falhou", " falharam") : " sem conclusão"),
      tribunais: tribunais.join(", "),
    };
  }

  class Processos extends ResultadoFamilia {
    static molde = `<div class="resultadoFamilia">
      ${cabecalho("processo")}
      <sc-for list="{{ressalvas}}" as="aviso">
        <div class="notaResultado aviso"><b>{{aviso.titulo}}</b>{{aviso.tribunais}}</div>
      </sc-for>
      <sc-if value="{{grupo.total}}">
        <div class="listaProcessos" data-grupo="processo">
          <sc-for list="{{grupo.lista}}" as="p">
            <article class="cartaoResultado" tabindex="-1" data-item>
              <dl>
                ${campo("Número do Processo", "p.numero", "inteiro numeroProcesso")}
                ${campo("Tribunal", "p.tribunal")}${campo("Grau", "p.instancia")}
                ${campo("Classe", "p.classe")}${campo("Assunto", "p.assunto")}
                ${campo("Órgão", "p.orgao")}${campo("Distribuição", "p.distribuicao")}
                ${campo("Posição no Processo", "p.papel")}${campo("Valor", "p.valor")}${campo("Última Movimentação", "p.movimentacao")}
              </dl>
            </article>
          </sc-for>
          ${mostrarMais("grupo", "processo")}
        </div>
      </sc-if>
      <sc-if value="{{semDetalhes}}"><p class="apoio">{{semDetalhes}}</p></sc-if>
    </div>`;
    valores() {
      const { detalhe, nacional, fontes } = this.dados;
      const { processos, resumo: r } = detalhe;
      const ressalvas = [ressalva(r.falhas, true), ressalva(r.inconclusivos, false)].filter(Boolean);
      const negativa = !ressalvas.length && fontes.length && fontes.every(f => f.texto === "Nada Consta");
      const fonte = nacional ? "Busca Nacional" : fontes.map(f => f.nome).join(", ");
      const total = r.processos;
      const semDetalhes = total - processos.length;
      return {
        sucesso: !ressalvas.length, ressalvas,
        totais: total ? [{ n: total, rotulo: " " + plural(total, "Processo") }] : [],
        titulo: total ? "" : ressalvas.length ? "Consulta com Ressalvas" : negativa ? "Nada Consta" : "Resposta Recebida",
        apoio: total ? porExtenso(r.tribunais_com_processo, "Tribunal", "Tribunais") + " com Processo" :
          [fonte, dataDaConsulta(r.consultado_em)].filter(Boolean).join(", "),
        semDetalhes: semDetalhes > 0 ? porExtenso(semDetalhes, "processo") + " sem detalhes na resposta da fonte." : "",
        grupo: this.grupo("processo", "Processos", processos.map(p => ({ ...p, instancia: p.grau ? p.grau + "º" : "" }))),
      };
    }
  }

  // O molde aceita apenas texto e atributos inertes. Imagem e PDF são
  // vinculados depois, limitados aos caminhos locais usados pelo Estúdio.
  const { formatarReais } = moedaEstudio;
  const dinheiro = valor => Number.isFinite(valor) ? formatarReais(valor) : "";
  const mesmaFonte = (f, chave) => f.chave === chave || f.executada === chave;
  const marca = chave => `<span class="marcaFonte" data-orgao="{{${chave}}}" aria-hidden="true">${icon("registro")}</span>`;
  const carro = icon("car");
  const dado = (rotulo, chave, icone) => campo(`${icone === "car" ? carro : icon(icone)}${rotulo}`, chave);
  const semResultados = `<sc-if value="{{vazias.length}}">
    <section class="cartaoResultado semResultados">
      <sc-for list="{{vazias}}" as="v">
        <article class="linhaFonte">
          ${marca("v.fonte")}
          <div><b>{{v.nome}}</b>
            <sc-if value="{{v.data}}"><span class="seloData">${icon("calendar")}{{v.data}}</span></sc-if>
            <span class="situacaoFonte">{{v.texto}}</span>
          </div>
        </article>
      </sc-for>
    </section></sc-if>`;
  function vazias(dados, chaves, texto = "Nada Consta") {
    return (dados.detalhe?.resumo.sem_resultados || [])
      .filter(v => chaves.includes(v.fonte))
      .map(v => ({ ...v, nome: nomeFonte(v), data: dataDaConsulta(v.data), texto }));
  }
  function nomeFonte(item) {
    return ({
      credito_score_pf: "Score de Crédito PF", credito_score_pj: "Score de Crédito PJ", renda_presumida: "Renda Presumida",
      cadastro_pf: "Situação do CPF", obito: "Registro de Óbito",
      cadastro: "Sócios da Empresa", investigativa_cpf: "Base Privada", vinculos_societarios: "Vínculos Societários",
      pesquisa_previa_bens: "Pesquisa Prévia de Bens", participacao_societaria: "Participação Societária", historico_veicular: "Histórico Veicular",
      protestos: "Protestos em Cartório", pgfn_devedores: "Dívida Ativa da União", pge_sp_divida_ativa: "Dívida Ativa de SP",
      cnd_federal: "Federal", cnd_federal_direta: "Federal", cndt: "Trabalhista",
      certidao_tjsp_civel: "TJSP Cível", certidao_tjsp_criminal: "TJSP Criminal",
    })[item.fonte || item.chave] || item.nome;
  }

  class ResultadoFontes extends ResultadoFamilia {
    aoMontar(el) {
      super.aoMontar(el);
      for (const selo of el.querySelectorAll("[data-orgao]")) {
        const f = this.dados.fontes.find(f => mesmaFonte(f, selo.dataset.orgao));
        const logo = f?.marca?.logo;
        if (!/^\/?images\/orgaos\/[\w/-]+\.(?:svg|webp|png|jpe?g)$/i.test(logo)) continue;
        const img = new Image();
        img.alt = "";
        img.onload = () => selo.replaceChildren(img);
        img.src = "/" + logo.replace(/^\//, "");
      }
    }
  }

  function vereditos(lista) {
    const contar = estado => lista.filter(c => c.estado === estado).length;
    const negativas = contar("negativa"), positivas = contar("positiva");
    // Só o que existe: uma positiva sozinha é "1 Positiva", não "0 Negativas e 1 Positiva".
    const partes = [[negativas, "Negativa"], [positivas, "Positiva"]].filter(([n]) => n);
    return partes.map(([n, nome], i) => ({ n, rotulo: " " + plural(n, nome) + (i < partes.length - 1 ? " e " : "") }));
  }
  const folhas = mini => `<div class="folhasCertidoes${mini ? " pequenas" : ""}">
    <sc-for list="{{folhas}}" as="c"><div class="folhaConsulta {{c.estado}}" title="{{c.nome}}">
      <span class="papelCertidao" aria-hidden="true">
        <i></i><i></i><i></i>${mini ? "" : "<i></i><i></i><i></i>"}
        <sc-if value="{{c.carimbo}}"><em class="carimbo">
          <sc-if value="{{c.negativa}}">${icon("check")}</sc-if>{{c.sinal}}
        </em></sc-if>
      </span>
      <span>{{c.rotulo}}</span>
      ${mini ? "" : '<span class="estadoCertidao">{{c.situacao}}</span>'}
    </div></sc-for>
  </div>`;
  const motivo = `<sc-if value="{{c.comMotivo}}">
    <dl class="camposFonte">${dado("Motivo", "c.motivo", "note")}${dado("Processo", "c.processo", "processo")}${dado("Valor", "c.reais", "wallet")}</dl>
  </sc-if>`;
  const validade = `<sc-if value="{{c.validade}}"><span class="seloData">${icon("clock")}Validade {{c.validade}}</span></sc-if>`;
  const pdf = `<sc-if value="{{c.pdf}}"><a class="abrirPDF" data-pdf="{{c.pdf}}" title="Abrir PDF"
    aria-label="Abrir PDF de {{c.nome}}" target="_blank" rel="noopener">${icon("doc")}</a></sc-if>`;

  function certidao(c) {
    const negativa = c.estado === "negativa", positiva = c.estado === "positiva";
    const situacao = negativa ? "Negativa" : positiva ? "Positiva" : "Indeterminada";
    const reais = dinheiro(c.valor);
    let pdf;
    if (c.comprovante_url) {
      const url = new URL(c.comprovante_url, location.origin);
      if (/^\/app\/consulta\/resultado\/\d+\/comprovante\/[\w-]+$/.test(url.pathname))
        pdf = url.pathname + "?preview=1";
    }
    return {
      ...c, negativa, positiva, situacao, reais, pdf, rotulo: nomeFonte(c),
      carimbo: true, sinal: negativa ? "" : positiva ? "!" : "?",
      comMotivo: !!(c.motivo || c.processo || reais),
    };
  }

  class EmitindoCertidoes extends Processando {
    static molde = `${folhas(false)}
      <div class="veredito" role="status"><span class="apoio">Veredito</span>
        <div class="pontosCertidoes" aria-hidden="true">
          <sc-for list="{{folhas}}" as="c"><i class="{{c.estado}}"></i></sc-for>
        </div>
        <span class="apoio andamentoFamilia"><span class="spin" aria-hidden="true"></span>{{andamento}}</span>
      </div>
      <sc-for list="{{alertas}}" as="c">
        <section class="alertaCertidao"><b>Atenção na Certidão {{c.rotulo}}</b>${motivo}</section>
      </sc-for>`;
    valores() {
      const { fontes, detalhe, mensagem } = this.dados;
      const folhas = fontes.map(f => {
        const c = f.respondida && detalhe?.certidoes.find(c => mesmaFonte(f, c.fonte));
        if (c) return certidao(c);
        return { rotulo: nomeFonte(f), nome: f.nome, estado: f.respondida ? "recebida" : "esperando",
          situacao: f.ativa ? "Emitindo" : f.texto };
      });
      const saldo = vereditos(folhas).map(t => t.n + t.rotulo).join("");
      const andamento = mensagem === "Reconectando" ? mensagem : saldo || "Emitindo " + porExtenso(folhas.length, "certidão", "certidões");
      return { folhas, andamento, alertas: folhas.filter(c => c.positiva && c.comMotivo) };
    }
  }

  class Certidoes extends ResultadoFontes {
    static molde = `<div class="resultadoFamilia resultadoCertidoes">
      ${cabecalho("certificate", desenho("certidoes"))}
      <sc-if value="{{folhas.length}}">${folhas(true)}</sc-if>
      <sc-for list="{{positivas}}" as="c">
        <article class="cartaoResultado certidaoPositiva">
          <header>${marca("c.fonte")}<h4>{{c.rotulo}}</h4><span class="estadoCertidao positiva">Positiva</span>${pdf}</header>
          ${motivo}${validade}
        </article>
      </sc-for>
      <sc-for list="{{grupos}}" as="grupo">
        <section class="cartaoResultado listaCertidoes">
          <header><span class="iconeResultado">${icon("doc")}</span><h4>{{grupo.titulo}}</h4></header>
          <sc-for list="{{grupo.lista}}" as="c">
            <article class="linhaFonte">
              ${marca("c.fonte")}
              <div><b>{{c.rotulo}}</b>${validade}</div>
              <span class="estadoCertidao {{c.estado}}">{{c.situacao}}</span>${pdf}
            </article>
          </sc-for>
        </section>
      </sc-for>
      <div data-bases-certidao data-manter></div>
      ${semResultados}
    </div>`;
    valores() {
      const { detalhe, fontes } = this.dados;
      const lista = detalhe.certidoes.map(certidao);
      const sem = vazias(this.dados, fontes.flatMap(f => [f.chave, f.executada]));
      const ordem = c => fontes.findIndex(f => mesmaFonte(f, c.fonte));
      const folhas = [...lista].sort((a, b) => ordem(a) - ordem(b));
      const positivas = lista.filter(c => c.positiva);
      const grupos = ["negativa", "indeterminada"].map(estado => {
        const itens = lista.filter(c => c.estado === estado);
        return { titulo: porExtenso(itens.length, estado === "negativa" ? "Negativa" : "Indeterminada"), lista: itens };
      }).filter(g => g.lista.length);
      const pdfs = lista.filter(c => c.pdf).length;
      const totais = vereditos(lista);
      const titulo = totais.length ? "" : lista.length ? porExtenso(lista.length, "Indeterminada")
        : sem.length ? "Nada Consta" : this.dados.situacao;
      return { folhas, positivas, grupos, vazias: sem, totais, titulo, sucesso: !!lista.length,
        apoio: pdfs ? porExtenso(pdfs, "PDF Disponível", "PDFs Disponíveis") : "" };
    }
    aoMontar(el) {
      super.aoMontar(el);
      for (const a of el.querySelectorAll("[data-pdf]")) a.href = a.dataset.pdf;
      this.el = el;
      this.montarBases();
    }
    recebe(dados) {
      super.recebe(dados);
      this.montarBases();
    }
    // A certidão consolidada (TCU, CGU) mostra cada base que ela verificou.
    montarBases() {
      sancaoEstudio.montar(this.el.querySelector("[data-bases-certidao]"), sancaoEstudio.html(this.dados.detalhe.certidoes
        .filter(c => c.bases).map(c => ({ chave: c.fonte, nome: nomeFonte(c), sancao: c.bases })), { separar: this.dados.detalhe.certidoes.length > 1 }));
    }
  }

  const nomeCurto = f => ({ protestos: "Protestos", pgfn_devedores: "PGFN", pge_sp_divida_ativa: "PGE-SP" })[f.chave] || f.nome;
  function subtotal(linhas) {
    const valores = linhas.filter(l => Number.isFinite(l.valor));
    if (!valores.length) return "";
    return dinheiro(valores.reduce((soma, l) => soma + Math.round(l.valor * 100), 0) / 100);
  }
  function duracao(inicio) {
    const s = Math.max(0, Math.floor((Date.now() - inicio) / 1000));
    return Math.floor(s / 60) + ":" + String(s % 60).padStart(2, "0");
  }

  class ImprimindoDividas extends Processando {
    static molde = `<div class="impressora">
      <div class="fenda" aria-hidden="true"><i></i><span></span></div>
      <div class="cupom"><div class="rolo">
        <b>Dívidas e Protestos</b>
        <sc-for list="{{linhas}}" as="l">
          <div class="itemCupom"><span>{{l.nome}}</span><sc-if value="{{l.texto}}"><b>{{l.texto}}</b></sc-if></div>
        </sc-for>
        <sc-if value="{{total}}"><div class="totalCupom {{corTotal}}"><span>Total</span><b>{{total}}</b></div></sc-if>
        <sc-if value="{{imprimindo}}"><div class="imprimindo">Imprimindo<span aria-hidden="true"><i></i><i></i><i></i></span></div></sc-if>
      </div></div>
    </div>
    <div class="contagemFontes">
      <div><span class="apoio">Fontes Respondidas</span><b>{{recebidas}} de {{previstas}}</b></div>
      <div><span class="apoio">Tempo</span><b data-tempo>{{tempo}}</b></div>
      ${andamento}
    </div>`;
    valores() {
      const { fontes, detalhe, inicio, mensagem } = this.dados;
      const dividas = detalhe?.dividas || [];
      const linhas = fontes.filter(f => f.respondida).map(f => {
        const itens = dividas.filter(d => mesmaFonte(f, d.fonte));
        const nada = itens.length && itens.every(d => d.nada);
        return { nome: nomeCurto(f), texto: nada ? "Nada" : subtotal(itens) };
      });
      const recebidas = linhas.length, previstas = fontes.length;
      const completa = previstas && recebidas === previstas && fontes.every(f => dividas.some(d => mesmaFonte(f, d.fonte)));
      const total = completa ? dinheiro(detalhe.resumo.total_aberto) || (dividas.every(d => d.nada) ? "Nada" : "") : "";
      const ativa = fontes.find(f => f.ativa);
      const andamento = mensagem === "Reconectando" ? mensagem : ativa ? nomeCurto(ativa) : completa ? "Concluindo" : "Consultando";
      return { linhas, recebidas, previstas, total, andamento, imprimindo: !completa, tempo: duracao(inicio),
        corTotal: total === "Nada" ? "semDebito" : "" };
    }
    aoMontar(el) {
      const contar = () => {
        if (!el.isConnected || this.dados.final) return;
        const tempo = el.querySelector("[data-tempo]");
        if (tempo) tempo.textContent = duracao(this.dados.inicio);
        setTimeout(contar, 1000);
      };
      setTimeout(contar, 1000);
    }
  }

  class Dividas extends ResultadoFontes {
    static molde = `<div class="resultadoFamilia resultadoDividas">
      <div data-dividas-conteudo data-manter></div>
      ${semResultados}
    </div>`;
    valores() {
      const dividas = this.dados.detalhe?.dividas || [];
      const abertas = dividas.some(d => !d.nada);
      return { vazias: dividas.filter(d => d.nada).map(d => ({
        ...d, nome: nomeFonte(d), data: dataDaConsulta(d.data), texto: abertas ? "Nada em Aberto" : "Nada Consta",
      })) };
    }
    aoMontar(el) {
      super.aoMontar(el);
      this.el = el;
      this.montarDividas();
    }
    recebe(dados) {
      super.recebe(dados);
      this.montarDividas();
    }
    montarDividas() {
      const { detalhe, fontes } = this.dados;
      dividaEstudio.montar(this.el.querySelector("[data-dividas-conteudo]"), dividaEstudio.doResultado(detalhe, fontes));
    }
  }

  const posicoes = [
    ". RR AP . . .",
    ". AM PA MA CE RN",
    "AC RO MT TO PI PB",
    ". MS GO DF BA PE",
    ". PR SP MG ES AL",
    ". SC . RJ . SE",
    ". RS . . . .",
  ].join(" ").split(" ");
  function estados(imoveis) {
    const contagem = new Map();
    for (const i of imoveis) {
      const uf = String(i.uf || "").toUpperCase();
      if (uf) contagem.set(uf, (contagem.get(uf) || 0) + 1);
    }
    return posicoes.map(sigla => {
      if (sigla === ".") return { classe: "lacuna" };
      const n = contagem.get(sigla);
      return { sigla, n, classe: n ? "ufMapa comImovel" : "ufMapa",
        descricao: n ? porExtenso(n, "Imóvel", "Imóveis") + " em " + sigla : sigla };
    });
  }
  const mapa = (pequeno, varre = !pequeno) => `<div class="mapaBens ${pequeno ? "miniatura" : varre ? "varrendo" : ""}">
    ${!varre ? "" : '<i class="varreduraBens" aria-hidden="true"></i>'}
    <div class="estadosBens" role="group" aria-label="Imóveis por Estado">
      <sc-for list="{{estados}}" as="e">
        <span class="{{e.classe}}" title="{{e.descricao}}">{{e.sigla}}<sc-if value="{{e.n}}"><b>{{e.n}}</b></sc-if></span>
      </sc-for>
    </div>
  </div>`;
  // O mesmo mapa parado, para a categoria Bens do resultado por pessoa.
  EstudioTela.mapaBens = { molde: mapa(false, false), estados };
  const manutencao = `<sc-if value="{{manutencao}}">
    <div class="manutencaoBens"><b>${carro}Veículos</b>${seloPausada()}</div>
  </sc-if>`;
  const percentual = valor => Number.isFinite(valor) ? valor.toLocaleString("pt-BR") + "%" : valor;
  const cnpj = numero => numero ? FichaMascaras.formatar("documento", String(numero)) : "";
  function empresas(lista) {
    return lista.map(e => ({ ...e, cnpj: cnpj(e.cnpj), nome: nomeEstudio(e.razao_social, "PJ") || cnpj(e.cnpj),
      percentual: percentual(e.participacao), situacao: e.situacao || (e.encerrada ? "Encerrada" : "") }));
  }

  class PesquisandoBens extends Processando {
    static molde = `${mapa(false)}
      <div class="contagemFontes parciaisBens">
        <sc-for list="{{contagens}}" as="c"><div>
          <span class="apoio">{{c.rotulo}}</span>
          <sc-if value="{{c.respondida}}"><b>{{c.n}}</b></sc-if>
          <sc-if value="{{c.pendente}}"><span class="apoio">Aguardando</span></sc-if>
        </div></sc-for>
        ${andamento}
      </div>
      <sc-for list="{{empresas}}" as="e">
        <div class="empresaEncontrada"><b>{{e.nome}}</b><sc-if value="{{e.percentual}}"><span>{{e.percentual}}</span></sc-if></div>
      </sc-for>
      ${manutencao}`;
    valores() {
      const { fontes, detalhe, mensagem } = this.dados;
      const bens = detalhe?.bens;
      const contagens = [];
      function recebidas(fonte, rotulo, lista = []) {
        const f = fontes.find(f => mesmaFonte(f, fonte));
        const respondida = !!(f?.respondida && (lista.length || detalhe?.resumo.sem_resultados.some(v => v.fonte === fonte)));
        if (f || !fontes.some(f => f.chave))
          contagens.push({ rotulo, respondida, pendente: !respondida, n: lista.length });
        return respondida ? lista : [];
      }
      const imoveis = recebidas("pesquisa_previa_bens", "Imóveis", bens?.imoveis);
      const socios = recebidas("participacao_societaria", "Empresas", bens?.empresas);
      return { estados: estados(imoveis), empresas: empresas(socios), contagens, manutencao: bens?.veiculos_manutencao,
        andamento: mensagem === "Reconectando" ? mensagem : "Consultando" };
    }
  }

  function contagemResumo() {
    const totais = [];
    function contar(n, um, varios) {
      if (!n) return;
      if (totais.length) totais.at(-1).rotulo += " e ";
      totais.push({ n, rotulo: " " + plural(n, um, varios) });
    }
    return { totais, contar };
  }

  class Bens extends ResultadoFontes {
    static molde = `<div class="resultadoFamilia resultadoBens">
      ${cabecalho("home", desenho("bens"))}
      <sc-if value="{{imoveis.length}}">
        ${mapa(true)}
        <section class="cartaoResultado listaImoveis">
          <header>${marca("fonteImoveis")}<h4 data-titulo-imoveis>Imóveis Encontrados</h4></header>
          <p class="apoio notaBens">O documento aparece nestas matrículas. Consulte o registro para confirmar a titularidade atual.</p>
          <sc-for list="{{imoveis}}" as="i">
            <article class="linhaFonte">
              <dl class="camposFonte">
                ${dado("Cartório", "i.cartorio", "registro")}${dado("Matrícula", "i.matricula", "doc")}
                ${dado("Cidade", "i.cidade", "pin")}${dado("Estado", "i.uf", "flag")}
              </dl>
              <sc-if value="{{i.matricula}}">
                <button class="pedirMatricula" type="button" data-pedir="{{$i}}" aria-label="Pedir Matrícula {{i.matricula}}">
                  ${icon("doc")}Pedir
                </button>
              </sc-if>
            </article>
          </sc-for>
        </section>
      </sc-if>
      <sc-if value="{{empresas.length}}">
        <section class="cartaoResultado listaEmpresas">
          <header>${marca("fonteEmpresas")}<h4>Participações Societárias</h4></header>
          <sc-if value="{{indicio}}"><p class="apoio notaBens">A Receita publica o CPF parcial. Confirme os vínculos antes de identificar a pessoa.</p></sc-if>
          <sc-for list="{{empresas}}" as="e">
            <article class="linhaFonte">
              <dl class="camposFonte">
                ${dado("Razão Social", "e.razao_social", "registro")}${dado("CNPJ", "e.cnpj", "identidade")}
                ${dado("Cargo", "e.cargo", "pessoa")}${dado("Participação", "e.percentual", "report")}
                ${dado("Situação", "e.situacao", "list")}
              </dl>
            </article>
          </sc-for>
        </section>
      </sc-if>
      <sc-if value="{{veiculos.length}}">
        <section class="cartaoResultado listaVeiculos">
          <header>${marca("fonteVeiculos")}<h4>Histórico de Veículos</h4></header>
          <sc-for list="{{veiculos}}" as="v">
            <article class="linhaFonte"><dl class="camposFonte">
              ${dado("Marca e Modelo", "v.marca_modelo", "car")}${dado("Placa", "v.placa", "identidade")}
              ${dado("Chassi", "v.chassi", "registro")}${dado("Ano", "v.ano", "calendar")}
              ${dado("Município", "v.municipio", "pin")}${dado("Estado", "v.uf", "flag")}
            </dl></article>
          </sc-for>
        </section>
      </sc-if>
      ${semResultados}${manutencao}
    </div>`;
    valores() {
      const { bens } = this.dados.detalhe;
      const { imoveis, veiculos } = bens;
      const fonteImoveis = "pesquisa_previa_bens", fonteEmpresas = "participacao_societaria", fonteVeiculos = "historico_veicular";
      const sem = vazias(this.dados, [fonteImoveis, fonteEmpresas, fonteVeiculos]);
      const { totais, contar } = contagemResumo();
      contar(imoveis.length, "Imóvel", "Imóveis");
      contar(bens.empresas.length, "Empresa");
      if (!totais.length) contar(veiculos.length, "Veículo");
      return {
        fonteImoveis, fonteEmpresas, fonteVeiculos, imoveis, veiculos, estados: estados(imoveis), empresas: empresas(bens.empresas),
        indicio: bens.empresas.some(e => e.indicio), manutencao: bens.veiculos_manutencao,
        sucesso: !!totais.length, totais, titulo: totais.length ? "" : sem.length ? "Nada Consta" : this.dados.situacao,
        apoio: bens.veiculos_manutencao && totais.length ? "Veículos Pausados" : "", vazias: sem,
      };
    }
  }

  const recebeu = (dados, chave) => dados.fontes.some(f => mesmaFonte(f, chave) && f.respondida);
  function fonteEmCurso({ fontes, final, mensagem }) {
    if (mensagem === "Reconectando") return mensagem;
    if (final) return "Conferindo as Respostas";
    const fonte = fontes.find(f => f.ativa) || fontes.find(f => !f.tom && f.chave);
    if (!fonte) return "Consultando as Fontes";
    return (fonte.ativa ? "Consultando " : "Aguardando ") + nomeFonte(fonte);
  }

  // Posições fixas da ilustração. Só a presença dos nós e das ligações vem do lote.
  const lugares = { raiz: [203, 38], a: [111, 126], b: [295, 126], c: [65, 214], d: [203, 214], e: [341, 214] };
  function fio(de, para) {
    const caminho = "M" + lugares[de].join(" ") + "L" + lugares[para].join(" ");
    const chave = de + para;
    return `<sc-if value="{{fios.${chave}}}"><g class="fioTeia {{fios.${chave}}}">
      <path d="${caminho}" pathLength="1"/><path class="pulsoTeia" d="${caminho}" pathLength="1"/>
    </g></sc-if>`;
  }
  const teia = `<div class="teiaVinculos" aria-hidden="true">
    <svg viewBox="0 0 406 248" preserveAspectRatio="none">
      ${["a", "b", "c", "d", "e"].map(dest => fio("raiz", dest)).join("")}
      ${["c", "d", "e"].map(dest => fio("a", dest) + fio("b", dest)).join("")}
    </svg>
    <sc-for list="{{nos}}" as="no"><div class="noTeia {{no.classe}}" data-posicao="{{no.posicao}}">
      <strong title="{{no.nome}}">{{no.nome}}</strong>
      <sc-if value="{{no.dado}}"><span>{{no.dado}}</span></sc-if>
    </div></sc-for>
  </div>`;
  const avisoPista = `<sc-if value="{{pistas.length}}"><aside class="pistaVinculos">
    <span aria-hidden="true">${icon("link")}</span><div>
      <b>{{rotuloPistas}}</b>
      <sc-for list="{{pistas}}" as="p"><p>{{p}}</p></sc-for>
    </div>
  </aside></sc-if>`;
  const textoPista = p => p.socios.join(" e ") + " também aparecem no quadro de " + p.empresa.replace(/\.$/, "") + ".";

  class BuscandoVinculos extends Processando {
    static molde = `${teia}${avisoPista}${andamento}`;
    valores() {
      const dados = this.dados, v = dados.detalhe?.vinculos;
      const pj = v?.tipo_pessoa === "PJ";
      const empresa = recebeu(dados, "cadastro") && v?.empresa;
      const socios = (v?.socios || []).filter(s => recebeu(dados, s.fonte));
      const empresas = (v?.empresas || []).filter(e => recebeu(dados, e.fonte));
      const parentes = recebeu(dados, "investigativa_cpf") ? v?.parentes || [] : [];
      const pista = v?.pistas.find(p => empresas.some(e => e.cnpj === p.cnpj) &&
        p.socios.every(nome => socios.some(s => s.nome === nome)));
      const nos = [{ nome: empresa?.razao_social || (pj ? "Empresa" : "Ficha Consultada"),
        dado: empresa?.situacao || empresa?.abertura, posicao: "raiz", classe: "raiz" }];
      const fios = {};
      const principais = pj ? socios : parentes;
      // A cena é um recorte. Priorizar as pessoas da pista, sem inferir novos vínculos.
      if (pista) principais.sort((a, b) => Number(pista.socios.includes(b.nome)) - Number(pista.socios.includes(a.nome)));
      const pessoas = principais.slice(0, 2);
      pessoas.forEach((p, i) => {
        const posicao = i ? "b" : "a";
        nos.push({ nome: p.nome || p.documento, dado: p.cargo || p.parentesco, posicao, classe: "pessoaTeia" });
        fios["raiz" + posicao] = "direto";
      });
      const outras = empresas.filter(e => !pista || e.cnpj !== pista.cnpj).slice(0, pista ? 2 : 3);
      if (pista) outras.splice(1, 0, empresas.find(e => e.cnpj === pista.cnpj));
      outras.forEach((e, i) => {
        const posicao = outras.length === 1 ? "d" : ["c", "d", "e"][i];
        const destaque = pista && e.cnpj === pista.cnpj;
        nos.push({ nome: nomeEstudio(e.razao_social, "PJ") || cnpj(e.cnpj), dado: e.situacao, posicao,
          classe: destaque ? "empresaTeia comum" : "empresaTeia" });
        if (!pj) fios["raiz" + posicao] = "direto";
        else pessoas.forEach((p, j) => {
          if (e.socios.includes(p.nome) && socios.filter(s => s.nome === p.nome).length === 1)
            fios[(j ? "b" : "a") + posicao] = destaque ? "comum" : "indireto";
        });
      });
      return { nos, fios, andamento: fonteEmCurso(dados), pistas: pista ? [textoPista(pista)] : [], rotuloPistas: "1 Pista" };
    }
  }

  function linhaVinculo(item, empresa = false) {
    const valor = String(empresa ? item.cnpj ?? "" : item.documento ?? "");
    const doc = valor.toUpperCase().replace(/[.\s/-]/g, "");
    const completo = /^(?:\d{11}|[A-Z0-9]{12}\d{2})$/.test(doc) && FichaMascaras.documentoValido(doc);
    const nome = nomeEstudio(empresa ? item.razao_social : item.nome, empresa ? "PJ" : doc);
    const documento = completo ? FichaMascaras.formatar("documento", doc) : valor;
    return { ...item, nome, documento, tipo: empresa || doc.length === 14 ? "CNPJ" : "CPF",
      iniciais: identidadeEstudio.iniciais(nome, empresa ? "PJ" : "PF"),
      percentual: percentual(item.participacao), abrir: completo ? doc : "", rotulo: nome || documento,
      ativa: /^ativa$/i.test(item.situacao || "") ? "ativa" : "" };
  }
  const listaVinculos = (lista, titulo, simbolo, campos) => `<sc-if value="{{${lista}.length}}">
    <section class="cartaoResultado listaVinculos ${lista}"><header>
      <span class="iconeResultado">${icon(simbolo)}</span><h4>${titulo}</h4>
      ${marca(lista + "Fonte")}
    </header>
    <sc-for list="{{${lista}}}" as="item">
      <article class="linhaFonte">
        <span class="odAvatar avatarVinculo" data-avatar="${lista === "empresas" ? "PJ" : "PF"}" aria-hidden="true">${lista === "empresas" ? icon("empresa") : "{{item.iniciais}}"}</span>
        <dl class="camposFonte">
          ${dado(lista === "empresas" ? "Razão Social" : "Nome", "item.nome", simbolo)}
          ${dado("{{item.tipo}}", "item.documento", "identidade")}
          ${campos}
        </dl>
        <sc-if value="{{item.abrir}}"><button type="button" class="abrirVinculo" data-abrir-ficha="{{item.abrir}}"
          data-nome="{{item.nome}}" aria-label="Abrir Ficha de {{item.rotulo}}">${icon("arrow")}</button></sc-if>
      </article>
    </sc-for>
    </section></sc-if>`;

  class Vinculos extends ResultadoFontes {
    static molde = `<div class="resultadoFamilia resultadoVinculos">
      ${cabecalho("rede", desenho("vinculos"))}
      ${avisoPista}
      <sc-if value="{{dadosEmpresa}}"><section class="cartaoResultado empresaAlvo">
        <dl class="camposFonte">
          ${campo(icon("check") + "Situação", "empresa.situacao", "seloVinculo {{empresa.ativa}}")}
          ${dado("Abertura", "empresa.abertura", "calendar")}
          ${dado("Capital", "empresa.capital", "wallet")}
          ${dado("Cidade", "empresa.cidade", "pin")}
          ${dado("UF", "empresa.uf", "flag")}
        </dl>
      </section></sc-if>
      ${listaVinculos("socios", "Sócios", "users", `
        ${campo(icon("pessoa") + "Cargo", "item.cargo", "seloVinculo")}
        ${campo(icon("report") + "Participação", "item.percentual", "seloVinculo destaque")}`)}
      ${listaVinculos("empresas", "{{outras}}", "empresa", `
        ${campo(icon("check") + "Situação", "item.situacao", "seloVinculo {{item.ativa}}")}
        <sc-if value="{{item.socios.length}}"><div class="seloVinculo {{item.comum}}">
          <dt>${icon("users")}Sócios em Comum</dt>
          <sc-for list="{{item.socios}}" as="nome"><dd>{{nome}}</dd></sc-for>
        </div></sc-if>`)}
      ${listaVinculos("parentes", "Parentes", "users", campo(icon("link") + "Parentesco", "item.parentesco", "seloVinculo"))}
      ${semResultados}
    </div>`;
    valores() {
      const dados = this.dados, v = dados.detalhe.vinculos;
      const pj = v.tipo_pessoa === "PJ", empresa = v.empresa;
      const { totais, contar } = contagemResumo();
      if (pj) contar(v.socios.length, "Sócio");
      contar(v.empresas.length, pj ? "Outra Empresa" : "Empresa", pj ? "Outras Empresas" : "Empresas");
      contar(v.parentes.length, "Parente");
      const sem = vazias(dados, ["cadastro", "participacao_societaria", "vinculos_societarios", "investigativa_cpf"]);
      const sucesso = !!(totais.length || empresa);
      return {
        sucesso, totais, titulo: totais.length ? "" : empresa?.razao_social || (sucesso ? "Dados da Empresa" : "Nada Consta"),
        apoio: totais.length ? nomeEstudio(empresa?.razao_social, "PJ") : "", vazias: sem,
        dadosEmpresa: empresa && [empresa.situacao, empresa.abertura, empresa.capital, empresa.cidade, empresa.uf].some(x => x != null && x !== ""),
        empresa: { ...empresa, capital: dinheiro(empresa?.capital), ativa: /^ativa$/i.test(empresa?.situacao) ? "ativa" : "" },
        pistas: v.pistas.map(textoPista), rotuloPistas: porExtenso(v.pistas.length, "Pista"),
        socios: v.socios.map(s => linhaVinculo(s)), sociosFonte: v.socios[0]?.fonte,
        outras: pj ? "Outras Empresas" : "Empresas", empresasFonte: v.empresas[0]?.fonte,
        empresas: v.empresas.map(e => ({ ...linhaVinculo(e, true), comum: v.pistas.some(p => p.cnpj === e.cnpj) ? "comum" : "" })),
        parentes: v.parentes.map(p => ({ ...linhaVinculo(p), abrir: "" })), parentesFonte: "investigativa_cpf",
      };
    }
  }

  const alertaOnus = icon("atencao");
  const numeroRegistro = icon("numero");
  const lendoMatricula = `<section class="lendoMatricula">
      <div class="cenaLeitura" aria-hidden="true">
        <div class="papelLeitura"><strong>MATRÍCULA {{matricula}}</strong>
          <p class="marcaArea">IMÓVEL. Descrição, localização e área do imóvel em registro.</p>
          <p class="marcaDonas">PROPRIEDADE. Titulares do imóvel e suas frações.</p>
          <p>AVERBAÇÕES. Alterações registradas nesta matrícula.</p>
          <p class="marcaHipoteca">ÔNUS. Garantias e restrições registradas sobre o imóvel.</p>
          <p>Datas dos atos e assinaturas.</p>
        </div>
        <div class="notasLeitura">
          <div class="marcaDonas"><b>Donas</b>Quem consta no registro</div>
          <div class="marcaHipoteca"><b>Hipoteca</b>Se há garantia</div>
          <div class="marcaArea"><b>Área</b>Medida do imóvel</div>
        </div>
      </div>
      <p class="apoio andamentoFamilia" role="status"><span class="spin" aria-hidden="true"></span>Lendo a Matrícula</p>
      <p class="apoio">Exemplo de leitura. Os dados do seu documento aparecem ao terminar.</p>
    </section>`;

  window.pedidoLeituraMatriculaEstudio = custo => `
          <button class="odBotao principal grande pedirLeitura" type="button" aria-expanded="false">Ler a Matrícula, ${custo}</button>
          <section class="notaResultado confirmarLeitura" hidden>
            <h4>Confirmar Leitura</h4>
            <p>A leitura usa IA. Se falhar, o valor volta ao saldo.</p>
            <button type="button" data-cancelar>Cancelar</button>
            <button type="button" data-confirmar>Confirmar</button>
          </section>
  `;

  class Matricula extends ResultadoFamilia {
    static molde = `<sc-if value="{{lendo}}">${lendoMatricula}</sc-if>
      <sc-if value="{{entregue}}"><div class="resultadoFamilia resultadoMatricula">
        ${cabecalho("home", desenho("matricula"))}
        <div class="folhaMatricula">
          <a class="miniaturaMatricula" aria-label="Ver PDF da Matrícula" target="_blank" rel="noopener">${icon("doc")}</a>
          <dl class="camposFonte">
            ${campo(numeroRegistro + "Matrícula", "matricula")}${dado("Área", "area", "expandir")}${dado("Cidade", "cidade", "pin")}
          </dl>
        </div>
        <sc-if value="{{donos.length}}"><section class="cartaoResultado donosMatricula">
          <header><span class="iconeResultado">${icon("pessoa")}</span><h4>{{titulares}}</h4></header>
          <sc-for list="{{donos}}" as="p">
            <div class="linhaFonte"><span class="odAvatar iniciaisMatricula" data-avatar="PF" aria-hidden="true">{{p.iniciais}}</span>
              <div><b>{{p.nome}}</b></div><sc-if value="{{p.fracao}}"><span class="fracaoMatricula">{{p.fracao}}</span></sc-if>
            </div>
          </sc-for>
        </section></sc-if>
        <sc-for list="{{onus}}" as="o">
          <section class="cartaoResultado onusMatricula">
            <header><span class="iconeResultado">${alertaOnus}</span><h4>{{o.rotulo}}</h4>
              <sc-if value="{{o.ato}}"><b>{{o.ato}}</b></sc-if>
            </header>
            <sc-if value="{{o.campos}}"><dl class="camposFonte">${dado("Valor", "o.valor", "wallet")}${dado("Desde", "o.desde", "calendar")}</dl></sc-if>
            <p class="apoio">{{o.explicacao}}</p>
          </section>
        </sc-for>
        <sc-if value="{{pronta}}"><a class="odBotao principal grande explicada">Ver Matrícula Explicada</a></sc-if>
        <sc-if value="{{falhou}}"><p class="notaResultado aviso" role="status">Não foi possível ler este documento. O valor voltou para o saldo.</p></sc-if>
        <sc-if value="{{custo}}">
          ${window.pedidoLeituraMatriculaEstudio("{{custo}}")}
        </sc-if>
      </div></sc-if>
      <p class="apoio erroLeitura" role="alert" hidden></p>`;
    valores() {
      const m = this.dados.detalhe.matricula;
      const lendo = ["pendente", "processando"].includes(m.status);
      const donos = m.donos.map(p => ({
        ...p, nome: nomeEstudio(p.nome, p.documento || p.tipo_pessoa), iniciais: identidadeEstudio.iniciais(p.nome, identidadeEstudio.tipo(p.tipo_pessoa, p.documento) || "PF"),
      }));
      const onus = m.onus.map(o => ({
        ...o, campos: o.valor || o.desde, rotulo: tituloEstudio(o.tipo) + " em Aberto",
      }));
      return {
        ...m, titulo: "Matrícula Chegou", apoio: [m.cartorio, m.data].filter(Boolean).join(", "), sucesso: true,
        entregue: !lendo, lendo, pronta: m.status === "concluida", custo: m.preco === 0 ? "Na Cota" : dinheiro(m.preco),
        falhou: ["falhou", "ilegivel"].includes(m.status), donos, titulares: m.donas ? "Donas" : "Donos", onus,
      };
    }
    aoMontar(el) {
      const m = this.dados.detalhe.matricula;
      const capa = el.querySelector(".miniaturaMatricula");
      // A Prévia do catálogo é exemplo: nada de pedir a miniatura de um PDF que não existe.
      if (!capa || this.dados.previa) return;
      const link = el.querySelector(".explicada");
      if (link) link.href = "#matricula/" + Number(m.resultado_id);
      capa.href = m.pdf + "?preview=1";
      const img = new Image();
      img.alt = "";
      img.onload = () => capa.replaceChildren(img);
      img.src = m.pdf + "?miniatura=1";
    }
  }

  const medida = n => Number(n).toLocaleString("pt-BR", { maximumFractionDigits: 4 });
  function hectares(area) {
    if (area == null || area === "") return "";
    if (typeof area === "number") return medida(area) + " ha";
    const texto = String(area).trim();
    if (/^[\d.]+,\d+$/.test(texto)) return medida(texto.replaceAll(".", "").replace(",", ".")) + " ha";
    return /^\d+(\.\d+)?$/.test(texto) ? medida(texto) + " ha" : texto;
  }

  // Desenho ilustrativo exclusivo da espera. O resultado usa só o GeoJSON do CAR.
  const cantos = [[64, 70], [140, 40], [226, 54], [300, 40], [352, 98], [330, 168], [250, 196], [160, 186], [92, 200], [58, 140]];
  const mapaEspera = `<div class="mapaRural varreduraRural" aria-hidden="true">
    <svg viewBox="0 0 406 226" fill="none">
      <path class="rioRural" d="M-80 131 Q-18 106 57 120 T221 116 T350 105 T490 154"/>
      <path class="desenhoRural" pathLength="100" d="M${cantos.join(" ")}Z"/>
      ${cantos.map(([x, y]) => `<circle cx="${x}" cy="${y}" r="4.5"/>`).join("")}
    </svg>
    <span class="legendaMapa">Ilustração</span>
  </div>`;

  class PesquisandoRural extends Processando {
    static molde = `${mapaEspera}
      <dl class="medidasRurais" aria-hidden="true">
        <div><dt>Área</dt><dd data-area></dd></div>
        <div><dt>Vértices</dt><dd data-vertices></dd></div>
      </dl>
      <div class="selosRurais" role="status">
        <sc-for list="{{selos}}" as="s"><span class="seloRural {{s.tom}}">{{s.rotulo}}</span></sc-for>
      </div>
      <p class="apoio">{{mensagem}}</p>`;
    valores() {
      const selos = this.dados.fontes.map(f => {
        const nome = f.nome;
        const fila = f.estado === "aguardando_retorno" || f.texto === "Na Fila";
        const falha = f.tom === "aviso" && !fila;
        const texto = fila ? "Na Fila" : falha ? f.texto : f.respondida ? "Respondeu" : "Consultando";
        const tom = fila || falha ? "aviso" : f.respondida ? "ok" : "";
        return { rotulo: nome + " " + texto, tom };
      });
      return { selos, mensagem: this.dados.mensagem };
    }
    aoMontar(el) {
      const area = el.querySelector("[data-area]");
      const vertices = el.querySelector("[data-vertices]");
      const reduzir = matchMedia("(prefers-reduced-motion: reduce)");
      const cantos = el.querySelectorAll(".varreduraRural circle");
      let anterior;
      const inicio = performance.now();
      const contar = agora => {
        if (!el.isConnected) return;
        const tempo = reduzir.matches ? 6000 : (agora - inicio) % 7600;
        const n = Math.min(10, Math.max(0, 1 + Math.floor((tempo - 600) / 430)));
        if (!reduzir.matches) this.frame = requestAnimationFrame(contar);
        if (anterior === n) return;
        anterior = n;
        cantos.forEach((c, i) => c.classList.toggle("marcado", i < n));
        const imovel = this.dados.detalhe?.rural?.imoveis[0];
        const geo = imovel?.geometria;
        const anel = geo?.type === "Polygon" ? geo.coordinates : geo?.coordinates.flat();
        vertices.textContent = anel ? anel.reduce((soma, a) => soma + a.length - 1, 0) : imovel ? "Não informados" : n;
        area.textContent = hectares(imovel?.area) || (imovel ? "Não informada" : hectares(Math.round(243 * n / 10) / 10));
      };
      this.contar = () => { anterior = null; cancelAnimationFrame(this.frame); this.frame = requestAnimationFrame(contar); };
      this.contar();
    }
    recebe(dados) {
      super.recebe(dados);
      this.contar();
    }
  }

  const folhaRural = icon("folha");

  // Projeção local com a mesma escala nos dois eixos. Os anéis internos ficam
  // vazados (evenodd), inclusive quando o CAR traz mais de um polígono.
  function contorno(geo) {
    if (!geo) return "";
    const aneis = geo.type === "Polygon" ? geo.coordinates : geo.coordinates.flat();
    const pontos = aneis.flat();
    const xs = pontos.map(p => p[0]), ys = pontos.map(p => p[1]);
    const oeste = Math.min(...xs), leste = Math.max(...xs);
    const sul = Math.min(...ys), norte = Math.max(...ys);
    if (!(leste > oeste && norte > sul)) return "";
    const centro = (sul + norte) / 2;
    const cos = Math.cos(centro * Math.PI / 180);
    const escala = Math.min(300 / ((leste - oeste) * cos), 100 / (norte - sul));
    return aneis.map(anel => "M" + anel.map(([x, y]) => [
      (200 + (x - (oeste + leste) / 2) * cos * escala).toFixed(2),
      (65 - (y - centro) * escala).toFixed(2),
    ].join(",")).join(" ") + "Z").join(" ");
  }

  const seloCadastro = (rotulo, chave, simbolo) => `<sc-if value="{{${chave}}}">
      <div><dt>${icon(simbolo)}${rotulo}</dt><dd><span class="seloRural {{${chave}.tom}}">{{${chave}.texto}}</span></dd></div>
    </sc-if>`;
  const situacaoRural = texto => texto && ({
    texto, tom: /^(ativ[ao]|certificad[ao]|regular|quitado|emitido|confirmado)$/i.test(texto) ? "ok" : "aviso",
  });

  class Rural extends ResultadoFamilia {
    static molde = `<div class="resultadoFamilia resultadoRural">
      ${cabecalho("rural", desenho("rural"))}
      <sc-if value="{{listar}}">
        <section class="cartaoResultado parcelasRurais">
          <sc-for list="{{imoveis}}" as="item">
            <button type="button" class="linhaFonte" data-parcela="{{$i}}">
              <span class="iconeResultado">${icon("rural")}</span>
              <span><b>{{item.nome}}</b><span class="apoio">{{item.area}}</span></span>${icon("arrow")}
            </button>
          </sc-for>
        </section>
      </sc-if>
      <sc-if value="{{voltar}}"><button type="button" class="odLink acaoFicha listaParcelas">${icon("back")}Ver Todas as Parcelas</button></sc-if>
      <sc-if value="{{mapa}}">
        <div class="mapaRural contornoCar">
          <svg viewBox="0 0 400 130" role="img" aria-label="Contorno do imóvel no CAR"><path fill-rule="evenodd"/></svg>
          <sc-if value="{{area}}"><span class="legendaMapa">{{area}}</span></sc-if>
        </div>
      </sc-if>
      <sc-if value="{{campos}}">
        <section class="cartaoResultado dadosRurais">
          <header><span class="iconeResultado">${folhaRural}</span><h4>Dados do Imóvel</h4></header>
          <dl class="camposFonte">
            ${dado("Município", "municipio", "pin")}${dado("Área", "area", "expandir")}
            ${seloCadastro("CAR", "car", "doc")}${seloCadastro("SIGEF", "sigef", "pin")}
            ${seloCadastro("CAFIR", "cafir", "doc")}${seloCadastro("Registro", "registro", "registro")}
          </dl>
        </section>
      </sc-if>
      <sc-if value="{{fila}}">
        <section class="cartaoResultado linhaFonte cartaoCcir" role="status">
          <span class="iconeResultado aviso">${icon("clock")}</span>
          <div><h4>CCIR</h4><p class="apoio">Entra aqui quando chegar</p></div><span class="seloRural aviso">Na Fila</span>
        </section>
      </sc-if>
      <sc-if value="{{ccir}}">
        <section class="cartaoResultado cartaoCcir">
          <header><span class="iconeResultado">${icon("certificate")}</span><h4>CCIR</h4>
            <sc-if value="{{situacao}}"><span class="seloRural {{situacao.tom}}">{{situacao.texto}}</span></sc-if>
          </header>
          <dl class="camposFonte">
            ${dado("Número", "ccir.numero", "doc")}${dado("Sede", "ccir.sede", "pin")}
            ${dado("Pagamento", "ccir.pagamento", "wallet")}
          </dl>
        </section>
      </sc-if>
      <sc-if value="{{semSobreposicao}}">
        <section class="cartaoResultado linhaFonte semSobreposicao">
          <span class="iconeResultado ok">${icon("check")}</span>
          <div><h4>Sem Sobreposição</h4><p class="apoio">O CAR informou zero nas quatro áreas verificadas.</p></div>
        </section>
      </sc-if>
      <sc-if value="{{mais}}"><p class="apoio">O SIGEF tem mais parcelas. Esta consulta trouxe parte da lista.</p></sc-if>
      <sc-if value="{{codigo}}"><button type="button" class="odBotao grande" data-pedir-parcela="{{codigo}}">${icon("consultar")}Consultar Detalhes no SIGEF</button></sc-if>
      <sc-for list="{{avisos}}" as="a"><p class="notaResultado aviso">{{a.nome}}, {{a.texto}}</p></sc-for>
    </div>`;
    valores() {
      const rural = this.dados.detalhe?.rural;
      const imoveis = (rural?.imoveis || []).map((i, n) => ({
        ...i, nome: tituloEstudio(i.nome) || (i.sigef ? "Parcela " + (n + 1) : "Imóvel Rural"), area: hectares(i.area),
      }));
      const varias = imoveis.length > 1;
      const listar = varias && this.state.indice == null;
      const i = listar ? {} : imoveis[this.state.indice ?? 0] || {};
      const municipio = [i.municipio, i.uf].filter(Boolean).join("/");
      const titulares = (i.titulares || []).filter(Boolean).map(t => tituloEstudio(t));
      const fila = this.dados.fontes.some(f => mesmaFonte(f, "sncr_ccir") && f.estado === "aguardando_retorno");
      const avisos = this.dados.fontes.filter(f => (f.tom === "aviso" || f.texto === "Nada Consta") &&
        !(fila && mesmaFonte(f, "sncr_ccir"))).map(f => ({ nome: f.nome, texto: f.texto }));
      this.contorno = contorno(i.geometria);
      return {
        imoveis, listar, voltar: varias && !listar, mais: listar && rural.mais_paginas, mapa: this.contorno,
        sucesso: !!imoveis.length, titulo: listar ? imoveis.length + " Parcelas" : i.nome || "Imóvel Rural",
        apoio: titulares.length ? "Em Nome de " + new Intl.ListFormat("pt-BR").format(titulares) : "",
        campos: municipio || i.area || i.car || i.sigef || i.cafir || i.registro,
        municipio, area: i.area, car: situacaoRural(i.car), sigef: situacaoRural(i.sigef),
        cafir: situacaoRural(i.cafir), registro: situacaoRural(i.registro),
        ccir: fila ? null : i.ccir, situacao: situacaoRural(i.ccir?.situacao), fila, avisos,
        semSobreposicao: i.sem_sobreposicao, codigo: !i.detalhada && i.codigo,
      };
    }
    recebe(dados) {
      super.recebe(dados);
      this.desenhar();
    }
    aoMontar(el) {
      this.desenhar = () => el.querySelector(".contornoCar path")?.setAttribute("d", this.contorno);
      this.desenhar();
      el.onclick = e => {
        const abrir = e.target.closest("[data-parcela]");
        const voltar = e.target.closest(".listaParcelas");
        if (!abrir && !voltar) return;
        const anterior = this.state.indice;
        this.setState({ indice: abrir ? Number(abrir.dataset.parcela) : null });
        this.desenhar();
        el.querySelector(abrir ? ".listaParcelas" : `[data-parcela="${anterior}"]`)?.focus();
      };
    }
  }

  const mostrador = (estado, atributos) => `<svg class="mostrador ${estado}" viewBox="20 20 220 126" aria-hidden="true">
    <path d="M30 132A100 100 0 0 1 78 46.6"/>
    <path d="M85 42.7A100 100 0 0 1 175 42.7"/>
    <path d="M182 46.6A100 100 0 0 1 230 132"/>
    <g class="agulha" ${atributos}>
      <line x1="130" y1="132" x2="130" y2="57" stroke-linecap="round"/>
      <circle cx="130" cy="132" r="9"/>
    </g>
  </svg>`;
  // Escala de 0 a 1.000 presumida, ainda sem confirmação do provedor.
  const MAXIMO_SCORE = 1000;
  const anguloScore = (valor, minimo = 0, maximo = MAXIMO_SCORE) =>
    Math.max(0, Math.min(1, (valor - minimo) / (maximo - minimo))) * 180 - 90;
  const regua = `<div class="reguaRenda {{estadoRenda}}" aria-hidden="true">
    <sc-for list="{{classes}}" as="c"><span class="{{c.ativa}}">{{c.letra}}</span></sc-for>
    <sc-if value="{{cursor}}"><i class="cursorRenda"></i></sc-if>
  </div>`;
  const situacoes = `<sc-for list="{{situacoes}}" as="s">
    <article class="situacaoCredito {{s.tom}}">
      <span class="marcaFonte" data-orgao="{{s.fonte}}">
        <sc-if value="{{s.cpf}}">${icon("identidade")}</sc-if>
        <sc-if value="{{s.obito}}">${icon("pulso")}</sc-if>
      </span>
      <div><h4>{{s.rotulo}}</h4>
        <sc-if value="{{s.data}}"><span class="seloData">${icon("calendar")}{{s.data}}</span></sc-if>
        <sc-if value="{{s.falecimento}}"><p class="apoio">Data do Óbito</p><b>{{s.falecimento}}</b></sc-if>
      </div>
      <span class="seloCredito">{{s.valor}}</span>
    </article>
  </sc-for>`;
  const fontesScore = ["credito_score_pf", "credito_score_pj", "serasa"];
  function dadosCredito(dados) {
    const credito = dados.detalhe?.credito;
    const noLote = chave => dados.fontes.some(f => mesmaFonte(f, chave));
    const lido = (item, fontes = []) => item && (dados.final || (item.fonte ? recebeu(dados, item.fonte) : fontes.some(f => recebeu(dados, f)))) ? item : null;
    const score = lido(credito?.score, fontesScore), renda = lido(credito?.renda), negativacoes = lido(credito?.negativacoes, fontesScore);
    const cpf = lido(credito?.cpf_situacao), obito = lido(credito?.obito);
    const vazios = vazias(dados, [...fontesScore, "renda_presumida"]).filter(item => lido(item));
    const semScore = vazios.find(v => fontesScore.includes(v.fonte));
    const semRenda = vazios.find(v => v.fonte === "renda_presumida");
    const aguardando = !dados.final && !dados.fontes.some(f => f.chave);
    const buscaRenda = !dados.final && !renda && !semRenda && (aguardando ? dados.fontes.some(f => /renda/i.test(f.nome)) : noLote("renda_presumida"));

    const grupo = /^([A-E])\d*$/i.exec(renda?.classe)?.[1].toUpperCase();
    const classes = [..."EDCBA"].map(letra => ({ letra, ativa: grupo === letra ? "selecionada" : "" }));
    const situacoes = [];
    const regular = /^regular$/i.test(cpf?.situacao);
    if (cpf || (!dados.final && noLote("cadastro_pf"))) situacoes.push({
      cpf: true, fonte: "cadastro_pf", rotulo: "Situação do CPF", data: dados.final && dataDaConsulta(cpf?.data),
      valor: regular ? "Regular" : cpf?.situacao || "Aguardando", tom: regular ? "regular" : "",
    });
    if (obito || (!dados.final && noLote("obito"))) situacoes.push({
      obito: true, fonte: "obito", rotulo: "Registro de Óbito", data: dados.final && dataDaConsulta(obito?.data),
      valor: !obito ? "Aguardando" : obito.consta ? "Com Registro" : "Sem Registro",
      tom: !obito ? "" : obito.consta ? "consta" : "regular", falecimento: obito?.consta && obito.data_obito,
    });
    const apoio = regular && obito?.consta === false
      ? (/^viv[ao]$/i.test(obito.situacao) ? "Viva e com CPF Regular" : "CPF Regular e sem Registro de Óbito") : "";
    return {
      score, renda, negativacoes, situacoes, apoio, semScore, semRenda, buscaRenda,
      temRenda: !!(renda || semRenda || buscaRenda),
      angulo: score ? anguloScore(score.valor) : -90,
      classes, cursor: buscaRenda || !!grupo, estadoRenda: buscaRenda ? "buscando" : grupo ? "classe" + grupo : "",
      andamento: fonteEmCurso(dados),
    };
  }

  function apontarScore(el, angulo) {
    const ponteiro = el.querySelector(".agulha[data-angulo]");
    if (ponteiro) ponteiro.style.setProperty("--angulo", (angulo ?? Number(ponteiro.dataset.angulo)) + "deg");
  }
  // As bases alimentam o medidor. Tudo reage à resposta real: quem consulta agora manda azul,
  // quem achou manda âmbar, quem não achou manda verde, e o ponteiro só para quando chega um score.
  // Um quadro só move fluxo, ponteiro e total. Nada depende de sorteio por quadro, então não treme.
  function cenaCredito(lugar) {
    lugar.innerHTML = `<section class="cenaCredito" aria-hidden="true"><canvas></canvas>
      <ul class="cenaBases"></ul>
      <div class="cenaMedidor">${mostrador("buscando", 'data-angulo="-90"')}</div>
      <p class="cenaConta"><b></b><small></small></p></section>
      <div class="creditoLinhas"></div><p class="apoio">Pode fechar. O resultado fica salvo.</p>`;
    const cena = lugar.querySelector(".cenaCredito"), tela = cena.querySelector("canvas"), linhas = lugar.querySelector(".creditoLinhas");
    const caixa = cena.querySelector(".cenaMedidor"), medidor = caixa.querySelector(".mostrador"), agulha = medidor.querySelector(".agulha");
    const numero = cena.querySelector(".cenaConta b"), pincel = tela.getContext("2d");
    const parado = matchMedia("(prefers-reduced-motion: reduce)");
    const CONTA = 22, estados = new Map(), rajadas = [], ondas = [];
    const respondeu = estado => ["consta", "nada", "recebida"].includes(estado);
    const fluxos = new Map(), novoFluxo = () => ({ forca: 0, cor: null, gotas: Array.from({ length: CONTA }, (_, i) => ({
      fase: (i + Math.random() * .7) / CONTA, desvio: (Math.random() - .5) * 16, raio: 1.2 + Math.random() * 1.5 })) });
    let quadro = 0, antes = 0, relogio = 0, esperas = 0, caminhos = [], medida = "", cores;
    let angulo = -90, giro = 0, alvo = null, total = 0, totalAlvo = 0;

    const rgb = cor => {
      pincel.fillStyle = cor;
      return pincel.fillStyle.match(/[\da-f]{2}/gi).map(h => parseInt(h, 16));
    };
    function medir() {
      const largura = cena.clientWidth, altura = cena.clientHeight;
      if (!largura) return false;
      const agora = largura + "x" + altura + document.body.className;
      if (agora === medida) return true;
      medida = agora;
      const densidade = Math.min(2, devicePixelRatio || 1);
      tela.width = largura * densidade;
      tela.height = altura * densidade;
      pincel.setTransform(densidade, 0, 0, densidade, 0, 0);
      const estilo = getComputedStyle(cena), cor = nome => rgb(estilo.getPropertyValue(nome).trim());
      const azul = cor("--blue"), neutra = cor("--ponto-cena");
      cores = { espera: neutra, falha: neutra, consultando: azul, recebida: azul, consta: cor("--ambar"), nada: cor("--ok") };
      const x0 = caixa.offsetLeft + caixa.offsetWidth / 2, y0 = caixa.offsetTop + caixa.offsetHeight * .1;
      caminhos = [...cena.querySelectorAll("li")].map(li => {
        const x = li.offsetLeft + li.offsetWidth / 2, y = li.offsetTop + li.offsetHeight + 5, fim = x0 + (x - x0) * .12;
        return { chave: li.dataset.base, x, y, fim, y0, meio: y + (y0 - y) * .55 };
      });
      return true;
    }
    // Curva que desce da base e entra por cima do medidor. O desvio some nas pontas.
    function ponto(c, t, desvio = 0) {
      const u = 1 - t, a = u * u * u, b = 3 * u * u * t, d = 3 * u * t * t, e = t * t * t;
      return [(a + b) * c.x + (d + e) * c.fim + desvio * Math.sin(t * Math.PI), a * c.y + (b + d) * c.meio + e * c.y0];
    }
    const tinta = (cor, alfa) => `rgba(${cor[0] | 0},${cor[1] | 0},${cor[2] | 0},${alfa})`;
    function gota(c, t, { desvio, raio }, cor, alfa) {
      const visivel = alfa * Math.min(1, t * 7, (1 - t) * 6);
      if (visivel < .02) return;
      const [x, y] = ponto(c, t, desvio), [xa, ya] = ponto(c, Math.max(0, t - .055), desvio);
      const rastro = pincel.createLinearGradient(xa, ya, x, y);
      rastro.addColorStop(0, tinta(cor, 0));
      rastro.addColorStop(1, tinta(cor, visivel * .7));
      pincel.strokeStyle = rastro;
      pincel.lineWidth = raio * 1.5;
      pincel.beginPath();
      pincel.moveTo(xa, ya);
      pincel.lineTo(x, y);
      pincel.stroke();
      pincel.fillStyle = tinta(cor, visivel);
      pincel.beginPath();
      pincel.arc(x, y, raio, 0, 7);
      pincel.fill();
    }
    function pintar(agora) {
      quadro = 0;
      if (!cena.isConnected || !medir()) {
        // A gaveta pode montar a tela antes de abrir. Fora dela o quadro para; a próxima resposta o religa.
        if (++esperas < 240) quadro = requestAnimationFrame(pintar);
        return;
      }
      esperas = 0;
      const delta = parado.matches ? 9 : Math.min(.04, (agora - antes) / 1000 || 0);
      antes = agora;
      relogio += parado.matches ? 0 : delta;
      const rumo = passo => 1 - Math.exp(-delta * passo);
      pincel.clearRect(0, 0, cena.clientWidth, cena.clientHeight);
      pincel.lineCap = "round";
      for (const c of caminhos) {
        const estado = estados.get(c.chave), fluxo = fluxos.get(c.chave), cor = cores[estado] || cores.espera;
        fluxo.cor = fluxo.cor ? fluxo.cor.map((v, i) => v + (cor[i] - v) * rumo(4)) : [...cor];
        fluxo.forca += ((estado === "consultando" ? 1 : respondeu(estado) ? .32 : 0) - fluxo.forca) * rumo(3);
        pincel.strokeStyle = tinta(fluxo.cor, respondeu(estado) ? .5 : .32);
        pincel.lineWidth = 1.5;
        pincel.beginPath();
        pincel.moveTo(c.x, c.y);
        pincel.bezierCurveTo(c.x, c.meio, c.fim, c.meio, c.fim, c.y0);
        pincel.stroke();
        if (parado.matches) continue;
        for (const g of fluxo.gotas) gota(c, (g.fase + relogio * .42) % 1, g, fluxo.cor, fluxo.forca);
      }
      for (let i = rajadas.length - 1; i >= 0; i--) {
        const r = rajadas[i];
        r.t += delta * r.passo;
        if (r.t >= 1) rajadas.splice(i, 1);
        else if (r.t > 0) gota(caminhos.find(c => c.chave === r.chave), r.t * r.t * (3 - 2 * r.t), r, cores[r.estado], 1);
      }
      const cx = caixa.offsetLeft + caixa.offsetWidth / 2, cy = caixa.offsetTop + caixa.offsetHeight * .89;
      for (let i = ondas.length - 1; i >= 0; i--) {
        const o = ondas[i];
        o.t += delta / 1.1;
        if (o.t >= 1) { ondas.splice(i, 1); continue; }
        if (o.t < 0) continue;
        const abre = 1 - (1 - o.t) ** 3;
        pincel.strokeStyle = tinta(cores[o.estado], (1 - o.t) * .55);
        pincel.lineWidth = 3 * (1 - o.t) + .5;
        pincel.beginPath();
        pincel.arc(cx, cy, caixa.offsetWidth * (.5 + abre * .55), Math.PI, 0);
        pincel.stroke();
      }
      // Ponteiro com mola: procura num vaivém macio e assenta no score.
      const destino = alvo ?? Math.sin(relogio * 1.5) * 52 + Math.sin(relogio * .67 + 1) * 24;
      if (parado.matches) angulo = alvo ?? -90;
      else for (let n = 0; n < 4; n++) {
        giro += ((destino - angulo) * 46 - giro * 8.5) * delta / 4;
        angulo = Math.max(-92, Math.min(92, angulo + giro * delta / 4));
      }
      agulha.style.transform = `rotate(${angulo.toFixed(2)}deg)`;
      if (total !== totalAlvo) {
        total += (totalAlvo - total) * rumo(4.5);
        if (Math.abs(totalAlvo - total) < 1 || parado.matches) total = totalAlvo;
        numero.textContent = reaisCredito(Math.round(total));
      }
      if (!parado.matches) quadro = requestAnimationFrame(pintar);
    }
    return {
      recebe(novas, valor) {
        const placas = cena.querySelector(".cenaBases");
        for (const { chave } of novas) if (!fluxos.has(chave)) {
          fluxos.set(chave, novoFluxo());
          placas.insertAdjacentHTML("beforeend", `<li data-base="${chave}">${basesCreditoEstudio.logo(chave)}<i></i></li>`);
          medida = "";
        }
        const posicoes = new Map([...linhas.children].map(l => [l.dataset.chave, l.offsetTop]));
        for (const [i, b] of novas.entries()) {
          const antiga = estados.get(b.chave), item = cena.querySelector('[data-base="' + b.chave + '"]');
          let linha = linhas.querySelector('[data-chave="' + b.chave + '"]');
          if (!linha) {
            linha = document.createElement("div");
            linha.dataset.chave = b.chave;
          }
          // Só a linha que mudou é refeita, para o giro das outras não recomeçar.
          if (linha.conteudo !== b.html) linha.innerHTML = linha.conteudo = b.html;
          if (linhas.children[i] !== linha) linhas.insertBefore(linha, linhas.children[i] || null);
          if (antiga === b.estado) continue;
          estados.set(b.chave, b.estado);
          linha.dataset.estado = b.estado;
          if (!item) continue;
          item.dataset.estado = b.estado;
          item.querySelector("i").innerHTML = ["nada", "recebida"].includes(b.estado) ? icon("check") : ["consta", "falha"].includes(b.estado) ? icon("alerta") : "";
          if (!antiga || parado.matches) continue;
          for (const parte of linha.querySelectorAll("small, .odSelo, .creditoGirando"))
            parte.animate([{ opacity: 0, transform: "translateY(7px)" }, { opacity: 1, transform: "none" }], { duration: 420, easing: "cubic-bezier(.2,.8,.2,1)" });
          if (!respondeu(b.estado)) continue;
          for (let n = 0; n < 60; n++) rajadas.push({ chave: b.chave, estado: b.estado, t: -n / 75, passo: .95,
            desvio: (Math.random() - .5) * 26, raio: 1.4 + Math.random() * 1.8 });
          for (const atraso of [.8, 1.05]) ondas.push({ estado: b.estado, t: -atraso });
        }
        if (!parado.matches) for (const l of linhas.children) {
          const desceu = posicoes.get(l.dataset.chave) - l.offsetTop;
          if (desceu) l.animate([{ transform: `translateY(${desceu}px)` }, { transform: "none" }], { duration: 480, easing: "cubic-bezier(.2,.8,.2,1)" });
        }
        const score = novas.findLast(b => b.score)?.score;
        if (score) {
          medidor.classList.replace("buscando", "comFaixa");
          alvo = anguloScore(score.valor, score.escala?.minimo ?? 0, score.escala?.maximo ?? MAXIMO_SCORE);
        }
        const respondidas = novas.filter(b => respondeu(b.estado)).length;
        totalAlvo = centavosCredito(valor) || 0;
        const uma = novas.length === 1, nome = uma && basesCreditoEstudio.nomes[novas[0].chave];
        cena.querySelector(".cenaConta small").textContent = !novas.length ? "Chamando as Bases"
          : uma ? totalAlvo ? "Total na " + nome : nome
          : totalAlvo ? "Até Agora, " + respondidas + " de " + novas.length + " Bases" : "Bases Responderam";
        if (!totalAlvo) numero.textContent = novas.length > 1 ? respondidas + " de " + novas.length
          : { nada: "Nada Consta", consta: "Consta", recebida: "Resposta Recebida", falha: "Sem Resposta" }[novas[0]?.estado] || "Consultando";
        esperas = 0;
        quadro ||= requestAnimationFrame(pintar);
      },
    };
  }

  class BuscandoCredito extends Processando {
    static molde = `<div class="buscaCredito">
      <div data-bases-andamento data-manter hidden></div><div class="creditoAndamentoAvulso">
      <sc-if value="{{temRenda}}"><section class="buscaRenda">
        <div><h4>${icon("wallet")}Renda Presumida</h4>
          <sc-if value="{{buscaRenda}}"><b>Calculando</b></sc-if>
          <sc-if value="{{renda.faixa}}"><b>{{renda.faixa}}</b></sc-if>
          <sc-if value="{{semRenda}}"><span class="apoio">Resposta Recebida</span></sc-if>
        </div>${regua}
      </section></sc-if>
      ${situacoes}
      <sc-if value="{{semCena}}">${andamento}</sc-if></div>
    </div>`;
    // Toda consulta que passa por uma base de crédito usa a cena, com uma ou várias. Renda e CPF vêm embaixo.
    // Antes da primeira resposta só há o nome das fontes, e a cena já entra procurando.
    comCena() {
      const { fontes } = this.dados;
      return fontes.some(f => f.chave) ? fontes.some(f => basesCreditoEstudio.base(f.chave))
        : fontes.some(f => /score|serasa|boa vista|quod|protesto/i.test(f.nome));
    }
    valores() { return { ...dadosCredito(this.dados), semCena: !this.comCena() }; }
    pintarBases() {
      const lugar = this.el.querySelector("[data-bases-andamento]");
      lugar.hidden = !this.comCena();
      if (lugar.hidden) return;
      const fontes = this.dados.fontes.filter(f => basesCreditoEstudio.base(f.chave));
      const reunido = this.dados.detalhe?.credito_reunido;
      const lidas = new Map(reunido?.bases?.map(b => [b.chave, b]) || []);
      const avulso = fontes.filter(f => basesCreditoEstudio.score(f.chave)).length === 1 ? dadosCredito(this.dados).score : null;
      const bases = fontes.map(f => {
        const chave = basesCreditoEstudio.base(f.chave), lida = lidas.get(chave);
        // Como no resultado avulso, a escala que o bureau manda ainda não vale: o ponteiro não pula na troca.
        const score = lida?.score || (basesCreditoEstudio.score(f.chave) && avulso ? { valor: avulso.valor } : null);
        const n = lida?.quantidade ?? (chave === "protestos" ? reunido?.protestos?.quantidade : null) ?? f.quantidade;
        const estado = f.respondida ? n > 0 ? "consta" : n === 0 ? "nada" : "recebida"
          : f.ativa ? "consultando" : f.tom === "aviso" ? "falha" : "espera";
        const lido = f.respondida && [Number.isInteger(n) && (n === 0 ? "Nenhum Registro" : porExtenso(n, chave === "protestos" ? "Protesto" : "Registro")),
          score && "Score " + score.valor].filter(Boolean).join(", ");
        const texto = lido || (f.ativa ? "Consultando Agora" : f.texto);
        const selo = ["consta", "nada"].includes(estado) ? seloValor(n > 0 ? "at" : "ok", n > 0 ? "Consta" : "Nada Consta")
          : f.ativa ? '<span class="spin creditoGirando" aria-hidden="true"></span>' : "";
        return { chave, estado, score, html: filaBaseCredito(chave, basesCreditoEstudio.nomes[chave], texto, selo) };
      });
      this.cena ||= cenaCredito(lugar);
      this.cena.recebe(bases, reunido?.total);
    }
    aoMontar(el) {
      this.el = el;
      this.pintarBases();
      apontarScore(el);
    }
    recebe(dados) {
      super.recebe(dados);
      this.pintarBases();
      apontarScore(this.el);
    }
  }

  const escCredito = valor => String(valor ?? "").replace(/[&<>"]/g, c => `&#${c.charCodeAt(0)};`);
  const dataCredito = valor => /^\d{2}\/\d{2}\/\d{4}/.exec(valor)?.[0] ||
    (/^\d{4}-\d{2}-\d{2}$/.test(valor) ? valor.split("-").reverse().join("/") : dataDaConsulta(valor));
  const centavosCredito = valor => Number.isFinite(valor) ? Math.round(valor * 100) : null;
  const reaisCredito = centavos => centavos == null ? "Não Informado" : moedaEstudio.formatarCentavos(centavos);
  const marcasCredito = bases => (bases || []).map(base => basesCreditoEstudio.logo(base, true)).join("");
  const filaBaseCredito = (chave, nome, apoio, valor = "") => `<div class="creditoLinhaBase">
    ${basesCreditoEstudio.logo(chave)}<span><b>${escCredito(nome)}</b><small>${escCredito(apoio)}</small></span>${valor}
  </div>`;

  const creditoCredor = {
    singular: "Credor", plural: "Credores", data: "debito", desde: "Débito em",
    campos: [["debito", "Débito em"], ["inclusao", "Incluído em"], ["base", "Base"], ["uf", "Estado"]],
  };
  const dividaCredor = {
    singular: "Credor", plural: "Credores", data: "desde", desde: "Desde", omitirVazios: true,
    campos: [["pendencias", "Pendências"], ["regularizar", "Onde Regularizar"], ["desde", "Desde"], ["origem", "Origem"], ["cidade", "Cidade"], ["uf", "Estado"]],
  };
  const dividaCartorio = { ...dividaCredor, singular: "Cartório", plural: "Cartórios" };

  // O que é cada fonte de dívida e como contar o que ela traz.
  const fontesDivida = {
    protestos: { explica: "Dívidas levadas a cartório", um: "Protesto", varios: "Protestos" },
    pgfn_devedores: { explica: "Cobradas pela Fazenda Nacional", um: "Débito", varios: "Débitos", porOrigem: true },
    pge_sp_divida_ativa: { explica: "Cobradas pelo Estado de São Paulo", um: "Débito", varios: "Débitos", porOrigem: true },
    cadin_nacional: { explica: "Pendências com órgãos federais" },
    pref_sp_cadin: { titulo: "CADIN da Prefeitura de SP", explica: "Pendências com o município" },
    sefaz_mg_cadin: { explica: "Pendências com o Estado de Minas Gerais" },
  };

  // A União e o Estado são o próprio credor: o que distingue cada débito é o tributo, sem o prefixo da receita.
  const tributo = d => d.origem?.trim().replace(/^(?:R\.? ?D\.? ?Ativa|Receita da d[ií]vida ativa)\s*[-:]\s*/i, "");
  const reaisOuNada = d => Number.isFinite(d.valor) ? reaisCredito(centavosCredito(d.valor))
    : d.pendencias ? porExtenso(d.pendencias, "Pendência") : "Sem Valor";
  const lugarDivida = d => [d.cidade && tituloEstudio(d.cidade), d.uf].filter(Boolean).join(", ");
  const comLink = texto => escCredito(texto).replace(/https?:\/\/[^\s<"']+/g, url => `<a href="${url}" target="_blank" rel="noopener">${url.replace(/^https?:\/\//, "").replace(/\/$/, "")}</a>`);

  // De qual consulta veio o bloco: nome, órgão, dia e comprovante.
  function consultaDaDivida({ consulta, orgao, dia, pdf }) {
    if (!consulta) return "";
    const apoio = [orgao && orgao !== consulta && orgao, dia && "Consultado em " + dia].filter(Boolean).join(", ");
    return `<div class="creditoConsulta"><span><b>Consulta: ${escCredito(consulta)}</b>${apoio ? `<small>${escCredito(apoio)}</small>` : ""}</span>
      ${pdf ? `<a href="${escCredito(pdf)}" target="_blank" rel="noopener" aria-label="Comprovante de ${escCredito(consulta)}">${icon("doc")}Comprovante</a>` : ""}</div>`;
  }
  const comprovanteDe = url => /^(?:https?:\/\/[^/]+)?(\/app\/consulta\/resultado\/\d+\/comprovante\/[\w:]+(?:\?preview=1)?)$/.exec(url || "")?.[1];

  // Um registro cabe em uma linha com tudo o que a fonte informou. Só o credor com vários abre uma lista.
  function listaDividas(f, limite) {
    const { um = "Registro", varios = "Registros", porOrigem } = fontesDivida[f.fonte] || {};
    const comNome = [], soltos = [];
    for (const d of f.registros) {
      const proprio = porOrigem && /^(?:PGFN|PGE-SP)?$/.test(d.credor?.trim() || "");
      const nome = (proprio && tributo(d)) || d.credor?.trim();
      if (nome) comNome.push({ ...d, credor: nome, origem: proprio ? null : d.origem });
      else soltos.push(d);
    }
    const grupos = [...agruparCredores(comNome, dividaCredor.data), ...soltos.map(d => ({ ...agruparCredores([d], dividaCredor.data)[0], solto: true }))]
      .sort((a, b) => (b.centavos ?? -1) - (a.centavos ?? -1));
    const html = grupos.map((g, i) => {
      const [d] = g.registros, data = dataCredito(d.desde), oculto = i >= limite ? " hidden" : "";
      if (g.registros.length > 1) {
        const mes = g.ultima && g.ultima.slice(4, 6) + "/" + g.ultima.slice(0, 4);
        return `<li class="creditoCredor"${oculto}><button type="button" class="creditoAbrirCredor" aria-expanded="false">
          <span class="creditoNomeCredor"><b>${escCredito(g.nome)}</b><small>${porExtenso(g.registros.length, um, varios)}${mes ? ", até " + mes : ""}</small></span>
          <span class="creditoValorCredor"><b>${g.centavos != null ? reaisCredito(g.centavos) : g.pendencias ? porExtenso(g.pendencias, "Pendência") : "Sem Valor"}</b></span>${icon("arrow")}</button>
          <ul class="creditoItens" hidden>${g.registros.map(r => `<li><span>${escCredito(dataCredito(r.desde) || "Sem Data")}${
            [r.origem, lugarDivida(r)].filter(Boolean).map(t => `<small>${escCredito(t)}</small>`).join("")}</span><b>${reaisOuNada(r)}</b></li>`).join("")}</ul></li>`;
      }
      const titulo = g.solto ? data ? um + " de " + data : um + " sem Data" : g.nome;
      const apoio = [!g.solto && data && (f.fonte === "protestos" ? "Protesto de " : "Desde ") + data, d.origem, lugarDivida(d)].filter(Boolean).join(", ");
      return `<li class="creditoCredor"${oculto}><div class="creditoLinha"><span class="creditoNomeCredor"><b>${escCredito(titulo)}</b>${apoio ? `<small>${escCredito(apoio)}</small>` : ""}</span>
        <span class="creditoValorCredor"><b>${reaisOuNada(d)}</b></span>${d.regularizar ? `<p class="creditoRegularizar"><b>Onde Regularizar</b> ${comLink(d.regularizar)}</p>` : ""}</div></li>`;
    }).join("");
    return { ocultos: grupos.length - limite, html: `<ul class="creditoCredores" aria-label="${formatoDivida(f.fonte).plural}">${html}</ul>` };
  }

  function agruparCredores(registros, campoData) {
    const grupos = new Map();
    for (const registro of registros) {
      const nome = registro.credor?.trim() || "";
      if (!grupos.has(nome)) grupos.set(nome, { nome, centavos: null, ultima: "", registros: [] });
      const grupo = grupos.get(nome), centavos = centavosCredito(registro.valor);
      if (centavos !== null) grupo.centavos = (grupo.centavos ?? 0) + centavos;
      if (registro.pendencias) grupo.pendencias = (grupo.pendencias || 0) + registro.pendencias;
      const data = dataCredito(registro[campoData]);
      const ordem = data.split("/").reverse().join("");
      if (ordem > grupo.ultima) grupo.ultima = ordem;
      grupo.registros.push(registro);
    }
    return [...grupos.values()].sort((a, b) => (b.centavos ?? -1) - (a.centavos ?? -1));
  }

  function linhaCredor(grupo, total, formato, oculto) {
    const { nome, centavos, ultima, registros, bases, pendencias } = grupo;
    const mes = ultima ? ultima.slice(4, 6) + "/" + ultima.slice(0, 4) : "";
    const apoio = bases ? (grupo.quantidade > 1 ? porExtenso(grupo.quantidade, "Registro") : mes) : registros.length > 1 ? porExtenso(registros.length, "Registro") + (mes ? ", até " + mes : "")
      : mes ? formato.desde + " " + mes : formato.omitirVazios ? "" : "Data do Débito não Informada";
    const parte = total > 0 ? Math.max(0, Math.min(100, centavos / total * 100)) : 0;
    const campos = d => [
      ["Valor", Number.isFinite(d.valor) ? reaisCredito(centavosCredito(d.valor)) : ""],
      ...formato.campos.map(([chave, rotulo]) => [rotulo, ["debito", "inclusao", "desde"].includes(chave) ? dataCredito(d[chave]) : d[chave]]),
    ].filter(([, valor]) => valor || !formato.omitirVazios)
      .map(([rotulo, valor]) => `<div><dt>${rotulo}</dt><dd>${escCredito(valor || "Não Informado")}</dd></div>`).join("") +
      (d.bases?.length ? `<div><dt>Bases</dt><dd class="creditoEtiquetas">${marcasCredito(d.bases)}</dd></div>` : "");
    return `<li class="creditoCredor"${oculto ? " hidden" : ""}>
      <button type="button" class="creditoAbrirCredor" aria-expanded="false">
        <span class="creditoNomeCredor"><b title="${escCredito(nome)}">${escCredito(nome || formato.singular + " não Informado")}</b>
          ${bases ? `<span class="creditoEtiquetas">${marcasCredito(bases)}${apoio ? `<small>${apoio}</small>` : ""}</span>` : apoio ? `<small>${apoio}</small>` : ""}</span>
        <span class="creditoValorCredor"><b>${centavos == null && pendencias ? porExtenso(pendencias, "Pendência") : reaisCredito(centavos)}</b>${centavos != null && total > 0 ? `<span class="creditoBarra" aria-hidden="true"><i style="width:${parte}%"></i></span>` : ""}</span>
        ${icon("arrow")}
      </button>
      <div class="creditoRegistros" hidden>${registros.map(campos).filter(Boolean).map(html => `<dl>${html}</dl>`).join("")}</div>
    </li>`;
  }

  function listaCredores(grupos, total, formato, limite, media) {
    if (!grupos.length) return "";
    const lista = media ? grupos.slice(0, limite) : grupos;
    return `<ul class="creditoCredores" aria-label="${formato.plural}">${lista.map((g, i) => linhaCredor(g, total, formato, i >= limite)).join("")}</ul>`;
  }

  function verCredores(n, formato, limite, media, resultado, fonte) {
    if (n <= limite) return "";
    const ver = `Ver ${n === 1 ? "o " + formato.singular : "os " + n + " " + formato.plural} ${icon("arrow")}`;
    return media ? (resultado ? `<a class="creditoVer" href="${escCredito(resultado)}" data-fonte-perfil="${escCredito(fonte)}">${ver}</a>` : "")
      : `<button class="creditoVer" type="button" data-credito-todos aria-expanded="false">${ver}</button>`;
  }

  const totalCredores = (rotulo, selo, montante, contagem, sobe) => `<div class="creditoTotal">
    <div><span>${rotulo}</span>${selo}</div>
    <strong${sobe > 0 ? ` data-total-credito="${sobe}"` : ""}>${escCredito(montante)}</strong>${contagem ? `<p>${contagem}</p>` : ""}
  </div>`;

  function resumoReunido(r) {
    const incompleto = r.parcial || r.consulta_protestos?.respondeu === false || r.bases.some(b => b.consultada && !b.respondeu);
    return [r.total > 0 ? reaisCredito(centavosCredito(r.total))
      : r.quantidade ? porExtenso(r.quantidade, "Registro")
      : incompleto ? "Resultado Incompleto" : r.nada ? "Nada Consta" : "Não Informado",
      incompleto ? "nao" : r.nada ? "ok" : "at"];
  }

  function leituraReunida(reunido, dividas, tamanho, acao) {
    const consultadas = reunido.bases.filter(b => b.consultada);
    const falhas = consultadas.filter(b => !b.respondeu);
    const protestos = reunido.protestos;
    const consultaProtestos = reunido.consulta_protestos;
    if (consultaProtestos?.respondeu === false) falhas.push({ chave: "protestos", nome: "Protestos" });
    const [valor, tom] = resumoReunido(reunido);
    const selo = seloValor(tom, tom === "nao" ? "Resultado Incompleto" : tom === "ok" ? "Nada Consta" : "Consta");
    const qtd = porExtenso(reunido.quantidade, "Registro");
    const credores = porExtenso(reunido.credores.length, "Credor", "Credores");
    const scores = consultadas.filter(b => Number.isFinite(b.score?.valor));
    const medidor = ({ valor, escala }, fixo = false) => {
      const angulo = anguloScore(valor, escala?.minimo ?? 0, escala?.maximo ?? MAXIMO_SCORE);
      return mostrador("comFaixa", fixo ? `style="--angulo:${angulo}deg"` : `data-angulo="${angulo}"`);
    };
    if (tamanho === "curta") {
      const legenda = scores.map(b => b.nome + " " + b.score.valor).join(", ");
      return `<span class="creditoCurto creditoPeca creditoQuadro">
        <b>${valor}</b><small>${credores}, ${protestos ? porExtenso(protestos.quantidade, "Protesto") : "Protestos sem Informação"}</small>
        ${legenda ? `<span class="creditoScoreCurto">${medidor(scores[0].score, true)}<small>Score ${escCredito(legenda)}</small></span>` : ""}
        <span class="creditoBasesCurto">${marcasCredito(consultadas.map(b => b.chave))}</span>
        <span class="creditoQuadroRodape">${selo}${acao ? `<span class="qPrice">${escCredito(acao)} ${icon("arrow")}</span>` : ""}</span></span>`;
    }
    const media = tamanho === "media";
    const repetidas = reunido.dividas.filter(d => d.bases?.length > 1).length;
    const respostas = [...consultadas, ...(consultaProtestos ? [{ chave: "protestos", respondeu: consultaProtestos.respondeu, quantidade: protestos?.quantidade ?? 0 }] : [])]
      .map(({ chave, respondeu, quantidade: n }) => ({ chave,
        estado: !respondeu ? "falha" : n > 0 ? "consta" : n === 0 ? "nada" : "recebida",
        texto: !respondeu ? "Sem Resposta" : n > 0 ? porExtenso(n, chave === "protestos" ? "Protesto" : "Registro") : n === 0 ? "Nada Consta" : "Respondeu" }));
    const apoio = tom === "ok" ? "Em " + porExtenso(consultadas.length + Number(consultaProtestos?.respondeu === true), "Base Consultada", "Bases Consultadas")
      : reunido.quantidade ? qtd + " em " + credores : "";
    const grupos = reunido.credores.map(c => ({
      nome: c.credor, centavos: centavosCredito(c.valor), bases: c.bases, quantidade: c.quantidade,
      ultima: dataCredito(c.ultima_data).split("/").reverse().join(""),
      registros: reunido.dividas.filter(d => d.credor?.toLocaleLowerCase("pt-BR") === c.credor?.toLocaleLowerCase("pt-BR"))
        .map(d => ({ ...d, debito: d.data })),
    }));
    const dias = [...consultadas, ...(consultaProtestos ? [{ ...consultaProtestos, nome: "Protestos" }] : [])]
      .map(b => b.data && b.nome + " em " + dataCredito(b.data)).filter(Boolean).join(", ");
    const cartorios = protestos?.registros || (dividas || []).filter(d => d.fonte === "protestos" && !d.nada);
    const linhaProtestos = protestos && (protestos.quantidade > 0 || protestos.valor > 0) && filaBaseCredito("protestos",
      porExtenso(protestos.quantidade, "Protesto em Cartório", "Protestos em Cartório"), "Fora do Total Acima",
      `<strong>${reaisCredito(centavosCredito(protestos.valor))}</strong>`);
    const destaque = reunido.credores.find(c => c.credor && c.valor > 0);
    const ultimoProtesto = reunido.ultimo_protesto;
    const sinais = [
      destaque && ["empresa", "Maior Credor", destaque.credor + ", " + reaisCredito(centavosCredito(destaque.valor))],
      ultimoProtesto && ["clock", "Último Protesto", dataCredito(ultimoProtesto)],
      scores.some(b => b.score.faixa) && ["score", "Faixa de Score", scores.filter(b => b.score.faixa)
        .map(b => b.nome + ", " + tituloEstudio(b.score.faixa)).join(", ")],
    ].filter(Boolean);
    const total = totalCredores(tom === "ok" ? "" : "Total Negativado, sem Repetir", media ? "" : selo,
      valor, apoio, centavosCredito(reunido.total));
    const linhasScore = scores.map(b => {
      const { valor, motivo, escala } = b.score;
      const minimo = escala?.minimo ?? 0, maximo = escala?.maximo ?? MAXIMO_SCORE;
      const faixa = "De " + minimo.toLocaleString("pt-BR") + " a " + maximo.toLocaleString("pt-BR");
      return `<div class="creditoScore dadosScore">
        ${basesCreditoEstudio.logo(b.chave)}<span><b>Score ${escCredito(b.nome)}</b><small>${escCredito(motivo || faixa)}</small></span>
        ${medidor(b.score)}
        <span class="creditoNumero"><b data-score-valor="${valor}" data-minimo="${minimo}" data-maximo="${maximo}">${valor}</b></span>
      </div>`;
    }).join("");
    const lista = listaCredores(grupos, centavosCredito(reunido.total), { ...creditoCredor, campos: [["debito", "Data"]] }, media ? 3 : 4, false)
      + verCredores(grupos.length, creditoCredor, media ? 3 : 4, false);
    const marcas = respostas.length > 1 ? `<ul class="creditoBases" aria-label="Bases Consultadas">${respostas.map(b => `<li data-estado="${b.estado}">
      ${basesCreditoEstudio.logo(b.chave)}<i aria-hidden="true">${icon(b.estado === "nada" || b.estado === "recebida" ? "check" : "alerta")}</i><small>${b.texto}</small></li>`).join("")}</ul>` : "";
    const nota = repetidas ? `<p class="creditoRepetidas">${icon("check")}<span>${repetidas === 1 ? "1 dívida apareceu em mais de uma base e foi contada" : repetidas + " dívidas apareceram em mais de uma base e foram contadas"} uma vez só.</span></p>` : "";
    return `<section class="creditoPeca ${media ? "creditoMedia" : "creditoCompleta"} creditoReunida">
      ${media && sinais.length ? `<div class="creditoSinais">${sinais.map(([icone, titulo, valor]) =>
        `<div><i aria-hidden="true">${icon(icone)}</i><span><b>${titulo}</b><small>${escCredito(valor)}</small></span></div>`).join("")}</div>` : ""}
      ${media ? `<div class="creditoColunas"><div>${total}${linhasScore}</div><div>${lista}</div></div>`
        : total + nota + marcas + (linhasScore ? `<div class="creditoScores" data-quantos="${scores.length}">${linhasScore}</div>` : "") + lista}
      ${linhaProtestos ? (cartorios.length ? `<details class="creditoProtestos"><summary>${linhaProtestos}${icon("arrow")}</summary>
        ${listaCredores(cartorios.map(r => ({ nome: r.credor, centavos: centavosCredito(r.valor),
          ultima: dataCredito(r.desde).split("/").reverse().join(""), registros: [r] })), centavosCredito(protestos.valor), dividaCartorio, cartorios.length, false)}</details>`
        : `<div class="creditoProtestos">${linhaProtestos}</div>`) : ""}
      ${media && reunido.anos?.length ? `<section class="creditoTempo"><b>Quando Aconteceu</b><div>${reunido.anos.map(({ ano, dividas, protestos }) =>
        `<div><b>${escCredito(ano)}</b>${[[dividas, "Dívida", "Dívidas"], [protestos, "Protesto", "Protestos"]].map(([grupo, um, plural]) =>
          grupo ? `<p><span>${porExtenso(grupo.quantidade, um, plural)}</span><strong>${reaisCredito(centavosCredito(grupo.valor))}</strong></p>` : "").join("")}</div>`).join("")}</div></section>` : ""}
      ${reunido.parcial ? '<p class="creditoNota">Uma base informou mais do que detalhou.</p>' : ""}
      ${falhas.map(b => `<p class="creditoNota">${b.chave === "protestos" ? "A consulta de protestos" : "A " + escCredito(b.nome)} não respondeu. Pode haver dívida nela.</p>`).join("")}
      <div data-credito-passo></div><p class="creditoNota">${dias ? escCredito(dias) + ". " : ""}Informação de bureau de crédito, não é certidão.</p>
    </section>`;
  }

  const montagensCredito = new WeakMap();
  globalThis.creditoEstudio = {
    resumoReunido,
    html(credito, { tamanho = "completa", data, resultado, fonte, valor = credito?.destaque, apoio = credito?.apoio, selo, reunido, dividas, acao } = {}) {
      if (reunido) return leituraReunida(reunido, dividas, tamanho, acao);
      if (tamanho === "curta") return `<span class="creditoCurto"><b title="${escCredito(valor)}">${escCredito(valor)}</b>${apoio ? `<small title="${escCredito(apoio)}">${escCredito(apoio)}</small>` : ""}${selo || ""}</span>`;
      const neg = credito?.negativacoes, score = credito?.score;
      if (!neg && !Number.isFinite(score?.valor)) return "";
      const media = tamanho === "media", registros = neg?.registros || [];
      const grupos = neg?.nada ? [] : agruparCredores(registros, creditoCredor.data);
      const nomes = grupos.filter(g => g.nome).length;
      const total = neg?.nada ? 0 : centavosCredito(neg?.valor);
      const qtd = neg?.total ?? registros.length;
      const soProtestos = !neg?.nada && !qtd && neg?.protestos > 0;
      const montante = soProtestos ? (valor || porExtenso(neg.protestos, "Protesto Informado", "Protestos Informados"))
        : total !== null ? reaisCredito(total) : neg ? (valor || porExtenso(qtd, "Negativação", "Negativações")) : "Não Informado";
      const contagem = neg?.nada ? "Nenhum Registro"
        : qtd ? porExtenso(qtd, "Registro") + (nomes ? " em " + porExtenso(nomes, "Credor", "Credores") : "") : "";
      const seloTotal = !neg ? '<span class="creditoSemResposta">Sem Resposta</span>'
        : seloValor(neg.nada ? "ok" : "at", neg.nada ? "Nada Consta" : "Consta");
      const dia = dataCredito(data || neg?.data || score?.data);
      const limite = media ? 2 : 4;
      const faixa = tituloEstudio(score?.faixa || "");
      return `<section class="creditoPeca ${media ? "creditoMedia" : "creditoCompleta"}">
        ${totalCredores(soProtestos ? "Aviso do Bureau" : "Total Negativado", !media || !neg ? seloTotal : "", montante, contagem)}
        ${!neg ? '<p class="creditoExplica">O bureau mandou o score, mas não as negativações. Isso não quer dizer que está sem dívida.</p>' : ""}
        ${Number.isFinite(score?.valor) ? `<div class="creditoScore dadosScore">
          ${mostrador("comFaixa", `data-angulo="${anguloScore(score.valor)}"`)}
          <span>${tamanho === "completa" ? basesCreditoEstudio.logo(score.fonte || "boavista") : ""}<b>Score de Crédito</b><small>Estimativa do bureau</small></span>
          <span class="creditoNumero"><b data-score-valor="${score.valor}">${score.valor}</b>${faixa ? `<small data-faixa="${escCredito(faixa.toLowerCase())}">${escCredito(faixa)}</small>` : ""}</span>
        </div>` : ""}
        ${listaCredores(grupos, total, creditoCredor, limite, media)}
        ${verCredores(grupos.length, creditoCredor, limite, media, resultado, fonte)}
        ${qtd > registros.length && !neg?.nada ? `<p class="creditoNota">O bureau informou ${porExtenso(qtd, "registro")} e detalhou ${registros.length}.</p>` : ""}
        ${!media ? `<div data-credito-passo></div><p class="creditoNota">${dia ? "Consulta de " + dia + ". " : ""}Informação de bureau de crédito, não é certidão.</p>` : ""}
      </section>`;
    },
    montar(el, html) {
      if (html?.startsWith('<section class="sancaoPeca')) return sancaoEstudio.montar(el, html);
      if (!el) return;
      if (montagensCredito.get(el) !== html) {
        montagensCredito.set(el, html);
        el.innerHTML = html;
        for (const logo of el.querySelectorAll(".creditoOrigem [data-logo]")) EstudioTela.logoOrgao(logo, icon("registro"));
        el.onclick = e => {
          const abrir = e.target.closest(".creditoAbrirCredor");
          if (abrir) {
            const oculto = abrir.nextElementSibling.toggleAttribute("hidden");
            abrir.setAttribute("aria-expanded", String(!oculto));
          }
          const todos = e.target.closest("[data-credito-todos]");
          if (todos) {
            const ocultos = [...(todos.closest(".creditoBloco") || el).querySelectorAll(".creditoCredor[hidden]")];
            ocultos.forEach(item => item.hidden = false);
            todos.setAttribute("aria-expanded", "true");
            todos.hidden = true;
            const alvo = ocultos[0]?.querySelector("button") || ocultos[0];
            if (alvo?.matches("li")) alvo.tabIndex = -1;
            alvo?.focus();
          }
        };
      }
      creditoEstudio.animar(el);
    },
    animar(el) {
      for (const score of el?.querySelectorAll(".creditoScore") || []) this.animarScore(score);
      const total = el?.querySelector("[data-total-credito]:not([data-animado])");
      if (!total?.getClientRects().length) return;
      total.dataset.animado = "";
      animarContagem(total, progresso => { total.textContent = reaisCredito(Math.round(total.dataset.totalCredito * progresso)); });
    },
    animarScore(score) {
      // O esqueleto usa a mesma linha, sem número para animar.
      if (!score?.querySelector("[data-score-valor]") || score.hasAttribute("data-animado")) return;
      apontarScore(score);
      requestAnimationFrame(() => {
        if (!score.getClientRects().length || score.closest(".odCat:not([data-aberta])") || score.hasAttribute("data-animado")) return;
        score.dataset.animado = "";
        const numero = score.querySelector("[data-score-valor]");
        const valor = Number(numero.dataset.scoreValor);
        animarContagem(score, progresso => {
          numero.textContent = Math.round(valor * progresso);
          apontarScore(score, anguloScore(valor * progresso, Number(numero.dataset.minimo ?? 0), Number(numero.dataset.maximo ?? MAXIMO_SCORE)));
        });
      });
    },
    esqueleto(linhas = 3, comScore = true, reunido = false) {
      const { barra, caixa, repetir } = esqueletoEstudio;
      const linhaScore = reunido
        ? `<div class="creditoBases">${repetir(3, () => caixa(48, 48))}</div><div class="creditoScores" data-quantos="2">${repetir(2, () => caixa("100%", 132))}</div>`
        : `<div class="creditoScore">${caixa(90, 46)}<span>${barra("95%", 16)}${barra("85%", 14)}</span>${barra(42, 24)}</div>`;
      return `<div class="creditoPeca${reunido ? " creditoReunida" : ""}" aria-hidden="true">
        <div class="creditoTotal"><div>${barra(110, 14)}${caixa(84, 28)}</div>${barra(190, 30)}<p>${barra(160, 14)}</p></div>
        ${comScore ? linhaScore : ""}
        ${repetir(linhas, () => `<div class="creditoAbrirCredor"><span>${barra("80%", 16)}${barra("65%", 14)}</span>${barra(92, 16)}</div>`)}
      </div>`;
    },
  };

  const formatoDivida = fonte => fonte === "protestos" ? dividaCartorio : dividaCredor;
  const somarValores = valores => valores.reduce((soma, valor) => soma + centavosCredito(valor), 0);
  const contarRegistros = n => porExtenso(n, "Registro");
  const semRespostaDivida = f => ["sem_resposta", "Sem Resposta", "Fora do Ar", "Em Andamento", "Sem Emissão", "Consulta indisponível"]
    .some(estado => [f.estado, f.texto].includes(estado));

  globalThis.dividaEstudio = {
    montar: creditoEstudio.montar,
    html(fontes, { tamanho = "completa", total, quantidade, nada = false, separar = fontes.length > 1 } = {}) {
      const media = tamanho === "media", limite = media ? 2 : 4;
      const secoes = fontes.map(f => ({ ...f, formato: formatoDivida(f.fonte),
        grupos: agruparCredores(f.registros, dividaCredor.data) }));
      const formato = secoes.length && secoes.every(f => f.formato === dividaCartorio) ? dividaCartorio : dividaCredor;
      const rotulo = secoes.some(f => f.formato === dividaCartorio) && formato === dividaCredor
        ? { singular: "Credor ou Cartório", plural: "Credores e Cartórios" } : formato;
      const qtd = quantidade ?? fontes.reduce((soma, f) => soma + f.total, 0);
      const nomes = new Set(secoes.flatMap(f => f.registros.filter(d => d.credor?.trim()).map(d => f.formato.singular + ":" + d.credor.trim()))).size;
      const centavos = media ? fontes[0]?.centavos : total;
      const gruposContados = nomes ? porExtenso(nomes, rotulo.singular, rotulo.plural) : "";
      const contagem = centavos != null && qtd ? contarRegistros(qtd) + (nomes ? " em " + gruposContados : "")
        : nomes ? "Em " + gruposContados : !qtd && nada ? "Nenhum Registro" : "";
      const montante = centavos != null ? reaisCredito(centavos) : qtd ? contarRegistros(qtd) : nada ? reaisCredito(0) : "Nenhuma Até Agora";
      const selo = qtd ? seloValor("at", "Consta") : nada ? seloValor("ok", "Nada Consta")
        : '<span class="creditoSemResposta">Sem Resposta</span>';
      let restantes = limite;
      return `<section class="creditoPeca ${media ? "creditoMedia" : "creditoCompleta"}">
        ${totalCredores(media && separar ? escCredito(nomeFonte(fontes[0])) : "Total em Aberto", media ? "" : selo, montante, contagem)}
        ${secoes.map(f => {
          const subtotal = f.centavos;
          // Na leitura completa cada fonte tem o próprio bloco e o próprio limite: nenhuma some atrás da anterior.
          const { ocultos, html: lista } = media ? { html: listaCredores(f.grupos, centavos, f.formato, restantes, true) } : listaDividas(f, limite);
          restantes = Math.max(0, restantes - f.grupos.length);
          const { titulo = nomeFonte(f), explica, um = "Registro", varios = "Registros" } = fontesDivida[f.fonte] || {};
          const pendencias = f.registros.reduce((soma, d) => soma + (d.pendencias || 0), 0);
          const quantos = porExtenso(f.total, um, varios);
          return `<section${media ? "" : ' class="creditoBloco"'}>
            ${media ? "" : `<header class="creditoOrigem"><span class="marcaFonte" data-logo="${escCredito(f.logo)}" aria-hidden="true"></span>
              <span class="creditoOrigemNome"><b>${escCredito(titulo)}</b>${explica ? `<small>${explica}</small>` : ""}</span>
              <span class="creditoOrigemTotal"><strong>${subtotal != null ? reaisCredito(subtotal) : pendencias ? porExtenso(pendencias, "Pendência") : quantos}</strong>${
                subtotal != null ? `<small>${quantos}</small>` : pendencias ? `<small>Valor não Publicado</small>` : ""}</span></header>${consultaDaDivida(f)}`}
            ${lista}
            ${media ? verCredores(f.grupos.length, f.formato, limite, true, f.resultado, f.fonte) : ""}
            ${f.total > f.registros.length ? `<p class="creditoNota">A fonte informou ${porExtenso(f.total, "registro")} e detalhou ${f.registros.length}.</p>` : ""}
            ${!media && ocultos > 0 ? `<button class="creditoVer" type="button" data-credito-todos aria-expanded="false">Ver Mais ${ocultos} ${icon("arrow")}</button>` : ""}
          </section>`;
        }).join("")}
        ${!media && centavos != null && fontes.some(f => f.registros.some(d => !Number.isFinite(d.valor)))
          ? '<p class="creditoNota">A soma considera apenas os valores informados.</p>' : ""}
      </section>`;
    },
    doResultado(detalhe, fontes = [], totais) {
      if (!detalhe && !totais && !fontes.length) return "";
      const linhas = detalhe?.dividas || [];
      const grupos = new Map();
      for (const d of linhas) {
        if (d.nada) continue;
        if (!grupos.has(d.fonte)) grupos.set(d.fonte, []);
        grupos.get(d.fonte).push(d);
      }
      const dados = [...grupos].map(([fonte, registros]) => {
        const f = fontes.find(f => mesmaFonte(f, fonte));
        const valores = registros.map(d => d.valor).filter(Number.isFinite);
        return { fonte, nome: registros[0].nome, logo: f?.marca?.logo || f?.logo, registros,
          consulta: (f?.nome || registros[0].nome || "").replace(/, com a data de cada protesto$/, ""), orgao: f?.orgao,
          dia: dataCredito(f?.data || registros[0].data), pdf: comprovanteDe(f?.comprovante_url),
          total: registros.length, centavos: valores.length ? somarValores(valores) : null };
      });
      const resumo = detalhe?.resumo;
      const semResposta = totais?.sem_resposta || fontes.some(semRespostaDivida);
      const nada = !semResposta && (fontes.length ? fontes.every(f => f.texto === "Nada Consta" || ["Nada Consta", "Não Encontrado"].includes(f.estado) ||
        linhas.some(d => d.nada && mesmaFonte(f, d.fonte))) : linhas.some(d => d.nada));
      // Quem não publica valor fica depois das fontes com total.
      dados.sort((a, b) => Number(a.centavos == null) - Number(b.centavos == null));
      return this.html(dados, {
        total: centavosCredito(resumo?.total_aberto) ?? (totais?.centavos > 0 ? totais.centavos : null),
        quantidade: Math.max(resumo?.dividas || 0, totais?.quantidade || 0, linhas.filter(d => !d.nada).length),
        nada, separar: new Set([...fontes.map(f => f.executada || f.chave), ...linhas.map(d => d.fonte)]).size > 1,
      });
    },
  };

  // Sanções, acordos e listas de Integridade. O servidor diz como cada linha aparece (LinhaSancao).
  const ordemData = d => String(d || "").split("/").reverse().join("");
  const classesSancao = { inidoneidade: "Inidoneidade", impedimento: "Impedimento", suspensao: "Suspensão" };
  const ordemClasse = Object.keys(classesSancao);
  const iconeCampo = { "Início": "agenda", "Término": "agenda", "Processo": "numero", "Estado": "pin", "Município": "pin",
    "Nome Informado pelo Órgão": "identidade", "Nome": "identidade", "Fundamentação Legal": "livro", "Valor da Multa": "dinheiro" };
  const linhasPorFolha = matchMedia("(max-width: 760px)");
  let folhaSancao;
  // Uma linha por ato: registros com o mesmo processo e período ficam juntos.
  function agruparSancoes(registros) {
    const grupos = new Map();
    registros.forEach((r, i) => {
      const chave = r.linha.junta || "#" + i;
      if (!grupos.has(chave)) grupos.set(chave, { registros: [] });
      grupos.get(chave).registros.push(r);
    });
    const peso = g => (g.linha.tom === "fora" ? 100 : 0) + (g.linha.classe ? ordemClasse.indexOf(g.linha.classe) : 9) - (g.linha.fim[0] === "Sem Prazo" ? .5 : 0);
    return [...grupos.values()].map(g => {
      g.registros.sort((a, b) => (b.linha.centavos || 0) - (a.linha.centavos || 0));
      g.linha = { ...g.registros[0].linha };
      if (g.linha.centavos && g.registros.some(r => /^Publica/.test(r.linha.meio[0]))) g.linha.meio = [g.linha.meio[0], "E publicação da decisão"];
      return g;
    }).sort((a, b) => peso(a) - peso(b) || (b.linha.parte != null && a.linha.classe == null && /%$/.test(b.linha.fim[0]) ? b.linha.parte - a.linha.parte : 0)
      || ordemData(b.registros[0].data).localeCompare(ordemData(a.registros[0].data)));
  }
  const barraSancao = l => l.parte == null ? "" : `<span class="sancaoBarra" aria-hidden="true"><i style="width:${Number(l.parte)}%"></i></span>`;
  function camposSancao(r) {
    return `<dl>${r.campos.filter(c => c.rotulo !== "Tipo" || !r.linha.classe).map(c => {
      let valor = escCredito(c.valor);
      const lei = c.rotulo === "Fundamentação Legal" && c.valor.match(/^LEI\s+([\d.]+)\s*-\s*(ART\.[^-]*?)\s*-\s*(.+)$/is);
      if (lei) valor = `<b>Lei ${escCredito(lei[1].replace(/^(\d+)(\d{3})$/, "$1.$2"))}, ${escCredito(lei[2].replace(/^ART/i, "Art"))}</b>${
        escCredito(lei[3] === lei[3].toUpperCase() ? lei[3][0] + lei[3].slice(1).toLowerCase().replace(/\b[ivx]+(?= ?-)/g, n => n.toUpperCase()) : lei[3])}`;
      const copiar = c.rotulo === "Processo" ? `<button type="button" class="sancaoCopiar" data-copiar="${escCredito(c.valor)}" aria-label="Copiar o Número do Processo">${icon("copiar")}</button>` : "";
      return `<div${c.valor.length > 40 || c.rotulo === "Processo" ? " data-longo" : ""}><dt>${icon(iconeCampo[c.rotulo] || "folha")}${escCredito(c.rotulo)}</dt><dd>${valor}</dd>${copiar}</div>`;
    }).join("")}</dl>`;
  }
  function linhaSancao(g, classe) {
    const l = g.linha, [a, b] = l.meio, [c, d] = l.fim;
    // No celular cabem dois dados por linha: o prazo ou, sem barra, o do meio e o do fim.
    const curto = l.parte != null ? [c, d] : [a || b, c];
    return `<li class="sancaoLinha" data-classe="${escCredito(l.classe || "")}" data-tom="${escCredito(l.tom)}"${classe}>
      <button type="button" class="sancaoAbrir" aria-expanded="false">
        <span class="sancaoIcone">${icon(l.icone)}</span>
        <span class="sancaoNome"><b>${escCredito(l.nome)}</b>${l.apoio || g.registros.length > 1 ? `<small>${escCredito([l.apoio, g.registros.length > 1 && !l.centavos ? porExtenso(g.registros.length, "registro") : ""].filter(Boolean).join(", "))}</small>` : ""}</span>
        <span class="sancaoMeio"><b>${escCredito(a)}</b>${b ? `<small>${escCredito(b)}</small>` : ""}</span>
        <span class="sancaoFim"><span><b>${escCredito(c)}</b><small>${escCredito(d)}</small></span>${barraSancao(l)}</span>
        <span class="sancaoCurto"><span><b>${escCredito(curto[0])}</b><small>${escCredito(curto[1])}</small></span>${barraSancao(l)}</span>
        ${icon("arrow")}
      </button>
      <div class="sancaoRegistros" hidden>${g.registros.map(camposSancao).join("")}</div>
    </li>`;
  }
  // No celular o registro abre na folha de baixo, com a sanção anterior e a próxima.
  function abrirFolha(linha) {
    folhaSancao ||= EstudioGaveta.criar();
    const peca = linha.closest(".sancaoPeca"), lista = [...peca.querySelectorAll(".sancaoLinha:not([data-fora])")], n = lista.indexOf(linha);
    const corpo = document.createElement("div"), pe = document.createElement("div");
    corpo.className = "sancaoPeca sancaoFolha";
    corpo.dataset.tom = linha.dataset.tom;
    const meio = linha.querySelector(".sancaoMeio"), prazo = linha.querySelector(".sancaoFim");
    corpo.innerHTML = `<div class="sancaoResumo">${meio.innerHTML}</div>${prazo.querySelector(".sancaoBarra") ? `<div class="sancaoFim">${prazo.innerHTML}</div>` : ""}
      <div class="sancaoRegistros">${linha.querySelector(".sancaoRegistros").innerHTML}</div>`;
    corpo.onclick = copiarProcesso;
    pe.className = "sancaoPassos";
    for (const [rotulo, alvo] of [["Anterior", lista[n - 1]], ["Próxima", lista[n + 1]]]) {
      const botao = document.createElement("button");
      botao.type = "button";
      botao.className = "odBotao grande";
      botao.textContent = rotulo;
      botao.disabled = !alvo;
      botao.onclick = () => abrirFolha(alvo);
      pe.append(botao);
    }
    const selo = document.createElement("span");
    selo.className = "sancaoIcone";
    selo.dataset.tom = linha.dataset.tom;
    selo.innerHTML = linha.querySelector(".sancaoIcone").innerHTML;
    folhaSancao.abrir({ titulo: linha.querySelector(".sancaoNome b").textContent, apoio: peca.dataset.nome, selo, corpo, pe: lista.length > 1 ? pe : null,
      aoLado: null, modo: "flutuante", origem: linha.querySelector("button") });
  }
  function copiarProcesso(e) {
    const botao = e.target.closest("[data-copiar]");
    if (!botao) return false;
    const avisar = (ok) => { botao.innerHTML = icon(ok ? "feito" : "atencao"); botao.setAttribute("aria-label", ok ? "Copiado" : "Não Foi Possível Copiar"); };
    if (!navigator.clipboard) avisar(false);
    else navigator.clipboard.writeText(botao.dataset.copiar).then(() => avisar(true), () => avisar(false));
    return true;
  }
  // O filtro e os limites decidem o que aparece. Sem filtro, a lista curta mostra as primeiras de cada tipo.
  function mostrarSancoes(peca) {
    const filtro = peca.dataset.filtro || "", todas = peca.hasAttribute("data-todas") || !!filtro;
    for (const b of peca.querySelectorAll("[data-filtrar]")) b.setAttribute("aria-pressed", String(b.dataset.filtrar === filtro));
    for (const el of peca.querySelectorAll("[data-classe]")) {
      el.toggleAttribute("data-fora", !!filtro && el.dataset.classe !== filtro);
      el.toggleAttribute("data-guardada", !todas && el.hasAttribute("data-resto"));
    }
    for (const b of peca.querySelectorAll("[data-ver-classe], [data-ver-todas]")) b.hidden = todas;
  }
  globalThis.sancaoEstudio = {
    montar(el, html) {
      if (!el || montagensCredito.get(el) === html) return;
      montagensCredito.set(el, html);
      el.innerHTML = html;
      for (const logo of el.querySelectorAll("[data-logo]")) EstudioTela.logoOrgao(logo, icon("registro"));
      el.onclick = e => {
        if (copiarProcesso(e)) return;
        const peca = e.target.closest(".sancaoPeca"), abrir = e.target.closest(".sancaoAbrir");
        if (abrir && linhasPorFolha.matches) return abrirFolha(abrir.parentElement);
        if (abrir) {
          const oculto = abrir.nextElementSibling.toggleAttribute("hidden");
          abrir.setAttribute("aria-expanded", String(!oculto));
        }
        const filtrar = e.target.closest("[data-filtrar]"), classe = e.target.closest("[data-ver-classe]");
        if (filtrar) peca.dataset.filtro = peca.dataset.filtro === filtrar.dataset.filtrar ? "" : filtrar.dataset.filtrar;
        else if (classe) peca.dataset.filtro = classe.dataset.verClasse;
        else if (e.target.closest("[data-ver-todas]")) peca.setAttribute("data-todas", "");
        else return;
        const guardada = peca.querySelector("[data-guardada]");
        mostrarSancoes(peca);
        if (!filtrar) (classe ? peca.querySelector(`[data-filtrar="${classe.dataset.verClasse}"]`) : guardada?.querySelector("button"))?.focus();
      };
    },
    // fontes: [{ chave, nome, logo, sancao }], só as que têm registro.
    html(fontes, { comTopo = true } = {}) {
      return fontes.filter(f => f.sancao?.registros.length).map(f => {
        const { registros, total, descricao, colunas, selo, aviso } = f.sancao, grupos = agruparSancoes(registros);
        const porClasse = ordemClasse.map(c => [c, grupos.filter(g => g.linha.classe === c)]).filter(([, g]) => g.length);
        const outras = grupos.filter(g => !g.linha.classe);
        const separar = grupos.length > 6 && porClasse.length > 1;
        const cabe = separar ? { inidoneidade: 3, impedimento: 2, suspensao: 1 } : {};
        const limite = separar ? 0 : 6;
        const item = (g, i, max) => linhaSancao(g, i >= max ? " data-resto data-guardada" : "");
        const cabeca = (c, lista) => {
          const { icone, tom } = lista[0].linha, vale = new Set(lista.map(g => g.linha.meio[1]));
          return `<li class="sancaoGrupo" data-classe="${c}" data-tom="${tom === "fora" ? "" : tom}"><span class="sancaoIcone">${icon(icone)}</span>
            <span><b>${classesSancao[c]}</b>${vale.size === 1 && [...vale][0] ? `<small>${escCredito([...vale][0])}</small>` : ""}</span><b>${lista.length}</b></li>`;
        };
        const linhas = separar
          ? porClasse.map(([c, lista]) => cabeca(c, lista) + lista.map((g, i) => item(g, i, cabe[c])).join("")
            + (lista.length > cabe[c] ? `<li class="sancaoVerClasse" data-classe="${c}"><button type="button" class="creditoVer" data-ver-classe="${c}">Ver as ${lista.length}</button></li>` : "")).join("")
            + outras.map(g => item(g, 0, 1)).join("")
          : grupos.map((g, i) => item(g, i, limite)).join("");
        const resto = separar ? porClasse.some(([c, l]) => l.length > cabe[c]) : grupos.length > limite;
        const filtro = (chave, rotulo, n, icone) => `<button type="button" class="odPilula" data-filtrar="${chave}" aria-pressed="${!chave}"><span>${icon(icone)}<b>${n}</b></span><small>${rotulo}</small></button>`;
        return `<section class="sancaoPeca" data-nome="${escCredito(f.nome)}">
          ${comTopo ? `<header class="sancaoTopo"><span class="marcaFonte" data-logo="${escCredito(f.logo || "")}"></span>
            <div><h4>${escCredito(f.nome)}</h4>${descricao ? `<small>${escCredito(descricao)}</small>` : ""}</div>${seloValor(...selo)}</header>` : ""}
          ${aviso ? `<p class="sancaoAviso" data-tom="${escCredito(aviso.tom)}">${icon(aviso.icone)}<span><b>${escCredito(aviso.forte)}</b> ${escCredito(aviso.texto)}</span></p>` : ""}
          ${separar ? `<div class="sancaoFiltros" role="group" aria-label="Filtrar por Tipo">${filtro("", "Todas", grupos.length, "list")}${porClasse.map(([c, l]) => filtro(c, classesSancao[c], l.length, l[0].linha.icone)).join("")}</div>` : ""}
          <div class="sancaoColunas" aria-hidden="true">${colunas.map(c => `<span>${escCredito(c)}</span>`).join("")}</div>
          <ul class="sancaoLista" aria-label="${escCredito(f.nome)}">${linhas}</ul>
          ${resto ? `<button type="button" class="creditoVer${separar ? " sancaoVerTodas" : ""}" data-ver-todas>Ver Todas as ${grupos.length}</button>` : ""}
          ${total > registros.length ? `<p class="creditoNota">A fonte informou ${porExtenso(total, "registro")} e detalhou ${registros.length}.</p>` : ""}
        </section>`;
      }).join("");
    },
  };

  const creditoVazio = campo => `<sc-if value="{{${campo}}}">
    <div class="creditoVazio">
      <strong>Nada Consta</strong>
      <span>{{${campo}.nome}}</span>
      <sc-if value="{{${campo}.data}}"><span class="seloData">${icon("calendar")}{{${campo}.data}}</span></sc-if>
    </div>
  </sc-if>`;
  class Credito extends ResultadoFontes {
    static molde = `<div class="resultadoFamilia resultadoCredito">
      <div data-credito-conteudo data-manter></div>
      <sc-if value="{{semPeca}}"><sc-if value="{{semScore}}">
        <p class="creditoVazio"><strong>Score não Informado</strong></p>
      </sc-if></sc-if>
      <sc-if value="{{temRenda}}"><section class="dadosRenda">
        <sc-if value="{{renda.classe}}"><div class="miniRegua">${regua}</div></sc-if>
        <h4>${icon("wallet")}Renda Presumida</h4>
        <sc-if value="{{renda.faixa}}"><b data-reais="{{reaisRenda}}">{{renda.faixa}}</b></sc-if>
        <sc-if value="{{renda.classe}}"><span class="seloCredito">Classe {{renda.classe}}</span></sc-if>
        ${creditoVazio("semRenda")}
      </section></sc-if>
      ${situacoes}
      <sc-if value="{{apoio}}"><p class="apoio">{{apoio}}</p></sc-if>
    </div>`;
    valores() {
      const dados = dadosCredito(this.dados);
      const valor = /^R\$\s*(\d{1,3}(?:\.\d{3})*),(\d{2})$/.exec(dados.renda?.faixa);
      const reaisRenda = valor ? Number(valor[1].replaceAll(".", "") + "." + valor[2]) : null;
      return { ...dados, reaisRenda, semPeca: !this.dados.detalhe?.credito_reunido && !dados.score && !dados.negativacoes };
    }
    aoMontar(el) {
      super.aoMontar(el);
      this.el = el;
      this.montarCredito();
    }
    recebe(dados) {
      super.recebe(dados);
      this.montarCredito();
    }
    montarCredito() {
      const detalhe = this.dados.detalhe;
      creditoEstudio.montar(this.el.querySelector("[data-credito-conteudo]"), creditoEstudio.html(detalhe?.credito,
        { data: detalhe?.resumo?.consultado_em, reunido: detalhe?.credito_reunido, dividas: detalhe?.dividas }));
    }
  }

  definir("processando:credito", BuscandoCredito);
  definir("resultado:credito", Credito);
  definir("processando:vinculos", BuscandoVinculos);
  definir("resultado:vinculos", Vinculos);
  definir("processando:rural", PesquisandoRural);
  definir("resultado:rural", Rural);
  definir("resultado:matricula", Matricula);
  definir("processando:bens", PesquisandoBens);
  definir("resultado:bens", Bens);
  definir("processando:dividas", ImprimindoDividas);
  definir("resultado:dividas", Dividas);
  definir("processando:certidoes", EmitindoCertidoes);
  definir("resultado:certidoes", Certidoes);
  definir("processando:localizar", Localizando);
  definir("processando:processos", BuscaNacional);
  definir("resultado:localizar", Contatos);
  definir("resultado:processos", Processos);
})();
