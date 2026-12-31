import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { createServer } from 'node:http';
import { after, before, test } from 'node:test';
import { chromium } from '../Browser/Admin/playwright.mjs';

// A janela de espera dos downloads da OficialData usa a folha animada (x-arquivo-andamento) que o layout deixa num
// <template>: baixar no download, enviar quando uma tela a pede para um envio. Sem o modelo, fica a roda de antes.
const pagina = comModelo => `<!doctype html><meta charset="utf-8"><button id="b">Baixar</button>
${comModelo ? '<template data-arquivo-andamento-modelo><span class="arquivo-andamento" data-modo="enviar" aria-hidden="true"><svg></svg></span></template>' : ''}
<script src="/downloads.js"></script>`;

let servidor, navegador, base, comModelo = true;
before(async () => {
    servidor = createServer((req, res) => {
        if (req.url.startsWith('/fila')) {
            res.writeHead(202, { 'Content-Type': 'text/html; charset=utf-8' });
            return res.end('<p data-aviso-download>O PDF deste lote está sendo montado.</p>');
        }
        const js = req.url.startsWith('/downloads.js');
        res.writeHead(200, { 'Content-Type': js ? 'application/javascript' : 'text/html; charset=utf-8' });
        res.end(js ? readFileSync(new URL('../../resources/js/downloads.js', import.meta.url)) : pagina(comModelo));
    });
    await new Promise(pronto => servidor.listen(0, '127.0.0.1', pronto));
    base = `http://127.0.0.1:${servidor.address().port}/`;
    navegador = await chromium.launch();
});
after(async () => { await navegador?.close(); servidor?.close(); });

test('download mostra a folha baixando; envio mostra a folha subindo com o texto da tela', async () => {
    const p = await navegador.newPage();
    await p.goto(base);
    await p.evaluate(() => { window.fechar = window.Downloads.begin(document.getElementById('b')); });
    assert.equal(await p.getAttribute('dialog.download-progress .arquivo-andamento', 'data-modo'), 'baixar');
    assert.equal(await p.locator('dialog.download-progress .download-progress-spinner').count(), 0);
    assert.equal(await p.locator('#download-progress-title').textContent(), 'Preparando download…');
    await p.evaluate(() => window.fechar());

    await p.evaluate(() => { window.fechar = window.Downloads.begin(null, { modo: 'enviar', titulo: 'Enviando os arquivos…', texto: 'Não feche esta página.' }); });
    assert.equal(await p.getAttribute('dialog.download-progress .arquivo-andamento', 'data-modo'), 'enviar');
    assert.equal(await p.locator('#download-progress-title').textContent(), 'Enviando os arquivos…');
    assert.equal(await p.locator('dialog.download-progress p').textContent(), 'Não feche esta página.');
    await p.close();
});

test('sem o modelo na página, a roda de sempre', async () => {
    comModelo = false;
    const p = await navegador.newPage();
    await p.goto(base);
    await p.evaluate(() => window.Downloads.begin(null));
    assert.equal(await p.locator('dialog.download-progress .download-progress-spinner').count(), 1);
    await p.close();
});

test('arquivo que foi para a fila fecha a espera com aviso, não com erro', async () => {
    const p = await navegador.newPage();
    await p.goto(base);
    await p.evaluate(() => {
        window.toasts = [];
        window.showToast = (texto, tipo) => window.toasts.push([texto, tipo]);
        window.Downloads.download('/fila');
    });
    await p.waitForFunction(() => window.toasts.length > 0);
    assert.deepEqual(await p.evaluate(() => window.toasts), [['O PDF deste lote está sendo montado.', 'info']]);
    assert.equal(await p.locator('dialog.download-progress').count(), 0);
    await p.close();
});
