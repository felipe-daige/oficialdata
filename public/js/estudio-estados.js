"use strict";

// A rede de fontes é a mesma nas consultas avulsas e nas telas de família.
// Apenas os moldes são HTML. O EstudioTela insere os valores como texto.
(() => {
  const visto = `<svg viewBox="0 0 24 24" width="14" height="14" fill="none" stroke="currentColor"
    stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m5 12 4 4L19 6"/></svg>`;

  function desfecho(f, processos) {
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
      const { tela, fontes, familia, mensagem } = this.dados;
      const parcial = tela === "parcial";
      const processos = familia === "processos";
      const n = fontes.length;
      const unidade = processos ? (n === 1 ? "Tribunal" : "Tribunais") : (n === 1 ? "Fonte" : "Fontes");
      const pendentes = new Map();
      const linhas = fontes.map(f => {
        const nome = f.nome.replace(/\s*,\s*/g, " ").replace(/ \/ [^:]+: Processos do (\d+º Grau).*/i, " $1");
        if (f.estado === "aguardando_retorno") {
          const tribunal = processos && f.sigla && nome.startsWith(f.sigla);
          const fonte = tribunal ? f.sigla : nome;
          pendentes.set(fonte, tribunal
            ? { sujeito: "O " + fonte, pronome: "ele", objeto: "o " + fonte }
            : { sujeito: "A fonte " + fonte, pronome: "ela", objeto: "a fonte " + fonte });
          return { nome, texto: parcial ? "Nova Tentativa Automática" : "Na Fila", classe: "etiquetaEstado ambar" };
        }
        return { nome, texto: desfecho(f, processos), ativa: f.ativa, ok: f.tom === "ok" };
      });
      return {
        busca: !parcial && "Procurando em " + n + " " + unidade,
        placar: parcial && fontes.filter(f => f.respondida).length + " de " + n + " Responderam",
        linhas, pendentes: [...pendentes.values()], reconectando: mensagem === "Reconectando",
      };
    }
  }
  EstudioTela.definir("fila", Fila);
  EstudioTela.definir("parcial", Fila);
})();
