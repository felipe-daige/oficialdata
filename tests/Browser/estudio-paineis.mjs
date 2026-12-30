import { larguras, temas } from "./cenarios.mjs";
import assert from "node:assert/strict";
import { chromium } from "./Admin/playwright.mjs";
import { componentes, conferirGaveta, escaparGaveta } from "./estudio-componentes.mjs";

// Controles sintéticos. EstudioPaineisTest confere os dados e os templates reais do Laravel.
const html = componentes(`<!doctype html>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<link rel="stylesheet" href="/css/estudio-base.css">
<link rel="stylesheet" href="/css/estudio-paineis.css">
<link rel="stylesheet" href="/css/estudio-modos.css">
<link rel="stylesheet" href="/css/estudio-gaveta.css">
<body data-painel="Monitoramento">
<x-estudio.sidebar /><x-estudio.header />
<div id="bar">
    <input type="search" id="q"><button data-filter="todos" aria-pressed="true">Todos</button>
    <button id="clearFilters" hidden>Limpar</button><span id="matches"></span>
</div>
<div class="entry"><button data-open="assinatura">São Paulo</button></div>
<od-vazio class="odVazio" id="monSemFichas" hidden></od-vazio><od-vazio class="odVazio" id="monSemResultado" hidden></od-vazio>
<template data-monitoramento id="assinatura" data-titulo="Marina da Costa" data-selo="pessoa" data-apoio="529.982.247-25">
    <div class="monDados"><span data-situacao>Ativo</span></div>
    <label>Certidão para Pausar ou Retomar
        <select data-renovacao><option value="1">Federal</option><option value="2">Trabalhista</option></select>
    </label>
    <div class="monPe">
        <p role="alert"></p>
        <div>
            <form data-update="1" action="/pausar"><input type="hidden" name="_token" value="teste"><button class="grande">Pausar</button></form>
            <form data-update="2" action="/retomar" hidden><button class="grande">Retomar</button></form>
            <button type="button" class="grande bp" data-mudar-acompanhamento="529.982.247-25">Mudar o Que Acompanhar</button>
        </div>
    </div>
</template>
<script src="/js/estudio-titulos.js"></script>
<script src="/js/estudio-identidade.js"></script>
<script src="/js/estudio-consumo.js"></script>
<script src="/js/estudio-navegacao.js"></script>
<script src="/js/estudio-gaveta.js"></script>
<script src="/js/estudio-modos.js"></script>
<script src="/js/estudio-paineis.js"></script>`);
const arquivos = html.replace('data-painel="Monitoramento"', 'data-painel="Documentos"')
    .replace(/<div id="bar">[\s\S]*?<script/, `<form id="bar"><input id="q"></form>
    <button data-open="enviar">Enviar</button>
    <template id="enviar" data-selo="upload" data-titulo="Enviar Arquivos">
        <form method="post" enctype="multipart/form-data" action="/arquivos">
            <input required type="file" name="arquivos[]" multiple><p data-selecao></p><button type="submit">Enviar Arquivos</button>
        </form>
    </template>
    <button data-open="doc-1">Consulta</button>
    <template data-documentos id="doc-1" data-selo="doc" data-titulo="Consulta #1">
        ${[1, 2].map(id => `<details class="file-card"><summary>Arquivo ${id}</summary>
            <div class="file-actions"><a class="odBotao" data-baixar href="/baixar/${id}">Baixar Arquivo</a></div>
        </details>`).join("")}
    </template><script`);

const browser = await chromium.launch({ executablePath: process.env.CHROMIUM_PATH });
async function testar(width, tema) {
    const page = await browser.newPage({ viewport: { width, height: width === 390 ? 844 : 900 }, reducedMotion: "reduce" });
    page.setDefaultTimeout(6000);
    if (tema === "escuro") await page.addInitScript(() => localStorage.setItem("od-estudio-tema", "dark"));
    const errors = [];
    let changes = 0;
    const release = Promise.withResolvers();
    page.on("pageerror", (error) => errors.push(error.message));
    await page.route("**/*", async (route) => {
        const request = route.request(), { pathname } = new URL(request.url());
        if (pathname === "/painel") return route.fulfill({ contentType: "text/html", body: html });
        if (pathname === "/documentos") return route.fulfill({ contentType: "text/html", body: arquivos });
        if (pathname === "/arquivos" && request.method() === "POST") return route.fulfill({ status: 204 });
        if (pathname === "/pausar" && request.method() === "POST")
            return route.fulfill({ status: 409, json: { message: "Pausa indisponível." } });
        if (pathname === "/retomar" && request.method() === "POST") {
            changes++;
            await release.promise;
            return route.fulfill({ status: 422, json: { message: "Tente novamente." } });
        }
        if (/^\/(js|css|binary_files)\//.test(pathname)) return route.fulfill({ path: "public" + pathname });
        return route.abort();
    });
    await page.goto("http://localhost/painel");
    assert.equal(await page.locator("#routes [aria-current=page]").getAttribute("title"), "Monitoramento");
    assert.equal(await page.locator("#assinatura form").count(), 0);
    await page.fill("#q", "outro");
    assert.equal(await page.locator(".entry").isVisible(), false);
    await page.fill("#q", "sao");
    await page.click("[data-open]");
    const dialog = await conferirGaveta(page, "Marina da Costa");
    const save = dialog.locator(".pe button:not([data-mudar-acompanhamento]):visible");
    const selecao = dialog.locator("[data-renovacao]");
    assert.equal(await save.innerText(), "Pausar");
    await selecao.selectOption("2");
    assert.equal(await save.innerText(), "Retomar");
    const sent = page.waitForRequest(request => request.method() === "POST");
    try {
        await save.click();
        assert.ok((await sent).url().endsWith("/retomar"));
        assert.ok(await save.isDisabled());
        assert.ok(await selecao.isDisabled());
        assert.ok(await dialog.locator(".pe [data-mudar-acompanhamento]").evaluate(el => el.inert));
        await dialog.locator("form:visible").evaluate(form => form.requestSubmit());
        assert.equal(await dialog.locator(".painelItem").getAttribute("aria-busy"), "true");
        await escaparGaveta(page, page.locator("[data-open]"));
        await page.click("[data-open]");
        assert.ok(await save.isDisabled());
        assert.equal(await selecao.inputValue(), "2");
    } finally {
        release.resolve();
    }
    await dialog.getByText("Tente novamente.").waitFor();
    assert.equal(changes, 1);
    assert.ok(await save.isEnabled());
    await escaparGaveta(page, page.locator("[data-open]"));
    await page.click("[data-open]");
    assert.equal(await selecao.inputValue(), "1");
    await save.click();
    await dialog.getByText("Pausa indisponível.").waitFor();
    await escaparGaveta(page, page.locator("[data-open]"));

    await page.goto("http://localhost/documentos");
    const enviar = page.locator('[data-open="enviar"]');
    await enviar.click();
    await conferirGaveta(page, "Enviar Arquivos", "Enviar Arquivos");
    assert.ok(await save.isDisabled());
    await dialog.locator("input[type=file]").setInputFiles({ name: "exemplo.txt", mimeType: "text/plain", buffer: Buffer.from("exemplo") });
    assert.equal(await dialog.locator("[data-selecao]").innerText(), "exemplo.txt");
    const envio = page.waitForRequest(r => r.url().endsWith("/arquivos") && r.method() === "POST");
    await save.click();
    assert.match((await envio).postDataBuffer().toString(), /name="arquivos\[\]"; filename="exemplo.txt"/);
    await escaparGaveta(page, enviar);
    const abrir = page.locator('[data-open="doc-1"]');
    await abrir.click();
    await conferirGaveta(page, "Consulta #1");
    const cartoes = dialog.locator(".file-card");
    await cartoes.first().locator("summary").click();
    const baixar = dialog.locator(".pe a");
    await baixar.waitFor();
    assert.equal(await baixar.getAttribute("href"), "/baixar/1");
    await cartoes.last().locator("summary").click();
    await baixar.waitFor({ state: "detached" });
    assert.equal(await cartoes.locator(".file-actions a").count(), 2);
    await cartoes.first().locator("summary").click();
    await baixar.waitFor();
    assert.equal(await baixar.getAttribute("href"), "/baixar/2");
    await conferirGaveta(page, "Consulta #1", "Baixar Arquivo");
    await escaparGaveta(page, abrir);
    assert.deepEqual(errors, []);
    await page.close();
    console.log("Monitoramento e Documentos", width, tema, "OK");
}

try {
    for (const width of larguras([1440, 390])) for (const tema of temas(["claro", "escuro"])) await testar(width, tema);
} finally {
    await browser.close();
}
