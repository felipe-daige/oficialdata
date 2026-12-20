import { chromium } from "./Admin/playwright.mjs";
import { readFileSync } from "node:fs";
import assert from "node:assert/strict";

// Dados sintéticos. O teste não depende de login, saldo ou conexão com tribunais.
const path = "/app/processos/studio";
const cases = Array.from({ length: 30 }, (_, i) => ({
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
const html = readFileSync("resources/views/autenticado/processos/estudio.blade.php", "utf8")
    .replace(
        "@include('autenticado.investigacao._sidebar-estudio')",
        readFileSync("resources/views/autenticado/investigacao/_sidebar-estudio.blade.php", "utf8"),
    )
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
        if (/^\/(css|js|binary_files)\//.test(url.pathname))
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
                if (width <= 820) await click("#menu");
                await click("#theme");
            }
            await page.mouse.move(width - 1, height - 1);
            await page.evaluate(() => document.fonts.ready);
            async function fit(selector) {
                await page.locator(selector).first().waitFor({ state: "visible" });
                const problems = await page.evaluate(() => {
                    const checks = [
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
            await click(".sectionNav button:has-text('Processos')");
            await fit(".portfolio");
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
            await click(".sectionNav button:has-text('Prazos')");
            await fit(".calendarGrid");
            await click(".agendaTools button:has-text('Lista')");
            await fit(".scheduleList");
        }
    }
    assert.deepEqual(errors, []);
    console.log("Estúdio de Processos validado em seis tamanhos e nos dois temas.");
} finally {
    await browser.close();
}
