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
        await page.route("http://localhost/images/**", route => route.fulfill({ path: "public" + new URL(route.request().url()).pathname }));
        await page.setContent('<base href="http://localhost/">' + componentes("<x-estudio.header />") + template + '<div id="workspace"></div>');
        await page.addStyleTag({ path: "public/css/estudio.css" });
        await page.addStyleTag({ path: "public/css/estudio-navegacao.css" });

        await page.addScriptTag({ path: "public/js/ficha-mascaras.js" });
        await page.addScriptTag({ path: "public/js/estudio-paginacao.js" });
        await page.addScriptTag({ path: "public/js/consulta-cota.js" });
        await page.addScriptTag({ path: "public/js/estudio-catalogo.js" });
        await page.evaluate(() => {
            const shadow = document.querySelector("#workspace").attachShadow({ mode: "open" });
            shadow.append(document.querySelector("#catalogTemplate").content.cloneNode(true));
            const itens = ["cadastro_quod", "pesquisa_previa_bens", "participacao_societaria",
                "protestos", "tjsp_esaj_primeiro_grau", "cndt"].map(chave => ({
                chave, nome: chave, grupo: "Teste", estado: "disponivel", marca: { nome: "Teste" },
                valor: 2, tipos: ["PF", "PJ"], pf: [], requisitos: [],
            }));
            const outros = ["Zona eleitoral", "Bens", "Água", ...Array.from({ length: 20 }, (_, i) => "Fonte " + (20 - i))];
            outros.forEach((nome, i) => itens.push({
                ...itens[0], nome, chave: "extra_" + i, grupo: "Extras", valor: i === 1 ? 0 : 2,
            }));
            itens[0].cota = { eixo: "especiais", usado: 27, limite: 150, restante: 123, rotulo: "27/150 especiais usadas no mês" };
            itens[1].cota = { eixo: "cartorio", cartorio: true, restante: 5, rotulo: "3/8 atos usados hoje · só emolumentos" };
            itens[5].cota = { eixo: "consultas", diaria: true, restante: 1, rotulo: "174/175 usadas hoje" };
            const pessoas = Array.from({ length: 12 }, (_, i) => ({
                id: i + 1, nome: "Ficha " + i, documento: String(52998224720 + i), historico: [],
            }));
            window.estudioCatalogo({ shadow, data: { itens }, fichas: { pessoas } });
        });
        const list = page.locator("#list");
        const names = list.locator(".service .name b");
        const titles = await names.allTextContents();
        assert.equal(titles.length, 29);
        assert.equal(new Set(titles).size, titles.length);
        assert.deepEqual(titles.slice(5, 10), ["Certidão trabalhista", "Água", "Bens", "Fonte 1", "Fonte 2"]);
        assert.equal(titles.at(-1), "Zona eleitoral");
        assert.equal(await page.getByText("Ver todas as consultas").count(), 0);
        const quota = list.locator('[data-a="s:5"]');
        assert.match(await quota.innerText(), /174\/175 usadas hoje/);
        await quota.click();
        assert.match(await page.locator("#cart").textContent(), /Na cota/);
        if (width > 920) {
            const people = page.locator("#people .person");
            await people.nth(0).click();
            await people.nth(1).click();
            assert.match(await page.locator("#bottom").innerText(), /2,00/);
            assert.match(await page.locator("#bottom").innerText(), /1 unidade do plano/);
            await people.nth(1).click();
            await people.nth(0).click();
        }
        await quota.click();
        const registry = list.locator('[data-a="s:1"]');
        await registry.click();
        assert.match(await page.locator("#cart").textContent(), /Emolumentos/);
        await registry.click();
        await list.evaluate(el => { el.scrollTop = 0; });
        await page.evaluate(() => window.scrollTo(0, 0));
        for (const theme of ["dark", "light"]) {
            await page.locator(".surface").evaluate((el, theme) => el.classList.toggle("dark", theme === "dark"), theme);
            assert.ok(await list.locator(".planUsage").evaluateAll(items =>
                items.every(el => el.scrollWidth <= el.clientWidth + 1 && el.getBoundingClientRect().right <= innerWidth + 1)));
            if (process.env.ESTUDIO_CAPTURAS) {
                await page.mouse.move(1, 1);
                await page.screenshot({ animations: "disabled", path: `${process.env.ESTUDIO_CAPTURAS}/cotas-${width}-${theme}.png` });
            }
        }
        if (width > 920) {
            const people = page.locator("#people");
            assert.equal(await people.locator(".record").count(), 12);
            assert.ok(await people.evaluate(el => el.scrollHeight > el.clientHeight));
            const bottom = async selector => page.locator(selector).evaluate(el => el.getBoundingClientRect().bottom);
            const gap = page.viewportSize().height - await bottom(".order");
            assert.ok(gap >= 12 && gap <= 28, String(gap));
            assert.ok(Math.abs(await bottom(".order") - await bottom("#more")) < 1);
            const fixed = async () => Promise.all(["#search", "#filters", "#more", "#people", "#bottom"].map(
                selector => page.locator(selector).boundingBox(),
            ));
            const initial = await fixed();
            await list.hover();
            await page.mouse.wheel(0, 700);
            await page.waitForFunction(() => document.querySelector("#workspace").shadowRoot.getElementById("list").scrollTop > 0);
            assert.deepEqual(await fixed(), initial);
            const last = list.locator(".service").last();
            await last.scrollIntoViewIfNeeded();
            const position = await list.evaluate(el => el.scrollTop);
            await last.click();
            await people.locator(".person").first().click();
            assert.equal(await last.getAttribute("aria-pressed"), "true");
            assert.equal(await list.evaluate(el => el.scrollTop), position);
            await people.locator(".person").first().click();
            await last.click();
            await page.click('[data-a="group:0"]');
            assert.equal(await names.count(), 6);
            assert.equal(await list.evaluate(el => el.scrollTop), 0);
            await page.click('[data-a="group:1"]');
            await page.click('[data-a="free"]');
            assert.deepEqual(await names.allTextContents(), ["Bens"]);
            await page.click('[data-a="group:1"]');
            await page.fill("#search", "eleitoral");
            assert.deepEqual(await names.allTextContents(), ["Zona eleitoral"]);
            await page.fill("#search", "");
            assert.deepEqual(await names.allTextContents(), titles);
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
        if (width === 1920) {
            const list = page.locator("#people");
            const actions = page.locator("#pickLinks");
            const review = page.locator("#bottom");
            const last = list.locator(".person").last();
            const before = await actions.boundingBox();
            await last.click();
            assert.equal(await last.getAttribute("aria-pressed"), "true");
            assert.deepEqual(await actions.boundingBox(), before);
            assert.ok(await list.evaluate(el => el.scrollTop > 0));
            await list.evaluate(el => { el.scrollTop = 0; });
            for (const [height, expected] of [[720, 4], [768, 5], [900, 6], [1080, 8]]) {
                await page.setViewportSize({ width, height });
                await page.waitForFunction(count => {
                    const list = document.querySelector("#workspace").shadowRoot.getElementById("people");
                    const top = list.getBoundingClientRect().top;
                    const bottom = list.children[count - 1].getBoundingClientRect().bottom;
                    return Math.abs(bottom - top - list.clientHeight) < 1;
                }, expected, { timeout: 3000 });
                const box = await review.boundingBox();
                assert.ok(box.y + box.height <= height);
                assert.equal(await last.getAttribute("aria-pressed"), "true");
            }
        }
        await page.close();
    }
} finally {
    await browser.close();
}
