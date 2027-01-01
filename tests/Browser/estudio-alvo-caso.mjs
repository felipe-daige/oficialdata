import { larguras, temas } from "./cenarios.mjs";
import assert from "node:assert/strict";
import { execFileSync, spawn } from "node:child_process";
import { createInterface } from "node:readline";
import { readFileSync } from "node:fs";
import { chromium } from "./Admin/playwright.mjs";
import { componentes, conferirGaveta, escaparGaveta } from "./estudio-componentes.mjs";
import { amostras } from "./estudio-amostras.mjs";

const base = "/app/investigacao/estudio";
const html = componentes(readFileSync("resources/views/autenticado/investigacao/estudio.blade.php", "utf8"))
  .replace(/{{.*?}}/g, "test").replace('data-saldo="test"', 'data-saldo="150"');
const dados = amostras();
// Reservar IDs distintos dos gerados pelo banco durante o teste.
const marina = { ...dados.busca.pessoas[0], id: 900001 };
const helena = { id: 900002, nome: "Helena Teles", documento: "12345678909" };
const cpf = "318.004.556-66";
const caso = { id: 48, nome: "Cobrança Atlas" };
const prints = process.env.ESTUDIO_CAPTURAS;

// O fixture compartilhado renderiza o Blade real. Manter a proteção de banco
// isolado com o nome exato da worktree, inclusive fora do app-test compartilhado.
function relatorios(estudio, admin = true) {
  const banco = execFileSync("scripts/agente/banco-de-teste", [process.cwd()], { encoding: "utf8" }).trim();
  assert.match(banco, /^oficialdata_test_wt_[a-z0-9_]+$/);
  let exemplo = readFileSync("tests/Frontend/fixtures/consultas-relatorios.php", "utf8")
    .replace("'oficialdata_test'", `'${banco}'`);
  exemplo = exemplo.replace("$user->id = 999001;", "$user->id = 999001; $user->credits = 128.70;");
  if (!admin) exemplo = exemplo.replace("'is_admin' => true", "'is_admin' => false");
  const url = "http://localhost" + (estudio ? "?estudio=1" : "");
  const entrada = execFileSync("scripts/agente/container", [
    "env", "LOG_CHANNEL=stderr", "RELATORIOS_TESTAR_CARTORIOS=1", "APP_URL=" + url, "php", "/dev/stdin",
  ], { input: exemplo, maxBuffer: 8 * 1024 * 1024 });
  const tela = JSON.parse(entrada).relatorios;
  assert.equal(tela.includes("data-estudio-alvos"), estudio && admin);
  assert.equal(/<link[^>]+data-relogio-cota=/.test(tela), estudio && admin);
  return tela.replaceAll("https://oficialdata.com.br/", "/");
}

const modelos = { estudio: relatorios(true), normal: relatorios(false), cliente: relatorios(true, false) };
const css = JSON.parse(readFileSync("public/build/manifest.json"))["resources/css/app.css"].file;
const cnpj = "11.222.333/0001-81";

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

// O Laravel recebe o corpo e a URL do navegador em uma transação isolada por cenário.
function servidorDoCaso() {
  const php = spawn("scripts/agente/container", [
    "env", "LOG_CHANNEL=stderr", "LOG_LEVEL=warning", "php", "tests/Browser/estudio-alvo-caso.php",
  ], { stdio: ["pipe", "pipe", "inherit"] });
  const fim = new Promise(resolve => php.once("close", resolve));
  const linhas = createInterface({ input: php.stdout })[Symbol.asyncIterator]();
  return {
    async aguardarInicio() {
      const { value } = await linhas.next();
      assert.equal(value, "pronto", "O Laravel encerrou antes de preparar o caso");
    },
    async pedir(method, path, body) {
      php.stdin.write(JSON.stringify([method, path.slice(base.length), body]) + "\n");
      const linha = await linhas.next();
      assert.ok(!linha.done, "O Laravel encerrou antes de responder ao navegador");
      const resposta = JSON.parse(linha.value);
      return { ...resposta, contentType: "application/json" };
    },
    async fechar() {
      php.stdin.end();
      assert.equal(await fim, 0);
    },
  };
}

async function cenario(browser, width, tema) {
  const height = width === 390 ? 844 : 900;
  const p = await browser.newPage({ viewport: { width, height }, hasTouch: width === 390, reducedMotion: "reduce" });
  p.setDefaultTimeout(8000);
  const a = quadro(), erros = [], chamadas = [];
  const fichas = [marina, helena];
  const servidor = servidorDoCaso();
  let leituras = 0, paginas = 0, testarDesfazer = true;
  let cotaCheia = false;
  const ponte = base + "/consultas/alvos";
  const confirmacoes = () => chamadas.filter(c => c.path === ponte);
  const envios = () => chamadas.filter(c => c.path === "/app/relatorios");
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
    // A fonte da marca vem com o endereço do site. O arquivo é o do build local.
    if (hostname === "oficialdata.com.br" && path.startsWith("/build/assets/")) return route.fulfill({ path: "public" + path });
    if (hostname !== "localhost") {
      erros.push("Acesso externo " + hostname + path);
      return route.abort();
    }
    if (path === "/favicon.ico") return route.abort();
    if (/^\/(js|css|images|binary_files|build)\//.test(path)) return route.fulfill({ path: "public" + path });
    if (path === base) {
      paginas++;
      return route.fulfill({ contentType: "text/html", body: html });
    }
    const body = req.postDataJSON();
    if (method !== "GET") chamadas.push({ method, path, body });
    if (path === "/app/relatorios" && method === "GET") {
      const temaApp = tema === "escuro" ? "dark" : "light";
      const tela = params.has("cliente") ? modelos.cliente : params.has("estudio") ? modelos.estudio : modelos.normal;
      return route.fulfill({ contentType: "text/html", body: `<!doctype html><html lang="pt-BR" data-theme="${temaApp}">
        <head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
        <meta name="csrf-token" content="test"><link rel="stylesheet" href="/build/${css}">
        <script src="/js/campos-consulta.js"></script></head>
        <body><main id="app">${tela}</main></body></html>` });
    }
    // Os dois POSTs terminam no navegador. O primeiro vínculo falha para testar o bloqueio da cobrança.
    if (path === ponte && method === "POST") {
      if (confirmacoes().length === 1) return route.fulfill({ status: 422, json: { message: "Confira a pessoa." } });
      const [{ id, documento }] = body.pessoas;
      return json({ success: true, encontrados: [{ tipo: "participante", id: 13, documento, pessoa_id: id }] });
    }
    if (path === "/app/relatorios" && method === "POST")
      return route.fulfill({ status: 422, json: { message: "Pedido simulado." } });
    if (path === "/app/relatorios/cobertura" && method === "GET") return json({ success: true });
    if (path === "/app/relatorios/alvos" && method === "GET") return json({ success: true, data: [] });
    if (path === "/app/relatorios/imovel/orcamento" && method === "POST") {
      const caro = body.imovel.matricula === "045210";
      return json({ success: true, preco: { total: caro ? 139 : 89 }, preco_label: caro ? "R$ 139,00" : "R$ 89,00",
        nosso_label: caro ? "R$ 139,00" : "R$ 89,00", acervo: true, cobertura_prometida: { blocos: [] } });
    }
    if (path === "/app/relatorios/42/socios" && method === "GET") return json({
      socios: [{ chave: "ana", nome: "Ana Teste" }, { chave: "jose", nome: "José Teste", cpf_publicado: cpf }],
      busca: { disponivel: true, na_cota: !cotaCheia, preco: cotaCheia ? 4.90 : 0,
        cota: { limite: 8, restante: cotaCheia ? 0 : 2, cheia: cotaCheia, diaria: true } }, anexos: [],
    });
    if (path === "/app/relatorios/42/socios/buscar" && method === "POST") return json({
      token_selecao: "a".repeat(64), candidatos: [{ documento: "31800455666", documento_formatado: cpf, nome: "Ana Teste" }],
    });
    if (path === "/app/relatorios/42/socios/orcamento" && method === "POST") return json({ preco: { total: 29 }, preco_label: "R$ 29,00" });
    if (path === "/app/relatorios/orcamento" && method === "POST") {
      if (body.tipo === "bens") {
        const comCartorio = body.ufs?.length !== 0;
        const ufs = comCartorio ? ["SP"] : [];
        return json({ success: true, tipo_pessoa: "PF", documento: cpf, identificacao: {}, ufs,
          preco: { ufs: ufs.length, empresas: 3, base_total: 49, nacional_total: 45.62,
            emolumentos: comCartorio ? 20 : 0, taxas_pesquisa: comCartorio ? 2.62 : 0,
            imoveis_total: comCartorio ? 22.62 : 0, total: comCartorio ? 71.62 : 49 },
          preco_label: comCartorio ? "R$ 71,62" : "R$ 49,00" });
      }
      const pj = body.documento.length === 14;
      return json({ success: true, tipo_pessoa: pj ? "PJ" : "PF", documento: pj ? cnpj : cpf,
        ufs: ["SP"], identificacao: {}, preco: { ufs: 1, total: 39 }, preco_label: "R$ 39,00" });
    }
    if (path === "/app/consulta/nova/fontes/municipios-cartorio" && method === "GET" && params.get("uf") === "SP")
      return json({ municipios: ["Campinas"] });
    if (path === "/app/consulta/nova/fontes/cartorios-cartorio" && method === "GET" && params.get("municipio") === "Campinas")
      return json({ cartorios: [{ numero: "2", rotulo: "2º Registro de Imóveis de Campinas" }] });
    if (path === base + "/caso/48" && method === "POST") {
      leituras++;
      if (testarDesfazer) {
        const quadro = await servidor.pedir(method, path, body);
        assert.equal(quadro.status, 200, quadro.body);
        // O grafo ilustrativo é fixo. A lista de fichas vem da leitura real do caso.
        a.fichas = [a.fichas[0], ...JSON.parse(quadro.body).fichas.filter(f => !f.raiz)];
      }
      return json(a);
    }
    if (path === base + "/resumo/48" || path === base + "/resumo/48/ligacoes") {
      const lista = await servidor.pedir("GET", base + "/alvos/guardados?caso_id=48", {});
      assert.equal(lista.status, 200, lista.body);
      return json({ ...a, outros_alvos: JSON.parse(lista.body) });
    }
    if (path === base + "/consultas" && params.get("modo") === "atalhos")
      return json({ itens: [{ chave: "confirmacao_veicular", disponivel: true, valor: 3.9 }] });
    if (path.startsWith(base + "/alvos/guardados") && ["POST", "DELETE"].includes(method)) {
      const resposta = await servidor.pedir(method, path, body);
      assert.equal(resposta.status, method === "POST" ? 201 : 204, resposta.body);
      return route.fulfill(resposta);
    }
    if (path === base + "/lista") {
      if (params.get("modo") === "casos") return json({ casos: [caso, { id: 9, nome: "Outro Caso" }], paginas: 1 });
      return json({ pessoas: fichas.filter(f => f.documento === params.get("q")) });
    }
    for (const f of fichas) {
      if (path === base + "/ficha/" + f.id) return json({ p: f, dados: { historico: [] }, origens: [] });
      if (path === base + "/catalogo/" + f.id) return json(f === marina ? dados.catalogo.PF : []);
    }
    // A prévia da gaveta única: a ficha que já existe e nenhuma busca paga disponível.
    if (path === base + "/alvos/previa" && method === "POST") {
      const f = fichas.find(x => x.documento === String(body.valor).replace(/\W/g, "").toUpperCase());
      return json({ existente: f ? { ...f, casos: 1 } : null, identidade: { disponivel: false }, busca: { disponivel: false },
        empresa: body.valor.length === 14 ? { razao_social: "Atlas Comércio LTDA" } : null });
    }
    if (path === base + "/alvos" && method === "POST") {
      if (body.tipo === "processo") return json({ valor: body.valor, grupo: "buscar", preco: 7.5, custo_mensal_estimado: 2.3 });
      if (testarDesfazer && body.caso_id === caso.id) {
        const resposta = await servidor.pedir(method, path, body);
        assert.equal(resposta.status, 201, resposta.body);
        const { id } = JSON.parse(resposta.body);
        fichas.push({ id, nome: body.nome, documento: body.valor });
        return route.fulfill(resposta);
      }
      const f = { id: 900003 + fichas.length, nome: body.tipo === "cnpj" ? "Atlas Comércio LTDA" : body.nome, documento: body.valor };
      fichas.push(f);
      if (body.caso_id === 48) a.fichas.push(f);
      return json({ id: f.id, tipo: body.tipo, criada: true, desfazer: (Date.now() / 1000 + 900).toFixed() + ".teste" });
    }
    if (path.startsWith(base + "/alvos/") && method === "DELETE") {
      const resposta = await servidor.pedir(method, path, body);
      if (resposta.status === 204) {
        const id = Number(path.split("/").pop());
        fichas.splice(fichas.findIndex(f => f.id === id), 1);
      }
      return route.fulfill(resposta);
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
  const continuar = () => g.getByRole("button", { name: "Continuar", exact: true }).click();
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
    // O tempo de iniciar o contêiner de teste não faz parte da montagem do quadro.
    await servidor.aguardarInicio();
    await p.goto("http://localhost" + base + "#caso/48");
    const adicionar = p.getByRole("button", { name: "Adicionar ao Caso", exact: true });
    await p.locator(".qOffer").first().waitFor();
    if (tema === "escuro") await p.click("#theme");
    assert.equal(await p.locator(".qPerson").count(), 1);
    await foto("quadro");
    await adicionar.click();
    assert.equal(await g.locator(".kick").innerText(), "Cobrança Atlas");
    await campo.fill(cpf);
    await continuar();
    await g.locator('[data-campo="nome"]').fill("Laura Martins");
    assert.equal(await principal.innerText(), "Criar Ficha no Caso");
    await foto("caso");
    await principal.click();
    const nova = p.locator(".qPerson").filter({ hasText: "Laura Martins" });
    await nova.waitFor();
    assert.deepEqual(chamadas.find(c => c.path === base + "/alvos").body, { valor: "31800455666", tipo: "cpf", nome: "Laura Martins", caso_id: 48 });
    const evento = await p.evaluate(() => window.eventos[0]);
    const respostaDesfazer = id => p.waitForResponse(r => r.request().method() === "DELETE"
      && new URL(r.url()).pathname === base + "/alvos/" + id);
    const cadastrada = a.fichas.find(f => f.documento === "31800455666");
    assert.ok(cadastrada);
    assert.deepEqual(evento, { tipo: "estudio:alvo-adicionado", criada: true, ligada: true, caso,
      pessoa: { id: cadastrada.id, documento: "31800455666", nome: "Laura Martins" } });
    assert.equal(await p.locator(".qPerson.root").count(), 1);
    const exclusao = respostaDesfazer(evento.pessoa.id);
    await g.locator("[data-desfazer]").click();
    assert.equal((await exclusao).status(), 204);
    await nova.waitFor({ state: "detached" });
    assert.equal(paginas, 1);
    assert.equal(a.fichas.some(f => f.id === evento.pessoa.id), false);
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
    assert.equal(await p.locator("dialog[open]").count(), 1);
    await g.locator('[data-a="back"]').click();
    await conferirGaveta(p, "Itens do Quadro");
    assert.equal(await busca.inputValue(), "0000001-88.2024.8.26.0019");
    await escaparGaveta(p, p.locator("#browseNodes"));
    assert.equal(leituras, antes);
    await p.click("#browseNodes");
    await busca.fill(cpf);
    assert.equal(await p.locator("#nodeResults > :first-child").innerText(), "Adicionar CPF " + cpf + " ao Caso");
    await foto("busca");
    await busca.press("Enter");
    assert.equal(await campo.inputValue(), cpf);
    await g.locator('[data-campo="nome"]').fill("Laura Martins");
    await principal.click();
    await nova.waitFor();
    // Outra janela moveu a segunda ficha enquanto a gaveta estava aberta.
    const segunda = await p.evaluate(() => window.eventos.at(-1).pessoa.id);
    const salvo = await servidor.pedir("PUT", base + "/caso/48", {
      revisao: 0, layout: { posicoes: { ["ficha_" + segunda]: { x: 20, y: 30 } } },
    });
    assert.equal(salvo.status, 200, salvo.body);
    const recusa = respostaDesfazer(segunda);
    await g.locator("[data-desfazer]").click();
    assert.equal((await recusa).status(), 409);
    await g.getByText(/O cadastro foi mantido/).waitFor();
    testarDesfazer = false;
    console.log(width, tema, "Laravel 204 sem recarregar e 409 após mover a ficha OK");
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
    await g.getByRole("button", { name: "Pôr no Caso", exact: true }).click();
    await p.locator(".qPerson").filter({ hasText: helena.nome }).waitFor();
    assert.deepEqual(await p.evaluate(() => window.eventos.at(-1)), { tipo: "estudio:alvo-adicionado",
      pessoa: helena, caso, criada: false, ligada: true });
    await fechar();
    assert.equal(paginas, 1);
    await p.locator('.rsmAbas a[href^="#resumo"]:visible').click();
    await p.click('[data-rsm="pessoas"]');
    await p.locator("#casePeople").getByText(helena.nome).waitFor();
    await foto("resumo");
    // No Resumo o botão do painel de pessoas; o caso sem documento repete o rótulo na conclusão.
    const adicionarNoResumo = p.locator("#rsmPessoas").getByRole("button", { name: "Adicionar ao Caso" });
    await adicionarNoResumo.click();
    await campo.fill("abc-1234");
    await continuar();
    await g.locator("[data-atalho]").filter({ hasText: "Descobrir Dono e Modelo" }).waitFor();
    await g.locator('[data-campo="modelo"]').fill("Veículo de Entrega");
    await g.getByRole("button", { name: "Guardar Veículo no Caso", exact: true }).click();
    const linhaAlvo = p.locator("#casePeople [data-alvo]").filter({ hasText: "ABC-1234" });
    await linhaAlvo.waitFor();
    assert.match(await linhaAlvo.innerText(), /Veículo de Entrega/);
    await g.getByRole("button", { name: "Desfazer" }).click();
    await linhaAlvo.waitFor({ state: "detached" });
    await fechar();
    await adicionarNoResumo.click();
    await campo.fill("ABC1234");
    await continuar();
    await g.locator('[data-campo="modelo"]').fill("Veículo de Entrega");
    await g.getByRole("button", { name: "Guardar Veículo no Caso", exact: true }).click();
    await linhaAlvo.waitFor();
    await fechar();
    await linhaAlvo.scrollIntoViewIfNeeded();
    await foto("outros-alvos");
    await linhaAlvo.click();
    await g.getByRole("button", { name: "Consultar Veículo" }).waitFor();
    assert.ok(await g.locator("[data-desfazer]").count() === 0);
    await fechar();
    await adicionarNoResumo.click();
    await campo.fill("11144477735");
    await continuar();
    await g.locator('[data-campo="nome"]').fill("Caio Prado");
    await principal.click();
    await p.locator("#casePeople").getByText("Caio Prado").waitFor();
    assert.equal(await linhaAlvo.count(), 1, "O alvo permanece junto às pessoas ao atualizar as ligações");
    await fechar();
    await p.locator('.rsmAbas a[href^="#caso/"]:visible').click();
    await p.locator(".qPerson").filter({ hasText: "Caio Prado" }).waitFor();
    assert.equal(await p.locator(".qPerson.root").count(), 1);
    assert.equal(await p.locator(".qPerson").count(), 4);
    assert.equal(paginas, 1);
    assert.deepEqual(erros, []);
    assert.ok(!chamadas.some(c => /pagar|executar/.test(c.path)));
    console.log(width, tema, "Caso e Resumo OK");
    const url = "http://localhost/app/relatorios";
    const doc = p.locator("#rel-documento");
    const novo = p.locator("#rel-adicionar-novo");
    const usar = g.getByRole("button", { name: "Usar no Relatório" });
    const orcamentos = () => chamadas.filter(c => c.path === "/app/relatorios/orcamento");
    await p.goto(url + "?estudio=1");
    await p.click("#rel-novo");
    const entradas = [[cpf, "Laura Martins"], [cnpj, "Atlas Comércio LTDA"], ["00.000.000/E08G-12", "Atlas Comércio LTDA"]];
    for (const [valor, nome] of entradas) {
      await doc.fill(valor);
      await novo.waitFor();
      assert.match(await novo.innerText(), /Adicionar Alvo/);
      if (valor === cpf) await foto("relatorio");
      await novo.click();
      assert.equal(await campo.inputValue(), valor);
      assert.equal(await g.locator("[data-caso-alvo]").count(), 0);
      if (valor === cpf) await g.getByText("Já Está nas Suas Pessoas", { exact: true }).waitFor();
      // A ficha nova vai direto para o relatório: sem caso, sem objetivos e sem a etapa de Desfazer.
      await usar.waitFor();
      assert.equal(await g.locator("[data-objetivo], [data-ligar], [data-socios], #casoDestino").count(), 0);
      if (valor === cnpj) await foto("empresa");
      const antes = orcamentos().length;
      await usar.click();
      if (valor !== cpf) assert.equal(chamadas.filter(c => c.path === base + "/alvos").at(-1).body.caso_id, undefined);
      await p.locator("#rel-continuar:enabled").waitFor();
      assert.equal(await g.count(), 0);
      assert.equal(await doc.inputValue(), valor);
      assert.equal(await p.inputValue("#rel-nome"), nome);
      assert.equal(orcamentos().length, antes + 1);
      assert.equal(orcamentos().at(-1).body.documento, valor.replace(/[./-]/g, ""));
      assert.equal(await p.locator("#rel-sugestoes").isVisible(), false);
      const pe = p.locator(".rel-preco .rodapePreco");
      assert.equal((await pe.locator("#rel-pagar").textContent()).replace(/\s/g, " "), "Gerar Relatório, R$ 39,00");
      assert.ok(await p.locator("#rel-preco").isHidden());
      assert.match(await pe.textContent(), /Saldo DepoisR\$\s89,70/);
      if (valor === cpf) await foto("preenchido");
    }
    // CPF novo, inclusive na confirmação com Desfazer.
    await doc.fill("Lucas Alves");
    await novo.waitFor();
    assert.ok(await p.locator("#rel-abrir-descoberta").isHidden());
    await novo.click();
    // Relatórios não traz o último motivo: o nome novo começa em Justificar.
    await g.getByRole("button", { name: "Análise de Risco", exact: true }).click();
    await foto("relatorio-motivo");
    await continuar();
    assert.equal(await campo.inputValue(), "Lucas Alves");
    assert.equal(await principal.innerText(), "Descubra ou Digite o CPF");
    await g.locator('[data-campo="cpf"]').fill("390.533.447-05");
    assert.equal(await g.locator("[data-objetivo]").count(), 0);
    await usar.click();
    await p.locator("#rel-continuar:enabled").waitFor();
    assert.equal(await p.inputValue("#rel-nome"), "Lucas Alves");
    assert.equal(orcamentos().at(-1).body.documento, "39053344705");
    assert.equal(confirmacoes().length, 0);
    assert.equal(envios().length, 0);
    await p.click("#rel-continuar");
    await p.fill("#rel-finalidade", "Análise de Risco");
    await p.click("#rel-pagar");
    await p.locator("#rel-erro", { hasText: "Confira a pessoa." }).waitFor();
    assert.equal(envios().length, 0);
    assert.deepEqual(confirmacoes()[0].body, {
      pessoas: [{ id: fichas.find(f => f.documento === "39053344705").id, documento: "39053344705", nome: "Lucas Alves" }],
      previa: false, finalidade: "Análise de Risco",
    });
    await p.locator("#rel-pagar:enabled").evaluate(b => { b.click(); b.click(); });
    await p.locator("#rel-erro", { hasText: "Pedido simulado." }).waitFor();
    assert.equal(envios().length, 1);
    assert.equal(envios()[0].body.documento, "39053344705");
    await p.click('[data-rel-voltar="2"]');
    await p.click('[data-rel-voltar="1"]');
    await p.click("#rel-novo-bens");
    await p.click("#rel-continuar:enabled");
    const totalBens = p.locator("#rel-etapa2 .rel-preco");
    await totalBens.locator("#rel-pagar:enabled").waitFor();
    assert.match(await totalBens.innerText(), /Gerar Relatório, R\$\s71,62/);
    assert.match(await totalBens.locator("#rel-preco-bens").innerText(), /R\$\s20,00/);
    assert.equal((await totalBens.innerText()).match(/71,62/g)?.length, 1);
    await p.click("#rel-limpar-bens");
    await totalBens.locator("#rel-pagar:enabled").waitFor();
    assert.equal(await p.locator("#rel-cartorios-status").innerText(), "Sem pesquisa em cartório");
    assert.ok(await totalBens.locator("#rel-preco-bens").isHidden());
    assert.equal((await totalBens.innerText()).match(/49,00/g)?.length, 1);
    assert.doesNotMatch(await totalBens.innerText(), /[·—•]|R\$\s0,00/);
    await p.click('[data-rel-voltar="2"]');
    await p.click('[data-rel-voltar="1"]');
    await p.click("#rel-novo-imovel");
    await p.fill("#rel-imovel-matricula", "045210");
    const antesImovel = chamadas.length;
    await p.click("#rel-imovel-adicionar");
    await usar.waitFor();
    assert.ok(await usar.isDisabled());
    const fundo = () => g.evaluate(el => getComputedStyle(el).backgroundColor);
    const alternar = () => p.evaluate(() => {
      const pagina = document.documentElement;
      pagina.dataset.theme = pagina.dataset.theme === "dark" ? "light" : "dark";
    });
    const anterior = await fundo();
    await alternar();
    assert.notEqual(await fundo(), anterior);
    await alternar();
    assert.equal(await g.getByRole("button", { name: /Consultar/ }).count(), 0);
    const seletores = g.locator(".alvoImovel select");
    await seletores.nth(0).selectOption("SP");
    await seletores.nth(1).selectOption("Campinas");
    await seletores.nth(2).selectOption("2");
    assert.equal(await g.locator(".alvoImovel input").inputValue(), "045210");
    await g.locator(".alvoImovel input").press("Tab");
    await usar.and(p.locator(":focus-visible")).waitFor();
    assert.ok(await usar.evaluate(b => b.matches(":focus-visible") && getComputedStyle(b).outlineStyle !== "none"));
    if (width === 1440) await usar.hover();
    await foto("imovel");
    await usar.click();
    assert.equal(await g.count(), 0);
    for (const [chave, valor] of Object.entries({ uf: "SP", municipio: "Campinas", cartorio: "2", matricula: "045210" }))
      assert.equal(await p.inputValue("#rel-imovel-" + chave), valor);
    assert.ok(await p.locator("#rel-imovel-pagar").isDisabled());
    assert.ok(await p.locator("#rel-imovel-sql-campo").isVisible());
    assert.equal(chamadas.length, antesImovel);
    await foto("matricula");
    const peImovel = p.locator("#rel-imovel-form .rodapePreco");
    await p.click("#rel-imovel-cotar");
    await peImovel.locator(".pixPedido").waitFor();
    assert.match(await peImovel.innerText(), /Faltam R\$\s10,30[\s\S]*Fazer um Depósito/);
    assert.ok(await p.locator("#rel-imovel-pagar").isHidden());
    await p.fill("#rel-imovel-matricula", "045211");
    assert.equal(await peImovel.locator(".pixPedido").count(), 0);
    assert.ok(await p.locator("#rel-imovel-pagar").isDisabled());
    await p.click("#rel-imovel-cotar");
    await p.locator("#rel-imovel-pagar:enabled").waitFor();
    assert.match(await peImovel.innerText(), /Gerar Relatório, R\$\s89,00/);
    assert.match(await peImovel.innerText(), /Saldo Depois\s+R\$\s39,70/);
    assert.ok(await p.locator("#rel-imovel-preco").isHidden());
    assert.doesNotMatch(await p.locator("#rel-imovel-preco-det").innerText(), /89,00|[·—•]/);
    // O histórico vazio do fixture não traz o atalho do pedido. Use o contrato do botão real.
    await p.evaluate(() => {
      const abrir = document.createElement("button");
      abrir.dataset.relSocios = "/app/relatorios/42/socios";
      document.body.append(abrir);
      abrir.click();
    });
    const socios = p.locator("#rel-socios-modal");
    const socio = socios.locator("#rel-socios-escolha");
    await socio.selectOption("ana");
    assert.equal(await socios.locator(".precoPrincipal").innerText(), "Buscar CPF pela Cota");
    await socio.selectOption("jose");
    assert.equal(await socios.locator(".rodapePreco").count(), 0);
    await socio.selectOption("ana");
    await socios.locator("#rel-socios-finalidade").fill("Conferir a identidade do sócio para a análise simulada");
    await socios.locator("#rel-socios-identificar").click();
    await socios.locator('input[name="socio-cpf"]').check();
    await socios.locator("#rel-socios-confirmacao").check();
    await socios.locator("#rel-socios-orcar").click();
    await socios.locator("#rel-socios-gerar:enabled").waitFor();
    assert.match(await socios.locator("#rel-socios-orcamento .precoPrincipal").innerText(), /Gerar Anexo, R\$\s29,00/);
    assert.match(await socios.locator("#rel-socios-orcamento").innerText(), /Saldo Depois\s+R\$\s99,70/);
    await socios.locator("[data-socios-fechar]").click();
    cotaCheia = true;
    await p.evaluate(() => document.querySelector("[data-rel-socios]").click());
    await socio.selectOption("ana");
    assert.match(await socios.locator("#rel-socios-identificar").innerText(), /Buscar CPF pelo Saldo, R\$\s4,90/);
    const relogio = socios.locator("od-relogio-cota");
    assert.match(await relogio.innerText(), /^Volta em (?:\d+ h \d+|menos de 1) min \(00:00\)$/);
    await p.keyboard.press("Escape");
    await relogio.waitFor({ state: "detached" });
    assert.ok(!chamadas.some(c => ["/app/relatorios/imovel", "/app/relatorios/42/socios"].includes(c.path)));
    for (const modo of ["", "?estudio=1&cliente=1"]) {
      const recursos = [];
      const registrar = req => recursos.push(new URL(req.url()).pathname);
      p.on("request", registrar);
      await p.goto(url + modo);
      await p.click("#rel-novo");
      await doc.fill(cpf);
      await novo.waitFor();
      assert.match(await novo.innerText(), /Adicionar 318\.004\.556-66 ao acervo/);
      assert.equal(await p.evaluate(() => typeof window.EstudioAlvos), "undefined");
      assert.equal(await p.locator("#rel-imovel-adicionar:visible").count(), 0);
      if (!modo) await foto("comum");
      await novo.click();
      await p.locator("#rel-novo-nome").waitFor();
      await doc.fill("Lucas Alves");
      await p.locator("#rel-abrir-descoberta").waitFor();
      assert.ok(await novo.isHidden());
      p.off("request", registrar);
      assert.deepEqual(recursos.filter(r => /\/(js|css)\/estudio-/.test(r)), []);
    }
    assert.deepEqual(erros, []);
    assert.ok(!chamadas.some(c => /pagar|executar|alvo\/resolver/.test(c.path)));
    assert.equal(envios().length, 1);
    assert.equal(confirmacoes().length, 2);
    console.log(width, tema, "Relatórios no Estúdio e no fluxo comum OK");

  } finally {
    await p.close();
    await servidor.fechar();
  }
}

const browser = await chromium.launch({ executablePath: process.env.CHROMIUM_PATH });
try {
  for (const width of larguras([1440, 390])) for (const tema of temas(["claro", "escuro"])) await cenario(browser, width, tema);
} finally {
  await browser.close();
}
