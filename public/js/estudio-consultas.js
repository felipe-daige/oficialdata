"use strict";
window.estudioConsultas = function ({
  api,
  icon,
  esc,
  toast,
  root,
  fmt, queryPeople, invalidar, novoCaso, objetivos, registrarNoCaso,
}) {
  function icone(chave) {
    const modelo = document.createElement("template");
    modelo.innerHTML = icon(chave);
    return modelo.content.firstElementChild;
  }
  const gaveta = window.EstudioGaveta;
  const familias = window.estudioFamilias({
    api, request, resolverPessoas, contextoPedido, open, gaveta, icone, icon, esc, fmt, queryPeople, invalidar, novoCaso, objetivos,
    verResultado: info => verResultado(info), precarregar: () => carregarAtalhos().catch(() => {}),
  });
  const proximoPasso = window.estudioProximoPasso({ familias, gaveta, icone, esc, precoMatricula, pedirMatriculas, pedirInteiroTeor, toast });
  const { acompanhar, verResultado, verConsulta, paginaResultado, sairDaPagina, observarLotes } = window.estudioLotes(gaveta, icone, familias.reabrir,
    invalidar, pedirMatriculas, { api: read, registrarNoCaso, request, proximoPasso, toast, familias });
  // Mesma chave usada por consulta-especifica.js para recuperar um envio incerto.
  const pending =
    "consulta-alvos:" +
    document.body.dataset.account +
    ":" +
    document.body.dataset.account +
    ":pedido-especifico";
  async function request(url, data, signal) {
    const r = await fetch(url, {
      signal,
      method: data ? "POST" : "GET",
      cache: "no-store",
      headers: {
        Accept: "application/json",
        "Content-Type": "application/json",
        "X-CSRF-TOKEN": document.querySelector('meta[name="csrf-token"]').content,
      },
      body: data ? JSON.stringify(data) : undefined,
    });
    const json = await r.json();
    if (json.pedido_recusado_sem_execucao && sessionStorage.getItem(pending) === data?.cotacao_token)
      sessionStorage.removeItem(pending);
    if (!r.ok || r.redirected || json.success === false) {
      const erro = Error(
        Object.values(json.errors || {}).flat()[0] ||
          json.message ||
          json.error ||
          "Não foi possível concluir o pedido.",
      );
      erro.validacao = r.status === 422;
      throw erro;
    }
    return json;
  }

  // A leitura da rede nunca cadastra o contato. O clique usa a mesma rota do Escolher.
  gaveta.el.addEventListener("click", async e => {
    const botao = e.target.closest(":is(.resultadoVinculos, .proximoPasso) button[data-abrir-ficha]");
    if (!botao || botao.disabled) return;
    const { abrirFicha: documento, nome } = botao.dataset;
    botao.disabled = true;
    try {
      const ficha = await api("/pessoas", { documento, nome: nome && nome.length <= 120 ? nome : undefined });
      invalidar();
      if (!botao.isConnected || !gaveta.el.open || gaveta.el.classList.contains("sai")) return;
      gaveta.fechar();
      location.hash = "#perfil/" + ficha.id;
    } catch (erro) {
      if (botao.isConnected) toast(erro.message, { estado: "falhou" });
    } finally {
      botao.disabled = false;
    }
  });

  // Só as leituras desta tela compartilham requisições. Pedido e cotação usam request.
  const reads = new Map();
  // A tela pode ser desmontada no retorno pelo menu. Guarde só a estrutura das listas.
  const formatos = {};
  function read(path, params, method, signal) {
    if (signal) return api(path, params, method, signal);
    const key = path + JSON.stringify(params || {});
    if (!reads.has(key)) reads.set(key, api(path, params).finally(() => reads.delete(key)));
    return reads.get(key);
  }
  // Um único formato de pedido para a carteira e para o Início. A cotação
  // admite um documento sem alvo. Só Consultar completa o vínculo persistido.
  function resolverPessoas(pessoas, { previa = true, casoId, finalidade } = {}) {
    return request("/app/investigacao/estudio/consultas/alvos", {
      previa, caso_id: casoId || undefined, finalidade,
      pessoas: pessoas.map(({ id, documento, nome }) => ({
        id: id || undefined, documento, nome: nome && nome.length <= 120 ? nome : undefined,
      })),
    });
  }

  function contextoPedido(fontes, encontrados, casoId) {
    const preparados = new WeakSet();
    const alvos = encontrados.map(({ tipo, id, documento, tipo_pessoa }) => ({ tipo, id, documento, tipo_pessoa }));
    const serve = (f, a) => !f.soTipo || f.soTipo === a.tipo_pessoa;
    const itens = fontes.map(f => ({
      ...f, disponivel: !["restrita", "manutencao", "indisponivel"].includes(f.estado) && f.disponivel !== false,
      campos: alvos.map(a => !serve(f, a) ? [] : [...(f.requisitos || []), ...(a.tipo_pessoa === "PF" ? f.pf || [] : [])]),
    }));
    function identificadores() {
      return {
        cliente_ids: alvos.filter(a => a.tipo === "cliente").map(a => a.id),
        participante_ids: alvos.filter(a => a.tipo === "participante").map(a => a.id),
      };
    }
    return {
      itens, encontrados, alvos,
      // CNPJ em fonte pública não pede motivo. O servidor diz quais fontes pedem.
      dispensaMotivo: lista => alvos.every(a => a.tipo_pessoa === "PJ") && lista.every(f => f.motivo === false),
      celulas: lista => alvos.flatMap((a, alvo) => lista.filter(x => serve(x, a)).map(x => ({
        alvo, chave: x.chave, valor: x.valor == null ? null : Math.round(x.valor * 100), cota: x.cota,
      }))),
      pedido(lista, finalidade_sensivel, complementos) {
        const id = crypto.randomUUID();
        const fontes = lista.map(x => x.chave);
        // O executor nacional só é selecionado sem pedido_busca. Não permite
        // repetir um envio incerto com segurança, ao contrário do lote comum.
        const nacional = fontes.includes("busca_processual_nacional");
        if (nacional && fontes.length !== 1 && !this.pacote && !this.catalogo) throw Error("Escolha a Busca Nacional ou os tribunais avulsos.");
        const dados_pf = alvos.map((a, j) => ({ ...a, ...complementos[j] }));
        // A CND estadual de uma única UF segue o mesmo escopo da entrada regional.
        if (this.fixa && fontes.length === 1 && fontes[0] === "cnd_estadual" && dados_pf[0].uf)
          dados_pf[0].cnd_estadual_ufs = [dados_pf[0].uf];
        return {
          fontes, ...identificadores(), dados_pf,
          ...(fontes.includes("quod_restritivo_acoes") && { credito_estudio: true }),
          tipos_pessoa: [...new Set(alvos.map(a => a.tipo_pessoa))],
          fluxo: "alvos", frequencia: "uma_vez", quantidade: alvos.length,
          finalidade_sensivel, tab_id: id, ...(!nacional && { pedido_busca: id }),
        };
      },
      async preparar(corpo, acompanhamento) {
        if (preparados.has(corpo)) return;
        const pessoas = encontrados.map((a, j) => ({
          id: a.pessoa_id, documento: a.documento, nome: corpo.dados_pf[j].nome || a.nome,
        }));
        const resposta = await resolverPessoas(pessoas, { previa: false, casoId, finalidade: corpo.finalidade_sensivel });
        const porDocumento = new Map(resposta.encontrados.map(a => [a.documento, a]));
        const resolvidos = alvos.map(a => porDocumento.get(a.documento));
        if (resolvidos.some(a => !a?.id || !a.pessoa_id || !["participante", "cliente"].includes(a.tipo)))
          throw Error("Não foi possível identificar a pessoa.");
        resolvidos.forEach(({ tipo, id, pessoa_id }, j) => {
          Object.assign(alvos[j], { tipo, id });
          Object.assign(corpo.dados_pf[j], { tipo, id });
          encontrados[j].pessoa_id = pessoa_id;
        });
        Object.assign(corpo, identificadores());
        if (resolvidos.length === 1) acompanhamento.pessoaId = resolvidos[0].pessoa_id;
        if (casoId) acompanhamento.casoId = casoId;
        preparados.add(corpo);
      },
    };
  }
  async function show(main) {
    const { catalogo, fichas } = document.getElementById("consultasAssets").dataset;
    await Promise.all([catalogo, fichas].map(window.carregarModuloEstudio));
    if (!main.isConnected) return;
    const shadow = main.attachShadow({ mode: "open" });
    shadow.append(document.querySelector("#catalogTemplate").content.cloneNode(true));
    const surface = shadow.querySelector(".surface");
    surface.classList.toggle("dark", document.body.classList.contains("dark"));
    // Folha dentro do Shadow DOM não segura a pintura: sem esperar, o primeiro quadro
    // mostrava ícones e botões crus. A busca dos dados começa ao mesmo tempo.
    const folhas = [...shadow.querySelectorAll('link[rel="stylesheet"]')].filter(link => !link.sheet)
      .map(link => new Promise(resolve => {
        link.addEventListener("load", resolve, { once: true });
        link.addEventListener("error", resolve, { once: true });
      }));
    if (folhas.length) {
      surface.style.visibility = "hidden";
      Promise.all(folhas).then(() => surface.style.removeProperty("visibility"));
    }
    const history = location.hash === "#consultas/historico";
    const box = shadow.getElementById(history ? "archive" : "list");
    shadow.getElementById("main").hidden = history;
    box.hidden = false;
    async function load() {
      const desenhar = window.estudioCatalogo({ shadow, formatos, data: { itens: [] }, preparar: true, initial: history, familiaDoCatalogo: familias.familiaDoCatalogo });
      const firstPage = history ? null : read("/consultas/fichas").then(value => ({ value }), error => ({ error }));
      const response = history ? read("/consultas/historico", { indice: true }) : read("/consultas?modo=lista");
      await esqueletoEstudio.aguardar(box, response, {
        nome: history ? "Histórico" : "Consultas", desenhar,
        atual: () => main.isConnected && history === (location.hash === "#consultas/historico"),
        pronto(result) {
          const initial = history ? result : null;
          const data = history ? { itens: [] } : result;
          if (history) shadow.getElementById("main").hidden = false;
          window.estudioCatalogo({ shadow, formatos, data, initial, firstPage, api: read, resolverPessoas, open, contextoPedido, toast,
            familiaDoCatalogo: familias.familiaDoCatalogo, consultarPessoa: familias.consultarPessoa, buscarFamilia: familias.buscar });
          if (!history) main.dataset.catalogoPronto = "1";
        },
        erro(e) {
          if (e.name === "AbortError") return;
          shadow.getElementById("people").replaceChildren();
          shadow.querySelector("#filters .es-barra")?.remove();
          box.innerHTML = vazioEstudio({
            icone: "falha", titulo: "Não Foi Possível Carregar", frase: e.message,
            botao: '<button type="button" class="odBotao principal">Tentar de Novo</button>',
          });
          box.querySelector("button").onclick = load;
        },
      });
    }
    await load();
  }
  // Símbolo e título dos atalhos diretos. A gaveta abre com eles antes de o módulo chegar.
  const other = [
    ["home", "Matrícula de Imóvel"],
    ["car", "Veículo por Placa"],
    ["telefone", "Titular do Telefone"],
    ["pessoa", "CPF pelo Nome"],
    null,
    ["email", "Titular do E-mail"],
  ];
  let direct, loading, openVersion = 0;
  // A gaveta da ficha pede o módulo no clique, junto com as leituras da pessoa.
  async function carregarAtalhos() {
    if (loading) return loading;
    const assets = document.getElementById("atalhosConsultas");
    const styles = assets.content.querySelector("link").cloneNode();
    const ready = new Promise((resolve, reject) => {
      styles.onload = resolve;
      styles.onerror = reject;
    });
    document.head.append(styles);
    // Um envio muda o histórico e a cota. A próxima gaveta e a ficha leem a pessoa de novo.
    const enviado = (r, contexto, mostrar) => {
      familias.esquecer();
      invalidar();
      return acompanhar(r, contexto, mostrar);
    };
    loading = Promise.all([window.carregarModuloEstudio(assets.dataset.script), ready]).then(([module]) =>
      module.criarAtalhos({ api: read, icone, esc, toast, gaveta, acompanhar: enviado, root, pending, request, motivos: familias.motivos, other }),
    ).catch((error) => {
      styles.remove();
      loading = null;
      throw error;
    });
    return loading;
  }
  async function open(k, origem, entrada) {
    const workspace = root.querySelector("#workspace");
    const turn = ++openVersion;
    if (!origem && !workspace) return;
    if (!direct) {
      // A escolha por família já mostra a espera dela. Os outros caminhos abrem a gaveta antes de baixar o módulo.
      const jaEspera = origem?.matches?.(".esqueletoGaveta") && gaveta.vigente(origem);
      const [simbolo, titulo] = typeof k === "object" ? [k.simbolo, k.titulo] : other[k === 4 ? 0 : k];
      const pendente = k !== 3 && sessionStorage.getItem(pending);
      const espera = jaEspera ? origem : gaveta.esperar({ nome: titulo, etapa: 0,
        ...(pendente ? {} : { titulo, selo: k.selo || simbolo }) });
      try {
        direct = await carregarAtalhos();
      } catch {
        if (jaEspera) throw Error("Não foi possível abrir a consulta.");
        const { tentar, ...dados } = entrada || {};
        if (turn === openVersion) gaveta.falhar(espera, "Não foi possível abrir a consulta. Tente novamente.",
          tentar || (() => open(k, null, entrada && dados)));
        return;
      }
      if (turn === openVersion && gaveta.vigente(espera)) return direct(k, entrada);
      return;
    }
    // Uma origem dentro da gaveta exige a gaveta ainda aberta. Da ficha, basta a origem na página.
    const fechada = !gaveta.el.open || gaveta.el.classList.contains("sai");
    if (origem && (!origem.isConnected || (gaveta.el.contains(origem) && fechada))) return;
    if ((origem || workspace?.isConnected) && turn === openVersion) return direct(k, entrada);
  }
  // O atalho original cota e confirma uma matrícula por vez. A seleção
  // só troca os dados no Escolher e não reutiliza motivo ou token de envio.
  async function precoMatricula({ uf, municipio, cartorio }, fonte = "registradores_matricula") {
    const consulta = new URLSearchParams({ fonte, uf, municipio, cartorio });
    const r = await request("/app/consulta/nova/fontes/preco-cartorio?" + consulta);
    return r.preco?.total;
  }

  function pedirInteiroTeor(origem, { matricula, ...local }, pessoaId, fichaNaGaveta) {
    return open(4, origem, { ...local, valor: String(matricula), pessoaId, fichaNaGaveta });
  }

  async function pedirMatriculas(origem, imoveis, pessoaId, indice = 0, fichaNaGaveta) {
    const imovel = imoveis[indice];
    try {
      await open(0, origem, { ...imovel.pedido, pessoaId, fichaNaGaveta, valor: String(imovel.matricula), precoMatricula,
        tentar: () => pedirMatriculas(origem, imoveis, pessoaId, indice, fichaNaGaveta) });
    } catch (erro) {
      if (origem.isConnected) toast(erro.message, { estado: "falhou" });
      return;
    }
    const form = gaveta.el.querySelector("form#direct");
    const registro = form?.querySelector("#registry");
    if (!registro || !gaveta.el.open || gaveta.el.classList.contains("sai")) return;
    if (imoveis.length > 1) {
      const bloco = document.createElement("div");
      const label = document.createElement("label");
      label.htmlFor = "matriculaLote";
      label.textContent = "Matrícula do Resultado";
      const seletor = document.createElement("select");
      seletor.id = label.htmlFor;
      imoveis.forEach((item, i) => {
        const opcao = new Option("Matrícula " + item.matricula, String(i), false, i === indice);
        if (!item.cartorio) return seletor.append(opcao);
        const grupo = document.createElement("optgroup");
        grupo.label = item.cartorio;
        grupo.append(opcao);
        seletor.append(grupo);
      });
      const aviso = document.createElement("small");
      aviso.className = "apoio";
      aviso.textContent = "Confira e confirme cada matrícula separadamente.";
      seletor.onchange = () => pedirMatriculas(seletor, imoveis, pessoaId, Number(seletor.value), fichaNaGaveta);
      bloco.append(label, seletor, aviso);
      form.prepend(bloco);
    }
    const { uf, municipio, cartorio } = imovel.pedido || {};
    if (!uf || !municipio || !cartorio) {
      const aviso = document.createElement("p");
      aviso.className = "apoio";
      aviso.textContent = "Confira o município e o cartório antes de pedir a matrícula.";
      registro.after(aviso);
      return;
    }
  }

  // Buscas mistas aceitam nomes, números parciais e CNPJ alfanumérico.
  document.addEventListener(
    "input",
    (e) => {
      const el = e.target;
      if (
        e.isComposing ||
        !el.matches(
          "#caseSearch,#search,#findPerson,#target,#pfFind,#originFind,#leadFind,input[aria-label='Buscar no quadro']",
        )
      )
        return;
      // Uma máscara prematura decidiria entre CPF e telefone antes de
      // conhecer o número inteiro. A colagem com pontuação é preservada.
      if (el.matches("#target,#search,#findPerson")) {
        const tipo = window.EstudioAlvos?.reconhecer(el.value).tipo;
        if (tipo !== "cpf" && tipo !== "cnpj") return;
      }
      const v = el.value,
        raw = v.replace(/[.\s/-]/g, "");
      if (!/^\d{4,14}$/.test(raw) && !(/^[A-Za-z0-9]{12}\d{2}$/.test(raw) && !v.includes(" "))) return;
      if (!root.contains(el) && ![11, 14].includes(raw.length)) return;
      if (el.id === "caseSearch" && raw.length < 11) return;
      const next = FichaMascaras.formatar("documento", v);
      if (next.replace(/[.\s/-]/g, "") !== raw.toUpperCase()) return;
      const n = v.slice(0, el.selectionStart).replace(/[.\s/-]/g, "").length;
      if (next !== v) {
        el.value = next;
        let pos = 0,
          left = n;
        while (left && pos < next.length) if (/[a-z0-9]/i.test(next[pos++])) left--;
        el.setSelectionRange(pos, pos);
      }
    },
    true,
  );
  return { show, open, familias, consultarPessoa: familias.consultarPessoa, observarLotes, proximoPasso, verConsulta, paginaResultado, sairDaPagina };
};
