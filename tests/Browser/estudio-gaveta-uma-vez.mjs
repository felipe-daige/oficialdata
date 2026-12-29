import { larguras, temas } from "./cenarios.mjs";
import assert from "node:assert/strict";
import { readFileSync } from "node:fs";
import { chromium } from "./Admin/playwright.mjs";
import { componentes } from "./estudio-componentes.mjs";
import { caminhoPublico, evidencias } from "../Frontend/support/caminhos.mjs";

// Cada atalho do Início abre a gaveta uma vez só. Com a rede lenta, a espera tem a forma da tela
// e o conteúdo chega no lugar: o selo não é refeito e nada desliza de novo.
const base = "/app/investigacao/estudio", ATRASO = 700;
const html = componentes(readFileSync("resources/views/autenticado/investigacao/estudio.blade.php", "utf8"))
    .replace(/{{.*?}}/g, "test").replace('data-saldo="test"', 'data-saldo="150"');
const pasta = evidencias("estudio-gaveta-uma-vez", process.env.PRINTS);
const pessoas = [["Marina Teles Andrade", "52998224725"], ["Ricardo Alves", "11144477735"], ["Horizonte Engenharia LTDA", "11222333000181"]]
    .map(([nome, documento], i) => ({ id: i + 1, nome, documento, papel: "Alvo", fonte: "Busca direta", casos: 1 }));
const fonte = (chave, nome) => ({ chave, nome, disponivel: true, valor: 25, estado: "disponivel", tipos: ["PF", "PJ"], requisitos: [], pf: [] });

const browser = await chromium.launch({ executablePath: process.env.CHROMIUM_PATH });
try {
    await Promise.all(temas(larguras([[1440, "light"], [1440, "dark"], [390, "light"], [390, "dark"]])).map(async ([width, tema]) => {
        const p = await browser.newPage({ viewport: { width, height: width === 390 ? 844 : 900 }, hasTouch: width === 390 });
        p.setDefaultTimeout(12000);
        const erros = [], falhas = [];
        p.on("pageerror", e => erros.push(e.message));
        await p.addInitScript(t => {
            localStorage.setItem("od-estudio-tema", t);
            window.selos = 0;
            window.deslizes = 0;
            addEventListener("animationstart", e => {
                if (e.animationName === "gaveta-selo") window.selos++;
                if (e.animationName === "gaveta-passo") window.deslizes++;
            }, true);
        }, tema);
        // Enquanto retida, a rede só responde depois da foto da espera, por mais lenta que esteja a máquina.
        let retida = null, soltar = () => {};
        const reter = () => { retida = new Promise(ok => { soltar = () => { retida = null; ok(); }; }); };
        const demorar = () => retida || new Promise(ok => setTimeout(ok, ATRASO));
        await p.route("**/*", async r => {
            const { pathname, searchParams } = new URL(r.request().url());
            const lento = async json => { await demorar(); return r.fulfill({ json }); };
            // Na primeira vez, o módulo das consultas diretas também demora.
            if (pathname === "/js/estudio-consultas-diretas.js") await demorar();
            if (/^\/(js|css|images|binary_files)\//.test(pathname)) return r.fulfill({ path: caminhoPublico(pathname) });
            if (pathname === base) return r.fulfill({ contentType: "text/html", body: html });
            if (pathname === base + "/inicio") return r.fulfill({ json: { casos: [], voltar: [], mudancas: [], atalhos: {} } });
            if (pathname === base + "/sincronizar") return r.fulfill({ json: { mais: false, apos: 0, alterado: false } });
            if (pathname === base + "/lista") return lento({ pessoas: searchParams.get("q") ? pessoas.slice(0, 1) : pessoas, paginas: 1 });
            if (pathname === base + "/consultas") return lento({ minimo: 10, itens: [
                fonte("registradores_matricula", "Visualização da Matrícula"), fonte("registradores_certidao", "Certidão de Inteiro Teor")] });
            if (pathname === base + "/emolumentos") return lento({ SP: { previa: 7.62, medido_em: "2026-09-25", municipios: {} } });
            if (pathname.endsWith("/consultas/lote/7/resultado")) return lento({
                lote: { id: 7, final: true, manchete: "2 Pontos de Atenção", apoio: "Marina Teles Andrade", achados: 2, pessoas_atencao: 1 },
                pessoas: [{ chave: "p:1", pessoa_id: 1, nome: "Marina Teles Andrade", documento: "52998224725", tipo: "PF", achados: [], assuntos: [] }],
            });
            if (pathname.startsWith("/app/consulta/lote/") || pathname.includes("/consultas/lote/")) return lento({ success: false });
            return r.abort();
        });
        await p.goto("http://localhost" + base + "#inicio");
        await p.locator(".inicioCorpo:not([aria-busy])").waitFor();
        const gaveta = p.locator("dialog.gaveta[open]");
        const foto = nome => p.screenshot({ path: `${pasta}/${width}-${tema}-${nome}.png` });
        const contagem = () => p.evaluate(() => [window.selos, window.deslizes]);
        async function atalho(chave, pronto) {
            if (await p.locator("[data-mais]").isVisible()) await p.click("[data-mais]");
            await p.evaluate(() => { window.selos = window.deslizes = 0; });
            reter();
            // Conta o que a rede já respondeu quando a espera aparece, e não o relógio, que varia com a máquina.
            const chegou = await p.evaluate(k => new Promise(ok => {
                const botao = document.querySelector(`.inicioAtalho[data-atalho="${k}"]`), inicio = performance.now();
                new MutationObserver((_, vigia) => {
                    if (!document.querySelector("dialog.gaveta[open] [data-espera]")) return;
                    vigia.disconnect();
                    ok(performance.getEntriesByType("resource").filter(r => r.startTime >= inicio && r.responseEnd
                        && /estudio-consultas-diretas|\/app\//.test(r.name)).map(r => r.name));
                }).observe(document.body, { childList: true, subtree: true });
                botao.click();
            }), chave);
            if (chegou.length) falhas.push(`${chave}: abriu depois de ${chegou}`);
            await p.waitForTimeout(560);
            const texto = await gaveta.locator(".corpo").evaluate(el => {
                const c = el.cloneNode(true);
                c.querySelectorAll(".es-leitor").forEach(n => n.remove());
                return c.textContent;
            });
            if (/Buscando|Conferindo|Abrindo/.test(texto)) falhas.push(chave + ": espera em texto");
            await foto(chave + "-1");
            const topo = await gaveta.locator(".corpo").boundingBox();
            soltar();
            await gaveta.locator(pronto).first().waitFor();
            await p.waitForTimeout(650);
            await foto(chave + "-2");
            const [selos, deslizes] = await contagem(), fim = await gaveta.locator(".corpo").boundingBox();
            console.log(width, tema, chave, { selos, deslizes, topo: fim.y - topo.y });
            if (selos !== 1 || deslizes > 1) falhas.push(`${chave}: selo ${selos}x, deslize ${deslizes}x`);
            if (Math.abs(fim.width - topo.width) > 1) falhas.push(chave + ": a gaveta mudou de largura");
            if (Math.abs(fim.y - topo.y) > 1) falhas.push(chave + ": o corpo andou " + (fim.y - topo.y) + " px");
            assert.equal(await gaveta.locator("[data-espera]").count(), 0, chave);
        }
        const fechar = async () => {
            await gaveta.locator('[data-a="close"]').click();
            await gaveta.waitFor({ state: "detached" }).catch(() => gaveta.waitFor({ state: "hidden" }));
        };
        await atalho("localizar", "[data-pick-id]");
        // Digitando, a lista anterior continua na tela até a nova chegar.
        await gaveta.locator("#findPerson").fill("Marina");
        await p.waitForTimeout(300);
        assert.equal(await gaveta.locator("#pickList[inert] [data-pick-id]").count(), 3);
        await p.waitForFunction(() => document.querySelectorAll("#pickList:not([inert]) [data-pick-id]").length === 1);
        await fechar();
        await atalho("previa", "#uf");
        await fechar();
        await atalho("matricula", "form#direct");
        await fechar();
        // Com o módulo já baixado, a segunda vez é igual.
        await atalho("matricula", "form#direct");
        await fechar();
        // O título do Resultado só existe com os dados: até lá, o nome e o ícone são barras, e nada provisório aparece.
        reter();
        await p.evaluate(() => {
            window.titulos = [];
            new MutationObserver(() => {
                const h2 = document.querySelector("dialog.gaveta[open] h2");
                if (h2 && window.titulos.at(-1) !== h2.textContent) window.titulos.push(h2.textContent);
            }).observe(document.body, { childList: true, subtree: true, characterData: true });
            location.hash = "#consulta/7";
        });
        await gaveta.locator(".selo > .es-caixa").waitFor();
        assert.equal(await gaveta.locator("h2 > .es-barra").count(), 1);
        assert.equal(await gaveta.locator(".kick > .es-barra").count(), 1);
        await p.waitForTimeout(560);
        await foto("resultado-1");
        const cabecalho = await gaveta.locator(".gt").boundingBox();
        soltar();
        await gaveta.locator(".resultadoPessoas").waitFor();
        await p.waitForTimeout(900);
        await foto("resultado-2");
        assert.equal(await gaveta.locator(".gt .es-barra, .gt .es-caixa").count(), 0);
        assert.equal(await gaveta.locator("h2").innerText(), "2 Pontos de Atenção");
        assert.deepEqual((await p.evaluate(() => window.titulos)).filter(t => !/^(Carregando|\d Pontos de Atenção)$/.test(t)), []);
        assert.ok(Math.abs((await gaveta.locator(".gt").boundingBox()).height - cabecalho.height) <= 1, "O cabeçalho andou");
        await fechar();
        assert.deepEqual(falhas, []);
        assert.deepEqual(erros, []);
        await p.close();
        console.log(width, tema, "Gaveta uma vez só OK");
    }));
} finally {
    await browser.close();
}
