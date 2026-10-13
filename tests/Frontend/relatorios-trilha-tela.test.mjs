import { chromium } from '../../video-demo/node_modules/playwright/index.mjs';
import { readFileSync, mkdirSync } from 'node:fs';
import { execFileSync } from 'node:child_process';
import assert from 'node:assert/strict';

// Tela real de /app/relatorios com a trilha. Pedido gravado e revertido no banco de teste; todas as
// requisições interceptadas, sem consulta paga.
const fx = JSON.parse(execFileSync('docker', ['exec', '-i', '-e', 'TRILHA_TELA=1', 'oficialdata-app-test-1', 'php', '/dev/stdin'], {
    input: readFileSync(new URL('./fixtures/relatorios-trilha.php', import.meta.url)), maxBuffer: 16 * 1024 * 1024,
}));
const publicRoot = new URL('../../public/', import.meta.url);
const evidencia = new URL('../../assets-privados/relatorios-trilha-20261013/', import.meta.url);
mkdirSync(evidencia, { recursive: true });
const id = fx.pedido.id, outro = fx.outro.id;
const totalOrigens = fx.pedidoComTrilha.trilha.etapas.reduce((n, e) => n + e.origens.length, 0);

const browser = await chromium.launch({ headless: true, args: ['--no-sandbox'] });
try {
    for (const width of [1440, 390]) for (const theme of ['light', 'dark']) {
        const page = await browser.newPage({ viewport: { width, height: 900 } });
        const erros = [], gets = [];
        page.on('pageerror', e => erros.push(e.message));
        await page.addInitScript(t => { localStorage.setItem('oficialdata_theme', t); localStorage.setItem('oficialdata-theme', t); }, theme);
        await page.route('**/*', async route => {
            const req = route.request(), url = new URL(req.url());
            if (url.hostname !== 'oficialdata.com.br') return route.fulfill({ body: '', contentType: req.resourceType() === 'script' ? 'application/javascript' : 'text/plain' });
            if (/^\/(build|css|js|images)\//.test(url.pathname)) {
                try { return await route.fulfill({ path: new URL(url.pathname.slice(1), publicRoot).pathname }); }
                catch { return route.fulfill({ status: 404, body: '' }); }
            }
            if (url.pathname === '/api/csrf-token') return route.fulfill({ json: { csrf_token: 'test' } });
            const m = url.pathname.match(/^\/app\/relatorios\/(\d+)$/);
            if (m && req.method() === 'GET') {
                gets.push(url.pathname + url.search);
                const pedido = Number(m[1]) === id ? (url.searchParams.get('trilha') === '1' ? fx.pedidoComTrilha : fx.pedido) : fx.outro;
                return route.fulfill({ json: { success: true, pedido } });
            }
            if (url.pathname === '/app/relatorios') {
                return route.fulfill({ contentType: 'text/html', body: req.headers()['x-requested-with'] ? fx.relatorios : fx.layout });
            }
            if (req.headers()['x-requested-with']) return route.fulfill({ contentType: 'text/html', body: '<h1>Dashboard</h1>' });
            return route.fulfill({ json: { success: true, data: [], total: 0 } });
        });
        await page.goto(`https://oficialdata.com.br/app/relatorios?pedido=${id}`);
        await page.evaluate(t => { document.documentElement.dataset.theme = t; document.documentElement.classList.toggle('dark', t === 'dark'); }, theme);

        // Carga com ?pedido= já traz a trilha: ela aparece e as barras somem.
        await page.waitForSelector('#rel-trilha .rel-trilha__etapa');
        assert.equal(await page.locator('#rel-trilha').isVisible(), true);
        assert.equal(await page.locator('#rel-etapas').isVisible(), false);
        assert.equal(await page.locator('#rel-trilha .rel-trilha__origem').count(), totalOrigens);

        // Polling: o pedido da tela pede a trilha; o outro pedido aberto do histórico, não.
        await page.waitForTimeout(4600);
        assert.ok(gets.includes(`/app/relatorios/${id}?trilha=1`), gets.join(', '));
        assert.ok(gets.includes(`/app/relatorios/${outro}`), gets.join(', '));
        assert.ok(!gets.includes(`/app/relatorios/${outro}?trilha=1`), gets.join(', '));

        if (width <= 560) {
            // A barra presa da trilha fica ABAIXO da topbar móvel do layout, nunca escondida sob ela.
            await page.locator('.rel-trilha__etapas').evaluate(e => e.scrollIntoView({ block: 'start' }));
            await page.waitForTimeout(200);
            const coberta = await page.locator('.rel-trilha__barra').evaluate(barra => {
                const r = barra.getBoundingClientRect();
                const alvo = document.elementFromPoint(r.left + r.width / 2, r.top + r.height / 2);
                return alvo && barra.contains(alvo) ? null : (alvo ? alvo.className : 'nada');
            });
            assert.equal(coberta, null, `barra coberta por ${coberta}`);
            await page.locator('#rel-andamento').evaluate(e => e.scrollIntoView({ block: 'start' }));
        }
        await page.screenshot({ path: new URL(`tela-${width}-${theme}.png`, evidencia).pathname });

        // Trocar de pedido: busca a trilha na hora; sem trilha na resposta, volta às barras.
        // O histórico só aparece no passo 1: a pessoa volta por "Gerar outro relatório" e escolhe o outro pedido.
        await page.locator('#rel-gerar-outro').click();
        gets.length = 0;
        await page.locator(`[data-acompanhar="${outro}"]`).click();
        await page.waitForTimeout(800);
        assert.ok(gets.includes(`/app/relatorios/${outro}?trilha=1`), gets.join(', '));
        assert.equal(await page.locator('#rel-trilha').isVisible(), false);
        assert.equal(await page.locator('#rel-etapas').isVisible(), true);

        // Sair pela SPA para o polling e solta a trilha.
        await page.evaluate(() => window.navigateTo('/app/dashboard'));
        await page.waitForTimeout(300);
        gets.length = 0;
        await page.waitForTimeout(4600);
        assert.deepEqual(gets, []);
        assert.deepEqual(erros, []);
        await page.close();
    }
    console.log('relatorios-trilha-tela: ok');
} finally {
    await browser.close();
}
