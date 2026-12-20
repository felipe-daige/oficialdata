"use strict";
window.estudioConsultas = function ({
  api,
  icon,
  paths,
  esc,
  action,
  link,
  field,
  pair,
  normalizeText,
  openPanel,
  closePanel,
  panel,
  root,
}) {
  const $ = (id) => root.querySelector("#" + id);
  const money = (v) =>
    Number(v).toLocaleString("pt-BR", { style: "currency", currency: "BRL" });
  // Ordem dos quatro atalhos. O inteiro teor abre na segunda opção de Matrícula.
  const keys = [
    "registradores_matricula",
    "confirmacao_veicular",
    "titular_telefone",
    "busca_cpf_por_nome",
    "registradores_certidao",
  ];
  const titles = ["Matrícula", "Placa", "Telefone", "Nome"];
  const other = [
    ["home", "Matrícula de imóvel"],
    ["car", "Veículo por placa"],
    ["telefone", "Titular do telefone"],
    ["pessoa", "CPF pelo nome"],
  ];
  const ufs =
    "AC AL AM AP BA CE DF ES GO MA MG MS MT PA PB PE PI PR RJ RN RO RR RS SC SE SP TO".split(
      " ",
    );
  paths.car = "M3 17V9l3-5h12l3 5v8zM3 10h18M6 14h2m8 0h2M5 17v3m14-3v3";
  const sign = (k) => '<span class="provider">' + icon(k) + "</span>";
  const fact = (k, v) =>
    '<div class="directFact"><span>' + k + "</span><b>" + esc(v) + "</b></div>";
  // Mesma chave usada por consulta-especifica.js para recuperar um envio incerto.
  const pending =
    "consulta-alvos:" +
    document.body.dataset.account +
    ":" +
    document.body.dataset.account +
    ":pedido-especifico";
  const base = "/app/consultas/alvos/";
  const source = (data, k) => data.itens.find((x) => x.chave === keys[k]);
  const mark = (x) =>
    x?.marca.logo
      ? '<span class="provider"><img alt="" src="' +
        esc(x.marca.logo) +
        '"></span>'
      : sign("doc");
  const steps =
    '<div class="steps"><span>1 · Dados</span><b>2 · Revisão</b></div>';
  async function request(url, data) {
    const r = await fetch(url, {
      method: data ? "POST" : "GET",
      cache: "no-store",
      headers: {
        Accept: "application/json",
        "Content-Type": "application/json",
        "X-CSRF-TOKEN": document.querySelector('meta[name="csrf-token"]')
          .content,
      },
      body: data ? JSON.stringify(data) : undefined,
    });
    const json = await r.json();
    if (json.pedido_recusado_sem_execucao) sessionStorage.removeItem(pending);
    if (!r.ok || r.redirected || json.success === false)
      throw Error(
        Object.values(json.errors || {}).flat()[0] ||
          json.message ||
          json.error ||
          "Não foi possível concluir o pedido.",
      );
    return json;
  }
  async function show(main) {
    const data = await api("/consultas");
    if (!main.isConnected) return;
    const shortcuts = titles
      .map((title, i) =>
        action("direta:" + i, icon(other[i][0]) + title, "directShortcut"),
      )
      .join("");
    main.innerHTML =
      '<section class="catalogStudio"><div class="flex space"><h1>Consultas</h1>' +
      link("/app/consulta/historico", icon("list") + "Histórico") +
      '</div><div class="directLinks">' +
      shortcuts +
      "</div>" +
      field("Buscar consulta, órgão ou categoria", "sourceSearch") +
      '<div class="catalogFilters"><select aria-label="Categoria" id="directGroup"><option value="">Todas as categorias</option>' +
      [...new Set(data.itens.map((x) => x.grupo))]
        .map((g) => "<option>" + esc(g) + "</option>")
        .join("") +
      '</select><label><input id="onlyAvailable" type="checkbox" checked> Disponíveis</label></div><div class="box" id="sourceList"></div><button type="button" class="link" id="directMore"></button></section>';
    let limit = 12;
    function render() {
      const terms = normalizeText($("sourceSearch").value.trim()).split(/\s+/);
      const list = data.itens.filter(
        (x) =>
          (!$("onlyAvailable").checked || x.disponivel) &&
          (!$("directGroup").value || $("directGroup").value === x.grupo) &&
          terms.every((t) =>
            normalizeText(
              [x.nome, x.grupo, x.marca.nome, x.descricao, x.chave].join(" "),
            ).includes(t),
          ),
      );
      $("sourceList").innerHTML =
        list
          .slice(0, limit)
          .map((x) => {
            const content =
              mark(x) +
              pair(x.nome, x.marca.nome || x.grupo) +
              '<span class="sourceFee">' +
              esc(x.preco) +
              "</span>" +
              icon("arrow");
            const k = keys.indexOf(x.chave);
            if (!x.disponivel) return '<div class="line">' + content + "</div>";
            return k >= 0
              ? action("direta:" + k, content, "line")
              : link(
                  "/app/consultas?fonte=" + encodeURIComponent(x.chave),
                  content,
                  "line",
                );
          })
          .join("") ||
        '<p class="sub">Nenhuma consulta encontrada com esses filtros.</p>';
      $("directMore").hidden = list.length <= limit;
      $("directMore").textContent =
        "Ver mais consultas (" + (list.length - limit) + ")";
    }
    main.querySelector(".catalogStudio").oninput = () => {
      limit = 12;
      render();
    };
    $("directMore").onclick = () => {
      limit += 24;
      render();
    };
    render();
  }
  // O elemento dialog é compartilhado. Descarte respostas de um painel já fechado ou substituído.
  function valid(d) {
    return d.el.open && d.el.contains(d.anchor);
  }
  function paint(d, title, body, foot, logo) {
    const back =
      '<button type="button" class="round" data-direct-back aria-label="Voltar">' +
      icon("back") +
      "</button>";
    panel(d, esc(title), body, foot, back + logo);
    d.el.querySelector("[data-direct-back]").onclick = () => {
      const edit = d.el.querySelector("#revise");
      if (edit) edit.click();
      else closePanel();
    };
    d.anchor = d.el.querySelector(".dbody");
    d.anchor.classList.add("directBody");
    d.el.querySelector(".dfoot").classList.add("directFoot");
  }
  function error(d, e) {
    if (valid(d))
      d.el.querySelector(".derr").textContent =
        e.message || "Não foi possível concluir.";
  }
  async function open(k) {
    const d = openPanel("direta");
    paint(
      d,
      other[k === 4 ? 0 : k][1],
      "<p>Conferindo disponibilidade…</p>",
      "",
      "",
    );
    try {
      const token = sessionStorage.getItem(pending);
      if (token && k !== 3) {
        recover(d, token);
        return;
      }
      const data = await api("/consultas");
      if (!valid(d)) return;
      if (
        !source(data, k)?.disponivel &&
        !(k === 0 && source(data, 4)?.disponivel)
      ) {
        paint(
          d,
          "Consulta indisponível",
          "<p>Esta fonte não está habilitada ou está temporariamente indisponível para a conta.</p>",
          action("close", "Voltar", "primary"),
          "",
        );
        return;
      }
      specialForm(
        d,
        data,
        k === 4 ? 0 : k,
        k === 4 || (k === 0 && !source(data, 0)?.disponivel),
      );
    } catch (e) {
      error(d, e);
    }
  }
  const ddds = new Set(
    "11 12 13 14 15 16 17 18 19 21 22 24 27 28 31 32 33 34 35 37 38 41 42 43 44 45 46 47 48 49 51 53 54 55 61 62 63 64 65 66 67 68 69 71 73 74 75 77 79 81 82 83 84 85 86 87 88 89 91 92 93 94 95 96 97 98 99".split(
      " ",
    ),
  );
  const fieldsDirect = [
    "Matrícula ou CNM",
    "Placa do veículo",
    "Telefone com DDD",
    "Nome completo",
  ];
  const entryExamples = [
    "12.345",
    "ABC1D23",
    "(19) 98888-0142",
    "Marina Teles Andrade",
  ];
  const cleanSpaces = (v) => v.trim().replace(/\s+/gu, " ");
  const digits = (v) => v.replace(/\D/g, "");
  function telParts(v) {
    const n = digits(v),
      country =
        v.trim().startsWith("+") || (n.length > 11 && n.startsWith("55"));
    return [country, n.slice(country ? 2 : 0)];
  }
  function maskDirect(i, v) {
    if (i === 0) return v.trim().replace(/(\d)\s+(?=\d)/g, "$1").toUpperCase();
    if (i === 1 && /^[a-z0-9\s-]*$/i.test(v))
      return v.replace(/[-\s]/g, "").toUpperCase();
    if (i === 2 && /^\s*(?:\+55)?[\d ().-]*$/.test(v)) {
      const [country, n] = telParts(v),
        subscriber = n.slice(2),
        cut = n.length > 10 ? 5 : 4;
      return (
        (country ? "+55 " : "") +
        (n ? "(" + n.slice(0, 2) : "") +
        (subscriber
          ? ") " +
            subscriber.slice(0, cut) +
            (subscriber.length > cut ? "-" + subscriber.slice(cut) : "")
          : "")
      );
    }
    if (i === 3) return v.replace(/’/g, "'").replace(/\s+/g, " ").trimStart();
    return v;
  }
  function inputError(i, v, full) {
    if (!v) return "Preencha este campo.";
    if (i === 1)
      return /^[A-Z]{3}\d[A-Z0-9]\d{2}$/.test(v)
        ? ""
        : "Use três letras e complete como ABC1234 ou ABC1D23.";
    if (i === 2) {
      if (!/^(?:\+55 )?\(\d{2}\) \d{4,5}-\d{4}$/.test(v))
        return "Use DDD e número com 8 ou 9 dígitos. O código +55 é opcional.";
      const n = telParts(v)[1];
      if (!ddds.has(n.slice(0, 2)))
        return "Confira o DDD brasileiro de dois dígitos.";
      if (n.length === 11 && n[2] !== "9")
        return "O celular com 9 dígitos começa com 9.";
      if (n.length === 10 && !/[2-5]/.test(n[2]))
        return "Confira o número fixo ou complete os 9 dígitos do celular.";
      return "";
    }
    if (i === 3) {
      if (v.length > 120) return "O limite é de 120 caracteres.";
      if (
        !/^[\p{L}]+(?:[-'][\p{L}]+)*\.?(?: [\p{L}]+(?:[-'][\p{L}]+)*\.?)*$/u.test(
          v,
        )
      )
        return "Use letras, acentos, espaços, hífen, ponto ou apóstrofo.";
      return v
        .split(" ")
        .filter(
          (x) =>
            !["da", "de", "do", "das", "dos", "e"].includes(x.toLowerCase()),
        ).length >= 2
        ? ""
        : "Inclua pelo menos um sobrenome.";
    }
    if (
      v.length > 40 ||
      !/^([A-Za-z0-9]+[.\/-])*[A-Za-z0-9]+$/.test(v) ||
      !/[1-9]/.test(v)
    )
      return "Confira a matrícula. Use letras, números e separadores como ponto, barra ou hífen.";
    const n = digits(v);
    if (!/[a-z]/i.test(v)) {
      if (n.length === 16 && Number(n.slice(0, 6)) && Number(n.slice(7, 14))) {
        if (BigInt(n) % 97n === 1n) return "";
        if (!full && Number(n) > 9999999)
          return "Os dígitos verificadores do CNM não conferem.";
      }
      if (!full && n.replace(/^0+/, "").length > 7)
        return "Para visualizar, use até 7 dígitos ou o CNM completo de 16 dígitos.";
    }
    return "";
  }
  function specialForm(d, data, i, full) {
    const item = other[i],
      logo = i ? sign(item[0]) : '<span class="provider"><img alt="ONR" src="/images/orgaos/onr.svg"></span>';
    const explain = [
      "Escolha o documento e indique onde o imóvel está registrado.",
      "Confira o proprietário, a situação e as restrições do veículo.",
      "Consulte o titular e o endereço cadastrado de um telefone brasileiro.",
      "Localize possíveis CPFs pelo nome. Compare a data de nascimento para distinguir homônimos.",
    ];
    const form =
      '<form id="direct" novalidate autocomplete="off"><div class="steps"><b>1 · Dados</b><span>2 · Revisão</span></div><p>' +
      explain[i] +
      "</p>" +
      (!i
        ? '<div id="options">' +
          ["Visualizar matrícula", "Certidão de inteiro teor"]
            .map(
              (s, k) =>
                '<label><input type="radio" name="service" value="' +
                k +
                '" ' +
                (Number(full) === k ? "checked" : "") +
                "><span>" +
                s +
                "<small>" +
                [
                  "Imagem do registro em PDF",
                  "Documento assinado pelo cartório",
                ][k] +
                "</small></span></label>",
            )
            .join("") +
          "</div>"
        : '<div class="livecard kind' +
          i +
          '" aria-hidden="true" id="live"></div>') +
      '<div class="between"><label for="sp">' +
      fieldsDirect[i] +
      "</label></div>" +
      '<input id="sp" required spellcheck="false" aria-describedby="fieldHint" autocapitalize="' +
      ["characters", "characters", "off", "words"][i] +
      '" ' +
      (i === 2 ? 'type="tel" inputmode="tel"' : 'type="text"') +
      ' placeholder="Ex. ' +
      entryExamples[i] +
      '"><small id="fieldHint" aria-live="polite"></small>' +
      (i
        ? '<label for="why">Finalidade da consulta</label><textarea id="why" maxlength="2000" rows="2" placeholder="Descreva a finalidade desta busca" aria-describedby="whyHint" required></textarea><small id="whyHint">De ' +
          data.minimo +
          " a 2.000 caracteres.</small>"
        : '<div class="cityRow"><div><label for="region">UF</label><select id="region" required><option value="">UF</option>' +
          ufs.map((x) => "<option>" + x + "</option>").join("") +
          '</select></div><div><label for="town">Município</label><select id="town" required disabled><option value="">Escolha a UF</option></select></div></div><label for="registry">Nº do Registro de Imóveis</label><select id="registry" disabled required><option value="">Escolha o município</option></select>') +
      "</form>";
    paint(
      d,
      item[1],
      form,
      '<div id="fee"></div><button type="submit" form="direct" id="advance" class="primary">Revisar consulta</button>',
      logo,
    );
    if (!i)
      for (const radio of $("direct").elements.service)
        radio.disabled = !source(data, radio.value === "1" ? 4 : 0)?.disponivel;
    const f = $("direct"),
      sp = $("sp"),
      hint = $("fieldHint");
    const service = () => !i && f.elements.service.value === "1";
    const tokenField = () => source(data, service() ? 4 : i);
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
      d.el.querySelector(".derr").textContent = "";
      validate();
      if (!region || (city && !town.value)) return;
      const target = city ? registry : town;
      target.replaceChildren(new Option("Carregando…", ""));
      const query = new URLSearchParams({
        uf: region,
        fonte: tokenField().chave,
      });
      if (city) query.set("municipio", town.value);
      try {
        const r = await request(
          "/app/consulta/nova/fontes/" +
            (city ? "cartorios" : "municipios") +
            "-cartorio?" +
            query,
        );
        if (!target.isConnected || seq !== loading) return;
        const list = city ? r.cartorios : r.municipios;
        if (!list?.length)
          throw Error(
            "Não há opções disponíveis para este serviço. Confira a localidade ou tente novamente.",
          );
        target.replaceChildren(
          new Option(city ? "Escolha o cartório" : "Escolha o município", ""),
          ...list.map((x) =>
            city ? new Option(x.rotulo, x.numero) : new Option(x, x),
          ),
        );
        target.disabled = false;
      } catch (e) {
        if (seq === loading && target.isConnected) {
          target.replaceChildren(new Option("Sem opções", ""));
          error(d, e);
        }
      }
    }
    function validate(force = false) {
      const v = cleanSpaces(sp.value.normalize("NFC")),
        error = inputError(i, v, service());
      const bad =
        error && (force || sp.dataset.seen || (v && i === 1 && v.length >= 7));
      hint.textContent = bad
        ? error
        : !error
          ? "Formato válido"
          : [
              "Use o número do registro ou o CNM de 16 dígitos.",
              "Aceita placa antiga e Mercosul.",
              "Fixo ou celular, com ou sem +55.",
              "Mantenha os acentos e inclua o sobrenome.",
            ][i];
      hint.className = bad ? "warn" : !error ? "good" : "";
      sp.setAttribute("aria-invalid", String(!!bad));
      let problem = error ? sp : null;
      if (i) {
        const why = $("why"),
          len = cleanSpaces(why.value).length;
        const wrong =
          len < data.minimo || len > 2000 || !/[\p{L}]/u.test(why.value);
        const show = wrong && (force || why.dataset.seen || len > 2000);
        $("whyHint").textContent = show
          ? "Explique a finalidade em " + data.minimo + " a 2.000 caracteres."
          : len
            ? len + " / 2.000 caracteres"
            : "De " + data.minimo + " a 2.000 caracteres.";
        $("whyHint").className = show ? "warn" : "";
        why.setAttribute("aria-invalid", String(!!show));
        if (wrong) problem ||= why;
        const content =
          i === 1
            ? v || "•••••••"
            : i === 2
              ? v || "(••) •••••-••••"
              : v || "Nome e sobrenome";
        $("live").innerHTML =
          i === 1
            ? '<div class="plate"><small>BRASIL</small>' +
              esc(content) +
              "</div>"
            : sign(item[0]) +
              '<div class="grow"><small>' +
              esc(
                i === 3
                  ? "Pessoa física"
                  : !error
                    ? (telParts(v)[1].length === 11 ? "Celular" : "Fixo") +
                      " · DDD " +
                      telParts(v)[1].slice(0, 2)
                    : "Telefone brasileiro",
              ) +
              "</small><b>" +
              esc(content) +
              "</b></div>";
      } else {
        if (!$("region").value) problem ||= $("region");
        else if (!$("town").value) problem ||= $("town");
        else if (!$("registry").value) problem ||= $("registry");
      }
      $("fee").textContent =
        i === 3 && data.precoNome != null
          ? money(data.precoNome)
          : tokenField().preco;
      $("advance").disabled = !!problem;
      return problem;
    }
    f.oninput = (e) => {
      const el = e.target;
      if (el === sp && !e.isComposing) {
        const a = sp.value,
          b = maskDirect(i, a),
          end = sp.selectionStart;
        if (a !== b) {
          sp.value = b;
          let pos =
            end === a.length ? b.length : maskDirect(i, a.slice(0, end)).length;
          if (i === 2 && end < a.length) {
            let count = digits(a.slice(0, end)).length;
            pos = 0;
            while (pos < b.length && count > 0)
              if (/\d/.test(b[pos++])) count--;
          }
          sp.setSelectionRange(pos, pos);
        }
      }
      if (el.id === "region" || el.name === "service") loadPlaces(false);
      if (el.id === "town") loadPlaces(true);
      d.el.querySelector(".derr").textContent = "";
      validate();
    };
    f.addEventListener("focusout", (e) => {
      if (["sp", "why"].includes(e.target.id)) {
        e.target.dataset.seen = "1";
        validate();
      }
    });
    f.onsubmit = async (e) => {
      e.preventDefault();
      if (f.inert || validate(true)) return;
      const v = cleanSpaces(sp.value.normalize("NFC")),
        reason = i ? cleanSpaces($("why").value) : null;
      const key = tokenField().chave;
      const dados =
        i === 1
          ? { placa: v }
          : i === 2
            ? { telefone: telParts(v)[1] }
            : i === 0
              ? {
                  imovel_uf: $("region").value,
                  imovel_municipio: $("town").value,
                  imovel_cartorio: $("registry").value,
                  imovel_matricula: v,
                }
              : null;
      const extra = i
        ? fact("Finalidade", reason)
        : fact("Município", dados.imovel_municipio + " · " + dados.imovel_uf) +
          fact("Registro", $("registry").selectedOptions[0].textContent);
      const advance = $("advance");
      f.inert = true;
      advance.disabled = true;
      advance.textContent = "Conferindo valor…";
      d.el.querySelector(".derr").textContent = "";
      try {
        if (i !== 3 && sessionStorage.getItem(pending)) {
          recover(d, sessionStorage.getItem(pending));
          return;
        }
        const quote =
          i === 3
            ? { custo_total_reais: data.precoNome }
            : await request(base + "cotar", {
                fonte: key,
                alvo_ref: i === 2 ? null : data.referencia,
                dados,
                finalidade_sensivel: reason,
              });
        if (!valid(d)) return;
        if (quote.saldo_suficiente === false)
          throw Error(
            "Saldo insuficiente. Adicione saldo e confira o valor novamente.",
          );
        if (
          quote.cap_gratuito?.bloqueado ||
          quote.preco_estimado ||
          (i !== 3 && !quote.cotacao_token)
        )
          throw Error(
            "Não foi possível confirmar o valor. Confira os dados e os limites da conta.",
          );
        const total = Number(quote.custo_total_reais);
        if (
          quote.custo_total_reais == null ||
          !Number.isFinite(total) ||
          total < 0
        )
          throw Error("Preço indisponível.");
        const namePayload =
          i === 3
            ? {
                nome: v,
                finalidade: reason,
                preco_confirmado: total,
                idempotencia: crypto.randomUUID(),
              }
            : null;
        const notes = [
          "O pedido fica associado à empresa da conta. O valor inclui emolumentos. Após o protocolo, o ato registral não permite estorno.",
          "O pedido fica associado à empresa da conta. Isso não indica que a empresa seja proprietária.",
          "O titular encontrado será cadastrado automaticamente como cliente.",
          "Compare os dados antes de identificar uma pessoa pelo nome.",
        ];
        const nodes = [...d.el.childNodes],
          y = d.anchor.scrollTop;
        const review =
          steps +
          "<h3>" +
          esc(tokenField().nome) +
          "</h3>" +
          fact(fieldsDirect[i], v) +
          extra +
          (quote.prazo ? fact("Prazo", quote.prazo) : "") +
          fact("Total", money(total)) +
          (quote.franquia_celulas_cobertas
            ? "<p>Usa a cota do plano.</p>"
            : "") +
          "<p>" +
          notes[i] +
          "</p>";
        paint(
          d,
          "Revisar consulta",
          review,
          '<div class="flex space"><button id="revise" class="link">' +
            icon("back") +
            'Editar dados</button><button id="sendOrder" class="primary">' +
            (total
              ? "Confirmar por " + money(total)
              : quote.franquia_celulas_cobertas
                ? "Usar cota"
                : "Confirmar sem custo") +
            "</button></div>",
          logo,
        );
        $("revise").onclick = () => {
          d.el.replaceChildren(...nodes);
          d.anchor = d.el.querySelector(".dbody");
          d.anchor.scrollTop = y;
          sp.focus({ preventScroll: true });
        };
        $("sendOrder").onclick = () =>
          execute(d, quote.cotacao_token, namePayload);
      } catch (e) {
        error(d, e);
      } finally {
        f.inert = false;
        advance.disabled = false;
        advance.textContent = "Revisar consulta";
      }
    };
    validate();
    if (innerWidth > 820) sp.focus({ preventScroll: true });
  }
  function recover(d, token) {
    paint(
      d,
      "Pedido pendente",
      "<p>O envio anterior ainda não foi confirmado. Recupere o mesmo pedido antes de iniciar outro.</p>" +
        link("/app/consulta/historico", "Ver histórico"),
      '<button type="button" class="primary" id="sendOrder">Recuperar pedido</button>',
      sign("doc"),
    );
    $("sendOrder").onclick = () => execute(d, token, null);
  }
  async function execute(d, token, name) {
    const button = $("sendOrder");
    if (!button || button.disabled) return;
    button.disabled = true;
    button.textContent = "Aguarde…";
    if ($("revise")) $("revise").disabled = true;
    d.el.querySelector("[data-direct-back]").disabled = true;
    d.el.querySelector(".derr").textContent = "";
    try {
      if (!name) {
        const previous = sessionStorage.getItem(pending);
        if (previous && previous !== token) {
          recover(d, previous);
          return;
        }
        sessionStorage.setItem(pending, token);
      }
      const r = await request(
        base + (name ? "descobrir-nome" : "executar"),
        name || { cotacao_token: token },
      );
      if (!name && r.success && r.redirect_url) {
        sessionStorage.removeItem(pending);
        if (valid(d)) location.assign(r.redirect_url);
        return;
      }
      if (!valid(d)) return;
      if (!name)
        throw Error("Confira o histórico antes de repetir a consulta.");
      const results = r.candidatos || [];
      paint(
        d,
        "Resultados pelo nome",
        "<p>" +
          esc(
            r.message ||
              "Confira o documento e o nascimento. Pode haver homônimos.",
          ) +
          "</p>" +
          (results
            .map(
              (c) =>
                '<div class="directPerson">' +
                pair(
                  c.nome,
                  (c.documento_formatado || c.documento) +
                    " · " +
                    (c.nascimento || "Data não informada"),
                ) +
                "</div>",
            )
            .join("") || "<p>Nenhum CPF encontrado.</p>") +
          (r.total_origem > results.length
            ? "<p>A origem informou mais resultados do que devolveu.</p>"
            : ""),
        action("close", "Concluir", "primary"),
        sign("pessoa"),
      );
    } catch (e) {
      if (!valid(d)) return;
      error(d, e);
      button.disabled = false;
      button.textContent = name ? "Tentar novamente" : "Recuperar pedido";
      if (!name && !sessionStorage.getItem(pending) && $("revise")) {
        $("revise").disabled = false;
        d.el.querySelector("[data-direct-back]").disabled = false;
        button.textContent = "Revisar novamente";
        button.onclick = () => $("revise").click();
      }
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
      const v = el.value,
        raw = v.replace(/[.\s/-]/g, "");
      if (
        !/^\d{4,14}$/.test(raw) &&
        !(/^[A-Za-z0-9]{12}\d{2}$/.test(raw) && !v.includes(" "))
      )
        return;
      if (!root.contains(el) && ![11, 14].includes(raw.length)) return;
      if (el.id === "caseSearch" && raw.length < 11) return;
      const next = FichaMascaras.formatar("documento", v);
      if (next.replace(/[.\s/-]/g, "") !== raw.toUpperCase()) return;
      const n = v.slice(0, el.selectionStart).replace(/[.\s/-]/g, "").length;
      if (next !== v) {
        el.value = next;
        let pos = 0,
          left = n;
        while (left && pos < next.length)
          if (/[a-z0-9]/i.test(next[pos++])) left--;
        el.setSelectionRange(pos, pos);
      }
    },
    true,
  );
  return { show, open };
};
