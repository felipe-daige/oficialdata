"use strict";
// Cada regra lê somente o recorte do resultado da própria família. A ordem é fixa: primeiro o que
// falta no mesmo assunto, depois outro assunto. `mostra` diz o que a consulta sugerida pode trazer,
// sem repetir o resultado, que já está logo acima do cartão.
// A ficha orienta o texto e exclui repetições. O catálogo prepara o Escolher.
window.estudioProximoPasso = function ({ familias, gaveta, icone, esc, precoMatricula, pedirMatriculas, pedirInteiroTeor, toast }) {
  const { formatarReais } = moedaEstudio;
  const DISPENSAR_DIAS = 30;
  const dispensadas = new Set((() => {
    try { return JSON.parse(document.body.dataset.sugestoesDispensadas || "[]"); } catch { return []; }
  })());
  const chaveDe = item => item.origem + ":" + (item.id || item.base || item.fonte || item.familia);
  const alvoDe = (item, pessoa) => item.teor ? "r:" + item.teor.resultado_id : "p:" + pessoa.id;
  const dispensada = (item, pessoa) => dispensadas.has(chaveDe(item) + "|" + alvoDe(item, pessoa));

  // O que apareceu, foi tocado, dispensado ou virou consulta. A medição nunca atrapalha a tela.
  const vistas = new Set();
  let tocada = null;
  function medir(tipo, { sugestao, alvo }) {
    return fetch("/app/eventos-uso", {
      method: "POST", keepalive: true,
      headers: { Accept: "application/json", "Content-Type": "application/json",
        "X-CSRF-TOKEN": document.querySelector('meta[name="csrf-token"]')?.content || "" },
      body: JSON.stringify({ eventos: [{ tela: location.pathname, tipo, sugestao, alvo }] }),
    }).then(r => r.ok, () => false);
  }
  gaveta.el.addEventListener("pedido:enviado", () => {
    if (tocada) medir("sugestao_convertida", tocada);
    tocada = null;
  });
  // Quem saiu para depositar ainda pode voltar ao mesmo pedido.
  gaveta.el.addEventListener("gaveta:fechada", () => { if (!window.pedidoGuardadoEstudio) tocada = null; });
  // Só conta quando o cartão entra na tela. Numa categoria fechada, ninguém o viu.
  function acompanharCartao(card, item, pessoa) {
    const evento = { sugestao: chaveDe(item), alvo: alvoDe(item, pessoa) };
    const marca = evento.sugestao + "|" + evento.alvo;
    const olho = new IntersectionObserver(entradas => {
      if (!entradas.some(x => x.isIntersecting)) return;
      olho.disconnect();
      if (!vistas.has(marca)) medir("sugestao_vista", evento);
      vistas.add(marca);
    });
    olho.observe(card);
    // Antes da ação do próprio botão, que pode trocar a tela.
    card.querySelector(":scope > button").addEventListener("click", () => {
      tocada = evento;
      medir("sugestao_tocada", evento);
    }, true);
    const nao = document.createElement("button");
    nao.type = "button";
    nao.className = "odLink naoProximo";
    nao.textContent = "Agora Não";
    nao.onclick = async () => {
      nao.disabled = true;
      if (!await medir("sugestao_dispensada", evento)) {
        nao.disabled = false;
        return toast("Não foi possível guardar. Tente de novo.", { estado: "falhou" });
      }
      dispensadas.add(marca);
      olho.disconnect();
      card.remove();
      if (gaveta.el.open) gaveta.el.querySelector("h2")?.focus({ preventScroll: true });
      toast(`Esta sugestão só volta depois de ${DISPENSAR_DIAS} dias.`);
    };
    let links = card.querySelector(".linksProximo");
    if (!links) card.append(links = Object.assign(document.createElement("div"), { className: "linksProximo" }));
    links.append(nao);
    return card;
  }

  const local = x => [x.cidade && tituloEstudio(x.cidade), x.uf].filter(Boolean).join("/");
  const alternativa = (familia, simbolo, titulo, mostra, acao) => ({ familia, simbolo, titulo, mostra, acao });

  const normalizar = nome => nome?.normalize("NFD").replace(/\p{M}/gu, "").toLowerCase().trim().replace(/\s+/g, " ");

  // A ficha define o tratamento. Sem o campo Sexo, usar o primeiro nome, sem deduzir pelo papel.
  function bensDe(ficha) {
    const { p, dados } = ficha;
    if (p.documento.length === 14) return "Bens da Empresa";
    const sexo = familias.sexoDaFicha(ficha);
    if (sexo) return sexo === "F" ? "Bens em Nome Dela" : "Bens em Nome Dele";
    const nome = [p.nome, dados?.resumo?.nome].find(n => /^\s*\p{L}/u.test(n || ""));
    return "Bens em Nome " + (nome ? "de " + tituloEstudio(nome.trim().split(/\s+/)[0]) : "da Pessoa");
  }

  // O lote traz na mesma chave uma quantia em reais ou a faixa escrita pela fonte.
  function rendaPresumida(renda) {
    if (renda?.fonte !== "renda_presumida") return;
    const { faixa } = renda;
    if (typeof faixa === "number") return Number.isFinite(faixa) && faixa > 0 ? formatarReais(faixa) : undefined;
    if (typeof faixa !== "string") return;
    const texto = normalizar(faixa).replace(/^r\$\s*/, "");
    if (!/[\p{L}\d]/u.test(texto) || /^(?:sem renda|nao informad[ao]|zero(?: reais)?)\.?$/.test(texto)) return;
    // Rejeitar zero mesmo com moeda e centavos, preservando faixas como “R$ 0 a R$ 500”.
    if (texto.startsWith("-") || (/\d/.test(texto) && !/[1-9]/.test(texto))) return;
    return faixa.trim();
  }

  const regras = {
    bens: {
      propor(d) {
        const pedidos = d.bens?.imoveis?.filter(i => i.matricula);
        if (!pedidos?.length) return;
        const n = pedidos.length;
        return { familia: "matricula", simbolo: "registro", pedidos,
          titulo: n === 1 ? "Pedir a Matrícula" : `Pedir as ${n} Matrículas`,
          mostra: "Quem é o dono hoje, hipotecas, penhoras e vendas anteriores." };
      },
      sem: alternativa("processos", "processo", "Buscar Processos", "Penhora ou bloqueio de um bem que a pesquisa não achou."),
    },
    processos: {
      propor(d) {
        const p = d.processos?.find(p => /^(réu?|polo passivo)$/iu.test(p.papel) &&
          /\bcobrança\b/iu.test([p.classe, p.assunto].join(" ")));
        if (p) return { familia: "bens", simbolo: "home", cobranca: p, mostra: "Imóveis e empresas que podem garantir o pagamento." };
      },
      sem: alternativa("localizar", "pin", "Endereços e Telefones", "Um endereço recente, que pode indicar outro tribunal para procurar."),
    },
    localizar: {
      propor(d) {
        const data = Date.parse(d.resumo.consultado_em?.slice(0, 10));
        const recente = d.contatos?.filter(c => c.tipo === "endereco" && /^[A-Z]{2}$/.test(c.uf) &&
          Date.parse(c.visto_em) <= data && data - Date.parse(c.visto_em) <= 90 * 86400000)
          .sort((a, b) => b.visto_em.localeCompare(a.visto_em))[0];
        if (!recente) return;
        return { familia: "processos", simbolo: "processo", tribunais: true, uf: recente.uf,
          titulo: "Processos nos Tribunais de " + recente.uf, mostra: `Processos no estado do endereço mais recente, em ${local(recente)}.` };
      },
      sem: alternativa("processos", "processo", "Buscar Processos", "Outro endereço, informado num processo."),
    },
    certidoes: {
      propor(d) {
        const positivas = d.certidoes?.filter(c => c.estado === "positiva");
        const c = positivas?.find(c => c.processo) || positivas?.[0];
        if (!c) return;
        return { id: "positiva", familia: "processos", simbolo: "processo", positiva: c,
          titulo: c.processo ? "Ver o Processo da Positiva" : "Ver a Certidão Positiva",
          mostra: "O que a certidão informa e o documento em PDF." };
      },
      sem: alternativa("dividas", "wallet", "Dívidas e Protestos", "Protestos em cartório e dívidas com o governo."),
    },
    dividas: {
      propor(d) {
        const abertas = d.dividas?.filter(x => !x.nada) || [];
        const protesto = abertas.find(x => x.fonte === "protestos" && x.credor);
        return [
          abertas.some(x => x.fonte === "pgfn_devedores") && { familia: "certidoes", fonte: "cnd_federal", simbolo: "certificate",
            titulo: "Ver se Está Parcelada", acao: "Emitir Certidão Federal",
            mostra: "Se a dívida com a União foi parcelada ou suspensa. Nesse caso, a certidão sai com efeito de negativa." },
          { familia: "dividas", fonte: "protestos", simbolo: "wallet", titulo: "Falta Ver os Protestos", acao: "Consultar Protestos",
            mostra: "Dívida com banco, loja ou pessoa que foi levada a cartório. Busca na CENPROT, a central dos cartórios." },
          protesto && { id: "certidao_protesto", familia: "certidoes", simbolo: "certificate", protesto, titulo: "Certidão do Protesto",
            mostra: "O cartório, a data e o valor para pedir a certidão." },
        ].filter(Boolean);
      },
      sem: { ...alternativa("certidoes", "certificate", "Provar com as Certidões",
        "O documento oficial, com validade, da Receita e da Justiça do Trabalho.", "Emitir"), serve: true },
    },
    matricula: {
      propor({ matricula }) {
        if (matricula?.status !== "concluida") return;
        return [
          // A imagem da matrícula não vale como prova. Com penhora, o processo pede a certidão.
          matricula.pedido && matricula.onus?.some(o => o.tipo === "Penhora") && { id: "inteiro_teor", familia: "matricula", simbolo: "certificate",
            teor: matricula, serve: true, titulo: "Pedir a Certidão Oficial",
            mostra: "A mesma matrícula, com fé pública, para juntar no processo." },
          matricula.donos.length && { familia: "processos", simbolo: "processo", titulares: matricula.donos,
            mostra: "Cobranças e penhoras contra quem consta como titular do imóvel." },
        ].filter(Boolean);
      },
    },
    rural: {
      propor(d, fila) {
        if (fila) return { familia: "aviso", simbolo: "clock", aviso: true, olho: true,
          titulo: `Avisar Quando o ${fila.nome} Chegar`, motivo: "O documento está na fila do órgão. O aviso no Estúdio é grátis." };
      },
    },
    vinculos: {
      propor({ vinculos }) {
        for (const pista of vinculos.pistas) {
          for (const nome of pista.socios) {
            // A pista traz nomes. Não escolher entre homônimos nem completar documento mascarado.
            const socios = vinculos.socios.filter(s => normalizar(s.nome) === normalizar(nome));
            if (!nome || socios.length !== 1) continue;
            const documento = (socios[0].documento || "").toUpperCase().replace(/[.\s/-]/g, "");
            if (!/^(?:\d{11}|[A-Z0-9]{12}\d{2})$/.test(documento) || !FichaMascaras.documentoValido(documento)) continue;
            const vinculo = { documento, nome };
            return { familia: "ficha", simbolo: "pessoa", vinculo,
              titulo: "Abrir a Ficha de " + tituloEstudio(nome),
              mostra: "Processos, dívidas e bens de quem também é do quadro de " + pista.empresa.replace(/\.$/, "") + "." };
          }
        }
      },
    },
    credito: {
      propor({ credito, credito_reunido: reunido }) {
        if (reunido) return ["serasa", "quod", "protestos"].filter(base => base === "protestos"
          ? !reunido.consulta_protestos && reunido.protestos?.fonte !== "protestos"
          : !reunido.bases.some(b => b.chave === base && b.consultada)).map(base => ({
          familia: "credito", fonte: basesCreditoEstudio.fontes[base], base,
          titulo: base === "protestos" ? "Consultar Protestos" : "Consultar a " + basesCreditoEstudio.nomes[base],
          motivo: base === "protestos" ? "Confira os registros em cartório." : "Pode ter dívida que falta aqui.",
        }));
        const n = credito?.negativacoes?.protestos;
        if (n > 0) return { familia: "dividas", fonte: "protestos", simbolo: "wallet",
          titulo: n === 1 ? "Ver o Protesto" : `Ver os ${n} Protestos`,
          motivo: `A consulta de crédito avisou que há ${n === 1 ? "protesto" : "protestos"}, sem dizer o cartório nem o valor. Busca na CENPROT, a central dos cartórios.` };
        const renda = rendaPresumida(credito?.renda);
        if (renda) return alternativa("localizar", "pin", "Endereços e Telefones",
          "Onde encontrar a pessoa, com a data em que cada contato foi visto.");
      },
    },
  };

  function propostas(resultados) {
    const porFamilia = new Map(resultados.map(({ familia, dados }) => {
      if ((!familia || familia === "avulsa") && dados.vazio) {
        const tipo = dados.vazio.documento?.replace(/\W/g, "").length === 11 ? "PF" : "PJ";
        const fonte = dados.fontes?.[0];
        familia = fonte?.chave ? familias.familiaDaFonte(fonte, tipo, { historico: true }) : undefined;
      }
      return [familia, dados];
    }));
    const pedidas = new Set(resultados.flatMap(({ dados }) =>
      [...(dados.fontes || []).map(f => f.chave), ...(dados.detalhe?.dividas || []).map(x => x.fonte)]));
    const lista = [];
    for (const [origem, regra] of Object.entries(regras)) {
      const dados = porFamilia.get(origem);
      if (!dados || dados.erro || (!dados.final && !dados.filaRural)) continue;
      const nada = dados.vazio || dados.fontes?.length && dados.fontes.every(f => f.texto === "Nada Consta");
      const proposto = (dados.detalhe || dados.filaRural) && regra.propor(dados.detalhe || {}, dados.filaRural);
      const itens = [].concat(proposto || [], !proposto || origem === "dividas" ? nada && regra.sem || [] : [])
        .map(passo => ({ ...passo, origem }));
      // O crédito vem primeiro: a base que falta completa o mesmo retrato.
      if (origem === "credito" && itens[0]?.fonte) lista.unshift(...itens);
      // A fonte pedida aqui, mesmo sem resposta, não volta como sugestão.
      else lista.push(...itens.filter(item => item.fonte ? !pedidas.has(item.fonte) : item.titulares || item.teor || !porFamilia.has(item.familia)));
    }
    // Uma avulsa fora do catálogo de famílias também pode confirmar ausência.
    if (porFamilia.get(undefined)?.vazio && !porFamilia.has("localizar"))
      lista.push(alternativa("localizar", "pin", "Endereços e Telefones",
        "Um contato recente, que pode orientar a próxima busca."));
    return lista;
  }

  // Sem consulta a sugerir, sobra acompanhar a pessoa. Só quando tudo respondeu: resultado com
  // falha pede outra tentativa, não um aviso. Matrícula e imóvel rural falam do imóvel.
  const respondeu = ({ familia, dados }) => !["matricula", "rural"].includes(familia) && dados.final && !dados.erro && !dados.filaRural &&
    (dados.vazio || dados.fontes?.length) && !dados.fontes?.some(f => /Fora do Ar|Inconclusiv|Sem Resposta|Sem Emissão|Em Andamento|Indispon|Pausad|Falh|Erro/i.test(f.texto));
  const avisar = ({ p, acompanhada }) => acompanhada ? null
    : { origem: "avisar", id: "mudancas", simbolo: "bell", olho: true, serve: true, titulo: "Avisar se Algo Mudar",
      href: "/app/monitoramento?estudio=1#acompanhar/" + Number(p.id),
      mostra: "Saber quando uma dívida, um protesto ou uma certidão mudar depois de hoje." };

  async function cotarMatriculas(pedidos) {
    const precos = new Map();
    let centavos = 0;
    for (const { pedido } of pedidos) {
      if (!pedido?.uf || !pedido.municipio || !pedido.cartorio) return;
      const chave = JSON.stringify(pedido);
      if (!precos.has(chave)) precos.set(chave, await precoMatricula(pedido));
      const valor = precos.get(chave);
      if (!Number.isFinite(valor) || valor < 0) return;
      centavos += Math.round(valor * 100);
    }
    return centavos / 100;
  }

  // Estas ações mostram a informação já obtida. A consulta de protestos não emite certidão.
  function abrirDetalhe(item, voltar) {
    const { positiva: c, protesto: p } = item;
    const campos = c ? [["Processo", c.processo], ["Certidão", c.nome], ["Motivo", c.motivo]]
      : [["Cartório", p.credor], ["Município", local(p)], ["Data do Protesto", p.desde]];
    const valor = (c || p).valor;
    if (Number.isFinite(valor)) campos.push(["Valor", formatarReais(valor)]);
    const corpo = document.createElement("article");
    corpo.className = "cartaoResultado detalheProximo";
    corpo.innerHTML = "<dl>" + campos.filter(([, v]) => v).map(([k, v]) =>
      `<div class="inteiro"><dt>${k}</dt><dd>${esc(v)}</dd></div>`).join("") + "</dl>";
    if (p) {
      const nota = document.createElement("p");
      nota.className = "apoio";
      nota.textContent = "Peça a certidão diretamente a esse cartório. Confirme o custo da emissão antes de fazer o pedido.";
      corpo.append(nota);
    }
    if (c?.comprovante_url) {
      const { pathname } = new URL(c.comprovante_url, location.origin);
      if (/^\/app\/consulta\/resultado\/\d+\/comprovante\/[\w-]+$/.test(pathname)) {
        const link = document.createElement("a");
        link.href = pathname + "?preview=1";
        link.target = "_blank";
        link.rel = "noopener";
        link.className = "acaoFicha";
        link.textContent = "Abrir Certidão em PDF";
        corpo.append(link);
      }
    }
    gaveta.abrir({ titulo: item.titulo, selo: item.simbolo, corpo, voltar });
  }

  // A matrícula pedida sai da sugestão já durante a emissão, não só depois da entrega.
  const matriculaPedida = h => /^registradores_(matricula|certidao)/.test(h.chave) &&
    ["Consultado", "Consulta em andamento"].includes(h.estado);
  function consultadas({ p, dados }) {
    const { porFamilia, salvas } = familias.consultadas(dados?.historico, p.documento.length === 11 ? "PF" : "PJ");
    if (dados?.historico?.some(matriculaPedida)) porFamilia.set("matricula", true);
    return { porFamilia, salvas };
  }

  function outroTitular(titulares, { p, dados }) {
    const nomes = [p.nome, dados?.resumo?.nome].map(normalizar).filter(n => /\p{L}/u.test(n || ""));
    // Preferir a ficha identificada pelo documento. Um nome isolado só inicia a busca.
    return titulares.find(t => t.pessoa_id && t.pessoa_id !== p.id)
      || titulares.find(t => !t.pessoa_id && nomes.length && t.nome && !nomes.includes(normalizar(t.nome)));
  }

  async function preparar(item, ficha, motivo) {
    if (item.aviso) return { acao: "Avisar Grátis" };
    if (item.href) return { acao: "Escolher o Que Acompanhar" };
    if (item.teor) {
      const total = await precoMatricula(item.teor.pedido, "registradores_certidao");
      return Number.isFinite(total) && total >= 0 ? { acao: "Pedir Certidão", total } : undefined;
    }
    if (item.vinculo || item.positiva || item.protesto) return { acao: "Abrir" };
    if (item.titular && !item.titular.pessoa_id) return { acao: "Escolher Pessoa" };
    if (item.pedidos) {
      const base = { acao: "Pedir", pessoaId: ficha.p.id, fichaNaGaveta: ficha.p.fichaNaGaveta };
      return { ...base, cotando: cotarMatriculas(item.pedidos).catch(() => null)
        .then(total => total == null ? { ...base, acao: "Conferir Cartório" } : { ...base, total }) };
    }
    const previa = await familias.prepararSugestao(ficha, { ...item, motivo }).catch(erro => {
      if (!item.fonte) throw erro;
    });
    // A base de crédito só tem o preço no botão. Sem um dado para cotar, ela não é oferecida.
    if (item.base && !previa?.cotando) return;
    if (!previa) {
      if (item.origem === "credito" && item.fonte === "protestos") return { acao: "Consultar", selecionar: {
        pessoaId: ficha.p.id, casoId: ficha.p.casoId, fichaNaGaveta: ficha.p.fichaNaGaveta, familia: item.familia, fontes: [item.fonte], titulo: "Protestos", motivo,
      } };
      return;
    }
    const comAcao = p => ({ acao: p.total == null && !p.cotando && (item.base || !item.fonte && !item.acao) ? "Conferir Dados" : "Consultar", ...p });
    return { ...comAcao(previa), cotando: previa.cotando?.then(comAcao) };
  }

  // O botão diz o que faz e quanto custa. Dentro da cota, o selo com o contador vem acima dele e basta.
  function rotularBotao(botao, item, previa) {
    const n = item.pedidos?.length || previa.selecionar?.fontes.length || 1;
    const acao = item.acao && previa.acao === "Consultar" ? item.acao + (item.acao === "Emitir" ? n > 1 ? ` ${n} Certidões` : " Certidão" : "")
      : previa.acao + (n > 1 && ["Consultar", "Pedir"].includes(previa.acao) ? " as " + n : "");
    const { total, cota, orcamento } = previa;
    // A mesma regra do rodapé do pedido: é a cotação que diz se a cota foi usada.
    const pelaCota = total === 0 && (orcamento?.franquia_por_eixo?.[cota?.eixo] ?? orcamento?.franquia_unidades) > 0;
    botao.parentNode.querySelector(".cotaProximo")?.remove();
    botao.textContent = acao + (total > 0 ? ", " + formatarReais(total) : pelaCota ? cota ? "" : " pela Cota" : total === 0 ? " Grátis" : "");
    if (previa.acao === "Consultar") botao.prepend(icone("consultar"));
    // Até a cotação responder, só o valor espera. Com cota livre, o lugar do selo já fica guardado.
    if (previa.cotando && !cota) botao.append(" ", valorEmEspera());
    if (!(pelaCota || previa.cotando) || !cota) return;
    const selo = document.createElement("span");
    selo.className = "cotaProximo";
    selo.toggleAttribute("data-conferindo", !!previa.cotando);
    if (previa.cotando) selo.setAttribute("aria-hidden", "true");
    selo.innerHTML = window.seloFonteEstudio?.({ cota }, { coberta: true }) || "";
    botao.before(selo);
  }

  function valorEmEspera() {
    const valor = document.createElement("span");
    valor.dataset.conferindo = "";
    valor.setAttribute("aria-hidden", "true");
    valor.textContent = "R$ 00,00";
    return valor;
  }

  function cartao(item, previa, voltar, sair, aviso, pessoa) {
    return acompanharCartao(montarCartao(item, previa, voltar, sair, aviso, pessoa), item, pessoa);
  }
  function montarCartao(item, previa, voltar, sair, aviso, pessoa) {
    // Na linha de Crédito, a base que falta é um cartão de uma linha só.
    const linha = item.base || item.origem === "credito" && item.fonte === "protestos";
    const card = document.createElement("aside");
    card.className = "proximoPasso" + (linha ? " proximoLinha" : "");
    if (item.origem) card.dataset.origem = item.origem;
    if (linha) card.dataset.creditoPassoCard = "";
    if (linha && !item.base) card.dataset.creditoProtestos = "";
    const texto = item.mostra
      ? `<dl class="mostraProximo"><dt>${item.serve ? "Para Que Serve" : "O Que Pode Mostrar"}</dt><dd>${esc(item.mostra)}</dd></dl>` : "";
    card.innerHTML = `<span class="iconeProximo"></span><div><span class="rotuloProximo">${item.olho ? "Fique de Olho" : "Próximo Passo"}</span>
      <b>${esc(item.titulo)}</b>${item.motivo ? `<span class="apoio">${esc(item.motivo)}</span>` : ""}</div>${texto}<button type="button"></button>`;
    const logo = item.base || (item.fonte === "protestos" ? "protestos" : null);
    const desenho = logo && basesCreditoEstudio.logo(logo);
    if (desenho) card.classList.add(linha ? "proximoCredito" : "proximoLogo");
    card.querySelector(".iconeProximo").innerHTML = desenho || categoriasEstudio.icone(item.simbolo);
    const botao = card.querySelector("button");
    if (!linha) botao.className = "odBotao principal grande";
    botao.textContent = previa.acao;
    if (linha && previa.acao === "Consultar") botao.prepend(icone("consultar"));
    if (item.vinculo) {
      // A mesma abertura da lista de sócios. O cadastro só acontece no clique.
      botao.dataset.abrirFicha = item.vinculo.documento;
      botao.dataset.nome = item.vinculo.nome;
      return card;
    }
    if (item.aviso) {
      const apoio = card.querySelector(".apoio");
      apoio.setAttribute("role", "status");
      function mostrar(ativo) {
        botao.textContent = ativo ? "Cancelar Aviso" : previa.acao;
        apoio.textContent = ativo ? "Aviso ativo nesta aba. Pode fechar o painel." : item.motivo;
      }
      mostrar(aviso.ativo);
      botao.onclick = () => mostrar(aviso.alternar());
      return card;
    }
    if (item.href) {
      botao.onclick = () => { location.href = item.href; };
      return card;
    }
    function rotular() {
      if (item.base) {
        botao.textContent = previa.cotando ? "" : previa.total == null ? previa.acao
          : previa.cota?.rotulo || moedaEstudio.formatarCentavos(Math.round(previa.total * 100));
        botao.setAttribute("aria-label", item.titulo + (previa.cotando ? "" : ", " + botao.textContent));
        if (previa.cotando) botao.append(valorEmEspera());
      } else if (!linha) rotularBotao(botao, item, previa);
      // A linha de Protestos abre a escolha, que cota de novo: o preço entra no botão quando chega, sem travar o clique.
      else if (previa.acao === "Consultar" && !previa.cotando && previa.total > 0) {
        botao.textContent = "Consultar, " + formatarReais(previa.total);
        botao.prepend(icone("consultar"));
      }
      const espera = !!previa.cotando && (!linha || !!item.base);
      botao.disabled = espera;
      if (espera) botao.setAttribute("aria-busy", "true");
      else botao.removeAttribute("aria-busy");
    }
    rotular();
    previa.cotando?.then(final => {
      previa = final;
      rotular();
    });
    // Outro titular tem a ficha dele: a lista do que falta é só da pessoa do resultado.
    if (voltar && !linha && !item.titular && (previa.selecionar || item.pedidos)) {
      const tudo = document.createElement("button");
      tudo.type = "button";
      tudo.className = "odLink tudoProximo";
      tudo.textContent = "Ver Tudo Que Falta";
      tudo.onclick = () => {
        sair();
        familias.consultarPessoa({ pessoaId: pessoa.id, casoId: pessoa.casoId, fichaNaGaveta: pessoa.fichaNaGaveta, completar: true, voltar });
      };
      const links = Object.assign(document.createElement("div"), { className: "linksProximo" });
      links.append(tudo);
      card.append(links);
    }
    botao.onclick = async () => {
      botao.disabled = true;
      if (item.pedidos || item.teor) {
        if (item.teor) await pedirInteiroTeor(botao, item.teor.pedido, pessoa?.id, pessoa?.fichaNaGaveta);
        else await pedirMatriculas(botao, item.pedidos, previa.pessoaId, 0, previa.fichaNaGaveta);
        if (botao.isConnected) botao.disabled = false;
        else sair();
        return;
      }
      sair();
      if (previa.selecionar) familias.consultarPessoa({ ...previa.selecionar, voltar });
      else if (item.titular) familias.buscar(item.familia, item.titular.nome);
      else abrirDetalhe(item, voltar);
    };
    return card;
  }

  // Passado esse tempo, a pessoa já está lendo: o cartão não pode empurrar o que está na tela.
  const ATRASO = 500;
  // Um passo só por resultado. `colocar` põe o cartão no lugar dele, depois do que foi consultado.
  async function sugerir({ resultados, ficha, motivo, atual, colocar, voltar, sair, aviso }) {
    const inicio = performance.now();
    const candidatas = propostas(resultados);
    const completa = resultados.length > 0 && resultados.every(respondeu);
    if (!candidatas.length && !completa) return;
    const pessoa = await ficha();
    if (!atual()) return;
    // A certidão da matrícula é do imóvel. As outras sugestões precisam da ficha.
    if (!pessoa) candidatas.splice(0, Infinity, ...candidatas.filter(x => x.teor));
    const ultima = pessoa && completa && avisar(pessoa);
    if (ultima) candidatas.push(ultima);
    const { porFamilia, salvas } = pessoa ? consultadas(pessoa) : {};
    for (const item of candidatas) {
      if (dispensada(item, pessoa?.p)) continue;
      let alvo = pessoa;
      if (item.titulares) {
        const titular = outroTitular(item.titulares, pessoa);
        if (!titular) continue;
        if (titular.pessoa_id) {
          alvo = await ficha(titular.pessoa_id);
          if (!atual()) return;
          if (!alvo || consultadas(alvo).porFamilia.has(item.familia)) continue;
        }
        item.titular = titular;
        item.titulo = "Processos de " + tituloEstudio(titular.nome);
      } else if (item.teor || item.href) { /* O servidor já tirou a certidão pedida e a pessoa acompanhada. */ }
      else if (item.fonte ? item.origem !== "credito" && salvas.has(item.fonte) : porFamilia.has(item.familia)) continue;
      // Outra pessoa exige confirmação própria, inclusive da finalidade.
      const previa = await preparar(item, alvo, item.titular ? null : motivo).catch(() => null);
      if (!atual()) return;
      if (!previa) continue;
      const sugestao = item.cobranca ? { ...item, titulo: bensDe(pessoa) } : item;
      const card = cartao(sugestao, previa, voltar, sair, aviso, pessoa?.p);
      const credito = "creditoPassoCard" in card.dataset && gaveta.el.querySelector(".resultadoCredito [data-credito-passo]");
      const tarde = performance.now() - inicio > ATRASO;
      if (credito && !(tarde && credito.checkVisibility())) credito.replaceChildren(card);
      else colocar(card, tarde);
      return;
    }
  }

  // A ficha repete o passo das matrículas abaixo do resultado do cartório. Mesma regra, mesma
  // cotação e o mesmo cartão: o clique abre a gaveta no pedido da matrícula.
  sugerir.matriculas = async function (ficha, detalhe) {
    const item = { ...regras.bens.propor(detalhe), origem: "bens" };
    if (!item.familia || dispensada(item, ficha.p) || consultadas(ficha).porFamilia.has(item.familia)) return;
    const previa = await preparar(item, ficha);
    return previa && cartao(item, previa, null, () => {}, null, ficha.p);
  };
  sugerir.creditoDaFicha = async function (ficha, { fiador, motivo, voltar } = {}) {
    const item = { origem: "credito", familia: "credito", simbolo: "credito", id: fiador ? "fiador" : "score-negativacoes",
      ...(fiador ? { titular: { ...ficha.p, pessoa_id: ficha.p.id },
        titulo: "Ver o Crédito de " + fiador, motivo: "Confira antes de aceitar como fiador.",
        mostra: "Score e negativações para comparar com a renda e o valor do aluguel." }
        : { titulo: "Ver Score e Negativações", motivo: "O crédito ainda não foi consultado.",
          mostra: "O score, quem já cobra esta pessoa, quanto e desde quando." }) };
    if (dispensada(item, ficha.p)) return;
    const previa = await preparar(item, ficha, fiador ? null : motivo).catch(() => null);
    return previa && cartao(item, previa, voltar, () => {}, null, ficha.p);
  };
  sugerir.credito = async function (ficha, reunido, motivo) {
    const items = regras.credito.propor({ credito_reunido: reunido }).filter(item => item.base !== "protestos");
    if (reunido.bases.some(b => b.chave === "boavista" && !b.consultada)) {
      items.push({ familia: "credito", base: "boavista",
        fonte: identidadeEstudio.tipo(ficha.p.tipo_pessoa, ficha.p.documento) === "PJ" ? "credito_score_pj" : "credito_score_pf",
        titulo: "Consultar a Boa Vista", motivo: "Pode ter dívida que falta aqui." });
    }
    for (const base of items) {
      const item = { ...base, origem: "credito" };
      if (dispensada(item, ficha.p)) continue;
      const previa = await preparar(item, ficha, motivo);
      if (previa) return cartao(item, previa, null, () => {}, null, ficha.p);
    }
  };
  return sugerir;
};
