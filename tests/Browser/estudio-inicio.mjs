import assert from "node:assert/strict";
import { readFileSync } from "node:fs";
import { chromium } from "./Admin/playwright.mjs";
import { componentes, conferirGaveta, escaparGaveta, separadoresVisiveis } from "./estudio-componentes.mjs";
import { caminhoPublico, evidencias } from "../Frontend/support/caminhos.mjs";

// O Início: a faixa da busca, os doze atalhos e o que retomar. A 1440x900 tudo cabe sem rolar.
// Enquanto se digita, a busca reconhece o tipo, acende os atalhos que servem e apaga os outros.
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
const vazio = { casos: [], voltar: [], mudancas: [], atalhos: { ...completo.atalhos, checagem: null } };
const familias = [["localizar", "Onde Encontrar"], ["bens", "Bens"], ["dividas", "Dívidas e Protestos"],
    ["vinculos", "Vínculos"], ["processos", "Processos"], ["certidoes", "Certidões"], ["rural", "Imóvel Rural"]];

const browser = await chromium.launch({ executablePath: process.env.CHROMIUM_PATH || "/usr/bin/chromium" });
try {
    for (const width of [1440, 390]) {
        for (const tema of ["claro", "escuro"]) {
            const celular = width === 390, height = celular ? 844 : 900;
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
                const resumo = pathname.match(/\/resumo\/(\d+)(\/ligacoes)?$/);
                if (resumo?.[2]) return json({ rede: { raiz: "raiz", nos: [], arestas: [] }, pistas: [], pessoas: {}, fichas: [] });
                if (resumo) return json({ id: Number(resumo[1]), nome: "Caso", layout: {}, revisao: 0, fichas: [] });
                if (pathname === base + "/lista") return json({ pessoas: [
                    { id: 1, nome: "Marina Teles Andrade", documento: "52998224725", papel: "Alvo", fonte: "Busca direta", casos: 1 },
                ], paginas: 1 });
                if (pathname === base + "/consultas" && searchParams.get("modo") === "atalhos")
                    return json({ minimo: 10, itens: [{ chave: "registradores_matricula", disponivel: true, valor: 25, nome: "Matrícula" }] });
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
            const foto = nome => p.screenshot({ path: `${pasta}/${width}-${tema}-${nome}.png` });
            const atalho = chave => p.locator(`.inicioAtalho[data-atalho="${chave}"]`);
            const visiveis = sel => p.locator(sel).evaluateAll(els => els.filter(el => el.checkVisibility()).length);
            async function conferirTela(nome) {
                await p.evaluate(() => document.fonts.ready);
                const medidas = await p.evaluate(() => ({
                    largura: document.documentElement.scrollWidth - innerWidth,
                    altura: document.documentElement.scrollHeight - innerHeight,
                }));
                assert.ok(medidas.largura <= 0, nome + ": rola na horizontal " + medidas.largura);
                if (!celular) assert.ok(medidas.altura <= 0, nome + ": a 1440x900 o Início rola " + medidas.altura + " px");
                // Cada linha de um texto vira um retângulo próprio. Nada quebra, corta ou fica abaixo de 14 px.
                const textos = await p.locator("#odstudio .wrap").evaluateAll(raizes => raizes.flatMap(raiz =>
                    [...raiz.querySelectorAll("*")].filter(el => el.checkVisibility({ visibilityProperty: true }))
                        .flatMap(el => [...el.childNodes].filter(n => n.nodeType === 3 && n.textContent.trim()).map(n => {
                            const faixa = document.createRange();
                            faixa.selectNodeContents(n);
                            const topos = new Set([...faixa.getClientRects()].filter(r => r.width).map(r => Math.round(r.top)));
                            // A mensagem de erro vem do servidor e pode ocupar mais de uma linha.
                            return { texto: n.textContent.trim().slice(0, 40), px: parseFloat(getComputedStyle(el).fontSize),
                                linhas: el.closest("[role=alert]") ? 1 : topos.size, corta: el.scrollWidth > el.clientWidth + 1 };
                        }))));
                assert.deepEqual(textos.filter(t => t.px < 14), [], nome + ": fonte mínima de 14 px");
                assert.deepEqual(textos.filter(t => t.linhas > 1), [], nome + ": nenhum texto quebra linha");
                assert.deepEqual(textos.filter(t => t.corta), [], nome + ": nenhum texto cortado");
                assert.deepEqual(await separadoresVisiveis(p, nome), []);
            }

            await abrir();
            assert.equal(await p.locator("body.dark").count(), Number(tema === "escuro"));
            assert.equal(await p.innerText(".inicioFaixa h1"), "Quem Você Quer Investigar?");
            assert.equal(await p.getAttribute("#target", "placeholder"), celular ? "Nome, CPF ou CNPJ" : "Nome, CPF, CNPJ, Placa ou Telefone");
            assert.equal(await p.locator("#studioActions > *").count(), 0, "O Novo Caso é um atalho, não um botão da barra");
            const nomes = await p.locator(".inicioAtalho b").evaluateAll(els => els.filter(el => el.checkVisibility()).map(el => el.innerText));
            if (celular) {
                assert.deepEqual(nomes, ["Localizar", "Buscar Bens", "Ver Dívidas", "Ver Vínculos", "Processos", "Certidões", "Imóvel Rural", "Pesquisa"]);
                assert.equal(await visiveis(".inicioSelo"), 0, "No celular os atalhos não têm selo");
                assert.equal(await p.innerText("[data-mais]"), "Ver Mais 4 Atalhos");
                assert.deepEqual(await p.locator(".inicioVoltar a").evaluateAll(els => els.filter(el => el.checkVisibility()).map(el => el.innerText)),
                    ["Marina Teles Andrade", "Ver Casos"]);
                assert.equal(await p.locator(".inicioContinuar").isVisible(), false);
                assert.equal(await visiveis(".inicioMudou .inicioLinha"), 2);
                assert.equal(await p.innerText(".inicioMudou header a"), "Ver Tudo");
            } else {
                assert.deepEqual(nomes, ["Localizar", "Buscar Bens", "Ver Dívidas", "Ver Vínculos", "Processos", "Certidões",
                    "Ver Imóvel Rural", "Pesquisa Prévia", "Ver Matrícula", "Checagem de Empresa", "Acompanhar", "Novo Caso"]);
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
                assert.deepEqual(await p.locator("#recent .inicioEstado").allInnerTexts(), ["Resultado Novo", "Em Andamento", "Concluído"]);
                assert.equal(await visiveis(".inicioMudou .inicioLinha"), 3);
                assert.equal(await p.innerText(".inicioMudou header a"), "Ver Acompanhamentos");
            }
            assert.equal(await p.locator(".inicioMudou .inicioLinha").first().getAttribute("href"), "/app/monitoramento?estudio=1#mudanca/a1");
            assert.match(await p.locator(".inicioMudou .inicioLinha").first().innerText(), /Marina Teles Andrade[\s\S]*Protesto Novo[\s\S]*Hoje/);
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
            await conferirTela("inicio");
            await foto("1-inicio");

            // CPF: acendem os dez atalhos que servem para pessoa, a Matrícula e a Checagem apagam.
            const botaoBusca = p.locator("#quick .primary");
            const acesos = () => p.locator(".inicioAtalho.inicioAceso").evaluateAll(els => els.map(el => el.dataset.atalho));
            const apagados = () => p.locator(".inicioAtalho.inicioApagado").evaluateAll(els => els.map(el => el.dataset.atalho));
            await p.fill("#target", "123.456.789-09");
            assert.equal((await acesos()).length, 10);
            assert.deepEqual(await apagados(), ["matricula", "checagem"]);
            assert.equal(await p.innerText(".inicioChip"), "CPF Válido");
            assert.equal(await botaoBusca.innerText(), celular ? "Investigar" : "Investigar Pessoa");
            assert.equal(await p.locator(".inicioVoltar").isVisible(), false);
            if (!celular) {
                assert.equal(await p.innerText(".inicioConta"), "10 Atalhos Servem para Pessoa");
                assert.equal(await atalho("vinculos").locator(".inicioDica").innerText(), "Empresas e Parentes");
                assert.equal(await atalho("matricula").evaluate(el => getComputedStyle(el).opacity), "0.32");
            }
            await conferirTela("cpf");
            await foto("5-cpf");

            // CNPJ de um caso da conta: acende a Checagem e diz em que caso já está.
            await p.fill("#target", "11.222.333/0001-81");
            assert.ok((await acesos()).includes("checagem"), "CNPJ acende a Checagem");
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
            await conferirTela("limpo");

            // Ver Mais abre os outros quatro no mesmo lugar.
            if (celular) {
                await p.click("[data-mais]");
                assert.equal(await p.locator("[data-mais]").isVisible(), false);
                assert.equal(await visiveis(".inicioAtalho"), 12);
                await conferirTela("mais-atalhos");
                await foto("2-mais-atalhos");
            }

            // Cada atalho abre o que já existe.
            for (const [chave, titulo] of familias) {
                await atalho(chave).click();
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
            if (celular) await p.click("[data-mais]");
            await atalho("checagem").click();
            await p.waitForURL(u => u.pathname === "/app/relatorios/historico" && u.search === "?estudio=1" && u.hash === "#checagem");
            assert.deepEqual(navegacoes, ["/app/monitoramento?estudio=1", "/app/relatorios/historico?estudio=1"]);

            // Investigar abre a gaveta de Adicionar com o termo, como antes.
            await abrir();
            await p.fill("#target", "Marina");
            await p.click("#quick .primary");
            assert.equal(await p.locator("dialog.gaveta[open] #findPerson").inputValue(), "Marina");
            await p.keyboard.press("Escape");
            await p.locator("dialog[open]").waitFor({ state: "detached" });

            // Voltar a e Continuar abrem o caso. Com algo digitado, Voltar a dá lugar à leitura da busca.
            await p.fill("#target", "");
            await p.locator(".inicioPilula").first().click();
            await p.waitForURL(u => u.hash === "#resumo/11");
            if (!celular) {
                await abrir();
                await p.locator("#recent .inicioLinha").nth(1).click();
                await p.waitForURL(u => u.hash === "#resumo/12");
            }

            // Sem casos nem mudanças, a linha de Voltar a some e as listas convidam a começar.
            cenario = vazio;
            await abrir();
            assert.equal(await p.locator(".inicioVoltar").isVisible(), false);
            assert.equal(await atalho("checagem").isVisible(), false, "Sem a Checagem liberada, o atalho some");
            const convite = p.locator(".inicioMudou .inicioLinha");
            assert.equal(await convite.count(), 1);
            assert.match(await convite.innerText(), /Nada Novo por Enquanto/);
            assert.equal(await convite.getAttribute("href"), "/app/monitoramento?estudio=1#acompanhar");
            if (celular) assert.equal(await p.innerText("[data-mais]"), "Ver Mais 3 Atalhos");
            else assert.match(await p.innerText("#recent"), /Nenhum Caso Ainda/);
            await conferirTela("vazio");
            await foto("3-vazio");

            // A leitura falhou: o aviso fica no lugar das listas e Tentar Novamente refaz o Início.
            falhar = true;
            cenario = completo;
            await p.reload();
            const aviso = p.locator(".inicioListas").getByRole("alert").filter({ hasText: "Não foi possível abrir" });
            await aviso.waitFor();
            await conferirTela("falha");
            await foto("4-falha");
            await p.locator("[data-act=retry]").click();
            await p.locator("#recent .inicioLinha").first().waitFor({ state: "attached" });
            assert.equal(await p.locator(".inicioPilula").first().getAttribute("href"), "#resumo/11");

            assert.deepEqual(erros, []);
            await p.close();
            console.log(width + "x" + height, tema, "OK");
        }
    }
    console.log("Capturas em " + pasta);
} finally {
    await browser.close();
}
