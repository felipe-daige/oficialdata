import { larguras, temas } from "./cenarios.mjs";
import assert from "node:assert/strict";
import { readFileSync, readdirSync } from "node:fs";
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
<link rel="stylesheet" href="/css/estudio-identidade.css">
<script defer src="/js/estudio-navegacao.js"></script>
<script defer src="/js/estudio-identidade.js"></script>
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
<div class="linha marcas"><label><input type="checkbox" class="odMarca"> Consulta</label>
<label><input type="radio" class="odMarca" name="m"> Motivo</label>
<button class="odBotao" aria-pressed="false">Ficha <span class="odMarca"></span></button></div>
<div class="linha"><button class="odChave" role="switch" aria-checked="false" aria-label="Avisos"></button>
<input class="odCampo" aria-label="Busca" placeholder="Buscar na Ficha">
<select aria-label="Tipo"><option>Prazo</option></select>
<div class="lookup">${icone}<input type="search" aria-label="Fonte" placeholder="Buscar Fonte"></div></div></section>
<section><h2>Estados e Fontes</h2><div class="linha">
<span class="odChip ok">Conferido</span><span class="odChip atencao">Pendente</span>
<span class="odChip erro">Erro</span><span class="odChip neutro">Em Análise</span>
<img class="odLogo" src="/images/orgaos/mini/cade.webp" alt="Cade">
<span class="odContador">3</span></div></section>
</article>
<div class="odBarraCelular"><span id="menuAcoes"></span>
<button class="odBotao principal">${mais} Investigar</button></div>
</body></html>`;

// Todo checkbox e radio do Estúdio é o círculo de marcar. Nenhuma tela volta ao quadrado do navegador.
for (const arquivo of readdirSync("public/js").filter(nome => /^estudio.*\.js$/.test(nome)))
    for (const campo of readFileSync("public/js/" + arquivo, "utf8").match(/<input[^>]*type="(?:checkbox|radio)"[^>]*/g) || [])
        assert.match(campo, /class="odMarca"/, `${arquivo}: ${campo}`);

// Botão de escolha usa uma peça comum. Ficam de fora o que não é seletor: atalho de tipo, cartão do relatório,
// linha com a marca dentro, estrela, conferência do contato e dia do calendário.
const livres = /class="(?:tipo|conCard|fqLinha|star|cellNum)"|class="\$\{d === |contato" aria-pressed/;
for (const arquivo of readdirSync("public/js").filter(nome => /^estudio.*\.js$/.test(nome)))
    for (const campo of readFileSync("public/js/" + arquivo, "utf8").match(/<button[^>]*aria-pressed[^>]*/g) || [])
        if (!livres.test(campo)) assert.match(campo, /class="[^"]*\b(?:odPilula|odAba|odOpcao|odBotao|op)\b/, `${arquivo}: ${campo}`);

const browser = await chromium.launch();
try {
    const page = await browser.newPage();
    await page.route("**/*", route => {
        const path = new URL(route.request().url()).pathname;
        if (path === "/") return route.fulfill({ contentType: "text/html", body: html });
        return route.fulfill({ path: caminhoPublico(path) });
    });
    await page.goto("http://estudio.test/");
    await page.evaluate(() => {
        document.querySelector("#menuAcoes").outerHTML = acoesEstudio.montar("Maria Souza", [
            { id: "gerar", icone: "baixarFicha", titulo: "Gerar PDF", apoio: "Arquivo para salvar ou enviar" },
            { acao: "anexar", icone: "pastaMais", titulo: "Adicionar a um Caso", apoio: "Juntar com outras pessoas" },
        ]);
        return document.fonts.ready;
    });
    assert.equal(await page.locator("#studioSuporte").getAttribute("href"), "/app/investigacao/estudio#conta/suporte");
    for (const width of larguras([1440, 390])) {
        const celular = width === 390;
        await page.setViewportSize({ width, height: celular ? 844 : 900 });
        for (const tema of temas(["claro", "escuro"])) {
            await page.evaluate(dark => document.body.classList.toggle("dark", dark), tema === "escuro");
            await page.evaluate(() => Promise.allSettled(document.getAnimations().map(a => a.finished)));
            const altura = celular ? 48 : 44;
            const falhas = await page.evaluate(altura => {
                const erros = [];
                for (const el of document.querySelectorAll("article *, #studioSuporte *, .odBarraCelular *")) {
                    if (!el.getClientRects().length || ![...el.childNodes].some(n => n.nodeType === Node.TEXT_NODE && n.textContent.trim())) continue;
                    const css = getComputedStyle(el);
                    if (parseFloat(css.fontSize) < 14 ||
                        ![400, 600, 700].includes(+css.fontWeight) &&
                        !(+css.fontWeight === 500 && el.matches(".odAba, .odPilula"))) erros.push(el.outerHTML);
                }
                for (const el of document.querySelectorAll(".odBotao, .odPilula, .odLink, .odCampo, .odChave, select, .lookup")) {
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
            const abas = page.locator(".odAbas");
            const aba = abas.locator(".odAba").first();
            const selecionada = page.locator(".odPilula[aria-pressed=true]");
            assert.equal(await selecionada.evaluate(el => getComputedStyle(el).backgroundColor),
                tema === "claro" ? "rgb(226, 235, 250)" : "rgb(27, 52, 87)");
            assert.equal(await aba.evaluate(el => getComputedStyle(el).fontWeight), "600");
            if (celular) {
                assert.equal(await aba.evaluate(el => getComputedStyle(el).flexDirection), "row");
                assert.equal(await abas.evaluate(el => new Set([...el.children].map(a => a.offsetTop)).size), 1);
                assert.ok(await abas.evaluate(el => el.scrollWidth > el.clientWidth));
                await abas.evaluate(el => el.classList.add("colunas"));
                assert.equal(await aba.evaluate(el => getComputedStyle(el).flexDirection), "column");
                assert.equal(await abas.evaluate(el => new Set([...el.children].map(a => a.offsetWidth)).size), 1);
                await page.screenshot({ path: `${pasta}/colunas-${tema}.png`, fullPage: true });
                await abas.evaluate(el => el.classList.remove("colunas"));
            }
            // O mouse destaca só o que ainda pode ser escolhido, igual em toda aba e pílula.
            const cores = (alvo, pseudo) => alvo.evaluate(async (el, pseudo) => {
                await Promise.allSettled(document.getAnimations().map(a => a.finished));
                const css = getComputedStyle(el, pseudo);
                return [css.color, css.backgroundColor, css.borderColor, css.transform];
            }, pseudo);
            const cor = nome => page.evaluate(nome => {
                const el = document.body.appendChild(document.createElement("i"));
                el.style.color = `var(${nome})`;
                const valor = getComputedStyle(el).color;
                el.remove();
                return valor;
            }, nome);
            const livre = page.locator(".odPilula[aria-pressed=false]"), outra = abas.locator(".odAba").nth(1);
            const marcada = await cores(selecionada);
            await selecionada.hover();
            assert.deepEqual(await cores(selecionada), marcada);
            await livre.hover();
            assert.deepEqual((await cores(livre)).slice(0, 3), [await cor("--ink"), await cor("--icone-fundo"), await cor("--line")]);
            await outra.hover();
            assert.equal((await cores(outra))[0], await cor("--blue"));
            assert.equal(await outra.locator("svg").evaluate(el => getComputedStyle(el).color), await cor("--blue"));
            assert.equal((await cores(outra, "::after"))[1], await cor("--line"));
            assert.equal((await cores(outra, "::after"))[3], "none");
            await page.mouse.move(0, 0);
            // Todo campo é o mesmo, solto ou dentro de um invólucro com ícone.
            const estilo = alvo => alvo.evaluate(async el => {
                await Promise.allSettled(document.getAnimations().map(a => a.finished));
                const css = getComputedStyle(el);
                return [css.borderTopColor, css.borderTopLeftRadius, css.backgroundColor, css.boxShadow === "none"];
            });
            const campos = [".odCampo", "select[aria-label=Tipo]", ".lookup"].map(s => page.locator(s));
            await page.evaluate(() => document.activeElement?.blur());
            for (const campo of campos) {
                assert.deepEqual(await estilo(campo), [await cor("--campo-borda"), "12px", await cor("--paper"), true]);
                await campo.hover();
                assert.equal((await estilo(campo))[0], await cor("--line"));
                await page.mouse.move(0, 0);
                await campo.locator("input").or(campo).last().focus();
                const [borda, , , semHalo] = await estilo(campo);
                assert.deepEqual([borda, semHalo], [await cor("--blue"), false]);
                await page.evaluate(() => document.activeElement.blur());
            }
            assert.equal(await page.locator(".lookup input").evaluate(el => getComputedStyle(el).borderTopWidth), "0px");
            assert.match(await campos[1].evaluate(el => getComputedStyle(el).backgroundImage), /svg/);
            // O mesmo círculo no checkbox, no radio, no botão e no cartão de opção, com o mesmo giro.
            const marcas = () => page.evaluate(async () => {
                await Promise.allSettled(document.getAnimations().map(a => a.finished));
                const ver = (el, pseudo) => { const c = getComputedStyle(el, pseudo); return [c.borderRadius, c.borderColor, c.backgroundColor, c.backgroundImage, c.transform !== "none"].join("|"); };
                return [...[...document.querySelectorAll(".marcas .odMarca")].map(el => ver(el)), ver(document.querySelector(".odOpcao[data-prova]"), "::after")];
            });
            const marcarTudo = sim => page.evaluate(sim => {
                for (const el of document.querySelectorAll(".marcas input")) el.checked = sim;
                document.querySelector(".marcas button").setAttribute("aria-pressed", sim);
                const opcao = document.querySelectorAll(".odOpcao")[1];
                opcao.dataset.prova = "";
                opcao.setAttribute("aria-checked", sim);
            }, sim);
            await marcarTudo(true);
            const ligadas = new Set(await marcas());
            assert.equal(ligadas.size, 1, [...ligadas].join("\n"));
            assert.match([...ligadas][0], /^50%.*svg.*true$/);
            await marcarTudo(false);
            const livres = new Set(await marcas());
            assert.equal(livres.size, 1, [...livres].join("\n"));
            assert.match([...livres][0], /^50%.*none\|false$/);
            const chave = page.getByRole("switch");
            await chave.evaluate(el => el.setAttribute("aria-checked", "false"));
            await page.evaluate(() => window.scrollTo(0, 0));
            await page.screenshot({ path: `${pasta}/padrao-${width}-${tema}.png` });
            await chave.evaluate(el => el.setAttribute("aria-checked", "true"));
            await page.locator(".odCampo").focus();
            await page.locator("article .odBotao.principal").hover();
            await page.evaluate(() => Promise.allSettled(document.getAnimations().map(a => a.finished)));
            if (celular) await page.evaluate(() => window.scrollTo(0, document.body.scrollHeight));
            await page.screenshot({ path: `${pasta}/estados-${width}-${tema}.png` });
            if (celular) {
                const abrir = page.locator(".odAcoes summary");
                await abrir.click();
                await page.locator(".odAcoes[open] .odAcoesLista").waitFor();
                await page.evaluate(() => Promise.allSettled(document.getAnimations().map(a => a.finished)));
                await page.screenshot({ path: `${pasta}/folha-${tema}.png` });
                await page.mouse.click(40, 30);
                const folha = page.locator(".odAcoesLista");
                await folha.waitFor({ state: "hidden" });
                await abrir.click();
                await page.evaluate(() => Promise.allSettled(document.getAnimations().map(a => a.finished)));
                const titulo = await page.locator(".odAcoesLista header").boundingBox();
                await page.mouse.move(195, titulo.y + 2);
                await page.mouse.down();
                await page.mouse.move(195, titulo.y + 80, { steps: 5 });
                await page.mouse.up();
                await folha.waitFor({ state: "hidden" });
                await abrir.click();
                await page.keyboard.press("Escape");
                await folha.waitFor({ state: "hidden" });
            }
        }
    }
    // Os movimentos: a peça voa por cima de tudo e some, e o texto de verdade já é o final desde o começo.
    await page.evaluate(() => {
        document.querySelector("article").insertAdjacentHTML("afterbegin", `<section id="mov"><label class="linha"><input type="checkbox" class="odMarca" checked>
            <span class="odLogo">L</span></label><button class="odBotao principal" id="soma">Consultar, R$ 10,00</button>
            <p><span class="odCarimbo vazio">Falta o Motivo</span></p></section>`);
        window.scrollTo(0, 0);
    });
    const mover = () => page.evaluate(async () => {
        const m = movimentoEstudio, $ = s => document.querySelector("#mov " + s), soma = $("#soma");
        const quantas = async () => { await new Promise(r => setTimeout(r, 60)); return document.querySelectorAll(".odSolta:popover-open").length; };
        const fim = async () => { await new Promise(r => setTimeout(r, 1700)); return document.querySelectorAll(".odSolta").length; };
        const r = {};
        m.voar($("input"), soma);
        r.logo = [await quantas(), document.querySelector(".odSolta")?.textContent, await fim()];
        m.voar($("input"), soma, 9);
        await new Promise(r => setTimeout(r, 400));
        r.pingos = [await quantas(), await fim()];
        m.acender($(".odLogo"));
        r.radar = [await quantas(), await fim()];
        m.guardar([m.fotografar($(".odLogo"))], () => soma);
        r.pasta = [await quantas(), await fim()];
        m.correr(soma);
        soma.textContent = "Consultar, R$ 25,50";
        m.correr(soma);
        r.preco = [soma.textContent, await quantas().then(() => soma.querySelector(".odCorrendo")?.dataset.valor || ""), await fim().then(() => soma.innerHTML)];
        m.carimbar($(".odCarimbo"), "Análise de Risco");
        r.carimbo = [$(".odCarimbo").textContent, $(".odCarimbo").classList.contains("vazio"), $(".odCarimbo").getAnimations().length];
        return r;
    });
    const vivo = await mover();
    assert.deepEqual([vivo.logo, vivo.pingos, vivo.radar, vivo.pasta], [[1, "L", 0], [6, 0], [2, 0], [1, 0]]);
    assert.equal(vivo.preco[0], "Consultar, R$ 25,50");
    assert.match(vivo.preco[1], /^Consultar, R\$\s(?:1\d|2[0-5]),\d{2}$/);
    assert.equal(vivo.preco[2], "Consultar, R$ 25,50");
    assert.deepEqual(vivo.carimbo, ["Análise de Risco", false, 1]);
    await page.emulateMedia({ reducedMotion: "reduce" });
    const parado = await mover();
    assert.deepEqual([parado.logo[0], parado.pingos[0], parado.radar[0], parado.pasta[0], parado.preco[1]], [0, 0, 0, 0, ""]);
    assert.equal(await page.locator(".odChave").evaluate(el => getComputedStyle(el).transitionDuration.split(", ").every(t => t === "0s")), true);
    console.log("Padrão validado", pasta);
} finally {
    await browser.close();
}
