"use strict";
// Cada regra lê somente o recorte do resultado da própria família.
// A ficha orienta o texto e exclui repetições. O catálogo prepara o Escolher.
window.estudioProximoPasso = function ({ familias, gaveta, icone, esc, precoMatricula, pedirMatriculas }) {
  const brl = new Intl.NumberFormat("pt-BR", { style: "currency", currency: "BRL" });
  const local = x => [x.cidade && tituloEstudio(x.cidade), x.uf].filter(Boolean).join("/");
  const alternativa = (familia, simbolo, titulo, motivo) => ({ familia, simbolo, titulo, motivo });

  function textoCobranca({ p, dados = {} }, processo) {
    const valor = Number.isFinite(processo.valor) ? brl.format(processo.valor) : processo.valor;
    const texto = (titulo, inicio) => ({ titulo, motivo: inicio + (valor ? " de " + valor : "") + "." });
    if (p.documento.length === 14) return texto("Bens da Empresa", "A empresa é ré numa cobrança");

    // A ficha do Estúdio projeta sexo como um campo da identidade. Não deduzir pelo nome ou pelo papel.
    const sexo = dados.identidade?.find(c => c.label === "Sexo")?.valor?.trim().toUpperCase();
    if (sexo === "F" || sexo === "FEMININO") return texto("Bens em Nome Dela", "Ela é ré numa cobrança");
    if (sexo === "M" || sexo === "MASCULINO") return texto("Bens em Nome Dele", "Ele é réu numa cobrança");

    const nome = [p.nome, dados.resumo?.nome].find(n => /^\s*\p{L}/u.test(n || ""));
    if (!nome) return texto("Bens em Nome da Pessoa", "A pessoa responde a uma cobrança");
    const primeiro = tituloEstudio(nome.trim().split(/\s+/)[0]);
    return texto("Bens em Nome de " + primeiro, primeiro + " responde a uma cobrança");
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
    // Sem tela própria na base desta entrega. Ativar somente com o respectivo contrato de resultado.
    matricula: { ativa: false, quando: "Matrícula em nome de outra pessoa", titulo: nome => "Processos de " + nome },
    rural: { ativa: false, quando: "Documento na fila do órgão", titulo: doc => `Avisar Quando o ${doc} Chegar`, gratis: true },
    vinculos: { ativa: false, quando: "Pessoa em comum nos quadros societários", titulo: nome => "Abrir a Ficha de " + nome, gratis: true },
    credito: { ativa: false, quando: "Renda estável", titulo: "Endereços e Telefones" },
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
      if (!dados?.final || dados.erro || regra.ativa === false) continue;
      const nada = dados.vazio || dados.fontes?.length && dados.fontes.every(f => f.texto === "Nada encontrado");
      const item = (dados.detalhe && regra.propor(dados.detalhe)) || (nada && regra.sem);
      if (item && !porFamilia.has(item.familia)) lista.push(item);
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
    if (Number.isFinite(valor)) campos.push(["Valor", brl.format(valor)]);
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
    gaveta.abrir({ titulo: item.titulo, selo: icone(item.simbolo), corpo, voltar });
  }

  async function preparar(item, ficha, motivo) {
    if (item.positiva || item.protesto) return { acao: "Abrir" };
    if (item.pedidos) {
      const valor = await cotarMatriculas(item.pedidos).catch(() => null);
      return { acao: valor == null ? "Conferir Cartório" : "Pedir, " + brl.format(valor) };
    }
    const previa = await familias.prepararSugestao(ficha, { ...item, motivo });
    if (!previa) return;
    return { acao: previa.total == null ? "Conferir Dados" : "Consultar, " + brl.format(previa.total), ...previa };
  }

  function cartao(item, previa, voltar, sair) {
    const card = document.createElement("aside");
    card.className = "proximoPasso";
    card.innerHTML = `<span class="iconeProximo"></span><div><span class="rotuloProximo">Próximo Passo</span>
      <b>${esc(item.titulo)}</b><span class="apoio">${esc(item.motivo)}</span></div><button type="button"></button>`;
    card.querySelector(".iconeProximo").append(icone(item.simbolo));
    card.querySelector(".rotuloProximo").prepend(icone("back"));
    const botao = card.querySelector("button");
    botao.textContent = previa.acao;
    botao.onclick = async () => {
      botao.disabled = true;
      if (item.pedidos) {
        await pedirMatriculas(botao, item.pedidos);
        if (botao.isConnected) botao.disabled = false;
        else sair();
        return;
      }
      sair();
      if (previa.selecionar) familias.consultarPessoa({ ...previa.selecionar, voltar });
      else abrirDetalhe(item, voltar);
    };
    return card;
  }

  return async function sugerir({ resultados, ficha, motivo, atual, acoes, voltar, sair }) {
    const candidatas = propostas(resultados);
    if (!candidatas.length) return;
    const pessoa = await ficha();
    if (!atual() || !pessoa) return;
    const { salvas, porFamilia } = familias.consultadas(pessoa.dados?.historico, pessoa.p.documento.length === 11 ? "PF" : "PJ");
    if (salvas.has("registradores_matricula") || salvas.has("registradores_certidao")) porFamilia.set("matricula", true);
    let n = 0;
    for (const item of candidatas) {
      if (porFamilia.has(item.familia)) continue;
      const previa = await preparar(item, pessoa, motivo).catch(() => null);
      if (!atual()) return;
      if (!previa) continue;
      const sugestao = item.cobranca ? { ...item, ...textoCobranca(pessoa, item.cobranca) } : item;
      const card = cartao(sugestao, previa, voltar, sair);
      if (!n) acoes.before(card);
      else gaveta.el.querySelector(".corpo").append(card);
      porFamilia.set(item.familia, true);
      if (++n === 3) break;
    }
  };
};
