import { chromium } from '../../video/node_modules/playwright/index.mjs';
import { readFileSync, mkdirSync, existsSync } from 'node:fs';
import assert from 'node:assert/strict';
import { execFileSync } from 'node:child_process';

// Sem saldo, "Conferir valor" mostra o preço e quanto falta (Luan, 08/12/2026: "não exibe o valor").
// Mesmo fixture do consulta-especifica.test.mjs; todo transporte é interceptado, nada cobra.
const database = process.env.CONSULTA_ESPECIFICA_DB || 'oficialdata_test';
assert.match(database, /^oficialdata_test(?:_[a-z0-9_]+)?$/, 'Exige banco de teste');
const fixture = JSON.parse(execFileSync('docker', ['exec', '-i', '-e', `DB_DATABASE=${database}`, '-e', 'CACHE_STORE=array', 'oficialdata-app-test-1', 'php'], {
    input: readFileSync(new URL('./fixtures/consulta-categorias.php', import.meta.url), 'utf8')
        .replaceAll("'oficialdata_test'", `'${database}'`)
        .replace("'entradasBloqueadas' => ['telefone', 'placa']", "'entradasBloqueadas' => []"),
    maxBuffer: 20 * 1024 * 1024,
}));
const evidence = process.env.CONSULTA_ESPECIFICA_EVIDENCIAS || '/tmp/consulta-especifica-sem-saldo';
mkdirSync(evidence, { recursive: true });
const root = new URL('../../public/', import.meta.url);
const executablePath = '/root/.cache/ms-playwright/chromium-1243/chrome-linux64/chrome';
const browser = await chromium.launch({ headless: true, ...(existsSync(executablePath) ? { executablePath } : {}), args: ['--no-sandbox'] });
const cenarios = [
    { nome: 'dono', resposta: { pode_recarregar: true, saldo_disponivel_reais: 0 } },
    { nome: 'saldo-parcial', resposta: { pode_recarregar: true, saldo_disponivel_reais: 60 } },
    { nome: 'membro', resposta: { pode_recarregar: false, saldo_disponivel_reais: 0 } },
];
try {
    for (const width of [1440, 390]) for (const theme of ['light', 'dark']) for (const cenario of cenarios) {
        const page = await browser.newPage({ viewport: { width, height: 960 } });
        const errors = [], executions = [];
        let semSaldo = true;
        page.on('pageerror', error => errors.push(error.message));
        await page.addInitScript(value => localStorage.setItem('oficialdata-theme', value), theme);
        await page.route('**/*', async route => {
            const req = route.request(), path = new URL(req.url()).pathname;
            if (/^\/(build|css|js|images|binary_files)\//.test(path)) {
                try { return route.fulfill({ body: readFileSync(new URL(path.slice(1), root)), contentType: path.endsWith('.js') ? 'application/javascript' : path.endsWith('.css') ? 'text/css' : path.endsWith('.woff2') ? 'font/woff2' : path.endsWith('.svg') ? 'image/svg+xml' : 'image/png' }); }
                catch { return route.fulfill({ status: 404, body: '' }); }
            }
            if (path === '/consultas') return route.fulfill({ contentType: 'text/html', body: req.headers()['x-requested-with'] ? fixture.alvos : fixture.layout });
            if (path.endsWith('/alvos/cotar')) {
                if (semSaldo) return route.fulfill({ json: { success: true, custo_total_reais: 116.9, saldo_suficiente: false, preco_estimado: false, pix_primeira_consulta_reais: null, recarga_minima_reais: 100, ...cenario.resposta } });
                return route.fulfill({ json: { success: true, cotacao_token: 'a'.repeat(48), custo_total_reais: 116.9, saldo_suficiente: true, saldo_disponivel_reais: 200, preco_estimado: false } });
            }
            if (path.endsWith('/alvos/executar')) { executions.push(1); return route.fulfill({ status: 422, json: { success: false } }); }
            if (path === '/app/conta/resumo-plano') return route.fulfill({ contentType: 'text/html', body: fixture.resumoPlano });
            if (path === '/api/csrf-token') return route.fulfill({ json: { csrf_token: 'test' } });
            if (['script', 'stylesheet'].includes(req.resourceType())) return route.fulfill({ body: '', contentType: req.resourceType() === 'script' ? 'application/javascript' : 'text/css' });
            return route.fulfill({ json: { success: true, data: [], grupos: [], encontrados: [], pagination: { total: 0 }, atalhos: [] } });
        });
        await page.goto('http://localhost/consultas');
        await page.locator('[data-entrada=telefone]').waitFor({ state: 'attached' });
        await page.locator('[data-entrada=telefone]').evaluate(el => el.click());
        await page.locator('#ca-especifica[open]').waitFor();
        await page.locator('#ce-valor').fill('11987654321');
        await page.locator('#ce-finalidade').fill('Verificação de contrato solicitada');
        await page.locator('#ce-acao').click();
        const falta = cenario.nome === 'saldo-parcial' ? '56,90' : '116,90';
        const revisao = page.locator('#ce-revisao');
        await revisao.waitFor();
        const texto = await revisao.innerText();
        assert.match(texto, /R\$\s116,90/, 'Sem saldo o preço precisa aparecer');
        assert.match(texto, new RegExp(`Faltam R\\$\\s${falta}`));
        assert.equal(executions.length, 0);
        await page.screenshot({ path: `${evidence}/${width}-${theme}-${cenario.nome}.png` });
        assert.equal(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth), true);
        if (cenario.nome === 'membro') {
            assert.match(await page.locator('#ce-status').innerText(), /responsável pela conta/);
            assert.equal(await page.getByRole('button', { name: 'Adicionar saldo' }).count(), 0, 'Membro não recarrega');
        } else {
            await page.getByRole('button', { name: 'Adicionar saldo' }).waitFor();
            await page.evaluate(() => { window.__abertos = []; window.open = url => { window.__abertos.push(url); return null; }; });
            await page.locator('#ce-acao').click();
            assert.deepEqual(await page.evaluate(() => window.__abertos), ['/app/saldo']);
            await page.getByRole('button', { name: 'Conferir valor novamente' }).waitFor();
            assert.equal(await page.locator('#ca-especifica').evaluate(el => el.open), true, 'Recarga fechou o modal');
            semSaldo = false;
            await page.locator('#ce-acao').click();
            await page.getByRole('button', { name: 'Solicitar por R$' }).waitFor();
            assert.equal(executions.length, 0);
        }
        assert.deepEqual(errors, []);
        await page.close();
    }
    console.log('ok: consulta específica sem saldo');
} finally {
    await browser.close();
}
