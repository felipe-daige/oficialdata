// Os registros de Integridade na Ficha, na gaveta do resultado, na página e na folha da fonte.
import assert from "node:assert/strict";
import { mkdirSync, readFileSync } from "node:fs";
import { chromium } from "./Admin/playwright.mjs";
import { larguras, temas } from "./cenarios.mjs";
import { abrirCategoriaFicha, componentes } from "./estudio-componentes.mjs";

const base = "/app/investigacao/estudio";
const pessoa = { id: 501, nome: "Horizonte Serviços Ltda", documento: "11222333000181", tipo_pessoa: "PJ" };
const familia = { ceis: "integridade", improbidade: "integridade", certidao_tcu: "certidoes" };
const atributo = dados => JSON.stringify(dados).replaceAll('"', "&quot;");
const html = componentes(readFileSync("resources/views/autenticado/investigacao/estudio.blade.php", "utf8")
    .replace(/data-(familias|categorias)="[^"]*"/g, (_, nome) => "data-" + nome + '="' + atributo(familia) + '"'))
    .replace(/{{.*?}}/g, "test").replace('data-saldo="test"', 'data-saldo="150"');
const lei = "LEI 8666 - ART. 87, III - PELA INEXECUÇÃO TOTAL OU PARCIAL DO CONTRATO A ADMINISTRAÇÃO PODERÁ APLICAR AO CONTRATADO AS SEGUINTES SANÇÕES; <img src=x onerror=alert(1)>";
const sancao = (titulo, vigente, data) => ({
    titulo, tipo: "Impedimento/proibição de contratar com prazo determinado", data, periodo: "Até 14/09/" + (vigente ? 2027 : 2022),
    selo: vigente ? ["at", "Vigente"] : ["nao", "Encerrada"],
    campos: [["Início", data], ["Término", "14/09/" + (vigente ? 2027 : 2022)], ["Processo", "24.0.000039233-9"], ["Estado", "RS"], ["Fundamentação Legal", lei]]
        .map(([rotulo, valor]) => ({ rotulo, valor })),
    linha: { nome: titulo, apoio: "Rio Grande do Sul", classe: "impedimento", junta: null, icone: "cadeado", tom: vigente ? "" : "fora",
        meio: ["Impedimento", ""], fim: ["Até 14/09/" + (vigente ? 2027 : 2022), vigente ? "Faltam 8 meses" : "Encerrada"], parte: vigente ? 60 : 100 },
});
const inidonea = i => { const s = sancao("Controladoria Modelo " + i, true, "10/10/202" + i);
    return { ...s, linha: { ...s.linha, classe: "inidoneidade", icone: "proibido", tom: "at", meio: ["Inidoneidade", "Vale em todo o país"] } }; };
// O mesmo ato, com o órgão escrito de dois jeitos.
const repetido = titulo => { const s = sancao(titulo, true, "15/09/2020"); return { ...s, linha: { ...s.linha, junta: "24" } }; };
const topo = (descricao, colunas, selo, aviso = null) => ({ descricao, colunas, selo, aviso });
const ceis = { total: 65, por_orgao: true, vigentes: 10, ...topo('Cadastro de Empresas Inidôneas e Suspensas', ['Órgão', 'Sanção', 'Vale Até'], ['at', '10 Vigentes'],
    { tom: 'at', icone: 'proibido', forte: 'Não pode contratar com nenhum órgão público.', texto: 'São 4 inidoneidades, a mais longa até 14/09/2027.' }), registros: [
    sancao("Câmara Municipal de Exemplo", false, "14/09/2020"),
    repetido("Prefeitura Municipal de Porto Alegre (RS)"), repetido("PREFEITURA DE PORTO ALEGRE"),
    ...Array.from({ length: 4 }, (_, i) => sancao("Órgão Modelo " + i, true, "15/09/202" + i)),
    ...Array.from({ length: 4 }, (_, i) => inidonea(i)),
] };
const improbidade = { total: 1, por_orgao: false, vigentes: 0, ...topo('Condenações no CNJ', ['Processo', 'Nome no Processo', 'Documento'], ['at', '1 Registro']), registros: [{ titulo: "Processo 0011187-34.2009.4.05.8400", tipo: "", data: null,
    periodo: "", selo: null, campos: [{ rotulo: "Nome", valor: "Horizonte Serviços Ltda" }], linha: { nome: "0011187-34.2009.4.05.8400", apoio: "", classe: null, junta: null,
        icone: "martelo", tom: "at", meio: ["Horizonte Serviços Ltda", ""], fim: ["11.222.333/0001-81", ""], parte: null } }] };
const bases = { total: 0, por_orgao: false, vigentes: 0, ...topo('4 bases consultadas em uma certidão', ['Base', 'Resultado', 'Emissor'], ['ok', 'Nada Consta']), registros: ["Licitantes Inidôneos", "CEIS", "CNEP", "CNIA"].map(titulo => ({
    titulo, tipo: "TCU", data: null, periodo: "", selo: ["ok", "Nada Consta"], campos: [{ rotulo: "Resultado", valor: "NADA CONSTA" }],
    linha: { nome: titulo, apoio: "", classe: null, junta: null, icone: "feito", tom: "ok", meio: ["Nada Consta", ""], fim: ["TCU", ""], parte: null } })) };
const nomes = { ceis: "CEIS", improbidade: "Improbidade (CNJ)", certidao_tcu: "Certidão Consolidada do TCU" };
const sancoes = { ceis, improbidade, certidao_tcu: bases };
const detalhes = (lote, chave) => "/app/consulta/lote/" + lote + "?fonte=" + chave;
const govbr = '/images/orgaos/govbr.png';
const ficha = { p: pessoa, marcas: { ceis: { logo: govbr } }, origens: [], casos: [], dados: { historico: ["ceis", "improbidade"].map(chave => ({
    chave, origem: nomes[chave], estado: "Consultado", resumo: "Consta", indicador: { estado: "irregular", label: "Consta" },
    consultado_em: "30/12/2026", detalhes_url: detalhes(9901, chave), sancao: sancoes[chave],
})) } };
const raiz = { id: "alvo", rotulo: pessoa.nome, documento: pessoa.documento, tipo_pessoa: "PJ", estado: "raiz" };
const perfil = { rede: { raiz: "alvo", nos: [raiz], arestas: [] }, pessoas: { alvo: pessoa.id }, estado: {}, revisao: 0 };
const fonte = chave => ({ chave, nome: nomes[chave], orgao: "Órgão", logo: null, estado: chave === "certidao_tcu" ? "Nada Consta" : "Consta",
    tom: chave === "certidao_tcu" ? "ok" : "restricao", fato: "Consta", frase: "A fonte apontou uma ocorrência na consulta.", data: "2026-12-30",
    comprovante_url: null, resultado_id: 901, linhas: [], itens: [], sancao: sancoes[chave] });
const resultado = id => ({
    lote: { id, numero: String(id), final: true, pessoas: 1, fontes: 2, achados: 2, manchete: "Consta", apoio: "Consulta" },
    pessoas: [{ ...pessoa, chave: "p:501", pessoa_id: 501, pj: true, nivel: "restricao", veredito: "Consta", achados: [],
        assuntos: [{ chave: "sancoes", titulo: "Sanções", fontes: ["ceis", "improbidade"].map(fonte) },
            { chave: "certidoes", titulo: "Certidões", fontes: [fonte("certidao_tcu")] }],
        contagem: { fontes: 3, achados: 2, sem_resposta: 0 } }],
});
const detalhe = { contatos: [], processos: [], credito: null, dividas: [], certidoes: [{ fonte: "certidao_tcu", nome: nomes.certidao_tcu, estado: "negativa", validade: null, comprovante_url: null, motivo: null, processo: null, valor: null, bases }],
    resumo: { previstas: 0, feitas: 0, processos: 0, tribunais_com_processo: 0, enderecos: 0, telefones: 0, emails: 0,
        tribunais: [], falhas: [], inconclusivos: [], sem_resultados: [] } };
const arquivo = process.env.ESTUDIO_CAPTURAS;
if (arquivo) mkdirSync(arquivo, { recursive: true });
const browser = await chromium.launch({ executablePath: process.env.CHROMIUM_PATH });

async function testar(width, tema) {
    const p = await browser.newPage({ viewport: { width, height: 900 }, reducedMotion: "reduce", locale: "pt-BR", hasTouch: width === 390 });
    p.setDefaultTimeout(10000);
    const erros = [];
    p.on("pageerror", erro => erros.push(erro.stack));
    p.on("dialog", d => { erros.push("Texto da fonte executou como código"); d.dismiss(); });
    await p.route("**/*", async route => {
        const { hostname, pathname } = new URL(route.request().url()), json = dados => route.fulfill({ json: dados });
        if (hostname !== "localhost") { erros.push(hostname); return route.abort(); }
        if (pathname === base) return route.fulfill({ body: html, contentType: "text/html" });
        if (/^\/(js|css|images|binary_files)\//.test(pathname)) return route.fulfill({ path: "public" + pathname });
        if (pathname === base + "/inicio") return json({ casos: [], voltar: [], mudancas: [], atalhos: {} });
        if (pathname === base + "/lista") return json({ pessoas: [pessoa], paginas: 1 });
        if (pathname === base + "/sincronizar") return json({});
        if (pathname === base + "/consultas/fichas") return json({ pessoas: [{ ...pessoa, historico: [] }], paginas: 1 });
        if (pathname === base + "/consultas/historico") return json({ itens: [], paginas: 1, indice: [] });
        if (pathname === base + "/consultas") return json({ itens: [] });
        if (pathname === base + "/ficha/501") return json(ficha);
        if (pathname === base + "/perfil/501") return json(perfil);
        if (pathname === base + "/catalogo/501") return json([]);
        if (pathname === base + "/consultas/alvos") return json({ encontrados: [], nao_encontrados: [] });
        const andamento = pathname.match(/\/lote\/(\d+)\/status$/);
        if (andamento) return json({ status: "concluido", rede: { status: "concluido", total_alvos: 1, alvos: [{ ...pessoa, pessoa_id: 501, resultado_id: 901,
            fontes: [{ chave: "certidao_tcu", nome: nomes.certidao_tcu, estado: "recebida", quantidade: null }] }] } });
        const lote = pathname.match(/\/consultas\/lote\/(\d+)(?:\/(resultado|pessoa\/p:501))?$/);
        if (lote) return json(lote[2] === "resultado" ? resultado(Number(lote[1])) : detalhe);
        if (pathname === "/favicon.ico") return route.abort();
        if (pathname === "/app/eventos-uso") return route.fulfill({ status: 204 });
        erros.push("Rota inesperada " + pathname);
        return route.abort();
    });
    const g = p.locator("dialog.gaveta[open]");
    const ir = hash => p.evaluate(h => { location.hash = h; }, hash);
    const foto = async nome => { if (arquivo) await p.screenshot({ path: `${arquivo}/${nome}-${width}-${tema}.png`, animations: "disabled" }); };
    const conferir = async (alvo, rotulo) => {
        const m = await alvo.evaluate(el => ({ excesso: el.scrollWidth - el.clientWidth,
            letras: [...el.querySelectorAll("*")].filter(x => x.checkVisibility() && [...x.childNodes].some(n => n.nodeType === 3 && n.textContent.trim())
                && parseFloat(getComputedStyle(x).fontSize) < 14).map(x => x.textContent) }));
        assert.ok(m.excesso <= 1, rotulo + " tem estouro de " + m.excesso + " px");
        assert.deepEqual(m.letras, [], rotulo + " tem texto menor que 14 px");
    };
    try {
        await p.goto("http://localhost" + base + "#perfil/501", { waitUntil: "domcontentloaded" });
        if (tema === "escuro") await p.click("#theme");
        const leitura = p.locator("[data-leitura-perfil='integridade']");
        await leitura.waitFor({ state: "attached" });
        if (!await leitura.isVisible()) await abrirCategoriaFicha(p, "integridade");
        assert.match(await p.locator(".odCat", { has: leitura }).first().innerText(), /10 Vigentes/);
        const naFicha = leitura.locator(".sancaoPeca").first();
        const celular = width <= 760, linhas = naFicha.locator(".sancaoLinha:visible");
        // Dez atos: três inidoneidades e dois impedimentos à vista, o resto a um toque.
        assert.equal(await linhas.count(), 5);
        assert.match(await linhas.first().innerText(), /Controladoria Modelo/);
        assert.match(await naFicha.innerText(), /Não pode contratar com nenhum órgão público/);
        const logo = naFicha.locator(".sancaoTopo img");
        await logo.waitFor();
        assert.ok(await logo.evaluate(el => el.offsetWidth <= 44 && el.offsetHeight <= 44), "O logo saiu da moldura");
        await conferir(leitura, "Ficha");
        await naFicha.scrollIntoViewIfNeeded();
        await foto("ficha");
        await linhas.first().locator(".sancaoAbrir").click();
        if (celular) {
            await g.getByText("Fundamentação Legal").waitFor();
            const nome = await g.locator("h2").innerText();
            await conferir(g, "Folha da sanção");
            await foto("folha-sancao");
            assert.ok(await g.getByRole("button", { name: "Anterior" }).isDisabled());
            await g.getByRole("button", { name: "Próxima" }).click();
            assert.notEqual(await g.locator("h2").innerText(), nome);
            await g.getByRole("button", { name: "Fechar Painel" }).click();
            await g.waitFor({ state: "hidden" });
        } else {
            await naFicha.getByText("Fundamentação Legal").first().waitFor();
            await foto("ficha-aberta");
        }
        await naFicha.locator("[data-filtrar='impedimento']").click();
        assert.equal(await linhas.count(), 6);
        assert.match(await linhas.last().innerText(), /Câmara Municipal de Exemplo[\s\S]*Encerrada/);
        await naFicha.locator("[data-filtrar='impedimento']").click();
        await naFicha.locator(celular ? "[data-ver-classe='inidoneidade']" : "[data-ver-todas]").click();
        assert.equal(await linhas.count(), celular ? 4 : 10);

        await ir("#consulta/9901/ceis");
        const folha = g.locator(".rpFolha");
        const primeira = folha.locator(".sancaoLinha").first();
        await primeira.waitFor();
        assert.match(await folha.innerText(), /A fonte informou 65 registros e detalhou 11\./);
        const varias = folha.locator(".sancaoLinha", { hasText: "Porto Alegre" });
        assert.equal(await varias.count(), 1);
        assert.equal(await varias.locator("dl").count(), 2);
        assert.equal(await folha.locator("img[src='x']").count(), 0);
        await conferir(folha, "Folha");
        await primeira.scrollIntoViewIfNeeded();
        await foto("folha");

        await ir("#resultado/9901");
        const pagina = p.locator(".sancaoPeca", { hasText: "Prefeitura Municipal de Porto Alegre" }).last();
        await pagina.waitFor({ state: "attached" });
        await foto("pagina");

        await ir("#consulta/9901/certidao_tcu");
        await g.locator(".sancaoPeca", { hasText: "Licitantes Inidôneos" }).waitFor();
        const tcu = await g.locator(".sancaoPeca").innerText();
        assert.match(tcu, /Licitantes Inidôneos[\s\S]*Nada Consta/);
        assert.doesNotMatch(tcu, /(^|\n)Consta/);
        await foto("tcu");
        assert.deepEqual(erros, []);
        console.log("Sanções", width, tema, "OK");
    } catch (e) { await foto("erro"); console.error(erros); throw e; } finally { await p.close(); }
}
try {
    for (const width of larguras([1440, 390])) for (const tema of temas(["claro", "escuro"])) await testar(width, tema);
} finally { await browser.close(); }
