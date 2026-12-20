import assert from 'node:assert/strict';
import {readFileSync, mkdirSync} from 'node:fs';
import {chromium} from '../Browser/Admin/playwright.mjs';
const html = readFileSync('/tmp/configuracoes-notificacoes.html', 'utf8');
const out = '/var/www/html/oficialdata/assets-privados/configuracoes-notificacoes-20261117';
mkdirSync(out, {recursive: true});
const browser = await chromium.launch({args: ['--no-sandbox']});
try {
  for (const width of [1440, 390]) for (const theme of ['light', 'dark']) {
    const page = await browser.newPage({viewport: {width, height: 1000}});
    const errors = [], writes = [];
    page.on('pageerror', error => errors.push(error.message));
    await page.addInitScript(theme => localStorage.setItem('oficialdata-theme', theme), theme);
    await page.route('**/*', async route => {
      const path = new URL(route.request().url()).pathname;
      if (route.request().method() === 'PATCH') {
        writes.push(JSON.parse(route.request().postData()));
        return route.fulfill({json: {success: true}});
      }
      if (/^\/(build|css|js|images|binary_files)\//.test(path)) {
        try { return await route.fulfill({body: readFileSync('/var/www/html/oficialdata/public' + path), contentType: ({css:'text/css',js:'application/javascript',woff2:'font/woff2',svg:'image/svg+xml'})[path.split('.').pop()] || 'image/png'}); }
        catch { return route.fulfill({status:404,body:''}); }
      }
      if (route.request().resourceType() === 'document') return route.fulfill({body:html,contentType:'text/html'});
      return route.fulfill({json:{}});
    });
    await page.goto('https://config.test/app/perfil/configuracoes');
    await page.locator('.cf-cols').waitFor();
    await page.evaluate(theme => document.documentElement.dataset.theme = theme, theme);
    await page.mouse.move(width - 5, 100);
    await page.waitForTimeout(400);
    assert.equal(await page.evaluate(() => document.documentElement.scrollWidth > innerWidth + 1), false, 'Sem overflow');
    assert.equal(await page.locator('.config-toggle-input').count(), 5);
    assert.equal(await page.locator('.config-select').count(), 5);
    // Alternar pela linha inteira salva o campo e mostra o aviso flutuante.
    await page.locator('label.cf-linha', {hasText: 'Receber resumo'}).click();
    await page.locator('#msg-config:not(.hidden)').waitFor();
    assert.deepEqual(writes[0], {campo: 'resumo_periodico', valor: true});
    await page.locator('[data-campo="resumo_frequencia"]').selectOption('mensal');
    await page.waitForTimeout(200);
    assert.deepEqual(writes[1], {campo: 'resumo_frequencia', valor: 'mensal'});
    await page.locator('.cf-wrap').screenshot({path: `${out}/${width}-${theme}.png`});
    assert.equal(errors.length, 0, errors.join('\n'));
    console.log(`${width} ${theme}: OK`);
    await page.close();
  }
} finally { await browser.close(); }
