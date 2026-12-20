import { chromium } from '../../video/node_modules/playwright/index.mjs';
import { readFileSync, mkdirSync } from 'node:fs';
import assert from 'node:assert/strict';
import { execFileSync } from 'node:child_process';

// Lote 994: as UFs surgiam uma a uma e todas numeradas 01. Tela e JS reais, transporte sintético,
// fixture em transação revertida num banco exclusivo.
const database = process.env.REDE_DB || 'oficialdata_test_rede';
const fixture = JSON.parse(execFileSync('docker', ['exec', '-i', '-e', `DB_DATABASE=${database}`, '-e', 'CACHE_STORE=array', 'oficialdata-app-test-1', 'php'],
    {input: readFileSync(new URL('./fixtures/rede-surgimento.php', import.meta.url)), maxBuffer: 20 * 1024 * 1024}));
const evidence = process.env.REDE_EVIDENCIAS || '/var/www/html/oficialdata/assets-privados/rede-surgimento-20261018';
mkdirSync(evidence, {recursive: true});
const browser = await chromium.launch({headless: true, executablePath: '/root/.cache/ms-playwright/chromium-1243/chrome-linux64/chrome', args: ['--no-sandbox']});
const sobrepostos = () => {
    const toca = (a, b) => Math.min(a.right, b.right) > Math.max(a.left, b.left) + 1 && Math.min(a.bottom, b.bottom) > Math.max(a.top, b.top) + 1;
    const caixas = [...document.querySelectorAll('.rede-node,.rede-centro')].map(e => e.getBoundingClientRect());
    // Selo de desfecho e número saem da borda do cartão; não podem cobrir as legendas do mapa.
    const legendas = [...document.querySelectorAll('.rede-caption,.rede-caption-right')].map(e => e.getBoundingClientRect());
    const enfeites = [...document.querySelectorAll('.rede-node .rede-outcome:not(:empty),.rede-node .rede-number')].map(e => e.getBoundingClientRect());
    return caixas.some((a, i) => caixas.slice(i + 1).some(b => toca(a, b))) || [...caixas, ...enfeites].some(a => legendas.some(b => toca(a, b)));
};
try {
    const cenarios = [];
    for (const width of [1440, 1024, 390]) for (const theme of ['light', 'dark']) cenarios.push({width, theme, motion: 'no-preference'});
    cenarios.push({width: 1440, theme: 'light', motion: 'reduce'});
    for (const {width, theme, motion} of cenarios) {
        const page = await browser.newPage({viewport: {width, height: 1000}, reducedMotion: motion});
        const errors = [];
        let snapshot = structuredClone(fixture.rede);
        page.on('pageerror', e => errors.push(e.message));
        await page.addInitScript(theme => {
            localStorage.setItem('oficialdata-theme', theme); localStorage.setItem('oficialdata_theme', theme);
            window.__streams = []; window.EventSource = class { constructor() { window.__streams.push(this); } close() { this.closed = true; } };
            // Registra a cascata no instante em que o cartão entra no DOM, sem depender de timing.
            window.__atrasos = [];
            new MutationObserver(list => list.forEach(m => m.addedNodes.forEach(n => {
                if (n.classList?.contains('rede-node')) window.__atrasos.push(n.classList.contains('rede-surgindo') ? parseFloat(n.style.animationDelay) : null);
            }))).observe(document, {childList: true, subtree: true});
        }, theme);
        await page.route('**/*', async route => {
            const url = new URL(route.request().url());
            if (/^\/(build|css|js|images|binary_files)\//.test(url.pathname)) {
                try { return route.fulfill({body: readFileSync('/var/www/html/oficialdata/public' + url.pathname), contentType: url.pathname.endsWith('.js') ? 'application/javascript' : url.pathname.endsWith('.css') ? 'text/css' : url.pathname.endsWith('.svg') ? 'image/svg+xml' : url.pathname.endsWith('.woff2') ? 'font/woff2' : 'image/png'}); }
                catch { return route.fulfill({status: 404, body: ''}); }
            }
            if (route.request().resourceType() === 'script') return route.fulfill({contentType: 'application/javascript', body: ''});
            if (url.pathname.endsWith('/status')) return route.fulfill({json: {success: true, status: 'processando', total_resultados: 0, rede: snapshot}});
            if (url.pathname === `/app/consulta/lote/${fixture.id}`) return route.fulfill({contentType: 'text/html', body: fixture.html});
            return route.fulfill({json: {success: true, data: []}});
        });
        // Espera por condição, não por tempo: a VPS tem CPU limitada e o poll pode demorar.
        const atualizar = async pronto => { await page.evaluate(() => window.__streams.find(s => !s.closed).onmessage({data: '{"status":"processando"}'})); await page.waitForFunction(pronto, null, {timeout: 8000}); };
        const assentar = () => page.waitForFunction(() => !document.querySelector('.rede-surgindo, .rede-traco-surgindo, .rede-map.rede-reorganizando'), null, {timeout: 8000});
        await page.goto(`https://rede.oficialdata.test/app/consulta/lote/${fixture.id}`);
        await page.addStyleTag({content: '#sidebar{visibility:hidden}'});
        await page.waitForSelector('.rede-node');
        // As três UFs existem desde o primeiro quadro, numeradas na ordem exibida.
        assert.equal(await page.locator('.rede-node').count(), 3);
        assert.deepEqual(await page.locator('.rede-node [data-numero]').allInnerTexts(), ['01', '02', '03']);
        assert.deepEqual(await page.locator('.rede-tray-source [data-numero]').allTextContents(), ['01', '02', '03']);
        assert.equal(await page.locator('[data-rede-alvo-nome]').innerText(), 'Empresa Exemplo Ltda.');
        const atrasos = await page.evaluate(() => window.__atrasos.slice(0, 3));
        if (motion === 'reduce') assert.deepEqual(atrasos, [null, null, null]);
        else assert.ok(atrasos[0] < atrasos[1] && atrasos[1] < atrasos[2], `cascata ${atrasos} em ${width} ${theme}`);
        await page.evaluate(() => { window.__nos = [...document.querySelectorAll('.rede-node')]; window.__tracos = [...document.querySelectorAll('.rede-conexoes g')]; });
        await assentar();
        assert.equal(await page.evaluate(sobrepostos), false);
        if (width > 520 && motion !== 'reduce') await page.locator('.rede-stage').screenshot({path: `${evidence}/${width}-${theme}-tres-ufs.png`});

        // Resposta chega: o MESMO cartão muda de estado, nada é recriado.
        Object.assign(snapshot.alvos[0].fontes[0], {estado: 'recebida', desfecho: 'sucesso', label: 'Resposta recebida', em: new Date().toISOString()});
        Object.assign(snapshot.alvos[0].fontes[1], {estado: 'processando', label: 'Em consulta'});
        await atualizar(() => document.querySelector('.rede-node[data-fonte="cnd_estadual:BA"]').classList.contains('recebida'));
        assert.equal(await page.evaluate(() => window.__nos.every((n, i) => n === document.querySelectorAll('.rede-node')[i])), true);
        assert.equal(await page.evaluate(() => window.__tracos.every(g => g.isConnected)), true);
        assert.equal(await page.locator('.rede-node[data-fonte="cnd_estadual:BA"] .rede-outcome').innerText(), '✓');
        assert.equal(await page.locator('.rede-node[data-fonte="cnd_estadual:BA"]').getAttribute('class'), 'rede-node recebida');
        assert.match(await page.locator('[data-rede-contagem]').innerText(), /1 de 3/);

        // Fonte nova no conjunto: só ela surge; as outras deslizam para o novo arranjo.
        snapshot = structuredClone(snapshot);
        snapshot.alvos[0].fontes.push({...snapshot.alvos[0].fontes[2], chave: 'cadastro', nome: 'Dados cadastrais', marca: null, sigla: 'RFB', ordem: 4, estado: 'espera', label: 'Aguardando execução'});
        await atualizar(() => document.querySelectorAll('.rede-node').length === 4);
        assert.equal(await page.evaluate(() => window.__nos.every((n, i) => n === document.querySelectorAll('.rede-node')[i])), true);
        assert.deepEqual(await page.locator('.rede-node [data-numero]').allInnerTexts(), ['01', '02', '03', '04']);
        assert.equal(await page.evaluate(() => window.__atrasos.length), 4);
        if (motion !== 'reduce') assert.ok(await page.evaluate(() => window.__atrasos[3] !== null), 'só o cartão novo surge');
        await assentar();
        await page.waitForTimeout(100); // um quadro para o traço alcançar a posição final
        assert.equal(await page.evaluate(sobrepostos), false);
        if (width > 520) {
            // Traço termina onde o cartão está, depois de surgir/deslizar.
            const desvio = await page.evaluate(() => [...document.querySelectorAll('.rede-node')].map(n => {
                const g = document.querySelector(`.rede-conexoes g[data-traco="${n.dataset.fonte}"]`), mapa = document.querySelector('.rede-map').getBoundingClientRect();
                const r = n.getBoundingClientRect();
                return Math.abs(parseFloat(g.querySelector('ellipse').getAttribute('cx')) - (r.left - mapa.left + r.width / 2));
            }));
            assert.ok(desvio.every(d => d < 1.5), `traço solto ${desvio}`);
            const dentro = await page.evaluate(() => { const m = document.querySelector('.rede-map').getBoundingClientRect(); return [...document.querySelectorAll('.rede-node')].every(n => { const r = n.getBoundingClientRect(); return r.left >= m.left && r.right <= m.right; }); });
            assert.equal(dentro, true);
        }
        assert.ok(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth));
        if (width <= 520) await page.screenshot({path: `${evidence}/${width}-${theme}.png`, fullPage: true});
        else await page.locator('.rede-stage').screenshot({path: `${evidence}/${width}-${theme}${motion === 'reduce' ? '-reduzido' : ''}.png`});
        assert.deepEqual(errors, []);
        await page.close();
    }
    console.log(`${cenarios.length} cenários: UFs desde o primeiro quadro, numeração 01–04, cartões preservados, cascata, sem sobreposição; claro/escuro.`);
} finally { await browser.close(); }
