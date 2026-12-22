import assert from "node:assert/strict";
import { readFileSync } from "node:fs";
import { chromium } from "./Admin/playwright.mjs";
import { componentes } from "./estudio-componentes.mjs";
import { amostras } from "./estudio-amostras.mjs";

const d = amostras(), pf = d.busca.pessoas[0], base = "/app/investigacao/estudio";
const html = componentes(readFileSync("resources/views/autenticado/investigacao/estudio.blade.php", "utf8"))
    .replace(/{{.*?}}/g, "test").replace('data-saldo="test"', 'data-saldo="150"');
const browser = await chromium.launch({ executablePath: process.env.CHROMIUM_PATH });
const moeda = n => Number(n).toLocaleString("pt-BR", { style: "currency", currency: "BRL" });
const preco = n => moeda(n).replace(/\s/g, "");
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
    const erros = [], pedidos = [], cotacoes = [], ponte = [];
    p.setDefaultTimeout(12000);
    p.on("pageerror", e => erros.push(e.message));
    const lote = sim.lote;
    const alvo = sim.ficha?.p || pf;
    if (lote) {
        const [titulo, simbolo] = nomes[sim.familia];
        const info = { titulo, simbolo, id: lote.final.consulta_lote_id, pessoaId: alvo.id, casoId: sim.casoId, fixa: true, familia: sim.familia,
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
        if (sim.pacote) {
            const pacote = d.lotes.pacote;
            if (pathname === base + "/perfil/" + pf.id && !corpo.somente_locais) {
                const raiz = { id: "alvo", rotulo: pf.nome, documento: pf.documento, tipo_pessoa: "PF", estado: "raiz", nivel: 0 };
                return json({ rede: { raiz: raiz.id, nos: [raiz], arestas: [] }, pessoas: { alvo: pf.id },
                    estado: {}, revisao: 0, caso: sim.casoId, finalidade_lgpd: null });
            }
            if (pathname === "/app/consulta/nova/fontes/executar") {
                pedidos.push(corpo);
                return json({ success: true, consulta_lote_id: pacote.final.consulta_lote_id, redirect_url: pacote.pagina });
            }
            if (pathname === pacote.pagina + "/status") return json(sim.status);
            if (pathname === base + "/consultas/lote/" + pacote.final.consulta_lote_id) return json(sim.detalhe);
        }
        if (pathname === base + "/lista") return json(searchParams.get("modo") === "recentes" ? d.recentes : d.lista);
        if (pathname === base + "/sincronizar") return json(d.sincronizar);
        if (pathname === base + "/consultas" && searchParams.get("modo") === "atalhos") return json(d.atalhos);
        if (pathname === base + "/ficha/" + alvo.id) return json(sim.ficha || d.ficha[alvo.id]);
        const empresa = alvo.documento.length === 14;
        if (pathname === base + "/catalogo/" + alvo.id) return json(sim.catalogo || d.catalogo[empresa ? "PJ" : "PF"]);
        if (pathname === base + "/perfil/" + alvo.id && corpo.somente_locais) return json(d.comEndereco);
        if (pathname === base + "/consultas/alvos" && corpo.pessoas[0].documento === alvo.documento) {
            ponte.push(corpo);
            if (!corpo.previa) return json(empresa ? d.confirmadaEmpresa : d.confirmada);
            return json(empresa ? d.alvosEmpresa : alvo.id === pf.id ? d.alvos : d.semAlvos);
        }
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
        if (cena && process.env.ESTUDIO_CAPTURAS) await p.screenshot({
            path: `${process.env.ESTUDIO_CAPTURAS}/${cena}-${width}x${height}-${tema}.png`, animations: "disabled",
        });
    };
    try {
        await p.goto("http://localhost" + base + (sim.pacote ? "#perfil/" + pf.id : "#inicio"));
        await p.waitForSelector(sim.pacote ? "#pfSummaryConsult" : ".goals");
        if (lote) {
            await p.locator(".pilulas .pil").click();
            await g.locator(".resultadoFamilia").waitFor();
        }
        await roteiro({ p, g, cartao, pedidos, cotacoes, capturar });
        assert.deepEqual(erros, []);
        if (lote && !sim.encadear) assert.deepEqual(pedidos, []);
        if (sim.casoId) {
            assert.ok(ponte.some(r => r.previa));
            assert.equal(ponte.filter(r => !r.previa).length, pedidos.length);
            for (const r of ponte) {
                assert.equal(r.caso_id, sim.casoId);
                assert.equal(r.pessoas[0].id, alvo.id);
            }
        }
    } catch (e) {
        console.error(sim.familia, width, erros, (await g.allInnerTexts()).join("").slice(-820));
        throw e;
    } finally { await p.close(); }
}

function cobranca({ nome, documento } = pf) {
    const lote = structuredClone(d.lotes.avulsos);
    Object.assign(lote.final.rede.alvos[0], { nome, documento });
    Object.assign(lote.resultado.processos[0], { classe: "Ação de Cobrança", papel: "Polo Passivo", valor: moeda(18400) });
    return lote;
}

function fichaComSexo(alvo, sexo) {
    const ficha = structuredClone(d.ficha[alvo.id]);
    ficha.dados.identidade = sexo ? [{ label: "Sexo", valor: sexo, fontes: [{ chave: "investigativa_cpf" }] }] : [];
    return ficha;
}

async function textosCobranca() {
    const homem = d.lista.pessoas.find(p => p.nome === "Pedro Lima");
    const empresa = d.lista.pessoas.find(p => p.documento.length === 14);
    // A mesma Marina sem o campo Sexo também precisa da forma sem pronome.
    const casos = [
        [pf, "Feminino", "Bens em Nome Dela", "Ela é ré numa cobrança de R$ 18.400,00."],
        [homem, "M", "Bens em Nome Dele", "Ele é réu numa cobrança de R$ 18.400,00."],
        [empresa, null, "Bens da Empresa", "A empresa é ré numa cobrança de R$ 18.400,00."],
        [pf, null, "Bens em Nome de Marina", "Marina responde a uma cobrança de R$ 18.400,00."],
    ];
    const textos = [];
    for (const [alvo, sexo] of casos) {
        const ficha = fichaComSexo(alvo, sexo);
        await testar(390, { familia: "processos", lote: cobranca(alvo), ficha }, async ({ cartao, cotacoes, capturar }) => {
            await cartao.waitFor();
            const titulo = await cartao.locator("b").innerText();
            const motivo = await cartao.locator(".apoio").innerText();
            textos.push([titulo, motivo.replaceAll("\u00a0", " ")]);
            assert.equal(cotacoes[0].dados_pf[0].documento, alvo.documento);
            for (const tema of ["claro", "escuro"]) await capturar(null, tema);
        });
    }
    assert.deepEqual(textos, casos.map(([, , titulo, motivo]) => [titulo, motivo]));
    console.log("Cobrança para mulher, homem, empresa e ficha sem sexo informado OK");
}

async function regras() {
    for (const width of [1440, 390]) {
        const sim = { familia: "processos", lote: cobranca(), ficha: fichaComSexo(pf, "F") };
        await testar(width, sim, async ({ g, cartao, capturar, cotacoes, pedidos }) => {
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
        await testar(1440, { familia: "localizar", lote: d.lotes.localizar, casoId: 42, encadear: cobranca(), catalogo, mudou },
            async ({ cartao, g, pedidos, p }) => {
                await cartao.locator("button").click();
                await g.getByRole("button", { name: "Cobrança de Dívida" }).click();
                await g.locator("#sendOrder:enabled").click();
                await cartao.getByText("Bens em Nome de Marina").waitFor();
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

async function pacote(width) {
    const lote = d.lotes.pacote;
    const sim = { pacote: true, casoId: 42, ficha: d.jaTem, status: structuredClone(lote.emCurso), detalhe: lote.andamento };
    const fonte = (r, chave) => r.rede.alvos[0].fontes.find(f => f.chave === chave);
    const credito = "credito_score_pf";
    Object.assign(fonte(sim.status, credito), { estado: "aguardando_retorno", label: "Nova tentativa automática" });
    Object.assign(fonte(sim.status, "pgfn_devedores"), { estado: "consultando" });
    await testar(width, sim, async ({ p, g, pedidos, capturar, cartao }) => {
        await p.click("#pfSummaryConsult");
        await g.locator('[data-motivo="0"]').click();
        const enviar = g.locator("#sendOrder:enabled");
        await enviar.waitFor();
        assert.match(await enviar.innerText(), /^Consultar as 3, R\$/);
        await enviar.evaluate(b => { b.click(); b.click(); });
        const grupo = familia => g.locator('[data-grupo="' + familia + '"]');
        const selo = familia => grupo(familia).locator(".seloPacote");
        await g.locator(".topoPacote", { hasText: "1 de 3 Prontas" }).waitFor();
        assert.equal(pedidos.length, 1);
        assert.deepEqual(pedidos[0].fontes, [...imoveis, "protestos", "pgfn_devedores", "pge_sp_divida_ativa", credito]);
        assert.equal(await g.locator(".topoPacote h3").innerText(), "Pacote para Cobrança de Dívida");
        assert.equal(await g.locator(".familiasPacote progress").count(), 3);
        assert.equal(await selo("bens").innerText(), "2 Imóveis e 2 Empresas");
        assert.equal(await selo("dividas").innerText(), "Consultando");
        assert.equal(await selo("credito").innerText(), "Na Fila");
        assert.equal(await grupo("bens").locator("progress").evaluate(e => e.value), 1);
        assert.equal(await grupo("dividas").locator("progress").evaluate(e => e.value), 1 / 3);
        assert.equal(await grupo("credito").locator("progress").getAttribute("value"), null);
        const barra = grupo("credito").locator("progress");
        assert.equal(await barra.evaluate(b => b.getAnimations().length), 0);
        await p.emulateMedia({ reducedMotion: "no-preference" });
        assert.ok(await barra.evaluate(b => b.getAnimations().some(a => a.animationName === "barraPacote")));
        await p.emulateMedia({ reducedMotion: "reduce" });
        assert.equal(await g.locator(".dicaPacote").innerText().then(t => t.trim()),
            "Cada família entra no quadro e na ficha assim que fica pronta. Pode fechar.");
        assert.equal(await g.locator(".notaFecharPacote").innerText(), "Pode Fechar: Avisamos Quando as 3 Terminarem");
        assert.equal(await g.getByText("Abrir em Tela Cheia").getAttribute("href"), lote.pagina);
        for (const tema of ["claro", "escuro"]) await capturar("02-consultando", tema);
        await g.locator('[data-a="close"]').click();
        await g.waitFor({ state: "detached" });
        const guardado = await p.evaluate(() => Object.entries(sessionStorage).filter(([k]) => k.startsWith("estudio:lote:")));
        assert.equal(guardado.length, 1);
        assert.equal(JSON.parse(guardado[0][1]).casoId, sim.casoId);
        assert.doesNotMatch(guardado[0][1], /Cobrança|Marina|52998224725|matricula|total_confirmado|pedido_busca/i);
        sim.status = structuredClone(lote.final);
        sim.detalhe = lote.resultado;
        // A rede continua pendente mesmo quando o lote comum consta como finalizado.
        Object.assign(fonte(sim.status, credito), { estado: "aguardando_retorno", quantidade: null, desfecho: null });
        await p.reload();
        await p.locator(".pilulas .pil").click();
        await g.locator(".topoPacote", { hasText: "2 de 3 Prontas" }).waitFor();
        assert.equal(await g.locator(".topoPacote h3").innerText(), "Pacote para Cobrança de Dívida");
        assert.equal((await selo("dividas").innerText()).replace(/\s/g, ""), preco(lote.resultado.resumo.total_aberto));
        assert.equal(await selo("credito").innerText(), "Na Fila");
        assert.doesNotMatch(await g.innerText(), /Score 612/);
        fonte(sim.status, credito).estado = "em_emissao";
        await grupo("credito").getByText("Espera Longa").waitFor();
        sim.status = lote.final;
        await grupo("credito").getByText("Score 612").waitFor();
        assert.equal(await g.locator(".topoPacote .apoio").innerText(), "As 3 Prontas");
        assert.equal(pedidos.length, 1);
        console.log("Pacote, fila, retomada e três respostas em momentos diferentes", width, "OK");
        const resumo = g.locator(".resumoPacote");
        const bloco = familia => resumo.locator('[data-resumo="' + familia + '"]');
        const linhas = resumo.locator("[data-abrir-grupo]");
        await resumo.waitFor();
        await cartao.waitFor();
        assert.equal(await resumo.locator("h3").innerText(), "Resumo para Cobrança de Dívida");
        assert.match(await resumo.locator(".topoPacote .apoio").innerText(), /Bens, Dívidas e Crédito de Marina Teles Andrade/);
        assert.equal(await bloco("bens").locator("dd").first().innerText(), "2 em SP e PR");
        assert.equal(await bloco("bens").locator("dd").last().innerText(), "2");
        assert.equal(await bloco("dividas").locator(".seloPacote").innerText(), "Atenção");
        assert.equal((await bloco("dividas").locator("dd").first().innerText()).replace(/\s/g, ""), preco(lote.resultado.resumo.total_aberto));
        assert.equal(await bloco("dividas").locator("dd").last().innerText(), "2");
        assert.deepEqual(await bloco("credito").locator("dd").allInnerTexts(), ["612, Médio", "Não Consultada"]);
        assert.equal(await linhas.count(), 3);
        assert.equal(await cartao.locator("b").innerText(), "Pedir as 2 Matrículas");
        await g.locator(".corpo .proximoPasso").getByText("Certidão do Protesto").waitFor();
        assert.equal(await g.locator(".proximoPasso").count(), 2);
        assert.equal(await g.getByText("Abrir na Ficha").getAttribute("href"), "#perfil/" + pf.id);
        for (const tema of ["claro", "escuro"]) await capturar("03-resultado", tema);
        await g.locator(".corpo").evaluate(c => { c.scrollTop = c.scrollHeight; });
        for (const tema of ["claro", "escuro"]) await capturar("04-abrir-resultados", tema);
        const corpo = await g.locator(".corpo").boundingBox();
        const primeira = await linhas.first().boundingBox();
        assert.ok(primeira.y >= corpo.y, "A primeira família precisa caber na lista ao fim da rolagem");
        for (const [familia, seletor] of [["bens", ".listaImoveis"], ["dividas", ".dividaAberta"], ["credito", ".dadosScore"]]) {
            const abrir = resumo.locator('[data-abrir-grupo="' + familia + '"]');
            await abrir.click();
            await g.locator(".resultadoFamilia").locator(seletor).first().waitFor();
            if (familia === "credito") {
                const score = g.locator(".resultadoCredito .dadosScore");
                assert.equal(await score.locator("[data-total]").innerText(), "612");
                assert.equal(await score.locator(".seloCredito").innerText(), "Médio");
            }
            assert.equal(await g.locator(".resultadoCompleto").getAttribute("href"), lote.pagina);
            await g.locator('[data-a="back"]').click();
            await resumo.waitFor();
            assert.ok(await abrir.evaluate(b => document.activeElement === b));
        }
        assert.equal(pedidos.length, 1);
        await g.getByRole("button", { name: "Nova Consulta", exact: true }).click();
        await g.getByText("Para que é esta investigação?").waitFor();
        await g.locator('[data-a="close"]').click();
        await g.waitFor({ state: "detached" });

        // O histórico guarda a referência a um lote, não o conteúdo do resumo.
        sim.ficha = structuredClone(d.comProtestos);
        sim.ficha.dados.historico = [{ ...sim.ficha.dados.historico[0], chave: "protestos", origem: "Protestos",
            estado: "Consultado", detalhes_url: lote.pagina + "?fonte=protestos" }];
        sim.detalhe = structuredClone(lote.resultado);
        sim.detalhe.credito.renda = { fonte: "renda_presumida", faixa: "R$ 6.800 a R$ 8.400" };
        if (width === 390) {
            const vazio = d.lotes.dividasVazio;
            sim.status = structuredClone(lote.final);
            for (const f of vazio.final.rede.alvos[0].fontes) Object.assign(fonte(sim.status, f.chave), f);
            sim.detalhe.dividas = vazio.resultado.dividas;
            Object.assign(sim.detalhe.resumo, { dividas: 0, credores: 0, total_aberto: null });
        }
        await p.reload();
        await p.click("#allSources");
        await g.locator('[data-mode="past"]').click();
        await g.locator('.sourceOpen[data-fonte="protestos"]').click();
        await resumo.waitFor();
        assert.equal(await bloco("credito").locator("dd").last().innerText(), "R$ 6.800 a R$ 8.400");
        if (width === 390) {
            assert.equal(await bloco("dividas").locator(".seloPacote").innerText(), "Nada Encontrado");
            assert.equal(await resumo.locator(".vermelho").count(), 0);
        }
        assert.equal(await p.locator(".pil").count(), 0);
        assert.equal(pedidos.length, 1);
        console.log("Resumo, resultados individuais e reabertura pelo histórico", width, "OK");
    });
}

try {
    await textosCobranca();
    for (const width of [1440, 390]) await pacote(width);
    await regras();
} finally { await browser.close(); }
