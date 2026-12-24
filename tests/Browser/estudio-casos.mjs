import assert from "node:assert/strict";
import { readFileSync } from "node:fs";
import { chromium } from "./Admin/playwright.mjs";
import { amostras } from "./estudio-amostras.mjs";
import { componentes, conferirCor, paginaCasos } from "./estudio-componentes.mjs";
import { caminhoPublico, evidencias } from "../Frontend/support/caminhos.mjs";

const base = "/app/investigacao/estudio";
const html = componentes(readFileSync("resources/views/autenticado/investigacao/estudio.blade.php", "utf8"))
    .replace(/{{.*?}}/g, "test").replace('data-saldo="test"', 'data-saldo="150"');
const pasta = evidencias("estudio-casos");
const dados = amostras();
const lote = dados.lotes.casos;
const marina = dados.busca.pessoas[0];
const empresa = dados.lista.pessoas.find(p => p.documento.length === 14);
const pedro = dados.lista.pessoas.find(p => p.id !== marina.id && p.documento.length === 11);
const antes = minutos => new Date(Date.now() - minutos * 60000).toISOString();
const fonte = (chave, resumo, min = 125) => ({ chave, resumo: resumo || "Nada Consta", data: antes(min), achou: !!resumo });
const endereco = "Rua das Acácias, 210, Campinas/SP";
const processo = "Execução Fiscal, TJMG 1º Grau, R$ 84.300,00";
const certidao = "CND Federal negativa, válida até 18/06/2027";
const familias = ["localizar", "bens", "dividas", "vinculos", "processos", "certidoes"];

function exemplos() {
    function pessoa(p, fontes, rotulo) {
        const achado = fontes.find(f => f.achou);
        return {
            alvo_tipo: "documento", alvo_documento: p.documento, nome_ficha: p.nome, ficha_id: p.id, fontes,
            ultimo_achado: achado && { rotulo, valor: achado.resumo, data: achado.data },
        };
    }
    return [
        { id: 1, nome: "Cobrança", situacao: "novidade", ...pessoa(marina, [
            fonte("cadastro_quod", endereco), fonte("pesquisa_previa_bens"), fonte("pgfn_devedores"),
            fonte("cadin_nacional", "Registro na Fazenda Nacional", 126), fonte("participacao_societaria", "Comercial Lima LTDA"),
        ], "Endereço Mais Recente") },
        { id: 2, nome: "Fornecedor", situacao: "novidade", ...pessoa(empresa, [
            fonte("tjmg_eproc_primeiro_grau", processo, 180), fonte("cadastro", "Pedro Lima, administrador"), fonte("cndt"),
        ], "Processo") },
        { id: 3, nome: "Busca por Nome", situacao: "parado", dias_parado: 12, alvo_tipo: "nome", alvo_nome: "Otávio Bastos Linhares" },
        { id: 4, nome: "Veículo", situacao: "parado", dias_parado: 9, alvo_tipo: "placa", placa: "BRA2E19" },
        { id: 5, nome: "Localizar", situacao: "consultando", ...pessoa(pedro, [
            fonte("participacao_societaria", "Horizonte Serviços LTDA, Sorocaba/SP", 2160),
        ], "Participação Societária"), andamento: { feitas: 1, total: 3, faltam: ["Protestos", "PGFN"] } },
        { id: 6, nome: "Due Diligence", situacao: "concluido", ...pessoa({
            id: 65, nome: "Mercado Bom Preço LTDA", documento: "11222333000181",
        }, [fonte("cnd_federal", certidao, 4250), fonte("cadastro_quod", endereco), fonte("cadastro", "João Souza"),
            fonte("protestos"), fonte("busca_processual_nacional"), fonte("historico_veicular")], "Certidão") },
    ].map(c => ({ revisao: 4, fontes: [], ...c, updated_at: antes(1440 * (c.dias_parado || c.id)) }));
}

function catalogo(tipo) {
    // Saldo simulado no mesmo formato do catálogo da gaveta.
    const lista = structuredClone(dados.catalogo[tipo]);
    if (tipo === "PF") lista.find(f => f.chave === "busca_processual_nacional").cota = {
        eixo: "consultas", limite: 175, restante: 105, cheia: false, peso: 1,
    };
    return lista;
}

const browser = await chromium.launch({ executablePath: process.env.CHROMIUM_PATH });
async function cenario(width, tema) {
    const height = width === 390 ? 844 : 900;
    const p = await browser.newPage({ viewport: { width, height }, hasTouch: width <= 760, reducedMotion: "reduce" });
    p.setDefaultTimeout(10000);
    const erros = [], catalogos = [], listas = [], alteracoes = [];
    const sim = { casos: exemplos() };
    p.on("pageerror", e => erros.push(e.message));
    await p.addInitScript(valor => localStorage.setItem("od-estudio-tema", valor), tema);
    await p.route("**/*", async r => {
        const req = r.request();
        const { pathname, searchParams: q } = new URL(req.url());
        const json = (valor, status = 200) => r.fulfill({ json: valor, status });
        if (/^\/(js|css|images|binary_files|build)\//.test(pathname)) return r.fulfill({ path: caminhoPublico(pathname) });
        if (pathname === "/favicon.ico") return r.abort();
        if (pathname === base) return r.fulfill({ contentType: "text/html", body: html });
        if (pathname === "/app/consulta/lote/991/status") {
            const final = sim.leituras++ > 0;
            await (final ? sim.fim : sim.parcial).promise;
            sim.etapa = final ? "resultado" : "andamento";
            return json({ ...(final ? lote.final : lote.emCurso), consulta_lote_id: 991 });
        }
        if (pathname === base + "/consultas/lote/991" && req.method() === "GET") {
            sim.detalhes.push(sim.etapa);
            return json(lote[sim.etapa]);
        }
        const path = pathname.slice(base.length);
        if (path === "/lista") {
            if (q.get("modo") === "recentes") {
                await sim.recentes?.promise;
                return json({ casos: sim.casos.slice(0, 4) });
            }
            if (q.get("modo") !== "casos") return json(dados.lista);
            listas.push(Object.fromEntries(q));
            await sim.espera?.promise;
            return json(paginaCasos(sim.casos, q));
        }
        if (path === "/consultas" && q.get("modo") === "familias") {
            const tipo = q.get("tipo_pessoa");
            catalogos.push(tipo);
            if (sim.semOferta) return tipo === "PF" ? json({ message: "Indisponível" }, 503) : json([]);
            return json(catalogo(tipo));
        }
        if (path === "/consultas" && q.get("modo") === "atalhos") {
            return json({ minimo: 10, itens: ["confirmacao_veicular", "titular_telefone"].map(chave =>
                ({ chave, disponivel: true, valor: 2, nome: "Consulta de teste" })) });
        }
        const id = Number(path.split("/").at(-1));
        if (path === "/sincronizar") return json({ mais: false, apos: 0, alterado: false });
        if (path === "/rede") return json({ alvos: [], descobertas: [], cursor: "0.", recente: null, visiveis: null });
        if (path === "/resumo/1") return json({ id: 1, nome: "Cobrança", layout: {}, revisao: 4, fichas: [] });
        if (path === "/resumo/1/ligacoes") return json({
            rede: { raiz: "raiz", nos: [], arestas: [] }, pistas: [], pessoas: {}, fichas: [],
        });
        if (path.startsWith("/ficha/")) return json(dados.ficha[id]);
        if (path.startsWith("/perfil/")) return json(dados.perfil[id]);
        if (path.startsWith("/catalogo/")) return json(dados.catalogoFicha);
        if (pathname === base + "/consultas/alvos") return json(req.postDataJSON().previa ? dados.alvos : dados.confirmada);
        if (path.startsWith("/caso/") && req.method() === "PUT") {
            const body = req.postDataJSON();
            alteracoes.push(body);
            const caso = sim.casos.find(c => c.id === id);
            if (caso.revisao !== body.revisao) return json({}, 409);
            caso.situacao = body.layout.situacao;
            return json({ revisao: ++caso.revisao });
        }
        erros.push("Rota inesperada " + pathname);
        return r.abort();
    });
    const linha = id => p.locator(`tr[data-caso="${id}"]`);
    const passo = id => linha(id).locator(".casoPasso");
    const quadrado = (id, key) => linha(id).locator(`[data-familia="${key}"]`);
    const clicar = async (botao, seletor, valor) => {
        await botao.click();
        const campo = p.locator("dialog.gaveta[open] " + seletor);
        await campo.waitFor();
        if (valor) assert.equal(await campo.inputValue(), valor);
        assert.equal(new URL(p.url()).pathname, base);
        assert.equal(new URL(p.url()).hash, "#casos");
        await p.keyboard.press("Escape");
        await p.locator("dialog.gaveta[open]").waitFor({ state: "detached" });
    };
    const print = async nome => {
        await p.evaluate(() => document.fonts.ready);
        assert.ok(await p.evaluate(() => document.documentElement.scrollWidth <= innerWidth));
        await p.screenshot({ path: `${pasta}/${width}-${tema}-${nome}.png`, animations: "disabled" });
    };

    const ir = hash => p.evaluate(destino => { location.hash = destino; }, hash);
    const esperar = () => { sim.espera = Promise.withResolvers(); };
    const comparar = async (quantidade, capturar = false) => {
        const espera = p.locator("#results[data-esqueleto]");
        await espera.waitFor();
        assert.equal(await espera.locator("tbody tr").count(), quantidade);
        assert.equal(await espera.locator(".casoFontes .es-caixa").count(), 6 * quantidade);
        assert.equal(await p.locator("[data-filtro] .es-barra").count(), 5);
        assert.deepEqual(await espera.locator("thead th").allTextContents(),
            ["Caso", "O Que Já Sabemos", "Último Achado", "Situação", "Próximo Passo"]);
        if (capturar) await print("esqueleto");
        const medir = () => p.locator("#results, .casosTabela tbody tr").evaluateAll(
            els => els.map(el => el.getBoundingClientRect().height));
        const antes = await medir();
        sim.espera.resolve();
        await p.locator("#results:not([aria-busy]) .casoNome").first().waitFor();
        await linha(1).locator(".casoAcoes .casoCusto").waitFor();
        const depois = await medir();
        assert.equal(depois.length, quantidade + 1);
        const diferenca = Math.max(...depois.map((h, i) => Math.abs(h - antes[i])));
        assert.ok(diferenca <= 2, `${width} px, alturas ${antes} para ${depois}`);
        console.log(width, tema, quantidade, "casos, diferença máxima", diferenca, "px");
    };
    esperar();
    for (let id = 7; id <= 20; id++) sim.casos.push({ ...sim.casos[id % 6], id });
    await p.goto("http://localhost" + base + "#casos");
    // O cursor começa em (0, 0), que abre o menu lateral no desktop.
    await p.mouse.move(width - 2, 2);
    await comparar(20);
    assert.deepEqual(catalogos.sort(), ["PF", "PJ"]);
    // No celular, Tab partindo do nome no fim da tela rola até os quadrados.
    // A dica precisa acompanhar o foco depois dessa rolagem automática.
    const nomeNoLimite = linha(19).locator(".casoNome");
    await nomeNoLimite.focus();
    await nomeNoLimite.evaluate(el => el.scrollIntoView({ block: "end" }));
    await p.keyboard.press("Tab");
    await p.evaluate(() => new Promise(ok => requestAnimationFrame(() => requestAnimationFrame(ok))));
    assert.ok(await quadrado(19, "localizar").evaluate(el => el.matches(":focus-visible")));
    assert.ok(await linha(19).locator(".casoDica:popover-open").isVisible(), "Dica no fim da tela");
    await p.keyboard.press("Escape");
    await p.evaluate(() => window.scrollTo(0, 0));
    sim.casos = exemplos();
    await p.selectOption("#ordemCasos", "recentes");
    await p.waitForFunction(() => document.querySelectorAll("tr[data-caso]").length === 6);
    await p.selectOption("#ordemCasos", "acao");
    await linha(1).locator(".casoNome").focus();
    await p.keyboard.press("/");
    await p.locator("#caseSearch:focus").waitFor();
    await p.keyboard.type("n/");
    assert.equal(await p.inputValue("#caseSearch"), "n/");
    assert.equal(await p.locator("dialog[open] #alvoValor").count(), 0);
    await p.fill("#caseSearch", "");
    await p.waitForRequest(r => r.url().includes("modo=casos"));
    await p.locator("#results:not([aria-busy]) .casoNome").first().waitFor();
    await p.keyboard.press("ArrowDown");
    await linha(1).locator(".casoNome:focus-visible").waitFor();
    await p.keyboard.press("ArrowDown");
    await linha(2).locator(".casoNome:focus-visible").waitFor();
    await conferirCor(linha(2), "var(--tint)", "backgroundColor");
    await p.keyboard.press("ArrowUp");
    await linha(1).locator(".casoNome:focus-visible").waitFor();
    await p.keyboard.press("n");
    // Novo Caso abre a gaveta única de Adicionar (#781), com a mesma tecla.
    const fechar = p.locator('dialog.gaveta[open]:has(.alvoUnica) [data-a="close"]');
    assert.equal(await p.locator("dialog.gaveta[open] h2").innerText(), "Novo Caso");
    await fechar.focus();
    await p.keyboard.press("/");
    await p.keyboard.press("n");
    assert.ok(await fechar.evaluate(el => el.matches(":focus")));
    await p.keyboard.press("Escape");
    await p.locator("dialog[open]").waitFor({ state: "detached" });
    await p.keyboard.press("Enter");
    await p.waitForURL("**/estudio#resumo/1");
    await p.locator(".caseTitle").waitFor();
    const anexar = p.locator("[data-act=attach]");
    // Até aqui a navegação usou o teclado. Fora do menu, o ponteiro não cobre o botão ao trocar de tela.
    if (width > 760) await p.mouse.move(width - 2, 2);
    await anexar.click();
    await p.fill("#findPerson", "Marina");
    await p.click("dialog[open] [data-act=new]");
    assert.equal(await p.locator("dialog[open]").count(), 1);
    assert.equal(await p.inputValue("dialog[open] #alvoValor"), "Marina");
    await p.click('dialog[open] [data-a="back"]');
    assert.equal(await p.inputValue("#findPerson"), "Marina");
    await p.keyboard.press("Escape");
    await p.locator("dialog[open]").waitFor({ state: "detached" });
    assert.ok(await anexar.evaluate(el => document.activeElement === el));
    catalogos.length = 0;
    esperar();
    await ir("casos");
    await comparar(6, true);
    await linha(1).locator(".casoAcoes .casoCusto").waitFor();
    assert.equal(await linha(1).locator(".casoAcoes .casoCusto").innerText(), "Na Cota");
    assert.match(await linha(2).locator(".casoAcoes .casoCusto").innerText(), /R\$\s*9,90/);
    assert.deepEqual(catalogos.sort(), ["PF", "PJ"]);
    assert.deepEqual(await p.locator(".casoPasso").evaluateAll(els => els.map(el => el.textContent.trim())), [
        "Ver Processos", "Localizar", "Escolher a Pessoa", "Identificar Dono", "Ver o Que Chegou", "Abrir Caso",
    ]);
    for (const i of [3, 5, 6]) assert.equal(await passo(i).getAttribute("href"), "#resumo/" + i);
    assert.equal(await linha(1).locator(".casoAchado b").innerText(), endereco);
    assert.equal(await linha(1).locator(".casoAchado time").innerText(), "há 2 h");
    assert.deepEqual(await linha(1).locator("[data-familia]").evaluateAll(els => els.map(el => el.dataset.familia)), familias);
    assert.deepEqual(await linha(1).locator("[data-cobertura]").evaluateAll(els => els.map(el => el.dataset.cobertura)),
        ["achou", "nada", "achou", "achou", "pendente", "pendente"]);
    assert.equal(await quadrado(2, "processos").getAttribute("data-cobertura"), "achou");
    assert.equal(await quadrado(2, "certidoes").getAttribute("data-cobertura"), "nada");
    for (const i of [3, 4]) {
        assert.equal(await linha(i).locator(".casoFonte[data-cobertura=pendente]").count(), 6);
        assert.equal(await linha(i).locator(".casoFontes :is(button, a, [tabindex])").count(), 0);
    }
    const achou = quadrado(1, "localizar");
    const nada = quadrado(1, "bens");
    const consultar = quadrado(1, "processos");
    await conferirCor(achou, "var(--icone-bloco)");
    await conferirCor(achou, "var(--icone-bloco-fundo)", "backgroundColor");
    await conferirCor(nada, "var(--icone)");
    await conferirCor(consultar, "var(--icone)");
    await conferirCor(linha(1).locator(".casoEtiqueta"), "var(--ink)");
    await conferirCor(linha(1).locator(".casoEtiqueta"), "var(--icone-fundo)", "backgroundColor");
    await print("lista");
    await linha(1).locator(".casoNome").focus();
    await p.keyboard.press("Tab");
    assert.ok(await achou.evaluate(el => el.matches(":focus-visible")));
    const dica = p.locator(".casoDica:popover-open");
    assert.deepEqual((await dica.innerText()).split("\n"), ["Onde Está", endereco, "Abrir na Ficha"]);
    await print("dica");
    await p.keyboard.press("Escape");
    assert.equal(await dica.count(), 0);
    await consultar.hover();
    assert.match(await dica.innerText(), /Processos\nNão Consultado\nConsultar, Na Cota/);
    await clicar(consultar, '[data-fonte="busca_processual_nacional"]');
    await clicar(passo(1), '[data-fonte="busca_processual_nacional"]');
    await clicar(passo(4), "#direct #sp", "BRA2E19");
    sim.casos.push({
        id: 7, nome: "Titular", alvo_tipo: "telefone", telefone: "31998124410",
        situacao: "andamento", updated_at: antes(1), fontes: [],
    });
    await p.selectOption("#ordemCasos", "recentes");
    await linha(7).waitFor();
    assert.equal(listas.at(-1).ordem, "recentes");
    assert.equal(await p.locator("tr[data-caso]").first().getAttribute("data-caso"), "7");
    assert.equal(await passo(7).innerText(), "Identificar Titular");
    await clicar(passo(7), "#direct #sp", "(31) 99812-4410");

    // Reabrir um caso com as seis famílias consultadas oferece a ficha.
    const alterar = async (id, texto) => {
        await linha(id).locator(".casoMais").click();
        await linha(id).getByRole("button", { name: texto, exact: true }).click();
    };
    await alterar(6, "Reabrir");
    await linha(6).locator('[data-estado="andamento"]').waitFor();
    assert.deepEqual(alteracoes.at(-1), { revisao: 4, resumo: true, layout: { situacao: "andamento" } });
    assert.equal(await passo(6).innerText(), "Abrir Ficha");
    assert.equal(await passo(6).getAttribute("href"), "#perfil/65");
    await alterar(6, "Marcar como Concluído");
    await linha(6).locator('[data-estado="concluido"]').waitFor();
    assert.deepEqual(alteracoes.at(-1), { revisao: 5, resumo: true, layout: { situacao: "concluido" } });
    // Outra janela alterou o caso depois da resposta da lista.
    Object.assign(sim.casos[1], { situacao: "andamento", revisao: 11 });
    await alterar(2, "Marcar como Concluído");
    await linha(2).locator('[data-estado="andamento"]').waitFor();
    assert.match(await p.innerText("#toast"), /outra janela/);
    assert.equal(await linha(2).locator("[data-alterar]").getAttribute("data-revisao"), "11");
    assert.deepEqual(catalogos.sort(), ["PF", "PJ"]);
    assert.equal(await nada.getAttribute("href"), "#perfil/" + marina.id);
    await achou.click();
    await p.waitForURL("**/estudio#perfil/" + marina.id);
    await p.locator(".pfIdentity").waitFor();
    // A própria pílula retoma um lote simulado. Liberamos uma parcial e o
    // encerramento separadamente para detectar reordenação ou polling extra.
    async function retomar() {
        Object.assign(sim, { leituras: 0, detalhes: [], parcial: Promise.withResolvers(), fim: Promise.withResolvers() });
        await p.evaluate(pessoaId => {
            sessionStorage.setItem("estudio:lote:" + document.body.dataset.account + ":991", JSON.stringify({
                id: 991, pessoaId, familia: "dividas", titulo: "Dívidas", simbolo: "wallet",
                inicio: Date.now(), fontes: ["Protestos", "PGFN", "CND Federal"],
            }));
            history.replaceState(null, "", "#casos");
        }, pedro.id);
        await p.reload();
        await p.locator("#results:not([aria-busy]) tr[data-caso]").first().waitFor();
    }
    sim.casos = exemplos();
    await retomar();
    const ordem = () => p.locator("tr[data-caso]").evaluateAll(linhas => linhas.map(l => Number(l.dataset.caso)));
    const previa = await ordem();
    const qtd = listas.length;
    assert.equal(await linha(5).locator(".casoEstado b").innerText(), "Consultando 1 de 3");
    sim.parcial.resolve();
    await linha(5).locator("progress[value='2']").waitFor();
    assert.equal(await linha(5).locator(".casoEstado b").innerText(), "Consultando 2 de 3");
    assert.equal(await linha(5).locator(".casoEstado span").innerText(), "Falta CND Federal (Receita/PGFN)");
    const [novo] = sim.casos.splice(4, 1);
    sim.casos.unshift({ ...novo, situacao: "novidade", andamento: null });
    sim.fim.resolve();
    const aviso = p.locator(".casosAviso");
    await aviso.waitFor();
    assert.match(await aviso.innerText(), /1 Caso com Novidade: Pedro Lima terminou de consultar/);
    assert.deepEqual(await ordem(), previa);
    assert.equal(listas.length, qtd);
    assert.equal(sim.leituras, 2);
    assert.deepEqual(sim.detalhes, ["andamento", "resultado"]);
    await print("aviso");
    await aviso.getByRole("button", { name: "Mostrar" }).click();
    await aviso.waitFor({ state: "hidden" });
    assert.deepEqual(await ordem(), [5, 1, 2, 3, 4, 6]);
    assert.equal(listas.length, qtd + 1);

    if (tema === "light") {
        sim.casos = Array.from({ length: 22 }, (_, i) => ({ ...novo, id: i + 1,
            ficha_id: i < 20 ? i + 100 : pedro.id }));
        await retomar();
        await p.click("[data-filtro=consultando]");
        await p.locator("#results:not([aria-busy]) od-paginacao").waitFor();
        await p.getByLabel("Página", { exact: true }).selectOption("2");
        await linha(22).waitFor();
        sim.parcial.resolve();
        sim.fim.resolve();
        await aviso.waitFor();
        assert.match(await aviso.innerText(), /2 Casos com Novidade/);
        assert.deepEqual(sim.detalhes, ["andamento", "resultado"]);
        await aviso.locator("button").click();
        await aviso.waitFor({ state: "hidden" });
        assert.equal(listas.at(-1).page, "2");
        assert.equal(listas.at(-1).situacao, "consultando");
        assert.deepEqual(await ordem(), [21, 22]);
    }
    // Um filtro vazio permite recomeçar a busca. Só uma conta sem casos
    // mostra a mesma entrada de alvos e de objetivos do Início.
    sim.casos = exemplos();
    await p.evaluate(() => sessionStorage.removeItem("estudio:lote:" + document.body.dataset.account + ":991"));
    await p.reload();
    await linha(1).waitFor();
    await p.fill("#caseSearch", "Marina");
    await p.click("[data-filtro=concluido]");
    const vazio = p.locator(".casosVazio");
    await vazio.waitFor();
    assert.match(await vazio.innerText(), /Nenhum caso neste filtro\./);
    assert.equal(await p.locator("#quick").count(), 0);
    await print("filtro");
    await p.getByRole("button", { name: "Limpar Filtros" }).click();
    await linha(1).waitFor();
    assert.equal(await p.inputValue("#caseSearch"), "");
    assert.equal(await p.getAttribute("[data-filtro=todos]", "aria-pressed"), "true");
    assert.deepEqual(await ordem(), [1, 2, 3, 4, 5, 6]);

    sim.casos = [];
    await p.reload();
    await p.locator("#quick #target").waitFor();
    assert.equal(await p.innerText(".casosInicio h2"), "Quem você quer investigar?");
    assert.equal(await p.locator(".casosTabela, .casosVazio, #caseSearch:visible").count(), 0);
    const objetivos = () => p.locator(".goals [data-goal]").evaluateAll(els => els.map(el => el.dataset.goal));
    assert.deepEqual(await objetivos(), [...familias, "rural"]);
    await print("vazia");
    await p.fill("#target", "529.982.24");
    await clicar(p.getByRole("button", { name: "Adicionar Alvo", exact: true }), "#alvoValor", "529.982.24");
    await p.fill("#target", "Marina");
    await clicar(p.locator(".goals [data-goal=bens]"), "#findPerson", "Marina");

    const recentes = exemplos();
    sim.casos = [recentes[0], recentes[1], recentes[3], {
        id: 7, alvo_tipo: "telefone", telefone: "31998124410", updated_at: antes(5),
    }];
    sim.recentes = Promise.withResolvers();
    await ir("inicio");
    // No celular o Início não mostra Casos Recentes: a lista existe, mas fica fora da tela.
    const recentesEspera = p.locator("#recent[data-esqueleto] .es-linha");
    const estado = width > 760 ? "visible" : "attached";
    await recentesEspera.first().waitFor({ state: estado });
    assert.equal(await recentesEspera.count(), 4);
    const reservado = (await p.locator("#recent").boundingBox())?.height;
    sim.recentes.resolve();
    await p.locator("#recent:not([aria-busy]) a").first().waitFor({ state: estado });
    const carregado = (await p.locator("#recent").boundingBox())?.height;
    if (width > 760) assert.ok(Math.abs(reservado - carregado) <= 2, `Recentes: ${reservado} para ${carregado}`);
    else assert.equal(await p.locator("#recent").isVisible(), false);
    assert.deepEqual(await p.locator("#recent .casoAvatar").evaluateAll(els => els.map(el => el.dataset.tipo)),
        ["PF", "PJ", "veiculo", "telefone"]);
    assert.deepEqual(await objetivos(), [...familias, "rural"]);
    // Sem preço autorizado, tanto a dica quanto o próximo passo omitem o custo.
    sim.semOferta = true;
    catalogos.length = 0;
    const respostas = ["PF", "PJ"].map(tipo => p.waitForResponse(r =>
        r.url().endsWith("/consultas?modo=familias&tipo_pessoa=" + tipo)));
    await ir("casos");
    await Promise.all(respostas);
    await linha(1).waitFor();
    await quadrado(1, "processos").focus();
    assert.equal(await p.locator(".casoDica:popover-open strong").innerText(), "Consultar");
    assert.equal(await p.locator(".casoCusto:visible").count(), 0);
    assert.deepEqual(catalogos.sort(), ["PF", "PJ"]);
    // Um caso anterior do mesmo documento é reaberto pelo ID, sem criar outro: a gaveta única
    // manda só o documento e o servidor devolve o caso mais recente dele, com `reaberto`.
    const anterior = { id: 12, nome: "Cobrança", alvo_tipo: "documento", alvo_documento: empresa.documento };
    await p.route("**/estudio/alvos/previa", r => r.fulfill({ json: {
        tipo: "cnpj", existente: { id: empresa.id, nome: empresa.nome, documento: empresa.documento, casos: 2 },
    } }));
    const raiz = { id: "pj_" + empresa.documento, rotulo: empresa.nome, documento: empresa.documento, tipo_pessoa: "PJ", estado: "raiz" };
    await p.route("**/estudio/novo", r => r.fulfill({ json: {
        ...anterior, rede: { raiz: raiz.id, nos: [raiz], arestas: [] }, pessoas: { alvo: empresa.id },
        pistas: [], historico: [], layout: {}, revisao: 0, reaberto: true,
    } }));
    await p.click("#studioActions [data-act=new]");
    await p.fill("dialog[open] #alvoValor", empresa.documento);
    const ja = p.locator("dialog[open] .alvoUnica .para");
    await ja.waitFor();
    assert.match(await ja.innerText(), /Já Está nas Suas Pessoas/);
    assert.match(await p.innerText("dialog[open] .alvoUnica .dados"), /Em 2 Casos/);
    const abrirCaso = p.locator("dialog[open] .pe .alvoPrincipal");
    assert.equal(await abrirCaso.innerText(), "Abrir Caso com Esta Ficha");
    const pedido = p.waitForRequest(req => req.url().endsWith("/estudio/novo"));
    await abrirCaso.click();
    const enviado = await pedido;
    assert.equal(enviado.method(), "POST");
    assert.equal(enviado.postDataJSON().documento, empresa.documento);
    await p.waitForURL("**/estudio#caso/12");
    await p.locator("dialog.gaveta[open]").waitFor({ state: "detached" });
    // O quadro abre com o caso devolvido, sem buscar de novo nem pedir outro caso.
    await p.waitForFunction(() => /Cobrança/.test(document.querySelector("#studioHeading")?.textContent || ""));
    assert.deepEqual(erros, []);
    await p.close();
    console.log(width, tema, "Casos, famílias, custos, dicas e destinos OK");
}

try {
    for (const width of [390, 1440]) for (const tema of ["light", "dark"]) await cenario(width, tema);
} finally {
    await browser.close();
}
