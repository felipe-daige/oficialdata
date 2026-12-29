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
function enviar(metodo, destino = "", dados = {}, portao = "ninguem") {
    const resposta = fila.then(async () => {
        servidor.stdin.write(JSON.stringify([metodo, destino, dados, portao]) + "\n");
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
    await page.getByText("Nenhum Pedido Encontrado", { exact: true }).waitFor();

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

// Uma página do Estúdio com o portão do Conhecer aberto, alimentada pelo Laravel da worktree.
async function abrirConhecer(browser, width, tema, { portao = "admin", segurar } = {}) {
    const page = await browser.newPage({ viewport: { width, height: width === 390 ? 844 : 900 }, hasTouch: width === 390, reducedMotion: "reduce" });
    page.setDefaultTimeout(10000);
    if (tema === "escuro") await page.addInitScript(() => localStorage.setItem("od-estudio-tema", "dark"));
    const erros = [], pedidos = [], orcamentos = [], tela = { portao };
    page.on("pageerror", erro => erros.push(erro.message));
    await page.route("**/*", async route => {
        const req = route.request();
        const { pathname, search } = new URL(req.url());
        if (/^\/(css|js|images|binary_files|fonts)\//.test(pathname)) return route.fulfill({ path: caminhoPublico(pathname) });
        if (/^\/app\/relatorios\/\d+\/resultado$/.test(pathname)) return route.fulfill({ contentType: "text/html", body: "<title>resultado</title>" });
        if (pathname === "/app/investigacao/estudio/alvos/previa") return route.fulfill({ json: { existente: { id: 1, nome: "MARINA TELES ANDRADE" } } });
        if (!pathname.startsWith("/app/relatorios")) return route.abort();
        const html = req.method() === "GET";
        const dados = html ? {} : req.postDataJSON();
        if (pathname === "/app/relatorios") pedidos.push(dados);
        if (pathname.endsWith("/orcamento")) orcamentos.push(dados);
        await segurar?.(pathname, dados);
        const { status, body } = await enviar(req.method(), pathname + search, dados, tela.portao);
        if (![200, 422].includes(status)) erros.push([pathname, status, body.slice(0, 600)]);
        return route.fulfill({ status, contentType: html ? "text/html; charset=UTF-8" : "application/json", body: body.replaceAll("https://oficialdata.com.br", "http://localhost") })
            .catch(() => {});
    });
    await page.goto(url);
    assert.deepEqual(erros, []);
    await page.locator(".conCard").first().waitFor();
    const gaveta = page.locator("dialog.gaveta[open]");
    async function conferir(nome, pagina = false) {
        await page.evaluate(() => Promise.all([document.fonts.ready, ...[...document.images].filter(i => !i.complete).map(i => new Promise(f => { i.onload = i.onerror = f; }))]));
        await page.screenshot({ path: `${pasta}/8-${nome}-${tema}-${width}.png`, animations: "disabled", fullPage: pagina });
        const problemas = await page.evaluate(() => {
            const visivel = el => el.checkVisibility({ opacityProperty: true, visibilityProperty: true });
            const raiz = document.querySelector("dialog.gaveta[open]") || document;
            const textos = [...raiz.querySelectorAll(".conFiltro *, .conOferta *, .conBreve *, .conRecebe *, .conGaveta *, .conPe *, .gt *")]
                .filter(el => visivel(el) && !el.closest(".es-leitor") && [...el.childNodes].some(n => n.nodeType === 3 && n.textContent.trim()));
            return {
                // O botão principal fica a 12 px de baixo e encostado na margem direita do rodapé.
                rodape: (pe => {
                    if (!pe) return "";
                    const fora = pe.getBoundingClientRect(), botao = pe.querySelector(".precoPrincipal").getBoundingClientRect();
                    const direita = fora.right - botao.right, baixo = fora.bottom - botao.bottom;
                    return baixo < 10 || direita > 26 || direita < 10 ? `${direita} ${baixo}` : "";
                })(raiz.querySelector(".pe:has(.conPe)")),
                lateral: Math.max(0, document.documentElement.scrollWidth - innerWidth, ...[...raiz.querySelectorAll(".corpo")].map(c => c.scrollWidth - c.clientWidth)),
                pequenos: textos.filter(el => (t => t > 0 && t < 14)(parseFloat(getComputedStyle(el).fontSize))).map(el => el.textContent.trim().slice(0, 40)),
                cortados: textos.filter(el => el.scrollWidth > el.clientWidth + 1 && getComputedStyle(el).display !== "inline").map(el => el.textContent.trim().slice(0, 60)),
                separadores: textos.filter(el => /—| · /.test(el.textContent)).map(el => el.textContent.trim()),
                fora: textos.filter(el => { const r = el.getBoundingClientRect(); return r.right > innerWidth + 1 || r.left < -1; }).map(el => el.textContent.trim().slice(0, 40)),
            };
        });
        assert.deepEqual(problemas, { rodape: "", lateral: 0, pequenos: [], cortados: [], separadores: [], fora: [] }, `${nome} ${width} ${tema}`);
        assert.ok(!/\btaxa\b/i.test(await page.locator(".conOferta, .conGaveta").first().innerText()));
    }
    return { page, gaveta, erros, pedidos, orcamentos, conferir, tela };
}
const visiveis = async lista => (await lista.evaluateAll(els => els.filter(el => el.checkVisibility()).map(el => el.querySelector("h3, .conNome").textContent)));
const passo = (gaveta, texto) => gaveta.locator(".kick").getByText(texto, { exact: true }).waitFor();
const acao = gaveta => gaveta.locator(".conPe .precoPrincipal");

async function testarPaginaConhecer(browser, width, tema) {
    const celular = width === 390;
    const { page, gaveta, erros, conferir } = await abrirConhecer(browser, width, tema);
    const cards = page.locator(".conCard"), linhas = page.locator(".conLinha");
    const medir = lista => lista.evaluateAll(els => [...new Set(els.map(el => { const r = el.getBoundingClientRect(); return Math.round(r.width) + "x" + Math.round(r.height); }))]);
    assert.deepEqual(await visiveis(cards), ["Conhecer Empresa", "Conhecer Pessoa", "Encontrar Bens", "Conhecer Imóvel"]);
    assert.deepEqual(await visiveis(linhas), ["Contratar Fornecedor", "Aprovar Inquilino", "Cobrar Devedor", "Checagem de Empresa"]);
    for (const lista of [cards, linhas]) {
        const medidas = await medir(lista);
        assert.equal(medidas.length, 1, medidas.join());
        assert.ok(medidas[0].endsWith(lista === cards && !celular ? "x544" : "x96"), medidas[0]);
    }
    if (celular) {
        // O dedo sobre a linha não a cobre com a cor do botão.
        await cards.nth(2).locator(".conPedir").hover();
        assert.equal(await cards.nth(2).locator(".conPedir").evaluate(el => getComputedStyle(el).backgroundColor), "rgba(0, 0, 0, 0)");
        await page.mouse.move(0, 0);
        const ordem = await page.locator(".conCard, .conLinha").evaluateAll(els => els.map(el => [el.getBoundingClientRect().top, el.querySelector("h3, .conNome").textContent]).sort((a, b) => a[0] - b[0]).map(x => x[1]));
        assert.deepEqual(ordem.slice(0, 7), ["Conhecer Empresa", "Conhecer Pessoa", "Conhecer Imóvel", "Contratar Fornecedor", "Aprovar Inquilino", "Cobrar Devedor", "Encontrar Bens"]);
    }
    assert.match(await cards.first().innerText(), /R\$\s39(?!,)/);
    if (!celular) assert.match(await cards.first().innerText(), /\+ R\$\s15 com crédito/);
    await conferir("pagina", true);

    const filtrar = async (nome, esperado, situacoes) => {
        await page.locator(".conFiltro").getByRole("button", { name: nome }).click();
        assert.deepEqual(await visiveis(cards), esperado, nome);
        assert.deepEqual(await visiveis(linhas), situacoes, nome);
        assert.deepEqual(await page.locator('.conFiltro [aria-pressed="true"]').allInnerTexts(), [nome]);
    };
    await filtrar("Empresa", ["Conhecer Empresa", "Encontrar Bens"], ["Contratar Fornecedor", "Cobrar Devedor", "Checagem de Empresa"]);
    await filtrar("Imóvel", ["Conhecer Imóvel"], []);
    assert.ok(!(await page.locator(".conBreve").isVisible()));
    await filtrar("Pessoa", ["Conhecer Pessoa", "Encontrar Bens"], ["Aprovar Inquilino", "Cobrar Devedor"]);
    await conferir("filtro-pessoa");
    // Com o filtro em Pessoa, Cobrar Devedor e o exemplo são de uma pessoa.
    await linhas.filter({ hasText: "Cobrar Devedor" }).click();
    await gaveta.getByText("Quem É Esta Pessoa para Você?").waitFor();
    assert.equal(await gaveta.locator("[name=conRelacao]:checked").inputValue(), "devedor");
    await page.keyboard.press("Escape");
    await gaveta.waitFor({ state: "detached" }).catch(() => gaveta.waitFor({ state: "hidden" }));
    await filtrar("Todos", ["Conhecer Empresa", "Conhecer Pessoa", "Encontrar Bens", "Conhecer Imóvel"], ["Contratar Fornecedor", "Aprovar Inquilino", "Cobrar Devedor", "Checagem de Empresa"]);

    for (const [nome, relacao] of [["Contratar Fornecedor", "fornecedor"], ["Cobrar Devedor", "devedor"]]) {
        await linhas.filter({ hasText: nome }).click();
        await gaveta.getByText("Quem É Esta Empresa para Você?").waitFor();
        assert.equal(await gaveta.locator("[name=conRelacao]:checked").inputValue(), relacao);
        await page.keyboard.press("Escape");
        await page.waitForFunction(() => !document.querySelector("dialog[open]"));
        assert.match(await page.evaluate(() => document.activeElement.textContent), new RegExp(nome));
    }
    assert.match(await linhas.filter({ hasText: "Aprovar Inquilino" }).getAttribute("href"), /\/app\/relatorios\?tipo=inquilino&estudio=1$/);
    assert.match(await cards.nth(2).locator("a").getAttribute("href"), /tipo=bens/);
    assert.equal(await page.locator(".conBreve").locator("a, button, [tabindex], [onclick]").count(), 0);
    await linhas.filter({ hasText: "Checagem de Empresa" }).click();
    await gaveta.locator(".chkGaveta").waitFor();
    await page.keyboard.press("Escape");
    await page.waitForFunction(() => !document.querySelector("dialog[open]"));
    await page.getByRole("button", { name: "Ver Exemplo" }).click();
    await gaveta.getByText("Ricardo e Beatriz").waitFor();
    await conferir("exemplo");
    await page.keyboard.press("Escape");
    await page.waitForFunction(() => !document.querySelector("dialog[open]"));

    // O esqueleto de Relatórios, com a página ainda carregando, tem as medidas da página pronta.
    const caixas = raiz => raiz.evaluate(el => ["conFiltro", "conCard", "conLinha", "conBreve", "conRecebe", "relMeus"].map(c => {
        const alvo = el.querySelector("." + c), r = alvo.getBoundingClientRect(), topo = el.getBoundingClientRect().top;
        return [c, el.querySelectorAll("." + c).length, Math.round(r.width), Math.round(r.height), Math.round(r.top - topo)].slice(0, c === "relMeus" ? 3 : 5);
    }));
    const pronta = await caixas(page.locator(".workspace .wrap"));
    await page.evaluate(() => {
        window.scrollTo(0, 0);
        const link = document.querySelector('#rail a[title="Relatórios"]');
        document.addEventListener("click", e => { if (e.target.closest("#rail a")) setTimeout(() => window.stop()); });
        window.__link = link;
    });
    await page.route("**/app/relatorios/historico?estudio=1", () => {}, { times: 1 });
    await page.evaluate(() => window.__link.click());
    const espera = page.locator("#esDestino .wrap");
    await espera.locator(".conCard").first().waitFor();
    await page.waitForFunction(() => getComputedStyle(document.querySelector("#esDestino").shadowRoot.querySelector(".conCards")).display !== "block");
    await page.screenshot({ path: `${pasta}/8-esqueleto-${tema}-${width}.png`, animations: "disabled" });
    assert.deepEqual(await caixas(espera), pronta);
    // E os mesmos textos fixos: o que o esqueleto escreve é o que o Blade escreve, na mesma ordem.
    const textos = raiz => raiz.evaluate(el => {
        const lista = [], andar = document.createTreeWalker(el, NodeFilter.SHOW_TEXT);
        while (andar.nextNode()) {
            const pai = andar.currentNode.parentElement, texto = andar.currentNode.data.trim();
            if (texto && pai.closest(".conFiltro, .conOferta, .conBreve, .conRecebe") && !pai.closest(".conValor, .conExtra, .conProvas, .es-leitor")) lista.push(texto);
        }
        return lista;
    });
    assert.deepEqual(await textos(espera), await textos(page.locator(".workspace .wrap")));
    assert.deepEqual(erros, []);
    await page.close();
    console.log("Conhecer, página", width, tema, "OK");
}

const documentos = { "1440claro": "11222333000181", "1440escuro": "33000167000101", "390claro": "60701190000104", "390escuro": "45997418000153" };
async function testarGavetaConhecer(browser, width, tema) {
    let soltar, presos = 0, comCredito = null;
    const { page, gaveta, erros, pedidos, orcamentos, conferir } = await abrirConhecer(browser, width, tema, {
        segurar: (pathname, dados) => pathname === "/app/relatorios" ? presos++ === 0 ? new Promise(f => { soltar = f; }) : null
            : dados.credito ? comCredito : null,
    });
    const cnpj = documentos[width + tema];
    const pedir = page.getByRole("button", { name: "Pedir Conhecer Empresa" });
    await pedir.click();
    await passo(gaveta, "Etapa 1, Escolher");
    if (width === 1440) assert.equal(await gaveta.evaluate(el => Math.round(el.getBoundingClientRect().width)), 560);
    assert.equal(await gaveta.locator("[name=conRelacao]:checked").inputValue(), "cliente");
    const medidas = await gaveta.locator(".conRelacoes label").evaluateAll(els => new Set(els.map(el => el.offsetWidth + "x" + el.offsetHeight)).size);
    assert.equal(medidas, 1);

    // Erros no próprio campo, com o foco nele.
    const campo = gaveta.locator("#conDocumento"), uf = gaveta.locator("#conUf");
    const erro = async (id, texto) => {
        await page.waitForFunction(([id, texto]) => document.querySelector(`#${id}Erro`).textContent === texto && document.activeElement.id === id, [id, texto]);
        assert.equal(await gaveta.locator("#" + id).getAttribute("aria-invalid"), "true");
    };
    await acao(gaveta).click();
    await erro("conDocumento", "Digite o CNPJ.");
    await campo.fill("11222333000180");
    await campo.press("Enter");
    await erro("conDocumento", "CNPJ inválido. Confira os dígitos.");
    assert.equal(orcamentos.length, 0);
    await conferir("gaveta-erro");
    await campo.fill("07526557000100");
    await erro("conDocumento", "A Receita Federal não conhece este CNPJ.");
    // Sem o estado da sede, a escolha é da pessoa.
    await campo.fill("06990590000123");
    await acao(gaveta).click();
    await erro("conUf", "Escolha o estado para buscar os processos.");
    // Com o estado conhecido, ele vem preenchido junto do nome.
    await campo.fill(cnpj);
    await gaveta.getByText("Encontrada").waitFor();
    assert.equal(await uf.inputValue(), "MG");
    // Trocar o documento leva embora o estado que veio com o anterior.
    await campo.fill("06990590000123");
    assert.equal(await uf.inputValue(), "");
    await campo.fill(cnpj);
    await gaveta.getByText("Encontrada").waitFor();
    assert.equal(await uf.inputValue(), "MG");
    assert.match(await campo.inputValue(), /^\d{2}\.\d{3}\.\d{3}\/\d{4}-\d{2}$/);
    // As relações respondem ao teclado.
    await gaveta.locator('[name=conRelacao][value="cliente"]').focus();
    await page.keyboard.press("ArrowRight");
    assert.equal(await gaveta.locator("[name=conRelacao]:checked").inputValue(), "fornecedor");
    await uf.selectOption("SP");
    assert.ok(await campo.evaluate(el => el.scrollWidth <= el.clientWidth), "o CNPJ cabe inteiro no campo");
    await conferir("gaveta-escolher");
    await acao(gaveta).click();

    await passo(gaveta, "Etapa 2, Conferir");
    await gaveta.getByText("Posso Contratar Este Fornecedor?").waitFor();
    assert.deepEqual((await gaveta.locator(".conQuadro li").allInnerTexts()).map(t => t.trim()), ["Nada Contra", "Pontos de Atenção", "Restrição Encontrada", "Falta Resposta"]);
    assert.doesNotMatch(await gaveta.innerText(), /Confira Antes|Melhor Parar|Decisão|Pesa mais|cada fonte/);
    const fontes = Number((await gaveta.locator("[data-fontes]").innerText()).match(/^(\d+) Fontes$/)[1]);
    assert.ok(fontes > 5);
    assert.equal(orcamentos.at(-1).ufs[0], "SP");
    await conferir("gaveta-conferir");
    await gaveta.getByRole("button", { name: "Ver Exemplo" }).click();
    await gaveta.getByText("Falta 1 Resposta").waitFor();
    await conferir("gaveta-exemplo");
    const valor = gaveta.locator(".conPe dd");
    assert.match(await valor.innerText(), /^R\$\s39$/);
    const chave = gaveta.getByRole("switch");
    // Ligar e desligar antes de o orçamento voltar: a resposta atrasada não troca a escolha nem o preço.
    let responder;
    comCredito = new Promise(f => { responder = f; });
    const atrasada = page.waitForResponse(r => r.url().endsWith("/orcamento") && r.request().postDataJSON().credito);
    await chave.click();
    await chave.click();
    responder();
    await (await atrasada).finished();
    await page.evaluate(() => new Promise(f => setTimeout(f)));
    comCredito = null;
    assert.equal(await chave.getAttribute("aria-checked"), "false");
    assert.match(await valor.innerText(), /^R\$\s39$/);
    assert.equal(await gaveta.locator("[data-fontes]").innerText(), fontes + " Fontes");
    // O preço muda no mesmo instante, antes de o servidor confirmar.
    assert.match(await chave.evaluate(el => { el.click(); return document.querySelector(".conPe dd").textContent; }), /^R\$\s54$/);
    await page.waitForFunction(n => document.querySelector("[data-fontes]").textContent === n + 1 + " Fontes", fontes);
    assert.equal(await chave.getAttribute("aria-checked"), "true");
    await chave.scrollIntoViewIfNeeded();
    await conferir("gaveta-credito");

    // Voltar e avançar não perde nada.
    await gaveta.getByRole("button", { name: "Voltar", exact: true }).last().click();
    await passo(gaveta, "Etapa 1, Escolher");
    assert.equal(await gaveta.locator("[name=conRelacao]:checked").inputValue(), "fornecedor");
    assert.equal((await campo.inputValue()).replace(/\D/g, ""), cnpj);
    assert.equal(await uf.inputValue(), "SP");
    assert.match(await valor.innerText(), /^R\$\s54$/);
    await acao(gaveta).click();
    await passo(gaveta, "Etapa 2, Conferir");
    assert.equal(await chave.getAttribute("aria-checked"), "true");
    await gaveta.getByText("Falta 1 Resposta").waitFor();
    await acao(gaveta).click();

    await passo(gaveta, "Etapa 3, Justificar");
    assert.deepEqual((await gaveta.locator(".conMotivos label").allInnerTexts()).map(t => t.trim()), ["Cadastro Novo", "Prevenção à Lavagem de Dinheiro", "Revisão de Cadastro"]);
    await conferir("gaveta-justificar");
    await gaveta.locator("#conOutro").fill("curto");
    await acao(gaveta).click();
    await erro("conOutro", "Conte um pouco mais: são pelo menos 10 letras.");
    await gaveta.locator("#conOutro").fill("Contrato de fornecimento de bebidas");
    assert.equal(await gaveta.locator("[name=conMotivo]:checked").count(), 0);
    await gaveta.getByRole("button", { name: "Voltar", exact: true }).last().click();
    await passo(gaveta, "Etapa 2, Conferir");
    await acao(gaveta).click();
    await passo(gaveta, "Etapa 3, Justificar");
    assert.equal(await gaveta.locator("#conOutro").inputValue(), "Contrato de fornecimento de bebidas");
    await acao(gaveta).dblclick();
    await acao(gaveta).evaluate(el => el.click());
    soltar();
    await page.waitForURL(/\/app\/relatorios\/\d+\/resultado\?estudio=1$/);
    const resultado = page.url();
    assert.equal(pedidos.length, 1);
    assert.deepEqual({ ...pedidos[0], documento: pedidos[0].documento.replace(/\D/g, "") }, { tipo: "conhecer", relacao: "fornecedor", documento: cnpj, credito: true, ufs: ["SP"], preco_confirmado: 54,
        finalidade: "Contrato de fornecimento de bebidas", nome: pedidos[0].nome });

    // O mesmo documento por outra relação: a gaveta avisa e leva ao pedido que já existe.
    await page.goto(url);
    await page.getByRole("button", { name: "Pedir Conhecer Empresa" }).click();
    await campo.fill(cnpj);
    await gaveta.getByText("Encontrada").waitFor();
    await acao(gaveta).click();
    await passo(gaveta, "Etapa 2, Conferir");
    await acao(gaveta).click();
    await passo(gaveta, "Etapa 3, Justificar");
    await acao(gaveta).click();
    await gaveta.getByText("Pedido em Andamento").waitFor();
    assert.match(await gaveta.innerText(), /Posso Contratar Este Fornecedor\?[\s\S]*Nada foi cobrado agora[\s\S]*São Paulo[\s\S]*Incluído/);
    await conferir("gaveta-aberto");
    await Promise.all([page.waitForURL(resultado), gaveta.getByRole("link", { name: "Abrir o Pedido" }).click()]);

    // Meus Pedidos já traz o Conhecer. Escape fecha e devolve o foco ao cartão.
    await page.goto(url);
    assert.match(await page.locator(".relPedido").first().getAttribute("href"), /\/resultado\?estudio=1$/);
    assert.match(await page.locator(".relPedido").first().innerText(), /Horizonte/);
    const pessoa = page.getByRole("button", { name: "Pedir Conhecer Pessoa" });
    await pessoa.click();
    await campo.fill("52998224725");
    await gaveta.getByText("Marina Teles Andrade").waitFor();
    await acao(gaveta).click();
    await erro("conUf", "Escolha o estado para buscar os processos.");
    await uf.selectOption("SP");
    await conferir("gaveta-pessoa-escolher");
    await acao(gaveta).click();
    await gaveta.getByText("O CPF Está Regular?").waitFor();
    await gaveta.getByText("Incluir Crédito e Renda").waitFor();
    await gaveta.locator("[data-figura]").evaluate(el => el.scrollIntoView({ block: "start" }));
    await conferir("gaveta-pessoa-conferir");
    await page.keyboard.press("Escape");
    await page.waitForFunction(() => !document.querySelector("dialog[open]"));
    assert.equal(await pessoa.evaluate(el => el === document.activeElement), true);
    assert.deepEqual(erros, []);
    await page.close();

    if (width === 390 && tema === "claro") {
        // Crédito fora do ar: quem diz é o servidor, e o botão fica desligado com o motivo.
        const sem = await abrirConhecer(browser, width, tema, { portao: "sem-credito" });
        await sem.page.getByRole("button", { name: "Pedir Conhecer Empresa" }).click();
        await sem.gaveta.locator("#conDocumento").fill("11444777000161");
        await sem.gaveta.getByText("Encontrada").waitFor();
        await acao(sem.gaveta).click();
        const desligada = sem.gaveta.getByRole("switch");
        await desligada.click({ force: true });
        assert.deepEqual([await desligada.getAttribute("aria-disabled"), await desligada.getAttribute("aria-checked")], ["true", "false"]);
        assert.match(await desligada.innerText(), /Crédito indisponível agora/);
        await desligada.scrollIntoViewIfNeeded();
        await sem.conferir("gaveta-sem-credito");
        // Sem saldo, o rodapé da última etapa leva à recarga em vez de pedir.
        await sem.page.evaluate(() => { document.body.dataset.saldo = "10"; });
        await acao(sem.gaveta).click();
        await passo(sem.gaveta, "Etapa 3, Justificar");
        assert.match(await sem.gaveta.locator(".pe").innerText(), /Faltam R\$\s29,00/);
        await sem.conferir("gaveta-sem-saldo");
        await sem.gaveta.getByRole("button", { name: "Voltar" }).click();
        await passo(sem.gaveta, "Etapa 2, Conferir");
        assert.equal(sem.pedidos.length, 0);
        assert.deepEqual(sem.erros, []);
        await sem.page.close();
        await testarPrecoMudado(browser, width, tema, "19131243000197");
    }
    if (width === 1440 && tema === "escuro") await testarPrecoMudado(browser, width, tema, "00360305000104");
    console.log("Conhecer, gaveta", width, tema, "OK");
}

// O preço que sobe entre ver e pedir, o limite de pedidos e a gaveta fechada durante o envio.
async function testarPrecoMudado(browser, width, tema, cnpj) {
    let soltar, segurar = false;
    const { page, gaveta, erros, pedidos, conferir, tela } = await abrirConhecer(browser, width, tema, {
        segurar: pathname => pathname === "/app/relatorios" && segurar ? new Promise(f => { soltar = f; }) : null,
    });
    await page.getByRole("button", { name: "Pedir Conhecer Empresa" }).click();
    await gaveta.locator("#conDocumento").fill(cnpj);
    await gaveta.getByText("Encontrada").waitFor();
    // Limite de pedidos: o texto genérico do framework vira português, o do servidor fica.
    for (const [message, esperado] of [["Too Many Attempts.", "Muitos pedidos seguidos. Espere um minuto e tente de novo."], ["Espere até amanhã.", "Espere até amanhã."]]) {
        await page.route("**/app/relatorios/orcamento", route => route.fulfill({ status: 429, json: { message } }), { times: 1 });
        await acao(gaveta).click();
        await gaveta.getByText(esperado, { exact: true }).waitFor();
    }
    await acao(gaveta).click();
    await passo(gaveta, "Etapa 2, Conferir");
    await acao(gaveta).click();
    await passo(gaveta, "Etapa 3, Justificar");
    tela.portao = "preco-novo";
    await acao(gaveta).click();
    await gaveta.getByText(/O preço mudou para R\$\s45,00/).waitFor();
    assert.match(await gaveta.locator(".conPe dd").innerText(), /^R\$\s45$/);
    assert.equal(await acao(gaveta).innerText(), "Consultar");
    // O rodapé foi refeito: o teclado continua no botão principal.
    await page.waitForFunction(() => document.activeElement?.matches(".conPe .precoPrincipal"));
    await conferir("gaveta-preco-mudou");
    // Fechar durante o envio: a pessoa fica onde está, e o pedido aparece na lista.
    segurar = true;
    const antes = await page.locator(".relPedido").first().getAttribute("href");
    await acao(gaveta).click();
    await page.waitForFunction(() => document.querySelector(".conPe .precoPrincipal").getAttribute("aria-busy") === "true");
    await page.keyboard.press("Escape");
    await page.waitForFunction(() => !document.querySelector("dialog[open]"));
    await page.evaluate(() => window.consumoEstudio.atualizar({ saldo: 1 }));
    const lista = page.waitForResponse(r => r.url() === url && r.request().method() === "GET");
    soltar();
    const saldo = (await (await lista).text()).match(/class="studioPlan[^>]*data-saldo="([^"]+)"/)[1];
    await page.waitForFunction(href => document.querySelector(".relPedido").getAttribute("href") !== href, antes);
    // O saldo na tela é o que o servidor mandou com a lista.
    await page.waitForFunction(certo => [document.body, document.querySelector(".studioPlan")].every(el => el.dataset.saldo === certo), saldo);
    assert.match(await page.locator("#toast").innerText(), /Pedido feito/);
    assert.equal(page.url(), url);
    assert.match(await page.locator(".relPedido").first().innerText(), /Na Fila/);
    assert.ok(await page.locator(".relPedido .relSeta svg").first().count());
    await conferir("pedido-na-lista");
    assert.deepEqual(pedidos.map(p => p.preco_confirmado), [39, 45]);
    assert.deepEqual(erros, []);
    await page.close();
}

let browser;
try {
    assert.equal((await linhas.next()).value, "pronto");
    browser = await chromium.launch({ executablePath: process.env.CHROMIUM_PATH });
    const conhecer = [];
    for (const width of larguras([1440, 390])) {
        for (const tema of temas(["claro", "escuro"])) {
            // ESTUDIO_SO=conhecer pula a página de hoje enquanto se ajusta a nova.
            if (process.env.ESTUDIO_SO !== "conhecer") await testar(browser, width, tema);
            conhecer.push(() => testarPaginaConhecer(browser, width, tema), () => testarGavetaConhecer(browser, width, tema));
        }
    }
    // Páginas independentes, duas por vez.
    await Promise.all([0, 1].map(async () => {
        for (let tarefa; (tarefa = conhecer.shift());) await tarefa();
    }));
    console.log(pasta);
} finally {
    await browser?.close();
    await fila;
    servidor.stdin.end();
    assert.equal(await fim, 0);
}
