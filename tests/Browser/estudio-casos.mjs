import { larguras, temas } from "./cenarios.mjs";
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
            ultimo_achado: achado && { chave: achado.chave, rotulo, valor: achado.resumo, data: achado.data,
                selo: { estado: "achou", numero: "3", texto: "Contatos", icone: "telefone" } },
        };
    }
    return [
        { id: 1, nome: "Cobrança", tarefa: "Avaliar a doação da matrícula 18.733", situacao: "novidade", pessoas: 1, ...pessoa(marina, [
            fonte("cadastro_quod", endereco), fonte("ofac_sancoes"), fonte("pesquisa_previa_bens"), fonte("pgfn_devedores"),
            fonte("cadin_nacional", "Registro na Fazenda Nacional", 126), fonte("participacao_societaria", "Comercial Lima LTDA"),
        ], "Endereço Mais Recente") },
        { id: 2, nome: "Fornecedor", situacao: "novidade", pessoas: 3, ...pessoa(empresa, [
            fonte("tjmg_eproc_primeiro_grau", processo, 180), fonte("cadastro", "Pedro Lima, administrador"), fonte("cndt"),
        ], "Processo") },
        { id: 3, nome: "Busca por Nome", situacao: "parado", dias_parado: 12, alvo_tipo: "nome", alvo_nome: "Otávio Bastos Linhares" },
        { id: 4, nome: "Veículo", situacao: "parado", dias_parado: 9, alvo_tipo: "placa", placa: "BRA2E19" },
        { id: 5, nome: "Localizar", situacao: "consultando", pessoas: 1, ...pessoa(pedro, [
            fonte("participacao_societaria", "Horizonte Serviços LTDA, Sorocaba/SP", 2160),
        ], "Participação Societária"), andamento: { feitas: 1, total: 3, faltam: ["Protestos", "PGFN"] } },
        { id: 6, nome: "Due Diligence", situacao: "concluido", pessoas: 2, ...pessoa({
            id: 65, nome: "Mercado Bom Preço LTDA", documento: "11222333000181",
        }, [fonte("cnd_federal", certidao, 4250), fonte("cadastro_quod", endereco), fonte("cadastro", "João Souza"),
            fonte("protestos"), fonte("busca_processual_nacional"), fonte("historico_veicular")], "Certidão") },
    ].map(c => ({ revisao: 4, fontes: [], ...c, updated_at: antes(1440 * (c.dias_parado || c.id)) }));
}

// Contraste WCAG entre o texto e o primeiro fundo opaco do elemento para cima.
async function contraste(elemento) {
    return elemento.evaluate(async el => {
        await Promise.allSettled(el.getAnimations().map(a => a.finished));
        const canal = c => (c /= 255) <= 0.03928 ? c / 12.92 : ((c + 0.055) / 1.055) ** 2.4;
        const luz = cor => {
            const tela = document.createElement("canvas").getContext("2d");
            tela.fillStyle = cor;
            tela.fillRect(0, 0, 1, 1);
            const [r, g, b] = tela.getImageData(0, 0, 1, 1).data;
            return 0.2126 * canal(r) + 0.7152 * canal(g) + 0.0722 * canal(b);
        };
        let fundo = el;
        while (fundo && /^(transparent|rgba\(.*, 0\))$/.test(getComputedStyle(fundo).backgroundColor)) fundo = fundo.parentElement;
        const [a, b] = [luz(getComputedStyle(el).color), luz(getComputedStyle(fundo || document.body).backgroundColor)]
            .sort((x, y) => y - x);
        return Math.round((a + 0.05) / (b + 0.05) * 100) / 100;
    });
}

const browser = await chromium.launch({ executablePath: process.env.CHROMIUM_PATH });
async function cenario(width, tema) {
    const height = width === 390 ? 844 : 900;
    const celular = width <= 760;
    const p = await browser.newPage({ viewport: { width, height }, hasTouch: celular, reducedMotion: "reduce" });
    p.setDefaultTimeout(10000);
    const erros = [], catalogos = [], listas = [], quadros = [];
    const sim = { casos: exemplos(), gerir: [] };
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
            if (q.get("modo") !== "casos") return json(dados.lista);
            listas.push(Object.fromEntries(q));
            await sim.espera?.promise;
            return json(paginaCasos(sim.casos, q));
        }
        // A lista não consulta mais o catálogo. Só a gaveta de Adicionar e o Quadro o pedem.
        if (path === "/consultas" && q.get("modo") === "familias") {
            catalogos.push(q.get("tipo_pessoa"));
            return json(structuredClone(dados.catalogo[q.get("tipo_pessoa")]));
        }
        if (path === "/consultas" && q.get("modo") === "atalhos") {
            return json({ minimo: 10, itens: ["confirmacao_veicular", "titular_telefone"].map(chave =>
                ({ chave, disponivel: true, valor: 2, nome: "Consulta de teste" })) });
        }
        const id = Number(path.split("/").at(-1));
        if (path === "/sincronizar") return json({ mais: false, apos: 0, alterado: false });
        if (path === "/inicio") {
            await sim.recentes?.promise;
            const casos = sim.casos.slice(0, 3).map(c => ({ ...c, estado: "Em Andamento" }));
            return json({ casos, voltar: casos, mudancas: [], atalhos: {} });
        }
        if (path === "/resumo/1") return json({ id: 1, nome: "Cobrança", layout: {}, revisao: 4, fichas: [], ...sim.resumo });
        // Arquivar, Desarquivar e Definir Responsável, como EstudioController::gerir.
        if (/^\/caso\/\d+$/.test(path) && req.method() === "PATCH") {
            const pedido = req.postDataJSON();
            sim.gerir.push({ id, ...pedido });
            const caso = sim.casos.find(c => c.id === id);
            if ("arquivado" in pedido && caso) Object.assign(caso, pedido.arquivado
                ? { arquivado: true, situacao: "arquivado" } : { arquivado: false, situacao: "andamento" });
            const membro = sim.resumo?.membros?.find(m => m.id === pedido.responsavel);
            if (membro) sim.resumo.responsavel = membro;
            return json({ arquivado: pedido.arquivado ? antes(0) : null, ...(sim.resumo?.membros ? sim.resumo : {}) });
        }
        if (path === "/resumo/1/ligacoes") return json({
            rede: { raiz: "raiz", nos: [], arestas: [] }, pistas: [], pessoas: {}, fichas: [],
        });
        // O Quadro aberto pela lista. Basta a raiz para conferir o destino.
        if (/^\/caso\/\d+$/.test(path) && req.method() === "POST") {
            quadros.push(id);
            const caso = sim.casos.find(c => c.id === id) || { nome: "Caso" };
            const raiz = { id: "raiz", rotulo: caso.nome_ficha || caso.alvo_nome || caso.placa || caso.nome,
                documento: caso.alvo_documento, tipo_pessoa: caso.alvo_documento?.length === 14 ? "PJ" : "PF", estado: "raiz" };
            return json({ id, nome: caso.nome, rede: { raiz: raiz.id, nos: [raiz], arestas: [] },
                pessoas: dados.ficha[caso.ficha_id] ? { raiz: caso.ficha_id } : {}, pistas: [], historico: [], layout: {}, revisao: 0 });
        }
        if (path.startsWith("/ficha/")) return json(dados.ficha[id]);
        if (path.startsWith("/perfil/")) return json(dados.perfil[id]);
        if (path.startsWith("/catalogo/")) return json(dados.catalogoFicha);
        if (pathname === base + "/consultas/alvos") return json(req.postDataJSON().previa ? dados.alvos : dados.confirmada);
        // O básico da ficha tem teste próprio: estudio-ficha-identidade.mjs.
        if (/\/alvos\/\d+\/identidade$/.test(pathname)) return json({ falta: [] });
        erros.push("Rota inesperada " + req.method() + " " + pathname);
        return r.abort();
    });
    const linha = id => p.locator(`tr[data-caso="${id}"]`);
    const quadrado = (id, key) => linha(id).locator(`[data-familia="${key}"]`);
    const previaDe = id => p.locator(`tr[data-previa="${id}"]`);
    const quadro = id => previaDe(id).locator(".casoQuadro");
    const verFicha = id => previaDe(id).locator(".casoVerFicha");
    const verResumo = id => previaDe(id).locator(".casoVerResumo");
    const mais = id => linha(id).locator(".casoMais");
    const abrirPrevia = async id => {
        if (!await previaDe(id).count()) await mais(id).click();
        await previaDe(id).waitFor();
    };
    const pessoaDa = id => linha(id).locator(".casoPessoa");
    const print = async nome => {
        await p.evaluate(() => document.fonts.ready);
        assert.ok(await p.evaluate(() => document.documentElement.scrollWidth <= innerWidth));
        await p.screenshot({ path: `${pasta}/${width}-${tema}-${nome}.png`, animations: "disabled" });
    };

    const ir = hash => p.evaluate(destino => { location.hash = destino; }, hash);
    const pronta = () => p.locator("#results:not([aria-busy]) tr[data-caso]").first().waitFor();
    const voltar = async () => {
        await ir("casos");
        await pronta();
        await p.mouse.move(width - 2, 2);
    };
    // Rótulo em cima do dado, numa linha só, e nenhum texto novo abaixo de 14 px.
    // O valor do achado segue a regra da coluna de hoje: até duas linhas, sem corte.
    const conferirDado = async (alvo, rotulo, valor, linhasValor = 1) => {
        const [r, v] = await alvo.locator(":scope > *").evaluateAll(els => els.map(el => {
            const caixa = el.getBoundingClientRect();
            const estilo = getComputedStyle(el);
            return { texto: el.innerText, y: caixa.y, h: caixa.height, linha: parseFloat(estilo.lineHeight), fonte: parseFloat(estilo.fontSize),
                cortado: el.scrollWidth > el.clientWidth + 1 };
        }));
        assert.deepEqual([r.texto, v.texto], [rotulo, valor]);
        assert.ok(r.y + r.h <= v.y + 1, `${rotulo} em cima de ${valor}`);
        assert.ok(r.h <= r.linha * 1.5 && !r.cortado, `${rotulo}: uma linha, sem corte`);
        assert.ok(v.h <= v.linha * (linhasValor + 0.5) && v.texto === valor, `${valor}: até ${linhasValor} linha(s), sem corte`);
        assert.ok(v.fonte >= 14, `${valor}: ${v.fonte} px`);
    };
    const fonteMinima = async seletor => {
        const menores = await p.locator(seletor).evaluateAll(els => els.flatMap(el => [el, ...el.querySelectorAll("*")])
            .filter(el => el.checkVisibility() && [...el.childNodes].some(n => n.nodeType === 3 && n.textContent.trim()))
            .map(el => [el.textContent.trim().slice(0, 30), parseFloat(getComputedStyle(el).fontSize)]).filter(([, f]) => f < 14));
        assert.deepEqual(menores, [], `${seletor} abaixo de 14 px`);
    };
    // Cada texto numa linha só: as caixas do texto têm um único topo.
    const umaLinha = async seletor => {
        const quebrados = await p.locator(seletor).evaluateAll(els => els.filter(el => el.checkVisibility()).filter(el => {
            const andar = document.createTreeWalker(el, NodeFilter.SHOW_TEXT);
            const topos = new Set();
            while (andar.nextNode()) {
                if (!andar.currentNode.textContent.trim()) continue;
                const faixa = document.createRange();
                faixa.selectNodeContents(andar.currentNode);
                for (const caixa of faixa.getClientRects()) if (caixa.width > 1) topos.add(Math.round(caixa.bottom / 4));
            }
            return topos.size > 1;
        }).map(el => el.textContent.trim()));
        assert.deepEqual(quebrados, [], `${seletor} quebrando linha`);
    };

    // Segunda entrega (24/12): Achado na Busca, Responsável e Meus Casos, Arquivados e o aviso de caso repetido.
    async function segundaEntrega() {
        sim.casos = exemplos();
        for (const c of sim.casos) c.responsavel = { id: 1, nome: "Felipe Souza" };
        sim.casos[1].responsavel = { id: 9, nome: "Bruna Costa" };
        sim.casos.push({ ...exemplos()[4], id: 8, nome: "Contrato Antigo", situacao: "arquivado", arquivado: true,
            andamento: null, responsavel: { id: 1, nome: "Felipe Souza" } });
        sim.casos[0].achados_busca = [{ chave: "cadastro_quod", valor: endereco }];
        sim.casos[5].achados_busca = [{ chave: "cadastro", valor: "Rua das Acácias, 1.200, Sorocaba/SP" }];
        await ir("casos");
        await pronta();
        const filtrosVisiveis = () => p.locator("[data-filtro]:visible").evaluateAll(els => els.map(el => el.firstChild.textContent));
        assert.deepEqual(await filtrosVisiveis(),
            ["Todos", "Meus Casos", "Com Novidade", "Consultando", "Parados", "Concluídos", "Arquivados"]);
        assert.equal(await p.innerText("[data-filtro=meus] span"), "5");
        assert.equal(await p.innerText("[data-filtro=arquivados] span"), "1");
        assert.equal(await p.innerText("[data-filtro=todos] span"), "6");
        assert.equal(await linha(8).count(), 0, "O arquivado sai da lista padrão");
        await conferirDado(linha(2).locator(".casoResponsavel"), "Responsável", "Bruna Costa");
        await conferirDado(linha(1).locator(".casoResponsavel"), "Responsável", "Felipe Souza");
        await umaLinha("[data-filtro]");
        // Meus Casos: os casos sem outro Responsável.
        await p.click("[data-filtro=meus]");
        await p.waitForFunction(() => !document.querySelector('tr[data-caso="2"]') && document.querySelector('tr[data-caso="1"]'));
        assert.equal(listas.at(-1).situacao, "meus");
        assert.equal(await p.locator("tr[data-caso]").count(), 5);
        await p.evaluate(() => window.scrollTo(0, 0));
        await print("meus-casos");
        // Arquivados: o caso continua inteiro, com Desarquivar na própria linha.
        await p.click("[data-filtro=arquivados]");
        await linha(8).waitFor();
        assert.equal(await p.locator("tr[data-caso]").count(), 1);
        assert.equal(await linha(8).locator(".casoEstado b").innerText(), "Arquivado");
        assert.equal(await linha(8).locator(".casoNovo").count(), 0);
        const desarquivar = linha(8).getByRole("button", { name: "Desarquivar" });
        await conferirCor(desarquivar, "var(--blue)");
        await fonteMinima("tr[data-caso='8'] .casoDesarquivar");
        await umaLinha("tr[data-caso='8'] .casoEstado > *");
        await print("arquivados");
        await desarquivar.click();
        const aviso = p.locator("#toast:not([hidden])");
        await aviso.waitFor();
        assert.deepEqual(sim.gerir.at(-1), { id: 8, arquivado: false });
        assert.equal(new URL(p.url()).hash, "#casos", "Desarquivar não abre o Quadro");
        assert.match(await aviso.innerText(), /Caso desarquivado\s*Desfazer/);
        await p.locator("#results:not([aria-busy])").waitFor();
        assert.equal(await p.locator("[data-filtro=arquivados]:visible").count(), 1, "O filtro escolhido continua à vista");
        await fonteMinima("#toast");
        await umaLinha("#toast");
        await print("toast");
        await aviso.getByRole("button", { name: "Desfazer" }).click();
        await linha(8).waitFor();
        assert.deepEqual(sim.gerir.at(-1), { id: 8, arquivado: true });
        // Busca pelo que foi achado: o caso entra pelo endereço e a linha diz o que casou.
        await p.click("[data-filtro=todos]");
        await p.fill("#caseSearch", "Acácias");
        await p.waitForFunction(() => document.querySelectorAll("tr[data-caso]").length === 2);
        assert.deepEqual(await p.locator("tr[data-caso]").evaluateAll(els => els.map(el => Number(el.dataset.caso))), [1, 6]);
        await conferirDado(linha(1).locator(".casoAchadoTexto"), "Achado na Busca", endereco, 2);
        assert.ok(await linha(1).locator(".casoAchadoTexto > b").evaluate(el => el.scrollHeight <= el.clientHeight + 1), "Endereço inteiro");
        assert.equal(await linha(6).locator(".casoAchado[data-busca] b").innerText(), "Rua das Acácias, 1.200, Sorocaba/SP");
        assert.equal(await linha(1).locator(".casoAchado time").count(), 0);
        await p.evaluate(() => window.scrollTo(0, 0));
        await print("busca-endereco");
        // Quem casa pelo nome mostra o último achado de sempre.
        await p.fill("#caseSearch", "Marina");
        await p.waitForFunction(() => !document.querySelector(".casoAchado[data-busca]") && document.querySelector('tr[data-caso="1"]'));
        await p.fill("#caseSearch", "");
        await pronta();

        // Resumo: Mais Ações com Definir Responsável e Arquivar Caso, e o aviso com Desfazer.
        sim.resumo = { membros: [{ id: 1, nome: "Felipe Souza" }, { id: 9, nome: "Bruna Costa" }], responsavel: { id: 1, nome: "Felipe Souza" } };
        await ir("resumo/1");
        await p.locator("#rsmTitulo").waitFor();
        const menu = p.locator(".rsmTopo .odAcoes");
        await menu.locator("summary").click();
        const itens = menu.locator("button.odAcao");
        const nomes = menu.locator("button.odAcao b");
        assert.deepEqual(await nomes.allInnerTexts(), ["Definir Responsável", "Arquivar Caso"]);
        await fonteMinima(".odAcoesLista");
        await umaLinha(".odAcoesLista .odAcao b");
        // O menu abre inteiro dentro da tela, também no celular.
        const caixaMenu = await menu.locator(".odAcoesLista").boundingBox();
        assert.ok(caixaMenu.x >= 0 && caixaMenu.x + caixaMenu.width <= width, `Menu fora da tela: ${JSON.stringify(caixaMenu)}`);
        const [abas, mais] = await Promise.all([p.locator(".rsmAbas").boundingBox(), menu.locator("summary").boundingBox()]);
        assert.ok(Math.abs(mais.y - abas.y) < abas.height, "O menu fica na linha das abas");
        await print("menu");
        await p.keyboard.press("Escape");
        assert.equal(await menu.evaluate(el => el.open), false);
        await menu.locator("summary").click();
        await itens.filter({ hasText: "Arquivar Caso" }).click();
        await aviso.waitFor();
        assert.match(await aviso.innerText(), /Caso arquivado\s*Desfazer/);
        assert.deepEqual(sim.gerir.at(-1), { id: 1, arquivado: true });
        assert.equal(await p.locator(".rsmMeta .rsmSelo").innerText(), "Arquivado");
        assert.equal(new URL(p.url()).hash, "#resumo/1", "Arquivar não fecha o caso");
        await aviso.getByRole("button", { name: "Desfazer" }).click();
        await p.locator(".rsmMeta .rsmSelo").waitFor({ state: "detached" });
        assert.deepEqual(sim.gerir.at(-1), { id: 1, arquivado: false });
        await menu.locator("summary").click();
        await itens.filter({ hasText: "Definir Responsável" }).click();
        const escolha = p.locator("dialog[open] #responsavelCaso");
        await escolha.waitFor();
        assert.deepEqual(await escolha.locator("button").allInnerTexts(), ["Felipe Souza", "Bruna Costa"]);
        assert.equal(await escolha.locator("[aria-pressed=true]").innerText(), "Felipe Souza");
        await escolha.getByRole("button", { name: "Bruna Costa" }).click();
        await p.click("dialog[open] [data-act=salvarResponsavel]");
        await p.locator("dialog[open]").waitFor({ state: "detached" });
        assert.deepEqual(sim.gerir.at(-1), { id: 1, responsavel: 9 });
        assert.match(await aviso.innerText(), /Responsável: Bruna Costa/);
        // Sem outro membro na conta, o menu só arquiva.
        sim.resumo = {};
        await ir("casos");
        await pronta();
        await ir("resumo/1");
        await p.locator("#rsmTitulo").waitFor();
        await menu.locator("summary").click();
        assert.deepEqual(await nomes.allInnerTexts(), ["Arquivar Caso"]);
        await p.keyboard.press("Escape");

        // Aviso de caso repetido, dentro da mesma gaveta, sem modal novo.
        await ir("casos");
        await pronta();
        const casoAberto = { id: 1, nome: "Cobrança", pessoa: marina.nome,
            ultimo_achado: { chave: "cadastro_quod", rotulo: "Endereço Mais Recente", valor: endereco,
                selo: { estado: "achou", numero: "3", texto: "Contatos", icone: "telefone" } } };
        await p.route("**/estudio/alvos/previa", r => {
            const { valor } = r.request().postDataJSON();
            if (valor.replace(/\D/g, "") === marina.documento) return r.fulfill({ json: { tipo: "cpf",
                existente: { id: marina.id, nome: marina.nome, documento: marina.documento, casos: 1 }, caso_aberto: casoAberto } });
            return r.fulfill({ json: { tipo: "placa", caso_aberto: { id: 4, nome: "Veículo", pessoa: null, ultimo_achado: null } } });
        });
        const novos = [];
        await p.route("**/estudio/novo", r => {
            novos.push(r.request().postDataJSON());
            return r.fulfill({ json: { id: 31, nome: "Cobrança", rede: { raiz: "raiz", nos: [{ id: "raiz", rotulo: marina.nome, estado: "raiz" }], arestas: [] },
                pessoas: {}, pistas: [], historico: [], layout: {}, revisao: 0, reaberto: false } });
        });
        await p.click("#studioActions [data-act=new]");
        await p.fill("dialog[open] #alvoValor", marina.documento);
        const repetido = p.locator("dialog[open] .alvoRepetido");
        await repetido.waitFor();
        const primeiro = marina.nome.split(" ")[0];
        assert.equal(await repetido.locator(".alvoAviso").innerText(), `${primeiro} já tem um caso aberto`);
        await conferirCor(repetido.locator(".alvoAviso"), "var(--amb)");
        assert.deepEqual((await repetido.locator(".dado .tx").allInnerTexts()).map(t => t.split("\n")),
            [["Caso", "Cobrança"], ["Último Achado", endereco]]);
        const pe = p.locator("dialog[open] .pe");
        assert.equal(await pe.locator(".alvoPrincipal").innerText(), "Abrir Caso");
        assert.equal(await pe.locator(".alvoSecundario").innerText(), "Criar Mesmo Assim");
        assert.equal(await p.locator("dialog[open]").count(), 1, "Sem modal novo");
        await fonteMinima("dialog[open] .alvoRepetido");
        await umaLinha("dialog[open] .pe button");
        await umaLinha("dialog[open] .alvoRepetido small");
        await print("repetido");
        // Abrir Caso leva ao caso que já existe, sem criar outro.
        await pe.locator(".alvoPrincipal").click();
        await p.waitForURL("**/estudio#caso/1");
        await p.locator("dialog.gaveta[open]").waitFor({ state: "detached" });
        assert.deepEqual(novos, []);
        // Criar Mesmo Assim nunca é bloqueado e não reabre o caso anterior.
        await ir("casos");
        await pronta();
        await p.click("#studioActions [data-act=new]");
        await p.fill("dialog[open] #alvoValor", marina.documento);
        await repetido.waitFor();
        await pe.locator(".alvoSecundario").click();
        await p.waitForURL("**/estudio#caso/31");
        assert.equal(novos.length, 1);
        assert.equal(novos[0].documento, marina.documento);
        assert.equal(novos[0].repetido, true);
        // Placa: o mesmo aviso, pelo veículo.
        await ir("casos");
        await pronta();
        await p.click("#studioActions [data-act=new]");
        await p.fill("dialog[open] #alvoValor", "BRA2E19");
        await repetido.waitFor();
        assert.equal(await repetido.locator(".alvoAviso").innerText(), "Este veículo já tem um caso aberto");
        assert.match(await repetido.locator(".dado").last().innerText(), /Nenhum Achado/);
        await p.keyboard.press("Escape");
        await p.locator("dialog.gaveta[open]").waitFor({ state: "detached" });
        await p.unroute("**/estudio/alvos/previa");
        await p.unroute("**/estudio/novo");
        sim.resumo = {};
    }

    // Cada controle leva a um único destino, sem gaveta de consulta e sem sair da página.
    const destino = async (acao, hash, quadroDe) => {
        const pedido = quadroDe && p.waitForRequest(r => r.method() === "POST" && r.url().endsWith(base + "/caso/" + quadroDe));
        await acao();
        await p.waitForURL("**" + base + hash);
        assert.equal(new URL(p.url()).pathname, base);
        assert.equal(await p.locator("dialog.gaveta[open] [data-fonte]").count(), 0);
        if (quadroDe) {
            await pedido;
            const nome = sim.casos.find(c => c.id === quadroDe).nome;
            await p.waitForFunction(n => document.querySelector("#studioHeading")?.textContent.includes(n), nome);
        } else {
            await p.locator(".pfIdentity").waitFor({ state: "attached" });
            // A Ficha aberta pela linha guarda o caso de origem. Todas saem do caso 1, o de Marina.
            assert.equal(await p.evaluate(() => history.state?.caso), 1);
        }
        await voltar();
    };
    // Pelo ponto, para alcançar também o Ver Ficha apagado, que o Playwright não clica.
    const tocar = async alvo => {
        await alvo.scrollIntoViewIfNeeded();
        const { x, y, width: w, height: h } = await alvo.boundingBox();
        await (celular ? p.touchscreen.tap(x + w / 2, y + h / 2) : p.mouse.click(x + w / 2, y + h / 2));
    };
    const esperar = () => { sim.espera = Promise.withResolvers(); };
    const comparar = async (quantidade, capturar = false) => {
        const espera = p.locator("#results[data-esqueleto]");
        await espera.waitFor();
        assert.equal(await espera.locator("tbody tr").count(), quantidade);
        assert.equal(await espera.locator(".casoFontes .es-caixa").count(), 6 * quantidade);
        assert.equal(await espera.locator(".casoAbrir .es-caixa").count(), quantidade);
        assert.equal(await p.locator("[data-filtro] .es-barra").count(), 5);
        assert.deepEqual(await espera.locator("thead th").allTextContents(),
            ["Caso", "O Que Já Sabemos", "Último Achado", "Situação", "Abrir"]);
        if (capturar) await print("esqueleto");
        const medir = () => p.locator("#results, .casosTabela tbody tr").evaluateAll(
            els => els.map(el => el.getBoundingClientRect().height));
        // A caixa ocupa o lugar exato do botão de prévia.
        const abrir = () => p.locator(".casosTabela tbody tr").first().locator(".casoAbrir > *").evaluateAll(
            els => els.map(el => { const r = el.getBoundingClientRect(); return [r.x, r.y, r.width, r.height]; }));
        const antes = await medir();
        const caixas = await abrir();
        sim.espera.resolve();
        await p.locator("#results:not([aria-busy]) .casoMais").first().waitFor();
        const depois = await medir();
        const links = await abrir();
        assert.equal(depois.length, quantidade + 1);
        const diferenca = Math.max(...depois.map((h, i) => Math.abs(h - antes[i])));
        assert.ok(diferenca <= 2, `${width} px, alturas ${antes} para ${depois}`);
        assert.equal(links.length, 1);
        links.flat().forEach((v, i) => assert.ok(Math.abs(v - caixas.flat()[i]) <= 2, `${width} px, links ${links} e caixas ${caixas}`));
        console.log(width, tema, quantidade, "casos, diferença máxima", diferenca, "px");
    };
    esperar();
    for (let id = 7; id <= 20; id++) sim.casos.push({ ...sim.casos[id % 6], id });
    await p.goto("http://localhost" + base + "#casos");
    // O cursor começa em (0, 0), que abre o menu lateral no desktop.
    await p.mouse.move(width - 2, 2);
    await comparar(20);
    assert.deepEqual(catalogos, [], "A lista não consulta o catálogo");
    assert.equal(await p.locator(".casoMenu, .casoPasso, .casoCusto, [data-consultar], [data-alterar], .casoPrevia").count(), 0);
    // No celular, Tab partindo da pessoa no fim da tela rola até os quadrados.
    // A dica precisa acompanhar o foco depois dessa rolagem automática.
    const pessoaNoLimite = pessoaDa(18);
    await pessoaNoLimite.focus();
    await pessoaNoLimite.evaluate(el => el.scrollIntoView({ block: "end" }));
    await p.keyboard.press("Tab");
    await p.evaluate(() => new Promise(ok => requestAnimationFrame(() => requestAnimationFrame(ok))));
    assert.ok(await quadrado(18, "localizar").evaluate(el => el.matches(":focus-visible")));
    assert.ok(await linha(18).locator(".casoDica:popover-open").isVisible(), "Dica no fim da tela");
    await p.keyboard.press("Escape");
    await p.evaluate(() => window.scrollTo(0, 0));
    sim.casos = exemplos();
    await p.selectOption("#ordemCasos", "recentes");
    await p.waitForFunction(() => document.querySelectorAll("tr[data-caso]").length === 6);
    await p.selectOption("#ordemCasos", "acao");
    await linha(1).focus();
    await p.keyboard.press("/");
    await p.locator("#caseSearch:focus").waitFor();
    // Dentro do campo, N, F, R e / são texto.
    await p.keyboard.type("nfr/");
    assert.equal(await p.inputValue("#caseSearch"), "nfr/");
    assert.equal(await p.locator("dialog[open] #alvoValor").count(), 0);
    assert.equal(new URL(p.url()).hash, "#casos");
    await p.fill("#caseSearch", "");
    await p.waitForRequest(r => r.url().includes("modo=casos"));
    await p.locator("#results:not([aria-busy]) .casoMais").first().waitFor();
    const emFoco = id => linha(id).and(p.locator(":focus")).waitFor();
    await p.keyboard.press("ArrowDown");
    await emFoco(1);
    await p.keyboard.press("ArrowDown");
    await emFoco(2);
    await conferirCor(linha(2), "var(--tint)", "backgroundColor");
    await p.keyboard.press("ArrowUp");
    await emFoco(1);
    await p.keyboard.press("n");
    // Novo Caso abre a gaveta única de Adicionar (#781), com a mesma tecla.
    const fechar = p.locator('dialog.gaveta[open]:has(.alvoUnica) [data-a="close"]');
    assert.equal(await p.locator("dialog.gaveta[open] h2").innerText(), "Novo Caso");
    await fechar.focus();
    // Com a gaveta aberta, nenhum atalho age.
    await p.keyboard.press("/");
    await p.keyboard.press("n");
    await p.keyboard.press("f");
    assert.ok(await fechar.evaluate(el => el.matches(":focus")));
    assert.equal(new URL(p.url()).hash, "#casos");
    await p.keyboard.press("Escape");
    await p.locator("dialog[open]").waitFor({ state: "detached" });
    // F abre a Ficha da linha em foco, R o Resumo e Enter o Quadro.
    await linha(1).focus();
    await destino(() => p.keyboard.press("f"), "#perfil/" + marina.id);
    await linha(1).focus();
    await p.keyboard.press("r");
    await p.locator("#rsmTitulo").waitFor();
    assert.equal(new URL(p.url()).hash, "#resumo/1");
    await voltar();
    await linha(1).focus();
    await p.keyboard.press("ArrowDown");
    await p.keyboard.press("ArrowDown");
    await emFoco(3);
    // Sem ficha, F não faz nada.
    await p.keyboard.press("f");
    assert.equal(new URL(p.url()).hash, "#casos");
    await p.keyboard.press("ArrowUp");
    await p.keyboard.press("ArrowUp");
    await emFoco(1);
    await destino(() => p.keyboard.press("Enter"), "#caso/1", 1);

    // O Resumo continua com a escolha de pessoas, agora pelo voltar do Quadro.
    await ir("resumo/1");
    await p.locator("#rsmTitulo").waitFor();
    const anexar = p.locator("[data-act=attach]:visible");
    if (!celular) await p.mouse.move(width - 2, 2);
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
    esperar();
    catalogos.length = 0;
    await ir("casos");
    await comparar(6, true);
    assert.deepEqual(catalogos, [], "A lista não consulta o catálogo");
    assert.equal(await p.locator(".casoMenu, .casoPrevia").count(), 0);
    assert.equal(await linha(1).locator(".casoAchadoTexto > b").innerText(), endereco);
    assert.match(await linha(1).locator(".casoAchado time").innerText(), /^(Hoje|Ontem)$/);
    assert.deepEqual(await linha(1).locator("[data-familia]").evaluateAll(els => els.map(el => el.dataset.familia)), familias);
    assert.deepEqual(await linha(1).locator("[data-cobertura]").evaluateAll(els => els.map(el => el.dataset.cobertura)),
        ["achou", "nada", "achou", "achou", "pendente", "pendente"]);
    // Todos os quadradinhos com ficha abrem o Quadro naquela família, inclusive Não Consultado.
    assert.deepEqual(await linha(1).locator("a.casoFonte").evaluateAll(els => els.map(el => el.getAttribute("href"))),
        familias.map(f => "#caso/1/" + f));
    assert.equal(await quadrado(2, "processos").getAttribute("data-cobertura"), "achou");
    assert.equal(await quadrado(2, "certidoes").getAttribute("data-cobertura"), "nada");
    for (const i of [3, 4]) {
        assert.equal(await linha(i).locator(".casoFonte[data-cobertura=pendente]").count(), 6);
        assert.equal(await linha(i).locator(".casoFontes :is(button, a, [tabindex])").count(), 0);
        // Sem ficha, a pessoa não é link e Ver Ficha fica apagado.
        assert.equal(await pessoaDa(i).evaluate(el => el.tagName), "DIV");
        await abrirPrevia(i);
        assert.equal(await verFicha(i).getAttribute("aria-disabled"), "true");
        assert.equal(await verFicha(i).getAttribute("href"), null);
        assert.equal(await verFicha(i).getAttribute("title"), "Ainda sem ficha");
        await mais(i).click();
        assert.equal(await previaDe(i).count(), 0);
    }
    for (const i of [1, 2, 5]) {
        assert.equal(await pessoaDa(i).getAttribute("href"), "#perfil/" + sim.casos[i - 1].ficha_id);
        await abrirPrevia(i);
        assert.equal(await verFicha(i).getAttribute("href"), "#perfil/" + sim.casos[i - 1].ficha_id);
        assert.equal(await verFicha(i).getAttribute("aria-disabled"), null);
    }
    for (const i of [1, 2, 3, 4, 5, 6]) {
        await abrirPrevia(i);
        assert.equal(await mais(i).getAttribute("aria-expanded"), "true");
        assert.equal(await mais(i).getAttribute("aria-controls"), "previaCaso" + i);
        assert.equal(await quadro(i).getAttribute("href"), "#caso/" + i);
        assert.equal(await verResumo(i).getAttribute("href"), "#resumo/" + i);
        assert.deepEqual(await previaDe(i).locator(".casoDestinos a").allInnerTexts(), ["Abrir Resumo", "Ver Ficha", "Ver Quadro"]);
        const alvos = await previaDe(i).locator(".casoDestinos a").evaluateAll(els => els.map(el => el.getBoundingClientRect().height));
        assert.ok(alvos.every(h => h >= 44), "Botões de 44 px");
        await mais(i).click();
        assert.equal(await mais(i).getAttribute("aria-expanded"), "false");
    }
    // Iniciais para pessoa e empresa com nome. Veículo e telefone mantêm o ícone.
    assert.equal(await linha(1).locator(".casoAvatar").innerText(), window_iniciais(marina.nome));
    assert.equal(await linha(3).locator(".casoAvatar").innerText(), "OL");
    for (const i of [2, 6]) assert.match(await linha(i).locator(".casoAvatar").innerText(), /^\p{L}{2}$/u);
    assert.equal(await linha(4).locator(".casoAvatar[data-iniciais]").count(), 0);
    assert.equal(await linha(4).locator(".casoAvatar svg").count(), 1);
    // O ponto de novidade só nos casos com Resultado Novo.
    assert.deepEqual(await p.locator("tr[data-caso]").evaluateAll(els =>
        els.map(el => el.querySelectorAll('.casoNovo[role=img][aria-label="Com novidade"]').length)), [1, 1, 0, 0, 0, 0]);
    // O selo de pessoas abre o Quadro. No celular ele fica na linha dos quadradinhos.
    const selo = id => linha(id).locator(".casoMaisPessoas:visible");
    assert.equal(await selo(2).innerText(), "+2 Pessoas");
    assert.equal(await selo(6).innerText(), "+1 Pessoa");
    assert.equal(await selo(2).getAttribute("href"), "#caso/2");
    assert.equal(await p.locator(".casoMaisPessoas:visible").count(), 2);
    // No computador o selo fica sob o nome. No celular, na linha dos quadradinhos.
    assert.equal(await selo(2).evaluate(el => el.closest("tr > *").cellIndex), celular ? 1 : 0);
    // O último achado leva o selo único no lugar do ícone e do rótulo.
    assert.equal(await linha(1).locator(".casoAchado .odSelo").innerText(), "3 Contatos");
    assert.equal(await linha(1).locator(".casoAchado .casoAchadoIcone").count(), 0);
    // Situação: a linha de baixo diz o que falta, ou que tudo foi consultado.
    assert.equal(await linha(1).locator(".casoEstado span").innerText(), "Endereço Mais Recente");
    assert.equal(await linha(5).locator(".casoEstado span").innerText(), "Faltam Protestos e PGFN");
    assert.equal(await linha(6).locator(".casoEstado span").innerText(), "Tudo consultado");
    assert.equal(await linha(3).locator(".casoEstado span").innerText(), "Falta escolher a pessoa");
    assert.equal(await linha(4).locator(".casoEstado span").innerText(), "Falta saber o dono");
    const achou = quadrado(1, "localizar");
    const nada = quadrado(1, "bens");
    const consultar = quadrado(1, "processos");
    await conferirCor(achou, "var(--icone-bloco)");
    await conferirCor(achou, "var(--icone-bloco-fundo)", "backgroundColor");
    await conferirCor(nada, "var(--icone)");
    await conferirCor(consultar, "var(--icone)");
    await conferirCor(linha(1).locator(".casoEtiqueta"), "var(--ink)");
    await conferirCor(linha(1).locator(".casoEtiqueta"), "var(--icone-fundo)", "backgroundColor");
    await conferirCor(linha(1).locator(".casoAvatar"), "var(--icone-bloco)");
    await conferirCor(linha(4).locator(".casoAvatar"), "var(--icone)");
    // A prévia abre na própria linha, só com o que a lista trouxe.
    const botao = await mais(1).boundingBox();
    assert.ok(botao.width >= 44 && botao.height >= 44, "Botão de prévia de 44 px");
    await conferirCor(mais(1).locator("svg"), "var(--icone)");
    await abrirPrevia(1);
    await conferirCor(mais(1), "var(--blue)", "backgroundColor");
    assert.equal(await previaDe(1).locator(".casoProxima b").innerText(), "Avaliar a doação da matrícula 18.733");
    assert.equal(await previaDe(1).locator(".casoRastro li").count(), 3);
    assert.match(await previaDe(1).locator(".casoRastro li").first().innerText(), /^\d\d\/\d\d\s+Contatos: /);
    // Fonte fora das famílias (sanções) entra na prévia com o rótulo genérico.
    assert.match(await previaDe(1).locator(".casoRastro li").nth(1).innerText(), /^\d\d\/\d\d\s+Consulta: Nada Consta/);
    await fonteMinima(".casoPrevia");
    for (const alvo of [verResumo(1), verFicha(1), quadro(1), linha(1).locator(".casoNome"), linha(1).locator(".casoEstado span"), selo(2)]) {
        const valor = await contraste(alvo);
        assert.ok(valor >= 4.5, `${tema}: contraste ${valor} em ${await alvo.evaluate(el => el.className)}`);
    }
    await print("previa");
    await mais(1).click();
    await print("lista");
    await pessoaDa(1).focus();
    await p.keyboard.press("Tab");
    assert.ok(await achou.evaluate(el => el.matches(":focus-visible")));
    const dica = p.locator(".casoDica:popover-open");
    assert.deepEqual((await dica.innerText()).split("\n"), ["Onde Está", endereco, "Abrir no Quadro"]);
    await print("dica");
    await p.keyboard.press("Escape");
    assert.equal(await dica.count(), 0);
    await p.evaluate(() => document.activeElement.blur());

    if (!celular) {
        assert.equal(await linha(1).evaluate(el => getComputedStyle(el).cursor), "pointer");
        await consultar.hover();
        assert.match(await dica.innerText(), /Processos\nNão Consultado\nAbrir no Quadro/);
        await p.mouse.move(width - 2, 2);
    }

    // Um clique em qualquer ponto da linha abre o Quadro, e a pessoa abre a Ficha.
    await destino(() => tocar(linha(1).locator(".casoEstado")), "#caso/1", 1);
    await destino(() => tocar(linha(1).locator(".casoAchadoTexto > b")), "#caso/1", 1);
    await destino(() => tocar(linha(1).locator(".casoNome")), "#perfil/" + marina.id);
    await destino(() => tocar(linha(1).locator(".casoAvatar")), "#perfil/" + marina.id);
    await abrirPrevia(1);
    await destino(() => tocar(verFicha(1)), "#perfil/" + marina.id);
    await abrirPrevia(1);
    await destino(() => tocar(quadro(1)), "#caso/1", 1);
    await abrirPrevia(1);
    await tocar(verResumo(1));
    await p.locator("#rsmTitulo").waitFor();
    assert.equal(new URL(p.url()).hash, "#resumo/1");
    await voltar();
    await destino(() => tocar(selo(2)), "#caso/2", 2);
    // Sem ficha, o nome e o Ver Ficha apagado caem na linha.
    await destino(() => tocar(linha(3).locator(".casoNome")), "#caso/3", 3);
    // No computador o quadradinho Não Consultado abre o Quadro na família, sem a gaveta de consulta.
    // No celular os quadradinhos só informam, e o toque abre o Quadro do caso.
    await destino(() => tocar(consultar), celular ? "#caso/1" : "#caso/1/processos", 1);
    if (!celular) {
        const marcado = linha(1).locator(".casoAchadoTexto > b");
        const caixa = await marcado.boundingBox();
        // Arrastar para selecionar texto não navega. A primeira das duas linhas do endereço.
        await p.mouse.move(caixa.x + 2, caixa.y + caixa.height / 4);
        await p.mouse.down();
        await p.mouse.move(caixa.x + caixa.width - 2, caixa.y + caixa.height / 4, { steps: 6 });
        await p.mouse.up();
        assert.ok((await p.evaluate(() => getSelection().toString())).length > 3);
        await p.waitForTimeout(150);
        assert.equal(new URL(p.url()).hash, "#casos");
        await p.evaluate(() => getSelection().removeAllRanges());
        // Ctrl, Shift e o botão do meio também não navegam pela linha.
        for (const opcao of [{ modifiers: ["Control"] }, { modifiers: ["Shift"] }, { button: "middle" }]) {
            await linha(1).locator(".casoEstado").click(opcao);
            await p.waitForTimeout(150);
            assert.equal(new URL(p.url()).hash, "#casos", JSON.stringify(opcao));
        }
        await p.evaluate(() => getSelection().removeAllRanges());
    }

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
        await pronta();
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
    // A linha ganha o ponto de novidade sem refazer a lista.
    assert.equal(await linha(5).locator(".casoNovo").count(), 1);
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
    // Um caso em andamento com família faltando diz qual, na ordem dos quadradinhos.
    sim.casos = exemplos();
    Object.assign(sim.casos[0], { situacao: "andamento" });
    Object.assign(sim.casos[1], { situacao: "andamento" });
    Object.assign(sim.casos[5], { situacao: "parado", dias_parado: 8, fontes: sim.casos[5].fontes.slice(1) });
    await p.evaluate(() => sessionStorage.removeItem("estudio:lote:" + document.body.dataset.account + ":991"));
    await p.reload();
    await linha(1).waitFor();
    assert.equal(await linha(1).locator(".casoEstado span").innerText(), "Falta consultar Processos");
    assert.equal(await linha(2).locator(".casoEstado span").innerText(), "Falta consultar Contatos");
    assert.equal(await linha(6).locator(".casoEstado span").innerText(), "Falta consultar Certidões");
    assert.equal(await linha(1).locator(".casoNovo").count(), 0);
    // Um filtro vazio permite recomeçar a busca. Só uma conta sem casos
    // mostra a mesma entrada de alvos e de objetivos do Início.
    await p.fill("#caseSearch", "Marina");
    await p.click("[data-filtro=concluido]");
    const vazio = p.locator(".odVazio");
    await vazio.waitFor();
    assert.match(await vazio.innerText(), /Nenhum Caso Neste Filtro/);
    assert.equal(await p.locator("#quick").count(), 0);
    await print("filtro");
    await p.getByRole("button", { name: "Limpar Filtros" }).click();
    await linha(1).waitFor();
    assert.equal(await p.inputValue("#caseSearch"), "");
    assert.equal(await p.getAttribute("[data-filtro=todos]", "aria-pressed"), "true");

    const listaCasos = url => url.pathname === base + "/lista" && url.searchParams.get("modo") === "casos";
    await p.route(listaCasos, rota => rota.fulfill({ status: 500, json: { message: "Falha simulada" } }), { times: 1 });
    await p.reload();
    const falha = p.locator(".odVazio[role=alert]");
    await falha.getByRole("button", { name: "Tentar de Novo" }).click();
    await linha(1).waitFor();
    assert.equal(await falha.count(), 0);

    sim.casos = [];
    await p.reload();
    await p.locator("#quick #target").waitFor();
    assert.equal(await p.innerText(".casosInicio h2"), "Quem você quer investigar?");
    assert.equal(await p.locator(".casosTabela, .odVazio, #caseSearch:visible").count(), 0);
    const objetivos = () => p.locator(".goals [data-goal]").evaluateAll(els => els.map(el => el.dataset.goal));
    assert.deepEqual(await objetivos(), [...familias, "rural"]);
    await print("vazia");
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
    // No celular o Início não mostra Continuar de Onde Parou: a lista existe, mas fica fora da tela.
    const recentesEspera = p.locator(".inicioCorpo[data-esqueleto] #recent .es-linha");
    const estado = width > 760 ? "visible" : "attached";
    await recentesEspera.first().waitFor({ state: estado });
    assert.equal(await recentesEspera.count(), 3);
    const reservado = (await p.locator("#recent").boundingBox())?.height;
    sim.recentes.resolve();
    await p.locator(".inicioCorpo:not([aria-busy]) #recent a").first().waitFor({ state: estado });
    const carregado = (await p.locator("#recent").boundingBox())?.height;
    if (width > 760) assert.ok(Math.abs(reservado - carregado) <= 2, `Recentes: ${reservado} para ${carregado}`);
    else assert.equal(await p.locator("#recent").isVisible(), false);
    // Continuar de Onde Parou, no Início, mostra só o ícone do tipo de alvo.
    assert.deepEqual(await p.locator("#recent .casoAvatar").evaluateAll(els => els.map(el => el.dataset.tipo)),
        ["PF", "PJ", "veiculo"]);
    assert.equal(await p.locator("#recent .casoAvatar[data-iniciais], #recent .casoNovo").count(), 0);
    assert.deepEqual(await objetivos(), [...familias, "rural"]);
    // Um caso anterior do mesmo documento é reaberto pelo ID, sem criar outro: a gaveta única
    // manda só o documento e o servidor devolve o caso mais recente dele, com `reaberto`.
    sim.casos = exemplos();
    await ir("casos");
    await pronta();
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
    assert.ok(!quadros.includes(12));
    await segundaEntrega();
    assert.deepEqual(erros, []);
    await p.close();
    console.log(width, tema, "Casos, cliques, teclado, famílias, dicas e destinos OK");
}

// Mesma regra de identidadeEstudio.iniciais: primeiro e último nome.
function window_iniciais(nome) {
    return nome.split(/\s+/).filter((p, i, a) => !i || i === a.length - 1).map(p => p[0]).join("").toUpperCase();
}

try {
    for (const width of larguras([390, 1280, 1440])) for (const tema of temas(["light", "dark"])) await cenario(width, tema);
} finally {
    await browser.close();
}
