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

  const cartorio = `<svg width="92" height="77" aria-hidden="true" viewBox="0 0 108 90" fill="none" stroke="currentColor"
    stroke-width="1.45" stroke-linejoin="round" stroke-linecap="round">
    <path class="fundo" d="M8 82h92v5H8Z"/><path class="papel" d="M18 42h72v40H18Z"/>
    <path class="fundo" d="M25 47h8v31h-8ZM41 47h8v31h-8ZM59 47h8v31h-8ZM75 47h8v31h-8Z"/>
    <path d="M14 78h80"/><path class="telhado" d="M12 42 54 15l42 27Z"/>
    <circle class="papel" cx="54" cy="31" r="7.5"/><path d="M54 27v4.5l3 2"/>
    <rect class="papel" x="74" y="4" width="26" height="18" rx="2"/><path d="m74 5 13 9 13-9"/>
  </svg>`;

  function pedidos({ fontes, documentos = [] }) {
    return fontes.filter(f => f.estado === "em_emissao").flatMap(f => {
      const chave = f.chave.replace(/_direta$/, "");
      const itens = documentos.filter(d => d.chave === chave);
      const registro = chave.startsWith("registradores_") || chave === "pesquisa_previa_bens";
      const destino = chave === "registradores_matricula" || chave === "registradores_certidao"
        ? "Matrícula Pronta" : chave.includes("certidao") ? "Certidão Pronta" : "Documento Pronto";
      return (itens.length ? itens : [{}]).map(d => {
        const ate = dataHora(d.previsao_iso);
        const horas = Math.ceil((Date.parse(d.previsao_iso) - Date.now()) / 3600000);
        return {
          nome: f.nome, alvo: d.alvo, destino, inicio: d.inicio, ate,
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
          <div class="prazoDocumento">${cartorio}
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
        titulo: vazio.pessoa ? "Nada em Nome de " + vazio.pessoa : "Nada Encontrado",
        busca: "Procuramos em " + fontes.map(nomeFonte).join(" e ") + (quando ? " em " + quando : "") + ".",
      };
    }
  }
  EstudioTela.definir("vazio", NadaEncontrado);

  function andamento({ dados, fallback }) {
    if (fallback) return { rotulo: "Abrir Resultado" };
    if (dados.final) return dados.erro ? { rotulo: "Falhou", tom: "ambar" } : { rotulo: "Pronta", tom: "pronta" };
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
