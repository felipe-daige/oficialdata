import { larguras, temas } from "./cenarios.mjs";
import assert from "node:assert/strict";
import { spawn } from "node:child_process";
import { createInterface } from "node:readline";
import { chromium } from "./Admin/playwright.mjs";
import { caminhoPublico, evidencias } from "../Frontend/support/caminhos.mjs";
import { separadoresVisiveis } from "./estudio-componentes.mjs";

// O Laravel da worktree recebe os cliques. A fixture recusa qualquer outra rota.
const servidor = spawn("scripts/agente/container", [
    "env", "LOG_CHANNEL=stderr", "LOG_LEVEL=error", "APP_URL=http://localhost",
    "php", "tests/Browser/estudio-relatorios.php",
], { stdio: ["pipe", "pipe", "inherit"] });
const fim = new Promise(resolve => servidor.once("close", resolve));
const linhas = createInterface({ input: servidor.stdout })[Symbol.asyncIterator]();
const pasta = evidencias("estudio-relatorios");
const url = "http://localhost/app/relatorios/historico?estudio=1";
const nomes = { "11222333000181": "Atlas Comercio de Alimentos LTDA", "11444777000161": "HORIZONTE LOGISTICA LTDA" };
let fila = Promise.resolve();
function enviar(metodo, destino = "", dados = {}) {
    const resposta = fila.then(async () => {
        servidor.stdin.write(JSON.stringify([metodo, destino, dados]) + "\n");
        let linha;
        do {
            linha = await linhas.next();
        } while (!linha.done && !linha.value.trim());
        assert.ok(!linha.done, "O Laravel terminou sem responder a " + destino);
        return JSON.parse(linha.value);
    });
    fila = resposta.catch(() => {});
    return resposta;
}

async function testar(browser, width, tema) {
    await enviar("reiniciar");
    const celular = width === 390;
    const height = celular ? 844 : 900;
    const page = await browser.newPage({ viewport: { width, height }, hasTouch: celular, reducedMotion: "reduce" });
    page.setDefaultTimeout(20000);
    if (tema === "escuro") await page.addInitScript(() => localStorage.setItem("od-estudio-tema", "dark"));
    const erros = [];
    let previas = 0, execucoes = 0;
    page.on("pageerror", erro => erros.push(erro.message));
    await page.route("**/*", async route => {
        const req = route.request();
        const { pathname, search } = new URL(req.url());
        if (/^\/(css|js|images|binary_files|fonts)\//.test(pathname)) {
            return route.fulfill({ path: caminhoPublico(pathname) });
        }
        if (pathname === "/app/investigacao/estudio/alvos/previa") {
            // A consulta grátis do cadastro fica fora: só o nome que ela devolveria.
            previas++;
            const valor = req.postDataJSON().valor.replace(/\D/g, "");
            return route.fulfill({ json: { empresa: { razao_social: nomes[valor] } } });
        }
        if (!pathname.startsWith("/app/relatorios/historico") && !pathname.startsWith("/app/consultas/kyc-empresa")) return route.abort();
        const html = req.method() === "GET";
        let dados = {};
        if (req.method() === "POST") {
            assert.ok(req.headers()["x-csrf-token"]);
            dados = req.postDataJSON();
        }
        if (pathname.endsWith("/executar")) execucoes++;
        const { status, body } = await enviar(req.method(), pathname + search, dados);
        if (status !== 200) erros.push([pathname, status, body.slice(0, 350)]);
        return route.fulfill({
            status, contentType: html ? "text/html; charset=UTF-8" : "application/json",
            body: body.replaceAll("https://oficialdata.com.br", "http://localhost"),
        });
    });
    async function print(nome) {
        await page.evaluate(() => document.fonts.ready);
        await page.screenshot({ path: pasta + "/" + nome + "-" + tema + "-" + width + ".png", animations: "disabled" });
        const overflow = await page.evaluate(() => document.documentElement.scrollWidth - innerWidth);
        assert.ok(overflow <= 1, nome + " excedeu " + overflow + " px");
        // Nada quebra linha nem corta rótulo, selo, preço ou botão. O detalhe de um processo ou cobrança
        // pode encurtar, com o texto inteiro no title.
        const cortados = await page.locator(".selo, .rot:not(.chkItemBloco .rot), .relCard h3, .chkFaixa strong, .chkFaixa span span, .relPreco .dado, .relPe a, .relMeus .odPilula, .chkContador, .chkValores dd, .pe button")
            .evaluateAll(els => els.filter(el => el.checkVisibility() && el.scrollWidth > el.clientWidth + 1).map(el => el.innerText));
        assert.deepEqual(cortados, [], nome);
        const pequenos = await page.locator(".relPedir *, .relMeus *, .chkConteudo *, .chkGaveta *").evaluateAll(els => els
            .filter(el => el.checkVisibility() && [...el.childNodes].some(n => n.nodeType === 3 && n.textContent.trim()))
            .filter(el => (f => f > 0 && f < 14)(parseFloat(getComputedStyle(el).fontSize))).map(el => el.innerText.slice(0, 40)));
        assert.deepEqual(pequenos, [], nome + " tem texto menor que 14 px");
        // O título da aba vem do painel comum do Estúdio, igual em todas as telas.
        assert.deepEqual((await separadoresVisiveis(page, nome)).filter(t => !t.endsWith(" · OficialData")), []);
    }
    const pedidos = page.locator(".relPedidos .relPedido");

    await page.goto(url);
    await page.locator(".relCards").waitFor();
    assert.equal(await page.locator("body.dark").count(), Number(tema === "escuro"));
    const cards = page.locator(".relCard");
    assert.deepEqual(await cards.locator("h3").allInnerTexts(),
        ["Checagem de Empresa", "Essencial", "Completo", "Busca de Bens", "Compra de Imóvel", "Inquilino"]);
    const checagem = cards.first();
    if (!celular) assert.match(await checagem.innerText(), /Novo/);
    assert.match(await checagem.innerText(), /Por Empresa\s+R\$\s2,90/);
    if (!celular) assert.match(await checagem.innerText(), /Até 5 Min/);
    assert.equal(await pedidos.count(), 7);
    assert.deepEqual((await pedidos.locator(".relEstado").allInnerTexts()).map(t => t.trim()),
        ["1 de 2 Prontas", "Em Andamento", "Com Apontamentos", "Alto Risco", "Sem Apontamentos", "Pronto", "Atenção"]);
    await print("pagina");
    await page.locator("#pedidos").evaluate(el => el.scrollIntoView());
    await print("pedidos");

    await Promise.all([page.waitForURL(/situacao=apontamentos/), page.locator(".relMeus .odPilulas").getByText("Com Apontamentos").click()]);
    assert.equal(await pedidos.count(), 3);
    assert.equal(await page.locator('.relMeus .odPilula[aria-current="true"]').innerText(), "Com Apontamentos");
    await page.locator(".relBusca input[name=busca]").fill("lima distribuidora");
    await Promise.all([page.waitForURL(/busca=lima/), page.locator(".relBusca input[name=busca]").press("Enter")]);
    assert.equal(await pedidos.count(), 1);
    assert.match(await pedidos.innerText(), /Checagem de 3 Empresas/);
    await page.locator(".relBusca input[name=busca]").fill("ninguém com esse nome");
    await Promise.all([page.waitForURL(/busca=ningu/), page.locator(".relBusca input[name=busca]").press("Enter")]);
    await page.getByRole("heading", { name: "Nenhum Pedido Encontrado" }).waitFor();

    // A Checagem abre na gaveta, sem sair da tela.
    await page.goto(url);
    const pedir = page.getByRole("link", { name: "Pedir Checagem de Empresa" });
    await pedir.click();
    const gaveta = page.locator("dialog.gaveta[open]");
    await gaveta.locator(".chkGaveta").waitFor();
    assert.equal(await gaveta.locator(".gt h2").innerText(), "Checagem de Empresa");
    const botao = gaveta.locator(".pe button.primary, .pe button").last();
    assert.match(await botao.innerText(), /Cole ao Menos um CNPJ/);
    await gaveta.locator("#chkCnpj").fill("11.222.333/0001-81; 11444777000161");
    await gaveta.locator("#chkCnpj").press("Enter");
    await gaveta.locator(".chkEmpresas li").nth(1).waitFor();
    await gaveta.getByText("HORIZONTE LOGISTICA LTDA", { exact: true }).waitFor();
    await page.waitForFunction(() => /^Checar 2 Empresas, R\$\s5,80$/.test(document.querySelector("dialog.gaveta[open] .pe button:last-of-type")?.innerText.trim()));
    assert.equal(previas, 2);
    assert.match(await gaveta.innerText(), /Processos em 38 Tribunais/);
    assert.match(await gaveta.innerText(), /Pronto em Até 5 Minutos ou o Valor Volta/);
    const medidas = await gaveta.evaluate(el => ({ largura: Math.round(el.getBoundingClientRect().width),
        excesso: el.querySelector(".corpo").scrollWidth - el.querySelector(".corpo").clientWidth }));
    assert.ok(medidas.excesso <= 1, JSON.stringify(medidas));
    if (!celular) assert.ok(medidas.largura <= 560, JSON.stringify(medidas));
    await print("gaveta");
    await gaveta.locator(".chkEmpresas li").first().locator("[data-tirar]").click();
    await page.waitForFunction(() => /^Checar 1 Empresa, R\$\s2,90$/.test(document.querySelector("dialog.gaveta[open] .pe button:last-of-type")?.innerText.trim()));
    await Promise.all([page.waitForURL(/\/app\/consultas\/kyc-empresa\/\d+$/), botao.dblclick()]);
    assert.equal(execucoes, 1);
    await page.locator(".chkConteudo").waitFor();
    assert.equal((await enviar("contar")).lotes, 4);
    assert.match(await page.locator(".chkContador[data-tom=and]").innerText(), /1/);
    assert.match(await page.locator(".chkTopo").innerText(), /Laudo ao Terminar/);

    // O lote pronto: contagem, lista e o detalhe da empresa.
    await page.getByRole("link", { name: "Voltar para Relatórios" }).click();
    await page.waitForURL(/historico\?estudio=1/);
    await Promise.all([page.waitForURL(/kyc-empresa\/\d+$/), pedidos.filter({ hasText: "Checagem de 3 Empresas" }).click()]);
    const contadores = page.locator(".chkContador");
    assert.deepEqual((await contadores.allTextContents()).map(t => t.replace(/\s+/g, " ").trim()),
        ["Com Apontamentos 1", "Sem Apontamentos 1", "Incompleta, Valor Devolvido 1", "Checando Agora 0"]);
    assert.match(await page.locator(".chkValores").innerText(), /R\$\s8,70[\s\S]*R\$\s0,74/);
    assert.equal(await page.locator("[data-laudo]").innerText(), "Baixar os Laudos");
    const detalhe = page.locator(".chkDetalhe");
    assert.match(await detalhe.innerText(), /Atlas Comercio de Alimentos LTDA/);
    assert.match(await detalhe.innerText(), /2 Inscrições, R\$\s48\.210,37/);
    assert.match(await detalhe.innerText(), /Execução de Título Extrajudicial/);
    await print("resultado");
    const norte = page.locator(".chkItem").filter({ hasText: "Norte" });
    await norte.click();
    await page.waitForURL(/empresa=p\d+/);
    await detalhe.getByText("Norte Servicos de Engenharia LTDA").waitFor();
    assert.match(await detalhe.innerText(), /Fonte sem Resposta, Valor Devolvido/);
    assert.equal(await norte.getAttribute("aria-current"), "true");
    await print("resultado-incompleta");

    // O lote em curso: a empresa ainda checando e os blocos que faltam.
    await page.goto(url);
    await Promise.all([page.waitForURL(/kyc-empresa\/\d+$/), pedidos.filter({ hasText: "Checagem de 2 Empresas" }).click()]);
    await page.locator(".chkItem").filter({ hasText: "Vale Agro" }).click();
    await detalhe.getByText("Vale Agro Participacoes SA").waitFor();
    assert.match(await detalhe.innerText(), /Consultando/);
    assert.match(await page.locator(".chkTopo").innerText(), /Laudo ao Terminar/);
    await print("resultado-checando");

    assert.deepEqual(erros, []);
    await page.close();
    console.log("Relatórios", width, tema, "OK");
}

let browser;
try {
    assert.equal((await linhas.next()).value, "pronto");
    browser = await chromium.launch({ executablePath: process.env.CHROMIUM_PATH });
    for (const width of larguras([1440, 390])) {
        for (const tema of temas(["claro", "escuro"])) await testar(browser, width, tema);
    }
    console.log(pasta);
} finally {
    await browser?.close();
    await fila;
    servidor.stdin.end();
    assert.equal(await fim, 0);
}
