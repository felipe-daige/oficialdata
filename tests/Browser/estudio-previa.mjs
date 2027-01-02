import { larguras, temas } from "./cenarios.mjs";
import assert from "node:assert/strict";
import { readFileSync } from "node:fs";
import { chromium } from "./Admin/playwright.mjs";
import { assetsConsultas, componentes, conferirCaixa } from "./estudio-componentes.mjs";

// Prévia do catálogo: a tela real de resultado, com dados fictícios, na gaveta do próprio catálogo.
const template = componentes(readFileSync("resources/views/autenticado/investigacao/estudio.blade.php", "utf8"))
    .match(/<template id="catalogTemplate">[\s\S]*?<\/template>/)[0]
    .replace(/<link[^>]+href="\/css\/([\w-]+\.css)[^>]*>/g, (_, file) =>
        "<style>" + readFileSync("public/css/" + file, "utf8") + "</style>");
const scripts = ["ficha-mascaras", "estudio-titulos", "estudio-identidade", "estudio-navegacao", "estudio-paginacao",
    "consulta-cota", "estudio-consumo", "estudio-rodape-preco", "estudio-pedido", "estudio-gaveta", "estudio-esqueleto",
    "estudio-tela", "estudio-resultados", "estudio-familias", "estudio-fichas", "estudio-catalogo"];

const certidao = motivo => ({
    final: true, situacao: "Consulta Concluída", tom: "ok",
    fontes: [{ nome: "CNDT", chave: "cndt", texto: "Achou 1", tom: "ok", respondida: true }],
    detalhe: { resumo: { sem_resultados: [] }, certidoes: [{
        fonte: "cndt", nome: "CNDT", estado: "positiva", motivo, processo: "0010234-56.2023.5.02.0011",
        valor: 8420, validade: "15/03/2027", comprovante_url: "/app/consulta/resultado/1/comprovante/cndt",
    }] },
});
const exemplos = {
    cndt: { dados: certidao("Débito Trabalhista em 2 Processos"), pj: certidao("Débito da Empresa em 1 Processo") },
    geosampa_tombamento: {
        titulo: "Lote em Área de Entorno",
        campos: [["SQL", "•••.•••.0421-•"], ["CONPRESP", "Entorno de Bem Tombado"], ["IPHAN", "Sem Incidência"]],
        nota: "Entorno indica proximidade de um bem protegido.",
    },
    // A tela de Certidões não monta sem a lista: a Prévia some em vez de mostrar a tela genérica.
    certidao_quebrada: { dados: { detalhe: { certidoes: null } } },
    // Fonte só de CNPJ: com uma ficha PF escolhida primeiro, a Prévia usa o tipo que a fonte aceita.
    certidao_empresa: { dados: certidao("Débito Só da Empresa") },
};

const capturar = async (page, nome) => {
    if (!process.env.ESTUDIO_CAPTURAS) return;
    await page.locator("#drawer .previaResultado").scrollIntoViewIfNeeded();
    await page.waitForTimeout(700);
    await page.screenshot({ path: process.env.ESTUDIO_CAPTURAS + "/previa-" + nome + ".png" });
};
const browser = await chromium.launch({ executablePath: process.env.CHROMIUM_PATH });
try {
    for (const [width, tema] of temas(larguras([[1366, "claro"], [390, "escuro"]]))) {
        const page = await browser.newPage({ viewport: { width, height: 900 } });
        const erros = [];
        page.on("pageerror", e => erros.push(e.message));
        await page.route("http://localhost/images/**", route => route.fulfill({ path: "public" + new URL(route.request().url()).pathname }));
        await page.route("http://localhost/css/fonts/**", route => route.fulfill({
            path: "public" + new URL(route.request().url()).pathname, headers: { "Access-Control-Allow-Origin": "*" },
        }));
        // Página em http://localhost/: a tela de certidões monta o link do PDF sobre location.origin.
        await page.route("http://localhost/", route => route.fulfill({ contentType: "text/html",
            body: "<!doctype html><html><body>" + componentes("<x-estudio.header />") + template + '<div id="workspace"></div>' + assetsConsultas() + "</body></html>" }));
        await page.goto("http://localhost/");
        if (tema === "escuro") await page.evaluate(() => document.body.classList.add("dark"));
        for (const css of ["estudio-base", "estudio", "estudio-navegacao"]) await page.addStyleTag({ path: "public/css/" + css + ".css" });
        await page.addScriptTag({ content: "window.estudioExemplos = " + JSON.stringify(exemplos) + ";" });
        for (const js of scripts) await page.addScriptTag({ path: "public/js/" + js + ".js" });
        await page.evaluate(() => {
            const shadow = document.querySelector("#workspace").attachShadow({ mode: "open" });
            shadow.append(document.querySelector("#catalogTemplate").content.cloneNode(true));
            shadow.querySelector(".surface")?.classList.toggle("dark", document.body.classList.contains("dark"));
            const base = { grupo: "Teste", estado: "disponivel", marca: { nome: "Teste" }, valor: 2, tipos: ["PF", "PJ"], pf: [], requisitos: [] };
            const itens = [
                { ...base, chave: "cndt", nome: "CNDT", minimo: 2 },
                { ...base, chave: "geosampa_tombamento", nome: "GeoSampa Tombamento", tipos: ["PF"] },
                { ...base, chave: "sem_exemplo", nome: "Sem Exemplo" },
                { ...base, chave: "certidao_quebrada", nome: "Certidão Quebrada" },
                { ...base, chave: "certidao_empresa", nome: "Certidão da Empresa", tipos: ["PJ"] },
            ];
            const pessoas = [
                { id: 1, nome: "Ficha PF", documento: "52998224725", historico: [] },
                { id: 2, nome: "Ficha PJ", documento: "12ABC34501DE35", historico: [] },
            ];
            const f = window.estudioFamilias({});
            const familiaDoCatalogo = (chave, tipo) => chave === "certidao_quebrada" ? "certidoes"
                : chave === "certidao_empresa" ? (tipo === "PJ" ? "certidoes" : undefined) : f.familiaDoCatalogo(chave, tipo);
            window.estudioCatalogo({ shadow, data: { itens }, fichas: { pessoas }, familiaDoCatalogo });
            // Uma consulta em andamento na gaveta global não pode ser afetada pela Prévia.
            const corpo = document.createElement("p");
            corpo.id = "consultaEmCurso";
            corpo.textContent = "Consultando as fontes escolhidas";
            const lado = document.createElement("main");
            document.body.append(lado);
            window.EstudioGaveta.abrir({ titulo: "Processos", corpo, aoLado: lado });
        });
        const list = page.locator("#list");
        const drawer = page.locator("#drawer");
        const abrir = async nome => {
            await list.locator(`[aria-label="Prévia de ${nome}"]`).click();
            await drawer.locator(".dtop").waitFor();
        };
        const fechar = () => drawer.locator('.dtop [data-a="close"]').click();

        await abrir("Certidão Trabalhista");
        const previa = drawer.locator(".previaResultado");
        await previa.locator(".resultadoCertidoes").waitFor();
        assert.deepEqual(await previa.locator(".faixaPrevia span").allInnerTexts(), ["Prévia do Resultado", "Exemplo Fictício"]);
        // Cinza, não azul: azul é só do que se clica. No escuro, a superfície e o apoio do tema.
        const faixa = await previa.locator(".faixaPrevia").evaluate(f => {
            const sonda = document.createElement("i");
            sonda.style.cssText = "background: var(--fundo, var(--soft)); color: var(--tinta-suave, var(--muted))";
            f.after(sonda);
            const [a, b] = [getComputedStyle(f), getComputedStyle(sonda)];
            const r = { fundo: a.backgroundColor, tinta: a.color, fundoTema: b.backgroundColor, tintaTema: b.color };
            sonda.remove();
            return r;
        });
        if (tema === "claro") assert.deepEqual([faixa.fundo, faixa.tinta], ["rgb(237, 241, 246)", "rgb(91, 102, 118)"]);
        else assert.deepEqual([faixa.fundo, faixa.tinta], [faixa.fundoTema, faixa.tintaTema]);
        assert.match(await previa.innerText(), /Débito Trabalhista em 2 Processos/);
        // Só a positiva: o título não conta "0 Negativas".
        await previa.locator(".resultadoCertidoes h3", { hasText: /^1 Positiva$/ }).waitFor({ timeout: 5000 });
        const ordem = await drawer.evaluate(d => [".serviceIntro", ".note", ".previaResultado", ".facts"]
            .map(s => [...d.querySelectorAll("*")].indexOf(d.querySelector(s))));
        assert.ok(ordem.every(n => n >= 0) && ordem.every((n, i) => !i || n > ordem[i - 1]), "ordem " + ordem);
        assert.equal(await drawer.locator("details.spec").count(), 0);
        assert.match(await drawer.locator(".pe").innerText(), /Adicionar ao Pedido/);
        assert.deepEqual(await conferirCaixa(previa), []);
        await capturar(page, "cndt-" + width + "-" + tema);

        // Nada dentro da Prévia navega nem pede nada.
        const pedidos = [];
        page.on("request", r => ["document", "fetch", "xhr"].includes(r.resourceType()) && pedidos.push(r.url()));
        const url = page.url();
        for (const alvo of await previa.locator("a, button, [data-pdf]").all()) await alvo.dispatchEvent("click");
        await page.waitForTimeout(300);
        assert.deepEqual(pedidos, []);
        assert.equal(page.url(), url);
        await fechar();

        await abrir("GeoSampa Tombamento");
        const texto = drawer.locator(".previaResultado .cartaoResultado");
        assert.equal(await texto.locator("h3").innerText(), "Lote em Área de Entorno");
        assert.deepEqual(await texto.locator("dt").allInnerTexts(), ["SQL", "CONPRESP", "IPHAN"]);
        assert.match(await texto.innerText(), /Entorno indica proximidade/);
        assert.deepEqual(await conferirCaixa(drawer.locator(".previaResultado")), []);
        await capturar(page, "texto-" + width + "-" + tema);
        await fechar();

        for (const nome of ["Sem Exemplo", "Certidão Quebrada"]) {
            await abrir(nome);
            await drawer.locator(".facts").waitFor();
            assert.equal(await drawer.locator(".previaResultado").count(), 0, nome);
            await fechar();
        }

        if (width > 920) {
            await page.locator("#people .person").nth(1).click();
            await abrir("Certidão Trabalhista");
            await drawer.locator(".previaResultado .resultadoCertidoes").waitFor();
            assert.match(await drawer.locator(".previaResultado").innerText(), /Débito da Empresa em 1 Processo/);
            await fechar();
            // PF primeiro na seleção, fonte só de CNPJ: a Prévia monta com o tipo que a fonte aceita.
            await page.locator("#people .person").nth(1).click();
            await page.locator("#people .person").nth(0).click();
            await page.locator("#people .person").nth(1).click();
            await abrir("Certidão da Empresa");
            await drawer.locator(".previaResultado .resultadoCertidoes").waitFor({ timeout: 5000 })
                .catch(() => assert.fail("a Prévia sumiu com a ficha PF escolhida primeiro"));
            assert.match(await drawer.locator(".previaResultado").innerText(), /Débito Só da Empresa/);
            await fechar();
        }

        assert.equal(await page.locator("#consultaEmCurso").count(), 1);
        assert.equal(await page.evaluate(() => window.EstudioGaveta.el.open), true);
        assert.deepEqual(erros, []);
        console.log("estudio-previa", width, tema, "OK");
        await page.close();
    }
    await todosOsExemplos();
} finally {
    await browser.close();
}

// Cada exemplo do arquivo real monta a sua tela: família com dados, ou cartão de texto.
// PREVIA_FAMILIA=<família|texto> roda só um grupo.
async function todosOsExemplos() {
    const largura = Number(process.env.PREVIA_LARGURA || 1366), tema = process.env.PREVIA_TEMA || "claro";
    const page = await browser.newPage({ viewport: { width: largura, height: 900 } });
    const erros = [], capturadas = new Set();
    page.on("pageerror", e => erros.push(e.message));
    await page.route("http://localhost/images/**", route => route.fulfill({ path: "public" + new URL(route.request().url()).pathname }));
    await page.route("http://localhost/", route => route.fulfill({ contentType: "text/html",
        body: "<!doctype html><html><body>" + componentes("<x-estudio.header />") + template + assetsConsultas() + "</body></html>" }));
    await page.goto("http://localhost/");
    for (const css of ["estudio-base", "estudio", "estudio-navegacao"]) await page.addStyleTag({ path: "public/css/" + css + ".css" });
    for (const js of ["estudio-exemplos", ...scripts]) await page.addScriptTag({ path: "public/js/" + js + ".js" });
    if (tema === "escuro") await page.evaluate(() => document.body.classList.add("dark"));
    // Toda variante `pj` monta também: com uma ficha CNPJ, é ela que a Prévia mostra.
    const chaves = await page.evaluate(() => Object.entries(window.estudioExemplos)
        .flatMap(([k, e]) => e.pj ? [[k, false], [k, true]] : [[k, false]]));
    const filtro = process.env.PREVIA_FAMILIA;
    // Montar um exemplo não pede nada a ninguém: nem PDF, nem miniatura, nem dado da conta.
    const pedidos = [];
    let atual = "";
    page.on("request", r => {
        const u = r.url();
        if (!u.startsWith("data:") && !u.startsWith("http://localhost/images/") && u !== "http://localhost/" && !u.endsWith("/css/acesso-restrito.css")) pedidos.push(atual + " " + u);
    });
    // Fonte com família cujo exemplo ainda é só texto: o catálogo mostra o cartão de texto dela.
    const soTexto = ["pge_sp_cndt"];
    let n = 0;
    for (const [chave, pj] of chaves) {
        atual = chave + (pj ? " (pj)" : "");
        const caso = await page.evaluate(([chave, pj]) => {
            const tipos = pj || /_pj$|_cnpj$/.test(chave) ? ["PJ"] : ["PF", "PJ"];
            const familia = window.estudioFamilias({}).familiaDoCatalogo(chave, tipos[0]);
            document.querySelector("#workspace")?.remove();
            const host = document.createElement("div");
            host.id = "workspace";
            document.body.append(host);
            const shadow = host.attachShadow({ mode: "open" });
            shadow.append(document.querySelector("#catalogTemplate").content.cloneNode(true));
            shadow.querySelector(".surface")?.classList.toggle("dark", document.body.classList.contains("dark"));
            const item = { chave, nome: "Fonte em Teste", grupo: "Teste", estado: "disponivel", marca: { nome: "Teste" }, valor: 2, tipos, pf: [], requisitos: [] };
            window.estudioCatalogo({ shadow, data: { itens: [item] }, fichas: { pessoas: [] },
                familiaDoCatalogo: (k, t) => window.estudioFamilias({}).familiaDoCatalogo(k, t) });
            const e = window.estudioExemplos[chave];
            return { familia: familia || "texto", formato: e.dados ? "dados" : e.titulo ? "texto" : "antigo" };
        }, [chave, pj]);
        if (filtro && caso.familia !== filtro) continue;
        n++;
        const tela = soTexto.includes(chave) ? "texto" : caso.familia;
        assert.equal(caso.formato, tela === "texto" ? "texto" : "dados", atual);
        await page.locator("#workspace >> #list .detailsIcon").click();
        const previa = page.locator("#workspace >> #drawer .previaResultado");
        await previa.locator(tela === "texto" ? ".cartaoPrevia" : ".resultadoFamilia").waitFor({ timeout: 5000 })
            .catch(() => assert.fail(atual + ": a Prévia não montou a tela " + tela));
        assert.doesNotMatch(await previa.innerHTML(), /{{|undefined|NaN/, atual);
        assert.deepEqual(await conferirCaixa(previa), [], atual);
        // CSS do catálogo não pode tirar peça da tela do lugar (o aside da barra lateral antiga fazia isso).
        assert.deepEqual(await previa.evaluate(el => [...el.querySelectorAll("*")]
            .filter(n => ["fixed", "sticky"].includes(getComputedStyle(n).position)).map(n => n.className)), [], atual);
        if (tela === "dividas") {
            const peca = previa.locator(".creditoCompleta");
            assert.match(await peca.locator(".creditoTotal").innerText(), /Total em Aberto/, atual);
            assert.equal(await peca.locator(".creditoScore").count(), 0, atual);
        }
        const captura = tela === "dividas" ? `dividas-${chave}${pj ? "-pj" : ""}` : caso.familia;
        if (process.env.ESTUDIO_CAPTURAS && !capturadas.has(captura)) {
            capturadas.add(captura);
            await page.waitForTimeout(800);
            await page.screenshot({ path: `${process.env.ESTUDIO_CAPTURAS}/familia-${captura}-${largura}-${tema}.png` });
        }
    }
    assert.ok(n > 0, "nenhum exemplo no filtro " + filtro);
    await page.waitForTimeout(300);
    assert.deepEqual(pedidos, []);
    assert.deepEqual(erros, []);
    console.log("estudio-previa exemplos OK", n);
    await page.close();
}
