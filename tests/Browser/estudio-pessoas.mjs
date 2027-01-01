import { larguras } from "./cenarios.mjs";
import { componentes, irParaFicha, paginaCasos } from "./estudio-componentes.mjs";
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
    const page = await browser.newPage({ viewport: { width, height: width === 320 ? 690 : width === 390 ? 844 : 900 }, hasTouch: width < 820 });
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
    for (const width of larguras([320, 390, 1440])) {
        await scenario(width, "pessoas", async (s, start) => {
            const { page, updates } = s;
            const joao = { ...person(1, "João Silva"), ligados: 12, ultima: new Date().toISOString(),
                casos_lista: [{ id: 1, nome: "Cobrança" }], achados: [{ estado: "achou", numero: "3", texto: "Processos", icone: "balanca" }] };
            const atlas = { ...person(2, "Atlas Transportes LTDA"), documento: "19131243000197", ligados: 120,
                ultima: joao.ultima, casos_lista: [1, 2, 3].map(id => ({ id, nome: "Caso " + id })), completar: true };
            const pessoas = [joao, atlas, { ...person(3, "Clara Dias"), ligados: 1, novidades: 2, ultima: "2020-03-16T15:00:00Z" },
                { ...person(4, "Bruno Reis"), ultima: joao.ultima, casos_lista: [{ id: 4, nome: "Imóvel" }] }, person(5, "Associação " + "A".repeat(67)), person(6, null)];
            const ligadas = ["Maria Silva", "Ana Silva", "Pedro Lima", "Lia Moura"].map((nome, i) => ({
                ...person(i + 10, nome), investigada: false, papel: "Descoberta", completar: true,
                vinculo: { texto: ["Possível Parente de João", "Mãe de João", "Sócio da Atlas", "Irmã de João"][i], em: "2026-12-18T01:00:00Z" },
            }));
            s.list = ({ q, tipo, page: pagina }) => ({ json: q === "Ninguém" ? { pessoas: [], paginas: 1, mais: false,
                contagens: { todas: 0, PF: 0, PJ: 0, novidades: 0, ligadas: 0 } } : { pessoas: tipo === "ligadas" ? ligadas : pessoas, paginas: 2,
                mais: Number(pagina) === 1,
                contagens: { todas: 6, PF: 5, PJ: 1, novidades: 1, ligadas: 4 } } });
            let erro = true;
            const atrasada = Promise.withResolvers();
            await page.route("**/ficha/*/ligados*", async r => {
                if (erro) {
                    erro = false;
                    return r.fulfill({ status: 500, json: {} });
                }
                const { pathname, searchParams } = new URL(r.request().url());
                const grande = pathname.endsWith("/2/ligados");
                const q = searchParams.get("q");
                if (q === "antiga") await atrasada.promise;
                function grupo(chave, rotulo, total, inicio) {
                    const pagina = Number(searchParams.get("page") || 1);
                    const offset = (pagina - 1) * 20;
                    const n = Math.min(total - offset, searchParams.get("grupo") ? 20 : 3);
                    const itens = Array.from({ length: n }, (_, i) => ({
                        ...person(100 + offset + i, q || ["Maria Silva", "Ana Martins", "Pedro Lima", "Luísa Ramos", "João Costa", "Lia Moura"][inicio + offset + i] || "Pessoa " + (offset + i)),
                        papel: ["Possível Parente", "Sócia", "Titular do Telefone"][inicio / 2],
                        consultada: inicio === 2 && !i, investigada: inicio === 2 && !i, outras: i === 1 ? 3 : 0, em: "2026-12-18T01:00:00Z",
                    }));
                    return { chave, rotulo, total, itens, mais: offset + n < total };
                }
                const grupos = [grupo("familia", "Família", grande ? 105 : 8, 0), grupo("sociedade", "Sociedade", grande ? 12 : 3, 2),
                    grupo("bens_contatos", "Bens e Contatos", grande ? 3 : 1, 4)];
                return r.fulfill({ json: { pessoa: grande ? atlas : joao, total: q ? 1 : grande ? 120 : 12, grupos: q ? [grupo("familia", "Família", 1, 0)]
                    : grupos.filter(g => !searchParams.get("grupo") || searchParams.get("grupo") === g.chave) } });
            });
            await start();
            updates[0].resolve(done(false));
            const botao = page.getByRole("button", { name: "Ver 12 ligados de João Silva" });
            await botao.waitFor();
            assert.equal(await page.getByRole("button", { name: "Investigadas" }).count(), 1);
            const medidas = await page.locator(".pessoaCartao").evaluateAll(els => els.map(el => {
                const rodape = el.querySelector(".pessoaRodape");
                const partes = [...rodape.children].map(n => n.getBoundingClientRect()).filter(r => r.width);
                return { altura: el.offsetHeight, largura: el.offsetWidth,
                    partes: partes.map(r=>[r.x,r.width]), cabe: rodape.scrollWidth <= rodape.clientWidth && partes.every((r, i) => !i || r.left >= partes[i-1].right - 1) };
            }));
            assert.equal(new Set(medidas.map(m => m.altura)).size, 1, JSON.stringify(medidas));
            assert.equal(new Set(medidas.map(m => m.largura)).size, 1);
            assert.ok(medidas.every(m => m.cabe), JSON.stringify(medidas));
            assert.equal((await botao.boundingBox()).height, 44);
            // Sem a hora, a data de outro ano mostra o ano.
            assert.match(await page.locator(".pessoaCartao").nth(2).locator(".pessoaQuando").innerText(), /^03\/2020$/);
            assert.equal(await page.locator(".pessoaRodape").first().evaluate(el=>el.offsetHeight), width <= 390 ? 46 : 54);
            const rodape = id => page.locator(".pessoaCartao", { has: page.locator(`[data-row="${id}"]`) }).locator(".pessoaRodape");
            for (const [id, acao] of [[2, ".pessoaLigados"], [4, ".pessoaIr"]]) {
                const grupo = rodape(id).locator(".pessoaAcoesRodape");
                const caso = await grupo.locator(".pessoaCaso").boundingBox();
                const botao = await grupo.locator(acao).boundingBox();
                const gap = botao.x - caso.x - caso.width;
                assert.ok(gap >= 0 && gap <= 8, `Casos e ação devem ficar juntos em ${width}px`);
            }
            async function temas(tela) {
                assert.ok(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth));
                assert.ok(await page.evaluate(() => [...document.querySelectorAll("dialog[open] .corpo,.pfProcedencia")]
                    .every(el => el.scrollWidth <= el.clientWidth + 1)));
                if (!process.env.LIGADOS_PRINTS || width === 320) return;
                for (const tema of ["claro", "escuro"]) {
                    await page.mouse.move(width - 10, 3);
                    await page.waitForSelector("#rail strong", { state: "hidden" });
                    await page.evaluate(() => document.fonts.ready);
                    assert.equal(await page.evaluate(() => document.body.classList.contains("dark")), tema === "escuro");
                    await page.screenshot({ path: process.env.LIGADOS_PRINTS + "/" + tela + "-" + width + "-" + tema + ".png", animations: "disabled" });
                    await page.evaluate(() => document.querySelector("#theme").click());
                }
            }
            const casosAbertos = rodape(2).locator(".pessoaCasos[open]");
            const pasta = rodape(2).locator("summary svg");
            assert.equal(await pasta.evaluate(el => getComputedStyle(el).transform), "none");
            await pasta.click();
            await casosAbertos.waitFor();
            assert.equal(await pasta.evaluate(async el => {
                await Promise.all(el.getAnimations().map(animacao => animacao.finished));
                return getComputedStyle(el).transform;
            }), "none");
            await temas("pasta-aberta");
            await rodape(2).locator("summary").press("Escape");
            await casosAbertos.waitFor({ state: "detached" });
            assert.equal(await pasta.evaluate(el => getComputedStyle(el).transform), "none");
            await temas("pessoas");
            await page.fill("#search", "Silva");
            await page.getByRole("button", { name: "Todas", exact: true }).waitFor();
            await page.fill("#search", "");
            await page.getByRole("button", { name: "Investigadas", exact: true }).waitFor();
            await botao.click();
            const g = page.locator("dialog.gaveta[open]");
            await g.getByText("Tentar de Novo").click();
            await g.getByText("Ver os 8").click();
            await g.locator(".odLinha").nth(10).waitFor();
            assert.equal(await g.locator(".odLinha").first().evaluate(a => a.offsetHeight), 72);
            // O avatar não encosta no nome, e o selo cabe na linha do nome.
            assert.ok(await g.locator(".odLinha").evaluateAll(els => els.every(el => {
                const caixa = c => el.querySelector(c).getBoundingClientRect();
                return caixa(".odLinhaRotulo").left - caixa(".odAvatar").right >= 7
                    && caixa(".odLinhaMeta").height <= 28 && caixa(".odLinhaMeta").top >= el.getBoundingClientRect().top;
            })));
            assert.ok(page.url().endsWith("#pessoas"));
            await page.keyboard.press("Escape");
            await page.waitForFunction(() => document.activeElement?.hasAttribute("data-ligados"));
            await botao.press("Enter");
            await g.getByText("Ver os 8").waitFor();
            await temas("gaveta-12");
            await page.keyboard.press("Escape");
            await page.getByRole("button", { name: "Ver 120 ligados de Atlas Transportes LTDA" }).click();
            const busca = g.getByPlaceholder("Buscar nos 120 Ligados");
            await busca.waitFor();
            await temas("gaveta-120");
            assert.equal(await g.locator("details[open]").count(), 1);
            await g.locator("summary").nth(1).click();
            await g.getByText("Consultada").waitFor();
            assert.equal(await g.locator("details[open]").count(), 2);
            await g.locator("summary").nth(1).click();
            await g.getByText("Ver Mais 20").click();
            await g.locator(".odLinha:visible").nth(19).waitFor();
            const velha = page.waitForRequest(r => r.url().includes("q=antiga"));
            await busca.fill("antiga");
            await velha;
            await busca.fill("nova");
            await g.getByText(/^nova$/i).waitFor();
            const fim = page.waitForResponse(r => r.url().includes("q=antiga"));
            atrasada.resolve();
            await (await fim).finished();
            assert.equal(await g.locator(".odLinha:visible").count(), 1);
            await page.keyboard.press("Escape");
            await page.getByRole("button", { name: "Só Ligadas" }).click();
            await page.getByText("Possível Parente de João, 17/12").waitFor();
            assert.ok(await page.locator(".pessoaQuando > span").evaluateAll(els => els.every(el => el.scrollWidth <= el.clientWidth)));
            assert.equal(await page.locator("#results .pessoaSemCaso").count(), 0);
            await temas("so-ligadas");

            const consultada = { titulo: "Consultada por Você", tipo: "consulta", total: 216,
                primeira: "2026-12-01T02:00:00Z", em: "2026-12-15T15:30:00Z" };
            const achada = { titulo: "De Onde Veio", tipo: "origem", partida: joao,
                em: "2026-12-17T01:00:00Z", outras: 3, total: 4, vinculo: "Possível Parente", fonte: "investigativa_cpf" };
            await page.route("**/estudio/ficha/*", r => {
                const id = Number(new URL(r.request().url()).pathname.split("/").pop());
                const p = [joao,...ligadas].find(p => p.id === id) || person(id,"Maria Silva");
                return r.fulfill({ json: { p, procedencia: id === 1 ? consultada : achada, casos: [], marcas: {},
                    origens: [{ papel: "Descoberta", fonte: "investigativa_cpf", created_at: "2026-12-16" }],
                    dados: { historico: [], resumo: {}, identidade: [], leitura: { respostas: {}, passos: [] } } } });
            });
            await page.route("**/estudio/perfil/*", r => r.fulfill({ json: { estado: {}, revisao: 0, pessoas: [], rede: {
                raiz: "pf", nos: [{ id:"pf", tipo_pessoa:"PF", documento:joao.documento, rotulo:"Maria Silva", nivel:0 }], arestas: [],
            } } }));
            await page.route("**/estudio/catalogo/*", r => r.fulfill({ json: [] }));
            await page.locator('[data-row="10"]').click();
            const bloco = page.locator(".pfProcedencia");
            const abrirOrigem = async () => {
                // A gaveta da ficha anterior ainda pode estar saindo.
                await page.locator(".gaveta[open]").waitFor({ state: "hidden" });
                await page.locator(".odAcoes:has(#pfMenuOrigem) > summary").click();
                await page.locator("#pfMenuOrigem").click();
                await bloco.waitFor();
            };
            await abrirOrigem();
            await bloco.getByText("De Onde Veio").waitFor({ state: "attached" });
            assert.doesNotMatch(await bloco.innerText(), /investigativa_cpf|Fonte privada/);
            assert.equal(await bloco.locator("a").getAttribute("href"), "#perfil/1");
            assert.match(await bloco.innerText(), /16\/12\/2026/);
            await temas("ficha-ligada");
            await bloco.getByText("Mais 3 Pessoas").click();
            await page.locator("#pfOrigens").waitFor();
            assert.equal(await page.locator("#pfV4").getAttribute("data-vista"), "historico");
            await irParaFicha(page, "resumo");
            await abrirOrigem();
            await bloco.getByRole("link", { name: "João Silva" }).click();
            await abrirOrigem();
            await bloco.getByText("Consultada por Você").waitFor();
            assert.match(await bloco.innerText(), /30\/11\/2026/);
            await temas("ficha-consultada");
            await page.evaluate(() => history.back());
            await page.waitForURL("**#perfil/10");
            await abrirOrigem();
            await bloco.getByText("De Onde Veio").waitFor();
            await page.evaluate(() => history.back());
            await page.locator('[data-row="10"]').waitFor();
            assert.equal(await page.locator('[data-act="peopleType:ligadas"]').getAttribute("aria-pressed"), "true");
            // A pílula escolhida continua à vista quando a busca não acha nenhuma ligada.
            await page.locator(".gaveta[open]").waitFor({ state: "hidden" });
            await page.locator("#search").fill("Ninguém");
            await page.locator("#filters", { hasText: "Todas 0" }).waitFor();
            assert.equal(await page.locator('[data-act="peopleType:ligadas"]').getAttribute("aria-pressed"), "true");
            await page.locator("#search").fill("");
            await page.locator('[data-row="10"]').waitFor();
            await page.getByRole("button", { name: "Investigadas" }).click();
            await page.locator("#search").fill("Silva");
            await page.getByRole("button", { name: "Todas", exact: true }).waitFor();
            await page.getByRole("button", { name: "Próxima página" }).first().click();
            await page.locator('#results od-paginacao[pagina="2"]').waitFor();
            await botao.click();
            await g.locator(".odLinha").first().click();
            await page.waitForURL("**#perfil/100");
            await page.locator("#pfMenuOrigem").waitFor({ state: "attached" });
            await page.evaluate(() => history.back());
            await botao.waitFor();
            assert.equal(await page.inputValue("#search"), "Silva");
            await page.locator('#results od-paginacao[pagina="2"]').waitFor();
        });
    }

    for (const width of larguras([390, 1440])) {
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
            assert.deepEqual(calls, [{ modo: "lista", page: "1", q: "", tipo: "", cartoes: "1", outros_alvos: "1" }]);
            assert.ok(!scripts.some(url => /estudio-(catalogo|exemplos)\.js/.test(url)));
            const oldRequest = page.waitForRequest(req => req.url().includes("q=Antiga"));
            await page.fill("#search", "Antiga");
            await oldRequest;
            await page.fill("#search", "Nova");
            await page.getByText("Local Nova 1", { exact: true }).waitFor();
            await page.click('[data-act="peopleType:PF"]');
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
            assert.deepEqual(calls.at(-1), { modo: "lista", page: "2", q: "Nova", tipo: "PF", cartoes: "1" });
            assert.equal(updates.length, 1);
            const oldResponse = page.waitForResponse(res => res.url().includes("q=Antiga"));
            stale.resolve(list(person(2, "Resposta obsoleta")));
            await (await oldResponse).finished();
            assert.match(await row.innerText(), /Atualizada Nova 2/);
            assert.ok(await row.evaluate(el => document.activeElement === el));
        });

        // Sua Empresa no topo, cartões de altura fixa, um selo só e o campo que busca ou investiga.
        await scenario(width, "pessoas", async (s, start) => {
            const { page, capture, updates } = s;
            const empresa = { id: 17, nome: "Atlas Logística LTDA", documento: "19131243000197", receita: "ATIVA",
                certidoes: "Em Dia", processos: "Nenhum", acompanhando_desde: "2026-12-02", ultima: "2026-12-20T12:00:00Z" };
            const pgfn = { estado: "at", numero: "R$ 48 mil", texto: "em Dívida", icone: "olho" };
            const nova = { ...person(8, "Marina Teles Andrade de Albuquerque Cavalcanti"), novidades: 2, ultima: new Date().toISOString(),
                casos_lista: [{ id: 1, nome: "Cobrança" }, { id: 2, nome: "Imóvel" }],
                achados: [pgfn, { estado: "achou", numero: "3", texto: "Processos", icone: "balanca" }, { estado: "ok", numero: "12", texto: "Nada Consta", icone: "check" }] };
            // Achada como sócia de outra ficha, só com o cadastro: o rodapé diz de onde veio e o cartão completa.
            const outra = { ...person(9, "Helena Teles"), papel: "Descoberta", casos: 0, completar: true,
                casos_lista: [{ id: 3, nome: "Cobrança Atlas" }], ultima: new Date().toISOString(),
                vinculo: { texto: "Sócia da Atlas", papel: "Sócia", nome: "Atlas Logística LTDA", documento: "04252011000110", propria: false, em: "2026-12-17T15:00:00Z" },
                achados: [{ estado: "achou", texto: "Só o Cadastro", icone: "pessoas" }] };
            const mais = Array.from({ length: 7 }, (_, i) => ({ ...person(20 + i, "Pessoa " + (i + 1)),
                documento: i % 2 ? "04252011000110" : "52998224725", completar: i % 3 !== 0,
                achados: i % 3 ? [] : [{ estado: "at", numero: "1", texto: "Protesto", icone: "olho" }] }));
            const fichaVazia = mais[1];
            await page.route("**/ficha/21", r => r.fulfill({ json: { p: fichaVazia, dados: {} } }));
            await page.route("**/perfil/21", r => r.fulfill({ json: { rede: { nos: [], arestas: [] } } }));
            await page.route("**/catalogo/21?familias=1", r => r.fulfill({ json: [{ chave: "pgfn_devedores", valor: 0 }] }));
            let previa;
            await page.route("**/consultas/alvos", r => {
                previa = r.request().postDataJSON();
                return r.fulfill({ json: { encontrados: [{ documento: fichaVazia.documento, tipo_pessoa: "PJ" }] } });
            });
            s.list = ({ tipo, q }) => {
                const todas = [nova, outra, ...mais];
                const pessoas = q ? [] : tipo === "novidades" ? [nova] : todas;
                return { json: {
                    pessoas, sua_empresa: q ? null : empresa, paginas: 1, total_pessoas: pessoas.length + (q ? 0 : 1),
                    contagens: { todas: todas.length + 1, PF: 6, PJ: 4, novidades: 1 },
                } };
            };
            await start();
            await page.getByText("Sua Empresa", { exact: true }).waitFor();
            updates[0].resolve(done(false));
            assert.equal(await page.locator("#suaEmpresa a").getAttribute("href"), "#perfil/17");
            assert.deepEqual(await page.locator("#suaEmpresa dt").allTextContents(), ["Na Receita", "Certidões", "Processos", "Acompanhando"]);
            assert.deepEqual(await page.locator("#suaEmpresa dd").allTextContents(), ["Ativa", "Em Dia", "Nenhum", "Desde 02/12"]);
            assert.equal(await page.locator("#pessoasContagem").innerText(), "10 Pessoas");
            assert.equal(await page.getByRole("button", { name: "Adicionar Alvo" }).count(), 0);
            assert.equal(await page.locator('#results .odSelo[data-estado="at"]').first().innerText(), "R$ 48 mil em Dívida");
            assert.equal(await page.locator("[data-exemplo]").isHidden(), true);
            const helena = page.locator(".pessoaCartao", { has: page.locator("[data-row='9']") });
            assert.equal(await helena.locator(".pessoaQuando").innerText(), "Sócia da Atlas, 17/12");
            const completar = helena.getByRole("button", { name: "Completar Ficha de Helena Teles" });
            assert.equal(await completar.innerText(), "Completar Ficha");
            assert.equal(await completar.getAttribute("data-caso"), "3");
            assert.equal(await page.locator("#results .pessoaCompletar").count(), 5);
            assert.equal(await page.locator("#results").getByText("Sem Consulta", { exact: true }).count(), 0);
            assert.equal(await page.getByText("CPF ou CNPJ novo abre a investigação.", { exact: true }).count(), 0);
            // O atalho fica por cima do link do cartão: o clique é dele, não da ficha.
            assert.ok(await completar.evaluate(el => {
                const r = el.getBoundingClientRect();
                return document.elementFromPoint(r.left + r.width / 2, r.top + r.height / 2)?.closest("button") === el;
            }));
            // Pílulas de tipo com ícone; Todas sem.
            assert.deepEqual(await page.locator("#filters .odPilula").evaluateAll(els => els.map(el => !!el.querySelector("svg"))),
                [false, true, true, true]);
            assert.equal(await page.locator("[data-act='peopleType:ligadas']").count(), 0);
            const filtro = page.getByRole("button", { name: "Com Novidades" });
            assert.equal(await filtro.locator("span").innerText(), "1");
            assert.equal(await filtro.evaluate(el => el.offsetHeight), width === 390 ? 48 : 44);
            assert.equal(await page.locator("#search").evaluate(el => el.offsetHeight), width === 390 ? 56 : 60);
            // Altura e largura iguais em toda a grade, com nome longo, três achados ou nenhum; um selo por cartão.
            const medidas = await page.locator("#results .pessoaCartao").evaluateAll(els => els.map(el => {
                const r = el.getBoundingClientRect();
                return { w: Math.round(r.width), h: Math.round(r.height), top: Math.round(r.top), selos: el.querySelectorAll(".pessoaSelo").length };
            }));
            assert.equal(medidas.length, 9);
            assert.equal(new Set(medidas.map(m => m.w)).size, 1, JSON.stringify(medidas));
            if (width === 1440) {
                assert.equal(new Set(medidas.map(m => m.h)).size, 1, JSON.stringify(medidas));
                assert.equal(medidas.filter(m => m.top === medidas[0].top).length, 3, "Três colunas no computador");
            }
            assert.ok(medidas.every(m => m.selos <= 1));
            assert.ok(await page.locator("#results .pessoaCartao").evaluateAll(els => els.every(el => el.scrollWidth <= el.clientWidth + 1)));
            assert.ok(await page.locator("#results .pessoaRodape").evaluateAll(els => els.every(el => el.offsetHeight >= 44)));
            assert.equal(await page.locator("#results .pessoaBolha:visible").count(), Number(width === 390));
            assert.equal(await page.locator("#results .pessoaNovidade:visible").count(), Number(width === 1440));
            assert.deepEqual(await page.locator("#odstudio .pessoasPagina").evaluate(root => [...root.querySelectorAll("*")]
                .filter(el => el.checkVisibility() && [...el.childNodes].some(n => n.nodeType === 3 && n.textContent.trim()))
                .filter(el => parseFloat(getComputedStyle(el).fontSize) < 14).map(el => el.className + ": " + el.textContent.trim())),
                [], "Nada abaixo de 14 px");
            await page.mouse.move(width - 4, 1);
            await capture("pessoas-muitas-claro");
            await page.click("#theme");
            await page.mouse.move(width - 4, 1);
            await capture("pessoas-muitas-escuro");
            await page.getByRole("button", { name: "Completar Ficha de Pessoa 2" }).click();
            const gaveta = page.locator("dialog.gaveta[open]");
            await gaveta.getByText("Para Pessoa 2", { exact: true }).waitFor();
            assert.equal(await gaveta.locator("h2").innerText(), "Completar Ficha");
            assert.match(await gaveta.locator('.op[data-familia="dividas"]').innerText(), /PGFN/);
            assert.deepEqual(previa, { previa: true, pessoas: [{ id: fichaVazia.id }] });
            assert.equal(new URL(page.url()).hash, "#pessoas");
            await gaveta.locator('[data-a="close"]').click();
            await gaveta.waitFor({ state: "detached" });
            await filtro.click();
            await page.locator("#results [data-row='9']").waitFor({ state: "detached" });
            assert.equal(await filtro.getAttribute("aria-pressed"), "true");
            await capture("pessoas-novidades-escuro");
            await page.click("#theme");
            await capture("pessoas-novidades-claro");
            await page.click('[data-act="peopleType:"]');
            await page.fill("#search", "111.444.777-35");
            await page.getByRole("button", { name: "Investigar", exact: true }).waitFor();
            assert.equal(await page.locator("[data-investigar]").getAttribute("data-investigar"), "11144477735");
            assert.equal(await page.locator("#pessoasContagem").innerText(), "Pessoa Nova");
            await capture("pessoas-documento-novo-claro");
            await page.click("#theme");
            await capture("pessoas-documento-novo-escuro");
            await page.click("#theme");
            await page.fill("#search", "Ninguém Aqui");
            await page.getByText("Ninguém com “Ninguém Aqui”").waitFor();
            assert.equal(await page.locator("#suaEmpresa").isHidden(), true);
            await page.getByRole("button", { name: "Limpar Busca" }).click();
            await page.locator("#results [data-row='8']").waitFor();
            assert.equal(await page.inputValue("#search"), "");
            await page.locator("#suaEmpresa:not([hidden])").waitFor();
        });

        // Conta sem fichas: Sua Empresa segura a tela, e o campo investiga o primeiro CPF.
        await scenario(width, "pessoas", async (s, start) => {
            const { page, capture, updates } = s;
            const dono = { id: null, nome: "Felipe Teste", documento: "52998224725" };
            s.list = () => ({ json: { pessoas: [], sua_empresa: dono, paginas: 1, total_pessoas: 1,
                contagens: { todas: 1, PF: 1, PJ: 0, novidades: 0 } } });
            await start();
            updates[0].resolve(done(false));
            await page.getByText("Nenhuma Pessoa Ainda", { exact: true }).waitFor();
            assert.equal(await page.locator("#pessoasContagem").innerText(), "1 Pessoa");
            const exemplo = page.getByRole("button", { name: "Ver Exemplo", exact: true });
            assert.ok(await exemplo.isVisible());
            assert.deepEqual(await page.locator("#suaEmpresa dd").allTextContents(), ["Sem Consulta", "Sem Consulta", "Sem Consulta", "Não"]);
            assert.equal(await page.locator("#suaEmpresa button.pessoaAbrir").innerText(), "Felipe Teste");
            await page.mouse.move(width - 4, 1);
            await capture("pessoas-so-empresa-claro");
            await page.click("#theme");
            await page.mouse.move(width - 4, 1);
            await capture("pessoas-so-empresa-escuro");
            // Ver Exemplo mostra o convite do CPF novo, sem abrir investigação de ninguém.
            await exemplo.click();
            assert.equal(await page.inputValue("#search"), "123.456.789-09");
            const convite = page.locator(".pessoaConvite.novo");
            await convite.getByText("Exemplo. Digite o CPF ou CNPJ de quem você quer investigar.").waitFor();
            assert.equal(await convite.getByRole("button", { name: "Investigar" }).isDisabled(), true);
            assert.equal(await page.locator("#pessoasContagem").innerText(), "Pessoa Nova");
            assert.equal(await exemplo.isHidden(), true);
            await capture("pessoas-exemplo-escuro");
            await page.click("#theme");
            await capture("pessoas-exemplo-claro");
            await page.press("#search", "Enter");
            await page.waitForTimeout(300);
            assert.equal(await page.locator(".gaveta[open]").count(), 0);
            await page.fill("#search", "");
            await exemplo.waitFor();
            await page.locator("#suaEmpresa .pessoaPropria").click({ position: { x: 30, y: 30 } });
            await page.locator(".gaveta[open]").waitFor();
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
            ];
            const semCpf = { id: 1, tipo: "nome", valor: "LUÍSA RAMOS", ultima: new Date().toISOString(), ...caso };
            s.list = params => {
                const achados = params.q ? itens.filter(a => a.valor === params.q) : itens;
                return { json: { pessoas: params.q ? [] : [person(1, "Marina Teles")], paginas: 1,
                    total_pessoas: params.q ? 0 : 2, sem_cpf: params.q ? [] : [semCpf], outros_alvos: params.outros_alvos ? { itens: achados, mais: !params.q } : undefined } };
            };
            await page.route("**/estudio/consultas?modo=atalhos", route =>
                route.fulfill({ json: { itens: [{ chave: "confirmacao_veicular", disponivel: true, valor: 3.9 }] } }));
            await page.route("**/estudio/alvos/guardados?antes=2&sem_dono=1", route =>
                route.fulfill({ json: { itens: [{ id: 6, tipo: "email", valor: "outro@example.org" }], mais: false } }));
            await start();
            const secao = page.locator("#outrosAlvos");
            const linhas = secao.locator("[data-alvo]");
            await linhas.first().waitFor();
            assert.equal(await linhas.count(), 4);
            assert.equal(await linhas.locator(".iconeAlvo svg").count(), 4);
            // A ficha só com o nome fica junto das outras, com o selo no lugar do CPF.
            const cartao = page.locator("#results .pessoaCartao").first();
            assert.equal(await cartao.locator(".pessoaFicha").getAttribute("href"), "#nome/1");
            assert.match(await cartao.innerText(), /Luísa Ramos[\s\S]*Sem CPF[\s\S]*1 Caso/);
            const alturas = await page.locator("#results .pessoaCartao").evaluateAll(els => els.map(e => e.offsetHeight));
            assert.ok(Math.max(...alturas) - Math.min(...alturas) <= 1, "Alturas " + alturas);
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
            assert.equal(await linhas.count(), 5);
            await page.fill("#search", "marina@example.org");
            await page.waitForFunction(() => document.querySelectorAll("#outrosAlvos [data-alvo]").length === 1);
            assert.match(await linhas.innerText(), /marina@example.org/);
            updates[0].resolve(done(false));
            await page.fill("#search", "");
            await linhas.nth(1).waitFor();
            await page.click('[data-act="peopleType:PF"]');
            await secao.waitFor({ state: "hidden" });
        });

        // Conta nova só com uma ficha sem CPF: aparece sem esperar o histórico, e todo módulo vem com a versão.
        await scenario(width, "pessoas", async (s, start) => {
            const { page, updates } = s;
            const modulos = [];
            page.on("request", r => /\/js\/estudio[^/]*\.js/.test(r.url()) && modulos.push(r.url()));
            s.list = () => ({ json: { pessoas: [], paginas: 1, total_pessoas: 1, contagens: { todas: 1, PF: 1 },
                sem_cpf: [{ id: 2, tipo: "nome", valor: "MARINA TELES", ultima: new Date().toISOString(), caso_id: null }], outros_alvos: { itens: [], mais: false } } });
            await start();
            await page.locator('#results [data-row="n2"]').waitFor();
            assert.equal(await page.locator(".syncNotice").count(), 0);
            assert.ok(modulos.some(u => u.includes("estudio-ficha-nome.js")));
            assert.deepEqual(modulos.filter(u => !/\?v=./.test(u)), []);
            updates[0].resolve(done(false));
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
            const retry = page.getByRole("button", { name: "Tentar de Novo" });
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
