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

  class BuscaNacional extends Processando {
    static molde = `<h3>Busca Nacional</h3>
      <sc-if value="{{progresso}}">
        <b class="feitas">{{progresso}}</b>
        <progress class="barraNacional" value="{{percentual}}" max="100" aria-label="{{progresso}}"></progress>
      </sc-if>
      ${andamento}
      <p class="apoio">A busca pode levar vários minutos. Você pode fechar este painel e acompanhar pela pílula.</p>
      <sc-if value="{{achados}}">
        <h3>{{achados}}</h3>
        <ul class="tribunaisComProcesso">
          <sc-for list="{{tribunais}}" as="t"><li><b>{{t.sigla}}</b><span>${icon("check")}{{t.total}}</span></li></sc-for>
        </ul>
      </sc-if>
      <sc-if value="{{anos.length}}">
        <div class="anosConsulta">
          <h4>Processos por Ano</h4>
          <ol>
            <sc-for list="{{anos}}" as="a">
              <li aria-label="{{a.descricao}}"><b>{{a.total}}</b>
                <progress value="{{a.altura}}" max="100" aria-hidden="true"></progress>
                <span>{{a.ano}}</span></li>
            </sc-for>
          </ol>
        </div>
      </sc-if>`;
    valores() {
      const { detalhe, mensagem } = this.dados;
      const valores = { andamento: mensagem === "Reconectando" ? mensagem : "Procurando nos tribunais" };
      if (!detalhe) return valores;
      const { processos, resumo: r } = detalhe;
      if (r.previstas) {
        valores.progresso = r.feitas + " de " + porExtenso(r.previstas, "tribunal", "tribunais");
        valores.percentual = 100 * r.feitas / r.previstas;
      }
      if (!r.processos) return valores;
      const contagens = new Map();
      for (const { ano } of processos) {
        if (ano) contagens.set(ano, (contagens.get(ano) || 0) + 1);
      }
      const maior = Math.max(1, ...contagens.values());
      return {
        ...valores,
        achados: porExtenso(r.processos, "processo") + " até agora",
        tribunais: r.tribunais.map(t => ({ sigla: t.sigla, total: porExtenso(t.n, "processo") })),
        anos: [...contagens].sort(([a], [b]) => a - b).map(([ano, total]) => ({
          ano, total, altura: 100 * total / maior, descricao: porExtenso(total, "processo") + " em " + ano,
        })),
      };
    }
  }

  const cabecalho = (simbolo, arte = icon(simbolo)) => `<header class="cabResultado">
    <span class="arteResultado">${arte}<sc-if value="{{sucesso}}"><i>${icon("check")}</i></sc-if></span>
    <div><h3><sc-if value="{{reais}}"><span data-reais="{{valor}}">{{reais}}</span></sc-if><sc-for list="{{totais}}" as="t"><span data-total>{{t.n}}</span>{{t.rotulo}}</sc-for>{{titulo}}</h3>
      <sc-if value="{{apoio}}"><p class="apoio">{{apoio}}</p></sc-if></div>
  </header>`;
  const mostrarMais = (grupo, tipo) => `<sc-if value="{{${grupo}.mais}}">
    <button type="button" class="acaoFicha abrirGrupo" data-abrir="${tipo}">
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
          window.EstudioAlvos.abrir({ valor, tipo: "telefone", achado: ["Onde Encontrar", telefone.dataset.consultarTelefone].filter(Boolean).join(", ") });
          return;
        }
        const copiar = e.target.closest("[data-copiar]");
        if (copiar) this.copiar(copiar);
      };
      if (matchMedia("(prefers-reduced-motion: reduce)").matches) return;
      const numeros = [...el.querySelectorAll("[data-total], [data-reais]")].map(no => [no, Number(no.dataset.reais ?? no.textContent)]);
      if (!numeros.length) return;
      const inicio = performance.now();
      const subir = agora => {
        if (!el.isConnected) return;
        const fracao = Math.min(1, Math.max(0, (agora - inicio) / 650));
        const progresso = matchMedia("(prefers-reduced-motion: reduce)").matches ? 1 : 1 - (1 - fracao) ** 3;
        for (const [no, n] of numeros) no.textContent = no.hasAttribute("data-reais")
          ? dinheiro(n * progresso) : Math.round(n * progresso);
        if (progresso < 1) requestAnimationFrame(subir);
      };
      requestAnimationFrame(subir);
    }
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
          <dl>${campo(rotulo, "c.valor", "inteiro")}
            ${tipo === "endereco" ? campo("Cidade", "c.cidade") + campo("Estado", "c.uf") : ""}
            ${campo("Visto em", "c.data")}${campo("Fonte", "c.origem")}
          </dl>
          <button type="button" class="copiarContato" data-copiar aria-label="Copiar ${rotulo}">${icon("copiar")}</button>
          ${tipo === "telefone" ? '<button type="button" class="alvoAchado" data-consultar-telefone="{{c.origem}}">Consultar Telefone</button>' : ""}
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
        origem: c.fonte === "investigativa_cpf" ? "Base Privada" : c.fonte === "cadastro_quod" ? "Quod" : "",
        // A data civil da fonte não é a data em que o lote foi consultado.
        data: c.visto_em?.match(/^\d{4}-\d\d-\d\d/)?.[0].split("-").reverse().join("/") || "Sem data",
      })).sort((a, b) => (b.visto_em || "").localeCompare(a.visto_em || ""));
      const porTipo = (tipo, nome) => this.grupo(tipo, nome, lista.filter(c => c.tipo === tipo));
      const totais = [];
      if (r.enderecos || r.telefones) {
        totais.push({ n: r.enderecos, rotulo: " " + plural(r.enderecos, "endereço") + " e " },
          { n: r.telefones, rotulo: " " + plural(r.telefones, "telefone") });
      } else if (r.emails) totais.push({ n: r.emails, rotulo: " " + plural(r.emails, "e-mail") });
      const negativa = this.dados.quantidade === "Nada encontrado";
      const notas = fontes.filter(f => !lista.length || f.tom === "aviso" || !f.quantidade || f.chave === "pesquisa_previa_bens")
        .map(f => ({ ...f, nome: f.chave === "cadastro_quod" ? "Quod" : f.nome, texto: negativa ? "" : f.texto }));
      return {
        sucesso: tom === "ok", totais, titulo: totais.length ? "" : negativa ? "Nada encontrado" : this.dados.situacao,
        apoio: lista.some(c => c.visto_em) ? "Do mais recente ao mais antigo" : "",
        cidades: cidades(lista), data: dataDaConsulta(r.consultado_em), notas,
        endereco: porTipo("endereco", "Endereços"), telefone: porTipo("telefone", "Telefones"), email: porTipo("email", "E-mails"),
      };
    }
    async copiar(botao) {
      const linha = botao.closest(".contato");
      const status = linha.querySelector('[role="status"]');
      try {
        await navigator.clipboard.writeText(linha.querySelector("dd").textContent);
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
                ${campo("Papel", "p.papel")}${campo("Valor", "p.valor")}${campo("Última Movimentação", "p.movimentacao")}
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
      const negativa = !ressalvas.length && fontes.length && fontes.every(f => f.texto === "Nada encontrado");
      const fonte = nacional ? "Busca Nacional" : fontes.map(f => f.nome).join(", ");
      const total = r.processos;
      const semDetalhes = total - processos.length;
      return {
        sucesso: !ressalvas.length, ressalvas,
        totais: total ? [{ n: total, rotulo: " " + plural(total, "processo") }] : [],
        titulo: total ? "" : ressalvas.length ? "Consulta com Ressalvas" : negativa ? "Nada encontrado" : "Resposta recebida",
        apoio: total ? porExtenso(r.tribunais_com_processo, "tribunal", "tribunais") + " com processo" :
          [fonte, dataDaConsulta(r.consultado_em)].filter(Boolean).join(", "),
        semDetalhes: semDetalhes > 0 ? porExtenso(semDetalhes, "processo") + " sem detalhes na resposta da fonte." : "",
        grupo: this.grupo("processo", "Processos", processos.map(p => ({ ...p, instancia: p.grau ? p.grau + "º" : "" }))),
      };
    }
  }

  // O molde aceita apenas texto e atributos inertes. Imagem e PDF são
  // vinculados depois, limitados aos caminhos locais usados pelo Estúdio.
  const brl = new Intl.NumberFormat("pt-BR", { style: "currency", currency: "BRL" });
  const dinheiro = valor => Number.isFinite(valor) ? brl.format(valor) : "";
  const mesmaFonte = (f, chave) => f.chave === chave || f.executada === chave;
  const marca = chave => `<span class="marcaFonte" data-orgao="{{${chave}}}" aria-hidden="true">${icon("registro")}</span>`;
  const carro = icon("car", { car: "M3 17V9l3-5h12l3 5v8zM3 10h18M6 14h2m8 0h2M5 17v3m14-3v3" });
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
  function vazias(dados, chaves, texto = "Nada encontrado") {
    return (dados.detalhe?.resumo.sem_resultados || [])
      .filter(v => chaves.includes(v.fonte))
      .map(v => ({ ...v, nome: nomeFonte(v), data: dataDaConsulta(v.data), texto }));
  }
  function nomeFonte(item) {
    return ({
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

  const arteCertidoes = `<svg class="ilustraFamilia" width="50" height="42" aria-hidden="true" viewBox="0 0 108 90" fill="none" stroke="currentColor" stroke-width="1.45" stroke-linejoin="round" stroke-linecap="round">
    <path class="wash" d="m23 13 57-4 4 65-57 6Z"/>
    <rect class="sheet" x="26" y="6" width="55" height="69" rx="2"/>
    <path d="M30 10h47v61H30ZM35 15h37v51H35Z" stroke-width=".95"/>
    <path d="M45 26h16m-15-6 7-3 7 3Zm2 2v2m4-2v2m5-2v2M41 32h24m-26 6h29m-29 5h25m-25 5h21m-21 5h19" />
    <path d="M40 63q11-13 7-5t4 1q-4 5 6 2"/>
    <g class="lift">
    <path class="solid" d="m68 59-6 24 9-5 6 7 3-20 6 17 5-8 8 3-12-23Z"/>
    <circle cx="78" cy="51" r="17" class="sheet"/>
    <circle cx="78" cy="51" r="14" stroke-dasharray="1 2" stroke-width="3"/>
    <circle cx="78" cy="51" r="10" class="solid"/>
    <path d="m73 51 3 3 7-7" stroke="white" stroke-width="2.5"/>
    </g>
    </svg>`;
  function vereditos(lista) {
    const contar = estado => lista.filter(c => c.estado === estado).length;
    const negativas = contar("negativa"), positivas = contar("positiva");
    if (!negativas && !positivas) return [];
    return [
      { n: negativas, rotulo: " " + plural(negativas, "negativa") + " e " },
      { n: positivas, rotulo: " " + plural(positivas, "positiva") },
    ];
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
      ${cabecalho("certificate", arteCertidoes)}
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
        return { titulo: porExtenso(itens.length, estado), lista: itens };
      }).filter(g => g.lista.length);
      const pdfs = lista.filter(c => c.pdf).length;
      const totais = vereditos(lista);
      const titulo = totais.length ? "" : lista.length ? porExtenso(lista.length, "indeterminada")
        : sem.length ? "Nada encontrado" : this.dados.situacao;
      return { folhas, positivas, grupos, vazias: sem, totais, titulo, sucesso: !!lista.length,
        apoio: pdfs ? porExtenso(pdfs, "PDF disponível", "PDFs disponíveis") : "" };
    }
    aoMontar(el) {
      super.aoMontar(el);
      for (const a of el.querySelectorAll("[data-pdf]")) a.href = a.dataset.pdf;
    }
  }

  const arteDividas = `<svg class="ilustraFamilia" width="50" height="42" aria-hidden="true" viewBox="0 0 108 90" fill="none" stroke="currentColor" stroke-width="1.45" stroke-linejoin="round" stroke-linecap="round">
    <g transform="rotate(-9 50 50)">
    <path class="wash" d="M12 24h70v48H12z"/>
    <path class="sheet" d="M17 19h70v48H17z"/>
    <path d="M22 25h60v36H22Z"/>
    <circle cx="52" cy="43" r="14" class="wash"/>
    <path d="M54 35c-9-3-11 8-2 8s6 11-3 7m3-19v23M27 30h6m38 25h6" stroke-width="2"/>
    </g>
    <g class="lift">
    <rect x="57" y="31" width="36" height="51" rx="5" class="solid"/>
    <rect x="62" y="36" width="26" height="11" rx="2" class="sheet"/>
    <path stroke="white" stroke-width="3" d="M64 55h3m7 0h2m7 0h3M64 64h3m7 0h2m7 0h3M64 73h3m7 0h2m7 0h3"/>
    </g>
    </svg>`;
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
      ${cabecalho("wallet", arteDividas)}
      <sc-if value="{{incompleta}}"><p class="apoio">A soma considera apenas os valores informados.</p></sc-if>
      <sc-if value="{{barra.length}}">
        <div class="barraCredores" role="list" aria-label="Valores por Credor">
          <sc-for list="{{barra}}" as="b">
            <span class="{{b.cor}}" role="listitem" data-parte="{{b.valor}}" title="{{b.descricao}}" aria-label="{{b.descricao}}"></span>
          </sc-for>
        </div>
      </sc-if>
      <sc-for list="{{abertas}}" as="d">
        <article class="cartaoResultado dividaAberta {{d.cor}}">
          <header>${marca("d.fonte")}<h4>{{d.rotulo}}</h4></header>
          <dl class="camposFonte">
            ${campo(icon("wallet") + "Valor", "d.reais", "valorDivida")}${dado("Desde", "d.desde", "calendar")}
            ${dado("Cartório", "d.cartorio", "registro")}${dado("Credor", "d.orgao", "registro")}
            ${dado("Origem", "d.origem", "doc")}${dado("Cidade", "d.cidade", "pin")}${dado("Estado", "d.uf", "flag")}
          </dl>
        </article>
      </sc-for>
      ${semResultados}
    </div>`;
    valores() {
      const { dividas, resumo } = this.dados.detalhe;
      const porCredor = new Map();
      const cores = ["carmim", "ambar", "azul", "violeta"];
      const abertas = dividas.filter(d => !d.nada).map(d => {
        const protesto = d.fonte === "protestos";
        const item = { ...d, rotulo: nomeFonte(d), reais: dinheiro(d.valor),
          cartorio: protesto ? d.credor : "", orgao: protesto ? "" : d.credor };
        if (d.credor) {
          if (!porCredor.has(d.credor)) porCredor.set(d.credor, { valor: 0, cor: cores[porCredor.size % cores.length] });
          const credor = porCredor.get(d.credor);
          if (Number.isFinite(d.valor)) credor.valor += Math.round(d.valor * 100);
          item.cor = credor.cor;
        }
        return item;
      });
      const barra = [...porCredor].filter(([, b]) => b.valor > 0).map(([nome, b]) => ({
        ...b, descricao: nome + " com " + dinheiro(b.valor / 100),
      }));
      const vazias = dividas.filter(d => d.nada).map(d => ({
        ...d, nome: nomeFonte(d), data: dataDaConsulta(d.data), texto: abertas.length ? "Nada em aberto" : "Nada encontrado",
      }));
      const valor = resumo.total_aberto, reais = dinheiro(valor);
      const titulo = reais ? " em aberto" : abertas.length ? porExtenso(abertas.length, "dívida") : "Nada encontrado";
      const apoio = resumo.credores ? "Em " + porExtenso(resumo.credores, "credor", "credores") : "";
      const incompleta = reais && abertas.some(d => !d.reais);
      return { abertas, barra, vazias, valor, reais, titulo, apoio, incompleta, sucesso: !this.dados.orientacao };
    }
    aoMontar(el) {
      super.aoMontar(el);
      for (const faixa of el.querySelectorAll("[data-parte]")) faixa.style.flexGrow = Number(faixa.dataset.parte);
    }
  }

  const arteBens = `<svg class="ilustraFamilia" width="50" height="42" aria-hidden="true" viewBox="0 0 108 90" fill="none" stroke="currentColor" stroke-width="1.45" stroke-linejoin="round" stroke-linecap="round">
    <path d="M5 65 56 38 103 60 52 87Z" class="wash"/>
    <path d="M8 58 55 32 102 54 54 81Z" class="sheet"/>
    <path d="m14 61 48-26m-20 39 46-26M29 47l43 23M51 35l45 22" opacity=".5"/>
    <path class="wash" d="M30 36v20l27 14 26-14V34L56 19Z"/>
    <path class="sheet" d="m30 36 26-13 1 47-27-14Z"/>
    <path class="solid" d="m22 34 27-26 26 12 16 19-7 3-29-14L29 41Z"/>
    <path class="sheet" d="M30 40 49 15 68 41 56 47 40 40Z"/>
    <path class="wash" d="M30 40 49 15 60 39 56 45Z"/>
    <path d="m49 8 17 22 25 9M38 60V45l10 5v15M64 49l12-6v11l-12 6Z"/>
    <path d="m45 14 8 2 17 20-13 8-29-8Z" class="solid"/>
    <path class="sheet" d="m30 38 16-17 11 24Z"/>
    <path class="solid" d="m42 29 6 2v6l-6-2Z"/>
    </svg>`;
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
        descricao: n ? porExtenso(n, "imóvel", "imóveis") + " em " + sigla : sigla };
    });
  }
  const mapa = pequeno => `<div class="mapaBens ${pequeno ? "miniatura" : "varrendo"}">
    ${pequeno ? "" : '<i class="varreduraBens" aria-hidden="true"></i>'}
    <div class="estadosBens" role="group" aria-label="Imóveis por Estado">
      <sc-for list="{{estados}}" as="e">
        <span class="{{e.classe}}" title="{{e.descricao}}">{{e.sigla}}<sc-if value="{{e.n}}"><b>{{e.n}}</b></sc-if></span>
      </sc-for>
    </div>
  </div>`;
  const manutencao = `<sc-if value="{{manutencao}}">
    <div class="manutencaoBens"><b>${carro}Veículos</b><span>Em Manutenção</span></div>
  </sc-if>`;
  const percentual = valor => Number.isFinite(valor) ? valor.toLocaleString("pt-BR") + "%" : valor;
  const cnpj = numero => numero ? FichaMascaras.formatar("documento", String(numero)) : "";
  function empresas(lista) {
    return lista.map(e => ({ ...e, cnpj: cnpj(e.cnpj), nome: e.razao_social || cnpj(e.cnpj),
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

  class Bens extends ResultadoFontes {
    static molde = `<div class="resultadoFamilia resultadoBens">
      ${cabecalho("home", arteBens)}
      <sc-if value="{{imoveis.length}}">
        ${mapa(true)}
        <section class="cartaoResultado listaImoveis">
          <header>${marca("fonteImoveis")}<h4>Imóveis em Nome Dela</h4></header>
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
          <header>${marca("fonteEmpresas")}<h4>Empresas em que É Sócia</h4></header>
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
      const totais = [];
      function contar(n, um, varios) {
        if (!n) return;
        if (totais.length) totais.at(-1).rotulo += " e ";
        totais.push({ n, rotulo: " " + plural(n, um, varios) });
      }
      contar(imoveis.length, "imóvel", "imóveis");
      contar(bens.empresas.length, "empresa");
      if (!totais.length) contar(veiculos.length, "veículo");
      return {
        fonteImoveis, fonteEmpresas, fonteVeiculos, imoveis, veiculos, estados: estados(imoveis), empresas: empresas(bens.empresas),
        indicio: bens.empresas.some(e => e.indicio), manutencao: bens.veiculos_manutencao,
        sucesso: !!totais.length, totais, titulo: totais.length ? "" : sem.length ? "Nada encontrado" : this.dados.situacao,
        apoio: bens.veiculos_manutencao && totais.length ? "Veículos em manutenção" : "", vazias: sem,
      };
    }
  }

  const arteMatricula = `<svg class="ilustraFamilia" width="50" height="42" aria-hidden="true" viewBox="0 0 108 90"
    fill="none" stroke="currentColor" stroke-width="1.65" stroke-linejoin="round" stroke-linecap="round">
    <path class="wash" d="m12 18 56-9 10 65-56 9Z"/>
    <path class="sheet" d="m22 9 56-6 7 67-56 6Z"/>
    <g transform="rotate(5 55 38)"><rect class="sheet" x="32" y="7" width="55" height="67" rx="2"/>
      <path d="M37 12h45v57H37ZM43 18h18m-18 5h14m-14 6h33m-33 6h24m-24 6h29m-29 6h21m-21 6h25m-25 6h12M69 17h7v7h-7Z"/>
    </g>
    <circle class="sheet" cx="70" cy="52" r="19"/><circle class="wash" cx="70" cy="52" r="15"/>
    <path d="m60 46 20 2m-21 4 21 2m-19 4 14 2"/><path class="solid" d="m80 68 6-5 15 16-6 6Z"/>
  </svg>`;
  const alertaOnus = icon("alerta", { alerta: "M10.3 4a2 2 0 0 1 3.4 0L22 18a2 2 0 0 1-1.7 3H3.7A2 2 0 0 1 2 18ZM12 9v4m0 4h.01" });
  const numeroRegistro = icon("numero", { numero: "M5 9h15M4 15h15M10 3 7 21M17 3l-3 18" });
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

  class Matricula extends ResultadoFamilia {
    static molde = `<sc-if value="{{lendo}}">${lendoMatricula}</sc-if>
      <sc-if value="{{entregue}}"><div class="resultadoFamilia resultadoMatricula">
        ${cabecalho("home", arteMatricula)}
        <div class="folhaMatricula">
          <a class="miniaturaMatricula" aria-label="Ver PDF da Matrícula" target="_blank" rel="noopener">${icon("doc")}</a>
          <dl class="camposFonte">
            ${campo(numeroRegistro + "Matrícula", "matricula")}${dado("Área", "area", "expandir")}${dado("Cidade", "cidade", "pin")}
          </dl>
        </div>
        <sc-if value="{{donos.length}}"><section class="cartaoResultado donosMatricula">
          <header><span class="iconeResultado">${icon("pessoa")}</span><h4>{{titulares}}</h4></header>
          <sc-for list="{{donos}}" as="p">
            <div class="linhaFonte"><span class="iniciaisMatricula" aria-hidden="true">{{p.iniciais}}</span>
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
        <sc-if value="{{pronta}}"><a class="grande explicada" target="_blank" rel="noopener">Ler a Matrícula Explicada</a></sc-if>
        <sc-if value="{{falhou}}"><p class="notaResultado aviso" role="status">Não foi possível ler este documento. O valor voltou para o saldo.</p></sc-if>
        <sc-if value="{{custo}}">
          <button class="grande pedirLeitura" type="button" aria-expanded="false">Ler a Matrícula, {{custo}}</button>
          <section class="notaResultado confirmarLeitura" hidden>
            <h4>Confirmar Leitura</h4>
            <p>Vamos descontar {{custo}} do saldo para ler esta matrícula com IA. Se a leitura falhar, o valor volta ao saldo.</p>
            <div class="acoesResultado">
              <button class="grande" type="button" data-cancelar>Cancelar</button>
              <button class="grande bp" type="button" data-confirmar>Confirmar, {{custo}}</button>
            </div>
          </section>
        </sc-if>
      </div></sc-if>
      <p class="apoio erroLeitura" role="alert" hidden></p>`;
    valores() {
      const m = this.dados.detalhe.matricula;
      const lendo = ["pendente", "processando"].includes(m.status);
      const donos = m.donos.map(p => ({
        ...p, nome: tituloEstudio(p.nome), iniciais: p.nome.trim().split(/\s+/).slice(0, 2).map(s => s[0]).join("").toUpperCase(),
      }));
      const onus = m.onus.map(o => ({
        ...o, campos: o.valor || o.desde, rotulo: tituloEstudio(o.tipo) + " em Aberto",
      }));
      return {
        ...m, titulo: "Matrícula Chegou", apoio: [m.cartorio, m.data].filter(Boolean).join(", "), sucesso: true,
        entregue: !lendo, lendo, pronta: m.status === "concluida", custo: dinheiro(m.preco),
        falhou: ["falhou", "ilegivel"].includes(m.status), donos, titulares: m.donas ? "Donas" : "Donos", onus,
      };
    }
    aoMontar(el) {
      const m = this.dados.detalhe.matricula;
      const capa = el.querySelector(".miniaturaMatricula");
      if (!capa) return;
      capa.href = m.pdf + "?preview=1";
      const img = new Image();
      img.alt = "";
      img.onload = () => capa.replaceChildren(img);
      img.src = m.pdf + "?miniatura=1";
      const link = el.querySelector(".explicada");
      if (link) link.href = "/app/matricula/leituras/" + m.leitura_id;
    }
  }

  const fontesRurais = {
    sigef_parcelas: "SIGEF", sigef_detalhes_parcela: "Registro no SIGEF", car_imovel: "CAR",
    car_demonstrativo: "Demonstrativo do CAR", sncr_ccir: "CCIR", cafir_imovel: "CAFIR",
  };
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
        const nome = fontesRurais[f.chave] || f.nome;
        const fila = f.estado === "aguardando_retorno" || f.texto === "Na fila";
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

  const arteRural = `<svg class="ilustraFamilia" viewBox="0 0 108 90" fill="none" aria-hidden="true" stroke="currentColor" stroke-linejoin="round" stroke-linecap="round">
    <rect class="wash" x="5" y="61" width="98" height="17" rx="4"/>
    <path class="sheet" d="m9 53 23-35 36-8 22 17-6 30-48 12Z"/>
    <path d="m40 17-19 40m29-43L30 61m30-49L40 64M69 12 51 62m26-42L62 60m23-35L73 57M12 68v9m9-6v6m9-6v6m9-6v6m9-9v9m9-6v6m9-6v6m9-6v6m9-6v6m9-9v9" opacity=".55"/>
    ${[[9, 53], [32, 18], [68, 10], [90, 27], [84, 57], [36, 69]].map(([x, y]) => `<circle class="solid" cx="${x}" cy="${y}" r="3.8"/>`).join("")}
  </svg>`;
  const folhaRural = icon("folha", { folha: "M3 21 14 10M5 18C-1 3 16 8 21 3c1 11-1 20-16 15Z" });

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
      ${cabecalho("rural", arteRural)}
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
      <sc-if value="{{voltar}}"><button type="button" class="acaoFicha listaParcelas">${icon("back")}Ver Todas as Parcelas</button></sc-if>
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
      <sc-if value="{{codigo}}"><button type="button" class="grande" data-pedir-parcela="{{codigo}}">Consultar Detalhes no SIGEF</button></sc-if>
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
      const avisos = this.dados.fontes.filter(f => (f.tom === "aviso" || f.texto === "Nada encontrado") &&
        !(fila && mesmaFonte(f, "sncr_ccir"))).map(f => ({ nome: fontesRurais[f.chave] || f.nome, texto: f.texto }));
      this.contorno = contorno(i.geometria);
      return {
        imoveis, listar, voltar: varias && !listar, mais: listar && rural.mais_paginas, mapa: this.contorno,
        sucesso: !!imoveis.length, titulo: listar ? imoveis.length + " Parcelas" : i.nome || "Imóvel Rural",
        apoio: titulares.length ? "Em nome de " + new Intl.ListFormat("pt-BR").format(titulares) : "",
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
