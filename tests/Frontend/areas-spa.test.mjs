import { evidencias, pastaFixtures, publico } from './support/caminhos.mjs';
import { chromium } from '../Browser/Admin/playwright.mjs';
import { readFileSync, writeFileSync } from 'node:fs';
import assert from 'node:assert/strict';

// Blade/layout reais, fixtures isolados; toda a rede é interceptada, inclusive escritas.
const read = name => JSON.parse(readFileSync(pastaFixtures + '/spa-fluidez-' + name + '.json'));
const prazos = read('prazos'), vigilancia = read('vigilancia'), relatorios = read('relatorios'), colaboracao = read('colaboracao');
const out = evidencias('areas-spa-20261018', process.env.AREAS_SPA_CAPTURAS);
const browser = await chromium.launch({ args: ['--no-sandbox'] }), report = [];
try {
    for (const width of [1440, 390]) for (const theme of ['light', 'dark']) {
        const page = await browser.newPage({ viewport: { width, height: 900 }, reducedMotion: 'no-preference' });
        page.setDefaultTimeout(7000);
        const errors = [], calls = [], documents = [];
        let fragments, coverage, holdChat = false, releaseChat;
        page.on('pageerror', e => errors.push(e.message));
        page.on('console', m => { if (m.type() === 'error' && /reinicializar|função|TypeError/.test(m.text())) errors.push(m.text()); });
        await page.addInitScript(t => { localStorage.setItem('oficialdata-theme', t); localStorage.setItem('od_prazos_visao', 'lista'); }, theme);
        await page.route('**/*', async route => {
            const req = route.request(), u = new URL(req.url()), path = u.pathname;
            // Desliga só o coletor. Toda escrita iniciada pela tela continua sob verificação.
            if (req.method() === 'GET' && path === '/js/analista-eventos.js') return route.fulfill({ contentType: 'application/javascript', body: '' });
            calls.push([req.method(), path, u.search]);
            if (req.resourceType() === 'document') documents.push(path);
            const fulfill = value => route.fulfill(value).catch(() => {});
            if (/^\/(build|js|css|images|binary_files)\//.test(path)) {
                const ext = path.split('.').pop(), types = { js: 'application/javascript', css: 'text/css', woff2: 'font/woff2', svg: 'image/svg+xml', png: 'image/png', webp: 'image/webp' };
                try { return fulfill({ body: publico(path), contentType: types[ext] || 'application/octet-stream' }); }
                catch { return fulfill({ status: 404, body: '' }); }
            }
            if (path === '/app/prazos') return fulfill({ body: req.resourceType() === 'document' ? prazos.page : prazos.fragment, contentType: 'text/html' });
            if (path === '/app/vigilancia') return fulfill({ body: vigilancia.fragmento, contentType: 'text/html' });
            if (path === '/app/relatorios') return fulfill({ body: relatorios.relatorios, contentType: 'text/html' });
            if (path === '/app/mensagens') return fulfill({ body: colaboracao.mensagens, contentType: 'text/html' });
            if (path === '/app/areas-saida') return fulfill({ body: '<h1 data-saida>Outra tela</h1>', contentType: 'text/html' });
            if (path === '/app/relatorios/cobertura') return fulfill({ json: { cobertura: coverage, precos_bens: {} } });
            if (path === '/app/mensagens/dados') {
                if (holdChat) await new Promise(resolve => { releaseChat = resolve; });
                const pessoa = u.searchParams.get('pessoa') || '';
                return fulfill({ json: { titulo: pessoa ? 'Maria Oliveira' : 'Geral da equipe', subtitulo: 'Conversa da equipe', contatos: [{ pessoa: '', geral: true, nome: 'Geral da equipe', ultima: 'Olá equipe', nao_lidas: 1 }, { pessoa: '9002', nome: 'Maria Oliveira', ultima: 'Vamos revisar', nao_lidas: 1 }], registros: u.searchParams.has('depois') ? [] : [{ id: pessoa ? 202 : 101, autor: 'Maria Oliveira', texto: 'Mensagem de revisão', quando: '2026-10-18T12:00:00Z', propria: false, anexos: [] }], mais: false } });
            }
            return fulfill({ json: {} });
        });
        await page.goto('https://prazos.test/app/prazos');
        await page.waitForFunction(() => typeof window.navigateTo === 'function');
        coverage = await page.evaluate(html => JSON.parse(new DOMParser().parseFromString(html, 'text/html').getElementById('relatorios-container').dataset.cobertura), relatorios.relatorios);
        fragments = ['/app/prazos', '/app/vigilancia', '/app/relatorios', '/app/mensagens'];
        const navigate = async path => { await page.evaluate(path => window.navigateTo(path), path); await page.waitForTimeout(200); };
        for (const path of fragments) {
            if (path !== '/app/prazos') await navigate(path);
            if (path === '/app/mensagens') {
                await page.locator('[data-msg-pessoa=""]:visible').first().click();
                await page.locator('[data-msg-registro="101"]').waitFor();
                await page.locator('#msg-texto').fill('Rascunho preservado');
            }
            await page.evaluate(prefixo => document.dispatchEvent(new CustomEvent('spa:conteudo-atualizado', { detail: { prefixo } })), path);
            await navigate('/app/areas-saida');
            await page.goBack();
            await page.waitForTimeout(200);
            if (path === '/app/prazos') {
                await page.locator('#pz-visao-calendario').click();
                assert.equal(await page.locator('#pz-visao-calendario').getAttribute('aria-pressed'), 'true');
                await page.locator('#pz-visao-lista').click();
                await page.locator('[data-pz-item] .pz-linha-selecao:visible').first().click();
                await page.locator('#pz-detalhes').waitFor({ state: 'visible' });
                await page.locator('#pz-detalhes [data-pz-fechar]').first().click();
                await page.locator('#pz-busca').fill('sem resultado de teste');
                await page.waitForTimeout(300);
                await page.locator('#pz-busca').fill('');
                await page.waitForTimeout(300);
            } else if (path === '/app/vigilancia') {
                await page.locator('[data-vig-nova]').first().click();
                await page.locator('[data-vig-etapa="cliente"]').waitFor({ state: 'visible' });
            } else if (path === '/app/relatorios') {
                await page.locator('#rel-novo').click();
                await page.locator('#rel-documento').waitFor({ state: 'visible' });
                await page.locator('#rel-documento').fill('00000000000191');
            } else {
                assert.equal(await page.locator('#msg-texto').inputValue(), 'Rascunho preservado');
                await page.locator('[data-msg-registro="101"] .msg-responder').click();
                assert.equal(await page.locator('[data-msg-citacao]').isVisible(), true);
                const root = await page.locator('[data-mensagens]').elementHandle();
                await navigate('/app/mensagens?pessoa=9002&abrir=1');
                await page.locator('[data-msg-registro="202"]').waitFor();
                assert.equal(await root.evaluate(el => el === document.querySelector('[data-mensagens]')), true, 'conversa troca sem reconstruir a view');
                await page.goBack();
                await page.locator('[data-msg-registro="101"]').waitFor();
            }
            assert.equal(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth), true, path + ': overflow');
            assert.equal(await page.evaluate(() => document.querySelector('#app').classList.contains('motion-pagina-entrando')), false, 'histórico deve aparecer sem animação de entrada');
            await page.mouse.move(width - 12, 120);
            await page.screenshot({ path: `${out}/${path.split('/').pop()}-${width}-${theme}.png`, fullPage: true, animations: 'disabled' });
            if (process.env.AREAS_SPA_DEBUG) console.log(path, width, theme, await page.evaluate(() => ({ sidebar: document.querySelector('.sidebar')?.getBoundingClientRect().toJSON(), panel: document.querySelector('.sidebar__panel')?.getBoundingClientRect().toJSON(), app: document.getElementById('app').getBoundingClientRect().toJSON(), sheets: [...document.styleSheets].map(s => s.href).filter(Boolean) })));
            if (path === '/app/mensagens') await navigate('/app/areas-saida');
            else await page.goForward();
            await page.locator('[data-saida]').waitFor();
            report.push({ width, theme, path, checks: 'snapshot sem scripts, Back/Forward, controles e ausência de overflow' });
        }
        // Mede o estilo durante a entrada comum, além do caminho instantâneo do histórico.
        await page.evaluate(() => new Promise(resolve => {
            const handler = () => { document.removeEventListener('spa:navegou', handler); window.__motionMedida = getComputedStyle(document.querySelector('#app')).animationDuration; resolve(); };
            document.addEventListener('spa:navegou', handler);
            window.navigateTo('/app/relatorios');
        }));
        assert.equal(await page.evaluate(() => window.__motionMedida), '.16s'.replace(/^\./, '0.'));
        await page.waitForTimeout(250);
        await page.emulateMedia({ reducedMotion: 'reduce' });
        await navigate('/app/vigilancia');
        assert.equal(await page.locator('#app').evaluate(el => el.classList.contains('motion-pagina-entrando')), false);
        assert.equal(documents.length, 1, 'sem recarga completa');
        assert.deepEqual(errors, []);
        assert.ok(calls.every(([method]) => method === 'GET'), 'nenhuma escrita para validar navegação');
        await page.close();
    }
    writeFileSync(`${out}/validacao.json`, JSON.stringify(report, null, 2));
    console.log(JSON.stringify({ status: 'ok', cenarios: report.length, evidencias: out }));
} finally { await browser.close(); }
