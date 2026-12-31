import { evidencias, evidenciasAdmin } from '../../Frontend/support/caminhos.mjs';
import {chromium} from './playwright.mjs';
import {readFile, writeFile, mkdir} from 'node:fs/promises';
import assert from 'node:assert/strict';
import {login} from './auth.mjs';

const base = process.env.ADMIN_E2E_URL;
const out = evidencias('marketing-refino-20261018', process.env.ADMIN_E2E_OUTPUT);
if (!/^http:\/\/(127\.0\.0\.1|172\.\d+\.\d+\.\d+):8918$/.test(base || '')) throw Error('Ambiente isolado obrigatório');
const fixtures = evidenciasAdmin(process.env.ADMIN_E2E_OUTPUT);
const credentials = JSON.parse(await readFile(fixtures + '/credentials.json', 'utf8'));
const fixture = JSON.parse(await readFile(fixtures + '/fixture-manifest.json', 'utf8'));
await mkdir(out, {recursive: true});
const browser = await chromium.launch({headless: true, args: ['--no-sandbox']});
const results = [];

function contrast() {
    const canvas = document.createElement('canvas'), context = canvas.getContext('2d', {willReadFrequently: true});
    canvas.width = canvas.height = 1;
    const rgb = color => {
        context.clearRect(0, 0, 1, 1); context.fillStyle = color; context.fillRect(0, 0, 1, 1);
        return [...context.getImageData(0, 0, 1, 1).data].map((value, index) => index === 3 ? value / 255 : value);
    };
    const blend = (a, b) => [0, 1, 2].map(i => a[i] * a[3] + b[i] * (1 - a[3])).concat(1);
    const luminance = value => value.slice(0, 3).map(x => {
        x /= 255; return x <= .04045 ? x / 12.92 : ((x + .055) / 1.055) ** 2.4;
    }).reduce((sum, x, i) => sum + x * [.2126, .7152, .0722][i], 0);
    const walker = document.createTreeWalker(document.querySelector('#mkt-page'), NodeFilter.SHOW_TEXT);
    const bad = []; let checked = 0, node;
    while (node = walker.nextNode()) {
        const el = node.parentElement, text = node.textContent.trim();
        if (!text || !el.checkVisibility({checkOpacity: true, checkVisibilityCSS: true}) || el.closest('script,style,[disabled],[aria-hidden=true]')) continue;
        const style = getComputedStyle(el); if (parseFloat(style.opacity) < 1) continue;
        let bg = [255, 255, 255, 1], chain = [];
        for (let p = el; p; p = p.parentElement) chain.push(p);
        for (const p of chain.reverse()) bg = blend(rgb(getComputedStyle(p).backgroundColor), bg);
        const fg = blend(rgb(style.color), bg), ratio = (Math.max(luminance(fg), luminance(bg)) + .05) / (Math.min(luminance(fg), luminance(bg)) + .05);
        const large = parseFloat(style.fontSize) >= 24 || (parseFloat(style.fontSize) >= 18.66 && parseInt(style.fontWeight) >= 700);
        checked++; if (ratio + .03 < (large ? 3 : 4.5)) bad.push({text: text.slice(0, 80), ratio});
    }
    return {checked, bad};
}

for (const theme of ['light', 'dark']) for (const width of [390, 1440]) {
    const context = await browser.newContext({viewport: {width, height: 1000}, colorScheme: theme, isMobile: width < 600, hasTouch: width < 600});
    await context.route('**/*', route => new URL(route.request().url()).origin === base || /^(data:|blob:)/.test(route.request().url()) ? route.continue() : route.abort());
    const page = await context.newPage(), errors = [];
    page.on('pageerror', error => errors.push(error.message));
    const result = {theme, width, passed: false, captures: [], contrast: []};
    async function capture(name) {
        await page.mouse.move(width - 5, 300); await page.evaluate(() => document.fonts.ready);
        assert.equal(await page.evaluate(() => document.body.scrollWidth > innerWidth + 1), false, 'Overflow horizontal');
        const measure = await page.evaluate(contrast); result.contrast.push({name, ...measure});
        assert.deepEqual(measure.bad, [], 'Contraste: ' + name);
        await page.evaluate(() => scrollTo(0, 0));
        const filename = `refino-${name}-${width}-${theme}.png`;
        await page.screenshot({path: out + '/' + filename, fullPage: true, animations: 'disabled'}); result.captures.push(filename);
    }
    try {
        await login(page, credentials, base, 'marketing');
        await page.goto(base + '/app/marketing');
        assert.equal(await page.locator('.mkt-count').innerText(), '39');
        assert.equal(await page.locator('[data-mkt-lead]').count(), 20);
        await capture('fila-39');
        await page.locator('#mkt-q').focus(); await page.keyboard.press('Tab');
        assert.equal(await page.locator('#mkt-situacao').evaluate(el => el === document.activeElement && getComputedStyle(el).outlineStyle !== 'none'), true);
        const pagination = page.locator('.mkt-queue-pagination a').last(); await pagination.click();
        await page.waitForURL(url => url.searchParams.get('page') === '2');
        assert.equal(await page.locator('[data-mkt-lead]').count(), 19);
        const link = page.locator('[data-mkt-lead]').last(), id = await link.getAttribute('data-mkt-lead');
        assert.equal(new URL(await link.getAttribute('href'), base).searchParams.get('page'), '2');
        await link.click(); await page.locator(`#mkt-painel form[action$="/ficha/${id}/contatos"]`).waitFor({state: 'attached'});
        assert.equal(new URL(page.url()).searchParams.get('page'), '2');
        await capture('pessoa-pagina-2');
        if (width < 1024) { await page.locator('[data-mkt-voltar]').click(); assert.equal(await page.locator('#mkt-fila').isVisible(), true); }
        await page.locator('[data-mkt-disparo-lead]').first().check();
        await page.locator('[data-mkt-disparo-lead]').nth(1).check();
        assert.equal(await page.locator('[data-mkt-disparo-conta]').innerText(), '2');
        await page.route('**/app/marketing/disparo/previa', async route => {
            await new Promise(resolve => setTimeout(resolve, 250)); await route.continue();
        });
        await page.locator('[data-mkt-disparo-abrir]').click();
        assert.equal(await page.locator('#mkt-disparo-confirmar').isDisabled(), true);
        await page.locator('#mkt-disparo-resumo').filter({hasNotText: 'Calculando'}).waitFor();
        assert.ok(await page.locator('#mkt-disparo-enviaveis>div,#mkt-disparo-pulados>li').count() >= 2);
        await capture('previa-selecionados');
        await page.locator('#mkt-disparo-cancelar').click();
        await page.locator('[data-mkt-disparo-limpar]').click();
        assert.equal(await page.locator('[data-mkt-disparo-barra]').isVisible(), false);
        await page.goto(base + '/app/marketing?q=Contato&dias=0');
        await page.locator('[data-mkt-lead]').first().click();
        await page.locator('#mkt-painel [data-mkt-envio-rapido]').waitFor();
        await page.locator('#mkt-painel details').filter({has: page.locator('summary', {hasText: 'Atualizar a situação'})}).locator('summary').click();
        await capture('registro-aberto');
        await page.goto(base + '/app/marketing?lead=' + fixture.cases['390-light'].user);
        await page.locator('#mkt-painel details').filter({has: page.locator('summary', {hasText: 'Histórico de contatos'})}).locator('summary').click();
        await capture('historico-aberto');
        await page.goto(base + '/app/marketing?q=nenhum-contato-com-este-nome');
        await page.getByText('Nenhuma pessoa neste filtro', {exact: true}).waitFor(); await capture('vazio');
        const before = await page.locator('html').getAttribute('data-theme');
        await page.locator('[data-theme-toggle]:visible').first().click(); await page.reload();
        assert.notEqual(await page.locator('html').getAttribute('data-theme'), before);
        assert.deepEqual(errors, []); result.passed = true;
    } catch (error) { result.error = error.message; await page.screenshot({path: out + `/failure-refino-${width}-${theme}.png`, fullPage: true}).catch(() => {}); }
    results.push(result); await writeFile(out + '/refino.json', JSON.stringify(results, null, 2)); console.log(JSON.stringify(result)); await context.close();
}
await browser.close(); if (results.some(result => !result.passed)) process.exitCode = 1;
