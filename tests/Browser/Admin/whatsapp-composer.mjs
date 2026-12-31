import { evidencias, evidenciasAdmin } from '../../Frontend/support/caminhos.mjs';
import {chromium} from './playwright.mjs';
import {readFile, writeFile, mkdir} from 'node:fs/promises';
import assert from 'node:assert/strict';
import {login} from './auth.mjs';

const base = process.env.ADMIN_E2E_URL;
if (!/^http:\/\/(127\.0\.0\.1|172\.\d+\.\d+\.\d+):8918$/.test(base || '')) throw Error('Ambiente isolado obrigatório');
const fixtures = evidenciasAdmin();
const out = evidencias('whatsapp-composer-20261018', process.env.ADMIN_E2E_OUTPUT);
const credentials = JSON.parse(await readFile(fixtures + '/credentials.json', 'utf8'));
const fixture = JSON.parse(await readFile(fixtures + '/fixture-manifest.json', 'utf8'));
await mkdir(out, {recursive: true});
const browser = await chromium.launch({headless: true, args: ['--no-sandbox']}), results = [];
for (const width of [390, 1440]) for (const theme of ['light', 'dark']) {
    const context = await browser.newContext({viewport: {width, height: 844}, colorScheme: theme});
    await context.route('**/*', route => new URL(route.request().url()).origin === base ? route.continue() : route.abort());
    const page = await context.newPage(), errors = [];
    page.on('pageerror', error => errors.push(error.message));
    const result = {width, theme, passed: false};
    try {
        await login(page, credentials, base, 'marketing');
        await page.goto(base + '/app/whatsapp?conversa=' + fixture.conversa);
        const text = page.locator('#wa-texto'); await text.waitFor();
        const height = () => text.evaluate(el => el.getBoundingClientRect().height);
        const minimum = await height();
        await text.pressSequentially('Uma mensagem sintética longa para conferir a quebra automática de linhas. '.repeat(10));
        assert.ok(await height() > minimum + 20, 'Digitação deve expandir a caixa');
        const draft = Array.from({length: 7}, (_, i) => 'Linha sintética ' + (i + 1)).join('\n');
        await text.fill(draft); const expanded = await height(); assert.ok(expanded > minimum + 20);
        await page.mouse.move(width - 5, 150);
        await page.screenshot({path: out + `/expandido-${width}-${theme}.png`, fullPage: true});
        await text.fill('Linha extensa\n'.repeat(80));
        const capped = await height(); assert.ok(capped <= 260 && capped > minimum);
        assert.equal(await text.evaluate(el => getComputedStyle(el).overflowY), 'auto');
        assert.ok(await text.evaluate(el => el.scrollHeight > el.clientHeight));
        await text.fill('Curta'); assert.ok(await height() <= minimum + 2, 'Apagar deve encolher');
        await text.fill(draft);
        async function switchTo(id) {
            if (width < 1024) await page.locator('[data-wa-voltar="lista"]:visible').click();
            await Promise.all([page.waitForResponse(r => r.url().endsWith(`/${id}/mensagens`)), page.locator(`[data-wa-abrir="${id}"]`).click()]);
        }
        await switchTo(fixture.outra_conversa); await switchTo(fixture.conversa);
        await page.waitForFunction(expected => document.querySelector('#wa-texto')?.value === expected, draft);
        assert.ok(await height() > minimum + 20, 'Rascunho restaurado deve expandir');
        const quick = page.locator('#wa-respostas-rapidas');
        // A seleção real usa o template do servidor quando houver resposta configurada.
        if (await quick.locator('option').count() > 1) { await quick.selectOption('0'); assert.ok(await height() > minimum); }
        await text.fill('[FALHAR]\n' + draft);
        const button = page.locator('#wa-form-enviar button[type=submit]');
        const failure = await Promise.all([page.waitForResponse(r => r.request().method() === 'POST' && r.url().endsWith('/enviar')), button.click()]);
        assert.ok(failure[0].status() >= 400); assert.ok(await height() > minimum + 20); assert.match(await text.inputValue(), /FALHAR/);
        await button.waitFor({state: 'visible'}); await page.waitForFunction(() => !document.querySelector('#wa-form-enviar button[type=submit]').disabled);
        const message = 'Mensagem sintética\n' + draft + '\n' + Date.now();
        await text.fill(message); await button.click(); await page.locator('#wa-mensagens').getByText(message, {exact: true}).waitFor();
        await page.waitForFunction(() => document.querySelector('#wa-texto').value === '');
        assert.ok(await height() <= minimum + 2, 'Envio confirmado deve restaurar altura');
        await text.fill(draft); await page.setViewportSize({width: width === 1440 ? 1024 : 320, height: 600});
        await page.waitForFunction(() => document.querySelector('#wa-texto').getBoundingClientRect().height <= 181);
        assert.equal(await page.evaluate(() => document.body.scrollWidth > innerWidth + 1), false);
        await page.screenshot({path: out + `/redimensionado-${width}-${theme}.png`, fullPage: true});
        assert.deepEqual(errors.filter(error => !error.includes('Falha sintética')), []);
        result.passed = true; Object.assign(result, {minimum, expanded, capped});
    } catch (error) { result.error = error.message; await page.screenshot({path: out + `/falha-${width}-${theme}.png`, fullPage: true}).catch(() => {}); }
    results.push(result); await writeFile(out + '/relatorio.json', JSON.stringify(results, null, 2)); console.log(JSON.stringify(result)); await context.close();
}
await browser.close(); if (results.some(result => !result.passed)) process.exitCode = 1;
