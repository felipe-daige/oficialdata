import { larguras, temas } from "./cenarios.mjs";
import { assetsConsultas, componentes } from "./estudio-componentes.mjs";
import { chromium } from "./Admin/playwright.mjs";
import { readFileSync } from "node:fs";
import assert from "node:assert/strict";

// Rodapé de Consultas: soma a escolha na cota de cada eixo e o botão não quebra linha (28/12/2026).
const template = componentes(readFileSync("resources/views/autenticado/investigacao/estudio.blade.php", "utf8"))
    .match(/<template id="catalogTemplate">[\s\S]*?<\/template>/)[0]
    .replace(/<link[^>]+href="\/css\/([\w-]+\.css)[^>]*>/g, (_, file) =>
        "<style>" + readFileSync("public/css/" + file, "utf8") + "</style>");
const html = '<base href="http://localhost/">' + template + '<div id="workspace"></div>' + assetsConsultas();
const base = readFileSync("public/css/estudio-base.css", "utf8").replace(/url\(\/(css\/fonts\/[^)]+)\)/g, (_, arquivo) =>
    "url(data:font/woff2;base64," + readFileSync("public/" + arquivo, "base64") + ")");
const browser = await chromium.launch();
const texto = s => s.replace(/\s+/g, " ").trim();

async function conferir(width) {
    const page = await browser.newPage({ viewport: { width, height: 800 }, reducedMotion: "reduce" });
    const erros = [];
    page.on("pageerror", e => erros.push(e.message));
    await page.setContent(html);
    // Os tokens do tema claro e a fonte moram na página, fora da árvore isolada.
    await page.addStyleTag({ content: base });
    await page.evaluate(() => Promise.all([400, 500, 700].map(p => document.fonts.load(p + " 16px Archivo"))));
    for (const js of ["ficha-mascaras", "estudio-titulos", "estudio-identidade", "estudio-navegacao", "estudio-paginacao", "consulta-cota", "estudio-consumo",
        "estudio-rodape-preco", "estudio-pedido", "estudio-gaveta", "estudio-esqueleto", "estudio-familias", "estudio-fichas", "estudio-catalogo"])
        await page.addScriptTag({ path: "public/js/" + js + ".js" });
    await page.evaluate(() => {
        const shadow = document.querySelector("#workspace").attachShadow({ mode: "open" });
        shadow.append(document.querySelector("#catalogTemplate").content.cloneNode(true));
        const cota = (eixo, usado, limite, diaria) => ({ eixo, usado, limite, restante: limite - usado, diaria, peso: 1, cheia: false });
        const item = (chave, c) => ({ chave, nome: chave, grupo: "Teste", estado: "disponivel", marca: { nome: "Teste" },
            valor: 2, tipos: ["PF", "PJ"], pf: [], requisitos: [], cota: c });
        location.hash = "consultas";
        window.estudioCatalogo({ shadow, data: { itens: [
            item("a", cota("consultas", 18, 75, true)), item("b", cota("consultas", 18, 75, true)),
            item("c", cota("especiais", 30, 150, false)), item("d", cota("credito", 2, 30, false)), item("e", null)] },
        fichas: { pessoas: [{ id: 7, nome: "Empresa", documento: "11222333000181", historico: [] }] },
        familiaDoCatalogo: () => undefined, resolverPessoas: async () => ({ encontrados: [], nao_encontrados: [] }),
        contextoPedido: itens => ({ itens }), open: () => {} });
    });
    const celular = width <= 920;
    const hoje = celular ? "" : "Hoje";
    const barra = page.locator(celular ? "#cart" : "#bottom");
    const passo = async (nome, esperado) => {
        const selos = (await barra.locator(".seloConsumo").allInnerTexts()).map(s => s.replace(/\s+/g, ""));
        for (const tema of temas(["light", "dark"])) {
            await page.locator(".surface").evaluate((el, t) => {
                el.classList.toggle("dark", t === "dark");
                document.documentElement.style.colorScheme = t;
            }, tema);
            if (process.env.ESTUDIO_CAPTURAS) await barra.screenshot({ animations: "disabled",
                path: `${process.env.ESTUDIO_CAPTURAS}/${nome}-${width}-${tema}.png` });
        }
        const m = await barra.evaluate(el => {
            const b = el.querySelector(".odBotao.principal"), r = document.createRange();
            r.selectNodeContents(b);
            const linhas = new Set([...r.getClientRects()].filter(q => q.height > 8 && q.width > 1).map(q => Math.round(q.top / 12)));
            const caixa = el.getBoundingClientRect();
            return { linhas: linhas.size, alturaBotao: b.offsetHeight, altura: caixa.height,
                vaza: [...el.querySelectorAll("*")].filter(x => x.getClientRects().length).some(x => x.getBoundingClientRect().right > caixa.right + 1 ||
                    x.getBoundingClientRect().left < caixa.left + 8),
                cobre: [...el.querySelectorAll(".seloConsumo")].some(s => s.getBoundingClientRect().right > b.getBoundingClientRect().left
                    && s.getBoundingClientRect().bottom > b.getBoundingClientRect().top && s.getBoundingClientRect().top < b.getBoundingClientRect().bottom) };
        });
        if (process.env.ESTUDIO_MEDIR) return console.log(width, nome, selos, JSON.stringify(m));
        assert.deepEqual(selos, esperado, width + " " + nome);
        assert.ok(m.linhas === 1 && m.alturaBotao <= 48 && !m.vaza && !m.cobre && (!celular || m.altura <= 116), width + " " + nome + JSON.stringify(m));
    };
    const marcar = i => page.locator(`#list [data-a="s:${i}"]`).click();
    if (celular) {
        await marcar(0);
        await passo("sem-ficha", ["NaCota19/75"]);
        await page.locator('#cart [data-a="people"]').click();
        await page.locator("#matches .person").first().click();
        await page.click("#apply");
    } else {
        await page.locator("#people .person").first().click();
        await marcar(0);
    }
    await passo("uma", ["NaCota19/75" + hoje]);
    await marcar(1);
    await passo("duas", ["NaCota20/75" + hoje]);
    await marcar(2);
    await passo("dois-eixos", ["Consultas20/75", "Especiais31/150"]);
    await marcar(3);
    await passo("tres-eixos", ["Consultas20/75", "Especiais31/150", "Crédito3/30"]);
    await marcar(4);
    await passo("com-preco", []);
    assert.equal(texto(await barra.getByRole("button", { name: /Consultar 5/ }).innerText()), "Consultar 5, R$ 2,00");
    assert.equal(texto(await barra.textContent()).match(/R\$ 2,00/g).length, 1);
    assert.deepEqual(erros, []);
    await page.close();
}
try {
    await Promise.all(larguras([320, 360, 390, 1366]).map(conferir));
    console.log("Rodapé da seleção OK");
} finally {
    await browser.close();
}
