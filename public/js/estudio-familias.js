// Uma consulta dos últimos 30 dias não entra em Completar, na ficha nem na categoria.
const idadeConsulta = data => {
  const [, d, m, a] = data?.match(/(\d{2})\/(\d{2})\/(\d{4})/) || [];
  return a ? Date.now() - new Date(a, m - 1, d) : Infinity;
};
const consultaRecente = data => idadeConsulta(data) <= 30 * 86400000;
window.consultaRecenteEstudio = consultaRecente;
// Todas as fontes de uma categoria para a ficha. A gaveta e o número do botão leem daqui.
window.fontesDoAssunto = (() => {
  const siglas = "AC AL AM AP BA CE DF ES GO MA MG MS MT PA PB PE PI PR RJ RN RO RR RS SC SE SP TO".split(" ");
  // O Crédito Completo é um pacote, não uma fonte.
  const fora = new Set(["credito_completo"]);
  // Só o que se responde pelo documento da ficha. A que exige placa, telefone, e-mail, nome, CIB, CAR, inscrição
  // ou endereço do imóvel pesquisa outra coisa, não esta pessoa.
  // Área contaminada é risco de um endereço, não bem da pessoa: fica só no Catálogo.
  const daPessoa = f => f.chave !== "cetesb_areas_contaminadas"
    && (f.requisitos || []).every(campo => ["uf", "municipio"].includes(campo));
  const fechada = f => fontePausada(f.estado);
  // Sem `ufs` no catálogo, a chave diz o estado: certidao_tjsp, certidao_mpsp. O TRF6 só atende Minas. Nacional devolve null.
  function estados({ chave, ufs }) {
    if (ufs?.length) return ufs;
    if (chave.startsWith("certidao_trf6")) return ["MG"];
    if (chave.startsWith("jucesp_")) return ["SP"];
    const uf = chave.match(/^certidao_(?:tj|mp)([a-z]{2})(?:_|$)/)?.[1].toUpperCase();
    return siglas.includes(uf) ? [uf] : null;
  }
  // Os atalhos da ficha primeiro, depois as outras, e por último as que não dá para pedir agora.
  function todas(catalogo, assunto, atalhos = [], tipo) {
    const peso = f => (fechada(f) || f.estado === "restrita" ? 1000 : 0) + (atalhos.includes(f.chave) ? atalhos.indexOf(f.chave) : 500);
    return catalogo.filter(f => !fora.has(f.chave) && daPessoa(f) && (atalhos.includes(f.chave) || window.categoriasEstudio.daFonte(f.chave) === assunto))
      .sort((a, b) => peso(a) - peso(b));
  }
  const doEstado = uf => f => !estados(f) || (!!uf && estados(f).includes(uf));
  // O essencial de cada categoria: [chave, nome, órgão]. A Ficha e o Quadro do caso partem desta lista.
  function essenciais(tipo) {
    const pj = tipo === "PJ";
    const privada = pj ? [] : [["investigativa_cpf", "Contatos e Parentes", "Base Privada"]];
    return {
      identidade: [pj ? ["cadastro", "CNPJ e Sócios", "Receita Federal"] : ["cadastro_pf", "Situação do CPF", "Receita Federal"]],
      localizar: [["cadastro_quod", "Endereços e Telefones", "Quod"], ...privada],
      vinculos: [["participacao_societaria", "Participação em Empresas", "Receita Federal"], ...privada],
      bens: [
        ["pesquisa_previa_bens", "Imóveis por Estado", "Registro de Imóveis"],
        ["sigef_parcelas", "Parcelas Rurais", "INCRA"],
        ["inpi_marcas_titular", "Marcas Registradas", "INPI"],
      ],
      dividas: [
        ["pgfn_devedores", "Devedores da União", "PGFN"],
        ["cadin_nacional", "Pendências Federais", "CADIN Nacional"],
        ["protestos", "Protestos em Cartório", "Cenprot Nacional"],
      ],
      credito: [
        [pj ? "credito_score_pj" : "credito_score_pf", "Score e Negativações", "Boa Vista"],
        ...(pj ? [] : [["renda_presumida", "Renda Presumida", "Classe Econômica"]]),
      ],
      processos: [["busca_processual_nacional", "Busca Nacional", "Tribunais do Brasil"]],
      certidoes: [
        ["cnd_federal", "CND Federal", "Receita Federal e PGFN"],
        ["cndt", "CNDT", "Justiça do Trabalho"],
        ["mte_certidao_debitos", "Débitos Trabalhistas", "Ministério do Trabalho"],
        ["cnd_estadual", "CND Estadual", "Por Estado"],
        ["cnd_municipal", "CND Municipal", "Por Município"],
      ],
      integridade: [
        ["improbidade", "Improbidade", "CNJ"],
        ["ceis", "Inidôneos e Suspensos", "CEIS"],
        ["cnep", "Lei Anticorrupção", "CNEP"],
        ["tcu_contas_irregulares", "Contas Irregulares", "TCU"],
      ],
    };
  }
  // O pedido que abre a categoria inteira: marcado o essencial que falta, à vista todas as outras.
  // `faltam` e `fontes` são linhas do essencial. A do cartório e a sem região nascem desmarcadas.
  const pedido = (assunto, { faltam, fontes, regiao, semRegiao }) => ({
    assunto, atalhos: fontes.map(([chave]) => chave), fontes: faltam.map(([chave]) => chave),
    titulo: "Completar " + window.categoriasEstudio.titulo(assunto), simbolo: "brilho", uf: regiao?.uf, municipio: regiao?.municipio,
    desmarcadas: faltam.map(([chave]) => chave).filter(chave => chave === "pesquisa_previa_bens" || semRegiao[chave]),
    rotulos: Object.fromEntries(fontes.map(([chave, ...detalhes]) => [chave, detalhes])),
  });
  return { siglas, estados, fechada, daPessoa, todas, essenciais, pedido, listar: (catalogo, assunto, atalhos, tipo, uf) => todas(catalogo, assunto, atalhos, tipo).filter(doEstado(uf)) };
})();
"use strict";
// Nome e desenho de cada família. A regra chave → família é do servidor (FamiliaEstudio).
window.familiasEstudio = (() => {
  // O nome da família que também é categoria vem de categoriasEstudio.
  const { titulo: nome } = window.categoriasEstudio;
  const DEFINICOES = {
    localizar: { titulo: nome("localizar"), simbolo: "pin" },
    bens: { titulo: nome("bens"), simbolo: "home" },
    rural: { titulo: "Imóvel Rural", simbolo: "rural" },
    dividas: { titulo: nome("dividas"), simbolo: "wallet" },
    vinculos: { titulo: nome("vinculos"), simbolo: "rede" },
    processos: { titulo: nome("processos"), simbolo: "processo" },
    certidoes: { titulo: nome("certidoes"), simbolo: "certificate" },
    credito: { titulo: nome("credito"), simbolo: "report" },
    matricula: { titulo: "Matrícula do Imóvel", simbolo: "registro" },
    outras: { titulo: "Outras Consultas", simbolo: "doc" },
  };
  let mapa;
  function daFonte(chave) {
    if (!mapa) {
      try { mapa = JSON.parse(document.getElementById("consultasAssets").dataset.familias); } catch {}
      mapa ||= {};
    }
    return Object.hasOwn(mapa, chave) ? mapa[chave] : undefined;
  }
  const definicao = familia => DEFINICOES[familia] || DEFINICOES.outras;
  return { daFonte, definicao, ordem: Object.keys(DEFINICOES), titulo: familia => definicao(familia).titulo, simbolo: familia => definicao(familia).simbolo };
})();
const basesCreditoEstudio = (() => {
  const fontes = { boavista: "credito_score_pf", serasa: "serasa", quod: "quod_restritivo_acoes", protestos: "protestos" };
  const base = chave => /^credito_score_(pf|pj)$/.test(chave) ? "boavista"
    : Object.keys(fontes).find(k => fontes[k] === chave);
  const nomes = { boavista: "Boa Vista", serasa: "Serasa", quod: "Quod", protestos: "Protestos" };
  let marcas;
  function logo(chave, etiqueta = false) {
    if (!marcas) {
      try { marcas = JSON.parse(document.getElementById("consultasAssets").dataset.marcasCredito); } catch { marcas = {}; }
    }
    const marca = marcas[etiqueta && chave === "serasa" ? "serasa-nome" : fontes[chave] || chave];
    if (!marca?.logo) return "";
    return '<span class="odLogo"><img src="/' + marca.logo + '" alt="' + marca.nome + '"></span>';
  }
  return { fontes, base, nomes, logo, score: chave => /^(credito_score_(pf|pj)|serasa)$/.test(chave) };
})();

// As famílias só organizam o que a conta pode consultar. A oferta, o preço,
// os requisitos e a cobertura de cada chave continuam no catálogo.
window.estudioFamilias = function ({ api, request, resolverPessoas, contextoPedido, open, gaveta, icone, icon, esc, fmt, queryPeople, invalidar, novoCaso, objetivos, verResultado, precarregar }) {
  const nacional = "busca_processual_nacional", quod = "cadastro_quod";
  const socios = "participacao_societaria", privada = "investigativa_cpf", imoveis = "pesquisa_previa_bens";
  const empresa = [socios, "Participações Societárias", "Receita Federal"];
  const score = tipo => tipo === "PF" ? "credito_score_pf" : "credito_score_pj";
  const creditoDoCatalogo = catalogo => catalogo?.find(f => f.chave === "credito_completo");
  const completo = catalogo => creditoDoCatalogo(catalogo)?.estado === "disponivel";
  const bases = tipo => [[score(tipo), "Boa Vista", "Score e negativações"],
    ["serasa", "Serasa", "Dívidas, score e motivo"], ["quod_restritivo_acoes", "Quod", "Dívidas e cobranças"],
    ["protestos", "Protestos", "Cartórios do Brasil"]];
  const renda = ["renda_presumida", "Renda Presumida", "Estimativa de renda"];
  const { daFonte, definicao } = window.familiasEstudio;
  const { siglas, estados: estadosDaCertidao } = window.fontesDoAssunto;
  const familias = {
    localizar: {
      ...definicao("localizar"), rotulo: "Localizar", pergunta: "Que contatos procurar?",
      recomendada: quod, iniciais: [quod],
      opcoes: () => [
        [quod, "Endereços e Telefones", "Mostra o Mais Novo"],
        [privada, "E-mails e Parentes", "Base Privada, sem data"],
        [imoveis, "Endereços de Imóveis", "Matrículas por estado"],
      ],
    },
    bens: {
      ...definicao("bens"), rotulo: "Buscar Bens", pergunta: "Que bens procurar?",
      recomendada: imoveis, iniciais: [imoveis, socios],
      opcoes: () => [[imoveis, "Imóveis", "Matrículas por estado"], empresa, ["historico_veicular", "Veículos", "Histórico de veículos"]],
    },
    rural: {
      ...definicao("rural"), rotulo: "Ver Imóvel Rural", pergunta: "Como achar o imóvel?",
      iniciais: ["sigef_parcelas"],
      opcoes: ({ tipo, sexo, parcela }) => parcela
        ? [["sigef_detalhes_parcela", "Detalhes da Parcela", "Registro no SIGEF"]]
        : [
          ["sigef_parcelas", tipo === "PJ" ? "Pelo CNPJ da Empresa" :
            sexo === "F" ? "Pelo CPF da Dona" : sexo === "M" ? "Pelo CPF do Dono" : "Pelo CPF do Titular",
            "Parcelas do SIGEF"],
          ["car_imovel", "CAR", "Cadastro ambiental"],
          ["car_demonstrativo", "Demonstrativo do CAR", "Reserva e sobreposições"],
          ["sncr_ccir", "CCIR", "Certificado do INCRA"],
          ["cafir_imovel", "CIB", "Dados do imóvel no CAFIR"],
        ],
    },
    dividas: {
      ...definicao("dividas"), rotulo: "Ver Dívidas", pergunta: "Onde procurar dívidas?",
      iniciais: ["protestos", "pgfn_devedores", "pge_sp_divida_ativa"],
      opcoes: ({ uf, manual }) => [
        ["protestos", "Protestos em Cartório", "CENPROT"],
        ["pgfn_devedores", "Dívida Ativa da União", "PGFN"],
        ...(manual || uf === "SP" ? [["pge_sp_divida_ativa", "Dívida Ativa de SP", "PGE de São Paulo"]] : []),
      ],
    },
    vinculos: {
      ...definicao("vinculos"), rotulo: "Ver Vínculos", pergunta: "Que vínculos procurar?",
      recomendada: socios, iniciais: [socios, privada, "cadastro"],
      opcoes: () => [empresa, ["cadastro", "Sócios da Empresa", "Quadro societário"],
        [privada, "Parentes e Contatos", "Base Privada"], ["vinculos_societarios", "Vínculos Societários", "Cargos e datas"]],
    },
    processos: {
      ...definicao("processos"), rotulo: "Ver Processos", pergunta: "Onde procurar?",
      recomendada: nacional, iniciais: [nacional],
      opcoes: ({ catalogo, uf, manual }) => [
        [nacional, "Busca Nacional", "Brasil Todo de Uma Vez"],
        ...catalogo.filter(f => f.graus && (manual || (uf && f.ufs?.includes(uf)))).map(f => {
          const sigla = f.nome.match(/^(TJ[A-Z]{2,3}|TR[FT]\s*\d+)\b/)?.[1];
          const grau = f.graus.length === 1 ? f.graus[0] + "º Grau" : "";
          return [f.chave, sigla && grau ? sigla + " " + grau : f.nome, sigla && grau ? f.nome.split(":")[0] : f.esfera];
        }),
      ],
    },
    certidoes: {
      ...definicao("certidoes"), rotulo: "Emitir Certidões", pergunta: "Quais certidões emitir?",
      iniciais: ["cnd_federal", "cndt"],
      opcoes: ({ catalogo, uf, manual, todas }) => {
        // Aberta pela categoria: as nacionais sempre e as do estado escolhido. As de município e estado esperam o estado.
        if (todas) {
          const regiao = f => /^cnd_(estadual(_propria)?|municipal)$/.test(f.chave) ? f.ufs || [uf] : estadosDaCertidao(f);
          const outras = catalogo.filter(f => (f.categoria === "judicial" || /^cnd_(estadual(_propria)?|municipal)$/.test(f.chave)) &&
            (!regiao(f) || (uf && regiao(f).includes(uf)))).sort((a, b) => Number(!regiao(a)) - Number(!regiao(b)));
          return [["cnd_federal", "Federal", "Receita Federal e PGFN"], ["cndt", "Trabalhista", "CNDT"], ...outras.map(f => [f.chave, f.nome, f.esfera])];
        }
        const locais = manual || uf ? catalogo.filter(f =>
          (manual && (f.categoria === "judicial" || /^certidao_(tj|trf)|^cnd_municipal$/.test(f.chave))) ||
          (f.categoria === "judicial" && f.ufs?.includes(uf)) ||
          (uf && !f.ufs && f.chave.startsWith("certidao_tj" + uf.toLowerCase())) ||
          (/^cnd_estadual(_propria)?$/.test(f.chave) && (manual || !f.ufs || f.ufs.includes(uf)))) : [];
        return [["cnd_federal", "Federal", "Receita Federal e PGFN"], ["cndt", "Trabalhista", "CNDT"],
          ...locais.map(f => [f.chave, f.nome, f.esfera])];
      },
    },
    credito: {
      ...definicao("credito"), rotulo: "Score de Crédito", pergunta: "O que consultar?",
      iniciais: ["credito_score_pf", "credito_score_pj"],
      opcoes: ({ tipo, catalogo }) => [[score(tipo), "Score de Crédito", tipo === "PF" ? "Pessoa física" : "Pessoa jurídica"], renda,
        ...(creditoDoCatalogo(catalogo)?.estado === "restrita" ? [["credito_completo", "Crédito Completo", "Dívidas e Score"]] : [])],
    },
  };
  // A mesma ordem e os mesmos nomes alimentam os atalhos de finalidade do Escolher.
  const motivos = [
    { nome: "Cobrança de Dívida", arte: "dividas", familias: ["localizar", "bens", "dividas", "credito"], opcionais: ["processos"] },
    { nome: "Localizar Parte de Processo", arte: "nome", familias: ["localizar", "processos"] },
    { nome: "Análise de Risco", arte: "certidoes", familias: ["certidoes", "processos", "dividas", "credito"] },
    { nome: "Outro", arte: "cpf", familias: [] },
  ];
  const fragmento = html => {
    const t = document.createElement("template");
    t.innerHTML = html;
    return t.content;
  };
  const ativo = el => el.isConnected && gaveta.el.open && !gaveta.el.classList.contains("sai");
  const documento = p => (p.documento.length === 11 ? "CPF " : "CNPJ ") + fmt(p.documento);
  const nome = p => p.nome && FichaMascaras.normalizarDocumento(p.nome) !== p.documento ? nomeEstudio(p.nome, p.documento || p.tipo_pessoa) : "";
  const avatar = p => identidadeEstudio.letras(nome(p), identidadeEstudio.tipo(null, p.documento));
  const texto = t => String(t || "").replace(/\s*(?:·|—)\s*/g, ", ");
  const pessoa = (p, escolhida = false) => `${avatar(p)}<span class="pessoaDados">
    ${escolhida ? '<span class="apoio">Para</span>' : ""}<b>${esc(nome(p) || documento(p))}</b>${nome(p) ? `<span class="apoio">${esc(documento(p))}</span>` : ""}</span>`;

  // Leituras da gaveta por pessoa, por 2 minutos. A promessa fica guardada,
  // então dois cliques seguidos dividem a mesma requisição. Um envio e toda
  // invalidação do Estúdio (fim de lote, aba oculta, gravação) descartam tudo.
  const VALIDADE = 120000;
  const guardadas = new Map();
  let revisao;
  function esquecer() {
    guardadas.clear();
  }
  function daPessoa(id, leitura, ler) {
    if (api.revisao?.() !== revisao) {
      guardadas.clear();
      revisao = api.revisao?.();
    }
    const chave = Number(id) + " " + leitura;
    let item = guardadas.get(chave);
    if (!item || item.ate <= Date.now()) {
      item = { ate: Date.now() + VALIDADE, promessa: ler() };
      guardadas.set(chave, item);
      // Uma falha não fica guardada. Tentar de Novo lê de novo.
      item.promessa.catch(() => { if (guardadas.get(chave) === item) guardadas.delete(chave); });
    }
    // Cada gaveta recebe a sua cópia.
    return item.promessa.then(valor => structuredClone(valor));
  }

  // A consulta que saiu da ficha na gaveta volta para ela, com a leitura nova.
  function voltarAFicha(ficha) {
    invalidar();
    document.dispatchEvent(new CustomEvent("estudio:ver-ficha", { detail: ficha }));
  }
  const retornoDaFicha = ({ fichaNaGaveta: ficha }) => ficha && (() => voltarAFicha(ficha));

  function buscar(chave, termo = "", destaque = null, { creditoCompleto = false } = {}) {
    const objetivo = creditoCompleto ? { ...familias.credito, titulo: "Crédito Completo", simbolo: "score", rotulo: "" } : familias[chave];
    const bloco = fragmento(`<div class="passo paraQuem">
      ${objetivo ? '<h3>Para quem é a consulta?</h3><p class="apoio">Escolha uma ficha ou digite um documento novo.</p>' : ""}
      <label class="buscarFicha">${icon("busca")}<input type="search" maxlength="100" autocomplete="off"
        aria-label="Nome, CPF ou CNPJ" id="findPerson" placeholder="Nome, CPF ou CNPJ"></label>
      <div id="pickList" aria-live="polite"></div>
      <div class="dpages"></div>
      <div class="novaFicha" hidden></div></div>`);
    const caixa = bloco.firstElementChild;
    const input = caixa.querySelector("input"), lista = caixa.querySelector("#pickList");
    const paginas = caixa.querySelector(".dpages"), nova = caixa.querySelector(".novaFicha");
    let versao = 0, timer;
    gaveta.abrir({
      tamanho: objetivo ? "largo" : "menor", titulo: objetivo?.titulo || "Pesquisar Fichas",
      apoio: objetivo?.rotulo, selo: objetivo?.simbolo || "busca", etapa: 0, corpo: bloco,
      pe: fragmento(objetivo ? '<button type="button" class="odBotao principal grande" disabled>Escolha a Pessoa</button>' :
        '<button type="button" class="odBotao grande" id="novoCaso">Novo Caso</button>'),
    });
    if (!objetivo) gaveta.el.querySelector("#novoCaso").onclick = () => {
      novoCaso(input.value, () => buscar(chave, input.value, destaque));
    };
    input.value = termo;
    if (innerWidth > 760) input.focus();
    function carregar(page = 1, atraso = 0) {
      clearTimeout(timer);
      const turno = ++versao, q = input.value.trim();
      const atual = () => turno === versao && ativo(caixa);
      const doc = q.toUpperCase().replace(/[.\s/-]/g, "");
      const valido = /^(?:\d{11}|[A-Z0-9]{12}\d{2})$/.test(doc) && FichaMascaras.documentoValido(doc);
      nova.hidden = true;
      // Ao digitar, a lista anterior fica apagada até a nova chegar.
      if (lista.querySelector("[data-pick-id]")) lista.inert = true;
      else lista.innerHTML = esqueletoEstudio.fichas();
      paginas.replaceChildren();
      timer = setTimeout(() => {
        if (!atual()) return;
        queryPeople({ q, modo: "seletor", page }, atual, ({ pessoas, sem_cpf: semCpf = [], paginas: total }) => {
          const foco = document.activeElement?.dataset.pickId;
          lista.inert = false;
          lista.replaceChildren();
          for (const p of pessoas) {
            const botao = document.createElement("button");
            botao.type = "button";
            botao.dataset.pickId = Number(p.id);
            botao.className = "linhaFicha";
            botao.innerHTML = pessoa(p) + icon("arrow");
            botao.onclick = () => {
              if (objetivo) escolher({ chave, p, q, destaque, creditoCompleto });
              else location.hash = "#perfil/" + Number(p.id);
            };
            lista.append(botao);
            if (foco === botao.dataset.pickId) botao.focus({ preventScroll: true });
          }
          for (const f of semCpf) {
            const botao = document.createElement("button");
            botao.type = "button";
            botao.className = "linhaFicha semCpf";
            botao.innerHTML = `${identidadeEstudio.letras(f.valor, "PF")}<span class="pessoaDados"><b>${esc(nomeEstudio(f.valor))}</b>
              <span class="apoio">Informar CPF para consultar</span></span>${window.seloResultado({ estado: "at", texto: "Sem CPF" })}${icon("arrow")}`;
            botao.onclick = () => window.EstudioAlvos.abrirFichaNome(f, {
              origem: botao, voltar: () => buscar(chave, q, destaque, { creditoCompleto }),
              ...(objetivo && { aoConfirmar({ id, documento, nome }) {
                invalidar();
                escolher({ chave, p: { id, documento, nome }, q, destaque, creditoCompleto });
              } }),
            });
            lista.append(botao);
          }
          paginas.innerHTML = paginacaoEstudio(page, total);
          if (!pessoas.length && !semCpf.length) lista.textContent = "Nenhuma ficha encontrada.";
          const usar = valido && !pessoas.some(p => p.documento === doc);
          if (!objetivo && (!q || (pessoas.length && !usar))) return;
          nova.hidden = false;
          nova.replaceChildren();
          const adicionar = document.createElement("button");
          adicionar.type = "button";
          adicionar.className = "linhaFicha adicionarAlvo";
          const invalido = !valido && [11, 14].includes(doc.length) && /\d/.test(doc);
          adicionar.innerHTML = `${icon("plus")}<span class="pessoaDados"><b>Adicionar Alvo</b>
            <span class="apoio">${invalido ? "Confira os dígitos do documento." :
              q ? "Abrir com o dado informado." : "Escolha o tipo ou cole o número."}</span></span>${icon("arrow")}`;
          adicionar.onclick = () => window.EstudioAlvos.abrir(objetivo ? {
            valor: q, usar: "Usar na Consulta", voltar() {
              invalidar();
              buscar(chave, q, destaque, { creditoCompleto });
            },
            aoUsar({ id, documento, nome, finalidade }) {
              invalidar();
              escolher({ chave, p: { id, documento, nome }, q, destaque, creditoCompleto, motivo: finalidade });
            },
          } : { valor: q });
          nova.append(adicionar);
        }, lista, !objetivo).finally(() => { if (atual()) lista.inert = false; });
      }, atraso);
    }
    input.oninput = () => carregar(1, 180);
    input.onkeydown = e => {
      if (e.key === "Escape" && !e.isComposing) {
        e.preventDefault();
        gaveta.fechar();
      }
    };
    paginas.addEventListener("paginar", e => carregar(e.detail));
    lista.onclick = e => { if (e.target.closest('[data-act="pickAgain"]')) carregar(); };
    carregar();
  }

  // A UF está no nó. A data em que aquele endereço foi visto está na aresta da raiz.
  // Um endereço por UF, o mais recente primeiro.
  function enderecos(rede) {
    if (!rede) return [];
    const vistos = new Map();
    for (const a of rede.arestas) {
      const id = a.de === rede.raiz ? a.para : a.para === rede.raiz ? a.de : null;
      if (id == null) continue;
      const data = a.visto_em?.replace(/^(\d\d)\/(\d\d)\/(\d{4}).*/, "$3-$2-$1") || "";
      if (!vistos.has(id) || data > vistos.get(id)) vistos.set(id, data);
    }
    const locais = rede.nos.filter(n => n.tipo_informacao === "localizacao" && n.uf && vistos.has(n.id));
    locais.sort((a, b) => vistos.get(b.id).localeCompare(vistos.get(a.id)));
    const porUf = new Map();
    for (const n of locais) if (!porUf.has(n.uf)) porUf.set(n.uf, { uf: n.uf, cidade: n.cidade });
    return [...porUf.values()];
  }
  const estados = rede => enderecos(rede).map(e => e.uf);

  // Na ficha, uma fonte pedida explicitamente também pode ser de outra UF.
  // Reutilize a lista da família sem o recorte do endereço mais recente.
  function familiaDaFonte(fonte, tipo, { historico = false } = {}) {
    if (!fonte) return;
    const familia = daFonte(fonte.chave);
    if (historico) return familias[familia] ? familia : undefined;
    // Uma consulta avulsa da ficha mantém o título e o preço daquela oferta.
    const info = { tipo, catalogo: [fonte], manual: true, parcela: fonte.chave === "sigef_detalhes_parcela" };
    if (familias[familia]?.opcoes(info).some(([chave]) => chave === fonte.chave)) return familia;
  }

  // Tela de família de uma fonte do catálogo. A Prévia e o pedido do catálogo leem daqui.
  const familiaDoCatalogo = daFonte;

  // Todas as famílias em que a fonte entra, a principal primeiro: a Base Privada é de Contatos e de Vínculos.
  function familiasDaFonte(chave, tipo) {
    const info = { tipo, catalogo: [{ chave }], manual: true };
    const todas = Object.keys(familias).filter(k => familias[k].opcoes(info).some(([c]) => c === chave));
    return [...new Set([familiaDoCatalogo(chave, tipo), ...todas].filter(Boolean))];
  }

  function consultarPessoa({ pessoaId, casoId, familia, fonte, fontes, uf, municipio, titulo, rotulos, resultado, nova, motivo, motivoCaso,
    listaFontes, origem, voltar, confirmarSugestao, completar, desmarcadas, simbolo, documento, nome, precoSugerido, campos, creditoCompleto = false, fichaNaGaveta, semMarcar, assunto, atalhos, lerEstado, naFonte }) {
    if (listaFontes) {
      return gaveta.abrir({ titulo, selo: "lista", etapa: 0, corpo: listaFontes, origem });
    }
    voltar ||= retornoDaFicha({ fichaNaGaveta });
    if (resultado) {
      const url = new URL(resultado, location.origin);
      const chave = fonte || url.searchParams.get("fonte") || "";
      const grupo = familia || familiaDaFonte({ chave });
      const def = familias[grupo];
      return verResultado({
        pessoaId, casoId, fichaNaGaveta, url, voltar, familia: grupo, fixa: true, simbolo: def?.simbolo || "doc", fonte: chave || undefined,
        titulo: def?.titulo || titulo || "Resultado da Consulta", nacional: chave === nacional, naFonte,
      });
    }
    return escolher({
      // Sem ficha, o documento basta: a consulta cria a ficha.
      p: { id: pessoaId, casoId, documento, nome, fichaNaGaveta }, chave: familia, fixa: true, uf: uf || campos?.uf, municipio, campos, titulo, rotulos, voltar, nova, motivo, motivoCaso, creditoCompleto, recorte: !!fontes && !creditoCompleto && !assunto, assunto, atalhos,
      pedidas: new Set(fontes || (fonte ? [fonte] : [])), confirmarSugestao, completar, desmarcadas, simbolo, precoSugerido, origem, semMarcar, lerEstado,
    });
  }

  function cartoesMotivo(artes, atual) {
    const curtos = { dividas: "Dívidas", credito: "Crédito" };
    const lista = new Intl.ListFormat("pt-BR");
    return `<div class="motivos${atual ? " compactos" : ""}" role="group" aria-label="Motivo da investigação">
      ${motivos.map((m, i) => {
        const resumo = lista.format(m.familias.map(k => curtos[k] || familias[k].titulo)) || "Você escolhe as famílias";
        return `<button type="button" class="odPilula" data-motivo="${i}" aria-pressed="${m === atual}">
          ${artes[m.arte]}<b>${esc(m.nome)}</b>
          ${atual ? "" : `<span class="apoio">${esc(resumo)}</span><span class="ck" aria-hidden="true"></span>`}
        </button>`;
      }).join("")}</div>`;
  }

  function escolherMotivo(p, artes, motivo, motivoCaso) {
    const abrir = () => escolher({ p, fixa: true, pacote: motivo, artes, motivoCaso });
    if (motivo.familias.length) return abrir();
    mostrarObjetivos(p, { motivo, artes, abrir }, motivoCaso);
  }

  function ligarMotivos(bloco, p, artes) {
    bloco.querySelector(".motivos").onclick = e => {
      const botao = e.target.closest("[data-motivo]");
      if (botao && botao.ariaPressed !== "true") escolherMotivo(p, artes, motivos[botao.dataset.motivo]);
    };
  }

  function mostrarMotivos(p, artes) {
    const bloco = fragmento(`<div class="passo motivoPrimeiro">
      <h3>Para que é esta investigação?</h3>
      <p class="apoio">O motivo monta o pacote. Você ajusta antes de pagar.</p>
      ${cartoesMotivo(artes)}</div>`);
    ligarMotivos(bloco, p, artes);
    gaveta.abrir({
      titulo: "Nova Consulta", apoio: "Para " + (nome(p) || documento(p)), selo: "identidade", etapa: 0, corpo: bloco,
      voltar: retornoDaFicha(p),
      pe: rodapePrecoEstudio({
        principal: Object.assign(document.createElement("button"), { type: "button", disabled: true, textContent: "Escolha o Motivo" }),
      }),
    });
  }

  function mostrarObjetivos(p, outro, motivoCaso) {
    const bloco = fragmento(`<div class="passo${outro ? " motivoPrimeiro" : ""}">
      ${outro ? cartoesMotivo(outro.artes, outro.motivo) : ""}
      <div class="pessoaEscolhida">${pessoa(p, true)}</div>
      <h3>O que você quer fazer?</h3>
      <div class="objetivos">${objetivos.map(g => `<button type="button" class="linhaFicha" data-goal="${g.key}">
        ${icon(g.icon)}<span class="pessoaDados"><b>${esc(g.nome)}</b><span class="apoio">${esc(g.hint)}</span></span>${icon("arrow")}
      </button>`).join("")}</div></div>`);
    bloco.querySelector(".objetivos").onclick = e => {
      const botao = e.target.closest("[data-goal]");
      if (botao) consultarPessoa({
        pessoaId: p.id, casoId: p.casoId, fichaNaGaveta: p.fichaNaGaveta, familia: botao.dataset.goal, motivoCaso,
        voltar: () => mostrarObjetivos(p, outro, motivoCaso),
      });
    };
    let pe;
    if (outro) {
      ligarMotivos(bloco, p, outro.artes);
      pe = fragmento('<button type="button" class="odBotao grande">Escolher Várias Famílias</button>');
      pe.firstElementChild.onclick = outro.abrir;
    }
    gaveta.abrir({ titulo: "Nova Consulta", selo: outro ? "identidade" : "busca",
      etapa: 0, corpo: bloco, pe, voltar: outro ? () => mostrarMotivos(p, outro.artes) : retornoDaFicha(p) });
  }

  function anteriores(historico, itens, fixa) {
    const salvas = new Map();
    const chaves = itens && new Set(itens.map(i => i.chave));
    for (const h of historico || []) {
      if ((fixa && h.estado !== "Consultado") || !h.detalhes_url || salvas.has(h.chave) || (chaves && !chaves.has(h.chave))) continue;
      const url = new URL(h.detalhes_url, location.origin);
      if (!/^\/app\/consulta\/lote\/\d+\/?$/.test(url.pathname)) continue;
      const data = h.consultado_em?.match(/\d{2}\/\d{2}\/\d{4}/)?.[0];
      salvas.set(h.chave, {
        url: url.pathname + url.search + url.hash, data,
        resultado: texto(h.resultado_rotulo || h.indicador?.label || h.estado),
      });
    }
    return salvas;
  }

  function sexoDaFicha(ficha) {
    const campo = ficha?.dados?.identidade?.find(c => c.label === "Sexo");
    const sexo = campo?.valor?.trim().toUpperCase();
    if (["F", "FEMININO"].includes(sexo)) return "F";
    if (["M", "MASCULINO"].includes(sexo)) return "M";
  }

  function consultadas(historico, tipo) {
    const salvas = anteriores(historico, null, true);
    const porFamilia = new Map();
    for (const [chave, salva] of salvas) {
      const familia = familiaDaFonte({ chave }, tipo, { historico: true });
      if (familia && !porFamilia.has(familia)) porFamilia.set(familia, salva);
    }
    return { salvas, porFamilia };
  }

  // A prévia só lê a ficha. O Escolher resolve de novo a oferta e o alvo antes de enviar.
  // Devolve a oferta assim que ela é confirmada. Com todos os dados, `cotando` traz o preço depois.
  async function prepararSugestao({ p, dados }, { familia, fonte, uf, tribunais, motivo }) {
    const tipo = p.documento.length === 11 ? "PF" : "PJ";
    let def = familias[familia];
    const [catalogo, perfil, resolucao] = await Promise.all([
      daPessoa(p.id, "catalogo", () => api("/catalogo/" + p.id + "?familias=1")),
      !uf && ["bens", "dividas"].includes(familia) && daPessoa(p.id, "locais", () => api("/perfil/" + p.id, { somente_locais: true })),
      daPessoa(p.id, "alvo " + (p.casoId || ""), () => resolverPessoas([p], { casoId: p.casoId })),
    ]);
    const alvo = resolucao.encontrados.find(a => a.documento === p.documento) || { documento: p.documento, tipo_pessoa: tipo };
    const ufs = estados(perfil?.rede);
    uf ||= ufs[0] || alvo.uf;
    const historico = dados?.historico;
    const creditoCompleto = familia === "credito" && completo(catalogo);
    if (creditoCompleto) def = { ...def, opcoes: () => [...bases(tipo), renda] };
    const info = { def, tipo, catalogo, historico, uf, ufs, p, alvo, fixa: true, creditoCompleto };
    const salvas = anteriores(historico, null, true);
    const disponiveis = itensDaFamilia(info).filter(f => f.disponivel);
    if (creditoCompleto && fonte && salvas.has(fonte)) return;
    const itens = disponiveis.filter(f => fonte ? f.chave === fonte : !salvas.has(f.chave) &&
      (tribunais ? f.graus && f.ufs?.includes(uf) : def.iniciais.includes(f.chave)));
    if (!itens.length) return;
    const selecionar = { pessoaId: p.id, casoId: p.casoId, fichaNaGaveta: p.fichaNaGaveta, familia, fontes: itens.map(f => f.chave), uf, motivo, creditoCompleto,
      titulo: fonte === "protestos" ? "Protestos" : tribunais ? "Tribunais de " + uf : undefined };
    const contexto = pedidoDaPessoa(info, itens);
    const complemento = {};
    for (const campo of new Set(contexto.itens.flatMap(f => f.campos[0]))) {
      const valor = campo === "uf" ? uf : alvo.dados_pf?.[campo] || alvo[campo];
      if (!valor) return { selecionar };
      complemento[campo] = valor;
    }
    const pedido = contexto.pedido(contexto.itens, motivo, [complemento]);
    async function cotar() {
      const orcamento = await request("/app/consulta/nova/fontes/calcular-custo", pedido);
      const total = Number(orcamento.custo_total_reais);
      if (orcamento.custo_total_reais == null || !Number.isFinite(total) || total < 0 || orcamento.preco_estimado ||
          orcamento.alvos_sem_fonte || orcamento.fontes_resumo?.some(f => f.aplicaveis < f.total)) return { selecionar };
      if (fonte === "protestos") selecionar.precoSugerido = total;
      if (!fonte && disponiveis.length === 1 && motivo && orcamento.saldo_suficiente !== false && !orcamento.cap_gratuito?.bloqueado) {
        selecionar.confirmarSugestao = (novo, valor) => valor === total && novo.finalidade_sensivel === motivo &&
          novo.fontes.length === 1 && novo.fontes[0] === pedido.fontes[0] &&
          JSON.stringify(novo.dados_pf) === JSON.stringify(pedido.dados_pf);
      }
      const eixo = Object.keys(orcamento.franquia_por_eixo || {}).find(k => orcamento.franquia_por_eixo[k] > 0);
      const cota = orcamento.cota || itens.find(f => f.cota && (!eixo || f.cota.eixo === eixo))?.cota;
      return { selecionar, total, cota, orcamento };
    }
    return { selecionar, cota: itens.find(f => f.cota && !f.cota.cheia)?.cota, cotando: cotar().catch(() => ({ selecionar })) };
  }

  async function escolher(entrada) {
    let { chave, p, q = "", destaque, descoberta, motivo, fixa, pedidas } = entrada;
    // Uma fonte pedida sem família já mostra a categoria provável. A lista confirma.
    const { assunto } = entrada;
    const provavel = !chave && !assunto && pedidas?.size === 1 ? familiaDaFonte({ chave: [...pedidas][0] }) : null;
    const inicial = familias[chave] || familias[provavel];
    // O motivo do caso já escolhe o pacote. Só a tela de motivos espera as ilustrações.
    const textoCaso = entrada.nova && entrada.motivoCaso?.replace(/\s+/g, " ");
    const pacote = entrada.pacote || (textoCaso ? motivos.find(m =>
      !m.nome.localeCompare(textoCaso, "pt-BR", { sensitivity: "base" })) || motivos.at(-1) : null);
    const { completar } = entrada;
    const lista = !!(chave || pedidas?.size || pacote || completar || assunto);
    // O selo da Nova Consulta é a ilustração, que ainda vai chegar. Sem ela, o lugar espera em barra.
    const simbolo = completar ? "brilho" : entrada.nova || pacote ? "" : entrada.simbolo || inicial?.simbolo || (lista ? "" : "busca");
    const voltar = entrada.voltar || (fixa ? () => mostrarObjetivos(p, null, entrada.motivoCaso) : () => buscar(chave, q, destaque));
    const espera = gaveta.esperar({ nome: "Ficha e Consultas", etapa: 0, voltar: entrada.voltar,
      leitura: entrada.creditoCompleto ? "escolhaCredito" : undefined,
      titulo: entrada.creditoCompleto ? "Crédito Completo" : completar ? "Completar Ficha" : inicial?.titulo || entrada.titulo || (entrada.nova || pacote || !lista ? "Nova Consulta" : undefined),
      // "Para" e o nome vêm com a ficha. Até lá, o lugar deles espera em barra.
      apoio: entrada.motivoCaso || entrada.nova || pacote ? null : inicial?.rotulo, origem: entrada.origem,
      selo: simbolo || (entrada.artes && "identidade") });
    // As cores do motivo valem desde o clique.
    if (entrada.nova || pacote || entrada.motivoCaso) espera.classList.add("motivoPrimeiro");
    try {
      // Ficha, catálogo, endereços e cadastro saem juntos. A prévia do cadastro
      // aceita só o id da ficha, e o documento vem da própria conta.
      const locais = p.id && (entrada.lerEstado || !pedidas?.size && (pacote || completar || ["processos", "dividas", "certidoes"].includes(chave)));
      const ler = (leitura, fn) => p.id ? daPessoa(p.id, leitura, fn) : fn();
      const assets = document.getElementById("consultasAssets").dataset;
      if (lista) precarregar?.();
      const [ficha, catalogo, perfil, resolucao, artes] = await Promise.all([
        p.id && daPessoa(p.id, "ficha", () => api("/ficha/" + p.id)),
        lista && ler(assunto ? "assunto" : "catalogo", () => api(p.id ? "/catalogo/" + p.id + "?familias=1" + (assunto ? "&fechadas=1" : "") :
          "/consultas?modo=familias&tipo_pessoa=" + (p.documento.length === 11 ? "PF" : "PJ"))),
        lista && locais && daPessoa(p.id, "locais", () => api("/perfil/" + p.id, { somente_locais: true })),
        lista && ler("alvo " + (p.casoId || ""), () => resolverPessoas([p], { casoId: p.casoId })),
        entrada.nova && window.carregarModuloEstudio(assets.ilustracoes).then(m => m.ilustracoes),
        lista && window.carregarModuloEstudio(assets.campos),
      ]);
      if (!ativo(espera)) return;
      p = { ...p, ...ficha?.p };
      if (entrada.nova) {
        if (!entrada.motivoCaso) return mostrarMotivos(p, artes);
        entrada = { ...entrada, pacote, artes };
      }
      if (!lista) return mostrarObjetivos(p, null, entrada.motivoCaso);
      const tipo = p.documento.length === 11 ? "PF" : "PJ";
      const alvo = resolucao.encontrados.find(a => a.documento === p.documento) || { documento: p.documento, tipo_pessoa: tipo };
      if (!nome(p) && alvo.nome) p.nome = alvo.nome;
      const ufs = estados(perfil?.rede);
      if (descoberta?.uf) ufs.unshift(descoberta.uf);
      const comuns = {
        ...entrada, tipo, p, alvo, catalogo, ufs: [...new Set(ufs)], uf: entrada.uf || ufs[0],
        historico: ficha?.dados?.historico,
        sexo: sexoDaFicha(ficha),
      };
      if (entrada.pacote) {
        await montarPacote(comuns, espera);
        return;
      }
      if (completar) return montarCompletar({ ...comuns, enderecos: enderecos(perfil?.rede) }, espera);
      const doAssunto = ({ uf }) => window.fontesDoAssunto.listar(catalogo, assunto, entrada.atalhos, tipo, uf).map(f => [f.chave, f.nome, f.esfera]);
      const fonte = !assunto && pedidas?.size === 1 && catalogo.find(f => pedidas.has(f.chave));
      chave ||= familiaDaFonte(fonte, tipo) || "avulsa";
      const creditoCompleto = chave === "credito" && completo(catalogo);
      const def = creditoCompleto ? {
        ...familias.credito, titulo: "Crédito Completo", simbolo: "score",
        iniciais: bases(tipo).map(([k]) => k), opcoes: info => {
          const principais = [...bases(tipo), renda];
          return [...principais, ...(assunto ? doAssunto(info).filter(([k]) => !principais.some(([c]) => c === k)) : [])];
        },
      } : familias[chave] || {
        titulo: entrada.titulo || texto(tituloEstudio(fonte?.nome)) || "Consulta Avulsa",
        rotulo: !assunto && pedidas.size === 1 ? texto(fonte?.esfera) : "", simbolo: entrada.simbolo || "doc",
        pergunta: "O que consultar?", iniciais: [], opcoes: assunto ? doAssunto : () => [],
      };
      const info = {
        ...comuns, chave, def, creditoCompleto, voltar, motivo, descoberta, manual: chave === "processos" && !!pedidas?.size,
        todas: assunto ? chave === "avulsa" && window.fontesDoAssunto.todas(catalogo, assunto, entrada.atalhos, tipo).some(f => estadosDaCertidao(f))
          : chave === "certidoes" && !!entrada.fixa && !pedidas?.size,
        regiao: { uf: entrada.uf, municipio: entrada.municipio },
        destaque: typeof destaque === "function" ? destaque(tipo) : destaque,
      };
      // Só a busca por detentor vale para toda a ficha. O histórico por fonte
      // não distingue códigos de imóveis nem parcelas do mesmo titular.
      if (entrada.campos) info.historico = [];
      else if (chave === "rural") info.historico = info.historico?.filter(h => h.chave === "sigef_parcelas");
      await montar(info, espera);
    } catch (erro) {
      gaveta.falhar(espera, erro.message, () => escolher(entrada));
    }
  }

  function itensDaFamilia(info) {
    const { def, catalogo, tipo, historico, uf, pedidas, rotulos } = info;
    const porChave = new Map(catalogo.map(f => [f.chave, f]));
    const itens = [];
    const opcoes = new Map(def.opcoes(info).map(([chave, ...dados]) => [chave, dados]));
    // Cada atalho conserva a seleção explícita, inclusive no histórico e depois da sexta opção.
    const chaves = new Set(info.assunto ? [...opcoes.keys(), ...(pedidas || [])] : [...(pedidas || []), ...opcoes.keys()]);
    for (const chave of chaves) {
      const pedida = pedidas?.has(chave);
      if (info.recorte && !pedida) continue;
      const f = porChave.get(chave);
      const disponivel = f && (!f.tipos?.length || f.tipos.includes(tipo));
      if (!disponivel && !pedida) continue;
      if (uf && f?.ufs?.length && !info.manual && !f.ufs.includes(uf)) continue;
      const [titulo, subtitulo] = rotulos?.[chave] || opcoes.get(chave) || [];
      const pendente = info.fixa && historico?.find(h => h.chave === chave)?.estado === "Consulta em andamento";
      const requisitos = new Set(f?.requisitos);
      if (info.fixa && ["cnd_municipal", "cnd_estadual"].includes(chave)) {
        requisitos.add("uf");
        if (chave === "cnd_municipal") requisitos.add("municipio");
      }
      itens.push({
        ...f, chave, nome: texto(titulo || f?.nome || "Fonte indisponível"), descricao: texto(subtitulo || f?.esfera),
        requisitos: [...requisitos], pendente, disponivel: !!disponivel && !pendente && !["manutencao", "indisponivel", "restrita"].includes(f.estado),
        recomendada: info.assunto === "bens"
          ? chave === imoveis && !historico?.some(h => h.chave === imoveis && h.estado === "Consultado")
          : chave === def.recomendada,
        marca: chave === privada ? null : f?.marca,
        icone: chave === imoveis ? "home" : chave === privada ? "users" : def.simbolo,
      });
    }
    return itens;
  }

  // Prévia para um único alvo. Mesmas fontes, permissões e cota do Escolher.
  // Só a cotação da seleção feita pelo usuário determina o valor final.
  function menorOferta(fontes) {
    const opcoes = fontes.map(f => {
      const valor = f.valor == null ? null : Math.round(f.valor * 100);
      const [{ preco, coberta }] = window.estimarCotaConsultas([{ alvo: 0, valor, cota: f.cota }]).linhas;
      const rotulo = preco == null ? "A Cotar" : coberta ? "Na Cota" : preco === 0 ? "Grátis" :
        (f.minimo ? "A Partir de " : "") + moedaEstudio.formatarCentavos(preco);
      return { fonte: f.chave, preco, rotulo };
    });
    return opcoes.sort((a, b) => (a.preco ?? Infinity) - (b.preco ?? Infinity))[0];
  }

  // As categorias do Quadro com as mesmas consultas da Ficha. Cada uma leva o pedido que a abre inteira.
  function ofertasQuadro(tipo, catalogo, historico, creditoReunido) {
    const { essenciais, fechada, listar, pedido } = window.fontesDoAssunto;
    const { ordem, titulo, daFonte } = window.categoriasEstudio;
    const padrao = essenciais(tipo), porChave = new Map(catalogo.map(f => [f.chave, f]));
    // O histórico vem do mais novo ao mais antigo.
    const esperando = chave => ["Consulta em andamento", "Consulta indisponível"].includes(historico.find(h => h.chave === chave)?.estado);
    const recente = chave => consultaRecente(historico.find(h => h.chave === chave && h.estado === "Consultado")?.consultado_em);
    return ordem.map(chave => {
      const fontes = padrao[chave], atalhos = fontes.map(([id]) => id);
      const faltam = fontes.filter(([id]) => porChave.has(id) && !esperando(id) && !recente(id));
      const lista = listar(catalogo, chave, atalhos, tipo).filter(f => !recente(f.chave));
      const abertas = lista.filter(f => !fechada(f) && f.estado !== "restrita");
      const essencial = abertas.filter(f => atalhos.includes(f.chave));
      const primeira = lista[0] && (fontes.find(([id]) => id === lista[0].chave)?.[1] || texto(tituloEstudio(lista[0].nome)));
      return {
        chave, titulo: titulo(chave), simbolo: familias[chave]?.simbolo || chave, reunido: chave === "credito" ? creditoReunido : null,
        resumo: lista.length > 1 ? `${primeira} e Mais ${lista.length - 1}` : primeira || "", quantas: lista.length,
        restrita: !abertas.length && lista.some(f => f.estado === "restrita"),
        resultados: historico.filter(h => (atalhos.includes(h.chave) || daFonte(h.chave) === chave) && h.estado === "Consultado" && h.detalhes_url),
        menor: menorOferta(essencial.length ? essencial : abertas),
        // Sem a região na rede do caso, as certidões por estado e município nascem desmarcadas e a gaveta lê o estado.
        pedido: { ...pedido(chave, { faltam, fontes, semRegiao: { cnd_estadual: true, cnd_municipal: true } }), lerEstado: true },
      };
    });
  }

  function opcoes(info) {
    const { def, destaque, historico, pedidas } = info;
    const itens = itensDaFamilia(info);
    const salvas = anteriores(historico, itens, info.fixa || info.creditoCompleto);
    if (info.creditoCompleto) {
      for (const f of itens) {
        f.salva = salvas.get(f.chave);
        f.marcada = f.disponivel && !f.salva && (pedidas?.size ? pedidas.has(f.chave) && !info.desmarcadas?.includes(f.chave)
          : def.iniciais.includes(f.chave) && (!destaque || f.chave === destaque));
      }
      const protestos = itens.find(f => f.chave === "protestos");
      if (!pedidas?.size && protestos && !itens.some(f => f !== protestos && f.marcada)) protestos.marcada = false;
      itens.sort((a, b) => Number(!!a.salva) - Number(!!b.salva));
      return { itens, jaTem: "", salvas };
    }
    if (info.assunto) {
      for (const f of itens) {
        f.salva = salvas.get(f.chave);
        f.marcada = f.disponivel && (info.mantidas ? info.mantidas.has(f.chave) : !!pedidas?.has(f.chave) && !info.desmarcadas?.includes(f.chave));
      }
      itens.sort((a, b) => Number(!!a.salva) - Number(!!b.salva));
      return { itens, jaTem: "", salvas };
    }
    let jaTem = "";
    itens.forEach((f, i) => {
      const h = salvas.get(f.chave);
      f.marcada = f.disponivel && (info.mantidas ? info.mantidas.has(f.chave) : info.semMarcar ? false : pedidas?.size ? pedidas.has(f.chave) && !info.desmarcadas?.includes(f.chave) :
        !h && !info.manual && i < 6 && (destaque ? f.chave === destaque : def.iniciais.includes(f.chave)));
      if (!h) return;
      const data = h.data ? "Consultado em " + h.data + ". " : "";
      if (!info.fixa && info.chave !== "rural") f.descricao = h.data ? "Consultado em " + h.data.slice(0, 5) : "Já Consultado";
      jaTem += `<div class="jaTem">${icon("check")}<div class="pessoaDados">
        <b>Já Tem ${f.chave === "sigef_parcelas" ? "Parcelas do SIGEF" : esc(f.nome)}</b><span class="apoio">${esc(data + h.resultado)}</span></div>
        ${info.fixa ? `<button type="button" class="odLink acaoFicha" data-resultado="${esc(f.chave)}">Ver Resultado</button>` :
          `<a class="odLink acaoFicha" href="${esc(h.url)}" target="_blank" rel="noopener">Ver Grátis</a>`}</div>`;
    });
    return { itens, jaTem, salvas };
  }

  function pedidoDaPessoa(info, itens) {
    const { p, alvo, uf, ufs, tipo } = info;
    const dados_pf = { ...alvo.dados_pf, ...info.campos };
    if (info.municipio) dados_pf.municipio = info.municipio;
    const contexto = contextoPedido(itens, [{ ...alvo, pessoa_id: p.id, nome: nome(p), uf: uf || alvo.uf, dados_pf }], p.casoId);
    const preparar = contexto.preparar;
    const pedirNome = !alvo.id && !nome(p);
    if (pedirNome) {
      for (const f of contexto.itens) f.campos[0] = f.campos[0].filter(k => k !== "nome");
    }
    return Object.assign(contexto, {
      fixa: info.fixa,
      fichaNaGaveta: p.fichaNaGaveta,
      creditoCompleto: info.creditoCompleto,
      // A escolha de região pode substituir o valor da ficha apenas neste pedido.
      regiaoDaFicha: { uf: alvo.uf || ufs[0], municipio: alvo.dados_pf?.municipio || alvo.municipio },
      extra: `${pedirNome ? `<label>${tipo === "PF" ? "Nome Completo" : "Razão Social"}
        <input id="nomeCadastro" required minlength="2" maxlength="120" autocomplete="off">
        <span class="apoio">Necessário para o cadastro ao consultar.</span></label>` : ""}
      <div data-campos="0"></div>`,
      async preparar(corpo, acompanhamento) {
        // O envio muda o histórico e a cota. A próxima gaveta lê tudo de novo.
        esquecer();
        await preparar(corpo, acompanhamento);
        p.id = acompanhamento.pessoaId;
        p.nome ||= corpo.dados_pf[0].nome;
        if (info.fixa) acompanhamento.fixa = true;
        acompanhamento.apoio = (info.creditoCompleto ? "" : "Para ") + (nome(p) || documento(p));
      },
    });
  }

  function montarPacote(info, origem) {
    const { p, pacote, artes, historico, tipo, alvo } = info;
    const manual = !pacote.familias.length;
    const chaves = manual ? Object.keys(familias).filter(k => k !== "rural") : [...pacote.familias, ...(pacote.opcionais || [])];
    const ilustracao = { localizar: "nome", bens: "placa", processos: "processo" };
    const { salvas, porFamilia } = consultadas(historico, tipo);
    const grupos = chaves.map(chave => {
      const def = familias[chave];
      // Dívidas acompanha a UF informada em Bens. A seleção continua limitada às iniciais disponíveis.
      const itens = itensDaFamilia({ ...info, chave, def, manual: chave === "dividas" })
        .filter(f => def.iniciais.includes(f.chave));
      const salva = porFamilia.get(chave);
      return {
        chave, nome: def.titulo, simbolo: def.simbolo, arte: artes[ilustracao[chave] || chave], salva,
        opcional: pacote.opcionais?.includes(chave), pendente: itens.some(f => f.pendente),
        iniciais: itens.filter(f => f.disponivel && !salva && !salvas.has(f.chave)),
      };
    });
    // Bens e Vínculos compartilham a participação societária. Uma chave só entra uma vez.
    const unicas = new Map(grupos.flatMap(g => g.iniciais).map(f => [f.chave, f]));
    const contexto = pedidoDaPessoa(info, [...unicas.values()]);
    const porChave = new Map(contexto.itens.map(f => [f.chave, f]));
    const curtos = { [socios]: "Empresas", protestos: "Protestos", pgfn_devedores: "União", pge_sp_divida_ativa: "SP" };
    const lista = new Intl.ListFormat("pt-BR");
    function aplicarUf(uf) {
      curtos[imoveis] = uf ? "Imóveis em " + uf : "Imóveis";
      for (const g of grupos) {
        g.fontes = g.iniciais.filter(f => !f.ufs?.length || f.ufs.includes(uf)).map(f => porChave.get(f.chave));
        g.descricao = lista.format(g.fontes.map(f => curtos[f.chave] || f.nome));
        g.disponivel = g.fontes.length > 0;
      }
    }
    aplicarUf(info.uf || alvo.uf);
    for (const g of grupos) g.marcada = !manual && !g.opcional && g.disponivel;
    return open(Object.assign(contexto, {
      titulo: "Nova Consulta", simbolo: "busca", selo: "identidade", familia: "pacote",
      apoio: "Para " + (nome(p) || documento(p)), pacote: grupos,
      pergunta: manual ? "Escolha as Famílias" : "Pacote para " + pacote.nome,
      motivoInicial: manual ? pacote.nome : info.motivoCaso || pacote.nome,
      motivoCaso: info.motivoCaso, alvosHtml: cartoesMotivo(artes, pacote),
      voltar: manual ? () => escolherMotivo(p, artes, pacote, info.motivoCaso) : retornoDaFicha(p),
      configurar(form, botoes) {
        ligarMotivos(form, p, artes);
        const estado = form.querySelector("#alvo-0-uf");
        if (estado) estado.addEventListener("input", () => {
          aplicarUf(estado.value);
          grupos.forEach((g, i) => {
            const b = botoes[i];
            if (g.salva) return;
            b.querySelector(".apoio").textContent = g.descricao;
            b.disabled = !g.disponivel;
            if (b.disabled) b.ariaPressed = "false";
          });
        });
      },
    }), origem);
  }

  // Completar Ficha: o mesmo pacote com todas as famílias. Já vem marcado o que
  // falta. O que foi consultado há pouco fica desmarcado e pode ser atualizado.
  // O cartório fica à parte, desmarcado, uma UF por pedido.
  const nomesCompletar = {
    [quod]: "Cadastro Quod", [privada]: "Base Privada", [socios]: "Empresas", cadastro: "Sócios",
    [nacional]: "Busca Nacional", protestos: "Protestos", pgfn_devedores: "PGFN",
    pge_sp_divida_ativa: "PGE-SP", cnd_federal: "CND Federal", cndt: "CNDT",
    credito_score_pf: "Score de Crédito", credito_score_pj: "Score de Crédito", historico_veicular: "Histórico de Veículos",
  };
  function montarCompletar(info, origem) {
    const { p, historico, tipo, alvo, enderecos: locais } = info;
    const salvas = anteriores(historico, null, true);
    const linhas = [
      ...["localizar", "vinculos", "processos", "dividas", "certidoes", "credito"].map(chave => ({ chave, def: familias[chave] })),
      { chave: "veiculos", familia: "bens", nome: "Veículos", simbolo: "car", def: familias.bens, so: "historico_veicular" },
    ];
    const grupos = [];
    const restritas = new Map();
    for (const linha of linhas) {
      const { chave, def } = linha;
      const itens = itensDaFamilia({ ...info, chave, def, manual: chave === "dividas" })
        .filter(f => linha.so ? f.chave === linha.so : def.iniciais.includes(f.chave));
      itens.filter(f => f.estado === "restrita").forEach(f => restritas.set(f.chave, f));
      const prontas = itens.filter(f => f.disponivel);
      const pendente = itens.some(f => f.pendente);
      if (!prontas.length && !pendente) continue;
      const faltam = prontas.filter(f => !consultaRecente(salvas.get(f.chave)?.data));
      const datas = prontas.map(f => salvas.get(f.chave)?.data).filter(Boolean);
      const recente = prontas.length && !faltam.length && datas.sort((a, b) => idadeConsulta(a) - idadeConsulta(b))[0];
      grupos.push({
        chave, familia: linha.familia, nome: linha.nome || def.titulo, simbolo: linha.simbolo || def.simbolo, pendente,
        consultado: recente ? "Consultado em " + recente : "", falta: !recente, iniciais: recente ? prontas : faltam,
      });
    }
    // Pesquisa de matrículas por estado. Sem endereço na ficha, a UF é escolhida no formulário.
    const pesquisa = itensDaFamilia({ ...info, chave: "bens", def: familias.bens }).find(f => f.chave === imoveis);
    if (pesquisa?.estado === "restrita") restritas.set(pesquisa.chave, pesquisa);
    if (pesquisa?.disponivel) {
      const ufs = locais.length ? locais : alvo.uf ? [{ uf: alvo.uf }] : [{}];
      // Em cobrança, a primeira pesquisa ainda não feita é a única recomendação: o resto já vem marcado.
      const cobranca = info.motivoCaso?.trim() === motivos[0].nome && !salvas.has(imoveis);
      const motivo = "Acha Bens para Cobrar";
      ufs.forEach(({ uf, cidade }, i) => grupos.push({
        chave: "imoveis" + (uf || ""), familia: "bens", nome: uf ? "Imóveis em " + uf : "Imóveis", simbolo: "home",
        cartorio: true, uf, iniciais: [pesquisa],
        recomendada: cobranca && !!uf && !i,
        consultado: !uf ? "Escolha o estado ao marcar" : cobranca && !i ? motivo : cidade ? "Pelo endereço de " + tituloEstudio(cidade) : "Pelo endereço da ficha",
        curta: !uf ? "Escolha o Estado" : cobranca && !i ? motivo : cidade ? "Cartório de " + tituloEstudio(cidade) : "Cartório da Ficha",
        antes: i ? "" : `<div class="noCartorio"><h3>No Cartório</h3>
          <p class="apoio">O valor inclui o que o cartório cobra. Chega em minutos.</p></div>`,
      }));
    }
    const unicas = new Map(grupos.flatMap(g => g.iniciais).map(f => [f.chave, f]));
    const contexto = pedidoDaPessoa(info, [...unicas.values()]);
    const porChave = new Map(contexto.itens.map(f => [f.chave, f]));
    const lista = new Intl.ListFormat("pt-BR");
    const padrao = info.uf || alvo.uf;
    function aplicarUf(uf) {
      for (const g of grupos) {
        g.fontes = g.iniciais.filter(f => !f.ufs?.length || f.ufs.includes(uf)).map(f => porChave.get(f.chave));
        const nomes = g.fontes.map(f => nomesCompletar[f.chave] || texto(tituloEstudio(f.nome)));
        g.descricao = g.consultado || lista.format(nomes);
        // No celular, só as duas primeiras fontes: a linha não quebra.
        if (!g.cartorio) g.curta = g.consultado.replace(/\/\d{4}$/, "") || lista.format(nomes.slice(0, 2));
        g.disponivel = g.fontes.length > 0;
      }
    }
    aplicarUf(padrao);
    // Só na Cota olha cada família sozinha. A cotação da seleção confirma o valor.
    const gratis = g => {
      const previa = window.estimarCotaConsultas(contexto.celulas(g.fontes));
      return !previa.aCotar && previa.total === 0;
    };
    // Sem cota no plano, o que não gasta é o grátis.
    const semGasto = window.cotaEstudio?.("consultas") ? "Só na Cota" : "Só Grátis";
    const atalhos = [["Tudo que Falta", g => g.falta], [semGasto, g => g.falta && gratis(g)], ["Nenhum", () => false]];
    for (const g of grupos) Object.assign(g, { marcada: g.disponivel && !g.cartorio && g.falta, arte: icon(g.simbolo) });
    const motivoCaso = info.motivoCaso;
    const acesso = [...restritas.values()].map(f => `<div class="op odLinhaRestrita odLinhaPedir"><span class="odCadeado" role="img" aria-label="Restrita">${icon("cadeado")}</span><b>${esc(f.nome)}</b>${window.acessoRestrito(f)}</div>`).join("");
    let form, botoes, atualizar;
    function sincronizar() {
      const cartorio = grupos.find((g, i) => g.cartorio && botoes[i].ariaPressed === "true");
      const estado = form.querySelector("#alvo-0-uf");
      // A UF do cartório vale para todo o pedido. Sem cartório, vale o endereço mais recente.
      contexto.camposOcultos = new Set(cartorio?.uf ? ["uf"] : []);
      if (estado && cartorio?.uf) estado.value = cartorio.uf;
      aplicarUf(cartorio ? cartorio.uf || estado?.value : padrao);
      grupos.forEach((g, i) => {
        const b = botoes[i];
        const apoio = b.querySelector(".apoio");
        if (apoio.querySelector(".apoioCurto")) {
          apoio.querySelector(".apoioLongo").textContent = g.descricao;
          apoio.querySelector(".apoioCurto").textContent = g.curta;
        } else apoio.textContent = g.descricao;
        b.disabled = !g.disponivel;
        if (b.disabled) b.ariaPressed = "false";
      });
      // Tudo que Falta ignora o cartório. Os outros atalhos também o desmarcam.
      const escolhidos = grupos.map((g, i) => botoes[i].ariaPressed === "true");
      const atual = atalhos.findIndex(([, regra], j) => grupos.every((g, i) =>
        botoes[i].disabled || (g.cartorio && !j) || escolhidos[i] === (!g.cartorio && regra(g))));
      form.querySelectorAll(".atalhosCompletar button").forEach((b, j) => b.ariaPressed = String(j === atual));
    }
    return open(Object.assign(contexto, {
      titulo: "Completar Ficha", simbolo: "brilho", familia: "pacote", completarFicha: true,
      apoio: "Para " + (nome(p) || documento(p)), pacote: grupos, pergunta: "Já Marcado", motivoCaso, voltar: info.voltar,
      alvosHtml: `<div class="odPilulas atalhosCompletar" role="group" aria-label="Marcar Rápido">
        ${atalhos.map(([rotulo], j) => `<button type="button" class="odPilula" aria-pressed="${!j}">${rotulo}</button>`).join("")}</div>`,
      extra: acesso + contexto.extra + (motivoCaso ? `<div class="motivoCaso" id="motivoCaso">
        ${categoriasEstudio.icone("balanca")}<span class="pessoaDados"><span class="apoio">Motivo do Caso</span><b>${esc(motivoCaso)}</b></span>
        <button type="button" class="odLink acaoFicha" id="trocarMotivo">Trocar</button></div>` : ""),
      configurar(f, b, _, refazer) {
        [form, botoes, atualizar] = [f, b, refazer];
        form.querySelectorAll(".atalhosCompletar button").forEach((botao, j) => botao.onclick = () => {
          // O atalho nunca marca o cartório. Só na Cota e Nenhum também o desmarcam.
          const antes = botoes.filter(b => b.ariaPressed === "true");
          grupos.forEach((g, i) => {
            if (!botoes[i].disabled && (!g.cartorio || j)) botoes[i].ariaPressed = String(!g.cartorio && atalhos[j][1](g));
          });
          sincronizar();
          atualizar();
          const agora = botoes.filter(b => b.ariaPressed === "true");
          movimentoEstudio.onda(botoes.filter(b => antes.includes(b) !== agora.includes(b)).map(b => b.querySelector(".ck")));
          movimentoEstudio.voar(botao, form.ownerDocument.getElementById("sendOrder"), agora.length - antes.length);
        });
        form.querySelector("#alvo-0-uf")?.addEventListener("input", () => {
          if (!contexto.camposOcultos?.size) sincronizar();
        });
        sincronizar();
      },
      aoMarcar(botao) {
        const g = grupos[botoes.indexOf(botao)];
        if (g.cartorio && botao.ariaPressed === "true")
          grupos.forEach((outro, i) => { if (outro.cartorio && outro !== g) botoes[i].ariaPressed = "false"; });
        sincronizar();
      },
    }), origem);
  }

  // A busca por detentor e a busca por códigos são alternativas. A segunda
  // permite combinar cadastros do mesmo imóvel sem inventar um código pelo CPF.
  function configurarRural(form, botoes, atualizar) {
    const alvo = botoes.find(b => b.dataset.fonte === "sigef_parcelas");
    const codigos = botoes.filter(b => b !== alvo);
    if (!codigos.length) return;
    const primeiro = codigos.find(b => !b.disabled);
    const opcoes = form.querySelector("#options");
    const grupo = fragmento(`<button type="button" class="op" id="porCodigo" aria-controls="basesRurais">
        <span class="marca">${icon("doc")}</span>
        <span><b>Pelo Código do Imóvel</b><span class="apoio">CAR, CCIR ou CIB</span></span>
        <span class="pr"></span><span class="ck" aria-hidden="true">✓</span>
      </button><div id="basesRurais"><h3>Onde Procurar</h3></div>`);
    const opcao = grupo.querySelector("#porCodigo");
    const bases = grupo.querySelector("#basesRurais");
    bases.append(...codigos);
    opcoes.append(grupo);
    opcao.disabled = !primeiro;
    const mostrar = codigo => {
      opcao.ariaPressed = String(codigo);
      opcao.setAttribute("aria-expanded", String(codigo));
      bases.hidden = !codigo;
      if (alvo) alvo.ariaPressed = String(!codigo && !alvo.disabled);
      if (!codigo) codigos.forEach(b => b.ariaPressed = "false");
      else if (primeiro && !codigos.some(b => b.ariaPressed === "true")) primeiro.ariaPressed = "true";
    };
    mostrar(!alvo || alvo.disabled || codigos.some(b => b.ariaPressed === "true"));
    opcao.onclick = () => { mostrar(true); atualizar(); };
    if (alvo) alvo.onclick = () => { mostrar(false); atualizar(); };
  }

  // Orçamentos avulsos. Cotar tudo junto aplicaria a cota das primeiras opções
  // às seguintes. O envio continua dependendo da cotação da seleção de fato.
  async function precosRurais(contexto, parcela) {
    const dados = parcela ? { parcela_codigo: parcela } : {};
    await Promise.all(contexto.itens.filter(i => i.disponivel).map(async item => {
      item.valor = null;
      try {
        const r = await request("/app/consulta/nova/fontes/calcular-custo", contexto.pedido([item], "", [dados]),
          AbortSignal.timeout(6000));
        const preco = r.precos_por_fonte_reais?.[item.chave];
        if (!r.preco_estimado && !r.alvos_sem_fonte && Number.isFinite(preco)) item.valor = preco;
      } catch { /* A cotação da seleção pode recuperar um valor indisponível. */ }
    }));
  }

  async function montar(info, origem) {
    const { p, def, chave, ufs, uf, manual, descoberta } = info;
    const { itens, jaTem, salvas } = opcoes(info);
    if (Number.isFinite(info.precoSugerido) && itens.length === 1 && itens[0].chave === "protestos")
      itens[0].valor = info.precoSugerido;
    let contextoConfirmado;
    if (info.confirmarSugestao && !salvas.size && !consultadas(info.historico, info.tipo).porFamilia.has(chave) &&
        itensDaFamilia({ ...info, recorte: false }).filter(f => f.disponivel).length === 1) {
      contextoConfirmado = info.confirmarSugestao;
    }
    const limite = info.todas || info.assunto ? itens.length : Math.max(6, info.pedidas?.size || 0);
    const contexto = pedidoDaPessoa(info, itens);
    // Os preços avulsos do Imóvel Rural chegam com a gaveta já aberta.
    if (chave === "rural") contexto.precos = precosRurais(contexto, info.parcela);
    const processos = chave === "processos";
    const mostrarEstados = processos && !manual && uf;
    const semEstado = processos && !uf && !manual;
    const cadastroEndereco = semEstado && !descoberta && info.catalogo.find(f => f.chave === quod);
    const oferta = cadastroEndereco?.estado === "disponivel" ? cadastroEndereco : null;
    const avulsos = itens.findIndex(f => f.chave !== nacional);
    const troca = mostrarEstados && ufs.length > 1 ? `<select id="trocarEstado" aria-label="Trocar Estado">
      ${ufs.map(u => `<option ${u === uf ? "selected" : ""}>${esc(u)}</option>`).join("")}</select>` : "";
    const cabecalho = processos && !semEstado && (!manual || avulsos >= 0) ? `<div class="tribunaisEstado">
      <div><h3>${manual ? esc(info.titulo || "Tribunais Avulsos") : "Tribunais de " + esc(uf)}</h3>
      ${manual ? "" : `<span class="apoio">${uf === ufs[0] ? "Pelo endereço mais recente da ficha" : "Por outro endereço da ficha"}</span>`}</div>${troca}</div>` : info.todas ? `<div class="tribunaisEstado"><label for="trocarEstado"><b>Estado</b>
      <span class="apoio">${uf ? uf === ufs[0] ? "Pelo endereço mais recente da ficha" : (info.assunto ? "Consultas" : "Certidões") + " nacionais e de " + esc(uf) : "Escolha para ver as do estado"}</span></label>
      <select id="trocarEstado">${uf ? "" : '<option value="">Escolher</option>'}${siglas.map(u => `<option ${u === uf ? "selected" : ""}>${u}</option>`).join("")}</select></div>` : "";
    const vazio = !itens.length && !semEstado;
    const { motivoCaso } = info;
    const identificacao = motivoCaso ? `<div class="motivoCaso motivoPrimeiro" id="motivoCaso">
      ${categoriasEstudio.icone("balanca")}<span class="pessoaDados"><span class="apoio">Motivo do Caso</span><b>${esc(motivoCaso)}</b></span>
      <button type="button" class="odLink acaoFicha" id="trocarMotivo">Trocar</button></div>`
      : `<div class="pessoaEscolhida">${pessoa(p, true)}
        ${info.fixa ? "" : '<button type="button" id="trocarPessoa" class="odLink acaoFicha">Trocar</button>'}</div>`;
    const extra = `${semEstado ? `<div class="descobrir">
        <b>${descoberta ? "A Quod não trouxe um endereço com estado." : "A ficha ainda não tem endereço."}</b>
        ${oferta ? `<p>Consulte a Quod para escolher os tribunais pelo endereço mais recente.</p>
          <div id="rodapeDescoberta"><button type="button" id="descobrir" disabled>Descobrir o Estado</button></div>
          ` : cadastroEndereco?.estado === "restrita" ? window.acessoRestrito(cadastroEndereco) : ""}
        <button type="button" class="odLink acaoFicha" id="manual">Escolher os Tribunais Um por Um</button></div>` : ""}
      ${vazio || (mostrarEstados && avulsos < 0) ? `<p class="apoio">Nenhuma opção disponível para este documento${mostrarEstados ? " no estado selecionado" : ""}.</p>` : ""}
      ${itens.length > limite ? `<button type="button" id="maisFontes" class="odLink acaoFicha">Ver Mais ${itens.length - limite}</button>` : ""}
      ${contexto.extra}`;
    // O atalho da ficha conserva a oferta avulsa. Uma fonte com família conhecida
    // abre o mesmo resultado detalhado na pílula e no histórico.
    const familia = chave === "avulsa" && itens.length === 1 ? familiaDaFonte(itens[0], info.tipo) || chave : chave;
    Object.assign(contexto, {
      titulo: info.titulo === "Protestos" ? info.titulo : def.titulo, simbolo: def.simbolo, familia, assunto: info.assunto, motivoCaso, motivoInicial: info.motivo,
      confirmarSugestao: contextoConfirmado,
      apoio: info.creditoCompleto ? nome(p) || documento(p) : motivoCaso ? "Para " + (nome(p) || documento(p)) : def.rotulo,
      voltar: info.fixa || info.creditoCompleto ? info.voltar : null,
      pergunta: info.parcela ? "Qual parcela consultar?" : def.pergunta, extra, oferta, nota: "Você só paga pelas consultas que marcar.",
      alvosHtml: (info.creditoCompleto && !motivoCaso ? "" : identificacao) + jaTem,
      configurar(form, botoes, motivo, atualizar) {
        const obter = id => form.querySelector("#" + id);
        if (chave === "rural") {
          if (info.parcela && obter("alvo-0-parcela_codigo")) {
            const codigo = obter("alvo-0-parcela_codigo");
            codigo.value = info.parcela;
            codigo.readOnly = true;
          } else if (!info.parcela && !info.campos) configurarRural(form, botoes, atualizar);
        }
        if (!info.fixa && obter("trocarPessoa")) obter("trocarPessoa").onclick = info.voltar;
        for (const botao of form.querySelectorAll("[data-resultado]")) {
          const fonte = botao.dataset.resultado;
          botao.onclick = () => consultarPessoa({ pessoaId: p.id, casoId: p.casoId, fichaNaGaveta: p.fichaNaGaveta, fonte, resultado: salvas.get(fonte).url });
        }
        if (cabecalho) {
          const ref = info.todas ? botoes[0] || obter("pergunta") : botoes[avulsos] || obter("pergunta");
          ref.before(fragmento(cabecalho));
        }
        if (obter("nomeCadastro")) obter("nomeCadastro").value = info.nomeDigitado || "";
        const mudar = mudancas => montar({
          ...info, confirmarSugestao: null, motivoCaso: obter("motivoCaso")?.hidden ? null : motivoCaso,
          motivo: motivo(), nomeDigitado: obter("nomeCadastro")?.value, ...mudancas,
        }, form);
        if (obter("trocarEstado")) obter("trocarEstado").onchange = e => mudar({ uf: e.target.value,
          ...(info.assunto && { municipio: e.target.value === info.regiao.uf ? info.regiao.municipio : undefined }),
          // Trocar o estado nas Certidões não desfaz o que já foi marcado.
          ...(info.todas && { mantidas: new Set(itens.filter((f, i) => botoes[i]?.ariaPressed === "true").map(f => f.chave)) }) });
        if (obter("manual")) obter("manual").onclick = () => mudar({ manual: true });
        if (obter("maisFontes")) {
          botoes.slice(limite).forEach(b => b.hidden = true);
          obter("maisFontes").onclick = e => {
            botoes.slice(limite).forEach(b => b.hidden = false);
            e.currentTarget.remove();
            botoes[limite].focus();
          };
        }
      },
      aoMarcar(botao, item, botoes) {
        // Com a Busca Nacional marcada, os tribunais avulsos saem do pedido, e vice-versa.
        if (!(processos || info.assunto === "processos") || botao.ariaPressed !== "true") return;
        botoes.forEach((b, i) => {
          if (b !== botao && (item.chave === nacional || itens[i].chave === nacional)) b.ariaPressed = "false";
        });
      },
    });
    return open(contexto, origem);
  }

  // A mesma UF sugerida na Ficha quando há um endereço para o alvo.
  async function opcoesDe(chave, tipo, pessoaId) {
    const [catalogo, perfil] = await Promise.all([
      api("/consultas?modo=familias&tipo_pessoa=" + tipo),
      pessoaId && ["processos", "dividas", "certidoes"].includes(chave)
        && daPessoa(pessoaId, "locais", () => api("/perfil/" + pessoaId, { somente_locais: true })),
    ]);
    const uf = estados(perfil?.rede)[0];
    const disponiveis = new Map(catalogo.filter(f => (!f.tipos?.length || f.tipos.includes(tipo))
      && (!f.ufs?.length || f.ufs.includes(uf))).map(f => [f.chave, f]));
    return familias[chave].opcoes({ catalogo, tipo, uf }).filter(([fonte]) => disponiveis.has(fonte))
      .map(([fonte, titulo]) => [fonte, titulo, disponiveis.get(fonte)]);
  }

  function reabrir(lote, descoberta, parcela) {
    const { fichaNaGaveta } = lote;
    invalidar();
    if (!lote.familia || lote.familia === "pacote" || lote.familia === "avulsa") return consultarPessoa({ pessoaId: lote.pessoaId, casoId: lote.casoId, fichaNaGaveta, nova: true });
    return escolher({ chave: lote.familia, p: { id: lote.pessoaId, casoId: lote.casoId, fichaNaGaveta }, voltar: retornoDaFicha(lote), fixa: lote.fixa, descoberta, motivo: descoberta && lote.motivo,
      motivoCaso: lote.motivoCaso, parcela, destaque: parcela && "sigef_detalhes_parcela" });
  }
  return {
    buscar, consultarPessoa, consultadas, prepararSugestao, sexoDaFicha, ofertasQuadro, familiaDaFonte, familiaDoCatalogo, familiasDaFonte, opcoesDe, motivos: motivos.map(m => m.nome),
    esquecer, voltarAFicha,
    titulo: chave => familias[chave].titulo,
    definicao: chave => familias[chave] && { titulo: familias[chave].titulo, simbolo: familias[chave].simbolo },
    reabrir,
  };
};
