import { larguras, temas } from "./cenarios.mjs";
import assert from "node:assert/strict";
import { spawn } from "node:child_process";
import { createInterface } from "node:readline";
import { chromium } from "./Admin/playwright.mjs";
import { caminhoPublico, evidencias } from "../Frontend/support/caminhos.mjs";
import { separadoresVisiveis } from "./estudio-componentes.mjs";

// A espera e o resultado do Conhecer, servidos pelo Laravel da worktree com pedidos fictícios.
const servidor = spawn("scripts/agente/container", ["env", "LOG_CHANNEL=stderr", "LOG_LEVEL=error", "APP_URL=http://localhost",
    "php", "tests/Browser/estudio-conhecer.php"], { stdio: ["pipe", "pipe", "inherit"] });
const fim = new Promise(resolve => servidor.once("close", resolve));
const linhas = createInterface({ input: servidor.stdout })[Symbol.asyncIterator]();
const pasta = evidencias("estudio-conhecer");
let fila = Promise.resolve();
function enviar(metodo, destino, dados = {}) {
    const resposta = fila.then(async () => {
        servidor.stdin.write(JSON.stringify([metodo, String(destino), dados]) + "\n");
        let linha;
        do {
            linha = await linhas.next();
        } while (!linha.done && !linha.value.trim());
        assert.ok(!linha.done, "O Laravel terminou sem responder a " + destino);
        return JSON.parse(linha.value);
    });
    fila = resposta.catch(() => {});
    return resposta;
}
const novo = async cenario => (await enviar("pedido", cenario)).id;
const avancar = (id, etapa, respondidas = []) => enviar("avancar", id, { etapa, respondidas });

async function abrirPagina(browser, { width, tema }, { movimento = "reduce" } = {}) {
    const celular = width === 390;
    const contexto = await browser.newContext({ viewport: { width, height: celular ? 844 : 900 }, hasTouch: celular, reducedMotion: movimento, acceptDownloads: true });
    const page = await contexto.newPage();
    page.setDefaultTimeout(15000);
    if (tema === "escuro") await page.addInitScript(() => localStorage.setItem("od-estudio-tema", "dark"));
    // O andamento é pedido a cada 4 s; no teste o relógio anda mais depressa, com a mesma conta de quantas vezes.
    await page.addInitScript(() => {
        const real = window.setTimeout;
        // O limite de 25 s de cada pergunta só encurta quando o teste pede.
        window.setTimeout = (f, ms, ...resto) => real(f, ms === 25000 ? window.limite || ms : ms >= 4000 ? ms / 20 : ms, ...resto);
    });
    const estado = { erros: [], consultas: 0, semRede: false, status: 0, presa: false, celular };
    page.on("pageerror", erro => estado.erros.push(erro.message));
    await page.route("**/*", async route => {
        const req = route.request();
        const { pathname, search } = new URL(req.url());
        if (/^\/(css|js|images|binary_files|fonts)\//.test(pathname)) return route.fulfill({ path: caminhoPublico(pathname) });
        if (/\/baixar$/.test(pathname)) return route.fulfill({ body: "%PDF-1.4", headers: { "Content-Type": "application/pdf", "Content-Disposition": 'attachment; filename="relatorio.pdf"' } });
        if (pathname === "/app/processos/verificar-cobertura") return route.fulfill({ json: { coberto: true, preco_verificacao: .4, preco_inicial: .4,
            monitoramento: { preco: .9, unidade: "mês" }, ja_monitorado: false, processo_id: null } });
        if (!pathname.startsWith("/app/relatorios/")) return route.abort();
        const html = req.isNavigationRequest() && !pathname.includes("/comprovante/");
        if (!html && pathname.endsWith("/resultado")) {
            estado.consultas++;
            if (estado.semRede) return route.abort("internetdisconnected");
            if (estado.status) return route.fulfill({ status: estado.status, json: { message: "Not Found" } });
            if (estado.presa) return;
        }
        const r = await enviar(req.method(), pathname + search, { ...(req.method() === "POST" ? req.postDataJSON() : {}), html });
        await route.fulfill({ status: r.status, contentType: r.tipo, body: Buffer.from(r.body, "base64") }).catch(() => {});
    });
    const url = id => `http://localhost/app/relatorios/${id}/resultado?estudio=1`;
    const abrir = async id => {
        await page.goto(url(id));
        await page.locator("#crTela:not([aria-busy])").waitFor();
    };
    const conferir = async (nome, foto = true) => {
        await page.evaluate(() => document.fonts.ready);
        // Longe do menu, que abre por cima da página ao passar o mouse.
        if (!celular) await page.mouse.move(width - 5, 899);
        if (foto) await page.screenshot({ path: `${pasta}/${nome}-${tema}-${width}.png`, animations: "disabled" });
        const medida = await page.evaluate(() => ({ sobra: document.documentElement.scrollWidth - innerWidth,
            pequenos: [...document.querySelectorAll(".crTela *, .crGaveta *")].filter(el => el.checkVisibility() && [...el.childNodes].some(n => n.nodeType === 3 && n.textContent.trim())
                && (f => f > 0 && f < 14)(parseFloat(getComputedStyle(el).fontSize))).map(el => el.innerText),
            alturas: ["#crLista .crItem", "#crFontes .crFonte", ".crPassos .crPasso"].map(s => [...document.querySelectorAll(s)].filter(el => el.checkVisibility()))
                .map(els => [...new Set(els.map(el => { const r = el.getBoundingClientRect(); return Math.round(r.width) + "x" + Math.round(r.height); }))]).filter(l => l.length > 1),
            cortados: [...document.querySelectorAll(".crTela :is(b, h2, small, .odSelo > span, .odBotao, .crVidro, .odPilula)")].filter(el => el.checkVisibility() && el.scrollWidth > el.clientWidth + 1 && getComputedStyle(el).display !== "inline").map(el => el.innerText) }));
        assert.ok(medida.sobra <= 1, `${nome} passa ${medida.sobra} px da tela`);
        assert.deepEqual(medida.pequenos, [], nome + " tem letra menor que 14 px");
        assert.deepEqual(medida.alturas, [], nome + " tem cards de tamanhos diferentes");
        assert.deepEqual(medida.cortados, [], nome + " tem texto cortado");
        assert.deepEqual((await separadoresVisiveis(page, nome)).filter(t => !t.endsWith(" · OficialData")), []);
        assert.equal(await page.locator(".crTela").getByText(/\btaxas?\b/i).count(), 0);
        assert.deepEqual(estado.erros, []);
    };
    return { page, contexto, estado, abrir, conferir, url, gaveta: page.locator("dialog.gaveta[open]"),
        fatia: i => page.locator(`.crFigura:visible .an[data-parte="${i}"]`), foco: i => page.locator(`.crFigura:visible .crFoco[data-parte="${i}"]`), linha: i => page.locator(`.crLinha[data-parte="${i}"]`) };
}

/** A espera inteira: a fatia acende com a última resposta, a página recarrega no meio, a rede cai e o resultado chega. */
async function espera(browser, combinacao) {
    const t = await abrirPagina(browser, combinacao);
    const { page, estado, fatia, linha } = t;
    const id = await novo("espera");
    await avancar(id, "principal", ["pgfn_devedores"]);
    await t.abrir(id);
    const total = await page.locator(".crAnel span").innerText();
    assert.equal(await page.locator("body.dark").count(), Number(combinacao.tema === "escuro"));
    const dividas = () => fatia(2).getAttribute("data-estado");
    assert.equal(await dividas(), "lendo");
    assert.equal(await linha(2).locator("b").innerText(), "Consultando");
    assert.equal(await fatia(1).getAttribute("data-estado"), "fila");
    assert.match(await page.locator(".crChegou").innerText(), /Dívida Ativa da União\s+Nada Consta/);
    assert.equal(await fatia(2).evaluate(el => getComputedStyle(el.querySelector(".feixe")).animationName), "none");
    await t.conferir("espera");

    // A segunda fonte de dívida responde: só então a fatia muda, sem recarregar.
    await page.evaluate(() => { window.mesma = true; });
    await avancar(id, "principal", ["pgfn_devedores", "cadin_nacional"]);
    await page.locator('.crLinha[data-parte="2"][data-estado="pronta"]').waitFor();
    assert.equal(await fatia(2).getAttribute("data-tom"), "ok");
    assert.equal(await linha(2).locator("b").innerText(), "Nada Consta");
    assert.equal(await page.evaluate(() => window.mesma), true);
    assert.match(await page.locator(".crChegou").innerText(), /CADIN/);

    // Recarregar no meio continua de onde está.
    await page.reload();
    await page.locator('.crLinha[data-parte="2"][data-estado="pronta"]').waitFor();
    assert.equal(await fatia(4).getAttribute("data-estado"), "lendo");

    // Aba escondida não pergunta; à vista, volta com uma pergunta por vez.
    const esconder = sim => page.evaluate(v => {
        Object.defineProperty(document, "hidden", { value: v, configurable: true });
        document.dispatchEvent(new Event("visibilitychange"));
    }, sim);
    await esconder(true);
    const paradas = estado.consultas;
    await page.waitForTimeout(700);
    assert.ok(estado.consultas <= paradas + 1, "a aba escondida continuou perguntando");
    await Promise.all([page.waitForResponse(/\/resultado$/), esconder(false)]);

    // Sem rede: avisa, tenta mais devagar, e o botão pergunta na hora.
    estado.semRede = true;
    await page.getByRole("button", { name: "Tentar Agora" }).waitFor();
    await t.conferir("espera-sem-rede", false);
    // Clica antes de a rede voltar: a página também tenta sozinha, e o botão sumiria no meio do clique.
    await page.getByRole("button", { name: "Tentar Agora" }).click();
    estado.semRede = false;
    await page.locator(".crFim [role=alert]").waitFor({ state: "detached" });

    // Pergunta que nunca volta é abandonada, e a página avisa e tenta de novo.
    await page.evaluate(() => { window.limite = 200; });
    estado.presa = true;
    await page.getByRole("button", { name: "Tentar Agora" }).waitFor();
    estado.semRede = true;
    estado.presa = false;
    await page.evaluate(() => { window.limite = 0; });
    await page.getByRole("button", { name: "Tentar Agora" }).click();
    estado.semRede = false;
    await page.locator(".crFim [role=alert]").waitFor({ state: "detached" });

    // Sair e voltar pelo histórico não duplica as perguntas.
    await page.goto("http://localhost/app/relatorios/historico?estudio=1");
    await page.goBack();
    await page.locator("#crTela:not([aria-busy])").waitFor();
    const antes = estado.consultas;
    await page.waitForTimeout(1000);
    assert.ok(estado.consultas - antes <= 6, `${estado.consultas - antes} perguntas em 1 s`);

    await avancar(id, "montagem", ["todas"]);
    await page.getByText(/^(\d+) de \1 tribunais consultados/).or(page.locator('.crLinha[data-parte="3"][data-estado="pronta"]')).first().waitFor();
    // O relatório fica pronto com a página aberta: ela não muda sozinha.
    await avancar(id, "pronto");
    const ver = page.getByRole("button", { name: "Ver Resultado" });
    await ver.waitFor();
    assert.match(await page.locator("#crFala").textContent(), /pronto/);
    assert.equal(await page.locator(".crAnel span").innerText(), total, "o total mudou entre a espera e o fim");
    await t.conferir("espera-pronta");
    const fechadas = estado.consultas;
    await ver.click();
    await page.getByRole("heading", { name: "Nada Contra" }).waitFor();
    assert.equal(await page.evaluate(() => document.activeElement.textContent), "Nada Contra");
    await page.waitForTimeout(400);
    assert.equal(estado.consultas, fechadas, "continuou perguntando depois de pronto");
    await t.conferir("nada");
    await t.contexto.close();
}

/** Os tribunais do Brasil todo: a prévia do que já saiu, a contagem andando e o resultado com os tribunais recolhidos. */
async function brasil(browser, combinacao) {
    const t = await abrirPagina(browser, combinacao);
    const { page, estado, linha, gaveta } = t;
    const { celular } = estado;
    const id = await novo("brasil");
    await avancar(id, "processos", ["principais"]);
    await t.abrir(id);
    await page.getByRole("heading", { name: "Procurando Processos" }).waitFor();
    assert.match(await page.locator(".crAgora p").innerText(), /^\d+ de \d+ tribunais consultados\. Pode sair: avisamos por e-mail/);
    await t.conferir("brasil-espera");

    await page.getByRole("button", { name: "Ver o Que Já Saiu" }).click();
    await page.getByRole("heading", { name: "Pontos de Atenção" }).waitFor();
    const conta = page.locator(".crEmCurso b");
    assert.match(await conta.innerText(), /^\d+ de \d+ Tribunais Consultados\.$/);
    assert.equal(await page.getByRole("button", { name: /Baixar PDF|Pôr no Caso/ }).count(), 0);
    assert.doesNotMatch(await linha(3).innerText(), /Nada Consta|Nenhum/);
    await t.conferir("brasil-previa");
    // A prévia abre os detalhes, e a pergunta ao servidor continua sem trocar o que a pessoa lê.
    await linha(2).click();
    await gaveta.getByRole("heading", { name: "Nada Consta" }).waitFor();
    const antes = estado.consultas;
    // Com a máquina cheia, a próxima pergunta demora mais que o intervalo da tela.
    for (let i = 0; i < 50 && estado.consultas === antes; i++) await page.waitForTimeout(200);
    assert.ok(estado.consultas > antes, "a prévia parou de perguntar");
    assert.equal(await gaveta.count(), 1);
    await page.keyboard.press("Escape");
    // Sem rede, a prévia avisa, continua na tela e volta a perguntar.
    estado.semRede = true;
    await page.locator(".crRede [role=alert]").waitFor();
    estado.semRede = false;
    await page.locator(".crRede [role=alert]").waitFor({ state: "detached" });

    await avancar(id, "pronto");
    await page.getByText("Relatório Pronto.", { exact: true }).waitFor();
    await page.getByRole("button", { name: "Ver Resultado" }).first().click();
    await page.locator(".crEmCurso").waitFor({ state: "detached" });
    assert.equal(await page.evaluate(() => document.activeElement.textContent), "Pontos de Atenção");
    await t.conferir("brasil-resultado");
    const fechadas = estado.consultas;
    await page.waitForTimeout(400);
    assert.equal(estado.consultas, fechadas, "continuou perguntando depois de pronto");

    if (celular) await page.locator(".crAbas").getByRole("button", { name: "Fontes" }).click();
    const cards = page.locator("#crFontes .crFonte:visible"), dobra = page.locator("#crDobra");
    const poucos = await cards.count();
    assert.match(await dobra.innerText(), /^Ver as \d+ Buscas Sem Processo$/);
    await page.getByRole("heading", { name: "O Que Esta Busca Não Alcança" }).scrollIntoViewIfNeeded();
    await t.conferir("brasil-fontes");
    await dobra.click();
    assert.ok(await cards.count() > poucos + 12);
    assert.equal(await dobra.isVisible(), false);
    assert.ok(await page.evaluate(() => document.activeElement.classList.contains("crFonte")));
    await t.conferir("brasil-abertas", false);
    await t.contexto.close();
}

/** Com movimento ligado, a fatia que está sendo lida anima. */
async function movimento(browser, combinacao) {
    const t = await abrirPagina(browser, combinacao, { movimento: "no-preference" });
    const id = await novo("espera-pessoa");
    await avancar(id, "principal", ["pgfn_devedores"]);
    await t.abrir(id);
    assert.equal(await t.fatia(2).evaluate(el => getComputedStyle(el.querySelector(".feixe")).animationName), "cr-varre");
    await t.conferir("espera-pessoa");
    await t.contexto.close();
}

async function resultado(browser, combinacao) {
    const t = await abrirPagina(browser, combinacao);
    const { page, gaveta, estado } = t;
    const { celular } = estado;
    const aba = nome => celular ? page.locator(".crAbas").getByRole("button", { name: nome }).click() : null;
    const id = await novo("conferir");
    await t.abrir(id);
    await page.getByRole("heading", { name: "Pontos de Atenção" }).waitFor();
    assert.equal(await page.getByText(/Decidir|Sua Decisão|Confira Antes|Melhor Parar/).count(), 0);
    assert.equal(estado.consultas, 0);
    assert.equal(await page.locator('.crTela img[src^="data:"]:not([src^="data:image/svg"])').count(), 0, "logo embutido no resultado");
    await t.conferir("conferir");
    if (!celular) await page.screenshot({ path: `${pasta}/conferir-inteira-${combinacao.tema}-1440.png`, fullPage: true, animations: "disabled" });

    // A fatia abre a pergunta, no mouse e no teclado, e o foco volta para ela.
    assert.equal(await t.foco(3).getAttribute("aria-label"), "Está Sendo Processada? Sim, 2 Vezes");
    // O Tab anda da primeira à sexta pergunta, e não pela ordem do desenho.
    await t.foco(0).focus();
    for (const i of [0, 1, 2, 3, 4, 5]) {
        assert.equal(await page.evaluate(() => document.activeElement.dataset.parte), String(i));
        await page.keyboard.press("Tab");
    }
    await t.foco(3).focus();
    await page.keyboard.press("Enter");
    await gaveta.getByRole("heading", { name: "Sim, 2 Vezes" }).waitFor();
    assert.equal(await gaveta.locator(".crFonte").count(), 3);
    await t.conferir("pergunta");
    // Um achado aberto dali volta para a pergunta.
    await gaveta.locator(".crItem").first().click();
    await gaveta.getByText("0000001-11.2026.8.26.0100").waitFor();
    await gaveta.getByRole("button", { name: "Voltar" }).click();
    await gaveta.getByRole("heading", { name: "Sim, 2 Vezes" }).waitFor();
    await page.keyboard.press("Escape");
    await gaveta.waitFor({ state: "detached" }).catch(() => {});
    assert.equal(await page.evaluate(() => document.activeElement.dataset.parte), "3");
    // A janela cobre o meio da parede e é da mesma fatia.
    await t.fatia(2).evaluate(el => el.scrollIntoView({ block: "center" }));
    await t.fatia(2).locator(".fl").first().click({ force: true });
    await gaveta.getByRole("heading", { name: "Falta 1 Resposta" }).waitFor();
    await gaveta.getByRole("button", { name: "Ver Todas as Fontes" }).click();
    await page.locator("#crFontes").waitFor();
    assert.equal(await page.evaluate(() => document.activeElement.textContent), "O Que Cada Fonte Respondeu");
    assert.match(await page.locator("#crFontes header span").innerText(), /^20 de 21$/);

    if (celular) {
        const situacoes = page.locator("[data-situacao]");
        await situacoes.filter({ hasText: "Sem Resposta" }).click();
        assert.equal(await page.locator("#crFontes .crFonte:visible").count(), 1);
        await t.conferir("fontes-sem-resposta", false);
        await situacoes.first().click();
        await t.conferir("fontes");
    }
    // Sem comprovante é dito; com comprovante, abre o arquivo.
    await page.locator(".crFonte", { hasText: "CADIN" }).click();
    await gaveta.getByText("Sem Comprovante").waitFor();
    assert.equal(await gaveta.getByText(/não quer dizer nada consta/).count(), 1);
    await page.keyboard.press("Escape");
    await page.locator(".crFonte", { hasText: "Trabalhistas" }).click();
    assert.equal(await gaveta.getByRole("link", { name: "Ver Comprovante" }).getAttribute("href"), `/app/relatorios/${id}/comprovante/cndt`);
    await t.conferir("fonte");
    await page.keyboard.press("Escape");

    // Tudo Que Encontramos: só os tipos presentes, e o filtro vale.
    await aba("Achados");
    assert.deepEqual(await page.locator("[data-filtro]").allInnerTexts(), ["Tudo 4", "Processos 3", "Nomes a Confirmar 1"]);
    await page.locator('[data-filtro="nome"]').click();
    assert.equal(await page.locator("#crLista .crItem").count(), 1);
    assert.match(await page.locator("#crLista").innerText(), /Ricardo Moura, Vereador/);
    assert.doesNotMatch(await page.locator("#crLista").innerText(), /Restrição|Irregular/);
    await page.locator('[data-filtro="processo"]').click();
    assert.equal(await page.locator("#crLista .crItem").count(), 3);
    if (celular) await t.conferir("achados");
    // A gravidade também aparece no celular.
    assert.deepEqual(await page.locator("#crLista .odSelo:visible").allInnerTexts(), ["Conferir", "Conferir", "Informativo"]);
    // O processo abre com os campos dele, e nome com marcação aparece como texto.
    await page.locator("#crLista .crItem", { hasText: "R$ 12.200,00" }).click();
    for (const texto of ["0000002-11.2026.8.26.0100", "R$ 12.200,00", "Compra e Venda", "3ª Vara Cível, São Paulo", "14/03/2025", "Em Andamento", "Contra Quem", "Último Andamento"]) {
        await gaveta.getByText(texto, { exact: true }).first().waitFor();
    }
    assert.match(await gaveta.locator(".fqCaixa dl").innerText(), /<b>ltda<\/b>/i);
    await gaveta.getByText(/^Processo \d de 3$/).waitFor();
    await t.conferir("processo");
    // A fonte fica a um toque, e a volta cai no processo em que a pessoa parou, não no primeiro.
    const anda = gaveta.getByRole("button", { name: "Próximo", exact: true });
    await (await anda.isEnabled() ? anda : gaveta.getByRole("button", { name: "Anterior", exact: true })).click();
    await gaveta.getByText("0000002-11.2026.8.26.0100", { exact: true }).waitFor({ state: "detached" });
    const parada = await gaveta.locator(".kick").innerText();
    await gaveta.getByRole("button", { name: "Ver a Fonte" }).click();
    await gaveta.getByText("Consultado em").waitFor();
    await gaveta.getByRole("button", { name: "Voltar" }).click();
    await gaveta.getByText(parada, { exact: true }).waitFor();
    await page.keyboard.press("Escape");

    // Os sócios e a pessoa a confirmar.
    await aba("Sócios");
    await page.locator(".crNo", { hasText: "Ricardo Moura" }).click();
    await gaveta.getByText("***.456.789-**").waitFor();
    await t.conferir("socio");
    await page.keyboard.press("Escape");
    if (celular) {
        await t.conferir("socios");
        await aba("Mudanças");
        await t.conferir("mudancas");
        // A ação principal: primeiro os passos, depois o PDF.
        const principal = page.locator(".odBarraCelular .principal");
        assert.equal(await principal.innerText(), "Próximos Passos");
        await principal.click();
        assert.equal(await page.evaluate(() => document.activeElement.textContent), "Próximos Passos");
        assert.equal(await principal.innerText(), "Baixar PDF");
        await t.conferir("passos");
        const [baixado] = await Promise.all([page.waitForEvent("download"), principal.click()]);
        assert.match(baixado.url(), /\/baixar$/);
        await page.getByLabel("Mais Ações").click();
        assert.match(await page.locator(".odAcoesLista").innerText(), /Baixar PDF[\s\S]*Pôr no Caso/);
        await t.conferir("mais-acoes");
        await page.locator(".odAcoesLista").getByRole("button", { name: /Pôr no Caso/ }).click();
    } else {
        await page.getByRole("button", { name: "Pôr no Caso" }).click();
    }
    await gaveta.getByRole("heading", { name: "Adicionar Alvo" }).waitFor();
    assert.match(await gaveta.locator("input").first().inputValue(), /00\.000\.000\/0001-91/);
    await page.keyboard.press("Escape");

    // Cada passo abre o que o causou.
    await page.locator(".crPasso", { hasText: "Ver o Processo" }).click();
    assert.equal(await gaveta.locator(".crItem").count(), 3);
    await page.keyboard.press("Escape");
    await page.locator(".crPasso", { hasText: "Confirmar o Cargo" }).click();
    await gaveta.getByText("Ter cargo público não é irregular.").waitFor();
    await page.keyboard.press("Escape");
    await page.locator(".crPasso", { hasText: "Ver o Que Faltou" }).click();
    assert.equal(await gaveta.locator(".crFonte").count(), 1);
    await t.contexto.close();
}

/** As outras respostas, a pessoa, a falha, a data de nascimento e a lista cortada. */
async function outras(browser, combinacao) {
    const t = await abrirPagina(browser, combinacao);
    const { page, gaveta } = t;
    for (const [cenario, titulo] of [["parar", "Restrição Encontrada"], ["falta", "Falta Resposta"], ["pessoa", "Pontos de Atenção"], ["pessoa-limpa", "Nada Contra"]]) {
        await t.abrir(await novo(cenario));
        await page.getByRole("heading", { name: titulo }).waitFor();
        await t.conferir(cenario);
        if (cenario === "pessoa") {
            if (t.estado.celular) await page.locator(".crAbas").getByRole("button", { name: "Empresas" }).click();
            assert.equal(await page.locator(".crEmpresas .odSelo").getByText("Encerrada").isVisible(), true);
            if (t.estado.celular) {
                await t.conferir("empresas");
                await page.locator(".crAbas").getByRole("button", { name: "Resposta" }).click();
            }
        }
        if (cenario === "pessoa" && !t.estado.celular) await page.screenshot({ path: `${pasta}/pessoa-inteira-${combinacao.tema}-1440.png`, fullPage: true, animations: "disabled" });
        if (t.estado.celular && cenario === "pessoa-limpa") {
            assert.equal(await page.locator(".odBarraCelular .principal").innerText(), "Baixar PDF");
        }
    }
    await t.abrir(await novo("muitos"));
    await t.conferir("muitos");
    if (t.estado.celular) await page.locator(".crAbas").getByRole("button", { name: "Achados" }).click();
    await page.getByText("O tribunal tem 1.962 processos e a lista traz 100.").first().waitFor();
    assert.equal(await page.locator("#crLista .crItem").count(), 10);
    await page.locator("#crMais").click();
    assert.equal(await page.locator("#crLista .crItem").count(), 20);
    assert.equal(await page.evaluate(() => [...document.querySelectorAll("#crLista .crItem")].indexOf(document.activeElement)), 10);
    // A pergunta na gaveta também abre de dez em dez.
    await page.evaluate(() => scrollTo(0, 0));
    if (t.estado.celular) await page.locator(".crAbas").getByRole("button", { name: "Resposta" }).click();
    await t.linha(3).click();
    assert.equal(await gaveta.locator(".crItem").count(), 10);
    await gaveta.getByRole("button", { name: "Mostrar Mais 10" }).first().click();
    assert.equal(await gaveta.locator(".crItem").count(), 20);
    assert.equal(await page.evaluate(() => [...document.querySelectorAll(".crGaveta .crItem")].indexOf(document.activeElement)), 10);
    await page.keyboard.press("Escape");
    if (t.estado.celular) await page.locator(".crAbas").getByRole("button", { name: "Sócios" }).click();
    assert.equal(await page.getByText("Há mais sócios do que os mostrados aqui.").first().isVisible(), true);

    await t.abrir(await novo("falhou"));
    await page.getByRole("heading", { name: "Relatório Não Concluído" }).waitFor();
    assert.match(await page.locator("#crTela").innerText(), /Não conseguimos montar este relatório\.\s+R\$\s39,00 voltaram ao seu saldo\./);
    assert.doesNotMatch(await page.content(), /SQLSTATE/);
    await t.conferir("falhou");

    await t.abrir(await novo("nascimento"));
    await page.getByLabel("Data de Nascimento").fill("1980-08-07");
    await t.conferir("nascimento");
    // A data entrou e a rede caiu: a página avisa e só pergunta de novo, sem mandar a data outra vez.
    let envios = 0;
    page.on("request", r => { envios += Number(r.method() === "POST"); });
    t.estado.semRede = true;
    await page.getByRole("button", { name: "Continuar" }).click();
    await page.getByRole("button", { name: "Tentar Agora" }).waitFor();
    assert.equal(await page.getByRole("button", { name: "Continuar" }).count(), 0);
    await page.getByRole("button", { name: "Tentar Agora" }).click();
    t.estado.semRede = false;
    await page.locator(".crAnel").waitFor();
    assert.equal(envios, 1);
    assert.deepEqual(t.estado.erros, []);
    // Pedido que não existe mais não é sessão terminada.
    t.estado.status = 404;
    await page.getByText("Não encontramos este pedido.").waitFor();
    assert.equal(await page.getByText("Sua sessão terminou").count(), 0);
    t.estado.status = 0;

    // O esqueleto de Meus Pedidos tem o tamanho da página que vem.
    const pronto = await novo("nada");
    await page.goto("http://localhost/app/relatorios/historico?estudio=1");
    assert.deepEqual(t.estado.erros, []);
    const pedido = page.locator(`.relPedidos a[href*="/${pronto}/resultado"]`);
    await page.evaluate(() => addEventListener("click", e => e.preventDefault()));
    await page.waitForFunction(() => document.querySelector("#esDestino").shadowRoot.querySelector('link[href*="estudio-conhecer"]')?.sheet);
    await pedido.click();
    const medir = () => page.evaluate(() => {
        const raiz = document.querySelector("#esDestino:not([hidden])")?.shadowRoot || document;
        return [".crAbas", ".crPalco", ".crQuadro", ".crLinha", ".crQuem"].map(s => { const r = raiz.querySelector(s).getBoundingClientRect(); return [s, Math.round(r.x), Math.round(r.y), Math.round(r.width)]; });
    });
    await page.locator("#esDestino .crPalco").waitFor();
    const esqueleto = await medir();
    await page.screenshot({ path: `${pasta}/esqueleto-${combinacao.tema}-${combinacao.width}.png`, animations: "disabled" });
    await page.goto("http://localhost" + await pedido.getAttribute("href"));
    await page.locator("#crTela:not([aria-busy])").waitFor();
    const pronta = await medir();
    esqueleto.forEach(([s, ...m], i) => m.forEach((v, j) => assert.ok(Math.abs(v - pronta[i][j + 1]) <= 24, `${s}: esqueleto ${m} e página ${pronta[i].slice(1)}`)));
    // Pedido que falhou ou espera a data mostra a espera do estado dele, não a do resultado.
    await page.goto("http://localhost/app/relatorios/historico?estudio=1");
    await page.evaluate(() => addEventListener("click", e => e.preventDefault()));
    await page.waitForFunction(() => document.querySelector("#esDestino").shadowRoot.querySelector('link[href*="estudio-conhecer"]')?.sheet);
    await page.locator(".relPedido", { hasText: "Não Concluído" }).first().click();
    await page.locator("#esDestino").getByText("Relatório Não Concluído").waitFor();
    assert.equal(await page.locator("#esDestino .crAbas").count(), 0);
    await t.contexto.close();
}

/** O que a tela diz é o que o PDF diz: crédito, sócios que faltam, ligação que não se sabe e lista que só achou o sócio. */
async function igual(browser, combinacao) {
    const t = await abrirPagina(browser, combinacao);
    const { page, gaveta, estado } = t;
    const aba = nome => estado.celular ? page.locator(".crAbas").getByRole("button", { name: nome }).click() : null;
    for (const [cenario, texto] of [["credito-indefinido", "Não Informado"], ["credito-limpo", "Nenhum Registro"], ["credito-registros", "1 Registro"]]) {
        await t.abrir(await novo(cenario));
        assert.equal(await page.locator(".crCampos div", { hasText: "Negativações" }).locator("dd").innerText(), texto, cenario);
    }
    await t.conferir("credito");

    // A dívida que as duas bases trazem entra uma vez só, e os protestos ficam fora do total.
    await t.abrir(await novo("credito-completo"));
    const completo = page.locator(".crCard", { has: page.getByRole("heading", { name: "Crédito Completo" }) });
    const campo = async rotulo => (await completo.locator(".crCampos div", { hasText: rotulo }).locator("dd").innerText()).replace(/\u00a0/g, " ");
    assert.equal(await campo("Dívidas sem Repetir"), "R$ 59.323,86");
    assert.equal(await campo("Protestos"), "2, R$ 18.816,60");
    assert.equal(await campo("Serasa"), "Score 2");
    await page.getByText("Há protesto registrado em cartório").first().waitFor();
    await completo.scrollIntoViewIfNeeded();
    await t.conferir("credito-completo");
    await completo.getByRole("button", { name: "Ver Registros" }).click();
    await gaveta.getByText("Quem Cobra").waitFor();
    await t.conferir("credito-completo-registros");
    await page.keyboard.press("Escape");

    await t.abrir(await novo("sem-socios"));
    await aba("Sócios");
    const socios = page.locator('[data-secao="vinculos"]');
    assert.equal(await socios.getByText("A busca dos sócios não respondeu. Peça o contrato social.").count(), 1);
    assert.equal(await socios.getByText("Não encontramos os sócios desta empresa.").count(), 0);
    await t.conferir("sem-socios");

    // Empresa de nível 2 sem caminho conhecido fica à parte, e dois sócios de mesmo nome são dois.
    await t.abrir(await novo("indireta"));
    await aba("Sócios");
    assert.equal(await socios.locator(".crArvore .crNo", { hasText: "Gama" }).count(), 0);
    assert.equal(await socios.locator(".crIndiretas .crNo", { hasText: "Gama" }).count(), 1);
    const joao = socios.locator(".crArvore .crNo", { hasText: "Joao" });
    assert.equal(await joao.count(), 2);
    for (const [i, mascara] of [[0, "***.111.111-**"], [1, "***.222.222-**"]]) {
        await joao.nth(i).click();
        await gaveta.getByText(mascara).waitFor();
        await page.keyboard.press("Escape");
    }
    await socios.scrollIntoViewIfNeeded();
    await t.conferir("indireta");
    await t.abrir(await novo("direta"));
    await aba("Sócios");
    assert.equal(await socios.locator(".crArvore li li .crNo", { hasText: "Gama" }).count(), 1);
    assert.equal(await socios.locator(".crIndiretas").count(), 0);

    await t.abrir(await novo("so-socio"));
    await aba("Fontes");
    await page.locator(".crFonte", { hasText: "Estados Unidos" }).click();
    await gaveta.getByText("Sem resposta sobre a empresa. Um sócio tem nome parecido.").waitFor();
    await t.conferir("so-socio");
    await t.contexto.close();
}

/** Quem abre pelo e-mail vê a forma da tela antes do script, e ela não pula. Logo só é pedido perto da vista. */
async function chegada(browser, combinacao) {
    const t = await abrirPagina(browser, combinacao);
    const { page } = t;
    const logos = new Set();
    page.on("request", req => { if (req.url().includes("/images/orgaos/")) logos.add(req.url()); });
    let soltar;
    const preso = new Promise(resolve => { soltar = resolve; });
    await page.route("**/js/estudio-conhecer-resultado.js*", async route => { await preso; await route.fallback(); });
    const id = await novo("brasil");
    await avancar(id, "pronto");
    await page.goto(`http://localhost/app/relatorios/${id}/resultado?estudio=1`, { waitUntil: "commit" });
    await page.locator("#crTela[aria-busy] .crVeredito .es-caixa").waitFor();
    await page.evaluate(() => document.fonts.ready);
    const medir = () => page.evaluate(() => [".crAbas", ".crQuem", ".crPergunta", ".crVeredito", ".crQuadro", ".crPassos"].map(s => {
        const caixa = document.querySelector("#crTela " + s).getBoundingClientRect();
        return [s, Math.round(caixa.left), Math.round(caixa.top + scrollY)];
    }));
    const antes = await medir();
    await page.screenshot({ path: `${pasta}/chegada-${combinacao.tema}-${combinacao.width}.png`, animations: "disabled" });
    soltar();
    await page.locator("#crTela:not([aria-busy])").waitFor();
    const depois = await medir();
    antes.forEach(([s, x, y], i) => assert.ok(Math.abs(x - depois[i][1]) <= 2 && Math.abs(y - depois[i][2]) <= 24, `${s}: esqueleto ${[x, y]} e página ${depois[i].slice(1)}`));
    const fontes = await page.locator("#crFontes img[loading=lazy]").count();
    assert.ok(fontes > 40 && logos.size < 25, `${logos.size} logos pedidos de início, ${fontes} fontes`);
    await t.contexto.close();
}

const PARTES = { espera, brasil, chegada, movimento, resultado, outras, igual };
let browser;
try {
    assert.equal((await linhas.next()).value, "pronto");
    browser = await chromium.launch({ executablePath: process.env.CHROMIUM_PATH });
    const tarefas = larguras([1440, 390]).flatMap(width => temas(["claro", "escuro"]).flatMap(tema =>
        // ESTUDIO_SO=espera,resultado roda só essas partes enquanto se ajusta.
        Object.entries(PARTES).filter(([nome]) => !process.env.ESTUDIO_SO || process.env.ESTUDIO_SO.split(",").includes(nome)).map(([nome, parte]) => async () => {
            try {
                await parte(browser, { width, tema });
            } catch (erro) {
                erro.message = `${nome} ${tema} ${width}: ${erro.message}`;
                throw erro;
            }
        })));
    // Páginas independentes, duas por vez.
    const falhas = [];
    await Promise.all([0, 1].map(async () => {
        for (let tarefa; (tarefa = tarefas.shift());) await tarefa().catch(erro => falhas.push(erro));
    }));
    falhas.forEach(erro => console.error(erro.message, "\n", erro.stack?.split("\n").filter(l => l.includes("estudio-conhecer.mjs")).slice(0, 2).join("\n")));
    assert.equal(falhas.length, 0, falhas.length + " partes falharam");
    console.log(pasta);
} finally {
    await browser?.close();
    await fila;
    servidor.stdin.end();
    assert.equal(await fim, 0);
}
