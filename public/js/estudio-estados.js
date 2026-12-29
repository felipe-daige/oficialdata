"use strict";

// A rede de fontes é a mesma nas consultas avulsas e nas telas de família.
// Apenas os moldes são HTML. O EstudioTela insere os valores como texto.
(() => {
  const visto = `<svg viewBox="0 0 24 24" width="14" height="14" fill="none" stroke="currentColor"
    stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m5 12 4 4L19 6"/></svg>`;

  function nomeFonte(f) {
    return f.nome.replace(/\s*,\s*/g, " ").replace(/ \/ [^:]+: Processos do (\d+º Grau).*/i, " $1");
  }

  function desfecho(f, processos) {
    if (f.estado === "espera") return "Aguardando Execução";
    if (f.tom !== "ok") return tituloEstudio(f.texto);
    if (f.quantidade > 0) {
      const item = processos ? "Processo" : "Resultado";
      return f.quantidade + " " + item + (f.quantidade === 1 ? "" : "s");
    }
    if (f.quantidade == null && /^(positiva|negativa)$/i.test(f.veredito)) return tituloEstudio(f.veredito);
    return tituloEstudio(f.texto);
  }

  class Fila extends EstudioTela.Processando {
    static molde = `<div class="estadoConsulta">
      <sc-if value="{{busca}}"><h3>{{busca}}</h3></sc-if>
      <sc-if value="{{placar}}"><span class="etiquetaEstado ambar" role="status">{{placar}}</span></sc-if>
      <ul class="fontesFila"><sc-for list="{{linhas}}" as="f">
        <li><b>{{f.nome}}</b><span class="{{f.classe}}">
          <sc-if value="{{f.ok}}"><span class="vistoEstado">${visto}</span></sc-if>
          <sc-if value="{{f.ativa}}"><span class="spin" aria-hidden="true"></span></sc-if>{{f.texto}}
        </span></li>
      </sc-for></ul>
      <sc-for list="{{pendentes}}" as="fonte">
        <sc-if value="{{busca}}"><p class="caixaEstado ambar"><b>{{fonte.sujeito}} não está respondendo.</b>
          Sua busca ficou na fila e roda sozinha quando {{fonte.pronome}} voltar. Avisamos no sino.</p></sc-if>
        <sc-if value="{{placar}}"><p class="caixaEstado">Quando {{fonte.objeto}} responder, o resultado entra aqui e na ficha. Você não paga de novo.</p></sc-if>
      </sc-for>
      <sc-if value="{{reconectando}}"><p class="apoio" role="status">Reconectando</p></sc-if>
    </div>`;
    valores() {
      const { tela, fontes, processos, mensagem } = this.dados;
      const parcial = tela === "parcial";
      const n = fontes.length;
      // Dois graus do TJSP são duas fontes do mesmo tribunal.
      const tribunais = new Set();
      const pendentes = new Map();
      const linhas = fontes.map(f => {
        const nome = nomeFonte(f);
        const tribunal = processos && f.sigla && nome.startsWith(f.sigla);
        if (tribunal) tribunais.add(f.sigla);
        if (f.estado === "aguardando_retorno") {
          const fonte = tribunal ? f.sigla : nome;
          pendentes.set(fonte, tribunal
            ? { sujeito: "O " + fonte, pronome: "ele", objeto: "o " + fonte }
            : { sujeito: "A fonte " + fonte, pronome: "ela", objeto: "a fonte " + fonte });
          return { nome, texto: parcial ? "Nova Tentativa Automática" : "Na Fila", classe: "etiquetaEstado ambar" };
        }
        return { nome, texto: desfecho(f, processos), ativa: f.ativa, ok: f.tom === "ok" };
      });
      const unidade = tribunais.size === n ? (n === 1 ? "Tribunal" : "Tribunais") : (n === 1 ? "Fonte" : "Fontes");
      return {
        busca: !parcial && "Procurando em " + n + " " + unidade,
        placar: parcial && fontes.filter(f => f.respondida).length + " de " + n + " Responderam",
        linhas, pendentes: [...pendentes.values()], reconectando: mensagem === "Reconectando",
      };
    }
  }
  EstudioTela.definir("fila", Fila);
  EstudioTela.definir("parcial", Fila);

  const fuso = "America/Sao_Paulo";
  function dataHora(iso, ano = false) {
    const data = new Date(iso);
    if (!iso || !Number.isFinite(data.getTime())) return "";
    const dia = data.toLocaleDateString("pt-BR", {
      timeZone: fuso, day: "2-digit", month: "2-digit", year: ano ? "numeric" : undefined,
    });
    return dia + " às " + data.toLocaleTimeString("pt-BR", { timeZone: fuso, hour: "2-digit", minute: "2-digit" });
  }

  function pedidos({ fontes, documentos = [] }, incluir = f => f.estado === "em_emissao") {
    return fontes.filter(incluir).flatMap(f => {
      const chave = f.chave.replace(/_direta$/, "");
      const itens = documentos.filter(d => d.chave === chave);
      const registro = chave.startsWith("registradores_") || chave === "pesquisa_previa_bens";
      const destino = chave === "registradores_matricula" || chave === "registradores_certidao"
        ? "Matrícula Pronta" : chave.includes("certidao") ? "Certidão Pronta" : "Documento Pronto";
      return (itens.length ? itens : [{}]).map(d => {
        const ate = dataHora(d.previsao_iso);
        const horas = Math.ceil((Date.parse(d.previsao_iso) - Date.now()) / 3600000);
        return {
          nome: f.nome, alvo: d.alvo, local: d.local, emitindo: f.estado === "em_emissao", destino, inicio: d.inicio, ate,
          prazo: registro ? "Prazo do Cartório" : "Prazo da Fonte",
          preparo: d.finalizando ? "Finalizando Entrega" : registro ? "Cartório Preparando" : "Em Emissão",
          faltam: !ate ? "" : d.atrasado || horas <= 0 ? "Prazo Ultrapassado" : horas === 1 ? "Falta 1 h" : "Faltam " + horas + " h",
        };
      });
    });
  }

  class Emissao extends EstudioTela.Processando {
    static molde = `<div class="estadoConsulta">
      <sc-for list="{{pedidos}}" as="pedido">
        <sc-if value="{{varios}}"><h3>{{pedido.nome}}<span class="apoio">{{pedido.alvo}}</span></h3></sc-if>
        <sc-if value="{{pedido.ate}}">
          <div class="prazoDocumento"><span class="arteFamilia" data-arte="cartorio"></span>
            <div><span class="apoio">{{pedido.prazo}}</span>
            <b>{{pedido.faltam}}</b><span class="apoio">Até {{pedido.ate}}</span></div>
          </div>
        </sc-if>
        <ol class="etapasDocumento">
          <li><span class="bolinha">${visto}</span><div><b>Pedido Enviado e Recebido</b>
            <sc-if value="{{pedido.inicio}}"><span class="apoio">{{pedido.inicio}}</span></sc-if></div></li>
          <li aria-current="step"><span class="bolinha"></span>
            <div><b>{{pedido.preparo}}</b><span class="apoio">Pode fechar, avisamos no sino</span></div></li>
          <li><span class="bolinha"></span><b>{{pedido.destino}}</b></li>
        </ol>
      </sc-for>
      <sc-if value="{{reconectando}}"><p class="apoio" role="status">Reconectando</p></sc-if>
    </div>`;
    valores() {
      const lista = pedidos(this.dados);
      return { pedidos: lista, varios: lista.length > 1, reconectando: this.dados.mensagem === "Reconectando" };
    }
  }
  EstudioTela.definir("emissao", Emissao);

  const horaCartorio = data => data.toLocaleTimeString("pt-BR", { timeZone: fuso, hour: "2-digit", minute: "2-digit" });
  class Cartorio extends EstudioTela.Processando {
    static molde = `<div class="estadoConsulta cenaCartorio">
      <h3 role="status">{{titulo}}</h3>
      <sc-for list="{{pedidos}}" as="p">
        <sc-if value="{{varios}}"><h3>{{p.nome}}<span class="apoio">{{p.alvo}}</span></h3></sc-if>
        <div class="jornadaCartorio {{fase}}">
          <div class="trilhoCartorio" aria-hidden="true"></div>
          <div class="parada"><span data-arte="voce"></span><b>Você</b><span>Pediu</span></div>
          <div class="parada"><span data-arte="central"></span><b>Central dos Cartórios</b><span>Encaminha</span></div>
          <div class="parada"><span data-arte="cartorioJornada"></span><b>Cartório</b><span>{{p.local}}</span></div>
          <div class="parada"><span data-arte="fichaPasta"></span><b>{{ficha}}</b><span>Guarda</span></div>
          <div class="selosCartorio">
            <sc-if value="{{p.emitindo}}"><span class="seloCartorio">{{p.enviado}}</span><span class="seloCartorio">Recebido</span></sc-if>
            <sc-if value="{{chegou}}"><span class="seloCartorio pronta">Pronta {{hora}}</span></sc-if>
          </div>
          <sc-if value="{{chegou}}"><span class="chegou" aria-hidden="true">${visto}</span></sc-if>
          <i class="papelCartorio" aria-hidden="true"></i>
        </div>
        <sc-if value="{{p.ate}}"><div class="prazoCartorio">
          <span class="apoio">Prazo do Cartório</span><b>{{p.faltam}}</b><span class="apoio">Até {{p.ate}}</span>
        </div></sc-if>
      </sc-for>
      <p class="apoio">{{apoio}}</p>
    </div>`;
    valores() {
      const { chegou, pessoa, mensagem } = this.dados;
      const lista = pedidos(this.dados, f => /^registradores_/.test(f.chave) && (f.ativa || f.estado === "em_emissao")).map(p => {
        const hora = p.inicio?.match(/(\d{2})[:h](\d{2})/);
        return { ...p, local: p.local || "Emite e Assina", enviado: hora ? "Enviado " + hora[1] + ":" + hora[2] : "Enviado" };
      });
      const emitindo = lista.some(p => p.emitindo);
      return {
        pedidos: lista, varios: lista.length > 1, ficha: pessoa ? "Ficha de " + pessoa : "Ficha",
        titulo: chegou ? "Matrícula Chegou" : emitindo ? "Cartório Preparando" : "Preparando o Pedido",
        fase: chegou ? "entregue" : emitindo ? "preparando" : "enviando",
        chegou, hora: chegou && horaCartorio(new Date()),
        apoio: chegou ? "Documento recebido." : mensagem === "Reconectando" ? mensagem : emitindo ? "Pode fechar, avisamos no sino." : mensagem,
      };
    }
  }
  EstudioTela.definir("processando:matricula", Cartorio);

  class NadaEncontrado extends EstudioTela.Resultado {
    static molde = `<div class="estadoConsulta">
      <div class="nadaConsulta">
        <span class="vistoEstado">${visto}</span>
        <h3>{{titulo}}</h3>
        <p class="apoio">{{busca}}</p>
      </div>
      <p class="caixaEstado">Isso também é informação. A data da busca fica no histórico de consultas.</p>
    </div>`;
    valores() {
      const { fontes, vazio } = this.dados;
      const quando = dataHora(vazio.fim, true);
      return {
        titulo: vazio.pessoa ? "Nada em Nome de " + vazio.pessoa : "Nada Consta",
        busca: "Procuramos em " + fontes.map(nomeFonte).join(" e ") + (quando ? " em " + quando : "") + ".",
      };
    }
  }
  EstudioTela.definir("vazio", NadaEncontrado);

  function andamento({ dados, fallback }) {
    if (fallback) return { rotulo: "Abrir Resultado" };
    if (dados.final) return dados.erro ? { rotulo: "Sem Resposta", tom: "ambar" } : { rotulo: "Pronta", tom: "pronta" };
    if (dados.tela === "fila" || dados.tela === "parcial") return { rotulo: "Na Fila", tom: "ambar" };
    if (dados.tela === "emissao") {
      const lista = pedidos(dados);
      if (lista.length === 1 && lista[0].ate) return { rotulo: "Até " + lista[0].ate.split(" ")[0] };
      return { rotulo: "Em Emissão" };
    }
    if (dados.progresso == null) return { rotulo: "Consultando" };
    return { barra: true, progresso: dados.progresso };
  }

  class Andamento extends EstudioTela.Processando {
    static molde = `<div class="estadoConsulta andamentoLotes">
      <sc-for list="{{linhas}}" as="l">
        <button type="button" data-lote="{{l.id}}">
          <b>{{l.nome}}</b>
          <sc-if value="{{l.rotulo}}"><span class="etiquetaEstado {{l.tom}}">{{l.rotulo}}</span></sc-if>
          <sc-if value="{{l.barra}}"><span class="percentual">{{l.progresso}}%</span></sc-if>
          <sc-if value="{{l.titulo}}"><span class="apoio">{{l.titulo}}</span></sc-if>
          <sc-if value="{{l.barra}}"><progress aria-hidden="true" max="100" value="{{l.progresso}}"></progress></sc-if>
        </button>
      </sc-for>
    </div>`;
    valores() {
      const linhas = this.dados.itens.map(lote => {
        const nome = lote.apoio?.replace(/^Para /, "");
        return { id: lote.id, nome: nome || lote.titulo, titulo: nome && lote.titulo, ...andamento(lote) };
      });
      return { linhas };
    }
  }
  EstudioTela.definir("andamento", Andamento);
})();
