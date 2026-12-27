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
    await Promise.all([[1440, "light"], [1440, "dark"], [390, "light"], [390, "dark"]].map(async ([width, tema]) => {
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
        await p.route("**/*", async r => {
            const { pathname, searchParams } = new URL(r.request().url());
            const lento = async json => { await new Promise(ok => setTimeout(ok, ATRASO)); return r.fulfill({ json }); };
            if (/^\/(js|css|images|binary_files)\//.test(pathname)) return r.fulfill({ path: caminhoPublico(pathname) });
            if (pathname === base) return r.fulfill({ contentType: "text/html", body: html });
            if (pathname === base + "/inicio") return r.fulfill({ json: { casos: [], voltar: [], mudancas: [], atalhos: {} } });
            if (pathname === base + "/sincronizar") return r.fulfill({ json: { mais: false, apos: 0, alterado: false } });
            if (pathname === base + "/lista") return lento({ pessoas: searchParams.get("q") ? pessoas.slice(0, 1) : pessoas, paginas: 1 });
            if (pathname === base + "/consultas") return lento({ minimo: 10, itens: [
                fonte("registradores_matricula", "Visualização da Matrícula"), fonte("registradores_certidao", "Certidão de Inteiro Teor")] });
            if (pathname === base + "/emolumentos") return lento({ SP: { previa: 7.62, medido_em: "2026-09-25", municipios: {} } });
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
            await p.click(`.inicioAtalho[data-atalho="${chave}"]`);
            await gaveta.locator("[data-espera]").first().waitFor();
            await p.waitForTimeout(560);
            const texto = await gaveta.locator(".corpo").evaluate(el => {
                const c = el.cloneNode(true);
                c.querySelectorAll(".es-leitor").forEach(n => n.remove());
                return c.textContent;
            });
            if (/Buscando|Conferindo|Abrindo/.test(texto)) falhas.push(chave + ": espera em texto");
            await foto(chave + "-1");
            const topo = await gaveta.locator(".corpo").boundingBox();
            await gaveta.locator(pronto).first().waitFor();
            await p.waitForTimeout(650);
            await foto(chave + "-2");
            const [selos, deslizes] = await contagem(), fim = await gaveta.locator(".corpo").boundingBox();
            console.log(width, tema, chave, { selos, deslizes, topo: fim.y - topo.y });
            if (selos !== 1 || deslizes > 1) falhas.push(`${chave}: selo ${selos}x, deslize ${deslizes}x`);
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
        assert.deepEqual(falhas, []);
        assert.deepEqual(erros, []);
        await p.close();
        console.log(width, tema, "Gaveta uma vez só OK");
    }));
} finally {
    await browser.close();
}
