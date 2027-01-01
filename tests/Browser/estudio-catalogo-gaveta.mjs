import { larguras, temas } from "./cenarios.mjs";
import assert from "node:assert/strict";
import { readFileSync } from "node:fs";
import { chromium } from "./Admin/playwright.mjs";
import { componentes } from "./estudio-componentes.mjs";
import { caminhoPublico, evidencias } from "../Frontend/support/caminhos.mjs";

// O pedido do Catálogo se resolve inteiro na gaveta: ficha que a consulta não aceita, lista de cidades,
// recusa do servidor e Busca Nacional junto com outras. Nada abre /app/consultas (30/12/2026).
const base = "/app/investigacao/estudio", motor = "/app/consulta/nova/fontes/", nacional = "busca_processual_nacional";
const html = componentes(readFileSync("resources/views/autenticado/investigacao/estudio.blade.php", "utf8"))
    .replace(/data-prefeituras='?"?{{[\s\S]*?}}"?'?/, `data-prefeituras='[{"valor":"sp_sao_paulo","label":"São Paulo/SP"}]'`)
    .replace(/{{.*?}}/g, "test").replace('data-saldo="test"', 'data-saldo="150"');
const fonte = (chave, nome, tipos, requisitos = []) => ({ chave, nome, tipos, requisitos, pf: [], grupo: "Certidões", marca: { nome },
    valor: 2, preco: "R$ 2,00", estado: "disponivel", disponivel: true });
const itens = [fonte("cndt", "Certidão Trabalhista", ["PF", "PJ"]), fonte("participacao_societaria", "Quadro Societário", ["PJ"]),
    fonte("situacao_fiscal_imovel", "Situação Fiscal do Imóvel", ["PF", "PJ"], ["imovel_prefeitura", "inscricao_imobiliaria"]),
    fonte(nacional, "Busca Nacional", ["PF", "PJ"]),
    { ...fonte("titular_telefone", "Titular do Telefone", ["PF"]), valor: null, preco: "Restrita",
        estado: "restrita", disponivel: false, pedir_acesso_url: "https://wa.me/5500012345678?text=Teste" }];
const titulos = { cndt: "Certidão Trabalhista", participacao_societaria: "Empresas e Sócios", situacao_fiscal_imovel: "Situação Fiscal do Imóvel", [nacional]: "Busca Nacional" };
const pessoas = [["Marina Teles", "52998224725"], ["Horizonte Engenharia", "11222333000181"]]
    .map(([nome, documento], i) => ({ id: i + 1, nome, documento, historico: [] }));
const alvo = p => ({ tipo: "participante", id: p.id * 10, pessoa_id: p.id, nome: p.nome, documento: p.documento,
    tipo_pessoa: p.documento.length === 11 ? "PF" : "PJ" });
const pasta = evidencias("estudio-catalogo-gaveta");

const browser = await chromium.launch({ executablePath: process.env.CHROMIUM_PATH });
try {
    for (const [width, tema] of larguras([[1366], [390]]).flatMap(([w]) => temas(["light", "dark"]).map(t => [w, t]))) {
        const p = await browser.newPage({ viewport: { width, height: 900 }, hasTouch: width === 390, reducedMotion: "reduce" });
        p.setDefaultTimeout(15000);
        const erros = [], pedidos = [];
        let recusa = null, abertos = 0;
        p.on("pageerror", e => erros.push(e.stack || e.message));
        await p.addInitScript(t => localStorage.setItem("od-estudio-tema", t), tema);
        await p.route("**/*", route => {
            const { pathname } = new URL(route.request().url()), corpo = () => route.request().postDataJSON();
            const json = json => route.fulfill({ json });
            if (/^\/(js|css|images|binary_files)\//.test(pathname)) return route.fulfill({ path: caminhoPublico(pathname) });
            if (pathname === base) return route.fulfill({ contentType: "text/html", body: html });
            if (pathname === base + "/consultas") return json({ itens, minimo: 10 });
            if (pathname === base + "/consultas/fichas") return json({ pessoas, paginas: 1 });
            if (pathname === base + "/consultas/historico") return json({ itens: [], pedidos: [], paginas: 1, contagens: {} });
            if (pathname === base + "/consultas/alvos") return json({ nao_encontrados: [], invalidos: [],
                encontrados: corpo().pessoas.map(x => alvo(pessoas.find(y => y.documento === x.documento || y.id === x.id))) });
            if (pathname === motor + "calcular-custo") {
                const { fontes, dados_pf } = corpo();
                const resumo = fontes.filter(k => k !== nacional).map(chave => {
                    const aceita = dados_pf.filter(a => itens.find(x => x.chave === chave).tipos.includes(a.tipo_pessoa));
                    return { chave, total: dados_pf.length, aplicaveis: recusa?.chave === chave ? recusa.aplicaveis : aceita.length,
                        detalhes: recusa?.chave === chave ? [recusa.detalhe] : aceita.length < dados_pf.length ? ["Quadro Societário não aceita CPF."] : [] };
                });
                const total = resumo.reduce((n, x) => n + x.aplicaveis * 2, fontes.includes(nacional) ? dados_pf.length * 2 : 0);
                return json({ success: true, custo_total_reais: total, saldo_disponivel_reais: 150, saldo_suficiente: true,
                    fontes_resumo: resumo, alvos_sem_fonte: 0, franquia_por_eixo: {}, franquia_por_fonte: [] });
            }
            if (pathname === motor + "executar") {
                pedidos.push(corpo());
                return json({ success: true, consulta_lote_id: 71, busca_nacional_lote_ids: [72, 73], redirect_url: "/app/consulta/lote/71" });
            }
            if (/^\/app\/(consultas|consulta\/)/.test(pathname)) erros.push("Tela antiga: " + pathname);
            return json({});
        });
        const gaveta = p.locator("dialog.gaveta[open]"), botao = gaveta.locator("#sendOrder");
        const foto = async nome => {
            assert.equal(await gaveta.evaluate(el => el.scrollWidth > el.clientWidth), false, nome + " vaza para o lado");
            await p.screenshot({ path: `${pasta}/${width}-${tema}-${nome}.png` });
        };
        async function pedir(...chaves) {
            // Endereço novo a cada pedido: só mudar o # não recarrega a página.
            await p.goto(`http://localhost${base}?pedido=${++abertos}#consultas`);
            for (const chave of chaves) await p.locator('#list [data-a^="s:"]', { hasText: titulos[chave] }).click();
            if (width === 390) await p.click("#target .mobile");
            const lista = width === 390 ? "#matches" : "#people";
            for (const { nome } of pessoas) await p.locator(lista + " .person", { hasText: nome }).click();
            if (width === 390) await p.click("#apply");
            await p.locator('[data-a="review"]:visible').first().click();
            await gaveta.locator("#direct").waitFor();
        }
        async function justificar() {
            await gaveta.getByRole("button", { name: "Continuar" }).click();
            await gaveta.locator("[data-motivo]").first().click();
        }

        await p.goto(`http://localhost${base}#consultas`);
        const restrita = p.locator("#list .odLinhaRestrita", { hasText: "Titular do Telefone" });
        const acesso = restrita.getByRole("link", { name: "Pedir Acesso a Titular do Telefone" });
        await acesso.waitFor();
        assert.equal(await restrita.locator("button, input").count(), 0);
        assert.match(await restrita.innerText(), /Restrita/);
        assert.doesNotMatch(await restrita.innerText(), /R\$/);
        assert.equal(await acesso.getAttribute("href"), "https://wa.me/5500012345678?text=Teste");
        assert.equal(await acesso.getAttribute("rel"), "noopener");
        assert.equal(await acesso.getAttribute("target"), "_blank");
        // O botão tem o tamanho do preço. A área de toque passa dele.
        assert.ok(await acesso.evaluate(el => el.offsetHeight <= 36 && el.offsetHeight - 2 * parseFloat(getComputedStyle(el, "::after").top) >= 46));
        const linha = await restrita.boundingBox();
        const vizinha = await p.locator("#list button.service", { hasText: "Certidão Trabalhista" }).boundingBox();
        assert.equal(linha.width, vizinha.width);
        assert.ok(Math.abs(linha.height - vizinha.height) <= 12, "linha restrita tem altura compatível com a vizinha");
        await p.screenshot({ path: `${pasta}/${width}-${tema}-restrita.png` });

        // Consulta só de CNPJ com um CPF no pedido: diz quem fica de fora e cobra só o que vale.
        await pedir("cndt", "participacao_societaria");
        assert.match(await gaveta.locator(".foraPedido").innerText(), /Empresas e Sócios, só CNPJ: Marina Teles fica de fora/);
        await foto("fora");
        await justificar();
        await gaveta.locator("#sendOrder:enabled", { hasText: /R\$\s6,00/ }).waitFor();
        assert.match(await gaveta.locator("#nota").textContent(), /Você só paga/);

        // O servidor exclui uma ficha por outro motivo: avisa e segue. Se a consulta não serve para nenhuma, para e diz por quê.
        recusa = { chave: "cndt", aplicaveis: 1, detalhe: "Certidão Trabalhista já vale para a empresa inteira." };
        await pedir("cndt");
        await justificar();
        await gaveta.locator("#nota", { hasText: /Fora do pedido, sem cobrança: .*empresa inteira/ }).waitFor();
        assert.match(await botao.innerText(), /^Consultar, R\$\s2,00$/);
        await foto("parcial");
        recusa = { chave: "cndt", aplicaveis: 0, detalhe: "Certidão Trabalhista está fora do ar." };
        await pedir("cndt");
        await justificar();
        await gaveta.locator("#erroPedido", { hasText: "fora do ar" }).waitFor();
        assert.equal(await gaveta.locator("a[href^='/app/consultas']").count(), 0);
        await foto("recusa");
        recusa = null;

        // A cidade do IPTU sai da lista, por ficha.
        await pedir("situacao_fiscal_imovel");
        assert.equal(await gaveta.locator("[data-campos] select").count(), 2);
        assert.equal(await gaveta.locator("[data-campos] h3").first().innerText(), "A Situação Fiscal do Imóvel pede 2 dados");
        await foto("campos");

        // Busca Nacional junto com outra consulta abre vários lotes: o Histórico do Estúdio mostra todos.
        await pedir("cndt", nacional);
        await justificar();
        await gaveta.locator("#sendOrder:enabled", { hasText: /R\$\s8,00/ }).waitFor();
        await botao.click();
        await p.waitForFunction(() => location.hash === "#consultas/historico");
        await gaveta.waitFor({ state: "detached" });
        assert.deepEqual(pedidos.at(-1).fontes, ["cndt", nacional]);
        assert.deepEqual(pedidos.at(-1).participante_ids, [10, 20]);
        assert.equal(pedidos.length, 1);
        assert.deepEqual(erros, []);
        await p.close();
        console.log(width, tema, "OK");
    }
} finally { await browser.close(); }
