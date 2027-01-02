import { abrirCategoriaFicha } from "./estudio-componentes.mjs";
import assert from "node:assert/strict";
import { mkdirSync, readFileSync } from "node:fs";
import { chromium } from "./Admin/playwright.mjs";
import { larguras, temas } from "./cenarios.mjs";
import { componentes } from "./estudio-componentes.mjs";

const base = "/app/investigacao/estudio";
const boaVista = "credito_score_pj", serasa = "serasa", quod = "quod_restritivo_acoes";
const pessoa = { id: 501, nome: "Horizonte Serviços Ltda", documento: "11222333000181", tipo_pessoa: "PJ" };
const marcas = {
    [boaVista]: { nome: "Boa Vista", logo: "images/orgaos/boavista.svg" },
    credito_score_pf: { nome: "Boa Vista", logo: "images/orgaos/boavista.svg" },
    serasa: { nome: "Serasa", logo: "images/orgaos/serasa.svg" },
    "serasa-nome": { nome: "Serasa", logo: "images/orgaos/serasa-nome.svg" },
    [quod]: { nome: "Quod", logo: "images/orgaos/quod-estudio.png" },
    protestos: { nome: "Cenprot", logo: "images/orgaos/cenprot.png" },
};
const familia = { [boaVista]: "credito", serasa: "credito", [quod]: "credito", protestos: "dividas" };
const atributo = dados => JSON.stringify(dados).replaceAll('"', "&quot;");
const template = readFileSync("resources/views/autenticado/investigacao/estudio.blade.php", "utf8")
    .replace(/data-(familias|categorias)="[^"]*"/g, (_, nome) => 'data-' + nome + '="' + atributo(familia) + '"');
const html = componentes(template)
    .replace(/{{.*?}}/g, "test").replace('data-saldo="test"', 'data-saldo="150"')
    .replace('data-marcas-credito="test"', 'data-marcas-credito="' + atributo(marcas) + '"');

const dia = "2026-12-29T16:00:00-03:00";
const precos = { [boaVista]: 9.90, serasa: 9.90, [quod]: 2.99, protestos: 5.90 };
const catalogo = Object.entries(precos).map(([chave, valor]) => ({
    chave, nome: marcas[chave].nome, grupo: "Crédito e Restrições",
    marca: { nome: marcas[chave].nome, logo: "/" + marcas[chave].logo },
    estado: "disponivel", valor, tipos: ["PJ"], requisitos: [], preco: "R$ " + valor.toFixed(2).replace(".", ","),
}));
const vitrine = [{ chave: "credito_completo", nome: "Crédito Completo", grupo: "Crédito e Restrições",
    estado: "disponivel", tipos: ["PJ"], marca: {}, requisitos: [] }, ...catalogo];
const detalhes = chave => "/app/consulta/lote/9901?fonte=" + chave;
const ficha = { p: pessoa, dados: { historico: [boaVista, "protestos"].map(chave => ({
    chave, estado: "Consultado", consultado_em: "17/12/2026", detalhes_url: detalhes(chave),
})) } };
const reunido = {
    bases: [
        { chave: "boavista", nome: "Boa Vista", consultada: true, respondeu: true, quantidade: 4, data: dia,
            score: { valor: 138, escala: { minimo: 0, maximo: 1000 } } },
        { chave: "serasa", nome: "Serasa", consultada: true, respondeu: true, quantidade: 2, data: dia,
            score: { valor: 2, motivo: "Dívida com banco há mais de 90 dias" } },
        { chave: "quod", nome: "Quod", consultada: false, respondeu: false },
    ],
    total: 63031.94, quantidade: 4, parcial: false, nada: false,
    protestos: { fonte: "protestos", quantidade: 4, valor: 31918.15 },
    consulta_protestos: { respondeu: true, data: dia },
    credores: [
        { credor: "BANCO EXEMPLO S.A.", valor: 51091.86, quantidade: 2, bases: ["boavista", "serasa"] },
        { credor: "FORNECEDOR MODELO LTDA", valor: 10322, quantidade: 1, ultima_data: "10/10/2024", bases: ["boavista"] },
        { credor: "LOJA DE FERRAMENTAS", valor: 1618.08, quantidade: 1, ultima_data: "04/04/2024", bases: ["boavista"] },
    ],
    dividas: [
        { credor: "BANCO EXEMPLO S.A.", valor: 49001.86, data: "15/10/2024", bases: ["boavista", "serasa"] },
        { credor: "BANCO EXEMPLO S.A.", valor: 2090, data: "05/10/2024", bases: ["serasa"] },
    ],
};
const raiz = { id: "alvo", rotulo: pessoa.nome, documento: pessoa.documento, tipo_pessoa: "PJ", estado: "raiz" };
const perfil = { rede: { raiz: "alvo", nos: [raiz], arestas: [] }, pessoas: { alvo: pessoa.id }, estado: {}, revisao: 0 };
const leituraCredito = {
    score: 138, maximo: 1000, faixa: "Baixo", atencao: true, biro: "Boa Vista", negativacoes: 4, negativado: 63031.94, zona: "baixo",
    scores: [
        { base: "boavista", nome: "Boa Vista", fonte: boaVista, valor: 138, minimo: 0, maximo: 1000,
            faixa: "Baixo", motivo: null, zona: "baixo", data: "17/12/2026", url: detalhes(boaVista) },
        { base: "serasa", nome: "Serasa", fonte: serasa, valor: 2, minimo: null, maximo: null,
            faixa: null, motivo: "Dívida com banco há mais de 90 dias", zona: null, data: "29/12/2026", url: detalhes(serasa) },
    ],
    bases: [
        { base: "boavista", nome: "Boa Vista", fonte: boaVista, estado: "respondeu", url: detalhes(boaVista) },
        { base: "serasa", nome: "Serasa", fonte: serasa, estado: "respondeu", url: detalhes(serasa) },
        { base: "quod", nome: "Quod", fonte: quod, estado: "falta", url: null },
    ],
    itens: reunido.dividas.map((item, i) => ({ ...item, id: "neg-" + i, sai_em: item.data.replace(/2024$/, "2029"), processos: 0 })),
    protestos: "respondeu",
};
const fichaCompleta = { ...ficha, origens: [], casos: [], dados: { ...ficha.dados, leitura: { credito: leituraCredito }, credito_reunido: { ...reunido, anos: [
    { ano: 2024, dividas: { quantidade: 2, valor: 11940.08 } },
    { ano: 2025, dividas: { quantidade: 2, valor: 51091.86 }, protestos: { quantidade: 2, valor: 5187.15 } },
    { ano: 2026, protestos: { quantidade: 2, valor: 26731 } },
] }, historico: [{ chave: "serasa", estado: "Consultado", consultado_em: "29/12/2026",
    detalhes_url: detalhes("serasa"), comprovante_url: "/app/consulta/resultado/901/comprovante/serasa?preview=1" }, ...ficha.dados.historico] } };
const legado = {
    score: { valor: 138, fonte: boaVista },
    negativacoes: { valor: 51091.86, total: 2, fonte: boaVista,
        registros: [{ credor: "BANCO EXEMPLO S.A.", valor: 51091.86, debito: "15/10/2024" }] },
};
const variantes = {
    9901: reunido,
    9902: null,
    9903: { ...reunido, bases: reunido.bases.map(b => b.chave === "quod" ?
        { ...b, consultada: true, data: dia } : b), total: 0, quantidade: 0, credores: [], dividas: [] },
    9904: { ...reunido, nada: true, bases: reunido.bases.map(b => ({ ...b, quantidade: 0 })), total: 0, quantidade: 0,
        credores: [], dividas: [], protestos: null, consulta_protestos: null },
    9905: { ...reunido, parcial: true, total: 0, quantidade: 4 },
};
const caminhos = Object.keys(variantes).map(Number);
const achado = chave => ({
    chave, nome: marcas[chave].nome, orgao: marcas[chave].nome, logo: marcas[chave].logo, estado: "Consta",
    tom: "restricao", fato: "Consta", data: dia, linhas: [], itens: [], resultado_id: 901,
    comprovante_url: chave === boaVista ? "/app/consulta/resultado/901/comprovante/" + chave : null,
});
const resultado = id => ({
    lote: { id, numero: String(id), final: true, pessoas: 1, fontes: 2, achados: 1, manchete: "Consta", apoio: "Consulta de Crédito" },
    pessoas: [{ ...pessoa, chave: "p:501", pessoa_id: 501, pj: true, nivel: "restricao", veredito: "Consta", achados: [],
        assuntos: [{ chave: "credito", titulo: "Crédito e Renda", fontes: (id === 9902 ? [boaVista] :
            id === 9903 ? [boaVista, "serasa", quod] : [boaVista, "serasa"]).map(achado) }],
        contagem: { fontes: 2, achados: 1, sem_resposta: 0 } }],
});
const detalhe = id => ({
    contatos: [], processos: [], credito: legado, dividas: [],
    resumo: { previstas: 0, feitas: 0, processos: 0, tribunais_com_processo: 0, enderecos: 0, telefones: 0, emails: 0,
        tribunais: [], falhas: [], inconclusivos: [], sem_resultados: [] },
    ...(variantes[id] ? { credito_reunido: variantes[id] } : {}),
});
const historico = {
    ...pessoa, id: 901, lote: 9901, ficha: pessoa.id,
    data: dia, total: 3, credito_reunido: reunido,
    fontes: [boaVista, "serasa", "protestos"].map(chave => ({ chave, detalhes: detalhes(chave), resumo: "Consta" })),
};
const arquivo = process.env.ESTUDIO_CAPTURAS;
if (arquivo) mkdirSync(arquivo, { recursive: true });
const browser = await chromium.launch();
const pessoas = { pessoas: [pessoa], paginas: 1 };

async function conferir(alvo, rotulo) {
    const medidas = await alvo.evaluate(el => ({
        excesso: el.scrollWidth - el.clientWidth,
        letras: [...el.querySelectorAll("*")].filter(x => x.checkVisibility() && !x.matches(".ck[aria-hidden]") && // O ✓ não é lido: o círculo desenha a marca.
            [...x.childNodes].some(n => n.nodeType === 3 && n.textContent.trim()) &&
            parseFloat(getComputedStyle(x).fontSize) < 14).map(x => x.textContent),
        marcas: [...el.querySelectorAll(".odLogo, .marca:has(img), .mark:has(img)")].filter(x => x.checkVisibility())
            .map(x => [getComputedStyle(x).backgroundColor, x.querySelector("img")?.naturalWidth]),
        vazadas: [...el.querySelectorAll(".odLogo img")].filter(x => x.checkVisibility() &&
            x.getBoundingClientRect().height > x.parentElement.getBoundingClientRect().height).length,
    }));
    assert.ok(medidas.excesso <= 1, rotulo + " tem estouro horizontal de " + medidas.excesso + " px");
    assert.deepEqual(medidas.letras, [], rotulo + " tem texto menor que 14 px");
    assert.equal(medidas.vazadas, 0, rotulo + " tem logo maior que a placa");
    assert.ok(medidas.marcas.every(([cor, largura]) => cor === "rgb(255, 255, 255)" && largura > 0), rotulo + " tem marca sem placa branca");
}

async function testar(width, tema) {
    const p = await browser.newPage({ viewport: { width, height: 900 }, reducedMotion: "reduce", locale: "pt-BR", hasTouch: width === 390 });
    p.setDefaultTimeout(7500);
    const erros = [];
    let envio, andamento = 0, naPagina = false, verFichaCompleta = false;
    p.on("pageerror", erro => erros.push(erro.stack));
    await p.route("**/*", async route => {
        const req = route.request(), { hostname, pathname } = new URL(req.url());
        const json = dados => route.fulfill({ json: dados });
        if (hostname !== "localhost") { erros.push(req.url()); return route.abort(); }
        if (pathname === base) return route.fulfill({ body: html, contentType: "text/html" });
        if (/^\/(js|css|images|binary_files)\//.test(pathname)) return route.fulfill({ path: "public" + pathname });
        if (pathname === base + "/inicio") return json({ casos: [], voltar: [], mudancas: [], atalhos: {} });
        if (pathname === base + "/lista") return json(pessoas);
        if (pathname === base + "/sincronizar") return json({});
        if (pathname === base + "/consultas/fichas") return json({ pessoas: [{ ...pessoa, historico: [] }], paginas: 1 });
        if (pathname === base + "/consultas/historico") return json({ itens: [historico], paginas: 1, indice: catalogo });
        if (pathname === base + "/consultas") return json({ itens: vitrine });
        if (pathname === base + "/ficha/501") return json(verFichaCompleta ? fichaCompleta : ficha);
        if (pathname === base + "/perfil/501") return json(perfil);
        if (pathname === base + "/caso/1") return json({ ...perfil, id: 1, nome: pessoa.nome, pistas: [], historico: [], layout: {} });
        if (pathname === base + "/catalogo/501") return json(vitrine);
        if (pathname === base + "/consultas/alvos") return json({ encontrados: [{
            ...pessoa, tipo: "cliente", pessoa_id: pessoa.id, dados_pf: {},
        }], nao_encontrados: [] });
        if (pathname.endsWith("/fontes/calcular-custo")) {
            const fontes = req.postDataJSON().fontes;
            return json({ saldo_suficiente: true, saldo_disponivel_reais: 150,
                custo_total_reais: fontes.reduce((total, chave) => total + precos[chave], 0),
                precos_por_fonte_reais: Object.fromEntries(fontes.map(chave => [chave, precos[chave]])) });
        }
        if (pathname.endsWith("/fontes/executar")) {
            envio = req.postDataJSON();
            return json({ success: true, consulta_lote_id: 9901, redirect_url: "/app/consulta/lote/9901" });
        }
        if (pathname.endsWith("/9901/status")) {
            const status = andamento === 2 ? "concluido" : "processando";
            return json({ status, rede: { status, total_alvos: 1, alvos: [{
                ...pessoa, pessoa_id: pessoa.id, resultado_id: 901,
                fontes: [
                    { chave: quod, nome: "Quod", estado: ["pendente", "consultando", "recebida"][andamento], quantidade: andamento === 2 ? 0 : null },
                    { chave: "serasa", nome: "Serasa", documento: "serasa", estado: andamento > 0 ? "recebida" : "consultando", quantidade: andamento > 0 ? 2 : null },
                ],
            }] } });
        }
        const lote = pathname.match(/\/consultas\/lote\/(\d+)(?:\/(resultado|pessoa\/p:501))?$/);
        if (lote && caminhos.includes(Number(lote[1]))) {
            if (lote[2] === "resultado") return json(resultado(Number(lote[1])));
            if (Number(lote[1]) === 9901 && andamento === 2 && !naPagina) return json({
                ...detalhe(9901), credito_reunido: { ...reunido, bases: reunido.bases.map(b => b.chave === "quod"
                    ? { ...b, consultada: true, respondeu: true, quantidade: 0, data: dia } : b) },
            });
            return json(detalhe(Number(lote[1])));
        }
        if (pathname === "/favicon.ico") return route.abort();
        if (pathname === "/app/eventos-uso") return route.fulfill({ status: 204 });
        erros.push("Rota inesperada " + pathname);
        return route.abort();
    });
    const g = p.locator("dialog.gaveta[open]");
    const ir = hash => p.evaluate(hash => { location.hash = hash; }, hash);
    const foto = async nome => {
        if (arquivo) await p.screenshot({ path: arquivo + "/" + nome + "-" + width + "-" + tema + ".png", animations: "disabled" });
    };
    try {
        await p.goto("http://localhost" + base + "#consultas", { waitUntil: "domcontentloaded" });
        if (tema === "escuro") await p.click("#theme");
        assert.equal(await p.locator("body.dark").count(), Number(tema === "escuro"));
        const catalogoUi = p.locator("#workspace .svcCredito");
        await catalogoUi.first().waitFor();
        const marcasCatalogo = await catalogoUi.locator(".service > :is(.mark, .odCategoria)").evaluateAll(els =>
            els.map(e => { const r = e.getBoundingClientRect(); return [Math.round(r.x), Math.round(r.width), Math.round(r.height)]; }));
        assert.deepEqual([...new Set(marcasCatalogo.map(String))], [String(marcasCatalogo[0])]);
        assert.ok(await catalogoUi.evaluateAll(els => els.every(e => {
            const caixa = s => e.querySelector(s)?.getBoundingClientRect();
            const marca = caixa(".mark, .odCategoria"), nome = caixa(".name b"), previa = caixa(".detailsIcon");
            return nome.left - marca.right >= 8 && (!previa || previa.left >= marca.right);
        })), "Prévia ou nome em cima do logo no catálogo");
        await foto("catalogo");
        // O menu lateral aberto pelo ponteiro cobre o botão.
        await p.mouse.move(p.viewportSize().width - 8, 8);
        await p.getByRole("button", { name: "Combinações" }).click();
        const combinacao = g.getByRole("button", { name: /Crédito Completo.*Boa Vista, Serasa, Quod, Protestos/ });
        await combinacao.waitFor();
        await conferir(g.locator(".corpo, .dbody").first(), "Combinações");
        await foto("combinacoes");
        await combinacao.click();
        await g.locator("[data-pick-id='501']").waitFor();
        await g.getByRole("button", { name: "Fechar Painel" }).click();
        await g.waitFor({ state: "hidden" });
        await p.getByRole("button", { name: "Consultar Crédito Completo" }).click();
        await g.locator("[data-pick-id='501']").click();
        const escolher = g.locator(".escolhaCreditoCompleto");
        await escolher.getByText("Você Já Tem", { exact: true }).waitFor();
        assert.deepEqual(await escolher.locator("[data-fonte][aria-pressed='true']").evaluateAll(els => els.map(el => el.dataset.fonte)), ["serasa", quod]);
        assert.equal(await escolher.locator(".creditoJaTem:visible").count(), 2);
        await conferir(escolher, "Escolher");
        await foto("escolher");
        const botao = g.locator("#sendOrder");
        await botao.click();
        await g.locator(".motivosConsulta button").first().click();
        await g.getByRole("button", { name: /^Consultar 2 Bases, R/ }).waitFor();
        assert.match(await g.locator(".pe").innerText(), /12,89/);
        await botao.click();
        const consultando = g.locator("[data-bases-andamento]");
        await consultando.getByText("Consultando Agora").waitFor();
        assert.deepEqual(envio.fontes, ["serasa", quod]);
        assert.equal(envio.credito_estudio, true);
        assert.ok(envio.finalidade_sensivel.length >= 10);
        assert.deepEqual(await consultando.locator(".creditoLinhaBase b").allTextContents(), ["Serasa", "Quod"]);
        await consultando.getByText("Na Fila").waitFor();
        await conferir(consultando, "Consultando");
        await foto("consultando");
        andamento = 1;
        await consultando.getByText("2 Registros, Score 2", { exact: true }).waitFor();
        await consultando.locator(".cenaBases [data-base='serasa'][data-estado='consta']").waitFor({ state: "attached" });
        await consultando.locator(".cenaMedidor .comFaixa").waitFor({ state: "attached" });
        await conferir(consultando, "Primeira base respondeu");
        await foto("respondeu");
        assert.deepEqual(await consultando.locator(".creditoLinhaBase b").allTextContents(), ["Serasa", "Quod"]);
        await g.locator(".pe").getByRole("button", { name: "Fechar", exact: true }).waitFor();
        andamento = 2;
        await g.getByText("Total Negativado, sem Repetir").waitFor();
        await g.getByRole("button", { name: /BANCO EXEMPLO/ }).click();
        await g.getByText("15/10/2024", { exact: true }).waitFor();
        await g.getByText("Fora do Total Acima").waitFor();
        await g.locator(".creditoReunida img").first().evaluate(img => img.decode());
        await conferir(g.locator(".creditoReunida"), "Resultado");
        assert.deepEqual(await g.locator(".creditoBases li").evaluateAll(els => els.map(e => e.dataset.estado)), ["consta", "consta", "nada", "consta"]);
        await g.getByText("1 dívida apareceu em mais de uma base").waitFor();
        await g.getByRole("link", { name: "Comprovante" }).waitFor();
        assert.equal(await g.locator(".creditoRegistros:visible img[alt='Serasa']").count(), 2);
        await foto("credor-aberto");
        await g.getByRole("button", { name: /BANCO EXEMPLO/ }).click();
        await foto("resultado");
        await g.getByRole("button", { name: "Fechar Painel" }).click();
        await g.waitFor({ state: "hidden" });
        naPagina = true;
        for (const [id, esperado] of [[9901, "63.031,94"], [9902, "Score de Crédito"], [9903, "Resultado Incompleto"],
            [9904, "Em 2 Bases Consultadas"], [9905, "Uma base informou mais do que detalhou."]]) {
            await ir("#resultado/" + id);
            const categoria = p.locator(".rpPagina [data-categoria='credito']");
            await categoria.locator(".creditoPeca strong").first().waitFor({ state: "attached" });
            if (await categoria.locator(".odCatAbre").getAttribute("aria-expanded") === "false") await categoria.locator(".odCatAbre").click();
            const leitura = categoria.locator(".creditoPeca");
            await leitura.getByText(esperado, { exact: false }).first().waitFor();
            if (id === 9901) await leitura.getByRole("button", { name: /Consultar a Quod.*2,99/ }).waitFor();
            if (id === 9902) assert.equal(await leitura.locator(".creditoScore img[alt='Boa Vista']").count(), 1);
            if (id === 9903) await leitura.getByText("A Quod não respondeu. Pode haver dívida nela.").waitFor();
            if (id === 9905) assert.doesNotMatch(await leitura.locator(".creditoTotal").innerText(), /R\$\s*0,00/);
            await conferir(leitura, "Página " + id);
        }
        // Uma base só, sozinha ou com renda: a mesma cena, com um card.
        for (const comRenda of [false, true]) {
            await p.evaluate(comRenda => {
                const dados = (chave, respondida) => ({ fontes: [
                    { chave: chave && "serasa", nome: "Serasa", respondida, ativa: !!chave && !respondida, tom: "", texto: "Na Fila", quantidade: respondida ? 2 : null },
                    ...(comRenda ? [{ chave: chave && "renda_presumida", nome: "Renda Presumida", tom: "", texto: "Na Fila" }] : []),
                ], detalhe: respondida ? { resumo: {}, credito: { score: { valor: 2, fonte: "serasa" } } } : null });
                document.querySelector("#umaBase")?.remove();
                const tela = EstudioTela.montar("processando:credito", dados(false, false));
                const gaveta = document.createElement("dialog");
                gaveta.id = "umaBase";
                gaveta.className = "gaveta";
                gaveta.dataset.modo = "flutuante";
                gaveta.innerHTML = '<div class="corpo dbody"></div>';
                gaveta.firstChild.append(tela.el);
                document.body.append(gaveta);
                gaveta.show();
                window.umaBase = { tela, dados };
            }, comRenda);
            const uma = p.locator("#umaBase");
            await uma.getByText("Chamando as Bases").waitFor();
            await uma.locator(".cenaCredito").evaluate(el => { el.dataset.mesma = "1"; });
            await p.evaluate(() => umaBase.tela.recebe(umaBase.dados(true, false)));
            await uma.getByText("Consultando Agora").waitFor();
            await p.evaluate(() => umaBase.tela.recebe(umaBase.dados(true, true)));
            await uma.getByText("2 Registros, Score 2", { exact: true }).waitFor();
            assert.equal(await uma.locator(".cenaBases li, .creditoLinhaBase").count(), 2);
            assert.equal(await uma.locator(".cenaCredito[data-mesma] .comFaixa").count(), 1);
            assert.equal(await uma.locator(".cenaConta small").innerText(), "Serasa");
            assert.equal(await uma.locator(".buscaRenda").count(), Number(comRenda));
            await conferir(uma, "Uma base");
            await foto(comRenda ? "uma-com-renda" : "uma");
        }
        await p.evaluate(() => document.querySelector("#umaBase").remove());
        await ir("#consultas/historico");
        const linha = p.locator(".historyCredito .odCat");
        await linha.locator(".odCatAbre").click();
        await linha.getByText("4 Registros, Score 138").waitFor();
        assert.equal(await linha.locator(".creditoSubitem").count(), 3);
        await conferir(linha, "Lista com subitens");
        await foto("lista");
        verFichaCompleta = true;
        // A abertura da ficha guarda a leitura anterior por pessoa. Esta navegação testa a ficha atualizada.
        await p.goto("http://localhost" + base + "?ficha=1#perfil/501");
        if (tema === "escuro" && !await p.locator("body.dark").count()) await p.click("#theme");
        const categoria = await abrirCategoriaFicha(p, "credito");
        const telaCredito = categoria.locator(".fcTela");
        await telaCredito.waitFor().catch(async erro => {
            throw new Error([erro.message, ...erros, await p.locator("#workspace").innerText()].join("\n"));
        });
        const score = telaCredito.getByRole("button", { name: /Score 138/ });
        const credor = telaCredito.getByRole("button", { name: /BANCO EXEMPLO/ }).first();
        assert.ok(await score.evaluate(el => el.getBoundingClientRect().height >= 44));
        assert.ok(await credor.evaluate(el => el.getBoundingClientRect().height >= 44));
        await score.click();
        await g.getByRole("heading", { name: "Score 138" }).waitFor();
        const numeros = g.locator(".fcPino b, .fcNumero");
        assert.deepEqual(await numeros.allTextContents(), ["138"]);
        await g.getByRole("button", { name: /Serasa[\s\S]*Score 2/ }).waitFor();
        assert.ok(await numeros.evaluateAll(els => els.every(el => el.offsetHeight < 38)),
            "O score deve caber em uma linha");
        await g.getByRole("button", { name: "Fechar Painel" }).click();
        await g.waitFor({ state: "hidden" });
        await credor.click();
        await g.getByRole("button", { name: /Quod Consultar/ }).waitFor();
        await g.getByRole("button", { name: /Ver Consulta Completa/ }).waitFor();
        await g.getByRole("button", { name: "Fechar Painel" }).click();
        await g.waitFor({ state: "hidden" });
        await conferir(telaCredito, "Ficha da Pessoa");
        await telaCredito.scrollIntoViewIfNeeded();
        await foto("ficha");
        assert.match(await telaCredito.innerText(), /63.031,94/);
        await categoria.locator(".fqFalta").click();
        const faltar = g.locator(".escolhaCreditoCompleto");
        await faltar.waitFor();
        assert.deepEqual(await faltar.locator("[data-fonte][aria-pressed='true']").evaluateAll(els => els.map(el => el.dataset.fonte)), [quod]);
        await g.getByRole("button", { name: "Fechar Painel" }).click();
        await g.waitFor({ state: "hidden" });
        await ir("#caso/1");
        const card = p.locator("#world [data-offer='credito']");
        await card.locator(".creditoQuadro").waitFor();
        assert.equal(await card.count(), 1);
        assert.match(await card.innerText(), /63.031,94[\s\S]*3 Credores, 4 Protestos/);
        assert.equal(await card.locator(".creditoQuadro .mostrador").count(), 1);
        await conferir(card.locator(".creditoQuadro"), "Quadro do Caso");
        assert.ok(await p.locator("#world .qOffer").evaluateAll(els => {
            const caixas = els.map(e => e.getBoundingClientRect());
            return caixas.every((a, i) => caixas.slice(i + 1).every(b =>
                a.right <= b.left || b.right <= a.left || a.bottom <= b.top || b.bottom <= a.top));
        }), "Cartões do quadro encavalados");
        await foto("quadro");
        await card.click();
        await g.locator("[data-quadro-credito] .creditoTotal").getByText(/63.031,94/).waitFor();
        assert.deepEqual(erros, []);
        console.log("Crédito Completo", width, tema, "OK");
    } finally { await p.close(); }
}
try {
    await Promise.all(larguras([1440, 390]).flatMap(width => temas(["claro", "escuro"]).map(tema => testar(width, tema))));
} finally { await browser.close(); }
