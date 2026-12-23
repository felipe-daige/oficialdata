import { evidencias, evidenciasAdmin } from '../../Frontend/support/caminhos.mjs';
import {chromium} from './playwright.mjs';
import {readFile, writeFile, mkdir} from 'node:fs/promises';
import assert from 'node:assert/strict';
import {login} from './auth.mjs';

const base = process.env.ADMIN_E2E_URL || 'http://127.0.0.1:8918';
if (!/^http:\/\/(127\.0\.0\.1|172\.\d+\.\d+\.\d+):8918$/.test(base)) throw Error('Ambiente isolado obrigatório');
const out = evidencias('provedores-custos-20261019');
const credentials = JSON.parse(await readFile(evidenciasAdmin() + '/credentials.json', 'utf8'));
await mkdir(out, {recursive: true});
const browser = await chromium.launch({headless: true, args: ['--no-sandbox']});
const results = [];
try {
    for (const theme of ['light', 'dark']) for (const width of [1440, 390]) {
        const context = await browser.newContext({viewport: {width, height: 1000}, colorScheme: theme});
        await context.addInitScript(t => localStorage.setItem('oficialdata-theme', t), theme);
        await context.route('**/*', r => r.request().url().startsWith(base) || /^(data:|blob:)/.test(r.request().url()) ? r.continue() : r.abort());
        const page = await context.newPage();
        const errors = [];
        page.on('pageerror', e => errors.push(e.message));
        await login(page, credentials, base);
        const response = await page.goto(base + '/app/admin/provedores');
        assert.equal(response.status(), 200);
        const form = page.locator('form[action$="/provedores/custo"]');
        await form.locator('[name=provedor]').selectOption('outro');
        await form.locator('[name=custo_reais]').fill('12.34');
        await form.locator('[name=descricao]').fill(`Despesa sintética ${theme} ${width}`);
        await form.locator('button[type=submit]').focus();
        await page.keyboard.press('Enter');
        await page.getByText('Custo manual de R$ 12,34 registrado para Outro / Infraestrutura.', {exact: true}).waitFor();
        const sections = page.locator('.provedor-despesas');
        await sections.first().scrollIntoViewIfNeeded();
        await sections.first().screenshot({path: `${out}/form-${width}-${theme}.png`});
        await sections.nth(1).screenshot({path: `${out}/totais-${width}-${theme}.png`});
        assert.ok(await sections.last().innerText().then(t => t.includes(`Despesa sintética ${theme} ${width}`)));
        assert.ok(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth + 1));
        assert.equal(await page.locator('html').getAttribute('data-theme'), theme);
        await page.locator('[data-theme-toggle]').first().evaluate(button => button.click());
        assert.equal(await page.locator('html').getAttribute('data-theme'), theme === 'dark' ? 'light' : 'dark');
        await page.locator('[data-theme-toggle]').first().evaluate(button => button.click());
        assert.deepEqual(errors, []);
        const styles = await form.locator('[name=custo_reais]').evaluate(el => {
            const s = getComputedStyle(el);
            return {height: el.getBoundingClientRect().height, fontSize: s.fontSize, color: s.color, background: s.backgroundColor};
        });
        assert.ok(styles.height >= 44);
        assert.equal(styles.fontSize, '16px');
        results.push({theme, width, passed: true, styles});
        console.log(JSON.stringify(results.at(-1)));
        await context.close();
    }
} finally {
    await writeFile(`${out}/results.json`, JSON.stringify(results, null, 2));
    await browser.close();
}
