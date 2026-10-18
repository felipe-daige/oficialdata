import { chromium } from '../../video-demo/node_modules/playwright/index.mjs';
import { readFileSync, mkdirSync } from 'node:fs';
import { execFileSync } from 'node:child_process';
import assert from 'node:assert/strict';

const fixtures = JSON.parse(execFileSync('docker', ['exec', '-i', '-e', 'RELATORIOS_TESTAR_LAYOUT=1', '-e', 'RELATORIOS_TESTAR_CARTORIOS=1', 'oficialdata-app-test-1', 'php', '/dev/stdin'], {
    input: readFileSync(new URL('./fixtures/consultas-relatorios.php', import.meta.url)), maxBuffer: 8 * 1024 * 1024,
}));
const publicRoot = new URL('../../public/', import.meta.url);
const evidence = new URL('../../storage/app/evidencias-frontend/relatorios-estrutura-20261012/', import.meta.url);
mkdirSync(evidence, { recursive: true });
const browser = await chromium.launch({ headless: true, args: ['--no-sandbox'] });
try {
    for (const width of process.env.RELATORIOS_TESTAR_LARGURA ? [Number(process.env.RELATORIOS_TESTAR_LARGURA)] : [1440, 390, 320]) for (const theme of ['light', 'dark']) for (const documento of process.env.RELATORIOS_TESTAR_DOCUMENTO ? [process.env.RELATORIOS_TESTAR_DOCUMENTO] : ['00000000000191', '52998224725', '11144477735']) {
        const semUf = documento === '11144477735';
        if (semUf && (width !== 390 || theme !== 'light')) continue;
        const tipo = documento.length === 14 ? 'PJ' : 'PF';
        const page = await browser.newPage({ viewport: { width, height: 900 } });
        const errors = [], orcamentos = [], contratos = [];
        page.on('pageerror', e => errors.push(e.message));
        await page.route('**/*', async route => {
            const req = route.request(), url = new URL(req.url()), path = url.pathname;
            if (url.hostname !== 'oficialdata.com.br') return route.fulfill({ body: '', contentType: req.resourceType() === 'script' ? 'application/javascript' : 'text/plain' });
            if (/^\/(build|css|js|images)\//.test(path)) {
                try { return await route.fulfill({ path: new URL(path.slice(1), publicRoot).pathname }); }
                catch { return route.fulfill({ status: 404, body: '' }); }
            }
            if (path === '/api/csrf-token') return route.fulfill({ json: { csrf_token: 'test' } });
            if (path === '/app/relatorios/alvos') return route.fulfill({ json: { success: true, data: [{ documento, documento_formatado: documento, nome: 'Alvo de demonstração', tipo_pessoa: tipo, origem: 'Cliente', uf: semUf ? null : 'DF' }] } });
            if (path === '/app/relatorios/orcamento') {
                const dados = req.postDataJSON(); orcamentos.push(dados);
                // Sede conhecida é sugerida quando ufs é omitida; lista vazia mantém a escolha sem cartório.
                const bens = dados.tipo === 'bens';
                const ufs = dados.ufs ?? (bens && semUf ? [] : ['DF']);
                const extras = Number(dados.empresas_extras || 0), base = 49 + extras * 9.9;
                const emolumentos = ufs.reduce((s, uf) => s + (uf === 'SP' ? 7.62 : 8), 0), taxas = 15 * ufs.length;
                return route.fulfill({ json: { success: true, tipo_pessoa: tipo, documento, ufs, identificacao: { nome: 'Alvo de demonstração', uf: semUf ? null : 'DF', municipio: semUf ? null : 'Brasília' },
                    preco: { total: bens ? base + emolumentos + taxas : 39, base_total: base, empresas: 5 + extras, empresas_extras: extras, emolumentos, taxas_pesquisa: taxas,
                        imoveis_total: emolumentos + taxas, ufs: ufs.length, precos_por_uf: { SP: 22.62, DF: 23 }, nacional_total: 45.62 },
                    preco_label: 'R$ ' + (bens ? base + emolumentos + taxas : 39).toFixed(2).replace('.', ',') } });
            }
            if (path === '/app/relatorios' && req.method() === 'POST') {
                contratos.push(req.postDataJSON());
                return route.fulfill({ json: { success: true, pedido: { ...fixtures.pedido, tipo: 'bens', ufs: [], tipo_rotulo: 'Busca de bens', pronto: false } } });
            }
            if (path === '/app/relatorios') return route.fulfill({ contentType: 'text/html', body: req.headers()['x-requested-with'] ? fixtures.relatorios : fixtures.relatoriosLayout });
            if (path === '/app/dashboard') return route.fulfill({ contentType: 'text/html', body: '<h1>Dashboard</h1>' });
            if (path === '/app/relatorios/99001') return route.fulfill({ json: { success: true, pedido: fixtures.pronto } });
            return route.fulfill({ json: { success: true, data: [], total: 0 } });
        });
        const escolher = async id => {
            await page.locator(id).click();
            await page.locator('#rel-documento').fill('');
            await page.locator('#rel-documento').fill(documento);
            await page.locator('[data-indice="0"]').click();
            await page.waitForFunction(() => !document.getElementById('rel-continuar').disabled);
            await page.locator('#rel-continuar').click();
        };
        await page.goto('https://oficialdata.com.br/app/relatorios');
        await page.waitForFunction(() => typeof window.navigateTo === 'function');
        await page.evaluate(value => document.documentElement.dataset.theme = value, theme);
        await escolher('#rel-novo-bens');
        if (semUf) assert.equal(orcamentos[0].ufs, undefined);
        else assert.deepEqual(orcamentos[0].ufs, ['DF']);
        assert.equal(await page.locator('#rel-incluir-cartorios').isChecked(), true);
        if (!semUf) assert.match(await page.locator('#rel-alvo-selecionado').textContent(), /Sede: Brasília\/DF/);
        assert.equal(await page.locator('#rel-opcoes-pesquisa').getAttribute('open'), null);
        assert.equal(await page.locator('#rel-zero-bens').count(), 0);
        assert.equal(await page.locator('#rel-empresas-extras').isVisible(), false);
        assert.match(await page.locator('#rel-empresas-quantidade').textContent(), /Até 5 empresas/);
        assert.equal(await page.locator('#rel-condicoes').getAttribute('open'), null);
        assert.equal(await page.locator('#rel-nacional-preco').isVisible(), false);
        assert.equal(await page.locator('#rel-acervo-bens').isVisible(), false);
        assert.equal(await page.locator('#rel-cobertura-prometida').isVisible(), false);
        await page.locator('#rel-pagar').click();
        assert.equal(await page.locator('#rel-finalidade').getAttribute('aria-invalid'), 'true');
        assert.equal(await page.locator('#rel-finalidade').evaluate(el => document.activeElement === el), true);
        assert.match(await page.locator('#rel-finalidade-erro').textContent(), /pelo menos 10 caracteres/);
        assert.equal(contratos.length, 0);
        assert.equal(await page.locator('#rel-finalidade').evaluate(el => getComputedStyle(el).borderTopColor), await page.locator('#rel-finalidade-erro').evaluate(el => getComputedStyle(el).color));
        await page.locator('#rel-finalidade').locator('..').screenshot({ path: new URL(`erro-finalidade-${tipo}-${width}-${theme}.png`, evidence).pathname });
        await page.locator('#rel-finalidade').fill('Apuração patrimonial para execução judicial');
        assert.equal(await page.locator('#rel-finalidade').getAttribute('aria-invalid'), null);
        await page.locator('#rel-etapa2').screenshot({ path: new URL(`estrutura-${tipo}-${width}-${theme}.png`, evidence).pathname });
        assert.equal(await page.locator('#rel-empresas-extras').inputValue(), '0');
        assert.equal(await page.locator('#rel-ufs input[value="DF"]').isChecked(), !semUf);
        assert.match(await page.locator('#rel-preco-emolumentos').textContent(), semUf ? /0,00/ : /8,00/);
        assert.match(await page.locator('#rel-preco-taxas').textContent(), semUf ? /0,00/ : /15,00/);
        if (semUf) {
            await page.locator('#rel-finalidade').fill('Apuração patrimonial para execução judicial');
            await page.locator('#rel-pagar').click();
            assert.match(await page.locator('#rel-ufs-erro').textContent(), /Selecione ao menos um estado/);
            assert.equal(await page.locator('#rel-ufs').getAttribute('aria-invalid'), 'true');
            assert.equal(await page.locator('#rel-ufs').evaluate(el => document.activeElement === el), true);
            assert.equal(contratos.length, 0);
        }
        await page.locator('#rel-opcoes-bens').screenshot({ path: new URL(`padrao-${tipo}-${width}-${theme}.png`, evidence).pathname });
        await page.locator('#rel-opcoes-pesquisa summary').focus(); await page.keyboard.press('Enter');
        await page.locator('#rel-incluir-cartorios').focus(); await page.keyboard.press('Space');
        await page.waitForFunction(() => document.getElementById('rel-cartorios-status').textContent.startsWith('Sem cartórios'));
        assert.deepEqual(orcamentos.at(-1).ufs, []);
        assert.equal(await page.locator('#rel-ufs input:checked').count(), 0);
        assert.match(await page.locator('#rel-preco-emolumentos').textContent(), /0,00/);
        assert.match(await page.locator('#rel-preco-taxas').textContent(), /0,00/);
        await page.locator('#rel-opcoes-bens').screenshot({ path: new URL(`opcoes-${tipo}-${width}-${theme}.png`, evidence).pathname });
        await page.locator('#rel-incluir-cartorios').check();
        if (semUf) await page.waitForFunction(() => document.getElementById('rel-cartorios-status').textContent.startsWith('Escolha os estados') && !document.getElementById('rel-pagar').disabled);
        else {
            await page.waitForFunction(() => document.getElementById('rel-cartorios-status').textContent.startsWith('Cartórios: 1 estado'));
            assert.deepEqual(orcamentos.at(-1).ufs, ['DF']);
        }
        await page.locator('#rel-incluir-cartorios').uncheck();
        await page.waitForFunction(() => document.getElementById('rel-cartorios-status').textContent.startsWith('Sem cartórios'));
        const sp = page.locator(width > 600 ? '[data-mapa-uf="SP"]' : '#rel-ufs input[value="SP"]');
        await sp.focus(); await page.keyboard.press('Space');
        await page.waitForFunction(() => document.getElementById('rel-cartorios-status').textContent.startsWith('Cartórios: 1 estado'));
        assert.deepEqual(orcamentos.at(-1).ufs, ['SP']);
        assert.match(await page.locator('#rel-preco-emolumentos').textContent(), /7,62/);
        assert.match(await page.locator('#rel-preco-taxas').textContent(), /15,00/);
        assert.match(await page.locator('#rel-preco').textContent(), /71,62/);
        await sp.focus(); await page.keyboard.press('Space');
        await page.waitForFunction(() => !document.getElementById('rel-pagar').disabled && document.querySelectorAll('#rel-ufs input:checked').length === 0);
        await page.locator('#rel-pagar').click();
        assert.equal(await page.locator('#rel-ufs').getAttribute('aria-invalid'), 'true');
        assert.equal(await page.locator('#rel-ufs').evaluate(el => document.activeElement === el), true);
        assert.match(await page.locator('#rel-ufs-erro').textContent(), /Selecione ao menos um estado/);
        assert.equal(contratos.length, 0);
        await page.locator('#rel-ufs').screenshot({ path: new URL(`erro-estados-${tipo}-${width}-${theme}.png`, evidence).pathname });
        await sp.focus(); await page.keyboard.press('Space');
        await page.waitForFunction(() => !document.getElementById('rel-pagar').disabled);
        assert.equal(await page.locator('#rel-ufs').getAttribute('aria-invalid'), null);
        await page.locator('#rel-etapa2 .rel-preco').screenshot({ path: new URL(`com-${tipo}-${width}-${theme}.png`, evidence).pathname });
        await page.locator('#rel-todas-bens').click();
        await page.waitForFunction(() => document.querySelectorAll('#rel-ufs input:checked').length === 2 && !document.getElementById('rel-pagar').disabled);
        assert.equal(await page.locator('#rel-incluir-cartorios').isChecked(), true);
        await page.locator('#rel-limpar-bens').focus(); await page.keyboard.press('Enter');
        await page.waitForFunction(() => document.getElementById('rel-cartorios-status').textContent.startsWith('Sem cartórios'));
        assert.deepEqual(orcamentos.at(-1).ufs, []);
        assert.equal(await page.locator('#rel-ufs input:checked').count(), 0);
        assert.equal(await page.locator('#rel-incluir-cartorios').isChecked(), false);
        assert.match(await page.locator('#rel-preco-emolumentos').textContent(), /0,00/);
        assert.match(await page.locator('#rel-preco-taxas').textContent(), /0,00/);
        assert.match(await page.locator('#rel-preco').textContent(), /49,00/);
        await page.locator('#rel-opcoes-bens').screenshot({ path: new URL(`limpar-${tipo}-${width}-${theme}.png`, evidence).pathname });
        await page.locator('#rel-ampliar-empresas summary').focus(); await page.keyboard.press('Enter');
        await page.locator('#rel-empresas-extras').selectOption('5');
        await page.waitForFunction(() => document.getElementById('rel-preco-det').textContent.startsWith('Até 10 empresas') && !document.getElementById('rel-pagar').disabled);
        assert.equal(orcamentos.at(-1).empresas_extras, 5);
        assert.match(await page.locator('#rel-preco-base-bens').textContent(), /98,50/);
        assert.match(await page.locator('#rel-preco').textContent(), /98,50/);
        assert.equal(await page.locator('#rel-empresas-extras option:checked').textContent(), 'Até 10 empresas');
        await page.locator('#rel-ampliar-empresas summary').hover();
        await page.locator('.rel-empresas-bens').screenshot({ path: new URL(`empresas-aberto-${tipo}-${width}-${theme}.png`, evidence).pathname });
        // F5 e Voltar preservam a ampliação escolhida, sem repetir orçamento ou chamadas pagas.
        const antes = orcamentos.length;
        await page.reload();
        await page.waitForSelector('#rel-etapa2:not([hidden])');
        await page.evaluate(value => document.documentElement.dataset.theme = value, theme);
        assert.equal(await page.locator('#rel-empresas-extras').inputValue(), '5');
        assert.equal(await page.locator('#rel-empresas-extras').isVisible(), true);
        assert.match(await page.locator('#rel-preco').textContent(), /98,50/);
        assert.equal(orcamentos.length, antes);
        await page.locator('#rel-ampliar-empresas summary').click();
        assert.equal(await page.locator('#rel-empresas-extras').isVisible(), false);
        assert.match(await page.locator('#rel-ampliar-empresas summary').textContent(), /até 10 empresas/);
        await page.locator('.rel-empresas-bens').screenshot({ path: new URL(`empresas-fechado-${tipo}-${width}-${theme}.png`, evidence).pathname });
        const fundo = await page.locator('#rel-preco-bens').evaluate(el => getComputedStyle(el).color);
        await page.evaluate(value => document.documentElement.dataset.theme = value, theme === 'light' ? 'dark' : 'light');
        assert.notEqual(await page.locator('#rel-preco-bens').evaluate(el => getComputedStyle(el).color), fundo);
        await page.evaluate(value => document.documentElement.dataset.theme = value, theme);
        assert.equal(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth), true);
        const contrastes = await page.locator('#rel-etapa2').evaluate(el => {
            const lum = rgb => rgb.slice(0, 3).map(v => { v /= 255; return v <= .04045 ? v / 12.92 : ((v + .055) / 1.055) ** 2.4; }).reduce((s, v, i) => s + v * [.2126, .7152, .0722][i], 0);
            return [...el.querySelectorAll('#rel-preco-bens dt, #rel-preco-bens dd, #rel-opcoes-pesquisa summary, #rel-opcoes-pesquisa label, .rel-empresas-bens h4, .rel-escopo-no strong, .rel-escopo-no span, .rel-escopo-no small, #rel-ampliar-empresas summary, #rel-condicoes summary')].map(no => {
                const cor = getComputedStyle(no).color.match(/[\d.]+/g).map(Number); let fundo, pai = no;
                do { fundo = getComputedStyle(pai).backgroundColor.match(/[\d.]+/g).map(Number); pai = pai.parentElement; } while (fundo[3] === 0 && pai);
                const a = lum(cor), b = lum(fundo); return (Math.max(a, b) + .05) / (Math.min(a, b) + .05);
            });
        });
        assert.equal(contrastes.every(c => c >= 4.5), true);
        await page.locator('#rel-condicoes summary').focus(); await page.keyboard.press('Enter');
        assert.equal(await page.locator('#rel-nacional-preco').isVisible(), true);
        assert.equal(await page.locator('#rel-acervo-bens').isVisible(), true);
        assert.equal(await page.locator('#rel-cobertura-prometida').isVisible(), true);
        await page.locator('#rel-condicoes summary').click();
        await page.locator('#rel-finalidade').fill('Apuração patrimonial para execução judicial');
        await page.locator('#rel-pagar').click();
        await page.waitForSelector('#rel-andamento:not([hidden])');
        assert.equal(contratos.length, 1); assert.deepEqual(contratos[0].ufs, []); assert.equal(contratos[0].empresas_extras, 5);
        // Revisita SPA retoma o pedido; somente Gerar outro abre uma nova configuração.
        await page.evaluate(() => window.navigateTo('/app/dashboard')); await page.waitForSelector('#app > h1');
        await page.goBack(); await page.waitForSelector('#rel-andamento:not([hidden])');
        await page.locator('#rel-gerar-outro').click();
        await escolher('#rel-novo-bens');
        if (semUf) assert.equal(orcamentos.at(-1).ufs, undefined);
        else assert.deepEqual(orcamentos.at(-1).ufs, ['DF']);
        assert.equal(await page.locator('#rel-incluir-cartorios').isChecked(), true);
        assert.equal(await page.locator('#rel-empresas-extras').inputValue(), '0');
        assert.equal(await page.locator('#rel-empresas-extras').isVisible(), false);
        await page.locator('[data-rel-passo="1"]').click();
        await escolher('#rel-novo');
        assert.equal(await page.locator('#rel-ufs input[value="DF"]').isChecked(), true);
        assert.equal(await page.locator('#rel-preco-bens').isVisible(), false);
        assert.deepEqual(errors, []);
        await page.close(); console.log(`OK: cartório opcional ${tipo}${semUf ? " sem UF conhecida" : ""} — ${width}px/${theme}`);
    }
} finally { await browser.close(); }
