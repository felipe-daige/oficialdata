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
const restrita = { estado: "restrita", estado_label: "Restrita", disponivel: false, pedir_acesso_url: "https://wa.me/5500012345678" };
const browser = await chromium.launch({ executablePath: process.env.CHROMIUM_PATH });

async function cenario(width, tema) {
    const page = await browser.newPage({ viewport: { width, height: width === 390 ? 844 : 900 }, hasTouch: width === 390, reducedMotion: "reduce" });
    page.setDefaultTimeout(9000);
    const erros = [], salvos = [], buscas = [];
    let busca = restrita, salvo = {};
    page.on("pageerror", e => erros.push(e.message));
    await page.route("**/*", async route => {
        const req = route.request(), { pathname } = new URL(req.url());
        const json = (obj, status = 200) => route.fulfill({ json: obj, status });
        if (pathname === base) return route.fulfill({ contentType: "text/html", body: html });
        if (/^\/(js|css|images|binary_files)\//.test(pathname)) return route.fulfill({ path: "public" + pathname });
        if (pathname === base + "/inicio") return json({ casos: [], voltar: [], mudancas: [], atalhos: {} });
        if (pathname === base + "/perfil/" + pf.id) return json({
            rede: { raiz: "alvo", nos: [{ id: "alvo", rotulo: salvo.nome || pf.documento, documento: pf.documento, tipo_pessoa: "PF", estado: "raiz", nivel: 0 }], arestas: [] },
            pessoas: { alvo: pf.id }, estado: {}, revisao: 0 });
        if (pathname === base + "/ficha/" + pf.id) return json({ p: { id: pf.id, documento: pf.documento, nome: salvo.nome || null }, origens: [], marcas: {}, casos: [],
            dados: { historico: [], identidade: [], resumo: { nome: salvo.nome || null }, bens: [],
                informados: salvo.nascimento ? [{ campo: "nascimento", label: "Nascimento", valor: salvo.nascimento }] : [] } });
        if (pathname === base + "/catalogo/" + pf.id) return json(dados.catalogo.PF.map(f => f.chave === "investigativa_cpf" ? { ...f, ...restrita } : f));
        if (pathname === `${base}/alvos/${pf.id}/identidade`) {
            if (req.method() === "GET") return json({ falta: ["nome", "nascimento"], busca });
            const corpo = req.postDataJSON();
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
    // A linha restrita tem o desenho das outras: ícone e nome alinhados, e Pedir do tamanho do preço.
    const medidas = await g.evaluate(el => {
        const caixa = x => { const r = x.getBoundingClientRect(); return { x: r.x, dir: r.right, h: r.height, w: r.width }; };
        const ler = l => ({ linha: caixa(l), icone: caixa(l.querySelector(".odCategoria")), nome: caixa(l.querySelector("strong")), fim: caixa(l.querySelector(".qPrice, .odBotao")) });
        return { aberta: ler(el.querySelector(".qOffers button.qRow")), restritas: [...el.querySelectorAll(".qOffers .qRow.odLinhaRestrita")].map(ler) };
    });
    assert.ok(medidas.restritas.length);
    for (const r of medidas.restritas) {
        for (const k of ["icone", "nome"]) assert.ok(Math.abs(r[k].x - medidas.aberta[k].x) < 1, k + JSON.stringify(r));
        assert.ok(Math.abs(r.icone.w - medidas.aberta.icone.w) < 1 && Math.abs(r.fim.dir - medidas.aberta.fim.dir) < 1.5, JSON.stringify(medidas));
        assert.ok(r.fim.h <= 36 && Math.abs(r.linha.h - medidas.aberta.linha.h) <= 6, JSON.stringify(medidas));
    }
    await g.locator(".qOffers").scrollIntoViewIfNeeded();
    await g.locator(".qRow.odLinhaRestrita").last().scrollIntoViewIfNeeded();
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

    // Busca aberta: pede o motivo, preenche os campos e só grava depois de Salvar.
    busca = { disponivel: true, conhecida: false, automatica: false, preco: 19.9, na_cota: false };
    await abrir();
    await foto("basico-busca");
    const antes = salvos.length;
    await g.locator("[data-atalho]").click();
    await g.locator(".motivosConsulta").waitFor();
    assert.ok(await g.locator("[data-seguir]").isDisabled());
    assert.equal(buscas.length, 0);
    await g.locator('[data-motivo="Cobrança de Dívida"]').click();
    await g.locator("[data-seguir]").click();
    await g.getByText("Encontrado").waitFor();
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

    // Com o Quod, o botão abre a consulta comum.
    busca = { disponivel: true, preco: 9.9, na_cota: false, fonte: "cadastro_quod" };
    await abrir();
    await g.locator("[data-atalho]").click();
    await page.waitForFunction(() => !document.querySelector(".fnBasico"));
    assert.equal(buscas.length, 1);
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
        assert.ok(folgas.every(f => f >= 6), `${width} ${classe} ${estado}: ${folgas}`);
    }
    await page.close();
    console.log("Círculo longe do nome", width, "OK");
}
try {
    for (const width of larguras([390, 1366])) {
        await circulo(width);
        for (const tema of temas(["claro", "escuro"])) await cenario(width, tema);
    }
} finally {
    await browser.close();
}
