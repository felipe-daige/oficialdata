import assert from "node:assert/strict";
import { readFileSync } from "node:fs";
import { chromium } from "./Admin/playwright.mjs";
import { amostras } from "./estudio-amostras.mjs";
import { componentes, conferirCor } from "./estudio-componentes.mjs";

const dados = amostras();
const base = "/app/investigacao/estudio";
const html = componentes(readFileSync("resources/views/autenticado/investigacao/estudio.blade.php", "utf8"))
    .replace(/{{.*?}}/g, "test").replace('data-saldo="test"', 'data-saldo="150"');
const browser = await chromium.launch({ executablePath: process.env.CHROMIUM_PATH });
const prints = process.env.EVIDENCIAS_DIR;
const pessoaId = dados.busca.pessoas[0].id;

// O Estúdio lê /status periodicamente. As respostas e o detalhe vêm dos
// controllers, inclusive o lote finalizado com uma pendência ainda em aberto.
function consulta(amostra, titulo, simbolo, familia) {
    const { consulta_lote_id: id, rede } = amostra.final;
    const fontes = rede.alvos[0].fontes.map(f => f.nome);
    const info = { id, titulo, simbolo, familia, fontes, pessoaId, fixa: true };
    return { amostra, info, status: amostra.emCurso, leituras: 0, detalhes: 0 };
}

async function testar({ width, tema, reduzir = false }, lotes, executar) {
    const height = width === 390 ? 844 : 900;
    const p = await browser.newPage({
        viewport: { width, height }, hasTouch: width === 390, reducedMotion: reduzir ? "reduce" : "no-preference",
    });
    p.setDefaultTimeout(8000);
    const erros = [];
    if (lotes.some(l => l.amostra.espera)) await p.clock.install({ time: new Date("2026-12-21T14:30:00Z") });
    p.on("pageerror", e => erros.push(e.message));
    await p.addInitScript(lista => {
        for (const info of lista) sessionStorage.setItem("estudio:lote:test:" + info.id,
            JSON.stringify({ ...info, inicio: Date.now() }));
    }, lotes.map(l => l.info));
    await p.route("**/*", async route => {
        const req = route.request();
        const { pathname, searchParams } = new URL(req.url());
        const json = obj => route.fulfill({ json: obj });
        if (/^\/(js|css|images|binary_files)\//.test(pathname)) return route.fulfill({ path: "public" + pathname });
        if (pathname === base) return route.fulfill({ contentType: "text/html", body: html });
        if (pathname === "/favicon.ico") return route.abort();
        if (pathname === base + "/lista") return json(searchParams.get("modo") === "recentes" ? dados.recentes : dados.lista);
        if (pathname === base + "/sincronizar") return json(dados.sincronizar);
        for (const l of lotes) {
            if (l.ficha) {
                const { resumo, ligacoes, salvo } = l.amostra;
                if (pathname === base + "/ficha/" + pessoaId) return json(l.ficha);
                if (pathname === base + "/resumo/" + resumo.id) return json(resumo);
                if (pathname === base + "/resumo/" + resumo.id + "/ligacoes") return json(ligacoes);
                if (pathname === base + "/caso/" + resumo.id && req.method() === "PUT") {
                    l.alteracoes.push(req.postDataJSON());
                    return json(salvo);
                }
            }
            if (req.method() === "GET" && pathname === l.amostra.pagina + "/status") {
                if (searchParams.get("espera_documentos") === "1" && l.amostra.espera) {
                    l.prazos = (l.prazos || 0) + 1;
                    return json(l.amostra.espera);
                }
                l.leituras++;
                return json(l.status);
            }
            if (req.method() === "GET" && pathname === base + "/consultas/lote/" + l.info.id) {
                l.detalhes++;
                return json(l.status === l.amostra.final ? l.amostra.resultado : l.amostra.andamento);
            }
        }
        erros.push(req.method() + " " + pathname);
        return route.abort();
    });
    const g = p.locator("dialog.gaveta[open]");
    const pilula = p.locator(".pilulas .pil");
    const conferir = async nome => {
        await p.mouse.move(0, 0);
        await p.evaluate(() => document.fonts.ready);
        await g.evaluate(d => Promise.allSettled(d.getAnimations({ subtree: true })
            .filter(a => Number.isFinite(a.effect.getTiming().iterations)).map(a => a.finished)));
        const texto = await g.innerText();
        assert.doesNotMatch(texto, / — | · |undefined|null|NaN|\[object Object\]|Tentando às/iu);
        assert.ok(await g.evaluate(d => {
            const painel = d.querySelector(".corpo");
            return d.scrollWidth <= d.clientWidth + 1 && painel.scrollWidth <= painel.clientWidth + 1 &&
                d.getBoundingClientRect().bottom <= innerHeight + 1 &&
                [...d.querySelectorAll("h3, b, button, .etiquetaEstado")].every(el => el.scrollWidth <= el.clientWidth + 1);
        }), texto);
        if (reduzir) assert.deepEqual(await g.evaluate(d => d.getAnimations({ subtree: true }).map(a => a.animationName)), []);
        if (prints && nome) await p.screenshot({ path: `${prints}/${nome}-${width}x${height}-${tema}.png`, animations: "disabled" });
    };
    try {
        await p.goto("http://localhost" + base + "#inicio", { waitUntil: "domcontentloaded" });
        await p.waitForSelector(".goals");
        if (tema === "escuro") await p.click("#theme");
        assert.equal(await p.locator("body.dark").count(), Number(tema === "escuro"));
        await executar({ p, g, pilula, conferir });
        assert.deepEqual(erros, []);
        assert.doesNotMatch(await p.evaluate(() => JSON.stringify(Object.entries(sessionStorage)
            .filter(([k]) => k.startsWith("estudio:lote:")))), /Marina|52998224725|veredito|quantidade/);
    } catch (erro) {
        console.error(width, tema, erros, await g.allInnerTexts());
        throw erro;
    } finally {
        await p.close();
    }
}

async function testarFila(opcoes, familia) {
    const processos = familia === "processos";
    const l = consulta(dados.estados[familia], processos ? "Processos" : "Certidões", processos ? "processo" : "certificate", familia);
    await testar(opcoes, [l], async ({ p, g, pilula, conferir }) => {
        await pilula.click();
        const etapa = g.locator('[aria-current="step"]');
        const fila = g.getByText("Na Fila", { exact: true });
        await fila.waitFor();
        assert.equal(await etapa.innerText(), "Consultando");
        assert.equal(await g.locator(".fontesFila li").count(), 3);
        assert.equal(await g.getByText("Abrir em Tela Cheia").getAttribute("href"), l.amostra.pagina);
        assert.match(await g.locator(".caixaEstado").innerText(), /não está respondendo.*Avisamos no sino\./s);
        await conferirCor(fila, "var(--pingo-texto, light-dark(#7a4b00, #ffd27a))");
        if (processos) {
            assert.match(await g.locator(".caixaEstado").innerText(), /O TJBA não está respondendo/);
            assert.match(await g.locator(".fontesFila").innerText(), /2 Processos[\s\S]*Nada Encontrado/);
        }
        await conferir(processos && "fonte-fora-do-ar");

        l.status = l.amostra.parcial;
        await g.getByText("2 de 3 Responderam", { exact: true }).waitFor();
        assert.equal(await etapa.innerText(), "Resultado");
        assert.equal(await g.locator(".fontesFila .etiquetaEstado").innerText(), "Nova Tentativa Automática");
        assert.match(await g.locator(".caixaEstado").innerText(), /responder, o resultado entra aqui e na ficha\. Você não paga de novo\./);
        assert.equal(await g.getByText("Abrir na Ficha").getAttribute("href"), "#perfil/" + pessoaId);
        assert.equal(l.detalhes, 0);
        await conferir(processos && "resposta-parcial");
        if (!processos) {
            await p.keyboard.press("Escape");
            await pilula.click();
            await g.getByText("2 de 3 Responderam").waitFor();
        }

        l.status = l.amostra.final;
        await g.locator(processos ? ".resultadoFamilia .listaProcessos" : ".resultadoCertidoes").waitFor();
        assert.equal(await g.locator(".fontesFila").count(), 0);
        assert.equal(l.detalhes, 1);
        assert.ok(l.leituras >= 3);
        assert.equal(await g.locator(".resultadoCompleto").getAttribute("href"), l.amostra.pagina);
        await p.keyboard.press("Escape");
        await p.waitForFunction(id => !sessionStorage.getItem("estudio:lote:test:" + id), l.info.id);
        assert.equal(await pilula.count(), 0);
    });
}

async function testarEspera(opcoes, comPrazo) {
    const amostra = dados.estados[comPrazo ? "registradores_certidao" : "registradores_matricula"];
    const l = consulta(amostra, "Matrícula de Imóvel", "home");
    await testar(opcoes, [l], async ({ p, g, pilula, conferir }) => {
        await pilula.click();
        const etapas = g.locator(".etapasDocumento");
        await etapas.getByText("21/12/2026 às 11h30").waitFor();
        assert.equal(await g.locator(".etapas [aria-current]").innerText(), "Consultando");
        assert.deepEqual(await etapas.locator("b").allInnerTexts(),
            ["Pedido Enviado e Recebido", "Cartório Preparando", "Matrícula Pronta"]);
        assert.equal(await etapas.locator("[aria-current] .bolinha").evaluate(el =>
            el.getAnimations().some(a => a.animationName === "gaveta-gira")), !opcoes.reduzir);
        if (comPrazo) {
            const prazo = g.locator(".prazoDocumento");
            assert.deepEqual(await prazo.locator("svg").evaluate(el => [el.clientWidth, el.clientHeight]), [92, 77]);
            assert.equal(await prazo.locator("b").innerText(), "Faltam 4 h");
            assert.deepEqual(await prazo.locator(".apoio").allInnerTexts(), ["Prazo do Cartório", "Até 21/12 às 15:30"]);
        } else {
            assert.equal(await g.locator(".prazoDocumento").count(), 0);
            assert.doesNotMatch(await g.innerText(), /Até |Faltam|Prazo/);
        }
        await conferir(comPrazo && "espera-longa");
        await g.getByText("Fechar, a Espera Continua").click();
        await pilula.waitFor();
        assert.ok(await p.evaluate(id => sessionStorage.getItem("estudio:lote:test:" + id), l.info.id));
        if (comPrazo) await p.clock.fastForward("01:01:00");
        await pilula.click();
        if (comPrazo) await g.getByText("Faltam 3 h").waitFor();
        else await etapas.waitFor();
        l.status = amostra.final;
        await g.locator(".resumo.ok").waitFor();
        assert.equal(await etapas.count(), 0);
        assert.ok(l.leituras >= 2 && l.prazos >= 1 && l.prazos <= (comPrazo ? 2 : 1));
    });
}

async function testarVazio(opcoes, comArquivo, comCaso) {
    const v = dados.estados.vazio;
    const l = consulta(v, "Processos", "processo");
    l.status = comArquivo ? v.final : v.semArquivo;
    l.ficha = comCaso ? v.comCaso : v.semCaso;
    l.alteracoes = [];
    await testar(opcoes, [l], async ({ p, g, pilula, conferir }) => {
        const ficha = p.waitForResponse(r => new URL(r.url()).pathname === base + "/ficha/" + pessoaId);
        await pilula.click();
        await g.locator(".nadaConsulta").waitFor();
        await (await ficha).finished();
        assert.equal(await g.locator(".nadaConsulta h3").innerText(), "Nada em Nome de Marina Teles Andrade");
        assert.equal(await g.locator(".nadaConsulta p").innerText(),
            "Procuramos em TJSP 1º Grau e TJSP 2º Grau em 21/12/2026 às 11:30.");
        assert.doesNotMatch(await g.innerText(), /Achou|1 resultado|0 resultados/);
        const baixar = g.getByText("Baixar Comprovante");
        const registrar = g.getByText("Registrar no Caso");
        if (comCaso) await registrar.waitFor();
        assert.equal(await baixar.count(), Number(comArquivo));
        assert.equal(await registrar.count(), Number(comCaso));
        assert.equal(await g.locator(".pe").isVisible(), comCaso || comArquivo);
        if (comArquivo) assert.equal(await baixar.getAttribute("href"), v.download);
        assert.equal((await g.locator(".caixaEstado").innerText()).includes("registrado no caso"), comCaso);
        await conferir(comArquivo && comCaso && "nada-encontrado");
        if (comCaso) {
            await registrar.click();
            const nota = await p.locator("#memo").inputValue();
            assert.match(nota, /^Verificar contrato\.\n\nNada em Nome de Marina Teles Andrade/);
            assert.match(nota, /TJSP 1º Grau e TJSP 2º Grau em 21\/12\/2026 às 11:30/);
            assert.deepEqual(l.alteracoes, []);
            await p.click('[data-act="commit"]');
            await p.locator("#memo").waitFor({ state: "hidden" });
            assert.deepEqual(l.alteracoes, [{ resumo: true, revisao: v.resumo.revisao, layout: { nota } }]);
        }
    });
}

try {
    for (const width of [1440, 390]) for (const tema of ["claro", "escuro"]) {
        const opcoes = { width, tema };
        await testarVazio(opcoes, true, true);
        await testarFila(opcoes, "processos");
        await testarEspera(opcoes, true);
        console.log(width, tema, "OK");
    }
    for (const [arquivo, caso] of [[true, false], [false, true], [false, false]]) {
        await testarVazio({ width: 390, tema: "escuro", reduzir: true }, arquivo, caso);
    }
    await testarFila({ width: 390, tema: "escuro", reduzir: true }, "certidoes");
    await testarEspera({ width: 390, tema: "claro", reduzir: true }, false);
    console.log("Certidões e matrícula sem prazo com movimento reduzido OK");
} finally {
    await browser.close();
}
