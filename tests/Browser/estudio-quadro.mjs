import { larguras, temas } from "./cenarios.mjs";
import assert from "node:assert/strict";
import { readFileSync } from "node:fs";
import { chromium } from "./Admin/playwright.mjs";
import { componentes, conferirCor, conferirGaveta, escaparGaveta, justificar } from "./estudio-componentes.mjs";
import { amostras, porPessoa } from "./estudio-amostras.mjs";

const base = "/app/investigacao/estudio";
const html = componentes(readFileSync("resources/views/autenticado/investigacao/estudio.blade.php", "utf8"))
    .replace(/{{.*?}}/g, "test").replace('data-saldo="test"', 'data-saldo="150"');
const dados = amostras();
const pf = dados.busca.pessoas[0];
const mae = { id: 202, nome: "Helena Teles", documento: "12345678909" };
const prints = process.env.ESTUDIO_CAPTURAS;

function quadro() {
    const raiz = { id: "alvo", rotulo: pf.nome, documento: pf.documento, tipo_pessoa: "PF", estado: "raiz" };
    const nos = [raiz], arestas = [];
    function incluir(n, vinculo, rotulo, extra) {
        nos.push(n);
        arestas.push({ id: "e_" + n.id, de: raiz.id, para: n.id, fonte: "investigativa_cpf", rotulo, vinculo, ...extra });
    }
    for (let i = 1; i <= 17; i++) {
        incluir({ id: "end" + i, rotulo: "Endereço", tipo_informacao: "localizacao", estado: "informacao",
            sub: "Rua das Flores, " + i + " · Campinas/SP", logradouro: "Rua das Flores", numero: String(i) },
        "endereco", "Endereço", { fonte: "cadastro_quod", visto_em: String(i + 2).padStart(2, "0") + "/12/2026" });
    }
    // Fonte repetida para o mesmo nó, com data anterior.
    arestas.push({ ...arestas.at(-1), id: "antiga", fonte: "investigativa_cpf", visto_em: "20/11/2025" });
    const telefones = [
        { sub: "(11) 3222-0001", meta: { tipo: "comercial" } },
        { sub: "90000-0002" }, // Sem DDD.
        { sub: "(11) 80000-0003" },
        { sub: "(11) 90000-0004", meta: { tipo: "FIXO" } }, // O tipo informado prevalece.
        { sub: "(11) 3222-0005", meta: { tipo: "Celular" } },
        { sub: "+55 (11) 90000-0006", meta: { tipo: "proprietario" } },
        { sub: "(11) 90000-0007" },
    ];
    for (const [i, tel] of telefones.entries()) {
        incluir({ id: "tel" + (i + 1), rotulo: "Telefone", tipo_informacao: "telefone", estado: "informacao", ...tel },
            "telefone", "Telefone", i === 6 ? { fonte: "cadastro_quod", visto_em: "17/12/2026" } : {});
    }
    incluir({ id: "mae", rotulo: mae.nome, documento: mae.documento, tipo_pessoa: "PF" }, "mae_informada", "Mãe");
    arestas.push({ id: "comum", de: "mae", para: "tel7", fonte: "cadastro_quod", rotulo: "Telefone", visto_em: "12/11/2026" });
    for (const [id, rotulo, medida] of [["atlas", "Atlas Comércio LTDA", "60%"], ["sol", "Sol LTDA", "30%"]])
        incluir({ id, rotulo, estado: "bem", bem: { tipo: "empresa", medida } }, "socio", "Presidente");
    for (const [municipio, matricula] of [["Campinas", "45.210"], ["Itatiba", "11.102"]]) {
        const cartorio = "1º RI de " + municipio;
        incluir({ id: municipio, rotulo: "Matrícula " + matricula, sub: cartorio, estado: "bem",
            bem: { tipo: "imovel_matriculado", municipio, detalhes: { cartorio, matricula } } },
        "imovel", "Proprietário", { fonte: "pesquisa_previa_bens" });
    }
    return {
        id: 1, nome: pf.nome, rede: { raiz: raiz.id, nos, arestas }, pessoas: { alvo: pf.id, mae: mae.id },
        pistas: [{ meio: "tel7", pessoas: ["alvo", "mae"], outros_casos: [] }], historico: [], layout: {}, revisao: 0,
    };
}

async function cenario(browser, width, tema) {
    const height = width === 390 ? 844 : 900;
    const page = await browser.newPage({ viewport: { width, height }, hasTouch: width === 390, isMobile: width === 390 });
    await page.addInitScript(() => {
        Object.defineProperty(navigator, "clipboard", { value: { writeText: async text => { window.copiado = text; } } });
    });
    page.setDefaultTimeout(7000);
    const caso = quadro(), erros = [], gravacoes = [], pedidos = [], historico = [];
    const lote = dados.lotes.semProtestos;
    const fontes = ["protestos", "pgfn_devedores", "busca_processual_nacional", "cnd_federal", "cndt",
        "credito_score_pf", "renda_presumida", "investigativa_cpf", "participacao_societaria", "tcu_contas_irregulares"];
    const catalogo = dados.catalogo.PF.filter(f => fontes.includes(f.chave)).map(f =>
        f.chave === "pgfn_devedores" ? { ...f, valor: 12.5, preco_label: "R$ 12,50" }
            // Uma categoria toda restrita continua com ícone e abre a gaveta.
            : f.chave === "busca_processual_nacional" ? { ...f, estado: "restrita" } : f);
    let pendente = true, leituras = 0;
    let abertura = Promise.withResolvers();
    const ofertas = Promise.withResolvers();
    page.on("pageerror", e => erros.push(e.message));
    await page.route("**/*", async route => {
        const req = route.request(), { hostname, pathname } = new URL(req.url());
        const json = obj => route.fulfill({ json: obj });
        if (hostname !== "localhost") {
            erros.push("Acesso externo " + hostname);
            return route.abort();
        }
        if (pathname === base) return route.fulfill({ contentType: "text/html", body: html });
        if (/^\/(js|css|images|binary_files)\//.test(pathname)) return route.fulfill({ path: "public" + pathname });
        if (pathname === "/favicon.ico") return route.abort();
        if (pathname === base + "/caso/1") {
            if (req.method() === "PUT") {
                const body = req.postDataJSON();
                gravacoes.push(body);
                if (body.revisao !== caso.revisao) return route.fulfill({ status: 409, json: {} });
                caso.layout = body.layout;
                return json({ revisao: ++caso.revisao });
            }
            leituras++;
            await abertura.promise;
            return json(caso);
        }
        for (const p of [pf, mae]) {
            if (pathname === base + "/ficha/" + p.id) return json({
                p, dados: { historico: p === pf ? historico : [], situacao: "regular", obito: "Sem registro de óbito" }, origens: [],
            });
            if (pathname === base + "/catalogo/" + p.id) await ofertas.promise;
            if (pathname === base + "/catalogo/" + p.id) return json(p === pf ? catalogo : []);
            if (pathname === base + "/perfil/" + p.id && req.postDataJSON().somente_locais) return json(dados.comEndereco);
            if (pathname === base + "/perfil/" + p.id) return json({ pessoas: {}, rede: { raiz: "outra", arestas: [],
                nos: [{ id: "outra", rotulo: p.nome, documento: p.documento, tipo_pessoa: "PF" }] } });
        }
        if (pathname === base + "/consultas/alvos") return json({ encontrados: [{
            ...dados.alvos.encontrados[0], pessoa_id: pf.id, documento: pf.documento, nome: pf.nome, tipo_pessoa: "PF", uf: "SP",
        }] });
        if (pathname === "/app/consulta/nova/fontes/calcular-custo")
            return json({ custo_total_reais: 9.90, saldo_suficiente: true, saldo_disponivel_reais: 150 });
        if (pathname === "/app/consulta/nova/fontes/executar") {
            pedidos.push(req.postDataJSON());
            return json({ success: true, consulta_lote_id: lote.final.consulta_lote_id, redirect_url: lote.pagina });
        }
        const daPessoa = porPessoa(pathname, lote);
        if (daPessoa) return json(daPessoa);
        if (pathname === lote.pagina + "/status") {
            if (pendente) return json(lote.emCurso);
            if (!historico.length) historico.push({ chave: "protestos", estado: "Consultado", origem: "Protestos",
                consultado_em: "21/12/2026", resultado_rotulo: "Nada encontrado", detalhes_url: lote.pagina });
            return json(lote.final);
        }
        // O básico da ficha tem teste próprio: estudio-ficha-identidade.mjs.
        if (/\/alvos\/\d+\/identidade$/.test(pathname) && req.method() === "GET") return json({ falta: [] });
        const daCarteira = pathname.match(/^\/app\/processos\/studio\/(\d+)\/gaveta$/);
        if (daCarteira) return json({ item: { id: daCarteira[1], numero: "0000001-23.2026.8.26.0001", cnj: "00000012320268260001", fonte: null, tribunal: "TJMG",
            lado: "autora", detalhado: true, classe: "Execução " + daCarteira[1], assunto: "Contrato", contra: "Empresa Imaginária", contrapartes: ["Empresa Imaginária"],
            valor: 100, ativo: true, carteira: { id: Number(daCarteira[1]), monitorado: true, lido: true } },
            acompanhamento: { prazo: null, responsavel: "Marina Modelo", anotacao: null, novidades: 0 } });
        if (pathname === "/app/eventos-uso") return route.fulfill({ status: 204 });
        erros.push("Rota inesperada " + req.method() + " " + pathname);
        return route.abort();
    });
    const shot = async nome => {
        if (!prints) return;
        await page.mouse.move(width - 2, 2);
        await page.evaluate(() => document.fonts.ready);
        await page.evaluate(() => Promise.allSettled(document.getAnimations().filter(a => a.effect.getTiming().iterations !== Infinity).map(a => a.finished)));
        await page.locator("#toast").waitFor({ state: "hidden" });
        await page.screenshot({ path: `${prints}/${width}-${tema}-${nome}.png` });
    };
    const salvo = () => page.waitForResponse(r => r.url().endsWith("/caso/1") && r.request().method() === "PUT");
    try {
        if (tema === "escuro") await page.addInitScript(() => localStorage.setItem("od-estudio-tema", "dark"));
        await page.goto("http://localhost" + base + "#caso/1");
        // Caso nunca aberto pode estar vazio: a espera mostra só a pessoa, sem prometer cartões.
        await page.locator(".es-abertura[data-esqueleto] .qPerson.root").waitFor();
        assert.equal(await page.locator(".es-abertura .qTopic, .es-abertura #world > svg path").count(), 0);
        await page.waitForTimeout(500);
        await shot("abertura-nova");
        abertura.resolve();
        await page.locator('[data-topic="enderecos"]').waitFor();
        // Caso já aberto na sessão: a espera tem a forma do quadro, e a pessoa no centro não muda de lugar.
        abertura = Promise.withResolvers();
        await page.reload();
        await page.locator(".es-abertura[data-esqueleto] .qTopic").first().waitFor();
        assert.equal(await page.locator(".es-abertura .qTopic").count(), 3);
        assert.match(await page.locator(".es-abertura .qBar").innerText(), /Tudo[\s\S]*Pistas[\s\S]*Falta Consultar/);
        assert.equal(await page.locator(".es-abertura .es-leitor").textContent(), "Carregando Quadro");
        assert.doesNotMatch(await page.locator("#content").innerText(), /Abrindo/);
        assert.equal(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth), true);
        // A animação de chegada escala o cartão; o centro não muda.
        const centro = async () => {
            const r = await page.locator("#world .qPerson.root").boundingBox();
            return { x: r.x + r.width / 2, y: r.y + (width > 760 ? r.height / 2 : 0) };
        };
        await page.waitForTimeout(500);
        assert.ok(await page.locator(".es-abertura .qTopic .qPart").evaluateAll(partes => partes.every(parte =>
            [...parte.querySelectorAll(".es-barra")].every(b => b.getBoundingClientRect().left - parte.getBoundingClientRect().left >= 10))),
        "Barra colada na borda do cartão");
        assert.ok(await page.locator(".es-abertura .qTopic").evaluateAll(cartoes => cartoes.every((a, i) => cartoes.slice(i + 1).every(b => {
            const [p, q] = [a.getBoundingClientRect(), b.getBoundingClientRect()];
            return p.right <= q.left || q.right <= p.left || p.bottom <= q.top || q.bottom <= p.top;
        }))), "Cartões da espera sobrepostos");
        await shot("abertura");
        const antes = await centro();
        abertura.resolve();
        const end = page.locator('[data-topic="enderecos"]');
        await end.waitFor();
        assert.equal(await page.locator(".es-abertura").count(), 0);
        const depois = await centro();
        assert.ok(Math.abs(depois.x - antes.x) <= 3, `Centro do quadro andou ${depois.x - antes.x} px`);
        // Fundo azul com letra branca: o azul de link clareia no escuro e apagaria o texto.
        for (const alvo of ["#world .qPerson.root", ".qBar #addCaseTarget"]) await page.waitForFunction(seletor => {
            const estilo = getComputedStyle(document.querySelector(seletor));
            const luz = cor => cor.match(/[\d.]+/g).slice(0, 3).map(v => v / 255)
                .map(v => v <= .04045 ? v / 12.92 : ((v + .055) / 1.055) ** 2.4)
                .reduce((soma, v, i) => soma + v * [.2126, .7152, .0722][i], 0);
            return (luz(estilo.color) + .05) / (luz(estilo.backgroundColor) + .05) >= 4.5;
        }, alvo, { timeout: 5000 });
        // As consultas que faltam chegam depois da rede: a câmera desliza e os cartões acendem em sequência.
        assert.equal(await page.locator(".qOffer").count(), 0);
        await page.waitForTimeout(700);
        const quadros = page.evaluate(() => new Promise(pronto => {
            const lista = [];
            (function medir() {
                const r = document.querySelector("#world .qPerson.root").getBoundingClientRect();
                const cartoes = [...document.querySelectorAll("#world .qOffer")];
                if (cartoes.length) lista.fim ??= performance.now() + 1500;
                lista.push({ t: Math.round(performance.now()), y: r.top + r.height / 2, luz: !!document.querySelector("#world .qLuz"),
                    opacos: cartoes.map(el => +getComputedStyle(el).opacity) });
                performance.now() > lista.fim ? pronto(lista) : requestAnimationFrame(medir);
            })();
        }));
        ofertas.resolve();
        const chegada = await quadros, com = chegada.filter(q => q.opacos.length);
        assert.ok(com[0].opacos.every(o => o < .1), "Os cartões não podem aparecer prontos: " + com[0].opacos);
        assert.ok(com.some(q => q.opacos[0] > q.opacos[3] + .2), "Os cartões acendem em sequência");
        assert.deepEqual(com.at(-1).opacos, [1, 1, 1, 1, 1]);
        const total = Math.abs(chegada.at(-1).y - chegada[0].y);
        const parado = chegada.find(q => q.opacos.length);
        assert.ok(Math.abs(parado.y - chegada[0].y) <= Math.max(4, total * .4), "O quadro pulou em vez de deslizar");
        if (width > 760) assert.ok(com.some(q => q.luz), "A luz desce da pessoa");
        assert.equal(com.at(-1).luz, false);
        console.log(width, tema, "ofertas", { quadros: com.length, deslize: Math.round(total) });
        await page.locator(".qOffer.missing").first().waitFor();
        assert.equal(await page.locator(".qOffer.missing").count(), 5);
        assert.equal(await page.textContent("#qMissingCount"), "5");
        if (width <= 760) {
            const column = await page.locator("#world > :not(svg)").evaluateAll(els => els.map(el => ({
                key: el.dataset.categoria || el.dataset.person || el.dataset.clue || el.dataset.offer,
                x: el.offsetLeft, y: el.offsetTop, w: el.offsetWidth, bottom: el.offsetTop + el.offsetHeight,
            })));
            assert.deepEqual(column.slice(0, 5).map(row => row.key), ["alvo", "localizar", "tel7", "vinculos", "bens"]);
            assert.deepEqual(column.slice(-5).map(row => row.key), ["dividas", "credito", "processos", "certidoes", "integridade"]);
            assert.ok(column.every((row, i) => row.w === column[0].w && row.x === column[0].x && (!i || row.y >= column[i - 1].bottom)));
        }
        await shot("quadro");
        if (width === 390 && prints) {
            const extra = await page.locator("#viewport").evaluate(el => el.scrollHeight - el.clientHeight);
            await page.setViewportSize({ width, height: height + extra });
            await shot("coluna");
            await page.setViewportSize({ width, height });
        }
        assert.equal(await end.count(), 1);
        assert.equal(await end.locator(".qCount").textContent(), "17");
        assert.match(await end.innerText(), /Rua das Flores, 17/);
        // Um cartão por categoria, com o total dela, e os assuntos dentro.
        assert.deepEqual(await page.locator("#world .qTopic .qTitle").evaluateAll(els => els.map(el => el.innerText.split(/\s*\n\s*/))),
            [["Contatos", "24"], ["Vínculos", "3"], ["Bens", "2"]]);
        assert.deepEqual(await page.locator('[data-categoria="localizar"] [data-topic]').evaluateAll(els => els.map(el => el.dataset.topic)),
            ["enderecos", "telefones"]);
        assert.match(await page.innerText('[data-topic="familia"]'), /Mãe/);
        assert.match(await page.innerText('[data-topic="empresas"]'), /Presidente[\s\S]*60%/);
        assert.match(await page.innerText('[data-topic="imoveis"]'), /1º RI de Campinas[\s\S]*45.210/);
        assert.equal(await page.locator(".qHint").textContent(), "1 Pista: Telefone em Comum");
        const telefones = page.locator('[data-topic="telefones"]');
        const selos = telefones.locator(".qPreview .qChip");
        assert.equal(await telefones.locator(".qPreview strong").innerText(), "(11) 90000-0007");
        assert.equal(await selos.first().innerText(), "Celular");
        await conferirCor(selos.first(), "var(--sub)");
        await conferirCor(selos.first(), "var(--pale)", "backgroundColor");
        const comum = telefones.locator(".qPreview .qChip.amber");
        assert.equal(await comum.innerText(), "Em Comum");
        await conferirCor(comum, "var(--q-amber)");
        if (width > 760) {
            const rect = await end.boundingBox();
            const saved = salvo();
            await page.mouse.move(rect.x + 28, rect.y + 27);
            await page.mouse.down();
            await page.mouse.move(rect.x + 74, rect.y + 53, { steps: 6 });
            await page.mouse.up();
            await saved;
            const pos = gravacoes.at(-1).layout.posicoes["alvo:localizar"];
            assert.ok(pos.x > 0 && pos.y > 0);
            await page.reload();
            assert.equal(await page.locator('[data-categoria="localizar"]').evaluate(el => el.style.transform), `translate(${pos.x}px, ${pos.y}px)`);
            const reset = salvo();
            await page.click("#organize");
            await reset;
        }

        const drawer = page.locator(".board > dialog.gaveta[open]");
        const close = async () => {
            await drawer.locator('[data-a="close"]').click();
            await page.locator(".board > dialog.gaveta").waitFor({ state: "detached" });
        };
        const mark = async choice => {
            const saved = salvo();
            await drawer.locator(`[data-decision="${choice}"]`).click();
            await saved;
            assert.equal(gravacoes.at(-1).layout.marcas.tel7, choice);
        };
        const buscar = page.locator("#browseNodes");
        await buscar.click();
        const lista = await conferirGaveta(page, "Itens do Quadro");
        const busca = lista.locator("#nodePicker input");
        assert.ok(await busca.evaluate(el => el === document.activeElement));
        await busca.fill("90000-0007");
        await lista.locator('[data-pick="tel7"]').click();
        await drawer.locator('.qFound[data-item="tel7"]').waitFor();
        assert.equal(await page.locator("dialog[open]").count(), 1);
        await drawer.locator('[data-a="back"]').click();
        await conferirGaveta(page, "Itens do Quadro");
        assert.equal(await busca.inputValue(), "90000-0007");
        await escaparGaveta(page, buscar);
        await telefones.scrollIntoViewIfNeeded();
        assert.ok(await telefones.evaluate(el => el.scrollWidth <= el.clientWidth + 1));
        if (width > 760) assert.equal(await telefones.evaluate(el => el.offsetHeight), await end.evaluate(el => el.offsetHeight));
        await shot("cartao-telefones");
        await telefones.locator(".qOpen").click();
        const telefone = id => drawer.locator(`[data-item="tel${id}"]`);
        assert.equal(await drawer.locator(".qRecord").count(), 7);
        for (const [id, tipo] of [[7, "Celular"], [1, "Fixo"], [2, ""], [3, ""], [4, "Fixo"], [5, "Celular"], [6, "Celular"]]) {
            assert.deepEqual(await telefone(id).locator(".qTags .qChip").allInnerTexts(), tipo ? [tipo] : []);
        }
        await conferirCor(telefone(7).locator(".qTags .qChip"), "var(--sub)");
        assert.match(await telefone(1).innerText(), /comercial/i);
        assert.equal(await telefone(4).getByText(/^fixo$/i).count(), 1);
        assert.ok(await drawer.locator(".corpo").evaluate(el => el.scrollWidth <= el.clientWidth + 1));
        await shot("lista-telefones");
        await close();

        // A gaveta entra por cima: do clique ao fim da animação, nenhum cartão sai do lugar, nem para voltar depois.
        const semMover = async (alvo, clique) => {
            const passos = await page.evaluate(([alvo, clique]) => new Promise(pronto => {
                const lista = new Set(), cartao = document.querySelector(alvo), fim = performance.now() + 700;
                const medir = () => {
                    const r = cartao.getBoundingClientRect();
                    lista.add(Math.round(r.x + r.width / 2) + "," + Math.round(r.y + r.height / 2));
                };
                medir();
                document.querySelector(clique).click();
                (function quadro() {
                    medir();
                    performance.now() > fim ? pronto([...lista]) : requestAnimationFrame(quadro);
                })();
            }), [alvo, clique]);
            assert.equal(passos.length, 1, `${clique} mexeu o quadro: ${passos.join(" | ")}`);
        };
        await page.locator("#viewport").evaluate(el => el.scrollTo(0, 0));
        await semMover("#world .root", "#world .root");
        await drawer.locator("#hits").waitFor();
        assert.ok(await drawer.evaluate(el => {
            const r = el.getBoundingClientRect();
            return el.contains(document.elementFromPoint(r.right - 40, r.top + 24));
        }), "Nada do quadro fica por cima da gaveta");
        await semMover("#world .root", '.board > dialog.gaveta [data-a="close"]');
        await page.locator(".board > dialog.gaveta").waitFor({ state: "detached" });

        // Categoria toda restrita: tem ícone, é um botão e abre a mesma gaveta das outras.
        const restrita = page.locator('#world button[data-offer="processos"]');
        assert.equal(await restrita.locator(".odCategoria svg").count(), 1);
        assert.match(await restrita.innerText(), /Processos[\s\S]*Restrita/);
        await restrita.scrollIntoViewIfNeeded();
        await shot("restrita");
        await semMover('#world [data-offer="processos"]', '#world [data-offer="processos"]');
        await drawer.locator(".op").first().waitFor();
        assert.match(await drawer.innerText(), /Completar Processos[\s\S]*Busca Nacional/);
        assert.equal(await drawer.locator('.op.odLinhaRestrita .odCadeado').count(), 1);
        await shot("restrita-aberta");
        await close();

        const space = () => page.locator(".space").evaluate(el => el.clientWidth);
        const initial = await space();
        await page.click(".root");
        await drawer.locator("#hits").waitFor();
        assert.equal(await drawer.locator(".tabs,[role=tab],[data-tab]").count(), 0);
        assert.equal(await drawer.getAttribute("data-modo"), "preso");
        assert.equal(await drawer.evaluate(el => el.matches(":modal")), false);
        assert.equal(await space(), initial);
        if (width <= 760) {
            const rect = await drawer.evaluate(el => ({ width: el.offsetWidth, height: el.offsetHeight }));
            assert.equal(rect.width, width);
            assert.equal(rect.height, height / 2);
            assert.equal(await drawer.locator(".alca").isVisible(), true);
        }
        assert.equal(await drawer.locator(".qRows [data-open]").count(), 5);
        assert.equal(await drawer.locator(".selo").textContent(), "MA");
        assert.equal(await drawer.locator("[data-offer]").count(), 5);
        assert.match(await drawer.innerText('[data-offer="credito"]'), /R\$\s2,99/);
        await shot("pessoa");
        await drawer.locator('[data-open="enderecos"]').click();
        assert.equal(await drawer.locator(".qRecord").count(), 17);
        const first = drawer.locator(".qRecord").first();
        assert.equal(await first.locator(".qSource").count(), 2);
        assert.match(await first.innerText(), /Quod[\s\S]*Visto em 19\/12\/2026/);
        assert.match(await drawer.locator(".qRecord").last().innerText(), /Rua das Flores, 1,/);
        await shot("assunto");
        await first.locator("[data-copy]").click();
        assert.equal(await page.evaluate(() => window.copiado), "Rua das Flores, 17, Campinas/SP");
        await first.locator("[data-register]").click();
        const recordSaved = salvo();
        await first.locator('[data-mark="confirmado"]').click();
        await recordSaved;
        assert.equal(gravacoes.at(-1).layout.marcas.e_end17, "confirmado");
        await close();
        await page.click(".qHint");
        await drawer.locator("[data-decision]").first().waitFor();
        assert.equal(await drawer.locator(".qSource").count(), 2);
        assert.match(await drawer.innerText(), /Marina Teles Andrade[\s\S]*Helena Teles/);
        await shot("pista");
        await mark("confirmado");
        await page.reload();
        assert.equal(await page.textContent(".qHint"), "Confirmado por Você");
        await page.click(".qHint");
        await mark("descartado");
        await page.reload();
        await end.waitFor();
        assert.equal(await page.locator(".qHint").count(), 0);
        assert.equal(await page.locator("#world .qChip.amber").count(), 0);
        await page.click('[data-filter="pistas"]');
        await page.locator(".qHint.descartado").click();
        assert.equal(await drawer.locator('[data-decision="descartado"]').getAttribute("aria-pressed"), "true");
        const undo = salvo();
        await drawer.locator('[data-decision="descartado"]').click();
        await undo;
        assert.deepEqual(gravacoes.at(-1).layout.marcas, { e_end17: "confirmado" });
        await close();
        await page.click('[data-filter="tudo"]');
        if (width > 760) {
            const rect = await page.locator('[data-person="mae"]').boundingBox();
            const saved = salvo();
            await page.mouse.move(rect.x + 30, rect.y + 30);
            await page.mouse.down();
            await page.mouse.move(rect.x + 90, rect.y + 51, { steps: 4 });
            await page.mouse.up();
            await saved;
            assert.ok(gravacoes.at(-1).layout.posicoes["alvo:pessoa:mae"].x > 10);
            assert.equal(gravacoes.at(-1).layout.posicoes.mae, undefined);
        }
        await page.click('[data-person="mae"]');
        assert.equal(await drawer.locator("h2").textContent(), mae.nome);
        assert.equal(await drawer.locator(".profileLink").getAttribute("href"), "#perfil/" + mae.id);
        assert.equal(await page.locator(".root").count(), 1);
        if (width > 760) assert.match(await page.locator(".root").evaluate(el => el.style.transform), /^translate\(340px,/);
        assert.equal(await page.locator('[data-topic="enderecos"]').count(), 0);
        assert.doesNotMatch(await page.innerText('[data-topic="familia"]'), /Mãe/);
        await close();
        await page.click('[data-person="alvo"]');
        await drawer.locator("[data-note]").click();
        await drawer.locator("#note").fill("Rever matrícula");
        const noteSaved = salvo();
        await drawer.locator("#save").click();
        await noteSaved;
        assert.equal(gravacoes.at(-1).layout.nota, "Rever matrícula");
        await close();
        await page.locator('[data-topic="familia"] [data-family="vinculos"]').click();
        await drawer.locator("#direct").waitFor();
        assert.equal(await drawer.locator("h2").textContent(), "Completar Vínculos");
        await close();
        await page.click('[data-filter="faltam"]');
        assert.equal(await page.locator(".qTopic").count(), 0);
        assert.equal(await page.locator(".qOffer").count(), 5);
        // O mesmo que Completar abre na Ficha: o essencial que falta vem marcado, e o preço é o da mais barata.
        for (const [family, title, preco, marcadas] of [
            ["processos", "Processos", "Restrita", []], ["certidoes", "Certidões", "cnd_federal", ["cnd_federal", "cndt"]],
            ["credito", "Crédito e Renda", "renda_presumida", ["credito_score_pf", "renda_presumida"]],
            ["integridade", "Integridade", "tcu_contas_irregulares", ["tcu_contas_irregulares"]],
            ["dividas", "Dívidas e Protestos", "protestos", ["pgfn_devedores", "protestos"]],
        ]) {
            const card = page.locator(`.qOffer[data-offer="${family}"]`);
            const valor = catalogo.find(f => f.chave === preco)?.valor;
            assert.equal((await card.locator(".qPrice").innerText()).replace(/\s/g, " ").trim(), valor ? "Consultar, R$ " + valor.toFixed(2).replace(".", ",") : preco);
            await card.click();
            await drawer.locator("#direct").waitFor();
            assert.equal(await drawer.locator("h2").textContent(), "Completar " + title);
            assert.equal(await drawer.locator('[aria-current="step"]').innerText(), "Escolher");
            // O estado vem do endereço mais recente, sem a pessoa escolher.
            if (family === "certidoes" && await drawer.locator("#trocarEstado").count()) assert.equal(await drawer.locator("#trocarEstado").inputValue(), "SP");
            assert.deepEqual(await drawer.locator('.op[aria-pressed="true"]').evaluateAll(els => els.map(el => el.dataset.fonte)), marcadas);
            assert.equal(await drawer.locator(".pessoaEscolhida").getByText(pf.nome).count(), 1);
            assert.equal(page.url(), "http://localhost" + base + "#caso/1");
            assert.equal(pedidos.length, 0);
            if (family !== "dividas") await close();
        }
        const before = leituras;
        const doc = await page.locator(".board").elementHandle();
        await justificar(drawer, "Análise de Risco");
        await drawer.locator("#sendOrder:enabled").click();
        await drawer.locator('[aria-current="step"]', { hasText: "Consultando" }).waitFor();
        const running = page.locator(".qOffer.busy[data-offer=dividas]");
        await running.waitFor();
        assert.equal(pedidos.length, 1);
        assert.deepEqual(pedidos[0].fontes, ["pgfn_devedores", "protestos"]);
        assert.equal(pedidos[0].dados_pf[0].documento, pf.documento);
        await page.click('[data-filter="tudo"]');
        assert.equal(await running.evaluate(el => getComputedStyle(el).animationName), "qPulse");
        if (width > 760) assert.equal(await page.locator("path.offer.busy").evaluate(el => getComputedStyle(el).animationName), "qFlow");
        await shot("consultando");
        assert.ok(await running.evaluate(el => {
            const vp = document.querySelector("#viewport").getBoundingClientRect(), box = el.getBoundingClientRect();
            const gaveta = document.querySelector(".board > dialog.gaveta").getBoundingClientRect();
            return box.top >= vp.top && box.bottom <= Math.min(vp.bottom, innerWidth <= 760 ? gaveta.top : Infinity) + 1;
        }), "O cartão da consulta em andamento fica à vista, acima da gaveta");
        await page.emulateMedia({ reducedMotion: "reduce" });
        await page.waitForFunction(() => document.querySelector(".board").getAnimations({ subtree: true }).length === 0);
        await close();
        await page.locator(".pil[data-final=false]").waitFor();
        assert.equal(await running.count(), 1);
        pendente = false;
        await page.locator(".pil[data-final=true]").waitFor();
        await page.locator(".qOffer.done[data-topic=dividas]").waitFor();
        assert.match(await page.innerText("[data-topic=dividas]"), /Nada Consta/i);
        assert.equal(await page.textContent("#qMissingCount"), "4");
        assert.equal(await doc.evaluate(el => el.isConnected), true);
        assert.equal(page.url(), "http://localhost" + base + "#caso/1");
        await page.click(".qOffer.done");
        await page.locator(".gaveta[open] .rpPessoa").waitFor();
        assert.equal(pedidos.length, 1);
        assert.equal(leituras, before + 1);
        await close();
        await page.waitForFunction(() => location.hash === "#caso/1");
        await page.reload();
        await page.locator(".qOffer.done[data-topic=dividas]").waitFor();
        assert.equal(await page.locator(".qOffer.missing").count(), 4);
        historico.unshift({ chave: "credito_score_pf", estado: "Consultado", origem: "Score de Crédito",
            resumo: "R$ 63.031,94", apoio: "4 Negativações, Score 138", consultado_em: "17/12/2026", detalhes_url: lote.pagina });
        await page.reload();
        const credito = page.locator(".qOffer.done[data-offer=credito]");
        await credito.waitFor();
        assert.equal(await credito.locator(".creditoCurto > b").innerText(), "R$ 63.031,94");
        assert.equal(await credito.locator(".creditoCurto > small").innerText(), "4 Negativações, Score 138");
        assert.equal(await credito.locator('.odSelo[data-estado="at"]').innerText(), "Consta");
        assert.equal(await credito.evaluate(el => el.offsetHeight), await page.locator(".qOffer[data-offer=dividas]").evaluate(el => el.offsetHeight));
        if (process.env.ESTUDIO_CAPTURAS) await credito.screenshot({ path: `${process.env.ESTUDIO_CAPTURAS}/quadro-credito-${page.viewportSize().width}.png` });
        historico.shift();
        const edge = caso.rede.arestas.find(e => e.para === "mae");
        edge.vinculo = "parente_possivel";
        await page.reload();
        assert.doesNotMatch(await page.innerText('[data-topic="familia"]'), /Mãe/);
        caso.rede.arestas = caso.rede.arestas.filter(e => e !== edge);
        await page.reload();
        await end.waitFor();
        assert.equal(await page.locator('[data-topic="familia"]').count(), 0);
        assert.equal(await page.locator(".qHint").count(), 1);
        // Sem CPF, o nome está em rotulo e o grau vem da aresta.
        caso.rede.nos.push({ id: "pai", rotulo: "JOÃO TELES", sub: "Pai", estado: "informacao", tipo_informacao: "pessoa_relacionada" });
        caso.rede.arestas.push({ id: "sem_doc", de: "alvo", para: "pai", vinculo: "pai_informado", rotulo: "Pai", fonte: "investigativa_cpf" });
        const cnj = "0000001-23.2026.8.26.0001";
        caso.rede.nos.push({ id: "processo_42", rotulo: "Execução", sub: cnj, estado: "processo",
            meta: { Assunto: "Contrato", Tribunal: "TJSP", "Valor da causa": "R$ 100,00" } });
        caso.rede.nos.push({ id: "processo_43", rotulo: "Monitória", sub: "0000002-23.2026.8.26.0001", estado: "processo" });
        caso.rede.arestas.push({ id: "parte_2", de: "alvo", para: "processo_43", vinculo: "parte", rotulo: "Autora", origem: "Processos" });
        caso.rede.arestas.push({ id: "parte", de: "alvo", para: "processo_42", vinculo: "parte",
            rotulo: "Autora", origem: "Processos", hipotese: true });
        Object.assign(caso.rede.arestas.find(e => e.para === "atlas"), {
            rotulo: "Diretora Administrativa e Financeira", visto_em: "18/12/2026",
        });
        await page.reload();
        await page.locator(".qOffer.done").waitFor();
        assert.match(await page.innerText('[data-topic="familia"]'), /João Teles[\s\S]*Pai/);
        const empresa = await page.locator('[data-topic="empresas"]').boundingBox();
        const imovel = await page.locator('[data-topic="imoveis"]').boundingBox();
        assert.ok(empresa.y + empresa.height < imovel.y);
        assert.equal(await page.locator('[data-topic="processos"]').count(), 1);
        assert.equal(await page.locator('[data-offer="processos"]').count(), 0);
        // A mãe foi arrastada e fica onde está. O assunto novo não cai em cima dela, nem nenhum outro cartão.
        const sobrepostos = await page.locator("#world > [data-id]").evaluateAll(els => {
            const r = els.map(el => [el.dataset.id, el.getBoundingClientRect()]);
            return r.flatMap(([a, x], i) => r.slice(i + 1).filter(([, y]) => x.left < y.right - 1 && y.left < x.right - 1 &&
                x.top < y.bottom - 1 && y.top < x.bottom - 1).map(([b]) => a + " e " + b));
        });
        assert.deepEqual(sobrepostos, []);
        await shot("sem-sobrepor");
        await page.click('[data-topic="processos"] .qOpen');
        const processo = drawer.locator('[data-item="processo_42"]');
        assert.equal(await processo.locator("[data-copy]").getAttribute("data-copy"), cnj);
        const texto = await processo.innerText();
        for (const parte of [cnj, "Execução", "Autora", "Contrato", "TJSP", "R$ 100,00", "Indício"]) assert.ok(texto.includes(parte), parte);
        assert.equal(await processo.locator("a").getAttribute("href"), "/app/processos/studio#trilha/42");
        // Ver Processo abre a gaveta comum por cima do painel, sem mexer no Quadro, e a volta cai no mesmo painel.
        const camera = await page.locator("#world").getAttribute("style");
        await processo.getByRole("link", { name: "Ver Processo" }).click();
        await drawer.getByText("Marina Modelo").waitFor();
        await drawer.getByText(/^Processo [12] de 2$/).waitFor();
        await shot("processo");
        const vizinho = drawer.locator("[data-pg-ir]:enabled").first();
        await vizinho.click();
        await drawer.getByText("Execução 43").waitFor();
        await drawer.getByRole("button", { name: "Voltar" }).click();
        await drawer.locator(".qRecord").first().waitFor();
        assert.equal(await drawer.locator(".qRecord").count(), 2);
        assert.equal(await page.locator("#world").getAttribute("style"), camera);
        await close();
        await page.click('[data-topic="familia"] .qOpen');
        assert.match(await drawer.locator(".qRecord").innerText(), /Pai[\s\S]*João Teles/);
        assert.equal(await page.locator('[data-person="pai"]').count(), 0);
        if (width === 390) {
            const handle = await drawer.locator(".alca").boundingBox();
            await page.mouse.move(180, handle.y + handle.height / 2);
            await page.mouse.down();
            await page.mouse.move(180, handle.y + 130, { steps: 6 });
            await page.mouse.up();
            await drawer.waitFor({ state: "detached" });

            const client = await page.context().newCDPSession(page);
            const touch = (type, d) => client.send("Input.dispatchTouchEvent", {
                type, touchPoints: d ? [195 - d, 195 + d].map((x, id) => ({ x, y: 320, id })) : [],
            });
            await touch("touchStart", 55);
            for (let d = 66; d <= 165; d += 11) {
                await touch("touchMove", d);
                await page.evaluate(() => new Promise(requestAnimationFrame));
            }
            await touch("touchEnd");
            await page.waitForFunction(() => visualViewport.scale > 1);
            await client.send("Emulation.setPageScaleFactor", { pageScaleFactor: 1 });
            await client.detach();

            await page.setViewportSize({ width: 760, height });
            assert.equal(await page.locator("#world").evaluate(el => getComputedStyle(el).transform), "none");
            await page.setViewportSize({ width: 761, height });
            await page.waitForFunction(() => document.querySelector("#world > svg path") &&
                getComputedStyle(document.querySelector("#world")).transform.startsWith("matrix"));
            await page.setViewportSize({ width, height });
            await page.waitForFunction(() => !document.querySelector("#world > svg path"));
            assert.equal(await page.locator(".qHint").evaluate(el => el.previousElementSibling.dataset.categoria), "localizar");
        }
        // A ficha solta abre por cima do quadro montado e não mexe nele, nem quando o caso recarrega.
        const gravadas = gravacoes.length;
        await page.evaluate(detail => document.dispatchEvent(new CustomEvent("estudio:ver-ficha", { detail })), { ...mae, casoId: 1 });
        const solta = drawer.locator(".qDetails.solta .qPersonTopics");
        await solta.waitFor();
        assert.equal(await drawer.locator("h2").innerText(), mae.nome);
        await shot("ficha-solta");
        const recarga = page.waitForResponse(r => r.url().endsWith("/caso/1"));
        await page.evaluate(() => document.dispatchEvent(new CustomEvent("estudio:alvo-desfeito", { detail: { caso: { id: 1 } } })));
        await recarga;
        await page.waitForTimeout(200);
        assert.equal(await solta.count(), 1);
        assert.equal(await drawer.locator("h2").innerText(), mae.nome);
        assert.doesNotMatch(await drawer.innerText(), /Falta Consultar|Já no Quadro/);
        await close();
        assert.equal(gravacoes.length, gravadas, "A ficha solta não salva posição");
        await page.click('[data-person="alvo"]');
        await drawer.locator("[data-note]").waitFor();
        assert.equal(await drawer.locator("h2").innerText(), pf.nome);
        await close();
        await page.locator(".qOffer.missing").first().click();
        await drawer.locator("#direct").waitFor();
        assert.equal(await drawer.locator(".pessoaEscolhida").getByText(pf.nome).count(), 1);
        await close();
        if (width > 760) {
            const rect = await page.locator('[data-categoria="localizar"]').boundingBox();
            const saved = salvo();
            await page.mouse.move(rect.x + 28, rect.y + 20);
            await page.mouse.down();
            await page.mouse.move(rect.x + 60, rect.y + 40, { steps: 4 });
            await page.mouse.up();
            assert.equal((await saved).status(), 200);
            assert.ok(gravacoes.at(-1).layout.posicoes["alvo:localizar"]);
            assert.equal(gravacoes.at(-1).layout.nota, "Rever matrícula");
        }
        assert.deepEqual(erros, []);
        console.log(`Quadro ${width} ${tema} OK`);
    } catch (error) {
        console.error(erros, (await page.innerText("#content")).slice(0, 600));
        throw error;
    } finally {
        await page.close();
    }
}

const browser = await chromium.launch({ executablePath: process.env.CHROMIUM_PATH });
try {
    for (const width of larguras([390, 1440]))
        for (const tema of temas(["claro", "escuro"])) await cenario(browser, width, tema);
} finally {
    await browser.close();
}
