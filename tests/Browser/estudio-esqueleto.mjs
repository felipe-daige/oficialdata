import { larguras, temas } from "./cenarios.mjs";
import assert from "node:assert/strict";
import { readFileSync, writeFileSync } from "node:fs";
import { chromium } from "./Admin/playwright.mjs";
import { saidaPhp } from "../Frontend/support/saida-php.mjs";
import { abrirFaltasFicha, componentes, conferirCor } from "./estudio-componentes.mjs";
import { path as processos, summary, resource, data as dadosProcessos } from "./estudio-processos-fixture.mjs";
import { amostras } from "./estudio-amostras.mjs";
import { caminhoPublico, evidencias } from "../Frontend/support/caminhos.mjs";

function carregarPaineis() {
    if (process.env.ESTUDIO_HTML_PAINEIS) return JSON.parse(readFileSync(process.env.ESTUDIO_HTML_PAINEIS, "utf8"));
    return JSON.parse(saidaPhp([
        "env", "ESTUDIO_PAINEIS=1", "./vendor/bin/pest", "tests/Feature/Investigacao/EstudioPaineisTest.php",
        "--filter=painéis de exemplo", "--compact",
    ], log => log.match(/^ESTUDIO_PAINEIS (.*)$/m)[1]));
}
const paineis = carregarPaineis();
const dados = amostras();
const pasta = evidencias("prints");
const origem = "http://localhost";
const base = "/app/investigacao/estudio";
const pagina = nome => componentes(readFileSync("resources/views/autenticado/" + nome + "/estudio.blade.php", "utf8"))
    .replace(/{{.*?}}/g, "test");
// O primeiro compromisso nasce de uma publicação, para abrir o Ato de Origem.
dadosProcessos.tasks[0].ref = "d:50";
const htmlProcessos = pagina("processos").replace(/{!!.*?!!}/, JSON.stringify(summary));
const html = pagina("investigacao");
const pessoa = { id: 3, nome: "Marina Prado", documento: "52998224725" };
const ficha = {
    p: pessoa, origens: [],
    dados: { situacao: "Regular", obito: "Sem registro de óbito", resumo: { idade: 42 }, historico: [
        // Com uma resposta a ficha já não está vazia. A vazia põe as quatro perguntas de objetivo acima da lista.
        { chave: "cndt", origem: "CNDT", estado: "Consultado", consultado_em: "21/12/2026 10:00 (Brasília)", detalhes_url: "/app/consulta/lote/31?fonte=cndt", indicador: { estado: "regular", label: "Regular", hex: "#047857" } },
    ], leitura: { respostas: { resumo: "1 consulta feita." }, menu: {}, perguntas: {}, passos: [] } },
};
const nos = [
    { id: "raiz", rotulo: pessoa.nome, documento: pessoa.documento, tipo_pessoa: "PF", estado: "raiz" },
    { id: "local", rotulo: "Endereço", sub: "Rua Ipê, 10", tipo_informacao: "localizacao", logradouro: "Rua Ipê",
        numero: "10", complemento: "Apto 32", bairro: "Centro", cidade: "Campinas", uf: "SP", cep: "13000000" },
    { id: "tel", rotulo: "Telefone", sub: "(19) 99999-0123", tipo_informacao: "telefone" },
    { id: "email", rotulo: "E-mail", sub: "marina@example.org", tipo_informacao: "email" },
];
const perfil = {
    rede: { raiz: "raiz", nos, arestas: nos.slice(1).map(n => ({
        id: "e" + n.id, de: "raiz", para: n.id, fonte: "cadastro_quod", rotulo: n.rotulo, visto_em: "19/12/2026",
    })) },
    estado: {}, pessoas: { raiz: 3 }, revisao: 1, caso: 1,
    locais: [{ chave: "cnd_estadual", uf: "SP" }, { chave: "cnd_municipal", uf: "SP", municipio: "Campinas" }],
};
const fontes = ["cadastro_quod", "pesquisa_previa_bens", "participacao_societaria", "protestos",
    "tjsp_esaj_primeiro_grau", "cndt", "cadastro_pf"].map((chave, i) => ({
    chave, nome: i === 6 ? "Situação do CPF" : "Cadastro", marca: { nome: "Receita Federal" }, grupo: "Pesquisa",
    tipos: ["PF", "PJ"], pf: [], requisitos: [], valor: 1.5, preco: "R$ 1,50", estado: "disponivel",
}));
const historico = Array.from({ length: 25 }, (_, i) => ({
    ...pessoa, lote: i + 1, pedido: "/app/consulta/lote/" + (i + 1), data: "2026-12-20T20:00:00Z", ficha: 3, total: 1,
    fontes: [{ chave: "cadastro_quod", resumo: "Dois telefones", detalhes: "/app/consulta/lote/" + (i + 1) }],
}));
const respostas = {
    "/inicio": { casos: [], voltar: [], mudancas: [], atalhos: {} },
    "/alertas": {
        rows: [{ id: 1, tipo: "oab_intimacao", familia: "processos", titulo: "Nova Intimação",
            apoio: "Marina Prado", quando: "2026-12-20T20:00:00Z", grupo: "hoje", novo: true, icone: "processo", acao: null }],
        total: 1, page: 1, pages: 1, contagens: { tudo: 1, processos: 1 },
    },
    "/alertas/avisos": {
        email: { endereco: "marina@example.org", ligado: true },
        whatsapp: { numero: null, confirmado: false, ligado: false, disponivel: false },
        processos: null, monitoramento: { frequencia: "imediato" },
        oabs: [], partes: { pessoas: 0, tribunais: 0 }, pode_editar: true,
    },
    "/consultas": { itens: fontes, minimo: 10 },
    "/consultas/fichas": { pessoas: [{ ...pessoa, historico: [] }], paginas: 1 },
    "/consultas/historico": { itens: historico, indice: fontes, paginas: 1 },
    "/matricula/4": { resultado_id: 4, status: "concluida", pessoa_id: 3, desde: "14/06/2019", data: "20/12/2026",
        imovel: { bem_id: 4, tipo: "casa", titulo: "Casa", area: "180 m²", endereco: "Rua Ipê, 10", matricula: "12.345", cartorio: "2º Registro" },
        frase: "Marina é a dona do imóvel.", vendida: { texto: "Sim" }, assinam: "Marina", divida: "Nenhuma",
        donos: [{ chave: "m", nome: pessoa.nome, apoio: "Compra", documento: "529.982.247-25", aquisicao: "Compra", pessoa_id: 3, parte: { texto: "100%", valor: 100 } }] },
    "/imovel/4": { id: 4, tipo: "casa", titulo: "Casa em Campinas", feitas: 1, pessoa,
        fatos: [["Cidade", "Campinas/SP"], ["Área", "180 m²"], ["Matrícula", "12.345"], ["Cartório", "2º Registro"]].map(([rotulo, valor]) => ({ rotulo, valor })),
        situacao: [["Situação", "Sem Ônus"], ["Dívida Registrada", "Nenhuma"], ["IPTU", "Não Consultado"], ["Última Conferência", "20/12/2026"]]
            .map(([rotulo, valor]) => ({ rotulo, valor })),
        consultas: [["matricula", "Matrícula Explicada"], ["iptu", "IPTU"], ["ccir", "CCIR"]].map(([chave, titulo]) => ({
            chave, icone: chave, titulo, apoio: "Campinas", estado: "pronta", selo: "Pronta", abrir: "#matricula/1" })),
        donos: [{ nome: pessoa.nome, parte: "100%", pessoa_id: 3 }] },
    "/ficha/3": ficha, "/perfil/3": perfil, "/alvos/3/identidade": { falta: [] }, "/catalogo/3": [
        ...dados.catalogoFicha.filter(f => f.chave !== "cadastro_pf"),
        fontes.find(f => f.chave === "cadastro_pf"),
        { chave: "cnd_estadual", nome: "CND Estadual" }, { chave: "cnd_municipal", nome: "CND Municipal" },
    ],
    "/lista": { casos: [], pessoas: Array.from({ length: 40 }, (_, i) => ({
        ...pessoa, id: i + 1, nome: ["Marina Prado", "Daniel Ferraz", "Isabela Pereira", "Lucas Castro"][i % 4],
        papel: "Alvo", fonte: "Busca direta", casos: i % 4,
        // Todo cartão da conta traz um achado ou o convite de Completar Ficha.
        achados: i % 3 ? [{ texto: "Regular", tom: "ok" }] : [], completar: i % 3 === 0,
    })), paginas: 3 },
    "/sincronizar": { mais: false },
    "/emolumentos": {
        SP: { previa: 7.62, medido_em: "2026-09-25", municipios: { Campinas: { visualizacao: 23.39, certidao: 78.01 } } },
    },
};

const navegador = await chromium.launch({ channel: "chromium", executablePath: process.env.CHROMIUM_PATH });
async function gerarPDF() {
    const pagina = await navegador.newPage();
    await pagina.setContent(`<!doctype html><meta charset="utf-8">
        <style>body{font:16px/1.7 serif;padding:10%;color:#192d47;background:white}h1{font-size:22px}</style>
        <h1>Contrato de Prestação de Serviços</h1><p>Campinas, 21 de dezembro de 2026</p>
        <h2>Objeto do contrato</h2><p>As partes acordam a prestação dos serviços descritos no anexo deste contrato.</p>
        <p>Documento fictício para teste da prévia.</p>`);
    const pdf = await pagina.pdf({ format: "A4" });
    await pagina.close();
    return pdf;
}
const pdf = await gerarPDF();
const medicoes = [];
async function preparar(width, tema) {
    const height = width === 390 ? 844 : 900;
    const page = await navegador.newPage({ viewport: { width, height }, hasTouch: width === 390, reducedMotion: "reduce" });
    page.setDefaultTimeout(30000);
    await page.addInitScript(t => { if (window === top) localStorage.setItem("od-estudio-tema", t); }, tema);
    const erros = [], bloqueios = new Map(), posicoes = new Map(), falhas = new Set();
    page.on("pageerror", e => { erros.push(e.message); console.error(e.message); });
    function segurar(...caminhos) {
        const barreira = Promise.withResolvers();
        for (const caminho of caminhos) bloqueios.set(caminho, barreira.promise);
        return barreira.resolve;
    }
    // A resposta seguinte do caminho volta com erro do servidor.
    function falhar(caminho) {
        falhas.add(caminho);
        return () => falhas.delete(caminho);
    }
    await page.route("**/*", async route => {
        const req = route.request(), url = new URL(req.url()), { pathname } = url;
        // O visualizador de PDF usa os recursos internos do próprio Chromium.
        if (url.protocol === "chrome-extension:" || url.protocol === "chrome:") return route.continue();
        if (url.origin !== origem) {
            erros.push("URL externa " + pathname);
            return route.abort();
        }
        if (pathname === "/images/orgaos/ausente.png") return route.fulfill({ status: 404 });
        if (pathname === processos) {
            await bloqueios.get(processos);
            return route.fulfill({ contentType: "text/html", body: htmlProcessos });
        }
        if (pathname === "/app/processos/verificar-cobertura") {
            await bloqueios.get("/verificar-cobertura");
            return route.fulfill({ json: {
                coberto: false, numero_formatado: req.postDataJSON().numero, tribunal: "TJSP",
                motivo: "O tribunal deste processo ainda não está na cobertura do monitoramento.",
            } });
        }
        if (pathname.startsWith(processos + "/")) {
            await bloqueios.get(pathname.slice(processos.length));
            if (falhas.has(pathname.slice(processos.length))) return route.fulfill({ status: 500, json: { message: "Falha sintética" } });
            const json = resource(url, req);
            if (json) return route.fulfill({ json });
            erros.push(pathname);
            return route.abort();
        }
        if (/^\/(js|css|images|binary_files)\//.test(pathname)) {
            return route.fulfill({ path: caminhoPublico(pathname) });
        }
        const destino = paineis[pathname + url.search];
        if (destino) {
            await bloqueios.get(pathname);
            return route.fulfill({ contentType: "text/html", body: destino.replaceAll("https://oficialdata.com.br", origem) });
        }
        if (pathname.startsWith("/app/arquivos/") && pathname.endsWith("/preview")) {
            await bloqueios.get("/preview");
            return route.fulfill({ contentType: "application/pdf", body: pdf });
        }
        if (pathname === base) return route.fulfill({ contentType: "text/html", body: html });
        if (pathname === "/favicon.ico") return route.abort();
        const caminho = pathname.startsWith(base + "/") ? pathname.slice(base.length) : pathname;
        const resposta = respostas[caminho];
        if (!resposta) {
            erros.push(caminho);
            return route.abort();
        }
        await bloqueios.get(caminho);
        return route.fulfill({ json: resposta });
    });
    async function capturar(nome, seletor, carregada = false) {
        const bloco = page.locator(seletor).first();
        await bloco.waitFor();
        await page.evaluate(() => document.fonts.ready);
        if (!carregada) {
            assert.ok(await bloco.evaluate(el => {
                const alvo = el.closest('[aria-busy="true"]') || el.querySelector('[aria-busy="true"]');
                const aviso = alvo?.querySelector(".es-leitor");
                return aviso?.textContent.startsWith("Carregando ") && getComputedStyle(aviso).position === "absolute";
            }), nome);
            const barra = bloco.locator(".es-barra:visible, .es-caixa:visible").first();
            await barra.waitFor();
            assert.equal(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth), true, nome);
            await conferirCor(barra, "color-mix(in srgb, var(--edge) 85%, var(--icone))", "backgroundColor");
            assert.ok(await bloco.locator(".es-barra, .es-caixa").evaluateAll(barras => barras.every(el => {
                const css = getComputedStyle(el);
                return css.animationName === "none" && el.getAttribute("aria-hidden") === "true"
                    && css.backgroundColor !== getComputedStyle(document.body).backgroundColor;
            })), nome);
            const texto = await bloco.evaluate(el => {
                const copia = el.cloneNode(true);
                copia.querySelectorAll(".es-leitor, script, template").forEach(n => n.remove());
                return copia.textContent;
            });
            assert.doesNotMatch(texto, /Carregando|Buscando consultas/i);
            // Procure também fora do bloco medido, incluindo as árvores de
            // Consultas e dos painéis. Opções nativas não são textos da página.
            assert.equal(await page.evaluate(() => {
                function mensagem(raiz) {
                    const lista = document.createTreeWalker(raiz, NodeFilter.SHOW_ELEMENT | NodeFilter.SHOW_TEXT);
                    for (let no; (no = lista.nextNode());) {
                        if (no.shadowRoot && mensagem(no.shadowRoot)) return true;
                        if (no.nodeType !== Node.TEXT_NODE || !/Carregando|Buscando consultas/i.test(no.data)) continue;
                        if (no.parentElement.closest(".es-leitor, option, script, style, template")) continue;
                        if (no.parentElement.checkVisibility({ visibilityProperty: true })) return true;
                    }
                    return false;
                }
                return mensagem(document);
            }), false, nome);
        }
        if (carregada) assert.ok(await bloco.evaluate(el => !el.closest('[aria-busy="true"]')), nome);
        const { y, height: altura } = await bloco.boundingBox();
        if (carregada) {
            const deslocamento = Math.abs(y - posicoes.get(nome));
            assert.ok(deslocamento <= 2, nome + " mudou de posição em " + deslocamento + " px");
        } else posicoes.set(nome, y);
        const arquivo = pasta + "/" + nome + "-" + width + "-" + tema + (carregada ? "-dados" : "-espera");
        await page.screenshot({ path: arquivo + ".png", animations: "disabled" });
        return altura;
    }
    function medir(nome, espera, final) {
        const salto = Math.abs(espera - final);
        const resultado = { nome, width, tema, espera, final, salto };
        console.log(JSON.stringify(resultado));
        medicoes.push(resultado);
        assert.ok(salto <= 2, JSON.stringify(resultado));
    }
    return { page, segurar, falhar, capturar, medir, erros, tema, width };
}

async function testarFicha({ page, segurar, capturar, medir }) {
    const liberar = segurar("/ficha/3", "/perfil/3");
    const catalogo = segurar("/catalogo/3");
    await page.goto(origem + base + "#perfil/3");
    await page.locator('.es-abertura[data-esqueleto] .pfMesa').waitFor({ state: "attached" });
    // Os nove assuntos, o Histórico, o Relatório e o aviso já ocupam o lugar na espera, também no celular.
    const linhas = () => page.locator("#pfMenu .pfAssunto:visible").evaluateAll(els => els.map(el => {
        const { top, height } = el.getBoundingClientRect();
        return [el.querySelector("b").textContent, Math.round(top), Math.round(height)];
    }));
    const naEspera = await linhas();
    assert.equal(naEspera.length, 12);
    assert.equal(await page.locator('[popovertarget="pfMenu"], #pfV4 .odAbas').count(), 0);
    assert.ok(await page.locator("#pfMenu :is(button, a)").evaluateAll(els => els.every(el => el.inert)), "Nada se toca na espera");
    assert.equal(await page.locator(".pfSection[data-aberta]").count(), 0);
    // Mede o começo do conteúdo em relação à capa, que deve ocupar o mesmo espaço na espera.
    const altura = () => page.locator(".pfMesa").evaluate(el =>
        el.getBoundingClientRect().top - document.querySelector(".vHero > .vFlex").getBoundingClientRect().top);
    await capturar("ficha", "#pfV4");
    const inicio = await altura();
    liberar();
    await page.locator(".pfIdentity:not(.es-identidade)").waitFor({ state: "attached" });
    await capturar("ficha", "#pfV4", true);
    medir("ficha", inicio, await altura());
    const prontas = await linhas();
    assert.ok(prontas.length === 12 && prontas.every(([nome, top, height], i) => nome === naEspera[i][0]
        && Math.abs(top - naEspera[i][1]) <= 2 && Math.abs(height - naEspera[i][2]) <= 2), JSON.stringify({ naEspera, prontas }));
    await abrirFaltasFicha(page);
    const secoes = { oferta: ".pfFalta .pfRow[data-preset=cadastro_pf]", regioes: ".pfFalta [data-local=cnd_estadual]" };
    await page.locator("#pfOptions[data-esqueleto]").waitFor({ state: "attached" });
    const antesCatalogo = {};
    for (const [nome, seletor] of Object.entries(secoes)) {
        await page.locator(seletor).evaluate(el => el.scrollIntoView({ block: "center" }));
        antesCatalogo[nome] = await capturar(nome, seletor);
    }
    const ofertas = () => page.locator("#pfFaltas .pfLinha:visible").evaluateAll(lista => lista.map(el => ({
        grupo: el.closest("details").dataset.pfGrupo,
        chave: el.dataset.linha,
        local: el.dataset.lugar,
        altura: el.getBoundingClientRect().height,
    })));
    const alturas = await ofertas();
    const chavesOfertadas = new Set(respostas["/catalogo/3"].map(f => f.chave));
    assert.ok(alturas.some(f => !chavesOfertadas.has(f.chave)), "A espera inclui fontes que ainda precisam ser confirmadas");
    catalogo();
    await page.locator('#pfOptions .pfTopic').first().waitFor({ state: "attached" });
    assert.deepEqual(await ofertas(), alturas.filter(f => chavesOfertadas.has(f.chave)));
    for (const [nome, seletor] of Object.entries(secoes)) {
        await page.locator(seletor).evaluate(el => el.scrollIntoView({ block: "center" }));
        // As perguntas de Falta Consultar chegam acima da lista. Aqui a medida é a altura da linha.
        medir(nome, antesCatalogo[nome], (await page.locator(seletor).boundingBox()).height);
    }
}

async function testarConsultas({ page, segurar, capturar, medir }) {
    const liberar = segurar("/consultas", "/consultas/fichas");
    await page.goto(origem + base + "#consultas");
    const lista = page.locator("#list");
    await lista.waitFor();
    await page.locator("#list[data-esqueleto]").waitFor();
    assert.equal(await lista.locator(".es-servico").count(), 7);
    assert.match(await page.locator("#who").textContent(), /Quem Você Quer Consultar/);
    assert.match(await page.locator("#shortcuts").textContent(), /Buscar por/);
    const { width } = page.viewportSize();
    const painel = page.locator(width <= 920 ? "#cart" : ".order");
    const inicial = await painel.boundingBox();
    const espera = await capturar("consultas", "#list");
    liberar();
    await page.locator("#list .service").first().waitFor();
    await page.locator("#people .person").first().waitFor({ state: "attached" });
    const fim = await capturar("consultas", "#list", true);
    medir("consultas", espera, fim);
    assert.equal(fim, espera, "Altura de abertura de Consultas em " + width + " px");
    assert.deepEqual(await painel.boundingBox(), inicial);

    // Abaixo de 921 px a lista cresce com o conteúdo. A busca local por
    // "pro" deixa apenas Protestos e Processos em São Paulo.
    if (width <= 920) {
        await page.locator("#search").fill("pro");
        const linhas = lista.locator(":scope > .svc:visible");
        assert.equal(await linhas.count(), 2);
        const soma = await linhas.evaluateAll(itens => itens.reduce((altura, item) =>
            altura + item.getBoundingClientRect().height, 0));
        const altura = (await lista.boundingBox()).height;
        assert.ok(Math.abs(altura - soma) <= 2, `Consultas em ${width} px, lista de ${altura} px para ${soma} px de linhas`);
    }
}

async function testarHistorico({ page, segurar, capturar, medir }) {
    const liberar = segurar("/consultas/historico");
    await page.goto(origem + base + "#consultas/historico");
    await page.locator("#archive[aria-busy]").waitFor();
    const espera = await capturar("historico", "#archive");
    assert.equal(await page.locator(".es-historico").count(), 25);
    liberar();
    await page.locator("article.historyEntry").first().waitFor();
    medir("historico", espera, await capturar("historico", "#archive", true));
}

async function testarCarteira({ page, segurar, capturar, medir }) {
    const carteira = segurar("/carteira");
    await page.goto(origem + processos + "#processos");
    const espera = await capturar("carteira", ".casePages");
    carteira();
    await page.locator(".casePages article").first().waitFor();
    medir("carteira", espera, await capturar("carteira", ".casePages", true));

    await conferirRetorno(page, page.locator('#rail a[title="Documentos"]'));
    const filtros = segurar("/filtros");
    await page.locator(".portfolioTools button:has-text('Filtros')").click();
    await conferirGavetaEspera(page, "Filtrar Processos", "Opções de Filtro");
    filtros();
    await page.locator(gaveta + " select[name=origin]").waitFor();
    await page.keyboard.press("Escape");

    const pasta = segurar("/carteira");
    await page.evaluate(() => fillFolder(1));
    const opcoes = await capturar("pasta", "#folderOptions .choices");
    pasta();
    await page.locator("#folderOptions .checkline").first().waitFor();
    medir("pasta", opcoes, await capturar("pasta", "#folderOptions .choices", true));

    // Um filtro vazio não deve voltar a desenhar uma página com trinta linhas.
    const buscar = page.locator("#folderOptions input[type=search]");
    const vazio = page.locator("#folderOptions:not([aria-busy]) .choices .odVazio");
    await buscar.fill("Inexistente");
    await vazio.waitFor();
    const anterior = (await vazio.boundingBox()).height;
    const retomar = segurar("/carteira");
    await buscar.fill("Outro nome inexistente");
    const reserva = page.locator("#folderOptions[data-esqueleto] .choices .odVazio");
    await reserva.waitFor();
    assert.equal(await page.locator("#folderOptions .es-escolha").count(), 0);
    assert.ok(Math.abs((await reserva.boundingBox()).height - anterior) <= 2);
    retomar();
    await vazio.waitFor();
    assert.match(await vazio.innerText(), /Nenhum Processo Encontrado/);
}

// A seção Pessoas e o topo da carteira filtrada. A primeira abertura guarda a forma; a
// segunda espera reserva as mesmas pastas e pessoas, e o seletor não salta.
async function testarCarteiraPessoas({ page, segurar, capturar, medir, width }) {
    const celular = width === 390;
    await page.goto(origem + processos + "#processos");
    await page.locator(".casePages article").first().waitFor();
    if (!celular) {
        await page.locator(".peoplePane button.personLink").first().waitFor();
        const carteira = segurar("/carteira");
        await page.reload();
        const espera = await capturar("carteira-pessoas", ".peoplePane");
        assert.equal(await page.locator(".peoplePane .peopleList .personLink").count(), 8);
        carteira();
        // A espera repete as pessoas com o mesmo botão, inerte: só a lista real encerra a espera.
        await page.locator("#content:not([aria-busy]) .peoplePane button.personLink:not([aria-hidden])").first().waitFor();
        medir("carteira-pessoas", espera, await capturar("carteira-pessoas", ".peoplePane", true));
    }
    const filtro = segurar("/carteira");
    if (celular) await page.locator(".folderCompact select").selectOption("p:cliente:501");
    else await page.locator(".peoplePane .personLink", { hasText: "Ana Ribeiro" }).click();
    const topo = await capturar("pessoa-filtrada", ".libraryMain");
    // O topo nasce com os dados que a lista já tinha: nome, documento e a ficha.
    assert.equal(await page.locator(".personTop h2").innerText(), "Ana Ribeiro de Almeida");
    assert.equal(await page.locator(".personTop a").getAttribute("href"), "/app/investigacao/estudio#perfil/3");
    filtro();
    await page.locator(".casePages article").first().waitFor();
    medir("pessoa-filtrada", topo, await capturar("pessoa-filtrada", ".libraryMain", true));
}

async function testarAgenda({ page, segurar, capturar, medir }) {
    const agenda = segurar("/agenda");
    await page.goto(origem + processos + "#prazos");
    const espera = await capturar("agenda", ".agendaGrid");
    agenda();
    await page.locator(".calendarGrid .cellNum").first().waitFor();
    medir("agenda", espera, await capturar("agenda", ".agendaGrid", true));
}

async function testarMovimentacoes({ page, segurar, capturar, medir }) {
    const consulta = segurar("/atos");
    const notas = segurar("/50/detalhes");
    await page.goto(origem + processos + "#movimentacoes");
    const espera = await capturar("movimentacoes", ".mailbox");
    consulta();
    await page.locator(".msgMain").first().waitFor();
    const celular = page.viewportSize().width === 390;
    if (celular) {
        medir("movimentacoes", espera, await capturar("movimentacoes", ".mailbox", true));
        await page.locator(".msgMain").first().click();
    }
    await page.locator(".eventExtras[aria-busy]").scrollIntoViewIfNeeded();
    const inicio = await capturar("anotacoes", ".eventExtras");
    assert.ok(await page.locator(".extract .es-barra").isVisible());
    notas();
    await page.locator(".eventExtras:not([aria-busy]) .readActions").waitFor();
    medir("anotacoes", inicio, await capturar("anotacoes", ".eventExtras", true));
    assert.match(await page.locator(".extract").innerText(), /Inteiro teor do ato sintético/);
    if (!celular) medir("movimentacoes", espera, await capturar("movimentacoes", ".mailbox", true));
}

async function testarCalculos({ page, segurar, capturar, medir }) {
    const liberar = segurar("/calculos");
    await page.goto(origem + processos + "#calculos");
    const lista = await capturar("calculos", "[data-calc-lista] .calcLinha");
    liberar();
    await page.locator("[data-calc-lista] .calcNome").first().waitFor();
    medir("calculos", lista, await capturar("calculos", "[data-calc-lista] .calcLinha", true));
    const abrir = segurar("/calculos/1");
    await page.locator("[data-calc-lista] .calcNome").first().click();
    await capturar("calculo", "[data-calc-editor] .calcResumo");
    abrir();
    await page.locator(".calcResultado:not([data-espera] *) .calcTotal").waitFor();
    await capturar("calculo", "[data-calc-editor] .calcResumo", true);
    const novo = segurar("/calculos/novo");
    await page.goto(origem + processos + "#calculos/novo/sentenca");
    await page.locator("[data-calc-editor] [data-espera] .calcPassos").waitFor();
    await capturar("calculo-novo", "[data-calc-editor] .calcGrade");
    novo();
    await page.locator(".calcEditor:not([data-espera]) .calcPassos").waitFor();
    await capturar("calculo-novo", "[data-calc-editor] .calcGrade", true);
}

async function testarPessoas({ page, segurar, capturar, medir }) {
    const pessoas = segurar("/lista");
    await page.goto(origem + base + "#pessoas");
    const inicio = await capturar("pessoas", "#results");
    assert.deepEqual(await page.locator("#filters .odPilula").allTextContents(),
        ["Investigadas", "Pessoas Físicas", "Empresas", "Com Novidades"]);
    assert.equal(await page.locator("#results .es-pessoa").count(), 40);
    await page.emulateMedia({ reducedMotion: "no-preference" });
    const marca = page.locator("#results .es-barra").first();
    assert.equal(await marca.evaluate(el => getComputedStyle(el).animationName), "es-pulsar");
    await page.emulateMedia({ reducedMotion: "reduce" });
    assert.equal(await marca.evaluate(el => getComputedStyle(el).animationName), "none");
    pessoas();
    await page.locator("#results:not([aria-busy]) [data-row]").first().waitFor();
    medir("pessoas", inicio, await capturar("pessoas", "#results", true));
    assert.equal(await page.locator("#results [data-row]").count(), 40);
    assert.ok(await page.locator("#results od-paginacao").isVisible());
    // Na segunda busca lenta, a reserva deve seguir a última resposta curta.
    await page.route("**/lista?*", route => route.fulfill({ json: {
        pessoas: respostas["/lista"].pessoas.slice(0, 3), paginas: 1,
    } }), { times: 1 });
    await page.locator("#search").fill("Prado");
    await page.locator("#results [data-row]").nth(3).waitFor({ state: "detached" });
    await page.waitForFunction(() => document.querySelectorAll("#results [data-row]").length === 3);
    const proxima = segurar("/lista");
    await page.locator("#search").fill("Ferraz");
    await page.locator("#results[data-esqueleto]").waitFor();
    assert.equal(await page.locator("#results .es-pessoa").count(), 3);
    proxima();
    await page.locator("#results:not([aria-busy]) [data-row]").nth(39).waitFor();

    // Uma busca vazia reserva só o convite. A consulta antiga termina
    // depois da nova e não pode substituir o resultado mais recente.
    await page.route("**/lista?*", route => route.fulfill({ json: { pessoas: [], paginas: 1 } }), { times: 1 });
    await page.locator("#search").fill("Inexistente");
    await page.locator("#results:not([aria-busy]) .pessoaConvite").waitFor();
    const antiga = segurar("/lista");
    const respostaAntiga = page.waitForResponse(r => new URL(r.url()).searchParams.get("q") === "Pendente");
    await page.locator("#search").fill("Pendente");
    await page.locator("#results[data-esqueleto] .pessoaConvite .es-barra").first().waitFor();
    assert.equal(await page.locator("#results .es-pessoa").count(), 0);
    await page.route("**/lista?*", route => route.fulfill({ json: {
        pessoas: [{ ...pessoa, nome: "Ana Prado", papel: "Alvo", casos: 1 }], paginas: 1,
    } }), { times: 1 });
    await page.locator("#search").fill("Ana");
    await page.locator("#results:not([aria-busy]) [data-row]").getByText("Ana Prado").waitFor();
    antiga();
    await (await respostaAntiga).finished();
    await page.evaluate(() => new Promise(resolve => requestAnimationFrame(() => requestAnimationFrame(resolve))));
    assert.equal(await page.locator("#results [data-row]").count(), 1);
    assert.match(await page.locator("#results").innerText(), /Ana Prado/);
}

async function testarEmolumentos({ page, segurar, width }) {
    // O emolumento de referência abre pela Pesquisa Prévia, um dos atalhos do Início.
    if (width === 390) return;
    const tabela = segurar("/emolumentos");
    await page.goto(origem + base + "#inicio");
    await page.locator("#recent:not([aria-busy])").waitFor();
    await page.route("**/emolumentos", route => route.fulfill({ status: 503, json: {} }), { times: 1 });
    await page.locator('[data-act="fees:0"]').click();
    await page.locator("dialog.gaveta[open] .pe button", { hasText: "Tentar de Novo" }).click();
    await page.locator("dialog.gaveta[open] .corpo > .esqueletoGaveta[aria-busy]").waitFor();
    tabela();
    await page.locator("#uf").waitFor();
    assert.match(await page.locator(".fees").textContent(), /7,62/);
}

// O último listener do teste segura o primeiro clique simples para
// inspecionar o destino e simular o retorno pelo histórico.
async function conferirRetorno(page, link, conferir = async () => {}, conteudo = "#esDestino .wrap") {
    const estado = () => page.evaluate(() => ({
        caminho: document.querySelector("#studioHeading").innerText,
        acoes: document.querySelector("#studioActions").innerText,
        menu: [...document.querySelectorAll("#rail nav [aria-current]")].map(a => [a.title, a.getAttribute("aria-current")]),
    }));
    const anterior = await estado();
    await link.evaluate(el => {
        window.addEventListener("click", evento => {
            if (evento.defaultPrevented) throw new Error("O menu impediu a navegação");
            evento.preventDefault();
        }, { once: true });
        el.click();
    });
    await page.locator(conteudo).waitFor();
    assert.ok(await page.locator("#esDestino").evaluate(el => el.scrollWidth <= el.clientWidth));
    assert.equal(await page.locator("#rail nav [aria-current]").count(), 1);
    assert.equal(await link.getAttribute("aria-current"), "page");
    const resultado = await conferir();
    await page.evaluate(() => window.dispatchEvent(new PageTransitionEvent("pageshow", { persisted: true })));
    assert.equal(await page.locator("#esDestino:visible").count(), 0);
    assert.deepEqual(await estado(), anterior);
    return resultado;
}

// Quadros sem conteúdo entre o próximo clique e a resposta, contados a cada pintura.
async function vigiarQuadros(page, seletor) {
    await page.evaluate(alvo => {
        window.__quadrosVazios = 0;
        window.__vigiando = true;
        const conferir = () => {
            if (!window.__vigiando) return;
            if (!document.querySelector(alvo)) window.__quadrosVazios++;
            requestAnimationFrame(conferir);
        };
        document.addEventListener("click", () => requestAnimationFrame(conferir), { capture: true, once: true });
    }, seletor);
    return () => page.evaluate(() => (window.__vigiando = false, window.__quadrosVazios));
}

async function testarInicio({ page, segurar, capturar, medir }) {
    await page.goto(origem + processos);
    await page.locator("#content .overview .newsRow").first().waitFor();
    const aba = nome => page.locator("#appbar .sectionNav button", { hasText: nome });

    // Sem pedido, o Início volta pronto: nem esqueleto nem aria-busy.
    await aba("Processos").click();
    await page.locator(".casePages article").first().waitFor();
    await page.evaluate(() => {
        window.__ocupado = false;
        new MutationObserver(() => {
            if (document.querySelector("#content[aria-busy], #content [data-esqueleto], #content .es-barra")) window.__ocupado = true;
        }).observe(document.querySelector("#content"), { attributes: true, childList: true, subtree: true });
    });
    await aba("Visão Geral").click();
    await page.locator("#content .overview .newsRow").first().waitFor();
    assert.equal(await page.evaluate(() => window.__ocupado), false, "Início sem pedido mostrou espera");

    // Uma edição invalida o resumo. A volta ao Início espera /resumo com o esqueleto.
    await aba("Processos").click();
    await page.locator(".casePages article").first().waitFor();
    await page.evaluate(() => flag(50, { favorito: true }));
    const resumo = segurar("/resumo");
    const quadros = await vigiarQuadros(page, "#content .overview");
    await aba("Visão Geral").click();
    const espera = await capturar("inicio", "#content .overview");
    assert.equal(await page.locator('#content > .es-leitor[role="status"]').textContent(), "Carregando Início");
    const titulos = await page.locator("#content .homeGrid h2").evaluateAll(hs => hs.map(h => h.firstChild?.nodeType === 3 ? h.firstChild.data.trim() : ""));
    assert.deepEqual(titulos.slice(1), ["Para ler", "Agenda", "Seus Favoritos"]);
    // No celular a saudação esconde o botão da carteira, com ou sem dado.
    if (page.viewportSize().width > 820) assert.ok(await page.locator("#content .greeting button", { hasText: "Minha Carteira" }).isVisible());
    resumo();
    await page.locator("#content:not([aria-busy]) .overview .newsRow:not([tabindex])").first().waitFor();
    assert.equal(await quadros(), 0, "o Início ficou vazio entre o clique e a resposta");
    medir("inicio", espera, await capturar("inicio", "#content .overview", true));

    // Outro dia da semana: só a lista do dia espera a agenda.
    const agenda = segurar("/agenda");
    await page.locator("#content .weekStrip button").nth(3).click();
    const dia = await capturar("inicio-dia", "#content .dayPeek");
    assert.ok(await page.locator("#content .dailyList .es-barra").first().isVisible());
    agenda();
    await page.locator("#content:not([aria-busy]) .dailyList .taskName b:not(:has(.es-barra))").first().waitFor();
    medir("inicio-dia", dia, await capturar("inicio-dia", "#content .dayPeek", true));
}

// Cada gaveta abre no clique com o esqueleto único, e o conteúdo chega no lugar. Nenhuma
// fecha e reabre no caminho.
async function contarFechamentos(page) {
    await page.evaluate(() => {
        window.__fechamentos = 0;
        document.querySelector("dialog.painelProcessos")?.addEventListener("close", () => window.__fechamentos++);
    });
    return () => page.evaluate(() => window.__fechamentos);
}
const gaveta = "dialog.painelProcessos[open]";
async function conferirGavetaEspera(page, titulo, aviso) {
    const espera = page.locator(gaveta + " .corpo > .esqueletoGaveta[aria-busy]");
    await espera.waitFor();
    if (titulo) assert.equal(await page.locator(gaveta + " .gt h2").textContent(), titulo);
    else assert.equal(await page.locator(gaveta + " .gt h2 .es-barra").count(), 1);
    assert.equal(await espera.locator(".es-leitor").textContent(), "Carregando " + aviso);
    assert.equal(await espera.locator(".esOpcao").count(), 4);
    assert.equal(await page.locator(gaveta + " .pe > .es-caixa").count(), 1);
}
async function fecharGaveta(page) {
    await page.locator(gaveta + " [data-a=close]").click();
    await page.locator(gaveta).waitFor({ state: "detached" });
}

async function testarGavetas({ page, segurar, falhar }) {
    await page.goto(origem + processos);
    await page.locator("#content .overview .dailyList .taskName").first().waitFor();
    const pedidos = [];
    page.on("request", req => pedidos.push(new URL(req.url()).pathname));
    const tarefa = j => page.locator("#content .dailyList .taskName").nth(j);

    // Compromisso: a primeira abertura espera as observações.
    const compromisso = segurar("/50/compromissos/1");
    await tarefa(0).click();
    const fechou = await contarFechamentos(page);
    await conferirGavetaEspera(page, "Prazo", "Compromisso");
    await page.screenshot({ path: pasta + "/gaveta-compromisso-" + page.viewportSize().width + "-" + (await temaDe(page)) + "-espera.png", animations: "disabled" });
    const cabecalho = () => page.locator(gaveta).evaluate(el => [".gt", ".selo", "h2"].map(q => el.querySelector(q).offsetHeight));
    const naEspera = await cabecalho();
    compromisso();
    await page.locator(gaveta + " .modoEstudio .pre").waitFor();
    assert.ok((await cabecalho()).every((v, i) => Math.abs(v - naEspera[i]) <= 1), "O cabeçalho mudou de tamanho");
    assert.match(await page.locator(gaveta + " .modoEstudio").innerText(), /Observações privadas do compromisso/);
    await page.screenshot({ path: pasta + "/gaveta-compromisso-" + page.viewportSize().width + "-" + (await temaDe(page)) + "-dados.png", animations: "disabled" });

    // Ato de Origem troca o corpo da mesma gaveta, sem fechar.
    const detalhes = segurar("/50/detalhes");
    await page.locator(gaveta + " .modoEstudio button", { hasText: "Ato de Origem" }).click();
    await conferirGavetaEspera(page, "Publicação do DJEN", "Documento do Processo");
    detalhes();
    await page.locator(gaveta + " .docSheet h2").waitFor();
    assert.equal(await fechou(), 0, "a gaveta fechou e reabriu");
    await fecharGaveta(page);

    // Aberto de novo, o compromisso já tem as observações e abre pronto.
    await page.evaluate(() => {
        window.__esperou = false;
        new MutationObserver(() => {
            if (document.querySelector("dialog.painelProcessos .esqueletoGaveta")) window.__esperou = true;
        }).observe(document.body, { childList: true, subtree: true });
    });
    await tarefa(0).click();
    await page.locator(gaveta + " .modoEstudio .pre").waitFor();
    assert.equal(await page.evaluate(() => window.__esperou), false, "a gaveta rápida mostrou esqueleto");
    await fecharGaveta(page);

    // Dois cliques seguidos pedem e abrem uma só gaveta.
    const segundo = segurar("/51/compromissos/2");
    await tarefa(1).dblclick();
    await conferirGavetaEspera(page, "Audiência", "Compromisso");
    const fechouSegundo = await contarFechamentos(page);
    segundo();
    await page.locator(gaveta + " .modoEstudio .pre").waitFor();
    assert.equal(pedidos.filter(caminho => caminho.endsWith("/51/compromissos/2")).length, 1);
    assert.equal(await page.locator("dialog.painelProcessos[open]").count(), 1);
    assert.equal(await fechouSegundo(), 0);
    await fecharGaveta(page);

    // A falha fica no lugar do corpo, com a gaveta aberta e a nova tentativa.
    const terceiro = segurar("/52/compromissos/3");
    const recusar = falhar("/52/compromissos/3");
    await tarefa(2).click();
    await conferirGavetaEspera(page, "Reunião", "Compromisso");
    terceiro();
    await page.locator(gaveta + " .pe button", { hasText: "Tentar de Novo" }).waitFor();
    assert.equal(await page.locator(gaveta + " .corpo .es-barra").count(), 0);
    assert.equal(await page.locator(gaveta + " .gt h2").textContent(), "Reunião");
    recusar();
    await page.locator(gaveta + " .pe button", { hasText: "Tentar de Novo" }).click();
    await page.locator(gaveta + " .modoEstudio .pre").waitFor();
    await fecharGaveta(page);

    // Novo Compromisso: o formulário chega com o seletor.
    const carteira = segurar("/carteira");
    await page.locator("#content .dayPeek .ib[aria-label='Novo Compromisso']").click();
    await conferirGavetaEspera(page, "Novo Compromisso", "Novo Compromisso");
    carteira();
    await page.locator(gaveta + " form select[name=ci] option").first().waitFor({ state: "attached" });
    await fecharGaveta(page);

    // Cobertura do Tribunal.
    const cobertura = segurar("/verificar-cobertura");
    await page.evaluate(() => { quoteCNJ(cases[51].cnj); });
    await conferirGavetaEspera(page, null, "Cobertura do Tribunal");
    cobertura();
    await page.locator(gaveta + " .modoEstudio > p").waitFor();
    await fecharGaveta(page);

    // Documento do Processo: a espera é a mesma das outras gavetas.
    await page.goto(origem + processos + "#trilha/50");
    await page.locator(".trailActions button", { hasText: "Ler" }).first().click();
    await page.locator(gaveta + " .docSheet h2").waitFor();
    await fecharGaveta(page);
    await page.goto(origem + processos + "#trilha/51");
    await page.locator(".trailActions button", { hasText: "Ler" }).first().waitFor();
    const ato = segurar("/atos");
    await page.locator(".trailActions button", { hasText: "Ler" }).first().click();
    await conferirGavetaEspera(page, "Publicação do DJEN", "Documento do Processo");
    await page.screenshot({ path: pasta + "/gaveta-documento-" + page.viewportSize().width + "-" + (await temaDe(page)) + "-espera.png", animations: "disabled" });
    ato();
    await page.locator(gaveta + " .docSheet h2").waitFor();
    assert.match(await page.locator(gaveta + " .docSheet").innerText(), /Inteiro teor do ato sintético/);
    await page.screenshot({ path: pasta + "/gaveta-documento-" + page.viewportSize().width + "-" + (await temaDe(page)) + "-dados.png", animations: "disabled" });
}
const temaDe = page => page.evaluate(() => document.body.classList.contains("dark") ? "dark" : "light");

// O link de Processos no menu do Estúdio desenha o Início com as folhas de
// Processos, na forma da última visita.
async function testarEntradaProcessos({ page, segurar, capturar, medir }) {
    await page.clock.setFixedTime(new Date("2026-12-16T12:00:00-03:00"));
    await page.goto(origem + processos);
    await page.locator("#content .overview .newsRow").first().waitFor();
    await page.waitForFunction(() => sessionStorage.getItem("od-estudio-listas:/app/processos/studio"));
    await page.goto(origem + base + "#pessoas");
    await page.locator("#results [data-row]").first().waitFor();
    await page.locator('#esDestino[data-processos="pronto"]').waitFor({ state: "attached" });
    const link = page.locator('#rail a[href="/app/processos/studio"]');
    assert.ok(await link.evaluate(el => {
        for (const opcoes of [{ ctrlKey: true }, { metaKey: true }, { button: 1 }, { shiftKey: true }, { altKey: true }, {}]) {
            const interceptar = Object.keys(opcoes).length ? window : el;
            interceptar.addEventListener("click", evento => evento.preventDefault(), { once: true });
            el.dispatchEvent(new MouseEvent("click", { bubbles: true, cancelable: true, ...opcoes }));
            if (!document.querySelector("#esDestino").hidden) return false;
        }
        // Com outra seção no endereço, nada é desenhado no lugar dela.
        el.href = "/app/processos/studio#trilha/50";
        window.addEventListener("click", evento => evento.preventDefault(), { once: true });
        el.click();
        el.href = "/app/processos/studio";
        return document.querySelector("#esDestino").hidden;
    }), "processos");
    const { espera, textos } = await conferirRetorno(page, link, async () => ({
        espera: await capturar("entrada", "#esDestino .overview"),
        textos: await Promise.all(["#studioHeading", "#studioActions", "#esDestino main"].map(seletor =>
            page.locator(seletor).evaluate(textosVisiveis, false))),
    }), "#esDestino main");
    assert.equal(await page.locator("#esDestino .es-leitor").count(), 0);

    // No segundo clique, o documento real só chega depois da captura do quadro que o Chromium mostra.
    const tema = await temaDe(page);
    const liberar = segurar(processos);
    if (page.viewportSize().width === 390) await page.locator("#menu").click();
    const cdp = await page.context().newCDPSession(page);
    const pedido = page.waitForRequest(origem + processos);
    await link.click({ noWaitAfter: true });
    await pedido;
    const { data } = await cdp.send("Page.captureScreenshot", { format: "png" });
    liberar();
    await page.waitForURL(origem + processos);
    await cdp.detach();
    writeFileSync(pasta + "/entrada-" + page.viewportSize().width + "-" + tema + "-clique.png", Buffer.from(data, "base64"));
    const fim = await capturar("entrada", "#content .overview", true);
    conferirTextos("processos", textos, await Promise.all(["#studioHeading", "#studioActions", "body > main"].map(seletor =>
        page.locator(seletor).evaluate(textosVisiveis, true))));
    medir("entrada", espera, fim);
}
const destinos = {
    relatorios: "/app/relatorios/historico", documentos: "/app/arquivos",
    monitoramento: "/app/monitoramento", tarefas: "/app/tarefas", equipe: "/app/perfil/equipe", planos: "/app/planos",
};

function textosVisiveis(raiz, carregada) {
    const textos = [];
    const nos = document.createTreeWalker(raiz, NodeFilter.SHOW_ELEMENT | NodeFilter.SHOW_TEXT);
    for (let no; (no = nos.nextNode());) {
        const el = no.nodeType === Node.TEXT_NODE ? no.parentElement : no;
        if (el.closest(".es-barra, .es-caixa, .es-leitor, option")
            || !el.checkVisibility({ visibilityProperty: true, opacityProperty: true })) continue;
        if (no.nodeType === Node.TEXT_NODE) {
            const texto = no.data.replace(/\s+/g, " ").trim();
            if (!texto) continue;
            const tipo = el.closest("h1, h2, p, label")?.localName || (el.closest("button, a") ? "ação" : "texto");
            // No Blade, a contagem entre parênteses, a quota em bytes e o
            // separador de totais podem vir no mesmo nó que o rótulo fixo.
            const trechos = carregada && el.closest("#studioActions, #summary")
                ? texto.split(/(?<=\()[\d.]+(?=\))|\s+[\d.,]+ [KMGT]?B$|\s+·$/) : [texto];
            for (const trecho of trechos) if (trecho) textos.push({ tipo, texto: trecho });
        } else if (el.matches("button[aria-label], a[aria-label]") && !el.innerText.trim()) {
            // No celular, a ação do topo fica só com o ícone: vale o nome dela.
            textos.push({ tipo: "ação", texto: el.getAttribute("aria-label") });
        } else if (el.matches("input:placeholder-shown")) {
            textos.push({ tipo: "busca", texto: el.placeholder });
        } else if (el.matches("select")) {
            for (const opcao of el.options) {
                if (!opcao.hidden) textos.push({ tipo: opcao.selected ? "selecionada" : "opção", texto: opcao.label });
            }
        }
    }
    return textos;
}

async function textosPainel(page, carregada = false) {
    const conteudo = carregada ? ".workspace .wrap" : "#esDestino .wrap";
    return Promise.all(["#studioHeading", "#studioActions", conteudo].map(seletor =>
        page.locator(seletor).evaluate(textosVisiveis, carregada)));
}

function conferirTextos(nome, previa, pagina) {
    // Compare na ordem de leitura, sem reutilizar um rótulo repetido nem
    // aceitar, por exemplo, "Investigação 50" no lugar de "Investigação 5".
    for (const [i, trechos] of previa.entries()) {
        // Uma tela sem ação no topo também não anuncia nenhuma na prévia.
        assert.ok(trechos.length || !pagina[i].length, nome + " sem texto na prévia");
        let inicio = 0;
        for (const { tipo, texto } of trechos) {
            const pos = pagina[i].findIndex((item, j) => j >= inicio && item.tipo === tipo && item.texto === texto);
            assert.ok(pos >= 0, `Texto da prévia ausente no Blade de ${nome} (${tipo}) "${texto}"`);
            inicio = pos + 1;
        }
    }
}

async function testarPainel({ page, segurar, capturar, medir, tema }, nome, caminho) {
    await page.goto(origem + base + "#pessoas");
    await page.locator("#results [data-row]").first().waitFor();
    const liberar = segurar(caminho);
    const url = caminho + "?estudio=1";
    const link = page.locator(`#rail a[href="${url}"]`);
    // Cliques modificados e cliques já tratados não alteram a página atual.
    assert.ok(await link.evaluate(el => {
        for (const opcoes of [{ ctrlKey: true }, { metaKey: true }, { button: 1 }, { shiftKey: true }, { altKey: true }, {}]) {
            const interceptar = Object.keys(opcoes).length ? window : el;
            interceptar.addEventListener("click", evento => evento.preventDefault(), { once: true });
            el.dispatchEvent(new MouseEvent("click", { bubbles: true, cancelable: true, ...opcoes }));
            if (!document.querySelector("#esDestino").hidden) return false;
        }
        return true;
    }), nome);
    const verPedidos = async (prefixo, pronta = false) => {
        await page.locator(prefixo + "#pedidos").evaluate(el => el.scrollIntoView({ block: "start" }));
        return capturar("pedidos", prefixo + ".relPedidos", pronta);
    };
    const { espera, pedidos, textos, ofertas } = await conferirRetorno(page, link, async () => ({
        espera: await capturar(nome, "#esDestino .wrap"),
        textos: await textosPainel(page),
        pedidos: nome === "relatorios" ? await verPedidos("#esDestino ") : null,
        ofertas: nome === "relatorios" ? await page.locator("#esDestino .relCards h3").allTextContents() : null,
    }));
    assert.equal(await page.locator('#rail nav [aria-current="page"]').getAttribute("title"), "Pessoas");
    assert.ok(await page.locator("#search").isEnabled());

    // No segundo clique, o link abre o documento normalmente. A resposta só
    // é liberada depois da captura do quadro que o Chromium está mostrando.
    if (page.viewportSize().width === 390) await page.locator("#menu").click();
    const cdp = await page.context().newCDPSession(page);
    const pedido = page.waitForRequest(origem + url);
    await link.click({ noWaitAfter: true });
    await pedido;
    const { data } = await cdp.send("Page.captureScreenshot", { format: "png" });
    liberar();
    await page.waitForURL(origem + url);
    await cdp.detach();
    writeFileSync(pasta + "/" + nome + "-" + page.viewportSize().width + "-" + tema + "-espera.png", Buffer.from(data, "base64"));
    const fim = await capturar(nome, ".workspace .wrap", true);
    conferirTextos(nome, textos, await textosPainel(page, true));
    if (ofertas !== null) {
        assert.deepEqual(ofertas, await page.locator(".workspace .relCards h3").allTextContents());
    }
    medir(nome, espera, fim);
    if (pedidos !== null) medir("pedidos", pedidos, await verPedidos(".workspace ", true));
    if (nome === "planos") await conferirRetorno(page, page.locator('#rail a[title="Monitoramento"]'));
    if (nome === "documentos") {
        const falha = segurar("/preview");
        await page.locator("#list .entry .open").first().click();
        const alvo = "dialog[open] .file-preview";
        await page.locator(alvo).evaluate(el => el.scrollIntoView({ block: "center" }));
        await page.locator(alvo + " .es-documento").waitFor();
        assert.equal(await page.locator(alvo + ' .es-leitor[role="status"]').textContent(), "Carregando Prévia do PDF");
        assert.ok(await page.locator(alvo + " iframe").isHidden());
        await page.locator(alvo + " iframe").dispatchEvent("error");
        await page.locator(alvo + ":not([aria-busy]) [role=alert]").waitFor();
        assert.equal(await page.locator(alvo + " .es-documento").count(), 0);
        falha();
        const arquivo = segurar("/preview");
        await page.locator(alvo).getByRole("button", { name: "Tentar de Novo" }).click();
        const inicio = await capturar("previa", alvo);
        const visualizador = page.waitForEvent("framenavigated", frame => frame.url().startsWith("chrome-extension:"));
        arquivo();
        await page.locator(alvo + ":not([aria-busy]) iframe").waitFor();
        const viewer = await visualizador;
        await viewer.locator("pdf-viewer").waitFor();
        await viewer.waitForFunction(() => document.querySelector("pdf-viewer")
            ?.shadowRoot?.querySelector("viewer-toolbar")?.docLength === 1);
        medir("previa", inicio, await capturar("previa", alvo, true));
    }
    await page.goBack();
    await page.locator("#results [data-row]").first().waitFor();
    assert.equal(await page.locator("#esDestino:visible").count(), 0);
}
async function testarAlertas({ page, segurar, capturar, medir }) {
    const lista = segurar("/alertas");
    await page.goto(origem + base + "#alertas");
    const corpo = page.locator(".alertasLista");
    await corpo.locator(".es-linha").first().waitFor();
    assert.equal(await corpo.getAttribute("aria-busy"), "true");
    const espera = await capturar("alertas", ".alertasLinha");
    lista();
    await corpo.getByText("Nova Intimação").waitFor();
    assert.equal(await corpo.getAttribute("aria-busy"), null);
    medir("alertas", espera, await capturar("alertas", ".alertasLinha", true));

    const avisos = segurar("/alertas/avisos");
    await page.getByRole("button", { name: "Configurar Avisos" }).click();
    const gaveta = page.locator("dialog.alertasGaveta[open]");
    await gaveta.locator(".esqueletoGaveta[aria-busy]").waitFor();
    await capturar("alertas-avisos", "dialog.alertasGaveta[open]");
    avisos();
    await gaveta.getByRole("switch", { name: "E-mail" }).waitFor();
    assert.equal(await gaveta.locator("[data-espera]").count(), 0);
}
async function testarImovel({ page, segurar, capturar, medir }) {
    for (const tipo of ["matricula", "imovel"]) {
        const caminho = "/" + tipo + "/4";
        const liberar = segurar(caminho);
        if (tipo === "matricula") {
            await page.goto(origem + base + "#" + caminho.slice(1), { waitUntil: "domcontentloaded" });
        } else {
            await page.evaluate(rota => { location.hash = rota; }, caminho.slice(1));
        }
        const espera = await capturar(tipo, ".imHero");
        liberar();
        await page.locator(".imPagina:not([aria-busy]) .imHeroTopo h2").waitFor();
        assert.equal(await page.locator("[data-im-esqueleto]").count(), 0);
        medir(tipo, espera, await capturar(tipo, ".imHero", true));
    }
}
const testes = {
    ...Object.fromEntries(Object.entries(destinos).map(([nome, caminho]) =>
        [nome, contexto => testarPainel(contexto, nome, caminho)])),
    pessoas: testarPessoas, emolumentos: testarEmolumentos,
    ficha: testarFicha, imovel: testarImovel, consultas: testarConsultas, historico: testarHistorico,
    carteira: testarCarteira, carteiraPessoas: testarCarteiraPessoas, agenda: testarAgenda, atos: testarMovimentacoes, calculos: testarCalculos,
    inicio: testarInicio, gavetas: testarGavetas, entrada: testarEntradaProcessos,
    alertas: testarAlertas,
};
// ESQUELETO_TESTES=inicio,gavetas roda só esses, para conferir uma área.
const escolhidos = process.env.ESQUELETO_TESTES?.split(",");
try {
    const lista = escolhidos ? escolhidos.map(nome => testes[nome]) : Object.values(testes);
    const largurasDaSuíte = [1440, 390];
    if (lista.includes(testarFicha)) largurasDaSuíte.push(1366, 320);
    if (lista.includes(testarConsultas)) largurasDaSuíte.push(820);
    for (const width of larguras(largurasDaSuíte)) for (const tema of temas(["light", "dark"])) {
        const porLargura = width === 820 ? lista.filter(t => t === testarConsultas)
            : [1366, 320].includes(width) ? lista.filter(t => t === testarFicha) : lista;
        for (const executar of porLargura) {
            const contexto = await preparar(width, tema);
            try {
                await executar(contexto);
                assert.deepEqual(contexto.erros, []);
            } finally {
                await contexto.page.close();
            }
        }
    }
    writeFileSync(pasta + "/alturas.json", JSON.stringify(medicoes, null, 2));
} finally {
    await navegador.close();
}
