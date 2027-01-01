// Consultas ocupa a tela em qualquer largura, alinhada ao cabeçalho e sem sobra só de um lado.
import { larguras, temas } from "./cenarios.mjs";
import assert from "node:assert/strict";
import { readFileSync } from "node:fs";
import { chromium } from "./Admin/playwright.mjs";
import { componentes } from "./estudio-componentes.mjs";
import { evidencias } from "../Frontend/support/caminhos.mjs";

const html = componentes(readFileSync("resources/views/autenticado/investigacao/estudio.blade.php", "utf8"))
    .replace(/{{.*?}}/g, "test");
const base = "/app/investigacao/estudio";
const itens = Array.from({ length: 31 }, (_, i) => ({
    chave: "f" + i, nome: "Consulta " + i, grupo: "Pesquisa", marca: { nome: "Quod" }, tipos: ["PF", "PJ"], pf: [],
    requisitos: [], valor: 1.5, preco: "R$ 1,50", estado: "disponivel", disponivel: true,
}));
Object.assign(itens[1], { nome: "Imóveis por CPF ou CNPJ em Todo o Brasil" });
Object.assign(itens[2], { estado: "restrita", disponivel: false });
const pessoas = [1, 2].map(id => ({ id, nome: "Marina Prado", documento: "5299822472" + id, historico: [] }));
const respostas = {
    "/consultas": { itens, minimo: 10 }, "/consultas/fichas": { pessoas, paginas: 1 }, "/lista": { casos: [], pessoas: [] },
};
const pasta = evidencias("estudio-largura");
const navegador = await chromium.launch();
try {
    for (const width of larguras([320, 390, 820, 1024, 1280, 1440, 1920, 2560, 3440])) for (const tema of temas(["claro", "escuro"])) {
        const page = await navegador.newPage({ viewport: { width, height: 900 }, reducedMotion: "reduce" });
        await page.addInitScript(t => localStorage.setItem("od-estudio-tema", t), tema === "escuro" ? "dark" : "light");
        await page.route("**/*", route => {
            const { pathname } = new URL(route.request().url());
            if (/^\/(js|css|images|binary_files)\//.test(pathname)) return route.fulfill({ path: "public" + pathname });
            if (pathname === base) return route.fulfill({ contentType: "text/html", body: html });
            return route.fulfill({ json: respostas[pathname.slice(base.length)] ?? {} });
        });
        await page.goto("http://localhost" + base + "#consultas");
        await page.locator("#list .service").first().waitFor();
        await page.locator("#people .person").first().waitFor({ state: "attached" });
        await page.evaluate(() => document.fonts.ready);
        const m = await page.evaluate(() => {
            const raiz = document.querySelector("#workspace").shadowRoot;
            const caixa = el => el.getBoundingClientRect();
            const linhas = [...raiz.querySelectorAll("#list > .svc")].map(caixa);
            const catalogo = caixa(raiz.querySelector(".catalog")), painel = caixa(raiz.querySelector(".order"));
            return {
                area: caixa(raiz.querySelector(".surface")).left, cabecalho: caixa(document.querySelector("#studioHeading")).left,
                esquerda: catalogo.left, direita: Math.max(catalogo.right, painel.right),
                colunas: new Set(linhas.map(l => Math.round(l.left))).size,
                larguras: new Set(linhas.map(l => Math.round(l.width / 2))).size,
                rolagem: document.documentElement.scrollWidth,
            };
        });
        const onde = `${width} px ${tema} ${JSON.stringify(m)}`;
        assert.ok(m.rolagem <= width, "Rolagem lateral em " + onde);
        assert.ok(Math.abs((m.esquerda - m.area) - (width - m.direita)) <= 2, "Sobra de um lado só em " + onde);
        if (width > 960) assert.ok(Math.abs(m.esquerda - m.cabecalho) <= 2, "Fora do cabeçalho em " + onde);
        if (width <= 2560) assert.ok(width - m.direita <= 50, "Espaço vazio na lateral em " + onde);
        assert.equal(m.colunas, width >= 1920 ? 2 : 1, "Colunas em " + onde);
        assert.ok(m.larguras <= 2, "Linhas de larguras diferentes em " + onde);
        await page.screenshot({ path: `${pasta}/consultas-${width}-${tema}.png`, animations: "disabled" });
        await page.close();
        console.log("Largura · " + width + " " + tema + " OK");
    }
} finally {
    await navegador.close();
}
