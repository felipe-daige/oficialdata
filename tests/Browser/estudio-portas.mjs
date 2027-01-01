import { larguras, temas } from "./cenarios.mjs";
// As portas do caso: Casos, Ficha e Pessoas, e o que o topo do caso oferece. PRINTS=pasta guarda as telas.
import assert from "node:assert/strict";
import { readFileSync, mkdirSync } from "node:fs";
import { chromium } from "./Admin/playwright.mjs";
import { amostras } from "./estudio-amostras.mjs";
import { componentes, paginaCasos } from "./estudio-componentes.mjs";
import { caminhoPublico, evidencias } from "../Frontend/support/caminhos.mjs";

const base = "/app/investigacao/estudio";
const html = componentes(readFileSync("resources/views/autenticado/investigacao/estudio.blade.php", "utf8"))
    .replace(/{{.*?}}/g, "test");
const pasta = process.env.PRINTS || evidencias("estudio-portas");
mkdirSync(pasta, { recursive: true });
const dados = amostras();
const marina = dados.busca.pessoas[0];
const casos = [
    { id: 1, nome: "Cobrança Marina Teles", situacao: "novidade", alvo_tipo: "documento", alvo_documento: marina.documento,
        nome_ficha: marina.nome, ficha_id: marina.id, pessoas: 2, updated_at: "2026-12-24T12:00:00Z", revisao: 1,
        tarefa: "Avaliar a doação da matrícula 18.733", fontes: [
            { chave: "cadastro_quod", resumo: "Rua das Acácias, 210, Campinas/SP", data: "2026-12-24T12:00:00Z", achou: true },
            { chave: "pgfn_devedores", resumo: "Nada Consta", data: "2026-12-22T12:00:00Z", achou: false },
        ] },
];
const listaCasos = [{ id: 1, nome: "Cobrança Marina Teles" }, { id: 2, nome: "Compra de Imóvel" }];
const pessoas = [
    { ...marina, papel: "Alvo", fonte: "Busca direta", casos: 2, casos_lista: listaCasos },
    { id: 902, documento: "04252011000110", nome: "EMPRESA EXEMPLO LTDA", papel: "Sócia", fonte: "cadastro", casos: 1, casos_lista: [listaCasos[0]] },
    { id: 903, documento: "11144477735", nome: "Bia Teste", papel: "Proprietária", fonte: "confirmacao_veicular", casos: 0, casos_lista: [] },
];
const raiz = { id: "raiz", rotulo: marina.nome, documento: marina.documento, tipo_pessoa: "PF", estado: "raiz" };

const empresa = pessoas[1];
const browser = await chromium.launch({ executablePath: process.env.CHROMIUM_PATH });
async function cenario(width, tema) {
    const celular = width <= 760;
    const p = await browser.newPage({ viewport: { width, height: celular ? 844 : 900 }, hasTouch: celular, reducedMotion: "reduce" });
    p.setDefaultTimeout(10000);
    const erros = [];
    p.on("pageerror", e => erros.push(e.message));
    await p.addInitScript(valor => localStorage.setItem("od-estudio-tema", valor), tema);
    let liberarPerfil, aguardoPerfil;
    function segurarPerfil() {
        aguardoPerfil = new Promise(resolve => { liberarPerfil = resolve; });
    }
    await p.route("**/*", async r => {
        const { pathname, searchParams: q } = new URL(r.request().url());
        const json = valor => r.fulfill({ json: valor });
        if (/^\/(js|css|images|binary_files|build)\//.test(pathname)) return r.fulfill({ path: caminhoPublico(pathname) });
        if (pathname === base) return r.fulfill({ contentType: "text/html", body: html });
        const path = pathname.slice(base.length);
        if (r.request().method() === "POST" && /^\/perfil\/\d+$/.test(path)) await aguardoPerfil;
        if (path === "/lista") return json(q.get("modo") === "casos" ? paginaCasos(casos, q) : { pessoas, paginas: 1 });
        if (path === "/sincronizar") return json({ mais: false, apos: 0, alterado: false });
        const caso = listaCasos.find(c => path === "/caso/" + c.id);
        if (caso) return json({ ...caso, rede: { raiz: "raiz", nos: [raiz], arestas: [] }, pessoas: { raiz: marina.id }, fichas: [marina],
            outros_alvos: { itens: [], mais: false }, pistas: [], historico: [], layout: {}, revisao: 1 });
        if (path === "/ficha/" + empresa.id) return json({ ...dados.ficha[marina.id], p: empresa, casos: empresa.casos_lista });
        if (path === "/perfil/" + empresa.id) return json({ ...dados.perfil[marina.id], caso: 1, rede: {
            raiz: "empresa", nos: [{ id: "empresa", documento: empresa.documento, tipo_pessoa: "PJ", rotulo: empresa.nome }], arestas: [] } });
        if (path === "/ficha/" + marina.id) return json({ ...dados.ficha[marina.id], casos: listaCasos });
        if (path === "/perfil/" + marina.id) return json({ ...dados.perfil[marina.id], caso: 1 });
        if (path.startsWith("/catalogo/")) return json(dados.catalogoFicha);
        if (path === "/consultas" && q.get("modo") === "familias") return json(dados.catalogo[q.get("tipo_pessoa")]);
        return r.abort();
    });
    const ir = hash => p.evaluate(h => { location.hash = h; }, hash);
    const tema_ = tema === "light" ? "claro" : "escuro";
    const print = async nome => {
        await p.evaluate(() => document.fonts.ready);
        await p.screenshot({ path: `${pasta}/${nome}-${width}-${tema_}.png`, animations: "disabled" });
        assert.ok(await p.evaluate(() => document.documentElement.scrollWidth <= innerWidth), `${nome}: rolagem lateral`);
    };
    const alvo44 = async seletor => {
        const baixos = await p.locator(seletor).evaluateAll(els => els.filter(el => el.checkVisibility())
            .map(el => [el.textContent.trim(), el.getBoundingClientRect().height]).filter(([, h]) => h < 44));
        assert.deepEqual(baixos, [], `${seletor} abaixo de 44 px`);
    };
    const noCaso = async id => {
        await p.waitForURL("**#caso/" + id);
        await p.locator("button.qPerson.root").waitFor();
        assert.match(await p.innerText("#studioHeading"), new RegExp(listaCasos[id - 1].nome));
    };

    // 1. Casos: a prévia na linha leva ao caso.
    await p.goto("http://localhost" + base + "#casos");
    await p.mouse.move(width - 2, 2);
    const avatar = p.locator('tr[data-caso="1"] [data-iniciais]');
    await avatar.waitFor();
    assert.ok(await avatar.evaluate(e => {
        const box = e.getBoundingClientRect();
        return box.width >= 32 && box.height >= 32 && parseFloat(getComputedStyle(e.firstElementChild).fontSize) >= 14;
    }));
    await print("avatares");
    await p.locator('tr[data-caso="1"] .casoMais').click();
    await alvo44(".casoDestinos a, .casoMais");
    await print("casos");
    await p.locator(".casoQuadro").click();
    await noCaso(1);

    // 2. Ficha: cada caso da pessoa tem a própria linha nas ações.
    const esqueleto = p.locator(".es-abertura");
    const acoes = p.locator(".odAcoes:has(#pfPrint)"), linhasCaso = acoes.locator('a[href^="#caso/"]');
    const esperarFicha = async pessoa => {
        await esqueleto.waitFor({ state: "detached" });
        await p.locator("#pfV4 h1").filter({ hasText: pessoa.nome }).waitFor({ state: "attached" });
    };
    for (const pessoa of [empresa, marina]) {
        segurarPerfil();
        await ir("perfil/" + pessoa.id);
        await esqueleto.locator(".es-identidade[data-pronta]").waitFor({ state: "attached" });
        // A capa tem a mesma altura na espera e na ficha pronta, com um caso ou com dois.
        assert.equal(await esqueleto.locator(".pfCaso, .odAbas").count(), 0);
        const capa = () => p.locator("#pfV4 .pfCabecalho").evaluate(el => el.getBoundingClientRect().height);
        const espera = await capa();
        liberarPerfil();
        await esperarFicha(pessoa);
        assert.ok(Math.abs(await capa() - espera) <= 1, `Capa muda de altura: ${espera} e ${await capa()}`);
        assert.equal(await p.locator("#pfV4 :is(.pfCaso, .odAbas, #pfResumo)").count(), 0);
        if (pessoa === empresa) {
            assert.deepEqual(await linhasCaso.evaluateAll(as => as.map(a => a.getAttribute("href"))), ["#caso/1"]);
            await print("empresa");
        }
    }
    const conferirCasos = async () => {
        await acoes.locator("summary").click();
        assert.deepEqual(await linhasCaso.evaluateAll(as => as.map(a => a.getAttribute("href"))), ["#caso/1", "#caso/2"]);
        for (const [i, caso] of listaCasos.entries()) assert.match(await linhasCaso.nth(i).innerText(), new RegExp("Abrir Caso\\s+" + caso.nome));
        await alvo44(".odAcoesLista a, .odAcoesLista button");
    };
    await conferirCasos();
    await print("ficha");
    await p.reload();
    await esperarFicha(marina);
    await conferirCasos();
    await linhasCaso.nth(1).click();
    await noCaso(2);

    // 3. Pessoas: um caso abre direto, dois ou mais mostram a lista, nenhum diz "Sem caso".
    await ir("pessoas");
    const linha = id => p.locator(".pessoaLinha").filter({ has: p.locator(`[data-row="${id}"]`) });
    await linha(marina.id).waitFor();
    assert.equal(await linha(903).locator(".pessoaSemCaso").innerText(), "Sem caso");
    assert.equal(await linha(902).locator("a.pessoaCaso").getAttribute("href"), "#caso/1");
    assert.equal((await linha(marina.id).locator("summary").innerText()).trim(), "2 Casos");
    await alvo44(".pessoaCaso");
    await linha(marina.id).locator("summary").click();
    await alvo44(".pessoaCasos > div a");
    const menu = await linha(marina.id).locator(".pessoaCasos > div").boundingBox();
    assert.ok(menu.x >= 0 && menu.x + menu.width <= width, "Lista de casos dentro da tela");
    // Nenhum controle sai do cartão da pessoa.
    assert.ok(await p.locator(".pessoaLinha").evaluateAll(els => els.every(el => [...el.querySelectorAll(":scope > a, :scope > details, :scope > span")]
        .every(c => c.getBoundingClientRect().right <= el.getBoundingClientRect().right + 1))), "Controle fora da linha");
    await print("pessoas");
    await p.keyboard.press("Escape");
    assert.equal(await p.locator(".pessoaCasos[open]").count(), 0);
    await linha(marina.id).locator("summary").click();
    await linha(marina.id).getByRole("link", { name: "Compra de Imóvel" }).click();
    await noCaso(2);

    // 4. O topo do caso, sem as abas e sem o Resumo.
    assert.equal(await p.locator(".rsmAbas, .qAbas, a[href^='#resumo']").count(), 0);
    assert.equal(await p.getAttribute("#studioHeading .studioBack", "href"), "#casos");
    await alvo44("#studioActions > *, #studioActions summary");
    const fora = await p.locator("#studioActions > *").evaluateAll(els => els.filter(el => el.getBoundingClientRect().right > innerWidth).length);
    assert.equal(fora, 0, "Ações do Quadro dentro da tela");
    // No celular a Nova investigação sai do topo e o nome do caso ganha o lugar.
    assert.equal(await p.locator("#studioActions #add").isVisible(), width > 600);
    for (const largura of width === 768 ? [610, 768, 820, 1024, 1280, 1366] : [width]) {
        await p.setViewportSize({ width: largura, height: 844 });
        const nome = await p.locator("#studioHeading .studioTitle").evaluate(el => el.getBoundingClientRect().width);
        assert.ok(nome >= 60, `Nome do caso espremido no topo a ${largura} px: ${nome}`);
    }
    await p.setViewportSize({ width, height: celular ? 844 : 900 });
    // Nome longo do caso no cabeçalho para em duas linhas.
    assert.ok(await p.locator("#studioHeading .studioTitle").evaluate(el => {
        const antes = el.textContent;
        el.textContent = "Cobrança Marina Teles Andrade e Sócios da Comercial Lima";
        const linhas = el.getBoundingClientRect().height / parseFloat(getComputedStyle(el).lineHeight);
        el.textContent = antes;
        return linhas <= 2.1;
    }), "Título do Quadro passou de duas linhas");
    await print("quadro");
    // O endereço antigo do Resumo cai no caso.
    await ir("resumo/1");
    await noCaso(1);

    assert.deepEqual(erros, []);
    await p.close();
    console.log(width, tema, "Casos, Ficha, Pessoas e o topo do caso OK");
}

try {
    for (const width of larguras([390, 768, 1440])) for (const tema of temas(["light", "dark"])) await cenario(width, tema);
} finally {
    await browser.close();
}
