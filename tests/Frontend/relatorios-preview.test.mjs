import { chromium } from '../../video-demo/node_modules/playwright/index.mjs';
import { readFileSync, mkdirSync, writeFileSync } from 'node:fs';
import { execFileSync } from 'node:child_process';
import assert from 'node:assert/strict';
const root = new URL('../../', import.meta.url).pathname.replace(/\/$/, '');
const evidence = root + '/storage/app/evidencias-frontend/relatorios-preview-mobile-20261014';
mkdirSync(evidence, { recursive: true });
const fixture = readFileSync(root + '/tests/Frontend/fixtures/relatorios-trilha.php', 'utf8')
    .replace("'status' => 'processando',\n            'etapa'", "'status' => 'pronto', 'arquivo_path' => 'arquivos/preview-ficticio.pdf', 'paginas' => 3, 'semaforo' => 'verde',\n            'etapa'");
assert.ok(fixture.includes('preview-ficticio.pdf'));
const fx = JSON.parse(execFileSync('docker', ['exec', '-i', '-e', 'TRILHA_TELA=1', 'oficialdata-app-test-1', 'php', '/dev/stdin'], { input: fixture, maxBuffer: 16 * 1024 * 1024 }));
const browser = await chromium.launch({ headless: true, args: ['--no-sandbox'] });
const results = [];
try {
 for (const [width, height] of [[1440, 1000], [390, 844], [320, 568], [640, 360]]) for (const theme of ['light', 'dark']) {
    const context = await browser.newContext({ viewport: { width, height } });
    const errors = [];
    const requests = [];
    await context.addInitScript(t => { localStorage.setItem('oficialdata-theme', t); localStorage.setItem('oficialdata_theme', t); }, theme);
    await context.route('**/*', async route => {
        const req = route.request(), url = new URL(req.url());
        requests.push(req.method() + ' ' + url.pathname + url.search);
        if (url.hostname !== 'oficialdata.com.br') return route.fulfill({ body: '', contentType: req.resourceType() === 'script' ? 'application/javascript' : 'text/plain' });
        if (/^\/(build|css|js|images)\//.test(url.pathname)) {
            try { return await route.fulfill({ path: root + '/public' + url.pathname }); }
            catch { return route.fulfill({ status: 404, body: '' }); }
        }
        if (url.pathname === '/api/csrf-token') return route.fulfill({ json: { csrf_token: 'test' } });
        if (/\/visualizar$/.test(url.pathname)) return route.fulfill({ contentType: 'text/html', body: '<p>Pré-visualização simulada do PDF fictício</p>' });
        if (/^\/app\/relatorios\/\d+$/.test(url.pathname)) return route.fulfill({ json: { success: true, pedido: fx.pedidoComTrilha } });
        if (url.pathname === '/app/relatorios') return route.fulfill({ contentType: 'text/html', body: req.headers()['x-requested-with'] ? fx.relatorios : fx.layout });
        return route.fulfill({ json: { success: true, data: [], total: 0 } });
    });
    const page = await context.newPage();
    page.on('pageerror', e => errors.push(e.message));
    await page.goto(`https://oficialdata.com.br/app/relatorios?pedido=${fx.pedido.id}`);
    await page.evaluate(t => { document.documentElement.dataset.theme = t; document.documentElement.classList.toggle('dark', t === 'dark'); }, theme);
    const preview = page.locator('#rel-preview-toggle');
    await preview.waitFor({ state: 'visible' });
    assert.equal(await preview.getAttribute('aria-expanded'), 'false');
    assert.equal(await page.locator('#rel-preview-pdf').getAttribute('src'), null);
    assert.equal(requests.some(r => r.endsWith('/visualizar')), false);
    assert.equal(await preview.getAttribute('data-link'), null);
    assert.equal(await page.locator('#rel-andamento-acoes a').filter({ hasText: 'Baixar PDF' }).getAttribute('href'), fx.pedido.download_url);
    await preview.scrollIntoViewIfNeeded();
    const overflow = await page.locator('#relatorios-container').evaluate(el => el.scrollWidth > el.clientWidth + 1);
    assert.equal(overflow, false);
    await preview.hover();
    await preview.focus();
    await page.screenshot({ path: `${evidence}/${width}-${theme}.png` });
    const colors = await preview.evaluate(el => { const s = getComputedStyle(el); return {color:s.color,background:s.backgroundColor,border:s.borderColor,outline:s.outlineStyle,fontSize:s.fontSize}; });
    assert.equal(colors.outline, 'solid');
    await preview.click();
    await page.waitForFunction(() => document.querySelector('#rel-preview-pdf').contentDocument?.body?.textContent?.includes('Pré-visualização simulada'));
    assert.equal(context.pages().length, 1);
    assert.equal(await preview.getAttribute('aria-expanded'), 'true');
    assert.equal(await page.locator('#rel-preview-pdf').getAttribute('src'), fx.pedido.preview_url);
    assert.equal(await page.locator('#rel-preview-abrir').getAttribute('href'), fx.pedido.preview_url);
    assert.equal(await page.locator('#rel-preview-abrir').getAttribute('target'), '_blank');
    assert.equal(await page.locator('#rel-preview').isVisible(), true);
    const inlineOverflow = await page.locator('#relatorios-container').evaluate(el => el.scrollWidth > el.clientWidth + 1);
    assert.equal(inlineOverflow, false);
    const opposite = theme === 'dark' ? 'light' : 'dark';
    const modalBackground = await page.locator('#rel-preview').evaluate(el => getComputedStyle(el).backgroundColor);
    await page.evaluate(t => { document.documentElement.dataset.theme = t; document.documentElement.classList.toggle('dark', t === 'dark'); }, opposite);
    const oppositeBackground = await page.locator('#rel-preview').evaluate(el => getComputedStyle(el).backgroundColor);
    assert.notEqual(modalBackground, oppositeBackground);
    await page.evaluate(t => { document.documentElement.dataset.theme = t; document.documentElement.classList.toggle('dark', t === 'dark'); }, theme);
    await page.waitForTimeout(250);
    const geometry = await page.locator('#rel-preview').evaluate(el => {
        const r = el.getBoundingClientRect(), s = getComputedStyle(el);
        return {x:r.x,y:r.y,width:r.width,height:r.height,transform:s.transform,rotate:s.rotate};
    });
    assert.equal(geometry.transform, 'none');
    assert.equal(geometry.rotate, 'none');
    assert.ok(Math.abs(geometry.x + geometry.width / 2 - width / 2) < 1);
    assert.ok(Math.abs(geometry.y + geometry.height / 2 - height / 2) < 1);
    assert.equal(await page.locator('#rel-preview-baixar').getAttribute('href'), fx.pedido.download_url);
    assert.equal(await page.locator('html').evaluate(el => getComputedStyle(el).overflow), 'hidden');
    const pdfArea = await page.locator('#rel-preview-pdf').boundingBox();
    assert.ok(pdfArea.height > height * .5);
    if (width <= 640) {
        assert.equal(geometry.width, width);
        assert.equal(geometry.height, height);
        assert.ok(await page.locator('#rel-preview-fechar').evaluate(el => el.getBoundingClientRect().height >= 44));
        assert.equal(await page.locator('#rel-preview').evaluate(el => el.scrollWidth > el.clientWidth), false);
    }
    await page.screenshot({ path: `${evidence}/modal-${width}-${theme}.png` });
    await page.locator('#rel-preview-fechar').click();
    assert.equal(await page.locator('#rel-preview').isVisible(), false);
    assert.equal(await page.locator('#rel-preview-pdf').getAttribute('src'), null);
    assert.equal(await page.locator('html').evaluate(el => el.classList.contains('rel-pdf-aberto')), false);
    assert.equal(await preview.getAttribute('aria-expanded'), 'false');
    assert.equal(await preview.evaluate(el => document.activeElement === el), true);
    await preview.click();
    await page.keyboard.press('Escape');
    assert.equal(await page.locator('#rel-preview').isVisible(), false);
    await preview.click();
    if (width <= 640) await page.locator('#rel-preview-fechar').click();
    else await page.mouse.click(1, 1);
    assert.equal(await page.locator('#rel-preview').isVisible(), false);
    await page.locator('#rel-gerar-outro').click();
    assert.equal(await page.locator('#rel-preview-pdf').getAttribute('src'), null);
    assert.equal(await page.locator('#rel-preview').isVisible(), false);
    await page.locator(`[data-acompanhar="${fx.pedido.id}"]`).click();
    await preview.click();
    await page.evaluate(() => window._cleanupFunctions.relatorios());
    assert.equal(await page.locator('#rel-preview-pdf').getAttribute('src'), null);
    assert.equal(await page.locator('#rel-preview').isVisible(), false);
    assert.ok(page.url().includes(`/app/relatorios?pedido=${fx.pedido.id}`));
    assert.equal(requests.some(r => r.startsWith('POST ')), false);
    assert.deepEqual(errors, []);
    results.push({ width, theme, colors, geometry, inlineOverflow, lazy: true, close: true, reset: true, cleanup: true });
    await context.close();
 }
 writeFileSync(`${evidence}/validacao.json`, JSON.stringify(results, null, 2));
 console.log(JSON.stringify(results, null, 2));
} finally { await browser.close(); }
