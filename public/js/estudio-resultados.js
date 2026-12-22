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
    <div><h3>{{prefixo}}<sc-if value="{{reais}}"><span data-reais="{{valor}}">{{reais}}</span></sc-if><sc-for list="{{totais}}" as="t"><span data-total>{{t.n}}</span>{{t.rotulo}}</sc-for>{{titulo}}</h3>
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
      ${cabecalho("home", arteBens)}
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

  const arteVinculos = `<svg class="ilustraFamilia" viewBox="0 0 108 90" aria-hidden="true" fill="none" stroke-linecap="round" stroke-linejoin="round">
    <ellipse cx="54" cy="45" rx="44" ry="39" stroke-dasharray="3 3"/><path d="m20 62 34-42 34 42Z"/>
    <circle class="solid" cx="54" cy="21" r="17"/><path d="M47 31V12h10v19m0-13h5v13m-12-14h4m-4 5h4m-4 5h4"/>
    <circle class="sheet" cx="20" cy="62" r="17"/><circle cx="20" cy="58" r="5"/><path d="M11 71a9 8 0 0 1 18 0"/>
    <circle class="sheet" cx="88" cy="62" r="17"/><circle cx="88" cy="58" r="5"/><path d="M79 71a9 8 0 0 1 18 0"/>
  </svg>`;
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
        nos.push({ nome: e.razao_social || cnpj(e.cnpj), dado: e.situacao, posicao,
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
    const nome = (empresa ? item.razao_social : item.nome) || "";
    const documento = completo ? FichaMascaras.formatar("documento", doc) : valor;
    return { ...item, nome, documento, tipo: empresa || doc.length === 14 ? "CNPJ" : "CPF",
      iniciais: nome.split(/\s+/).slice(0, 2).map(t => t[0]).join("").toUpperCase(),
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
        <span class="avatarVinculo" aria-hidden="true">${lista === "empresas" ? icon("empresa") : "{{item.iniciais}}"}</span>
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
      ${cabecalho("rede", arteVinculos)}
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
      if (pj) contar(v.socios.length, "sócio");
      contar(v.empresas.length, pj ? "outra empresa" : "empresa", pj ? "outras empresas" : "empresas");
      contar(v.parentes.length, "parente");
      const sem = vazias(dados, ["cadastro", "participacao_societaria", "vinculos_societarios", "investigativa_cpf"]);
      const sucesso = !!(totais.length || empresa);
      return {
        sucesso, totais, titulo: totais.length ? "" : empresa?.razao_social || (sucesso ? "Dados da Empresa" : "Nada encontrado"),
        apoio: totais.length ? empresa?.razao_social : "", vazias: sem,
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

  const arteCredito = `<svg class="ilustraFamilia" viewBox="0 0 108 90" aria-hidden="true" fill="none" stroke-linecap="round" stroke-linejoin="round">
    <path class="sheet" d="M10 68a44 44 0 1 1 88 0Z"/><path class="wash" d="M27 68a27 27 0 0 1 54 0Z"/>
    <path d="M3 75h102M54 24v8M32 30l4 7M16 46l7 4m53-20-4 7m20 9-7 4"/>
    <path d="m51 66 23-32-17 35Z" fill="currentColor"/><circle class="solid" cx="54" cy="68" r="6"/>
  </svg>`;
  const iconeScore = icon("score", { score: "M3 18a10 10 0 1 1 18 0M12 14l5-6m-4 6a1 1 0 1 1-2 0 1 1 0 0 1 2 0" });
  const mostrador = `<svg class="mostrador {{estadoScore}}" viewBox="0 0 260 150" aria-hidden="true">
    <path d="M30 132A100 100 0 0 1 80 45.4"/>
    <path d="M80 45.4A100 100 0 0 1 180 45.4"/>
    <path d="M180 45.4A100 100 0 0 1 230 132"/>
    <sc-if value="{{ponteiro}}"><g class="agulha" data-angulo="{{angulo}}">
      <line x1="130" y1="132" x2="130" y2="48" stroke-linecap="round"/>
      <circle cx="130" cy="132" r="9"/>
    </g></sc-if>
  </svg>`;
  const regua = `<div class="reguaRenda {{estadoRenda}}" aria-hidden="true">
    <sc-for list="{{classes}}" as="c"><span class="{{c.ativa}}">{{c.letra}}</span></sc-for>
    <sc-if value="{{cursor}}"><i class="cursorRenda"></i></sc-if>
  </div>`;
  const situacoes = `<sc-for list="{{situacoes}}" as="s">
    <article class="situacaoCredito {{s.tom}}">
      <span class="marcaFonte" data-orgao="{{s.fonte}}">
        <sc-if value="{{s.cpf}}">${icon("identidade")}</sc-if>
        <sc-if value="{{s.obito}}">${icon("pulso", { pulso: "M2 12h5l3-8 4 16 3-8h5" })}</sc-if>
      </span>
      <div><h4>{{s.rotulo}}</h4>
        <sc-if value="{{s.data}}"><span class="seloData">${icon("calendar")}{{s.data}}</span></sc-if>
        <sc-if value="{{s.falecimento}}"><p class="apoio">Data do Óbito</p><b>{{s.falecimento}}</b></sc-if>
      </div>
      <span class="seloCredito">{{s.valor}}</span>
    </article>
  </sc-for>`;
  const fontesScore = ["credito_score_pf", "credito_score_pj"];
  const anguloFaixa = new Map([["baixo", -60], ["médio", 0], ["alto", 60]]);
  function dadosCredito(dados) {
    const credito = dados.detalhe?.credito;
    const noLote = chave => dados.fontes.some(f => mesmaFonte(f, chave));
    const lido = item => item && (dados.final || recebeu(dados, item.fonte)) ? item : null;
    const score = lido(credito?.score), renda = lido(credito?.renda);
    const cpf = lido(credito?.cpf_situacao), obito = lido(credito?.obito);
    const vazios = vazias(dados, [...fontesScore, "renda_presumida"]).filter(lido);
    const semScore = vazios.find(v => fontesScore.includes(v.fonte));
    const semRenda = vazios.find(v => v.fonte === "renda_presumida");
    const aguardando = !dados.final && !dados.fontes.some(f => f.chave);
    const buscaScore = !dados.final && !score && !semScore && (aguardando || fontesScore.some(noLote));
    const buscaRenda = !dados.final && !renda && !semRenda && (aguardando || noLote("renda_presumida"));

    // A posição numérica exige os dois extremos. Sem escala só é possível
    // apontar a faixa qualitativa se ela veio explicitamente do bureau.
    const { minimo, maximo } = score?.escala || {};
    const escala = Number.isFinite(minimo) && Number.isFinite(maximo) && maximo > minimo &&
      score.valor >= minimo && score.valor <= maximo;
    const faixa = String(score?.faixa || "").toLocaleLowerCase("pt-BR");
    const angulo = escala ? (score.valor - minimo) / (maximo - minimo) * 180 - 90 : anguloFaixa.get(faixa);
    const grupo = /^([A-E])\d*$/i.exec(renda?.classe)?.[1].toUpperCase();
    const classes = [..."EDCBA"].map(letra => ({ letra, ativa: grupo === letra ? "selecionada" : "" }));
    const situacoes = [];
    const regular = /^regular$/i.test(cpf?.situacao);
    if (cpf || (!dados.final && noLote("cadastro_pf"))) situacoes.push({
      cpf: true, fonte: "cadastro_pf", rotulo: "Situação do CPF", data: dados.final && dataDaConsulta(cpf.data),
      valor: regular ? "Regular" : cpf?.situacao || "Aguardando", tom: regular ? "regular" : "",
    });
    if (obito || (!dados.final && noLote("obito"))) situacoes.push({
      obito: true, fonte: "obito", rotulo: "Registro de Óbito", data: dados.final && dataDaConsulta(obito.data),
      valor: !obito ? "Aguardando" : obito.consta ? "Com Registro" : "Sem Registro",
      tom: !obito ? "" : obito.consta ? "consta" : "regular", falecimento: obito?.consta && obito.data_obito,
    });
    const apoio = regular && obito?.consta === false
      ? (/^viv[ao]$/i.test(obito.situacao) ? "Viva e com CPF regular" : "CPF regular e sem registro de óbito") : "";
    return {
      score, renda, situacoes, apoio, semScore, semRenda, buscaScore, buscaRenda,
      temScore: !!(score || semScore || buscaScore), temRenda: !!(renda || semRenda || buscaRenda),
      angulo, ponteiro: buscaScore || Number.isFinite(angulo), escala,
      estadoScore: buscaScore ? "buscando" : !escala && anguloFaixa.has(faixa) ? "comFaixa" : "",
      classes, cursor: buscaRenda || !!grupo, estadoRenda: buscaRenda ? "buscando" : grupo ? "classe" + grupo : "",
      andamento: fonteEmCurso(dados),
    };
  }

  function apontarScore(el) {
    const ponteiro = el.querySelector(".agulha[data-angulo]");
    if (ponteiro) ponteiro.style.setProperty("--angulo", Number(ponteiro.dataset.angulo) + "deg");
  }
  class BuscandoCredito extends Processando {
    static molde = `<div class="buscaCredito">
      <sc-if value="{{temScore}}"><section class="buscaScore">
        ${mostrador}
        <h4>${iconeScore}Score de Crédito</h4>
        <sc-if value="{{buscaScore}}"><span class="apoio">Calculando</span></sc-if>
        <sc-if value="{{score}}"><b>{{score.valor}}</b></sc-if>
        <sc-if value="{{semScore}}"><span class="apoio">Resposta Recebida</span></sc-if>
      </section></sc-if>
      <sc-if value="{{temRenda}}"><section class="buscaRenda">
        <div><h4>${icon("wallet")}Renda Presumida</h4>
          <sc-if value="{{buscaRenda}}"><b>Calculando</b></sc-if>
          <sc-if value="{{renda.faixa}}"><b>{{renda.faixa}}</b></sc-if>
          <sc-if value="{{semRenda}}"><span class="apoio">Resposta Recebida</span></sc-if>
        </div>${regua}
      </section></sc-if>
      ${situacoes}
      ${andamento}
    </div>`;
    valores() { return dadosCredito(this.dados); }
    aoMontar(el) {
      this.el = el;
      apontarScore(el);
    }
    recebe(dados) {
      super.recebe(dados);
      apontarScore(this.el);
    }
  }

  const creditoVazio = campo => `<sc-if value="{{${campo}}}">
    <div class="creditoVazio">
      <strong>Nada encontrado</strong>
      <span>{{${campo}.nome}}</span>
      <sc-if value="{{${campo}.data}}"><span class="seloData">${icon("calendar")}{{${campo}.data}}</span></sc-if>
    </div>
  </sc-if>`;
  class Credito extends ResultadoFontes {
    static molde = `<div class="resultadoFamilia resultadoCredito">
      ${cabecalho("report", arteCredito)}
      <div class="cartoesCredito">
        <sc-if value="{{temScore}}"><section class="cartaoCredito dadosScore">
          <sc-if value="{{score}}">${mostrador}</sc-if>
          <h4>${iconeScore}Score de Crédito</h4>
          <sc-if value="{{score}}"><b data-total>{{score.valor}}</b>
            <sc-if value="{{score.faixa}}"><span class="seloCredito">{{score.faixa}}</span></sc-if>
            <sc-if value="{{escala}}"><p class="apoio">Escala de {{score.escala.minimo}} a {{score.escala.maximo}}</p></sc-if>
          </sc-if>
          ${creditoVazio("semScore")}
        </section></sc-if>
        <sc-if value="{{temRenda}}"><section class="cartaoCredito dadosRenda">
          <sc-if value="{{renda.classe}}"><div class="miniRegua">${regua}</div></sc-if>
          <h4>${icon("wallet")}Renda Presumida</h4>
          <sc-if value="{{renda.faixa}}"><b data-reais="{{reaisRenda}}">{{renda.faixa}}</b></sc-if>
          <sc-if value="{{renda.classe}}"><span class="seloCredito">Classe {{renda.classe}}</span></sc-if>
          ${creditoVazio("semRenda")}
        </section></sc-if>
      </div>
      ${situacoes}
    </div>`;
    valores() {
      const dados = dadosCredito(this.dados);
      const { score, renda, situacoes } = dados;
      const sucesso = !!(score || renda || situacoes.length);
      let titulo = sucesso ? "Crédito e Renda" : "Nada encontrado";
      if (score) titulo = renda?.classe ? " e renda de classe " + renda.classe : "";
      else if (renda) titulo = renda.classe ? "Renda de classe " + renda.classe : "Renda Presumida";
      // Uma faixa com dois valores pertence à fonte. Só animar uma quantia única em reais.
      const valor = /^R\$\s*(\d{1,3}(?:\.\d{3})*),(\d{2})$/.exec(renda?.faixa);
      const reaisRenda = valor ? Number(valor[1].replaceAll(".", "") + "." + valor[2]) : null;
      return { ...dados, sucesso, titulo, reaisRenda, prefixo: score ? "Score " : "",
        totais: score ? [{ n: score.valor, rotulo: "" }] : [] };
    }
    aoMontar(el) {
      super.aoMontar(el);
      apontarScore(el);
    }
  }

  definir("processando:credito", BuscandoCredito);
  definir("resultado:credito", Credito);
  definir("processando:vinculos", BuscandoVinculos);
  definir("resultado:vinculos", Vinculos);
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
