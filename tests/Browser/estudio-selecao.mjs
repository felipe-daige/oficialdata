import { componentes } from "./estudio-componentes.mjs";
import { chromium } from "./Admin/playwright.mjs";
import { readFileSync } from "node:fs";
import assert from "node:assert/strict";

const template = componentes(readFileSync("resources/views/autenticado/investigacao/estudio.blade.php", "utf8"))
    .match(/<template id="catalogTemplate">[\s\S]*?<\/template>/)[0]
    .replace(/<link[^>]+>/, "<style>" + readFileSync("public/css/estudio-catalogo.css", "utf8") + "</style>");
const browser = await chromium.launch({ executablePath: process.env.CHROMIUM_PATH });
try {
    for (const width of [320, 390, 1366, 1920]) {
        const page = await browser.newPage({ viewport: { width, height: width === 1920 ? 1080 : 740 } });
        await page.setContent(template + '<div id="workspace"></div>');
        await page.addStyleTag({ path: "public/css/estudio.css" });

        await page.addScriptTag({ path: "public/js/ficha-mascaras.js" });
        await page.addScriptTag({ path: "public/js/estudio-paginacao.js" });
        await page.addScriptTag({ path: "public/js/estudio-catalogo.js" });
        await page.evaluate(() => {
            const shadow = document.querySelector("#workspace").attachShadow({ mode: "open" });
            shadow.append(document.querySelector("#catalogTemplate").content.cloneNode(true));
            const itens = ["cadastro_quod", "pesquisa_previa_bens", "participacao_societaria",
                "protestos", "tjsp_esaj_primeiro_grau", "cndt"].map(chave => ({
                chave, nome: chave, grupo: "Teste", estado: "disponivel", marca: { nome: "Teste" },
                valor: 2, tipos: ["PF", "PJ"], pf: [], requisitos: [],
            }));
            const pessoas = Array.from({ length: 5 }, (_, i) => ({
                id: i + 1, nome: "Ficha " + i, documento: "5299822472" + i, historico: [],
            }));
            window.estudioCatalogo({ shadow, data: { itens }, fichas: { pessoas } });
        });
        if (width > 920) {
            assert.equal(await page.locator("#people .record").count(), 4);
            assert.ok(await page.locator("#people").evaluate(el => el.scrollHeight <= el.clientHeight));
            const bottom = async selector => page.locator(selector).evaluate(el => el.getBoundingClientRect().bottom);
            const gap = page.viewportSize().height - await bottom(".order");
            assert.ok(gap >= 12 && gap <= 28, String(gap));
            assert.ok(Math.abs(await bottom(".order") - await bottom("#more")) < 1);
            assert.ok(Math.abs(await bottom("#list") - await bottom(".svc:last-child")) < 2);
        }
        const row = page.locator('[data-a="s:4"]');
        await row.evaluate(el => el.scrollIntoView({ block: "center" }));
        const original = await row.elementHandle();
        const position = await row.boundingBox();
        const scroll = await page.evaluate(() => window.scrollY);
        for (const selected of [true, false]) {
            await row.click();
            assert.equal(await original.evaluate(el => el.isConnected && el.getRootNode().activeElement === el), true);
            assert.equal(await row.getAttribute("aria-pressed"), String(selected));
            assert.equal(await page.evaluate(() => window.scrollY), scroll);
            assert.deepEqual(await row.boundingBox(), position);
            assert.match(await page.locator("#cart").textContent(), selected ? /2,00/ : /0,00/);
        }
        await page.close();
    }
} finally {
    await browser.close();
}
