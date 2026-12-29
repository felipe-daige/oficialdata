import { larguras, temas } from "./cenarios.mjs";
import assert from "node:assert/strict";
import { execFileSync } from "node:child_process";
import { mkdirSync, readFileSync } from "node:fs";
import { chromium } from "./Admin/playwright.mjs";
import { amostras } from "./estudio-amostras.mjs";
import { componentes, justificar } from "./estudio-componentes.mjs";

function painelBlade() {
    if (process.env.ESTUDIO_CONSUMO) return JSON.parse(readFileSync(process.env.ESTUDIO_CONSUMO, "utf8"));
    const log = execFileSync("scripts/agente/container", [
        "env", "ESTUDIO_CONSUMO=1", "./vendor/bin/pest", "tests/Feature/Consultas/FranquiaNaTelaTest.php",
        "--filter=exemplo do painel", "--compact",
    ], { encoding: "utf8" });
    return JSON.parse(log.match(/^ESTUDIO_CONSUMO (.*)$/m)[1]);
}

const dados = amostras();
const html = componentes(readFileSync("resources/views/autenticado/investigacao/estudio.blade.php", "utf8"), painelBlade())
    .replace(/{{.*?}}/g, "test").replace('data-saldo="test"', 'data-saldo="128.70"');
const base = "/app/investigacao/estudio";
const capturas = process.env.ESTUDIO_CAPTURAS;
if (capturas) mkdirSync(capturas, { recursive: true });
const browser = await chromium.launch({ executablePath: process.env.CHROMIUM_PATH });
const cota = (eixo, restante, limite) => ({ eixo, restante, limite });

async function conferir(width, height, tema) {
    const celular = width === 390;
    const page = await browser.newPage({ viewport: { width, height }, hasTouch: celular, locale: "pt-BR" });
    const erros = [], consultas = [];
    let leituras = 0;
    page.on("pageerror", e => erros.push(e.message));
    await page.route("**/*", route => {
        const req = route.request();
        const { hostname, pathname, searchParams } = new URL(req.url());
        const json = body => route.fulfill({ json: body });
        if (hostname !== "localhost") { erros.push(hostname); return route.abort(); }
        if (pathname === base) return route.fulfill({ contentType: "text/html", body: html });
        if (/^\/(js|css|images|binary_files)\//.test(pathname)) return route.fulfill({ path: "public" + pathname });
        if (pathname === "/favicon.ico") return route.abort();
        if (pathname === base + "/inicio") return json({ casos: [], voltar: [], mudancas: [], atalhos: {} });
        if (pathname === base + "/lista") return json(searchParams.has("modo") ? dados.casos : dados.lista);
        if (pathname === base + "/sincronizar") return json(dados.sincronizar);
        if (pathname === base + "/consultas" && searchParams.get("modo") === "atalhos")
            return json({ ...dados.atalhos, precoNome: 4.9, cotaNome: null,
                itens: [{ chave: "busca_cpf_por_nome", nome: "CPF pelo Nome", valor: 4.9, estado: "disponivel", disponivel: true }] });
        if (pathname === "/app/consultas/alvos/descobrir-nome") {
            consultas.push(req.postDataJSON());
            return json({ success: true, candidatos: [], novo_saldo_reais: 123.80 });
        }
        if (pathname === base + "/consultas" && searchParams.get("modo") === "consumo" && req.method() === "GET") {
            leituras++;
            return json({ saldo: 123.80, cotas: [cota("consultas", 7, 8), cota("especiais", 8, 10)] });
        }
        erros.push(pathname);
        return route.abort();
    });
    const plano = page.locator("#rail .studioPlan");
    const abrir = page.locator("#studioTypes");
    const painel = page.locator("#studioDetails");
    const anel = page.locator((celular ? "#menu" : "#rail") + " .studioRing");
    const cotaDe = eixo => painel.locator(`[data-franquia="${eixo}"]`);
    const alterar = valores => page.evaluate(cotas => cotas.forEach(window.atualizarSaldoCota), valores);
    const cor = () => anel.locator("circle").last().evaluate(el => getComputedStyle(el).stroke);
    async function foto(estado) {
        await page.evaluate(() => document.fonts.ready);
        const excessos = await plano.evaluate(el => [...el.querySelectorAll("button, a, .studioQuotaLabel, .seloConsumo, od-relogio-cota")]
            .filter(e => e.getClientRects().length && e.scrollWidth > e.clientWidth + 1).map(e => e.textContent.trim()));
        assert.deepEqual(excessos, [], estado);
        if (capturas) await page.screenshot({
            path: `${capturas}/barra-${estado}-${width}x${height}-${tema}.png`, animations: "disabled",
        });
    }
    try {
        await page.goto("http://localhost" + base + "#inicio", { waitUntil: "domcontentloaded", timeout: 90000 });
        await page.locator(".goals").waitFor();
        if (tema === "escuro") await page.click("#theme");
        assert.equal(await page.locator("body.dark").count(), Number(tema === "escuro"));
        if (!celular) await page.mouse.move(width / 2, 240);
        await anel.waitFor();
        assert.equal(await anel.locator("text").textContent(), "38");
        assert.equal(await anel.locator("circle").last().getAttribute("stroke-dasharray"), "95 100");
        assert.match(await anel.locator("..").getAttribute("aria-label"), /Plano Escritório, 38 de 40 livres no plano, saldo R\$\s128,70/);
        if (!celular) assert.equal((await page.locator("#rail").boundingBox()).width, 64);
        const normal = await cor();
        await foto("recolhida");

        if (celular) await page.click("#menu");
        else await page.hover("#brand");
        await abrir.waitFor();
        assert.equal(await plano.locator(".studioPlanLink").getAttribute("href"), "/app/investigacao/estudio#conta/saldo");
        assert.equal(await plano.locator(".studioTotal").innerText(), "38 de 40");
        assert.equal(await plano.locator(".studioAvailable").innerText(), "Livres no Plano");
        assert.match(await plano.locator(".studioBalance").innerText(), /Saldo R\$\s128,70/);
        assert.equal(await abrir.innerText(), "Ver por Tipo");
        assert.ok(await painel.isHidden());
        await foto("fechada");

        await abrir.click();
        assert.equal(await abrir.innerText(), "Mostrar Menos");
        assert.equal(await abrir.getAttribute("aria-expanded"), "true");
        assert.deepEqual(await painel.locator(".studioQuotaLabel").allInnerTexts(), [
            "Consultas Hoje", "Cartório Hoje", "Localizações Hoje", "Crédito no Ciclo", "Especiais no Mês",
        ]);
        // Cada tipo leva o selo da plataforma com as usadas sobre o total (24/12/2026).
        assert.deepEqual(await painel.locator(".seloConsumo .seloApoio").allInnerTexts(), ["0/8", "0/8", "0/8", "1/6", "1/10"]);
        assert.equal(await cotaDe("consultas").locator(".seloConsumo").getAttribute("title"), "0 de 8 Usadas Hoje");
        assert.equal(await painel.locator(".studioTrack").count(), 0);
        assert.match(await cotaDe("consultas").locator("od-relogio-cota").innerText(), /^Renova em \d+ h \d+ min \(00:00\)$/);
        assert.equal(await painel.getByRole("link", { name: "Ver Plano e Saldo" }).getAttribute("href"), "/app/investigacao/estudio#conta/saldo");
        assert.ok(await painel.evaluate(e => {
            const r = e.getBoundingClientRect();
            return r.y >= 0 && r.bottom < e.parentElement.getBoundingClientRect().top && e.scrollHeight <= e.clientHeight + 1;
        }));
        await foto("aberta");
        await painel.locator("a").focus();
        await page.keyboard.press("Escape");
        assert.ok(await painel.isHidden() && await abrir.evaluate(b => b.matches(":focus-visible")));
        assert.equal(await painel.locator("od-relogio-cota").count(), 0);
        await abrir.click();
        await page.mouse.click(width - 8, height - 20);
        assert.ok(await painel.isHidden() && await abrir.evaluate(b => b.matches(":focus")), "Devolver foco no clique fora");

        await alterar([cota("consultas", 1, 8), cota("especiais", 2, 10)]);
        assert.equal(await plano.locator(".studioTotal").innerText(), "24 de 40");
        assert.equal(await plano.locator(".studioLimit").innerText(), "Consultas de Hoje no Fim");
        assert.equal(await abrir.innerText(), "Ver por Tipo, 2 no Fim");
        await foto("pouca-cota");
        await abrir.click();
        assert.deepEqual(await painel.locator(".studioQuotaLow").evaluateAll(els => els.map(el => el.dataset.franquia)), ["consultas", "especiais"]);
        assert.equal(await cotaDe("especiais").locator(".seloConsumo.seloFim .seloApoio").innerText(), "8/10");
        await foto("alertas");
        await abrir.click();
        await alterar([cota("consultas", 0, 8)]);
        assert.match(await plano.locator(".studioLimit").innerText(), /Consultas de Hoje Acabaram\s*Volta em \d\d:\d\d:\d\d \(00:00\)/);
        await foto("esgotada");
        if (celular) {
            await page.setViewportSize({ width: 667, height: 320 });
            await abrir.click();
            await painel.locator("a").scrollIntoViewIfNeeded();
            assert.ok(await painel.evaluate(el => el.getBoundingClientRect().top >= 0 && el.getBoundingClientRect().bottom <= innerHeight));
            await abrir.click();
            await page.setViewportSize({ width, height });
            await page.keyboard.press("Escape");
        } else await page.mouse.move(width / 2, 240);
        await anel.waitFor();
        assert.equal(await plano.locator("od-relogio-cota").count(), 0, "Não conte segundos na barra recolhida");
        assert.notEqual(await cor(), normal);
        assert.equal(await anel.locator("text").textContent(), "23");
        assert.match(await anel.locator("..").getAttribute("aria-label"), /23 de 40.*2 no Fim/);
        await foto("anel-ambar");
        assert.equal(leituras, 0);

        // O fluxo de nome encerra sem lote. O POST e a leitura são interceptados acima.
        await page.evaluate(() => estudioAcervo.alvos.direta(3));
        const g = page.locator("dialog.gaveta[open]");
        await g.locator("#sp").fill("Marina Teles");
        await justificar(g);
        await g.locator("#sendOrder:enabled").click();
        await g.locator("#concluir").click();
        await page.waitForFunction(() => document.querySelector(".studioTotal b").textContent === "36");
        assert.equal(consultas.length, 1);
        assert.equal(consultas[0].preco_confirmado, 4.9);
        assert.equal(leituras, 1);
        assert.match(await plano.locator(".studioBalance b").textContent(), /123,80/);
        assert.equal(await anel.locator("text").textContent(), "36");
        assert.equal(await cor(), normal);
        assert.equal(await plano.locator(".studioLimit od-relogio-cota").count(), 0);
        assert.deepEqual(erros, []);
        console.log("Consumo, alertas, anel, foco e atualização após consulta", width, tema, "OK");
    } catch (e) {
        console.error(width, tema, erros);
        if (capturas) await page.screenshot({ path: capturas + "/falha-barra.png" });
        throw e;
    } finally {
        await page.close();
    }
}

try {
    for (const [width, height] of larguras([[1440, 900], [390, 844]]))
        for (const tema of temas(["claro", "escuro"])) await conferir(width, height, tema);
} finally {
    await browser.close();
}
