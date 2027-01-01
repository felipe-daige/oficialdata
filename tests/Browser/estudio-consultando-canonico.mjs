import { larguras, temas } from "./cenarios.mjs";
import assert from "node:assert/strict";
import { readFileSync } from "node:fs";
import { chromium } from "./Admin/playwright.mjs";
import { amostras } from "./estudio-amostras.mjs";
import { componentes } from "./estudio-componentes.mjs";

const dados = amostras();
const base = "/app/investigacao/estudio";
const html = componentes(readFileSync("resources/views/autenticado/investigacao/estudio.blade.php", "utf8"))
    .replace(/{{.*?}}/g, "test").replace('data-saldo="test"', 'data-saldo="150"');
let browser = await chromium.launch({ executablePath: process.env.CHROMIUM_PATH });
const prints = process.env.EVIDENCIAS_DIR;
const pessoaId = dados.busca.pessoas[0].id;
const esperas = ["localizar", "processos", "certidoes", "dividas", "bens", "vinculos", "credito", "rural"];

// As redes são cópias das amostras do presenter, com a família de cada fonte.
// Cada teste altera só o que o caso pede: fontes, estados e número de alvos.
function rede(status, { familia, chave, duas = false, estado } = {}) {
    const copia = structuredClone(status);
    const [alvo] = copia.rede.alvos;
    alvo.fontes = alvo.fontes.filter(f => (!familia || f.familia === familia) && (!chave || f.chave === chave));
    assert.ok(alvo.fontes.length, "a amostra precisa ter fonte da família " + (familia || chave));
    if (estado) for (const f of alvo.fontes) f.estado = estado;
    if (duas) {
        copia.rede.alvos.push({ ...structuredClone(alvo), id: "resultado:999", resultado_id: 999,
            nome: "Pedro Lima", documento: "111.444.777-35" });
        copia.rede.total_alvos = 2;
    }
    return copia;
}

// Um lote como o catálogo o deixa: sem família e sem ficha quando há duas pessoas.
function lote(amostra, status, info) {
    const { consulta_lote_id: id } = amostra.final;
    const fontes = status.rede.alvos[0].fontes.map(f => f.nome);
    return { amostra, status, info: { id, fontes, fixa: true, ...info }, leituras: 0, detalhes: 0 };
}

// Cada fonte das amostras, de preferência já respondida, para montar redes de várias famílias.
const amostrasDeFonte = new Map();
for (const amostra of Object.values(dados.lotes)) for (const r of [amostra.emCurso, amostra.final]) {
    for (const f of (r?.rede?.alvos || []).flatMap(a => a.fontes)) {
        const atual = amostrasDeFonte.get(f.chave);
        if (!atual || (atual.estado !== "recebida" && f.estado === "recebida")) amostrasDeFonte.set(f.chave, f);
    }
}
const hora = minuto => `2026-12-21T14:${String(minuto).padStart(2, "0")}:00+00:00`;
function fonte(chave, estado, ordem, minuto = null) {
    const f = structuredClone(amostrasDeFonte.get(chave));
    assert.ok(f, "a amostra precisa ter a fonte " + chave);
    const recebida = estado === "recebida";
    return { ...f, estado, ordem, em: minuto == null ? null : hora(minuto), desfecho: recebida ? "sucesso" : null,
        quantidade: recebida ? f.quantidade : null, veredito: recebida ? f.veredito : null,
        label: recebida ? "Resposta recebida" : estado === "processando" ? "Em consulta" : "Aguardando execução" };
}
// A rede de um lote só, com as fontes na ordem do plano.
function emOrdem(amostra, fontes, { duas = false, status = "processando" } = {}) {
    const copia = structuredClone(amostra.emCurso);
    const [alvo] = copia.rede.alvos;
    copia.rede.alvos = [{ ...alvo, fontes }];
    if (duas) copia.rede.alvos.push({ ...structuredClone(alvo), fontes: structuredClone(fontes), id: "resultado:999",
        resultado_id: 999, nome: "Pedro Lima", documento: "111.444.777-35" });
    copia.rede.total_alvos = copia.rede.alvos.length;
    copia.status = copia.rede.status = status;
    if (status === "finalizado") copia.rede.encerrado_em = hora(40);
    return copia;
}

async function testar({ width, tema, reduzir = false }, lotes, executar) {
    const height = width === 390 ? 844 : 900;
    const p = await browser.newPage({
        viewport: { width, height }, hasTouch: width === 390, reducedMotion: reduzir ? "reduce" : "no-preference",
    });
    p.setDefaultTimeout(8000);
    p.setDefaultNavigationTimeout(30000);
    const erros = [];
    p.on("pageerror", e => erros.push(e.message));
    await p.addInitScript(lista => {
        if (sessionStorage.getItem("estudio:canonico")) return;
        sessionStorage.setItem("estudio:canonico", "1");
        lista.forEach((info, i) => sessionStorage.setItem("estudio:lote:test:" + info.id,
            JSON.stringify({ ...info, inicio: Date.now() - 5000 + i })));
    }, lotes.map(l => l.info));
    await p.route("**/*", async route => {
        const req = route.request();
        const { pathname, searchParams } = new URL(req.url());
        const json = obj => route.fulfill({ json: obj });
        if (/^\/(js|css|images|binary_files)\//.test(pathname)) return route.fulfill({ path: "public" + pathname });
        if (pathname === base) return route.fulfill({ contentType: "text/html", body: html });
        if (pathname === "/favicon.ico") return route.abort();
        if (pathname === base + "/inicio") return json({ casos: [], voltar: [], mudancas: [], atalhos: {} });
        if (pathname === base + "/lista") return json(dados.lista);
        if (pathname === base + "/sincronizar") return json(dados.sincronizar);
        if (pathname === base + "/consultas/fichas") return json({ pessoas: [], paginas: 1 });
        if (pathname === base + "/consultas" && searchParams.get("modo") === "lista") return json({ itens: [] });
        for (const l of lotes) {
            if (req.method() === "GET" && pathname === l.amostra.pagina + "/status") {
                l.leituras++;
                // 503 é a queda do servidor: a gaveta reconecta sem sair da tela.
                if (l.status === 503) return route.fulfill({ status: 503, body: "" });
                return json(l.status);
            }
            if (req.method() === "GET" && pathname === base + "/consultas/lote/" + l.info.id + "/resultado") {
                const fontes = l.status.rede.alvos[0].fontes.map(f => ({ chave: f.chave, nome: f.nome, estado: f.veredito, familia: f.familia }));
                return json({ lote: { id: l.info.id, final: true, manchete: "Resultado da Consulta" }, pessoas: [
                    { chave: "r:1", rotulo: "Consulta", achados: [], assuntos: [{ fontes }] },
                ] });
            }
            // O Resultado pede o detalhe da pessoa. Sem ele, as categorias usam o que as fontes dizem.
            if (req.method() === "GET" && pathname === base + "/consultas/lote/" + l.info.id + "/pessoa/r:1") return json(null);
            if (req.method() === "GET" && pathname === base + "/consultas/lote/" + l.info.id) {
                l.detalhes++;
                if (l.detalheFalha) return route.fulfill({ status: 500, body: "" });
                return json(l.amostra.andamento);
            }
        }
        erros.push(req.method() + " " + pathname);
        return route.abort();
    });
    const g = p.locator("dialog.gaveta[open]");
    const pilula = p.locator(".pilulas .pil");
    const tela = nome => g.locator('.passo[data-tela="' + nome + '"]');
    // Duas leituras de status depois do momento atual: a tela recebeu a rede nova.
    const leituras = async (l, n = 2) => {
        const alvo = l.leituras + n, limite = Date.now() + 10000;
        while (l.leituras < alvo) {
            assert.ok(Date.now() < limite, "O status parou de ser lido");
            await p.waitForTimeout(100);
        }
    };
    const conferir = async nome => {
        await p.mouse.move(0, 0);
        await p.evaluate(() => document.fonts.ready);
        await g.evaluate(d => Promise.allSettled(d.getAnimations({ subtree: true })
            .filter(a => Number.isFinite(a.effect.getTiming().iterations)).map(a => a.finished)));
        const texto = await g.innerText();
        assert.doesNotMatch(texto, / — | · |undefined|null|NaN|\[object Object\]/iu);
        assert.ok(await g.evaluate(d => {
            const painel = d.querySelector(".corpo");
            return document.documentElement.scrollWidth <= innerWidth &&
                d.scrollWidth <= d.clientWidth + 1 && painel.scrollWidth <= painel.clientWidth + 1 &&
                d.getBoundingClientRect().bottom <= innerHeight + 1 &&
                [...d.querySelectorAll("h3, button")].every(el => el.scrollWidth <= el.clientWidth + 1);
        }), texto);
        if (reduzir) assert.deepEqual(await p.evaluate(() => document.getAnimations()
            .filter(a => a.playState === "running").map(a => a.animationName)), []);
        if (prints && nome) await p.screenshot({ path: `${prints}/${nome}-${width}x${height}-${tema}.png`, animations: "disabled" });
    };
    try {
        await p.goto("http://localhost" + base + "#inicio", { waitUntil: "domcontentloaded" });
        await p.waitForSelector(".goals");
        if (tema === "escuro") await p.click("#theme");
        assert.equal(await p.locator("body.dark").count(), Number(tema === "escuro"));
        await executar({ p, g, pilula, tela, leituras, conferir });
        assert.deepEqual(erros, []);
        assert.doesNotMatch(await p.evaluate(() => JSON.stringify(Object.entries(sessionStorage)
            .filter(([k]) => k.startsWith("estudio:lote:")))), /Marina|Pedro|52998224725|veredito|quantidade/);
    } catch (erro) {
        console.error(width, tema, erros, await g.allInnerTexts().catch(() => []));
        throw erro;
    } finally {
        await p.close();
    }
}

// O catálogo com duas pessoas não manda família nem ficha. A rede diz que é Bens.
async function testarVariasPessoas(opcoes) {
    const bens = dados.lotes.bens;
    const l = lote(bens, rede(bens.emCurso, { familia: "bens", duas: true }), { titulo: "Consultas", simbolo: "busca" });
    await testar(opcoes, [l], async ({ g, pilula, tela, leituras, conferir }) => {
        await pilula.click();
        await tela("processando:bens").waitFor();
        assert.equal(await g.locator(".kick").innerText(), "Para 2 fichas");
        await leituras(l);
        await conferir("bens-duas-pessoas");
        l.status = rede(bens.emCurso, { familia: "bens", duas: true, estado: "recebida" });
        await leituras(l);
        assert.equal(await tela("processando:bens").count(), 1);
        assert.equal(l.detalhes, 0, "duas pessoas: a cena anda só com a rede");
    });
}

// O atalho da ficha manda família processos para um tribunal só.
async function testarTribunal(opcoes, { comFamilia = true } = {}) {
    const um = dados.lotes.avulsos;
    const info = comFamilia ? { titulo: "Estadual", simbolo: "processo", familia: "processos", pessoaId }
        : { titulo: "Processos", simbolo: "processo" };
    const l = lote(um, rede(um.emCurso), info);
    await testar(opcoes, [l], async ({ pilula, tela, leituras, conferir }) => {
        await pilula.click();
        const cena = tela("processando:processos");
        await cena.waitFor();
        assert.equal(await cena.locator("h3").first().innerText(), "Processos");
        const caixa = cena.locator(".esperaTribunais");
        const altura = await caixa.evaluate(el => el.offsetHeight);
        assert.ok(altura <= 100, "Uma pesquisa cabe numa caixa compacta");
        await leituras(l);
        assert.equal(l.detalhes, 0, "sem fonte recebida não há leitura de detalhe");
        l.status = rede(um.emCurso, { estado: "recebida" });
        if (comFamilia) {
            await cena.locator(".esperaTribunais[aria-busy='false']").waitFor();
            assert.equal(await cena.locator(".plenario > svg circle").count(), 0);
            assert.match(await cena.locator(".pilhaTribunais li").first().innerText(), /TJSP 1º/);
            assert.equal(await caixa.evaluate(el => el.offsetHeight), altura);
            assert.equal(await cena.locator(".totalTribunais b").innerText(), "Sem Resposta");
            assert.equal(l.detalhes, 1);
            await leituras(l);
            assert.equal(l.detalhes, 1, "uma leitura por fonte recebida");
        } else await leituras(l);
        await conferir(comFamilia && "processos-um-tribunal");
    });
}

async function testarRodapeProcessos() {
    await testar({ width: 390, tema: "claro" }, [], async ({ p }) => {
        const estados = await p.evaluate(() => {
            const fonte = { fonte: "tjsp", sigla: "TJSP", estado: "nada", n: 0 };
            const outraFonte = { ...fonte, fonte: "trf1", sigla: "TRF1", estado: "fila" };
            const tela = EstudioTela.montar("processando:processos", { fontes: [{}, {}] });
            const total = () => tela.el.querySelector(".totalTribunais b").textContent;
            const anuncio = () => tela.el.querySelector('[role="status"]').textContent;
            const ler = (previstas, feitas, pesquisas) => {
                tela.recebe({ detalhe: { resumo: { previstas, feitas, pesquisas, processos: 0 } } });
                return [total(), anuncio()];
            };
            return [
                ler(1, 1, [{ ...fonte, estado: "falhou" }]),
                ler(1, 1, [fonte]),
                ler(2, 1, [fonte, outraFonte]),
                ler(2, 1, [{ ...fonte, estado: "inconclusivo" }, outraFonte]),
                ler(1, 1, undefined),
            ];
        });
        assert.deepEqual(estados, [
            ["Sem Resposta", "1 de 1, Sem Resposta"],
            ["Nenhum Processo", "1 de 1, Nenhum Processo"],
            ["Nenhum Processo", "1 de 2, Nenhum Processo"],
            ["Aguardando Respostas", "1 de 2, Aguardando Respostas"],
            ["Sem Resposta", "1 de 1, Sem Resposta"],
        ]);
    });
}

// A ficha manda "avulsa" no óbito. A fonte não tem família: lista simples.
async function testarObito(opcoes) {
    const credito = dados.lotes.credito;
    const l = lote(credito, rede(credito.emCurso, { chave: "obito" }),
        { titulo: "Consulta de Óbito", simbolo: "doc", familia: "avulsa", pessoaId });
    await testar(opcoes, [l], async ({ pilula, tela, leituras, conferir }) => {
        await pilula.click();
        await leituras(l);
        await tela("simples").waitFor();
        assert.equal(l.detalhes, 0);
        await conferir();
    });
}

// O primeiro status pode chegar só com a trilha. A cena da família entra
// quando a rede chega, e a recarga da página conserva a família.
async function testarSemRede(opcoes) {
    const bens = dados.lotes.bens;
    const comRede = rede(bens.emCurso, { familia: "bens", duas: true });
    const [fonte] = comRede.rede.alvos[0].fontes;
    const semRede = { ...structuredClone(bens.emCurso), rede: undefined,
        trilha_etapas: [{ chave: fonte.chave, nome: fonte.nome, status: "processando" }] };
    const l = lote(bens, comRede, { titulo: "Consultas", simbolo: "busca" });
    l.status = semRede;
    await testar(opcoes, [l], async ({ p, g, pilula, tela, leituras, conferir }) => {
        await pilula.click();
        await leituras(l, 1);
        await tela("simples").waitFor();
        l.status = comRede;
        const cena = tela("processando:bens");
        await cena.waitFor();
        assert.equal(await tela("simples").count(), 0);
        assert.equal(await cena.evaluate(el => getComputedStyle(el).animationName),
            opcoes.reduzir ? "none" : "gaveta-surge");
        await conferir();
        const salvo = await p.evaluate(id => JSON.parse(sessionStorage.getItem("estudio:lote:test:" + id)), l.info.id);
        assert.equal(salvo.familiaTela, "bens");
        l.status = semRede;
        await p.reload({ waitUntil: "domcontentloaded" });
        await p.waitForSelector(".goals");
        await pilula.click();
        await tela("processando:bens").waitFor();
        await leituras(l);
        assert.equal(await tela("processando:bens").count(), 1);
        assert.equal(l.detalhes, 0);
    });
}

// Cada cena de espera monta e recebe a rede sem o detalhe do lote.
async function testarSemDetalhe(opcoes) {
    for (const familia of esperas) {
        const amostra = dados.lotes[familia];
        const l = lote(amostra, rede(amostra.emCurso, { familia, duas: true }), { titulo: "Consultas", simbolo: "busca" });
        await testar(opcoes, [l], async ({ pilula, tela, leituras, conferir }) => {
            await pilula.click();
            await tela("processando:" + familia).waitFor();
            await leituras(l);
            l.status = rede(amostra.emCurso, { familia, duas: true, estado: "recebida" });
            await leituras(l);
            assert.equal(await tela("processando:" + familia).count(), 1, familia);
            assert.equal(l.detalhes, 0, familia);
            await conferir();
        });
    }
}

// Várias famílias, uma depois da outra. O catálogo não manda família quando há mais de uma.
const consultas = { titulo: "Consultas", simbolo: "busca" };
const sequencia = tela => tela("processando:sequencia");
const linhas = (seq, tipo) => seq.locator(".linhaSequencia." + tipo).evaluateAll(ls => ls.map(l => l.dataset.grupo));

// O palco é a família da fonte em processando. A outra família espera na fila.
async function testarDuasFamilias(opcoes) {
    const casos = dados.lotes.casos;
    const l = lote(casos, emOrdem(casos, [fonte("protestos", "processando", 1), fonte("cnd_federal", "espera", 2)]),
        { ...consultas, pessoaId });
    await testar(opcoes, [l], async ({ p, pilula, tela, leituras, conferir }) => {
        await pilula.click();
        const seq = sequencia(tela);
        await seq.locator('.palco .passo[data-tela="processando:dividas"]').waitFor();
        assert.equal(await seq.locator(".palco").getAttribute("data-grupo"), "dividas");
        assert.equal(await seq.locator(".palcoTopo h3").innerText(), "Dívidas e Protestos");
        assert.equal(await seq.locator(".palcoTopo .agoraLabel").innerText(), "Consultando Agora");
        assert.deepEqual(await linhas(seq, "fila"), ["certidoes"]);
        assert.equal(await seq.locator(".linhaSequencia.fila .seloPacote").innerText(), "Na Fila");
        assert.equal(await seq.locator(".linhaSequencia.pronta").count(), 0);
        assert.equal(await seq.locator(".topoPacote .apoio").innerText(), "0 de 2 Prontas");
        await leituras(l);
        assert.equal(l.detalhes, 0, "sem fonte recebida não há leitura de detalhe");
        await conferir();
        l.status = emOrdem(casos, [fonte("protestos", "recebida", 1, 31), fonte("cnd_federal", "processando", 2)]);
        await seq.locator('.palco .passo[data-tela="processando:certidoes"]').waitFor();
        const dividas = seq.locator('.linhaSequencia.pronta[data-grupo="dividas"]');
        await dividas.locator(".seloPacote", { hasText: /R\$\s*1\.647,06/ }).waitFor();
        assert.equal(await dividas.locator("b").innerText(), "Dívidas e Protestos");
        assert.equal(await seq.locator(".linhaSequencia.fila").count(), 0);
        assert.equal(await seq.locator(".topoPacote .apoio").innerText(), "1 de 2 Prontas");
        await leituras(l);
        assert.equal(l.detalhes, 1, "uma leitura por fonte recebida");
        await conferir();
        const salvo = await p.evaluate(id => JSON.parse(sessionStorage.getItem("estudio:lote:test:" + id)), l.info.id);
        assert.equal(salvo.sequencia, true);
    });
}

// A família que termina antes da vez dela vai direto para Prontas. O palco não troca.
async function testarForaDoPalco(opcoes) {
    const casos = dados.lotes.casos;
    const l = lote(casos, emOrdem(casos, [fonte("protestos", "processando", 1), fonte("cnd_federal", "processando", 2)]), consultas);
    await testar(opcoes, [l], async ({ pilula, tela, leituras, conferir }) => {
        await pilula.click();
        const seq = sequencia(tela);
        await seq.locator('.palco[data-grupo="dividas"]').waitFor();
        // A fonte paralela já roda: a fila diz Consultando, com o giro.
        const certidoes = seq.locator('.linhaSequencia.fila[data-grupo="certidoes"]');
        assert.equal(await certidoes.locator(".seloPacote").innerText(), "Consultando");
        assert.equal(await certidoes.locator(".seloPacote .spin").count(), 1);
        await seq.locator(".palco").evaluate(el => { el.marca = 1; });
        l.status = emOrdem(casos, [fonte("protestos", "processando", 1), fonte("cnd_federal", "recebida", 2, 31)]);
        await seq.locator('.linhaSequencia.pronta[data-grupo="certidoes"]').waitFor();
        await leituras(l);
        assert.equal(await seq.locator(".palco").evaluate(el => el.marca), 1, "o palco não troca");
        assert.equal(await seq.locator(".linhaSequencia.fila").count(), 0);
        await conferir();
    });
}

// Outra fonte de ordem menor começa: o palco fica com a família que entrou primeiro.
async function testarPalcoFixo(opcoes) {
    const casos = dados.lotes.casos;
    const l = lote(casos, emOrdem(casos, [fonte("cnd_federal", "espera", 1), fonte("protestos", "espera", 2)]), consultas);
    await testar(opcoes, [l], async ({ pilula, tela, leituras, conferir }) => {
        await pilula.click();
        const seq = sequencia(tela);
        await seq.locator('.palco[data-grupo="certidoes"] .agoraLabel', { hasText: "Na Fila" }).waitFor();
        l.status = emOrdem(casos, [fonte("cnd_federal", "espera", 1), fonte("protestos", "processando", 2)]);
        await seq.locator('.palco[data-grupo="dividas"]').waitFor();
        assert.equal(await seq.locator('.linhaSequencia.fila[data-grupo="certidoes"] .seloPacote').innerText(), "Na Fila");
        await seq.locator(".palco").evaluate(el => { el.marca = 1; });
        l.status = emOrdem(casos, [fonte("cnd_federal", "processando", 1), fonte("protestos", "processando", 2)]);
        await seq.locator('.linhaSequencia.fila[data-grupo="certidoes"] .seloPacote', { hasText: "Consultando" }).waitFor();
        await leituras(l);
        assert.equal(await seq.locator(".palco").evaluate(el => el.marca), 1, "o palco fica");
        assert.equal(await seq.locator(".palco").getAttribute("data-grupo"), "dividas");
        await conferir();
    });
}

// Três famílias: a ordem das Prontas vem do fim de cada uma e sobrevive à recarga.
// No meio, a reconexão só muda o apoio. No fim, o check carimba e abre o resultado de hoje.
async function testarRecarga(opcoes) {
    const casos = dados.lotes.casos;
    const status = (protestos, cnd, credito, final) => emOrdem(casos, [fonte("protestos", ...protestos),
        fonte("cnd_federal", ...cnd), fonte("credito_score_pf", ...credito)], final && { status: "finalizado" });
    const l = lote(casos, status(["processando", 1], ["processando", 2], ["espera", 3]), { ...consultas, pessoaId });
    const nome = !opcoes.reduzir;
    await testar(opcoes, [l], async ({ p, g, pilula, tela, leituras, conferir }) => {
        await pilula.click();
        const seq = sequencia(tela);
        await seq.locator('.palco[data-grupo="dividas"]').waitFor();
        l.status = status(["processando", 1], ["recebida", 2, 31], ["espera", 3]);
        await seq.locator('.linhaSequencia.pronta[data-grupo="certidoes"]').waitFor();
        assert.deepEqual(await linhas(seq, "fila"), ["credito"]);
        assert.equal(await seq.locator(".linhaSequencia.fila .seloPacote").innerText(), "Na Fila");
        await leituras(l);
        await conferir(nome && "sequencia-meio");
        l.status = 503;
        await seq.locator(".topoPacote .apoio", { hasText: "Reconectando" }).waitFor();
        assert.equal(await seq.locator(".palco").getAttribute("data-grupo"), "dividas");
        assert.equal(await seq.locator('.palco .passo[data-tela="processando:dividas"]').count(), 1);
        assert.deepEqual(await linhas(seq, "pronta"), ["certidoes"]);
        assert.deepEqual(await linhas(seq, "fila"), ["credito"]);
        l.status = status(["recebida", 1, 33], ["recebida", 2, 31], ["processando", 3]);
        await seq.locator('.palco[data-grupo="credito"]').waitFor();
        await seq.locator(".topoPacote .apoio", { hasText: "2 de 3 Prontas" }).waitFor();
        assert.deepEqual(await linhas(seq, "pronta"), ["certidoes", "dividas"], "a ordem do fim, não a do plano");
        await p.reload({ waitUntil: "domcontentloaded" });
        await p.waitForSelector(".goals");
        await pilula.click();
        await seq.locator('.palco[data-grupo="credito"]').waitFor();
        assert.deepEqual(await linhas(seq, "pronta"), ["certidoes", "dividas"], "a recarga mantém a ordem");
        l.status = status(["recebida", 1, 33], ["recebida", 2, 31], ["recebida", 3, 35]);
        await seq.locator(".prontoTudo").waitFor();
        assert.equal(await seq.locator(".prontoTudo h3").innerText(), "As 3 Prontas");
        assert.equal(await seq.locator(".topoPacote .apoio").innerText(), "As 3 Prontas");
        assert.equal(await seq.locator(".palco").count(), 0);
        assert.deepEqual(await linhas(seq, "pronta"), ["certidoes", "dividas", "credito"]);
        await leituras(l);
        await conferir(nome && "sequencia-pronta");
        l.status = status(["recebida", 1, 33], ["recebida", 2, 31], ["recebida", 3, 35], true);
        await g.locator(".rpPessoa").waitFor();
        assert.equal(await p.evaluate(() => location.hash), "#consulta/" + l.info.id);
        assert.equal(await tela("processando:sequencia").count(), 0);
    });
}

// Pacote com a mesma fonte em Bens e em Vínculos: as duas sobem juntas e o palco
// vai direto para a família seguinte, sem passar por Vínculos.
async function testarPacoteFonteDupla(opcoes) {
    const pacote = dados.lotes.pacote;
    const grupos = [
        { familia: "bens", titulo: "Bens", simbolo: "home", fontes: ["pesquisa_previa_bens", "participacao_societaria"] },
        { familia: "vinculos", titulo: "Vínculos", simbolo: "rede", fontes: ["participacao_societaria"] },
        { familia: "dividas", titulo: "Dívidas e Protestos", simbolo: "wallet", fontes: ["protestos"] },
    ];
    const status = (socios, protestos) => emOrdem(pacote, [fonte("pesquisa_previa_bens", "recebida", 1, 31),
        fonte("participacao_societaria", ...socios), fonte("protestos", ...protestos)]);
    const l = lote(pacote, status(["processando", 2], ["espera", 3]),
        { titulo: "Pacote de Consultas", simbolo: "busca", pessoaId, familia: "pacote", pacote: grupos });
    await testar(opcoes, [l], async ({ g, pilula, tela, conferir }) => {
        await pilula.click();
        const seq = sequencia(tela);
        await seq.locator('.palco[data-grupo="bens"] .passo[data-tela="processando:bens"]').waitFor();
        assert.deepEqual(await linhas(seq, "fila"), ["vinculos", "dividas"]);
        assert.equal(await seq.locator('.linhaSequencia[data-grupo="vinculos"] .seloPacote').innerText(), "Consultando");
        await g.evaluate(d => {
            d.palcos = [];
            const anotar = () => {
                const atual = d.querySelector(".palco")?.dataset.grupo;
                if (atual && d.palcos.at(-1) !== atual) d.palcos.push(atual);
            };
            anotar();
            new MutationObserver(anotar).observe(d, { subtree: true, childList: true, attributes: true });
        });
        l.status = status(["recebida", 2, 33], ["processando", 3]);
        await seq.locator('.palco[data-grupo="dividas"]').waitFor();
        assert.deepEqual(await linhas(seq, "pronta"), ["bens", "vinculos"]);
        assert.deepEqual(await g.evaluate(d => d.palcos), ["bens", "dividas"]);
        assert.equal(await seq.locator(".topoPacote .apoio").innerText(), "2 de 3 Prontas");
        if (!opcoes.reduzir) {
            // A animação nasce pendente: o início só existe depois do primeiro quadro.
            const inicios = await seq.locator(".linhaSequencia.pronta").evaluateAll(ls => Promise.all(ls.map(async l => {
                const sobe = l.getAnimations().find(a => a.animationName === "sobe");
                await sobe?.ready;
                return sobe?.startTime;
            })));
            assert.ok(inicios.every(Number.isFinite) && Math.abs(inicios[0] - inicios[1]) < 50, "sobem juntas: " + inicios);
        }
        await conferir();
    });
}

// Duas pessoas e duas famílias: a sequência anda só com a rede.
async function testarSequenciaDuasPessoas(opcoes) {
    const casos = dados.lotes.casos;
    const status = (protestos, cnd) => emOrdem(casos, [fonte("protestos", ...protestos), fonte("cnd_federal", ...cnd)], { duas: true });
    const l = lote(casos, status(["processando", 1], ["espera", 2]), consultas);
    await testar(opcoes, [l], async ({ g, pilula, tela, leituras, conferir }) => {
        await pilula.click();
        const seq = sequencia(tela);
        await seq.locator('.palco .passo[data-tela="processando:dividas"]').waitFor();
        assert.equal(await g.locator(".kick").innerText(), "Para 2 fichas");
        l.status = status(["recebida", 1, 31], ["processando", 2]);
        await seq.locator('.linhaSequencia.pronta[data-grupo="dividas"]').waitFor();
        await seq.locator('.palco .passo[data-tela="processando:certidoes"]').waitFor();
        await leituras(l);
        assert.equal(l.detalhes, 0, "várias pessoas: sem leitura de detalhe");
        await conferir();
    });
}

// A fonte sem família própria entra como Outras Consultas. No palco, a lista simples.
async function testarOutras(opcoes) {
    const credito = dados.lotes.credito;
    const l = lote(credito, emOrdem(credito, [fonte("credito_score_pf", "processando", 1), fonte("obito", "espera", 2)]), consultas);
    await testar(opcoes, [l], async ({ pilula, tela, conferir }) => {
        await pilula.click();
        const seq = sequencia(tela);
        await seq.locator('.palco .passo[data-tela="processando:credito"]').waitFor();
        assert.equal(await seq.locator('.linhaSequencia.fila[data-grupo="outras"] b').innerText(), "Outras Consultas");
        l.status = emOrdem(credito, [fonte("credito_score_pf", "recebida", 1, 31), fonte("obito", "processando", 2)]);
        const palco = seq.locator('.palco[data-grupo="outras"]');
        await palco.locator('.passo[data-tela="simples"]').waitFor();
        assert.equal(await palco.locator(".palcoTopo h3").innerText(), "Outras Consultas");
        assert.equal(await palco.locator(".fontes li").count(), 1);
        assert.match(await palco.locator(".fontes li").innerText(), /Consultando/);
        await conferir();
    });
}

// Confirmou, entrou a cena: nem um quadro com a lista simples antes de o job gravar a rede.
// Depois, a fonte à espera de nova tentativa segura a cena em vez de dar a consulta por pronta.
async function testarRecemConfirmado(opcoes) {
    const bens = dados.lotes.bens;
    const pedidas = ["sigef_parcelas", "pesquisa_previa_bens"];
    const vazia = structuredClone(bens.emCurso);
    vazia.rede.alvos = [];
    const l = lote(bens, bens.emCurso, {});
    l.status = vazia;
    await testar(opcoes, [l], async ({ p, g, tela, leituras, conferir }) => {
        // O lote semeado pela recarga sai: aqui o pedido nasce do formulário aberto.
        await p.evaluate(id => sessionStorage.removeItem("estudio:lote:test:" + id), l.info.id);
        await p.reload({ waitUntil: "domcontentloaded" });
        await p.waitForSelector(".goals");
        if (opcoes.tema === "escuro" && !await p.locator("body.dark").count()) await p.click("#theme");
        const primeira = await p.evaluate(({ id, pagina, pedidas, pessoaId }) => {
            const form = document.createElement("div");
            form.textContent = "Formulário";
            EstudioGaveta.abrir({ titulo: "Completar Bens", selo: "busca", etapa: 0, corpo: form, pe: document.createElement("span") });
            const icone = k => { const t = document.createElement("template"); t.innerHTML = iconeEstudio(k); return t.content.firstElementChild; };
            const telas = [];
            new MutationObserver(() => telas.push(document.querySelector("dialog.gaveta .passo[data-tela]")?.dataset.tela))
                .observe(EstudioGaveta.el, { childList: true, subtree: true });
            window.telasVistas = telas;
            estudioLotes(EstudioGaveta, icone, () => {}, () => {}, () => {}, {}).acompanhar(
                { consulta_lote_id: id, redirect_url: location.origin + pagina },
                { titulo: "Completar Bens", simbolo: "busca", familia: "avulsa", pessoaId, empresa: true,
                  fontes: ["Parcelas do SIGEF", "Pesquisa de Matrículas"], chaves: pedidas }, true);
            const el = document.querySelector("dialog.gaveta .passo");
            return { tela: el.dataset.tela, entra: el.classList.contains("entraCena"), giros: el.querySelectorAll(".spin").length };
        }, { id: l.info.id, pagina: bens.pagina, pedidas, pessoaId });
        assert.deepEqual(primeira, { tela: "processando:sequencia", entra: true, giros: 0 });
        await leituras(l);
        const seq = sequencia(tela);
        assert.deepEqual([...await linhas(seq, "fila"), await seq.locator(".palco").getAttribute("data-grupo")].sort(), ["bens", "rural"]);
        await conferir("recem-confirmado");
        // A rede chega: a mesma tela segue, sem passar pela lista.
        const respondida = fonte("pesquisa_previa_bens", "recebida", 1, 31);
        l.status = emOrdem(bens, [respondida, fonte("sigef_parcelas", "processando", 2)]);
        await seq.locator('.palco[data-grupo="rural"]').waitFor();
        l.status = emOrdem(bens, [respondida, { ...fonte("sigef_parcelas", "espera", 2), em: hora(33), label: "Aguardando nova tentativa" }]);
        await leituras(l);
        assert.deepEqual(await linhas(seq, "pronta"), ["bens"]);
        assert.equal(await seq.locator('.palco[data-grupo="rural"]').count(), 1);
        assert.equal(await seq.locator(".prontoTudo").count(), 0);
        assert.doesNotMatch(await seq.innerText(), /Sem Resposta/);
        assert.deepEqual((await p.evaluate(() => telasVistas)).filter(t => t === "simples"), []);
        await conferir("nova-tentativa");
        await g.press("Escape");
    });
}

// Imóvel Rural pelo catálogo: o CCIR na fila de retorno não tira a cena rural.
async function testarRuralNaFila(opcoes) {
    const rural = dados.lotes.rural;
    const status = structuredClone(rural.emCurso);
    Object.assign(status.rede.alvos[0].fontes.find(f => f.chave === "sncr_ccir"),
        { estado: "aguardando_retorno", label: "Nova tentativa automática" });
    const l = lote(rural, status, consultas);
    await testar(opcoes, [l], async ({ pilula, tela, leituras }) => {
        await pilula.click();
        await tela("processando:rural").waitFor();
        await leituras(l);
        assert.equal(await tela("fila").count(), 0);
        assert.equal(await tela("processando:rural").count(), 1);
    });
}

// Respostas que chegam juntas são da mesma leitura. Reabrir lê o resumo atual.
async function testarPilha(opcoes) {
    const processos = structuredClone(dados.lotes.processos);
    const status = structuredClone(processos.emCurso);
    const [fonte] = status.rede.alvos[0].fontes;
    status.rede.alvos[0].fontes = [{ ...fonte, chave: "busca_processual_nacional", nome: "Busca Nacional",
        estado: "processando", familia: "processos" }];
    const l = lote(processos, status, { titulo: "Processos", simbolo: "processo", pessoaId, nacional: true });
    const resumo = processos.andamento.resumo;
    const originais = resumo.pesquisas;
    const pesquisas = Array.from({ length: 90 }, (_, i) => ({
        ...originais[i % originais.length], fonte: "fonte" + i, estado: "fila", n: 0,
    }));
    Object.assign(resumo, { pesquisas, previstas: 90, feitas: 0, processos: 0 });
    await testar(opcoes, [l], async ({ p, g, pilula, tela, conferir }) => {
        await pilula.click();
        const cena = tela("processando:processos");
        await cena.locator(".feitas b").filter({ hasText: "0 de 90" }).waitFor();
        const altura = await cena.evaluate(el => el.offsetHeight);
        assert.equal(await cena.locator(".plenario > svg circle").count(), 90);
        assert.equal(await cena.locator(".plenario circle[data-acesa]").count(), 0);
        assert.equal(await cena.locator(".totalTribunais b").innerText(), "Aguardando Respostas");
        const linha = cena.locator(".pilhaTribunais li");
        const linhaAtiva = cena.locator('.pilhaTribunais [data-estado="pesquisando"]');
        assert.equal(await linhaAtiva.count(), 0);
        pesquisas[0].estado = "pesquisando";
        pesquisas[1].estado = "pesquisando";
        await cena.locator('[data-estado="pesquisando"]').waitFor();
        assert.equal(await linhaAtiva.count(), 1);
        assert.match(await linha.first().innerText(), /TJSP/);
        Object.assign(pesquisas[0], { estado: "processo", n: 1000 });
        Object.assign(pesquisas[1], { estado: "falhou" });
        Object.assign(pesquisas[2], { estado: "inconclusivo" });
        Object.assign(pesquisas[3], { estado: "nada" });
        Object.assign(pesquisas[4], { estado: "processo", n: 1000, limitada: true });
        pesquisas[5].estado = "pesquisando";
        Object.assign(resumo, { feitas: 5, processos: 1000 });
        await cena.locator(".feitas b").filter({ hasText: "5 de 90" }).waitFor();
        assert.equal(await cena.locator(".plenario circle[data-acesa]").count(), 5);
        assert.equal(await linhaAtiva.count(), 1);
        assert.equal(await cena.locator(".feitas b").innerText(), "5 de 90");
        assert.equal(await cena.locator(".pilhaTribunais").getByText("Sem Resposta").count(), 2);
        assert.equal(await cena.locator(".pilhaTribunais").getByText("1.000 Processos", { exact: true }).count(), 1);
        assert.equal(await cena.locator(".pilhaTribunais").getByText("1.000+ Processos", { exact: true }).count(), 1);
        assert.equal(await cena.locator(".pilhaTribunais").getByText("Nada Consta").count(), 1);
        assert.deepEqual(await linha.locator("b").allInnerTexts(),
            ["TJSP 2º", "TJSP 1º", "TJBA 2º", "TJSC 1º", "TRF4 1º", "TJBA 1º"]);
        assert.equal(await cena.evaluate(el => el.offsetHeight), altura);
        assert.equal(await cena.locator(".totalTribunais b").innerText(), "1.000+ Processos");
        assert.match(await cena.locator('[role="status"]').innerText(), /1\.000\+ Processos/);
        assert.equal(await cena.locator('[role="status"]').count(), 1);
        await conferir("pilha-tribunais");
        await p.keyboard.press("Escape");
        await g.waitFor({ state: "hidden" });
        await pilula.click();
        await cena.locator(".feitas b").filter({ hasText: "5 de 90" }).waitFor();
        assert.equal(await linha.evaluateAll(ls => ls.flatMap(li => li.getAnimations()).length), 0);
        await p.reload({ waitUntil: "domcontentloaded" });
        await pilula.click();
        await cena.locator(".feitas b").filter({ hasText: "5 de 90" }).waitFor();
        assert.equal(await linha.evaluateAll(ls => ls.flatMap(li => li.getAnimations()).length), 0);
        delete resumo.pesquisas;
        await cena.locator('[data-estado="espera"]').waitFor();
        assert.equal(await cena.locator(".feitas b").innerText(), "5 de 90");
        assert.equal(await cena.locator(".totalTribunais b").innerText(), "1.000 Processos");
    });
}

// A fonte da Busca Nacional na rede basta para o título e para a leitura a cada 5 s.
async function testarNacionalPelaRede(opcoes) {
    const processos = dados.lotes.processos;
    const status = structuredClone(processos.emCurso);
    const [primeira] = status.rede.alvos[0].fontes;
    status.rede.alvos[0].fontes = [{ ...primeira, chave: "busca_processual_nacional", executada: "busca_processual_nacional",
        nome: "Busca Processual Nacional", estado: "processando", familia: "processos" }];
    const l = lote(processos, status, { titulo: "Processos", simbolo: "processo", pessoaId });
    await testar(opcoes, [l], async ({ p, pilula, tela }) => {
        await pilula.click();
        const cena = tela("processando:processos");
        await cena.waitFor();
        assert.equal(await cena.locator("h3").first().innerText(), "Processos");
        while (!l.detalhes) await p.waitForTimeout(100);
        await p.waitForTimeout(8000);
        assert.ok(l.detalhes === 2, "uma leitura a cada 5 s: " + l.detalhes);
    });
}

// Processos de um tribunal: a leitura de detalhe que falha espera 5 s para tentar de novo.
async function testarFalhaDeDetalhe(opcoes) {
    const um = dados.lotes.avulsos;
    const l = lote(um, rede(um.emCurso, { estado: "recebida" }), { titulo: "Estadual", simbolo: "processo", familia: "processos", pessoaId });
    l.detalheFalha = true;
    await testar(opcoes, [l], async ({ p, pilula, tela }) => {
        await pilula.click();
        await tela("processando:processos").waitFor();
        while (!l.detalhes) await p.waitForTimeout(100);
        await p.waitForTimeout(8000);
        assert.ok(l.detalhes === 2, "tentativas a cada 5 s: " + l.detalhes);
    });
}

try {
    await testarRodapeProcessos();
    for (const width of larguras([320, 390, 1440])) for (const tema of temas(["claro", "escuro"])) {
        await testarPilha({ width, tema, reduzir: tema === "escuro" });
    }
    console.log("Pilha de 90 pesquisas, recarga e movimento reduzido OK");
    // Encerra as páginas da matriz de capturas antes dos demais cenários de Consultando.
    await browser.close();
    browser = await chromium.launch({ executablePath: process.env.CHROMIUM_PATH });
    for (const width of larguras([1440, 390])) for (const tema of temas(["claro", "escuro"])) {
        const opcoes = { width, tema };
        await testarVariasPessoas(opcoes);
        await testarTribunal(opcoes);
        console.log(width, tema, "OK");
    }
    await testarTribunal({ width: 1440, tema: "claro" }, { comFamilia: false });
    await testarObito({ width: 390, tema: "claro" });
    await testarSemRede({ width: 1440, tema: "claro" });
    await testarSemRede({ width: 390, tema: "escuro", reduzir: true });
    await testarVariasPessoas({ width: 390, tema: "escuro", reduzir: true });
    console.log("Óbito, status sem rede e movimento reduzido OK");
    await testarSemDetalhe({ width: 390, tema: "claro" });
    console.log("8 cenas sem detalhe OK");
    await testarDuasFamilias({ width: 1440, tema: "claro" });
    await testarDuasFamilias({ width: 390, tema: "escuro" });
    await testarForaDoPalco({ width: 1440, tema: "escuro" });
    await testarPalcoFixo({ width: 390, tema: "claro" });
    for (const width of larguras([1440, 390])) for (const tema of temas(["claro", "escuro"])) await testarRecarga({ width, tema });
    await testarRecarga({ width: 390, tema: "escuro", reduzir: true });
    await testarPacoteFonteDupla({ width: 1440, tema: "claro" });
    await testarPacoteFonteDupla({ width: 390, tema: "escuro", reduzir: true });
    await testarSequenciaDuasPessoas({ width: 390, tema: "claro" });
    await testarOutras({ width: 1440, tema: "escuro" });
    console.log("Sequência, recarga, reconexão, pacote e movimento reduzido OK");
    for (const width of larguras([1440, 390])) for (const tema of temas(["claro", "escuro"])) await testarRecemConfirmado({ width, tema });
    console.log("Cena logo após confirmar e nova tentativa OK");
    await testarRuralNaFila({ width: 1440, tema: "claro" });
    await testarNacionalPelaRede({ width: 1440, tema: "claro" });
    await testarFalhaDeDetalhe({ width: 1440, tema: "claro" });
    console.log("Fila rural, Busca Nacional pela rede e falha de detalhe OK");
} finally {
    await browser.close();
}
