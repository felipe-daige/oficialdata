// Telas reais; banco isolado com rollback. Toda escrita e toda rede externa são interceptadas.
import {chromium} from '../../video/node_modules/playwright/index.mjs';
import {readFileSync, mkdirSync, writeFileSync} from 'node:fs';
import {execFileSync} from 'node:child_process';
import assert from 'node:assert/strict';

const fixture = JSON.parse(execFileSync('docker', ['exec', '-i', '-e', 'APP_ENV=testing', '-e', 'DB_DATABASE=oficialdata_test',
    '-e', 'TJSP_VIGILANCIA_VIEW_ROOT=' + (process.env.TJSP_VIGILANCIA_VIEW_ROOT || ''),
    '-e', 'CACHE_STORE=array', '-e', 'QUEUE_CONNECTION=sync', '-e', 'SESSION_DRIVER=array', 'oficialdata-app-test-1', 'php'],
{input: readFileSync(new URL('./fixtures/tjsp-vigilancia.php', import.meta.url)), maxBuffer: 24 * 1024 * 1024}));
const out = process.env.TJSP_CAPTURAS || '/var/www/html/oficialdata/assets-privados/tjsp-vigilancia-20261017/ui-20261018';
mkdirSync(out, {recursive: true});
const tipos = {js: 'application/javascript', css: 'text/css', woff2: 'font/woff2', png: 'image/png', svg: 'image/svg+xml', jpg: 'image/jpeg', webp: 'image/webp'};
const browser = await chromium.launch({args: ['--no-sandbox']});
const relatorio = [];

// Mede texto visível dos componentes novos sobre o fundo efetivo, incluindo hover e foco.
const contraste = (page) => page.evaluate(() => {
    const cv = document.createElement('canvas').getContext('2d', {willReadFrequently: true});
    const rgba = (c) => { cv.clearRect(0, 0, 1, 1); cv.fillStyle = c; cv.fillRect(0, 0, 1, 1); const d = cv.getImageData(0, 0, 1, 1).data; return [d[0], d[1], d[2], d[3] / 255]; };
    const lum = (c) => c.slice(0, 3).map((v) => { v /= 255; return v <= .04045 ? v / 12.92 : ((v + .055) / 1.055) ** 2.4; }).reduce((a, v, i) => a + v * [.2126, .7152, .0722][i], 0);
    const fundo = (el) => { const cs = []; for (let e = el; e; e = e.parentElement) { const c = rgba(getComputedStyle(e).backgroundColor); cs.push(c); if (c[3] === 1) break; }
        return cs.reverse().reduce((f, c) => f.map((v, i) => i < 3 ? c[i] * c[3] + v * (1 - c[3]) : 1), [255, 255, 255, 1]); };
    return [...document.querySelectorAll('.tjsp-painel *, .tjsp-documentos *')].flatMap((el) => {
        if (!el.checkVisibility() || el.closest(':disabled') || ![...el.childNodes].some((n) => n.nodeType === 3 && n.textContent.trim())) return [];
        const s = getComputedStyle(el), f = fundo(el), c = rgba(s.color), t = f.map((v, i) => i < 3 ? c[i] * c[3] + v * (1 - c[3]) : 1);
        const ratio = (Math.max(lum(t), lum(f)) + .05) / (Math.min(lum(t), lum(f)) + .05);
        if (ratio < 4.5) return [el.textContent.trim().slice(0, 45) + ': ' + ratio.toFixed(2)];
        return [];
    });
});
try {
    for (const largura of [1440, 1024, 390, 320]) for (const tema of ['light', 'dark']) {
        const page = await browser.newPage({viewport: {width: largura, height: 960}, reducedMotion: 'reduce'});
        const erros = [], escritas = [];
        let modo = 'ok';
        page.on('pageerror', (e) => erros.push(e.message));
        await page.addInitScript((t) => localStorage.setItem('oficialdata-theme', t), tema);
        await page.route('**/*', async (route) => {
            const req = route.request(), p = new URL(req.url()).pathname;
            if (/^\/(build|js|css|images|binary_files)\//.test(p)) {
                try { return route.fulfill({body: readFileSync('/var/www/html/oficialdata/public' + p), contentType: tipos[p.split('.').pop()] || 'application/octet-stream'}); }
                catch { return route.fulfill({status: 404, body: ''}); }
            }
            if (p === '/app/vigilancia' && req.method() === 'GET') return route.fulfill({contentType: 'text/html', body: fixture.vigilancia});
            if (p === '/app/processos/' + fixture.processo_id && req.method() === 'GET') return route.fulfill({contentType: 'text/html', body: fixture.processo});
            if (p === '/login') return route.fulfill({contentType: 'text/html', body: '<h1>Autenticação necessária</h1>'});
            if (p.endsWith('/conferencia') && req.method() === 'POST') {
                const body = req.postDataJSON(); escritas.push(body);
                await new Promise((r) => setTimeout(r, 250));
                if (modo === 'sessao') return route.fulfill({status: 419, body: '<html>Sessão expirada</html>', contentType: 'text/html'});
                if (modo === 'rede') return route.abort('failed');
                return route.fulfill({json: {ok: true, nivel: body.resposta === 'sim' ? 'confirmado' : 'descartado',
                    vinculo_documento_id: modo === 'outro' ? -1 : body.vinculo_documento_id}});
            }
            return route.fulfill({json: {}});
        });
        const semOverflow = () => page.evaluate(() => [...document.querySelectorAll('.tjsp-painel, .tjsp-documentos')].every((e) => e.scrollWidth <= e.clientWidth));
        await page.goto('https://processos.test/app/vigilancia');
        await page.locator('.tjsp-painel').waitFor();
        await page.mouse.move(largura - 5, 5);
        assert.equal(await page.evaluate(() => document.documentElement.dataset.theme), tema);
        const detalhes = page.locator('.tjsp-escopo');
        assert.equal(await detalhes.count(), 2);
        await detalhes.evaluateAll((els) => els.forEach((e) => { e.open = true; }));
        assert.match(await detalhes.allTextContents().then((t) => t.join(' ')), /Foro de Ribeirão Preto/);
        assert.match(await detalhes.allTextContents().then((t) => t.join(' ')), /Somente este foro; demais foros e eproc não conferidos/);
        assert.ok((await page.locator('.tjsp-painel').innerText()).includes('Documento não indexado'));
        assert.ok((await page.locator('.tjsp-painel').innerText()).includes('Ainda não comprovada'));
        assert.ok((await page.locator('.tjsp-painel').innerText()).includes('Verificação indisponível'));
        assert.ok((await page.locator('main#app').innerText()).includes('Verificação parcial; não comprova ausência de ações.'));
        assert.ok(!(await page.locator('main#app').innerText()).includes('Aguardando a primeira verificação'));
        assert.deepEqual(await contraste(page), []);
        assert.equal(await semOverflow(), true);
        await page.evaluate(() => scrollTo(0, 0));
        await page.screenshot({path: `${out}/alcance-${largura}-${tema}.png`, fullPage: true});

        await page.goto('https://processos.test/app/processos/' + fixture.processo_id);
        await page.locator('.tjsp-documentos').waitFor();
        await page.evaluate(() => document.fonts.ready);
        const a = page.locator(`[data-tjsp-vinculo="${fixture.vinculos[0]}"]`), b = page.locator(`[data-tjsp-vinculo="${fixture.vinculos[1]}"]`);
        assert.ok((await a.innerText()).includes('529.982.247-25'));
        assert.ok((await b.innerText()).includes('11.222.333/0001-81'));
        const confirmar = a.locator('[data-tjsp-decisao="sim"]');
        await confirmar.hover();
        await confirmar.focus();
        assert.deepEqual(await contraste(page), []);
        assert.equal(await confirmar.evaluate((e) => getComputedStyle(e).outlineStyle), 'solid');
        assert.equal(await semOverflow(), true);
        await page.evaluate(() => scrollTo(0, 0));
        await page.screenshot({path: `${out}/documentos-${largura}-${tema}.png`, fullPage: true});
        // Dois cliques síncronos produzem só uma requisição; o segundo documento continua pendente.
        await confirmar.evaluate((e) => { e.click(); e.click(); });
        assert.equal(await confirmar.isDisabled(), true);
        await a.locator('[data-tjsp-identidade]').filter({hasText: 'Identidade confirmada'}).waitFor();
        assert.equal(escritas.length, 1);
        assert.deepEqual(escritas[0], {resposta: 'sim', vinculo_documento_id: fixture.vinculos[0]});
        assert.equal(await b.locator('[data-tjsp-identidade]').innerText(), 'Identidade pendente');
        // Resposta de outro vínculo não pode alterar a identidade.
        modo = 'outro';
        await b.locator('[data-tjsp-decisao="nao"]').click();
        await b.locator('[data-tjsp-feedback]').filter({hasText: 'Não foi possível registrar'}).waitFor();
        assert.equal(await b.locator('[data-tjsp-identidade]').innerText(), 'Identidade pendente');
        modo = 'rede';
        await b.locator('[data-tjsp-decisao="nao"]').click();
        await page.waitForFunction(() => ![...document.querySelectorAll('.tjsp-documentos button')].some((e) => e.disabled));
        assert.equal(await b.locator('[data-tjsp-identidade]').innerText(), 'Identidade pendente');
        modo = 'ok';
        await b.locator('[data-tjsp-decisao="nao"]').click();
        await b.locator('[data-tjsp-identidade]').filter({hasText: 'Vínculo descartado'}).waitFor();
        assert.equal(await a.locator('[data-tjsp-identidade]').innerText(), 'Identidade confirmada');
        const alternar = page.locator('[data-theme-toggle]:visible').first();
        await alternar.click();
        assert.equal(await page.evaluate(() => document.documentElement.dataset.theme), tema === 'light' ? 'dark' : 'light');
        await page.waitForTimeout(350);
        assert.deepEqual(await contraste(page), []);
        await alternar.click();
        // O interceptor global assume a sessão expirada: vai ao login, sem sucesso aparente.
        modo = 'sessao';
        const antesDaExpiracao = escritas.length;
        await b.locator('[data-tjsp-decisao="sim"]').click();
        await page.waitForURL('**/login?**');
        assert.equal(escritas.length, antesDaExpiracao + 1);
        assert.deepEqual(erros, []);
        relatorio.push({largura, tema, resultado: 'aprovado', escopo: 'duas telas reais; datas/recortes; documento não indexado; identidade por vínculo; duplo clique; 419, rede e resposta divergente; hover/foco/disabled; contraste AA; tema; sem overflow dos componentes'});
        await page.close();
    }
    writeFileSync(`${out}/validacao.json`, JSON.stringify(relatorio, null, 2));
    console.log(JSON.stringify(relatorio, null, 2));
} finally { await browser.close(); }
