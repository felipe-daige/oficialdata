// HOME_URL=http://127.0.0.1:18672 node tests/Frontend/landing-menu-mobile.test.mjs
import assert from 'node:assert/strict';
import {mkdirSync, writeFileSync} from 'node:fs';
import {join} from 'node:path';

const {chromium} = await import(process.env.PLAYWRIGHT_MODULE ?? '../../video/node_modules/playwright/index.mjs');
const base = new URL(process.env.HOME_URL || 'https://oficialdata.com.br/');
const local = ['127.0.0.1', 'localhost', '[::1]'].includes(base.hostname);
const out = process.env.HOME_QA_OUT || new URL('../../assets-privados/criativos/landing-home-2026-10/menu-mobile-qa/', import.meta.url).pathname;
const profiles = ['/advocacia', '/imobiliarias', '/credito-e-cobranca', '/empresas'];
mkdirSync(out, {recursive: true});
const browser = await chromium.launch({args: ['--no-sandbox']});
const report = [];
const box = locator => locator.boundingBox();
const focused = locator => locator.evaluate(e => e === document.activeElement);
const tight = page => page.evaluate(() => document.documentElement.scrollWidth <= innerWidth + 1);
const contrast = (foreground, background) => {
    const luminance = color => color.match(/[\d.]+/g).slice(0, 3).map(Number).map(v => {
        v /= 255;
        return v <= .04045 ? v / 12.92 : ((v + .055) / 1.055) ** 2.4;
    }).reduce((sum, v, i) => sum + v * [.2126, .7152, .0722][i], 0);
    const a = luminance(foreground), b = luminance(background);
    return (Math.max(a, b) + .05) / (Math.min(a, b) + .05);
};

async function checkProfiles(links) {
    const urls = await links.evaluateAll(items => items.map(a => new URL(a.href).pathname));
    for (const path of profiles) {
        assert.equal(urls.filter(url => url === path).length, 1, 'Um link para ' + path);
    }
}

async function checkTouchTargets(container) {
    const small = await container.locator('a:visible, button:visible').evaluateAll(controls => controls
        .filter(el => el.getBoundingClientRect().height < 44 || el.getBoundingClientRect().width < 44)
        .map(el => el.innerText.trim() || el.getAttribute('aria-label') || el.className));
    assert.deepEqual(small, [], 'Alvos de toque menores que 44 px');
}

async function checkFooter(footer, width) {
    const nav = footer.locator('nav[aria-label="Links do rodapé"]');
    assert.equal(await nav.isVisible(), true);
    await checkProfiles(nav.locator('a'));
    if (width < 1024) await checkTouchTargets(footer);
    const buttons = nav.locator('button[aria-controls]:visible');
    assert.equal(await buttons.count(), width < 760 ? 3 : 0);
    if (width >= 760) {
        assert.equal(await nav.locator('ul:visible').count(), 3);
        return;
    }
    for (const button of await buttons.all()) {
        const list = nav.locator('#' + await button.getAttribute('aria-controls'));
        assert.equal(await list.isVisible(), false);
        await button.press('Enter');
        assert.equal(await list.isVisible(), true);
        assert.equal(await button.getAttribute('aria-expanded'), 'true');
        await checkTouchTargets(list);
        await button.press('Space');
        assert.equal(await list.isVisible(), false);
        assert.equal(await button.getAttribute('aria-expanded'), 'false');
    }
    await footer.locator('a[aria-label="Voltar ao topo"]').click();
    await footer.page().waitForFunction(() => scrollY === 0);
}

async function checkDesktop(page) {
    const platform = page.locator('#plataforma-menu');
    const audiences = page.locator('#solutions-menu');
    const platformTrigger = platform.locator('summary');
    const audienceTrigger = audiences.locator('summary');
    const platformPanel = platform.locator('.lp-header-dropdown');
    const audiencePanel = audiences.locator('.lp-header-dropdown');
    assert.equal(await page.locator('#mobile-menu-btn').isVisible(), false);
    assert.equal(await page.locator('.lp-header-mobile-controls').isVisible(), false);
    assert.equal(await page.locator('.lp-header a[href="/login"]:visible').count(), 1);
    await platformTrigger.click();
    assert.equal(await platformPanel.isVisible(), true);
    assert.equal(await audiencePanel.isVisible(), false);
    await audienceTrigger.click();
    assert.equal(await audiencePanel.isVisible(), true);
    assert.equal(await platformPanel.isVisible(), false);
    await checkProfiles(audiencePanel.locator('a'));
    await page.keyboard.press('Escape');
    assert.equal(await audiencePanel.isVisible(), false);
    assert.ok(await focused(audienceTrigger));
    await platformTrigger.click();
    await page.keyboard.press('Escape');
    assert.equal(await platformPanel.isVisible(), false);
    assert.ok(await focused(platformTrigger));
}

async function checkMenuColors(menu, cta) {
    // Os cartões podem ser transparentes sobre a superfície do menu.
    const colors = el => {
        const text = el.querySelector('strong') || el;
        let surface = text;
        while (surface.parentElement && getComputedStyle(surface).backgroundColor === 'rgba(0, 0, 0, 0)') {
            surface = surface.parentElement;
        }
        return [getComputedStyle(text).color, getComputedStyle(surface).backgroundColor];
    };
    const [text, surface] = await menu.locator('.lp-header-mobile-tile').first().evaluate(colors);
    const [ctaText, ctaBackground] = await cta.evaluate(colors);
    assert.ok(contrast(text, surface) >= 4.5, 'Contraste do menu');
    assert.ok(contrast(ctaText, ctaBackground) >= 4.5, 'Contraste do CTA');
    return {text, surface, ctaText, ctaBackground};
}

async function checkMenuState(page, open) {
    await page.locator('#mobile-menu').waitFor({state: open ? 'visible' : 'hidden'});
    assert.equal(await page.locator('#mobile-menu-btn').getAttribute('aria-expanded'), String(open));
    assert.equal(await page.locator('#app').evaluate(e => e.inert), open);
    assert.equal(await page.locator('.od-home-footer').evaluate(e => e.inert), open);
    assert.equal(await page.evaluate(() => document.body.classList.contains('overflow-hidden')), open);
}

async function checkMobile(page, height, theme, capture) {
    const burger = page.locator('#mobile-menu-btn');
    const menu = page.locator('#mobile-menu');
    const brand = page.locator('.lp-header .brand-lockup');
    const login = page.locator('.lp-header-mobile-controls a[href="/login"]');
    const tiles = menu.locator('.lp-header-mobile-tile');
    const audiences = menu.locator('a[data-publico-link]');
    const cta = menu.locator('a[href="/cadastro"]');
    const scroll = menu.locator('.lp-header-mobile-scroll');
    assert.equal(await login.isVisible(), true);
    const [brandBox, loginBox, burgerBox] = await Promise.all([box(brand), box(login), box(burger)]);
    assert.ok(brandBox.x + brandBox.width <= loginBox.x);
    assert.ok(loginBox.x + loginBox.width <= burgerBox.x);
    assert.ok(loginBox.height >= 44 && burgerBox.height >= 44);
    await page.evaluate(() => scrollTo({top: 300, behavior: 'instant'}));
    const scrollBefore = await page.evaluate(() => scrollY);
    await burger.click();
    await checkMenuState(page, true);
    assert.equal(await menu.locator('a[href="/login"]').count(), 0);
    assert.equal(await tiles.count(), 8);
    assert.equal(await audiences.count(), 4);
    await checkProfiles(audiences);
    await checkTouchTargets(menu);
    assert.ok(await tiles.evaluateAll(items => items.every(tile => {
        const outer = tile.getBoundingClientRect();
        const label = (tile.querySelector('strong') || tile.querySelector('span')).getBoundingClientRect();
        return label.width > 0 && label.left >= outer.left + 8 && label.right <= outer.right - 8;
    })), 'Os títulos cabem nos cartões');
    assert.equal(await page.locator('.lp-header-close').isVisible(), true);
    assert.equal(await page.locator('.lp-header-hamburger').isVisible(), false);
    assert.ok(await tight(page));
    const menuBox = await box(menu), ctaBox = await box(cta);
    assert.ok(Math.abs(menuBox.y - 72) <= 1 && Math.abs(menuBox.y + menuBox.height - height) <= 1);
    assert.ok(ctaBox.y + ctaBox.height <= height && ctaBox.height >= 48);
    const palette = await checkMenuColors(menu, cta);
    await page.keyboard.press('Tab');
    await cta.focus();
    assert.ok(await cta.evaluate(e => e.matches(':focus-visible')));
    await page.keyboard.press('Tab');
    assert.ok(await focused(brand));
    await page.keyboard.press('Shift+Tab');
    assert.ok(await focused(cta));
    for (const expected of [theme === 'dark' ? 'light' : 'dark', theme]) {
        await menu.locator('[data-theme-toggle]').click();
        await page.waitForFunction(t => document.documentElement.dataset.theme === t, expected);
        await page.evaluate(() => Promise.allSettled(document.getAnimations()
            .filter(animation => animation.effect?.pseudoElement?.startsWith('::view-transition'))
            .map(animation => animation.finished)));
        await checkMenuState(page, true);
    }
    await scroll.evaluate(e => e.scrollTop = 0);
    await capture('open');
    const law = audiences.filter({hasText: 'Advocacia'});
    assert.equal(await law.getByText('Advocacia', {exact: true}).isVisible(), true);
    await scroll.evaluate(e => e.scrollTop = e.scrollHeight);
    assert.deepEqual(await box(cta), ctaBox);
    await capture('profiles');
    await page.keyboard.press('Escape');
    await checkMenuState(page, false);
    assert.ok(await focused(burger));
    assert.ok(Math.abs(await page.evaluate(() => scrollY) - scrollBefore) < 2);
    await burger.click();
    await law.click();
    await page.waitForURL(new URL('/advocacia', base).href, {waitUntil: 'load'});
    await checkMenuState(page, false);
    await burger.click();
    await checkMenuState(page, true);
    assert.equal(await law.getAttribute('aria-current'), 'page');
    assert.equal(await menu.locator('a[data-publico-link][aria-current="page"]').count(), 1);
    await page.setViewportSize({width: 1440, height: 900});
    await page.waitForFunction(() => document.getElementById('mobile-menu-btn').getAttribute('aria-expanded') === 'false');
    await checkMenuState(page, false);
    return {palette, menuBox, ctaBox};
}

try {
    for (const [width, height] of [[320, 568], [360, 800], [390, 844], [430, 932], [768, 1024], [1023, 768], [1024, 900], [1440, 900]]) {
        for (const theme of ['light', 'dark']) {
            const mobile = width < 1024;
            const context = await browser.newContext({
                viewport: {width, height}, isMobile: mobile, hasTouch: mobile,
                serviceWorkers: local ? 'block' : 'allow',
            });
            if (local) {
                await context.route('**/*', route => new URL(route.request().url()).origin === base.origin
                    ? route.continue() : route.abort());
            }
            await context.addInitScript(t => {
                localStorage.setItem('oficialdata-theme', t);
                localStorage.setItem('od_cookie_consent', 'rejected');
            }, theme);
            const page = await context.newPage();
            page.setDefaultTimeout(45000);
            const errors = [];
            page.on('pageerror', error => errors.push(error.message));
            const capture = label => page.screenshot({path: join(out, width + '-' + theme + '-' + label + '.png')});
            try {
                assert.equal((await page.goto(base.href, {waitUntil: 'load'})).status(), 200);
                await page.evaluate(() => document.fonts.ready);
                assert.ok(await tight(page));
                assert.equal(await page.locator('html').getAttribute('data-theme'), theme);
                await capture('closed');
                await checkFooter(page.locator('.od-home-footer'), width);
                const details = mobile ? await checkMobile(page, height, theme, capture) : await checkDesktop(page);
                assert.deepEqual(errors, []);
                report.push({width, height, theme, ...details});
                console.log('OK', width, height, theme);
            } finally {
                await context.close();
            }
        }
    }
} finally {
    await browser.close();
    writeFileSync(join(out, 'matrix.json'), JSON.stringify(report, null, 2));
}
