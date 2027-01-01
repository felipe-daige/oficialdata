import { larguras, temas } from "./cenarios.mjs";
import assert from "node:assert/strict";
import { readFileSync } from "node:fs";
import { chromium } from "./Admin/playwright.mjs";
import { amostras } from "./estudio-amostras.mjs";
import { componentes, conferirCor } from "./estudio-componentes.mjs";

const dados = amostras();
const base = "/app/investigacao/estudio";
const html = componentes(readFileSync("resources/views/autenticado/investigacao/estudio.blade.php", "utf8"))
    .replace(/{{.*?}}/g, "test").replace('data-saldo="test"', 'data-saldo="150"');
const browser = await chromium.launch({ executablePath: process.env.CHROMIUM_PATH });
const prints = process.env.EVIDENCIAS_DIR;
const pessoaId = dados.busca.pessoas[0].id;

// O Estúdio lê /status periodicamente. As respostas e o detalhe vêm dos
// controllers, inclusive o lote finalizado com uma pendência ainda em aberto.
function consulta(amostra, titulo, simbolo, familia) {
    const { consulta_lote_id: id, rede } = amostra.final;
    const fontes = rede.alvos[0].fontes.map(f => f.nome);
    const info = { id, titulo, simbolo, familia, fontes, pessoaId, fixa: true };
    return { amostra, info, status: amostra.emCurso, leituras: 0, detalhes: 0 };
}

async function testar({ width, tema, reduzir = false }, lotes, executar) {
    const height = width === 390 ? 844 : 900;
    const p = await browser.newPage({
        viewport: { width, height }, hasTouch: width === 390, reducedMotion: reduzir ? "reduce" : "no-preference",
    });
    p.setDefaultTimeout(8000);
    const erros = [];
    if (lotes.some(l => l.amostra.espera)) await p.clock.install({ time: new Date("2026-12-21T14:30:00Z") });
    p.on("pageerror", e => erros.push(e.message));
    await p.addInitScript(lista => {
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
            if (l.info.familia === "certidoes" && pathname === base + "/ficha/" + pessoaId)
                return json(dados.ficha[pessoaId]);
            if (l.info.pessoaId !== pessoaId && l.info.familia === "localizar") {
                if (pathname === base + "/ficha/" + l.info.pessoaId)
                    return json(dados.ficha[l.info.pessoaId] || { p: dados.novo, dados: { historico: [] } });
                if (pathname === base + "/catalogo/" + l.info.pessoaId) return json([]);
                if (pathname === base + "/consultas/alvos" && req.postDataJSON().previa) return json(dados.semAlvos);
            }
            if (l.ficha) {
                const { caso, salvo } = l.amostra;
                if (pathname === base + "/ficha/" + pessoaId) return json(l.ficha);
                if (pathname === base + "/catalogo/" + pessoaId) return json([]);
                if (pathname === base + "/caso/" + caso.id) {
                    if (req.method() !== "PUT") return json(caso);
                    l.alteracoes.push(req.postDataJSON());
                    return json(salvo);
                }
            }
            if (req.method() === "GET" && pathname === l.amostra.pagina + "/status") {
                if (searchParams.get("espera_documentos") === "1" && l.amostra.espera) {
                    l.prazos = (l.prazos || 0) + 1;
                    return json(l.amostra.espera);
                }
                l.leituras++;
                return json(l.status);
            }
            const daPessoa = l.porPessoa || (l.info.familia && porPessoa(l.info.id, "busca", l.info.titulo, l.info.pessoaId));
            if (pathname === base + "/consultas/lote/" + l.info.id + "/resultado" && daPessoa) return json(daPessoa);
            // O próximo passo da tela por pessoa fica fora destes roteiros.
            if (pathname.startsWith(base + "/consultas/lote/" + l.info.id + "/pessoa/") && daPessoa)
                return route.fulfill({ status: 404, json: {} });
            if (pathname === l.amostra.resultado?.matricula?.pdf && searchParams.get("miniatura") === "1")
                return route.fulfill({ contentType: "image/svg+xml", body: '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 4 4"/>' });
            if (req.method() === "GET" && pathname === base + "/consultas/lote/" + l.info.id) {
                l.detalhes++;
                return json(l.status === l.amostra.final ? l.amostra.resultado : l.amostra.andamento);
            }
        }
        if (pathname === "/app/eventos-uso") return route.fulfill({ status: 204 });
        erros.push(req.method() + " " + pathname);
        return route.abort();
    });
    const g = p.locator("dialog.gaveta[open]");
    const pilula = p.locator(".pilulas .pil");
    const conferir = async nome => {
        await p.mouse.move(0, 0);
        await p.evaluate(() => document.fonts.ready);
        await g.evaluate(d => Promise.allSettled(d.getAnimations({ subtree: true })
            .filter(a => Number.isFinite(a.effect.getTiming().iterations)).map(a => a.finished)));
        const texto = await g.innerText();
        assert.doesNotMatch(texto, / — | · |undefined|null|NaN|\[object Object\]|Tentando às/iu);
        assert.ok(await g.evaluate(d => {
            const painel = d.querySelector(".corpo");
            return d.scrollWidth <= d.clientWidth + 1 && painel.scrollWidth <= painel.clientWidth + 1 &&
                d.getBoundingClientRect().bottom <= innerHeight + 1 &&
                [...d.querySelectorAll("h3, b, button, .etiquetaEstado")].every(el => el.scrollWidth <= el.clientWidth + 1);
        }), texto);
        if (reduzir) assert.deepEqual(await g.evaluate(d => d.getAnimations({ subtree: true }).map(a => a.animationName)), []);
        if (prints && nome) await p.screenshot({ path: `${prints}/${nome}-${width}x${height}-${tema}.png`, animations: "disabled" });
    };
    try {
        await p.goto("http://localhost" + base + "#inicio", { waitUntil: "domcontentloaded" });
        await p.waitForSelector(".goals");
        if (tema === "escuro") await p.click("#theme");
        assert.equal(await p.locator("body.dark").count(), Number(tema === "escuro"));
        await executar({ p, g, pilula, conferir });
        assert.deepEqual(erros, []);
        assert.doesNotMatch(await p.evaluate(() => JSON.stringify(Object.entries(sessionStorage)
            .filter(([k]) => k.startsWith("estudio:lote:")))), /Marina|52998224725|veredito|quantidade/);
    } catch (erro) {
        console.error(width, tema, erros, await g.allInnerTexts());
        throw erro;
    } finally {
        await p.close();
    }
}

async function testarFila(opcoes, familia) {
    const processos = familia === "processos";
    const l = consulta(dados.estados[familia], processos ? "Processos" : "Certidões", processos ? "processo" : "certificate", familia);
    await testar(opcoes, [l], async ({ p, g, pilula, conferir }) => {
        await pilula.click();
        const etapa = g.locator('[aria-current="step"]');
        const fila = g.getByText("Na Fila", { exact: true });
        await fila.waitFor();
        assert.equal(await etapa.innerText(), "Consultando");
        assert.equal(await g.locator(".fontesFila li").count(), 3);
        assert.ok(await g.getByRole("button", { name: "Fechar, a Consulta Continua" }).isVisible());
        assert.match(await g.locator(".caixaEstado").innerText(), /não está respondendo.*Avisamos no sino\./s);
        await conferirCor(fila, "var(--pingo-texto, light-dark(#7a4b00, #ffd27a))");
        if (processos) {
            assert.equal(await g.locator(".estadoConsulta h3").innerText(), "Procurando em 3 Fontes");
            assert.match(await g.locator(".caixaEstado").innerText(), /O TJBA não está respondendo/);
            assert.match(await g.locator(".fontesFila").innerText(), /2 Processos[\s\S]*Nada Consta/);
        }
        await conferir(processos && "fonte-fora-do-ar");

        l.status = l.amostra.parcial;
        await g.getByText("2 de 3 Responderam", { exact: true }).waitFor();
        assert.equal(await etapa.innerText(), "Resultado");
        assert.equal(await g.locator(".fontesFila .etiquetaEstado").innerText(), "Nova Tentativa Automática");
        assert.match(await g.locator(".caixaEstado").innerText(), /responder, o resultado entra aqui e na ficha\. Você não paga de novo\./);
        assert.equal(await g.getByText("Abrir na Ficha").getAttribute("href"), "#perfil/" + pessoaId);
        assert.equal(l.detalhes, 0);
        await conferir(processos && "resposta-parcial");
        if (!processos) {
            await p.keyboard.press("Escape");
            await pilula.click();
            await g.getByText("2 de 3 Responderam").waitFor();
        }

        l.status = l.amostra.final;
        await g.locator(".rpPessoa").waitFor();
        assert.equal(await g.locator(".fontesFila").count(), 0);
        assert.ok(l.leituras >= 3);
        assert.equal(await p.evaluate(() => location.hash), "#consulta/" + l.amostra.pagina.match(/lote\/(\d+)/)[1]);
        await p.keyboard.press("Escape");
        await p.waitForFunction(id => !sessionStorage.getItem("estudio:lote:test:" + id), l.info.id);
        assert.equal(await pilula.count(), 0);
    });
}

// Ao concluir, a regra de entrada: a matrícula (uma pessoa, família com tela própria) abre a tela
// dela; a certidão do cartório não tem tela de família e vai à tela por pessoa.
const porPessoa = (id, chave, nome, pessoa = pessoaId) => ({
    lote: { id, numero: String(id), criado_em: "2026-12-21T11:30:00-03:00", final: true, pessoas: 1, fontes: 1, achados: 0,
        manchete: "Nada de atenção", falhas: 0, apoio: "Consulta nº " + id },
    pessoas: [{ chave: "p:" + pessoa, pessoa_id: pessoa, documento: dados.busca.pessoas[0].documento, pj: false,
        nome: dados.busca.pessoas[0].nome, rotulo: null, nivel: "limpo", veredito: "Nada de atenção", achados: [],
        contagem: { fontes: 1, achados: 0, sem_resposta: 0 }, assuntos: [{ chave: "outras", titulo: "Outras", fontes: [{ chave, nome,
            orgao: "Registro de Imóveis do Brasil (ONR)", logo: null, estado: "Encontrado", tom: "info", fato: "Documento entregue",
            frase: "", data: "2026-12-21", comprovante_url: null, resultado_id: 9001, linhas: [], itens: [] }] }] }],
});

async function testarEspera(opcoes, comPrazo) {
    const amostra = { ...dados.estados[comPrazo ? "registradores_certidao" : "registradores_matricula"] };
    if (!comPrazo) amostra.resultado = dados.lotes.matricula.resultado;
    const l = consulta(amostra, "Matrícula de Imóvel", "home");
    const id = amostra.final.consulta_lote_id;
    if (comPrazo) l.porPessoa = porPessoa(id, "registradores_certidao", "Certidão de Matrícula");
    await testar(opcoes, [l], async ({ p, g, pilula, conferir }) => {
        await pilula.click();
        const jornada = g.locator('[data-tela="processando:matricula"] .jornadaCartorio');
        await jornada.getByText("Enviado 11:30").waitFor();
        assert.equal(await jornada.locator(".parada").count(), 4);
        assert.match(await g.locator(".etapas [aria-current]").textContent(), /Consultando/);
        assert.deepEqual(await jornada.locator(".seloCartorio").allInnerTexts(), ["Enviado 11:30", "Recebido"]);
        assert.equal(await jornada.locator(".janela").first().evaluate(el => el.getAnimations().length > 0), !opcoes.reduzir);
        if (comPrazo) {
            const prazo = g.locator(".prazoCartorio");
            assert.equal(await prazo.locator("b").innerText(), "Faltam 4 h");
            assert.deepEqual(await prazo.locator(".apoio").allInnerTexts(), ["Prazo do Cartório", "Até 21/12 às 15:30"]);
        } else {
            assert.equal(await g.locator(".prazoCartorio").count(), 0);
            assert.doesNotMatch(await g.innerText(), /Até |Faltam|Prazo/);
        }
        // Os selos entram com um salto de escala. A posição só vale com ele terminado.
        await jornada.evaluate(el => Promise.all([...el.querySelectorAll(".seloCartorio")].flatMap(s => s.getAnimations()).map(a => a.finished)));
        assert.ok(await jornada.evaluate(el => {
            const selos = [...el.querySelectorAll(".seloCartorio")].map(no => no.getBoundingClientRect());
            return selos[0].right <= selos[1].left && selos[0].top >= el.querySelectorAll(".parada b")[3].getBoundingClientRect().bottom;
        }));
        await conferir(comPrazo ? "cartorio" : "cartorio-sem-prazo");
        await g.getByText("Fechar, a Espera Continua").click();
        await pilula.waitFor();
        assert.ok(await p.evaluate(id => sessionStorage.getItem("estudio:lote:test:" + id), l.info.id));
        if (comPrazo) await p.clock.fastForward("01:01:00");
        await pilula.click();
        if (comPrazo) await g.getByText("Faltam 3 h").waitFor();
        else await jornada.waitFor();
        if (opcoes.reduzir) l.status = amostra.final;
        else {
            await p.clock.pauseAt(await p.evaluate(() => Date.now() + 2000));
            l.status = amostra.final;
            const chegada = jornada.locator(".chegou");
            for (let passo = 0; passo < 40 && !await chegada.count(); passo++) {
                await p.clock.runFor(200);
                await p.waitForTimeout(50);
            }
            assert.equal(await chegada.count(), 1);
            assert.match(await jornada.locator(".pronta").innerText(), /^Pronta \d{2}:\d{2}$/);
            assert.equal(await g.locator(".resumo.ok").count(), 0);
            await conferir("cartorio-chegou");
            await p.clock.resume();
        }
        if (comPrazo) await g.locator(".rpPessoa").waitFor();
        else await g.locator(".resultadoMatricula").waitFor();
        assert.equal(await p.evaluate(() => location.hash), "#consulta/" + id + (comPrazo ? "" : "/registradores_matricula"));
        assert.equal(await jornada.count(), 0);
        assert.ok(l.leituras >= 2 && l.prazos >= 1 && l.prazos <= (comPrazo ? 2 : 1));
    });
}

// Lote sem família, ou de uma família com tela própria, vai à tela por pessoa ou à da família
// (regra de entrada). A tela "Nada em Nome de" segue no Imóvel Rural: CAR e CCIR no lugar dos graus.
function comoRural(amostra) {
    const rural = structuredClone(amostra);
    const chaves = { tjsp_esaj_primeiro_grau: "car_imovel", tjsp_esaj_segundo_grau: "sncr_ccir" };
    for (const status of [rural.final, rural.semArquivo])
        for (const f of status.rede.alvos[0].fontes) f.chave = f.executada = chaves[f.chave];
    return rural;
}

async function testarPedidoEmEnvio() {
    const amostra = structuredClone(dados.estados.registradores_matricula);
    const l = consulta(amostra, "Matrícula de Imóvel", "home");
    l.status = structuredClone(l.status);
    l.status.status = l.status.rede.status = "processando";
    l.status.rede.alvos[0].fontes[0].estado = "processando";
    await testar({ width: 390, tema: "claro" }, [l], async ({ g, pilula }) => {
        await pilula.click();
        const cartorio = g.locator('[data-tela="processando:matricula"]');
        await cartorio.getByText("Preparando o Pedido").waitFor();
        assert.equal(await cartorio.locator(".seloCartorio").count(), 0);
        assert.equal(l.prazos || 0, 0);
        l.status = amostra.emCurso;
        await cartorio.getByText("Enviado 11:30").waitFor();
    });
}

async function testarPesquisaPrevia() {
    const amostra = structuredClone(dados.estados.registradores_matricula);
    const fonte = amostra.emCurso.rede.alvos[0].fontes[0];
    fonte.chave = fonte.executada = "pesquisa_previa_bens";
    const l = consulta(amostra, "Pesquisa Prévia", "home");
    await testar({ width: 390, tema: "claro" }, [l], async ({ g, pilula }) => {
        await pilula.click();
        await g.locator('[data-tela="emissao"] .etapasDocumento').waitFor();
        assert.equal(await g.locator(".jornadaCartorio").count(), 0);
    });
}

async function testarVazio(opcoes, comArquivo, comCaso) {
    const v = comoRural(dados.estados.vazio);
    const l = consulta(v, "Imóvel Rural", "rural", "rural");
    l.status = comArquivo ? v.final : v.semArquivo;
    l.ficha = comCaso ? v.comCaso : v.semCaso;
    l.alteracoes = [];
    await testar(opcoes, [l], async ({ p, g, pilula, conferir }) => {
        const ficha = p.waitForResponse(r => new URL(r.url()).pathname === base + "/ficha/" + pessoaId);
        await pilula.click();
        await g.locator(".nadaConsulta").waitFor();
        await (await ficha).finished();
        assert.equal(await g.locator(".nadaConsulta h3").innerText(), "Nada em Nome de Marina Teles Andrade");
        assert.equal(await g.locator(".nadaConsulta p").innerText(), "Procuramos em CAR e CCIR em 21/12/2026 às 11:30.");
        assert.doesNotMatch(await g.innerText(), /Achou|1 resultado|0 resultados/);
        const baixar = g.getByText("Baixar Comprovante");
        const registrar = g.getByText("Registrar no Caso");
        if (comCaso) await registrar.waitFor();
        assert.equal(await baixar.count(), Number(comArquivo));
        assert.equal(await registrar.count(), Number(comCaso));
        assert.match(await g.locator(".pe").innerText(), /Nova Consulta\s+Abrir na Ficha/);
        if (comArquivo) assert.equal(await baixar.getAttribute("href"), v.download);
        assert.equal((await g.locator(".caixaEstado").innerText()).includes("registrado no caso"), comCaso);
        await conferir(comArquivo && comCaso && "nada-encontrado");
        if (comCaso) {
            await registrar.click();
            const nota = await p.locator("#note").inputValue();
            assert.match(nota, /^Verificar contrato\.\n\nNada em Nome de Marina Teles Andrade/);
            assert.match(nota, /CAR e CCIR em 21\/12\/2026 às 11:30/);
            assert.deepEqual(l.alteracoes, []);
            const gravado = p.waitForResponse(r => r.request().method() === "PUT");
            await p.click("#save");
            await gravado;
            assert.equal(l.alteracoes.length, 1);
            assert.equal(l.alteracoes[0].revisao, v.caso.revisao);
            assert.equal(l.alteracoes[0].layout.nota, nota);
        }
    });
}

async function testarGrupo(opcoes, comEmissao) {
    const busca = consulta(dados.estados.progresso, "Contatos", "pin", "localizar");
    busca.info.pessoaId = dados.lista.pessoas.find(p => p.nome === "Pedro Lima").id;
    const pronta = consulta(dados.lotes.novo, "Contatos", "pin", "localizar");
    pronta.info.pessoaId = dados.novo.id;
    pronta.status = pronta.amostra.final;
    const fila = consulta(dados.estados.processos, "Processos", "processo", "processos");
    const emissao = consulta(dados.estados.registradores_certidao, "Matrícula de Imóvel", "home");
    const lotes = [busca, pronta, fila];
    if (comEmissao) lotes.push(emissao);

    await testar(opcoes, lotes, async ({ p, g, pilula, conferir }) => {
        const lista = g.locator(".andamentoLotes");
        const linha = l => lista.locator('[data-lote="' + l.info.id + '"]');
        const abrirLista = async n => {
            await pilula.waitFor();
            assert.equal(await pilula.count(), 1);
            await pilula.click();
            await lista.waitFor();
            assert.equal(await g.getAttribute("data-tamanho"), "menor");
            assert.equal(await g.locator("h2").innerText(), n + " Consultas em Andamento");
            assert.equal(await lista.locator("button").count(), n);
            assert.equal(await g.locator(".etapas").isVisible(), false);
        };
        const retomar = async (l, alvo, etapa, seletor) => {
            await linha(l).click();
            await g.locator(seletor).first().waitFor();
            assert.equal(await g.getAttribute("data-tamanho"), "largo");
            // Pronta, a consulta já abre na tela por pessoa, sem etapas.
            if (etapa) {
                assert.equal(await g.locator("h2").innerText(), l.info.titulo);
                assert.equal(await g.locator(".kick").innerText(), "Para " + alvo);
                assert.equal(await g.locator(".etapas [aria-current]").textContent(), etapa);
            }
            await p.keyboard.press("Escape");
            await g.waitFor({ state: "hidden" });
            await p.waitForSelector(".pilulas .pil:focus");
        };
        await abrirLista(lotes.length);
        await linha(pronta).getByText("Pronta").waitFor();
        await linha(fila).getByText("Na Fila").waitFor();
        await linha(busca).getByText("60%").waitFor();
        assert.equal(await linha(busca).locator("progress").getAttribute("value"), "60");
        assert.equal(await linha(busca).locator("b").innerText(), "Pedro Lima");
        assert.equal(await linha(pronta).locator("b").innerText(), "Ana Lima");
        if (comEmissao) await linha(emissao).getByText("Até 21/12").waitFor();
        await conferir(comEmissao && "varias-em-andamento");
        await retomar(busca, "Pedro Lima", "Consultando", ".mapaConsulta");
        await abrirLista(lotes.length);
        await retomar(fila, "Marina Teles Andrade", "Consultando", ".fontesFila");
        await abrirLista(lotes.length);
        if (comEmissao) {
            await retomar(emissao, "Marina Teles Andrade", "Consultando", ".prazoCartorio");
            await abrirLista(lotes.length);
        }
        // Uma resposta em segundo plano atualiza apenas a linha. Nem o foco nem
        // a posição da pessoa na lista devem se perder.
        await linha(fila).focus();
        busca.status = busca.amostra.final;
        await linha(busca).getByText("Pronta").waitFor();
        assert.equal(await linha(fila).evaluate(el => el === document.activeElement), true);
        assert.equal(await linha(busca).locator("progress").count(), 0);
        await retomar(pronta, "Ana Lima", null, ".rpPessoa");
        await abrirLista(lotes.length - 1);
        assert.equal(await linha(pronta).count(), 0);
        if (comEmissao) {
            await g.getByText("Ver Todas em Consultas").click();
            await p.waitForURL("**/estudio#consultas");
            await p.waitForSelector("#workspace[data-catalogo-pronto]");
            await g.waitFor({ state: "hidden" });
            // O evento de fechamento devolve os lotes à pílula depois que o dialog perde open.
            await pilula.waitFor();
            assert.equal(await pilula.count(), 1);
            assert.equal(await pilula.getAttribute("aria-label"), "3 Consultas em Andamento");
        } else {
            await retomar(busca, "Pedro Lima", null, ".rpPessoa");
            await pilula.click();
            await g.locator(".fontesFila").waitFor();
            assert.equal(await g.locator("h2").innerText(), "Processos");
        }
    });
}

try {
    await testarGrupo({ width: 390, tema: "escuro", reduzir: true }, false);
    for (const width of larguras([1440, 390])) for (const tema of temas(["claro", "escuro"])) {
        const opcoes = { width, tema };
        await testarGrupo(opcoes, true);
        await testarVazio(opcoes, true, true);
        await testarFila(opcoes, "processos");
        await testarEspera(opcoes, true);
        console.log(width, tema, "OK");
    }
    for (const [arquivo, caso] of [[true, false], [false, true], [false, false]]) {
        await testarVazio({ width: 390, tema: "escuro", reduzir: true }, arquivo, caso);
    }
    await testarFila({ width: 390, tema: "escuro", reduzir: true }, "certidoes");
    await testarPedidoEmEnvio();
    await testarPesquisaPrevia();
    await testarEspera({ width: 390, tema: "claro", reduzir: true }, false);
    console.log("Certidões e matrícula sem prazo com movimento reduzido OK");
} finally {
    await browser.close();
}
