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
const leituras = "/app/matricula/leituras";
const mat = dados.imoveis.matricula;
const pdf = mat.resultado.matricula.pdf;
const miniatura = `<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 104 140">
    <rect width="104" height="140" fill="#fffcf4"/>
    <text x="9" y="16" font-size="8" font-weight="bold" font-family="monospace">MATRÍCULA 45.210</text>
    ${Array.from({ length: 11 }, (_, i) => `<rect x="9" y="${24 + i * 9}" width="${i === 10 ? 57 : 86}" height="4"
        rx="2" fill="${["#d5d0c1", "#d5d0c1", "#a3bdf6", "#a3bdf6", "#d5d0c1", "#e4aba0", "#e4aba0"][i] || "#d5d0c1"}"/>`).join("")}
</svg>`;

async function testar({ width, tema, reduzir }, lote, info, executar) {
    const height = width === 390 ? 844 : 900;
    const p = await browser.newPage({
        viewport: { width, height }, hasTouch: width === 390, reducedMotion: reduzir ? "reduce" : "no-preference",
    });
    p.setDefaultTimeout(9000);
    const erros = [];
    p.on("pageerror", e => erros.push(e.message));
    const id = lote.final.consulta_lote_id;
    const mock = { status: lote.final, detalhe: lote.resultado, pedidos: [], leituras: 0 };
    if (info) await p.addInitScript(l => sessionStorage.setItem("estudio:lote:test:" + l.id,
        JSON.stringify({ ...l, inicio: Date.now() - 5000 })), {
        ...info, id, pessoaId, fixa: true, fontes: lote.final.rede.alvos[0].fontes.map(f => f.nome),
    });
    await p.route("**/*", async route => {
        const req = route.request();
        const { pathname, searchParams } = new URL(req.url());
        const json = (obj, status = 200) => route.fulfill({ json: obj, status });
        if (/^\/(js|css|images|binary_files)\//.test(pathname)) return route.fulfill({ path: "public" + pathname });
        if (pathname === base) return route.fulfill({ contentType: "text/html", body: html });
        if (pathname === "/favicon.ico") return route.abort();
        if (pathname === base + "/lista") return json(searchParams.get("modo") === "recentes" ? dados.recentes : dados.lista);
        if (pathname === base + "/sincronizar") return json(dados.sincronizar);
        if (pathname === base + "/consultas/fichas") return json({ pessoas: [], paginas: 1 });
        if (pathname === base + "/consultas" && searchParams.get("modo") === "lista") return json({ itens: [] });
        if (req.method() === "GET" && pathname === lote.pagina + "/status") return json(mock.status);
        if (req.method() === "GET" && pathname === base + "/consultas/lote/" + id) return json(mock.detalhe);
        if (req.method() === "GET" && pathname === pdf && searchParams.get("miniatura") === "1")
            return route.fulfill({ contentType: "image/svg+xml", body: miniatura });
        if (pathname === leituras && req.method() === "POST") {
            mock.pedidos.push(req.postDataJSON());
            if (mock.semSaldo) return json({ success: false, message: "Saldo insuficiente para a leitura." }, 402);
            return json(mat.pedido);
        }
        if (pathname === leituras + "/" + mat.pedido.leitura.id && req.method() === "GET") {
            mock.leituras++;
            return json(mock.pronta ? mat.pronta : mat.pedido);
        }
        erros.push(req.method() + " " + pathname);
        return route.abort();
    });
    const g = p.locator("dialog.gaveta[open]");
    const pilula = p.locator(".pilulas .pil");
    async function conferir(nome) {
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
                [...d.querySelectorAll("h3, h4, b, button, dd")].every(el => el.scrollWidth <= el.clientWidth + 1);
        }), texto);
        if (reduzir) assert.deepEqual(await g.evaluate(d => d.getAnimations({ subtree: true }).map(a => a.animationName)), []);
        if (prints && nome && !reduzir) {
            // Congela apenas a ilustração durante o print, com as três marcações já visíveis.
            await g.evaluate(d => d.getAnimations({ subtree: true })
                .filter(a => /Matricula$/.test(a.animationName)).forEach(a => { a.pause(); a.currentTime = 3850; }));
            await p.screenshot({ path: `${prints}/${nome}-${width}x${height}-${tema}.png` });
        }
    }
    try {
        await p.goto("http://localhost" + base + "#inicio", { waitUntil: "domcontentloaded" });
        await p.waitForSelector(".goals");
        if (tema === "escuro") await p.click("#theme");
        assert.equal(await p.locator("body.dark").count(), Number(tema === "escuro"));
        await executar({ p, g, pilula, conferir, mock });
        assert.deepEqual(erros, []);
        assert.doesNotMatch(await p.evaluate(() => JSON.stringify(Object.entries(sessionStorage)
            .filter(([k]) => k.startsWith("estudio:lote:")))), /Marina|52998224725|45210|onus|donos/);
    } catch (erro) {
        console.error(width, tema, erros, await g.allInnerTexts());
        throw erro;
    } finally {
        await p.close();
    }
}

const tituloMatricula = { titulo: "Matrícula de Imóvel", simbolo: "home" };
async function testarMatricula(opcoes) {
    await testar(opcoes, dados.lotes.matricula, tituloMatricula, async ({ g, pilula, conferir, mock }) => {
        await pilula.click();
        await g.getByText("Matrícula Chegou").waitFor();
        await g.getByText("1º RI de Campinas, 21/12/2026").waitFor();
        await g.locator(".miniaturaMatricula img").waitFor();
        const preco = dados.lotes.matricula.resultado.matricula.preco.toLocaleString("pt-BR", { style: "currency", currency: "BRL" });
        const pedir = g.getByRole("button", { name: "Ler a Matrícula, " + preco });
        await pedir.waitFor();
        assert.equal(await g.getByText("Área", { exact: true }).count(), 0);
        assert.equal(await g.getByText("Baixar PDF").getAttribute("href"), pdf);
        assert.equal(await g.getByText("Abrir na Ficha").getAttribute("href"), "#perfil/" + pessoaId);
        await conferir("matricula-chegou");
        await pedir.click();
        await g.getByText("Cancelar").click();
        await pedir.click();
        await conferir("matricula-confirmar");
        assert.equal(mock.pedidos.length, 0);
        mock.semSaldo = opcoes.reduzir;
        const confirmar = g.locator("[data-confirmar]");
        if (mock.semSaldo) {
            await confirmar.click();
            await g.getByText("Saldo insuficiente para a leitura.").waitFor();
            assert.equal(mock.pedidos.length, 1);
            assert.equal(mock.leituras, 0);
            return;
        }
        await confirmar.evaluate(b => { b.click(); b.click(); });
        await g.getByText("Lendo a Matrícula").waitFor();
        assert.deepEqual(mock.pedidos, [{ consulta_resultado_id: mat.resultado.matricula.resultado_id }]);
        assert.equal(await g.locator(".etapas [aria-current]").innerText(), "Consultando");
        assert.ok(await g.locator(".cenaLeitura").evaluate(d => d.getAnimations({ subtree: true }).length >= 6));
        await conferir("matricula-lendo");
        mock.detalhe = mat.resultado;
        mock.pronta = true;
        await g.getByText("Hipoteca em Aberto").waitFor();
        assert.ok(mock.leituras > 0);
        assert.equal(mock.pedidos.length, 1);
        assert.equal(await g.locator(".etapas [aria-current]").innerText(), "Resultado");
        assert.equal(await g.locator(".donosMatricula h4").innerText(), "Donas");
        assert.deepEqual(await g.locator(".donosMatricula b").allInnerTexts(), ["Marina Teles Andrade", "Helena Teles"]);
        assert.deepEqual(await g.locator(".fracaoMatricula").allInnerTexts(), ["50%", "50%"]);
        const texto = await g.innerText();
        for (const s of ["R-3", "180.000,00", "12/06/2021", "72 m²", "Campinas/SP"]) assert.ok(texto.includes(s));
        assert.doesNotMatch(texto, /Penhora|R-1|Confirmar Leitura/);
        assert.equal(await g.getByText("Ler a Matrícula Explicada").getAttribute("href"), leituras + "/" + mat.pronta.leitura.id);
        await conferir("matricula-resultado");
    });
}

async function existente(detalhe) {
    await testar({ width: 390, tema: "escuro", reduzir: true }, { ...dados.lotes.matricula, resultado: detalhe },
        tituloMatricula, async ({ g, pilula, conferir, mock }) => {
            await pilula.click();
            if (detalhe === mat.andamento) {
                await g.getByText("Lendo a Matrícula").waitFor();
                await conferir();
                mock.detalhe = mat.semOnus;
                mock.pronta = true;
            }
            if (detalhe === mat.ilegivel) {
                await g.getByText(/O valor voltou para o saldo/).waitFor();
                await g.locator(".pedirLeitura").waitFor();
            } else {
                await g.getByText("Ler a Matrícula Explicada").waitFor();
                assert.equal(await g.locator(".pedirLeitura").count(), 0);
            }
            assert.equal(await g.locator(".onusMatricula").count(), detalhe === mat.resultado ? 1 : 0);
            await conferir();
            assert.equal(mock.pedidos.length, 0);
        });
}

try {
    for (const width of [1440, 390]) for (const tema of ["claro", "escuro"]) {
        await testarMatricula({ width, tema });
        console.log("Matrícula", width, tema, "OK");
    }
    await testarMatricula({ width: 390, tema: "claro", reduzir: true });
    for (const detalhe of [mat.resultado, mat.semOnus, mat.andamento, mat.ilegivel]) await existente(detalhe);
    console.log("Leitura existente, sem ônus, em curso, estorno e saldo insuficiente OK");
} finally {
    await browser.close();
}
