import { larguras, temas } from "./cenarios.mjs";
import assert from "node:assert/strict";
import { readFileSync } from "node:fs";
import { chromium } from "./Admin/playwright.mjs";
import { componentes, conferirGaveta, escaparGaveta, separadoresVisiveis } from "./estudio-componentes.mjs";
import { caminhoPublico, evidencias } from "../Frontend/support/caminhos.mjs";

// O Início: a faixa da busca, os doze atalhos e o que retomar. Do notebook (1366x657, 1280x650)
// ao 1440x900 tudo cabe sem rolar. Os atalhos com órgão mostram os logos oficiais, nunca marca de fornecedor.
// Enquanto se digita, a busca reconhece o tipo: os atalhos que servem ficam com o logo na cor, os outros em cinza.
const base = "/app/investigacao/estudio";
const html = componentes(readFileSync("resources/views/autenticado/investigacao/estudio.blade.php", "utf8"))
    .replace(/{{.*?}}/g, "test").replace('data-saldo="test"', 'data-saldo="150"');
const pasta = evidencias("estudio-inicio");
const cota = { eixo: "consultas", restante: 105, limite: 175, usado: 70, diaria: true, trial: false, cheia: false, cartorio: false };
const caso = (id, nome, documento, estado, situacao = "andamento") =>
    ({ id, nome: "Caso " + nome, alvo_tipo: "documento", alvo_documento: documento, alvo_nome: nome, situacao, estado });
const casos = [
    caso(11, "Marina Teles Andrade", "52998224725", "Resultado Novo", "novidade"),
    caso(12, "Horizonte Engenharia LTDA", "11222333000181", "Em Andamento"),
    caso(13, "Ricardo Alves", "11144477735", "Concluído", "concluido"),
];
const completo = {
    casos,
    voltar: casos.slice(0, 2).concat(caso(14, "Paulo Nunes", "93541134780", "Parado Há 6 Dias", "parado")),
    mudancas: [
        { id: "a1", nome: "MARINA TELES ANDRADE", titulo: "Protesto Novo", quando: "Hoje" },
        { id: "a2", nome: "OFICINA DO VALE LTDA", titulo: "Endereço Mudou", quando: "Ontem" },
        { id: "a3", nome: "PAULO NUNES", titulo: "Certidão Trabalhista Vencendo", quando: "20/12" },
    ],
    atalhos: {
        localizar: { valor: 2.9, minimo: false, cota }, bens: { valor: 49.9, minimo: true, cota: null },
        dividas: { valor: 0, minimo: false, cota: null }, vinculos: { valor: 1.5, minimo: false, cota },
        processos: { valor: 14.9, minimo: false, cota: null }, certidoes: { valor: 9.9, minimo: false, cota },
        rural: { valor: 19.9, minimo: true, cota: null }, previa: { valor: 25, minimo: true, cota: null },
        matricula: null, checagem: { valor: 39.9, minimo: false, cota: null },
    },
};
// Os logos como o servidor manda: a miniatura quando existe, o original quando não.
const orgao = (nome, arquivo) => ({ nome, logo: "/images/orgaos/" + arquivo, fundo: null });
const receita = orgao("Receita Federal do Brasil", "mini/receita-federal.webp"), onr = orgao("Registro de Imóveis", "onr.svg");
const pgfn = orgao("Procuradoria-Geral da Fazenda Nacional (PGFN)", "mini/pgfn.webp"), tst = orgao("Tribunal Superior do Trabalho (TST)", "tst.png");
completo.logos = {
    localizar: [], bens: [onr, receita], dividas: [orgao("Central Nacional de Protesto (CENPROT)", "cenprot.png"), pgfn],
    vinculos: [receita], processos: [orgao("Conselho Nacional de Justiça (CNJ)", "cnj.svg"),
        orgao("Tribunal de Justiça do Estado de São Paulo (TJSP)", "tjsp.png"), orgao("Justiça do Trabalho", "mini/justica-trabalho.webp")],
    certidoes: [receita, tst, orgao("Conselho da Justiça Federal (CJF)", "justica-federal.svg")],
    rural: [orgao("Instituto Nacional de Colonização e Reforma Agrária (Incra)", "mini/incra.webp"),
        orgao("Sistema Nacional de Cadastro Ambiental Rural (SICAR)", "govbr.png")],
    previa: [onr], matricula: [onr], checagem: [receita, pgfn, tst],
};
const SEM_ORGAO = ["localizar", "acompanhar", "novo"];
const FORNECEDOR = /quod|sollos|serasa|boa ?vista|infosimples|bigdata|assertiva|directdata/i;
const whatsapp = "https://wa.me/5500012345678?text=Pedir%20acesso";
const vazio = { casos: [], voltar: [], mudancas: [], atalhos: { ...completo.atalhos,
    processos: { estado: "restrita", nome: "Busca Processual Nacional", pedir_acesso_url: whatsapp },
    matricula: { estado: "deposito" },
    checagem: { estado: "restrita", nome: "KYC e KYB", pedir_acesso_url: whatsapp } }, logos: completo.logos };
const familias = [["localizar", "Contatos"], ["bens", "Bens"], ["dividas", "Dívidas e Protestos"],
    ["vinculos", "Vínculos"], ["processos", "Processos"], ["certidoes", "Certidões"], ["rural", "Imóvel Rural"]];

const browser = await chromium.launch({ executablePath: process.env.CHROMIUM_PATH || "/usr/bin/chromium" });
try {
    // O fluxo inteiro no notebook, no 1440x900 e no celular; nos outros tamanhos, só caber sem rolar.
    const telas = [[1366, 657, true], [1440, 900, true], [390, 844, true], [1280, 650, false], [1536, 730, false], [1920, 950, false]]
        .filter(([w, h]) => !process.env.INICIO_TELAS || process.env.INICIO_TELAS.split(",").includes(w + "x" + h));
    for (const [width, height, inteiro] of larguras(telas)) {
        for (const tema of temas(["claro", "escuro"])) {
            const celular = width === 390, baixa = height <= 760;
            const p = await browser.newPage({ viewport: { width, height }, hasTouch: celular, reducedMotion: "reduce" });
            p.setDefaultTimeout(10000);
            const erros = [], navegacoes = [];
            let cenario = completo, falhar = false;
            p.on("pageerror", e => erros.push(e.message));
            await p.addInitScript(t => localStorage.setItem("od-estudio-tema", t === "escuro" ? "dark" : "light"), tema);
            await p.route("**/*", async route => {
                const req = route.request();
                const { pathname, searchParams } = new URL(req.url());
                const json = (dado, status = 200) => route.fulfill({ json: dado, status });
                if (/^\/(js|css|images|binary_files)\//.test(pathname)) return route.fulfill({ path: caminhoPublico(pathname.slice(1)) });
                if (pathname === base) return route.fulfill({ contentType: "text/html", body: html });
                // Os atalhos que levam a outra tela: só o destino importa aqui.
                if (["/app/relatorios/historico", "/app/monitoramento"].includes(pathname)) {
                    navegacoes.push(pathname + new URL(req.url()).search);
                    return route.fulfill({ contentType: "text/html", body: "<title>Destino</title>" });
                }
                if (pathname === base + "/inicio") {
                    if (falhar) {
                        falhar = false;
                        return json({ message: "Não foi possível abrir o Início." }, 500);
                    }
                    return json(cenario);
                }
                if (pathname === base + "/sincronizar") return json({ mais: false, apos: 0, alterado: false });
                const caso = pathname.match(/\/caso\/(\d+)$/);
                if (caso) return json({ id: Number(caso[1]), nome: "Caso", layout: {}, revisao: 0, fichas: [], pessoas: {}, pistas: [], historico: [],
                    outros_alvos: { itens: [], mais: false }, rede: { raiz: "raiz", nos: [{ id: "raiz", rotulo: "Caso", tipo_pessoa: "PF", estado: "raiz" }], arestas: [] } });
                if (pathname === base + "/lista") return json({ pessoas: [
                    { id: 1, nome: "Marina Teles Andrade", documento: "52998224725", papel: "Alvo", fonte: "Busca direta", casos: 1 },
                ], paginas: 1 });
                if (pathname === base + "/consultas" && searchParams.get("modo") === "atalhos")
                    return json({ minimo: 10, itens: [{ chave: "registradores_matricula", nome: "Matrícula",
                        ...(cenario === vazio ? { disponivel: false, deposito: true } : { disponivel: true, valor: 25 }) }] });
                if (pathname === base + "/emolumentos")
                    return json({ SP: { previa: 7.62, medido_em: "2026-09-25", municipios: {} } });
                if (pathname === "/favicon.ico" || pathname.startsWith("/fonts/")) return route.abort();
                if (req.method() !== "GET") erros.push("Operação inesperada " + req.method() + " " + pathname);
                return json({});
            });
            const abrir = async () => {
                await p.goto("http://localhost" + base + "#inicio");
                await p.locator(".inicioCorpo:not([aria-busy]) #recent .inicioLinha").first().waitFor({ state: "attached" });
            };
            const foto = nome => p.screenshot({ path: `${pasta}/${width}x${height}-${tema}-${nome}.png` });
            const atalho = chave => p.locator(`.inicioAtalho[data-atalho="${chave}"]`);
            const visiveis = sel => p.locator(sel).evaluateAll(els => els.filter(el => el.checkVisibility()).length);
            async function conferirTela(nome) {
                await p.evaluate(() => document.fonts.ready);
                const medidas = await p.evaluate(() => ({
                    largura: document.scrollingElement.scrollWidth - innerWidth,
                    altura: document.scrollingElement.scrollHeight - innerHeight,
                    fundo: Math.ceil(document.querySelector(".inicioCorpo").getBoundingClientRect().bottom) - innerHeight,
                    respiro: Math.round(document.querySelector(".inicioAtalhos").getBoundingClientRect().top
                        - document.querySelector(".inicioFaixa").getBoundingClientRect().bottom),
                }));
                assert.ok(medidas.largura <= 0, nome + ": rola na horizontal " + medidas.largura);
                if (!celular) {
                    assert.ok(medidas.altura <= 0, `${nome}: a ${width}x${height} o Início rola ${medidas.altura} px`);
                    assert.ok(medidas.fundo <= 0, `${nome}: a ${width}x${height} o fim do Início fica ${medidas.fundo} px abaixo da tela`);
                    // Felipe, 24/12: os cartões não colam na faixa azul, e o desktop não sobra vazio embaixo.
                    assert.ok(medidas.respiro >= 18, `${nome}: a ${width}x${height} os atalhos ficam a ${medidas.respiro} px da faixa`);
                    if (!["vazio", "falha"].includes(nome)) assert.ok(medidas.fundo >= -100, `${nome}: a ${width}x${height} sobram ${-medidas.fundo} px vazios embaixo`);
                }
                // Cada linha de um texto vira um retângulo próprio. Nada quebra, corta ou fica abaixo de 14 px.
                const textos = await p.locator("#odstudio .wrap").evaluateAll(raizes => raizes.flatMap(raiz =>
                    [...raiz.querySelectorAll("*")].filter(el => el.checkVisibility({ visibilityProperty: true }))
                        .flatMap(el => [...el.childNodes].filter(n => n.nodeType === 3 && n.textContent.trim()).map(n => {
                            const faixa = document.createRange();
                            faixa.selectNodeContents(n);
                            const topos = new Set([...faixa.getClientRects()].filter(r => r.width).map(r => Math.round(r.top)));
                            // Texto num elemento em linha corta na caixa de fora (o nome longo do atalho).
                            const caixa = getComputedStyle(el).display === "inline" ? el.parentElement : el;
                            // A mensagem de erro vem do servidor e pode ocupar mais de uma linha.
                            return { texto: n.textContent.trim().slice(0, 40), px: parseFloat(getComputedStyle(el).fontSize),
                                linhas: el.closest("[role=alert]") ? 1 : topos.size, corta: caixa.scrollWidth > caixa.clientWidth + 1 };
                        }))));
                assert.deepEqual(textos.filter(t => t.px < 14), [], nome + ": fonte mínima de 14 px");
                assert.deepEqual(textos.filter(t => t.linhas > 1), [], nome + ": nenhum texto quebra linha");
                assert.deepEqual(textos.filter(t => t.corta), [], nome + ": nenhum texto cortado");
                assert.deepEqual(await separadoresVisiveis(p, nome), []);
                // O selo e os logos ficam dentro do cartão, sem passar do respiro.
                const vazam = await p.locator(".inicioAtalho").evaluateAll(els => els.filter(el => el.checkVisibility()).flatMap(el => {
                    const caixa = el.getBoundingClientRect(), estilo = getComputedStyle(el);
                    const limite = caixa.right - parseFloat(estilo.borderRightWidth) - parseFloat(estilo.paddingRight) + .5;
                    return [...el.querySelectorAll(".inicioSelo > *, .inicioLogos")].filter(f => f.getBoundingClientRect().right > limite)
                        .map(f => el.dataset.atalho + " " + Math.round(f.getBoundingClientRect().right - limite) + " px");
                }));
                assert.deepEqual(vazam, [], nome + ": nada passa da borda do cartão");
            }
            // O que cada atalho mostra no lugar do ícone: os logos (título e filtro) ou o ícone.
            const midia = () => p.locator(".inicioAtalho").evaluateAll(els => els.filter(el => !el.hidden).map(el => {
                const imgs = [...el.querySelectorAll(".inicioLogos img")];
                const alvo = imgs[0] || el.querySelector(".inicioIcone");
                return { chave: el.dataset.atalho, logos: imgs.map(i => i.title), alt: imgs.map(i => i.alt),
                    carregou: imgs.every(i => i.complete && i.naturalWidth > 0), cinza: getComputedStyle(alvo).filter.includes("grayscale(1)"),
                    visiveis: imgs.filter(i => i.checkVisibility()).length, borda: getComputedStyle(el).borderColor,
                    anel: getComputedStyle(el).boxShadow.includes(" 0px 0px 3px"), dica: getComputedStyle(el.querySelector(".inicioDica")).color };
            }));
            async function conferirLogos(nome) {
                await p.waitForFunction(() => [...document.querySelectorAll(".inicioLogos img")].every(i => i.complete));
                const todos = await midia();
                assert.deepEqual(todos.filter(m => !m.carregou).map(m => m.chave), [], nome + ": todo logo carrega");
                assert.deepEqual(todos.filter(m => m.logos.some(t => FORNECEDOR.test(t))).map(m => m.chave), [], nome + ": nenhuma marca de fornecedor");
                assert.ok(todos.every(m => m.logos.length <= 3 && new Set(m.logos).size === m.logos.length), nome + ": até 3 logos sem repetir");
                assert.ok(todos.every(m => m.alt.every(a => a === "")), nome + ": logo com alt vazio");
                assert.deepEqual(todos.filter(m => !m.logos.length).map(m => m.chave), SEM_ORGAO.filter(c => todos.some(m => m.chave === c)),
                    nome + ": sem órgão, fica o ícone");
                const fontes = await p.locator(".inicioLogos img").evaluateAll(imgs => imgs.map(i => i.getAttribute("src")));
                assert.ok(fontes.every(f => !FORNECEDOR.test(f)), nome + ": nenhum arquivo de fornecedor");
                if (celular) assert.ok(todos.every(m => m.visiveis <= 1), nome + ": no celular, só o primeiro logo");
                return todos;
            }

            await abrir();
            assert.equal(await p.locator("body.dark").count(), Number(tema === "escuro"));
            assert.equal(await p.innerText(".inicioFaixa h1"), "Quem Você Quer Investigar?");
            assert.equal(await p.getAttribute("#target", "placeholder"), celular ? "Nome, CPF ou CNPJ" : "Nome, CPF, CNPJ, Placa ou Telefone");
            assert.equal(await p.locator("#studioActions > *").count(), 0, "O Novo Caso é um atalho, não um botão da barra");
            const nomes = await p.locator(".inicioAtalho b").evaluateAll(els => els.filter(el => el.checkVisibility()).map(el => el.innerText));
            const encaixe = await p.evaluate(() => {
                const botao = document.querySelector("#quick .odBotao.principal"), campo = botao.closest(".field");
                const b = botao.getBoundingClientRect(), c = campo.getBoundingClientRect(), raio = el => parseFloat(getComputedStyle(el).borderTopRightRadius);
                return { folgas: [b.top - c.top, c.right - b.right, c.bottom - b.bottom].map(Math.round), raio: raio(campo) - raio(botao), altura: b.height };
            });
            assert.deepEqual(encaixe.folgas, [4, 4, 4], "O botão tem a mesma folga nos três lados");
            assert.equal(encaixe.raio, 4, "O canto do botão acompanha o do campo");
            assert.ok(encaixe.altura >= 44, "O botão continua fácil de tocar");
            if (celular) {
                assert.deepEqual(nomes, ["Localizar", "Buscar Bens", "Ver Dívidas", "Ver Vínculos", "Processos", "Certidões", "Imóvel Rural", "Pesquisa",
                    "Matrícula", "KYC e KYB", "Acompanhar", "Novo Caso"]);
                assert.equal(await visiveis(".inicioSelo"), 0, "No celular os atalhos não têm selo");
                assert.deepEqual(await p.locator(".inicioVoltar a").evaluateAll(els => els.filter(el => el.checkVisibility()).map(el => el.innerText)),
                    ["Marina Teles Andrade", "Ver Casos"]);
                assert.equal(await p.locator(".inicioListas").isVisible(), false, "No celular, só os atalhos");
            } else {
                assert.deepEqual(nomes, ["Localizar", "Buscar Bens", "Ver Dívidas", "Ver Vínculos", "Processos", "Certidões",
                    "Ver Imóvel Rural", "Pesquisa Prévia", "Ver Matrícula", "KYC e KYB", "Acompanhar", "Novo Caso"]);
                const linhas = await p.locator(".inicioAtalho").evaluateAll(els => new Set(els.map(el => Math.round(el.getBoundingClientRect().top))).size);
                assert.equal(linhas, 2, "Doze atalhos em duas linhas");
                assert.match(await atalho("localizar").innerText(), /Na Cota/);
                assert.match(await atalho("bens").innerText(), /A Partir de R\$\s49,90/);
                assert.match(await atalho("processos").innerText(), /R\$\s14,90/);
                assert.match(await atalho("matricula").innerText(), /Ver Opções/);
                for (const chave of ["acompanhar", "novo"]) {
                    assert.match(await atalho(chave).innerText(), /Sem Custo para Abrir/);
                    assert.equal(await atalho(chave).locator(".seloConsumo").count(), 0);
                }
                assert.equal(await p.innerText(".inicioRotulo"), "Voltar a");
                assert.equal(await visiveis(".inicioPilula"), 3);
                assert.deepEqual(await p.locator("#recent .inicioEstado").evaluateAll(els => els.filter(el => el.checkVisibility()).map(el => el.innerText)),
                    ["Resultado Novo", "Em Andamento", "Concluído"].slice(0, baixa ? 2 : 3));
                assert.equal(await visiveis(".inicioMudou .inicioLinha"), baixa ? 2 : 3, "No notebook, duas linhas por lista");
                assert.equal(await p.innerText(".inicioMudou header a"), "Ver Acompanhamentos");
            }
            assert.equal(await p.locator(".inicioMudou .inicioLinha").first().getAttribute("href"), "/app/monitoramento?estudio=1#mudanca/a1");
            assert.match(await p.locator(".inicioMudou .inicioLinha").first().textContent(), /Marina Teles Andrade[\s\S]*Protesto Novo[\s\S]*Hoje/);
            // Sem partículas na faixa (Felipe, 24/12/2026): só o título, a barra e os atalhos, centrados.
            assert.equal(await p.locator(".inicioFaixa canvas, .inicioPalco").count(), 0, "A faixa não tem partículas");
            const centro = await p.evaluate(() => {
                const meio = el => { const r = el.getBoundingClientRect(); return r.left + r.width / 2; };
                const faixa = document.querySelector(".inicioFaixaCorpo"), cs = getComputedStyle(faixa);
                const conteudo = faixa.getBoundingClientRect().left + parseFloat(cs.paddingLeft) +
                    (faixa.clientWidth - parseFloat(cs.paddingLeft) - parseFloat(cs.paddingRight)) / 2;
                return { titulo: getComputedStyle(document.querySelector(".inicioFaixa h1")).textAlign,
                    form: Math.abs(meio(document.querySelector("#quick")) - conteudo) };
            });
            assert.equal(centro.titulo, "center", "Título centrado");
            assert.ok(centro.form <= 1, `Barra centrada na faixa (desvio ${centro.form} px)`);
            const dicas = () => p.locator(".inicioDica").allInnerTexts();
            if (!celular) assert.deepEqual((await dicas()).slice(0, 4), ["Endereços e Telefones", "Imóveis e Veículos", "Protestos e PGFN", "Sócios e Parentes"]);
            else assert.equal(await visiveis(".inicioDica"), 0, "No celular os atalhos não têm dica");
            if (!celular) {
                const blocos = await p.evaluate(() => ["#studioHeader", ".inicioFaixa", ".inicioCorpo", ".inicioAtalhos", ".inicioAtalho", ".inicioListas"]
                    .map(s => s + " " + Math.round(document.querySelector(s).getBoundingClientRect().height)).join(", "));
                console.log(`${width}x${height} ${tema}: ${blocos}`);
            }
            await conferirTela("inicio");
            const inicial = await conferirLogos("inicio");
            assert.deepEqual(inicial.filter(m => m.cinza).map(m => m.chave), [], "Sem digitar, todos os logos ficam na cor");
            if (!celular) {
                assert.deepEqual(inicial.find(m => m.chave === "processos").logos,
                    ["Conselho Nacional de Justiça (CNJ)", "Tribunal de Justiça do Estado de São Paulo (TJSP)", "Justiça do Trabalho"]);
                const faixa = await p.evaluate(() => document.querySelector(".inicioFaixa").clientHeight);
                if (baixa) assert.ok(faixa <= 168, "A faixa cabe em 168 px no notebook: " + faixa);
            }
            await foto("1-inicio");
            if (!inteiro) {
                await p.fill("#target", "123.456.789-09");
                await conferirTela("cpf");
                await foto("5-cpf");
                assert.deepEqual(erros, []);
                await p.close();
                console.log(width + "x" + height, tema, "OK");
                continue;
            }

            // CPF: acendem os dez atalhos que servem para pessoa, a Matrícula e a Checagem apagam.
            const botaoBusca = p.locator("#quick .odBotao.principal");
            const acesos = () => p.locator(".inicioAtalho.inicioAceso").evaluateAll(els => els.map(el => el.dataset.atalho));
            const apagados = () => p.locator(".inicioAtalho.inicioApagado").evaluateAll(els => els.map(el => el.dataset.atalho));
            await p.fill("#target", "123.456.789-09");
            assert.equal((await acesos()).length, 10);
            assert.deepEqual(await apagados(), ["matricula", "checagem"]);
            assert.equal(await p.innerText(".inicioChip"), "CPF Válido");
            assert.equal(await botaoBusca.innerText(), celular ? "Investigar" : "Investigar Pessoa");
            assert.equal(await p.locator(".inicioVoltar").isVisible(), false);
            // Acender é o logo ganhar cor: sem borda nem anel azul, e a dica sem azul.
            await p.waitForTimeout(50);
            const cpf = await midia();
            assert.deepEqual(cpf.filter(m => !m.cinza).map(m => m.chave).length, 10, "CPF: dez atalhos na cor");
            assert.deepEqual(cpf.filter(m => m.cinza).map(m => m.chave), ["matricula", "checagem"], "CPF: dois em cinza");
            const normal = inicial.find(m => m.chave === "bens"), aceso = cpf.find(m => m.chave === "bens");
            assert.equal(aceso.borda, normal.borda, "O atalho aceso fica com a borda normal");
            assert.equal(aceso.anel, false, "O atalho aceso não tem anel");
            const azul = await p.evaluate(() => getComputedStyle(document.querySelector("#odstudio .inicioBloco header a")).color);
            assert.notEqual(aceso.dica, azul, "A dica acesa não fica azul");
            if (!celular) {
                assert.equal(await p.innerText(".inicioConta"), "10 Atalhos Servem para Pessoa");
                assert.equal(await atalho("vinculos").locator(".inicioDica").innerText(), "Empresas e Parentes");
                assert.equal(await atalho("matricula").evaluate(el => getComputedStyle(el).opacity), "0.4");
            }
            await conferirTela("cpf");
            await foto("5-cpf");

            // CNPJ de um caso da conta: acende a Checagem e diz em que caso já está.
            await p.fill("#target", "11.222.333/0001-81");
            assert.ok((await acesos()).includes("checagem"), "CNPJ acende a Checagem");
            const cnpj = await midia();
            assert.equal(cnpj.find(m => m.chave === "checagem").cinza, false, "Os logos da Checagem ganham cor");
            assert.deepEqual(cnpj.filter(m => m.cinza).map(m => m.chave), ["rural", "matricula"]);
            assert.match(await p.innerText(".inicioChip"), /Horizonte Engenharia/);
            assert.equal(await botaoBusca.innerText(), celular ? "Investigar" : "Investigar Empresa");
            if (!celular) assert.match(await p.innerText(".inicioConta"), /^Já Está no Seu Caso Horizonte Engenharia/);
            await conferirTela("cnpj");
            await foto("6-cnpj");

            // Matrícula e nome também são reconhecidos; algo incompleto só pede para continuar.
            await p.fill("#target", "Matrícula 13851, Curitiba");
            assert.equal(await p.innerText(".inicioChip"), "Matrícula Reconhecida");
            assert.deepEqual(await acesos(), ["rural", "matricula", "acompanhar", "novo"]);
            await p.fill("#target", "Marina Prado");
            assert.equal(await p.innerText(".inicioChip"), "Busca por Nome");
            assert.equal(await botaoBusca.innerText(), celular ? "Investigar" : "Achar Esta Pessoa");
            await p.fill("#target", "5299");
            assert.equal(await p.innerText(".inicioChip"), "Continue Digitando");
            assert.deepEqual([await acesos(), await apagados()], [[], []]);

            // Limpar volta ao normal.
            await p.fill("#target", "");
            assert.deepEqual([await acesos(), await apagados()], [[], []]);
            assert.equal(await p.locator(".inicioLeitura").isVisible(), false);
            assert.equal(await p.locator(".inicioVoltar").isVisible(), true);
            assert.equal(await botaoBusca.innerText(), "Investigar");
            if (!celular) assert.equal((await dicas())[3], "Sócios e Parentes");
            assert.deepEqual((await midia()).filter(m => m.cinza).map(m => m.chave), [], "Limpo, todos os logos voltam à cor");
            await conferirTela("limpo");

            // Cada atalho abre o que já existe.
            for (const [chave, titulo] of familias) {
                await atalho(chave).press("Enter");
                await conferirGaveta(p, titulo, null, "largo");
                await escaparGaveta(p, atalho(chave));
            }
            await atalho("previa").click();
            await p.locator("dialog.gaveta[open] #uf").waitFor();
            await conferirGaveta(p, "Pesquisa Prévia");
            await escaparGaveta(p, atalho("previa"));
            await atalho("matricula").click();
            await conferirGaveta(p, "Matrícula de Imóvel", null, "largo");
            await p.keyboard.press("Escape");
            await p.locator("dialog[open]").waitFor({ state: "detached" });
            await atalho("novo").click();
            await conferirGaveta(p, "Novo Caso", null, "medio");
            await p.keyboard.press("Escape");
            await p.locator("dialog[open]").waitFor({ state: "detached" });
            assert.equal(await atalho("checagem").getAttribute("href"), "/app/relatorios/historico?estudio=1#checagem");
            assert.equal(await atalho("acompanhar").getAttribute("href"), "/app/monitoramento?estudio=1#acompanhar");
            await atalho("acompanhar").click();
            await p.waitForURL(u => u.pathname === "/app/monitoramento" && u.search === "?estudio=1" && u.hash === "#acompanhar");
            await abrir();
            await atalho("checagem").click();
            await p.waitForURL(u => u.pathname === "/app/relatorios/historico" && u.search === "?estudio=1" && u.hash === "#checagem");
            assert.deepEqual(navegacoes, ["/app/monitoramento?estudio=1", "/app/relatorios/historico?estudio=1"]);

            // Investigar abre a gaveta de Adicionar com o termo, como antes.
            await abrir();
            await p.fill("#target", "Marina");
            await p.click("#quick .odBotao.principal");
            assert.equal(await p.locator("dialog.gaveta[open] #findPerson").inputValue(), "Marina");
            await p.keyboard.press("Escape");
            // Vazia, a gaveta já devolveu o foco. Antes disso, limpar o campo disputa o foco com ela.
            await p.locator("dialog.gaveta:not(:empty)").waitFor({ state: "detached" });

            // Voltar a e Continuar abrem o caso. Com algo digitado, Voltar a dá lugar à leitura da busca.
            await p.fill("#target", "");
            await p.locator(".inicioPilula").first().click();
            await p.waitForURL(u => u.hash === "#caso/11");
            if (!celular) {
                await abrir();
                await p.locator("#recent .inicioLinha").nth(1).click();
                await p.waitForURL(u => u.hash === "#caso/12");
            }

            // Sem casos nem mudanças, a linha de Voltar a some e as listas convidam a começar.
            cenario = vazio;
            const relatoriosAntes = navegacoes.filter(n => n.startsWith("/app/relatorios")).length;
            await abrir();
            assert.equal(await p.locator(".inicioVoltar").isVisible(), false);
            assert.equal(await atalho("checagem").isVisible(), true);
            // A consulta fechada abre a gaveta que explica o que ela entrega; o WhatsApp fica lá dentro.
            await foto("5-fechadas");
            await atalho("matricula").click();
            const gaveta = p.locator("dialog.gaveta[open]");
            await gaveta.getByText("Abre com o Primeiro Depósito").waitFor();
            assert.equal(await gaveta.getByRole("link", { name: "Fazer um Depósito" }).getAttribute("href"), base + "#conta/saldo/depositar");
            await foto("6-matricula-deposito");
            await gaveta.getByRole("button", { name: "Fechar Painel" }).click();
            await gaveta.waitFor({ state: "hidden" });
            await atalho("checagem").click();
            const acesso = gaveta.getByRole("link", { name: "Pedir Acesso a KYC e KYB" });
            await acesso.waitFor();
            assert.match(await gaveta.innerText(), /Dívida Ativa da União/);
            assert.deepEqual(navegacoes.filter(n => n.startsWith("/app/relatorios")).length, relatoriosAntes);
            await foto("7-checagem-restrita");
            // Aberta de outro lugar, como a ficha do imóvel, a matrícula dá a mesma explicação.
            await p.evaluate(() => window.estudioAcervo.alvos.direta(0));
            await gaveta.getByText("Abre com o Primeiro Depósito").waitFor();
            await gaveta.getByRole("button", { name: "Fechar Painel" }).click();
            await gaveta.waitFor({ state: "hidden" });
            await atalho("checagem").click();
            await acesso.waitFor();
            assert.equal(await acesso.getAttribute("href"), whatsapp);
            assert.equal(await acesso.getAttribute("target"), "_blank");
            assert.equal(await acesso.getAttribute("rel"), "noopener");
            assert.ok((await acesso.boundingBox()).height >= 48);
            await gaveta.getByRole("button", { name: "Fechar Painel" }).click();
            await gaveta.waitFor({ state: "hidden" });
            const convite = p.locator(".inicioMudou .inicioLinha");
            assert.equal(await convite.count(), 1);
            assert.match(await convite.textContent(), /Nada Novo por Enquanto/);
            assert.equal(await convite.getAttribute("href"), "/app/monitoramento?estudio=1#acompanhar");
            if (celular) assert.equal(await visiveis(".inicioAtalho"), 12);
            else assert.match(await p.innerText("#recent"), /Nenhum Caso Ainda/);
            // Categoria com a fonte do selo restrita segue aberta: ela tem outras consultas.
            assert.match(await atalho("processos").locator("[data-selo]").textContent(), /Ver Opções/);
            assert.equal(await atalho("processos").evaluate(el => el.tagName), "BUTTON");
            await conferirTela("vazio");
            await foto("3-vazio");

            // A leitura falhou: o aviso fica no lugar das listas e Tentar de Novo refaz o Início.
            falhar = true;
            cenario = completo;
            await p.reload();
            const aviso = p.locator(".inicioListas").getByRole("alert").filter({ hasText: "Não foi possível abrir" });
            await aviso.waitFor();
            await conferirTela("falha");
            await foto("4-falha");
            await p.locator("[data-act=retry]").click();
            await p.locator("#recent .inicioLinha").first().waitFor({ state: "attached" });
            assert.equal(await p.locator(".inicioPilula").first().getAttribute("href"), "#caso/11");

            assert.deepEqual(erros, []);
            await p.close();
            console.log(width + "x" + height, tema, "OK");
        }
    }
    console.log("Capturas em " + pasta);
} finally {
    await browser.close();
}
