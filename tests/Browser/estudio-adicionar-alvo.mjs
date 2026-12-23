import assert from "node:assert/strict";
import { mkdirSync, readFileSync } from "node:fs";
import { chromium } from "./Admin/playwright.mjs";
import { componentes, conferirCor } from "./estudio-componentes.mjs";
import { amostras } from "./estudio-amostras.mjs";
import { reconhecer, reconhecerLista } from "../../public/js/estudio-alvo.js";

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
  let existe = false, existeEmpresa = false, manutencao = false, mudou = false, preco = 7.5;
  let identidade = { disponivel: true, conhecida: false, automatica: true, preco: 0, na_cota: true };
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
    if (path === base + "/alvos/previa") {
      const alvo = reconhecer(body.valor);
      const tipo = alvo.ambiguo ? body.tipo || "cpf" : alvo.tipo;
      const valor = (alvo.ambiguo ? alvo.candidatos.find(c => c.tipo === tipo) : alvo).valor;
      if (["cpf", "cnpj"].includes(tipo) && (valor === cpf ? existe : valor === cnpj && existeEmpresa))
        return json({ tipo, existente: { ...(valor === cpf ? marina : pj), documento: valor, casos: 2 } });
      if (tipo === "cpf") return json({ tipo, existente: null, identidade: identidade });
      if (tipo === "cnpj") return json({ tipo, existente: null,
        empresa: { razao_social: "ATLAS COMERCIO LTDA", situacao_cadastral: "ATIVA", data_inicio_atividade: "2012-03-14" } });
      if (tipo === "nome") return json({ tipo, busca: { disponivel: true, preco: 2.5, na_cota: false } });
      return json({ tipo });
    }
    if (path === "/app/investigacao/identidade") {
      if (body.preco_confirmado === 0 && !identidade.automatica)
        return json({ message: "O preço mudou.", errors: { preco_confirmado: ["O preço mudou."] } }, 422);
      return json({ success: true, preco: body.preco_confirmado, cpf: body.documento, nome: "MARINA TELES ANDRADE",
        nascimento: "1988-07-22", mae: "ANA TELES", do_cache: false });
    }
    if (path === "/app/consultas/alvos/descobrir-nome") return json({ success: true, preco: 2.5, na_cota: false,
      selecao_token: "t".repeat(48), candidatos: [
        { documento: cpf, documento_formatado: "529.982.247-25", nome: "MARINA TELES ANDRADE", nascimento: "22/07/1988" },
        { documento: "11144477735", documento_formatado: "111.444.777-35", nome: "MARINA TELES", nascimento: "03/02/1975" },
      ] });
    if (path === base + "/novo") return json({ ...dados.caso, id: 61, nome: body.nome_pessoa || "Caso", reaberto: false });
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
  await page.goto("http://localhost" + base + "#inicio");
  await page.waitForSelector(".goals");
  if (tema === "escuro") await page.click("#theme");
  await page.waitForFunction(() => window.EstudioAlvos !== undefined);
  const pedidos = rota => posts(rota).map(c => c.body);

  // Novo Caso: vazio, CPF que a cota cobre, ficha criada e caso aberto.
  await page.evaluate(() => EstudioAlvos.abrir({ origem: "novo" }));
  assert.equal(await g.locator("h2").innerText(), "Novo Caso");
  assert.equal(await g.locator(".tipo").count(), 6);
  assert.equal(await g.getAttribute("data-tamanho"), "medio");
  assert.ok(await principal.isDisabled());
  assert.equal(await principal.innerText(), "Digite ou Cole o Dado");
  await foto("01-vazio");
  await campo.pressSequentially("529982247", { delay: 5 });
  assert.match(await g.locator(".rec").innerText(), /Faltam 2 Números para o CPF/);
  await campo.fill("529.982.247-26");
  await g.locator(".rec.erro").waitFor();
  await campo.fill(cpf);
  await g.locator(".auto.ok").waitFor();
  assert.deepEqual(pedidos("/app/investigacao/identidade").map(b => b.preco_confirmado), [0]);
  assert.equal(pedidos("/app/investigacao/identidade")[0].finalidade.length >= 10, true);
  assert.match(await g.innerText(), /Marina Teles Andrade[\s\S]*22\/07\/1988/);
  assert.equal(await principal.innerText(), "Criar Ficha e Abrir Caso");
  assert.match(await g.locator(".alvoCels").innerText(), /Pronta para Criar[\s\S]*R\$\s0,00/);
  await foto("02-cpf-na-cota");
  await principal.click();
  await g.locator(".ondeAparece").waitFor();
  // O nome segue como a fonte devolveu; a tela o mostra em Title Case.
  assert.deepEqual(pedidos(base + "/novo").at(-1), { documento: cpf, nome_pessoa: "MARINA TELES ANDRADE",
    finalidade: pedidos("/app/investigacao/identidade")[0].finalidade });
  assert.equal(pedidos(base + "/alvos").at(-1).nome, "MARINA TELES ANDRADE");
  assert.match(await g.locator(".ondeAparece").innerText(), /Pessoas[\s\S]*Busca do Início[\s\S]*Caso Novo, Já Aberto/);
  assert.equal(await g.locator(".pe").innerText(), "Completar Ficha\nAbrir o Caso");
  await foto("03-pronto");
  await fechar();

  // Sem cota: o preço aparece no botão e nada sai sem clique.
  identidade = { disponivel: true, conhecida: false, automatica: false, preco: 2.5, na_cota: false };
  await abrir();
  await campo.fill("111.444.777-35");
  const descobrir = g.locator("[data-atalho]");
  await descobrir.waitFor();
  assert.match(await descobrir.innerText(), /Descobrir Nome e Nascimento[\s\S]*R\$\s2,50/);
  assert.equal(pedidos("/app/investigacao/identidade").length, 1);
  assert.equal(await principal.innerText(), "Criar Ficha no Caso");
  await foto("04-cpf-com-preco");
  await descobrir.click();
  await g.locator(".auto.ok").waitFor();
  assert.equal(pedidos("/app/investigacao/identidade").at(-1).preco_confirmado, 2.5);
  assert.match(await g.locator(".alvoCels").innerText(), /R\$\s2,50/);
  await fechar();

  // Sem a ponte: nem busca, nem botão.
  identidade = { disponivel: false };
  await abrir("111.444.777-35");
  await g.locator("[data-campo=nome]").waitFor();
  assert.equal(await g.locator("[data-atalho]").count(), 0);
  await fechar();

  // Nome: homônimos, É Esta e o nome completo da busca.
  await page.evaluate(() => EstudioAlvos.abrir({ origem: "alvo" }));
  await campo.fill("Marina Teles");
  await g.locator("[data-atalho]").click();
  await g.locator(".cand").first().waitFor();
  assert.equal(await g.locator(".cand").count(), 2);
  assert.match(await g.locator(".rot.topo").first().innerText(), /2 Pessoas com Este Nome. Qual É\?/);
  assert.ok(await principal.isDisabled());
  await foto("05-homonimos");
  await g.locator('[data-escolher="0"]').click();
  assert.equal(await principal.innerText(), "Criar Ficha");
  await principal.click();
  await g.locator(".ondeAparece").waitFor();
  assert.deepEqual(pedidos(base + "/alvos").at(-1), { valor: cpf, tipo: "cpf", nome: "MARINA TELES ANDRADE", selecao_token: "t".repeat(48) });
  await fechar();

  // Já cadastrado: nada é criado de novo.
  existe = true;
  await abrir(cpf);
  await g.locator(".para").waitFor();
  assert.match(await g.locator(".rec").innerText(), /CPF que já está nas suas Pessoas/);
  assert.match(await g.innerText(), /Em 2 Casos/);
  assert.equal(await g.locator(".pe").innerText(), "Abrir Ficha\nPôr no Caso");
  await foto("06-ja-cadastrado");
  await fechar();
  existe = false;

  // Placa no caso: dados digitados viram o apelido do alvo guardado.
  await abrir("abc1d23");
  await g.locator("[data-campo=modelo]").fill("Onix Prata");
  assert.equal(await principal.innerText(), "Guardar Veículo no Caso");
  await principal.click();
  await g.locator(".ondeAparece").waitFor();
  assert.deepEqual(guardados.at(-1), { ...guardados.at(-1), tipo: "placa", apelido: "Onix Prata", caso_id: caso.id });
  assert.equal(await principal.innerText(), "Ver o Veículo");
  await foto("07-placa-no-caso");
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
  console.log("Gaveta única", width, tema, "OK");
}

try {
  for (const width of [1440, 390]) for (const tema of ["claro", "escuro"]) await cenario(width, tema);
} finally {
  await browser.close();
}
