import { componentes } from "./estudio-componentes.mjs";
import { chromium } from "./Admin/playwright.mjs";
import { readFileSync } from "node:fs";
import assert from "node:assert/strict";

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
        { name: "sofia TEIXEIRA", doc: "00000023648", docSuffix: "236-48", type: "CPF", on: true, coverage: "TJSP · 1º grau" },
        { name: "SOFIA TEIXEIRA", doc: "00000024725", docSuffix: "247-25", type: "CPF", on: false, ended: true, coverage: "TJSP · 1º grau" },
        { name: 'EmpreendimentosImobiliariosDoValeDoParaiba <img src="erro">', type: "Nome", on: false, coverage: "TJPR · 2º grau" },
    ],
    folders: [{ id: 1, name: "Contratos", color: 2 }],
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
const template = componentes(readFileSync("resources/views/autenticado/processos/estudio.blade.php", "utf8"))
    .replace(/{{.*?}}/g, "test");
const html = template.replace(/{!!.*?!!}/, JSON.stringify(data));
const browser = await chromium.launch({ executablePath: process.env.CHROMIUM_PATH });
try {
    const errors = [];
    const page = await browser.newPage();
    page.setDefaultTimeout(6000);
    // A navegação aguarda também fontes e imagens locais interceptadas pelo Playwright.
    page.setDefaultNavigationTimeout(30000);
    page.on("pageerror", (err) => errors.push(err.message));
    await page.route("**/*", (route) => {
        const url = new URL(route.request().url());
        if (url.pathname === "/images/orgaos/ausente.png") return route.fulfill({ status: 404 });
        if (/^\/(css|js|binary_files|images)\//.test(url.pathname))
            return route.fulfill({ path: "public" + url.pathname });
        if (url.pathname === path) return route.fulfill({ contentType: "text/html", body: html });
        if (url.pathname === path + "/atos") {
            const rows = items.filter((e) => e.process === Number(url.searchParams.get("processo")));
            return route.fulfill({
                json: url.searchParams.has("ato") ? rows[0] : { items: rows, more: false },
            });
        }
        errors.push(url.pathname);
        return route.abort();
    });
    const click = (selector) => page.locator(selector).first().click();
    const avatars = (rows) => rows.evaluateAll((nodes) => nodes.map((node) => {
        const avatar = node.querySelector("[data-avatar]");
        if (!avatar) return null;
        const svg = avatar.querySelector("svg");
        return avatar.getAttribute("aria-hidden") === "true" && !avatar.textContent.trim()
            && svg?.getBoundingClientRect().width > 0 && svg.dataset.iconeFicha === avatar.dataset.avatar
            ? avatar.dataset.avatar : "ícone oculto ou incorreto";
    }));
    async function logo(selector) {
        const img = page.locator(selector + " img").first();
        await img.waitFor({ state: "visible" });
        await img.evaluate((el) => el.decode());
        assert.equal(await img.getAttribute("alt"), "");
        assert.equal(await img.evaluate((el) => el.closest(".institution").getAttribute("aria-hidden")), "true");
    }
    // A expansão temporária não desloca o conteúdo. A fixação persiste entre telas.
    await page.setViewportSize({ width: 1600, height: 900 });
    await page.goto("http://localhost" + path);
    const offset = () => page.locator("main").evaluate(el => el.getBoundingClientRect().left);
    assert.equal(await offset(), 248);
    await page.setViewportSize({ width: 1366, height: 768 });
    await page.waitForSelector("#railPin", { state: "hidden" });
    // O ponteiro pode nascer em (0, 0), já dentro do menu. A expansão depende de pointerenter.
    await page.mouse.move(700, 300);
    await page.hover("#brand");
    await page.waitForSelector("#railPin");
    const cotas = page.locator(".studioPlan .studioQuota");
    assert.ok(await cotas.filter({ hasText: "Consultas hoje" }).isVisible());
    assert.ok(await cotas.filter({ hasText: "Cartório sem taxa hoje" }).isVisible());
    assert.ok(await cotas.filter({ hasText: "Especiais no mês" }).isVisible());
    assert.equal(await offset(), 64);
    await click("#railPin");
    await page.mouse.move(700, 300);
    await page.reload();
    assert.equal(await offset(), 248);
    await page.setViewportSize({ width: 390, height: 844 });
    await page.waitForSelector("#rail", { state: "hidden" });
    assert.equal(await offset(), 0);
    await page.setViewportSize({ width: 1366, height: 768 });
    await page.waitForSelector("#railPin");
    assert.equal(await offset(), 248);
    await click("#railPin");
    await page.setViewportSize({ width: 1920, height: 1080 });
    await page.reload();
    assert.equal(await offset(), 64);
    await page.evaluate(() => localStorage.removeItem("od-estudio-menu-fixo"));
    for (const [width, height] of [
        [1366, 768],
        [1280, 620],
        [1024, 575],
        [1920, 1080],
        [390, 844],
        [360, 740],
    ]) {
        await page.setViewportSize({ width, height });
        for (const theme of ["light", "dark"]) {
            await page.goto("http://localhost" + path);
            if (
                (await page.evaluate(() => document.body.classList.contains("dark"))) !==
                (theme === "dark")
            ) {
                await click("#theme");
            }
            assert.equal(await page.locator("#rail #theme").count(), 0);
            assert.equal(await page.locator("#studioHeader #theme").isVisible(), true);
            await page.mouse.move(width - 1, height - 1);
            await page.evaluate(() => document.fonts.ready);
            async function fit(selector) {
                await page.locator(selector).first().waitFor({ state: "visible" });
                const problems = await page.evaluate(() => {
                    const checks = [
                        "#studioHeader",
                        "#studioHeading .studioTitle",
                        "#content",
                        ".workspaceContent",
                        ".briefing",
                        ".dailyList",
                        ".casePages",
                        ".sourceTabs",
                        ".sourceTable",
                        ".scheduleItems",
                        ".scheduleList",
                    ];
                    return checks.filter((s) => {
                        const el = document.querySelector(s);
                        if (!el || !el.clientHeight) return false;
                        return (
                            el.scrollWidth - el.clientWidth > 1 ||
                            (innerWidth > 820 && el.scrollHeight - el.clientHeight > 1)
                        );
                    });
                });
                assert.deepEqual(problems, [], [width, height, theme, selector].join(" "));
            }
            await fit(".overview");
            const alerts = page
                .getByRole("navigation", { name: "Processos", exact: true })
                .getByRole("link", { name: "OAB e Alertas" });
            assert.equal(await alerts.getAttribute("href"), "#alertas");
            assert.match(await alerts.innerText(), /alertas/i);
            const box = await alerts.boundingBox();
            assert.ok(box.height >= 44 && box.x + box.width <= width);
            if (width > 820) {
                const board = await page.locator(".sectionNav button:has-text('Quadro')").boundingBox();
                const gap = box.x - board.x - board.width;
                assert.ok(gap > 0 && gap <= 31, `Distância entre Quadro e OAB e Alertas: ${gap}px`);
            }
            assert.equal(await page.innerText("#studioHeading h1"), "Processos");
            assert.equal(await page.getAttribute("#studioHeading .studioHome", "href"), "/app/investigacao/estudio#inicio");
            assert.match(await page.textContent(".greeting p"), /movimentações não lidas/);
            if (process.env.ESTUDIO_CAPTURAS)
                await page.screenshot({ path: `${process.env.ESTUDIO_CAPTURAS}/processos-${width}-${theme}.png` });
            await click('#studioActions [aria-label="Buscar processos"]');
            await page.locator(".searchBox").waitFor();
            assert.equal(await page.innerText("#studioHeading h1"), "Buscar processos");
            assert.equal(await page.locator("#studioActions button").count(), 0);
            await click("#studioHeading .studioBack");
            await fit(".overview");
            await click(".sectionNav button:has-text('Processos')");
            await fit(".portfolio");
            await logo(".casePages .courtMark");
            assert.ok(await page.locator(".portfolioTools [aria-label='Favoritos'] svg").isVisible());
            assert.equal(await page.locator(".caseOrigins").first().locator("svg").count(), 2);
            assert.ok(await page.locator("#casePager [aria-label='Página anterior']").isDisabled());
            const before = await page.locator(".casePages .headlineBtn").first().textContent();
            await click("#casePager [aria-label='Próxima página']");
            assert.notEqual(await page.locator(".casePages .headlineBtn").first().textContent(), before);
            // Em notebooks estreitos a ação vai para o menu da linha.
            if (width > 820 && width <= 1250) {
                await click(".casePages button[title='Opções do Processo']");
                await click("#modal button:has-text('Ver no quadro investigativo')");
            } else {
                await click(".casePages button[title='Ver no quadro']");
            }
            await click("#drawer .fullTrail");
            await page.locator(".eventItem").first().waitFor();
            assert.ok(page.url().includes("#trilha/"));
            assert.equal(await page.innerText("#studioHeading .studioTitle"), "Trilha");
            assert.ok(await page.locator(".detailActions").isVisible());
            await click(".sectionNav button:has-text('Prazos')");
            await fit(".calendarGrid");
            assert.equal(await page.textContent("#studioHeading .studioBack span"), "Processos");
            assert.equal(await page.innerText("#studioHeading .studioTitle"), "Prazos");
            await click("#studioHeading .studioBack");
            await fit(".overview");
            await click(".sectionNav button:has-text('Prazos')");
            await fit(".calendarGrid");
            await click(".agendaTools button:has-text('Lista')");
            await fit(".scheduleList");
            // Rolar as abas até Prazos mantém o atalho no mesmo lugar no celular.
            assert.equal(await page.locator('#routes a[href="#alertas"]').count(), 0);
            if (width <= 820) assert.equal((await alerts.boundingBox()).x, box.x);
            await alerts.click();
            assert.ok(page.url().endsWith("#alertas"));
            assert.equal(await page.getAttribute('#appbar [aria-current="page"]', "href"), "#alertas");
            assert.equal(await page.locator("#routes a.selected").getAttribute("href"), "#processos");
            await fit(".sourcePage");
            await logo(".sourcePage .oabMark:visible");
            assert.equal(await page.locator('.sourcePage a[href="/app/processos/avisos"]').count(), 1);
            assert.equal(await page.locator('.sourcePage a[href="/app/oab"]').count(), 1);
            assert.deepEqual(await page.locator(".sourceTabs .num").allTextContents(), ["3", "3"]);
            assert.equal(await page.innerText(".sourceTools [role=status]"), "2 ativas · 1 pausada");
            const rows = page.locator(".sourceTable tbody tr");
            assert.equal(await rows.count(), 3);
            assert.deepEqual(await avatars(rows), ["PF", "PF", "PF"]);
            assert.equal(await rows.first().locator("button").innerText(), "105 processos");
            assert.equal(await rows.first().locator(".sourceCoverage").innerText(), "SP, MS");
            assert.equal(await rows.nth(1).locator(".sourceIdentity b").innerText(), "Rafael Martins de Oliveira");
            assert.equal(await rows.nth(1).locator("small").innerText(), "OAB/MS 27481");
            assert.match(await rows.last().innerText(), /Titular não informado/);
            assert.match(await rows.last().innerText(), /Sem processos/);
            assert.equal(await rows.last().locator("button").count(), 0);
            const people = page.locator('[data-focus="sources-people"]');
            await people.press("Enter");
            await fit(".sourcePage");
            assert.equal(await people.getAttribute("aria-pressed"), "true");
            assert.ok(await people.evaluate((el) => document.activeElement === el));
            assert.equal(await page.locator('.sourcePage a[href="/app/vigilancia"]').count(), 1);
            assert.equal(await page.innerText(".sourceTools [role=status]"), "1 ativa · 1 pausada · 1 encerrada");
            assert.match(await people.innerText(), /Pessoas e Empresas/);
            assert.equal(await page.textContent(".sourceTable thead th"), "Pessoa ou Empresa");
            assert.equal(await rows.first().locator(".sourceIdentity b").innerText(), "Sofia Teixeira");
            assert.equal(await rows.first().locator("small").innerText(), "CPF final 236-48");
            assert.deepEqual(await avatars(rows), ["PF", "PF", null]);
            assert.ok(await rows.last().locator(".sourceIdentity .square svg").isVisible());
            assert.equal(await page.locator(".sourceTable img").count(), 0);
            assert.doesNotMatch(await page.innerText(".sourceTable"), /00000023648/);
            await click(".sourceFooter summary");
            assert.match(await page.innerText(".sourceFooter details"), /Algumas ações podem não aparecer/);
            await click(".sourceFooter summary");
            await click('[data-focus="sources-oab"]');

            await page.goBack();
            await fit(".scheduleList");
            assert.equal(await alerts.getAttribute("aria-current"), null);
            await page.goForward();
            await fit(".sourcePage");
            await click(".sectionNav button:has-text('Quadro')");
            await logo("#world .node.processo .courtMark");
            const geometry = await page.locator("#world .node.processo").first().evaluate((node) =>
                [node.closest(".space"), document.querySelector("#viewport"), node.closest("#world"), node]
                    .map((part) => getComputedStyle(part).position),
            );
            assert.deepEqual(geometry, ["relative", "absolute", "absolute", "absolute"]);
            await click(".boardName");
            const mobile = width <= 820;
            async function fitsPicker() {
                const overflow = await page.evaluate(() => {
                    const modal = document.querySelector("#modal");
                    const broken = [
                        modal,
                        ...modal.querySelectorAll(
                            ".boardPanels,.boardChoice,.boardEntry,.boardFacts,.boardFoot,#boardHeading,#boardGroup,#boardGroups,.modalBody",
                        ),
                    ]
                        .filter((el) => el.clientWidth && el.scrollWidth > el.clientWidth + 1)
                        .map((el) => el.id || el.className);
                    if (modal.scrollHeight > modal.clientHeight + 1) broken.push("altura do modal");
                    return broken;
                });
                assert.deepEqual(overflow, [], [width, height, theme].join(" "));
            }
            await fitsPicker();
            const input = page.locator("#boardQuery");
            const choose = () => click(".boardChoice");
            await input.fill("luisa ferreira");
            assert.equal(await page.locator(".boardChoice").count(), 1);
            await choose();
            await fitsPicker();
            assert.match(await page.locator(".boardOpen").first().textContent(), /^Luísa Ferreira e Empreendimentos/);
            await logo(".boardRef .courtMark");
            const fields = await page.locator(".boardMeta > span").allTextContents();
            assert.deepEqual(fields.slice(0, 2), ["Procedimento Comum Cível", "1ª Vara Cível · Campinas"]);
            assert.match(fields[2], /R\$\s12.150,25/);
            assert.equal(await page.locator(".boardMeta svg").count(), 3);
            assert.match(await page.locator(".boardRef").textContent(), /TJSP · 2º grau/);
            await click(".boardToggle");
            await logo(".boardFacts .oabMark");
            assert.match(await page.locator(".boardFacts:visible").textContent(), /OAB SP 123456/);
            assert.match(await page.locator(".boardFacts:visible").textContent(), /Locação de imóvel/);
            await fitsPicker();
            if (mobile) await click(".boardReturn");
            await input.fill("sem-resultado-987654");
            await page.locator(".boardEmpty").waitFor();
            await click(".boardEmpty button");
            assert.equal(await input.inputValue(), "");
            await input.fill(cases[102].cnj.replace(/\D/g, ""));
            await choose();
            assert.equal(await page.locator(".boardOpen").count(), 1);
            await click(".boardOpen");
            assert.ok(page.url().endsWith("#quadro/" + cases[102].key));
            await logo("#drawer .head .courtMark");
            await click("#drawer [aria-label='Fechar trilha']");
            await click(".tools.top button:has-text('Lista')");
            await fitsPicker();
            await input.fill("Parte 102");
            assert.equal(await page.locator(".boardOpen").count(), 1);
            await click(".boardFoot .textBtn");
            assert.ok(page.url().endsWith("#trilha/" + cases[102].key));
            await page.locator(".eventItem").first().waitFor();
        }
    }
    // Cada total abre somente os processos daquela origem, inclusive a primeira OAB e partes homônimas.
    await page.setViewportSize({ width: 1366, height: 768 });
    await page.goto("http://localhost" + path + "#alertas");
    await page.locator('#appbar a[href="#alertas"][aria-current="page"]').waitFor();
    await page.locator(".sourcePage").waitFor();
    await click(".sourceTable tbody tr:first-child button");
    assert.equal(await page.innerText(".removeChip"), "OAB SP 123456");
    await click(".portfolioTools button:has-text('Filtros')");
    assert.equal(await page.inputValue("#modal select[name=origin]"), "0");
    await page.keyboard.press("Escape");
    await page.goBack();
    await click('[data-focus="sources-people"]');
    await click(".sourceTable tbody tr:first-child button");
    const matches = page.locator(".casePages article");
    assert.equal(await matches.count(), 1);
    assert.ok((await matches.innerText()).includes(cases[5].cnj));
    await click(".portfolioTools button:has-text('Filtros')");
    const origin = page.locator("#modal select[name=origin]");
    assert.match(await origin.locator("option:checked").innerText(), /final 236-48/);
    await origin.selectOption({ label: "CPF final 247-25 · Sofia Teixeira · TJSP · 1º grau" });
    await click("#modal .primary");
    assert.equal(await matches.count(), 1);
    assert.ok((await matches.innerText()).includes(cases[6].cnj));
    await page.goBack();
    await page.locator('[data-focus="sources-people"][aria-pressed="true"]').waitFor();
    await page.setViewportSize({ width: 320, height: 640 });
    await click(".sourceTable tbody tr:last-child button");
    assert.equal(await page.locator(".removeChip img").count(), 0);
    assert.match(await page.innerText(".removeChip"), /<img/);
    assert.ok(await page.locator("#content").evaluate((el) => el.scrollWidth <= el.clientWidth + 1));
    await page.getByRole("button", { name: /Remover filtro de origem/ }).click();
    assert.equal(await page.locator(".removeChip").count(), 0);

    // Seleção, paginação local, ausência de polos, escape de HTML e cópia sem usar o clipboard do host.
    await page.setViewportSize({ width: 1366, height: 768 });
    await page.goto("http://localhost" + path + "#quadro");
    await click(".boardName");
    await logo(".boardRef .symbolOnly");
    for (const text of ["Sem marca", "Imagem indisponível"]) {
        const badge = page.locator(".boardRef").filter({ hasText: text }).locator(".courtMark");
        await badge.locator("svg").waitFor({ state: "visible" });
        assert.equal(await badge.locator("img").count(), 0);
    }
    for (const [id, row] of [["boardGroups", ".boardChoice"], ["boardGroup", ".boardEntry"]]) {
        const pages = page.locator("#" + id + " od-paginacao select");
        const first = page.locator(row).first();
        const before = await first.textContent();
        await pages.selectOption("2");
        assert.notEqual(await first.textContent(), before);
        await pages.selectOption("1");
        assert.equal(await first.textContent(), before);
    }
    await page.evaluate(() =>
        Object.defineProperty(navigator, "clipboard", {
            value: { writeText: async (text) => (window.copiedNumber = text) },
        }),
    );
    await click(".boardCopy");
    await page.waitForFunction(() => window.copiedNumber);
    assert.equal(await page.evaluate(() => window.copiedNumber), cases[0].cnj);
    const input = page.locator("#boardQuery");
    await input.fill("polo sem nome");
    await page.locator(".boardEmpty").waitFor();
    await input.fill(cases.at(-1).cnj);
    assert.match(await page.locator(".boardEntry").textContent(), /Partes não informadas/);
    await input.fill("Luisa Ferreira");
    await click("#boardGo");
    assert.equal(await page.locator(".boardName span").textContent(), "Luísa Ferreira");
    assert.equal(await page.locator("#world .node.processo").count(), 1);
    await click(".boardName");
    await input.fill("parceiro especial");
    assert.equal(await page.locator("#boardGroups img").count(), 0);
    assert.match(await page.locator("#boardGroups b").textContent(), /<img/);
    await input.fill("");
    await page.keyboard.press("Escape");
    assert.equal(await page.locator("#modal").isVisible(), false);

    // O documento de um cliente não identifica o polo oposto nem resolve homônimos.
    const cpf = "00000023648", cnpj = "12ABC34501DE35";
    const client = (index, hub, doc) => ({ ...cases[index], client: hub.toUpperCase(), hub, doc });
    const identities = {
        ...data,
        cases: [
            client(0, "Horizonte da Serra", cnpj), client(1, "Sofia Teixeira", cpf),
            client(2, "Nome Ambíguo", cnpj), client(3, "Nome Ambíguo", cpf),
        ],
        sources: [
            { name: "Horizonte da Serra", type: "CNPJ", doc: cnpj, docSuffix: "01DE-35", on: true },
            { name: cpf, type: "CPF", doc: cpf, docSuffix: "236-48", on: true },
        ],
    };
    await page.route("**/studio?identidades", (route) =>
        route.fulfill({ contentType: "text/html", body: template.replace(/{!!.*?!!}/, JSON.stringify(identities)) }),
    );
    await page.setViewportSize({ width: 320, height: 640 });
    await page.goto("http://localhost" + path + "?identidades#alertas");
    await click('[data-focus="sources-people"]');
    assert.deepEqual(await avatars(page.locator(".sourceIdentity")), ["PJ", "PF"]);
    assert.match(await page.innerText(".sourceTable"), /Nome não informado/);
    assert.doesNotMatch(await page.innerHTML(".sourceTable"), /12ABC34501DE35|00000023648/);
    assert.ok(await page.locator(".sourceTable").evaluate(el => el.scrollWidth <= el.clientWidth + 1));
    await page.setViewportSize({ width: 1366, height: 768 });
    await click(".sectionNav button:has-text('Quadro')");
    await page.waitForSelector("#world .node.root");
    assert.deepEqual(await avatars(page.locator("#world .node.root")), ["PJ"]);
    await click(".boardName");
    const group = (name) => page.locator(".boardChoice").filter({ hasText: name });
    assert.deepEqual(await avatars(group("Horizonte da Serra")), ["PJ"]);
    assert.deepEqual(await avatars(group("Sofia Teixeira")), ["PF"]);
    assert.deepEqual(await avatars(group("Nome Ambíguo")), [null]);
    assert.deepEqual(await avatars(group("Luísa Ferreira")), [null]);
    await page.keyboard.press("Escape");
    await click(".sectionNav button:has-text('Prazos')");
    await click(".agendaTools button:has-text('Lista')");
    await click(".scheduleList .taskName");
    assert.deepEqual(await avatars(page.locator("#modal")), ["PF"]);
    await page.keyboard.press("Escape");

    // Sem acompanhamentos, a criação ganha destaque e o erro da API preserva a inscrição.
    await page.setViewportSize({ width: 320, height: 640 });
    const empty = { ...data, cases: [], sources: [], tasks: [], feed: { items: [], more: false }, latest: [] };
    await page.route("**/studio?vazio", (route) =>
        route.fulfill({ contentType: "text/html", body: template.replace(/{!!.*?!!}/, JSON.stringify(empty)) }),
    );
    await page.goto("http://localhost" + path + "?vazio#alertas");
    assert.equal(await page.innerText("#sourceList h2"), "Nenhuma OAB cadastrada");
    await click('[data-focus="sources-people"]');
    assert.equal(await page.innerText('.sourceActions a.primary[href="/app/vigilancia"]'), "Adicionar parte");
    await click('[data-focus="sources-oab"]');
    await click(".sourceActions button.primary");
    const bar = page.locator("#modal input[name=bar]");
    assert.ok(await bar.evaluate((el) => document.activeElement === el));
    await bar.fill("GO 47081A");
    await page.route("**/app/oab", (route) => {
        assert.equal(route.request().method(), "POST");
        assert.deepEqual(route.request().postDataJSON(), { oab: "GO 47081A" });
        return route.fulfill({ status: 422, json: { ok: false, erro: "Limite do plano atingido." } });
    });
    await click("#modal .primary");
    assert.equal(await page.innerText("#modal [role=alert]"), "Limite do plano atingido.");
    assert.equal(await bar.inputValue(), "GO 47081A");
    assert.ok(await page.locator("#modal .primary").isEnabled());
    assert.deepEqual(errors, []);
    console.log("Estúdio de Processos validado em seis tamanhos e nos dois temas.");
} finally {
    await browser.close();
}
