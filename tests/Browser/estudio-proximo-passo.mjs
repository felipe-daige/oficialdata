import { larguras, temas } from "./cenarios.mjs";
import assert from "node:assert/strict";
import { readFileSync } from "node:fs";
import { chromium } from "./Admin/playwright.mjs";
import { abrirNovaConsultaFicha, abrirCategoriaFicha, abrirOfertasFicha, componentes, separadoresVisiveis, justificar } from "./estudio-componentes.mjs";
import { amostras } from "./estudio-amostras.mjs";

const d = amostras(), pf = d.busca.pessoas[0], base = "/app/investigacao/estudio";
const html = componentes(readFileSync("resources/views/autenticado/investigacao/estudio.blade.php", "utf8"))
    .replace(/{{.*?}}/g, "test").replace('data-saldo="test"', 'data-saldo="150"');
const browser = await chromium.launch({ executablePath: process.env.CHROMIUM_PATH });
const moeda = n => Number(n).toLocaleString("pt-BR", { style: "currency", currency: "BRL" });
const preco = n => moeda(n).replace(/\s/g, "");
const ordenar = xs => [...xs].sort().join(",");
const nomes = {
    localizar: ["Contatos", "pin"], processos: ["Processos", "processo"], dividas: ["Dívidas e Protestos", "wallet"],
    certidoes: ["Certidões", "certificate"], bens: ["Bens", "home"],
    matricula: ["Matrícula do Imóvel", "registro"], rural: ["Imóvel Rural", "rural"],
    vinculos: ["Vínculos", "rede"], credito: ["Crédito e Renda", "report"],
};
const imoveis = ["pesquisa_previa_bens", "participacao_societaria"];
// Tela por pessoa do lote (formato de ResultadoPorPessoa): Marina, sem pontos de atenção.
const porPessoa = id => ({
    lote: { id, numero: String(id), criado_em: "2026-12-24T15:00:00-03:00", final: true, pessoas: 1, fontes: 1, achados: 0,
        manchete: "Nada de atenção", falhas: 0, apoio: `Consulta nº ${id}, 1 pessoa, 1 fonte` },
    pessoas: [{ chave: "p:" + pf.id, pessoa_id: pf.id, documento: pf.documento, pj: false, nome: pf.nome, rotulo: null, nivel: "limpo",
        veredito: "Nada de atenção", achados: [], contagem: { fontes: 1, achados: 0, sem_resposta: 0 },
        assuntos: [{ chave: "protestos", titulo: "Protestos", fontes: [{ chave: "protestos", nome: "Protestos em Cartório",
            orgao: "Cartórios de Protesto (CENPROT)", logo: null, estado: "Nada Consta", tom: "ok", fato: "Nada Consta", frase: "",
            data: "2026-12-24", comprovante_url: null, resultado_id: 9001, linhas: [], itens: [] }] }] }],
});
const tribunais = ["tjsp_esaj_primeiro_grau", "tjsp_esaj_segundo_grau"];

async function testar(width, sim, roteiro) {
    const height = width === 390 ? 844 : 900;
    const p = await browser.newPage({ viewport: { width, height }, hasTouch: width === 390, reducedMotion: "reduce" });
    const erros = [], pedidos = [], cotacoes = [], cadastros = [], ponte = [];
    p.setDefaultTimeout(12000);
    p.on("pageerror", e => erros.push(e.message));
    const lote = sim.lote;
    const alvo = sim.ficha?.p || pf;
    if (sim.familia === "vinculos") await p.addInitScript(() => {
        addEventListener("hashchange", e => {
            if (location.hash.startsWith("#perfil/")) e.stopImmediatePropagation();
        }, true);
    });
    if (lote) {
        const [titulo, simbolo] = nomes[sim.familia];
        const info = { titulo, simbolo, id: lote.final.consulta_lote_id, pessoaId: alvo.id, casoId: sim.casoId, fixa: true,
            familia: sim.familia, origemBens: sim.origemBens,
            fontes: lote.final.rede.alvos[0].fontes.map(f => f.nome) };
        await p.addInitScript(info => {
            const chave = "estudio:lote:test:" + info.id;
            if (!sessionStorage.getItem(chave)) sessionStorage.setItem(chave, JSON.stringify({ ...info, inicio: Date.now() - 2500 }));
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
        if (pathname === base + "/inicio") return r.fulfill({ json: { casos: [], voltar: [], mudancas: [], atalhos: {} } });
        const corpo = req.postDataJSON();
        if (sim.familia === "matricula" && pathname === sim.detalhe.matricula.pdf && searchParams.has("miniatura"))
            return r.fulfill({ contentType: "image/svg+xml", body: `<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 104 140">
                <rect width="104" height="140" fill="#fffcf4"/><text x="8" y="18" font-size="9">Matrícula 45.210</text>
                <path d="M8 32H96M8 42H96M8 52H96M8 62H96M8 72H96M8 82H96M8 92H96M8 102H96M8 112H73"
                    stroke="#d5d0c1" stroke-width="4"/></svg>` });
        if (sim.familia === "vinculos" && pathname === base + "/pessoas" && req.method() === "POST") {
            cadastros.push(corpo);
            if (d.vinculadas[corpo.documento]) return json(d.vinculadas[corpo.documento]);
        }
        // A prévia da gaveta vai só com o id da ficha. A confirmação leva o documento.
        const pedida = pathname === base + "/consultas/alvos" && corpo.pessoas[0];
        const mesma = p => pedida && (pedida.documento ? pedida.documento === p.documento : pedida.id === p.id);
        if (sim.titular) {
            const { id } = sim.titular.p;
            if (pathname === base + "/ficha/" + id) return json(sim.titular);
            if (pathname === base + "/catalogo/" + id) return json(d.catalogo.PF);
            if (mesma(sim.titular.p)) {
                ponte.push(corpo);
                assert.equal(corpo.pessoas[0].id, id);
                assert.equal(corpo.previa, true);
                return json(d.semAlvos);
            }
        }
        if (sim.perfil) {
            const bens = d.lotes.bens;
            if (pathname === base + "/perfil/" + pf.id && !corpo.somente_locais) return json(sim.perfil);
            if (pathname === base + "/consultas/lote/" + bens.final.consulta_lote_id) return json(bens.resultado);
            if (pathname === bens.pagina + "/status") return json(bens.emCurso);
            if (pathname.startsWith("/app/consulta/nova/fontes/") && pathname.endsWith("-cartorio")) {
                sim.cartorio.push(pathname);
                return json(d.onr[searchParams.get("uf")][pathname.split("/").at(-1).split("-")[0]]);
            }
            if (pathname === "/app/consultas/alvos/cotar") return json(d.onr[corpo.dados.imovel_uf].cotacao);
            if (pathname === "/app/consultas/alvos/executar") {
                pedidos.push(corpo);
                sim.ficha.dados.historico.push({ ...sim.ficha.dados.historico[0], chave: "registradores_matricula", estado: "Consulta em andamento" });
                return json({ success: true, consulta_lote_id: bens.final.consulta_lote_id, redirect_url: bens.pagina });
            }
        }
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
            if (pathname === base + "/consultas/lote/" + pacote.final.consulta_lote_id + "/resultado")
                return json(porPessoa(pacote.final.consulta_lote_id));
            // O próximo passo da tela por pessoa fica fora deste roteiro: sem o recorte, ela segue sem sugestão.
            if (pathname === base + "/consultas/lote/" + pacote.final.consulta_lote_id + "/pessoa/p:" + pf.id)
                return r.fulfill({ status: 404, json: {} });
            if (pathname === base + "/consultas/lote/" + pacote.final.consulta_lote_id) return json(sim.detalhe);
        }
        if (pathname === base + "/lista") return json(d.lista);
        if (pathname === base + "/sincronizar") return json(d.sincronizar);
        if (pathname === base + "/consultas" && searchParams.get("modo") === "atalhos") return json(d.atalhos);
        if (pathname === base + "/ficha/" + alvo.id) return json(sim.ficha || d.ficha[alvo.id]);
        const empresa = alvo.documento.length === 14;
        if (pathname === base + "/catalogo/" + alvo.id) return json(sim.catalogo || d.catalogo[empresa ? "PJ" : "PF"]);
        if (pathname === base + "/perfil/" + alvo.id && corpo.somente_locais) return json(d.comEndereco);
        if (mesma(alvo)) {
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
        if (lote && pathname === lote.pagina + "/status") return json(sim.status || lote.final);
        if (lote && pathname === base + "/consultas/lote/" + lote.final.consulta_lote_id) return json(sim.detalhe || lote.resultado);
        // O básico da ficha tem teste próprio: estudio-ficha-identidade.mjs.
        if (/\/alvos\/\d+\/identidade$/.test(pathname)) return json({ falta: [] });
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
        assert.deepEqual(await separadoresVisiveis(p, cena), []);
        assert.doesNotMatch(await g.innerText(), /undefined|null|NaN|\[object Object\]/);
        assert.ok(await g.evaluate(el => el.getBoundingClientRect().bottom <= innerHeight + 1 &&
            document.documentElement.scrollWidth <= innerWidth &&
            [el, ...el.querySelectorAll(".corpo,.pe,.proximoPasso,b,dd,button")].every(e => e.scrollWidth <= e.clientWidth + 1)));
        if (cena && process.env.ESTUDIO_CAPTURAS) await p.screenshot({
            path: `${process.env.ESTUDIO_CAPTURAS}/${cena}-${width}x${height}-${tema}.png`, animations: "disabled",
        });
    };
    try {
        const perfil = sim.pacote || sim.perfil;
        await p.goto("http://localhost" + base + (perfil ? "#perfil/" + pf.id : "#inicio"));
        await p.waitForSelector(perfil ? "#pfSummaryConsult" : ".goals", { state: perfil ? "attached" : "visible" });
        if (lote) {
            await p.locator(".pilulas .pil").click();
            await g.locator(".resultadoFamilia").waitFor();
        }
        await roteiro({ p, g, cartao, pedidos, cotacoes, cadastros, capturar });
        assert.deepEqual(erros, []);
        if (lote && !sim.encadear) assert.deepEqual(pedidos, []);
        if (sim.casoId) {
            assert.ok(ponte.some(r => r.previa));
            assert.equal(ponte.filter(r => !r.previa).length, pedidos.length);
            for (const r of ponte) {
                assert.equal(r.caso_id, sim.titular ? undefined : sim.casoId);
                assert.equal(r.pessoas[0].id, sim.titular?.p.id ?? alvo.id);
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
            for (const tema of temas(["claro", "escuro"])) await capturar(null, tema);
        });
    }
    assert.deepEqual(textos, casos.map(([, , titulo, motivo]) => [titulo, motivo]));
    console.log("Cobrança para mulher, homem, empresa e ficha sem sexo informado OK");
}

async function regras() {
    for (const width of larguras([1440, 390])) {
        const sim = { familia: "processos", lote: cobranca(), ficha: fichaComSexo(pf, "F") };
        await testar(width, sim, async ({ g, cartao, capturar, cotacoes, pedidos }) => {
            await cartao.waitFor();
            assert.equal(await cartao.locator("b").innerText(), "Bens em Nome Dela");
            assert.match(await cartao.innerText(), /Ela é ré numa cobrança de R\$\s18\.400,00/);
            const botao = cartao.locator("button");
            assert.equal((await botao.innerText()).replace(/\s/g, ""), "Consultaras" + imoveis.length + "," + preco(d.pacotes.bens.custo_total_reais));
            assert.equal(cotacoes[0].dados_pf[0].uf, "SP");
            const y = (await cartao.boundingBox()).y;
            await g.locator(".corpo").evaluate(e => { e.scrollTop = e.scrollHeight; });
            assert.equal((await cartao.boundingBox()).y, y);
            await g.locator(".corpo").evaluate(e => { e.scrollTop = 0; });
            for (const tema of temas(["claro", "escuro"])) await capturar("01-proximo-passo", tema);
            await botao.focus();
            await botao.click();
            await g.locator("#direct").waitFor();
            assert.deepEqual(await g.locator('.op[aria-pressed="true"]').evaluateAll(bs => bs.map(b => b.dataset.fonte)), imoveis);
            assert.equal(await g.locator("#alvo-0-uf").inputValue(), "SP");
            await justificar(g);
            await g.locator("#sendOrder:enabled").waitFor();
            assert.deepEqual(cotacoes.at(-1).fontes, imoveis);
            assert.deepEqual(pedidos, []);
            // O primeiro Voltar sai de Justificar. O segundo volta ao resultado.
            await g.locator('[data-a="back"]').click();
            await g.locator("#options").waitFor();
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
        assert.equal((await cartao.locator("button").innerText()).replace(/\s/g, ""), "Pediras2," + preco(valor));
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
                await justificar(g);
                await g.locator("#sendOrder:enabled").click();
                await cartao.getByText("Bens em Nome de Marina").waitFor();
                assert.equal(pedidos.length, 1);
                const consultar = cartao.locator("button");
                const valor = d.precos[imoveis[1]].custo_total_reais;
                assert.equal((await consultar.innerText()).replace(/\s/g, ""),
                    valor === 0 ? "ConsultarpelaCota" : "Consultar," + preco(valor));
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
    console.log("Já Tem, Nada Consta, preço e seleção sem envio conferidos.");
}

async function pacote(width) {
    const lote = d.lotes.pacote;
    const sim = { pacote: true, casoId: 42, ficha: d.jaTem, status: structuredClone(lote.emCurso), detalhe: lote.andamento };
    const fonte = (r, chave) => r.rede.alvos[0].fontes.find(f => f.chave === chave);
    const credito = "credito_score_pf";
    Object.assign(fonte(sim.status, credito), { estado: "aguardando_retorno", label: "Nova tentativa automática" });
    Object.assign(fonte(sim.status, "pgfn_devedores"), { estado: "consultando" });
    await testar(width, sim, async ({ p, g, pedidos, capturar, cartao }) => {
        await abrirNovaConsultaFicha(p);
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
        // Uma família de cada vez: Bens pronta, Dívidas no palco e Crédito na fila de retorno.
        const tipo = classe => g.locator(".linhaSequencia." + classe).evaluateAll(ls => ls.map(l => l.dataset.grupo));
        assert.deepEqual(await tipo("pronta"), ["bens"]);
        assert.deepEqual(await tipo("fila"), ["credito"]);
        assert.equal(await selo("bens").innerText(), "2 Imóveis e 2 Empresas");
        await g.locator('.palco[data-grupo="dividas"] .passo[data-tela="processando:dividas"]').waitFor();
        assert.equal(await g.locator(".palcoTopo h3").innerText(), "Dívidas e Protestos");
        assert.equal(await selo("credito").innerText(), "Na Fila");
        const pulso = g.locator(".palco .pulso");
        assert.equal(await pulso.evaluate(b => b.getAnimations().length), 0);
        await p.emulateMedia({ reducedMotion: "no-preference" });
        assert.ok(await pulso.evaluate(b => b.getAnimations().some(a => a.animationName === "pulso")));
        await p.emulateMedia({ reducedMotion: "reduce" });
        assert.equal(await g.locator(".notaFecharPacote").innerText(), "Pode Fechar: Avisamos Quando as 3 Terminarem");
        assert.ok(await g.getByRole("button", { name: "Fechar, a Consulta Continua" }).isVisible());
        for (const tema of temas(["claro", "escuro"])) await capturar("02-consultando", tema);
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
        // Nada roda: Crédito espera a nova tentativa na fila, sem palco.
        assert.equal(await g.locator(".palco").count(), 0);
        assert.doesNotMatch(await g.innerText(), /Score 612/);
        fonte(sim.status, credito).estado = "em_emissao";
        await grupo("credito").getByText("Espera Longa").waitFor();
        // Leia o selo e o cabeçalho na mesma atualização. A gaveta substitui
        // o quadro por um resumo com outro título depois de 900 ms.
        await g.evaluate(d => {
            const observar = new MutationObserver(() => {
                const score = d.querySelector('[data-grupo="credito"] .seloPacote')?.innerText;
                if (score === "Nada Consta") {
                    d.quadro = [score, d.querySelector(".topoPacote .apoio").innerText];
                    observar.disconnect();
                } else if (d.querySelector(".resumoPacote")) observar.disconnect();
            });
            observar.observe(d, { subtree: true, childList: true, characterData: true });
        });
        sim.status = lote.final;
        const resumo = g.locator(".resumoPacote");
        const bloco = familia => resumo.locator('[data-resumo="' + familia + '"]');
        const linhas = resumo.locator("[data-abrir-grupo]");
        await resumo.waitFor();
        assert.deepEqual(await g.evaluate(d => d.quadro), ["Nada Consta", "As 3 Prontas"]);
        assert.equal(pedidos.length, 1);
        console.log("Pacote, fila, retomada e três respostas em momentos diferentes", width, "OK");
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
        for (const tema of temas(["claro", "escuro"])) await capturar("03-resultado", tema);
        await g.locator(".corpo").evaluate(c => { c.scrollTop = c.scrollHeight; });
        for (const tema of temas(["claro", "escuro"])) await capturar("04-abrir-resultados", tema);
        const corpo = await g.locator(".corpo").boundingBox();
        const primeira = await linhas.first().boundingBox();
        assert.ok(primeira.y >= corpo.y, "A primeira família precisa caber na lista ao fim da rolagem");
        for (const [familia, seletor] of [["bens", ".listaImoveis"], ["dividas", ".creditoCredor"], ["credito", ".dadosScore"]]) {
            const abrir = resumo.locator('[data-abrir-grupo="' + familia + '"]');
            await abrir.click();
            await g.locator(".resultadoFamilia").locator(seletor).first().waitFor();
            if (familia === "credito") {
                const score = g.locator(".resultadoCredito .dadosScore");
                assert.equal(await score.locator("[data-score-valor]").getAttribute("data-score-valor"), "612");
                assert.equal(await score.locator(".creditoNumero small").innerText(), "Médio");
            }
            assert.equal(await g.locator(".resultadoCompleto").getAttribute("href"), "#consulta/" + lote.pagina.match(/lote\/(\d+)/)[1]);
            await g.locator('[data-a="back"]').click();
            await resumo.waitFor();
            assert.ok(await abrir.evaluate(b => document.activeElement === b));
        }
        assert.equal(pedidos.length, 1);
        // O resumo é o da hora; a consulta inteira fica na tela por pessoa.
        const completo = g.locator(".pe .completoPacote");
        const idPacote = lote.pagina.match(/lote\/(\d+)/)[1];
        assert.equal(await completo.innerText(), "Ver o Resultado Completo");
        assert.equal(await completo.getAttribute("href"), "#consulta/" + idPacote);
        if (width === 390) {
            await completo.click();
            await g.locator(".rpPessoa").waitFor();
            assert.equal(await p.evaluate(() => location.hash), "#consulta/" + idPacote);
        } else {
            await g.getByRole("button", { name: "Nova Consulta", exact: true }).click();
            await g.getByText("Para que é esta investigação?").waitFor();
        }
        await g.locator('[data-a="close"]').click();
        await g.waitFor({ state: "detached" });

        // Pelo histórico, o pacote abre a tela por pessoa: ele junta famílias.
        sim.ficha = structuredClone(d.comProtestos);
        sim.ficha.dados.historico = [{ ...sim.ficha.dados.historico[0], chave: "protestos", origem: "Protestos",
            estado: "Consultado", detalhes_url: lote.pagina + "?fonte=protestos" }];
        await p.reload();
        await abrirOfertasFicha(p);
        await p.click("#allSources");
        await g.locator('[data-mode="past"]').click();
        await g.locator('.sourceOpen[data-fonte="protestos"]').click();
        await g.locator(".rpPessoa").waitFor();
        assert.equal(await p.evaluate(() => location.hash), "#consulta/" + idPacote);
        assert.equal(await p.locator(".pil").count(), 0);
        assert.equal(pedidos.length, 1);
        await g.locator('[data-a="close"]').click();
        await g.waitFor({ state: "detached" });
        // Fechar volta o endereço um instante depois; recarregar antes disso reabriria a gaveta.
        await p.waitForFunction(() => !location.hash.startsWith("#consulta/"));
        // A pílula do pacote já concluído, depois de recarregar, também.
        await p.evaluate(([chave, valor]) => sessionStorage.setItem(chave, valor), guardado[0]);
        await p.reload();
        await p.locator('.pilulas .pil[data-final="true"]').click();
        await g.locator(".rpPessoa").waitFor();
        assert.equal(await p.evaluate(() => location.hash), "#consulta/" + idPacote);
        console.log("Resumo, resultados individuais e reabertura pelo histórico", width, "OK");
    });
}

async function conferirSugestao({ cartao, capturar }, titulo, cena) {
    await cartao.waitFor();
    assert.equal(await cartao.locator("b").innerText(), titulo);
    const botao = cartao.locator("button");
    await botao.hover();
    await botao.focus();
    for (const tema of temas(["claro", "escuro"])) await capturar(cena, tema);
    return botao;
}

async function semSugestao({ p, cartao, cotacoes, cadastros }) {
    await p.waitForLoadState("networkidle");
    assert.equal(await cartao.count(), 0);
    assert.deepEqual(cotacoes, []);
    assert.deepEqual(cadastros, []);
}

async function matricula(width) {
    const { resultado, comFicha } = d.imoveis.matricula;
    const pessoa = d.lista.pessoas.find(p => p.nome === "Pedro Lima");
    const sim = { familia: "matricula", lote: d.lotes.matricula, detalhe: comFicha,
        titular: fichaComSexo(pessoa, width === 1440 ? "M" : null) };
    if (width === 390) {
        // O atalho de Bens envia ao cartório a referência da empresa da conta.
        sim.origemBens = true;
        sim.status = structuredClone(sim.lote.final);
        Object.assign(sim.status.rede.alvos[0], { nome: "Empresa Própria", documento: "19.131.243/0001-97" });
    }
    // Marina já tem processos. A sugestão e a cotação devem olhar a ficha do outro titular.
    const historico = [{ ...d.jaTem.dados.historico[0], chave: "busca_processual_nacional", detalhes_url: d.lotes.avulsos.pagina }];
    sim.ficha = structuredClone(d.ficha[pf.id]);
    sim.ficha.dados.historico = historico;
    await testar(width, { ...sim, casoId: 42 }, async ctx => {
        const { g, cotacoes } = ctx;
        const botao = await conferirSugestao(ctx, "Processos de Pedro Lima", "04-titular");
        assert.equal(await g.locator(".kick").innerText(), "Para Marina Teles Andrade");
        assert.match(await ctx.cartao.locator(".apoio").innerText(), width === 1440 ? /^Ele consta/ : /^Pedro consta/);
        assert.equal(cotacoes[0].dados_pf[0].documento, pessoa.documento);
        assert.deepEqual(cotacoes[0].fontes, ["busca_processual_nacional"]);
        assert.match(await botao.innerText(), /^Consultar, R\$/);
        await botao.click();
        await g.locator("#direct").waitFor();
        await g.getByText("Pedro Lima", { exact: true }).waitFor();
        await g.getByText("CPF 123.456.789-09", { exact: true }).waitFor();
        // Outra pessoa, outro motivo: a finalidade da matrícula não passa para este pedido.
        assert.equal(await g.locator("#sendOrder").innerText(), "Continuar");
        assert.equal(await g.locator("#motivoCaso").count(), 0);
        await g.locator('[data-a="back"]').click();
        await g.locator(".donosMatricula").waitFor();
    });
    if (width === 390) {
        await testar(width, { ...sim, origemBens: false }, semSugestao);
        const titular = structuredClone(sim.titular);
        titular.dados.historico = historico;
        await testar(width, { ...sim, titular, ficha: d.ficha[pf.id] }, semSugestao);
        await testar(width, { ...sim, detalhe: resultado }, async ({ cartao, g, cotacoes }) => {
            assert.equal(await cartao.locator("b").innerText(), "Processos de Helena Teles");
            assert.match(await cartao.locator(".apoio").innerText(), /^Helena consta/);
            await cartao.getByRole("button", { name: "Escolher Pessoa" }).click();
            assert.equal(await g.locator("#findPerson").inputValue(), "Helena Teles");
            assert.deepEqual(cotacoes, []);
        });
        const detalhe = structuredClone(resultado);
        detalhe.matricula.donos = [{ nome: " MARINA  TELES ANDRADE " }];
        await testar(width, { ...sim, detalhe }, semSugestao);
    }
    console.log("Matrícula identifica outro titular e respeita o histórico da ficha certa", width, "OK");
}

async function rural(width) {
    const lote = d.imoveis.rural.fila;
    const sim = { familia: "rural", lote, status: lote.parcial, detalhe: lote.andamento };
    await testar(width, sim, async ctx => {
        const { p, g, cartao, cotacoes } = ctx;
        const botao = await conferirSugestao(ctx, "Avisar Quando o CCIR Chegar", "05-aviso");
        assert.match(await botao.innerText(), /Grátis/);
        await botao.click();
        await cartao.getByText(/Aviso ativo nesta aba/).waitFor();
        await cartao.getByRole("button", { name: "Cancelar Aviso" }).click();
        await cartao.getByRole("button", { name: "Avisar Grátis" }).click();
        await g.locator('[data-a="close"]').click();
        await g.waitFor({ state: "detached" });
        if (width === 390) {
            await p.reload();
            await p.locator(".pilulas .pil").click();
            await cartao.getByRole("button", { name: "Cancelar Aviso" }).waitFor();
            await g.locator('[data-a="close"]').click();
            await g.waitFor({ state: "detached" });
        }
        sim.detalhe = lote.resultado;
        sim.status = lote.final;
        await p.locator("#toast", { hasText: "O CCIR chegou" }).waitFor();
        await p.locator(".pilulas .pil").click();
        await g.getByText("00000123").waitFor();
        assert.equal(await cartao.count(), 0);
        assert.deepEqual(cotacoes, []);
    });
    if (width === 390) {
        const status = structuredClone(lote.final);
        Object.assign(status.rede.alvos[0].fontes.find(f => f.chave === "car_demonstrativo"),
            { estado: "aguardando_retorno", desfecho: null, veredito: null, disponivel: false });
        await testar(width, { ...sim, status }, async ({ cartao, cotacoes }) => {
            assert.equal(await cartao.locator("b").innerText(), "Avisar Quando o Demonstrativo do CAR Chegar");
            assert.deepEqual(cotacoes, []);
        });
    }
    console.log("Aviso grátis da fila rural acompanha o mesmo lote até a entrega", width, "OK");
}

async function vinculos(width) {
    const empresa = d.lista.pessoas.find(p => p.documento.length === 14);
    const sim = { familia: "vinculos", lote: d.lotes.vinculos, ficha: d.ficha[empresa.id] };
    await testar(width, sim, async ctx => {
        const { p, cartao, cotacoes, cadastros } = ctx;
        // O primeiro nome da pista tem CPF mascarado. Só o segundo permite abrir a ficha.
        const botao = await conferirSugestao(ctx, "Abrir a Ficha de Pedro Lima", "06-em-comum");
        assert.match(await cartao.locator(".apoio").innerText(), /^Pedro também aparece no quadro de PONTE PROJETOS LTDA/);
        assert.equal(await botao.innerText(), "Abrir");
        assert.deepEqual(cadastros, []);
        await botao.evaluate(b => { b.click(); b.click(); });
        await p.waitForURL("**#perfil/" + d.vinculadas["12345678909"].id);
        assert.deepEqual(cadastros, [{ documento: "12345678909", nome: "Pedro Lima" }]);
        assert.deepEqual(cotacoes, []);
    });
    if (width === 390) {
        const detalhe = structuredClone(sim.lote.resultado);
        detalhe.vinculos.pistas = [];
        await testar(width, { ...sim, detalhe }, semSugestao);
        const ambigua = structuredClone(sim.lote.resultado);
        ambigua.vinculos.socios.push({ nome: "PEDRO LIMA", documento: "11144477735", fonte: "cadastro" });
        await testar(width, { ...sim, detalhe: ambigua }, semSugestao);
    }
    console.log("Vínculos só abre ficha por pista com identificação completa e sem ambiguidade", width, "OK");
}

// A ficha repete o passo das matrículas na linha de Bens, abaixo dos imóveis achados no cartório.
// O mesmo cartão e a mesma regra da gaveta: o clique abre o pedido e o passo some depois dele.
async function naFicha(width) {
    const bens = d.lotes.bens, pesquisa = imoveis[0];
    const ficha = structuredClone(d.ficha[pf.id]);
    ficha.dados.historico = [{ ...d.jaTem.dados.historico[0], chave: pesquisa, detalhes_url: bens.pagina + "?fonte=" + pesquisa }];
    const raiz = { id: "alvo", rotulo: pf.nome, documento: pf.documento, tipo_pessoa: "PF", estado: "raiz", nivel: 0 };
    const nos = bens.resultado.bens.imoveis.map((i, n) => ({
        id: "bem_" + n, estado: "bem", nivel: 1, rotulo: "Matrícula " + i.matricula, sub: i.cartorio, documento: null,
    }));
    const perfil = (comBens) => ({
        rede: { raiz: raiz.id, nos: [raiz, ...(comBens ? nos : [])], arestas: comBens ? nos.map(n => ({
            id: "a_" + n.id, de: raiz.id, para: n.id, vinculo: "proprietario", fonte: pesquisa, fonte_rotulo: "Registro de Imóveis",
        })) : [] },
        pessoas: { alvo: pf.id }, estado: {}, revisao: 0, caso: null, finalidade_lgpd: null,
    });
    const valor = d.onr.SP.preco.preco.total + d.onr.PR.preco.preco.total;
    const sim = { perfil: perfil(true), ficha: structuredClone(ficha), cartorio: [] };
    await testar(width, sim, async ({ p, g, pedidos, capturar }) => {
        await abrirCategoriaFicha(p, "bens");
        const lugar = p.locator("[data-proximo-bens]");
        const linha = p.locator('.pfSection[data-categoria="bens"]');
        const passo = lugar.locator(".proximoPasso");
        await passo.waitFor();
        assert.equal(await passo.locator("b").innerText(), "Pedir as 2 Matrículas");
        assert.equal((await passo.locator("button").innerText()).replace(/\s/g, ""), "Pediras2," + preco(valor));
        const ultimo = await linha.locator(".fpBem").last().boundingBox();
        assert.ok((await passo.boundingBox()).y >= ultimo.y + ultimo.height, "O passo fica abaixo dos imóveis");
        for (const tema of temas(["claro", "escuro"])) {
            if ((tema === "escuro") !== !!await p.locator("body.dark").count())
                await p.evaluate(() => document.getElementById("theme").click());
            await linha.scrollIntoViewIfNeeded();
            await p.mouse.move(width - 2, 200);
            await p.evaluate(() => document.fonts.ready);
            assert.deepEqual(await separadoresVisiveis(p, "ficha"), []);
            assert.ok(await lugar.evaluate(el => document.documentElement.scrollWidth <= innerWidth &&
                [el, ...el.querySelectorAll(".proximoPasso,b,dd,dt,button")].every(e => e.scrollWidth <= e.clientWidth + 1)));
            assert.ok(await lugar.evaluate(el => [...el.querySelectorAll("*")]
                .filter(e => e.childElementCount === 0 && e.textContent.trim())
                .every(e => parseFloat(getComputedStyle(e).fontSize) >= 14)), "Fonte mínima de 14 px");
            if (process.env.ESTUDIO_CAPTURAS) await p.screenshot({
                path: `${process.env.ESTUDIO_CAPTURAS}/05-ficha-bens-${width}x${width === 390 ? 844 : 900}-${tema}.png`, animations: "disabled",
            });
        }
        await passo.locator("button").click();
        await g.locator(".precoDados", { hasText: /R\$/ }).waitFor();
        assert.equal(await g.locator('[aria-current="step"]').innerText(), "Escolher");
        assert.equal(await g.locator("#sp").inputValue(), "002548");
        assert.equal(await g.locator("#matriculaLote option").count(), 2);
        for (const tema of temas(["claro", "escuro"])) await capturar("06-ficha-pedir", tema);
        assert.deepEqual(pedidos, []);
        await justificar(g, "Análise de Risco");
        await g.locator("#sendOrder:enabled").click();
        await g.locator('[aria-current="step"]', { hasText: "Consultando" }).waitFor();
        assert.equal(pedidos.length, 1);
        await g.locator('[data-a="close"]').click();
        await lugar.waitFor({ state: "hidden" });
        assert.equal(await passo.count(), 0);
    });
    // Sem bens no quadro, o passo continua na tela de Bens. Pedida, a matrícula não volta a ser sugerida.
    if (width === 1440) await testar(width, { perfil: perfil(false), ficha: structuredClone(ficha), cartorio: [] }, async ({ p }) => {
        await abrirCategoriaFicha(p, "bens");
        const linha = p.locator('.pfRow[data-preset="' + pesquisa + '"]');
        await p.locator('.pfSection[data-categoria="bens"] [data-proximo-bens] .proximoPasso').waitFor();
        assert.equal(await linha.locator(".pfLinhaTexto b").innerText(), "Imóveis por Estado");
    });
    const pedida = structuredClone(ficha);
    pedida.dados.historico.push({ ...pedida.dados.historico[0], chave: "registradores_matricula_direta", estado: "Consultado" });
    const semPasso = { perfil: perfil(true), ficha: pedida, cartorio: [] };
    await testar(width, semPasso, async ({ p }) => {
        await abrirCategoriaFicha(p, "bens");
        await p.locator(".pfRow", { hasText: "Matrícula 13851" }).waitFor();
        await p.waitForLoadState("networkidle");
        assert.equal(await p.locator("[data-proximo-bens] .proximoPasso").count(), 0);
        assert.deepEqual(semPasso.cartorio, []);
    });
    console.log("Próximo Passo na ficha, pedido pela gaveta e sumiço depois do pedido", width, "OK");
}

async function credito(width) {
    const sim = { familia: "credito", lote: d.lotes.credito };
    await testar(width, sim, async ctx => {
        const { g, cartao, cotacoes } = ctx;
        const botao = await conferirSugestao(ctx, "Endereços e Telefones", "07-renda");
        assert.match(await cartao.locator(".apoio").innerText(), /^Tem renda presumida de R\$\s7\.350,00/);
        assert.doesNotMatch(await cartao.innerText(), /estável/i);
        assert.deepEqual(cotacoes[0].fontes, ["cadastro_quod"]);
        assert.equal(cotacoes[0].dados_pf[0].documento, pf.documento);
        await botao.click();
        await g.locator('#direct [data-fonte="cadastro_quod"][aria-pressed="true"]').waitFor();
    });
    if (width === 390) {
        await testar(width, { ...sim, lote: d.lotes.creditoSoScore }, semSugestao);
        const comRenda = (faixa, lote = sim.lote) => {
            const detalhe = structuredClone(lote.resultado);
            detalhe.credito.renda.faixa = faixa;
            return { ...sim, lote, detalhe };
        };
        await testar(width, comRenda(null, d.lotes.creditoSoRenda), semSugestao);
        // Manter score e classe para provar que nenhum deles ativa a sugestão.
        for (const faixa of [null, 0, "0", "0,00", "R$ 0,00", "", "   ", "Sem renda", "Não informada", "  NÃO  INFORMADA  "])
            await testar(width, comRenda(faixa), semSugestao);
        for (const faixa of [7350, "R$ 0 a R$ 500", "R$ 6.800 a R$ 8.400", "dois a quatro salários mínimos"])
            await testar(width, comRenda(faixa, d.lotes.creditoSoRenda), async ({ cartao, cotacoes }) => {
                assert.equal(await cartao.locator("b").innerText(), "Endereços e Telefones");
                const valor = typeof faixa === "number" ? moeda(faixa) : faixa;
                const apoio = await cartao.locator(".apoio").innerText();
                assert.ok(apoio.replace(/\s/g, " ").startsWith("Tem renda presumida de " + valor.replace(/\s/g, " ")));
                assert.deepEqual(cotacoes[0].fontes, ["cadastro_quod"]);
            });
        await testar(width, { ...sim, ficha: d.jaTem }, semSugestao);
    }
    console.log("Renda presumida por valor ou faixa, zero, ausências, score e classe", width, "OK");
}

try {
    for (const width of larguras([1440, 390])) {
        await matricula(width);
        await rural(width);
        await vinculos(width);
        await credito(width);
    }
    await textosCobranca();
    for (const width of larguras([1440, 390])) await pacote(width);
    for (const width of larguras([1440, 390])) await naFicha(width);
    await regras();
} finally { await browser.close(); }
