import { larguras, temas } from "./cenarios.mjs";
import assert from "node:assert/strict";
import { mkdirSync, readFileSync } from "node:fs";
import { chromium } from "./Admin/playwright.mjs";
import { abrirCategoriaFicha, abrirFamilia, componentes } from "./estudio-componentes.mjs";
import { amostras, porPessoa } from "./estudio-amostras.mjs";
import { path as processos, resource, summary } from "./estudio-processos-fixture.mjs";

const dados = amostras();
const base = "/app/investigacao/estudio";
const pagina = nome => componentes(readFileSync("resources/views/autenticado/" + nome + "/estudio.blade.php", "utf8"))
  .replace(/{{.*?}}/g, "test").replace('data-saldo="test"', 'data-saldo="150"');
const html = pagina("investigacao");
const carteira = pagina("processos").replace(/{!!.*?!!}/, JSON.stringify(summary));
const marina = dados.busca.pessoas[0];
const empresa = "11.222.333/0001-81", numero = "0000001-88.2024.8.26.0019";
const caso = { id: 48, nome: "Cobrança Atlas" };
const raiz = { id: "alvo", rotulo: marina.nome, documento: marina.documento, tipo_pessoa: "PF", estado: "raiz", nivel: 0 };
const perfil = {
  rede: {
    raiz: raiz.id,
    nos: [raiz,
      { id: "empresa", rotulo: "Atlas Comércio LTDA", tipo_pessoa: "PJ", documento: "11222333000181", nivel: 1 },
      { id: "irma", rotulo: "Helena Teles", tipo_pessoa: "PF", documento: "11144477735", nivel: 1 },
      { id: "parcial", rotulo: "Ana Teles", tipo_pessoa: "PF", mascara: "***.000.111-**", nivel: 1 },
    ],
    arestas: [
      { id: "sociedade", de: raiz.id, para: "empresa", rotulo: "Sócia", vinculo: "socio", fonte: "participacao_societaria" },
      { id: "irmao", de: raiz.id, para: "irma", rotulo: "Irmã", vinculo: "parente", fonte: "investigativa_cpf" },
      { id: "mae", de: raiz.id, para: "parcial", rotulo: "Mãe", vinculo: "mae_informada", fonte: "investigativa_cpf" },
    ],
  },
  pessoas: { alvo: marina.id }, revisao: 0, estado: {}, caso: 1,
};
const lote = dados.lotes.localizar;
const browser = await chromium.launch({ executablePath: process.env.CHROMIUM_PATH });
const erros = [];

async function cenario(width, tema) {
  const height = width === 390 ? 844 : 900;
  const p = await browser.newPage({ viewport: { width, height }, hasTouch: width === 390, reducedMotion: "reduce" });
  p.setDefaultTimeout(18000);
  const chamadas = [];
  p.on("pageerror", e => erros.push(e.message));
  await p.addInitScript(() => Object.defineProperty(navigator, "clipboard", {
    value: { writeText: async () => { throw Error("Cópia bloqueada"); } },
  }));
  await p.route("**/*", async route => {
    const req = route.request();
    const url = new URL(req.url());
    const { pathname: path, searchParams: params } = url;
    const json = obj => route.fulfill({ json: obj });
    if (path === "/images/orgaos/ausente.png") return route.fulfill({ status: 404 });
    if (/^\/(js|css|images|binary_files)\//.test(path)) return route.fulfill({ path: "public" + path });
    if (path === "/favicon.ico") return route.abort();
    if (path === base) return route.fulfill({ contentType: "text/html", body: html });
    if (path === processos) return route.fulfill({ contentType: "text/html", body: carteira });
    if (path.startsWith(processos + "/")) {
      const resposta = resource(url, req, false, false);
      if (resposta) return json(resposta);
    }
    const body = req.postDataJSON();
    if (path === base + "/lista") {
      const q = (params.get("q") || "").replace(/[.\s/-]/g, "").toLowerCase();
      const pessoas = dados.lista.pessoas.filter(p => p.documento.includes(q) ||
        p.nome.replace(/\s/g, "").toLowerCase().includes(q));
      return json({ ...dados.lista, pessoas });
    }
    if (path === base + "/inicio") return json({ casos: [], voltar: [], mudancas: [], atalhos: {} });
    if (path === base + "/caso/48") return json(caso);
    if (path === base + "/sincronizar") return json({ mais: false, apos: 0, alterado: false });
    if (path === base + "/perfil/" + marina.id) return json(perfil);
    if (path === base + "/ficha/" + marina.id) return json(dados.ficha[marina.id]);
    if (path === base + "/catalogo/" + marina.id) return json(dados.catalogoFicha);
    // A prévia da gaveta única: ninguém cadastrado e nenhuma busca paga disponível.
    if (path === base + "/alvos/previa")
      return json({ existente: null, identidade: { disponivel: false }, busca: { disponivel: false }, empresa: null });
    if (path === base + "/alvos") {
      chamadas.push(body);
      if (body.tipo === "cpf" && body.valor === "11144477735")
        return json({ id: 61, tipo: body.tipo, criada: true, desfazer: (Date.now() / 1000 + 900).toFixed() + ".teste" });
      if (body.tipo === "processo") return json({ valor: body.valor, grupo: "buscar", preco: 7.5, tribunal: "TJSP", custo_mensal_estimado: 2.3 });
    }
    if (path === base + "/consultas" && params.get("modo") === "atalhos")
      return json({ itens: [{ chave: "titular_telefone", disponivel: true, valor: 3.9 }] });
    // O Próximo Passo cota a sugestão com duas leituras. Nenhuma das duas grava ou cobra.
    if (path === base + "/consultas/alvos" && body.previa)
      return json({ success: true, encontrados: [], nao_encontrados: [{ documento: body.pessoas[0].documento }], invalidos: [] });
    if (path === "/app/consulta/nova/fontes/calcular-custo") return json({ success: true, custo_total_reais: null });
    if (path === lote.pagina + "/status") return json(lote.final);
    const daPessoa = porPessoa(path, lote);
    if (daPessoa) return json(daPessoa);
    if (path.startsWith(base + "/consultas/lote/")) return json(lote.resultado);
    // O básico da ficha tem teste próprio: estudio-ficha-identidade.mjs.
    if (/\/alvos\/\d+\/identidade$/.test(path)) return json({ falta: [] });
    // O Próximo Passo aparece antes do preço e pode ser visto durante o roteiro.
    if (path === "/app/eventos-uso") return route.fulfill({ status: 204 });
    erros.push(req.method() + " inesperado " + path);
    await route.abort();
  });
  const g = p.locator("dialog.gaveta[open]");
  const campo = g.locator("#alvoValor");
  // O alvo que chega pronto, com o motivo lembrado, já abre em Conferir. Quem mostra de onde ele veio.
  const conferirOrigem = async origem => {
    await g.locator('.etapas [aria-current="step"]').filter({ hasText: "Conferir" }).waitFor();
    assert.match(await g.locator(".kick").innerText(), /^Para /);
    await g.locator('[data-a="back"]').click();
    assert.match(await g.locator(".kick").innerText(), origem);
    await g.getByRole("button", { name: "Continuar", exact: true }).click();
    await g.locator(".motivoCaso").waitFor();
  };
  const fechar = async () => {
    await p.keyboard.press("Escape");
    await g.waitFor({ state: "detached" });
  };
  const capturar = async nome => {
    await p.evaluate(() => document.fonts.ready);
    assert.ok(await p.evaluate(() => document.documentElement.scrollWidth <= innerWidth), nome);
    assert.ok(await p.locator("dialog[open]").evaluateAll(ds => ds.every(d => d.scrollWidth <= d.clientWidth + 1)), nome);
    if (process.env.EVIDENCIAS_DIR) {
      const dir = `${process.env.EVIDENCIAS_DIR}/${width}x${height}-${tema}`;
      mkdirSync(dir, { recursive: true });
      await p.mouse.move(width - 1, height - 1);
      await p.screenshot({ path: dir + "/" + nome + ".png", animations: "disabled" });
    }
  };
  const abrir = async hash => {
    await p.goto("http://localhost" + base + hash);
    await p.waitForFunction(() => !!window.EstudioAlvos);
  };
  await abrir("#inicio");
  await p.waitForSelector(".inicioCorpo:not([aria-busy]) .inicioAtalho");
  if (tema === "escuro") await p.click("#theme");
  await capturar("04-inicio");
  const busca = p.locator("#textoBuscaAlvo");
  const selecionado = p.locator('.alvoBusca [aria-selected="true"]');
  await p.keyboard.press("Control+k");
  await p.getByText("Recentes", { exact: true }).waitFor();
  assert.ok(await busca.evaluate(el => el === document.activeElement));
  await capturar("04-recentes");
  await busca.fill("Marina");
  await selecionado.filter({ hasText: marina.nome }).waitFor();
  await capturar("04-busca-pessoas");
  await busca.fill("11144477735");
  await selecionado.filter({ hasText: "Adicionar CPF 111.444.777-35" }).waitFor();
  await capturar("04-busca");
  // Consultar Direto saiu: Ver Ficha, depois de criar, faz o mesmo papel.
  assert.equal(await p.locator('[role="option"]').filter({ hasText: "Consultar Direto" }).count(), 0);
  await busca.press("Enter");
  assert.equal(await campo.inputValue(), "111.444.777-35");
  assert.equal(await g.locator("h2").innerText(), "Buscar");
  assert.equal(chamadas.length, 0);
  await fechar();
  await p.keyboard.press("Meta+k");
  await busca.fill(empresa);
  await busca.press("Enter");
  assert.equal(await campo.inputValue(), empresa);
  assert.equal(chamadas.length, 0);
  await fechar();
  await p.click("#buscarNoEstudio");
  await busca.fill("11144477735");
  await p.locator('[role="option"]').filter({ hasText: "Adicionar CPF" }).click();
  await g.locator('[data-campo="nome"]').waitFor();
  assert.equal(await g.locator(".pe .alvoPrincipal").innerText(), "Criar Ficha");
  assert.equal(chamadas.length, 0);
  await capturar("04-direto");
  await fechar();
  // Investigar com o campo vazio abre a busca de fichas da gaveta única.
  await p.fill("#target", "");
  await p.click("#quick button");
  assert.equal(await g.locator("h2").innerText(), "Pesquisar Fichas");
  await fechar();
  await p.fill("#target", "21900000172");
  await p.click("#quick button");
  await g.locator(".novaFicha .adicionarAlvo").click();
  assert.equal(await g.locator(".tipos3.dois [data-tipo]").count(), 2);
  await fechar();
  await p.fill("#target", empresa);
  await p.click("#quick button");
  await g.locator(".adicionarAlvo").waitFor();
  await capturar("04-inicio-sem-ficha");
  await g.locator(".adicionarAlvo").click();
  assert.equal(await campo.inputValue(), empresa);
  await fechar();
  await p.click('[data-act="goal:0"]');
  await g.locator(".adicionarAlvo").waitFor();
  await capturar("04-consultas");
  await g.locator(".adicionarAlvo").click();
  assert.equal(await campo.inputValue(), empresa);
  await fechar();
  await abrir("#pessoas");
  await p.waitForSelector("#results [data-row]");
  await capturar("04-pessoas");
  assert.equal(await p.getByRole("button", { name: "Adicionar Alvo" }).count(), 0);
  await p.fill("#search", "11144477735");
  await p.getByRole("button", { name: "Investigar", exact: true }).click();
  assert.equal(await campo.inputValue(), "111.444.777-35");
  await fechar();
  await abrir("#perfil/" + marina.id);
  await abrirCategoriaFicha(p, "vinculos");
  // Cada pessoa ou empresa ligada abre no painel, com Adicionar Como Alvo.
  const adicionar = async nome => {
    await p.locator('.pfSection[data-categoria="vinculos"] .pfTela').getByRole("button", { name: nome }).first().click();
    await g.getByRole("button", { name: "Adicionar Como Alvo" }).click();
  };
  await adicionar(/Helena Teles/);
  assert.equal(await g.locator('[data-campo="nome"]').inputValue(), "Helena Teles");
  await conferirOrigem(/Achado em.*Vínculo de Marina/s);
  await g.locator(".alvoPrincipal:enabled").waitFor();
  await capturar("02-parente");
  await fechar();
  // A empresa também aparece, fechada, no painel do vínculo.
  await adicionar(/Atlas Comércio/);
  assert.equal(await campo.inputValue(), empresa);
  assert.match(await g.locator(".kick").innerText(), /Vínculo de Marina/);
  await g.locator(".alvoPrincipal:enabled").waitFor();
  await capturar("02-empresa");
  await fechar();
  // Retoma um resultado salvo. Não há execução na suíte.
  await p.evaluate(info => sessionStorage.setItem("estudio:lote:test:" + info.id, JSON.stringify({
    ...info, inicio: Date.now() - 20000,
  })), {
    id: lote.final.consulta_lote_id, titulo: "Contatos", familia: "localizar", simbolo: "pin",
    pessoaId: marina.id, fontes: lote.final.rede.alvos[0].fontes.map(f => f.nome),
  });
  await p.reload();
  await p.click('.pil[data-final="true"]');
  await abrirFamilia(p, g, lote.final.consulta_lote_id, "cadastro_quod");
  await g.locator("[data-consultar-telefone]").first().click();
  await conferirOrigem(/Contatos/);
  await capturar("02-telefone");
  await fechar();
  await p.goto("http://localhost" + processos + "#processos");
  await p.waitForSelector(".portfolio");
  await capturar("04-processos");
  await p.keyboard.press("Control+k");
  await busca.fill(empresa);
  await selecionado.filter({ hasText: "Adicionar CNPJ" }).waitFor();
  await capturar("04-busca-processos");
  await busca.press("Escape");
  await busca.waitFor({ state: "hidden" });
  await p.getByRole("button", { name: "Adicionar por CNJ" }).click();
  assert.equal(await g.locator("h2").innerText(), "Adicionar Processo");
  await capturar("02-processo-vazio");
  await campo.fill(numero);
  await g.locator(".alvoPrincipal:enabled").waitFor();
  await capturar("02-processo");
  await fechar();
  await p.evaluate(numero => copyText(numero), numero);
  assert.equal(await campo.evaluate(el => el.value.slice(el.selectionStart, el.selectionEnd)), numero);
  await capturar("02-copia");
  await fechar();
  assert.ok(chamadas.every(c => c.tipo === "processo"));
  assert.deepEqual(erros, []);
  await p.close();
  console.log("Lugares", width, tema, "OK");
}

try {
  for (const width of larguras([1440, 390])) for (const tema of temas(["claro", "escuro"])) await cenario(width, tema);
} finally {
  await browser.close();
}
