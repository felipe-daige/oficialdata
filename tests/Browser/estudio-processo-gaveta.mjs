import assert from "node:assert/strict";
import { readFileSync } from "node:fs";
import { chromium } from "./Admin/playwright.mjs";
import { larguras, temas } from "./cenarios.mjs";
import { componentes } from "./estudio-componentes.mjs";

const base = "/app/investigacao/estudio";
const html = componentes(readFileSync("resources/views/autenticado/investigacao/estudio.blade.php", "utf8")).replace(/{{.*?}}/g, "test");
const p = { id: 4, nome: "Prado Comércio", documento: "11222333000181", tipo_pessoa: "PJ" };
const dia = atras => new Date(Date.now() - atras * 86400000).toISOString().slice(0, 10);
const cnj = i => String(5000000 + i) + "0020258130024";
const processos = Array.from({ length: 30 }, (_, i) => {
    const cheio = i < 20;
    return { id: cnj(i), cnj: i === 29 ? null : cnj(i), numero: `${5000000 + i}-00.2025.8.13.0024`, fonte: "tjmg_eproc_primeiro_grau", tribunal: "TJMG", lado: i % 3 ? "re" : "autora",
        detalhado: cheio, classe: cheio ? (i % 2 ? "Execução de Título Extrajudicial" : "PROCEDIMENTO COMUM CÍVEL") : null, assunto: cheio ? "Rescisão do contrato e devolução do dinheiro" : null,
        vara: cheio ? "3ª Vara Cível de Belo Horizonte" : null, juiz: cheio && i % 2 ? "Helena Modelo" : null, contra: i % 4 ? "Construtora Modelo de Empreendimentos Imobiliários Ltda" : "Ana Lemos",
        partes: null, valor: cheio && i !== 1 ? 900000.55 - i * 1000 : null, distribuido_em: cheio ? dia(800 + i) : null, ato_em: cheio ? dia(i < 5 ? 3 : 400) : null,
        ato: cheio ? "Decorrido o prazo da parte autora para manifestação" : null, ativo: cheio ? i % 5 !== 0 : null,
        url: "/app/consulta/lote/3?fonte=tjmg_eproc_primeiro_grau", carteira: i === 2 ? { id: 77, monitorado: true } : null };
});
const grupos = { ativos: x => x.ativo, recentes: x => x.ato_em >= dia(30), parados: x => x.ativo && x.ato_em && x.ato_em <= dia(365), mesmo_nome: x => x.contra !== "Ana Lemos" };
function responder(pedido) {
    const dentro = processos.filter(x => !pedido.lado || x.lado === pedido.lado), n = f => dentro.filter(f).length;
    const lista = dentro.filter(x => (!pedido.filtro || grupos[pedido.filtro](x)) && (!pedido.filtro_lado || x.lado === pedido.filtro_lado)
        && (!pedido.busca || JSON.stringify(x).toLowerCase().includes(pedido.busca.toLowerCase())));
    lista.sort((a, b) => b.detalhado - a.detalhado || (b.valor ?? -1) - (a.valor ?? -1));
    return { total: dentro.length, publicado: pedido.lado ? null : 42, achados: lista.length, detalhados: lista.filter(x => x.detalhado).length,
        contagens: { ativos: n(x => x.ativo), re: n(x => x.lado === "re"), autora: n(x => x.lado === "autora"), sem_lado: 0, tribunais: [{ nome: "TJMG", n: dentro.length }] },
        resumo: { recentes: n(grupos.recentes), parados: n(grupos.parados), mesmo_nome: { nome: "Construtora Modelo", n: n(grupos.mesmo_nome) }, detalhados: n(x => x.detalhado) },
        inicio: pedido.inicio, itens: lista.slice(pedido.inicio, pedido.inicio + 12) };
}
const lado = { total: 30, re: 20, autora: 10, sem_lado: 0, ativos: 16 };
const leitura = { respostas: { processos: "É parte ré em 20 de 30 processos." }, menu: { processos: { texto: "Ré em 20 Processos", atencao: true } }, perguntas: {}, passos: [], identidade: null, vinculos: null, bens: null,
    dividas: null, credito: null, certidoes: null, integridade: null, historico: null, fontes: null,
    processos: { ...lado, valor_re_ativos: null, sem_uf: [], ufs: { MG: { estado: "tem", consultado_em: "30/12/2026", ...lado,
        tribunais: [{ chave: "tjmg_eproc_primeiro_grau", nome: "TJMG", url: "/app/consulta/lote/3?fonte=tjmg_eproc_primeiro_grau", ...lado }] } } } };
const historico = [{ chave: "tjmg_eproc_primeiro_grau", origem: "TJMG", estado: "Consultado", indicador: { estado: "irregular", label: "30 Processos" }, detalhes_url: "/app/consulta/lote/3?fonte=tjmg_eproc_primeiro_grau" }];
const marcas = { tjmg_eproc_primeiro_grau: { nome: "TJMG", logo: "/images/orgaos/tjmg.png" } };

for (const [width, height] of larguras([[1440, 900], [390, 844], [320, 700]])) for (const tema of temas(["claro", "escuro"])) {
    const browser = await chromium.launch();
    try {
        const contexto = await browser.newContext({ viewport: { width, height }, hasTouch: width < 600, reducedMotion: "reduce" });
        const page = await contexto.newPage(), onde = `${width} ${tema}`, erros = [], pedidos = [], cobrancas = [];
        page.setDefaultTimeout(10000);
        page.on("pageerror", e => erros.push(e.message));
        let recusar = false;
        await page.route("**/*", route => {
            const pedido = route.request(), { pathname, hostname } = new URL(pedido.url());
            if (hostname !== "localhost") return route.abort();
            if (pathname === base) return route.fulfill({ contentType: "text/html", body: html });
            if (/^\/(js|css|images|binary_files)\//.test(pathname)) return route.fulfill({ path: "public" + pathname });
            if (pathname === `${base}/ficha/${p.id}`) return route.fulfill({ json: { p, marcas, origens: [], casos: [], dados: { situacao: "Regular", historico, leitura, informados: [], bens: [] } } });
            if (pathname === `${base}/perfil/${p.id}`) return route.fulfill({ json: { rede: { raiz: "alvo", nos: [{ ...p, id: "alvo", rotulo: p.nome, estado: "raiz" }], arestas: [] }, estado: {}, revisao: 0 } });
            if (pathname === `${base}/perfil/${p.id}/processos`) {
                pedidos.push(pedido.postDataJSON());
                return recusar ? route.fulfill({ status: 500, json: {} }) : route.fulfill({ json: responder(pedidos.at(-1)) });
            }
            if (pathname === "/app/processos/verificar-cobertura") return route.fulfill({ json: pedido.postDataJSON().numero === cnj(4)
                ? { coberto: false, motivo: "Ainda não acompanhamos este tribunal." }
                : { coberto: true, preco_verificacao: .4, preco_inicial: .4, monitoramento: { preco: .9, unidade: "mês" }, ja_monitorado: false, processo_id: null } });
            if (pathname === "/app/processos/monitorar") {
                cobrancas.push(pedido.postDataJSON());
                return route.fulfill({ json: { ok: true, processo_id: 88 } });
            }
            return route.fulfill({ json: pathname.startsWith(base + "/catalogo/") ? [] : {} });
        });
        await page.goto(`http://localhost${base}#perfil/${p.id}`);
        await page.locator(".pfOffers[data-loaded]").waitFor({ state: "attached" });
        if (tema === "escuro") await page.locator("#theme").evaluate(b => b.click());
        await page.locator('.pfMenu [data-pf-ir="processos"]').click();

        const g = page.getByRole("dialog"), linhas = g.locator(".pgLinha"), apoio = t => g.getByText(t, { exact: true }).first().waitFor();
        const foto = nome => process.env.FOTOS && page.screenshot({ path: `${process.env.FOTOS}/${nome}-${width}-${tema}.png` });
        const cabe = async parte => assert.deepEqual(await g.evaluate(el => [...el.querySelectorAll("*")].filter(n => n.checkVisibility() && !n.closest("svg, .odPilulas, .fqLeitor")
            && (n.getBoundingClientRect().right > el.getBoundingClientRect().right + 1 || n.getBoundingClientRect().left < el.getBoundingClientRect().left - 1)).map(n => n.className || n.tagName)), [], `${onde} ${parte}`);
        await page.locator('[data-fq-abre="lado-re"]').click();
        await linhas.first().waitFor();
        assert.deepEqual([pedidos[0].lado, pedidos[0].inicio, await linhas.count()], ["re", 0, 12], onde);
        assert.equal(await g.locator(".selo svg, .selo img").count() > 0, true, `${onde}: ícone no topo`);
        await apoio("20 Processos");
        assert.match(await linhas.first().innerText(), /^Procedimento Comum Cível/, `${onde}: sem maiúsculas do tribunal`);
        await cabe("lista");
        await foto("lista");
        const alturas = await linhas.evaluateAll(els => els.map(el => Math.round(el.getBoundingClientRect().height)));
        assert.deepEqual([...new Set(alturas)], [84], `${onde}: linhas iguais`);

        // Resumo filtra e o segundo toque solta.
        const parados = g.getByRole("button", { name: /Parados Há 1 Ano/ });
        await parados.click();
        await page.waitForFunction(() => document.querySelector(".gaveta .pgLinha") && / de /.test(document.querySelector('.pgLista [role="status"]').textContent));
        assert.equal(pedidos.at(-1).filtro, "parados");
        await parados.click();
        await apoio("20 Processos");
        assert.equal(pedidos.at(-1).filtro, undefined);
        await g.getByRole("searchbox").fill("nada disso");
        await g.getByText("Nenhum Processo Encontrado").waitFor();
        await g.getByRole("button", { name: "Limpar Filtros" }).click();
        await linhas.first().waitFor();

        // Andar, passar da página carregada e voltar ao mesmo lugar.
        await linhas.first().click();
        await apoio("Processo 1 de 20");
        await g.locator(".selo img").waitFor();
        await g.getByRole("button", { name: /Acompanhar Processo|Abrir/ }).or(g.getByRole("link", { name: "Abrir Processo" })).first().waitFor();
        await cabe("processo");
        await foto("processo");
        assert.equal(await g.getByRole("link", { name: "Abrir Processo" }).getAttribute("href"), "/app/processos/studio#trilha/77");
        await page.keyboard.press("ArrowRight");
        await apoio("Processo 2 de 20");
        await g.getByText("Ainda não acompanhamos este tribunal.").waitFor();
        for (let i = 3; i <= 14; i++) { await g.getByRole("button", { name: "Próximo" }).click(); await apoio(`Processo ${i} de 20`); }
        assert.equal(pedidos.at(-1).inicio, 12);
        await g.getByText("Detalhes Não Consultados").waitFor();
        await foto("sem-detalhes");
        await g.locator('[data-a="back"]').click();
        await linhas.first().waitFor();
        assert.equal(await linhas.count(), 20);

        // Só o segundo toque contrata, com o preço que o servidor mostrou.
        await linhas.nth(2).click();
        await g.getByRole("button", { name: /Acompanhar Processo/ }).click();
        assert.deepEqual(cobrancas, []);
        await cabe("confirmar");
        await foto("confirmar");
        await g.getByRole("button", { name: "Confirmar Acompanhamento" }).click();
        await g.getByRole("link", { name: "Abrir Processo" }).waitFor();
        assert.deepEqual(cobrancas, [{ numero: cnj(5), preco_confirmado: .4, preco_monitoramento_confirmado: .9 }]);
        await g.getByRole("button", { name: "Fechar" }).click();

        recusar = true;
        await page.locator('[data-fq-abre="lado-autora"]').click();
        await g.getByRole("button", { name: "Tentar de Novo" }).waitFor();
        recusar = false;
        await g.getByRole("button", { name: "Tentar de Novo" }).click();
        await linhas.first().waitFor();
        assert.deepEqual(erros, [], onde);
        console.log("Gaveta de processo", onde, "OK");
    } finally { await browser.close(); }
}
