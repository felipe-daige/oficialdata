import { larguras, temas } from "./cenarios.mjs";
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
    if (pathname === base + "/inicio") return json({ casos: [], voltar: [], mudancas: [], atalhos: {} });
    if (pathname === base + "/lista") return json(searchParams.has("modo") ? dados.casos : dados.lista);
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
      const { custo, saldo = 128.70, prazo, eixo, cap, coberta = fontes[0] } = sim;
      return json({
        success: true, saldo_disponivel_reais: saldo, saldo_suficiente: saldo >= custo, cap_gratuito: cap ?? null,
        custo_total_reais: custo, prazo, franquia_unidades: eixo ? 1 : 0,
        franquia_por_eixo: eixo ? { [eixo]: 1 } : {},
        franquia_por_fonte: eixo ? [{ chave: coberta, alvos: 1 }] : [],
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
  // O texto visível dos selos da linha, com espaço entre a palavra e o contador.
  const linhaPreco = async chave => limpar(await g.locator(`[data-fonte="${chave}"] .pr`).evaluate(el => {
    // Uma opção só: a linha esconde o preço (o rodapé o mostra), mas o selo segue montado.
    const visivel = e => el.hidden || e.checkVisibility();
    const selos = [...el.querySelectorAll(".seloConsumo")].filter(visivel);
    return selos.length ? selos.map(s => [...s.querySelectorAll(".seloPalavra, .seloApoio")].filter(visivel)
      .map(c => c.textContent).join(" ")).join(" ") : el.innerText;
  }));
  // A barra fina da cota da escolha em cima dos campos e o aviso do cartório embaixo (24/12/2026).
  const verificar = async (nome, tema, acao, campos, barra = null, nota = null) => {
    const principal = pe.locator(".precoPrincipal:visible");
    // A conferência do motivo e da cotação termina depois de o rodapé aparecer: espere o estado final.
    for (let i = 0; i < 50; i++) {
      if (limpar(await principal.innerText().catch(() => "")) === acao
        && JSON.stringify(await valores()) === JSON.stringify(campos)) break;
      await page.waitForTimeout(100);
    }
    assert.equal(limpar(await principal.innerText()), acao);
    assert.deepEqual(await valores(), campos);
    assert.equal(await pe.locator(".precoConsumo").count() ? limpar(await pe.locator(".precoConsumoTopo").innerText()) : null, barra, nome);
    assert.equal(await pe.locator(".precoNota").count() ? limpar(await pe.locator(".precoNota").innerText()) : null, nota, nome);
    assert.doesNotMatch(await pe.innerText(), /consultas? marcadas?|Sai do Saldo|[·—•]|undefined|NaN|taxa|Emolumento/i);
    await g.evaluate(async el => {
      await document.fonts.ready;
      await Promise.allSettled(el.getAnimations().map(a => a.finished));
    });
    const medidas = await pe.evaluate(el => {
      const g = el.closest("dialog").getBoundingClientRect(), r = el.getBoundingClientRect();
      const elementos = [...el.querySelectorAll("dt, dd, .precoAviso > *, .precoNota, .precoConsumoTopo > *, button, a")].filter(e => !e.hidden);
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
    const teto = 120 + (barra ? 36 : 0) + (nota ? 16 : 0);
    assert.ok(medidas.fim <= 2 && medidas.principal <= teto && medidas.botao >= (width === 390 ? 48 : 44), JSON.stringify(medidas));
    assert.ok(medidas.alternativa ? medidas.alternativa >= (width === 390 ? 48 : 44) && medidas.altura <= 148 : medidas.altura <= teto, JSON.stringify(medidas));
    if (destino) await page.screenshot({ path: `${destino}/${nome}-${width}x${height}-${tema}.png`, animations: "disabled" });
    if (await principal.isEnabled()) {
      await principal.focus();
      assert.ok(await principal.evaluate(e => e.matches(":focus")));
      if (width === 1440) await principal.hover();
    }
    console.log(nome, tema, width, medidas.altura + "px");
  };
  for (const tema of temas(["claro", "escuro"])) {
    if (tema === "escuro") await page.click("#theme");
    assert.equal(await page.evaluate(() => document.body.classList.contains("dark")), tema === "escuro");
    await abrir("localizar", { [quod]: { cota: diaria } }, { custo: 0, eixo: "consultas" });
    await verificar("na-cota", tema, "Consultar pela Cota", ["Gasto Agora", "R$ 0,00"], "Consultas Depois Desta 1 de 8 Usadas");
    // A faixa do topo saiu: cada linha leva o selo com a cota dela, e a barra do rodapé, a da escolha.
    assert.equal(await g.locator("#faixaConsumo").count(), 0);
    assert.equal(await linhaPreco(quod), "Na Cota 0/8");
    assert.equal(await g.locator(`[data-fonte="${quod}"] .pr .seloConsumo`).getAttribute("title"), "0 de 8 Usadas Hoje");
    await fechar();

    await abrir("localizar", { [quod]: { cota: diaria, minimo: true } }, {}, { motivo: null });
    await verificar("a-cotar", tema, "Continuar", ["Gasto Agora", "Depende dos Dados"], "Consultas Depois Desta 1 de 8 Usadas");
    await enviar.click();
    await verificar("sem-motivo", tema, "Escolha o Motivo", ["Gasto Agora", "Depende dos Dados"], "Consultas Depois Desta 1 de 8 Usadas");
    assert.ok(await enviar.isDisabled());
    // O ponteiro continua sobre o botão depois de Continuar: desabilitado não acende.
    assert.equal(await enviar.evaluate(b => {
      const apagado = b.parentElement.appendChild(document.createElement("i"));
      apagado.style.background = "var(--icone-fundo)";
      const cor = getComputedStyle(apagado).backgroundColor;
      apagado.remove();
      return getComputedStyle(b).backgroundColor === cor;
    }), true);
    await fechar();

    const trio = Object.fromEntries(dividas.map(chave => [chave, { valor: 9.9 }]));
    await abrir("dividas", trio, { custo: 29.70, prazo: "Até 2 Dias Úteis" });
    await verificar("do-saldo", tema, "Consultar as 3, R$ 29,70", ["Prazo", "Até 2 Dias Úteis", "Gasto Agora", "R$ 29,70"],
      "Consultas Depois Desta 0 de 8 Usadas");
    await fechar();

    await abrir("dividas", Object.fromEntries(dividas.map(chave => [chave, { valor: 4.9, cota: mensal }])),
      { custo: 9.80, eixo: "especiais" });
    await verificar("cota-e-saldo", tema, "Consultar as 3, R$ 9,80", ["Consultas", "3 Escolhidas", "Gasto Agora", "R$ 9,80"],
      "Especiais Depois Desta 150 de 150 Usadas");
    // A partir de 80% a barra fica âmbar, como o selo.
    assert.equal(await pe.locator(".precoConsumo.precoConsumoFim").count(), 1);
    assert.equal(await linhaPreco(dividas[0]), "Na Cota 149/150");
    await fechar();

    await abrir("credito", { [score]: { valor: 14.9 } }, { custo: 14.9, saldo: 2.5 });
    await verificar("faltou-saldo-sem-retirada", tema, "Fazer um Depósito", []);
    assert.equal(limpar(await pe.locator(".precoAviso").innerText()), "Faltam R$ 12,40 Seu saldo é R$ 2,50");
    assert.equal(await pe.locator(".precoAlternativa").count(), 0);
    await fechar();

    await abrir("credito", { [score]: { valor: 14.9 }, [renda]: { valor: 4.9 } }, { custo: 19.8, saldo: 7.4 },
      { rotulos: { [score]: ["Score", "Pontuação de crédito"] } });
    await verificar("faltou-saldo", tema, "Fazer um Depósito", []);
    assert.equal(limpar(await pe.locator(".precoAviso").innerText()), "Faltam R$ 12,40 Seu saldo é R$ 7,40");
    assert.equal(await pe.locator("#pixPedido").getAttribute("href"), "/app/investigacao/estudio#conta/saldo/depositar");
    assert.ok(await enviar.isDisabled() && await enviar.isHidden());
    sim.custo = 4.9;
    await pe.getByRole("button", { name: "Tirar Score e Consultar por R$ 4,90" }).click();
    await pe.locator("#sendOrder:enabled").waitFor();
    assert.deepEqual(cotacoes.at(-1), [renda]);
    await fechar();

    await abrir("localizar", { [quod]: { valor: 4.9, cota: cheia } }, { custo: 4.9 });
    await verificar("cota-acabou", tema, "Consultar pelo Saldo, R$ 4,90", []);
    assert.equal(limpar(await g.innerText()).split("R$ 4,90").length, 3, "O preço fica na linha marcada e no botão");
    assert.equal(await pe.locator(".precoAviso strong").innerText(), "A cota de hoje acabou");
    assert.equal(await pe.getByRole("link", { name: "Ver Planos com Cota Maior" }).getAttribute("href"), "/app/planos?estudio=1");
    await fechar();

    const antes = cotacoes.length;
    await page.evaluate(() => window.estudioAcervo.alvos.direta(1));
    await verificar("falta-dado", tema, "Preencha a Placa para Continuar", ["Gasto Agora", "R$ 9,90"], "Consultas Depois Desta 8 de 8 Usadas");
    assert.ok(await enviar.isDisabled());
    await fechar();
    await abrir("localizar", { [quod]: { valor: 4.9 } }, {}, { motivoCaso: "Defesa", motivo: null });
    await verificar("motivo", tema, "Troque o Motivo para Continuar", ["Gasto Agora", "R$ 4,90"], "Consultas Depois Desta 8 de 8 Usadas");
    assert.ok(await enviar.isDisabled());
    assert.equal(cotacoes.length, antes);
    await fechar();

    // Selo de consumo (24/12/2026). O medidor da barra lateral traz as grátis do dia; o plano
    // Gratuito não tem linhas de cota. A linha e a barra do rodapé leem só esses números.
    const conta = (gratis, cotas) => page.evaluate(({ gratis, cotas }) => {
      const plano = document.querySelector(".studioPlan");
      if (gratis) Object.assign(plano.dataset, { gratisLivres: gratis[0], gratisLimite: gratis[1] });
      else ["data-gratis-livres", "data-gratis-limite"].forEach(a => plano.removeAttribute(a));
      for (const linha of plano.querySelectorAll("[data-franquia], [data-sem-franquia]")) {
        const eixo = linha.dataset.franquia || linha.dataset.semFranquia;
        linha.removeAttribute("data-franquia");
        linha.removeAttribute("data-sem-franquia");
        if (cotas?.[eixo]) Object.assign(linha.dataset, { franquia: eixo, livres: cotas[eixo][0], limite: cotas[eixo][1] });
        else linha.dataset.semFranquia = eixo;
      }
    }, { gratis, cotas });
    const vinculos = { participacao_societaria: { valor: 0 }, investigativa_cpf: { valor: 19.9 } };

    await conta([12, 15]);
    await abrir("vinculos", vinculos, { custo: 19.9 });
    assert.equal(await linhaPreco("participacao_societaria"), "Grátis 3/15");
    assert.equal(await linhaPreco("investigativa_cpf"), "R$ 19,90");
    await verificar("gratis-sobra", tema, "Consultar as 2, R$ 19,90", ["Consultas", "2 Escolhidas", "Gasto Agora", "R$ 19,90"],
      "Grátis Depois Desta 3 de 15 Usadas");
    await fechar();

    // Só grátis: o servidor devolve quantas sobram com a escolha.
    await conta([2, 15]);
    await abrir("vinculos", { participacao_societaria: { valor: 0 } },
      { custo: 0, cap: { limite: 15, usados: 13, restantes: 2, sobram: 1, bloqueado: false, ilimitado: false } });
    assert.equal(await linhaPreco("participacao_societaria"), "Grátis 13/15");
    assert.equal(await g.locator('[data-fonte="participacao_societaria"] .seloConsumo.seloFim').count(), 1);
    await verificar("gratis-fim", tema, "Consultar", ["Gasto Agora", "R$ 0,00"], "Grátis Depois Desta 14 de 15 Usadas");
    await fechar();

    await conta([0, 15]);
    const esgotou = "As 15 Consultas Grátis de Hoje Acabaram. Voltam Amanhã, ou Assine para Ilimitado.";
    sim = { fontes: { participacao_societaria: { valor: 0 } }, custo: 0,
      cap: { limite: 15, usados: 15, restantes: 0, sobram: 0, bloqueado: true, ilimitado: false, mensagem: esgotou } };
    await page.evaluate(op => {
      window.estudioAcervo.alvos.alterou();
      window.estudioAcervo.alvos.consultarPessoa(op);
    }, { pessoaId: pessoa.id, familia: "vinculos", fontes: ["participacao_societaria"], uf: "SP", motivo: "Análise de Risco" });
    await g.locator("#erroPedido:not([hidden])").waitFor();
    assert.equal(await linhaPreco("participacao_societaria"), "Grátis Volta Amanhã");
    assert.match(await g.locator("#erroPedido").innerText(), new RegExp("^" + esgotou));
    assert.ok(await enviar.isDisabled() || (await enviar.innerText()) === "Conferir Valor Novamente");
    if (destino) await page.screenshot({ path: `${destino}/gratis-acabou-${width}x${height}-${tema}.png`, animations: "disabled" });
    await fechar();

    await conta(null, { consultas: [105, 175], cartorio: [3, 8], especiais: [120, 150] });
    await abrir("vinculos", { participacao_societaria: { valor: 0 }, investigativa_cpf: { valor: 19.9, cota: diaria } },
      { custo: 0, eixo: "consultas", coberta: "investigativa_cpf" });
    // Sem limite: "Grátis | Ilimitado"; no celular a linha mostra só "Grátis".
    assert.equal(await linhaPreco("participacao_societaria"), width === 390 ? "Grátis" : "Grátis Ilimitado");
    assert.equal(await g.locator('[data-fonte="participacao_societaria"] .pr .seloConsumo path').count(), 1, "Ícone do infinito");
    assert.equal(await linhaPreco("investigativa_cpf"), "Na Cota 0/8");
    await verificar("assinante", tema, "Consultar as 2 pela Cota", ["Consultas", "2 Escolhidas", "Gasto Agora", "R$ 0,00"],
      "Consultas Depois Desta 1 de 8 Usadas");
    await fechar();

    // Escritório: 3 atos de cartório por dia na cota. A linha leva os atos usados; o preço só com a cotação.
    await conta(null, { consultas: [57, 75], cartorio: [2, 3] });
    const atos = { eixo: "cartorio", limite: 3, restante: 2, usado: 1, diaria: true, peso: 1, cheia: false, cartorio: true };
    const registro = dados.atalhos.itens.filter(item => ["registradores_matricula", "registradores_certidao"].includes(item.chave));
    const guardados = registro.map(item => ({ ...item }));
    registro.forEach(item => Object.assign(item, { disponivel: true, estado: "disponivel", cota: atos, minimo: true }));
    await page.evaluate(() => window.estudioAcervo.alvos.direta(0));
    await pe.locator(".rodapePreco").waitFor();
    assert.equal(await linhaPreco("registradores_matricula"), "Cartório 1/3");
    assert.doesNotMatch(await g.innerText(), /taxa|Emolumento/i);
    await verificar("escritorio-cartorio", tema, "Preencha a Matrícula para Continuar", ["Gasto Agora", "Depende dos Dados"],
      "Cartório Depois Desta 2 de 3 Usados", "O Valor Inclui o que o Cartório Cobra");
    registro.forEach((item, n) => Object.assign(item, guardados[n]));
    await fechar();
    await conta(null, { consultas: [105, 175], cartorio: [3, 8], especiais: [120, 150] });
  }
  assert.deepEqual(erros, []);
  assert.deepEqual(pedidos, []);
  await page.close();
}

try {
  for (const [width, height] of larguras([[1440, 900], [390, 844]])) await conferir(width, height);
} finally {
  await browser.close();
}
