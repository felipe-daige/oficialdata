import { larguras, temas } from "./cenarios.mjs";
import assert from "node:assert/strict";
import { readFileSync } from "node:fs";
import { chromium } from "./Admin/playwright.mjs";
import { caminhoPublico, evidencias } from "../Frontend/support/caminhos.mjs";
import { saidaPhp } from "../Frontend/support/saida-php.mjs";

// Tarefas e Equipe: páginas reais do Laravel, com a lista e uma gaveta só. A rede é sintética.
const paineis = process.env.ESTUDIO_HTML_PAINEIS ? JSON.parse(readFileSync(process.env.ESTUDIO_HTML_PAINEIS, "utf8"))
    : JSON.parse(saidaPhp(["env", "ESTUDIO_PAINEIS=1", "./vendor/bin/pest", "tests/Feature/Investigacao/EstudioPaineisTest.php",
        "--filter=painéis de exemplo", "--compact"], log => log.match(/^ESTUDIO_PAINEIS (.*)$/m)[1]));
const pasta = evidencias("estudio-tarefas-equipe", process.env.PRINTS);
const origem = "http://localhost";
const membros = [{ id: 1, nome: "Marina Prado" }, { id: 2, nome: "Camila Silva" }];
const tarefa = { id: 7, titulo: "Conferir as penhoras da matrícula 45.210", descricao: "Ver a averbação 9.", responsavel_id: 2, responsavel: "Camila Silva",
    prazo: "2026-12-30", prioridade: "normal", status: "pendente", versao: 3, pode_gerir: true, pode_comentar: true, transicoes: ["em_andamento", "cancelada", "concluida"],
    origem: { tipo: "pessoa", id: 5, titulo: "Horizonte Engenharia e Participações LTDA", url: "/app/investigacao/estudio#perfil/5" }, membros,
    registros: [{ autor: "Camila Silva", comentario: true, texto: "Pedi a certidão ao cartório.", quando: "2026-12-28T15:00:00Z", anexos: [] }] };
const pessoa = { id: 9, usuario: 2, nome: "Camila Silva", email: "membro0@example.org", papel: "operador", eu: false, pode_gerir: true,
    permissoes: { consultas: true, processos: true, clientes: true, documentos: true, tarefas: true, painel: false }, limite: { teto: 150, consumido: 32.5, disponivel: 117.5 },
    atividade: { pagina: 1, paginas: 1, itens: [{ verbo: "Fez uma consulta", objeto: "CND Federal", grupo: "consumo", valor: 0.5, quando: "2026-12-29T12:00:00Z" }] } };

const browser = await chromium.launch({ executablePath: process.env.CHROMIUM_PATH });
try {
    for (const width of larguras([1440, 390])) for (const tema of temas(["claro", "escuro"])) {
        const p = await browser.newPage({ viewport: { width, height: width === 390 ? 844 : 900 }, reducedMotion: "reduce", hasTouch: width === 390 });
        p.setDefaultTimeout(8000);
        const erros = [], gravacoes = [];
        p.on("pageerror", e => erros.push(e.message));
        await p.addInitScript(t => localStorage.setItem("od-estudio-tema", t), tema === "claro" ? "light" : "dark");
        await p.route("**/*", r => {
            const { pathname, search } = new URL(r.request().url()), metodo = r.request().method();
            if (/^\/(js|css|images|build|binary_files)\//.test(pathname)) return r.fulfill({ path: caminhoPublico(pathname) });
            if (metodo !== "GET") {
                const corpo = r.request().postDataJSON();
                gravacoes.push([metodo, pathname, corpo]);
                if (corpo?.email === "repetido@example.org") return r.fulfill({ status: 422, json: { errors: { email: ["Esta pessoa já faz parte da equipe."] } } });
                return r.fulfill({ json: { id: 8, mensagem: "ok", tarefa: { ...tarefa, versao: tarefa.versao + gravacoes.length, status: corpo?.status || tarefa.status } } });
            }
            if (pathname === "/app/tarefas/estudio") return r.fulfill({ json: { origem: null, eu: 1, membros } });
            if (pathname.startsWith("/app/tarefas/estudio/")) return r.fulfill({ json: tarefa });
            if (pathname.startsWith("/app/perfil/equipe/membro/")) return r.fulfill({ json: pessoa });
            const html = paineis[pathname + search] || paineis[pathname + "?estudio=1"];
            return html ? r.fulfill({ contentType: "text/html", body: html.replaceAll("https://oficialdata.com.br", origem) }) : r.fulfill({ status: 404, json: {} });
        });
        const gaveta = p.locator("dialog[open]");
        const foto = async nome => {
            await p.waitForTimeout(350);
            assert.equal(await p.evaluate(() => document.documentElement.scrollWidth <= innerWidth), true, nome + " sobra na largura");
            // Nada na gaveta passa da borda nem some espremido.
            if (await gaveta.count()) assert.deepEqual(await gaveta.locator(".odForm").evaluate(f => [...f.querySelectorAll("input, select, textarea, button, b")]
                .filter(el => el.checkVisibility()).map(el => [el, el.getBoundingClientRect()])
                .filter(([, c]) => c.width < 24 || c.right > innerWidth + 1).map(([el]) => el.outerHTML.slice(0, 80))), [], nome);
            await p.screenshot({ path: `${pasta}/${nome}-${width}-${tema}.png` });
        };

        await p.goto(origem + "/app/tarefas?estudio=1");
        const linha = p.locator("#listaTarefas .odItem").first();
        await linha.waitFor();
        const alturas = await p.locator("#listaTarefas .odItem").evaluateAll(l => l.map(el => Math.round(el.getBoundingClientRect().height)));
        assert.equal(new Set(alturas).size, 1, "Linhas de alturas diferentes: " + [...new Set(alturas)]);
        await foto("tarefas");
        await linha.getByRole("link").click();
        await gaveta.getByRole("button", { name: "Concluir" }).waitFor();
        assert.equal(await gaveta.getByText("Pedi a certidão ao cartório.").count(), 1);
        await foto("tarefa");
        assert.deepEqual(gravacoes, [], "Abrir não grava");
        await gaveta.locator("[name=texto]").fill("Feito, segue a cópia.");
        await gaveta.locator("[name=titulo]").fill("Conferir as penhoras");
        await gaveta.getByRole("button", { name: "Concluir" }).click();
        await gaveta.waitFor({ state: "hidden" });
        assert.deepEqual(gravacoes.map(([m, u, c]) => [m, u, c.versao, c.estudio]), [["PATCH", "/app/tarefas/7", 3, true], ["POST", "/app/tarefas/7/status", 4, true]]);
        assert.equal(gravacoes[1][2].texto, "Feito, segue a cópia.");
        gravacoes.length = 0;
        await p.locator("#add").click();
        await gaveta.locator("[name=titulo]").fill("Ligar para o cartório");
        await foto("tarefa-nova");
        await gaveta.getByRole("button", { name: "Criar Tarefa" }).click();
        await gaveta.waitFor({ state: "hidden" });
        assert.equal(gravacoes[0][2].responsavel_id, "1");

        await p.goto(origem + "/app/perfil/equipe?estudio=1");
        await p.locator("#listaEquipe .odItem").first().waitFor();
        await foto("equipe");
        gravacoes.length = 0;
        await p.locator("[data-membro]").nth(1).click();
        await gaveta.getByRole("button", { name: "Remover da Equipe" }).waitFor();
        await foto("equipe-pessoa");
        await gaveta.getByRole("switch", { name: "Tarefas" }).click();
        await gaveta.locator("[name=limite]").fill("1.200,50");
        await gaveta.getByRole("button", { name: "Salvar" }).click();
        await gaveta.waitFor({ state: "hidden" });
        assert.equal(gravacoes[0][2].permissoes.tarefas, false);
        assert.deepEqual(gravacoes[1], ["PATCH", "/app/equipe/membros/9/cota", { cota_reais: "1200.50" }]);
        gravacoes.length = 0;
        await p.locator("#add").click();
        await gaveta.locator("[name=email]").fill("repetido@example.org");
        await gaveta.getByRole("radio", { name: /Gestor/ }).click();
        assert.equal(await gaveta.locator("[data-acessos]").isVisible(), false);
        await gaveta.getByRole("radio", { name: /Operador/ }).click();
        await gaveta.getByRole("button", { name: "Enviar Convite" }).click();
        await gaveta.getByText("Esta pessoa já faz parte da equipe.").waitFor();
        await foto("equipe-convite");
        await gaveta.locator("[name=email]").fill("nova@example.org");
        await gaveta.getByRole("button", { name: "Enviar Convite" }).click();
        await gaveta.waitFor({ state: "hidden" });
        assert.deepEqual(erros, []);
        await p.close();
        console.log(`Tarefas e Equipe · ${width} ${tema} OK`);
    }
} finally {
    await browser.close();
}
