// HOME_URL=http://127.0.0.1:18099/ node tests/Frontend/home-investigacao.test.mjs
// HOME_QA_OUT, PLAYWRIGHT_MODULE e CHROMIUM_PATH podem apontar para recursos da máquina de QA.
import {mkdirSync, writeFileSync} from 'node:fs';
import assert from 'node:assert/strict';

const {chromium} = await import(process.env.PLAYWRIGHT_MODULE ?? '../../video/node_modules/playwright/index.mjs');
const base = new URL(process.env.HOME_URL || 'https://oficialdata.com.br/');
const saida = process.env.HOME_QA_OUT ?? new URL('../../assets-privados/criativos/landing-home-2026-12/celular-qa', import.meta.url).pathname;
const PAGINAS = ['/', '/advocacia', '/imobiliarias', '/credito-e-cobranca', '/empresas'];
// 768 e 1024 entraram na revisão do PR #356: a API quebrava só entre 700 e 1099 px e nenhuma tela daqui pegava.
const telas = [[320, 640], [390, 844], [768, 1024], [1024, 768], [1366, 657], [1440, 900]];
const browser = await chromium.launch({executablePath: process.env.CHROMIUM_PATH, args: ['--no-sandbox']});
const relatorio = [];
const excecoesToque = [
  // Link corrido no texto legal. Os botões de decisão ao lado têm 44 px.
  '.cookie-consent-copy a',
];
mkdirSync(saida, {recursive: true});

async function contexto(opcoes) {
  const ctx = await browser.newContext({locale: 'pt-BR', ...opcoes});
  if (['127.0.0.1', 'localhost'].includes(base.hostname)) {
    await ctx.route('**/*', rota => new URL(rota.request().url()).origin === base.origin ? rota.continue() : rota.abort());
  }
  return ctx;
}

async function carregar(page, caminho) {
  page.setDefaultTimeout(5000);
  const resposta = await page.goto(new URL(caminho, base).href, {waitUntil: 'load', timeout: 15000});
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
    assert.equal(await page.locator('[data-descobre-painel]:visible').count(), 1);
  }
  assert.equal(new Set(alturas).size, 1, `Alturas por categoria: ${alturas}`);
  return alturas;
}

async function testarSeletores(page) {
  const secao = page.locator('[data-como-funciona]');
  const abas = secao.getByRole('tab');
  await rolarAte(page, '.como-funciona__passos');
  await abas.nth(0).focus();
  await abas.nth(0).press('ArrowRight');
  await page.waitForFunction(() => {
    const tela = document.querySelector('#como-tela-2').getBoundingClientRect();
    return Math.abs(tela.left - document.querySelector('.como-funciona__telas').getBoundingClientRect().left) < 1;
  });
  assert.equal(await abas.nth(1).getAttribute('aria-selected'), 'true');
  await rolarAte(page, '.como-funciona__proximo');
  await secao.getByRole('button', {name: 'Próximo passo'}).click();
  await page.waitForFunction(() => {
    const tela = document.querySelector('#como-tela-3').getBoundingClientRect();
    return Math.abs(tela.left - document.querySelector('.como-funciona__telas').getBoundingClientRect().left) < 1;
  });
  await secao.locator('ol').evaluate(lista => lista.scrollTo({left: 0, behavior: 'instant'}));
  await page.waitForFunction(() => document.querySelector('#como-aba-1').getAttribute('aria-selected') === 'true');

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
      await barra.waitFor({state: 'visible'});
      await page.waitForFunction(() => Math.abs(document.querySelector('.barra-fixa').getBoundingClientRect().bottom - innerHeight) < 1);
      assert.equal(Math.round((await barra.boundingBox()).height), 72);
      assert.equal(await page.locator('body').evaluate(el => getComputedStyle(el).paddingBottom), '88px');
      if (width === 390) await page.screenshot({path: `${prefixo}-barra.png`});
      item.contrasteBarra = await medirContraste(page, ['.barra-fixa__cta', '.barra-fixa__whats']);
      await rolarAte(page, '#fechamento');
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

    if (celular) {
      await page.locator('#mobile-menu-btn').click();
      assert.deepEqual(await medirToques(page), [], 'Alvos abaixo de 44 px com menu aberto');
    }
    const toggle = page.locator('[data-theme-toggle]:visible').first();
    for (const esperado of [theme === 'dark' ? 'light' : 'dark', theme]) {
      await toggle.click();
      await page.waitForFunction(t => document.documentElement.dataset.theme === t, esperado);
      await page.evaluate(() => Promise.allSettled(document.getAnimations().filter(animacao =>
        animacao.effect?.pseudoElement?.startsWith('::view-transition'),
      ).map(animacao => animacao.finished)));
    }
    if (celular) await page.locator('#mobile-menu-btn').click();

    await page.evaluate(() => window.scrollTo({top: 0, behavior: 'instant'}));
    item.largura = await page.evaluate(() => ({
      conteudo: document.documentElement.scrollWidth,
      viewport: document.documentElement.clientWidth,
    }));
    assert.ok(item.largura.conteudo <= item.largura.viewport, `Rolagem lateral: ${JSON.stringify(item.largura)}`);

    if (caminho === '/') {
      const rede = page.locator('[data-rede]');
      const cards = await rede.locator('[data-rede-card]:visible').all();
      assert.equal(cards.length, celular ? 4 : 8);
      const caixa = await rede.boundingBox();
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
        // Tetos medidos na revisão do PR #356 (10/12/2026): seções novas não podem crescer sem ninguém ver.
        const tetos = {descobre: 1400, 'como-funciona': 780, planos: 980, api: 1060, fechamento: 1300};
        for (const [id, teto] of Object.entries(tetos)) {
          const altura = await page.locator(`#${id}`).evaluate(el => el.getBoundingClientRect().height);
          assert.ok(altura <= teto, `#${id} com ${Math.round(altura)} px a 390 (teto ${teto})`);
        }
      }
      if (width >= 1100) {
        const faixa = await page.locator('#para-quem').boundingBox();
        assert.ok(faixa.y + faixa.height <= height + 1, 'Topo e faixa passam da primeira tela');
      }
    }

    await page.screenshot({path: `${prefixo}-topo.png`});
    item.contraste = await medirContraste(page, [
      '.fecho__texto p', '.fecho__cta', '.fecho__cta--contorno', '.fecho-linha__rotulo',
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

async function testarSemJavaScript() {
  const ctx = await contexto({viewport: {width: 320, height: 640}, isMobile: true, hasTouch: true, javaScriptEnabled: false});
  try {
    const page = await ctx.newPage();
    for (const caminho of PAGINAS) {
      await carregar(page, caminho);
      assert.equal(await page.locator('[data-como-funciona] [data-tela]:visible').count(), 3);
      assert.equal(await page.locator('[data-home-planos] .od-home-offer:visible').count(), 3);
      assert.equal(await page.locator('.barra-fixa:visible').count(), 0);
      if (caminho === '/') assert.equal(await page.locator('[data-descobre-painel]:visible').count(), 6);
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
  await testarSemJavaScript();
} finally {
  writeFileSync(`${saida}/relatorio.json`, JSON.stringify({excecoesToque, paginas: relatorio}, null, 2));
  await browser.close();
}

assert.ok(relatorio.every(item => item.ok), 'Há falhas no relatório');
console.log(`OK: ${relatorio.length} combinações e cinco páginas sem JavaScript. Capturas em ${saida}`);
