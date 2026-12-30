import assert from "node:assert/strict";
import { readFileSync, mkdirSync } from "node:fs";
import { chromium } from "./Admin/playwright.mjs";
import { larguras, temas } from "./cenarios.mjs";
import { componentes } from "./estudio-componentes.mjs";

const base = "/app/investigacao/estudio";
const html = componentes(readFileSync("resources/views/autenticado/investigacao/estudio.blade.php", "utf8"))
    .replace(/{{.*?}}/g, "teste");
const caminho = ".trabalho/prints";
mkdirSync(caminho, { recursive: true });
const amostras = [
    ["processos", "hoje", "Nova Intimação", "Ana Ribeiro × Banco Azul, OAB SP 123456", "processo", "Ver Intimação"],
    ["processos", "hoje", "Sentença Publicada", "Vale Sul × Loja Ipê, TJSP", "trilha", "Abrir Trilha"],
    ["certidoes", "hoje", "Certidão Federal com Pendência", "Horizonte Logística", "certificate", "Ver Certidão"],
    ["certidoes", "semana", "Certidão Trabalhista Vence em 5 Dias", "Marina de Souza Lima", "certificate", "Renovar"],
    ["monitoramento", "semana", "Protesto Novo no Monitoramento", "João Silva", "olho", "Ver Resultado"],
    ["conta", "semana", "Saldo Abaixo de R$ 20,00", "Sua conta", "wallet", "Ver Saldo"],
].map(([familia, grupo, titulo, apoio, icone, rotulo], i) => ({
    id: i + 1, tipo: "exemplo", familia, titulo, apoio, quando: "2026-12-28T12:00:00Z", grupo, novo: i < 2, icone,
    acao: { rotulo, href: base + "#conta/saldo" },
}));

const browser = await chromium.launch({ executablePath: process.env.CHROMIUM_PATH });
try {
    for (const width of larguras([1440, 390])) for (const tema of temas(["light", "dark"])) {
        const page = await browser.newPage({ viewport: { width, height: 860 }, reducedMotion: "reduce" });
        page.setDefaultTimeout(5000);
        await page.addInitScript(tema => localStorage.setItem("od-estudio-tema", tema), tema);
        const erros = [];
        page.on("pageerror", erro => erros.push(erro.message));
        const ativos = new Set(amostras.map(row => row.id));
        const config = {
            email: { endereco: "marina@example.org", ligado: true },
            whatsapp: { numero: "(11) 99999-0000", confirmado: true, ligado: true, disponivel: true },
            processos: { urgentes: "imediato", outras: "personalizado", hora: "18:00", silencio: null },
            monitoramento: { frequencia: "imediato" }, oabs: ["SP 123456", "RJ 98765"],
            partes: { pessoas: 3, tribunais: 5 }, pode_editar: true,
        };
        let falharLista = false, falharVisto = false, falharSalvar = true, salvamentos = 0;
        function selecionar(q = "", familia = "") {
            return amostras.filter(row => ativos.has(row.id) && (!familia || row.familia === familia)
                && (row.titulo + " " + row.apoio).toLowerCase().includes(q.toLowerCase()));
        }
        function contagens(q) {
            const encontrados = selecionar(q);
            return Object.fromEntries(["tudo", "processos", "certidoes", "monitoramento", "pessoas", "conta"].map(familia =>
                [familia, familia === "tudo" ? encontrados.length : encontrados.filter(row => row.familia === familia).length]));
        }
        await page.route("**/*", route => {
            const req = route.request();
            const { pathname: path, searchParams: params } = new URL(req.url());
            if (/^\/(css|js|images|build|binary_files)\//.test(path)) return route.fulfill({ path: "public" + path });
            if (path === base) return route.fulfill({ contentType: "text/html", body: html });
            if (path === base + "/alertas") {
                if (falharLista) return route.fulfill({ status: 500, json: {} });
                const q = params.get("q") || "";
                const rows = selecionar(q, params.get("familia"));
                return route.fulfill({ json: { rows, total: rows.length, page: 1, pages: 1, contagens: contagens(q) } });
            }
            if (path === base + "/alertas/vistos" || path === base + "/alertas/desfazer") {
                const dados = req.postDataJSON();
                const desfazer = path.endsWith("/desfazer");
                if (!desfazer && falharVisto) return route.fulfill({ status: 500, json: { message: "Falha Simulada" } });
                if (dados.tudo) assert.deepEqual(dados, { tudo: true, familia: "certidoes", q: "Federal" });
                const ids = dados.tudo ? selecionar(dados.q, dados.familia).map(row => row.id) : dados.ids;
                ids.forEach(id => desfazer ? ativos.add(id) : ativos.delete(id));
                return route.fulfill({ json: { ids, contagens: contagens(dados.q) } });
            }
            if (path === base + "/alertas/avisos") {
                if (req.method() === "PUT") {
                    assert.deepEqual(req.postDataJSON(), { email_ligado: false, outras: "diario" });
                    if (falharSalvar) return route.fulfill({ status: 422, json: { errors: { outras: ["Confira a Frequência."] } } });
                    salvamentos++;
                    config.email.ligado = false;
                    config.processos.outras = "diario";
                }
                return route.fulfill({ json: config });
            }
            return route.fulfill({ status: 404, json: {} });
        });

        const fila = page.locator(".alertasLinha");
        const gaveta = page.locator("dialog.alertasGaveta[open]");
        const busca = page.getByRole("searchbox", { name: "Buscar Alertas" });
        const barra = n => page.locator(`#rail[data-alertas="${n}"]`).waitFor({ state: "attached" });
        const semRolagem = async alvo => assert.ok(await alvo.evaluate(el => el.scrollWidth <= el.clientWidth));
        await page.goto("http://estudio.test" + base + "#alertas");
        await page.getByRole("heading", { name: "Hoje" }).waitFor();
        assert.equal(await fila.count(), 6);
        await barra(6);
        await semRolagem(page.locator("#content"));
        await page.screenshot({ path: `${caminho}/alertas-${width}-${tema}.png` });

        const intimacao = page.getByText("Nova Intimação", { exact: true });
        const visto = page.getByRole("button", { name: "Marcar como Visto: Nova Intimação" });
        falharVisto = true;
        await visto.click();
        await page.locator("#toast").getByText("Falha Simulada").waitFor();
        await intimacao.waitFor();
        await barra(6);
        falharVisto = false;
        await visto.click();
        await intimacao.waitFor({ state: "hidden" });
        await barra(5);
        await page.getByRole("button", { name: "Desfazer", exact: true }).click();
        await intimacao.waitFor();
        await barra(6);

        // No celular o aviso passa por cima dos filtros até sair sozinho.
        await page.locator("#toast").waitFor({ state: "hidden", timeout: 12000 });
        await page.getByRole("button", { name: "Certidões 2" }).click();
        await intimacao.waitFor({ state: "hidden" });
        assert.equal(await fila.count(), 2);
        falharLista = true;
        await busca.fill("Federal");
        await page.locator(".alertasLista [data-tentar]").waitFor();
        falharLista = false;
        await page.locator(".alertasLista [data-tentar]").click();
        await page.getByRole("button", { name: "Certidões 1" }).waitFor();
        await page.locator("#alertasTodos").click();
        await gaveta.getByText("Marcar 1 alerta como visto?").waitFor();
        await gaveta.getByRole("button", { name: "Marcar Tudo como Visto" }).click();
        await barra(5);
        await page.getByRole("button", { name: "Desfazer", exact: true }).click();
        await barra(6);
        await busca.fill("");

        await page.getByRole("button", { name: "Configurar Avisos" }).click();
        const email = gaveta.getByRole("switch", { name: "E-mail" });
        await email.waitFor();
        const outras = gaveta.getByRole("combobox", { name: "Outras Movimentações" });
        assert.equal(await outras.inputValue(), "personalizado");
        const larguraTexto = await outras.evaluate(el => {
            const estilo = getComputedStyle(el);
            return el.clientWidth - parseFloat(estilo.paddingLeft) - parseFloat(estilo.paddingRight) - 18;
        });
        assert.ok(larguraTexto > 90);
        assert.ok((await gaveta.boundingBox()).x >= 12);
        await semRolagem(gaveta.locator(".corpo"));
        await page.screenshot({ path: `${caminho}/alertas-avisos-${width}-${tema}.png` });
        await email.click();
        await outras.selectOption("diario");
        await gaveta.getByRole("button", { name: "Salvar", exact: true }).click();
        await gaveta.getByText("Confira a Frequência.").waitFor();
        falharSalvar = false;
        await gaveta.getByRole("button", { name: "Salvar", exact: true }).click();
        await page.locator("#toast").getByText("Avisos Salvos").waitFor();
        assert.equal(salvamentos, 1);

        config.whatsapp.confirmado = false;
        await page.getByRole("button", { name: "Configurar Avisos" }).click();
        assert.match(await gaveta.getByRole("link", { name: "Confirmar Celular" }).getAttribute("href"), /#conta$/);
        assert.equal(await gaveta.getByRole("switch", { name: "WhatsApp" }).count(), 0);
        await email.click();
        await page.keyboard.press("Escape");
        await page.locator("#toast").getByText("Alterações de Avisos Não Salvas").waitFor();
        assert.equal(salvamentos, 1);
        await page.goto("http://estudio.test" + base + "#alertas/avisos");
        await page.reload();
        await gaveta.getByRole("heading", { name: "Configurar Avisos" }).waitFor();
        assert.deepEqual(erros, []);
        await page.close();
    }
} finally {
    await browser.close();
}
