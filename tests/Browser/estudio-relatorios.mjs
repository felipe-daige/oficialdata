import { larguras, temas } from "./cenarios.mjs";
import assert from "node:assert/strict";
import { spawn } from "node:child_process";
import { createInterface } from "node:readline";
import { chromium } from "./Admin/playwright.mjs";
import { caminhoPublico, evidencias } from "../Frontend/support/caminhos.mjs";
import { separadoresVisiveis, usarAlvo } from "./estudio-componentes.mjs";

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
        const cortados = await page.locator(".odSelo > span, .rot:not(.chkItemBloco .rot), .relCard h3, .chkFaixa strong, .chkFaixa span span, .relPreco .dado, .relPe a, .relMeus .odPilula, .chkContador, .chkValores dd, .pe button")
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
        ["KYC e KYB", "Conhecer Empresa", "Conhecer Pessoa", "Essencial", "Completo", "Busca de Bens", "Compra de Imóvel", "Inquilino"]);
    for (const nome of ["Conhecer Empresa", "Conhecer Pessoa"]) {
        const card = cards.filter({ has: page.getByRole("heading", { name: nome, exact: true }) });
        assert.match(await card.innerText(), /Restrita/);
        assert.doesNotMatch(await card.innerText(), /R\$/);
        await card.getByRole("button", { name: "Ver Mais sobre " + nome }).click();
        const gaveta = page.locator("dialog.gaveta[open]");
        const acesso = gaveta.getByRole("link", { name: "Pedir Acesso a " + nome });
        await acesso.waitFor();
        await print("restrita-" + nome.split(" ")[1].toLowerCase());
        assert.equal(await acesso.getAttribute("target"), "_blank");
        assert.equal(await acesso.getAttribute("rel"), "noopener");
        await gaveta.getByRole("button", { name: "Fechar Painel" }).click();
        await gaveta.waitFor({ state: "hidden" });
    }
    const checagem = cards.first();
    if (!celular) assert.match(await checagem.innerText(), /Novo/);
    assert.match(await checagem.innerText(), /Por Empresa\s+R\$\s2,90/);
    if (!celular) assert.match(await checagem.innerText(), /Até 5 Min/);
    assert.equal(await pedidos.count(), 8);
    assert.deepEqual((await pedidos.locator(".relEstado").allInnerTexts()).map(t => t.trim()),
        ["1 de 2 Prontas", "Em Andamento", "Com Apontamentos", "Alto Risco", "Sem Apontamentos", "Pronto", "Atenção", "Em Andamento"]);
    await print("pagina");
    await page.locator("#pedidos").evaluate(el => el.scrollIntoView());
    await print("pedidos");

    await Promise.all([page.waitForURL(/situacao=apontamentos/), page.locator(".relMeus .odPilulas").getByText("Com Apontamentos").click()]);
    assert.equal(await pedidos.count(), 3);
    assert.equal(await page.locator('.relMeus .odPilula[aria-current="true"]').innerText(), "Com Apontamentos");
    await page.locator(".relBusca input[name=busca]").fill("lima distribuidora");
    await Promise.all([page.waitForURL(/busca=lima/), page.locator(".relBusca input[name=busca]").press("Enter")]);
    assert.equal(await pedidos.count(), 1);
    assert.match(await pedidos.innerText(), /KYC e KYB de 3 Empresas/);
    await page.locator(".relBusca input[name=busca]").fill("ninguém com esse nome");
    await Promise.all([page.waitForURL(/busca=ningu/), page.locator(".relBusca input[name=busca]").press("Enter")]);
    await page.getByText("Nenhum Pedido Encontrado", { exact: true }).waitFor();

    // A Checagem abre na gaveta, sem sair da tela.
    await page.goto(url);
    const pedir = page.getByRole("link", { name: "Pedir KYC e KYB" });
    await pedir.click();
    const gaveta = page.locator("dialog.gaveta[open]");
    await gaveta.locator(".chkGaveta").waitFor();
    assert.equal(await gaveta.locator(".gt h2").innerText(), "KYC e KYB");
    const botao = gaveta.locator(".pe button.primary, .pe button").last();
    assert.match(await botao.innerText(), /Cole ao Menos um CNPJ/);
    await gaveta.locator("#chkCnpj").fill("11.222.333/0001-81; 11444777000161");
    await gaveta.locator("#chkCnpj").press("Enter");
    await gaveta.locator(".chkEmpresas li").nth(1).waitFor();
    await gaveta.getByText("HORIZONTE LOGISTICA LTDA", { exact: true }).waitFor();
    await page.waitForFunction(() => /^Consultar 2 Empresas, R\$\s5,80$/.test(document.querySelector("dialog.gaveta[open] .pe button:last-of-type")?.innerText.trim()));
    assert.equal(previas, 2);
    assert.match(await gaveta.innerText(), /Processos em 38 Tribunais/);
    assert.match(await gaveta.innerText(), /Pronto em Até 5 Minutos ou o Valor Volta/);
    const medidas = await gaveta.evaluate(el => ({ largura: Math.round(el.getBoundingClientRect().width),
        excesso: el.querySelector(".corpo").scrollWidth - el.querySelector(".corpo").clientWidth }));
    assert.ok(medidas.excesso <= 1, JSON.stringify(medidas));
    if (!celular) assert.ok(medidas.largura <= 560, JSON.stringify(medidas));
    await print("gaveta");
    await gaveta.locator(".chkEmpresas li").first().locator("[data-tirar]").click();
    await page.waitForFunction(() => /^Consultar 1 Empresa, R\$\s2,90$/.test(document.querySelector("dialog.gaveta[open] .pe button:last-of-type")?.innerText.trim()));
    await Promise.all([page.waitForURL(/\/app\/consultas\/kyc-empresa\/\d+$/), botao.dblclick()]);
    assert.equal(execucoes, 1);
    await page.locator(".chkConteudo").waitFor();
    assert.equal((await enviar("contar")).lotes, 4);
    assert.match(await page.locator(".chkContador[data-tom=vai]").innerText(), /1/);
    assert.match(await page.locator(".chkTopo").innerText(), /Laudo ao Terminar/);

    // O lote pronto: contagem, lista e o detalhe da empresa.
    await page.getByRole("link", { name: "Voltar para Relatórios" }).click();
    await page.waitForURL(/historico\?estudio=1/);
    await Promise.all([page.waitForURL(/kyc-empresa\/\d+$/), pedidos.filter({ hasText: "KYC e KYB de 3 Empresas" }).click()]);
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
    await Promise.all([page.waitForURL(/kyc-empresa\/\d+$/), pedidos.filter({ hasText: "KYC e KYB de 2 Empresas" }).click()]);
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
        if (pathname === "/app/investigacao/estudio/alvos/previa") {
            const documento = req.postDataJSON().valor.replace(/\D/g, "");
            return route.fulfill({ json: { existente: { id: 1, nome: "MARINA TELES ANDRADE", documento } } });
        }
        const daLista = /^\/app\/investigacao\/estudio\/consultas\/(fichas|alvos)$/.test(pathname);
        if (!pathname.startsWith("/app/relatorios") && !daLista) return route.abort();
        const html = req.method() === "GET" && !daLista;
        const dados = req.method() === "GET" ? {} : req.postDataJSON();
        if (["/app/relatorios", "/app/relatorios/varios"].includes(pathname)) pedidos.push(dados);
        if (pathname.endsWith("/orcamento")) orcamentos.push(dados);
        await segurar?.(pathname, dados);
        const { status, body } = await enviar(req.method(), pathname + search, dados, tela.portao);
        if (![200, 422].includes(status)) erros.push([pathname, status, body.slice(0, 600)]);
        return route.fulfill({ status, contentType: html ? "text/html; charset=UTF-8" : "application/json", body: body.replaceAll("https://oficialdata.com.br", "http://localhost") })
            .catch(() => {});
    });
    await page.goto(url);
    assert.deepEqual(erros, []);
    await page.waitForFunction(() => document.querySelector("#conFichas").shadowRoot.querySelectorAll("#people .person").length > 5);
    const gaveta = page.locator("dialog.gaveta[open]");
    async function conferir(nome, pagina = false) {
        await page.evaluate(() => Promise.all([document.fonts.ready, ...[...document.images].filter(i => !i.complete).map(i => new Promise(f => { i.onload = i.onerror = f; }))]));
        await page.screenshot({ path: `${pasta}/8-${nome}-${tema}-${width}.png`, animations: "disabled", fullPage: pagina });
        const problemas = await page.evaluate(() => {
            const visivel = el => el.checkVisibility({ opacityProperty: true, visibilityProperty: true });
            const raiz = document.querySelector("dialog.gaveta[open]") || document;
            const textos = [...raiz.querySelectorAll(".conOferta *, .conBreve *, .conRecebe *, .conGaveta *, .conPe *, .gt *")]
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
    assert.deepEqual(await visiveis(linhas), ["Contratar Fornecedor", "Aprovar Inquilino", "Cobrar Devedor", "KYC e KYB"]);
    for (const [lista, altura] of [[cards, celular ? 104 : 184], [linhas, 66]]) {
        const medidas = await medir(lista);
        assert.equal(medidas.length, 1, medidas.join());
        assert.ok(medidas[0].endsWith("x" + altura), medidas[0]);
    }
    assert.match(await cards.first().innerText(), /R\$\s39(?!,)/);
    await conferir("pagina", true);
    const lista = page.locator("#conFichas"), pe = lista.locator(celular ? "#cart" : "#bottom");
    const conferirPedido = pe.locator('[data-a="conferir"]');
    if (!celular) {
        const caixa = await lista.boundingBox();
        assert.equal(Math.round(caixa.width), 430);
        assert.ok(caixa.y + caixa.height <= 900, "o painel cabe na tela");
        assert.equal(await conferirPedido.isDisabled(), true);
        const alturas = await lista.locator("#people .personRow").evaluateAll(els => els.map(el => el.getBoundingClientRect().height));
        assert.ok(Math.max(...alturas) - Math.min(...alturas) < 1, alturas.join());
        assert.match(await lista.locator("#people").innerText(), /Construtora Modelo[\s\S]*Relatório em Andamento[\s\S]*Sem Relatório Ainda/i);
    }
    // Escolher na lista: a mesma de Consultas. No celular ela abre na gaveta.
    const escolher = async nomes => {
        if (celular) await lista.locator("#target .target").click();
        const onde = lista.locator(celular ? "#matches" : "#people");
        for (const nome of nomes) await onde.locator(".person").filter({ hasText: nome }).click();
        if (celular) {
            await page.screenshot({ path: `${pasta}/8-lista-${tema}-${width}.png`, animations: "disabled" });
            await lista.locator("#apply").click();
            await page.waitForFunction(() => !document.querySelector("#conFichas").shadowRoot.querySelector("dialog[open]"));
        }
    };
    await escolher(["Transportes Ficticios", "Mercado Amostra", "Marina Exemplo"]);
    assert.match(await pe.innerText(), /3 Relatórios\s+R\$\s117/);
    if (!celular) {
        // A escolha sobrevive à busca.
        await lista.locator("#q").fill("carla mendes");
        await page.waitForFunction(() => document.querySelector("#conFichas").shadowRoot.querySelectorAll("#people .person").length === 1);
        await lista.locator("#q").fill("");
        assert.match(await pe.innerText(), /3 Relatórios/);
    }
    await conferir("escolhidas");
    // Sem o relatório do tipo dela, a ficha sai da conta, e Incluir a devolve.
    await cards.nth(1).click();
    assert.equal(await cards.nth(1).getAttribute("aria-pressed"), "false");
    assert.match(await pe.innerText(), /2 Relatórios\s+R\$\s78/);
    const aviso = lista.locator(celular ? "#falta" : "#bottom");
    assert.match(await aviso.innerText(), /1 Ficha sem Conhecer Pessoa/);
    await conferir("falta");
    await aviso.getByRole("button", { name: "Incluir" }).click();
    assert.equal(await cards.nth(1).getAttribute("aria-pressed"), "true");
    assert.match(await pe.innerText(), /3 Relatórios/);
    await page.reload();
    await page.waitForFunction(() => document.querySelector("#conFichas")?.shadowRoot?.querySelectorAll("#people .person").length > 5);

    for (const [nome, relacao] of [["Contratar Fornecedor", "fornecedor"], ["Cobrar Devedor", "devedor"]]) {
        await linhas.filter({ hasText: nome }).click();
        // Da segunda vez a empresa já está escolhida na lista.
        if (relacao === "fornecedor") await usarAlvo(page, "11444777000161", "Usar no Relatório");
        await gaveta.getByText("Quem É Esta Empresa para Você?").waitFor();
        assert.equal(await gaveta.locator("[name=conRelacao]:checked").inputValue(), relacao);
        await page.keyboard.press("Escape");
        await page.waitForFunction(() => !document.querySelector("dialog[open]"));
        assert.match(await page.evaluate(() => document.activeElement.textContent), new RegExp(nome));
    }
    assert.match(await linhas.filter({ hasText: "Aprovar Inquilino" }).getAttribute("href"), /\/app\/relatorios\?tipo=inquilino&estudio=1$/);
    assert.match(await cards.nth(2).getAttribute("href"), /tipo=bens/);
    assert.equal(await page.locator(".conBreve").locator("a, button, [tabindex], [onclick]").count(), 0);
    await linhas.filter({ hasText: "KYC e KYB" }).click();
    await gaveta.locator(".chkGaveta").waitFor();
    await page.keyboard.press("Escape");
    await page.waitForFunction(() => !document.querySelector("dialog[open]"));
    await page.getByRole("button", { name: "Ver Exemplo" }).click();
    await gaveta.getByText("Ricardo e Beatriz").waitFor();
    await conferir("exemplo");
    await page.keyboard.press("Escape");
    await page.waitForFunction(() => !document.querySelector("dialog[open]"));

    // O esqueleto de Relatórios, com a página ainda carregando, tem as medidas da página pronta.
    const caixas = raiz => raiz.evaluate(el => ["conCard", "conFichas", "conLinha", "conBreve", "conRecebe", "relMeus"].map(c => {
        const alvo = el.querySelector("." + c), r = alvo.getBoundingClientRect(), topo = el.getBoundingClientRect().top;
        return [c, el.querySelectorAll("." + c).length, Math.round(r.width), Math.round(r.height), Math.round(r.top - topo)].slice(0, c === "relMeus" ? 3 : 5);
    }));
    // Sem ninguém escolhido, como a página chega.
    await page.reload();
    await page.waitForFunction(() => document.querySelector("#conFichas")?.shadowRoot?.querySelectorAll("#people .person").length > 5);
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
            if (texto && pai.closest(".conOferta, .conBreve, .conRecebe") && !pai.closest(".conPreco, .conProvas, .es-leitor")) lista.push(texto);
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
            : dados.credito_completo ? comCredito : null,
    });
    const cnpj = documentos[width + tema];
    const abrir = () => page.locator(".conLinha").filter({ hasText: "Contratar Fornecedor" }).click();
    await abrir();
    await usarAlvo(page, cnpj, "Usar no Relatório");
    await passo(gaveta, "Etapa 1, Escolher");
    if (width === 1440) assert.equal(await gaveta.evaluate(el => Math.round(el.getBoundingClientRect().width)), 560);
    assert.equal(await gaveta.locator("[name=conRelacao]:checked").inputValue(), "fornecedor");
    await gaveta.locator('.conRelacoes label:has([value="cliente"])').click();
    const medidas = await gaveta.locator(".conRelacoes label").evaluateAll(els => new Set(els.map(el => el.offsetWidth + "x" + el.offsetHeight)).size);
    assert.equal(medidas, 1);

    // Erros no próprio campo, com o foco nele.
    const erro = async (id, texto) => {
        await page.waitForFunction(([id, texto]) => document.querySelector(`#${id}Erro`).textContent === texto && document.activeElement.id === id, [id, texto]);
        assert.equal(await gaveta.locator("#" + id).getAttribute("aria-invalid"), "true");
    };
    // Procura no Brasil todo: nada além da ficha é pedido.
    assert.equal(orcamentos.length, 0);
    assert.equal(await gaveta.locator("select, input[type=text]").count(), 0);
    // As relações respondem ao teclado.
    await gaveta.locator('[name=conRelacao][value="cliente"]').focus();
    await page.keyboard.press("ArrowRight");
    assert.equal(await gaveta.locator("[name=conRelacao]:checked").inputValue(), "fornecedor");
    await conferir("gaveta-escolher");
    await acao(gaveta).click();

    await passo(gaveta, "Etapa 2, Conferir");
    await gaveta.getByText("Posso Contratar Este Fornecedor?").waitFor();
    assert.deepEqual((await gaveta.locator(".conQuadro li").allInnerTexts()).map(t => t.trim()), ["Nada Contra", "Pontos de Atenção", "Restrição Encontrada", "Falta Resposta"]);
    assert.doesNotMatch(await gaveta.innerText(), /Confira Antes|Melhor Parar|Decisão|Pesa mais|cada fonte/);
    const fontes = Number((await gaveta.locator("[data-fontes]").innerText()).match(/^(\d+) Fontes$/)[1]);
    assert.ok(fontes > 5);
    assert.equal(orcamentos.at(-1).ufs, undefined);
    await gaveta.getByText("Procuramos processos no Brasil todo.").waitFor();
    await conferir("gaveta-conferir");
    await gaveta.getByRole("button", { name: "Ver Exemplo" }).click();
    await gaveta.getByText("Falta 1 Resposta").waitFor();
    await conferir("gaveta-exemplo");
    const valor = gaveta.locator(".conPe dd").last();
    assert.match(await valor.innerText(), /^R\$\s39$/);
    const chave = gaveta.getByRole("switch");
    // Ligar e desligar antes de o orçamento voltar: a resposta atrasada não troca a escolha nem o preço.
    let responder;
    comCredito = new Promise(f => { responder = f; });
    const atrasada = page.waitForResponse(r => r.url().endsWith("/orcamento") && r.request().postDataJSON().credito_completo);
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
    assert.match(await chave.evaluate(el => { el.click(); return [...document.querySelectorAll(".conPe dd")].at(-1).textContent; }), /^R\$\s71,69$/);
    await page.waitForFunction(n => document.querySelector("[data-fontes]").textContent === n + 4 + " Fontes", fontes);
    assert.equal(await chave.getAttribute("aria-checked"), "true");
    await chave.scrollIntoViewIfNeeded();
    await conferir("gaveta-credito");

    // Voltar e avançar não perde nada.
    await gaveta.getByRole("button", { name: "Voltar", exact: true }).last().click();
    await passo(gaveta, "Etapa 1, Escolher");
    assert.equal(await gaveta.locator("[name=conRelacao]:checked").inputValue(), "fornecedor");
    assert.equal(await gaveta.locator("[data-tirar]").getAttribute("data-tirar"), cnpj);
    assert.match(await valor.innerText(), /^R\$\s71,69$/);
    // O crédito só é recomendado a quem vai cobrar.
    await gaveta.locator('.conRelacoes label:has([value="devedor"])').click();
    await acao(gaveta).click();
    await passo(gaveta, "Etapa 2, Conferir");
    assert.match(await chave.innerText(), /^Recomendado para Devedor\s+Incluir Crédito Completo[\s\S]+Mostra Outras Dívidas e o Score$/);
    await chave.scrollIntoViewIfNeeded();
    await conferir("gaveta-devedor");
    await gaveta.getByRole("button", { name: "Voltar", exact: true }).last().click();
    await gaveta.locator('.conRelacoes label:has([value="fornecedor"])').click();
    await acao(gaveta).click();
    await passo(gaveta, "Etapa 2, Conferir");
    assert.equal(await gaveta.locator(".recomenda").count(), 0);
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
    assert.deepEqual({ ...pedidos[0], documento: pedidos[0].documento.replace(/\D/g, "") }, { tipo: "conhecer", relacao: "fornecedor", documento: cnpj, credito_completo: true, preco_confirmado: 71.69,
        finalidade: "Contrato de fornecimento de bebidas", nome: pedidos[0].nome });

    // O mesmo documento por outra relação: a gaveta avisa e leva ao pedido que já existe.
    await page.goto(url);
    await abrir();
    await usarAlvo(page, cnpj, "Usar no Relatório");
    await acao(gaveta).click();
    await passo(gaveta, "Etapa 2, Conferir");
    await acao(gaveta).click();
    await passo(gaveta, "Etapa 3, Justificar");
    await acao(gaveta).click();
    await gaveta.getByText("Pedido em Andamento").waitFor();
    assert.match(await gaveta.innerText(), /Posso Contratar Este Fornecedor\?[\s\S]*Nada foi cobrado agora[\s\S]*Incluído/);
    await conferir("gaveta-aberto");
    await Promise.all([page.waitForURL(resultado), gaveta.getByRole("link", { name: "Abrir o Pedido" }).click()]);

    // Meus Pedidos já traz o Conhecer. Escape fecha e devolve o foco ao cartão.
    await page.goto(url);
    assert.match(await page.locator(".relPedido").first().getAttribute("href"), /\/resultado\?estudio=1$/);
    assert.match(await page.locator(".relPedido").first().innerText(), /Horizonte/);
    const pessoa = page.locator(".conLinha").filter({ hasText: "Cobrar Devedor" });
    await pessoa.click();
    await usarAlvo(page, "52998224725", "Usar no Relatório");
    await gaveta.getByText("Marina Teles Andrade").waitFor();
    await conferir("gaveta-pessoa-escolher");
    await acao(gaveta).click();
    await gaveta.getByText("O CPF Está Regular?").waitFor();
    await gaveta.getByText("Incluir Crédito Completo").waitFor();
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
        await sem.page.locator(".conLinha").filter({ hasText: "Contratar Fornecedor" }).click();
        await usarAlvo(sem.page, "11444777000161", "Usar no Relatório");
        await acao(sem.gaveta).click();
        const desligada = sem.gaveta.getByRole("switch");
        await desligada.click({ force: true });
        assert.deepEqual([await desligada.getAttribute("aria-disabled"), await desligada.getAttribute("aria-checked")], ["true", "false"]);
        assert.match(await desligada.innerText(), /Crédito pausado no momento/i);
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
        await testarPrecoMudado(browser, width, tema, "33014556000196");
    }
    if (width === 1440 && tema === "escuro") await testarPrecoMudado(browser, width, tema, "33592510000154");
    console.log("Conhecer, gaveta", width, tema, "OK");
}

// O preço que sobe entre ver e pedir, o limite de pedidos e a gaveta fechada durante o envio.
async function testarPrecoMudado(browser, width, tema, cnpj) {
    let soltar, segurar = false;
    const { page, gaveta, erros, pedidos, conferir, tela } = await abrirConhecer(browser, width, tema, {
        segurar: pathname => pathname === "/app/relatorios" && segurar ? new Promise(f => { soltar = f; }) : null,
    });
    await page.locator(".conLinha").filter({ hasText: "Contratar Fornecedor" }).click();
    await usarAlvo(page, cnpj, "Usar no Relatório");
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

// Várias fichas na mesma gaveta: tirar uma, a que já tem pedido, crédito em cada, preço novo e um pedido só.
async function testarVarias(browser, width, tema) {
    const celular = width === 390;
    const { page, gaveta, erros, pedidos, conferir, tela } = await abrirConhecer(browser, width, tema);
    const lista = page.locator("#conFichas");
    const abrir = async nomes => {
        if (celular) await lista.locator("#target .target").click();
        for (const nome of nomes) await lista.locator((celular ? "#matches" : "#people") + " .person").filter({ hasText: nome }).click();
        if (celular) await lista.locator("#apply").click();
        await lista.locator((celular ? "#cart" : "#bottom") + ' [data-a="conferir"]').click();
        await passo(gaveta, "Etapa 1, Escolher");
    };
    await abrir(["Construtora Modelo", "Transportes Ficticios", "Marina Exemplo", "Paulo Ficticio", "Mercado Amostra", "Carla Mendes"]);
    assert.equal(await gaveta.locator(".gt h2").innerText(), "Conhecer 6 Fichas");
    const escolhidas = gaveta.locator(".conEscolhidas li");
    assert.equal(await escolhidas.count(), 6);
    assert.equal(await gaveta.locator(".conEscolhidas").evaluate(el => el.scrollHeight > el.clientHeight), true);
    await conferir("varias-escolher");
    for (const nome of ["Paulo Ficticio", "Carla Mendes Rocha"]) await gaveta.getByRole("button", { name: "Retirar " + nome }).click();
    assert.equal(await escolhidas.count(), 4);
    assert.match(await gaveta.locator(".conPe").innerText(), /4 Relatórios\s+R\$\s156/);
    await acao(gaveta).click();
    await passo(gaveta, "Etapa 2, Conferir");
    // A Construtora já tem um pedido aberto: aparece com o motivo e fora da conta.
    assert.match(await gaveta.locator(".conFora").innerText(), /Construtora Modelo[\s\S]*Já Tem Pedido Aberto[\s\S]*Abrir/i);
    assert.match(await gaveta.locator(".conPe").innerText(), /3 Relatórios\s+R\$\s117/);
    await conferir("varias-conferir");
    const pilulas = gaveta.locator(".odPilulas");
    await gaveta.getByText("A Empresa Existe?").waitFor();
    await pilulas.getByRole("button", { name: "Pessoas" }).click();
    await gaveta.getByText("O CPF Está Regular?").waitFor();
    const chave = gaveta.getByRole("switch");
    assert.match(await chave.innerText(), /\+ R\$\s32,69 em Cada\s+Boa Vista, Serasa e Quod, sem Repetir/);
    await chave.click();
    await page.waitForFunction(() => /R\$\s215,07/.test([...document.querySelectorAll(".conPe dd")].at(-1).textContent));
    await chave.scrollIntoViewIfNeeded();
    await conferir("varias-credito");
    await chave.click();
    await page.waitForFunction(() => /R\$\s117/.test(document.querySelector(".conPe dd").textContent));
    await acao(gaveta).click();
    await passo(gaveta, "Etapa 3, Justificar");
    assert.equal(await acao(gaveta).innerText(), "Pedir 3 Relatórios");
    tela.portao = "preco-novo";
    await acao(gaveta).click();
    await gaveta.getByText(/O preço mudou para R\$\s135,00/).waitFor();
    assert.match(await gaveta.locator(".conPe dd").innerText(), /^R\$\s135$/);
    await conferir("varias-justificar");
    await acao(gaveta).dblclick();
    await page.waitForFunction(() => !document.querySelector("dialog[open]"));
    assert.match(await page.locator("#toast").innerText(), /3 relatórios pedidos\. Avisamos por e-mail quando todos terminarem\./);
    await page.waitForFunction(() => [...document.querySelectorAll(".relPedido")].slice(0, 3).every(el => /Na Fila/.test(el.innerText)));
    assert.equal(pedidos.length, 2, "o clique duplo manda um pedido só");
    assert.equal(pedidos[0].grupo, pedidos[1].grupo);
    assert.deepEqual(pedidos.map(p => [p.total_confirmado, p.alvos.length]), [[117, 3], [135, 3]]);
    assert.match(await lista.locator(celular ? "#cart" : "#bottom").innerText(), /Nenhuma Ficha/);
    if (!celular) await page.waitForFunction(() => document.querySelector("#conFichas").shadowRoot.querySelector("#people").innerText.split("Relatório em Andamento").length === 5);
    await conferir("varias-pedidas");

    // Uma ficha só segue o fluxo de sempre, e tirar a última fecha a gaveta.
    tela.portao = "admin";
    await abrir(["Paulo Ficticio"]);
    assert.equal(await gaveta.locator(".gt h2").innerText(), "Conhecer Pessoa");
    await gaveta.getByText("Quem É Esta Pessoa para Você?").waitFor();
    await gaveta.getByRole("button", { name: "Retirar Paulo Ficticio" }).click();
    await page.waitForFunction(() => !document.querySelector("dialog[open]"));
    assert.match(await lista.locator(celular ? "#cart" : "#bottom").innerText(), /Nenhuma Ficha/);

    // Colar Vários, com repetido e um CNPJ que ainda não tem ficha.
    if (celular) await lista.locator("#target .target").click();
    await lista.locator(celular ? '#drawer [data-a="batch"]' : '#pickLinks [data-a="batch"]').click();
    const colados = { novos: [{ id: 902, tipo: "cnpj", valor: "33000167000101" }], existentes: [{ id: 901, tipo: "cpf", valor: "39053344705" }], invalidos: [], sem_cadastro: [] };
    await page.route(/\/estudio\/alvos\/lote(\/conferir)?$/, rota => rota.fulfill({ json: colados }));
    await page.locator("#alvoTexto").fill("390.533.447-05\n39053344705\n33.000.167/0001-01");
    await page.getByRole("button", { name: "Conferir 3 Linhas" }).click();
    await page.getByRole("button", { name: "Usar 2 Fichas" }).waitFor();
    await conferir("varias-colar");
    await page.getByRole("button", { name: "Usar 2 Fichas" }).click();
    await lista.locator(celular ? "#cart" : "#bottom").getByText("2 Relatórios").waitFor();
    assert.match(await lista.locator(celular ? "#cart" : "#bottom").innerText(), /2 Relatórios\s+R\$\s78/);
    assert.deepEqual(erros, []);
    await page.close();
    console.log("Conhecer, várias fichas", width, tema, "OK");
}

let browser;
try {
    assert.equal((await linhas.next()).value, "pronto");
    browser = await chromium.launch({ executablePath: process.env.CHROMIUM_PATH });
    const conhecer = [], varias = [];
    for (const width of larguras([1440, 390])) {
        for (const tema of temas(["claro", "escuro"])) {
            // ESTUDIO_SO=conhecer pula a página de hoje enquanto se ajusta a nova.
            if (process.env.ESTUDIO_SO !== "conhecer") await testar(browser, width, tema);
            conhecer.push(() => testarPaginaConhecer(browser, width, tema), () => testarGavetaConhecer(browser, width, tema));
            varias.push([width, tema]);
        }
    }
    // Páginas independentes, duas por vez.
    await Promise.all([0, 1].map(async () => {
        for (let tarefa; (tarefa = conhecer.shift());) await tarefa();
    }));
    // Esta pede para as mesmas fichas em todo cenário: cada um começa sem os pedidos do anterior.
    for (const [width, tema] of varias) {
        await enviar("reiniciar");
        await testarVarias(browser, width, tema);
    }
    console.log(pasta);
} finally {
    await browser?.close();
    await fila;
    servidor.stdin.end();
    assert.equal(await fim, 0);
}
