import { larguras, temas } from "./cenarios.mjs";
import assert from "node:assert/strict";
import { mkdirSync, readFileSync } from "node:fs";
import { chromium } from "./Admin/playwright.mjs";
import { componentes, conferirCor } from "./estudio-componentes.mjs";
import { amostras } from "./estudio-amostras.mjs";
import { reconhecer, reconhecerLista } from "../../public/js/estudio-alvo.js";

const dados = amostras();
const base = "/app/investigacao/estudio";
const html = componentes(readFileSync("resources/views/autenticado/investigacao/estudio.blade.php", "utf8"))
  .replace(/{{.*?}}/g, "test").replace('data-saldo="test"', 'data-saldo="150"')
  // Conta sem motivo usado: a primeira ficha passa por Justificar. As seguintes lembram o que foi escolhido.
  .replace(/"usado":"[^"]*"/, '"usado":null');
const cpf = "52998224725", cnpj = "11222333000181", cnj = "00000018820248260019";
// As grátis do dia como o servidor devolve na prévia do CNPJ: com sobra e esgotadas.
const cnpjEsgotado = "04252011000110";
const gratis = { limite: 15, usados: 3, restantes: 12, sobram: 12, bloqueado: false, ilimitado: false };
const esgotou = "As 15 Consultas Grátis de Hoje Acabaram. Voltam Amanhã, ou Assine para Ilimitado.";
const marina = dados.busca.pessoas[0];
const caso = { id: 48, nome: "Cobrança Atlas" };
const outro = { id: 52, nome: "Contrato Lima" };
// Quadro societário como a ficha pública devolve: CPF mascarado, CNPJ inteiro e sócio no exterior.
const socios = [
  { nome: "ROBERTO ALVES PRADO", qualificacao: "Sócio-Administrador", tipo: "PF", documento: "***482117**" },
  { nome: "LÚCIA TELES MOURA", qualificacao: "Sócio", tipo: "PF", documento: "***903556**" },
  { nome: "HOLDING ATLAS PARTICIPAÇÕES LTDA", qualificacao: "Sócio", tipo: "PJ", documento: "00000000000191" },
  { nome: "JOHN SMITH", qualificacao: "Administrador Residente ou Domiciliado no Exterior", tipo: "estrangeiro", documento: null },
  { nome: "MARIA DAS GRAÇAS PRADO", qualificacao: "Sócio", tipo: "PF", documento: "***115208**" },
];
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
  const restrita = { estado: "restrita", estado_label: "Restrita", disponivel: false, pedir_acesso_url: "https://wa.me/5500012345678?text=Pedir%20acesso" };
  let buscaNome = { disponivel: true, preco: 2.5, na_cota: false };
  const guardados = [];
  let mesmoNome = [];
  let casosDaConta = [caso, outro, { id: 53, nome: "Busca Patrimonial Souza" }];
  let ultimo = 0;
  const itens = [
    ["registradores_matricula", "Visualizar Matrícula"], ["registradores_certidao", "Inteiro Teor"],
    ["titular_telefone", "Titular do Telefone"], ["busca_cpf_por_nome", "CPF pelo Nome"],
    ["confirmacao_veicular", "Veículo por Placa"], ["titular_email", "Titular do E-mail"],
  ].map(([chave, nome]) => ({ chave, nome, disponivel: true, estado: "disponivel", valor: 3.9, preco: "R$ 3,90" }));
  await page.route("**/*", async route => {
    const req = route.request();
    const { pathname: path, searchParams: params } = new URL(req.url());
    const json = (obj, status = 200) => route.fulfill({ json: obj, status });
    if (/^\/(js|css|images|binary_files)\//.test(path)) return route.fulfill({ path: "public" + path });
    if (path === base) return route.fulfill({ contentType: "text/html", body: html });
    if (path === "/favicon.ico") return route.abort();
    if (path === base + "/inicio") return json({ casos: [], voltar: [], mudancas: [], atalhos: {} });
    const body = req.postDataJSON();
    chamadas.push({ path, body, method: req.method() });
    if (path === base + "/lista") {
      if (params.get("modo") === "casos") return json({ casos: casosDaConta, paginas: 1 });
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
      const repetido = !body.outra && guardados.find(a => a.tipo === body.tipo && JSON.stringify(a.valor) === JSON.stringify(body.valor));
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
      if (req.method() === "GET") return json({ ...guardados[i], pessoa_id: null, finalidade: "Cobrança de Dívida", busca: buscaNome });
      if (path.endsWith("/cpf")) {
        if (body.cpf.replace(/\D/g, "") !== cpf) return json({ errors: { cpf: ["Confira o CPF. Os números não batem."] } }, 422);
        return json({ id: marina.id, criada: true, documento: cpf, nome: "Marina Teles", caso_id: guardados.splice(i, 1)[0].caso_id });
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
      if (tipo === "cnpj" && valor === cnpjEsgotado) return json({ tipo, existente: null, empresa: null, socios: null,
        gratis: { ...gratis, usados: 15, restantes: 0, sobram: 0, bloqueado: true, mensagem: esgotou } });
      if (tipo === "cnpj") return json({ tipo, existente: null, socios: { total: socios.length, itens: socios }, gratis,
        empresa: { razao_social: "ATLAS COMERCIO LTDA", situacao_cadastral: "ATIVA", data_inicio_atividade: "2012-03-14" } });
      if (tipo === "nome") return json({ tipo, busca: buscaNome, mesmo_nome: mesmoNome });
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
        // O complemento devolve o mesmo quadro da prévia, lido de novo na Receita.
        socios: empresa ? socios.map(x => ({ nome: x.nome, documento_ou_mascara: x.documento, tipo: x.tipo, qualificacao: x.qualificacao })) : [],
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
    if (path.endsWith("/municipios-cartorio")) {
      assert.equal(params.get("fonte"), "registradores_matricula");
      return json({ municipios: params.get("uf") === "SP" ? ["CAMPINAS", "SÃO JOSÉ DOS CAMPOS"] : ["VITÓRIA"] });
    }
    if (path.endsWith("/cartorios-cartorio")) return json({ cartorios: params.get("municipio") === "CAMPINAS"
      ? [1, 2, 3].map(n => ({ numero: n, rotulo: n + "º Registro de Imóveis de Campinas" }))
      : [{ numero: 1, rotulo: "Registro de Imóveis" }] });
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
  const continuar = () => botao("Continuar").click();
  const voltar = () => g.locator('[data-a="back"]').click();
  const etapa = nome => g.locator('.etapas:visible [aria-current="step"]').filter({ hasText: nome }).waitFor();
  const semEtapas = async () => assert.ok(await g.locator(".etapas").isHidden());
  // Prende o evento de Ver Ficha: aqui só interessa o que a gaveta manda para a ficha.
  const verFicha = async (acionar = () => botao("Ver Ficha").click()) => {
    await page.evaluate(() => document.addEventListener("estudio:ver-ficha", e => {
      e.stopImmediatePropagation();
      window.fichaVista = JSON.stringify(e.detail);
    }, { capture: true, once: true }));
    await acionar();
    await page.waitForFunction(() => window.fichaVista);
    return JSON.parse(await page.evaluate(() => {
      const vista = window.fichaVista;
      window.fichaVista = "";
      return vista;
    }));
  };
  const fechar = async () => {
    await g.locator('[data-a="close"]').click();
    await g.waitFor({ state: "detached" });
  };
  // Destacado sem ocupar a tela: uma linha no computador, duas no celular, título e botão sem quebrar.
  const blocoBaixo = async bloco => {
    const { altura, sobra } = await bloco.evaluate(el => ({ altura: el.offsetHeight,
      sobra: [el, ...el.querySelectorAll("*")].some(x => x.scrollWidth > x.clientWidth + 1 && getComputedStyle(x).display !== "inline") }));
    assert.ok(altura <= (width === 390 ? 142 : 100) && !sobra, `Bloco com ${altura} px`);
  };
  // Telas desta gaveta: texto de 14 px ou mais e rótulo, título e botão sem quebrar linha.
  const legivel = new Set(["01-vazio", "02-cpf-na-cota", "03-pronto", "04-cpf-com-preco", "06-ja-cadastrado", "07-placa-no-caso",
    "08-tipos-no-caso", "09-imovel", "10-imovel-guardado", "11-cnpj-socios", "12-cnpj-socios-todos", "13-cnpj-pronto",
    "14-email-titular", "15-email-consulta", "16-caso-linha", "17-trocar-caso", "18-outro-caso-pronto", "19-cnpj-esgotou",
    "20-quem", "21-justificar", "fn-1-criar", "fn-2-gaveta", "fn-3-quem", "fn-5-repetido"]);
  const problemasDeTexto = painel => painel.evaluate(d => {
    const ruins = [];
    const textos = el => {
      const w = document.createTreeWalker(el, NodeFilter.SHOW_TEXT);
      const lista = [];
      for (let n = w.nextNode(); n; n = w.nextNode()) if (n.textContent.trim()) lista.push(n);
      return lista;
    };
    for (const n of textos(d)) {
      const el = n.parentElement, r = el.getBoundingClientRect();
      if (r.width <= 1 || r.height <= 1 || !el.checkVisibility() || el.closest("option, .gavetaAviso")) continue;
      const tamanho = parseFloat(getComputedStyle(el).fontSize);
      if (tamanho < 14) ruins.push(tamanho + " px: " + n.textContent.trim().slice(0, 40));
    }
    const umaLinha = ".tipo, .rot, h2, h3, .onde .tx, .alvoPrincipal, .alvoSecundario, .cand b, .cand small, .linha b, " +
      ".linha small, .atalho b, .dado small, .auto span, .maisSocios, .alvoCels b, .alvoCels small, .lnk, .nomeP, .etapas li, .motivosConsulta b, .motivoCaso button, .centro .apoio";
    for (const el of d.querySelectorAll(umaLinha)) {
      if (!el.checkVisibility()) continue;
      const topos = new Set();
      for (const n of textos(el)) {
        const faixa = document.createRange();
        faixa.selectNodeContents(n);
        for (const q of faixa.getClientRects()) if (q.width > 0) topos.add(Math.round(q.top));
      }
      if (topos.size > 1) ruins.push("quebra: " + el.textContent.trim().replace(/\s+/g, " ").slice(0, 50));
    }
    return ruins;
  });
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
    if (legivel.has(nome)) assert.deepEqual(await problemasDeTexto(painel), [], nome);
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
  await page.waitForFunction(() => window.EstudioAlvos !== undefined);
  const pedidos = rota => posts(rota).map(c => c.body);

  // Já cadastrada e sem motivo: o clique leva a Justificar, e o Continuar de lá abre o caso.
  existe = true;
  await page.evaluate(() => EstudioAlvos.abrir({ origem: "novo", abrirCaso: d => { window.casoAberto = d.id; } }));
  await campo.fill(cpf);
  await botao("Abrir Caso com Esta Ficha").click();
  await etapa("Justificar");
  assert.equal(await g.locator(".etapas li").count(), 2);
  assert.equal(posts(base + "/novo").length, 0);
  await botao("Localizar Parte de Processo").click();
  await continuar();
  await g.waitFor({ state: "detached" });
  assert.equal(await page.evaluate(() => window.casoAberto), 61);
  assert.deepEqual(pedidos(base + "/novo"), [{ documento: cpf, finalidade: "Localizar Parte de Processo" }]);
  existe = false;
  await page.reload();
  await page.waitForSelector(".goals");
  await page.waitForFunction(() => window.EstudioAlvos !== undefined);
  if (tema === "escuro") await page.click("#theme");

  // Novo Caso: vazio, CPF que a cota cobre, ficha criada e caso aberto.
  await page.evaluate(() => EstudioAlvos.abrir({ origem: "novo" }));
  assert.equal(await g.locator("h2").innerText(), "Novo Caso");
  assert.equal(await g.locator(".tipo").count(), 6);
  // O Novo Caso não nasce de um imóvel: a grade dele fica com seis.
  assert.equal(await g.locator('.tipo[data-tipo="imovel"]').count(), 0);
  assert.equal(await g.getAttribute("data-tamanho"), "medio");
  assert.ok(await principal.isDisabled());
  assert.equal(await principal.innerText(), "Digite ou Cole o Dado");
  await foto("01-vazio");
  await campo.pressSequentially("529982247", { delay: 5 });
  assert.match(await g.locator(".rec").innerText(), /Faltam 2 Números para o CPF/);
  await campo.fill("529.982.247-26");
  await g.locator(".rec.erro").waitFor();
  await semEtapas();
  await campo.fill(cpf);
  await etapa("Quem");
  assert.deepEqual(await g.locator(".etapas li").allInnerTexts(), ["Quem", "Justificar", "Conferir"]);
  assert.equal(await g.locator(".motivoCaso, [data-campo], .alvoCels").count(), 0);
  await foto("20-quem");
  // Enter aciona o botão da etapa. Sem motivo, nada é buscado.
  await campo.press("Enter");
  await etapa("Justificar");
  assert.equal(await g.locator(".kick").innerText(), "Para 529.982.247-25");
  assert.ok(await campo.isHidden());
  assert.ok(await g.locator(".alvoIlus").isHidden());
  assert.ok(await principal.isDisabled());
  // Outro só avança com o texto mínimo, e voltar preserva o CPF e o que foi escrito.
  await botao("Outro").click();
  const outroMotivo = g.locator("#motivoOutro");
  await outroMotivo.fill("Curto");
  assert.ok(await principal.isDisabled());
  await voltar();
  await etapa("Quem");
  assert.equal(await campo.inputValue(), "529.982.247-25");
  assert.equal(await g.locator(".kick").innerText(), "Comece por uma Pessoa ou Alvo");
  await continuar();
  assert.equal(await outroMotivo.inputValue(), "Curto");
  await outroMotivo.fill("Conferir os dados do contrato");
  assert.ok(await principal.isEnabled());
  await botao("Cobrança de Dívida").click();
  assert.ok(await outroMotivo.isHidden());
  assert.equal(posts("/app/investigacao/identidade").length, 0);
  await foto("21-justificar");
  await continuar();
  await etapa("Conferir");
  await g.locator(".auto.ok").waitFor();
  assert.match(await g.locator(".motivoCaso").innerText(), /Cobrança de Dívida[\s\S]*Trocar/);
  assert.deepEqual(pedidos("/app/investigacao/identidade").map(b => b.preco_confirmado), [0]);
  assert.equal(pedidos("/app/investigacao/identidade")[0].finalidade, "Cobrança de Dívida");
  assert.match(await g.innerText(), /Marina Teles Andrade[\s\S]*22\/07\/1988/);
  assert.equal(await principal.innerText(), "Criar Ficha e Abrir Caso");
  assert.match(await g.locator(".alvoCels").innerText(), /Pronta para Criar[\s\S]*R\$\s0,00/);
  await foto("02-cpf-na-cota");
  // Trocar o motivo e ir até Quem não refaz a busca nem perde o que foi achado.
  await g.locator("[data-trocar-motivo]").click();
  await botao("Análise de Risco").click();
  await continuar();
  await etapa("Conferir");
  await voltar();
  await etapa("Justificar");
  await voltar();
  await etapa("Quem");
  await continuar();
  await etapa("Conferir");
  assert.match(await g.innerText(), /Análise de Risco[\s\S]*Marina Teles Andrade/);
  assert.equal(posts("/app/investigacao/identidade").length, 1);
  await principal.click();
  await g.locator(".ondeAparece").waitFor();
  // O nome segue como a fonte devolveu; a tela o mostra em Title Case.
  assert.deepEqual(pedidos(base + "/novo").at(-1), { documento: cpf, nome_pessoa: "MARINA TELES ANDRADE",
    finalidade: "Análise de Risco" });
  assert.equal(pedidos(base + "/alvos").at(-1).nome, "MARINA TELES ANDRADE");
  assert.match(await g.locator(".ondeAparece").innerText(), /Pessoas[\s\S]*Busca do Início[\s\S]*Caso Novo, Já Aberto/);
  assert.equal(await g.locator(".pe").innerText(), "Abrir o Caso\nVer Ficha");
  await semEtapas();
  await foto("03-pronto");
  assert.deepEqual(await verFicha(), { id: marina.id, nome: "Marina Teles Andrade", documento: cpf, casoId: 61 });
  await fechar();

  // Sem cota: o preço aparece no botão e nada sai sem clique.
  identidade = { disponivel: true, conhecida: false, automatica: false, preco: 2.5, na_cota: false };
  await abrir();
  await campo.fill("111.444.777-35");
  // O motivo lembrado pula Justificar, e a seta volta direto para Quem.
  await continuar();
  await etapa("Conferir");
  assert.equal(await g.locator(".etapas li.feito").count(), 2);
  await voltar();
  await etapa("Quem");
  await continuar();
  const descobrir = g.locator("[data-atalho]");
  await descobrir.waitFor();
  assert.equal(await descobrir.innerText(), "Encontrar Dados");
  assert.match(await g.locator(".buscaFicha").innerText(), /Só Tem o CPF\?[\s\S]*R\$\s2,50[\s\S]*Achamos nome e nascimento pelo CPF\.[\s\S]*Encontrar Dados/);
  assert.ok((await descobrir.boundingBox()).height >= 48, "O botão de preencher tem altura de toque");
  assert.equal(pedidos("/app/investigacao/identidade").length, 1);
  assert.equal(await principal.innerText(), "Criar Ficha no Caso");
  await blocoBaixo(g.locator(".buscaFicha"));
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

  // Conta sem a busca: o mesmo bloco, com o WhatsApp no lugar do botão, em Conferir. O preço não aparece.
  const pedirAcesso = async (tipo, texto) => {
    await page.evaluate(() => EstudioAlvos.abrir({ origem: "alvo" }));
    await campo.fill(texto);
    await continuar();
    const bloco = g.locator(".buscaFicha.fechada"), zap = bloco.getByRole("link", { name: "Pedir Acesso pelo WhatsApp" });
    await zap.waitFor();
    assert.equal(await zap.getAttribute("href"), restrita.pedir_acesso_url);
    assert.ok((await zap.boundingBox()).height >= 48);
    await blocoBaixo(bloco);
    assert.match(await bloco.innerText(), tipo === "cpf" ? /Só Tem o CPF\?/ : /Não Sabe o CPF\?/);
    assert.doesNotMatch(await bloco.innerText(), /R\$/);
    assert.equal(await g.locator("[data-atalho]").count(), 0);
    assert.equal(await zap.locator("path").first().evaluate(el => getComputedStyle(el).strokeWidth), "1.3px");
    await foto("04-restrita-" + tipo);
    await fechar();
  };
  identidade = buscaNome = restrita;
  await pedirAcesso("cpf", "111.444.777-35");
  await pedirAcesso("nome", "Marina Teles");
  identidade = { disponivel: false };
  buscaNome = { disponivel: true, preco: 2.5, na_cota: false };

  // Nome: homônimos, Escolher e o nome completo da busca.
  await page.evaluate(() => EstudioAlvos.abrir({ origem: "alvo" }));
  await campo.fill("Marina Teles");
  await etapa("Quem");
  await continuar();
  await g.locator("[data-atalho]").waitFor();
  assert.match(await g.locator(".buscaFicha").innerText(), /Não Sabe o CPF\?[\s\S]*R\$\s2,50[\s\S]*Achamos CPF e nascimento pelo nome\.[\s\S]*Encontrar Dados/);
  await blocoBaixo(g.locator(".buscaFicha"));
  await foto("04-nome-com-preco");
  await g.locator("[data-atalho]").click();
  await g.locator(".cand").first().waitFor();
  assert.equal(await g.locator(".cand").count(), 2);
  assert.match(await g.locator(".rot.topo").first().innerText(), /2 Pessoas com Este Nome. Qual É\?/);
  // Nenhuma é a pessoa: a lista sai, o CPF pode ser digitado e nada é buscado nem cobrado de novo.
  assert.equal(await principal.innerText(), "Nenhuma Destas");
  assert.match(await g.locator(".cand").first().innerText(), /CPF 529\.982\.247-25\s+\d{2}\/\d{2}\/\d{4}, \d+ anos\s+Escolher/);
  await foto("05-homonimos");
  const buscasNome = posts("/app/consultas/alvos/descobrir-nome").length;
  await principal.click();
  await g.locator(".cand").first().waitFor({ state: "detached" });
  assert.equal(await g.locator("[data-atalho]").count(), 0);
  assert.equal(await principal.innerText(), "Criar Ficha sem CPF");
  assert.ok(await principal.isEnabled());
  await foto("05-nenhuma-destas");
  await g.locator("[data-campo=cpf]").fill("111.444.777-35");
  assert.equal(await principal.innerText(), "Criar Ficha");
  assert.ok(await principal.isEnabled());
  assert.equal(posts("/app/consultas/alvos/descobrir-nome").length, buscasNome);
  await fechar();
  await page.evaluate(() => EstudioAlvos.abrir({ origem: "alvo" }));
  await campo.fill("Marina Teles");
  await continuar();
  await g.locator("[data-atalho]").click();
  await g.locator(".cand").first().waitFor();
  await g.locator('[data-escolher="0"]').click();
  assert.equal(await principal.innerText(), "Criar Ficha");
  await principal.click();
  await g.locator(".ondeAparece").waitFor();
  assert.deepEqual(pedidos(base + "/alvos").at(-1), { valor: cpf, tipo: "cpf", nome: "MARINA TELES ANDRADE", selecao_token: "t".repeat(48) });
  await fechar();

  // O tipo escolhido na grade mascara a cada tecla e mantém o teclado certo.
  for (const [tipo, teclas, passos, modo] of [
    ["cpf", "5299", "529.9", "numeric"], ["cnpj", "112223330", "11.222.333/0", "numeric"],
    ["telefone", "11912345678", "(11) 91234-5678", "tel"], ["placa", "abc1234", "ABC-1234", "text"],
  ]) {
    await page.evaluate(() => EstudioAlvos.abrir({ origem: "alvo" }));
    await g.locator(`[data-tipo="${tipo}"]`).click();
    await campo.pressSequentially(teclas);
    assert.equal(await campo.inputValue(), passos);
    assert.equal(await campo.evaluate(el => el.inputMode), modo);
    if (tipo === "cpf") {
      await campo.press("Backspace");
      await campo.press("Backspace");
      assert.equal(await campo.inputValue(), "529");
      assert.match(await g.locator("[data-rec]").innerText(), /Faltam 8 Números para o CPF/);
    }
    if (tipo === "cnpj") assert.match(await g.locator("[data-rec]").innerText(), /Faltam 5 Números para o CNPJ/);
    await foto("mascara-" + tipo);
    await fechar();
  }

  // Ficha só com o nome: nasce sem CPF e completa a Identidade na gaveta ou na página.
  const rotaNome = base + "/alvos/guardados";
  const criarSoNome = async () => {
    await page.evaluate(() => EstudioAlvos.abrir({ origem: "alvo" }));
    await campo.fill("Marina Teles");
    await etapa("Quem");
  };
  // O teclado do iPhone, simulado, com a caixa da gaveta depois de ela se acomodar.
  const caixaGaveta = () => g.evaluate(el => { const r = el.getBoundingClientRect(); return [Math.round(r.bottom), Math.round(r.height), el.classList.contains("alvoCompacto")]; });
  const tecladoGaveta = async altura => {
    await page.evaluate(h => {
      delete visualViewport.height;
      if (h) Object.defineProperty(visualViewport, "height", { configurable: true, get: () => innerHeight - h });
      visualViewport.dispatchEvent(new Event("resize"));
    }, altura);
    await page.waitForTimeout(250);
  };
  await criarSoNome();
  // No campo do topo a gaveta sobe com o botão. Sem o foco ela volta, mesmo que o iPhone não avise.
  if (width === 390) {
    const normal = await caixaGaveta();
    await campo.focus();
    await tecladoGaveta(420);
    assert.ok((await caixaGaveta())[0] < normal[0] - 400);
    await page.evaluate(() => document.activeElement.blur());
    await page.waitForTimeout(250);
    assert.deepEqual(await caixaGaveta(), normal);
    await tecladoGaveta(0);
  }
  await continuar();
  await g.locator("[data-atalho]").waitFor();
  assert.equal(await principal.innerText(), "Criar Ficha sem CPF");
  await foto("fn-1-criar");
  await principal.click();
  await g.locator(".ondeAparece").waitFor();
  assert.match(await g.innerText(), /Ficha Criada/);
  assert.equal(await principal.innerText(), "Ver Ficha");
  await principal.click();
  const areaNome = g.locator(".fichaNome");
  await areaNome.locator("#fnCpf").waitFor();
  assert.match(await areaNome.innerText(), /Sem CPF[\s\S]*Identidade[\s\S]*Não Sabe o CPF\?[\s\S]*Já Sabe o CPF\?[\s\S]*Falta Consultar/);
  assert.equal(await areaNome.locator(".fnFaltas .dado").count(), 8);
  await blocoBaixo(areaNome.locator(".buscaFicha"));
  const alinhado = async raiz => {
    const [a, n, b] = await Promise.all([raiz.locator("#fnCpf"), raiz.locator("#fnNasc"), raiz.locator(".fnCpf button")].map(x => x.boundingBox()));
    const juntos = width === 390 ? [a, n] : [a, n, b];
    assert.ok(juntos.every(x => Math.abs(x.y - a.y) < 1 && Math.abs(x.height - a.height) < 1), "Desalinhados " + JSON.stringify(juntos));
    assert.ok(Math.abs(a.width - n.width) < 1 && Math.abs(b.height - a.height) < 1);
    assert.equal(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth), true);
  };
  await alinhado(areaNome);
  assert.ok(await principal.isDisabled());
  await foto("fn-2-gaveta");
  // No meio da ficha o iPhone rola sozinho até o campo: a gaveta não muda com o teclado.
  if (width === 390) {
    const normal = await caixaGaveta();
    // Página longa atrás da gaveta: o Safari a desloca com o teclado, e ela volta para onde estava.
    await page.evaluate(() => {
      document.body.insertAdjacentHTML("beforeend", '<div id="longa" style="position:absolute;top:0;width:1px;height:4000px"></div>');
      window.scrollTo({ top: 300, behavior: "instant" });
    });
    for (const id of ["#fnCpf", "#fnNasc"]) {
      const y = await page.evaluate(() => scrollY);
      assert.ok(y > 0);
      await areaNome.locator(id).focus();
      await tecladoGaveta(420);
      assert.deepEqual(await caixaGaveta(), normal);
      await page.evaluate(() => window.scrollBy({ top: 200, behavior: "instant" }));
      await page.evaluate(() => document.activeElement.blur());
      await tecladoGaveta(0);
      await page.waitForTimeout(200);
      assert.deepEqual(await caixaGaveta(), normal);
      assert.equal(await page.evaluate(() => scrollY), y);
    }
    await page.evaluate(() => {
      document.querySelector("#longa").remove();
      window.scrollTo({ top: 0, behavior: "instant" });
    });
  }
  await areaNome.locator("#fnCpf").fill("52998224726");
  assert.equal(await areaNome.locator("#fnCpf").inputValue(), "529.982.247-26");
  await areaNome.locator(".fnCpf button").click();
  await areaNome.getByText("Os números não batem").waitFor();
  // O nascimento separa os homônimos sem ninguém escolher entre dois.
  await areaNome.locator("#fnNasc").fill("03021975");
  assert.equal(await areaNome.locator("#fnNasc").inputValue(), "03/02/1975");
  await areaNome.locator("[data-atalho]").click();
  await areaNome.locator(".cand").first().waitFor();
  assert.equal(await areaNome.locator(".cand").count(), 1);
  await principal.click();
  await areaNome.locator("#fnNasc").fill("");
  await areaNome.locator("[data-atalho]").click();
  await areaNome.locator(".cand").first().waitFor();
  assert.equal(await areaNome.locator(".cand").count(), 2);
  assert.equal(pedidos("/app/consultas/alvos/descobrir-nome").at(-1).finalidade, "Cobrança de Dívida");
  assert.equal(await principal.innerText(), "Nenhuma Destas");
  await foto("fn-3-quem");
  await principal.click();
  await areaNome.locator("#fnCpf").waitFor();
  await fechar();

  // A mesma ficha em página, com a busca bloqueada e depois o CPF digitado.
  buscaNome = restrita;
  await page.evaluate(id => { location.hash = "#nome/" + id; }, guardados.at(-1).id);
  const paginaNome = page.locator(".fnPagina");
  await paginaNome.locator("#fnCpf").waitFor();
  assert.match(await paginaNome.innerText(), /Marina Teles[\s\S]*Sem CPF[\s\S]*Identidade[\s\S]*Pedir Acesso/);
  await alinhado(paginaNome);
  assert.equal(await page.locator("dialog[open]").count(), 0);
  assert.deepEqual(await problemasDeTexto(paginaNome), []);
  if (process.env.EVIDENCIAS_DIR) await page.screenshot({ path: `${process.env.EVIDENCIAS_DIR}/fn-4-pagina-${width}-${tema}.png`, fullPage: true });
  // O teclado do iPhone, simulado: a barra sai da frente e, ao fechar, a página volta para o lugar.
  if (width === 390) {
    const teclado = altura => page.evaluate(h => {
      window.voltas ??= (() => {
        const v = [], rolar = window.scrollTo.bind(window);
        window.scrollTo = (...a) => (v.push(a.join()), rolar(...a));
        return v;
      })();
      Object.defineProperty(visualViewport, "height", { configurable: true, get: () => innerHeight - h });
      visualViewport.dispatchEvent(new Event("resize"));
      return window.voltas.length;
    }, altura);
    const barra = paginaNome.locator(".pfActions");
    assert.ok(await barra.isVisible());
    assert.equal(await teclado(340), 0);
    assert.ok(await barra.isHidden());
    assert.ok(await teclado(0) > 0);
    assert.ok(await barra.isVisible());
    await page.waitForTimeout(350);
    assert.equal(await page.evaluate(() => { delete visualViewport.height; return window.voltas.at(-1); }), "0,0");
  }
  buscaNome = { disponivel: true, preco: 2.5, na_cota: false };

  // Nome repetido: avisa antes, e o homônimo segue com um clique.
  mesmoNome = [{ alvo: guardados.at(-1).id, nome: "Marina Teles", documento: null, caso_nome: caso.nome }];
  await criarSoNome();
  await g.getByText("Já Existe uma Ficha com Este Nome").waitFor();
  assert.equal(await g.locator(".pe").innerText(), "É Outra Pessoa\nVer Ficha");
  await foto("fn-5-repetido");
  await g.locator(".pe").getByText("É Outra Pessoa").click();
  await etapa("Conferir");
  await principal.click();
  await g.locator(".ondeAparece").waitFor();
  assert.equal(pedidos(rotaNome).at(-1).outra, true);
  await principal.click();
  await areaNome.locator("#fnCpf").fill(cpf);
  await areaNome.locator("#fnNasc").fill("22071988");
  assert.deepEqual(await verFicha(() => areaNome.locator(".fnCpf button").click()),
    { id: marina.id, nome: "Marina Teles", documento: cpf, casoId: null });
  assert.equal(pedidos(rotaNome + "/" + ultimo + "/cpf").at(-1).cpf, "529.982.247-25");
  assert.equal(pedidos(rotaNome + "/" + ultimo + "/cpf").at(-1).nascimento, "22/07/1988");
  mesmoNome = [];
  await page.evaluate(() => { EstudioGaveta.fechar(); location.hash = "#inicio"; });
  await g.waitFor({ state: "detached" });

  // Já cadastrado: nada é criado de novo.
  existe = true;
  await abrir(cpf);
  await g.locator(".para").waitFor();
  assert.match(await g.locator(".rec").innerText(), /CPF que já está nas suas Pessoas/);
  assert.match(await g.innerText(), /Em 2 Casos/);
  assert.equal(await g.locator(".pe").innerText(), "Ver Ficha\nPôr no Caso");
  await semEtapas();
  await foto("06-ja-cadastrado");
  assert.deepEqual(await verFicha(), { id: marina.id, nome: "Marina Teles Andrade", documento: cpf });
  await fechar();
  existe = false;

  // Placa no caso: dados digitados viram o apelido do alvo guardado.
  await abrir("abc1d23");
  await g.locator("[data-campo=modelo]").fill("Onix Prata");
  await etapa("Conferir");
  assert.equal(await principal.innerText(), "Guardar Veículo no Caso");
  await principal.click();
  await g.locator(".ondeAparece").waitFor();
  assert.deepEqual(guardados.at(-1), { ...guardados.at(-1), tipo: "placa", apelido: "Onix Prata", caso_id: caso.id });
  assert.equal(await principal.innerText(), "Ver o Veículo");
  await foto("07-placa-no-caso");
  await fechar();

  // Imóvel na grade: quatro em cima, três embaixo, sem sobra.
  await abrir();
  assert.equal(await g.locator(".tipo").count(), 7);
  const caixas = await g.locator(".tipo").evaluateAll(els => els.map(el => el.getBoundingClientRect().toJSON()));
  const topo = caixas.map(c => Math.round(c.top));
  assert.equal(new Set(topo.slice(0, 4)).size, 1);
  assert.equal(new Set(topo.slice(4)).size, 1);
  assert.ok(topo[4] > topo[0]);
  assert.ok(Math.abs(caixas[3].right - caixas[6].right) <= 1 && Math.abs(caixas[0].left - caixas[4].left) <= 1);
  assert.deepEqual(await g.locator(".tipo").allInnerTexts(), ["CPF", "CNPJ", "Placa", "Imóvel", "Telefone", "E-mail", "Só o Nome"]);
  await foto("08-tipos-no-caso");
  await g.locator('[data-tipo="imovel"]').click();
  assert.equal(await g.locator('label[for="alvoValor"]').innerText(), "Matrícula do Imóvel");
  assert.equal(await campo.getAttribute("placeholder"), "Número da Matrícula");
  assert.match(await g.locator(".rec").innerText(), /Digite a Matrícula\./);
  await campo.pressSequentially("45.210", { delay: 5 });
  assert.match(await g.locator(".rec").innerText(), /Reconhecido: Matrícula/);
  await continuar();
  assert.equal(await g.locator(".kick").innerText(), "Para Matrícula 45.210");
  assert.match(await g.innerText(), /Onde Está Registrado/);
  assert.ok(await principal.isDisabled());
  assert.equal(await principal.innerText(), "Guardar Imóvel no Caso");
  assert.match(await g.locator(".alvoCels").innerText(), /Imóvel[\s\S]*Faltam 3 Dados/);
  assert.ok(await g.locator("#imCidade").isDisabled());
  await g.locator("#imUf").selectOption("SP");
  await g.locator('#imCidade option[value="CAMPINAS"]').waitFor({ state: "attached" });
  assert.equal(await g.locator("#imCidade option").nth(1).innerText(), "Campinas");
  await g.locator("#imCidade").selectOption("CAMPINAS");
  await g.locator('#imCartorio option[value="2"]').waitFor({ state: "attached" });
  await g.locator("#imCartorio").selectOption("2");
  await g.locator('[data-campo="apelido"]').fill("Apartamento da Rua Sete");
  assert.match(await g.locator(".alvoCels").innerText(), /Pronto para Guardar/);
  assert.equal(await campo.inputValue(), "45.210");
  await foto("09-imovel");
  await principal.click();
  await g.locator(".ondeAparece").waitFor();
  assert.deepEqual(pedidos(base + "/alvos/guardados").at(-1), {
    tipo: "imovel", valor: { uf: "SP", municipio: "CAMPINAS", cartorio: 2, valor: "45.210" },
    apelido: "Apartamento da Rua Sete", caso_id: caso.id, finalidade: pedidos(base + "/alvos/guardados").at(-1).finalidade,
  });
  assert.ok(pedidos(base + "/alvos/guardados").at(-1).finalidade.length >= 10);
  assert.equal(await g.locator(".centro h3").innerText(), "Imóvel Guardado");
  assert.equal(await g.locator(".nomeP").innerText(), "Matrícula 45.210");
  assert.equal(await g.locator(".centro .apoio").innerText(), "2º RI de Campinas, SP");
  assert.match(await g.locator(".ondeAparece").innerText(), /Pessoas, Outros Alvos[\s\S]*Caso Cobrança Atlas/);
  assert.equal(await principal.innerText(), "Ver o Imóvel");
  await foto("10-imovel-guardado");
  await fechar();
  // Uma cidade com um cartório só já vem com ele.
  await abrir("", { tipo: "imovel" });
  await campo.fill("1.234");
  await continuar();
  await g.locator("#imUf").selectOption("ES");
  await g.locator('#imCidade option[value="VITÓRIA"]').waitFor({ state: "attached" });
  await g.locator("#imCidade").selectOption("VITÓRIA");
  await g.locator("#imCartorio:not([disabled])").waitFor();
  assert.equal(await g.locator("#imCartorio").inputValue(), "1");
  assert.ok(await principal.isEnabled());
  await fechar();

  // CNPJ: os sócios da ficha pública aparecem na hora e vêm junto, sem custo.
  await abrir(cnpj);
  await g.locator(".socios").waitFor();
  await semEtapas();
  assert.equal(await g.locator(".motivoCaso").count(), 0);
  // O selo leva as grátis usadas sobre o total; a barra do rodapé, as usadas depois desta (24/12/2026).
  const selo = l => l.locator(".seloConsumo").evaluate(s => [...s.querySelectorAll(".seloPalavra, .seloApoio")].map(c => c.textContent).join(" "));
  assert.equal(await g.locator(".socios + .auto > span:not(.seloConsumo)").innerText(), "Vêm Junto para a Ficha");
  assert.equal(await selo(g.locator(".socios + .auto")), "Grátis 3/15");
  assert.equal(await g.locator(".precoConsumoTopo").innerText(), "Grátis Depois Desta\n3 de 15 Usadas");
  assert.equal(await g.locator(".alvoNota").count(), 0);
  assert.match(await g.locator(".rot.topo", { hasText: "Sócios" }).innerText(), /^5 Sócios na Receita Federal$/);
  assert.equal(await g.locator(".socios .cand").count(), 3);
  assert.deepEqual((await g.locator(".socios .cand").first().innerText()).split("\n").map(t => t.trim()).filter(Boolean),
    ["RP", "Roberto Alves Prado", "Sócio-Administrador", "CPF ***.482.117-**"]);
  assert.match(await g.locator(".socios .cand").nth(2).innerText(), /CNPJ 00\.000\.000\/0001-91/);
  assert.equal(await g.locator("[data-mais-socios]").innerText(), "Ver Mais 2");
  assert.equal(await principal.innerText(), "Criar Ficha no Caso");
  await foto("11-cnpj-socios");
  await g.locator("[data-mais-socios]").click();
  assert.equal(await g.locator(".socios .cand").count(), 5);
  assert.equal(await g.locator("[data-mais-socios]").count(), 0);
  await foto("12-cnpj-socios-todos");
  await principal.click();
  await g.locator(".ondeAparece").waitFor();
  assert.match(await g.locator(".ondeAparece").innerText(), /Pessoas[\s\S]*Busca do Início[\s\S]*5 Sócios na Ficha[\s\S]*Caso Cobrança Atlas/);
  // O cadastro continua igual: a gaveta não manda sócio nenhum para gravar.
  assert.deepEqual(pedidos(base + "/alvos").at(-1), { valor: cnpj, tipo: "cnpj", nome: "ATLAS COMERCIO LTDA", caso_id: caso.id });
  await foto("13-cnpj-pronto");
  await fechar();

  // As grátis do dia acabaram: a prévia não busca, avisa e a ficha ainda entra pelo CNPJ digitado.
  await abrir(cnpjEsgotado);
  await g.locator(".alvoAviso").waitFor();
  assert.equal(await g.locator(".alvoAviso").innerText(), esgotou);
  assert.equal(await selo(g.locator(".alvoUnica .faixaConsumo")), "Grátis Volta Amanhã");
  assert.equal(await g.locator(".alvoUnica .faixaConsumo .seloConsumo.seloAcabou").count(), 1);
  assert.equal(await g.locator(".alvoUnica .faixaConsumo a").innerText(), "Assinar para Ilimitado");
  assert.equal(await g.locator('.faixaConsumo a').getAttribute("href"), "/app/planos?estudio=1");
  assert.equal(await g.locator(".dado .falta").innerText(), "A Busca Grátis Volta Amanhã");
  assert.equal(await g.locator(".precoConsumoTopo").innerText(), "Grátis Depois Desta\n15 de 15 Usadas");
  assert.ok(await principal.isEnabled());
  await foto("19-cnpj-esgotou");
  await fechar();

  // E-mail: o titular é descoberto pela consulta do catálogo, com o preço no botão.
  await abrir("Ana.Souza@Exemplo.com.br");
  const titular = g.locator("[data-atalho]");
  await titular.waitFor();
  assert.match(await titular.innerText(), /Descobrir o Titular[\s\S]*Abre a consulta do e-mail[\s\S]*R\$\s3,90/);
  assert.equal(await principal.innerText(), "Guardar E-mail no Caso");
  await foto("14-email-titular");
  await titular.click();
  const consultaEmail = g.locator("#direct #sp");
  await consultaEmail.waitFor();
  assert.equal(await consultaEmail.inputValue(), "ana.souza@exemplo.com.br");
  assert.equal(await consultaEmail.getAttribute("inputmode"), "email");
  assert.equal(await g.locator('label[for="sp"]').innerText(), "E-mail");
  assert.match(await g.locator("#nota").innerText(), /Confira antes de tratar alguém como titular/);
  assert.equal(posts("/app/consultas/alvos/cotar").length, 0);
  await foto("15-email-consulta");
  await fechar();

  // No Caso: o caso da tela vem escolhido e pode ser trocado, sem a opção Sem Caso.
  await abrir("(11) 91234-5678");
  const linhaCaso = g.locator("[data-trocar-caso]");
  await linhaCaso.waitFor();
  assert.deepEqual((await linhaCaso.innerText()).split("\n").map(t => t.trim()).filter(Boolean),
    ["Cobrança Atlas", "O alvo entra neste caso", "Trocar"]);
  assert.equal(await g.locator("h2").innerText(), "Adicionar ao Caso");
  assert.equal(await g.locator(".kick").innerText(), "Para (11) 91234-5678");
  await foto("16-caso-linha");
  await linhaCaso.click();
  const seletor = g.locator("#casoDestino");
  await seletor.waitFor();
  assert.ok(await seletor.evaluate(el => el === document.activeElement));
  await g.locator('#casoDestino option[value="52"]').waitFor({ state: "attached" });
  assert.deepEqual(await seletor.locator("option").allInnerTexts(),
    ["Abrir um Caso Novo", "Cobrança Atlas", "Contrato Lima", "Busca Patrimonial Souza"]);
  assert.equal(await seletor.inputValue(), "48");
  await seletor.selectOption("52");
  assert.equal(await principal.innerText(), "Guardar Telefone no Caso");
  await foto("17-trocar-caso");
  await seletor.selectOption("novo");
  assert.equal(await principal.innerText(), "Guardar Telefone e Abrir Caso");
  await seletor.selectOption("52");
  await principal.click();
  await g.locator(".ondeAparece").waitFor();
  assert.equal(pedidos(base + "/alvos/guardados").at(-1).caso_id, 52);
  assert.match(await g.locator(".ondeAparece").innerText(), /Caso Contrato Lima/);
  assert.equal(await principal.innerText(), "Abrir o Caso");
  assert.equal(await g.locator(".kick").innerText(), "Contrato Lima");
  await foto("18-outro-caso-pronto");
  await fechar();

  // Fora de um caso o vínculo é opcional: sem casos na conta nada aparece; com casos, a caixa abre o seletor.
  const vinculo = g.locator("#vincularCaso");
  const semCaso = valor => page.evaluate(v => EstudioAlvos.abrir({ valor: v, origem: "alvo" }), valor);
  const todosOsCasos = casosDaConta;
  casosDaConta = [];
  let listou = page.waitForResponse(r => r.url().includes("modo=casos"));
  await semCaso("(11) 95555-1111");
  await listou;
  await g.locator(".alvoCels").waitFor();
  assert.equal(await g.locator("#vincularCaso, #casoDestino, [data-trocar-caso]").count(), 0);
  assert.equal(await principal.innerText(), "Guardar Telefone");
  assert.ok(await principal.isEnabled());
  await foto("19-primeiro-sem-caso");
  await fechar();

  casosDaConta = [outro];
  await semCaso("(11) 95555-1111");
  await vinculo.check();
  assert.equal(await g.locator("#casoDestino").inputValue(), "52");
  assert.equal(await principal.innerText(), "Guardar Telefone no Caso");
  await fechar();

  casosDaConta = todosOsCasos;
  await semCaso("(11) 95555-1111");
  await vinculo.waitFor();
  assert.equal(await g.locator(".vincularCaso").innerText(), "Vincular este telefone a um caso existente");
  assert.ok(!await vinculo.isChecked());
  assert.equal(await g.locator("#casoDestino").count(), 0);
  assert.equal(await principal.innerText(), "Guardar Telefone");
  await foto("20-vincular-fechado");
  await vinculo.check();
  assert.deepEqual(await g.locator("#casoDestino option").allInnerTexts(),
    ["Escolha o Caso", "Cobrança Atlas", "Contrato Lima", "Busca Patrimonial Souza"]);
  assert.equal(await principal.innerText(), "Escolha o Caso");
  assert.ok(await principal.isDisabled());
  await foto("21-vincular-aberto");
  await vinculo.uncheck();
  assert.equal(await g.locator("#casoDestino").count(), 0);
  assert.ok(await principal.isEnabled());
  await vinculo.check();
  await g.locator("#casoDestino").selectOption("52");
  assert.equal(await principal.innerText(), "Guardar Telefone no Caso");
  await principal.click();
  await g.locator(".ondeAparece").waitFor();
  assert.equal(pedidos(base + "/alvos/guardados").at(-1).caso_id, 52);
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
  for (const width of larguras([1440, 390])) for (const tema of temas(["claro", "escuro"])) await cenario(width, tema);
} finally {
  await browser.close();
}
