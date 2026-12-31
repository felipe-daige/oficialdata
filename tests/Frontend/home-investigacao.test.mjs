// HOME_URL=http://127.0.0.1:18099/ node tests/Frontend/home-investigacao.test.mjs
// HOME_QA_OUT, PLAYWRIGHT_MODULE e CHROMIUM_PATH podem apontar para recursos da máquina de QA.
import { evidencias } from './support/caminhos.mjs';
import {writeFileSync} from 'node:fs';
import assert from 'node:assert/strict';

import { chromium } from '../Browser/Admin/playwright.mjs';
const base = new URL(process.env.HOME_URL || 'https://oficialdata.com.br/');
const saida = evidencias('criativos/landing-home-2026-12/celular-qa', process.env.HOME_QA_OUT);
// Em máquinas compartilhadas, permita mais tempo para o navegador responder.
const timeout = Number(process.env.HOME_QA_TIMEOUT_MS) || 5000;
const PAGINAS = ['/', '/advocacia', '/imobiliarias', '/credito-e-cobranca', '/empresas'];
// 768 e 1024 entraram na revisão do PR #356: a API quebrava só entre 700 e 1099 px e nenhuma tela daqui pegava.
const telas = [[320, 640], [390, 844], [768, 1024], [900, 1024], [1024, 768], [1100, 900], [1366, 657], [1440, 900]];
const browser = await chromium.launch({executablePath: process.env.CHROMIUM_PATH, args: ['--no-sandbox']});
const relatorio = [];
const excecoesToque = [
  // Link corrido no texto legal. Os botões de decisão ao lado têm 44 px.
  '.cookie-consent-copy a',
];


async function contexto(opcoes) {
  const ctx = await browser.newContext({locale: 'pt-BR', ...opcoes});
  if (['127.0.0.1', 'localhost'].includes(base.hostname)) {
    await ctx.route('**/*', rota => new URL(rota.request().url()).origin === base.origin ? rota.continue() : rota.abort());
  }
  return ctx;
}

async function carregar(page, caminho) {
  page.setDefaultTimeout(timeout);
  const resposta = await page.goto(new URL(caminho, base).href, {waitUntil: 'load', timeout: Math.max(15000, timeout)});
  assert.equal(resposta.status(), 200);
  await page.evaluate(() => document.fonts.ready);
}

async function rolarAte(page, seletor) {
  await page.locator(seletor).evaluate(elemento => elemento.scrollIntoView({block: 'center', behavior: 'instant'}));
}

async function medirToques(page) {
  return page.evaluate(excecoes => {
    return [...document.querySelectorAll('a[href], button, summary')].filter(elemento => {
      return elemento.checkVisibility({visibilityProperty: true}) && !elemento.closest('[inert]') &&
        !excecoes.some(seletor => elemento.matches(seletor)) && elemento.getBoundingClientRect().height < 44;
    }).map(elemento => ({
      texto: (elemento.innerText || elemento.getAttribute('aria-label') || '').trim().slice(0, 80),
      id: elemento.id,
      classe: elemento.className,
      altura: elemento.getBoundingClientRect().height,
    }));
  }, excecoesToque);
}

async function medirContraste(page, seletores) {
  return page.evaluate(consultas => {
    function luminancia(cor) {
      const rgb = cor.match(/[\d.]+/g).slice(0, 3).map(n => Number(n) / 255);
      const [r, g, b] = rgb.map(n => n <= .04045 ? n / 12.92 : ((n + .055) / 1.055) ** 2.4);
      return .2126 * r + .7152 * g + .0722 * b;
    }

    return Object.fromEntries(consultas.filter(s => document.querySelector(s)).map(seletor => {
      const elemento = document.querySelector(seletor);
      let superficie = elemento;
      let fundo = getComputedStyle(superficie).backgroundColor;
      while (fundo === 'rgba(0, 0, 0, 0)' && superficie.parentElement) {
        superficie = superficie.parentElement;
        fundo = getComputedStyle(superficie).backgroundColor;
      }
      const [menor, maior] = [luminancia(fundo), luminancia(getComputedStyle(elemento).color)].sort((a, b) => a - b);
      return [seletor, (maior + .05) / (menor + .05)];
    }));
  }, seletores);
}

async function medirCategoria(page) {
  const abas = await page.locator('[data-descobre-aba]').all();
  assert.equal(abas.length, 6);
  const alturas = [];
  for (const aba of abas) {
    await aba.evaluate(el => el.scrollIntoView({block: 'center', behavior: 'instant'}));
    await aba.click();
    assert.equal(await aba.getAttribute('aria-selected'), 'true');
    alturas.push(await page.locator('[data-descobre-paineis]').evaluate(el => el.getBoundingClientRect().height));
    const painel = page.locator('[data-descobre-painel]:visible');
    assert.equal(await painel.count(), 1);
    assert.equal(await painel.locator('[data-descobre-linha]:visible').count(), 6);
    const marca = painel.locator('.descobre__marca img:visible');
    assert.equal(await marca.getAttribute('src'), new URL('/binary_files/logo/oficialdata-symbol-white.png', base).href);
    await marca.evaluate(img => img.decode());
  }
  assert.equal(new Set(alturas).size, 1, `Alturas por categoria: ${alturas}`);
  return alturas;
}

async function testarSeletores(page) {
  const secao = page.locator('[data-como-funciona]');
  const abas = secao.getByRole('tab');
  const aguardarPasso = numero => page.waitForFunction(i => {
    const aba = document.getElementById('como-aba-' + i);
    const tela = document.getElementById('como-tela-' + i);
    const inicio = document.querySelector('.como-funciona__telas').getBoundingClientRect().left;
    return Math.abs(tela.getBoundingClientRect().left - inicio) < 1 &&
      aba.getAttribute('aria-selected') === 'true' && tela.getAttribute('aria-hidden') === 'false';
  }, numero);

  await rolarAte(page, '.como-funciona__passos');
  await abas.nth(0).press('ArrowRight');
  await aguardarPasso(2);
  await rolarAte(page, '.como-funciona__proximo');
  await secao.getByRole('button', {name: 'Próximo passo'}).click();
  await aguardarPasso(3);
  await secao.locator('ol').evaluate(lista => lista.scrollTo({left: 0, behavior: 'instant'}));
  await aguardarPasso(1);
  await abas.nth(0).press('ArrowRight');
  await abas.nth(1).press('End');
  await aguardarPasso(3);

  const planos = page.locator('[data-home-planos]');
  const atual = planos.getByRole('tab', {selected: true});
  assert.equal((await atual.innerText()).trim(), 'Profissional');
  await rolarAte(page, '[data-planos-seletor]');
  await atual.focus();
  await atual.press('ArrowRight');
  assert.equal(await planos.getByRole('tab', {name: 'Escritório'}).getAttribute('aria-selected'), 'true');
  assert.equal(await planos.locator('.od-home-offer:visible').count(), 1);
  assert.equal(await planos.locator('.od-home-offer:visible').getAttribute('id'), 'plano-escritorio');
}

async function testarProdutosProcessuais(page) {
  const secao = page.locator('#processos');
  const radios = secao.getByRole('radio');
  const painel = secao.locator('.pj-exemplo:visible');
  assert.equal(await radios.count(), 5);
  assert.equal(await radios.first().isChecked(), true);
  await rolarAte(page, '.pj-painel');
  for (const [i, radio] of (await radios.all()).entries()) {
    if (i > 0) await radios.nth(i - 1).press('ArrowRight');
    assert.equal(await radio.isChecked(), true);
    assert.equal(await painel.count(), 1);
    assert.equal(await painel.getAttribute('id'), await radio.getAttribute('aria-controls'));
    assert.equal(await painel.locator('li:visible').count(), 3);
    // Uma aba azul com z-index negativo cobria a folha durante a animação de troca.
    assert.equal(await painel.locator('.pj-folha').evaluate(el =>
      getComputedStyle(el, '::before').content === 'none'), true);
    await painel.locator('img').evaluateAll(lista => Promise.all(lista.map(img => {
      img.loading = 'eager';
      return img.decode();
    })));
    const cortes = await secao.evaluate(el => [...el.querySelectorAll('label, strong, li, span, p, h2, h3')].some(no =>
      no.clientWidth > 1 && no.scrollWidth > no.clientWidth + 1,
    ));
    assert.equal(cortes, false, 'Texto cortado em Produtos processuais');
  }
  await radios.first().check();
  assert.equal(await painel.getAttribute('id'), 'produto-busca');
}

async function capturarFicha(page, prefixo, estado) {
  const {width, height} = page.viewportSize();
  if (![390, 1440].includes(width)) return;
  await page.mouse.move(0, 0);
  await page.evaluate(() => window.scrollTo({top: 0, behavior: 'instant'}));
  const topo = await page.locator('#topo').boundingBox();
  // Na tela estreita e com o detalhe aberto, a ficha se estende além da primeira dobra.
  await page.screenshot({
    path: `${prefixo}-${estado}.png`, fullPage: true, animations: 'disabled',
    clip: {x: 0, y: 0, width, height: Math.max(height, Math.ceil(topo.y + topo.height))},
  });
}

async function aguardarAbertura(page) {
  await rolarAte(page, '.rede__corpo');
  await page.waitForFunction(() => !document.querySelector('.rede__particulas, .rede__corpo--espera, .rede__corpo--nasce'),
    null, {timeout: Math.max(15000, timeout)});
  await page.evaluate(() => scrollTo({top: 0, behavior: 'instant'}));
}

async function testarAbertura() {
  for (const [acao, reducedMotion] of [['clique', 'no-preference'], ['foco', 'no-preference'], ['parado', 'reduce']]) {
    const ctx = await contexto({viewport: {width: 1366, height: 800}, reducedMotion});
    try {
      const page = await ctx.newPage();
      const erros = [];
      page.on('pageerror', erro => erros.push(erro.message));
      await carregar(page, '/');
      const canvas = page.locator('.rede__particulas');
      if (acao === 'parado') {
        assert.equal(await canvas.count(), 0, 'Movimento reduzido mostra a ficha direto');
      } else {
        assert.equal(await canvas.count(), 1);
        assert.equal(await canvas.getAttribute('aria-hidden'), 'true');
        if (acao === 'clique') await canvas.click();
        else await page.locator('[data-rede-card]').first().focus();
        await page.waitForFunction(() => !document.querySelector('.rede__particulas'), null, {timeout: 3000});
      }
      assert.equal(await page.locator('.rede__achados > li').last().evaluate(el => getComputedStyle(el).opacity), '1');
      assert.deepEqual(erros, []);
    } finally {
      await ctx.close();
    }
  }
}

async function testarFicha(page, prefixo) {
  await aguardarAbertura(page);
  const ficha = page.locator('figure[data-rede]');
  const linhas = await ficha.locator('button[data-rede-card]').all();
  const pdf = ficha.getByRole('link', {name: 'Ver em PDF', exact: true});
  const convite = ficha.locator('[data-convite-ficha="caso"]');
  const indicacaoAtiva = await page.locator('link[href*="/css/convite-ficha.css"]').count() === 1;
  const urlPdf = new URL('/binary_files/exemplos/relatorio-exemplo-home.pdf', base).href;
  const caixa = await ficha.boundingBox();
  const compacta = caixa.width <= 490;
  const posicao = () => page.evaluate(() => ({
    y: scrollY,
    hash: location.hash,
    titulo: document.querySelector('#topo h1').getBoundingClientRect().top,
    ficha: document.querySelector('[data-rede]').getBoundingClientRect().top,
  }));
  assert.equal(linhas.length, 5);
  assert.equal(await ficha.locator('[aria-expanded="false"]').count(), 5);
  assert.equal(await ficha.locator('dl:visible').count(), 0);
  assert.equal(await convite.count(), Number(indicacaoAtiva));
  assert.equal(await convite.isVisible(), false);
  assert.equal(await pdf.getAttribute('href'), urlPdf);
  assert.equal(await pdf.getAttribute('target'), '_blank');
  assert.equal(await pdf.getAttribute('rel'), 'noopener');
  assert.equal(await pdf.locator('svg').isVisible(), true);
  assert.equal(await pdf.locator('span').isVisible(), !compacta);
  assert.equal(await ficha.getByText('Dados fictícios', {exact: true}).filter({visible: true}).count(), 1);
  assert.equal(await ficha.locator('.rede__cpf').innerText(), compacta ? 'Regular' : 'CPF regular');
  assert.equal(await ficha.locator('.rede__data').isVisible(), !compacta);
  await capturarFicha(page, prefixo, 'fechada');

  for (const [i, botao] of linhas.entries()) {
    const id = await botao.getAttribute('aria-controls');
    const painel = ficha.locator('#' + id);
    assert.equal(await painel.count(), 1);
    assert.equal(await painel.isVisible(), false);
    await rolarAte(page, `[aria-controls="${id}"]`);
    const antes = await posicao();
    if (i === 0) await botao.press('Enter');
    else await botao.click();
    await page.waitForFunction(alvo => {
      const seta = document.querySelector(`[aria-controls="${alvo}"] .rede__seta`);
      return new DOMMatrixReadOnly(getComputedStyle(seta).transform).b === 1;
    }, id);
    assert.deepEqual(await posicao(), antes, 'Abrir um detalhe não deve mover o topo nem navegar');
    assert.equal(await botao.getAttribute('aria-expanded'), 'true');
    assert.equal(await ficha.locator('[aria-expanded="true"]').count(), 1);
    assert.equal(await ficha.locator('dl:visible').count(), 1);
    assert.equal(await painel.locator('dt:visible').count(), 4);
    assert.equal(await painel.locator('dd:visible').count(), 4);
    assert.equal(await painel.getByRole('link', {name: /\(PDF\)/}).getAttribute('href'), urlPdf);
    assert.equal(await convite.isVisible(), indicacaoAtiva && i === 1);
    if (i === 0) {
      const linhasCnpj = await painel.getByText('00.000.000/0001-00', {exact: true}).evaluate(campo => {
        const trecho = document.createRange();
        trecho.selectNodeContents(campo);
        return trecho.getClientRects().length;
      });
      assert.equal(linhasCnpj, 1, 'CNPJ quebrado no detalhe de Empresas');
    }
    const medidas = await painel.evaluate(el => {
      const pos = no => no.getBoundingClientRect();
      const [a, b, c, d] = [...el.querySelectorAll('dt')].map(pos);
      const campo = el.querySelector('dd');
      const ficha = el.closest('[data-rede]');
      const visiveis = [...ficha.querySelectorAll('*')].filter(no => no.getClientRects().length);
      return {
        legivel: visiveis.every(no => parseFloat(getComputedStyle(no).fontSize) >= 14),
        toques: visiveis.filter(no => no.matches('button, a')).every(no => pos(no).height >= 44 && pos(no).width >= 44),
        duasColunas: a.x === c.x && b.x === d.x && a.x < b.x && a.y === b.y && c.y === d.y && a.bottom <= pos(campo).top,
        abaixo: Math.abs(pos(el.previousElementSibling).bottom - pos(el).top) < 1,
        cortes: [...el.querySelectorAll('dt, dd, a')].some(no => no.scrollWidth > no.clientWidth + 1),
        largura: document.documentElement.scrollWidth <= innerWidth,
      };
    });
    assert.deepEqual(medidas, {legivel: true, toques: true, duasColunas: true, abaixo: true, cortes: false, largura: true}, id);
    if (i === 1) await capturarFicha(page, prefixo, 'imoveis');
  }
  await linhas.at(-1).press('Space');
  assert.equal(await ficha.locator('[aria-expanded="false"]').count(), 5);
  assert.equal(await ficha.locator('dl:visible').count(), 0);
  await page.emulateMedia({reducedMotion: 'reduce'});
  assert.equal(await ficha.locator('.rede__seta').first().evaluate(el => getComputedStyle(el).transitionDuration), '0s');
  await page.emulateMedia({reducedMotion: 'no-preference'});
}

async function testarPagina(caminho, width, height, theme) {
  const celular = width < 700;
  const ctx = await contexto({viewport: {width, height}, isMobile: celular, hasTouch: celular});
  const nome = caminho.slice(1) || 'home';
  const prefixo = `${saida}/${nome}-${width}x${height}-${theme}`;
  const item = {caminho, width, height, theme};
  relatorio.push(item);

  await ctx.addInitScript(t => localStorage.setItem('oficialdata-theme', t), theme);
  const page = await ctx.newPage();
  try {
    const erros = [];
    page.on('pageerror', erro => erros.push(erro.message));
    await carregar(page, caminho);
    assert.equal(await page.locator('html').getAttribute('data-theme'), theme);
    const barra = page.locator('.barra-fixa');
    const consentimento = page.locator('#cookie-consent-banner');
    await consentimento.waitFor({state: 'visible'});
    await barra.waitFor({state: 'hidden'});
    item.cookies = (await consentimento.boundingBox()).height;
    if (width === 390) assert.ok(item.cookies <= 112, `Aviso de cookies: ${item.cookies}px`);

    if (celular) {
      assert.deepEqual(await medirToques(page), [], 'Alvos abaixo de 44 px com aviso de cookies');
      await page.evaluate(() => window.scrollTo({top: innerHeight * 1.5, behavior: 'instant'}));
      await barra.waitFor({state: 'hidden'});
    }
    await page.locator('#cookie-consent-reject').click();

    if (celular) {
      item.topoAposUmaTelaEMeia = await page.locator('#topo').evaluate(el => el.getBoundingClientRect().bottom);
      if (item.topoAposUmaTelaEMeia > 0) {
        await barra.waitFor({state: 'hidden'});
        await page.evaluate(() => {
          const topo = document.querySelector('#topo').getBoundingClientRect();
          window.scrollBy({top: topo.bottom + 1, behavior: 'instant'});
        });
      }
      if (caminho === '/') await rolarAte(page, '#descobre');
      await barra.waitFor({state: 'visible'});
      await page.waitForFunction(() => Math.abs(document.querySelector('.barra-fixa').getBoundingClientRect().bottom - innerHeight) < 1);
      assert.equal(Math.round((await barra.boundingBox()).height), 72);
      assert.equal(await page.locator('body').evaluate(el => getComputedStyle(el).paddingBottom), '88px');
      if (width === 390) await page.screenshot({path: `${prefixo}-barra.png`});
      item.contrasteBarra = await medirContraste(page, ['.barra-fixa__cta', '.barra-fixa__whats']);
      await rolarAte(page, caminho === '/' ? '[data-cta-final]' : '#fechamento');
      await barra.waitFor({state: 'hidden'});
      await rolarAte(page, '.od-home-footer');
      await barra.waitFor({state: 'hidden'});
      assert.deepEqual(await medirToques(page), [], 'Alvos abaixo de 44 px');
      if (caminho === '/') item.alturasCategorias = await medirCategoria(page);
      await testarSeletores(page);
    } else {
      await barra.waitFor({state: 'hidden'});
      assert.equal(await page.locator('[data-como-funciona] [data-tela]:visible').count(), 3);
      assert.equal(await page.locator('[data-home-planos] .od-home-offer:visible').count(), 3);
    }

    const menu = page.locator('#mobile-menu-btn');
    const compacto = await menu.isVisible();
    if (compacto) await menu.click();
    if (celular) assert.deepEqual(await medirToques(page), [], 'Alvos abaixo de 44 px com menu aberto');
    const toggle = page.locator('[data-theme-toggle]:visible').first();
    for (const esperado of [theme === 'dark' ? 'light' : 'dark', theme]) {
      await toggle.click();
      await page.waitForFunction(t => document.documentElement.dataset.theme === t, esperado);
      await page.evaluate(() => Promise.allSettled(document.getAnimations().filter(animacao =>
        animacao.effect?.pseudoElement?.startsWith('::view-transition'),
      ).map(animacao => animacao.finished)));
    }
    if (compacto) await menu.click();

    await page.evaluate(() => window.scrollTo({top: 0, behavior: 'instant'}));
    item.largura = await page.evaluate(() => ({
      conteudo: document.documentElement.scrollWidth,
      viewport: document.documentElement.clientWidth,
    }));
    assert.ok(item.largura.conteudo <= item.largura.viewport, `Rolagem lateral: ${JSON.stringify(item.largura)}`);

    const cortes = await page.evaluate(() => {
      const erros = [];
      for (const el of document.querySelectorAll('.rede__documento, .fecho-ficha__quem span, .descobre__ex-sub, .pub-ficha__papel')) {
        const numero = el.textContent.match(/\d{2,3}\.\d{3}\.\d{3}(?:\/\d{4})?-\d{2}/);
        if (!numero) continue;
        const trecho = document.createRange();
        trecho.setStart(el.firstChild, numero.index);
        trecho.setEnd(el.firstChild, numero.index + numero[0].length);
        if (trecho.getClientRects().length > 1) erros.push(el.textContent);
      }
      for (const el of document.querySelectorAll('.descobre__painel, .pub-linha__txt, .fecho-linha__rotulo, .rede__valor, .rede__rotulo, .rede__cab, .rede__linha')) {
        if (el.getBoundingClientRect().right > innerWidth || el.scrollWidth > el.clientWidth + 1) erros.push(el.className);
      }
      for (const el of document.querySelectorAll('.cf-mock, .cf-item, .cf-campo, .cf-pdf, .passo-barra, .passo-corpo > div')) {
        if (el.scrollWidth > el.clientWidth + 1) erros.push(el.className);
      }
      const cpf = document.querySelector('.cf-campo__valor, .passo-cpf strong').getBoundingClientRect();
      const consultar = document.querySelector('.cf-campo__botao, .passo-cpf i').getBoundingClientRect();
      if (cpf.bottom <= consultar.top || cpf.top >= consultar.bottom) erros.push('CPF e confirmação em linhas diferentes');
      return erros;
    });
    assert.deepEqual(cortes, [], 'Documentos quebrados ou texto fora da ficha');

    if (caminho === '/') {
      const rede = page.locator('[data-rede]');
      const cards = await rede.locator('[data-rede-card]:visible').all();
      assert.equal(cards.length, 5);
      assert.equal(await page.locator('#fechamento, [href$="#fechamento"]').count(), 0);
      assert.equal(await rede.locator('.rede__negativas svg:visible').count(), 3);
      const icones = await page.locator(':is(#topo, #descobre) use[href^="#od-cat-"]').evaluateAll(lista =>
        lista.filter(icone => icone.ownerSVGElement.getClientRects().length).map(icone => icone.getBBox().width),
      );
      // Quatro na ficha, seis nas abas, seis nos resultados e um no botão do catálogo.
      assert.equal(icones.length, 17);
      assert.ok(icones.every(largura => largura > 0), 'Ícone de assunto sem desenho');
      const iniciar = page.locator('#topo .home-cta').first();
      assert.equal(await iniciar.getAttribute('href'), new URL('/cadastro', base).href);
      const botao = await iniciar.boundingBox();
      assert.ok(botao.y >= 0 && botao.y + botao.height <= height, 'CTA fora da primeira tela');
      const caixa = await rede.boundingBox();
      item.ficha = {largura: caixa.width, altura: caixa.height, fim: caixa.y + caixa.height};
      const medidas = await Promise.all(cards.map(card => card.boundingBox()));
      for (const [i, a] of medidas.entries()) {
        assert.ok(a.x >= caixa.x - 1 && a.x + a.width <= caixa.x + caixa.width + 1, 'Card foge da rede');
        for (const b of medidas.slice(i + 1)) {
          assert.ok(a.x >= b.x + b.width || b.x >= a.x + a.width || a.y >= b.y + b.height || b.y >= a.y + a.height, 'Cards sobrepostos');
        }
      }
      const api = await page.evaluate(() => {
        const r = s => document.querySelector(s).getBoundingClientRect();
        const [t, c, sa] = ['.home-api__texto', '.home-api__codigo', '.home-api__saida'].map(r);
        const cruza = (a, b) => a.left < b.right && b.left < a.right && a.top < b.bottom && b.top < a.bottom;
        return {cruza: cruza(t, c) || cruza(t, sa) || cruza(c, sa)};
      });
      assert.equal(api.cruza, false, 'Blocos da seção da API sobrepostos');
      if (width === 390) {
        // O topo agora inclui a ficha fechada com os cinco resultados.
        const tetos = {topo: 1250, descobre: 1400, 'como-funciona': 780, processos: 930, planos: 980, api: 1060};
        for (const [id, teto] of Object.entries(tetos)) {
          const altura = await page.locator(`#${id}`).evaluate(el => el.getBoundingClientRect().height);
          assert.ok(altura <= teto, `#${id} com ${Math.round(altura)} px a 390 (teto ${teto})`);
        }
      }
      if (width === 390) assert.ok(caixa.height <= 680, 'Ficha fechada muito alta no celular');
      if (width >= 1100) {
        assert.ok(caixa.height <= 610, 'Ficha fechada muito alta no computador');
        assert.ok(item.ficha.fim <= height, 'Ficha fora da primeira tela');
        for (const elemento of await page.locator('#topo h1, .home-topo__acoes a').all()) {
          const rect = await elemento.boundingBox();
          assert.ok(rect.y >= 0 && rect.y + rect.height <= height, 'Título ou ação fora da primeira tela');
        }
        const faixa = await page.locator('[data-fontes-oficiais]').boundingBox();
        assert.ok(faixa.y + faixa.height <= height + 1, 'Topo e logos das fontes passam da primeira tela');
      }
    } else {
      assert.equal(await page.locator('#fechamento [data-fecho-ficha]').count(), 1);
      assert.equal(await page.locator('[data-rede-card]').count(), 0);
      const link = page.locator('#fechamento a[href$=".pdf"]');
      assert.equal(await link.getAttribute('href'), new URL('/binary_files/exemplos/relatorio-exemplo-' + nome + '.pdf', base).href);
    }

    await page.screenshot({path: `${prefixo}-topo.png`});
    item.contraste = await medirContraste(page, [
      '.home-topo__olho', '.home-topo__apoio', '.home-topo__nota', '.home-topo__cnpj',
      '.home-topo .home-cta', '#topo .contato-especialista', '.pj-cab a', '.pj-produto', '.pj-abrev', '.pj-nota', '.rede__cab', '.rede__fonte', '.rede__pdf',
      '.como-funciona__olho', '.cf-nota', '.cf-estado', '.cf-total', '.cf-origem', '.cf-campo__botao', '.pub-topo__cta',
      '.fecho__texto p', '.fecho__cta', '.fecho .contato-especialista', '.home-api .contato-especialista', '.fecho-linha__rotulo',
      '.rede__rotulo', '.rede__valor', '.rede__documento', '.rede__selo', '.rede__selo--alerta', '.rede__negativas', '.rede__detalhe dt', '.rede__detalhe dd',
      '.descobre__catalogo', '.duvidas-home summary', '.duvidas-home__resposta p', '.duvidas-home__exemplos a', '.convite-final p', '.convite-final .contato-especialista',
      '.home-api__texto p', '.home-api__codigo code', '.home-api__pontos a',
    ]);
    for (const [seletor, contraste] of Object.entries({...item.contraste, ...item.contrasteBarra})) {
      assert.ok(contraste >= 4.5, `Contraste de ${seletor}: ${contraste.toFixed(2)}:1`);
    }

    if (width === 390 || width === 1440) {
      for (const linha of await page.locator('[data-fecho-linha]').all()) {
        await linha.evaluate(el => el.scrollIntoView({block: 'center', behavior: 'instant'}));
      }
      await page.waitForFunction(() => [...document.querySelectorAll('[data-fecho-linha]')].every(el => getComputedStyle(el).opacity === '1'));
      await page.evaluate(() => window.scrollTo({top: 0, behavior: 'instant'}));
      await page.screenshot({path: `${prefixo}-pagina.png`, fullPage: true});
    }
    if (caminho === '/') {
      await testarFicha(page, prefixo);
      await testarProdutosProcessuais(page);
      await testarDuvidas(page);
      await testarCatalogo(page);
      await page.locator('#como-funciona a[href="#topo"]').click();
      await page.waitForFunction(() => document.activeElement.id === 'topo' && scrollY === 0);
      await page.evaluate(() => { location.hash = 'cat-veiculos'; });
      await page.waitForFunction(() => document.getElementById('aba-cat-veiculos').getAttribute('aria-selected') === 'true');
      assert.equal(await page.locator('#cat-veiculos').isVisible(), true);
    }
    assert.deepEqual(erros, [], 'Erros JavaScript');
    item.ok = true;
  } catch (erro) {
    item.erro = erro.message;
    await page.screenshot({path: `${prefixo}-falha.png`, timeout: 5000}).catch(() => {});
    console.error(`${caminho} ${width}x${height} ${theme}: ${erro.message}`);
  } finally {
    await ctx.close();
  }
}

async function testarCatalogo(page) {
  const modal = page.locator('#modal-catalogo');
  const filtro = modal.locator('[data-cat-assunto][aria-pressed="true"]');
  const busca = modal.locator('[data-cat-busca]');
  await page.locator('#aba-cat-pessoas').click();
  await rolarAte(page, '#cat-pessoas .descobre__cta');
  await page.locator('#cat-pessoas .descobre__cta').click();
  await modal.waitFor({state: 'visible'});
  assert.equal(await filtro.getAttribute('data-cat-assunto'), 'pessoas');
  await busca.fill('matrícula');
  await modal.locator('[data-fechar]').click();

  const geral = page.getByRole('button', {name: 'Ver catálogo de consultas', exact: true});
  await geral.press('Enter');
  await modal.waitFor({state: 'visible'});
  assert.equal(await filtro.getAttribute('data-cat-assunto'), '');
  assert.equal(await busca.inputValue(), '');
  await page.keyboard.press('Escape');
  await modal.waitFor({state: 'hidden'});
  assert.ok(await geral.evaluate(el => document.activeElement === el));
}

async function testarDuvidas(page) {
  const faq = page.locator('#duvidas');
  const abertas = faq.locator('details[open]');
  assert.equal(await abertas.count(), 1);
  assert.equal(await faq.locator('details').first().getAttribute('open'), '');
  const pagamento = faq.locator('details').nth(1);
  await pagamento.locator('summary').press('Enter');
  await pagamento.locator('dl').waitFor({state: 'visible'});
  await page.waitForFunction(() => !document.querySelector('#duvidas [data-animando]'));
  assert.equal(await abertas.count(), 2);
  await pagamento.locator('summary').press('Space');
  await pagamento.locator('dl').waitFor({state: 'hidden'});
  assert.equal(await abertas.count(), 1);
}

async function testarSemJavaScript() {
  const ctx = await contexto({viewport: {width: 320, height: 640}, isMobile: true, hasTouch: true, javaScriptEnabled: false});
  try {
    const page = await ctx.newPage();
    for (const caminho of PAGINAS) {
      await carregar(page, caminho);
      assert.equal(await page.locator('[data-como-funciona] [data-tela]:visible').count(), 3);
      assert.equal(await page.locator('[data-home-planos] .od-home-offer:visible').count(), 3);
      assert.equal(await page.locator('.barra-fixa:visible').count(), 0);
      if (caminho === '/') {
        assert.equal(await page.locator('[data-descobre-painel]:visible').count(), 6);
        await testarProdutosProcessuais(page);
        await testarDuvidas(page);
        assert.equal(await page.locator('[data-rede-card]:visible:disabled').count(), 5);
        assert.equal(await page.locator('#fechamento').count(), 0);
        const pdf = page.getByRole('link', {name: 'Ver em PDF', exact: true});
        assert.equal(await pdf.getAttribute('href'), new URL('/binary_files/exemplos/relatorio-exemplo-home.pdf', base).href);
        await page.locator('#como-funciona a[href="#topo"]').click();
        assert.equal(new URL(page.url()).hash, '#topo');
      }
    }
  } finally {
    await ctx.close();
  }
}

try {
  for (const caminho of PAGINAS) {
    for (const [width, height] of telas) {
      for (const theme of ['light', 'dark']) await testarPagina(caminho, width, height, theme);
    }
  }
  await testarAbertura();
  await testarSemJavaScript();
} finally {
  writeFileSync(`${saida}/relatorio.json`, JSON.stringify({excecoesToque, paginas: relatorio}, null, 2));
  await browser.close();
}

assert.ok(relatorio.every(item => item.ok), 'Há falhas no relatório');
console.log(`OK: ${relatorio.length} combinações e cinco páginas sem JavaScript. Capturas em ${saida}`);
