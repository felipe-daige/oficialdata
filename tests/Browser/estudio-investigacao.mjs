import "./cenarios.mjs";
import { chromium } from "./Admin/playwright.mjs";
import { componentes, leituraMinima, paginaCasos } from "./estudio-componentes.mjs";
import { readFileSync } from "node:fs";
import assert from "node:assert/strict";

const html = componentes(readFileSync("resources/views/autenticado/investigacao/estudio.blade.php", "utf8"))
    .replace(/{{.*?}}/g, "test");
const base = "/app/investigacao/estudio";
const cases = Array.from({ length: 23 }, (_, i) => ({
    id: i + 1, nome: "Dossiê " + (i + 1), alvo_tipo: "nome", alvo_nome: "Pessoa " + (i + 1),
    updated_at: "2026-12-20", situacao: i === 22 ? "novidade" : "andamento",
}));
const p = { id: 1, documento: "52998224725", nome: "Pessoa 23" };
const summary = { id: 23, nome: "Dossiê 23", fichas: [p], layout: {}, revisao: 0, leitura: leituraMinima(p) };
const linked = {
    fichas: [p], pistas: [], pessoas: { root: p.id },
    rede: {
        raiz: "root",
        nos: [
            { id: "root", documento: p.documento, rotulo: p.nome, tipo_pessoa: "PF", estado: "raiz" },
            { id: "a", rotulo: "Imóvel", estado: "bem", nivel: 1 },
            { id: "b", rotulo: "Empresa", tipo_pessoa: "PJ", nivel: 2 },
        ],
        arestas: [
            { id: "ra", de: "root", para: "a", rotulo: "Dono", vinculo: "imovel" },
            { id: "ab", de: "a", para: "b", rotulo: "Sede", vinculo: "endereco" },
        ],
    },
};
const browser = await chromium.launch({ executablePath: process.env.CHROMIUM_PATH });
try {
    const page = await browser.newPage({ viewport: { width: 1440, height: 900 } });
    page.setDefaultTimeout(30000);
    const errors = [], scripts = [], calls = [], writes = [];
    const stalled = Promise.withResolvers(), stale = Promise.withResolvers(), links = Promise.withResolvers();
    page.on("pageerror", e => errors.push(e.message));
    let attempts = 0, boardLoads = 0;
    await page.route("**/*", async route => {
        const { pathname, searchParams: q } = new URL(route.request().url());
        if (pathname.startsWith("/js/")) scripts.push(pathname);
        if (pathname === "/js/estudio-quadro.js" && !boardLoads++)
            return route.fulfill({ status: 503, body: "" });
        if (/^\/(js|css|images|binary_files)\//.test(pathname)) return route.fulfill({ path: "public" + pathname });
        if (pathname === base) return route.fulfill({ contentType: "text/html", body: html });
        if (!pathname.startsWith(base + "/")) return route.abort();
        const path = pathname.slice(base.length);
        calls.push(path);
        if (path === "/lista") {
            const term = q.get("q");
            if (term === "Lenta") await stale.promise;
            return route.fulfill({ json: paginaCasos(cases, q) });
        }
        if (path === "/resumo/23") return route.fulfill({ json: summary });
        if (path === "/resumo/23/ligacoes") {
            if (!attempts++) {
                await links.promise;
                return route.fulfill({ status: 503, json: {} });
            }
            return route.fulfill({ json: linked });
        }
        if (path === "/caso/23") {
            if (route.request().method() === "PUT") {
                writes.push(route.request().postDataJSON());
                return route.fulfill({ json: { revisao: writes.length } });
            }
            return route.fulfill({ json: { ...summary, ...linked, historico: [] } });
        }
        if (path === "/catalogo/1") return route.fulfill({ json: [] });
        if (path === "/ficha/1") {
            await stalled.promise;
            return route.fulfill({ json: { p, origens: [], dados: { historico: [] } } });
        }
        return route.fulfill({ status: 404, json: {} });
    });
    await page.goto("http://localhost" + base + "#casos");
    await page.locator("tr[data-caso]").first().waitFor();
    assert.equal(await page.locator("tr[data-caso]").count(), 20);
    assert.equal(await page.innerText("[data-filtro=todos] span"), "23");
    assert.equal(await page.innerText("[data-filtro=novidade] span"), "1");
    await page.getByLabel("Página", { exact: true }).selectOption("2");
    await page.locator('tr[data-caso="23"] .casoMais').waitFor();
    assert.equal(await page.locator("tr[data-caso]").count(), 3);
    const sent = page.waitForRequest(r => r.url().includes("q=Lenta"));
    await page.fill("#caseSearch", "Lenta");
    await sent;
    assert.equal(await page.locator("tr[data-caso]").count(), 3);
    await page.fill("#caseSearch", "Pessoa 23");
    await page.waitForFunction(() => document.querySelectorAll("tr[data-caso]").length === 1);
    assert.equal(await page.innerText("[data-filtro=todos] span"), "1");
    stale.resolve();
    const filtrada = page.waitForResponse(r => r.url().includes("situacao=novidade"));
    await page.click("[data-filtro=novidade]");
    const params = new URL((await filtrada).url()).searchParams;
    assert.equal(params.get("page"), "1");
    assert.equal(params.get("q"), "Pessoa 23");
    assert.equal(params.get("ordem"), "acao");
    assert.equal(await page.getAttribute("[data-filtro=novidade]", "aria-pressed"), "true");
    // A linha abre o Quadro. Aqui o Resumo abre pelo endereço.
    await page.locator('#results:not([aria-busy]) tr[data-caso="23"]').waitFor();
    await page.evaluate(() => { location.hash = "#resumo/23"; });
    await page.locator("#caseLinks[aria-busy]").waitFor();
    assert.ok(await page.locator("[data-act=task]").isEnabled());
    assert.ok(!scripts.some(path => /estudio-(quadro|perfil|catalogo|exemplos)\.js/.test(path)));
    assert.ok(!calls.includes("/caso/23"));
    await page.click("[data-act=note]");
    await page.fill("#memo", "Texto durante a sincronização");
    links.resolve();
    const retry = page.locator('#caseLinks [data-act="retryLinks"]');
    await retry.waitFor();
    assert.equal(await page.inputValue("#memo"), "Texto durante a sincronização");
    await page.keyboard.press("Escape");
    await retry.click();
    await page.getByText("Nenhuma pista até agora", { exact: false }).waitFor();
    await page.click('.rsmAbas a[href="#caso/23"]');
    await page.click("[data-retry]");
    await page.locator(".qPerson.root").waitFor();
    assert.equal(boardLoads, 2);
    await page.click(".qPerson.root");
    // A ficha ainda está bloqueada. Um cartão do grafo deve abrir sem ela.
    await page.click('[data-topic="imoveis"] .qOpen');
    await page.locator('[data-item="a"]').waitFor();
    await page.click(".qPerson.root");
    await page.locator("#sheet [role=status]").waitFor();
    assert.equal(calls.filter(path => path === "/ficha/1").length, 1);
    stalled.resolve();
    // O quadro só monta os assuntos da pessoa após receber a ficha.
    await page.locator("#sheet:not([aria-busy]) .qPersonTopics").waitFor();
    assert.equal(await page.locator("#sheet p[role=status]").count(), 0);
    await page.evaluate(() => {
        const paths = [...document.querySelectorAll("#world > svg > path")];
        if (paths.length !== 2) throw Error("O imóvel deve ligar a pessoa à empresa.");
        window.previous = paths.map(el => ({ el, d: el.getAttribute("d") }));
    });
    const rect = await page.locator(".qPerson.root").boundingBox();
    await page.mouse.move(rect.x + 30, rect.y + 32);
    await page.mouse.down();
    await page.mouse.move(rect.x + 100, rect.y + 64, { steps: 5 });
    const saved = page.waitForResponse((r) => r.url().endsWith("/caso/23") && r.request().method() === "PUT");
    await page.mouse.up();
    await saved;
    await page.waitForFunction(() => window.previous[0].el.getAttribute("d") !== window.previous[0].d);
    assert.ok(await page.evaluate(() => window.previous.every(({ el }) => el.isConnected)
        && window.previous[1].el.getAttribute("d") === window.previous[1].d));
    assert.ok(writes.at(-1).layout.posicoes.root);
    await page.goBack();
    await page.locator("#rsmTitulo").waitFor();
    assert.equal(calls.filter(path => path === "/resumo/23").length, 2);
    assert.deepEqual(errors, []);
    console.log("Casos e quadro · paginação, busca, resposta tardia, falha local, leitura única, arraste e retorno OK");
} finally {
    await browser.close();
}
