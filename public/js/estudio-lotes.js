"use strict";

// Um acompanhamento por lote, independente da vida do catálogo e da gaveta.
window.estudioLotes = function (gaveta, icone, reabrir, invalidar, pedirMatriculas, { api, registrarNoCaso, request, proximoPasso, toast, familias } = {}) {
  const prefixo = "estudio:lote:" + document.body.dataset.account + ":";
  const resumos = "estudio:pacote:" + document.body.dataset.account + ":";
  const lotes = new Map();
  const pacote = window.estudioPacote({ resumo, lerStatus, lerDetalhe });
  const avisos = new EventTarget();
  // O quadro só acompanha os mesmos lotes da pílula. Não inicia outro polling
  // nem grava o documento, as fontes recebidas ou o resultado no navegador.
  function aviso(lote) {
    const { id, pessoaId, familia, assunto, url, dados } = lote;
    if (!pessoaId || !familia || lote.descobrir || lote.historico) return;
    return { id, pessoaId, familia, categoria: assunto || familia, url, final: dados.final, erro: dados.erro,
      situacao: dados.situacao, quantidade: dados.quantidade, fontes: dados.fontes };
  }
  function estados(lote, progresso) {
    // Casos mostra uma linha por pessoa. O quadro indexa cada família separadamente.
    if (!lote.pacote || progresso) return [aviso(lote)].filter(Boolean);
    return (lote.dados.grupos || []).map(g => aviso({
      ...lote, ...g, id: g.id + ":" + g.familia,
    })).filter(Boolean);
  }
  function publicar(lote, evento = "lote") {
    const total = aviso(lote);
    if (!total) return;
    avisos.dispatchEvent(new CustomEvent("progresso", { detail: total }));
    for (const estado of estados(lote, false)) {
      if (lote.pacote && estado.final) {
        lote.avisadas ??= new Set();
        if (lote.avisadas.has(estado.id)) continue;
        lote.avisadas.add(estado.id);
        invalidar?.();
      }
      if (estado.final || evento === "lote") avisos.dispatchEvent(new CustomEvent("lote", { detail: estado }));
    }
  }
  function observarLotes(receber, { progresso = false } = {}) {
    const aoMudar = e => receber(e.detail);
    const evento = progresso ? "progresso" : "lote";
    avisos.addEventListener(evento, aoMudar);
    for (const lote of lotes.values()) {
      for (const estado of estados(lote, progresso)) if (!estado.final) receber(estado);
    }
    return () => avisos.removeEventListener(evento, aoMudar);
  }
  const fontesRurais = {
    sigef_parcelas: "SIGEF", sigef_detalhes_parcela: "Registro no SIGEF", car_imovel: "CAR",
    car_demonstrativo: "Demonstrativo do CAR", sncr_ccir: "CCIR", cafir_imovel: "CAFIR",
  };
  const esperas = [2000, 4000, 8000];
  const porResposta = familia => ["certidoes", "dividas", "bens", "vinculos", "credito", "rural"].includes(familia);
  const temDetalhe = familia => porResposta(familia) || ["localizar", "processos", "matricula"].includes(familia);
  // A família do clique manda quando é uma família com tela própria. Senão, a
  // espera segue a única família das fontes que a rede devolveu (familiaTela).
  // O resultado continua só com lote.familia.
  const familiaDaEspera = lote => temDetalhe(lote.familia) ? lote.familia : lote.familiaTela;
  function cenaDaEspera(lote) {
    const familia = familiaDaEspera(lote);
    if (familia === "matricula") return; // A jornada depende do estado do pedido.
    if (familia && !lote.descobrir && EstudioTela.tem("processando:" + familia)) return familia;
  }
  const fontesDaRede = rede => (rede?.alvos || []).flatMap(a => a.fontes || []).filter(f => f.estado !== "nao_aplicada");
  // Até o job gravar a rede, as fontes confirmadas no pedido já dizem qual é a cena. Todas
  // na fila: nada aqui inventa andamento. A primeira rede de verdade toma o lugar delas.
  function comPrevistas(lote, r) {
    if (!lote.chaves?.length || lote.pacote || lote.descobrir || temDetalhe(lote.familia) ||
        fontesDaRede(r.rede).length || encerrou(r)) return r;
    const fontes = lote.chaves.map((chave, i) => ({ chave, nome: lote.fontes[i], estado: "espera", ordem: i + 1,
      familia: familiasEstudio.daFonte(chave.split(":")[0]) || null }));
    return { ...r, rede: { ...r.rede, alvos: [{ fontes }] } };
  }
  // Gravada uma vez, na primeira resposta com fontes na rede. Uma família só abre a
  // tela dela. Duas ou mais, contando as fontes sem família (Outras), entram uma
  // depois da outra, quando o clique não trouxe família nem pacote.
  function notarFamilia(lote, rede, previa = false) {
    const fontes = fontesDaRede(rede);
    // A cena prevista vale só até a rede, que pode trazer fontes a mais.
    if (lote.previa && !previa && fontes.length) {
      lote.previa = false;
      lote.familiaTela = undefined;
    }
    // A Busca Nacional na rede vale como a do clique: título e leitura a cada 5 s.
    if (!lote.pacote && !lote.nacional && fontes.some(f => [f.chave, f.executada].includes("busca_processual_nacional")))
      lote.nacional = true;
    if (lote.pacote || lote.familiaTela !== undefined || !fontes.length) return;
    const familias = new Set(fontes.map(f => f.familia || "outras"));
    const [familia] = familias;
    lote.familiaTela = familias.size === 1 && familia !== "outras" ? familia : null;
    lote.sequencia = familias.size > 1 && !temDetalhe(lote.familia) && !lote.descobrir;
    lote.previa = previa;
    try { salvar(lote); } catch { /* A família continua em memória. */ }
  }
  const pilulas = document.createElement("div");
  pilulas.className = "pilulas";
  pilulas.setAttribute("aria-live", "polite");
  document.body.append(pilulas);
  let aberto, resultadoVisto, veioDaPilula = false;
  const caminho = (id) => "/app/consulta/lote/" + id;
  // Sem conseguir mostrar na gaveta, a página própria do resultado lê o servidor de novo.
  function abrirPagina(lote) {
    gaveta.dispensar();
    location.assign("/app/investigacao/estudio#resultado/" + lote.id);
  }
  const nacional = "busca_processual_nacional";
  // Fonte de várias UFs chega como cnd_estadual:MG. A família é a da chave sem a UF.
  const semUf = chave => String(chave || "").split(":")[0];
  const tipoDoAlvo = rede => String(rede?.alvos?.[0]?.documento || "").replace(/\W/g, "").length === 14 ? "PJ" : "PF";
  const texto = (s) => String(s || "").replace(/\s*(?:·|—)\s*/g, ", ");

  // total_resultados conta fichas do lote. Só f.quantidade informa quantos itens a fonte achou.
  function linha(nome, f) {
    const estado = f.estado || f.status;
    if (["erro", "falha", "timeout"].includes(estado) || f.desfecho === "erro")
      return { nome, texto: "Sem Resposta", tom: "aviso" };
    if (["nao_aplicada", "aguardando_retorno", "em_emissao"].includes(estado) || f.desfecho === "indeterminado")
      return { nome, texto: texto(f.label) || "Aguardando Retorno", tom: "aviso" };
    if (["processando", "consultando"].includes(estado))
      return { nome, texto: "Consultando", tom: "andando", ativa: true };
    if (["recebida", "concluido", "sucesso", "finalizado", "vazio"].includes(estado)) {
      const n = f.quantidade;
      if (estado === "vazio" || n === 0 || /^(NADA_ENCONTRADO|SEM_RESULTADOS|NAO_ENCONTRADO)$/i.test(f.veredito))
        return { nome, texto: "Nada Consta", tom: "ok", quantidade: n === 0 ? 0 : null };
      if (Number.isInteger(n) && n > 0)
        return { nome, texto: "Achou " + n, tom: "ok", quantidade: n };
      return { nome, texto: "Resposta Recebida", tom: "ok" };
    }
    return { nome, texto: "Na Fila" };
  }

  function somarQuantidades(linhas) {
    if (!linhas.length || !linhas.every(x => Number.isInteger(x.quantidade))) return null;
    return linhas.reduce((soma, x) => soma + x.quantidade, 0);
  }

  // A mesma fonte em várias fichas ocupa uma linha. Só somamos contagens explícitas.
  function porFonte(lista) {
    const grupos = new Map();
    for (const f of lista) {
      const nome = f.chave === "investigativa_cpf" ? "Base Privada" : texto(tituloEstudio(f.nome || f.label || f.chave));
      const chave = f.chave || nome;
      if (!grupos.has(chave)) grupos.set(chave, []);
      const respondida = ["recebida", "concluido", "sucesso", "finalizado", "vazio"].includes(f.estado || f.status);
      grupos.get(chave).push({ ...linha(nome, f), chave, executada: f.executada, marca: f.marca,
        estado: f.estado, sigla: f.sigla, veredito: f.veredito, respondida, em: f.em });
    }
    return [...grupos.values()].map(grupo => {
      const [primeira] = grupo;
      if (grupo.length === 1) return primeira;
      const pendente = grupo.find(x => x.estado === "aguardando_retorno") ||
        grupo.find(x => x.estado === "em_emissao") || grupo.find(x => x.ativa) || grupo.find(x => !x.tom);
      if (pendente) return pendente;
      const quantidade = somarQuantidades(grupo);
      if (quantidade !== null) return { ...primeira, ...linha(primeira.nome, { estado: "recebida", quantidade }) };
      const respondida = grupo.every(x => x.respondida);
      if (grupo.every(x => x.texto === primeira.texto)) return { ...primeira, respondida, quantidade: null,
        veredito: grupo.every(x => x.veredito === primeira.veredito) ? primeira.veredito : null };
      const avisos = grupo.some(x => x.tom === "aviso");
      return { ...primeira, respondida, quantidade: null, veredito: null,
        texto: avisos ? "Com Ressalvas" : "Resposta Recebida", tom: avisos ? "aviso" : "ok" };
    });
  }

  function comprovantesDos(alvos) {
    const comprovantes = [];
    for (const alvo of alvos) {
      for (const f of alvo.fontes) {
        const id = f.resultado_id ?? alvo.resultado_id;
        if (!f.documento || !/^[\w-]+$/.test(f.documento) || !Number.isSafeInteger(id) || id <= 0) continue;
        comprovantes.push({
          nome: tituloEstudio(f.nome),
          url: "/app/consulta/resultado/" + id + "/comprovante/" + f.documento,
        });
      }
    }
    return comprovantes;
  }

  function ausencia(alvos, fim) {
    // Só vereditos de ausência confirmados entram na tela vazia.
    if (!alvos.length || !alvos.every(a => a.fontes?.length && a.fontes.every(f =>
      f.estado === "recebida" && f.desfecho === "sucesso" &&
      (f.quantidade === 0 || (f.quantidade == null && f.veredito === "NAO_ENCONTRADO"))))) return;
    const comprovantes = comprovantesDos(alvos);
    const [alvo] = alvos;
    const pessoa = alvos.length === 1 && alvo.nome !== "Alvo da consulta" ? nomeEstudio(alvo.nome, alvo.documento || alvo.tipo_pessoa) : "";
    return { pessoa, fim, comprovantes, documento: alvos.length === 1 ? alvo.documento : null };
  }

  // "concluido" no cache pode ser só o fim de uma etapa. A rede lê o lote no banco.
  const situacaoDo = r => r.status === "concluido" && r.rede?.status ? r.rede.status : r.status;
  const encerrou = r => ["erro", "falha", "timeout", "finalizado", "concluido"].includes(situacaoDo(r));
  const doCartorio = f => /^registradores_/.test(f.chave);
  function resumo(lote, r) {
    const status = situacaoDo(r);
    const erro = ["erro", "falha", "timeout"].includes(status);
    const encerrado = encerrou(r);
    if (!encerrado && !["pendente", "processando"].includes(status)) throw Error("Status inválido");
    const alvos = r.rede?.alvos || [];
    const rede = alvos.flatMap(a => a.fontes || []);
    const trilha = Array.isArray(r.trilha_etapas) ? r.trilha_etapas.filter(f => f?.chave || f?.nome) : [];
    const lista = rede.length ? rede : trilha;
    const fontes = lista.length ? porFonte(lista)
      : lote.fontes.map(nome => linha(nome, { status }));
    if (familiaDaEspera(lote) === "credito" && fontes.filter(f => basesCreditoEstudio.base(f.chave)).length > 1) {
      lote.ordemBases ??= new Map();
      const respondidas = fontes.filter(f => f.respondida || f.tom === "aviso")
        .sort((a, b) => (Date.parse(a.em) || 0) - (Date.parse(b.em) || 0));
      for (const f of respondidas) if (!lote.ordemBases.has(f.chave)) lote.ordemBases.set(f.chave, lote.ordemBases.size);
      const ordem = f => lote.ordemBases.get(f.chave) ?? Infinity;
      fontes.sort((a, b) => ordem(a) - ordem(b) || Number(!!b.ativa) - Number(!!a.ativa));
    }
    if ((encerrado ? lote.familia : familiaDaEspera(lote)) === "rural") {
      for (const f of fontes) f.nome = fontesRurais[f.chave] || fontesRurais[f.executada] || f.nome;
    }
    // Uma pendência sobrevive ao fechamento do lote. Só a rede confirma o
    // retorno da fonte. O resultado parcial continua no mesmo acompanhamento.
    const fila = fontes.some(f => f.estado === "aguardando_retorno");
    const emitindo = fontes.filter(f => f.estado === "em_emissao");
    const emCurso = emitindo.length ? emitindo : fontes.filter(f => f.ativa);
    const cartorio = !lote.descobrir && emCurso.length > 0 && emCurso.every(doCartorio);
    // O CCIR pode chegar depois do fechamento. A gaveta rural mostra o que
    // já chegou e mantém o mesmo acompanhamento da fila.
    const telaFila = familiaDaEspera(lote) === "rural" ? (encerrado ? "resultado:rural" : null) : (encerrado ? "parcial" : "fila");
    const tela = fila ? telaFila : emitindo.length ? "emissao" : null;
    const filaRural = tela === "resultado:rural" && fontes.find(f =>
      f.estado === "aguardando_retorno" && (fontesRurais[f.chave] || fontesRurais[f.executada]));
    const final = encerrado && !tela;
    if (final && rede.length === 1 && /^registradores_matricula(?:_direta)?$/.test(rede[0].documento))
      lote.familia = "matricula";
    if (erro) {
      for (const fonte of fontes) {
        if (!fonte.tom || fonte.ativa) Object.assign(fonte, { ativa: false, tom: "aviso", texto: "Sem Resposta" });
      }
    }
    const fim = r.rede?.encerrado_em || r.rede?.iniciado_em;
    if (final && fim && Number.isFinite(Date.parse(fim))) {
      for (const f of fontes) {
        if (f.texto === "Nada Consta") f.data = dataEstudio.dia(fim);
      }
    }
    const avisos = fontes.some(f => f.tom === "aviso");
    const total = final && !erro && !avisos ? somarQuantidades(fontes) : null;
    // Um veredito explícito de ausência com data já está completo na rede.
    // Quantidade zero sozinha não basta para dispensar o detalhe.
    const semDividas = lote.familia === "dividas" && total === 0 && rede.length && rede.every(f =>
      f.estado === "recebida" && f.desfecho === "sucesso" && f.veredito === "NAO_ENCONTRADO" && (f.em || fim));
    const vazio = final && !erro && (!temDetalhe(lote.familia) || lote.familia === "rural") &&
      (!r.rede?.total_alvos || r.rede.total_alvos === alvos.length) && ausencia(alvos, fim);
    return {
      final, fontes, erro, cartorio,
      comprovantes: final ? comprovantesDos(alvos) : [],
      tela: vazio ? "vazio" : tela, vazio, filaRural,
      ...(final && lote.familia === "bens" && alvos.length === 1 && !(r.rede.total_alvos > 1) &&
        { titular: { nome: alvos[0].nome, documento: alvos[0].documento } }),
      processos: lote.familia === "processos" || lote.simbolo === "processo",
      nacional: lote.nacional, inicio: lote.inicio,
      progresso: Number.isInteger(r.progresso) && r.progresso >= 0 && r.progresso <= 100 ? r.progresso : null,
      ...(semDividas && { detalhe: { resumo: {}, dividas: rede.map(f => ({
        fonte: f.chave, nome: f.nome, data: f.em || fim, nada: true,
      })) } }),
      situacao: erro ? "A Consulta Falhou" : avisos ? "Consulta com Ressalvas" : "Consulta Concluída",
      tom: erro || avisos ? "aviso" : "ok",
      quantidade: total === null ? "" : total === 0 ? "Nada Consta" : total + (total === 1 ? " Resultado" : " Resultados"),
      mensagem: erro ? texto(r.ui_error?.message || r.mensagem || "A fonte não concluiu a consulta.")
        : final ? "" : texto(r.mensagem || "Você pode fechar este painel. A consulta continua."),
      orientacao: erro || avisos ? "Abra o resultado completo e confira a situação de cada fonte antes de tentar novamente." : "",
    };
  }

  // O alvo só vive em memória. Após recarregar, a rede pode identificar a ficha
  // novamente sem guardar nome, telefone ou documento em sessionStorage.
  function identificar(lote, rede) {
    if (rede?.alvos?.length) {
      // Com várias pessoas a cena anda só com a rede, sem leitura de detalhe.
      lote.varios = rede.alvos.length > 1 || rede.total_alvos > 1;
      lote.documento = lote.varios ? null : rede.alvos[0].documento;
    }
    if (lote.apoio || !rede?.alvos?.length) return;
    // No atalho de Bens, a rede identifica a empresa que pediu a matrícula.
    // Recuperar a pessoa escolhida pela ficha, inclusive depois de uma recarga.
    if (lote.origemBens && lote.pessoaId && api) {
      if (lote.buscouOrigem) return;
      lote.buscouOrigem = true;
      api("/ficha/" + lote.pessoaId).then(({ p }) => {
        if (lotes.get(lote.id) !== lote || p?.id !== lote.pessoaId || !p.documento) return;
        const nome = p.nome && FichaMascaras.normalizarDocumento(p.nome) !== p.documento
          ? nomeEstudio(p.nome, p.documento) : FichaMascaras.formatar("documento", p.documento);
        lote.apoio = "Para " + nome;
        if (aberto === lote && gaveta.el.open) gaveta.apoio(lote.apoio);
      }).catch(() => { /* A empresa de execução não identifica o titular. */ });
      return;
    }
    const [alvo] = rede.alvos;
    const n = rede.total_alvos || rede.alvos.length;
    const nome = alvo.nome && alvo.nome !== "Alvo da consulta" ? nomeEstudio(alvo.nome, alvo.documento || alvo.tipo_pessoa) : alvo.documento;
    if (n > 1) lote.apoio = "Para " + n + " fichas";
    else if (nome) lote.apoio = "Para " + nome;
    if (lote.apoio && aberto === lote && gaveta.el.open) gaveta.apoio(lote.apoio);
  }

  function salvar(lote) {
    // Sem documentos, motivo, resposta da fonte ou chave de cobrança.
    const { id, titulo, fontes, inicio, simbolo, familia, familiaTela, pessoaId, casoId, nacional, descobrir } = lote;
    const extra = familia ? { familia, assunto: lote.assunto, fixa: lote.fixa, nacional, descobrir, proximaLeitura: lote.proximaLeitura } : {};
    if (lote.pacote) Object.assign(extra, { pacote: lote.pacote, nacionalId: lote.nacionalId, completar: lote.completar });
    if (lote.origemBens) extra.origemBens = true;
    if (lote.avisoRural) extra.avisoRural = lote.avisoRural;
    // Depois de recarregar, o status pode chegar sem rede: várias pessoas continua sem detalhe.
    if (lote.varios) extra.varios = true;
    if (lote.sequencia) extra.sequencia = true;
    if (lote.comMotivo) extra.comMotivo = true;
    if (lote.chaves) Object.assign(extra, { chaves: lote.chaves, empresa: lote.empresa, previa: lote.previa });
    sessionStorage.setItem(prefixo + id, JSON.stringify({ id, titulo, fontes, inicio, simbolo, pessoaId, casoId, familiaTela, ...extra }));
  }
  // O histórico abre o pacote também pelo lote nacional. Só reutilizamos a
  // seleção da pílula na mesma sessão e ficha. As respostas vêm de nova leitura.
  function lembrarPacote(lote) {
    if (!lote.pacote || lote.historico) return;
    try {
      const info = sessionStorage.getItem(prefixo + lote.id);
      if (info) for (const parte of lote.partes) sessionStorage.setItem(resumos + parte.id, info);
    } catch { /* O resultado continua disponível na gaveta atual. */ }
  }
  function pacoteSalvo(id, pessoaId) {
    try {
      const info = JSON.parse(sessionStorage.getItem(resumos + id));
      if (info?.pessoaId === pessoaId && info?.familia === "pacote" && info.pacote?.length &&
          Number.isSafeInteger(info.id) && [info.id, info.nacionalId].includes(id)) return info;
    } catch { /* Um registro local incompleto não impede abrir o lote sozinho. */ }
  }
  function parar(lote) {
    clearTimeout(lote.timer);
    if (lote.leitura && lote.dados.tela === "emissao") lote.relerDocumentos = 0;
    lote.leitura?.abort();
    lote.leitura = null;
    lote.pedido?.abort();
    lote.pedido = null;
  }
  function retirar(lote) {
    parar(lote);
    if (lote.historico) return;
    lotes.delete(lote.id);
    sessionStorage.removeItem(prefixo + lote.id);
    pilula();
  }

  // A pílula e a lista são duas vistas dos mesmos acompanhamentos. O lote
  // pronto continua acessível até a pessoa abrir e fechar o resultado.
  const botao = document.createElement("button");
  botao.type = "button";
  botao.className = "pil";
  const emSegundoPlano = () => [...lotes.values()].filter(l => l !== aberto)
    .sort((a, b) => a.inicio - b.inicio || a.id - b.id);
  const tituloLista = n => n + " Consultas em Andamento";
  let lista;
  function abrirLote(lote) {
    try { lote.dados.final ? concluido(lote, { pelaPilula: true }) : exibir(lote, true); } catch { abrirPagina(lote); }
  }
  botao.onclick = () => {
    const grupo = emSegundoPlano();
    if (gaveta.el.open && gaveta.el.dataset.modo === "preso") gaveta.dispensar();
    if (grupo.length === 1) return abrirLote(grupo[0]);
    const itens = emSegundoPlano();
    lista = EstudioTela.montar("andamento", { itens });
    lista.el.onclick = e => {
      const linha = e.target.closest("[data-lote]");
      const lote = linha && lotes.get(Number(linha.dataset.lote));
      if (lote) abrirLote(lote);
    };
    const todas = document.createElement("a");
    todas.className = "odBotao grande";
    todas.href = "#consultas";
    todas.textContent = "Ver Todas em Consultas";
    todas.onclick = gaveta.fechar;
    gaveta.abrir({ tamanho: "menor", titulo: tituloLista(itens.length), selo: "relogio", corpo: lista.el, pe: todas });
    botao.remove();
  };

  function pilula() {
    const itens = emSegundoPlano();
    if (lista) {
      lista.recebe({ itens });
      const titulo = gaveta.el.querySelector("h2");
      if (titulo.textContent !== tituloLista(itens.length)) titulo.textContent = tituloLista(itens.length);
      return;
    }
    if (!itens.length) return botao.remove();
    const [lote] = itens;
    const varias = itens.length > 1;
    const final = itens.every(l => l.dados.final);
    const titulo = varias ? tituloLista(itens.length) : lote.titulo;
    const situacao = varias ? "" : final ? lote.dados.situacao : "Consultando";
    const rotulo = situacao ? titulo + ", " + situacao.toLowerCase() : titulo;
    if (botao.getAttribute("aria-label") !== rotulo || botao.dataset.final !== String(final)) {
      botao.dataset.final = String(final);
      botao.setAttribute("aria-label", rotulo);
      botao.innerHTML = '<span class="texto"><b></b><span class="apoio"></span></span><span class="ver">Ver</span>';
      botao.prepend(icone(varias ? "clock" : lote.simbolo));
      botao.querySelector("b").textContent = titulo;
      botao.querySelector(".apoio").textContent = situacao;
      if (!final) botao.querySelector(".texto").insertAdjacentHTML("beforeend", '<span class="barq"><i></i></span>');
    }
    if (!botao.isConnected) pilulas.append(botao);
  }
  function voltar(lote, descoberta, parcela) {
    aberto = null;
    if (lote.dados.final) retirar(lote);
    else {
      lote.tela = null;
      pilula();
    }
    reabrir(lote, descoberta, parcela);
  }

  // O único POST da leitura nasce do botão de confirmação. Para acompanhar
  // a fila só fazemos GET. Ao sair da gaveta, a próxima abertura retoma pelo lote.
  function prepararLeitura(lote, acoes) {
    const { tela, dados } = lote;
    const m = dados.detalhe.matricula;
    ligarLeitura(m, {
      buscar: seletor => tela.el.querySelector(seletor),
      ativa: () => aberto === lote && lote.tela === tela && tela.el.isConnected &&
        gaveta.el.open && !gaveta.el.classList.contains("sai"),
      pe: gaveta.pe, acoes, casoId: lote.casoId,
      agendar: (fn, demora) => { lote.timer = setTimeout(fn, demora); },
      pendente: () => exibir(lote),
      async concluida(ativa) {
        const detalhe = await lerDetalhe(lote, AbortSignal.timeout(10000), true);
        if (!ativa()) return;
        if (detalhe?.matricula?.resultado_id !== m.resultado_id) throw Error();
        dados.detalhe = detalhe;
        invalidar?.();
        exibir(lote);
      },
    });
  }

  function ligarLeitura(m, { buscar, ativa, pe, acoes, casoId, agendar = setTimeout, pendente, concluida }) {
    const aviso = mensagem => {
      const erro = buscar(".erroLeitura");
      erro.textContent = mensagem;
      erro.hidden = !mensagem;
    };
    let falhas = 0;
    async function conferir(terminou = false) {
      if (!ativa()) return;
      if (!document.hidden) {
        try {
          if (!terminou) {
            const { leitura } = await request("/app/matricula/leituras/" + m.leitura_id, null, AbortSignal.timeout(10000));
            if (leitura?.id !== m.leitura_id || typeof leitura.em_andamento !== "boolean") throw Error();
            terminou = !leitura.em_andamento;
          }
          if (!ativa()) return;
          if (terminou) return await concluida(ativa);
          falhas = 0;
          aviso("");
        } catch {
          if (!ativa()) return;
          aviso("Reconectando para conferir a leitura.");
          falhas++;
        }
      }
      agendar(() => conferir(terminou), Math.min(10000, 2500 * 2 ** falhas));
    }

    if (buscar(".lendoMatricula")) {
      agendar(conferir, 2500);
      return;
    }
    const pedir = buscar(".pedirLeitura");
    if (!pedir) return;
    const painel = buscar(".confirmarLeitura");
    const cancelar = buscar("[data-cancelar]");
    const confirmar = buscar("[data-confirmar]");
    function confirmarLeitura(aberta) {
      aviso("");
      painel.hidden = !aberta;
      pedir.hidden = aberta;
      pedir.setAttribute("aria-expanded", String(aberta));
      if (aberta) {
        confirmar.disabled = false;
        pe(rodapePedidoEstudio({
          botao: confirmar, acao: "Confirmar", custo: Math.round(m.preco * 100), secundaria: cancelar,
        }));
      } else pe(acoes);
      (aberta ? cancelar : pedir).focus();
    }
    pedir.onclick = () => confirmarLeitura(true);
    cancelar.onclick = () => confirmarLeitura(false);
    confirmar.onclick = async () => {
      if (painel.hidden || confirmar.disabled || !ativa()) return;
      confirmar.disabled = cancelar.disabled = true;
      aviso("");
      try {
        const { leitura } = await request("/app/matricula/leituras", {
          consulta_resultado_id: m.resultado_id, caso_id: casoId,
        });
        if (!ativa()) return;
        if (!Number.isSafeInteger(leitura?.id)) throw Error("Confira o andamento da leitura na página da consulta.");
        window.consumoEstudio?.recarregar();
        // Um pedido em outra aba pode ter concluído entre a abertura e o clique.
        if (!leitura.em_andamento) return conferir(true);
        m.status = leitura.status;
        m.leitura_id = leitura.id;
        m.preco = null;
        pendente();
      } catch (erro) {
        if (!ativa()) return;
        confirmar.disabled = cancelar.disabled = false;
        aviso(erro instanceof TypeError ? "A conexão caiu. Confira a leitura antes de tentar de novo." : erro.message);
      }
    };
  }

  window.ligarLeituraMatriculaEstudio = ligarLeitura;

  // Use apenas a ficha do mesmo documento. Um lote coletivo conserva o título neutro.
  async function tituloImoveis({ dados, pessoaId, tela }) {
    const titulo = tela.el.querySelector("[data-titulo-imoveis]");
    if (!titulo || !dados.titular) return;
    const documento = String(dados.titular.documento || "").replace(/\W/g, "");
    if (documento.length === 14) {
      titulo.textContent = "Imóveis da Empresa";
      return;
    }
    if (documento.length !== 11) return;
    const ficha = api && pessoaId ? await api("/ficha/" + pessoaId).catch(() => null) : null;
    if (!titulo.isConnected) return;
    const mesma = ficha?.p?.id === pessoaId && ficha?.p?.documento === documento ? ficha : null;
    const sexo = mesma?.dados?.identidade?.find(c => c.label === "Sexo")?.valor?.trim().toUpperCase();
    if (sexo === "F" || sexo === "FEMININO") titulo.textContent = "Imóveis em Nome Dela";
    else if (sexo === "M" || sexo === "MASCULINO") titulo.textContent = "Imóveis em Nome Dele";
    else {
      const nome = [mesma?.p.nome, mesma?.dados?.resumo?.nome, dados.titular.nome]
        .find(n => n !== "Alvo da consulta" && /^\s*\p{L}/u.test(n || ""));
      if (nome) titulo.textContent = "Imóveis em Nome de " + tituloEstudio(nome.trim().split(/\s+/)[0]);
    }
  }

  function acoesResultado(lote) {
    const acoes = document.createElement("div");
    acoes.className = "acoesResultado";
    const nova = document.createElement("button");
    nova.type = "button";
    nova.className = "odBotao grande";
    nova.innerHTML = window.iconeEstudio("busca") + "Nova Consulta";
    nova.onclick = () => voltar(lote);
    const ficha = document.createElement("a");
    ficha.href = "#perfil/" + lote.pessoaId;
    ficha.className = "odBotao principal grande";
    ficha.textContent = lote.fichaNaGaveta ? "Voltar à Ficha" : lote.familia === "vinculos" && lote.dados.detalhe?.vinculos?.tipo_pessoa === "PJ"
      ? "Abrir Ficha da Empresa" : "Abrir na Ficha";
    ficha.onclick = e => {
      if (!lote.fichaNaGaveta) return gaveta.fechar();
      e.preventDefault();
      familias.voltarAFicha(lote.fichaNaGaveta);
    };
    if (lote.familia === "matricula") {
      const pdf = document.createElement("a");
      pdf.href = lote.dados.detalhe.matricula.pdf;
      pdf.className = "odBotao grande";
      pdf.textContent = "Baixar PDF";
      const pessoa = lote.pessoaId || lote.dados.detalhe.matricula.pessoa_id;
      // Sem ficha, a consulta inteira fica no "Ver o Resultado Completo" da própria tela.
      ficha.href = "#perfil/" + pessoa;
      acoes.append(pdf, ...(Number.isSafeInteger(pessoa) && pessoa > 0 ? [ficha] : []));
      return acoes;
    }
    if (lote.familia === "rural") {
      lote.tela.el.addEventListener("click", e => {
        const codigo = e.target.closest("[data-pedir-parcela]")?.dataset.pedirParcela;
        if (codigo) voltar(lote, null, codigo);
      });
    }
    if (lote.dados.final && lote.familia === "bens" && lote.dados.detalhe?.bens) {
      const imoveis = lote.dados.detalhe.bens.imoveis;
      for (const botao of lote.tela.el.querySelectorAll("[data-pedir]")) {
        botao.onclick = async () => {
          await pedirMatriculas(botao, [imoveis[botao.dataset.pedir]], lote.pessoaId, 0, lote.fichaNaGaveta);
          if (botao.isConnected || aberto !== lote) return;
          aberto = null;
          retirar(lote);
        };
      }
    }
    const provaCredito = lote.familia === "credito" && (lote.dados.comprovantes?.find(p => basesCreditoEstudio.score(p.url.split("/").at(-1))) ||
      lote.dados.comprovantes?.find(p => basesCreditoEstudio.base(p.url.split("/").at(-1))));
    if (provaCredito) {
      const prova = document.createElement("a");
      prova.href = provaCredito.url + "?preview=1";
      prova.className = "odBotao grande";
      prova.textContent = "Comprovante";
      prova.target = "_blank";
      prova.rel = "noopener";
      acoes.append(prova);
    } else if (lote.dados.detalhe?.credito_reunido) {
      const prova = document.createElement("button");
      prova.className = "odBotao grande";
      prova.textContent = "Comprovante";
      prova.disabled = true;
      acoes.append(prova);
    } else acoes.append(nova);
    if (Number.isSafeInteger(lote.pessoaId) && lote.pessoaId > 0) acoes.append(ficha);
    return acoes;
  }
  function acoesVazio(lote) {
    const { pessoaId, tela, dados } = lote;
    const { comprovantes } = dados.vazio;
    const acoes = document.createElement("div");
    acoes.className = "acoesResultado acoesVazio";
    function escolher(itens, rotulo, acao) {
      if (itens.length === 1) return acao(itens[0]);
      const label = document.createElement("label");
      label.className = "apoio";
      label.textContent = rotulo;
      const lista = document.createElement("select");
      for (const item of itens) lista.add(new Option(item.nome));
      lista.onchange = () => acao(itens[lista.selectedIndex]);
      label.append(lista);
      tela.el.append(label);
      lista.onchange();
    }
    if (comprovantes.length) {
      const baixar = document.createElement("a");
      baixar.className = "odBotao grande";
      baixar.download = "";
      baixar.textContent = "Baixar Comprovante";
      escolher(comprovantes, "Comprovante", item => { baixar.href = item.url; });
      acoes.append(baixar);
    }
    if (api && Number.isSafeInteger(pessoaId) && pessoaId > 0 && dados.vazio.documento) {
      api("/ficha/" + pessoaId).then(ficha => {
        if (aberto !== lote || lote.tela !== tela || !tela.el.isConnected || ficha.p.id !== pessoaId) return;
        if (dados.vazio.documento.replace(/\W/g, "") !== ficha.p.documento) return;
        const casos = new Map();
        for (const o of ficha.origens) {
          if (o.tipo === "caso" && o.nome && Number.isSafeInteger(o.investigacao_id))
            casos.set(o.investigacao_id, { id: o.investigacao_id, nome: tituloEstudio(o.nome) });
        }
        if (!casos.size) return;
        const registrar = document.createElement("button");
        registrar.className = "odBotao principal grande";
        registrar.type = "button";
        registrar.textContent = "Registrar no Caso";
        escolher([...casos.values()], "Caso", caso => {
          registrar.onclick = () => {
            const texto = tela.el.querySelector(".nadaConsulta").innerText;
            gaveta.dispensar();
            registrarNoCaso(caso.id, pessoaId, texto);
          };
        });
        tela.el.querySelector(".caixaEstado").textContent =
          "Isso também é informação. Fica registrado no caso com a data da busca.";
        acoes.append(registrar);
        if (!acoes.isConnected) tela.el.append(acoes);
      }).catch(() => { /* Sem confirmação da ficha, o registro não é oferecido. */ });
    }
    return acoes.childElementCount ? acoes : null;
  }

  function sugerir(lote, acoes) {
    const { tela, dados } = lote;
    const matricula = lote.familia === "matricula" && dados.detalhe?.matricula;
    const pessoaId = lote.pessoaId || matricula?.pessoa_id;
    const atual = () => aberto === lote && lote.tela === tela && acoes.isConnected &&
      gaveta.el.open && !gaveta.el.classList.contains("sai");
    const familia = lote.familia || (dados.processos ? "processos" : null);
    proximoPasso({
      resultados: dados.grupos || [{ familia, dados }], motivo: lote.motivo || dados.motivo || dados.detalhe?.motivo, atual,
      colocar: card => gaveta.el.querySelector(".corpo").append(card),
      async ficha(id = pessoaId) {
        if (!Number.isSafeInteger(id) || id <= 0) return;
        if (id !== pessoaId && !matricula?.donos?.some(t => t.pessoa_id === id)) return;
        const ficha = await api("/ficha/" + id);
        if (ficha.p?.id !== id || !ficha.p.documento) return;
        // No atalho de Bens, o cartório usa a empresa da conta como referência de execução.
        // A ficha de origem vem de Bens e as demais vêm dos documentos conferidos na leitura.
        // Outro titular não herda o caso da pessoa de origem.
        if (matricula && id !== pessoaId) return ficha;
        if (!matricula || (!lote.origemBens && matricula.pessoa_id !== id)) {
          const documento = dados.vazio?.documento || lote.documento;
          if (!documento || documento.replace(/\W/g, "") !== ficha.p.documento) return;
        }
        return { ...ficha, p: { ...ficha.p, casoId: lote.casoId, fichaNaGaveta: lote.fichaNaGaveta } };
      },
      aviso: dados.filaRural && {
        ativo: lote.avisoRural === dados.filaRural.chave,
        alternar() {
          const chave = dados.filaRural.chave;
          lote.avisoRural = lote.avisoRural === chave ? null : chave;
          try { salvar(lote); } catch { /* O aviso continua nesta página. */ }
          return !!lote.avisoRural;
        },
      },
      sair() {
        if (aberto !== lote) return;
        aberto = null;
        retirar(lote);
      },
      voltar: () => exibir(lote, false, true),
    }).catch(() => { /* Sem histórico confirmado, o resultado continua disponível sem sugestão. */ });
  }

  function abrirFamilia(lote, grupo) {
    const rolagem = gaveta.el.querySelector(".corpo").scrollTop;
    const voltar = () => {
      exibir(lote, false, true);
      gaveta.el.querySelector(".corpo").scrollTop = rolagem;
      lote.tela.el.querySelector('[data-abrir-grupo="' + grupo.familia + '"]')?.focus({ preventScroll: true });
    };
    retirar(lote);
    exibir({ ...grupo, voltar, historico: true, fixa: true, pessoaId: lote.pessoaId, casoId: lote.casoId, fichaNaGaveta: lote.fichaNaGaveta,
      apoio: lote.apoio, documento: lote.documento, motivo: lote.motivo || lote.dados.motivo }, false, true);
  }

  function exibir(lote, pelaPilula = false, restaurar = false) {
    if (lote.fallback) return abrirPagina(lote);
    const daLista = !!lista;
    lista = null;
    if (lote.descobrir && lote.dados.final && lote.dados.detalhe && !lote.dados.erro) {
      const locais = lote.dados.detalhe.contatos.filter(c => c.tipo === "endereco" && c.uf);
      locais.sort((a, b) => (b.visto_em || "").localeCompare(a.visto_em || ""));
      return voltar(lote, { uf: locais[0]?.uf });
    }
    aberto = lote;
    const final = lote.dados.final;
    const classe = final ? EstudioTela.Resultado : EstudioTela.Processando;
    if (final && lote.pacote) lote.dados.pessoa = lote.apoio?.replace(/^Para /, "");
    // Na espera, toda família com tela própria anima, venha ela do clique ou da rede.
    // Várias famílias são a cena da sequência.
    const sequencia = !final && lote.dados.tela === "processando:sequencia";
    const cena = final ? undefined : sequencia ? "sequencia" : cenaDaEspera(lote);
    const dividaSemResposta = lote.familia === "dividas" && !lote.dados.erro &&
      lote.dados.fontes.some(f => f.estado === "sem_resposta" || f.texto === "Sem Resposta");
    const propria = final ? temDetalhe(lote.familia) && !lote.descobrir && (lote.dados.detalhe || dividaSemResposta) : !!cena;
    // Quando ícone e família têm a mesma chave, uma falha ou um detalhe
    // ausente ainda precisa da tela genérica, sem dados de imóvel.
    const tipo = propria ? cena || lote.familia
      : lote.simbolo === lote.familia && temDetalhe(lote.familia) ? "doc" : lote.simbolo;
    const cartorio = lote.dados.cartorio && (!lote.dados.tela || lote.dados.tela === "emissao");
    const molde = cartorio ? "processando:matricula" : lote.dados.tela || (final ? "resultado:" : "processando:") + tipo;
    // A lista simples dá lugar à cena da família, ou à sequência, quando a rede a revela.
    const novaCena = !final && !!lote.tela && (!lote.dados.tela || sequencia) && cena !== lote.cena;
    lote.cena = cena;
    // Logo depois de confirmar, a cena entra no lugar do formulário com o mesmo movimento.
    const doPedido = !!cena && !lote.tela && gaveta.el.open && !pelaPilula && !daLista && !restaurar;
    lote.tela = EstudioTela.montar(molde, lote.dados, classe);
    if (novaCena || doPedido) lote.tela.el.classList.add("entraCena");
    const link = document.createElement(final ? "a" : "button");
    link.className = final ? "odBotao principal grande" : "odBotao grande";
    link.textContent = final ? "Ver o Resultado Completo" : "Fechar, a Consulta Continua";
    if (final) {
      link.href = "#consulta/" + lote.id;
      link.onclick = e => abrirCompleto(e, lote);
    } else {
      link.type = "button";
      link.onclick = gaveta.fechar;
    }
    const parcial = lote.dados.tela === "parcial" || lote.dados.tela === "resultado:rural";
    const conteudo = { apoio: lote.apoio || "", etapa: final || parcial ? 2 : 1, corpo: lote.tela.el, pe: link };
    if (lote.pacote && final && lote.tela.el.querySelector(".resumoPacote")) {
      conteudo.pe = acoesResultado(lote);
      // O resumo do pacote é o da hora. A consulta inteira fica na tela por pessoa.
      link.className = "grande completoPacote";
      conteudo.pe.append(link);
      for (const botao of lote.tela.el.querySelectorAll("[data-abrir-grupo]")) {
        const grupo = lote.dados.grupos.find(g => g.familia === botao.dataset.abrirGrupo);
        botao.onclick = () => abrirFamilia(lote, grupo);
      }
    } else if (!final && tipo === "credito" && !lote.pacote) {
      const fechar = document.createElement("button");
      fechar.type = "button";
      fechar.className = "odBotao grande";
      fechar.textContent = "Fechar";
      fechar.onclick = gaveta.fechar;
      conteudo.pe = fechar;
    } else if (lote.pacote && !final) {
      const rodape = document.createDocumentFragment();
      const nota = document.createElement("span");
      nota.className = "apoio notaFecharPacote";
      nota.textContent = lote.pacote.length === 1 ? "Pode Fechar: Avisamos Quando Terminar"
        : "Pode Fechar: Avisamos Quando as " + lote.pacote.length + " Terminarem";
      rodape.append(nota, link);
      conteudo.pe = rodape;
    } else if (lote.dados.vazio) {
      const extras = acoesVazio(lote);
      if (lote.pessoaId && lote.dados.vazio.documento) {
        if (extras) lote.tela.el.append(extras);
        conteudo.pe = acoesResultado(lote);
      } else conteudo.pe = extras;
    } else if (lote.dados.tela === "emissao") {
      const fechar = document.createElement("button");
      fechar.type = "button";
      fechar.className = "odBotao grande";
      fechar.textContent = "Fechar, a Espera Continua";
      fechar.onclick = gaveta.fechar;
      conteudo.pe = fechar;
    } else if (parcial && lote.pessoaId && lote.familia && !lote.descobrir) {
      conteudo.pe = acoesResultado(lote);
    } else if (final && lote.familia === "matricula" && lote.dados.detalhe?.matricula) {
      conteudo.etapa = lote.tela.el.querySelector(".lendoMatricula") ? 1 : 2;
      link.className = "acaoFicha resultadoCompleto";
      conteudo.corpo = document.createDocumentFragment();
      conteudo.corpo.append(lote.tela.el, link);
      conteudo.pe = acoesResultado(lote);
      prepararLeitura(lote, conteudo.pe);
    } else if (final && lote.tela.el.querySelector(".resultadoFamilia")) {
      const corpo = document.createDocumentFragment();
      link.className = "acaoFicha resultadoCompleto";
      corpo.append(lote.tela.el, ...(lote.dados.detalhe?.credito_reunido ? [] : [link]));
      conteudo.corpo = corpo;
      conteudo.pe = acoesResultado(lote);
    }
    if (gaveta.el.open && !lote.descobrir && !daLista && !restaurar) gaveta.atualizar(conteudo);
    else gaveta.abrir({ ...conteudo, titulo: lote.titulo, selo: lote.simbolo, voltar: lote.voltar, comMotivo: lote.comMotivo });
    if (lote.voltar) gaveta.voltarPara(lote.voltar);
    lote.pelaPilula ||= pelaPilula;
    lote.resultadoExibido = final;
    if (final && lote.familia === "bens") tituloImoveis(lote);
    if (final) resultadoVisto = lote.pessoaId;
    if ((final || lote.dados.filaRural) && conteudo.pe?.classList.contains("acoesResultado"))
      sugerir(lote, conteudo.pe);
    pilula();
  }
  gaveta.el.addEventListener("gaveta:fechada", () => {
    const lote = aberto;
    const devolverFoco = lista || lote?.pelaPilula || veioDaPilula;
    veioDaPilula = false;
    aberto = null;
    lista = null;
    if (lote) lote.tela = null;
    if (lote?.resultadoExibido) retirar(lote);
    else if (lote || devolverFoco) pilula();
    if (devolverFoco) botao.focus({ preventScroll: true });
    if (resultadoVisto) {
      gaveta.el.dispatchEvent(new CustomEvent("estudio:resultado-fechado", { detail: { pessoaId: resultadoVisto } }));
      resultadoVisto = null;
    }
  });
  function falhou(lote) {
    const grupos = lote.dados.grupos?.map(g => ({ ...g, dados: { final: true, erro: true } }));
    publicar({ ...lote, dados: { final: true, erro: true, grupos } });
    const visivel = aberto === lote && gaveta.el.open && !gaveta.el.classList.contains("sai");
    if (visivel) {
      retirar(lote);
      return abrirPagina(lote);
    }
    // Se o status cair em segundo plano, oferecer a página do lote na
    // própria lista, sem repetir a leitura nem retomar o erro na recarga.
    parar(lote);
    sessionStorage.removeItem(prefixo + lote.id);
    lote.fallback = true;
    lote.dados = { final: true, situacao: "Abrir Resultado" };
    pilula();
  }
  function atualizar(lote, dados) {
    const mudou = lote.dados.fontes !== dados.fontes;
    const trocouTela = lote.dados.tela !== dados.tela || lote.dados.cartorio !== dados.cartorio || lote.dados.filaRural?.chave !== dados.filaRural?.chave ||
      (!dados.tela && lote.cena !== cenaDaEspera(lote));
    lote.dados = dados;
    if (lote.avisoRural) {
      const fonte = dados.fontes.find(f => f.chave === lote.avisoRural);
      if (dados.final || fonte?.respondida) {
        lote.avisoRural = null;
        try { salvar(lote); } catch { /* A pílula continua disponível. */ }
        if (!dados.erro && fonte?.respondida && fonte.tom === "ok" && fonte.texto !== "Nada Consta")
          toast?.(`O ${fonte.nome} chegou. Veja o resultado de Imóvel Rural.`);
      }
    }
    if (dados.final) {
      lembrarPacote(lote);
      publicar(lote);
    } else if (mudou) publicar(lote, "progresso");
    if (aberto !== lote) pilula();
    else if (gaveta.el.classList.contains("sai") || !gaveta.el.open) return; // O fechamento já está em curso.
    else if (dados.final) concluido(lote);
    else if (trocouTela) exibir(lote);
    else lote.tela.recebe(dados);
  }
  function concluir(lote) {
    const creditoReunido = lote.familia === "credito" &&
      lote.terminal.fontes.some(f => ["serasa", "quod_restritivo_acoes"].includes(f.chave));
    if (temDetalhe(lote.familia) && (!lote.terminal.erro || creditoReunido) && !Object.hasOwn(lote.terminal, "detalhe")) {
      if (lote.leitura) return;
      // Mesmo no fechamento do lote não antecipamos a leitura seguinte nem
      // usamos uma parcial como resultado definitivo.
      const aguardar = lote.proximaLeitura - Date.now();
      if (aguardar > 0) {
        lote.timer = setTimeout(() => concluir(lote), aguardar);
        return;
      }
      return detalhar(lote);
    }
    // Só carimbe a entrega quando a rede confirmar o sucesso de cada pedido em emissão.
    if (aberto === lote && lote.tela?.el.dataset.tela === "processando:matricula" && !lote.fimDaCena && !lote.terminal.erro &&
        lote.dados.fontes.filter(f => doCartorio(f) && (f.ativa || f.estado === "em_emissao")).every(f =>
          lote.terminal.fontes.some(r => r.chave === f.chave && r.respondida && r.tom === "ok" && r.texto !== "Nada Consta"))) {
      lote.tela.recebe({ ...lote.dados, chegou: true });
      lote.fimDaCena = Date.now() + (matchMedia("(prefers-reduced-motion: reduce)").matches ? 0 : 1500);
    }
    // O último status pode fechar o lote e entregar a última fonte de uma vez.
    // Mostre o último carimbo ou a soma antes de trocar a cena pelo resultado.
    if ((lote.pacote || lote.ultimaCena || (porResposta(lote.familia) && !lote.dados.tela && lote.terminal.detalhe)) &&
        aberto === lote && !lote.fimDaCena) {
      lote.tela.recebe(lote.ultimaCena || lote.terminal);
      lote.fimDaCena = Date.now() + 900;
    }
    const espera = Math.max(lote.inicio + 1200, lote.fimDaCena || 0) - Date.now();
    if (espera > 0) {
      lote.timer = setTimeout(() => concluir(lote), espera);
      return;
    }
    try { atualizar(lote, lote.terminal); } catch { falhou(lote); }
  }
  function reconectar(lote) {
    // Após a terceira falha, a última espera antecede a ida ao lote, sem quarto GET.
    const espera = esperas[lote.falhas++];
    lote.retomarEm = Date.now() + espera;
    atualizar(lote, { ...lote.dados, mensagem: "Reconectando" });
    lote.timer = setTimeout(() => consultar(lote), espera);
  }

  async function lerStatus(id, signal, parametros = "") {
    // Só a rede e os erros do servidor permitem nova tentativa. Qualquer
    // resposta inválida, inclusive JSON malformado, segue para a página do lote.
    try {
      const resposta = await fetch(caminho(id) + "/status" + parametros, {
        headers: { Accept: "application/json" }, cache: "no-store", signal,
      });
      if (resposta.redirected) throw Error("Redirecionamento inesperado");
      if (resposta.status >= 500) return;
      if (!resposta.ok) throw Error("Status indisponível");
      return await resposta.json();
    } catch (erro) {
      if (erro instanceof TypeError) return; // A conexão pode cair até durante a leitura do corpo.
      throw erro;
    }
  }

  // O resultado aberto tem endereço próprio: #consulta/{id}, ou #consulta/{id}/{fonte} no detalhe.
  // Abrir por dentro do Estúdio empilha uma entrada, e as trocas dentro da gaveta só a reescrevem.
  // Fechar volta à entrada anterior. Aberto pelo endereço, devolve o da tela que ficou por baixo.
  let endereco = null;
  function gravar(id, fonte, fundo) {
    const hash = Number.isSafeInteger(id) && id > 0 ? "#consulta/" + id + (/^[\w:]+$/.test(fonte || "") ? "/" + fonte : "")
      : location.hash.startsWith("#consulta/") ? location.hash : null;
    if (!hash) return;
    const empilhar = !endereco && !location.hash.startsWith("#consulta/");
    if (location.hash !== hash) history[empilhar ? "pushState" : "replaceState"](empilhar ? null : history.state, "", hash);
    endereco = endereco ? { ...endereco, hash } : { hash, fundo: empilhar ? null : fundo || "#inicio" };
  }
  gaveta.el.addEventListener("gaveta:fechada", () => {
    const saida = endereco;
    endereco = null;
    // Um link da gaveta, como Abrir na Ficha, já levou a outro endereço.
    if (saida) setTimeout(() => {
      if (endereco || location.hash !== saida.hash) return;
      if (saida.fundo) history.replaceState(history.state, "", saida.fundo);
      else history.back();
    });
  });

  // A tela por pessoa toma a gaveta: o lote aberto volta para a pílula, ou sai se já foi visto.
  function deixar() {
    const lote = aberto;
    aberto = null;
    lista = null;
    if (!lote) return;
    lote.tela = null;
    if (lote.resultadoExibido) retirar(lote);
    else pilula();
  }
  // A ficha na gaveta também toma o lugar do lote aberto.
  document.addEventListener("estudio:ver-ficha", deixar);
  function abrirCompleto(e, lote) {
    if (e.button || e.ctrlKey || e.metaKey || e.shiftKey || e.altKey) return;
    e.preventDefault();
    if (lote.completo) return lote.completo();
    const { id, voltar, casoId, pessoaId, fichaNaGaveta } = lote;
    verConsulta(id, undefined, { voltar, casoId, fichaNaGaveta, pessoa: pessoaId ? "p:" + pessoaId : undefined });
  }

  let casoAtual;
  const resultado = window.estudioResultado({
    gaveta, icone, api, familias, toast, proximoPasso, abrirFonte, lerStatus,
    novaConsulta(pessoa, fichaNaGaveta) {
      invalidar?.();
      if (Number.isSafeInteger(pessoa.pessoa_id) && pessoa.pessoa_id > 0)
        return familias.consultarPessoa({ pessoaId: pessoa.pessoa_id, casoId: casoAtual, fichaNaGaveta, nova: true });
      familias.buscar(null, pessoa.documento || "");
    },
  });

  // #consulta/{id} é sempre a tela por pessoa. Com a fonte, abre nela o detalhe daquela fonte.
  function verConsulta(id, fonte, { voltar, pessoa, casoId, fichaNaGaveta, fundo, manterCena, naFonte } = {}) {
    deixar();
    gravar(id, fonte, fundo);
    casoAtual = Number.isSafeInteger(casoId) && casoId > 0 ? casoId : undefined;
    // Em andamento, a tela de processamento de sempre, pelo mesmo caminho do histórico.
    const emAndamento = () => verResultado({ url: new URL(caminho(id), location.origin), voltar, casoId: casoAtual, fichaNaGaveta, daConsulta: true });
    return resultado.abrir(id, { voltar, pessoa, fonte, casoId: casoAtual, fichaNaGaveta, emAndamento, manterCena, naFonte });
  }

  // Fonte tocada na tela por pessoa: lote de uma pessoa com tela própria da família abre essa tela;
  // o resto, a folha da fonte. Os dois voltam para a lista.
  function abrirFonte(info) {
    const lista = () => {
      gravar(info.id);
      info.voltar();
    };
    gravar(info.id, info.fonte);
    const familia = info.fonte === nacional ? "processos" : familias?.familiaDoCatalogo(semUf(info.fonte), info.pj ? "PJ" : "PF");
    // Da ficha, a dívida ou a certidão tocada abre sozinha: a tela da família juntaria todas as fontes do lote.
    if (info.naFonte && info.folha && ["dividas", "certidoes"].includes(familia)) return info.folha(lista);
    if (info.unicaPessoa && temDetalhe(familia)) {
      return verResultado({
        url: new URL(caminho(info.id) + "?fonte=" + encodeURIComponent(info.fonte), location.origin), fonte: info.fonte,
        familia, nacional: info.fonte === nacional, pessoaId: info.pessoaId, casoId: info.casoId, fichaNaGaveta: info.fichaNaGaveta, regra: "fonte",
        voltar: lista, lista: true, folha: info.folha && (() => info.folha(lista)),
      });
    }
    if (info.folha) return info.folha(lista);
    gravar(info.id);
  }

  // A família da consulta inteira, quando há uma pessoa: a que todas as fontes têm em comum. A
  // preferida vence entre as comuns (a Base Privada é de Contatos e de Vínculos). Fonte sem
  // tela de família, como OFAC ou Sintegra, leva à tela por pessoa: na da família ela sumiria.
  // Nenhuma fonte grátis entra em todo lote (conferido nas amostras de LoteEstudio), então não há
  // fonte a ignorar. A situação do CPF e o óbito só acompanham o Crédito, que mostra os dois.
  const daTelaDeCredito = ["cadastro_pf", "obito"];
  function familiaDoLote(rede, preferida, tipo) {
    const alvos = rede?.alvos || [];
    if (!familias || alvos.length !== 1 || rede.total_alvos > 1) return null;
    let comuns = null, credito = false;
    for (const f of alvos[0].fontes || []) {
      const chave = semUf(f.chave);
      if (daTelaDeCredito.includes(chave)) {
        credito = true;
        continue;
      }
      const lista = chave === nacional ? ["processos"] : familias.familiasDaFonte(chave, tipo);
      comuns = (comuns || lista).filter(k => lista.includes(k));
      if (!comuns.length) return null;
    }
    if (credito) comuns = comuns?.filter(k => k === "credito");
    if (!comuns?.length) return null;
    return comuns.includes(preferida) ? preferida : comuns[0];
  }
  // A tela da família fica no endereço da fonte principal: a pedida, se é da família, ou a primeira dela no lote.
  function fontePrincipal(familia, rede, fonte, busca) {
    if (busca) return nacional;
    const tipo = tipoDoAlvo(rede);
    const daFamilia = c => c && (semUf(c) === nacional ? familia === "processos" : familias?.familiasDaFonte(semUf(c), tipo).includes(familia));
    return [fonte, ...(rede?.alvos?.[0]?.fontes || []).map(f => f.chave)].find(daFamilia);
  }

  // Lote concluído na hora, pela pílula ou pelo histórico: a mesma regra. O resultado é a tela por
  // pessoa, com todas as fontes, também no pacote. Só Matrícula e Imóvel Rural mantêm a tela da família.
  function concluido(lote, { pelaPilula = false, restaurar = false, voltar } = {}) {
    const { fichaNaGaveta } = lote;
    if (fichaNaGaveta) lote.voltar ||= () => familias.voltarAFicha(fichaNaGaveta);
    // A tela por pessoa lê um lote só. No pacote com a Busca Nacional (outro lote), o resumo do pacote,
    // que lê os dois, continua a entrada; o "Ver o Resultado Completo" dele leva à tela por pessoa.
    const misto = Boolean(lote.pacote && lote.nacionalId && lote.nacionalId !== lote.id);
    // A falha do lote mostra o aviso de sempre, que leva à tela por pessoa pelo "Ver o Resultado Completo".
    if (lote.fallback || lote.descobrir || lote.dados.erro || misto || (!lote.pacote && !lote.rede?.alvos?.length)) {
      if (voltar) lote.voltar = voltar;
      return exibir(lote, pelaPilula, restaurar);
    }
    const unica = lote.rede?.alvos?.length === 1 && !(lote.rede.total_alvos > 1);
    const familia = lote.pacote ? null : lote.nacional ? (unica ? "processos" : null) : familiaDoLote(lote.rede, lote.familia, tipoDoAlvo(lote.rede));
    if (familia === lote.familia && terminaNaFamilia(familia)) {
      if (voltar) lote.voltar = voltar;
      exibir(lote, pelaPilula, restaurar);
      return gravar(lote.id, fontePrincipal(familia, lote.rede, lote.fonte, lote.nacional));
    }
    const { id, casoId, pessoaId, nacional: busca } = lote;
    const manterCena = aberto === lote && Boolean(lote.tela);
    voltar ||= lote.voltar;
    // A tela por pessoa toma a gaveta, mas ao fechar o foco volta para a pílula.
    veioDaPilula = pelaPilula || Boolean(lote.pelaPilula);
    if (aberto === lote) aberto = null;
    retirar(lote);
    if (pessoaId) resultadoVisto = pessoaId;
    if (!terminaNaFamilia(familia)) return verConsulta(id, undefined, { voltar, casoId, fichaNaGaveta, manterCena, pessoa: pessoaId ? "p:" + pessoaId : undefined });
    // Pedido sem família, mas de uma família só: a tela dela, lida como no histórico.
    const marca = marcaDaFamilia(familia) || lote;
    verResultado({ url: new URL(caminho(id), location.origin), voltar, casoId, pessoaId, fichaNaGaveta, familia,
      titulo: marca.titulo, simbolo: marca.simbolo, nacional: busca, lido: lote.lido });
  }
  // Matrícula e imóvel rural têm ação própria na tela da família. As outras terminam na tela por
  // pessoa, com todas as fontes; a tela da família abre pelo toque na fonte.
  const terminaNaFamilia = familia => ["matricula", "rural"].includes(familia);
  const marcaDaFamilia = familia => familia === "matricula" ? { titulo: "Matrícula de Imóvel", simbolo: "home" }
    : familias?.definicao?.(familia);

  // Um lote salvo já tem resultado. Não emitir um novo pedido nem criar uma
  // pílula enquanto lemos o histórico. Só retomar o acompanhamento se ainda estiver em curso.
  // Do histórico, só Matrícula e Imóvel Rural abrem a tela da família; o resto, a tela por pessoa.
  // O status já lido do lote acompanhado (lido) poupa uma leitura; "Tentar de Novo" lê de novo.
  async function verResultado({ url, lido, ...info }) {
    const { fichaNaGaveta } = info;
    const id = Number(url.pathname.match(/^\/app\/consulta\/lote\/(\d+)\/?$/)?.[1]);
    const fonte = info.fonte || url.searchParams.get("fonte") || undefined;
    const pessoa = Number.isSafeInteger(info.pessoaId) && info.pessoaId > 0 ? "p:" + info.pessoaId : undefined;
    // O resultado salvo pode ter vindo de uma lista na própria gaveta.
    const voltar = info.voltar && (() => {
      if (aberto?.historico) {
        retirar(aberto);
        aberto = null;
      }
      info.voltar();
    });
    // O título é a conclusão da consulta, que só a leitura diz.
    const espera = gaveta.esperar({ nome: "Resultado", leitura: info.familia, etapa: temDetalhe(info.familia) ? 2 : null, voltar });
    if (voltar) gaveta.el.querySelector('[data-a="back"]').hidden = false;
    const atual = () => gaveta.vigente(espera);
    const leitura = new AbortController();
    const cancelar = () => leitura.abort();
    gaveta.el.addEventListener("gaveta:fechada", cancelar, { once: true });
    const limite = setTimeout(cancelar, 10000);
    try {
      if (!Number.isSafeInteger(id) || id <= 0) throw Error();
      // A fonte tocada na tela por pessoa abre a fonte, e não o lote acompanhado nem o resumo do pacote.
      const porFonte = info.regra === "fonte";
      const ativo = porFonte ? null : lotes.get(id) || [...lotes.values()].find(l => l.nacionalId === id);
      // Quem abre agora diz para onde o resultado volta.
      if (ativo) ativo.fichaNaGaveta = fichaNaGaveta;
      if (ativo?.dados.final) return concluido(ativo, { restaurar: true, voltar });
      if (ativo) {
        gravar(id);
        return exibir(ativo, false, !!ativo.pacote);
      }
      // O pacote em andamento retoma o acompanhamento dele. Concluído, é a tela por pessoa.
      const salvo = !porFonte && pacoteSalvo(id, info.pessoaId);
      if (salvo) {
        const anterior = { ...salvo, historico: true, voltar, url: caminho(salvo.id) };
        pacote.iniciar(anterior);
        const resposta = await pacote.ler(anterior, leitura.signal);
        if (!atual()) return;
        if (!resposta) throw Error();
        if (!resposta.dados.final) return iniciar({ ...salvo, fichaNaGaveta }, true);
        return verConsulta(id, undefined, { voltar, casoId: info.casoId, fichaNaGaveta, pessoa });
      }
      const r = lido || await lerStatus(id, leitura.signal);
      if (!atual()) return;
      if (!r || r.success === false || (r.consulta_lote_id != null && Number(r.consulta_lote_id) !== id)) throw Error();
      const alvos = r.rede?.alvos || [];
      const tipo = tipoDoAlvo(r.rede);
      const unica = alvos.length === 1 && !(r.rede.total_alvos > 1);
      const doLote = familiaDoLote(r.rede, info.familia, tipo);
      const busca = !!info.nacional || fonte === nacional;
      // Pela fonte, a família dela (a da consulta, se a fonte também é dela); pelo histórico, a da consulta.
      const familia = !unica ? null : busca ? "processos" : info.regra !== "fonte" ? doLote
        : familias?.familiasDaFonte(semUf(fonte), tipo).includes(doLote) ? doLote : familias?.familiaDoCatalogo(semUf(fonte), tipo);
      const marca = (familia === info.familia && info.titulo ? info : marcaDaFamilia(familia)) ||
        { titulo: info.titulo || "Resultado da Consulta", simbolo: info.simbolo || "doc" };
      const lote = { ...info, familia, nacional: busca, titulo: marca.titulo, simbolo: marca.simbolo,
        id, url: caminho(id) + url.search, historico: true, fontes: [marca.titulo] };
      delete lote.regra;
      lote.voltar = voltar;
      lote.dados = resumo(lote, r);
      identificar(lote, r.rede);
      if (!lote.dados.final) {
        gravar(id);
        const { titulo, simbolo } = lote;
        return iniciar({ ...info, nacional: busca, titulo, simbolo, id,
          fontes: lote.dados.fontes.map(f => f.nome), inicio: Date.now() }, true, lote.url);
      }
      if (!(info.regra === "fonte" ? temDetalhe : terminaNaFamilia)(lote.familia) && !info.daConsulta) {
        if (info.regra === "fonte" && info.folha) return info.folha();
        // Ao fechar, a ficha que ficou por baixo relê o histórico.
        if (pessoa) resultadoVisto = info.pessoaId;
        // A linha de uma fonte na ficha abre aquela fonte.
        return verConsulta(id, info.naFonte ? fonte : undefined, { voltar, casoId: info.casoId, fichaNaGaveta, pessoa, naFonte: info.naFonte });
      }
      if (temDetalhe(lote.familia) && !lote.dados.erro) lote.dados.detalhe = await lerDetalhe(lote, leitura.signal);
      if (!atual()) return;
      if (temDetalhe(lote.familia)) {
        // A tela da família fica no endereço da fonte principal. O Voltar (sem lista de origem)
        // e o "Ver o Resultado Completo" levam à tela por pessoa.
        gravar(id, fontePrincipal(lote.familia, r.rede, fonte, busca));
        const completa = () => verConsulta(id, undefined, { voltar, casoId: info.casoId, fichaNaGaveta, pessoa });
        lote.voltar = voltar || (() => verConsulta(id, undefined, { casoId: info.casoId, pessoa }));
        lote.completo = info.lista ? voltar : completa;
      } else gravar(id);
      exibir(lote, false, true);
    } catch {
      gaveta.falhar(espera, "Não foi possível abrir o resultado desta consulta.", () => verResultado({ ...info, url }));
    } finally {
      clearTimeout(limite);
      gaveta.el.removeEventListener("gaveta:fechada", cancelar);
    }
  }

  async function lerDetalhe(lote, signal, atualizarLeitura = false) {
    if (!atualizarLeitura && lote.dados.final && lote.dados.detalhe) return lote.dados.detalhe;
    try {
      const r = await fetch("/app/investigacao/estudio/consultas/lote/" + lote.id, {
        headers: { Accept: "application/json" }, cache: "no-store", signal,
      });
      if (!r.ok || r.redirected) return;
      const detalhe = await r.json();
      const resumo = detalhe.resumo;
      // Na espera, a família pode vir da rede. No resultado, é a do clique.
      const familia = familiaDaEspera(lote);
      if (familia === "matricula") {
        const m = detalhe.matricula;
        if (!Number.isSafeInteger(m?.resultado_id) || !Array.isArray(m.donos) || !Array.isArray(m.onus) ||
            !/^\/app\/consulta\/resultado\/\d+\/comprovante\/registradores_matricula(?:_direta)?$/.test(m.pdf) ||
            (m.status && !Number.isSafeInteger(m.leitura_id))) return;
      }
      if (porResposta(familia)) {
        if (!Array.isArray(resumo?.sem_resultados)) return;
        // Um lote da ficha pode ter fontes de várias famílias.
        resumo.sem_resultados = resumo.sem_resultados.filter(v => v.familia === familia);
        const bens = detalhe.bens;
        if (familia === "rural") {
          if (!Array.isArray(detalhe.rural?.imoveis) || !detalhe.rural.imoveis.length) return;
        } else if (familia === "bens") {
          if (![bens?.imoveis, bens?.empresas, bens?.veiculos].every(Array.isArray)) return;
          if (lote.terminal || lote.dados.final) {
            if (!bens.imoveis.length && !bens.empresas.length && !bens.veiculos.length && !resumo.sem_resultados.length) return;
          }
        } else if (familia === "vinculos") {
          const v = detalhe.vinculos;
          if (![v?.socios, v?.empresas, v?.parentes, v?.pistas].every(Array.isArray) ||
              !v.empresas.every(e => Array.isArray(e?.socios)) || !v.pistas.every(p => Array.isArray(p?.socios))) return;
          if (!v.empresa && !v.socios.length && !v.empresas.length && !v.parentes.length && !resumo.sem_resultados.length) return;
        } else if (familia === "credito") {
          const c = detalhe.credito;
          const campos = ["score", "renda", "cpf_situacao", "obito"];
          if (!campos.every(k => c?.[k] == null || (c?.[k] && typeof c[k] === "object" && !Array.isArray(c[k])))) return;
          if (c?.score && !Number.isFinite(c.score.valor)) return;
          if (c?.obito && typeof c.obito.consta !== "boolean") return;
          if (c?.negativacoes && !Array.isArray(c.negativacoes.registros)) return;
          if (!detalhe.credito_reunido && !campos.some(k => c?.[k]) && !c?.negativacoes && !resumo.sem_resultados.length) return;
        } else if (!Array.isArray(detalhe[familia]) ||
            (!detalhe[familia].length && !resumo.sem_resultados.length)) return;
      }
      const pesquisas = resumo?.pesquisas;
      if (pesquisas !== undefined && (!Array.isArray(pesquisas) || pesquisas.length !== resumo.previstas ||
          pesquisas.some(p => typeof p?.fonte !== "string" || (p.sigla != null && typeof p.sigla !== "string") ||
            (p.grau != null && !Number.isInteger(p.grau)) || !Number.isInteger(p.n) || p.n < 0 ||
            !["fila", "pesquisando", "processo", "nada", "falhou", "inconclusivo"].includes(p.estado)))) return;
      if (Array.isArray(detalhe.contatos) && Array.isArray(detalhe.processos) && resumo &&
          ["previstas", "feitas", "processos", "tribunais_com_processo", "enderecos", "telefones", "emails"]
            .every(k => Number.isInteger(resumo[k]) && resumo[k] >= 0) &&
          ["tribunais", "falhas", "inconclusivos"].every(k => Array.isArray(resumo[k]))) return detalhe;
    } catch { /* A tela genérica continua disponível pelo status. */ }
  }

  // A leitura mais pesada não segura o relógio do status. Ocultar a aba
  // cancela ambas. Só o horário da próxima leitura sobrevive à recarga.
  async function detalhar(lote) {
    const leitura = lote.leitura = new AbortController();
    if (lote.nacional) lote.proximaLeitura = Date.now() + 5000;
    try { salvar(lote); } catch { /* O acompanhamento em memória continua. */ }
    const limite = setTimeout(() => leitura.abort(), 8000);
    const detalhe = await lerDetalhe(lote, leitura.signal);
    clearTimeout(limite);
    if (lote.leitura !== leitura) return;
    lote.leitura = null;
    if (lote.terminal) {
      lote.terminal.detalhe = detalhe;
      concluir(lote);
    } else if (detalhe && lote.sequencia && lote.dados.tela === "processando:sequencia") {
      lote.detalhe = detalhe;
      atualizar(lote, pacote.sequencia(lote, lote.ultimoStatus, detalhe));
    } else if (detalhe) atualizar(lote, { ...lote.dados, detalhe });
    else {
      lote.ultimaResposta = null;
      // Fora da Busca Nacional, uma leitura que falhou espera 5 s antes da próxima.
      if (!lote.nacional && (lote.dados.tela === "processando:sequencia" || familiaDaEspera(lote) === "processos"))
        lote.proximaLeitura = Date.now() + 5000;
    }
  }

  // O prazo da cotação é uma duração em dias ou horas úteis. A previsão
  // com expediente e feriados vem do pedido. A próxima conferência é outro horário.
  async function lerDocumentos(lote) {
    const leitura = lote.leitura = new AbortController();
    const limite = setTimeout(() => leitura.abort(), 8000);
    lote.relerDocumentos = Date.now() + 60000;
    try {
      const r = await lerStatus(lote.id, leitura.signal, "?espera_documentos=1");
      if (lote.leitura !== leitura || lote.terminal || !r?.success || !Array.isArray(r.espera_documentos?.itens)) return;
      const documentos = r.espera_documentos.itens.filter(item => item.lote_id === lote.id);
      atualizar(lote, { ...lote.dados, documentos });
    } catch { /* O status continua acompanhando a emissão mesmo sem a previsão. */ }
    finally {
      clearTimeout(limite);
      if (lote.leitura === leitura) lote.leitura = null;
    }
  }

  async function consultar(lote) {
    if (document.hidden || lote.dados.final || lote.pedido) return;
    if (lote.terminal) return concluir(lote);
    clearTimeout(lote.timer);
    if (lote.retomarEm > Date.now()) {
      lote.timer = setTimeout(() => consultar(lote), lote.retomarEm - Date.now());
      return;
    }
    if (lote.falhas >= esperas.length) return falhou(lote);
    const pedido = lote.pedido = new AbortController();
    try {
      const lido = lote.pacote ? await pacote.ler(lote, pedido.signal) : await lerStatus(lote.id, pedido.signal);
      if (lote.pedido !== pedido) return;
      if (lido === undefined) return reconectar(lote);
      const r = lote.pacote ? lido : comPrevistas(lote, lido);
      if (r.success === false || (r.consulta_lote_id != null && Number(r.consulta_lote_id) !== lote.id))
        return falhou(lote);
      identificar(lote, lido.rede);
      notarFamilia(lote, r.rede, r !== lido);
      // Várias famílias seguem a rede, uma depois da outra, enquanto o lote não encerra.
      // No fim, o lote comum volta ao resultado de sempre.
      const sequencia = !lote.pacote && lote.sequencia && fontesDaRede(r.rede).length > 0;
      const emSequencia = sequencia && !encerrou(r);
      const dados = lote.pacote ? r.dados : emSequencia ? pacote.sequencia(lote, r, lote.detalhe) : resumo(lote, r);
      lote.falhas = 0;
      lote.retomarEm = 0;
      if (!lote.pacote && lido.rede?.alvos) {
        lote.rede = lido.rede;
        lote.lido = lido;
      }
      const recebidas = () => dados.fontes.filter(f => f.respondida).map(f => f.executada || f.chave).sort().join("|");
      if (dados.final) {
        invalidar?.();
        lote.leitura?.abort();
        lote.leitura = null;
        if (sequencia && lote.dados.tela === "processando:sequencia") {
          // A última cena mostra o achado da família que acabou de chegar.
          if (!lote.varios && recebidas() !== lote.ultimaResposta) {
            const detalhe = await lerDetalhe(lote, AbortSignal.any([pedido.signal, AbortSignal.timeout(8000)]));
            if (lote.pedido !== pedido) return;
            lote.detalhe = detalhe || lote.detalhe;
          }
          lote.ultimaCena = pacote.sequencia(lote, r, lote.detalhe);
        }
        lote.terminal = dados;
        concluir(lote);
      } else {
        if (dados.tela !== lote.dados.tela) {
          // Descarte a leitura da etapa anterior ao entrar ou sair da espera.
          lote.leitura?.abort();
          lote.leitura = null;
          lote.ultimaResposta = null;
          lote.relerDocumentos = 0;
        }
        // Com várias pessoas a cena anda só com a rede, sem leitura de detalhe.
        const espera = !lote.varios && familiaDaEspera(lote);
        if (dados.cartorio && !lote.varios)
          dados.pessoa = lote.apoio?.replace(/^Para /, "");
        if (emSequencia) {
          // Uma leitura a cada nova fonte recebida, nunca com mais de uma pessoa.
          lote.ultimoStatus = r;
          const lidas = recebidas();
          if (!lote.varios && !lote.leitura && lote.proximaLeitura <= Date.now() &&
              ((lidas && lidas !== lote.ultimaResposta) || lote.nacional)) {
            lote.ultimaResposta = lidas;
            detalhar(lote);
          }
        } else if (dados.tela === "emissao") {
          dados.documentos = lote.dados.documentos;
          if (!lote.leitura && Date.now() >= lote.relerDocumentos) lerDocumentos(lote);
        } else if (!dados.tela && lote.nacional && !lote.varios) {
          dados.detalhe = lote.dados.detalhe;
          if (!lote.leitura && lote.proximaLeitura <= Date.now()) detalhar(lote);
        } else if ((!dados.tela || dados.tela === "resultado:rural") && (porResposta(espera) || espera === "processos")) {
          // A rede comanda a cena. Uma leitura por mudança de fontes recebidas,
          // além da leitura definitiva. Nunca gravar o conteúdo no navegador.
          dados.detalhe = lote.dados.detalhe;
          const lidas = recebidas();
          // Bens traz também o estado de manutenção antes do primeiro achado.
          if (!lote.leitura && (lidas || espera === "bens") && lidas !== lote.ultimaResposta &&
              (espera !== "processos" || lote.proximaLeitura <= Date.now())) {
            lote.ultimaResposta = lidas;
            detalhar(lote);
          }
        }
        atualizar(lote, dados);
        const intervalo = Date.now() - lote.inicio >= 120000 ? 5000 : 1500;
        lote.timer = setTimeout(() => consultar(lote), intervalo);
      }
    } catch {
      if (!pedido.signal.aborted) falhou(lote);
    } finally {
      if (lote.pedido === pedido) lote.pedido = null;
    }
  }
  function iniciar(info, mostrar, url = caminho(info.id)) {
    const lote = { ...info, url, falhas: 0, retomarEm: 0 };
    if (!Number.isSafeInteger(lote.casoId) || lote.casoId <= 0) delete lote.casoId;
    if (!Number.isSafeInteger(lote.pessoaId) || lote.pessoaId <= 0) {
      delete lote.familia;
      delete lote.pessoaId;
    }
    lote.proximaLeitura = Math.min(Number(lote.proximaLeitura) || 0, Date.now() + 5000);
    const anterior = lotes.get(info.id);
    if (anterior) {
      if (mostrar) exibir(anterior);
      return;
    }
    if (lote.pacote) lote.dados = pacote.iniciar(lote);
    else {
      const pendente = { status: "pendente" };
      const r = comPrevistas(lote, pendente);
      if (r !== pendente) notarFamilia(lote, r.rede, true);
      lote.dados = lote.sequencia && r !== pendente ? pacote.sequencia(lote, r) : resumo(lote, r);
    }
    salvar(lote);
    lotes.set(lote.id, lote);
    if (mostrar) exibir(lote);
    else pilula();
    publicar(lote);
    consultar(lote);
  }
  document.addEventListener("visibilitychange", () => {
    for (const lote of lotes.values()) {
      if (document.hidden) parar(lote);
      else consultar(lote);
    }
  });
  // O quadro desmonta sua coluna ao sair. Com a rede em memória, a nova
  // gaveta de objetivo já pode estar aberta durante o mesmo hashchange.
  // O endereço de um resultado (#consulta/...) é a própria gaveta: o roteador a abre.
  window.addEventListener("hashchange", () => {
    if (gaveta.el.dataset.modo !== "preso" && !location.hash.startsWith("#consulta/")) gaveta.fechar();
  });
  try {
    for (const chave of Object.keys(sessionStorage).filter(k => k.startsWith(prefixo))) {
      try {
        const info = JSON.parse(sessionStorage.getItem(chave));
        if (Number.isSafeInteger(info.id) && info.id > 0 && chave === prefixo + info.id) iniciar(info, false);
      } catch { sessionStorage.removeItem(chave); }
    }
  } catch { /* A indisponibilidade do armazenamento não impede a navegação. */ }

  function acompanhar(r, contexto, mostrar) {
    try {
      const url = new URL(r.redirect_url, location.href);
      const id = Number(url.pathname.match(/^\/app\/consulta\/lote\/(\d+)\/?$/)?.[1]);
      const ids = new Set([id, ...(r.busca_nacional_lote_ids || []), ...(r.lote_ids || [])].map(Number));
      // Vários lotes de um pedido do Catálogo (Busca Nacional por ficha ou com outras consultas): o Histórico mostra todos.
      if (contexto.catalogo && [...ids].filter(n => n > 0).length > 1) {
        if (mostrar) {
          gaveta.fechar();
          location.hash = "consultas/historico";
        }
        return toast?.("Pedido enviado. Acompanhe no Histórico.");
      }
      const nacionalId = contexto.nacional ? Number(r.busca_nacional_lote_ids?.[0] || id) : null;
      const misto = contexto.pacote?.length && nacionalId && nacionalId !== id && ids.has(nacionalId);
      if ([...ids].some(n => !Number.isSafeInteger(n) || n <= 0) || ids.size !== (misto ? 2 : 1) ||
          (r.consulta_lote_id && Number(r.consulta_lote_id) !== id)) return location.assign(r.redirect_url);
      if (contexto.pacote?.length) contexto.nacionalId = nacionalId;
      iniciar({ ...contexto, id, inicio: Date.now() }, mostrar, r.redirect_url);
    } catch { location.assign(r.redirect_url); }
  }
  return { acompanhar, verResultado, verConsulta, paginaResultado: resultado.pagina, sairDaPagina: resultado.sairDaPagina, observarLotes };
};
