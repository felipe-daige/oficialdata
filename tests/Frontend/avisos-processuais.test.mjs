import assert from 'node:assert/strict';
import {readFileSync, mkdirSync} from 'node:fs';
import {chromium} from '../Browser/Admin/playwright.mjs';
const html = readFileSync('/tmp/avisos-processuais.html', 'utf8');
const out = '/var/www/html/oficialdata/assets-privados/avisos-processuais-20261117';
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
      if (route.request().method() === 'POST') {
        writes.push({path, body:route.request().postData()});
        return route.fulfill({body:html,contentType:'text/html'});
      }
      if (/^\/(build|css|js|images|binary_files)\//.test(path)) {
        try { return await route.fulfill({body: readFileSync('/var/www/html/oficialdata/public' + path), contentType: ({css:'text/css',js:'application/javascript',woff2:'font/woff2',svg:'image/svg+xml'})[path.split('.').pop()] || 'image/png'}); }
        catch { return route.fulfill({status:404,body:''}); }
      }
      if (route.request().resourceType() === 'document') return route.fulfill({body:html,contentType:'text/html'});
      return route.fulfill({json:{}});
    });
    await page.goto('https://avisos.test/app/processos/avisos');
    await page.locator('#aviso-regras').waitFor();
    await page.evaluate(theme => document.documentElement.dataset.theme = theme, theme);
    await page.mouse.move(width - 5, 100);
    await page.waitForTimeout(400);
    await page.screenshot({path:`${out}/${width}-${theme}-viewport.png`});
    await page.locator('#aviso-regras').locator('..').screenshot({path:`${out}/${width}-${theme}-regras.png`});
    assert.equal(await page.evaluate(() => document.documentElement.scrollWidth > innerWidth + 1), false, 'Sem overflow');
    assert.equal(await page.locator('select[name^="regras["]').count(),12);
    await page.locator('select[name^="regras["]').first().focus();
    await page.keyboard.press('ArrowDown');
    await page.getByRole('button', {name:'Salvar regras deste escopo'}).click();
    await page.waitForLoadState();
    assert.equal(writes.length,1);
    assert.equal(new URLSearchParams(writes[0].body).get('escopo'),'processo');
    assert.equal([...new URLSearchParams(writes[0].body).keys()].filter(key=>key.startsWith('regras[')).length,12);
    const toggle = page.locator('[data-theme-toggle]:visible').first();
    const before = await page.locator('html').getAttribute('data-theme');
    await toggle.click();
    assert.notEqual(await page.locator('html').getAttribute('data-theme'),before);
    await page.locator('a[data-escopo="cliente"]').click();
    await page.waitForURL(url => url.searchParams.get('escopo') === 'cliente');
    const changed = new URL(page.url());
    assert.equal(changed.searchParams.get('escopo'),'cliente');
    assert.equal(changed.searchParams.has('escopo_id'),false,'Troca de escopo não reutiliza ID anterior');
    assert.equal(errors.length,0,errors.join('\n'));
    console.log(`${width} ${theme}: OK`);
    await page.close();
  }
} finally { await browser.close(); }
