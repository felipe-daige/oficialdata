import { formatar, tipos } from "./estudio-alvo-ui.js";
import { completarBasico } from "./estudio-ficha-identidade.js";

// Motor e painel do quadro. O índice pertence somente ao caso aberto.
export function createBoard({
    $, all, setHeader, api, toast, esc, escapeHtml, displayText, fmt, icon, start, src, normalizeText,
    kind, label, nodeDocument, nodeDocumentLine, nodeIcon, contactActions, copyContact, catalogSheet, abrirResultado,
    mark, dateKey, familyEdge, identityFields, identityValue, identityBadges, badge, resultBadge, shortDate, shortSource,
    render, goalFor, heading, tabsFor, setMode, consultarPessoa: abrirConsulta, ofertasQuadro, observarLotes, anotacaoDo,
}) {
    let active, focusId, zoom, x, y, filter, coords = {}, saveChain = Promise.resolve();
    const compact = v => normalizeText(v).replace(/[\s().,/-]/g, "");
    const nodes = new Map(), byNode = new Map(), paths = new Map(), cards = new Map();
    const topics = new Map(), sizes = new Map(), connections = new Map();
    const consultarPessoa = opcoes => abrirConsulta({
        pessoaId: active.pessoas[focusId], casoId: active.id || active.solta?.casoId, fichaNaGaveta: active.solta, ...opcoes,
    });
    const nodeBy = (id) => nodes.get(id);
    const edges = (id) => byNode.get(id) || [];
    const other = (a, id) => nodeBy(a.de === id ? a.para : a.de);
    const clean = (value) => displayText(value).replace(/\s*[·—]\s*/g, ", ");
    const isCompany = (n) => identidadeEstudio.tipo(n.tipo_pessoa, n.documento) === "PJ";
    const isPerson = (n) => !n.tipo_informacao && !["bem", "processo"].includes(n.estado)
        && (n.id === active.rede.raiz || active.pessoas[n.id] || identidadeEstudio.tipo(n.tipo_pessoa, n.documento));
    function valueOf(n) {
        // Sem documento, o grafo traz o nome no rótulo e o grau em sub.
        if (n.tipo_informacao === "pessoa_relacionada") return clean(nomeEstudio(n.rotulo, n.documento || n.tipo_pessoa || n.id));
        if (n.estado === "processo") return clean(n.sub || n.rotulo);
        return clean(n.tipo_informacao ? n.sub || n.rotulo : label(n));
    }
    const topicId = (key) => `${focusId}:${key}`;
    // Mover um nó lateral não desloca o centro quando a pessoa é aberta.
    const positionKey = id => id !== focusId && nodes.has(id) ? topicId("pessoa:" + id) : id;
    const hints = () => active.pistas.filter(p => p.pessoas.includes(focusId) && nodes.has(p.meio));
    const clueStatus = (p) => active.layout.marcas?.[p.meio];
    const visibleHints = () => hints().filter(p => filter === "pistas" || clueStatus(p) !== "descartado");
    const definitions = {
        outros: ["Outros Registros", "doc", "identidade"],
        enderecos: ["Endereços", "pin", "localizar"], telefones: ["Telefones", "telefone", "localizar"], emails: ["E-mails", "email", "localizar"],
        familia: ["Família", "pessoa", "vinculos"], empresas: ["Empresas", "empresa", "vinculos"], pessoas: ["Pessoas", "rede", "vinculos"],
        imoveis: ["Imóveis", "home", "bens"], bens: ["Outros Bens", "doc", "bens"],
        processos: ["Processos", "processo", "processos"],
    };
    const topicsOf = category => Object.keys(definitions).filter(k => definitions[k][2] === category && topics.has(k));
    let nextFrame = 0, viewportChanged = false;
    const moved = new Set();
    function indexNetwork(data) {
        nodes.clear();
        byNode.clear();
        for (const node of data.rede.nos) {
            nodes.set(node.id, node);
            byNode.set(node.id, []);
        }
        // O caderno pode conter fichas sem relação comprovada na rede.
        // Incluí-las no índice permite abrir e buscar, sem fabricar arestas.
        data.pessoas = { ...data.pessoas };
        const documentos = new Map();
        const ids = new Set();
        for (const n of nodes.values()) {
            if (!isPerson(n)) continue;
            if (n.documento) documentos.set(n.documento, n.id);
            if (data.pessoas[n.id]) ids.add(Number(data.pessoas[n.id]));
        }
        for (const p of data.fichas || []) {
            if (ids.has(Number(p.id))) continue;
            const { documento } = p;
            let id = documentos.get(documento);
            if (!id) {
                id = "ficha_" + p.id;
                const pj = documento?.length === 14;
                nodes.set(id, { id, documento, tipo_pessoa: pj ? "PJ" : "PF", caderno: true,
                    rotulo: p.nome || (pj ? "Empresa" : "Pessoa") });
                documentos.set(documento, id);
            }
            data.pessoas[id] = p.id;
            ids.add(Number(p.id));
        }
        for (const edge of data.rede.arestas) {
            byNode.get(edge.de)?.push(edge);
            if (edge.de !== edge.para) byNode.get(edge.para)?.push(edge);
        }
    }
    function subject(n, edge) {
        if (["localizacao", "endereco"].includes(n.tipo_informacao)) return "enderecos";
        if (n.tipo_informacao === "telefone") return "telefones";
        if (n.tipo_informacao === "email") return "emails";
        if (n.estado === "processo") return "processos";
        if (familyEdge(edge)) return "familia";
        if (isCompany(n) || n.bem?.tipo === "empresa") return "empresas";
        if (n.estado === "bem") return /^imovel/.test(n.bem?.tipo || edge.vinculo) || n.bem?.detalhes?.matricula ? "imoveis" : "bens";
        return isPerson(n) ? "pessoas" : "outros";
    }
    // O mesmo dado pode vir de várias fontes. O total conta o nó uma vez e o
    // detalhe preserva cada evidência, inclusive as que não têm data.
    function groupTopics() {
        topics.clear();
        const records = new Map();
        for (const edge of edges(focusId)) {
            const n = other(edge, focusId);
            if (!n || n.id === focusId) continue;
            if (!records.has(n.id)) records.set(n.id, { n, evidence: [] });
            records.get(n.id).evidence.push(edge);
        }
        for (const item of records.values()) {
            item.evidence.sort((a, b) => dateKey(b) - dateKey(a));
            const relation = item.evidence.find(e => familyEdge(e) && e.vinculo !== "parente_possivel" && !e.hipotese)
                || item.evidence.find(familyEdge) || item.evidence[0];
            const key = subject(item.n, relation);
            if (!topics.has(key)) {
                const [title, glyph, category] = definitions[key];
                topics.set(key, { key, title, glyph, category, items: [] });
            }
            topics.get(key).items.push({ ...item, edge: item.evidence[0], relation });
        }
        for (const group of topics.values()) group.items.sort((a, b) => dateKey(b.edge) - dateKey(a.edge));
    }
    function roleOf(group, item) {
        const edge = item.relation;
        if (group.key === "familia") {
            if (edge.hipotese || edge.vinculo === "parente_possivel") return "Possível Parentesco";
            if (edge.de !== focusId) return "Parentesco Informado";
            if (edge.vinculo === "mae_informada") return "Mãe";
            if (edge.vinculo === "pai_informado") return "Pai";
        }
        return clean(tituloEstudio(edge.rotulo));
    }
    function initials(n) {
        if (n.raiz_provisoria || !isPerson(n)) return icon(kind(n));
        return identidadeEstudio.letras(label(n), isCompany(n) ? "PJ" : "PF", "qInitials");
    }
    function documentOf(n) {
        const doc = nodeDocument(n);
        return doc && !/CPF/.test(doc) ? (isCompany(n) ? "CNPJ " : "CPF ") + doc : doc;
    }
    function personHtml(n, main) {
        const name = valueOf(n);
        const doc = documentOf(n);
        const caption = n.raiz_provisoria ? "Identificação Pendente" : n.id === active.rede.raiz ? "Investigada" : "Pessoa do Caso";
        return `<button class="qPerson ${main ? "root" : "qOther"}" data-person="${esc(n.id)}" title="${esc(name)}">
            ${initials(n)}<span>${main ? `<span>${caption}</span>` : ""}
            <strong>${esc(name)}</strong>${doc ? `<span class="nodeDoc">${esc(doc)}</span>` : ""}</span></button>`;
    }
    const chip = (text, tone = "", glyph = "") => text
        ? `<span class="qChip ${tone}">${glyph ? icon(glyph) : ""}${esc(text)}</span>` : "";
    function phoneType(n) {
        // A Quod traz o número em sub. Na base privada, meta.tipo também pode
        // indicar o vínculo (proprietário, comercial ou referencial).
        const type = normalizeText(n.meta?.tipo).trim();
        if (type === "celular" || type === "movel") return { label: "Celular", explicit: true };
        if (type === "fixo") return { label: "Fixo", explicit: true };
        const digits = compact(n.sub).replace(/^\+?55(?=\d{10,11}$)/, "");
        if (/^[1-9]\d9\d{8}$/.test(digits)) return { label: "Celular" };
        if (/^[1-9]\d{9}$/.test(digits)) return { label: "Fixo" };
    }
    function summary(group) {
        const item = group.items[0];
        const { n, edge } = item;
        const details = n.bem?.detalhes;
        let first = valueOf(n), tags = "";
        if (group.key === "enderecos") first = [n.logradouro, n.numero].filter(Boolean).join(", ") || first;
        if (group.key === "telefones") tags = chip(phoneType(n)?.label);
        if (group.key === "familia" || group.key === "empresas") {
            tags = chip(roleOf(group, item));
            const share = edge.participacao ?? n.meta?.["Participação"] ?? n.meta?.participacao ?? details?.participacao
                ?? (n.bem?.medida?.includes("%") ? n.bem.medida : null);
            if (group.key === "empresas" && share != null) tags += chip(String(share), "blue");
        } else if (group.key === "imoveis") {
            first = details?.cartorio || (details?.matricula && n.sub) || first;
            tags = chip(details?.matricula ? "Matrícula " + details.matricula : n.rotulo !== first ? n.rotulo : "");
        }
        if (group.key !== "familia" && edge.hipotese) tags += chip("Indício");
        if (group.common) tags += chip("Em Comum", group.off ? "" : "amber");
        if (!tags) tags = edge.visto_em ? chip("Mais Recente", "blue") : chip("Sem Data");
        if (edge.visto_em) tags += `<span class="qChip date" title="Visto em ${esc(edge.visto_em)}" aria-label="Visto em ${esc(edge.visto_em)}">${icon("calendar")}${esc(edge.visto_em)}</span>`;
        return { first, tags };
    }
    // Um cartão por categoria. Cada assunto dela é uma linha que abre a própria lista.
    function categoryHtml(category, groups) {
        const total = groups.reduce((sum, g) => sum + g.items.length, 0);
        return `<div class="qTopic" data-categoria="${category}">
            <span class="qTitle">${categoriasEstudio.icone(category)}<span class="grow">${categoriasEstudio.titulo(category)}</span>
                <span class="qTotal">${total}</span></span>
            ${groups.map(partHtml).join("")}</div>`;
    }
    function partHtml(group) {
        const { first, tags } = summary(group);
        const searchFamily = group.key === "familia" && group.items.length === 1 && active.pessoas[focusId];
        return `<div class="qPart" data-topic="${group.key}">
            <button class="qOpen" data-open="${group.key}">
                <span class="qPartName">${group.title}<span class="qCount">${group.items.length}</span>
                ${group.clue ? chip("Pista", group.off ? "" : "amber", "link") : ""}${icon("arrow")}</span>
                <span class="qPreview"><strong title="${esc(first)}">${esc(first)}</strong><span class="qTags">${tags}</span></span>
            </button>
            ${searchFamily ? '<button class="qMore" data-family="vinculos">Buscar Outros Parentes</button>' : ""}
        </div>`;
    }
    // As ofertas pertencem à pessoa aberta. Uma leitura tardia de outra ficha
    // não pode mudar os cartões nem os preços desta pessoa.
    let offers = [], offersRequest = 0, stopWatching, refreshId = 0;
    const jobs = new Map();
    function focusOn(id) {
        focusId = id;
        if (active.solta) {
            offers = [];
            groupTopics();
            return loadOffers();
        }
        filter = "tudo";
        $("#qOffersError").hidden = true;
        $("#viewport").scrollTop = 0;
        offers = [];
        draw();
        loadOffers();
    }
    async function loadOffers() {
        const id = focusId, pid = active.pessoas[id], request = ++offersRequest;
        if (!pid) return;
        try {
            const [f, cat] = await Promise.all([readPerson(id), api("/catalogo/" + pid + "?familias=1&fechadas=1")]);
            await entrada;
            if (request !== offersRequest) return;
            if (active.solta) {
                offers = ofertasQuadro(isCompany(nodeBy(id)) ? "PJ" : "PF", cat, f.dados?.historico || [], f.dados?.credito_reunido);
                return updatePersonOffers();
            }
            const antes = !$("#world .qOffer") && $("#world").style.transform;
            offers = ofertasQuadro(isCompany(nodeBy(id)) ? "PJ" : "PF", cat, f.dados?.historico || [], f.dados?.credito_reunido);
            if (offers.some(o => o.quantas || o.reunido || o.resultados.length) || jobs.size || $("#world .qOffer")) draw();
            if (antes !== false) chegar(antes);
            updatePersonOffers();
        } catch (error) {
            if (request !== offersRequest || error.name === "AbortError" || active.solta) return;
            $("#qOffersError").hidden = false;
        }
    }
    function familyCards() {
        const running = [...jobs.values()].filter(j => j.pessoaId === active.pessoas[focusId]);
        return offers.map(o => {
            const list = running.filter(j => j.categoria === o.chave);
            const job = list.find(j => !j.final) || list.at(-1);
            const busy = job && !job.final;
            const done = !busy && (job?.final || o.reunido || o.resultados.length > 0);
            return { ...o, busy, done, job };
        }).filter(o => !topicsOf(o.chave).length && (o.quantas || o.job || o.done));
    }
    function jobChanged(job) {
        if (!active || !Object.values(active.pessoas).includes(job.pessoaId)) return;
        if (job.final && !job.erro && job.pessoaId === active.pessoas[focusId] && filter === "faltam") filter = "tudo";
        if (job.erro) jobs.delete(job.id);
        else jobs.set(job.id, job);
        if (job.pessoaId === active.pessoas[focusId] && offers.some(o => o.chave === job.categoria)) {
            draw();
            updatePersonOffers();
        }
        if (job.final) refreshCase();
    }
    function caseChanged({ type, detail }) {
        if (!active || !(detail?.casos || [detail?.caso?.id]).some(id => Number(id) === Number(active.id))) return;
        refreshCase(type === "estudio:alvo-adicionado" ? detail.pessoa.id : null);
    }
    async function refreshCase(addedId) {
        const a = active, request = ++refreshId;
        try {
            await saveChain;
            if (request !== refreshId) return;
            const data = await api("/caso/" + a.id, {});
            if (request !== refreshId) return;
            // O layout local inclui arrastes, marcas e notas que ainda podem
            // estar a caminho do servidor. Apenas sincronizar a rede do caso.
            const { rede, pistas, pessoas, historico, fichas, outros_alvos } = data;
            Object.assign(a, { rede, pistas, pessoas, historico, fichas, outros_alvos });
            indexNetwork(a);
            if (!nodes.has(focusId)) return focusOn(rede.raiz);
            if (addedId) filter = "tudo";
            draw();
            if (addedId) reveal(cards.get(Object.keys(a.pessoas).find(id => a.pessoas[id] === addedId)));
            loadOffers();
            if (naFolha(".qPersonTopics")) personPanel();
            if (naFolha("#qAlvos")) membrosDoCaso();
        } catch (err) {
            if (request === refreshId && err.name !== "AbortError") toast("Não foi possível atualizar o quadro. " + err.message, { estado: "falhou" });
        }
    }
    const resultadoComApoio = o => o.chave === "credito" ? o.resultados.find(h => /^(credito_score_(pf|pj)|serasa)$/.test(h.chave))
        : o.chave === "dividas" ? o.resultados.find(h => h.resumo && h.estado === "Consultado") : undefined;
    function resultLabel(o) {
        const h = o.resultados[0];
        const resumo = resultadoComApoio(o)?.resumo;
        if (resumo) return resumo;
        return clean(o.job?.quantidade || o.job?.situacao || h?.resultado_rotulo || h?.origem || "Consultado");
    }
    function leituraCurta(o, valor, acao) {
        if (o.reunido) return creditoEstudio.html(null, { tamanho: "curta", reunido: o.reunido, acao });
        const h = resultadoComApoio(o);
        if (!h?.resumo) return "";
        const estado = o.chave === "dividas" && Object.hasOwn(h, "divida") ? (!h.divida ? "nao" : h.divida.nada ? "ok" : "at")
            : h.resumo === "Nada Consta" ? "ok" : h.resumo === "Não Informado" || h.resumo === "Sem Resposta" ? "nao" : "at";
        return creditoEstudio.html(h.credito, { tamanho: "curta", valor, apoio: h.apoio || h.credito?.apoio,
            selo: seloValor(estado, estado === "ok" ? "Nada Consta" : estado === "nao" ? "Sem Resposta" : "Consta") });
    }
    // O que falta diz quanto custa, ou por que está fechado. O toque abre a categoria nos dois casos.
    const cadeado = '<span class="qCadeado" role="img" aria-label="Restrita">' + window.iconeEstudio("cadeado") + "</span>";
    const rotuloFalta = o => o.menor ? esc(o.menor.rotulo) : o.restrita ? cadeado + "Restrita" : "Ver";
    function offerCard(o) {
        const state = o.busy ? "busy" : o.done ? "done" : "missing";
        const text = o.done ? resultLabel(o) : o.busy ? "Consultando" : o.resumo;
        const price = o.done ? "Ver Resultado" : o.busy ? "Acompanhar" : o.menor ? "Consultar, " + rotuloFalta(o) : o.restrita ? rotuloFalta(o) : "Ver Consultas";
        return `<button class="qOffer ${state}" data-offer="${o.chave}" ${o.done ? `data-topic="${o.chave}"` : ""}>${categoriasEstudio.icone(o.chave)}<strong>${o.titulo}</strong>
            ${(o.done && leituraCurta(o, text, price)) || `<small title="${esc(text)}">${esc(text)}</small>`}
            ${o.busy ? '<span class="qProgress"><i></i></span>' : ""}
            ${o.done && o.reunido ? "" : `<span class="qPrice"${!o.done && !o.busy && !o.menor ? " data-fechada" : ""}>${price}</span>`}</button>`;
    }
    function offerRow(o) {
        return `<button class="qRow" data-offer="${o.chave}">${categoriasEstudio.icone(o.chave)}
            <span class="grow"><strong>${o.titulo}</strong>${(o.done && leituraCurta(o, resultLabel(o))) || `<small>${esc(o.done ? resultLabel(o) : o.resumo)}</small>`}</span>
            ${o.done ? icon("arrow") : `<span class="qPrice"${!o.busy && !o.menor ? " data-fechada" : ""}>${o.busy ? "Consultando" : rotuloFalta(o)}</span>`}</button>`;
    }
    // A mesma gaveta que Completar abre na Ficha: a categoria inteira, com as restritas e o Pedir Acesso.
    function abrirCategoria(key) {
        const tipo = isCompany(nodeBy(focusId)) ? "PJ" : "PF";
        consultarPessoa((offers.find(o => o.chave === key) || ofertasQuadro(tipo, [], []).find(o => o.chave === key)).pedido);
    }
    // A ficha solta pode estar na gaveta por cima do quadro. Cada um só mexe na própria folha.
    const naFolha = seletor => $(`#sheet${active.solta ? ".solta" : ":not(.solta)"} ${seletor}`);
    function updatePersonOffers() {
        const area = naFolha(".qOffers");
        if (!area) return;
        const visible = familyCards(), missing = visible.filter(o => !o.done);
        const rows = naFolha(".qPersonTopics");
        rows.innerHTML = Object.keys(definitions).filter(k => topics.has(k)).map(k => topicRow(topics.get(k))).join("") +
            visible.filter(o => o.done).map(offerRow).join("") || '<p class="quiet">Sem registros vinculados a esta pessoa.</p>';
        area.innerHTML = missing.length ? `<h3>Falta Consultar</h3><p>Escolha as fontes e confira o valor antes de consultar.</p>
            <div class="qRows">${missing.map(offerRow).join("")}</div>` : "";
    }
    function openOffer(key) {
        const o = familyCards().find(o => o.chave === key);
        if (!o) return;
        if (drawer.el.open && !drawer.el.querySelector(".qDetails")) drawer.dispensar();
        if (o.reunido && !o.busy) {
            const painel = panel({ title: o.titulo, subtitle: valueOf(nodeBy(focusId)), glyph: o.simbolo, card: topicId(key),
                body: '<div data-quadro-credito></div>',
                footer: active.solta ? personFooter() : `<a class="odBotao principal" href="#perfil/${active.pessoas[focusId]}">Abrir Ficha da Pessoa</a>` });
            return creditoEstudio.montar(painel.querySelector("[data-quadro-credito]"), creditoEstudio.html(null, { tamanho: "media", reunido: o.reunido }));
        }
        if (o.job || o.resultados.length === 1) {
            const h = o.resultados[0];
            return consultarPessoa({ familia: key, resultado: o.job?.url || h.detalhes_url, fonte: h?.chave });
        }
        if (o.done) return panel({
            title: o.titulo, subtitle: valueOf(nodeBy(focusId)), glyph: o.simbolo, card: topicId(key),
            body: o.resultados.map(h => outcome(h, {})).join(""),
            footer: o.quantas ? `<button type="button" class="odBotao principal" data-family="${key}">${icon("plus")}Completar</button>` : "",
        });
        abrirCategoria(key);
    }
    function cabecalho(id, titulo) {
        setHeader(titulo, {
            back: { label: "Casos", href: "#casos" },
            actions: `<button type="button" class="odBotao" id="notes" aria-label="Caderno" title="Caderno">${icon("doc")}<span class="studioWide">Caderno</span></button>
            <button type="button" class="odBotao principal" id="add" aria-label="Nova investigação" title="Nova investigação">${icon("plus")}<span class="studioWide">Nova investigação</span></button>${menuCaso(id)}`,
        });
    }
    // O que se faz com o caso inteiro. Na abertura, só o dossiê já tem endereço.
    const situacoes = { andamento: "Em Andamento", concluido: "Concluído" };
    function menuCaso(id) {
        const a = active?.id === Number(id) ? active : null;
        return acoesEstudio.montar(a ? tituloEstudio(a.nome) : "Caso " + Number(id), a ? [
            { acao: "caderno", icone: "doc", titulo: "Caderno", apoio: "Anotações do caso" },
            { acao: "pessoas", icone: "users", titulo: "Pessoas e Alvos", apoio: "Tudo que entrou no caso" },
            { acao: "tarefa", icone: "check", titulo: "Próxima Ação", apoio: a.layout.tarefa || situacoes[a.layout.situacao] || situacoes.andamento },
            a.membros && { acao: "responsavel", icone: "pessoa", titulo: "Definir Responsável", apoio: a.responsavel.nome },
            document.body.dataset.dossie === "1" && { href: `/app/investigacao/${a.id}/dossie`, icone: "report", titulo: "Gerar Dossiê em PDF", apoio: "Arquivo para salvar ou enviar" },
            a.arquivado ? { acao: "desarquivar", icone: "arquivo", titulo: "Desarquivar Caso", apoio: "Voltar para a lista de casos" }
                : { acao: "arquivar", icone: "arquivo", titulo: "Arquivar Caso", apoio: "Sai da lista, nada é apagado" },
        ] : []);
    }
    const menu = () => $("#studioActions .odAcoes");
    function ligarMenu() {
        menu().onclick = e => {
            const acao = e.target.closest("[data-act]")?.dataset.act;
            if (acao === "caderno") notes();
            if (acao === "pessoas") membrosDoCaso();
            if (acao === "tarefa") proximaAcao();
            if (acao === "responsavel") definirResponsavel();
            if (acao === "arquivar" || acao === "desarquivar") arquivar(acao === "arquivar").catch(falhou);
        };
    }
    function atualizarMenu() {
        menu().outerHTML = menuCaso(active.id);
        ligarMenu();
    }
    const falhou = e => toast(e.message, { estado: "falhou" });
    // Arquivar não apaga nada: o caso continua abrindo pelo link.
    async function arquivar(sim, a = active, desfazendo = false) {
        a.arquivado = (await api("/caso/" + a.id, { arquivado: sim }, "PATCH")).arquivado;
        if (a === active) atualizarMenu();
        if (!desfazendo) toast(sim ? "Caso arquivado" : "Caso desarquivado", { desfazer: () => arquivar(!sim, a, true).catch(falhou) });
    }
    function membrosDoCaso() {
        const a = active;
        const sheet = panel({ title: "Pessoas e Alvos", subtitle: clean(tituloEstudio(a.nome)), glyph: "equipe", back: null,
            body: `<div class="qRows">${a.fichas.map(p => `<a class="qRow" href="#perfil/${Number(p.id)}">
                <span class="grow"><strong>${esc(p.nome ? nomeEstudio(p.nome, p.documento) : fmt(p.documento))}</strong>${p.nome ? `<small>${esc(fmt(p.documento))}</small>` : ""}</span>${icon("arrow")}</a>`).join("")
                || (a.outros_alvos.itens.length ? "" : '<p class="quiet">Nenhuma ficha salva ainda.</p>')}</div><div id="qAlvos"></div>` });
        window.EstudioAlvos.listarGuardados(sheet.querySelector("#qAlvos"), a.outros_alvos, { caso: a.id });
    }
    // Uma escolha entre poucas, com o mesmo botão das outras telas do Estúdio.
    const escolhas = (rotulo, itens, atual) => `<fieldset><legend>${rotulo}</legend><div class="odPilulas" role="group">${itens.map(([valor, nome]) =>
        `<button type="button" class="odPilula" data-escolha="${esc(valor)}" aria-pressed="${String(valor) === String(atual)}">${esc(nome)}</button>`).join("")}</div></fieldset>`;
    function formularioDoCaso({ corpo, salvar, ...painel }) {
        const sheet = panel({ ...painel, subtitle: clean(tituloEstudio(active.nome)), back: null, body: `<div class="modoEstudio">${corpo}</div>`,
            footer: '<button type="button" class="odBotao principal" id="salvarCaso">Salvar no Caso</button>' });
        const botoes = sheet.querySelectorAll("[data-escolha]");
        for (const botao of botoes) botao.onclick = () => {
            for (const b of botoes) b.setAttribute("aria-pressed", String(b === botao));
        };
        const a = active;
        $("#salvarCaso").onclick = async ({ currentTarget: botao }) => {
            botao.disabled = true;
            try {
                await salvar(a, sheet.querySelector('[aria-pressed="true"]')?.dataset.escolha, sheet);
                if (a !== active) return;
                atualizarMenu();
                if (sheet.isConnected) drawer.fechar();
            } catch (e) {
                falhou(e);
                botao.disabled = false;
            }
        };
    }
    function proximaAcao() {
        const { situacao, tarefa } = active.layout;
        formularioDoCaso({ title: "Próxima Ação", glyph: "tarefa",
            corpo: `${escolhas("Situação", Object.entries(situacoes), situacao === "concluido" ? situacao : "andamento")}
                <label>Próxima Ação<textarea id="tarefaCaso" rows="4" maxlength="140" placeholder="O que falta fazer?">${esc(tarefa)}</textarea></label>`,
            async salvar(a, escolhida, sheet) {
                const antes = { tarefa: a.layout.tarefa, situacao: a.layout.situacao };
                Object.assign(a.layout, { tarefa: sheet.querySelector("#tarefaCaso").value.trim(), situacao: escolhida });
                // `persist` já avisou o motivo: a tela volta ao que está gravado.
                if (!await persist()) {
                    Object.assign(a.layout, antes);
                    sheet.closest("dialog").querySelector("#salvarCaso").disabled = false;
                    throw Error("Não foi possível salvar. Tente de novo.");
                }
            } });
    }
    function definirResponsavel() {
        formularioDoCaso({ title: "Responsável", glyph: "equipe",
            corpo: escolhas("Quem cuida do caso", active.membros.map(m => [m.id, m.nome]), active.responsavel.id),
            async salvar(a, escolhida) {
                const { responsavel, membros } = await api("/caso/" + a.id, { responsavel: Number(escolhida) }, "PATCH");
                Object.assign(a, { responsavel, membros });
                toast("Responsável: " + responsavel.nome);
            } });
    }
    const moldura = (id, nome = "", mundo = "") =>
        `<div class="board" data-caso-atual="${Number(id)}" data-caso-nome="${esc(nome)}"><div class="space">
            <div class="qBar">
                <div class="qFilters odPilulas" role="group" aria-label="Filtrar Quadro">
                    <button type="button" class="odPilula" data-filter="tudo">Tudo</button>
                    <button type="button" class="odPilula" data-filter="pistas">Pistas <span id="qHintCount"></span></button>
                    <button type="button" class="odPilula" data-filter="faltam">Falta Consultar <span id="qMissingCount">0</span></button>
                </div>
                <button id="browseNodes" aria-haspopup="dialog" title="Buscar no Quadro" aria-label="Buscar no Quadro">${icon("busca")}</button>
                <button type="button" id="addCaseTarget" aria-haspopup="dialog">${icon("plus")}Adicionar ao Caso</button>
                <div class="qLegend"><i></i>Registro <i></i>Pista <i></i>Falta Consultar</div>
                <div class="qZoom">
                    <button title="Diminuir" aria-label="Diminuir" id="out">${icon("minus")}</button>
                    <button title="Enquadrar" aria-label="Enquadrar" id="fit"><span id="scale"></span></button>
                    <button title="Ampliar" aria-label="Ampliar" id="in">${icon("plus")}</button>
                    <button title="Organizar" aria-label="Organizar" id="organize">${icon("organizar")}</button>
                </div>
            </div>
            <div id="viewport"><div id="world">${mundo}</div></div>
            <button id="qOffersError" class="odBotao" hidden>Tentar Carregar Consultas Novamente</button>
            </div></div>`;
    // A abertura usa a barra e os cartões do quadro. A pessoa fica no centro,
    // as ligações saem dela e cada cartão acende quando a luz chega. Só espera cartão
    // o caso que já mostrou aquela categoria nesta sessão: o novo abre só com a pessoa.
    const chaveForma = id => "estudio:quadro:" + Number(id);
    function formaGuardada(id) {
        try { return JSON.parse(sessionStorage.getItem(chaveForma(id))) || []; } catch { return []; }
    }
    function opening(el, id) {
        const { barra } = esqueletoEstudio;
        // Categoria, coluna e quantos assuntos: a forma do cartão mais comum de cada uma.
        const forma = formaGuardada(id);
        const altura = n => 59 + n * 109;
        // Cada coluna fica centralizada na altura da pessoa.
        const cartao = [[["localizar", 0, 3]], [["vinculos", 660, 2], ["bens", 660, 1]]].flatMap(coluna => {
            const usados = coluna.filter(([categoria]) => forma.includes(categoria));
            let topo = 254 - usados.reduce((soma, [, , n]) => soma + altura(n) + 20, 0) / 2;
            return usados.map(([categoria, x, n]) => {
                const atual = [categoria, x, topo, n];
                topo += altura(n) + 20;
                return atual;
            });
        });
        const ligacoes = cartao.map(([, x, topo, n], i) => {
            const y = topo + altura(n) / 2;
            const d = x ? `M580 244C620 244 620 ${y} 660 ${y}` : `M340 244C300 244 300 ${y} 260 ${y}`;
            return `<g style="--i:${i}"><path pathLength="100" d="${d}"/><path class="qLuz" pathLength="100" d="${d}"/></g>`;
        }).join("");
        const cartoes = cartao.map(([categoria, x, topo, n], i) => `<div class="qTopic" data-id="" style="--i:${i};left:${x}px;top:${topo}px">
            <span class="qTitle">${categoriasEstudio.icone(categoria)}<span class="grow">${categoriasEstudio.titulo(categoria)}</span></span>
            ${Array.from({ length: n }, (_, k) => `<div class="qPart"><span class="qOpen">${barra(k % 2 ? 84 : 104)}
                <span class="qPreview">${barra(k % 2 ? "88%" : "72%", 16)}<span class="qTags">${barra(76, 26)}${barra(104, 26)}</span></span></span></div>`).join("")}</div>`).join("");
        cabecalho(id, "Quadro");
        el.innerHTML = moldura(id, "", `<svg aria-hidden="true">${ligacoes}</svg>
            <div class="qPerson root" data-id="" style="left:340px;top:188px"><span class="odAvatar qInitials" data-avatar="PJ">${icon("rede")}</span>
            <span>${barra(82)}${barra(138, 18)}${barra(116)}</span></div>${cartoes}`);
        for (const c of [$("#notes"), $("#add"), menu(), el.querySelector(".qBar")]) c.inert = true;
        $("#qMissingCount").style.visibility = "hidden";
        const mundo = el.querySelector("#world");
        mundo.setAttribute("aria-hidden", "true");
        const { zoom, x, y } = enquadrar($("#viewport"), cartao.length ? { left: 0, top: 0, w: 920, h: 488 }
            : { left: 340, top: 188, w: 240, h: 112 }, { x: 460, y: 244 });
        mundo.style.transform = `translate(${x}px,${y}px) scale(${zoom})`;
        $("#scale").textContent = Math.round(zoom * 100) + "%";
    }
    // As consultas que faltam chegam depois da rede. A câmera desliza até o novo
    // enquadramento, uma luz desce da pessoa e cada cartão acende quando ela chega.
    let entrada, camera;
    function chegar(antes) {
        const mundo = $("#world"), ofertas = [...mundo.querySelectorAll(".qOffer")];
        if (!ofertas.length || matchMedia("(prefers-reduced-motion: reduce)").matches) return;
        const suave = "cubic-bezier(.22, .8, .3, 1)";
        if (antes && !column.matches)
            camera = mundo.animate([{ transform: antes }, { transform: mundo.style.transform }], { duration: 620, easing: suave });
        ofertas.forEach((el, i) => {
            const delay = 220 + i * 90;
            el.animate([{ opacity: 0, translate: "0 -18px" }, { opacity: 1, translate: "0 0" }],
                { duration: 460, delay: delay + 160, easing: suave, fill: "backwards" });
            const linha = paths.get((connections.get(el.dataset.id) || [])[0]);
            if (!linha) return;
            linha.animate([{ opacity: 0 }, {}], { duration: 420, delay: delay + 120, fill: "backwards" });
            const luz = linha.cloneNode();
            luz.setAttribute("class", "qLuz");
            luz.setAttribute("pathLength", 100);
            linha.after(luz);
            luz.animate([{ strokeDashoffset: 19 }, { strokeDashoffset: -101 }],
                { duration: 620, delay, easing: "ease-in-out" }).finished.catch(() => {}).then(() => luz.remove());
        });
    }
    // A pessoa já estava no centro. O resto chega em volta dela, sem piscar.
    function entrar() {
        entrada = null;
        if (matchMedia("(prefers-reduced-motion: reduce)").matches) return;
        const surgir = (el, delay) => el?.animate([{ opacity: 0 }, { opacity: 1 }],
            { duration: 280, delay, easing: "ease-out", fill: "backwards" });
        // As ofertas redesenham os cartões: esperam a entrada acabar para não cortá-la.
        entrada = Promise.allSettled([surgir($("#world>svg"), 60),
            ...[...cards.values()].slice(1).map((el, i) => surgir(el, Math.min(i * 35, 350)))].map(a => a?.finished));
    }
    function board(goal) {
        filter = "tudo";
        coords = {};
        const a = active;
        cabecalho(a.id, (a.rede.truncado ? "Parcial, " : "") + displayText(tituloEstudio(a.nome)));
        $("#add").onclick = () => start();
        $("#notes").onclick = () => notes();
        ligarMenu();
        $("#content").innerHTML = moldura(a.id, a.nome);
        $("#qOffersError").onclick = () => {
            $("#qOffersError").hidden = true;
            loadOffers();
        };
        column.addEventListener("change", draw);
        drawer.fixar($(".board"));
        drawer.el.addEventListener("gaveta:fechada", closed);
        all("[data-filter]").forEach(
            (b) =>
                (b.onclick = () => {
                    if (filter === b.dataset.filter) return;
                    filter = b.dataset.filter;
                    $("#viewport").scrollTop = 0;
                    if (drawer.el.querySelector(".qDetails")) drawer.fechar();
                    draw();
                }),
        );
        const picker = document.createElement("div");
        picker.id = "nodePicker";
        picker.className = "modoEstudio";
        picker.innerHTML = `<div class="lookup">${icon("busca")}<input type="search" aria-label="Buscar no Quadro"
            placeholder="Nome, CPF, CNPJ ou Contato"></div><div class="modoLista" id="nodeResults"></div>`;
        const input = picker.querySelector("input"), results = picker.querySelector("#nodeResults");
        document.addEventListener("estudio:alvo-adicionado", caseChanged);
        document.addEventListener("estudio:alvo-desfeito", caseChanged);
        document.addEventListener("estudio:outros-alvos", caseChanged);
        document.addEventListener("estudio:anotar-caso", anotarNoCaso);
        function addTarget(valor = "", voltar) {
            if (!voltar) drawer.dispensar();
            window.EstudioAlvos.abrir({ valor, caso: { id: a.id, nome: a.nome }, origem: $("#addCaseTarget"), voltar });
        }
        $("#addCaseTarget").onclick = () => addTarget();
        let searchProfile;
        function searchNodes() {
            const query = compact(input.value);
            const records = [];
            for (const n of nodes.values()) {
                const role = edges(n.id).map(e => [e.rotulo, shortSource(e)].join(" ")).join(" ");
                const text = [label(n), n.rotulo, n.sub, n.documento, n.meta?.Assunto, n.bem?.detalhes?.matricula,
                    !isPerson(n) || n.id !== focusId ? role : ""].join(" ");
                if (!compact(text).includes(query)) continue;
                records.push(`<button data-pick="${esc(n.id)}">${nodeIcon(n)}<span class="grow">${esc(valueOf(n))}${nodeDocumentLine(n)}
                    ${n.id === a.rede.raiz ? "<small>Investigada</small>" : n.tipo_informacao ? `<small>${esc(tituloEstudio(n.rotulo))}</small>` : ""}</span>${icon("arrow")}</button>`);
            }
            if (query && searchProfile) {
                for (const entry of identityRows(searchProfile)) {
                    if (compact(entry.label + entry.value).includes(query)) records.push(`<button data-identity>${icon("pessoa")}${field(entry.label, entry.value)}</button>`);
                }
                for (const h of searchProfile.dados.historico || []) {
                    if (compact([h.origem, h.estado, h.resultado_rotulo, h.consultado_em].join(" ")).includes(query)) records.push(outcome(h, searchProfile));
                }
            }
            if (!records.length) {
                const alvo = window.EstudioAlvos.reconhecer(input.value.trim());
                const tipo = tipos[alvo.tipo]?.[3];
                const texto = tipo ? `Adicionar ${tipo} ${formatar(alvo)} ao Caso` :
                    alvo.ambiguo ? `Adicionar ${alvo.valor} ao Caso` : "Adicionar ao Caso";
                if (alvo.erro) records.push('<div class="quiet">Nenhum item encontrado.</div>');
                records.push(`<button type="button" data-add-target="${alvo.erro ? "" : esc(input.value.trim())}">
                    ${icon("plus")}${esc(texto)}</button>`);
            }
            results.innerHTML = records.join("");
        }
        input.oninput = searchNodes;
        input.onkeydown = e => {
            if (e.key === "Escape") {
                e.preventDefault();
                drawer.fechar();
            }
            if (e.key === "Enter" && !e.isComposing) results.querySelector("[data-add-target]")?.click();
        };
        $("#browseNodes").onclick = () => {
            input.value = "";
            mostrarBusca();
        };
        async function mostrarBusca() {
            // Os detalhes ocupam uma coluna do quadro. A busca é uma folha flutuante.
            if (drawer.el.dataset.modo === "preso") drawer.dispensar();
            const id = focusId;
            searchProfile = null;
            searchNodes();
            drawer.abrir({
                titulo: "Itens do Quadro", apoio: clean(a.nome), selo: "vinculos",
                corpo: picker, tamanho: "menor", modo: "flutuante", origem: $("#browseNodes"),
            });
            input.focus({ preventScroll: true });
            try {
                const f = await readPerson(id);
                if (!picker.isConnected || id !== focusId || !f) return;
                searchProfile = f;
                searchNodes();
            } catch (error) {
                if (picker.isConnected && id === focusId && error.name !== "AbortError") toast(error.message, { estado: "falhou" });
            }
        }
        results.onclick = e => {
            if (e.target.closest("a")) return abrirResultado(e, consultarPessoa, mostrarBusca);
            const b = e.target.closest("button");
            if (!b) return;
            if (b.hasAttribute("data-add-target")) return addTarget(b.dataset.addTarget, mostrarBusca);
            if (b.dataset.pick) return pick(b.dataset.pick, mostrarBusca);
            if (b.hasAttribute("data-identity")) personPanel(mostrarBusca).then(() => {
                const details = $("#sheet .qData");
                if (details) {
                    details.open = true;
                    details.scrollIntoView();
                }
            });
        };
        $("#in").onclick = () => scale(1.18);
        $("#out").onclick = () => scale(0.85);
        $("#fit").onclick = fit;
        $("#organize").onclick = () => {
            a.layout.posicoes = {};
            draw();
            persist();
        };
        const vp = $("#viewport");
        let drag, pinch;
        const touches = new Map();
        function gesture() {
            const [p, q] = [...touches.values()],
                box = vp.getBoundingClientRect();
            return {
                x: (p.x + q.x) / 2 - box.left,
                y: (p.y + q.y) / 2 - box.top,
                d: Math.max(1, Math.hypot(p.x - q.x, p.y - q.y)),
            };
        }
        function cancelDrag() {
            if (drag?.id && drag.moved) {
                coords[drag.id] = drag.start;
                schedule(drag.id);
            }
            drag = null;
        }
        vp.onwheel = (e) => {
            if (column.matches) return;
            e.preventDefault();
            scale(e.deltaY > 0 ? 0.9 : 1.1);
        };
        vp.onpointerdown = (e) => {
            if (column.matches || e.button !== 0) return;
            if (e.pointerType === "touch") {
                touches.set(e.pointerId, { x: e.clientX, y: e.clientY });
                if (touches.size > 1) {
                    vp.setPointerCapture(e.pointerId);
                    cancelDrag();
                    const g = gesture();
                    pinch = {
                        d: g.d,
                        zoom,
                        u: (g.x - x) / zoom,
                        v: (g.y - y) / zoom,
                    };
                    return;
                }
            }
            const node = e.target.closest("[data-id]"),
                id = node?.dataset.id;
            drag = {
                id,
                button: e.target.closest("button"),
                x: e.clientX,
                y: e.clientY,
                start: id ? coords[id] : { x, y },
            };
            vp.setPointerCapture(e.pointerId);
        };
        vp.onpointermove = (e) => {
            if (touches.has(e.pointerId))
                touches.set(e.pointerId, { x: e.clientX, y: e.clientY });
            if (pinch && touches.size >= 2) {
                const g = gesture();
                zoom = Math.max(
                    0.15,
                    Math.min(2, (pinch.zoom * g.d) / pinch.d),
                );
                x = g.x - pinch.u * zoom;
                y = g.y - pinch.v * zoom;
                schedule();
                return;
            }
            if (!drag) return;
            let dx = e.clientX - drag.x,
                dy = e.clientY - drag.y;
            if (Math.abs(dx) + Math.abs(dy) < 5 && !drag.moved) return;
            drag.moved = true;
            if (!drag.id) {
                x = drag.start.x + dx;
                y = drag.start.y + dy;
                schedule();
                return;
            }
            coords[drag.id] = {
                x: Math.round(drag.start.x + dx / zoom),
                y: Math.round(drag.start.y + dy / zoom),
            };
            schedule(drag.id);
        };
        vp.onpointerup = (e) => {
            touches.delete(e.pointerId);
            if (pinch) {
                if (!touches.size) pinch = null;
                return;
            }
            if (drag?.id) {
                if (drag.moved) {
                    a.layout.posicoes = {
                        ...a.layout.posicoes,
                        [positionKey(drag.id)]: coords[drag.id],
                    };
                    persist();
                }
            }
            if (drag && !drag.moved) activate(drag.button);
            drag = null;
        };
        vp.onpointercancel = (e) => {
            touches.delete(e.pointerId);
            if (!touches.size) pinch = null;
            cancelDrag();
        };
        vp.onclick = e => {
            if (column.matches || e.detail === 0) activate(e.target.closest("button"));
        };
        focusOn(!goal && nodes.has(a.open) ? a.open : a.rede.raiz);
        stopWatching = observarLotes(jobChanged);
        viewport.observe(vp);
        if (goal) goalPanel(goal);
        else if (a.open) personPanel();
    }
    const viewport = new ResizeObserver(() => fit());
    const column = matchMedia("(max-width: 760px)");
    function reveal(el) {
        if (column.matches && el) requestAnimationFrame(() => {
            if (el.isConnected) el.scrollIntoView({ block: "nearest" });
        });
    }
    function activate(button) {
        if (!button) return drawer.fechar();
        const { person, open, clue, family, offer } = button.dataset;
        if (offer) return openOffer(offer);
        if (family) {
            if (drawer.el.open && !drawer.el.querySelector(".qDetails")) drawer.dispensar();
            return abrirCategoria(family);
        }
        if (clue) {
            reveal(button.closest("#world .qHint"));
            return button.dataset.multiple ? listClues() : cluePanel(clue);
        }
        if (open) return topicPanel(open);
        if (person) openPerson(person);
    }
    function openPerson(id, back) {
        if (focusId !== id) focusOn(id);
        personPanel(back);
    }
    function pick(id, back) {
        if (isPerson(nodeBy(id))) return openPerson(id, back);
        let group = [...topics.values()].find(g => g.items.some(item => item.n.id === id));
        if (!group) {
            const owner = edges(id).map(edge => other(edge, id)).find(n => n && isPerson(n));
            if (owner) {
                focusOn(owner.id);
                group = [...topics.values()].find(g => g.items.some(item => item.n.id === id));
            }
        }
        if (group) return topicPanel(group.key, id, back);
        const n = nodeBy(id);
        panel({ title: valueOf(n), subtitle: "Ligações", glyph: kind(n), back,
            body: edges(id).map(e => {
                const neighbor = other(e, id);
                return neighbor ? `<button class="qRow" data-pick="${esc(neighbor.id)}">${nodeIcon(neighbor)}<span class="grow">${esc(valueOf(neighbor))}${sourceInfo(e)}</span>${icon("arrow")}</button>` : "";
            }).join("") });
    }
    function addCard(id, html) {
        const world = $("#world");
        world.insertAdjacentHTML("beforeend", html);
        const el = world.lastElementChild;
        el.dataset.id = id;
        cards.set(id, el);
    }
    function link(de, para, type = "", clue = null) {
        if (!cards.has(de) || !cards.has(para) || de === para) return;
        const edge = { de, para, type, clue };
        for (const key of [de, para]) {
            if (!connections.has(key)) connections.set(key, []);
            connections.get(key).push(edge);
        }
        paths.set(edge, null);
    }
    const hintType = (p) => ({ telefone: "Telefone", email: "E-mail" })[nodeBy(p.meio)?.tipo_informacao] || "Endereço";
    function draw() {
        groupTopics();
        const focused = $(".board .focused")?.dataset.id;
        const world = $("#world");
        world.innerHTML = '<svg aria-hidden="true"></svg>';
        coords = {};
        for (const map of [cards, sizes, connections, paths]) map.clear();
        const clues = visibleHints();
        const forItem = new Map();
        for (const group of topics.values()) {
            for (const item of group.items) forItem.set(item.n.id, group);
        }
        for (const p of clues) {
            for (const id of [p.meio, ...p.pessoas]) {
                const group = forItem.get(id);
                if (!group) continue;
                group.off = (!group.clue || group.off) && clueStatus(p) === "descartado";
                group.clue = true;
                if (group.items[0].n.id === id) group.common = true;
            }
        }
        const groups = Object.keys(definitions).map(k => topics.get(k))
            .filter(g => g && (filter === "tudo" || (filter === "pistas" && g.clue)));
        addCard(focusId, personHtml(nodeBy(focusId), true));
        const categories = categoriasEstudio.ordem.filter(c => groups.some(g => g.category === c));
        if (filter === "tudo" && focusId === active.rede.raiz)
            try { sessionStorage.setItem(chaveForma(active.id), JSON.stringify(categories)); } catch {}
        for (const category of categories) {
            const id = topicId(category);
            addCard(id, categoryHtml(category, groups.filter(g => g.category === category)));
            link(focusId, id);
        }
        // Quem só aparece em um vínculo continua acessível no assunto. Para trocar
        // de ficha, os nós com dados próprios ficam ao lado dos cartões abertos.
        const people = [];
        for (const n of nodes.values()) {
            if (n.id === focusId || !isPerson(n) || filter === "faltam") continue;
            if (filter === "pistas" && !clues.some(p => p.pessoas.includes(n.id))) continue;
            if (!active.pessoas[n.id] && n.id !== active.rede.raiz && forItem.has(n.id) && edges(n.id).length <= 1) continue;
            people.push(n.id);
            addCard(n.id, personHtml(n, false));
            if (n.caderno || nodeBy(focusId).caderno) continue;
            const neighbor = edges(n.id).map(e => other(e, n.id)).find(v => forItem.has(v?.id));
            link(forItem.has(n.id) ? focusId :
                neighbor ? topicId(forItem.get(neighbor.id).category) : focusId, n.id);
        }
        const labels = new Map();
        for (const p of clues) {
            const group = forItem.get(p.meio);
            if (!group) continue;
            const partner = p.pessoas.find(id => id !== focusId && forItem.has(id));
            const target = partner ? topicId(forItem.get(partner).category) :
                p.pessoas.find(id => id !== focusId && cards.has(id)) || focusId;
            const key = [group.category, target, clueStatus(p)].join("/");
            if (!labels.has(key)) labels.set(key, { from: topicId(group.category), target, list: [] });
            labels.get(key).list.push(p);
        }
        let index = 0;
        for (const { from, target, list } of labels.values()) {
            if (!cards.has(from)) continue;
            const p = list[0], status = clueStatus(p) || "";
            const title = status === "confirmado" ? "Confirmado por Você" :
                status === "descartado" ? "Descartado" : `${list.length} ${list.length === 1 ? "Pista" : "Pistas"}: ${hintType(p)} em Comum`;
            const html = `<button class="qHint ${status}" data-clue="${esc(p.meio)}" ${list.length > 1 ? "data-multiple=true" : ""}>${icon("link")}${esc(title)}</button>`;
            world.insertAdjacentHTML("beforeend", html);
            const el = world.lastElementChild;
            link(from, target, "pista " + status, { el, index: index++ });
            if (column.matches) {
                cards.get(from).after(el);
                if (target !== focusId && cards.has(target)) el.after(cards.get(target));
            }
        }
        const families = familyCards();
        const missing = families.filter(o => !o.done);
        $("#qMissingCount").textContent = missing.length;
        const visible = filter === "pistas" ? [] : filter === "faltam" ? missing : families;
        for (const o of visible) {
            const id = topicId(o.chave);
            addCard(id, offerCard(o));
            link(focusId, id, o.busy ? "offer busy" : o.done ? "offer done" : "offer");
        }
        if (focused) selectCard(focused);
        if (column.matches && drawer.el.open && !drawer.el.querySelector(".qDetails")) reveal($("#world .qOffer.busy"));
        for (const b of all(".qFilters button")) b.setAttribute("aria-pressed", b.dataset.filter === filter);
        $("#qHintCount").textContent = hints().length;
        if (column.matches) return;
        arrange(categories, people, visible);
        lines();
        fit();
    }
    function arrange(categories, people, visible) {
        // Medir juntos antes de posicionar. Um cargo comprido, uma matrícula
        // ou uma segunda linha de selos aumentam a altura da linha inteira.
        for (const [id, el] of cards) sizes.set(id, { w: el.offsetWidth, h: el.offsetHeight });
        // Quem foi arrastado fica onde a pessoa deixou. O cartão automático que cairia
        // em cima dele desce até a primeira vaga livre. Devolve onde o cartão termina.
        const salva = id => active.layout.posicoes?.[positionKey(id)];
        const arrastados = [...cards.keys()].filter(salva).map(id => ({ ...salva(id), ...sizes.get(id) })).sort((a, b) => a.y - b.y);
        const position = (id, x, y) => {
            const { w, h } = sizes.get(id), fixa = salva(id);
            if (!fixa) for (const a of arrastados)
                if (x < a.x + a.w && a.x < x + w && y < a.y + a.h && a.y < y + h) y = a.y + a.h + 10;
            coords[id] = fixa || { x, y };
            place(cards.get(id));
            return y + h;
        };
        const left = [], right = [];
        for (const category of categories) (["localizar", "processos"].includes(category) ? left : right).push(topicId(category));
        const rows = Math.max(2, left.length, right.length);
        let bottom = 0, free = 0;
        for (let i = 0; i < rows; i++) {
            bottom = Math.max(bottom + 156, left[i] ? position(left[i], 0, bottom) : 0, right[i] ? position(right[i], 660, bottom) : 0) + 10;
            if (left[i]) free = bottom;
        }
        position(focusId, 340, Math.round((bottom - 10 - sizes.get(focusId).h) / 2));

        // Aproveitar a coluna livre antes de abrir linhas para outras pessoas.
        let i = 0;
        while (i < people.length && free + sizes.get(people[i]).h <= bottom) {
            free = position(people[i], 10, free) + 10;
            i++;
        }
        for (; i < people.length; i += 3) {
            const row = people.slice(i, i + 3);
            bottom = Math.max(...row.map((id, j) => position(id, 70 + j * 270, bottom))) + 10;
        }
        // O cartão do Crédito Completo é mais largo: o passo acompanha o maior da grade.
        const passo = Math.max(235, ...visible.map(o => sizes.get(topicId(o.chave)).w + 20));
        for (let j = 0; j < visible.length; j += 4) {
            const row = visible.slice(j, j + 4), top = bottom + 17;
            bottom = Math.max(...row.map((o, n) => position(topicId(o.chave), 470 + (n - row.length / 2) * passo, top)));
        }
    }
    function place(el) {
        const p = coords[el.dataset.id];
        el.style.transform = `translate(${p.x}px,${p.y}px)`;
    }
    function midpoint(id) {
        const p = coords[id], size = sizes.get(id);
        return { x: p.x + size.w / 2, y: p.y + size.h / 2 };
    }
    function curve(edge) {
        const a = midpoint(edge.de), b = midpoint(edge.para);
        if (edge.type.startsWith("offer")) {
            a.y += sizes.get(edge.de).h / 2;
            b.y -= sizes.get(edge.para).h / 2;
            const mid = (a.y + b.y) / 2;
            return `M${a.x} ${a.y} C${a.x} ${mid} ${b.x} ${mid} ${b.x} ${b.y}`;
        }
        const side = Math.sign(b.x - a.x);
        if (Math.abs(a.x - b.x) > 270) {
            a.x += side * sizes.get(edge.de).w / 2;
            b.x -= side * sizes.get(edge.para).w / 2;
        }
        const m = (a.x + b.x) / 2;
        if (edge.clue) {
            const { el, index } = edge.clue;
            const root = midpoint(focusId);
            const cx = root.x, cy = root.y - 122 - index * 39;
            el.style.left = cx + "px";
            el.style.top = cy + "px";
            return `M${a.x} ${a.y - 38} C${a.x + 80} ${a.y - 38} ${cx - 164} ${cy} ${cx} ${cy} S${cx + 126} ${b.y - 19} ${b.x} ${b.y - 19}`;
        }
        const mid = (a.y + b.y) / 2;
        return Math.abs(a.x - b.x) < 50
            ? `M${a.x} ${a.y} C${a.x} ${mid} ${b.x} ${mid} ${b.x} ${b.y}`
            : `M${a.x} ${a.y} C${m} ${a.y} ${m} ${b.y} ${b.x} ${b.y}`;
    }
    function lines() {
        const svg = $("#world>svg");
        for (const edge of paths.keys()) {
            const path = document.createElementNS(svg.namespaceURI, "path");
            path.setAttribute("class", edge.type);
            path.setAttribute("d", curve(edge));
            svg.append(path);
            paths.set(edge, path);
        }
    }
    // Vários eventos de gesto podem chegar entre dois quadros. Um arraste só desloca
    // o cartão e as curvas que terminam nele, preservando os demais nós SVG e o foco.
    function schedule(id) {
        if (id) moved.add(id);
        else viewportChanged = true;
        if (nextFrame) return;
        nextFrame = requestAnimationFrame(() => {
            nextFrame = 0;
            if (!active) return;
            if (viewportChanged) transform();
            viewportChanged = false;
            for (const key of moved) {
                if (!cards.has(key)) continue;
                place(cards.get(key));
                for (const edge of connections.get(key) || []) paths.get(edge).setAttribute("d", curve(edge));
            }
            moved.clear();
        });
    }
    function transform() {
        // Mover ou ampliar durante o deslize assume a câmera na hora.
        camera?.cancel();
        camera = null;
        $("#world").style.transform = `translate(${x}px,${y}px) scale(${zoom})`;
        $("#scale").textContent = Math.round(zoom * 100) + "%";
    }
    function enquadrar(vp, { left, top, w, h }, centro) {
        const zoom = Math.max(0.5, Math.min(1, (vp.clientWidth - 8) / w, (vp.clientHeight - 24) / h));
        if (w * zoom > vp.clientWidth || h * zoom > vp.clientHeight)
            return { zoom, x: vp.clientWidth / 2 - centro.x * zoom, y: vp.clientHeight / 2 - centro.y * zoom };
        return { zoom, x: (vp.clientWidth - w * zoom) / 2 - left * zoom, y: (vp.clientHeight - h * zoom) / 2 - top * zoom };
    }
    function fit() {
        const vp = $("#viewport");
        if (!active || !vp || !sizes.size || column.matches) return;
        const ids = [...sizes.keys()];
        const left = Math.min(...ids.map(id => coords[id].x));
        const top = Math.min(...ids.map(id => coords[id].y), ...all(".qHint").map(el => parseFloat(el.style.top) - 18));
        const w = Math.max(...ids.map(id => coords[id].x + sizes.get(id).w)) - left;
        const h = Math.max(...ids.map(id => coords[id].y + sizes.get(id).h)) - top;
        ({ zoom, x, y } = enquadrar(vp, { left, top, w, h }, midpoint(focusId)));
        transform();
    }
    function scale(f) {
        const vp = $("#viewport"),
            next = Math.max(0.15, Math.min(2, zoom * f));
        x = vp.clientWidth / 2 + ((x - vp.clientWidth / 2) * next) / zoom;
        y = vp.clientHeight / 2 + ((y - vp.clientHeight / 2) * next) / zoom;
        zoom = next;
        schedule();
    }
    function persist() {
        const a = active,
            layout = structuredClone(a.layout);
        saveChain = saveChain
            .then(async () => {
                const r = await api(
                    "/caso/" + a.id,
                    { layout, revisao: a.revisao },
                    "PUT",
                );
                a.revisao = r.revisao;
                if (active === a) toast("Alterações salvas");
                return true;
            })
            .catch((e) => {
                toast(e.message, { estado: "falhou" });
                return false;
            });
        return saveChain;
    }
    const drawer = window.EstudioGaveta;
    let noteDraft;
    function selectCard(id) {
        for (const [key, el] of cards) el.classList.toggle("focused", key === id);
    }
    function closed() {
        selectCard(null);
    }
    function panel({ title, subtitle, glyph, initials, body, footer, back = personPanel, card }) {
        const origem = active.solta ? active.origem : drawer.el.querySelector("#nodePicker") ? $("#browseNodes") : cards.get(card)?.querySelector("button") || cards.get(card);
        if (!active.solta && drawer.el.open && !drawer.el.querySelector(".qDetails")) drawer.dispensar();
        selectCard(card);
        const sheet = document.createElement("div");
        sheet.id = "sheet";
        sheet.className = active.solta ? "qDetails solta" : "qDetails";
        sheet.innerHTML = body;
        sheet.addEventListener("click", handlePanel);
        const foot = document.createElement("div");
        foot.className = "qFoot";
        foot.innerHTML = footer || "";
        foot.addEventListener("click", handlePanel);
        const stamp = initials ? document.createElement("span") : glyph;
        if (initials) stamp.innerHTML = initials;
        drawer.abrir({
            titulo: title == null ? null : clean(title), apoio: clean(subtitle), selo: stamp, corpo: sheet,
            pe: footer && foot, voltar: back, origem,
        });
        reveal(cards.get(card));
        return sheet;
    }
    function profileLink(id = focusId) {
        const pid = active.pessoas[id];
        return pid ? `<a class="odBotao principal profileLink" href="#perfil/${Number(pid)}">Abrir a Ficha</a>` : "";
    }
    const personFooter = () => active.solta
        ? `<a class="odBotao profileLink" data-ficha-completa data-caso="${Number(active.solta.casoId) || ""}" href="#perfil/${Number(active.solta.id)}">Ficha Completa</a>
            <button type="button" class="odBotao principal" data-completar>Completar Ficha</button>`
        : `<button class="odBotao" data-note>${icon("note")}Anotar</button>${profileLink()}`;
    function failure(sheet, error, retry) {
        if (!sheet.isConnected || error.name === "AbortError") return;
        sheet.innerHTML = `<p class="notice" role="alert">${esc(error.message)}</p><button class="link">Tentar de Novo</button>`;
        sheet.querySelector("button").onclick = retry;
    }
    async function readPerson(id) {
        const n = nodeBy(id), pid = active.pessoas[id];
        if (!pid) return null;
        const f = await api("/ficha/" + pid);
        if (f.p.documento !== n.documento || (f.p.id && Number(f.p.id) !== Number(pid)))
            throw Error("Documento divergente. Reabra o caso.");
        return { ...f, p: { ...f.p, id: pid } };
    }
    function field(label, value) {
        return `<div class="qField"><small>${esc(tituloEstudio(label))}</small><strong>${esc(clean(value))}</strong></div>`;
    }
    function identityRows(f) {
        const data = f?.dados || {}, n = nodeBy(focusId);
        const fields = identityFields(data, n, edges(focusId).filter(familyEdge), other);
        if (data.renda) fields.push({ label: "Renda Presumida", valor: data.renda });
        return fields.filter(v => !/^(mae|pai|nome d[ao] (mae|pai))$/.test(normalizeText(v.label)))
            .map(v => ({ label: tituloEstudio(v.label), value: clean(identityValue(v, n.documento || n.tipo_pessoa || n.id)) }));
    }
    function topicRow(group) {
        const { first } = summary(group);
        return `<button class="qRow" data-open="${group.key}"><span class="qIcon">${categoriasEstudio.icone(group.glyph)}</span>
            <span class="grow"><strong>${group.title} <span>${group.items.length}</span></strong><small>${esc(first)}</small></span>${icon("arrow")}</button>`;
    }
    async function personPanel(back = null) {
        const id = focusId, n = nodeBy(id), { solta } = active;
        // Sem nome no quadro, o título é da ficha e espera por ela.
        const conhecido = valueOf(n), temNome = /\p{L}/u.test(conhecido);
        const sheet = panel({
            title: temNome ? conhecido : null, subtitle: solta ? "Ficha" : "No Quadro do Caso " + active.id, initials: initials(n), card: id,
            body: esqueletoEstudio.naGaveta("Ficha"), footer: personFooter(), back,
        });
        try {
            const f = await readPerson(id);
            if (!sheet.isConnected) return;
            const data = f?.dados || {};
            const pj = isCompany(n);
            const badges = f ? identityBadges(pj, pj ? n.meta?.situacao_cadastral : data.situacao, data.obito) : "";
            const doc = documentOf(n);
            const age = data.resumo?.idade;
            const clues = visibleHints().length;
            const fields = identityRows(f);
            sheet.innerHTML = `${doc ? `<small id="sub">${esc(doc)}${age ? `<span>${esc(age)} anos</span>` : ""}</small>` : ""}
                <div id="tags">${badges}${clues ? `<button class="qChip amber" id="hits" data-hints>${icon("link")}${clues} ${clues === 1 ? "Pista" : "Pistas"}</button>` : ""}</div>
                ${active.rede.truncado ? '<p class="notice">Quadro parcial. Consulte o acervo para ver outros resultados.</p>' : ""}
                <div data-basico hidden></div>
                <h3>${solta ? "Já na Ficha" : "Já no Quadro"}</h3><div class="qRows qPersonTopics"></div><div class="qOffers"></div>
                ${n.raiz_provisoria ? `<button type="button" class="odBotao principal" data-identificar>Informar ${n.tipo_pessoa === "PJ" ? "CNPJ" : "CPF"}</button>` : ""}
                ${f ? `<div class="qLinks">
                    <button data-catalog>${icon("busca")}Catálogo Completo</button>
                    <button data-sources>${icon("doc")}Fontes e Comprovantes</button>
                </div>` : ""}
                ${fields.length ? `<details class="qData"><summary>Dados da Pessoa</summary>${fields.map(v => field(v.label, v.value)).join("")}</details>` : ""}`;
            updatePersonOffers();
            const name = f?.p.nome || data.resumo?.nome;
            if (name || !temNome) drawer.el.querySelector("h2").textContent = name ? clean(nomeEstudio(name, n.documento || n.id)) : conhecido;
            drawer.chegar();
            const basico = sheet.querySelector("[data-basico]");
            const falta = [!/\p{L}/u.test(name || "") && "nome", !pj && !fields.some(v => v.label === "Nascimento") &&
                !data.informados?.some(v => v.campo === "nascimento") && "nascimento"].filter(Boolean);
            if (basico && f && falta.length) completarBasico(basico, { id: f.p.id, documento: n.documento, pj, falta,
                consultar: fonte => consultarPessoa({ fonte }),
                // No quadro, o nome também muda nos cartões.
                aoSalvar: p => !solta ? refreshCase() : document.dispatchEvent(new CustomEvent("estudio:ver-ficha", { detail: { ...solta, nome: p.nome ? nomeEstudio(p.nome, p.documento) : solta.nome } })),
            });
        } catch (err) {
            failure(sheet, err, personPanel);
        }
    }
    function sourceInfo(e) {
        const name = e.manual ? "Anotação do Caso" : shortSource(e);
        const when = e.visto_em ? "Visto em " + e.visto_em : "Sem Data";
        return `<span class="qSource">${icon("doc")}<span>${esc(clean(tituloEstudio(name)))}<small>${esc(when)}</small></span></span>`;
    }
    function actions(item) {
        if (active.solta) return "";
        const id = item.edge.id;
        const current = active.layout.marcas?.[id];
        return `<div class="qActions" data-evidence="${esc(id)}">${contactActions(valueOf(item.n))}
            <div class="qRegister" hidden>${contactActions("", id, current)}</div>
            <div class="qMark" role="status">${current ? chip(current === "confirmado" ? "Confirmado por Você" : "Descartado") : ""}</div></div>`;
    }
    function record(group, item, i) {
        const { n, evidence } = item;
        const role = roleOf(group, item);
        const labels = { enderecos: "Endereço", telefones: "Telefone", emails: "E-mail", processos: "Processo",
            empresas: "Empresa", imoveis: "Imóvel", bens: "Bem" };
        const type = n.estado === "processo" && n.sub ? "Número CNJ" : labels[group.key] || role || "Registro";
        const description = [];
        if (group.key !== "familia" && role && normalizeText(type) !== normalizeText(role)) description.push(role);
        if (isPerson(n)) description.push(documentOf(n));
        if (n.bem) description.push(n.bem.detalhes?.cartorio || n.sub, n.bem.municipio, n.bem.medida);
        const phone = group.key === "telefones" ? phoneType(n) : null;
        const extras = Object.entries(n.meta || {}).filter(([k, v]) => v && typeof v !== "object" &&
            !(phone?.explicit && k === "tipo"));
        const process = n.estado === "processo" && /^processo_\d+$/.test(n.id);
        const links = edges(n.id).filter(e => other(e, n.id) && other(e, n.id).id !== focusId);
        return `<article class="qRecord" data-item="${esc(n.id)}">
            <div class="qLabel"><span>${esc(tituloEstudio(type))}</span>${i === 0 && item.edge.visto_em ? chip("Mais Recente", "blue") : ""}</div>
            <strong>${esc(valueOf(n))}</strong>
            ${phone ? `<span class="qTags">${chip(phone.label)}</span>` : ""}
            ${n.estado === "processo" && n.sub && n.rotulo ? field("Classe", n.rotulo) : ""}
            ${description.filter(Boolean).map(text => `<small>${esc(clean(text))}</small>`).join("")}
            ${extras.map(([k, v]) => field(src(k), v)).join("")}
            ${evidence.map(e => sourceInfo(e) + [e.desde && "Desde " + e.desde, e.ate && "Até " + e.ate,
                e.confianca_rotulo || (e.hipotese && "Indício"), e.explicacao]
                .filter(Boolean).map(text => `<small>${esc(clean(text))}</small>`).join("")).join("")}
            ${isPerson(n) && !active.solta ? `<button class="link" data-person="${esc(n.id)}">Ver no Quadro ${icon("arrow")}</button>` : ""}
            ${process ? `<a class="link" href="/app/processos/studio#trilha/${n.id.split("_")[1]}" ${window.processoGaveta?.daCarteira
                ? `data-processo="${n.id.split("_")[1]}" aria-haspopup="dialog">Ver` : ">Abrir"} Processo ${icon("arrow")}</a>` : ""}
            ${n.previa?.token && !active.solta ? `<button class="link" data-photo="${esc(n.id)}">Ver Fachada</button>` : ""}
            ${!isPerson(n) && links.length ? `<details class="qData"><summary>Ligações (${links.length})</summary>${links.map(e => {
                const target = other(e, n.id);
                return `<button class="qRow" data-pick="${esc(target.id)}">${nodeIcon(target)}<span class="grow">${esc(valueOf(target))}${sourceInfo(e)}</span>${icon("arrow")}</button>`;
            }).join("")}</details>` : ""}
            ${actions(item)}
        </article>`;
    }
    function topicPanel(key, target, back) {
        const group = topics.get(key);
        if (!group) return;
        const pid = active.pessoas[focusId];
        const family = !["pessoas", "outros"].includes(key) && group.category;
        const footer = pid && family ? `<button class="odBotao principal" data-family="${family}">${icon("busca")}${key === "familia" ? "Buscar Outros Parentes" : "Consultar"}</button>` : "";
        const sheet = panel({
            title: group.title + " (" + group.items.length + ")", subtitle: valueOf(nodeBy(focusId)),
            glyph: group.glyph, card: topicId(group.category), footer, back,
            body: `<div class="qRecordHead"><strong>Do Novo ao Antigo</strong>${pid ? '<button class="link" data-sources>Ver Fontes</button>' : ""}</div>
            ${group.items.map((item, i) => record(group, item, i)).join("")}`,
        });
        sheet.addEventListener("click", e => {
            const link = e.target.closest("[data-processo]");
            if (!link || e.ctrlKey || e.metaKey || e.shiftKey || e.altKey) return;
            e.preventDefault();
            const { processo } = link.dataset;
            window.processoGaveta.daCarteira({
                ids: [...sheet.querySelectorAll("[data-processo]")].map(a => a.dataset.processo), id: processo,
                caso: active.id ? { id: active.id, nome: active.nome } : undefined,
                voltar: () => topicPanel(key, "processo_" + processo, back),
            });
        });
        if (target) {
            const entry = sheet.querySelector(`[data-item="${CSS.escape(target)}"]`);
            entry?.classList.add("qFound");
            entry?.scrollIntoView({ block: "start" });
        }
    }
    async function photo(button) {
        const n = nodeBy(button.dataset.photo);
        button.disabled = true;
        try {
            const p = n.previa.dados?.fachada ? n.previa.dados :
                (await api("/../" + active.id + "/localizacao/" + encodeURIComponent(n.previa.token))).previa;
            if (!button.isConnected) return;
            button.outerHTML = p?.fachada ? `<img alt="Vista da rua" width="100%" src="${esc(p.fachada.preview)}">
                <small>Google Street View, ${esc(p.fachada.capturada_em_rotulo)}</small>` : "<small>Fachada indisponível para este endereço.</small>";
        } catch (err) {
            if (button.isConnected && err.name !== "AbortError") toast(err.message, { estado: "falhou" });
            button.disabled = false;
        }
    }
    function cluePanel(meio) {
        const p = visibleHints().find(h => h.meio === meio);
        if (!p) return personPanel();
        const contact = nodeBy(p.meio), status = clueStatus(p);
        const participants = p.pessoas.map(nodeBy).filter(Boolean);
        const external = p.outros_casos || [];
        const option = (choice, title) => {
            const pressed = status === choice;
            return `<button class="odBotao${choice === "confirmado" ? " principal" : ""}" data-decision="${choice}" data-id-pista="${esc(meio)}" aria-pressed="${pressed}">
                ${icon(choice === "confirmado" ? "check" : "cross")}${pressed ? "Desfazer" : title}</button>`;
        };
        panel({
            title: hintType(p) + " em Comum", subtitle: "Pista do Caso " + active.id, glyph: "link",
            back: visibleHints().length > 1 ? listClues : personPanel,
            body: `<div class="qShared ${status || ""}">
                ${field(hintType(p), valueOf(contact))}
                <button data-copy="${esc(valueOf(contact))}">${icon("copiar")}<span>Copiar</span></button></div>
                ${status ? chip(status === "confirmado" ? "Confirmado por Você" : "Descartado", status === "confirmado" ? "blue" : "") : ""}
                <h3>De Onde Veio</h3><div class="qRows">
                ${participants.map(n => {
                    const facts = edges(meio).filter(e => other(e, meio)?.id === n.id);
                    return `<button class="qRow" data-person="${esc(n.id)}">${initials(n)}
                    <span class="grow"><strong>${esc(valueOf(n))}</strong>${facts.map(sourceInfo).join("") || "<small>Neste Quadro</small>"}</span>${icon("arrow")}</button>`;
                }).join("")}
                ${external.map(o => `<a class="qRow" href="#caso/${Number(o.id)}"><span class="qIcon">${categoriasEstudio.icone("rede")}</span><span class="grow">
                    <strong>${esc(tituloEstudio(o.nome) || "Caso " + o.id)}</strong><small>Outro Caso, Visto em ${esc(shortDate(o.observado))}</small></span>${icon("arrow")}</a>`).join("")}</div>
                <p class="qExplanation">Um contato em comum é uma pista. Confirmar registra sua avaliação no caso, sem criar um vínculo.</p>`,
            footer: option("descartado", "Não Serve") + option("confirmado", "Confirmar"),
        });
    }
    function listClues() {
        const list = visibleHints();
        if (list.length === 1) return cluePanel(list[0].meio);
        const sheet = panel({
            title: "Pistas (" + list.length + ")", subtitle: valueOf(nodeBy(focusId)), glyph: "link",
            body: `<div class="leadFilters">
                <div class="lookup">${icon("busca")}<input type="search" id="leadFind" aria-label="Filtrar Pistas" placeholder="Contato, Pessoa ou Caso"></div>
                <select id="leadKind" aria-label="Tipo de Contato"><option value="">Todos</option><option value="telefone">Telefones</option>
                <option value="email">E-mails</option><option value="home">Endereços</option></select></div>
                <small id="leadEmpty" hidden>Nenhuma pista com esses filtros.</small>
                <div class="qRows">${list.map(p => {
                    const n = nodeBy(p.meio);
                    const names = p.pessoas.filter(id => nodeBy(id) && id !== focusId).map(id => valueOf(nodeBy(id)));
                    for (const o of p.outros_casos || []) names.push(tituloEstudio(o.nome));
                    const status = clueStatus(p);
                    return `<button class="qRow" data-clue="${esc(p.meio)}" data-contact="${kind(n)}"><span class="qIcon">${categoriasEstudio.icone(kind(n))}</span>
                        <span class="grow"><strong>${esc(valueOf(n))}</strong><small>${esc(names.join(", "))}</small>
                        ${status ? chip(status === "confirmado" ? "Confirmado por Você" : "Descartado") : ""}</span>${icon("arrow")}</button>`;
                }).join("")}</div>`,
        });
        const rows = [...sheet.querySelectorAll("[data-contact]")];
        sheet.oninput = () => {
            const query = compact($("#leadFind").value), type = $("#leadKind").value;
            for (const row of rows) row.hidden = (type && type !== row.dataset.contact) || !compact(row.textContent).includes(query);
            $("#leadEmpty").hidden = rows.some(row => !row.hidden);
        };
    }
    async function changeMark(b) {
        const a = active, sheet = $("#sheet"), { decision, idPista, edge, mark } = b.dataset;
        const key = idPista || edge;
        const marks = a.layout.marcas = { ...a.layout.marcas };
        const before = marks[key];
        if (before === (decision || mark)) delete marks[key];
        else marks[key] = decision || mark;
        b.disabled = true;
        const ok = await persist();
        if (!ok) {
            if (before) marks[key] = before;
            else delete marks[key];
            b.disabled = false;
            return;
        }
        if (a !== active) return;
        if (idPista) {
            draw();
            if (!sheet.isConnected) return;
            if (marks[key] === "descartado" && filter !== "pistas") drawer.fechar();
            else cluePanel(idPista);
        } else if (b.isConnected) {
            const area = b.closest(".qActions"), status = marks[key];
            area.querySelector(".qRegister").hidden = true;
            area.querySelector("[data-register]").setAttribute("aria-expanded", "false");
            area.querySelector(".qRegister").innerHTML = contactActions("", key, status);
            area.querySelector(".qMark").innerHTML = status ? chip(status === "confirmado" ? "Confirmado por Você" : "Descartado") : "";
        }
    }
    function outcome(h, f) {
        return `<div class="item outcome">${mark(f.marcas?.[h.chave])}
            <a class="grow" data-fonte="${esc(h.chave)}" href="${escapeHtml(h.detalhes_url)}">${esc(clean(tituloEstudio(h.origem)))}
            <small>${esc(h.consultado_em)}</small>${resultBadge(h)}${h.comprovante_estado ? `<small>${esc(h.comprovante_estado)}</small>` : ""}</a>
            ${h.comprovante_url ? `<a class="link" href="${escapeHtml(h.comprovante_url)}" target="_blank" rel="noopener">${icon("doc")}Comprovante</a>` : icon("arrow")}</div>`;
    }
    async function sources(catalog, goal) {
        const id = focusId;
        const sheet = panel({
            title: catalog ? "Catálogo Completo" : "Fontes e Comprovantes", subtitle: valueOf(nodeBy(id)),
            glyph: catalog ? "busca" : "doc", body: esqueletoEstudio.naGaveta(catalog ? "Catálogo" : "Fontes"),
        });
        try {
            const [f, cat] = await Promise.all([readPerson(id), catalog ? api("/catalogo/" + active.pessoas[id]) : null]);
            if (!sheet.isConnected || !f) return;
            if (catalog) catalogSheet(sheet, cat, "", f, edges(id), goal, consultarPessoa);
            else sourceTrail(sheet, f, (f.dados.historico || []).map(h => outcome(h, f)), active.id);
            drawer.chegar();
        } catch (error) {
            failure(sheet, error, () => sources(catalog, goal));
        }
    }
    function goalPanel(goal) {
        const existing = topicsOf(goal.key).map(k => topicRow(topics.get(k))).join("");
        panel({
            title: tituloEstudio(goal.title), subtitle: valueOf(nodeBy(focusId)), glyph: goal.icon,
            body: `<div class="qRows" data-goal-kind="${goal.kind}">${existing || '<p class="quiet">Nenhum registro deste assunto no quadro.</p>'}</div>`,
            footer: active.pessoas[focusId] ? `<button class="odBotao principal" data-objective="${goal.key}">${icon("busca")}Ver Consultas</button>` : personFooter(),
        });
    }
    function sourceTrail(sheet, f, history, activeId) {
        const groups = [
            ["case", "rede", "Casos e Vínculos", []],
            ["batch", "busca", "Consultas de Origem", []],
            ["history", "doc", "Resultados e Comprovantes", history],
        ];
        for (const o of f.origens || []) {
            const brand = f.marcas?.[o.fonte],
                batch = !!o.lote;
            const href = batch
                ? "/app/consulta/lote/" + Number(o.lote)
                : o.investigacao_id && o.investigacao_id !== activeId
                  ? "#caso/" + Number(o.investigacao_id)
                  : "";
            const title = o.nome ? nomeEstudio(o.nome, o.documento) : tituloEstudio(o.papel);
            const details = [
                o.nome && tituloEstudio(o.papel),
                brand?.nome || src(o.fonte),
                shortDate(o.created_at),
            ].filter(Boolean);
            const tag = href ? "a" : "div";
            groups[batch ? 1 : 0][3]
                .push(`<${tag} class="item trail" data-fonte="${esc(o.fonte)}" ${href ? `href="${href}"` : ""}>
                ${mark(brand, batch ? "busca" : o.partida_doc ? "link" : "rede")}
                <div class="grow">${esc(title)}
                ${o.partida_doc ? `<small>Via ${esc(nomeEstudio(o.partida, o.partida_doc) || fmt(o.partida_doc))}</small>` : ""}
                <small>${esc(details.join(", "))}</small>
                ${o.investigacao_id === activeId ? badge("Neste caso") : ""}</div>${href ? icon("arrow") : ""}</${tag}>`);
        }
        sheet.innerHTML = `<div class="catalogTools">
            <div class="lookup">${icon("busca")}<input id="originFind" type="search" placeholder="Caso, Pessoa, Fonte ou Data" aria-label="Buscar origens"></div>
            ${tabsFor([
                ["all", "Tudo"],
                ["case", "Vínculos"],
                ["records", "Consultas"],
            ])}</div><div id="trailList">${groups.map(([key, k, title, items]) => `<section data-trail="${key}">${heading(k, title, items.length)}${items.join("")}</section>`).join("")}</div><div class="quiet" id="noOrigin" hidden>${icon("doc")}Nenhuma origem encontrada.</div>`;
        let mode = "all";
        function filter() {
            const compact = (v) => normalizeText(v).replace(/[.\s/-]/g, "");
            const term = compact($("#originFind").value);
            let total = 0;
            for (const section of all("[data-trail]")) {
                let count = 0;
                for (const row of section.querySelectorAll(".item")) {
                    row.hidden = !compact(row.textContent).includes(term);
                    if (!row.hidden) count++;
                }
                section.hidden =
                    !count ||
                    (mode !== "all" &&
                        (mode === "case") !==
                            (section.dataset.trail === "case"));
                section.querySelector(".partTitle span").textContent = count;
                if (!section.hidden) total += count;
            }
            $("#noOrigin").hidden = !!total;
            sheet.parentElement.scrollTop = 0;
        }
        all("#sheet [data-mode]").forEach(
            (b) =>
                (b.onclick = () => {
                    mode = setMode(b);
                    filter();
                }),
        );
        $("#originFind").oninput = filter;
        filter();
    }
    function pastChanges(history) {
        return `<details class="changes"><summary>${icon("clock")}<span class="grow">Histórico do Caso</span>${badge(history.length, "gray")}${icon("arrow")}</summary>
        ${history.map((h) => `<div class="change"><small>${esc(shortDate(h.data))}, Deixou de aparecer</small>${esc(tituloEstudio(h.registro.de))}<span>${icon("link")}${esc(h.registro.rotulo)}</span>${esc(/^(?:mae|pai|parente|socio|empresa|familiar|administrador)/.test(h.tipo) ? tituloEstudio(h.registro.para) : h.registro.para)}</div>`).join("") || '<small class="quiet">Sem alterações anteriores.</small>'}</details>`;
    }
    // "Registrar no Caso" abre o Caderno com o resultado no fim do texto. Só grava quando a pessoa salvar.
    function anotarNoCaso(evento) {
        const { id, pessoaId, texto } = evento.detail;
        if (Number(id) !== Number(active?.id)) return;
        evento.preventDefault();
        anotar(pessoaId, texto);
    }
    function anotar(pessoaId, texto) {
        if (!active.fichas.some(f => f.id === pessoaId)) return toast("A ficha não está mais neste caso.", { estado: "falhou" });
        const nota = noteDraft ?? active.layout.nota ?? "";
        const nova = nota.includes(texto) ? nota : [nota, texto].filter(Boolean).join("\n\n");
        if (nova.length > 10000) return toast("Falta espaço nas anotações do caso.", { estado: "falhou" });
        noteDraft = nova;
        notes();
        $("#note").setSelectionRange(nova.length, nova.length);
    }
    function notes() {
        const a = active, id = focusId, pid = a.pessoas[id];
        const options = a.rede.nos.filter(n => a.pessoas[n.id] && n.id !== id);
        const sheet = panel({
            title: "Caderno do Caso " + a.id, subtitle: clean(tituloEstudio(a.nome)), glyph: "note",
            body: `<textarea id="note" maxlength="10000" aria-label="Anotações do Caso" placeholder="Registre o que precisa verificar…">${esc(noteDraft ?? a.layout.nota)}</textarea>
                ${pastChanges(a.historico || [])}
                ${pid && options.length ? `<details class="newLink"><summary>${icon("plus")}Registrar Vínculo</summary>
                    <form id="rel"><p>${esc(valueOf(nodeBy(id)))}</p><label>Relacionar com<select name="para">${options.map(v =>
                        `<option value="${Number(a.pessoas[v.id])}">${esc(valueOf(v))}, ${esc(documentOf(v))}</option>`).join("")}</select></label>
                    <label>Relação Observada<input name="rotulo" data-mascara="nome" required minlength="2" maxlength="120" placeholder="Descreva o vínculo"></label>
                    <button class="odBotao">Adicionar ao Caso</button></form></details>` : ""}`,
            footer: '<button class="odBotao principal" id="save">Salvar Anotação</button>',
        });
        $("#note").oninput = e => { noteDraft = e.target.value; };
        $("#save").onclick = async e => {
            const button = e.currentTarget;
            button.disabled = true;
            a.layout.nota = $("#note").value;
            await persist();
            button.disabled = false;
        };
        sheet.onsubmit = async e => {
            e.preventDefault();
            e.submitter.disabled = true;
            try {
                await saveChain;
                const res = await api("/caso/" + a.id + "/vinculo", { de: pid, ...Object.fromEntries(new FormData(e.target)) });
                if (a !== active) return;
                const draft = noteDraft;
                res.open = id;
                await render(res);
                if (active !== res) return;
                noteDraft = draft;
                notes();
                toast("Vínculo manual registrado");
            } catch (err) {
                toast(err.message, { estado: "falhou" });
                e.submitter.disabled = false;
            }
        };
    }
    // Caso aberto só pelo nome, telefone ou placa. O documento vira o investigado e destrava as consultas.
    function identificar() {
        const pj = nodeBy(focusId).tipo_pessoa === "PJ", rotulo = pj ? "CNPJ" : "CPF";
        const sheet = panel({
            title: "Informar " + rotulo, subtitle: "Investigado do Caso", glyph: "identidade", back: personPanel,
            body: `<form class="odForm" id="formIdentificar"><label>${rotulo} da ${pj ? "Empresa" : "Pessoa"}<input class="odCampo" name="documento" maxlength="20" autocomplete="off" required></label>
                <p>É grátis. Depois de confirmado, o investigado deste caso não muda mais. Não sabe o número? Use Adicionar Alvo e busque pelo nome.</p><p role="alert"></p></form>`,
            footer: '<button type="submit" form="formIdentificar" class="odBotao principal">Confirmar</button>',
        });
        const form = sheet.querySelector("form"), confirmar = drawer.el.querySelector('[form="formIdentificar"]');
        form.elements.documento.focus({ preventScroll: true });
        form.onsubmit = async e => {
            e.preventDefault();
            confirmar.disabled = true;
            try {
                await api("/../" + Number(active.id) + "/alvo/definir", { documento: form.elements.documento.value });
                location.reload();
            } catch (erro) {
                form.querySelector("[role=alert]").textContent = erro.message;
                confirmar.disabled = false;
            }
        };
    }
    function handlePanel(e) {
        const b = e.target.closest("button");
        if (e.target.closest("[data-ficha-completa]")) return drawer.fechar();
        if (!b) return abrirResultado(e, consultarPessoa);
        const data = b.dataset;
        if ("completar" in data) return consultarPessoa({ completar: true });
        if ("register" in data) {
            const register = b.closest(".qActions").querySelector(".qRegister");
            register.hidden = !register.hidden;
            b.setAttribute("aria-expanded", String(!register.hidden));
            return;
        }
        if ("copy" in data) return copyContact(b);
        if (data.photo) return photo(b);
        if (data.mark || data.decision) return changeMark(b);
        if ("hints" in data) return listClues();
        if ("identificar" in data) return identificar();
        if ("sources" in data) return sources(false);
        if ("catalog" in data || data.objective) return sources(true, goalFor(data.objective));
        if ("note" in data) return notes();
        if (data.pick) return pick(data.pick);
        if (data.open || data.family || data.person || data.clue || data.offer) activate(b);
    }
    function leave() {
        if (!active) return;
        document.removeEventListener("estudio:alvo-adicionado", caseChanged);
        document.removeEventListener("estudio:alvo-desfeito", caseChanged);
        document.removeEventListener("estudio:outros-alvos", caseChanged);
        document.removeEventListener("estudio:anotar-caso", anotarNoCaso);
        drawer.el.removeEventListener("gaveta:fechada", closed);
        drawer.fixar(null);
        noteDraft = undefined;
        stopWatching?.();
        offersRequest++;
        refreshId++;
        offers = [];
        jobs.clear();
        column.removeEventListener("change", draw);
        viewport.disconnect();
        active = null;
        coords = {};
        cancelAnimationFrame(nextFrame);
        nextFrame = 0;
        viewportChanged = false;
        for (const index of [nodes, byNode, cards, paths, sizes, connections, topics, moved]) index.clear();
        return saveChain;
    }
    // A mesma gaveta da pessoa fora de um caso: lê a ficha inteira, sem desenhar o quadro nem gravar nada.
    // Roda em instância própria (estudio.js): o quadro montado por baixo não perde o índice nem o foco.
    // `solta` acompanha a consulta como fichaNaGaveta e traz de volta para cá.
    async function abrirFicha({ id, nome, documento, casoId, origem }) {
        const base = { id: null, solta: { id, nome, documento, casoId }, origem, pistas: [], layout: {} };
        const abrir = dados => {
            active = { ...base, rede: dados.rede, pessoas: { ...dados.pessoas, [dados.rede.raiz]: id } };
            indexNetwork(active);
            focusId = dados.rede.raiz;
        };
        abrir({ rede: { raiz: "alvo", nos: [{ id: "alvo", rotulo: nome, documento }], arestas: [] } });
        const pedida = active;
        const sheet = panel({ title: nome, subtitle: "Ficha", initials: initials(nodeBy("alvo")),
            body: esqueletoEstudio.naGaveta("Ficha"), footer: personFooter(), back: null });
        try {
            const dados = await api("/perfil/" + id, {});
            if (active !== pedida || !sheet.isConnected) return;
            abrir(dados);
            focusOn(focusId);
            personPanel();
        } catch (erro) {
            failure(sheet, erro, () => abrirFicha({ id, nome, documento, casoId, origem }));
        }
    }
    return {
        leave, opening, abrirFicha,
        show(payload, goal) {
            active = { ...payload, layout: { ...payload.layout } };
            indexNetwork(active);
            board(goal);
            entrar();
            const anotacao = anotacaoDo(active.id);
            if (anotacao) anotar(anotacao.pessoaId, anotacao.texto);
        },
    };
}
