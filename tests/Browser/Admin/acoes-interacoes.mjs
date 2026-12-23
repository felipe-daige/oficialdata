import { evidencias, evidenciasAdmin } from '../../Frontend/support/caminhos.mjs';
import assert from 'node:assert/strict';
import {readFile, writeFile} from 'node:fs/promises';
import {chromium} from './playwright.mjs';
import {login} from './auth.mjs';

const base = process.env.ADMIN_E2E_URL;
if (!/^http:\/\/(127\.0\.0\.1|172\.\d+\.\d+\.\d+):8918$/.test(base || '')) throw Error('Ambiente isolado obrigatório');
const fixtures = evidenciasAdmin();
const out = evidencias('admin-acoes-canonicas-20261019');
const credentials = JSON.parse(await readFile(`${fixtures}/credentials.json`, 'utf8'));
const fixture = JSON.parse(await readFile(`${fixtures}/fixture-manifest.json`, 'utf8'));
const browser = await chromium.launch({headless: true, args: ['--no-sandbox']});
const results = [];
try {
    for (const theme of ['light', 'dark']) for (const width of [1440, 390]) {
        const ctx = await browser.newContext({viewport: {width, height: 1000}, colorScheme: theme});
        await ctx.addInitScript(t => localStorage.setItem('oficialdata-theme', t), theme);
        await ctx.route('**/*', r => r.request().url().startsWith(base) || /^(data:|blob:)/.test(r.request().url()) ? r.continue() : r.abort());
        const page = await ctx.newPage(), errors = [];
        page.on('pageerror', e => errors.push(e.message));
        await login(page, credentials, base);
        const record = {theme, width};
        try {
            await page.goto(base + '/app/admin/fontes?q=cnd_federal');
            await page.locator('[data-fonte="cnd_federal"] > summary').click();
            const source = page.locator('[data-af-context]');
            await source.locator('button[name=acao][value=salvar]').waitFor();
            assert.equal(await source.locator('button[name=acao][value=salvar]').getAttribute('data-admin-button'), 'primary');
            await source.screenshot({path: `${out}/fonte-contexto-${width}-${theme}.png`});

            await page.goto(`${base}/app/admin/usuarios/${fixture.titular}`);
            const credit = page.locator('form[action$="/creditar"]');
            await credit.locator('[name=valor]').fill('-1');
            await credit.locator('[name=motivo]').fill('Prévia visual sintética; não confirmar');
            await credit.locator('button[type=submit]').click();
            const confirmation = page.locator('[data-admin-action-confirm]');
            await confirmation.waitFor();
            const debit = confirmation.locator('[data-admin-action-confirm-submit]');
            assert.equal(await debit.getAttribute('data-admin-button'), 'danger');
            await debit.focus();
            await page.keyboard.press('Shift+Tab');
            await page.keyboard.press('Tab');
            assert.ok(await debit.evaluate(el => getComputedStyle(el).outlineStyle !== 'none'));
            await confirmation.screenshot({path: `${out}/debito-modal-${width}-${theme}.png`});
            await confirmation.locator('[data-admin-action-confirm-close]').last().click();

            const deletion = page.locator('[data-admin-delete-form]');
            await deletion.locator('[name=motivo]').fill('Prévia visual sintética; não excluir');
            await deletion.locator('[data-admin-delete-open]').click();
            const modal = page.locator('[data-admin-delete-modal]');
            await modal.waitFor();
            const submit = modal.locator('[data-admin-delete-submit]');
            assert.equal(await submit.isDisabled(), true);
            await modal.locator('[data-admin-delete-confirm]').fill('ANONIMIZAR');
            assert.equal(await submit.isEnabled(), true);
            await submit.hover();
            assert.ok(await submit.evaluate(el => getComputedStyle(el).filter.includes('brightness')));
            await modal.screenshot({path: `${out}/exclusao-modal-${width}-${theme}.png`});
            await modal.locator('[data-admin-delete-close]').last().click();

            await page.goto(base + '/app/admin/usuarios');
            let documents = 0;
            const navigation = request => { if (request.isNavigationRequest() && request.frame() === page.mainFrame()) documents++; };
            page.on('request', navigation);
            await page.locator('[data-admin-tab][href="/app/admin/consultas"]').click();
            await page.waitForURL(u => u.pathname === '/app/admin/consultas');
            await page.locator('.trilha-pagina').waitFor();
            assert.equal(await page.locator('[data-admin-tabs] [aria-current=page]').innerText(), 'Trilha de consultas');
            await page.goBack();
            await page.waitForURL(u => u.pathname === '/app/admin/usuarios');
            assert.equal(documents, 0);
            page.off('request', navigation);

            await page.goto(base + '/app/marketing');
            assert.equal(await page.locator('.comunicacao-nav[data-admin-tabs]').count(), 1);
            await page.locator('[data-comunicacao-destino=novidades]').click();
            await page.waitForURL(u => u.pathname === '/app/admin/novidades');
            assert.equal(await page.locator('[data-admin-tabs] [aria-current=page]').getAttribute('data-comunicacao-destino'), 'novidades');

            const toggle = page.locator('[data-theme-toggle]:visible').first();
            await toggle.click();
            assert.equal(await page.locator('html').getAttribute('data-theme'), theme === 'light' ? 'dark' : 'light');
            await toggle.click();
            assert.equal(await page.locator('html').getAttribute('data-theme'), theme);
            await page.goto(base + '/app/admin/planos');
            await page.screenshot({path: `${out}/topo-planos-${width}-${theme}.png`});
            if (width === 390) {
                await page.setViewportSize({width: 320, height: 1000});
                assert.ok(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth + 1));
                await page.screenshot({path: `${out}/topo-planos-320-${theme}.png`});
            }
            assert.deepEqual(errors, []);
            record.passed = true;
        } catch (e) { record.error = e.message; await page.screenshot({path: `${out}/failure-interacao-${width}-${theme}.png`}).catch(() => {}); }
        results.push(record);
        console.log(JSON.stringify(record));
        await writeFile(`${out}/interactions.json`, JSON.stringify(results, null, 2));
        await ctx.close();
    }
} finally { await browser.close(); }
if (results.some(r => !r.passed)) process.exitCode = 1;
