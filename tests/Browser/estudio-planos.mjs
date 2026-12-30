import { larguras, temas } from "./cenarios.mjs";
import assert from "node:assert/strict";
import { execFileSync } from "node:child_process";
import { chromium } from "./Admin/playwright.mjs";
import { caminhoPublico, evidencias } from "../Frontend/support/caminhos.mjs";

// O Laravel da worktree desenha a tela. Assinar, trocar e cancelar são respondidos aqui: nada chega ao Asaas.
const saida = execFileSync("scripts/agente/container", ["env", "APP_URL=http://localhost", "php", "tests/Browser/estudio-planos.php"], { encoding: "utf8", maxBuffer: 2 ** 26 });
const linha = saida.split("\n").find((l) => l.startsWith("@@"));
assert.ok(linha, saida.slice(-1500));
const telas = JSON.parse(Buffer.from(linha.slice(2), "base64").toString());
const pasta = evidencias("estudio-planos");
const base = "http://localhost/app/planos?estudio=1";

async function abrir(browser, width, tema, nome) {
    const page = await browser.newPage({ viewport: { width, height: width === 390 ? 844 : 1000 }, hasTouch: width === 390, reducedMotion: "reduce" });
    page.setDefaultTimeout(8000);
    if (tema === "escuro") await page.addInitScript(() => localStorage.setItem("od-estudio-tema", "dark"));
    const erros = [], pedidos = [];
    page.on("pageerror", (e) => erros.push(e.message));
    const respostas = {
        "/app/assinatura": [{ status: 422, json: { error: "Documento inválido." } }, { json: { invoice_url: "https://exemplo.test/fatura", mensagem: "Fatura gerada." } }],
        "/app/assinatura/trocar": [{ json: { assinada: true, mensagem: "Assinatura feita e paga no cartão." } }],
        "/app/assinatura/cancelar": [{ json: { mensagem: "Assinatura cancelada. Os benefícios seguem até o fim do período." } }],
    };
    await page.route("**/*", (route) => {
        const pedido = route.request(), { pathname, origin } = new URL(pedido.url());
        if (pedido.method() === "POST" && respostas[pathname]) {
            pedidos.push([pathname, pedido.postDataJSON()]);
            return route.fulfill(respostas[pathname].shift() ?? { status: 500, json: {} });
        }
        if (pathname === "/app/planos") return route.fulfill({ contentType: "text/html", body: telas[nome] });
        if (origin === "http://localhost" && /^\/(js|css|binary_files|build)\//.test(pathname)) return route.fulfill({ path: caminhoPublico(pathname) });
        return route.abort();
    });
    await page.goto(base);
    await page.locator(".planoNome .odCategoria").waitFor();
    const foto = (passo) => page.screenshot({ path: `${pasta}/${nome}-${passo}-${width}-${tema}.png`, fullPage: passo.startsWith("tela") });
    const semSobra = async (onde) => assert.equal(await page.evaluate(() => document.documentElement.scrollWidth > innerWidth), false, `${onde} passa da largura`);
    return { page, erros, pedidos, foto, semSobra, gaveta: page.locator("dialog.gaveta[open]") };
}
const alvos = (page, seletor) => page.locator(seletor).evaluateAll((els) => els.filter((e) => e.checkVisibility()).map((e) => Math.round(e.getBoundingClientRect().height)));

async function testar(browser, width, tema) {
    const a = await abrir(browser, width, tema, "assinante");
    await a.semSobra("Planos");
    const alturas = await alvos(a.page, ".studioPlans article");
    assert.equal(alturas.length, 4);
    assert.equal(new Set(alturas).size, 1, "cards de alturas diferentes: " + alturas);
    assert.ok((await alvos(a.page, ".workspace :is(button, summary)")).every((h) => h >= 44));
    assert.equal(await a.page.locator('a[href$="/app/planos"]').count(), 0);
    await a.foto("tela");
    await a.page.getByRole("button", { name: "Investigação", exact: true }).click();
    assert.equal((await alvos(a.page, ".studioPlans article")).length, 3);
    assert.equal(await a.page.locator(".planoComparar").isVisible(), false);
    await a.foto("tela-investigacao");
    await a.page.getByRole("button", { name: "Jurídico", exact: true }).click();
    await a.page.locator(".planoComparar summary").click();
    await a.semSobra("Comparar Tudo");
    await a.foto("tela-comparar");

    await a.page.getByRole("button", { name: "Mudar para Escritório" }).click();
    await a.gaveta.getByText("De Profissional para").waitFor();
    assert.match(await a.gaveta.locator(".planoMuda").innerText(), /Consultas por Dia\s+25\s+75/);
    assert.match(await a.gaveta.innerText(), /Os 12 dias que faltam do Profissional não são descontados/);
    await a.foto("conferir");
    await a.gaveta.getByRole("radio", { name: /Uma Vez por Ano/ }).click();
    assert.match(await a.gaveta.locator(".planoTotal").innerText(), /3\.564,00/);
    await a.page.keyboard.press("ArrowUp");
    assert.match(await a.gaveta.locator(".planoTotal").innerText(), /297,00/);
    await a.gaveta.getByRole("button", { name: "Continuar" }).click();
    await a.foto("pagar");
    await a.gaveta.getByRole("radio", { name: /Pix, Boleto/ }).click();
    assert.equal(await a.gaveta.locator(".pe [type=submit]").innerText(), "Gerar Fatura");
    await a.gaveta.getByRole("radio", { name: /4821/ }).click();
    assert.deepEqual(a.pedidos, [], "nada é cobrado antes de Pagar");
    await a.gaveta.getByRole("button", { name: /^Pagar/ }).click();
    await a.gaveta.getByText("Você Está no Escritório").waitFor();
    assert.deepEqual(a.pedidos, [["/app/assinatura/trocar", { plano: "escritorio", ciclo: "mensal", pagamento: "cartao_salvo" }]]);
    await a.foto("pronto");
    await Promise.all([a.page.waitForEvent("load"), a.gaveta.getByRole("button", { name: "Fechar", exact: true }).click()]);

    await a.page.getByRole("button", { name: "Cancelar Assinatura" }).click();
    await a.gaveta.getByText("Cancelar o Profissional?").waitFor();
    await a.foto("cancelar");
    await a.gaveta.getByRole("button", { name: "Manter Plano" }).click();
    assert.equal(a.pedidos.length, 1, "Manter Plano não cancela");
    await a.page.getByRole("button", { name: "Cancelar Assinatura" }).click();
    await a.gaveta.getByRole("button", { name: "Cancelar Plano" }).click();
    await a.gaveta.getByText("Nada Mais Será Cobrado").waitFor();
    assert.equal(a.pedidos[1][0], "/app/assinatura/cancelar");
    assert.deepEqual(a.erros, []);
    await a.page.close();

    const g = await abrir(browser, width, tema, "gratuito");
    assert.equal(await g.page.locator("[data-cancelar-plano], .studioPlans [aria-current]").count(), 0);
    await g.foto("tela");
    await g.page.getByRole("button", { name: "Assinar Essencial" }).click();
    assert.doesNotMatch(await g.gaveta.innerText(), /descontad/);
    await g.gaveta.getByRole("button", { name: "Continuar" }).click();
    await g.gaveta.getByLabel("CPF ou CNPJ de Quem Paga").fill("111");
    await g.gaveta.getByRole("button", { name: "Gerar Fatura" }).click();
    await g.gaveta.getByText("Documento inválido.").waitFor();
    await g.gaveta.getByLabel("CPF ou CNPJ de Quem Paga").fill("529.982.247-25");
    await g.gaveta.getByRole("button", { name: "Gerar Fatura" }).click();
    const pagar = g.gaveta.getByRole("link", { name: "Abrir Pagamento" });
    assert.equal(await pagar.getAttribute("href"), "https://exemplo.test/fatura");
    assert.deepEqual(g.pedidos.at(-1), ["/app/assinatura", { plano: "essencial", ciclo: "mensal", pagamento: "fatura", documento: "529.982.247-25" }]);
    await g.foto("fatura");
    assert.deepEqual(g.erros, []);
    await g.page.close();
}

const browser = await chromium.launch({ executablePath: process.env.CHROMIUM_PATH });
try {
    await Promise.all(larguras([390, 1440]).flatMap((width) => temas(["claro", "escuro"]).map((tema) => testar(browser, width, tema))));
    console.log("Planos do Estúdio: ok");
} finally {
    await browser.close();
}
