import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { chromium } from '../../video-demo/node_modules/playwright/index.mjs';

// Regressão: focusout sem relatedTarget entre mousedown e click não pode ocultar a opção.
const script = readFileSync(new URL('../../public/js/layout.js', import.meta.url), 'utf8');
const browser = await chromium.launch({ args: ['--no-sandbox'] });
try {
    const page = await browser.newPage();
    await page.route('**/*', route => route.fulfill({ contentType: 'text/html', body: `
        <aside class="sidebar"><div class="sidebar__vision-control">
            <button data-vision-toggle aria-expanded="false">Trocar visão</button>
            <form data-sidebar-visao action="/app/visao" hidden>
                <button name="visao" value="imobiliaria" data-visao="imobiliaria" aria-pressed="true">Imobiliária</button>
                <button name="visao" value="advogado" data-visao="advogado" aria-pressed="false">Advogado</button>
                <span data-vision-error></span>
            </form>
        </div></aside><button id="fora">Fora</button>` }));
    await page.goto('https://example.test/app/clientes');
    await page.addScriptTag({ content: script });
    await page.evaluate(() => {
        window.envios = [];
        window.fetch = async (url, options) => {
            window.envios.push(options.body.get('visao'));
            return { ok: true, json: async () => ({ success: true, visao: 'advogado', secoes: {} }) };
        };
        window.initLayout();
        window.initLayout();
        document.querySelector('[data-sidebar-visao]').addEventListener('mousedown', () => document.activeElement.blur(), { once: true });
    });
    await page.locator('[data-vision-toggle]').click();
    await page.getByRole('button', { name: 'Advogado', exact: true }).click();
    await page.waitForFunction(() => window.envios.length === 1 && !document.querySelector('form').dataset.saving);
    assert.deepEqual(await page.evaluate(() => window.envios), ['advogado']);
    assert.equal(await page.locator('[data-visao="advogado"]').getAttribute('aria-pressed'), 'true');
    assert.equal(await page.locator('form').isVisible(), false);
    for (const fechar of ['fora', 'Escape', 'foco']) {
        await page.locator('[data-vision-toggle]').click();
        if (fechar === 'fora') await page.locator('#fora').click();
        else if (fechar === 'Escape') await page.keyboard.press('Escape');
        else await page.locator('#fora').focus();
        assert.equal(await page.locator('form').isVisible(), false);
    }
    console.log('Seletor: clique com perda de foco salva uma vez; fora/Escape/foco externo fecham.');
} finally {
    await browser.close();
}
