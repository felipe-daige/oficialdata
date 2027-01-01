import { larguras, temas } from "./cenarios.mjs";
import { assetsConsultas, componentes } from "./estudio-componentes.mjs";
import { chromium } from "./Admin/playwright.mjs";
import { readFileSync } from "node:fs";
import assert from "node:assert/strict";

const template = componentes(readFileSync("resources/views/autenticado/investigacao/estudio.blade.php", "utf8"))
    .match(/<template id="catalogTemplate">[\s\S]*?<\/template>/)[0]
    .replace(/<link[^>]+href="\/css\/([\w-]+\.css)[^>]*>/g, (_, file) =>
        "<style>" + readFileSync("public/css/" + file, "utf8") + "</style>");
// O pedido do catálogo abre a mesma tela de família da Prévia quando todas as
// fontes escolhidas são da mesma família; senão, o resumo genérico.
async function pedidoLevaFamilia() {
    const page = await browser.newPage({ viewport: { width: 1366, height: 900 } });
    const erros = [];
    page.on("pageerror", e => erros.push(e.message));
    await page.setContent('<base href="http://localhost/">' + template + '<div id="workspace"></div>' + assetsConsultas());
    for (const js of ["ficha-mascaras", "estudio-titulos", "estudio-identidade", "estudio-navegacao", "estudio-paginacao", "consulta-cota", "estudio-consumo",
        "estudio-rodape-preco", "estudio-pedido", "estudio-gaveta", "estudio-esqueleto", "estudio-familias", "estudio-fichas", "estudio-catalogo"])
        await page.addScriptTag({ path: "public/js/" + js + ".js" });
    const casos = [
        [["cndt"], "PF", "certidoes"], [["protestos"], "PF", "dividas"], [["participacao_societaria"], "PJ", "vinculos"],
        [["cndt", "protestos"], "PF", undefined], [["geosampa_tombamento"], "PF", undefined],
    ];
    for (const [chaves, tipo, esperado] of casos) {
        await page.evaluate(({ chaves, tipo }) => {
            document.querySelector("#workspace").remove();
            const host = Object.assign(document.createElement("div"), { id: "workspace" });
            document.body.append(host);
            const shadow = host.attachShadow({ mode: "open" });
            shadow.append(document.querySelector("#catalogTemplate").content.cloneNode(true));
            const itens = chaves.map(chave => ({ chave, nome: chave, grupo: "Teste", estado: "disponivel", marca: { nome: "Teste" },
                valor: 2, tipos: ["PF", "PJ"], pf: [], requisitos: [] }));
            const documento = tipo === "PF" ? "52998224725" : "11222333000181";
            window.aberto = null;
            location.hash = "consultas";
            window.estudioCatalogo({ shadow, data: { itens }, fichas: { pessoas: [{ id: 7, nome: "Ficha", documento, historico: [] }] },
                familiaDoCatalogo: (k, t) => window.estudioFamilias({}).familiaDoCatalogo(k, t),
                resolverPessoas: async lista => ({ encontrados: lista.map(p => ({ tipo: "participante", id: 9, documento: p.documento, tipo_pessoa: tipo })), nao_encontrados: [] }),
                contextoPedido: itens => ({ itens }), open: contexto => { window.aberto = contexto; } });
        }, { chaves, tipo });
        await page.locator("#people .person").first().click();
        for (let i = 0; i < chaves.length; i++) await page.locator(`#list [data-a="s:${i}"]`).click();
        await page.locator('[data-a="review"]').first().click();
        const aberto = await page.waitForFunction(() => window.aberto).then(h => h.jsonValue());
        assert.equal(aberto.familia, esperado, chaves.join(" + "));
    }
    assert.deepEqual(erros, []);
    await page.close();
    console.log("Pedido do catálogo leva a família OK");
}
// Com uma empresa escolhida, a consulta só de CPF não fica marcada: ao retirar a outra, sobrava
// marcada uma consulta que a ficha não pode usar (25/12/2026). Ela entra ao trocar para um CPF.
async function incompativelNaoMarca() {
    const page = await browser.newPage({ viewport: { width: 1366, height: 900 }, reducedMotion: "reduce" });
    const erros = [];
    page.on("pageerror", e => erros.push(e.message));
    await page.setContent('<base href="http://localhost/">' + template + '<div id="workspace"></div>' + assetsConsultas());
    for (const js of ["ficha-mascaras", "estudio-titulos", "estudio-identidade", "estudio-navegacao", "estudio-paginacao", "consulta-cota", "estudio-consumo",
        "estudio-rodape-preco", "estudio-pedido", "estudio-gaveta", "estudio-esqueleto", "estudio-familias", "estudio-fichas", "estudio-catalogo"])
        await page.addScriptTag({ path: "public/js/" + js + ".js" });
    await page.evaluate(() => {
        const shadow = document.querySelector("#workspace").attachShadow({ mode: "open" });
        shadow.append(document.querySelector("#catalogTemplate").content.cloneNode(true));
        const item = (chave, tipos) => ({ chave, nome: chave, grupo: "Teste", estado: "disponivel", marca: { nome: "Teste" },
            valor: 2, tipos, pf: [], requisitos: [] });
        location.hash = "consultas";
        window.estudioCatalogo({ shadow, data: { itens: [item("ambas", ["PF", "PJ"]), item("so_cpf", ["PF"])] },
            fichas: { pessoas: [{ id: 7, nome: "Empresa", documento: "11222333000181", historico: [] },
                { id: 8, nome: "Pessoa", documento: "52998224725", historico: [] }] },
            familiaDoCatalogo: () => undefined, resolverPessoas: async () => ({ encontrados: [], nao_encontrados: [] }),
            contextoPedido: itens => ({ itens }), open: () => {} });
    });
    const marcada = i => page.locator(`#list [data-a="s:${i}"]`).getAttribute("aria-pressed");
    await page.locator("#people .person", { hasText: "Empresa" }).click();
    await page.locator('#list [data-a="s:0"]').click();
    await page.locator('#list [data-a="s:1"]').click();
    assert.equal(await marcada(1), "false");
    assert.match(await page.locator("#pickNotice").innerText(), /selecione uma pessoa com CPF/);
    await page.keyboard.press("Escape");
    await page.locator('#list [data-a="s:0"]').click();
    assert.deepEqual([await marcada(0), await marcada(1)], ["false", "false"]);
    await page.locator('#list [data-a="s:1"]').click();
    await page.locator("#matches .person", { hasText: "Empresa" }).click();
    await page.locator("#matches .person", { hasText: "Pessoa" }).click();
    await page.click("#apply");
    assert.equal(await marcada(1), "true");
    assert.deepEqual(erros, []);
    await page.close();
    console.log("Consulta incompatível com a ficha não fica marcada OK");
}
// Pessoa nova nasce em Adicionar Alvo e volta escolhida: na conta vazia, na busca sem resultado e na gaveta de escolher.
async function pessoaNovaVoltaEscolhida() {
    const page = await browser.newPage({ viewport: { width: 1366, height: 900 }, reducedMotion: "reduce" });
    const erros = [];
    page.on("pageerror", e => erros.push(e.message));
    await page.setContent('<base href="http://localhost/">' + template + '<div id="workspace"></div>' + assetsConsultas());
    for (const js of ["ficha-mascaras", "estudio-titulos", "estudio-identidade", "estudio-navegacao", "estudio-paginacao", "consulta-cota", "estudio-consumo",
        "estudio-rodape-preco", "estudio-pedido", "estudio-gaveta", "estudio-esqueleto", "estudio-familias", "estudio-fichas", "estudio-catalogo"])
        await page.addScriptTag({ path: "public/js/" + js + ".js" });
    await page.evaluate(() => {
        const shadow = document.querySelector("#workspace").attachShadow({ mode: "open" });
        shadow.append(document.querySelector("#catalogTemplate").content.cloneNode(true));
        location.hash = "consultas";
        const guardar = opcoes => { window.pedido = opcoes; };
        window.EstudioAlvos = { abrir: guardar, colarVarios: (estado, voltar, valor) => guardar({ ...estado, voltar, valor }),
            abrirFichaNome: (ficha, opcoes) => guardar({ ficha, ...opcoes }) };
        const vazia = { pessoas: [], paginas: 1 };
        window.semCpf = { ...vazia, sem_cpf: [{ id: 41, valor: "joana prado", antes: null }] };
        window.estudioCatalogo({ shadow, data: { itens: [{ chave: "a", nome: "a", grupo: "Teste", estado: "disponivel", marca: { nome: "Teste" },
            valor: 2, tipos: ["PF", "PJ"], pf: [], requisitos: [] }] }, firstPage: Promise.resolve({ value: vazia }),
            api: async url => String(url).includes("joana") ? window.semCpf : String(url).includes("11222333000181") ? { paginas: 1, pessoas: [{ id: 8, nome: "Atlas Ltda",
                documento: "11222333000181", historico: [{ chave: "a", quando: "30/12/2026", resumo: "Nada consta" }] }] } : vazia,
            familiaDoCatalogo: () => undefined, resolverPessoas: async () => ({ encontrados: [], nao_encontrados: [] }),
            contextoPedido: itens => ({ itens }), open: () => {} });
    });
    const usar = pessoa => page.evaluate(p => window.pedido.aoUsar(p), pessoa);
    const nomes = () => page.locator("#people .person[aria-pressed=true] b").allInnerTexts();
    await page.locator("#people").getByRole("button", { name: "Adicionar Alvo" }).waitFor();
    // Sem nenhuma ficha, Ver Todos não abre uma lista vazia.
    await page.locator('#pickLinks [data-a="people"]').click();
    assert.equal(await page.locator("#drawer[open]").count(), 0);
    assert.equal(await page.evaluate(() => window.pedido.usar), "Usar Esta Ficha");
    await usar({ id: 7, documento: "52998224725", nome: "Marina Teles" });
    assert.deepEqual(await nomes(), ["Marina Teles"]);
    // Quem não está na lista segue com o que foi digitado.
    await page.locator("#q").fill("11222333000181");
    await page.locator("#people").getByRole("button", { name: "Adicionar Alvo" }).click();
    assert.equal((await page.evaluate(() => window.pedido.valor)).replace(/\D/g, ""), "11222333000181");
    await usar({ id: 8, documento: "11222333000181", nome: "Atlas Ltda" });
    assert.equal((await nomes()).length, 2);
    // Da gaveta de escolher, Voltar devolve à lista.
    await page.locator('#pickLinks [data-a="people"]').click();
    assert.equal(await page.locator("#matches .person").count(), 2);
    // A prévia de um resultado recente volta à lista de escolher.
    await page.locator('#matches [data-a^="peek:"]').first().click();
    await page.getByRole("button", { name: "Voltar à Seleção" }).click();
    await page.locator("#matches").waitFor();
    // Colar Vários é a mesma tela de Adicionar Alvo: as fichas voltam somadas às que já estavam marcadas.
    await page.locator('#drawer [data-a="batch"]').click();
    assert.equal(await page.evaluate(() => window.pedido.usar.limite), 50);
    await page.evaluate(() => window.pedido.usar.aoUsar([{ id: 9, documento: "11144477735" }, { id: 7, documento: "52998224725" }]));
    assert.equal((await nomes()).length, 3);
    // Quem está sem CPF aparece com o atalho, não entra no pedido e volta marcado depois de confirmar.
    await page.locator("#q").fill("joana");
    const joana = page.locator("#people .record", { hasText: "Joana Prado" });
    await joana.getByText("Sem CPF", { exact: true }).waitFor();
    await joana.getByRole("button", { name: "Informar CPF" }).click();
    assert.deepEqual(await page.evaluate(() => [window.pedido.ficha.id, !!window.pedido.voltar]), [41, false]);
    await page.evaluate(() => window.pedido.aoConfirmar({ id: 12, documento: "39053344705", nome: "Joana Prado" }));
    assert.equal((await nomes()).length, 4);
    assert.equal(await joana.getByText("Sem CPF", { exact: true }).count(), 0);
    // Pela gaveta de escolher, a volta é para ela, com a pessoa já marcada.
    await page.locator('#pickLinks [data-a="people"]').click();
    await page.locator("#look").fill("joana");
    await page.locator("#matches").getByRole("button", { name: "Informar CPF" }).click();
    assert.equal(await page.locator("#drawer[open]").count(), 0);
    await page.evaluate(() => window.pedido.aoConfirmar({ id: 13, documento: "86288366757", nome: "Joana Prado" }));
    await page.locator('#drawer[open] #matches .person[aria-pressed=true]', { hasText: "862.883.667-57" }).waitFor();
    assert.equal(await page.locator("#apply > :last-child").innerText(), "Usar 5 Fichas");
    // O botão junta os três últimos escolhidos.
    assert.equal(await page.locator("#apply .odGrupo .odAvatar").count(), 3);
    assert.deepEqual(erros, []);
    await page.close();
    console.log("Pessoa nova volta escolhida OK");
}
// A folha base pede a letra em /css/fonts. A página de teste não tem servidor, então a rota entrega o arquivo.
const letraDoSistema = page => page.route("http://localhost/css/fonts/**", route => route.fulfill({
    path: "public" + new URL(route.request().url()).pathname, headers: { "Access-Control-Allow-Origin": "*" },
}));
// A linha marcada sozinha esconde o preço. A caixa de marcar ia para a coluna do preço e o nome
// caía na de 22 px, quebrando a cada três letras na gaveta do Escolher (25/12/2026).
async function linhaMarcadaNaoEspreme() {
    for (const width of larguras([390, 1366])) {
        const page = await browser.newPage({ viewport: { width, height: 800 } });
        await letraDoSistema(page);
        await page.setContent(`<base href="http://localhost/"><dialog class="gaveta" data-tamanho="largo" data-modo="flutuante" open><div class="corpo">
            <form class="passo escolhaFamilia" id="direct"><div id="options">
            <button type="button" class="op" aria-pressed="true"><span class="marca"></span>
            <span><b>TJSP / e-SAJ: Processos do 1º Grau</b><span class="apoio">Tribunal de Justiça do Estado de São Paulo (TJSP)</span></span>
            <span class="pr" hidden>R$ 1,00</span><span class="ck" aria-hidden="true">✓</span></button></div></form></div></dialog>`);
        // A largura do nome depende da letra do sistema. Sem ela o navegador mede com Arial, mais larga.
        for (const css of ["estudio-base", "estudio-gaveta", "estudio-consultas"]) await page.addStyleTag({ path: "public/css/" + css + ".css" });
        assert.ok(await page.evaluate(async () => (await document.fonts.load("600 16px Archivo")).length));
        const [nome, ck] = await page.evaluate(() => [".op b", ".op .ck"].map(s => {
            const r = document.querySelector(s).getBoundingClientRect();
            return { x: r.x, largura: r.width, altura: r.height };
        }));
        assert.ok(nome.largura > 200 && nome.altura < 30, width + ": " + JSON.stringify(nome));
        assert.ok(ck.x < nome.x, width + ": a caixa de marcar fica antes do nome");
        await page.close();
    }
    console.log("Linha marcada da gaveta não espreme o nome OK");
}
const browser = await chromium.launch({ executablePath: process.env.CHROMIUM_PATH });
try {
    for (const width of larguras([320, 390, 1366, 1920])) {
        const page = await browser.newPage({ viewport: { width, height: width === 1920 ? 1080 : 740 } });
        await page.route("http://localhost/images/**", route => route.fulfill({ path: "public" + new URL(route.request().url()).pathname }));
        await letraDoSistema(page);
        await page.setContent('<base href="http://localhost/">' + componentes("<x-estudio.header />") + template + '<div id="workspace"></div>' + assetsConsultas());
        await page.addStyleTag({ path: "public/css/estudio-base.css" });
        await page.addStyleTag({ path: "public/css/estudio.css" });
        await page.addStyleTag({ path: "public/css/estudio-navegacao.css" });

        await page.addScriptTag({ path: "public/js/ficha-mascaras.js" });
        await page.addScriptTag({ path: "public/js/estudio-titulos.js" });
        await page.addScriptTag({ path: "public/js/estudio-identidade.js" });
        await page.addScriptTag({ path: "public/js/estudio-navegacao.js" });
        await page.addScriptTag({ path: "public/js/estudio-paginacao.js" });
        await page.addScriptTag({ path: "public/js/consulta-cota.js" });
        await page.addScriptTag({ path: "public/js/estudio-consumo.js" });
        await page.addScriptTag({ path: "public/js/estudio-exemplos.js" });
        await page.addScriptTag({ path: "public/js/estudio-rodape-preco.js" });
        await page.addScriptTag({ path: "public/js/estudio-pedido.js" });
        await page.addScriptTag({ path: "public/js/estudio-gaveta.js" });
        await page.addScriptTag({ path: "public/js/estudio-esqueleto.js" });
        await page.addScriptTag({ path: "public/js/estudio-familias.js" });
        await page.addScriptTag({ path: "public/js/estudio-fichas.js" });
        await page.addScriptTag({ path: "public/js/estudio-catalogo.js" });
        await page.evaluate(() => {
            const shadow = document.querySelector("#workspace").attachShadow({ mode: "open" });
            shadow.append(document.querySelector("#catalogTemplate").content.cloneNode(true));
            const itens = ["cadastro_quod", "pesquisa_previa_bens", "participacao_societaria",
                "protestos", "tjsp_esaj_primeiro_grau", "cndt"].map(chave => ({
                chave, nome: chave, grupo: "Teste", estado: "disponivel", marca: { nome: "Teste" },
                valor: 2, tipos: ["PF", "PJ"], pf: [], requisitos: [],
            }));
            const outros = ["Zona eleitoral", "Bens", "Água", ...Array.from({ length: 20 }, (_, i) => "Fonte " + (20 - i))];
            outros.forEach((nome, i) => itens.push({
                ...itens[0], nome, chave: "extra_" + i, grupo: "Consultas de teste", valor: i === 1 ? 0 : 2,
            }));
            for (const estado of ["indisponivel", "manutencao", "em_breve", "orcamento"]) {
                itens.push({ ...itens[0], grupo: "Consultas de teste", nome: "Aviso " + estado.replaceAll("_", " "), chave: estado, estado });
            }
            itens[6].descricao = "Aviso eleitoral";
            itens[0].cota = { eixo: "especiais", usado: 27, limite: 150, restante: 123, quando: "no mês", rotulo: "27/150 especiais usadas no mês" };
            itens[1].cota = { eixo: "cartorio", cartorio: true, usado: 3, limite: 8, restante: 5, quando: "hoje", rotulo: "3/8 atos usados hoje, só emolumentos" };
            itens[5].cota = { eixo: "consultas", diaria: true, usado: 174, limite: 175, restante: 1, quando: "hoje", rotulo: "174/175 usadas hoje" };
            const pessoas = Array.from({ length: 12 }, (_, i) => ({
                id: i + 1, nome: "Ficha " + i, documento: String(52998224720 + i), historico: [],
            }));
            pessoas[1].documento = "12ABC34501DE35";
            window.estudioCatalogo({ shadow, data: { itens }, fichas: { pessoas } });
        });
        const list = page.locator("#list");
        const names = list.locator(".service .name b");
        const titles = await names.allTextContents();
        assert.equal(titles.length, 33);
        assert.equal(new Set(titles).size, titles.length);
        assert.deepEqual(titles.slice(5, 10), ["Certidão Trabalhista", "Água", "Bens", "Fonte 1", "Fonte 2"]);
        assert.deepEqual(titles.slice(-5), ["Zona Eleitoral", "Aviso Orcamento", "Aviso em Breve", "Aviso Manutencao", "Aviso Indisponivel"]);
        assert.equal(await page.getByText("Ver todas as consultas").count(), 0);
        const quota = list.locator('[data-a="s:5"]');
        // Cada linha leva o selo com as usadas sobre o total da própria cota (24/12/2026).
        const selo = linha => linha.locator(".seloConsumo").evaluate(s => [...s.querySelectorAll(".seloPalavra, .seloApoio")].map(c => c.textContent).join(" "));
        assert.equal(await selo(quota), "Na Cota 174/175");
        assert.equal(await quota.locator(".seloConsumo.seloFim").count(), 1, "174 de 175 está no fim");
        assert.equal(await quota.locator(".seloConsumo").getAttribute("title"), "174 de 175 Usadas Hoje");
        assert.equal(await selo(list.locator('[data-a="s:0"]')), "Na Cota 27/150");
        assert.equal(await selo(list.locator('[data-a="s:1"]')), "Cartório 3/8");
        assert.doesNotMatch(await list.innerText(), /emolumento|taxa/i);
        await list.locator('[data-a="info:0"]').click();
        assert.match(await page.locator("#drawer").innerText(), /Tipo de Documento/);
        const rodape = page.locator("#drawer .pe .rodapePreco");
        assert.deepEqual(await rodape.locator("dt, dd").allTextContents(), ["Gasto Agora", "R$\u00a00,00"]);
        assert.equal(await rodape.locator(".precoConsumoTopo").innerText(), "Especiais Depois Desta\n28 de 150 Usadas");
        assert.equal(await rodape.locator(".precoNota").count(), 0);
        assert.equal(await rodape.locator(".precoPrincipal").innerText(), "Adicionar ao Pedido");
        await page.locator('#drawer .dtop [data-a="close"]').click();
        await quota.click();
        assert.match(await page.locator("#cart").textContent(), /Na Cota/);
        await page.locator('[data-a="chosen"]:visible').first().click();
        assert.equal(await rodape.locator(".precoPrincipal").innerText(), "Escolher Ficha");
        assert.equal(await rodape.locator(".precoConsumoTopo").innerText(), "Consultas Depois Desta\n175 de 175 Usadas");
        await rodape.locator(".precoAlternativa").click();
        await page.locator("#drawer").waitFor({ state: "hidden" });
        if (width > 920) {
            const people = page.locator("#people .person");
            await people.nth(0).click();
            await people.nth(1).click();
            assert.match(await page.locator("#bottom").innerText(), /2,00/);
            assert.match(await page.locator("#bottom").innerText(), /1 unidade do plano/);
            await people.nth(1).click();
            await people.nth(0).click();
        }
        await quota.click();
        const registry = list.locator('[data-a="s:1"]');
        await registry.click();
        assert.match(await page.locator("#cart").textContent(), /Sob Consulta/);
        await registry.click();
        // Marcar uma consulta não muda a altura de nenhuma linha do Catálogo.
        const alturas = () => list.locator(".service").evaluateAll(els => els.map(el => el.offsetHeight));
        const soltas = await alturas();
        for (const linha of [quota, registry]) for (let vez = 0; vez < 2; vez++) {
            await linha.click();
            assert.deepEqual(await alturas(), soltas, "marcar muda a altura das linhas do Catálogo");
        }
        await page.locator('[data-a="kits"]').click();
        await page.locator('[data-a="kit:1"]').click();
        assert.equal(await page.locator("#drawer h2").innerText(), "Consultas Escolhidas");
        assert.match(await rodape.innerText(), /Depende dos Dados/);
        assert.equal(await page.locator('#drawer [data-a^="remove:"]').count(), 2);
        await page.locator('#drawer [data-a="remove:1"]').click();
        assert.match(await rodape.locator(".precoPrincipal").innerText(), /Escolher Ficha, R\$\s2,00/);
        assert.equal(await page.locator("#drawer .dbody").getByText(/2,00/).count(), 0);
        if (process.env.ESTUDIO_CAPTURAS) await page.screenshot({
            animations: "disabled", path: `${process.env.ESTUDIO_CAPTURAS}/pedido-${width}.png`,
        });
        await page.locator('#drawer [data-a="clear"]').click();
        await page.locator("#drawer").waitFor({ state: "hidden" });
        await list.evaluate(el => { el.scrollTop = 0; });
        await page.evaluate(() => window.scrollTo(0, 0));
        for (const theme of temas(["dark", "light"])) {
            await page.locator(".surface").evaluate((el, theme) => el.classList.toggle("dark", theme === "dark"), theme);
            assert.ok(await list.locator(".seloConsumo").evaluateAll(items => items.length >= 3 && items.every(el =>
                el.clientHeight <= 32 && el.getBoundingClientRect().right < el.closest("button").querySelector(".add, .odMarca").getBoundingClientRect().left)));
            if (process.env.ESTUDIO_CAPTURAS) {
                await page.mouse.move(1, 1);
                await page.screenshot({ animations: "disabled", path: `${process.env.ESTUDIO_CAPTURAS}/cotas-${width}-${theme}.png` });
            }
        }
        if (width > 920) {
            const people = page.locator("#people");
            assert.equal(await people.locator(".record").count(), 12);
            assert.ok(await people.evaluate(el => el.scrollHeight > el.clientHeight));
            const bottom = async selector => page.locator(selector).evaluate(el => el.getBoundingClientRect().bottom);
            const gap = page.viewportSize().height - await bottom(".order");
            assert.ok(gap >= 12 && gap <= 28, String(gap));
            assert.ok(Math.abs(await bottom(".order") - await bottom("#more")) < 1);
            const fixed = async () => Promise.all(["#search", "#filters", "#more", "#people", "#bottom"].map(
                selector => page.locator(selector).boundingBox(),
            ));
            const initial = await fixed();
            await list.hover();
            await page.mouse.wheel(0, 700);
            await page.waitForFunction(() => document.querySelector("#workspace").shadowRoot.getElementById("list").scrollTop > 0);
            assert.deepEqual(await fixed(), initial);
            const last = list.locator(".service:not(.unavailable)").last();
            await last.scrollIntoViewIfNeeded();
            const position = await list.evaluate(el => el.scrollTop);
            await last.click();
            await people.locator(".person").first().click();
            assert.equal(await last.getAttribute("aria-pressed"), "true");
            assert.equal(await list.evaluate(el => el.scrollTop), position);
            await people.locator(".person").first().click();
            await last.click();
            await page.click('[data-a="group:0"]');
            assert.equal(await names.count(), 6);
            assert.equal(await list.evaluate(el => el.scrollTop), 0);
            await page.click('[data-a="group:1"]');
            await page.click('[data-a="free"]');
            assert.deepEqual(await names.allTextContents(), ["Bens"]);
            await page.click('[data-a="group:1"]');
            await page.fill("#search", "eleitoral");
            assert.deepEqual(await names.allTextContents(), ["Zona Eleitoral"]);
            await page.fill("#search", "");
            assert.deepEqual(await names.allTextContents(), titles);
        }
        await page.fill("#search", "aviso");
        assert.deepEqual(await names.allTextContents(), titles.slice(-5));
        await page.fill("#search", "");
        await page.selectOption("#byGroup", { label: "Certidões" });
        assert.deepEqual((await names.allTextContents()).slice(-5), titles.slice(-5));
        await page.click('[data-a="group:0"]');
        // Uma atualização de saldo também pode alterar preços e disponibilidade.
        await page.locator("#workspace").evaluate(host => {
            const itens = [
                { chave: "cadastro_quod", estado: "indisponivel" },
                { chave: "pesquisa_previa_bens", estado: "disponivel", valor: 9.52, cota: {
                    eixo: "cartorio", cartorio: true, usado: 8, limite: 8, quando: "hoje", cheia: true,
                    valor: 9.52, restante: 0, rotulo: "8/8 atos usados hoje, a partir de R$ 9,52",
                } },
                { chave: "participacao_societaria", estado: "disponivel", valor: 2, cota: {
                    eixo: "especiais", usado: 4, limite: 20, quando: "no teste", trial: true, peso: 2,
                    restante: 16, rotulo: "4/20 especiais usadas no teste, exige 2 por alvo",
                } },
                { chave: "cndt", estado: "disponivel", valor: 2, cota: {
                    eixo: "consultas", diaria: true, usado: 175, limite: 175, quando: "hoje", cheia: true,
                    valor: 2, restante: 0, rotulo: "175/175 usadas hoje, R$ 2,00",
                } },
                { chave: "protestos", estado: "disponivel", valor: 4, cota: {
                    eixo: "especiais", teto_trial: true, cheia: true, usado: 10, limite: 150,
                    valor: 4, restante: 0, rotulo: "Limite do teste, R$ 4,00",
                } },
            ];
            host.dispatchEvent(new CustomEvent("estudio:cotas", { detail: { itens } }));
        });
        assert.equal(await names.last().textContent(), "Endereços e Telefones");
        assert.equal(await list.locator(".odSelo[data-estado=pausada]").innerText(), "Pausada");
        assert.match(await list.locator(".unavailable").getAttribute("aria-label"), /Pausada/);
        // Cota cheia: o selo passa ao preço. O cartório, antes do registro, mostra o mínimo.
        assert.match(await registry.locator(".seloConsumo.seloPago").innerText(), /^A Partir de R\$\s9,52$/);
        assert.equal(await selo(list.locator('[data-a="s:2"]')), "Na Cota 4/20");
        assert.equal(await list.locator('[data-a="s:2"] .seloConsumo').getAttribute("title"), "4 de 20 Usadas no Teste. Conta 2 por Alvo");
        assert.match(await list.locator('[data-a="s:2"]').getAttribute("aria-label"), /exige 2 por alvo/);
        assert.match(await quota.locator(".seloConsumo.seloPago").innerText(), /^R\$\s2,00$/);
        assert.match(await list.locator('[data-a="s:3"] .seloConsumo.seloPago').innerText(), /^R\$\s4,00$/);
        assert.match(await list.locator('[data-a="s:3"]').getAttribute("aria-label"), /Limite do teste/);
        await page.click('[data-a="group:1"]');
        assert.equal(await names.first().textContent(), "Imóveis por CPF ou CNPJ");
        assert.equal(await list.locator(".service.unavailable").count(), 5);
        assert.equal((await names.allTextContents()).at(-6), "Zona Eleitoral");
        assert.equal((await names.allTextContents()).at(-2), "Endereços e Telefones");
        const row = page.locator('[data-a="s:4"]');
        await row.evaluate(el => el.scrollIntoView({ block: "center" }));
        const original = await row.elementHandle();
        const position = await row.boundingBox();
        const scroll = await page.evaluate(() => window.scrollY);
        for (const selected of [true, false]) {
            await row.click();
            // A logo da fonte voa da linha até o botão do pedido que está à vista.
            if (selected) await page.waitForFunction(() => document.querySelectorAll(".odSolta:popover-open").length === 1);
            assert.equal(await original.evaluate(el => el.isConnected && el.getRootNode().activeElement === el), true);
            assert.equal(await row.getAttribute("aria-pressed"), String(selected));
            assert.equal(await page.evaluate(() => window.scrollY), scroll);
            assert.deepEqual(await row.boundingBox(), position);
            assert.match(await page.locator("#cart").textContent(), selected ? /2,00/ : /A Confirmar/);
        }
        if (width === 1920) {
            const list = page.locator("#people");
            const actions = page.locator("#pickLinks");
            const review = page.locator("#bottom");
            const last = list.locator(".person").last();
            const before = await actions.boundingBox();
            await last.click();
            assert.equal(await last.getAttribute("aria-pressed"), "true");
            assert.deepEqual(await actions.boundingBox(), before);
            assert.ok(await list.evaluate(el => el.scrollTop > 0));
            await list.evaluate(el => { el.scrollTop = 0; });
            for (const [height, expected] of [[720, 3], [768, 3], [900, 4], [1080, 6]]) {
                await page.setViewportSize({ width, height });
                await page.waitForFunction(count => {
                    const list = document.querySelector("#workspace").shadowRoot.getElementById("people");
                    const top = list.getBoundingClientRect().top + list.clientTop;
                    const bottom = list.children[count - 1].getBoundingClientRect().bottom;
                    return Math.abs(bottom - top - list.clientHeight) < 1;
                }, expected, { timeout: 3000 });
                const box = await review.boundingBox();
                assert.ok(box.y + box.height <= height);
                assert.equal(await last.getAttribute("aria-pressed"), "true");
            }
        }
        const target = page.locator("#target .target");
        if (width <= 920) await target.click();
        const cards = page.locator(width <= 920 ? "#matches .person" : "#people .person");
        for (const [index, type] of ["PF", "PJ"].entries()) {
            const avatar = cards.nth(index).locator(".odAvatar");
            assert.equal(await avatar.getAttribute("aria-hidden"), "true");
            assert.equal(await avatar.getAttribute("data-avatar"), type);
            assert.match(await avatar.textContent(), /^\p{L}{1,2}$/u);
        }
        if (width <= 920) {
            await cards.nth(1).click();
            await page.click("#apply");
            assert.ok(await target.locator('[data-avatar="PJ"]').isVisible());
            assert.equal(await target.locator("small").textContent(), "12.ABC.345/01DE-35");
            assert.ok(await target.locator("small").evaluate(el => el.scrollWidth <= el.clientWidth + 1));
            await target.click();
            await page.click('#matches [data-a="draft:0"]');
            await page.click("#apply");
            assert.equal(await target.locator("b").textContent(), "2 fichas selecionadas");
            assert.ok(await target.locator(".sign svg").isVisible());
            assert.equal(await target.locator("[data-avatar]").count(), 0);
        }
        await page.close();
    }
    await pedidoLevaFamilia();
    await incompativelNaoMarca();
    await pessoaNovaVoltaEscolhida();
    await linhaMarcadaNaoEspreme();
} finally {
    await browser.close();
}
