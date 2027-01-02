import assert from "node:assert/strict";
import { mkdirSync, readFileSync } from "node:fs";
import { chromium } from "./Admin/playwright.mjs";
import { larguras, temas } from "./cenarios.mjs";
import { abrirCategoriaFicha, componentes } from "./estudio-componentes.mjs";

const base = "/app/investigacao/estudio";
const boaVista = "credito_score_pf", boaVistaPJ = "credito_score_pj", quod = "quod_restritivo_acoes";
const fontes = { [boaVista]: "credito", [boaVistaPJ]: "credito", serasa: "credito", [quod]: "credito",
    renda_presumida: "credito", protestos: "dividas", pgfn_devedores: "dividas",
    cadin_nacional: "dividas", sefaz_sp_cadin: "dividas", pref_sp_cadin: "dividas" };
const marcas = {
    [boaVista]: { nome: "Boa Vista", logo: "images/orgaos/boavista.svg" },
    [boaVistaPJ]: { nome: "Boa Vista", logo: "images/orgaos/boavista.svg" },
    serasa: { nome: "Serasa", logo: "images/orgaos/serasa.svg" },
    [quod]: { nome: "Quod", logo: "images/orgaos/quod-estudio.png" },
};
const atributo = obj => JSON.stringify(obj).replaceAll('"', "&quot;");
const template = readFileSync("resources/views/autenticado/investigacao/estudio.blade.php", "utf8")
    .replace(/data-(familias|categorias)="[^"]*"/g, (_, nome) => `data-${nome}="${atributo(fontes)}"`);
const html = componentes(template).replace(/{{.*?}}/g, "test").replace('data-saldo="test"', 'data-saldo="150"')
    .replace('data-marcas-credito="test"', `data-marcas-credito="${atributo(marcas)}"`);

const p = { id: 21, nome: "Marina Prado", documento: "52998224725", tipo_pessoa: "PF" };
const caio = { id: 22, nome: "Caio Prado", documento: "11144477735", tipo_pessoa: "PF" };
const rita = { id: 23, nome: "Rita Lopes", documento: "12345678909", tipo_pessoa: "PF" };
const empresa = { id: 24, nome: "Prado Comércio", documento: "11222333000181", tipo_pessoa: "PJ" };
const detalhe = fonte => "/app/consulta/lote/5?fonte=" + fonte;
const credorEspecial = 'Loja "Modelo" <img src=x>';
const pontuacao = (valor, zona, fonte = boaVista) => ({ base: "boavista", nome: "Boa Vista", fonte, valor,
    minimo: 0, maximo: 1000, faixa: "Regular", motivo: null, zona, data: "30/12/2026", url: detalhe(fonte) });
const bases = [
    { base: "boavista", nome: "Boa Vista", fonte: boaVista, estado: "respondeu", url: detalhe(boaVista) },
    { base: "serasa", nome: "Serasa", fonte: "serasa", estado: "respondeu", url: detalhe("serasa") },
    { base: "quod", nome: "Quod", fonte: quod, estado: "falta", url: null },
];
const itens = [
    { id: "neg-0", credor: "BCO MODELO S/A", valor: 1840.2, data: "12/08/2025", sai_em: "12/08/2030", bases: ["boavista", "serasa"], processos: 1 },
    { id: "neg-1", credor: credorEspecial, valor: 920.3, data: "12/08/2018", sai_em: "12/08/2023", bases: ["boavista"], processos: 0 },
    { id: "neg-2", credor: "Telefonia Fictícia", valor: 420, data: null, sai_em: null, bases: ["boavista"], processos: 0 },
    { id: "neg-3", credor: "Loja Fictícia", valor: null, data: null, sai_em: null, bases: ["boavista"], processos: 0 },
];
const credito = { score: 412, zona: "medio", maximo: 1000, faixa: "Regular", biro: "Boa Vista", atencao: true,
    renda: 8200, negativacoes: 4, negativado: 3180.5, scores: [pontuacao(412, "medio")], bases, itens, protestos: "falta" };
const imoveis = [{ bem_id: 71, titulo: "Apartamento 82", tipo: "imovel_matriculado", situacao: "confirmado" }];
const processos = { total: 2, re: 1, autora: 1, sem_lado: 0, ativos: 1, ufs: {}, sem_uf: [] };
const historico = chave => ({ chave, origem: marcas[chave]?.nome || "Renda Presumida", estado: "Consultado",
    consultado_em: "30/12/2026", detalhes_url: detalhe(chave) });
const fontesDeDividas = [
    { ...historico("cadin_nacional"), origem: "CADIN Nacional", indicador: { estado: "nao_encontrado", label: "Nada consta" },
        comprovante_url: "/app/consulta/resultado/5/comprovante/cadin_nacional?preview=1" },
    { ...historico("sefaz_sp_cadin"), origem: "CADIN de SP", estado: "Consulta indisponível" },
    { ...historico("pref_sp_cadin"), origem: "CADIN Municipal", indicador: { estado: "irregular", label: "Consta" } },
];
const pendenciasDaPrefeitura = [["Órgão Modelo", 20], ["Procuradoria Modelo", 6]].map(([titulo, pendencias], i) => ({
    id: "pref_sp_cadin-5-" + i, fonte: "pref_sp_cadin", titulo, origem: "Prefeitura de SP", valor: null, data: null, situacao: null, soma: false, fora: null,
    pendencias, regularizar: i ? "Acesse https://exemplo.test/regularizar" : "Rua Exemplo, 1, das 8h às 16h", url: detalhe("pref_sp_cadin") }));
const dividasDoResultado = [
    ...[[16026.6, "19/10/2026"], [10704.4, "18/09/2026"], [2790, "05/08/2025"], [2397.15, "03/04/2025"], [82.35, null]].map(([valor, desde]) =>
        ({ fonte: "protestos", nome: "Protestos", credor: null, origem: null, valor, desde, cidade: "Campinas", uf: "SP" })),
    ...[["R D Ativa - Contribuição Previdenciária Segurados", 1000], ["R D Ativa - Contribuição Previdenciária Segurados", 300], ["Receita da dívida ativa - IRRF", 300]]
        .map(([origem, valor]) => ({ fonte: "pgfn_devedores", nome: "PGFN", credor: "PGFN", origem, valor, desde: "06/07/2026", cidade: null, uf: null })),
].map(d => ({ data: "2026-12-30T12:00:00Z", ...d }));
const pessoaPorId = new Map([p, caio, rita, empresa].map(pessoa => [pessoa.id, pessoa]));
const folha = (pessoa, c, extra = {}) => ({ p: pessoa, marcas, origens: [], casos: [], dados: {
    informados: [], historico: c ? [...c.bases.filter(b => b.estado === "respondeu").map(b => historico(b.fonte)),
        ...(c.renda != null ? [historico("renda_presumida")] : []), ...(extra.fontes || [])] : [],
    bens: extra.bens || [], leitura: { respostas: {}, menu: {}, passos: [], credito: c, ...extra },
} });
const no = (pessoa, id) => ({ ...pessoa, id, pessoa_id: pessoa.id, rotulo: pessoa.nome, estado: "pessoa" });
const elo = (para, vinculo, rotulo) => ({ de: "alvo", para, vinculo, rotulo });
const grafo = pessoa => {
    const titular = { ...no(pessoa, "alvo"), estado: "raiz" };
    const ligacoes = pessoa === p;
    return { caso: ligacoes ? 8 : null, finalidade_lgpd: ligacoes ? "Motivo específico do titular do contrato" : null,
        estado: {}, revisao: 0, pessoas: { alvo: pessoa.id },
        rede: { raiz: "alvo", nos: ligacoes ? [titular, no(caio, "caio"), no(rita, "rita"), no(empresa, "empresa"), no(p, "repetida")] : [titular],
            arestas: ligacoes ? [elo("caio", "parente", "Filho"), elo("rita", "telefone", "Mesmo Telefone"),
                elo("empresa", "socio", "Sócia"), elo("repetida", "contato", "Mesmo Endereço")] : [] },
    };
};
const catalogo = Object.entries(fontes).map(([chave, familia]) => ({ chave, nome: marcas[chave]?.nome || (chave === "protestos" ? "Protestos" : "Renda Presumida"),
    estado: "disponivel", grupo: familia, marca: marcas[chave] && { ...marcas[chave], logo: "/" + marcas[chave].logo }, valor: 4.49,
    requisitos: [], tipos: chave === boaVista ? ["PF"] : chave === boaVistaPJ ? ["PJ"] : ["PF", "PJ"] }));

if (process.env.FOTOS) mkdirSync(process.env.FOTOS, { recursive: true });
for (const [width, height] of larguras([[1366, 900], [1024, 768], [390, 844], [320, 700]])) for (const tema of temas(["claro", "escuro"])) {
    const browser = await chromium.launch();
    const onde = `${width}px ${tema}`;
    try {
        const page = await browser.newPage({ viewport: { width, height }, reducedMotion: "reduce", hasTouch: width <= 390 });
        page.setDefaultTimeout(10000);
        await page.clock.setFixedTime(new Date("2027-01-02T15:00:00Z"));
        const erros = [], recortes = [], consultas = [], lidas = [], cotacoes = [];
        page.on("pageerror", e => erros.push(e.message));
        let dados = credito, restritas = false;
        await page.route("**/*", route => {
            const pedido = route.request(), { hostname, pathname } = new URL(pedido.url());
            const json = obj => route.fulfill({ json: obj });
            if (hostname !== "localhost") return route.abort();
            if (pathname === base) return route.fulfill({ contentType: "text/html", body: html });
            if (/^\/(js|css|images|binary_files)\//.test(pathname)) return route.fulfill({ path: "public" + pathname });
            const ficha = pathname.match(/\/ficha\/(\d+)$/);
            if (ficha) {
                const pessoa = pessoaPorId.get(Number(ficha[1]));
                lidas.push(pessoa.id);
                if (pessoa === p) return json(folha(p, dados, { fontes: fontesDeDividas, bens: imoveis, processos, dividas: { uniao: 18940.12, itens: pendenciasDaPrefeitura } }));
                if (pessoa === caio) return json(folha(caio, null));
                if (pessoa === rita) return json(folha(rita, { ...credito, score: 700, zona: "bom", scores: [pontuacao(700, "bom")], negativacoes: 0, itens: [] }));
                return json(folha(empresa, { ...credito, score: 2, zona: null, maximo: null, negativacoes: 0, itens: [],
                    scores: [{ ...pontuacao(2, null, boaVistaPJ), minimo: null, maximo: null }], bases: [bases[0]] }));
            }
            if (pathname === `${base}/perfil/${p.id}/processos`) {
                recortes.push(pedido.postDataJSON());
                return json({ total: 1, publicado: null, achados: 1, detalhados: 0, inicio: 0,
                    contagens: { ativos: 0, re: 1, autora: 0, sem_lado: 0, tribunais: [] }, resumo: {},
                    itens: [{ id: "1", numero: "5000000-00.2025.8.13.0024", fonte: "tjmg", contra: "Banco Modelo S.A.", tribunal: "TJMG", lado: "re", detalhado: false }] });
            }
            const perfil = pathname.match(/\/perfil\/(\d+)$/);
            if (perfil) return json(grafo(pessoaPorId.get(Number(perfil[1]))));
            if (pathname.startsWith(base + "/catalogo/")) return json(catalogo.filter(f => f.tipos.includes(pessoaPorId.get(Number(pathname.split("/").pop())).tipo_pessoa)).map(f =>
                restritas && ["serasa", quod].includes(f.chave) ? { ...f, estado: "restrita" } : f));
            if (pathname === base + "/consultas/alvos") {
                const { previa, pessoas } = pedido.postDataJSON();
                if (!previa) consultas.push(pathname);
                return json({ encontrados: pessoas.map(alvo => {
                    const pessoa = pessoaPorId.get(alvo.id) || [...pessoaPorId.values()].find(pessoa => pessoa.documento === alvo.documento);
                    return { ...pessoa, tipo: "cliente", pessoa_id: pessoa.id, dados_pf: {} };
                }), nao_encontrados: [] });
            }
            if (pathname.endsWith("/lote/5/status")) return json({ success: true, consulta_lote_id: 5, status: "finalizado", final: true,
                rede: { total_alvos: 1, alvos: [{ documento: p.documento, tipo_pessoa: "PF", fontes: fontesDeDividas.map(f => ({ chave: f.chave, nome: f.origem, status: "SUCESSO" })) }] } });
            if (pathname === base + "/consultas/lote/5/resultado") return json({ lote: { id: 5, final: true, manchete: "Consulta Fictícia", apoio: "3 fontes", achados: 1, pessoas_atencao: 1 },
                pessoas: [{ chave: "p:21", pessoa_id: 21, nome: p.nome, documento: p.documento, pj: false, achados: [], contagem: { achados: 1 },
                    assuntos: [{ chave: "dividas", fontes: [...fontesDeDividas, { chave: "pgfn_devedores", origem: "Lista de Devedores da PGFN" }].map((f, i) => ({ chave: f.chave, nome: f.origem, orgao: f.orgao || (i === 3 ? "Procuradoria-Geral da Fazenda Nacional" : f.origem), familia: "dividas", comprovante_url: i === 3 ? "https://oficialdata.test/app/consulta/resultado/5/comprovante/pgfn_devedores?preview=1" : null,
                        estado: ["Nada Consta", "Fora do Ar", "Consta", "Consta"][i], frase: "", linhas: [], itens: i === 2 ? ["Registro Fictício"] : [], data: "30/12/2026" })) }] }] });
            if (pathname.startsWith(base + "/consultas/lote/5/pessoa/")) return json({ resumo: { dividas: 10, total_aberto: 33600.5 }, dividas: dividasDoResultado.concat(pendenciasDaPrefeitura
                .map(x => ({ fonte: x.fonte, nome: "CADIN Municipal", data: "2026-12-30T12:00:00Z", credor: x.titulo, valor: null, desde: null, pendencias: x.pendencias, regularizar: x.regularizar }))) });
            if (pathname.endsWith("/fontes/calcular-custo")) {
                cotacoes.push(pedido.postDataJSON());
                return json({ custo_total_reais: 4.49, saldo_disponivel_reais: 150, saldo_suficiente: true });
            }
            if (pathname.endsWith("/fontes/executar")) consultas.push(pathname);
            return json({});
        });
        const g = page.getByRole("dialog"), secao = page.locator('.pfSection[data-categoria="credito"]'), tela = secao.locator(".fcTela");
        const titulo = texto => g.getByRole("heading", { name: texto, exact: true }).waitFor();
        const fechar = async () => {
            await g.getByRole("button", { name: "Fechar Painel" }).click();
            await g.waitFor({ state: "hidden" });
        };
        const abrir = async (pessoa = p) => {
            // Mudar só o # não recarrega a página, e a ficha anterior continuaria na tela.
            await page.goto("about:blank");
            await page.goto(`http://localhost${base}#perfil/${pessoa.id}`);
            await page.locator(".pfOffers[data-loaded]").waitFor({ state: "attached" });
            if (tema === "escuro" && !await page.locator("body.dark").count()) await page.locator("#theme").evaluate(b => b.click());
            await abrirCategoriaFicha(page, "credito");
            await tela.waitFor();
        };
        const foto = nome => process.env.FOTOS && page.screenshot({ path: `${process.env.FOTOS}/credito-${nome}-${width}-${tema}.png` });
        const cabe = async (alvo, motivo) => {
            const excesso = await alvo.evaluate(el => {
                const l = el.getBoundingClientRect();
                return [...el.querySelectorAll("*")].filter(n => n.checkVisibility() && !n.closest("svg, .fqLeitor, .odPilulas")
                    && (n.getBoundingClientRect().right > l.right + 1 || n.getBoundingClientRect().left < l.left - 1))
                    .map(n => n.className || n.tagName);
            });
            assert.deepEqual(excesso, [], `${onde} ${motivo}`);
        };
        const pinoNaZona = async (alvo, zona) => assert.equal(await alvo.locator(".fcPino").evaluate(pin => {
            const pino = pin.getBoundingClientRect(), trecho = pin.parentElement, faixa = trecho.getBoundingClientRect();
            return pino.left >= faixa.left && pino.right <= faixa.right && trecho.dataset.zona;
        }), zona, onde);

        await abrir();
        assert.equal(await secao.locator(".pfResposta").textContent(), "Score Médio, 4 Negativações");
        await pinoNaZona(tela, "medio");
        assert.equal(new Set(await tela.locator(".fcTrecho").evaluateAll(els => els.map(el => getComputedStyle(el).backgroundColor))).size, 3, onde);
        await tela.getByText("Faixa Regular, de 0 a 1.000").waitFor();
        assert.equal(await tela.locator(".fcDupla .fqCaixa").first().locator(".fqLinha").count(), 3, onde);
        for (const atalho of [/Achar um Fiador/, /Ver Quem Já Cobra na Justiça/, /Ver Bens em Garantia/])
            await tela.getByRole("button", { name: atalho }).waitFor();
        assert.equal(await secao.locator(".pfDepois .fqFalta").count(), 1);
        await tela.getByRole("button", { name: /Score 412/ }).click();
        // A gaveta explica a base: o que o score quer dizer, o que ela achou e para onde ir.
        await titulo("Score 412");
        await g.getByText("Boa Vista, Consultado em 30/12/2026").waitFor();
        await g.getByText("Risco Médio de Atraso", { exact: true }).waitFor();
        await g.getByText("Faltam 88 pontos para a faixa boa.").waitFor();
        await pinoNaZona(g, "medio");
        await g.getByRole("heading", { name: "4 Negativações na Boa Vista" }).waitFor();
        assert.equal(await g.getByRole("button", { name: /Loja Fictícia/ }).isVisible(), false);
        await cabe(g, "Score");
        await foto("score");
        await g.getByText("Ver Mais 1").click();
        await g.getByRole("button", { name: /Loja Fictícia/ }).waitFor();
        await g.getByText("Serasa", { exact: true }).waitFor();
        for (const acao of [/Consultar a Quod/, /Consultar Protestos/, /Achar um Fiador/, /Ver Consulta Completa/])
            await g.getByRole("button", { name: acao }).waitFor();
        await g.getByRole("button", { name: /Ver Consulta Completa/ }).scrollIntoViewIfNeeded();
        await foto("score-fim");
        assert.ok(await g.locator(".fqLinha > .odLogo").evaluateAll(els => els.length > 0 && els.every(el => {
            const caixa = el.getBoundingClientRect(), img = el.querySelector("img").getBoundingClientRect();
            return img.top >= caixa.top && img.bottom <= caixa.bottom;
        })), "o logo cabe no quadro");
        assert.equal(new Set(await g.locator(".fqLinha:visible").filter({ hasText: /Modelo|Fictícia/ })
            .evaluateAll(els => els.map(el => Math.round(el.firstElementChild.getBoundingClientRect().left)))).size, 1, "linhas alinhadas");
        // A negativação volta para o score, e o teste leva ao campo da renda.
        await g.getByRole("button", { name: /^BCO MODELO/ }).click();
        await titulo(itens[0].credor);
        await g.getByRole("button", { name: "Voltar", exact: true }).click();
        await titulo("Score 412");
        await g.getByRole("button", { name: "Testar Aluguel ou Parcela" }).click();
        await g.waitFor({ state: "hidden" });
        await page.waitForFunction(() => document.activeElement?.id === "fcParcela");

        const aluguel = tela.getByLabel("Testar Aluguel ou Parcela");
        for (const texto of ["", "0", "0,00", "mil", "1.80.0"]) {
            await aluguel.fill(texto);
            assert.equal(await tela.getByRole("button", { name: "Ver Teste" }).isDisabled(), true, onde);
        }
        await aluguel.fill("R$ 1.800,50");
        await cabe(tela, "tela");
        await foto("tela");
        await aluguel.press("Enter");
        await titulo("Aluguel de R$ 1.800,50");
        await g.getByText("Só com Garantia", { exact: true }).waitFor();
        assert.equal(await g.locator(".fcPino").evaluate(el => el.parentElement.dataset.cor), "verde");
        await cabe(g, "teste");
        await foto("teste");
        await fechar();
        await aluguel.fill("2.460,01");
        await tela.getByRole("button", { name: "Acima da Renda" }).click();
        assert.equal(await g.locator(".fcPino").evaluate(el => el.parentElement.dataset.cor), "vermelho");
        await fechar();

        await tela.getByRole("button", { name: /^BCO MODELO/ }).click();
        await titulo(itens[0].credor);
        assert.equal(await g.getByRole("button", { name: "Anterior" }).isDisabled(), true);
        await g.getByText("Prazo para sair").waitFor();
        assert.equal(await g.locator(".fcBases [data-estado=at]").count(), 2, onde);
        await g.getByRole("button", { name: /Quod Consultar/ }).waitFor();
        await g.getByRole("button", { name: /Consultar Protestos/ }).waitFor();
        await cabe(g, "negativação");
        await foto("negativacao");
        await g.getByRole("button", { name: "Ver Processo Deste Credor" }).click();
        await g.getByText("Contra Banco Modelo S.A.", { exact: true }).waitFor();
        assert.deepEqual({ lado: recortes.at(-1).lado, contra: recortes.at(-1).contra }, { lado: "re", contra: itens[0].credor });
        await g.getByRole("button", { name: "Voltar", exact: true }).click();
        await titulo(itens[0].credor);
        await g.getByRole("button", { name: "Próxima" }).press("Enter");
        await titulo(credorEspecial);
        assert.equal(await g.locator("h2 img").count(), 0);
        await g.getByText("Prazo de Cinco Anos Encerrado").waitFor();
        await g.getByText("Não Consta", { exact: true }).waitFor();
        assert.equal(await g.getByRole("button", { name: "Criar Tarefa" }).count(), 1);
        await g.getByRole("button", { name: "Próxima" }).click();
        await g.getByText("Data de Vencimento Não Informada").waitFor();
        await g.getByRole("button", { name: "Próxima" }).click();
        assert.equal(await g.getByRole("button", { name: "Próxima" }).isDisabled(), true);
        assert.equal(await g.locator(".fcMontante").innerText(), "Não Informado");
        await fechar();
        await tela.getByRole("button", { name: "Ver Todas" }).click();
        await titulo("Negativações");
        assert.equal(await g.locator(".fcPainel .fqLinha").count(), 4);
        await fechar();

        await tela.getByRole("button", { name: /Achar um Fiador/ }).click();
        assert.deepEqual(await g.locator(".fcPainel button [class=fqTexto]").allTextContents(), ["Caio PradoFilho", "Rita LopesMesmo Telefone"]);
        assert.equal(lidas.filter(id => id === caio.id || id === rita.id).length, 0);
        await g.getByRole("button", { name: /Rita Lopes/ }).click();
        await g.getByText("Score Bom, Sem Negativações").waitFor();
        await g.getByRole("button", { name: "Abrir Ficha" }).waitFor();
        await g.getByRole("button", { name: /Caio Prado/ }).click();
        await g.getByText("Ver o Crédito de Caio Prado").waitFor();
        await g.getByRole("button", { name: /Consultar, R\$\s*4,49/ }).waitFor();
        assert.equal(await g.locator(".proximoPasso").count(), 1);
        assert.equal(await g.getByRole("button", { name: "Ver Tudo Que Falta" }).count(), 0);
        assert.ok(!JSON.stringify(cotacoes.at(-1)).includes("Motivo específico do titular"));
        assert.deepEqual(consultas, []);
        await cabe(g, "fiador");
        await foto("fiador");
        await g.getByRole("button", { name: /Consultar, R\$\s*4,49/ }).click();
        await g.locator("#direct").waitFor();
        assert.equal(await g.locator("#sendOrder").innerText(), "Continuar");
        assert.equal(await g.locator("#motivoCaso").count(), 0);
        assert.equal(await g.getByText("Motivo específico do titular do contrato", { exact: true }).count(), 0);
        assert.deepEqual(consultas, []);
        await fechar();

        // A linha de uma fonte mostra aquela fonte, não a consulta inteira.
        const dividas = await abrirCategoriaFicha(page, "dividas");
        const fonte = chave => dividas.locator(`.fqQuadro [data-fq-abre="r:${chave}"]`);
        await fonte("cadin_nacional").click();
        await g.getByText("Esta fonte não apontou registro na data da consulta.").waitFor();
        assert.equal(await g.locator(".fqPrincipal").innerText(), "Abrir Comprovante");
        assert.match(await g.innerText(), /Consultado em\s+30\/12\/2026/);
        await g.getByRole("button", { name: /Consultar de Novo/ }).waitFor();
        await cabe(g, "fonte sem registro");
        await foto("fonte-limpa");
        await fechar();
        await fonte("sefaz_sp_cadin").click();
        await g.getByText("Isso não quer dizer que não há registro.").waitFor();
        assert.match(await g.locator(".fqPrincipal").innerText(), /^Tentar de Novo/);
        await foto("fonte-falha");
        await g.getByRole("button", { name: /Ver Consulta Completa/ }).click();
        await g.getByRole("heading", { name: "Consulta Fictícia" }).waitFor();
        await fechar();
        // A Prefeitura não publica valor nem data: a linha conta as pendências e diz onde regularizar.
        const prefeitura = dividas.locator(".fqQuadro button").filter({ hasText: "CADIN Municipal" });
        assert.match(await prefeitura.innerText(), /26 Pendências/);
        await prefeitura.click();
        await g.getByText("20 Pendências").waitFor();
        assert.doesNotMatch(await g.innerText(), /Não Informad|Sem Data/);
        await foto("prefeitura");
        await g.getByRole("button", { name: /Órgão Modelo/ }).click();
        await g.getByText("Rua Exemplo, 1, das 8h às 16h").waitFor();
        assert.doesNotMatch(await g.innerText(), /Não Informad|Sem Data/);
        await cabe(g, "pendências da Prefeitura");
        await foto("prefeitura-item");
        await g.getByRole("button", { name: /Ver Consulta/ }).click();
        await g.getByText("Registro Fictício").waitFor();
        await foto("fonte-consta");
        await fechar();
        await fonte("sefaz_sp_cadin").click();
        await g.getByRole("button", { name: /Ver Consulta Completa/ }).click();
        // Cada fonte tem um bloco, com o nome maior que o das linhas. Cada registro traz tudo na própria linha.
        const blocos = g.locator(".creditoBloco"), letra = alvo => alvo.evaluate(el => parseFloat(getComputedStyle(el).fontSize));
        await blocos.first().waitFor();
        assert.deepEqual(await blocos.locator(".creditoOrigemNome b").allInnerTexts(), ["Protestos em Cartório", "Dívida Ativa da União", "CADIN da Prefeitura de SP"]);
        assert.ok(await letra(blocos.first().locator(".creditoOrigem b")) > await letra(blocos.first().locator(".creditoNomeCredor b").first()));
        assert.match(await blocos.first().innerText(), /Dívidas levadas a cartório[\s\S]*32\.000,50[\s\S]*5 Protestos[\s\S]*Protesto de 19\/10\/2026\s+Campinas, SP/);
        assert.match(await blocos.nth(1).innerText(), /Contribuição Previdenciária Segurados\s+2 Débitos, até 07\/2026[\s\S]*1\.300,00[\s\S]*IRRF\s+Desde 06\/07\/2026/);
        assert.match(await blocos.nth(2).innerText(), /26 Pendências[\s\S]*Órgão Modelo[\s\S]*20 Pendências[\s\S]*Onde Regularizar Rua Exemplo, 1, das 8h às 16h/);
        assert.equal(await blocos.nth(2).getByRole("link", { name: "exemplo.test/regularizar" }).getAttribute("href"), "https://exemplo.test/regularizar");
        assert.doesNotMatch(await g.innerText(), /não Informado|R D Ativa/i);
        // Cada bloco diz de qual consulta veio.
        const consulta = blocos.nth(1).locator(".creditoConsulta");
        assert.match(await consulta.innerText(), /Consulta: Lista de Devedores da PGFN\s+Procuradoria-Geral da Fazenda Nacional, Consultado em 30\/12\/2026/);
        assert.equal(await consulta.getByRole("link", { name: "Comprovante de Lista de Devedores da PGFN" }).getAttribute("href"), "/app/consulta/resultado/5/comprovante/pgfn_devedores?preview=1");
        assert.match(await blocos.nth(2).locator(".creditoConsulta").innerText(), /^Consulta: CADIN Municipal\s+Consultado em 30\/12\/2026$/);
        assert.equal(await blocos.nth(2).locator(".creditoConsulta a").count(), 0);
        await g.getByRole("heading", { name: "Todas as Consultas" }).waitFor();
        await cabe(g, "blocos de dívida");
        await foto("blocos");
        await blocos.nth(1).locator(".creditoAbrirCredor").click();
        assert.equal(await blocos.nth(1).locator(".creditoItens:visible li").count(), 2);
        await blocos.nth(2).scrollIntoViewIfNeeded();
        await foto("blocos-fim");
        await blocos.first().getByRole("button", { name: "Ver Mais 1" }).click();
        await blocos.first().getByText("Protesto sem Data").waitFor();
        assert.match(await page.evaluate(() => document.activeElement.innerText), /Protesto sem Data/);
        await fechar();
        assert.deepEqual(consultas, []);

        for (const [valor, zona] of [[300, "baixo"], [301, "medio"], [500, "medio"], [501, "bom"]]) {
            dados = { ...credito, score: valor, zona, scores: [pontuacao(valor, zona)] };
            await abrir();
            await pinoNaZona(tela, zona);
        }

        dados = { ...credito, bases: [bases[0], { ...bases[1], estado: "falha" }], negativacoes: 0, negativado: null, itens: [] };
        await abrir();
        await tela.getByText("Sem Resposta", { exact: true }).waitFor();
        await tela.getByLabel("Testar Aluguel ou Parcela").fill("1.800,50");
        await tela.getByRole("button", { name: "Falta Conferir" }).click();
        await g.getByText("Falta Conferir", { exact: true }).waitFor();
        await fechar();

        restritas = true;
        dados = { ...credito, bases: [bases[0]], itens: itens.map(item => ({ ...item, bases: ["boavista"] })) };
        await abrir();
        assert.doesNotMatch(await secao.locator(".fqFalta").innerText(), /Serasa|Quod/);
        await tela.getByRole("button", { name: /^BCO MODELO/ }).click();
        assert.equal(await g.locator(".fcBases .fcBase").count(), 1);
        await fechar();
        restritas = false;

        dados = null;
        await abrir();
        assert.equal(await secao.locator(".pfResposta").textContent(), "Crédito Não Consultado");
        await tela.getByText("Ver Score e Negativações").waitFor();
        await tela.getByText("O Que a Ficha Já Mostra").waitFor();
        assert.equal(await tela.locator(".proximoPasso").count(), 1);
        assert.equal(await secao.locator(".fqFalta").isVisible(), false);
        await cabe(tela, "crédito não consultado");
        await foto("vazio");

        await abrir(empresa);
        await tela.getByText("Faturamento Presumido").waitFor();
        assert.equal(await tela.locator(".fcTrilho, .fcTeste").count(), 0);
        await tela.getByText("Escala Não Informada", { exact: false }).waitFor();
        await cabe(tela, "empresa");
        assert.deepEqual(erros, [], onde);
        assert.deepEqual(consultas, [], onde);
        console.log(onde);
    } finally {
        await browser.close();
    }
}
