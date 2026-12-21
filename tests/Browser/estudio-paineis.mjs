import assert from "node:assert/strict";
import { chromium } from "./Admin/playwright.mjs";
import { componentes } from "./estudio-componentes.mjs";

// Controles sintéticos. EstudioPaineisTest confere os dados e os templates reais do Laravel.
const html = componentes(`<!doctype html>
<meta charset="utf-8">
<body data-painel="Monitoramento">
<x-estudio.sidebar /><x-estudio.header />
<div id="bar">
    <input type="search" id="q"><button data-filter="todos" aria-pressed="true">Todos</button>
    <button id="clearFilters" hidden>Limpar</button><span id="matches"></span>
</div>
<div class="entry"><button data-open="assinatura">São Paulo</button></div>
<div class="empty" hidden>Sem resultados</div>
<dialog id="assinatura"><template data-monitoramento>
    <button data-close>Fechar</button>
    <form data-update action="/frequencia">
        <select name="dias">
            <option value="30" data-cost="Mensal" selected>30 dias</option>
            <option value="7" data-cost="Semanal">7 dias</option>
        </select>
        <output></output><button>Salvar</button>
    </form>
    <div role="alert"></div>
</template></dialog>
<script src="/js/estudio-titulos.js"></script>
<script src="/js/estudio-identidade.js"></script>
<script src="/js/estudio-navegacao.js"></script>
<script src="/js/estudio-paineis.js"></script>`);

const browser = await chromium.launch({ executablePath: process.env.CHROMIUM_PATH });
try {
    const page = await browser.newPage();
    const errors = [];
    let changes = 0;
    const release = Promise.withResolvers();
    page.on("pageerror", (error) => errors.push(error.message));
    await page.route("**/*", async (route) => {
        const request = route.request(), { pathname } = new URL(request.url());
        if (pathname === "/painel") return route.fulfill({ contentType: "text/html", body: html });
        if (pathname === "/frequencia" && request.method() === "POST") {
            changes++;
            await release.promise;
            return route.fulfill({ status: 422, json: { message: "Tente novamente." } });
        }
        if (/^\/(js|binary_files)\//.test(pathname)) return route.fulfill({ path: "public" + pathname });
        return route.abort();
    });
    await page.goto("http://localhost/painel");
    assert.equal(await page.locator("#routes [aria-current=page]").getAttribute("title"), "Monitoramento");
    assert.equal(await page.locator("#assinatura form").count(), 0);
    await page.fill("#q", "outro");
    assert.equal(await page.locator(".entry").isVisible(), false);
    await page.fill("#q", "sao");
    await page.click("[data-open]");
    const dialog = page.locator("#assinatura");
    const save = dialog.locator("form button");
    assert.ok(await save.isDisabled());
    await dialog.locator("select").selectOption("7");
    assert.equal(await dialog.locator("output").textContent(), "Semanal");
    // O servidor permanece bloqueado até a segunda tentativa, inclusive em hosts lentos.
    const sent = page.waitForRequest((request) => request.method() === "POST");
    try {
        await save.click();
        await sent;
        assert.ok(await save.isDisabled());
        await dialog.locator("form").evaluate((form) => form.requestSubmit());
        assert.equal(await dialog.getAttribute("aria-busy"), "true");
    } finally {
        release.resolve();
    }
    await dialog.getByText("Tente novamente.").waitFor();
    assert.equal(changes, 1);
    assert.ok(await save.isEnabled());
    await dialog.locator("[data-close]").click();
    await page.waitForFunction(() => document.querySelector("#assinatura select").value === "30");
    await page.click("[data-open]");
    assert.equal(await dialog.locator("select").inputValue(), "30");
    assert.ok(await save.isDisabled());
    assert.deepEqual(errors, []);
    console.log("Monitoramento · filtro, abertura sob demanda, envio único e recuperação OK");
} finally {
    await browser.close();
}
