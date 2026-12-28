import assert from "node:assert/strict";
import { readFileSync } from "node:fs";
import { chromium } from "./Admin/playwright.mjs";
import { caminhoPublico, evidencias } from "../Frontend/support/caminhos.mjs";

const pasta = evidencias("estudio-padrao");
const topo = readFileSync("resources/views/components/estudio/header.blade.php", "utf8")
    .replace("{{ $slot }}", "<h1>Estúdio</h1>").replace("{{ $actions ?? '' }}", "");
const mais = '<svg aria-hidden="true" viewBox="0 0 24 24"><path d="M5 12h14M12 5v14"/></svg>';
const icone = '<svg aria-hidden="true" viewBox="0 0 24 24"><rect x="4" y="4" width="16" height="16" rx="3"/><path d="M8 10h8M8 14h5"/></svg>';
const html = `<!doctype html><html lang="pt-BR"><meta charset="utf-8">
<link rel="stylesheet" href="/css/estudio-base.css">
<link rel="stylesheet" href="/css/estudio-navegacao.css">
<style>
:root { --rail: 0px }
article { max-width: 1060px; padding: 24px 16px 100px; margin: auto }
section { padding: 16px; border-radius: 16px; background: var(--paper); border: 1px solid var(--edge); margin-top: 14px }
h1 { font: var(--studio-title) }
h2 { font: var(--od-bloco) }
.linha { display: flex; flex-wrap: wrap; align-items: center; gap: 10px; margin: 12px 0 }
</style><body>${topo}
<article><h1>Padrão do Sistema</h1>
<section><h2>Botões</h2>
<div class="linha">
<button class="odBotao principal">${mais} Consultar <span class="odBotaoPreco">Na Cota</span></button>
<button class="odBotao">${icone} Ajustar Valores</button>
<button class="odBotao perigo">Remover</button>
<a class="odLink" href="#ficha">Abrir Ficha →</a>
<button class="odBotao icone" aria-label="Adicionar">${mais}</button>
<button class="odBotao" disabled>Indisponível</button>
</div></section>
<section><h2>Escolhas</h2>
<nav class="odAbas" aria-label="Vistas">
<a class="odAba" href="#ficha" aria-current="page">${icone}Ficha</a>
<a class="odAba" href="#quadro">${icone}Quadro</a>
<a class="odAba" href="#origens">${icone}Origens</a>
<a class="odAba" href="#notas">${icone}Anotações</a>
</nav>
<div class="odPilulas linha"><span class="odPilulasRotulo">Mostrar</span>
<button class="odPilula" aria-pressed="true">Tudo</button>
<button class="odPilula" aria-pressed="false">Com Resultado</button></div>
<div class="linha" role="radiogroup" aria-label="Pagamento">
<button class="odOpcao" role="radio" aria-checked="true">${icone}Cartão</button>
<button class="odOpcao" role="radio" aria-checked="false">${icone}Boleto</button></div>
<div class="linha"><button class="odChave" role="switch" aria-checked="false" aria-label="Avisos"></button>
<input class="odCampo" aria-label="Busca" placeholder="Buscar na Ficha"></div></section>
<section><h2>Estados e Fontes</h2><div class="linha">
<span class="odChip ok">Conferido</span><span class="odChip atencao">Pendente</span>
<span class="odChip erro">Erro</span><span class="odChip neutro">Em Análise</span>
<img class="odLogo" src="/images/orgaos/mini/cade.webp" alt="Cade">
<span class="odContador">3</span></div></section>
</article>
<div class="odBarraCelular"><button class="odBotao" commandfor="acoes" command="show-modal">Mais Ações</button>
<button class="odBotao principal">${mais} Investigar</button></div>
<dialog class="odFolha" id="acoes" aria-label="Mais Ações">
<button>${icone}Gerar PDF</button><button>${mais}Adicionar a um Caso</button>
<button commandfor="acoes" command="close">Fechar</button></dialog>
</body></html>`;

const browser = await chromium.launch();
try {
    const page = await browser.newPage();
    await page.route("**/*", route => {
        const path = new URL(route.request().url()).pathname;
        if (path === "/") return route.fulfill({ contentType: "text/html", body: html });
        return route.fulfill({ path: caminhoPublico(path) });
    });
    await page.goto("http://estudio.test/");
    await page.evaluate(() => document.fonts.ready);
    assert.equal(await page.locator("#studioSuporte").getAttribute("href"), "/app/investigacao/estudio#conta/suporte");
    for (const width of [1440, 390]) {
        const celular = width === 390;
        await page.setViewportSize({ width, height: celular ? 844 : 900 });
        for (const tema of ["claro", "escuro"]) {
            await page.evaluate(dark => document.body.classList.toggle("dark", dark), tema === "escuro");
            const altura = celular ? 48 : 44;
            const falhas = await page.evaluate(altura => {
                const erros = [];
                for (const el of document.querySelectorAll("article *, #studioSuporte *, .odBarraCelular *")) {
                    if (!el.getClientRects().length || ![...el.childNodes].some(n => n.nodeType === Node.TEXT_NODE && n.textContent.trim())) continue;
                    const css = getComputedStyle(el);
                    if (parseFloat(css.fontSize) < 14 ||
                        ![400, 600, 700].includes(+css.fontWeight) &&
                        !(+css.fontWeight === 500 && el.matches(".odAba[aria-current], .odPilula[aria-pressed=true]"))) erros.push(el.outerHTML);
                }
                for (const el of document.querySelectorAll(".odBotao, .odPilula, .odLink, .odCampo, .odChave")) {
                    if (el.offsetHeight &&
                        el.offsetHeight !== altura) erros.push([el.outerHTML, el.offsetHeight]);
                }
                if (document.documentElement.scrollWidth > innerWidth) erros.push("Rolagem horizontal");
                return erros;
            }, altura);
            assert.deepEqual(falhas, []);
            const traco = seletor => page.locator(seletor).evaluate(el => getComputedStyle(el, "::after").height);
            assert.equal(await traco(".odAba[aria-current]"), "3px");
            assert.equal(await traco(".odPilula[aria-pressed=true]"), "auto");
            const chave = page.getByRole("switch");
            await chave.evaluate(el => el.setAttribute("aria-checked", "false"));
            await page.evaluate(() => window.scrollTo(0, 0));
            await page.screenshot({ path: `${pasta}/padrao-${width}-${tema}.png` });
            await chave.evaluate(el => el.setAttribute("aria-checked", "true"));
            await page.locator(".odCampo").focus();
            await page.locator("article .odBotao.principal").hover();
            await page.evaluate(() => Promise.all(document.getAnimations().map(a => a.finished)));
            if (celular) await page.evaluate(() => window.scrollTo(0, document.body.scrollHeight));
            await page.screenshot({ path: `${pasta}/estados-${width}-${tema}.png` });
            if (celular) {
                await page.getByText("Mais Ações").click();
                await page.getByRole("dialog").waitFor();
                await page.evaluate(() => Promise.all(document.getAnimations().map(a => a.finished)));
                await page.screenshot({ path: `${pasta}/folha-${tema}.png` });
                await page.keyboard.press("Escape");
                await page.getByRole("dialog").waitFor({ state: "hidden" });
            }
        }
    }
    await page.emulateMedia({ reducedMotion: "reduce" });
    assert.equal(await page.locator(".odChave").evaluate(el => getComputedStyle(el).transitionDuration.split(", ").every(t => t === "0s")), true);
    console.log("Padrão validado", pasta);
} finally {
    await browser.close();
}
