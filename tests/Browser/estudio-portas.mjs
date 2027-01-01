import { larguras, temas } from "./cenarios.mjs";
// As quatro portas do Resumo do Caso: Casos, Ficha, Pessoas e Quadro. PRINTS=pasta guarda as telas.
import assert from "node:assert/strict";
import { readFileSync, mkdirSync } from "node:fs";
import { chromium } from "./Admin/playwright.mjs";
import { amostras } from "./estudio-amostras.mjs";
import { componentes, leituraMinima, paginaCasos } from "./estudio-componentes.mjs";
import { caminhoPublico, evidencias } from "../Frontend/support/caminhos.mjs";

const base = "/app/investigacao/estudio";
const html = componentes(readFileSync("resources/views/autenticado/investigacao/estudio.blade.php", "utf8"))
    .replace(/{{.*?}}/g, "test");
const pasta = process.env.PRINTS || evidencias("estudio-portas");
mkdirSync(pasta, { recursive: true });
const dados = amostras();
const marina = dados.busca.pessoas[0];
const casos = [
    { id: 1, nome: "Cobrança Marina Teles", situacao: "novidade", alvo_tipo: "documento", alvo_documento: marina.documento,
        nome_ficha: marina.nome, ficha_id: marina.id, pessoas: 2, updated_at: "2026-12-24T12:00:00Z", revisao: 1,
        tarefa: "Avaliar a doação da matrícula 18.733", fontes: [
            { chave: "cadastro_quod", resumo: "Rua das Acácias, 210, Campinas/SP", data: "2026-12-24T12:00:00Z", achou: true },
            { chave: "pgfn_devedores", resumo: "Nada Consta", data: "2026-12-22T12:00:00Z", achou: false },
        ] },
];
const listaCasos = [{ id: 1, nome: "Cobrança Marina Teles" }, { id: 2, nome: "Compra de Imóvel" }];
const pessoas = [
    { ...marina, papel: "Alvo", fonte: "Busca direta", casos: 2, casos_lista: listaCasos },
    { id: 902, documento: "04252011000110", nome: "EMPRESA EXEMPLO LTDA", papel: "Sócia", fonte: "cadastro", casos: 1, casos_lista: [listaCasos[0]] },
    { id: 903, documento: "11144477735", nome: "Bia Teste", papel: "Proprietária", fonte: "confirmacao_veicular", casos: 0, casos_lista: [] },
];
const raiz = { id: "raiz", rotulo: marina.nome, documento: marina.documento, tipo_pessoa: "PF", estado: "raiz" };

const empresa = pessoas[1];
const meio = { id: "telefone", tipo_informacao: "telefone", rotulo: "Telefone", sub: "(11) 90000-0000" };
const outro = { id: "pf_" + pessoas[2].documento, rotulo: pessoas[2].nome, documento: pessoas[2].documento, tipo_pessoa: "PF" };
const arestas = [raiz, outro].map((n, i) => ({ de: n.id, para: meio.id, fonte: "cadastro_quod",
    apoios: [{ nome: "Cadastro Quod", data: i ? "20/12/2026" : "23/12/2026", lote: 400 + i, fonte: "cadastro_quod" }] }));
const leitura = leituraMinima(marina);
leitura.rastro = [
    { tipo: "consulta", titulo: "Busca Nacional de Processos", meta: marina.nome, quem: "Ana Souza", quando: "24/12/2026 10:00",
        selo: { texto: "1 Execução", estado: "Consta" }, prova: "42:busca_processual_nacional" },
    { tipo: "pessoa_entrou", titulo: "Bia Entrou no Caso", meta: "Cônjuge de Marina", quem: "Bruno Lima", quando: "23/12/2026 09:02" },
    { tipo: "arquivo", titulo: "Caso Arquivado", quem: "Ana Souza", quando: "22/12/2026 16:00" },
    { tipo: "responsavel", titulo: "Responsável Definido", detalhe: "Bruno Lima", quem: "Ana Souza", quando: "22/12/2026 15:00" },
    { tipo: "valor", titulo: "Valor da Dívida Alterado", meta: "R$ 52.000,00", quem: "Ana Souza", quando: "22/12/2026 14:00" },
    { tipo: "matricula_lida", titulo: "Matrícula Lida por IA", meta: "Matrícula 48.213", quando: "21/12/2026 09:00" },
    { tipo: "caso_criado", titulo: "Caso Criado", quando: "20/12/2026 08:00" },
];
leitura.perguntas.push({ ...leitura.perguntas[0], familia: "certidoes", icone: "certificado",
    pergunta: "Há certidão positiva?", fato: "1 Fonte", fato_completo: "Sem Resposta de 1 Fonte", detalhe: "", tom: "neutro", fonte: null, novo: false,
    sem_resposta: 1, selo: "Sem Resposta", consultas: [{ nome: "Receita Federal", estado: "Fora do Ar", fonte: "cnd_federal", prova: null }] });
leitura.perguntas.push({ ...leitura.perguntas[0], familia: "bens", icone: "casa",
    pergunta: "O que ele tem?", fato: "1 imóvel transferido", detalhe: "", novo: false, fonte: "Registro de Imóveis", consultas: [] });
leitura.bens.saiu.push({ tipo: "imovel", titulo: "Matrícula 48.213", onde: "2º Registro de Imóveis de Campinas",
    detalhe: "Doação em 12/04/2026", prova: "45:registradores_matricula", fonte: "Registro de Imóveis", data: "23/12/2026", selos: [] });

const browser = await chromium.launch({ executablePath: process.env.CHROMIUM_PATH });
async function cenario(width, tema) {
    const celular = width <= 760;
    const p = await browser.newPage({ viewport: { width, height: celular ? 844 : 900 }, hasTouch: celular, reducedMotion: "reduce" });
    p.setDefaultTimeout(10000);
    const erros = [];
    p.on("pageerror", e => erros.push(e.message));
    await p.addInitScript(valor => localStorage.setItem("od-estudio-tema", valor), tema);
    let liberarPerfil, aguardoPerfil;
    function segurarPerfil() {
        aguardoPerfil = new Promise(resolve => { liberarPerfil = resolve; });
    }
    await p.route("**/*", async r => {
        const { pathname, searchParams: q } = new URL(r.request().url());
        const json = valor => r.fulfill({ json: valor });
        if (/^\/(js|css|images|binary_files|build)\//.test(pathname)) return r.fulfill({ path: caminhoPublico(pathname) });
        if (pathname === base) return r.fulfill({ contentType: "text/html", body: html });
        const path = pathname.slice(base.length);
        if (r.request().method() === "POST" && /^\/perfil\/\d+$/.test(path)) await aguardoPerfil;
        if (path === "/lista") return json(q.get("modo") === "casos" ? paginaCasos(casos, q) : { pessoas, paginas: 1 });
        if (path === "/sincronizar") return json({ mais: false, apos: 0, alterado: false });
        if (path === "/resumo/1" || path === "/resumo/2") {
            const id = Number(path.split("/")[2]);
            return json({ id, nome: listaCasos[id - 1].nome, layout: {}, revisao: 1, fichas: [{ id: marina.id, ...marina }],
                leitura });
        }
        if (/^\/resumo\/\d+\/ligacoes$/.test(path))
            return json({ rede: { raiz: "raiz", nos: [raiz, outro, meio], arestas },
                pistas: [{ meio: meio.id, pessoas: [raiz.id, outro.id], tipo: "telefone", indicio: true, outros_casos: [] }],
                pessoas: { raiz: marina.id, [outro.id]: pessoas[2].id }, fichas: [marina, pessoas[2]] });
        if (r.request().method() === "PATCH" && path === "/caso/1") {
            const { arquivado } = r.request().postDataJSON();
            leitura.rastro = [{ tipo: "arquivo", titulo: arquivado ? "Caso Arquivado" : "Caso Desarquivado", quem: "Ana Souza",
                quando: "24/12/2026 11:00" }, ...leitura.rastro];
            return json({ arquivado: arquivado ? "2026-12-24T14:00:00Z" : null });
        }
        if (/^\/caso\/\d+$/.test(path))
            return json({ id: 1, nome: listaCasos[0].nome, rede: { raiz: "raiz", nos: [raiz], arestas: [] },
                pessoas: { raiz: marina.id }, pistas: [], historico: [], layout: {}, revisao: 1 });
        if (path === "/ficha/" + empresa.id) return json({ ...dados.ficha[marina.id], p: empresa, casos: empresa.casos_lista });
        if (path === "/perfil/" + empresa.id) return json({ ...dados.perfil[marina.id], caso: 1, rede: {
            raiz: "empresa", nos: [{ id: "empresa", documento: empresa.documento, tipo_pessoa: "PJ", rotulo: empresa.nome }], arestas: [] } });
        if (path === "/ficha/" + marina.id) return json({ ...dados.ficha[marina.id], casos: listaCasos });
        if (path === "/perfil/" + marina.id) return json({ ...dados.perfil[marina.id], caso: 1 });
        if (path.startsWith("/catalogo/")) return json(dados.catalogoFicha);
        if (path === "/consultas" && q.get("modo") === "familias") return json(dados.catalogo[q.get("tipo_pessoa")]);
        return r.abort();
    });
    const ir = hash => p.evaluate(h => { location.hash = h; }, hash);
    const tema_ = tema === "light" ? "claro" : "escuro";
    const print = async nome => {
        await p.evaluate(() => document.fonts.ready);
        await p.screenshot({ path: `${pasta}/${nome}-${width}-${tema_}.png`, animations: "disabled" });
        assert.ok(await p.evaluate(() => document.documentElement.scrollWidth <= innerWidth), `${nome}: rolagem lateral`);
    };
    const alvo44 = async seletor => {
        const baixos = await p.locator(seletor).evaluateAll(els => els.filter(el => el.checkVisibility())
            .map(el => [el.textContent.trim(), el.getBoundingClientRect().height]).filter(([, h]) => h < 44));
        assert.deepEqual(baixos, [], `${seletor} abaixo de 44 px`);
    };
    const noResumo = async id => {
        await p.locator("#rsmTitulo").waitFor();
        assert.equal(new URL(p.url()).hash, "#resumo/" + id);
    };

    // 1. Casos: a prévia na linha leva ao Resumo. Depois, a gaveta de uma pergunta.
    await p.goto("http://localhost" + base + "#casos");
    await p.mouse.move(width - 2, 2);
    const avatar = p.locator('tr[data-caso="1"] [data-iniciais]');
    await avatar.waitFor();
    assert.ok(await avatar.evaluate(e => {
        const box = e.getBoundingClientRect();
        return box.width >= 32 && box.height >= 32 && parseFloat(getComputedStyle(e.firstElementChild).fontSize) >= 14;
    }));
    await print("avatares");
    await p.locator('tr[data-caso="1"] .casoMais').click();
    await alvo44(".casoDestinos a, .casoMais");
    await print("casos");
    await p.locator(".casoVerResumo").click();
    await noResumo(1);
    await p.getByRole("button", { name: "Há processos contra ele?" }).click();
    const gaveta = p.locator("dialog.gaveta[open]");
    await gaveta.locator(".rsmGaveta").first().waitFor();
    assert.match(await gaveta.innerText(), /Há processos contra ele\?[\s\S]*1 execução ativa/i);
    await p.keyboard.press("Escape");
    await gaveta.waitFor({ state: "detached" });

    const fecharGaveta = async () => {
        await p.keyboard.press("Escape");
        await gaveta.waitFor({ state: "detached" });
    };
    const certidoes = p.locator('[data-rsm="pergunta"][data-familia="certidoes"]');
    await certidoes.scrollIntoViewIfNeeded();
    assert.equal(await certidoes.locator(".odLinhaFato").innerText(), "1 Fonte");
    assert.equal(await certidoes.locator(".odSelo").innerText(), "Sem Resposta");
    await print("card-sem-resposta");
    await certidoes.click();
    await gaveta.locator("button[data-fonte=cnd_federal]").first().waitFor();
    assert.match(await gaveta.innerText(), /Sem Resposta de 1 Fonte/);
    await print("sem-resposta");
    await fecharGaveta();
    await p.locator('[data-rsm="pergunta"][data-familia="bens"]').click();
    const matricula = gaveta.locator(".rsmBem").first();
    assert.match(await matricula.innerText(), /Registro de Imóveis, 23\/12/);
    await fecharGaveta();
    if (celular) {
        await p.locator('[data-dobra="Pistas"]').click();
        await p.locator('[data-dobra="Rastro"]').click();
    }
    const comparar = p.locator("button.rsmPista").first();
    await comparar.waitFor();
    await p.locator(".rsmPista .rsmSelo").getByText("Indício", { exact: true }).first().waitFor();
    assert.equal(await p.locator(".rsmRastroItem").count(), 3);
    await p.locator(".rsmRastroTodos").click();
    assert.equal(await p.locator(".rsmRastroItem").count(), leitura.rastro.length);
    assert.match(await p.innerText(".rsmRastro"), /por Ana Souza/);
    await p.locator(".rsmPista").first().evaluate(e => e.scrollIntoView({ block: "start" }));
    await print("pistas-rastro");
    await p.locator(".rsmRastro").evaluate(e => e.scrollIntoView({ block: "center" }));
    await print("rastro");
    // Arquivar põe o registro no Rastro sem recarregar. Desfazer devolve o caso e registra também.
    const antes = leitura.rastro;
    const gestao = async (botao, titulo) => {
        await botao.click();
        await p.locator(".rsmRastroItem").first().filter({ hasText: titulo }).waitFor();
    };
    await p.locator(".rsmTopo summary").click();
    await gestao(p.locator('[data-act="arquivar"]:visible'), "Caso Arquivado");
    assert.equal(await p.locator(".rsmRastroItem").count(), antes.length + 1);
    await gestao(p.getByRole("button", { name: "Desfazer" }), "Caso Desarquivado");
    leitura.rastro = antes;
    await comparar.click();
    await gaveta.getByRole("heading", { name: "Comparar Fontes" }).waitFor();
    assert.equal(await gaveta.locator("[data-apoio]").count(), 2);
    await print("comparar-fontes");
    await fecharGaveta();

    // 2. Ficha: cada caso da pessoa tem a própria linha de Resumo nas ações.
    const esqueleto = p.locator(".es-abertura");
    const acoes = p.locator(".odAcoes:has(#pfPrint)"), resumos = acoes.locator('a[href^="#resumo/"]');
    const esperarFicha = async pessoa => {
        await esqueleto.waitFor({ state: "detached" });
        await p.locator("#pfV4 h1").filter({ hasText: pessoa.nome }).waitFor({ state: "attached" });
    };
    for (const pessoa of [empresa, marina]) {
        segurarPerfil();
        await ir("perfil/" + pessoa.id);
        await esqueleto.locator(".es-identidade[data-pronta]").waitFor({ state: "attached" });
        // A capa tem a mesma altura na espera e na ficha pronta, com um caso ou com dois.
        assert.equal(await esqueleto.locator(".pfCaso, .odAbas").count(), 0);
        const capa = () => p.locator("#pfV4 .pfCabecalho").evaluate(el => el.getBoundingClientRect().height);
        const espera = await capa();
        liberarPerfil();
        await esperarFicha(pessoa);
        assert.ok(Math.abs(await capa() - espera) <= 1, `Capa muda de altura: ${espera} e ${await capa()}`);
        assert.equal(await p.locator("#pfV4 :is(.pfCaso, .odAbas, #pfResumo)").count(), 0);
        if (pessoa === empresa) {
            assert.deepEqual(await resumos.evaluateAll(as => as.map(a => a.getAttribute("href"))), ["#resumo/1"]);
            await print("empresa");
        }
    }
    const conferirResumos = async () => {
        await acoes.locator("summary").click();
        assert.deepEqual(await resumos.evaluateAll(as => as.map(a => a.getAttribute("href"))), ["#resumo/1", "#resumo/2"]);
        for (const [i, caso] of listaCasos.entries()) assert.match(await resumos.nth(i).innerText(), new RegExp("Resumo do Caso\\s+" + caso.nome));
        await alvo44(".odAcoesLista a, .odAcoesLista button");
    };
    await conferirResumos();
    await print("ficha");
    await p.reload();
    await esperarFicha(marina);
    await conferirResumos();
    await resumos.nth(1).click();
    await noResumo(2);

    // 3. Pessoas: um caso abre direto, dois ou mais mostram a lista, nenhum diz "Sem caso".
    await ir("pessoas");
    const linha = id => p.locator(".pessoaLinha").filter({ has: p.locator(`[data-row="${id}"]`) });
    await linha(marina.id).waitFor();
    assert.equal(await linha(903).locator(".pessoaSemCaso").innerText(), "Sem caso");
    assert.equal(await linha(902).locator("a.pessoaCaso").getAttribute("href"), "#resumo/1");
    assert.equal((await linha(marina.id).locator("summary").innerText()).trim(), "2 Casos");
    await alvo44(".pessoaCaso");
    await linha(marina.id).locator("summary").click();
    await alvo44(".pessoaCasos > div a");
    const menu = await linha(marina.id).locator(".pessoaCasos > div").boundingBox();
    assert.ok(menu.x >= 0 && menu.x + menu.width <= width, "Lista de casos dentro da tela");
    // Nenhum controle sai do cartão da pessoa.
    assert.ok(await p.locator(".pessoaLinha").evaluateAll(els => els.every(el => [...el.querySelectorAll(":scope > a, :scope > details, :scope > span")]
        .every(c => c.getBoundingClientRect().right <= el.getBoundingClientRect().right + 1))), "Controle fora da linha");
    await print("pessoas");
    await p.keyboard.press("Escape");
    assert.equal(await p.locator(".pessoaCasos[open]").count(), 0);
    await linha(marina.id).locator("summary").click();
    await linha(marina.id).getByRole("link", { name: "Compra de Imóvel" }).click();
    await noResumo(2);

    // 4. Quadro: as abas Resumo e Quadro no lugar do link pequeno.
    await p.locator(".rsmAbas").getByRole("link", { name: "Quadro" }).click();
    await p.locator(".qPerson.root").waitFor();
    const abas = p.locator(".rsmAbas:visible");
    assert.equal(await abas.count(), 1);
    assert.deepEqual(await abas.locator("a").allInnerTexts(), ["Resumo", "Quadro"]);
    assert.equal(await abas.locator("[aria-current=page]").innerText(), "Quadro");
    assert.equal(await p.getAttribute("#studioHeading .studioBack", "href"), "#casos");
    assert.equal(await p.locator("#summaryCase").count(), 0);
    await alvo44(".rsmAbas a");
    const fora = await p.locator("#studioActions > *").evaluateAll(els => els.filter(el => el.getBoundingClientRect().right > innerWidth).length);
    assert.equal(fora, 0, "Ações do Quadro dentro da tela");
    // No celular a Nova investigação sai do topo e o nome do caso ganha o lugar.
    assert.equal(await p.locator("#studioActions #add").isVisible(), width > 600);
    for (const largura of width === 768 ? [610, 768, 820, 1024, 1280, 1366] : [width]) {
        await p.setViewportSize({ width: largura, height: 844 });
        const nome = await p.locator("#studioHeading .studioTitle").evaluate(el => el.getBoundingClientRect().width);
        assert.ok(nome >= 60, `Nome do caso espremido no topo a ${largura} px: ${nome}`);
    }
    await p.setViewportSize({ width, height: celular ? 844 : 900 });
    // Nome longo do caso no cabeçalho para em duas linhas.
    assert.ok(await p.locator("#studioHeading .studioTitle").evaluate(el => {
        const antes = el.textContent;
        el.textContent = "Cobrança Marina Teles Andrade e Sócios da Comercial Lima";
        const linhas = el.getBoundingClientRect().height / parseFloat(getComputedStyle(el).lineHeight);
        el.textContent = antes;
        return linhas <= 2.1;
    }), "Título do Quadro passou de duas linhas");
    await print("quadro");
    await abas.getByRole("link", { name: "Resumo" }).click();
    await noResumo(1);

    assert.deepEqual(erros, []);
    await p.close();
    console.log(width, tema, "Resumo, gaveta da pergunta e as quatro portas OK");
}

try {
    for (const width of larguras([390, 768, 1440])) for (const tema of temas(["light", "dark"])) await cenario(width, tema);
} finally {
    await browser.close();
}
