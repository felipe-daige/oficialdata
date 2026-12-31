import { evidencias, pastaFixtures, publico } from './support/caminhos.mjs';
import assert from 'node:assert/strict';
import {readFileSync} from 'node:fs';
import {chromium} from '../Browser/Admin/playwright.mjs';

// Gerar com fixtures/perfil-executivo.php no banco exclusivo indicado pelo fixture.
const fixture = JSON.parse(readFileSync(process.env.PERFIL_FIXTURE || pastaFixtures + '/perfil-spa-fixture.json', 'utf8'));
const out = evidencias('perfis-spa', process.env.PERFIL_EVIDENCIAS);
const browser = await chromium.launch({args: ['--no-sandbox']});
try {
    for (const width of [1440, 390]) for (const theme of ['light', 'dark']) {
        const page = await browser.newPage({viewport: {width, height: 900}, reducedMotion: 'reduce'});
        page.setDefaultTimeout(10000);
        const errors = [], documents = [], writes = [];
        let sucessoAssinatura = false;
        page.on('pageerror', error => errors.push(error.message));
        page.on('request', request => { if (request.resourceType() === 'document') documents.push(request.url()); });
        await page.addInitScript(theme => localStorage.setItem('oficialdata-theme', theme), theme);
        await page.route('**/*', async route => {
            const req = route.request(), url = new URL(req.url());
            // Desliga só o coletor. Toda escrita iniciada pela tela continua sob verificação.
            if (req.method() === 'GET' && url.pathname === '/js/analista-eventos.js') return route.fulfill({ contentType: 'application/javascript', body: '' });
            if (req.method() !== 'GET') {
                writes.push({path: url.pathname, body: req.postDataJSON()});
                return route.fulfill(sucessoAssinatura ? {json: {success: true}} : {status: 422, json: {error: 'Resposta simulada'}});
            }
            if (/^\/(build|js|css|images|binary_files)\//.test(url.pathname)) {
                try {
                    const ext = url.pathname.split('.').pop();
                    return route.fulfill({body: publico(url.pathname), contentType: ({js: 'application/javascript', css: 'text/css', woff2: 'font/woff2', svg: 'image/svg+xml'})[ext] || 'image/png'});
                } catch { return route.fulfill({status: 404, body: ''}); }
            }
            const ajax = req.headers()['x-requested-with'] === 'XMLHttpRequest';
            const lista = ['clientes', 'participantes'].find(key => url.pathname === '/app/' + key);
            if (lista) return route.fulfill({body: fixture[lista + (ajax ? '_fragmento' : '')], contentType: 'text/html'});
            const dono = ['cliente', 'participante', 'outro'].find(key => url.pathname === fixture[key + '_base']);
            if (dono) return route.fulfill({body: fixture[dono + '_' + (url.searchParams.get('secao') || 'resumo') + (ajax ? '_fragmento' : '')], contentType: 'text/html'});
            return route.fulfill({json: {}});
        });
        await page.goto('https://perfil.test/app/clientes');
        await page.waitForFunction(() => typeof window.navigateTo === 'function');
        async function navigate(path) {
            await page.evaluate(path => window.navigateTo(path), path);
            await page.mouse.move(width - 5, 100);
            await page.waitForTimeout(350);
        }
        for (const [lista, dono, raiz, checkbox] of [
            ['clientes', 'cliente', '#clientes-container', '.cliente-checkbox'],
            ['participantes', 'participante', '#monitoramento-participantes-importados-container', '.checkbox-participante'],
        ]) {
            await navigate('/app/' + lista);
            await page.locator(checkbox).first().evaluate(node => node.click());
            await page.screenshot({path: `${out}/${lista}-${width}-${theme}.png`});
            await page.evaluate(prefixo => document.dispatchEvent(new CustomEvent('spa:conteudo-atualizado', {detail: {prefixo}})), '/app/' + lista);
            await page.locator(`a[data-link][href^="${fixture[dono + '_base']}"]:visible`).first().click();
            await page.locator('[data-perfil-executivo]').waitFor();
            await page.goBack();
            await page.locator(raiz).waitFor();
            await page.locator(checkbox).first().evaluate(node => node.click());
            assert.equal(await page.locator(checkbox).first().isChecked(), false);
            assert.equal(await page.evaluate(key => JSON.parse(sessionStorage.getItem(key)).length, lista + '_selecionados'), 0, 'seleção funciona após voltar da ficha');
            await page.goForward();
            await page.locator('[data-perfil-executivo]').waitFor();
            await page.goBack();
            await page.locator(raiz).waitFor();
            await page.locator(checkbox).first().evaluate(node => node.click());
            assert.equal(await page.evaluate(key => JSON.parse(sessionStorage.getItem(key)).length, lista + '_selecionados'), 1, 'seleção funciona também no snapshot atualizado sem scripts');
            await page.locator(checkbox).first().evaluate(node => node.click());
            await page.goForward();
            await page.locator('[data-perfil-executivo]').waitFor();
            await page.evaluate(prefixo => document.dispatchEvent(new CustomEvent('spa:conteudo-atualizado', {detail: {prefixo}})), fixture[dono + '_base']);
            await navigate(fixture[dono + '_base'] + '?secao=consultas');
            await navigate(fixture[dono + '_base']);
            // Segunda volta restaura o snapshot atualizado, sem scripts executáveis.
            await page.goBack();
            await page.locator('[data-secao="consultas"]').waitFor();
            await page.goBack();
            await page.locator('[data-secao="resumo"]').waitFor();
            if (dono === 'cliente') {
                await page.locator('#btn-excluir-cliente').click();
                await page.locator('#modal-excluir-show').waitFor({state: 'visible'});
                await page.locator('#btn-cancelar-excluir-show-rodape').click();
                await page.locator('#modal-excluir-show').waitFor({state: 'hidden'});
            } else {
                await page.locator('#btn-criar-assinatura').click();
                await page.locator('#modal-criar-assinatura').waitFor({state: 'visible'});
                await page.keyboard.press('Escape');
                await page.locator('#modal-criar-assinatura').waitFor({state: 'hidden'});
            }
            const planilha = page.getByRole('link', {name: 'Gerar relatório (.xlsx)'});
            assert.equal(await planilha.getAttribute('href'), fixture[dono + '_base'] + '/exportar-xlsx');
            assert.equal(await planilha.getAttribute('data-download'), '');
            assert.equal(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth), true);
            await page.screenshot({path: `${out}/${dono}-${width}-${theme}.png`, fullPage: true});
        }
        assert.deepEqual(writes, [], 'nenhuma escrita real ou simulada necessária para abrir controles');
        await navigate(fixture.outro_base);
        await page.goBack();
        await page.locator('[data-secao="resumo"]').waitFor();
        await page.locator('#btn-criar-assinatura').click();
        const select = page.locator('#select-plano-assinatura');
        await select.selectOption(await select.locator('option').evaluateAll(options => options.find(option => option.value)?.value));
        await page.locator('[form="form-criar-assinatura"][type="submit"]').click();
        await page.waitForFunction(() => !document.querySelector('[form="form-criar-assinatura"][type="submit"]').disabled);
        assert.equal(writes.length, 1, 'submit único após múltiplos retornos');
        assert.equal(writes[0].body.participante_id, Number(fixture.participante_base.split('/').pop()), 'retorno usa o ID da ficha restaurada');
        sucessoAssinatura = true;
        await page.locator('[form="form-criar-assinatura"][type="submit"]').click();
        await page.locator('#modal-criar-assinatura').waitFor({state: 'hidden'});
        await navigate('/app/clientes');
        await page.waitForTimeout(1700);
        assert.equal(new URL(page.url()).pathname, '/app/clientes', 'callback da assinatura preserva a próxima tela');
        assert.equal(documents.length, 1, 'todo o fluxo usa SPA');
        assert.deepEqual(errors, []);
        await page.close();
        console.log(`Perfis SPA ${width}px ${theme}: listas, seleção, fichas, abas, histórico e modais OK`);
    }
} finally { await browser.close(); }
