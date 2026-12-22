"use strict";

// Um envio pode ter um lote comum e outro exclusivo da Busca Nacional.
// Cada um mantém seu próprio status. O relógio, a reconexão e a pílula são do pedido.
window.estudioPacote = function ({ resumo, lerStatus, lerDetalhe }) {
  function iniciar(lote) {
    const partes = new Map();
    for (const g of lote.pacote) {
      const nacional = g.fontes.includes("busca_processual_nacional");
      const id = nacional ? lote.nacionalId : lote.id;
      if (!partes.has(id)) partes.set(id, { id, nacional, fontes: [], dados: { final: false } });
    }
    lote.partes = [...partes.values()];
    return juntar(lote);
  }

  async function lerParte(parte, signal, buscarMotivo) {
    if (parte.dados.final) return parte;
    const r = await lerStatus(parte.id, signal);
    if (!r || signal.aborted) return;
    if (r.success === false || (r.consulta_lote_id != null && Number(r.consulta_lote_id) !== parte.id) ||
        r.rede?.total_alvos > 1 || r.rede?.alvos?.length > 1) throw Error("Lote do pacote inválido");
    const dados = resumo(parte, r);
    const { final, fontes, erro } = dados;
    const recebidas = fontes.filter(f => f.respondida).map(f => f.chave).sort().join("|");
    // As contagens da rede bastam para os tribunais em andamento.
    // O detalhe nacional só é lido uma vez, no fim. No comum, a cada nova resposta.
    if (!erro && (final || (!parte.nacional && (recebidas || buscarMotivo) && recebidas !== parte.lidas))) {
      const limite = AbortSignal.any([signal, AbortSignal.timeout(8000)]);
      const detalhe = await lerDetalhe({ id: parte.id, dados: {} }, limite);
      if (signal.aborted) return;
      if (detalhe || final) {
        parte.detalhe = detalhe;
        parte.lidas = recebidas;
      }
    }
    parte.rede = r.rede;
    parte.dados = dados;
    return parte;
  }

  function grupo(lote, item) {
    const nacional = item.fontes.includes("busca_processual_nacional");
    const parte = lote.partes.find(p => p.nacional === nacional);
    const { rede, detalhe } = parte;
    const alvo = rede?.alvos?.[0];
    const daFamilia = f => nacional || item.fontes.includes(f.chave) || item.fontes.includes(f.executada);
    const fontes = (alvo?.fontes || []).filter(daFamilia);
    const respostas = (parte.dados.fontes || []).filter(daFamilia);
    const espera = respostas.some(f => f.estado === "aguardando_retorno" || f.estado === "em_emissao");
    const total = nacional ? respostas.length : item.fontes.length;
    const feitas = respostas.filter(f => f.respondida || (!espera && f.tom === "aviso")).length;
    const completa = total > 0 && feitas === total && !espera;
    const final = parte.dados.final || (!nacional && completa);
    const erro = final && (!completa || respostas.every(f => f.texto === "Falhou"));
    const status = erro ? "erro" : final ? "finalizado" : "processando";
    const info = {
      ...item, id: parte.id, nacional, inicio: lote.inicio,
      url: "/app/consulta/lote/" + parte.id, fontes: [item.titulo],
    };
    const dados = resumo(info, { status, rede: { ...rede, status, alvos: alvo ? [{ ...alvo, fontes }] : [] } });
    if (!fontes.length && respostas.length) dados.fontes = respostas;
    if (final && detalhe) {
      const { sem_resultados = [] } = detalhe.resumo;
      const recorte = { ...detalhe.resumo, sem_resultados: sem_resultados.filter(f => f.familia === item.familia) };
      dados.detalhe = { ...detalhe, resumo: recorte };
      if (item.familia === "localizar") {
        // A Base Privada de Vínculos pode ter devolvido contatos no mesmo lote da Quod.
        const contatos = detalhe.contatos.filter(c => !c.fonte || item.fontes.includes(c.fonte));
        dados.detalhe.contatos = contatos;
        for (const tipo of ["endereco", "telefone", "email"]) recorte[tipo + "s"] = contatos.filter(c => c.tipo === tipo).length;
      }
    }
    return { ...info, chaves: item.fontes, dados, feitas, total };
  }

  function juntar(lote) {
    const grupos = lote.pacote.map(g => grupo(lote, g));
    const final = lote.partes.every(p => p.dados.final);
    const erro = grupos.every(g => g.dados.erro);
    // Casos conta fontes. Uma chave que aparece em Bens e Vínculos foi executada uma vez.
    const fontes = [...new Map(grupos.flatMap(g => g.dados.fontes).map(f => [f.chave || f.nome, f])).values()];
    const prontas = grupos.filter(g => g.dados.final).length;
    const motivo = lote.motivo || lote.partes.find(p => p.detalhe?.motivo)?.detalhe.motivo;
    return {
      grupos, final, fontes, erro, motivo: motivo?.replace(/\s*(?:·|—)\s*/g, ", "), prontas, inicio: lote.inicio,
      tela: final ? "resultado:pacote" : "processando:pacote",
      situacao: erro ? "A Consulta Falhou" : final ? "Consulta Concluída" : "Consultando",
      tom: erro ? "aviso" : "ok", quantidade: `${prontas} de ${grupos.length} Prontas`,
    };
  }

  async function ler(lote, signal) {
    const partes = await Promise.all(lote.partes.map(parte => lerParte(parte, signal, !lote.motivo)));
    if (signal.aborted || partes.some(p => !p)) return;
    const documentos = new Set(partes.map(p => p.rede?.alvos?.[0]?.documento?.replace(/\W/g, "")).filter(Boolean));
    if (documentos.size > 1) throw Error("Fichas diferentes no pacote");
    return { dados: juntar(lote), rede: partes[0].rede };
  }
  return { iniciar, ler };
};

(() => {
  const brl = new Intl.NumberFormat("pt-BR", { style: "currency", currency: "BRL" });
  const lista = new Intl.ListFormat("pt-BR");
  const plural = (n, um, varios) => n + " " + (n === 1 ? um : varios);
  const artes = { localizar: "nome", processos: "processo", bens: "placa" };
  const motivos = { "Cobrança de Dívida": "dividas", "Localizar Parte de Processo": "nome", "Análise de Risco": "certidoes" };

  function ilustrar(el) {
    const modulo = document.getElementById("consultasAssets").dataset.ilustracoes;
    window.carregarModuloEstudio(modulo).then(({ ilustracoes }) => {
      // Somente ilustrações do módulo local, nunca marcação recebida do lote.
      for (const lugar of el.querySelectorAll("[data-arte]"))
        lugar.innerHTML = ilustracoes[lugar.dataset.arte] || ilustracoes.cpf;
    }).catch(() => {
      for (const lugar of el.querySelectorAll("[data-arte]")) lugar.innerHTML = window.iconeEstudio("doc");
    });
  }

  function achado(g) {
    const { dados: d, familia } = g;
    if (!d.final) {
      if (d.fontes.some(f => f.estado === "aguardando_retorno")) return ["Na Fila", "ambar"];
      if (d.fontes.some(f => f.estado === "em_emissao") || Date.now() - d.inicio >= 120000) return ["Espera Longa", "ambar"];
      if (d.fontes.every(f => f.estado === "espera")) return ["Na Fila", "ambar"];
      return ["Consultando", "andando"];
    }
    if (d.erro) return ["Falhou", "vermelho"];
    const r = d.detalhe?.resumo, credito = d.detalhe?.credito;
    if (familia === "credito" && Number.isFinite(credito?.score?.valor)) return ["Score " + credito.score.valor, "ambar"];
    if (familia === "dividas" && r?.total_aberto > 0) return [brl.format(r.total_aberto), "vermelho"];
    if (familia === "certidoes" && r?.positivas) return [plural(r.positivas, "Positiva", "Positivas"), "vermelho"];
    if (d.fontes.some(f => f.tom === "aviso")) return ["Com Ressalvas", "ambar"];
    if (familia === "certidoes" && r?.negativas) return [plural(r.negativas, "Negativa", "Negativas"), "verde"];
    if (d.vazio || (d.fontes.length && d.fontes.every(f => f.texto === "Nada encontrado")))
      return ["Nada Encontrado", "neutro"];
    if (r) {
      if (familia === "bens") {
        const itens = [r.imoveis && plural(r.imoveis, "Imóvel", "Imóveis"),
          r.empresas && plural(r.empresas, "Empresa", "Empresas"), r.veiculos && plural(r.veiculos, "Veículo", "Veículos")];
        if (itens.some(Boolean)) return [lista.format(itens.filter(Boolean)), "verde"];
      }
      if (familia === "dividas" && r.dividas) return [plural(r.dividas, "Dívida", "Dívidas"), "ambar"];
      if (familia === "processos" && r.processos) return [plural(r.processos, "Processo", "Processos"), "verde"];
      if (familia === "localizar") {
        const n = r.enderecos + r.telefones + r.emails;
        if (n) return [plural(n, "Contato", "Contatos"), "verde"];
      }
    }
    return [d.quantidade ? tituloEstudio(d.quantidade) : "Pronta", "verde"];
  }

  function apresentar(g) {
    const [rotulo, tom] = achado(g);
    return { ...g, arte: artes[g.familia] || g.familia, rotulo, tom,
      valor: g.dados.final ? 1 : g.feitas ? g.feitas / g.total : null };
  }

  const cabecalho = `<header class="topoPacote">
    <span class="artePacote" data-arte="{{arte}}"></span>
    <div><h3>{{titulo}}</h3><span class="apoio" role="status">{{apoio}}</span></div>
  </header>`;

  class ConsultandoPacote extends EstudioTela.Processando {
    static molde = `<section class="pacoteEstudio consultandoPacote">${cabecalho}
      <ul class="familiasPacote"><sc-for list="{{grupos}}" as="g">
        <li data-grupo="{{g.familia}}" class="{{g.tom}}">
          <span class="arteGrupo" data-arte="{{g.arte}}"></span>
          <div><b>{{g.titulo}}</b>
            <progress value="{{g.valor}}" max="1" aria-label="{{g.titulo}}" aria-valuetext="{{g.rotulo}}"></progress>
          </div>
          <span class="seloPacote">{{g.rotulo}}</span>
        </li>
      </sc-for></ul>
      <p class="dicaPacote"><span><svg viewBox="0 0 24 24" aria-hidden="true">
        <path d="M9 18h6M10 22h4M9 15a3 3 0 0 0-1-2 6 6 0 1 1 8 0 3 3 0 0 0-1 2"/></svg></span>
        Cada família entra no quadro e na ficha assim que fica pronta. Pode fechar.</p>
    </section>`;
    aoMontar(el) {
      this.el = el;
      el.classList.add("motivoPrimeiro");
      ilustrar(el);
    }
    recebe(dados) {
      super.recebe(dados);
      ilustrar(this.el);
    }
    valores() {
      const { grupos, motivo, prontas, mensagem } = this.dados;
      const n = grupos.length;
      const contagem = prontas === n ? (n === 1 ? "Consulta Pronta" : `As ${n} Prontas`)
        : `${prontas} de ${n} Prontas`;
      return {
        titulo: motivo ? "Pacote para " + motivo : "Pacote de Consultas",
        arte: motivos[motivo] || "cpf", grupos: grupos.map(apresentar),
        apoio: mensagem === "Reconectando" ? "Reconectando" : contagem,
      };
    }
  }
  EstudioTela.definir("processando:pacote", ConsultandoPacote);

  const titulo = g => g.familia === "dividas" ? "Dívidas" : g.titulo;
  const valorScore = credito => [credito?.score?.valor, credito?.score?.faixa].filter(v => v != null).join(", ");
  function campos(g) {
    const detalhe = g.dados.detalhe;
    if (!detalhe || g.dados.erro) return [];
    const { resumo: r, bens, credito } = detalhe;
    const campo = (icone, rotulo, valor) => ({ icone, rotulo, valor: valor == null || valor === "" ? "Não Informado" : valor });
    switch (g.familia) {
      case "bens": {
        const estados = [...new Set(bens.imoveis.map(i => i.uf))];
        const onde = estados.length && estados.length <= 2 && estados.every(Boolean) ? " em " + lista.format(estados) : "";
        return [
          campo("home", "Imóveis", g.chaves.includes("pesquisa_previa_bens") ? r.imoveis + onde : "Não Consultados"),
          campo("predio", "Empresas", g.chaves.includes("participacao_societaria") ? r.empresas : "Não Consultadas"),
        ];
      }
      case "dividas":
        return [
          campo("wallet", "Em Aberto", Number.isFinite(r.total_aberto) ? brl.format(r.total_aberto) : g.vazia ? "Nada em Aberto" : null),
          campo("predio", "Credores", r.credores || (g.vazia ? 0 : null)),
        ];
      case "credito":
        return [campo("report", "Score", valorScore(credito)), campo("wallet", "Renda Presumida",
          credito?.renda?.faixa ?? (g.chaves.includes("renda_presumida") ? null : "Não Consultada"))];
      case "localizar":
        return [campo("pin", "Endereços", r.enderecos), campo("telefone", "Telefones", r.telefones),
          ...(r.emails ? [campo("email", "E-mails", r.emails)] : [])];
      case "certidoes":
        return [campo("certificate", "Negativas", r.negativas), campo("certificate", "Positivas", r.positivas),
          ...(r.indeterminadas ? [campo("clock", "Indeterminadas", r.indeterminadas)] : [])];
      case "processos":
        return [campo("processo", "Processos", r.processos), campo("predio", "Tribunais com Processos", r.tribunais_com_processo)];
      default:
        return [];
    }
  }

  function bloco(grupo) {
    const g = apresentar(grupo);
    g.vazia = g.rotulo === "Nada Encontrado";
    const alerta = g.tom === "vermelho";
    const ressalva = g.rotulo === "Com Ressalvas";
    const valores = campos(g);
    return {
      ...g, nome: titulo(g), valores, texto: !valores.length ? g.rotulo : null,
      classe: alerta ? "vermelho" : g.vazia ? "neutro" : ressalva ? "ambar" : "verde",
      sinal: alerta ? "Atenção" : ressalva || g.vazia ? g.rotulo : g.familia === "bens" && g.dados.detalhe?.resumo.imoveis ? "Achou" : "",
      icone: alerta ? "atencao" : g.simbolo,
    };
  }

  const cartao = `<article class="resumoGrupo {{g.classe}}" data-resumo="{{g.familia}}">
    <header><span data-icone="{{g.icone}}"></span><h4>{{g.nome}}</h4>
      <sc-if value="{{g.sinal}}"><span class="seloPacote">{{g.sinal}}</span></sc-if>
    </header>
    <sc-if value="{{g.texto}}"><p>{{g.texto}}</p></sc-if>
    <dl><sc-for list="{{g.valores}}" as="campo"><div>
      <dt><span data-icone="{{campo.icone}}"></span>{{campo.rotulo}}</dt><dd>{{campo.valor}}</dd>
    </div></sc-for></dl>
  </article>`;

  function colocarIcones(el) {
    const simbolos = {
      atencao: "M10.3 3.9a2 2 0 0 1 3.4 0l8 14.1a2 2 0 0 1-1.7 3H4a2 2 0 0 1-1.7-3ZM12 9v4m0 4h.01",
      predio: "M4 21V3h10v18M14 9h6v12M2 21h20M8 7h2M8 11h2M8 15h2",
    };
    for (const lugar of el.querySelectorAll("[data-icone]")) {
      lugar.innerHTML = window.iconeEstudio(lugar.dataset.icone, simbolos);
    }
  }

  class ResumoPacote extends EstudioTela.Resultado {
    static molde = `<section class="pacoteEstudio resumoPacote">${cabecalho}
      <sc-for list="{{grupos}}" as="g">${cartao}</sc-for>
      <section class="abrirResultados"><h4>Abrir Cada Resultado</h4>
        <sc-for list="{{grupos}}" as="g"><button type="button" data-abrir-grupo="{{g.familia}}">
          <span class="arteGrupo" data-arte="{{g.arte}}"></span>
          <span><b>{{g.nome}}</b><span class="apoio">{{g.rotulo}}</span></span><span data-icone="arrow"></span>
        </button></sc-for>
      </section>
    </section>`;
    aoMontar(el) {
      el.classList.add("motivoPrimeiro");
      ilustrar(el);
      colocarIcones(el);
      if (this.dados.erro) return;
      const marca = document.createElement("span");
      marca.className = "prontoPacote";
      marca.innerHTML = window.iconeEstudio("check");
      el.querySelector(".topoPacote").prepend(marca);
    }
    valores() {
      const { grupos, motivo, pessoa } = this.dados;
      const nomes = lista.format(grupos.map(g => g.familia === "credito" ? "Crédito" : titulo(g)));
      return { titulo: motivo ? "Resumo para " + motivo : "Resumo do Pacote",
        apoio: nomes + (pessoa ? " de " + pessoa : ""), arte: motivos[motivo] || "cpf", grupos: grupos.map(bloco) };
    }
  }

  // Famílias sem molde próprio ainda podem abrir o recorte das fontes do pacote.
  class RecortePacote extends EstudioTela.Resultado {
    static molde = `<section class="resultadoFamilia pacoteEstudio">
      <sc-for list="{{grupos}}" as="g">${cartao}</sc-for>
      <ul class="fontes"><sc-for list="{{fontes}}" as="f">
        <li><b>{{f.nome}}</b><span>{{f.texto}}</span></li>
      </sc-for></ul></section>`;
    aoMontar(el) { colocarIcones(el); }
    valores() {
      const grupo = bloco(this.dados.grupo);
      return { grupos: [grupo], fontes: this.dados.fontes.map(f => ({
        ...f, texto: grupo.familia === "credito" && f.chave?.startsWith("credito_score_") &&
          grupo.dados.detalhe?.credito?.score ? grupo.rotulo : f.texto,
      })) };
    }
  }
  EstudioTela.definir("resultado:pacote", ResumoPacote);
  EstudioTela.definir("resultado:recortePacote", RecortePacote);

})();
