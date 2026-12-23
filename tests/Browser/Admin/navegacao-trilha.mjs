import { evidencias, evidenciasAdmin } from '../../Frontend/support/caminhos.mjs';
import {chromium} from './playwright.mjs';
import {login} from './auth.mjs';
import {readFile, writeFile, mkdir} from 'node:fs/promises';
import assert from 'node:assert/strict';

const base = process.env.ADMIN_E2E_URL;
if (!/^http:\/\/(127\.0\.0\.1|172\.\d+\.\d+\.\d+):8918$/.test(base || '')) throw Error('Ambiente isolado obrigatório');
const source = evidenciasAdmin();
const credentials = JSON.parse(await readFile(source + '/credentials.json', 'utf8'));
const fixture = JSON.parse(await readFile(source + '/fixture-manifest.json', 'utf8'));
const out = evidencias('admin-spa-trilha-20261019');
await mkdir(out, {recursive: true});
const browser = await chromium.launch({headless: true, args: ['--no-sandbox']});
const results = [];
let canonical;
try {
    for (const theme of ['light', 'dark']) for (const width of [1440, 390]) {
        const context = await browser.newContext({viewport: {width, height: 1000}, colorScheme: theme, isMobile: width < 600, hasTouch: width < 600});
        await context.addInitScript(theme => {
            localStorage.setItem('oficialdata-theme', theme);
            // O ensaio navega sem conexões SSE persistentes nem serviços externos.
            window.EventSource = class {close() {}};
        }, theme);
        await context.route('**/*', r => new URL(r.request().url()).origin === base || /^(data:|blob:)/.test(r.request().url()) ? r.continue() : r.abort());
        const page = await context.newPage(), errors = [];
        page.on('pageerror', e => errors.push(e.message));
        const result = {theme, width, passed: false};
        results.push(result);
        try {
            await login(page, credentials, base);
            await page.evaluate(() => window.__navigationDocument = 'same-document');
            async function sidebar(title, path) {
                if (width < 1024) await page.locator('#sidebar-open-btn').click();
                else await page.locator('#sidebar').hover();
                await page.waitForTimeout(350);
                await page.locator('[data-sidebar-link][title="' + title + '"]').click();
                await page.waitForURL(u => u.pathname === path);
                await page.waitForFunction(path => document.querySelector('#app') && location.pathname === path && !document.querySelector('.spa-skel:not(.spa-skel--saindo)'), path);
                assert.equal(await page.evaluate(() => window.__navigationDocument), 'same-document', 'Navegação preserva documento');
            }
            async function active(title) {
                await page.waitForFunction(title => document.querySelector('[data-sidebar-link][title="' + title + '"]')?.getAttribute('aria-current') === 'page', title);
            }
            await sidebar('Comunicação', '/app/whatsapp');
            await page.locator('#wa-busca').waitFor(); await active('Comunicação');
            await sidebar('Sistema', '/app/admin/sistema');
            await page.locator('[data-admin-title]').waitFor({state: 'attached'}); await active('Sistema');
            await page.goBack(); await page.locator('#wa-busca').waitFor(); await active('Comunicação');
            await page.goForward(); await active('Sistema');
            assert.equal(await page.evaluate(() => window.__navigationDocument), 'same-document');
            await sidebar('Contas e pessoas', '/app/admin/usuarios');
            await page.locator('a[href="/app/admin/consultas"]').first().click();
            await page.locator('.trilha-lotes').waitFor(); await active('Contas e pessoas');
            assert.equal(await page.locator('.trilha-fontes:visible').count(), 0, 'Fontes fechadas inclusive no celular');
            const group = page.locator('[data-consulta-lote="' + fixture.lote + '"]');
            await group.waitFor();
            await group.locator('button[aria-expanded]').click();
            await group.locator('.trilha-fontes').waitFor({state: 'visible'});
            assert.equal(await group.locator('button').first().getAttribute('aria-expanded'), 'true');
            const facts = await group.locator('.trilha-fontes-tabela > tbody').innerText();
            const normalized = facts.replace(/\s+/g, ' ').trim();
            if (canonical === undefined) canonical = normalized;
            else assert.equal(normalized, canonical, 'Mesmos dados em desktop/celular e claro/escuro');
            await page.screenshot({path: out + '/trilha-aberta-' + width + '-' + theme + '.png'});
            await group.locator('button[aria-expanded]').press('Enter');
            assert.equal(await group.locator('.trilha-fontes').isVisible(), false, 'Fechamento por teclado');
            if (width < 1024) await page.locator('#sidebar-open-btn').click();
            else await page.locator('#sidebar').hover();
            await page.waitForTimeout(350);
            await active('Contas e pessoas');
            await page.screenshot({path: out + '/trilha-sidebar-' + width + '-' + theme + '.png'});
            if (width < 1024) await page.locator('#sidebar-close-btn').click();
            await page.mouse.move(width - 5, 450);
            assert.equal(await page.evaluate(() => document.body.scrollWidth > innerWidth + 1), false, 'Sem overflow');
            const toggle = page.locator('[data-theme-toggle]:visible').first();
            if (await toggle.count()) {
                await toggle.click();
                assert.equal(await page.locator('html').getAttribute('data-theme'), theme === 'light' ? 'dark' : 'light');
                await toggle.click();
            }
            await page.goBack(); await page.waitForURL('**/app/admin/usuarios'); await active('Contas e pessoas');
            await page.goForward(); await page.locator('.trilha-lotes').waitFor(); await active('Contas e pessoas');
            assert.equal(await page.locator('.trilha-fontes:visible').count(), 0);
            assert.deepEqual(errors, []);
            result.passed = true;
        } catch (error) {
            result.error = error.stack;
            await page.screenshot({path: out + '/failure-' + width + '-' + theme + '.png'});
            throw error;
        } finally {
            result.errors = errors;
            await writeFile(out + '/results.json', JSON.stringify(results, null, 2));
            await context.close();
        }
    }
} finally {
    await browser.close();
}
console.log(JSON.stringify(results));
