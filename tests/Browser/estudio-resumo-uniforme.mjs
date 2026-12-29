import { larguras, temas } from "./cenarios.mjs";
// ESTUDIO_RESUMO_EXEMPLO aponta para a leitura gerada pelo Pest. Sem a variável, o teste gera a própria massa.
import assert from "node:assert/strict";
import { execFileSync } from "node:child_process";
import { readFileSync } from "node:fs";
import { join } from "node:path";
import { chromium } from "./Admin/playwright.mjs";
import { componentes, conferirCor } from "./estudio-componentes.mjs";
import { caminhoPublico, evidencias } from "../Frontend/support/caminhos.mjs";

function exemplo() {
    if (process.env.ESTUDIO_RESUMO_EXEMPLO) return JSON.parse(readFileSync(process.env.ESTUDIO_RESUMO_EXEMPLO, "utf8"));
    const log = execFileSync("scripts/agente/container", ["env", "ESTUDIO_RESUMO_EXEMPLO=1", "./vendor/bin/pest",
        "tests/Feature/Investigacao/DossieLeituraTest.php", "--filter=gera a leitura legível"], {
        encoding: "utf8", maxBuffer: 4 * 1024 * 1024,
    });
    return JSON.parse(log.match(/^RESUMO_JSON (.*)$/m)[1]);
}

const { resumo: leitura, linhaInteira, fichas } = exemplo();
const pasta = evidencias("estudio-resumo-uniforme", process.env.PRINTS);
const base = "/app/investigacao/estudio";
const html = componentes(readFileSync("resources/views/autenticado/investigacao/estudio.blade.php", "utf8"))
    .replace(/{{.*?}}/g, "test");
const tarefa = "Reunir as certidões e levar para o próximo despacho a matrícula, a cadeia de proprietários e as datas da transferência.";
const nota = tarefa + "\nConferir as assinaturas na certidão antes de anexar ao processo.";
const caso = { id: 1, nome: "Cobrança de Dívida", layout: { tarefa, nota }, revisao: 1, fichas, leitura };
const raiz = "pf_" + leitura.raiz.documento, empresa = "pj_45987321000160";
const rede = { raiz, nos: [{ id: raiz, rotulo: leitura.raiz.nome }, { id: empresa, rotulo: fichas.find(f => f.documento === "45987321000160").nome },
    { id: "endereco", sub: "Rua Professora Maria de Lourdes Albuquerque Vasconcelos Sobrinho, 120" }], arestas: [] };
const pistas = [{ meio: "endereco", pessoas: [raiz, empresa], tipo: "endereco", indicio: true,
    outros_casos: [{ id: 2, nome: "Busca de Patrimônio em Outro Caso" }] }];

const grupos = {
    perguntas: ".rsmPerg", itens: ".rsmItem", numeros: ".rsmNumeros > div", proxima: ".rsmTarefa",
    esperando: ".rsmEspera", chips: ".rsmChip", tempo: ".rsm > .rsmSecao .rsmTempo > li",
    pistas: ".rsmPista", rastro: ".rsmRastroItem", notas: ".rsmNota",
};

async function conferirCaixas(p, seletores) {
    const problemas = await p.locator(seletores).evaluateAll(grupos => {
        const problemas = [];
        const essenciais = ".odLinhaRotulo:not(.odReticencias), .odLinhaFato, .rsmSelo, .rsmValor, .rsmEventoTitulo, .rsmChipRotulo, .rsmNumero dt, .rsmRastroItem .odLinhaFonte";
        for (const bloco of grupos) {
            const caixa = bloco.getBoundingClientRect();
            for (const el of [bloco, ...bloco.querySelectorAll("*")]) {
                if (!(el instanceof HTMLElement) || !el.checkVisibility()) continue;
                const estilo = getComputedStyle(el);
                const limite = el.getBoundingClientRect();
                const texto = el.textContent.trim();
                const preservar = el.matches(essenciais) && texto;
                if (limite.right > caixa.right + 1 || limite.left < caixa.left - 1 ||
                    limite.top < caixa.top - 1 || limite.bottom > caixa.bottom + 1) {
                    problemas.push([el.className, "Fora do Bloco", texto]);
                }
                if (estilo.textOverflow === "ellipsis" && el.scrollWidth > el.clientWidth) {
                    problemas.push([el.className, "Reticências Ativas", texto]);
                }
                if (texto && el.clientWidth && (el.scrollWidth > el.clientWidth ||
                    el.scrollHeight > el.clientHeight || (preservar && estilo.textOverflow === "ellipsis"))) {
                    problemas.push([el.className, "Texto Cortado", texto, el.scrollWidth, el.clientWidth, estilo.fontSize]);
                }
                if (el.matches(".rsmPonto, .rsmMarco, .rsmSeloNovo i") || /[•…]|\.\.\./.test(texto)) {
                    problemas.push([el.className, "Ponto ou Reticências", texto]);
                }
                for (const pseudo of ["::before", "::after"]) {
                    const decoracao = getComputedStyle(el, pseudo);
                    if (/[•●⬤]/.test(decoracao.content) || (decoracao.content === '""' &&
                        decoracao.width === decoracao.height && parseFloat(decoracao.width) > 0 &&
                        parseFloat(decoracao.borderRadius) >= (decoracao.borderRadius.endsWith("%") ? 50 : parseFloat(decoracao.width) / 2))) {
                        problemas.push([el.className, pseudo, "Ponto Decorativo"]);
                    }
                }
            }
        }
        return problemas;
    });
    assert.deepEqual(problemas, []);
}

async function conferirFaixas(p, seletor) {
    const faixasVazias = await p.locator(seletor).evaluateAll(linhas => [
        ".odLinhaRotulo", ".odLinhaFato", ".odLinhaDetalhe", ".odLinhaFonte", ".odLinhaSelos",
    ].filter(classe => {
        const campos = linhas.flatMap(linha => [...linha.querySelectorAll(classe)]);
        return campos.length && campos.every(campo => !campo.textContent.trim());
    }));
    assert.deepEqual(faixasVazias, [], seletor + " reserva uma faixa vazia em todos os registros");
}

async function medir(p, width, tema) {
    const medidas = await p.evaluate(seletores => Object.fromEntries(Object.entries(seletores).map(([nome, seletor]) => [
        nome, [...document.querySelectorAll(seletor)].map(e => [e.offsetHeight, e.offsetWidth]),
    ])), grupos);
    console.log(width, tema, JSON.stringify(medidas));
    const alturaPergunta = width === 390 ? 96 : 72;
    for (const [nome, grupo] of Object.entries(medidas)) {
        assert.ok(grupo.length, nome);
        assert.equal(new Set(grupo.map(([h]) => h)).size, 1, nome + " varia em altura");
        if (["numeros", "tempo", "chips"].includes(nome)) {
            assert.ok(Math.max(...grupo.map(([, w]) => w)) - Math.min(...grupo.map(([, w]) => w)) <= 1, nome + " varia em largura");
        }
        if (["perguntas", "itens", "proxima", "esperando", "pistas", "rastro", "notas"].includes(nome)) {
            assert.equal(grupo[0][0], nome === "perguntas" ? alturaPergunta : 72, nome);
            await conferirFaixas(p, grupos[nome]);
        }
    }
    assert.equal(medidas.chips[0][0], 44);
    if (width === 390) assert.equal(medidas.tempo[0][0], 72);
    const titulosDosFatos = await p.locator(".rsmEventoTitulo").evaluateAll(els => els.map(el => {
        const texto = document.createRange();
        texto.selectNodeContents(el);
        const linhas = new Set([...texto.getClientRects()].map(retangulo => retangulo.top)).size;
        return { linhas, altura: el.offsetHeight };
    }));
    assert.ok(titulosDosFatos.every(({ altura }) => altura <= 20 * Math.max(...titulosDosFatos.map(e => e.linhas))),
        "A Linha do Tempo só reserva a segunda linha se algum título a usa");
    const fontesDosValores = await p.locator(".rsmValor").evaluateAll(els => els.map(el => getComputedStyle(el).fontSize));
    assert.equal(new Set(fontesDosValores).size, 1, "Os cartões devem usar o mesmo tamanho de texto");
    assert.equal(await p.evaluate(() => document.documentElement.scrollWidth <= innerWidth), true);
    await conferirCaixas(p, [...Object.values(grupos), ".rsmNovos", ".rsmConclusao", ".rsmProxima"].join(", "));
    for (const pergunta of leitura.mais_perguntas.filter(q => q.novo)) {
        const chip = p.locator('.rsmChip[data-familia="' + pergunta.familia + '"]');
        assert.equal(await chip.locator(".rsmSelo").innerText(), "Novo");
        assert.equal(await chip.locator(".rsmChipRotulo").innerText(), pergunta.pergunta);
    }
    const faixas = await p.locator(".rsmEventoCartao").evaluateAll(cartoes =>
        cartoes.map(el => [getComputedStyle(el).borderLeftWidth, getComputedStyle(el).borderLeftColor]));
    assert.ok(faixas.every(([largura]) => largura === "3px"));
    assert.equal(new Set(faixas.map(([, cor]) => cor)).size, 4, "Os quatro tons da Linha do Tempo");
}

async function conferirConteudo(p, width, tema) {
    const bens = p.locator('.rsmPerg[data-familia="bens"]');
    assert.equal(await bens.locator(".odLinhaRotulo").innerText(), "O que ele tem?");
    assert.doesNotMatch(await bens.locator(".odLinhaDetalhe").innerText(), /Fonte Sem Resposta/i);
    const alinhados = await p.locator(".rsmItem").evaluateAll(els => els.every(el => {
        const titulo = el.querySelector(".odLinhaRotulo").getBoundingClientRect();
        const detalhe = el.querySelector(".odLinhaDetalhe").getBoundingClientRect();
        const selo = el.querySelector(".rsmSelo")?.getBoundingClientRect();
        return Math.abs(titulo.left - detalhe.left) <= 1 && detalhe.top - titulo.bottom <= 1 &&
            (innerWidth <= 720 || !selo || Math.abs(titulo.top - selo.top) <= 4);
    }));
    assert.ok(alinhados, "Título e detalhe da Conclusão empilhados e selo alinhado no desktop");
    assert.match(await bens.getAttribute("title"), /Só 5 estados/);
    const meta = bens.locator(".odLinhaMeta");
    assert.deepEqual(await meta.locator(".rsmSelo, .odSelo").allTextContents(), width === 390 ? ["Novo", "+2"] : ["Novo", "Sem Resposta", "+1"]);
    assert.match(await meta.getByText(width === 390 ? "+2" : "+1", { exact: true }).getAttribute("title"), /Só 5 estados/);
    assert.ok(await meta.locator(".odLinhaFonte").innerText());
    await meta.locator(".rsmDataFonte").waitFor();
    if (width !== 390) assert.equal(await meta.evaluate(el => el.offsetWidth), 240);
    assert.match(await p.locator(".rsmRastroItem").first().innerText(), /12 Processos, 1 Execução/);
    assert.match(await p.locator(".rsmRastroItem").first().locator(".odLinhaFonte").innerText(), /Ana Souza/);
    assert.deepEqual(await p.locator('.rsmRastroItem').first().locator('.rsmSelo').allTextContents(), ["Novo"]);
    await p.locator(".rsmRastroTodos").click();
    assert.equal(await p.locator(".rsmRastroItem").count(), leitura.rastro.length);
    await conferirCaixas(p, ".rsmRastroItem");
    await conferirFaixas(p, ".rsmRastroItem");
    assert.equal(await p.locator(".rsmRastroItem .odLinhaFato").count(), 0);
    await p.locator(".rsmRastroTodos").click();

    const gaveta = p.locator("dialog.gaveta[open]");
    const fechar = async () => {
        await p.keyboard.press("Escape");
        await gaveta.waitFor({ state: "detached" });
    };
    await bens.locator(".odLinhaFato").click();
    await gaveta.locator(".rsmGavetaResumo").getByRole("button", { name: "Ampliar a Busca" }).waitFor();
    assert.match(await gaveta.locator(".rsmAlcanceGaveta").innerText(), /Só 5 estados/);
    await gaveta.locator(".rsmEstadosGaveta").getByText("Busca Parcial").waitFor();
    assert.equal(await gaveta.locator("[data-bem]").count(), 6);
    for (const classe of ["[data-bem]", ".rsmBem:not([data-bem], .rsmFonteChip)", ".rsmFonteChip"]) {
        const alturas = await gaveta.locator(classe).evaluateAll(els => els.map(el => el.offsetHeight));
        assert.ok(alturas.length >= 2, classe);
        assert.deepEqual([...new Set(alturas)], [72], classe);
    }
    await conferirCaixas(p, ".gaveta .rsmGaveta, .gaveta .rsmBem");
    if (width !== 768) {
        await gaveta.screenshot({ path: join(pasta, "gaveta-" + width + "-" + tema + ".png") });
    }
    await gaveta.locator("button[data-bem]").first().click();
    await gaveta.locator(".rsmDetalheInteiro").waitFor();
    await gaveta.getByRole("button", { name: "Voltar" }).click();
    await gaveta.locator("button[data-bem]").first().waitFor();
    await fechar();

    const certidoes = p.locator('.rsmChip[data-familia="certidoes"]');
    assert.equal(await certidoes.locator(".rsmChipRotulo").innerText(), "Há certidão positiva?");
    const alerta = certidoes.getByRole("img", { name: "Sem Resposta" });
    assert.equal(await alerta.getAttribute("title"), "Sem Resposta");
    await conferirCor(alerta.locator("svg"), "var(--r-pt)");
    await certidoes.click();
    await gaveta.getByText("Aguardando a Resposta").waitFor();
    await conferirCaixas(p, ".gaveta .rsmGaveta, .gaveta .rsmBem");
    await fechar();
    await p.locator(".rsmMaisItens").click();
    await conferirCaixas(p, ".rsmItem");
    await p.locator(".rsmItem").first().click();
    await gaveta.locator(".rsmDetalheInteiro").waitFor();
    await fechar();
    const evento = p.locator(".rsmEventoCartao").filter({ hasText: "Execução Ajuizada" });
    await evento.click();
    assert.match(await gaveta.getByRole("heading").innerText(), /Execução de Título Extrajudicial/i);
    await fechar();
    await p.locator('[data-rsm="linha"]').click();
    await gaveta.locator(".rsmTempo li").first().waitFor();
    await conferirCaixas(p, ".gaveta .rsmTempo li");
    assert.ok(await gaveta.locator(".rsmTempo li").evaluateAll(itens =>
        itens.every(el => getComputedStyle(el).borderLeftWidth === "3px")));
    await fechar();
    await p.locator('.rsmPerg[data-familia="localizar"]').click();
    await gaveta.locator(".rsmRespostaGaveta").waitFor();
    assert.ok((await gaveta.innerText()).includes(leitura.perguntas.find(p => p.familia === "localizar").fato_completo));
    await conferirCaixas(p, ".gaveta .rsmGaveta, .gaveta .rsmBem");
    await fechar();

    const divida = p.locator(".rsmNumero").filter({ has: p.locator('[data-rsm="valor"]') });
    assert.equal(await divida.locator(".rsmValor").innerText(), "R$\u00a0999.999.999.999,99");
    assert.equal(await divida.locator(".rsmNumeroApoio").innerText(), "Editar");
    await divida.locator('[data-rsm="valor"]').click();
    assert.equal(await p.inputValue("#rsmValorCampo"), "R$\u00a0999.999.999.999,99");
    await p.locator("#rsmValorCampo").fill("100000000000");
    await p.locator(".rsmValorForm").getByRole("button", { name: "Salvar" }).click();
    await p.locator("#rsmValorCampo").waitFor({ state: "detached" });
    assert.equal(await divida.locator(".rsmValor").innerText(), "R$\u00a01.000.000.000,00");
    assert.equal(await divida.locator(".rsmNumeroApoio").innerText(), "Editar");
    await p.locator('.rsmTarefa [data-act="task"]').click();
    assert.equal(await gaveta.locator("textarea").inputValue(), tarefa);
    await fechar();
    await p.locator(".rsmNota").click();
    assert.equal(await gaveta.locator("textarea").inputValue(), nota);
    await fechar();
}

const browser = await chromium.launch({ executablePath: process.env.CHROMIUM_PATH });
try {
    for (const width of larguras([390, 768, 1440])) {
        for (const tema of temas(["light", "dark"])) {
            const p = await browser.newPage({ viewport: { width, height: 960 }, hasTouch: width === 390, reducedMotion: "reduce" });
            p.setDefaultTimeout(10000);
            const erros = [];
            p.on("pageerror", e => erros.push(e.message));
            await p.addInitScript(t => localStorage.setItem("od-estudio-tema", t), tema);
            const abertura = Promise.withResolvers();
            await p.route("**/*", async r => {
                const { pathname } = new URL(r.request().url());
                if (/^\/(js|css|images|binary_files|build)\//.test(pathname)) return r.fulfill({ path: caminhoPublico(pathname) });
                if (pathname === base) return r.fulfill({ contentType: "text/html", body: html });
                if (pathname === base + "/resumo/1") {
                    await abertura.promise;
                    return r.fulfill({ json: caso });
                }
                if (pathname === base + "/resumo/1/ligacoes") return r.fulfill({ json: { rede, pistas, fichas, pessoas: {} } });
                if (pathname === base + "/resumo/1/linha") return r.fulfill({ json: linhaInteira });
                if (pathname === base + "/caso/1" && r.request().method() === "PATCH") {
                    assert.equal(r.request().postDataJSON().valor_divida, 100000000000);
                    return r.fulfill({ json: { valor_divida: { centavos: 100000000000 } } });
                }
                if (pathname === base + "/consultas") return r.fulfill({ json: [] });
                return r.abort();
            });
            await p.goto("http://localhost" + base + "#resumo/1");
            await p.locator("[data-esqueleto] > .rsmAbertura").waitFor();
            await p.evaluate(() => document.fonts.ready);
            const folha = await p.locator(".rsm").boundingBox();
            assert.doesNotMatch(await p.locator("#workspace").innerText(), /Abrindo/);
            await p.screenshot({ path: join(pasta, "abertura-" + width + "-" + tema + ".png") });
            abertura.resolve();
            await p.locator("#rsmTSabemos").waitFor();
            assert.equal(await p.locator(".rsmAbertura").count(), 0);
            const { x, y, width: largura } = await p.locator(".rsm").boundingBox();
            assert.deepEqual([x, y, largura], [folha.x, folha.y, folha.width]);
            await p.evaluate(() => document.fonts.ready);
            assert.equal(await p.locator("body").evaluate(el => el.classList.contains("dark")), tema === "dark");
            if (width === 390) {
                for (const chave of ["Rastro", "Pistas", "Notas"]) await p.locator('[data-dobra="' + chave + '"]').click();
            }
            await p.locator(".rsmPista").last().waitFor();
            await medir(p, width, tema);
            if (width !== 768) {
                for (const [bloco, seletor] of Object.entries({
                    sabemos: "#rsmTSabemos >> xpath=../..", conclusao: ".rsmConclusao",
                    rastro: '[aria-label="Rastro do Caso"]',
                    tempo: "#rsmTTempo >> xpath=../..",
                })) {
                    await p.locator(seletor).screenshot({
                        path: join(pasta, bloco + "-" + width + "-" + tema + ".png"),
                        style: "#studioHeader, body > #menu { visibility: hidden }",
                    });
                }
            }
            await conferirConteudo(p, width, tema);
            assert.deepEqual(erros, []);
            await p.close();
            console.log(width, tema, "Medidas, Conteúdo Principal, Selos e Gavetas OK");
        }
    }
} finally {
    await browser.close();
}
