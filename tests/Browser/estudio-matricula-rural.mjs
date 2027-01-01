import { larguras, temas } from "./cenarios.mjs";
import assert from "node:assert/strict";
import { readFileSync } from "node:fs";
import { chromium } from "./Admin/playwright.mjs";
import { amostras } from "./estudio-amostras.mjs";
import { componentes, conferirCaixa, justificar, separadoresVisiveis } from "./estudio-componentes.mjs";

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
    const mock = { status: lote.final, detalhe: lote.resultado, pedidos: [], cotacoes: [], ponte: [], leituras: 0 };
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
        if (pathname === base + "/inicio") return json({ casos: [], voltar: [], mudancas: [], atalhos: {} });
        if (pathname === base + "/lista") return json(searchParams.get("modo") === "seletor" ? dados.busca : dados.lista);
        if (pathname === base + "/ficha/" + pessoaId) return json(rural.ficha);
        if (pathname === base + "/catalogo/" + pessoaId) return json(rural.catalogo);
        if (pathname === base + "/consultas/alvos") {
            const corpo = req.postDataJSON();
            mock.ponte.push(corpo);
            assert.equal(corpo.pessoas[0].id, pessoaId);
            return json(corpo.previa ? dados.alvos : dados.confirmada);
        }
        if (pathname.endsWith("/fontes/calcular-custo")) {
            const corpo = req.postDataJSON();
            const chave = corpo.fontes.join(",");
            const cotacao = corpo.finalidade_sensivel ? rural.cotacoes[chave] : rural.previas[chave];
            if (corpo.finalidade_sensivel) mock.cotacoes.push(corpo);
            if (cotacao) return json(cotacao);
            erros.push("Cotação sem amostra " + chave);
            return route.abort();
        }
        if (pathname.endsWith("/fontes/executar") && req.method() === "POST") {
            mock.pedidos.push(req.postDataJSON());
            return json({ success: true, consulta_lote_id: id, redirect_url: lote.pagina });
        }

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
        if (pathname === "/app/eventos-uso") return route.fulfill({ status: 204 });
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
        assert.deepEqual(await separadoresVisiveis(p, nome), []);
        assert.doesNotMatch(texto, /undefined|null|NaN|\[object Object\]/iu);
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
            if (nome === "rural-consultando") await p.waitForFunction(() =>
                document.querySelectorAll(".varreduraRural .marcado").length === 10 &&
                Number(getComputedStyle(document.querySelector(".desenhoRural")).fillOpacity) > 0.95);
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
        await g.locator(".pe .precoAlternativa[data-cancelar]").click();
        assert.equal(await g.locator(".pe .rodapePreco").count(), 0);
        await pedir.click();
        const pe = g.locator(".pe .rodapePreco");
        assert.equal((await pe.locator(".precoPrincipal").innerText()).replace(/\s/g, ""), "Confirmar," + preco.replace(/\s/g, ""));
        assert.deepEqual(await pe.locator("dt").allInnerTexts(), ["Saldo Depois", "Prazo"]);
        assert.doesNotMatch(await g.locator(".confirmarLeitura").innerText(), /R\$/);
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
        assert.deepEqual(await conferirCaixa(g), [], "matricula");
        assert.ok(mock.leituras > 0);
        assert.equal(mock.pedidos.length, 1);
        assert.equal(await g.locator(".etapas [aria-current]").innerText(), "Resultado");
        assert.equal(await g.locator(".donosMatricula h4").innerText(), "Donas");
        assert.deepEqual(await g.locator(".donosMatricula b").allInnerTexts(), ["Marina Teles Andrade", "Helena Teles"]);
        assert.deepEqual(await g.locator(".fracaoMatricula").allInnerTexts(), ["50%", "50%"]);
        const texto = await g.innerText();
        for (const s of ["R-3", "180.000,00", "12/06/2021", "72 m²", "Campinas/SP"]) assert.ok(texto.includes(s));
        assert.doesNotMatch(texto, /Penhora|R-1|Confirmar Leitura/);
        assert.equal(await g.getByText("Ver Matrícula Explicada").getAttribute("href"), "#matricula/" + mat.resultado.matricula.resultado_id);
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
                await g.getByText("Ver Matrícula Explicada").waitFor();
                assert.equal(await g.locator(".pedirLeitura").count(), 0);
            }
            assert.equal(await g.locator(".onusMatricula").count(), detalhe === mat.resultado ? 1 : 0);
            await conferir();
            assert.equal(mock.pedidos.length, 0);
        });
}

const rural = dados.imoveis.rural;
const tituloRural = { titulo: "Imóvel Rural", simbolo: "rural", familia: "rural" };
const entrada = rural.entrada;
async function testarRural(opcoes) {
    const lote = rural.fila;
    await testar(opcoes, lote, null, async ({ p, g, conferir, mock }) => {
        mock.status = lote.emCurso;
        mock.detalhe = lote.andamento;
        await p.locator(".goals [data-goal=rural]").click();
        await g.locator("[data-pick-id='" + pessoaId + "']").click();
        await g.getByText("Como achar o imóvel?").waitFor();
        const fonte = chave => g.locator(`[data-fonte="${chave}"]`);
        const sigef = fonte("sigef_parcelas");
        const campo = chave => g.locator("#alvo-0-" + chave);
        const enviar = g.locator("#sendOrder:enabled");
        const editar = () => g.locator("#editarPedido").click();
        const cotar = async () => {
            await enviar.filter({ hasText: "Continuar" }).click();
            await enviar.filter({ hasText: "Consultar" }).waitFor();
        };
        await sigef.getByText("Pelo CPF da Dona").waitFor();
        await conferir("rural-escolher");
        await justificar(g, "Análise de Risco");
        await enviar.waitFor();
        assert.equal(await enviar.innerText(), "Consultar");
        assert.deepEqual((await g.locator(".pe .precoDados dd").allInnerTexts()).map(t => t.replace(/\s/g, " ")), ["R$ 0,00"]);
        assert.deepEqual(mock.cotacoes.at(-1).fontes, ["sigef_parcelas"]);
        await editar();
        await g.getByText("Pelo Código do Imóvel").click();
        assert.equal(await sigef.getAttribute("aria-pressed"), "false");
        await campo("car").fill(entrada.car);
        await cotar();
        assert.match(await enviar.innerText(), /0,50/);
        assert.deepEqual(mock.cotacoes.at(-1).fontes, ["car_imovel"]);
        await editar();
        await fonte("car_demonstrativo").click();
        await fonte("sncr_ccir").click();
        assert.equal(await enviar.count(), 0);
        await campo("codigo_imovel").fill(entrada.codigo_imovel);
        await campo("uf_sede").selectOption("SP");
        assert.equal(await campo("municipio_sede").inputValue(), "");
        assert.equal(await enviar.count(), 0);
        await campo("municipio_sede").fill(entrada.municipio_sede);
        await g.locator("#porCodigo").evaluate(el => el.scrollIntoView({ block: "start", behavior: "instant" }));
        assert.ok(await g.locator("#porCodigo .pr").isVisible(), "marcar não tira o preço da linha");
        await conferir("rural-codigo");
        await cotar();
        assert.equal(mock.pedidos.length, 0);
        // O cenário usa saldo para os dois produtos CAR e o CCIR da revenda.
        const cotacao = rural.cotacoes[mock.cotacoes.at(-1).fontes.join(",")];
        assert.deepEqual(cotacao.franquia_por_eixo, []);
        assert.equal(await g.locator(".pe .precoAviso strong").innerText(), "A cota de hoje acabou");
        assert.equal(await g.locator(".pe .precoDados").count(), 0);
        assert.match(await g.locator(".pe od-relogio-cota").innerText(), opcoes.reduzir
            ? /^Volta em \d+ h \d+ min \(00:00\)$/ : /^Volta em \d\d:\d\d:\d\d \(00:00\)$/);
        const reais = cotacao.custo_total_reais.toLocaleString("pt-BR", { style: "currency", currency: "BRL" });
        assert.equal((await enviar.innerText()).replace(/\s/g, ""), "Consultaras3peloSaldo," + reais.replace(/\s/g, ""));
        await conferir("rural-justificar");
        assert.ok(mock.ponte.length > 0 && mock.ponte.every(r => r.previa));
        await enviar.click();
        await g.getByText("CCIR Na Fila").waitFor();
        await g.locator(".selosRurais .ok").nth(1).waitFor();
        const [pedido] = mock.pedidos;
        assert.equal(mock.pedidos.length, 1);
        assert.equal(mock.ponte.filter(r => !r.previa).length, 1);
        assert.deepEqual(pedido.fontes, ["car_imovel", "car_demonstrativo", "sncr_ccir"]);
        assert.equal(pedido.total_confirmado, rural.cotacoes[pedido.fontes.join(",")].custo_total_reais);
        assert.equal(pedido.finalidade_sensivel, "Análise de Risco");
        for (const k of ["codigo_imovel", "uf_sede", "municipio_sede", "car"]) assert.equal(pedido.dados_pf[0][k], entrada[k]);
        assert.equal(await g.locator(".selosRurais .ok").count(), 2);
        assert.equal(await g.locator(".varreduraRural circle").count(), 10);
        await g.locator(".varreduraRural .marcado").first().waitFor();
        assert.equal(await g.locator(".varreduraRural").evaluate(el =>
            el.getAnimations({ subtree: true }).some(a => a.animationName === "fecharContorno")), !opcoes.reduzir);
        await conferir("rural-consultando");
        mock.status = lote.parcial;
        await g.getByText("Entra aqui quando chegar").waitFor();
        await g.locator(".contornoCar path[d]").waitFor();
        await g.locator(".cartaoCcir .seloRural.aviso", { hasText: "Na Fila" }).waitFor();
        assert.equal(await g.locator(".etapas [aria-current]").innerText(), "Resultado");
        await g.getByText("Sem Sobreposição").waitFor();
        assert.equal(await g.getByText(/Em [Nn]ome de/).count(), 0);
        await conferir("rural-fila");
        mock.detalhe = lote.resultado;
        mock.status = lote.final;
        await g.getByText("Sítio Boa Vista").waitFor();
        await g.getByText("Em Nome de Marina Teles Andrade").waitFor();
        assert.deepEqual(await conferirCaixa(g), [], "rural");
        await g.getByText("00000123").waitFor();
        assert.equal(await g.getByText("Na Fila").count(), 0);
        assert.equal(await g.locator(".contornoCar .legendaMapa").innerText(), "24,3 ha");
        assert.equal(await g.getByText("Abrir na Ficha").getAttribute("href"), "#perfil/" + pessoaId);
        await g.getByText("Nova Consulta").waitFor();
        await conferir("rural-resultado");
    });
}

async function testarParcelas(opcoes) {
    const casoId = 42;
    await testar(opcoes, dados.lotes.parcelas, { ...tituloRural, casoId }, async ({ g, pilula, conferir, mock }) => {
        await pilula.click();
        const linhas = g.locator("[data-parcela]");
        await linhas.first().waitFor();
        assert.equal(await linhas.count(), 2);
        await conferir("rural-parcelas");
        await linhas.nth(1).click();
        await g.getByText("Fazenda do Lago").waitFor();
        await g.getByText("78,5 ha").waitFor();
        await g.getByText("Ver Todas as Parcelas").click();
        await linhas.first().click();
        await g.getByText("24,3 ha").waitFor();
        assert.equal(await g.locator(".mapaRural, .semSobreposicao").count(), 0);
        await g.getByText("Consultar Detalhes no SIGEF").click();
        const codigo = g.locator("#alvo-0-parcela_codigo");
        await codigo.waitFor();
        assert.equal(await codigo.inputValue(), entrada.parcela_codigo);
        assert.equal(await codigo.isEditable(), false);
        await justificar(g, "Análise de Risco");
        await g.locator("#sendOrder:enabled").waitFor();
        assert.deepEqual(mock.cotacoes.at(-1).fontes, ["sigef_detalhes_parcela"]);
        assert.ok(mock.ponte.length > 0 && mock.ponte.every(r => r.previa && r.caso_id === casoId));
        assert.equal(mock.pedidos.length, 0);
    });
}

async function testarAvulsa(opcoes, chave) {
    await testar(opcoes, dados.lotes[chave], tituloRural, async ({ g, pilula, conferir }) => {
        await pilula.click();
        await g.getByText("Dados do Imóvel").waitFor();
        const mapa = chave === "car";
        assert.equal(await g.locator(".mapaRural").count(), Number(mapa));
        assert.equal(await g.locator(".semSobreposicao").count(), 0);
        if (mapa) {
            const caminho = await g.locator(".contornoCar path").getAttribute("d");
            assert.equal(caminho.split(" ").length, 11);
            assert.doesNotMatch(caminho, /NaN|Infinity/);
            await g.getByText("Itatiba/SP").waitFor();
        }
        if (chave === "sigef" || chave === "detalhe") await g.getByText("Certificada").waitFor();
        if (chave === "detalhe") await g.getByText("Não confirmado").waitFor();
        if (chave === "cafir") await g.getByText("CAFIR", { exact: true }).waitFor();
        await conferir("rural-" + chave);
    });
}


try {
    for (const width of larguras([1440, 390])) for (const tema of temas(["claro", "escuro"])) {
        const opcoes = { width, tema };
        await testarRural(opcoes);
        await testarParcelas(opcoes);
        await testarAvulsa(opcoes, "sigef");
        await testarAvulsa(opcoes, "car");
        console.log("Rural", width, tema, "OK");
    }
    const calmo = { width: 390, tema: "escuro", reduzir: true };
    await testarRural(calmo);
    for (const chave of ["detalhe", "cafir", "ccir"]) await testarAvulsa(calmo, chave);
    // A pílula pode receber o detalhe antes mesmo da primeira interação.
    const sigef = dados.lotes.sigef;
    const incompleto = { ...sigef, resultado: { ...sigef.resultado, rural: null } };
    await testar(calmo, incompleto, tituloRural, async ({ g, pilula }) => {
        await pilula.click();
        await g.getByText("Consulta Concluída").waitFor();
        assert.equal(await g.locator(".resultadoRural").count(), 0);
        await g.getByText("Ver o Resultado Completo").waitFor();
    });
    console.log("Detalhes do SIGEF, CAFIR, CCIR e movimento reduzido OK");
    for (const width of larguras([1440, 390])) for (const tema of temas(["claro", "escuro"])) {
        await testarMatricula({ width, tema });
        console.log("Matrícula", width, tema, "OK");
    }
    await testarMatricula({ width: 390, tema: "claro", reduzir: true });
    for (const detalhe of [mat.resultado, mat.semOnus, mat.andamento, mat.ilegivel]) await existente(detalhe);
    console.log("Leitura existente, sem ônus, em curso, estorno e saldo insuficiente OK");
} finally {
    await browser.close();
}
