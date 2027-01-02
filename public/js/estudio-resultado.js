"use strict";

// Resultado da consulta, uma pessoa por vez, na gaveta do Estúdio. O servidor já leu cada fonte
// como o PDF da ficha (ResultadoPorPessoa): aqui só se apresenta, sem reinterpretar estado nem achado.
(() => {
  const cores = { restricao: "at", alerta: "at", andamento: "es", limpo: "ok", ok: "ok", info: "az", neutro: "cz" };
  // Os ícones das linhas do PDF (ResultadoFonte) no traço do Estúdio.
  const simbolos = { lista: "list", dinheiro: "wallet", relogio: "clock", balanca: "processo", pasta: "folder", casa: "home",
    mapa: "pin", alfinete: "pin", certificado: "certificate", pessoas: "users", historico: "renovar", recibo: "doc", predio: "predio" };
  const palavras = s => String(s || "").trim().split(/\s+/).filter(Boolean);
  const normalizar = s => String(s ?? "").normalize("NFD").replace(/\p{M}/gu, "").toLowerCase().trim();
  const dia = s => /^\d{4}-\d{2}-\d{2}/.test(s || "") ? s.slice(0, 10).split("-").reverse().join("/") : s || "";
  const numero = n => Number(n).toLocaleString("pt-BR");
  const documento = p => p.documento ? (p.pj ? "CNPJ " : "CPF ") + FichaMascaras.formatar("documento", p.documento) : "";
  const nomeDe = p => p.nome || p.rotulo || documento(p) || "Alvo sem documento";

  function identidade(p) {
    const ini = identidadeEstudio.iniciais(p.nome, p.pj ? "PJ" : "PF");
    const curto = p.nome ? palavras(p.nome).slice(0, p.pj ? 2 : 1).join(" ") : palavras(nomeDe(p)).slice(0, 2).join(" ");
    return { chave: p.chave, nivel: p.nivel, nome: nomeDe(p), curto: curto.replace(/[,.;:]$/, ""), forma: p.pj ? "pj" : "pf",
      ini, simbolo: ini ? undefined : p.pj ? "empresa" : p.documento ? "pessoa" : "doc", documento: p.nome ? documento(p) : "" };
  }

  const { formatarCentavos: reais } = moedaEstudio;
  // Na linha, a partir de R$ 1 milhão o valor vai abreviado. O valor completo fica dentro da categoria.
  const resumido = centavos => {
    for (const [base, um, muitos] of [[1e11, "bilhão", "bilhões"], [1e8, "milhão", "milhões"]]) {
      if (centavos < base) continue;
      const n = Math.floor(centavos / base * 10) / 10;
      return "R$ " + n.toLocaleString("pt-BR") + " " + (n < 2 ? um : muitos);
    }
    return reais(centavos);
  };
  const plural = (n, um, muitos) => numero(n) + " " + (n === 1 ? um : muitos);
  const comprovanteValido = /^\/app\/consulta\/resultado\/\d+\/comprovante\/[\w-]+(?:(?::|%3A)[A-Z]{2})?$/;
  function caminhoPdf(url) {
    if (!url) return;
    try {
      const caminho = new URL(url, location.origin).pathname;
      if (comprovanteValido.test(caminho)) return caminho + "?preview=1";
    } catch { /* Comprovante indisponível. */ }
  }

  // O selo é o único do Estúdio (seloValor). A peça guarda "estado|texto" e decorar() desenha.
  const vagaSelo = v => `<span class="rpSelo" data-selo="{{${v}}}" data-manter></span>`;
  const seloDaFonte = estado => {
    const r = EstudioTela.estadoFonte(estado);
    return r.pendencia === "andando" ? "vai|Consultando" : estado === "Sem Emissão" ? "at|" + r.rotulo
      : (({ restricao: "at", alerta: "at", ok: "ok", info: "achou" })[r.tom] || "nao") + "|" + r.rotulo;
  };
  const movimento = matchMedia("(prefers-reduced-motion: reduce)");
  function contar(el, valor, formata = numero, substituir = String) {
    if (movimento.matches || !Number.isFinite(valor) || valor <= 0) return;
    const inicio = performance.now();
    el.setAttribute("aria-label", substituir(formata(valor)));
    const quadro = agora => {
      if (!el.isConnected || movimento.matches) {
        el.textContent = substituir(formata(valor));
        return;
      }
      const t = Math.max(0, Math.min(1, (agora - inicio) / 800)); // O primeiro quadro pode ser anterior ao início.
      el.textContent = substituir(formata(Math.round(valor * (1 - (1 - t) ** 3))));
      if (t < 1) requestAnimationFrame(quadro);
    };
    requestAnimationFrame(quadro);
  }

  function porFamilia(pessoa) {
    const grupos = new Map();
    for (const f of pessoa.assuntos.flatMap(a => a.fontes)) {
      const familia = (Object.hasOwn(f, "familia") ? f.familia : familiasEstudio.daFonte(f.chave.split(":")[0])) || "outras";
      if (!grupos.has(familia)) grupos.set(familia, []);
      grupos.get(familia).push(f);
    }
    return grupos;
  }

  function sinais(p) {
    const grupos = porFamilia(p);
    const atencao = new Set(p.achados.map(a => a.chave));
    const bens = new Set((p.bens || []).map(a => a.chave));
    return familiasEstudio.ordem.filter(k => k !== "outras" || grupos.has(k)).map(k => {
      const fontes = grupos.get(k);
      const situacao = !fontes ? "Não Consultada" : fontes.some(f => atencao.has(f.chave)) ? "Atenção"
        : fontes.some(f => bens.has(f.chave)) ? "Bem Encontrado"
          : fontes.some(f => EstudioTela.estadoFonte(f.estado).pendencia) ? "Resposta Pendente" : "Consultada";
      return { simbolo: familiasEstudio.simbolo(k), rotulo: familiasEstudio.titulo(k) + ", " + situacao,
        tom: situacao === "Atenção" ? "alerta" : situacao === "Bem Encontrado" ? "info" : situacao === "Não Consultada" ? "" : "neutro" };
    });
  }

  // Uma linha por categoria consultada. A regra fonte → categoria é a da ficha (categoriasEstudio).
  const categoriaDe = f => categoriasEstudio.daFonte(f.chave.split(":")[0], "outras");
  function porCategoria(pessoa) {
    const grupos = new Map();
    for (const f of pessoa.assuntos.flatMap(a => a.fontes)) {
      const chave = categoriaDe(f);
      if (!grupos.has(chave)) grupos.set(chave, []);
      grupos.get(chave).push(f);
    }
    return [...categoriasEstudio.ordem, "outras"].filter(k => grupos.has(k)).map(k => [k, grupos.get(k)]);
  }

  const semResposta = new Set(["Em Andamento", "Fora do Ar", "Sem Emissão"]);
  const emissao = /^(cnd|certidao_|crf_fgts|ceat_trt|cetesb_cnd|svma_certidao_ambiental|pge_sp_cndt)/;
  // O valor da linha: [texto, tom, explicação]. Falta de resposta nunca vira "Nada Consta" nem "Nenhum".
  function valorDasFontes(chave, fontes) {
    const de = estado => fontes.filter(f => f.estado === estado);
    const constam = de("Consta"), achou = [...constam, ...de("Encontrado")], total = fontes.length;
    if (chave === "certidoes" && constam.length)
      return [total === 1 ? "Positiva" : `${numero(constam.length)} de ${numero(total)} Positivas`, "at"];
    if (achou.length) {
      const [f] = achou, tom = constam.length ? "at" : chave === "processos" ? "achou" : "";
      if (achou.length === 1 && f.fato && f.fato !== f.estado && f.fato.length <= 24) return [f.fato, tom];
      return [constam.length ? constam.length === 1 ? "Com Registro" : numero(constam.length) + " Com Registro"
        : plural(achou.length, "Encontrado", "Encontrados"), tom];
    }
    const respondidas = fontes.filter(f => !semResposta.has(f.estado)).length;
    if (respondidas < total) {
      if (respondidas) return parcial(respondidas, total);
      return de("Em Andamento").length ? ["Consultando", "vai"] : de("Sem Emissão").length === total ? ["Sem Emissão", "at"]
        : ["Sem Resposta", "nao"];
    }
    if (["bens", "vinculos", "localizar", "processos"].includes(chave)) return ["Nenhum", "ok"];
    if (chave === "certidoes" && fontes.every(f => f.estado === "Nada Consta" && emissao.test(f.chave)))
      return [plural(total, "Negativa", "Negativas"), "ok"];
    return ["Nada Consta", "ok"];
  }
  const parcial = (n, total) => [`${numero(n)} de ${numero(total)}`, "nao", `${numero(n)} de ${plural(total, "fonte respondeu", "fontes responderam")}`];

  // O detalhe da pessoa (LoteEstudio) refina a contagem. Sem ele, vale o que as fontes já dizem.
  const contaTipos = (tipos, geral) => {
    const cheios = tipos.filter(([n]) => n > 0);
    return cheios.length === 1 ? cheios[0] : cheios.length ? [cheios.reduce((n, [v]) => n + v, 0), ...geral] : null;
  };
  function valorDaCategoria(chave, fontes, p, d) {
    const constam = fontes.some(f => f.estado === "Consta");
    if (chave === "dividas") {
      if (p.dividas?.quantidade)
        return [p.dividas.centavos > 0 ? resumido(p.dividas.centavos) : plural(p.dividas.quantidade, "Registro", "Registros"), "at"];
      if (p.dividas?.sem_resposta && !p.dividas.respondeu) return ["Sem Resposta", "nao"];
    }
    if (chave === "integridade" && constam) {
      const total = fontes.filter(f => f.estado === "Consta").reduce((n, f) => n + (f.sancao?.total || 0), 0);
      if (total) return [plural(total, "Registro", "Registros"), "at"];
    }
    if (chave === "bens") {
      const bens = bensDe(p), b = p.inventario || {};
      const conta = contaTipos([[b.imoveis, "Imóvel", "Imóveis"], [b.veiculos, "Veículo", "Veículos"]], ["Bem", "Bens"]) ||
        (bens.length ? [Math.max(bens.length, b.quantidade || 0), "Bem", "Bens"] : null);
      if (conta) return [plural(...conta), bens.some(a => a.tom === "alerta") ? "at" : ""];
    }
    if (!d) return valorDasFontes(chave, fontes);
    const r = d.resumo || {};
    if (chave === "processos") {
      const mais = (r.pesquisas || []).some(x => x.limitada) ? "+" : "";
      if (r.processos > 0) return [numero(r.processos) + mais + (r.processos === 1 && !mais ? " Processo" : " Processos"), constam ? "at" : "achou"];
      const faltou = (r.falhas?.length || 0) + (r.inconclusivos?.length || 0) + Math.max(0, (r.previstas || 0) - (r.feitas || 0));
      const base = valorDasFontes(chave, fontes);
      if (faltou && base[0] === "Nenhum")
        return r.previstas > faltou ? parcial(r.previstas - faltou, r.previstas) : ["Sem Resposta", "nao"];
      return base;
    }
    if (chave === "localizar") {
      const n = tipo => (d.contatos || []).filter(c => c.tipo === tipo).length;
      const conta = contaTipos([[n("endereco"), "Endereço", "Endereços"], [n("telefone"), "Telefone", "Telefones"], [n("email"), "E-mail", "E-mails"]],
        ["Contato", "Contatos"]);
      if (conta) return [plural(...conta), ""];
    }
    if (chave === "vinculos") {
      const { empresas, socios } = vinculosDe(d);
      const conta = contaTipos([[empresas.length, "Empresa", "Empresas"], [socios.length, "Sócio", "Sócios"]], ["Vínculo", "Vínculos"]);
      if (conta) return [plural(...conta), constam ? "at" : ""];
    }
    if (chave === "credito" && d.credito_reunido) {
      const r = d.credito_reunido;
      if (r.bases.some(b => b.consultada && !b.respondeu) || r.consulta_protestos?.respondeu === false)
        return ["Resultado Incompleto", "at"];
      if (r.nada) return ["Nada Consta", "ok"];
      return [r.total > 0 ? reais(Math.round(r.total * 100)) : r.quantidade ? plural(r.quantidade, "Registro", "Registros") : "Consta", "at"];
    }
    if (chave === "credito" && d.credito?.destaque) {
      const neg = d.credito.negativacoes;
      return [d.credito.destaque, !neg ? "nao" : neg.nada ? "ok" : "at"];
    }
    if (chave === "identidade") {
      if (d.credito?.obito?.consta) return ["Óbito Registrado", "at"];
      const situacao = d.credito?.cpf_situacao?.situacao;
      if (situacao && !constam) return [tituloEstudio(situacao), /^regular$/i.test(situacao) ? "ok" : "at"];
    }
    return valorDasFontes(chave, fontes);
  }
  // Enquanto o detalhe não chega, a linha que depende dele espera em vez de mostrar um número que vai mudar.
  const esperaDetalhe = (chave, fontes) => chave === "processos" ||
    (["localizar", "vinculos", "credito", "identidade", "dividas"].includes(chave) &&
      (fontes.some(f => !semResposta.has(f.estado)) || chave === "credito" && fontes.some(f => ["serasa", "quod_restritivo_acoes"].includes(f.chave))));

  // Os itens que "Ver Todos" lista, com os filtros de cada um. O que pede atenção vem primeiro.
  const lados = p => ({
    cobrada: p.sexo === "f" ? "Ré" : p.sexo === "m" ? "Réu" : "Parte Ré",
    autora: p.sexo === "f" ? "Autora" : p.sexo === "m" ? "Autor" : "Parte Autora",
  });
  const bensDe = p => [...p.achados.filter(a => a.bem_id), ...(p.bens || [])];
  const vinculosDe = d => {
    const daqui = x => categoriasEstudio.daFonte(x.fonte || "participacao_societaria", "outras") === "vinculos";
    return { empresas: (d?.vinculos?.empresas || []).filter(daqui), socios: (d?.vinculos?.socios || []).filter(daqui) };
  };
  const cnpjDe = v => String(v || "").replace(/\W/g, "").toUpperCase();
  function itensDe(chave, p, d) {
    const junta = (...partes) => partes.filter(Boolean).join(", ");
    if (chave === "bens") return bensDe(p).map(a => ({ titulo: a.titulo, apoio: a.frase || a.onde || a.orgao, fonte: a.chave, achado: a,
      selo: a.tom === "alerta" ? "at|" + a.selo : "", filtros: [a.tom === "alerta" && "Com Restrição", a.frase].filter(Boolean) }));
    if (!d) return [];
    if (chave === "processos") {
      const rotulos = lados(p);
      return (d.processos || []).map(x => {
        const referencia = String(x.numero ?? ""), cnj = referencia.replace(/\D/g, "");
        const { papel, ativo } = p.processos?.[cnj.length === 20 ? cnj : x.fonte + ":" + referencia] || {};
        const lado = rotulos[papel] || "Lado Não Informado";
        return { titulo: tituloEstudio(x.classe || x.assunto || "Processo"), apoio: junta(x.tribunal, x.numero),
          processo: { numero: referencia, cnj: cnj.length === 20 ? cnj : null, fonte: x.fonte }, fonte: x.fonte,
          selo: (papel === "cobrada" ? "at" : papel === "autora" ? "achou" : "nao") + "|" + lado,
          ativo, papel };
      }).sort((a, b) => Number(b.papel === "cobrada") - Number(a.papel === "cobrada"));
    }
    if (chave === "localizar") {
      const tipos = { endereco: "Endereços", telefone: "Telefones", email: "E-mails" };
      return (d.contatos || []).map(c => ({ titulo: c.valor, fonte: c.fonte, filtros: [tipos[c.tipo]],
        apoio: c.visto_em ? "Visto em " + dia(c.visto_em) : tipos[c.tipo].slice(0, -1) }));
    }
    if (chave === "vinculos") {
      const { empresas, socios } = vinculosDe(d);
      const cargos = new Map((d.bens?.empresas || []).map(e => [cnpjDe(e.cnpj), e.cargo]));
      return [...empresas.map(e => {
        const baixada = /baixad|encerrad|inapt|suspens/i.test(e.situacao || ""), comum = (e.socios || []).map(n => tituloEstudio(n));
        const documentoEmpresa = e.cnpj ? FichaMascaras.formatar("documento", String(e.cnpj)) : "";
        return { titulo: nomeEstudio(e.razao_social, "PJ") || documentoEmpresa, fonte: e.fonte, busca: e.cnpj, selo: baixada ? "at|" + tituloEstudio(e.situacao) : "",
          apoio: comum.length ? "Em Comum: " + comum.join(", ") : tituloEstudio(cargos.get(cnpjDe(e.cnpj)) || "") || documentoEmpresa || "Empresa",
          filtros: [comum.length && "Em Comum", baixada && "Baixadas", socios.length && "Empresas"].filter(Boolean), ordem: comum.length ? 0 : 1 };
      }).sort((a, b) => a.ordem - b.ordem), ...socios.map(s => ({ titulo: nomeEstudio(s.nome, "PF") || s.documento, fonte: s.fonte, busca: s.documento,
        apoio: tituloEstudio(s.cargo || "Sócio"), filtros: empresas.length ? ["Sócios"] : [] }))];
    }
    return [];
  }
  const nomesDosItens = { bens: ["Bem", "Bens"], processos: ["Processo", "Processos"], localizar: ["Contato", "Contatos"],
    vinculos: ["Vínculo", "Vínculos"] };
  function nomeDosItens(chave, p, d) {
    const [um, muitos] = nomesDosItens[chave] || [], b = p.inventario || {};
    if (chave === "bens" && b.imoveis && !b.veiculos) return ["Imóvel", "Imóveis"];
    if (chave === "bens" && b.veiculos && !b.imoveis) return ["Veículo", "Veículos"];
    if (chave === "localizar" && d?.contatos?.length && d.contatos.every(c => c.tipo === "endereco")) return ["Endereço", "Endereços"];
    if (chave === "vinculos") {
      const { empresas, socios } = vinculosDe(d);
      if (!socios.length) return ["Empresa", "Empresas"];
      if (!empresas.length) return ["Sócio", "Sócios"];
    }
    return [um, muitos];
  }

  // Só desenhos locais e logos da pasta de órgãos. A cor do tom vai no estilo da própria peça.
  function decorar(el) {
    for (const lugar of el.querySelectorAll("[data-icone]")) {
      const nome = lugar.dataset.icone;
      if (!lugar.firstElementChild || lugar.desenho !== nome) lugar.innerHTML = window.iconeEstudio(nome);
      lugar.desenho = nome;
    }
    for (const lugar of el.querySelectorAll(".rpLogo")) {
      EstudioTela.logoOrgao(lugar, window.iconeEstudio("doc"));
    }
    for (const lugar of el.querySelectorAll("[data-categoria-icone]:empty")) {
      const chave = lugar.dataset.categoriaIcone;
      lugar.innerHTML = categoriasEstudio.icone(chave === "outras" ? "certidoes" : chave);
    }
    for (const lugar of el.querySelectorAll("[data-selo]")) {
      const { selo } = lugar.dataset, corte = selo.indexOf("|");
      if (lugar.desenho !== selo) lugar.innerHTML = selo && seloValor(selo.slice(0, corte), selo.slice(corte + 1));
      lugar.desenho = selo;
    }
    // O molde não interpola endereço. Este já passou por caminhoPdf().
    for (const link of el.querySelectorAll("[data-pdf]")) link.href = link.dataset.pdf;
    for (const lugar of el.querySelectorAll("[data-tom]:not(.odCatValor)")) {
      const cor = cores[lugar.dataset.tom] || "cz";
      lugar.style.color = "var(--rp-" + cor + ")";
    }
  }

  const avatar = (v, classe = "") => `<span class="rpIni ${classe} {{${v}.forma}}" data-icone="{{${v}.simbolo}}"
    aria-hidden="true">{{${v}.ini}}</span>`;

  class TrocaPessoas extends EstudioTela.Resultado {
    static molde = `<sc-if value="{{fichas}}"><div class="rpTroca" role="group" aria-label="Pessoas da Consulta">
        <button type="button" class="rpVerLote" aria-label="Ver Todas as Pessoas"><span data-icone="list" aria-hidden="true"></span></button>
        <sc-for list="{{pessoas}}" as="x"><button type="button" class="odPilula rpFicha" data-chave="{{x.chave}}"
          aria-pressed="{{x.atual}}" title="{{x.nome}}">${avatar("x")}<span>{{x.curto}}</span>
          <span class="rpContador" data-tom="{{x.nivel}}" aria-label="{{x.rotuloContagem}}">
            <sc-if value="{{x.temAchados}}">{{x.contagem}}</sc-if>
            <sc-if value="{{x.semAchados}}"><span data-icone="check" aria-hidden="true"></span></sc-if>
            <sc-if value="{{x.pendente}}"><span data-icone="clock" aria-hidden="true"></span></sc-if>
          </span></button></sc-for>
      </div></sc-if>
      <sc-if value="{{voltar}}"><button type="button" class="rpVoltarLote rpVerLote"><span data-icone="list" aria-hidden="true"></span> Todas as Pessoas</button></sc-if>
      <sc-if value="{{lista}}"><div class="rpListaPessoas">
        <sc-if value="{{buscavel}}"><input type="search" class="rpBusca" placeholder="Nome, CPF ou CNPJ" aria-label="Buscar Pessoa por Nome ou Documento"></sc-if>
        <ul><sc-for list="{{pessoas}}" as="x"><li><button type="button" class="rpOpcao" data-chave="{{x.chave}}"
          data-nome="{{x.busca}}" data-doc="{{x.digitos}}">${avatar("x")}
          <span class="rpTexto"><b class="rpOpcaoNome">{{x.nome}}</b><span class="apoio">{{x.veredito}}</span>
            <span class="rpSinais"><sc-for list="{{x.sinais}}" as="s"><span role="img" data-icone="{{s.simbolo}}" data-tom="{{s.tom}}"
              title="{{s.rotulo}}" aria-label="{{s.rotulo}}"></span></sc-for></span></span>
          <span class="rpConta">{{x.rotuloContagem}}</span></button></li></sc-for></ul>
        <p class="apoio rpNenhuma" role="status" hidden>Nenhuma pessoa com esse nome ou documento.</p>
      </div></sc-if>`;
    aoMontar(el) {
      el.className = "rpTopo";
      decorar(el);
    }
  }
  EstudioTela.definir("resultado:pessoas", TrocaPessoas);

  const itensMolde = lista => `<ul class="rpLista"><sc-for list="{{${lista}}}" as="i"><li data-chave="{{i.id}}">
    <button type="button" class="rpItem" data-indice="{{i.indice}}" disabled="{{i.parado}}">
      <span class="rpTexto"><b>{{i.titulo}}</b><span class="apoio">{{i.apoio}}</span></span>
      <sc-if value="{{i.selo}}"><span class="rpSelosItem">${vagaSelo("i.selo")}
        <sc-if value="{{i.ativo}}"><span class="rpSelo" data-selo="achou|Em Andamento" data-manter></span></sc-if>
      </span></sc-if></button></li></sc-for></ul>`;
  class PessoaResultado extends EstudioTela.Resultado {
    // Lido só ao montar: a linha comum vem de estudio-familias.js, carregado depois deste arquivo.
    static get molde() {
      return this.pronto ||= `<header class="rpCabecalho">${avatar("p", "maior")}
        <div><h3>{{p.nome}}</h3><sc-if value="{{p.documento}}"><p class="apoio rpDoc">{{p.documento}}</p></sc-if></div></header>
      <div class="odCatLista rpCategorias"><sc-for list="{{categorias}}" as="c">${categoriasEstudio.linha({ chave: "{{c.chave}}", nome: "{{c.titulo}}",
        aberta: "{{c.aberta}}", atributos: 'data-aberta="{{c.aberta}}" data-chave="{{c.chave}}" data-novo="{{c.nova}}" data-cascata style="--rp-atraso: {{c.atraso}}"',
        desenho: '<span class="rpCatIcone" data-categoria-icone="{{c.chave}}" data-manter></span>',
        resumo: `<span class="odCatValor" data-tom="{{c.tom}}" title="{{c.explica}}"><sc-if value="{{c.espera}}"><span class="es-barra rpEspera"></span></sc-if>${vagaSelo("c.selo")}</span>`,
        corpo: `<div class="rpPainelTopo" aria-hidden="true"><span class="rpCatIcone" data-categoria-icone="{{c.chave}}" data-manter></span>
            <b>{{c.titulo}}</b>${vagaSelo("c.selo")}</div><div class="rpDentro">
          <sc-if value="{{c.estados}}">${EstudioTela.mapaBens.molde.replace("{{estados}}", "{{c.estados}}")}</sc-if>
          <sc-if value="{{c.principais.length}}">${itensMolde("c.principais")}</sc-if>
          <sc-if value="{{c.mais}}"><p class="rpMaisItens">{{c.mais}}</p></sc-if>
          <sc-if value="{{c.selosProcessos.length}}"><div class="rpSelosProcessos" role="group" aria-label="Resumo dos Processos">
            <sc-for list="{{c.selosProcessos}}" as="s"><span class="rpSelo" data-selo="{{s.valor}}" data-chave="{{s.chave}}" data-manter></span></sc-for>
          </div></sc-if>
          <sc-if value="{{c.verTodos}}"><button type="button" class="rpTodos" data-lista="{{c.chave}}">{{c.verTodos}}<span data-icone="arrow" aria-hidden="true"></span></button></sc-if>
          <sc-if value="{{c.leitura}}"><div data-leitura-categoria="{{c.chave}}" data-manter></div></sc-if>
          <sc-if value="{{c.filtros.length}}"><div class="rpListaTopo"><input type="search" class="rpBusca" data-busca-de="{{c.chave}}" placeholder="Buscar Fonte" aria-label="Buscar Fonte">
            <div class="odPilulas" role="group" aria-label="Filtrar Fontes"><sc-for list="{{c.filtros}}" as="x"><button type="button" class="odPilula"
              data-chave="{{x.nome}}" data-filtro="{{x.nome}}" aria-pressed="{{x.atual}}">{{x.nome}} <span class="num">{{x.n}}</span></button></sc-for></div></div></sc-if>
          <sc-if value="{{c.tituloFontes}}"><h4 class="rpTituloFontes">{{c.tituloFontes}}</h4></sc-if>
          <ul class="rpLista rpFontes" aria-label="Fontes Consultadas"><sc-for list="{{c.fontes}}" as="f"><li class="rpLinhaFonte" data-chave="{{f.chave}}" data-novo="{{f.nova}}">
            <button type="button" class="rpFonte" data-fonte="{{f.chave}}">
              <span class="rpLogo" data-logo="{{f.logo}}" data-manter></span>
              <span class="rpTexto"><b>{{f.nome}}</b><sc-if value="{{f.abaixo}}"><span class="apoio">{{f.abaixo}}</span></sc-if></span>
              ${vagaSelo("f.selo")}
            </button><sc-if value="{{f.pdf}}"><a class="odBotao rpPdf" data-pdf="{{f.pdf}}" target="_blank" rel="noopener"
              aria-label="PDF de {{f.nome}}">PDF</a></sc-if></li></sc-for></ul>
          <sc-if value="{{c.semFontes}}"><p class="apoio rpNenhuma">Nenhuma fonte com essa busca.</p></sc-if>
          <sc-if value="{{c.verFontes}}"><button type="button" class="rpTodos" data-fontes-de="{{c.chave}}">{{c.verFontes}}<span data-icone="baixo" aria-hidden="true"></span></button></sc-if>
          <div class="rpProximo" data-manter></div>
        </div>` })}</sc-for></div>
      <div class="rpProximo" data-geral data-manter></div>
      <p class="rpPe" data-situacao="{{pe.situacao}}" role="status"><span data-icone="{{pe.icone}}" aria-hidden="true"></span>{{pe.texto}}</p>`;
    }
    aoMontar(el) {
      el.classList.add("rpPessoa");
      this.el = el;
      this.decora();
    }
    decora() {
      for (const botao of this.el.querySelectorAll(".odCatAbre"))
        botao.closest(".odCat").querySelector(".odCatCorpo").id = botao.getAttribute("aria-controls");
      for (const c of this.dados.categorias) {
        if (c.leitura) creditoEstudio.montar(this.el.querySelector(`[data-leitura-categoria="${c.chave}"]`), c.leitura);
      }
      decorar(this.el);
    }
    recebe(dados) {
      super.recebe(dados);
      this.decora();
    }
  }
  EstudioTela.definir("resultado:pessoa", PessoaResultado);

  // "Ver as 24 Empresas": a mesma lista com busca e filtros em toda categoria.
  class ListaItens extends EstudioTela.Resultado {
    static molde = `<div class="rpListaTopo"><input type="search" class="rpBusca" placeholder="Buscar na Lista" aria-label="Buscar na Lista">
        <sc-if value="{{filtros.length}}"><div class="odPilulas" role="group" aria-label="Filtrar"><sc-for list="{{filtros}}" as="f"><button type="button"
          class="odPilula" data-chave="{{f.nome}}" data-filtro="{{f.nome}}" aria-pressed="{{f.atual}}">{{f.nome}} <span class="num">{{f.n}}</span></button></sc-for></div></sc-if></div>
      ${itensMolde("itens")}
      <sc-if value="{{vazia}}"><p class="apoio rpNenhuma">Nenhum item com essa busca.</p></sc-if>
      <sc-if value="{{resto}}"><button type="button" class="rpTodos" data-mais-itens>{{resto}}</button></sc-if>
      <p class="rpPe" role="status">{{contagem}}</p>`;
    aoMontar(el) {
      el.classList.add("rp", "rpTodosItens");
      this.el = el;
      decorar(el);
    }
    recebe(dados) {
      super.recebe(dados);
      decorar(this.el);
    }
  }
  EstudioTela.definir("resultado:itens", ListaItens);

  class FolhaFonte extends EstudioTela.Resultado {
    static molde = `<header class="rpFolhaTopo"><span class="rpLogo maior" data-logo="{{f.logo}}"></span>
        <div class="rpTexto"><b>{{f.orgao}}</b><span class="rpResposta">${vagaSelo("selo")}</span></div></header>
      <sc-if value="{{f.frase}}"><p>{{f.frase}}</p></sc-if>
      <sc-if value="{{campos.length}}"><dl class="rpCampos"><sc-for list="{{campos}}" as="c"><div>
        <dt><span data-icone="{{c.icone}}" aria-hidden="true"></span>{{c.rotulo}}</dt><dd>{{c.valor}}</dd>
      </div></sc-for></dl></sc-if>
      <sc-if value="{{itens.length}}"><section class="rpItens"><h4>Registros</h4>
        <ul><sc-for list="{{itens}}" as="i"><li>{{i}}</li></sc-for></ul></section></sc-if>
      <sc-if value="{{f.sancao}}"><div data-registros-fonte data-manter></div></sc-if>`;
    aoMontar(el) {
      el.classList.add("rp", "rpFolha");
      if (this.dados.f.sancao) sancaoEstudio.montar(el.querySelector("[data-registros-fonte]"), sancaoEstudio.html([this.dados.f], { comTopo: false }));
      decorar(el);
    }
  }
  EstudioTela.definir("resultado:fonte", FolhaFonte);

  // O próximo passo recebe as famílias que a pessoa de fato consultou, lidas das fontes do
  // próprio resultado, como o pacote do lote (estudio-pacote.js). A família só "veio vazia"
  // quando todas as suas fontes responderam sem nada; fonte fora do ar ou sem emissão impede.
  const limpas = new Set(["Não Encontrado", "Nada Consta"]);
  function resultadosDe(pessoa, d, familias) {
    const tipo = pessoa.pj ? "PJ" : "PF";
    const grupos = new Map();
    for (const f of pessoa.assuntos.flatMap(a => a.fontes)) {
      // A Base Privada entra no pacote pelos Vínculos, como em FamiliasLoteEstudio::VINCULOS.
      const familia = f.chave === "investigativa_cpf" ? "vinculos" : familias.familiaDoCatalogo(f.chave, tipo);
      if (!familia) continue;
      if (!grupos.has(familia)) grupos.set(familia, []);
      grupos.get(familia).push(f);
    }
    const cheia = lista => Array.isArray(lista) && lista.length > 0;
    const r = d.resumo || {};
    return [...grupos].map(([familia, fontes]) => {
      const chaves = fontes.map(f => f.chave);
      const textos = fontes.map(f => ({ chave: f.chave, texto: limpas.has(f.estado) ? "Nada Consta" : f.estado }));
      // Tribunal que falhou ou ficou inconclusivo dentro da busca de processos também impede o vazio.
      if (familia === "processos" && (cheia(r.falhas) || cheia(r.inconclusivos) || r.feitas < r.previstas))
        textos.push({ texto: "Inconclusivo" });
      const recorte = { ...r, sem_resultados: (r.sem_resultados || []).filter(v => v.familia === familia) };
      const detalhe = { ...d, resumo: recorte };
      if (familia === "localizar") {
        // Os contatos da Base Privada são dos Vínculos, e não contam na família Contatos.
        detalhe.contatos = (d.contatos || []).filter(c => !c.fonte || chaves.includes(c.fonte));
        for (const tipoContato of ["endereco", "telefone", "email"])
          recorte[tipoContato + "s"] = detalhe.contatos.filter(c => c.tipo === tipoContato).length;
      }
      return { familia, dados: { final: !fontes.some(f => f.estado === "Em Andamento"),
        erro: fontes.every(f => f.estado === "Fora do Ar"), detalhe, fontes: textos } };
    });
  }

  window.estudioResultado = function ({ gaveta, icone, api, familias, proximoPasso, abrirFonte, novaConsulta, lerStatus, toast = () => {} }) {
    const chaveValida = /^[pdr]:[0-9A-Za-z]+$/;
    let vez = 0, ativo = null, naPagina = null;
    // O mesmo resultado aparece na gaveta ou em página própria. Só isto muda entre as duas.
    const lugarGaveta = {
      aberto: estado => ativo === estado && gaveta.el.open && !gaveta.el.classList.contains("sai"),
      corpo: () => gaveta.el.querySelector(".corpo"),
      titulo: () => gaveta.el.querySelector("h2"),
      apoio: texto => gaveta.apoio(texto),
      areaPe: () => gaveta.el.querySelector(".pe"),
      mostrar: (...tudo) => mostrar(...tudo),
    };
    const lugarPagina = el => ({
      pagina: true,
      aberto: estado => naPagina === estado && el.isConnected,
      corpo: () => el.closest("#content"),
      titulo: () => el.querySelector(".rpPaginaTopo h2"),
      apoio: texto => { el.querySelector(".rpPaginaTopo p").textContent = texto; },
      areaPe: () => el.querySelector(".rpPaginaPe"),
      mostrar: (estado, chave, lembrar) => gaveta.el.open ? gaveta.fechar() : montarPagina(el, estado, chave, lembrar),
    });
    // No computador a página mostra uma categoria por vez, ao lado da lista.
    const largo = matchMedia("(min-width: 1001px)");
    const aoLado = estado => !!estado.lugar.pagina && largo.matches;
    largo.addEventListener("change", () => {
      if (naPagina?.vista && naPagina.lugar.aberto(naPagina)) pintar(naPagina);
    });
    const temFicha = p => Number.isSafeInteger(p?.pessoa_id) && p.pessoa_id > 0;
    const fonteDe = (p, chave) => p.assuntos.flatMap(a => a.fontes).find(f => f.chave === chave);
    const pessoaDe = (estado, chave) => estado.dados.pessoas.find(p => p.chave === chave);
    function soltar() {
      parar(ativo);
      ativo = null;
      vez++;
    }
    gaveta.el.addEventListener("gaveta:fechada", soltar);
    // A ficha na gaveta toma o lugar do resultado sem fechar.
    document.addEventListener("estudio:ver-ficha", soltar);
    // Só a pessoa da ficha de onde a consulta saiu volta para ela.
    const fichaDe = (estado, pessoa) => temFicha(pessoa) && Number(estado.fichaNaGaveta?.id) === pessoa.pessoa_id ? estado.fichaNaGaveta : undefined;
    function linkFicha(estado, pessoa) {
      const ficha = fichaDe(estado, pessoa);
      const a = link(ficha ? "Voltar à Ficha" : "Abrir na Ficha", "#perfil/" + pessoa.pessoa_id, "odBotao principal grande");
      a.onclick = e => {
        if (!ficha) return gaveta.fechar();
        e.preventDefault();
        familias.voltarAFicha(ficha);
      };
      return a;
    }

    function valido(d, id) {
      return d?.lote?.id === id && typeof d.lote.manchete === "string" && Array.isArray(d.pessoas) && d.pessoas.length > 0 &&
        d.pessoas.every(p => chaveValida.test(p?.chave) && Array.isArray(p.achados) && Array.isArray(p.assuntos) &&
          p.assuntos.every(a => Array.isArray(a?.fontes)));
    }

    function elemento(tag, classe, texto) {
      const el = document.createElement(tag);
      if (classe) el.className = classe;
      if (texto) el.textContent = texto;
      if (tag === "button") el.type = "button";
      return el;
    }
    function link(texto, href, classe, simbolo) {
      const a = elemento("a", classe, texto);
      a.href = href;
      if (simbolo) a.prepend(icone(simbolo));
      return a;
    }

    const memoria = () => ({ sugestoes: new Map(), detalhes: new Map(), abertas: new Map(), escolhidas: new Map(), filtros: new Map(),
      todas: new Set(), desde: Date.now(), busca: "" });

    async function abrir(id, opcoes = {}) {
      const minha = ++vez;
      parar(ativo);
      ativo = null;
      // Quem chamou pode já ter posto a mesma espera na gaveta.
      let espera = gaveta.el.querySelector(opcoes.manterCena ? ".corpo > *" : ".corpo > .esqueletoGaveta[aria-busy]");
      const esperar = () => gaveta.esperar({ nome: "Resultado", categorias: true, voltar: opcoes.voltar });
      const cena = !!espera;
      espera ||= esperar();
      const naGaveta = () => minha === vez && gaveta.vigente(espera);
      try {
        if (!Number.isSafeInteger(id) || id <= 0) throw Error("Consulta inválida");
        const dados = await api("/consultas/lote/" + id + "/resultado");
        if (!naGaveta()) return;
        // Lote ainda em andamento fica na tela de processamento de quem abriu.
        if (dados?.lote?.id === id && dados.lote.final === false && opcoes.emAndamento) return opcoes.emAndamento();
        if (!valido(dados, id)) throw Error("Resultado inválido");
        const casoId = Number.isSafeInteger(opcoes.casoId) && opcoes.casoId > 0 ? opcoes.casoId : undefined;
        const estado = { id, dados, voltar: opcoes.voltar, casoId, fichaNaGaveta: opcoes.fichaNaGaveta, ...memoria(), lugar: lugarGaveta };
        const pessoa = pessoaDe(estado, opcoes.pessoa) ||
          (opcoes.fonte && dados.pessoas.find(p => fonteDe(p, opcoes.fonte))) || dados.pessoas[0];
        mostrar(estado, pessoa.chave, { lote: dados.pessoas.length >= 7 && !opcoes.fonte && !opcoes.pessoa });
        if (opcoes.fonte && (abrirFonte || fonteDe(pessoa, opcoes.fonte))) tocar(estado, pessoa, opcoes.fonte, null, { naFonte: opcoes.naFonte });
      } catch {
        if (!naGaveta()) return;
        if (cena) espera = esperar();
        gaveta.falhar(espera, "Não foi possível abrir o resultado desta consulta.", () => abrir(id, opcoes));
      }
    }

    // A página em #resultado/{id}. Devolve false quando a consulta ainda está em andamento.
    async function pagina(el, id, { pessoa, atual }) {
      parar(naPagina);
      naPagina = null;
      if (!Number.isSafeInteger(id) || id <= 0) throw Error("Consulta inválida");
      const dados = await api("/consultas/lote/" + id + "/resultado");
      if (!atual()) return;
      if (dados?.lote?.id === id && dados.lote.final === false) return false;
      if (!valido(dados, id)) throw Error("Resultado inválido");
      const estado = { id, dados, ...memoria(), lugar: lugarPagina(el) };
      return () => montarPagina(el, estado, (pessoaDe(estado, pessoa) || dados.pessoas[0]).chave, { lote: dados.pessoas.length >= 7 && !pessoa });
    }
    function montarPagina(el, estado, chave, lembrar = {}) {
      naPagina = estado;
      const { raiz, pessoa } = montarRaiz(estado, chave, lembrar);
      const { manchete, apoio } = estado.dados.lote;
      const topo = elemento("header", "rpPaginaTopo");
      topo.append(elemento("h2", "", manchete), elemento("p", "apoio", apoio));
      raiz.prepend(topo);
      const pe = elemento("div", "rpPaginaPe");
      pe.append(rodape(estado, estado.verLote ? null : pessoa));
      raiz.append(pe);
      el.replaceChildren(raiz);
      if (lembrar.foco) raiz.querySelector(lembrar.foco)?.focus({ preventScroll: true });
      else contarManchete(estado);
      acompanhar(estado);
    }

    function contarManchete(estado) {
      const { manchete, achados, pessoas_atencao } = estado.dados.lote, titulo = estado.lugar.titulo();
      if (titulo && /^\d/.test(manchete)) contar(titulo, estado.dados.pessoas.length > 1 ? pessoas_atencao : achados, numero,
        valor => manchete.replace(/^[\d.]+/, valor));
    }

    function montarRaiz(estado, chave, lembrar) {
      const raiz = elemento("div", "rp resultadoPessoas rpEntrando");
      const pessoa = pessoaDe(estado, chave) || estado.dados.pessoas[0];
      estado.raiz = raiz;
      estado.chave = pessoa.chave;
      estado.vista = null;
      estado.verLote = !!lembrar.lote;
      estado.topo = estado.dados.pessoas.length > 1 ? montarTopo(estado) : null;
      if (estado.topo) raiz.append(estado.topo);
      if (!estado.verLote) raiz.append(montarPessoa(estado, pessoa));
      raiz.addEventListener("click", e => clique(estado, e));
      raiz.addEventListener("input", e => {
        if (!e.target.matches(".rpBusca")) return;
        const { buscaDe } = e.target.dataset;
        if (buscaDe) return filtrarFontes(estado, buscaDe, { busca: e.target.value });
        estado.busca = e.target.value;
        filtrar(estado);
      });
      return { raiz, pessoa };
    }

    function mostrar(estado, chave, lembrar = {}) {
      ativo = estado;
      const { raiz, pessoa } = montarRaiz(estado, chave, lembrar);
      const { manchete, apoio } = estado.dados.lote;
      gaveta.abrir({ titulo: manchete, apoio, selo: "busca", corpo: raiz,
        pe: rodape(estado, estado.verLote ? null : pessoa), voltar: estado.voltar });
      if (!lembrar.foco) contarManchete(estado);
      if (lembrar.rolagem) gaveta.el.querySelector(".corpo").scrollTop = lembrar.rolagem;
      if (lembrar.foco) raiz.querySelector(lembrar.foco)?.focus({ preventScroll: true });
      acompanhar(estado);
    }

    function montarTopo(estado) {
      const { pessoas } = estado.dados;
      const itens = pessoas.map(p => {
        const n = p.contagem?.achados ?? p.achados.length;
        const pendente = !n && !!p.contagem?.sem_resposta;
        return { ...identidade(p), atual: !estado.verLote && p.chave === estado.chave,
          contagem: numero(n), veredito: p.veredito, temAchados: n > 0, semAchados: !n && !pendente, pendente,
          rotuloContagem: n ? plural(n, "Ponto", "Pontos") : pendente ? "Resposta Pendente" : "Nada de Atenção",
          sinais: estado.verLote ? sinais(p) : [],
          busca: normalizar(nomeDe(p)), digitos: String(p.documento || "").replace(/\W/g, "").toLowerCase() };
      });
      const tela = EstudioTela.montar("resultado:pessoas", { fichas: !estado.verLote && itens.length < 7,
        voltar: !estado.verLote && itens.length >= 7, lista: estado.verLote, buscavel: itens.length >= 7,
        pessoas: itens }, EstudioTela.Resultado);
      const busca = tela.el.querySelector(".rpBusca");
      if (busca) busca.value = estado.busca;
      filtrar(estado, tela.el);
      return tela.el;
    }

    function valoresPe(estado, p) {
      const fontes = p.assuntos.flatMap(a => a.fontes), n = estado => fontes.filter(f => f.estado === estado).length;
      const andamento = n("Em Andamento"), fora = n("Fora do Ar"), emissao = n("Sem Emissão"), total = fontes.length;
      const devolvido = estado.dados.lote.devolvido_centavos;
      // O valor devolvido é da consulta inteira. Com várias pessoas, o texto diz isso.
      const volta = devolvido > 0 ? reais(devolvido) + (estado.dados.pessoas.length > 1 ? " devolvidos na consulta" : " devolvidos") : "";
      const partes = [];
      if (fora === total) partes.push(total === 1 ? "A fonte não respondeu" : "Nenhuma fonte respondeu");
      else if (fora) partes.push(plural(fora, "fonte sem resposta", "fontes sem resposta"));
      if (andamento) partes.push(plural(andamento, "fonte em andamento", "fontes em andamento"));
      if (emissao) partes.push(plural(emissao, "fonte sem emissão", "fontes sem emissão"));
      const completo = !partes.length;
      if (completo) partes.push(total === 1 ? "A fonte respondeu" : total > 9 ? numero(total) + " fontes responderam" : "Todas as fontes responderam");
      if (volta) partes.push(volta);
      return { texto: partes.join(", "), situacao: completo ? "ok" : fora || emissao ? "falta" : "andando", icone: completo ? "limpo" : fora || emissao ? "info" : "clock" };
    }

    const FONTES_A_VISTA = 6;
    const pesoFonte = f => f.estado === "Consta" ? 0 : f.estado === "Encontrado" ? 1 : semResposta.has(f.estado) ? 2 : 3;
    const abertasDe = (estado, p, categorias = porCategoria(p)) => {
      // Uma categoria só já vem aberta. Depois disso, vale a escolha de quem está vendo.
      if (!estado.abertas.has(p.chave)) estado.abertas.set(p.chave, new Set(categorias.length === 1 ? [categorias[0][0]] : []));
      return estado.abertas.get(p.chave);
    };
    // Ao lado da lista há sempre uma categoria aberta: a escolhida, ou a primeira que pede atenção,
    // ou Bens, ou a primeira que encontrou algo.
    function escolhidaDe(estado, p, categorias) {
      const feita = estado.escolhidas.get(p.chave);
      if (categorias.some(c => c.chave === feita)) return feita;
      const achou = categorias.filter(c => c.tom === "achou" && c.selo);
      return (categorias.find(c => c.tom === "at") || achou.find(c => c.chave === "bens") || achou[0] || categorias[0])?.chave;
    }
    const filtroDe = (estado, p, chave) => estado.filtros.get(p.chave + chave) || { busca: "", filtro: "Tudo" };
    const respostaDe = f => seloDaFonte(f.estado).split("|")[1];
    function filtrarFontes(estado, chave, novo) {
      const p = pessoaDe(estado, estado.chave);
      estado.filtros.set(p.chave + chave, { ...filtroDe(estado, p, chave), ...novo });
      pintar(estado);
    }
    // Na página, categoria com muitas fontes ganha busca e um filtro por resposta.
    function fontesNaTela(estado, p, chave, fontes) {
      const ordenadas = [...fontes].sort((a, b) => pesoFonte(a) - pesoFonte(b));
      const muitas = fontes.length > FONTES_A_VISTA;
      if (!estado.lugar.pagina || !muitas) {
        const todas = !muitas || estado.todas.has(p.chave + chave);
        return { lista: todas ? ordenadas : ordenadas.slice(0, FONTES_A_VISTA), resto: !todas, filtros: [] };
      }
      const { busca, filtro } = filtroDe(estado, p, chave), procura = normalizar(busca);
      const grupos = new Map();
      for (const f of ordenadas) grupos.set(respostaDe(f), (grupos.get(respostaDe(f)) || 0) + 1);
      const lista = ordenadas.filter(f => (filtro === "Tudo" || respostaDe(f) === filtro) && (!procura || normalizar(f.nome + " " + f.orgao).includes(procura)));
      const inteira = aoLado(estado) || procura || filtro !== "Tudo" || estado.todas.has(p.chave + chave);
      return { lista: inteira ? lista : lista.slice(0, FONTES_A_VISTA), resto: !inteira, vazia: !lista.length,
        filtros: [["Tudo", fontes.length], ...(grupos.size > 1 ? grupos : [])].map(([nome, n]) => ({ nome, n: numero(n), atual: nome === filtro })) };
    }
    function valoresPessoa(estado, p, novas = new Set()) {
      const categorias = porCategoria(p), abertas = abertasDe(estado, p, categorias), d = estado.detalhes.get(p.chave)?.dados;
      const valores = {
        p: identidade(p), pe: valoresPe(estado, p),
        categorias: categorias.map(([chave, fontes], i) => {
          const espera = d === undefined && esperaDetalhe(chave, fontes);
          const [valor, tom, explica] = espera ? ["", ""] : valorDaCategoria(chave, fontes, p, d);
          const itens = itensDe(chave, p, d), [um, muitos] = nomeDosItens(chave, p, d);
          const rotulos = chave === "processos" && itens.length ? lados(p) : null;
          const selosProcessos = rotulos ? [
            ["cobrada", "at", rotulos.cobrada, itens.filter(i => i.papel === "cobrada").length],
            ["autora", "achou", rotulos.autora, itens.filter(i => i.papel === "autora").length],
            ["ativos", "achou", "Em Andamento", itens.filter(i => i.ativo).length],
            ["sem-lado", "nao", "Lado Não Informado", itens.filter(i => !i.papel).length],
          ].filter(([, , , n]) => n > 0).map(([chave, tom, texto, n]) => ({
            chave, valor: tom + "|" + (chave in rotulos ? texto + " em " + numero(n) : numero(n) + " " + texto),
          })) : [];
          const principais = ["bens", "vinculos", "localizar", "processos"].includes(chave) ? apresentar(p, itens.slice(0, 2)) : [];
          const resto = principais.length ? itens.length - principais.length : 0;
          const ver = (chave === "processos" || !principais.length) ? itens.length > 0 : resto > 0;
          const artigo = /^(Empresa|Dívida)/.test(um || "") ? "a" : "o";
          const credito = chave === "credito";
          const naTela = credito && d?.credito_reunido ? { lista: [], filtros: [] } : fontesNaTela(estado, p, chave, fontes);
          const leitura = chave === "integridade" ? sancaoEstudio.html(fontes) : credito || chave === "dividas" ? (
            espera ? creditoEstudio.esqueleto(3, credito, credito && fontes.some(f => ["serasa", "quod_restritivo_acoes"].includes(f.chave))) : credito ? creditoEstudio.html(d?.credito,
              { data: d?.resumo?.consultado_em || fontes.find(f => basesCreditoEstudio.score(f.chave))?.data,
                reunido: d?.credito_reunido, dividas: d?.dividas })
              : dividaEstudio.doResultado(d, fontes, p.dividas)
          ) : "";
          return { chave, atraso: 40 * Math.min(i, 11) + "ms", titulo: credito && d?.credito_reunido ? "Crédito Completo" : chave === "outras" ? "Outras Consultas" : categoriasEstudio.titulo(chave), aberta: abertas.has(chave), selo: valor && (tom || "achou") + "|" + valor, tom: tom || "achou", explica, espera,
            leitura, nova: fontes.some(f => novas.has(f.chave)) ? "sim" : undefined, principais, selosProcessos,
            estados: chave === "bens" ? mapaDos(itens) : null, mais: resto > 0 ? "Mais " + plural(resto, um, muitos) : "",
            verTodos: ver ? itens.length === 1 ? `Ver ${artigo} ${um}` : `Ver ${artigo}s ${plural(itens.length, um, muitos)}` : "",
            verFontes: naTela.resto ? "Ver as " + plural(fontes.length, "Fonte", "Fontes") : "",
            filtros: naTela.filtros, semFontes: naTela.vazia, tituloFontes: chave === "dividas" && leitura && naTela.lista.length ? "Todas as Consultas" : "",
            fontes: naTela.lista.map(f => ({ ...f, selo: seloDaFonte(f.estado), pdf: caminhoPdf(f.pdf),
              abaixo: f.estado === "Em Andamento" ? "Te avisamos quando chegar" : f.emissao || f.validade
                ? [f.emissao && "Emitida em " + f.emissao, f.validade && "Válida até " + f.validade].filter(Boolean).join(", ")
                : f.fato && f.fato !== f.estado && !["Não Encontrado", "Sem Resposta"].includes(f.fato) ? f.fato : f.orgao,
              nova: novas.has(f.chave) ? "sim" : undefined })) };
        }),
      };
      if (aoLado(estado)) {
        const escolhida = escolhidaDe(estado, p, valores.categorias);
        for (const c of valores.categorias) c.aberta = c.chave === escolhida;
      }
      return valores;
    }
    const apresentar = (p, itens, inicio = 0) => itens.map((x, i) => ({ ...x, indice: inicio + i, id: String(inicio + i), parado: !x.processo && !fonteDe(p, x.fonte) }));
    function mapaDos(itens) {
      const imoveis = itens.map(x => ({ uf: /\/([A-Z]{2})$/.exec(x.apoio || "")?.[1] })).filter(x => x.uf);
      return imoveis.length ? EstudioTela.mapaBens.estados(imoveis) : null;
    }

    function montarPessoa(estado, pessoa) {
      const tela = EstudioTela.montar("resultado:pessoa", valoresPessoa(estado, pessoa), EstudioTela.Resultado);
      estado.tela = tela;
      estado.vista = tela.el;
      estado.chave = pessoa.chave;
      vaga(estado, pessoa);
      if (!estado.detalhes.has(pessoa.chave)) detalhar(estado, pessoa);
      return tela.el;
    }
    const pintar = (estado, novas) => {
      const pessoa = pessoaDe(estado, estado.chave);
      estado.tela.recebe(valoresPessoa(estado, pessoa, novas));
      vaga(estado, pessoa);
    };
    // O detalhe vem uma vez por pessoa. Sem ele (null), as linhas ficam com o que as fontes dizem.
    async function detalhar(estado, pessoa) {
      const pedido = {};
      estado.detalhes.set(pessoa.chave, pedido);
      // A sugestão vai precisar da ficha. A leitura sai agora e fica guardada para ela. Consulta em
      // andamento ou toda fora do ar não tem sugestão.
      if (proximoPasso && familias && temFicha(pessoa) &&
          resultadosDe(pessoa, {}, familias).some(({ dados }) => dados.final && !dados.erro)) api("/ficha/" + pessoa.pessoa_id).catch(() => {});
      const d = await api("/consultas/lote/" + estado.id + "/pessoa/" + pessoa.chave).catch(() => null);
      if (estado.detalhes.get(pessoa.chave) !== pedido) return;
      pedido.dados = d && typeof d === "object" ? d : null;
      if (estado.vista && estado.chave === pessoa.chave) {
        pintar(estado);
        if (pedido.dados?.credito_reunido) estado.lugar.areaPe().replaceChildren(rodape(estado, pessoa));
      }
      if (pedido.dados && proximoPasso && familias && temFicha(pessoa)) sugerir(estado, pessoa, pedido.dados);
    }

    function trocar(estado, chave) {
      const pessoa = pessoaDe(estado, chave);
      if (!pessoa) return;
      if (estado.verLote) return estado.lugar.mostrar(estado, chave, { foco: ".rpVerLote" });
      if (pessoa.chave === estado.chave) return;
      const anterior = estado.vista;
      anterior.replaceWith(montarPessoa(estado, pessoa));
      estado.raiz.classList.add("rpTrocando");
      estado.lugar.areaPe().replaceChildren(rodape(estado, pessoa));
      estado.lugar.corpo().scrollTop = 0;
      for (const ficha of estado.topo?.querySelectorAll(".rpFicha") || []) {
        const atual = ficha.dataset.chave === estado.chave;
        ficha.setAttribute("aria-pressed", String(atual));
        if (atual) ficha.scrollIntoView({ block: "nearest", inline: "nearest" });
      }
    }

    function clique(estado, e) {
      const alvo = e.target.closest("button");
      if (!alvo || !estado.raiz.contains(alvo)) return;
      if (alvo.matches(".rpFicha, .rpOpcao")) trocar(estado, alvo.dataset.chave);
      else if (alvo.matches(".rpVerLote")) estado.lugar.mostrar(estado, estado.chave, { lote: true, foco: ".rpBusca, .rpOpcao" });
      else if (alvo.matches(".odCatAbre")) alternar(estado, alvo.closest(".odCat"));
      else if (alvo.matches("[data-filtro]")) filtrarFontes(estado, alvo.closest(".odCat").dataset.categoria, { filtro: alvo.dataset.filtro });
      else if (alvo.matches("[data-lista]")) verTodos(estado, pessoaDe(estado, estado.chave), alvo.dataset.lista);
      else if (alvo.matches("[data-fontes-de]")) {
        estado.todas.add(estado.chave + alvo.dataset.fontesDe);
        const lista = alvo.closest(".odCat").querySelector(".rpFontes");
        pintar(estado);
        lista.querySelectorAll(".rpFonte")[FONTES_A_VISTA]?.focus({ preventScroll: true });
      } else if (alvo.matches(".rpItem")) {
        const pessoa = pessoaDe(estado, estado.chave), { categoria } = alvo.closest(".odCat").dataset;
        const item = itensDe(categoria, pessoa, estado.detalhes.get(pessoa.chave)?.dados)[Number(alvo.dataset.indice)];
        if (categoria === "processos") return abrirProcessos(estado, pessoa, alvo, item?.processo);
        tocarItem(estado, pessoa, item,
          `.odCat[data-categoria="${categoria}"] .rpItem[data-indice="${alvo.dataset.indice}"]`);
      } else if (alvo.matches("[data-fonte]")) tocar(estado, pessoaDe(estado, estado.chave), alvo.dataset.fonte, alvo);
    }

    function filtrar(estado, topo = estado.topo) {
      const aviso = topo?.querySelector(".rpNenhuma");
      if (!aviso) return;
      const busca = normalizar(estado.busca), documento = busca.replace(/[^a-z0-9]/g, "");
      let achou = 0;
      for (const opcao of topo.querySelectorAll(".rpOpcao")) {
        const { nome = "", doc = "" } = opcao.dataset;
        const casa = !busca || nome.includes(busca) || (documento.length >= 3 && /\d/.test(documento) && doc.includes(documento));
        opcao.closest("li").hidden = !casa;
        achou += casa;
      }
      aviso.hidden = achou > 0;
    }

    function alternar(estado, secao) {
      if (aoLado(estado)) {
        estado.escolhidas.set(estado.chave, secao.dataset.categoria);
        return pintar(estado);
      }
      const abertas = abertasDe(estado, pessoaDe(estado, estado.chave)), { categoria } = secao.dataset;
      const abrir = !abertas.has(categoria);
      abertas[abrir ? "add" : "delete"](categoria);
      categoriasEstudio.abrir(secao, abrir);
      if (!abrir) return;
      if (categoria === "credito") creditoEstudio.animar(secao.querySelector("[data-leitura-categoria]"));
      // A linha aberta perto do fim sobe o bastante para mostrar o que abriu.
      const corpo = secao.querySelector(".odCatCorpo");
      const mostrar = () => secao.scrollIntoView({ block: secao.offsetHeight > estado.lugar.corpo().clientHeight ? "start" : "nearest",
        behavior: movimento.matches ? "auto" : "smooth" });
      if (movimento.matches) mostrar();
      else corpo.addEventListener("transitionend", e => { if (e.target === corpo && abertas.has(categoria)) mostrar(); }, { once: true });
    }

    function abrirProcessos(estado, pessoa, origem, inicial) {
      const caminho = "/consultas/lote/" + estado.id + "/pessoa/" + pessoa.chave + "/processos";
      const rotulos = lados(pessoa);
      const lembrar = { rolagem: estado.lugar.corpo().scrollTop, foco: inicial
        ? `.odCat[data-categoria="processos"] .rpItem[data-indice="${origem.dataset.indice}"]` : '[data-lista="processos"]' };
      window.processoGaveta.abrirLista({
        titulo: "Processos", tipo: pessoa.pj ? "PJ" : "PF", nomes: { re: rotulos.cobrada, autora: rotulos.autora },
        origem, inicial, pessoa: { id: pessoa.pessoa_id, nome: pessoa.nome, documento: pessoa.documento,
          resultadoId: pessoa.assuntos.find(a => a.chave === "processos")?.fontes.find(f => f.resultado_id)?.resultado_id },
        caso: estado.casoId ? { id: estado.casoId } : undefined, voltar: () => estado.lugar.mostrar(estado, pessoa.chave, lembrar),
        buscar: (pedido, sinal) => api(caminho, pedido, "POST", sinal),
        logo(item) {
          const marca = elemento("span", "odLogo");
          marca.dataset.logo = fonteDe(pessoa, item.fonte)?.logo || "";
          EstudioTela.logoOrgao(marca, categoriasEstudio.icone("processos"));
          return marca.outerHTML;
        },
        verConsulta: (url, botao, voltar, item) => tocar(estado, pessoa, item.fonte, botao, {
          voltar, achado: { onde: item.vara, ref: item.numero, quando: item.distribuido_em },
        }),
        tarefa: valores => window.tarefaEstudio({ ...valores, ligados: temFicha(pessoa) ? [{ tipo: "pessoa", id: pessoa.pessoa_id }] : [] }),
      });
    }

    const ITENS_POR_VEZ = 60;
    function verTodos(estado, pessoa, chave, lembrar = {}) {
      if (chave === "processos") return abrirProcessos(estado, pessoa, estado.raiz.querySelector('[data-lista="processos"]'));
      const d = estado.detalhes.get(pessoa.chave)?.dados;
      const itens = itensDe(chave, pessoa, d).map((x, i) => ({ ...x, i, texto: normalizar([x.titulo, x.apoio, x.busca].join(" ")) }));
      const [um, muitos] = nomeDosItens(chave, pessoa, d);
      const contagem = new Map();
      for (const f of itens.flatMap(x => x.filtros)) contagem.set(f, (contagem.get(f) || 0) + 1);
      const principais = ["Com Restrição", "Em Comum"];
      const nomes = [
        ...principais.filter(f => contagem.has(f) && contagem.get(f) < itens.length).map(f => [f, contagem.get(f)]),
        ...[...contagem].filter(([f, n]) => !principais.includes(f) && n < itens.length).sort(([, a], [, b]) => b - a),
      ].slice(0, 7);
      const vista = { busca: "", filtro: "Tudo", limite: ITENS_POR_VEZ, ...lembrar.vista };
      const valores = () => {
        const busca = normalizar(vista.busca);
        const achou = itens.filter(x => (vista.filtro === "Tudo" || x.filtros.includes(vista.filtro)) && (!busca || x.texto.includes(busca)));
        const visiveis = achou.slice(0, vista.limite), resto = achou.length - visiveis.length;
        return { itens: visiveis.map(x => ({ ...x, id: String(x.i), indice: x.i, parado: !fonteDe(pessoa, x.fonte) })), vazia: !achou.length,
          filtros: nomes.length ? [["Tudo", itens.length], ...nomes].map(([nome, n]) => ({ nome, n: numero(n), atual: nome === vista.filtro })) : [],
          resto: resto ? "Mostrar Mais " + numero(Math.min(resto, ITENS_POR_VEZ)) : "",
          contagem: achou.length === itens.length ? plural(itens.length, um, muitos) : numero(achou.length) + " de " + plural(itens.length, um, muitos) };
      };
      const tela = EstudioTela.montar("resultado:itens", valores(), EstudioTela.Resultado);
      const mudar = novo => {
        Object.assign(vista, novo);
        tela.recebe(valores());
      };
      tela.el.querySelector(".rpBusca").value = vista.busca;
      tela.el.addEventListener("input", e => mudar({ busca: e.target.value, limite: ITENS_POR_VEZ }));
      tela.el.addEventListener("click", e => {
        const alvo = e.target.closest("button");
        if (alvo?.dataset.filtro) mudar({ filtro: alvo.dataset.filtro, limite: ITENS_POR_VEZ });
        else if (alvo?.matches("[data-mais-itens]")) mudar({ limite: vista.limite + ITENS_POR_VEZ });
        else if (alvo?.matches(".rpItem")) {
          const rolagem = gaveta.el.querySelector(".corpo").scrollTop;
          tocarItem(estado, pessoa, itens[Number(alvo.dataset.indice)], null, () => verTodos(estado, pessoa, chave, { vista, rolagem, foco: alvo.dataset.indice, volta }));
        }
      });
      const volta = lembrar.volta || { rolagem: gaveta.el.querySelector(".corpo")?.scrollTop || 0, foco: `[data-lista="${chave}"]` };
      gaveta.abrir({ titulo: plural(itens.length, um, muitos), apoio: categoriasEstudio.titulo(chave) + " de " + identidade(pessoa).curto, selo: "lista",
        corpo: tela.el, pe: null, voltar: () => estado.lugar.mostrar(estado, pessoa.chave, volta) });
      if (lembrar.rolagem) gaveta.el.querySelector(".corpo").scrollTop = lembrar.rolagem;
      if (lembrar.foco) tela.el.querySelector(`.rpItem[data-indice="${lembrar.foco}"]`)?.focus({ preventScroll: true });
    }

    function parar(estado) {
      if (!estado) return;
      clearTimeout(estado.timer);
      estado.leitura?.abort();
      estado.leitura = null;
    }

    function acompanhar(estado) {
      parar(estado);
      const vivo = () => estado.lugar.aberto(estado) && estado.raiz.isConnected;
      if (!lerStatus || !vivo() || !estado.dados.pessoas.some(p =>
        p.assuntos.some(g => g.fontes.some(f => f.estado === "Em Andamento")))) return;
      estado.timer = setTimeout(async () => {
        if (!vivo()) return;
        if (document.hidden) return acompanhar(estado);
        const leitura = estado.leitura = new AbortController();
        const sinal = AbortSignal.any([leitura.signal, AbortSignal.timeout(8000)]);
        try {
          const status = await lerStatus(estado.id, sinal);
          estado.falhas = 0;
          const fontes = status?.rede?.alvos;
          if (!vivo() || estado.leitura !== leitura || !fontes?.length) return;
          const revisao = JSON.stringify(fontes.map(a => a.fontes?.map(f => [f.chave, f.estado, f.desfecho, f.veredito, f.em])));
          if (revisao === estado.revisao) return;
          const atual = await api("/consultas/lote/" + estado.id + "/resultado");
          if (!vivo() || estado.leitura !== leitura || !valido(atual, estado.id)) return;
          const antes = pessoaDe(estado, estado.chave);
          const depois = atual.pessoas.find(p => p.chave === estado.chave);
          if (!depois) return;
          const pendentes = new Set(antes.assuntos.flatMap(a => a.fontes).filter(f => f.estado === "Em Andamento").map(f => f.chave));
          const novas = new Set(depois.assuntos.flatMap(a => a.fontes).filter(f => f.estado !== "Em Andamento"
            && pendentes.has(f.chave)).map(f => f.chave));
          // A rede pode ficar pronta um instante antes de o documento ser gravado.
          const emCurso = new Set(fontes.flatMap(a => a.fontes || []).filter(f =>
            ["aguardando_retorno", "em_emissao", "pendente", "processando"].includes(f.estado)).map(f => f.chave));
          const pendenciaNova = atual.pessoas.some(p => p.assuntos.some(a => a.fontes.some(f =>
            f.estado === "Em Andamento" && !emCurso.has(f.chave.split(":")[0]))));
          if (!pendenciaNova) estado.revisao = revisao;
          if (JSON.stringify(atual) === JSON.stringify(estado.dados)) return;
          // O detalhe novo chega junto: contar com o antigo poderia dizer "Nenhum" para o que acabou de chegar.
          const detalhe = estado.vista ? await api("/consultas/lote/" + estado.id + "/pessoa/" + estado.chave).catch(() => null) : null;
          if (!vivo() || estado.leitura !== leitura || pessoaDe(estado, estado.chave) !== antes) return;
          estado.dados = atual;
          estado.detalhes.clear();
          if (estado.vista) {
            estado.detalhes.set(depois.chave, { dados: detalhe && typeof detalhe === "object" ? detalhe : null });
            pintar(estado, novas);
          }
          if (estado.topo) {
            const foco = estado.topo.contains(document.activeElement) && document.activeElement;
            const rolagem = estado.topo.querySelector(".rpTroca")?.scrollLeft;
            const topo = montarTopo(estado);
            estado.topo.replaceWith(topo);
            estado.topo = topo;
            if (rolagem) topo.querySelector(".rpTroca").scrollLeft = rolagem;
            if (foco?.matches(".rpBusca")) topo.querySelector(".rpBusca")?.focus({ preventScroll: true });
            else if (foco?.dataset.chave) topo.querySelector('[data-chave="' + CSS.escape(foco.dataset.chave) + '"]')?.focus({ preventScroll: true });
          }
          const titulo = estado.lugar.titulo();
          titulo.textContent = atual.lote.manchete;
          titulo.removeAttribute("aria-label");
          estado.lugar.apoio(atual.lote.apoio);
          const pe = estado.lugar.areaPe();
          const menu = pe.querySelector(".odAcoes")?.open;
          const foco = pe.contains(document.activeElement) && document.activeElement;
          pe.replaceChildren(rodape(estado, estado.verLote ? null : depois));
          if (menu) pe.querySelector(".odAcoes").open = true;
          if (foco) [...pe.querySelectorAll("button, a")].find(el => el.textContent === foco.textContent)?.focus({ preventScroll: true });
        } catch (erro) {
          // A última resposta confirmada continua visível. Recusa do servidor (404, 419) não se repete
          // para sempre: depois de três seguidas, a gaveta para de acompanhar. Rede lenta não conta.
          if (!["AbortError", "TimeoutError"].includes(erro?.name)) estado.falhas = (estado.falhas || 0) + 1;
        }
        finally { if (estado.leitura === leitura && vivo() && (estado.falhas || 0) < 3) acompanhar(estado); }
      }, Date.now() - estado.desde >= 120000 ? 5000 : 1500);
    }

    // Quem decide entre a tela da família e a folha da fonte é abrirFonte. Sem ele, a folha.
    // Uma fonte fora da lista (a Busca Nacional, que responde por tribunal) só tem a tela da família.
    function tocar(estado, pessoa, chave, origem, { achado, foco, voltar, naFonte } = {}) {
      const fonte = fonteDe(pessoa, chave);
      if (!fonte && !abrirFonte) return;
      const lembrar = { rolagem: gaveta.el.querySelector(".corpo")?.scrollTop || 0, foco: foco || (origem ? `.rpFonte[data-fonte="${CSS.escape(chave)}"]` : null) };
      voltar ||= () => estado.lugar.mostrar(estado, pessoa.chave, lembrar);
      const info = { naFonte, id: estado.id, pessoa: pessoa.chave, fonte: chave, unicaPessoa: estado.dados.pessoas.length === 1, voltar,
        pj: !!pessoa.pj, pessoaId: temFicha(pessoa) ? pessoa.pessoa_id : undefined, casoId: estado.casoId, fichaNaGaveta: fichaDe(estado, pessoa),
        folha: fonte ? (outro = voltar) => folha(estado, fonte, pessoa, outro, achado) : null };
      if (abrirFonte) abrirFonte(info);
      else info.folha();
    }
    const tocarItem = (estado, pessoa, item, foco, voltar) => item && tocar(estado, pessoa, item.fonte, null, { achado: item.achado, foco, voltar });

    function folha(estado, fonte, pessoa, voltar, achado) {
      const campos = [
        achado?.onde && { icone: "pin", rotulo: "Onde", valor: achado.onde },
        achado?.ref && { icone: "doc", rotulo: "Referência", valor: achado.ref },
        achado?.quando && { icone: "clock", rotulo: "Quando", valor: dia(achado.quando) },
        fonte.data && { icone: "clock", rotulo: "Consultado em", valor: dia(fonte.data) },
        ...(fonte.linhas || []).map(l => ({ icone: simbolos[l.icone] || "doc", rotulo: l.rotulo, valor: l.valor }))].filter(Boolean);
      const tela = EstudioTela.montar("resultado:fonte", { f: fonte, selo: seloDaFonte(fonte.estado), campos,
        itens: Array.isArray(fonte.itens) && !fonte.sancao ? fonte.itens : [] }, EstudioTela.Resultado);
      const acoes = elemento("div", "rp rpAcoesFolha");
      const caminho = caminhoPdf(fonte.comprovante_url);
      if (caminho) {
        const pdf = link("Abrir Comprovante em PDF", caminho, "odBotao grande");
        pdf.target = "_blank";
        pdf.rel = "noopener";
        acoes.append(pdf);
      }
      if (temFicha(pessoa)) acoes.append(linkFicha(estado, pessoa));
      const retorno = elemento("button", "rpRetorno", "Voltar para " + (palavras(pessoa.nome)[0] || "o Resultado"));
      retorno.prepend(icone("back"));
      retorno.onclick = voltar;
      tela.el.prepend(retorno);
      gaveta.abrir({ titulo: fonte.nome || "Fonte Consultada", apoio: nomeDe(pessoa), selo: "certidoes", corpo: tela.el,
        pe: acoes.childElementCount ? acoes : null, voltar });
    }

    // O PDF vem por fetch e sai como download, sem trocar a página: a gaveta continua aberta.
    // Lote grande é montado na fila (202) e erro ou limite de pedidos (429) vira aviso.
    const sobrecarga = "Muitos pedidos seguidos. Aguarde um minuto e tente novamente.";
    function baixavel(a, { inicio, falha, nome, zip = false }) {
      a.addEventListener("click", async e => {
        if (e.button || e.ctrlKey || e.metaKey || e.shiftKey || e.altKey) return;
        e.preventDefault();
        if (a.getAttribute("aria-busy") === "true") return;
        a.setAttribute("aria-busy", "true");
        toast(inicio, { estado: "andamento", origem: a });
        try {
          const r = await fetch(a.href, { cache: "no-store", headers: { Accept: "application/json, application/pdf", "X-Requested-With": "XMLHttpRequest" } });
          if (r.status === 202) {
            const aviso = new DOMParser().parseFromString(await r.text(), "text/html").querySelector("[data-aviso-download]");
            toast(aviso?.textContent.trim() || "O PDF está sendo montado. Ele fica em Meus Arquivos em alguns minutos.", { origem: a });
            return;
          }
          if (r.status === 429) return toast(sobrecarga, { estado: "falhou", origem: a, tentar: () => a.click() });
          if (r.status === 400) {
            const corpo = await r.json().catch(() => null);
            return toast(typeof corpo?.message === "string" && corpo.message ? corpo.message : falha, { estado: "falhou", origem: a, tentar: () => a.click() });
          }
          const tipo = r.headers.get("Content-Type") || "";
          if (!r.ok || !(tipo.includes("application/pdf") || (zip && tipo.includes("application/zip")))) return toast(falha, { estado: "falhou", origem: a, tentar: () => a.click() });
          const salvar = Object.assign(document.createElement("a"), {
            href: URL.createObjectURL(await r.blob()),
            download: (r.headers.get("Content-Disposition") || "").match(/filename="([^"]+)"/)?.[1] || nome,
          });
          salvar.click();
          toast(zip ? "Arquivo Pronto" : "PDF Pronto", { origem: a });
          setTimeout(() => URL.revokeObjectURL(salvar.href), 1000);
        } catch {
          toast(falha, { estado: "falhou", origem: a, tentar: () => a.click() });
        } finally {
          a.removeAttribute("aria-busy");
        }
      });
      return a;
    }

    function rodape(estado, pessoa) {
      const caixa = elemento("div", "rp rpRodape");
      // Mais Ações é a peça comum: caixa no computador, folha no celular.
      const molde = document.createElement("template");
      molde.innerHTML = acoesEstudio.montar(pessoa ? nomeDe(pessoa) : "Consulta nº " + numero(estado.id), [
        !estado.lugar.pagina && { icone: "expandir", titulo: "Abrir em Tela Cheia", apoio: "Ver com mais espaço",
          href: "#resultado/" + estado.id + (pessoa?.chave.startsWith("p:") && estado.dados.pessoas.length > 1 ? "/" + pessoa.chave : "") },
        novaConsulta && pessoa && { icone: "busca", titulo: "Nova Consulta", apoio: "Escolher o que consultar agora", acao: "nova-do-resultado" },
        temFicha(pessoa) && { icone: "baixarFicha", titulo: "Gerar PDF da Ficha", apoio: "Arquivo para salvar ou enviar",
          href: "/app/investigacao/estudio/ficha/" + pessoa.pessoa_id + "/pdf" },
      ]);
      const mais = molde.content.firstElementChild;
      const nova = mais.querySelector('[data-act="nova-do-resultado"]'), pdf = mais.querySelector('a[href$="/pdf"]');
      if (nova) nova.onclick = () => novaConsulta(pessoa, fichaDe(estado, pessoa));
      if (pdf) baixavel(pdf, { inicio: "Gerando o PDF da ficha.", falha: "Não foi possível gerar o PDF da ficha. Tente novamente.", nome: "ficha.pdf" });

      const botoes = elemento("div", "rpBotoes");
      const escopo = pessoa ? [pessoa] : estado.dados.pessoas;
      const n = escopo.flatMap(p => p.assuntos.flatMap(a => a.fontes)).filter(f => caminhoPdf(f.comprovante_url)).length;
      const rotulo = plural(n, "Comprovante", "Comprovantes");
      const query = pessoa && estado.dados.pessoas.length > 1 ? "?pessoa=" + encodeURIComponent(pessoa.chave) : "";
      const reunido = pessoa && estado.detalhes.get(pessoa.chave)?.dados?.credito_reunido;
      const fontes = reunido && pessoa.assuntos.flatMap(a => a.fontes).filter(f => caminhoPdf(f.comprovante_url));
      const prova = fontes && (fontes.find(f => basesCreditoEstudio.score(f.chave)) || fontes.find(f => basesCreditoEstudio.base(f.chave)));
      if (prova) {
        const comprovante = link("Comprovante", prova.comprovante_url + "?preview=1", "odBotao grande");
        comprovante.target = "_blank";
        comprovante.rel = "noopener";
        botoes.append(comprovante);
      } else if (n > 0) botoes.append(baixavel(link(rotulo, "/app/consulta/lote/" + estado.id + "/baixar" + query, "odBotao grande", "download"), {
        inicio: "Preparando os comprovantes.", falha: "Não foi possível baixar os comprovantes. Tente novamente.",
        nome: "resultado_lote_" + estado.id + ".pdf", zip: true }));
      else {
        const sem = elemento("button", "odBotao grande", rotulo);
        sem.disabled = true;
        botoes.append(sem);
      }
      if (temFicha(pessoa)) botoes.append(linkFicha(estado, pessoa));
      botoes.append(mais);
      caixa.append(botoes);
      return caixa;
    }

    // Um próximo passo por pessoa, pedido uma vez por abertura do lote. O cartão fica dentro da
    // categoria de onde ele saiu e acompanha a pessoa nas trocas.
    function vaga(estado, pessoa) {
      let caixa = estado.sugestoes.get(pessoa.chave);
      if (!caixa) {
        caixa = elemento("div", "rpProximoConteudo");
        estado.sugestoes.set(pessoa.chave, caixa);
      }
      const familia = caixa.querySelector(".proximoPasso")?.dataset.origem;
      const categoria = ["matricula", "rural"].includes(familia) ? "bens" : familia;
      const secao = estado.vista.querySelector(`.odCat[data-categoria="${categoria}"]`);
      const dentro = caixa.querySelector("[data-credito-passo-card]") && secao?.querySelector("[data-credito-passo]");
      // O aviso fala da pessoa, não de uma categoria. Ele fica depois de todas.
      const geral = (familia === "avisar" || "noFim" in caixa.dataset) && estado.vista.querySelector(".rpProximo[data-geral]");
      const lugar = geral || dentro || secao?.querySelector(".rpProximo") || estado.vista.querySelector(".rpProximo");
      if (lugar && caixa.parentNode !== lugar) lugar.append(caixa);
      return caixa;
    }

    // Uma categoria aberta acima de outras: o cartão dentro dela desceria o que está na tela.
    function empurraLeitura(estado, card) {
      const familia = card.dataset.origem;
      const categoria = ["matricula", "rural"].includes(familia) ? "bens" : familia;
      const secao = estado.vista?.querySelector(`.odCat[data-aberta][data-categoria="${categoria}"]`);
      if (!secao) return false;
      const dentro = "creditoPassoCard" in card.dataset && secao.querySelector("[data-credito-passo]");
      if (dentro) return dentro.getBoundingClientRect().top < innerHeight;
      return !aoLado(estado) && !!secao.nextElementSibling && secao.getBoundingClientRect().bottom < innerHeight;
    }

    async function sugerir(estado, pessoa, detalhe) {
      const vivo = () => estado.lugar.aberto(estado);
      const doc = v => String(v || "").replace(/\W/g, "").toUpperCase();
      const caixa = estado.sugestoes.get(pessoa.chave);
      if (!vivo() || !caixa || caixa.dataset.pedida) return;
      caixa.dataset.pedida = "";
      try {
        await proximoPasso({
          resultados: resultadosDe(pessoa, detalhe, familias), motivo: detalhe.motivo, atual: vivo,
          colocar(card, tarde) {
            if (tarde && estado.chave === pessoa.chave && empurraLeitura(estado, card)) caixa.dataset.noFim = "";
            caixa.append(card);
          },
          async ficha(id = pessoa.pessoa_id) {
            if (id !== pessoa.pessoa_id) return;
            const ficha = await api("/ficha/" + id);
            if (ficha?.p?.id !== id || !ficha.p.documento) return;
            if (pessoa.documento && doc(ficha.p.documento) !== doc(pessoa.documento)) return;
            // O passo pedido daqui entra no caso de onde a consulta saiu, como no resultado do lote.
            return { ...ficha, p: { ...ficha.p, casoId: estado.casoId, fichaNaGaveta: fichaDe(estado, pessoa) } };
          },
          sair() { /* O resultado continua no lote. O Voltar da próxima tela o reabre. */ },
          voltar: () => estado.lugar.mostrar(estado, pessoa.chave),
        });
        if (vivo() && estado.chave === pessoa.chave && estado.vista) vaga(estado, pessoa);
      } catch { /* Sem o recorte confirmado, a pessoa fica sem sugestão. */ }
    }

    const sairDaPagina = () => {
      parar(naPagina);
      naPagina = null;
    };
    return { abrir, pagina, sairDaPagina };
  };
})();
