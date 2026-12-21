import assert from "node:assert/strict";
import { readFileSync } from "node:fs";
import { chromium } from "./Admin/playwright.mjs";
import { componentes } from "./estudio-componentes.mjs";
import { amostras } from "./estudio-amostras.mjs";

const base = "/app/investigacao/estudio";
const html = componentes(readFileSync("resources/views/autenticado/investigacao/estudio.blade.php", "utf8"))
    .replace(/{{.*?}}/g, "test").replace('data-saldo="test"', 'data-saldo="150"');
const dados = amostras();
const pf = dados.busca.pessoas[0];
const mae = { id: 202, nome: "Helena Teles", documento: "12345678909" };
const prints = process.env.ESTUDIO_CAPTURAS;

function quadro() {
    const raiz = { id: "alvo", rotulo: pf.nome, documento: pf.documento, tipo_pessoa: "PF", estado: "raiz" };
    const nos = [raiz], arestas = [];
    function incluir(n, vinculo, rotulo, extra) {
        nos.push(n);
        arestas.push({ id: "e_" + n.id, de: raiz.id, para: n.id, fonte: "investigativa_cpf", rotulo, vinculo, ...extra });
    }
    for (let i = 1; i <= 17; i++) {
        incluir({ id: "end" + i, rotulo: "Endereço", tipo_informacao: "localizacao", estado: "informacao",
            sub: "Rua das Flores, " + i + " · Campinas/SP", logradouro: "Rua das Flores", numero: String(i) },
        "endereco", "Endereço", { fonte: "cadastro_quod", visto_em: String(i + 2).padStart(2, "0") + "/12/2026" });
    }
    // Fonte repetida para o mesmo nó, com data anterior.
    arestas.push({ ...arestas.at(-1), id: "antiga", fonte: "investigativa_cpf", visto_em: "20/11/2025" });
    for (let i = 1; i <= 7; i++) {
        incluir({ id: "tel" + i, rotulo: "Telefone", tipo_informacao: "telefone", estado: "informacao",
            sub: "(11) 90000-000" + i }, "telefone", "Telefone", { visto_em: i === 7 ? "17/12/2026" : null });
    }
    incluir({ id: "mae", rotulo: mae.nome, documento: mae.documento, tipo_pessoa: "PF" }, "mae_informada", "Mãe");
    arestas.push({ id: "comum", de: "mae", para: "tel7", fonte: "cadastro_quod", rotulo: "Telefone", visto_em: "12/11/2026" });
    for (const [id, rotulo, medida] of [["atlas", "Atlas Comércio LTDA", "60%"], ["sol", "Sol LTDA", "30%"]])
        incluir({ id, rotulo, estado: "bem", bem: { tipo: "empresa", medida } }, "socio", "Presidente");
    for (const [municipio, matricula] of [["Campinas", "45.210"], ["Itatiba", "11.102"]]) {
        const cartorio = "1º RI de " + municipio;
        incluir({ id: municipio, rotulo: "Matrícula " + matricula, sub: cartorio, estado: "bem",
            bem: { tipo: "imovel_matriculado", municipio, detalhes: { cartorio, matricula } } },
        "imovel", "Proprietário", { fonte: "pesquisa_previa_bens" });
    }
    return {
        id: 1, nome: pf.nome, rede: { raiz: raiz.id, nos, arestas }, pessoas: { alvo: pf.id, mae: mae.id },
        pistas: [{ meio: "tel7", pessoas: ["alvo", "mae"], outros_casos: [] }], historico: [], layout: {}, revisao: 0,
    };
}

async function cenario(browser, width, tema) {
    const height = width === 390 ? 844 : 900;
    const page = await browser.newPage({ viewport: { width, height }, hasTouch: width === 390 });
    page.setDefaultTimeout(7000);
    const caso = quadro(), erros = [], gravacoes = [];
    page.on("pageerror", e => erros.push(e.message));
    await page.route("**/*", async route => {
        const req = route.request(), { hostname, pathname } = new URL(req.url());
        const json = obj => route.fulfill({ json: obj });
        if (hostname !== "localhost") {
            erros.push("Acesso externo " + hostname);
            return route.abort();
        }
        if (pathname === base) return route.fulfill({ contentType: "text/html", body: html });
        if (/^\/(js|css|images|binary_files)\//.test(pathname)) return route.fulfill({ path: "public" + pathname });
        if (pathname === "/favicon.ico") return route.abort();
        if (pathname === base + "/caso/1") {
            if (req.method() === "PUT") {
                const body = req.postDataJSON();
                gravacoes.push(body);
                if (body.revisao !== caso.revisao) return route.fulfill({ status: 409, json: {} });
                caso.layout = body.layout;
                return json({ revisao: ++caso.revisao });
            }
            return json(caso);
        }
        for (const p of [pf, mae]) {
            if (pathname === base + "/ficha/" + p.id) return json({
                p, dados: { historico: [], situacao: "regular", obito: "Sem registro de óbito" }, origens: [],
            });
            if (pathname === base + "/catalogo/" + p.id) return json([]);
        }
        erros.push("Rota inesperada " + req.method() + " " + pathname);
        return route.abort();
    });
    const shot = async nome => {
        if (!prints) return;
        await page.mouse.move(width - 2, 2);
        await page.evaluate(() => document.fonts.ready);
        await page.screenshot({ path: `${prints}/${width}-${tema}-${nome}.png` });
    };
    const salvo = () => page.waitForResponse(r => r.url().endsWith("/caso/1") && r.request().method() === "PUT");
    try {
        await page.goto("http://localhost" + base + "#caso/1");
        const end = page.locator('[data-topic="enderecos"]');
        await end.waitFor();
        if (tema === "escuro") await page.click("#theme");
        await shot("quadro");
        assert.equal(await end.count(), 1);
        assert.equal(await end.locator(".qCount").textContent(), "17");
        assert.match(await end.innerText(), /Rua das Flores, 17/);
        assert.match(await end.innerText(), /Mais 16, do Novo ao Antigo/);
        assert.match(await page.innerText('[data-topic="familia"]'), /Mãe/);
        assert.match(await page.innerText('[data-topic="empresas"]'), /Presidente[\s\S]*60%/);
        assert.match(await page.innerText('[data-topic="imoveis"]'), /1º RI de Campinas[\s\S]*45.210[\s\S]*Mais 1, em Itatiba/);
        assert.equal(await page.locator(".qHint").textContent(), "1 Pista: Telefone em Comum");
        if (width > 760) {
            const rect = await end.boundingBox();
            const saved = salvo();
            await page.mouse.move(rect.x + 28, rect.y + 27);
            await page.mouse.down();
            await page.mouse.move(rect.x + 74, rect.y + 53, { steps: 6 });
            await page.mouse.up();
            await saved;
            const pos = gravacoes.at(-1).layout.posicoes["alvo:enderecos"];
            assert.ok(pos.x > 0 && pos.y > 0);
            await page.reload();
            assert.equal(await end.evaluate(el => el.style.transform), `translate(${pos.x}px, ${pos.y}px)`);
        }
        const edge = caso.rede.arestas.find(e => e.para === "mae");
        edge.vinculo = "parente_possivel";
        await page.reload();
        assert.doesNotMatch(await page.innerText('[data-topic="familia"]'), /Mãe/);
        caso.rede.arestas = caso.rede.arestas.filter(e => e !== edge);
        await page.reload();
        await end.waitFor();
        assert.equal(await page.locator('[data-topic="familia"]').count(), 0);
        assert.equal(await page.locator(".qHint").count(), 1);
        assert.deepEqual(erros, []);
        console.log(`Quadro ${width} ${tema} OK`);
    } catch (error) {
        console.error(erros, (await page.innerText("#content")).slice(0, 600));
        throw error;
    } finally {
        await page.close();
    }
}

const browser = await chromium.launch({ executablePath: process.env.CHROMIUM_PATH });
try {
    for (const width of [1440])
        for (const tema of ["claro", "escuro"]) await cenario(browser, width, tema);
} finally {
    await browser.close();
}
