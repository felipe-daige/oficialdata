import { larguras, temas } from "./cenarios.mjs";
import assert from "node:assert/strict";
import { readFileSync } from "node:fs";
import { chromium } from "./Admin/playwright.mjs";
import { componentes } from "./estudio-componentes.mjs";
import { amostras } from "./estudio-amostras.mjs";

// A ficha criada só com o CPF pede nome e nascimento. Nenhuma rota sai do Playwright.
const dados = amostras(), base = "/app/investigacao/estudio";
const html = componentes(readFileSync("resources/views/autenticado/investigacao/estudio.blade.php", "utf8"))
    .replace(/{{.*?}}/g, "test").replace('data-saldo="test"', 'data-saldo="150"').replace('name="finalidade-min" content="test"', 'name="finalidade-min" content="10"')
    .replace(/"usado":"[^"]*"/, '"usado":null').replace(/"ultimo":"[^"]*"/, '"ultimo":null');
const pf = dados.busca.pessoas[0];
const pj = { id: 77, documento: "11222333000181" };
let feitas = [];
const restrita = { estado: "restrita", estado_label: "Restrita", disponivel: false, pedir_acesso_url: "https://wa.me/5500012345678" };
const certidao = (chave, nome, ufs = null, categoria = "judicial") => ({ chave, nome, ufs, categoria, estado: "disponivel", esfera: "Tribunal", valor: 4.9, tipos: ["PF"], requisitos: [], cota: null });
const certidoes = [certidao("cndt", "CNDT", null, "fiscal"), certidao("cnd_estadual", "CND Estadual", null, "fiscal"), certidao("certidao_stj", "Certidão STJ"),
    certidao("certidao_mpf", "Certidão MPF"), certidao("certidao_tjsp_civel", "Cível (TJSP)"), certidao("certidao_mpsp_civel", "Cível (MPSP)"),
    certidao("certidao_trf3", "TRF3", ["SP", "MS"]), certidao("certidao_trf6_civel", "TRF6"), certidao("certidao_tjba_civel", "Cível (TJBA)", ["BA"])];
const browser = await chromium.launch({ executablePath: process.env.CHROMIUM_PATH });

async function cenario(width, tema) {
    const page = await browser.newPage({ viewport: { width, height: width === 390 ? 844 : 900 }, hasTouch: width === 390, reducedMotion: "reduce" });
    page.setDefaultTimeout(9000);
    const erros = [], salvos = [], buscas = [];
    let busca = restrita, salvo = {}, comCertidoes = false, falhaSalvar = false;
    page.on("pageerror", e => erros.push(e.message));
    await page.route("**/*", async route => {
        const req = route.request(), { pathname } = new URL(req.url());
        const json = (obj, status = 200) => route.fulfill({ json: obj, status });
        if (pathname === base) return route.fulfill({ contentType: "text/html", body: html });
        if (/^\/(js|css|images|binary_files)\//.test(pathname)) return route.fulfill({ path: "public" + pathname });
        if (pathname === base + "/inicio") return json({ casos: [], voltar: [], mudancas: [], atalhos: {} });
        if (pathname === base + "/perfil/" + pj.id) return json({
            rede: { raiz: "alvo", nos: [{ id: "alvo", rotulo: salvo.nome || pj.documento, documento: pj.documento, tipo_pessoa: "PJ", estado: "raiz", nivel: 0 }], arestas: [] },
            pessoas: { alvo: pj.id }, estado: {}, revisao: 0 });
        if (pathname === base + "/ficha/" + pj.id) return json({ p: { ...pj, nome: salvo.nome || null }, origens: [], marcas: {}, casos: [],
            dados: { historico: [], leitura: { respostas: {}, passos: [] }, identidade: [], resumo: {}, bens: [] } });
        if (pathname === base + "/catalogo/" + pj.id) return json(dados.catalogo.PJ);
        if (pathname === `${base}/alvos/${pj.id}/identidade`) {
            if (req.method() === "GET") return json({ falta: ["nome"], busca: { disponivel: true, preco: 0, na_cota: false, receita: true } });
            salvos.push(req.postDataJSON());
            salvo = { nome: "ATLAS COMERCIO LTDA" };
            return json({ ...pj, ...salvo });
        }
        if (pathname === base + "/perfil/" + pf.id) return json({
            rede: { raiz: "alvo", nos: [{ id: "alvo", rotulo: salvo.nome || pf.documento, documento: pf.documento, tipo_pessoa: "PF", estado: "raiz", nivel: 0 }], arestas: [] },
            pessoas: { alvo: pf.id }, estado: {}, revisao: 0 });
        if (pathname === base + "/ficha/" + pf.id) return json({ p: { id: pf.id, documento: pf.documento, nome: salvo.nome || null }, origens: [], marcas: {}, casos: [],
            dados: { historico: feitas, leitura: { respostas: {}, passos: [] }, identidade: [], resumo: { nome: salvo.nome || null }, bens: [],
                informados: salvo.nascimento ? [{ campo: "nascimento", label: "Nascimento", valor: salvo.nascimento }] : [] } });
        if (pathname === base + "/consultas/alvos") return json({ encontrados: [{ documento: pf.documento, pessoa_id: pf.id, tipo_pessoa: "PF", dados_pf: {} }] });
        if (pathname === base + "/catalogo/" + pf.id && comCertidoes) return json(certidoes);
        if (pathname === base + "/catalogo/" + pf.id) return json(dados.catalogo.PF.map(f => ["investigativa_cpf", "protestos", "rfb_representacao_penal"].includes(f.chave) || /^process/.test(f.categoria) ? { ...f, ...restrita } : f));
        if (pathname === `${base}/alvos/${pf.id}/identidade`) {
            if (req.method() === "GET") return json({ falta: ["nome", "nascimento"], busca });
            const corpo = req.postDataJSON();
            if (falhaSalvar) {
                falhaSalvar = false;
                return json({ message: "A ficha não respondeu." }, 503);
            }
            salvos.push(corpo);
            if (corpo.nascimento === "31/02/1975") return json({ errors: { nascimento: ["Confira a data de nascimento, no formato dd/mm/aaaa."] } }, 422);
            salvo = corpo;
            return json({ id: pf.id, documento: pf.documento, nome: corpo.nome });
        }
        if (pathname === "/app/investigacao/identidade") {
            buscas.push(req.postDataJSON());
            return json({ success: true, preco: 19.9, nome: "MARINA TELES", nascimento: "1975-02-03", mae: null, do_cache: false });
        }
        return json({}, 404);
    });
    const g = page.locator("#gaveta[open], dialog.gaveta[open]").first();
    const foto = async nome => process.env.EVIDENCIAS_DIR && page.screenshot({ path: `${process.env.EVIDENCIAS_DIR}/${nome}-${width}-${tema}.png` });
    const abrir = async () => {
        salvo = {};
        await page.goto("http://localhost" + base + "#inicio");
        await page.evaluate(t => localStorage.setItem("od-estudio-tema", t), tema === "escuro" ? "dark" : "light");
        await page.reload();
        await page.waitForFunction(() => window.EstudioGaveta && window.EstudioAlvos);
        await page.evaluate(detail => document.dispatchEvent(new CustomEvent("estudio:ver-ficha", { detail })), { id: pf.id, nome: pf.documento, documento: pf.documento });
        await g.locator(".fnBasico").waitFor();
        await g.locator(".qOffers .qRow").first().waitFor();
    };
    const semRolagem = async () => assert.ok(await g.evaluate(el => [el, el.querySelector(".corpo")].every(x => x.scrollWidth <= x.clientWidth)));

    // Busca fechada para a conta: digitar vem primeiro, com o pedido de acesso embaixo.
    await abrir();
    assert.match(await g.locator(".fbCaixa").innerText(), /Comece por Aqui[\s\S]*Nome Completo[\s\S]*Nascimento[\s\S]*Salvar[\s\S]*Pedir Acesso/);
    await semRolagem();
    await foto("basico-restrita");
    // A linha restrita tem o desenho das outras: ícone e nome alinhados, e o cadeado do tamanho do preço.
    const medidas = await g.evaluate(el => {
        const caixa = x => { const r = x.getBoundingClientRect(); return { x: r.x, dir: r.right, h: r.height, w: r.width }; };
        const ler = l => ({ linha: caixa(l), icone: caixa(l.querySelector(".odCategoria")), nome: caixa(l.querySelector("strong")), fim: caixa(l.querySelector(".qPrice, .odBotao")) });
        return { aberta: ler(el.querySelector(".qOffers button.qRow")), restritas: [...el.querySelectorAll(".qOffers .qRow:has(.qCadeado)")].map(ler) };
    });
    assert.ok(medidas.restritas.length);
    for (const r of medidas.restritas) {
        for (const k of ["icone", "nome"]) assert.ok(Math.abs(r[k].x - medidas.aberta[k].x) < 1, k + JSON.stringify(r));
        assert.ok(Math.abs(r.icone.w - medidas.aberta.icone.w) < 1 && Math.abs(r.fim.dir - medidas.aberta.fim.dir) < 1.5, JSON.stringify(medidas));
        assert.ok(r.fim.h <= 36 && Math.abs(r.linha.h - medidas.aberta.linha.h) <= 6, JSON.stringify(medidas));
    }
    await g.locator(".qOffers").scrollIntoViewIfNeeded();
    await g.locator(".qOffers .qRow:has(.qCadeado)").last().scrollIntoViewIfNeeded();
    await foto("linhas-restritas");

    await g.locator(".fnBasico button").click();
    await g.getByText("Digite o nome ou o nascimento.").waitFor();
    await g.locator("#fbNome").fill("Marina Teles");
    await g.locator("#fbNasc").pressSequentially("31021975");
    assert.equal(await g.locator("#fbNasc").inputValue(), "31/02/1975");
    await g.locator(".fnBasico button").click();
    await g.getByText("Confira a data de nascimento").waitFor();
    assert.equal(await g.locator("#fbNome").inputValue(), "Marina Teles");
    await g.locator("#fbNasc").fill("03/02/1975");
    await g.locator(".fnBasico button").click();
    await page.waitForFunction(() => document.querySelector("dialog.gaveta[open] h2")?.textContent === "Marina Teles");
    await g.locator(".qOffers .qRow").first().waitFor();
    assert.equal(await g.locator(".fnBasico").count(), 0);
    assert.deepEqual(salvos.at(-1), { nome: "Marina Teles", nascimento: "03/02/1975" });
    assert.equal(buscas.length, 0);

    // Busca aberta: pede o motivo, e o que ela acha já entra na ficha, sem confirmar. Se gravar falhar, os campos ficam prontos.
    busca = { disponivel: true, conhecida: false, automatica: false, preco: 19.9, na_cota: false };
    await abrir();
    await foto("basico-busca");
    const antes = salvos.length;
    falhaSalvar = true;
    await g.locator("[data-atalho]").click();
    await g.locator(".motivosConsulta").waitFor();
    assert.ok(await g.locator("[data-seguir]").isDisabled());
    assert.equal(buscas.length, 0);
    await g.locator('[data-motivo="Cobrança de Dívida"]').click();
    await g.locator("[data-seguir]").click();
    await g.getByText("Encontrado").waitFor();
    await g.getByText("A ficha não respondeu.").waitFor();
    assert.equal(await g.locator("[data-atalho]").count(), 0);
    assert.equal(buscas[0].preco_confirmado, 19.9);
    assert.equal(buscas[0].finalidade, "Cobrança de Dívida");
    assert.equal(await g.locator("#fbNasc").inputValue(), "03/02/1975");
    assert.equal(salvos.length, antes);
    await semRolagem();
    await foto("basico-encontrado");
    await g.locator(".fnBasico button").click();
    await page.waitForFunction(() => /Marina Teles/i.test(document.querySelector("dialog.gaveta[open] h2")?.textContent));
    assert.equal(salvos.length, antes + 1);
    assert.equal(buscas.length, 1);
    await abrir();
    await g.locator("[data-atalho]").click();
    await g.locator('[data-motivo="Cobrança de Dívida"]').click();
    await g.locator("[data-seguir]").click();
    await page.waitForFunction(() => /Marina Teles/i.test(document.querySelector("dialog.gaveta[open] h2")?.textContent));
    assert.equal(await g.locator(".fnBasico").count(), 0);
    assert.deepEqual(salvos.at(-1), { nome: "MARINA TELES", nascimento: "03/02/1975" });
    buscas.pop();

    // Com o Quod, o botão abre a consulta comum.
    busca = { disponivel: true, preco: 9.9, na_cota: false, fonte: "cadastro_quod" };
    await abrir();
    await g.locator("[data-atalho]").click();
    await page.waitForFunction(() => !document.querySelector(".fnBasico"));
    assert.equal(buscas.length, 1);

    // Certidões abre com a nacional que falta já marcada, como na Ficha. O estado traz as dele e conserva a escolha.
    comCertidoes = true;
    await abrir();
    await g.locator('.qOffers [data-offer="certidoes"]').click();
    await g.locator("#trocarEstado").waitFor();
    const lista = () => g.locator("#options .op").evaluateAll(l => l.map(o => [o.querySelector("b").textContent, o.ariaPressed]));
    assert.deepEqual(await lista(), [["CNDT", "true"], ["CND Estadual", "false"], ["Certidão STJ", "false"], ["Certidão MPF", "false"]]);
    await foto("certidoes-nacionais");
    await g.locator("#trocarEstado").selectOption("SP");
    await g.getByText("Cível (TJSP)").waitFor();
    assert.deepEqual((await lista()).sort(), [["CNDT", "true"], ["CND Estadual", "false"], ["Cível (TJSP)", "false"], ["Cível (MPSP)", "false"],
        ["TRF3", "false"], ["Certidão STJ", "false"], ["Certidão MPF", "false"]].sort());
    await semRolagem();
    await foto("certidoes-estado");
    await g.locator("#trocarEstado").selectOption("MG");
    await g.getByText("TRF6").waitFor();
    assert.equal(await g.getByText("Cível (TJSP)").count(), 0);
    comCertidoes = false;

    // O valor fica sempre na direita, no meio da linha, e a restrita segue as mesmas colunas.
    for (const chave of ["vinculos", "processos", "localizar"]) {
        await abrir();
        await g.locator(`.qOffers button[data-offer="${chave}"]`).click();
        await g.locator("#options .op").first().waitFor();
        const ops = await g.locator("#options .op").evaluateAll(l => l.filter(o => o.checkVisibility()).map(o => {
            const c = x => x.getBoundingClientRect(), r = c(o), fim = o.querySelector(".pr > *, a.odBotao"), ini = o.querySelector(".ck, .odCadeado"), b = c(o.querySelector("b"));
            return { nome: o.querySelector("b").textContent, folga: r.right - c(fim).right, meio: Math.abs((c(fim).top + c(fim).bottom - r.top - r.bottom) / 2), ini: c(ini).x - r.x, texto: b.x - r.x, sobra: c(fim).x - b.x };
        }));
        for (const o of ops) assert.ok(o.folga <= 10 && o.meio <= 2 && Math.abs(o.ini - ops[0].ini) < 1 && Math.abs(o.texto - ops[0].texto) < 1 && o.sobra > 90, width + JSON.stringify(ops));
        if (chave === "vinculos") assert.equal(await g.locator("#options .op.odLinhaRestrita").count(), 1);
        await semRolagem();
        await foto("valor-" + chave);
    }

    // A Ficha Completa pede o mesmo no Resumo e mostra a restrita em Falta Consultar.
    busca = restrita;
    salvo = {};
    const caixa = page.locator("#pfBasico .fbCaixa"), total = salvos.length;
    await page.goto("http://localhost" + base + "#inicio");
    await page.reload();
    await page.waitForFunction(() => window.EstudioGaveta);
    await page.evaluate(id => { location.hash = "#perfil/" + id; }, pf.id);
    await caixa.locator("#fbNome").waitFor();
    await page.locator(".pfOffers[data-loaded]").waitFor({ state: "attached" });
    const cabe = async onde => {
        assert.ok(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth), onde);
        assert.deepEqual(await page.locator("#pfBasico, #pfTelaFalta").evaluateAll(l => l.flatMap(el => [...el.querySelectorAll("*")]
            .filter(x => x.checkVisibility() && !x.closest("svg, .frFiltros") && x.getBoundingClientRect().right > el.getBoundingClientRect().right + 1).map(x => x.className))), [], onde);
    };
    assert.match(await caixa.innerText(), /Comece por Aqui[\s\S]*Nome Completo[\s\S]*Nascimento[\s\S]*Salvar[\s\S]*Pedir Acesso/);
    await cabe("resumo");
    await foto("pagina-restrita");
    await caixa.locator("#fbNome").fill("Marina Teles");
    const ir = async chave => {
        if (width <= 860) await page.evaluate(c => document.querySelector(`[data-pf-ir="${c}"]`).click(), chave);
        else if (chave === "falta") await page.locator("#pfConta").click();
        else await page.locator('.pfMenu [data-pf-ir="identidade"]').click();
    };
    await ir("falta");
    await page.locator("#pfTelaFalta .frFalta.odLinhaRestrita").first().waitFor();
    assert.ok(await caixa.isHidden());
    const linhas = await page.locator("#pfTelaFalta").evaluate(el => {
        const ler = l => [...l.children].map(x => x.getBoundingClientRect()).map(r => ({ x: r.x, h: r.height, meio: r.x + r.width / 2 }));
        return { aberta: ler(el.querySelector("label.frFalta:not(.frCabeca)")), restritas: [...el.querySelectorAll(".frFalta.odLinhaRestrita")].map(ler) };
    });
    for (const [cadeado, , nome, pedir] of linhas.restritas) {
        assert.ok(Math.abs(cadeado.meio - linhas.aberta[0].meio) <= 2 && Math.abs(nome.x - linhas.aberta[2].x) < 1 && pedir.h <= 36, JSON.stringify(linhas));
    }
    assert.match(await page.locator("#pfTelaFalta .odLinhaRestrita a").first().getAttribute("href"), /^https:\/\/wa\.me/);
    await cabe("falta");
    await page.locator("#pfTelaFalta .odLinhaRestrita").first().scrollIntoViewIfNeeded();
    await foto("pagina-falta");
    await ir("resumo");
    // Trocar de categoria não perde o que foi digitado.
    assert.equal(await caixa.locator("#fbNome").inputValue(), "Marina Teles");
    await caixa.locator("#fbNasc").fill("03/02/1975");
    await caixa.locator(".fnBasico button").click();
    await page.waitForFunction(() => document.querySelector("#pfV4 h1")?.textContent === "Marina Teles");
    assert.equal(await page.locator(".fnBasico").count(), 0);
    assert.deepEqual(salvos.slice(total), [{ nome: "Marina Teles", nascimento: "03/02/1975" }]);

    // Com consulta feita, a ficha abre num assunto no computador, e o básico continua no alto.
    salvo = {};
    feitas = [{ chave: "cndt", origem: "CNDT", estado: "Consultado", indicador: { estado: "nao_encontrado", label: "Nada Consta" }, detalhes_url: "/app/consulta/lote/5?fonte=cndt" }];
    await page.goto("http://localhost" + base + "#perfil/" + pf.id);
    await page.reload();
    await caixa.locator(".fbTem").waitFor();
    await page.locator('#pfV4 [data-pf-ir="certidoes"]:visible').first().click();
    await caixa.waitFor({ state: "hidden" });
    feitas = [];

    // Empresa sem razão social: um clique lê a Receita, sem motivo e sem preço, na gaveta e na página.
    for (const onde of ["gaveta", "pagina"]) {
        salvo = {};
        await page.goto("http://localhost" + base + "#inicio");
        await page.reload();
        await page.waitForFunction(() => window.EstudioGaveta && window.EstudioAlvos);
        await page.evaluate(([id, documento, solta]) => solta ? document.dispatchEvent(new CustomEvent("estudio:ver-ficha", { detail: { id, documento, nome: documento } }))
            : location.hash = "#perfil/" + id, [pj.id, pj.documento, onde === "gaveta"]);
        const bloco = onde === "gaveta" ? g.locator(".fbCaixa") : caixa;
        await bloco.locator("[data-atalho]").waitFor();
        assert.match(await bloco.innerText(), /CNPJ[\s\S]*Falta Razão Social[\s\S]*Só Tem o CNPJ\?[\s\S]*Grátis[\s\S]*Razão Social/);
        assert.equal(await bloco.locator("#fbNasc").count(), 0);
        await foto("empresa-" + onde);
        await bloco.locator("[data-atalho]").click();
        await page.waitForFunction(s => /Atlas/i.test(document.querySelector(s)?.textContent), onde === "gaveta" ? "dialog.gaveta[open] h2" : "#pfV4 h1");
        assert.deepEqual(salvos.at(-1), { receita: true });
        assert.equal(await page.locator(".fnBasico").count(), 0);
        await page.keyboard.press("Escape");
    }

    // Busca aberta na página: o motivo, e o resultado já na ficha.
    busca = { disponivel: true, conhecida: false, automatica: false, preco: 19.9, na_cota: false };
    salvo = {};
    await page.goto("http://localhost" + base + "#perfil/" + pf.id);
    await page.reload();
    assert.match(await caixa.locator(".fbTem").innerText(), /^CPF\s+Falta Nome\s+Falta Nascimento$/);
    await caixa.locator("[data-atalho]").click();
    await caixa.locator(".motivosConsulta").waitFor();
    await cabe("motivo");
    await foto("pagina-motivo");
    await caixa.locator('[data-motivo="Cobrança de Dívida"]').click();
    await caixa.locator("[data-seguir]").click();
    await page.waitForFunction(() => !document.querySelector(".fnBasico"));
    assert.equal(buscas.length, 2);
    assert.deepEqual(salvos.at(-1), { nome: "MARINA TELES", nascimento: "03/02/1975" });
    await foto("pagina-salva");
    assert.deepEqual(erros, []);
    await page.close();
    console.log("Básico da ficha", width, tema, "OK");
}
// O círculo de marcar nunca encosta no nome da fonte, marcado ou não.
async function circulo(width) {
    const page = await browser.newPage({ viewport: { width, height: 800 } });
    const op = marcado => `<button type="button" class="op" aria-pressed="${marcado}"><span class="marca"></span><span><b>Endereços e Telefones</b><span class="apoio">Quod</span></span><span class="pr">R$ 9,90</span><span class="ck">✓</span></button>`;
    for (const classe of ["escolhaFamilia", "motivoPrimeiro", "completarFicha", "escolhaCreditoCompleto"]) for (const estado of ["", "data-estado"]) {
        await page.setContent(`<dialog class="gaveta" open><div class="corpo"><form class="passo ${classe}" id="direct" ${estado}><div id="options">${op(false)}${op(true)}</div></form></div></dialog>`);
        for (const css of ["estudio-base", "estudio-gaveta", "estudio-consultas"]) await page.addStyleTag({ path: "public/css/" + css + ".css" });
        const folgas = await page.locator(".op").evaluateAll(l => l.map(o => {
            const ck = o.querySelector(".ck"), c = ck.getBoundingClientRect(), vizinho = [...o.children].filter(x => x !== ck && x.getBoundingClientRect().width)
                .map(x => x.getBoundingClientRect().left).sort((a, b) => a - b)[0];
            return vizinho - (c.left + c.width / 2 + ck.offsetWidth / 2);
        }));
        assert.ok(folgas.every(f => f >= 5.9), `${width} ${classe} ${estado}: ${folgas}`);
    }
    await page.close();
    console.log("Círculo longe do nome", width, "OK");
}
// Com o nome mais longo e qualquer selo, o valor fica na direita e nenhuma palavra se parte.
async function valorNaDireita(width) {
    const page = await browser.newPage({ viewport: { width, height: 800 }, reducedMotion: "reduce" });
    await page.route("http://localhost/**", route => route.fulfill({ path: "public" + new URL(route.request().url()).pathname }));
    await page.setContent('<base href="http://localhost/"><body></body>');
    for (const css of ["estudio-base", "estudio-gaveta", "estudio-consultas", "consulta-cota"]) await page.addStyleTag({ path: "public/css/" + css + ".css" });
    await page.addScriptTag({ path: "public/js/consulta-cota.js" });
    const medidas = await page.evaluate(async () => {
        const { seloConsumo: selo, seloParConsumo: par } = window, pago = { tipo: "pago", valor: 37.52 };
        const selos = [selo({ tipo: "gratis", usado: 0, limite: 15 }), selo({ tipo: "cota", usado: 170, limite: 175, diaria: true }), selo(pago),
            selo({ ...pago, a_partir: true }), par(selo({ tipo: "cota", usado: 175, limite: 175 }), selo(pago)), selo({ tipo: "gratis" })];
        document.body.style.margin = 0;
        document.body.innerHTML = `<dialog class="gaveta" open style="inset:0;margin:0;padding:0;border:0;width:100%;max-width:560px"><div class="corpo"><form class="passo escolhaFamilia" id="direct"><div id="options">${selos.map(s =>
            `<button type="button" class="op"><span class="marca"></span><span><b>Participações Societárias</b><span class="recomenda">Recomendada</span><span class="apoio">Receita Federal</span></span><span class="pr">${s}</span><span class="ck">✓</span></button>`).join("")}</div></form></div></dialog>`;
        await document.fonts.load("600 16px Archivo");
        await document.fonts.ready;
        return [...document.querySelectorAll(".op")].map(op => {
            const r = op.getBoundingClientRect(), p = op.querySelector(".pr").getBoundingClientRect(), b = op.querySelector("b");
            const faixa = document.createRange();
            faixa.setStart(b.firstChild, 0);
            faixa.setEnd(b.firstChild, "Participações".length);
            return { folga: r.right - p.right, meio: Math.abs(p.top + p.bottom - r.top - r.bottom) / 2, partes: faixa.getClientRects().length, sobrepoe: b.getBoundingClientRect().right > p.left + 1 };
        });
    });
    assert.ok(medidas.every(m => m.folga <= 6 && m.meio <= 2 && m.partes === 1 && !m.sobrepoe), width + JSON.stringify(medidas));
    if (process.env.EVIDENCIAS_DIR) await page.screenshot({ path: `${process.env.EVIDENCIAS_DIR}/selos-${width}.png` });
    await page.close();
    console.log("Valor na direita", width, "OK");
}
try {
    for (const width of larguras([320, 390, 1366])) await valorNaDireita(width);
    for (const width of larguras([390, 1366])) {
        await circulo(width);
        for (const tema of temas(["claro", "escuro"])) await cenario(width, tema);
    }
} finally {
    await browser.close();
}
