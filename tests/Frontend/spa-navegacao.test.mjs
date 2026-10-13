import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { chromium } from '../../video-demo/node_modules/playwright/index.mjs';

// Núcleo/bundle e CSS reais, transporte controlado para reproduzir corridas sem escrever dados.
const publicRoot = new URL('../../public/', import.meta.url);
const manifest = JSON.parse(readFileSync(new URL('build/manifest.json', publicRoot)));
const spa = manifest['resources/js/spa.js'].file;
const css = manifest['resources/css/app.css'].file;
const fixture = (nome, page = 1) => `<h1>${nome}</h1><div id="lista" data-spa-list><p>Página ${page}</p><a data-link href="/app/clientes?page=2">Próxima</a></div><div id="seção" style="margin-top:1200px">Âncora</div>`;
const browser = await chromium.launch({ headless: true, args: ['--no-sandbox'] });
try {
for (const width of [1440, 390]) for (const theme of ['light', 'dark']) {
    const page = await browser.newPage({ viewport: { width, height: 900 } });
    page.setDefaultTimeout(8000);
    const errors = [], requests = [], documents = [];
    page.on('console', m => { if (process.env.SPA_DEBUG) console.log(m.text()); });
    let falhasScript = 0, cacheVersao = 1;
    page.on('pageerror', e => errors.push(e.message));
    page.on('request', r => { requests.push(r.url()); if (r.resourceType() === 'document') documents.push(r.url()); });
    await page.route('**/*', async route => {
        const req = route.request(), url = new URL(req.url());
        const fulfill = args => route.fulfill(args).catch(() => {});
        if (url.pathname.startsWith('/build/') || url.pathname.startsWith('/css/')) {
            try { return fulfill({ body: readFileSync(new URL(url.pathname.slice(1), publicRoot)), contentType: url.pathname.endsWith('.js') ? 'application/javascript' : url.pathname.endsWith('.woff2') ? 'font/woff2' : 'text/css' }); }
            catch { return fulfill({ status: 404, body: '' }); }
        }
        if (url.pathname === '/api/csrf-token') return fulfill({contentType:'application/json', body:'{"csrf_token":"test"}'});
        if (url.pathname === '/app/cache') {
            const versao = cacheVersao;
            if (req.headers()['x-spa-prefetch']) await new Promise(r => setTimeout(r, 180));
            return fulfill({contentType:'text/html', body:fixture('Cache versão ' + versao)});
        }
        if (url.pathname === '/js/dependencia.js') {
            await new Promise(r => setTimeout(r, 150));
            return fulfill({contentType:'application/javascript', body:'window.dependencia = 42;'});
        }
        if (url.pathname === '/js/retry.js') {
            if (++falhasScript === 1) return fulfill({status:404, body:''});
            return fulfill({contentType:'application/javascript', body:'window.retryOk = true;'});
        }
        if (url.pathname === '/app/lenta' || url.searchParams.get('page') === '3') {
            await new Promise(r => setTimeout(r, 550));
            if (url.searchParams.has('page')) return route.abort('failed').catch(() => {});
        }
        if (url.pathname === '/app/alias') return fulfill({status:302, headers:{location:'https://spa.test/app/destino'}, body:''});
        let html = fixture(url.pathname, Number(url.searchParams.get('page') || 1));
        if (url.pathname === '/app/scripts') html += '<script src="/js/dependencia.js"></script><script>window.resultadoInline = window.dependencia;</script><script type="module">window.moduloOk = typeof import.meta.url === "string";</script><script type="application/json" id="dados">{"ok":true}</script>';
        if (url.pathname === '/app/retry') html += '<script src="/js/retry.js"></script>';
        if (req.resourceType() === 'document') html = `<!doctype html><html data-theme="${theme}"><head><link rel="stylesheet" href="/build/${css}"><script type="module" src="/build/${spa}"></script></head><body style="font-family:Inter,sans-serif"><div id="motion-progresso"></div><main id="app" style="padding:24px">${html}</main></body></html>`;
        return fulfill({contentType:'text/html', body:html});
    });
    await page.goto('https://spa.test/app/clientes');
    await page.waitForFunction(() => typeof window.navigateTo === 'function');
    // O interceptador deve deixar gestos nativos, downloads, _blank e URLs externas intactos.
    const links = await page.evaluate(() => {
        const casos = [{ctrlKey:true}, {metaKey:true}, {shiftKey:true}, {altKey:true}, {button:1}, {target:'_blank'}, {download:true}, {href:'https://externo.test/app/clientes'}, {prevented:true}];
        return casos.map(c => {
            const a = document.createElement('a'); a.href = c.href || '/app/destino'; a.dataset.link = '';
            if(c.target) a.target=c.target; if(c.download) a.download='x'; document.body.append(a);
            const e = new MouseEvent('click', {bubbles:true,cancelable:true,button:0,...c});
            if(c.prevented) a.addEventListener('click', ev => ev.preventDefault());
            let interceptou;
            const observar = ev => { if(ev===e) {interceptou=ev.defaultPrevented;ev.preventDefault();} };
            document.body.addEventListener('click', observar); a.dispatchEvent(e); document.body.removeEventListener('click', observar); a.remove();
            return interceptou;
        });
    });
    assert.deepEqual(links, [false,false,false,false,false,false,false,false,true]);
    // Fragmento codificado não remonta a view nem busca HTML.
    const beforeHash = requests.length;
    await page.evaluate(() => { const a=document.createElement('a');a.href='#se%C3%A7%C3%A3o';a.dataset.link='';document.querySelector('#app').append(a);a.click(); });
    await page.waitForTimeout(80);
    assert.equal(requests.length, beforeHash);
    await page.goBack();
    // A URL já mudou para clientes no Back, mas lenta ainda está em voo.
    await page.evaluate(async () => { await window.navigateTo('/app/destino'); });
    await page.evaluate(() => { window.navigateTo('/app/lenta'); });
    await page.goBack();
    await page.waitForFunction(() => document.querySelector('h1').textContent === '/app/clientes');
    await page.evaluate(() => { window.navigateTo('/app/lenta'); });
    await page.waitForTimeout(230);
    await page.goForward(); // destino cacheado rende imediatamente sobre o skeleton
    await page.waitForFunction(() => document.querySelector('h1').textContent === '/app/destino');
    await page.evaluate(() => window.navigateTo('/app/clientes'));
    await page.waitForTimeout(650);
    assert.equal(await page.locator('#spa-skeleton').count(), 0);
    assert.equal(await page.locator('#app').isVisible(), true);
    // Paginação vencedora preserva nós fora da lista e cria histórico restaurável.
    await page.evaluate(() => window.headingOriginal = document.querySelector('h1'));
    await page.locator('#lista a').click();
    await page.waitForFunction(() => location.search === '?page=2');
    assert.equal(await page.evaluate(() => window.headingOriginal === document.querySelector('h1')), true);
    await page.goBack();
    await page.waitForFunction(() => location.search === '' && document.querySelector('#lista p').textContent === 'Página 1');
    await page.goForward();
    await page.waitForFunction(() => location.search === '?page=2' && document.querySelector('#lista p').textContent === 'Página 2');
    await page.evaluate(() => document.querySelector('#lista a').href = '/app/clientes?page=3');
    // Paginação abandonada falha depois da próxima navegação: não pode fazer full reload.
    await page.locator('#lista a').click();
    await page.evaluate(() => window.navigateTo('/app/destino'));
    await page.waitForTimeout(650);
    assert.equal(new URL(page.url()).pathname, '/app/destino');
    assert.equal(await page.locator('[data-spa-loading]').count(), 0);
    await page.evaluate(() => window.navigateTo('/app/scripts'));
    // A view já foi entregue, mas sua dependência continua em carga; âncora não cancela init.
    await page.evaluate(() => { const a=document.createElement('a');a.href='#se%C3%A7%C3%A3o';a.dataset.link='';document.querySelector('#app').append(a);a.click(); });
    await page.waitForFunction(() => window.resultadoInline === 42 && window.moduloOk === true);
    assert.equal(await page.locator('#dados').textContent(), '{"ok":true}');
    await page.evaluate(() => window.navigateTo('/app/retry'));
    await page.waitForTimeout(80);
    await page.evaluate(() => window.navigateTo('/app/destino'));
    await page.evaluate(() => window.navigateTo('/app/retry'));
    await page.waitForFunction(() => window.retryOk === true);
    assert.equal(falhasScript, 2);
    // Escrita enquanto hover está em voo: o resultado antigo não pode repovoar o cache.
    await Promise.all([
        page.waitForRequest(r => new URL(r.url()).pathname === '/app/cache'),
        page.evaluate(() => { const a=document.createElement('a'); a.href='/app/cache'; a.dataset.link=''; document.body.append(a); a.dispatchEvent(new MouseEvent('mouseover',{bubbles:true})); }),
    ]);
    cacheVersao = 2;
    await page.evaluate(() => document.dispatchEvent(new CustomEvent('spa:conteudo-atualizado', {detail:{prefixo:'/app/cache'}})));
    await page.waitForTimeout(250);
    await page.evaluate(() => window.navigateTo('/app/cache'));
    assert.equal(await page.locator('h1').textContent(), 'Cache versão 2');
    // Redirect ao voltar em entrada sem snapshot deve corrigir também history.state e URL.
    await page.evaluate(() => {
        const fetchOriginal = window.fetch;
        window.fetch = async (url, ...args) => {
            if (new URL(url, location.origin).pathname !== '/app/alias') return fetchOriginal(url, ...args);
            const response = await fetchOriginal('/app/destino', ...args);
            Object.defineProperties(response, {redirected:{value:true}, url:{value:location.origin+'/app/destino'}});
            return response;
        };
        history.pushState({}, '', '/app/alias'); history.pushState({}, '', '/app/retry');
    });
    await page.goBack();
    await page.waitForFunction(() => location.pathname === '/app/destino' && document.querySelector('h1').textContent === '/app/destino');
    assert.equal(documents.length, 1, 'Um fluxo SPA fez navegação de documento');
    assert.deepEqual(errors, []);
    await page.screenshot({path:`/tmp/spa-navegacao-${width}-${theme}.png`});
    console.log(`SPA ${width}px ${theme}: gestos, âncora, histórico, corridas, scripts e redirects OK`);
    await page.close();
}
} finally { await browser.close(); }
