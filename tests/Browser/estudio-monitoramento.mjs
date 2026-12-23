import assert from "node:assert/strict";
import { spawn } from "node:child_process";
import { createInterface } from "node:readline";
import { chromium } from "./Admin/playwright.mjs";
import { caminhoPublico, evidencias } from "../Frontend/support/caminhos.mjs";
import { conferirCor, conferirGaveta, escaparGaveta } from "./estudio-componentes.mjs";

// O Laravel da worktree recebe os cliques. A fixture recusa qualquer outra rota.
const servidor = spawn("scripts/agente/container", [
    "env", "LOG_CHANNEL=stderr", "LOG_LEVEL=error", "APP_URL=http://localhost",
    "php", "tests/Browser/estudio-monitoramento.php",
], { stdio: ["pipe", "pipe", "inherit"] });
const fim = new Promise(resolve => servidor.once("close", resolve));
const linhas = createInterface({ input: servidor.stdout })[Symbol.asyncIterator]();
const pasta = evidencias("monitoramento");
const url = "http://localhost/app/monitoramento?estudio=1";
async function enviar(metodo, destino = "", dados = {}) {
    servidor.stdin.write(JSON.stringify([metodo, destino, dados]) + "\n");
    const { value } = await linhas.next();
    assert.ok(value, "O Laravel terminou sem responder a " + destino);
    return JSON.parse(value);
}

async function testar(browser, width, tema) {
    await enviar("reiniciar");
    const celular = width === 390;
    const height = celular ? 844 : 900;
    const page = await browser.newPage({ viewport: { width, height }, hasTouch: celular, reducedMotion: "reduce" });
    page.setDefaultTimeout(20000);
    if (tema === "escuro") await page.addInitScript(() => localStorage.setItem("od-estudio-tema", "dark"));
    const erros = [];
    const liberarFalha = Promise.withResolvers();
    let falharVisto = true;
    page.on("pageerror", erro => erros.push(erro.message));
    await page.route("**/*", async route => {
        const req = route.request();
        const { pathname, search } = new URL(req.url());
        if (/^\/(css|js|images|binary_files)\//.test(pathname)) {
            return route.fulfill({ path: caminhoPublico(pathname) });
        }
        if (!pathname.startsWith("/app/monitoramento")) return route.abort();
        if (falharVisto && pathname.includes("/visto/")) {
            falharVisto = false;
            await liberarFalha.promise;
            return route.fulfill({ status: 503, json: { message: "Tente novamente." } });
        }
        let dados = {};
        if (req.method() === "POST") {
            const form = await new Response(req.postDataBuffer(), {
                headers: { "Content-Type": req.headers()["content-type"] },
            }).formData();
            assert.ok(form.get("_token"));
            dados = Object.fromEntries(form);
        }
        const { status, body } = await enviar(req.method(), pathname + search, dados);
        if (status !== 200) erros.push([pathname, status, body.slice(0, 200)]);
        return route.fulfill({
            status, contentType: req.method() === "GET" ? "text/html; charset=UTF-8" : "application/json",
            body: body.replaceAll("https://oficialdata.com.br", "http://localhost"),
        });
    });
    async function print(nome) {
        await page.evaluate(() => document.fonts.ready);
        const overflow = await page.evaluate(() => document.documentElement.scrollWidth - innerWidth);
        assert.ok(overflow <= 1, nome + " excedeu " + overflow + " px");
        await page.screenshot({ path: pasta + "/" + nome + "-" + tema + "-" + width + ".png", animations: "disabled" });
    }
    async function recarregar(botao) {
        await Promise.all([page.waitForEvent("load"), botao.click()]);
        await page.locator("#list").waitFor();
    }
    await page.goto(url);
    await page.locator("#avisos .monAviso").first().waitFor();
    assert.deepEqual(erros, []);
    const linhas = page.locator("#list .entry:visible");
    const ana = page.locator(".entry").filter({ hasText: "Ana Lúcia" });
    const chips = page.locator("#chips");
    const cards = page.locator(".monAviso");
    const protesto = cards.filter({ hasText: "Protesto Novo" });
    assert.equal(await cards.count(), 2);
    assert.equal(await linhas.count(), 3);
    assert.match(await protesto.innerText(), /18\/12\/2026/);
    assert.match(await protesto.innerText(), /4\.380,00/);
    assert.equal(await page.locator("body.dark").count(), Number(tema === "escuro"));
    assert.deepEqual(await page.locator(".monResumo strong, .monAviso dd, .monChamada h3, #chips button").evaluateAll(els =>
        els.filter(el => el.scrollWidth > el.clientWidth + 1).map(el => el.innerText)), []);
    await print("pagina");
    if (celular) {
        await page.evaluate(() => window.scrollTo(0, document.querySelector("#bar").getBoundingClientRect().top - 68));
        await print("lista");
        await page.evaluate(() => window.scrollTo(0, 0));
    }
    const alturas = await page.locator(".monResumo > *").evaluateAll(lista => lista.map(el => el.offsetHeight));
    assert.ok(Math.max(...alturas) <= 92 && new Set(alturas).size === 1);
    assert.equal(await page.locator(".monIcones").first().isVisible(), !celular);
    assert.equal(await ana.locator(".monDado small").first().isVisible(), celular);
    assert.equal(await page.locator("#add").innerText(), "Acompanhar Pessoa ou Empresa");
    if (celular) {
        const botao = await page.locator("#add").boundingBox();
        assert.ok(botao.y + botao.height > height - 36);
        assert.ok(await chips.evaluate(el => el.scrollWidth <= el.clientWidth + 1));
        assert.ok(await page.locator("#studioHeading .studioHome").isHidden());
    }
    await page.click("#theme");
    assert.equal(await page.locator("body.dark").count(), Number(tema === "claro"));
    await page.click("#theme");
    await chips.getByText("Com Aviso").click();
    assert.equal(await linhas.count(), 2);
    await chips.getByText("Pausados").click();
    assert.equal(await linhas.count(), 1);
    assert.match(await linhas.innerText(), /Sem Custo/);
    assert.match(await linhas.innerText(), /Nenhuma/);
    await page.click("#clearFilters");
    for (const [busca, nome] of [["ana lucia", "Ana Lúcia"], ["52998224725", "Ana Lúcia"],
        ["11.222.333/0001-81", "Horizonte"], ["00000000e08g12", "Estrela"]]) {
        await page.fill("#q", busca);
        assert.equal(await linhas.count(), 1, busca);
        assert.ok((await linhas.innerText()).includes(nome), busca);
    }
    await page.fill("#q", "inexistente");
    assert.ok(await page.locator(".empty").isVisible());
    await page.click("#clearFilters");
    const alterar = page.locator('[data-open="mon-limite"]');
    if (!celular) {
        await alterar.hover();
        await conferirCor(alterar, "var(--blue)", "borderTopColor");
    }
    await page.keyboard.press("Tab");
    await alterar.focus();
    assert.ok(await alterar.evaluate(el => el.matches(":focus-visible") && getComputedStyle(el).outlineStyle !== "none"));
    await alterar.press("Enter");
    const limite = await conferirGaveta(page, "Alterar Limite", "Salvar Limite");
    await print("limite");
    await limite.locator("input[name=limite]").fill("-3");
    await limite.getByText("Salvar Limite").click();
    assert.ok(await limite.getByRole("alert").isVisible());
    await limite.locator("input[name=limite]").fill("120,50");
    await recarregar(limite.getByText("Salvar Limite"));
    assert.ok((await alterar.innerText()).includes("120,50"));
    const ver = protesto.locator("[data-open]");
    await ver.click();
    await conferirGaveta(page, "Ana Lúcia Ribeiro");
    await escaparGaveta(page, ver);
    const marcar = protesto.locator("[data-visto]");
    try {
        await marcar.click();
        assert.ok(await marcar.isDisabled());
    } finally {
        liberarFalha.resolve();
    }
    await protesto.getByText("Tente novamente.").waitFor();
    assert.ok(await marcar.isEnabled());
    assert.equal(await cards.count(), 2);
    await protesto.locator("[data-visto]").click();
    await protesto.waitFor({ state: "detached" });
    assert.ok((await ana.locator(".tag").innerText()).includes("Ativo"));
    assert.match(await chips.locator("[data-filter=alerta]").innerText(), /1/);
    await cards.locator("[data-visto]").click();
    await page.locator(".monVazio").waitFor();
    await page.reload();
    assert.equal(await cards.count(), 0);
    assert.match(await page.locator(".monVazio").innerText(), /Próxima Verificação em/);
    assert.match(await chips.locator("[data-filter=alerta]").innerText(), /0/);
    await page.evaluate(() => window.scrollTo(0, 0));
    await print("sem-aviso");
    assert.deepEqual(erros, []);
    await page.close();
    console.log("Monitoramento", width, tema, "OK");
}

let browser;
try {
    assert.equal((await linhas.next()).value, "pronto");
    browser = await chromium.launch({ executablePath: process.env.CHROMIUM_PATH });
    for (const width of [1440, 390]) {
        for (const tema of ["claro", "escuro"]) await testar(browser, width, tema);
    }
    console.log(pasta);
} finally {
    servidor.stdin.end();
    await browser?.close();
    assert.equal(await fim, 0);
}
