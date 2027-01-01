// O formulário só libera o envio da cotação correspondente aos dados visíveis.
export function criarAtalhos({ api, icone, esc, toast, gaveta, acompanhar, root, pending, request, motivos, other }) {
  const { el } = gaveta;
  const $ = (id) => el.querySelector("#" + id);
  const base = "/app/consultas/alvos/";
  const motor = "/app/consulta/nova/fontes/";
  const { formatarReais } = moedaEstudio;
  const centavos = (v) => v == null ? null : Math.round(v * 100);
  const texto = (s) => String(s || "").replace(/\s*(?:·|—)\s*/g, ", ");
  const node = (html) => {
    const template = document.createElement("template");
    template.innerHTML = html;
    return template.content;
  };
  let enviando = false;
  // O último motivo só recebe a etiqueta. A escolha continua sendo da pessoa.
  let ultimoMotivo;
  const motivoUsado = () => {
    try {
      ultimoMotivo ??= JSON.parse(document.getElementById("motivo-atalhos-dados")?.textContent || "{}").usado || "";
    } catch { ultimoMotivo = ""; }
    return ultimoMotivo;
  };
  const simbolosMotivo = ["dividas", "localizar", "integridade", "papel"];
  // Ordem dos atalhos. O inteiro teor (4) abre na segunda opção de Matrícula, com o formulário dela:
  // por isso as listas por posição abaixo deixam a quarta casa vazia.
  const keys = [
    "registradores_matricula",
    "confirmacao_veicular",
    "titular_telefone",
    "busca_cpf_por_nome",
    "registradores_certidao",
    "titular_email",
  ];

  const ufs = "AC AL AM AP BA CE DF ES GO MA MG MS MT PA PB PE PI PR RJ RN RO RR RS SC SE SP TO".split(" ");
  const source = (data, k) => data.itens.find((x) => x.chave === keys[k]);
  function abrir({ titulo, simbolo, apoio, voltar, selo, comMotivo }, corpo, pe, etapa = 0) {
    gaveta.abrir({ titulo, apoio, voltar, comMotivo, selo: selo || simbolo, etapa, corpo: node(corpo), pe: pe && node(pe) });
    return el.querySelector(".corpo").firstElementChild;
  }
  const vigente = (ancora) => el.open && ancora.isConnected && !el.classList.contains("sai");
  async function open(k, entrada) {
    const catalogo = typeof k === "object" ? k : null;
    const i = k === 4 ? 0 : k;
    const contexto = catalogo || { simbolo: other[i][0], titulo: other[i][1], pessoaId: entrada?.pessoaId, fichaNaGaveta: entrada?.fichaNaGaveta };
    // Um envio sem confirmação abre o Pedido Pendente no lugar do formulário.
    const token = sessionStorage.getItem(pending);
    const pendente = token && k !== 3;
    const carregando = catalogo || pendente ? null : gaveta.esperar({ nome: contexto.titulo, titulo: contexto.titulo, selo: contexto.simbolo, etapa: 0, comMotivo: true });
    try {
      if (pendente) return recuperar(token);
      if (catalogo) return escolher(contexto, { minimo: Number(document.body.dataset.minimo) || 10 }, null);
      const data = await api("/consultas?modo=atalhos");
      if (!vigente(carregando)) return;
      const oferta = source(data, k);
      if (oferta?.estado === "restrita")
        return abrir(contexto, `<div class="passo">${window.acessoRestrito(oferta)}</div>`, "");
      if (oferta?.deposito && !data.itens.some(f => f.disponivel && f.chave === "registradores_certidao"))
        return window.conhecerConsulta("matricula", { estado: "deposito" }, { gaveta });
      if (!source(data, k)?.disponivel && !(k === 0 && source(data, 4)?.disponivel))
        throw Error("Esta consulta está indisponível para a conta. Escolha outra fonte no catálogo.");
      escolher(contexto, data, i, k === 4 || (k === 0 && !source(data, 0)?.disponivel), entrada);
    } catch (e) {
      if (carregando) gaveta.falhar(carregando, e.message, () => open(k, entrada));
      else if (el.open) toast(e.message, { estado: "falhou" });
    }
  }
  const ddds = new Set(
    "11 12 13 14 15 16 17 18 19 21 22 24 27 28 31 32 33 34 35 37 38 41 42 43 44 45 46 47 48 49 51 53 54 55 61 62 63 64 65 66 67 68 69 71 73 74 75 77 79 81 82 83 84 85 86 87 88 89 91 92 93 94 95 96 97 98 99".split(
      " ",
    ),
  );
  const fieldsDirect = ["Matrícula ou CNM", "Placa do Veículo", "Telefone com DDD", "Nome Completo", "", "E-mail"];
  const entryExamples = ["12.345", "ABC1D23", "(19) 98888-0142", "Marina Teles Andrade", "", "nome@empresa.com.br"];
  const cleanSpaces = (v) => v.trim().replace(/\s+/gu, " ");
  const digits = (v) => v.replace(/\D/g, "");
  function telParts(v) {
    const n = digits(v),
      country = v.trim().startsWith("+") || (n.length > 11 && n.startsWith("55"));
    return [country, n.slice(country ? 2 : 0)];
  }
  function maskDirect(i, v) {
    if (i === 0)
      return v
        .trim()
        .replace(/(\d)\s+(?=\d)/g, "$1")
        .toUpperCase();
    if (i === 1 && /^[a-z0-9\s-]*$/i.test(v)) return v.replace(/[-\s]/g, "").toUpperCase();
    if (i === 2 && /^\s*(?:\+55)?[\d ().-]*$/.test(v)) {
      const [country, n] = telParts(v),
        subscriber = n.slice(2),
        cut = n.length > 10 ? 5 : 4;
      return (
        (country ? "+55 " : "") +
        (n ? "(" + n.slice(0, 2) : "") +
        (subscriber
          ? ") " + subscriber.slice(0, cut) + (subscriber.length > cut ? "-" + subscriber.slice(cut) : "")
          : "")
      );
    }
    if (i === 3) return v.replace(/’/g, "'").replace(/\s+/g, " ").trimStart();
    if (i === 5) return v.replace(/\s+/g, "").toLowerCase();
    return v;
  }
  function inputError(i, v, full) {
    if (!v) return "Preencha este campo.";
    if (i === 1)
      return /^[A-Z]{3}\d[A-Z0-9]\d{2}$/.test(v) ? "" : "Use três letras e complete como ABC1234 ou ABC1D23.";
    if (i === 2) {
      if (!/^(?:\+55 )?\(\d{2}\) \d{4,5}-\d{4}$/.test(v))
        return "Use DDD e número com 8 ou 9 dígitos. O código +55 é opcional.";
      const n = telParts(v)[1];
      if (!ddds.has(n.slice(0, 2))) return "Confira o DDD brasileiro de dois dígitos.";
      if (n.length === 11 && n[2] !== "9") return "O celular com 9 dígitos começa com 9.";
      if (n.length === 10 && !/[2-5]/.test(n[2]))
        return "Confira o número fixo ou complete os 9 dígitos do celular.";
      return "";
    }
    if (i === 3) {
      if (v.length > 120) return "O limite é de 120 caracteres.";
      if (!/^[\p{L}]+(?:[-'][\p{L}]+)*\.?(?: [\p{L}]+(?:[-'][\p{L}]+)*\.?)*$/u.test(v))
        return "Use letras, acentos, espaços, hífen, ponto ou apóstrofo.";
      return v.split(" ").filter((x) => !["da", "de", "do", "das", "dos", "e"].includes(x.toLowerCase()))
        .length >= 2
        ? ""
        : "Inclua pelo menos um sobrenome.";
    }
    // A mesma regra do servidor: até 120 caracteres, um @ e um domínio com ponto.
    if (i === 5) {
      if (v.length > 120) return "O limite é de 120 caracteres.";
      return /^[^\s@]+@(?:[a-z0-9](?:[a-z0-9-]*[a-z0-9])?\.)+[a-z]{2,63}$/i.test(v) ? "" : "Use um endereço como nome@exemplo.com.br.";
    }
    if (v.length > 40 || !/^([A-Za-z0-9]+[.\/-])*[A-Za-z0-9]+$/.test(v) || !/[1-9]/.test(v))
      return "Confira a matrícula. Use letras, números e separadores como ponto, barra ou hífen.";
    const n = digits(v);
    if (!/[a-z]/i.test(v)) {
      if (n.length === 16 && Number(n.slice(0, 6)) && Number(n.slice(7, 14))) {
        if (BigInt(n) % 97n === 1n) return "";
        if (!full && Number(n) > 9999999) return "Os dígitos verificadores do CNM não conferem.";
      }
      if (!full && n.replace(/^0+/, "").length > 7)
        return "Para visualizar, use até 7 dígitos ou o CNM completo de 16 dígitos.";
    }
    return "";
  }
  // O consumo da linha vai no selo canônico (estudio-consumo.js). Sem preço conhecido, fica o texto.
  function precoOpcao(f, coberta = !!(f.cota && !f.cota.cheia), valor = f.valor, exato = false) {
    if (f.pendente) return "Em andamento";
    if (!f.disponivel) return f.estado === "manutencao" ? "Em manutenção" : "Indisponível";
    return window.seloFonteEstudio(f, { coberta, valor, exato }) || "A cotar";
  }
  // Sem gasto: o selo é de cota ou de grátis, sem preço ao lado.
  const semGasto = preco => !!preco.querySelector(".seloConsumo") && !preco.querySelector(".seloPago");
  const cartorioFonte = f => !!f?.cota?.cartorio || /^(pesquisa_previa_bens|registradores_)/.test(f?.chave || "");
  function opcao(f, selecionada, subtitulo) {
    const logo = f.marca?.logo ? '<img alt="" src="' + esc(f.marca.logo) + '">' : "";
    const titulo = tituloEstudio(f.nome).replace(/\bE-Mail(s?)\b/g, "E-mail$1");
    if (f.estado === "restrita") return `<div class="op odLinhaRestrita odLinhaPedir" data-fonte="${esc(f.chave)}">
      <span class="odCadeado" role="img" aria-label="Restrita">${window.iconeEstudio("cadeado")}</span>
      <span class="marca" aria-hidden="true">${logo || categoriasEstudio.icone(f.icone || "doc")}</span>
      <span><b>${esc(texto(titulo))}</b><span class="apoio">${esc(texto(subtitulo))}</span></span>
      ${window.acessoRestrito(f)}</div>`;
    if (f.estado === "deposito") return `<div class="op odLinhaRestrita odLinhaPedir" data-fonte="${esc(f.chave)}">
      <span class="odCadeado" role="img" aria-label="Fechada">${window.iconeEstudio("cadeado")}</span>
      <span class="marca" aria-hidden="true">${logo || categoriasEstudio.icone(f.icone || "doc")}</span>
      <span><b>${esc(texto(titulo))}</b><span class="apoio">Abre com o Primeiro Depósito</span></span>
      ${document.body.dataset.titular !== "0" ? `<span class="odAcessoRestrito"><a class="odBotao depositar" href="/app/investigacao/estudio#conta/saldo/depositar"
        aria-label="Depositar para abrir ${esc(texto(titulo))}">Depositar</a></span>` : ""}</div>`;
    return `<button type="button" class="op${f.recomendada ? " recomendada" : ""}" data-fonte="${esc(f.chave)}"
      aria-pressed="${selecionada}" ${f.disponivel ? "" : "disabled"}>
      <span class="marca" aria-hidden="true">${logo || categoriasEstudio.icone(f.icone || "doc")}</span>
      <span><b>${esc(texto(titulo))}</b>${f.recomendada ? '<span class="recomenda">Recomendada</span>' : ""}
        <span class="apoio">${esc(f.salva?.data || texto(subtitulo))}</span></span>
      <span class="pr">${precoOpcao(f)}</span>${f.salva ? '<span class="creditoJaTem">' + seloValor("ok", "Já Tem") + "</span>" : ""}<span class="ck" aria-hidden="true">✓</span>
    </button>`;
  }
  function linhaPacote(grupo, primeiraOpcional) {
    const { chave, arte, nome, disponivel, marcada, salva } = grupo;
    const data = salva?.data ? "Consultado em " + salva.data + ". " : "";
    const descricao = salva ? data + "Não cobra de novo." : grupo.descricao;
    const classe = salva ? " consultada" : grupo.falta === false ? " recente" : "";
    // No celular vale o subtítulo curto, para a linha caber sem cortar.
    const curta = !salva && grupo.curta && grupo.curta !== descricao;
    const apoio = curta ? `<span class="apoioLongo">${esc(descricao)}</span><span class="apoioCurto">${esc(grupo.curta)}</span>` : esc(descricao);
    return `${grupo.antes || (primeiraOpcional ? "<h3>Pode Somar</h3>" : "")}
      <button type="button" class="op${classe}" data-familia="${esc(chave)}"
        aria-pressed="${marcada}" ${disponivel ? "" : "disabled"}>
        <span class="marca">${arte}</span><span><b>${esc(nome)}</b><span class="apoio">${apoio}</span></span>
        <span class="pr">${salva ? "Já Tem" : ""}</span><span class="ck" aria-hidden="true">✓</span>
      </button>`;
  }

  // O acompanhamento tem uma linha por família. Veículos e o cartório entram juntos em Bens.
  function familiasDoEnvio(grupos) {
    const porFamilia = new Map();
    for (const g of grupos) {
      const familia = g.familia || g.chave, fontes = g.fontes.map(x => x.chave);
      const atual = porFamilia.get(familia);
      if (!atual) porFamilia.set(familia, { familia, titulo: g.nome, simbolo: g.simbolo, fontes });
      else Object.assign(atual, { titulo: "Bens", simbolo: "home", fontes: [...new Set([...atual.fontes, ...fontes])] });
    }
    return [...porFamilia.values()];
  }

  // Os mesmos requisitos, máscaras e opções da tela de Consultas. Campos desmarcados
  // ficam fora do pedido, inclusive quando se repete uma chave em mais de uma fonte.
  function camposDosAlvos(form, contexto, marcadas) {
    const alvos = [...form.querySelectorAll("[data-campos]")];
    // São os dados que executarFontes envia a PrivCpfDataService::lembrarIdentidade.
    const persistidos = new Set(["nome", "birthdate", "nome_mae", "nome_pai", "uf_nascimento", "uf", "titulo_eleitoral",
      "rg", "rg_digito", "rg_expedicao", "orgao_expedidor", "uf_rg", "cin_expedicao", "genero", "estado_civil", "nacionalidade"]);
    const grupos = alvos.map((grupo, pos) => {
      const campos = [];
      const titulo = document.createElement("h3");
      grupo.append(titulo);
      const ficha = contexto.encontrados[pos];
      const chaves = new Set(contexto.itens.flatMap(x => x.campos[pos]));
      for (const chave of chaves) {
        const def = CamposConsulta.definicaoDe(chave);
        if (!def) continue;
        const opcoes = chave === "imovel_prefeitura" ? JSON.parse(document.getElementById("consultasAssets").dataset.prefeituras)
          : def.mascara === "uf" ? CamposConsulta.UFS.map(uf => ({ valor: uf, label: uf })) : def.opcoes;
        const label = document.createElement("label");
        label.textContent = chave === "birthdate" ? "Data de Nascimento" : tituloEstudio(def.label).replace(/^Sql /, "SQL ");
        const campo = document.createElement(opcoes ? "select" : "input");
        campo.id = "alvo-" + pos + "-" + chave;
        label.htmlFor = campo.id;
        campo.required = !def.opcional;
        if (opcoes) {
          campo.add(new Option("Escolha", ""));
          for (const x of opcoes) if (x.valor) campo.add(new Option(x.label, x.valor));
        } else {
          campo.type = def.tipo || "text";
          campo.placeholder = def.placeholder || "";
          if (def.inputMode) campo.inputMode = def.inputMode;
          if (campo.type === "date") {
            campo.min = CamposConsulta.DATA_MINIMA;
            campo.max = CamposConsulta.dataHojeIso();
          } else if (campo.type === "number") {
            campo.min = def.min;
            campo.max = def.max();
          } else {
            campo.maxLength = def.maxLength || def.max || 200;
            campo.oninput = e => { if (!e.isComposing) CamposConsulta.aplicarMascaraEntrada(campo, chave); };
          }
        }
        campo.value = ficha.dados_pf?.[chave] || ficha[chave] || "";
        if (contexto.familia && chave === "uf") {
          label.firstChild.textContent = "Estado da Consulta";
          campo.value = ficha.uf || "";
        }
        const ajuda = document.createElement("small");
        ajuda.id = campo.id + "-erro";
        ajuda.className = "apoio aviso";
        campo.setAttribute("aria-describedby", ajuda.id);
        const entrada = document.createElement("span");
        entrada.className = "entradaPedido";
        const selo = document.createElement("span");
        selo.textContent = "Da Ficha";
        selo.className = "daFicha";
        selo.setAttribute("aria-hidden", "true");
        entrada.append(campo, selo);
        campo.dataset.rotulo = chave === "birthdate" ? "Data" : label.textContent;
        label.append(entrada, ajuda);
        grupo.append(label);
        const original = contexto.regiaoDaFicha && Object.hasOwn(contexto.regiaoDaFicha, chave)
          ? contexto.regiaoDaFicha[chave] : campo.value;
        campos.push({ chave, campo, label, ajuda, selo, inicial: original?.trim() });
      }
      const nota = document.createElement("p");
      nota.className = "caixaPedido";
      nota.textContent = "Guardamos na ficha para a próxima vez.";
      grupo.append(nota);
      return { campos, titulo, nota, ficha };
    });
    return () => {
      const dados = alvos.map(() => ({}));
      const itens = marcadas();
      let validos = true;
      grupos.forEach(({ campos, titulo, nota, ficha }, pos) => {
        const fontes = itens.filter(x => x.campos[pos].length);
        const chaves = new Set(fontes.flatMap(x => x.campos[pos]));
        // Um campo preenchido pela própria escolha segue no pedido sem aparecer.
        const ocultos = contexto.camposOcultos || new Set();
        const visiveis = campos.filter(c => chaves.has(c.chave) && !ocultos.has(c.chave));
        const n = visiveis.length;
        titulo.hidden = !n;
        if (n) {
          const nome = contexto.pacote && fontes[0].chave === "cnd_federal"
            ? "Certidão Federal" : texto(tituloEstudio(fontes[0].nome));
          const artigo = /^(Certidão|CND|Consulta|Pesquisa|Busca|Situação)(?!\p{L})/iu.test(nome) ? "A" : "O";
          const quem = fontes.length > 1 ? "As fontes pedem" : /^(Imóveis|Endereços)\b/i.test(nome)
            ? `Os ${nome} pedem` : `${artigo} ${nome} pede`;
          titulo.textContent = `${quem} ${n} ${n === 1 ? "dado" : "dados"}`;
        }
        nota.hidden = ficha.tipo_pessoa !== "PF" || !visiveis.some(c => !c.inicial) ||
          !visiveis.every(c => persistidos.has(c.chave));
        for (const { chave, campo, label, ajuda, selo, inicial } of campos) {
          label.hidden = !chaves.has(chave) || ocultos.has(chave);
          if (!chaves.has(chave)) continue;
          const valor = campo.value.trim();
          selo.hidden = !inicial || valor !== inicial;
          const erro = campo.type === "date" && valor && !CamposConsulta.dataCivilValida(valor)
            ? "Confira a data informada." : CamposConsulta.validarCampo(chave, valor);
          ajuda.textContent = erro;
          ajuda.hidden = !erro;
          const invalido = !!erro || !campo.validity.valid || (campo.required && !valor);
          campo.setAttribute("aria-invalid", String(invalido));
          if (invalido) validos = false;
          if (valor) dados[pos][chave] = valor;
        }
      });
      return validos ? dados : null;
    };
  }

  function escolher(contexto, data, i, inteiro, entrada) {
    const catalogo = i === null;
    const cartorio = i === 0;
    const nome = i === 3;
    const notas = [
      "O pedido fica associado à empresa da conta. Após o protocolo, o ato registral não permite estorno.",
      "O pedido fica associado à empresa da conta. Isso não indica que a empresa seja proprietária.",
      "O titular encontrado entra em Pessoas.",
      "Compare as datas de nascimento para distinguir pessoas com o mesmo nome.",
      "",
      "A base liga cadastros ao e-mail. Confira antes de tratar alguém como titular.",
    ];
    const pacote = contexto.pacote;
    // Completar Ficha pede o motivo como as fontes avulsas.
    const completarFicha = !!contexto.completarFicha;
    const pedirMotivo = !pacote || completarFicha;
    const rural = contexto.familia === "rural";
    const opcoes = catalogo ? pacote || contexto.itens : cartorio ? [source(data, 0), source(data, 4)] : [];
    const campo = catalogo ? "" : `
      <div><label for="sp">${fieldsDirect[i]}</label>
        <input id="sp" required spellcheck="false" aria-describedby="fieldHint"
          autocapitalize="${["characters", "characters", "off", "words", "", "off"][i]}"
          ${i === 2 ? 'type="tel" inputmode="tel"' : i === 5 ? 'type="text" inputmode="email"' : 'type="text"'} placeholder="Ex. ${entryExamples[i]}">
        <small id="fieldHint" class="apoio" aria-live="polite"></small></div>
      ${cartorio ? `<div class="cityRow"><div><label for="region">UF</label>
          <select id="region" required><option value="">UF</option>${ufs.map(x => "<option>" + x + "</option>").join("")}</select></div>
        <div><label for="town">Município</label><select id="town" required disabled><option value="">Escolha a UF</option></select></div></div>
        <div><label for="registry">Nº do Registro de Imóveis</label>
          <select id="registry" disabled required><option value="">Escolha o município</option></select></div>` : ""}`;
    const motivoAceito = m => m.length >= data.minimo && m.length <= 2000 && /\p{L}/u.test(m);
    // O motivo já respondido fica numa linha com Trocar e a etapa Justificar não aparece.
    const respondido = pedirMotivo && (contexto.motivoCaso ||
      (motivoAceito(contexto.motivoInicial || "") ? contexto.motivoInicial : ""));
    const linhaMotivo = respondido && !contexto.motivoCaso ? `<div class="motivoCaso" id="motivoCaso">
      <span class="pessoaDados"><span class="apoio">Motivo da Consulta</span><b>${esc(respondido)}</b></span>
      <button type="button" class="odLink acaoFicha" id="trocarMotivo">Trocar</button></div>` : "";
    const f = abrir(contexto, `
      <form class="passo${contexto.familia ? " escolhaFamilia" : ""}${pacote ? " motivoPrimeiro" : ""}${completarFicha ? " completarFicha" : ""}${contexto.creditoCompleto ? " escolhaCreditoCompleto" : ""}" id="direct" novalidate autocomplete="off">
        ${catalogo ? contexto.alvosHtml : ""}${linhaMotivo}
        ${opcoes.length ? `<h3>${cartorio ? "Qual documento você quer?" : esc(contexto.pergunta || "O que você quer consultar?")}</h3>
          <div id="options">${pacote ? pacote.map((g, j) => linhaPacote(g, g.opcional && !pacote[j - 1]?.opcional)).join("")
            : opcoes.map((x, j) => x ? (x.salva && !opcoes[j - 1]?.salva ? '<h3 class="creditoGrupoSalvo">Você Já Tem</h3>' : "") +
              opcao(x, catalogo ? (x.marcada ?? true) : +inteiro === j,
                cartorio ? ["Imagem do registro em PDF", "Documento assinado pelo cartório"][j] : x.descricao) : "").join("")}</div>` : ""}
        ${campo}${contexto.extra || ""}
        <div id="justificar">${!pedirMotivo ? "" : `<h3 id="pergunta">Para que é esta consulta?</h3>
          <div class="motivosConsulta" role="group" aria-labelledby="pergunta">
            ${motivos.map((m, j) => `<button type="button" class="odOpcao" data-motivo="${esc(m)}" aria-pressed="false">
              <span class="odOpcaoIcone"></span><span><b>${esc(m)}</b>${m === motivoUsado() ? '<span class="apoio">Usado por Último</span>' : ""}</span></button>`).join("")}
          </div>`}
          <div id="outro" hidden><label for="why">Motivo da Consulta</label>
            <textarea id="why" maxlength="2000" rows="2" aria-describedby="whyHint" placeholder="Explique por que precisa destes dados"></textarea>
            <small id="whyHint" class="apoio"></small></div>
          ${!pedirMotivo ? "" : `<div class="resumoEscolha" id="resumoPedido"><span class="pessoaDados"><b></b><span class="apoio"></span></span>
            <button type="button" class="odLink acaoFicha" id="editarPedido">Editar</button></div>`}
        </div>
        ${pacote ? "" : `<p class="apoio${cartorio ? " notaCartorio" : ""}" id="nota">${catalogo ? contexto.nota : notas[i]}</p>`}
      </form>`, `
      <div id="erroPedido" role="alert" hidden></div>
      <div id="rodapePedido"><button type="submit" form="direct" id="sendOrder" disabled>Consultar</button></div>`);
    const sp = $("sp"), hint = $("fieldHint"), botao = $("sendOrder"), erro = $("erroPedido");
    const botoes = [...f.querySelectorAll(".op")];
    const destino = $("rodapePedido"), motivoCaso = $("motivoCaso");
    const pessoa = f.querySelector(".pessoaEscolhida .pessoaDados b")?.textContent;
    const cadastrar = $("nomeCadastro"), descobrir = $("descobrir");
    if (contexto.familia && !pacote) botoes.forEach((b, j) => {
      if (b.matches("button") && !opcoes[j].marca?.logo) b.querySelector(".marca").innerHTML = categoriasEstudio.icone(opcoes[j].icone);
    });
    const servico = () => cartorio && inteiro ? 4 : i;
    // Descobrir o Estado passa por Justificar com a própria fonte, sem a seleção de tribunais.
    let descobrindo = false;
    const selecionadas = () => descobrindo ? [contexto.oferta] : catalogo ? opcoes.filter((x, j) => botoes[j]?.getAttribute("aria-pressed") === "true") : [source(data, servico())];
    const fontesDe = lista => pacote ? [...new Set(lista.flatMap(g => g.fontes))] : lista;
    const marcadas = () => fontesDe(selecionadas());
    const lerCampos = catalogo ? camposDosAlvos(f, contexto, marcadas) : null;
    function complementos(soEstado = false) {
      const dados = soEstado ? [{}] : lerCampos();
      if (dados && cadastrar) dados[0].nome = cleanSpaces(cadastrar.value);
      return dados;
    }
    const motivo = () => {
      if (motivoCaso && !motivoCaso.hidden) return respondido;
      const escolha = !pedirMotivo ? contexto.motivoInicial : f.querySelector('#justificar [aria-pressed="true"]')?.dataset.motivo;
      return escolha === "Outro" ? cleanSpaces($("why").value) : escolha || "";
    };
    // Sem motivo respondido, Escolher só confere os dados. A cotação e o envio ficam em Justificar.
    const justificando = () => f.dataset.etapa === "justificar";
    // Sem nada marcado vale a lista inteira, para a barra de etapas não mudar à toa.
    const dispensado = (lista = marcadas()) => pedirMotivo && !justificando() &&
      !!contexto.dispensaMotivo?.(lista.length ? lista : contexto.itens);
    const precisaMotivo = lista => pedirMotivo && !dispensado(lista) && (!motivoCaso || motivoCaso.hidden);
    const continua = () => precisaMotivo() && !justificando();
    let versao = 0, timer, confirmado;
    // Preço do cartório que veio do resultado. Vale até a pessoa mudar os dados.
    let edicao = 0, previaCartorio = null;
    let custoAtual = null;
    window.pedidoGuardadoEstudio = null; // Outro pedido aberto substitui o guardado.
    // Sem saldo, a pessoa sai para depositar. O formulário volta inteiro depois, com uma nova
    // cotação: nada é enviado sem outra confirmação. Fica só na memória desta página.
    function guardar(e) {
      if (!e.target.closest(".pixPedido")) return;
      const partes = [erro, destino];
      window.pedidoGuardadoEstudio = {
        titulo: contexto.titulo, simbolo: contexto.simbolo, pessoa,
        custo: destino.contains(e.target) ? custoAtual : null,
        retomar() {
          window.pedidoGuardadoEstudio = null;
          gaveta.abrir({ titulo: contexto.titulo, apoio: contexto.apoio, voltar: contexto.voltar, selo: contexto.selo || contexto.simbolo, etapa: 0, corpo: f });
          el.querySelector(".pe").replaceChildren(...partes);
          el.querySelector(".pe").hidden = false;
          if (justificando()) justificarPedido(descobrindo);
          else atualizar();
        },
      };
    }
    // Os preços por opção e a cotação da seleção chegam com a gaveta aberta.
    // Até a resposta, o valor estimado fica sob o brilho do esqueleto.
    let precos = contexto.precos, pendente = false;
    function brilho() {
      botoes.forEach((b, j) => b.querySelector(".pr")?.toggleAttribute("data-conferindo",
        !!(precos && opcoes[j]?.disponivel) || (pendente && b.ariaPressed === "true")));
      $("porCodigo")?.querySelector(".pr").toggleAttribute("data-conferindo", !!precos);
      const faixa = destino.querySelector(".precoFaixa");
      if (!faixa) return;
      faixa.setAttribute("aria-busy", String(pendente));
      for (const valor of faixa.querySelectorAll("dd, .precoAviso > *")) valor.toggleAttribute("data-conferindo", pendente);
    }
    function aviso(mensagem = "") {
      erro.textContent = texto(mensagem);
      erro.hidden = !mensagem;
    }
    let loading = 0;
    async function loadPlaces(city) {
      const seq = ++loading;
      const town = $("town"),
        registry = $("registry"),
        region = $("region").value;
      if (!city) {
        town.disabled = true;
        town.replaceChildren(new Option("Escolha a UF", ""));
      }
      registry.disabled = true;
      registry.replaceChildren(new Option("Escolha o município", ""));
      aviso();
      if (!region || (city && !town.value)) return;
      const target = city ? registry : town;
      target.replaceChildren(new Option("Carregando…", ""));
      const query = new URLSearchParams({
        uf: region,
        fonte: source(data, servico()).chave,
      });
      if (city) query.set("municipio", town.value);
      try {
        const r = await request(
          "/app/consulta/nova/fontes/" + (city ? "cartorios" : "municipios") + "-cartorio?" + query,
        );
        if (!target.isConnected || seq !== loading) return;
        const list = city ? r.cartorios : r.municipios;
        if (!list?.length)
          throw Error(
            "Não há opções disponíveis para este serviço. Confira a localidade ou tente novamente.",
          );
        target.replaceChildren(
          new Option(city ? "Escolha o cartório" : "Escolha o município", ""),
          ...list.map((x) => (city ? new Option(x.rotulo, x.numero) : new Option(x, x))),
        );
        target.disabled = false;
        return true;
      } catch (e) {
        if (seq === loading && target.isConnected) {
          target.replaceChildren(new Option("Sem opções", ""));
          aviso(e.message);
        }
      }
    }
    const motivoValido = () => dispensado() || motivoAceito(motivo());
    function nomeValido() {
      return !cadastrar || (cleanSpaces(cadastrar.value).length >= 2 && /\p{L}/u.test(cadastrar.value));
    }
    function validarDados() {
      if (descobrindo) return nomeValido();
      if ((catalogo && !complementos()) || !marcadas().length || !nomeValido()) return false;
      if (contexto.familia && marcadas().some(x => x.campos[0].some(k => {
        const def = CamposConsulta.definicaoDe(k);
        return !def || (def.controle === "lista" && k !== "imovel_prefeitura");
      }))) {
        aviso(contexto.fixa ? "Esta fonte exige dados adicionais que ainda não estão disponíveis aqui." :
          "Preencha os outros dados no formulário completo.");
        return false;
      }
      if (sp) {
        const v = cleanSpaces(sp.value.normalize("NFC"));
        const erroCampo = inputError(i, v, inteiro);
        const ruim = erroCampo && (sp.dataset.seen || (i === 1 && v.length >= 7));
        hint.textContent = ruim ? erroCampo : !erroCampo ? "Formato válido" : [
          "Use o número do registro ou o CNM de 16 dígitos.",
          "Aceita placa antiga e Mercosul.",
          "Fixo ou celular, com ou sem +55.",
          "Mantenha os acentos e inclua o sobrenome.",
          "",
          "O endereço inteiro, com o domínio.",
        ][i];
        hint.classList.toggle("aviso", !!ruim);
        sp.setAttribute("aria-invalid", String(!!ruim));
        if (erroCampo || (cartorio && !$("registry").value)) return false;
      }
      return true;
    }
    const validar = () => validarDados() && motivoValido();

    // Cada preço pertence a uma fonte. Na seleção manual uma fonte compartilhada
    // só soma na primeira família marcada, assim como no pedido.
    function precoFamilia(grupo, selecionadas, cotacao) {
      // Os cartórios do Completar Ficha são alternativas. Cada UF mostra o próprio preço.
      if (grupo.cartorio) selecionadas = selecionadas.filter(s => s === grupo || !s.cartorio);
      if (grupo.salva) return "Já Tem";
      if (!grupo.disponivel) return grupo.pendente ? "Em andamento" : "Indisponível";
      const pos = selecionadas.indexOf(grupo);
      const anteriores = fontesDe(pos < 0 ? selecionadas : selecionadas.slice(0, pos));
      const novas = grupo.fontes.filter(fonte => !anteriores.includes(fonte));
      if (!novas.length) return "Incluída";
      const precos = pos < 0 ? null : cotacao?.precos_por_fonte_reais;
      // A família leva o selo da fonte que manda no consumo: cota, cartório na cota ou grátis.
      const comCota = novas.find(fonte => fonte.cota && !fonte.cota.cheia && (fonte.valor > 0 || fonte.cota.cartorio));
      const selo = (total, minimo = false, exato = false) => window.seloFonteEstudio(comCota || { valor: total }, {
        coberta: !!comCota && (!total || comCota.cota.cartorio), valor: total, minimo, exato,
      }) || "A cotar";
      if (precos && novas.every(fonte => Number.isFinite(precos[fonte.chave]))) {
        const total = novas.reduce((s, fonte) => s + centavos(precos[fonte.chave]), 0);
        return selo(total / 100, false, true);
      }
      const linhas = window.estimarCotaConsultas(contexto.celulas([...anteriores, ...novas])).linhas.slice(anteriores.length);
      if (linhas.some(l => l.preco == null)) return comCota?.cota.cartorio ? selo(null) : "A cotar";
      const total = linhas.reduce((s, linha) => s + linha.preco, 0);
      return selo(total / 100, novas.some(fonte => fonte.minimo));
    }

    function sugerirRetirada(itens, saldo, cotacao) {
      if (!catalogo || itens.length < 2) return;
      // Reaplicar a franquia à seleção menor. Tirar uma fonte pode liberar uma
      // unidade para outra ou mudar o bloco de tribunais do mesmo documento.
      const valor = item => fontesDe([item]).reduce((s, fonte) =>
        s + (cotacao?.precos_por_fonte_reais?.[fonte.chave] ?? fonte.valor), 0);
      for (const item of [...itens].sort((a, b) => valor(b) - valor(a))) {
        const restantes = fontesDe(itens.filter(x => x !== item));
        const previa = window.estimarCotaConsultas(contexto.celulas(restantes));
        if (previa.aCotar || restantes.some(x => x.minimo) || previa.total > saldo) continue;
        const tirar = document.createElement("button");
        tirar.type = "button";
        const opcao = botoes[opcoes.indexOf(item)];
        const nome = opcao.querySelector("b").textContent;
        const por = previa.total ? "por " + formatarReais(previa.total / 100) : "pela Cota";
        const rotulo = `Tirar ${nome} e Consultar ${por}`;
        tirar.textContent = rotulo;
        if (rotulo.length > 44) {
          tirar.title = rotulo;
          tirar.setAttribute("aria-label", rotulo);
          tirar.textContent = `Tirar ${nome}, ${previa.total ? formatarReais(previa.total / 100) : "Na Cota"}`;
        }
        // O clique refaz a cotação. Só o botão de confirmar pode executar.
        tirar.onclick = () => {
          opcao.click();
          (justificando() ? el.querySelector("h2") : opcao).focus();
        };
        return tirar;
      }
    }

    function totais(cotacao, falhou = false) {
      cotacao ??= previaCartorio;
      const itens = marcadas();
      const celulas = catalogo ? contexto.celulas(itens) : itens.map(x => ({
        alvo: 0,
        valor: centavos(nome ? data.precoNome : x.valor),
        cota: nome ? data.cotaNome : x.cota,
      }));
      const estimativa = window.estimarCotaConsultas(celulas);
      // A última unidade pode cobrir só parte da seleção. A cotação vence a estimativa local.
      const selecao = selecionadas();
      if (descobrindo) {
        // As opções de Escolher ficam como estavam.
      } else if (pacote) {
        pacote.forEach((g, j) => {
          const preco = botoes[j].querySelector(".pr");
          preco.innerHTML = precoFamilia(g, selecao, cotacao);
          preco.toggleAttribute("data-cota", semGasto(preco));
        });
      } else if (catalogo) {
        const cobertas = new Map();
        if (cotacao?.franquia_por_fonte) {
          for (const { chave, alvos } of cotacao.franquia_por_fonte) cobertas.set(chave, alvos);
        } else {
          estimativa.linhas.forEach((linha, pos) => {
            if (!linha.coberta) return;
            const chave = celulas[pos].chave;
            cobertas.set(chave, (cobertas.get(chave) || 0) + 1);
          });
        }
        opcoes.forEach((item, j) => {
          const n = cobertas.get(item.chave) || 0;
          const parcial = n && n < celulas.filter(c => c.chave === item.chave).length;
          const cotado = cotacao?.precos_por_fonte_reais?.[item.chave];
          const valor = cotado ?? item.valor;
          if (["restrita", "deposito"].includes(item.estado)) return;
          const preco = botoes[j]?.getAttribute("aria-pressed") === "true" ? precoOpcao(item, n > 0, valor, cotado != null) : precoOpcao(item);
          botoes[j].querySelector(".pr").innerHTML = rural && item.disponivel && Number.isFinite(valor)
            ? window.seloFonteEstudio(item, { coberta: valor === 0 && !!item.cota, valor, minimo: false })
            : parcial ? "Cota Parcial" : preco;
        });
      }
      // A cotação do Catálogo diz quantas fichas cada consulta alcança. Sem ela, vale a contagem local.
      const alcance = contexto.catalogo ? new Map(cotacao?.fontes_resumo?.map(x => [x.chave, x.aplicaveis])) : new Map();
      const n = pacote && !descobrindo ? selecao.length
        : celulas.filter(c => !alcance.has(c.chave)).length + [...alcance.values()].reduce((a, b) => a + b, 0);
      const valor = cotacao ? Number(cotacao.custo_total_reais) :
        cartorio || estimativa.aCotar || itens.some(x => x.minimo) ? null : estimativa.total / 100;
      const saldo = centavos(cotacao?.saldo_disponivel_reais ?? (document.body.dataset.saldo || null));
      const custo = custoAtual = centavos(valor);
      const unidades = cotacao?.franquia_unidades ?? cotacao?.franquia_celulas_cobertas ??
        (nome && data.cotaNome && !data.cotaNome.cheia ? data.cotaNome.peso || 1 : estimativa.unidades);
      const porEixo = cotacao?.franquia_por_eixo ?? estimativa.porEixo;
      const eixo = porEixo.consultas > 0 ? "consultas" : Object.keys(porEixo).find(k => porEixo[k] > 0);
      // A cota esgotada de um eixo continua explicando o excedente mesmo
      // quando outros tipos do pacote ainda têm unidades disponíveis.
      const cheia = celulas.find(c => c.cota?.cheia && !porEixo[c.cota.eixo])?.cota;
      const cota = cotacao?.cota ?? cheia ?? celulas.find(c => c.cota && (!eixo || c.cota.eixo === eixo))?.cota;
      const falta = !descobrindo && f.querySelector("[data-campos] label:not([hidden]) [aria-invalid=true]");
      let impedimento = "";
      if (falta) {
        const campo = falta.dataset.rotulo;
        const artigo = /^(Data|UF|Cidade|Placa|Razão)\b/.test(campo) ? "a" : "o";
        impedimento = `Preencha ${artigo} ${campo} para Continuar`;
      } else if (sp && inputError(i, cleanSpaces(sp.value.normalize("NFC")), inteiro)) {
        impedimento = "Preencha " + ["a Matrícula", "a Placa", "o Telefone", "o Nome", "", "o E-mail"][i] + " para Continuar";
      } else if (cartorio && !$("registry").value) {
        impedimento = "Preencha o Cartório para Continuar";
      } else if (!nomeValido()) {
        impedimento = "Preencha o Nome para Continuar";
      } else if (motivoCaso && !motivoCaso.hidden && !motivoValido()) {
        impedimento = "Troque o Motivo para Continuar";
      } else if (justificando() && !motivoValido()) {
        impedimento = $("outro").hidden ? "Escolha o Motivo" : "Escreva o Motivo";
      }
      if ((completarFicha || contexto.creditoCompleto) && !itens.length) impedimento = "Marque o que Consultar";
      // No Completar Ficha o botão conta as fontes, não as famílias.
      const acao = descobrindo ? "Descobrir o Estado" : completarFicha ? "Consultar " + itens.length + (itens.length === 1 ? " Fonte" : " Fontes") : contexto.creditoCompleto ? "Consultar " + itens.length + (itens.length === 1 ? " Base" : " Bases") : undefined;
      const uso = unidades > 0 && !cota?.cheia ? porEixo[cota?.eixo] ?? unidades : 0;
      // Cartório escolhido: o rodapé avisa que o valor inclui o cartório. A barra mostra a cota
      // principal da escolha depois deste pedido.
      const comCartorio = cartorio || selecao.some(g => g.cartorio) || itens.some(cartorioFonte);
      const nota = comCartorio ? "O Valor Inclui o que o Cartório Cobra" : "";
      const consumo = window.consumoDepoisEstudio({ cota, uso, sobram: cotacao?.cap_gratuito?.sobram });
      const pe = rodapePedidoEstudio({
        botao, acao, quantidade: completarFicha ? Math.min(n, 1) : n, custo, saldo, cota, uso, prazo: texto(cotacao?.prazo), nota, consumo,
        escolhidas: completarFicha ? itens.length : n,
        impedimento: falhou ? "Conferir Valor Novamente" : impedimento,
        alternativa: () => sugerirRetirada(selecao, saldo, cotacao),
      });
      destino.replaceChildren(pe);
      const pix = pe.querySelector(".pixPedido");
      if (pix) pix.id = "pixPedido";
      if (pendente && !impedimento && !botao.hidden && n) botao.textContent = "Conferindo Valor…";
      if (continua() && !impedimento && !falhou && n) botao.textContent = "Continuar";
      // Com uma única escolha o preço do botão já é o da própria opção.
      // Preserve os valores individuais ao comparar opções ou explicar o Pix.
      for (const opcao of botoes) {
        const preco = opcao.querySelector(".pr");
        // A linha restrita não tem preço nem seleção.
        if (!preco) continue;
        preco.hidden = !completarFicha && !contexto.creditoCompleto && !precisaMotivo() && selecao.length === 1 && opcao.ariaPressed === "true" && !impedimento && !pix && !falhou
          && (custo != null || semGasto(preco));
      }
      if (rural && $("porCodigo")) {
        const grupo = $("porCodigo");
        const padrao = botoes.find(b => b.matches("button:enabled") && b.dataset.fonte !== "sigef_parcelas");
        const preco = grupo.querySelector(".pr");
        preco.hidden = grupo.ariaPressed === "true" || !padrao;
        preco.innerHTML = padrao?.querySelector(".pr").innerHTML || "";
      }
      const estado = falta ? "dados" : pix ? "saldo" : pe.querySelector(".precoAviso") ? "cota" : "";
      if (estado) f.dataset.estado = estado;
      else delete f.dataset.estado;
      if (pessoa && contexto.fixa) gaveta.apoio(estado ? "Para " + pessoa : contexto.apoio);
      brilho();
      return estado;
    }

    function envio(itens, corpo, atual, estado = false) {
      return {
        corpo, nome, catalogo, versao: atual, preparar: contexto.preparar,
        contexto: {
          titulo: estado ? "Descobrir o Estado" : contexto.titulo, simbolo: estado ? "pin" : contexto.simbolo,
          apoio: contexto.apoio, fontes: itens.map(x => texto(tituloEstudio(x.nome))),
          chaves: itens.map(x => x.chave), empresa: corpo?.tipos_pessoa?.join() === "PJ" || undefined,
          pessoaId: contexto.pessoaId, fichaNaGaveta: contexto.fichaNaGaveta, familia: contexto.familia, catalogo: contexto.catalogo, nacional: itens.some(x => x.chave === "busca_processual_nacional"),
          descobrir: estado, motivo: motivo(),
          origemBens: cartorio && !!contexto.pessoaId,
          pacote: pacote ? familiasDoEnvio(selecionadas()) : undefined, completar: completarFicha || undefined,
          comMotivo: precisaMotivo() || undefined,
          motivoCaso: rural && motivoCaso && !motivoCaso.hidden ? contexto.motivoCaso : undefined,
        },
      };
    }

    async function cotar(atual) {
      if (atual !== versao || !vigente(f)) return;
      // A seleção do Imóvel Rural espera os preços avulsos de cada opção.
      if (precos) {
        await precos;
        if (atual !== versao || !vigente(f)) return;
      }
      const itens = marcadas();
      const reason = motivo();
      botao.textContent = "Conferindo Valor…";
      try {
        let cotacao, pedido;
        if (catalogo) {
          pedido = contexto.pedido(itens, reason, complementos(descobrindo));
          cotacao = await request(motor + "calcular-custo", pedido);
        } else if (nome) {
          cotacao = { custo_total_reais: data.precoNome, cota: data.cotaNome };
        } else {
          const v = cleanSpaces(sp.value.normalize("NFC"));
          const dados = i === 1 ? { placa: v } : i === 2 ? { telefone: telParts(v)[1] } : i === 5 ? { email: v } : {
            imovel_uf: $("region").value, imovel_municipio: $("town").value,
            imovel_cartorio: $("registry").value, imovel_matricula: v,
          };
          cotacao = await request(base + "cotar", {
            fonte: itens[0].chave, alvo_ref: i === 2 || i === 5 ? null : data.referencia, dados, finalidade_sensivel: reason,
          });
        }
        if (atual !== versao || !vigente(f)) return;
        pendente = false;
        const total = Number(cotacao.custo_total_reais);
        if (cotacao.custo_total_reais == null || !Number.isFinite(total) || total < 0 || cotacao.preco_estimado)
          throw Error("Preço indisponível. Confira os dados e tente novamente.");
        if (totais(cotacao) === "saldo") return;
        if (cotacao.saldo_suficiente === false) throw Error("Saldo insuficiente. Adicione saldo e confira o valor novamente.");
        if (cotacao.cap_gratuito?.bloqueado) throw Error(cotacao.cap_gratuito.mensagem);
        if (!nome && !catalogo && !cotacao.cotacao_token)
          throw Error("Não foi possível confirmar o valor. Confira os dados e os limites da conta.");
        const fora = catalogo ? cotacao.fontes_resumo?.filter(x => x.aplicaveis < x.total) || [] : [];
        const semFicha = fora.filter(x => !x.aplicaveis);
        // No Catálogo, a ficha que uma consulta não aceita sai do valor e o pedido segue com as outras.
        if (semFicha.length || (!contexto.catalogo && (fora.length || cotacao.alvos_sem_fonte)))
          throw Error([...new Set((semFicha.length ? semFicha : fora).flatMap(x => x.detalhes || []))].join(" ") ||
            "Há consultas que não servem para esta ficha. Desmarque-as para continuar.");
        const parciais = fora.filter(x => x.total - x.aplicaveis > contexto.alvos.length - contexto.celulas(itens).filter(c => c.chave === x.chave).length);
        if (contexto.catalogo) {
          $("nota").classList.toggle("caixaPedido", !!parciais.length);
          $("nota").textContent = parciais.length ? "Fora do pedido, sem cobrança: " + texto([...new Set(parciais.flatMap(x => x.detalhes || []))].join(" ")) : contexto.nota;
        }
        // A tela exibe o pedido inteiro. No pedido misto o executor valida a parcela do lote comum.
        const corpo = catalogo ? { ...pedido, total_confirmado: cotacao.total_lote_reais ?? total }
          : nome ? { nome: cleanSpaces(sp.value.normalize("NFC")), finalidade: reason, preco_confirmado: total, idempotencia: crypto.randomUUID() }
          : { cotacao_token: cotacao.cotacao_token };
        confirmado = envio(itens, corpo, atual, descobrindo);
        botao.disabled = false;
        // O clique com preço só vale para o pedido inicial, sem edição nem mudança de cotação.
        if (atual === 1 && contexto.confirmarSugestao?.(pedido, total)) botao.click();
      } catch (e) {
        if (atual !== versao || !vigente(f)) return;
        pendente = false;
        aviso(e.message);
        // A estimativa pode ter mostrado o Pix antes de a cotação falhar.
        totais(null, true);
        botao.disabled = false;
      }
    }
    function atualizar() {
      clearTimeout(timer);
      const atual = ++versao;
      confirmado = null;
      botao.disabled = true;
      aviso();
      const dados = validarDados();
      // A escolha das consultas decide se Justificar entra na barra.
      if (!justificando()) gaveta.justificar(precisaMotivo());
      const valido = dados && !continua() && motivoValido();
      pendente = valido;
      totais();
      if (justificando()) resumirPedido();
      if (dados && continua()) botao.disabled = botao.hidden;
      // Quem trocou o motivo antes de completar os dados volta para Escolher.
      if (!dados && justificando() && motivoValido()) {
        botao.textContent = "Completar os Dados";
        botao.disabled = false;
      }
      const outro = !$("outro").hidden;
      if (outro) {
        const n = motivo().length;
        $("whyHint").textContent = n + " de 2.000 caracteres. Mínimo de " + data.minimo + ".";
        $("whyHint").classList.toggle("aviso", n > 0 && n < data.minimo);
      }
      if (descobrir) descobrir.disabled = descobrir.hidden || !nomeValido() || (!precisaMotivo() && !motivoValido());
      // Só a edição espera a digitação parar. A primeira cotação sai na hora.
      if (valido) timer = setTimeout(() => cotar(atual), atual === 1 ? 0 : 300);
    }
    function mudarEtapa(justificando) {
      if (justificando) f.dataset.etapa = "justificar";
      else delete f.dataset.etapa;
      gaveta.justificar(precisaMotivo());
      gaveta.etapa(justificando ? "justificar" : 0);
      gaveta.voltarPara(justificando ? voltarAEscolher : contexto.voltar);
      f.getAnimations().forEach(a => a.play());
      el.querySelector(".corpo").scrollTop = 0;
      el.querySelector("h2").focus({ preventScroll: true });
      atualizar();
    }
    function justificarPedido(estado = false) {
      descobrindo = estado;
      mudarEtapa(true);
    }
    function resumirPedido() {
      const itens = marcadas();
      const n = itens.length;
      const nomes = descobrindo ? itens.map(x => texto(tituloEstudio(x.nome)))
        : opcoes.length ? botoes.filter(b => b.getAttribute("aria-pressed") === "true").map(b => b.querySelector("b").textContent) : [contexto.titulo];
      const resumo = $("resumoPedido");
      resumo.querySelector("b").textContent = (n || "Nenhuma") + (completarFicha ? n < 2 ? " Fonte" : " Fontes" : n < 2 ? " Consulta" : " Consultas");
      resumo.querySelector(".apoio").textContent = new Intl.ListFormat("pt-BR").format(nomes);
    }
    function voltarAEscolher() {
      if (f.inert) return;
      descobrindo = false;
      // Desistir da troca mantém o motivo que já estava respondido.
      if (motivoCaso && !motivoValido()) motivoCaso.hidden = false;
      mudarEtapa(false);
    }
    botoes.forEach((btn, j) => {
      if (!btn.matches("button")) return;
      btn.onclick = () => {
        edicao++;
        previaCartorio = null;
        if (cartorio) {
          inteiro = opcoes.filter(Boolean)[j].chave === keys[4];
          botoes.forEach(b => b.ariaPressed = String(b === btn));
          loadPlaces(false);
        } else btn.ariaPressed = String(btn.ariaPressed !== "true");
        contexto.aoMarcar?.(btn, opcoes[j], botoes);
        atualizar();
        if (btn.ariaPressed === "true") window.pingoEstudio(btn.querySelector(".ck"), botao);
      };
    });
    const escolhas = [...f.querySelectorAll(".motivosConsulta button")];
    escolhas.forEach((btn, j) => btn.querySelector(".odOpcaoIcone").innerHTML = categoriasEstudio.icone(simbolosMotivo[j]));
    if (pedirMotivo) {
      $("resumoPedido").prepend(icone("busca"));
      $("editarPedido").onclick = voltarAEscolher;
      if (linhaMotivo) motivoCaso.prepend(icone("doc"));
    }
    escolhas.forEach(btn => btn.onclick = () => {
      escolhas.forEach(b => b.ariaPressed = String(b === btn));
      $("outro").hidden = btn.dataset.motivo !== "Outro";
      if (!$("outro").hidden) $("why").focus();
      atualizar();
    });
    f.oninput = (e) => {
      const el = e.target;
      if (el.id !== "why") {
        edicao++;
        previaCartorio = null;
      }
      if (el === sp && !e.isComposing) {
        const a = sp.value,
          b = maskDirect(i, a),
          end = sp.selectionStart;
        if (a !== b) {
          sp.value = b;
          let pos = end === a.length ? b.length : maskDirect(i, a.slice(0, end)).length;
          if (i === 2 && end < a.length) {
            let count = digits(a.slice(0, end)).length;
            pos = 0;
            while (pos < b.length && count > 0) if (/\d/.test(b[pos++])) count--;
          }
          sp.setSelectionRange(pos, pos);
        }
        const alvo = cleanSpaces(sp.value);
        contexto.apoio = alvo ? "Para " + (nome ? tituloEstudio(alvo) : alvo) : "";
        gaveta.apoio(contexto.apoio);
      }
      if (el.id === "region") loadPlaces(false);
      if (el.id === "town") loadPlaces(true);
      atualizar();
    };
    if (sp) sp.onblur = () => { sp.dataset.seen = "1"; validar(); };
    function recusar() {
      confirmado = null;
      f.inert = false;
      botao.textContent = "Conferir Valor Novamente";
      if (descobrir) descobrir.disabled = false;
    }
    f.addEventListener("click", guardar);
    destino.addEventListener("click", guardar);
    f.onsubmit = (e) => {
      e.preventDefault();
      if (botao.disabled || f.inert) return;
      if (continua()) return justificarPedido();
      if (justificando() && !validarDados()) return voltarAEscolher();
      if (!validar()) return;
      if (!confirmado || confirmado.versao !== versao) return atualizar();
      executar(confirmado, f, recusar);
    };
    // A descoberta é um pedido independente de uma única fonte. Nunca leva
    // a seleção de tribunais, nem inicia a cobrança seguinte ao voltar.
    if (descobrir) {
      const item = contexto.oferta;
      let aceito = item.cota && !item.cota.cheia ? 0 : item.valor;
      function mostrarDescoberta(cotacao = {}) {
        const cota = cotacao.cota ?? item.cota;
        $("rodapeDescoberta").replaceChildren(rodapePedidoEstudio({
          botao: descobrir, acao: "Descobrir o Estado", custo: centavos(aceito),
          saldo: centavos(cotacao.saldo_disponivel_reais), prazo: texto(cotacao.prazo),
          cota, uso: cotacao.franquia_unidades ?? (cota && !cota.cheia ? cota.peso || 1 : 0),
        }));
      }
      mostrarDescoberta();
      descobrir.onclick = async () => {
        if (precisaMotivo([item])) return justificarPedido(true);
        if (!motivoValido() || !nomeValido() || enviando || descobrir.disabled) return;
        clearTimeout(timer);
        const atual = ++versao;
        pendente = false;
        brilho();
        descobrir.disabled = botao.disabled = true;
        const corpo = contexto.pedido([item], motivo(), complementos(true));
        try {
          const r = await request(motor + "calcular-custo", corpo);
          if (atual !== versao || !vigente(f)) return;
          const total = r.custo_total_reais;
          if (!Number.isFinite(total) || total < 0 || r.preco_estimado || r.alvos_sem_fonte || r.cap_gratuito?.bloqueado)
            throw Error("Não foi possível confirmar a consulta da Quod.");
          const mudou = centavos(total) !== centavos(aceito);
          aceito = total;
          mostrarDescoberta(r);
          if (descobrir.hidden) return atualizar();
          if (r.saldo_suficiente === false) throw Error("Saldo insuficiente para consultar a Quod.");
          if (mudou) throw Error("O preço mudou. Confira antes de confirmar a descoberta.");
          botao.disabled = false;
          executar(envio([item], { ...corpo, total_confirmado: total }, atual, true), f, recusar);
        } catch (e) {
          if (atual !== versao || !vigente(f)) return;
          atualizar();
          erro.textContent = texto(e.message);
          erro.hidden = false;
        }
      };
    }
    contexto.configurar?.(f, botoes, motivo, atualizar);
    precos?.then(() => {
      precos = null;
      if (vigente(f)) totais();
    });
    if (!pedirMotivo) {
      if (contexto.motivoInicial === "Outro") {
        f.querySelector(".motivos").after($("outro"));
        $("outro").hidden = false;
        if (contexto.motivoCaso) {
          $("outro").querySelector("label").textContent = "Motivo do Caso";
          $("why").value = contexto.motivoCaso;
        }
      }
    } else if (motivoCaso) {
      // Trocar invalida a confirmação desta gaveta. O perfil mantém a finalidade recebida.
      $("trocarMotivo").onclick = () => {
        motivoCaso.hidden = true;
        if (!motivos.includes(respondido)) $("why").value ||= respondido;
        justificarPedido();
      };
    } else if (contexto.motivoInicial) {
      // Texto ainda curto, escrito antes de trocar a UF.
      escolhas.at(-1).ariaPressed = "true";
      $("outro").hidden = false;
      $("why").value = contexto.motivoInicial;
    }
    if (precisaMotivo()) {
      gaveta.justificar(true);
      gaveta.etapa(0);
    }
    // O dado vem da gaveta Adicionar Alvo. O motivo e a confirmação
    // continuam no pedido original, com uma cotação para os campos visíveis.
    if (entrada && sp) {
      sp.value = maskDirect(i, entrada.valor);
      sp.dispatchEvent(new Event("input", { bubbles: true }));
      if (cartorio && entrada.uf) {
        $("region").value = entrada.uf;
        loadPlaces(false).then(async carregou => {
          if (!carregou || !vigente(f)) return;
          $("town").value = entrada.municipio;
          if (!await loadPlaces(true) || !vigente(f)) return;
          $("registry").value = entrada.cartorio;
          atualizar();
          // A prévia do resultado não autoriza o envio. Se o pedido mudar
          // antes da resposta, só a nova cotação pode atualizar o rodapé.
          if (!inteiro && $("registry").value && entrada.precoMatricula && !motivoValido()) {
            const anterior = edicao;
            const total = await entrada.precoMatricula(entrada).catch(() => null);
            if (anterior === edicao && vigente(f) && Number.isFinite(total) && total >= 0) {
              previaCartorio = { custo_total_reais: total };
              if (!motivoValido()) totais();
            }
          }
        });
      }
    } else atualizar();
  }

  function recuperar(token) {
    const contexto = { titulo: "Pedido Pendente", simbolo: "doc", fontes: ["Consulta"] };
    const f = abrir(contexto,
      '<div class="passo"><p>O envio anterior ainda não foi confirmado. Recupere o mesmo pedido antes de iniciar outro.</p>' +
      '<a href="/app/investigacao/estudio#consultas/historico">Ver Histórico</a></div>',
      '<div role="alert" id="erroPedido" hidden></div><button class="odBotao principal grande" id="sendOrder">Recuperar Pedido</button>', null);
    $("sendOrder").onclick = () => executar({ corpo: { cotacao_token: token }, contexto }, f);
  }

  function atualizarConsumo(r) {
    if (r.novo_saldo_reais != null) document.body.dataset.saldo = r.novo_saldo_reais;
    window.consumoEstudio?.atualizar({ saldo: r.novo_saldo_reais });
    window.consumoEstudio?.recarregar();
    if (r.oferta?.cota) window.atualizarSaldoCota(r.oferta.cota);
    const host = root.querySelector("#workspace");
    if (host?.shadowRoot) api("/consultas?modo=lista").then(detail => {
      if (host.isConnected) {
        host.dispatchEvent(new CustomEvent("estudio:cotas", { detail }));
        const cotas = new Map();
        for (const { cota } of detail.itens) if (cota) cotas.set(cota.eixo, cota);
        cotas.forEach(cota => window.atualizarSaldoCota(cota));
      }
    }).catch(() => toast("Reabra Consultas para atualizar o consumo do plano.", { estado: "falhou" }));
  }

  function candidatos(r, contexto) {
    const lista = r.candidatos || [];
    const linhas = lista.map(c => {
      const doc = /^(?:\d{11}|[A-Z0-9]{12}\d{2})$/.test(c.documento)
        ? FichaMascaras.formatar("documento", c.documento)
        : c.documento_formatado || c.documento || "Documento não informado";
      return `<li><b>${esc(nomeEstudio(c.nome, c.documento))}</b><div>${esc(doc)}
        <small class="apoio">${esc(c.nascimento || "Data não informada")}</small>
        ${window.EstudioAlvos?.botaoAchado(doc, c.nome, contexto.titulo) || ""}</div></li>`;
    }).join("");
    abrir(contexto, `<div class="passo">
      <div class="resumo"><h3>${lista.length ? lista.length + (lista.length === 1 ? " Resultado" : " Resultados") : "Nenhum CPF Encontrado"}</h3>
      <p>${esc(texto(r.message || "Confira o documento e o nascimento. Pode haver homônimos."))}</p></div>
      ${r.oferta?.cota ? '<p class="apoio">' + esc(texto(r.oferta.cota.rotulo)) + '</p>' : ""}
      <ul class="fontes">${linhas}</ul>
      ${r.total_origem > lista.length ? "<p>A origem informou mais resultados do que devolveu.</p>" : ""}
      </div>`, '<button type="button" id="concluir" class="odBotao principal grande">Concluir</button>', 2);
    el.querySelectorAll("[data-achado]").forEach(btn => {
      btn.onclick = () => window.EstudioAlvos.abrirAchado(btn);
    });
    $("concluir").onclick = gaveta.fechar;
  }

  async function executar(pedido, f, recusar) {
    const { corpo, contexto, nome, catalogo } = pedido;
    if (contexto.motivo) ultimoMotivo = contexto.motivo;
    const botao = $("sendOrder"), erro = $("erroPedido");
    if (enviando || botao.disabled || !vigente(f)) return;
    enviando = true;
    botao.disabled = f.inert = erro.hidden = true;
    botao.textContent = "Enviando…";
    try {
      if (!nome) {
        const anterior = sessionStorage.getItem(pending);
        if (anterior && anterior !== corpo.cotacao_token) return recuperar(anterior);
        if (corpo.cotacao_token) sessionStorage.setItem(pending, corpo.cotacao_token);
      }
      if (pedido.preparar) await pedido.preparar(corpo, contexto);
      const url = catalogo ? motor + "executar" : base + (nome ? "descobrir-nome" : "executar");
      const r = await request(url, corpo);
      window.pedidoGuardadoEstudio = null;
      el.dispatchEvent(new CustomEvent("pedido:enviado"));
      if (!nome) {
        if (!r.success || !r.redirect_url) throw Error("Confira o histórico antes de repetir a consulta.");
        try {
          if (corpo.cotacao_token) sessionStorage.removeItem(pending);
          if (contexto.nacional && r.aviso) toast(r.aviso);
          // O lote comum pode ter começado mesmo se a Busca Nacional não abriu um lote.
          if (contexto.nacional && r.busca_nacional_lote_ids?.length === 0) {
            contexto.nacional = false;
            if (contexto.pacote) contexto.pacote = contexto.pacote.filter(g => g.familia !== "processos");
            contexto.fontes = contexto.fontes.filter((_, j) => corpo.fontes[j] !== "busca_processual_nacional");
            contexto.chaves = contexto.chaves?.filter(chave => chave !== "busca_processual_nacional");
          }
          acompanhar(r, contexto, vigente(f));
        } catch { location.assign(r.redirect_url); }
      } else if (vigente(f)) candidatos(r, contexto);
      atualizarConsumo(r);
    } catch (e) {
      if (!vigente(f)) return;
      erro.hidden = botao.disabled = false;
      erro.textContent = texto(e.message);
      const recusado = corpo.cotacao_token ? !sessionStorage.getItem(pending) : e.validacao;
      if (recusado) {
        botao.onclick = null;
        if (recusar) recusar();
        else {
          botao.textContent = "Fechar";
          botao.onclick = gaveta.fechar;
        }
      } else if (contexto.nacional) {
        botao.textContent = "Conferir Histórico";
        botao.onclick = e => { e.preventDefault(); location.assign("/app/investigacao/estudio#consultas/historico"); };
      } else {
        // Só o próprio pedido, com a mesma identidade, pode ser reenviado.
        botao.textContent = "Recuperar Pedido";
        botao.onclick = e => { e.preventDefault(); executar(pedido, f, recusar); };
      }
    } finally {
      enviando = false;
    }
  }
  return open;
}
