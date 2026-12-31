import { larguras } from "./cenarios.mjs";
import assert from "node:assert/strict";
import { readFileSync } from "node:fs";
import { chromium } from "./Admin/playwright.mjs";
import { componentes, separadoresVisiveis, justificar } from "./estudio-componentes.mjs";
import { amostras } from "./estudio-amostras.mjs";

// Completar Ficha: o botão da ficha, os atalhos de marcação, o cartório à parte,
// um único pedido e o Próximo Passo quando o cartório responde por último.
const d = amostras();
const pf = d.busca.pessoas[0];
const base = "/app/investigacao/estudio";
const html = componentes(readFileSync("resources/views/autenticado/investigacao/estudio.blade.php", "utf8"))
    .replace(/{{.*?}}/g, "test").replace('data-saldo="test"', 'data-saldo="150"');
const nacional = "busca_processual_nacional", imoveis = "pesquisa_previa_bens";
const chaves = fontes => [...fontes].sort().join(",");
const { completar, completarCota, completarCartorio } = d.pacotes;
const fontesDe = cotacao => Object.keys(cotacao.precos_por_fonte_reais);
const lote = d.lotes.pacote, processos = d.lotes.processos;
const browser = await chromium.launch({ executablePath: process.env.CHROMIUM_PATH });

// O cartório ainda consulta quando as outras fontes do lote comum já responderam.
function cartorioNaFila() {
    const status = structuredClone(lote.final);
    status.status = status.rede.status = "processando";
    status.rede.encerrado_em = null;
    Object.assign(status.rede.alvos[0].fontes.find(f => f.chave === imoveis), {
        estado: "espera", desfecho: null, veredito: null, label: "Aguardando execução", disponivel: false,
    });
    return status;
}

async function cenario(width, parte = "completar") {
    const height = width === 390 ? 844 : 900;
    const page = await browser.newPage({ viewport: { width, height }, hasTouch: width === 390, reducedMotion: "reduce" });
    page.setDefaultTimeout(20000);
    // A Quod da ficha foi consultada em 21/12/2026. Conta como recente.
    await page.clock.install({ time: new Date("2026-12-23T15:00:00Z") });
    const erros = [], pedidos = [], cotacoes = [];
    const sim = { status: cartorioNaFila(), detalhe: lote.andamento, caso: null };
    page.on("pageerror", e => erros.push(e.message));
    await page.route("**/*", async route => {
        const req = route.request();
        const { pathname, hostname, searchParams } = new URL(req.url());
        const json = obj => route.fulfill({ json: obj });
        if (hostname !== "localhost") {
            erros.push("Acesso externo " + hostname);
            return route.abort();
        }
        if (pathname === base) return route.fulfill({ contentType: "text/html", body: html });
        if (/^\/(js|css|images|binary_files)\//.test(pathname)) return route.fulfill({ path: "public" + pathname });
        if (pathname === "/favicon.ico") return route.abort();
        const body = req.postDataJSON();
        if (pathname === base + "/ficha/" + pf.id) {
            const ficha = structuredClone(d.ficha[pf.id]);
            ficha.dados.historico = sim.historico || d.jaTem.dados.historico;
            return json(ficha);
        }
        if (pathname === base + "/perfil/" + pf.id && req.method() === "POST") {
            if (body.somente_locais) return json(d.comEndereco);
            const raiz = { id: "alvo", rotulo: pf.nome, documento: pf.documento, tipo_pessoa: "PF", estado: "raiz", nivel: 0 };
            if ((body.caso ?? null) !== sim.caso) erros.push("Caso incorreto na leitura do perfil");
            return json({ rede: { raiz: raiz.id, nos: [raiz], arestas: [] }, pessoas: { alvo: pf.id }, estado: {}, revisao: 0,
                caso: sim.caso, finalidade_lgpd: sim.caso ? "Cobrança de Dívida" : null });
        }
        if (pathname === base + "/catalogo/" + pf.id) return json(sim.catalogo || d.catalogosPacote.plano);
        if (pathname === base + "/consultas/alvos") return json(body.previa ? d.alvos : d.confirmada);
        if (pathname === "/app/consulta/nova/fontes/calcular-custo") {
            cotacoes.push(body);
            // A categoria cota as próprias fontes. Aqui interessa o pedido, não o valor.
            if (sim.categoria) return json(completarCota);
            const cotacao = [completar, completarCota, completarCartorio]
                .find(c => chaves(fontesDe(c)) === chaves(body.fontes));
            if (cotacao) return json(cotacao);
            erros.push("Sem amostra para " + body.fontes);
            return route.abort();
        }
        if (pathname === "/app/consulta/nova/fontes/executar") {
            pedidos.push(body);
            return json({ success: true, consulta_lote_id: lote.final.consulta_lote_id, redirect_url: lote.pagina,
                busca_nacional_lote_ids: [processos.final.consulta_lote_id] });
        }
        if (pathname === lote.pagina + "/status") return json(sim.status);
        if (pathname === base + "/consultas/lote/" + lote.final.consulta_lote_id) return json(sim.detalhe);
        if (pathname === processos.pagina + "/status") return json(processos.final);
        if (pathname === base + "/consultas/lote/" + processos.final.consulta_lote_id) return json(processos.resultado);
        if (pathname === "/app/consulta/nova/fontes/preco-cartorio" && searchParams.get("fonte") === "registradores_matricula") {
            const uf = searchParams.get("uf");
            if (searchParams.get("cartorio") === (uf === "SP" ? "2" : "1")) return json(d.onr[uf].preco);
        }
        erros.push(req.method() + " " + pathname);
        return route.abort();
    });
    const g = page.locator("dialog.gaveta[open]");
    const linha = k => g.locator('.op[data-familia="' + k + '"]');
    const atalho = nome => g.locator(".atalhosCompletar button", { hasText: nome });
    const enviar = g.locator("#sendOrder");
    const marcadas = async (...esperadas) => {
        assert.deepEqual(await g.locator('.op[aria-pressed="true"]').evaluateAll(bs => bs.map(b => b.dataset.familia)), esperadas);
    };
    const pressionado = async nome => {
        assert.deepEqual(await g.locator('.atalhosCompletar [aria-pressed="true"]').allInnerTexts(), nome ? [nome] : []);
    };
    const editar = () => g.locator("#editarPedido").click();
    // Com o motivo já escolhido, Continuar cota a seleção nova em Justificar.
    const cotado = async (cotacao, rotulo) => {
        if (await enviar.innerText() === "Continuar") await enviar.click();
        await g.locator("#sendOrder:enabled").waitFor();
        assert.deepEqual(erros, []);
        assert.equal(chaves(cotacoes.at(-1).fontes), chaves(fontesDe(cotacao)));
        assert.equal(cotacoes.at(-1).finalidade_sensivel, "Cobrança de Dívida");
        assert.match(await enviar.innerText(), rotulo);
    };
    const tema = () => page.evaluate(() => document.body.classList.contains("dark") ? "escuro" : "claro");
    // Cada tela nos dois temas: sem estouro, sem separadores e dentro da tela.
    const capturar = async nome => {
        for (let i = 0; i < 2; i++) {
            await page.mouse.move(width / 2, 4);
            await page.evaluate(() => document.fonts.ready);
            assert.deepEqual(await separadoresVisiveis(page, nome), []);
            const dentro = await page.evaluate(() => {
                const gaveta = document.querySelector("dialog.gaveta[open]");
                const caixas = gaveta ? [gaveta, ...gaveta.querySelectorAll(".corpo, .pe, .op, .op b, .op .apoio, .atalhosCompletar button, .linhaSequencia, .palco, .proximoPasso")]
                    : [...document.querySelectorAll("#pfV4 .vHero, #pfCompletar, #pfV4 .pfName")];
                const largo = caixas.filter(e => e.scrollWidth > e.clientWidth + 1).map(e => e.className || e.id);
                // Título, fontes e preço de cada linha numa linha só.
                // O selo de consumo tem 32 px e não quebra: ele vale como uma linha.
                const linhas = [...(gaveta?.querySelectorAll(".op[data-familia] :is(b, .apoio, .pr:not(:has(.seloConsumo)), .seloConsumo)") || [])]
                    .filter(e => e.getBoundingClientRect().height > Math.max(34, parseFloat(getComputedStyle(e).fontSize) * 2))
                    .map(e => e.textContent);
                largo.push(...linhas);
                return { largo, pagina: document.documentElement.scrollWidth <= innerWidth,
                    baixo: !gaveta || gaveta.getBoundingClientRect().bottom <= innerHeight + 1 };
            });

            if (process.env.ESTUDIO_CAPTURAS) await page.screenshot({
                path: `${process.env.ESTUDIO_CAPTURAS}/${nome}-${width}x${height}-${await tema()}.png`, animations: "disabled",
            });
            assert.deepEqual(dentro, { largo: [], pagina: true, baixo: true }, nome);
            await page.evaluate(() => document.getElementById("theme").click());
        }
    };
    try {
        await page.goto("http://localhost" + base + "#perfil/" + pf.id);
        await page.locator(".pfOffers[data-loaded]").waitFor({ state: "attached" });
        if (parte === "linhas") {
            await conferirFontes(page, sim);
            assert.deepEqual(erros, []);
            return console.log("Linhas das consultas OK");
        }
        const botao = page.locator("#pfCompletar");
        assert.match(await botao.innerText(), /^Completar Ficha\s+3 na Cota$/);
        assert.equal(await botao.locator("svg").count(), 1);
        assert.equal(await page.locator("#pfV4 .odBotao.principal:not(.offerPrice):visible").count(), 1);
        const barra = page.locator(".pfActions");
        assert.equal(await barra.evaluate(e => getComputedStyle(e).position === "fixed"), width === 390);
        assert.equal(await botao.evaluate(e => e.offsetHeight), width === 390 ? 48 : 44);
        assert.equal(await page.locator(".pfFilters [data-mode=all] span").textContent(),
            await page.locator(".pfMeter progress").getAttribute("max"));
        await page.locator(".pfFilters [data-mode=new]").click();
        assert.equal(await page.locator(".pfSection .pfRow[data-completed]:not([hidden])").count(), 0);
        await page.locator(".pfFilters [data-mode=all]").click();
        if (width === 390) {
            await page.locator(".odAcoes summary").click();
            await page.locator(".odAcoesLista [id=pfSummaryConsult]").waitFor();
            await capturar("01-mais-acoes");
            await page.keyboard.press("Escape");
        }
        await capturar("01-ficha");

        await page.locator('[data-completar="dividas"]').evaluate(b => b.scrollIntoView({ block: "center" }));
        await capturar("01-categorias");
        await conferirLinhas(page);
        // Completar por categoria: só o que falta, cartório e CND sem região desmarcados.
        const catalogo = new Set(d.catalogosPacote.plano.map(f => f.chave));
        const categorias = page.locator("#pfV4 .pfCategoria:visible");
        const titulos = await categorias.evaluateAll(bs => bs.map(b => b.dataset.completar));
        assert.ok(titulos.includes("dividas"), titulos.join());
        const abrirCategoria = async (chave, titulo) => {
            await page.locator('[data-completar="' + chave + '"]').click();
            await g.locator("#direct").waitFor();
            assert.equal(await g.locator(".gt h2").innerText(), "Completar " + titulo);
            return g.locator(".op[data-fonte]").evaluateAll(bs => bs.map(b => [b.dataset.fonte, b.ariaPressed === "true"]));
        };
        const fecharCategoria = async () => {
            await g.locator('[data-a="close"]').click();
            await g.waitFor({ state: "detached" });
        };
        const marcar = (...lista) => lista.filter(([chave]) => catalogo.has(chave));
        // A Quod de 21/12 é recente e não volta.
        if (titulos.includes("localizar")) {
            assert.deepEqual(await abrirCategoria("localizar", "Contatos"), marcar(["investigativa_cpf", true]));
            await fecharCategoria();
        }
        assert.deepEqual(await abrirCategoria("bens", "Bens"),
            marcar(["sigef_parcelas", true], ["inpi_marcas_titular", true], [imoveis, false]));
        await fecharCategoria();
        const dividas = marcar(["pgfn_devedores", true], ["cadin_nacional", true], ["protestos", true]);
        assert.deepEqual(await abrirCategoria("dividas", "Dívidas e Protestos"), dividas);
        assert.equal(cotacoes.length, 0);
        await capturar("01-categoria");
        sim.categoria = true;
        await justificar(g);
        await page.waitForTimeout(100);
        for (let i = 0; i < 100 && !cotacoes.length; i++) await page.waitForTimeout(50);
        assert.equal(chaves(cotacoes.at(-1).fontes), chaves(dividas.map(([chave]) => chave)));
        await fecharCategoria();
        assert.equal(pedidos.length, 0);
        cotacoes.length = 0;
        sim.categoria = false;

        await botao.click();
        await g.locator(".atalhosCompletar").waitFor();
        await g.locator("#direct").waitFor();
        assert.equal(await g.locator(".gt h2").innerText(), "Completar Ficha");
        assert.match(await g.locator(".gt").innerText(), /Para Marina Teles Andrade/);
        assert.deepEqual(await g.locator(".op").evaluateAll(bs => bs.map(b => b.dataset.familia)),
            ["localizar", "vinculos", "processos", "dividas", "credito", "imoveisSP", "imoveisPR"]);
        // A Quod de 21/12 fica desmarcada e pode ser atualizada. O cartório começa desmarcado.
        await marcadas("vinculos", "processos", "dividas", "credito");
        await pressionado("Tudo que Falta");
        assert.equal(await linha("localizar").locator(".apoio").innerText(), width === 390 ? "Consultado em 21/12" : "Consultado em 21/12/2026");
        assert.ok(await linha("localizar").isEnabled());
        // No celular, o subtítulo curto: as duas primeiras fontes, sem quebrar a linha.
        assert.equal(await linha("dividas").locator(".apoio").innerText(), width === 390 ? "Protestos e PGFN" : "Protestos, PGFN e PGE-SP");
        assert.equal(await g.locator("#direct > h3").first().innerText(), "Já Marcado");
        assert.match(await g.locator(".noCartorio").innerText(), /No Cartório\s+O valor inclui o que o cartório cobra\. Chega em minutos\./);
        assert.equal(await linha("imoveisSP").locator("b").innerText(), "Imóveis em SP");
        assert.equal(await linha("imoveisSP").locator(".apoio").innerText(), width === 390 ? "Cartório de Campinas" : "Pelo endereço de Campinas");
        assert.equal(await linha("imoveisPR").locator(".apoio").innerText(), width === 390 ? "Cartório de Curitiba" : "Pelo endereço de Curitiba");
        // O motivo vem antes do preço. Sem ele não há cotação.
        assert.equal(await enviar.innerText(), "Continuar");
        await enviar.click();
        assert.equal(await enviar.innerText(), "Escolha o Motivo");
        assert.ok(await enviar.isDisabled());
        assert.equal(cotacoes.length, 0);
        assert.equal(await g.locator("#resumoPedido b").innerText(), "6 Fontes");
        await justificar(g);
        await cotado(completar, /^Consultar 6 Fontes, R\$\s3,90$/);
        // A barra fina da cota da escolha, com as usadas depois deste pedido (24/12/2026).
        assert.match(await g.locator(".precoConsumoTopo").innerText(), /^Consultas Depois Desta\n\d+ de 25 Usadas$/);
        await capturar("02-justificar");
        await editar();
        assert.match(await linha("processos").locator(".pr").innerText(), /R\$\s3,90/);
        assert.match(await linha("dividas").locator(".pr").innerText(), /^Na Cota\n\d+\/25\nno Mês$/);
        assert.equal(await linha("dividas").locator(".pr[data-cota]").count(), 1);
        assert.match(await linha("imoveisSP").locator(".pr").innerText(), /^A Partir de R\$\s11,62$/);
        await linha("imoveisPR").scrollIntoViewIfNeeded();
        await capturar("02-cartorio-a-partir-de");
        await g.locator(".corpo").evaluate(c => { c.scrollTop = 0; });
        await capturar("02-aberta");

        await atalho("Só na Cota").click();
        await marcadas("vinculos", "dividas", "credito");
        await pressionado("Só na Cota");
        await cotado(completarCota, /^Consultar 5 Fontes pela Cota$/);
        await editar();
        await capturar("03-so-na-cota");

        await atalho("Nenhum").click();
        await marcadas();
        await pressionado("Nenhum");
        assert.equal(await enviar.innerText(), "Marque o que Consultar");
        assert.ok(await enviar.isDisabled());

        // Marcar a pessoa recente à mão não aciona nenhum atalho.
        // Os dois cliques saem juntos: entre eles a cotação de 300 ms não chega a sair.
        assert.deepEqual(await g.evaluate(el => {
            const localizar = el.querySelector('.op[data-familia="localizar"]');
            localizar.click();
            const atalhos = [...el.querySelectorAll('.atalhosCompletar [aria-pressed="true"]')].map(b => b.textContent);
            localizar.click();
            return atalhos;
        }), []);
        await atalho("Tudo que Falta").click();
        await marcadas("vinculos", "processos", "dividas", "credito");
        await pressionado("Tudo que Falta");
        await cotado(completar, /^Consultar 6 Fontes, R\$\s3,90$/);
        await editar();

        // Uma UF de cartório por pedido. A UF escolhida vale para o pedido inteiro.
        await linha("imoveisSP").click();
        await cotado(completarCartorio, /^Consultar 7 Fontes, R\$\s15,52$/);
        assert.equal(cotacoes.at(-1).dados_pf[0].uf, "SP");
        assert.equal((await linha("imoveisSP").locator(".pr").textContent()).replace(/\s/g, ""), "R$11,62");
        await editar();
        assert.ok(await g.locator('label[for="alvo-0-uf"]').isHidden());
        // A outra UF continua com o próprio preço. Ela troca o cartório, não soma.
        assert.match(await linha("imoveisPR").locator(".pr").innerText(), /^A Partir de R\$\s11,62$/);
        await linha("imoveisPR").scrollIntoViewIfNeeded();
        await capturar("04-cartorio-marcado");
        const parana = await g.evaluate(el => {
            const botao = k => el.querySelector('.op[data-familia="' + k + '"]');
            botao("imoveisPR").click();
            const estado = [botao("imoveisSP").ariaPressed, (botao("dividas").querySelector(".apoioLongo") || botao("dividas").querySelector(".apoio")).textContent];
            botao("imoveisSP").click();
            return estado;
        });
        assert.deepEqual(parana, ["false", "Protestos e PGFN"]);
        await marcadas("vinculos", "processos", "dividas", "credito", "imoveisSP");
        await pressionado("Tudo que Falta");
        await atalho("Tudo que Falta").click();
        await marcadas("vinculos", "processos", "dividas", "credito", "imoveisSP");
        assert.equal(await linha("dividas").locator(".apoio").innerText(), width === 390 ? "Protestos e PGFN" : "Protestos, PGFN e PGE-SP");
        await cotado(completarCartorio, /^Consultar 7 Fontes, R\$\s15,52$/);
        await capturar("04-com-cartorio");

        assert.equal(pedidos.length, 0);
        await enviar.evaluate(b => { b.click(); b.click(); });
        await g.locator('[aria-current="step"]', { hasText: "Consultando" }).waitFor();
        assert.equal(pedidos.length, 1);
        assert.deepEqual(pedidos[0], { ...cotacoes.at(-1), total_confirmado: completarCartorio.total_lote_reais });
        assert.equal(chaves(pedidos[0].fontes), chaves(fontesDe(completarCartorio)));
        assert.equal(pedidos[0].dados_pf[0].uf, "SP");
        await g.locator(".topoPacote h3", { hasText: "Completando a Ficha" }).waitFor();
        // Só o cartório falta: as outras quatro sobem prontas e Imóveis em SP fica no palco.
        const pronta = k => g.locator('.linhaSequencia.pronta[data-grupo="' + k + '"]');
        await pronta("dividas").locator(".seloPacote", { hasText: /R\$/ }).waitFor();
        assert.deepEqual(await g.locator(".linhaSequencia.pronta").evaluateAll(ls => ls.map(l => l.dataset.grupo)),
            ["vinculos", "processos", "dividas", "credito"]);
        const palco = g.locator('.palco[data-grupo="bens"]');
        assert.equal(await palco.locator(".palcoTopo h3").innerText(), "Imóveis em SP");
        await palco.locator('.passo[data-tela="processando:bens"]').waitFor();
        assert.equal(await g.locator(".linhaSequencia.fila").count(), 0);
        assert.equal(await g.locator(".pe .proximoPasso").count(), 0);
        await capturar("05-consultando");

        // O cartório responde por último. O Próximo Passo pede as matrículas encontradas.
        sim.detalhe = lote.resultado;
        sim.status = lote.final;
        await g.locator(".resumoPacote").waitFor();
        assert.equal(await g.locator(".resumoPacote .topoPacote h3").innerText(), "Resumo da Ficha");
        const cartao = g.locator(".pe .proximoPasso");
        await cartao.waitFor();
        assert.equal(await cartao.locator("b").innerText(), "Pedir as 2 Matrículas");
        const valor = d.onr.SP.preco.preco.total + d.onr.PR.preco.preco.total;
        await cartao.locator("button", { hasText: /R\$/ }).waitFor();
        assert.equal((await cartao.locator("button").innerText()).replace(/\s/g, ""),
            "Pediras2," + valor.toLocaleString("pt-BR", { style: "currency", currency: "BRL" }).replace(/\s/g, ""));
        await capturar("06-proximo-passo");
        assert.equal(pedidos.length, 1);

        // Com o motivo do caso, a gaveta cota sem pedir o motivo. Trocar volta aos atalhos.
        // Ao fechar, a ficha relê o perfil. A troca de caso espera essa leitura.
        const releitura = page.waitForResponse(r => r.url().endsWith(base + "/perfil/" + pf.id));
        await g.locator('[data-a="close"]').click();
        await g.waitFor({ state: "detached" });
        await releitura;
        sim.caso = 7;
        await page.evaluate(caso => history.replaceState({ caso }, ""), sim.caso);
        await page.reload();
        await page.locator(".pfOffers[data-loaded]").waitFor({ state: "attached" });
        await page.click("#pfCompletar");
        await cotado(completar, /^Consultar 6 Fontes, R\$\s3,90$/);
        assert.equal(await g.locator("#motivoCaso b").innerText(), "Cobrança de Dívida");
        assert.ok(await g.locator("#justificar").isHidden());
        assert.equal(await g.locator(".etapas li").count(), 3);
        await g.locator("#trocarMotivo").click();
        assert.equal(await g.locator(".etapas li").count(), 4);
        assert.equal(await enviar.innerText(), "Escolha o Motivo");
        assert.ok(await enviar.isDisabled());
        await justificar(g, "Outro");
        assert.equal(await enviar.innerText(), "Escreva o Motivo");
        // Desistir da troca devolve o motivo do caso e a barra de três etapas.
        await g.locator('[data-a="back"]').click();
        assert.ok(await g.locator("#motivoCaso").isVisible());
        assert.equal(await g.locator(".etapas li").count(), 3);
        await g.locator('[data-a="close"]').click();
        assert.equal(pedidos.length, 1);
        assert.deepEqual(erros, []);
        console.log("Completar Ficha: atalhos, cartório, envio único e Próximo Passo", width, "OK");
    } catch (e) {
        console.error(erros, await g.count() ? await g.innerText() : await page.title(), cotacoes.at(-1));
        throw e;
    } finally {
        await page.close();
    }
}

// As linhas de categoria: colunas alinhadas, mesma altura, nada encosta e a faixa acende inteira.
async function conferirLinhas(page) {
    const tela = page.viewportSize();
    for (const width of [1440, 768, 390, 360]) {
        await page.setViewportSize({ width, height: tela.height });
        const linhas = await page.locator("#pfV4 .pfCategorias .odCat:not([hidden]) .odCatCab").evaluateAll(lista => lista.map(cab => {
            const caixa = el => { const r = el?.getBoundingClientRect(); return r?.width ? { x: r.left, y: r.top, r: r.right, b: r.bottom, meio: r.left + r.width / 2 } : null; };
            const visivel = el => el && getComputedStyle(el).visibility !== "hidden" ? el : null;
            const selo = cab.querySelector(".odSelo"), texto = selo?.querySelector("span");
            const contagem = cab.querySelector(".pfSectionCount");
            return { nome: cab.querySelector(".odCatNome").textContent, altura: cab.getBoundingClientRect().height, cab: caixa(cab), selo: caixa(selo),
                botao: caixa(visivel(cab.querySelector(".pfCategoria"))), seta: caixa(cab.querySelector(".odCatAbre > svg")), titulo: caixa(cab.querySelector(".odCatNome")),
                contagem: caixa(contagem), cortou: !!texto && texto.scrollWidth > texto.clientWidth + 1 };
        }));
        const erro = width + " " + JSON.stringify(linhas);
        const junto = (a, b) => a && b && a.x < b.r - 0.5 && b.x < a.r - 0.5 && a.y < b.b - 0.5 && b.y < a.b - 0.5;
        const iguais = valores => valores.every(v => Math.abs(v - valores[0]) <= 1);
        assert.ok(iguais(linhas.map(l => l.altura)) && Math.abs(linhas[0].altura - (width <= 760 ? 76 : 68)) <= 1, erro);
        assert.ok(linhas.some(l => l.botao) && linhas.some(l => l.selo), erro);
        const x = width <= 760 ? "x" : "meio";
        assert.ok(iguais(linhas.filter(l => l.selo).map(l => l.selo[x])), "selos " + erro);
        assert.ok(iguais(linhas.filter(l => l.botao).map(l => l.botao.meio)), "botões " + erro);
        for (const l of linhas) {
            assert.ok(!l.cortou, "selo cortado " + erro);
            const pecas = [l.titulo, l.contagem, l.selo, l.botao, l.seta];
            pecas.forEach((a, i) => pecas.slice(i + 1).forEach(b => assert.ok(!junto(a, b), "sobreposição em " + l.nome + " " + erro)));
            if (l.selo && l.botao) assert.ok(l.botao.x - l.selo.r >= 4, "encostou " + l.nome + " " + erro);
        }
    }
    await page.setViewportSize(tela);
    const cab = page.locator('#pfV4 .odCatCab:has([data-completar="dividas"])');
    const fundo = async () => { await page.waitForTimeout(250); return cab.evaluate(el => getComputedStyle(el).backgroundColor); };
    await page.mouse.move(0, 0);
    const parado = await fundo();
    await cab.locator(".odCatNome").hover();
    const noNome = await fundo();
    await cab.locator(".pfCategoria").hover();
    assert.notEqual(noNome, parado);
    assert.equal(await fundo(), noNome);
    await page.mouse.move(0, 0);
}

// As linhas das consultas: nome sem o tribunal, resultado no centro, a própria cota ao lado do botão e o resto recolhido.
async function conferirFontes(page, sim) {
    const lido = (chave, origem, label, estado, dia) => ({ chave, origem, estado: "Consultado", consultado_em: dia + "/12/2026 10:00 (Brasília)",
        detalhes_url: "/app/consulta/lote/31?fonte=" + chave, indicador: { estado, label, hex: "#64748b" } });
    const diaria = usado => ({ usado, limite: 175, diaria: true, valor: 0.5, rotulo: "Na Cota" });
    const fonte = (chave, nome, extra) => ({ chave, nome, grupo: "Certidões", categoria: "certidoes", esfera: "Estadual", estado: "disponivel", ...extra });
    sim.caso = null;
    sim.historico = [
        lido("cnd_federal", "CND Federal", "Indeterminada", "atencao", "16"), lido("cndt", "CNDT", "Regular", "regular", "15"),
        lido("certidao_tjrs_execucao_patrimonial", "Certidão de Execuções Patrimoniais (TJRS)", "Regular", "regular", "14"),
        lido("certidao_tjba_falencia", "Certidão de Recuperação Judicial, Falência e Concordata (TJBA)", "Positiva com Efeitos de Negativa", "documento", "13"),
        lido("certidao_stj", "Certidão STJ", "Nada Consta", "nao_encontrado", "12"), lido("certidao_tjsc", "Certidão TJSC", "Sem resposta", "", "11"),
        lido("certidao_tjto_geral_1g", "Certidão Geral: 1º grau, eproc (TJTO)", "Irregular", "irregular", "10"),
    ];
    sim.catalogo = [
        fonte("cndt", "CNDT", { cota: diaria(12), preco_label: "Na Cota" }),
        fonte("certidao_tjrs_execucao_patrimonial", "Execuções Patrimoniais", { valor: 2.9, preco_label: "R$ 2,90" }),
        fonte("certidao_tjba_falencia", "Falência", { cota: { usado: 42, limite: 50, valor: 0.5, rotulo: "Na Cota" }, preco_label: "Na Cota" }),
        fonte("certidao_stj", "STJ", { cota: { ...diaria(175), cheia: true }, preco_label: "Cota do Dia Acabou" }),
        fonte("mte_certidao_debitos", "Débitos", { valor: 29.9, preco_label: "A partir de R$ 29,90" }),
        fonte("cnd_municipal", "CND Municipal", { cota: diaria(12), preco_label: "Na Cota" }),
        fonte("cnd_estadual", "CND Estadual", { estado: "restrita", pedir_acesso_url: "/pedir-acesso" }),
    ];
    const tela = page.viewportSize();
    await page.evaluate(() => history.replaceState({}, ""));
    await page.reload();
    await page.locator(".pfOffers[data-loaded]").waitFor({ state: "attached" });
    const secao = page.locator(".pfSection[data-categoria=certidoes]");
    const linha = chave => secao.locator(`[data-linha=${chave}]`).first();
    const texto = async chave => (await linha(chave).locator(".pfLinhaTexto").innerText()).split("\n").map(t => t.trim()).filter(Boolean);
    assert.deepEqual(await texto("certidao_tjrs_execucao_patrimonial"), ["Execuções Patrimoniais", "TJRS, consultada em 14/12/2026"]);
    assert.deepEqual(await texto("cndt"), ["CNDT", "Consultada em 15/12/2026"]);
    assert.deepEqual(await texto("certidao_stj"), ["Certidão STJ", "Consultada em 12/12/2026"]);
    assert.deepEqual(await secao.locator(".pfTitulos span").allTextContents(), ["Consulta", "Resultado", "Custo de Consultar"]);
    assert.match(await linha("cnd_federal").locator(".pfAvailability").innerText(), /^Fonte em Pausa$/);
    assert.equal(await linha("cnd_federal").locator("button").count(), 0);
    assert.equal(await linha("cndt").locator("button").innerText(), "Atualizar");
    assert.equal(await linha("mte_certidao_debitos").locator("button").innerText(), "Consultar");
    assert.equal(await linha("mte_certidao_debitos").locator("a").count(), 0);
    assert.match(await linha("cnd_estadual").locator(".pfAvailability").innerText(), /^Restrita\s+Pedir Acesso$/);
    assert.equal(await linha("cnd_estadual").locator("a").getAttribute("href"), "/pedir-acesso");
    assert.equal(await linha("cndt").locator(".seloConsumo").innerText().then(t => t.replace(/\s+/g, " ")), "Na Cota 12/175 Hoje");
    assert.ok(await linha("certidao_tjba_falencia").locator(".seloFim").isVisible());
    assert.match(await linha("certidao_stj").locator(".seloPago").innerText(), /R\$\s0,50/);
    assert.equal(await linha("certidao_tjba_falencia").locator(".odSelo").innerText(), "Efeito de Negativa");
    assert.equal(await linha("certidao_tjba_falencia").locator(".odSelo").getAttribute("title"), "Positiva com Efeitos de Negativa");
    // As três mais recentes ficam à vista; as outras abrem e fecham no fim.
    const anteriores = secao.locator(".pfAnteriores"), antiga = linha("certidao_tjsc");
    assert.match(await anteriores.innerText(), /Ver Consultas Anteriores\s*2/);
    assert.ok(await antiga.isHidden());
    await anteriores.click();
    assert.ok(await antiga.isVisible());
    assert.match(await anteriores.innerText(), /Mostrar Menos/);
    // A busca acha pelo nome inteiro e pelo tribunal, inclusive o que estava recolhido.
    await anteriores.click();
    await page.fill("#pfFind", "certidão geral");
    assert.ok(await linha("certidao_tjto_geral_1g").isVisible());
    await page.fill("#pfFind", "");
    assert.ok(await linha("certidao_tjto_geral_1g").isHidden());
    await anteriores.click();
    for (const width of [1440, 1024, 768, 390, 360, 320]) {
        await page.setViewportSize({ width, height: tela.height });
        for (const tema of ["claro", "escuro"]) {
            const medidas = await secao.locator(".pfLinha:visible").evaluateAll(lista => lista.map(el => {
                const caixa = e => { const r = e?.getBoundingClientRect(); return r?.width ? { x: r.left, y: r.top, r: r.right, b: r.bottom, meio: r.left + r.width / 2 } : null; };
                const q = s => el.querySelector(s);
                const corta = ["b", "small", ".odSelo > span", ".seloConsumo", "button", ".odChip", ".odBotao", ".pfAvailability"].filter(s => [...el.querySelectorAll(s)].some(e => e.scrollWidth > e.clientWidth + 1 || e.scrollHeight > e.clientHeight + 1));
                return { nome: q("b").textContent, altura: el.offsetHeight, linha: caixa(el), logo: caixa(q(".odLogo, .symbol")), titulo: caixa(q("b")), data: caixa(q("small")),
                    selo: caixa(q(".odSelo")), custo: caixa(q(".seloPar, .seloConsumo, .pfCusto, .odChip")), botao: caixa(q(".odBotao")), seta: caixa(el.querySelector(":scope > svg")), corta };
            }));
            const erro = width + " " + tema + " " + JSON.stringify(medidas);
            const iguais = valores => valores.every(v => Math.abs(v - valores[0]) <= 1);
            const junto = (a, b) => a && b && a.x < b.r - .5 && b.x < a.r - .5 && a.y < b.b - .5 && b.y < a.b - .5;
            assert.ok(medidas.length >= 9 && medidas.every(m => m.altura === (width >= 1000 ? 72 : width >= 700 ? 142 : 184)), erro);
            if (width !== 768) assert.ok(iguais(medidas.map(m => m.selo.meio)), "selos " + erro);
            assert.ok(iguais(medidas.filter(m => m.botao).map(m => m.botao.meio)), "botões " + erro);
            for (const m of medidas) {
                assert.deepEqual(m.corta, [], m.nome + " " + erro);
                const pecas = [m.logo, m.titulo, m.data, m.selo, m.custo, m.botao, m.seta].filter(Boolean);
                pecas.forEach((a, i) => pecas.slice(i + 1).forEach(b => assert.ok(!junto(a, b), "sobreposição em " + m.nome + " " + erro)));
                assert.ok(pecas.every(a => a.x >= m.linha.x && a.r <= m.linha.r && a.y >= m.linha.y && a.b <= m.linha.b), "fora da linha " + m.nome + " " + erro);
            }
            assert.ok(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth), erro);
            if (process.env.ESTUDIO_CAPTURAS) await secao.screenshot({ path: `${process.env.ESTUDIO_CAPTURAS}/08-linhas-${width}-${tema}.png`, animations: "disabled" });
            await page.evaluate(() => document.getElementById("theme").click());
        }
    }
    assert.deepEqual(await texto("certidao_tjrs_execucao_patrimonial"), ["Execuções Patrimoniais", "TJRS, 14/12/2026"]);
    await page.setViewportSize(tela);
    // A linha inteira reage e abre o resultado; o botão abre a consulta.
    const alvo = linha("cndt"), fundo = async () => { await page.waitForTimeout(250); return alvo.evaluate(el => getComputedStyle(el).backgroundColor); };
    await page.mouse.move(0, 0);
    const parado = await fundo();
    await alvo.hover({ position: { x: 300, y: 12 } });
    assert.notEqual(await fundo(), parado);
    assert.equal(await alvo.evaluate(el => { const r = el.getBoundingClientRect(); return document.elementFromPoint(r.left + 300, r.top + 12).className; }), "pfResult");
    await alvo.locator("button").click();
    const g = page.locator("dialog.gaveta[open]");
    await g.waitFor();
    await g.locator('[data-a="close"]').click();
    await g.waitFor({ state: "detached" });
}

try {
    const parte = process.env.ESTUDIO_PARTE;
    if (parte !== "linhas") for (const width of larguras([1440, 390])) await cenario(width);
    if (parte !== "completar") await cenario(1440, "linhas");
} finally {
    await browser.close();
}
