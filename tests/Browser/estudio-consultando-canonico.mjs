import assert from "node:assert/strict";
import { readFileSync } from "node:fs";
import { chromium } from "./Admin/playwright.mjs";
import { amostras } from "./estudio-amostras.mjs";
import { componentes } from "./estudio-componentes.mjs";

const dados = amostras();
const base = "/app/investigacao/estudio";
const html = componentes(readFileSync("resources/views/autenticado/investigacao/estudio.blade.php", "utf8"))
    .replace(/{{.*?}}/g, "test").replace('data-saldo="test"', 'data-saldo="150"');
const browser = await chromium.launch({ executablePath: process.env.CHROMIUM_PATH });
const prints = process.env.EVIDENCIAS_DIR;
const pessoaId = dados.busca.pessoas[0].id;
const esperas = ["localizar", "processos", "certidoes", "dividas", "bens", "vinculos", "credito", "rural"];

// As redes são cópias das amostras do presenter, com a família de cada fonte.
// Cada teste altera só o que o caso pede: fontes, estados e número de alvos.
function rede(status, { familia, chave, duas = false, estado } = {}) {
    const copia = structuredClone(status);
    const [alvo] = copia.rede.alvos;
    alvo.fontes = alvo.fontes.filter(f => (!familia || f.familia === familia) && (!chave || f.chave === chave));
    assert.ok(alvo.fontes.length, "a amostra precisa ter fonte da família " + (familia || chave));
    if (estado) for (const f of alvo.fontes) f.estado = estado;
    if (duas) {
        copia.rede.alvos.push({ ...structuredClone(alvo), id: "resultado:999", resultado_id: 999,
            nome: "Pedro Lima", documento: "111.444.777-35" });
        copia.rede.total_alvos = 2;
    }
    return copia;
}

// Um lote como o catálogo o deixa: sem família e sem ficha quando há duas pessoas.
function lote(amostra, status, info) {
    const { consulta_lote_id: id } = amostra.final;
    const fontes = status.rede.alvos[0].fontes.map(f => f.nome);
    return { amostra, status, info: { id, fontes, fixa: true, ...info }, leituras: 0, detalhes: 0 };
}

async function testar({ width, tema, reduzir = false }, lotes, executar) {
    const height = width === 390 ? 844 : 900;
    const p = await browser.newPage({
        viewport: { width, height }, hasTouch: width === 390, reducedMotion: reduzir ? "reduce" : "no-preference",
    });
    p.setDefaultTimeout(8000);
    const erros = [];
    p.on("pageerror", e => erros.push(e.message));
    await p.addInitScript(lista => {
        if (sessionStorage.getItem("estudio:canonico")) return;
        sessionStorage.setItem("estudio:canonico", "1");
        lista.forEach((info, i) => sessionStorage.setItem("estudio:lote:test:" + info.id,
            JSON.stringify({ ...info, inicio: Date.now() - 5000 + i })));
    }, lotes.map(l => l.info));
    await p.route("**/*", async route => {
        const req = route.request();
        const { pathname, searchParams } = new URL(req.url());
        const json = obj => route.fulfill({ json: obj });
        if (/^\/(js|css|images|binary_files)\//.test(pathname)) return route.fulfill({ path: "public" + pathname });
        if (pathname === base) return route.fulfill({ contentType: "text/html", body: html });
        if (pathname === "/favicon.ico") return route.abort();
        if (pathname === base + "/inicio") return json({ casos: [], voltar: [], mudancas: [], atalhos: {} });
        if (pathname === base + "/lista") return json(dados.lista);
        if (pathname === base + "/sincronizar") return json(dados.sincronizar);
        if (pathname === base + "/consultas/fichas") return json({ pessoas: [], paginas: 1 });
        if (pathname === base + "/consultas" && searchParams.get("modo") === "lista") return json({ itens: [] });
        for (const l of lotes) {
            if (req.method() === "GET" && pathname === l.amostra.pagina + "/status") {
                l.leituras++;
                return json(l.status);
            }
            if (req.method() === "GET" && pathname === base + "/consultas/lote/" + l.info.id) {
                l.detalhes++;
                return json(l.amostra.andamento);
            }
        }
        erros.push(req.method() + " " + pathname);
        return route.abort();
    });
    const g = p.locator("dialog.gaveta[open]");
    const pilula = p.locator(".pilulas .pil");
    const tela = nome => g.locator('.passo[data-tela="' + nome + '"]');
    // Duas leituras de status depois do momento atual: a tela recebeu a rede nova.
    const leituras = async (l, n = 2) => {
        const alvo = l.leituras + n, limite = Date.now() + 10000;
        while (l.leituras < alvo) {
            assert.ok(Date.now() < limite, "O status parou de ser lido");
            await p.waitForTimeout(100);
        }
    };
    const conferir = async nome => {
        await p.mouse.move(0, 0);
        await p.evaluate(() => document.fonts.ready);
        await g.evaluate(d => Promise.allSettled(d.getAnimations({ subtree: true })
            .filter(a => Number.isFinite(a.effect.getTiming().iterations)).map(a => a.finished)));
        const texto = await g.innerText();
        assert.doesNotMatch(texto, / — | · |undefined|null|NaN|\[object Object\]/iu);
        assert.ok(await g.evaluate(d => {
            const painel = d.querySelector(".corpo");
            return d.scrollWidth <= d.clientWidth + 1 && painel.scrollWidth <= painel.clientWidth + 1 &&
                d.getBoundingClientRect().bottom <= innerHeight + 1 &&
                [...d.querySelectorAll("h3, button")].every(el => el.scrollWidth <= el.clientWidth + 1);
        }), texto);
        if (reduzir) assert.deepEqual(await g.evaluate(d => d.getAnimations({ subtree: true })
            .filter(a => a.playState === "running").map(a => a.animationName)), []);
        if (prints && nome) await p.screenshot({ path: `${prints}/${nome}-${width}x${height}-${tema}.png`, animations: "disabled" });
    };
    try {
        await p.goto("http://localhost" + base + "#inicio", { waitUntil: "domcontentloaded" });
        await p.waitForSelector(".goals");
        if (tema === "escuro") await p.click("#theme");
        assert.equal(await p.locator("body.dark").count(), Number(tema === "escuro"));
        await executar({ p, g, pilula, tela, leituras, conferir });
        assert.deepEqual(erros, []);
        assert.doesNotMatch(await p.evaluate(() => JSON.stringify(Object.entries(sessionStorage)
            .filter(([k]) => k.startsWith("estudio:lote:")))), /Marina|Pedro|52998224725|veredito|quantidade/);
    } catch (erro) {
        console.error(width, tema, erros, await g.allInnerTexts().catch(() => []));
        throw erro;
    } finally {
        await p.close();
    }
}

// O catálogo com duas pessoas não manda família nem ficha. A rede diz que é Bens.
async function testarVariasPessoas(opcoes) {
    const bens = dados.lotes.bens;
    const l = lote(bens, rede(bens.emCurso, { familia: "bens", duas: true }), { titulo: "Consultas", simbolo: "busca" });
    await testar(opcoes, [l], async ({ g, pilula, tela, leituras, conferir }) => {
        await pilula.click();
        await tela("processando:bens").waitFor();
        assert.equal(await g.locator(".kick").innerText(), "Para 2 fichas");
        await leituras(l);
        await conferir("bens-duas-pessoas");
        l.status = rede(bens.emCurso, { familia: "bens", duas: true, estado: "recebida" });
        await leituras(l);
        assert.equal(await tela("processando:bens").count(), 1);
        assert.equal(l.detalhes, 0, "duas pessoas: a cena anda só com a rede");
    });
}

// O atalho da ficha manda família processos para um tribunal só.
async function testarTribunal(opcoes, { comFamilia = true } = {}) {
    const um = dados.lotes.avulsos;
    const info = comFamilia ? { titulo: "Estadual", simbolo: "processo", familia: "processos", pessoaId }
        : { titulo: "Processos", simbolo: "processo" };
    const l = lote(um, rede(um.emCurso), info);
    const [fonte] = l.status.rede.alvos[0].fontes;
    await testar(opcoes, [l], async ({ p, g, pilula, tela, leituras, conferir }) => {
        await pilula.click();
        const cena = tela("processando:processos");
        await cena.waitFor();
        const nome = await p.evaluate(n => tituloEstudio(n), fonte.nome);
        assert.equal(await cena.locator("h3").first().innerText(), nome);
        assert.notEqual(nome, "Busca Nacional");
        await leituras(l);
        assert.equal(l.detalhes, 0, "sem fonte recebida não há leitura de detalhe");
        l.status = rede(um.emCurso, { estado: "recebida" });
        if (comFamilia) {
            await cena.locator(".feitas").waitFor();
            assert.equal(l.detalhes, 1);
            await leituras(l);
            assert.equal(l.detalhes, 1, "uma leitura por fonte recebida");
        } else await leituras(l);
        await conferir(comFamilia && "processos-um-tribunal");
    });
}

// A ficha manda "avulsa" no óbito. A fonte não tem família: lista simples.
async function testarObito(opcoes) {
    const credito = dados.lotes.credito;
    const l = lote(credito, rede(credito.emCurso, { chave: "obito" }),
        { titulo: "Consulta de Óbito", simbolo: "doc", familia: "avulsa", pessoaId });
    await testar(opcoes, [l], async ({ pilula, tela, leituras, conferir }) => {
        await pilula.click();
        await leituras(l);
        await tela("simples").waitFor();
        assert.equal(l.detalhes, 0);
        await conferir();
    });
}

// O primeiro status pode chegar só com a trilha. A cena da família entra
// quando a rede chega, e a recarga da página conserva a família.
async function testarSemRede(opcoes) {
    const bens = dados.lotes.bens;
    const comRede = rede(bens.emCurso, { familia: "bens", duas: true });
    const [fonte] = comRede.rede.alvos[0].fontes;
    const semRede = { ...structuredClone(bens.emCurso), rede: undefined,
        trilha_etapas: [{ chave: fonte.chave, nome: fonte.nome, status: "processando" }] };
    const l = lote(bens, comRede, { titulo: "Consultas", simbolo: "busca" });
    l.status = semRede;
    await testar(opcoes, [l], async ({ p, g, pilula, tela, leituras, conferir }) => {
        await pilula.click();
        await leituras(l, 1);
        await tela("simples").waitFor();
        l.status = comRede;
        const cena = tela("processando:bens");
        await cena.waitFor();
        assert.equal(await tela("simples").count(), 0);
        assert.equal(await cena.evaluate(el => getComputedStyle(el).animationName),
            opcoes.reduzir ? "none" : "gaveta-surge");
        await conferir();
        const salvo = await p.evaluate(id => JSON.parse(sessionStorage.getItem("estudio:lote:test:" + id)), l.info.id);
        assert.equal(salvo.familiaTela, "bens");
        l.status = semRede;
        await p.reload({ waitUntil: "domcontentloaded" });
        await p.waitForSelector(".goals");
        await pilula.click();
        await tela("processando:bens").waitFor();
        await leituras(l);
        assert.equal(await tela("processando:bens").count(), 1);
        assert.equal(l.detalhes, 0);
    });
}

// Cada cena de espera monta e recebe a rede sem o detalhe do lote.
async function testarSemDetalhe(opcoes) {
    for (const familia of esperas) {
        const amostra = dados.lotes[familia];
        const l = lote(amostra, rede(amostra.emCurso, { familia, duas: true }), { titulo: "Consultas", simbolo: "busca" });
        await testar(opcoes, [l], async ({ pilula, tela, leituras, conferir }) => {
            await pilula.click();
            await tela("processando:" + familia).waitFor();
            await leituras(l);
            l.status = rede(amostra.emCurso, { familia, duas: true, estado: "recebida" });
            await leituras(l);
            assert.equal(await tela("processando:" + familia).count(), 1, familia);
            assert.equal(l.detalhes, 0, familia);
            await conferir();
        });
    }
}

try {
    for (const width of [1440, 390]) for (const tema of ["claro", "escuro"]) {
        const opcoes = { width, tema };
        await testarVariasPessoas(opcoes);
        await testarTribunal(opcoes);
        console.log(width, tema, "OK");
    }
    await testarTribunal({ width: 1440, tema: "claro" }, { comFamilia: false });
    await testarObito({ width: 390, tema: "claro" });
    await testarSemRede({ width: 1440, tema: "claro" });
    await testarSemRede({ width: 390, tema: "escuro", reduzir: true });
    await testarVariasPessoas({ width: 390, tema: "escuro", reduzir: true });
    console.log("Óbito, status sem rede e movimento reduzido OK");
    await testarSemDetalhe({ width: 390, tema: "claro" });
    console.log("8 cenas sem detalhe OK");
} finally {
    await browser.close();
}
