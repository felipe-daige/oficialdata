import {chromium} from '../../video/node_modules/playwright/index.mjs';
import assert from 'node:assert/strict';
import {mkdirSync, writeFileSync} from 'node:fs';

const out = new URL('../../assets-privados/criativos/landing-home-2026-10/menu-mobile-qa/', import.meta.url).pathname;
mkdirSync(out, {recursive: true});
const browser = await chromium.launch({args: ['--no-sandbox']});
const report = [];
const box = locator => locator.boundingBox();
const contrast = (foreground, background) => {
    const luminance = color => color.match(/[\d.]+/g).slice(0, 3).map(Number).map(v => {
        v /= 255;
        return v <= .04045 ? v / 12.92 : ((v + .055) / 1.055) ** 2.4;
    }).reduce((sum, v, i) => sum + v * [.2126, .7152, .0722][i], 0);
    const a = luminance(foreground), b = luminance(background);
    return (Math.max(a, b) + .05) / (Math.min(a, b) + .05);
};

try {
    for (const [width, height] of [[320, 568], [360, 800], [390, 844], [430, 932], [768, 1024], [1023, 768], [1024, 900], [1440, 900]]) {
        for (const theme of ['light', 'dark']) {
            const context = await browser.newContext({viewport: {width, height}, isMobile: width < 1024, hasTouch: width < 1024});
            await context.addInitScript(t => {
                localStorage.setItem('oficialdata-theme', t);
                localStorage.setItem('od_cookie_consent', 'rejected');
            }, theme);
            const page = await context.newPage();
            const errors = [];
            page.on('pageerror', error => errors.push(error.message));
            assert.equal((await page.goto('https://oficialdata.com.br/', {waitUntil: 'networkidle'})).status(), 200);
            await page.evaluate(() => document.fonts.ready);
            const burger = page.locator('#mobile-menu-btn');
            const menu = page.locator('#mobile-menu');
            assert.ok(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth + 1));
            await page.screenshot({path: `${out}${width}-${theme}-closed.png`});
            if (width >= 1024) {
                assert.equal(await burger.isVisible(), false);
                assert.equal(await page.locator('.lp-header-mobile-controls').isVisible(), false);
                assert.equal(await page.locator('.lp-header a[href="/login"]:visible').count(), 1);
                await page.locator('#solutions-menu summary').click();
                assert.equal(await page.locator('.lp-header-dropdown').isVisible(), true);
                await page.keyboard.press('Escape');
                assert.equal(await page.locator('.lp-header-dropdown').isVisible(), false);
            } else {
                const login = page.locator('.lp-header-mobile-controls a');
                assert.equal(await login.isVisible(), true);
                assert.equal(await login.getAttribute('href'), '/login');
                const [brandBox, loginBox, burgerBox] = await Promise.all([box(page.locator('.lp-header .brand-lockup')), box(login), box(burger)]);
                assert.ok(brandBox.x + brandBox.width <= loginBox.x);
                assert.ok(loginBox.x + loginBox.width <= burgerBox.x);
                assert.ok(loginBox.height >= 44 && burgerBox.height >= 44);
                await page.evaluate(() => scrollTo(0, 300));
                const scrollBefore = await page.evaluate(() => scrollY);
                await burger.click();
                assert.equal(await burger.getAttribute('aria-expanded'), 'true');
                assert.equal(await menu.locator('a[href="/login"]').count(), 0);
                assert.equal(await menu.locator('.lp-header-mobile-tile').count(), 7);
                assert.ok(await menu.locator('.lp-header-mobile-tile').evaluateAll(tiles => tiles.every(tile => {
                    const outer = tile.getBoundingClientRect(), label = tile.querySelector('span').getBoundingClientRect();
                    return label.left >= outer.left + 8 && label.right <= outer.right - 8;
                })));
                assert.equal(await page.locator('#app').evaluate(e => e.inert), true);
                assert.equal(await page.locator('.lp-header-close').isVisible(), true);
                assert.equal(await page.locator('.lp-header-hamburger').isVisible(), false);
                assert.ok(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth + 1));
                const menuBox = await box(menu), cta = menu.locator('.btn-cta'), ctaBox = await box(cta);
                assert.ok(Math.abs(menuBox.y - 72) <= 1 && Math.abs(menuBox.y + menuBox.height - height) <= 1);
                assert.ok(ctaBox.y + ctaBox.height <= height && ctaBox.height >= 48);
                const palette = await menu.evaluate(e => {
                    const tile = getComputedStyle(e.querySelector('.lp-header-mobile-tile'));
                    const button = getComputedStyle(e.querySelector('.btn-cta'));
                    return {text: tile.color, surface: tile.backgroundColor, ctaText: button.color, ctaBackground: button.backgroundColor};
                });
                assert.ok(contrast(palette.text, palette.surface) >= 4.5);
                assert.ok(contrast(palette.ctaText, palette.ctaBackground) >= 4.5);
                await page.keyboard.press('Tab');
                await cta.focus();
                assert.equal(await cta.evaluate(e => e.matches(':focus-visible')), true);
                await page.keyboard.press('Tab');
                assert.equal(await page.locator('.lp-header .brand-lockup').evaluate(e => e === document.activeElement), true);
                await page.keyboard.press('Shift+Tab');
                assert.equal(await cta.evaluate(e => e === document.activeElement), true);
                await menu.locator('[data-theme-toggle]').click();
                assert.equal(await page.locator('html').getAttribute('data-theme'), theme === 'dark' ? 'light' : 'dark');
                assert.equal(await burger.getAttribute('aria-expanded'), 'true');
                await menu.locator('[data-theme-toggle]').click();
                await menu.locator('.lp-header-mobile-scroll').evaluate(e => e.scrollTop = 0);
                await page.screenshot({path: `${out}${width}-${theme}-open.png`});
                // Desde 10/12/2026 o menu mobile lista as quatro páginas por público, sem o bloco de perfis.
                assert.equal(await menu.getByText('Advocacia', {exact: true}).isVisible(), true);
                await menu.locator('.lp-header-mobile-scroll').evaluate(e => e.scrollTop = e.scrollHeight);
                assert.deepEqual(await box(cta), ctaBox);
                await page.screenshot({path: `${out}${width}-${theme}-profiles.png`});
                await page.keyboard.press('Escape');
                assert.equal(await menu.isVisible(), false);
                assert.equal(await page.locator('#app').evaluate(e => e.inert), false);
                assert.equal(await page.evaluate(() => document.body.classList.contains('overflow-hidden')), false);
                assert.equal(await burger.evaluate(e => e === document.activeElement), true);
                assert.ok(Math.abs(await page.evaluate(() => scrollY) - scrollBefore) < 2);
                await burger.click();
                await menu.getByText('Advocacia', {exact: true}).click();
                await page.waitForURL('**/advocacia');
                assert.equal(await page.locator('#mobile-menu').isVisible(), false);
                await page.locator('#mobile-menu-btn').click();
                assert.equal(await page.locator('.lp-header-mobile-tile[aria-current="page"]').innerText(), 'Advocacia');
                await page.setViewportSize({width: 1440, height: 900});
                assert.equal(await page.locator('#mobile-menu-btn').getAttribute('aria-expanded'), 'false');
                assert.equal(await page.evaluate(() => document.body.classList.contains('overflow-hidden')), false);
                assert.equal(await page.locator('#app').evaluate(e => e.inert), false);
                report.push({width, height, theme, palette, menuBox, ctaBox});
            }
            assert.deepEqual(errors, []);
            console.log('OK', width, height, theme);
            await context.close();
        }
    }
} finally {
    await browser.close();
    writeFileSync(`${out}matrix.json`, JSON.stringify(report, null, 2));
}
