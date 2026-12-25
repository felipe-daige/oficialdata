import assert from "node:assert/strict";
import { readFileSync } from "node:fs";
import { chromium } from "./Admin/playwright.mjs";
import { amostras } from "./estudio-amostras.mjs";
import { componentes } from "./estudio-componentes.mjs";

// Quando o resultado por pessoa aparece e o endereço #consulta/{id}: entrada direta, recarga,
// fechar, detalhe da fonte, lote de uma família pelo histórico, lote inexistente e em andamento.
const dados = amostras();
const base = "/app/investigacao/estudio";
const html = componentes(readFileSync("resources/views/autenticado/investigacao/estudio.blade.php", "utf8"))
    .replace(/{{.*?}}/g, "test").replace('data-saldo="test"', 'data-saldo="150"');
const browser = await chromium.launch({ executablePath: process.env.CHROMIUM_PATH });
const pessoaId = dados.busca.pessoas[0].id;

const fonte = (chave, nome, orgao, estado, tom, fato, extra = {}) => ({
    chave, nome, orgao, logo: null, estado, tom, fato, frase: "Nenhuma ocorrência no recorte consultado.", data: "2026-12-24",
    comprovante_url: null, resultado_id: 9001, linhas: [], itens: [], ...extra,
});
const protestos = fonte("protestos", "Protestos em Cartório", "Cartórios de Protesto (CENPROT)", "Consta", "restricao",
    "Protesto de R$ 4.320,00, em 14/08/2026", { linhas: [{ icone: "lista", rotulo: "Protestos", valor: "1" }] });
const limpa = fonte("cndt", "Certidão Negativa de Débitos Trabalhistas", "Tribunal Superior do Trabalho", "Nada Consta", "ok", "Nada Consta");
const pessoa = (id, documento, nome, nivel, veredito, achados, fontes) => ({
    chave: "p:" + id, pessoa_id: id, documento, pj: documento.length === 14, nome, rotulo: null, nivel, veredito, achados,
    assuntos: [{ chave: "outras", titulo: "Outras", fontes }], contagem: { fontes: fontes.length, achados: achados.length, sem_resposta: 0 },
});
const achado = (titulo, selo) => ({ chave: "protestos", assunto: "protestos", titulo, frase: "", selo, tom: "restricao",
    nome: "Protestos em Cartório", orgao: "Cartórios de Protesto (CENPROT)", logo: null, data: "2026-12-24", ref: null, resultado_id: 9001 });
const lote = (id, pessoas, manchete) => ({
    lote: { id, numero: id.toLocaleString("pt-BR"), criado_em: "2026-12-24T15:00:00-03:00", final: true, pessoas: pessoas.length,
        fontes: 4, achados: 4, manchete, falhas: 0, apoio: `Consulta nº ${id.toLocaleString("pt-BR")}, ${pessoas.length} pessoas, 4 fontes` },
    pessoas,
});
const resultados = {
    1284: lote(1284, [
        pessoa(501, "39053344705", "Mariana Costa Ribeiro", "restricao", "Protesto de R$ 4.320,00", [achado("Protesto de R$ 4.320,00", "Consta"),
            achado("Protesto de R$ 900,00", "Consta")], [protestos, limpa]),
        pessoa(502, "11222333000181", "Ribeiro Lima Comércio Ltda", "restricao", "Há Protesto", [achado("Protesto de R$ 50,00", "Consta")], [protestos]),
        pessoa(503, "11144477735", "Rafael Ribeiro Lima", "alerta", "Há Protesto", [achado("Protesto de R$ 10,00", "Consta")], [protestos]),
    ], "4 pontos de atenção"),
    77: lote(77, [pessoa(pessoaId, dados.busca.pessoas[0].documento, dados.busca.pessoas[0].nome, "limpo", "Nada de atenção na 1 fonte", [],
        [fonte("registradores_matricula", "Matrícula do Imóvel", "Registro de Imóveis do Brasil (ONR)", "Encontrado", "info", "Matrícula 45.210")])],
    "Nada de atenção"),
    555: { lote: { id: 555, numero: "555", final: false, pessoas: 0, fontes: 0, achados: 0, manchete: "Nada de atenção", apoio: "" }, pessoas: [] },
};
const comId = (status, id) => ({ ...structuredClone(status), consulta_lote_id: id });
const status = { 77: comId(dados.lotes.matricula.final, 77), 555: comId(dados.lotes.localizar.emCurso, 555) };
const detalhes = { 77: dados.lotes.matricula.resultado };
const miniatura = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 10 10"><rect width="10" height="10" fill="#fff"/></svg>';

// Toda página antiga da gaveta leva antiga=1, menos o download dos comprovantes.
const paginasAntigas = g => g.evaluate(d => [...d.querySelectorAll("a[href]")].map(a => new URL(a.href))
    .filter(u => /^\/app\/consulta\/lote\/\d+/.test(u.pathname) && !u.pathname.endsWith("/baixar") && u.searchParams.get("antiga") !== "1")
    .map(u => u.pathname + u.search));

async function abrirPagina(endereco) {
    const p = await browser.newPage({ viewport: { width: 1440, height: 900 }, reducedMotion: "reduce", locale: "pt-BR" });
    const erros = [];
    p.setDefaultTimeout(9000);
    p.on("pageerror", e => erros.push(e.message));
    await p.route("**/*", route => {
        const req = route.request();
        const { hostname, pathname, searchParams } = new URL(req.url());
        const json = (body, code = 200) => route.fulfill({ json: body, status: code });
        if (hostname !== "localhost") { erros.push("Acesso externo " + hostname); return route.abort(); }
        if (pathname === base) return route.fulfill({ contentType: "text/html", body: html });
        if (/^\/(js|css|images|binary_files)\//.test(pathname)) return route.fulfill({ path: "public" + pathname });
        if (pathname === "/favicon.ico") return route.abort();
        if (pathname === base + "/inicio") return json({ casos: [], voltar: [], mudancas: [], atalhos: {} });
        if (pathname === base + "/lista") return json(dados.lista);
        if (pathname === base + "/sincronizar") return json(dados.sincronizar);
        if (pathname === base + "/consultas" && searchParams.get("modo") === "atalhos") return json(dados.atalhos);
        const doLote = pathname.match(/^\/app\/investigacao\/estudio\/consultas\/lote\/(\d+)(\/resultado)?$/);
        if (doLote && doLote[2]) return resultados[doLote[1]] ? json(resultados[doLote[1]]) : json({ message: "Não encontrado" }, 404);
        if (doLote) return detalhes[doLote[1]] ? json(detalhes[doLote[1]]) : json({ message: "Não encontrado" }, 404);
        const situacao = pathname.match(/^\/app\/consulta\/lote\/(\d+)\/status$/);
        if (situacao) return status[situacao[1]] ? json(status[situacao[1]]) : json({ success: false }, 404);
        if (pathname === detalhes[77].matricula.pdf && searchParams.get("miniatura") === "1")
            return route.fulfill({ contentType: "image/svg+xml", body: miniatura });
        // O próximo passo lê a pessoa e a ficha. Sem as amostras, a tela segue sem sugestão.
        if (pathname.startsWith(base + "/")) return json({ message: "Sem amostra" }, 404);
        erros.push("Rota inesperada " + pathname);
        return route.abort();
    });
    await p.goto("http://localhost" + base + endereco, { waitUntil: "domcontentloaded", timeout: 90000 });
    return { p, erros, g: p.locator("dialog.gaveta[open]") };
}
const hash = p => p.evaluate(() => location.hash);
const marcarFundo = p => p.evaluate(() => { document.querySelector("#workspace").dataset.fundo = "mantido"; });
const fundoMantido = p => p.evaluate(() => document.querySelector("#workspace")?.dataset.fundo === "mantido");
async function fechar(p, g) {
    await g.locator('[data-a="close"]').click();
    await p.locator("dialog.gaveta .gt").waitFor({ state: "detached" });
}

try {
    // Entrada direta: o Início por baixo e a gaveta com o resultado. Recarregar cai no mesmo lugar.
    {
        const { p, erros, g } = await abrirPagina("#consulta/1284");
        await g.locator(".rpPessoa").waitFor();
        assert.equal(await g.locator(".gt h2").innerText(), "4 pontos de atenção");
        await p.locator(".goals").waitFor();
        assert.equal(await p.locator('#routes a[aria-current="page"]').getAttribute("href"), "#inicio");
        assert.equal(await hash(p), "#consulta/1284");
        await g.locator(".rpMais").click();
        assert.deepEqual(await paginasAntigas(g), []);
        await p.reload({ waitUntil: "domcontentloaded" });
        await g.locator(".rpPessoa").waitFor();
        assert.equal(await g.locator(".gt h2").innerText(), "4 pontos de atenção");
        assert.equal(await hash(p), "#consulta/1284");
        // Fechar na entrada direta troca o endereço para o Início, sem remontar a tela.
        await p.locator(".goals").waitFor();
        await marcarFundo(p);
        await fechar(p, g);
        await p.waitForFunction(() => location.hash === "#inicio");
        await p.waitForTimeout(200);
        assert.ok(await fundoMantido(p), "O Início continua montado");

        // Vindo de Pessoas, o resultado abre por cima e fechar volta para Pessoas.
        await p.evaluate(() => { location.hash = "#pessoas"; });
        await p.locator('#routes a[aria-current="page"][href="#pessoas"]').waitFor();
        await p.locator("#workspace #search").waitFor();
        await marcarFundo(p);
        await p.evaluate(() => { location.hash = "#consulta/1284"; });
        await g.locator(".rpPessoa").waitFor();
        assert.ok(await fundoMantido(p), "Pessoas fica por baixo da gaveta");
        await fechar(p, g);
        await p.waitForFunction(() => location.hash === "#pessoas");
        await p.waitForTimeout(200);
        assert.ok(await fundoMantido(p), "Fechar não remonta Pessoas");
        assert.deepEqual(erros, []);
        await p.close();
        console.log("Entrada direta, recarga e fechar OK");
    }

    // #consulta/{id}/{fonte}: a folha da fonte, com Voltar para a lista.
    {
        const { p, erros, g } = await abrirPagina("#consulta/1284/protestos");
        await g.locator(".rpFolha").waitFor();
        assert.equal(await g.locator(".gt h2").innerText(), "Protestos em Cartório");
        assert.equal(await hash(p), "#consulta/1284/protestos");
        assert.deepEqual(await paginasAntigas(g), []);
        await g.locator('[data-a="back"]').click();
        await g.locator(".rpPessoa").waitFor();
        assert.equal(await g.locator(".gt h2").innerText(), "4 pontos de atenção");
        assert.equal(await hash(p), "#consulta/1284");
        // Tocar uma fonte reescreve o endereço; voltar o devolve.
        await g.locator(".rpAchado").first().click();
        await g.locator(".rpFolha").waitFor();
        assert.equal(await hash(p), "#consulta/1284/protestos");
        assert.deepEqual(erros, []);
        await p.close();
        console.log("Detalhe da fonte pelo endereço OK");
    }

    // Pelo histórico, lote de uma pessoa e uma família: a tela da matrícula, no endereço da fonte.
    // "Ver o Resultado Completo" leva à tela por pessoa; fechar volta para onde estava.
    {
        const { p, erros, g } = await abrirPagina("#inicio");
        await p.locator(".goals").waitFor();
        await marcarFundo(p);
        await p.evaluate(id => window.estudioAcervo.alvos.consultarPessoa({
            pessoaId: id, resultado: "/app/consulta/lote/77?fonte=registradores_matricula" }), pessoaId);
        await g.getByText("Matrícula Chegou").waitFor();
        assert.equal(await hash(p), "#consulta/77/registradores_matricula");
        const completo = g.locator(".resultadoCompleto");
        assert.equal(await completo.innerText(), "Ver o Resultado Completo");
        assert.equal(await completo.getAttribute("href"), "#consulta/77");
        assert.deepEqual(await paginasAntigas(g), []);
        await completo.click();
        await g.locator(".rpPessoa").waitFor();
        assert.equal(await hash(p), "#consulta/77");
        assert.equal(await g.locator(".gt h2").innerText(), "Nada de atenção");
        assert.equal(await g.locator(".rpFicha").count(), 0);
        // Na lista, a fonte da família abre de novo a tela da matrícula, com Voltar para a lista.
        await g.locator(".rpAbrirFontes").click();
        await g.locator('.rpFonte[data-fonte="registradores_matricula"]').click();
        await g.getByText("Matrícula Chegou").waitFor();
        assert.equal(await hash(p), "#consulta/77/registradores_matricula");
        await g.locator('[data-a="back"]').click();
        await g.locator(".rpPessoa").waitFor();
        assert.equal(await hash(p), "#consulta/77");
        await fechar(p, g);
        await p.waitForFunction(() => location.hash === "#inicio");
        await p.waitForTimeout(200);
        assert.ok(await fundoMantido(p), "Fechar não remonta o Início");
        assert.deepEqual(erros, []);
        await p.close();
        console.log("Família pelo histórico e Ver o Resultado Completo OK");
    }

    // Lote inexistente ou de outra conta: aviso e nova tentativa, sem quebrar o Estúdio.
    {
        const { p, erros, g } = await abrirPagina("#consulta/999");
        await g.getByText("Não foi possível abrir o resultado desta consulta.").waitFor();
        assert.equal(await g.locator(".pe").getByRole("button", { name: "Tentar Novamente" }).count(), 1);
        await p.locator(".goals").waitFor();
        await fechar(p, g);
        await p.waitForFunction(() => location.hash === "#inicio");
        assert.deepEqual(erros, []);
        await p.close();
        console.log("Lote inexistente OK");
    }

    // Lote em andamento: a tela de processamento de sempre, sem a lista por pessoa.
    {
        const { p, erros, g } = await abrirPagina("#consulta/555");
        await g.locator('.etapas [aria-current="step"]', { hasText: "Consultando" }).waitFor();
        assert.equal(await g.locator(".rpPessoa, .rpFicha, .rpSeletor").count(), 0);
        assert.match(await g.innerText(), /Consultando|Na Fila/u);
        assert.deepEqual(await paginasAntigas(g), []);
        assert.equal(await hash(p), "#consulta/555");
        assert.deepEqual(erros, []);
        await p.close();
        console.log("Lote em andamento OK");
    }
} finally {
    await browser.close();
}
