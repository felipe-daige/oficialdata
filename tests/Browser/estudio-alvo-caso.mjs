import assert from "node:assert/strict";
import { readFileSync } from "node:fs";
import { chromium } from "./Admin/playwright.mjs";
import { componentes } from "./estudio-componentes.mjs";
import { amostras } from "./estudio-amostras.mjs";

const base = "/app/investigacao/estudio";
const html = componentes(readFileSync("resources/views/autenticado/investigacao/estudio.blade.php", "utf8"))
  .replace(/{{.*?}}/g, "test").replace('data-saldo="test"', 'data-saldo="150"');
const dados = amostras();
const marina = dados.busca.pessoas[0];
const helena = { id: 202, nome: "Helena Teles", documento: "12345678909" };
const cpf = "318.004.556-66";
const caso = { id: 48, nome: "Cobrança Atlas" };
const prints = process.env.ESTUDIO_CAPTURAS;

function quadro() {
  const raiz = { id: "alvo", rotulo: marina.nome, documento: marina.documento, tipo_pessoa: "PF", estado: "raiz" };
  const nos = [raiz], arestas = [];
  function incluir(no, vinculo, rotulo) {
    nos.push(no);
    arestas.push({ id: "e_" + no.id, de: raiz.id, para: no.id, fonte: "investigativa_cpf", rotulo, vinculo });
  }
  incluir({ id: "end", rotulo: "Endereço", tipo_informacao: "localizacao", estado: "informacao",
    sub: "Rua das Flores, 12 · Campinas/SP", logradouro: "Rua das Flores", numero: "12" }, "endereco", "Endereço");
  incluir({ id: "tel", rotulo: "Telefone", tipo_informacao: "telefone", estado: "informacao",
    sub: "(11) 90000-0001" }, "telefone", "Telefone");
  incluir({ id: "atlas", rotulo: "Atlas Comércio LTDA", estado: "bem", bem: { tipo: "empresa", medida: "60%" } }, "socio", "Sócia");
  return { ...caso, rede: { raiz: raiz.id, nos, arestas }, pessoas: { alvo: marina.id }, fichas: [{ ...marina, raiz: true }],
    pistas: [], historico: [], layout: {}, revisao: 0 };
}

async function cenario(browser, width, tema) {
  const height = width === 390 ? 844 : 900;
  const p = await browser.newPage({ viewport: { width, height }, hasTouch: width === 390, reducedMotion: "reduce" });
  p.setDefaultTimeout(8000);
  const a = quadro(), erros = [], chamadas = [];
  const fichas = [marina, helena];
  let leituras = 0, paginas = 0, bloquear = false;
  p.on("pageerror", e => erros.push(e.message));
  await p.addInitScript(() => {
    window.eventos = [];
    for (const tipo of ["estudio:alvo-adicionado", "estudio:alvo-desfeito"])
      document.addEventListener(tipo, e => window.eventos.push({ tipo, ...e.detail }));
  });
  await p.route("**/*", async route => {
    const req = route.request(), method = req.method();
    const { hostname, pathname: path, searchParams: params } = new URL(req.url());
    const json = obj => route.fulfill({ json: obj });
    if (hostname !== "localhost") {
      erros.push("Acesso externo " + hostname);
      return route.abort();
    }
    if (path === "/favicon.ico") return route.abort();
    if (/^\/(js|css|images|binary_files)\//.test(path)) return route.fulfill({ path: "public" + path });
    if (path === base) {
      paginas++;
      return route.fulfill({ contentType: "text/html", body: html });
    }
    const body = req.postDataJSON();
    if (method !== "GET") chamadas.push({ method, path, body });
    if (path === base + "/caso/48" && method === "POST") {
      leituras++;
      return json(a);
    }
    if (path === base + "/resumo/48" || path === base + "/resumo/48/ligacoes") return json(a);
    if (path === base + "/lista") {
      if (params.get("modo") === "casos") return json({ casos: [caso, { id: 9, nome: "Outro Caso" }], paginas: 1 });
      return json({ pessoas: fichas.filter(f => f.documento === params.get("q")) });
    }
    for (const f of fichas) {
      if (path === base + "/ficha/" + f.id) return json({ p: f, dados: { historico: [] }, origens: [] });
      if (path === base + "/catalogo/" + f.id) return json(f === marina ? dados.catalogo.PF : []);
    }
    if (path === base + "/alvos" && method === "POST") {
      if (body.tipo === "processo") return json({ valor: body.valor, grupo: "buscar", preco: 7.5, custo_mensal_estimado: 2.3 });
      const f = { id: 300 + fichas.length, nome: body.nome, documento: body.valor };
      fichas.push(f);
      if (body.caso_id === 48) a.fichas.push(f);
      return json({ id: f.id, tipo: body.tipo, criada: true, desfazer: (Date.now() / 1000 + 900).toFixed() + ".teste" });
    }
    if (path.startsWith(base + "/alvos/") && method === "DELETE") {
      if (bloquear) return route.fulfill({ status: 409, json: { message: "A ficha já tem uso, caso ou anotação. O cadastro foi mantido." } });
      const id = Number(path.split("/").pop());
      a.fichas = a.fichas.filter(f => f.id !== id);
      fichas.splice(fichas.findIndex(f => f.id === id), 1);
      return route.fulfill({ status: 204 });
    }
    if (path === base + "/caso/48/pessoas" && body.pessoa === helena.id) {
      a.fichas.push(helena);
      return json(a);
    }
    erros.push("Rota inesperada " + method + " " + path);
    return route.abort();
  });
  const g = p.locator("dialog.gaveta[open]");
  const campo = g.locator("#alvoValor");
  const principal = g.locator(".alvoPrincipal");
  const fechar = async () => {
    await g.locator('[data-a="close"]').click();
    await g.waitFor({ state: "hidden" });
  };
  const foto = async nome => {
    await p.mouse.move(width - 2, 2);
    await p.evaluate(() => document.fonts.ready);
    await p.evaluate(() => new Promise(resolve => requestAnimationFrame(() => requestAnimationFrame(resolve))));
    assert.ok(await p.evaluate(() => document.documentElement.scrollWidth <= innerWidth), nome);
    assert.ok(await p.locator("dialog[open], .qBar").evaluateAll(els => els.every(el => el.scrollWidth <= el.clientWidth + 1)), nome);
    if (prints) await p.screenshot({ path: `${prints}/${width}-${tema}-${nome}.png`, animations: "disabled" });
  };
  try {
    await p.goto("http://localhost" + base + "#caso/48");
    const adicionar = p.getByRole("button", { name: "Adicionar ao Caso", exact: true });
    await p.locator(".qOffer").first().waitFor();
    if (tema === "escuro") await p.click("#theme");
    assert.equal(await p.locator(".qPerson").count(), 1);
    await foto("quadro");
    await adicionar.click();
    assert.equal(await g.locator(".kick").innerText(), "Caso Cobrança Atlas");
    await campo.fill(cpf);
    await g.locator("#alvoNome").fill("Laura Martins");
    await g.getByText("Adicionar Laura", { exact: true }).waitFor();
    assert.match(await g.locator(".alvoCaso").innerText(), /Entra no Caso Cobrança Atlas/);
    assert.ok(await g.locator(".alvoCaso").evaluate(el =>
      el.getBoundingClientRect().bottom <= el.closest(".corpo").getBoundingClientRect().bottom));
    await foto("caso");
    await principal.click();
    const nova = p.locator(".qPerson").filter({ hasText: "Laura Martins" });
    await nova.waitFor();
    assert.deepEqual(chamadas.find(c => c.path === base + "/alvos").body, { valor: "31800455666", tipo: "cpf", nome: "Laura Martins", caso_id: 48 });
    const evento = await p.evaluate(() => window.eventos[0]);
    assert.deepEqual(evento, { tipo: "estudio:alvo-adicionado", criada: true, ligada: true, caso,
      pessoa: { id: 302, documento: "31800455666", nome: "Laura Martins" } });
    assert.equal(await p.locator(".qPerson.root").count(), 1);
    await g.locator("[data-desfazer]").click();
    await nova.waitFor({ state: "detached" });
    assert.deepEqual(await p.evaluate(() => window.eventos.at(-1)), { tipo: "estudio:alvo-desfeito", pessoa: evento.pessoa, caso });
    await fechar();
    const antes = leituras;
    await p.evaluate(() => {
      for (const tipo of ["estudio:alvo-adicionado", "estudio:alvo-desfeito"])
        document.dispatchEvent(new CustomEvent(tipo, { detail: { pessoa: { id: 8 }, caso: { id: 9 } } }));
    });
    await p.click("#browseNodes");
    const busca = p.locator("#nodePicker input");
    await busca.fill("XYZ");
    assert.match(await p.locator("#nodeResults").innerText(), /Nenhum item encontrado\.[\s\S]*Adicionar ao Caso/);
    await busca.fill("11222333000181");
    assert.equal(await p.locator("#nodeResults button").innerText(), "Adicionar CNPJ 11.222.333/0001-81 ao Caso");
    await busca.fill("0000001-88.2024.8.26.0019");
    assert.match(await p.locator("#nodeResults button").innerText(), /Adicionar CNJ/);
    await p.click("#nodeResults button");
    await g.getByText("Entra na sua carteira de Processos.").waitFor();
    assert.equal(await g.locator("[data-caso-alvo]").count(), 0);
    await fechar();
    assert.equal(leituras, antes);
    await p.click("#browseNodes");
    await busca.fill(cpf);
    assert.equal(await p.locator("#nodeResults > :first-child").innerText(), "Adicionar CPF " + cpf + " ao Caso");
    await foto("busca");
    await busca.press("Enter");
    assert.equal(await campo.inputValue(), cpf);
    await g.locator("#alvoNome").fill("Laura Martins");
    await principal.click();
    await nova.waitFor();
    bloquear = true;
    await g.locator("[data-desfazer]").click();
    await g.getByText(/O cadastro foi mantido/).waitFor();
    assert.equal(await nova.count(), 1);
    assert.equal(await p.evaluate(() => window.eventos.at(-1).tipo), "estudio:alvo-adicionado");
    await fechar();
    await foto("novo");
    await nova.click();
    await g.locator(".qPersonTopics").waitFor();
    assert.equal(await p.locator(".qPerson.root").count(), 1);
    assert.match(await p.locator(".qPerson.root").innerText(), /Laura Martins/);
    await fechar();
    await adicionar.click();
    await campo.fill(helena.documento);
    await g.getByRole("button", { name: /Ligar ao Caso Cobrança Atlas/ }).click();
    await p.locator(".qPerson").filter({ hasText: helena.nome }).waitFor();
    assert.deepEqual(await p.evaluate(() => window.eventos.at(-1)), { tipo: "estudio:alvo-adicionado",
      pessoa: helena, caso, criada: false, ligada: true });
    await fechar();
    assert.equal(paginas, 1);
    await p.click("#summaryCase");
    await p.locator("#casePeople").getByText(helena.nome).waitFor();
    await foto("resumo");
    await adicionar.click();
    await campo.fill("11144477735");
    assert.match(await g.locator(".alvoCaso").innerText(), /Entra no Caso Cobrança Atlas/);
    await g.locator("#alvoNome").fill("Caio Prado");
    await principal.click();
    await p.locator("#casePeople").getByText("Caio Prado").waitFor();
    await fechar();
    assert.equal(paginas, 1);
    assert.deepEqual(erros, []);
    assert.ok(!chamadas.some(c => /pagar|executar/.test(c.path)));
    console.log(width, tema, "Caso e Resumo OK");
  } finally {
    await p.close();
  }
}

const browser = await chromium.launch({ executablePath: process.env.CHROMIUM_PATH });
try {
  for (const width of [1440, 390]) for (const tema of ["claro", "escuro"]) await cenario(browser, width, tema);
} finally {
  await browser.close();
}
