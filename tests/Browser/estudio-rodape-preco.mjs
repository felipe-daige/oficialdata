import assert from "node:assert/strict";
import { mkdirSync, readFileSync } from "node:fs";
import { chromium } from "./Admin/playwright.mjs";
import { amostras } from "./estudio-amostras.mjs";
import { componentes } from "./estudio-componentes.mjs";

const dados = amostras();
// A disponibilidade desse atalho varia com o ambiente. Nenhum pedido de placa é enviado.
Object.assign(dados.atalhos.itens.find(item => item.chave === "confirmacao_veicular"), {
  disponivel: true, estado: "disponivel", valor: 9.9, preco: "R$ 9,90", minimo: false, cota: null,
});
const base = "/app/investigacao/estudio";
const pessoa = dados.busca.pessoas[0];
const html = componentes(readFileSync("resources/views/autenticado/investigacao/estudio.blade.php", "utf8"))
  .replace(/{{.*?}}/g, "test").replace('data-saldo="test"', 'data-saldo="128.70"');
const diaria = { eixo: "consultas", limite: 8, restante: 8, usado: 0, diaria: true, peso: 1, cheia: false };
const mensal = { eixo: "especiais", limite: 150, restante: 1, usado: 149, diaria: false, peso: 1, cheia: false };
const cheia = { ...diaria, restante: 0, usado: 8, cheia: true };
const quod = "cadastro_quod", score = "credito_score_pf", renda = "renda_presumida";
const dividas = ["protestos", "pgfn_devedores", "pge_sp_divida_ativa"];
const limpar = texto => texto.replace(/\s+/g, " ");
const destino = process.env.ESTUDIO_CAPTURAS;
if (destino) mkdirSync(destino, { recursive: true });
const browser = await chromium.launch({ executablePath: process.env.CHROMIUM_PATH });

async function conferir(width, height) {
  const page = await browser.newPage({ viewport: { width, height }, hasTouch: width === 390, locale: "pt-BR" });
  const erros = [], pedidos = [], cotacoes = [];
  let sim;
  page.on("pageerror", e => erros.push(e.message));
  await page.route("**/*", route => {
    const req = route.request(), { hostname, pathname, searchParams } = new URL(req.url());
    const json = obj => route.fulfill({ json: obj });
    if (hostname !== "localhost") { erros.push(hostname); return route.abort(); }
    if (pathname === base) return route.fulfill({ contentType: "text/html", body: html });
    if (/^\/(js|css|images|binary_files)\//.test(pathname)) return route.fulfill({ path: "public" + pathname });
    if (pathname === "/favicon.ico") return route.abort();
    if (pathname === base + "/rede") return json({ alvos: [], descobertas: [], cursor: "0.", recente: null, visiveis: null });
    if (pathname === base + "/lista") return json(searchParams.has("modo") ? dados.recentes : dados.lista);
    if (pathname === base + "/sincronizar") return json(dados.sincronizar);
    if (pathname === base + "/ficha/" + pessoa.id) return json(dados.ficha[pessoa.id]);
    if (pathname === base + "/consultas") return json(dados.atalhos);
    if (pathname === base + "/catalogo/" + pessoa.id) return json(dados.catalogoFicha.map(f => ({
      ...f, ...sim.fontes[f.chave],
    })));
    // A ponte só faz a prévia aqui. Uma confirmação seria pedido e cai na asserção final.
    if (pathname === base + "/consultas/alvos" && req.postDataJSON()?.previa) return json(dados.alvos);
    if (pathname === "/app/consulta/nova/fontes/calcular-custo") {
      const { fontes } = req.postDataJSON();
      cotacoes.push(fontes);
      const { custo, saldo = 128.70, prazo, eixo } = sim;
      return json({
        success: true, saldo_disponivel_reais: saldo, saldo_suficiente: saldo >= custo,
        custo_total_reais: custo, prazo, franquia_unidades: eixo ? 1 : 0,
        franquia_por_eixo: eixo ? { [eixo]: 1 } : {},
        franquia_por_fonte: eixo ? [{ chave: fontes[0], alvos: 1 }] : [],
      });
    }
    pedidos.push(pathname);
    return route.abort();
  });
  await page.goto("http://localhost" + base + "#inicio", { waitUntil: "domcontentloaded", timeout: 90000 });
  await page.locator(".goals").waitFor();
  const g = page.locator("dialog.gaveta[open]");
  const pe = g.locator(".pe");
  const enviar = pe.locator("#sendOrder");
  const abrir = async (familia, fontes, resposta = {}, opcoes = {}) => {
    sim = { fontes, ...resposta };
    // Cada abertura troca o catálogo simulado. A gaveta guarda o catálogo da pessoa,
    // então o acervo avisa a mudança, como faz depois de uma consulta.
    await page.evaluate(op => {
      window.estudioAcervo.alvos.alterou();
      window.estudioAcervo.alvos.consultarPessoa(op);
    }, {
      pessoaId: pessoa.id, familia, fontes: Object.keys(fontes), uf: "SP",
      motivo: "Análise de Risco", ...opcoes,
    });
    await pe.locator(".rodapePreco").waitFor();
    if (resposta.custo != null) {
      const seletor = resposta.saldo < resposta.custo ? "#pixPedido" : "#sendOrder:enabled";
      await pe.locator(seletor).waitFor();
    }
  };
  const fechar = () => page.evaluate(() => EstudioGaveta.dispensar());
  const valores = async () => (await pe.locator("dt, dd").allTextContents()).map(limpar);
  const verificar = async (nome, tema, acao, campos) => {
    const principal = pe.locator(".precoPrincipal:visible");
    assert.equal(limpar(await principal.innerText()), acao);
    assert.deepEqual(await valores(), campos);
    assert.doesNotMatch(await pe.innerText(), /consultas? marcadas?|Sai do Saldo|R\$\s0,00|[·—•]|undefined|NaN/);
    await g.evaluate(async el => {
      await document.fonts.ready;
      await Promise.allSettled(el.getAnimations().map(a => a.finished));
    });
    const medidas = await pe.evaluate(el => {
      const g = el.closest("dialog").getBoundingClientRect(), r = el.getBoundingClientRect();
      const elementos = [...el.querySelectorAll("dt, dd, .precoAviso > *, button, a")].filter(e => !e.hidden);
      const fora = elementos.filter(e => {
        const range = document.createRange();
        range.selectNodeContents(e);
        return e.scrollWidth > e.clientWidth + 1 || range.getBoundingClientRect().height > parseFloat(getComputedStyle(e).lineHeight) + 2;
      });
      const principal = el.querySelector(".precoPrincipal").getBoundingClientRect();
      const alternativa = el.querySelector(".precoAlternativa")?.getBoundingClientRect();
      return { excesso: fora.map(e => e.textContent), altura: r.height, fim: g.bottom - r.bottom,
        botao: principal.height, principal: principal.bottom - r.top, alternativa: alternativa?.height };
    });
    assert.deepEqual(medidas.excesso, [], nome);
    assert.ok(medidas.fim <= 2 && medidas.principal <= 120 && medidas.botao >= 44, JSON.stringify(medidas));
    assert.ok(medidas.alternativa ? medidas.alternativa >= 32 && medidas.altura <= 128 : medidas.altura <= 120, JSON.stringify(medidas));
    if (destino) await page.screenshot({ path: `${destino}/${nome}-${width}x${height}-${tema}.png`, animations: "disabled" });
    if (await principal.isEnabled()) {
      await principal.focus();
      assert.ok(await principal.evaluate(e => e.matches(":focus")));
      if (width === 1440) await principal.hover();
    }
    console.log(nome, tema, width, medidas.altura + "px");
  };
  for (const tema of ["claro", "escuro"]) {
    if (tema === "escuro") await page.click("#theme");
    assert.equal(await page.evaluate(() => document.body.classList.contains("dark")), tema === "escuro");
    await abrir("localizar", { [quod]: { cota: diaria } }, { custo: 0, eixo: "consultas" });
    await verificar("na-cota", tema, "Consultar pela Cota", ["Cota de Hoje", "8 de 8 livres", "Valor", "Na Cota"]);
    assert.equal(limpar(await g.innerText()).split("Na Cota").length, 2);
    const barra = pe.locator(".precoBarra");
    assert.equal(await barra.getAttribute("aria-label"), "Este pedido usa 1 de 8 disponíveis");
    assert.equal(await barra.evaluate(el => getComputedStyle(el, "::after").animationName), "preco-pulso");
    await page.emulateMedia({ reducedMotion: "reduce" });
    assert.equal(await barra.evaluate(el => getComputedStyle(el, "::after").animationName), "none");
    await page.emulateMedia({ reducedMotion: "no-preference" });
    await fechar();

    await abrir("localizar", { [quod]: { cota: diaria, minimo: true } }, {}, { motivo: null });
    await verificar("a-cotar", tema, "Consultar", ["Cota de Hoje", "8 de 8 livres", "Valor", "Depende dos Dados"]);
    assert.ok(await enviar.isDisabled());
    await fechar();

    const trio = Object.fromEntries(dividas.map(chave => [chave, { valor: 9.9 }]));
    await abrir("dividas", trio, { custo: 29.70, prazo: "Até 2 Dias Úteis" });
    await verificar("do-saldo", tema, "Consultar as 3, R$ 29,70", ["Saldo Depois", "R$ 99,00", "Prazo", "Até 2 Dias Úteis"]);
    await fechar();

    await abrir("dividas", Object.fromEntries(dividas.map(chave => [chave, { valor: 4.9, cota: mensal }])),
      { custo: 9.80, eixo: "especiais" });
    await verificar("cota-e-saldo", tema, "Consultar as 3, R$ 9,80", ["Cota do Mês", "1 de 150 livres", "Saldo Depois", "R$ 118,90"]);
    await fechar();

    await abrir("credito", { [score]: { valor: 14.9 } }, { custo: 14.9, saldo: 2.5 });
    await verificar("faltou-saldo-sem-retirada", tema, "Pagar R$ 12,40 com Pix", []);
    assert.equal(limpar(await pe.locator(".precoAviso").innerText()), "Faltam R$ 12,40 Seu saldo é R$ 2,50");
    assert.equal(await pe.locator(".precoAlternativa").count(), 0);
    await fechar();

    await abrir("credito", { [score]: { valor: 14.9 }, [renda]: { valor: 4.9 } }, { custo: 19.8, saldo: 7.4 },
      { rotulos: { [score]: ["Score", "Pontuação de crédito"] } });
    await verificar("faltou-saldo", tema, "Pagar R$ 12,40 com Pix", []);
    assert.equal(limpar(await pe.locator(".precoAviso").innerText()), "Faltam R$ 12,40 Seu saldo é R$ 7,40");
    assert.equal(await pe.locator("#pixPedido").getAttribute("href"), "/app/saldo");
    assert.ok(await enviar.isDisabled() && await enviar.isHidden());
    sim.custo = 4.9;
    await pe.getByRole("button", { name: "Tirar Score e Consultar por R$ 4,90" }).click();
    await pe.locator("#sendOrder:enabled").waitFor();
    assert.deepEqual(cotacoes.at(-1), [renda]);
    await fechar();

    await abrir("localizar", { [quod]: { valor: 4.9, cota: cheia } }, { custo: 4.9 });
    await verificar("cota-acabou", tema, "Consultar pelo Saldo, R$ 4,90", []);
    assert.equal(limpar(await g.innerText()).split("R$ 4,90").length, 2, "Um único preço no botão");
    assert.equal(await pe.locator(".precoAviso strong").innerText(), "A cota de hoje acabou");
    assert.equal(await pe.getByRole("link", { name: "Ver Planos com Cota Maior" }).getAttribute("href"), "/app/planos?estudio=1");
    await fechar();

    const antes = cotacoes.length;
    await page.evaluate(() => window.estudioAcervo.alvos.direta(1));
    await verificar("falta-dado", tema, "Preencha a Placa para Continuar", ["Saldo Depois", "R$ 118,80", "Prazo", "A Confirmar"]);
    assert.ok(await enviar.isDisabled());
    await fechar();
    await abrir("localizar", { [quod]: { valor: 4.9 } }, {}, { motivoCaso: "Defesa", motivo: null });
    await verificar("motivo", tema, "Troque o Motivo para Continuar", ["Saldo Depois", "R$ 123,80", "Prazo", "A Confirmar"]);
    assert.ok(await enviar.isDisabled());
    assert.equal(cotacoes.length, antes);
    await fechar();
  }
  assert.deepEqual(erros, []);
  assert.deepEqual(pedidos, []);
  await page.close();
}

try {
  for (const [width, height] of [[1440, 900], [390, 844]]) await conferir(width, height);
} finally {
  await browser.close();
}
