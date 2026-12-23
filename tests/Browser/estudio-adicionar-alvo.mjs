import assert from "node:assert/strict";
import { mkdirSync, readFileSync } from "node:fs";
import { chromium } from "./Admin/playwright.mjs";
import { componentes, conferirCor } from "./estudio-componentes.mjs";
import { amostras } from "./estudio-amostras.mjs";
import { reconhecerLista } from "../../public/js/estudio-alvo.js";

const dados = amostras();
const base = "/app/investigacao/estudio";
const html = componentes(readFileSync("resources/views/autenticado/investigacao/estudio.blade.php", "utf8"))
  .replace(/{{.*?}}/g, "test").replace('data-saldo="test"', 'data-saldo="150"');
const cpf = "52998224725", cnpj = "11222333000181", cnj = "00000018820248260019";
const marina = dados.busca.pessoas[0];
const caso = { id: 48, nome: "Cobrança Atlas" };
const pj = { id: 77, nome: "Atlas Comércio LTDA", documento: cnpj };
const pasta = "/app/processos/lote-cnj";
const evidencias = process.env.EVIDENCIAS_DIR;
const browser = await chromium.launch({ executablePath: process.env.CHROMIUM_PATH });
const erros = [];

async function cenario(width, tema) {
  const height = width === 390 ? 844 : 900;
  const page = await browser.newPage({
    viewport: { width, height }, hasTouch: width === 390, reducedMotion: "reduce", serviceWorkers: "block",
  });
  page.setDefaultTimeout(18000);
  page.on("pageerror", e => erros.push(e.message));
  const chamadas = [];
  const posts = rota => chamadas.filter(c => c.path === rota && c.method === "POST");
  let existe = false, manutencao = false, mudou = false, preco = 7.5;
  let incluirExistente = false;
  const guardados = [];
  let ultimo = 0;
  const itens = [
    ["registradores_matricula", "Visualizar Matrícula"], ["registradores_certidao", "Inteiro Teor"],
    ["titular_telefone", "Titular do Telefone"], ["busca_cpf_por_nome", "CPF pelo Nome"],
    ["confirmacao_veicular", "Veículo por Placa"],
  ].map(([chave, nome]) => ({ chave, nome, disponivel: true, estado: "disponivel", valor: 3.9, preco: "R$ 3,90" }));
  await page.route("**/*", async route => {
    const req = route.request();
    const { pathname: path, searchParams: params } = new URL(req.url());
    const json = (obj, status = 200) => route.fulfill({ json: obj, status });
    if (/^\/(js|css|images|binary_files)\//.test(path)) return route.fulfill({ path: "public" + path });
    if (path === base) return route.fulfill({ contentType: "text/html", body: html });
    if (path === "/favicon.ico") return route.abort();
    const body = req.postDataJSON();
    chamadas.push({ path, body, method: req.method() });
    if (path === base + "/lista") {
      if (params.get("modo") === "recentes") return json(dados.recentes);
      if (params.get("modo") === "casos") return json({ casos: [caso], paginas: 1 });
      const q = (params.get("q") || "").replace(/[.\s/-]/g, "").toLowerCase();
      const pessoas = dados.lista.pessoas.filter(p => (p.id !== marina.id || existe) &&
        (p.documento.includes(q) || p.nome.replace(/\s/g, "").toLowerCase().includes(q)));
      return json({ ...dados.lista, pessoas });
    }
    if (path === base + "/sincronizar") return json({ mais: false, apos: 0, alterado: false });
    if (path === base + "/alvos/guardados" && req.method() === "POST") {
      if (body.caso_id === 49 && !body.finalidade)
        return json({ errors: { finalidade: ["Este caso ainda não tem motivo. Escolha o motivo do alvo."] } }, 422);
      if (!body.caso_id && !body.finalidade) return json({ errors: { finalidade: ["Escolha o motivo."] } }, 422);
      const repetido = guardados.find(a => a.tipo === body.tipo && JSON.stringify(a.valor) === JSON.stringify(body.valor));
      if (repetido) return json({ ...repetido, criado: false });
      const salvo = { id: ++ultimo, tipo: body.tipo, valor: body.valor, apelido: body.apelido || null,
        caso_id: body.caso_id || null, caso_nome: body.caso_id === caso.id ? caso.nome : body.caso_id ? "Caso Antigo" : null };
      guardados.push(salvo);
      return json({ ...salvo, criado: true, desfazer: (Math.floor(Date.now() / 1000) + 900) + ".alvo" }, 201);
    }
    if (path.startsWith(base + "/alvos/guardados/")) {
      const i = guardados.findIndex(a => a.id === Number(path.split("/")[6]));
      if (i < 0) return json({}, 404);
      if (req.method() === "DELETE" && body.desfazer.endsWith(".alvo")) {
        guardados.splice(i, 1);
        return route.fulfill({ status: 204 });
      }
      if (req.method() === "PATCH" && path.endsWith("/caso")) {
        Object.assign(guardados[i], { caso_id: body.caso_id, caso_nome: body.caso_id ? caso.nome : null });
        return json(guardados[i]);
      }
    }
    if (path === "/app/consultas/alvos/ja-consultados" && req.method() === "GET")
      return json({ grupos: [{ tipo: "email", identificador: params.get("termo"), lote_id: 30, consultado_em: "2026-12-01" }],
        encontrados: [{ tipo: "email", identificador: "outro@example.org", ver_url: "/app/consulta/lote/9" }] });
    if (path === base + "/alvos") {
      if (body.tipo === "processo") return json({
        tipo: "processo", valor: cnj, grupo: "buscar", preco, tribunal: "TJSP", custo_mensal_estimado: 2.3,
      });
      const empresa = body.tipo === "cnpj";
      return json({ id: empresa ? pj.id : marina.id, criada: true, tipo: body.tipo,
        desfazer: (Math.floor(Date.now() / 1000) + 900) + ".simulado",
        socios: empresa ? [
          { tipo: "PF", nome: "Roberto Alves Prado", documento_ou_mascara: "***.482.117-**" },
          { tipo: "PF", nome: "Lúcia Teles Moura", documento_ou_mascara: "***.903.556-**" },
          { tipo: "PJ", nome: "Holding Atlas LTDA", documento_ou_mascara: "00.000.000/0001-91" },
          ...(incluirExistente ? [{ tipo: "PJ", nome: "Sol LTDA", documento_ou_mascara: "00.000.000/E08G-12" }] : []),
        ] : [],
      }, 201);
    }
    if (path === base + "/alvos/" + marina.id && req.method() === "DELETE") return route.fulfill({ status: 204 });
    if (path.startsWith(base + "/alvos/lote")) {
      const salvo = path === base + "/alvos/lote";
      if (body.texto.startsWith("00000000000191")) return json({
        novos: [{ id: 79, tipo: "cnpj", valor: "00000000000191", criada: true }],
        existentes: body.texto.includes("00000000E08G12") ? [{ id: 80, tipo: "cnpj", valor: "00000000E08G12", criada: false }] : [],
        invalidos: [], sem_cadastro: [],
      });
      const itens = reconhecerLista(body.texto, { lote: true });
      const existentes = itens.filter(x => x.valor === cpf).map(x => ({ ...x, id: marina.id }));
      const novos = itens.filter(x => ["cpf", "cnpj"].includes(x.tipo) && x.valor !== cpf);
      return json({
        novos: salvo ? novos.map((x, i) => ({ ...x, id: i + 10, criada: true })) : novos, existentes,
        invalidos: itens.filter(x => x.erro).map(x => ({ ...x, motivo: x.erro })),
        sem_cadastro: itens.filter(x => x.tipo && !["cpf", "cnpj"].includes(x.tipo)),
      });
    }
    if (path === base + "/caso/48/pessoas") return json({ id: marina.id });
    if (path === pasta) {
      if (mudou) {
        preco = 8;
        mudou = false;
        return json({ ok: false, codigo: "preco_mudou", erro: "O preço mudou. Confirme de novo." }, 409);
      }
      return json({ ok: true, processo_ids: [5], pasta_url: "/app/processos", falhas: [] });
    }
    if (path === base + "/consultas") return json({ minimo: 10, precoNome: 2.5, referencia: "cliente:4",
      itens: itens.map(f => manutencao && f.chave === "confirmacao_veicular"
        ? { ...f, estado: "manutencao", disponivel: false } : f) });
    if (path.endsWith("/municipios-cartorio")) return json({ municipios: ["Campinas"] });
    if (path.endsWith("/cartorios-cartorio")) return json({ cartorios: [{ numero: 1, rotulo: "1º Registro de Imóveis" }] });
    const id = Number(path.split("/").at(-1));
    if (path.startsWith(base + "/ficha/")) return json(id === pj.id ? { p: pj } : dados.ficha[id]);
    if (path.startsWith(base + "/perfil/")) return json(dados.perfil[id] || dados.comEndereco);
    if (path.startsWith(base + "/catalogo/")) return json(id === pj.id ? dados.catalogo.PJ : dados.catalogoFicha);
    if (path === base + "/consultas/alvos") return json(req.postDataJSON().previa ? dados.alvos : dados.confirmada);
    // Não existe fallback para a rede. Qualquer POST de consulta é uma falha.
    erros.push(req.method() + " inesperado " + path);
    return route.abort();
  });
  const g = page.locator("dialog.gaveta[open]");
  const campo = g.locator("#alvoValor");
  const principal = g.locator(".alvoPrincipal");
  const botao = name => g.getByRole("button", { name, exact: true });
  const abrir = (valor = "", opcoes = {}) => page.evaluate(op => EstudioAlvos.abrir(op), { valor, caso, ...opcoes });
  const fechar = async () => {
    await g.locator('[data-a="close"]').click();
    await g.waitFor({ state: "detached" });
  };
  const dir = `${evidencias}/${width}x${height}-${tema}`;
  if (evidencias) mkdirSync(dir, { recursive: true });
  const foto = async (nome, painel = g) => {
    await page.evaluate(() => document.fonts.ready);
    assert.equal(await page.locator("dialog[open]").count(), 1, nome);
    assert.doesNotMatch(await painel.innerText(), / — | · |undefined|null|NaN/iu);
    assert.ok(await painel.evaluate(d => [d, ...d.querySelectorAll(".corpo,.pe,.alvoTela")].every(el =>
      el.scrollWidth <= el.clientWidth + 1) && [d, ...d.querySelectorAll(".corpo,.pe")].every(el =>
      el.getBoundingClientRect().bottom <= innerHeight + 1)), nome);
    const posicao = await painel.boundingBox();
    if (width === 390) assert.ok(Math.abs(posicao.y + posicao.height - height) < 1, nome);
    if (evidencias) {
      await page.mouse.move(0, 0);
      const salvar = sufixo => page.screenshot({ path: dir + "/" + nome + sufixo + ".png", animations: "disabled" });
      await salvar("");
      const corpo = painel.locator(".corpo");
      if (await corpo.evaluate(el => el.scrollHeight > el.clientHeight + 1)) {
        const pe = await painel.locator(".pe").boundingBox();
        await corpo.evaluate(el => el.scrollTop = el.scrollHeight);
        assert.deepEqual(await painel.locator(".pe").boundingBox(), pe, "Rodapé fixo");
        await salvar("-fim");
        await corpo.evaluate(el => el.scrollTop = 0);
      }
    }
  };
  const tipo = async (titulo, selo) => {
    assert.equal(await g.locator("h2").innerText(), titulo);
    assert.equal(await g.locator("[data-selo]").innerText(), selo);
  };
  await page.goto("http://localhost" + base + "#inicio");
  await page.waitForSelector(".goals");
  if (tema === "escuro") await page.click("#theme");
  await page.waitForFunction(() => window.EstudioAlvos !== undefined);
  await abrir();
  assert.equal(await g.locator(".alvoTipos button").count(), 8);
  assert.equal(await g.getAttribute("data-tamanho"), "medio");
  assert.ok(await g.locator(".etapas").isHidden());
  const caixa = await g.boundingBox();
  assert.equal(caixa.width, width === 390 ? width : 560);
  assert.ok(caixa.height <= (width === 390 ? height * .92 : height - 24) + 1);
  assert.equal(await g.locator(".alca").isVisible(), width === 390);
  assert.ok(await principal.isDisabled());
  await foto("01-vazio");
  await campo.fill("529.982.24");
  await foto("03-digitando");
  assert.match(await g.innerText(), /Faltam 3 Números/);
  await campo.fill("529.982.247-26");
  await foto("03-erro");
  assert.match(await g.innerText(), /O dígito final do CPF não confere. Confira os dois últimos números/);
  await campo.fill("21900000172");
  await foto("03-duvida");
  assert.equal(await g.locator(".alvoDuvida button").count(), 2);
  await g.locator('[data-tipo="telefone"]:visible').click();
  await tipo("Consultar Telefone", "Celular");
  await abrir("21900000172");
  await g.locator('[data-tipo="cpf"]:visible').click();
  await tipo("Adicionar Pessoa", "CPF");
  await abrir();
  await campo.fill(cpf);
  await tipo("Adicionar Pessoa", "CPF");
  await g.locator("#alvoNome").fill("Marina Teles Andrade");
  await botao("Adicionar Marina").waitFor();
  assert.equal(await g.locator(".alvoAvatar").innerText(), "MT");
  await conferirCor(g.locator(".alvoTag").last(), "var(--ok)");
  await foto("01-pessoa");
  const cartoes = g.locator(".alvoItens > div");
  assert.deepEqual(await cartoes.locator("strong").allTextContents(), ["Endereços", "Telefones", "Bens"]);
  assert.ok(await cartoes.evaluateAll(itens => itens.every(item =>
    item.offsetTop === itens[0].offsetTop && [...item.querySelectorAll("strong, small")].every(texto =>
      texto.scrollWidth <= texto.clientWidth + 1 && texto.offsetHeight <= parseFloat(getComputedStyle(texto).lineHeight) + 1
    )
  )), "Cartões em uma linha, com textos inteiros");
  assert.equal(posts(base + "/alvos").length, 0);
  await principal.click();
  await botao("Desfazer").waitFor();
  assert.deepEqual(posts(base + "/alvos")[0].body, { tipo: "cpf", valor: cpf, nome: marina.nome, caso_id: caso.id });
  assert.equal(await g.locator("[data-objetivo]").count(), 6);
  assert.equal(await g.locator(".gt h2").innerText(), "Ficha de Marina Adicionada");
  assert.equal(await g.getByRole("heading", { name: "O que quer saber?", exact: true }).count(), 1);
  await foto("06-pessoa");
  await botao("Desfazer").click();
  await botao("Fechar").waitFor();
  assert.ok(chamadas.some(c => c.method === "DELETE" && c.body.desfazer.endsWith(".simulado")));
  await foto("06-desfeito");
  await abrir(cpf, { caso: null });
  await botao("Escolher Caso").click();
  await botao(caso.nome).click();
  await botao("Adicionar Pessoa").click();
  await botao("Localizar").click();
  await g.locator("#direct").waitFor();
  assert.equal(await g.locator("h2").innerText(), "Onde Encontrar");
  await fechar();
  existe = true;
  await abrir(cpf);
  await botao("Abrir a Ficha").waitFor();
  await foto("03-existe");
  await g.locator("[data-ligar]").click();
  await g.getByText("Ficha ligada ao caso.").waitFor();
  assert.deepEqual(posts(base + "/caso/48/pessoas")[0].body, { pessoa: marina.id });
  existe = false;
  await abrir(cnpj);
  await tipo("Adicionar Empresa", "CNPJ");
  await botao("Adicionar Empresa").waitFor();
  await foto("01-empresa");
  await principal.click();
  await botao("Trazer os Sócios").waitFor();
  await g.locator("[data-nome]").filter({ hasText: /Atlas Comércio/ }).waitFor();
  assert.equal(await g.locator("[data-objetivo]").count(), 4);
  assert.equal(await g.getByRole("heading", { name: "O que quer saber?", exact: true }).count(), 1);
  assert.equal(await g.getByText("Em Parte", { exact: true }).count(), 2);
  await foto("06-empresa");
  const objetivos = await g.locator("[data-objetivo]").evaluateAll(itens =>
    itens.map(b => [b.offsetTop, getComputedStyle(b).flexDirection]));
  assert.equal(objetivos[0][0], objetivos[1][0]);
  assert.equal(objetivos[2][0], objetivos[3][0]);
  assert.ok(objetivos[0][0] < objetivos[2][0] && objetivos.every(o => o[1] === "row"));
  assert.ok(await g.locator(".alvoSocio").evaluateAll(socios => socios.every(socio =>
    [...socio.querySelectorAll("strong, small, .alvoTag")].every(el => {
      const { top, bottom } = el.getBoundingClientRect();
      const centro = socio.getBoundingClientRect().top + socio.offsetHeight / 2;
      return top < centro && centro < bottom;
    }))), "Nome, documento e selo ocupam a mesma linha");
  assert.ok(await g.locator(".corpo").evaluate(el => el.scrollHeight <= el.clientHeight + 1));
  await botao("Trazer os Sócios").click();
  const resultadoSocios = g.locator("[data-empresa] .alvoAviso.sucesso");
  assert.equal(await resultadoSocios.innerText(), "1 Ficha Nova de Empresa");
  assert.deepEqual(posts(base + "/alvos/lote")[0].body, { texto: "00000000000191", caso_id: caso.id });
  await foto("06-socios");
  incluirExistente = true;
  await abrir(cnpj);
  await botao("Adicionar Empresa").click();
  await botao("Trazer os Sócios").click();
  assert.equal(await resultadoSocios.innerText(), "1 Ficha Nova de Empresa\n1 Ficha de Empresa Já Existia");
  await abrir(cnj, { caso: null });
  await tipo("Adicionar Processo", "CNJ");
  await g.locator("[data-preco] input").waitFor();
  assert.match(await principal.innerText(), /Adicionar Processo, R\$\s*7,50/);
  assert.doesNotMatch(await g.innerText(), /Grátis/);
  assert.equal(posts(pasta).length, 0);
  assert.match(await g.locator(".pe .rodapePreco").innerText(), /Saldo Depois\s+R\$\s142,50/);
  await foto("01-processo");
  mudou = true;
  await principal.click();
  await g.getByText(/O preço mudou/).waitFor();
  assert.equal(posts(pasta).length, 1);
  assert.match(await principal.innerText(), /R\$\s*8,00/);
  await foto("01-processo-preco-alterado");
  await principal.click();
  await botao("Abrir Pasta").waitFor();
  assert.deepEqual(posts(pasta).map(x => x.body.preco_confirmado), [7.5, 8]);
  assert.equal(posts(pasta)[0].body.texto, cnj);
  assert.ok(posts(pasta)[0].body.pasta_nome);
  await foto("06-processo");
  const salvar = botao("Adicionar");
  const gravar = base + "/alvos/guardados";
  const email = "marina.teles@atlascomercio.com.br";
  await abrir(email.toUpperCase(), { caso: null });
  await tipo("Identificar E-mail", "E-mail");
  assert.match(await g.innerText(), /Pode levar ao trabalho/);
  assert.doesNotMatch(await g.innerText(), /ao trabalho dela|próxima entrega/);
  assert.equal(await salvar.isDisabled(), true);
  const motivos = g.locator(".alvoMotivo button");
  assert.deepEqual(await motivos.allTextContents(), ["Cobrança de Dívida", "Localizar Parte de Processo", "Análise de Risco", "Outro"]);
  await botao("Consultar E-mail").click();
  const anteriores = g.locator(".alvoHistorico a");
  await anteriores.first().waitFor();
  assert.equal(await anteriores.count(), 1);
  assert.equal(await anteriores.getAttribute("href"), "/app/consulta/lote/30");
  await g.locator("[data-apelido]").fill("Contato Comercial");
  await botao("Análise de Risco").click();
  assert.equal(await salvar.isEnabled(), true);
  assert.equal(posts(gravar).length, 0);
  await foto("01-email");
  await salvar.click();
  await botao("Desfazer").waitFor();
  assert.deepEqual(posts(gravar)[0].body, { tipo: "email", valor: email, apelido: "Contato Comercial", finalidade: "Análise de Risco" });
  await foto("07-email-salvo");
  await abrir(email, { caso: null });
  await botao("Outro").click();
  await salvar.click();
  await g.getByText("Alvo Já Adicionado", { exact: true }).waitFor();
  assert.equal(guardados.length, 1);
  assert.match(await g.locator(".alvoSalvo").innerText(), /Contato Comercial/);
  assert.equal(await botao("Desfazer").count(), 0);
  await foto("07-duplicata");
  await botao("Escolher Caso").click();
  await g.locator('[data-caso="1"]').click();
  await botao("Vincular ao Caso").click();
  await g.getByText("Alvo vinculado ao caso.").waitFor();
  assert.equal(guardados[0].caso_id, 48);
  await botao("Trocar").click();
  await g.locator('[data-caso="0"]').click();
  await botao("Desvincular do Caso").click();
  await g.getByText("Alvo desvinculado do caso.").waitFor();
  assert.equal(guardados[0].caso_id, null);
  await abrir("pessoa@example.org", { caso: { id: 49, nome: "Caso Antigo" } });
  await salvar.click();
  await g.getByText(/Este caso ainda não tem motivo/).waitFor();
  assert.ok(await salvar.isDisabled());
  await botao("Outro").click();
  await salvar.click();
  await botao("Desfazer").click();
  await g.getByText("Cadastro Desfeito").waitFor();
  assert.equal(guardados.length, 1);
  manutencao = true;
  await abrir("RIO2A18");
  await g.getByText(/Dono do Veículo está em manutenção/).waitFor();
  assert.ok(await salvar.isEnabled());
  assert.equal(await g.getByRole("button", { name: /Consultar Veículo/ }).count(), 0);
  assert.match(await g.innerText(), /RIO-2018/);
  await foto("01-placa-manutencao");
  manutencao = false;
  for (const [chave, valor, titulo, selo, consulta, pronto] of [
    ["placa", "RIO2A18", "Veículo", "Placa", "Veículo por Placa", "RIO2A18"],
    ["telefone", "(11) 98765-4321", "Telefone", "Celular", "Titular do Telefone", "(11) 98765-4321"],
    ["nome", "Paulo Andrade Rocha", "Nome", "Nome", "CPF pelo Nome", "Paulo Andrade Rocha"],
    ["imovel", "", "Imóvel", "", "Matrícula de Imóvel", "45.210"],
  ]) {
    await abrir(valor, { caso: null, tipo: chave === "imovel" ? "imovel" : undefined });
    const custo = chave === "imovel" ? "" : chave === "nome" ? ", R$ 2,50" : ", R$ 3,90";
    const consultar = botao("Consultar " + titulo + custo);
    await consultar.waitFor();
    const pe = g.locator(".pe .rodapePreco");
    assert.equal(await pe.locator("dd").first().innerText().then(t => t.replaceAll("\u00a0", " ")),
      chave === "imovel" ? "Depende dos Dados" : chave === "nome" ? "R$ 147,50" : "R$ 146,10");
    if (chave === "imovel") {
      const campos = g.locator(".alvoImovel select");
      await campos.nth(0).selectOption("SP");
      await campos.nth(1).selectOption("Campinas");
      await campos.nth(2).selectOption("1");
      await g.locator(".alvoImovel input").fill("45.210");
      assert.equal(await g.locator("h2").innerText(), "Consultar Imóvel");
      assert.equal(await g.locator("[data-matricula]").innerText(), "Matrícula");
      assert.equal(await g.locator(".alvoImovel label.completo").count(), 4);
    } else await tipo("Consultar " + titulo, selo);
    assert.doesNotMatch(await g.innerText(), /Grátis/);
    await foto("01-" + chave);
    assert.ok(await salvar.isDisabled());
    assert.ok(await consultar.isEnabled());
    await botao("Cobrança de Dívida").click();
    await g.locator("[data-apelido]").fill("Referência do Contrato");
    await foto("07-" + chave + "-motivo");
    await salvar.click();
    await botao("Desfazer").waitFor();
    const esperado = chave === "imovel" ? { valor: "45.210", uf: "SP", municipio: "Campinas", cartorio: "1" } :
      chave === "telefone" ? "11987654321" : valor;
    assert.deepEqual(posts(gravar).at(-1).body, {
      tipo: chave, valor: esperado, apelido: "Referência do Contrato", finalidade: "Cobrança de Dívida",
    });
    await consultar.waitFor();
    await foto("07-" + chave + "-salvo");
    await consultar.click();
    await g.locator("#direct").waitFor();
    assert.equal(await g.locator("h2").innerText(), consulta);
    assert.equal(await g.locator("#sp").inputValue(), pronto);
    assert.match(await g.innerText(), /Para que é esta consulta/);
    assert.equal(await g.locator("#sendOrder").isDisabled(), true);
    if (chave === "imovel") {
      await page.waitForFunction(() => document.querySelector("#registry").value === "1");
      assert.equal(await g.locator("#town").inputValue(), "Campinas");
    }
    await foto("01-" + chave + "-motivo");
    await fechar();
  }

  await abrir("ABC-1234");
  await botao("Consultar Veículo, R$ 3,90").waitFor();
  assert.ok(await g.locator(".alvoMotivo").isHidden());
  assert.ok(await salvar.isEnabled());
  await foto("07-no-caso");
  await salvar.click();
  await botao("Desfazer").waitFor();
  assert.deepEqual(posts(gravar).at(-1).body, { tipo: "placa", valor: "ABC1234", caso_id: 48 });
  assert.equal(guardados.at(-1).caso_id, caso.id);
  assert.match(await g.locator(".alvoSalvo").innerText(), /Cobrança Atlas/);
  await foto("07-adicionado-ao-caso");
  await botao("Desfazer").click();
  await g.getByText("Cadastro Desfeito").waitFor();
  assert.equal(guardados.some(a => a.valor === "ABC1234"), false);
  assert.equal(guardados.length, 5);
  assert.equal(chamadas.filter(c => c.path.startsWith(gravar + "/") && c.method === "DELETE").length, 2);
  await foto("07-desfeito");
  await fechar();

  await abrir("contato.muito.comprido.de.teste@empresa-de-dominio-longo.example.org", { caso: null });
  assert.ok(await g.locator(".alvoEmail b").evaluateAll(itens => itens.every(el => el.scrollWidth <= el.clientWidth + 1)));
  await fechar();

  const lote = base + "/alvos/lote", previa = lote + "/conferir";
  const gravados = posts(lote).length;
  const lista = [marina.documento, "21900000172", "529.982.247-26", "RIO2A18", cnpj].join("\n");
  await abrir();
  await g.locator("[data-varios]").click();
  const texto = g.locator("#alvoTexto");
  await texto.fill(lista);
  await foto("05-colar");
  assert.equal(posts(previa).length, 0);
  await botao("Conferir 5 Linhas").click();
  await botao("Adicionar 2").waitFor();
  assert.equal(posts(lote).length, gravados);
  assert.equal(posts(previa).at(-1).body.texto, lista);
  assert.match(await g.innerText(), /Também Vale Como Celular/);
  assert.match(await g.innerText(), /dois últimos números/);
  assert.deepEqual(await g.locator(".alvoResumo summary strong").allTextContents(), ["2", "1", "1", "1"]);
  await foto("05-conferir");
  await g.locator('[data-grupo="novos"] summary').click();
  await g.locator('[data-grupo="sem_cadastro"] summary').click();
  await foto("05-detalhes");
  await botao("Corrigir Lista").click();
  assert.equal(await texto.inputValue(), lista);
  const repetir = (n, separador) => texto.evaluate((el, { n, separador, cpf }) => {
    el.value = Array(n).fill(cpf).join(separador);
    el.dispatchEvent(new Event("input", { bubbles: true }));
  }, { n, separador, cpf });
  await repetir(501, "\n");
  assert.ok(await principal.isDisabled());
  assert.match(await g.innerText(), /Divida a lista/);
  await foto("05-limite");
  await repetir(501, ";");
  assert.ok(await principal.isDisabled());
  await repetir(500, "\n");
  assert.ok(await principal.isEnabled());
  assert.equal(posts(previa).length, 1);
  const arquivo = g.locator("#alvoArquivo");
  const csv = '\uFEFFNome;CPF/CNPJ;Observação\r\n"Nome, Composto";"21900000172";"Uma; nota"\r\nPessoa;' + cpf + ';""';
  await arquivo.setInputFiles({ name: "carteira.csv", mimeType: "text/csv", buffer: Buffer.from(csv) });
  await botao("Conferir 2 Linhas").waitFor();
  assert.equal(await texto.inputValue(), "21900000172\n" + cpf);
  await foto("05-csv");
  await arquivo.setInputFiles({ name: "alvos.txt", mimeType: "text/plain", buffer: Buffer.from(lista) });
  await botao("Conferir 5 Linhas").click();
  await botao("Adicionar 2").click();
  await botao("Concluir").waitFor();
  assert.equal(posts(lote).length, gravados + 1);
  assert.deepEqual(posts(lote).at(-1).body, { texto: lista, caso_id: caso.id });
  await foto("05-concluido");
  await botao("Concluir").click();
  await abrir();
  await campo.evaluate((el, texto) => {
    const clipboardData = new DataTransfer();
    clipboardData.setData("text/plain", texto);
    el.dispatchEvent(new ClipboardEvent("paste", { bubbles: true, cancelable: true, clipboardData }));
  }, lista);
  assert.equal(await texto.inputValue(), lista);
  await fechar();
  assert.deepEqual(erros, []);
  await page.close();
  console.log("Adicionar Alvo", width, tema, "OK");
}

try {
  for (const width of [1440, 390]) for (const tema of ["claro", "escuro"]) await cenario(width, tema);
} finally {
  await browser.close();
}
