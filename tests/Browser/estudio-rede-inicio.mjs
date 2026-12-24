import assert from "node:assert/strict";
import { readFileSync } from "node:fs";
import { setTimeout as dormir } from "node:timers/promises";
import { chromium } from "./Admin/playwright.mjs";
import { componentes, conferirCor } from "./estudio-componentes.mjs";
import { amostras } from "./estudio-amostras.mjs";
import { caminhoPublico, evidencias } from "../Frontend/support/caminhos.mjs";

const base = "/app/investigacao/estudio";
const html = componentes(readFileSync("resources/views/autenticado/investigacao/estudio.blade.php", "utf8"))
    .replace(/{{.*?}}/g, "test").replace('data-saldo="test"', 'data-saldo="150"');
const pasta = evidencias("estudio-rede-inicio");
const dados = amostras();
const pessoaId = dados.busca.pessoas[0].id;
const lote = dados.lotes.bens;
const dia = new Date().toISOString();
const alvos = [
    { id: pessoaId, nome: "Marina Prado", tipo: "PF", consultando: false, em_comum: true },
    { id: 92, nome: "Ricardo Alves", tipo: "PF", consultando: false, em_comum: true },
    { id: 93, nome: "Horizonte Engenharia LTDA", tipo: "PJ", consultando: false, em_comum: true },
    { id: 94, nome: "Paulo Nunes", tipo: "PF", consultando: true, em_comum: false },
    { id: 95, nome: "Beatriz Costa", tipo: "PF", consultando: false, em_comum: false },
    { id: 96, nome: "Oficina do Vale", tipo: "PJ", consultando: false, em_comum: false },
    { id: 97, nome: "Carlos Teixeira", tipo: "PF", consultando: false, em_comum: false },
];
const achado = (id, tipo, rotulo, fonte, fonte_nome, ids) => ({
    id, tipo, rotulo, fonte, fonte_nome, data: dia, em_comum: ids.length > 1,
    ligacoes: ids.map(alvo_id => ({ alvo_id, lote_id: lote.final.consulta_lote_id, fonte, data: dia })),
});
const unicos = [
    ["imovel", "Matrícula 45.210", "pesquisa_previa_bens", "Registro de Imóveis", pessoaId],
    ["veiculo", "Placa MNR1C23", "historico_veicular", "Histórico Veicular", pessoaId],
    ["endereco", "Rua Augusta, 1200", "cadastro_quod", "Quod", 93],
    ["certidao", "Certidão de Regularidade", "cndt", "Tribunal Superior do Trabalho", 93],
    ["processo", "Execução Fiscal", "tjsp_primeiro_grau", "TJSP", 94],
    ["divida", "Dívida Ativa", "pgfn_devedores", "PGFN", 94],
    ["endereco", "Rua do Ipê, 500", "cadastro_quod", "Quod", 92],
    ["veiculo", "Placa QWE4B92", "historico_veicular", "Histórico Veicular", 92],
    ["certidao", "Certidão Cível", "certidao_tjsp_civel", "TJSP", 95],
    ["imovel", "Matrícula 50.987", "pesquisa_previa_bens", "Registro de Imóveis", 95],
    ["divida", "Protesto em Cartório", "protestos", "CENPROT", 96],
    ["endereco", "Avenida Brasil, 10", "cadastro_quod", "Quod", 96],
    ["socio", "Roberto Rocha", "cadastro", "Receita Federal", 96],
    ["imovel", "Matrícula 13.012", "pesquisa_previa_bens", "Registro de Imóveis", 97],
    ["processo", "Ação de Cobrança", "tjsp_primeiro_grau", "TJSP", 97],
];
const descobertas = [
    ...unicos.map(([tipo, rotulo, fonte, origem, id], i) => achado("d" + i, tipo, rotulo, fonte, origem, [id])),
    achado("comum", "empresa", "Participações Vale Azul", "participacao_societaria", "Junta Comercial", [pessoaId, 92]),
    achado("rua", "endereco", "Rua das Flores, 112", "cadastro_quod", "Quod", [pessoaId, 93]),
];
const nova = achado("nova", "imovel", "Matrícula 99.012", "pesquisa_previa_bens", "Registro de Imóveis", [pessoaId]);

const browser = await chromium.launch({ executablePath: process.env.CHROMIUM_PATH || "/usr/bin/chromium" });
try {
    for (const width of [1440, 390]) {
        for (const tema of ["claro", "escuro"]) {
            const height = width === 390 ? 844 : 900;
            const p = await browser.newPage({ viewport: { width, height }, hasTouch: width === 390, reducedMotion: "no-preference" });
            p.setDefaultTimeout(10000);
            const chamadas = [], erros = [];
            let cenario = "completo", crescimento = false, terminarLote = false, leituraLote = false;
            p.on("pageerror", e => erros.push(e.message));
            await p.addInitScript(({ tema, id, pessoaId }) => {
                localStorage.setItem("od-estudio-tema", tema === "escuro" ? "dark" : "light");
                // A pílula retoma um lote fictício. A conclusão passa pelos eventos normais.
                if (sessionStorage.getItem("reativar-lote-da-suite")) sessionStorage.setItem("estudio:lote:test:" + id, JSON.stringify({
                    id, pessoaId, titulo: "Bens", familia: "bens", simbolo: "home", fontes: ["Pesquisa Prévia"],
                    fixa: true, inicio: Date.now(),
                }));
                const set = window.setInterval;
                window.setInterval = (fn, ms, ...args) => {
                    if (ms === 30000) window.tickRede = () => fn(...args);
                    return set(fn, ms, ...args);
                };
                // Conta os quadros pedidos para provar que a rede para quando nada se mexe.
                const quadro = window.requestAnimationFrame.bind(window);
                window.quadrosRede = 0;
                window.requestAnimationFrame = fn => {
                    window.quadrosRede++;
                    return quadro(fn);
                };
            }, { tema, id: lote.final.consulta_lote_id, pessoaId });
            await p.route("**/*", async route => {
                const req = route.request();
                const url = new URL(req.url());
                const { pathname, searchParams } = url;
                const json = result => route.fulfill({ json: result });
                assert.equal(url.hostname, "localhost");
                if (/^\/(js|css|images|binary_files)\//.test(pathname)) return route.fulfill({ path: caminhoPublico(pathname.slice(1)) });
                if (pathname === base) return route.fulfill({ contentType: "text/html", body: html });
                if (pathname === base + "/rede") {
                    const desde = searchParams.get("desde");
                    chamadas.push(desde);
                    if (cenario !== "completo") {
                        const pessoas = cenario === "vazio" ? [] : alvos.slice(0, 2).map(a => ({ ...a, consultando: false, em_comum: false }));
                        return json({ alvos: pessoas, descobertas: [], cursor: "0.", recente: null, visiveis: null });
                    }
                    if (!desde) {
                        // Tempo de sobra para o esqueleto aparecer mesmo com a máquina carregada.
                        await dormir(1500);
                        return json({ alvos, descobertas, cursor: "1.inicial", recente: "comum", visiveis: null });
                    }
                    if (crescimento && desde === "1.inicial") return json({
                        alvos, descobertas: [nova], cursor: "2.novo", recente: "nova", visiveis: [...descobertas.map(d => d.id), nova.id],
                    });
                    return json({ alvos, descobertas: [], cursor: desde, recente: desde === "2.novo" ? "nova" : "comum", visiveis: null });
                }
                if (pathname === base + "/lista") return json({ casos: alvos.slice(0, 4).map((a, i) => ({
                    id: a.id + 500, nome: a.nome, alvo_nome: a.nome, alvo_tipo: "documento",
                    alvo_documento: a.tipo === "PJ" ? "11222333000181" : ["52998224725", "11144477735", "", "93541134780"][i],
                    updated_at: dia,
                })) });
                if (pathname === base + "/sincronizar") return json(dados.sincronizar);
                if (pathname === base + "/consultas" && searchParams.get("modo") === "atalhos") return json(dados.atalhos);
                if (pathname === base + "/ficha/" + pessoaId) return json(dados.comProtestos);
                if (pathname === base + "/catalogo/" + pessoaId) return json(dados.catalogoFicha);
                if (pathname === base + "/perfil/" + pessoaId) return json(dados.comEndereco);
                if (pathname === lote.pagina + "/status") {
                    leituraLote = true;
                    return json(terminarLote ? lote.final : lote.emCurso);
                }
                if (pathname === base + "/consultas/lote/" + lote.final.consulta_lote_id) return json(lote.resultado);
                if (pathname === "/favicon.ico" || pathname.startsWith("/fonts/")) return route.abort();
                if (req.method() !== "GET") erros.push("Operação inesperada " + req.method() + " " + pathname);
                return json({});
            });
            const abrir = () => p.goto("http://localhost" + base + "#inicio");
            const foto = (estado) => p.screenshot({ path: pasta + "/" + width + "-" + tema + "-" + estado + ".png" });
            const esperarRede = () => p.waitForFunction(() => document.querySelectorAll(".redeAlvo").length > 0);
            const estabilizar = () => p.waitForFunction(() => !document.querySelector(".redeInicioSvg [data-nascendo]"));
            const fechar = async () => {
                const gaveta = p.locator("dialog[open]");
                await gaveta.getByRole("button", { name: /Fechar/i }).filter({ visible: true }).first().click();
                await gaveta.waitFor({ state: "hidden" });
            };
            const rede = p.getByRole("group", { name: "Alvos e Descobertas" });
            const centro = rede.getByRole("button", { name: "Novo Alvo" });
            const marina = rede.getByRole("button", { name: /Marina Prado/ }).first();
            const comum = rede.getByRole("button", { name: /Participações Vale Azul/ });
            const unico = rede.getByRole("button", { name: /Matrícula 45.210/ });
            const gaveta = p.locator("dialog[open]");
            await abrir();
            if (await p.locator("body").evaluate(el => el.classList.contains("dark")) !== (tema === "escuro")) await p.click("#theme");
            await p.locator(".redeEspera[data-esqueleto]").waitFor();
            const caixaInicial = await rede.boundingBox();
            await esperarRede();
            await p.waitForFunction(() => {
                const a = document.querySelector(".redeAlvo").getAttribute("opacity");
                const d = document.querySelector(".redeAchado").getAttribute("opacity");
                return Number(a) > .4 && Number(d) < .4;
            });
            await foto("1-abrindo");
            await estabilizar();
            assert.deepEqual(await rede.boundingBox(), caixaInicial, "A rede não desloca os atalhos ao carregar");
            assert.equal(await p.locator(".inicioRedeObjetivos .goals button").count(), 7);
            assert.equal(await p.locator(".inicioRedeResumo").isVisible(), width !== 390);
            await conferirCor(p.locator(".inicioRedeObjetivos button").first(), "var(--ink)");
            await conferirCor(p.getByRole("button", { name: "Investigar", exact: true }), "white");
            const layout = await p.locator(".inicioRede").evaluate(el => ({ scroll: el.scrollWidth, cliente: el.clientWidth }));
            assert.equal(layout.scroll, layout.cliente);
            const graficoInicial = await marina.evaluate(el => el.parentElement.getAttribute("transform"));
            await foto("2-pronta");
            const parada = await p.evaluate(async () => {
                const antes = window.quadrosRede;
                await new Promise(r => setTimeout(r, 400));
                return window.quadrosRede - antes;
            });
            assert.equal(parada, 0, "Sem movimento, nenhum quadro é pedido");
            // O título tem duas linhas de propósito, como no desenho. O resto cabe numa linha.
            const textos = await p.locator(".inicioRede").evaluate(raiz => [...raiz.querySelectorAll(":not(h1)")]
                .filter(el => el.getClientRects().length && getComputedStyle(el).visibility !== "hidden")
                .flatMap(el => [...el.childNodes].filter(n => n.nodeType === 3 && n.textContent.trim()).map(n => {
                    // Cada linha de um texto vira um retângulo próprio da faixa.
                    const faixa = document.createRange();
                    faixa.selectNodeContents(n);
                    const topos = new Set([...faixa.getClientRects()].filter(r => r.width).map(r => Math.round(r.top)));
                    return { texto: n.textContent.trim().slice(0, 30), px: parseFloat(getComputedStyle(el).fontSize), linhas: topos.size };
                })));
            assert.deepEqual(textos.filter(t => t.px < 14), [], "Fonte mínima de 14 px");
            assert.deepEqual(textos.filter(t => t.linhas > 1), [], "Nenhum texto quebra linha");
            if (width !== 390) {
                const caixas = await rede.locator(".redeAlvo text:not(.redeEscolher)").evaluateAll(els => els.map(el => {
                    const r = el.getBoundingClientRect();
                    return [r.left, r.top, r.right, r.bottom];
                }));
                const cruzam = caixas.flatMap((a, i) => caixas.slice(i + 1).filter(b =>
                    a[0] < b[2] && b[0] < a[2] && a[1] < b[3] && b[1] < a[3]));
                assert.deepEqual(cruzam, [], "Nomes dos alvos não se cobrem");
            }
            if (width !== 390) {
                await p.getByRole("button", { name: "Aproximar", exact: true }).click();
                await p.waitForFunction(t => document.querySelector(".redeAlvo").getAttribute("transform") !== t, graficoInicial);
                await p.getByRole("button", { name: "Centralizar a Rede" }).click();
                await p.waitForFunction(t => document.querySelector(".redeAlvo").getAttribute("transform") === t, graficoInicial);
            }
            await centro.click();
            await gaveta.getByRole("heading", { name: "Adicionar Alvo" }).waitFor();
            await fechar();
            await p.locator("#target").focus();
            await p.keyboard.press("/");
            assert.equal(await p.locator("#target").inputValue(), "/");
            assert.equal(await gaveta.count(), 0);
            await p.locator("#target").fill("");
            await p.locator("#target").blur();
            await p.keyboard.press("/");
            await gaveta.getByRole("heading", { name: "Adicionar Alvo" }).waitFor();
            await fechar();

            await p.getByRole("link", { name: "Ver em Lista" }).click();
            await p.locator("#rede-lista").getByRole("button", { name: /Participações Vale Azul/ }).waitFor();
            await p.getByRole("link", { name: "Fechar Lista" }).click();
            await comum.click();
            const emComum = gaveta.getByRole("heading", { name: "Em Comum entre Marina e Ricardo" });
            await emComum.waitFor();
            assert.match(await gaveta.innerText(), /Marina Prado[\s\S]*Ricardo Alves/);
            assert.equal(await gaveta.getByRole("button", { name: /^Ver Resultado de / }).count(), 2);
            const titulo = await emComum.evaluate(el => el.getBoundingClientRect().height < parseFloat(getComputedStyle(el).lineHeight) * 1.5);
            assert.ok(titulo, "O título da gaveta cabe numa linha");
            await foto("3-no-aberto");
            // O resultado abre na mesma gaveta e o Voltar devolve a lista, sem empilhar diálogos.
            await gaveta.getByRole("button", { name: "Ver Resultado de Ricardo Alves" }).click();
            await gaveta.getByRole("heading", { name: /Vínculos/ }).waitFor();
            assert.equal(await p.locator("dialog[open]").count(), 1);
            await gaveta.getByRole("button", { name: "Voltar" }).click();
            await emComum.waitFor();
            assert.equal(await p.locator("dialog[open]").count(), 1);
            await fechar();

            terminarLote = true;
            await unico.click();
            await gaveta.getByRole("heading", { name: /Bens/ }).waitFor();
            assert.ok(p.url().endsWith("#inicio"));
            await fechar();

            // Finalizar o lote fictício pelo fluxo que alimenta a pílula.
            terminarLote = false;
            leituraLote = false;
            await p.evaluate(() => sessionStorage.setItem("reativar-lote-da-suite", "1"));
            await p.reload();
            await esperarRede();
            assert.ok(leituraLote);
            await p.evaluate(() => sessionStorage.removeItem("reativar-lote-da-suite"));
            const contador = chamadas.length;
            terminarLote = true;
            for (let i = 0; i < 65 && chamadas.length === contador; i++) await dormir(250);
            assert.ok(chamadas.length > contador, "O término da consulta pede a rede na hora");
            crescimento = true;
            await p.evaluate(() => window.tickRede());
            await rede.getByRole("button", { name: /Matrícula 99.012/ }).waitFor();
            assert.ok(chamadas.includes("1.inicial"));
            await estabilizar();
            if (width !== 390) assert.match(await p.locator("[data-rede-agora]").innerText(), /Matrícula 99.012/);

            await marina.focus();
            assert.match(await p.locator(":focus").getAttribute("aria-label"), /^Marina Prado/);
            await p.keyboard.press("Tab");
            assert.match(await p.locator(":focus").getAttribute("aria-label"), /^Ricardo Alves/);
            await marina.focus();
            await p.keyboard.press("Enter");
            if (width === 390) {
                await gaveta.getByRole("button", { name: "Abrir Ficha" }).click();
            }
            await p.waitForURL("**#perfil/" + pessoaId);

            await p.emulateMedia({ reducedMotion: "reduce" });
            await abrir();
            await esperarRede();
            const antes = await marina.evaluate(el => el.parentElement.outerHTML);
            assert.doesNotMatch(antes, /data-nascendo/);
            if (width !== 390) {
                const ponto = await marina.locator(".redePonto").boundingBox();
                await p.mouse.move(ponto.x + 20, ponto.y + 10);
                await p.waitForTimeout(150);
            }
            assert.equal(await marina.evaluate(el => el.parentElement.outerHTML), antes);
            assert.equal(await rede.locator("canvas").count(), 0);

            cenario = "vazio";
            await p.reload();
            await p.locator(".redeVazia").waitFor();
            assert.equal(await rede.getByRole("button").count(), 1);
            await foto("4-vazia");

            cenario = "poucos";
            await p.reload();
            await esperarRede();
            assert.equal(await rede.getByRole("button", { name: /Escolher Consultas para/ }).count(), 2);
            await estabilizar();
            const livre = await p.evaluate(() => {
                const visiveis = (els) => [...els].filter(el => getComputedStyle(el).visibility !== "hidden")
                    .map(el => el.getBoundingClientRect());
                const centro = visiveis(document.querySelectorAll("[data-rede-novo] :is(.redeNovoHalo, text)"));
                return visiveis(document.querySelectorAll(".redeAlvo text")).every(t => centro.every(r =>
                    t.right <= r.left || t.left >= r.right || t.bottom <= r.top || t.top >= r.bottom));
            });
            assert.ok(livre, "Nome e ação dos alvos não cobrem o Novo Alvo");
            await foto("5-poucos-alvos");
            await rede.getByRole("button", { name: "Escolher Consultas para Marina Prado" }).press("Enter");
            await gaveta.waitFor();
            assert.deepEqual(erros, []);
            await p.close();
            console.log(width + "x" + height, tema, "OK");
        }
    }
    console.log("Capturas em " + pasta);
} finally {
    await browser.close();
}
