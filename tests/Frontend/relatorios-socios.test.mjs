import { chromium } from '../../video-demo/node_modules/playwright/index.mjs';
import { readFileSync, mkdirSync, writeFileSync } from 'node:fs';
import { execFileSync } from 'node:child_process';
import assert from 'node:assert/strict';

const fixtures = JSON.parse(execFileSync('docker', ['exec', '-i', '-e', 'RELATORIOS_TESTAR_SOCIOS=1', 'oficialdata-app-test-1', 'php', '/dev/stdin'], {
    input: readFileSync(new URL('./fixtures/consultas-relatorios.php', import.meta.url)), maxBuffer: 8 * 1024 * 1024,
}));
const publicRoot = new URL('../../public/', import.meta.url);
const evidence = new URL('../../storage/app/evidencias-frontend/relatorios-socios-20261011/', import.meta.url);
mkdirSync(evidence, { recursive: true });
const pdf = execFileSync('docker', ['exec', '-i', 'oficialdata-app-test-1', 'php', '/dev/stdin'], {
    input: readFileSync(new URL('./fixtures/relatorios-socios-pdf.php', import.meta.url)), maxBuffer: 4 * 1024 * 1024,
});
assert.equal(pdf.subarray(0, 4).toString(), '%PDF');
writeFileSync(new URL('anexo-sintetico.pdf', evidence), pdf);
const browser = await chromium.launch({ headless: true, args: ['--no-sandbox'] });
async function conferirContraste(modal) {
    const contrastes = await modal.evaluate(el => {
        const lum = rgb => rgb.slice(0, 3).map(v => { v /= 255; return v <= .04045 ? v / 12.92 : ((v + .055) / 1.055) ** 2.4; }).reduce((s, v, i) => s + v * [.2126, .7152, .0722][i], 0);
        return [...el.querySelectorAll('h2, h3, p, button, label, legend, small, select, textarea')].filter(no => no.getClientRects().length).map(no => {
            const cor = getComputedStyle(no).color.match(/[\d.]+/g).map(Number);
            let fundo, pai = no;
            do { fundo = getComputedStyle(pai).backgroundColor.match(/[\d.]+/g).map(Number); pai = pai.parentElement; } while (fundo[3] === 0 && pai);
            const a = lum(cor), b = lum(fundo);
            return { id: no.id, tag: no.tagName, text: no.textContent.slice(0, 70), contraste: (Math.max(a, b) + .05) / (Math.min(a, b) + .05) };
        });
    });
    assert.equal(contrastes.every(c => c.contraste >= 4.5), true, `Contraste insuficiente: ${JSON.stringify(contrastes.filter(c => c.contraste < 4.5))}`);
}
try {
    for (const width of [1440, 390, 320]) for (const theme of ['light', 'dark']) {
        const page = await browser.newPage({ viewport: { width, height: 900 } });
        const errors = [], requests = [];
        let quantidade = 2, contratado = false, slowQuote = false;
        page.on('pageerror', error => errors.push(error.message));
        await page.route('**/*', async route => {
            const req = route.request(), url = new URL(req.url()), path = url.pathname;
            if (url.hostname !== 'oficialdata.com.br') return route.fulfill({ body: '', contentType: req.resourceType() === 'script' ? 'application/javascript' : 'text/plain' });
            if (/^\/(build|css|js|images)\//.test(path)) {
                try { return await route.fulfill({ path: new URL(path.slice(1), publicRoot).pathname }); }
                catch { return route.fulfill({ status: 404, body: '' }); }
            }
            if (path === '/api/csrf-token') return route.fulfill({ json: { csrf_token: 'test' } });
            if (path.includes('/socios')) {
                requests.push({ method: req.method(), path, data: req.postDataJSON() });
                if (req.method() === 'GET') return route.fulfill({ json: { success: true, socios: [
                    { chave: 's'.repeat(64), nome: 'Maria Teste Silva', mascara: '***982247**', cpf_publicado: null },
                    { chave: 'p'.repeat(64), nome: 'João Sócio', cpf_publicado: '11144477735' },
                ], busca: { disponivel: true, preco: 1 }, anexos: contratado ? [{ ...fixtures.empresaBens, id: 99002, nome: 'Maria Teste Silva', rotulo: 'Na fila', download_url: null }] : [] } });
                if (path.endsWith('/buscar')) return route.fulfill({ json: { success: true, token_selecao: 't'.repeat(64), candidatos: [
                    { documento: '52998224725', documento_formatado: '529.982.247-25', nome: 'Maria Teste Silva', nascimento: '1980-01-02' },
                    ...quantidade === 2 ? [{ documento: '11144477735', documento_formatado: '111.444.777-35', nome: 'Maria Teste Silva', nascimento: '1970-01-01' }] : [],
                ] } });
                if (path.endsWith('/orcamento')) {
                    if (slowQuote) await new Promise(resolve => setTimeout(resolve, 250));
                    return route.fulfill({ json: { success: true, preco: { total: 49 }, preco_label: 'R$ 49,00' } });
                }
                contratado = true;
                return route.fulfill({ json: { success: true, pedido: { ...fixtures.empresaBens, id: 99002, nome: 'Maria Teste Silva', rotulo: 'Na fila', download_url: null } } });
            }
            if (path === '/app/relatorios') return route.fulfill({ contentType: 'text/html', body: req.headers()['x-requested-with'] ? fixtures.relatorios : fixtures.relatoriosLayout });
            if (path === '/app/dashboard') return route.fulfill({ contentType: 'text/html', body: '<h1>Dashboard</h1>' });
            return route.fulfill({ json: { success: true, data: [], total: 0 } });
        });
        await page.goto('https://oficialdata.com.br/app/relatorios');
        await page.waitForFunction(() => typeof window.navigateTo === 'function');
        await page.evaluate(value => document.documentElement.dataset.theme = value, theme);
        const trigger = page.locator('[data-rel-socios]'), modal = page.locator('#rel-socios-modal');
        await trigger.click();
        await page.waitForSelector('#rel-socios-busca:not([hidden])');
        const select = page.locator('#rel-socios-escolha'), purpose = page.locator('#rel-socios-finalidade');
        await select.selectOption('s'.repeat(64));
        await purpose.fill('Apuração patrimonial para execução judicial');
        await page.waitForFunction(() => !document.getElementById('rel-socios-identificar').disabled);
        assert.equal(requests.filter(r => r.method === 'POST').length, 0, 'Não pode consultar ao digitar');
        await conferirContraste(modal);
        await page.screenshot({ path: new URL(`busca-${width}-${theme}.png`, evidence).pathname });
        await page.locator('#rel-socios-identificar').click();
        await page.waitForSelector('input[name="socio-cpf"]');
        assert.equal(await page.locator('input[name="socio-cpf"]:checked').count(), 0);
        assert.equal(await page.locator('#rel-socios-orcar').isDisabled(), true);
        await page.locator('input[name="socio-cpf"]').first().check();
        assert.equal(await page.locator('#rel-socios-orcar').isDisabled(), true);
        await page.locator('#rel-socios-confirmacao').check();
        await page.locator('#rel-socios-orcar').click();
        await page.waitForSelector('#rel-socios-orcamento:not([hidden])');
        await page.waitForFunction(() => !document.getElementById('rel-socios-gerar').disabled);
        assert.equal(await page.locator('#rel-socios-preco-anexo').textContent(), 'Anexo patrimonial do sócio: R$ 49,00');
        await conferirContraste(modal);
        await page.screenshot({ path: new URL(`identidade-${width}-${theme}.png`, evidence).pathname });
        // Outra identidade cancela a aceitação e o orçamento anterior.
        await page.locator('input[name="socio-cpf"]').last().check();
        assert.equal(await page.locator('#rel-socios-confirmacao').isChecked(), false);
        assert.equal(await page.locator('#rel-socios-orcamento').isVisible(), false);
        await page.locator('input[name="socio-cpf"]').first().check();
        await page.locator('#rel-socios-confirmacao').check();
        await page.locator('#rel-socios-orcar').click();
        await page.waitForSelector('#rel-socios-orcamento:not([hidden])');
        await page.locator('#rel-socios-gerar').dblclick();
        await page.waitForFunction(() => document.getElementById('rel-socios-mensagem').textContent.startsWith('Anexo solicitado'));
        assert.equal(requests.filter(r => r.method === 'POST' && r.path.endsWith('/socios')).length, 1);
        assert.equal(requests.find(r => r.path.endsWith('/socios') && r.method === 'POST').data.preco_confirmado, 49);
        await page.screenshot({ path: new URL(`contratado-${width}-${theme}.png`, evidence).pathname });
        await page.keyboard.press('Escape');
        assert.equal(await trigger.evaluate(el => el === document.activeElement), true);
        assert.equal(await page.evaluate(() => document.body.style.overflow), '');
        // Um único candidato também exige escolha, e a mesma busca conserva idempotência.
        quantidade = 1;
        await trigger.click(); await page.waitForSelector('#rel-socios-busca:not([hidden])');
        assert.equal(await page.locator('#rel-socios-anexos a').textContent(), 'Ver pedido');
        await select.selectOption('s'.repeat(64)); await purpose.fill('Apuração patrimonial para execução judicial');
        await page.locator('#rel-socios-identificar').click(); await page.waitForSelector('input[name="socio-cpf"]');
        assert.equal(await page.locator('input[name="socio-cpf"]:checked').count(), 0);
        const buscas = requests.filter(r => r.path.endsWith('/buscar'));
        assert.equal(buscas[0].data.idempotencia, buscas[1].data.idempotencia);
        await page.waitForFunction(() => !document.getElementById('rel-socios-identificar').disabled);
        await modal.evaluate(async el => { getComputedStyle(el.querySelector('#rel-socios-identificar')).backgroundColor; await Promise.all(el.getAnimations({ subtree: true }).map(a => a.finished)); });
        assert.equal(await modal.evaluate(el => el.scrollWidth <= el.clientWidth), true);
        await conferirContraste(modal);
        assert.equal(await modal.evaluate(el => { const r = el.getBoundingClientRect(); return r.left >= 0 && r.right <= innerWidth && r.top >= 0 && r.bottom <= innerHeight; }), true);
        // Foco fica dentro do diálogo e tema muda também enquanto está aberto.
        await page.locator('[data-socios-fechar]').focus(); await page.keyboard.press('Shift+Tab');
        assert.equal(await modal.evaluate(el => el.contains(document.activeElement)), true);
        for (let i = 0; i < 12; i++) { await page.keyboard.press('Tab'); assert.equal(await modal.evaluate(el => el.contains(document.activeElement)), true); }
        const background = await modal.evaluate(el => getComputedStyle(el).backgroundColor);
        await page.evaluate(value => document.documentElement.dataset.theme = value, theme === 'light' ? 'dark' : 'light');
        assert.notEqual(await modal.evaluate(el => getComputedStyle(el).backgroundColor), background);
        await page.evaluate(value => document.documentElement.dataset.theme = value, theme);
        // CPF publicado troca o preço e invalida a seleção anterior.
        await select.selectOption('p'.repeat(64));
        assert.match(await page.locator('#rel-socios-preco-busca').textContent(), /sem custo/);
        assert.equal(await page.locator('#rel-socios-selecao').isVisible(), false);
        // Sair/voltar pelo SPA restaura scroll e o botão continua funcionando.
        await page.evaluate(() => window.navigateTo('/app/dashboard'));
        await page.waitForSelector('#app > h1');
        assert.equal(await page.evaluate(() => document.body.style.overflow), '');
        await page.goBack(); await page.waitForSelector('[data-rel-socios]');
        await page.locator('[data-rel-socios]').click(); await page.waitForSelector('#rel-socios-busca:not([hidden])');
        await page.keyboard.press('Escape');
        assert.deepEqual(errors, []);
        await page.close();
        console.log(`OK: sócios, identidade, custos, anexo, tema e SPA — ${width}px/${theme}`);
    }
} finally { await browser.close(); }
