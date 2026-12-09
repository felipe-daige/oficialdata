// QA visual da home "Investigação" (09/12/2026), contra produção ou contra outra base em HOME_URL.
// Uso: node tests/Frontend/home-investigacao.test.mjs            (https://oficialdata.com.br/)
//      HOME_URL=http://127.0.0.1:8099/ node tests/Frontend/home-investigacao.test.mjs
// Saída: fotos em assets-privados/criativos/landing-home-2026-12/investigacao-qa/ e o relatório JSON.
import {chromium} from '../../video/node_modules/playwright/index.mjs';
import {writeFileSync, mkdirSync} from 'node:fs';
import assert from 'node:assert/strict';

const url = process.env.HOME_URL || 'https://oficialdata.com.br/';
const out = new URL('../../assets-privados/criativos/landing-home-2026-12/investigacao-qa', import.meta.url).pathname;
mkdirSync(out, {recursive: true});

// Áreas visíveis: notebook 1366×768, notebook 1536×864, monitor 1920×1080, MacBook 1440×900 e celular.
const telas = [[1366, 657], [1536, 730], [1920, 947], [1440, 789], [390, 664]];
const browser = await chromium.launch({args: ['--no-sandbox']});
const report = [];
try {
  for (const [width, height] of telas) for (const theme of ['light', 'dark']) {
    const celular = width < 760;
    const context = await browser.newContext({viewport: {width, height}, isMobile: celular, hasTouch: celular, ignoreHTTPSErrors: true, locale: 'pt-BR'});
    await context.addInitScript(t => localStorage.setItem('oficialdata-theme', t), theme);
    const page = await context.newPage(), errors = [];
    page.on('pageerror', e => errors.push(e.message));
    const response = await page.goto(url, {waitUntil: 'networkidle'});
    assert.equal(response.status(), 200);
    await page.evaluate(() => document.fonts.ready);
    const reject = page.locator('#cookie-consent-reject');
    if (await reject.isVisible()) await reject.click();
    await page.waitForTimeout(500);

    const medida = await page.evaluate(() => {
      const topo = document.querySelector('#para-quem').getBoundingClientRect();
      const rede = document.querySelector('[data-rede]').getBoundingClientRect();
      const cards = [...document.querySelectorAll('[data-rede-card]')].map(c => c.getBoundingClientRect());
      const sobrepostos = [];
      cards.forEach((a, i) => cards.slice(i + 1).forEach((b, j) => {
        if (a.left < b.right - 1 && b.left < a.right - 1 && a.top < b.bottom - 1 && b.top < a.bottom - 1) sobrepostos.push([i, i + j + 1]);
      }));
      const foraDaRede = cards.filter(c => c.left < rede.left - 1 || c.right > rede.right + 1).length;
      const linhas = getComputedStyle(document.querySelector('.rede__linhas')).display;
      return {topoBottom: Math.round(topo.bottom + scrollY), innerHeight, scrollWidth: document.documentElement.scrollWidth, innerWidth, sobrepostos, foraDaRede, linhas};
    });

    assert.deepEqual(errors, [], `${width} ${theme}: erros de JS`);
    assert.ok(medida.scrollWidth <= medida.innerWidth + 1, `${width} ${theme}: rolagem horizontal ${JSON.stringify(medida)}`);
    assert.deepEqual(medida.sobrepostos, [], `${width} ${theme}: cards sobrepostos`);
    assert.equal(medida.foraDaRede, 0, `${width} ${theme}: card fora da rede`);
    if (width >= 1100) {
      assert.ok(medida.topoBottom <= medida.innerHeight + 1, `${width}x${height} ${theme}: topo + faixa de públicos passam da primeira tela ${JSON.stringify(medida)}`);
      assert.equal(medida.linhas, 'block');
    } else {
      assert.equal(medida.linhas, 'none');
    }

    await page.screenshot({path: `${out}/${width}x${height}-${theme}-topo.png`});
    if ([1366, 390].includes(width)) await page.screenshot({path: `${out}/${width}x${height}-${theme}-pagina.png`, fullPage: true});
    report.push({width, height, theme, ...medida});
    await context.close();
  }
} finally {
  writeFileSync(`${out}/relatorio.json`, JSON.stringify(report, null, 2));
  await browser.close();
}
console.log(`ok: ${report.length} combinações; fotos em ${out}`);
