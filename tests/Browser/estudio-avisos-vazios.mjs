import assert from "node:assert/strict";
import { chromium } from "./Admin/playwright.mjs";
import { componentes } from "./estudio-componentes.mjs";
import { caminhoPublico, evidencias } from "../Frontend/support/caminhos.mjs";

const html = componentes(`<!doctype html><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
    <link rel="stylesheet" href="/css/estudio-base.css"><link rel="stylesheet" href="/css/estudio-navegacao.css">
    <script defer src="/js/estudio-identidade.js"></script><script defer src="/js/estudio-consumo.js"></script>
    <script defer src="/js/estudio-navegacao.js"></script>
    <body><x-estudio.sidebar /><x-estudio.header /><main id="amostra"></main><div role="status" id="toast" hidden></div></body>`);
const pasta = evidencias("estudio-avisos-vazios");
const browser = await chromium.launch();

try {
    for (const width of [390, 1440]) for (const tema of ["light", "dark"]) {
        const page = await browser.newPage({ viewport: { width, height: 900 } });
        try {
            await page.route("http://estudio.test/**", rota => {
                const path = new URL(rota.request().url()).pathname;
                return path === "/" ? rota.fulfill({ contentType: "text/html", body: html }) :
                    rota.fulfill({ path: caminhoPublico(path) });
            });
            await page.goto("http://estudio.test/");
            await page.evaluate(tema => {
                document.documentElement.style.colorScheme = tema;
                document.body.classList.toggle("dark", tema === "dark");
                document.querySelector("#amostra").innerHTML = vazioEstudio({
                    icone: "busca", titulo: "Nenhum Caso Neste Filtro", frase: "Escolha outra situação ou veja todos.",
                    botao: '<button class="odBotao">Limpar Filtros</button>', cartao: true,
                });
            }, tema);
            await page.evaluate(() => document.fonts.ready);
            await page.screenshot({ path: `${pasta}/vazio-${width}-${tema}-depois.png`, animations: "disabled" });
            await page.clock.install();
            const aviso = page.locator("#toast");
            await page.evaluate(() => avisoEstudio("Gerando o PDF", { estado: "andamento" }));
            await page.clock.fastForward(8000);
            assert.equal(await aviso.getAttribute("role"), "status");
            assert.ok(await aviso.isVisible());

            await page.evaluate(() => avisoEstudio("Não Foi Possível Gerar o PDF", {
                estado: "falhou", tentar() { avisoEstudio("Gerando o PDF", { estado: "andamento" }); },
            }));
            await page.clock.fastForward(8000);
            assert.ok(await aviso.isVisible(), "falha continua após o prazo de um aviso de sucesso");
            assert.equal(await aviso.getAttribute("role"), "alert");
            assert.doesNotMatch(await aviso.locator(":scope > svg > path").getAttribute("d"), /^m5 /);
            const caixa = await aviso.boundingBox();
            const topo = await page.locator("#studioHeader").boundingBox();
            assert.ok(caixa.x >= 0 && caixa.x + caixa.width <= width);
            assert.ok(width === 390 ? caixa.y >= topo.y + topo.height : caixa.y + caixa.height >= 860);
            assert.ok(await page.evaluate(() => document.documentElement.scrollWidth === innerWidth));
            await page.screenshot({ path: `${pasta}/${width}-${tema}-depois.png`, animations: "disabled" });

            const tentar = aviso.getByRole("button", { name: "Tentar de Novo" });
            const fundo = await tentar.evaluate(el => getComputedStyle(el).backgroundColor);
            await tentar.hover();
            assert.notEqual(await tentar.evaluate(el => getComputedStyle(el).backgroundColor), fundo);
            await tentar.click();
            assert.equal(await aviso.getAttribute("data-estado"), "andamento");
            await page.evaluate(() => avisoEstudio("PDF Pronto"));
            await page.clock.fastForward(5001);
            assert.ok(await aviso.isHidden());
            await page.evaluate(() => avisoEstudio("Caso Arquivado", { desfazer() { window.desfeito = true; } }));
            await page.clock.fastForward(5001);
            assert.ok(await aviso.isVisible());
            await aviso.getByRole("button", { name: "Desfazer" }).click();
            assert.equal(await page.evaluate(() => window.desfeito), true);

            const moeda = await page.evaluate(() => {
                const { formatarCentavos, formatarReais } = moedaEstudio;
                const reais = formatarReais(6);
                const centavos = formatarCentavos(600);
                const exemplo = document.createElement("div");
                exemplo.style.width = "68px";
                exemplo.textContent = "Total " + reais;
                document.body.append(exemplo);
                const texto = exemplo.firstChild;
                const topo = (inicio, fim) => {
                    const faixa = document.createRange();
                    faixa.setStart(texto, inicio);
                    faixa.setEnd(texto, fim);
                    return faixa.getBoundingClientRect().top;
                };
                return { reais, centavos, juntos: topo(6, 8) === topo(9, 13) };
            });
            assert.equal(moeda.reais, "R$\u00a06,00");
            assert.equal(moeda.reais, moeda.centavos);
            assert.ok(moeda.juntos);
            console.log(width, tema, "Avisos, vazio e moeda OK");
        } finally {
            await page.close();
        }
    }
    console.log(pasta);
} finally {
    await browser.close();
}
