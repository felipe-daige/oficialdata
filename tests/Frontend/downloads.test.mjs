import { chromium } from '../../video-demo/node_modules/playwright/index.mjs';
import { readFileSync } from 'node:fs';
import assert from 'node:assert/strict';
const manifest = JSON.parse(readFileSync('public/build/manifest.json'));
const css = manifest['resources/css/app.css'].file;
const motion = manifest['resources/js/motion.js'].file;
const browser = await chromium.launch({ headless: true, args: ['--no-sandbox'] });
try {
    for (const width of [1440, 390]) for (const theme of ['light', 'dark']) {
        const page = await browser.newPage({ viewport: { width, height: 900 } });
        const errors = [], requests = [];
        page.on('pageerror', e => errors.push(e.message));
        let respond;
        const html = `<html data-theme="${theme}"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><link rel="stylesheet" href="/build/${css}"></head><body><main id="app"><a id="pdf" href="/app/test.pdf" target="_blank">Baixar PDF</a><button id="post" onclick="Downloads.form(document.getElementById('form'),{button:this})">Exportar seleção</button><form id="form" action="/app/exportar-pdf" method="POST"><input name="ids[]" value="7"><input name="senha" value="1"></form></main><script type="module" src="/build/${motion}"></script></body></html>`;
        await page.route('**/*', async route => {
            const url = new URL(route.request().url());
            if (url.pathname.startsWith('/build/')) return route.fulfill({ body: readFileSync('public' + url.pathname), contentType: url.pathname.endsWith('.css') ? 'text/css' : 'application/javascript' });
            if (url.pathname === '/') return route.fulfill({ body: html, contentType: 'text/html' });
            requests.push(route.request());
            await new Promise(resolve => { respond = resolve; });
            return route.fulfill({ status: 403, body: '<p>Não autorizado</p>', contentType: 'text/html' });
        });
        await page.goto('https://oficialdata.com.br/');
        await page.waitForFunction(() => window.Downloads);
        await page.locator('#pdf').click();
        await page.waitForFunction(() => document.querySelector('iframe')?.src.includes('download_token'));
        await page.waitForTimeout(150);
        assert.equal(requests.length, 1);
        await page.evaluate(() => { for (let i = 0; i < 10; i++) document.querySelector('#pdf').click(); });
        await page.waitForTimeout(100);
        assert.equal(requests.length, 1, 'Cliques repetidos dispararam downloads');
        assert.equal(await page.locator('.download-progress').isVisible(), true);
        await page.keyboard.press('Escape');
        assert.equal(await page.locator('.download-progress').isVisible(), true);
        await page.evaluate(() => document.cookie = 'od_download_d00000000000000000000000000000000=1; path=/');
        await page.waitForTimeout(250);
        assert.equal(await page.locator('.download-progress').isVisible(), true, 'Cookie de outra aba encerrou o modal');
        await page.screenshot({ path: `/tmp/download-modal-${width}-${theme}.png` });
        const colors = await page.locator('.download-progress').evaluate(el => ({ bg: getComputedStyle(el).backgroundColor, color: getComputedStyle(el).color, width: el.getBoundingClientRect().width }));
        assert.equal(colors.bg, theme === 'dark' ? 'rgb(23, 31, 38)' : 'rgb(255, 255, 255)');
        assert(colors.width <= width - 32);
        const token = new URL(requests[0].url()).searchParams.get('download_token');
        await page.evaluate(token => document.cookie = `od_download_${token}=1; path=/`, token);
        await page.waitForFunction(() => !document.querySelector('.download-progress'));
        respond();
        await page.waitForTimeout(100);
        let dialogMessage;
        page.on('dialog', async dialog => { dialogMessage = dialog.message(); await dialog.dismiss(); });
        await page.locator('#post').click();
        await page.waitForTimeout(150);
        assert.equal(requests.length, 2);
        assert.match(requests[1].postData(), /ids%5B%5D=7/);
        assert.match(requests[1].postData(), /senha=1/);
        await page.evaluate(() => { for (let i = 0; i < 10; i++) document.querySelector('#post').click(); });
        assert.equal(requests.length, 2);
        respond();
        await page.waitForFunction(() => !document.querySelector('.download-progress'));
        assert.equal(await page.locator('#post').isDisabled(), false);
        assert(dialogMessage?.includes('Não foi possível'));
        // Swaps do SPA mantêm a delegação e a alternância de tema.
        await page.evaluate(theme => {
            document.documentElement.dataset.theme = theme === 'dark' ? 'light' : 'dark';
            document.querySelector('#app').innerHTML = '<a id="novo" href="/app/relatorios/1/baixar">Baixar PDF</a>';
        }, theme);
        await page.locator('#novo').click();
        await page.waitForTimeout(150);
        assert.equal(requests.length, 3);
        respond();
        await page.waitForFunction(() => !document.querySelector('.download-progress'));
        assert.deepEqual(errors, []);
        console.log(JSON.stringify({ width, theme, colors, flood: 'ok', post: 'ok', error: 'ok', spa: 'ok' }));
        await page.close();
    }
} finally { await browser.close(); }
