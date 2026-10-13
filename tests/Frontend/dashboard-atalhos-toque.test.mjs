import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { chromium } from '../../video-demo/node_modules/playwright/index.mjs';
const js = readFileSync(new URL('../../public/js/dashboard.js', import.meta.url), 'utf8');
const css = readFileSync(new URL('../../resources/views/autenticado/dashboard/index.blade.php', import.meta.url), 'utf8').match(/<style>([\s\S]*?)<\/style>/)[1];
const browser = await chromium.launch({ args: ['--no-sandbox'] });
try {
    for (const theme of ['light', 'dark']) {
        const page = await browser.newPage({ viewport: { width: 390, height: 844 }, isMobile: true, hasTouch: true, colorScheme: theme });
        await page.route('**/*', route => route.fulfill({ contentType: 'text/html', body: `
            <meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><style>${css}</style>
            <div class="inicio-rede"><nav class="inicio-rede__mapa">
            <svg class="inicio-rede__linhas"></svg><div class="inicio-rede__hub">Centro</div>
            <section data-rede-grupo="consultas"><h2 class="inicio-rede__titulo"><a href="/app/consultas">Consultas</a></h2>
            <button popovertarget="atalhos">Atalhos</button>
            <div id="atalhos" class="inicio-rede__links"><a href="/app/consulta/historico">Histórico</a></div>
            </section></nav></div>` }));
        await page.goto('https://example.test/app/dashboard');
        await page.addScriptTag({ content: js });
        await page.evaluate(() => {
            window.destinos = [];
            document.addEventListener('click', event => {
                const link = event.target.closest('a');
                if (link) { event.preventDefault(); window.destinos.push(link.getAttribute('href')); }
            });
            window.initDashboard(); window.initDashboard();
        });
        const abrir = () => page.getByRole('button', { name: 'Atalhos', exact: true }).tap();
        await abrir();
        await page.getByRole('link', { name: 'Consultas', exact: true }).tap();
        assert.equal(await page.locator(':popover-open').count(), 0);
        assert.deepEqual(await page.evaluate(() => window.destinos), []);
        await page.getByRole('link', { name: 'Consultas', exact: true }).tap();
        assert.deepEqual(await page.evaluate(() => window.destinos), ['/app/consultas']);
        await abrir();
        await page.getByRole('link', { name: 'Histórico', exact: true }).tap();
        assert.deepEqual(await page.evaluate(() => window.destinos), ['/app/consultas', '/app/consulta/historico']);
        await page.keyboard.press('Escape');
        assert.equal(await page.locator(':popover-open').count(), 0);
        await abrir();
        await page.evaluate(() => window._cleanupFunctions.dashboardAtalhos());
        await page.getByRole('link', { name: 'Consultas', exact: true }).tap();
        assert.equal(await page.evaluate(() => window.destinos.length), 3);
        await page.close();
    }
    console.log('Toque externo apenas fecha; segundo toque e links internos navegam; cleanup validado.');
} finally { await browser.close(); }
