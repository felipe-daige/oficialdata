import {chromium} from '../../video/node_modules/playwright/index.mjs';
import {mkdirSync, writeFileSync} from 'node:fs';
import assert from 'node:assert/strict';

const out = new URL('../../assets-privados/criativos/landing-home-2026-10/demonstracao-autoplay-20261018/', import.meta.url).pathname;
mkdirSync(out, {recursive: true});
const browser = await chromium.launch({args: ['--no-sandbox']});
const report = [];
const selected = page => page.locator('[data-demo-aba][aria-selected="true"]').getAttribute('data-demo-aba');
async function open(width, theme, reducedMotion = 'no-preference') {
    const context = await browser.newContext({viewport: {width, height: 950}, reducedMotion, ignoreHTTPSErrors: true});
    await context.addInitScript(value => localStorage.setItem('oficialdata-theme', value), theme);
    const page = await context.newPage();
    await page.clock.install();
    await page.goto('https://oficialdata.com.br/', {waitUntil: 'networkidle'});
    if (await page.locator('#cookie-consent-reject').isVisible()) await page.locator('#cookie-consent-reject').click();
    await page.evaluate(() => document.querySelector('.od-demo__jornada').scrollIntoView({block: 'center'}));
    await page.mouse.move(0, 0);
    await page.waitForTimeout(200);
    return {page, context};
}
try {
    for (const width of [1440, 390]) for (const theme of ['light', 'dark']) {
        const {page, context} = await open(width, theme);
        const errors = [];
        page.on('pageerror', error => errors.push(error.message));
        await page.locator('[data-demo-playback="playing"]').waitFor();
        const height = await page.locator('.od-demo__jornada').evaluate(el => el.getBoundingClientRect().height);
        const steps = [];
        for (const expected of ['2', '3', '1']) {
            await page.clock.runFor(4100);
            assert.equal(await selected(page), expected);
            assert.equal(await page.locator('[data-demo-etapa]:visible').count(), 1);
            assert.ok(Math.abs(await page.locator('.od-demo__jornada').evaluate(el => el.getBoundingClientRect().height) - height) < 1);
            steps.push(expected);
        }
        await page.clock.runFor(1700);
        const progress = await page.locator('[data-demo-aba="1"]').evaluate(el => Number(el.style.getPropertyValue('--demo-progress')));
        assert.ok(progress > .4 && progress < .7, String(progress));
        await page.locator('[data-demonstracao]').screenshot({path: `${out}/${width}-${theme}.png`, style: '.lp-header{visibility:hidden!important}'});
        const toggle = page.locator('[data-demo-pausar]');
        await toggle.click();
        assert.equal(await toggle.getAttribute('aria-pressed'), 'true');
        await page.clock.runFor(9000);
        assert.equal(await selected(page), '1');
        await toggle.click();
        await page.clock.runFor(2500);
        assert.equal(await selected(page), '2');
        await page.locator('[data-demo-aba="1"]').click();
        const input = page.locator('#busca-final');
        await input.fill('11.222.333/0001-81');
        await page.clock.runFor(9000);
        assert.equal(await selected(page), '1');
        await input.evaluate(el => el.blur());
        await page.clock.runFor(9000);
        assert.equal(await selected(page), '1', 'A filled public search must stay on screen');
        await input.fill('');
        await input.evaluate(el => el.blur());
        await page.mouse.move(0, 0);
        await page.locator('[data-demo-playback="playing"]').waitFor();
        await page.locator('.od-demo__palco').hover({position: {x: 10, y: 10}});
        const hoveredStep = await selected(page);
        await page.clock.runFor(4300);
        assert.notEqual(await selected(page), hoveredStep, 'Hover must not pause the automatic sequence');
        await page.mouse.move(0, 0);
        await page.evaluate(() => scrollTo(0, 0));
        await page.waitForTimeout(200);
        const offscreen = await selected(page);
        await page.clock.runFor(9000);
        assert.equal(await selected(page), offscreen);
        await page.evaluate(() => document.querySelector('.od-demo__jornada').scrollIntoView({block: 'center'}));
        await page.waitForTimeout(200);
        await page.emulateMedia({reducedMotion: 'reduce'});
        await page.waitForTimeout(50);
        const reduced = await selected(page);
        await page.clock.runFor(9000);
        assert.equal(await selected(page), reduced);
        assert.equal(await toggle.getAttribute('aria-pressed'), 'true');
        await toggle.click();
        await page.clock.runFor(4300);
        assert.notEqual(await selected(page), reduced, 'Explicit playback is available with reduced motion');
        assert.equal(await page.evaluate(() => document.documentElement.scrollWidth > innerWidth + 1), false);
        assert.deepEqual(errors, []);
        report.push({width, theme, steps, progress, height, errors});
        await context.close();
        console.log('OK', width, theme, steps);
    }
    const {page, context} = await open(390, 'dark', 'reduce');
    await page.clock.runFor(25000);
    assert.equal(await selected(page), '1');
    assert.equal(await page.locator('[data-demo-pausar]').getAttribute('aria-pressed'), 'true');
    await context.close();
    const nojs = await browser.newPage({viewport: {width: 390, height: 950}, javaScriptEnabled: false, ignoreHTTPSErrors: true});
    await nojs.goto('https://oficialdata.com.br/');
    assert.equal(await nojs.locator('[data-demo-etapa]:visible').count(), 3);
    assert.equal(await nojs.locator('[data-demo-pausar]').isVisible(), false);
    await nojs.close();
    console.log('Reduced motion at startup and no-JS fallback OK');
} finally {
    await browser.close();
    writeFileSync(out + '/report.json', JSON.stringify(report, null, 2));
}
