import assert from "node:assert/strict";
import { mkdirSync, readFileSync } from "node:fs";
import { chromium } from "./Admin/playwright.mjs";
import { larguras, temas } from "./cenarios.mjs";
import { componentes } from "./estudio-componentes.mjs";

const base = "/app/investigacao/estudio";
const html = componentes(readFileSync("resources/views/autenticado/investigacao/estudio.blade.php", "utf8")).replace(/{{.*?}}/g, "test");
const marca = nome => ({ nome });
const marcas = { cadastro_quod: marca("Quod"), investigativa_cpf: marca(null), cadastro: marca("Receita Federal") };
const Q = "cadastro_quod", L = "investigativa_cpf";
const fone = (id, rotulo, fontes, em) => ({ id, rotulo, tipo_informacao: "telefone", fontes, em });
const mail = (id, rotulo, fontes = [L]) => ({ id, rotulo, tipo_informacao: "email", fontes });
const casa = (id, logradouro, numero, bairro, cidade, fontes, em) => ({ id, rotulo: `${logradouro}, ${numero}, ${bairro}, ${cidade}/MS`, tipo_informacao: "localizacao",
    logradouro, numero, bairro, cidade, uf: "MS", cep: "79000012", fontes, em, previa: { token: id.padEnd(40, "0"), dados: null } });
const muitos = [
    fone("t1", "(67) 99555-0142", [Q, L], "12/11/2026"), fone("t2", "(67) 99555-0178", [Q, L], "03/08/2026"), fone("t3", "(67) 3555-0110", [Q], "20/05/2026"),
    fone("t4", "(67) 99555-0191", [L]), fone("t5", "(11) 98555-0163", [Q, L], "20/12/2026"), fone("t6", "(67) 98555-0127", [L]), fone("t7", "(67) 3555-0154", [L]),
    fone("t8", "(67) 99555-0136", [L]), fone("t9", "(67) 9955*-**88", [Q, L], "30/12/2026"), fone("t10", "(67) 98555-0119", [L]),
    casa("e1", "Rua das Acácias", "214", "Centro", "Campo Grande", [Q, L], "12/11/2026"), casa("e2", "Avenida do Ipê", "1180", "Jardim Modelo", "Campo Grande", [Q], "28/06/2026"),
    casa("e3", "Rua das Acácias", "390", "Centro", "CAMPO GRANDE", [Q], "15/01/2026"), casa("e4", "Rua do Cerrado", "57", "Jardim Modelo", "Campo Grande", [Q], "09/09/2025"),
    casa("e5", 'Rua <img src=x onerror="window.furo=1">', "12", "Centro", "Campo Grande", [L]), casa("e9", "Travessa Aurora", "9", "Centro", "Campo Grande", [L]),
    casa("e6", "Rua Horizonte", "845", "Vila Nova", "Dourados", [L]), casa("e7", "Rua Horizonte", "902", "Vila Nova", "Dourados", [L]),
    mail("m1", "marina.prado@exemplo.com"), mail("m2", "mprado@exemplo.com.br"), mail("m3", "contato.marina@exemplo.com"),
];
const consulta = (estado, indicador) => [{ chave: L, origem: "Busca de Localização", estado, indicador, detalhes_url: "/app/consulta/lote/5?fonte=" + L }];
const cenas = {
    muitos: [{ id: 31, nome: "Marina Prado", documento: "52998224725", tipo_pessoa: "PF" }, muitos, "10 Telefones, 8 Endereços, 3 E-mails"],
    poucos: [{ id: 32, nome: "Caio Prado", documento: "11144477735", tipo_pessoa: "PF" }, [muitos[0], muitos[10]], "1 Telefone, 1 Endereço"],
    um: [{ id: 33, nome: "Rita Lopes", documento: "12345678909", tipo_pessoa: "PF" }, [muitos[16]], "1 Endereço"],
    empresa: [{ id: 34, nome: "Prado Comércio", documento: "11222333000181", tipo_pessoa: "PJ" },
        [fone("t1", "(67) 3555-0170", ["cadastro"]), fone("t2", "(67) 99555-0181", ["cadastro"]), mail("m1", "contato@prado.exemplo.com", ["cadastro"]), casa("e1", "Avenida do Ipê", "1180", "Jardim Modelo", "Dourados", ["cadastro"])], "2 Telefones, 1 Endereço, 1 E-mail"],
    vazio: [{ id: 35, nome: "Ana Lemos", documento: "98765432100", tipo_pessoa: "PF" }, [], "Nenhum Contato Encontrado", consulta("Consultado", { estado: "nao_encontrado", label: "Nada Consta" })],
    falha: [{ id: 36, nome: "Davi Rocha", documento: "15350946056", tipo_pessoa: "PF" }, [], "Contatos Sem Resposta", consulta("Consulta indisponível")],
    nada: [{ id: 37, nome: "Gilda Moura", documento: "86288366757", tipo_pessoa: "PF" }, [], "Contatos Não Consultados"],
};
const outra = { id: 32, rotulo: "Caio Prado" };
// Na empresa, o telefone fixo, o e-mail e o endereço também são de outras: uma com ficha, outra só com o CNPJ.
const velocidade = { id: "pj_19131243000197", ficha: 41, rotulo: "VELOCIDADE - A LOJA DA OBRA LTDA", tipo_pessoa: "PJ", documento: "19131243000197" };
const semFicha = { id: "pj_27865757000102", rotulo: "Horizonte Materiais", tipo_pessoa: "PJ", documento: "27865757000102" };
const receita = { t1: { base_em: "2026-12", consultado_em: "01/01/2027" }, t2: { base_em: "2026-12" }, m1: { base_em: "2026-12" }, e1: { consultado_em: "01/01/2027" } };
const svg = '<svg xmlns="http://www.w3.org/2000/svg" width="640" height="320"><rect width="640" height="320" fill="#9db98a"/><path d="M0 200h640M420 0v320" stroke="#8b939c" stroke-width="40"/></svg>';
const catalogo = [[L, "Localização"], [Q, "Quod"]].map(([chave, nome]) => ({ chave, nome, grupo: "localizar", estado: "disponivel", valor: 3, preco_label: "R$ 3,00" }));
const pasta = process.env.FOTOS;
if (pasta) mkdirSync(pasta, { recursive: true });

// Distância entre o último item de cada fileira e a borda. Zero em todas é tela sem pedaço vazio.
const medir = () => {
    const vaos = (pai, filhos) => [...document.querySelectorAll(pai)].flatMap(el => {
        const fim = el.getBoundingClientRect().right, caixas = [...el.querySelectorAll(filhos)].map(x => x.getBoundingClientRect());
        return [...new Set(caixas.map(r => Math.round(r.top)))].map(y => Math.round(fim - Math.max(...caixas.filter(r => Math.round(r.top) === y).map(r => r.right))));
    });
    const tela = document.querySelector(".ctTela"), cartoes = [...tela.querySelectorAll(".ctCartao")].map(x => x.getBoundingClientRect());
    return { vao: Math.max(0, ...vaos(".ctLista", ":scope > li"), ...vaos(".ctPar", ":scope > section"), ...vaos(".ctFins", ":scope > button")),
        alturas: cartoes.length > 1 && cartoes[0].top === cartoes[1].top ? Math.abs(cartoes[0].height - cartoes[1].height) : 0,
        sobra: document.documentElement.scrollWidth - innerWidth,
        cortados: [...tela.querySelectorAll("button, a")].filter(x => x.scrollWidth > x.clientWidth + 1).map(x => x.textContent.trim()),
        baixos: [...tela.querySelectorAll("button, a")].filter(x => x.getBoundingClientRect().height < 43.5).map(x => x.textContent.trim()),
        letras: [...tela.querySelectorAll("*")].filter(x => x.childNodes.length && [...x.childNodes].some(n => n.nodeType === 3 && n.data.trim()) && parseFloat(getComputedStyle(x).fontSize) < 14).length };
};

// Contraste entre o texto e o fundo dos botões da gaveta. Azul com letra preta não passa.
const contraste = el => {
    const luz = cor => { const [r, g, b] = cor.match(/[\d.]+/g).map(v => (v /= 255) <= .03928 ? v / 12.92 : ((v + .055) / 1.055) ** 2.4); return .2126 * r + .7152 * g + .0722 * b; };
    const estilo = getComputedStyle(el), [a, b] = [luz(estilo.color), luz(estilo.backgroundColor)].sort((x, y) => y - x);
    return (a + .05) / (b + .05);
};
const browser = await chromium.launch();
try {
    for (const [width, height] of larguras([[1366, 900], [1024, 768], [390, 844], [320, 700]])) for (const tema of temas(["claro", "escuro"])) for (const [cena, [p, nos, titulo, historico = []]] of Object.entries(cenas)) {
        const onde = `${cena} ${width}px ${tema}`, celular = width <= 390;
        const page = await browser.newPage({ viewport: { width, height }, reducedMotion: "reduce", hasTouch: celular });
        page.setDefaultTimeout(10000);
        await page.clock.setFixedTime(new Date("2027-01-02T15:00:00Z"));
        const erros = [], gravados = [], previas = [];
        let tentativas = [], revisao = 0, falhar = false;
        page.on("pageerror", e => erros.push(e.message));
        await page.route("**/*", route => {
            const pedido = route.request(), { hostname, pathname, searchParams } = new URL(pedido.url()), json = obj => route.fulfill({ json: obj });
            if (hostname !== "localhost") return route.abort();
            if (pathname === base) return route.fulfill({ contentType: "text/html", body: html });
            if (/^\/(js|css|images|binary_files)\//.test(pathname)) return route.fulfill({ path: "public" + pathname });
            if (pathname === "/lugar.svg") return route.fulfill({ contentType: "image/svg+xml", body: svg });
            if (pathname.includes("/localizacao/")) {
                previas.push(pathname.split("/").pop().slice(0, 2) + (searchParams.has("fachada") ? " rua" : ""));
                if (cena === "empresa") return route.fulfill({ status: 503, json: {} });
                return json({ satelite: { preview: "/lugar.svg" }, ponto: {}, ...(searchParams.has("fachada") && { fachada: { preview: "/lugar.svg", capturada_em_rotulo: "03/2025" } }) });
            }
            if (/\/ficha\/\d+$/.test(pathname)) return json({ p, marcas, origens: [], casos: [], dados: { informados: [], historico, bens: [], leitura: { respostas: {}, menu: {}, passos: [], perguntas: {} } } });
            if (/\/perfil\/\d+$/.test(pathname)) {
                if (pedido.method() === "PUT") {
                    if (falhar) return route.fulfill({ status: 422, json: { errors: { nota: ["Não foi possível salvar."] } } });
                    const d = pedido.postDataJSON();
                    gravados.push(d);
                    if (d.desfazer) tentativas.shift();
                    else if (d.tentativa) tentativas = [{ contato: d.tentativa, antes: null, estado: d.marcas[d.tentativa], em: "2027-01-02T15:00:00Z" }, ...tentativas];
                    return json({ revisao: ++revisao, tentativas });
                }
                return json({ caso: null, estado: {}, revisao, pessoas: { alvo: p.id, caio: outra.id, ...(cena === "empresa" && { [velocidade.id]: velocidade.ficha }) }, marcas,
                    rede: { raiz: "alvo", nos: [{ ...p, id: "alvo", rotulo: p.nome, estado: "raiz" }, ...nos, ...(cena === "muitos" ? [{ id: "caio", rotulo: outra.rotulo, tipo_pessoa: "PF" }] : []), ...(cena === "empresa" ? [velocidade, semFicha] : [])],
                        arestas: [...nos.map(n => ({ de: "alvo", para: n.id, vinculo: "contato", fonte: n.fontes[0], fontes: n.fontes, visto_em: n.em, ...(cena === "empresa" && receita[n.id]) })),
                            ...(cena === "muitos" ? [{ de: "caio", para: "t5", vinculo: "contato", fonte: L }] : []),
                            ...(cena === "empresa" ? [["t1", velocidade], ["m1", velocidade], ["m1", semFicha], ["e1", semFicha]].map(([para, de]) => ({ de: de.id, para, vinculo: "contato", fonte: "cadastro" })) : [])] } });
            }
            if (pathname.startsWith(base + "/catalogo/")) return json(catalogo);
            return json({});
        });
        await page.addInitScript(([t]) => { localStorage.setItem("theme", t); Object.defineProperty(navigator, "clipboard", { value: { writeText: async v => { window.copiado = v; } } }); }, [tema === "escuro" ? "dark" : "light"]);
        await page.goto(`http://localhost${base}#perfil/${p.id}`);
        await page.evaluate(t => document.documentElement.classList.toggle("dark", t === "escuro"), tema);
        const secao = page.locator('.pfSection[data-categoria="localizar"]'), tela = secao.locator(".ctTela"), painel = page.locator("dialog.gaveta[open]"), barra = page.locator(".ctPergunta");
        const foto = nome => pasta && page.screenshot({ path: `${pasta}/${cena}-${nome}-${width}-${tema}.png`, fullPage: !/gaveta|barra/.test(nome) });
        await page.locator('.pfMenu [data-pf-ir="localizar"]').click();
        assert.equal(await secao.locator(".pfResposta").textContent().then(t => t.replaceAll("\u00a0", " ")), titulo, onde);
        const conferir = async nome => {
            assert.deepEqual(await page.evaluate(medir), { vao: 0, alturas: 0, sobra: 0, cortados: [], baixos: [], letras: 0 }, `${onde}: ${nome}`);
        };
        const fechar = async () => { await painel.getByRole("button", { name: "Fechar Painel" }).click(); await painel.waitFor({ state: "hidden" }); };
        if (!nos.length) {
            assert.equal(await tela.count(), 0, onde);
            await foto("tela");
        } else {
            await tela.waitFor();
            if (cena === "empresa") await tela.locator(".ctMapa").waitFor({ state: "detached" });
            else await tela.locator(".ctMapa img").waitFor();
            await conferir("começo");
            await foto("tela");
            for (const w of width === 1366 ? [1440, 768] : []) { await page.setViewportSize({ width: w, height }); await conferir(w + "px"); }
            await page.setViewportSize({ width, height });
        }
        const falar = tela.locator('[data-ct-objetivo="falar"]'), valor = () => falar.locator("strong").innerText();
        if (cena === "poucos") assert.match(await falar.innerText(), /Visto há 1 mês, em 12\/11\/2026\s+Aparece em 2 fontes\s+É celular, pode ter WhatsApp/, onde);
        if (cena === "um") {
            assert.equal(await falar.count(), 0, onde);
            assert.match(await tela.innerText(), /Contatos e Parentes/, `${onde}: sem data, fica só a fonte`);
        }
        if (cena === "empresa") assert.equal(await tela.locator(".ctLinha > .ctSinal").count(), 2, `${onde}: no grupo misto o ícone fica na linha`);
        if (cena === "empresa") assert.equal(await valor(), "(67) 99555-0181", `${onde}: celular antes do fixo`);
        if (cena === "muitos") {
            // O melhor é o usado só por esta pessoa. Número mascarado e compartilhado não passam na frente.
            assert.equal(await valor(), "(67) 99555-0142", onde);
            assert.deepEqual(previas, ["e1"], `${onde}: só a vista do alto do melhor endereço`);
            assert.equal(await page.evaluate(() => window.furo), undefined, onde);
            assert.equal(await falar.locator(".ctAzul").innerText(), celular ? "Ligar" : "WhatsApp", onde);
            assert.equal(await falar.locator('[data-fp-tipo="WhatsApp"]').getAttribute("href"), "https://wa.me/5567995550142", onde);
            assert.ok(!/[a-z]_[a-z]/.test(await tela.innerText()), `${onde}: a chave da fonte não aparece`);
            assert.equal(await tela.locator(".ctGrupo > header > .ctSinal").count(), 4, `${onde}: cada grupo tem o próprio ícone`);
            assert.ok(await tela.getByRole("heading", { name: "Campo Grande/MS 5" }).isVisible(), `${onde}: junta a cidade escrita de dois jeitos`);
            const responder = async resposta => {
                await falar.locator(".ctAzul").evaluate(a => { a.addEventListener("click", e => e.preventDefault(), { once: true }); a.click(); });
                await barra.getByRole("button", { name: resposta, exact: true }).click();
            };
            // Falha ao salvar: nada muda e a pergunta continua.
            falhar = true;
            await responder(celular ? "Não Atendeu" : "Não Respondeu");
            await page.getByText("Não foi possível salvar.").waitFor();
            assert.equal(await valor(), "(67) 99555-0142", onde);
            await foto("barra");
            falhar = false;
            await barra.getByRole("button", { name: celular ? "Não Atendeu" : "Não Respondeu", exact: true }).click();
            await falar.getByText("(67) 99555-0178").waitFor();
            assert.equal(gravados.at(-1).marcas.t1, "sem_resposta", onde);
            assert.match(await falar.innerText(), /1 de 13 tentados?/, onde);
            await responder("Número Errado");
            await falar.getByText("(67) 3555-0110").waitFor();
            await conferir("com progresso");
            await tela.getByRole("button", { name: "Ver Descartados 1" }).click();
            await tela.getByRole("heading", { name: "Descartados 1" }).waitFor();
            await conferir("descartados");
            // Telefone fixo: no computador copia, no celular liga.
            if (celular) await responder("Atendeu");
            else {
                await falar.getByRole("button", { name: /^Copiar/ }).click();
                assert.equal(await page.evaluate(() => window.copiado), "(67) 3555-0110", onde);
                await barra.getByRole("button", { name: "Atendeu", exact: true }).click();
            }
            await falar.getByText("Contato Confirmado").waitFor();
            assert.match(await falar.innerText(), /Confirmado hoje/, onde);
            await conferir("confirmado");
            await foto("confirmado");
            await page.locator("#toast").getByRole("button", { name: "Desfazer" }).click();
            await falar.getByText("Para Falar").waitFor();
            // Ver Todos guarda filtro e volta para a mesma lista.
            await tela.getByRole("button", { name: "Ver Todos os 10" }).click();
            await painel.getByRole("button", { name: "Não Tentados 8" }).click();
            assert.ok(await painel.locator('[data-ct-filtro="novo"]').evaluate(contraste) >= 4.5, `${onde}: filtro ativo legível`);
            await foto("gaveta-todos");
            await painel.locator(".ctAbre", { hasText: "(11) 98555-0163" }).click();
            await painel.getByRole("heading", { name: "Mesmo Telefone de Outra Pessoa" }).waitFor();
            assert.match(await painel.innerText(), /Confirme com quem fala ao ligar\.\s+Caio Prado\s+Abrir Ficha[\s\S]*Quod\s+Visto em 20\/12\/2026\s+Contatos e Parentes\s/, onde);
            assert.doesNotMatch(await painel.innerText(), /não inform|só em uma fonte|Vale Tentar/i, `${onde}: o que falta não vira aviso`);
            assert.ok(await painel.locator("h2").evaluate(h => h.getBoundingClientRect().height < 40), `${onde}: o número fica em uma linha`);
            await foto("gaveta-telefone");
            await painel.getByRole("button", { name: "Voltar" }).click();
            assert.equal(await painel.locator('[data-ct-filtro="novo"]').getAttribute("aria-pressed"), "true", onde);
            await painel.locator("input").fill("88");
            await painel.locator(".ctAbre", { hasText: "9955*-**88" }).click();
            await painel.getByText("O número está incompleto").waitFor();
            assert.equal(await painel.locator("[data-fp-falar], [data-ct-copiar]").count(), 0, `${onde}: mascarado não liga nem copia`);
            await fechar();
            // Endereço: alto na abertura, rua só no toque, e as setas andam na ordem da tela.
            await tela.locator(".ctMapa").click();
            await painel.locator("figure img").waitFor();
            assert.ok(!previas.some(x => x.endsWith("rua")), onde);
            await painel.getByRole("button", { name: "Da Rua" }).click();
            await painel.getByText("Foto de 03/2025").waitFor();
            await foto("gaveta-endereco");
            await painel.getByRole("button", { name: "Próximo" }).click();
            await painel.getByRole("heading", { name: "Avenida do Ipê, 1180" }).waitFor();
            assert.ok(await painel.evaluate(el => el.scrollWidth <= el.clientWidth), onde);
            await painel.getByRole("button", { name: "Registrar Como Foi" }).click();
            await barra.getByText("Como Foi a Visita?").waitFor();
            // Sair da ficha leva a pergunta junto.
            await page.evaluate(() => { location.hash = "#perfil/32"; });
            await barra.waitFor({ state: "detached" });
        }
        if (cena === "empresa") {
            assert.match(await falar.innerText(), /Receita Federal\. Base de 12\/2026/, onde);
            assert.match(await tela.locator('[data-ct-objetivo="encontrar"]').innerText(), /Consultado em 01\/01\/2027\s+Mesmo Endereço de Outra Empresa\s+Horizonte Materiais/, onde);
            assert.doesNotMatch(await tela.innerText(), /não inform|só em uma fonte/i, onde);
            assert.ok(await tela.locator(".ctDono").evaluateAll(els => Math.max(...els.map(el => el.getBoundingClientRect().height))) < (width > 320 ? 100 : 130), `${onde}: o nome da outra empresa cabe no aviso`);
            // Sem ficha na conta: os detalhes oferecem adicionar.
            await tela.locator('[data-ct-objetivo="encontrar"] .ctDono').click();
            await painel.getByText("Pode ser sede, sala ou contador em comum.").waitFor();
            await painel.getByRole("button", { name: "Adicionar Como Alvo, Horizonte Materiais" }).waitFor();
            await foto("gaveta-endereco");
            await fechar();
            // Duas empresas no mesmo e-mail: a linha avisa quantas e a gaveta lista as duas.
            await tela.getByRole("button", { name: /^Mesmo E-mail de 2 Empresas/ }).click();
            assert.equal(await painel.locator(".ctDonos li").count(), 2, onde);
            assert.ok(await painel.evaluate(el => el.scrollWidth <= el.clientWidth), onde);
            await foto("gaveta-email");
            await fechar();
            await tela.locator(".ctAbre", { hasText: "(67) 3555-0170" }).click();
            assert.match(await painel.innerText(), /Telefone Fixo[\s\S]*Mesmo Telefone de Outra Empresa[\s\S]*VELOCIDADE - A LOJA DA OBRA LTDA\s+Abrir Ficha[\s\S]*De Onde Veio\s+Receita Federal\s+Base de 12\/2026/, onde);
            await foto("gaveta-telefone");
            await fechar();
            // Na tela, um toque leva à outra ficha.
            await tela.getByRole("button", { name: /^Mesmo Telefone de Outra Empresa, VELOCIDADE.*Abrir Ficha$/ }).click();
            await page.waitForFunction(() => location.hash.startsWith("#perfil/41"));
        }
        assert.deepEqual(erros, [], onde);
        await page.close();
        console.log("Contatos", onde, "OK");
    }
} finally {
    await browser.close();
}
