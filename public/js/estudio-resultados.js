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

  const cabecalho = simbolo => `<header class="cabResultado">
    <span class="arteResultado">${icon(simbolo)}<sc-if value="{{sucesso}}"><i>${icon("check")}</i></sc-if></span>
    <div><h3><sc-for list="{{totais}}" as="t"><span data-total>{{t.n}}</span>{{t.rotulo}}</sc-for>{{titulo}}</h3>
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
      const numeros = [...el.querySelectorAll("[data-total]")].map(no => [no, Number(no.textContent)]);
      if (!numeros.length) return;
      const inicio = performance.now();
      const subir = agora => {
        if (!el.isConnected) return;
        const fracao = Math.min(1, Math.max(0, (agora - inicio) / 650));
        for (const [no, n] of numeros) no.textContent = Math.round(n * (1 - (1 - fracao) ** 3));
        if (fracao < 1) requestAnimationFrame(subir);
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

  definir("processando:localizar", Localizando);
  definir("processando:processos", BuscaNacional);
  definir("resultado:localizar", Contatos);
  definir("resultado:processos", Processos);
})();
