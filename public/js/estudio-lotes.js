"use strict";

// Um acompanhamento por lote, independente da vida do catálogo e da gaveta.
window.estudioLotes = function (gaveta, icone, reabrir, invalidar) {
  const prefixo = "estudio:lote:" + document.body.dataset.account + ":";
  const lotes = new Map();
  const esperas = [2000, 4000, 8000];
  const pilulas = document.createElement("div");
  pilulas.className = "pilulas";
  pilulas.setAttribute("aria-live", "polite");
  document.body.append(pilulas);
  let aberto;
  const caminho = (id) => "/app/consulta/lote/" + id;
  const texto = (s) => String(s || "").replace(/\s*(?:·|—)\s*/g, ", ");

  // total_resultados conta fichas do lote. Só f.quantidade informa quantos itens a fonte achou.
  function linha(nome, f) {
    const estado = f.estado || f.status;
    if (["erro", "falha", "timeout"].includes(estado) || f.desfecho === "erro")
      return { nome, texto: "Falhou", tom: "aviso" };
    if (["nao_aplicada", "aguardando_retorno", "em_emissao"].includes(estado) || f.desfecho === "indeterminado")
      return { nome, texto: texto(f.label) || "Aguardando retorno", tom: "aviso" };
    if (["processando", "consultando"].includes(estado))
      return { nome, texto: "Consultando", tom: "andando", ativa: true };
    if (["recebida", "concluido", "sucesso", "finalizado", "vazio"].includes(estado)) {
      const n = f.quantidade;
      if (estado === "vazio" || n === 0 || /^(NADA_ENCONTRADO|SEM_RESULTADOS|NAO_ENCONTRADO)$/i.test(f.veredito))
        return { nome, texto: "Nada encontrado", tom: "ok", quantidade: n === 0 ? 0 : null };
      if (Number.isInteger(n) && n > 0)
        return { nome, texto: "Achou " + n, tom: "ok", quantidade: n };
      return { nome, texto: "Resposta recebida", tom: "ok" };
    }
    return { nome, texto: "Na fila" };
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
      grupos.get(chave).push(linha(nome, f));
    }
    return [...grupos.values()].map(grupo => {
      const [primeira] = grupo;
      if (grupo.length === 1) return primeira;
      const pendente = grupo.find(x => x.ativa) || grupo.find(x => !x.tom);
      if (pendente) return pendente;
      const quantidade = somarQuantidades(grupo);
      if (quantidade !== null) return linha(primeira.nome, { estado: "recebida", quantidade });
      if (grupo.every(x => x.texto === primeira.texto)) return { ...primeira, quantidade: null };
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
      : lote.fontes.map(nome => linha(nome, { status }));
    if (erro) {
      for (const fonte of fontes) {
        if (!fonte.tom || fonte.ativa) Object.assign(fonte, { ativa: false, tom: "aviso", texto: "Falhou" });
      }
    }
    const fim = r.rede?.encerrado_em || r.rede?.iniciado_em;
    if (final && fim && Number.isFinite(Date.parse(fim))) {
      for (const f of fontes) {
        if (f.texto === "Nada encontrado") f.data = new Date(fim).toLocaleDateString("pt-BR", { timeZone: "America/Sao_Paulo" });
      }
    }
    const avisos = fontes.some(f => f.tom === "aviso");
    const total = final && !erro && !avisos ? somarQuantidades(fontes) : null;
    return {
      final, fontes, erro,
      situacao: erro ? "A Consulta Falhou" : avisos ? "Consulta com Ressalvas" : "Consulta Concluída",
      tom: erro || avisos ? "aviso" : "ok",
      quantidade: total === null ? "" : total === 0 ? "Nada encontrado" : total + (total === 1 ? " resultado" : " resultados"),
      mensagem: erro ? texto(r.ui_error?.message || r.mensagem || "A fonte não concluiu a consulta.")
        : final ? "" : texto(r.mensagem || "Você pode fechar este painel. A consulta continua."),
      orientacao: erro || avisos ? "Abra o resultado completo e confira a situação de cada fonte antes de tentar novamente." : "",
    };
  }

  // O alvo só vive em memória. Após recarregar, a rede pode identificar a ficha
  // novamente sem guardar nome, telefone ou documento em sessionStorage.
  function identificar(lote, rede) {
    if (lote.apoio || !rede?.alvos?.length) return;
    const [alvo] = rede.alvos;
    const n = rede.total_alvos || rede.alvos.length;
    const nome = alvo.nome && alvo.nome !== "Alvo da consulta" ? tituloEstudio(alvo.nome) : alvo.documento;
    if (n > 1) lote.apoio = "Para " + n + " fichas";
    else if (nome) lote.apoio = "Para " + nome;
    if (lote.apoio && aberto === lote && gaveta.el.open) gaveta.apoio(lote.apoio);
  }

  function salvar(lote) {
    // Sem documentos, motivo, resposta da fonte ou chave de cobrança.
    const { id, titulo, fontes, inicio, simbolo, familia, pessoaId, nacional, descobrir } = lote;
    const extra = familia ? { familia, pessoaId, nacional, descobrir } : {};
    sessionStorage.setItem(prefixo + id, JSON.stringify({ id, titulo, fontes, inicio, simbolo, ...extra }));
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
  function voltar(lote, descoberta) {
    aberto = null;
    retirar(lote);
    reabrir(lote, descoberta);
  }

  function exibir(lote) {
    if (lote.descobrir && lote.dados.final && lote.dados.detalhe && !lote.dados.erro) {
      const locais = lote.dados.detalhe.contatos.filter(c => c.tipo === "endereco" && c.uf);
      locais.sort((a, b) => (b.visto_em || "").localeCompare(a.visto_em || ""));
      return voltar(lote, { uf: locais[0]?.uf });
    }
    aberto = lote;
    const final = lote.dados.final;
    const classe = final ? EstudioTela.Resultado : EstudioTela.Processando;
    lote.tela = EstudioTela.montar((final ? "resultado:" : "processando:") + lote.simbolo, lote.dados, classe);
    const link = document.createElement("a");
    link.href = lote.url;
    link.className = final ? "grande bp" : "grande";
    link.textContent = final ? "Ver o Resultado Completo" : "Abrir em Tela Cheia";
    const conteudo = { apoio: lote.apoio || "", etapa: final ? 2 : 1, corpo: lote.tela.el, pe: link };
    if (gaveta.el.open && !lote.descobrir) gaveta.atualizar(conteudo);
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
  function reconectar(lote) {
    // Após a terceira falha, a última espera antecede a ida ao lote, sem quarto GET.
    const espera = esperas[lote.falhas++];
    lote.retomarEm = Date.now() + espera;
    atualizar(lote, { ...lote.dados, mensagem: "Reconectando" });
    lote.timer = setTimeout(() => consultar(lote), espera);
  }

  async function lerStatus(id, signal) {
    // Só a rede e os erros do servidor permitem nova tentativa. Qualquer
    // resposta inválida, inclusive JSON malformado, segue para a página do lote.
    try {
      const resposta = await fetch(caminho(id) + "/status", {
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

  async function lerDetalhe(lote, signal) {
    try {
      const r = await fetch("/app/investigacao/estudio/consultas/lote/" + lote.id, {
        headers: { Accept: "application/json" }, cache: "no-store", signal,
      });
      if (!r.ok || r.redirected) return;
      const detalhe = await r.json();
      if (Array.isArray(detalhe.contatos) && Array.isArray(detalhe.processos) && detalhe.resumo) return detalhe;
    } catch { /* A tela genérica continua disponível pelo status. */ }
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
      const r = await lerStatus(lote.id, pedido.signal);
      if (lote.pedido !== pedido) return;
      if (r === undefined) return reconectar(lote);
      if (r.success === false || (r.consulta_lote_id != null && Number(r.consulta_lote_id) !== lote.id))
        return falhou(lote);
      const dados = resumo(lote, r);
      lote.falhas = 0;
      lote.retomarEm = 0;
      identificar(lote, r.rede);
      if (dados.final) {
        invalidar?.();
        if (lote.descobrir && !dados.erro) {
          dados.detalhe = await lerDetalhe(lote, pedido.signal);
          if (lote.pedido !== pedido) return;
        }
        lote.terminal = dados;
        concluir(lote);
      } else {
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
