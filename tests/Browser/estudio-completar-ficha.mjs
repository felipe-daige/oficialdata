import { larguras } from "./cenarios.mjs";
import assert from "node:assert/strict";
import { readFileSync } from "node:fs";
import { chromium } from "./Admin/playwright.mjs";
import { conferirTamanhoFixo, componentes, separadoresVisiveis, justificar, abrirCategoriaFicha, abrirFaltasFicha, irParaFicha } from "./estudio-componentes.mjs";
import { amostras, porPessoa } from "./estudio-amostras.mjs";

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
            if (sim.certidoes) ficha.dados.leitura.certidoes = sim.certidoes;
            return json(ficha);
        }
        if (pathname === base + "/perfil/" + pf.id && req.method() === "POST") {
            if (body.somente_locais) return json(d.comEndereco);
            const raiz = { id: "alvo", rotulo: pf.nome, documento: pf.documento, tipo_pessoa: "PF", estado: "raiz", nivel: 0 };
            if ((body.caso ?? null) !== sim.caso) erros.push("Caso incorreto na leitura do perfil");
            return json({ rede: { raiz: raiz.id, nos: [raiz], arestas: [] }, pessoas: { alvo: pf.id }, estado: {}, revisao: 0,
                caso: sim.caso, finalidade_lgpd: sim.caso ? "Cobrança de Dívida" : null });
        }
        // A primeira abertura guarda a visita, e só ela grava sozinha.
        if (pathname === base + "/perfil/" + pf.id && req.method() === "PUT" && chaves(Object.keys(body)) === "visita") return json({});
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
        const daPessoa = porPessoa(pathname, lote);
        if (daPessoa) return json(daPessoa);
        if (pathname === base + "/consultas/lote/" + lote.final.consulta_lote_id) return json(sim.detalhe);
        if (pathname === processos.pagina + "/status") return json(processos.final);
        if (pathname === base + "/consultas/lote/" + processos.final.consulta_lote_id) return json(processos.resultado);
        if (pathname === "/app/consulta/nova/fontes/preco-cartorio" && searchParams.get("fonte") === "registradores_matricula") {
            const uf = searchParams.get("uf");
            if (searchParams.get("cartorio") === (uf === "SP" ? "2" : "1")) return json(d.onr[uf].preco);
        }
        // O básico da ficha tem teste próprio: estudio-ficha-identidade.mjs.
        if (/\/alvos\/\d+\/identidade$/.test(pathname)) return json({ falta: [] });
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
        if (parte === "assunto") {
            await conferirAssunto(page, sim, cotacoes, width, capturar);
            assert.deepEqual(erros, []);
            return console.log("Categoria inteira", width, "OK");
        }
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
        // O botão não muda de tamanho: nem com o preço, nem com o que se marca.
        const tamanho = () => botao.evaluate(e => [e.offsetWidth, e.offsetHeight]);
        const inicial = await tamanho();
        assert.equal(inicial[1], width === 390 ? 50 : 46);
        if (width === 1440) assert.equal(inicial[0], 236);
        const conta = page.locator("#pfConta"), medidor = conta.locator("progress");
        assert.ok(await conta.isVisible());
        assert.match(await conta.locator("b").textContent(), new RegExp(`^${await medidor.getAttribute("value")} de ${await medidor.getAttribute("max")} Consultas? Feitas?$`));
        await capturar("01-ficha");
        await conferirLinhas(page, tamanho, inicial);
        await abrirFaltasFicha(page);
        assert.equal(await page.locator(".pfFalta .pfRow[data-completed]:visible").count(), 0);
        assert.equal(await page.locator("#pfFaltas, .pfFalta details").count(), 0);
        assert.equal(await page.getByRole("button", { name: "Completar Tudo", exact: true, includeHidden: true }).count(), 0);
        await capturar("01-categorias");
        // Completar por categoria: a categoria inteira à vista, só o essencial que falta marcado. Cartório e CND sem região desmarcados.
        const catalogo = new Set(d.catalogosPacote.plano.map(f => f.chave));
        const titulos = await page.locator("#pfV4 [data-fq-falta]").evaluateAll(bs => bs.map(b => b.dataset.fqFalta));
        assert.ok(titulos.includes("dividas"), titulos.join());
        const abrirCategoria = async (chave, titulo) => {
            await irParaFicha(page, chave);
            await page.locator(`.pfSection[data-categoria="${chave}"] [data-fq-falta]`).click();
            await g.locator("#direct").waitFor();
            assert.equal(await g.locator(".gt h2").innerText(), "Completar " + titulo);
            return g.locator(".op[data-fonte]").evaluateAll(bs => bs.map(b => [b.dataset.fonte, b.ariaPressed === "true"]));
        };
        const fecharCategoria = async () => {
            await g.locator('[data-a="close"]').click();
            await g.waitFor({ state: "detached" });
        };
        const marcar = (...lista) => lista.filter(([chave]) => catalogo.has(chave));
        const conferirCategoria = (linhas, chave, essenciais) => {
            assert.deepEqual(linhas.filter(([, ligada]) => ligada), essenciais.filter(([, ligada]) => ligada), chave);
            const daqui = new Set(linhas.map(([fonte]) => fonte));
            for (const [fonte] of essenciais) assert.ok(daqui.has(fonte), chave + " sem " + fonte);
        };
        // A Quod de 21/12 é recente: fica à vista, desmarcada, com Já Tem.
        if (titulos.includes("localizar")) {
            conferirCategoria(await abrirCategoria("localizar", "Contatos"), "localizar", marcar(["investigativa_cpf", true], ["cadastro_quod", false]));
            if (catalogo.has("cadastro_quod")) assert.equal(await g.locator('.op[data-fonte="cadastro_quod"] .creditoJaTem').count(), 1);
            await fecharCategoria();
        }
        conferirCategoria(await abrirCategoria("bens", "Bens"), "bens",
            marcar(["sigef_parcelas", true], ["inpi_marcas_titular", true], [imoveis, false]));
        await fecharCategoria();
        const dividas = marcar(["pgfn_devedores", true], ["cadin_nacional", true], ["protestos", true]);
        conferirCategoria(await abrirCategoria("dividas", "Dívidas e Protestos"), "dividas", dividas);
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
        await abrirFaltasFicha(page);

        // Em Falta Consultar o botão azul leva as marcadas: sem nenhuma, espera. Nos assuntos, completa a ficha toda.
        assert.ok(await botao.isDisabled());
        assert.deepEqual(await tamanho(), inicial);
        await irParaFicha(page, "bens");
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
        // O carimbo do motivo fica à vista, mesmo com o rodapé crescido pelo valor.
        await page.waitForFunction(() => {
            const fim = el => document.querySelector("dialog.gaveta[open] " + el).getBoundingClientRect().bottom;
            return fim(".odCarimbo") <= fim(".corpo") + 1;
        });
        await capturar("02-justificar");
        await editar();
        assert.match(await linha("processos").locator(".pr").innerText(), /R\$\s3,90/);
        assert.match(await linha("dividas").locator(".pr").innerText(), width <= 760 ? /^Na Cota\n\d+\/25$/ : /^Na Cota\n\d+\/25\nno Mês$/);
        assert.equal(await linha("dividas").locator(".pr[data-cota]").count(), 1);
        assert.match(await linha("imoveisSP").locator(".pr").innerText(), /^A Partir de R\$\s11,62$/);
        await linha("imoveisPR").scrollIntoViewIfNeeded();
        await capturar("02-cartorio-a-partir-de");
        await g.locator(".corpo").evaluate(c => { c.scrollTop = 0; });
        assert.equal(await g.locator(".recomenda").count(), 0, "Sem o motivo do caso, nada é recomendado");
        await capturar("02-aberta");

        await atalho("Só na Cota").click();
        await marcadas("vinculos", "dividas", "credito");
        await pressionado("Só na Cota");
        await cotado(completarCota, /^Consultar 5 Fontes$/);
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
        assert.equal(await g.locator(".proximoPasso").count(), 0);
        await capturar("05-consultando");

        // O cartório responde por último. O Próximo Passo pede as matrículas encontradas.
        sim.detalhe = lote.resultado;
        sim.status = lote.final;
        await g.locator(".resumoPacote").waitFor();
        assert.equal(await g.locator(".resumoPacote .topoPacote h3").innerText(), "Resumo da Ficha");
        const cartao = g.locator(".proximoPasso");
        await cartao.waitFor();
        assert.equal(await cartao.locator("b").innerText(), "Pedir as 2 Matrículas");
        const valor = d.onr.SP.preco.preco.total + d.onr.PR.preco.preco.total;
        await cartao.locator(".odBotao", { hasText: /R\$/ }).waitFor();
        assert.equal((await cartao.locator(".odBotao").innerText()).replace(/\s/g, ""),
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
        // Em cobrança, só a primeira pesquisa de imóveis é recomendada, e continua desmarcada.
        const recomendada = g.locator(".op:has(.recomenda)");
        assert.equal(await recomendada.count(), 1);
        assert.match(await recomendada.innerText(), /^Imóveis em SP\s+Recomendada\s+Acha Bens para Cobrar/);
        assert.equal(await recomendada.getAttribute("aria-pressed"), "false");
        await recomendada.scrollIntoViewIfNeeded();
        await capturar("07-recomendada");
        await g.locator("#trocarMotivo").click();
        assert.ok(await g.locator(".recomenda").isHidden(), "Trocado o motivo, a recomendação sai");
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

// A linha de cada assunto tem a mesma altura e mantém ícone, nome, resposta e seta separados.
async function conferirLinhas(page, tamanho, inicial) {
    const tela = page.viewportSize();
    for (const width of [1440, 768, 390, 360]) {
        await page.setViewportSize({ width, height: tela.height });
        // Os nove assuntos e, embaixo, Histórico, Relatório e Avisar.
        const grupos = await page.locator("#pfMenu .pfAssuntos").evaluateAll(lista => lista.map(grupo => [...grupo.querySelectorAll(":scope > .pfAssunto")]
            .filter(el => el.checkVisibility()).map(cab => {
                const r = cab.getBoundingClientRect();
                const pecas = [...cab.children].map(el => el.getBoundingClientRect()).filter(box => box.width && box.height);
                return { altura: r.height, contem: pecas.every(p => p.left >= r.left - 1 && p.right <= r.right + 1),
                    separadas: pecas.every((p, i) => pecas.slice(i + 1).every(q => p.right <= q.left + 1 || q.right <= p.left + 1 || p.bottom <= q.top + 1 || q.bottom <= p.top + 1)) };
            })));
        assert.deepEqual(grupos.map(g => g.length), [9, 3]);
        for (const linhas of grupos) assert.ok(linhas.every(l => l.altura >= (width > 860 ? 40 : 44) && Math.abs(l.altura - linhas[0].altura) <= 2 && l.contem && l.separadas), width + " " + JSON.stringify(linhas));
    }
    await page.setViewportSize(tela);
    // O que falta no assunto fica à vista em um botão só. A escolha, com o círculo e a logo oficial, é na gaveta.
    await irParaFicha(page, "dividas");
    if (tela.width > 860) assert.equal(await page.locator('.pfMenu [aria-current="page"] b').innerText(), "Dívidas e Protestos");
    const falta = page.locator('.pfSection[data-categoria="dividas"] [data-fq-falta]');
    assert.match(await falta.innerText(), /^Falta Consultar \d+\s/);
    await falta.click();
    const gaveta = page.getByRole("dialog").filter({ hasText: "Completar Dívidas e Protestos" });
    const opcoes = gaveta.locator("#options > .op");
    await opcoes.first().waitFor();
    // O número do botão é o das linhas que ainda não têm resultado.
    assert.equal(await opcoes.filter({ hasNot: page.locator(".creditoJaTem") }).count(), Number((await falta.innerText()).match(/\d+/)[0]));
    assert.equal(await gaveta.locator(".op[data-fonte] > .marca:visible > *").count(), await opcoes.count());
    if (process.env.ESTUDIO_CAPTURAS) await page.screenshot({ path: `${process.env.ESTUDIO_CAPTURAS}/gaveta-falta-${tela.width}.png` });
    await gaveta.locator('[data-a="close"]').click();
    await gaveta.waitFor({ state: "hidden" });
    assert.deepEqual(await tamanho(), inicial);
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
    // O servidor resume as mesmas certidões para o quadro e para a busca.
    sim.certidoes = sim.historico.map((h, i) => ({ id: i + 1, chave: h.chave, titulo: h.origem, orgao: h.origem.match(/\((TJ\w+)\)/)?.[1] || "Federal",
        estado: { regular: "ok", documento: "ok", nao_encontrado: "ok", irregular: "at" }[h.indicador.estado] || "nao", rotulo: h.indicador.label, url: h.detalhes_url }));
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
    // Escolher o assunto o mantém aberto quando a tela vira celular. O aberto sozinho volta para a lista.
    await page.locator('#pfMenu [data-pf-ir="certidoes"]').click();
    const secao = await abrirCategoriaFicha(page, "certidoes");
    const linha = chave => secao.locator(`[data-linha=${chave}]`).first();
    const texto = async chave => {
        const texto = linha(chave).locator(".pfLinhaTexto");
        return [await texto.locator("b").innerText(), await texto.locator(".pfDetalhe").getAttribute("title")];
    };
    assert.deepEqual(await texto("certidao_tjrs_execucao_patrimonial"), ["Execuções Patrimoniais", "TJRS, 14/12/2026"]);
    assert.deepEqual(await texto("cndt"), ["CNDT", "TST, 15/12/2026"]);
    assert.deepEqual(await texto("certidao_stj"), ["Certidão STJ", "STJ, 12/12/2026"]);
    assert.equal(await secao.locator(".pfTituloCategoria h2").innerText(), "Certidões");
    await abrirCategoriaFicha(page, "certidoes", "sem");
    assert.match(await linha("cnd_federal").locator(".pfAvailability").innerText(), /^Fonte em Pausa$/);
    await secao.locator('details[data-pf-grupo="certidoes-sem"] summary').click();
    assert.equal(await linha("cnd_federal").locator("button").count(), 0);
    assert.equal(await linha("cndt").locator("button").innerText(), "Atualizar");
    // O que ainda não foi consultado fica só na gaveta de Falta Consultar.
    assert.equal(await secao.locator("[data-linha=mte_certidao_debitos], [data-linha=cnd_estadual]").count(), 0);
    assert.equal(await linha("cndt").locator(".seloConsumo").innerText().then(t => t.replace(/\s+/g, " ")), "Na Cota 12/175 Hoje");
    assert.ok(await linha("certidao_tjba_falencia").locator(".seloFim").isVisible());
    assert.match(await linha("certidao_stj").locator(".seloPago").innerText(), /R\$\s0,50/);
    assert.equal(await linha("certidao_tjba_falencia").locator(".odSelo").innerText(), "Efeito de Negativa");
    assert.equal(await linha("certidao_tjba_falencia").locator(".odSelo").getAttribute("title"), "Positiva com Efeitos de Negativa");
    const antiga = linha("certidao_tjsc");
    assert.ok(await antiga.isHidden());
    await abrirCategoriaFicha(page, "certidoes", "sem");
    assert.ok(await antiga.isVisible());
    await secao.locator('details[data-pf-grupo="certidoes-sem"] summary').click();
    // A busca acha pelo nome inteiro e pelo tribunal, inclusive o que estava recolhido.
    for (const procura of ["certidão geral", "tjto"]) {
        await page.locator("#pfMenu [data-pf-buscar]").click();
        const busca = page.locator("dialog.gaveta[open]");
        await busca.getByRole("searchbox", { name: "Buscar na Ficha" }).fill(procura);
        assert.match(await busca.locator("[data-pf-achado]").innerText(), /^Certidão Geral: 1º grau, eproc \(TJTO\)\s+TJTO\s+Irregular$/i);
        await busca.locator('[data-a="close"]').click();
        await busca.waitFor({ state: "detached" });
    }
    assert.ok(await secao.isVisible());
    assert.ok(await antiga.isHidden());
    await abrirCategoriaFicha(page, "certidoes", "sem");
    for (const width of [1440, 1024, 768, 390, 360, 320]) {
        await page.setViewportSize({ width, height: tela.height });
        for (const tema of ["claro", "escuro"]) {
            const medidas = await secao.locator(".pfLinha:visible").evaluateAll(lista => lista.map(el => {
                const caixa = e => { const r = e?.getBoundingClientRect(); return r?.width ? { x: r.left, y: r.top, r: r.right, b: r.bottom, meio: r.left + r.width / 2 } : null; };
                const q = s => el.querySelector(s);
                // A seta ocupa a área de padding do título empilhado. Compare com a área do texto.
                const titulo = document.createRange();
                titulo.selectNodeContents(q("b"));
                const corta = ["b", "small", ".odSelo > span", ".seloConsumo", "button", ".odChip", ".odBotao", ".pfAvailability"].filter(s => [...el.querySelectorAll(s)].some(e => e.scrollWidth > e.clientWidth + 1 || e.scrollHeight > e.clientHeight + 1));
                return { nome: q("b").textContent, altura: el.offsetHeight, linha: caixa(el), logo: caixa(q(".odLogo, .symbol")), titulo: caixa(titulo), data: caixa(q("small")),
                    selo: caixa(q(".odSelo")), custo: caixa(q(".seloPar, .seloConsumo, .pfCusto, .odChip")), botao: caixa(q(".odBotao")), seta: caixa(el.querySelector(":scope > svg")), corta };
            }));
            const erro = width + " " + tema + " " + JSON.stringify(medidas);
            const iguais = valores => valores.every(v => Math.abs(v - valores[0]) <= 1);
            const junto = (a, b) => a && b && a.x < b.r - .5 && b.x < a.r - .5 && a.y < b.b - .5 && b.y < a.b - .5;
            assert.ok(medidas.length >= 7 && medidas.every(m => m.altura >= 52), erro);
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

// Falta Consultar abre a categoria inteira, também para a conta sem depósito e com fonte fora do ar.
async function conferirAssunto(page, sim, cotacoes, width, capturar) {
    const fonte = (chave, nome, extra) => ({ chave, nome, grupo: "Consultas", categoria: "outras", esfera: "Federal", estado: "disponivel", valor: 1, preco_label: "R$ 1,00", requisitos: [], pf: [], tipos: ["PF", "PJ"], ...extra });
    const restrita = { estado: "restrita", pedir_acesso_url: "https://wa.me/5500000000000" };
    sim.catalogo = [
        fonte("cadastro_pf", "Situação Cadastral do CPF", { estado: "indisponivel" }), fonte("obito", "Consulta de Óbito"),
        fonte("quitacao_eleitoral", "Quitação Eleitoral"), fonte("obito_registro", "Registro de Óbito", { estado: "manutencao" }),
        fonte("busca_cpf_por_nome", "CPF pelo Nome", { ...restrita, requisitos: ["nome_busca"] }),
        fonte("sigef_parcelas", "Parcelas Rurais"), fonte("spu_dados_imoveis", "Imóveis da União"),
        fonte(imoveis, "Imóveis por Estado", { requisitos: ["uf"], valor: 37.52, minimo: true, preco_label: "A Partir de R$ 37,52" }),
        fonte("cetesb_areas_contaminadas", "Áreas Contaminadas"),
        fonte("avcb_imovel", "Bombeiros", { requisitos: ["imovel_logradouro", "imovel_numero", "imovel_cidade"] }),
        fonte("situacao_fiscal_imovel", "Situação do IPTU", { requisitos: ["imovel_prefeitura", "inscricao_imobiliaria"] }),
        fonte("cib_imovel", "CIB", { requisitos: ["cib"] }), fonte("titular_telefone", "Titular do Telefone", { ...restrita, requisitos: ["telefone"] }), fonte("investigativa_cpf", "Base Privada", restrita),
        fonte("cadastro_quod", "Cadastro Quod"),
        fonte("certidao_stj", "Certidão do STJ"), fonte("certidao_tjsp_civel", "Certidão Cível (TJSP)"), fonte("certidao_tjrs_civel", "Certidão Cível (TJRS)"),
        fonte(nacional, "Busca Nacional"), fonte("pdpj_processos_stj", "STJ: Processos"), fonte("tjsp_esaj_primeiro_grau", "TJSP 1º Grau: Processos", { ufs: ["SP"], graus: [1] }),
    ];
    sim.categoria = true;
    sim.historico = [{ chave: "obito", origem: "Óbito", estado: "Consultado", consultado_em: "21/12/2026 10:00 (Brasília)",
        detalhes_url: "/app/consulta/lote/31?fonte=obito", indicador: { estado: "regular", label: "Sem Registro", hex: "#64748b" } }];
    await page.reload();
    await page.locator(".pfOffers[data-loaded]").waitFor({ state: "attached" });
    const g = page.locator("dialog.gaveta[open]");
    const linhas = () => g.locator("#options .op[data-fonte]").evaluateAll(bs => bs.map(b => b.dataset.fonte).sort());
    const op = chave => g.locator(`.op[data-fonte="${chave}"]`);
    const abrir = async chave => {
        await irParaFicha(page, chave);
        const botao = page.locator(`.pfSection[data-categoria="${chave}"] [data-fq-falta]`);
        const numero = Number((await botao.innerText()).match(/Falta Consultar (\d+)/)[1]);
        await botao.click();
        await g.locator("#options").waitFor();
        const novas = g.locator("#options .op[data-fonte]").filter({ hasNot: page.locator(".creditoJaTem") });
        assert.equal(await novas.count(), numero, chave + ": o número do botão é o da lista");
        // Linha fechada não derruba a cotação da gaveta, e toda linha tem altura de linha.
        assert.equal(await page.locator("#toast[data-estado=falhou]:visible").count(), 0, chave);
        assert.deepEqual(await g.locator("#options .op").evaluateAll(els => els.filter(el => el.offsetHeight > 110)
            .map(el => el.offsetHeight + " " + el.innerText)), [], chave + ": linha torta");
        assert.deepEqual(await g.locator("#options .op .apoio").evaluateAll(els => els.filter(el => el.scrollWidth > el.clientWidth + 1)
            .map(el => el.textContent)), [], chave + ": apoio cortado");
        if (chave !== "processos") await conferirTamanhoFixo(g);
    };
    const fechar = async () => {
        await g.locator('[data-a="close"]').click();
        await g.waitFor({ state: "detached" });
    };
    await abrir("identidade");
    const identidade = await linhas();
    for (const chave of ["cadastro_pf", "obito", "quitacao_eleitoral", "obito_registro"]) assert.ok(identidade.includes(chave), chave);
    assert.ok(!identidade.includes("busca_cpf_por_nome"), "a ficha já tem o CPF");
    assert.ok(await op("cadastro_pf").isDisabled());
    assert.match(await op("cadastro_pf").innerText(), /Pausada/);
    assert.match(await op("obito_registro").innerText(), /Pausada/);
    assert.equal(await op("obito").getAttribute("aria-pressed"), "false");
    assert.ok(await op("obito").locator(".creditoJaTem").isVisible());
    assert.ok(await op("obito").locator(".pr").isHidden());
    assert.ok(await op("obito").evaluate(el => el.offsetHeight < 80), "Já Tem na mesma linha");
    assert.ok(await g.locator(".op .odSelo[data-estado=pausada] > span").evaluateAll(els => els.length && els.every(el => el.scrollWidth <= el.clientWidth)), "Pausada cortada");
    await capturar("09-identidade");
    await fechar();
    // Situação do CPF e Óbito abrem esta mesma gaveta, só com a linha tocada marcada. A pausada aparece, sem marca.
    const feito = sim.historico;
    sim.historico = [];
    await page.reload();
    await page.locator(".pfOffers[data-loaded]").waitFor({ state: "attached" });
    await irParaFicha(page, "identidade");
    assert.equal(await page.locator('.pfSection[data-categoria="identidade"] .pfGrupo').count(), 0, "o que falta não se repete embaixo");
    for (const [nome, marcadas] of [["Situação do CPF", []], ["Óbito", ["obito"]]]) {
        await page.locator('.pfSection[data-categoria="identidade"] .fqLinha', { hasText: nome }).first().click();
        await g.locator("#options .op[data-fonte]").first().waitFor();
        assert.equal(await g.locator("h2").innerText(), "Completar Identidade");
        assert.deepEqual(await linhas(), identidade);
        assert.deepEqual(await g.locator('.op[aria-pressed="true"]').evaluateAll(bs => bs.map(b => b.dataset.fonte)), marcadas);
        await capturar("10-" + (marcadas[0] || "cpf"));
        await fechar();
    }
    sim.historico = feito;
    await page.reload();
    await page.locator(".pfOffers[data-loaded]").waitFor({ state: "attached" });

    // Bens da pessoa: o que se acha pelo CPF. O que exige dado do imóvel não entra.
    await abrir("bens");
    assert.deepEqual(await linhas(), [imoveis, "sigef_parcelas", "spu_dados_imoveis"].sort());
    assert.equal(await op(imoveis).getAttribute("aria-pressed"), "false");
    assert.equal(await g.locator("#options .op[data-fonte]").first().getAttribute("data-fonte"), imoveis);
    assert.deepEqual(await g.locator("#options .op:has(.recomenda)").evaluateAll(els => els.map(el => el.dataset.fonte)), [imoveis]);
    if (width <= 760) {
        assert.match(await op(imoveis).locator(".seloLongo").innerText(), /A\s+Partir\s+de\s+R\$\s*37,52/);
        const medida = await op(imoveis).locator(".recomenda").evaluate(el => {
            const texto = document.createRange();
            texto.selectNodeContents(el);
            const selo = el.getBoundingClientRect();
            const coluna = el.parentElement.getBoundingClientRect();
            return { linhas: texto.getClientRects().length, cabe: selo.left >= coluna.left && selo.right <= coluna.right };
        });
        assert.deepEqual(medida, { linhas: 1, cabe: true }, "Recomendada cabe em uma linha na coluna do nome");
    }
    await capturar("09-bens");
    await fechar();
    for (const chave of ["avcb_imovel", "cetesb_areas_contaminadas"])
      assert.equal(await page.locator(`.pfOffers [data-consultar="${chave}"]`).count(), 0, chave);
    assert.deepEqual(await page.evaluate(() => window.fontesDoAssunto.daPessoa({ chave: "cetesb_areas_contaminadas" })), false);

    await abrir("localizar");
    assert.equal(await op("titular_telefone").count(), 0);
    assert.doesNotMatch(await op("cadastro_quod").innerText(), /Depósito|Depositar/);
    await capturar("09-localizar");
    await fechar();

    // Só o estado escolhido. Trocar de estado conserva o que já foi marcado nas nacionais.
    await abrir("certidoes");
    const estado = g.locator("#trocarEstado");
    await estado.selectOption("SP");
    await op("certidao_tjsp_civel").waitFor();
    assert.equal(await op("certidao_tjrs_civel").count(), 0);
    await op("certidao_stj").click();
    await estado.selectOption("RS");
    await op("certidao_tjrs_civel").waitFor();
    assert.equal(await op("certidao_tjsp_civel").count(), 0);
    assert.equal(await op("certidao_stj").getAttribute("aria-pressed"), "true");
    await capturar("09-certidoes");
    await fechar();

    // A Busca Nacional e os tribunais avulsos não vão no mesmo pedido.
    await abrir("processos");
    assert.equal(await op(nacional).getAttribute("aria-pressed"), "true");
    await op("pdpj_processos_stj").click();
    assert.equal(await op(nacional).getAttribute("aria-pressed"), "false");
    cotacoes.length = 0;
    await justificar(g);
    await g.locator("#sendOrder:enabled").waitFor();
    assert.deepEqual(cotacoes.at(-1).fontes, ["pdpj_processos_stj"]);
    await fechar();
}

try {
    const parte = process.env.ESTUDIO_PARTE;
    if (!parte || parte === "assunto") for (const width of larguras([1440, 390])) await cenario(width, "assunto");
    if (!parte || parte === "completar") for (const width of larguras([1440, 390])) await cenario(width);
    if (!parte || parte === "linhas") await cenario(1440, "linhas");
} finally {
    await browser.close();
}
