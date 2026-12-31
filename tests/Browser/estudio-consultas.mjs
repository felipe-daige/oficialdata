import { larguras, temas } from "./cenarios.mjs";
import assert from "node:assert/strict";
import { readFileSync } from "node:fs";
import { chromium } from "./Admin/playwright.mjs";
import { evidencias } from "../Frontend/support/caminhos.mjs";
import { componentes, conferirCor, conferirDestaque, paginaCasos } from "./estudio-componentes.mjs";

const html = componentes(readFileSync("resources/views/autenticado/investigacao/estudio.blade.php", "utf8"))
    .replace(/{{.*?}}/g, "test");
const base = "/app/investigacao/estudio";
const fontes = ["cadastro_quod", "confirmacao_veicular"].map((chave, i) => ({
    chave, nome: i ? "Veículo" : "Cadastro", grupo: "Pesquisa", marca: { nome: i ? "Veículos" : "Quod" },
    tipos: ["PF", "PJ"], pf: [], requisitos: [], valor: 1.5, preco: "R$ 1,50", estado: "disponivel", disponivel: true,
}));
const pessoa = { id: 33, nome: "Conta sintética", documento: "73000000100", historico: [] };
const anterior = {
    chave: "cadastro_quod", resumo: "2 telefones", detalhes: "/app/consulta/lote/77?fonte=cadastro_quod",
    comprovante: "/app/consulta/comprovante/77", alerta: false, data: "2026-12-20T20:00:00Z",
};
const outros = ["confirmacao_veicular", "cadastro_pf", "cadastro_pj"].map(chave => ({
    ...anterior, chave, detalhes: "/app/consulta/lote/77?fonte=" + chave, comprovante: null,
}));
const pasta = evidencias("estudio-consultas");
const browser = await chromium.launch({ executablePath: process.env.CHROMIUM_PATH });
try {
    for (const width of larguras([1440, 390])) {
        const page = await browser.newPage({ viewport: { width, height: 900 }, hasTouch: width < 800 });
        const scripts = [], calls = [], errors = [], requests = [];
        const stalled = Promise.withResolvers(), slow = Promise.withResolvers();
        const returning = Promise.withResolvers(), folhaCatalogo = Promise.withResolvers();
        let failNext = true, failPeople = true, holdHistory = false;
        page.setDefaultTimeout(30000);
        page.on("pageerror", (e) => errors.push(e.message));
        await page.context().route(/^http:\/\/localhost\/app\/(consulta\/|investigacao\/estudio$)/,
            route => route.fulfill({ contentType: "text/html", body: "<title>Destino simulado</title>" }));
        await page.route("**/*", async (route) => {
            const { pathname, searchParams } = new URL(route.request().url());
            if (/^\/(js|css|images|binary_files)\//.test(pathname)) {
                scripts.push(pathname);
                if (pathname === "/js/estudio-catalogo.js" && !searchParams.has("tentativa"))
                    return route.fulfill({ status: 503, body: "" });
                if (pathname === "/css/estudio-catalogo.css") await folhaCatalogo.promise;
                return route.fulfill({ path: "public" + pathname });
            }
            if (pathname === base) return route.fulfill({ contentType: "text/html", body: html });
            const path = pathname.slice(base.length);
            calls.push(searchParams.get("modo") || path);
            if (path === "/consultas/historico") {
                const params = route.request().postDataJSON();
                requests.push(params);
                if (holdHistory) await returning.promise;
                if (params.page === 2 && failNext) {
                    failNext = false;
                    return route.fulfill({ status: 503, json: {} });
                }
                if (params.estado === "andamento" || params.estado === "sem_resposta") return route.fulfill({ json: {
                    itens: [], paginas: 1, contagens: { andamento: 1, prontas: 4, sem_resposta: 1 },
                    pedidos: [{ lote: 91, pedido: "/app/consulta/lote/91", data: anterior.data, estado: params.estado, chave: "cadastro_quod",
                        titulo: "Cadastro Quod", outras: 2, nome: "Marina Prado", documento: "52998224725", alvos: 1 }],
                } });
                if (params.q === "lenta") await slow.promise;
                const nome = params.q || "Página " + (params.page ?? 1);
                const resultados = params.q === "Quod" ? [anterior, ...outros] : [anterior];
                return route.fulfill({ json: {
                    itens: [{ ...pessoa, nome, lote: 77, pedido: "/app/consulta/lote/77", data: anterior.data,
                        ficha: 33, fontes: resultados, total: resultados.length }],
                    paginas: 2, ...(params.indice ? { indice: [fontes[0]] } : {}),
                    contagens: { andamento: 1, prontas: 4, sem_resposta: 1 },
                } });
            }
            if (path === "/consultas/fichas") {
                if (failPeople) {
                    failPeople = false;
                    await stalled.promise;
                    return route.fulfill({ status: 503, json: {} });
                }
                return route.fulfill({ json: { pessoas: [{ ...pessoa, historico: [anterior] }], paginas: 1 } });
            }
            if (path === "/consultas") return route.fulfill({ json: { itens: fontes, minimo: 10 } });
            if (path === "/lista" && searchParams.get("modo") === "casos")
                return route.fulfill({ json: paginaCasos([
                    { id: 1, nome: "Busca", alvo_tipo: "nome", alvo_nome: pessoa.nome, situacao: "andamento" },
                ], searchParams) });
            if (path === "/lista") return route.fulfill({ json: { casos: [], pessoas: [] } });
            errors.push(pathname + searchParams);
            return route.abort();
        });
        await page.goto("http://localhost" + base + "#consultas/historico");
        const retry = page.locator('[data-act="retry"]');
        await retry.waitFor();
        if (width > 820) {
            // O ponteiro pode começar sobre o menu. Garanta a entrada da mesma forma que em Processos.
            await page.mouse.move(700, 300);
            await page.hover("#brand");
            await page.waitForSelector("body.expanded #rail");
            const rail = await page.locator("#rail").boundingBox();
            assert.ok((await retry.boundingBox()).x > rail.x + rail.width);
        }
        await retry.click();
        // Folha dentro do Shadow DOM não segura a pintura. Sem a espera, ícones e botões
        // do catálogo apareciam crus, enormes, por um quadro ao chegar em Consultas.
        const superficie = () => page.evaluate(() => document.querySelector("#workspace")?.shadowRoot
            ?.querySelector(".surface")?.checkVisibility({ visibilityProperty: true }));
        await page.waitForFunction(() => document.querySelector("#workspace")?.shadowRoot?.querySelector(".surface"));
        assert.equal(await superficie(), false, "Catálogo visível antes do próprio CSS");
        folhaCatalogo.resolve();
        await page.waitForFunction(() => document.querySelector("#workspace").shadowRoot.querySelector(".surface")
            .checkVisibility({ visibilityProperty: true }));
        const row = page.locator("article.historyEntry");
        const aguardarLinha = async () => {
            await page.locator("#archive:not([aria-busy]) #recent:not([aria-busy]) > article.historyEntry").waitFor();
            assert.equal(await page.locator(".historyEntry").count(), 1);
        };
        await aguardarLinha();
        assert.deepEqual(requests, [{ indice: true }]);
        assert.deepEqual(calls, ["/consultas/historico"]);
        assert.equal(await row.locator(".archiveResult").getAttribute("href"), anterior.detalhes);
        assert.equal(await row.locator(".archiveProof").getAttribute("href"), anterior.comprovante);
        const conferirDestino = async (acao, destino) => {
            const [nova] = await Promise.all([page.waitForEvent("popup"), acao()]);
            await nova.waitForURL("http://localhost" + destino);
            await nova.close();
        };
        const clicarNoNome = async () => {
            const nome = row.locator(".archiveIdentity b");
            await nome.scrollIntoViewIfNeeded();
            const { x, y, width: largura, height } = await nome.boundingBox();
            await (width < 800 ? page.touchscreen.tap(x + largura / 2, y + height / 2)
                : page.mouse.click(x + largura / 2, y + height / 2));
        };
        await conferirDestino(clicarNoNome, anterior.detalhes);
        await conferirDestino(() => row.click({ position: { x: 6, y: 6 } }), anterior.detalhes);
        await conferirDestino(() => row.locator(".archiveResult").press("Enter"), anterior.detalhes);
        await conferirDestino(() => row.getByRole("link", { name: /^Abrir ficha/ }).click(), base + "#perfil/33");
        await conferirDestino(() => row.getByRole("link", { name: /Pedido/ }).click(), "/app/consulta/lote/77");
        await conferirDestino(() => row.locator(".archiveProof").click(), anterior.comprovante);
        if (width > 800) await conferirDestaque(row.locator(".archiveSource"), ".archiveResult", ".archiveProof");
        assert.ok(!scripts.some((s) => /estudio-(exemplos|consultas-diretas)\.js|estudio-consultas\.css/.test(s)));

        await page.keyboard.press("/");
        assert.ok(await page.locator("#findOld").evaluate(el => el.matches(":focus")));
        await page.click('#archiveEnd [aria-label="Próxima página"]');
        await page.waitForSelector('[data-a="older"]');
        assert.match(await row.innerText(), /Página 1/);
        await page.click('[data-a="older"]');
        await row.filter({ hasText: "Página 2" }).waitFor();
        // Depois de 180 ms o esqueleto pode ocupar a lista enquanto a resposta
        // está retida. Confira a página anterior no próprio evento de digitação.
        const lenta = page.waitForRequest(r => r.url().endsWith("/historico") && r.postDataJSON()?.q === "lenta");
        const anteriorVisivel = await page.locator("#findOld").evaluate(input => {
            input.value = "lenta";
            input.dispatchEvent(new Event("input", { bubbles: true }));
            return input.getRootNode().querySelector("article.historyEntry")?.innerText;
        });
        assert.match(anteriorVisivel, /Página 2/);
        await lenta;
        await page.fill("#findOld", "Quod");
        await row.locator(".archiveIdentity b").filter({ hasText: "Quod" }).waitFor();
        assert.deepEqual(requests.at(-1).fontes, ["cadastro_quod"]);
        await conferirDestino(() => row.locator(".archiveResult").nth(1).click(), outros[0].detalhes);
        await row.locator("summary").click();
        assert.equal(await row.locator("details").getAttribute("open"), "");
        await conferirDestino(() => row.locator(".archiveMore .archiveResult").click(), outros.at(-1).detalhes);
        slow.resolve();
        await page.click("#proofOnly");
        await page.locator("#recent:not([aria-busy])").waitFor();
        assert.equal(requests.at(-1).comprovantes, true);
        assert.doesNotMatch(await row.innerText(), /lenta/);

        // A saída acontece antes de expirar o intervalo de digitação.
        await page.locator("#findOld").evaluate((input) => {
            input.value = "descartada";
            input.dispatchEvent(new Event("input"));
            document.querySelector('#studioHeading [href="#consultas"]').click();
        });
        const service = page.locator('#list [data-a="s:0"]');
        const conferirOpcoes = async () => {
            await conferirCor(page.locator("#list .detailsIcon svg").first(), "var(--icone)");
            await conferirCor(page.locator("#shortcuts button svg").first(), "var(--icone)");
        };
        await conferirOpcoes();
        await service.focus();
        await page.keyboard.press("/");
        assert.ok(await page.locator("#search").evaluate(el => el.matches(":focus")));
        await service.click();
        assert.equal(await service.getAttribute("aria-pressed"), "true");
        stalled.resolve();
        await page.waitForSelector('[data-a="retryPeople"]', { state: "attached" });
        await page.locator('[data-a="retryPeople"]').evaluate(el => el.click());
        await page.locator("#people .person").waitFor({ state: "attached" });
        assert.equal(await service.getAttribute("aria-pressed"), "true");
        assert.ok(!scripts.includes("/js/estudio-exemplos.js"));
        await page.click('#list [data-a="info:0"]');
        // A Prévia carrega os exemplos sozinha ao abrir a gaveta da fonte.
        await page.waitForSelector("#drawer .previaResultado h3");
        await page.keyboard.press("Escape");
        assert.equal(scripts.filter((s) => s === "/js/estudio-exemplos.js").length, 1);
        await page.click("#history");
        await aguardarLinha();
        await page.goBack();
        await service.waitFor();
        assert.equal(await service.getAttribute("aria-pressed"), "true");
        assert.equal(calls.filter((p) => p === "indice").length, 1);
        assert.ok(!requests.some(({ q }) => q === "descartada"));
        assert.equal(calls.filter((p) => p === "lista").length, 1);
        assert.ok(!calls.includes("/consultas"));
        assert.equal(calls.filter((p) => p === "/consultas/fichas").length, 2);
        assert.ok(!scripts.includes("/js/estudio-consultas-diretas.js"));
        await page.click('[data-a="special:1"]');
        await page.waitForSelector("#direct #sp");
        assert.equal(scripts.filter((s) => s === "/js/estudio-consultas-diretas.js").length, 1);
        assert.equal(scripts.filter((s) => s === "/css/estudio-consultas.css").length, 1);
        assert.equal(calls.filter((p) => p === "atalhos").length, 1);
        await page.fill("#direct #sp", "ABC1D23");
        await page.keyboard.press("Escape");
        await page.click("#theme");
        await conferirOpcoes();
        await page.click("#history");
        await aguardarLinha();
        await conferirDestino(clicarNoNome, anterior.detalhes);
        await conferirDestino(() => row.locator(".archiveProof").click(), anterior.comprovante);
        assert.equal(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth), true);
        // Sair e voltar à mesma leitura antes da resposta não deve duplicar a requisição.
        const go = (hash) => page.evaluate((value) => { location.hash = value; }, hash);
        const count = requests.length;
        await go("casos");
        await page.waitForSelector("#caseSearch");
        holdHistory = true;
        await Promise.all([
            page.waitForRequest((r) => r.url().endsWith("/historico")),
            go("consultas/historico"),
        ]);
        await go("casos");
        await page.waitForSelector("#caseSearch");
        await go("consultas/historico");
        await page.waitForSelector('#archive[aria-busy="true"]', { state: "attached" });
        await page.locator("#archive[data-esqueleto] .es-historico").first().waitFor();
        // A última resposta tinha uma consulta, um comprovante e paginação.
        assert.equal(await page.locator(".es-historico").count(), 1);
        assert.equal(await page.locator(".es-historico .archiveProof").count(), 1);
        assert.equal(await page.locator("#archiveEnd .es-paginacao").count(), 1);
        const altura = async () => (await page.locator("#archive").boundingBox()).height;
        const reserva = await altura();
        returning.resolve();
        await aguardarLinha();
        assert.ok(Math.abs(await altura() - reserva) <= 2, "Altura do histórico no retorno");
        assert.equal(requests.length, count + 1);
        assert.equal(scripts.filter((s) => s === "/js/estudio-catalogo.js").length, 2);
        assert.deepEqual(errors, []);
        const fotografar = async tela => {
            for (const tema of temas(["claro", "escuro"])) {
                const escuro = await page.locator("body").evaluate(el => el.classList.contains("dark"));
                if (escuro !== (tema === "escuro")) await page.locator("#theme").click();
                await page.screenshot({ path: `${pasta}/${tela}-${width}-${tema}.png`, animations: "disabled" });
            }
        };
        await fotografar("historico");
        assert.equal(await page.locator("#archive .odPilula[aria-pressed=true]").innerText().then(t => t.replace(/\s+/g, " ")), "Tudo 6");
        for (const [nome, acao] of [["Em Andamento", "Acompanhar"], ["Sem Resposta", "Abrir"]]) {
            await page.locator("#archive .odPilula", { hasText: nome }).click();
            const pedido = page.locator("#recent [data-pedido='91']", { hasText: nome });
            await pedido.waitFor();
            assert.match(await pedido.innerText(), /Cadastro Quod e Mais 2/);
            assert.equal(await pedido.getByRole("link", { name: acao }).getAttribute("href"), "/app/consulta/lote/91");
            assert.equal(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth), true);
        }
        await fotografar("historico-sem-resposta");
        await page.locator("#archive .odPilula", { hasText: "Tudo" }).click();
        await aguardarLinha();
        await go("consultas");
        await service.waitFor();
        await fotografar("catalogo");
        await page.close();
        console.log("Consultas e histórico · " + width + " OK");
    }
} finally {
    await browser.close();
}
