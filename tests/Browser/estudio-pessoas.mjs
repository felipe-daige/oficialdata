import { componentes, paginaCasos } from "./estudio-componentes.mjs";
import { chromium } from "./Admin/playwright.mjs";
import { readFileSync } from "node:fs";
import assert from "node:assert/strict";

const base = "http://localhost/app/investigacao/estudio";
const html = componentes(readFileSync("resources/views/autenticado/investigacao/estudio.blade.php", "utf8"))
    .replace(/{{.*?}}/g, "test");
const person = (id, nome) => ({ id, nome, documento: "52998224725", papel: "Alvo", fonte: "Busca direta", casos: 1 });
const list = (...pessoas) => ({ json: { pessoas, paginas: 2, mais: true } });
const done = (alterado) => ({ json: { apos: 200, mais: false, alterado } });
const browser = await chromium.launch({ executablePath: process.env.CHROMIUM_PATH });

async function scenario(width, initial, run) {
    const page = await browser.newPage({ viewport: { width, height: width === 390 ? 844 : 900 }, hasTouch: width < 820 });
    page.setDefaultTimeout(7000);
    const errors = [], scripts = [], calls = [], updates = [];
    page.on("pageerror", (err) => errors.push(err.message));
    // Erro de console também conta: a arte do Início já desenhou <path d="undefined"> sem pageerror.
    page.on("console", (m) => m.type() === "error" && !/Failed to load resource/.test(m.text()) && errors.push(m.text()));
    const state = {
        page, calls, updates, scripts,
        list: () => list(person(1, "Ficha local")),
        capture: async (name) => {
            await page.evaluate(() => document.fonts.ready);
            assert.ok(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth));
            if (process.env.ESTUDIO_CAPTURAS)
                await page.screenshot({ path: process.env.ESTUDIO_CAPTURAS + "/" + name + "-" + width + ".png", animations: "disabled" });
        },
    };
    await page.route("**/*", async (route) => {
        const { pathname: path, searchParams } = new URL(route.request().url());
        if (/^\/(css|js|images|binary_files)\//.test(path)) {
            if (path.startsWith("/js/")) scripts.push(path);
            return route.fulfill({ path: "public" + path });
        }
        if (path.endsWith("/estudio")) return route.fulfill({ contentType: "text/html", body: html });
        if (path.endsWith("/sincronizar")) {
            const gate = Promise.withResolvers();
            updates.push({ ...gate, apos: route.request().postDataJSON().apos });
            return route.fulfill(await gate.promise);
        }
        if (path.endsWith("/inicio")) return route.fulfill({ json: { casos: [], voltar: [], mudancas: [], atalhos: {} } });
        if (path.endsWith("/lista")) {
            const params = Object.fromEntries(searchParams);
            calls.push(params);
            if (params.modo === "casos") return route.fulfill({ json: paginaCasos([], searchParams) });
            return route.fulfill(await state.list(params));
        }
        return route.abort();
    });
    try {
        await run(state, async () => {
            await page.goto(base + "#" + initial);
            await page.mouse.move(width - 4, 1);
            await page.waitForSelector("#rail strong", { state: "hidden" });
        });
        assert.deepEqual(errors, []);
    } finally {
        for (const update of updates) update.resolve(done(false));
        await page.close();
    }
}

try {
    for (const width of [390, 1440]) {
        // A primeira linha, os filtros e a paginação funcionam com a sincronização parada.
        await scenario(width, "pessoas", async (s, start) => {
            const { page, calls, updates, scripts, capture } = s;
            let changed = false;
            const stale = Promise.withResolvers();
            s.list = ({ q, page }) => {
                if (q === "Antiga") return stale.promise;
                return list(person(1, (changed ? "Atualizada " : "Local ") + q + " " + page));
            };
            await start();
            const row = page.locator("#results [data-row]");
            await row.waitFor();
            assert.deepEqual(updates.map(u => u.apos), [0]);
            assert.deepEqual(calls, [{ modo: "lista", page: "1", q: "", tipo: "", outros_alvos: "1" }]);
            assert.ok(!scripts.some(url => /estudio-(catalogo|exemplos)\.js/.test(url)));
            const oldRequest = page.waitForRequest(req => req.url().includes("q=Antiga"));
            await page.fill("#search", "Antiga");
            await oldRequest;
            await page.fill("#search", "Nova");
            await page.getByText("Local Nova 1", { exact: true }).waitFor();
            if (width < 820) await page.selectOption("#mobileFilter", "PF");
            else await page.click('[data-act="peopleType:PF"]');
            await page.getByRole("button", { name: "Próxima página" }).click();
            await page.getByText("Local Nova 2", { exact: true }).waitFor();
            await row.hover();
            await row.focus();
            await capture("pendente-claro");
            await page.click("#theme");
            await row.focus();
            await capture("pendente-escuro");
            changed = true;
            updates[0].resolve(done(true));
            await page.getByText("Atualizada Nova 2", { exact: true }).waitFor();
            assert.deepEqual(calls.at(-1), { modo: "lista", page: "2", q: "Nova", tipo: "PF" });
            assert.equal(updates.length, 1);
            const oldResponse = page.waitForResponse(res => res.url().includes("q=Antiga"));
            stale.resolve(list(person(2, "Resposta obsoleta")));
            await (await oldResponse).finished();
            assert.match(await row.innerText(), /Atualizada Nova 2/);
            assert.ok(await row.evaluate(el => document.activeElement === el));
        });

        // As consultas dos alvos podem ser abertas sem recadastrar ou cobrar.
        await scenario(width, "pessoas", async (s, start) => {
            const { page, updates, capture } = s;
            const caso = { caso_id: 48, caso_nome: "Cobrança Atlas" };
            const itens = [
                { id: 5, tipo: "placa", valor: "ABC1234", apelido: "Veículo de Entrega", ...caso, pessoa_id: 1, dono: "MARINA TELES" },
                { id: 4, tipo: "telefone", valor: "11987654321", apelido: "Telefone Comercial", ...caso },
                { id: 3, tipo: "email", valor: "marina@example.org", apelido: "Contato", caso_id: null },
                { id: 2, tipo: "imovel", valor: { uf: "SP", municipio: "Campinas", cartorio: "2", valor: "45.210" }, ...caso },
                { id: 1, tipo: "nome", valor: "Luísa Ramos", apelido: "Testemunha", caso_id: null },
            ];
            s.list = params => {
                const achados = params.q ? itens.filter(a => a.valor === params.q) : itens;
                return { json: { pessoas: params.q ? [] : [person(1, "Marina Teles")], paginas: 1,
                    outros_alvos: params.outros_alvos ? { itens: achados, mais: !params.q } : undefined } };
            };
            await page.route("**/estudio/consultas?modo=atalhos", route =>
                route.fulfill({ json: { itens: [{ chave: "confirmacao_veicular", disponivel: true, valor: 3.9 }] } }));
            await page.route("**/estudio/alvos/guardados?antes=1", route =>
                route.fulfill({ json: { itens: [{ id: 6, tipo: "email", valor: "outro@example.org" }], mais: false } }));
            await start();
            const secao = page.locator("#outrosAlvos");
            const linhas = secao.locator("[data-alvo]");
            await linhas.first().waitFor();
            assert.equal(await linhas.count(), 5);
            assert.equal(await linhas.locator(".iconeAlvo svg").count(), 5);
            assert.match(await secao.innerText(), /ABC-1234[\s\S]*Veículo de Entrega[\s\S]*Cobrança Atlas/);
            assert.match(await secao.innerText(), /\(11\) 98765-4321/);
            assert.match(await secao.innerText(), /45\.210, 2º RI de Campinas, SP/);
            assert.doesNotMatch(await secao.innerText(), /cliente|participante|papel|empresa própria| · | — |undefined|null/i);
            const dono = secao.getByRole("link", { name: "Dono: Marina Teles" });
            assert.equal(await dono.getAttribute("href"), "#perfil/1");
            assert.equal(await secao.getByRole("link").count(), 1);
            assert.ok(await linhas.evaluateAll(els => els.every(el => el.scrollWidth <= el.clientWidth + 1)));
            await linhas.first().focus();
            await capture("outros-alvos-claro");
            await page.click("#theme");
            await linhas.first().hover();
            await capture("outros-alvos-escuro");
            await linhas.first().click();
            const g = page.locator("dialog.gaveta[open]");
            await g.getByRole("button", { name: "Consultar Veículo" }).waitFor();
            assert.match(await g.innerText(), /ABC-1234/);
            assert.equal(await g.locator("[data-desfazer]").count(), 0);
            await g.locator('[data-a="close"]').click();
            await g.waitFor({ state: "hidden" });
            await secao.getByRole("button", { name: "Ver Mais Alvos" }).click();
            await secao.getByText("outro@example.org").waitFor();
            assert.equal(await linhas.count(), 6);
            await page.fill("#search", "marina@example.org");
            await page.waitForFunction(() => document.querySelectorAll("#outrosAlvos [data-alvo]").length === 1);
            assert.match(await linhas.innerText(), /marina@example.org/);
            updates[0].resolve(done(false));
            await page.fill("#search", "");
            await linhas.nth(1).waitFor();
            if (width < 820) await page.selectOption("#mobileFilter", "PF");
            else await page.click('[data-act="peopleType:PF"]');
            await secao.waitFor({ state: "hidden" });
        });

        // O resumo local continua útil mesmo sem ficha e com as ligações indisponíveis.
        await scenario(width, "resumo/48", async ({ page }, start) => {
            const placa = { id: 5, tipo: "placa", valor: "ABC1234", caso_id: 48, caso_nome: "Cobrança Atlas" };
            await page.route("**/estudio/resumo/48?leitura=1", route => route.fulfill({ json: {
                id: 48, nome: placa.caso_nome, layout: {}, revisao: 0, fichas: [],
                outros_alvos: { itens: [placa], mais: false },
            } }));
            await page.route("**/estudio/resumo/48/ligacoes", route => route.fulfill({ status: 500, json: {} }));
            await start();
            await page.locator("#rsmTitulo").waitFor();
            const tentar = page.locator('#rsmLigacoesFalha [data-act="retryLinks"]');
            await tentar.waitFor();
            assert.equal(await tentar.innerText(), "Tentar de Novo");
            assert.ok((await tentar.boundingBox()).height >= 44);
            await page.click('[data-rsm="pessoas"]');
            await page.locator("#casePeople").getByText("ABC-1234").waitFor();
            assert.match(await page.locator("#casePeople").innerText(), /ABC-1234/);
        });

        // Sem alterações, a lista só é pedida uma vez.
        await scenario(width, "pessoas", async ({ page, updates, calls }, start) => {
            await start();
            await page.locator("#results [data-row]").waitFor();
            updates[0].resolve(done(false));
            await page.waitForLoadState("networkidle");
            assert.equal(calls.length, 1);
        });

        // Primeira importação. O primeiro bloco aparece antes do último e a lista não pisca vazia.
        await scenario(width, "pessoas", async (s, start) => {
            const { page, updates } = s;
            let rows = [];
            s.list = () => list(...rows);
            const first = page.waitForResponse(res => res.url().includes("/lista?"));
            await start();
            await (await first).finished();
            await page.waitForSelector("#results");
            assert.doesNotMatch(await page.innerText("#results"), /Nenhuma ficha/);
            rows = [person(1, "Primeira ficha")];
            const next = page.waitForRequest(req => req.url().endsWith("/sincronizar"));
            updates[0].resolve({ json: { apos: 100, mais: true, alterado: true } });
            await next;
            await page.getByText("Primeira ficha").waitFor();
            assert.deepEqual(updates.map(u => u.apos), [0, 100]);
            rows = [person(2, "Última ficha"), ...rows];
            updates[1].resolve(done(true));
            await page.getByText("Última ficha").waitFor();
            assert.equal(await page.locator("#results [data-row]").count(), 2);
        });

        // A falha de atualização não esconde o acervo local. O usuário pode tentar de novo.
        await scenario(width, "pessoas", async ({ page, updates, capture }, start) => {
            await start();
            await page.getByText("Ficha local").waitFor();
            updates[0].resolve({ status: 500, json: {} });
            const retry = page.getByRole("button", { name: "Tentar novamente" });
            await retry.waitFor();
            assert.ok(await page.getByText("Ficha local").isVisible());
            await retry.focus();
            assert.ok(await retry.evaluate(el => {
                const message = el.previousElementSibling.getBoundingClientRect();
                const button = el.getBoundingClientRect();
                return button.height >= 44 && (button.left >= message.right + 5 || button.top >= message.bottom + 5);
            }));
            await capture("aviso-claro");
            await page.click("#theme");
            await retry.hover();
            await capture("aviso-escuro");
            const next = page.waitForRequest(req => req.url().endsWith("/sincronizar"));
            await retry.click();
            await next;
            await page.getByText("Ficha local").waitFor();
            updates[1].resolve(done(false));
            await retry.waitFor({ state: "detached" });
            await page.getByText("Ficha local").waitFor();
        });
    }

    await scenario(1440, "inicio", async (s, start) => {
        const { page, updates } = s;
        await start();
        await page.locator("#quick button").click();
        const choice = page.locator('#pickList [data-pick-id="1"]');
        await choice.focus();
        s.list = () => list(person(2, "Outra ficha"), person(1, "Ficha local"));
        updates[0].resolve(done(true));
        await page.getByText("Outra ficha").waitFor();
        assert.ok(await choice.evaluate(el => document.activeElement === el));
    });

    await scenario(1440, "inicio", async ({ page, calls, updates }, start) => {
        await start();
        await page.locator("#quick button").click();
        await page.locator("#pickList button").waitFor();
        assert.deepEqual(calls.map(c => c.modo), ["seletor"]);
        await page.keyboard.press("Escape");
        await page.evaluate(() => { location.hash = "pessoas"; });
        await page.locator("#results [data-row]").waitFor();
        await page.evaluate(() => { location.hash = "casos"; });
        const inicio = page.locator("#results .casosInicio");
        await inicio.getByRole("heading", { name: "Quem você quer investigar?" }).waitFor();
        await inicio.getByRole("button", { name: "Adicionar Alvo", exact: true }).waitFor();
        updates[0].resolve(done(true));
        await page.waitForLoadState("networkidle");
        assert.deepEqual(calls.map(c => c.modo), ["seletor", "lista", "casos"]);
        assert.equal(updates.length, 1);
        assert.equal(await page.locator("#results [data-row]").count(), 0);
        assert.ok(await inicio.locator("#quick #target").isVisible());
    });
    console.log("Pessoas · lista, atualização, falha e navegação OK");
} finally {
    await browser.close();
}
