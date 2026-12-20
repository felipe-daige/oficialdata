import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { createServer } from 'node:http';
import { after, before, test } from 'node:test';
import { chromium } from '/var/www/html/oficialdata/video/node_modules/playwright/index.mjs';

// Matrícula sendo lida: a tela pergunta de 20 em 20 segundos sem recarregar, para a animação não piscar do zero.
// Recarrega só quando a leitura chegou; erro do servidor não troca a tela.
let servidor, navegador, base, resposta = { status: 200, lendo: true }, pedidos = 0;
before(async () => {
    servidor = createServer((req, res) => {
        if (req.url.startsWith('/ficha-area.js')) {
            res.writeHead(200, { 'Content-Type': 'application/javascript' });
            res.end(readFileSync(new URL('../../public/js/ficha-area.js', import.meta.url)));
            return;
        }
        if (req.url === '/pedido') pedidos++;
        res.writeHead(resposta.status, { 'Content-Type': 'text/html; charset=utf-8' });
        res.end(`<!doctype html><meta charset="utf-8"><main>${resposta.lendo ? '<section data-lendo>Lendo</section>' : '<p id="explicada">Explicada</p>'}</main><script src="/ficha-area.js"></script>`);
    });
    await new Promise(pronto => servidor.listen(0, '127.0.0.1', pronto));
    base = `http://127.0.0.1:${servidor.address().port}/pedido`;
    navegador = await chromium.launch();
});
after(async () => { await navegador?.close(); servidor?.close(); });

test('enquanto lê, pergunta sem recarregar; quando chega, recarrega', async () => {
    const pagina = await navegador.newPage();
    await pagina.clock.install();
    await pagina.goto(base);
    await pagina.evaluate(() => { window.mesma = true; });
    const volta = async () => { const antes = pedidos; await pagina.clock.runFor(20500); while (pedidos === antes) await new Promise(r => setTimeout(r, 20)); await new Promise(r => setTimeout(r, 200)); };

    await volta();
    assert.equal(await pagina.evaluate(() => window.mesma), true, 'ainda lendo: a tela não recarrega');
    resposta = { status: 500, lendo: false };
    await volta();
    assert.equal(await pagina.evaluate(() => window.mesma), true, 'erro do servidor: fica onde está');
    resposta = { status: 200, lendo: false };
    await volta();
    await pagina.waitForSelector('#explicada', { timeout: 3000 });
});
