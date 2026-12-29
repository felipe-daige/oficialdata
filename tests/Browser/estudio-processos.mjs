import { larguras, temas } from "./cenarios.mjs";
import { componentes, conferirDestaque, conferirGaveta } from "./estudio-componentes.mjs";
import { chromium } from "./Admin/playwright.mjs";
import { readFileSync } from "node:fs";
import assert from "node:assert/strict";

import { path, cases, data, summary, resource } from "./estudio-processos-fixture.mjs";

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
    await page.route("**/*", (route) => {
        const url = new URL(route.request().url());
        requests.push(url.pathname);
        if (url.pathname === "/images/orgaos/ausente.png") return route.fulfill({ status: 404 });
        if (/^\/(css|js|binary_files|images)\//.test(url.pathname))
            return route.fulfill({ path: "public" + url.pathname });
        if (url.pathname === path) return route.fulfill({ contentType: "text/html", body: html });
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
    const ready = () => page.waitForFunction(() => !document.querySelector("#content[inert], .boardPanels[inert], [aria-busy=true]") && reads.size === 0);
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
        await page.waitForFunction(() => !document.querySelector("dialog[open], .board.comGaveta"));
        await ready();
    };
    async function conferirPainel(processo) {
        const painel = page.locator(".board.comGaveta > dialog.painelQuadro[open]");
        await painel.locator("#sheet .eventItem").first().waitFor();
        assert.equal(await page.locator("dialog[open]").count(), 1);
        assert.equal(await painel.getAttribute("data-modo"), "preso");
        assert.equal(await painel.getAttribute("data-tamanho"), "largo");
        assert.equal(await painel.locator(".kick").innerText(), processo.cnj);
        assert.equal(await painel.getAttribute("aria-labelledby"), await painel.locator(".gt h2").getAttribute("id"));
        assert.ok(await painel.locator(".etapas").isHidden());
        const abas = painel.locator(".abasProcesso");
        assert.deepEqual(await abas.getByRole("button").allTextContents(), ["Trilha", "Docs", "Notas", "Prazos", "Ficha"]);
        const medidas = await painel.evaluate(async el => {
            await Promise.allSettled(el.getAnimations().map(a => a.finished));
            const mapa = el.parentElement.querySelector(".space").getBoundingClientRect();
            const caixa = el.getBoundingClientRect();
            const botoes = [...el.querySelectorAll("[data-aba]")];
            return {
                lado: caixa.left >= mapa.right && Math.abs(caixa.top - mapa.top) <= 1,
                folha: caixa.top >= mapa.bottom && Math.abs(caixa.bottom - innerHeight) <= 1,
                linhas: new Set(botoes.map(b => b.offsetTop)).size,
                excesso: [el, el.querySelector(".abasProcesso"), ...botoes].some(b => b.scrollWidth > b.clientWidth + 1),
                sobreposicao: [...document.querySelectorAll("#world .node")].some(no => {
                    const r = no.getBoundingClientRect();
                    return [...document.querySelectorAll(".space .tools:not([hidden])")].some(barra => {
                        const b = barra.getBoundingClientRect();
                        return r.left < b.right && r.right > b.left && r.top < b.bottom && r.bottom > b.top;
                    });
                }),
            };
        });
        const celular = page.viewportSize().width <= 760;
        assert.deepEqual(medidas, { lado: !celular, folha: celular, linhas: 1, excesso: false, sobreposicao: false });
        assert.equal(await painel.locator(".alca").isVisible(), celular);
        for (const [aba, conteudo] of [
            ["Docs", ".documentLink"], ["Notas", "h2:has-text('Anotações')"],
            ["Prazos", "h2:has-text('Prazos e Agenda')"], ["Ficha", ".fieldPair"], ["Trilha", ".eventItem"],
        ]) {
            await abas.getByRole("button", { name: aba, exact: true }).click();
            await painel.locator("#sheet " + conteudo).first().waitFor();
            assert.equal(await abas.locator("[aria-pressed=true]").innerText(), aba);
            assert.ok(await painel.locator("#sheet").evaluate(el => el.scrollWidth <= el.clientWidth + 1), aba);
            assert.ok(page.url().endsWith("#quadro/" + processo.key));
        }
    }
    const queryBoard = async (text) => {
        await page.locator("#boardQuery").fill(text);
        await ready();
    };
    async function logo(selector) {
        const img = page.locator(selector + " img").first();
        await img.waitFor({ state: "visible" });
        await img.evaluate((el) => el.decode());
        assert.equal(await img.getAttribute("alt"), "");
        assert.equal(await img.evaluate((el) => el.closest(".institution").getAttribute("aria-hidden")), "true");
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
                const board = await page.locator(".sectionNav button:has-text('Quadro')").boundingBox();
                const gap = box.x - board.x - board.width;
                assert.ok(gap > 0 && gap <= 31, `Distância entre Quadro e OAB e Alertas: ${gap}px`);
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
            // Em notebooks estreitos a ação vai para o menu da linha.
            if (width > 820 && width <= 1250) {
                await click(".casePages button[title='Opções do Processo']");
                await click("dialog.painelProcessos[open] button:has-text('Ver no quadro investigativo')");
            } else {
                await click(".casePages button[title='Ver no Quadro']");
            }
            await click(".board .painelQuadro[open] .fullTrail");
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
            assert.equal(await page.locator('.sourcePage a[href="/app/processos/avisos"]').count(), 1);
            assert.equal(await page.locator('.sourcePage a[href="/app/oab"]').count(), 1);
            assert.deepEqual(await page.locator(".sourceTabs .num").allTextContents(), ["3", "3"]);
            assert.equal(await page.innerText(".sourceTools [role=status]"), "2 ativas, 1 pausada");
            const rows = page.locator(".sourceTable tbody tr");
            assert.equal(await rows.count(), 3);
            assert.deepEqual(await avatars(rows), ["PF", "PF", "PF"]);
            assert.equal(await rows.first().locator("button").innerText(), "105 processos");
            assert.equal(await rows.first().locator(".sourceCoverage").innerText(), "SP, MS");
            assert.equal(await rows.nth(1).locator(".sourceIdentity b").innerText(), "Rafael Martins de Oliveira");
            assert.equal(await rows.nth(1).locator("small").innerText(), "OAB/MS 27481");
            assert.match(await rows.last().innerText(), /Titular não informado/);
            assert.match(await rows.last().innerText(), /Sem processos/);
            assert.equal(await rows.last().locator("button").count(), 0);
            const people = page.locator('[data-focus="sources-people"]');
            await people.press("Enter");
            await ready();
            await fit(".sourcePage");
            assert.equal(await people.getAttribute("aria-pressed"), "true");
            assert.ok(await people.evaluate((el) => document.activeElement === el));
            assert.equal(await page.locator('.sourcePage a[href="/app/vigilancia"]').count(), 1);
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
            await click(".sectionNav button:has-text('Quadro')");
            await logo("#world .node.processo .courtMark");
            const geometry = await page.locator("#world .node.processo").first().evaluate((node) =>
                [node.closest(".space"), document.querySelector("#viewport"), node.closest("#world"), node]
                    .map((part) => getComputedStyle(part).position),
            );
            assert.deepEqual(geometry, ["relative", "absolute", "absolute", "absolute"]);
            await click(".boardName");
            async function fitsPicker() {
                const overflow = await page.evaluate(() => {
                    const painel = document.querySelector("dialog.painelProcessos[open]");
                    const broken = [
                        painel,
                        ...painel.querySelectorAll(
                            ".boardPanels,.boardChoice,.boardEntry,.boardFacts,.boardFoot,#boardHeading,#boardGroup,#boardGroups,.modoEstudio",
                        ),
                    ]
                        .filter((el) => el.clientWidth && el.scrollWidth > el.clientWidth + 1)
                        .map((el) => el.id || el.className);
                    if (painel.scrollHeight > painel.clientHeight + 1) broken.push("altura do painel");
                    return broken;
                });
                assert.deepEqual(overflow, [], [width, height, theme].join(" "));
            }
            await fitsPicker();
            const input = page.locator("#boardQuery");
            const choose = () => click(".boardChoice");
            await queryBoard("luisa ferreira");
            assert.equal(await page.locator(".boardChoice").count(), 1);
            await choose();
            await fitsPicker();
            assert.match(await page.locator(".boardOpen").first().textContent(), /^Luísa Ferreira e Empreendimentos/);
            await logo(".boardRef .courtMark");
            const fields = await page.locator(".boardMeta > span").allTextContents();
            assert.deepEqual(fields.slice(0, 2), ["Procedimento Comum Cível", "1ª Vara Cível, Campinas"]);
            assert.match(fields[2], /R\$\s12.150,25/);
            assert.equal(await page.locator(".boardMeta svg").count(), 3);
            assert.match(await page.locator(".boardRef").textContent(), /TJSP, 2º grau/);
            await click(".boardToggle");
            await logo(".boardFacts .oabMark");
            assert.match(await page.locator(".boardFacts:visible").textContent(), /OAB SP 123456/);
            assert.match(await page.locator(".boardFacts:visible").textContent(), /Locação de imóvel/);
            await fitsPicker();
            await click(".boardReturn");
            await queryBoard("sem-resultado-987654");
            await page.locator("#boardVazio").waitFor();
            await click("#boardVazio button");
            assert.equal(await input.inputValue(), "");
            await queryBoard(cases[102].cnj.replace(/\D/g, ""));
            await choose();
            assert.equal(await page.locator(".boardOpen").count(), 1);
            await click(".boardOpen");
            assert.ok(page.url().endsWith("#quadro/" + cases[102].key));
            await logo(".board .painelQuadro[open] .gt .courtMark");
            await conferirPainel(cases[102]);
            await click(".board .painelQuadro[open] [aria-label='Fechar Painel']");
            await aguardarFechamento();
            assert.ok(page.url().endsWith("#quadro"));
            await click(".tools.top button:has-text('Lista')");
            await fitsPicker();
            await queryBoard("Parte 102");
            assert.equal(await page.locator(".boardOpen").count(), 1);
            await click(".boardFoot .odLink");
            assert.ok(page.url().endsWith("#trilha/" + cases[102].key));
            await page.locator(".eventItem").first().waitFor();
        }
    }
    // A marca de leitura atualiza o quadro sem abrir uma segunda gaveta atrás do documento.
    await page.route("**/studio/50/marcas", route => {
        assert.equal(route.request().method(), "PUT");
        assert.deepEqual(route.request().postDataJSON(), { ato: "d:50", lido: true });
        return route.fulfill({ json: { ok: true } });
    }, { times: 1 });
    await page.goto("http://localhost" + path + "#quadro/50");
    await click("#sheet .eventItem .headlineBtn");
    await page.locator(".docSheet").waitFor();
    await ready();
    const anotar = await acaoModo("Ver um Item", "Publicação do DJEN", "Anotar");
    await anotar.click();
    const descartar = await acaoModo("Registrar", "Nova Anotação", "Cancelar");
    await descartar.click();
    await page.locator("#sheet .eventItem").first().waitFor();

    // O formulário substitui o painel. Ao cancelar, a aba e o processo continuam selecionados.
    await click(".abasProcesso [data-aba=notes]");
    await click("#sheet button:has-text('Nova Anotação')");
    const voltar = await acaoModo("Registrar", "Nova Anotação", "Cancelar");
    await voltar.click();
    await page.locator("#sheet button:has-text('Nova Anotação')").waitFor();
    assert.equal(await page.locator(".abasProcesso [aria-pressed=true]").innerText(), "Notas");
    assert.ok(page.url().endsWith("#quadro/50"));
    await click("#world [data-node='51']");
    await page.locator("#sheet .eventItem").first().waitFor();
    assert.equal(await page.locator(".painelQuadro .kick").innerText(), cases[1].cnj);
    assert.equal(await page.locator(".abasProcesso [aria-pressed=true]").innerText(), "Trilha");
    await page.keyboard.press("Escape");
    await aguardarFechamento();
    assert.equal(await page.locator(".board.comGaveta").count(), 0);
    assert.ok(page.url().endsWith("#quadro"));
    assert.ok(await page.locator("[data-node='51']").evaluate(b => document.activeElement === b));

    // Cada total abre somente os processos daquela origem, inclusive a primeira OAB e partes homônimas.
    await page.setViewportSize({ width: 1366, height: 768 });
    await page.goto("http://localhost" + path + "#alertas");
    await page.locator('#appbar a[href="#alertas"][aria-current="page"]').waitFor();
    await page.locator(".sourcePage").waitFor();
    await click(".sourceTable tbody tr:first-child button");
    assert.equal(await page.innerText(".removeChip"), "OAB SP 123456");
    await click(".portfolioTools button:has-text('Filtros')");
    assert.equal(await page.inputValue("dialog.painelProcessos[open] select[name=origin]"), String(data.sources[0].key));
    await page.keyboard.press("Escape");
    await page.goBack();
    await click('[data-focus="sources-people"]');
    await click(".sourceTable tbody tr:first-child button");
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
    await click(".sourceTable tbody tr:last-child button");
    assert.equal(await page.locator(".removeChip img").count(), 0);
    assert.match(await page.innerText(".removeChip"), /<img/);
    assert.ok(await page.locator("#content").evaluate((el) => el.scrollWidth <= el.clientWidth + 1));
    await page.getByRole("button", { name: /Remover filtro de origem/ }).click();
    await ready();
    assert.equal(await page.locator(".removeChip").count(), 0);
    assert.ok(await page.locator(".casePages article").count() > 1);

    // Seleção, paginação por grupo, ausência de polos, escape de HTML e cópia sem usar o clipboard do host.
    await page.setViewportSize({ width: 1366, height: 768 });
    await page.goto("http://localhost" + path + "#quadro");
    await click(".boardName");
    await click(".boardChoice[aria-pressed=true]");
    await logo(".boardRef .symbolOnly");
    for (const text of ["Sem marca", "Imagem indisponível"]) {
        const badge = page.locator(".boardRef").filter({ hasText: text }).locator(".courtMark");
        await badge.locator("svg").waitFor({ state: "visible" });
        assert.equal(await badge.locator("img").count(), 0);
    }
    await click(".boardReturn");
    for (const [id, row] of [["boardGroups", ".boardChoice"], ["boardGroup", ".boardEntry"]]) {
        if (id === "boardGroup") await click(".boardChoice[aria-pressed=true]");
        const pages = page.locator("#" + id + " od-paginacao select");
        const first = page.locator(row).first();
        const before = await first.textContent();
        await pages.selectOption("2");
        await ready();
        assert.notEqual(await first.textContent(), before);
        await pages.selectOption("1");
        await ready();
        assert.equal(await first.textContent(), before);
    }
    await page.evaluate(() =>
        Object.defineProperty(navigator, "clipboard", {
            value: { writeText: async (text) => (window.copiedNumber = text) },
        }),
    );
    await click(".boardCopy");
    await page.waitForFunction(() => window.copiedNumber);
    assert.equal(await page.evaluate(() => window.copiedNumber), cases[0].cnj);
    await queryBoard("polo sem nome");
    await page.locator("#boardVazio").waitFor();
    await queryBoard(cases.at(-1).cnj);
    assert.match(await page.locator(".boardEntry").textContent(), /Partes não informadas/);
    await queryBoard("Luisa Ferreira");
    await click(".boardChoice");
    await click("#boardGo");
    assert.equal(await page.locator(".boardName span").textContent(), "Luísa Ferreira");
    assert.equal(await page.locator("#world .node.processo").count(), 1);
    await click(".boardName");
    await queryBoard("parceiro especial");
    assert.equal(await page.locator("#boardGroups img").count(), 0);
    assert.match(await page.locator("#boardGroups b").textContent(), /<img/);
    await queryBoard("");
    await page.keyboard.press("Escape");
    await page.locator("dialog.painelProcessos[open]").waitFor({ state: "detached" });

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
    await click(".sectionNav button:has-text('Quadro')");
    await page.waitForSelector("#world .node.root [data-avatar]");
    assert.deepEqual(await avatars(page.locator("#world .node.root")), ["PJ"]);
    await click(".boardName");
    const group = (name) => page.locator(".boardChoice").filter({ hasText: name });
    assert.deepEqual(await avatars(group("Horizonte da Serra")), ["PJ"]);
    assert.deepEqual(await avatars(group("Sofia Teixeira")), ["PF"]);
    assert.deepEqual(await avatars(group("Nome Ambíguo")), [null]);
    assert.deepEqual(await avatars(group("Luísa Ferreira")), [null]);
    await page.keyboard.press("Escape");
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
    assert.match(await page.locator(".extract").innerText(), /Inteiro teor do ato sintético/);
    for (const url of [path + "/atos", path + "/" + cases[0].key + "/detalhes", "/js/estudio-processos-caixa.js"])
        assert.equal(requests.filter((request) => request === url).length, 1, url);
    await click("#messageList od-paginacao [aria-label='Próxima página']");
    await page.locator(".msgMain").first().waitFor();
    assert.equal(await page.locator(".msgMain").count(), 6);
    await conferirDestaque(page.locator(".msg:not(.selected)").first(), ".msgMain", ".ib");
    await click(".msgMain");
    await page.locator(".readerBody .readActions").waitFor();
    assert.match(await page.locator(".readerBody").innerText(), /Parte 100/);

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
    assert.equal(await page.innerText('.sourceActions a.odBotao.principal[href="/app/vigilancia"]'), "Adicionar parte");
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
