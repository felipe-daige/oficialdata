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

  // Um grupo é uma família. A parte é o lote que traz as fontes dela, com as de todas as pessoas.
  function grupo(lote, item, parte) {
    const { rede, detalhe, nacional } = parte;
    const daFamilia = f => nacional || item.fontes.includes(f.chave) || item.fontes.includes(f.executada);
    const alvos = (rede?.alvos || []).map(a => ({ ...a, fontes: (a.fontes || []).filter(daFamilia) }));
    const fontes = alvos.flatMap(a => a.fontes);
    const respostas = (parte.dados.fontes || []).filter(daFamilia);
    const espera = respostas.some(f => f.estado === "aguardando_retorno" || f.estado === "em_emissao");
    const total = nacional ? respostas.length : item.fontes.length;
    const feitas = respostas.filter(f => f.respondida || (!espera && f.tom === "aviso")).length;
    const completa = total > 0 && feitas === total && !espera;
    const final = parte.dados.final || (!nacional && completa);
    const erro = final && (!completa || respostas.every(f => f.texto === "Falhou"));
    const status = erro ? "erro" : final ? "finalizado" : "processando";
    const info = {
      ...item, id: parte.id, nacional: nacional || item.fontes.includes("busca_processual_nacional"), inicio: lote.inicio,
      url: "/app/consulta/lote/" + parte.id, fontes: [item.titulo],
    };
    const dados = resumo(info, { status, rede: { ...rede, status, alvos } });
    if (!fontes.length && respostas.length) dados.fontes = respostas;
    // O recorte vale antes do fim: o palco anima o que já chegou.
    if (detalhe) {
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
    // As fontes cruas da rede guardam ordem, estado e hora: é por elas que a sequência anda.
    return { ...info, nacional, chaves: item.fontes, dados, brutas: fontes };
  }

  const rodando = f => f.estado === "processando" || f.estado === "consultando";
  const emAberto = f => rodando(f) || f.estado === "espera" || f.estado === "pendente";
  const comparar = (a, b) => a === b ? 0 : a < b ? -1 : 1;
  const maior = (lista, vazio) => lista.length ? Math.max(...lista) : vazio;
  // A ordem vem do servidor, nunca da memória. Uma família termina quando todas as fontes
  // dela responderam (a mesma conta do cabeçalho). O palco é a família da fonte em
  // processando de menor ordem, e fica enquanto não termina. A que só espera retorno ou
  // emissão não está sendo consultada: fica na fila, com o selo âmbar do achado.
  function encadear(grupos, anterior) {
    const abertos = grupos.filter(g => !g.dados.final);
    const candidatos = abertos.filter(g => g.brutas.some(emAberto));
    const ordem = g => Math.min(...g.brutas.filter(rodando).map(f => f.ordem ?? Infinity));
    const ativos = candidatos.filter(g => g.brutas.some(rodando)).sort((a, b) => comparar(ordem(a), ordem(b)));
    const fixo = candidatos.find(g => g.familia === anterior);
    // Uma família que entrou sem nada rodando cede o palco à que começou.
    const palco = fixo && (fixo.brutas.some(f => f.estado !== "espera") || !ativos.length) ? fixo
      : ativos[0] || candidatos[0] || null;
    const fim = g => maior(g.brutas.map(f => Date.parse(f.em)).filter(Number.isFinite), Infinity);
    const ultima = g => maior(g.brutas.map(f => f.ordem).filter(Number.isFinite), Infinity);
    const prontas = grupos.filter(g => g.dados.final).sort((a, b) => comparar(fim(a), fim(b)) || comparar(ultima(a), ultima(b)));
    return { palco, prontas, fila: abertos.filter(g => g !== palco) };
  }

  function encadeado(lote, grupos) {
    const ordem = encadear(grupos, lote.palco);
    lote.palco = ordem.palco?.familia;
    return ordem;
  }

  function juntar(lote) {
    const grupos = lote.pacote.map(g => {
      const nacional = g.fontes.includes("busca_processual_nacional");
      return grupo(lote, g, lote.partes.find(p => p.nacional === nacional));
    });
    const final = lote.partes.every(p => p.dados.final);
    const erro = grupos.every(g => g.dados.erro);
    // Casos conta fontes. Uma chave que aparece em Bens e Vínculos foi executada uma vez.
    const fontes = [...new Map(grupos.flatMap(g => g.dados.fontes).map(f => [f.chave || f.nome, f])).values()];
    const prontas = grupos.filter(g => g.dados.final).length;
    const motivo = lote.motivo || lote.partes.find(p => p.detalhe?.motivo)?.detalhe.motivo;
    return {
      grupos, final, fontes, erro, completar: !!lote.completar, motivo: motivo?.replace(/\s*(?:·|—)\s*/g, ", "), prontas, inicio: lote.inicio,
      pacote: true, encadeado: encadeado(lote, grupos),
      tela: final ? "resultado:pacote" : "processando:sequencia",
      situacao: erro ? "A Consulta Falhou" : final ? "Consulta Concluída" : "Consultando",
      tom: erro ? "aviso" : "ok", quantidade: `${prontas} de ${grupos.length} Prontas`,
    };
  }

  // Um lote comum de várias famílias, na mesma tela do pacote. A família de cada fonte
  // vem da rede; a que não tem tela própria entra em Outras Consultas.
  function sequencia(lote, r, detalhe) {
    const itens = new Map();
    for (const f of (r.rede?.alvos || []).flatMap(a => a.fontes || [])) {
      if (f.estado === "nao_aplicada") continue;
      const familia = f.familia || "outras";
      if (!itens.has(familia)) itens.set(familia, { familia, titulo: familiasEstudio.titulo(familia),
        simbolo: familiasEstudio.simbolo(familia), fontes: [] });
      if (!itens.get(familia).fontes.includes(f.chave)) itens.get(familia).fontes.push(f.chave);
    }
    const parte = { id: lote.id, nacional: false, rede: r.rede, detalhe: lote.varios ? null : detalhe, dados: resumo(lote, r) };
    const grupos = [...itens.values()].map(item => grupo(lote, item, parte));
    const prontas = grupos.filter(g => g.dados.final).length;
    const documento = String(r.rede?.alvos?.[0]?.documento || "").replace(/\W/g, "");
    const { final, fontes, erro, situacao, tom, mensagem } = parte.dados;
    return {
      final, fontes, erro, situacao, tom, mensagem, inicio: lote.inicio,
      grupos, prontas, encadeado: encadeado(lote, grupos), tela: "processando:sequencia",
      arte: !lote.varios && documento.length === 14 ? "cnpj" : "cpf", quantidade: `${prontas} de ${grupos.length} Prontas`,
    };
  }

  async function ler(lote, signal) {
    const partes = await Promise.all(lote.partes.map(parte => lerParte(parte, signal, !lote.motivo)));
    if (signal.aborted || partes.some(p => !p)) return;
    const documentos = new Set(partes.map(p => p.rede?.alvos?.[0]?.documento?.replace(/\W/g, "")).filter(Boolean));
    if (documentos.size > 1) throw Error("Fichas diferentes no pacote");
    return { dados: juntar(lote), rede: partes[0].rede };
  }
  return { iniciar, ler, sequencia };
};

(() => {
  const brl = new Intl.NumberFormat("pt-BR", { style: "currency", currency: "BRL" });
  const lista = new Intl.ListFormat("pt-BR");
  const plural = (n, um, varios) => n + " " + (n === 1 ? um : varios);
  const motivos = { "Cobrança de Dívida": "dividas", "Localizar Parte de Processo": "nome", "Análise de Risco": "certidoes" };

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
    if (d.vazio || (d.fontes.length && d.fontes.every(f => f.texto === "Nada Encontrado")))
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
    return { ...g, arte: EstudioTela.arte(g.familia), rotulo, tom };
  }

  const cabecalho = `<header class="topoPacote">
    <span class="artePacote" data-arte="{{arte}}"></span>
    <div><h3>{{titulo}}</h3><span class="apoio" role="status">{{apoio}}</span></div>
  </header>`;

  // A família sem tela própria mostra no palco a lista das suas fontes.
  class ListaPalco extends EstudioTela.Processando {
    static molde = `<ul class="fontes"><sc-for list="{{fontes}}" as="f">
      <li><b>{{f.nome}}<sc-if value="{{f.data}}"><small class="apoio">{{f.data}}</small></sc-if></b><span class="{{f.tom}}">
        <sc-if value="{{f.ativa}}"><span class="spin" aria-hidden="true"></span></sc-if>{{f.texto}}
      </span></li>
    </sc-for></ul>`;
  }

  // Linhas com data-chave: a que muda de lista nasce na outra e anima; as demais ficam.
  // O selo também tem chave, então um achado novo salta em vez de trocar seco.
  const selo = `<span class="lugarSelo"><span class="seloPacote {{g.tom}}" data-chave="{{g.rotulo}}"><sc-if value="{{g.ativa}}"><span class="spin" aria-hidden="true"></span></sc-if>{{g.rotulo}}</span></span>`;
  const linha = tipo => `<li class="linhaSequencia ${tipo}" data-chave="{{g.familia}}" data-grupo="{{g.familia}}"><span class="arteLinha arteFamilia" data-arte="{{g.arte}}"></span><b>{{g.titulo}}</b>${selo}</li>`;

  // Uma família de cada vez no palco, as prontas em cima e as que faltam embaixo.
  class Sequencia extends EstudioTela.Processando {
    static molde = `<section class="pacoteEstudio sequenciaEstudio">${cabecalho}
      <ul class="linhasSequencia" aria-label="Prontas"><sc-for list="{{prontas}}" as="g">${linha("pronta")}</sc-for></ul>
      <div class="lugarPalco"><sc-if value="{{palco}}"><section class="palco" data-chave="{{palco.familia}}" data-grupo="{{palco.familia}}" aria-label="Consultando {{palco.titulo}}">
        <div class="palcoTopo"><span class="artePalco arteFamilia" data-arte="{{palco.arte}}"></span>
          <div><span class="agoraLabel"><i class="pulso" aria-hidden="true"></i>Consultando Agora</span><h3>{{palco.titulo}}</h3></div>
        </div>
        <div class="cenaPalco" data-manter></div>
      </section></sc-if><sc-if value="{{pronto}}"><div class="prontoTudo" data-chave="pronto" role="status">
        <span class="ok"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="m5 12 5 5 9-10"/></svg></span>
        <h3>{{pronto}}</h3><p class="apoio">{{seguinte}}</p>
      </div></sc-if></div>
      <ul class="linhasSequencia" aria-label="A Seguir"><sc-for list="{{fila}}" as="g">${linha("fila")}</sc-for></ul>
    </section>`;
    aoMontar(el) {
      // A paleta do Motivo Primeiro continua na gaveta do pacote.
      if (this.dados.pacote) el.classList.add("motivoPrimeiro");
      this.el = el;
      this.encenar();
    }
    recebe(dados) {
      super.recebe(dados);
      this.encenar();
    }
    // O palco monta a tela da família uma vez e só repassa o status enquanto ela fica.
    encenar() {
      const lugar = this.el?.querySelector(".cenaPalco");
      const g = this.dados.encadeado.palco;
      if (!lugar || !g) return;
      const dados = this.dados.mensagem === "Reconectando" ? { ...g.dados, mensagem: "Reconectando" } : g.dados;
      if (this.cena?.lugar === lugar) return this.cena.tela.recebe(dados);
      const tela = EstudioTela.montar("processando:" + g.familia, dados, ListaPalco);
      lugar.replaceChildren(tela.el);
      this.cena = { lugar, tela };
    }
    valores() {
      const { grupos, motivo, prontas, mensagem, completar, pacote, encadeado } = this.dados;
      const n = grupos.length;
      const tudo = n > 0 && grupos.every(g => g.dados.final);
      const pronto = tudo ? (n === 1 ? "Consulta Pronta" : `As ${n} Prontas`) : "";
      // Na fila, a família que já roda diz Consultando; a que espera retorno, o selo do achado.
      const fila = g => {
        const retorno = g.dados.fontes.some(f => f.estado === "aguardando_retorno" || f.estado === "em_emissao");
        const roda = g.brutas.some(f => f.estado === "processando" || f.estado === "consultando");
        const [rotulo, tom] = retorno ? achado(g) : roda ? ["Consultando", "andando"] : ["Na Fila", "ambar"];
        return { ...g, arte: EstudioTela.arte(g.familia), ativa: tom === "andando", rotulo, tom };
      };
      return {
        titulo: !pacote ? "Consultas em Sequência" : completar ? "Completando a Ficha" : motivo ? "Pacote para " + motivo : "Pacote de Consultas",
        arte: pacote ? !completar && motivos[motivo] || "cpf" : this.dados.arte,
        apoio: mensagem === "Reconectando" ? "Reconectando" : pronto || `${prontas} de ${n} Prontas`,
        prontas: encadeado.prontas.map(apresentar),
        palco: encadeado.palco && { ...encadeado.palco, arte: EstudioTela.arte(encadeado.palco.familia) },
        fila: encadeado.fila.map(fila), pronto, seguinte: pacote ? "Abrindo o Resumo" : "Abrindo o Resultado",
      };
    }
  }
  EstudioTela.definir("processando:sequencia", Sequencia);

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
      colocarIcones(el);
      if (this.dados.erro) return;
      const marca = document.createElement("span");
      marca.className = "prontoPacote";
      marca.innerHTML = window.iconeEstudio("check");
      el.querySelector(".topoPacote").prepend(marca);
    }
    valores() {
      const { grupos, motivo, pessoa, completar } = this.dados;
      const nomes = lista.format(grupos.map(g => g.familia === "credito" ? "Crédito" : titulo(g)));
      return { titulo: completar ? "Resumo da Ficha" : motivo ? "Resumo para " + motivo : "Resumo do Pacote",
        apoio: nomes + (pessoa ? " de " + pessoa : ""), arte: !completar && motivos[motivo] || "cpf", grupos: grupos.map(bloco) };
    }
  }

  EstudioTela.definir("resultado:pacote", ResumoPacote);

})();
