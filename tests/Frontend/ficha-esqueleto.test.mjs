import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { createServer } from 'node:http';
import { after, afterEach, before, beforeEach, test } from 'node:test';
import { chromium } from '/var/www/html/video/node_modules/playwright/index.mjs';

let base;
let pedidos;
const html = `<!doctype html><meta charset="utf-8">
<link rel="stylesheet" href="/css/ficha-area.css">
<script src="/js/ficha-esqueleto.js" defer></script>
<div class="a a-app">
    <aside class="a-rail"><a class="a-btn" href="/app/relatorios/posso-comprar/pedir">Nova ficha</a>
    <nav class="a-nav">
        <a href="/app/relatorios" aria-current="page">Meus relatórios</a>
        <a href="/app/pedidos">Meus pedidos</a><a href="/app/plano">Plano e crédito</a>
    </nav></aside>
    <main class="a-main"><div class="a-tela">
        <h1>Meus relatórios</h1><p id="original">Conteúdo original</p>
        <a id="lento" href="/app/pedidos">Abrir pedidos</a>
        <a id="tratado" href="/app/pedidos">Clique tratado</a>
    </div></main>
    <template data-esqueleto="pedidos">
        <header class="a-cab"><h1>Meus pedidos</h1></header>
        <div class="esq-pagina" aria-hidden="true"><span class="esq esq-linha"></span></div>
    </template>
</div>
<script>
    document.addEventListener('click', e => {
        if (e.target.id === 'tratado') e.preventDefault();
    });
</script>`;

let browser;
let page;
let liberarPedidos;
let atrasoPedidos;

const servidor = createServer(async (req, res) => {
    const caminho = new URL(req.url, base).pathname;
    if (caminho === '/app/pedidos') {
        await atrasoPedidos;
        res.setHeader('Content-Type', 'text/html');
        res.end('<h1>Pedidos carregados</h1>');
    } else if (caminho.startsWith('/css/') || caminho.startsWith('/js/')) {
        res.setHeader('Content-Type', caminho.startsWith('/css/') ? 'text/css' : 'text/javascript');
        res.end(readFileSync(new URL('../../public' + caminho, import.meta.url)));
    } else {
        res.setHeader('Content-Type', 'text/html');
        res.end(html);
    }
});

before(async () => {
    await new Promise(resolve => servidor.listen(0, '127.0.0.1', resolve));
    base = 'http://127.0.0.1:' + servidor.address().port;
    pedidos = base + '/app/pedidos';
    browser = await chromium.launch({ executablePath: process.env.CHROMIUM_PATH || '/usr/bin/chromium' });
});
after(async () => {
    await browser?.close();
    await new Promise(resolve => servidor.close(resolve));
});
beforeEach(async () => {
    page = await browser.newPage();
    atrasoPedidos = new Promise(resolve => { liberarPedidos = resolve; });
    await page.goto(base + '/app/relatorios');
});
afterEach(async () => {
    liberarPedidos?.();
    await page?.close();
});

// Simula uma resposta pendente sem deixar o Playwright aguardar a troca de documento.
async function clicarSemResposta() {
    await page.evaluate(() => addEventListener('click', e => e.preventDefault(), { once: true }));
    await page.locator('#lento').click();
}

test('qual escolhe o desenho de cada destino da área', async () => {
    assert.deepEqual(await page.evaluate(() => [
        '/app/relatorios', '/app/relatorios/' + 'a'.repeat(40), '/app/pedidos/' + 'B'.repeat(40),
        '/app/pedidos', '/app/certidoes', '/app/plano', '/app/planos', '/app/perfil',
        '/app/relatorios/posso-comprar/pedir', '/app/sair', '/', '/entrar', '/pedidos/' + 'a'.repeat(40),
    ].map(FichaEsqueleto.qual)), [
        'relatorios', 'pedido', 'pedido', 'pedidos', 'certidoes', 'plano', 'generico', 'generico', 'generico',
        null, null, null, null,
    ]);
});

test('secao prefere o caminho mais específico do menu', async () => {
    assert.deepEqual(await page.evaluate(() => {
        const menu = ['/app/relatorios', '/app/pedidos', '/app/plano', '/app/relatorios/posso-comprar/pedir'];
        return ['/app/relatorios/' + 'a'.repeat(40), '/app/planos', '/app/relatorios/posso-comprar/pedir']
            .map(caminho => FichaEsqueleto.secao(caminho, menu));
    }), ['/app/relatorios', null, '/app/relatorios/posso-comprar/pedir']);
});

test('destino filtra cliques modificados, links externos, downloads e a própria página', async () => {
    const respostas = await page.evaluate(() => {
        const evento = { button: 0 };
        const link = { href: location.origin + '/app/pedidos' };
        const atual = location.href;
        const destino = (e = {}, l = {}) => FichaEsqueleto.destino({ ...evento, ...e }, { ...link, ...l }, atual);
        return [
            destino(), destino({ ctrlKey: true }), destino({ metaKey: true }), destino({ shiftKey: true }),
            destino({ altKey: true }), destino({ button: 1 }), destino({ defaultPrevented: true }),
            destino({}, { target: '_blank' }), destino({}, { target: '_self' }), destino({}, { download: true }),
            destino({}, { semEsqueleto: true }), destino({}, { href: 'https://outro.test/app/pedidos' }),
            destino({}, { href: '/' }), destino({}, { href: atual }), destino({}, { href: atual + '#x' }),
            destino({}, { href: atual + '?aba=x' }),
        ];
    });
    assert.deepEqual(respostas, [
        pedidos, null, null, null, null, null, null, null, pedidos, null, null, null, null, null, null,
        base + '/app/relatorios?aba=x',
    ]);
});

test('lenta: cinza do destino, título, menu e aria-busy', async () => {
    await page.evaluate(() => {
        const main = document.querySelector('.a-main');
        new MutationObserver(() => {
            if (main.getAttribute('aria-busy') !== 'true') return;
            sessionStorage.setItem('esqueleto-lento', JSON.stringify([
                main.querySelector('h1').textContent,
                document.querySelector('#original') === null,
                main.querySelector('[role="status"]').textContent,
                document.querySelector('.a-nav [aria-current="page"]').pathname,
            ]));
        }).observe(main, { attributes: true, attributeFilter: ['aria-busy'] });
    });
    const chegada = page.waitForRequest(pedidos);
    const link = await page.locator('#lento').boundingBox();
    await page.mouse.click(link.x + link.width / 2, link.y + link.height / 2);
    await chegada;
    await new Promise(resolve => setTimeout(resolve, 400));
    liberarPedidos();
    await page.waitForURL(pedidos);
    const estado = await page.evaluate(() => JSON.parse(sessionStorage.getItem('esqueleto-lento')));
    assert.deepEqual(estado, ['Meus pedidos', true, 'Carregando', '/app/pedidos']);
});

test('rápida: nada pintado', async () => {
    await page.evaluate(() => addEventListener('pagehide', () => {
        sessionStorage.setItem('esqueleto', String(Boolean(document.querySelector('.a-main[aria-busy]'))));
    }));
    const chegada = page.waitForRequest(pedidos).then(() => setTimeout(liberarPedidos, 50));
    await page.locator('#lento').click({ noWaitAfter: true });
    await chegada;
    await page.waitForURL(pedidos);
    assert.equal(await page.evaluate(() => sessionStorage.getItem('esqueleto')), 'false');
});

test('tratado por outro script: nada pintado', async () => {
    await page.clock.install();
    await page.locator('#tratado').click();
    await page.clock.runFor(400);
    assert.equal(await page.locator('#original').count(), 1);
    assert.equal(await page.locator('.a-main').getAttribute('aria-busy'), null);
});

test('demora: aviso e link de nova tentativa', async () => {
    await page.clock.install();
    await clicarSemResposta();
    await page.clock.runFor(10_100);
    assert.deepEqual(await page.evaluate(() => {
        const aviso = document.querySelector('.esq-demora');
        return [aviso?.textContent, aviso?.querySelector('a[data-sem-esqueleto]')?.href];
    }), ['Está demorando mais que o normal. Tentar de novo', pedidos]);
});

test('voltar pelo navegador restaura a página preservada', async () => {
    await clicarSemResposta();
    await page.locator('.a-main[aria-busy="true"]').waitFor({ timeout: 2000 });
    await page.evaluate(() => dispatchEvent(new PageTransitionEvent('pageshow', { persisted: true })));
    assert.deepEqual(await page.evaluate(() => [
        Boolean(document.querySelector('#original')),
        document.querySelector('.a-main').getAttribute('aria-busy'),
        document.querySelector('.a-nav [aria-current="page"]').pathname,
    ]), [true, null, '/app/relatorios']);
});

test('reduzir movimento para o brilho', async () => {
    await page.emulateMedia({ reducedMotion: 'reduce' });
    await clicarSemResposta();
    await page.locator('.a-main[aria-busy="true"]').waitFor({ timeout: 2000 });
    assert.equal(await page.evaluate(() => getComputedStyle(document.querySelector('.esq')).animationName), 'none');
});
