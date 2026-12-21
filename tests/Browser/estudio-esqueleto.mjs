import assert from "node:assert/strict";
import { readFileSync, writeFileSync } from "node:fs";
import { chromium } from "./Admin/playwright.mjs";
import { componentes, conferirCor } from "./estudio-componentes.mjs";
import { amostras } from "./estudio-amostras.mjs";
import { evidencias } from "../Frontend/support/caminhos.mjs";

const dados = amostras();
const pasta = evidencias("prints");
const origem = "http://localhost";
const base = "/app/investigacao/estudio";
const pagina = nome => componentes(readFileSync("resources/views/autenticado/" + nome + "/estudio.blade.php", "utf8"))
    .replace(/{{.*?}}/g, "test");
const html = pagina("investigacao");
const pessoa = { id: 3, nome: "Marina Prado", documento: "52998224725" };
const ficha = {
    p: pessoa, origens: [],
    dados: { situacao: "Regular", obito: "Sem registro de óbito", resumo: { idade: 42 }, historico: [] },
};
const nos = [
    { id: "raiz", rotulo: pessoa.nome, documento: pessoa.documento, tipo_pessoa: "PF", estado: "raiz" },
    { id: "local", rotulo: "Endereço", sub: "Rua Ipê, 10", tipo_informacao: "localizacao", logradouro: "Rua Ipê",
        numero: "10", complemento: "Apto 32", bairro: "Centro", cidade: "Campinas", uf: "SP", cep: "13000000" },
    { id: "tel", rotulo: "Telefone", sub: "(19) 99999-0123", tipo_informacao: "telefone" },
    { id: "email", rotulo: "E-mail", sub: "marina@example.org", tipo_informacao: "email" },
];
const perfil = {
    rede: { raiz: "raiz", nos, arestas: nos.slice(1).map(n => ({
        id: "e" + n.id, de: "raiz", para: n.id, fonte: "cadastro_quod", rotulo: n.rotulo, visto_em: "19/12/2026",
    })) },
    estado: {}, pessoas: { raiz: 3 }, revisao: 1, caso: 1,
    locais: [{ chave: "cnd_estadual", uf: "SP" }, { chave: "cnd_municipal", uf: "SP", municipio: "Campinas" }],
};
const respostas = {
    "/ficha/3": ficha, "/perfil/3": perfil, "/catalogo/3": [
        ...dados.catalogoFicha,
        { chave: "cnd_estadual", nome: "CND Estadual" }, { chave: "cnd_municipal", nome: "CND Municipal" },
    ],
    "/lista": { casos: [], pessoas: [] }, "/sincronizar": { mais: false },
};

const navegador = await chromium.launch({ executablePath: process.env.CHROMIUM_PATH });
const medicoes = [];
async function preparar(width, tema) {
    const height = width === 390 ? 844 : 900;
    const page = await navegador.newPage({ viewport: { width, height }, hasTouch: width === 390, reducedMotion: "reduce" });
    page.setDefaultTimeout(18000);
    await page.addInitScript(t => localStorage.setItem("od-estudio-tema", t), tema);
    const erros = [], bloqueios = new Map();
    page.on("pageerror", e => { erros.push(e.message); console.error(e.message); });
    function segurar(...caminhos) {
        const barreira = Promise.withResolvers();
        for (const caminho of caminhos) bloqueios.set(caminho, barreira.promise);
        return barreira.resolve;
    }
    await page.route("**/*", async route => {
        const req = route.request(), url = new URL(req.url()), { pathname } = url;
        if (url.origin !== origem) {
            erros.push("URL externa " + pathname);
            return route.abort();
        }
        if (/^\/(js|css|images|binary_files)\//.test(pathname)) {
            return route.fulfill({ path: "public" + pathname });
        }
        if (pathname === base) return route.fulfill({ contentType: "text/html", body: html });
        if (pathname === "/favicon.ico") return route.abort();
        const caminho = pathname.startsWith(base + "/") ? pathname.slice(base.length) : pathname;
        const resposta = respostas[caminho];
        if (!resposta) {
            erros.push(caminho);
            return route.abort();
        }
        await bloqueios.get(caminho);
        return route.fulfill({ json: resposta });
    });
    async function capturar(nome, seletor, carregada = false) {
        const bloco = page.locator(seletor).first();
        await bloco.waitFor();
        await page.evaluate(() => document.fonts.ready);
        if (!carregada) {
            assert.ok(await bloco.evaluate(el => !!el.closest('[aria-busy="true"]') || !!el.querySelector('[aria-busy="true"]')), nome);
            const barra = bloco.locator(".es-barra:visible, .es-caixa:visible").first();
            await barra.waitFor();
            assert.equal(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth), true, nome);
            await conferirCor(barra, "color-mix(in srgb, var(--edge) 85%, var(--icone))", "backgroundColor");
            assert.ok(await barra.evaluate(el => {
                const css = getComputedStyle(el);
                return css.animationName === "none" && el.getAttribute("aria-hidden") === "true"
                    && css.backgroundColor !== getComputedStyle(document.body).backgroundColor;
            }));
            const texto = await bloco.evaluate(el => {
                const copia = el.cloneNode(true);
                copia.querySelectorAll(".es-leitor, script, template").forEach(n => n.remove());
                return copia.textContent;
            });
            assert.doesNotMatch(texto, /Carregando|Buscando consultas/i);
        }
        const altura = (await bloco.boundingBox()).height;
        const arquivo = pasta + "/" + nome + "-" + width + "-" + tema + (carregada ? "-dados" : "-espera");
        await page.screenshot({ path: arquivo + ".png", animations: "disabled" });
        return altura;
    }
    function medir(nome, espera, final) {
        const salto = Math.abs(espera - final);
        const resultado = { nome, width, tema, espera, final, salto };
        console.log(JSON.stringify(resultado));
        medicoes.push(resultado);
        assert.ok(salto <= 2, JSON.stringify(resultado));
    }
    return { page, segurar, capturar, medir, erros };
}

async function testarFicha({ page, segurar, capturar, medir }) {
    const liberar = segurar("/ficha/3", "/perfil/3");
    const catalogo = segurar("/catalogo/3");
    await page.goto(origem + base + "#perfil/3");
    await page.locator('.es-abertura[data-esqueleto] .pfIndex button').first().waitFor({ state: "attached" });
    assert.equal(await page.locator(".pfIndex button").count(), 10);
    assert.equal(await page.locator(".vTabs button").count(), 4);
    const altura = async () => page.locator(".vHero").evaluate(el =>
        document.querySelector(".pfSection[data-kind=pin]").getBoundingClientRect().bottom - el.getBoundingClientRect().top);
    await capturar("ficha", "#pfV4");
    const inicio = await altura();
    liberar();
    await page.locator(".pfIdentity").waitFor();
    await capturar("ficha", "#pfV4", true);
    medir("ficha", inicio, await altura());
    const secoes = { oferta: ".pfRow[data-preset=cadastro_pf]", regioes: "#pfPlaces", catalogo: "#pfOptions" };
    await page.locator("#pfOptions").scrollIntoViewIfNeeded();
    await page.locator("#pfOptions[data-esqueleto]").waitFor();
    const antesCatalogo = {};
    for (const [nome, seletor] of Object.entries(secoes)) {
        await page.locator(seletor).evaluate(el => el.scrollIntoView({ block: "center" }));
        antesCatalogo[nome] = await capturar(nome, seletor);
    }
    const ofertas = () => page.locator(".offerLine").evaluateAll(lista =>
        lista.map(el => el.getBoundingClientRect().height));
    const alturas = await ofertas();
    catalogo();
    await page.locator('#pfOptions .pfTopic').first().waitFor();
    assert.deepEqual(await ofertas(), alturas);
    for (const [nome, seletor] of Object.entries(secoes)) {
        await page.locator(seletor).evaluate(el => el.scrollIntoView({ block: "center" }));
        medir(nome, antesCatalogo[nome], await capturar(nome, seletor, true));
    }
}

const testes = { ficha: testarFicha };
try {
    for (const width of [1440, 390]) for (const tema of ["light", "dark"]) {
        for (const executar of Object.values(testes)) {
            const contexto = await preparar(width, tema);
            try {
                await executar(contexto);
                assert.deepEqual(contexto.erros, []);
            } finally {
                await contexto.page.close();
            }
        }
    }
    writeFileSync(pasta + "/alturas.json", JSON.stringify(medicoes, null, 2));
} finally {
    await navegador.close();
}
