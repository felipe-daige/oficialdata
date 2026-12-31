import { larguras, temas } from "./cenarios.mjs";
import assert from "node:assert/strict";
import { spawn } from "node:child_process";
import { createInterface } from "node:readline";
import { chromium } from "./Admin/playwright.mjs";
import { caminhoPublico, evidencias } from "../Frontend/support/caminhos.mjs";
import { conferirCor, conferirGaveta, escaparGaveta } from "./estudio-componentes.mjs";

// O Laravel da worktree recebe os cliques. A fixture recusa qualquer outra rota.
const servidor = spawn("scripts/agente/container", [
    "env", "LOG_CHANNEL=stderr", "LOG_LEVEL=error", "APP_URL=http://localhost",
    "php", "tests/Browser/estudio-monitoramento.php",
], { stdio: ["pipe", "pipe", "inherit"] });
const fim = new Promise(resolve => servidor.once("close", resolve));
const linhas = createInterface({ input: servidor.stdout })[Symbol.asyncIterator]();
const pasta = evidencias("monitoramento");
const url = "http://localhost/app/monitoramento?estudio=1";
let fila = Promise.resolve();
function enviar(metodo, destino = "", dados = {}) {
    const resposta = fila.then(async () => {
        servidor.stdin.write(JSON.stringify([metodo, destino, dados]) + "\n");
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

async function testar(browser, width, tema) {
    await enviar("reiniciar");
    const celular = width === 390;
    const height = celular ? 844 : 900;
    const page = await browser.newPage({ viewport: { width, height }, hasTouch: celular, reducedMotion: "reduce" });
    page.setDefaultTimeout(20000);
    if (tema === "escuro") await page.addInitScript(() => localStorage.setItem("od-estudio-tema", "dark"));
    const erros = [];
    const liberarFalha = Promise.withResolvers();
    let falharVisto = true;
    let envios = 0, recusarFonte = false, exigirMotivo = false, esperarCotacao, esperarEnvio;
    const contexto = "/app/investigacao/estudio";
    page.on("pageerror", erro => erros.push(erro.message));
    await page.route("**/*", async route => {
        const req = route.request();
        const { pathname, search } = new URL(req.url());
        if (/^\/(css|js|images|binary_files)\//.test(pathname)) {
            return route.fulfill({ path: caminhoPublico(pathname) });
        }
        if (!pathname.startsWith("/app/monitoramento") && !pathname.startsWith(contexto)) return route.abort();
        const html = pathname === "/app/monitoramento";
        if (falharVisto && pathname.includes("/visto/")) {
            falharVisto = false;
            await liberarFalha.promise;
            return route.fulfill({ status: 503, json: { message: "Tente novamente." } });
        }
        let dados = {};
        if (req.method() === "POST" && req.headers()["content-type"] === "application/json") {
            assert.ok(req.headers()["x-csrf-token"]);
            dados = req.postDataJSON();
        } else if (req.method() === "POST") {
            const form = await new Response(req.postDataBuffer(), {
                headers: { "Content-Type": req.headers()["content-type"] },
            }).formData();
            assert.ok(form.get("_token"));
            dados = Object.fromEntries(form);
        }
        if (pathname === contexto + "/monitoramento/cotar" && dados.fontes?.length) await esperarCotacao;
        const recusa = pathname === contexto + "/monitoramento/assinatura" && recusarFonte;
        if (pathname === contexto + "/monitoramento/assinatura") {
            envios++;
            await esperarEnvio;
        }
        if (recusa) {
            // Uma fonte que estava na cotação deixou de poder ser acompanhada antes da confirmação.
            recusarFonte = false;
            dados.fontes = ["cenprot_sp_protestos"];
        }
        let { status, body } = await enviar(req.method(), pathname + search, dados);
        // Quem já é acompanhado tem cadastro e não deve motivo. O Mudar com motivo só aparece forçando a resposta.
        if (exigirMotivo && pathname === contexto + "/monitoramento/cotar") {
            body = JSON.stringify({ ...JSON.parse(body), alvo: { ...JSON.parse(body).alvo, exige_finalidade: true } });
        }
        if (recusa) assert.equal(status, 422);
        else if (status !== 200) erros.push([pathname, status, body.slice(0, 350)]);
        return route.fulfill({
            status, contentType: html ? "text/html; charset=UTF-8" : "application/json",
            body: body.replaceAll("https://oficialdata.com.br", "http://localhost"),
        });
    });
    async function print(nome) {
        await page.evaluate(() => document.fonts.ready);
        const overflow = await page.evaluate(() => document.documentElement.scrollWidth - innerWidth);
        assert.ok(overflow <= 1, nome + " excedeu " + overflow + " px");
        await page.screenshot({ path: pasta + "/" + nome + "-" + tema + "-" + width + ".png", animations: "disabled" });
    }
    async function recarregar(botao) {
        await Promise.all([page.waitForEvent("load"), botao.click()]);
        await page.locator("#list").waitFor();
    }
    await page.goto(url);
    await page.locator("#avisos .monAviso").first().waitFor();
    assert.deepEqual(erros, []);
    // O Início chega por fragmento: a mudança abre a ficha nela e #acompanhar abre a gaveta vazia.
    const ocorrencia = await page.locator("#avisos [data-ocorrencia]").first().getAttribute("data-ocorrencia");
    const gavetaAberta = page.locator("dialog.gaveta[open]");
    for (const [fragmento, aberta] of [
        ["#mudanca/" + ocorrencia, gavetaAberta.locator('[data-mudanca="' + ocorrencia + '"][aria-current="true"]')],
        ["#acompanhar", gavetaAberta.locator("[aria-current=step]").filter({ hasText: "Adicionar" })],
    ]) {
        // Mesmo documento: o fragmento só é lido no carregamento.
        await page.goto(url + fragmento);
        await page.reload();
        await aberta.waitFor({ state: "attached" });
        assert.equal(new URL(page.url()).hash, "", fragmento);
    }
    await page.goto(url);
    await page.locator("#avisos .monAviso").first().waitFor();
    const linhas = page.locator("#list .entry:visible");
    const ana = page.locator(".entry").filter({ hasText: "Ana Lúcia" });
    const chips = page.locator("#chips");
    const cards = page.locator(".monAviso");
    const protesto = cards.filter({ hasText: "Protesto Novo" });
    assert.equal(await cards.count(), 2);
    assert.equal(await linhas.count(), 3);
    assert.match(await protesto.innerText(), /18\/12\/2026/);
    assert.match(await protesto.innerText(), /4\.380,00/);
    assert.equal(await page.locator("body.dark").count(), Number(tema === "escuro"));
    assert.deepEqual(await page.locator(".monResumo strong, .monAviso dd, .monChamada h3, #chips button").evaluateAll(els =>
        els.filter(el => el.scrollWidth > el.clientWidth + 1).map(el => el.innerText)), []);
    await print("pagina");
    if (celular) {
        await page.evaluate(() => window.scrollTo(0, document.querySelector("#bar").getBoundingClientRect().top - 68));
        await print("lista");
        await page.evaluate(() => window.scrollTo(0, 0));
    }
    const alturas = await page.locator(".monResumo > *").evaluateAll(lista => lista.map(el => el.offsetHeight));
    assert.ok(Math.max(...alturas) <= 92 && new Set(alturas).size === 1);
    assert.equal(await page.locator(".monIcones").first().isVisible(), !celular);
    assert.equal(await ana.locator(".monDado small").first().isVisible(), celular);
    assert.equal(await page.locator("#add").innerText(), "Acompanhar Pessoa ou Empresa");
    if (celular) {
        const botao = await page.locator("#add").boundingBox();
        assert.ok(botao.y + botao.height > height - 36);
        assert.ok(await chips.evaluate(el => el.scrollWidth <= el.clientWidth + 1));
        assert.ok(await page.locator("#studioHeading .studioHome").isHidden());
    }
    await page.click("#theme");
    assert.equal(await page.locator("body.dark").count(), Number(tema === "claro"));
    await page.click("#theme");
    await chips.getByText("Com Aviso").click();
    assert.equal(await linhas.count(), 2);
    await chips.getByText("Pausados").click();
    assert.equal(await linhas.count(), 1);
    assert.match(await linhas.innerText(), /Sem Custo/);
    assert.match(await linhas.innerText(), /Nenhuma/);
    await page.click("#clearFilters");
    for (const [busca, nome] of [["ana lucia", "Ana Lúcia"], ["52998224725", "Ana Lúcia"],
        ["11.222.333/0001-81", "Horizonte"], ["00000000e08g12", "Estrela"]]) {
        await page.fill("#q", busca);
        assert.equal(await linhas.count(), 1, busca);
        assert.ok((await linhas.innerText()).includes(nome), busca);
    }
    await page.fill("#q", "inexistente");
    assert.ok(await page.locator("#monSemResultado").isVisible());
    await page.click("#clearFilters");
    const alterar = page.locator('[data-open="mon-limite"]');
    if (!celular) {
        await alterar.hover();
        await conferirCor(alterar, "var(--line)", "borderTopColor");
    }
    await page.keyboard.press("Tab");
    await alterar.focus();
    assert.ok(await alterar.evaluate(el => el.matches(":focus-visible") && getComputedStyle(el).outlineStyle !== "none"));
    await alterar.press("Enter");
    const limite = await conferirGaveta(page, "Alterar Limite", "Salvar Limite");
    await print("limite");
    await limite.locator("input[name=limite]").fill("-3");
    await limite.getByText("Salvar Limite").click();
    assert.ok(await limite.getByRole("alert").isVisible());
    await limite.locator("input[name=limite]").fill("120,50");
    await recarregar(limite.getByText("Salvar Limite"));
    assert.ok((await alterar.innerText()).includes("120,50"));
    const ver = protesto.locator("[data-open]");
    await ver.click();
    const dialog = await conferirGaveta(page, "Ana Lúcia Ribeiro");
    const dados = dialog.locator(".monDados");
    const historico = dialog.locator(".monHistorico");
    const rodape = dialog.locator(".pe");
    const mudar = rodape.getByRole("button", { name: "Mudar o Que Acompanhar" });
    assert.equal(await mudar.getAttribute("aria-haspopup"), "dialog");
    assert.equal(await dialog.locator("select[name=frequencia]").count(), 0);
    assert.match(await dialog.locator(".kick").innerText(), /529\.982\.247-25/);
    assert.equal(await dados.locator("dt").count(), 5);
    assert.equal(await dados.evaluate(el => getComputedStyle(el).gridTemplateColumns.split(" ").length), 2);
    assert.match(await dados.innerText(), /22\/12\/2026/);
    assert.match(await dados.innerText(), /29\/12\/2026/);
    assert.equal(await dialog.locator(".monFonte").count(), 3);
    assert.equal(await dialog.getByText("Sem Mudança", { exact: true }).count(), 2);
    const leitura = dialog.locator(".monFonte").filter({ hasText: "Protestos" });
    assert.match(await leitura.innerText(), /Mudou/);
    assert.match(await leitura.innerText(), /4\.380,00\nProtestado em 18\/12\/2026/);
    assert.match(await historico.locator("[aria-current]").innerText(), /Protestado em 18\/12\/2026/);
    assert.ok(await historico.locator("[data-lido]").isHidden());
    const pausar = rodape.getByRole("button", { name: "Pausar" });
    const retomar = rodape.getByRole("button", { name: "Retomar" });
    assert.equal(Math.round((await pausar.boundingBox()).y), Math.round((await mudar.boundingBox()).y));
    assert.deepEqual(await dialog.locator(".monLeitura b, .monLeitura .odSelo, .monPe .grande, .monDados dd").evaluateAll(els =>
        els.filter(el => el.scrollWidth > el.clientWidth + 1).map(el => el.innerText)), []);
    const conferirAbertura = async () => {
        assert.equal(await dialog.locator(".corpo").evaluate(el => el.scrollTop), 0);
        assert.ok(await dados.locator("dt").first().evaluate(el =>
            el.getBoundingClientRect().top >= el.closest(".corpo").getBoundingClientRect().top));
    };
    await conferirAbertura();
    await print("detalhes");
    await escaparGaveta(page, ver);
    const certidao = cards.getByRole("button", { name: "Ver Certidão" });
    await certidao.click();
    await conferirGaveta(page, "Horizonte Logística LTDA");
    assert.match(await dialog.locator(".monItens").innerText(), /Vence em 5 Dias/);
    assert.match(await historico.innerText(), /27\/12\/2026/);
    await conferirAbertura();
    await print("certidao");
    await escaparGaveta(page, certidao);
    const marcar = protesto.locator("[data-visto]");
    try {
        await marcar.click();
        assert.ok(await marcar.isDisabled());
    } finally {
        liberarFalha.resolve();
    }
    await protesto.getByText("Tente novamente.").waitFor();
    assert.ok(await marcar.isEnabled());
    assert.equal(await cards.count(), 2);
    await protesto.locator("[data-visto]").click();
    await protesto.waitFor({ state: "detached" });
    assert.ok((await ana.locator(".tag").innerText()).includes("Ativo"));
    assert.match(await chips.locator("[data-filter=alerta]").innerText(), /1/);
    const abrir = ana.locator(".open");
    await abrir.click();
    assert.equal(await dados.locator("[data-situacao]").innerText(), "Ativo");
    assert.ok(await historico.locator("[data-lido]").isVisible());
    await escaparGaveta(page, abrir);
    await cards.locator("[data-visto]").click();
    await page.locator("#monSemAvisos").waitFor();
    await page.reload();
    assert.equal(await cards.count(), 0);
    assert.match(await page.locator("#monSemAvisos").innerText(), /Próxima Verificação em/);
    assert.match(await chips.locator("[data-filter=alerta]").innerText(), /0/);
    await page.evaluate(() => window.scrollTo(0, 0));
    await print("sem-aviso");
    await abrir.click();
    assert.ok(await historico.locator("[data-lido]").isVisible());
    assert.match(await historico.innerText(), /Protestado em 18\/12\/2026/);
    await recarregar(pausar);
    assert.equal(await ana.getAttribute("data-state"), "pausa");
    assert.match(await ana.innerText(), /Sem Custo/);
    await abrir.click();
    assert.match(await dados.innerText(), /Nenhuma/);
    assert.match(await dados.innerText(), /Sem Custo/);
    await print("pausado");
    await recarregar(retomar);
    assert.equal(await ana.getAttribute("data-state"), "ativo");
    assert.match(await ana.innerText(), /29\/12\/2026/);
    // Parar pergunta antes. Cancelar mantém tudo como estava.
    await abrir.click();
    await dialog.getByRole("button", { name: "Parar de Acompanhar" }).click();
    const pergunta = page.getByRole("alertdialog");
    assert.match(await pergunta.innerText(), /Parar de acompanhar Ana Lúcia.*\?[\s\S]*histórico continua salvo/);
    await print("parar");
    await pergunta.getByRole("button", { name: "Cancelar" }).click();
    assert.equal(await ana.getAttribute("data-state"), "ativo");
    await escaparGaveta(page, abrir);

    await enviar("sem-data");
    await page.reload();
    const faltou = "Data Não Informada pela Fonte";
    assert.equal(await cards.count(), 1);
    assert.ok((await protesto.innerText()).includes(faltou));
    await ver.click();
    assert.ok((await leitura.innerText()).includes(faltou));
    assert.ok((await historico.locator("[aria-current]").innerText()).includes(faltou));
    assert.ok(!(await dialog.innerText()).includes("20/12/2026"));
    await conferirAbertura();
    await print("sem-data");
    await escaparGaveta(page, ver);
    // Duas ocorrências não lidas da mesma ficha, com o título sem data no topo.
    await enviar("reiniciar");
    await enviar("sem-data");
    await page.reload();
    assert.equal(await protesto.count(), 2);
    const anterior = protesto.filter({ hasText: "18/12/2026" }).locator("[data-open]");
    await anterior.click();
    assert.match(await historico.locator("[aria-current]").innerText(), /Protestado em 18\/12\/2026/);
    assert.ok(await historico.locator("[aria-current]").evaluate(el => {
        const limite = el.closest(".corpo").getBoundingClientRect();
        const rect = el.getBoundingClientRect();
        return rect.top >= limite.top - 1 && rect.bottom <= limite.bottom + 1;
    }));
    await escaparGaveta(page, anterior);
    await enviar("verificando");
    await page.reload();
    assert.equal(await ana.getAttribute("data-state"), "verificando");
    assert.match(await ana.locator(".tag").innerText(), /Verificando/);
    assert.ok(await ana.locator(".tag svg").isVisible());
    await ana.evaluate(el => el.scrollIntoView({ block: "center" }));
    await print("verificando");

    const add = page.locator("#add");
    const wizard = page.locator("dialog.gaveta[open]");
    const etapa = wizard.locator("[aria-current=step]");
    const principal = wizard.locator(".pe button").first();
    const cadin = wizard.locator('[data-fonte="tcu_contas_irregulares"] input');
    const nomesEtapas = () => wizard.locator(".etapas li").allInnerTexts();
    const linhaMotivo = wizard.locator(".motivoCaso");
    const continuar = wizard.getByRole("button", { name: "Continuar" });
    const perguntaMotivo = wizard.getByRole("heading", { name: "Para que é este acompanhamento?" });
    const seta = wizard.getByRole("button", { name: "Voltar", exact: true });
    // Mudar sem motivo lembrado: Justificar vem antes, sem barra e sem volta para Adicionar.
    exigirMotivo = true;
    const horizonte = page.locator("#list .entry").filter({ hasText: "Horizonte" }).locator(".open");
    await horizonte.click();
    await wizard.getByRole("button", { name: "Mudar o Que Acompanhar" }).click();
    await perguntaMotivo.waitFor();
    assert.ok(await wizard.locator(".etapas").isHidden());
    assert.ok(await seta.isHidden());
    assert.ok(await continuar.isDisabled());
    await wizard.getByRole("button", { name: "Fechar Painel" }).click();
    await wizard.waitFor({ state: "hidden" });
    exigirMotivo = false;
    const dadosAntes = await enviar("contar");
    let navegacoes = 0;
    page.on("framenavigated", frame => { if (frame === page.mainFrame()) navegacoes++; });
    await add.click();
    await wizard.getByText("Pessoa do Acervo", { exact: true }).waitFor();
    assert.equal(await etapa.innerText(), "Adicionar");
    await print("acompanhar-adicionar");

    async function adicionarDocumento(valor, tipo) {
        await wizard.locator("#alvoValor").fill(valor);
        await wizard.locator("[data-rec]").getByText(new RegExp("Reconhecido: " + tipo)).waitFor();
        await continuar.click();
        await wizard.getByRole("heading", { name: "O Que Acompanhar", exact: true, level: 2 }).waitFor();
    }
    async function escolherDocumento(valor, tipo) {
        await adicionarDocumento(valor, tipo);
        assert.equal(await etapa.innerText(), "Escolher");
    }
    async function selecionarFonte() {
        await cadin.check();
        await wizard.locator(".precoPrincipal:enabled").waitFor();
    }
    // CPF novo sem motivo lembrado: Justificar vem antes de Escolher.
    await adicionarDocumento("123.456.789-09", "CPF");
    await perguntaMotivo.waitFor();
    assert.deepEqual(await nomesEtapas(), ["Adicionar", "Justificar", "Escolher", "Pronto"]);
    assert.equal(await etapa.innerText(), "Justificar");
    assert.equal(await wizard.locator(".monRitmos").count(), 0);
    assert.ok(await continuar.isDisabled());
    await print("acompanhar-justificar");
    // A seta volta a Adicionar com o documento preenchido.
    await seta.click();
    assert.equal((await wizard.locator("#alvoValor").inputValue()).replace(/\D/g, ""), "12345678909");
    assert.equal(await etapa.innerText(), "Adicionar");
    await continuar.click();
    await perguntaMotivo.waitFor();
    // Outro só avança com o texto no tamanho mínimo.
    await wizard.getByRole("button", { name: "Outro" }).click();
    await wizard.locator("#motivoOutro").fill("Curto");
    assert.ok(await continuar.isDisabled());
    await wizard.locator("#motivoOutro").fill("Acompanhar a regularidade trabalhista.");
    await continuar.click();
    await linhaMotivo.waitFor();
    assert.equal(await etapa.innerText(), "Escolher");
    assert.match(await linhaMotivo.innerText(), /Motivo do Acompanhamento\s+Acompanhar a regularidade trabalhista\./);
    assert.ok(await wizard.getByRole("button", { name: "Marque o Que Acompanhar" }).isDisabled());
    assert.equal(await wizard.getByRole("button", { name: "Mensal" }).getAttribute("aria-pressed"), "true");
    const pausaPreco = Promise.withResolvers();
    esperarCotacao = pausaPreco.promise;
    try {
        await cadin.check();
        await wizard.getByRole("button", { name: "Calculando Preço…" }).waitFor();
        assert.ok(await principal.isDisabled());
    } finally {
        pausaPreco.resolve();
    }
    await wizard.locator(".precoPrincipal:enabled").waitFor();
    // Trocar leva a Justificar. Desistir ou trocar mantém ritmo, fontes e preço.
    await wizard.getByRole("button", { name: "Semanal" }).click();
    await wizard.locator(".precoPrincipal:enabled").waitFor();
    const precoAntes = await principal.innerText();
    const conferirEscolha = async motivo => {
        await linhaMotivo.getByText(motivo).waitFor();
        assert.ok(await cadin.isChecked());
        assert.equal(await wizard.getByRole("button", { name: "Semanal" }).getAttribute("aria-pressed"), "true");
        assert.equal(await principal.innerText(), precoAntes);
        assert.ok(await principal.isEnabled());
    };
    const trocarMotivo = linhaMotivo.getByRole("button", { name: "Trocar" });
    await trocarMotivo.click();
    await perguntaMotivo.waitFor();
    assert.equal(await etapa.innerText(), "Justificar");
    assert.equal(await wizard.locator("#motivoOutro").inputValue(), "Acompanhar a regularidade trabalhista.");
    await wizard.getByRole("button", { name: "Análise de Risco" }).click();
    await seta.click();
    await conferirEscolha("Acompanhar a regularidade trabalhista.");
    await trocarMotivo.click();
    await wizard.getByRole("button", { name: "Análise de Risco" }).click();
    await continuar.click();
    await conferirEscolha("Análise de Risco");
    // Sair no meio do cálculo: a volta recalcula em vez de ficar parada.
    const pausaTroca = Promise.withResolvers();
    esperarCotacao = pausaTroca.promise;
    try {
        await wizard.getByRole("button", { name: "Mensal" }).click();
        await wizard.getByRole("button", { name: "Calculando Preço…" }).waitFor();
        await trocarMotivo.click();
        await continuar.click();
        await wizard.getByRole("button", { name: "Calculando Preço…" }).waitFor();
    } finally {
        pausaTroca.resolve();
    }
    await wizard.locator(".precoPrincipal:enabled").waitFor();
    await wizard.locator(".corpo").evaluate(el => el.scrollTop = 0);
    assert.ok(await cadin.evaluate(el => {
        const item = el.closest("[data-fonte]");
        const preco = item.querySelector("[data-preco-fonte]").getBoundingClientRect();
        const caixa = el.getBoundingClientRect();
        return item.offsetHeight < 67 && Math.abs(preco.y + preco.height / 2 - caixa.y - caixa.height / 2) <= 2
            && preco.x > caixa.right;
    }));
    await print("acompanhar-escolher");
    const todas = wizard.getByRole("button", { name: /Ver as \d+ Fontes/ });
    if (await todas.isVisible()) {
        const n = Number((await todas.innerText()).match(/\d+/)[0]);
        await todas.click();
        assert.equal(await wizard.locator("[data-fonte]").count(), n);
        await wizard.getByRole("button", { name: "Ver Menos Fontes" }).click();
    }
    recusarFonte = true;
    await principal.click();
    await wizard.getByRole("alert").getByText("Revise as fontes selecionadas.").waitFor();
    assert.equal(await wizard.locator(".monRecusas li").count(), 1);
    await print("acompanhar-recusa");
    const pausaEnvio = Promise.withResolvers();
    esperarEnvio = pausaEnvio.promise;
    const enviosAntes = envios;
    try {
        const envio = page.waitForRequest(req => req.url().endsWith("/monitoramento/assinatura"));
        await principal.evaluate(b => { b.click(); b.click(); });
        await envio;
        assert.ok(await principal.isDisabled());
    } finally {
        pausaEnvio.resolve();
    }
    await wizard.getByRole("heading", { name: "Acompanhamento Ativo" }).waitFor();
    assert.equal(envios, enviosAntes + 1);
    assert.equal(await etapa.innerText(), "Pronto");
    await print("acompanhar-pronto");
    await wizard.getByRole("button", { name: "Ver na Lista" }).click();
    await wizard.waitFor({ state: "hidden" });
    await page.locator("#list .entry").filter({ hasText: "123.456.789-09" }).getByText("Verificando").waitFor();

    // O limite pode ser alterado dentro do fluxo, preservando pessoa, fontes e frequência.
    const caminhoLimite = "/app/monitoramento/limite-consumo";
    await enviar("POST", caminhoLimite, { limite: 0.01 });
    await add.click();
    await escolherDocumento("11.444.777/0001-61", "CNPJ");
    // Empresa não pede motivo: três etapas e nenhuma linha de motivo.
    assert.deepEqual(await nomesEtapas(), ["Adicionar", "Escolher", "Pronto"]);
    assert.equal(await linhaMotivo.count(), 0);
    await cadin.check();
    await wizard.getByText(/Passa R\$.* do limite do mês/).waitFor();
    assert.ok(await principal.isDisabled());
    await print("acompanhar-acima-do-limite");
    await wizard.getByRole("button", { name: "Alterar Limite" }).click();
    await wizard.locator("input[name=limite]").fill("100");
    await wizard.getByRole("button", { name: "Salvar Limite" }).click();
    await wizard.locator(".precoPrincipal:enabled").waitFor();
    assert.ok(await cadin.isChecked());
    await principal.click();
    await wizard.getByRole("heading", { name: "Acompanhamento Ativo" }).waitFor();
    await wizard.getByRole("button", { name: "Ver na Lista" }).click();
    await wizard.waitFor({ state: "hidden" });
    await page.locator("#list .entry").filter({ hasText: "11.444.777/0001-61" }).getByText("Verificando").waitFor();

    await add.click();
    await wizard.getByRole("button", { name: /Pessoa do Acervo/ }).click();
    await wizard.getByText("Pessoa do Acervo", { exact: true }).waitFor();
    await selecionarFonte();
    // Com motivo lembrado, Justificar não abre: ele aparece na linha.
    assert.equal(await etapa.innerText(), "Escolher");
    assert.deepEqual(await nomesEtapas(), ["Adicionar", "Justificar", "Escolher", "Pronto"]);
    assert.match(await linhaMotivo.innerText(), /Análise de Risco/);
    await principal.click();
    await wizard.getByRole("heading", { name: "Acompanhamento Ativo" }).waitFor();
    await wizard.getByRole("button", { name: "Ver na Lista" }).click();
    await wizard.waitFor({ state: "hidden" });

    await add.click();
    await escolherDocumento("390.533.447-05", "CPF");
    assert.ok(await cadin.isChecked());
    await wizard.getByRole("button", { name: "Quinzenal" }).click();
    await wizard.locator(".precoPrincipal:enabled").waitFor();
    // Mudar também mostra o novo preço do mês antes do clique.
    assert.match(await principal.innerText(), /^Salvar Mudanças, R\$\s[\d.,]+ por Mês$/);
    await wizard.getByRole("button", { name: "Salvar Mudanças" }).click();
    await wizard.getByRole("heading", { name: "Acompanhamento Mudado" }).waitFor();
    await wizard.getByRole("button", { name: "Ver na Lista" }).click();
    await wizard.waitFor({ state: "hidden" });
    const acervo = page.locator("#list .entry").filter({ hasText: "Pessoa do Acervo" });
    assert.match(await acervo.innerText(), /Quinzenal/);
    await acervo.locator(".open").click();
    await wizard.getByRole("button", { name: "Mudar o Que Acompanhar" }).click();
    await wizard.getByRole("button", { name: "Salvar Mudanças" }).waitFor();
    // Pelo Mudar da gaveta de detalhes a pessoa já está escolhida: sem as etapas.
    await wizard.getByRole("heading", { name: "Mudar o Que Acompanhar", level: 2 }).waitFor();
    assert.ok(await wizard.locator(".etapas").isHidden());
    assert.equal(await linhaMotivo.count(), 0);
    assert.equal(await wizard.getByRole("button", { name: "Quinzenal" }).getAttribute("aria-pressed"), "true");
    await print("acompanhar-mudar");
    assert.ok(await cadin.isChecked());
    await wizard.getByRole("button", { name: "Fechar Painel" }).click();
    await wizard.waitFor({ state: "hidden" });
    // Mudar com motivo lembrado: a linha com Trocar, também sem barra.
    exigirMotivo = true;
    await acervo.locator(".open").click();
    await wizard.getByRole("button", { name: "Mudar o Que Acompanhar" }).click();
    await linhaMotivo.getByText("Análise de Risco").waitFor();
    assert.ok(await wizard.locator(".etapas").isHidden());
    await trocarMotivo.click();
    await perguntaMotivo.waitFor();
    assert.ok(await wizard.locator(".etapas").isHidden());
    await continuar.click();
    await linhaMotivo.waitFor();
    assert.equal(await wizard.getByRole("button", { name: "Quinzenal" }).getAttribute("aria-pressed"), "true");
    await wizard.getByRole("button", { name: "Fechar Painel" }).click();
    assert.equal(navegacoes, 0);
    assert.deepEqual(await enviar("contar"), { ...dadosAntes, assinaturas: dadosAntes.assinaturas + 3, empresa_propria: false });
    assert.deepEqual(erros, []);
    await page.close();
    console.log("Monitoramento", width, tema, "OK");
}

let browser;
try {
    assert.equal((await linhas.next()).value, "pronto");
    browser = await chromium.launch({ executablePath: process.env.CHROMIUM_PATH });
    for (const width of larguras([1440, 390])) {
        for (const tema of temas(["claro", "escuro"])) await testar(browser, width, tema);
    }
    console.log(pasta);
} finally {
    await browser?.close();
    await fila;
    servidor.stdin.end();
    assert.equal(await fim, 0);
}
