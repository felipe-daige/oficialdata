import { larguras, temas } from "./cenarios.mjs";
import assert from "node:assert/strict";
import { readFileSync } from "node:fs";
import { chromium } from "./Admin/playwright.mjs";
import { abrirNovaConsultaFicha, abrirCategoriaFicha, abrirFaltasFicha, abrirOfertasFicha, consultarNaCategoria, marcarFontes, componentes, conferirGaveta, escaparGaveta, irParaFicha, justificar } from "./estudio-componentes.mjs";
import { amostras, porPessoa } from "./estudio-amostras.mjs";

// As amostras são da worktree. Nenhuma rota, nem mesmo a de execução, sai do Playwright.
const dados = amostras();
const { dividas, semProtestos, creditoNegativado } = dados.lotes;
const creditoSalvo = {
    destaque: "R$ 63.031,94", apoio: "4 Negativações, Score 138", score: { valor: 138, faixa: "Baixo" },
    negativacoes: { nada: false, total: 4, valor: 63031.94, protestos: 0, registros: [
        { credor: "BANCO EXEMPLO S.A.", valor: 50207.46, debito: "2025-11-13" },
        { credor: "BANCO EXEMPLO S.A.", valor: 884.4, debito: "2025-10-10" },
        { credor: "FORNECEDORA FICTÍCIA LTDA", valor: 10322, debito: "2024-10-31" },
        { credor: "LOJA EXEMPLO LTDA", valor: 1618.08, debito: "2024-04-11" },
    ] },
};
const base = "/app/investigacao/estudio";
const html = componentes(readFileSync("resources/views/autenticado/investigacao/estudio.blade.php", "utf8"))
    .replace(/{{.*?}}/g, "test").replace('data-saldo="test"', 'data-saldo="150"');
const pf = dados.busca.pessoas[0], pj = dados.lista.pessoas.find(p => p.documento.length === 14);
const quod = "cadastro_quod", cadin = "cadin_nacional";
const tjsp = ["tjsp_esaj_primeiro_grau", "tjsp_esaj_segundo_grau"];
const regional = ["cnd_estadual", "cnd_municipal"];
const chaves = [quod, cadin, ...tjsp, ...regional, "protestos", "pgfn_devedores", "cnd_federal", "cndt",
    "ofac_sancoes", "investigativa_cpf", "participacao_societaria", "credito_score_pf", "credito_score_pj",
    "renda_presumida", "cadastro", "busca_processual_nacional"];
const tipo = p => p.id === pf.id ? "PF" : "PJ";
const catalogo = p => dados.catalogo[tipo(p)].filter(f => chaves.includes(f.chave)).map(f => ({
    ...f, url: "/app/consultas?documento=" + p.documento + "&fonte=" + f.chave,
}));
// Uma chave de cada Justiça que a amostra local não tem ligada. O TJMS prova que só o tribunal militar sai de Estadual.
const justicas = { 2: ["ceat_trt"], 3: ["pdpj_processos_tse"], 4: ["pdpj_processos_tjmsp_g1"], 5: ["certidao_stj", "pdpj_processos_stj"] };
const comJusticas = lista => lista.concat([...Object.values(justicas).flat(), "pdpj_processos_tjms_g1"]
    .map(chave => ({ ...lista.find(f => f.chave === tjsp[0]), chave, nome: chave })));

function perfil(p) {
    const raiz = { id: "alvo", rotulo: p.nome, documento: p.documento, tipo_pessoa: tipo(p), estado: "raiz", nivel: 0 };
    const nos = [raiz,
        { id: "fone", rotulo: "Telefone", tipo_informacao: "telefone", sub: "(11) 90000-0001", estado: "informacao", nivel: 1 },
        { id: "email", rotulo: "E-mail", tipo_informacao: "email", sub: "contato@example.org", estado: "informacao", nivel: 1 },
        { id: "vinculo", rotulo: "Helena Teles", tipo_pessoa: "PF", documento: "12345678909", nivel: 1 },
    ];
    const arestas = nos.slice(1).map(n => ({
        id: "aresta_" + n.id, de: raiz.id, para: n.id, fonte: "investigativa_cpf",
        rotulo: n.tipo_informacao ? n.rotulo : "Mãe", vinculo: n.tipo_informacao || "mae_informada",
    }));
    arestas.push({ id: "comum", de: "vinculo", para: "fone", fonte: "investigativa_cpf", rotulo: "Telefone" });
    return {
        rede: { raiz: raiz.id, nos, arestas }, pessoas: { alvo: p.id }, estado: {}, revisao: 0, caso: 42,
        locais: [{ chave: regional[0], uf: "RJ" }, { chave: regional[1], uf: "RJ", municipio: "Rio de Janeiro" }],
    };
}

// O caso e os dois nós consultáveis têm IDs distintos.
function quadro() {
    const dados = perfil(pf);
    dados.rede.nos.push({ id: "empresa", rotulo: pj.nome, documento: pj.documento,
        tipo_pessoa: "PJ", meta: { situacao_cadastral: "ativa" }, nivel: 1 });
    dados.rede.arestas.push({ id: "sociedade", de: "alvo", para: "empresa", rotulo: "Sócia",
        vinculo: "socio", fonte: "participacao_societaria" });
    return {
        id: 42, nome: pf.nome, layout: {}, revisao: 0, rede: dados.rede,
        pessoas: { ...dados.pessoas, empresa: pj.id }, historico: [],
        pistas: [{ meio: "fone", pessoas: ["alvo", "vinculo"], outros_casos: [] }],
    };
}

const browser = await chromium.launch({ executablePath: process.env.CHROMIUM_PATH });
async function cenario(width) {
    const height = width === 390 ? 844 : 900;
    const page = await browser.newPage({ viewport: { width, height }, hasTouch: width === 390, reducedMotion: "reduce" });
    page.setDefaultTimeout(9000);
    const erros = [], pedidos = [], cotacoes = [], detalhes = [], leituras = [];
    // Leituras da gaveta com latência simulada: quando cada uma chegou e quando respondeu.
    const chegadas = [], respondidas = [];
    const ponte = [];
    const previas = [];
    const sim = { historico: [], pendente: false };
    page.on("pageerror", e => erros.push(e.message));
    await page.route("**/*", async route => {
        const req = route.request();
        const { pathname, hostname } = new URL(req.url());
        const json = (obj, status = 200) => route.fulfill({ json: obj, status });
        if (hostname !== "localhost") {
            erros.push("Acesso externo " + hostname);
            return route.abort();
        }
        if (pathname === base) return route.fulfill({ contentType: "text/html", body: html });
        if (/^\/(js|css|images|binary_files)\//.test(pathname)) return route.fulfill({ path: "public" + pathname });
        if (pathname === "/favicon.ico") return route.abort();
        if (pathname === base + "/inicio") return json({ casos: [], voltar: [], mudancas: [], atalhos: {} });
        const body = req.postDataJSON();
        const id = Number(pathname.split("/").at(-1));
        const p = id === pf.id ? pf : pj;
        const gaveta = pathname.match(/^\/app\/investigacao\/estudio\/(ficha|catalogo)\/\d+$/)?.[1] ||
            (body?.somente_locais && "locais") || (pathname === base + "/consultas/alvos" && body.previa && "alvos");
        if (sim.atraso && gaveta) {
            chegadas.push({ leitura: gaveta, t: Date.now() });
            await new Promise(pronto => setTimeout(pronto, sim.atraso));
            respondidas.push({ leitura: gaveta, t: Date.now() });
        }
        if (sim.atrasoCotacao && pathname === "/app/consulta/nova/fontes/calcular-custo")
            await new Promise(pronto => setTimeout(pronto, sim.atrasoCotacao));
        if (pathname === base + "/caso/42") return json(quadro());
        if (pathname === base + "/ficha/" + p.id) {
            const f = structuredClone(dados.ficha[id]);
            f.dados.historico = p.id === pf.id ? sim.historico : [];
            if (p.id === pf.id && sim.credito) f.dados.leitura = { ...f.dados.leitura, credito: sim.credito };
            if (id === pf.id) Object.assign(f.dados, { obito: "Sem registro de óbito", situacao: "regular", resumo: { idade: 42 } });
            leituras.push("ficha");
            return json(f);
        }
        if (pathname === base + "/perfil/" + p.id) {
            if (body.somente_locais) return json(dados.comEndereco);
            if (req.method() !== "PUT") leituras.push("perfil");
            return json(perfil(p));
        }
        if (pathname === base + "/consultas") return json({ itens: dados.catalogoFicha, minimo: 10 });
        if (pathname === base + "/consultas/fichas") return json({ pessoas: dados.lista.pessoas.map((p, i) => ({ ...p, historico: i ? [] : dados.jaTem.dados.historico })), paginas: 1 });
        if (pathname === base + "/catalogo/" + p.id)
            return json(sim.completo ? dados.catalogo[tipo(p)].filter(f => f.estado === "disponivel") : sim.justicas ? comJusticas(catalogo(p)) : catalogo(p));
        if (pathname === base + "/consultas/alvos") {
            ponte.push(body);
            // A prévia da gaveta vai só com o id da ficha. A confirmação leva o documento.
            const [pedida] = body.pessoas;
            const alvo = [pf, pj].find(p => pedida.documento ? p.documento === pedida.documento : p.id === pedida.id);
            return json({ encontrados: [{ ...dados.alvos.encontrados[0], documento: alvo.documento, pessoa_id: alvo.id,
                nome: alvo.nome, tipo_pessoa: tipo(alvo), uf: "SP", municipio: "Campinas",
                dados_pf: { uf: "SP", municipio: "Campinas" } }] });
        }
        if (pathname === "/app/consulta/nova/fontes/calcular-custo") {
            // As reaberturas da Quod sugerem apenas os dois graus do TJSP. Não são envios.
            if (pedidos.length && body.fontes.length === tjsp.length && tjsp.every(f => body.fontes.includes(f))) {
                previas.push(body);
                return json(dados.pacotes.tribunais);
            }
            cotacoes.push(body);
            return json({ custo_total_reais: sim.valor ?? 9.90, saldo_suficiente: true, saldo_disponivel_reais: 150 });
        }
        const lote = dados.lotes.localizar;
        if (pathname === "/app/consulta/nova/fontes/executar") {
            pedidos.push(body);
            const enviado = sim.envio || lote;
            return json({ success: true, consulta_lote_id: enviado.final.consulta_lote_id, redirect_url: enviado.pagina });
        }
        if (pathname === lote.pagina + "/status") {
            if (sim.pendente) return json(lote.emCurso);
            sim.historico = dados.jaTem.dados.historico;
            return json(lote.final);
        }
        if (pathname === semProtestos.pagina + "/status") {
            if (sim.falha) return json({ success: false }, 503);
            return json(semProtestos.final);
        }
        if (pathname === dividas.pagina + "/status") {
            if (sim.envio) sim.historico = [{ chave: "protestos", origem: "Protestos", estado: "Consultado", detalhes_url: protestos(dividas) }];
            return json(dividas.final);
        }
        if (pathname === creditoNegativado.pagina + "/status") return json(creditoNegativado.final);
        if (pathname === base + "/consultas/lote/" + creditoNegativado.final.consulta_lote_id)
            return json({ ...creditoNegativado.resultado, credito: creditoSalvo });
        const daPessoa = [lote, dividas, semProtestos].map(l => porPessoa(pathname, l)).find(Boolean) ||
            porPessoa(pathname, creditoNegativado, { ...creditoNegativado.resultado, credito: creditoSalvo });
        if (daPessoa) {
            const doLote = Number(pathname.match(/lote\/(\d+)\/pessoa/)?.[1]);
            if ([lote, dividas].some(l => l.final.consulta_lote_id === doLote)) detalhes.push(doLote);
            return json(daPessoa);
        }
        for (const salvo of [lote, dividas]) {
            if (pathname === base + "/consultas/lote/" + salvo.final.consulta_lote_id && req.method() === "GET") {
                detalhes.push(id);
                return json(salvo.resultado);
            }
        }
        // O básico da ficha tem teste próprio: estudio-ficha-identidade.mjs.
        if (/\/alvos\/\d+\/identidade$/.test(pathname) && req.method() === "GET") return json({ falta: [] });
        if (pathname === "/app/eventos-uso") return route.fulfill({ status: 204 });
        erros.push("Rota inesperada " + req.method() + " " + pathname);
        return route.abort();
    });
    const g = page.locator("dialog.gaveta[open]");
    const fechar = async () => {
        await g.locator('[data-a="close"]').click();
        await g.waitFor({ state: "detached" });
    };
    const captura = async (nome, tema) => {
        await page.evaluate(() => document.fonts.ready);
        assert.equal(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth), true);
        if (await g.count()) assert.equal(await g.first().evaluate(el =>
            [el, el.querySelector(".corpo"), el.querySelector(".pe")].every(e => e.scrollWidth <= e.clientWidth + 1)
            && el.getBoundingClientRect().bottom <= innerHeight + 1), true, await g.first().innerText());
        if (process.env.ESTUDIO_CAPTURAS) await page.screenshot({
            path: `${process.env.ESTUDIO_CAPTURAS}/${nome}-${width}x${height}-${tema}.png`, animations: "disabled",
        });
    };
    const abrir = async p => {
        await page.goto("http://localhost" + base + "#perfil/" + p.id);
        await page.locator(".pfIdentity h1", { hasText: p.nome.split(" ")[0] }).waitFor({ state: "attached" });
        await page.locator(".pfOffers[data-loaded]").waitFor({ state: "attached" });
        assert.equal(await page.locator('#pfCheckDialog, #pfV4 a[href*="/app/consultas"]').count(), 0);
    };
    const conferir = async (p, marcadas, titulo, tela = "perfil/" + p.id) => {
        await g.locator(marcadas ? "#direct" : ".objetivos").waitFor();
        assert.equal(page.url(), "http://localhost" + base + "#" + tela);
        assert.equal(await page.locator("dialog[open]").count(), 1);
        assert.equal(await g.locator('[aria-current="step"]').innerText(), "Escolher");
        assert.ok((await g.locator(".pessoaEscolhida").innerText()).includes(p.nome.split(" ")[0]));
        assert.match(await g.locator(".pessoaEscolhida").innerText(), tipo(p) === "PF" ? /CPF 529\.982\.247-25/ : /CNPJ 19\.131\.243\/0001-97/);
        assert.equal(await g.locator("#findPerson").count(), 0);
        if (titulo) assert.equal(await g.locator("h2").innerText(), titulo);
        if (marcadas) {
            const ativas = g.locator('.op[aria-pressed="true"]');
            assert.deepEqual(await ativas.evaluateAll(btns => btns.map(b => b.dataset.fonte)), marcadas);
            assert.equal(await g.locator(".op[aria-pressed=true]:is(:disabled,[hidden])").count(), 0);
            assert.equal(await g.locator("#justificar").isVisible(), false);
            // CNPJ em fonte pública não tem a etapa Justificar. Basta uma fonte que peça para ela voltar.
            const pede = tipo(p) === "PF" || catalogo(p).some(f => marcadas.includes(f.chave) && f.motivo !== false);
            assert.equal((await g.locator(".etapas li").allInnerTexts()).includes("Justificar"), pede);
        }
    };
    const cotar = async (comMotivo = true) => {
        if (comMotivo) await justificar(g, "Análise de Risco");
        await g.locator("#sendOrder:enabled").waitFor();
        assert.equal(await g.locator("#erroPedido").isVisible(), false);
        return cotacoes.at(-1);
    };
    const pista = {};
    const cores = alvo => alvo.evaluate(el => {
        const css = getComputedStyle(el);
        return [css.color, css.backgroundColor, getComputedStyle(el.querySelector("svg")).color];
    });
    const abertas = page.locator("dialog[open]");
    const protestos = lote => lote.pagina + "?fonte=protestos";
    const resultado = g.locator(".rpPessoa");
    const sugestaoSP = g.locator(".proximoPasso").getByText("Processos nos Tribunais de SP");
    let cotadas = 0;
    async function conferirDividas(lote) {
        await resultado.waitFor();
        assert.equal(await abertas.count(), 1);
        assert.equal(await page.evaluate(() => location.hash), "#consulta/" + protestos(lote).match(/lote\/(\d+)/)[1]);
        const pe = g.locator(".pe");
        const ficha = pe.getByRole("link", { name: "Abrir na Ficha", exact: true });
        assert.equal(await ficha.getAttribute("href"), "#perfil/" + pf.id);
        assert.equal(await pe.getByText("Voltar à Ficha").count(), 0);
        assert.equal(await page.locator(".pil").count(), 0);
        assert.equal(pedidos.length, 0);
        assert.equal(cotacoes.length, cotadas, "abrir um resultado não cota de novo");
    }
    await abrir(pf);
    if (process.env.ESTUDIO_CAPTURAS) {
        for (const [nome, historico] of [["vazia", []], ["cheia", dados.jaTem.dados.historico]]) {
            sim.historico = historico;
            await page.reload();
            await abrir(pf);
            for (const tema of ["claro", "escuro"]) {
                if (await page.locator("body.dark").count() !== Number(tema === "escuro")) await page.locator("#theme").evaluate(b => b.click());
                await captura("ficha-" + nome, tema);
                await abrirFaltasFicha(page);
                await captura("ficha-" + nome + "-filtro", tema);
                await irParaFicha(page, "resumo");
            }
        }
        sim.historico = [];
        await page.locator("#theme").evaluate(b => b.click());
        await page.reload();
        await abrir(pf);
    }
    for (const tema of ["claro", "escuro"]) {
        if (tema === "escuro") await page.locator("#theme").evaluate(b => b.click());
        assert.equal(await page.locator("body").evaluate(b => b.classList.contains("dark")), tema === "escuro");
        await abrirCategoriaFicha(page, "localizar");
        pista[tema] = await cores(page.locator(".pfHint").first());
        await irParaFicha(page, "resumo");
        await page.locator("#content").evaluate(el => el.scrollTop = 0);
        await abrirNovaConsultaFicha(page);
        await g.getByText("Para que é esta investigação?").waitFor();
        assert.match(await g.locator(".kick").innerText(), /Para Marina/);
        await captura("01-nova-consulta", tema);
        await g.getByRole("button", { name: /^Outro/ }).click();
        await conferir(pf, null, "Nova Consulta");
        await g.getByText("O que você quer fazer?").waitFor();
        assert.deepEqual(await g.locator("[data-goal]").evaluateAll(bs => bs.map(b => b.dataset.goal)),
            ["localizar", "bens", "dividas", "vinculos", "processos", "certidoes", "rural"]);
        await g.locator("[data-goal=localizar]").click();
        await conferir(pf, [quod], "Contatos");
        await g.locator('[data-a="back"]').click();
        await conferir(pf, null, "Nova Consulta");
        await fechar();
        await consultarNaCategoria(page, "dividas", ["protestos"]);
        await conferir(pf, ["protestos"], "Completar Dívidas e Protestos");
        await captura("02-oferta", tema);
        await fechar();
        await abrirCategoriaFicha(page, "processos");
        await page.click('[data-judicial="0"]');
        await conferir(pf, tjsp, "Processos");
        await captura("03-tribunal", tema);
        await fechar();
        await consultarNaCategoria(page, "localizar", [quod]);
        await conferir(pf, [quod], "Completar Contatos");
        await captura("04-quod", tema);
        await fechar();
    }
    await abrirOfertasFicha(page);
    await page.click("#allSources");
    await conferirGaveta(page, "Todas as Fontes", null, "largo");
    assert.equal(await g.locator('a[href*="/app/consultas"]').count(), 0);
    await g.locator("#find").fill("CADIN");
    await page.locator(".sourceOpen[data-fonte=cadin_nacional]").click();
    await conferir(pf, [cadin]);
    assert.match(await g.locator("h2").innerText(), /CADIN/);
    assert.equal(await g.locator(".kick").innerText(), catalogo(pf).find(f => f.chave === cadin).esfera);
    assert.match(await g.locator(".op .pr").innerText(), /R\$\s2,99/);
    assert.match(await g.locator(".precoDados").innerText(), /R\$\s2,99/);
    assert.equal(await g.locator("#sendOrder").innerText(), "Continuar");
    await g.locator('[data-a="back"]').click();
    await conferirGaveta(page, "Todas as Fontes", null, "largo");
    assert.equal(await g.locator("#find").inputValue(), "CADIN");
    await escaparGaveta(page, page.locator("#allSources"));
    await page.fill("#pfExplore", "OFAC");
    await page.locator(".pfOffer[data-consultar=ofac_sancoes]").click();
    await conferir(pf, ["ofac_sancoes"]);
    await fechar();
    assert.equal(cotacoes.length, 0);
    assert.equal(pedidos.length, 0);

    await abrir(pj);
    await abrirNovaConsultaFicha(page);
    await g.getByRole("button", { name: /^Outro/ }).click();
    await conferir(pj, null, "Nova Consulta");
    await g.locator("[data-goal=vinculos]").click();
    await conferir(pj, ["participacao_societaria", "cadastro"], "Vínculos");
    await fechar();
    // Em Identidade, a situação que ainda não tem resposta abre a gaveta do assunto só com ela marcada.
    await (await abrirCategoriaFicha(page, "identidade")).locator(".fqLinha", { hasText: "Não Consultado" }).first().click();
    await conferir(pj, ["cadastro"], "Completar Identidade");
    await fechar();
    // Sem consulta de crédito, a tela do assunto mostra a oferta dela. A base avulsa se escolhe na lista por categoria.
    await abrirFaltasFicha(page);
    await page.locator('#pfTelaFalta [data-fr-falta="credito_score_pj"]').check();
    await page.locator("#pfTelaFalta [data-fr-consultar]:visible, #pfCompletar:visible").first().click();
    await conferir(pj, ["credito_score_pj"]);
    await fechar();
    await abrirOfertasFicha(page);
    await page.click("#allSources");
    await page.click(".sourceOpen[data-fonte=tjsp_esaj_segundo_grau]");
    await conferir(pj, [tjsp[1]], "Processos");
    await fechar();
    await abrirCategoriaFicha(page, "processos");
    await page.click("[data-judicial='0']");
    await conferir(pj, tjsp, "Processos");
    await fechar();
    // Completar a categoria: a CND já vem marcada com a região do endereço da ficha.
    await abrirCategoriaFicha(page, "certidoes");
    await page.locator('.pfSection[data-categoria="certidoes"] [data-fq-falta]').click();
    await g.locator("#direct").waitFor();
    for (const fonte of regional) assert.equal(await g.locator(`.op[data-fonte=${fonte}]`).getAttribute("aria-pressed"), "true", fonte);
    assert.equal(await g.locator("#alvo-0-uf").inputValue(), "RJ");
    assert.equal(await g.locator("#alvo-0-municipio").inputValue(), "Rio de Janeiro");
    await g.locator('[data-a="close"]').click();
    await g.waitFor({ state: "detached" });
    for (const fonte of regional) {
        await consultarNaCategoria(page, "certidoes", [fonte]);
        await conferir(pj, [fonte], "Completar Certidões");
        assert.equal(await g.locator("#alvo-0-uf").inputValue(), "RJ");
        if (fonte === "cnd_municipal") assert.equal(await g.locator("#alvo-0-municipio").inputValue(), "Rio de Janeiro");
        const cotacao = await cotar(false);
        assert.match(await g.locator("#sendOrder").innerText(), /^Consultar/);
        assert.equal(cotacao.finalidade_sensivel, "");
        assert.deepEqual(cotacao.fontes, [fonte]);
        assert.equal(cotacao.dados_pf[0].documento, pj.documento);
        assert.equal(cotacao.dados_pf[0].uf, "RJ");
        if (fonte === "cnd_municipal") assert.equal(cotacao.dados_pf[0].municipio, "Rio de Janeiro");
        else assert.deepEqual(cotacao.dados_pf[0].cnd_estadual_ufs, ["RJ"]);
        await fechar();
    }
    // Cada Justiça abre só as fontes dela.
    sim.justicas = true;
    await page.reload();
    await abrir(pj);
    await abrirCategoriaFicha(page, "processos");
    for (const [i, fontes] of Object.entries({ 0: [...tjsp, "pdpj_processos_tjms_g1"], ...justicas })) {
        await page.click(`[data-judicial="${i}"]`);
        await g.locator("#direct .op[data-fonte]").first().waitFor();
        assert.deepEqual((await g.locator('.op[data-fonte][aria-pressed="true"]').evaluateAll(l => l.map(o => o.dataset.fonte))).sort(), [...fontes].sort());
        await fechar();
    }
    sim.justicas = false;
    await page.reload();
    await abrir(pj);
    assert.equal(pedidos.length, 0);
    console.log("Gaveta por pessoa, fontes, catálogo e CND", width, "OK");

    // No catálogo completo, todas as opções estaduais ficam à vista, mesmo além da sexta.
    sim.completo = true;
    sim.historico = [{ chave: "protestos", origem: "Protestos", estado: "Consultado", detalhes_url: protestos(dividas) }];
    // A gaveta guarda a ficha e o catálogo da pessoa por 2 minutos. O catálogo trocado
    // aqui, sem envio nem fim de lote, só chega a uma página nova.
    await page.reload();
    await abrir(pf);
    const estaduais = dados.catalogo.PF.filter(f => f.estado === "disponivel" &&
        /^(tj|certidao_tj|pdpj_processos_tj)/.test(f.chave)).map(f => f.chave);
    assert.ok(estaduais.length > 6);
    await abrirCategoriaFicha(page, "processos");
    await page.click('[data-judicial="0"]');
    await conferir(pf, estaduais, "Processos");
    assert.equal(await g.locator(".op").count(), estaduais.length);
    assert.equal(await g.locator("#maisFontes").count(), 0);
    await fechar();

    // O catálogo abre o lote salvo e volta ao histórico na mesma gaveta.
    await abrirOfertasFicha(page);
    cotadas = cotacoes.length;
    await page.click("#allSources");
    const historico = g.locator('[data-mode="past"]');
    await historico.click();
    const fonteSalva = g.locator('.sourceOpen[data-fonte="protestos"]');
    await fonteSalva.click();
    await conferirDividas(dividas);
    assert.deepEqual(detalhes, [dividas.final.consulta_lote_id]);
    assert.match(await resultado.locator(".creditoTotal strong").innerText(), /R\$\s*2\.492,86/);
    const registros = resultado.locator(".creditoCredor");
    assert.equal(await registros.count(), dividas.resultado.resumo.credores);
    // Um registro só: data, cidade e valor já estão na linha, sem abrir.
    assert.match(await registros.filter({ hasText: "2º Tabelionato de Protesto" }).innerText(), /Protesto de 20\/08\/2025[\s\S]*Campinas[\s\S]*1\.234,56/);
    await g.getByRole("button", { name: "Voltar", exact: true }).click();
    assert.equal(await historico.getAttribute("aria-pressed"), "true");
    assert.ok(await fonteSalva.isVisible());
    assert.equal(await abertas.count(), 1);
    const antesDeFechar = await page.locator("#pfV4").elementHandle();
    sim.historico = dados.comProtestos.dados.historico.filter(h => h.chave === "protestos");
    await fechar();
    await page.waitForFunction(el => !el.isConnected, antesDeFechar);
    await page.locator("#allSources").waitFor();

    // A oferta também reabre o lote salvo após falha na primeira leitura.
    sim.falha = true;
    await abrirCategoriaFicha(page, "dividas");
    await page.locator('.pfRow[data-preset="protestos"] .offerPrice').click();
    await conferir(pf, ["protestos"], "Dívidas e Protestos");
    await g.getByText("Ver Resultado").click();
    await g.getByText("Não foi possível abrir o resultado desta consulta.").waitFor();
    assert.equal(await page.locator(".pil").count(), 0);
    sim.falha = false;
    await g.getByRole("button", { name: "Tentar de Novo" }).click();
    await conferirDividas(semProtestos);
    await resultado.locator(".creditoTotal").getByText("Nada Consta", { exact: true }).waitFor();
    const vazia = resultado.locator(".rpLinhaFonte");
    assert.equal(await vazia.count(), 1);
    assert.match(await vazia.innerText(), /^Protestos[\s\S]*Nada Consta$/);
    assert.equal(await resultado.locator(".creditoCredor").count(), 0);
    const anteriores = leituras.length;
    const ficha = await page.locator("#pfV4").elementHandle();
    await fechar();
    await page.waitForFunction(el => !el.isConnected, ficha);
    assert.deepEqual(leituras.slice(anteriores).sort(), ["ficha", "perfil"]);
    await consultarNaCategoria(page, "localizar", [quod]);
    await conferir(pf, [quod], "Completar Contatos");
    assert.equal(pedidos.length, 0);
    assert.equal(cotacoes.length, cotadas);
    await fechar();

    await irParaFicha(page, "historico");
    await page.locator("summary", { hasText: "Editar as Anotações" }).click();
    await page.fill("#pfNote", "Rascunho sem salvar");
    await abrirCategoriaFicha(page, "localizar");
    assert.ok(await page.locator("#pfNote").isHidden());
    await consultarNaCategoria(page, "localizar", [quod]);
    await conferir(pf, [quod], "Completar Contatos");
    sim.valor = 7.25;
    const pedido = await cotar();
    assert.equal(pedido.finalidade_sensivel, "Análise de Risco");
    assert.equal(pedido.dados_pf[0].documento, pf.documento);
    assert.deepEqual(pedido.fontes, [quod]);
    assert.equal(pedidos.length, 0);
    assert.match(await g.locator("#sendOrder").innerText(), /Consultar, R\$\s7,25/);
    sim.pendente = true;
    await g.locator("#sendOrder").click();
    await g.locator('[aria-current="step"]', { hasText: "Consultando" }).waitFor();
    assert.equal(await g.locator('[data-a="back"]').isVisible(), false);
    assert.deepEqual(pedidos, [{ ...pedido, total_confirmado: sim.valor }]);
    const confirmados = ponte.filter(r => !r.previa);
    assert.equal(confirmados.length, 1);
    assert.equal(confirmados[0].caso_id, 42);
    assert.equal(confirmados[0].pessoas[0].id, pf.id);
    assert.equal(confirmados[0].finalidade, pedido.finalidade_sensivel);
    await fechar();
    await page.locator(".pil[data-final=false]").waitFor();
    await abrirFaltasFicha(page);
    await page.locator("#pfTelaFalta .frFalta:visible").last().scrollIntoViewIfNeeded();
    const scroll = page.locator(width <= 860 ? "#content" : ".pfQuadro");
    const top = await scroll.evaluate(el => el.scrollTop);
    assert.ok(top > 0);
    sim.pendente = false;
    await page.locator(".pil").click();
    await g.locator(".rpPessoa").waitFor();
    await sugestaoSP.waitFor();
    const idQuod = dados.lotes.localizar.final.consulta_lote_id;
    // Ao concluir, lê o lote para a última cena e o detalhe da pessoa para o resultado.
    assert.deepEqual(detalhes, [dividas.final.consulta_lote_id, idQuod, idQuod]);
    await fechar();
    await page.waitForFunction(() => document.querySelector('[data-check="quod"][data-completed]'));
    assert.equal(await page.locator("#pfConta progress").getAttribute("value"), "1");
    assert.ok(await page.locator(".pfFalta").isVisible());
    assert.ok(await scroll.evaluate((el, anterior) => Math.abs(el.scrollTop - Math.min(anterior, el.scrollHeight - el.clientHeight)) <= 1, top));
    assert.equal(await page.locator("#pfNote").inputValue(), "Rascunho sem salvar");
    assert.equal(await page.locator(".pil").count(), 0);
    await abrirCategoriaFicha(page, "localizar");
    await page.locator(`.pfSection[data-categoria="localizar"] [data-fq-abre="r:${quod}"]`).click();
    // A linha abre o painel curto da fonte. O resultado inteiro fica em Ver Consulta Completa.
    await g.getByRole("button", { name: /^Ver Consulta Completa/ }).click();
    await g.locator(".rpPessoa").waitFor();
    await sugestaoSP.waitFor();
    assert.deepEqual(detalhes, [dividas.final.consulta_lote_id, idQuod, idQuod, idQuod]);
    assert.equal(pedidos.length, 1);
    assert.equal(cotacoes.length, cotadas + 1);
    // O resultado salvo ganha o endereço da fonte; fechar devolve a ficha, que relê o histórico.
    assert.equal(page.url(), "http://localhost" + base + "#consulta/" + idQuod);
    const atual = await page.locator("#pfV4").elementHandle();
    await fechar();
    await page.waitForFunction(el => !el.isConnected, atual);
    await page.waitForFunction(h => location.hash === h, "#perfil/" + pf.id);
    console.log("Histórico, confirmação, pílula, contador, rolagem e rascunho", width, "OK");

    sim.completo = false;
    const caso = "caso/42";
    const painel = page.locator(".board > .gaveta[open]");
    const consultas = async () => {
        await painel.locator("[data-catalog]").click();
        await painel.locator(".sourceOpen").first().waitFor();
        assert.equal(await painel.locator('a[href*="/app/consultas"]').count(), 0);
    };
    for (const tema of ["claro", "escuro"]) {
        await page.locator("#theme").evaluate(b => b.click());
        assert.equal(await page.locator("body").evaluate(b => b.classList.contains("dark")), tema === "escuro");
        await page.goto("http://localhost" + base + "#" + caso);
        await page.locator("#world .root").waitFor();
        await page.click("#world .root");
        await painel.locator("#hits").waitFor();
        assert.equal(await painel.locator("#sub").evaluate(el => el.firstChild.textContent), "CPF 529.982.247-25");
        assert.equal(await painel.locator("#sub span").textContent(), "42 anos");
        assert.deepEqual(await painel.locator("#tags .badge").allTextContents(), ["CPF Regular", "Sem Registro de Óbito"]);
        assert.equal(await painel.locator('a[href*="/app/consultas"]').count(), 0);
        const contato = painel.locator("#hits");
        assert.equal(await contato.innerText(), "1 Pista");
        assert.deepEqual(await cores(contato), pista[tema]);
        assert.ok(await painel.evaluate(el => el.scrollWidth <= el.clientWidth + 1));
        await captura("06-quadro-painel", tema);
        await contato.hover();
        assert.deepEqual(await cores(contato), pista[tema]);
        await painel.locator('[data-a="close"]').focus();
        await page.keyboard.press("Tab");
        assert.ok(await contato.evaluate(el => el.matches(":focus-visible")));
        await consultas();
        await painel.locator(".sourceOpen[data-fonte=participacao_societaria]").click();
        await conferir(pf, ["participacao_societaria"], "Vínculos", caso);
        await captura("05-quadro-consultas", tema);
        await fechar();
        // A consulta toma a mesma coluna do detalhe, sem empilhar painéis.
        assert.equal(await page.locator(".board > dialog[open]").count(), 0);
        await page.click("#world .root");
        await painel.locator("#hits").waitFor();
        await fechar();
    }
    await page.click("#world .root");
    await consultas();
    await painel.locator("[data-mode=past]").click();
    await painel.locator(".sourceOpen[data-fonte=cadastro_quod]").click();
    await g.locator(".rpPessoa").waitFor();
    await sugestaoSP.waitFor();
    await fechar();
    await page.click("#world .root");
    await painel.locator("[data-sources]").click();
    await painel.locator(".outcome a.grow").click();
    await g.locator(".rpPessoa").waitFor();
    await sugestaoSP.waitFor();
    await fechar();
    // Fechar volta pelo histórico, que termina depois do clique.
    await page.waitForURL("http://localhost" + base + "#" + caso);
    await page.click("#world [data-id=empresa]");
    await painel.getByText("CNPJ Ativa").waitFor();
    assert.equal(await painel.locator("#sub").innerText(), "CNPJ 19.131.243/0001-97");
    await consultas();
    await painel.locator(".sourceOpen[data-fonte=credito_score_pj]").click();
    await conferir(pj, ["credito_score_pj"], "Crédito e Renda", caso);
    assert.equal(ponte.at(-1).previa, true);
    assert.equal(ponte.at(-1).caso_id, 42);
    assert.equal(ponte.at(-1).pessoas[0].id, pj.id);
    assert.equal(ponte.filter(r => !r.previa).length, 1);
    await fechar();
    assert.equal(previas.length, 4);
    for (const previa of previas) {
        assert.deepEqual(previa.fontes.toSorted(), tjsp);
        assert.equal(previa.dados_pf[0].documento, pf.documento);
    }
    assert.equal(cotacoes.length, cotadas + 1);
    assert.equal(pedidos.length, 1);
    assert.deepEqual(erros, []);
    console.log("Quadro, pista, histórico e seleção de outra pessoa no mesmo caso", width, "OK");

    // A gaveta abre no clique com o esqueleto da categoria. Ficha, catálogo e cadastro
    // saem juntos, a lista chega com eles e o preço por último, sem liberar o envio antes.
    const voltarDeOutraAba = () => page.evaluate(() => {
        for (const oculta of [true, false]) {
            Object.defineProperty(document, "hidden", { configurable: true, get: () => oculta });
            document.dispatchEvent(new Event("visibilitychange"));
        }
        delete document.hidden;
    });
    const marcarClique = () => page.evaluate(() => {
        const t = window.tempos = {};
        addEventListener("click", () => { t.clique = performance.now(); }, { capture: true, once: true });
        new MutationObserver((_, vigia) => {
            if (!document.querySelector("dialog.gaveta[open] .esqueletoGaveta .esOpcao")) return;
            vigia.disconnect();
            requestAnimationFrame(() => { t.esqueleto = performance.now(); });
        }).observe(document.body, { childList: true, subtree: true });
    });
    await abrir(pf);
    for (const tema of temas(["claro", "escuro"])) {
        if (await page.locator("body.dark").count() !== Number(tema === "escuro")) await page.locator("#theme").evaluate(b => b.click());
        Object.assign(sim, { atraso: 700, atrasoCotacao: 900 });
        // Na volta de outra aba o acervo descarta o que guardou. A ficha sai da rede.
        await voltarDeOutraAba();
        chegadas.length = respondidas.length = 0;
        await abrirCategoriaFicha(page, "dividas");
        await marcarClique();
        await page.locator('.pfSection[data-categoria="dividas"] [data-fq-falta]').click();
        const esqueleto = g.locator(".esqueletoGaveta");
        await esqueleto.locator(".esOpcao").first().waitFor();
        assert.deepEqual(respondidas, [], "O esqueleto aparece antes de qualquer resposta");
        await page.waitForFunction(() => window.tempos.esqueleto);
        const { clique, esqueleto: pintado } = await page.evaluate(() => window.tempos);
        assert.ok(pintado - clique < 150, "Esqueleto pintado em " + Math.round(pintado - clique) + " ms");
        assert.equal(await g.locator("h2").innerText(), "Completar Dívidas e Protestos");
        assert.equal(await esqueleto.getAttribute("aria-busy"), "true");
        assert.equal(await g.locator(".pe > .es-caixa").count(), 1);
        await captura("07-abrindo", tema);
        await marcarFontes(page, ["protestos"]);
        await conferir(pf, ["protestos"], "Completar Dívidas e Protestos");
        assert.deepEqual(chegadas.map(c => c.leitura).sort(), ["alvos", "catalogo", "ficha"]);
        assert.ok(Math.max(...chegadas.map(c => c.t)) < Math.min(...respondidas.map(r => r.t)),
            "Uma leitura esperou outra " + JSON.stringify({ chegadas, respondidas }));
        await justificar(g, "Análise de Risco");
        await g.locator(".pe .precoDados dd[data-conferindo]").first().waitFor();
        assert.ok(await g.locator("#sendOrder").isDisabled());
        assert.equal(await g.locator("#sendOrder").innerText(), "Conferindo Valor…");
        assert.equal(await g.locator(".pe .precoFaixa").getAttribute("aria-busy"), "true");
        await captura("08-preco-chegando", tema);
        await g.locator("#sendOrder:enabled").waitFor();
        assert.equal(await g.locator("[data-conferindo]").count(), 0);
        assert.match(await g.locator("#sendOrder").innerText(), /^Consultar, R\$\s7,25$/);
        await captura("09-pronta", tema);
        await fechar();
        // A segunda categoria da mesma pessoa abre sem ler de novo a ficha, o catálogo ou o cadastro.
        const lidas = chegadas.length;
        await abrirCategoriaFicha(page, "processos");
        await page.click('[data-judicial="0"]');
        await conferir(pf, tjsp, "Processos");
        assert.deepEqual(chegadas.slice(lidas), []);
        await fechar();
        // Nova Consulta espera na mesma largura e com o mesmo cabeçalho em que chega.
        await voltarDeOutraAba();
        await abrirNovaConsultaFicha(page);
        await esqueleto.waitFor();
        const caixas = () => g.evaluate(el => [el.offsetWidth, el.querySelector(".gt").offsetHeight, el.querySelector("h2").offsetTop, el.querySelector(".selo").offsetWidth]);
        const naEspera = await caixas();
        await captura("10-nova-consulta-abrindo", tema);
        await g.getByText("Para que é esta investigação?").waitFor();
        const chegou = await caixas();
        assert.ok(naEspera.every((v, i) => Math.abs(v - chegou[i]) <= 1), "A Nova Consulta mudou de tamanho " + JSON.stringify([naEspera, chegou]));
        await fechar();
    }
    Object.assign(sim, { atraso: 0, atrasoCotacao: 0 });
    // Em Consultas, a mesma gaveta do Quadro mostra a ficha sem escolher a pessoa nem sair da tela.
    for (const tema of temas(["claro", "escuro"])) {
        await page.goto("http://localhost" + base + "#inicio");
        await page.evaluate(t => localStorage.setItem("od-estudio-tema", t), tema === "escuro" ? "dark" : "light");
        await page.goto("http://localhost" + base + "#consultas");
        await page.reload();
        // No celular a lista já é uma gaveta, e a ficha abre por cima dela.
        const celular = width === 390, ficha = page.locator("body > dialog.gaveta[open]");
        if (celular) await page.click("#target .target");
        const linha = page.locator((celular ? "#matches" : "#people") + " .record", { hasText: pf.nome });
        await linha.locator(".verFicha").waitFor();
        // O resultado anterior e Ver Ficha dividem a mesma linha sem se cobrir, também com nome comprido.
        for (const texto of [null, "Endereços e Telefones com um nome de fonte bem comprido"]) {
            const folga = await linha.evaluate((el, texto) => {
                const peek = el.querySelector(".peek");
                if (texto) peek.querySelector("span, b").textContent = texto;
                return el.querySelector(".verFicha").getBoundingClientRect().left - peek.getBoundingClientRect().right;
            }, texto);
            assert.ok(folga >= 0, `Ver Ficha cobre o resultado anterior em ${-folga} px`);
            if (!texto) await captura("11-consultas", tema);
        }
        await linha.locator(".verFicha").click();
        await ficha.locator(".qPersonTopics .qRow").first().waitFor();
        await ficha.locator(".qOffers .qRow").first().waitFor();
        assert.equal(await ficha.locator("h2").innerText(), pf.nome);
        const texto = await ficha.innerText();
        assert.match(texto, /CPF 529\.982\.247-25\s*42 anos/);
        assert.match(texto, /Já na Ficha/);
        assert.doesNotMatch(texto, /Caso|Anotar|Pista/);
        assert.equal(await ficha.getByRole("link", { name: "Ficha Completa" }).getAttribute("href"), "#perfil/" + pf.id);
        assert.equal(await ficha.getByRole("button", { name: "Completar Ficha" }).count(), 1);
        await captura("12-consultas-ficha", tema);
        await ficha.locator('.qPersonTopics [data-open="telefones"]').click();
        await ficha.locator(".qRecord", { hasText: "(11) 90000-0001" }).waitFor();
        assert.equal(await ficha.locator("[data-register], [data-mark], [data-person]").count(), 0);
        await ficha.locator('[data-a="back"]').click();
        await ficha.locator('.qOffers [data-offer]').first().click();
        await ficha.locator("#direct").waitFor();
        assert.ok((await ficha.locator(".pessoaEscolhida").innerText()).includes(pf.nome.split(" ")[0]));
        await ficha.locator('[data-a="close"]').click();
        await ficha.waitFor({ state: "detached" });
        assert.equal(page.url(), "http://localhost" + base + "#consultas");
        assert.equal(await linha.locator(".person").getAttribute("aria-pressed"), "false");
    }
    assert.equal(pedidos.length, 1);
    assert.deepEqual(erros, []);
    sim.historico = [{ chave: "credito_score_pf", origem: "Score de Crédito", estado: "Consultado", resumo: creditoSalvo.destaque,
        credito: creditoSalvo, consultado_em: "17/12/2026", detalhes_url: creditoNegativado.pagina, indicador: { estado: "irregular", label: "Consta" } },
        { chave: "protestos", origem: "Protestos", estado: "Consultado", resumo: "4 Protestos",
            consultado_em: "17/12/2026", detalhes_url: dividas.pagina, indicador: { estado: "irregular", label: "Consta" },
            divida: { nada: false, total: 4, valor: null, registros: dividas.resultado.dividas.filter(d => d.fonte === "protestos") } }];
    const paginaCredito = creditoNegativado.pagina + "?fonte=credito_score_pf", data = iso => iso.split("-").reverse().join("/");
    sim.credito = { score: 138, maximo: 1000, faixa: "Baixo", zona: "baixo", atencao: true, biro: "Boa Vista", negativacoes: 4, negativado: 63031.94,
        scores: [{ base: "boavista", nome: "Boa Vista", fonte: "credito_score_pf", valor: 138, minimo: 0, maximo: 1000, faixa: "Baixo",
            motivo: null, zona: "baixo", data: "17/12/2026", url: paginaCredito }],
        bases: [{ base: "boavista", nome: "Boa Vista", fonte: "credito_score_pf", estado: "respondeu", url: paginaCredito }],
        itens: creditoSalvo.negativacoes.registros.map((r, i) => ({ id: "neg-" + i, credor: r.credor, valor: r.valor, data: data(r.debito),
            sai_em: data(r.debito.replace(/^\d+/, ano => Number(ano) + 5)), bases: ["boavista"], processos: 0 })), protestos: "respondeu" };
    await page.reload();
    await abrir(pf);
    const tela = (await abrirCategoriaFicha(page, "credito")).locator(".fcTela");
    await tela.waitFor();
    assert.match(await tela.innerText(), /4 Negativações\s+R\$\s63\.031,94/);
    assert.match(await page.locator('#pfV4 [data-categoria="dividas"] .pfLinha[data-linha="protestos"] .odSelo').textContent(), /4 Protestos/);
    assert.match(await tela.getByRole("button", { name: /^BANCO EXEMPLO/ }).first().innerText(), /50\.207,46/);
    if (process.env.ESTUDIO_CAPTURAS) for (const tema of ["claro", "escuro"]) {
        if (await page.locator("body.dark").count() !== Number(tema === "escuro")) await page.locator("#theme").evaluate(b => b.click());
        await tela.scrollIntoViewIfNeeded();
        await captura("ficha-credito", tema);
    }
    await tela.getByRole("button", { name: "Ver Todas" }).click();
    await g.getByRole("heading", { name: "Negativações", exact: true }).waitFor();
    assert.equal(await g.locator(".fcPainel button.fqLinha").count(), 4);
    sim.credito = null;
    assert.equal(pedidos.length, 1);
    assert.deepEqual(erros, []);

    // Da tela Pronto, a ficha entra na gaveta aberta. Consultar e voltar acontecem sem sair dela.
    for (const tema of temas(["claro", "escuro"])) {
        Object.assign(sim, { historico: [], envio: dividas });
        await page.goto("http://localhost" + base + "#inicio");
        await page.evaluate(t => localStorage.setItem("od-estudio-tema", t), tema === "escuro" ? "dark" : "light");
        await page.reload();
        await page.evaluate(detail => {
            window.fechadas = 0;
            EstudioGaveta.el.addEventListener("gaveta:fechada", () => window.fechadas++);
            EstudioGaveta.abrir({ tamanho: "medio", titulo: "Novo Caso", corpo: "Ficha Criada" });
            document.dispatchEvent(new CustomEvent("estudio:ver-ficha", { detail }));
        }, { id: pf.id, nome: pf.nome, documento: pf.documento, casoId: 42 });
        const jaTem = g.locator('.qPersonTopics [data-offer="dividas"]'), falta = g.locator('.qOffers [data-offer="dividas"]');
        const naFicha = async () => {
            await g.locator(".qDetails.solta .qOffers .qRow").first().waitFor();
            assert.equal(await g.locator("h2").innerText(), pf.nome);
            assert.equal(await page.locator("dialog[open]").count(), 1);
        };
        await naFicha();
        assert.equal(await falta.count(), 1);
        assert.equal(await jaTem.count(), 0);
        await captura("13-ficha-na-gaveta", tema);

        await g.getByRole("button", { name: "Completar Ficha" }).click();
        await g.locator("#direct.completarFicha").waitFor();
        assert.equal(await g.locator("h2").innerText(), "Completar Ficha");
        assert.equal(ponte.at(-1).caso_id, 42);
        await g.locator('[data-a="back"]').click();
        await naFicha();

        // O catálogo e a oferta também voltam para a ficha.
        await g.locator("[data-catalog]").click();
        await g.locator(".sourceOpen[data-fonte=cndt]").click();
        await g.locator("#direct").waitFor();
        await g.locator('[data-a="back"]').click();
        await naFicha();
        await falta.click();
        await g.locator("#direct").waitFor();
        assert.equal(await g.locator("h2").innerText(), "Completar Dívidas e Protestos");
        await g.locator('[data-a="back"]').click();
        await naFicha();

        const enviados = pedidos.length;
        await falta.click();
        await g.locator("#direct").waitFor();
        await cotar();
        await g.locator("#sendOrder").click();
        await resultado.waitFor();
        assert.equal(pedidos.length, enviados + 1);
        const pe = g.locator(".pe");
        assert.equal(await pe.getByText("Abrir na Ficha").count(), 0);
        await captura("14-voltar-a-ficha", tema);
        await pe.getByRole("link", { name: "Voltar à Ficha" }).click();
        await naFicha();
        assert.equal(await jaTem.count(), 1, "O resultado novo entra em Já na Ficha");
        assert.equal(await falta.count(), 0);
        assert.equal(await page.locator(".pil").count(), 0);
        await captura("15-ficha-atualizada", tema);

        // O resultado já salvo volta pelo botão e pela seta.
        await jaTem.click();
        await resultado.waitFor();
        await pe.getByRole("link", { name: "Voltar à Ficha" }).click();
        await naFicha();
        await jaTem.click();
        await resultado.waitFor();
        await g.locator('[data-a="back"]').click();
        await naFicha();
        assert.equal(await page.evaluate(() => window.fechadas), 0, "A gaveta não fecha no caminho");

        await g.getByRole("link", { name: "Ficha Completa" }).click();
        await page.locator(".pfIdentity h1", { hasText: pf.nome.split(" ")[0] }).waitFor({ state: "attached" });
        await g.waitFor({ state: "detached" });
        assert.equal(page.url(), "http://localhost" + base + "#perfil/" + pf.id);
        assert.equal(await page.evaluate(() => history.state?.caso), 42);
        assert.deepEqual(erros, []);
    }
    console.log("Ficha na gaveta, consulta e volta", width, "OK");
    await page.close();
    console.log("Gaveta na hora, leituras juntas e guardadas, preço por último", width, "OK");
}

try {
    for (const width of larguras([1440, 390])) await cenario(width);
} finally {
    await browser.close();
}
