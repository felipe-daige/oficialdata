import assert from "node:assert/strict";
import { readFileSync } from "node:fs";
import { chromium } from "./Admin/playwright.mjs";
import { larguras, temas } from "./cenarios.mjs";
import { abrirFaltasFicha, componentes, irParaFicha } from "./estudio-componentes.mjs";

const base = "/app/investigacao/estudio";
const pessoa = { id: 3, nome: "Marina Prado", documento: "52998224725", tipo_pessoa: "PF" };
const outra = { id: 4, nome: "João Silva", documento: "11144477735", tipo_pessoa: "PF" };
const chave = i => `trt${i}_processos`;
const mapa = Object.fromEntries(Array.from({ length: 165 }, (_, i) => [chave(i), "processos"]));
const html = componentes(readFileSync("resources/views/autenticado/investigacao/estudio.blade.php", "utf8"))
    .replace(/data-categorias="([^"]*)"/, (_, atual) => `data-categorias="${atual.replace(/\}$/, ",")}${JSON.stringify(mapa).slice(1).replaceAll('"', "&quot;")}"`)
    .replace(/{{.*?}}/g, "test");
const historico = Object.keys(mapa).map((chave, i) => ({
    chave, origem: `Consulta Trabalhista ${i + 1}`, estado: i === 164 ? "Consulta indisponível" : "Consultado",
    indicador: { estado: i < 4 ? "irregular" : "nao_encontrado", label: i < 4 ? `${i + 1} Processos` : "Nada Consta" },
    detalhes_url: `/app/consulta/lote/${i + 1}?fonte=${chave}`,
}));
for (const [i, estado, label] of [[0, "irregular", "Irregular"], [4, "regular", "Regular"], [5, "nao_encontrado", "Nada Consta"]]) {
    Object.assign(historico[i], { estado: "Sem informação", indicador: { estado, label } });
}
const f = { p: pessoa, origens: [], casos: [], dados: {
    situacao: "Regular", historico, leitura: { respostas: {}, passos: [] }, cruzamentos: { identidade: [
        { campo: "nome", divergencia: true, valores: [
            { valor: pessoa.nome, fontes: ["investigativa_cpf"] }, { valor: outra.nome, fontes: ["cadastro_quod"] },
        ] },
    ] },
} };
const telefone = { id: "telefone", tipo_informacao: "telefone", estado: "contato", rotulo: "(11) 98765-4321" };
const perfil = p => ({ rede: { raiz: "alvo", nos: [{ ...p, id: "alvo", rotulo: p.nome, estado: "raiz" },
    ...(p === pessoa ? [telefone, { ...outra, id: "outra", rotulo: outra.nome }] : [])],
    arestas: p === pessoa ? [
        { de: "alvo", para: telefone.id, vinculo: "telefone", fonte: "investigativa_cpf" },
        { de: "outra", para: telefone.id, vinculo: "telefone", fonte: "cadastro_quod" },
    ] : [],
}, pessoas: { alvo: p.id, outra: outra.id }, estado: {}, revisao: 0 });
const catalogo = ["cadastro_pf", "protestos", "cnd_federal", ...Object.keys(mapa)].map(chave => ({
    chave, nome: chave, estado: "disponivel", valor: 3, preco_label: "R$ 3,00",
}));
for (const [width, height] of larguras([[1366, 768], [1440, 900], [1024, 768], [390, 844], [320, 700]])) {
    const browser = await chromium.launch();
    try {
        for (const tema of temas(["claro", "escuro"])) {
            const page = await browser.newPage({ viewport: { width, height }, reducedMotion: "reduce" });
            page.setDefaultTimeout(10000);
            const mobile = width <= 860;
            const erros = [];
            page.on("pageerror", e => erros.push(e.message));
            await page.route("**/*", async route => {
                const { pathname, hostname } = new URL(route.request().url());
                if (hostname !== "localhost") return route.abort();
                if (pathname === base) return route.fulfill({ contentType: "text/html", body: html });
                if (/^\/(js|css|images|binary_files)\//.test(pathname)) return route.fulfill({ path: "public" + pathname });
                if (pathname === base + "/ficha/3") return route.fulfill({ json: f });
                if (pathname === base + "/ficha/4") return route.fulfill({ json: { p: outra, origens: [], dados: { historico: [] } } });
                if (pathname === base + "/perfil/3") return route.fulfill({ json: perfil(pessoa) });
                if (pathname === base + "/perfil/4") return route.fulfill({ json: perfil(outra) });
                if (pathname.startsWith(base + "/catalogo/")) return route.fulfill({ json: catalogo });
                return route.fulfill({ json: {} });
            });
            await page.goto("http://localhost" + base + "#perfil/3");
            await page.locator(".pfOffers[data-loaded]").waitFor({ state: "attached", timeout: 8000 });
            if (tema === "escuro") await page.locator("#theme").evaluate(el => el.click());
            const quadro = page.locator(".pfQuadro");
            const conteudo = page.locator("#content");
            const seloInteiro = el => {
                const s = el.querySelector(":scope > span");
                const range = document.createRange();
                range.selectNodeContents(s);
                const tela = el.closest(".pfCompacta, .pfLinha").getBoundingClientRect();
                const selo = el.getBoundingClientRect();
                return new Set([...range.getClientRects()].map(r => Math.round(r.y))).size === 1
                    && s.scrollWidth <= s.clientWidth + 1 && selo.left >= tela.left && selo.right <= tela.right;
            };
            if (!mobile) {
                assert.ok(await conteudo.evaluate(el => el.scrollHeight <= el.clientHeight + 1),
                    JSON.stringify(await conteudo.evaluate(el => [el, ...el.querySelectorAll("#pfV4, .vMain, .vHero, [data-page='0'], .pfMesa, .pfMenu, .pfQuadro")].map(node => [node.className, node.clientHeight, node.scrollHeight, getComputedStyle(node).overflow, node.getBoundingClientRect().bottom]))));
                assert.equal(await page.locator('.pfMenu [aria-current="page"]').innerText(), "Resumo");
            } else {
                assert.equal(await page.locator(".pfSection[data-aberta]").count(), 0);
                assert.ok(await page.locator("#pfMenu").isHidden());
                assert.ok(await page.getByRole("button", { name: "Categorias", exact: true }).isVisible());
                assert.ok(await page.locator("#pfCompletar").evaluate(el => getComputedStyle(el.parentElement).position === "fixed"));
            }
            assert.ok(await quadro.getByText("Processos Encontrados").isVisible());
            assert.equal(await quadro.getByText("Sem Resposta do Órgão", { exact: true }).filter({ visible: true }).count(), 1);
            assert.ok((await quadro.locator(".pfCompacta:visible > .odSelo").evaluateAll(els => els.length)) > 0);
            for (const selo of await quadro.locator(".pfCompacta:visible > .odSelo").all()) assert.ok(await selo.evaluate(seloInteiro));
            await quadro.getByRole("button", { name: /Nome Diferente entre Fontes/ }).click();
            const gaveta = page.getByRole("dialog").filter({ hasText: "Nome Diferente entre Fontes" });
            await gaveta.waitFor();
            assert.match(await gaveta.innerText(), /Marina Prado[\s\S]*João Silva/);
            await page.keyboard.press("Escape");
            await gaveta.waitFor({ state: "hidden" });
            await quadro.getByRole("button", { name: /Mesmo (Número|Telefone)/ }).click();
            const ligacao = page.getByRole("dialog").filter({ hasText: "João Silva" });
            await ligacao.getByRole("link", { name: "Abrir João Silva" }).click();
            await page.getByText("Nenhuma Consulta Feita", { exact: true }).waitFor();
            await page.goBack();
            await quadro.getByText("Processos Encontrados").waitFor();
            await irParaFicha(page, "processos");
            const todas = page.locator('[data-pf-grupo="processos-todas"]:not([open]) > summary');
            if (await todas.count()) await todas.click();
            const processos = page.locator('.pfSection[data-categoria="processos"]');
            await processos.getByText("Trabalho", { exact: true }).first().waitFor();
            const grupo = processos.locator('details[data-pf-grupo="processos-0"]');
            assert.equal(await grupo.locator("summary").getAttribute("aria-expanded"), "false");
            await grupo.locator("summary").click();
            assert.equal(await grupo.locator(".pfLinha").count(), 160);
            if (!mobile) {
                assert.ok(await quadro.evaluate(el => el.scrollHeight > el.clientHeight));
                assert.ok(await conteudo.evaluate(el => el.scrollHeight <= el.clientHeight + 1),
                    JSON.stringify(await conteudo.evaluate(el => [el, ...el.querySelectorAll("#pfV4, .vMain, .vHero, [data-page='0'], .pfMesa, .pfMenu, .pfQuadro")].map(node => [node.className, node.clientHeight, node.scrollHeight, getComputedStyle(node).overflow, node.getBoundingClientRect().bottom]))));
            }
            for (const [i, texto, estado] of [[0, "Irregular", "at"], [4, "Regular", "ok"], [5, "Nada Consta", "ok"]]) {
                const linha = processos.locator(`[data-linha="${chave(i)}"]`);
                assert.equal(await linha.locator(".odSelo").innerText(), texto);
                assert.equal(await linha.locator(".odSelo").getAttribute("data-estado"), estado);
                assert.equal(await processos.locator(`.pfSemItens [data-linha="${chave(i)}"]`).count(), 0);
            }
            if (mobile) await page.locator("#pfLupa").click();
            const busca = page.locator("#pfFind");
            await busca.fill("consulta trabalhista 140");
            await page.locator("#pfBuscaResultados .pfLinha[data-linha=" + chave(139) + "]:visible").waitFor();
            await busca.fill("");
            assert.equal(await grupo.locator("summary").getAttribute("aria-expanded"), "true");
            assert.ok(await processos.isVisible());
            await abrirFaltasFicha(page);
            const grupos = page.locator("#pfFaltas details");
            assert.ok(await grupos.count() > 1);
            assert.equal(await grupos.count(), await page.locator("#pfFaltas details[open]").count());
            assert.equal(await page.getByRole("button", { name: "Completar Tudo", exact: true, includeHidden: true }).count(), 0);
            assert.ok(await page.locator('#pfFaltas [data-completar="dividas"]').isEnabled());
            for (const selo of (await page.locator("#pfFaltas .pfLinha:visible > .odSelo").all()).slice(0, 5)) assert.ok(await selo.evaluate(seloInteiro));
            await page.goto("http://localhost" + base + "#perfil/4");
            await page.getByText("Nenhuma Consulta Feita", { exact: true }).waitFor();
            assert.deepEqual(erros, [], `${width} ${tema}`);
            if (process.env.ESTUDIO_CAPTURAS) {
                await page.goto("http://localhost" + base + "#perfil/3");
                await quadro.getByText("Processos Encontrados").waitFor();
                await page.screenshot({ path: `${process.env.ESTUDIO_CAPTURAS}/ficha-leve-${width}-${tema}.png` });
            }
            await page.close();
            console.log("Ficha leve", width, height, tema, "OK");
        }
    } finally {
        await browser.close();
    }
}
