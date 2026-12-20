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
cases[0].degree = 2;
cases[0].subject = "Locação de imóvel";
cases[0].value = 12150.25;
cases[0].type = "[CÍVEL] PROCEDIMENTO COMUM CÍVEL (1234)";
cases[0].shortType = "Procedimento Comum Cível";
cases[0].shortUnit = "1ª Vara Cível · Campinas";
cases[0].parties = {
    ativo: [cases[0].a, "Luísa Ferreira"],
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
    sources: [{ name: "SP 123456", owner: "Advogada", type: "OAB", on: true }],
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
const html = componentes(readFileSync("resources/views/autenticado/processos/estudio.blade.php", "utf8"))
    .replace(/{{.*?}}/g, "test")
    .replace(/{!!.*?!!}/, JSON.stringify(data));
const browser = await chromium.launch({ executablePath: process.env.CHROMIUM_PATH });
try {
    const errors = [];
    const page = await browser.newPage();
    page.setDefaultTimeout(6000);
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
                .getByRole("link", { name: "OAB e alertas" });
            assert.equal(await alerts.getAttribute("href"), "#alertas");
            assert.match(await alerts.innerText(), /alertas/i);
            const box = await alerts.boundingBox();
            assert.ok(box.height >= 44 && box.x + box.width <= width);
            if (width > 820) {
                const board = await page.locator(".sectionNav button:has-text('Quadro')").boundingBox();
                const gap = box.x - board.x - board.width;
                assert.ok(gap > 0 && gap <= 31, `Distância entre Quadro e OAB e alertas: ${gap}px`);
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
                await click(".casePages button[title='Opções do processo']");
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
            await logo(".sourcePage .oabMark");

            await page.goBack();
            await fit(".scheduleList");
            assert.equal(await alerts.getAttribute("aria-current"), null);
            await page.goForward();
            await fit(".sourcePage");
            await click(".sectionNav button:has-text('Quadro')");
            await logo("#world .node.processo .courtMark");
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
    // Seleção, paginação local, ausência de polos, escape de HTML e cópia sem usar o clipboard do host.
    await page.setViewportSize({ width: 1366, height: 768 });
    await page.goto("http://localhost" + path + "#alertas");
    await page.locator('#appbar a[href="#alertas"][aria-current="page"]').waitFor();
    await page.locator(".sourcePage").waitFor();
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
    assert.deepEqual(errors, []);
    console.log("Estúdio de Processos validado em seis tamanhos e nos dois temas.");
} finally {
    await browser.close();
}
