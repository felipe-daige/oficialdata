import { larguras, temas } from "./cenarios.mjs";
import assert from "node:assert/strict";
import { readFileSync } from "node:fs";
import { chromium } from "./Admin/playwright.mjs";
import { conferirTamanhoFixo, abrirNovaConsultaFicha, consultarNaCategoria, componentes, justificar } from "./estudio-componentes.mjs";
import { amostras } from "./estudio-amostras.mjs";

const dados = amostras();
const pf = dados.busca.pessoas[0];
const pj = dados.lista.pessoas.find(p => p.documento.length === 14);
const base = "/app/investigacao/estudio";
const html = componentes(readFileSync("resources/views/autenticado/investigacao/estudio.blade.php", "utf8"))
    .replace(/{{.*?}}/g, "test").replace('data-saldo="test"', 'data-saldo="150"');
const motivos = ["Cobrança de Dívida", "Localizar Parte de Processo", "Análise de Risco", "Outro"];
const quod = "cadastro_quod", nacional = "busca_processual_nacional";
const bens = ["pesquisa_previa_bens", "participacao_societaria"];
const dividas = ["protestos", "pgfn_devedores", "pge_sp_divida_ativa"];
const credito = "credito_score_pf";
const pacote = [...bens, ...dividas, credito];
const tipo = p => p.id === pf.id ? "PF" : "PJ";
const chaves = fontes => [...fontes].sort().join(",");
const browser = await chromium.launch({ executablePath: process.env.CHROMIUM_PATH });

async function cenario(width, falhaNacional = false) {
    const height = width === 390 ? 844 : 900;
    const page = await browser.newPage({ viewport: { width, height }, hasTouch: width === 390, reducedMotion: "reduce" });
    page.setDefaultTimeout(20000);
    const erros = [], pedidos = [], cotacoes = [], leituras = new Set();
    const sim = { jaTem: true, perfil: null, caso: null };
    const livre = 'Auditoria do contrato <A> & "B"';
    const finalidades = new Map([[7, motivos[0]], [8, livre], [9, null]]);
    page.on("pageerror", e => erros.push(e.message));
    await page.route("**/*", async route => {
        const req = route.request();
        const { pathname, hostname } = new URL(req.url());
        const json = obj => route.fulfill({ json: obj });
        if (hostname !== "localhost") {
            erros.push("Acesso externo " + hostname);
            return route.abort();
        }
        if (pathname === base) return route.fulfill({ contentType: "text/html", body: html });
        if (/^\/(js|css|images|binary_files)\//.test(pathname)) return route.fulfill({ path: "public" + pathname });
        if (pathname === "/favicon.ico") return route.abort();
        const body = req.postDataJSON();
        const p = pathname.endsWith("/" + pj.id) ? pj : pf;
        if (pathname === base + "/ficha/" + p.id) {
            const f = structuredClone(dados.ficha[p.id]);
            if (p === pf && sim.jaTem) f.dados.historico = dados.jaTem.dados.historico;
            return json(f);
        }
        if (pathname === base + "/perfil/" + p.id && req.method() === "POST") {
            if (body.somente_locais) return json(p === pf ? dados.comEndereco : dados.perfil[p.id]);
            const caso = body.caso ?? (p === pj ? 10 : null);
            if (p === pf && caso !== sim.caso) erros.push("Caso incorreto na leitura do perfil");
            const raiz = { id: "alvo", rotulo: p.nome, documento: p.documento, tipo_pessoa: tipo(p), estado: "raiz", nivel: 0 };
            return json({
                rede: { raiz: raiz.id, nos: [raiz], arestas: [] }, pessoas: { alvo: p.id }, estado: {}, revisao: 0,
                caso, finalidade_lgpd: p === pj ? "Análise de risco" : finalidades.get(caso) ?? null,
            });
        }
        if (pathname === base + "/catalogo/" + p.id) return json(dados.catalogosPacote[sim.perfil] || dados.catalogo[tipo(p)]);
        if (pathname === base + "/consultas/alvos") {
            // A prévia da gaveta vai só com o id da ficha. A confirmação leva o documento.
            const [pedida] = body.pessoas;
            const empresa = pedida.documento ? pedida.documento === pj.documento : pedida.id === pj.id;
            assert.equal(body.pessoas[0].id, empresa ? pj.id : pf.id);
            assert.equal(body.caso_id ?? null, empresa ? 10 : sim.caso ?? null);
            if (body.previa) return json(empresa ? dados.alvosEmpresa : dados.alvos);
            return json(empresa ? dados.confirmadaEmpresa : dados.confirmada);
        }
        if (pathname === "/app/consulta/nova/fontes/calcular-custo") {
            cotacoes.push(body);
            // Usar o JSON integral do controller para esta seleção, inclusive no pedido misto.
            const respostas = [...(sim.perfil ? [dados.pacotes[sim.perfil]] : []),
                ...Object.values(dados.pacotes), ...Object.values(dados.precos)];
            // Dívidas abre com as três essenciais marcadas. O teste deixa só Protestos, e esse preço de passagem não é conferido.
            if (chaves(body.fontes) === chaves(["pgfn_devedores", "cadin_nacional", "protestos"]))
                return json(respostas.find(c => chaves(Object.keys(c.precos_por_fonte_reais)) === "protestos"));
            const cotacao = respostas.find(c => chaves(Object.keys(c.precos_por_fonte_reais)) === chaves(body.fontes));
            if (cotacao) return json(cotacao);
            erros.push("Sem amostra para " + body.fontes);
            return route.abort();
        }
        const lote = dados.lotes.pacote;
        if (pathname === "/app/consulta/nova/fontes/executar") {
            pedidos.push(body);
            const busca = falhaNacional ? { busca_nacional_lote_ids: [], aviso: "Busca processual nacional não iniciada em 1 alvo(s)." }
                : body.fontes.includes(nacional) ? { busca_nacional_lote_ids: [dados.lotes.processos.final.consulta_lote_id] } : {};
            return json({ success: true, consulta_lote_id: lote.final.consulta_lote_id, redirect_url: lote.pagina, ...busca });
        }
        for (const parte of [lote, dados.lotes.processos]) {
            if (pathname === parte.pagina + "/status") {
                leituras.add(parte.final.consulta_lote_id);
                return json(parte.emCurso);
            }
            if (pathname === base + "/consultas/lote/" + parte.final.consulta_lote_id) return json(parte.andamento);
        }
        // A ficha marca a primeira visita ao abrir.
        if (req.method() === "PUT" && pathname === base + "/perfil/" + p.id && body?.visita) return json({ ok: true });
        // O básico da ficha tem teste próprio: estudio-ficha-identidade.mjs.
        if (/\/alvos\/\d+\/identidade$/.test(pathname)) return json({ falta: [] });
        erros.push(req.method() + " " + pathname);
        return route.abort();
    });
    const g = page.locator("dialog.gaveta[open]");
    const motivo = i => g.locator('[data-motivo="' + i + '"]');
    const familia = k => g.locator('[data-familia="' + k + '"]');
    const enviar = g.locator("#sendOrder");
    // A gaveta guarda o catálogo da pessoa por 2 minutos. Quando a amostra muda
    // sem envio nem fim de lote, o acervo avisa a mudança.
    const mudou = () => page.evaluate(() => window.estudioAcervo.alvos.alterou());
    const abrir = async () => {
        await abrirNovaConsultaFicha(page);
        await g.getByText("Para que é esta investigação?").waitFor();
    };
    const fechar = async () => {
        await g.locator('[data-a="close"]').click();
        await g.waitFor({ state: "detached" });
    };
    const marcadas = async (...esperadas) => {
        await g.locator("#direct").waitFor();
        assert.deepEqual(await g.locator('.op[aria-pressed="true"]').evaluateAll(bs =>
            bs.map(b => b.dataset.familia)), esperadas);
    };
    const conferir = async (i, fontes) => {
        await g.locator("#sendOrder:enabled").waitFor();
        assert.deepEqual(erros, []);
        assert.equal(await g.locator(".motivos.compactos button").count(), 4);
        assert.equal(await motivo(i).getAttribute("aria-pressed"), "true");
        assert.deepEqual(cotacoes.at(-1).fontes, fontes);
        assert.equal(cotacoes.at(-1).finalidade_sensivel, motivos[i]);
        assert.match(await enviar.innerText(), /^Consultar/);
    };
    const captura = async (nome, tema) => {
        await page.mouse.move(0, 0);
        await page.evaluate(() => document.fonts.ready);
        assert.ok(await g.evaluate(el => document.documentElement.scrollWidth <= innerWidth &&
            [el, el.querySelector(".corpo"), el.querySelector(".pe"), ...el.querySelectorAll(".op, .motivos button")]
                .every(e => e.scrollWidth <= e.clientWidth + 1) && el.getBoundingClientRect().bottom <= innerHeight + 1),
        await g.innerText());
        if (process.env.ESTUDIO_CAPTURAS) await page.screenshot({
            path: process.env.ESTUDIO_CAPTURAS + "/" + nome + "-" + width + "x" + height + "-" + tema + ".png",
            animations: "disabled",
        });
    };
    try {
        await page.goto("http://localhost" + base + "#perfil/" + pf.id);
        await page.locator(".pfOffers[data-loaded]").waitFor({ state: "attached" });
        if (falhaNacional) {
            await abrir();
            await motivo(0).click();
            await familia("processos").click();
            await conferir(0, [...pacote, nacional]);
            await enviar.click();
            await g.locator('[aria-current="step"]', { hasText: "Consultando" }).waitFor();
            assert.match(await page.locator("#toast").innerText(), /Busca processual nacional não iniciada/);
            const salvo = await page.evaluate(id => JSON.parse(sessionStorage.getItem(
                "estudio:lote:" + document.body.dataset.account + ":" + id)), dados.lotes.pacote.final.consulta_lote_id);
            assert.equal(salvo.nacional, false);
            assert.deepEqual(salvo.pacote.map(g => g.familia), ["bens", "dividas", "credito"]);
            assert.equal(salvo.fontes.length, pacote.length);
            assert.equal(pedidos.length, 1);
            assert.deepEqual(erros, []);
            console.log("Aviso da Busca Nacional e acompanhamento só do lote comum", width, "OK");
            return;
        }
        for (const tema of temas(["claro", "escuro"])) {
            if (tema === "escuro") await page.locator("#theme").evaluate(b => b.click());
            assert.equal(await page.locator("body").evaluate(b => b.classList.contains("dark")), tema === "escuro");
            sim.perfil = "plano";
            await mudou();
            const antes = cotacoes.length;
            await abrir();
            assert.deepEqual(await g.locator(".motivos b").allTextContents(), motivos);
            assert.equal(await g.locator(".motivos svg").count(), 4);
            assert.equal(await g.locator(".pe").innerText(), "Escolha o Motivo");
            assert.ok(await g.getByRole("button", { name: "Escolha o Motivo" }).isDisabled());
            await captura("01-motivo", tema);
            assert.equal(cotacoes.length, antes);

            await motivo(0).click();
            await marcadas("bens", "dividas", "credito");
            await conferir(0, pacote);
            assert.equal(cotacoes.length, antes + 1);
            const salva = familia("localizar");
            assert.ok(await salva.isDisabled());
            assert.match(await salva.innerText(), /Consultado em 21\/12\/2026\s+Já Tem/);
            assert.equal(await familia("processos").getAttribute("aria-pressed"), "false");
            assert.equal(await g.locator("#marcadas, #total").count(), 0);
            assert.match(await enviar.innerText(), /^Consultar as 3, R\$\s11,62$/);
            assert.match(await g.locator(".precoDados").innerText(), /Consultas\s+3 Escolhidas\s+Gasto Agora\s+R\$\s11,62/);
            // Com cartório na seleção, a nota diz que o valor já inclui o que ele cobra.
            assert.equal(await g.locator(".precoNota").innerText(), "O Valor Inclui o que o Cartório Cobra");
            assert.match(await familia("bens").locator(".pr").innerText(), /R\$\s11,62/);
            // No celular o período fica só na dica do selo.
            assert.equal(await familia("dividas").locator(".pr").innerText(), width <= 760 ? "Na Cota\n0/25" : "Na Cota\n0/25\nno Mês");
            await captura("02-pacote", tema);
            await fechar();

            sim.perfil = "esgotada";
            await mudou();
            await abrir();
            await motivo(0).click();
            await conferir(0, pacote);
            assert.equal(await g.locator("#direct").getAttribute("data-estado"), "cota");
            assert.match(await g.locator(".precoAviso").innerText(), /A cota de hoje acabou/);
            assert.match(await enviar.innerText(), /^Consultar as 3 pelo Saldo, R\$\s12,12$/);
            await fechar();

            sim.perfil = "saldo";
            await mudou();
            await abrir();
            await motivo(0).click();
            await g.locator('#direct[data-estado="saldo"]').waitFor();
            await g.locator("#pixPedido").waitFor();
            assert.ok(await enviar.isHidden());
            assert.match(await g.locator(".precoAviso").innerText(), /Faltam R\$\s33,30/);
            await captura("03-saldo", tema);
            assert.ok(await g.evaluate(el => el.querySelector(".precoAviso").getBoundingClientRect().top
                >= el.querySelector(".corpo").getBoundingClientRect().bottom));
            await g.getByRole("button", { name: /^Tirar Bens/ }).click();
            await marcadas("dividas", "credito");
            await conferir(0, [...dividas, credito]);
            await conferirTamanhoFixo(g);
            erros.length = 0; // As combinações do teste de tamanho não têm amostra de preço.
            await fechar();
            sim.perfil = null;
        }

        const selecionarCaso = async id => {
            sim.caso = id;
            await page.evaluate(caso => history.replaceState({ caso }, ""), id);
            await page.reload();
            await page.locator(".pfOffers[data-loaded]").waitFor({ state: "attached" });
        };
        await selecionarCaso(7);
        await abrirNovaConsultaFicha(page);
        await marcadas("bens", "dividas", "credito");
        await conferir(0, pacote);
        assert.equal(await g.getByText("Para que é esta investigação?").count(), 0);
        await fechar();
        const bloco = g.locator("#motivoCaso");
        for (const tema of temas(["claro", "escuro"])) {
            if (await page.locator("body").evaluate(b => b.classList.contains("dark")) !== (tema === "escuro"))
                await page.locator("#theme").evaluate(b => b.click());
            await consultarNaCategoria(page, "processos", [nacional]);
            await g.locator("#sendOrder:enabled").waitFor();
            assert.equal(await bloco.locator("b").innerText(), motivos[0]);
            assert.equal(await bloco.locator(".apoio").innerText(), "Motivo do Caso");
            assert.equal(cotacoes.at(-1).finalidade_sensivel, motivos[0]);
            assert.deepEqual(cotacoes.at(-1).fontes, [nacional]);
            assert.ok(await g.locator("#justificar").isHidden());
            await captura("04-motivo-do-caso", tema);
            await bloco.getByRole("button", { name: "Trocar" }).click();
            assert.ok(await enviar.isDisabled());
            await justificar(g, motivos[2]);
            await g.locator("#sendOrder:enabled").waitFor();
            assert.equal(cotacoes.at(-1).finalidade_sensivel, motivos[2]);
            await fechar();
        }
        // A troca só vale no formulário aberto. Outra linha recebe de novo o motivo do caso.
        await consultarNaCategoria(page, "dividas", ["protestos"]);
        await g.locator("#sendOrder:enabled").waitFor();
        assert.equal(await bloco.locator("b").innerText(), motivos[0]);
        assert.equal(cotacoes.at(-1).finalidade_sensivel, motivos[0]);
        await fechar();

        await selecionarCaso(8);
        await abrirNovaConsultaFicha(page);
        await marcadas();
        assert.equal(await motivo(3).getAttribute("aria-pressed"), "true");
        assert.equal(await g.locator("#why").inputValue(), livre);
        await g.getByRole("button", { name: "Voltar", exact: true }).click();
        await g.getByRole("button", { name: "Escolher Várias Famílias" }).click();
        await marcadas();
        assert.equal(await familia("rural").count(), 0);
        assert.equal(await g.locator("#why").inputValue(), livre);
        // Bens e Vínculos incluem participação societária. A fonte só entra uma vez.
        await g.locator("#options").evaluate(el => {
            for (const chave of ["bens", "vinculos"]) el.querySelector('[data-familia="' + chave + '"]').click();
        });
        await g.locator("#sendOrder:enabled").waitFor();
        assert.deepEqual(cotacoes.at(-1).fontes, [...bens, "investigativa_cpf"]);
        assert.equal(cotacoes.at(-1).finalidade_sensivel, livre);
        await fechar();
        await consultarNaCategoria(page, "dividas", ["protestos"]);
        await g.locator("#sendOrder:enabled").waitFor();
        assert.equal(await bloco.locator("b").innerText(), livre);
        assert.equal(await bloco.locator("b *").count(), 0);
        assert.equal(cotacoes.at(-1).finalidade_sensivel, livre);
        await fechar();

        await selecionarCaso(9);
        await abrir();
        await fechar();
        await consultarNaCategoria(page, "dividas", ["protestos"]);
        await g.locator("#sendOrder:enabled", { hasText: "Continuar" }).waitFor();
        assert.equal(await bloco.count(), 0);
        assert.equal(await g.locator(".etapas li").count(), 4);
        await fechar();
        assert.equal(pedidos.length, 0);
        assert.deepEqual(erros, []);
        console.log("Caso, troca local, texto livre e sem finalidade", width, "OK");

        sim.jaTem = false;
        await selecionarCaso(null);
        await abrir();
        await motivo(0).click();
        await marcadas("localizar", "bens", "dividas", "credito");
        await conferir(0, [quod, ...pacote]);
        await motivo(1).click();
        await marcadas("localizar", "processos");
        await conferir(1, [quod, nacional]);
        await motivo(2).click();
        await marcadas("certidoes", "processos", "dividas", "credito");
        await g.locator('#direct[data-estado="dados"]').waitFor();
        assert.ok(await enviar.isDisabled());
        assert.match(await enviar.innerText(), /Preencha a Data/);
        assert.equal(await g.locator("[data-campos] h3").innerText(), "A Certidão Federal pede 1 dado");
        await g.locator("#alvo-0-birthdate").fill("1985-10-10");
        await conferir(2, ["cnd_federal", "cndt", nacional, ...dividas, credito]);
        await motivo(3).click();
        await g.locator(".objetivos").waitFor();
        assert.equal(await g.locator("[data-goal]").count(), 7);
        await g.locator("[data-goal=rural]").waitFor();
        await g.getByRole("button", { name: "Escolher Várias Famílias" }).click();
        await marcadas();
        assert.equal(await familia("rural").count(), 0);
        assert.ok(await enviar.isDisabled());
        await familia("localizar").click();
        await g.locator("#why").fill("Localização para citação");
        await g.locator("#sendOrder:enabled").waitFor();
        assert.deepEqual(cotacoes.at(-1).fontes, [quod]);
        assert.equal(cotacoes.at(-1).finalidade_sensivel, "Localização para citação");
        await fechar();

        // A empresa não exige nascimento, não tem UF e usa o score de CNPJ.
        await page.goto("http://localhost" + base + "#perfil/" + pj.id);
        await page.locator(".pfIdentity h1", { hasText: "Horizonte" }).waitFor({ state: "attached" });
        await abrirNovaConsultaFicha(page);
        await marcadas("certidoes", "processos", "dividas", "credito");
        await g.locator("#sendOrder:enabled").waitFor();
        assert.deepEqual(cotacoes.at(-1).fontes, ["cnd_federal", "cndt", nacional, ...dividas.slice(0, 2), "credito_score_pj"]);
        assert.equal(cotacoes.at(-1).finalidade_sensivel, "Análise de risco");
        assert.equal(await g.locator("#alvo-0-birthdate").count(), 0);
        await fechar();

        sim.jaTem = true;
        await page.goto("http://localhost" + base + "#perfil/" + pf.id);
        await page.reload();
        await abrir();
        await motivo(0).click();
        await conferir(0, pacote);
        assert.match(await enviar.innerText(), /^Consultar as 3, R\$\s63,30$/);
        const estado = g.locator("#alvo-0-uf");
        assert.equal(await estado.inputValue(), "SP");
        await estado.selectOption("PR");
        await conferir(0, [...bens, ...dividas.slice(0, 2), credito]);
        assert.equal(cotacoes.at(-1).dados_pf[0].uf, "PR");
        assert.doesNotMatch(await familia("dividas").innerText(), /SP/);
        assert.match(await familia("bens").locator(".pr").innerText(), /R\$\s68,59/);
        await estado.selectOption("SP");
        await familia("processos").click();
        await conferir(0, [...pacote, nacional]);
        assert.match(await enviar.innerText(), /^Consultar as 4, R\$\s67,20$/);
        // Um ou dois lotes do mesmo envio ficam numa única gaveta.
        const misto = width === 1440;
        if (!misto) {
            await familia("processos").click();
            await conferir(0, pacote);
        }
        assert.equal(pedidos.length, 0);
        await enviar.evaluate(b => { b.click(); b.click(); });
        await g.locator('[aria-current="step"]', { hasText: "Consultando" }).waitFor();
        // Uma família de cada vez: Bens pronta em cima, Dívidas no palco e o resto na fila.
        await g.locator('.linhaSequencia.pronta[data-grupo="bens"] .seloPacote', { hasText: "2 Imóveis e 2 Empresas" }).waitFor();
        await g.locator('.palco[data-grupo="dividas"] .passo[data-tela="processando:dividas"]').waitFor();
        assert.equal(await g.locator(".linhaSequencia, .palco").count(), misto ? 4 : 3);
        assert.deepEqual(leituras, new Set([dados.lotes.pacote.final.consulta_lote_id,
            ...(misto ? [dados.lotes.processos.final.consulta_lote_id] : [])]));
        assert.equal(page.url(), "http://localhost" + base + "#perfil/" + pf.id);
        assert.equal(pedidos.length, 1);
        const total = misto ? dados.pacotes.comProcessos.total_lote_reais : dados.pacotes.jaTem.custo_total_reais;
        assert.deepEqual(pedidos[0], { ...cotacoes.at(-1), total_confirmado: total });
        assert.equal(pedidos[0].pedido_busca, misto ? undefined : pedidos[0].tab_id);
        assert.deepEqual(erros, []);
        console.log("Motivos, famílias, cotação, saldo e envio único", width, "OK");
    } catch (e) {
        console.error(erros, await g.count() ? await g.innerText() : await page.title(), cotacoes.at(-1));
        throw e;
    } finally {
        await page.close();
    }
}

try {
    for (const width of larguras([1440, 390])) await cenario(width);
    await cenario(820, true);
} finally {
    await browser.close();
}
