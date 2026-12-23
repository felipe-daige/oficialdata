import { evidencias, evidenciasAdmin } from '../../Frontend/support/caminhos.mjs';
import assert from 'node:assert/strict';
import {readFile, writeFile, mkdir} from 'node:fs/promises';
import {chromium} from './playwright.mjs';
import {login} from './auth.mjs';

const base = process.env.ADMIN_E2E_URL;
if (!/^http:\/\/(127\.0\.0\.1|172\.\d+\.\d+\.\d+):8918$/.test(base || '')) throw Error('Ambiente isolado obrigatório');
const fixtures = evidenciasAdmin();
const out = evidencias('admin-acoes-canonicas-20261019');
const credentials = JSON.parse(await readFile(`${fixtures}/credentials.json`, 'utf8'));
const fixture = JSON.parse(await readFile(`${fixtures}/fixture-manifest.json`, 'utf8'));
const routes = JSON.parse(await readFile('/tmp/admin-routes-20261019.json', 'utf8'));
const paths = routes.filter(r => r.method.includes('GET') && !r.uri.includes('{') && !/\/(busca|integracoes)$/.test(r.uri)).map(r => '/' + r.uri);
paths.push(`/app/admin/usuarios/${fixture.titular}`, `/app/admin/usuarios/${fixture.titular}/editar`, `/app/admin/planos/${fixture.plano}/editar`, `/app/admin/acordos/${fixture.acordo}/editar`, `/app/admin/kits/${fixture.kit}/editar`);
await mkdir(out, {recursive: true});
const browser = await chromium.launch({headless: true, args: ['--no-sandbox']});
const results = process.env.ADMIN_E2E_RESUME ? JSON.parse(await readFile(`${out}/results.json`, 'utf8')) : [];
try {
    for (const theme of ['light', 'dark']) for (const width of [1440, 390]) {
        if (process.env.ADMIN_E2E_CASE && process.env.ADMIN_E2E_CASE !== `${width}-${theme}`) continue;
        const ctx = await browser.newContext({viewport: {width, height: 1000}, colorScheme: theme});
        await ctx.addInitScript(t => localStorage.setItem('oficialdata-theme', t), theme);
        await ctx.route('**/*', r => r.request().url().startsWith(base) || /^(data:|blob:)/.test(r.request().url()) ? r.continue() : r.abort());
        const page = await ctx.newPage();
        await login(page, credentials, base);
        for (const path of paths) {
            if (results.some(r => r.path === path && r.width === width && r.theme === theme && r.passed)) continue;
            const result = {path, width, theme};
            const errors = [];
            const onError = e => errors.push(e.message);
            page.on('pageerror', onError);
            try {
                const response = await page.goto(base + path, {waitUntil: 'domcontentloaded'});
                assert.equal(response.status(), 200);
                await page.locator('#app').waitFor();
                await page.evaluate(() => document.fonts.ready);
                result.metrics = await page.evaluate(() => ({
                    overflow: document.documentElement.scrollWidth > innerWidth + 1,
                    theme: document.documentElement.dataset.theme,
                    tabs: [...document.querySelectorAll('[data-admin-tabs] [data-admin-tab]')].map(el => ({text: el.textContent.trim(), icon: !!el.querySelector('svg'), height: el.getBoundingClientRect().height, radius: getComputedStyle(el).borderRadius})),
                    buttons: [...document.querySelectorAll('#app [data-admin-button]')].filter(el => el.checkVisibility()).map(el => {
                        const s = getComputedStyle(el), rect = el.getBoundingClientRect();
                        return {variant: el.dataset.adminButton, label: el.textContent.trim().slice(0, 60), radius: s.borderRadius, height: rect.height, size: s.fontSize, color: s.color, background: s.backgroundColor};
                    }),
                    unmarked: [...document.querySelectorAll('#app button:not([data-admin-button]):not([data-admin-control])')].filter(el => el.checkVisibility()).map(el => ({text: el.textContent.trim().slice(0, 60), className: el.className})),
                }));
                assert.equal(result.metrics.theme, theme);
                assert.equal(result.metrics.overflow, false, 'Overflow da página');
                for (const tab of result.metrics.tabs) {
                    assert.ok(tab.icon, tab.text);
                    assert.ok(tab.height >= 45.5, tab.text);
                    assert.equal(tab.radius, '8px', tab.text);
                }
                for (const button of result.metrics.buttons) {
                    assert.ok(button.height >= 43.5, `${button.label}: altura ${button.height}`);
                    assert.equal(button.radius, '8px', button.label);
                    assert.equal(button.size, '14px', button.label);
                }
                const help = page.locator('.admin-help');
                if (await help.count()) {
                    assert.equal(await help.getAttribute('open'), null);
                    await help.locator('summary').focus();
                    await page.keyboard.press('Enter');
                    assert.notEqual(await help.getAttribute('open'), null);
                    await help.locator('summary').click();
                }
                assert.deepEqual(errors, []);
                result.capture = `${path.replaceAll('/', '_')}-${width}-${theme}.png`;
                await page.screenshot({path: `${out}/${result.capture}`, fullPage: true, animations: 'disabled'});
                result.passed = true;
            } catch (e) {
                result.error = e.message;
                await page.screenshot({path: `${out}/failure-${path.replaceAll('/', '_')}-${width}-${theme}.png`, fullPage: true}).catch(() => {});
            }
            page.off('pageerror', onError);
            const previous = results.findIndex(r => r.path === path && r.width === width && r.theme === theme);
            if (previous < 0) results.push(result); else results[previous] = result;
            console.log(JSON.stringify({path, width, theme, passed: result.passed, error: result.error, unmarked: result.metrics?.unmarked}));
            await writeFile(`${out}/results.json`, JSON.stringify(results, null, 2));
        }
        await ctx.close();
    }
} finally { await browser.close(); }
if (results.some(r => !r.passed)) process.exitCode = 1;
