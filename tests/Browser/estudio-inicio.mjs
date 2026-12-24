import assert from "node:assert/strict";
import { readFileSync } from "node:fs";
import { chromium } from "./Admin/playwright.mjs";
import { componentes } from "./estudio-componentes.mjs";
import { amostras } from "./estudio-amostras.mjs";
import { caminhoPublico, evidencias } from "../Frontend/support/caminhos.mjs";

// Início do Estúdio: o título, a barra de busca e os atalhos no topo, sem a rede animada (24/12/2026),
// e os resumos (Casos Recentes, Registro de Imóveis, Consultas em Destaque) embaixo.
const base = "/app/investigacao/estudio";
const html = componentes(readFileSync("resources/views/autenticado/investigacao/estudio.blade.php", "utf8"))
    .replace(/{{.*?}}/g, "test").replace('data-saldo="test"', 'data-saldo="150"');
const pasta = evidencias("estudio-inicio");
const dados = amostras();
const dia = new Date().toISOString();
const atalhos = ["Localizar", "Buscar Bens", "Ver Dívidas", "Ver Vínculos", "Processos", "Certidões", "Ver Imóvel Rural"];

const browser = await chromium.launch({ executablePath: process.env.CHROMIUM_PATH || "/usr/bin/chromium" });
try {
    for (const width of [1440, 390]) {
        for (const tema of ["claro", "escuro"]) {
            const height = width === 390 ? 844 : 900;
            const p = await browser.newPage({ viewport: { width, height }, hasTouch: width === 390 });
            p.setDefaultTimeout(10000);
            const erros = [], pedidos = [];
            p.on("pageerror", e => erros.push(e.message));
            await p.addInitScript(tema => localStorage.setItem("od-estudio-tema", tema === "escuro" ? "dark" : "light"), tema);
            await p.route("**/*", async route => {
                const req = route.request();
                const url = new URL(req.url());
                const { pathname, searchParams } = url;
                const json = result => route.fulfill({ json: result });
                assert.equal(url.hostname, "localhost");
                if (/^\/(js|css|images|binary_files)\//.test(pathname)) return route.fulfill({ path: caminhoPublico(pathname.slice(1)) });
                if (pathname === base) return route.fulfill({ contentType: "text/html", body: html });
                pedidos.push(pathname);
                if (pathname === base + "/lista") return json({ casos: [
                    { id: 501, nome: "Marina Prado", alvo_nome: "Marina Prado", alvo_tipo: "documento", alvo_documento: "52998224726", updated_at: dia },
                    { id: 502, nome: "Horizonte Engenharia LTDA", alvo_nome: "Horizonte Engenharia LTDA", alvo_tipo: "documento", alvo_documento: "11222333000182", updated_at: dia },
                ] });
                if (pathname === base + "/sincronizar") return json(dados.sincronizar);
                if (pathname === base + "/consultas" && searchParams.get("modo") === "atalhos") return json(dados.atalhos);
                if (pathname === "/favicon.ico" || pathname.startsWith("/fonts/")) return route.abort();
                if (req.method() !== "GET") erros.push("Operação inesperada " + req.method() + " " + pathname);
                return json({});
            });
            await p.goto("http://localhost" + base + "#inicio");
            await p.getByRole("heading", { level: 1, name: "Quem você quer investigar?" }).waitFor();
            await p.locator("#recent .line, #recent a, #recent button").first().waitFor();

            // Só a barra e os atalhos no topo: nada da rede, nem o "Agora na Sua Rede".
            const busca = p.locator("#quick");
            assert.equal(await busca.getByRole("searchbox").or(busca.locator("input")).count(), 1);
            await busca.getByRole("button", { name: "Investigar" }).waitFor();
            assert.equal(await p.locator(".redeInicio, [data-rede-agora], [data-rede-novo]").count(), 0, "sem a rede");
            assert.equal(await p.getByText("Agora na Sua Rede").count(), 0);
            assert.equal(pedidos.filter(c => c === base + "/rede").length, 0, "o Início não pede a rede");
            const objetivos = p.getByRole("region", { name: "O Que Você Quer Saber" }).getByRole("button");
            assert.deepEqual((await objetivos.allInnerTexts()).map(t => t.trim()), atalhos);

            // Desktop: os sete atalhos cabem numa linha só, logo abaixo da barra.
            const topos = await objetivos.evaluateAll(bs => bs.map(b => Math.round(b.getBoundingClientRect().top)));
            if (width === 1440) assert.equal(new Set(topos).size, 1, "atalhos numa linha: " + topos);
            // Nada sai da tela de lado.
            assert.equal(await p.evaluate(() => document.documentElement.scrollWidth <= innerWidth), true);

            // Os resumos ficam, no celular também.
            for (const titulo of ["Casos Recentes", "Registro de Imóveis", "Consultas em Destaque"])
                assert.ok(await p.getByRole("heading", { name: titulo }).isVisible(), titulo + " visível em " + width);

            await p.screenshot({ path: pasta + "/" + width + "-" + tema + ".png", fullPage: true });

            // O atalho continua abrindo a escolha das consultas na gaveta.
            await objetivos.filter({ hasText: "Buscar Bens" }).click();
            await p.locator("dialog[open]").waitFor();

            assert.deepEqual(erros, []);
            await p.close();
            console.log(width + "x" + height, tema, "OK");
        }
    }
    console.log("Capturas em " + pasta);
} finally {
    await browser.close();
}
