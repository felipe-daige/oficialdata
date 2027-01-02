// Dados sintéticos. O teste não depende de login, saldo ou conexão com tribunais.
const path = "/app/processos/studio";
const cases = Array.from({ length: 106 }, (_, i) => ({
    key: i + 50,
    cnj: String(1234567 + i) + "-89.2026.8.26.0001",
    name: "Empreendimentos Imobiliários do Vale do Paraíba × Parte " + i,
    client: "Cliente " + i,
    hub: "Empreendimentos Imobiliários do Vale do Paraíba",
    a: "Empreendimentos Imobiliários do Vale do Paraíba",
    b: "Parte " + i,
    type: "Procedimento comum cível",
    court: "TJSP",
    unit: "1ª Vara Cível",
    state: i % 2 ? "saved" : "on",
    origins: [0, "Nome"],
    linked: [],
    folders: i % 3 ? [1] : [],
    unread: 1,
}));
cases[1].court = "TJPR";
cases[2].court = "Sem marca";
cases[3].court = "Imagem indisponível";
cases[4].origins = ["CPF", "CNPJ", "CNJ"];
cases[5].origins.push(1, 3);
cases[6].origins.push(4);
cases[7].origins.push(5);
cases[0].degree = 2;
cases[0].subject = "Locação de imóvel";
cases[0].value = 12150.25;
cases[0].type = "[CÍVEL] PROCEDIMENTO COMUM CÍVEL (1234)";
cases[0].shortType = "Procedimento Comum Cível";
cases[0].shortUnit = "1ª Vara Cível · Campinas";
cases[0].parties = {
    ativo: [cases[0].a, "LUÍSA FERREIRA"],
    passivo: [cases[0].b, 'Parceiro especial <img src="erro">'],
};
Object.assign(cases.at(-1), {
    hub: cases.at(-1).cnj,
    a: null,
    b: null,
    name: "Execução fiscal",
    type: "Execução fiscal",
});
// Pessoas da carteira: o mesmo CPF como cliente e participante já chega unido pelo servidor.
// A primeira tem ficha no Estúdio; a terceira não tem documento. Duas em dezesseis ficam sem pessoa.
const people = [
    ["cliente:501", "ANA RIBEIRO DE ALMEIDA", "529.982.247-25", "PF", 3],
    ["participante:72", "VALE SUL EMPREENDIMENTOS LTDA", "11.222.333/0001-81", "PJ", null],
    ["cliente:503", "Escritório Parceiro", null, null, null],
    ["cliente:504", "João Pedro Scozzafave Salomão", "111.444.777-35", "PF", 8],
    ["cliente:505", "Horizonte da Serra Incorporações", "12.ABC.345/01DE-35", "PJ", null],
    ["participante:76", "Sofia Teixeira", "000.000.236-48", "PF", null],
    ["cliente:507", "Banco Azul S.A.", "33.000.167/0001-01", "PJ", null],
    ["cliente:508", "Luís Ferreira", "123.456.789-09", "PF", null],
    ["participante:79", "Marina Prado", "987.654.321-00", "PF", null],
    ["cliente:510", "Renata Monteiro", "222.333.444-05", "PF", null],
    ["participante:81", "Construtora Vale do Paraíba Ltda", "44.555.666/0001-77", "PJ", null],
].map(([key, name, doc, type, profile]) => ({ key, name, doc, type, profile, total: 0, tracked: 0 }));
const distribuicao = [0, 0, 0, 1, 1, 2, 3, 4, 5, 6, 7, 8, 9, 10, null, null];
cases.forEach((c, i) => {
    const p = people[distribuicao[i % distribuicao.length]];
    c.pessoa = p?.key ?? null;
    if (p) {
        p.total++;
        if (c.state === "on") p.tracked++;
    }
});
people.sort((a, b) => b.total - a.total || a.name.localeCompare(b.name));
const unlinked = cases.filter((c) => !c.pessoa).length;
function personOf(key) {
    if (key === "nenhuma")
        return { key, name: "Sem Pessoa", doc: null, type: null, total: unlinked, tracked: cases.filter((c) => !c.pessoa && c.state === "on").length, profile: null };
    return people.find((p) => p.key === key);
}
const items = cases.map((c) => ({
    process: c.key,
    ref: "d:" + c.key,
    date: "2026-12-16",
    source: "DJEN",
    title: "Publicação do diário",
    summary: "Intimação da parte",
    body: "",
    feed: true,
    read: false,
    star: false,
}));
const data = {
    today: "2026-12-16",
    now: "09:48",
    cases,
    courtLogos: {
        TJSP: { logo: "/images/orgaos/tjsp.png", fundo: "#ffffff" },
        TJPR: { logo: "/images/orgaos/mini/tjpr.webp", fundo: "#193a60", simbolo_largura: 20 },
        "Imagem indisponível": { logo: "/images/orgaos/ausente.png", fundo: "#ffffff" },
    },
    sources: [
        { name: "SP 123456", owner: "Advogada", type: "OAB", on: true, states: ["SP", "MS"] },
        { name: "MS 27481", owner: "RAFAEL MARTINS DE OLIVEIRA", type: "OAB", on: false, states: ["MS"] },
        { name: "PR 59002A", owner: null, type: "OAB", on: true, states: ["PR", "SC", "RS", "SP", "MS", "RJ"] },
        { name: "sofia TEIXEIRA", docSuffix: "236-48", type: "CPF", on: true, coverage: "TJSP · 1º grau" },
        { name: "SOFIA TEIXEIRA", docSuffix: "247-25", type: "CPF", on: false, ended: true, coverage: "TJSP · 1º grau" },
        { name: 'EmpreendimentosImobiliariosDoValeDoParaiba <img src="erro">', type: "Nome", on: false, coverage: "TJPR · 2º grau" },
    ],
    folders: [{ id: 1, name: "Contratos", color: 2, total: 70 }],
    team: [{ id: 1, name: "Advogada" }],
    feed: { items, more: false },
    latest: items,
    unread: [],
    notes: [],
    tasks: cases
        .slice(0, 14)
        .map((c, i) => ({
            id: i + 1,
            process: c.key,
            kind: i % 4,
            owner: 1,
            title: "Conferir o ato " + i,
            date: "2026-12-16",
            time: "14:00",
            done: false,
        })),
};

// Simula os contratos da aplicação com páginas pequenas e chaves que não são posições.
const normal = (s) => String(s || "").normalize("NFD").replace(/[\u0300-\u036f]/g, "").toLowerCase().replace(/[^a-z0-9]/g, "");
const ids = [12, 35, 88, -140, -192, -241];
data.sources.forEach((s, j) => { s.key = ids[j]; });
cases.forEach((c) => { c.origins = c.origins.map((k) => Number.isInteger(k) ? ids[k] : k); });
function context(rows) {
    const keys = new Set(rows.map((c) => c.key));
    return {
        cases: rows, courtLogos: data.courtLogos,
        latest: items.filter((e) => keys.has(e.process)), sources: data.sources, folders: data.folders,
    };
}
function pageOf(rows, { pagina = 1, tamanho = 20 }) {
    const start = (pagina - 1) * tamanho;
    return { page: +pagina, pages: Math.ceil(rows.length / tamanho) || 1, total: rows.length, rows: rows.slice(start, start + +tamanho) };
}
function agenda(f) {
    const rows = data.tasks.filter((t) => f.tipo == null || +f.tipo === t.kind);
    const { page, pages, total, rows: tasks } = pageOf(rows, f);
    const cells = rows.slice(0, 2).map((t) => t.id);
    const ids = tasks.map((t) => t.id);
    const days = { [data.today]: { total, open: total, cells, dots: [0, 1, 2] } };
    return {
        cases: tasks.map((t) => cases.find((c) => c.key === t.process)),
        page, pages, total, tasks, days, dayTasks: ids, weekTasks: ids, weekPages: 1, next: [1],
    };
}
const initial = agenda({ tamanho: 8 });
const summary = {
    today: data.today, now: data.now, team: data.team, cases: initial.cases, agenda: initial, total: cases.length,
    feed: { items: items.slice(0, 5), unread: items.length },
};
function portfolio(f) {
    const selected = cases.filter((c) =>
        (!f.pessoa || (f.pessoa === "nenhuma" ? !c.pessoa : c.pessoa === f.pessoa)) &&
        (!f.origin || c.origins.map(String).includes(f.origin)) &&
        (!f.origem || c.origins.includes(f.origem)) &&
        (!f.court || c.court === f.court) && ((f.pasta ?? -1) < 0 || (f.pasta ? c.folders.includes(f.pasta) : !c.folders.length)) &&
        (!f.fora || !c.folders.includes(f.fora)) && (!f.q || normal(c.name + c.cnj).includes(normal(f.q))));
    const { page, pages, total, rows } = pageOf(selected, f);
    return {
        ...context(rows), page, pages, total, found: !!total, courts: ["TJSP", "TJPR"],
        ...(f.pessoa ? { person: { ...personOf(f.pessoa), key: f.pessoa } } : {}),
        ...(f.meta ? {
            portfolio: { total: cases.length, tracked: 53, loose: 36, unlinked }, types: ["OAB", "Nome"],
            people: people.map((p) => ({ ...p })),
        } : {}),
    };
}
const calculos = new Map();
const previa = {
    total_devido_cents: 123456, total_creditos_cents: 0, total_custas_cents: 1000, sucumbenciais_cents: 100,
    linhas: [{ tipo: "debito", descricao: "Valor Principal", data: "2025-01-01", valor_original_cents: 100000,
        correcao_cents: 20000, juros_cents: 2356, subtotal_cents: 122356, valor_corrigido_cents: 120000,
        vencimento: "2026-01-01", trechos: [{ indice: "ipca", mes_de: "2025-01", mes_ate: "2026-01", fator: 1.2 }] }],
};
let ultimoCalculo = 900;
function detalheCalculo(fluxo, processo, salvo = null) {
    const c = cases.find(c => c.key === Number(processo));
    return {
        fluxo, salvo, processo: c ? { id: c.key, numero: c.cnj } : null,
        sugestoes: c ? { id: c.key, numero: c.cnj, classe: c.type, autora: c.a, re: c.b,
            valor_cents: 100000, distribuicao: "2025-01-01", cliente_id: null } : null,
        descricoes: { particular: "Índices do particular", fazenda: "Índices da Fazenda" },
        indices: [{ slug: "ipca", rotulo: "IPCA", comum: true }], sugestoes_verbas: ["Condenação"],
        hoje: "2026-12-29", bens_penhora: true, memoria: fluxo === "memoria" ? previa : null,
        entrada: fluxo === "memoria" ? { numero_processo: c.cnj, valor_causa_base_cents: 100000, data_base: "2025-01-01" } : null,
    };
}
function resetarCalculos() {
    calculos.clear();
    calculos.set(1, { id: 1, fluxo: "memoria", titulo: "Sentença Salva", revisao: 1, data_calculo: "2026-12-29",
        processo: { id: 50, numero: cases[0].cnj }, numero_processo: cases[0].cnj, rascunho: null, total_cents: 123456 });
    calculos.set(2, { id: 2, fluxo: "atualizacao", titulo: "Rascunho de Atualização", revisao: 1, total_cents: null,
        rascunho: { editor: "atualizacao", etapa: "valor", dados: {} } });
}
resetarCalculos();

function escritaCalculo(url, req, conflito = false) {
    if (url.pathname.endsWith("/previa")) return { memoria: previa };
    const body = req.postDataJSON();
    const id = body.id || (req.method() === "PUT" ? Number(url.pathname.split("/").at(-1)) : ++ultimoCalculo);
    const anterior = calculos.get(id);
    if (conflito || (anterior && anterior.revisao !== body.revisao)) return null;
    const form = body.rascunho?.dados || body;
    const c = cases.find(c => c.cnj === form.numero_processo);
    const revisao = body.revisao + 1;
    const titulo = form.titulo || "Cálculo em Preenchimento";
    calculos.set(id, { ...form, id, titulo, revisao, fluxo: form.respostas_assistente.fluxo,
        processo: c ? { id: c.key, numero: c.cnj } : null, rascunho: body.rascunho || null,
        data_calculo: form.respostas_assistente.respostas.data_calculo, total_cents: body.rascunho ? null : previa.total_devido_cents });
    return { id, revisao, titulo };
}
function resource(url, request, empty, identities) {
    const route = url.pathname.slice(path.length);
    const f = request.method() === "POST" ? request.postDataJSON() : Object.fromEntries(url.searchParams);
    const [, id, action, task] = route.split("/");
    if (route === "/resumo") return summary;
    if (route === "/carteira") return portfolio(f);
    if (route === "/calculos") {
        const todos = [...calculos.values()].filter(c => (!f.processo || c.processo?.id === +f.processo) &&
            (!f.q || normal(c.titulo + (c.numero_processo || "")).includes(normal(f.q))));
        const vinculados = todos.filter(c => c.processo), rascunhos = todos.filter(c => c.rascunho);
        const lista = f.situacao === "processo" ? vinculados : f.situacao === "rascunho" ? rascunhos : todos;
        const pagina = pageOf(lista, { pagina: f.pagina });
        return { ...pagina, rows: pagina.rows.map(c => ({ ...c, numero: c.numero_processo,
            rascunho: !!c.rascunho, valores: 1, atualizado: data.today + "T12:00:00Z" })),
            contagens: { todos: todos.length, processo: vinculados.length, rascunho: rascunhos.length } };
    }
    if (route === "/calculos/novo") return detalheCalculo(f.fluxo, f.processo);
    if (route.startsWith("/calculos/")) {
        const salvo = calculos.get(Number(action));
        if (salvo) return detalheCalculo(salvo.fluxo, salvo.processo?.id, salvo);
    }
    if (route === "/agenda") return agenda(f);
    if (route === "/filtros")
        return { origin: ids.map(String), sources: data.sources, court: ["TJSP", "TJPR"], client: ["Cliente 1"] };
    if (route === "/fontes") {
        const sources = empty ? [] : identities && f.tipo !== "oab" ? [
            { key: -1, name: "Horizonte da Serra", type: "CNPJ", docSuffix: "01DE-35", on: true },
            { key: -2, name: "Nome não informado", type: "CPF", docSuffix: "236-48", on: true },
        ] : data.sources.filter((s) => (s.type === "OAB") === (f.tipo === "oab"));
        return {
            groups: { oab: empty ? 0 : 3, people: empty ? 0 : 3 }, pages: 1, total: sources.length,
            counts: f.tipo === "oab" ? { active: 2, paused: 1 } : { active: 1, paused: 1, ended: 1 },
            sources: sources.map((s) => ({ ...s, total: cases.filter((c) => c.origins.includes(s.key)).length })),
        };
    }
    if (route === "/atos") {
        const list = items.filter((e) => !f.processo || e.process === +f.processo);
        if (f.ato) return { ...list.find((e) => e.ref === f.ato), body: "Inteiro teor do ato sintético" };
        const { rows, ...page } = pageOf(list, { ...f, tamanho: 100 });
        return { ...page, items: rows, ...context(cases.filter((c) => rows.some((e) => e.process === c.key))) };
    }
    if (action === "gaveta") {
        const c = cases.find((c) => c.key === +id), cnj = c.cnj.replace(/\D/g, "");
        return { item: { id: cnj, cnj, numero: c.cnj, fonte: "tjsp", tribunal: c.court, lado: "re", detalhado: true, classe: "EXECUÇÃO FISCAL", assunto: "Dívida Ativa",
            vara: "2ª Vara Cível", juiz: null, contra: "BANCO MODELO SA", contrapartes: ["BANCO MODELO SA"], partes: null, valor: 12500, distribuido_em: "2024-02-10", ato_em: data.today,
            ato: "Expedida intimação eletrônica", ativo: true, url: null, carteira: { id: +id, monitorado: true, lido: true } },
            acompanhamento: { prazo: { titulo: "Responder Intimação", data: new Date(Date.now() + 5 * 86400000).toISOString().slice(0, 10), hora: "14:30" },
                responsavel: "Marina Modelo", anotacao: "Cliente pediu acordo até R$ 9.000,00", novidades: 2 } };
    }
    if (action === "detalhes") {
        const ns = pageOf(data.notes.filter((n) => n.process === +id && (!f.ato || n.ref === f.ato)).reverse(), { pagina: f.notas });
        return { event: f.ato ? { ...items.find((e) => e.ref === f.ato), body: "Inteiro teor do ato sintético" } : null, ...context(cases.filter((c) => c.key === +id)), notes: ns.rows,
            notePages: ns.pages, noteTotal: ns.total, calculoTotal: [...calculos.values()].filter(c => c.processo?.id === +id).length, taskPages: 1, tasks: data.tasks.filter((t) => t.process === +id) };
    }
    if (action === "anotacoes" && request.method() === "DELETE") {
        data.notes = data.notes.filter((n) => n.id !== +task || n.process !== +id);
        return {};
    }
    if (action === "anotacoes" && request.method() === "POST") {
        const note = { process: +id, id: data.notes.length + 1, text: f.texto, date: data.today, pinned: f.fixada };
        data.notes.push(note);
        return { id: note.id, date: note.date };
    }
    if (action === "marcas") return { ok: true };
    if (action === "compromissos" && task)
        return { ...data.tasks.find((t) => t.id === +task), details: "Observações privadas do compromisso" };
}

export { path, cases, data, summary, resource, people, unlinked, escritaCalculo, resetarCalculos };
