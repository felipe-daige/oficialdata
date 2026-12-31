"use strict";
// Cada regra lê somente o recorte do resultado da própria família.
// A ficha orienta o texto e exclui repetições. O catálogo prepara o Escolher.
window.estudioProximoPasso = function ({ familias, gaveta, icone, esc, precoMatricula, pedirMatriculas }) {
  const { formatarReais } = moedaEstudio;
  const local = x => [x.cidade && tituloEstudio(x.cidade), x.uf].filter(Boolean).join("/");
  const alternativa = (familia, simbolo, titulo, motivo) => ({ familia, simbolo, titulo, motivo });

  const normalizar = nome => nome?.normalize("NFD").replace(/\p{M}/gu, "").toLowerCase().trim().replace(/\s+/g, " ");

  // A ficha define o tratamento. Sem o campo Sexo, usar o primeiro nome, sem deduzir pelo papel.
  function tratamento(ficha) {
    const { p, dados } = ficha;
    if (p.documento.length === 14) return { sujeito: "A empresa", bens: "Bens da Empresa", cobranca: "é ré numa cobrança" };
    const sexo = familias.sexoDaFicha(ficha);
    if (sexo === "F") return { sujeito: "Ela", bens: "Bens em Nome Dela", cobranca: "é ré numa cobrança" };
    if (sexo === "M") return { sujeito: "Ele", bens: "Bens em Nome Dele", cobranca: "é réu numa cobrança" };
    const nome = [p.nome, dados?.resumo?.nome].find(n => /^\s*\p{L}/u.test(n || ""));
    const primeiro = nome && tituloEstudio(nome.trim().split(/\s+/)[0]);
    return { sujeito: primeiro || "A pessoa", bens: "Bens em Nome " + (primeiro ? "de " + primeiro : "da Pessoa"),
      cobranca: "responde a uma cobrança" };
  }

  function textoCobranca(ficha, processo) {
    const valor = Number.isFinite(processo.valor) ? formatarReais(processo.valor) : processo.valor;
    const { sujeito, bens, cobranca } = tratamento(ficha);
    const inicio = sujeito + " " + cobranca;
    return { titulo: bens, motivo: inicio + (valor ? " de " + valor : "") + "." };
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
          motivo: n === 1 ? "Confira a titularidade e os ônus do imóvel." : `Confira a titularidade e os ônus dos ${n} imóveis.` };
      },
      sem: alternativa("processos", "processo", "Buscar Processos", "A pesquisa de bens veio vazia. Um processo pode indicar uma penhora."),
    },
    processos: {
      propor(d) {
        const p = d.processos?.find(p => /^(réu?|polo passivo)$/iu.test(p.papel) &&
          /\bcobrança\b/iu.test([p.classe, p.assunto].join(" ")));
        if (p) return { familia: "bens", simbolo: "home", cobranca: p };
      },
      sem: alternativa("localizar", "pin", "Endereços e Telefones", "A busca veio vazia. Um endereço recente pode indicar outro tribunal."),
    },
    localizar: {
      propor(d) {
        const data = Date.parse(d.resumo.consultado_em?.slice(0, 10));
        const recente = d.contatos?.filter(c => c.tipo === "endereco" && /^[A-Z]{2}$/.test(c.uf) &&
          Date.parse(c.visto_em) <= data && data - Date.parse(c.visto_em) <= 90 * 86400000)
          .sort((a, b) => b.visto_em.localeCompare(a.visto_em))[0];
        if (!recente) return;
        const dia = recente.visto_em.slice(0, 10).split("-").reverse().join("/");
        return { familia: "processos", simbolo: "processo", tribunais: true, uf: recente.uf,
          titulo: "Processos nos Tribunais de " + recente.uf, motivo: `Endereço em ${local(recente)} visto em ${dia}.` };
      },
      sem: alternativa("processos", "processo", "Buscar Processos", "Sem contatos na consulta. Um processo pode trazer outro endereço."),
    },
    certidoes: {
      propor(d) {
        const positivas = d.certidoes?.filter(c => c.estado === "positiva");
        const c = positivas?.find(c => c.processo) || positivas?.[0];
        if (!c) return;
        return { familia: "processos", simbolo: "processo", positiva: c,
          titulo: c.processo ? "Ver o Processo da Positiva" : "Ver a Certidão Positiva",
          motivo: c.processo ? "A certidão cita o processo " + c.processo + "." : c.motivo || c.nome };
      },
      sem: alternativa("dividas", "wallet", "Dívidas e Protestos", "Sem registros nas certidões. Confira também os protestos em cartório."),
    },
    dividas: {
      propor(d) {
        const protesto = d.dividas?.find(x => x.fonte === "protestos" && !x.nada && x.credor);
        if (!protesto) return;
        return { familia: "certidoes", simbolo: "certificate", protesto, titulo: "Certidão do Protesto",
          motivo: "Há um protesto no " + protesto.credor + "." };
      },
      sem: alternativa("certidoes", "certificate", "Emitir Certidões", "Sem dívidas nas fontes consultadas. Confira a situação fiscal e trabalhista."),
    },
    matricula: {
      propor({ matricula }) {
        if (matricula?.status === "concluida" && matricula.donos.length)
          return { familia: "processos", simbolo: "processo", titulares: matricula.donos };
      },
    },
    rural: {
      propor(d, fila) {
        if (fila) return { familia: "aviso", simbolo: "clock", aviso: true,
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
            const { sujeito } = tratamento({ p: vinculo });
            return { familia: "ficha", simbolo: "pessoa", vinculo,
              titulo: "Abrir a Ficha de " + tituloEstudio(nome),
              motivo: sujeito + " também aparece no quadro de " + pista.empresa.replace(/\.$/, "") + "." };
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
          motivo: "O bureau avisou que há protestos." };
        const renda = rendaPresumida(credito?.renda);
        if (renda) return alternativa("localizar", "pin", "Endereços e Telefones",
          "Tem renda presumida de " + renda + ". Confira os contatos.");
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
    const lista = [];
    for (const [origem, regra] of Object.entries(regras)) {
      const dados = porFamilia.get(origem);
      if (!dados || dados.erro || (!dados.final && !dados.filaRural)) continue;
      const nada = dados.vazio || dados.fontes?.length && dados.fontes.every(f => f.texto === "Nada Consta");
      const item = ((dados.detalhe || dados.filaRural) && regra.propor(dados.detalhe, dados.filaRural)) || (nada && regra.sem);
      if (Array.isArray(item)) lista.unshift(...item.map(passo => ({ ...passo, origem })));
      else if (item?.fonte === "protestos") lista.unshift({ ...item, origem });
      else if (item && (item.titulares || !porFamilia.has(item.familia))) lista.push({ ...item, origem });
    }
    // Uma avulsa fora do catálogo de famílias também pode confirmar ausência.
    if (porFamilia.get(undefined)?.vazio && !porFamilia.has("localizar"))
      lista.push(alternativa("localizar", "pin", "Endereços e Telefones",
        "A consulta veio vazia. Um contato recente pode orientar a próxima busca."));
    return lista;
  }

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
    const { porFamilia } = familias.consultadas(dados?.historico, p.documento.length === 11 ? "PF" : "PJ");
    if (dados?.historico?.some(matriculaPedida)) porFamilia.set("matricula", true);
    return porFamilia;
  }

  function outroTitular(titulares, { p, dados }) {
    const nomes = [p.nome, dados?.resumo?.nome].map(normalizar).filter(n => /\p{L}/u.test(n || ""));
    // Preferir a ficha identificada pelo documento. Um nome isolado só inicia a busca.
    return titulares.find(t => t.pessoa_id && t.pessoa_id !== p.id)
      || titulares.find(t => !t.pessoa_id && nomes.length && t.nome && !nomes.includes(normalizar(t.nome)));
  }

  async function preparar(item, ficha, motivo) {
    if (item.aviso) return { acao: "Avisar Grátis" };
    if (item.vinculo || item.positiva || item.protesto) return { acao: "Abrir" };
    if (item.titular && !item.titular.pessoa_id) return { acao: "Escolher Pessoa" };
    if (item.pedidos) {
      const valor = await cotarMatriculas(item.pedidos).catch(() => null);
      return { acao: valor == null ? "Conferir Cartório" : "Pedir", total: valor, pessoaId: ficha.p.id, fichaNaGaveta: ficha.p.fichaNaGaveta };
    }
    const previa = await familias.prepararSugestao(ficha, { ...item, motivo }).catch(erro => {
      if (!item.fonte) throw erro;
    });
    if (item.base && (!previa || previa.total == null && !previa.cota)) return;
    if (!previa) {
      if (item.fonte === "protestos") return { acao: "Consultar", selecionar: {
        pessoaId: ficha.p.id, casoId: ficha.p.casoId, fichaNaGaveta: ficha.p.fichaNaGaveta, familia: item.familia, fontes: [item.fonte], titulo: "Protestos", motivo,
      } };
      return;
    }
    return { acao: previa.total == null && !item.fonte ? "Conferir Dados" : "Consultar", ...previa };
  }

  function cartao(item, previa, voltar, sair, aviso) {
    const card = document.createElement("aside");
    card.className = "proximoPasso";
    if (item.origem) card.dataset.origem = item.origem;
    if (item.fonte === "protestos") card.dataset.creditoProtestos = "";
    if (item.base || item.fonte === "protestos") card.dataset.creditoPassoCard = "";
    card.innerHTML = `<span class="iconeProximo"></span><div><span class="rotuloProximo">Próximo Passo</span>
      <b>${esc(item.titulo)}</b><span class="apoio">${esc(item.motivo)}</span></div><button type="button"></button>`;
    if (item.base) {
      card.classList.add("proximoCredito");
      card.querySelector(".iconeProximo").innerHTML = basesCreditoEstudio.logo(item.base);
    } else card.querySelector(".iconeProximo").innerHTML = categoriasEstudio.icone(item.simbolo);
    card.querySelector(".rotuloProximo").prepend(icone("back"));
    const botao = card.querySelector("button");
    botao.textContent = previa.acao;
    if (previa.acao === "Consultar") botao.prepend(icone("consultar"));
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
    if (item.base) {
      botao.textContent = previa.cota?.rotulo || moedaEstudio.formatarCentavos(Math.round(previa.total * 100));
      botao.setAttribute("aria-label", item.titulo + ", " + botao.textContent);
    } else if ((previa.selecionar || item.pedidos) && item.fonte !== "protestos") {
      const { orcamento, cota, total } = previa;
      const saldo = orcamento?.saldo_disponivel_reais;
      card.append(rodapePedidoEstudio({
        botao, acao: previa.acao, previa: !previa.selecionar?.confirmarSugestao,
        quantidade: item.pedidos?.length || previa.selecionar?.fontes.length || 1,
        custo: total == null ? null : Math.round(total * 100),
        saldo: saldo == null ? null : Math.round(saldo * 100), cota,
        uso: orcamento?.franquia_por_eixo?.[cota?.eixo] ?? orcamento?.franquia_unidades,
        prazo: orcamento?.prazo,
      }));
    }
    botao.onclick = async () => {
      botao.disabled = true;
      if (item.pedidos) {
        await pedirMatriculas(botao, item.pedidos, previa.pessoaId, 0, previa.fichaNaGaveta);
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

  // `limite` 1: um passo só, o da tela de resultado por pessoa. Sem ele, até três cartões.
  async function sugerir({ resultados, ficha, motivo, atual, acoes, voltar, sair, aviso, limite = 3 }) {
    const candidatas = propostas(resultados);
    if (!candidatas.length) return;
    const pessoa = await ficha();
    if (!atual() || !pessoa) return;
    const porFamilia = consultadas(pessoa);
    let n = 0;
    let creditoOferecido = false;
    for (const item of candidatas) {
      if (item.base && creditoOferecido) continue;
      let alvo = pessoa;
      if (item.titulares) {
        const titular = outroTitular(item.titulares, pessoa);
        if (!titular) continue;
        if (titular.pessoa_id) {
          alvo = await ficha(titular.pessoa_id);
          if (!atual()) return;
          if (!alvo || consultadas(alvo).has(item.familia)) continue;
        }
        item.titular = titular;
        item.titulo = "Processos de " + tituloEstudio(titular.nome);
        const { sujeito } = tratamento(titular.pessoa_id ? alvo : { p: { nome: titular.nome, documento: "" } });
        item.motivo = sujeito + " consta na matrícula como titular do imóvel.";
      } else if (!item.fonte && porFamilia.has(item.familia)) continue;
      // Outra pessoa exige confirmação própria, inclusive da finalidade.
      const previa = await preparar(item, alvo, item.titular ? null : motivo).catch(() => null);
      if (!atual()) return;
      if (!previa) continue;
      const sugestao = item.cobranca ? { ...item, ...textoCobranca(pessoa, item.cobranca) } : item;
      const card = cartao(sugestao, previa, voltar, sair, aviso);
      const credito = (item.base || item.fonte === "protestos") && gaveta.el.querySelector(".resultadoCredito [data-credito-passo]");
      if (credito) credito.replaceChildren(card);
      else if (!n) acoes.before(card);
      else gaveta.el.querySelector(".corpo").append(card);
      if (item.base) creditoOferecido = true;
      porFamilia.set(item.familia, true);
      if (++n === limite) break;
    }
  }

  // A ficha repete o passo das matrículas abaixo do resultado do cartório. Mesma regra, mesma
  // cotação e o mesmo cartão: o clique abre a gaveta no pedido da matrícula.
  sugerir.matriculas = async function (ficha, detalhe) {
    const item = regras.bens.propor(detalhe);
    if (!item || consultadas(ficha).has(item.familia)) return;
    const previa = await preparar(item, ficha);
    return previa && cartao(item, previa, null, () => {});
  };
  sugerir.credito = async function (ficha, reunido, motivo) {
    const items = regras.credito.propor({ credito_reunido: reunido }).filter(item => item.base !== "protestos");
    if (reunido.bases.some(b => b.chave === "boavista" && !b.consultada)) {
      items.push({ familia: "credito", base: "boavista",
        fonte: identidadeEstudio.tipo(ficha.p.tipo_pessoa, ficha.p.documento) === "PJ" ? "credito_score_pj" : "credito_score_pf",
        titulo: "Consultar a Boa Vista", motivo: "Pode ter dívida que falta aqui." });
    }
    for (const item of items) {
      const previa = await preparar(item, ficha, motivo);
      if (previa) return cartao(item, previa, null, () => {});
    }
  };
  return sugerir;
};
