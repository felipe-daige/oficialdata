import { larguras, temas } from "./cenarios.mjs";
import assert from "node:assert/strict";
import { readFileSync } from "node:fs";
import { chromium } from "./Admin/playwright.mjs";
import { componentes } from "./estudio-componentes.mjs";
import { evidencias } from "../Frontend/support/caminhos.mjs";
import { path, summary, resource, data } from "./estudio-processos-fixture.mjs";

// OAB e Alertas: abrir uma inscrição e uma parte, mudar, parar e adicionar, sem sair do Estúdio.
const html = componentes(readFileSync("resources/views/autenticado/processos/estudio.blade.php", "utf8"))
    .replace(/{{.*?}}/g, "test").replace(/{!!.*?!!}/, JSON.stringify(summary));
const pasta = evidencias("estudio-acompanhamentos", process.env.PRINTS);
const [oab] = data.sources.filter(s => s.type === "OAB"), [parte] = data.sources.filter(s => s.type !== "OAB");
const regioes = {
    Sudeste: { SP: "São Paulo", RJ: "Rio de Janeiro", MG: "Minas Gerais", ES: "Espírito Santo" },
    Sul: { PR: "Paraná", SC: "Santa Catarina", RS: "Rio Grande do Sul" },
    Nordeste: { BA: "Bahia", RN: "Rio Grande do Norte" },
};
const inscricao = { id: Math.abs(oab.key), titular: "RAFAEL MARTINS DE OLIVEIRA", inscricao: "OAB/SP 123456", ativa: true, estados: ["SP", "MG"], processos: 105, publicacoes: 1240,
    acompanhados: 12, somente_alertas: false, cobertura: { SP: "completa", RJ: "intimacoes", MG: "completa", ES: "intimacoes", PR: "intimacoes", SC: "completa", RS: "intimacoes", BA: "parcial", RN: "completa" }, regioes };
const frequencias = [[1, "todo dia útil", 10.5], [7, "toda semana", 2], [30, "1x por mês", 0.5]].map(([dias, nome, preco]) => ({ dias, nome, verificacoes: 1, preco }));
const vigiada = { id: Math.abs(parte.key), parte: "SOFIA TEIXEIRA", documento: "000.000.236-48", pessoa: "PF", destino: "TJSP, 1º Grau", situacao: "Pausada",
    aviso: "Pausada por saldo insuficiente, sem verificação até a recarga.", acervos: [], ultima: "2026-12-28T12:00:00Z", frequencia_dias: 7, inclusa: false, por_verificacao: true, frequencias };
const opcoes = { habilitada: true, padrao: 7, cadencias: frequencias.map(f => ({ dias: f.dias, rotulo: f.nome, preco: f.preco })), existentes: [], cota: { limite: 3, disponiveis: 1 },
    partes: ["Aurora Comércio de Materiais LTDA", "Boreal Participações", "Carla Nunes", "Dário Lima", "Elisa Prado", "Fábio Rocha", "Gustavo Reis"].map((nome, i) => ({
        chave: "cliente:" + (i + 1), nome, documento: i < 2 ? "0000000000019" + i : "0000000001" + i, documento_formatado: i < 2 ? "00.000.000/0001-9" + i : "000.000.000-1" + i })),
    destinos: ["TJSP", "TJRJ", "TJMG", "TJPR", "TRF3"].flatMap((t, i) => [1, 2].map(g => ({ chave: `8.${20 + i}|${g}`, rotulo: `${t} · ${g}º grau` }))) };
const previa = { partes: [{ chave: "cliente:1", nome: "Aurora Comércio de Materiais LTDA" }, { chave: "participante:90", nome: "00000000272", documento: "000.000.002-72" }], cadencia: "toda semana", por_verificacao: true,
    primeiro_ciclo: 1, mensal_novo: 4, saldo: 87.5, novas: 3, existentes: 1, recusadas: 0, incluidas: 1, token: "00000000-0000-4000-8000-000000000000",
    linhas: [["cliente:1", "TJSP · 1º grau", "nova", true, 0], ["cliente:1", "TJSP · 2º grau", "nova", false, 2], ["participante:90", "TJSP · 1º grau", "existente", false, 0], ["participante:90", "TJSP · 2º grau", "nova", false, 2]]
        .map(([alvo, rotulo, estado, inclusa, mensal]) => ({ alvo, rotulo, estado, inclusa, mensal, por_verificacao: true })) };

const browser = await chromium.launch({ executablePath: process.env.CHROMIUM_PATH });
try {
    for (const width of larguras([1440, 390])) for (const tema of temas(["claro", "escuro"])) {
        const p = await browser.newPage({ viewport: { width, height: width === 390 ? 844 : 900 }, reducedMotion: "reduce", hasTouch: width === 390 });
        p.setDefaultTimeout(9000);
        const erros = [], envios = [];
        let recusar = null;
        p.on("pageerror", e => erros.push(e.message));
        await p.addInitScript(t => localStorage.setItem("od-estudio-tema", t), tema === "claro" ? "light" : "dark");
        await p.route("**/*", r => {
            const url = new URL(r.request().url()), metodo = r.request().method();
            if (/^\/(js|css|images|binary_files)\//.test(url.pathname)) return r.fulfill({ path: "public" + url.pathname });
            if (url.pathname === path) return r.fulfill({ contentType: "text/html", body: html });
            if (metodo !== "GET") {
                if (url.pathname.endsWith("/alvos/previa")) return r.fulfill({ json: { tipo: "cpf", existente: null, identidade: { pode: false } } });
                if (url.pathname.endsWith("/estudio/alvos")) return r.fulfill({ json: { id: 7, criada: true } });
                envios.push([metodo, url.pathname, r.request().postDataJSON()]);
                if (recusar) { const json = recusar; recusar = null; return r.fulfill({ status: 422, json }); }
                if (url.pathname === "/app/vigilancia/previa") return r.fulfill({ json: previa });
                if (url.pathname.endsWith("/consultas/alvos")) return r.fulfill({ json: { encontrados: [{ tipo: "participante", id: 90, documento: "00000000272", nome: null }] } });
                return r.fulfill({ json: { ok: true, id: 3 } });
            }
            if (url.pathname === "/app/oab/" + inscricao.id) return r.fulfill({ json: inscricao });
            if (url.pathname === "/app/vigilancia/" + vigiada.id) return r.fulfill({ json: vigiada });
            if (url.pathname === "/app/vigilancia/opcoes-acervo") return r.fulfill({ json: structuredClone(opcoes) });
            const json = resource(url, r.request(), false, false);
            return json ? r.fulfill({ json }) : r.fulfill({ status: 404, json: {} });
        });
        const g = p.locator("dialog.painelProcessos[open]"), botao = nome => g.getByRole("button", { name: nome, exact: true });
        const fechou = () => p.waitForFunction(() => !document.querySelector("dialog[open]") && !document.querySelector("#content[inert], [aria-busy=true]"));
        const foto = async nome => {
            await p.waitForTimeout(350);
            assert.equal(await p.evaluate(() => document.documentElement.scrollWidth <= innerWidth), true, nome + " sobra na largura");
            if (await g.count()) {
                assert.deepEqual(await g.evaluate(d => [...d.querySelectorAll(".modoEstudio :is(button, input, b, small), .pe button")].filter(el => el.checkVisibility())
                    .filter(el => el.getBoundingClientRect().right > innerWidth + 1 || el.scrollWidth > el.clientWidth + 1 && getComputedStyle(el).display !== "inline").map(el => el.outerHTML.slice(0, 90))), [], nome);
                // O selo do cabeçalho é o desenho em relevo, nunca o traço fino antigo.
                assert.equal(await g.locator(".selo .odCategoria svg").count(), 1, nome);
            }
            await p.screenshot({ path: `${pasta}/${nome}-${width}-${tema}.png` });
        };

        // Inscrição: estados com o que cada um entrega, salvar e remover.
        await p.goto("http://localhost" + path + "#alertas");
        await p.locator(".sourceTable tbody tr").first().waitFor();
        await foto("01-lista-oab");
        await p.locator(".sourceIdentity button").first().click();
        await g.locator(".fonteGrade").first().waitFor();
        assert.match(await g.locator(".odOpcao[value=RJ]").innerText(), /Só Intimações/);
        assert.equal(new Set(await g.locator(".odOpcao").evaluateAll(l => l.map(el => el.offsetHeight))).size, 1);
        await foto("02-inscricao");
        await g.locator(".odOpcao[value=RJ]").click();
        await botao("Salvar Estados").click();
        await fechou();
        assert.deepEqual(envios.pop(), ["PATCH", "/app/oab/" + inscricao.id + "/estados", { estados: ["SP", "RJ", "MG"] }]);
        await p.locator(".sourceIdentity button").first().click();
        await botao("Remover OAB").click();
        await g.locator("[name=parar]").check();
        await foto("03-remover-oab");
        await botao("Remover").click();
        await fechou();
        assert.deepEqual(envios.pop(), ["DELETE", "/app/oab/" + inscricao.id, { parar_processos: true }]);

        // No limite do plano, a inscrição a mais mostra o preço antes de contratar.
        await p.getByRole("button", { name: "Cadastrar OAB" }).click();
        await g.locator("[name=bar]").fill("GO 47081A");
        recusar = { ok: false, erro: "Seu plano acompanha até 1 OAB.", extra: { disponivel: true, preco: 19.9, hoje: 6.4 } };
        await botao("Cadastrar OAB").click();
        await botao("Contratar OAB").waitFor();
        assert.match(await g.innerText(), /R\$\s19,90 por mês[\s\S]*R\$\s6,40/);
        assert.equal(envios.filter(([, u]) => u === "/app/oab/extra").length, 0);
        await foto("04-oab-extra");
        await botao("Cancelar").click();
        await fechou();

        // Parte vigiada: motivo da pausa, ritmo com preço e parar.
        await p.locator('[data-focus="sources-people"]').click();
        await p.locator(".sourceTable[aria-label^=Vigil]").waitFor();
        await p.locator(".sourceIdentity button").first().click();
        await g.locator(".fonteLista .odOpcao").first().waitFor();
        assert.match(await g.innerText(), /saldo insuficiente[\s\S]*Todo dia útil[\s\S]*R\$\s10,50 por mês, estimado/);
        await foto("05-parte");
        await g.locator(".odOpcao[value='1']").click();
        await botao("Salvar Frequência").click();
        await fechou();
        assert.deepEqual(envios.pop(), ["PATCH", "/app/vigilancia/" + vigiada.id + "/cadencia", { frequencia_dias: 1 }]);
        await p.locator(".sourceIdentity button").first().click();
        await botao("Parar de Vigiar").click();
        await g.getByText("Os processos já encontrados continuam").waitFor();
        await botao("Parar de Vigiar").click();
        await fechou();
        assert.deepEqual(envios.pop().slice(0, 2), ["DELETE", "/app/vigilancia/" + vigiada.id]);

        // Adicionar: escolher, incluir um CPF novo com o motivo, conferir o valor e só então ativar.
        await p.getByRole("button", { name: "Adicionar Parte" }).click();
        await g.locator("[data-partes] .odOpcao").first().click();
        await botao("Conferir Valores").click();
        assert.equal(await g.getByRole("alert").innerText(), "Marque pelo menos um tribunal.");
        await g.locator("[name=parte]").fill("000.000.002-72");
        await botao("Adicionar Alvo").click();
        // A pessoa nova passa pelas etapas do Novo Caso, e o motivo dado nelas segue com ela.
        const nova = p.locator("dialog[open]:has(#alvoValor)"), seguir = nome => nova.getByRole("button", { name: nome, exact: true }).click();
        await nova.getByRole("button", { name: "Usar na Vigilância", exact: true }).waitFor();
        assert.equal(await p.locator("dialog[open]").count(), 1);
        await seguir("Trocar");
        await nova.locator('[data-motivo="Outro"]').click();
        await nova.locator("#motivoOutro").fill("Defesa em processo judicial");
        await foto("06-motivo");
        await seguir("Continuar");
        await seguir("Usar na Vigilância");
        await g.locator("[data-partes] .odOpcao[value='participante:90']").waitFor();
        assert.deepEqual(envios.pop()[2], { previa: false, pessoas: [{ id: 7, documento: "00000000272" }], finalidade: "Defesa em processo judicial" });
        for (const grau of [1, 2]) await g.getByRole("button", { name: `TJSP · ${grau}º grau` }).click();
        await foto("06-adicionar");
        await botao("Conferir Valores").click();
        const ativar = botao("Ativar Vigilância");
        await ativar.waitFor();
        const entrada = { alvos: ["cliente:1", "participante:90"], destinos: ["8.20|1", "8.20|2"], frequencia_dias: 7 };
        assert.deepEqual(envios.at(-1), ["POST", "/app/vigilancia/previa", entrada]);
        assert.equal(await ativar.isDisabled(), true);
        assert.match(await g.innerText(), /R\$\s4,00 por mês, estimado[\s\S]*Incluída no plano[\s\S]*000\.000\.002-72[\s\S]*Já vigiada/);
        await botao("Voltar").click();
        assert.equal(await g.locator("[data-partes] [aria-pressed=true]").count(), 2);
        await botao("Conferir Valores").click();
        await g.locator("[name=aceite]").check();
        await foto("07-conferir");
        await ativar.click();
        await fechou();
        assert.deepEqual(envios.pop(), ["POST", "/app/vigilancia/lote", { ...entrada, previa_token: previa.token, aceite: true }]);
        assert.deepEqual(erros, []);
        await p.close();
    }
    console.log("Acompanhamentos validados no computador e no celular, nos dois temas.");
} finally {
    await browser.close();
}
