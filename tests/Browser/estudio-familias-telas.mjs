import assert from "node:assert/strict";
import { readFileSync } from "node:fs";
import { chromium } from "./Admin/playwright.mjs";
import { componentes, conferirCor } from "./estudio-componentes.mjs";
import { amostras } from "./estudio-amostras.mjs";

const dados = amostras();
const base = "/app/investigacao/estudio";
const html = componentes(readFileSync("resources/views/autenticado/investigacao/estudio.blade.php", "utf8"))
    .replace(/{{.*?}}/g, "test").replace('data-saldo="test"', 'data-saldo="150"');
const browser = await chromium.launch({ executablePath: process.env.CHROMIUM_PATH });
const prints = process.env.ESTUDIO_CAPTURAS;
const familias = {
    dividas: { titulo: "Dívidas e Protestos", simbolo: "wallet", cena: ".impressora", espera: ".fenda span" },
    certidoes: { titulo: "Certidões", simbolo: "certificate", cena: ".folhasCertidoes", espera: ".esperando .papelCertidao i" },
};

async function testar(width, tema, familia, variante) {
    const altura = width === 390 ? 844 : 900;
    const reduzido = !!variante;
    const p = await browser.newPage({
        viewport: { width, height: altura }, hasTouch: width === 390, reducedMotion: reduzido ? "reduce" : "no-preference",
    });
    const erros = [], chamadas = [];
    p.setDefaultTimeout(7500);
    p.on("pageerror", e => erros.push(e.message));
    const lote = dados.lotes[familia + variante], id = lote.final.consulta_lote_id;
    const { titulo, simbolo, cena, espera } = familias[familia];
    const fontes = lote.emCurso.rede.alvos[0].fontes.map(f => f.nome);
    // Retoma o mesmo registro que a pílula conserva ao recarregar a página.
    await p.addInitScript(info => {
        sessionStorage.setItem("estudio:lote:test:" + info.id, JSON.stringify({ ...info, inicio: Date.now() }));
    }, { id, titulo, simbolo, familia, fontes, pessoaId: dados.busca.pessoas[0].id });
    let liberar;
    const pronta = new Promise(resolve => { liberar = resolve; });
    let final = !!variante;
    await p.route("**/*", async route => {
        const req = route.request();
        const { pathname, searchParams } = new URL(req.url());
        const json = obj => route.fulfill({ json: obj });
        if (/^\/(js|css|images|binary_files)\//.test(pathname)) return route.fulfill({ path: "public" + pathname });
        if (pathname === base) return route.fulfill({ contentType: "text/html", body: html });
        if (pathname === "/favicon.ico") return route.abort();
        chamadas.push(pathname);
        if (pathname === base + "/lista") return json(searchParams.get("modo") === "recentes" ? dados.recentes : dados.lista);
        if (pathname === base + "/sincronizar") return json(dados.sincronizar);
        if (pathname === lote.pagina + "/status") {
            await pronta;
            return json(final ? lote.final : lote.emCurso);
        }
        if (pathname === base + "/consultas/lote/" + id) return json(final ? lote.resultado : lote.andamento);
        erros.push("Rota inesperada " + pathname);
        return route.abort();
    });
    const g = p.locator("dialog.gaveta[open]");
    const corpo = g.locator(".corpo");
    const resultado = g.locator(".resultadoFamilia");
    const aguardarEntrada = () => g.evaluate(d => Promise.allSettled(d.getAnimations({ subtree: true })
        .filter(a => Number.isFinite(a.effect.getTiming().iterations)).map(a => a.finished)));
    const conferir = async etapa => {
        await aguardarEntrada();
        const texto = await g.innerText();
        assert.doesNotMatch(texto, / — | · |undefined|null|NaN|\[object Object\]/iu);
        assert.ok(await g.evaluate(d => {
            const painel = d.querySelector(".corpo");
            return painel.scrollWidth <= painel.clientWidth + 1 && d.scrollWidth <= d.clientWidth + 1 &&
                d.getBoundingClientRect().bottom <= innerHeight + 1 &&
                [...painel.querySelectorAll("h3, h4, dd, b, button")].every(el => el.scrollWidth <= el.clientWidth + 1);
        }), texto);
        if (reduzido) {
            assert.deepEqual(await g.evaluate(d => d.getAnimations({ subtree: true }).map(a => a.animationName)), []);
        }
        if (prints && !variante.includes("Muitos")) {
            await p.evaluate(() => document.fonts.ready);
            await p.screenshot({ path: `${prints}/${familia}-${etapa}-${width}x${altura}-${tema}.png`, animations: "disabled" });
        }
    };
    try {
        await p.goto("http://localhost" + base + "#inicio", { waitUntil: "domcontentloaded" });
        await p.waitForSelector(".goals");
        if (tema === "escuro") await p.click("#theme");
        assert.equal(await p.locator("body.dark").count(), Number(tema === "escuro"));
        await p.locator(".pilulas .pil").click();
        if (!variante) {
            await g.locator(cena).waitFor();
            assert.equal(await g.locator(".carimbo, .negativa, .positiva").count(), 0);
            assert.ok(await g.locator(espera).first().evaluate(el => el.getAnimations().some(a => a.playState === "running")));
            liberar();
            if (familia === "certidoes") {
                await g.locator(".folhaConsulta.positiva").waitFor();
                assert.equal(await g.locator(".folhaConsulta").count(), 3);
                assert.equal(await g.locator(".carimbo").count(), 1);
                assert.equal(await g.locator(".pontosCertidoes .positiva").count(), 1);
                assert.equal(await g.locator(".alertaCertidao").count(), 1);
                assert.match(await g.locator(".alertaCertidao").innerText(), /Débito trabalhista/);
                assert.ok(await g.locator(".alertaCertidao").evaluate(el => el.getAnimations().some(a => a.animationName === "fonte-pulsa")));
                await conferirCor(g.locator(".carimbo"), "var(--alerta-fonte)");
            }
            if (familia === "dividas") {
                await g.locator(".itemCupom b").waitFor();
                assert.equal(await g.locator(".itemCupom").count(), 1);
                assert.match(await g.locator(".itemCupom").innerText(), /1\.647,06/);
                assert.equal(await g.locator(".totalCupom").count(), 0);
                assert.match(await g.locator(".contagemFontes").innerText(), /Fontes Respondidas\s*1 de 3[\s\S]*Tempo\s*\d+:\d\d/);
            }
            await conferir("consultando");
            await p.emulateMedia({ reducedMotion: "reduce" });
            assert.deepEqual(await g.evaluate(d => d.getAnimations({ subtree: true }).map(a => a.animationName)), []);
            await p.emulateMedia({ reducedMotion: "no-preference" });
            final = true;
            if (familia === "dividas") {
                await g.locator(".totalCupom").waitFor();
                assert.equal(await g.locator(".itemCupom").count(), 3);
                assert.match(await g.locator(".totalCupom").innerText(), /2\.492,86/);
                assert.match(await g.locator(".rolo").innerText(), /PGFN\s*Nada/);
            }
        } else liberar();
        await resultado.waitFor();
        if (!reduzido) await aguardarEntrada();
        if (variante === "Vazio") {
            assert.equal(await resultado.locator("h3").innerText(), "Nada encontrado");
            assert.equal(await resultado.locator(".semResultados .linhaFonte").count(), fontes.length);
            for (const linha of await resultado.locator(".semResultados .linhaFonte").all()) {
                assert.ok((await linha.locator("b").innerText()).trim());
                assert.equal(await linha.locator(".seloData").innerText(), "21/12/2026");
            }
        } else if (familia === "dividas") {
            assert.equal(await resultado.locator(".dividaAberta").count(), variante ? 15 : 3);
            assert.equal(await resultado.locator(".barraCredores span").count(), 3);
            assert.match(await resultado.locator(".semResultados").innerText(), /Dívida Ativa da União[\s\S]*Nada em aberto/);
            assert.match(await g.locator(".pe").innerText(), /Nova Consulta\s+Abrir na Ficha/);
            if (variante) {
                assert.equal(await resultado.locator(".valorDivida").count(), 14);
                assert.match(await resultado.innerText(), /apenas os valores informados/);
            } else {
                assert.match(await resultado.locator("h3").innerText(), /R\$\s*2\.492,86 em aberto/);
                assert.equal(await resultado.locator(".cabResultado .apoio").innerText(), "Em 3 credores");
                const fracao = await resultado.locator(".barraCredores").evaluate(barra => {
                    const larguras = [...barra.children].map(s => s.getBoundingClientRect().width);
                    return larguras[0] / larguras.reduce((a, b) => a + b, 0);
                });
                assert.ok(Math.abs(fracao - 1234.56 / 2492.86) < 0.002);
                assert.match(await resultado.locator(".dividaAberta").first().innerText(), /20\/08\/2025[\s\S]*Campinas/);
                assert.doesNotMatch(await resultado.innerText(), /Cartórios [Ll]idos/);
            }
        } else if (familia === "certidoes") {
            const muitas = variante === "Muitos";
            assert.match(await resultado.locator("h3").innerText(), muitas ? /10 negativas e 1 positiva/ : /2 negativas e 1 positiva/);
            assert.equal(await resultado.locator(".folhaConsulta").count(), muitas ? 12 : 3);
            assert.equal(await resultado.locator(".listaCertidoes .linhaFonte").count(), muitas ? 11 : 2);
            assert.equal(await resultado.locator(".listaCertidoes .indeterminada").count(), Number(muitas));
            assert.equal(await resultado.locator(".cartaoResultado").first().getAttribute("class"), "cartaoResultado certidaoPositiva");
            assert.match(await resultado.locator(".certidaoPositiva").innerText(), /Débito trabalhista[\s\S]*0000421-31.2025.5.15.0001[\s\S]*2.450,90/);
            assert.equal(await resultado.locator(".abrirPDF").count(), 3);
            for (const a of await resultado.locator(".abrirPDF").all()) {
                assert.match(await a.getAttribute("href"), /^\/app\/consulta\/resultado\/\d+\/comprovante\/\w+\?preview=1$/);
            }
            await resultado.locator(".certidaoPositiva .marcaFonte img").waitFor();
            assert.match(await resultado.innerText(), /Validade 19\/03\/2027/);
            assert.equal(await g.locator(".pe").innerText(), "Abrir na Ficha");
        }
        await conferir(variante === "Vazio" ? "vazio" : "resultado");
        if (variante === "Muitos") {
            await corpo.locator(".resultadoCompleto").scrollIntoViewIfNeeded();
            assert.ok(await corpo.evaluate(d => d.scrollTop > 0));
        }
        if (!variante && familia === "certidoes") {
            const pdf = resultado.locator(".abrirPDF").first();
            await pdf.hover();
            await pdf.focus();
            await conferirCor(pdf, "var(--link, var(--blue))");
        }
        assert.ok(!chamadas.some(path => path.endsWith("/executar")));
        assert.deepEqual(erros, []);
        console.log(familia, variante || "consultando e resultado", width, tema, "OK");
    } catch (e) {
        console.error(familia, variante, width, tema, erros, chamadas.slice(-8), await g.evaluateAll(ds =>
            ds.flatMap(d => [d, ...d.querySelectorAll(".corpo, h3, h4, dd, b, button")].map(e => [e.className, e.clientWidth, e.scrollWidth, e.getBoundingClientRect().bottom]))));
        if (prints) await p.screenshot({ path: prints + "/falha.png" });
        throw e;
    } finally {
        liberar();
        await p.close();
    }
}

try {
    for (const familia of process.argv.length > 2 ? process.argv.slice(2) : Object.keys(familias))
        for (const width of [1440, 390])
            for (const tema of ["claro", "escuro"])
                for (const variante of ["", "Vazio", "Muitos"]) await testar(width, tema, familia, variante);
} finally {
    await browser.close();
}
