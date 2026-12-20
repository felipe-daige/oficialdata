// Validação visual headless do acompanhamento da colagem (/app/processos/listas/{id}): página real
// (controller + layout) com dados sintéticos do fixture, sem rede real — toda requisição é servida
// aqui. Três estados (em andamento, concluída com 8 tribunais, concluída sem pasta) × 1440/390 px
// × claro/escuro, e o botão da pasta com e sem movimento reduzido.
// Capturas em assets-privados (binário nunca entra em git/docs). `CNJ_DB` escolhe o banco de teste.
// Spec: docs/produtos/monitoramento-processos/colar-varios-cnj-acompanhamento.md
import { chromium } from '../../video/node_modules/playwright/index.mjs';
import { readFileSync, mkdirSync } from 'node:fs';
import { execFileSync } from 'node:child_process';
import assert from 'node:assert/strict';

const fx = JSON.parse(process.env.COLAGEM_FIXTURE ? readFileSync(process.env.COLAGEM_FIXTURE) : execFileSync('docker', ['exec', '-i', '-e', 'APP_ENV=testing',
    '-e', 'DB_DATABASE=' + (process.env.CNJ_DB || 'oficialdata_test'), '-e', 'CACHE_STORE=array', '-e', 'QUEUE_CONNECTION=sync', '-e', 'SESSION_DRIVER=array',
    'oficialdata-app-test-1', 'php'], { input: readFileSync(new URL('./fixtures/colagem-acompanhamento.php', import.meta.url)), maxBuffer: 64 * 1024 * 1024 }));
const out = process.env.COLAGEM_EVIDENCIAS || '/var/www/html/oficialdata/assets-privados/colagem-acompanhamento-20261024';
mkdirSync(out, { recursive: true });
const mime = (p) => p.endsWith('.js') ? 'application/javascript' : p.endsWith('.css') ? 'text/css' : p.endsWith('.woff2') ? 'font/woff2' : p.endsWith('.png') ? 'image/png' : 'image/svg+xml';
const browser = await chromium.launch({ args: ['--no-sandbox'] });

async function abrir(chave, width, theme, reduzido = false) {
    const page = await browser.newPage({ viewport: { width, height: width < 640 ? 844 : 1000 }, reducedMotion: reduzido ? 'reduce' : 'no-preference' });
    const errors = [];
    await page.addInitScript((t) => localStorage.setItem('oficialdata-theme', t), theme);
    page.on('pageerror', (e) => errors.push(e.message));
    await page.route('**/*', async (route) => {
        const u = new URL(route.request().url()), p = u.pathname;
        if (/^\/(build|js|css|images|binary_files)\//.test(p)) {
            try { return route.fulfill({ body: readFileSync('/var/www/html/oficialdata/public' + p), contentType: mime(p) }); } catch { return route.fulfill({ status: 404, body: '' }); }
        }
        const m = p.match(/^\/app\/processos\/listas\/(\d+)(\/status)?$/);
        if (m) {
            const fxDe = Object.values(fx).find((f) => String(f.id) === m[1]);
            return m[2] ? route.fulfill({ json: fxDe.status }) : route.fulfill({ body: fxDe.html, contentType: 'text/html' });
        }
        return route.fulfill({ json: {} });
    });
    await page.goto(`https://processos.test/app/processos/listas/${fx[chave].id}`);
    // Mouse longe da sidebar: no canto (0,0) ela abre por hover e cobre a captura.
    await page.mouse.move(width - 4, 400);
    await page.evaluate(() => document.fonts.ready);
    await page.waitForTimeout(400);
    return { page, errors };
}

const semRolagemHorizontal = (page) => page.evaluate(() => document.scrollingElement.scrollWidth <= innerWidth);
const luminancia = (hex) => {
    const c = hex.replace('#', '').match(/../g).map((x) => parseInt(x, 16) / 255).map((v) => (v <= 0.03928 ? v / 12.92 : ((v + 0.055) / 1.055) ** 2.4));
    return 0.2126 * c[0] + 0.7152 * c[1] + 0.0722 * c[2];
};
const contrasteComBranco = (hex) => 1.05 / (luminancia(hex) + 0.05);

try {
    for (const width of [1440, 390]) {
        for (const theme of ['light', 'dark']) {
            for (const chave of ['andando', 'pronta', 'sempasta']) {
                const { page, errors } = await abrir(chave, width, theme);
                const tag = `${chave}-${width}-${theme}`;
                assert.deepEqual(errors, [], 'erro de página em ' + tag);
                assert.equal(await semRolagemHorizontal(page), true, 'rolagem horizontal em ' + tag);
                assert.equal(await page.locator('#colagem-root').getAttribute('data-estado'), fx[chave].status.estado);
                const ctaVisivel = await page.locator('[data-colagem-cta]').isVisible();
                assert.equal(ctaVisivel, chave !== 'andando', 'bloco do botão em ' + tag);
                if (chave === 'pronta') {
                    const cta = page.locator('.colagem-cta');
                    assert.equal(await cta.isVisible(), true);
                    assert.equal(await page.locator('.colagem-cta__halo').evaluate((e) => getComputedStyle(e).animationName), 'colagem-onda');
                    const [de, ate] = await cta.evaluate((e) => {
                        const cs = getComputedStyle(e);
                        const resolver = (v) => { const d = document.createElement('div'); d.style.color = v; document.body.appendChild(d); const c = getComputedStyle(d).color; d.remove(); return c; };
                        return [resolver(cs.getPropertyValue('--colagem-cta-de').trim()), resolver(cs.getPropertyValue('--colagem-cta-ate').trim())];
                    });
                    for (const rgb of [de, ate]) {
                        const hex = '#' + rgb.match(/\d+/g).slice(0, 3).map((n) => Number(n).toString(16).padStart(2, '0')).join('');
                        assert.ok(contrasteComBranco(hex) >= 4.5, `contraste do botão ${hex} = ${contrasteComBranco(hex).toFixed(2)} em ${tag}`);
                    }
                    // 8 tribunais: o mapa pagina de 6 em 6.
                    assert.equal(await page.locator('.rede-map-nav').isVisible(), true);
                    assert.equal(await page.locator('.rede-nodes .rede-node').count(), 6);
                }
                if (chave === 'sempasta') assert.ok((await page.locator('[data-colagem-cta]').innerText()).includes('A pasta desta lista foi excluída.'));
                // Nota do rodapé segue o estado; linha do tempo de outro dia mostra o dia (24/10/2026).
                const nota = page.locator('[data-colagem-nota]');
                if (chave === 'andando') assert.ok((await nota.innerText()).includes('a busca continua em segundo plano'), 'nota em ' + tag);
                if (chave === 'pronta') {
                    assert.equal(await nota.isVisible(), true, 'nota em ' + tag);
                    assert.ok(!(await nota.innerText()).includes('a busca continua'), 'nota em ' + tag);
                }
                if (chave === 'sempasta') {
                    assert.equal(await nota.isVisible(), false, 'nota em ' + tag);
                    assert.match(await page.locator('.colagem-evento__hora').first().innerText(), /^\d{2}\/\d{2} \d{2}:\d{2}$/, 'dia no evento em ' + tag);
                }
                if (chave === 'andando') {
                    assert.equal(await page.locator('[data-colagem-nao-entraram]').isVisible(), true);
                    assert.ok((await page.locator('[data-colagem-lista] li').count()) >= 10);
                }
                await page.waitForTimeout(chave === 'pronta' ? 1800 : 200);
                // Topo na tela visível (a captura de página inteira redimensiona a janela e a sidebar
                // fixa se estica por cima do conteúdo — efeito da captura, não da página).
                await page.screenshot({ path: `${out}/${tag}-topo.png` });
                await page.screenshot({ path: `${out}/${tag}.png`, fullPage: true });
                if (chave === 'pronta' && width === 1440) {
                    await page.locator('.colagem-cta').hover();
                    await page.waitForTimeout(400);
                    await page.locator('[data-colagem-cta]').screenshot({ path: `${out}/${tag}-hover.png` });
                    await page.locator('.colagem-cta').focus();
                    await page.waitForTimeout(250);
                    await page.locator('[data-colagem-cta]').screenshot({ path: `${out}/${tag}-foco.png` });
                }
                await page.close();
            }
        }
    }
    // Movimento reduzido: nada se move no botão.
    const { page } = await abrir('pronta', 1440, 'light', true);
    assert.equal(await page.locator('.colagem-cta__halo').evaluate((e) => getComputedStyle(e).animationName), 'none');
    await page.close();
    console.log('ok — capturas em ' + out);
} finally {
    await browser.close();
}
