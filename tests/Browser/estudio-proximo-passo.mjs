import assert from "node:assert/strict";
import { readFileSync } from "node:fs";
import { chromium } from "./Admin/playwright.mjs";
import { componentes } from "./estudio-componentes.mjs";
import { amostras } from "./estudio-amostras.mjs";

const d = amostras(), pf = d.busca.pessoas[0], base = "/app/investigacao/estudio";
const html = componentes(readFileSync("resources/views/autenticado/investigacao/estudio.blade.php", "utf8"))
    .replace(/{{.*?}}/g, "test").replace('data-saldo="test"', 'data-saldo="150"');
const browser = await chromium.launch({ executablePath: process.env.CHROMIUM_PATH });
const preco = n => Number(n).toLocaleString("pt-BR", { style: "currency", currency: "BRL" }).replace(/\s/g, "");
const ordenar = xs => [...xs].sort().join(",");
const nomes = {
    localizar: ["Onde Encontrar", "pin"], processos: ["Processos", "processo"], dividas: ["Dívidas e Protestos", "wallet"],
    certidoes: ["Certidões", "certificate"], bens: ["Bens", "home"],
};
const imoveis = ["pesquisa_previa_bens", "participacao_societaria"];
const tribunais = ["tjsp_esaj_primeiro_grau", "tjsp_esaj_segundo_grau"];

async function testar(width, sim, roteiro) {
    const height = width === 390 ? 844 : 900;
    const p = await browser.newPage({ viewport: { width, height }, hasTouch: width === 390, reducedMotion: "reduce" });
    const erros = [], pedidos = [], cotacoes = [];
    p.setDefaultTimeout(8000);
    p.on("pageerror", e => erros.push(e.message));
    const lote = sim.lote;
    if (lote) {
        const [titulo, simbolo] = nomes[sim.familia];
        const info = { titulo, simbolo, id: lote.final.consulta_lote_id, pessoaId: pf.id, fixa: true, familia: sim.familia,
            fontes: lote.final.rede.alvos[0].fontes.map(f => f.nome) };
        await p.addInitScript(info => {
            sessionStorage.setItem("estudio:lote:test:" + info.id, JSON.stringify({ ...info, inicio: Date.now() - 2500 }));
        }, info);
    }
    await p.route("**/*", async r => {
        const req = r.request(), { pathname, searchParams, hostname } = new URL(req.url());
        const json = obj => r.fulfill({ json: obj });
        if (hostname !== "localhost") {
            erros.push("Acesso externo " + hostname);
            return r.abort();
        }
        if (pathname === base) return r.fulfill({ contentType: "text/html", body: html });
        if (/^\/(js|css|images|binary_files)\//.test(pathname)) return r.fulfill({ path: "public" + pathname });
        if (pathname === "/favicon.ico") return r.abort();
        const corpo = req.postDataJSON();
        if (pathname === base + "/lista") return json(searchParams.get("modo") === "recentes" ? d.recentes : d.lista);
        if (pathname === base + "/sincronizar") return json(d.sincronizar);
        if (pathname === base + "/consultas" && searchParams.get("modo") === "atalhos") return json(d.atalhos);
        if (pathname === base + "/ficha/" + pf.id) return json(sim.ficha || d.ficha[pf.id]);
        if (pathname === base + "/catalogo/" + pf.id) return json(sim.catalogo || d.catalogo.PF);
        if (pathname === base + "/perfil/" + pf.id && corpo.somente_locais) return json(d.comEndereco);
        if (pathname === "/app/consulta/nova/alvo/resolver-lote" && corpo.documentos === pf.documento) return json(d.alvos);
        if (pathname === "/app/consulta/nova/fontes/calcular-custo") {
            cotacoes.push(corpo);
            const c = [...Object.values(d.pacotes), ...Object.values(d.precos)]
                .find(x => ordenar(Object.keys(x.precos_por_fonte_reais)) === ordenar(corpo.fontes));
            if (c) {
                if (sim.mudou && corpo.fontes[0] === imoveis[1] &&
                    cotacoes.filter(o => o.fontes[0] === imoveis[1]).length === 2)
                    return json({ ...c, custo_total_reais: Number(c.custo_total_reais) + 1 });
                return json(c);
            }
        }
        if (pathname === "/app/consulta/nova/fontes/preco-cartorio" && searchParams.get("fonte") === "registradores_matricula") {
            const uf = searchParams.get("uf");
            if (searchParams.get("cartorio") === (uf === "SP" ? "2" : "1")) return json(d.onr[uf].preco);
        }
        if (sim.encadear) {
            if (pathname === "/app/consulta/nova/fontes/executar") {
                pedidos.push(corpo);
                const destino = pedidos.length === 1 ? sim.encadear : d.lotes.bens;
                return json({ success: true, consulta_lote_id: destino.final.consulta_lote_id, redirect_url: destino.pagina });
            }
            if (pathname === sim.encadear.pagina + "/status") return json(sim.encadear.final);
            if (pathname === base + "/consultas/lote/" + sim.encadear.final.consulta_lote_id) return json(sim.encadear.resultado);
            if (pathname === d.lotes.bens.pagina + "/status") return json(d.lotes.bens.emCurso);
            if (pathname === base + "/consultas/lote/" + d.lotes.bens.final.consulta_lote_id) return json(d.lotes.bens.andamento);
        }
        if (lote && pathname === lote.pagina + "/status") return json(lote.final);
        if (lote && pathname === base + "/consultas/lote/" + lote.final.consulta_lote_id) return json(lote.resultado);
        erros.push(req.method() + " " + pathname + " " + (corpo?.fontes || ""));
        return r.abort();
    });
    const g = p.locator("dialog.gaveta[open]");
    const cartao = g.locator(".pe .proximoPasso");
    const capturar = async (cena, tema) => {
        if ((tema === "escuro") !== !!await p.locator("body.dark").count())
            await p.evaluate(() => document.getElementById("theme").click());
        await p.mouse.move(0, 0);
        await p.evaluate(() => document.fonts.ready);
        assert.equal(await p.locator("body.dark").count(), Number(tema === "escuro"));
        assert.doesNotMatch(await g.innerText(), / — | · |undefined|null|NaN|\[object Object\]/);
        assert.ok(await g.evaluate(el => el.getBoundingClientRect().bottom <= innerHeight + 1 &&
            document.documentElement.scrollWidth <= innerWidth &&
            [el, ...el.querySelectorAll(".corpo,.pe,.proximoPasso,b,dd,button")].every(e => e.scrollWidth <= e.clientWidth + 1)));
        if (process.env.ESTUDIO_CAPTURAS) await p.screenshot({
            path: `${process.env.ESTUDIO_CAPTURAS}/${cena}-${width}x${height}-${tema}.png`, animations: "disabled",
        });
    };
    try {
        await p.goto("http://localhost" + base + "#inicio");
        await p.waitForSelector(".goals");
        if (lote) {
            await p.locator(".pilulas .pil").click();
            await g.locator(".resultadoFamilia").waitFor();
        }
        await roteiro({ p, g, cartao, pedidos, cotacoes, capturar });
        assert.deepEqual(erros, []);
        if (lote && !sim.encadear) assert.deepEqual(pedidos, []);
    } catch (e) {
        console.error(sim.familia, width, erros, (await g.allInnerTexts()).join("").slice(-820));
        throw e;
    } finally { await p.close(); }
}

function cobranca() {
    const lote = structuredClone(d.lotes.avulsos);
    Object.assign(lote.resultado.processos[0], { classe: "Ação de Cobrança", papel: "Réu", valor: "R$ 18.400,00" });
    return lote;
}

async function regras() {
    for (const width of [1440, 390]) {
        await testar(width, { familia: "processos", lote: cobranca() }, async ({ g, cartao, capturar, cotacoes, pedidos }) => {
            await cartao.waitFor();
            assert.equal(await cartao.locator("b").innerText(), "Bens em Nome Dela");
            assert.match(await cartao.innerText(), /Ela é ré numa cobrança de R\$\s18\.400,00/);
            const botao = cartao.locator("button");
            assert.equal((await botao.innerText()).replace(/\s/g, ""), "Consultar," + preco(d.pacotes.bens.custo_total_reais));
            assert.equal(cotacoes[0].dados_pf[0].uf, "SP");
            const y = (await cartao.boundingBox()).y;
            await g.locator(".corpo").evaluate(e => { e.scrollTop = e.scrollHeight; });
            assert.equal((await cartao.boundingBox()).y, y);
            await g.locator(".corpo").evaluate(e => { e.scrollTop = 0; });
            for (const tema of ["claro", "escuro"]) await capturar("01-proximo-passo", tema);
            await botao.focus();
            await botao.click();
            await g.locator("#direct").waitFor();
            assert.deepEqual(await g.locator('.op[aria-pressed="true"]').evaluateAll(bs => bs.map(b => b.dataset.fonte)), imoveis);
            assert.equal(await g.locator("#alvo-0-uf").inputValue(), "SP");
            assert.equal(await g.locator("#sendOrder").isDisabled(), true);
            await g.getByRole("button", { name: "Cobrança de Dívida" }).click();
            await g.locator("#sendOrder:enabled").waitFor();
            assert.deepEqual(cotacoes.at(-1).fontes, imoveis);
            assert.deepEqual(pedidos, []);
            await g.locator('[data-a="back"]').click();
            await cartao.waitFor();
        });
    }
    await testar(1440, { familia: "localizar", lote: d.lotes.localizar }, async ({ cartao, g, cotacoes }) => {
        await cartao.waitFor();
        assert.match(await cartao.innerText(), /Processos nos Tribunais de SP[\s\S]+Campinas\/SP/);
        assert.deepEqual(cotacoes[0].fontes.sort(), tribunais);
        await cartao.locator("button").click();
        await g.locator("#direct").waitFor();
        assert.deepEqual(await g.locator('.op[aria-pressed="true"]').evaluateAll(bs => bs.map(b => b.dataset.fonte).sort()), tribunais);
    });
    for (const [familia, titulo, dado] of [
        ["certidoes", "Ver o Processo da Positiva", "0000421-31.2025.5.15.0001"],
        ["dividas", "Certidão do Protesto", "2º Tabelionato de Protesto"],
    ]) await testar(390, { familia, lote: d.lotes[familia] }, async ({ g, cartao, cotacoes }) => {
        await cartao.waitFor();
        assert.equal(await cartao.locator("b").innerText(), titulo);
        await cartao.getByRole("button", { name: "Abrir" }).click();
        assert.ok((await g.locator(".detalheProximo").innerText()).includes(dado));
        await g.locator('[data-a="back"]').click();
        await cartao.waitFor();
        assert.deepEqual(cotacoes, []);
    });
    await testar(390, { familia: "bens", lote: d.lotes.bens }, async ({ cartao }) => {
        const valor = d.onr.SP.preco.preco.total + d.onr.PR.preco.preco.total;
        assert.equal(await cartao.locator("b").innerText(), "Pedir as 2 Matrículas");
        assert.equal((await cartao.locator("button").innerText()).replace(/\s/g, ""), "Pedir," + preco(valor));
    });
    await testar(390, { familia: "processos", lote: d.lotes.zeroProcessos }, async ({ cartao }) => {
        assert.equal(await cartao.locator("b").innerText(), "Endereços e Telefones");
    });
    const ficha = structuredClone(d.ficha[pf.id]);
    ficha.dados.historico = [{ ...d.jaTem.dados.historico[0], chave: imoveis[0], detalhes_url: d.lotes.bens.pagina }];
    await testar(1440, { familia: "processos", lote: cobranca(), ficha }, async ({ p, cartao, cotacoes }) => {
        await p.waitForLoadState("networkidle");
        assert.equal(await cartao.count(), 0);
        assert.deepEqual(cotacoes, []);
    });
    for (const mudou of [true, false]) {
        const catalogo = d.catalogo.PF.filter(f => [...tribunais, imoveis[1]].includes(f.chave));
        await testar(1440, { familia: "localizar", lote: d.lotes.localizar, encadear: cobranca(), catalogo, mudou },
            async ({ cartao, g, pedidos, p }) => {
                await cartao.locator("button").click();
                await g.getByRole("button", { name: "Cobrança de Dívida" }).click();
                await g.locator("#sendOrder:enabled").click();
                await cartao.getByText("Bens em Nome Dela").waitFor();
                assert.equal(pedidos.length, 1);
                const consultar = cartao.locator("button");
                assert.match(await consultar.innerText(), /^Consultar, R\$/);
                await consultar.evaluate(b => { b.click(); b.click(); });
                if (mudou) {
                    await g.locator("#sendOrder:enabled").waitFor();
                    assert.equal(pedidos.length, 1, "Preço alterado exige confirmação no Escolher");
                } else {
                    await g.locator('[aria-current="step"]', { hasText: "Consultando" }).waitFor();
                    await p.waitForLoadState("networkidle");
                    assert.equal(pedidos.length, 2);
                    assert.deepEqual(pedidos[1].fontes, [imoveis[1]]);
                    assert.equal(pedidos[1].total_confirmado, d.precos[imoveis[1]].custo_total_reais);
                    assert.equal(pedidos[1].finalidade_sensivel, "Cobrança de Dívida");
                    assert.ok(pedidos[1].pedido_busca);
                }
            });
    }
    console.log("Cinco regras, Já Tem, Nada Encontrado, preço e seleção sem envio conferidos.");
}

try {
    await regras();
} finally { await browser.close(); }
