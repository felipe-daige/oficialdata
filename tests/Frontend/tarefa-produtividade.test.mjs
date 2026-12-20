import { chromium } from '../../video-demo/node_modules/playwright/index.mjs';
import { readFileSync, mkdirSync } from 'node:fs';
import { execFileSync } from 'node:child_process';
import assert from 'node:assert/strict';

// Blade real com transporte sintético: não altera tarefas de clientes.
const fixtures = JSON.parse(execFileSync('docker', ['exec', '-i', 'oficialdata-app-test-1', 'php', '/dev/stdin'], {
    input: readFileSync(new URL('./fixtures/colaboracao.php', import.meta.url)), maxBuffer: 10 * 1024 * 1024,
}));
const publicRoot = new URL('../../public/', import.meta.url);
const manifest = JSON.parse(readFileSync(new URL('build/manifest.json', publicRoot)));
const css = manifest['resources/css/app.css'].file;
const evidence = '/var/www/html/oficialdata/storage/app/evidencias-frontend/tarefas-produtividade-20261009';
mkdirSync(evidence, { recursive: true });
const browser = await chromium.launch({ headless: true, args: ['--no-sandbox'] });
try {
    for (const width of [1440, 390, 320]) for (const theme of ['light', 'dark']) {
        const page = await browser.newPage({ viewport: { width, height: 1000 } });
        const errors = []; let state = 'pendente', fail = false;
        page.on('pageerror', e => errors.push(e.message));
        await page.route('**/*', async route => {
            const req = route.request(), url = new URL(req.url());
            if (/^\/(build|css|js)\//.test(url.pathname)) {
                try { return route.fulfill({ body: readFileSync(new URL(url.pathname.slice(1), publicRoot)), contentType: url.pathname.endsWith('.js') ? 'application/javascript' : url.pathname.endsWith('.woff2') ? 'font/woff2' : 'text/css' }); }
                catch { return route.fulfill({ status: 404, body: '' }); }
            }
            if (url.pathname.endsWith('/resumo')) return route.fulfill({ contentType:'application/json', body:'{"nao_lidos":0}' });
            if (req.method() === 'POST') {
                assert.equal(req.resourceType(), 'fetch');
                const data = req.postData() || '';
                if (fail) { fail = false; return route.fulfill({ status:422, contentType:'application/json', body:'{"errors":{"versao":["Atualização concorrente. Seu rascunho foi preservado."]}}' }); }
                if (data.includes('\r\n\r\nem_andamento')) state = 'ativa';
                if (data.includes('\r\n\r\npausar')) state = 'pausada';
                if (data.includes('\r\n\r\niniciar')) state = 'ativa';
                if (data.includes('\r\n\r\nmarcar')) state = 'marcada';
                if (data.includes('\r\n\r\nem_revisao')) state = 'revisao';
                if (data.includes('\r\n\r\nconcluida')) state = 'concluida';
                return route.fulfill({ contentType:'application/json', body:JSON.stringify({ html:fixtures['tarefa_'+state], mensagem:'Trabalho atualizado.' }) });
            }
            const fragment = fixtures['tarefa_'+state];
            if (req.headers()['x-requested-with']) return route.fulfill({ contentType:'text/html', body:fragment });
            return route.fulfill({ contentType:'text/html', body:`<!doctype html><html data-theme="${theme}"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><link rel="stylesheet" href="/build/${css}"></head><body>${fragment}${fixtures.modal}<button data-theme-toggle>Alternar tema</button><script src="/js/theme.js"></script><script src="/js/colaboracao.js"></script></body></html>` });
        });
        await page.goto('https://oficialdata.com.br/app/tarefas/71');
        await page.getByRole('button', { name:'Iniciar tarefa', exact:true }).waitFor();
        assert.equal(await page.locator('#colab-entrega').isVisible(), false);
        assert.equal(await page.locator('[aria-current=step] strong').textContent(), 'Preparar');
        if (width < 801) {
            assert.equal(await page.locator('.colab-mobile-shortcuts').isVisible(), true);
            await page.locator('.colab-mobile-shortcuts').getByRole('link', { name:'Tempo', exact:true }).click();
            assert.equal(await page.evaluate(() => location.hash), '#tarefa-tempo-71');
            const primary = await page.getByRole('button', { name:'Iniciar tarefa', exact:true }).boundingBox();
            assert.ok(primary.height >= 48 && primary.width > width * .7);
        } else assert.equal(await page.locator('.colab-mobile-shortcuts').isVisible(), false);
        await page.screenshot({ path:`${evidence}/pendente-${width}-${theme}.png`, fullPage:true });
        await page.getByRole('button', { name:'Iniciar tarefa', exact:true }).click();
        await page.getByRole('button', { name:'Pausar cronômetro', exact:true }).waitFor();
        const etapa = await page.locator('.colab-checklist button').first().boundingBox();
        const linha = await page.locator('.colab-checklist li').first().boundingBox();
        assert.ok(etapa.height >= 44 && etapa.width >= linha.width - 2, 'Etapa não ocupa a linha inteira');
        await page.locator('.colab-timer-help summary').click();
        assert.equal(await page.locator('.colab-timer-note').isVisible(), true);
        await page.locator('.colab-timer-help summary').click();
        assert.equal(await page.locator('.colab-timer-note').isVisible(), false);
        const before = await page.locator('[data-tarefa-cronometro]').textContent();
        await page.waitForFunction(value => document.querySelector('[data-tarefa-cronometro]').textContent !== value, before, { timeout: 4000 });
        assert.notEqual(await page.locator('[data-tarefa-cronometro]').textContent(), before);
        assert.equal(await page.locator('[aria-current=step] strong').textContent(), 'Executar');
        await page.locator('#colab-comentario').fill('Dúvida preservada enquanto registro o trabalho');
        await page.locator('#colab-entrega').fill('Parecer preparado com as evidências');
        await page.getByRole('button', { name:'Pausar cronômetro', exact:true }).click();
        await page.getByRole('button', { name:'Retomar cronômetro', exact:true }).waitFor();
        const paused = await page.locator('[data-tarefa-cronometro]').textContent();
        await page.waitForTimeout(1150);
        assert.equal(await page.locator('[data-tarefa-cronometro]').textContent(), paused);
        assert.equal(await page.locator('#colab-comentario').inputValue(), 'Dúvida preservada enquanto registro o trabalho');
        assert.equal(await page.locator('#colab-entrega').inputValue(), 'Parecer preparado com as evidências');
        await page.getByRole('button', { name:'Retomar cronômetro', exact:true }).click();
        await page.getByRole('button', { name:'Pausar cronômetro', exact:true }).waitFor();
        fail = true;
        await page.getByRole('button', { name:/Concluir etapa: Conferir/ }).click();
        await page.getByRole('alert').waitFor();
        assert.equal(await page.locator('.colab-checklist button[aria-pressed=true]').count(), 0);
        assert.equal(await page.locator('#colab-entrega').inputValue(), 'Parecer preparado com as evidências');
        await page.getByRole('button', { name:/Concluir etapa: Conferir/ }).click();
        await page.getByRole('button', { name:/Reabrir etapa: Conferir/ }).waitFor();
        await page.locator('.colab-plan summary').click();
        await page.locator('#colab-etapas').fill('Rascunho de uma etapa nova');
        // A atualização de outra aba revalida o cronômetro e preserva o formulário alterado.
        state = 'pausada';
        await page.evaluate(() => document.dispatchEvent(new Event('visibilitychange')));
        await page.getByRole('button', { name:'Retomar cronômetro', exact:true }).waitFor();
        assert.equal(await page.locator('#colab-etapas').inputValue(), 'Rascunho de uma etapa nova');
        assert.equal(await page.locator('[data-tarefa-acao=planejar] [name=versao]').inputValue(), '303', 'Plano alterado adotou versão concorrente');
        await page.screenshot({ path:`${evidence}/execucao-${width}-${theme}.png`, fullPage:true });
        await page.getByRole('button', { name:'Entregar para revisão', exact:true }).click();
        await page.getByRole('button', { name:'Aprovar e concluir', exact:true }).waitFor();
        assert.equal(await page.locator('[aria-current=step] strong').textContent(), 'Revisar');
        assert.equal(await page.locator('[data-tarefa-cronometro]').getAttribute('data-rodando'), '0');
        await page.screenshot({ path:`${evidence}/revisao-${width}-${theme}.png`, fullPage:true });
        await page.getByRole('button', { name:'Aprovar e concluir', exact:true }).click();
        await page.getByRole('button', { name:'Reabrir tarefa', exact:true }).waitFor();
        assert.equal(await page.locator('[aria-current=step] strong').textContent(), 'Concluir');
        assert.equal(await page.locator('.colab-checklist button').count(), 0);
        assert.equal(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth), true);
        await page.locator('[data-theme-toggle]').click();
        assert.equal(await page.locator('html').getAttribute('data-theme'), theme === 'dark' ? 'light' : 'dark');
        assert.deepEqual(errors, []);
        console.log(`PASS tarefa ${width}px ${theme}: etapas, tempo, pausa, retomada, falha, sincronização, rascunhos, revisão e tema`);
        await page.close();
    }
} finally { await browser.close(); }
