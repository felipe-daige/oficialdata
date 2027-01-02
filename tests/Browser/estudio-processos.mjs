import { larguras, temas } from "./cenarios.mjs";
import { componentes, conferirDestaque, conferirGaveta } from "./estudio-componentes.mjs";
import { chromium } from "./Admin/playwright.mjs";
import { readFileSync } from "node:fs";
import assert from "node:assert/strict";

import { path, cases, data, summary, resource, escritaCalculo, resetarCalculos } from "./estudio-processos-fixture.mjs";

const template = componentes(readFileSync("resources/views/autenticado/processos/estudio.blade.php", "utf8"))
    .replace(/{{.*?}}/g, "test");
const html = template.replace(/{!!.*?!!}/, JSON.stringify(summary));
const browser = await chromium.launch({ executablePath: process.env.CHROMIUM_PATH });
try {
    const errors = [];
    const page = await browser.newPage();
    const requests = [];
    page.setDefaultTimeout(12000);
    // A navegação aguarda também fontes e imagens locais interceptadas pelo Playwright.
    page.setDefaultNavigationTimeout(30000);
    page.on("pageerror", (err) => { console.error(err.message); errors.push(err.message); });
    page.on("console", (msg) => { if (msg.type() === "error" && /Error:/.test(msg.text())) console.error(msg.text()); });
    let simularConflito = false;
    await page.route("**/*", (route) => {
        const url = new URL(route.request().url());
        requests.push(url.pathname);
        if (url.pathname === "/images/orgaos/ausente.png") return route.fulfill({ status: 404 });
        if (/^\/(css|js|binary_files|images)\//.test(url.pathname))
            return route.fulfill({ path: "public" + url.pathname });
        if (url.pathname === path) return route.fulfill({ contentType: "text/html", body: html });
        if (url.pathname.includes("/app/atualizacao-judicial/exportar/")) {
            const formato = url.pathname.endsWith("/pdf") ? "pdf" : "xlsx";
            return route.fulfill({
                contentType: "application/octet-stream", headers: { "Content-Disposition": `attachment; filename="calculo.${formato}"` },
                body: "arquivo sintético",
            });
        }
        if (url.pathname === "/app/calculos/rascunho" || url.pathname === "/app/atualizacao-judicial/previa" ||
            route.request().method() === "PUT" && /^\/app\/atualizacao-judicial\/\d+$/.test(url.pathname)) {
            const mutacao = !url.pathname.endsWith("/previa");
            const resposta = escritaCalculo(url, route.request(), mutacao && simularConflito);
            if (mutacao) simularConflito = false;
            return resposta ? route.fulfill({ json: resposta }) : route.fulfill({ status: 409, json: {} });
        }
        const json = resource(url, route.request(), page.url().includes("?vazio"), page.url().includes("?identidades"));
        if (json) return route.fulfill({ json });
        errors.push(url.pathname);
        return route.abort();
    });
    const avatars = (rows) => rows.evaluateAll((nodes) => nodes.map((node) => {
        const avatar = node.querySelector("[data-avatar]");
        if (!avatar) return null;
        const svg = avatar.querySelector("svg");
        if (avatar.getAttribute("aria-hidden") === "true" && /^\p{L}{1,2}$/u.test(avatar.textContent)) return avatar.dataset.avatar;
        return avatar.getAttribute("aria-hidden") === "true" && !avatar.textContent.trim()
            && svg?.getBoundingClientRect().width > 0 && svg.dataset.iconeFicha === avatar.dataset.avatar
            ? avatar.dataset.avatar : "ícone oculto ou incorreto";
    }));
    const ready = () => page.waitForFunction(() => !document.querySelector("#content[inert], [aria-busy=true]") && reads.size === 0);
    const click = async (selector) => {
        await page.locator(selector).first().click();
        await ready();
    };
    async function acaoModo(modo, titulo, rotulo) {
        const janela = await conferirGaveta(page, titulo);
        assert.equal(await janela.locator(".gt .kick").textContent(), modo);
        const botao = janela.locator(".pe").getByRole("button", { name: rotulo, exact: true });
        assert.ok(await botao.isVisible());
        return botao;
    }
    const aguardarFechamento = async () => {
        await page.waitForFunction(() => !document.querySelector("dialog[open]"));
        await ready();
    };
    async function logo(selector) {
        const img = page.locator(selector + " img").first();
        await img.waitFor({ state: "visible" });
        await img.evaluate((el) => el.decode());
        assert.equal(await img.getAttribute("alt"), "");
        assert.equal(await img.evaluate((el) => el.closest(".institution").getAttribute("aria-hidden")), "true");
    }
    async function testarCalculos() {
        resetarCalculos();
        await page.goto("http://localhost" + path + "#quadro");
        await page.locator(".portfolio").waitFor();
        assert.ok(page.url().endsWith("#processos"));
        await page.goto("http://localhost" + path + "#quadro/50");
        await page.locator(".eventItem").first().waitFor();
        assert.ok(page.url().endsWith("#trilha/50"));

        const cabe = async seletor => assert.ok(await page.locator(seletor).evaluate(el =>
            el.scrollWidth <= el.clientWidth + 1), seletor);
        await page.route("**/studio/calculos?*", route => route.fulfill({ status: 503, json: {} }), { times: 1 });
        await click(".sectionNav button:has-text('Cálculos')");
        await page.locator("#sectionState [role=alert]").waitFor();
        await click("#sectionState button:has-text('Tentar de Novo')");
        await page.locator(".calcLista .calcNome").first().waitFor();
        await cabe("#content");
        await click(".calcFiltros button:has-text('Rascunhos')");
        await page.locator(".calcNome:has-text('Rascunho de Atualização')").waitFor();
        assert.equal(await page.locator(".calcLista .calcNome").count(), 1);
        await click(".calcFiltros button:has-text('Todos')");
        await page.locator("[data-focus=calculos]").fill("Sentença Salva");
        await page.waitForFunction(() => document.querySelectorAll(".calcLista .calcNome").length === 1);
        await click(".calcLista .calcNome");
        await page.locator(".calcResultado .calcTotal").waitFor();
        assert.equal(await page.locator("[data-calc-acao=etapa]").count(), 0);
        await click(".calcResultado summary");
        await page.locator(".calcMemoriaLinha").waitFor();
        await cabe(".calcEditor");

        await page.goto("http://localhost" + path + "#calculos/novo/sentenca");
        const editor = page.locator(".calcEditor");
        await editor.getByRole("button", { name: "Continuar" }).click();
        await editor.locator("[data-resposta=reu][aria-invalid=true]").first().waitFor();
        assert.ok(await editor.locator(".calcOpcao > span").evaluateAll(els => els.every(el => el.offsetWidth > 90)), "opções legíveis");
        await editor.getByText("Particular", { exact: true }).click();
        await editor.getByRole("button", { name: "Continuar" }).click();
        await editor.locator("[data-verba=descricao]").fill("Indenização");
        await editor.locator("[data-verba=valor_cents]").fill("1000,00");
        await editor.locator("[data-verba=data_correcao]").fill("2025-01-01");
        await editor.getByRole("button", { name: "Continuar" }).click();
        await editor.getByText("Padrão Legal · Recomendado", { exact: true }).click();
        await editor.getByRole("button", { name: "Continuar" }).click();
        await editor.getByText("Valor Fixo", { exact: true }).click();
        await editor.locator("[data-moeda=sucumbencia_fixo_cents]").fill("10,00");
        const concluir = page.waitForRequest(req => req.method() === "PUT" && req.url().includes("/app/atualizacao-judicial/"));
        await editor.getByRole("button", { name: "Ver Resultado" }).click();
        assert.equal((await concluir).postDataJSON().automatico, 1);
        await editor.getByText("Salvo Agora", { exact: true }).waitFor();
        await editor.getByRole("button", { name: "Alterar", exact: true }).first().click();
        await editor.locator("h1:focus").waitFor();
        simularConflito = true;
        await editor.locator("[data-meta=parte_autora]").fill("Outra Parte");
        await editor.getByText("Este cálculo mudou em outra aba.", { exact: true }).waitFor();
        await editor.getByRole("button", { name: "Reabrir", exact: true }).click();
        await editor.getByRole("button", { name: "Reabrir Versão da Conta" }).click();
        await editor.getByText("Salvo Agora", { exact: true }).waitFor();

        await page.goto("http://localhost" + path + "#trilha/50");
        await click(".detailTabs button:has-text('Cálculos')");
        const aba = page.locator(".detailTabs [aria-pressed=true]");
        await page.locator("[data-calculos-processo] .calcNome").first().waitFor();
        assert.match(await aba.innerText(), /1/);
        await click(".calcDetalhe .calcTipo:has-text('Atualizar um Valor')");
        const gaveta = page.locator(".gavetaCalculo[open]");
        await gaveta.locator(".calcEditor").waitFor();
        assert.ok(page.url().endsWith("#trilha/50"));
        await gaveta.getByText("Em Parcelas", { exact: true }).click();
        await gaveta.locator("[data-resposta=quantidade_parcelas]").fill("2");
        await gaveta.getByText("Escolher o Vencimento de Cada Parcela", { exact: true }).click();
        await gaveta.locator("[data-vencimento='0']").fill("2025-03-01");
        await gaveta.locator("[data-vencimento='1']").fill("2025-04-01");
        await gaveta.getByRole("button", { name: "Continuar" }).click();
        await gaveta.locator("[data-resposta=indice]").waitFor();
        await cabe(".gavetaCalculo .calcEditor");
        await gaveta.getByRole("button", { name: "Fechar Painel" }).click();
        await gaveta.waitFor({ state: "hidden" });
        await page.locator("[data-calculos-processo] .calcNome:has-text('Cálculo em Preenchimento')").waitFor();
        assert.match(await aba.innerText(), /2/);
        await click("[data-calculos-processo] .calcNome:has-text('Cálculo em Preenchimento')");
        await gaveta.locator("[data-resposta=indice]").waitFor();
        await gaveta.getByRole("button", { name: "Voltar", exact: true }).click();
        assert.equal(await gaveta.locator("[data-vencimento='1']").inputValue(), "2025-04-01");
        await gaveta.getByRole("button", { name: "Continuar" }).click();
        await gaveta.getByRole("button", { name: "Abrir em Tela Cheia" }).click();
        await page.waitForURL(/#calculos\/\d+\?.*etapa=indices/);
        await page.reload();
        await editor.locator("[data-resposta=indice]").waitFor();
        await editor.getByRole("button", { name: "Ver Resultado" }).click();
        await editor.locator(".calcResultado .calcTotal").waitFor();
        await editor.getByText("Salvo Agora", { exact: true }).waitFor();
        await editor.getByRole("button", { name: "Baixar PDF", exact: true }).click();
        await editor.getByRole("button", { name: "Simples", exact: true }).waitFor();
        await editor.getByRole("button", { name: "Completo", exact: true }).waitFor();
        const pdf = page.waitForRequest("**/app/atualizacao-judicial/exportar/pdf");
        await editor.getByRole("button", { name: "Simples", exact: true }).click();
        assert.equal((await pdf).postDataJSON().modelo_pdf, "simples");
        await cabe("#content");
    }
    // A expansão temporária não desloca o conteúdo. A fixação persiste entre telas.
    await page.setViewportSize({ width: 1600, height: 900 });
    await page.goto("http://localhost" + path);
    await page.locator(".overview").waitFor();
    assert.ok(!requests.some((url) => url.startsWith("/js/estudio-processos-") || url.startsWith(path + "/")));
    const offset = () => page.locator("main").evaluate(el => el.getBoundingClientRect().left);
    assert.equal(await offset(), 248);
    await page.setViewportSize({ width: 1366, height: 768 });
    await page.waitForSelector("#railPin", { state: "hidden" });
    // O ponteiro pode nascer em (0, 0), já dentro do menu. A expansão depende de pointerenter.
    await page.mouse.move(700, 300);
    await page.hover("#brand");
    await page.waitForSelector("#railPin");
    const cotas = page.locator(".studioPlan .studioQuota");
    assert.equal(await page.locator(".studioTotal").innerText(), "228 de 333");
    await click("#studioTypes");
    assert.ok(await cotas.filter({ hasText: "Consultas Hoje" }).isVisible());
    assert.ok(await cotas.filter({ hasText: "Cartório Hoje" }).isVisible());
    assert.ok(await cotas.filter({ hasText: "Especiais no Mês" }).isVisible());
    await page.keyboard.press("Escape");
    assert.ok(await page.locator("#studioDetails").isHidden());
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
    for (const [width, height] of larguras([
        [1440, 900],
        [1366, 768],
        [1280, 620],
        [1024, 575],
        [1920, 1080],
        [390, 844],
        [360, 740],
    ])) {
        await page.setViewportSize({ width, height });
        for (const theme of temas(["light", "dark"])) {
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
                await ready();
                const problems = await page.evaluate(() => {
                    const checks = [
                        "#studioHeader",
                        "#studioHeading .studioTitle",
                        "#content",
                        ".workspaceContent",
                        ".briefing",
                        ".dailyList",
                        ".casePages",
                        ".sourceTabs",
                        ".sourceTable",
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
                .getByRole("link", { name: "OAB e Alertas" });
            assert.equal(await alerts.getAttribute("href"), "#alertas");
            assert.match(await alerts.innerText(), /alertas/i);
            const box = await alerts.boundingBox();
            assert.ok(box.height >= 44 && box.x + box.width <= width);
            if (width > 820) {
                const calculos = await page.locator(".sectionNav button:has-text('Cálculos')").boundingBox();
                const gap = box.x - calculos.x - calculos.width;
                assert.ok(gap > 0 && gap <= 31, `Distância entre Cálculos e OAB e Alertas: ${gap}px`);
            }
            assert.equal(await page.innerText("#studioHeading h1"), "Processos");
            assert.equal(await page.getAttribute("#studioHeading .studioHome", "href"), "/app/investigacao/estudio#inicio");
            assert.match(await page.textContent(".greeting p"), /movimentações não lidas/);
            if (process.env.ESTUDIO_CAPTURAS)
                await page.screenshot({ path: `${process.env.ESTUDIO_CAPTURAS}/processos-${width}-${theme}.png` });
            await click('#studioActions [aria-label="Buscar Processos"]');
            await page.locator(".searchBox").waitFor();
            assert.equal(await page.innerText("#studioHeading h1"), "Buscar Processos");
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
            await page.locator(".casePages .headlineBtn").first().click();
            const processo = page.getByRole("dialog");
            await processo.getByText("Seu Acompanhamento").waitFor();
            for (const texto of ["Responder Intimação", "Marina Modelo", "Cliente pediu acordo até R$ 9.000,00", "Banco Modelo SA"])
                await processo.getByText(texto).first().waitFor();
            assert.match(await processo.innerText(), /2\s*Novos/);
            assert.deepEqual(await processo.evaluate((el) => [...el.querySelectorAll("*")].filter((n) => n.checkVisibility() && !n.closest("svg, .fqLeitor")
                && n.getBoundingClientRect().right > el.getBoundingClientRect().right + 1).map((n) => n.className || n.tagName)), []);
            if (process.env.FOTOS) await page.screenshot({ path: `${process.env.FOTOS}/carteira-${page.viewportSize().width}-${await page.evaluate(() => matchMedia("(prefers-color-scheme: dark)").matches)}.png` });
            await processo.getByRole("button", { name: "Próximo" }).click();
            await processo.getByText(/^Processo 2 de /).waitFor();
            await processo.getByRole("button", { name: "Anterior" }).click();
            await processo.getByText(/^Processo 1 de /).waitFor();
            await processo.getByRole("link", { name: "Abrir Processo" }).click();
            await aguardarFechamento();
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
            await logo(".sourcePage .oabMark:visible");
            assert.equal(await page.locator('.sourcePage a[href="/app/investigacao/estudio#alertas/avisos"]').count(), 1);
            assert.equal(await page.locator('.sourcePage :is(a[href="/app/oab"], a[href="/app/vigilancia"])').count(), 0);
            assert.deepEqual(await page.locator(".sourceTabs .num").allTextContents(), ["3", "3"]);
            assert.equal(await page.innerText(".sourceTools [role=status]"), "2 ativas, 1 pausada");
            const rows = page.locator(".sourceTable tbody tr");
            assert.equal(await rows.count(), 3);
            assert.deepEqual(await avatars(rows), ["PF", "PF", "PF"]);
            assert.equal(await rows.first().locator("button.odLink").innerText(), "105 processos");
            assert.equal(await rows.first().locator(".sourceCoverage").innerText(), "SP, MS");
            assert.equal(await rows.nth(1).locator(".sourceIdentity b").innerText(), "Rafael Martins de Oliveira");
            assert.equal(await rows.nth(1).locator("small").innerText(), "OAB/MS 27481");
            assert.match(await rows.last().innerText(), /Titular não informado/);
            assert.match(await rows.last().innerText(), /Sem processos/);
            assert.equal(await rows.last().locator("button.odLink").count(), 0);
            const people = page.locator('[data-focus="sources-people"]');
            await people.press("Enter");
            await ready();
            await fit(".sourcePage");
            assert.equal(await people.getAttribute("aria-pressed"), "true");
            assert.ok(await people.evaluate((el) => document.activeElement === el));
            assert.equal(await page.locator('.sourcePage :is(a[href="/app/oab"], a[href="/app/vigilancia"])').count(), 0);
            assert.equal(await rows.nth(1).locator(".sourceIdentity button").count(), 0);
            assert.equal(await page.innerText(".sourceTools [role=status]"), "1 ativa, 1 pausada, 1 encerrada");
            assert.match(await people.innerText(), /Pessoas e Empresas/);
            assert.equal(await page.textContent(".sourceTable thead th"), "Pessoa ou Empresa");
            assert.equal(await rows.first().locator(".sourceIdentity b").innerText(), "Sofia Teixeira");
            assert.equal(await rows.first().locator("small").innerText(), "CPF final 236-48");
            assert.deepEqual(await avatars(rows), ["PF", "PF", null]);
            assert.ok(await rows.last().locator(".sourceIdentity .square svg").isVisible());
            assert.equal(await page.locator(".sourceTable img").count(), 0);
            assert.doesNotMatch(await page.innerText(".sourceTable"), /00000023648/);
            await click(".sourceFooter summary");
            assert.match(await page.innerText(".sourceFooter details"), /Algumas ações podem não aparecer/);
            await click(".sourceFooter summary");
            await click('[data-focus="sources-oab"]');

            await page.goBack();
            await fit(".scheduleList");
            assert.equal(await alerts.getAttribute("aria-current"), null);
            await page.goForward();
            await fit(".sourcePage");
            if (width === 390 || width === 1440) await testarCalculos();
        }
    }
    // Cada total abre somente os processos daquela origem, inclusive a primeira OAB e partes homônimas.
    await page.setViewportSize({ width: 1366, height: 768 });
    await page.goto("http://localhost" + path + "#alertas");
    await page.locator('#appbar a[href="#alertas"][aria-current="page"]').waitFor();
    await page.locator(".sourcePage").waitFor();
    await click(".sourceTable tbody tr:first-child .odLink");
    assert.equal(await page.innerText(".removeChip"), "OAB SP 123456");
    await click(".portfolioTools button:has-text('Filtros')");
    assert.equal(await page.inputValue("dialog.painelProcessos[open] select[name=origin]"), String(data.sources[0].key));
    await page.keyboard.press("Escape");
    await page.goBack();
    await click('[data-focus="sources-people"]');
    await click(".sourceTable tbody tr:first-child .odLink");
    const matches = page.locator(".casePages article");
    assert.equal(await matches.count(), 1);
    assert.ok((await matches.innerText()).includes(cases[5].cnj));
    await click(".portfolioTools button:has-text('Filtros')");
    const origin = page.locator("dialog.painelProcessos[open] select[name=origin]");
    assert.match(await origin.locator("option:checked").innerText(), /final 236-48/);
    await origin.selectOption({ label: "CPF final 247-25, Sofia Teixeira, TJSP, 1º grau" });
    await click("dialog.painelProcessos[open] .odBotao.principal");
    assert.equal(await matches.count(), 1);
    assert.ok((await matches.innerText()).includes(cases[6].cnj));
    await page.goBack();
    await page.locator('[data-focus="sources-people"][aria-pressed="true"]').waitFor();
    await page.setViewportSize({ width: 320, height: 640 });
    await click(".sourceTable tbody tr:last-child .odLink");
    assert.equal(await page.locator(".removeChip img").count(), 0);
    assert.match(await page.innerText(".removeChip"), /<img/);
    assert.ok(await page.locator("#content").evaluate((el) => el.scrollWidth <= el.clientWidth + 1));
    await page.getByRole("button", { name: /Remover filtro de origem/ }).click();
    await ready();
    assert.equal(await page.locator(".removeChip").count(), 0);
    assert.ok(await page.locator(".casePages article").count() > 1);

    // O tipo do grupo vem do servidor. A parte oposta e os homônimos permanecem neutros.
    await page.setViewportSize({ width: 320, height: 640 });
    await page.goto("http://localhost" + path + "?identidades#alertas");
    await ready();
    await click('[data-focus="sources-people"]');
    assert.deepEqual(await avatars(page.locator(".sourceIdentity")), ["PJ", "PF"]);
    assert.match(await page.innerText(".sourceTable"), /Nome não informado/);
    assert.doesNotMatch(await page.innerHTML(".sourceTable"), /12ABC34501DE35|00000023648/);
    assert.ok(await page.locator(".sourceTable").evaluate(el => el.scrollWidth <= el.clientWidth + 1));
    await page.setViewportSize({ width: 1366, height: 768 });
    await click(".sectionNav button:has-text('Prazos')");
    await click(".agendaTools button:has-text('Lista')");
    await click(".scheduleList .taskName");
    assert.deepEqual(await avatars(page.locator("dialog.painelProcessos[open]")), ["PF"]);

    // Ver um Item permite concluir o compromisso que foi aberto.
    const nome = await page.locator("dialog[open] h2.large").innerText();
    const tarefa = data.tasks.find(t => t.title === nome);
    const categoria = ["Prazo", "Audiência", "Reunião", "Tarefa"][tarefa.kind];
    const concluir = await acaoModo("Ver um Item", categoria, "Concluir");
    const conclusao = page.waitForRequest(`**/studio/${tarefa.process}/compromissos/${tarefa.id}`);
    await concluir.click();
    assert.equal((await conclusao).method(), "PATCH");
    assert.deepEqual((await conclusao).postDataJSON(), { concluido: true });
    await aguardarFechamento();

    // Um erro na carteira permite tentar de novo sem remontar a navegação.
    await page.setViewportSize({ width: 1366, height: 768 });
    await page.route("**/studio/carteira", (route) => route.fulfill({ status: 503, json: {} }), { times: 1 });
    await page.goto("http://localhost" + path + "#processos");
    await page.locator("#sectionState [role=alert]").waitFor();
    await click("#sectionState button");
    await page.locator(".portfolio").waitFor();
    const check = page.locator(".casePages input[type=checkbox]").first();
    const firstKey = await check.getAttribute("value");
    await check.check();
    await ready();
    await click("#casePager [aria-label='Próxima página']");
    const secondKey = await check.getAttribute("value");
    assert.notEqual(firstKey, secondKey);
    await check.check();
    await ready();
    assert.match(await page.locator(".portfolioFooter").innerText(), /Mover \(2\)/);
    await click("#casePager [aria-label='Página anterior']");
    assert.ok(await check.isChecked());
    assert.equal(await check.getAttribute("value"), firstKey);

    // Ao sair da tela, uma pesquisa atrasada não sobrescreve o calendário.
    let release;
    const hold = new Promise((resolve) => { release = resolve; });
    await page.route("**/studio/carteira", async (route) => {
        await hold;
        await route.fallback();
    }, { times: 1 });
    const searching = page.waitForRequest((r) => r.url().endsWith("/carteira") && r.postDataJSON().q === "Parte 102");
    await page.locator('[data-focus="portfolio"]').fill("Parte 102");
    await searching;
    assert.ok(await page.locator(".portfolio").isVisible());
    await page.locator(".sectionNav button:has-text('Prazos')").click();
    await page.locator(".calendarGrid").waitFor();
    release();
    await ready();
    assert.equal(await page.locator(".portfolio").count(), 0);
    await page.goBack();
    await page.locator(".casePages article").first().waitFor();
    assert.equal(await check.getAttribute("value"), String(cases[102].key));

    // A página por ID existe sem passagem pela carteira. Gravar invalida as notas em memória.
    const selected = cases[102].key;
    for (let id = 1; id <= 20; id++)
        data.notes.push({ process: selected, id, text: "Nota de teste " + id, date: data.today, pinned: false });
    await page.goto("http://localhost" + path + "#trilha/" + selected);
    await page.locator(".eventItem").first().waitFor();
    await click(".detailTabs button:has-text('Anotações')");
    await click("#content button:has-text('Nova Anotação')");
    const salvar = await acaoModo("Registrar", "Nova Anotação", "Salvar Anotação");
    assert.ok(await salvar.evaluate(b => b.form?.elements.text === document.activeElement));
    const texto = "Nota vinculada ao processo correto";
    await page.getByLabel("Texto da Anotação").fill(texto);
    const anotacao = page.waitForRequest(`**/studio/${selected}/anotacoes`);
    await salvar.click();
    assert.equal((await anotacao).method(), "POST");
    assert.deepEqual((await anotacao).postDataJSON(), { id: null, ato: null, texto, fixada: false });
    await aguardarFechamento();
    await page.getByText("Nota vinculada ao processo correto", { exact: true }).first().waitFor();
    assert.equal(data.notes.at(-1).process, selected);
    const nextNotes = "[data-slot=pageNotes] [aria-label='Próxima página']";
    await click(nextNotes);
    await page.getByText("Nota de teste 1", { exact: true }).waitFor();
    assert.equal(await page.locator(".noteBlock").count(), 1);
    await click(".detailTabs button:has-text('Trilha')");
    await page.locator(".sideCase .briefNote").waitFor();
    assert.match(await page.locator(".sideCase .briefNote").innerText(), /Nota vinculada ao processo correto/);
    await click(".detailTabs button:has-text('Anotações')");
    await click(".noteBlock [title='Excluir Anotação']");
    const cancelar = await acaoModo("Registrar", "Excluir Anotação?", "Cancelar");
    await cancelar.click();
    await aguardarFechamento();
    assert.equal(data.notes.length, 21);
    await click(".noteBlock [title='Excluir Anotação']");
    await click("dialog.painelProcessos[open] button.odBotao.perigo");
    await page.waitForFunction(() => document.querySelectorAll(".noteBlock").length === 20);
    assert.equal(data.notes.some((n) => n.id === 1), false);
    assert.equal(await page.locator(nextNotes).count(), 0);

    // Repetir o comando durante a leitura compartilha HTTP e os arquivos da seção.
    requests.length = 0;
    await page.goto("http://localhost" + path + "#inicio");
    await page.locator(".overview").waitFor();
    await page.evaluate(() => { openInbox(); openInbox(); });
    await page.locator(".readerBody .readActions").waitFor();
    await page.locator(".extract").getByText("Inteiro teor do ato sintético").first().waitFor();
    for (const url of [path + "/atos", path + "/" + cases[0].key + "/detalhes", "/js/estudio-processos-caixa.js"])
        assert.equal(requests.filter((request) => request === url).length, 1, url);
    await click("#messageList od-paginacao [aria-label='Próxima página']");
    await page.locator(".msgMain").first().waitFor();
    assert.equal(await page.locator(".msgMain").count(), 6);
    await conferirDestaque(page.locator(".msg:not(.selected)").first(), ".msgMain", ".ib");
    await click(".msgMain");
    await page.locator(".readerBody .readActions").waitFor();
    assert.match(await page.locator(".readerBody").innerText(), /Parte 100/);

    // Mover para a pasta: os marcados voam para ela e o círculo de quem foi não fica na lista.
    await page.setViewportSize({ width: 1440, height: 900 });
    await page.goto("http://localhost" + path + "#processos");
    await click('.folderPane [data-pasta="0"]');
    await page.locator('.folderPane [data-pasta="0"].current').waitFor();
    const soltos = () => page.locator(".casePages .who input").evaluateAll(els => els.map(el => +el.value));
    await page.waitForFunction(() => {
        const marcas = [...document.querySelectorAll(".casePages .folderMarker")];
        return marcas.length && marcas.every(el => el.innerText.trim() === "Sem Pasta");
    });
    const idos = (await soltos()).slice(0, 3);
    for (const id of idos) await page.locator(`.casePages .who input[value="${id}"]`).check();
    await page.route("**/studio/mover", route => {
        for (const chave of route.request().postDataJSON().processos) data.cases.find(c => c.key === chave).folders = [1];
        return route.fulfill({ json: { ok: true } });
    }, { times: 1 });
    await page.evaluate(ids => moveDialog(ids), idos);
    assert.equal(await page.locator('dialog[open] [aria-pressed="true"] .odMarca').count(), 1);
    await page.locator("dialog[open] .modoLista button", { hasText: "Contratos" }).click();
    await page.waitForFunction(() => document.querySelectorAll(".odSolta:popover-open").length === 3);
    if (process.env.FILME) {
        await page.evaluate(() => document.getAnimations().forEach(a => { if (a.effect.target.matches(".odSolta, .folderSymbol")) { a.pause(); a.currentTime = 240; } }));
        await page.screenshot({ path: process.env.FILME });
        await page.evaluate(() => document.getAnimations().forEach(a => a.play()));
    }
    await page.waitForFunction(() => !document.querySelector(".odSolta"));
    assert.deepEqual((await soltos()).filter(id => idos.includes(id)), []);

    // Começar cria a pasta pelo rodapé e seleciona o novo destino na carteira.
    await page.setViewportSize({ width: 390, height: 844 });
    await page.goto("http://localhost" + path + "#processos");
    await click(".folderPane .newF");
    const criar = await acaoModo("Começar", "Nova Pasta", "Criar Pasta");
    const pasta = { id: 2, name: "Acordos de Campinas", color: 1, total: 0 };
    await page.locator("dialog[open] input[name=folderName]").fill(pasta.name);
    await page.getByRole("radio", { name: "Roxa" }).check();
    await page.route("**/studio/pastas", route => {
        assert.equal(route.request().method(), "POST");
        assert.deepEqual(route.request().postDataJSON(), {
            id: null, nome: pasta.name, cor: pasta.color, processos: [], de: null,
        });
        data.folders.push(pasta);
        return route.fulfill({ json: pasta });
    }, { times: 1 });
    await criar.click();
    await aguardarFechamento();
    assert.equal(await page.inputValue(".folderCompact select"), String(pasta.id));

    // Sem acompanhamentos, a criação ganha destaque e o erro da API preserva a inscrição.
    await page.setViewportSize({ width: 320, height: 640 });
    const empty = { ...summary, cases: [], total: 0, agenda: { ...summary.agenda, tasks: [], total: 0 }, feed: { items: [], unread: 0 } };
    await page.route("**/studio?vazio", (route) =>
        route.fulfill({ contentType: "text/html", body: template.replace(/{!!.*?!!}/, JSON.stringify(empty)) }),
    );
    await page.goto("http://localhost" + path + "?vazio#alertas");
    assert.equal(await page.innerText("#sourceList .odVazio > b"), "Nenhuma OAB Cadastrada");
    await click('[data-focus="sources-people"]');
    assert.equal(await page.innerText(".sourceActions button.odBotao.principal"), "Adicionar Parte");
    await click('[data-focus="sources-oab"]');
    await click(".sourceActions button.odBotao.principal");
    const bar = page.locator("dialog.painelProcessos[open] input[name=bar]");
    assert.ok(await bar.evaluate((el) => document.activeElement === el));
    await bar.fill("GO 47081A");
    await page.route("**/app/oab", (route) => {
        assert.equal(route.request().method(), "POST");
        assert.deepEqual(route.request().postDataJSON(), { oab: "GO 47081A" });
        return route.fulfill({ status: 422, json: { ok: false, erro: "Limite do plano atingido." } });
    });
    const painel = page.locator("dialog.painelProcessos[open]");
    assert.equal(await painel.getAttribute("data-tamanho"), "menor");
    const cadastrar = painel.locator(".pe button[type=submit]");
    assert.ok(await cadastrar.evaluate(b => b.form?.elements.bar === document.activeElement));
    await cadastrar.click();
    await painel.getByRole("alert").waitFor();
    assert.equal(await painel.getByRole("alert").innerText(), "Limite do plano atingido.");
    assert.equal(await bar.inputValue(), "GO 47081A");
    assert.ok(await cadastrar.isEnabled());
    assert.equal(await page.locator("dialog[open]").count(), 1);
    assert.deepEqual(errors, []);
    console.log("Estúdio de Processos validado em sete tamanhos e nos dois temas.");
} finally {
    await browser.close();
}
