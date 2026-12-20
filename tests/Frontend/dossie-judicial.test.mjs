import { chromium } from '../../video/node_modules/playwright/index.mjs';
import { readFileSync, mkdirSync, writeFileSync } from 'node:fs';
import assert from 'node:assert/strict';

const fixture = JSON.parse(readFileSync('/tmp/relatorio-judicial-visual.json'));
const out = '/var/www/html/oficialdata/assets-privados/dossie-judicial-20261105';
mkdirSync(out, { recursive: true });
const browser = await chromium.launch({ args: ['--no-sandbox'] });
const resultados = [];
try {
    for (const width of [1440, 390]) for (const theme of ['light', 'dark']) {
        const page = await browser.newPage({ viewport: { width, height: 1000 } });
        const erros = [], compras = [], orcamentos = [];
        let cliente = false, ultimo, pedido = null, atrasar = false;
        const catalogo = JSON.parse(fixture.judicial.match(/id="judicial-catalogo">([\s\S]*?)<\/script>/)[1]);
        page.on('pageerror', e => erros.push(e.message));
        await page.addInitScript(t => localStorage.setItem('oficialdata-theme', t), theme);
        await page.route('**/*', async route => {
            const req = route.request(), path = new URL(req.url()).pathname;
            if (/^\/(css|js|images|build|binary_files)\//.test(path)) {
                const mime = path.endsWith('.js') ? 'application/javascript' : path.endsWith('.css') ? 'text/css' : path.endsWith('.woff2') ? 'font/woff2' : path.endsWith('.svg') ? 'image/svg+xml' : 'image/png';
                try { return route.fulfill({ body: readFileSync('/var/www/html/oficialdata/public' + path), contentType: mime }); }
                catch { return route.fulfill({ status: 404, body: '' }); }
            }
            if (path === '/api/csrf-token') return route.fulfill({ json: { csrf_token: 'fixture' } });
            if (path.endsWith('/conta/resumo-plano')) return route.fulfill({ body: 'Plano Gratuito · revisão local', contentType: 'text/html' });
            if (path.endsWith('/judicial/orcamento')) {
                const corpo = req.postDataJSON(); orcamentos.push(corpo);
                const pf = corpo.documento.length === 11;
                const fontes = catalogo.fontes[pf ? 'PF' : 'PJ'].filter(f => (corpo.classe === 'aprofundado' || f.tipo === (corpo.classe === 'certidoes' ? 'certidoes' : 'processos')) && corpo.esferas.includes(f.esfera) && (!f.ufs.length || f.ufs.some(uf => corpo.ufs.includes(uf)))).map(f => ({ ...f, preco: 3.9 }));
                ultimo = { classe: corpo.classe, nome: catalogo.classes[corpo.classe].nome, fontes, excluidas: [], ufs: corpo.ufs, esferas: corpo.esferas,
                    preco: { servico: catalogo.classes[corpo.classe].servico, fontes: fontes.length * 3.9, total: catalogo.classes[corpo.classe].servico + fontes.length * 3.9 },
                    regra: 'Serviço + fontes. Transporte simulado para revisão visual.', orcamento_id: '00000000-0000-4000-8000-000000000001' };
                if (atrasar) await new Promise(r => setTimeout(r, 300));
                return route.fulfill({ json: { success: true, orcamento: ultimo } });
            }
            if (path === '/app/relatorios/judicial' && req.method() === 'POST') {
                compras.push(req.postDataJSON());
                pedido = { id: 777, tipo_rotulo: 'Judicial · Dossiê aprofundado', rotulo: 'Pronto', preco_label: 'R$ 99,90', judicial: ultimo,
                    lotes: [{ id: 900, url: '/app/consulta/lote/900' }], aberto: false, cobertura_parcial: true, download_url: '/app/relatorios/777/baixar' };
                return route.fulfill({ json: { success: true, pedido } });
            }
            if (path === '/app/relatorios/judicial/pedidos/777') return route.fulfill({ json: { success: true, pedido } });
            if (path === '/app/relatorios' || path === '/app/relatorios/judicial') {
                const fragmento = req.headers()['x-requested-with'] === 'XMLHttpRequest';
                const key = path.endsWith('/judicial') ? 'judicial' : cliente ? 'cliente' : 'admin';
                return route.fulfill({ body: fixture[key + (fragmento ? '_fragmento' : '')], contentType: 'text/html' });
            }
            return route.fulfill({ json: { data: [], clientes: [], participantes: [] } });
        });
        await page.goto('https://judicial.test/app/relatorios');
        await page.locator('[data-relatorio-judicial-card]').getByRole('link', { name: 'Escolher Judicial' }).click();
        await page.waitForSelector('#judicial-page[data-bound="1"]');
        await page.waitForTimeout(400);
        assert.equal(await page.locator('.judicial-formato').count(), 3);
        await page.screenshot({ path: `${out}/entrada-${width}-${theme}.png` });
        const form = page.locator('#judicial-form');
        // Abas PF | PJ: sem documento o mapa mostra as duas naturezas; com documento ele restringe.
        const pintadas = async () => (await form.locator('[data-mapa-uf][data-categoria="processos"]').evaluateAll(els => els.map(el => el.dataset.mapaUf).sort())).join(' ');
        const aba = nome => form.locator(`[data-judicial-aba="${nome}"]`);
        await form.locator('[name="classe"][value="aprofundado"]').check();
        assert.equal(await aba('ambos').getAttribute('aria-pressed'), 'true');
        assert.equal(await aba('PF').isDisabled(), false);
        assert.ok((await page.locator('#judicial-aba-nota').textContent()).includes('Sem documento identificado'));
        assert.equal(await page.locator('#judicial-legenda-tem').textContent(), 'Com fonte para CPF ou CNPJ');
        const mapaAmbos = await pintadas();
        await aba('PF').click();
        assert.equal(await aba('PF').getAttribute('aria-pressed'), 'true');
        assert.equal(await page.locator('#judicial-legenda-tem').textContent(), 'Com fonte para CPF');
        const mapaPf = await pintadas();
        await aba('PJ').click();
        const mapaPj = await pintadas();
        assert.equal(mapaAmbos, Array.from(new Set((mapaPf + ' ' + mapaPj).split(' ').filter(Boolean))).sort().join(' '));
        await aba('ambos').click();
        assert.equal(await pintadas(), mapaAmbos);
        await form.locator('[name="documento"]').fill('00000000000191');
        assert.equal(await aba('PJ').getAttribute('aria-pressed'), 'true');
        assert.equal(await aba('ambos').isDisabled(), true);
        assert.equal(await pintadas(), mapaPj);
        assert.ok((await page.locator('#judicial-aba-nota').textContent()).includes('CNPJ'));
        await page.locator('.judicial-mapa-painel').scrollIntoViewIfNeeded();
        await page.screenshot({ path: `${out}/abas-travadas-${width}-${theme}.png` });
        await form.locator('[name="documento"]').fill('00000000191');
        assert.equal(await aba('PF').getAttribute('aria-pressed'), 'true');
        assert.equal(await pintadas(), mapaPf);
        // Documento incompleto não é CNPJ: volta a mostrar as duas, e as abas destravam.
        await form.locator('[name="documento"]').fill('000000');
        assert.equal(await aba('ambos').getAttribute('aria-pressed'), 'true');
        assert.equal(await aba('PF').isDisabled(), false);
        assert.equal(await pintadas(), mapaAmbos);
        await page.locator('.judicial-mapa-painel').scrollIntoViewIfNeeded();
        await page.screenshot({ path: `${out}/abas-pf-pj-${width}-${theme}.png` });
        await form.locator('[name="documento"]').fill('');
        await form.locator('[name="classe"][value="varredura"]').check();
        await form.locator('[name="nome"]').fill('Empresa sintética de revisão');
        await form.locator('[name="finalidade"]').fill('Análise judicial de fornecedor autorizado');
        await form.locator('[name="documento"]').fill('00000000000191');
        await form.locator('[data-mapa-rotulo="SP"]').click();
        assert.equal(await form.locator('[data-mapa-uf="SP"]').getAttribute('aria-checked'), 'true');
        const go = form.locator('[data-mapa-uf="GO"]');
        await go.focus(); await page.keyboard.press('Space');
        assert.equal(await go.getAttribute('aria-checked'), 'true');
        await form.locator('[data-judicial-uf="GO"]').click();
        assert.equal(await go.getAttribute('aria-checked'), 'false');
        await page.locator('.judicial-mapa-painel').scrollIntoViewIfNeeded();
        await page.screenshot({ path: `${out}/mapa-${width}-${theme}.png` });
        const cpfCnpj = [];
        for (const doc of ['00000000000191', '00000000191']) {
            await form.locator('[name="documento"]').fill(doc);
            for (const classe of ['certidoes', 'varredura', 'aprofundado']) {
                await form.locator(`[name="classe"][value="${classe}"]`).check();
                await form.getByRole('button', { name: 'Revisar cobertura e preço' }).click();
                await page.waitForSelector('#judicial-revisao:not([hidden])');
                assert.deepEqual(orcamentos.at(-1).ufs, ['SP']);
                assert.equal(orcamentos.at(-1).classe, classe);
                assert.equal(await page.locator('#judicial-contratar').isDisabled(), true);
                assert.ok((await page.locator('#judicial-orcamento').textContent()).includes('Serviço'));
                cpfCnpj.push({ classe, pessoa: doc.length === 11 ? 'PF' : 'PJ', fontes: ultimo.fontes.length });
                await page.waitForTimeout(400);
                await page.screenshot({ path: `${out}/orcamento-${classe}-${doc.length}-${width}-${theme}.png` });
                await page.locator('#judicial-editar').click();
            }
        }
        await form.locator('[name="documento"]').fill('00000000000191');
        await form.locator('[data-judicial-todas]').click();
        assert.equal(await form.locator('[data-mapa-uf][aria-checked="true"]').count(), 27);
        await form.locator('[data-judicial-limpar]').click();
        assert.equal(await form.locator('[data-mapa-uf][aria-checked="true"]').count(), 0);
        await form.locator('[data-judicial-uf="SP"]').click();
        // Filtro de esfera altera o mapa e a proposta, não é só um filtro visual. SP tem fonte
        // estadual E federal (certidão do TRF3, desde 02/11), então só apaga quando as duas saem.
        await form.locator('[name="esferas"][value="estadual"]').uncheck();
        await form.locator('[name="esferas"][value="federal"]').uncheck();
        assert.equal(await form.locator('[data-mapa-uf="SP"]').getAttribute('data-categoria'), 'sem');
        await form.locator('[name="esferas"][value="estadual"]').check();
        await form.locator('[name="esferas"][value="federal"]').check();
        await form.getByRole('button', { name: 'Revisar cobertura e preço' }).click();
        await page.waitForSelector('#judicial-revisao:not([hidden])');
        const antesReload = orcamentos.length;
        await page.reload(); await page.waitForSelector('#judicial-page[data-bound="1"]');
        assert.equal(await form.locator('[name="documento"]').inputValue(), '00000000000191');
        assert.equal(await form.locator('[data-mapa-uf="SP"]').getAttribute('aria-checked'), 'true');
        assert.equal(await page.locator('#judicial-revisao').isVisible(), true);
        assert.equal(orcamentos.length, antesReload);
        await page.locator('#judicial-aceite').check();
        assert.equal(await page.locator('#judicial-contratar').isDisabled(), false);
        await page.locator('#judicial-contratar').click();
        await page.waitForSelector('#judicial-resultado:not([hidden])');
        assert.equal(compras.length, 1);
        assert.equal(compras[0].orcamento_id, ultimo.orcamento_id);
        assert.equal(await page.getByRole('link', { name: 'Baixar PDF' }).getAttribute('target'), '_blank');
        for (const hover of [false, true]) {
            const baixar = page.getByRole('link', { name: 'Baixar PDF' });
            if (hover) { await baixar.focus(); await baixar.hover(); }
            const contraste = await baixar.evaluate(el => {
                const css = getComputedStyle(el);
                const lum = cor => cor.match(/[\d.]+/g).slice(0, 3).map(Number).map(v => v / 255)
                    .map(v => v <= .04045 ? v / 12.92 : ((v + .055) / 1.055) ** 2.4)
                    .reduce((s, v, i) => s + v * [.2126, .7152, .0722][i], 0);
                const a = lum(css.color), b = lum(css.backgroundColor);
                return (Math.max(a, b) + .05) / (Math.min(a, b) + .05);
            });
            assert.ok(contraste >= 4.5, `Contraste do download: ${contraste}`);
        }
        assert.equal(await page.locator('#judicial-resultado-mapa [data-mapa-uf="SP"]').getAttribute('data-categoria'), 'processos');
        await page.screenshot({ path: `${out}/resultado-${width}-${theme}.png` });
        await page.reload(); await page.waitForSelector('#judicial-resultado:not([hidden])');
        assert.equal(compras.length, 1);
        await page.getByRole('link', { name: '← Relatórios', exact: true }).click();
        await page.waitForSelector('[data-relatorio-judicial-card]');
        await page.goBack(); await page.waitForSelector('#judicial-page[data-bound="1"]');
        await page.waitForSelector('#judicial-resultado:not([hidden])');
        const toggle = page.locator('[data-theme-toggle]:visible').first();
        await toggle.click();
        assert.equal(await page.locator('html').getAttribute('data-theme'), theme === 'light' ? 'dark' : 'light');
        await toggle.click();
        assert.equal(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth), true);
        cliente = true;
        await page.goto('https://judicial.test/app/relatorios');
        const emBreve = page.locator('[data-relatorio-judicial-card]');
        assert.ok(await emBreve.getByRole('button', { name: 'Disponível em breve' }).isDisabled());
        assert.equal(await emBreve.locator('a').count(), 0);
        await emBreve.scrollIntoViewIfNeeded();
        await page.screenshot({ path: `${out}/em-breve-${width}-${theme}.png` });
        assert.deepEqual(erros, []);
        resultados.push({ width, theme, cpfCnpj, mapaTeclado: true, filtros: true, reloadSemCobranca: true, gateCliente: true, comprasSimuladas: compras.length });
        await page.close();
    }
} finally { await browser.close(); }
writeFileSync(`${out}/report.json`, JSON.stringify(resultados, null, 2));
console.log(JSON.stringify(resultados));
