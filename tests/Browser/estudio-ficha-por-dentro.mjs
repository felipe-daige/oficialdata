import assert from "node:assert/strict";
import { readFileSync } from "node:fs";
import { chromium } from "./Admin/playwright.mjs";
import { larguras, temas } from "./cenarios.mjs";
import { componentes, irParaFicha as irPara } from "./estudio-componentes.mjs";

const base = "/app/investigacao/estudio";
const html = componentes(readFileSync("resources/views/autenticado/investigacao/estudio.blade.php", "utf8")).replace(/{{.*?}}/g, "test");
const pf = { id: 3, nome: "Marina Prado", documento: "52998224725", tipo_pessoa: "PF" };
const pj = { id: 4, nome: "Prado Comércio", documento: "11222333000181", tipo_pessoa: "PJ" };
const linha = (chave, origem, i, estado = "nao_encontrado", label = "Nada Consta") => ({
    chave, origem, estado: "Consultado", indicador: { estado, label }, detalhes_url: `/app/consulta/lote/${i}?fonte=${chave}`,
});
const historico = [
    linha("cadastro_pf", "Receita Federal", 1, "regular", "Regular"), linha("pgfn_devedores", "Dívida Ativa", 2, "irregular", "R$ 18.940,12"),
    linha("tjsp_primeiro_grau", "TJSP", 3, "irregular", "2 Processos"), linha("cnd_federal", "CND Federal", 4, "irregular", "Positiva"),
    linha("ceis", "CEIS", 5),
];
const fonte = (chave, sigla, nome, i) => ({ chave, sigla, nome, data: "30/12/2026", autor: null, url: `/app/consulta/lote/${i}?fonte=${chave}`, pdf: null });
const processo = { total: 2, re: 2, autora: 0, ativos: 1 };
const leitura = {
    respostas: { resumo: "R$ 18.940,12 em dívidas registradas.", identidade: "Situação do CPF, regular.", dividas: "R$ 18.940,12 em dívidas registradas.",
        processos: "É parte ré em 2 de 2 processos.", certidoes: "1 certidão pede atenção.", integridade: "Nada consta nas listas consultadas." },
    menu: { identidade: { texto: "CPF Regular" }, dividas: { texto: "R$ 18.940,12", atencao: true }, processos: { texto: "2 processos", atencao: true } },
    perguntas: { quem: { valor: "Marina Prado", apoio: "41 anos" }, deve: { valor: "R$ 18.940,12", apoio: "À União" } },
    passos: [{ categoria: "dividas", titulo: "Ver Dívidas", apoio: "Dívida ativa", acao: { tipo: "categoria", chave: "dividas" } }],
    identidade: { grupos: [{ titulo: "Registro", campos: [{ chave: "nome", rotulo: "Nome", valor: "Marina Prado", diverge: false, consultar: null,
        valores: [{ valor: "Marina Prado", fontes: [fonte("cadastro_pf", "RFB", "Receita Federal", 1)] }] }] }] },
    vinculos: { nos: { filho: { motivo: "Filho, pelo cadastro" }, loja: { percentual: 60, desde: "03/2019", situacao: "Ativa", motivo: "Sócia, pelo quadro da Receita" },
        obra: { percentual: 10, situacao: "Baixada", motivo: "Sócia, pelo quadro da Receita" }, socio: { motivo: "Sócio na mesma empresa" } },
        ligados: [{ de: "socio", para: "loja", motivo: "Os dois são sócios da mesma empresa" }] },
    bens: { 71: { etapa: "dona", valor: 512000, ano: 2019, penhora: false, onus: [], lida_em: "02/12/2026" }, 72: { etapa: "achado", onus: [] } },
    credito: { score: 412, maximo: 1000, faixa: "Regular", atencao: true, biro: "Boa Vista", renda: 8200, renda_origem: "Renda Presumida", negativacoes: 2, negativado: 3180.5, desde: "08/2025", divida_uniao: 18940.12 },
    dividas: { total: 18940.12, uniao: 18940.12, efeitos: [{ bom: false, texto: "A CND Federal pode sair positiva enquanto a dívida estiver aberta.", categoria: "certidoes" }],
        itens: [12400, 6540.12].map((valor, i) => ({ id: "d" + i, titulo: "Imposto de Renda", origem: "Dívida Ativa",
        valor, data: `202${i + 2}-03`, situacao: "Ativa", soma: true, fora: null, url: "/app/consulta/lote/2?fonte=pgfn_devedores" }))
            .concat({ id: "d9", titulo: "Protesto da Fazenda Nacional", origem: "1º Tabelionato", valor: 1320, data: "2024-06", situacao: null, soma: false, fora: "repetido", url: null }) },
    processos: { ...processo, valor_re_ativos: null, sem_uf: [], ufs: { SP: { estado: "tem", consultado_em: "30/12/2026", ...processo,
        tribunais: [{ nome: "TJSP", url: "/app/consulta/lote/3?fonte=tjsp_primeiro_grau", ...processo }] },
        MG: { estado: "nada", consultado_em: "30/12/2026", total: 0, re: 0, autora: 0, ativos: 0, tribunais: [] },
        RJ: { estado: "sem", consultado_em: "30/12/2026", total: 0, re: 0, autora: 0, ativos: 0, tribunais: [] } } },
    certidoes: [{ chave: "cnd_federal", titulo: "CND Federal", orgao: "Receita Federal", estado: "at", rotulo: "Positiva", emitida_em: "30/12/2026" },
        { chave: "cndt", titulo: "Débitos Trabalhistas", orgao: "TST", estado: "ok", rotulo: "Negativa", emitida_em: "20/12/2026", valida_ate: "18/06/2027", dias: 169, prazo: 180, pdf: "/app/arquivos/1" },
        { chave: "certidao_tjsp_civel", titulo: "Certidão Cível do TJSP", orgao: "TJSP", estado: "nao", rotulo: "Sem Resposta" }],
    integridade: { listas: [{ nome: "CEIS", orgao: "CGU", estado: "ok", rotulo: "Nada Consta", data: "30/12/2026" },
        { nome: "CNEP", orgao: "CGU", estado: "ok", rotulo: "Nada Consta", data: "30/12/2026" }, { nome: "Inidôneos", orgao: "TCU", estado: "ok", rotulo: "Nada Consta", data: "30/12/2026" }],
        empresas: [{ nome: "Prado Comércio", documento: "11222333000181", verificada: false, perfil: 4 }] },
    historico: [
        { tipo: "consulta", icone: "doc", titulo: "Dívida Ativa", apoio: "R$ 18.940,12", autor: null, em: "30/12/2026", url: "/app/consulta/lote/2?fonte=pgfn_devedores" },
        { tipo: "descoberta", icone: "rede", titulo: "Vínculo Encontrado", apoio: "João Silva", autor: null, em: "10/11/2026", url: null },
    ],
    fontes: { identidade: [fonte("cadastro_pf", "RFB", "Receita Federal", 1)], dividas: [fonte("pgfn_devedores", "PGFN", "Dívida Ativa da União", 2)] },
};
const vazia = { respostas: {}, menu: {}, perguntas: {}, passos: [], identidade: null, vinculos: null, bens: null, dividas: null, credito: null,
    processos: null, certidoes: null, integridade: null, historico: null, fontes: null };
const chaves = ["cadastro_pf", "cadastro", "protestos", "pgfn_devedores", "cnd_federal", "cndt", "busca_processual_nacional", "participacao_societaria",
    "credito_score_pf", "credito_score_pj", "renda_presumida", "investigativa_cpf", "improbidade", "ceis", "cnep"];
const catalogo = chaves.map(chave => ({ chave, nome: chave, estado: chave === "renda_presumida" ? "restrita" : "disponivel", valor: 3, preco_label: "R$ 3,00" }));
const categorias = ["identidade", "localizar", "vinculos", "bens", "dividas", "credito", "processos", "certidoes", "integridade"];
const informados = [
    { campo: "nome_mae", label: "Mãe", valor: "Lúcia-Prado" },
    { campo: "rg", label: "RG", valor: "00123456" },
    { campo: "orgao_expedidor", label: "Órgão expedidor", valor: "SSP <b>SP</b>" },
    { campo: "estado_civil", label: "Estado civil", valor: "Casada" },
];
const dadosPessoais = { titulo: "Dados Pessoais", campos: [
    { chave: "mae", rotulo: "Mãe", valor: "LUCIA PRADO" },
    { chave: "estado_civil", rotulo: "Estado Civil", valor: "Solteira" },
].map(campo => ({ ...campo, diverge: false, valores: [{ valor: campo.valor, fontes: [fonte("investigativa_cpf", "CPF", "Consulta CPF", 6)] }] })) };
const cenas = {
    pessoa: [pf, historico, { ...leitura, identidade: { grupos: [...leitura.identidade.grupos, dadosPessoais] } }, informados],
    empresa: [pj, historico.map(h => h.chave === "cadastro_pf" ? { ...h, chave: "cadastro" } : h), leitura],
    informada: [pf, [], vazia, informados],
    vazia: [pf, [], vazia],
    semLeitura: [pf, historico, undefined],
};

const no = (id, rotulo, extra) => ({ id, rotulo, ...extra });
const nos = [
    no("fone", "(11) 98888-1111", { tipo_informacao: "telefone" }), no("fone2", "(11) 3333-2222", { tipo_informacao: "telefone" }),
    no("mail", "marina.prado@exemplo.com", { tipo_informacao: "email" }),
    no("casa", "Rua das Acácias, 120, Vila Nova, São Paulo/SP", { tipo_informacao: "localizacao" }),
    no("filho", "Caio Prado", { tipo_pessoa: "PF", vinculo: "parente" }), no("loja", "Prado Comércio de Papéis Ltda", { tipo_pessoa: "PJ", vinculo: "socio" }),
    no("obra", "Obra Prima Engenharia Ltda", { tipo_pessoa: "PJ", vinculo: "socio" }), no("socio", "Paulo Neri", { tipo_pessoa: "PF", vinculo: "indicio" }),
];
nos[3].previa = { token: "a".repeat(40), dados: null };
const satelite = { preview: "/satelite.svg" };
const previa = { ponto: { precisao: "exata" }, satelite, fachada: null, fachada_ausente: null };
const comFachada = { ...previa, fachada: { preview: "/satelite.svg", capturada_em_rotulo: "03/2024" } };
const arestas = nos.map(({ id, vinculo = "contato" }) => ({ de: "alvo", para: id, vinculo, rotulo: { parente: "Filho", socio: "Sócia", indicio: "Indício" }[vinculo] || "Contato",
    fonte: "cadastro_quod", fonte_rotulo: "Quod", visto_em: "11/2026" }));
// Divide o telefone com a Marina, sem ligação direta.
nos.push(no("rita", "Rita Lopes", { tipo_pessoa: "PF" }));
arestas.push({ de: "rita", para: "fone2", vinculo: "contato", rotulo: "Contato", fonte: "cadastro_quod" });
const bens = [{ bem_id: 71, titulo: "Apartamento 82", tipo: "apartamento", situacao: "confirmado", matricula: "45.120", endereco: "Rua das Acácias, 120" },
    { bem_id: 72, titulo: "Matrícula 9.881", tipo: "imovel", situacao: "possivel", matricula: "9.881" }];

async function usarContatosEVinculos(page, onde, gravados) {
    await irPara(page, "localizar");
    const contato = page.locator('[data-fp-contato="fone"]');
    const ligar = contato.getByRole("link", { name: "Ligar para (11) 98888-1111" });
    assert.equal(await ligar.getAttribute("href"), "tel:+5511988881111", onde);
    assert.equal(await contato.getByRole("link", { name: /^WhatsApp/ }).getAttribute("href"), "https://wa.me/5511988881111", onde);
    assert.match(await page.locator('[data-fp-contato="fone2"] .fpAbre').innerText(), /Também de Rita Lopes/, onde);
    assert.ok(!await contato.locator(".fpFoi").isVisible(), onde);
    await ligar.evaluate(a => { a.addEventListener("click", e => e.preventDefault(), { once: true }); a.click(); });
    await contato.getByRole("button", { name: "Atendeu", exact: true }).click();
    await contato.getByText("Você confirmou").waitFor();
    assert.ok(gravados.length, onde);
    await page.locator("[data-fp-mapa] img").waitFor();
    assert.ok(await contato.locator(".fpAbre").evaluate(el => {
        const estilo = getComputedStyle(el);
        const [valor, apoio] = el.children;
        return estilo.display === "grid" && estilo.borderTopWidth === "0px"
            && valor.getBoundingClientRect().bottom <= apoio.getBoundingClientRect().top
            && Math.abs(valor.getBoundingClientRect().left - apoio.getBoundingClientRect().left) <= 1
            && el.scrollWidth <= el.clientWidth + 1;
    }), `${onde}: contato em duas linhas alinhadas`);
    assert.ok(await page.locator("[data-fp-mapa]").evaluate(el => {
        const mapa = el.getBoundingClientRect(), cartao = el.closest(".fpCaixa").getBoundingClientRect();
        return Math.abs(mapa.left - cartao.left) <= 1 && Math.abs(mapa.right - cartao.right) <= 1;
    }), `${onde}: mapa de borda a borda`);
    assert.equal(await page.evaluate(() => performance.getEntriesByType("resource").filter(r => r.name.includes("fachada=1")).length), 0, `${onde}: a fachada só vem no toque`);
    await page.locator("[data-fp-mapa]").click();
    await page.getByRole("dialog").getByText("Vista da Rua, foto de 03/2024").waitFor();
    await page.keyboard.press("Escape");
    await page.getByRole("dialog").waitFor({ state: "hidden" });

    await irPara(page, "vinculos");
    if (page.viewportSize().width <= 860) {
        assert.ok(await page.getByRole("group", { name: "Filtrar os Vínculos" }).evaluate(el =>
            getComputedStyle(el).flexWrap === "nowrap"
            && [...el.children].every(b => b.offsetTop === el.firstElementChild.offsetTop)), onde);
    }
    const rita = page.locator('[data-fp-no="rita"]');
    assert.match(await page.locator(".fpGrupo", { hasText: "Pistas para Conferir" }).innerText(), /Rita Lopes/, onde);
    await rita.locator("[data-fp-elo]").click();
    assert.equal(await rita.locator(".fpFio.fpPista").count(), 1, `${onde}: pista é fio tracejado`);
    await page.locator('[data-fp-filtro="Família"]').click();
    assert.deepEqual(await page.locator("[data-fp-no]:visible .fpAbre b").allInnerTexts(), ["Caio Prado"], onde);
}

async function usarNoCelular(page, onde) {
    await irPara(page, "processos");
    assert.ok(await page.locator(".frListaUf").isVisible() && !await page.locator(".frMapa").isVisible(), onde);
    await page.locator('[data-fr-vista="mapa"]').click();
    assert.ok(await page.locator(".frMapa").isVisible(), onde);
    await page.locator("#studioActions .odAcoes summary").click();
    await page.locator("#pfMenuSistema").click();
    await page.locator("body.expanded #rail").waitFor();
    await page.keyboard.press("Escape");
    await page.getByRole("button", { name: "Anotar", exact: true }).click();
    assert.ok(await page.locator("#pfAnotacao").evaluate(el => el === document.activeElement), onde);
    await page.locator("#studioHeading .studioBack").click();
}

// Marcar solta o pingo, que cai no botão e some. Um grupo solta vários.
async function marcarComPingo(page, onde) {
    await page.emulateMedia({ reducedMotion: "no-preference" });
    await page.evaluate(() => {
        window.pingos = 0;
        new MutationObserver(ms => ms.forEach(m => m.addedNodes.forEach(n => { if (n.className === "odPingo") window.pingos++; }))).observe(document.body, { childList: true });
    });
    await page.locator('[data-fr-atalho="nenhuma"]').click();
    await page.locator('[data-fr-grupo="integridade"]').click();
    await page.waitForFunction(() => window.pingos > 1 && !document.querySelector(".odPingo"));
    assert.match(await page.locator(".frCabeca", { has: page.locator('[data-fr-grupo="integridade"]') }).innerText(), /(\d) de \1 Marcadas/, onde);
    await page.emulateMedia({ reducedMotion: "reduce" });
}

for (const [width, height] of larguras([[1366, 768], [390, 844], [320, 700]])) {
    const browser = await chromium.launch();
    try {
        for (const tema of temas(["claro", "escuro"])) for (const [cena, [p, linhas, lida, digitados = []]] of Object.entries(cenas)) {
            const page = await browser.newPage({ viewport: { width, height }, reducedMotion: "reduce" });
            page.setDefaultTimeout(10000);
            const mobile = width <= 860, onde = `${cena} ${width} ${tema}`;
            const erros = [], gravados = [];
            let revisao = 0;
            page.on("pageerror", e => erros.push(e.message));
            await page.route("**/*", route => {
                const pedido = route.request(), { pathname, hostname } = new URL(pedido.url());
                if (hostname !== "localhost") return route.abort();
                if (pathname === base) return route.fulfill({ contentType: "text/html", body: html });
                if (/^\/(js|css|images|binary_files)\//.test(pathname)) return route.fulfill({ path: "public" + pathname });
                if (pathname === `${base}/ficha/${p.id}`)
                    return route.fulfill({ json: { p, origens: [], casos: [], dados: { situacao: "Regular", historico: linhas, leitura: lida, informados: digitados, bens: lida?.bens ? bens : [] } } });
                if (pathname === "/satelite.svg") return route.fulfill({ contentType: "image/svg+xml", body: '<svg xmlns="http://www.w3.org/2000/svg" width="640" height="320"><path fill="#5d7a52" d="M0 0h640v320H0z"/><path stroke="#c9c4b8" stroke-width="26" d="M0 210 640 120M230 0l70 320"/></svg>' });
                if (pathname.includes("/localizacao/")) return route.fulfill({ json: pedido.url().includes("fachada=1") ? comFachada : previa });
                if (pathname === `${base}/perfil/${p.id}` && pedido.method() === "PUT") {
                    gravados.push(pedido.postDataJSON());
                    return route.fulfill({ json: gravados.at(-1).visita ? {} : { revisao: ++revisao, tentativas: [] } });
                }
                if (pathname === `${base}/perfil/${p.id}`) return route.fulfill({ json: {
                    rede: { raiz: "alvo", nos: [{ ...p, id: "alvo", rotulo: p.nome, estado: "raiz" }, ...(cena === "vazia" ? [] : nos)], arestas: cena === "vazia" ? [] : arestas }, pessoas: { alvo: p.id },
                    estado: { nota: "Texto antigo" }, visita: "2026-12-01T12:00:00Z", revisao: 0 } });
                if (pathname.startsWith(base + "/catalogo/")) return route.fulfill({ json: catalogo });
                return route.fulfill({ json: {} });
            });
            const modulos = [];
            page.on("request", pedido => {
                const url = new URL(pedido.url());
                if (/\/estudio-ficha-(pessoa|risco)\.js$/.test(url.pathname)) modulos.push(url);
            });
            await page.goto(`http://localhost${base}#perfil/${p.id}`);
            await page.locator(".pfOffers[data-loaded]").waitFor({ state: "attached" });
            assert.equal(modulos.length, 2, onde);
            assert.ok(modulos.every(url => url.searchParams.has("v")), `${onde}: os módulos importados têm versão`);
            await page.mouse.move(width / 2, height / 2);
            if (tema === "escuro") await page.locator("#theme").evaluate(b => b.click());
            const conteudo = page.locator("#content"), quadro = page.locator(".pfQuadro");
            const cabe = async parte => {
                assert.ok(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth), `${onde} ${parte}: largura`);
                assert.deepEqual(await conteudo.evaluate(el => {
                    const { right } = el.getBoundingClientRect();
                    return [...el.querySelectorAll("#pfV4 *")].filter(n => n.checkVisibility() && !n.closest("svg, .odAbas, .odPilulas, .pfMenu > *, .frFiltros > *")
                        && n.getBoundingClientRect().right > right + 1).map(n => n.tagName + "." + n.className + " " + n.getBoundingClientRect().right).slice(0, 5);
                }), [], `${onde} ${parte}: sobra`);
                if (!mobile) assert.ok(await conteudo.evaluate(el => el.scrollHeight <= el.clientHeight + 1), `${onde} ${parte}: a página rola`);
            };
            const foto = parte => process.env.ESTUDIO_CAPTURAS
                && page.screenshot({ path: `${process.env.ESTUDIO_CAPTURAS}/por-dentro-${cena}-${parte}-${width}-${tema}.png` });
            if (lida) {
                const cor = tema === "escuro" ? "rgb(19, 35, 58)" : "rgb(16, 38, 66)";
                assert.equal(await page.locator(".vHero > .vFlex").evaluate(el => getComputedStyle(el).backgroundColor), cor, onde);
            }
            if (lida && mobile) {
                const barra = page.locator(".pfActions");
                assert.ok(await barra.evaluate(el => {
                    const acoes = [...el.querySelectorAll(":scope > button")];
                    return acoes.length === 3 && acoes.every(b => {
                        const r = b.getBoundingClientRect();
                        return r.width >= 44 && r.height >= 44 && r.left >= 0 && r.right <= innerWidth
                            && b.scrollWidth <= b.clientWidth + 1;
                    });
                }), `${onde}: barra de baixo inteira`);
            }
            await foto("resumo");
            await cabe("resumo");

            if (lida === vazia) {
                await quadro.getByText("O Que Você Vai Fazer?").waitFor();
                assert.equal(await page.locator("[data-pf-objetivo]").count(), 4);
                await irPara(page, "identidade");
                assert.equal(await quadro.locator("[data-fp-campo]").count(), digitados.length, onde);
                if (digitados.length) {
                    assert.equal(await quadro.locator(".fpGradeIdentidade h3").innerText(), "Informado por Você", onde);
                    await quadro.locator("[data-fp-campo]").filter({ hasText: "Órgão Expedidor" }).click();
                    assert.equal(await quadro.locator(".fpVariantes b").innerText(), "SSP <b>SP</b>", onde);
                    assert.equal(await quadro.locator(".fpVariantes b b, [data-fp-valor] b").count(), 0, onde);
                    await cabe("identidade");
                }
                await irPara(page, "resumo");
                await page.locator('[data-pf-objetivo="0"]').click();
                const gaveta = page.getByRole("dialog").filter({ hasText: "Alugar um Imóvel" });
                await gaveta.waitFor();
                assert.doesNotMatch(await gaveta.innerText(), /renda_presumida/, onde + ": fonte restrita fora do objetivo");
            } else if (cena === "semLeitura") {
                assert.equal(await page.locator("#pfV4[data-leitura], .pfTela, .pfRodape").count(), 0, onde);
                await page.locator(mobile ? '.pfSection[data-categoria="dividas"] .odCatAbre' : '.pfMenu [data-pf-ir="dividas"]').click();
                assert.ok(await page.locator('[data-linha="pgfn_devedores"]').first().isVisible(), onde);
            } else {
                const capa = page.locator(".vHero");
                assert.match(await capa.locator(".pfFato").innerText(), /^R\$\s18\.940,12\s+Dívida com a União$/, onde);
                assert.equal(await capa.locator(".pfMais").innerText(), "E mais 4 pontos de atenção", onde);
                assert.equal(await capa.locator('.pfAnel circle:not([data-tom="falta"])').count(), 5, onde);
                assert.equal(await capa.locator(".pfFalar a").first().getAttribute("href"), "tel:+5511988881111", onde);
                for (const chave of categorias) {
                    await irPara(page, chave);
                    const secao = page.locator(`.pfSection[data-categoria="${chave}"]`);
                    await secao.locator(".pfRodape").waitFor();
                    if (chave === "identidade" && cena === "pessoa") {
                        const pessoais = secao.locator(".fpGradeIdentidade section").filter({ hasText: "Dados Pessoais" });
                        const painel = secao.locator("[data-fp-identidade]");
                        for (const [rotulo, digitado, consulta, diverge] of [
                            ["Mãe", "Lúcia-Prado", "LUCIA PRADO", false], ["Estado Civil", "Casada", "Solteira", true],
                        ]) {
                            const campo = pessoais.locator("[data-fp-campo]").filter({ hasText: rotulo });
                            assert.equal(await campo.locator("[data-fp-valor]").textContent(), digitado, onde);
                            assert.equal(await campo.getByText("Informado por Você").count(), Number(!diverge), onde);
                            assert.equal(await campo.getByText("Diverge").count(), Number(diverge), onde);
                            await campo.click();
                            assert.deepEqual(await painel.locator(".fpVariantes b").allTextContents(), [digitado, consulta], onde);
                            assert.equal(await painel.locator("li").first().innerText(), "Informado por Você", onde);
                            assert.match(await painel.locator("li").last().innerText(), /Consulta CPF/, onde);
                        }
                        const avulsos = secao.locator(".fpGradeIdentidade section").filter({ has: page.getByText("RG", { exact: true }) });
                        assert.equal(await avulsos.locator("h3").innerText(), "Informado por Você", onde);
                        await avulsos.getByText("00123456").click();
                        assert.equal(await painel.locator(".fpVariantes b").innerText(), "00123456", onde);
                    }
                    await cabe(chave);
                    await foto(chave);
                    if (lida.respostas[chave]) assert.equal(await secao.locator(".pfResposta").innerText(), lida.respostas[chave], onde);
                    if (lida[chave]) assert.equal(await secao.locator(`[data-pf-grupo="${chave}-todas"][open]`).count(), 0, onde);
                    if (!mobile) continue;
                    assert.equal(await page.locator("#studioHeading .studioTitle").evaluate(el => el.firstChild.data), p.nome, onde);
                    const acao = page.locator("#pfCompletar");
                    if (await acao.getAttribute("aria-label")) {
                        const titulo = await secao.locator(".pfTituloCategoria h2").innerText();
                        assert.equal(await acao.getAttribute("aria-label"), "Completar " + titulo, onde);
                        assert.equal(await acao.locator("span").first().innerText(), "Completar", onde);
                    } else assert.match(await acao.innerText(), /^Completar Ficha/, onde);
                    assert.ok(await acao.evaluate(b => b.scrollWidth <= b.clientWidth + 1), onde);
                    assert.equal(await page.locator(".pfSection:visible").count(), 1, onde);
                }
                await usarContatosEVinculos(page, onde, gravados);
                await foto("vinculos-aberto");
                if (mobile) await usarNoCelular(page, onde);
                await irPara(page, "dividas");
                await page.getByRole("button", { name: "De Onde Veio: Dívida Ativa da União" }).click();
                const origem = page.getByRole("dialog").filter({ hasText: "Consultado em" });
                await origem.waitFor();
                assert.match(await origem.innerText(), /30\/12\/2026/);
                await page.keyboard.press("Escape");
                await origem.waitFor({ state: "hidden" });
                await page.locator('.pfSection[data-categoria="dividas"] .pfRodape [data-pf-ir="falta"]').click();
                await page.locator("#pfTelaFalta .fr").waitFor();
                assert.equal(await page.locator("#pfTelaFalta").getByText("renda_presumida").count(), 0);
                await cabe("falta");
                assert.ok(await page.getByRole("heading", { name: "Falta Consultar" }).isVisible(), onde);
                assert.match(await page.locator("#pfRespostaFalta").innerText(), /consultad|conclusão/i, onde);
                assert.equal(await page.locator("#pfTelaFalta .frFalta:not(.frCabeca) .odCategoria").count(), 0, onde);
                await marcarComPingo(page, onde);
                await foto("falta");
                if (mobile) {
                    const consultar = page.locator("#pfCompletar");
                    await page.locator('[data-fr-atalho="tudo"]').click();
                    assert.match(await consultar.innerText(), /^Consultar \d+\s*R\$/, onde);
                    await page.locator('[data-fr-atalho="nenhuma"]').click();
                    assert.ok(await consultar.isDisabled(), onde);
                    await page.locator("#studioHeading .studioBack").click();
                    assert.ok(await page.locator(".pfFato").isVisible(), `${onde}: a seta volta ao Resumo`);
                }
            }

            if (lida !== vazia) {
                if (mobile && cena !== "semLeitura") await irPara(page, "historico");
                else await page.locator('[data-view="3"]').click();
                assert.ok(await page.locator("#pfNote").isVisible());
                if (mobile && cena !== "semLeitura") assert.match(await page.locator("#pfCompletar").innerText(), /^Completar Ficha/, onde);
                if (cena !== "semLeitura") {
                    assert.equal(await page.locator("#pfTempo .pfNovo").count(), 1, onde);
                    assert.ok(gravados.some(g => g.visita), `${onde}: guarda a visita`);
                    await page.locator('[data-pf-filtro="descoberta"]').click();
                    assert.equal(await page.locator("#pfTempo li").count(), 1);
                    await page.locator('[data-pf-filtro=""]').click();
                }
                await page.locator("#pfAnotacao").fill("Atendeu e pediu retorno");
                await page.locator("#pfAnotar button").click();
                await page.locator("#pfTempo").getByText("Atendeu e pediu retorno").waitFor();
                assert.match(gravados.at(-1).nota, /^Texto antigo\n\d{2}\/\d{2}\/\d{4} \d{2}:\d{2}: Atendeu e pediu retorno$/, onde);
                assert.equal(await page.locator("#pfNote").inputValue(), gravados.at(-1).nota);
                await foto("historico");
                assert.ok(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth), `${onde}: Histórico`);
            }
            assert.deepEqual(erros, [], onde);
            await page.close();
            console.log("Ficha por dentro", cena, width, tema, "OK");
        }
    } finally {
        await browser.close();
    }
}
