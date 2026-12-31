// Carregado na primeira abertura de uma ficha.
// Preserve o texto original para a cópia e para as chaves de agrupamento.
const textoFicha = (valor) => String(valor ?? "").replace(/\s*[·—]\s*/g, ", ");

function tipoTelefone(numero) {
    // Só classificar linhas brasileiras completas. Não completar números parciais.
    if (!/^(?:\+55)?[\d\s().-]+$/.test(numero)) return "";
    const nacional = numero.replace(/\D/g, "").replace(/^55(?=\d{10,11}$)/, "");
    const local = nacional.replace(/^[1-9]\d(?=\d{8,9}$)/, "");
    if (/^9\d{8}$/.test(local)) return "Celular";
    if (/^[2-5]\d{7}$/.test(local)) return "Fixo";
    return "";
}

function camposContato(tipo, no, valor) {
    if (tipo === "email") return [["E-mail", valor]];
    if (tipo === "telefone") return [["Número", valor], ["Tipo", tipoTelefone(valor)]];
    if (!no.logradouro?.trim()) return [["Endereço", textoFicha(valor)]];
    return [
        ["Logradouro", [no.logradouro, no.numero].filter(Boolean).join(", ")],
        ["Complemento", no.complemento],
        ["Bairro", no.bairro],
        ["Cidade", [no.cidade, no.uf].filter(Boolean).join("/")],
        ["CEP", String(no.cep ?? "").replace(/^(\d{5})(\d{3})$/, "$1-$2")],
    ];
}

export function createProfile({
    $, all, setHeader, api, toast, esc, escapeHtml, fmt, icon, start, src, normalizeText,
    kind, label, nodeDocument, nodeDocumentLine, nodeAvatar, contactActions, copyContact, catalogSheet,
    mark, dateKey, familyEdge, identityFields, identityValue, badge, resultBadge, entries, shortDate, shortSource,
    profileTrail, fieldKey, sourceKeys, agreement, parentRoles, offerAmount, contextoPerfil, consultarPessoa: abrirConsulta, abrirResultado,
    proximoPasso,
}) {
    let observer, reload, passo;
    function leave() {
        observer?.disconnect();
        passo?.abort();
        observer = reload = passo = null;
    }
    const { barra, caixa, linha, repetir, aguardar } = esqueletoEstudio;
    // Sem caso, sem a aba Resumo. Com dois ou mais, o seletor diz qual deles ela abre.
    const completarIcone = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 21H6a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h8l5 5v4"/><path d="M14 3v5h5"/><path d="M8 13h5M8 17h3"/><path d="M18 15v6M15 18h6"/></svg>';
    const novaConsultaNaBarra = icon("busca") + "Nova Consulta";
    const abas = (casos = [], caso) => {
        const botoes = ["Ficha", "Quadro", "Origens", "Anotações"].map((t, i) => `<button class="odAba ${i ? "" : "on"}" ${i ? "" : 'aria-current="page"'} data-view="${i}" aria-pressed="${!i}">${icon(["list", "rede", "doc", "note"][i])}${t}</button>`);
        if (caso) botoes.splice(1, 0, `<a class="odAba" id="pfResumo" href="#resumo/${Number(caso.id)}">${icon("report")}Resumo</a>`);
        const seletor = casos.length > 1 ? `<div class="pfCaso"><label for="pfCaso">Caso</label>
            <select id="pfCaso">${casos.map(c => `<option value="${Number(c.id)}"${c === caso ? " selected" : ""}>${esc(tituloEstudio(c.nome || "Caso " + c.id))}</option>`).join("")}</select>
            <span id="pfCasoConta">${casos.indexOf(caso) + 1} de ${casos.length} casos</span></div>` : "";
        return `<nav class="odAbas" aria-label="Vistas da ficha">${botoes.join("")}</nav>${seletor}`;
    };
    const filtros = () => `<div class="vBar pfFilters" id="pfNav">
        <div class="odPilulas" role="group" aria-label="Mostrar na ficha">
            <span class="odPilulasRotulo">Mostrar</span>
            ${[["all", "Tudo"], ["results", "Com Resultado"], ["new", "Falta Consultar"]].map(([mode, texto]) =>
                `<button class="odPilula" data-mode="${mode}" aria-pressed="${mode === "all"}">${texto} <span aria-hidden="true"></span></button>`).join("")}
        </div>
        <label class="vFind">${icon("busca")}<input type="search" id="pfFind" placeholder="Buscar na ficha" aria-label="Buscar na ficha"></label>
        <button type="button" id="pfSummaryConsult" class="odBotao" aria-haspopup="dialog">${novaConsultaNaBarra}</button></div>`;
    const { ordem, titulo: tituloCategoria, icone: iconeCategoria, daFonte: categoriaDaFonte } = window.categoriasEstudio;
    // Um bloco por categoria, sempre as nove e na mesma ordem, todas abertas ao entrar. Completar fica fora do botão que abre.
    const linhaCategoria = (chave, dados) => window.categoriasEstudio.linha({ chave, classe: "pfSection", aberta: true, ...dados });
    const listaCategorias = linhas => `<article class="pfCategorias odCatLista">${linhas.join("")}</article>`;
    const celula = (tom, glyph, rotulo, valor, atributos) => {
        const tag = atributos ? "button" : "div";
        return `<${tag} class="pfCelula" data-tom="${tom}" ${atributos ? 'type="button" ' + atributos : ""}><span class="pfCelulaIcone">${icon(glyph)}</span>
            <span class="pfCelulaTexto"><small>${rotulo}</small><b>${valor}</b></span></${tag}>`;
    };
    const medidor = (feitas, total, conta, falta) => `<div class="pfCelula pfMeter"><span class="pfCelulaTexto"><small>Consultas Feitas</small><b>${conta}</b></span>
        <progress max="${total}" value="${feitas}" aria-label="Consultas feitas"></progress><small id="pfMissing">${falta}</small></div>`;
    const rotuloDocumento = tipo => `<span class="pfSoLargo">Situação do </span>${tipo}`;
    // No celular os selos resumem a situação e abrem o resto do cabeçalho.
    const cabecalho = ({ tipo = "PF", avatar, identidade, acoes, selos, situacao, origem = "", vistas }) => `<article class="vHero">
        <div class="vFlex"><span class="vAvatar odAvatar grande" data-avatar="${tipo}" aria-hidden="true">${avatar}</span>${identidade}${acoes}</div>
        <button type="button" class="pfSelos" aria-expanded="false" aria-controls="pfMais">${selos}${icon("arrow")}</button>
        <div class="pfMais" id="pfMais"><section class="pfSituacao" aria-label="Situação e consultas">${situacao}</section>${origem}</div>
        <div class="pfAbas">${vistas}</div></article>`;
    const esperaCaso = () => `<div class="pfCaso" aria-hidden="true">${barra(38)}${caixa("min(14em, 60%)", 44, 8)}${barra(96)}</div>`;
    // Em toda categoria cada fonte é uma linha: órgão, nome, resultado, custo e ação nas mesmas colunas.
    const esperaFontes = () => `<div class="pfRow pfLinha" aria-hidden="true">${caixa(44, 44, 10)}<span class="pfLinhaTexto"><b>${barra(130)}</b><small>${barra(120)}</small></span>
        ${caixa(120, 28, 8)}<div class="pfAvailability">${esperaOferta()}</div></div>`.repeat(2);
    const esperaOferta = () => caixa("62%", 14, 7) + caixa("100%", "100%", 0);
    const ORGAO = /\s*\(?\b(TJ[A-Z]{2,4}|TRF\d|TRT\d{1,2}|STJ|STF|TSE|TST)\)?$/;
    // No celular o órgão comprido cede lugar à data.
    const ORGAO_CURTO = { "Receita Federal": "Receita", "Ministério do Trabalho": "MTE", "CADIN Nacional": "CADIN" };
    // "Certidão de Falência (TJBA)" vira "Falência" e o tribunal desce para a linha da data. Nome que ficaria vazio não muda.
    function nomeDaLinha(valor) {
        const titulo = tituloEstudio(valor);
        const nome = titulo.replace(ORGAO, "").replace(/[\s:,]+$/, "").replace(/^Certidão (?:d[aeo]s? )?(?=\p{Lu}\p{Ll})/u, "");
        return !nome || nome === "Certidão" ? [titulo, ""] : [nome, titulo.match(ORGAO)?.[1] || ""];
    }
    const esperaLinhas = () => `<div class="pfRow"><div class="pfLabel"><span class="symbol">${caixa(20, 20, 6)}</span>${barra(110)}</div><div class="pfData">${barra("60%")}</div></div>`.repeat(2);
    function opening(el, casos = []) {
        const espera = barra(72);
        el.innerHTML = `<div id="pfV4" class="es-ficha"><div class="vMain">
            ${cabecalho({
                avatar: caixa("100%", "100%", "inherit"),
                identidade: `<div class="pfIdentity es-identidade">
                    <small class="pfKicker">${barra(92)}</small>
                    <div class="pfName"><h1>${barra("10em")}</h1></div>
                    <div class="vDocument">${barra(148)}${caixa(32)}<small>${barra(53)}</small></div>
                </div>`,
                acoes: `<div class="pfActions"><span class="pfCompletar" aria-hidden="true">${caixa("100%", 44, 12)}</span>${caixa(44, 44, 12)}</div>`,
                selos: caixa(92, 28, 99) + caixa(86, 28, 99),
                situacao: celula("nada", "check", rotuloDocumento("CPF"), espera) + celula("nada", "busca", "Óbito", espera)
                    + celula("nada", "check", "Nada Consta", espera) + medidor(0, 1, espera, barra(180)),
                vistas: abas() + (casos.length > 1 ? esperaCaso() : ""),
            })}
            <div id="profileWait">${filtros()}
                <div class="pfPaper">${listaCategorias(ordem.map(chave => linhaCategoria(chave, { resumo: `<span class="pfSectionCount">${barra(150)}</span><span class="odCatValor">${caixa(124, 28, 8)}</span>`, acao: `<span class="pfCategoria pfEspera">${caixa("100%", 30, 8)}</span>`, corpo: ["credito", "dividas"].includes(chave) ? creditoEstudio.esqueleto(2, chave === "credito")
                    : ["certidoes", "integridade"].includes(chave) ? esperaFontes() : esperaLinhas() })))}</div>
            </div>
        </div></div>`;
        el.querySelectorAll("button, input").forEach(c => c.inert = true);
    }
    function identify(el, { p, dados, casos = [] }) {
        const vistas = el.querySelector(".pfAbas");
        const reserva = vistas.querySelector(".pfCaso");
        if (casos.length > 1 && !reserva) vistas.insertAdjacentHTML("beforeend", esperaCaso());
        else if (casos.length < 2) reserva?.remove();
        const pj = identidadeEstudio.tipo(p.tipo_pessoa, p.documento) === "PJ";
        el.querySelector(".es-identidade").dataset.pronta = "";
        el.querySelector(".pfKicker").textContent = pj ? "Pessoa Jurídica" : "Pessoa Física";
        el.querySelector("h1").textContent = nomeEstudio(p.nome || dados.resumo?.nome || fmt(p.documento), p.documento || p.tipo_pessoa);
        el.querySelector(".vDocument").innerHTML = `<b>${pj ? "CNPJ" : "CPF"} ${esc(fmt(p.documento))}</b>${caixa(32)}` +
            (dados.resumo?.idade ? `<small>${esc(dados.resumo.idade)} anos</small>` : "");
        if (!pj) return;
        el.querySelector(".vAvatar").dataset.avatar = "PJ";
        // Empresa não tem óbito, então a faixa já nasce com as células certas.
        const [situacao, obito] = el.querySelectorAll(".pfCelula");
        situacao.querySelector("small").innerHTML = rotuloDocumento("CNPJ");
        obito.remove();
    }
    // O catálogo da ficha não é paginado. A primeira abertura reserva os dez grupos complementares.
    let totalAssuntos = 6;
    // As categorias que a pessoa fechou. A busca abre as que têm resultado sem mudar esta escolha.
    let fechadas = new Set();
    // No celular a categoria sem nada consultado entra fechada, até a pessoa abrir.
    let abertas = new Set(), vazias = new Set();
    const fechada = chave => fechadas.has(chave) || (vazias.has(chave) && !abertas.has(chave));
    const mostrarCategoria = window.categoriasEstudio.abrir;

    function filterProfile() {
        const search = $("#pfFind");
        if (!search) return;
        const compact = (v) => normalizeText(v).replace(/[\s().,/-]/g, "");
        const q = compact(search.value);
        const mode = $(".pfFilters [aria-pressed=true]").dataset.mode;
        for (const section of all(".pfSection")) {
            const title = section.querySelector(".odCatNome").textContent;
            const antigas = section.querySelector(".pfAnteriores");
            for (const row of section.querySelectorAll(".pfRow")) {
                if (row.matches(".pfLinha")) {
                    const oferta = row.hasAttribute("data-offer");
                    row.hidden = mode === (oferta ? "results" : "new") || !compact(title + " " + row.textContent + " " + row.dataset.busca).includes(q)
                        || (!q && row.hasAttribute("data-antiga") && antigas.getAttribute("aria-expanded") !== "true");
                    continue;
                }
                const group =
                    title + " " + row.querySelector(".pfLabel").textContent;
                if (row.hasAttribute("data-offer")) {
                    row.hidden =
                        mode === "results" ||
                        !compact(group + row.textContent).includes(q);
                    continue;
                }
                const inlineAction = row.querySelector(".pfRowActions [data-check]");
                if (inlineAction) {
                    const matches = compact(group + " " + inlineAction.textContent).includes(q);
                    inlineAction.hidden = !matches || (mode === "results" && !inlineAction.hasAttribute("data-completed"));
                    if (mode === "new") {
                        for (const item of row.querySelectorAll(".pfItem, .pfMore")) item.hidden = true;
                        row.hidden = inlineAction.hidden;
                        continue;
                    }
                }
                if (q) {
                    for (const item of row.querySelectorAll(".pfItem"))
                        item.hidden = !compact(
                            group + " " + item.textContent,
                        ).includes(q);
                    const more = row.querySelector(".pfMore");
                    if (more) more.hidden = true;
                }
                row.hidden =
                    mode === "new" ||
                    !row.querySelector('.pfItem:not([hidden]), .pfRowActions [data-check]:not([hidden])');
            }
            const visivel = !!section.querySelector(".pfRow:not([hidden])");
            const titulos = section.querySelector(".pfTitulos");
            if (titulos) titulos.hidden = !section.querySelector(".pfLinha:not([hidden])");
            if (antigas) antigas.hidden = !!q || mode === "new";
            section.hidden = !visivel && (mode !== "all" || !!q);
            mostrarCategoria(section, q ? visivel : !fechada(section.dataset.categoria));
        }
        const offline = $(".pfOffline");
        if (offline) {
            const rows = [...offline.querySelectorAll(".pfRow")];
            for (const row of rows) row.hidden = mode === "results" || !compact(row.textContent).includes(q);
            const n = rows.filter(row => !row.hidden).length;
            offline.hidden = !n;
            offline.querySelector("b").textContent = n === 1 ? "1 Fonte Fora do Ar Agora" : n + " Fontes Fora do Ar Agora";
            if (q) offline.open = !!n;
        }
        const extra = $(".pfOffers");
        const explore = $("#pfExplore");
        explore.closest("label").hidden = !!q || (!!extra.dataset.loaded && !$(".pfTopic"));
        const local = q ? "" : compact(explore.value);
        let matches = 0;
        for (const group of all(".pfTopic")) {
            let count = 0;
            const heading = group.querySelector("strong").textContent;
            for (const item of group.querySelectorAll(".pfOffer")) {
                // O nome do assunto no catálogo segue valendo na busca, mesmo fora do título.
                const text = compact(heading + " " + item.dataset.assunto + " " + item.textContent);
                const match = text.includes(q) && text.includes(local);
                if (match) count++;
                item.hidden = !match || (count > 5 && !group.hasAttribute("data-expanded"));
            }
            group.hidden = !count;
            group.querySelector("b").textContent = count;
            const more = group.querySelector("button.plain");
            more.hidden = count <= 5;
            more.textContent = group.hasAttribute("data-expanded") ? "Mostrar Menos" : `Ver Mais ${count - 5}`;
            if (q || local) group.open = !!count;
            else if (group.dataset.searching) group.open = false;
            group.dataset.searching = q || local ? "1" : "";
            matches += count;
        }
        const empty = $("#pfExtraEmpty");
        empty.hidden = matches > 0 || !extra.dataset.loaded;
        empty.textContent = local ? "Nenhuma fonte encontrada. Tente outro termo." : "Não há outras fontes disponíveis para esta ficha.";
        $("#pfExtraCount").textContent = matches ? matches + (matches === 1 ? " fonte" : " fontes") : "";
        $(".pfCategorias").hidden = !$(".pfSection:not([hidden])");
        extra.hidden = mode === "results" || (!!q && !matches);

        $("#pfEmpty").hidden = !!$(
            ".pfSection:not([hidden]), .pfOffers:not([hidden]), .pfOffline:not([hidden])",
        );
    }
    function profileLimits() {
        for (const row of all(".pfRow")) {
            // Linha só com o link (fonte fora do ar no bloco Fora do Ar) não tem o que recolher.
            if (row.hasAttribute("data-offer") || !row.querySelector(".pfData")) continue;
            const items = [...row.querySelectorAll(".pfItem")];
            const contact = !!row.querySelector(".pfContact");
            const limit = contact ? 1 : Number(row.dataset.limit);
            let button = row.querySelector(".pfMore");
            if (items.length <= limit) {
                items.forEach((el) => (el.hidden = false));
                if (button) button.hidden = true;
                continue;
            }
            if (!button) {
                button = document.createElement("button");
                button.className = "link pfMore";
                const actions = row.querySelector(".pfRowActions");
                if (actions) actions.prepend(button);
                else row.querySelector(".pfData").insertBefore(button, row.querySelector(".pfProximo"));
            }
            button.hidden = false;
            const update = (expanded) => {
                items.forEach((el, i) => (el.hidden = i >= limit && !expanded));
                button.setAttribute("aria-expanded", String(expanded));
                const more = `Ver Mais ${items.length - limit}`;
                button.innerHTML = `${expanded ? "Mostrar Menos" : more}${icon("arrow")}`;
            };
            update(button.getAttribute("aria-expanded") === "true");
            button.onclick = () => {
                const expand = button.getAttribute("aria-expanded") !== "true";
                update(expand);
                if (!expand) row.scrollIntoView({ block: "nearest" });
            };
        }
        filterProfile();
    }
    function dataOrigem(iso) {
        if (!iso) return "Data Não Registrada";
        return dataEstudio.dia(iso);
    }
    function procedencia(d) {
        if (!d) return "";
        const campo = (rotulo, html) => `<div><dt>${rotulo}</dt><dd>${html}</dd></div>`;
        const campos = [];
        if (d.tipo === "consulta") {
            campos.push(campo("Primeira Consulta", esc(dataOrigem(d.primeira))), campo("Última Consulta", esc(dataOrigem(d.em))));
        } else if (d.tipo === "alvo") {
            campos.push(campo("Caso", d.caso ? `<a class="odLink" href="#resumo/${Number(d.caso.id)}">${esc(tituloEstudio(d.caso.nome || "Abrir Caso"))}</a>` : "Caso Não Informado"));
        }
        if (d.partida) {
            const nome = d.partida.nome ? nomeEstudio(d.partida.nome, d.partida.documento) : fmt(d.partida.documento);
            campos.push(campo("Achada em", `<a class="odLink" href="#perfil/${Number(d.partida.id)}">${esc(nome)}</a>`),
                campo("Vínculo", esc(d.vinculo)));
            if (d.tipo === "origem") campos.push(campo("Fonte", esc(src(d.fonte, true))));
        } else if (d.tipo === "origem") campos.push(campo("Achada em", "Origem Não Registrada"));
        if (d.tipo !== "consulta") campos.push(campo("Data", esc(dataOrigem(d.em))));
        const outras = Number(d.outras), total = Number(d.total);
        const texto = outras ? "Mais " + outras + (outras === 1 ? " Pessoa" : " Pessoas") : total > 1 ? "Ver as " + total + " Origens" : "";
        return `<section class="pfProcedencia" data-tipo="${esc(d.tipo)}">
            <header><h2>${icon("rede")}${esc(d.titulo)}</h2>
                ${texto ? `<button class="odLink" type="button" id="pfVerOrigens">${texto}</button>` : ""}</header>
            <dl>${campos.join("")}</dl></section>`;
    }

    function profilePage(el, f, data, position, initialCatalog) {
        const { rede, pessoas, caso } = data,
            estado = data.estado || {},
            { p, dados: d } = f;
        const restore = position || (profileTrail.at(-1)?.from === location.hash ? profileTrail.pop() : null);
        fechadas = new Set(restore?.fechadas);
        abertas = new Set(restore?.abertas);
        vazias = new Set();
        const consultarPessoa = opcoes => abrirConsulta({
            pessoaId: p.id, casoId: caso, motivoCaso: caso ? data.finalidade_lgpd?.trim() : null, ...opcoes,
        });
        const nodes = new Map(rede.nos.map((n) => [n.id, n]));
        const root = nodes.get(rede.raiz) || {};
        const profileType = identidadeEstudio.tipo(p.tipo_pessoa || root.tipo_pessoa, p.documento);
        const pj = profileType === "PJ";
        const reunido = d.credito_reunido;
        const chaveBase = base => base === "boavista" && pj ? "credito_score_pj" : basesCreditoEstudio.fontes[base];
        const name =
            p.nome ||
            d.resumo?.nome ||
            root.rotulo ||
            (pj ? "Empresa" : "Pessoa");
        const displayName = reunido && pj ? textoFicha(name) : nomeEstudio(name, profileType);
        const path = "/perfil/" + p.id,
            marks = { ...estado.marcas };
        const docType = pj ? "CNPJ" : "CPF";
        const titleDoc = docType + " " + fmt(p.documento);
        const initials = !/^(Pessoa|Empresa)$/.test(name) && identidadeEstudio.iniciais(name, profileType);
        const avatar = initials ? esc(initials) : identidadeEstudio.icone(profileType);
        const groups = {
            home: [],
            telefone: [],
            email: [],
            family: [],
            company: [],
            others: [],
            law: [],
            asset: [],
        };
        const linksByNode = new Map();
        for (const e of rede.arestas) {
            for (const key of [e.de, e.para]) {
                if (!linksByNode.has(key)) linksByNode.set(key, []);
                linksByNode.get(key).push(e);
            }
        }
        const adjacent = (edge, key) =>
            nodes.get(edge.de === key ? edge.para : edge.de);
        for (const e of linksByNode.get(rede.raiz) || []) {
            const n = adjacent(e, rede.raiz);
            if (!n) continue;
            const k = kind(n);
            const group =
                n.estado === "bem"
                    ? "asset"
                    : n.estado === "processo"
                      ? "law"
                      : ["home", "telefone", "email"].includes(k)
                        ? k
                        : familyEdge(e)
                          ? "family"
                          : n.tipo_pessoa === "PJ" ||
                              /socio|societ|administrador/.test(e.vinculo)
                            ? "company"
                            : "others";
            groups[group].push({ e, n });
        }
        const info = (value, detail) =>
            `<span class="pfValue">${esc(value)}</span>${detail ? `<small>${esc(detail)}</small>` : ""}`;
        const hint = (text) =>
            `<span class="pfHint">${icon("link")}${esc(textoFicha(text))}</span>`;
        const imoveis = data.bens || d.bens || [];
        if (imoveis.length) {
            groups.asset = groups.asset.filter(({ n }) => !/^imovel_(matriculado|urbano|rural|uniao)$/.test(n.bem?.tipo));
        }

        const row = (glyph, title, items, limit = 3, footer = "") =>
            items.length || footer
                ? `<div class="pfRow" data-kind="${glyph}" data-limit="${limit}"><div class="pfLabel"><span class="symbol">${icon(title === "Endereços" || title === "Sede" ? "pin" : glyph)}</span>${esc(title)}</div><div class="pfData">${items.map((item) => `<div class="pfItem">${item}</div>`).join("")}${footer}</div></div>`
                : "";
        // Completar abre a gaveta só com o que falta na categoria. O espaço fica
        // reservado e o botão aparece quando o catálogo confirma as fontes.
        const faltas = new Map();
        const celular = matchMedia("(max-width: 760px)").matches;
        const titulosLinhas = `<div class="pfTitulos" aria-hidden="true"><span>Consulta</span><span>Resultado</span><span>Custo de Consultar</span></div>`;
        const secao = (chave, { dados = "", atalhos = "", linhas = [], fontes = [] }) => {
            const faltam = fontes.filter(([fonte]) => !["Consulta em andamento", "Consulta indisponível"].includes(results.get(fonte)?.estado)
                && (chave === "credito" && reunido ? !completed.has(fonte) : !window.consultaRecenteEstudio(completed.get(fonte)?.consultado_em)));
            if (faltam.length) faltas.set(chave, faltam);
            const [feitas, novas] = [true, false].map(feita => linhas.filter(([fonte]) => completed.has(fonte) === feita));
            if (celular && faltam.length && !valorCategoria(chave)[0]) vazias.add(chave);
            const html = lista => lista.map(([, linha]) => linha).join("");
            // As três consultas mais recentes ficam à vista. As outras abrem no fim da lista.
            const historico = historyRows(chave), recentes = historico.slice(0, 3), antigas = historico.slice(3);
            return linhaCategoria(chave, {
                aberta: !fechada(chave),
                resumo: resumoCategoria(chave, faltam.length),
                acao: faltam.length
                    ? `<button type="button" class="pfCategoria" data-completar="${chave}" aria-label="Completar ${tituloCategoria(chave)}" aria-haspopup="dialog" disabled>${icon("plus")}Completar</button>` : "",
                // Primeiro o que já se sabe, depois o que falta consultar.
                corpo: dados + (linhas.length || historico.length ? titulosLinhas : "")
                    + html(feitas) + recentes.map(h => linhaResultado(h)).join("") + html(novas)
                    + antigas.map(h => linhaResultado(h, "data-antiga hidden")).join("")
                    + (antigas.length ? `<button type="button" class="pfAnteriores" aria-expanded="false">${icon("clock")}<span>Ver Consultas Anteriores</span><small>${antigas.length}</small></button>` : "")
                    + atalhos,
            });
        };
        const sharedWith = (n) =>
            (linksByNode.get(n.id) || [])
                .map((edge) => adjacent(edge, n.id))
                .filter((v) => v && v.id !== rede.raiz && v.tipo_pessoa);
        const brandFor = (key) => data.marcas?.[key] || f.marcas?.[key];
        function sourceMarks(keys) {
            const logos = new Map();
            for (const key of keys) {
                const brand = brandFor(key);
                if (brand?.logo?.startsWith("/images/")) logos.set(brand.logo, brand);
            }
            const stamps = [...logos.values()].map((brand) => mark(brand)).join("");
            return logos.size > 1 ? `<span class="pfMarks">${stamps}</span>` : stamps;
        }
        function origemContato(chave, data, nome) {
            const marca = brandFor(chave);
            const quando = data ? "Visto em " + shortDate(data) : "Sem Data";
            return `<div class="pfOriginLine">${mark(marca)}<span>${esc(tituloEstudio(nome))}</span>
                <span class="seenDate">${icon("calendar")}${esc(quando)}</span></div>`;
        }
        function pistaContato(k, outros) {
            if (!outros.length) return "";
            const dado = { telefone: "Número", home: "Endereço", email: "E-mail" }[k];
            // Uma linha por pessoa: cada pista abre a ficha de quem ela cita.
            const linhas = outros.map((outro) => {
                // O elo com o contato não informa parentesco. Só vale a filiação
                // que parte da ficha atual e aponta para a mesma pessoa do grafo.
                const familiar = groups.family.find(({ n, e }) =>
                    n.id === outro.id && e.de === rede.raiz && !e.hipotese && parentRoles[e.vinculo]);
                const papel = familiar && parentRoles[familiar.e.vinculo];
                const de = papel === "Mãe" ? "da Mãe, " : papel === "Pai" ? "do Pai, " : "de ";
                const pista = hint("Mesmo " + dado + " " + de + nomeEstudio(outro.rotulo, outro.documento || outro.tipo_pessoa || outro.id));
                return pessoas[outro.id] ? `<a href="#perfil/${Number(pessoas[outro.id])}">${pista}</a>` : pista;
            });
            const resto = linhas.splice(3);
            return `<div class="pfPistas">${linhas.join("")}${resto.length
                ? `<details><summary>Ver Mais ${resto.length}</summary><div class="pfPistas">${resto.join("")}</div></details>` : ""}</div>`;
        }
        let totalContatos = 0;
        const contacts = (k, title) => {
            const items = new Map();
            for (const { n, e } of groups[k].sort((a, b) => dateKey(b.e) - dateKey(a.e))) {
                const value = k === "email" ? String(label(n)).trim().toLowerCase() : fieldKey(label(n));
                const key = k === "telefone" ? value.replace(/[().\s-]/g, "") : value;
                // Não unir unidades, complementos ou números parciais por semelhança.
                const id = !key || /[*•]/.test(key) ? n.id : key;
                if (!items.has(id)) items.set(id, { n, e, sources: new Map(), others: new Map() });
                const item = items.get(id);
                if (marks[n.id] && !marks[item.n.id]) item.n = n;
                for (const source of sourceKeys(e)) {
                    const principal = e.fonte === "cadastro_local" ? "cadastro" : e.fonte;
                    const date = source === principal ? e.visto_em : null;
                    if (!item.sources.get(source)) item.sources.set(source, date);
                }
                for (const other of sharedWith(n)) item.others.set(other.id, other);
            }
            totalContatos += items.size;
            const values = [...items.values()].map(({ n, e, sources, others }) => {
                const campos = camposContato(k, n, label(n))
                    .filter(([, valor]) => valor != null && String(valor).trim())
                    .map(([rotulo, valor]) => `<div><dt>${rotulo}</dt><dd class="pfValue">${esc(valor)}</dd></div>`)
                    .join("");
                const origens = sources.size > 1
                    ? [...sources].map(([key, date]) => origemContato(key, date, src(key))).join("")
                    : origemContato(e.fonte || e.origem, e.visto_em, shortSource(e));
                return `<div class="pfContact" data-contact-id="${esc(n.id)}">
                    <div class="pfContactData">
                        <dl class="pfFields">${campos}</dl>
                        ${pistaContato(k, [...others.values()])}
                        <div class="pfCredits">${origens}${agreement([...sources.keys()])}</div>
                        <span class="pfState"></span>
                    </div>
                    ${contactActions(label(n))}
                </div>`;
            });
            if (k !== "home") return row(k, title, values);
            const key = "cadastro_quod";
            presets.add(key);
            const previous = completed.has(key);
            const pending = results.get(key)?.estado === "Consulta em andamento";
            const action = `<div class="pfRowActions"><button type="button" class="plain" data-check="quod" data-preset="${key}" ${previous ? "data-completed" : ""} aria-haspopup="dialog">${icon(pending ? "clock" : previous ? "doc" : "consultar")}${pending ? "Quod em Andamento" : previous ? "Ver Consulta Quod" : "Consultar Quod"}</button></div>`;
            return row(k, title, values, 1, action);
        };
        const relatedRow = (k, title, ic, footer = "") =>
            row(
                ic,
                title,
                groups[k].map(({ n, e }) => {
                    const href = pessoas[n.id]
                        ? "#perfil/" + pessoas[n.id]
                        : n.estado === "processo" && /^processo_\d+$/.test(n.id)
                          ? "/app/processos/studio#trilha/" + n.id.split("_")[1]
                          : null;
                    const parent = k === "family" && e.de === root.id && parentRoles[e.vinculo]
                        ? d.identidade?.find((v) => v.label === parentRoles[e.vinculo] && sameValue(v.valor, n.rotulo)) : null;
                    const cited = new Set(parent?.fontes?.map((source) => source.chave));
                    const keys = sourceKeys(e);
                    const covered = keys.length && keys.every((key) => cited.has(key));
                    const duplicateRole = k === "family" && n.sub && [e.rotulo, parentRoles[e.vinculo]]
                        .some((role) => role && sameValue(role, n.sub));
                    const sub = [
                        e.rotulo,
                        n.estado === "processo"
                            ? n.meta?.Tribunal
                            : covered ? null : shortSource(e),
                        e.confianca_rotulo,
                        e.ate
                            ? "Até " + e.ate
                            : e.desde
                              ? "Desde " + e.desde
                              : null,
                    ].filter(Boolean);
                    const details = [
                        n.meta?.Assunto,
                        nodeDocument(n) || (duplicateRole ? null : n.sub),
                        n.meta?.["Valor da causa"],
                        href && n.tipo_pessoa === "PJ" ? "Cadastro e Sócios" : null,
                    ]
                        .filter(Boolean)
                        .join(", ");
                    const firm =
                        k === "family" &&
                        (linksByNode.get(n.id) || [])
                            .map((edge) => adjacent(edge, n.id))
                            .find(
                                (v) =>
                                    v?.tipo_pessoa === "PJ" &&
                                    v.id !== rede.raiz,
                            );
                    const tag = href ? "a" : "div";
                    const adicionar = ["family", "company", "others"].includes(k)
                        ? window.EstudioAlvos?.botaoAchado(nodeDocument(n), n.rotulo, title + " de " + displayName) || ""
                        : "";
                    return `<${tag} class="pfRelation" ${href ? `href="${href}"` : ""}><div class="grow">${info(label(n), sub.join(", "))}${details ? `<small>${esc(details)}</small>` : ""}${firm ? hint("Vínculo com " + firm.rotulo) : ""}</div>${href ? icon("arrow") : ""}</${tag}>${adicionar}${agreement([...keys, ...cited])}${evidence(parent)}`;
                }), 3, footer,
            );
        const status = pj ? root.meta?.situacao_cadastral : d.situacao;
        const results = new Map();
        const completed = new Map();
        for (const h of d.historico || []) {
            if (!results.has(h.chave)) results.set(h.chave, h);
            if (h.estado === "Consultado" && !completed.has(h.chave))
                completed.set(h.chave, h);
        }
        // A última tentativa prevalece, inclusive se estiver pendente ou tiver falhado.
        const respostas = [...results.values()].filter(h => h.estado === "Consultado");
        const historicoCredito = respostas.find(h => /^(credito_score_(pf|pj)|serasa)$/.test(h.chave));
        const credito = historicoCredito?.credito;
        const historicoDividas = respostas.filter(h => categoriaDaFonte(h.chave) === "dividas");
        // A dívida ativa pode vir positiva sem nenhuma inscrição detalhada.
        const dividasComRegistro = historicoDividas.filter(h => h.divida && !h.divida.nada);
        const dividasDetalhadas = dividasComRegistro.filter(h => h.divida.registros.length);
        const leituras = {
            credito: creditoEstudio.html(credito, { tamanho: "media", data: historicoCredito?.consultado_em,
                resultado: historicoCredito?.detalhes_url, fonte: historicoCredito?.chave, reunido,
                dividas: dividasDetalhadas.filter(h => h.chave === "protestos").map(h => ({ ...h.divida, fonte: h.chave })) }),
            dividas: dividasDetalhadas.map(h => dividaEstudio.html([{
                ...h.divida, centavos: Number.isFinite(h.divida.valor) ? Math.round(h.divida.valor * 100) : null,
                fonte: h.chave, nome: h.origem, logo: brandFor(h.chave)?.logo, resultado: h.detalhes_url,
            }], { tamanho: "media", separar: dividasComRegistro.length > 1 })).join(""),
        };
        const comRegistro = h => h.divida === undefined ? h.indicador?.estado === "irregular" : !!h.divida && !h.divida.nada;
        const sancoes = respostas.filter(h => h.sancao && categoriaDaFonte(h.chave) === "integridade" && comRegistro(h));
        leituras.integridade = sancaoEstudio.html(sancoes.map(h => ({ chave: h.chave, nome: h.origem, logo: brandFor(h.chave)?.logo, sancao: h.sancao })));
        const leituraPerfil = chave => leituras[chave] ? `<div data-leitura-perfil="${chave}"></div>` : "";
        const nadaConsta = h => h.divida === undefined ? (h.indicador?.estado === "nao_encontrado" || h.bloco?.nada_consta
            || /^(nada consta|sem protestos|consulta negativa|negativa)$/i.test(h.indicador?.label || h.resumo || "")) : h.divida?.nada === true;
        // Um selo só para a conclusão, na faixa da categoria e na linha da consulta.
        const sinalDaConsulta = h => h.divida === null ? seloValor("nao", "Sem Resposta")
            : nadaConsta(h) ? seloValor("ok", "Nada Consta") : h.divida ? seloValor("at", h.divida.registros?.length ? contar(h.divida.registros.length, "Registro", "Registros") : "Consta") : resultBadge(h);
        const situacaoRegular = /^(regular|ativa)$/i.test(status || "");
        const contar = (n, um, varios) => n + " " + (n === 1 ? um : varios);
        // O valor à direita da linha: [texto, tom]. "at" também conta em Com Registro.
        function valorCategoria(chave) {
            const daqui = respostas.filter(h => categoriaDaFonte(h.chave) === chave);
            const registros = daqui.filter(comRegistro);
            if (chave === "identidade") {
                if (d.obito === "Óbito registrado") return ["Óbito Registrado", "at"];
                if (status) return [tituloEstudio(status), situacaoRegular ? "ok" : "at"];
            }
            if (chave === "localizar" && totalContatos) return [contar(totalContatos, "Contato", "Contatos"), "achou"];
            if (chave === "vinculos") {
                const pessoas = groups.family.length + groups.others.length, empresas = groups.company.length;
                if (empresas && !pessoas && !pj) return [contar(empresas, "Empresa", "Empresas"), "achou"];
                if (empresas + pessoas) return [contar(empresas + pessoas, "Vínculo", "Vínculos"), "achou"];
            }
            if (chave === "bens" && (imoveis.length || groups.asset.length)) return [contar(imoveis.length + groups.asset.length, "Bem", "Bens"), "achou"];
            if (chave === "processos" && groups.law.length) return [contar(groups.law.length, "Processo", "Processos"), "achou"];
            if (chave === "credito" && reunido) return creditoEstudio.resumoReunido(reunido);
            if (chave === "credito" && credito?.destaque)
                return [credito.destaque, !credito.negativacoes ? "nao" : credito.negativacoes.nada ? "ok" : "at"];
            if (chave === "dividas") {
                if (dividasComRegistro.length) {
                    const soProtestos = registros.every(h => h.chave === "protestos");
                    const total = dividasComRegistro.reduce((n, h) => n + h.divida.total, 0);
                    const valores = registros.map(h => h.divida?.valor);
                    if (valores.every(Number.isFinite))
                        return [moedaEstudio.formatarCentavos(valores.reduce((soma, v) => soma + Math.round(v * 100), 0)), "at"];
                    if (!total) return [registros[0].resumo || "Com Registro", "at"];
                    return [soProtestos ? contar(total, "Protesto", "Protestos") : contar(total, "Registro", "Registros"), "at"];
                }
                if (daqui.some(h => h.divida === null) && !registros.length) return ["Sem Resposta", "nao"];
            }
            if (chave === "integridade" && sancoes.length)
                return [contar(sancoes.reduce((n, h) => n + h.sancao.total, 0), "Registro", "Registros"), "at"];
            if (registros.length) {
                const valores = registros.length === 1 && String(registros[0].resumo || "").match(/R\$\s?[\d.]+(?:,\d{2})?/g);
                return [valores?.length === 1 ? valores[0] : registros.length === 1 ? "Com Registro" : registros.length + " Com Registro", "at"];
            }
            if (chave === "credito" && d.renda != null) return [d.renda, "achou"];
            const regulares = daqui.filter(h => h.indicador?.estado === "regular").length;
            if (chave === "certidoes" && regulares) return [contar(regulares, "Regular", "Regulares"), "ok"];
            if (daqui.length && daqui.every(nadaConsta)) return [chave === "processos" ? "Sem Processos" : "Nada Consta", "ok"];
            return daqui.length ? ["Consultado", "achou"] : [];
        }
        const valores = new Map();
        function resumoCategoria(chave, faltam) {
            const [valor, tom = ""] = valorCategoria(chave);
            valores.set(chave, tom);
            return `<span class="pfSectionCount"></span>` + (valor ? `<span class="odCatValor" data-tom="${tom}">${tom ? seloValor(tom, valor) : valor}</span>`
                : faltam ? `<span class="odCatValor" data-falta>${seloResultado({ estado: "falta", texto: "Falta Consultar" })}</span>` : "");
        }
        function linhaFonte({ chave, titulo, origem = "", glyph = "doc", marca = brandFor(chave), h, ver = false, atributos = "" }) {
            const [nome, sigla] = nomeDaLinha(titulo);
            const dia = String(h?.consultado_em || "").split(" ")[0];
            const orgao = sigla || origem;
            const estado = { "Consulta em andamento": "em andamento", "Consulta indisponível": "sem resposta" }[h?.estado];
            const situacao = estado || (h ? "consultada" + (dia ? " em " + dia : "") : "nunca consultada");
            const duas = (larga, estreita) => larga === estreita ? esc(larga) : `<span class="pfLarga">${esc(larga)}</span><span class="pfEstreita">${esc(estreita)}</span>`;
            const quando = orgao
                ? duas(orgao + ", " + situacao, h ? (ORGAO_CURTO[orgao] || orgao) + ", " + (dia || situacao) : orgao)
                : duas(situacao[0].toUpperCase() + situacao.slice(1), dia ? "Em " + dia : situacao[0].toUpperCase() + situacao.slice(1));
            // Cortado, "Positiva com Efeitos de Negativa" diria o contrário. O texto inteiro fica na dica.
            const selo = h?.estado === "Consultado" ? sinalDaConsulta(h).replace(/Positiva com Efeitos? de Negativa/i, "Efeito de Negativa")
                .replace("<span ", `<span title="${esc(tituloEstudio(h.indicador?.label || h.resumo || ""))}" `)
                : estado ? resultBadge({ estado: h.estado })
                : seloResultado({ estado: "falta", texto: "Falta Consultar" });
            const simbolo = marca?.logo ? `<span class="odLogo">${mark(marca)}</span>` : `<span class="symbol">${icon(glyph)}</span>`;
            const busca = [tituloEstudio(titulo), origem, h?.resumo].filter(Boolean).join(" ");
            return `<div class="pfRow pfLinha" data-linha="${esc(chave)}" data-busca="${esc(busca)}" ${atributos}>
                ${ver ? `<a class="pfResult" data-fonte="${esc(chave)}" href="${escapeHtml(h.detalhes_url)}" aria-label="Ver ${esc(tituloEstudio(titulo))}"></a>` : ""}
                ${simbolo}<span class="pfLinhaTexto"><b title="${esc(tituloEstudio(titulo))}">${esc(nome)}</b><small ${h?.consultado_em ? `title="${esc(h.consultado_em)}"` : ""}>${quando}</small></span>
                ${selo}<div class="pfAvailability"></div>${ver ? icon("arrow") : ""}</div>`;
        }
        const linhaResultado = (h, atributos = "") => linhaFonte({ chave: h.chave, titulo: h.origem, h, ver: true, atributos });
        // O Próximo Passo das matrículas fica abaixo dos imóveis achados na linha de Bens. Sem bens
        // no quadro, fica abaixo do resultado da pesquisa no cartório.
        const pesquisaBens = completed.get("pesquisa_previa_bens");
        const lugarProximo = '<div class="pfProximo" data-proximo-bens hidden></div>';
        const proximoEmBens = pesquisaBens && (imoveis.length || groups.asset.length) ? lugarProximo : "";
        // A lista da ficha independe da vitrine. Apenas o catálogo atual libera a ação.
        const presets = new Set();
        function preset(key, title, glyph, source) {
            presets.add(key);
            const previous = completed.get(key);
            const proximo = key === "pesquisa_previa_bens" && previous && !proximoEmBens ? lugarProximo : "";
            return linhaFonte({ chave: key, titulo: title, origem: ["cnd_federal", "cndt"].includes(key) ? "" : source, glyph, h: previous || results.get(key), ver: !!previous,
                atributos: `data-kind="${glyph}" data-preset="${key}" ${previous ? "data-completed" : "data-offer"}` }) + proximo;
        }
        function linhaLocal({ chave, uf, municipio, nome, marca }, title) {
            const lugar = nome || (municipio ? municipio + "/" + uf : uf);
            return linhaFonte({ chave, titulo: title, origem: lugar, glyph: "mapa", marca,
                atributos: `data-lugar="${esc(lugar)}" data-kind="doc" data-local="${esc(chave)}" data-uf="${esc(uf)}" data-municipio="${esc(municipio)}" data-offer` });
        }
        const familyHistory = !pj && groups.family.length > 0 && completed.has("investigativa_cpf");
        if (familyHistory) presets.add("investigativa_cpf");
        const familyAction = familyHistory
            ? `<div class="pfRowActions"><button type="button" class="plain" data-check="parentes" data-preset="investigativa_cpf" data-completed aria-haspopup="dialog">${icon("doc")}Contatos e Parentes${results.get("investigativa_cpf")?.estado === "Consulta em andamento" ? " em Andamento" : ""}</button></div>`
            : "";
        const identity = identityFields(d, root, groups.family.map(({ e }) => e), adjacent);
        const conflictingBirth = identity.filter((v) => v.label === "Nascimento").length > 1;
        const sameValue = (a, b) => fieldKey(a) === fieldKey(b);
        const headerName = !pj && identity.find((v) => v.label === "Nome" && sameValue(v.valor, name));
        const nameSources = [...new Map((headerName?.fontes || []).filter((source) => source.chave)
            .map((source) => [source.chave, source])).values()];
        function nameBadge() {
            const count = nameSources.length;
            if (!count) return "";
            const text = count === 1 ? "1 Fonte" : count + " Fontes";
            return `<button type="button" id="pfNameSources" class="pfPill" data-tone="gray" aria-label="${text} para o nome. Ver origens e datas" aria-haspopup="dialog">${text}<span class="pfSoCelular">do Nome</span></button>`;
        }
        const parents = new Set(groups.family.filter(({ e }) => e.de === root.id)
            .map(({ e }) => parentRoles[e.vinculo]).filter(Boolean));
        const present = new Set([...parents, ...identity.map((v) => v.label)]);
        if (p.nome || d.resumo?.nome) present.add("Nome");
        const complements = [
            ["cadastro_pf", "Receita Federal", ["Nome", "Nascimento", "Mãe", "Inscrição no CPF"]],
            ["cadastro_quod", "Quod", ["Nome", "Nascimento"]],
            ["investigativa_cpf", "Fonte Privada", ["Nome", "Nascimento", "Mãe", "Pai", "Profissão", "Estado civil", "Nacionalidade", "Escolaridade"]],
            ["renda_presumida", "Sollos (Estimativa)", ["Profissão", "Fonte de renda"]],
        ].flatMap(([key, title, fields]) => {
            const missing = fields.filter((label) => !present.has(label));
            return missing.length ? [[key, title, missing.map(tituloEstudio).join(", ")]] : [];
        });
        function evidence(field) {
            const sources = field?.fontes || [];
            if (!sources.length) return "";
            const links = sources.map((source) => {
                const date = source.consultado_em?.split(" ")[0] || "Data não informada";
                const text = tituloEstudio(source.origem) + ", " + date;
                return `<a data-fonte="${esc(source.chave)}" href="${escapeHtml(source.detalhes_url)}" title="${esc(source.consultado_em || text)}">${sourceMarks([source.chave])}<span>${esc(text)}</span>${icon("arrow")}</a>`;
            });
            return `<div class="pfEvidence">${links.join("")}</div>`;
        }
        function personalRows() {
            const counts = new Map();
            for (const field of identity) counts.set(field.label, (counts.get(field.label) || 0) + 1);
            // A filiação que já consta em Parentes não aparece de novo nesta lista.
            for (const role of parents) counts.set(role, (counts.get(role) || 0) + 1);
            const conflicts = (field) => field.label === "Nome" || counts.get(field.label) > 1;
            // O nome coincidente já está no cabeçalho, com as respectivas origens.
            const fields = identity.filter((v) => v !== headerName && (!conflictingBirth || v.label !== "Idade"))
                .sort((a, b) => Number(conflicts(b)) - Number(conflicts(a))
                    || (conflicts(a) ? a.label.localeCompare(b.label, "pt-BR") : 0));
            const values = fields.map((field) => {
                const { label, fontes } = field;
                const tags = [
                    conflicts(field) ? badge("Divergência", "orange") : "",
                    agreement(fontes.map((source) => source.chave)),
                    fontes.some((f) => f.chave === "renda_presumida") ? badge("Estimativa Sollos", "gray") : "",
                ].join("");
                return `<div class="pfFact"><div class="pfFactTitle">${esc(tituloEstudio(label))}${tags}</div>
                    ${info(identityValue(field, profileType))}
                    ${evidence(field) || "<small>Quadro, data não informada</small>"}</div>`;
            });
            return row("identidade", "Dados Pessoais", values, Math.max(4, fields.filter(conflicts).length));
        }
        const isJudicial = (key) => /^(tj|trf|trt|tse|ceat_trt|pdpj_processos_|certidao_(tj|trf|stj))/.test(key);
        // Logo oficial quando a Justiça tem uma marca só; ícone quando o botão reúne vários tribunais.
        const orgaos = "/images/orgaos/";
        const justicas = [
            ["Estadual", /^(tj|certidao_tj|pdpj_processos_tj(?!m(sp|mg|rs)))/, "court"],
            ["Federal", /^(trf|certidao_trf|pdpj_processos_trf)/, "", orgaos + "justica-federal.svg"],
            ["Trabalho", /^(ceat_trt|trt|pdpj_processos_trt)/, "", orgaos + "mini/justica-trabalho.webp"],
            ["Eleitoral", /^(tse|pdpj_processos_tse)/, "", orgaos + "tse.png"],
            ["Militar", /^pdpj_processos_tjm(sp|mg|rs)/, "escudo"],
            ["STJ", /^(certidao_stj|pdpj_processos_stj)/, "", orgaos + "mini/stj.webp"],
        ];
        const assuntos = [
            ["Cíveis", /civel/, "balanca"],
            ["Criminais", /criminal|folha_corrida/, "martelo"],
            ["Inventários", /inventario/, "rede"],
            ["Execuções Fiscais", /execucao_fiscal/, "recibo"],
            ["Execuções Patrimoniais", /execucao_patrimonial/, "home"],
            ["Falência e Insolvência", /falencia|insolvencia/, "queda"],
        ];
        const judicial = [...justicas, ...assuntos];
        const matchesCourt = (index, key) => isJudicial(key) && judicial[index][1].test(key);
        const shortcuts = (title, glyph, content) =>
            `<div class="pfRow pfChoices" data-offer data-kind="${glyph}"><div class="pfLabel"><span class="symbol">${icon(glyph)}</span>${title}</div><div class="pfLinks">${content}</div></div>`;
        const quadroJudicial = (title, itens) => `<div class="pfRow pfJudicial" data-offer data-kind="processo"><div class="pfLabel">${title}</div><div class="pfGrade">${itens.map((item) => {
            const [nome, , glyph, logo] = item;
            const marca = logo ? `<span class="odLogo"><img src="${logo}" alt="" loading="lazy"${nome === "Eleitoral" ? " data-recorte" : ""}></span>` : `<span class="symbol">${icon(glyph)}</span>`;
            return `<button type="button" disabled data-judicial="${judicial.indexOf(item)}" aria-haspopup="dialog">${marca}<span class="grow">${nome}</span>${icon("arrow")}</button>`;
        }).join("")}</div></div>`;
        const camposAusentes = complements.length
            ? shortcuts("Campos Ausentes", "identidade", `<button type="button" data-check="complemento" aria-haspopup="dialog">${icon("busca")}Complementar Dados Pessoais</button>`) : "";
        const debts = [
            ["pgfn_devedores", "Devedores da União", "PGFN"],
            ["cadin_nacional", "Pendências Federais", "CADIN Nacional"],
            ["protestos", "Protestos em Cartório", "Cenprot Nacional"],
        ];
        const fiscal = [
            ["cnd_federal", "CND Federal", "Receita Federal e PGFN"],
            ["cndt", "CNDT", "Justiça do Trabalho"],
            ["mte_certidao_debitos", "Débitos Trabalhistas", "Ministério do Trabalho"],
            ["cnd_estadual", "CND Estadual", "Por Estado"],
            ["cnd_municipal", "CND Municipal", "Por Município"],
        ];
        const assets = [
            ["sigef_parcelas", "Parcelas Rurais", "INCRA"],
            ["inpi_marcas_titular", "Marcas Registradas", "INPI"],
            ["pesquisa_previa_bens", "Imóveis por Estado", "Registro de Imóveis"],
        ];
        const integrity = [
            ["improbidade", "Condenações por Improbidade", "CNJ"],
            ["ceis", "Empresas e Pessoas Inidôneas", "CEIS"],
            ["cnep", "Punições da Lei Anticorrupção", "CNEP"],
            ["tcu_contas_irregulares", "Contas Julgadas Irregulares", "TCU"],
        ];
        const privada = ["investigativa_cpf", "Contatos, Endereços e Parentes", "Fonte Privada"];
        const societaria = ["participacao_societaria", "Participação em Empresas", "Receita Federal"];
        const renda = ["renda_presumida", "Renda Presumida e Classe Econômica", "Fonte Privada"];
        // Registre todos os atalhos antes de desenhar: o Histórico não repete a fonte que já tem linha.
        const linhasDe = (glyph, ...entries) => entries.map(([key, title, source]) => [key, preset(key, title, glyph, source)]);
        // Cada lugar dos endereços da ficha é uma linha de CND; a escolha livre vem depois, como Outro.
        const linhasFiscais = fiscal.flatMap(([key, title, source]) => {
            const locais = (data.locais || []).filter((l) => l.chave === key);
            const outro = locais.length ? key === "cnd_estadual" ? "Outro Estado" : "Outro Município" : source;
            return [...locais.map((local) => ["", linhaLocal(local, title)]), ...linhasDe("doc", [key, title, outro])];
        });
        // Fonte fora do ar sem resposta anterior fica só no bloco Fora do Ar, nunca repetida no Histórico.
        const indisponiveis = [...results.values()].filter(h => h.estado === "Consulta indisponível" && !completed.has(h.chave));
        const historyRows = chave => [...results.values()]
            .filter(h => categoriaDaFonte(h.chave) === chave && !indisponiveis.includes(h)
                && !(chave === "credito" && reunido && basesCreditoEstudio.base(h.chave))
                && (!presets.has(h.chave) || completed.get(h.chave) !== h));
        const cadastral = pj ? ["cadastro", "CNPJ e Sócios", "Receita Federal"] : ["cadastro_pf", "Situação do CPF", "Receita Federal"];
        const score = [pj ? "credito_score_pj" : "credito_score_pf", "Score e Negativações", "Boa Vista"];
        const consultaCredito = reunido && [...results.values()].find(h =>
            ["serasa", "quod_restritivo_acoes"].includes(h.chave) && h.estado === "Consultado");
        const acoesCredito = consultaCredito ? `<div class="creditoAcoes">
            ${consultaCredito.comprovante_url ? `<a class="odBotao" href="${esc(consultaCredito.comprovante_url)}" target="_blank" rel="noopener">Comprovante</a>` : ""}
            <a class="odBotao principal" href="${esc(consultaCredito.detalhes_url)}" data-credito-resultado="${esc(consultaCredito.chave)}">Ver Resultado</a>
        </div>` : "";
        const blocos = {
            identidade: {
                dados: pj ? row("doc", "CNPJ", [
                    status ? info(status) : "",
                    ...identity.filter((v) => v.valor && !sameValue(v.valor, name)).map((v) => info(identityValue(v, profileType), tituloEstudio(v.label))),
                ].filter(Boolean), 1) : personalRows(),
                linhas: linhasDe("doc", cadastral), atalhos: pj ? "" : camposAusentes,
                fontes: [cadastral, ...(pj ? [] : complements.filter(([chave]) => chave !== "cadastro_pf"))],
            },
            localizar: {
                dados: contacts("home", pj ? "Sede" : "Endereços") + contacts("telefone", "Telefones") + contacts("email", "E-mails"),
                fontes: [["cadastro_quod", "Endereços e Telefones", "Quod"], ...(pj ? [] : [privada])],
            },
            vinculos: {
                dados: relatedRow("company", pj ? "Sócios e Empresas" : "Empresas", "empresa")
                    + relatedRow("family", "Parentes", "pessoa", familyAction) + relatedRow("others", "Vínculos", "rede"),
                linhas: [...linhasDe("empresa", societaria), ...(pj || familyHistory ? [] : linhasDe("email", privada))],
                fontes: [societaria, ...(pj ? [] : [privada])],
            },
            bens: { dados: (imoveis.length ? `<div class="pfRow pfImoveis"><span class="pfLabel" hidden>Imóveis</span>
                <div class="pfItem">${imovelEstudio.cartoesBens(imoveis)}</div></div>` : "")
                + relatedRow("asset", "Bens", "home", proximoEmBens), linhas: linhasDe("home", ...assets), fontes: assets },
            dividas: { dados: leituraPerfil("dividas"), linhas: linhasDe("wallet", ...debts), fontes: debts },
            credito: {
                dados: leituraPerfil("credito") +
                    (d.renda != null ? row("wallet", "Renda Presumida", [info(d.renda, "Estimativa")]) : ""),
                linhas: reunido ? linhasDe("wallet", ...(pj ? [] : [renda])) : linhasDe("wallet", score, ...(pj ? [] : [renda])),
                fontes: reunido ? reunido.bases.filter(b => !b.consultada).map(b => [chaveBase(b.chave), b.nome]) : [score, ...(pj ? [] : [renda])],
                atalhos: acoesCredito,
            },
            processos: {
                dados: relatedRow("law", "Processos", "processo"),
                linhas: linhasDe("processo", ["tjsp_eproc_distribuicao_primeiro_grau", "Distribuição de 1º Grau", "TJSP"]),
                atalhos: quadroJudicial("Por Justiça", justicas) + quadroJudicial("Por Assunto", assuntos),
                fontes: [["busca_processual_nacional", "Busca Nacional", "Uma consulta nos tribunais de todo o Brasil"]],
            },
            certidoes: { linhas: linhasFiscais, fontes: fiscal },
            integridade: { dados: leituraPerfil("integridade"), linhas: linhasDe("doc", ...integrity), fontes: integrity },
        };
        const body = listaCategorias(ordem.map(chave => secao(chave, blocos[chave])));
        const progress = [...presets].filter((key) => completed.has(key)).length;
        const remaining = presets.size - progress;
        const limpas = respostas.filter(nadaConsta).length;
        const registradas = ordem.filter(chave => chave !== "identidade" && (valores.get(chave) === "at" || (chave === "processos" && groups.law.length)));
        const obito = d.obito === "Óbito registrado";
        const situacao = celula(status ? situacaoRegular ? "ok" : "at" : "falta", status ? situacaoRegular ? "check" : "alerta" : "busca",
            rotuloDocumento(docType), status ? esc(tituloEstudio(status)) : "Consultar", 'data-check="cadastro" aria-haspopup="dialog"')
            + (pj ? "" : celula(obito ? "at" : d.obito ? "ok" : "falta", obito ? "alerta" : d.obito ? "check" : "busca",
                "Óbito", d.obito ? esc(tituloEstudio(d.obito.replace(/^óbito /i, ""))) : "Consultar", 'data-check="obito" aria-haspopup="dialog"'))
            + (limpas ? celula("ok", "check", "Nada Consta", contar(limpas, "Consulta", "Consultas"), 'data-situacao="limpas"') : celula("nada", "check", "Nada Consta", "Nenhuma Ainda"))
            + (registradas.length ? celula("at", "alerta", "Com Registro", contar(registradas.length, "Categoria", "Categorias"), 'data-situacao="registros"') : "")
            + medidor(progress, presets.size, progress + " de " + presets.size, remaining ? "Faltam " + remaining : "Tudo Consultado");
        const selo = (tom, desenho, texto) => `<span class="pfSelo" data-tom="${tom}">${desenho}${texto}</span>`;
        const selos = selo(status ? situacaoRegular ? "ok" : "at" : "falta", icon(status ? situacaoRegular ? "check" : "alerta" : "busca"),
            status ? esc(tituloEstudio(status)) : "Consultar " + docType)
            + (registradas.length ? selo("at", icon("alerta"), contar(registradas.length, "Registro", "Registros")) : "")
            + selo("", `<i style="--feito:${presets.size ? progress / presets.size * 100 : 0}%"></i>`, progress + " de " + presets.size);
        const monitor = "/app/monitoramento?estudio=1#acompanhar/" + Number(p.id);
        const originLogo = (edge) =>
            sourceMarks([edge.fonte || edge.origem, ...(edge.fontes || [])]) ||
            mark(null, edge.investigacao_id ? "rede" : "doc");
        const originRows = f.origens
            .map(
                (o) =>
                    `<div class="pfOrigin">${originLogo(o)}<div class="grow">${info(tituloEstudio(o.papel), [src(o.fonte, true), o.created_at && dataOrigem(o.created_at.slice(0, 19).replace(" ", "T") + "Z"), o.partida && "Via " + tituloEstudio(o.partida)].filter(Boolean).join(", "))}${o.lote || o.investigacao_id ? `<a class="link" data-fonte="${esc(o.fonte)}" href="${o.lote ? "/app/consulta/lote/" + Number(o.lote) : "#caso/" + Number(o.investigacao_id)}">${esc(o.nome || "Ver consulta")} ${icon("arrow")}</a>` : ""}</div></div>`,
            )
            .join("");
        const graph = [
            groups.home[0],
            groups.telefone[0],
            groups.company[0] || groups.family[0] || groups.asset[0],
        ];
        const graphLabels = [
            "Endereços",
            "Telefones",
            groups.company.length
                ? "Empresas"
                : groups.family.length
                  ? "Parentes"
                  : "Bens",
        ];
        const sharedPhone = graph[1] && sharedWith(graph[1].n)[0];
        const sharedNode = sharedPhone
            ? `<div class="stem vShared"></div><div class="vNode">${nodeAvatar(sharedPhone)}<span class="warn">Telefone em comum</span><b>${esc(label(sharedPhone))}</b>${nodeDocumentLine(sharedPhone)}<small>Indício de vínculo</small>${pessoas[sharedPhone.id] ? `<a class="link" href="#perfil/${Number(pessoas[sharedPhone.id])}">Abrir Ficha</a>` : ""}</div>`
            : "";
        const graphNodes = graph
            .map(
                (item, i) =>
                    `<div><div class="stem"></div><div class="vNode">${item && nodeAvatar(item.n) || `<span class="symbol">${icon(["pin", "telefone", "doc"][i])}</span>`}<small>${graphLabels[i]}</small><b>${item ? esc(textoFicha(label(item.n))) : "Sem informação"}</b>${item ? `${nodeDocumentLine(item.n)}<small>${esc([shortSource(item.e), item.e.visto_em].filter(Boolean).join(", "))}</small><button data-evidence="${i}">Ver Origem</button>` : ""}</div>${i === 1 ? sharedNode : ""}</div>`,
            )
            .join("");
        const back = profileTrail.at(-1)?.to === location.hash
            ? { label: "Ficha Anterior", id: "pfReturn", run: () => history.back() }
            : { label: "Pessoas", href: "#pessoas" };
        const novaConsulta = () => consultarPessoa();
        function profileHeader(index) {
            // A primeira aba já mantém Nova Consulta ao lado da busca durante a rolagem.
            setHeader("Ficha", {
                pageTitle: false,
                back,
                actions: index === 0 ? "" :
                    `<button type="button" id="pfConsult" class="primary" aria-haspopup="dialog">${icon("busca")}Consultar</button>`,
            });
            if (index !== 0) $("#pfConsult").onclick = novaConsulta;
        }
        profileHeader(0);
        // O caso de onde a pessoa veio; sem ele, o que o perfil resolveu; por último, o primeiro da lista.
        const casoDe = id => f.casos?.find(c => c.id === Number(id));
        const casoAberto = casoDe(position?.caso) || casoDe(history.state?.caso) || casoDe(data.caso) || f.casos?.[0];
        el.innerHTML = `<div id="pfV4"><div class="vMain">
        ${cabecalho({
            tipo: profileType,
            avatar,
            identidade: `<div class="pfIdentity">
                <small class="pfKicker">${pj ? "Pessoa Jurídica" : "Pessoa Física"}</small>
                <div class="pfName"><h1>${esc(displayName)}</h1>${nameBadge()}</div>
                <div class="vDocument">
                    <b>${esc(titleDoc)}</b>
                    <button type="button" data-copy="${esc(p.documento)}" title="Copiar sem pontuação" aria-label="Copiar ${docType}">${icon("copiar")}</button>
                    ${!conflictingBirth && d.resumo?.idade ? "<small>" + esc(d.resumo.idade) + " anos</small>" : ""}
                </div>
            </div>`,
            acoes: `<div class="pfActions">
                <button type="button" id="pfCompletar" class="odBotao principal" aria-haspopup="dialog">${completarIcone}Completar Ficha<span class="odBotaoPreco" hidden></span></button>
                ${acoesEstudio.montar(displayName, [
                    { id: "pfPrint", icone: "baixarFicha", titulo: "Gerar PDF da Ficha", apoio: "Arquivo para salvar ou enviar" },
                    casoAberto && { id: "pfAttach", icone: "pastaMais", titulo: "Adicionar a um Caso", apoio: "Juntar com outras pessoas" },
                    { href: monitor, icone: "bell", titulo: "Acompanhar Mudanças", apoio: "Receber aviso se algo mudar" },
                ])}
            </div>`,
            selos, situacao, origem: procedencia(f.procedencia), vistas: abas(f.casos, casoAberto),
        })}
        <div data-page="0">
        ${filtros()}
        <div class="pfPaper">
        <div id="pfEmpty" hidden>Nenhum item neste filtro. <button id="pfClear">Mostrar Tudo</button></div>
        ${rede.truncado ? '<div class="notice">Dados parciais nesta ficha.</div>' : ""}
        ${body}
        <details class="pfOffline vSheet" hidden>
            <summary>${icon("clock")}<span><b></b><small>Nada foi cobrado</small></span>${icon("arrow")}</summary>
            <div></div>
        </details>
        <article class="pfOffers vSheet" data-kind="organizar">
            <div class="vHeading"><h2>Explorar por Assunto</h2><small id="pfExtraCount" role="status"></small></div>
            <p>Consultas disponíveis fora dos atalhos, sem histórico nesta ficha.</p>
            <label class="vFind">${icon("busca")}<input id="pfExplore" type="search" placeholder="Buscar por fonte ou órgão" aria-label="Buscar nas fontes complementares"></label>
            <div id="pfOptions"></div>
            <p id="pfExtraEmpty" hidden></p>
            <button id="allSources" class="plain">Catálogo Completo ${icon("arrow")}</button>
        </article>
        </div></div>
        <div data-page="1" hidden><div class="boardBar"><h2>Vínculos em Destaque</h2><button id="toBoard" class="primary">${icon("expandir")}Abrir Quadro Investigativo</button></div>
        <article class="vGraph"><div class="vNode center">${identidadeEstudio.avatar(profileType, "nodeAvatar")}<b>${esc(displayName)}</b><br>${esc(titleDoc)}</div><div class="stem"></div><div class="branches">${graphNodes}</div></article></div>
        <article data-page="2" class="vSheet more" id="pfSources" hidden><div class="vHeading"><h2>Origens por Informação</h2></div>${Object.values(
            groups,
        )
            .flat()
            .map(
                ({ n, e }) =>
                    `<div class="evidence" data-proof="${esc(n.id)}">${originLogo(e)}<div class="grow proofData"><div>${esc(textoFicha(label(n)))}<small>${esc(e.fonte_rotulo || shortSource(e))}</small></div>${e.visto_em ? `<small>${esc(e.visto_em)}</small>` : ""}</div></div>`,
            )
            .join("")}
        <h2 id="pfOrigens" tabindex="-1">Consultas e Casos</h2>${originRows || "<p>Nenhuma origem registrada.</p>"}</article>
        <article data-page="3" class="vSheet notebook" hidden><div class="vHeading"><h2>Anotações da Investigação</h2></div>
        <div id="pfHistory"></div><p>Registre tentativas de contato, visitas e próximos passos.</p><textarea id="pfNote" aria-label="Anotações da Ficha" maxlength="10000" placeholder="Escreva uma anotação…">${esc(estado.nota)}</textarea>
        <div class="line"><small id="pfSaved" role="status">Só na sua conta</small><button id="saveNote" class="primary">Salvar</button></div></article>
        </div>
        </div>`;
        for (const section of all(".pfSection")) {
            const count = section.querySelectorAll("[data-preset]").length;
            const done = section.querySelectorAll("[data-completed]").length;
            // Com valor na linha e nada consultado, "0 de 2" só confundiria.
            if (count && (done || !section.querySelector(".odCatValor[data-tom]")))
                section.querySelector(".pfSectionCount").textContent = done + " de " + count + (count === 1 ? " fonte consultada" : " fontes consultadas");
            const chave = section.dataset.categoria;
            section.querySelector(".odCatAbre").onclick = () => {
                const abrir = !section.hasAttribute("data-aberta");
                fechadas[abrir ? "delete" : "add"](chave);
                abertas[abrir ? "add" : "delete"](chave);
                mostrarCategoria(section, abrir);
                if (abrir && chave === "credito") creditoEstudio.animar(section.querySelector("[data-leitura-perfil]"));
            };
        }
        const offline = $(".pfOffline");
        const offlineRows = new Set();
        for (const item of el.querySelectorAll(".pfRow[data-preset]:not([data-completed])")) {
            const key = item.dataset.preset;
            if (results.get(key)?.estado !== "Consulta indisponível" || offlineRows.has(key)) continue;
            offlineRows.add(key);
            offline.querySelector("div").append(item);
        }
        for (const h of indisponiveis) {
            if (offlineRows.has(h.chave)) continue;
            offlineRows.add(h.chave);
            offline.querySelector("div").insertAdjacentHTML("beforeend", linhaResultado(h));
        }
        for (const section of all(".pfSection")) {
            if (!section.querySelector(".pfRow, [data-leitura-perfil]"))
                section.querySelector(".odCatCorpo > div").innerHTML = '<p class="pfCatNada">As fontes daqui estão fora do ar agora.</p>';
        }
        for (const button of all(".pfAnteriores")) button.onclick = () => {
            const abrir = button.getAttribute("aria-expanded") !== "true";
            button.setAttribute("aria-expanded", String(abrir));
            button.querySelector("span").textContent = abrir ? "Mostrar Menos" : "Ver Consultas Anteriores";
            filterProfile();
        };
        for (const leitura of all("[data-leitura-perfil]")) creditoEstudio.montar(leitura, leituras[leitura.dataset.leituraPerfil]);
        const counts = { all: presets.size, results: progress, new: remaining };
        for (const button of all(".pfFilters [data-mode]"))
            button.querySelector("span").textContent = counts[button.dataset.mode];
        const seletorCaso = $("#pfCaso");
        if (seletorCaso) seletorCaso.onchange = () => {
            history.replaceState({ ...history.state, caso: Number(seletorCaso.value) }, "");
            $("#pfResumo").href = "#resumo/" + Number(seletorCaso.value);
            $("#pfCasoConta").textContent = `${seletorCaso.selectedIndex + 1} de ${seletorCaso.length} casos`;
        };
        const note = $("#pfNote"),
            saved = $("#pfSaved"),
            save = $("#saveNote");
        let revision = data.revisao;
        const find = $("#pfFind");
        const apply = (mode) => {
            for (const b of all(".pfFilters [data-mode]"))
                b.setAttribute("aria-pressed", String(b.dataset.mode === mode));
            profileLimits();
        };
        find.oninput = () => {
            $("#pfExplore").value = "";
            profileLimits();
        };
        $("#pfExplore").oninput = filterProfile;
        for (const b of all(".pfFilters [data-mode]"))
            b.onclick = () => apply(b.dataset.mode);
        $("#pfClear").onclick = () => {
            find.value = "";
            $("#pfExplore").value = "";
            apply("all");
        };
        passo?.abort();
        passo = new AbortController();
        const options = $(".odAcoes");
        const nova = $("#pfSummaryConsult");
        const footer = $("#pfNav");
        const sheet = options.querySelector(".odAcoesLista");
        const actions = $(".pfActions");
        const hero = actions.parentElement;
        const nomeBotao = $("#pfNameSources");
        const mobile = matchMedia("(max-width: 760px)");
        // Mantém uma única instância de cada ação, inclusive após girar a tela.
        const layoutActions = () => {
            if (!actions.isConnected) return;
            actions.classList.toggle("odBarraCelular", mobile.matches);
            (mobile.matches ? $("#pfV4") : hero).append(actions);
            if (mobile.matches) sheet.querySelector("header").after(nova);
            else footer.append(nova);
            nova.className = mobile.matches ? "odAcao" : "odBotao";
            nova.innerHTML = mobile.matches
                ? acoesEstudio.miolo({ icone: "busca", titulo: "Nova Consulta", apoio: "Escolher o que consultar agora" })
                : novaConsultaNaBarra;
            // No celular o nome divide a linha só com o ícone. As fontes dele ficam no resto do cabeçalho.
            if (nomeBotao) (mobile.matches ? $("#pfMais") : $(".pfName")).append(nomeBotao);
            options.open = false;
        };
        layoutActions();
        mobile.addEventListener("change", layoutActions, { signal: passo.signal });
        const selosBotao = $(".pfSelos");
        const abrirCabecalho = aberto => selosBotao.setAttribute("aria-expanded",
            String($(".vHero").toggleAttribute("data-aberto", aberto)));
        abrirCabecalho(!!restore?.cabecalho);
        selosBotao.onclick = () => abrirCabecalho();
        for (const button of all("[data-situacao]")) button.onclick = () => {
            view(0);
            find.value = "";
            if (button.dataset.situacao === "registros") registradas.forEach(chave => fechadas.delete(chave) || abertas.add(chave));
            apply(button.dataset.situacao === "registros" ? "all" : "results");
            const alvo = button.dataset.situacao === "registros" ? $(`[data-categoria="${registradas[0]}"]`) : $("#pfNav");
            alvo.scrollIntoView({ block: "start" });
        };
        el.querySelector("#pfV4").addEventListener("click", (event) => {
            const acaoBem = event.target.closest('[data-im-acao="bem"]');
            if (acaoBem) {
                const { atalho } = imoveis[Number(acaoBem.dataset.indice)];
                return consultarPessoa({ fontes: [atalho.chave], campos: atalho.campos, origem: acaoBem });
            }
            const creditoResultado = event.target.closest("[data-credito-resultado]");
            if (creditoResultado) {
                event.preventDefault();
                return consultarPessoa({ familia: "credito", fonte: creditoResultado.dataset.creditoResultado, resultado: creditoResultado.href });
            }
            const leitura = event.target.closest(".creditoMedia .creditoVer[data-fonte-perfil]");
            if (leitura) {
                event.preventDefault();
                return consultarPessoa({ fonte: leitura.dataset.fontePerfil, resultado: leitura.getAttribute("href") });
            }
            const achado = event.target.closest("[data-achado]");
            if (achado) return window.EstudioAlvos.abrirAchado(achado);
            const button = event.target.closest("[data-consultar]");
            if (button) {
                const { consultar: fonte, uf, municipio } = button.dataset;
                return consultarPessoa({ fonte, uf, municipio, familia: uf ? "certidoes" : undefined });
            }
            abrirResultado(event, consultarPessoa);
        });
        function view(index) {
            profileHeader(index);
            for (const screen of all("#pfV4 [data-page]"))
                screen.hidden = Number(screen.dataset.page) !== index;
            for (const b of all("#pfV4 [data-view]")) {
                const on = Number(b.dataset.view) === index;
                b.classList.toggle("on", on);
                if (on) b.setAttribute("aria-current", "page");
                else b.removeAttribute("aria-current");
                b.setAttribute("aria-pressed", String(on));
            }
            el.scrollTop = 0;
            // Nas outras vistas o principal é o do topo. Mais Ações continua à mão.
            $("#pfCompletar").hidden = index !== 0;
            if (index === 3) note.focus({ preventScroll: true });
        }
        for (const b of all("#pfV4 [data-view]"))
            b.onclick = () => view(Number(b.dataset.view));
        const verOrigens = $("#pfVerOrigens");
        if (verOrigens) verOrigens.onclick = () => {
            view(2);
            $("#pfOrigens").focus({ preventScroll: true });
            $("#pfOrigens").scrollIntoView({ block: "center" });
        };
        for (const b of all("[data-evidence]"))
            b.onclick = () => {
                view(2);
                const key = graph[Number(b.dataset.evidence)].n.id;
                all("[data-proof]")
                    .find((item) => item.dataset.proof === key)
                    ?.scrollIntoView({ block: "center" });
            };
        const capture = () => ({
            top: el.scrollTop,
            caso: $("#pfCaso")?.value,
            draft: note.value !== (estado.nota ?? "") ? note.value : undefined,
            revision,
            term: find.value,
            mode: $(".pfFilters [aria-pressed=true]").dataset.mode,
            fechadas: [...fechadas], abertas: [...abertas],
            cabecalho: $(".vHero").hasAttribute("data-aberto"),
            expanded: all(".pfMore").map(b => b.getAttribute("aria-expanded") === "true"),
        });
        for (const link of all('#pfV4 a[href^="#perfil/"]'))
            link.addEventListener("click", (event) => {
                if (
                    event.ctrlKey ||
                    event.metaKey ||
                    event.shiftKey ||
                    event.altKey ||
                    link.hash === location.hash
                )
                    return;
                if (profileTrail.length >= 20) profileTrail.shift();
                profileTrail.push({ from: location.hash, to: link.hash, ...capture() });
            });
        for (const b of all("[data-register]")) {
            b.setAttribute("aria-haspopup", "dialog");
            b.onclick = () => tentativa(b);
        }
        function tentativa(origem) {
            const contato = origem.closest(".pfContact").dataset.contactId;
            const alvo = textoFicha(label(nodes.get(contato)));
            const vinculo = caso && f.origens?.find(o => Number(o.investigacao_id) === Number(caso));
            const form = document.createElement("form");
            form.id = "pfRegister";
            form.className = "modoEstudio";
            form.innerHTML = `<fieldset><legend>Como Foi o Contato?</legend><div class="mt">
                <button type="button" data-choice="confirmado" aria-pressed="false">Confirmado</button>
                <button type="button" data-choice="sem_resposta" aria-pressed="false">Sem Resposta</button>
                <button type="button" data-choice="descartado" aria-pressed="false">Descartado</button>
            </div></fieldset>
            <label>Anotação da Ficha<textarea maxlength="10000" rows="3" placeholder="O que você verificou?"></textarea></label>
            <p role="alert"></p>`;
            const texto = form.querySelector("textarea");
            texto.value = note.value;
            form.append(estudioModos.contexto(caso ? tituloEstudio(vinculo?.nome) || "#" + caso : "Sem Caso"));
            const salvar = estudioModos.botao(caso ? "Salvar no Caso" : "Salvar na Ficha", form);
            salvar.disabled = true;
            let escolha;
            const opcoes = form.querySelectorAll("[data-choice]");
            for (const opcao of opcoes) {
                opcao.onclick = () => {
                    escolha = opcao.dataset.choice;
                    for (const outra of opcoes) outra.setAttribute("aria-pressed", String(opcao === outra));
                    salvar.disabled = false;
                };
            }
            form.onsubmit = async e => {
                e.preventDefault();
                if (!escolha || salvar.disabled) return;
                salvar.disabled = true;
                texto.readOnly = true;
                form.querySelector("fieldset").disabled = true;
                const erro = form.querySelector("[role=alert]");
                erro.textContent = "";
                const ok = await storeProfile(contato, escolha, true, false, texto.value, erro);
                if (!form.isConnected) return;
                if (ok) return EstudioGaveta.fechar();
                form.querySelector("fieldset").disabled = false;
                texto.readOnly = false;
                salvar.disabled = false;
            };
            EstudioGaveta.abrir({
                tamanho: "menor", titulo: "Registrar Tentativa", apoio: alvo,
                selo: "papel", corpo: form, pe: salvar, origem,
            });
        }
        const statuses = {
            confirmado: "Você confirmou",
            descartado: "Descartado",
            sem_resposta: "Sem resposta",
        };
        let log = estado.tentativas || [];
        function displayMarks() {
            const last = log[0];
            for (const item of all(".pfContact")) {
                const key = item.dataset.contactId;
                const status = marks[key];
                item.dataset.status = status || "";
                const state = item.querySelector(".pfState");
                state.innerHTML = status
                    ? badge(
                          statuses[status],
                          status === "confirmado" ? "green" : "orange",
                      )
                    : "";
                if (key === last?.contato || status) {
                    const undo = document.createElement("button");
                    undo.className = "link pfUndo";
                    undo.textContent =
                        key === last?.contato ? "Desfazer" : "Limpar";
                    undo.onclick = () =>
                        storeProfile(
                            key,
                            key === last?.contato ? last.antes : null,
                            false,
                            key === last?.contato,
                        );
                    state.append(undo);
                }
            }
            $("#pfHistory").innerHTML = log
                .map((entry) => {
                    const node = nodes.get(entry.contato);
                    const date = new Date(entry.em).toLocaleString("pt-BR", {
                        dateStyle: "short",
                        timeStyle: "short",
                    });
                    return (
                        '<div class="pfEntry">' +
                        info(
                            statuses[entry.estado] || "Marcação removida",
                            date +
                                ", " +
                                (node ? textoFicha(label(node)) : "Contato indisponível"),
                        ) +
                        "</div>"
                    );
                })
                .join("");
        }
        async function storeProfile(
            key,
            value,
            registerAttempt = false,
            undoLast = false,
            text = note.value,
            aviso,
        ) {
            const old = marks[key];
            if (key) {
                if (!value) delete marks[key];
                else marks[key] = value;
                displayMarks();
            }
            const buttons = [save, ...all("[data-register], .pfUndo")];
            buttons.forEach((b) => (b.disabled = true));
            const original = note.value;
            saved.textContent = "Salvando…";
            try {
                const result = await api(
                    path,
                    {
                        nota: text,
                        marcas: marks,
                        revisao: revision,
                        tentativa: registerAttempt ? key : undefined,
                        desfazer: undoLast,
                    },
                    "PUT",
                );
                revision = result.revisao;
                if (registerAttempt && note.value === original) note.value = text;
                estado.nota = text;
                log = result.tentativas || [];
                if (saved.isConnected) displayMarks();
                saved.textContent =
                    note.value === text ? "Salvo" : "Alterações pendentes";
                return true;
            } catch (err) {
                if (key) {
                    if (old) marks[key] = old;
                    else delete marks[key];
                    if (saved.isConnected) displayMarks();
                }
                saved.textContent = "Não salvo";
                if (aviso?.isConnected) aviso.textContent = err.message;
                else toast(err.message, { estado: "falhou" });
                return false;
            } finally {
                buttons.forEach((b) => (b.disabled = false));
            }
        }
        displayMarks();
        note.oninput = () => (saved.textContent = "Alterações pendentes");
        save.onclick = () => storeProfile();
        all(".pfTools [data-copy], .vDocument [data-copy]").forEach(
            (b) => (b.onclick = () => copyContact(b)),
        );
        profileLimits();
        const attach = $("#pfAttach");
        if (attach) attach.onclick = () => {
            const selecionado = casoDe($("#pfCaso")?.value) || casoAberto;
            options.open = false;
            window.EstudioAlvos.abrir({ caso: selecionado, valor: p.documento, origem: "caso" });
        };
        // O PDF nasce no servidor, com os comprovantes anexados.
        const botaoPdf = $("#pfPrint");
        const baixarPdf = async () => {
            const botao = botaoPdf;
            options.open = false;
            if (botao.disabled) return;
            botao.disabled = true;
            toast("Gerando o PDF", { estado: "andamento" });
            try {
                const r = await fetch("/app/investigacao/estudio/ficha/" + p.id + "/pdf", { cache: "no-store" });
                if (!r.ok || !(r.headers.get("Content-Type") || "").includes("application/pdf")) throw Error();
                const a = Object.assign(document.createElement("a"), {
                    href: URL.createObjectURL(await r.blob()),
                    download: (r.headers.get("Content-Disposition") || "").match(/filename="([^"]+)"/)?.[1] || "ficha.pdf",
                });
                a.click();
                setTimeout(() => URL.revokeObjectURL(a.href), 1000);
                toast("PDF Pronto");
            } catch {
                toast("Não Foi Possível Gerar o PDF", { estado: "falhou", tentar: baixarPdf });
            } finally {
                botao.disabled = false;
            }
        };
        botaoPdf.onclick = baixarPdf;
        $("#toBoard").onclick = () => {
            if (caso) location.hash = "caso/" + caso;
            else start(p.documento);
        };
        const offers = $("#pfOptions");
        // A primeira leitura da ficha independe de orçamento, preços e ofertas.
        let stock;
        function loadCatalog() {
            if (stock) return stock;
            observer?.disconnect();
            const actions = el.querySelectorAll(".pfAvailability");
            for (const item of actions) {
                item.setAttribute("aria-busy", "true");
                const aviso = document.createElement("span");
                aviso.className = "es-leitor";
                aviso.textContent = "Carregando Disponibilidade";
                item.replaceChildren(aviso);
            }
            stock = aguardar(offers, api("/catalogo/" + p.id), {
                nome: "Catálogo",
                desenhar() {
                    for (const item of actions) item.insertAdjacentHTML("beforeend", esperaOferta());
                    return repetir(totalAssuntos, i => linha(caixa(40, 42, 11) + barra(102 + i % 4 * 20) + barra(22), "es-assunto"));
                },
                pronto(catalog) {
                    updatePresets(catalog);
                    profileLimits();
                    return catalog;
                },
            }).catch((error) => {
                stock = null;
                if (offers.isConnected) {
                    for (const row of actions) row.textContent = "Catálogo não carregado";
                    offers.innerHTML = '<small role="alert">Não foi possível carregar as fontes.</small> <button type="button" class="plain">Tentar de Novo</button>';
                    offers.querySelector("button").onclick = requestCatalog;
                }
                throw error;
            }).finally(() => {
                for (const item of actions) item.removeAttribute("aria-busy");
            });
            return stock;
        }
        function requestCatalog() {
            if (offers.isConnected) loadCatalog().catch(() => {});
        }
        function fontesDoNome() {
            const corpo = document.createElement("div");
            corpo.className = "modoEstudio";
            corpo.innerHTML = `<dl class="modoDados"><div><dt>Nome</dt><dd>${esc(displayName)}</dd></div>
                <div><dt>${docType}</dt><dd>${esc(fmt(p.documento))}</dd></div></dl>${evidence({ fontes: nameSources })}`;
            const lista = corpo.querySelector(".pfEvidence");
            lista.className = "modoLista";
            for (const link of lista.querySelectorAll("a")) {
                if (!link.querySelector(".stamp")) link.insertAdjacentHTML("afterbegin", iconeEstudio("doc"));
            }
            lista.onclick = event => abrirResultado(event, consultarPessoa, fontesDoNome);
            EstudioGaveta.abrir({
                tamanho: "menor", titulo: "Fontes do Nome", selo: "identidade",
                corpo, origem: nomeBotao,
            });
        }
        nomeBotao?.addEventListener("click", fontesDoNome);
        const cadastro = pj ? "Situação do CNPJ" : "Situação do CPF";
        const checks = {
            parentes: ["Contatos e Parentes", [["investigativa_cpf", "Fonte Privada"]]],
            quod: ["Cadastro Quod", [["cadastro_quod", "Endereços e Telefones"]]],
            complemento: ["Complementar Dados Pessoais", complements],
            obito: ["Consulta de Óbito", [["obito", "Óbito por CPF"], ["obito_registro", "Localizar Registro de Óbito"]]],
            cadastro: [cadastro, [[pj ? "cadastro" : "cadastro_pf", cadastro]]],
        };
        for (const button of el.querySelectorAll("[data-check]")) {
            button.onclick = async () => {
                const key = button.dataset.check;
                const [titulo, lista] = checks[key];
                const fontes = [...lista];
                if (key === "obito") {
                    const catalog = await loadCatalog().catch(() => null);
                    if (!button.isConnected) return;
                    if (completed.has("obito_parentescos"))
                        fontes.push(["obito_parentescos", "Óbito e Parentesco"]);
                    if (catalog?.some(c => c.chave === "cadastro_pf") || (d.obito && completed.has("cadastro_pf")))
                        fontes.push(["cadastro_pf", "CPF na Receita, indicação do ano de óbito"]);
                }
                consultarPessoa({
                    familia: "avulsa", titulo, fontes: fontes.map(([chave]) => chave),
                    rotulos: Object.fromEntries(fontes.map(([chave, ...detalhes]) => [chave, detalhes])),
                });
            };
        }
        // A região da CND vem dos endereços da ficha, de preferência com município.
        const regiao = (data.locais || []).find((l) => l.municipio) || data.locais?.[0];
        const semRegiao = {
            cnd_estadual: !data.locais?.some((l) => l.chave === "cnd_estadual" && l.uf === regiao?.uf),
            cnd_municipal: !regiao?.municipio,
        };
        function updateCategorias(byKey) {
            for (const button of el.querySelectorAll("[data-completar]")) {
                const chave = button.dataset.completar;
                const fontes = faltas.get(chave).filter(([chave]) => byKey.has(chave));
                // Sem fonte, o botão some e o espaço fica: a ficha não pula com o catálogo.
                button.disabled = !fontes.length;
                const chaves = fontes.map(([chave]) => chave);
                if (chave === "credito" && reunido) {
                    button.onclick = () => consultarPessoa({ familia: "credito", fontes: chaves, creditoCompleto: true });
                    continue;
                }
                const local = chaves.some((chave) => chave in semRegiao) ? regiao : null;
                button.onclick = () => consultarPessoa({
                    familia: "avulsa", titulo: "Completar " + tituloCategoria(chave), simbolo: "brilho", fontes: chaves,
                    uf: local?.uf, municipio: local?.municipio,
                    // O cartório cobra emolumento. A CND sem endereço na ficha não tem região.
                    desmarcadas: chaves.filter((chave) => chave === "pesquisa_previa_bens" || semRegiao[chave]),
                    rotulos: Object.fromEntries(fontes.map(([chave, ...detalhes]) => [chave, detalhes])),
                });
            }
        }
        function updateSummary(byKey) {
            const missing = [...presets].filter(key => !completed.has(key)
                && !["Consulta em andamento", "Consulta indisponível"].includes(results.get(key)?.estado));
            const totalRestritas = [...presets].filter(key => byKey.get(key)?.estado === "restrita").length;
            const feitas = [...presets].filter(key => completed.has(key) && byKey.get(key)?.estado !== "restrita").length;
            const total = presets.size - totalRestritas;
            const faltam = total - feitas;
            const progressBar = $(".pfMeter progress");
            progressBar.max = Math.max(1, total);
            progressBar.value = feitas;
            $(".pfMeter b").textContent = feitas + " de " + total;
            for (const button of all(".pfFilters [data-mode]"))
                button.querySelector("span").textContent = { all: total, results: feitas, new: faltam }[button.dataset.mode];
            const pending = missing.map(key => byKey.get(key)).filter(c => c && c.estado !== "restrita");
            const estimation = window.estimarCotaConsultas?.(pending.map(source => ({
                alvo: 0, cota: source.cota, valor: source.valor == null ? null : Math.round(source.valor * 100),
            })));
            const covered = estimation?.cobertas || 0;
            const price = $("#pfCompletar .odBotaoPreco");
            price.hidden = !covered;
            price.textContent = covered ? covered + " na Cota" : "";
            $("#pfMissing").textContent = faltam
                ? (faltam === 1 ? "Falta 1" : "Faltam " + faltam) + (covered ? ", " + covered + " na Cota de Hoje" : "")
                : "Tudo Consultado";
        }
        function updatePresets(catalog) {
            const byKey = new Map(catalog?.map((c) => [c.chave, c]));
            updateCategorias(byKey);
            const parada = (texto, glyph = "pausa") => `<span class="pfParada">${icon(glyph)}${texto}</span>`;
            const custo = (c) => {
                if (c.cota) return offerAmount(c);
                const [, minimo, valor] = String(c.preco_label || "").match(/^(A partir de )?R\$\s?([\d.]+,\d{2})$/) || [];
                return valor ? window.seloConsumo({ tipo: "pago", a_partir: !!minimo, valor: Number(valor.replaceAll(".", "").replace(",", ".")) })
                    : `<span class="pfCusto">${esc(tituloEstudio(c.preco_label || "Preço no Pedido"))}</span>`;
            };
            for (const item of el.querySelectorAll(".pfLinha")) {
                const { linha: key, local, uf, municipio } = item.dataset;
                const c = byKey.get(key), lugar = item.querySelector(".pfAvailability");
                const pendente = !local && results.get(key)?.estado === "Consulta em andamento";
                const pausa = item.closest(".pfOffline") ? parada("Fora do Ar") : pendente ? parada("Em Andamento", "clock")
                    : !catalog ? parada("Catálogo Não Carregado") : !c ? parada("Fonte em Pausa") : "";
                lugar.removeAttribute("aria-busy");
                lugar.toggleAttribute("data-parada", !!pausa);
                if (pausa) {
                    lugar.innerHTML = pausa;
                    continue;
                }
                const symbol = item.querySelector(":scope > .symbol");
                if (symbol && c.marca?.logo) symbol.outerHTML = `<span class="odLogo">${mark(c.marca)}</span>`;
                item.dataset.busca += " " + tituloEstudio(c.nome);
                if (c.estado === "restrita") {
                    lugar.innerHTML = window.acessoRestrito(c);
                    continue;
                }
                const feita = !item.hasAttribute("data-offer"), acao = feita ? "Atualizar" : "Consultar";
                const nome = item.querySelector("b").title + (local ? ", " + item.dataset.lugar : "");
                const label = esc(c.preco_label || acao);
                lugar.innerHTML = custo(c) + `<button class="offerPrice odBotao${feita ? "" : " principal"}" type="button" data-consultar="${esc(key)}" ${local ? `data-uf="${esc(uf)}" data-municipio="${esc(municipio)}"` : ""} aria-haspopup="dialog" title="${label}" aria-label="${acao}, ${esc(nome)}, ${label}">${icon(feita ? "renovar" : "consultar")}${acao}</button>`;
            }
            if (catalog) updateSummary(byKey);
            for (const button of el.querySelectorAll("[data-judicial]")) {
                const index = button.dataset.judicial;
                const fontes = catalog.filter(c => matchesCourt(index, c.chave)).map(c => c.chave);
                button.disabled = !fontes.length;
                button.onclick = () => consultarPessoa({ familia: "processos", fontes, titulo: judicial[index][0] });
                if (button.disabled) {
                    button.title = "Indisponível";
                    button.querySelector(":scope > svg")?.remove();
                    button.insertAdjacentHTML("beforeend", icon("indisponivel"));
                }
            }
            const quod = el.querySelector('[data-check="quod"]');
            if (quod && !completed.has("cadastro_quod") && results.get("cadastro_quod")?.estado !== "Consulta em andamento") {
                const source = byKey.get("cadastro_quod");
                if (source?.estado === "restrita") {
                    quod.outerHTML = `<span class="odLinhaRestrita">${esc(source.nome)} ${window.acessoRestrito(source)}</span>`;
                } else if (source) {
                    // O selo compartilhado conserva o período, a descrição acessível e qualquer excedente.
                    if (source.cota) quod.insertAdjacentHTML("beforeend", offerAmount(source));
                } else {
                    quod.disabled = true;
                    quod.innerHTML = icon("indisponivel") + (catalog ? "Quod Indisponível" : "Catálogo não carregado");
                }
            }
            if (!catalog) {
                $("#allSources").hidden = true;
                offers.innerHTML = "<small>Não foi possível carregar as fontes.</small>";
                return;
            }
            // Disponíveis pelo catálogo completo, sem atalhos em “Mais consultas”.
            const catalogOnly = new Set([
                "registradores_matricula", "registradores_certidao", "bcb_valores_receber",
                "confirmacao_veicular", "jucesp_nire_socio", "pge_sp_divida_ativa",
                "sefaz_sp_cadin", "pref_sp_cadin", "sefaz_mg_cadin", "sefaz_mg_protesto",
                "pge_sp_cndt", "car_imovel", "car_demonstrativo",
            ]);
            const topics = new Map();
            for (const c of catalog) {
                if (presets.has(c.chave) || results.has(c.chave) || catalogOnly.has(c.chave)) continue;
                const title = categoriaDaFonte(c.chave);
                if (!topics.has(title)) topics.set(title, []);
                topics.get(title).push(c);
            }
            totalAssuntos = topics.size;
            $(".pfOffers").dataset.loaded = "1";
            offers.innerHTML = [...topics].sort(([a], [b]) => ordem.indexOf(a) - ordem.indexOf(b)).map(([title, items]) => {
                const links = items.map((c) => c.estado === "restrita"
                    ? `<div class="pfOffer odLinhaRestrita" data-assunto="${esc(c.grupo || "")}">${mark(c.marca)}
                      <span class="grow">${esc(tituloEstudio(c.nome))}</span>${window.acessoRestrito(c)}</div>`
                    : `<button type="button" class="pfOffer" title="${esc(tituloEstudio(c.nome))}" data-consultar="${esc(c.chave)}" data-assunto="${esc(c.grupo || "")}" aria-haspopup="dialog">${mark(c.marca)}<span class="grow">${info(tituloEstudio(c.nome), c.marca?.nome || c.esfera)}${c.preco_label ? `<small class="offerAmount">${offerAmount(c)}</small>` : ""}</span>${icon("arrow")}</button>`
                ).join("");
                return `<details class="pfTopic"><summary>${iconeCategoria(title)}<strong>${tituloCategoria(title)}</strong><b></b>${icon("arrow")}</summary>${links}<button class="plain" type="button"></button></details>`;
            }).join("");
            offers.onclick = (event) => {
                const button = event.target.closest(".pfTopic button.plain");
                if (!button) return;
                const topic = button.closest("details");
                if (!topic.toggleAttribute("data-expanded")) topic.querySelector("summary").focus();
                filterProfile();
            };
        }
        const needsCatalog = "[data-preset], [data-completar], [data-judicial], [data-check=quod], .pfOffers";
        if (initialCatalog) {
            stock = Promise.resolve(initialCatalog);
            updatePresets(initialCatalog);
            profileLimits();
        } else if ("IntersectionObserver" in window) {
            observer = new IntersectionObserver((rows) => {
                if (rows.some((row) => row.isIntersecting)) requestCatalog();
            }, { root: el, rootMargin: "240px" });
            for (const row of el.querySelectorAll(needsCatalog)) observer.observe(row);
        } else requestCatalog();
        for (const input of el.querySelectorAll("#pfFind, #pfExplore"))
            input.addEventListener("input", requestCatalog, { once: true });
        for (const button of el.querySelectorAll(".pfFilters [data-mode]"))
            button.addEventListener("click", requestCatalog, { once: true });
        $("#pfSummaryConsult").onclick = () => {
            options.open = false;
            consultarPessoa({ nova: true });
        };
        $("#pfCompletar").onclick = () => consultarPessoa({ completar: true });
        // O mesmo Próximo Passo da gaveta, abaixo dos imóveis. Um pedido feito na gaveta muda a
        // revisão das leituras: ao fechar, a ficha relê o histórico e o passo some.
        const passoCredito = $('[data-leitura-perfil="credito"] [data-credito-passo]');
        if (reunido && passoCredito && proximoPasso) {
            const fichaCredito = { ...f, p: { ...p, casoId: caso } };
            proximoPasso.credito(fichaCredito, reunido, caso ? data.finalidade_lgpd?.trim() : null).then(card => {
                if (card && passoCredito.isConnected) passoCredito.replaceChildren(card);
            }).catch(() => {});
        }
        const lugarPasso = $("[data-proximo-bens]");
        const lotePasso = pesquisaBens?.detalhes_url?.match(/\/consulta\/lote\/(\d+)/)?.[1];
        if (lugarPasso && lotePasso && proximoPasso) {
            let revisao = api.revisao();
            const detalhe = api("/consultas/lote/" + lotePasso);
            const mostrar = async (ficha) => {
                const card = await proximoPasso.matriculas(ficha, await detalhe);
                if (!lugarPasso.isConnected) return;
                lugarPasso.replaceChildren(...[card].filter(Boolean));
                lugarPasso.hidden = !card;
            };
            mostrar(f).catch(() => {});
            window.EstudioGaveta.el.addEventListener("gaveta:fechada", () => {
                if (api.revisao() === revisao) return;
                revisao = api.revisao();
                api("/ficha/" + p.id).then(mostrar).catch(() => {});
            }, { signal: passo.signal });
        }
        $("#allSources").onclick = async (evento) => {
            options.open = false;
            const origem = evento.currentTarget;
            const sheet = document.createElement("div");
            sheet.id = "sheet";
            const mostrar = () => consultarPessoa({
                listaFontes: sheet, titulo: "Todas as Fontes", origem,
            });
            mostrar();
            sheet.innerHTML = esqueletoEstudio.naGaveta("Fontes");
            try {
                const cat = await loadCatalog();
                if (!sheet.isConnected || !origem.isConnected) return;
                const voltar = () => {
                    mostrar();
                    sheet.querySelector("#find").focus({ preventScroll: true });
                };
                catalogSheet(sheet, cat, "", f, linksByNode.get(rede.raiz) || [], null, consultarPessoa, voltar);
                EstudioGaveta.chegar();
                sheet.querySelector("#find").focus({ preventScroll: true });
            } catch (e) {
                if (sheet.isConnected && e.name !== "AbortError") sheet.textContent = e.message;
            }
        };
        if (restore) {
            if (restore.draft !== undefined && (position || restore.revision === revision)) {
                note.value = restore.draft;
                saved.textContent = "Alterações pendentes";
            }
            find.value = restore.term;
            $("#pfExplore").value = restore.explore || "";
            for (const topic of all(".pfTopic")) {
                const state = restore.topics?.get(topic.querySelector("strong").textContent);
                topic.open = !!state;
                topic.toggleAttribute("data-expanded", !!state?.expanded);
            }
            apply(restore.mode);
            all(".pfMore").forEach((b, i) =>
                b.setAttribute("aria-expanded", String(!!restore.expanded[i])),
            );
            profileLimits();
            if (restore.view) view(restore.view);
            el.scrollTop = restore.top;
            if (restore.focus) $(restore.focus)?.focus({ preventScroll: true });
        }
        // Mantém a ficha utilizável enquanto as leituras chegam. Capture a posição
        // só ao substituir o conteúdo e descarte respostas de uma ficha já fechada.
        reload = async () => {
            try {
                const [fresh, info, catalog] = await Promise.all([
                    api("/ficha/" + p.id), api(path, contextoPerfil()), api("/catalogo/" + p.id).catch(() => null),
                ]);
                if (!offers.isConnected) return;
                const active = document.activeElement;
                const keys = ["consultar", "uf", "municipio", "check", "judicial", "completar"].filter(k => k in active.dataset);
                const focus = active.id ? "#" + CSS.escape(active.id) :
                    keys.map(k => `[data-${k}="${CSS.escape(active.dataset[k])}"]`).join("");
                const state = {
                    ...capture(), focus, view: Number($(".odAbas .on").dataset.view), explore: $("#pfExplore").value,
                    topics: new Map(all(".pfTopic[open]").map(t => [
                        t.querySelector("strong").textContent, { expanded: t.hasAttribute("data-expanded") },
                    ])),
                };
                leave();
                profilePage(el, fresh, info, state, catalog);
            } catch (e) {
                if (offers.isConnected && e.name !== "AbortError") toast("Não foi possível atualizar a ficha. Tente novamente.", { estado: "falhou" });
            }
        };
    }
    return { opening, identify, show: profilePage, leave, refresh: () => reload?.() };
}
