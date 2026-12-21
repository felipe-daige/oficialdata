"use strict";

// Um acompanhamento por lote, independente da vida do catálogo e da gaveta.
window.estudioLotes = function (gaveta, icone) {
  const prefixo = "estudio:lote:" + document.body.dataset.account + ":";
  const lotes = new Map();
  const pilulas = document.createElement("div");
  pilulas.className = "pilulas";
  pilulas.setAttribute("aria-live", "polite");
  document.body.append(pilulas);
  let aberto;
  const caminho = (id) => "/app/consulta/lote/" + id;
  const texto = (s) => String(s || "").replace(/\s*(?:·|—)\s*/g, ", ");

  // total_resultados conta linhas do lote. Nunca distribuí-lo entre as fontes.
  function linha(nome, f) {
    const estado = f.estado || f.status;
    const n = f.total_resultados ?? f.quantidade;
    if (["erro", "falha", "timeout"].includes(estado) || f.desfecho === "erro")
      return { nome, texto: "Falhou", tom: "aviso" };
    if (["nao_aplicada", "aguardando_retorno", "em_emissao"].includes(estado) || f.desfecho === "indeterminado")
      return { nome, texto: texto(f.label) || "Aguardando retorno", tom: "aviso" };
    if (["processando", "consultando"].includes(estado))
      return { nome, texto: "Consultando", tom: "andando", ativa: true };
    if (["recebida", "concluido", "sucesso", "finalizado", "vazio"].includes(estado)) {
      const vazio = estado === "vazio" || n === 0 || /^(NADA_ENCONTRADO|SEM_RESULTADOS|NAO_ENCONTRADO)$/i.test(f.veredito);
      return { nome, texto: vazio ? "Nada encontrado" : n > 0 ? "Achou " + n : "Resposta recebida", tom: "ok", quantidade: vazio ? 0 : n };
    }
    return { nome, texto: "Na fila" };
  }

  // A mesma fonte em várias fichas ocupa uma linha. Só somamos contagens explícitas.
  function porFonte(lista) {
    const grupos = new Map();
    for (const f of lista) {
      const nome = texto(tituloEstudio(f.nome || f.label || f.chave));
      const chave = f.chave || nome;
      if (!grupos.has(chave)) grupos.set(chave, []);
      grupos.get(chave).push(linha(nome, f));
    }
    return [...grupos.values()].map(grupo => {
      const [primeira] = grupo;
      if (grupo.length === 1) return primeira;
      const pendente = grupo.find(x => x.ativa) || grupo.find(x => !x.tom);
      if (pendente) return pendente;
      if (grupo.every(x => Number.isInteger(x.quantidade))) {
        const quantidade = grupo.reduce((n, x) => n + x.quantidade, 0);
        return linha(primeira.nome, { estado: "recebida", quantidade });
      }
      if (grupo.every(x => x.texto === primeira.texto)) return primeira;
      const avisos = grupo.some(x => x.tom === "aviso");
      return { nome: primeira.nome, texto: avisos ? "Com ressalvas" : "Resposta recebida", tom: avisos ? "aviso" : "ok" };
    });
  }

  function resumo(lote, r) {
    // "concluido" no cache pode ser só o fim de uma etapa. A rede lê o lote no banco.
    const status = r.status === "concluido" && r.rede?.status ? r.rede.status : r.status;
    const erro = ["erro", "falha", "timeout"].includes(status);
    const final = erro || ["finalizado", "concluido"].includes(status);
    if (!final && !["pendente", "processando"].includes(status)) throw Error("Status inválido");
    const alvos = r.rede?.alvos || [];
    const rede = alvos.flatMap(a => a.fontes || []);
    const trilha = Array.isArray(r.trilha_etapas) ? r.trilha_etapas.filter(f => f?.chave || f?.nome) : [];
    const lista = rede.length ? rede : trilha;
    const fontes = lista.length ? porFonte(lista)
      : lote.fontes.map(nome => linha(nome, { status, total_resultados: lote.fontes.length === 1 ? r.total_resultados : null }));
    if (erro) {
      for (const fonte of fontes) {
        if (!fonte.tom || fonte.ativa) Object.assign(fonte, { ativa: false, tom: "aviso", texto: "Falhou" });
      }
    }
    const total = r.total_resultados;
    const avisos = fontes.some(f => f.tom === "aviso");
    return {
      final, fontes, erro,
      situacao: erro ? "A Consulta Falhou" : avisos ? "Consulta com Ressalvas" : "Consulta Concluída",
      tom: erro || avisos ? "aviso" : "ok",
      quantidade: Number.isInteger(total) ? total + (total === 1 ? " resultado" : " resultados") : "",
      mensagem: erro ? texto(r.ui_error?.message || r.mensagem || "A fonte não concluiu a consulta.")
        : final ? "" : texto(r.mensagem || "Você pode fechar este painel. A consulta continua."),
      orientacao: erro || avisos ? "Abra o resultado completo e confira a situação de cada fonte antes de tentar novamente." : "",
    };
  }

  function salvar(lote) {
    // Sem documentos, motivo, resposta da fonte ou chave de cobrança.
    const { id, titulo, fontes, inicio, simbolo } = lote;
    sessionStorage.setItem(prefixo + id, JSON.stringify({ id, titulo, fontes, inicio, simbolo }));
  }
  function parar(lote) {
    clearTimeout(lote.timer);
    lote.pedido?.abort();
    lote.pedido = null;
  }
  function retirar(lote) {
    parar(lote);
    lotes.delete(lote.id);
    lote.pil?.remove();
    sessionStorage.removeItem(prefixo + lote.id);
  }
  function pilula(lote) {
    if (aberto === lote) return;
    const final = lote.dados.final;
    if (lote.pil?.dataset.final === String(final)) return;
    const btn = document.createElement("button");
    btn.className = "pil";
    btn.dataset.final = String(final);
    const situacao = final ? lote.dados.situacao : "Consultando";
    btn.setAttribute("aria-label", lote.titulo + ", " + situacao.toLowerCase());
    btn.innerHTML = '<span class="texto"><b></b><span class="apoio"></span></span><span class="ver">Ver</span>';
    btn.prepend(icone(lote.simbolo));
    btn.querySelector("b").textContent = lote.titulo;
    btn.querySelector(".apoio").textContent = situacao;
    if (!final) btn.querySelector(".texto").insertAdjacentHTML("beforeend", '<span class="barq"><i></i></span>');
    btn.onclick = () => {
      if (lote.fallback) return location.assign(lote.url);
      try { exibir(lote); } catch { location.assign(lote.url); }
    };
    if (lote.pil) {
      const comFoco = document.activeElement === lote.pil;
      lote.pil.replaceWith(btn);
      if (comFoco) btn.focus({ preventScroll: true });
    } else pilulas.append(btn);
    lote.pil = btn;
  }
  function exibir(lote) {
    aberto = lote;
    const final = lote.dados.final;
    const classe = final ? EstudioTela.Resultado : EstudioTela.Processando;
    lote.tela = EstudioTela.montar((final ? "resultado:" : "processando:") + lote.simbolo, lote.dados, classe);
    const link = document.createElement("a");
    link.href = lote.url;
    link.className = final ? "grande bp" : "grande";
    link.textContent = final ? "Ver o Resultado Completo" : "Abrir em Tela Cheia";
    const conteudo = { apoio: "Consulta #" + lote.id, etapa: final ? 2 : 1, corpo: lote.tela.el, pe: link };
    if (gaveta.el.open) gaveta.atualizar(conteudo);
    else gaveta.abrir({ ...conteudo, titulo: lote.titulo, selo: icone(lote.simbolo) });
    lote.pelaPilula = lote.pelaPilula || !!lote.pil;
    lote.resultadoExibido = final;
    lote.pil?.remove();
    lote.pil = null;
  }
  gaveta.el.addEventListener("gaveta:fechada", () => {
    if (!aberto) return;
    const lote = aberto;
    aberto = null;
    lote.tela = null;
    if (lote.resultadoExibido) retirar(lote);
    else {
      pilula(lote);
      if (lote.pelaPilula) lote.pil.focus({ preventScroll: true });
    }
  });
  function falhou(lote) {
    const visivel = aberto === lote && gaveta.el.open && !gaveta.el.classList.contains("sai");
    retirar(lote);
    if (visivel) location.assign(lote.url);
    else {
      // Um erro em segundo plano não interrompe outra tarefa.
      lote.fallback = true;
      lote.dados = { final: true, situacao: "Abrir Resultado" };
      pilula(lote);
    }
  }
  function atualizar(lote, dados) {
    lote.dados = dados;
    if (aberto !== lote) pilula(lote);
    else if (gaveta.el.classList.contains("sai") || !gaveta.el.open) return; // O fechamento já está em curso.
    else if (dados.final) exibir(lote);
    else lote.tela.recebe(dados);
  }
  function concluir(lote) {
    // A aba pode sumir durante o intervalo mínimo. A resposta já é definitiva.
    const espera = lote.inicio + 1200 - Date.now();
    if (espera > 0) {
      lote.timer = setTimeout(() => concluir(lote), espera);
      return;
    }
    try { atualizar(lote, lote.terminal); } catch { falhou(lote); }
  }
  async function consultar(lote) {
    if (document.hidden || lote.dados.final || lote.pedido) return;
    if (lote.terminal) return concluir(lote);
    clearTimeout(lote.timer);
    const pedido = lote.pedido = new AbortController();
    try {
      const resposta = await fetch(caminho(lote.id) + "/status", {
        headers: { Accept: "application/json" }, cache: "no-store", signal: pedido.signal,
      });
      if (!resposta.ok || resposta.redirected) throw Error("Status indisponível");
      const r = await resposta.json();
      if (lote.pedido !== pedido) return;
      if (r.success === false || (r.consulta_lote_id && Number(r.consulta_lote_id) !== lote.id))
        throw Error("Lote inválido");
      const dados = resumo(lote, r);
      if (dados.final) {
        lote.terminal = dados;
        concluir(lote);
      } else {
        atualizar(lote, dados);
        lote.timer = setTimeout(() => consultar(lote), 1500);
      }
    } catch {
      if (!pedido.signal.aborted) falhou(lote);
    } finally {
      if (lote.pedido === pedido) lote.pedido = null;
    }
  }
  function iniciar(info, mostrar, url = caminho(info.id)) {
    const lote = { ...info, url };
    const anterior = lotes.get(info.id);
    if (anterior) {
      if (mostrar) exibir(anterior);
      return;
    }
    lote.dados = resumo(lote, { status: "pendente" });
    salvar(lote);
    if (mostrar) exibir(lote);
    else pilula(lote);
    lotes.set(lote.id, lote);
    consultar(lote);
  }
  document.addEventListener("visibilitychange", () => {
    for (const lote of lotes.values()) {
      if (document.hidden) parar(lote);
      else consultar(lote);
    }
  });
  window.addEventListener("hashchange", () => gaveta.fechar());
  try {
    for (const chave of Object.keys(sessionStorage).filter(k => k.startsWith(prefixo))) {
      try {
        const info = JSON.parse(sessionStorage.getItem(chave));
        if (Number.isSafeInteger(info.id) && info.id > 0 && chave === prefixo + info.id) iniciar(info, false);
      } catch { sessionStorage.removeItem(chave); }
    }
  } catch { /* A indisponibilidade do armazenamento não impede a navegação. */ }

  return function acompanhar(r, contexto, mostrar) {
    try {
      const url = new URL(r.redirect_url, location.href);
      const id = Number(url.pathname.match(/^\/app\/consulta\/lote\/(\d+)\/?$/)?.[1]);
      const ids = new Set([id, ...(r.busca_nacional_lote_ids || []), ...(r.lote_ids || [])].map(Number));
      if (!Number.isSafeInteger(id) || id <= 0 || ids.size !== 1 || (r.consulta_lote_id && Number(r.consulta_lote_id) !== id))
        return location.assign(r.redirect_url);
      iniciar({ ...contexto, id, inicio: Date.now() }, mostrar, r.redirect_url);
    } catch { location.assign(r.redirect_url); }
  };
};
