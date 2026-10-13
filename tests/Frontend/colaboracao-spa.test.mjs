import { chromium } from '../../video-demo/node_modules/playwright/index.mjs';
import { readFileSync } from 'node:fs';
import { execFileSync } from 'node:child_process';
import assert from 'node:assert/strict';

// Usa Blade e bundle SPA reais; somente transporte/dados são sintéticos. Nenhuma escrita real.
const fixtures = JSON.parse(execFileSync('docker', ['exec', '-i', 'oficialdata-app-test-1', 'php', '/dev/stdin'], {
    input: readFileSync(new URL('./fixtures/colaboracao.php', import.meta.url)), maxBuffer: 8 * 1024 * 1024,
}));
const publicRoot = new URL('../../public/', import.meta.url);
const manifest = JSON.parse(readFileSync(new URL('build/manifest.json', publicRoot)));
const css = manifest['resources/css/app.css'].file, spa = manifest['resources/js/spa.js'].file;
const browser = await chromium.launch({ headless: true, args: ['--no-sandbox'] });
try {
for (const width of [1440, 390, 320]) for (const theme of ['light', 'dark']) {
    const page = await browser.newPage({ viewport: { width, height: 900 } });
    const errors = [], documents = [], chatPages = [];
    let created = false, comments = 0, creations = 0, enviado = false, falhouEnvio = false, falhouLeitura = false;
    const recebidos = [];
    let cursorVazioTestado = false;
    page.on('pageerror', e => errors.push(e.message));
    page.on('request', req => {
        if (req.resourceType() === 'document') documents.push(req.url());
        if (new URL(req.url()).pathname === '/app/mensagens') chatPages.push(req.url());
    });
    const taskHtml = url => {
        if (/\/app\/tarefas\/\d+$/.test(url.pathname)) return fixtures.show;
        let html = fixtures[url.searchParams.get('aba') || 'minhas'];
        if (created) html = html.replace('<div class="colab-list">', '<div class="colab-list"><a href="/app/tarefas/72" data-link class="colab-item">Nova tarefa de teste</a>');
        if (url.searchParams.has('busca')) html = html.replace('id="colab-busca" value=""', `id="colab-busca" value="${url.searchParams.get('busca')}"`);
        return html;
    };
    await page.route('**/*', async route => {
        const req = route.request(), url = new URL(req.url());
        if (/^\/(build|css|js)\//.test(url.pathname)) {
            try { return route.fulfill({ body: readFileSync(new URL(url.pathname.slice(1), publicRoot)), contentType: url.pathname.endsWith('.js') ? 'application/javascript' : url.pathname.endsWith('.woff2') ? 'font/woff2' : 'text/css' }); }
            catch { return route.fulfill({ status: 404, body: '' }); }
        }
        if (url.pathname.includes('csrf-token')) return route.fulfill({ contentType: 'application/json', body: '{"csrf_token":"fixture"}' });
        if (url.pathname === '/app/tarefas/resumo') return route.fulfill({ contentType: 'application/json', body: '{"nao_lidos":0}' });
        if (url.pathname === '/app/mensagens/dados') {
            if (url.searchParams.has('busca') || url.searchParams.has('localizar')) {
                assert.equal(req.headers()['x-mensagens-leitura'], undefined);
                const termo = url.searchParams.get('busca');
                if (termo === 'lenta') await new Promise(resolve => setTimeout(resolve, 600));
                if (termo === 'falha') return route.fulfill({status:503, body:'{}'});
                const registro = id => ({id, propria:false, autor:'Maria', texto:'Antiga agulha <img src=x onerror=alert(1)>', quando:'2026-09-01T15:00:00Z', anexos:[]});
                const registros = url.searchParams.has('localizar') ? [registro(Number(url.searchParams.get('localizar')) - 1), registro(Number(url.searchParams.get('localizar'))), registro(Number(url.searchParams.get('localizar')) + 1)] : !termo || termo === 'vazio' ? [] : [registro(url.searchParams.has('antes') ? 20 : 40)];
                return route.fulfill({contentType:'application/json', body:JSON.stringify({registros, mais:!!termo && termo !== 'vazio' && !url.searchParams.has('antes')})}).catch(() => {});
            }
            const pessoa = url.searchParams.get('pessoa') || '';
            if (enviado && !pessoa && url.searchParams.has('depois')) {
                recebidos.push(Number(url.searchParams.get('depois')));
                if (!falhouLeitura) { falhouLeitura = true; return route.fulfill({ status: 503, contentType: 'application/json', body: '{}' }); }
                // O POST confirma 170 antes de o cliente ter recebido 102..169.
                const depois = Number(url.searchParams.get('depois'));
                const lote = Array.from({ length: 69 }, (_, i) => ({ id: 102 + i, propria: i === 68, autor: 'Maria', texto: i === 68 ? '<img src=x onerror=alert(1)> confirmado' : `Incremental ${102 + i}`, quando: '2026-10-05T15:01:00Z', anexos: [] })).filter(r => r.id > depois);
                await new Promise(resolve => setTimeout(resolve, 500));
                return route.fulfill({ contentType: 'application/json', body: JSON.stringify({ registros: lote.slice(0, 50), mais: lote.length > 50, confirmacoes: [{ id:170, lida:depois >= 151 }] }) });
            }
            if (pessoa === '3' && !cursorVazioTestado) {
                if (url.searchParams.get('depois') === '0') cursorVazioTestado = true;
                else return route.fulfill({ contentType:'application/json', body:JSON.stringify({ titulo:'João Silva', subtitulo:'Conversa individual', registros:[], mais:false }) });
            }
            if (pessoa === '2') await new Promise(resolve => setTimeout(resolve, 250));
            const nome = pessoa === '2' ? 'Maria Oliveira' : pessoa === '3' ? 'João Silva' : 'Geral da equipe';
            return route.fulfill({ contentType: 'application/json', body: JSON.stringify({ titulo: nome, subtitulo: pessoa ? 'Conversa individual · somente vocês dois' : '3 membros', contatos: [
                { pessoa: null, nome: 'Geral da equipe', geral: true, ultima: 'Mensagem do Geral', nao_lidas: 0 },
                { pessoa: 2, nome: 'Maria Oliveira', geral: false, ultima: 'Mensagem individual', nao_lidas: 1 },
                { pessoa: 3, nome: 'João Silva', geral: false, ultima: 'Outra conversa', nao_lidas: 0 },
            ], registros: url.searchParams.has('depois') && !(pessoa === '3' && url.searchParams.get('depois') === '0') ? [] : [{ id: pessoa ? 201 + Number(pessoa) : 101, propria: false, autor: nome, texto: `Histórico ${nome}`, quando: '2026-10-05T15:00:00Z', anexos: [] }], mais: false }) }).catch(() => {});
        }
        if (url.pathname === '/app/tarefas/nova') return route.fulfill({ contentType: 'text/html', body: fixtures[url.searchParams.get('tipo') === 'conversa' ? 'conversa' : 'form'] });
        if (req.method() === 'POST') {
            assert.equal(req.resourceType(), 'fetch', 'Formulário fez navegação nativa');
            if (url.pathname === '/app/mensagens') {
                assert.match(req.postData(), /name="resposta_id"\r\n\r\n101/);
                if (!falhouEnvio) { falhouEnvio = true; return route.fulfill({ status: 422, contentType: 'application/json', body: '{"errors":{"texto":["Falha simulada de envio"]}}' }); }
                enviado = true;
                return route.fulfill({ status: 201, contentType: 'application/json', body: JSON.stringify({ id: 170, registro: { id: 170, propria: true, autor: 'Você', texto: '<img src=x onerror=alert(1)> confirmado', citacao:{id:101, autor:'Geral da equipe', texto:'Histórico Geral da equipe'}, quando: '2026-10-05T15:01:00Z', anexos: [] } }) });
            }
            if (url.pathname === '/app/tarefas') {
                if (++creations === 1) return route.fulfill({ status: 422, contentType: 'application/json', body: '{"errors":{"titulo":["Confira os dados da tarefa."]}}' });
                created = true; return route.fulfill({ status: 201, contentType: 'application/json', body: '{"url":"/app/tarefas/72","tipo":"tarefa","mensagem":"Tarefa criada."}' });
            }
            if (url.pathname.endsWith('/comentarios') && ++comments === 1) return route.fulfill({ status: 422, contentType: 'application/json', body: '{"errors":{"texto":["Confira o comentário."]}}' });
            if (url.pathname.endsWith('/status')) assert.match(req.postData(), /name="status"\r\n\r\nem_revisao/);
            if (url.pathname === '/app/tarefas/71') assert.match(req.postData(), /name="_method"\r\n\r\nPATCH/);
            return route.fulfill({ contentType: 'application/json', body: JSON.stringify({ url: '/app/tarefas/71', mensagem: 'Dados salvos.', html: fixtures.show_atualizado }) });
        }
        const fragment = url.pathname === '/app/mensagens' ? fixtures.mensagens : taskHtml(url);
        if (req.headers()['x-requested-with'] === 'XMLHttpRequest') return route.fulfill({ contentType: 'text/html', body: fragment });
        return route.fulfill({ contentType: 'text/html', body: `<!doctype html><html data-theme="${theme}"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta name="csrf-token" content="fixture"><link rel="stylesheet" href="/build/${css}"><link rel="stylesheet" href="/css/colaboracao.css"></head><body><div id="app">${fragment}</div>${fixtures.modal}<button data-theme-toggle>Alternar tema</button><script src="/js/theme.js"></script><script src="/js/mensagens-equipe.js"></script><script src="/js/colaboracao.js"></script><script type="module" src="/build/${spa}"></script></body></html>` });
    });
    await page.goto('https://oficialdata.com.br/app/mensagens');
    await page.waitForFunction(() => typeof window.navigateTo === 'function');
    await page.locator('[data-msg-pendentes]').getByRole('link', { name: /Maria Oliveira/ }).waitFor();
    assert.equal(await page.locator('.msg-inicio').isVisible(), true);
    assert.equal(await page.locator('.msg-conversa').isVisible(), false);
    assert.equal(await page.locator('[data-msg-pendentes] a').count(), 1);
    await page.screenshot({ path: `/tmp/chat-inicio-${width}-${theme}.png`, fullPage: true });
    await page.getByRole('button', { name: 'Todas as conversas', exact: true }).click();
    assert.equal(await page.locator('[data-msg-pendentes] a').count(), 3);
    await page.getByRole('link', { name: /Abrir Geral da equipe/ }).click();
    await page.evaluate(() => { window.chatRoot = document.querySelector('[data-mensagens]'); window.chatComposer = document.querySelector('#msg-texto'); window.chatSearch = document.querySelector('#msg-busca'); });

    await page.locator('#msg-texto').fill('Rascunho geral');
    await page.locator('#msg-anexos').setInputFiles({ name: 'rascunho.pdf', mimeType: 'application/pdf', buffer: Buffer.from('%PDF-1.4\n') });
    await page.locator('[data-msg-registro="101"] .msg-responder').click();
    assert.equal(await page.locator('[data-msg-citacao]').isVisible(), true);
    await page.getByRole('button', {name:'Achar mensagem', exact:true}).click();
    await page.locator('[data-msg-busca-form] [type=submit]').click();
    await page.getByText('Digite um termo para buscar no histórico completo.').waitFor();
    await page.locator('#msg-termo').fill('vazio');
    await page.locator('[data-msg-busca-form] [type=submit]').click();
    await page.getByText('Nenhuma mensagem encontrada.', {exact:true}).waitFor();
    await page.locator('#msg-termo').fill('falha');
    await page.locator('[data-msg-busca-form] [type=submit]').click();
    await page.getByText('Não foi possível consultar esta conversa. Tente novamente.', {exact:true}).waitFor();
    await page.locator('#msg-termo').fill('lenta');
    await page.locator('[data-msg-busca-form] [type=submit]').click();
    await page.locator('#msg-termo').fill('agulha');
    await page.locator('[data-msg-busca-form] [type=submit]').click();
    await page.locator('.msg-resultado mark').waitFor();
    await page.waitForTimeout(700);
    assert.equal(await page.locator('.msg-resultado mark').textContent(), 'agulha');
    await page.getByRole('button', {name:'Mais resultados', exact:true}).click();
    await page.waitForFunction(() => document.querySelectorAll('.msg-resultado').length === 2);
    assert.equal(await page.locator('[data-msg-resultados] img').count(), 0);
    await page.screenshot({path:`/tmp/chat-busca-${width}-${theme}.png`, fullPage:true});
    await page.locator('.msg-resultado').last().click();
    await page.locator('[data-msg-alvo]').waitFor();
    assert.equal(await page.locator('[data-msg-contexto-lista] .msg-bubble').count(), 3);
    assert.equal(await page.locator('[data-msg-contexto-lista] img').count(), 0);
    await page.screenshot({path:`/tmp/chat-contexto-${width}-${theme}.png`, fullPage:true});
    await page.getByRole('button', {name:'Voltar à busca', exact:true}).click();
    assert.equal(await page.locator('.msg-resultado').count(), 2);
    await page.getByRole('button', {name:'Fechar', exact:true}).click();
    assert.equal(await page.locator('#msg-texto').inputValue(), 'Rascunho geral');
    assert.equal(await page.locator('#msg-anexos').evaluate(e => e.files[0]?.name), 'rascunho.pdf');
    assert.match(await page.locator('[data-msg-citacao-texto]').textContent(), /Histórico Geral/);
    if (width < 701) await page.getByRole('button', { name: 'Voltar às conversas' }).click();
    await page.getByRole('link', { name: /Maria Oliveira/ }).click();
    if (width < 701) await page.getByRole('button', { name: 'Voltar às conversas' }).click();
    await page.getByRole('link', { name: /João Silva/ }).click();
    await page.getByText('Histórico João Silva', { exact: true }).waitFor();
    assert.equal(cursorVazioTestado, true, 'Conversa vazia não recebeu a primeira mensagem');
    await page.waitForTimeout(350);
    assert.equal(await page.locator('[data-msg-titulo]').textContent(), 'João Silva', 'Resposta atrasada trocou conversa');
    await page.goBack();
    await page.waitForFunction(() => document.querySelector('[data-mensagens]').dataset.pessoa === '2');
    if (width < 701) {
        await page.waitForFunction(() => document.querySelector('[data-mensagens]').dataset.aberta === '0');
        await page.goBack(); // volta da lista para a conversa da Maria
    }
    await page.getByText('Histórico Maria Oliveira', { exact: true }).waitFor();
    await page.goBack();
    await page.waitForFunction(() => document.querySelector('[data-mensagens]').dataset.pessoa === '');
    await page.goForward();
    await page.waitForFunction(() => document.querySelector('[data-mensagens]').dataset.pessoa === '2');
    await page.goBack();
    await page.waitForFunction(() => document.querySelector('[data-mensagens]').dataset.pessoa === '');

    if (await page.locator('.msg-inicio').isVisible()) await page.getByRole('link', { name: /Abrir Geral da equipe/ }).click();
    assert.equal(await page.locator('#msg-texto').inputValue(), 'Rascunho geral');
    assert.equal(await page.locator('#msg-anexos').evaluate(e => e.files[0]?.name), 'rascunho.pdf');
    assert.equal(await page.evaluate(() => window.chatRoot === document.querySelector('[data-mensagens]') && window.chatComposer === document.querySelector('#msg-texto') && window.chatSearch === document.querySelector('#msg-busca')), true);
    assert.equal(chatPages.length, 1, 'Trocar conversa buscou página HTML');
    assert.match(await page.locator('[data-msg-citacao-texto]').textContent(), /Histórico Geral/);
    await page.locator('#msg-anexos').setInputFiles([]);
    await page.locator('#msg-texto').fill('<img src=x onerror=alert(1)> confirmado');
    await page.locator('[data-msg-form] [type=submit]').click();
    await page.locator('[data-msg-erro]').filter({ hasText: 'Falha simulada de envio' }).waitFor();
    assert.equal(await page.locator('#msg-texto').inputValue(), '<img src=x onerror=alert(1)> confirmado');
    assert.equal(await page.locator('[data-msg-citacao]').isVisible(), true);
    await page.locator('[data-msg-form] [type=submit]').click();
    await page.locator('[data-msg-registro="170"]').waitFor();
    await page.getByText('✓ Enviada', { exact: true }).waitFor();
    assert.equal(await page.locator('[data-msg-citacao]').isVisible(), false);
    assert.match(await page.locator('[data-msg-registro="170"] .msg-citacao').textContent(), /Histórico Geral/);
    assert.equal(await page.locator('[data-msg-registro="102"]').count(), 0, 'Confirmação esperou o próximo GET');
    await page.locator('[data-msg-registro="169"]').waitFor({ timeout: 15000 });
    await page.getByText('✓✓ Lida', { exact: true }).waitFor();
    assert.equal(recebidos[0], 101, 'POST avançou cursor e perdeu mensagens concorrentes');
    const ids = await page.locator('[data-msg-registro]').evaluateAll(es => es.map(e => Number(e.dataset.msgRegistro)));
    assert.deepEqual(ids, Array.from({ length: 70 }, (_, i) => 101 + i));
    assert.equal(await page.locator('[data-msg-lista] img').count(), 0, 'Mensagem executou HTML');
    assert.equal(await page.locator('#msg-texto').inputValue(), '');
    await page.locator('[data-msg-registro="170"] .msg-citacao').click();
    await page.locator('[data-msg-alvo]').waitFor();
    await page.getByRole('button', {name:'Voltar ao histórico', exact:true}).click();
    await page.locator('[data-msg-historico]').evaluate(e => { e.scrollTop = 180; window.topoChat = e.scrollTop; });
    await page.getByRole('button', {name:'Achar mensagem', exact:true}).click();
    await page.getByRole('button', {name:'Fechar', exact:true}).click();
    assert.equal(await page.locator('[data-msg-historico]').evaluate(e => e.scrollTop), await page.evaluate(() => window.topoChat));
    await page.locator('[data-msg-registro="105"] .msg-responder').click();
    await page.getByRole('button', {name:'Cancelar resposta', exact:true}).click();
    assert.equal(await page.locator('[data-msg-citacao]').isVisible(), false);
    assert.equal(await page.evaluate(() => document.documentElement.scrollWidth > innerWidth), false);
    await page.locator('[data-theme-toggle]').click();
    assert.equal(await page.locator('html').getAttribute('data-theme'), theme === 'dark' ? 'light' : 'dark');
    await page.locator('[data-theme-toggle]').click();
    assert.equal(await page.locator('html').getAttribute('data-theme'), theme);
    await page.screenshot({ path: `/tmp/chat-otimizado-${width}-${theme}.png`, fullPage: true });
    await page.evaluate(() => window.navigateTo('/app/tarefas'));
    await page.getByRole('link', { name: 'Criar tarefa', exact: true }).waitFor();
    await page.evaluate(() => window.taskRoot = document.querySelector('[data-colaboracao-lista]'));
    await page.getByRole('link', { name: 'Criar tarefa', exact: true }).click();
    await page.locator('[name=titulo]').fill('Rascunho da tarefa');
    await page.keyboard.press('Escape');
    await page.getByRole('link', { name: 'Criar tarefa', exact: true }).click();
    await page.locator('#colab-titulo').waitFor();
    assert.equal(await page.locator('#colab-titulo').inputValue(), 'Rascunho da tarefa');
    await page.locator('#colab-titulo').fill('Nova tarefa de teste');
    await page.locator('#colaboracao-modal-salvar').click();
    await page.getByRole('alert').filter({ hasText: 'Confira os dados da tarefa.' }).waitFor();
    assert.equal(await page.locator('#colab-titulo').inputValue(), 'Nova tarefa de teste');
    await page.locator('#colaboracao-modal-salvar').click();
    await page.getByRole('link', { name: 'Abrir tarefa', exact: true }).waitFor();
    await page.locator('.colab-list').getByText('Nova tarefa de teste', { exact: true }).waitFor();
    assert.equal(await page.locator('#modal-colaboracao').isVisible(), true);
    assert.equal(await page.evaluate(() => window.taskRoot === document.querySelector('[data-colaboracao-lista]')), true);
    await page.locator('#modal-colaboracao .mp-rodape button').first().click();
    await page.getByRole('link', { name: 'Tarefas da equipe', exact: true }).click();
    await page.waitForURL('**/app/tarefas?aba=equipe');
    assert.equal(await page.evaluate(() => window.taskRoot === document.querySelector('[data-colaboracao-lista]')), true);
    await page.locator('#colab-busca').fill('matrícula');
    await page.getByRole('button', { name: 'Filtrar', exact: true }).click();
    await page.waitForURL('**busca=*');
    assert.equal(await page.locator('#colab-busca').inputValue(), 'matrícula');
    await page.locator('.colab-list a').filter({ hasText: 'Analisar matrícula' }).click();
    await page.locator('[data-colaboracao-assunto]').waitFor();
    await page.evaluate(() => window.detailRoot = document.querySelector('[data-colaboracao-assunto]'));
    await page.getByText('Editar tarefa', { exact: true }).click();
    await page.locator('#colab-edit-titulo').fill('Edição ainda não salva');
    await page.locator('#colab-comentario').fill('Comentário a enviar');
    await page.getByRole('button', { name: 'Enviar comentário', exact: true }).click();
    await page.getByRole('alert').filter({ hasText: 'Confira o comentário.' }).waitFor();
    assert.equal(await page.locator('#colab-comentario').inputValue(), 'Comentário a enviar');
    await page.getByRole('button', { name: 'Enviar comentário', exact: true }).click();
    await page.getByText('Comentário salvo', { exact: true }).waitFor();
    assert.equal(await page.locator('#colab-edit-titulo').inputValue(), 'Edição ainda não salva');
    assert.equal(await page.locator('form:has(#colab-edit-titulo) [name=versao]').inputValue(), '201', 'Rascunho adotou versão de dados alterados');
    assert.equal(await page.locator('#colab-comentario').inputValue(), '');
    assert.equal(await page.locator('[name=versao]').first().inputValue(), '202');
    assert.equal(await page.evaluate(() => window.detailRoot === document.querySelector('[data-colaboracao-assunto]')), true);
    await page.locator('#colab-entrega').fill('Entrega concluída');
    await Promise.all([page.waitForResponse(r => new URL(r.url()).pathname.endsWith('/status')), page.getByRole('button', { name: 'Entregar para revisão', exact: true }).click()]);
    await page.waitForFunction(() => document.querySelector('[data-colaboracao-assunto]').dataset.salvando === '0');
    assert.equal(await page.locator('form:has(#colab-edit-titulo) [name=versao]').inputValue(), '201', 'Outra ação removeu proteção do rascunho');
    await Promise.all([page.waitForResponse(r => new URL(r.url()).pathname === '/app/tarefas/71' && r.request().method() === 'POST'), page.getByRole('button', { name: 'Salvar alterações', exact: true }).click()]);
    await page.waitForFunction(() => document.querySelector('[data-colaboracao-assunto]').dataset.salvando === '0');
    await page.goBack();
    await page.locator('[data-colaboracao-lista]').waitFor();
    await page.locator('.colab-list').getByText('Nova tarefa de teste', { exact: true }).waitFor();
    assert.equal(documents.length, 1, `Houve refresh da página: ${documents.join(', ')}`);
    if (await page.evaluate(() => document.documentElement.scrollWidth > innerWidth)) {
        await page.screenshot({ path: `/tmp/colaboracao-spa-overflow-${width}-${theme}.png`, fullPage: true });
        console.log(await page.evaluate(() => [...document.querySelectorAll('*')].filter(e => e.getBoundingClientRect().right > innerWidth + 1).slice(0,15).map(e => ({tag:e.tagName, cls:e.className, id:e.id, right:e.getBoundingClientRect().right, width:e.getBoundingClientRect().width}))));
    }
    assert.equal(await page.evaluate(() => document.documentElement.scrollWidth > innerWidth), false);
    assert.deepEqual(errors, []);
    console.log(`${width}px ${theme}: SPA real, troca sem HTML, respostas atrasadas, Voltar, rascunhos/anexos, modal/lista, filtros e comentários aprovados`);
    await page.close();
}
} finally { await browser.close(); }
