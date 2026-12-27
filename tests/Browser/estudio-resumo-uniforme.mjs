// PRINTS guarda as capturas. ANTES=<commit> usa os estilos e o script do Resumo daquele commit.
import assert from "node:assert/strict";
import { execFileSync } from "node:child_process";
import { readFileSync } from "node:fs";
import { chromium } from "./Admin/playwright.mjs";
import { componentes, leituraMinima } from "./estudio-componentes.mjs";
import { caminhoPublico, evidencias } from "../Frontend/support/caminhos.mjs";

const antes = process.env.ANTES;
const arquivosDoResumo = new Map(antes ? ["/css/estudio-base.css", "/css/estudio-resumo.css", "/js/estudio-resumo.js"].map(path => [
    path, execFileSync("git", ["show", antes + ":public" + path]),
]) : []);
const pasta = evidencias("estudio-resumo-uniforme", process.env.PRINTS);
const base = "/app/investigacao/estudio";
const html = componentes(readFileSync("resources/views/autenticado/investigacao/estudio.blade.php", "utf8"))
    .replace(/{{.*?}}/g, "test");
const nome = "Maria Eduarda Albuquerque Rodrigues de Vasconcellos e Monteiro";
const pessoa = { id: 15, nome, documento: "52998224725" };
const leitura = leituraMinima(pessoa);
const [processos] = leitura.perguntas;
const frase = "Transferência Registrada Após a Abertura da Execução no Cartório de Registro de Imóveis";
const alcance = "Só 5 estados foram pesquisados. Confira os demais estados na Pesquisa Prévia de Imóveis.";
const acao = "Conferir todas as matrículas com a equipe e reunir os comprovantes para o próximo prazo do processo.";
const nota = acao + "\nO Segundo Parágrafo Também Fica no Editor.";
const longa = { ...processos, pergunta: "Quais Bens Ainda Podem Estar no Nome Dela?", fato: "4 Imóveis, 2 Veículos",
    detalhe: frase, fonte: "Central Oficial de Registro de Imóveis de São Paulo", novo: true, indicio: true, sem_resposta: 1,
    alcance: { texto: alcance, familia: "bens", parcial: true },
    consultas: [
        { nome: "Central Oficial de Registro de Imóveis de São Paulo", estado: "Encontrado", fonte: "pesquisa_previa_bens", data: "24/12/2026" },
        { nome: "Central de Atendimento dos Registros Públicos", estado: "Fora do Ar", fonte: "cnib" },
    ] };
leitura.perguntas = [{ ...longa, familia: "bens", icone: "casa" }, processos,
    { ...longa, familia: "localizar", pergunta: "Onde Citar?", novo: false, alcance: null,
        consultas: [{ nome: "Consulta em Andamento", estado: "Em Andamento", fonte: "cadastro_quod" }] },
    { ...longa, familia: "dividas", pergunta: "Há Dívidas?", fato: "Não Consultado", detalhe: "", fonte: null,
        novo: false, indicio: false, sem_resposta: 0, alcance: null, respondida: false, consultas: [] }];
leitura.mais_perguntas = [
    { ...longa, familia: "certidoes", pergunta: "Certidões com Pendência em Todas as Fontes" },
    { ...processos, familia: "vinculos", pergunta: "Com Quem se Relaciona?" },
    { ...processos, familia: "credito", pergunta: "Qual é o Score de Crédito?" },
];
leitura.conclusao.numeros = [
    { rotulo: "Dívida a Recuperar", valor: "R$ 9.999.999,00", acao: "valor_divida" },
    { rotulo: "Bem Livre Achado", valor: "4 Imóveis, 2 Veículos" },
    { rotulo: "Em Disputa", valor: "4 Imóveis Com Hipoteca e 2 Veículos Com Restrição" },
];
leitura.valor_divida = { centavos: 999999900 };
leitura.conclusao.itens = [
    { icone: "casa", titulo: frase, detalhe: frase, selo: "Indício" },
    { icone: "balanca", titulo: "12 Processos", detalhe: "Todos Como Parte Ré", prova: "15:busca_processual_nacional" },
    { icone: "documento", titulo: "Uma Certidão Positiva", detalhe: "" },
    { icone: "documento", titulo: "Última Certidão", detalhe: frase },
];
leitura.linha = { total: 6, eventos: [frase, "Citação Confirmada", "Execução Ajuizada", "Penhora Registrada", "Veículo Transferido"]
    .map((titulo, i) => ({ titulo, data: "21/12/2026", fonte: i === 0 ? frase : "TJSP", tom: "alerta",
        marca: i === 0 ? "Depois da Ação" : null, prova: i === 1 ? "15:busca_processual_nacional" : null })) };
leitura.esperando = [
    { titulo: "Certidão Cível da Justiça Estadual de Primeira Instância de São Paulo", desde: "25/12/2026 08:00", detalhe: acao },
    { titulo: "Pesquisa Prévia em São Paulo", desde: "25/12/2026 09:00", detalhe: "" },
];
leitura.rastro = [
    { tipo: "consulta", titulo: frase, quem: nome, meta: frase, quando: "26/12/2026 18:00", selo: { texto: "12 Processos Como Réu", estado: "Consta" } },
    { tipo: "matricula_lida", titulo: "Matrícula Lida", meta: "Matrícula 48.213", quando: "25/12/2026 16:30" },
    { tipo: "anotacao", titulo: "Anotação Editada", meta: nota, quando: "25/12/2026 16:24" },
];
leitura.bens.em_nome = Array.from({ length: 6 }, (_, i) => ({ tipo: i < 4 ? "imovel" : "veiculo", titulo: i < 4 ? "Matrícula 48.21" + i : "Veículo de Passeio",
    onde: i === 0 ? frase : "Registro de Imóveis", detalhe: i === 0 ? frase : "", selos: i === 0 ? [{ texto: "Registro Oficial", tom: "info" }, { texto: "Hipoteca Vigente", tom: "alerta" }] : [],
    fonte: "Registro de Imóveis", data: "24/12/2026" }));

const rede = {
    raiz: "raiz",
    nos: [{ id: "raiz", rotulo: nome }, { id: "pj_04252011000110", rotulo: "HORIZONTE ADMINISTRAÇÃO DE BENS E INVESTIMENTOS LTDA" },
        { id: "endereco", sub: "Alameda dos Administradores do Patrimônio Imobiliário, 1234, São Paulo/SP" }],
    arestas: [],
};
const pistas = [{ meio: "endereco", pessoas: ["raiz", "pj_04252011000110"], tipo: "endereco", indicio: true,
    outros_casos: [{ id: 2, nome: "Busca de Patrimônio em Outro Caso" }] }];
const caso = { id: 1, nome: "Cobrança de Dívida", layout: { tarefa: acao, nota }, revisao: 1, fichas: [pessoa], leitura };

async function conferirCaixas(p, seletores) {
    const problemas = await p.locator(seletores).evaluateAll(grupos => {
        const problemas = [];
        for (const bloco of grupos) {
            const caixa = bloco.getBoundingClientRect();
            for (const el of bloco.querySelectorAll("*")) {
                if (!(el instanceof HTMLElement) || !el.checkVisibility()) continue;
                const estilo = getComputedStyle(el);
                const limite = el.getBoundingClientRect();
                if (limite.right > caixa.right + 1 || limite.left < caixa.left - 1 ||
                    limite.top < caixa.top - 1 || limite.bottom > caixa.bottom + 1) {
                    problemas.push([el.className, "Fora do Bloco", el.textContent.trim()]);
                }
                if (el.textContent.trim() && el.clientWidth && el.scrollWidth > el.clientWidth + 1 &&
                    (estilo.textOverflow !== "ellipsis" || estilo.overflowX !== "hidden")) {
                    problemas.push([el.className, "Texto Sem Reticências", el.textContent.trim()]);
                }
            }
        }
        return problemas;
    });
    assert.deepEqual(problemas, []);
}

const grupos = {
    perguntas: ".rsmPerg", itens: ".rsmItem", numeros: ".rsmNumeros > div", proxima: ".rsmTarefa",
    esperando: ".rsmEspera", chips: ".rsmChip", tempo: ".rsm > .rsmSecao .rsmTempo > li",
    pistas: ".rsmPista", rastro: ".rsmRastroItem", notas: ".rsmNota",
};
const browser = await chromium.launch({ executablePath: process.env.CHROMIUM_PATH });
try {
    for (const width of [1440, 390]) {
        for (const tema of ["light", "dark"]) {
            const p = await browser.newPage({ viewport: { width, height: 960 }, hasTouch: width === 390, reducedMotion: "reduce" });
            const erros = [];
            p.on("pageerror", e => erros.push(e.message));
            await p.addInitScript(t => localStorage.setItem("od-estudio-tema", t), tema);
            await p.route("**/*", async r => {
                const { pathname } = new URL(r.request().url());
                if (arquivosDoResumo.has(pathname)) return r.fulfill({
                    body: arquivosDoResumo.get(pathname), contentType: pathname.endsWith(".css") ? "text/css" : "text/javascript",
                });
                if (/^\/(js|css|images|binary_files|build)\//.test(pathname)) return r.fulfill({ path: caminhoPublico(pathname) });
                if (pathname === base) return r.fulfill({ contentType: "text/html", body: html });
                if (pathname === base + "/resumo/1") return r.fulfill({ json: caso });
                if (pathname === base + "/resumo/1/ligacoes") return r.fulfill({ json: { rede, pistas, fichas: [pessoa], pessoas: {} } });
                if (pathname === base + "/resumo/1/linha") return r.fulfill({ json: { ...leitura.linha, eventos: [...leitura.linha.eventos, leitura.linha.eventos[0]] } });
                if (pathname === base + "/consultas") return r.fulfill({ json: [] });
                return r.abort();
            });
            await p.goto("http://localhost" + base + "#resumo/1");
            await p.locator("#rsmTSabemos").waitFor();
            await p.evaluate(() => document.fonts.ready);
            assert.equal(await p.locator("body").evaluate(el => el.classList.contains("dark")), tema === "dark");
            if (width === 390) {
                for (const chave of ["Rastro", "Pistas", "Notas"]) await p.locator('[data-dobra="' + chave + '"]').click();
            }
            await p.locator(".rsmPista").last().waitFor();
            for (const [bloco, seletor] of Object.entries({
                sabemos: "#rsmTSabemos >> xpath=../..", conclusao: ".rsmConclusao",
                tempo: "#rsmTTempo >> xpath=../..", rastro: '[aria-label="Rastro do Caso"]',
            })) {
                await p.locator(seletor).screenshot({
                    path: pasta + "/" + (antes ? "antes" : "depois") + "-" + bloco + "-" + width + "-" + tema + ".png",
                    style: "#studioHeader { visibility: hidden }",
                });
            }
            const medidas = await p.evaluate(seletores => Object.fromEntries(Object.entries(seletores).map(([nome, seletor]) => [
                nome, [...document.querySelectorAll(seletor)].map(e => [e.offsetHeight, e.offsetWidth]),
            ])), grupos);
            console.log(width, tema, JSON.stringify(medidas));
            assert.deepEqual(erros, []);
            if (!antes) {
                const alturaLinha = width === 390 ? 88 : 64;
                for (const [nome, grupo] of Object.entries(medidas)) {
                    assert.ok(grupo.length, nome);
                    assert.equal(new Set(grupo.map(([h]) => h)).size, 1, nome + " varia em altura");
                    if (["numeros", "tempo", "chips"].includes(nome)) {
                        assert.ok(Math.max(...grupo.map(([, w]) => w)) - Math.min(...grupo.map(([, w]) => w)) <= 1, nome + " varia em largura");
                    }
                    if (["perguntas", "itens", "proxima", "esperando", "pistas", "rastro", "notas"].includes(nome)) {
                        assert.equal(grupo[0][0], alturaLinha, nome);
                    }
                }
                assert.equal(medidas.chips[0][0], 44);
                assert.equal(await p.evaluate(() => document.documentElement.scrollWidth <= innerWidth), true);
                await conferirCaixas(p, Object.values(grupos).join(", "));
                const primeira = p.locator('.rsmPerg[data-familia="bens"]');
                assert.match(await primeira.getAttribute("title"), /Só 5 estados/);
                const meta = primeira.locator(".odLinhaMeta");
                assert.match(await meta.innerText(), /Sem Resposta\s*Busca Parcial/);
                assert.equal(await meta.getByRole("img", { name: "Novo" }).count(), 1);
                assert.equal(await meta.getByRole("img", { name: "Indício" }).count(), 1);
                assert.ok(await meta.locator(".rsmSelo").evaluateAll(selos => selos.every(el => el.scrollWidth <= el.clientWidth + 1)));
                if (width === 1440) {
                    assert.equal(await meta.evaluate(el => el.offsetWidth), 220);
                    assert.deepEqual(await primeira.evaluate(el => getComputedStyle(el).gridTemplateColumns.split(" ").filter((_, i) => i !== 2)),
                        ["32px", "196px", "220px", "18px"]);
                }
                const gaveta = p.locator("dialog.gaveta[open]");
                const fechar = async () => {
                    await p.keyboard.press("Escape");
                    await gaveta.waitFor({ state: "detached" });
                };
                await primeira.locator(".odLinhaValor").click();
                await gaveta.locator(".rsmGavetaResumo").getByRole("button", { name: "Ampliar a Busca" }).waitFor();
                assert.match(await gaveta.locator(".rsmAlcanceGaveta").innerText(), /Só 5 estados/);
                for (const classe of [".rsmGrupo button[data-bem]", ".rsmGrupo .rsmBem:not([data-bem], .rsmFonteChip)", ".rsmFonteChip"]) {
                    const alturas = await gaveta.locator(classe).evaluateAll(els => els.map(el => el.offsetHeight));
                    assert.ok(alturas.length >= 2, classe);
                    assert.deepEqual([...new Set(alturas)], [72], classe);
                }
                await conferirCaixas(p, ".gaveta .rsmBem");
                await gaveta.locator("button[data-bem]").first().click();
                assert.match(await gaveta.locator(".rsmDetalheInteiro").innerText(), /Transferência Registrada Após a Abertura da Execução/);
                await gaveta.getByRole("button", { name: "Voltar" }).click();
                await gaveta.locator("button[data-bem]").first().waitFor();
                await fechar();
                await p.locator('.rsmPerg[data-familia="localizar"]').click();
                await gaveta.locator(".rsmGavetaResumo").getByText("Aguardando a Resposta").waitFor();
                await fechar();
                await p.locator('.rsmPerg[data-familia="dividas"]').click();
                await gaveta.getByRole("button", { name: "Consultar", exact: true }).waitFor();
                await fechar();
                await p.locator(".rsmItem").first().click();
                assert.equal(await gaveta.getByRole("heading").innerText(), frase);
                await fechar();
                await p.locator(".rsmEventoCartao").first().click();
                assert.equal(await gaveta.getByRole("heading").innerText(), frase);
                await fechar();
                await p.locator(".rsmEspera").first().click();
                assert.equal(await gaveta.locator(".rsmDetalheInteiro").innerText(), acao);
                await fechar();
                await p.locator('.rsmTarefa [data-act="task"]').click();
                assert.equal(await gaveta.locator("textarea").inputValue(), acao);
                await fechar();
                await p.locator(".rsmNota").click();
                assert.equal(await gaveta.locator("textarea").inputValue(), nota);
                await fechar();
                assert.deepEqual(erros, []);
                console.log(width, tema, "Gaveta 72 px, Dimensões, Reticências e Ações OK");
            }
            await p.close();
        }
    }
} finally {
    await browser.close();
}
