import {chromium} from '../../video/node_modules/playwright/index.mjs';
import assert from 'node:assert/strict';
import {mkdirSync, writeFileSync} from 'node:fs';

const out = new URL('../../assets-privados/criativos/landing-home-2026-10/planos-cards-qa/', import.meta.url).pathname;
mkdirSync(out, {recursive: true});
const browser = await chromium.launch({args: ['--no-sandbox']});
const report = [];

try {
    for (const width of [320, 390, 640, 768, 1024, 1280, 1440, 1920]) {
        for (const theme of ['light', 'dark']) {
            const context = await browser.newContext({viewport: {width, height: 1000}, isMobile: width < 640, hasTouch: width < 1024});
            await context.addInitScript(t => {
                localStorage.setItem('oficialdata-theme', t);
                localStorage.setItem('od_cookie_consent', 'rejected');
            }, theme);
            const page = await context.newPage(), errors = [], bad = [];
            page.on('pageerror', error => errors.push(error.message));
            page.on('response', response => {
                if (response.url().startsWith('https://oficialdata.com.br/') && response.status() >= 400) bad.push([response.status(), response.url()]);
            });
            assert.equal((await page.goto('https://oficialdata.com.br/', {waitUntil: 'networkidle'})).status(), 200);
            await page.evaluate(() => document.fonts.ready);
            const section = page.locator('[data-home-planos]');
            assert.equal(await section.locator('[data-home-plano="free"]').count(), 1);
            assert.equal(await section.locator('.od-home-offer--featured').count(), 1);
            assert.equal(await section.locator('[role="tab"]').count(), 2);

            for (const [category, count] of [['juridico', 4], ['investigativo', 3]]) {
                const tab = page.locator(`[data-plano-aba="${category}"]`);
                await tab.click();
                assert.equal(await tab.getAttribute('aria-selected'), 'true');
                const panel = page.locator(`[data-plano-painel="${category}"]`);
                assert.equal(await section.locator('[role="tabpanel"]:visible').count(), 1);
                assert.equal(await panel.locator('article').count(), count);
                assert.ok(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth + 1));
                const metrics = await panel.evaluate(root => {
                    const cards = [...root.querySelectorAll('article')];
                    const ratios = [];
                    const luminance = color => color.match(/[\d.]+/g).slice(0, 3).map(Number).map(v => {
                        v /= 255;
                        return v <= .04045 ? v / 12.92 : ((v + .055) / 1.055) ** 2.4;
                    }).reduce((sum, v, i) => sum + v * [.2126, .7152, .0722][i], 0);
                    for (const el of root.querySelectorAll('p, h4, li span, li strong, .od-home-offer__cta')) {
                        let ancestor = el, background;
                        while (ancestor) {
                            background = getComputedStyle(ancestor).backgroundColor;
                            if (background !== 'rgba(0, 0, 0, 0)' && background !== 'transparent') break;
                            ancestor = ancestor.parentElement;
                        }
                        const a = luminance(getComputedStyle(el).color), b = luminance(background);
                        ratios.push((Math.max(a, b) + .05) / (Math.min(a, b) + .05));
                    }
                    return {
                        overflow: cards.some(card => card.scrollWidth > card.clientWidth + 1),
                        textOverflow: cards.some(card => [...card.querySelectorAll('p, h4, li, a')].some(el => el.scrollWidth > el.clientWidth + 1)),
                        fontMin: Math.min(...[...root.querySelectorAll('p, h4, li, a, strong, span')].map(el => parseFloat(getComputedStyle(el).fontSize))),
                        contrastMin: Math.min(...ratios),
                        cards: cards.map(card => {const r = card.getBoundingClientRect(), c = card.querySelector('a').getBoundingClientRect(); return {x: r.x, y: r.y, height: r.height, width: r.width, ctaBottom: c.bottom, ctaWidth: c.width, ctaHeight: c.height, features: card.querySelectorAll('li').length};}),
                    };
                });
                assert.equal(metrics.overflow, false, JSON.stringify(metrics));
                assert.equal(metrics.textOverflow, false, JSON.stringify(metrics));
                assert.ok(metrics.fontMin >= 14);
                assert.ok(metrics.contrastMin >= 4.5, `${width} ${theme} ${category} contrast ${metrics.contrastMin}`);
                assert.ok(metrics.cards.every(card => card.features === 3 && card.ctaHeight >= 48));
                if (width >= 1100) {
                    assert.ok(metrics.cards.every(card => Math.abs(card.y - metrics.cards[0].y) < 1));
                    assert.ok(metrics.cards.every(card => Math.abs(card.ctaBottom - metrics.cards[0].ctaBottom) < 1));
                }
                if (width < 640) assert.ok(metrics.cards.every(card => Math.abs(card.x - metrics.cards[0].x) < 1));
                if (category === 'investigativo') {
                    const investigacao50 = await panel.locator('[data-home-plano="investigacao_ilimitado"]').innerText();
                    assert.match(investigacao50, /Investigação 50/);
                    assert.match(investigacao50, /50\s*(?:\/dia|localizações por dia)/);
                    assert.doesNotMatch(await panel.innerText(), /OAB|combinações de partes|Cálculos judiciais/);
                }
                await section.screenshot({path: `${out}${width}-${theme}-${category}.png`, style: '.lp-header {visibility:hidden !important}'});
                const firstCta = panel.locator('a').first();
                await page.keyboard.press('Tab');
                await firstCta.focus();
                assert.equal(await firstCta.evaluate(el => el.matches(':focus-visible')), true);
                await firstCta.hover();
                assert.ok(await firstCta.evaluate(el => getComputedStyle(el).outlineStyle !== 'none'));
                const links = await panel.locator('article').evaluateAll(cards => cards.map(card => ({code: card.dataset.homePlano, href: card.querySelector('a').href})));
                for (const link of links) assert.equal(new URL(link.href).searchParams.get('plano'), link.code);
                report.push({width, theme, category, metrics, links});
            }
            const firstTab = page.locator('[data-plano-aba="juridico"]');
            await firstTab.focus();
            await page.keyboard.press('Home');
            await page.keyboard.press('ArrowRight');
            assert.equal(await page.locator('[data-plano-aba="investigativo"]').getAttribute('aria-selected'), 'true');
            await page.keyboard.press('Tab');
            assert.equal(await page.locator('#home-planos-investigativo').evaluate(el => el === document.activeElement), true);
            await firstTab.focus(); await page.keyboard.press('End'); await page.keyboard.press('ArrowLeft');
            assert.equal(await firstTab.getAttribute('aria-selected'), 'true');
            await page.evaluate(() => window.OficialDataTheme.toggle());
            assert.equal(await firstTab.getAttribute('aria-selected'), 'true');
            assert.equal(await page.locator('html').getAttribute('data-theme'), theme === 'dark' ? 'light' : 'dark');
            assert.equal(await section.locator('a[href$="/precos"]').count(), 1);
            assert.deepEqual(errors, []); assert.deepEqual(bad, []);
            console.log('OK', width, theme, 'both categories');
            await context.close();
        }
    }
    for (const width of [320, 1440]) {
        const page = await browser.newPage({viewport: {width, height: 1000}, javaScriptEnabled: false});
        assert.equal((await page.goto('https://oficialdata.com.br/')).status(), 200);
        assert.equal(await page.locator('[data-plano-painel]:visible').count(), 2);
        assert.equal(await page.locator('[data-home-planos] article:visible').count(), 8);
        assert.equal(await page.locator('[data-planos-abas]').isVisible(), false);
        assert.ok(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth + 1));
        await page.close(); console.log('OK no JS', width);
    }
} finally {
    await browser.close();
    writeFileSync(`${out}matrix.json`, JSON.stringify(report, null, 2));
}
